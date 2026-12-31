<?php

namespace Tests\Feature;

use App\Copies\Backups;
use App\Copies\BackupStore;
use App\Copies\Destination;
use App\MariaDb\Sessions;
use App\Models\Backup;
use App\Models\BackupPlan;
use App\Models\Connection;
use App\Models\Database;
use App\Models\Task;
use App\Tasks\Tasks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Concerns\UsesMariaDb;
use Tests\TestCase;

/**
 * Copies on other servers. SFTP against a server rclone starts for the test; S3 against the endpoint
 * in MARIO_TEST_S3_ENDPOINT (CI runs one), where a bucket called `mario-copies` exists.
 */
class DestinationTest extends TestCase
{
    use RefreshDatabase, UsesMariaDb;

    private ?Process $sftp = null;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMariaDb();
        $this->folder = sys_get_temp_dir().'/mario-sftp-'.getmypid();
        File::ensureDirectoryExists($this->folder.'/copies');
    }

    protected function tearDown(): void
    {
        $this->sftp?->stop(1);
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function startSftp(int $port): void
    {
        $this->sftp = new Process(['rclone', 'serve', 'sftp', $this->folder, '--config', '', '--addr', "127.0.0.1:{$port}", '--user', 'mario', '--pass', 'ship it', '--cache-dir', $this->folder.'-cache-'.$port, '--vfs-cache-mode', 'full', '--vfs-write-back', '0', '--dir-cache-time', '0']);
        $this->sftp->start();
        for ($i = 0; $i < 60 && @fsockopen('127.0.0.1', $port) === false; $i++) {
            usleep(100_000);
        }
    }

    private function connection(string $kind, ?string $crypt = null): Connection
    {
        if ($kind === 'sftp') {
            $port = 20000 + getmypid() % 9000;
            $this->startSftp($port);

            return Connection::query()->create(['name' => 'Box', 'provider' => 'sftp', 'endpoint' => "sftp://127.0.0.1:{$port}", 'username' => 'mario', 'secret' => 'ship it', 'path' => 'copies', 'crypt_password' => $crypt]);
        }

        $endpoint = getenv('MARIO_TEST_S3_ENDPOINT') ?: $this->markTestSkipped('No S3 server to test against.');

        return Connection::query()->create(['name' => 'Cloud', 'provider' => 'other', 'endpoint' => $endpoint, 'region' => 'us-east-1', 'username' => 'test', 'secret' => 'test-secret', 'path' => 'mario-copies/'.bin2hex(random_bytes(4)), 'path_style' => true, 'crypt_password' => $crypt]);
    }

    /** @return array<string, array{0: string, 1: ?string}> */
    public static function places(): array
    {
        return ['SFTP' => ['sftp', null], 'SFTP, encrypted' => ['sftp', 'a long passphrase'], 'S3' => ['s3', null], 'S3, encrypted' => ['s3', 'a long passphrase']];
    }

    #[DataProvider('places')]
    public function test_a_copy_goes_out_and_comes_back(string $kind, ?string $crypt): void
    {
        $connection = $this->connection($kind, $crypt);
        $this->assertNull(app(Destination::class)->check($connection));
        $shop = $this->shop();
        $shop->plan()->create(['rules' => BackupPlan::DEFAULT_RULES, 'connection_id' => $connection->id, 'remote_keep_days' => 30, 'keep_local' => false]);

        $task = app(Tasks::class)->scheduledBackup($shop->plan()->sole(), 7 * 24);
        $this->assertSame(Task::COMPLETED, $task->status, (string) $task->message);
        $backup = Backup::query()->sole();
        $this->assertNull($backup->path);
        $this->assertNotNull($backup->remote_path);
        $this->assertNotNull($backup->remote_expires_at);
        $this->assertSame([], glob(app(BackupStore::class)->root().'/mt_shop/*') ?: []);

        if ($kind === 'sftp') {
            $files = array_map(fn ($file) => $file->getPathname(), File::allFiles($this->folder.'/copies'));
            $this->assertCount(2, $files);
            $this->assertSame($crypt !== null, ! str_starts_with((string) file_get_contents($files[0]), "\x1f\x8b") && ! str_starts_with((string) file_get_contents($files[1]), "\x1f\x8b"));
        }

        // Gone from here, restored from there.
        app(Sessions::class)->open($shop, Sessions::FULL)->exec('DELETE FROM log');
        $task = app(Tasks::class)->restore($backup, $shop);
        $this->assertSame(Task::COMPLETED, $task->status, (string) $task->message);
        $this->assertSame((string) $backup->manifest['log'], $this->server->value('SELECT COUNT(*) FROM mt_shop.log'));

        // A new panel finds it with nothing but the connection.
        Backup::query()->where('kind', 'scheduled')->toBase()->delete();
        $this->assertSame(1, app(Backups::class)->discover($connection));
        $this->assertSame(0, app(Backups::class)->discover($connection));
        $found = Backup::query()->where('kind', 'found')->sole();
        $this->assertSame(['mt_shop', $backup->sha256, $backup->manifest, $shop->id], [$found->database_name, $found->sha256, $found->manifest, $found->database_id]);
        $this->assertSame(Task::COMPLETED, app(Tasks::class)->verify($found)->status);

        app(Backups::class)->delete($found);
        $this->assertSame([], app(Destination::class)->files($connection));
    }

    public function test_a_destination_that_does_not_answer_keeps_the_copy_here_and_tells(): void
    {
        $connection = Connection::query()->create(['name' => 'Gone', 'provider' => 'sftp', 'endpoint' => 'sftp://127.0.0.1:9', 'username' => 'mario', 'secret' => 'x']);
        $this->assertStringContainsString('Nothing answers', (string) app(Destination::class)->check($connection));

        $shop = $this->shop();
        $task = app(Tasks::class)->backup($shop, null, ['connection_id' => $connection->id, 'keep_local' => false]);

        $this->assertSame(Task::FAILED, $task->status);
        $this->assertStringContainsString('The copy is made, but it did not reach Gone', $task->message);
        $backup = Backup::query()->sole();
        $this->assertNotNull($backup->path);
        $this->assertNotNull($backup->remote_error);
        $this->assertFileExists(app(BackupStore::class)->absolute($backup->path));
    }

    public function test_an_sftp_server_with_another_key_is_refused(): void
    {
        $connection = $this->connection('sftp');
        $this->assertNull(app(Destination::class)->check($connection));
        $other = Connection::query()->create(['host_key' => preg_replace('/AAAA\S+/', 'AAAAC3NzaC1lZDI1NTE5AAAAIJ9kXwz0bXJ0yQh0c1m1Tz1b1d3w5m1rQw8bqk8cJv0y', (string) $connection->refresh()->host_key)] + ['name' => 'Other', 'provider' => 'sftp', 'endpoint' => $connection->endpoint, 'username' => 'mario', 'secret' => 'ship it']);

        $this->assertNotNull(app(Destination::class)->check($other));
    }

    public function test_what_expires_out_there_is_deleted_out_there(): void
    {
        $connection = $this->connection('sftp');
        app(Destination::class)->check($connection);
        $shop = $this->shop();
        foreach ([1, 2] as $_) {
            app(Tasks::class)->backup($shop, null, ['kind' => 'scheduled', 'keep_days' => 1, 'connection_id' => $connection->id, 'remote_keep_days' => 3]);
        }
        $this->assertCount(4, app(Destination::class)->files($connection));

        $this->travel(2)->days();
        app(Backups::class)->expire();
        $this->assertSame(1, Backup::query()->whereNull('path')->count());
        $this->assertCount(4, app(Destination::class)->files($connection));

        $this->travel(2)->days();
        app(Backups::class)->expire();
        $this->assertSame(1, Backup::query()->count());
        $this->assertCount(2, app(Destination::class)->files($connection));
        Http::assertNothingSent();
        $this->assertInstanceOf(Database::class, $shop);
    }
}

<?php

namespace Tests\Feature;

use App\Access\Accounts;
use App\Copies\Replacement;
use App\MariaDb\Copy\Dumper;
use App\MariaDb\Copy\Endpoint;
use App\MariaDb\Sessions;
use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\Database;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\UsesMariaDb;
use Tests\TestCase;
use ZipArchive;

/**
 * A dump, a .zip too, takes the place of what a database holds: from its page, after its name is typed.
 */
class ImportTest extends TestCase
{
    use RefreshDatabase, UsesMariaDb;

    private Database $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMariaDb();
        $this->shop = $this->shop();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function sql(string $sql): int|false
    {
        return app(Sessions::class)->connect($this->shop, Sessions::FULL)->exec($sql);
    }

    private function customers(): int
    {
        return (int) $this->server->value('SELECT COUNT(*) FROM mt_shop.customers');
    }

    private function zip(string $sql, string $name = 'shop.sql'): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'mt');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString($name, $sql);
        $zip->close();
        $contents = (string) file_get_contents($path);
        unlink($path);

        return $contents;
    }

    private function dump(): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'mt');
        app(Dumper::class)->dump(Endpoint::server('mt_shop'), $path);
        $sql = (string) gzdecode((string) file_get_contents($path));
        unlink($path);

        return $sql;
    }

    /** The file as the page sends it, in pieces. @param  array<string, mixed>  $with */
    private function import(string $file, array $with = ['confirm' => 'mt_shop'], string $to = '/databases/mt_shop/import', int $pieces = 2): TestResponse
    {
        $id = (string) Str::uuid();
        $offset = 0;
        foreach (str_split($file, (int) ceil(strlen($file) / $pieces)) as $piece) {
            $response = $this->postJson($to, ['upload' => $id, 'offset' => $offset, 'total' => strlen($file), 'name' => 'shop.zip', 'piece' => UploadedFile::fake()->createWithContent('piece', $piece)] + $with);
            if (! $response->isOk()) {
                return $response;
            }
            $offset += strlen($piece);
        }

        return $response;
    }

    public function test_a_zip_takes_the_place_of_what_is_there(): void
    {
        $was = $this->customers();
        $file = $this->zip($this->dump());
        $this->sql('DELETE FROM order_lines');
        $this->sql('DELETE FROM orders');
        $this->sql('DELETE FROM customers');
        $this->sql('CREATE TABLE only_here (id INT PRIMARY KEY)');

        $url = $this->import($file)->assertOk()->json('url');
        $task = Task::query()->where('kind', 'restore')->sole();
        $this->assertSame(route('tasks.show', $task), $url);
        $this->assertSame(Task::COMPLETED, $task->status, (string) $task->message);
        $this->assertStringContainsString('shop.zip', (string) $task->message);
        $this->assertSame($was, $this->customers());
        $this->assertSame(0, (int) $this->server->value("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'mt_shop' AND TABLE_NAME = 'only_here'"));

        // The file and what was there before are both kept, for as long.
        $uploaded = Backup::query()->where('kind', 'upload')->sole();
        $safety = Backup::query()->findOrFail($task->output['safety_backup_id']);
        foreach ([$uploaded, $safety] as $copy) {
            $this->assertEqualsWithDelta(Replacement::SAFETY_DAYS, now()->diffInDays($copy->expires_at), 0.1, $copy->kind);
        }
        $this->assertStringEndsWith('.zip', $uploaded->fileName());
        $download = $this->get("/backups/{$uploaded->id}/download")->assertOk()->assertHeader('Content-Type', 'application/zip');
        $this->assertSame($file, $download->streamedContent());
        $this->assertStringContainsString('.zip', (string) $download->headers->get('Content-Disposition'));

        // Written down once, not once per piece.
        $this->assertSame(1, AuditLog::query()->where('event', 'databases.imported')->count());
        $this->assertSame(0, AuditLog::query()->where('event', 'databases.import')->count());

        // And back to what was there.
        $this->post("/databases/mt_shop/restore/{$safety->id}", ['what' => 'all', 'confirm' => 'mt_shop'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->customers());
    }

    public function test_nothing_moves_without_the_name_of_the_database(): void
    {
        $file = $this->zip('DROP TABLE order_lines;');
        foreach ([[], ['confirm' => ''], ['confirm' => 'mt_other'], ['confirm' => 'MT_SHOP']] as $with) {
            $this->import($file, $with)->assertUnprocessable()->assertJsonValidationErrors('confirm');
        }
        $this->assertSame(0, Backup::query()->count());
        $this->assertSame(0, Task::query()->count());
    }

    public function test_a_file_that_is_not_a_dump_is_refused_before_anything_happens(): void
    {
        foreach ([$this->zip('hi', 'readme.txt') => 'no .sql file', $this->zip('just words') => 'does not look like', 'PK'.str_repeat("\0", 50) => 'does not look like'] as $file => $why) {
            $this->assertStringContainsString($why, (string) $this->import($file)->assertUnprocessable()->json('errors.file.0'));
        }
        $this->assertSame(0, Backup::query()->count());
        $this->assertSame(0, Task::query()->count());
    }

    public function test_a_dump_that_does_not_load_leaves_the_database_as_it_was(): void
    {
        $was = $this->customers();
        $this->assertGreaterThan(0, $was);
        $wrong = "-- A dump\nCREATE TABLE fine (id INT);\nINSERT INTO nowhere VALUES (1);\n";
        $long = $this->zip("-- A dump\nCREATE TABLE fine (id INT, x CHAR(64));\n".implode('', array_map(fn (int $i): string => "INSERT INTO fine VALUES ({$i}, '".hash('sha256', (string) $i)."');\n", range(1, 40_000))));
        $damaged = substr_replace($long, str_repeat("\xFF", 200), (int) (strlen($long) * 0.8), 200);

        foreach ([$this->zip($wrong), $damaged] as $file) {
            $this->import($file)->assertOk();
            $task = Task::query()->where('kind', 'restore')->latest('id')->firstOrFail();
            $this->assertSame(Task::FAILED, $task->status);
            $this->assertSame($was, $this->customers());
            $this->assertSame(0, (int) $this->server->value("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'mt_shop' AND TABLE_NAME = 'fine'"));
        }
    }

    public function test_only_who_manages_a_database_imports_into_it_and_never_into_a_mirror(): void
    {
        $file = $this->zip($this->dump());
        $this->post('/databases/mt_shop/mirrors', ['name' => 'mt_mirror'])->assertSessionHasNoErrors();
        $this->assertContains($this->import($file, ['confirm' => 'mt_mirror'], '/databases/mt_mirror/import')->status(), [403, 404, 409, 422]);
        $this->get('/databases/mt_mirror')->assertOk()->assertDontSee('Import and overwrite');
        $this->get('/databases/mt_shop')->assertOk()->assertSee('Import and overwrite');

        foreach (['viewer' => false, 'editor' => false, 'anonymized' => false, 'manager' => true] as $role => $may) {
            $user = User::factory()->create(['role' => 'user']);
            app(Accounts::class)->setDatabases($user, ['mt_shop' => $role]);
            $this->actingAs($user);
            $this->import($file)->assertStatus($may ? 200 : 403);
            $page = $this->get('/databases/mt_shop')->assertOk();
            $may ? $page->assertSee('Import and overwrite') : $page->assertDontSee('Import and overwrite');
        }
        $this->assertSame(1, Task::query()->where('kind', 'restore')->count());
    }

    public function test_a_zip_among_the_backups_changes_nothing_until_it_is_restored(): void
    {
        $file = $this->zip($this->dump());
        $this->sql('CREATE TABLE only_here (id INT PRIMARY KEY)');
        $url = $this->import($file, [], '/databases/mt_shop/backups/upload')->assertOk()->json('url');
        $uploaded = Backup::query()->where('kind', 'upload')->sole();
        $this->assertSame(route('backups.show', $uploaded), $url);
        $this->assertNull($uploaded->expires_at);
        $this->assertSame(0, Task::query()->count());

        $this->post("/databases/mt_shop/restore/{$uploaded->id}", ['what' => 'all', 'confirm' => 'mt_shop'])->assertSessionHasNoErrors();
        $this->assertSame(Task::COMPLETED, Task::query()->where('kind', 'restore')->sole()->status);
        $this->assertSame(0, (int) $this->server->value("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'mt_shop' AND TABLE_NAME = 'only_here'"));
    }
}

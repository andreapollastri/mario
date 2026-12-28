<?php

namespace Tests\Feature;

use App\Access\DbUsers;
use App\Models\Database;
use App\Models\PanelSetting;
use App\Models\Problem;
use App\Models\Recording;
use App\Models\SlowQuery;
use App\Models\User;
use App\Monitor\Activity;
use App\Monitor\Checkup;
use App\Monitor\Doctor;
use App\Monitor\Guard;
use App\Monitor\Recorder;
use App\Monitor\ServerCheckup;
use App\Monitor\ServerLimits;
use App\Monitor\SignIns;
use App\Monitor\SlowLog;
use App\Monitor\SlowQueries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use PDO;
use Tests\Concerns\UsesMariaDb;
use Tests\TestCase;

/**
 * The monitor on a real MariaDB: slow queries, recordings, locks, limits, checkups.
 */
class MonitorTest extends TestCase
{
    use RefreshDatabase, UsesMariaDb;

    private Database $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMariaDb();
        Cache::flush();
        User::factory()->create(['email' => 'admin@example.org']);
        $this->shop = $this->shop();
        app(DbUsers::class)->create(['name' => 'mt_app', 'password' => 'a-long-password-1', 'require_tls' => false, 'databases' => ['mt_shop' => 'full']], null);
        app(DbUsers::class)->create(['name' => 'mt_other', 'password' => 'a-long-password-1', 'databases' => []], null);
        PanelSetting::write('monitor', ['slow_seconds' => 0.05]);
        iterator_to_array(app(SlowLog::class)->drain());
        app(SlowLog::class)->ensure();
        $this->beforeApplicationDestroyed(fn () => $this->server->run('SET GLOBAL slow_query_log = 0, long_query_time = 10'));
    }

    private function app(): PDO
    {
        $pdo = $this->signIn('mt_app', 'a-long-password-1', 'mt_shop');
        $this->assertNotNull($pdo);

        return $pdo;
    }

    public function test_slow_queries_are_grouped_and_kept_without_secrets(): void
    {
        $app = $this->app();
        foreach ([1, 2] as $id) {
            $app->query("SELECT id, SLEEP(0.06) AS s FROM customers WHERE id = {$id} AND (api_token IS NULL OR api_token <> 'top-secret')")->fetchAll();
        }
        $app->query('SELECT 1')->fetchAll();

        $slow = app(SlowQueries::class);
        $this->assertSame(2, $slow->add(app(SlowLog::class)->drain()));
        $this->assertSame(0, $slow->add(app(SlowLog::class)->drain()));

        [$query] = $slow->list(['mt_shop']);
        $this->assertSame(['mt_shop', 2, 'mt_app', 'SELECT id, SLEEP(?) AS s FROM customers WHERE id = ? AND (api_token IS NULL OR api_token <> ?)'], [$query['database'], $query['calls'], $query['user'], $query['shape']]);
        $this->assertGreaterThan(55, $query['average_ms']);
        $this->assertSame([], $slow->list(['another']));
        $this->assertSame(2, array_last($slow->byDay('mt_shop', 7))['calls']);
        $this->assertSame(now()->utc()->toDateString(), SlowQuery::query()->sole()->day);
    }

    public function test_a_recording_finds_the_n_plus_one_of_an_application(): void
    {
        $recorder = app(Recorder::class);
        // While the recorder waits, the application works.
        Sleep::fake();
        $app = null;
        Sleep::whenFakingSleep(function () use (&$app): void {
            $app ??= $this->app();
            $app->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
            $app->query('select * from `orders` order by `id` limit 10')->fetchAll();
            foreach (range(1, 12) as $i) {
                $one = $app->prepare('select * from `customers` where `customers`.`id` = ? limit 1');
                $one->execute([$i]);
                $one->fetchAll();
            }
            $app->query("SELECT * FROM customers WHERE first_name = '' OR 1=1")->fetchAll();
            $this->travel(20)->seconds();
        });

        $task = $recorder->start($this->shop, 30);
        $this->assertSame('completed', $task->refresh()->status, (string) $task->message);
        $this->travelBack();

        $recording = Recording::query()->sole();
        $this->assertGreaterThan(12, $recording->statements);
        $kinds = array_column($recording->findings, 'kind');
        $this->assertContains('n-plus-one', $kinds);
        $this->assertContains('sql-injection', $kinds);
        $this->assertSame('select * from `customers` where `customers`.`id` = ? limit ?', $recording->findings[array_search('n-plus-one', $kinds, true)]['data']['shape']);
        $this->assertSame(2, Problem::query()->where('database_id', $this->shop->id)->whereIn('kind', $kinds)->count());

        // The threshold is back, and the bell rang for the security one too.
        $this->assertSame('0.050000', $this->server->value('SELECT @@GLOBAL.long_query_time'));
        $this->assertFalse(app(SlowLog::class)->recording());
        $titles = User::query()->sole()->notifications->pluck('data.title')->all();
        $this->assertContains('mt_shop: SQL injection in a query on customers', $titles);
    }

    public function test_who_blocks_whom_and_the_limits_of_a_database(): void
    {
        $this->shop->update(['max_query_seconds' => 5, 'max_idle_transaction_seconds' => 5]);
        $first = $this->app();
        $first->beginTransaction();
        $first->exec("UPDATE customers SET first_name = 'held' WHERE id = 1");

        // Another process, because this one would wait.
        $script = '$p = new PDO("mysql:host=127.0.0.1;port='.config('mario.engine.port').';dbname=mt_shop", "mt_app", "a-long-password-1"); $p->exec("SET innodb_lock_wait_timeout = 20"); try { $p->exec("UPDATE customers SET first_name = 1 WHERE id = 1"); echo "done"; } catch (Throwable $e) { echo $e->getMessage(); }';
        $process = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        $activity = app(Activity::class);
        for ($i = 0; $i < 50 && $activity->waits() === []; $i++) {
            usleep(100_000);
        }

        $waits = $activity->waits();
        $this->assertCount(1, $waits);
        $this->assertSame('mt_shop.customers', $waits[0]['table']);
        $processes = collect($activity->processes($this->shop))->keyBy('id');
        $this->assertSame([$waits[0]['waiting']], $processes[$waits[0]['blocking']]['blocks']);
        $this->assertSame([$waits[0]['blocking']], $processes[$waits[0]['waiting']]['waits_for']);
        $this->assertNotNull($processes[$waits[0]['blocking']]['transaction_seconds']);

        // Below the limits nothing happens; over them, the transaction left open goes and the other one ends.
        $guard = app(Guard::class);
        $this->assertTrue($guard->isNeeded());
        $guard->look();
        $this->assertCount(1, $activity->waits());
        sleep(5);
        usleep(600_000);
        $guard->look();
        $output = stream_get_contents($pipes[1]);
        proc_close($process);
        $this->assertMatchesRegularExpression('/done|interrupted/i', (string) $output);
        // InnoDB remembers its answer for a tenth of a second.
        usleep(200_000);
        $this->assertSame([], $activity->waits());
        $this->assertContains('query.stopped', User::query()->sole()->notifications->pluck('data.event')->all());
    }

    public function test_what_mariadb_enforces_on_a_user(): void
    {
        $users = app(DbUsers::class);
        $user = $users->create(['name' => 'mt_limited', 'password' => 'a-long-password-1', 'require_tls' => false, 'max_statement_seconds' => 0.2, 'max_connections_per_hour' => 2, 'databases' => ['mt_shop' => 'read']], null)[0];

        $pdo = $this->signIn('mt_limited', 'a-long-password-1', 'mt_shop');
        $this->assertNotNull($pdo);
        try {
            $pdo->query('SELECT SLEEP(2) FROM customers')->fetchAll();
            $this->fail('It should have been stopped.');
        } catch (\PDOException $e) {
            $this->assertStringContainsString('max_statement_time exceeded', $e->getMessage());
        }
        $this->assertNotNull($this->signIn('mt_limited', 'a-long-password-1', 'mt_shop'));
        $this->assertNull($this->signIn('mt_limited', 'a-long-password-1', 'mt_shop'));

        $users->update($user, ['max_connections_per_hour' => null, 'max_statement_seconds' => null], null);
        $this->assertNotNull($this->signIn('mt_limited', 'a-long-password-1', 'mt_shop'));
        $this->assertStringNotContainsString('PER_HOUR', (string) $this->server->value("SHOW CREATE USER 'mt_limited'@'127.0.0.1'"));
    }

    public function test_limits_of_the_server_come_back_after_a_restart(): void
    {
        $limits = app(ServerLimits::class);
        $before = $limits->all()['innodb_lock_wait_timeout']['value'];
        $limits->choose(['innodb_lock_wait_timeout' => 17, 'max_allowed_packet' => 48]);
        $this->assertSame('17', $this->server->value('SELECT @@GLOBAL.innodb_lock_wait_timeout'));
        $this->assertSame((string) (48 * 1024 * 1024), $this->server->value('SELECT @@GLOBAL.max_allowed_packet'));

        $this->server->run('SET GLOBAL innodb_lock_wait_timeout = 50');
        $this->artisan('mario:monitor', ['--once' => true])->assertSuccessful();
        $this->assertSame('17', $this->server->value('SELECT @@GLOBAL.innodb_lock_wait_timeout'));

        // Only what was sent changes.
        $limits->choose(['innodb_lock_wait_timeout' => null]);
        $this->assertSame($before, $limits->all()['innodb_lock_wait_timeout']['value']);
        $this->assertSame(48, $limits->all()['max_allowed_packet']['chosen']);
        $limits->choose(['max_allowed_packet' => null]);
        $this->assertSame([], PanelSetting::read('limits'));
    }

    public function test_the_checkup_of_a_database(): void
    {
        $app = $this->app();
        $app->exec('CREATE TABLE loose (a INT, b VARCHAR(20))');
        $app->exec('CREATE TABLE old_one (id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, customer_id VARCHAR(20), KEY a (customer_id), KEY b (customer_id, id)) ENGINE = MyISAM AUTO_INCREMENT = 230');
        $app->exec("CREATE TABLE members (id INT PRIMARY KEY, password VARCHAR(100)) SELECT 1 AS id, 'hunter2hunter2' AS password UNION SELECT 2, 'another one'");
        $this->shop->update(['access' => 'any']);
        $this->server->run("CREATE USER 'mt_stranger'@'%' IDENTIFIED BY 'a-long-password-1'");

        app(Checkup::class)->run($this->shop);
        $found = Problem::query()->where('database_id', $this->shop->id)->open()->get()->keyBy('kind');
        foreach (['no-primary-key', 'old-engine', 'full-counter', 'duplicate-index', 'many-types', 'clear-secrets', 'no-backup', 'open-to-all', 'no-tls'] as $kind) {
            $this->assertArrayHasKey($kind, $found->all(), $kind);
        }
        $this->assertContains('loose', $found['no-primary-key']->data['tables']);
        $this->assertStringNotContainsString('hunter2', (string) $found->toJson());

        // The fix is one that works, and then the problem goes by itself.
        foreach (['no-primary-key', 'full-counter'] as $kind) {
            foreach (explode(";\n", $found[$kind]->data['fix']) as $sql) {
                $app->exec($sql);
            }
        }
        app(Checkup::class)->run($this->shop);
        $this->assertSame(2, Problem::query()->whereNotNull('resolved_at')->whereIn('kind', ['no-primary-key', 'full-counter'])->count());

        app(ServerCheckup::class)->run();
        $this->assertSame(1, Problem::query()->whereNull('database_id')->where('title', 'like', 'mt_stranger%')->count());
        $this->assertSame(0, Problem::query()->whereNull('database_id')->where('title', 'like', 'mt_app%')->count());
    }

    public function test_why_an_application_does_not_connect(): void
    {
        $this->shop->update(['access' => 'list']);
        $this->shop->networks()->create(['network' => '203.0.113.0/24']);
        Artisan::call('mario:sync');
        $doctor = app(Doctor::class);
        $failed = fn (array $result): array => array_values(array_map(fn (array $check): string => $check['title'], array_filter($result['checks'], fn (array $check): bool => $check['status'] === 'failed' && $check['title'] !== 'It only listens on this server')));

        $this->assertSame([], $failed($doctor->examine($this->shop, 'mt_app', '203.0.113.9', 'a-long-password-1')));
        $this->assertSame(['198.51.100.1 is not in the list of mt_shop', 'The password is wrong'], $failed($doctor->examine($this->shop, 'mt_app', '198.51.100.1', 'wrong')));
        $this->assertSame(['mt_other has no rights on mt_shop'], $failed($doctor->examine($this->shop, 'mt_other', '203.0.113.9')));
        $result = $doctor->examine($this->shop, 'mt_ap', '203.0.113.9');
        $this->assertSame('There is no database user called mt_ap', array_last($result['checks'])['title']);
        $this->assertStringContainsString('Did you mean mt_app?', array_last($result['checks'])['detail']);
    }

    public function test_refused_sign_ins_are_read_from_the_error_log(): void
    {
        $log = sys_get_temp_dir().'/mario-error-'.getmypid().'.log';
        $line = fn (string $user, string $address): string => now()->utc()->format('Y-m-d H:i:s')." 12 [Warning] Access denied for user '{$user}'@'{$address}' (using password: YES)\n";
        file_put_contents($log, $line('root', '198.51.100.7').$line('admin', '198.51.100.7').$line('mt_app', '203.0.113.9')."2026-12-28 10:00:00 0 [ERROR] Something else\n");
        config(['mario.engine.error_log' => $log]);
        $signIns = app(SignIns::class);

        $this->assertSame(3, $signIns->read());
        $this->assertSame(0, $signIns->read());
        file_put_contents($log, $line('root', '198.51.100.7'), FILE_APPEND);
        $this->assertSame(1, $signIns->read());

        $this->assertSame([['198.51.100.7', 3], ['203.0.113.9', 1]], array_map(fn (array $address): array => [$address['address'], $address['times']], $signIns->byAddress()));
        $this->assertSame(1, $signIns->of('mt_app', '203.0.113.9')['times']);
        $this->assertSame('error', $signIns->log(10, 'something')[0]['level']);
        unlink($log);
    }
}

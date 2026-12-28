<?php

namespace Tests\Feature;

use App\Copies\Backups;
use App\Copies\BackupStore;
use App\MariaDb\Copy\Dumper;
use App\MariaDb\Copy\Endpoint;
use App\MariaDb\Databases;
use App\MariaDb\Sessions;
use App\Models\Backup;
use App\Models\Database;
use App\Models\Mirror;
use App\Models\Task;
use App\Tasks\Runner;
use App\Tasks\Tasks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsesMariaDb;
use Tests\TestCase;

/**
 * Copies, restores, checks, duplicates and mirrors, on a real MariaDB.
 */
class CopiesTest extends TestCase
{
    use RefreshDatabase, UsesMariaDb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMariaDb();
    }

    private function sql(Database $database, string $sql): int|false
    {
        return app(Sessions::class)->connect($database, Sessions::FULL)->exec($sql);
    }

    /** Everything a database holds, to compare two of them. @return array<string, mixed> */
    private function contents(string $name): array
    {
        $contents = [];
        foreach ($this->server->rows('SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME', [$name]) as $table) {
            $contents[$table['TABLE_TYPE'].' '.$table['TABLE_NAME']] = $table['TABLE_TYPE'] === 'SEQUENCE' ? null : $this->server->rows("SELECT * FROM `{$name}`.`{$table['TABLE_NAME']}`");
            is_array($contents[$table['TABLE_TYPE'].' '.$table['TABLE_NAME']]) && sort($contents[$table['TABLE_TYPE'].' '.$table['TABLE_NAME']]);
        }
        foreach (['ROUTINES' => ['ROUTINE_NAME', 'ROUTINE_SCHEMA'], 'TRIGGERS' => ['TRIGGER_NAME', 'TRIGGER_SCHEMA'], 'EVENTS' => ['EVENT_NAME', 'EVENT_SCHEMA']] as $of => [$column, $schema]) {
            $contents[$of] = $this->server->column("SELECT {$column} FROM information_schema.{$of} WHERE {$schema} = ? ORDER BY 1", [$name]);
        }
        $contents['foreign keys'] = $this->server->column('SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? ORDER BY 1', [$name]);

        return $contents;
    }

    private function backup(Database $database, array $input = []): Backup
    {
        $task = app(Tasks::class)->backup($database, null, $input);
        $this->assertSame(Task::COMPLETED, $task->status, (string) $task->message);

        return Backup::query()->findOrFail($task->output['backup_id']);
    }

    public function test_a_copy_goes_back_exactly_as_it_was(): void
    {
        $shop = $this->shop();
        $before = $this->contents('mt_shop');
        $this->assertNotEmpty($before['TRIGGERS']);
        $this->assertNotEmpty($before['ROUTINES']);

        $backup = $this->backup($shop);
        $this->assertSame(3, $backup->manifest['customers']);
        $this->assertSame(hash_file('sha256', app(BackupStore::class)->absolute($backup->path)), $backup->sha256);

        $this->sql($shop, 'DELETE FROM order_lines');
        $this->sql($shop, 'DROP VIEW best_customers');
        $this->sql($shop, 'CREATE TABLE extra (id INT)');

        $task = app(Tasks::class)->restore($backup, $shop);
        $this->assertSame(Task::COMPLETED, $task->status, (string) $task->message);
        $this->assertSame($before, $this->contents('mt_shop'));

        // What was there before the restore is kept.
        $safety = Backup::query()->findOrFail($task->output['safety_backup_id']);
        $this->assertSame('safety', $safety->kind);
        $this->assertSame(0, $safety->manifest['order_lines']);
        $this->assertArrayHasKey('extra', $safety->manifest);
    }

    public function test_only_some_tables_can_go_back(): void
    {
        $shop = $this->shop();
        $backup = $this->backup($shop);
        $this->sql($shop, 'DELETE FROM log');
        $this->sql($shop, "UPDATE countries SET name = 'Changed'");

        $task = app(Tasks::class)->restore($backup, $shop, ['log']);

        $this->assertSame(Task::COMPLETED, $task->status, (string) $task->message);
        $this->assertSame((string) $backup->manifest['log'], $this->server->value('SELECT COUNT(*) FROM mt_shop.log'));
        $this->assertSame('Changed', $this->server->value('SELECT MAX(name) FROM mt_shop.countries'));

        // A table brings its own triggers back, also from an anonymized copy, where they are at the end.
        $this->sql($shop, 'DROP TRIGGER orders_log');
        app(Tasks::class)->restore($backup, $shop, ['log']);
        $this->assertSame([], $this->contents('mt_shop')['TRIGGERS']);
        foreach ([$backup, $this->backup($shop->refresh(), ['anonymize' => true])] as $copy) {
            app(Tasks::class)->restore($copy, $shop, ['orders', 'order_lines']);
        }
        app(Tasks::class)->restore($backup, $shop, ['orders']);
        $this->assertSame(['orders_log'], $this->contents('mt_shop')['TRIGGERS']);

        $task = app(Tasks::class)->restore($backup, $shop, ['nothing_like_this']);
        $this->assertSame(Task::FAILED, $task->status);
        $this->assertStringContainsString('nothing_like_this', $task->message);
        $this->assertSame('Changed', $this->server->value('SELECT MAX(name) FROM mt_shop.countries'));
    }

    public function test_a_restore_that_fails_leaves_the_database_as_it_was(): void
    {
        $shop = $this->shop();
        $before = $this->contents('mt_shop');
        $store = app(BackupStore::class);
        $path = $store->name('mt_shop');
        file_put_contents($store->create($path), gzencode("CREATE TABLE a (id INT);\nINSERT INTO `nowhere` VALUES (1);\n"));
        $broken = Backup::query()->create(['database_id' => $shop->id, 'database_name' => 'mt_shop', 'kind' => 'upload', 'path' => $path]);

        $task = app(Tasks::class)->restore($broken, $shop);

        $this->assertSame(Task::FAILED, $task->status);
        $this->assertStringContainsString('nowhere', $task->message);
        $this->assertStringContainsString('as it was before', $task->message);
        $this->assertSame($before, $this->contents('mt_shop'));
    }

    public function test_a_dump_cannot_reach_other_databases_or_the_server(): void
    {
        $shop = $this->shop();
        $this->shop('mt_other');
        $other = $this->contents('mt_other');
        $store = app(BackupStore::class);

        foreach ([
            'DROP TABLE mt_other.log;',
            "USE mt_other;\nDROP TABLE log;",
            'CREATE DATABASE mt_new;',
            "GRANT ALL ON *.* TO 'mario_{$shop->id}_full'@'localhost';",
            '\\! touch /tmp/mt_escaped',
            'system touch /tmp/mt_escaped',
            'source /etc/passwd',
            "LOAD DATA LOCAL INFILE '/etc/passwd' INTO TABLE log;",
        ] as $i => $attack) {
            $path = $store->name('mt_shop');
            file_put_contents($store->create($path), gzencode("CREATE TABLE log (id TEXT);\n{$attack}\n"));
            $backup = Backup::query()->create(['database_id' => $shop->id, 'database_name' => 'mt_shop', 'kind' => 'upload', 'path' => $path]);
            app(Tasks::class)->restore($backup, $shop);

            $this->assertSame($other, $this->contents('mt_other'), "attack {$i}");
            $this->assertFalse(app(Databases::class)->exists('mt_new'));
            $this->assertFileDoesNotExist('/tmp/mt_escaped');
        }
        $this->assertSame('0', $this->server->value("SELECT COUNT(*) FROM information_schema.USER_PRIVILEGES WHERE GRANTEE LIKE '%mario\\_{$shop->id}\\_%' AND PRIVILEGE_TYPE <> 'USAGE'"));
    }

    public function test_a_check_restores_the_copy_and_counts(): void
    {
        $shop = $this->shop();
        $good = $this->backup($shop, ['verify' => true]);
        $this->assertNotNull($good->verified_at);
        $this->assertNull($good->verify_error);

        $good->update(['manifest' => ['customers' => 999] + $good->manifest]);
        $task = app(Tasks::class)->verify($good);
        $this->assertSame(Task::FAILED, $task->status);
        $this->assertStringContainsString('customers', (string) $good->refresh()->verify_error);

        $this->assertSame([], $this->server->column("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE 'mario\\_tmp\\_%'"));
        $this->assertSame([], $this->server->column("SELECT User FROM mysql.global_priv WHERE User LIKE 'mario\\_tmp\\_%'"));
    }

    public function test_a_database_can_be_duplicated_without_personal_data(): void
    {
        $shop = $this->shop();
        $task = app(Tasks::class)->copy($shop, ['to' => 'mt_staging', 'anonymize' => true]);
        $this->assertSame(Task::COMPLETED, $task->status, (string) $task->message);

        $real = $this->contents('mt_shop');
        $copy = $this->contents('mt_staging');
        $this->assertSame(array_keys($real), array_keys($copy));
        $this->assertSame($real['foreign keys'], $copy['foreign keys']);

        $emails = array_column($real['BASE TABLE customers'], 'email');
        $invented = array_column($copy['BASE TABLE customers'], 'email');
        $this->assertSame([], array_intersect(array_filter($emails), $invented));
        $this->assertSame(count($emails), count($invented));
        $this->assertSame(array_column($real['BASE TABLE customers'], 'id'), array_column($copy['BASE TABLE customers'], 'id'));

        // A name that exists is refused, and what is there stays.
        $task = app(Tasks::class)->copy($shop, ['to' => 'mt_staging']);
        $this->assertSame(Task::FAILED, $task->status);
        $this->assertSame($copy, $this->contents('mt_staging'));
    }

    private function mirror(Database $source, array $attributes = []): Database
    {
        $database = $this->database('mt_mirror', ['kind' => Database::KIND_MIRROR]);
        Mirror::query()->create($attributes + ['database_id' => $database->id, 'source_id' => $source->id, 'rules' => Mirror::DEFAULT_RULES]);

        return $database->refresh();
    }

    public function test_a_mirror_follows_its_source_and_keeps_its_history(): void
    {
        $shop = $this->shop();
        $mirror = $this->mirror($shop);

        $task = app(Tasks::class)->refresh($mirror, 14);
        $this->assertSame(Task::COMPLETED, $task->status, (string) $task->message);
        $source = $this->contents('mt_shop');
        $copy = $this->contents('mt_mirror');
        $this->assertSame(['TRIGGERS' => [], 'EVENTS' => []] + $source, ['TRIGGERS' => $copy['TRIGGERS'], 'EVENTS' => $copy['EVENTS']] + $copy);
        $this->assertSame($source['ROUTINES'], $copy['ROUTINES']);

        $this->sql($shop, "INSERT INTO log VALUES (NOW(), 'new')");
        $this->sql($shop, 'CREATE TABLE added (id INT)');
        $this->sql($shop, 'DROP VIEW best_customers');
        app(Tasks::class)->refresh($mirror, 14);
        $this->assertSame($this->contents('mt_shop')['BASE TABLE log'], $this->contents('mt_mirror')['BASE TABLE log']);
        $this->assertArrayHasKey('BASE TABLE added', $this->contents('mt_mirror'));
        $this->assertArrayNotHasKey('VIEW best_customers', $this->contents('mt_mirror'));
        $this->assertSame(2, $mirror->backups()->where('kind', 'mirror')->count());
        $this->assertSame([], $this->server->column("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE 'mario\\_tmp\\_%'"));
    }

    public function test_a_mirror_freezes_when_its_source_loses_a_lot(): void
    {
        config(['mario.mirrors.freeze_min_rows' => 2]);
        $shop = $this->shop();
        $mirror = $this->mirror($shop);
        app(Tasks::class)->refresh($mirror, 14);
        $good = $this->contents('mt_mirror');

        $this->sql($shop, 'DROP TABLE order_lines');
        $this->sql($shop, 'DROP VIEW best_customers');
        $this->sql($shop, 'DROP TABLE orders');
        app(Tasks::class)->refresh($mirror, 14);

        $this->assertTrue($mirror->mirror->refresh()->frozen());
        $this->assertStringContainsString('tables', $mirror->mirror->frozen_reason);
        $this->assertSame($good, $this->contents('mt_mirror'));

        // Somebody looked, and it is fine.
        $task = app(Tasks::class)->refresh($mirror, 14, null, true);
        $this->assertSame(Task::COMPLETED, $task->status, (string) $task->message);
        $this->assertFalse($mirror->mirror->refresh()->frozen());
        $this->assertArrayNotHasKey('BASE TABLE orders', $this->contents('mt_mirror'));
    }

    public function test_a_mirror_can_leave_personal_data_out(): void
    {
        $shop = $this->shop();
        $mirror = $this->mirror($shop, ['anonymize' => true]);
        $task = app(Tasks::class)->refresh($mirror, 14);
        $this->assertSame(Task::COMPLETED, $task->status, (string) $task->message);

        $this->assertSame([], array_intersect(array_column($this->contents('mt_shop')['BASE TABLE customers'], 'email'), array_column($this->contents('mt_mirror')['BASE TABLE customers'], 'email')));
        $this->assertTrue($mirror->backups()->latest('id')->first()->anonymized);
        $this->assertSame([], $this->contents('mt_mirror')['TRIGGERS']);
        $this->assertNotSame([], $this->contents('mt_mirror')['ROUTINES']);
    }

    public function test_dumps_are_readable_by_the_plain_client(): void
    {
        $shop = $this->shop();
        $backup = $this->backup($shop);
        $sql = (string) gzdecode((string) file_get_contents(app(BackupStore::class)->absolute($backup->path)));
        $this->assertStringNotContainsString('DEFINER=', $sql);
        $this->assertStringContainsString('CREATE TABLE `customers`', $sql);

        $this->server->run('CREATE DATABASE mt_plain');
        $file = tempnam(sys_get_temp_dir(), 'mt');
        file_put_contents($file, $sql);
        $engine = config('mario.engine');
        exec(implode(' ', array_map(escapeshellarg(...), ['env', 'MYSQL_PWD='.$engine['password'], 'mariadb', '--no-defaults', '--user='.$engine['username'], ...($engine['socket'] !== '' ? ['--socket='.$engine['socket']] : ['--host='.$engine['host'], '--port='.$engine['port']]), 'mt_plain'])).' < '.escapeshellarg($file).' 2>&1', $out, $status);
        unlink($file);
        $this->assertSame(0, $status, implode("\n", $out));
        $this->assertSame($this->contents('mt_shop'), $this->contents('mt_plain'));
    }

    public function test_a_task_runs_once_and_can_be_cancelled(): void
    {
        config(['mario.tasks.inline' => false, 'mario.tasks.concurrency' => 0]);
        $shop = $this->shop();
        $task = Task::query()->create(['kind' => 'backup', 'database_id' => $shop->id, 'database_name' => 'mt_shop', 'input' => ['kind' => 'manual'], 'status' => Task::PENDING]);
        $task->forceFill(['launched_at' => now()])->save();

        $task->forceFill(['cancel_requested_at' => now()])->save();
        app(Runner::class)->run($task);
        $this->assertSame(Task::CANCELLED, $task->refresh()->status);
        $this->assertSame(0, Backup::query()->count());
        $this->assertSame([], glob(app(BackupStore::class)->root().'/mt_shop/*') ?: []);

        app(Runner::class)->run($task);
        $this->assertSame(Task::CANCELLED, $task->refresh()->status);
    }

    public function test_what_expired_goes_but_never_the_last_copy(): void
    {
        $shop = $this->shop();
        $old = $this->backup($shop, ['kind' => 'scheduled', 'keep_days' => 1]);
        $pinned = $this->backup($shop, ['kind' => 'scheduled', 'keep_days' => 1]);
        $pinned->update(['pinned' => true]);
        $last = $this->backup($shop, ['kind' => 'scheduled', 'keep_days' => 1]);
        $file = app(BackupStore::class)->absolute($old->path);
        $this->assertFileExists($file);

        $this->travel(3)->days();
        app(Backups::class)->expire();

        $this->assertModelMissing($old);
        $this->assertFileDoesNotExist($file);
        $this->assertModelExists($pinned);
        $this->assertModelExists($last);
    }

    public function test_a_dump_of_everything_types_can_be(): void
    {
        $shop = $this->database();
        $this->sql($shop, "CREATE TABLE t (id INT PRIMARY KEY, b BLOB, bits BIT(12), g POINT, j JSON, u UUID, i INET6, d DECIMAL(30,10), f DOUBLE, y YEAR, tm TIME(3), ts TIMESTAMP(6) NULL, e ENUM('a','b\\'c'), s SET('x','y'), txt TEXT, v INT AS (id * 2) VIRTUAL, p INT AS (id + 1) STORED, inv INT INVISIBLE DEFAULT 5)");
        $this->sql($shop, "INSERT INTO t (id, b, bits, g, j, u, i, d, f, y, tm, ts, e, s, txt, inv) VALUES (1, 0x00FF270A0D1A5C22, b'101010101010', POINT(1.5, -2), '{\"a\": \"ü\\\\n\"}', UUID(), '::ffff:1.2.3.4', 12345678901234567890.0123456789, 1.0E-300, 2024, '-838:59:59.001', '2024-03-31 02:30:00.123456', 'b\\'c', 'x,y', 'riga 1\\nDELIMITER ;;\\n-- due \\\\ \\'tre\\' 🎉', 9), (2, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', '', NULL)");
        $hash = fn (string $name): array => $this->server->rows("SELECT id, HEX(b), bits + 0, ST_AsText(g), j, u, i, d, f, y, tm, ts, e, s, txt, v, p, inv FROM {$name}.t ORDER BY id");
        $before = $hash('mt_shop');

        // Rows longer than what is read at once, and hundreds of columns before the first one.
        $this->sql($shop, 'CREATE TABLE wide ('.implode(', ', array_map(fn (int $i): string => "column_with_a_long_name_{$i} INT DEFAULT {$i}", range(1, 400))).', big LONGTEXT, hidden INT INVISIBLE)');
        for ($i = 0; $i < 4; $i++) {
            $this->sql($shop, "INSERT INTO wide (big) VALUES (REPEAT('(a),\\n(b)', 300000)), ('x'), (REPEAT('y', 70000))");
        }

        $backup = $this->backup($shop, ['verify' => true]);
        $this->assertSame(12, $backup->manifest['wide']);
        $this->assertNull($backup->verify_error);
        $this->sql($shop, 'DELETE FROM t');
        $task = app(Tasks::class)->restore($backup, $shop);

        $this->assertSame(Task::COMPLETED, $task->status, (string) $task->message);
        $this->assertSame($before, $hash('mt_shop'));
        $this->assertInstanceOf(Dumper::class, app(Dumper::class));
        $this->assertInstanceOf(Endpoint::class, Endpoint::server('mt_shop'));
    }
}

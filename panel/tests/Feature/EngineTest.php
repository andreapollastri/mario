<?php

namespace Tests\Feature;

use App\MariaDb\AccountSync;
use App\MariaDb\Databases;
use App\MariaDb\EngineException;
use App\MariaDb\Sessions;
use App\MariaDb\Sql;
use App\Metrics\DatabaseMetrics;
use App\Models\Database;
use App\Models\DbUser;
use App\Models\RetiredAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use Tests\Concerns\UsesMariaDb;
use Tests\TestCase;

/**
 * Databases, users, rights and networks, on a real MariaDB.
 */
class EngineTest extends TestCase
{
    use RefreshDatabase, UsesMariaDb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMariaDb();
    }

    /** @param  array<string, mixed>  $attributes */
    private function user(string $name, array $grants = [], array $attributes = []): DbUser
    {
        $user = DbUser::query()->create($attributes + ['name' => $name, 'password_hash' => Sql::passwordHash('secret-'.$name), 'require_tls' => false]);
        foreach ($grants as $database => $scope) {
            $user->grants()->create(['database_id' => Database::query()->where('name', $database)->sole()->id, 'scope' => $scope]);
        }
        app(AccountSync::class)->syncUser($user);

        return $user;
    }

    /** @return list<string> databases an account on a host has rights on */
    private function rights(string $user, string $host): array
    {
        $names = $this->server->column('SELECT DISTINCT TABLE_SCHEMA FROM information_schema.SCHEMA_PRIVILEGES WHERE GRANTEE = ? ORDER BY 1', ["'{$user}'@'{$host}'"]);

        return array_map(fn (?string $name): string => str_replace('\\_', '_', (string) $name), $names);
    }

    public function test_each_network_is_an_account_with_the_databases_reached_from_there(): void
    {
        $this->database('mt_shop', ['access' => 'list', 'networks' => ['203.0.113.0/24' => 'Office']]);
        $this->database('mt_blog', ['access' => 'list', 'networks' => ['203.0.113.9' => null]]);
        $this->database('mt_private');
        $this->user('mt_app', ['mt_shop' => 'full', 'mt_blog' => 'read', 'mt_private' => 'write']);

        $this->assertSame(['mt_blog', 'mt_shop'], $this->rights('mt_app', '203.0.113.9'));
        $this->assertSame(['mt_shop'], $this->rights('mt_app', '203.0.113.0/255.255.255.248'));
        $this->assertSame(['mt_blog', 'mt_private', 'mt_shop'], $this->rights('mt_app', 'localhost'));
        $this->assertNotContains('%', $this->hosts('mt_app'));

        // The list changes: accounts of the old networks go, the new ones come.
        app(Databases::class)->setAccess(Database::query()->where('name', 'mt_shop')->sole(), 'any', []);
        $this->assertSame(['%', '127.0.0.1', '203.0.113.9', '::1', 'localhost'], $this->hosts('mt_app'));
        $this->assertSame(['mt_shop'], $this->rights('mt_app', '%'));
    }

    public function test_scopes_mean_what_they_say(): void
    {
        $this->shop();
        foreach (['read', 'append', 'write', 'full'] as $scope) {
            $this->user('mt_'.$scope, ['mt_shop' => $scope]);
        }

        $can = function (string $scope, string $sql): bool {
            try {
                $this->signIn('mt_'.$scope, 'secret-mt_'.$scope, 'mt_shop')->exec($sql);

                return true;
            } catch (PDOException) {
                return false;
            }
        };

        $this->assertTrue($can('read', 'SELECT 1 FROM customers'));
        $this->assertFalse($can('read', "INSERT INTO countries VALUES ('ES', 'Spain')"));
        $this->assertTrue($can('append', "INSERT INTO countries VALUES ('ES', 'Spain')"));
        $this->assertFalse($can('append', 'DELETE FROM log'));
        $this->assertTrue($can('write', "UPDATE countries SET name = 'España' WHERE code = 'ES'"));
        $this->assertFalse($can('write', 'CREATE TABLE notes (id INT)'));
        $this->assertTrue($can('full', 'CREATE TABLE notes (id INT)'));
        $this->assertFalse($can('full', 'CREATE DATABASE mt_other'));
        $this->assertFalse($can('full', "GRANT SELECT ON mt_shop.* TO 'mt_read'@'localhost'"));
    }

    public function test_an_underscore_in_a_name_is_not_a_wildcard(): void
    {
        $this->database('mt_a_b');
        $this->server->run('CREATE DATABASE mt_axb');
        $this->user('mt_app', ['mt_a_b' => 'full']);

        $this->assertNotNull($this->signIn('mt_app', 'secret-mt_app', 'mt_a_b'));
        $this->assertNull($this->signIn('mt_app', 'secret-mt_app', 'mt_axb'));
    }

    public function test_losing_a_right_closes_the_connections_that_had_it(): void
    {
        $database = $this->shop();
        $user = $this->user('mt_app', ['mt_shop' => 'write']);
        $other = $this->user('mt_other', ['mt_shop' => 'write']);
        $connection = $this->signIn('mt_app', 'secret-mt_app', 'mt_shop');
        $untouched = $this->signIn('mt_other', 'secret-mt_other', 'mt_shop');

        $user->grants()->update(['scope' => 'read']);
        app(AccountSync::class)->syncUser($user->refresh());

        $this->assertSame('1', (string) $untouched->query('SELECT 1')->fetchColumn());
        try {
            $connection->query('SELECT 1');
            $this->fail('The connection kept the rights it came in with.');
        } catch (PDOException) {
        }

        // Giving more closes nothing.
        $other->grants()->update(['scope' => 'full']);
        app(AccountSync::class)->syncUser($other->refresh());
        $this->assertSame('1', (string) $untouched->query('SELECT 1')->fetchColumn());
        $this->assertNotNull($database);
    }

    public function test_a_locked_user_a_new_password_and_a_deleted_user(): void
    {
        $this->database();
        $user = $this->user('mt_app', ['mt_shop' => 'full']);
        $this->assertNotNull($this->signIn('mt_app', 'secret-mt_app', 'mt_shop'));

        $user->update(['locked' => true]);
        app(AccountSync::class)->syncUser($user);
        $this->assertNull($this->signIn('mt_app', 'secret-mt_app', 'mt_shop'));

        $user->update(['locked' => false, 'password_hash' => Sql::passwordHash('another')]);
        app(AccountSync::class)->syncUser($user);
        $this->assertNull($this->signIn('mt_app', 'secret-mt_app', 'mt_shop'));
        $this->assertNotNull($this->signIn('mt_app', 'another', 'mt_shop'));

        app(AccountSync::class)->dropUser('mt_app');
        $this->assertSame([], $this->hosts('mt_app'));
    }

    public function test_from_outside_tls_is_required(): void
    {
        $this->database('mt_shop', ['access' => 'any']);
        $this->user('mt_app', ['mt_shop' => 'full'], ['require_tls' => true, 'max_connections' => 7]);

        $priv = json_decode((string) $this->server->value("SELECT Priv FROM mysql.global_priv WHERE User = 'mt_app' AND Host = '%'"), true);
        $this->assertSame([1, 7], [$priv['ssl_type'], $priv['max_user_connections']]);
        $local = json_decode((string) $this->server->value("SELECT Priv FROM mysql.global_priv WHERE User = 'mt_app' AND Host = 'localhost'"), true);
        $this->assertSame(0, $local['ssl_type'] ?? 0);
    }

    public function test_over_the_size_limit_a_database_can_only_shrink(): void
    {
        $database = $this->shop('mt_shop', ['size_limit' => 1]);
        $this->user('mt_app', ['mt_shop' => 'full']);
        $this->assertTrue($database->refresh()->over_limit);

        $app = $this->signIn('mt_app', 'secret-mt_app', 'mt_shop');
        $this->assertSame(1, $app->exec("DELETE FROM log WHERE message = 'order 1'"));
        try {
            $app->exec("INSERT INTO log VALUES (NOW(), 'more')");
            $this->fail('It still grows.');
        } catch (PDOException $e) {
            $this->assertStringContainsString('denied', $e->getMessage());
        }

        $database->update(['size_limit' => null]);
        app(Databases::class)->applyLimit($database);
        $this->signIn('mt_app', 'secret-mt_app', 'mt_shop')->exec("INSERT INTO log VALUES (NOW(), 'more')");
        $this->assertFalse($database->refresh()->over_limit);
    }

    public function test_the_accounts_of_the_panel_cannot_leave_their_database(): void
    {
        $shop = $this->shop();
        $this->database('mt_blog');
        $session = app(Sessions::class)->open($shop, Sessions::FULL);

        $this->assertSame('3', (string) $session->query('SELECT COUNT(*) FROM customers')->fetchColumn());
        foreach (['USE mt_blog', 'SELECT * FROM mysql.global_priv', "SELECT 1 INTO OUTFILE '/tmp/mt_out'", 'SET GLOBAL max_connections = 5', 'CREATE DATABASE mt_new', "LOAD DATA LOCAL INFILE '/etc/passwd' INTO TABLE log"] as $sql) {
            try {
                $session->exec($sql);
                $this->fail("It could run: {$sql}");
            } catch (PDOException) {
            }
        }

        $reader = app(Sessions::class)->open($shop, Sessions::READ);
        $this->expectException(PDOException::class);
        $reader->exec('DELETE FROM log');
    }

    public function test_an_account_that_owns_a_view_is_kept_locked_until_the_view_goes(): void
    {
        $this->shop('mt_shop', ['access' => 'list', 'networks' => ['127.0.0.1' => null, '203.0.113.9' => null]]);
        $this->user('mt_app', ['mt_shop' => 'full']);
        $this->server->run("CREATE DEFINER='mt_app'@'203.0.113.9' VIEW mt_shop.names AS SELECT first_name FROM mt_shop.customers");

        app(Databases::class)->setAccess(Database::query()->sole(), 'none', []);
        $this->assertContains('203.0.113.9', $this->hosts('mt_app'));
        $this->assertSame(1, RetiredAccount::query()->count());
        $this->assertSame('3', $this->server->value('SELECT COUNT(*) FROM mt_shop.names'));

        $this->server->run('DROP VIEW mt_shop.names');
        app(AccountSync::class)->dropRetired();
        $this->assertNotContains('203.0.113.9', $this->hosts('mt_app'));
        $this->assertSame(0, RetiredAccount::query()->count());
    }

    public function test_dropping_a_database_takes_its_accounts_and_rights(): void
    {
        $shop = $this->shop();
        $this->database('mt_blog');
        $this->user('mt_app', ['mt_shop' => 'full', 'mt_blog' => 'full']);
        $this->user('mt_everywhere', [], ['all_scope' => 'read']);
        $this->assertSame(['mt_blog', 'mt_shop'], $this->rights('mt_everywhere', 'localhost'));

        app(Databases::class)->drop($shop);

        $this->assertFalse(app(Databases::class)->exists('mt_shop'));
        $this->assertSame(['mt_blog'], $this->rights('mt_app', 'localhost'));
        $this->assertSame(['mt_blog'], $this->rights('mt_everywhere', 'localhost'));
        $this->assertSame([], $this->server->column("SELECT User FROM mysql.global_priv WHERE User LIKE 'mario\\_{$shop->id}\\_%'"));
    }

    public function test_a_database_of_the_server_can_be_adopted(): void
    {
        $this->server->run('CREATE DATABASE mt_old');
        $this->assertContains('mt_old', app(Databases::class)->unmanaged());

        app(Databases::class)->register(['name' => 'mt_old']);
        $this->assertNotContains('mt_old', app(Databases::class)->unmanaged());
        $this->assertNotContains('mysql', app(Databases::class)->unmanaged());
    }

    public function test_names_that_exist_are_refused_in_words(): void
    {
        $this->database();
        $this->expectException(EngineException::class);
        $this->expectExceptionMessage('database exists');
        $this->database();
    }

    public function test_the_metrics_follow_the_databases(): void
    {
        $shop = $this->shop();
        $this->artisan('mario:metrics')->assertSuccessful();
        app(Sessions::class)->open($shop, Sessions::FULL)->exec("INSERT INTO log VALUES (NOW(), 'one more')");
        app(Sessions::class)->close();
        $this->artisan('mario:metrics')->assertSuccessful();

        $series = app(DatabaseMetrics::class)->series('mt_shop', '24h', now());
        $this->assertGreaterThan(0, collect($series['points'])->max('bytes'));
        $this->assertInstanceOf(PDO::class, $this->server->pdo());
    }

    public function test_the_metrics_of_many_databases_add_up(): void
    {
        $now = Carbon::parse('2026-03-10 12:02:00', 'UTC');
        $row = fn (string $database, string $at, int $bytes, int $connections, int $reads, int $writes, string $resolution = DatabaseMetrics::FINE): bool => DB::table('database_metrics')->insert(['database' => $database, 'resolution' => $resolution, 'at' => $at, 'bytes' => $bytes, 'tables' => 1, 'connections' => $connections, 'reads' => $reads, 'writes' => $writes]);
        $row('mt_a', '2026-03-10 11:45:00', 100, 2, 10, 1);
        $row('mt_b', '2026-03-10 11:45:00', 1000, 3, 0, 50);
        $row('mt_a', '2026-03-10 11:50:00', 150, 1, 5, 0);
        $row('mt_b', '2026-03-10 11:50:00', 1000, 1, 0, 0);
        $row('mt_c', '2026-03-10 11:50:00', 9000, 9, 900, 900);
        $row('mt_a', '2026-03-10 12:00:00', 90, 4, 1, 1);
        $row('mt_b', '2026-03-10 12:00:00', 1000, 0, 0, 0);
        $metrics = app(DatabaseMetrics::class);

        // Three moments in two steps of a quarter: rows are summed, connections are the peak, the size is the last.
        $both = $metrics->series(['mt_a', 'mt_b'], '24h', $now);
        [$first, $second] = array_slice($both['points'], -2);
        $this->assertSame([15, 51, 5, 1150], [$first['reads'], $first['writes'], $first['connections'], $first['bytes']]);
        $this->assertSame([1, 1, 4, 1090], [$second['reads'], $second['writes'], $second['connections'], $second['bytes']]);
        $this->assertSame(['reads' => 16, 'writes' => 52], $both['totals']);
        $this->assertSame(-60, $metrics->series('mt_a', '24h', $now)['growth']);
        $this->assertNull($metrics->series([], '24h', $now)['growth']);

        $this->assertSame(['mt_b' => ['reads' => 0, 'writes' => 50], 'mt_a' => ['reads' => 16, 'writes' => 2]], $metrics->busiest(['mt_a', 'mt_b', 'mt_quiet'], '24h', $now, 5));
        $this->assertSame(['mt_b'], array_keys($metrics->busiest(['mt_a', 'mt_b'], '24h', $now, 1)));
        $this->assertSame([], $metrics->busiest([], '24h', $now, 5));
    }
}

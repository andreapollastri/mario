<?php

namespace Tests\Concerns;

use App\MariaDb\Copy\Endpoint;
use App\MariaDb\Copy\Loader;
use App\MariaDb\Databases;
use App\MariaDb\Server;
use App\MariaDb\Sessions;
use App\MariaDb\Sql;
use App\Models\Database;
use Illuminate\Support\Facades\File;
use PDO;
use PDOException;

/**
 * Tests against a real MariaDB: `MARIO_TEST_DB_SOCKET` (or `_HOST` and `_PORT`), `_USERNAME` and
 * `_PASSWORD` of an account that may do everything. Without one they are skipped. Databases and users
 * of the tests start with `mt_`; the accounts the panel makes for itself are removed too.
 */
trait UsesMariaDb
{
    protected Server $server;

    protected function setUpMariaDb(): void
    {
        config([
            'mario.engine.socket' => getenv('MARIO_TEST_DB_SOCKET') ?: (getenv('MARIO_TEST_DB_HOST') ? '' : '/run/mysqld/mysqld.sock'),
            'mario.engine.host' => getenv('MARIO_TEST_DB_HOST') ?: '127.0.0.1',
            'mario.engine.port' => (int) (getenv('MARIO_TEST_DB_PORT') ?: 3306),
            'mario.engine.username' => getenv('MARIO_TEST_DB_USERNAME') ?: 'root',
            'mario.engine.password' => getenv('MARIO_TEST_DB_PASSWORD') ?: '',
            'mario.backups.path' => $path = sys_get_temp_dir().'/mario-test-'.getmypid(),
            'mario.backups.min_free_bytes' => 0,
            'mario.networks.allow_loopback' => true,
        ]);

        $this->server = app(Server::class);
        if (! $this->server->reachable()) {
            if (getenv('MARIO_TEST_DB_REQUIRED')) {
                $this->fail('MariaDB does not answer.');
            }
            $this->markTestSkipped('No MariaDB server to test against.');
        }

        $this->cleanMariaDb();
        $this->beforeApplicationDestroyed(function () use ($path): void {
            $this->cleanMariaDb();
            File::deleteDirectory($path);
        });
    }

    private function cleanMariaDb(): void
    {
        app(Sessions::class)->close();
        foreach ($this->server->column("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE 'mt\\_%' OR SCHEMA_NAME LIKE 'mario\\_tmp\\_%'") as $name) {
            $this->server->run('DROP DATABASE IF EXISTS '.Sql::id((string) $name));
        }
        foreach ($this->server->rows("SELECT User, Host FROM mysql.global_priv WHERE User LIKE 'mt\\_%' OR User LIKE 'mario\\_%'") as $account) {
            $this->server->run('DROP USER IF EXISTS '.Sql::account((string) $account['User'], (string) $account['Host']));
        }
    }

    /** @param  array<string, mixed>  $input */
    protected function database(string $name = 'mt_shop', array $input = []): Database
    {
        return app(Databases::class)->create(['name' => $name] + $input);
    }

    /** The database with the tables, rows, views, routines and triggers of tests/Fixtures/shop.sql. */
    protected function shop(string $name = 'mt_shop', array $input = []): Database
    {
        $database = $this->database($name, $input);
        app(Loader::class)->load(base_path('tests/Fixtures/shop.sql'), Endpoint::confined($database));
        app(Databases::class)->measure($database);

        return $database;
    }

    /** Sign in to MariaDB like an application would. Null when it is refused. */
    protected function signIn(string $user, string $password, ?string $database = null, string $host = '127.0.0.1', bool $tls = false): ?PDO
    {
        try {
            return new PDO("mysql:host={$host};port=".config('mario.engine.port').($database !== null ? ";dbname={$database}" : ''), $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
        } catch (PDOException) {
            return null;
        }
    }

    /** @return list<string> hosts of the accounts of a user */
    protected function hosts(string $user): array
    {
        return $this->server->column('SELECT Host FROM mysql.global_priv WHERE User = ? ORDER BY Host', [$user]);
    }
}

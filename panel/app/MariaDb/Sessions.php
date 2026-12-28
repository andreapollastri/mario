<?php

namespace App\MariaDb;

use App\Models\Database;
use PDO;

/**
 * The sessions of the panel inside one database: the data browser, the SQL console, restores.
 *
 * Each database has accounts of its own for them, on the socket only, with rights on that database and
 * nothing else on the server: whatever somebody types in the console, it cannot leave the database.
 * Their passwords are derived from the key of the panel and never stored.
 */
class Sessions
{
    public const string READ = 'read';

    public const string WRITE = 'write';

    /** Also the definer of the views and routines a restore creates. */
    public const string FULL = 'full';

    /** @var array<string, PDO> */
    private array $open = [];

    public function __construct(private Server $server, private AccountSync $accounts) {}

    /** @param  array<string, string>  $settings  session variables */
    public function open(Database $database, string $level = self::READ, bool $buffered = true, array $settings = []): PDO
    {
        $key = $database->id.$level.($buffered ? 'b' : 'u').json_encode($settings);

        return $this->open[$key] ??= $this->connect($database, $level, $buffered, $settings);
    }

    /** @param  array<string, string>  $settings */
    public function connect(Database $database, string $level, bool $buffered = true, array $settings = []): PDO
    {
        // A mirror only changes when it is refreshed.
        if ($database->isMirror() && $level !== self::READ) {
            throw new EngineException("{$database->name} is a mirror: only its source changes it.");
        }

        [$user, $password] = $this->credentials($database, $level);

        try {
            $pdo = $this->server->connect($user, $password, $database->name, $buffered);
        } catch (EngineException $e) {
            // 1045, 1044: no such account, or without its rights. Made again, then once more.
            if (! in_array($e->getCode(), [1044, 1045], true)) {
                throw $e;
            }
            $this->ensure($database);
            $pdo = $this->server->connect($user, $password, $database->name, $buffered);
        }

        foreach ($settings as $name => $value) {
            $pdo->exec('SET SESSION '.preg_replace('/\W/', '', $name).' = '.(is_numeric($value) ? $value : Sql::str($value)));
        }

        return $pdo;
    }

    /** @return array{0: string, 1: string} */
    public function credentials(Database $database, string $level): array
    {
        $user = "mario_{$database->id}_{$level}";

        return [$user, substr(hash_hmac('sha256', 'mariadb|'.$user, (string) config('app.key')), 0, 40)];
    }

    /** The accounts of the panel for a database, as they should be. */
    public function ensure(Database $database): void
    {
        foreach ([self::READ => Scope::Read, self::WRITE => Scope::Write, self::FULL => Scope::Full] as $level => $scope) {
            [$user, $password] = $this->credentials($database, $level);
            $account = Sql::account($user, 'localhost');
            $this->server->run("CREATE USER IF NOT EXISTS {$account}");
            $this->server->run("ALTER USER {$account} IDENTIFIED BY PASSWORD ".Sql::str(Sql::passwordHash($password)).' ACCOUNT UNLOCK');
            $this->accounts->syncGrants($user, 'localhost', [$database->name => $scope->privileges()]);
        }
    }

    public function forget(Database $database): void
    {
        $this->close();
        foreach ([self::READ, self::WRITE, self::FULL] as $level) {
            $this->server->run('DROP USER IF EXISTS '.Sql::account("mario_{$database->id}_{$level}", 'localhost'));
        }
    }

    public function close(): void
    {
        $this->open = [];
    }
}

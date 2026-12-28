<?php

namespace App\MariaDb;

use Illuminate\Support\Facades\Cache;
use PDO;
use Pdo\Mysql;
use PDOException;
use Throwable;

/**
 * The MariaDB server, signed in as the account of the panel: databases, accounts, grants, sizes.
 * The rows of a database are never read or written from here (see Sessions).
 */
class Server
{
    public const array SYSTEM_DATABASES = ['mysql', 'information_schema', 'performance_schema', 'sys'];

    private ?PDO $pdo = null;

    public function pdo(): PDO
    {
        return $this->pdo ??= $this->connect((string) config('mario.engine.username'), (string) config('mario.engine.password'));
    }

    /**
     * A new session on this server, over the socket when there is one.
     */
    public function connect(string $username, #[\SensitiveParameter] string $password, ?string $database = null, bool $buffered = true): PDO
    {
        $socket = (string) config('mario.engine.socket');
        $dsn = 'mysql:'.($socket !== '' ? 'unix_socket='.$socket : 'host='.config('mario.engine.host').';port='.(int) config('mario.engine.port'))
            .';charset=utf8mb4'.($database !== null ? ';dbname='.$database : '');

        try {
            return new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => true,
                PDO::ATTR_STRINGIFY_FETCHES => true,
                PDO::ATTR_TIMEOUT => 10,
                Mysql::ATTR_USE_BUFFERED_QUERY => $buffered,
                Mysql::ATTR_MULTI_STATEMENTS => false,
                Mysql::ATTR_LOCAL_INFILE => false,
                // UPDATE says how many rows it matched, not how many changed.
                Mysql::ATTR_FOUND_ROWS => true,
            ]);
        } catch (PDOException $e) {
            throw new EngineException(self::explain($e), (int) ($e->errorInfo[1] ?? $e->getCode()), $e);
        }
    }

    public function disconnect(): void
    {
        $this->pdo = null;
    }

    public function run(string $sql): int
    {
        return $this->attempt(fn (): int => (int) $this->pdo()->exec($sql));
    }

    /**
     * @param  list<scalar|null>  $params
     * @return list<array<string, string|null>>
     */
    public function rows(string $sql, array $params = []): array
    {
        return $this->attempt(function () use ($sql, $params): array {
            $statement = $this->pdo()->prepare($sql);
            $statement->execute($params);

            return $statement->fetchAll();
        });
    }

    /**
     * The first column of every row.
     *
     * @param  list<scalar|null>  $params
     * @return list<string|null>
     */
    public function column(string $sql, array $params = []): array
    {
        return array_map(fn (array $row) => reset($row), $this->rows($sql, $params));
    }

    /** @param  list<scalar|null>  $params */
    public function value(string $sql, array $params = []): ?string
    {
        $row = $this->rows($sql, $params)[0] ?? null;

        return $row === null ? null : reset($row);
    }

    public function reachable(): bool
    {
        try {
            return $this->value('SELECT 1') === '1';
        } catch (Throwable) {
            return false;
        }
    }

    /** "11.8.6" */
    public function version(): string
    {
        return (string) preg_replace('/^(?:5\.5\.5-)?(\d+\.\d+\.\d+).*$/', '$1', (string) $this->value('SELECT VERSION()'));
    }

    /**
     * What the dashboard says about the server, remembered for a few seconds.
     *
     * @return array{version: string, uptime: int, connections: int, max_connections: int, queries: int, slow_queries: int, buffer_pool: int, buffer_pool_used: int, buffer_pool_hit: float|null, tls: bool}
     */
    public function status(): array
    {
        return Cache::remember('mario.engine.status', 10, function (): array {
            $names = ['Uptime', 'Threads_connected', 'Questions', 'Slow_queries', 'Innodb_buffer_pool_bytes_data', 'Innodb_buffer_pool_reads', 'Innodb_buffer_pool_read_requests'];
            $status = array_column($this->rows("SHOW GLOBAL STATUS WHERE Variable_name IN ('".implode("','", $names)."')"), 'Value', 'Variable_name');
            $variables = array_column($this->rows("SHOW GLOBAL VARIABLES WHERE Variable_name IN ('max_connections','innodb_buffer_pool_size','have_ssl')"), 'Value', 'Variable_name');
            $requests = (float) ($status['Innodb_buffer_pool_read_requests'] ?? 0);

            return [
                'version' => $this->version(),
                'uptime' => (int) ($status['Uptime'] ?? 0),
                'connections' => (int) ($status['Threads_connected'] ?? 0),
                'max_connections' => (int) ($variables['max_connections'] ?? 0),
                'queries' => (int) ($status['Questions'] ?? 0),
                'slow_queries' => (int) ($status['Slow_queries'] ?? 0),
                'buffer_pool' => (int) ($variables['innodb_buffer_pool_size'] ?? 0),
                'buffer_pool_used' => (int) ($status['Innodb_buffer_pool_bytes_data'] ?? 0),
                // Just started, it reads the tables back into memory: that says nothing yet.
                'buffer_pool_hit' => $requests > 10000 ? round(max(0, 1 - (float) ($status['Innodb_buffer_pool_reads'] ?? 0) / $requests) * 100, 2) : null,
                'tls' => ($variables['have_ssl'] ?? '') === 'YES',
            ];
        });
    }

    /**
     * An error of the server in one line, without the SQLSTATE noise.
     */
    public static function explain(Throwable $e): string
    {
        $message = $e instanceof PDOException && isset($e->errorInfo[2]) ? (string) $e->errorInfo[2] : $e->getMessage();
        $message = (string) preg_replace('/^SQLSTATE\[\w+\](?: \[\d+\])?:?\s*/', '', $message);

        return match (true) {
            str_contains($message, "Can't connect"), str_contains($message, 'No such file or directory'), str_contains($message, 'Connection refused') => 'MariaDB does not answer on this server.',
            default => mb_strimwidth(trim($message), 0, 600, '…'),
        };
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function attempt(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (PDOException $e) {
            // A session closed while a long task ran elsewhere: once more, on a new one.
            if (in_array($e->errorInfo[1] ?? null, [2006, 2013], true)) {
                $this->disconnect();

                try {
                    return $callback();
                } catch (PDOException $again) {
                    $e = $again;
                }
            }

            throw new EngineException(self::explain($e), (int) ($e->errorInfo[1] ?? 0), $e);
        }
    }
}

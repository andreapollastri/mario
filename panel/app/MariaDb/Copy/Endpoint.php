<?php

namespace App\MariaDb\Copy;

use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\MariaDb\Sessions;
use App\MariaDb\Sql;
use App\Models\Connection;
use App\Models\Database;
use PDO;
use Pdo\Mysql;
use PDOException;

/**
 * One database to read from or write to with the command-line clients: here, over the socket, or on
 * another MariaDB or MySQL server. Passwords go to the clients in a file only they can read, never on
 * the command line.
 */
final class Endpoint
{
    /**
     * @param  array<string, string|int|null>  $options  the [client] section
     */
    private function __construct(
        public readonly string $database,
        private readonly array $options,
        public readonly bool $local,
    ) {}

    /** Any database of this server, as the account of the panel: for reading everything in it. */
    public static function server(string $database): self
    {
        return new self($database, self::here((string) config('mario.engine.username'), (string) config('mario.engine.password')), true);
    }

    /** A database as an account that can touch nothing else: for running a file of SQL. */
    public static function confined(Database $database, ?string $name = null): self
    {
        [$user, $password] = app(Sessions::class)->credentials($database, Sessions::FULL);

        return new self($name ?? $database->name, self::here($user, $password), true);
    }

    public static function as(string $user, #[\SensitiveParameter] string $password, string $database): self
    {
        return new self($database, self::here($user, $password), true);
    }

    public static function remote(Connection $connection, string $database): self
    {
        return new self($database, [
            'host' => $connection->host(),
            'port' => $connection->port(),
            'user' => (string) $connection->username,
            'password' => (string) $connection->secret,
            'protocol' => 'tcp',
            ...match ($connection->tls) {
                'off' => ['skip-ssl' => null],
                'encrypt' => ['ssl' => null, 'skip-ssl-verify-server-cert' => null],
                default => ['ssl' => null, 'ssl-verify-server-cert' => null],
            },
        ], false);
    }

    /** @return array<string, string|int|null> */
    private static function here(string $user, #[\SensitiveParameter] string $password): array
    {
        $socket = (string) config('mario.engine.socket');

        return [
            // The certificate is the one of the public name: on this server there is nothing to check it against.
            ...($socket !== '' ? ['socket' => $socket, 'skip-ssl' => null] : ['host' => (string) config('mario.engine.host'), 'port' => (int) config('mario.engine.port'), 'protocol' => 'tcp', 'skip-ssl-verify-server-cert' => null]),
            'user' => $user,
            'password' => $password,
        ];
    }

    /**
     * Run something with the options file of this endpoint; the file is gone afterwards.
     *
     * @template T
     *
     * @param  callable(string $file): T  $callback
     * @return T
     */
    public function withOptionsFile(callable $callback): mixed
    {
        $file = tempnam(sys_get_temp_dir(), 'mario-');
        if ($file === false) {
            throw new EngineException('A temporary file could not be written.');
        }

        try {
            chmod($file, 0600);
            $lines = ['[client]', 'default-character-set=utf8mb4'];
            foreach ($this->options as $name => $value) {
                $lines[] = $value === null ? $name : $name.'="'.addcslashes((string) $value, "\\\"\n\r\t").'"';
            }
            file_put_contents($file, implode("\n", $lines)."\n");

            return $callback($file);
        } finally {
            @unlink($file);
        }
    }

    /** A session of its own on this database. */
    public function pdo(bool $buffered = true): PDO
    {
        if ($this->local) {
            return app(Server::class)->connect((string) $this->options['user'], (string) $this->options['password'], $this->database, $buffered);
        }

        try {
            return $this->connect($this->database, $buffered);
        } catch (PDOException $e) {
            throw new EngineException($this->describe(Server::explain($e)), (int) ($e->errorInfo[1] ?? 0), $e);
        }
    }

    /**
     * The database on the other server, made if it is not there and the account may make it.
     *
     * @throws EngineException
     */
    public function ensure(): void
    {
        try {
            $this->connect($this->database, true);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? $e->getCode()) === 1049) {
                try {
                    $this->connect(null, true)->exec('CREATE DATABASE IF NOT EXISTS '.Sql::id($this->database).' CHARACTER SET utf8mb4');

                    return;
                } catch (PDOException) {
                    // The first answer says it better: there is no such database, and this account cannot make it.
                }
            }

            throw new EngineException($this->describe(Server::explain($e)), (int) ($e->errorInfo[1] ?? 0), $e);
        }
    }

    private function connect(?string $database, bool $buffered): PDO
    {
        return new PDO("mysql:host={$this->options['host']};port={$this->options['port']};".($database !== null ? 'dbname='.str_replace(';', ';;', $database).';' : '').'charset=utf8mb4', (string) $this->options['user'], (string) $this->options['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => true,
            PDO::ATTR_TIMEOUT => 10,
            Mysql::ATTR_USE_BUFFERED_QUERY => $buffered,
            Mysql::ATTR_LOCAL_INFILE => false,
            ...(array_key_exists('skip-ssl', $this->options) ? [] : [
                Mysql::ATTR_SSL_CA => is_file('/etc/ssl/certs/ca-certificates.crt') ? '/etc/ssl/certs/ca-certificates.crt' : null,
                Mysql::ATTR_SSL_VERIFY_SERVER_CERT => ! array_key_exists('skip-ssl-verify-server-cert', $this->options),
            ]),
        ]);
    }

    /** An error of a client in words a person can act on. */
    public function describe(string $error): string
    {
        $where = $this->local ? 'this server' : $this->options['host'].':'.$this->options['port'];

        return match (true) {
            str_contains($error, '2002'), str_contains($error, '2003'), str_contains($error, 'timed out'), str_contains($error, 'MariaDB does not answer') => "Nothing answers on {$where}. Check the address, the port and the firewall.",
            str_contains($error, '2005'), str_contains($error, 'getaddrinfo') => "The name {$where} does not exist.",
            str_contains($error, '2026'), str_contains($error, 'certificate') => "The TLS certificate of {$where} could not be verified: ".$error,
            str_contains($error, '1045') || str_contains($error, 'Access denied for user') => "{$where} refused the user or the password: ".$error,
            str_contains($error, '1049') || str_contains($error, 'Unknown database') => "There is no database {$this->database} on {$where}.",
            default => $error,
        };
    }
}

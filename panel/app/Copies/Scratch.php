<?php

namespace App\Copies;

use App\MariaDb\AccountSync;
use App\MariaDb\Copy\Endpoint;
use App\MariaDb\Databases;
use App\MariaDb\Scope;
use App\MariaDb\Server;
use App\MariaDb\Sql;
use Illuminate\Support\Str;

/**
 * A database that exists for the time of a task, with an account that can touch nothing else: to try a
 * copy, or to prepare the next version of a mirror.
 */
class Scratch
{
    public function __construct(private Server $server, private AccountSync $accounts) {}

    /**
     * @template T
     *
     * @param  callable(string $name, Endpoint $endpoint): T  $use
     * @return T
     */
    public function use(callable $use): mixed
    {
        $name = Databases::SCRATCH_PREFIX.Str::lower(Str::random(12));
        $password = Str::random(40);
        $this->server->run('CREATE DATABASE '.Sql::id($name));

        try {
            $this->server->run('CREATE USER '.Sql::account($name, 'localhost').' IDENTIFIED BY '.Sql::str($password));
            $this->accounts->syncGrants($name, 'localhost', [$name => Scope::Full->privileges()]);

            return $use($name, Endpoint::as($name, $password, $name));
        } finally {
            $this->server->run('DROP USER IF EXISTS '.Sql::account($name, 'localhost'));
            $this->server->run('DROP DATABASE IF EXISTS '.Sql::id($name));
        }
    }

    /** What a task that was killed left on the server. */
    public function sweep(): void
    {
        foreach ($this->server->column('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE ?', [str_replace('_', '\\_', Databases::SCRATCH_PREFIX).'%']) as $name) {
            $this->server->run('DROP DATABASE IF EXISTS '.Sql::id((string) $name));
            $this->server->run('DROP USER IF EXISTS '.Sql::account((string) $name, 'localhost'));
        }
    }
}

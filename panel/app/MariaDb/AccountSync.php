<?php

namespace App\MariaDb;

use App\Models\Database;
use App\Models\DbUser;
use App\Models\RetiredAccount;
use Illuminate\Support\Collection;

/**
 * Makes the accounts of the server what the panel says: one for each network a user may come from,
 * with the privileges of the databases that can be reached from there. Only what differs is changed,
 * and only the connections that lost something are closed. Accounts Mario did not make are left alone.
 */
class AccountSync
{
    /** Always there: applications on this server, and SSH tunnels to it. */
    public const array LOCAL_HOSTS = ['localhost', '127.0.0.1', '::1'];

    public function __construct(private Server $server) {}

    public function syncUser(DbUser $user): void
    {
        $accounts = $this->desired($user);
        $existing = $this->existing($user->name);
        // Hosts whose connections have to end: they hold rights that are gone.
        $reduced = [];

        foreach ($accounts as $host => $grants) {
            // Whoever gets here over the socket or the loopback is on this server already.
            $tls = $user->require_tls && ! in_array($host, self::LOCAL_HOSTS, true);
            $state = $existing[$host] ?? null;

            if ($state === null) {
                $this->server->run('CREATE USER '.Sql::account($user->name, $host).$this->options($user, $tls));
            } elseif ($this->differs($user, $tls, $state)) {
                $this->server->run('ALTER USER '.Sql::account($user->name, $host).$this->options($user, $tls));
                if ($user->locked || strcasecmp($state['hash'], $user->password_hash) !== 0 || ($tls && ! $state['tls'])) {
                    $reduced[] = $host;
                }
            }

            RetiredAccount::query()->where('user', $user->name)->where('host', $host)->delete();

            if ($this->syncGrants($user->name, $host, $grants)) {
                $reduced[] = $host;
            }
        }

        $gone = array_map(strval(...), array_keys(array_diff_key($existing, $accounts)));
        // Before the accounts go: afterwards nothing says which one a connection came in with.
        $this->disconnect($user->name, array_map(strval(...), array_keys($existing)), [...$reduced, ...$gone]);

        foreach ($gone as $host) {
            $this->remove($user->name, $host);
        }
    }

    /** @param  iterable<DbUser>  $users */
    public function syncUsers(iterable $users): void
    {
        foreach ($users as $user) {
            $this->syncUser($user);
        }
    }

    /** Everyone with something on this database. */
    public function syncDatabase(Database $database): void
    {
        $this->syncUsers($this->usersOf($database));
    }

    public function syncAll(): void
    {
        $this->syncUsers(DbUser::query()->orderBy('id')->get());
        $this->dropRetired();
    }

    /** @return Collection<int, DbUser> */
    public function usersOf(Database $database): Collection
    {
        return DbUser::query()
            ->whereNotNull('all_scope')
            ->orWhereHas('grants', fn ($query) => $query->where('database_id', $database->id))
            ->orderBy('name')
            ->get();
    }

    /** The user is gone from the panel: so are its accounts and its connections. */
    public function dropUser(string $name): void
    {
        $hosts = array_map(strval(...), array_keys($this->existing($name)));
        $this->disconnect($name, $hosts, $hosts);

        foreach ($hosts as $host) {
            $this->remove($name, $host);
        }
    }

    /** @return list<string> from where the server lets a user in: "203.0.113.0/24", "any", "localhost" */
    public function hosts(DbUser $user): array
    {
        return array_map(fn (?string $host): string => Networks::fromHost((string) $host) ?? (string) $host, $this->server->column('SELECT Host FROM mysql.global_priv WHERE User = ? ORDER BY Host', [$user->name]));
    }

    public function accountExists(string $name): bool
    {
        return $this->existing($name) !== [];
    }

    /**
     * The scope of a user on a database, whichever way it was given.
     *
     * @return array<int, Scope> by database id
     */
    public function scopes(DbUser $user): array
    {
        $scopes = [];

        if ($user->all_scope !== null) {
            foreach (Database::query()->pluck('id') as $id) {
                $scopes[(int) $id] = Scope::from($user->all_scope);
            }
        }

        foreach ($user->grants()->get() as $grant) {
            $scope = Scope::from($grant->scope);
            if (! isset($scopes[$grant->database_id]) || $scope->rank() > $scopes[$grant->database_id]->rank()) {
                $scopes[$grant->database_id] = $scope;
            }
        }

        return $scopes;
    }

    /**
     * Accounts dropped from the lists of networks but still the definer of something: once nothing
     * refers to them, they go.
     */
    public function dropRetired(): void
    {
        foreach (RetiredAccount::query()->get() as $account) {
            if (! $this->isDefiner($account->user, $account->host)) {
                $this->server->run('DROP USER IF EXISTS '.Sql::account($account->user, $account->host));
                $account->delete();
            }
        }
    }

    /**
     * What the server should have: host => [database name => privileges].
     *
     * @return array<string, array<string, list<string>>>
     */
    private function desired(DbUser $user): array
    {
        $scopes = $this->scopes($user);
        $databases = Database::query()->whereKey(array_keys($scopes))->with('networks')->get()->keyBy('id');

        $privileges = $databases->map(fn (Database $database): array => $scopes[$database->id]->privileges($database->isMirror(), $database->over_limit));
        $hosts = Networks::hosts($databases->map(fn (Database $database): array => [
            'any' => $database->access === Database::ACCESS_ANY,
            'networks' => $database->access === Database::ACCESS_LIST ? $database->networks->pluck('network')->all() : [],
        ])->all());

        foreach (self::LOCAL_HOSTS as $host) {
            $hosts[$host] = $databases->keys()->all();
        }

        return array_map(function (array $ids) use ($databases, $privileges): array {
            $grants = [];
            foreach ($ids as $id) {
                $grants[$databases[$id]->name] = $privileges[$id];
            }

            return $grants;
        }, $hosts);
    }

    /**
     * The accounts of the server with this name.
     *
     * @return array<string, array{hash: string, tls: bool, locked: bool, limits: list<float>}> by host
     */
    private function existing(string $name): array
    {
        $accounts = [];
        foreach ($this->server->rows('SELECT Host, Priv FROM mysql.global_priv WHERE User = ?', [$name]) as $row) {
            $priv = (array) json_decode((string) $row['Priv'], true);
            $accounts[(string) $row['Host']] = [
                'hash' => (string) ($priv['authentication_string'] ?? ''),
                'tls' => (int) ($priv['ssl_type'] ?? 0) > 0,
                'locked' => (bool) ($priv['account_locked'] ?? false),
                'limits' => array_map(fn (string $limit): float => (float) ($priv[$limit] ?? 0), ['max_user_connections', 'max_statement_time', 'max_questions', 'max_updates', 'max_connections']),
            ];
        }

        return $accounts;
    }

    /** @param  array{hash: string, tls: bool, locked: bool, limits: list<float>}  $state */
    private function differs(DbUser $user, bool $tls, array $state): bool
    {
        return strcasecmp($state['hash'], $user->password_hash) !== 0
            || $state['tls'] !== $tls
            || $state['locked'] !== $user->locked
            || $state['limits'] !== array_values($this->limits($user));
    }

    /** @return array<string, float> what MariaDB enforces by itself; 0: no limit */
    private function limits(DbUser $user): array
    {
        return array_map(floatval(...), [
            'MAX_USER_CONNECTIONS' => $user->max_connections,
            'MAX_STATEMENT_TIME' => $user->max_statement_seconds,
            'MAX_QUERIES_PER_HOUR' => $user->max_queries_per_hour,
            'MAX_UPDATES_PER_HOUR' => $user->max_updates_per_hour,
            'MAX_CONNECTIONS_PER_HOUR' => $user->max_connections_per_hour,
        ]);
    }

    private function options(DbUser $user, bool $tls): string
    {
        return ' IDENTIFIED BY PASSWORD '.Sql::str($user->password_hash)
            .' REQUIRE '.($tls ? 'SSL' : 'NONE')
            .' WITH '.implode(' ', array_map(fn (string $limit, float $value): string => $limit.' '.($limit === 'MAX_STATEMENT_TIME' ? sprintf('%.3F', $value) : (int) $value), array_keys($this->limits($user)), $this->limits($user)))
            .' ACCOUNT '.($user->locked ? 'LOCK' : 'UNLOCK');
    }

    /**
     * Give what is missing and take back what is extra. Whether something was taken back.
     *
     * @param  array<string, list<string>>  $grants  database => privileges
     */
    public function syncGrants(string $user, string $host, array $grants): bool
    {
        $current = [];
        foreach ($this->server->rows('SELECT TABLE_SCHEMA, PRIVILEGE_TYPE FROM information_schema.SCHEMA_PRIVILEGES WHERE GRANTEE = ?', ["'{$user}'@'{$host}'"]) as $row) {
            $current[(string) $row['TABLE_SCHEMA']][] = (string) $row['PRIVILEGE_TYPE'];
        }

        $wanted = [];
        foreach ($grants as $database => $privileges) {
            $wanted[Sql::grantPattern((string) $database)] = $privileges;
        }

        $account = Sql::account($user, $host);
        $reduced = false;

        foreach ($wanted as $pattern => $privileges) {
            $missing = array_diff($privileges, $current[$pattern] ?? []);
            if ($missing !== []) {
                $this->server->run('GRANT '.implode(', ', $missing).' ON '.Sql::id((string) $pattern).".* TO {$account}");
            }
        }

        foreach ($current as $pattern => $privileges) {
            $extra = array_diff($privileges, $wanted[$pattern] ?? []);
            if ($extra !== []) {
                $this->server->run('REVOKE '.implode(', ', $extra).' ON '.Sql::id((string) $pattern).".* FROM {$account}");
                $reduced = true;
            }
        }

        return $reduced;
    }

    /**
     * An open connection keeps the rights it came in with: the ones of these hosts are closed.
     *
     * @param  list<string>  $hosts  every account of the user
     * @param  list<string>  $closing
     */
    private function disconnect(string $user, array $hosts, array $closing): void
    {
        if ($closing === []) {
            return;
        }

        foreach ($this->server->rows('SELECT ID, HOST FROM information_schema.PROCESSLIST WHERE USER = ?', [$user]) as $process) {
            $from = (string) $process['HOST'];
            $address = $from === 'localhost' ? $from : preg_replace('/:\d+$/', '', $from);
            $host = in_array($address, $hosts, true) ? $address : Networks::match($hosts, (string) $address);

            if ($host === null || in_array($host, $closing, true)) {
                try {
                    $this->server->run('KILL CONNECTION '.(int) $process['ID']);
                } catch (EngineException) {
                    // It ended by itself in the meantime.
                }
            }
        }
    }

    private function remove(string $user, string $host): void
    {
        $account = Sql::account($user, $host);

        if (! $this->isDefiner($user, $host)) {
            $this->server->run("DROP USER IF EXISTS {$account}");

            return;
        }

        // Its views and routines would stop working without it: it stays, locked. Its rights stay
        // too, because they run with them; nobody can sign in with it.
        $this->server->run("ALTER USER {$account} IDENTIFIED BY ".Sql::str(bin2hex(random_bytes(24))).' ACCOUNT LOCK');
        RetiredAccount::query()->firstOrCreate(['user' => $user, 'host' => $host]);
    }

    private function isDefiner(string $user, string $host): bool
    {
        $definer = "{$user}@{$host}";

        return (int) $this->server->value(
            'SELECT (SELECT COUNT(*) FROM information_schema.VIEWS WHERE DEFINER = ?)'
            .' + (SELECT COUNT(*) FROM information_schema.ROUTINES WHERE DEFINER = ?)'
            .' + (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE DEFINER = ?)'
            .' + (SELECT COUNT(*) FROM information_schema.EVENTS WHERE DEFINER = ?)',
            [$definer, $definer, $definer, $definer],
        ) > 0;
    }
}

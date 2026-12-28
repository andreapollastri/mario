<?php

namespace App\MariaDb;

use App\Models\Database;
use App\Models\User;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Services\MarioFirewall;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Creating, measuring and dropping databases, and who can reach them.
 */
class Databases
{
    /** Databases of the running tasks: a check, the next version of a mirror. */
    public const string SCRATCH_PREFIX = 'mario_tmp_';

    public const array CHARSETS = [
        'utf8mb4_uca1400_ai_ci' => 'utf8mb4 · any language, case-insensitive (default)',
        'utf8mb4_unicode_ci' => 'utf8mb4_unicode_ci · older applications, Laravel',
        'utf8mb4_general_ci' => 'utf8mb4_general_ci · WordPress and others',
        'utf8mb4_bin' => 'utf8mb4_bin · exact, byte by byte',
        'latin1_swedish_ci' => 'latin1 · legacy',
    ];

    public function __construct(
        private Server $server,
        private AccountSync $accounts,
        private Sessions $sessions,
        private MarioFirewall $firewall,
    ) {}

    /**
     * @param  array{name: string, note?: ?string, access?: string, networks?: array<string, ?string>, collation?: ?string, size_limit?: ?int, kind?: string}  $input
     */
    public function create(array $input, ?User $actor = null): Database
    {
        $collation = $input['collation'] ?? null ?: array_key_first(self::CHARSETS);
        if (! preg_match('/^[a-z0-9_]+$/', $collation)) {
            throw new EngineException('That is not a collation.');
        }

        $this->server->run('CREATE DATABASE '.Sql::id($input['name']).' CHARACTER SET '.strstr($collation, '_', true).' COLLATE '.$collation);

        try {
            return $this->register($input, $actor);
        } catch (Throwable $e) {
            $this->server->run('DROP DATABASE IF EXISTS '.Sql::id($input['name']));

            throw $e;
        }
    }

    /**
     * Look after a database that is on the server already. Its own accounts stay as they are.
     *
     * @param  array{name: string, note?: ?string, access?: string, networks?: array<string, ?string>, size_limit?: ?int, kind?: string}  $input
     */
    public function register(array $input, ?User $actor = null): Database
    {
        $database = DB::transaction(function () use ($input, $actor): Database {
            $database = Database::query()->create([
                'name' => $input['name'],
                'note' => $input['note'] ?? null,
                'kind' => $input['kind'] ?? Database::KIND_DATABASE,
                'access' => $input['access'] ?? Database::ACCESS_NONE,
                'size_limit' => $input['size_limit'] ?? null,
                'created_by' => $actor?->id,
            ]);
            foreach ($input['networks'] ?? [] as $network => $note) {
                $database->networks()->create(['network' => $network, 'note' => $note]);
            }

            return $database;
        });

        $this->sessions->ensure($database);
        $this->accounts->syncDatabase($database);
        $this->measure($database);
        $database->access !== Database::ACCESS_NONE && $this->firewall->sync();
        $this->warnIfOpen($database);

        return $database;
    }

    /**
     * From where a database can be reached.
     *
     * @param  array<string, ?string>  $networks  network => note
     */
    public function setAccess(Database $database, string $access, array $networks): void
    {
        $opened = $access === Database::ACCESS_ANY && $database->access !== $access;
        DB::transaction(function () use ($database, $access, $networks): void {
            $database->update(['access' => $access]);
            $database->networks()->whereNotIn('network', array_keys($networks))->delete();
            foreach ($networks as $network => $note) {
                $database->networks()->updateOrCreate(['network' => $network], ['note' => $note]);
            }
        });

        $this->accounts->syncDatabase($database->refresh());
        $this->firewall->sync();
        $opened && $this->warnIfOpen($database);
    }

    private function warnIfOpen(Database $database): void
    {
        if ($database->access === Database::ACCESS_ANY) {
            Notifier::send(new Alert('access.opened', "{$database->name} can be reached from any address", 'Its users can sign in from anywhere: only their passwords protect it. List the addresses that need it, on its Access tab.', route('databases.access', $database), [], $database->name));
        }
    }

    public function drop(Database $database): void
    {
        $users = $this->accounts->usersOf($database);
        $this->server->run('DROP DATABASE IF EXISTS '.Sql::id($database->name));
        $this->sessions->forget($database);
        $database->delete();
        $this->accounts->syncUsers($users->each->unsetRelations());
        $this->accounts->dropRetired();
        $this->firewall->sync();
    }

    /** Drop everything in a database but the database itself. */
    public function clear(string $name): void
    {
        $collation = $this->server->rows('SELECT DEFAULT_CHARACTER_SET_NAME AS c, DEFAULT_COLLATION_NAME AS l FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$name])[0] ?? null;
        if ($collation === null) {
            throw new EngineException("The database {$name} is not on the server.");
        }

        // The rights on a database are kept by its name: they survive.
        $this->server->run('DROP DATABASE '.Sql::id($name));
        $this->server->run('CREATE DATABASE '.Sql::id($name)." CHARACTER SET {$collation['c']} COLLATE {$collation['l']}");
    }

    public function exists(string $name): bool
    {
        return $this->server->value('SELECT 1 FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$name]) !== null;
    }

    /**
     * Databases on the server the panel does not look after.
     *
     * @return list<string>
     */
    public function unmanaged(): array
    {
        $names = $this->server->column('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA ORDER BY SCHEMA_NAME');

        return array_values(array_filter(
            array_diff($names, Server::SYSTEM_DATABASES, Database::query()->pluck('name')->all()),
            fn (?string $name): bool => ! str_starts_with((string) $name, self::SCRATCH_PREFIX),
        ));
    }

    /** Size, tables and rows of one database, or of all of them. */
    public function measure(?Database $only = null): void
    {
        $where = $only === null ? '' : ' WHERE TABLE_SCHEMA = '.Sql::str($only->name);
        $sizes = collect($this->server->rows(
            "SELECT TABLE_SCHEMA AS name, SUM(COALESCE(DATA_LENGTH, 0) + COALESCE(INDEX_LENGTH, 0)) AS size, SUM(TABLE_TYPE IN ('BASE TABLE', 'SYSTEM VERSIONED')) AS tables, SUM(COALESCE(TABLE_ROWS, 0)) AS num FROM information_schema.TABLES{$where} GROUP BY TABLE_SCHEMA",
        ))->keyBy('name');

        /** @var Collection<int, Database> $databases */
        $databases = $only === null ? Database::query()->get() : collect([$only]);

        foreach ($databases as $database) {
            $row = $sizes->get($database->name);
            $database->forceFill([
                'size' => (int) ($row['size'] ?? 0),
                'tables_count' => (int) ($row['tables'] ?? 0),
                'rows_count' => (int) ($row['num'] ?? 0),
                'measured_at' => now(),
            ])->saveQuietly();
            $this->applyLimit($database);
        }
    }

    /**
     * Over its size limit a database can only shrink; back under it, everyone gets their rights again.
     */
    public function applyLimit(Database $database): void
    {
        $over = $database->size_limit !== null && $database->size !== null && $database->size > $database->size_limit;

        if ($over !== $database->over_limit) {
            $database->forceFill(['over_limit' => $over])->saveQuietly();
            $this->accounts->syncDatabase($database);
        }
    }
}

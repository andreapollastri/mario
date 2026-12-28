<?php

namespace App\Browser;

use App\Access\DatabaseRole;
use App\Anonymize\Anonymizer;
use App\MariaDb\EngineException;
use App\MariaDb\Sessions;
use App\Models\Database;
use App\Models\User;
use PDO;

/**
 * Somebody looking inside a database: with which rights, and whether what they see is the real thing.
 *
 * Their role picks the account of MariaDB the queries run as (App\MariaDb\Sessions), so what a role
 * may not do is refused by the server too, not only by the panel.
 */
class Browser
{
    private ?Anonymizer $anonymizer = null;

    private ?Schema $schema = null;

    public function __construct(
        public readonly Database $database,
        public readonly DatabaseRole $role,
        private readonly Sessions $sessions,
    ) {}

    public static function for(User $user, Database $database): self
    {
        return new self($database, $user->roleIn($database) ?? abort(404), app(Sessions::class));
    }

    /** Only changed values leave the server for this person. */
    public function masked(): bool
    {
        return $this->role === DatabaseRole::Anonymized;
    }

    public function writes(): bool
    {
        return $this->role->atLeast(DatabaseRole::Editor) && ! $this->database->isMirror();
    }

    public function owns(): bool
    {
        return $this->role->atLeast(DatabaseRole::Manager) && ! $this->database->isMirror();
    }

    public function reader(bool $buffered = true): PDO
    {
        return $buffered
            ? $this->sessions->open($this->database, Sessions::READ, true, $this->settings())
            : $this->sessions->connect($this->database, Sessions::READ, false, $this->settings());
    }

    public function writer(): PDO
    {
        if (! $this->writes()) {
            throw new EngineException('Your role in this database only lets you read it.');
        }

        return $this->sessions->open($this->database, Sessions::WRITE, true, $this->settings());
    }

    public function owner(): PDO
    {
        if (! $this->owns()) {
            throw new EngineException('Only managers of this database change its structure.');
        }

        // Rebuilding a big table takes its time.
        return $this->sessions->open($this->database, Sessions::FULL, true, ['max_statement_time' => '600'] + $this->settings());
    }

    /** For a download: rows as they come, for as long as it takes. */
    public function streamer(): PDO
    {
        return $this->sessions->connect($this->database, Sessions::READ, false, ['max_statement_time' => '3600', 'time_zone' => '+00:00'] + $this->settings());
    }

    /** The console runs with everything the role allows, on a connection of its own. */
    public function console(bool $readOnly = false): PDO
    {
        return $this->sessions->connect($this->database, match (true) {
            $readOnly => Sessions::READ,
            $this->owns() => Sessions::FULL,
            $this->writes() => Sessions::WRITE,
            default => Sessions::READ,
        }, false, $this->settings());
    }

    public function schema(): Schema
    {
        return $this->schema ??= new Schema($this->reader(), $this->database->name);
    }

    public function anonymizer(): Anonymizer
    {
        return $this->anonymizer ??= Anonymizer::for($this->database)->read($this->reader());
    }

    /** Whether this person can search, sort and follow links by the values of a column. */
    public function sees(string $table, string $column): bool
    {
        return ! $this->masked() || $this->anonymizer()->keeps($table, $column);
    }

    /** @return array<string, string> */
    private function settings(): array
    {
        return [
            'max_statement_time' => (string) max(1, (int) config('mario.browser.query_seconds', 30)),
            'sql_mode' => 'STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION',
        ];
    }
}

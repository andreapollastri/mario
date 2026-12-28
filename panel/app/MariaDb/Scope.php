<?php

namespace App\MariaDb;

/**
 * What a database user may do in a database, and the MariaDB privileges it means.
 */
enum Scope: string
{
    case Read = 'read';

    case Append = 'append';

    case Write = 'write';

    case Full = 'full';

    private const array READ = ['SELECT', 'SHOW VIEW'];

    private const array WRITE = ['SELECT', 'SHOW VIEW', 'INSERT', 'UPDATE', 'DELETE', 'EXECUTE', 'CREATE TEMPORARY TABLES', 'LOCK TABLES'];

    private const array FULL = [
        ...self::WRITE, 'CREATE', 'DROP', 'ALTER', 'INDEX', 'REFERENCES', 'CREATE VIEW', 'CREATE ROUTINE', 'ALTER ROUTINE', 'EVENT', 'TRIGGER',
        'DELETE HISTORY', 'SHOW CREATE ROUTINE',
    ];

    /** Over the size limit: rows can be read and deleted, tables dropped; nothing grows. */
    private const array SHRINK = ['SELECT', 'SHOW VIEW', 'DELETE', 'DROP', 'EXECUTE', 'CREATE TEMPORARY TABLES', 'LOCK TABLES'];

    public function label(): string
    {
        return match ($this) {
            self::Read => 'Read',
            self::Append => 'Read and add',
            self::Write => 'Read and write',
            self::Full => 'Full',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Read => 'SELECT only: reports, dashboards, a second application.',
            self::Append => 'SELECT and INSERT: logs and events nobody rewrites.',
            self::Write => 'Rows, not tables: SELECT, INSERT, UPDATE, DELETE, routines.',
            self::Full => 'Rows and tables: what an application that runs migrations needs.',
        };
    }

    /**
     * @return list<string>
     */
    public function privileges(bool $readOnly = false, bool $overLimit = false): array
    {
        if ($readOnly) {
            return self::READ;
        }

        $privileges = match ($this) {
            self::Read => self::READ,
            self::Append => [...self::READ, 'INSERT'],
            self::Write => self::WRITE,
            self::Full => self::FULL,
        };

        return $overLimit ? array_values(array_intersect($privileges, self::SHRINK)) : $privileges;
    }

    public function rank(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::cases() as $scope) {
            $labels[$scope->value] = $scope->label();
        }

        return $labels;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

<?php

namespace App\Access;

/**
 * What a person may do in one database. Each role does what the ones before it do, and more.
 */
enum DatabaseRole: string
{
    /** Browses and exports, but every personal value is replaced: the real ones never leave. */
    case Anonymized = 'anonymized';

    /** Browses, exports and runs SELECTs. */
    case Viewer = 'viewer';

    /** Changes rows too. */
    case Editor = 'editor';

    /** Changes the structure, the users, the allowlist, the copies: everything but the server. */
    case Manager = 'manager';

    public function label(): string
    {
        return match ($this) {
            self::Anonymized => 'Viewer, anonymized data',
            self::Viewer => 'Viewer',
            self::Editor => 'Editor',
            self::Manager => 'Manager',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Anonymized => 'Browses tables and exports them with personal data replaced. Never sees the real values.',
            self::Viewer => 'Browses tables, exports them and runs read-only SQL.',
            self::Editor => 'Adds, changes and deletes rows, with the editor or with SQL.',
            self::Manager => 'Everything in this database: structure, database users, IP addresses, backups, restores.',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Anonymized => 1,
            self::Viewer => 2,
            self::Editor => 3,
            self::Manager => 4,
        };
    }

    public function atLeast(self $role): bool
    {
        return $this->rank() >= $role->rank();
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::cases() as $role) {
            $labels[$role->value] = $role->label();
        }

        return $labels;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

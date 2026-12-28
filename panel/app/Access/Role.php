<?php

namespace App\Access;

/**
 * An admin does everything, users included. A user works in the databases they are a member of,
 * and does there what their role in that database says (see DatabaseRole).
 */
final class Role
{
    public const string ADMIN = 'admin';

    public const string USER = 'user';

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [self::ADMIN => 'Admin', self::USER => 'User'];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return [self::ADMIN, self::USER];
    }
}

<?php

namespace App\MariaDb;

use InvalidArgumentException;

/**
 * Names and strings written into SQL. Values go through placeholders wherever the server takes them;
 * CREATE USER, GRANT and the like do not.
 */
final class Sql
{
    /** `name`, with its backticks doubled. */
    public static function id(string $name): string
    {
        if ($name === '' || str_contains($name, "\0") || mb_strlen($name) > 64) {
            throw new InvalidArgumentException('That is not a name MariaDB takes.');
        }

        return '`'.str_replace('`', '``', $name).'`';
    }

    /** `database`.`table` */
    public static function table(string $database, string $table): string
    {
        return self::id($database).'.'.self::id($table);
    }

    /** 'text', escaped for a session in the default SQL mode. */
    public static function str(string $value): string
    {
        return "'".strtr($value, ['\\' => '\\\\', "\0" => '\\0', "\n" => '\\n', "\r" => '\\r', "'" => "\\'", '"' => '\\"', "\x1a" => '\\Z'])."'";
    }

    /** 'user'@'host' */
    public static function account(string $user, string $host): string
    {
        return self::str($user).'@'.self::str($host);
    }

    /** A database name in GRANT is a pattern: `_` and `%` have to be escaped to mean themselves. */
    public static function grantPattern(string $database): string
    {
        return strtr($database, ['\\' => '\\\\', '_' => '\\_', '%' => '\\%']);
    }

    /** What mysql_native_password keeps for a password: *SHA1(SHA1(password)). */
    public static function passwordHash(#[\SensitiveParameter] string $password): string
    {
        return '*'.strtoupper(sha1(sha1($password, true)));
    }
}

<?php

namespace App\Monitor;

use App\MariaDb\Sql;

/**
 * Whether a password is one of the first that anybody would try. Mario only has its hash, so it does
 * what they would do.
 */
final class Passwords
{
    private const array COMMON = [
        '123456', '1234567', '12345678', '123456789', '1234567890', '123123', '111111', '000000', '654321', '666666', '888888', '121212',
        'password', 'password1', 'password123', 'Password1', 'Password123', 'Password1!', 'Password123!', 'P@ssw0rd', 'P@ssw0rd123', 'passw0rd', 'pass', 'pass123', 'pass1234',
        'admin', 'admin123', 'admin1234', 'Admin123', 'Admin@123', 'administrator', 'root', 'root123', 'toor', 'secret', 'secret123', 'changeme', 'changeit', 'default', 'test', 'test123', 'test1234', 'testing',
        'qwerty', 'qwerty123', 'qwertyuiop', '1q2w3e4r', '1qaz2wsx', 'zaq12wsx', 'abc123', 'abcd1234', 'letmein', 'welcome', 'welcome1', 'iloveyou', 'monkey', 'dragon', 'football', 'master', 'hello', 'hello123', 'login', 'access',
        'mysql', 'mysql123', 'mariadb', 'mariadb123', 'mario', 'mario123', 'database', 'db123', 'dbpassword', 'homestead', 'forge', 'laravel', 'laravel123', 'wordpress', 'wordpress123', 'user', 'user123', 'guest', 'demo', 'demo123', 'dev', 'developer', 'staging', 'production', 'webapp', 'website', 'server', 'backup',
        'ciao', 'ciao123', 'ciaociao', 'juventus', 'napoli', 'password2024', 'password2025', 'password2026', 'Welcome2024', 'Welcome2025', 'Welcome2026',
    ];

    /** @param  list<string>  $names  of the user, of the databases: people build passwords with them */
    public static function guess(string $hash, array $names = []): ?string
    {
        foreach (self::candidates($names) as $candidate) {
            if (strcasecmp(Sql::passwordHash($candidate), $hash) === 0) {
                return $candidate;
            }
        }

        return null;
    }

    /** @param  list<string>  $names */
    public static function weak(string $password, array $names = []): bool
    {
        return in_array(mb_strtolower($password), array_map(mb_strtolower(...), self::candidates($names)), true) || strlen(count_chars($password, 3)) < 5;
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    private static function candidates(array $names): array
    {
        $candidates = ['', ...self::COMMON];
        foreach (array_unique($names) as $name) {
            foreach (array_unique([$name, strtolower($name), ucfirst($name), strrev($name)]) as $word) {
                array_push($candidates, $word, $word.$word);
                foreach (['1', '12', '123', '1234', '12345', '123456', '!', '123!', '@123', '2024', '2025', '2026', '_password', '_pass', '-password', 'password', 'pass'] as $tail) {
                    $candidates[] = $word.$tail;
                }
            }
        }

        return $candidates;
    }
}

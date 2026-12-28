<?php

namespace App\Monitor;

use App\Browser\Statements;

/**
 * Signs of an attack, and secrets where they should not be, in one statement. What tells an attack
 * that works from one that does not is where it is: SQL that became part of the query, or a text
 * the application passed along as a value.
 */
final class Threats
{
    /** Columns whose values are nobody's business. */
    private const string SECRET = '(?:[a-z_]*(?:password|passwd|passwort|pwd|secret|api_?key|access_?key|private_?key|card_?number|cvv|cvc|pin_?code)|token|[a-z_]*_token|user_pass|pass)';

    private const string PASSWORD = '(?:[a-z_]*(?:password|passwd|pwd)|user_pass|pass)';

    /** The hashes of PHP, Unix, MySQL, Django, Spring, and what Laravel encrypts. */
    private const string HASHED = '~^(?:\$(?:2[abxy]|argon2(?:id|i|d)|[156]|P|H|S)\$|\*[0-9A-F]{40}$|[0-9a-f]{32}$|[0-9a-f]{40}$|[0-9a-f]{56,128}$|pbkdf2|bcrypt|scrypt|\{[a-z0-9-]+\}|eyJ)~i';

    /**
     * @param  array{user: string, host: string, sql: string}  $entry
     * @return list<Finding>
     */
    public static function in(array $entry, Shape $shape): array
    {
        $sql = strlen($entry['sql']) > 20_000 ? substr($entry['sql'], 0, 20_000) : $entry['sql'];
        [$text, $values, $cut] = self::mark($sql);
        $found = [];
        $from = "{$entry['user']} from {$entry['host']}";

        $trick = match (true) {
            self::tautology($text, $values) => 'a condition that is always true (OR 1 = 1) is part of the query',
            preg_match('/\bUNION\s+(?:ALL\s+|DISTINCT\s+)?SELECT\s+(?:\x01\d+\x02|NULL)(?:\s*,\s*(?:\x01\d+\x02|NULL|[\w@]+\s*(?:\([^()]*\))?))+\s*(?:\z|;|FROM\s+(?:information_schema|mysql|performance_schema)\b)/i', $text) === 1 => 'a UNION SELECT of made-up columns is part of the query',
            preg_match('/\bUNION\b.*\b(?:information_schema|mysql\s*\.\s*(?:user|global_priv))\b/is', $text) === 1 => 'a UNION that reads the catalogue of the server is part of the query',
            preg_match('/\b(SLEEP|BENCHMARK|EXTRACTVALUE|UPDATEXML|LOAD_FILE)\s*\(/i', $text, $m) === 1 => strtoupper($m[1]).'(), a function used to probe databases, is part of the query',
            preg_match('/\bINTO\s+(?:OUTFILE|DUMPFILE)\b/i', $text) === 1 => 'it tries to write a file on the server',
            $cut => 'the end of the query is commented out right after a value',
            default => null,
        };

        if ($trick !== null) {
            $found[] = new Finding(
                'sql-injection', 'error', $shape->digest,
                'SQL injection'.($shape->tables === [] ? '' : ' in a query on '.$shape->tables[0]),
                ucfirst($trick).". It was sent by {$from}: the application puts what visitors type into its SQL.",
                'Find this query in the application and pass its values as parameters: DB::select(\'… where id = ?\', [$id]), or the query builder. Until then, look at what else came from there, and consider new passwords for what this user can read.',
                ['sql' => self::mask($sql, 2000), 'user' => $entry['user'], 'host' => $entry['host']],
            );
        } elseif ($shape->verb === 'SELECT') {
            foreach ($values as $value) {
                if (strlen($value) < 4000 && preg_match('/\bunion\b(?:\s|\/\*.*?\*\/|\+|\()+(?:all\s+)?select\b|[\'"\s)]or\s+[\'"(]*\w+[\'")]*\s*=\s*[\'"(]*\w+|\b(?:sleep|benchmark|extractvalue|updatexml)\s*\(|information_schema\.|;\s*(?:drop|delete|update|insert)\s/i', stripslashes($value)) === 1) {
                    $found[] = new Finding(
                        'attack-attempt', 'warning', $shape->digest,
                        'Somebody is trying SQL injection'.($shape->tables === [] ? '' : ' on '.$shape->tables[0]),
                        'A value sent by '.$from.' looks like an attack: '.mb_strimwidth(stripslashes(trim($value, '\'"')), 0, 160, '…').'. It arrived as a value, so it did no harm here.',
                        'This query is safe. Look in the access log of the site for who is sending it, and make sure the other queries are parametrised as well as this one.',
                        ['sql' => self::mask($sql, 2000), 'user' => $entry['user'], 'host' => $entry['host']],
                    );
                    break;
                }
            }
        }

        if (($column = self::clearPassword($text, $values)) !== null) {
            $found[] = new Finding(
                'plain-password', 'error', ($shape->tables[0] ?? '').'.'.$column,
                'Passwords in clear in '.(($shape->tables[0] ?? '') === '' ? $column : $shape->tables[0].'.'.$column),
                'The application '.($shape->verb === 'SELECT' ? 'looks for' : 'writes')." the password itself, not a hash of it (as {$from}). Whoever reads this table, or a copy of it, reads the passwords.",
                'Store password_hash($password, PASSWORD_DEFAULT) — Hash::make() in Laravel — and compare with password_verify(), never in SQL.',
                ['shape' => $shape->text],
            );
        }

        if ($entry['user'] === 'root') {
            $found[] = new Finding('app-as-root', 'error', $entry['host'], 'An application signs in as root', "Queries come in as root from {$entry['host']}. A flaw in that application is a flaw in every database of this server.", 'Give it a database user of its own, from the Access tab of its database.', ['host' => $entry['host']]);
        }

        return $found;
    }

    /** A statement to show: the values of columns that hold secrets are covered. */
    public static function mask(string $sql, int $length = 4000): string
    {
        $covered = [];
        [$text, $values] = self::mark($sql);

        preg_match_all('/[`".]?\b('.self::SECRET.')\b[`"]?\s*(?:=|<=>|LIKE)\s*(?:\w+\s*\(\s*)?\x01(\d+)\x02/i', $text, $m);
        foreach ($m[2] as $index) {
            $covered[(int) $index] = true;
        }
        foreach (self::inserted($text) as [$column, $index]) {
            if (preg_match('/^'.self::SECRET.'$/i', $column) === 1) {
                $covered[$index] = true;
            }
        }

        $text = (string) preg_replace_callback('/\x01(\d+)\x02/', fn (array $m): string => isset($covered[(int) $m[1]]) ? "'•••'" : $values[(int) $m[1]], $text);

        return mb_strimwidth(trim($text), 0, $length, '…');
    }

    public static function hashed(string $value): bool
    {
        return preg_match(self::HASHED, $value) === 1;
    }

    /**
     * The statement with its values numbered, the values, and whether a comment hides its end.
     *
     * @return array{0: string, 1: list<string>, 2: bool}
     */
    private static function mark(string $sql): array
    {
        $values = [];
        $before = null;
        $cut = false;
        $text = (string) preg_replace_callback(Statements::TOKENS, function (array $m) use (&$values, &$before, &$cut): string {
            if ($m['text'] !== null || $m['number'] !== null) {
                $values[] = $m[0];
                $before = 'value';
                $cut = false;

                return "\x01".(count($values) - 1)."\x02";
            }
            if ($m['comment'] !== null) {
                // … WHERE name = '' -- ' AND password = '…'
                $cut = $before === 'value' && ! str_starts_with($m[0], '/*') && preg_match('/[\'"]|\b(?:and|or|limit|order)\b/i', $m[0]) === 1;

                return $m[0];
            }
            if ($m['space'] === null) {
                $before = $m[0];
                $cut = false;
            }

            return $m[0];
        }, $sql, flags: PREG_UNMATCHED_AS_NULL);

        return [$text, $values, $cut];
    }

    /** @param  list<string>  $values */
    private static function tautology(string $text, array $values): bool
    {
        // WHERE 0 = 1 and WHERE 1 = 1 are how query builders write "none" and "all": only an OR lets more in.
        preg_match_all('/(?:\bOR\b|\|\|)\s*\(*\s*\x01(\d+)\x02\s*(?:=|LIKE|<=>)\s*\x01(\d+)\x02/i', $text, $m, PREG_SET_ORDER);
        foreach ($m as [, $left, $right]) {
            if (trim($values[(int) $left], '\'"') === trim($values[(int) $right], '\'"')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The column of a password that is not a hash.
     *
     * @param  list<string>  $values
     */
    private static function clearPassword(string $text, array $values): ?string
    {
        $pairs = self::inserted($text);
        preg_match_all('/\b('.self::PASSWORD.')\b[`"]?\s*=\s*\x01(\d+)\x02/i', $text, $m, PREG_SET_ORDER);
        foreach ($m as [, $column, $index]) {
            $pairs[] = [$column, (int) $index];
        }

        foreach ($pairs as [$column, $index]) {
            $value = trim($values[$index], '\'"');
            if (preg_match('/^'.self::PASSWORD.'$/i', $column) === 1 && $values[$index][0] === "'" && strlen($value) >= 4 && ! self::hashed($value)) {
                return strtolower($column);
            }
        }

        return null;
    }

    /**
     * The columns of an INSERT with the value each one gets, for the first row.
     *
     * @return list<array{0: string, 1: int}>
     */
    private static function inserted(string $text): array
    {
        if (preg_match('/\b(?:INSERT|REPLACE)\b[^(]*\(([^()]*)\)\s*VALUES?\s*(.*)/is', $text, $m) !== 1) {
            return [];
        }

        $columns = array_map(fn (string $name): string => trim($name, " `\"\n\t"), explode(',', $m[1]));
        $pairs = [];
        preg_match_all('/\(((?:[^()]|\([^()]*\))*)\)/', $m[2], $rows);
        foreach ($rows[1] as $row) {
            foreach (explode(',', $row) as $i => $value) {
                if (isset($columns[$i]) && preg_match('/^\s*\x01(\d+)\x02\s*$/', $value, $n) === 1) {
                    $pairs[] = [$columns[$i], (int) $n[1]];
                }
            }
        }

        return $pairs;
    }
}

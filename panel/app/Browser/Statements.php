<?php

namespace App\Browser;

/**
 * SQL as people type it: several statements in one text, and what of it can go in a log.
 */
final class Statements
{
    public const string TOKENS = <<<'REGEX'
    ~
        (?<text>'(?:[^'\\]|''|\\.)*+'?|"(?:[^"\\]|""|\\.)*+"?)
      | (?<name>`(?:[^`]|``)*+`?)
      | (?<comment>/\*.*?(?:\*/|\z)|\#[^\n]*|--(?=[\s]|\z)[^\n]*)
      | (?<delimiter>(?<=\A|\n)[ \t]*DELIMITER[ \t]+[^\n]*)
      | (?<number>(?<![\w$])(?:0x[0-9a-f]+|\d+(?:\.\d+)?(?:e[+-]?\d+)?))
      | (?<word>\w+)
      | (?<space>\s+)
      | (?<other>.)
    ~isxu
    REGEX;

    /**
     * One statement each, without their delimiter. DELIMITER works as in the mariadb client.
     *
     * @return list<string>
     */
    public static function split(string $sql): array
    {
        $statements = [];
        $current = '';
        $delimiter = ';';
        $offset = 0;
        $length = strlen($sql);

        while ($offset < $length && preg_match(self::TOKENS, $sql, $m, PREG_UNMATCHED_AS_NULL, $offset) === 1) {
            if ($m['delimiter'] !== null) {
                $delimiter = trim((string) preg_replace('/^\s*DELIMITER\s+/i', '', $m[0])) ?: ';';
                $offset += strlen($m[0]);

                continue;
            }
            if ($m['text'] === null && $m['name'] === null && $m['comment'] === null && substr_compare($sql, $delimiter, $offset, strlen($delimiter)) === 0) {
                $statements[] = $current;
                $current = '';
                $offset += strlen($delimiter);

                continue;
            }
            $current .= $m[0];
            $offset += strlen($m[0]);
        }
        $statements[] = $current;

        return array_values(array_filter(array_map(trim(...), $statements), fn (string $statement): bool => self::bare($statement) !== ''));
    }

    /** A statement with its values taken out: what was done, not the data. */
    public static function redact(string $sql, int $length = 1000): string
    {
        $clean = preg_replace_callback(self::TOKENS, fn (array $m): string => match (true) {
            $m['text'] !== null, $m['number'] !== null => '?',
            $m['comment'] !== null => '',
            $m['space'] !== null => ' ',
            default => $m[0],
        }, $sql, flags: PREG_UNMATCHED_AS_NULL);

        return mb_strimwidth(trim((string) preg_replace('/\s+/', ' ', (string) $clean)), 0, $length, '…');
    }

    /** The first word: SELECT, UPDATE, CREATE… */
    public static function verb(string $statement): string
    {
        return preg_match('/^[(\s]*([a-z]+)/i', self::bare($statement), $m) === 1 ? strtoupper($m[1]) : '';
    }

    public static function changes(string $statement): bool
    {
        return ! in_array(self::verb($statement), ['SELECT', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN', 'WITH', 'VALUES', 'TABLE', 'HELP', 'SET', 'USE', 'BEGIN', 'START', 'COMMIT', 'ROLLBACK'], true);
    }

    private static function bare(string $statement): string
    {
        return trim((string) preg_replace_callback(self::TOKENS, fn (array $m): string => $m['comment'] !== null && ! str_starts_with($m[0], '/*!') && ! str_starts_with($m[0], '/*M!') ? ' ' : $m[0], $statement, flags: PREG_UNMATCHED_AS_NULL));
    }
}

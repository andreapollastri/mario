<?php

namespace App\Monitor;

use App\Browser\Statements;

/**
 * A statement without its values: what makes a thousand queries the same query.
 *
 *     SELECT * FROM orders WHERE customer_id = 7 AND status IN ('paid', 'sent') LIMIT 20
 *     SELECT * FROM orders WHERE customer_id = ? AND status IN (…) LIMIT ?
 */
final readonly class Shape
{
    /**
     * @param  list<string>  $values  the values that were taken out, as they were written
     * @param  list<string>  $tables
     */
    private function __construct(
        public string $text,
        public string $digest,
        public string $verb,
        public array $values,
        public array $tables,
        /** A comment inside the statement: applications seldom write one, attackers often do. */
        public bool $commented,
    ) {}

    public static function of(string $sql): self
    {
        // Megabytes of INSERT say nothing more than their first lines.
        $sql = strlen($sql) > 20_000 ? substr($sql, 0, 20_000) : $sql;
        $values = [];
        $commented = false;
        $started = false;

        $text = (string) preg_replace_callback(Statements::TOKENS, function (array $m) use (&$values, &$commented, &$started): string {
            if ($m['text'] !== null || $m['number'] !== null) {
                $values[] = $m[0];

                return '?';
            }
            if ($m['comment'] !== null) {
                // A comment in front (/* app:Orders */ SELECT …) is how tools sign their queries.
                $commented = $commented || ($started && ! str_starts_with($m[0], '/*!'));

                return ' ';
            }
            if ($m['space'] !== null) {
                return ' ';
            }
            $started = true;

            return $m[0];
        }, $sql, flags: PREG_UNMATCHED_AS_NULL);

        $text = trim((string) preg_replace('/\s+/', ' ', $text), " ;\t");
        $text = (string) preg_replace('/(?<=[(,=<>+*\/ ])- ?\?/', '?', $text);
        // Lists of any length, and any number of rows in one INSERT, are the same query.
        $text = (string) preg_replace('/\(\s*\?(?:\s*,\s*\?)+\s*\)/', '(…)', $text);
        $text = (string) preg_replace('/\bIN\s*\(\s*\?\s*\)/i', 'IN (…)', $text);
        $text = (string) preg_replace('/(VALUES\s*\([^()]*\))(?:\s*,\s*\([^()]*\))+/i', '$1, …', $text);

        $verb = Statements::verb($sql);

        return new self(mb_strimwidth($text, 0, 4000, '…'), sha1(mb_strtolower(str_replace('`', '', $text))), $verb, $values, self::tablesOf($text), $commented);
    }

    /** @return list<string> */
    private static function tablesOf(string $text): array
    {
        preg_match_all('/\b(?:FROM|JOIN|UPDATE|INTO|TABLE)\s+(?:IGNORE\s+)?((?:`[^`]+`|[\w$]+)(?:\s*\.\s*(?:`[^`]+`|[\w$]+))?)/i', $text, $m);

        $tables = [];
        foreach ($m[1] as $name) {
            $name = str_replace('`', '', $name);
            $name = str_contains($name, '.') ? trim(substr($name, strpos($name, '.') + 1)) : $name;
            if (! in_array(strtolower($name), ['select', 'set', 'values', 'dual'], true)) {
                $tables[] = $name;
            }
        }

        return array_values(array_unique($tables));
    }

    /**
     * The columns a query looks for with an equals sign, then with a range, then the ones it sorts by.
     *
     * @return array{equal: list<string>, range: list<string>, order: list<string>}
     */
    public function lookups(): array
    {
        $where = preg_match('/\bWHERE\b(.*?)(?:\bGROUP BY\b|\bORDER BY\b|\bLIMIT\b|\bFOR UPDATE\b|\z)/is', $this->text, $m) === 1 ? $m[1] : '';
        $column = '(?:(?:`[^`]+`|[\w$]+)\s*\.\s*)?(`[^`]+`|[a-z_][\w$]*)';
        $names = fn (string $pattern, string $text): array => preg_match_all($pattern, $text, $m) > 0 ? array_values(array_unique(array_map(fn (string $name): string => trim($name, '`'), $m[1]))) : [];

        // One index cannot serve two sides of an OR.
        $either = preg_match('/\bOR\b/i', $where) === 1;
        $equal = $either ? [] : $names("/{$column}\\s*(?:=|<=>|\\bIN\\b)\\s*(?:\\?|\\()/i", $where);
        $range = $either ? [] : $names("/{$column}\\s*(?:>=|<=|<(?![=>])|(?<!<)>|\\bBETWEEN\\b)\\s*\\?/i", $where);
        $order = preg_match('/\bORDER BY\b(.*?)(?:\bLIMIT\b|\bFOR UPDATE\b|\z)/is', $this->text, $m) === 1
            ? $names("/(?:^|,)\\s*{$column}\\s*(?:ASC|DESC)?\\s*(?=,|\$)/i", trim($m[1])) : [];

        return ['equal' => $equal, 'range' => array_values(array_diff($range, $equal)), 'order' => array_values(array_diff($order, $equal, $range))];
    }
}

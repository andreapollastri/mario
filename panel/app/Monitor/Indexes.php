<?php

namespace App\Monitor;

use App\Browser\Schema;

/**
 * Which index a query is missing: the columns it compares, then the one it ranges over or sorts by.
 */
final class Indexes
{
    private const int MOST = 4;

    /** @return list<string> the columns, or nothing when there is already one or no way to tell */
    public static function suggest(Shape $shape, string $table, ?Schema $schema): array
    {
        $lookups = $shape->lookups();
        $columns = $schema?->tables()[$table] ?? null ? $schema->columns($table) : null;
        $useful = fn (string $name): bool => $columns === null
            // Of several tables, without knowing their columns, any of them could be the owner.
            ? count($shape->tables) === 1 && preg_match('/\\bAS\\s+`?'.preg_quote($name, '/').'`?(?![\\w$])/i', $shape->text) !== 1
            : isset($columns[$name]) && preg_match('/text|blob|json|geometry|vector/i', (string) $columns[$name]['type']) !== 1;

        $wanted = array_values(array_filter($lookups['equal'], $useful));
        $tail = array_values(array_filter($lookups['range'] !== [] ? array_slice($lookups['range'], 0, 1) : $lookups['order'], $useful));
        $wanted = array_slice(array_values(array_unique([...$wanted, ...$tail])), 0, self::MOST);

        if ($wanted === [] || $columns === null) {
            return $wanted;
        }

        foreach ($schema->indexes($table) as $index) {
            if (array_slice($index['columns'], 0, count($wanted)) === $wanted) {
                return [];
            }
        }

        return $wanted;
    }
}

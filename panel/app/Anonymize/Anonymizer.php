<?php

namespace App\Anonymize;

use App\MariaDb\Sql;
use App\Models\Database;
use PDO;

/**
 * One database without the people in it. Every value that leaves (a cell of the data browser for who
 * may only see anonymized data, a download, a copy, a mirror, a transfer) goes through here.
 *
 * A column that points at another one becomes what that one becomes, so relations on names or emails
 * still hold; and columns that have to be unique stay unique.
 */
class Anonymizer
{
    /** Replacements of unique columns remembered to keep them different; then they get a suffix. */
    private const int REMEMBERED = 1_000_000;

    private const int CACHED = 5_000;

    /** @var array<string, array<string, array{name: string, type: string, category: string, nullable: bool, generated: bool, length: ?int, unique: bool, default: ?string, follows: ?array{0: string, 1: string}, view: bool}>> */
    private array $schema = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $stored = [];

    /** @var array<string, array<string, string>> */
    private array $cache = [];

    /** @var array<string, array<int, int>> */
    private array $made = [];

    private readonly Replacer $replacer;

    /**
     * @param  array<string, array<string, string>>  $rules  table => column => formatter
     */
    public function __construct(private readonly array $rules, private readonly string $locale = Catalog::DEFAULT_LOCALE)
    {
        $this->replacer = new Replacer($locale);
    }

    public static function for(Database $database): self
    {
        $rules = [];
        foreach ($database->maskRules()->get() as $rule) {
            $rules[$rule->table_name][$rule->column_name] = $rule->formatter;
        }

        return new self($rules, isset(Catalog::locales()[$database->mask_locale]) ? $database->mask_locale : Catalog::DEFAULT_LOCALE);
    }

    /** Learn the tables and columns of the database a session is in. */
    public function read(PDO $pdo): self
    {
        $this->schema = $this->stored = $this->cache = $this->made = [];

        $json = [];
        foreach ($pdo->query("SELECT TABLE_NAME AS t, CHECK_CLAUSE AS c FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CHECK_CLAUSE LIKE '%json_valid%'") as $row) {
            if (preg_match('/json_valid\(`((?:[^`]|``)+)`\)/', (string) $row['c'], $m) === 1) {
                $json[$row['t']][str_replace('``', '`', $m[1])] = true;
            }
        }

        $unique = [];
        foreach ($pdo->query('SELECT DISTINCT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND NON_UNIQUE = 0') as $row) {
            $unique[$row['t']][$row['c']] = true;
        }

        $follows = [];
        foreach ($pdo->query('SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS rt, REFERENCED_COLUMN_NAME AS rc FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_SCHEMA = DATABASE()') as $row) {
            $follows[$row['t']][$row['c']] = [(string) $row['rt'], (string) $row['rc']];
        }

        $columns = $pdo->query("SELECT c.TABLE_NAME AS t, c.COLUMN_NAME AS c, c.COLUMN_TYPE AS type, c.IS_NULLABLE AS nullable, c.CHARACTER_MAXIMUM_LENGTH AS length, c.COLUMN_DEFAULT AS def, c.EXTRA AS extra, k.TABLE_TYPE AS kind FROM information_schema.COLUMNS c JOIN information_schema.TABLES k ON k.TABLE_SCHEMA = c.TABLE_SCHEMA AND k.TABLE_NAME = c.TABLE_NAME WHERE c.TABLE_SCHEMA = DATABASE() AND k.TABLE_TYPE IN ('BASE TABLE', 'SYSTEM VERSIONED', 'VIEW') ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION");
        foreach ($columns as $row) {
            [$table, $column] = [(string) $row['t'], (string) $row['c']];
            $this->schema[$table][$column] = [
                'name' => $column,
                'type' => (string) $row['type'],
                'category' => Defaults::category((string) $row['type'], isset($json[$table][$column])),
                'nullable' => $row['nullable'] === 'YES',
                'generated' => preg_match('/\b(VIRTUAL|STORED|PERSISTENT) GENERATED\b/i', (string) $row['extra']) === 1,
                'length' => $row['length'] === null ? null : (int) $row['length'],
                'unique' => isset($unique[$table][$column]),
                'default' => $row['def'] === null ? null : (string) $row['def'],
                'follows' => $follows[$table][$column] ?? null,
                'view' => $row['kind'] === 'VIEW',
            ];
        }

        return $this;
    }

    /** @return list<string> the tables that hold rows, not the views */
    public function tables(): array
    {
        return array_map(strval(...), array_keys(array_filter($this->schema, fn (array $columns): bool => ! reset($columns)['view'])));
    }

    /**
     * The columns a copy writes: a generated one is worked out again by the server.
     *
     * @return list<array<string, mixed>>
     */
    public function storedColumns(string $table): array
    {
        return $this->stored[$table] ??= array_values(array_filter($this->schema[$table] ?? [], fn (array $column): bool => ! $column['generated']));
    }

    /**
     * What a column becomes, and why: chosen by an admin, following another column, or by default.
     *
     * @return array{formatter: string, source: string, table: string, column: string}
     */
    public function decision(string $table, string $column): array
    {
        $seen = [];
        while (($follows = $this->schema[$table][$column]['follows'] ?? null) !== null && ! isset($seen["{$table}.{$column}"])) {
            $seen["{$table}.{$column}"] = true;
            [$table, $column] = $follows;
        }

        $info = $this->schema[$table][$column] ?? null;
        $chosen = $this->rules[$table][$column] ?? null;
        $category = $info['category'] ?? 'text';

        if ($chosen !== null && Catalog::known($chosen, $this->locale) && (! in_array($category, ['enum', 'boolean', 'binary'], true) || in_array($chosen, ['keep', 'mask'], true))) {
            return ['formatter' => $chosen, 'source' => $seen === [] ? 'chosen' : 'follows', 'table' => $table, 'column' => $column];
        }

        return ['formatter' => Defaults::formatter($table, $column, $category), 'source' => $seen === [] ? 'default' : 'follows', 'table' => $table, 'column' => $column];
    }

    /** Whether the real value of a column can be seen: only these can be searched or sorted by. */
    public function keeps(string $table, string $column): bool
    {
        return $this->decision($table, $column)['formatter'] === 'keep';
    }

    /** The value that leaves instead of a real one. */
    public function value(string $table, string $column, ?string $value): ?string
    {
        $info = $this->schema[$table][$column] ?? null;
        if ($value === null) {
            return null;
        }

        $decision = $this->decision($table, $column);
        $formatter = $decision['formatter'];
        $category = $info['category'] ?? 'text';

        if ($formatter === 'keep') {
            return $value;
        }

        $context = $decision['table']."\0".$decision['column'];

        if ($formatter === 'mask') {
            return $this->hidden($info, $value, $context);
        }

        if ($value === '' || in_array($category, ['enum', 'boolean', 'binary'], true)) {
            return $value === '' ? '' : ($category === 'binary' ? $this->hidden($info, $value, $context) : $value);
        }

        $key = $table."\0".$column;
        if (isset($this->cache[$key][$value])) {
            return $this->cache[$key][$value];
        }

        $made = $this->replacer->replace($value, $formatter, $category, $info['length'] ?? null, $context);

        if ($info['unique'] ?? false) {
            $made = $this->different($made, $value, $formatter, $category, $info['length'], $context);
        }

        if (count($this->cache[$key] ?? []) >= self::CACHED) {
            $this->cache[$key] = [];
        }

        return $this->cache[$key][$value] = $made;
    }

    /**
     * A row as SQL, in the order of storedColumns().
     *
     * @param  list<?string>  $row
     * @return list<string>
     */
    public function literals(string $table, array $row): array
    {
        $literals = [];
        foreach ($this->storedColumns($table) as $i => $column) {
            $value = $this->value($table, $column['name'], $row[$i]);
            $literals[] = match (true) {
                $value === null => 'NULL',
                $column['category'] === 'binary' => $value === '' ? "''" : '0x'.bin2hex($value),
                in_array($column['category'], ['numeric', 'boolean'], true) && is_numeric($value) => $value,
                default => Sql::str($value),
            };
        }

        return $literals;
    }

    /**
     * Every table and column with what it becomes, for the page of the rules.
     *
     * @return array<string, list<array{name: string, type: string, formatter: string, source: string, follows: ?string, fixed: bool, chosen: ?string, default: string, sample: string}>>
     */
    public function plan(): array
    {
        $plan = [];
        foreach ($this->tables() as $table) {
            foreach ($this->schema[$table] as $name => $column) {
                $decision = $this->decision($table, (string) $name);
                $plan[$table][] = [
                    'name' => (string) $name,
                    'type' => $column['type'],
                    'formatter' => $decision['formatter'],
                    'source' => $decision['source'],
                    'follows' => $decision['source'] === 'follows' ? $decision['table'].'.'.$decision['column'] : null,
                    // An enumeration or a flag takes no invented value: only keep or hide.
                    'fixed' => in_array($column['category'], ['enum', 'boolean', 'binary'], true),
                    'chosen' => $this->rules[$table][$name] ?? null,
                    'default' => Defaults::formatter($table, (string) $name, $column['category']),
                    'sample' => $this->sample((string) $name, $column, $decision['formatter']),
                ];
            }
        }

        return $plan;
    }

    /** @param  array<string, mixed>  $column */
    private function sample(string $name, array $column, string $formatter): string
    {
        if ($formatter === 'keep') {
            return '';
        }
        if ($formatter === 'mask') {
            return $column['nullable'] ? 'NULL' : 'empty';
        }

        $example = match (true) {
            $column['category'] === 'numeric' => '4815162342',
            $column['category'] === 'date' => '1984-06-21',
            $column['category'] === 'datetime' => '2026-03-14 09:26:53',
            $column['category'] === 'json' => '{"contact":"ada@posta.it"}',
            $formatter === 'shape' => 'LVLDAA80A41H501U',
            str_contains($name, 'phone') => '+39 333 123 4567',
            $formatter === 'text' => 'Prefers calls after 5 pm.',
            default => 'Ada Lovelace',
        };

        return $this->replacer->replace($example, $formatter, $column['category'], $column['length'], 'sample|'.$name);
    }

    /** @param  array<string, mixed>|null  $column */
    private function hidden(?array $column, string $value, string $context): ?string
    {
        if ($column === null || $column['nullable']) {
            return null;
        }

        return match ($column['category']) {
            'numeric' => $column['unique'] ? (string) hexdec($this->replacer->digest($value, $context, 8)) : '0',
            'boolean' => '0',
            'date' => '1970-01-01',
            'datetime' => '1970-01-02 00:00:00',
            'time' => '00:00:00',
            'year' => '1970',
            'json' => '{}',
            'uuid' => '00000000-0000-0000-0000-000000000000',
            'inet4' => '0.0.0.0',
            'inet6' => '::',
            'enum' => preg_match("/^(?:enum|set)\('((?:[^']|'')*)'/i", (string) $column['type'], $m) === 1 ? str_replace("''", "'", $m[1]) : '',
            default => $column['unique'] ? $this->replacer->digest($value, $context, $column['length'] ?? 40) : '',
        };
    }

    /** Two different values never become the same one in a column that has to be unique. */
    private function different(string $made, string $value, string $formatter, string $category, ?int $length, string $context): string
    {
        $original = self::fingerprint($value);
        $this->made[$context] ??= [];

        for ($attempt = 1; ; $attempt++) {
            $key = self::fingerprint($made);
            $taken = $this->made[$context][$key] ?? null;
            if ($taken === $original) {
                return $made;
            }
            if ($taken === null && count($this->made[$context]) < self::REMEMBERED) {
                $this->made[$context][$key] = $original;

                return $made;
            }
            if ($attempt > 12 || count($this->made[$context]) >= self::REMEMBERED) {
                break;
            }
            $made = $this->replacer->replace($value, $formatter, $category, $length, $context, $attempt);
        }

        if ($category !== 'text') {
            return $made;
        }

        $digest = $this->replacer->digest(mb_strtolower($value), $context, 12);

        return $length === null || $length >= 16 ? mb_substr($made, 0, ($length ?? 200) - 13).'-'.$digest : substr($digest, 0, $length);
    }

    /** A number for a value as MariaDB compares it: case and trailing spaces do not count. */
    private static function fingerprint(string $value): int
    {
        return (int) hexdec(substr(hash('xxh3', mb_strtolower(rtrim($value))), 0, 15));
    }
}

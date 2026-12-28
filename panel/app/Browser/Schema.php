<?php

namespace App\Browser;

use App\Anonymize\Defaults;
use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\MariaDb\Sql;
use PDO;
use PDOException;

/**
 * What a database is made of: tables, columns, indexes, foreign keys, views, routines.
 */
class Schema
{
    /** @var array<string, array{name: string, kind: string, rows: ?int, size: int, engine: ?string, collation: ?string, comment: string, updated: ?string}>|null */
    private ?array $tables = null;

    /** @var array<string, array<string, array<string, mixed>>> */
    private array $columns = [];

    /** @var array<string, array<string, array<string, mixed>>> */
    private array $indexes = [];

    /** @var list<array<string, mixed>>|null */
    private ?array $foreignKeys = null;

    public function __construct(private readonly PDO $pdo, private readonly string $database) {}

    /**
     * Tables, views and sequences by name.
     *
     * @return array<string, array{name: string, kind: string, rows: ?int, size: int, engine: ?string, collation: ?string, comment: string, updated: ?string}>
     */
    public function tables(): array
    {
        if ($this->tables === null) {
            $this->tables = [];
            foreach ($this->rows('SELECT TABLE_NAME, TABLE_TYPE, ENGINE, TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH, TABLE_COLLATION, TABLE_COMMENT, UPDATE_TIME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME', [$this->database]) as $row) {
                $kind = match ($row['TABLE_TYPE']) {
                    'VIEW', 'SYSTEM VIEW' => 'view', 'SEQUENCE' => 'sequence', default => 'table',
                };
                $this->tables[(string) $row['TABLE_NAME']] = [
                    'name' => (string) $row['TABLE_NAME'],
                    'kind' => $kind,
                    'rows' => $kind === 'table' && $row['TABLE_ROWS'] !== null ? (int) $row['TABLE_ROWS'] : null,
                    'size' => (int) $row['DATA_LENGTH'] + (int) $row['INDEX_LENGTH'],
                    'engine' => $row['ENGINE'],
                    'collation' => $row['TABLE_COLLATION'],
                    'comment' => $kind === 'view' ? '' : (string) $row['TABLE_COMMENT'],
                    'updated' => $row['UPDATE_TIME'],
                ];
            }
        }

        return $this->tables;
    }

    /** @return array{name: string, kind: string, rows: ?int, size: int, engine: ?string, collation: ?string, comment: string, updated: ?string} */
    public function table(string $name): array
    {
        return $this->tables()[$name] ?? abort(404);
    }

    /**
     * @return array<string, array{name: string, type: string, category: string, nullable: bool, default: ?string, auto: bool, generated: ?string, stored: bool, on_update: bool, length: ?int, options: list<string>, comment: string, collation: ?string, primary: bool, unique: bool, invisible: bool}>
     */
    public function columns(string $table): array
    {
        if (isset($this->columns[$table])) {
            return $this->columns[$table];
        }

        $json = [];
        foreach ($this->rows("SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME = ? AND CHECK_CLAUSE LIKE '%json_valid%'", [$this->database, $table]) as $row) {
            if (preg_match('/json_valid\(`((?:[^`]|``)+)`\)/', (string) $row['CHECK_CLAUSE'], $m) === 1) {
                $json[str_replace('``', '`', $m[1])] = true;
            }
        }

        $alone = [];
        foreach ($this->indexes($table) as $index) {
            if ($index['unique'] && count($index['columns']) === 1) {
                $alone[$index['columns'][0]] = true;
            }
        }

        $columns = [];
        foreach ($this->rows('SELECT * FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$this->database, $table]) as $row) {
            $name = (string) $row['COLUMN_NAME'];
            $extra = strtolower((string) $row['EXTRA']);
            $columns[$name] = [
                'name' => $name,
                'type' => (string) $row['COLUMN_TYPE'],
                'category' => Defaults::category((string) $row['COLUMN_TYPE'], isset($json[$name])),
                'nullable' => $row['IS_NULLABLE'] === 'YES',
                // As the server writes it: 'text' in quotes, or an expression; NULL when there is none.
                'default' => $row['COLUMN_DEFAULT'] === null || strcasecmp((string) $row['COLUMN_DEFAULT'], 'NULL') === 0 ? null : (string) $row['COLUMN_DEFAULT'],
                'auto' => str_contains($extra, 'auto_increment'),
                'generated' => ($row['GENERATION_EXPRESSION'] ?? '') !== '' ? (string) $row['GENERATION_EXPRESSION'] : null,
                'stored' => str_contains($extra, 'stored') || str_contains($extra, 'persistent'),
                'on_update' => str_contains($extra, 'on update'),
                'length' => $row['CHARACTER_MAXIMUM_LENGTH'] === null ? null : (int) $row['CHARACTER_MAXIMUM_LENGTH'],
                'options' => self::options((string) $row['COLUMN_TYPE']),
                'comment' => (string) $row['COLUMN_COMMENT'],
                'collation' => $row['COLLATION_NAME'],
                'primary' => $row['COLUMN_KEY'] === 'PRI',
                'unique' => isset($alone[$name]),
                'invisible' => str_contains($extra, 'invisible'),
            ];
        }

        return $this->columns[$table] = $columns;
    }

    /** @return array<string, array{name: string, columns: list<string>, parts: list<string>, unique: bool, type: string}> */
    public function indexes(string $table): array
    {
        if (! isset($this->indexes[$table])) {
            $indexes = [];
            foreach ($this->rows('SELECT INDEX_NAME, COLUMN_NAME, NON_UNIQUE, SUB_PART, INDEX_TYPE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY INDEX_NAME, SEQ_IN_INDEX', [$this->database, $table]) as $row) {
                $name = (string) $row['INDEX_NAME'];
                $indexes[$name] ??= ['name' => $name, 'columns' => [], 'parts' => [], 'unique' => (int) $row['NON_UNIQUE'] === 0, 'type' => (string) $row['INDEX_TYPE']];
                $indexes[$name]['columns'][] = (string) $row['COLUMN_NAME'];
                $indexes[$name]['parts'][] = $row['COLUMN_NAME'].($row['SUB_PART'] === null ? '' : "({$row['SUB_PART']})");
            }
            uksort($indexes, fn (string $a, string $b): int => [$a !== 'PRIMARY', $a] <=> [$b !== 'PRIMARY', $b]);
            $this->indexes[$table] = $indexes;
        }

        return $this->indexes[$table];
    }

    /**
     * The columns that tell one row from the others: the primary key, or a unique index without NULLs.
     *
     * @return list<string> empty when there is nothing of the kind
     */
    public function identity(string $table): array
    {
        $indexes = $this->indexes($table);

        if (isset($indexes['PRIMARY'])) {
            return $indexes['PRIMARY']['columns'];
        }

        $columns = $this->columns($table);
        foreach ($indexes as $index) {
            if ($index['unique'] && $index['parts'] === $index['columns'] && ! array_any($index['columns'], fn (string $column): bool => $columns[$column]['nullable'] ?? true)) {
                return $index['columns'];
            }
        }

        return [];
    }

    /**
     * Every foreign key of the database.
     *
     * @return list<array{name: string, table: string, columns: list<string>, to: string, to_schema: string, to_columns: list<string>, on_delete: string, on_update: string}>
     */
    public function foreignKeys(): array
    {
        if ($this->foreignKeys === null) {
            $keys = [];
            foreach ($this->rows('SELECT k.CONSTRAINT_NAME, k.TABLE_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_SCHEMA, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.DELETE_RULE, r.UPDATE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME WHERE k.TABLE_SCHEMA = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION', [$this->database]) as $row) {
                $id = $row['TABLE_NAME']."\0".$row['CONSTRAINT_NAME'];
                $keys[$id] ??= [
                    'name' => (string) $row['CONSTRAINT_NAME'], 'table' => (string) $row['TABLE_NAME'], 'columns' => [],
                    'to' => (string) $row['REFERENCED_TABLE_NAME'], 'to_schema' => (string) $row['REFERENCED_TABLE_SCHEMA'], 'to_columns' => [],
                    'on_delete' => (string) $row['DELETE_RULE'], 'on_update' => (string) $row['UPDATE_RULE'],
                ];
                $keys[$id]['columns'][] = (string) $row['COLUMN_NAME'];
                $keys[$id]['to_columns'][] = (string) $row['REFERENCED_COLUMN_NAME'];
            }
            $this->foreignKeys = array_values($keys);
        }

        return $this->foreignKeys;
    }

    /** @return list<array<string, mixed>> the keys that start from a table */
    public function outgoing(string $table): array
    {
        return array_values(array_filter($this->foreignKeys(), fn (array $key): bool => $key['table'] === $table));
    }

    /** @return list<array<string, mixed>> the keys of other tables that point at a table */
    public function incoming(string $table): array
    {
        return array_values(array_filter($this->foreignKeys(), fn (array $key): bool => $key['to'] === $table && $key['to_schema'] === $this->database));
    }

    /**
     * Every table with its columns, in two queries: for the diagram, the completions of the console and
     * the API.
     *
     * @return array<string, array{key: string, name: string, kind: string, columns: list<array{name: string, type: string, primary: bool, foreign: bool}>, foreign_keys: list<array{key: string, columns: list<string>, foreign_columns: list<string>}>}>
     */
    public function outline(): array
    {
        $outline = $foreign = [];
        foreach ($this->foreignKeys() as $key) {
            foreach ($key['columns'] as $column) {
                $foreign[$key['table']][$column] = true;
            }
        }
        foreach ($this->tables() as $name => $table) {
            if ($table['kind'] !== 'sequence') {
                $outline[$name] = ['key' => (string) $name, 'name' => (string) $name, 'kind' => $table['kind'], 'columns' => [], 'foreign_keys' => array_map(
                    fn (array $key): array => ['key' => $key['to'], 'columns' => $key['columns'], 'foreign_columns' => $key['to_columns']], $this->outgoing((string) $name),
                )];
            }
        }
        foreach ($this->rows('SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION', [$this->database]) as $row) {
            if (isset($outline[$row['TABLE_NAME']])) {
                $outline[$row['TABLE_NAME']]['columns'][] = [
                    'name' => (string) $row['COLUMN_NAME'], 'type' => (string) $row['COLUMN_TYPE'],
                    'primary' => $row['COLUMN_KEY'] === 'PRI', 'foreign' => isset($foreign[$row['TABLE_NAME']][$row['COLUMN_NAME']]),
                ];
            }
        }

        return $outline;
    }

    /** The statement that makes a table or a view. */
    public function createStatement(string $table): string
    {
        $kind = $this->table($table)['kind'];
        $row = $this->rows('SHOW CREATE '.($kind === 'view' ? 'VIEW' : 'TABLE').' '.Sql::id($table))[0] ?? [];
        $sql = (string) (array_values($row)[1] ?? '');

        return $kind === 'view' ? (string) preg_replace('/ ALGORITHM=\w+| DEFINER=`(?:[^`]|``)*`@`(?:[^`]|``)*`/', '', $sql) : $sql;
    }

    /** @return list<array{name: string, event: string, timing: string, statement: string}> */
    public function triggers(string $table): array
    {
        return array_map(fn (array $row): array => ['name' => (string) $row['TRIGGER_NAME'], 'event' => (string) $row['EVENT_MANIPULATION'], 'timing' => (string) $row['ACTION_TIMING'], 'statement' => (string) $row['ACTION_STATEMENT']],
            $this->rows('SELECT TRIGGER_NAME, EVENT_MANIPULATION, ACTION_TIMING, ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE EVENT_OBJECT_SCHEMA = ? AND EVENT_OBJECT_TABLE = ? ORDER BY TRIGGER_NAME', [$this->database, $table]));
    }

    /** @return list<array{name: string, kind: string, returns: ?string}> procedures, functions and events */
    public function routines(): array
    {
        return array_map(fn (array $row): array => ['name' => (string) $row['n'], 'kind' => strtolower((string) $row['k']), 'returns' => $row['r']],
            $this->rows("SELECT ROUTINE_NAME AS n, ROUTINE_TYPE AS k, DTD_IDENTIFIER AS r FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ? UNION ALL SELECT EVENT_NAME, 'EVENT', NULL FROM information_schema.EVENTS WHERE EVENT_SCHEMA = ? ORDER BY 2, 1", [$this->database, $this->database]));
    }

    /**
     * How a value is read so that a page of rows stays small and printable.
     *
     * @param  array{name: string, type: string, category: string}  $column
     */
    public static function select(array $column, int $length): string
    {
        $id = Sql::id($column['name']);
        $type = strtolower($column['type']);

        return match (true) {
            preg_match('/^bit\b/', $type) === 1 => "BIN({$id})",
            preg_match('/geometry|point|linestring|polygon/', $type) === 1 => "ST_AsText({$id})",
            str_starts_with($type, 'vector') => "VEC_ToText({$id})",
            // Bytes: how many, then the first ones.
            $column['category'] === 'binary' => "CONCAT(OCTET_LENGTH({$id}), ':', HEX(LEFT({$id}, 64)))",
            in_array($column['category'], ['text', 'json'], true) => "LEFT({$id}, ".($length + 1).')',
            default => $id,
        };
    }

    /** The choices of an ENUM or a SET. @return list<string> */
    private static function options(string $type): array
    {
        if (preg_match('/^(?:enum|set)\((.*)\)/is', $type, $m) !== 1) {
            return [];
        }
        preg_match_all("/'((?:[^'\\\\]|''|\\\\.)*)'/", $m[1], $found);

        return array_map(fn (string $value): string => str_replace("''", "'", $value), $found[1]);
    }

    /**
     * @param  list<mixed>  $params
     * @return list<array<string, ?string>>
     */
    private function rows(string $sql, array $params = []): array
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($params);

            return $statement->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new EngineException(Server::explain($e), 0, $e);
        }
    }
}

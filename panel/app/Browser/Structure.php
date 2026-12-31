<?php

namespace App\Browser;

use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\MariaDb\Sql;
use Illuminate\Validation\ValidationException;
use PDOException;

/**
 * Changing what a database is made of: tables, columns, indexes, foreign keys.
 */
class Structure
{
    /** The types of the form, by group; anything else MariaDB knows can be typed. */
    public const array TYPES = [
        'Numbers' => ['int unsigned', 'bigint unsigned', 'int', 'bigint', 'smallint', 'tinyint', 'boolean', 'decimal(10,2)', 'double'],
        'Text' => ['varchar(255)', 'varchar(100)', 'char(2)', 'text', 'mediumtext', 'longtext', "enum('a','b')", 'json', 'uuid'],
        'Date and time' => ['datetime', 'timestamp', 'date', 'time', 'year'],
        'Other' => ['blob', 'longblob', 'binary(16)', 'inet6', 'point'],
    ];

    public const array RULES = ['RESTRICT', 'CASCADE', 'SET NULL', 'NO ACTION'];

    private const array TYPE_PATTERNS = [
        '/^(?:tinyint|smallint|mediumint|int|integer|bigint)(?:\(\d{1,3}\))?(?: unsigned)?(?: zerofill)?$/i',
        '/^(?:decimal|numeric|float|double)(?:\(\d{1,2}(?:, ?\d{1,2})?\))?(?: unsigned)?$/i',
        '/^(?:char|varchar|binary|varbinary|bit|vector)\(\d{1,5}\)$/i',
        '/^(?:tinytext|text|mediumtext|longtext|tinyblob|blob|mediumblob|longblob|json|uuid|inet4|inet6|date|year|boolean|bool|geometry|point|linestring|polygon|multipoint|multilinestring|multipolygon|geometrycollection)$/i',
        '/^(?:datetime|timestamp|time)(?:\([0-6]\))?$/i',
        "/^(?:enum|set)\\('(?:[^'\\\\]|'')*'(?:, ?'(?:[^'\\\\]|'')*')*\\)$/i",
    ];

    public function __construct(private readonly Browser $browser) {}

    /** @param  array{name: string, id?: bool, timestamps?: bool, comment?: ?string, columns?: list<array<string, mixed>>}  $input */
    public function createTable(array $input): void
    {
        $name = $this->name($input['name'], 'name');
        if (isset($this->browser->schema()->tables()[$name])) {
            throw ValidationException::withMessages(['name' => "There is already a {$name}."]);
        }

        $parts = $input['id'] ?? false ? ['`id` bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY'] : [];
        foreach ($input['columns'] ?? [] as $column) {
            if (trim((string) ($column['name'] ?? '')) !== '') {
                $parts[] = $this->definition($column);
            }
        }
        if ($input['timestamps'] ?? false) {
            $parts[] = '`created_at` timestamp NULL DEFAULT NULL';
            $parts[] = '`updated_at` timestamp NULL DEFAULT NULL';
        }
        if ($parts === []) {
            throw ValidationException::withMessages(['columns' => 'A table needs at least one column.']);
        }

        $this->run('CREATE TABLE '.Sql::id($name).' ('.implode(', ', $parts).')'.(filled($input['comment'] ?? null) ? ' COMMENT = '.Sql::str((string) $input['comment']) : ''));
    }

    /** @param  array{name?: string, comment?: ?string}  $input */
    public function updateTable(string $table, array $input): string
    {
        $info = $this->browser->schema()->table($table);

        if ($info['kind'] === 'table' && array_key_exists('comment', $input) && (string) $input['comment'] !== $info['comment']) {
            $this->run('ALTER TABLE '.Sql::id($table).' COMMENT = '.Sql::str((string) $input['comment']));
        }

        $name = $this->name($input['name'] ?? $table, 'name');
        if ($name !== $table) {
            $this->run('RENAME TABLE '.Sql::id($table).' TO '.Sql::id($name));
        }

        return $name;
    }

    public function dropTable(string $table): void
    {
        $kind = $this->browser->schema()->table($table)['kind'];
        $this->run('DROP '.strtoupper($kind).' '.Sql::id($table));
    }

    public function truncate(string $table): void
    {
        $this->onlyTable($table);
        $this->run('TRUNCATE TABLE '.Sql::id($table));
    }

    /** ANALYZE, OPTIMIZE or CHECK. Returns what the server says about it. */
    public function maintain(string $table, string $action): string
    {
        $this->onlyTable($table);
        $action = strtoupper($action);
        abort_unless(in_array($action, ['ANALYZE', 'OPTIMIZE', 'CHECK'], true), 422);

        try {
            $rows = $this->browser->owner()->query("{$action} TABLE ".Sql::id($table))->fetchAll();
        } catch (PDOException $e) {
            throw new EngineException(Server::explain($e), 0, $e);
        }

        return self::said($rows);
    }

    /** What MariaDB answers to CHECK, ANALYZE and OPTIMIZE, in a line. @param  list<array<string, mixed>>  $rows */
    public static function said(array $rows): string
    {
        $bad = array_values(array_filter($rows, fn (array $row): bool => in_array(strtolower((string) $row['Msg_type']), ['error', 'warning'], true)));

        return $bad !== [] ? (string) $bad[0]['Msg_text'] : 'OK';
    }

    /** @param  array<string, mixed>  $input */
    public function addColumn(string $table, array $input): void
    {
        $this->onlyTable($table);
        $this->run('ALTER TABLE '.Sql::id($table).' ADD COLUMN '.$this->definition($input).$this->position($table, $input['after'] ?? null));
    }

    /** @param  array<string, mixed>  $input */
    public function changeColumn(string $table, string $column, array $input): void
    {
        $this->onlyTable($table);
        $old = $this->column($table, $column);
        if ($old['generated'] !== null) {
            throw ValidationException::withMessages(['column' => "{$column} is worked out from other columns: change it from the SQL page."]);
        }

        // A collation of its own stays, unless the type is not text any more.
        $collation = $this->browser->schema()->table($table)['collation'];
        $keep = $old['collation'] !== null && $old['collation'] !== $collation && preg_match('/^(?:(?:var)?char|\w*text|enum|set)\b/i', trim((string) $input['type'])) === 1 ? ' COLLATE '.$old['collation'] : '';
        $this->run('ALTER TABLE '.Sql::id($table).' CHANGE COLUMN '.Sql::id($column).' '.$this->definition($input + ['on_update' => $old['on_update']], $keep).$this->position($table, $input['after'] ?? null, $column));
    }

    public function dropColumn(string $table, string $column): void
    {
        $this->onlyTable($table);
        $this->column($table, $column);
        $this->run('ALTER TABLE '.Sql::id($table).' DROP COLUMN '.Sql::id($column));
    }

    /** @param  array{name?: ?string, type: string, columns: list<string>}  $input */
    public function addIndex(string $table, array $input): void
    {
        $this->onlyTable($table);
        $columns = array_map(function (string $column) use ($table): string {
            $info = $this->column($table, $column);

            // Long text is indexed by its beginning.
            return Sql::id($column).(preg_match('/text|blob/i', $info['type']) === 1 ? '(191)' : '');
        }, array_values(array_unique($input['columns'])));
        $name = filled($input['name'] ?? null) ? $this->name((string) $input['name'], 'name') : mb_substr($table.'_'.implode('_', $input['columns']).'_'.strtolower($input['type']), 0, 64);

        $what = match ($input['type']) {
            'primary' => 'ADD PRIMARY KEY',
            'unique' => 'ADD UNIQUE INDEX '.Sql::id($name),
            'fulltext' => 'ADD FULLTEXT INDEX '.Sql::id($name),
            default => 'ADD INDEX '.Sql::id($name),
        };
        if ($input['type'] === 'fulltext') {
            $columns = array_map(fn (string $column): string => (string) preg_replace('/\(191\)$/', '', $column), $columns);
        }
        $this->run('ALTER TABLE '.Sql::id($table)." {$what} (".implode(', ', $columns).')');
    }

    public function dropIndex(string $table, string $index): void
    {
        $this->onlyTable($table);
        abort_unless(isset($this->browser->schema()->indexes($table)[$index]), 404);
        $this->run('ALTER TABLE '.Sql::id($table).' DROP '.($index === 'PRIMARY' ? 'PRIMARY KEY' : 'INDEX '.Sql::id($index)));
    }

    /** @param  array{name?: ?string, column: string, to: string, to_column: string, on_delete: string, on_update: string}  $input */
    public function addForeignKey(string $table, array $input): void
    {
        $this->onlyTable($table);
        $this->onlyTable($input['to']);
        $this->column($table, $input['column']);
        $this->column($input['to'], $input['to_column']);
        $name = filled($input['name'] ?? null) ? $this->name((string) $input['name'], 'name') : mb_substr("{$table}_{$input['column']}_foreign", 0, 64);
        [$delete, $update] = [strtoupper($input['on_delete']), strtoupper($input['on_update'])];
        abort_unless(in_array($delete, self::RULES, true) && in_array($update, self::RULES, true), 422);

        $this->run('ALTER TABLE '.Sql::id($table).' ADD CONSTRAINT '.Sql::id($name).' FOREIGN KEY ('.Sql::id($input['column']).') REFERENCES '.Sql::id($input['to']).' ('.Sql::id($input['to_column']).") ON DELETE {$delete} ON UPDATE {$update}");
    }

    public function dropForeignKey(string $table, string $key): void
    {
        abort_unless(array_any($this->browser->schema()->outgoing($table), fn (array $found): bool => $found['name'] === $key), 404);
        $this->run('ALTER TABLE '.Sql::id($table).' DROP FOREIGN KEY '.Sql::id($key));
    }

    /**
     * A column as SQL: name, type, NULL, default, comment.
     *
     * @param  array<string, mixed>  $column  name, type, nullable, auto, default_kind (none|null|value|expression), default, comment
     */
    private function definition(array $column, string $collation = ''): string
    {
        $name = $this->name((string) ($column['name'] ?? ''), 'name');
        $type = $this->type((string) ($column['type'] ?? ''));
        $nullable = (bool) ($column['nullable'] ?? false);
        $auto = (bool) ($column['auto'] ?? false);
        $default = (string) ($column['default'] ?? '');
        $kind = $column['default_kind'] ?? ($default !== '' ? 'value' : 'none');

        $sql = Sql::id($name).' '.$type.$collation.($nullable ? ' NULL' : ' NOT NULL');
        if ($auto) {
            $sql .= ' AUTO_INCREMENT';
        } else {
            $sql .= match ($kind) {
                'null' => $nullable ? ' DEFAULT NULL' : throw ValidationException::withMessages(['default' => "{$name} cannot start as NULL: it does not allow NULL."]),
                'value' => ' DEFAULT '.Sql::str($default),
                'expression' => ' DEFAULT '.$this->expression($default),
                default => '',
            };
        }
        if ($column['on_update'] ?? false) {
            $sql .= ' ON UPDATE current_timestamp()';
        }

        return $sql.(filled($column['comment'] ?? null) ? ' COMMENT '.Sql::str((string) $column['comment']) : '');
    }

    /** What the server works out when a row is added: a function of this list, or a number or a text. */
    private function expression(string $expression): string
    {
        $expression = trim($expression);

        if (preg_match('/^(?:current_timestamp|now|uuid|uuid_v7|curdate|current_date|curtime|rand|json_object|json_array|true|false|nextval)(?:\((?:[0-6]|`[A-Za-z0-9_]+`(?:\.`[A-Za-z0-9_]+`)?)?\))?$/i', $expression) !== 1
            && preg_match("/^(?:-?\d+(?:\.\d+)?|'(?:[^'\\\\]|'')*')$/", $expression) !== 1) {
            throw ValidationException::withMessages(['default' => 'As an expression, type a function like current_timestamp(), uuid() or curdate(). For anything longer, use the SQL page.']);
        }

        return $expression;
    }

    private function type(string $type): string
    {
        $type = trim((string) preg_replace('/\s+/', ' ', $type));

        if (! array_any(self::TYPE_PATTERNS, fn (string $pattern): bool => preg_match($pattern, $type) === 1)) {
            throw ValidationException::withMessages(['type' => $type === '' ? 'Pick a type.' : "{$type} is not a type this form knows: varchar(190), decimal(10,2), enum('a','b')… For anything else, use the SQL page."]);
        }

        return $type;
    }

    private function name(string $name, string $field): string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 64 || preg_match('/[\x00-\x1f\x7f`\/\\\\.]/', $name) === 1) {
            throw ValidationException::withMessages([$field => 'Type a name of up to 64 characters, without dots, slashes and backticks.']);
        }

        return $name;
    }

    private function position(string $table, ?string $after, ?string $self = null): string
    {
        if ($after === null || $after === '' || $after === $self) {
            return '';
        }
        if ($after === ':first') {
            return ' FIRST';
        }
        $this->column($table, $after);

        return ' AFTER '.Sql::id($after);
    }

    /** @return array<string, mixed> */
    private function column(string $table, string $column): array
    {
        return $this->browser->schema()->columns($table)[$column] ?? throw ValidationException::withMessages(['column' => "There is no column {$column} in {$table}."]);
    }

    public function onlyTable(string $table): void
    {
        abort_unless($this->browser->schema()->table($table)['kind'] === 'table', 422, 'This works on tables only.');
    }

    private function run(string $sql): void
    {
        try {
            $this->browser->owner()->exec($sql);
        } catch (PDOException $e) {
            throw new EngineException(Server::explain($e), 0, $e);
        }
    }
}

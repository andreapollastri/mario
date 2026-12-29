<?php

namespace App\Browser;

use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\MariaDb\Sql;
use Illuminate\Validation\ValidationException;
use PDO;
use PDOException;
use PDOStatement;

/**
 * The rows of a table: a page of them, one of them, and changing them.
 */
class Rows
{
    /** column operator => label */
    public const array OPERATORS = [
        'eq' => 'is', 'ne' => 'is not', 'contains' => 'contains', 'starts' => 'starts with',
        'gt' => '>', 'gte' => '≥', 'lt' => '<', 'lte' => '≤', 'in' => 'is one of (a, b, c)', 'null' => 'is NULL', 'filled' => 'is not NULL',
    ];

    /** Values that are worked out by the server when the row is written. */
    public const array FUNCTIONS = ['now' => 'NOW()', 'uuid' => 'UUID()', 'default' => 'DEFAULT'];

    /** Tables with fewer rows than this (by the server's own guess) are counted exactly. */
    private const int COUNT_UP_TO = 500_000;

    public function __construct(private readonly Browser $browser) {}

    /**
     * @param  array{page?: int, per?: int, sort?: ?string, dir?: ?string, q?: ?string, filters?: list<array{c: string, o: string, v: ?string}>}  $query
     * @return array{columns: array<string, array<string, mixed>>, rows: list<array{key: ?string, cells: array<string, array<string, mixed>>}>, page: int, per: int, total: ?int, exact: bool, more: bool, sort: ?string, dir: string, identity: list<string>}
     */
    public function page(string $table, array $query): array
    {
        $schema = $this->browser->schema();
        $info = $schema->table($table);
        $columns = $schema->columns($table);
        $identity = $schema->identity($table);
        $per = max(1, min(500, $query['per'] ?? (int) config('mario.browser.page_size', 50)));
        $page = max(1, $query['page'] ?? 1);
        [$where, $params] = $this->conditions($table, $columns, $query);

        $sort = $query['sort'] ?? null;
        $sort = $sort !== null && isset($columns[$sort]) && $this->browser->sees($table, $sort) ? $sort : null;
        $dir = ($query['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        // Without an order two pages could show the same row.
        $order = array_unique([...($sort === null ? [] : [$sort]), ...$identity]);
        $orderBy = $order === [] ? '' : ' ORDER BY '.implode(', ', array_map(fn (string $column): string => Sql::id($column).($dir === 'desc' ? ' DESC' : ''), $order));

        // One more row than the page holds says whether there is another page.
        $statement = $this->run($this->browser->reader(), 'SELECT '.$this->select($columns, $identity).' FROM '.Sql::id($table).$where.$orderBy.' LIMIT '.($per + 1).' OFFSET '.(($page - 1) * $per), $params);
        $raw = $statement->fetchAll(PDO::FETCH_NUM);
        $more = count($raw) > $per;

        [$total, $exact] = $where === '' && $info['kind'] === 'table' && ($info['rows'] ?? 0) > self::COUNT_UP_TO
            ? [$info['rows'], false]
            : $this->count($table, $where, $params);
        if (! $more && ($raw !== [] || $page === 1)) {
            [$total, $exact] = [($page - 1) * $per + count($raw), true];
        }

        return [
            'columns' => $columns,
            'rows' => array_map(fn (array $row): array => $this->present($table, $columns, $identity, $row), array_slice($raw, 0, $per)),
            'page' => $page, 'per' => $per, 'total' => $total, 'exact' => $exact, 'more' => $more,
            'sort' => $sort, 'dir' => $dir, 'identity' => $identity,
        ];
    }

    /**
     * One row, whole.
     *
     * @return array{key: string, cells: array<string, array<string, mixed>>, version: string}
     */
    public function find(string $table, string $key): array
    {
        $schema = $this->browser->schema();
        $schema->table($table);
        $columns = $schema->columns($table);
        $identity = $schema->identity($table);
        $this->refuseHiddenKey($table, $identity);
        [$where, $params] = $this->byKey($identity, $key, $columns);

        $row = $this->run($this->browser->reader(), 'SELECT '.$this->select($columns, $identity, 1_000_000).' FROM '.Sql::id($table).$where.' LIMIT 1', $params)->fetch(PDO::FETCH_NUM);
        abort_if($row === false, 404, 'This row is not in the table any more.');

        return ['version' => $this->version(array_slice($row, 0, count($columns)))] + $this->present($table, $columns, $identity, $row, 1_000_000);
    }

    /** The bytes of one cell, for a download. */
    public function cell(string $table, string $key, string $column): ?string
    {
        $schema = $this->browser->schema();
        $schema->table($table);
        $columns = $schema->columns($table);
        abort_unless(isset($columns[$column]), 404);
        $identity = $schema->identity($table);
        $this->refuseHiddenKey($table, $identity);
        [$where, $params] = $this->byKey($identity, $key, $columns);
        $value = $this->run($this->browser->reader(), 'SELECT '.Sql::id($column).' FROM '.Sql::id($table).$where.' LIMIT 1', $params)->fetchColumn();
        abort_if($value === false, 404);

        return $this->browser->masked() ? $this->browser->anonymizer()->value($table, $column, $value === null ? null : (string) $value) : $value;
    }

    /**
     * How many rows of other tables point at a row.
     *
     * @param  array<string, array<string, mixed>>  $cells
     * @return list<array{table: string, column: string, value: string, name: string, count: int}>
     */
    public function references(string $table, array $cells): array
    {
        $found = [];
        foreach ($this->browser->schema()->incoming($table) as $key) {
            [$column, $to] = [$key['columns'][0], $key['to_columns'][0]];
            $value = $cells[$to]['value'] ?? null;
            if (count($key['columns']) !== 1 || $value === null || ! $this->browser->sees($table, $to) || ! $this->browser->sees($key['table'], $column)) {
                continue;
            }
            [$count] = $this->count($key['table'], ' WHERE '.Sql::id($column).' = ?', [$value]);
            if ($count !== null) {
                $found[] = ['table' => $key['table'], 'column' => $column, 'value' => $value, 'name' => $key['name'], 'count' => $count];
            }
        }

        return $found;
    }

    /**
     * The rows a foreign key can point at, for the form: their value, and something to know them by.
     *
     * @return array<string, string>
     */
    public function choices(string $table, string $column, int $limit = 100): array
    {
        $columns = $this->browser->schema()->columns($table);
        $label = array_find(array_keys($columns), fn (string|int $name): bool => preg_match('/^(name|title|label|email|username|slug|code|description)$/i', (string) $name) === 1 && (string) $name !== $column)
            ?? array_find(array_keys($columns), fn (string|int $name): bool => $columns[$name]['category'] === 'text' && (string) $name !== $column);
        $statement = $this->run($this->browser->reader(), 'SELECT '.Sql::id($column).($label === null ? ", ''" : ', LEFT('.Sql::id((string) $label).', 60)').' FROM '.Sql::id($table).' ORDER BY '.Sql::id($column).' LIMIT '.$limit, []);

        return array_map(strval(...), $statement->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Add a row. Returns its key, when the table has one.
     *
     * @param  array<string, mixed>  $values  column => text, null, or ['function' => 'now']
     */
    public function insert(string $table, array $values): ?string
    {
        $columns = $this->writable($table);
        $names = $marks = $params = [];

        foreach ($values as $column => $value) {
            $this->known($columns, (string) $column);
            $names[] = Sql::id((string) $column);
            $marks[] = $this->mark($columns[$column], $value, $params);
        }

        $pdo = $this->browser->writer();
        $this->run($pdo, 'INSERT INTO '.Sql::id($table).' ('.implode(', ', $names).') VALUES ('.implode(', ', $marks).')', $params, $columns);
        $auto = $pdo->lastInsertId();
        $key = [];
        foreach ($this->browser->schema()->identity($table) as $column) {
            $value = $values[$column] ?? null;
            if (is_string($value) && $value !== '') {
                $key[$column] = $value;
            } elseif ($columns[$column]['auto'] && $auto !== false && $auto !== '0') {
                $key[$column] = $auto;
            } else {
                return null;
            }
        }

        return $key === [] ? null : RowKey::encode($key);
    }

    /**
     * Change some columns of a row. Returns its key, which may have changed too.
     *
     * @param  array<string, mixed>  $values
     * @param  ?string  $version  what the person was looking at: refused when the row is another by now
     */
    public function update(string $table, string $key, array $values, ?string $version = null): string
    {
        $columns = $this->writable($table);
        $identity = $this->browser->schema()->identity($table);
        [$where, $keyParams] = $this->byKey($identity, $key, $columns);

        if ($version !== null && ! hash_equals($this->find($table, $key)['version'], $version)) {
            throw ValidationException::withMessages(['row' => 'Somebody changed this row in the meantime: look at it again before saving.']);
        }

        $sets = $params = [];
        foreach ($values as $column => $value) {
            $this->known($columns, (string) $column);
            $sets[] = Sql::id((string) $column).' = '.$this->mark($columns[$column], $value, $params);
        }

        if ($sets !== []) {
            $this->run($this->browser->writer(), 'UPDATE '.Sql::id($table).' SET '.implode(', ', $sets).$where.' LIMIT 1', [...$params, ...$keyParams], $columns);
        }

        $now = RowKey::decode($key, $identity);
        foreach ($identity as $column) {
            if (is_string($values[$column] ?? null)) {
                $now[$column] = $values[$column];
            }
        }

        return RowKey::encode($now);
    }

    /**
     * Change values in many rows, the way the grid sends them: each one with what the person was looking
     * at. When one of them is something else by now, or is refused, none is written.
     *
     * @param  list<array{key: string, cells: list<array{column: string, was: ?string, value: ?string}>}>  $changes
     */
    public function change(string $table, array $changes): int
    {
        $columns = $this->writable($table);
        $identity = $this->browser->schema()->identity($table);
        // MyISAM and Aria take nothing back: "all or none" is true there for one row only.
        $engine = (string) $this->browser->schema()->table($table)['engine'];
        if (count($changes) > 1 && strcasecmp($engine, 'InnoDB') !== 0) {
            throw ValidationException::withMessages(['row' => "{$table} is a {$engine} table, which cannot take a change back when the next one fails: save one row at a time. Nothing was saved."]);
        }

        $pdo = $this->browser->writer();
        $pdo->beginTransaction();
        $row = '';

        try {
            foreach ($changes as ['key' => $key, 'cells' => $cells]) {
                [$where, $keyParams] = $this->byKey($identity, $key, $columns);
                $row = $this->label(RowKey::decode($key, $identity));
                array_walk($cells, fn (array $cell) => $this->known($columns, $cell['column']));
                $touched = array_intersect_key($columns, array_flip(array_column($cells, 'column')));

                $now = $this->run($pdo, 'SELECT '.$this->select($touched, $identity).' FROM '.Sql::id($table).$where.' LIMIT 1 FOR UPDATE', $keyParams)->fetch(PDO::FETCH_NUM);
                if ($now === false) {
                    throw ValidationException::withMessages(['row' => "{$row} is not in the table any more. Nothing was saved."]);
                }
                $now = $this->present($table, $touched, $identity, $now)['cells'];

                $sets = $params = [];
                foreach ($cells as ['column' => $column, 'was' => $was, 'value' => $value]) {
                    if ($now[$column]['cut']) {
                        throw ValidationException::withMessages(['row' => "{$row}: {$column} is too long to change from the grid. Open the row. Nothing was saved."]);
                    }
                    if ($now[$column]['value'] !== $was) {
                        throw ValidationException::withMessages(['row' => "{$row}: somebody changed {$column} in the meantime. Reload the page to see it. Nothing was saved."]);
                    }
                    $sets[] = Sql::id($column).' = '.$this->mark($columns[$column], $value, $params);
                }
                $this->run($pdo, 'UPDATE '.Sql::id($table).' SET '.implode(', ', $sets).$where.' LIMIT 1', [...$params, ...$keyParams], $columns);
            }
            $pdo->commit();
        } catch (EngineException $e) {
            throw new EngineException("{$row}: ".rtrim($e->getMessage(), '.').'. Nothing was saved.', 0, $e);
        } finally {
            $pdo->inTransaction() && $pdo->rollBack();
        }

        return count($changes);
    }

    /** @param  list<string>  $keys */
    public function delete(string $table, array $keys): int
    {
        $columns = $this->writable($table);
        $identity = $this->browser->schema()->identity($table);
        $pdo = $this->browser->writer();
        $deleted = 0;
        $pdo->beginTransaction();

        try {
            foreach ($keys as $key) {
                [$where, $params] = $this->byKey($identity, $key, $columns);
                $deleted += $this->run($pdo, 'DELETE FROM '.Sql::id($table).$where.' LIMIT 1', $params)->rowCount();
            }
            $pdo->commit();
        } catch (EngineException $e) {
            $pdo->inTransaction() && $pdo->rollBack();

            throw $e;
        }

        return $deleted;
    }

    /**
     * The WHERE of a search and its filters.
     *
     * @param  array<string, array<string, mixed>>  $columns
     * @param  array{q?: ?string, filters?: list<array{c: string, o: string, v: ?string}>}  $query
     * @return array{0: string, 1: list<string>}
     */
    public function conditions(string $table, array $columns, array $query): array
    {
        $parts = $params = [];
        $like = fn (string $value): string => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);

        $search = trim((string) ($query['q'] ?? ''));
        if ($search !== '') {
            $any = [];
            foreach ($columns as $name => $column) {
                if (! $this->browser->sees($table, (string) $name)) {
                    continue;
                }
                if (in_array($column['category'], ['text', 'json', 'enum', 'uuid', 'date', 'datetime'], true)) {
                    $any[] = 'CONVERT('.Sql::id((string) $name).' USING utf8mb4) LIKE ?';
                    $params[] = '%'.$like($search).'%';
                } elseif ($column['category'] === 'numeric' && is_numeric($search)) {
                    $any[] = Sql::id((string) $name).' = ?';
                    $params[] = $search;
                }
            }
            $parts[] = $any === [] ? '1 = 0' : '('.implode(' OR ', $any).')';
        }

        foreach ($query['filters'] ?? [] as $filter) {
            $name = $filter['c'];
            // Looking for a hidden value would be a way to find it out.
            if (! isset($columns[$name]) || ! isset(self::OPERATORS[$filter['o']]) || ! $this->browser->sees($table, $name)) {
                continue;
            }
            $id = Sql::id($name);
            $value = (string) ($filter['v'] ?? '');
            $mark = $columns[$name]['category'] === 'binary' ? 'UNHEX(?)' : '?';
            $cast = $columns[$name]['category'] === 'binary' ? preg_replace('/^0x/i', '', $value) : $value;

            switch ($filter['o']) {
                case 'null': $parts[] = "{$id} IS NULL";
                    break;
                case 'filled': $parts[] = "{$id} IS NOT NULL";
                    break;
                case 'in':
                    $list = array_values(array_filter(array_map(trim(...), explode(',', $value)), fn (string $item): bool => $item !== ''));
                    $parts[] = $list === [] ? '1 = 0' : "{$id} IN (".implode(', ', array_fill(0, count($list), '?')).')';
                    array_push($params, ...$list);
                    break;
                case 'contains': $parts[] = "CONVERT({$id} USING utf8mb4) LIKE ?";
                    $params[] = '%'.$like($value).'%';
                    break;
                case 'starts': $parts[] = "CONVERT({$id} USING utf8mb4) LIKE ?";
                    $params[] = $like($value).'%';
                    break;
                default:
                    $operator = ['eq' => '=', 'ne' => '<>', 'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<='][$filter['o']];
                    // "is not x" also finds the rows without a value.
                    $parts[] = $operator === '<>' ? "({$id} <> {$mark} OR {$id} IS NULL)" : "{$id} {$operator} {$mark}";
                    $params[] = (string) $cast;
            }
        }

        return [$parts === [] ? '' : ' WHERE '.implode(' AND ', $parts), $params];
    }

    /**
     * Rows that match, or null when counting them takes too long.
     *
     * @param  list<string>  $params
     * @return array{0: ?int, 1: bool}
     */
    private function count(string $table, string $where, array $params): array
    {
        try {
            $statement = $this->browser->reader()->prepare('SET STATEMENT max_statement_time = 3 FOR SELECT COUNT(*) FROM '.Sql::id($table).$where);
            $statement->execute($params);

            return [(int) $statement->fetchColumn(), true];
        } catch (PDOException) {
            return [null, false];
        }
    }

    /**
     * The columns as they are shown, then the values of the key as they are.
     *
     * @param  array<string, array<string, mixed>>  $columns
     * @param  list<string>  $identity
     */
    private function select(array $columns, array $identity, ?int $length = null): string
    {
        // To replace a value the whole of it is needed: the same one always becomes the same.
        $length ??= $this->browser->masked() ? 1_000_000 : (int) config('mario.browser.cell_length', 120);

        return implode(', ', [
            ...array_map(fn (array $column): string => Schema::select($column, $length), array_values($columns)),
            ...array_map(Sql::id(...), $identity),
        ]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $columns
     * @param  list<string>  $identity
     * @param  list<?string>  $row
     * @return array{key: ?string, cells: array<string, array{value: ?string, cut: bool, bytes: ?int, masked: bool}>}
     */
    private function present(string $table, array $columns, array $identity, array $row, ?int $length = null): array
    {
        $length ??= (int) config('mario.browser.cell_length', 120);
        $cells = [];
        $i = 0;

        foreach ($columns as $name => $column) {
            $value = $row[$i++];
            $bytes = null;
            $masked = false;

            if ($this->browser->masked()) {
                $masked = $value !== null && ! $this->browser->anonymizer()->keeps($table, (string) $name);
                $value = $column['category'] === 'binary' ? ($masked ? null : $value) : $this->browser->anonymizer()->value($table, (string) $name, $value);
            }
            if ($value !== null && $column['category'] === 'binary' && preg_match('/^(\d+):([0-9A-F]*)$/', $value, $m) === 1) {
                [$bytes, $value] = [(int) $m[1], $m[2] === '' ? '' : '0x'.$m[2]];
            }
            $cut = $value !== null && (mb_strlen($value) > $length || ($bytes !== null && $bytes > 64));
            $cells[(string) $name] = ['value' => $cut ? mb_substr((string) $value, 0, $length) : $value, 'cut' => $cut, 'bytes' => $bytes, 'masked' => $masked];
        }

        $key = null;
        if ($identity !== [] && ! array_any($identity, fn (string $column): bool => ! $this->browser->sees($table, $column))) {
            $key = RowKey::encode(array_combine($identity, array_slice($row, count($columns), count($identity))));
        }

        return ['key' => $key, 'cells' => $cells];
    }

    /**
     * @param  list<string>  $identity
     * @param  array<string, array<string, mixed>>  $columns
     * @return array{0: string, 1: list<string>}
     */
    private function byKey(array $identity, string $key, array $columns): array
    {
        abort_if($identity === [], 422, 'This table has no primary key and no unique index: its rows cannot be told apart. Use the SQL page.');
        $values = RowKey::decode($key, $identity);

        return [' WHERE '.implode(' AND ', array_map(fn (string $column): string => Sql::id($column).' = '.(str_starts_with(strtolower($columns[$column]['type']), 'bit') ? 'CAST(? AS UNSIGNED)' : '?'), $identity)), array_values($values)];
    }

    /** What a row is called in a message: id 12. @param  array<string, string>  $key */
    private function label(array $key): string
    {
        return implode(', ', array_map(fn (string|int $column, string $value): string => $column.' '.mb_strimwidth($value, 0, 40, '…'), array_keys($key), $key));
    }

    /** @param  list<string>  $identity */
    private function refuseHiddenKey(string $table, array $identity): void
    {
        abort_if(array_any($identity, fn (string $column): bool => ! $this->browser->sees($table, $column)), 403);
    }

    /** @return array<string, array<string, mixed>> */
    private function writable(string $table): array
    {
        $info = $this->browser->schema()->table($table);
        abort_unless($info['kind'] === 'table', 422, 'Only the rows of tables can be changed here.');

        return $this->browser->schema()->columns($table);
    }

    /** @param  array<string, array<string, mixed>>  $columns */
    private function known(array $columns, string $column): void
    {
        if (! isset($columns[$column])) {
            throw ValidationException::withMessages(['row' => "There is no column {$column}."]);
        }
        if ($columns[$column]['generated'] !== null) {
            throw ValidationException::withMessages(['row' => "{$column} is worked out by the server: it cannot be written."]);
        }
    }

    /**
     * What stands for a value in a statement.
     *
     * @param  array<string, mixed>  $column
     * @param  list<?string>  $params
     */
    private function mark(array $column, mixed $value, array &$params): string
    {
        if (is_array($value)) {
            return self::FUNCTIONS[$value['function'] ?? ''] ?? throw ValidationException::withMessages(['row' => 'That is not a function of the list.']);
        }

        if ($value === null) {
            return 'NULL';
        }

        $value = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        $type = strtolower((string) $column['type']);

        if (preg_match('/^bit\b/', $type) === 1) {
            if (preg_match('/^[01]{1,64}$/', $value) !== 1) {
                throw ValidationException::withMessages(['row' => "{$column['name']}: type its bits, like 1010."]);
            }

            return "b'{$value}'";
        }

        if (preg_match('/geometry|point|linestring|polygon/', $type) === 1) {
            $params[] = $value;

            return 'ST_GeomFromText(?)';
        }

        if (str_starts_with($type, 'vector')) {
            $params[] = $value;

            return 'VEC_FromText(?)';
        }

        if ($column['category'] === 'binary' && preg_match('/^0x((?:[0-9a-f]{2})*)$/i', $value, $m) === 1) {
            $params[] = (string) hex2bin($m[1]);

            return '?';
        }

        if ($value === '' && in_array($column['category'], ['numeric', 'date', 'datetime', 'time', 'year', 'uuid', 'inet4', 'inet6', 'boolean'], true)) {
            if ($column['nullable']) {
                return 'NULL';
            }

            throw ValidationException::withMessages(['row' => "{$column['name']} needs a value."]);
        }

        $params[] = $value;

        return '?';
    }

    /** @param  list<?string>  $values */
    private function version(array $values): string
    {
        return hash('xxh128', serialize($values));
    }

    /**
     * @param  list<?string>  $params
     * @param  array<string, array<string, mixed>>  $columns
     */
    private function run(PDO $pdo, string $sql, array $params = [], array $columns = []): PDOStatement
    {
        try {
            $statement = $pdo->prepare($sql);
            $statement->execute($params);

            return $statement;
        } catch (PDOException $e) {
            throw new EngineException(Server::explain($e), 0, $e);
        }
    }
}

<?php

namespace App\Browser;

use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\MariaDb\Sql;
use PDOException;

/**
 * The rows of a table as CSV, JSON or SQL, written as they are read: the size of the table does not
 * matter. For who may only see anonymized data, or when asked, values are replaced on the way.
 */
class Export
{
    public const array FORMATS = ['csv' => 'text/csv; charset=UTF-8', 'json' => 'application/json', 'sql' => 'application/sql'];

    public function __construct(private readonly Browser $browser) {}

    /**
     * @param  array{q?: ?string, filters?: list<array{c: string, o: string, v: ?string}>, sort?: ?string, dir?: ?string}  $query
     * @param  callable(string): void  $write
     */
    public function table(string $table, string $format, array $query, bool $anonymize, callable $write): void
    {
        $schema = $this->browser->schema();
        $info = $schema->table($table);
        $columns = array_filter($schema->columns($table), fn (array $column): bool => $format !== 'sql' || $column['generated'] === null);
        $anonymizer = $anonymize || $this->browser->masked() ? $this->browser->anonymizer() : null;
        [$where, $params] = (new Rows($this->browser))->conditions($table, $columns, $query);
        $sort = $query['sort'] ?? null;
        $order = $sort !== null && isset($columns[$sort]) && $this->browser->sees($table, $sort) ? ' ORDER BY '.Sql::id($sort).(($query['dir'] ?? '') === 'desc' ? ' DESC' : '') : '';

        try {
            $statement = $this->browser->streamer()->prepare('SELECT '.implode(', ', array_map(Sql::id(...), array_map(strval(...), array_keys($columns)))).' FROM '.Sql::id($table).$where.$order);
            $statement->execute($params);
        } catch (PDOException $e) {
            throw new EngineException(Server::explain($e), 0, $e);
        }

        $list = array_values($columns);
        $row = function (array $values) use ($anonymizer, $table, $list): array {
            foreach ($values as $i => $value) {
                $values[$i] = $value === null ? null : (string) $value;
                if ($anonymizer !== null) {
                    $values[$i] = $anonymizer->value($table, $list[$i]['name'], $values[$i]);
                }
            }

            return $values;
        };

        match ($format) {
            'csv' => $this->csv($statement, $list, $row, $write),
            'json' => $this->json($statement, $list, $row, $write),
            default => $this->sql($statement, $list, $row, $write, $table, $info['kind'] === 'table'),
        };
    }

    private function csv(iterable $rows, array $columns, callable $row, callable $write): void
    {
        $line = fn (array $values): string => implode(',', array_map(fn (?string $value): string => $value === null ? '' : ($value === '' || strpbrk($value, "\",\r\n") !== false || trim($value) !== $value ? '"'.str_replace('"', '""', $value).'"' : $value), $values))."\r\n";
        $write($line(array_column($columns, 'name')));
        $this->each($rows, $row, fn (array $values): string => $line(array_map(fn (?string $value, array $column): ?string => $value !== null && $column['category'] === 'binary' ? '0x'.bin2hex($value) : $value, $values, $columns)), $write);
    }

    private function json(iterable $rows, array $columns, callable $row, callable $write): void
    {
        $first = true;
        $write('[');
        $this->each($rows, $row, function (array $values) use ($columns, &$first): string {
            $object = [];
            foreach ($values as $i => $value) {
                $object[$columns[$i]['name']] = self::typed($columns[$i], $value);
            }
            $comma = $first ? "\n" : ",\n";
            $first = false;

            return $comma.json_encode((object) $object, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
        }, $write);
        $write("\n]\n");
    }

    private function sql(iterable $rows, array $columns, callable $row, callable $write, string $table, bool $isTable): void
    {
        $names = implode(', ', array_map(fn (array $column): string => Sql::id($column['name']), $columns));
        $write('-- '.str_replace("\n", ' ', $table)."\n".($isTable ? "SET NAMES utf8mb4;\nSET time_zone = '+00:00';\n\n" : ''));
        $size = 0;
        $this->each($rows, $row, function (array $values) use ($columns, $table, $names, &$size): string {
            $literals = array_map(fn (?string $value, array $column): string => match (true) {
                $value === null => 'NULL',
                $column['category'] === 'binary' => $value === '' ? "''" : '0x'.bin2hex($value),
                in_array($column['category'], ['numeric', 'boolean'], true) && is_numeric($value) => $value,
                default => Sql::str($value),
            }, $values, $columns);
            $tuple = '('.implode(', ', $literals).')';
            $start = $size === 0 ? 'INSERT INTO '.Sql::id($table)." ({$names}) VALUES\n" : ($size > 262_144 ? ";\nINSERT INTO ".Sql::id($table)." ({$names}) VALUES\n" : ",\n");
            $size = $size > 262_144 ? strlen($tuple) : $size + strlen($tuple);

            return $start.$tuple;
        }, $write);
        $size > 0 && $write(";\n");
    }

    private function each(iterable $rows, callable $row, callable $format, callable $write): void
    {
        $buffer = '';
        foreach ($rows as $values) {
            $buffer .= $format($row(array_values((array) $values)));
            if (strlen($buffer) > 65_536) {
                $write($buffer);
                $buffer = '';
            }
        }
        $buffer !== '' && $write($buffer);
    }

    /** A value as JSON has it: numbers as numbers (decimals as text: they are exact), documents as documents. */
    public static function typed(array $column, ?string $value): mixed
    {
        if ($value === null) {
            return null;
        }

        return match (true) {
            $column['category'] === 'boolean' => is_numeric($value) ? (int) $value : $value,
            $column['category'] === 'numeric' => match (true) {
                preg_match('/^-?\d{1,15}$/', $value) === 1 && preg_match('/int/i', $column['type']) === 1 => (int) $value,
                preg_match('/^(float|double)/i', $column['type']) === 1 => (float) $value,
                default => $value,
            },
            $column['category'] === 'json' => json_validate($value) ? json_decode($value) : $value,
            $column['category'] === 'binary' => '0x'.bin2hex($value),
            default => $value,
        };
    }
}

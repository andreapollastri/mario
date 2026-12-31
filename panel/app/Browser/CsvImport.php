<?php

namespace App\Browser;

use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\MariaDb\Sql;
use App\Tasks\Cancelled;
use Illuminate\Validation\ValidationException;
use PDOException;

/**
 * Rows from a CSV file into a table: all of them, or none. The first line names the columns.
 */
class CsvImport
{
    private const int MAX_ROWS = 1_000_000;

    public function __construct(private readonly Browser $browser) {}

    /**
     * @param  string  $mode  insert | update (rows with the same key are changed)
     * @param  (callable(int $bytes): void)|null  $progress
     */
    public function run(string $table, string $path, string $mode = 'insert', bool $emptyIsNull = true, ?callable $progress = null): int
    {
        abort_unless($this->browser->schema()->table($table)['kind'] === 'table', 422, 'Rows go in tables only.');
        $columns = $this->browser->schema()->columns($table);
        $file = fopen($path, 'rb') ?: throw new EngineException('The file cannot be read.');
        $delimiter = $this->delimiter((string) fgets($file));
        rewind($file);
        if (fread($file, 3) !== "\xEF\xBB\xBF") {
            rewind($file);
        }

        $header = fgetcsv($file, null, $delimiter, '"', '') ?: [];
        $lower = array_change_key_case(array_combine(array_keys($columns), array_keys($columns)));
        $names = [];
        foreach ($header as $name) {
            $name = $lower[strtolower(trim((string) $name))] ?? throw ValidationException::withMessages(['file' => 'The first line has to name the columns of the table: “'.mb_strimwidth(trim((string) $name), 0, 60, '…').'” is not one of them.']);
            if ($columns[$name]['generated'] !== null) {
                throw ValidationException::withMessages(['file' => "{$name} is worked out by the server: take its column out of the file."]);
            }
            $names[] = (string) $name;
        }
        if ($names === [] || count(array_unique($names)) !== count($names)) {
            throw ValidationException::withMessages(['file' => $names === [] ? 'The file is empty.' : 'The first line names a column twice.']);
        }

        $marks = implode(', ', array_map(fn (string $name): string => $columns[$name]['category'] === 'binary' ? 'UNHEX(?)' : '?', $names));
        $update = $mode === 'update' ? ' ON DUPLICATE KEY UPDATE '.implode(', ', array_map(fn (string $name): string => Sql::id($name).' = VALUES('.Sql::id($name).')', $names)) : '';
        $pdo = $this->browser->writer();
        $statement = $pdo->prepare('INSERT INTO '.Sql::id($table).' ('.implode(', ', array_map(Sql::id(...), $names)).") VALUES ({$marks}){$update}");
        $pdo->beginTransaction();
        $rows = 0;

        try {
            while (($values = fgetcsv($file, null, $delimiter, '"', '')) !== false) {
                if ($values === [null]) {
                    continue;
                }
                if (count($values) !== count($names)) {
                    throw new EngineException('Row '.($rows + 1).' has '.count($values).' values, the first line names '.count($names).' columns.');
                }
                foreach ($values as $i => $value) {
                    $column = $columns[$names[$i]];
                    $values[$i] = match (true) {
                        $value === '' && $column['nullable'] && ($emptyIsNull || $column['category'] !== 'text') => null,
                        $value === '' && $column['auto'] => null,
                        $column['category'] === 'binary' => preg_replace('/^0x/i', '', (string) $value),
                        default => $value,
                    };
                }
                if (++$rows > self::MAX_ROWS) {
                    throw new EngineException('More than '.number_format(self::MAX_ROWS).' rows: split the file.');
                }
                $statement->execute($values);
                if ($progress !== null && $rows % 500 === 0) {
                    $progress((int) ftell($file));
                }
            }
            $pdo->commit();
        } catch (Cancelled $e) {
            $pdo->inTransaction() && $pdo->rollBack();

            throw $e;
        } catch (PDOException|EngineException $e) {
            $pdo->inTransaction() && $pdo->rollBack();

            throw new EngineException($e instanceof PDOException ? "Row {$rows}: ".Server::explain($e).' Nothing was added.' : $e->getMessage().' Nothing was added.', 0, $e);
        } finally {
            fclose($file);
        }

        return $rows;
    }

    private function delimiter(string $line): string
    {
        $counts = array_map(fn (string $delimiter): int => substr_count($line, $delimiter), [',' => ',', ';' => ';', "\t" => "\t", '|' => '|']);
        arsort($counts);

        return reset($counts) > 0 ? (string) array_key_first($counts) : ',';
    }
}

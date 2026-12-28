<?php

namespace App\Browser;

use App\MariaDb\Server;
use PDO;
use PDOException;
use PDOStatement;

/**
 * Runs what somebody typed, as the account of their role, for a limited time and a limited number of
 * rows. The first statement that fails stops the ones after it.
 */
class Console
{
    private const int MAX_STATEMENTS = 200;

    private const int MAX_CELL = 5_000;

    public function __construct(private readonly Browser $browser) {}

    /**
     * @return list<array{sql: string, columns: list<string>, rows: list<list<?string>>, more: bool, affected: ?int, seconds: float, error: ?string}>
     */
    public function run(string $sql, bool $explain = false, bool $readOnly = false, ?int $limit = null): array
    {
        abort_if($this->browser->masked(), 403);
        $statements = Statements::split($sql);
        $limit = min($limit ?? PHP_INT_MAX, max(1, (int) config('mario.browser.query_rows', 1000)));

        if (count($statements) > self::MAX_STATEMENTS) {
            return [['sql' => '', 'columns' => [], 'rows' => [], 'more' => false, 'affected' => null, 'seconds' => 0.0, 'error' => 'That is '.count($statements).' statements: to load a file, restore it from the Backups page.']];
        }

        $pdo = $this->browser->console($readOnly);
        $pdo->exec('SET SESSION sql_select_limit = '.($limit + 1));
        $results = [];

        foreach ($statements as $statement) {
            $started = microtime(true);
            try {
                $query = $pdo->query($explain ? 'EXPLAIN '.$statement : $statement);
                $first = true;
                do {
                    // A CALL ends with an empty result of its own, after the ones people asked for.
                    if (! $first && $query->columnCount() === 0) {
                        break;
                    }
                    $first = false;
                    $results[] = $this->read($query, $statement, $limit) + ['seconds' => microtime(true) - $started, 'error' => null];
                    $started = microtime(true);
                } while ($this->next($query));
                $query->closeCursor();
            } catch (PDOException $e) {
                $results[] = ['sql' => $statement, 'columns' => [], 'rows' => [], 'more' => false, 'affected' => null, 'seconds' => microtime(true) - $started, 'error' => Server::explain($e)];

                break;
            }
        }

        return $results;
    }

    /** @return array{sql: string, columns: list<string>, rows: list<list<?string>>, more: bool, affected: ?int} */
    private function read(PDOStatement $query, string $statement, int $limit): array
    {
        if ($query->columnCount() === 0) {
            return ['sql' => $statement, 'columns' => [], 'rows' => [], 'more' => false, 'affected' => $query->rowCount()];
        }

        $columns = [];
        for ($i = 0; $i < $query->columnCount(); $i++) {
            $columns[] = (string) ($query->getColumnMeta($i)['name'] ?? $i);
        }

        $rows = [];
        $more = false;
        while (($row = $query->fetch(PDO::FETCH_NUM)) !== false) {
            if (count($rows) >= $limit) {
                $more = true;

                break;
            }
            $rows[] = array_map(self::cell(...), $row);
        }

        return ['sql' => $statement, 'columns' => $columns, 'rows' => $rows, 'more' => $more, 'affected' => null];
    }

    private function next(PDOStatement $query): bool
    {
        // What is left of a result has to be read before the next one.
        while ($query->columnCount() > 0 && $query->fetch(PDO::FETCH_NUM) !== false) {
            continue;
        }

        return $query->nextRowset();
    }

    private static function cell(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = (string) $value;
        if (! mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            $value = '0x'.strtoupper(bin2hex(substr($value, 0, 256))).(strlen($value) > 256 ? '…' : '');
        }

        return mb_strlen($value) > self::MAX_CELL ? mb_substr($value, 0, self::MAX_CELL).'…' : $value;
    }
}

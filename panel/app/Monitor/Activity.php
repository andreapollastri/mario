<?php

namespace App\Monitor;

use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\Models\Database;

/**
 * What is going on right now: connections, open transactions, who waits for whom.
 */
class Activity
{
    public function __construct(private Server $server) {}

    /**
     * @return list<array{id: int, user: string, host: string, database: ?string, command: string, seconds: float, state: string, sql: ?string, mario: bool, transaction_seconds: ?int, waits_for: list<int>, blocks: list<int>}>
     */
    public function processes(?Database $database = null): array
    {
        $transactions = $this->transactions();
        $waits = $this->waits();

        $processes = array_map(function (array $row) use ($transactions, $waits): array {
            $id = (int) $row['ID'];

            return [
                'id' => $id,
                'user' => (string) $row['USER'],
                'host' => (string) preg_replace('/:\d+$/', '', (string) $row['HOST']),
                'database' => $row['DB'],
                'command' => (string) $row['COMMAND'],
                'seconds' => round((float) $row['TIME_MS'] / 1000, 1),
                'state' => (string) $row['STATE'],
                'sql' => $row['INFO'] === null ? null : Threats::mask(substr((string) $row['INFO'], 0, 20_000), 2000),
                'mario' => self::isMario((string) $row['USER']),
                'transaction_seconds' => $transactions[$id] ?? null,
                'waits_for' => array_values(array_unique(array_map(fn (array $wait): int => $wait['blocking'], array_filter($waits, fn (array $wait): bool => $wait['waiting'] === $id)))),
                'blocks' => array_values(array_unique(array_map(fn (array $wait): int => $wait['waiting'], array_filter($waits, fn (array $wait): bool => $wait['blocking'] === $id)))),
            ];
        }, $this->server->rows("SELECT ID, USER, HOST, DB, COMMAND, TIME_MS, STATE, INFO FROM information_schema.PROCESSLIST WHERE ID <> CONNECTION_ID() AND COMMAND NOT IN ('Daemon', 'Slave_IO', 'Slave_SQL') AND USER NOT IN ('system user', 'event_scheduler')".($database !== null ? ' AND DB = ?' : ''), $database !== null ? [$database->name] : []));

        // What is running before what is waiting for work, the longest first.
        usort($processes, fn (array $a, array $b): int => [$b['blocks'] !== [], $b['command'] !== 'Sleep', $b['seconds']] <=> [$a['blocks'] !== [], $a['command'] !== 'Sleep', $a['seconds']]);

        return $processes;
    }

    /** @return array<string, int> database => connections to it, without the ones of the panel */
    public function connections(): array
    {
        $connections = [];
        foreach ($this->server->rows('SELECT DB, USER, COUNT(*) AS n FROM information_schema.PROCESSLIST WHERE DB IS NOT NULL GROUP BY DB, USER') as $row) {
            if (! self::isMario((string) $row['USER'])) {
                $connections[(string) $row['DB']] = ($connections[(string) $row['DB']] ?? 0) + (int) $row['n'];
            }
        }

        return $connections;
    }

    /**
     * Statements waiting for a row somebody else has locked.
     *
     * @return list<array{waiting: int, blocking: int, table: string, index: string, seconds: int, waiting_sql: ?string, blocking_sql: ?string, blocking_seconds: int}>
     */
    public function waits(): array
    {
        return array_map(fn (array $row): array => [
            'waiting' => (int) $row['waiting'],
            'blocking' => (int) $row['blocking'],
            'table' => str_replace('`', '', (string) $row['lock_table']),
            'index' => (string) $row['lock_index'],
            'seconds' => (int) $row['seconds'],
            'waiting_sql' => $row['waiting_sql'] === null ? null : Threats::mask((string) $row['waiting_sql'], 1000),
            'blocking_sql' => $row['blocking_sql'] === null ? null : Threats::mask((string) $row['blocking_sql'], 1000),
            'blocking_seconds' => (int) $row['blocking_seconds'],
        ], $this->server->rows('SELECT w.trx_mysql_thread_id AS waiting, b.trx_mysql_thread_id AS blocking, l.lock_table, l.lock_index, TIMESTAMPDIFF(SECOND, w.trx_wait_started, NOW()) AS seconds, w.trx_query AS waiting_sql, b.trx_query AS blocking_sql, TIMESTAMPDIFF(SECOND, b.trx_started, NOW()) AS blocking_seconds'
            .' FROM information_schema.INNODB_LOCK_WAITS x JOIN information_schema.INNODB_TRX w ON w.trx_id = x.requesting_trx_id JOIN information_schema.INNODB_TRX b ON b.trx_id = x.blocking_trx_id LEFT JOIN information_schema.INNODB_LOCKS l ON l.lock_id = x.requested_lock_id ORDER BY seconds DESC'));
    }

    /** @return array<int, int> connection => seconds its transaction has been open */
    public function transactions(): array
    {
        $seconds = [];
        foreach ($this->server->rows('SELECT trx_mysql_thread_id AS id, TIMESTAMPDIFF(SECOND, trx_started, NOW()) AS seconds FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id > 0') as $row) {
            $seconds[(int) $row['id']] = max(0, (int) $row['seconds']);
        }

        return $seconds;
    }

    /**
     * The last deadlock InnoDB solved by giving one of the two up.
     *
     * @return array{at: string, database: ?string, statements: list<string>, text: string}|null
     */
    public function lastDeadlock(): ?array
    {
        $status = (string) ($this->server->rows('SHOW ENGINE INNODB STATUS')[0]['Status'] ?? '');
        if (preg_match('/LATEST DETECTED DEADLOCK\n-+\n(\d{4}-\d\d-\d\d\s+\d{1,2}:\d\d:\d\d).*?\n(.*?)\n-{12}\n/s', $status, $m) !== 1) {
            return null;
        }

        // "MariaDB thread id 12, OS thread handle 1, query id 99 10.0.0.1 shop Updating\nUPDATE …"
        preg_match_all('/^MariaDB thread id .*\n((?:(?!\*\*\*|RECORD LOCKS|\d+ lock struct).+\n?)+)/m', $m[2]."\n", $statements);

        return [
            'at' => (string) $this->server->value("SELECT CONVERT_TZ(?, 'SYSTEM', '+00:00')", [preg_replace('/\s+/', ' ', $m[1])]),
            'database' => preg_match('/of table `([^`]+)`/', $m[2], $t) === 1 ? $t[1] : null,
            'statements' => array_values(array_map(fn (string $sql): string => Threats::mask(trim($sql), 1000), $statements[1])),
            'text' => mb_strimwidth($m[2], 0, 12_000, '…'),
        ];
    }

    /** Stop the statement and keep the connection, or close it. */
    public function stop(int $id, bool $connection): bool
    {
        try {
            $this->server->run('KILL '.($connection ? 'CONNECTION ' : 'QUERY ').$id);

            return true;
        } catch (EngineException $e) {
            if ($e->getCode() === 1094) {
                return false;
            }
            throw $e;
        }
    }

    public static function isMario(string $user): bool
    {
        return $user === config('mario.engine.username') || str_starts_with($user, 'mario_');
    }
}

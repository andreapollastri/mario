<?php

namespace App\Monitor;

use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\Models\PanelSetting;
use Generator;
use Illuminate\Support\Facades\Cache;

/**
 * The slow query log of MariaDB, kept in a table: Mario reads it every minute and empties it, so it
 * never grows. A recording is the same log with no threshold, for a few minutes.
 */
class SlowLog
{
    /** Set by a recording while it runs: it reads the log itself, every few seconds. */
    public const string RECORDING = 'mario.recording';

    public function __construct(private Server $server) {}

    public static function threshold(): float
    {
        return (float) (PanelSetting::read('monitor')['slow_seconds'] ?? config('mario.monitor.slow_seconds', 1));
    }

    /**
     * The log is on, in its table, with this threshold. Checked every minute: a restart of MariaDB
     * takes these settings back to its files. Applications see a new threshold from their next connection.
     */
    public function ensure(?float $seconds = null): void
    {
        $seconds ??= self::threshold();
        $now = $this->server->rows('SELECT @@GLOBAL.log_output AS output, @@GLOBAL.slow_query_log AS slow, @@GLOBAL.long_query_time AS threshold')[0];

        if (! in_array('TABLE', explode(',', strtoupper((string) $now['output'])), true)) {
            $this->server->run("SET GLOBAL log_output = 'TABLE'");
        }
        if (abs((float) $now['threshold'] - $seconds) > 0.0005) {
            $this->server->run('SET GLOBAL long_query_time = '.sprintf('%.6F', max(0, $seconds)));
        }
        if ((int) $now['slow'] !== 1) {
            $this->server->run('SET GLOBAL slow_query_log = 1');
        }
    }

    public function recording(): bool
    {
        return Cache::has(self::RECORDING);
    }

    /**
     * What was logged since the last time, oldest first; it is gone from the log afterwards. The
     * work of Mario itself (copies, the data browser) is left out.
     *
     * @return Generator<int, array{at: string, user: string, host: string, ms: float, lock_ms: float, sent: int, examined: int, affected: int, database: string, sql: string, thread: int}>
     */
    public function drain(): Generator
    {
        $lock = Cache::lock('mario.slow-log', 120);
        if (! $lock->get()) {
            return;
        }

        try {
            if ((int) $this->server->value("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'mysql' AND TABLE_NAME = 'mario_slow_log'") > 0) {
                // A run that stopped half-way.
                $this->server->run('DROP TABLE mysql.mario_slow_log');
            }
            if ((int) $this->server->value('SELECT COUNT(*) FROM (SELECT 1 FROM mysql.slow_log LIMIT 1) AS x') === 0) {
                return;
            }

            // Swapped with an empty one: nothing is lost, and nothing waits.
            $this->server->run('CREATE TABLE IF NOT EXISTS mysql.mario_slow_log_next LIKE mysql.slow_log');
            $this->server->run('RENAME TABLE mysql.slow_log TO mysql.mario_slow_log, mysql.mario_slow_log_next TO mysql.slow_log');

            // Read as it comes: a busy server can leave a lot here.
            $reader = $this->server->connect((string) config('mario.engine.username'), (string) config('mario.engine.password'), null, false);
            $reader->exec("SET time_zone = '+00:00'");
            $statement = $reader->query("SELECT DATE_FORMAT(start_time, '%Y-%m-%d %H:%i:%s.%f') AS at, user_host, TIME_TO_SEC(query_time) * 1000 AS ms, TIME_TO_SEC(lock_time) * 1000 AS lock_ms, rows_sent, rows_examined, rows_affected, db, LEFT(sql_text, 20000) AS sql_text, thread_id FROM mysql.mario_slow_log");
            while (($row = $statement->fetch()) !== false) {
                $entry = self::entry($row);
                if ($entry !== null) {
                    yield $entry;
                }
            }
            $statement = $reader = null;

            $this->server->run('DROP TABLE mysql.mario_slow_log');
        } finally {
            $lock->release();
        }
    }

    /** Make the log work again after it was damaged: it is a table of text files. */
    public function repair(): void
    {
        foreach (['DROP TABLE IF EXISTS mysql.mario_slow_log, mysql.mario_slow_log_next', 'SET GLOBAL slow_query_log = 0', 'TRUNCATE TABLE mysql.slow_log', 'SET GLOBAL slow_query_log = 1'] as $sql) {
            try {
                $this->server->run($sql);
            } catch (EngineException) {
                // The next step may still work.
            }
        }
    }

    /**
     * @param  array<string, string|null>  $row
     * @return array{at: string, user: string, host: string, ms: float, lock_ms: float, sent: int, examined: int, affected: int, database: string, sql: string, thread: int}|null
     */
    private static function entry(array $row): ?array
    {
        // "shop_app[shop_app] @ web1 [203.0.113.7]"
        if (preg_match('/^(.*?)\[(.*?)\] @ (.*?) \[(.*?)\]$/', (string) $row['user_host'], $m) !== 1) {
            return null;
        }
        $sql = trim((string) $row['sql_text']);
        if ($m[1] === config('mario.engine.username') || str_starts_with($m[1], 'mario_') || $sql === '' || $sql[0] === '#' || in_array($m[1], ['', 'mariadb.sys', 'mysql'], true)) {
            return null;
        }

        return [
            'at' => (string) $row['at'],
            'user' => $m[1],
            'host' => $m[4] !== '' ? $m[4] : $m[3],
            'ms' => (float) $row['ms'],
            'lock_ms' => (float) $row['lock_ms'],
            'sent' => (int) $row['rows_sent'],
            'examined' => (int) $row['rows_examined'],
            'affected' => (int) $row['rows_affected'],
            'database' => (string) $row['db'],
            'sql' => $sql,
            'thread' => (int) $row['thread_id'],
        ];
    }
}

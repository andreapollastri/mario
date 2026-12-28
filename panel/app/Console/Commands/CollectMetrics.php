<?php

namespace App\Console\Commands;

use App\MariaDb\Databases;
use App\MariaDb\Server;
use App\Metrics\DatabaseMetrics;
use App\Metrics\ServerMetrics;
use App\Models\Database;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Size, rows and connections of every database, every five minutes, for the charts. The rows read and
 * changed come from MariaDB's own counters (userstat), which start again with the server.
 */
class CollectMetrics extends Command
{
    protected $signature = 'mario:metrics';

    protected $description = 'Measure the databases for the usage charts.';

    public function handle(Server $server, Databases $databases, DatabaseMetrics $metrics, ServerMetrics $serverMetrics): int
    {
        $databases->measure();
        $now = now();
        $connections = array_column($server->rows('SELECT DB, COUNT(*) AS n FROM information_schema.PROCESSLIST WHERE DB IS NOT NULL GROUP BY DB'), 'n', 'DB');
        $counters = [];
        foreach ($server->rows('SELECT TABLE_SCHEMA AS d, SUM(ROWS_READ) AS r, SUM(ROWS_CHANGED) AS w FROM information_schema.TABLE_STATISTICS GROUP BY TABLE_SCHEMA') as $row) {
            $counters[$row['d']] = [(int) $row['r'], (int) $row['w']];
        }
        $before = (array) Cache::get('mario.metrics.counters', []);

        foreach (Database::query()->get() as $database) {
            $metrics->recordUsage($database->name, $database->size, $database->tables_count, (int) ($connections[$database->name] ?? 0), $now);
            [$reads, $writes] = $counters[$database->name] ?? [0, 0];
            [$oldReads, $oldWrites] = $before[$database->name] ?? [$reads, $writes];
            $metrics->addActivity($database->name, $now, [
                'reads' => $reads >= $oldReads ? $reads - $oldReads : $reads,
                'writes' => $writes >= $oldWrites ? $writes - $oldWrites : $writes,
            ]);
        }

        Cache::forever('mario.metrics.counters', $counters);
        $metrics->rollupAndPrune($now);
        $serverMetrics->record($now);

        return self::SUCCESS;
    }
}

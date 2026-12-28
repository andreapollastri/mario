<?php

namespace App\Metrics;

use App\MariaDb\Server;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * How hard the server works: processor, memory, disk, connections, queries. Every five minutes for
 * three days, then by the hour for thirty.
 */
class ServerMetrics
{
    private const array GAUGES = ['cpu', 'memory', 'swap', 'disk', 'connections', 'running'];

    private const array COUNTERS = ['queries', 'slow', 'refused'];

    public function __construct(private Server $server) {}

    /**
     * Right now. The processor is the average since somebody last asked, as /proc counts it.
     *
     * @return array{cpu: ?float, load: ?float, cores: int, memory: ?float, memory_total: int, memory_available: int, swap: ?float, swap_total: int, swap_used: int, disk: ?float, disk_total: int, disk_free: int}
     */
    public function now(string $since = 'page'): array
    {
        $memory = self::meminfo();
        $total = $memory['MemTotal'] ?? 0;
        $available = $memory['MemAvailable'] ?? 0;
        $swap = $memory['SwapTotal'] ?? 0;
        $used = $swap - ($memory['SwapFree'] ?? 0);
        $path = is_dir((string) config('mario.engine.data_dir')) ? (string) config('mario.engine.data_dir') : '/';
        $disk = (int) (@disk_total_space($path) ?: 0);
        $free = (int) (@disk_free_space($path) ?: 0);
        $load = sys_getloadavg();

        return [
            'cpu' => $this->cpu($since), 'load' => $load === false ? null : round($load[0], 2), 'cores' => self::cores(),
            'memory' => $total > 0 ? round(($total - $available) / $total * 100, 1) : null, 'memory_total' => $total, 'memory_available' => $available,
            'swap' => $swap > 0 ? round($used / $swap * 100, 1) : null, 'swap_total' => $swap, 'swap_used' => $used,
            'disk' => $disk > 0 ? round(($disk - $free) / $disk * 100, 1) : null, 'disk_total' => $disk, 'disk_free' => $free,
        ];
    }

    public function record(Carbon $at): void
    {
        $now = $this->now('record');
        $names = ['Threads_connected', 'Threads_running', 'Questions', 'Slow_queries', 'Access_denied_errors', 'Uptime'];
        $status = array_map(intval(...), array_column($this->server->rows("SHOW GLOBAL STATUS WHERE Variable_name IN ('".implode("','", $names)."')"), 'Value', 'Variable_name'));
        $before = (array) Cache::get('mario.server.counters', []);
        Cache::forever('mario.server.counters', $status);
        $since = fn (string $name): int => ($status[$name] ?? 0) >= ($before[$name] ?? PHP_INT_MAX) ? $status[$name] - $before[$name] : ($before === [] ? 0 : $status[$name] ?? 0);

        DB::table('server_metrics')->updateOrInsert(['resolution' => DatabaseMetrics::FINE, 'at' => DatabaseMetrics::slot($at)], [
            'cpu' => $now['cpu'], 'memory' => $now['memory'], 'swap' => $now['swap'], 'disk' => $now['disk'],
            'connections' => $status['Threads_connected'] ?? null, 'running' => max(0, ($status['Threads_running'] ?? 1) - 1),
            'queries' => $since('Questions'), 'slow' => $since('Slow_queries'), 'refused' => $since('Access_denied_errors'),
        ]);
        $this->rollup($at);
    }

    /** @return array{label: string, points: list<array<string, int|float|null>>, totals: array<string, int>} */
    public function series(string $range, Carbon $now): array
    {
        [$label, $seconds, $resolution, $step] = DatabaseMetrics::RANGES[$range] ?? DatabaseMetrics::RANGES['24h'];
        $end = (int) (floor($now->copy()->utc()->timestamp / $step) * $step) + $step;
        $points = $samples = [];
        for ($t = $end - $seconds; $t < $end; $t += $step) {
            $points[$t] = ['t' => $t] + array_fill_keys(self::GAUGES, null) + array_fill_keys(self::COUNTERS, 0);
        }

        foreach (DB::table('server_metrics')->where('resolution', $resolution)->where('at', '>=', Carbon::createFromTimestampUTC($end - $seconds))->orderBy('at')->get() as $row) {
            $t = (int) (floor(Carbon::parse($row->at, 'UTC')->timestamp / $step) * $step);
            if (! isset($points[$t])) {
                continue;
            }
            foreach (self::COUNTERS as $counter) {
                $points[$t][$counter] += (int) $row->{$counter};
            }
            foreach (self::GAUGES as $gauge) {
                if ($row->{$gauge} !== null) {
                    $samples[$t][$gauge][] = (float) $row->{$gauge};
                }
            }
        }
        foreach ($samples as $t => $gauges) {
            foreach ($gauges as $gauge => $values) {
                // Peaks matter more than averages, except for the processor.
                $points[$t][$gauge] = round($gauge === 'cpu' ? array_sum($values) / count($values) : max($values), 1);
            }
        }

        return ['label' => $label, 'points' => array_values($points), 'totals' => array_combine(self::COUNTERS, array_map(fn (string $counter): int => (int) array_sum(array_column($points, $counter)), self::COUNTERS))];
    }

    private function rollup(Carbon $now): void
    {
        $hour = $now->copy()->utc()->startOfHour();
        foreach ([$hour, $hour->copy()->subHour()] as $start) {
            $row = DB::table('server_metrics')->where('resolution', DatabaseMetrics::FINE)->where('at', '>=', $start)->where('at', '<', $start->copy()->addHour())
                ->selectRaw('COUNT(*) AS n, AVG(cpu) AS cpu, MAX(memory) AS memory, MAX(swap) AS swap, MAX(disk) AS disk, MAX(connections) AS connections, MAX(running) AS running, SUM(queries) AS queries, SUM(slow) AS slow, SUM(refused) AS refused')->first();
            if ($row !== null && $row->n > 0) {
                DB::table('server_metrics')->updateOrInsert(['resolution' => DatabaseMetrics::HOURLY, 'at' => $start], array_diff_key((array) $row, ['n' => 1]));
            }
        }
        DB::table('server_metrics')->where('resolution', DatabaseMetrics::FINE)->where('at', '<', $now->copy()->utc()->subDays(DatabaseMetrics::KEEP_FINE_DAYS))->delete();
        DB::table('server_metrics')->where('resolution', DatabaseMetrics::HOURLY)->where('at', '<', $now->copy()->utc()->subDays(DatabaseMetrics::KEEP_HOURLY_DAYS + 1))->delete();
    }

    private function cpu(string $since): ?float
    {
        $line = (@file('/proc/stat') ?: [''])[0];
        $times = array_map(intval(...), array_slice(preg_split('/\s+/', trim($line)) ?: [], 1, 8));
        if (count($times) < 5) {
            return null;
        }
        $total = array_sum($times);
        $idle = $times[3] + $times[4];
        [$oldTotal, $oldIdle] = Cache::get("mario.cpu.{$since}", [0, 0]);
        Cache::put("mario.cpu.{$since}", [$total, $idle], 3600);

        return $total <= $oldTotal ? null : round(max(0, 1 - ($idle - $oldIdle) / ($total - $oldTotal)) * 100, 1);
    }

    /** @return array<string, int> bytes */
    private static function meminfo(): array
    {
        $values = [];
        foreach (@file('/proc/meminfo') ?: [] as $line) {
            if (preg_match('/^(\w+):\s+(\d+) kB/', $line, $m) === 1) {
                $values[$m[1]] = (int) $m[2] * 1024;
            }
        }

        return $values;
    }

    private static function cores(): int
    {
        return max(1, preg_match_all('/^cpu\d+ /m', (string) @file_get_contents('/proc/stat')));
    }
}

<?php

namespace App\Metrics;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Size of each database, its connections and the rows read and changed in it over time: a row every 5 minutes
 * kept 3 days, a row every hour kept 30 days. The charts of a database, and of all the ones a person sees
 * together, read them for the last 24 hours, 3, 7 or 30 days.
 */
class DatabaseMetrics
{
    public const FINE = '5m';

    public const HOURLY = '1h';

    public const KEEP_FINE_DAYS = 3;

    public const KEEP_HOURLY_DAYS = 30;

    public const COUNTERS = ['reads', 'writes'];

    /** range => [label, seconds, resolution read, seconds per point] */
    public const RANGES = [
        '24h' => ['24 hours', 86400, self::FINE, 900],
        '3d' => ['3 days', 3 * 86400, self::FINE, 3600],
        '7d' => ['7 days', 7 * 86400, self::HOURLY, 2 * 3600],
        '30d' => ['30 days', 30 * 86400, self::HOURLY, 8 * 3600],
    ];

    public static function slot(Carbon $at): Carbon
    {
        $at = $at->copy()->utc();

        return $at->setTime($at->hour, intdiv($at->minute, 5) * 5, 0);
    }

    public function recordUsage(string $database, ?int $bytes, ?int $tables, ?int $connections, Carbon $at): void
    {
        $slot = self::slot($at);
        $this->row($database, self::FINE, $slot);
        DB::table('database_metrics')
            ->where(['database' => $database, 'resolution' => self::FINE, 'at' => $slot])
            ->update(['bytes' => $bytes, 'tables' => $tables, 'connections' => $connections]);
    }

    /**
     * @param  array<string, int>  $counts  reads, writes
     */
    public function addActivity(string $database, Carbon $at, array $counts): void
    {
        $slot = self::slot($at);
        $this->row($database, self::FINE, $slot);

        $increments = array_filter(array_intersect_key($counts, array_flip(self::COUNTERS)));
        if ($increments === []) {
            return;
        }

        $update = [];
        foreach ($increments as $column => $value) {
            $update[$column] = DB::raw($column.' + '.(int) $value);
        }

        DB::table('database_metrics')
            ->where(['database' => $database, 'resolution' => self::FINE, 'at' => $slot])
            ->update($update);
    }

    /**
     * Hourly rows from the 5-minute ones, for the last few hours (again: it is idempotent), then
     * the rows past their days go.
     */
    public function rollupAndPrune(Carbon $now): void
    {
        $from = $now->copy()->utc()->subHours(3)->startOfHour();
        $rows = DB::table('database_metrics')
            ->where('resolution', self::FINE)
            ->where('at', '>=', $from)
            ->orderBy('at')
            ->get();

        $hours = [];
        foreach ($rows as $row) {
            $hour = Carbon::parse($row->at, 'UTC')->startOfHour()->toDateTimeString();
            $key = $row->database.'|'.$hour;
            $hours[$key] ??= ['database' => $row->database, 'at' => $hour, 'bytes' => null, 'tables' => null, 'connections' => null] + array_fill_keys(self::COUNTERS, 0);
            foreach (self::COUNTERS as $counter) {
                $hours[$key][$counter] += (int) $row->{$counter};
            }
            // Of the connections, the peak.
            if ($row->connections !== null) {
                $hours[$key]['connections'] = max((int) $hours[$key]['connections'], (int) $row->connections);
            }
            // The size of an hour is the last one seen in it.
            if ($row->bytes !== null) {
                $hours[$key]['bytes'] = (int) $row->bytes;
                $hours[$key]['tables'] = $row->tables === null ? null : (int) $row->tables;
            }
        }

        foreach ($hours as $hour) {
            DB::table('database_metrics')->updateOrInsert(
                ['database' => $hour['database'], 'resolution' => self::HOURLY, 'at' => $hour['at']],
                array_diff_key($hour, ['database' => 1, 'at' => 1]),
            );
        }

        DB::table('database_metrics')->where('resolution', self::FINE)->where('at', '<', $now->copy()->utc()->subDays(self::KEEP_FINE_DAYS))->delete();
        DB::table('database_metrics')->where('resolution', self::HOURLY)->where('at', '<', $now->copy()->utc()->subDays(self::KEEP_HOURLY_DAYS + 1))->delete();
    }

    /**
     * The points of a chart: one per step over the range, oldest first. Rows are summed over the
     * step; the size is the last one known by then, the connections are the most there were.
     *
     * @param  string|list<string>  $databases  one, or many added up
     * @return array{label: string, step: int, points: list<array<string, mixed>>, totals: array<string, int>, growth: ?int, has_activity: bool}
     */
    public function series(string|array $databases, string $range, Carbon $now): array
    {
        [$label, $seconds, $resolution, $step] = self::RANGES[$range] ?? self::RANGES['24h'];
        $end = (int) (floor($now->copy()->utc()->timestamp / $step) * $step) + $step;
        $start = $end - $seconds;

        // All the databases are measured in the same moment: their rows add up by it.
        $moments = fn (): Builder => DB::table('database_metrics')->whereIn('database', (array) $databases)->groupBy('at', 'resolution')
            ->selectRaw('at, SUM(bytes) AS bytes, SUM(tables) AS tables, SUM(connections) AS connections, SUM(reads) AS reads, SUM(writes) AS writes');
        $rows = $moments()->where('resolution', $resolution)->where('at', '>=', Carbon::createFromTimestampUTC($start))->orderBy('at')->get();

        // The last size before the range, so a quiet start is not drawn as empty.
        $before = $moments()->whereNotNull('bytes')->where('at', '<', Carbon::createFromTimestampUTC($start))->orderByDesc('at')->first();

        $points = [];
        for ($t = $start; $t < $end; $t += $step) {
            $points[$t] = ['t' => $t, 'bytes' => null, 'tables' => null, 'connections' => null] + array_fill_keys(self::COUNTERS, 0);
        }
        foreach ($rows as $row) {
            $t = (int) (floor(Carbon::parse($row->at, 'UTC')->timestamp / $step) * $step);
            if (! isset($points[$t])) {
                continue;
            }
            foreach (self::COUNTERS as $counter) {
                $points[$t][$counter] += (int) $row->{$counter};
            }
            if ($row->connections !== null) {
                $points[$t]['connections'] = max((int) $points[$t]['connections'], (int) $row->connections);
            }
            if ($row->bytes !== null) {
                $points[$t]['bytes'] = (int) $row->bytes;
                $points[$t]['tables'] = $row->tables === null ? null : (int) $row->tables;
            }
        }

        // Carry the size forward over the points with no sample, from the first one known.
        $last = $before === null ? null : ['bytes' => (int) $before->bytes, 'tables' => $before->tables === null ? null : (int) $before->tables];
        foreach ($points as $t => $point) {
            if ($point['bytes'] !== null) {
                $last = ['bytes' => $point['bytes'], 'tables' => $point['tables']];
            } elseif ($last !== null && $t <= $now->timestamp) {
                $points[$t]['bytes'] = $last['bytes'];
                $points[$t]['tables'] = $last['tables'];
            }
        }

        $totals = array_fill_keys(self::COUNTERS, 0);
        foreach ($points as $point) {
            foreach (self::COUNTERS as $counter) {
                $totals[$counter] += $point[$counter];
            }
        }
        $sizes = array_values(array_filter(array_column($points, 'bytes'), fn (?int $bytes): bool => $bytes !== null));

        return [
            'label' => $label,
            'step' => $step,
            'points' => array_values($points),
            'totals' => $totals,
            'growth' => count($sizes) < 2 ? null : end($sizes) - $sizes[0],
            'has_activity' => DB::table('database_metrics')->whereIn('database', (array) $databases)->where(fn ($q) => $q->where('reads', '>', 0)->orWhere('writes', '>', 0))->exists(),
        ];
    }

    /**
     * Where the work is: the databases with the most rows read and changed over the range.
     *
     * @param  list<string>  $databases
     * @return array<string, array{reads: int, writes: int}>
     */
    public function busiest(array $databases, string $range, Carbon $now, int $limit): array
    {
        [, $seconds, $resolution] = self::RANGES[$range] ?? self::RANGES['24h'];

        return DB::table('database_metrics')->whereIn('database', $databases)->where('resolution', $resolution)
            ->where('at', '>=', $now->copy()->utc()->subSeconds($seconds))
            ->groupBy('database')->selectRaw('database, SUM(reads) AS reads, SUM(writes) AS writes')
            ->havingRaw('SUM(reads) + SUM(writes) > 0')->orderByRaw('SUM(reads) + SUM(writes) DESC')->limit($limit)->get()
            ->mapWithKeys(fn (object $row): array => [$row->database => ['reads' => (int) $row->reads, 'writes' => (int) $row->writes]])->all();
    }

    /** How the moments of a range are written under a chart. @return Closure(int): string */
    public static function clock(string $range): Closure
    {
        $format = ['24h' => 'H:i', '3d' => 'D H:i'][$range] ?? 'M j';

        return fn (int $at): string => Carbon::createFromTimestamp($at, config('app.timezone'))->format($format);
    }

    /** The range somebody asked for, or the first one. */
    public static function range(mixed $asked): string
    {
        return is_string($asked) && isset(self::RANGES[$asked]) ? $asked : array_key_first(self::RANGES);
    }

    private function row(string $database, string $resolution, Carbon $at): void
    {
        DB::table('database_metrics')->insertOrIgnore(['database' => $database, 'resolution' => $resolution, 'at' => $at]);
    }
}

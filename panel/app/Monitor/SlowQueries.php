<?php

namespace App\Monitor;

use App\Models\Database;
use App\Models\SlowQuery;
use Illuminate\Support\Facades\DB;

/**
 * The slow queries, by day and by shape.
 */
class SlowQueries
{
    public const int KEEP_DAYS = 30;

    public const array SORTS = ['time' => 'Time in all', 'calls' => 'How many times', 'slowest' => 'Slowest run', 'rows' => 'Rows read'];

    public function __construct(private Problems $problems) {}

    /**
     * @param  iterable<array{at: string, user: string, host: string, ms: float, lock_ms: float, sent: int, examined: int, affected: int, database: string, sql: string, thread: int}>  $entries
     */
    public function add(iterable $entries): int
    {
        $known = Database::query()->get()->keyBy('name');
        $groups = $findings = [];
        $count = 0;

        foreach ($entries as $entry) {
            if (! isset($known[$entry['database']])) {
                continue;
            }
            $shape = Shape::of($entry['sql']);
            if (in_array($shape->verb, ['', 'SET', 'START', 'BEGIN', 'COMMIT', 'ROLLBACK', 'USE'], true)) {
                continue;
            }
            $count++;
            foreach (Threats::in($entry, $shape) as $finding) {
                $findings[$entry['database']][$finding->kind.$finding->subject] = $finding;
            }

            $day = substr($entry['at'], 0, 10);
            $group = &$groups[$entry['database'].'|'.$shape->digest.'|'.$day];
            $group ??= ['shape' => $shape, 'worst' => $entry, 'day' => $day, 'calls' => 0, 'total_ms' => 0.0, 'lock_ms' => 0.0, 'rows_examined' => 0, 'rows_sent' => 0, 'rows_affected' => 0, 'first' => $entry['at'], 'last' => $entry['at']];
            $group['calls']++;
            $group['total_ms'] += $entry['ms'];
            $group['lock_ms'] += $entry['lock_ms'];
            $group['rows_examined'] += $entry['examined'];
            $group['rows_sent'] += $entry['sent'];
            $group['rows_affected'] += $entry['affected'];
            $group['last'] = max($group['last'], $entry['at']);
            if ($entry['ms'] > $group['worst']['ms']) {
                $group['worst'] = $entry;
            }
            unset($group);
        }

        foreach ($groups as $group) {
            $this->store($group);
        }
        foreach ($findings as $name => $found) {
            $this->problems->record($known[$name], Problems::QUERIES, array_values($found));
        }

        return $count;
    }

    /**
     * Queries that differ only by their values as one, over some days.
     *
     * @param  list<string>|null  $databases  null: all
     * @return list<array<string, mixed>>
     */
    public function list(?array $databases, int $days = 7, string $sort = 'time', int $limit = 100): array
    {
        $order = ['time' => 'total_ms', 'calls' => 'calls', 'slowest' => 'max_ms', 'rows' => 'rows_examined'][$sort] ?? 'total_ms';

        return DB::table('slow_queries')->when($databases !== null, fn ($query) => $query->whereIn('database', $databases))
            ->where('day', '>=', self::since($days))
            ->groupBy('database', 'digest')
            ->selectRaw('database, digest, MIN(verb) AS verb, MIN(shape) AS shape, MIN(db_user) AS db_user, SUM(calls) AS calls, SUM(total_ms) AS total_ms, MAX(max_ms) AS max_ms, SUM(rows_examined) AS rows_examined, SUM(rows_sent) AS rows_sent, SUM(rows_affected) AS rows_affected, MIN(first_at) AS first_at, MAX(last_at) AS last_at')
            ->orderByDesc($order)->limit($limit)->get()
            ->map(fn (object $row): array => [
                'database' => $row->database, 'digest' => $row->digest, 'verb' => $row->verb, 'shape' => $row->shape, 'user' => $row->db_user, 'calls' => (int) $row->calls,
                'total_ms' => round((float) $row->total_ms, 1), 'average_ms' => round($row->total_ms / max(1, $row->calls), 1), 'max_ms' => round((float) $row->max_ms, 1),
                'rows_examined' => (int) $row->rows_examined, 'rows_sent' => (int) $row->rows_sent, 'rows_affected' => (int) $row->rows_affected, 'first_at' => $row->first_at, 'last_at' => $row->last_at,
            ])->all();
    }

    /** The slowest run of a query that is still remembered. */
    public function find(string $database, string $digest): ?SlowQuery
    {
        return SlowQuery::query()->where('database', $database)->where('digest', $digest)->orderByDesc('max_ms')->first();
    }

    /** @return list<array{day: string, calls: int, total_ms: float}> of each of the last days, also the quiet ones */
    public function byDay(?string $database, int $days, ?string $digest = null): array
    {
        $rows = DB::table('slow_queries')->when($database !== null, fn ($query) => $query->where('database', $database))->when($digest !== null, fn ($query) => $query->where('digest', $digest))
            ->where('day', '>=', self::since($days))->groupBy('day')->selectRaw('day, SUM(calls) AS calls, SUM(total_ms) AS total_ms')->get()->keyBy(fn (object $row): string => substr((string) $row->day, 0, 10));

        return array_map(function (int $ago) use ($rows): array {
            $day = now()->utc()->subDays($ago)->toDateString();

            return ['day' => $day, 'calls' => (int) ($rows[$day]->calls ?? 0), 'total_ms' => (float) ($rows[$day]->total_ms ?? 0)];
        }, range($days - 1, 0));
    }

    public function forget(?string $database = null): void
    {
        SlowQuery::query()->when($database !== null, fn ($query) => $query->where('database', $database), fn ($query) => $query->where('day', '<', now()->utc()->subDays(self::KEEP_DAYS)->toDateString()))->delete();
    }

    private static function since(int $days): string
    {
        return now()->utc()->subDays(max(1, $days) - 1)->toDateString();
    }

    /** @param  array<string, mixed>  $group */
    private function store(array $group): void
    {
        $worst = $group['worst'];
        $row = SlowQuery::query()->firstOrNew(['database' => $worst['database'], 'digest' => $group['shape']->digest, 'day' => $group['day']], ['calls' => 0, 'total_ms' => 0, 'max_ms' => -1, 'lock_ms' => 0, 'rows_examined' => 0, 'rows_sent' => 0, 'rows_affected' => 0, 'verb' => $group['shape']->verb, 'shape' => $group['shape']->text, 'first_at' => $group['first']]);

        if ($worst['ms'] > $row->max_ms) {
            $row->fill(['max_ms' => $worst['ms'], 'sample' => Threats::mask($worst['sql'], 10_000), 'db_user' => $worst['user'], 'host' => $worst['host']]);
        }
        foreach (['calls', 'total_ms', 'lock_ms', 'rows_examined', 'rows_sent', 'rows_affected'] as $counter) {
            $row->setAttribute($counter, $row->getAttribute($counter) + $group[$counter]);
        }
        $row->setAttribute('last_at', $group['last']);
        $row->save();
    }
}

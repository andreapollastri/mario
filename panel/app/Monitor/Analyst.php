<?php

namespace App\Monitor;

use App\Browser\Schema;
use Closure;
use Illuminate\Support\Str;

/**
 * Reads the statements of a database one after the other and says what is wrong with them.
 *
 * MariaDB does not know about requests, but it knows about connections: what one connection asks
 * without a pause is one page, one job, one call. The same question many times in there, each time
 * with another value, is an N+1.
 */
final class Analyst
{
    /** Longer than this without a word, and what follows is another request. */
    private const float PAUSE_MS = 1000;

    private const int REPEATED = 5;

    private const int WRITES = 15;

    private const int CHATTY = 150;

    private const int KEEP_QUERIES = 200;

    private const int KEEP_REQUESTS = 40;

    private const int KEEP_STATEMENTS = 300;

    private const int MANY_ROWS = 1000;

    /** @var array<string, array<string, mixed>> by digest */
    private array $queries = [];

    /** @var array<int, array<string, mixed>> the request each connection is in */
    private array $open = [];

    /** @var list<array<string, mixed>> */
    private array $requests = [];

    /** @var array<string, Finding> */
    private array $findings = [];

    public int $statements = 0;

    public int $requestCount = 0;

    public float $totalMs = 0;

    /** @param  (Closure(string $sql): ?list<array<string, mixed>>)|null  $explain */
    public function __construct(private readonly ?Schema $schema = null, private readonly ?Closure $explain = null) {}

    /** @param  array{at: string, user: string, host: string, ms: float, lock_ms: float, sent: int, examined: int, affected: int, database: string, sql: string, thread: int}  $entry */
    public function add(array $entry): void
    {
        $shape = Shape::of($entry['sql']);
        $this->statements++;
        $this->totalMs += $entry['ms'];
        $at = self::time($entry['at']);

        $request = &$this->open[$entry['thread']];
        if ($request !== null && $at - $request['until'] > self::PAUSE_MS) {
            $this->close($request);
            $request = null;
        }
        $request ??= ['at' => $entry['at'], 'from' => $at, 'until' => $at, 'user' => $entry['user'], 'host' => $entry['host'], 'count' => 0, 'ms' => 0.0, 'shapes' => [], 'statements' => [], 'transaction' => null, 'transactions' => 0, 'lists' => []];
        $request['until'] = max($request['until'], $at + $entry['ms']);
        $request['count']++;
        $request['ms'] += $entry['ms'];

        $this->transaction($request, $shape, $at + $entry['ms'], $entry);

        $quiet = in_array($shape->verb, ['SET', 'START', 'BEGIN', 'COMMIT', 'ROLLBACK', 'USE', ''], true);
        if (! $quiet) {
            $this->count($entry, $shape);
            $group = &$request['shapes'][$shape->digest];
            $group ??= ['shape' => $shape, 'count' => 0, 'ms' => 0.0, 'values' => [], 'sample' => $entry['sql'], 'after' => $request['lists']];
            $group['count']++;
            $group['ms'] += $entry['ms'];
            if (count($group['values']) < 50) {
                $group['values'][sha1(implode("\0", $shape->values))] = true;
            }
            unset($group);
            if ($shape->verb === 'SELECT' && $entry['sent'] >= self::REPEATED) {
                // The rows of one of these may be what the next queries go through.
                $request['lists'] = [...array_slice($request['lists'], -4), ['shape' => $shape, 'sent' => $entry['sent']]];
            }

            foreach (Threats::in($entry, $shape) as $finding) {
                $this->found($finding);
            }
        }

        if (count($request['statements']) < self::KEEP_STATEMENTS) {
            $request['statements'][] = ['sql' => Threats::mask($entry['sql'], 600), 'ms' => round($entry['ms'], 3), 'sent' => $entry['sent'], 'examined' => $entry['examined'], 'digest' => $quiet ? null : $shape->digest];
        }
        unset($request);
    }

    /** The recording is over. */
    public function finish(): void
    {
        foreach ($this->open as $request) {
            if ($request !== null) {
                $this->close($request);
            }
        }
        $this->open = [];

        foreach ($this->queries as $query) {
            $this->judge($query);
        }
    }

    /** @return list<array<string, mixed>> the queries that took the most time in all */
    public function queries(): array
    {
        $queries = array_values($this->queries);
        usort($queries, fn (array $a, array $b): int => $b['ms'] <=> $a['ms']);

        return array_map(fn (array $query): array => [
            'digest' => $query['shape']->digest, 'shape' => $query['shape']->text, 'verb' => $query['shape']->verb, 'tables' => $query['shape']->tables,
            'sample' => Threats::mask($query['sample']), 'calls' => $query['calls'], 'ms' => round($query['ms'], 3), 'max_ms' => round($query['max_ms'], 3),
            'examined' => $query['examined'], 'sent' => $query['sent'], 'affected' => $query['affected'], 'user' => $query['user'],
        ], array_slice($queries, 0, self::KEEP_QUERIES));
    }

    /** @return list<array<string, mixed>> the requests that asked the most */
    public function requests(): array
    {
        return array_slice($this->requests, 0, self::KEEP_REQUESTS);
    }

    /** @return list<Finding> the worst first */
    public function findings(): array
    {
        $findings = array_values($this->findings);
        $rank = ['error' => 0, 'warning' => 1, 'info' => 2];
        usort($findings, fn (Finding $a, Finding $b): int => [$rank[$a->level], -$a->times] <=> [$rank[$b->level], -$b->times]);

        return $findings;
    }

    /** @param  array<string, mixed>  $entry */
    private function count(array $entry, Shape $shape): void
    {
        $query = &$this->queries[$shape->digest];
        $query ??= ['shape' => $shape, 'sample' => $entry['sql'], 'calls' => 0, 'ms' => 0.0, 'max_ms' => -1.0, 'examined' => 0, 'sent' => 0, 'affected' => 0, 'user' => $entry['user'], 'host' => $entry['host']];
        $query['calls']++;
        $query['ms'] += $entry['ms'];
        $query['examined'] += $entry['examined'];
        $query['sent'] += $entry['sent'];
        $query['affected'] += $entry['affected'];
        if ($entry['ms'] > $query['max_ms']) {
            $query['max_ms'] = $entry['ms'];
            $query['sample'] = $entry['sql'];
        }
    }

    /** @param  array<string, mixed>  $request */
    private function transaction(array &$request, Shape $shape, float $at, array $entry): void
    {
        if (in_array($shape->verb, ['START', 'BEGIN'], true)) {
            $request['transaction'] = $at;
            $request['transactions']++;
        } elseif (in_array($shape->verb, ['COMMIT', 'ROLLBACK'], true) && $request['transaction'] !== null) {
            $seconds = ($at - $request['transaction']) / 1000;
            $request['transaction'] = null;
            if ($seconds >= 10) {
                $this->found(new Finding('long-transaction', 'warning', $entry['user'], 'Transactions stay open for a long time', "{$entry['user']} kept a transaction open for ".round($seconds).' seconds. The rows it changed are locked for everybody else until it ends.', 'Do the slow work (calls to other services, emails, files) before the transaction or after it, never inside.', ['user' => $entry['user'], 'seconds' => round($seconds)]));
            }
        }
    }

    /** @param  array<string, mixed>  $request */
    private function close(array $request): void
    {
        $this->requestCount++;
        $repeats = 0;

        foreach ($request['shapes'] as $group) {
            $repeats += $group['count'] - 1;
            $this->repeated($request, $group);
        }

        if ($request['count'] >= self::CHATTY && ! array_any($request['shapes'], fn (array $group): bool => $group['count'] > $request['count'] / 2)) {
            $this->found(new Finding('chatty', 'info', $request['user'], 'Some requests ask more than '.self::CHATTY.' queries', number_format($request['count']).' queries one after the other, '.count($request['shapes']).' of them different, in '.self::duration($request['until'] - $request['from']).'.', 'Open the request below to see them in order. What does not change between one page and the next can be remembered in a cache.', ['queries' => $request['count']]));
        }

        $this->requests[] = [
            'at' => substr($request['at'], 0, 23), 'user' => $request['user'], 'host' => $request['host'], 'count' => $request['count'], 'different' => count($request['shapes']), 'repeats' => $repeats,
            'ms' => round($request['ms'], 3), 'span_ms' => round($request['until'] - $request['from'], 3), 'statements' => $request['statements'],
        ];
        usort($this->requests, fn (array $a, array $b): int => [$b['repeats'] > self::REPEATED, $b['count'], $b['ms']] <=> [$a['repeats'] > self::REPEATED, $a['count'], $a['ms']]);
        $this->requests = array_slice($this->requests, 0, self::KEEP_REQUESTS);
    }

    /**
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>  $group
     */
    private function repeated(array $request, array $group): void
    {
        /** @var Shape $shape */
        $shape = $group['shape'];
        $count = (int) $group['count'];
        $different = count($group['values']);
        $table = $shape->tables[0] ?? 'the database';
        $data = ['shape' => $shape->text, 'sample' => Threats::mask($group['sample'], 1000), 'queries' => $count, 'ms' => round($group['ms'], 1), 'user' => $request['user']];

        if ($shape->verb === 'SELECT' && $count >= self::REPEATED) {
            if ($different <= 2) {
                $this->found(new Finding('repeated', 'info', $shape->digest, "The same query on {$table}, again and again", "One request asked exactly the same thing {$count} times.", 'Ask once and keep the answer: a variable, once(), or a cache for what seldom changes.', $data));

                return;
            }

            // Looked for by a value: a row, or the rows that belong to it. Going through a table in pieces is something else.
            if ($shape->lookups()['equal'] === []) {
                return;
            }

            $parent = array_find(array_reverse($group['after']), fn (array $list): bool => $list['sent'] >= $different)['shape'] ?? null;
            $this->found(new Finding(
                'n-plus-one', $count >= 20 ? 'error' : 'warning', $shape->digest,
                "N+1 queries on {$table}",
                "One request asked {$count} times for {$table}, each time with another value".($parent !== null ? ', once for each row of '.($parent->tables[0] ?? 'the query before').' it had just read' : '').'. It took '.self::duration($group['ms']).' in MariaDB, plus '.$count.' trips over the network.',
                self::eager($shape, $parent, $table),
                $data + ['parent' => $parent?->text],
            ));

            return;
        }

        if (in_array($shape->verb, ['INSERT', 'UPDATE', 'DELETE', 'REPLACE'], true) && $count >= self::WRITES) {
            $this->found(new Finding(
                'row-by-row', $request['transactions'] === 0 ? 'warning' : 'info', $shape->digest,
                ucfirst(strtolower($shape->verb))." one row at a time in {$table}",
                "One request sent {$count} separate {$shape->verb} statements".($request['transactions'] === 0 ? ', each one a transaction of its own that waits for the disk.' : '.'),
                ($shape->verb === 'INSERT' ? 'Send many rows in one INSERT: insert([…, …]) or upsert() in Laravel.' : 'Change them together with WHERE … IN (…), or upsert() in Laravel.').($request['transactions'] === 0 ? ' At least, put them in one transaction.' : ''),
                $data,
            ));
        }
    }

    /** What to change, with the names of this very query when Laravel wrote it. */
    private static function eager(Shape $shape, ?Shape $parent, string $table): string
    {
        $all = 'Ask for all of them at once: WHERE … IN (…), or a JOIN.';

        if (preg_match('/^select \* from `(\w+)` where `\1`\.`(\w+)` = \?(.*)$/', $shape->text, $m) !== 1) {
            return $all;
        }

        [, $related, $column, $rest] = $m;
        // belongsTo looks for one row by its key; hasMany for the rows that point here.
        $relation = str_contains($rest, "`{$column}` is not null") ? Str::camel($related) : Str::camel(Str::singular($related));
        $model = $parent !== null && $parent->tables !== [] ? Str::studly(Str::singular($parent->tables[0])) : null;

        return ($model !== null ? "In Laravel, load the relation with the query: {$model}::with('{$relation}')." : "In Laravel, load the relation with the query: ->with('{$relation}').").' '
            .'Model::preventLazyLoading() in development finds the others.';
    }

    /** @param  array<string, mixed>  $query */
    private function judge(array $query): void
    {
        /** @var Shape $shape */
        $shape = $query['shape'];
        $calls = max(1, (int) $query['calls']);
        $examined = $query['examined'] / $calls;
        $useful = max(1, ($query['sent'] + $query['affected']) / $calls);
        $table = $shape->tables[0] ?? 'the database';
        $data = ['shape' => $shape->text, 'sample' => Threats::mask($query['sample'], 2000), 'queries' => $calls, 'ms' => round($query['ms'], 1), 'examined' => (int) $examined, 'sent' => (int) $useful];
        $where = preg_match('/\bWHERE\b/i', $shape->text) === 1;
        $limited = preg_match('/\bLIMIT\b/i', $shape->text) === 1;

        if (in_array($shape->verb, ['UPDATE', 'DELETE'], true) && ! $where && ! $limited && $query['affected'] > 0) {
            $this->found(new Finding('no-where', 'warning', $shape->digest, "{$shape->verb} on every row of {$table}", 'It has no WHERE: it changed '.number_format($query['affected']).' rows.', 'If it is on purpose, TRUNCATE is quicker for emptying a table. If it is not, there is a copy to restore from the Backups tab.', $data));
        }

        if ($shape->verb === 'SELECT' && ! $limited && $query['sent'] / $calls >= 5000) {
            $this->found(new Finding('no-limit', 'warning', $shape->digest, "{$table} is read without a limit", 'It returned '.number_format($query['sent'] / $calls).' rows each time, and more as the table grows.', 'Read a page at a time (paginate), or in pieces when every row is needed: lazyById() in Laravel. For a total, let MariaDB do the sum.', $data));
        }

        if ($examined < self::MANY_ROWS) {
            return;
        }

        if (preg_match('/\bORDER BY RAND\s*\(/i', $shape->text) === 1) {
            $this->found(new Finding('random-order', 'warning', $shape->digest, "{$table} is sorted at random", 'To pick a few rows MariaDB gives a random number to '.number_format($examined).' of them and sorts them all.', 'Pick random keys in the application and ask for those rows.', $data));

            return;
        }

        if (preg_match('/\bOFFSET\s+\'?(\d+)|\bLIMIT\s+\'?(\d+)\'?\s*,/i', $query['sample'], $m) === 1 && (int) max($m[1], $m[2] ?? 0) >= 5000) {
            $this->found(new Finding('deep-offset', 'warning', $shape->digest, "Pages of {$table} far from the first", 'To show one page it reads and throws away the '.number_format((int) max($m[1], $m[2] ?? 0)).' rows before it.', 'Ask for what comes after the last row seen (WHERE id > …): cursorPaginate() in Laravel.', $data));

            return;
        }

        if (! $where || $examined < $useful * 20) {
            return;
        }

        if (preg_match('/\bLIKE\s+\'%/i', $query['sample']) === 1) {
            $this->found(new Finding('leading-wildcard', 'warning', $shape->digest, "Search inside the texts of {$table}", 'LIKE \'%…\' reads every row: '.number_format($examined).' to find '.number_format($useful).'. No normal index helps.', 'A FULLTEXT index with MATCH … AGAINST finds words quickly; LIKE \'word%\', without the first %, can use a normal index.', $data));

            return;
        }

        $this->withoutIndex($query, $shape, $examined, $useful, $data);
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $data
     */
    private function withoutIndex(array $query, Shape $shape, float $examined, float $useful, array $data): void
    {
        $table = $shape->tables[0] ?? null;
        $plan = $this->explain === null ? null : ($this->explain)($query['sample']);
        if ($plan !== null) {
            $scan = array_find($plan, fn (array $step): bool => in_array($step['type'] ?? null, ['ALL', 'index'], true));
            if ($scan === null) {
                // It has an index and uses it: there is just a lot to read.
                return;
            }
            // The plan speaks of aliases: with one table there is no doubt.
            $table = count($shape->tables) === 1 ? $shape->tables[0] : (in_array($scan['table'] ?? null, $shape->tables, true) ? (string) $scan['table'] : null);
        }

        $index = $table === null ? [] : Indexes::suggest($shape, $table, $this->schema);
        if ($index === [] && preg_match('/\bGROUP BY\b|\b(?:COUNT|SUM|AVG|MIN|MAX)\s*\(/i', $shape->text) === 1) {
            // A report over everything has to read everything.
            return;
        }
        $sql = $index === [] ? null : 'ALTER TABLE `'.str_replace('`', '``', (string) $table).'` ADD INDEX ('.implode(', ', array_map(fn (string $column): string => '`'.str_replace('`', '``', $column).'`', $index)).')';

        $this->found(new Finding(
            'no-index', $examined >= 100_000 ? 'error' : 'warning', $shape->digest,
            'No index for a query on '.($table ?? implode(', ', $shape->tables)),
            'It reads '.number_format($examined).' rows to '.($shape->verb === 'SELECT' ? 'return' : 'change').' '.number_format($useful).'.',
            $sql === null ? 'Look at the plan in the SQL tab: the step of type ALL is the one without an index.' : 'An index on '.implode(', ', $index).' should do.',
            $data + ['table' => $table, 'index' => $index, 'fix' => $sql],
        ));
    }

    private function found(Finding $finding): void
    {
        $key = $finding->kind.'|'.$finding->subject;
        $before = $this->findings[$key] ?? null;
        // Of the same problem, the worst case is the one worth showing.
        $worst = $before !== null && ($before->data['queries'] ?? 0) >= ($finding->data['queries'] ?? 0) ? $before : $finding;
        $this->findings[$key] = new Finding($worst->kind, $worst->level, $worst->subject, $worst->title, $worst->detail, $worst->advice, $worst->data, ($before->times ?? 0) + 1);
    }

    /** "2026-12-28 19:50:33.712152" in milliseconds: only differences matter. */
    private static function time(string $at): float
    {
        return strtotime(substr($at, 0, 19).' UTC') * 1000 + (float) ('0'.substr($at, 19)) * 1000;
    }

    private static function duration(float $ms): string
    {
        return $ms >= 1000 ? round($ms / 1000, 1).' s' : ($ms >= 10 ? round($ms) : round($ms, 1)).' ms';
    }
}

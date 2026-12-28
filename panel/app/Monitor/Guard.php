<?php

namespace App\Monitor;

use App\Audit\Audit;
use App\MariaDb\Server;
use App\Metrics\ServerMetrics;
use App\Models\Database;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Support\Format;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Looks at the server every few seconds: stops what goes over the limits of a database, and says what
 * is worth a word.
 */
class Guard
{
    public function __construct(private Server $server, private Activity $activity, private ServerMetrics $metrics) {}

    /** Whether a database has a rule that a look every minute would be too slow for. */
    public function isNeeded(): bool
    {
        return Database::query()->where(fn ($query) => $query->whereNotNull('max_query_seconds')->orWhereNotNull('max_idle_transaction_seconds'))->exists();
    }

    public function look(): void
    {
        $databases = Database::query()->get()->keyBy('name');
        $processes = array_values(array_filter($this->activity->processes(), fn (array $process): bool => ! $process['mario'] && $process['user'] !== 'root' && isset($databases[$process['database']])));
        $longest = $connections = [];

        foreach ($processes as $process) {
            /** @var Database $database */
            $database = $databases[$process['database']];
            $connections[$database->name] = ($connections[$database->name] ?? 0) + 1;
            $running = $process['command'] !== 'Sleep' && $process['sql'] !== null;

            if ($running && $database->max_query_seconds !== null && $process['seconds'] >= $database->max_query_seconds) {
                $this->stop($database, $process, 'query', "It had been running for {$process['seconds']} seconds; the limit of {$database->name} is {$database->max_query_seconds}.");
            } elseif (! $running && $process['transaction_seconds'] !== null && $database->max_idle_transaction_seconds !== null && min($process['transaction_seconds'], $process['seconds']) >= $database->max_idle_transaction_seconds) {
                $this->stop($database, $process, 'transaction', "It had left a transaction open, doing nothing, for {$process['seconds']} seconds; the limit of {$database->name} is {$database->max_idle_transaction_seconds}. What it had changed was undone.");
            } elseif ($running && $process['seconds'] > ($longest[$database->name]['seconds'] ?? 0)) {
                $longest[$database->name] = $process;
            }
        }

        foreach ($databases as $database) {
            $this->tell($database, $longest[$database->name] ?? null, $connections[$database->name] ?? 0);
        }
    }

    /** Once a minute: what changes slowly. */
    public function lookAtServer(): void
    {
        $limits = MonitorSettings::server();
        $status = array_column($this->server->rows("SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected', 'Uptime', 'Innodb_deadlocks')"), 'Value', 'Variable_name');
        $most = (int) $this->server->value('SELECT @@GLOBAL.max_connections');
        $now = $this->metrics->now('guard');

        $this->when('connections.high', $limits['connections_percent'] !== null && $most > 0 && (int) $status['Threads_connected'] >= $most * $limits['connections_percent'] / 100, fn (): Alert => new Alert(
            'connections.high', 'MariaDB is running out of connections', "{$status['Threads_connected']} of {$most} are in use. Over the limit applications get \"Too many connections\".", route('monitor.live'), ['connections' => (int) $status['Threads_connected'], 'limit' => $most]));

        // The processor has to be busy for a while: a single look says little.
        $busy = $limits['cpu_percent'] !== null && ($now['cpu'] ?? 0) >= $limits['cpu_percent'];
        $minutes = $busy ? (int) Cache::get('mario.guard.busy', 0) + 1 : 0;
        Cache::put('mario.guard.busy', $minutes, 600);
        $this->when('server.strained:cpu', $minutes >= 10, fn (): Alert => new Alert('server.strained', 'The processor has been busy for ten minutes', "At {$now['cpu']}%, load {$now['load']} on ".Format::many($now['cores'], 'core').'. The Live and Slow queries pages say what is keeping it busy.', route('monitor.index'), ['cpu' => $now['cpu']]));
        $this->when('server.strained:memory', $limits['memory_percent'] !== null && ($now['memory'] ?? 0) >= $limits['memory_percent'], fn (): Alert => new Alert('server.strained', 'The server is running out of memory', Format::bytes($now['memory_available']).' left of '.Format::bytes($now['memory_total']).'. When there is none, Linux stops a process: often MariaDB.', route('monitor.index'), ['memory' => $now['memory']]));
        $this->when('server.strained:swap', $limits['swap_percent'] !== null && ($now['swap'] ?? 0) >= $limits['swap_percent'], fn (): Alert => new Alert('server.strained', 'The swap is almost full', Format::bytes($now['swap_used']).' of '.Format::bytes($now['swap_total']).' in use: the memory is not enough for what the server does.', route('monitor.index'), ['swap' => $now['swap']]));

        $this->restarted((int) $status['Uptime']);
        $this->deadlocks((int) $status['Innodb_deadlocks']);
        $this->refused($limits['refused_per_hour']);
    }

    /** @param  array<string, mixed>  $process */
    private function stop(Database $database, array $process, string $what, string $why): void
    {
        if (! $this->activity->stop($process['id'], $what === 'transaction')) {
            return;
        }
        Audit::action($what === 'transaction' ? 'connection.closed' : 'query.stopped', $database, ['user' => $process['user'], 'host' => $process['host'], 'seconds' => $process['seconds'], 'by' => 'monitor']);
        Notifier::once("query.stopped:{$database->id}:{$process['user']}", 900, new Alert(
            'query.stopped',
            "{$database->name}: ".($what === 'transaction' ? 'an idle transaction was closed' : 'a query was stopped'),
            "{$process['user']} from {$process['host']}. {$why}".($process['sql'] !== null ? ' '.mb_strimwidth($process['sql'], 0, 300, '…') : ''),
            route('monitor.database', [$database]),
            ['user' => $process['user'], 'host' => $process['host'], 'seconds' => $process['seconds']],
            $database->name,
        ));
    }

    /** @param  array<string, mixed>|null  $longest */
    private function tell(Database $database, ?array $longest, int $connections): void
    {
        $limits = MonitorSettings::of($database);
        $url = route('databases.live', $database);

        $waiting = null;
        if ($longest !== null && $longest['waits_for'] !== []) {
            $waiting = $longest;
        }
        $this->when("lock.waiting:{$database->id}", $limits['lock_seconds'] !== null && $waiting !== null && $waiting['seconds'] >= $limits['lock_seconds'], fn (): Alert => new Alert(
            'lock.waiting', "{$database->name}: a query is waiting for a lock", "{$waiting['user']} has been waiting for {$waiting['seconds']} seconds for connection ".implode(', ', $waiting['waits_for']).' to finish: '.mb_strimwidth((string) $waiting['sql'], 0, 300, '…'), $url, ['seconds' => $waiting['seconds']], $database->name));

        $long = $longest !== null && $waiting === null ? $longest : null;
        $this->when("query.long:{$database->id}", $limits['query_seconds'] !== null && $long !== null && $long['seconds'] >= $limits['query_seconds'], fn (): Alert => new Alert(
            'query.long', "{$database->name}: a query has been running for ".Format::duration($long['seconds']), "By {$long['user']} from {$long['host']}: ".mb_strimwidth((string) $long['sql'], 0, 300, '…'), $url, ['seconds' => $long['seconds']], $database->name));

        $this->when("connections.high:{$database->id}", $limits['connections'] !== null && $connections >= $limits['connections'], fn (): Alert => new Alert(
            'connections.high', "{$database->name} has {$connections} connections", "You asked to be told from {$limits['connections']}.", $url, ['connections' => $connections], $database->name));
    }

    /** After the slow queries of the last minute were stored. */
    public function slowQueries(): void
    {
        $since = now()->subHour();
        foreach (Database::query()->get() as $database) {
            $limit = MonitorSettings::of($database)['slow_per_hour'];
            if ($limit === null) {
                continue;
            }
            $key = "mario.slow-hour.{$database->id}";
            $total = (int) DB::table('slow_queries')->where('database', $database->name)->where('day', '>=', now()->utc()->subDay()->toDateString())->sum('calls');
            $history = array_filter((array) Cache::get($key, []), fn (int $at): bool => $at >= $since->timestamp, ARRAY_FILTER_USE_KEY);
            $calls = $history === [] ? 0 : max(0, $total - min($history));
            Cache::put($key, $history + [now()->timestamp => $total], 7200);

            $this->when("queries.slow:{$database->id}", $calls >= $limit, function () use ($database, $calls): Alert {
                $worst = app(SlowQueries::class)->list([$database->name], 1, 'time', 1)[0] ?? null;

                return new Alert('queries.slow', "{$database->name}: ".Format::many($calls, 'slow query', 'slow queries').' in the last hour', $worst === null ? '' : 'Most of the time goes to: '.mb_strimwidth($worst['shape'], 0, 300, '…'), route('databases.slow', $database), ['slow' => $calls], $database->name);
            });
        }
    }

    private function restarted(int $uptime): void
    {
        $before = Cache::get('mario.guard.started');
        $started = now()->timestamp - $uptime;
        Cache::forever('mario.guard.started', $started);
        // The two clocks can differ by a moment.
        if ($before !== null && $started > $before + 30) {
            Notifier::send(new Alert('server.restarted', 'MariaDB was restarted', 'It started again '.Format::duration($uptime).' ago. If nobody did it and there was no update, the error log says why.', route('monitor.log')));
        }
    }

    private function deadlocks(int $count): void
    {
        $before = Cache::get('mario.guard.deadlocks');
        Cache::forever('mario.guard.deadlocks', $count);
        if ($before === null || $count <= $before) {
            return;
        }
        $last = $this->activity->lastDeadlock();
        $database = $last === null ? null : Database::query()->where('name', $last['database'])->first();
        Notifier::once('deadlock:'.($database->id ?? 0), 3600, new Alert(
            'deadlock',
            ($database !== null ? $database->name.': ' : '').'two transactions blocked each other',
            'MariaDB undid one of the two; its application got "Deadlock found when trying to get lock". It should try again; if it happens often, make every transaction touch the tables in the same order.'.($last !== null && $last['statements'] !== [] ? ' '.implode(' — ', array_map(fn (string $sql): string => mb_strimwidth($sql, 0, 200, '…'), $last['statements'])) : ''),
            $database !== null ? route('databases.live', $database) : route('monitor.live'),
            [],
            $database?->name,
        ));
    }

    private function refused(?float $limit): void
    {
        $total = (int) DB::table('refused_sign_ins')->where('day', '>=', now()->utc()->subDay()->toDateString())->sum('times');
        $history = array_filter((array) Cache::get('mario.guard.refused', []), fn (int $at): bool => $at >= now()->subHour()->timestamp, ARRAY_FILTER_USE_KEY);
        $times = $history === [] ? 0 : max(0, $total - min($history));
        Cache::put('mario.guard.refused', $history + [now()->timestamp => $total], 7200);

        $this->when('signin.refused', $limit !== null && $times >= $limit, function () use ($times): Alert {
            $worst = app(SignIns::class)->byAddress(1, null, 3);

            return new Alert('signin.refused', 'MariaDB refused '.Format::many($times, 'sign-in').' in the last hour', $worst === [] ? '' : 'Most came from '.implode(', ', array_map(fn (array $address): string => "{$address['address']} (".Format::many($address['times'], 'time').')', $worst)).'. It is either somebody trying passwords, or an application with an old one.', route('monitor.sign-ins'), ['times' => $times]);
        });
    }

    /** Said once when it becomes true, and again only after it was over. */
    private function when(string $key, bool $true, callable $alert): void
    {
        $true ? Notifier::once($key, 86400, $alert()) : Notifier::clear($key);
    }
}

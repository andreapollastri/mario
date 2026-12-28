<?php

namespace App\Monitor;

use App\Browser\Schema;
use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\MariaDb\Sessions;
use App\Models\Database;
use App\Models\Recording;
use App\Models\Task;
use App\Models\User;
use App\Tasks\Cancelled;
use App\Tasks\Progress;
use App\Tasks\Tasks;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Listens to a database for a while: every statement, not only the slow ones.
 */
class Recorder
{
    public const array SECONDS = [30 => '30 seconds', 60 => '1 minute', 180 => '3 minutes', 300 => '5 minutes', 900 => '15 minutes'];

    /** A recording the panel makes by itself. */
    public const int SCHEDULED_SECONDS = 60;

    /** Recordings kept for each database. */
    private const int KEEP = 20;

    private const int EVERY_SECONDS = 3;

    private const int MOST_STATEMENTS = 200_000;

    public function __construct(private SlowLog $log, private SlowQueries $slow, private Problems $problems, private Server $server, private Sessions $sessions) {}

    public function start(Database $database, int $seconds, ?User $user = null, bool $reconnect = false, bool $scheduled = false): Task
    {
        $running = Task::query()->active()->where('kind', 'record')->first();
        if ($running !== null) {
            throw ValidationException::withMessages(['seconds' => $running->database_id === $database->id ? 'It is being recorded already.' : 'Another database is being recorded: one at a time, because the log of MariaDB is one.']);
        }
        $database->forceFill(['recorded_at' => now()])->saveQuietly();

        return app(Tasks::class)->record($database, ['seconds' => max(5, min(900, $seconds)), 'reconnect' => $reconnect, 'scheduled' => $scheduled], $user);
    }

    public function run(Task $task, Progress $progress): string
    {
        $database = $task->database ?? throw new EngineException('The database was deleted.');
        $seconds = (int) ($task->input['seconds'] ?? 60);
        if (! Cache::add(SlowLog::RECORDING, $task->id, 60)) {
            throw new EngineException('Another recording is running.');
        }

        $threshold = SlowLog::threshold();
        $recording = Recording::query()->create(['database_id' => $database->id, 'task_id' => $task->id, 'user_id' => $task->user_id, 'seconds' => $seconds, 'scheduled' => (bool) ($task->input['scheduled'] ?? false), 'started_at' => now()]);
        $analyst = new Analyst($this->schema($database), $this->explain($database));
        $full = false;

        try {
            // What was there before belongs to the slow queries.
            $this->slow->add($this->log->drain());
            $this->log->ensure(0);
            if ($task->input['reconnect'] ?? false) {
                $this->closeIdle($database);
            }

            $progress->step('Recording');
            $ends = now()->addSeconds($seconds);
            do {
                Sleep::for(self::EVERY_SECONDS)->seconds();
                Cache::put(SlowLog::RECORDING, $task->id, 60);
                $this->read($database, $analyst, $threshold);
                $full = $analyst->statements >= self::MOST_STATEMENTS;
                $progress->note(number_format($analyst->statements).' queries so far, '.max(0, (int) now()->diffInSeconds($ends)).' seconds left');
            } while (! $full && now()->lt($ends));
        } catch (Cancelled) {
            // Stopped by hand: what was recorded is what there is.
            $seconds = (int) max(1, $recording->started_at?->diffInSeconds(now()) ?? 1);
        } finally {
            $this->log->ensure($threshold);
            Cache::forget(SlowLog::RECORDING);
        }

        $this->read($database, $analyst, $threshold);
        $analyst->finish();
        $findings = $analyst->findings();

        $recording->forceFill([
            'seconds' => $seconds, 'statements' => $analyst->statements, 'requests' => $analyst->requestCount, 'total_ms' => $analyst->totalMs, 'truncated' => $full,
            'queries' => $analyst->queries(), 'timeline' => $analyst->requests(), 'findings' => array_map(fn (Finding $finding): array => $finding->toArray(), $findings), 'finished_at' => now(),
        ])->save();
        $task->forceFill(['output' => ['recording_id' => $recording->id]])->save();
        $this->problems->record($database, Problems::QUERIES, $findings);
        Recording::query()->where('database_id', $database->id)->whereNotIn('id', Recording::query()->where('database_id', $database->id)->latest('id')->limit(self::KEEP)->pluck('id'))->delete();

        return $analyst->statements === 0
            ? 'Nothing came in. Applications that keep their connections open are heard from their next connection.'
            : number_format($analyst->statements).' queries in '.number_format($analyst->requestCount).' requests; '.(count($findings) === 0 ? 'no problems found.' : count($findings).(count($findings) === 1 ? ' problem found.' : ' problems found.'));
    }

    private function read(Database $database, Analyst $analyst, float $threshold): void
    {
        $slow = [];
        foreach ($this->log->drain() as $entry) {
            if ($entry['ms'] >= $threshold * 1000) {
                $slow[] = $entry;
            }
            if ($entry['database'] === $database->name) {
                $analyst->add($entry);
            }
        }
        $this->slow->add($slow);
    }

    private function schema(Database $database): ?Schema
    {
        try {
            return new Schema($this->sessions->connect($database, Sessions::READ), $database->name);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return \Closure(string): ?list<array<string, mixed>> */
    private function explain(Database $database): \Closure
    {
        return function (string $sql) use ($database): ?array {
            try {
                return $this->sessions->open($database, Sessions::READ, true, ['max_statement_time' => '3'])->query('EXPLAIN '.$sql)->fetchAll();
            } catch (Throwable) {
                return null;
            }
        };
    }

    /** Applications with connections that wait open them again at once, and are heard from then on. */
    private function closeIdle(Database $database): void
    {
        foreach ($this->server->column("SELECT ID FROM information_schema.PROCESSLIST WHERE DB = ? AND COMMAND = 'Sleep' AND USER <> ? AND USER NOT LIKE 'mario\\_%'", [$database->name, config('mario.engine.username')]) as $id) {
            try {
                $this->server->run('KILL CONNECTION '.(int) $id);
            } catch (EngineException) {
                // It ended by itself.
            }
        }
    }
}

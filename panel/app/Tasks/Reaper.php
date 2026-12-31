<?php

namespace App\Tasks;

use App\Copies\BackupStore;
use App\Copies\Scratch;
use App\Jobs\RunTask;
use App\Models\Task;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * Tasks whose worker went away: the server was restarted, or ran out of memory. They are said to have
 * failed within seconds, instead of running forever. Called by the workers and by the scheduler.
 */
class Reaper
{
    /** A task that waits this long with nothing in the queue lost its job. */
    private const int LOST_JOB_MINUTES = 5;

    public function __construct(private Runner $runner, private Workers $workers, private BackupStore $store) {}

    public function reap(): void
    {
        $lost = Task::query()->where('status', Task::RUNNING)->get()->reject($this->alive(...));
        foreach ($lost as $task) {
            $this->runner->lost($task);
            // The next one on this database starts writing only now that this one is over.
            if (! $task->isLight() && $task->database_name !== null) {
                $this->store->sweepPartial($task->database_name);
            }
        }

        if ($lost->isNotEmpty() && Task::query()->active()->doesntExist()) {
            try {
                app(Scratch::class)->sweep();
            } catch (Throwable) {
                // MariaDB is not back yet: the next time.
            }
        }
    }

    /** Tasks that wait with no job in the queue: from before an update, or after the queue was emptied. */
    public function requeue(): void
    {
        if ($this->workers->inline()) {
            return;
        }

        foreach ([Task::COPIES, Task::MONITOR] as $queue) {
            if (Queue::connection()->pendingSize($queue) > 0) {
                continue;
            }
            Task::query()->due()->where(fn ($query) => $query->whereNull('queued_at')->orWhere('queued_at', '<', now()->subMinutes(self::LOST_JOB_MINUTES)))
                ->orderBy('id')->get()->filter(fn (Task $task): bool => $task->queue() === $queue)->each(RunTask::enqueue(...));
        }
    }

    private function alive(Task $task): bool
    {
        $heard = $task->heartbeat_at?->gte(now()->subSeconds(Task::STALE_AFTER_SECONDS)) ?? false;

        // Another system, or a task nobody knows the process of: only its own word counts.
        if ($task->pid === null || ! is_dir('/proc/self')) {
            return $heard;
        }
        if (! is_dir("/proc/{$task->pid}")) {
            return false;
        }

        // The number of a process is used again after a restart: a worker that is younger than the task is another one.
        $worker = DB::table('workers')->where('pid', $task->pid)->first();
        if ($worker !== null && str_contains((string) @file_get_contents("/proc/{$task->pid}/cmdline"), 'queue:work')) {
            return $task->started_at === null || Carbon::parse($worker->started_at)->lte($task->started_at);
        }

        return $heard;
    }
}

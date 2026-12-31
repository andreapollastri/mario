<?php

namespace App\Jobs;

use App\Models\Task;
use App\Tasks\Runner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * The job behind every task: backups, restores, mirrors, transfers and the rest. The queue only knows
 * which task it is; the row in `tasks` says what to do, and how it is going.
 *
 * Run by `php artisan queue:work`, kept alive by Supervisor (config/supervisor.conf).
 */
class RunTask implements ShouldQueue
{
    use Queueable;

    /** How long it waits before it asks again, while something else works on its database. */
    public const int ASK_AGAIN_SECONDS = 4;

    /** Waiting for its turn is not a failed attempt: only the task says how it went. */
    public int $tries = 0;

    /** A copy takes as long as it takes. */
    public int $timeout = 0;

    public function __construct(public readonly int $taskId) {}

    public static function enqueue(Task $task): void
    {
        $task->forceFill(['queued_at' => now()])->save();
        self::dispatch($task->id)->onQueue($task->queue())->delay($task->run_after?->isFuture() ? $task->run_after : null);
    }

    public function handle(Runner $runner): void
    {
        $task = Task::query()->find($this->taskId);

        if ($task !== null && ! $runner->run($task)) {
            $task->forceFill(['queued_at' => now()])->save();
            $this->release(self::ASK_AGAIN_SECONDS);
        }
    }

    /** Whatever the task itself could not say. */
    public function failed(?Throwable $e): void
    {
        $task = Task::query()->where('status', Task::RUNNING)->find($this->taskId);
        $task !== null && app(Runner::class)->lost($task, $e?->getMessage());
    }

    public function displayName(): string
    {
        return "Task {$this->taskId}";
    }
}

<?php

namespace App\Tasks;

use App\Copies\Scratch;
use App\Models\Mirror;
use App\Models\Task;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\PhpExecutableFinder;
use Throwable;

/**
 * Starts tasks. Each one is `php artisan mario:task <id>`, detached from the request with nohup so it
 * outlives it. Only a few run at once, and never two on the same database: the others wait, and start
 * when a place is free (a task that ends, the scheduler and the pages all call drain()).
 */
class Launcher
{
    /** A started process that has not claimed its task after this long is started again. */
    private const int RELAUNCH_AFTER_SECONDS = 60;

    /** Mark dead tasks as failed, then start waiting ones while there are places. */
    public function drain(): void
    {
        $this->reapStale();

        // In maintenance MariaDB may be about to be replaced: what waits starts afterwards.
        if (config('mario.tasks.inline') || app()->isDownForMaintenance()) {
            return;
        }

        $relaunchBefore = now()->subSeconds(self::RELAUNCH_AFTER_SECONDS);
        // A recording only listens: it takes nobody's place, and keeps no copy waiting.
        $busy = Task::query()->where('kind', '!=', 'record')->where(fn ($query) => $query->where('status', Task::RUNNING)
            ->orWhere(fn ($query) => $query->where('status', Task::PENDING)->where('launched_at', '>=', $relaunchBefore)))->get();
        $free = max(1, (int) config('mario.tasks.concurrency', 2)) - $busy->count();
        $databases = $busy->pluck('database_id')->filter()->all();

        /** @var Collection<int, Task> $waiting */
        $waiting = Task::query()->where('status', Task::PENDING)
            ->where(fn ($query) => $query->whereNull('launched_at')->orWhere('launched_at', '<', $relaunchBefore))
            ->orderBy('id')->limit(50)->get();

        foreach ($waiting as $task) {
            if ($task->kind === 'record') {
                $this->launch($task);

                continue;
            }
            if ($free <= 0) {
                continue;
            }
            if ($task->database_id !== null && in_array($task->database_id, $databases, true)) {
                continue;
            }
            $this->launch($task);
            $databases[] = $task->database_id;
            $free--;
        }
    }

    /**
     * `sh -c 'nohup php artisan mario:task 12 >/dev/null 2>&1 </dev/null &'`: the shell returns at once
     * and the task keeps going on its own.
     *
     * @return list<string>
     */
    public function command(Task $task): array
    {
        $php = (string) (config('mario.tasks.php') ?: (new PhpExecutableFinder)->find(false) ?: 'php');

        return ['sh', '-c', sprintf('nohup %s %s mario:task %d >/dev/null 2>&1 </dev/null &', escapeshellarg($php), escapeshellarg(base_path('artisan')), $task->id)];
    }

    /**
     * A running task reports every few seconds. One that has been silent for minutes lost its process
     * (the server restarted, or ran out of memory): say so instead of showing it running forever.
     */
    public function reapStale(): void
    {
        $stale = Task::query()->where('status', Task::RUNNING)
            ->where('heartbeat_at', '<', now()->subSeconds(Task::STALE_AFTER_SECONDS))->get();

        foreach ($stale as $task) {
            $task->forceFill([
                'status' => Task::FAILED,
                'message' => 'It stopped without finishing: the server was restarted, or ran out of memory.'
                    .($task->kind === 'restore' || $task->kind === 'import' ? ' Check the database: the copy of what was there before is among its backups.' : ''),
                'finished_at' => now(),
            ])->save();
            if ($task->kind === 'mirror') {
                Mirror::query()->where('database_id', $task->database_id)->where('status', 'running')->update(['status' => 'failed', 'message' => $task->message]);
            }
        }

        if ($stale->isNotEmpty() && Task::query()->active()->doesntExist()) {
            try {
                app(Scratch::class)->sweep();
            } catch (Throwable) {
                // MariaDB is not back yet: the next time.
            }
        }
    }

    private function launch(Task $task): void
    {
        $task->forceFill(['launched_at' => now()])->save();
        $result = Process::path(base_path())->run($this->command($task));

        if (! $result->successful()) {
            $task->forceFill([
                'status' => Task::FAILED,
                'message' => 'The process could not be started: '.(trim($result->errorOutput()) ?: 'exit code '.$result->exitCode()).'.',
                'finished_at' => now(),
            ])->save();
        }
    }
}

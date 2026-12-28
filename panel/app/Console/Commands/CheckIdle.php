<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Tasks\Launcher;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;

/**
 * Whether MariaDB can stop: the server's own tools ask before they restart or replace it.
 */
class CheckIdle extends Command
{
    protected $signature = 'mario:idle {--wait=0 : Seconds to wait for what is running}';

    protected $description = 'Succeeds when no copy, restore, mirror or transfer is running.';

    public function handle(Launcher $launcher): int
    {
        $until = now()->addSeconds((int) $this->option('wait'));

        do {
            $launcher->reapStale();
            // A recording only listens: it can be cut short.
            $running = Task::query()->with('database')->where('status', Task::RUNNING)->where('kind', '!=', 'record')->get();
            if ($running->isEmpty()) {
                return self::SUCCESS;
            }
            $left = now()->diffInSeconds($until, false);
            $left > 0 && Sleep::for(min(5, max(1, (int) $left)))->seconds();
        } while ($left > 0);

        $this->line('Still running: '.$running->map(fn (Task $task): string => strtolower($task->kindLabel()).' of '.$task->subject())->implode(', ').'. Try again when it is done.');

        return self::FAILURE;
    }
}

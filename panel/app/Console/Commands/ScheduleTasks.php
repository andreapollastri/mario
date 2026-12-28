<?php

namespace App\Console\Commands;

use App\Tasks\Scheduler;
use Illuminate\Console\Command;

class ScheduleTasks extends Command
{
    protected $signature = 'mario:tasks';

    protected $description = 'Start the backups, mirrors and transfers that are due, and remove expired copies.';

    public function handle(Scheduler $scheduler): int
    {
        $scheduler->run();

        return self::SUCCESS;
    }
}

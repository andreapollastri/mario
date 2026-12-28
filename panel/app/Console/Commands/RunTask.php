<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Tasks\Runner;
use Illuminate\Console\Command;

class RunTask extends Command
{
    protected $signature = 'mario:task {id}';

    protected $description = 'Run one waiting task to its end (started by the panel and the scheduler).';

    protected $hidden = true;

    public function handle(Runner $runner): int
    {
        // A dump can hold rows of hundreds of megabytes.
        ini_set('memory_limit', '-1');
        $runner->run(Task::query()->findOrFail($this->argument('id')));

        return self::SUCCESS;
    }
}

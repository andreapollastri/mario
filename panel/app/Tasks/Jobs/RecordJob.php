<?php

namespace App\Tasks\Jobs;

use App\Models\Task;
use App\Monitor\Recorder;
use App\Tasks\Job;
use App\Tasks\Progress;

/**
 * Listen to every statement of a database. Input: seconds, reconnect, scheduled.
 */
class RecordJob implements Job
{
    public function __construct(private Recorder $recorder) {}

    public function run(Task $task, Progress $progress): string
    {
        return $this->recorder->run($task, $progress);
    }
}

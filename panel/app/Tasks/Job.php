<?php

namespace App\Tasks;

use App\Models\Task;

/**
 * What a kind of task does. Returns the message it ends with; throws when it did not work.
 */
interface Job
{
    public function run(Task $task, Progress $progress): string;
}

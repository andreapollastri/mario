<?php

namespace App\Tasks\Jobs;

use App\Copies\Backups;
use App\MariaDb\EngineException;
use App\Models\Connection;
use App\Models\Task;
use App\Tasks\Job;
use App\Tasks\Progress;

/**
 * List the copies that are at a destination and the panel does not know. Input: connection_id.
 */
class DiscoverJob implements Job
{
    public function __construct(private Backups $backups) {}

    public function run(Task $task, Progress $progress): string
    {
        $connection = Connection::query()->find($task->input['connection_id'] ?? 0) ?? throw new EngineException('The destination was deleted.');
        $progress->step("Reading what is at {$connection->name}");
        $found = $this->backups->discover($connection);

        return $found === 0 ? "No new copies at {$connection->name}." : 'Found '.($found === 1 ? '1 copy' : "{$found} copies")." at {$connection->name}: they are in the history of the backups.";
    }
}

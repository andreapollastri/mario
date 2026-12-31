<?php

namespace App\Tasks\Jobs;

use App\Copies\Backups;
use App\MariaDb\EngineException;
use App\Models\Task;
use App\Support\Format;
use App\Tasks\Job;
use App\Tasks\Progress;

/**
 * Remove the copies whose time is up, here and at their destinations.
 */
class ExpireJob implements Job
{
    public function __construct(private Backups $backups) {}

    public function run(Task $task, Progress $progress): string
    {
        $progress->step('Removing the copies whose time is up');
        $done = $this->backups->expire();
        $said = ($done['copies'] === 1 ? '1 copy' : "{$done['copies']} copies").' past their time removed, '.Format::bytes($done['bytes']).' free again on this server.';

        return $done['failed'] === 0 ? $said : throw new EngineException($said.' '.$done['failed'].' could not be removed from their destination: they are marked in the history.');
    }
}

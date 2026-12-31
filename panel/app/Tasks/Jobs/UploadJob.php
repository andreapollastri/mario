<?php

namespace App\Tasks\Jobs;

use App\Copies\Backups;
use App\MariaDb\EngineException;
use App\Models\Backup;
use App\Models\Connection;
use App\Models\Task;
use App\Tasks\Job;
use App\Tasks\Progress;

/**
 * Send a copy that is here to an S3 or SFTP destination. Input: backup_id, connection_id, keep_days,
 * keep_local.
 */
class UploadJob implements Job
{
    public function __construct(private Backups $backups) {}

    public function run(Task $task, Progress $progress): string
    {
        $backup = Backup::query()->find($task->input['backup_id'] ?? 0) ?? throw new EngineException('The copy was deleted.');
        $connection = Connection::query()->find($task->input['connection_id'] ?? 0) ?? throw new EngineException('The destination was deleted.');
        $this->backups->upload($backup, $connection, $task->input['keep_days'] ?? null, $progress);
        if (! ($task->input['keep_local'] ?? true)) {
            $this->backups->dropLocal($backup);
        }

        return "Sent to {$connection->name}.";
    }
}

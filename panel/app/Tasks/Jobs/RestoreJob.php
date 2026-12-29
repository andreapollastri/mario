<?php

namespace App\Tasks\Jobs;

use App\Copies\Backups;
use App\Copies\Replacement;
use App\MariaDb\EngineException;
use App\Models\Backup;
use App\Models\Task;
use App\Tasks\Job;
use App\Tasks\Progress;

/**
 * Put a copy back, whole or some of its tables, in the database it came from or in another one.
 * Input: backup_id, tables.
 */
class RestoreJob implements Job
{
    public function __construct(private Backups $backups, private Replacement $replacement) {}

    public function run(Task $task, Progress $progress): string
    {
        $database = $task->database ?? throw new EngineException('The database was deleted.');
        $backup = Backup::query()->find($task->input['backup_id'] ?? 0) ?? throw new EngineException('The copy was deleted.');
        $tables = $task->input['tables'] ?? null;

        $safety = $this->backups->withFile($backup, $progress, fn (string $path) => $this->replacement->run($database, $path, $progress, $tables, [], $task->user));
        $task->forceFill(['output' => array_filter(['database' => $database->name, 'safety_backup_id' => $safety?->id])])->save();

        return match (true) {
            $tables !== null => implode(', ', $tables).' restored from '.$backup->created_at?->format('M j, Y H:i').'.',
            // The date of a file from outside is the day it came, not the day of its data.
            $backup->kind === 'upload' => "{$database->name} holds what was in the uploaded file".($backup->note !== null ? " ({$backup->note})" : '').'.',
            default => "{$database->name} is as it was on ".$backup->created_at?->format('M j, Y H:i').'.',
        }
        .($safety !== null ? ' What was there before is kept among its backups for a week.' : '');
    }
}

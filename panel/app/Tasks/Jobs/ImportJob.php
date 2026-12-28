<?php

namespace App\Tasks\Jobs;

use App\Copies\BackupStore;
use App\Copies\Replacement;
use App\MariaDb\Copy\Dumper;
use App\MariaDb\Copy\Endpoint;
use App\MariaDb\EngineException;
use App\Models\Connection;
use App\Models\Task;
use App\Support\Format;
use App\Tasks\Job;
use App\Tasks\Progress;

/**
 * Bring a database here from another MariaDB or MySQL server, in the place of what this one holds.
 * Input: connection_id, remote_database, tables_only.
 */
class ImportJob implements Job
{
    public const array TABLES_ONLY = ['triggers', 'events', 'routines', 'views'];

    public function __construct(private Dumper $dumper, private Replacement $replacement, private BackupStore $store) {}

    public function run(Task $task, Progress $progress): string
    {
        $database = $task->database ?? throw new EngineException('The database was deleted.');
        $connection = Connection::query()->find($task->input['connection_id'] ?? 0) ?? throw new EngineException('The connection was deleted.');
        $file = $this->store->temporary();

        try {
            $progress->step("Copying {$task->input['remote_database']} from {$connection->name}");
            $dump = $this->dumper->dump(Endpoint::remote($connection, (string) $task->input['remote_database']), $file, $progress->callback());
            $safety = $this->replacement->run($database, $file, $progress, null, ($task->input['tables_only'] ?? false) ? self::TABLES_ONLY : [], $task->user);
        } finally {
            @unlink($file);
        }

        $task->forceFill(['output' => array_filter(['database' => $database->name, 'safety_backup_id' => $safety?->id])])->save();

        return 'Imported '.Format::many(count($dump->manifest), 'table').' and '.Format::many(array_sum($dump->manifest), 'row')." from {$connection->name}.";
    }
}

<?php

namespace App\Tasks\Jobs;

use App\Anonymize\Anonymizer;
use App\Copies\BackupStore;
use App\MariaDb\Copy\Dumper;
use App\MariaDb\Copy\DumpFilter;
use App\MariaDb\Copy\Endpoint;
use App\MariaDb\Copy\Loader;
use App\MariaDb\EngineException;
use App\Models\Connection;
use App\Models\Task;
use App\Support\Format;
use App\Tasks\Job;
use App\Tasks\Progress;

/**
 * Send a database to another MariaDB or MySQL server. Tables with the same names are replaced there;
 * the others stay. Input: connection_id, remote_database, anonymize, tables_only.
 */
class ExportJob implements Job
{
    public function __construct(private Dumper $dumper, private Loader $loader, private BackupStore $store) {}

    public function run(Task $task, Progress $progress): string
    {
        $database = $task->database ?? throw new EngineException('The database was deleted.');
        $connection = Connection::query()->find($task->input['connection_id'] ?? 0) ?? throw new EngineException('The connection was deleted.');
        $target = Endpoint::remote($connection, (string) $task->input['remote_database']);
        // Before copying anything: is it there, and does it let us in?
        $target->ensure();
        $this->store->ensureRoom((int) $database->size);
        $file = $this->store->temporary();
        $anonymize = (bool) ($task->input['anonymize'] ?? false);

        try {
            $progress->step($anonymize ? 'Copying the database, without personal data' : 'Copying the database');
            $dump = $this->dumper->dump(Endpoint::server($database->name), $file, $progress->callback(), $anonymize ? Anonymizer::for($database) : null);
            $progress->step("Loading it on {$connection->name}", $dump->size);
            $this->loader->load($file, $target, new DumpFilter(null, ($task->input['tables_only'] ?? false) ? ImportJob::TABLES_ONLY : []), $progress->callback());
        } finally {
            @unlink($file);
        }

        return 'Exported '.Format::many(count($dump->manifest), 'table').' and '.Format::many(array_sum($dump->manifest), 'row')." to {$connection->name}".($anonymize ? ', without personal data.' : '.');
    }
}

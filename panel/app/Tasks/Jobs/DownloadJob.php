<?php

namespace App\Tasks\Jobs;

use App\Anonymize\Anonymizer;
use App\Copies\Backups;
use App\Copies\BackupStore;
use App\MariaDb\Copy\Dumper;
use App\MariaDb\Copy\Endpoint;
use App\MariaDb\EngineException;
use App\Models\Backup;
use App\Models\Task;
use App\Support\Format;
use App\Tasks\Job;
use App\Tasks\Progress;
use Throwable;

/**
 * A file whoever asked for it can download for a day: the database as it is now, or a copy that is only
 * at its destination. Input: anonymize, or backup_id.
 */
class DownloadJob implements Job
{
    public function __construct(private Dumper $dumper, private BackupStore $store, private Backups $backups) {}

    public function run(Task $task, Progress $progress): string
    {
        if (isset($task->input['backup_id'])) {
            return $this->fetch($task, $progress);
        }

        $database = $task->database ?? throw new EngineException('The database was deleted.');
        $anonymize = (bool) ($task->input['anonymize'] ?? false);
        $this->store->ensureRoom((int) $database->size);
        $path = $this->store->download();
        $file = $this->store->create($path);

        try {
            $progress->step($anonymize ? 'Writing the file, without personal data' : 'Writing the file', $database->backups()->latest('id')->value('raw_size'));
            $dump = $this->dumper->dump(Endpoint::server($database->name), $file, $progress->callback(), $anonymize ? Anonymizer::for($database) : null);
        } catch (Throwable $e) {
            @unlink($file);

            throw $e;
        }

        return $this->ready($task, $path, $database->name.'-'.now()->format('Y-m-d-His').($anonymize ? '-anonymized' : '').'.sql.gz', $dump->size);
    }

    /** From S3 or SFTP to here, checked on the way. */
    private function fetch(Task $task, Progress $progress): string
    {
        $backup = Backup::query()->with('remote')->find($task->input['backup_id']) ?? throw new EngineException('The copy was deleted.');
        $path = $this->store->download();
        $this->backups->withFile($backup, $progress, fn (string $from): bool => rename($from, $this->store->create($path)) || throw new EngineException('The folder of the copies cannot be written.'));

        return $this->ready($task, $path, $backup->fileName(), (int) filesize($this->store->absolute($path)));
    }

    private function ready(Task $task, string $path, string $name, int $size): string
    {
        $task->forceFill(['output' => ['path' => $path, 'name' => $name, 'size' => $size]])->save();

        return 'The file is ready: '.Format::bytes($size).', here for a day.';
    }
}

<?php

namespace App\Tasks\Jobs;

use App\Anonymize\Anonymizer;
use App\Copies\Backups;
use App\MariaDb\Copy\Endpoint;
use App\MariaDb\Databases;
use App\MariaDb\EngineException;
use App\Models\Connection;
use App\Models\Task;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Support\Format;
use App\Tasks\Cancelled;
use App\Tasks\Job;
use App\Tasks\Progress;
use Throwable;

/**
 * Copy a database; then, when asked, send the copy to S3 or SFTP and try restoring it.
 *
 * Input: kind, keep_days or keep_hours, note, anonymize, connection_id, remote_keep_days, keep_local, verify, drop.
 */
class BackupJob implements Job
{
    public function __construct(private Backups $backups, private VerifyJob $verify, private Databases $databases) {}

    public function run(Task $task, Progress $progress): string
    {
        $database = $task->database ?? throw new EngineException('The database was deleted.');
        $input = $task->input;

        $backup = $this->backups->make($database, Endpoint::server($database->name), [
            'kind' => $input['kind'] ?? 'manual',
            'keep_days' => $input['keep_days'] ?? null,
            'keep_hours' => $input['keep_hours'] ?? null,
            'note' => $input['note'] ?? null,
            'user' => $task->user,
        ], ($input['anonymize'] ?? false) ? Anonymizer::for($database) : null, $progress);

        $task->forceFill(['output' => ['backup_id' => $backup->id]])->save();
        $message = 'Copied: '.Format::bytes($backup->size).', '.Format::many((int) $backup->rows(), 'row').'.';

        // The copy is made: what comes after can fail without losing it.
        if ($input['verify'] ?? false) {
            $problem = $this->verify->check($backup, $progress);
            if ($problem !== null) {
                Notifier::send(new Alert('backup.unverified', "The backup of {$database->name} did not pass its restore test", $problem, route('databases.backups', $database), ['backup_id' => $backup->id], $database->name));
                $message .= ' Its restore test failed: '.$problem;
            } else {
                $message .= ' Its restore test passed.';
            }
        }

        if (($input['connection_id'] ?? null) !== null) {
            $connection = Connection::query()->find($input['connection_id']);
            try {
                if ($connection === null) {
                    throw new EngineException('The destination was deleted.');
                }
                $this->backups->upload($backup, $connection, $input['remote_keep_days'] ?? null, $progress);
                $message .= " Sent to {$connection->name}.";
                if (! ($input['keep_local'] ?? true)) {
                    $this->backups->dropLocal($backup);
                }
            } catch (Cancelled $e) {
                throw $e;
            } catch (Throwable $e) {
                Notifier::send(new Alert('backup.not-uploaded', "The backup of {$database->name} did not reach ".($connection->name ?? 'its destination'), $e->getMessage().' The copy is still on this server.', route('databases.backups', $database), ['backup_id' => $backup->id], $database->name));

                throw new EngineException('The copy is made, but it did not reach '.($connection->name ?? 'its destination').': '.$e->getMessage(), 0, $e);
            }
        }

        if ($input['drop'] ?? false) {
            if ($backup->verify_error !== null) {
                throw new EngineException($message.' The database was not deleted.');
            }
            $progress->protect();
            $this->databases->drop($database);
            $message .= ' The database is deleted; this copy stays.';
        }

        return $message;
    }
}

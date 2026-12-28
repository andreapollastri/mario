<?php

namespace App\Tasks;

use App\Audit\Audit;
use App\Models\Task;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Tasks\Jobs\BackupJob;
use App\Tasks\Jobs\CopyJob;
use App\Tasks\Jobs\ExportJob;
use App\Tasks\Jobs\ImportJob;
use App\Tasks\Jobs\MirrorJob;
use App\Tasks\Jobs\RecordJob;
use App\Tasks\Jobs\RestoreJob;
use App\Tasks\Jobs\UploadJob;
use App\Tasks\Jobs\VerifyJob;
use Throwable;

/**
 * Runs one task to its end and says how it went. One process per task, `php artisan mario:task <id>`.
 */
class Runner
{
    private const array JOBS = [
        'backup' => BackupJob::class,
        'upload' => UploadJob::class,
        'verify' => VerifyJob::class,
        'restore' => RestoreJob::class,
        'copy' => CopyJob::class,
        'import' => ImportJob::class,
        'export' => ExportJob::class,
        'mirror' => MirrorJob::class,
        'record' => RecordJob::class,
    ];

    public function __construct(private Launcher $launcher) {}

    public function run(Task $task): void
    {
        // Only one process may run a task: the claim is a single UPDATE of the waiting row.
        $claimed = Task::query()->whereKey($task->getKey())->where('status', Task::PENDING)->update([
            'status' => Task::RUNNING, 'pid' => getmypid() ?: null, 'started_at' => now(), 'heartbeat_at' => now(),
        ]);

        if ($claimed !== 1) {
            return;
        }

        $task->refresh();

        try {
            /** @var Job $job */
            $job = app(self::JOBS[$task->kind]);
            $this->finish($task, Task::COMPLETED, $job->run($task, new Progress($task)));
        } catch (Throwable $e) {
            $cancelled = $e instanceof Cancelled || $e->getPrevious() instanceof Cancelled;
            $this->finish($task, $cancelled ? Task::CANCELLED : Task::FAILED, $e instanceof Cancelled ? 'Cancelled.' : $e->getMessage());
        } finally {
            $this->launcher->drain();
        }
    }

    private function finish(Task $task, string $status, string $message): void
    {
        $progress = new Progress($task);
        $progress->log($message);
        $task->forceFill([
            'status' => $status,
            'message' => mb_strimwidth($message, 0, 1000, '…'),
            'bytes_done' => $status === Task::COMPLETED ? ($task->bytes_total ?? $task->bytes_done) : $task->bytes_done,
            'step' => null,
            'pid' => null,
            'finished_at' => now(),
        ])->save();

        Audit::action('tasks.'.$status, $task->database, ['kind' => $task->kind, 'subject' => $task->subject(), 'message' => $message], $task->user);

        $event = match (true) {
            $status === Task::CANCELLED, $task->kind === 'record' => null,
            $task->kind === 'backup' => $status === Task::COMPLETED ? 'backup.completed' : 'backup.failed',
            $task->kind === 'mirror' => $status === Task::COMPLETED ? null : 'mirror.failed',
            $task->kind === 'verify' => $status === Task::COMPLETED ? null : 'backup.unverified',
            $task->kind === 'upload' => $status === Task::COMPLETED ? null : 'backup.not-uploaded',
            default => $status === Task::COMPLETED ? 'task.completed' : 'task.failed',
        };

        if ($event === null) {
            return;
        }

        $alert = new Alert($event, $task->kindLabel().' '.($status === Task::COMPLETED ? 'finished' : 'failed').': '.$task->subject(), $message, route('tasks.show', $task), ['task_id' => $task->id, 'kind' => $task->kind], $task->database_name);

        // What repeats every few minutes says it once a day while it keeps failing.
        if ($status === Task::FAILED && ($task->sync_id !== null || $task->user_id === null)) {
            Notifier::once("task.failed:{$task->kind}:{$task->database_id}:{$task->sync_id}", 86400, $alert);
        } else {
            if ($status === Task::COMPLETED) {
                Notifier::clear("task.failed:{$task->kind}:{$task->database_id}:{$task->sync_id}");
            }
            if ($task->sync_id === null) {
                Notifier::send($alert);
            }
        }
    }
}

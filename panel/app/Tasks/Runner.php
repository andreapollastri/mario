<?php

namespace App\Tasks;

use App\Audit\Audit;
use App\Models\Mirror;
use App\Models\Task;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Tasks\Jobs\BackupJob;
use App\Tasks\Jobs\CheckupJob;
use App\Tasks\Jobs\CopyJob;
use App\Tasks\Jobs\DiscoverJob;
use App\Tasks\Jobs\DownloadJob;
use App\Tasks\Jobs\ExpireJob;
use App\Tasks\Jobs\ExportJob;
use App\Tasks\Jobs\ImportJob;
use App\Tasks\Jobs\MaintainJob;
use App\Tasks\Jobs\MirrorJob;
use App\Tasks\Jobs\RecordJob;
use App\Tasks\Jobs\RestoreJob;
use App\Tasks\Jobs\RowsJob;
use App\Tasks\Jobs\UploadJob;
use App\Tasks\Jobs\VerifyJob;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs one task to its end and says how it went. Called by the queue (App\Jobs\RunTask).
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
        'download' => DownloadJob::class,
        'rows' => RowsJob::class,
        'maintain' => MaintainJob::class,
        'checkup' => CheckupJob::class,
        'discover' => DiscoverJob::class,
        'expire' => ExpireJob::class,
    ];

    /** Nobody asked for them, or somebody is looking: they end without telling everyone. */
    private const array QUIET = ['record', 'download', 'maintain', 'checkup', 'discover', 'expire'];

    public function __construct(private Tasks $tasks, private Turn $turn) {}

    /** @return bool false when something else works on its database: it has to be asked again */
    public function run(Task $task): bool
    {
        // One transaction, so that only one worker takes a task, and only one task a database.
        $claimed = DB::transaction(function () use ($task): ?bool {
            if ($task->refresh()->status !== Task::PENDING) {
                return null;
            }
            if ($this->turn->blocking($task) !== null) {
                return false;
            }
            $task->forceFill(['status' => Task::RUNNING, 'pid' => getmypid() ?: null, 'started_at' => now(), 'heartbeat_at' => now()])->save();

            return true;
        });

        if ($claimed !== true) {
            return $claimed === null;
        }

        // A dump can hold rows of hundreds of megabytes.
        app()->runningInConsole() && ini_set('memory_limit', '-1');

        try {
            /** @var Job $job */
            $job = app(self::JOBS[$task->kind]);
            $this->finish($task, Task::COMPLETED, $job->run($task, new Progress($task)));
        } catch (Throwable $e) {
            $cancelled = $e instanceof Cancelled || $e->getPrevious() instanceof Cancelled;
            $this->finish($task, $cancelled ? Task::CANCELLED : Task::FAILED, $e instanceof Cancelled ? 'Cancelled.' : $e->getMessage());
        }

        return true;
    }

    /** Its worker went away in the middle of it. */
    public function lost(Task $task, ?string $why = null): void
    {
        $this->finish($task, Task::FAILED, (filled($why) ? "It stopped without finishing: {$why}" : 'It stopped without finishing: the server was restarted, or ran out of memory.')
            .($task->kind === 'restore' || $task->kind === 'import' ? ' Check the database: the copy of what was there before is among its backups.' : ''));

        if ($task->kind === 'mirror') {
            Mirror::query()->where('database_id', $task->database_id)->where('status', 'running')->update(['status' => 'failed', 'message' => $task->message]);
        }
    }

    private function finish(Task $task, string $status, string $message): void
    {
        $again = $status === Task::FAILED ? $this->tasks->tryAgainLater($task) : null;
        if ($again !== null) {
            $message = rtrim($message, '.').'. Mario tries again at '.$again->run_after?->timezone(config('app.timezone'))->format('H:i').'.';
        }
        (new Progress($task))->log($message);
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
            $status === Task::CANCELLED, $status === Task::COMPLETED && in_array($task->kind, self::QUIET, true), $task->kind === 'record' => null,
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

<?php

namespace App\Tasks;

use App\Jobs\RunTask;
use App\Models\Backup;
use App\Models\BackupPlan;
use App\Models\Connection;
use App\Models\Database;
use App\Models\Sync;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Asks for tasks: the same from the pages, the API, the command line and the schedules.
 */
class Tasks
{
    /** What nobody is waiting for is tried again when it fails: after this many minutes, once each. */
    private const array TRY_AGAIN_MINUTES = [10, 30];

    /** The first one, and the ones above. */
    public const int ATTEMPTS = 3;

    /** The kinds that can start over by themselves. */
    private const array TRY_AGAIN = ['backup', 'upload', 'mirror', 'import', 'export'];

    public function __construct(private Workers $workers) {}

    /** @param  array<string, mixed>  $input */
    public function backup(Database $database, ?User $user = null, array $input = []): Task
    {
        return $this->start('backup', $database, $input + ['kind' => 'manual'], $user);
    }

    /** Delete a database once its last copy is made. */
    public function drop(Database $database, ?User $user = null): Task
    {
        return $this->start('backup', $database, ['kind' => 'manual', 'note' => 'Last copy, before the database was deleted', 'drop' => true], $user);
    }

    public function scheduledBackup(BackupPlan $plan, int $keepHours): Task
    {
        return $this->start('backup', $plan->database, [
            'kind' => 'scheduled',
            'keep_hours' => $keepHours,
            'verify' => $plan->verify,
            'connection_id' => $plan->connection_id,
            'remote_keep_days' => $plan->remote_keep_days,
            'keep_local' => $plan->keep_local,
        ]);
    }

    public function upload(Backup $backup, Connection $connection, ?int $keepDays, ?User $user = null): Task
    {
        return $this->start('upload', $backup->database, ['backup_id' => $backup->id, 'connection_id' => $connection->id, 'keep_days' => $keepDays], $user, $backup->database_name);
    }

    public function verify(Backup $backup, ?User $user = null): Task
    {
        return $this->start('verify', $backup->database, ['backup_id' => $backup->id], $user, $backup->database_name);
    }

    /** @param  list<string>|null  $tables */
    public function restore(Backup $backup, Database $into, ?array $tables = null, ?User $user = null): Task
    {
        $this->refuseMirror($into);

        return $this->start('restore', $into, ['backup_id' => $backup->id, 'from' => $backup->database_name, 'tables' => $tables], $user);
    }

    /** @param  array{to: string, anonymize?: bool, access?: string, networks?: array<string, ?string>}  $input */
    public function copy(Database $database, array $input, ?User $user = null): Task
    {
        return $this->start('copy', $database, $input, $user);
    }

    /** @param  array{remote_database: string, anonymize?: bool, tables_only?: bool}  $input */
    public function transfer(string $direction, Database $database, Connection $connection, array $input, ?User $user = null, ?Sync $sync = null): Task
    {
        if ($direction === 'import') {
            $this->refuseMirror($database);
        }

        return $this->start($direction, $database, ['connection_id' => $connection->id, 'connection_name' => $connection->name] + $input, $user, sync: $sync);
    }

    /** One run of a recurring transfer, with everything that was chosen for it. */
    public function sync(Sync $sync, ?User $user = null): Task
    {
        if ($sync->database === null || $sync->remote === null) {
            throw ValidationException::withMessages(['sync' => 'Its database or its connection was deleted.']);
        }

        return $this->transfer($sync->direction, $sync->database, $sync->remote, ['remote_database' => $sync->remote_database, 'anonymize' => $sync->anonymize, 'tables_only' => $sync->tables_only], $user, $sync);
    }

    public function refresh(Database $mirror, int $keepHours, ?User $user = null, bool $accept = false): Task
    {
        return $this->start('mirror', $mirror, ['keep_hours' => $keepHours, 'accept' => $accept], $user);
    }

    /** @param  array{seconds: int, reconnect: bool, scheduled: bool}  $input */
    public function record(Database $database, array $input, ?User $user = null): Task
    {
        return $this->start('record', $database, $input, $user);
    }

    /** The database as it is now, in a file to download. */
    public function download(Database $database, bool $anonymize, User $user): Task
    {
        return $this->start('download', $database, ['anonymize' => $anonymize], $user);
    }

    /** A copy that is only at its destination: brought here first, to download. */
    public function fetch(Backup $backup, User $user): Task
    {
        return $this->start('download', $backup->database, ['backup_id' => $backup->id], $user, $backup->database_name);
    }

    /** Rows of a CSV file into a table. @param  array{table: string, path: string, name: string, mode: string, empty_is_null: bool}  $input */
    public function rows(Database $database, array $input, User $user): Task
    {
        return $this->start('rows', $database, $input, $user);
    }

    public function maintain(Database $database, string $table, string $action, ?User $user = null): Task
    {
        return $this->start('maintain', $database, ['table' => $table, 'action' => $action], $user);
    }

    /** Look for problems in a database, or in all of them and in the server. */
    public function checkup(?Database $database = null, ?User $user = null): Task
    {
        return $this->start('checkup', $database, [], $user);
    }

    /** Look for the copies that are at a destination already. */
    public function discover(Connection $connection, ?User $user = null): Task
    {
        return $this->start('discover', null, ['connection_id' => $connection->id, 'connection_name' => $connection->name], $user);
    }

    public function expire(): Task
    {
        return $this->start('expire', null, []);
    }

    /** The same again, by hand. */
    public function retry(Task $task, User $user): Task
    {
        if (! $this->canRetry($task)) {
            throw ValidationException::withMessages(['task' => 'It cannot be tried again: what it needs is gone. Ask for a new one from its page.']);
        }

        return $this->start($task->kind, $task->database, $task->input, $user, $task->database_name, $task->sync, $task);
    }

    public function canRetry(Task $task): bool
    {
        $input = $task->input;

        return in_array($task->status, [Task::FAILED, Task::CANCELLED], true)
            // The file of the rows went with the first attempt.
            && $task->kind !== 'rows'
            && ($task->database !== null || isset($input['backup_id']) || in_array($task->kind, ['checkup', 'discover', 'expire'], true))
            && (! isset($input['backup_id']) || Backup::query()->whereKey($input['backup_id'])->exists())
            && (! isset($input['connection_id']) || Connection::query()->whereKey($input['connection_id'])->exists());
    }

    /** What failed with nobody looking gets another chance, unless its next run comes first. */
    public function tryAgainLater(Task $task): ?Task
    {
        $minutes = self::TRY_AGAIN_MINUTES[$task->attempt - 1] ?? null;
        if ($minutes === null || $task->user_id !== null || $this->workers->inline() || ! in_array($task->kind, self::TRY_AGAIN, true) || ! $this->canRetry($task->forceFill(['status' => Task::FAILED]))) {
            return null;
        }

        $at = now()->addMinutes($minutes);
        $next = $this->nextRun($task);
        if ($next !== null && $next->lte($at)) {
            return null;
        }

        // The copy is made and only its trip failed: it is sent again, not made again.
        $backup = $task->kind === 'backup' && isset($task->input['connection_id']) ? Backup::query()->whereNull('verify_error')->whereNull('remote_path')->find($task->output['backup_id'] ?? 0) : null;

        return $backup !== null
            ? $this->start('upload', $task->database, ['backup_id' => $backup->id, 'connection_id' => $task->input['connection_id'], 'keep_days' => $task->input['remote_keep_days'] ?? null, 'keep_local' => $task->input['keep_local'] ?? true], null, $task->database_name, null, $task, $at)
            : $this->start($task->kind, $task->database, $task->input, null, $task->database_name, $task->sync, $task, $at);
    }

    private function nextRun(Task $task): ?Carbon
    {
        return match (true) {
            $task->sync !== null => $task->sync->enabled ? $task->sync->next_run_at : null,
            $task->kind === 'mirror' => $task->database?->mirror?->next(),
            $task->kind === 'backup' => $task->database?->plan?->next(),
            default => null,
        };
    }

    public function cancel(Task $task): void
    {
        if ($task->status === Task::PENDING) {
            Task::query()->whereKey($task->getKey())->where('status', Task::PENDING)->update(['status' => Task::CANCELLED, 'message' => 'Cancelled before it started.', 'finished_at' => now()]);
        }

        $task->refresh();

        if ($task->status === Task::RUNNING) {
            $task->forceFill(['cancel_requested_at' => now()])->save();
        }
    }

    /** @param  array<string, mixed>  $input */
    private function start(string $kind, ?Database $database, array $input, ?User $user = null, ?string $name = null, ?Sync $sync = null, ?Task $again = null, ?Carbon $at = null): Task
    {
        $same = Task::query()->active()->where('kind', $kind)->where('database_id', $database?->id)->when($again !== null, fn ($query) => $query->whereKeyNot($again->id))->get()
            ->first(fn (Task $task): bool => self::fingerprint($task->input) === self::fingerprint($input) && ($kind !== 'download' || $task->user_id === $user?->id));

        // The same thing twice in a row is one click too many; one that waits for its next attempt does not wait any more.
        if ($same !== null) {
            if ($at === null && $same->run_after?->isFuture()) {
                $same->forceFill(['run_after' => null, 'user_id' => $user->id ?? $same->user_id])->save();
                RunTask::enqueue($same);
            }

            return $same->refresh();
        }

        $task = Task::query()->create([
            'kind' => $kind,
            'database_id' => $database?->id,
            'database_name' => $database->name ?? $name,
            'sync_id' => $sync?->id,
            'user_id' => $user?->id,
            'input' => $input,
            'status' => Task::PENDING,
            // Asked by hand, the count starts over.
            'attempt' => $at === null ? 1 : ($again->attempt ?? 0) + 1,
            'retry_of' => $again === null ? null : ($again->retry_of ?? $again->id),
            'run_after' => $at,
        ]);
        RunTask::enqueue($task);

        return $task->refresh();
    }

    /**
     * What makes two tasks of the same kind, on the same database, the same thing.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function fingerprint(array $input): array
    {
        $says = array_filter(array_intersect_key($input, array_flip(['backup_id', 'connection_id', 'to', 'kind', 'table', 'action', 'path', 'remote_database', 'anonymize', 'accept'])));
        ksort($says);

        return $says;
    }

    private function refuseMirror(Database $database): void
    {
        if ($database->isMirror()) {
            throw ValidationException::withMessages(['database' => "{$database->name} is a mirror: only its source changes it."]);
        }
    }
}

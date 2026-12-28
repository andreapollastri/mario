<?php

namespace App\Tasks;

use App\Models\Backup;
use App\Models\BackupPlan;
use App\Models\Connection;
use App\Models\Database;
use App\Models\Sync;
use App\Models\Task;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Asks for tasks: the same from the pages, the API, the command line and the schedules.
 */
class Tasks
{
    public function __construct(private Launcher $launcher) {}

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

    public function scheduledBackup(BackupPlan $plan, int $keepDays): Task
    {
        return $this->start('backup', $plan->database, [
            'kind' => 'scheduled',
            'keep_days' => $keepDays,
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

    public function refresh(Database $mirror, int $keepDays, ?User $user = null, bool $accept = false): Task
    {
        return $this->start('mirror', $mirror, ['keep_days' => $keepDays, 'accept' => $accept], $user);
    }

    /** @param  array{seconds: int, reconnect: bool, scheduled: bool}  $input */
    public function record(Database $database, array $input, ?User $user = null): Task
    {
        return $this->start('record', $database, $input, $user);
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
    private function start(string $kind, ?Database $database, array $input, ?User $user = null, ?string $name = null, ?Sync $sync = null): Task
    {
        // The same thing twice in a row is one click too many.
        if ($database !== null) {
            $same = Task::query()->active()->where('kind', $kind)->where('database_id', $database->id)->get()
                ->first(fn (Task $task): bool => ($task->input['backup_id'] ?? null) === ($input['backup_id'] ?? null) && ($task->input['to'] ?? null) === ($input['to'] ?? null) && ($task->input['kind'] ?? null) === ($input['kind'] ?? null));
            if ($same !== null) {
                return $same;
            }
        }

        $task = Task::query()->create([
            'kind' => $kind,
            'database_id' => $database?->id,
            'database_name' => $database->name ?? $name,
            'sync_id' => $sync?->id,
            'user_id' => $user?->id,
            'input' => $input,
            'status' => Task::PENDING,
        ]);

        if (config('mario.tasks.inline')) {
            app(Runner::class)->run($task);

            return $task->refresh();
        }

        $this->launcher->drain();

        return $task->refresh();
    }

    private function refuseMirror(Database $database): void
    {
        if ($database->isMirror()) {
            throw ValidationException::withMessages(['database' => "{$database->name} is a mirror: only its source changes it."]);
        }
    }
}

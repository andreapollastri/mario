<?php

namespace App\Access;

use App\Models\Backup;
use App\Models\Task;
use App\Models\User;

/**
 * What somebody can do with a task they see. Trying it again needs the rights asking for it needed:
 * the ones they have now, not the ones they had then.
 */
final class TaskAccess
{
    /** What the managers of a database can ask for; the rest is for admins. */
    private const array MANAGERS = ['backup', 'verify', 'upload', 'restore', 'record', 'maintain', 'checkup'];

    public static function canRetry(User $user, Task $task): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        if ($task->database === null || ($task->user_id !== null && $task->user_id !== $user->id)) {
            return false;
        }
        if ($task->kind === 'download') {
            return self::reads($user, $task);
        }

        // A copy of another database: only while they manage that one too.
        $backup = isset($task->input['backup_id']) ? Backup::query()->with('database')->find($task->input['backup_id']) : null;

        return in_array($task->kind, self::MANAGERS, true)
            && empty($task->input['drop'])
            && $user->canIn($task->database, DatabaseRole::Manager)
            && ($backup === null || $backup->database_id === $task->database_id || ($backup->database !== null && $user->canIn($backup->database, DatabaseRole::Manager)));
    }

    /** The file of a download: for who asked for it, while they can still read that data, and for admins. */
    public static function canDownload(User $user, Task $task): bool
    {
        return $task->kind === 'download' && $task->status === Task::COMPLETED
            && ($user->isAdmin() || ($task->user_id === $user->id && self::reads($user, $task)));
    }

    private static function reads(User $user, Task $task): bool
    {
        return $task->database !== null && $user->canIn($task->database, match (true) {
            isset($task->input['backup_id']) => DatabaseRole::Manager,
            (bool) ($task->input['anonymize'] ?? false) => DatabaseRole::Anonymized,
            default => DatabaseRole::Viewer,
        });
    }
}

<?php

namespace App\Tasks;

use App\Models\Mirror;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;

/**
 * Whose turn it is: one task at a time on each database, in the order they were asked for. The
 * others wait. Recordings and checkups only look: they wait for nobody, and nobody waits for them.
 */
class Turn
{
    /** They put new contents in a database. */
    private const array REPLACE = ['restore', 'import'];

    /** What a task has to wait for, or null when it can start. */
    public function blocking(Task $task): ?Task
    {
        if ($task->database_id === null || $task->isLight()) {
            return null;
        }

        return $this->sameDatabase($task) ?? $this->otherEnd($task);
    }

    private function sameDatabase(Task $task): ?Task
    {
        return Task::query()->where('database_id', $task->database_id)->whereNotIn('kind', Task::LIGHT)->whereKeyNot($task->id)
            ->where(fn (Builder $query) => $query->where('status', Task::RUNNING)
                ->orWhere(fn (Builder $earlier) => $earlier->due()->where('id', '<', $task->id)))
            ->orderByRaw("status = 'running' desc")->orderBy('id')->first();
    }

    /** A mirror never reads its source half-way through a restore; the restore waits for the mirror too. */
    private function otherEnd(Task $task): ?Task
    {
        $running = Task::query()->where('status', Task::RUNNING);

        return match (true) {
            $task->kind === 'mirror' => $running->whereIn('kind', self::REPLACE)
                ->whereIn('database_id', Mirror::query()->where('database_id', $task->database_id)->whereNotNull('source_id')->select('source_id'))->first(),
            in_array($task->kind, self::REPLACE, true) => $running->where('kind', 'mirror')
                ->whereIn('database_id', Mirror::query()->where('source_id', $task->database_id)->select('database_id'))->first(),
            default => null,
        };
    }
}

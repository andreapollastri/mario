<?php

namespace App\Copies;

use App\Models\Backup;
use App\Models\Database;
use App\Models\Task;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Whether each database could be brought back, in a word and a sentence: when its last good copy was
 * made, when the next one comes, and what went wrong.
 */
class Protection
{
    /** Copies of the database as it was; a file somebody uploaded is not one. */
    private const array KINDS = ['manual', 'scheduled'];

    /** state => label, badge, and the order in the list: what needs somebody comes first */
    private const array STATES = [
        'broken' => ['Does not restore', 'badge-danger', 0],
        'failing' => ['Last backup failed', 'badge-danger', 0],
        'none' => ['No backups', 'badge-danger', 1],
        'unsent' => ['Not sent yet', 'badge-warn', 1],
        'manual' => ['No schedule', 'badge-warn', 2],
        'paused' => ['Schedule paused', 'badge-warn', 2],
        'first' => ['First one coming', 'badge-muted', 3],
        'ok' => ['Protected', 'badge-ok', 4],
    ];

    /**
     * @return Collection<int, array{database: Database, state: string, label: string, badge: string, last: ?Backup, next: ?Carbon, problem: ?string, task: ?Task}>
     */
    public function all(): Collection
    {
        $databases = Database::query()->where('kind', Database::KIND_DATABASE)->with('plan.remote:id,name,provider,checked_at,check_error')->orderBy('name')->get(['id', 'name', 'size']);
        $copies = Backup::query()->whereIn('id', Backup::query()->whereIn('kind', self::KINDS)->whereNotNull('database_id')->where(fn ($query) => $query->whereNotNull('path')->orWhereNotNull('remote_path'))->groupBy('database_id')->selectRaw('MAX(id)'))->get()->keyBy('database_id');
        $tasks = Task::query()->whereIn('id', Task::query()->where('kind', 'backup')->whereNotNull('database_id')->whereIn('status', [Task::COMPLETED, Task::FAILED])->groupBy('database_id')->selectRaw('MAX(id)'))->get()->keyBy('database_id');

        return $databases->map(fn (Database $database): array => $this->state($database, $copies->get($database->id), $tasks->get($database->id)))
            ->sortBy(fn (array $row): array => [self::STATES[$row['state']][2], $row['database']->name])->values();
    }

    /** @return array{database: Database, state: string, label: string, badge: string, last: ?Backup, next: ?Carbon, problem: ?string, task: ?Task} */
    private function state(Database $database, ?Backup $last, ?Task $task): array
    {
        $plan = $database->plan;
        $failed = $task?->status === Task::FAILED ? $task : null;
        // The copy was made, and only its trip to the destination failed: it may have got there since.
        $made = $failed !== null && $last !== null && ($failed->output['backup_id'] ?? null) === $last->id;
        $failed = $made && $last->isRemote() ? null : $failed;
        $state = match (true) {
            $last?->verify_error !== null => 'broken',
            $failed !== null => $made ? 'unsent' : 'failing',
            $plan?->enabled === true => $last === null ? 'first' : 'ok',
            $last === null => 'none',
            default => $plan === null ? 'manual' : 'paused',
        };

        return [
            'database' => $database, 'state' => $state, 'label' => self::STATES[$state][0], 'badge' => self::STATES[$state][1],
            'last' => $last, 'next' => $plan?->next(), 'problem' => $last?->verify_error ?? $failed?->message, 'task' => $failed,
        ];
    }
}

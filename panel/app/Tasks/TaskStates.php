<?php

namespace App\Tasks;

use App\Models\Task;
use App\Support\Format;

/**
 * How a task is going, in the few plain facts that every page shows: a word for its state, one
 * sentence, and how far it is. Pages and scripts only write down what comes from here.
 */
class TaskStates
{
    /** @var array<string, int> workers of each queue */
    private array $workers = [];

    /** @var array<string, int> workers of each queue that are in the middle of something */
    private array $busy = [];

    public function __construct(private Turn $turn, private Workers $pool) {}

    /**
     * @return array{id: int, status: string, label: string, text: string, percent: ?int, progress: string, active: bool}
     */
    public function of(Task $task): array
    {
        return [
            'id' => $task->id,
            'status' => $task->status,
            'label' => $task->statusLabel(),
            'text' => $this->text($task),
            'percent' => $task->status === Task::RUNNING ? $task->percent() : null,
            'progress' => $task->status === Task::RUNNING ? $task->progressLabel() : '',
            'active' => $task->isActive(),
        ];
    }

    /** What it is doing, what it is waiting for, or how it went. */
    public function text(Task $task): string
    {
        return match ($task->status) {
            Task::PENDING => $this->waiting($task),
            Task::RUNNING => $task->cancel_requested_at !== null ? 'Stopping: what was half done is thrown away' : ($task->step ?? 'Starting'),
            default => $task->message ?? $task->statusLabel(),
        };
    }

    private function waiting(Task $task): string
    {
        if ($task->run_after?->isFuture()) {
            return 'Tries again at '.$task->run_after->timezone(config('app.timezone'))->format('H:i').': attempt '.$task->attempt.' of '.Tasks::ATTEMPTS;
        }

        $workers = $this->workers[$task->queue()] ??= $this->pool->inline() ? 1 : $this->pool->count($task->queue());
        if ($workers === 0) {
            return 'Waiting: no worker is running';
        }

        $before = $this->turn->blocking($task);
        if ($before !== null) {
            return 'Waiting for the '.lcfirst($before->kindLabel()).' of '.($before->database_name ?? $before->subject()).' to finish: one at a time on each database';
        }

        $busy = $this->busy[$task->queue()] ??= Task::query()->where('status', Task::RUNNING)
            ->when($task->isLight(), fn ($query) => $query->whereIn('kind', Task::LIGHT), fn ($query) => $query->whereNotIn('kind', Task::LIGHT))->count();

        return $busy >= $workers
            ? 'Waiting for a free worker: '.($workers === 1 ? 'the only one is busy' : "all {$workers} are busy")
            : 'Starts in a moment';
    }

    /** "2 workers, 1 busy, 3 tasks waiting" */
    public static function pool(int $workers, int $running, int $waiting): string
    {
        return Format::many($workers, 'worker').' · '.($running === 0 ? 'none busy' : $running.' busy').($waiting === 0 ? '' : ' · '.Format::many($waiting, 'task').' waiting');
    }
}

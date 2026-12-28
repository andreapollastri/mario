{{-- The state of a task: always a word, never colour alone. Needs $task. --}}
<span @class(['badge', 'badge-ok' => $task->status === 'completed', 'badge-err' => $task->status === 'failed', 'badge-muted' => in_array($task->status, ['pending', 'cancelled'], true)]) data-task-badge>
    @if ($task->status === 'running')<span class="spinner" aria-hidden="true"></span>@endif
    <span>{{ $task->statusLabel() }}</span>
</span>

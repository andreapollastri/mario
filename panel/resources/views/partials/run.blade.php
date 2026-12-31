{{-- One task that runs or waits, followed by data.js. Needs $task. --}}
@php($state = app(\App\Tasks\TaskStates::class)->of($task))
<article class="job" data-task="{{ $task->id }}" data-reload>
    <div class="job-head">
        <span class="job-what"><a href="{{ route('tasks.show', $task) }}">{{ $task->kindLabel() }}</a> <span class="job-subject">{{ $task->subject() }}</span></span>
        @include('partials.task-badge')
    </div>
    <p class="job-text" data-task-text>{{ $state['text'] }}</p>
    @if ($task->status === \App\Models\Task::RUNNING)
        <span @class(['progress', 'is-indeterminate' => $state['percent'] === null])><span class="progress-fill" data-task-fill style="width: {{ $state['percent'] ?? 35 }}%"></span></span>
        <p class="meter-caption"><span data-task-bytes>{{ $state['progress'] }}</span><span data-task-percent>{{ $state['percent'] === null ? '' : $state['percent'].'%' }}</span></p>
    @endif
</article>

{{-- A list of tasks. Needs $tasks; $byDay puts a line between the days. --}}
@use('App\Support\Format')
@php
    $states = app(\App\Tasks\TaskStates::class);
    $zone = config('app.timezone');
    $day = null;
@endphp
<div class="table-wrap">
<table class="tasks">
    <thead><tr><th>What</th><th>How it went</th><th class="hide-sm">Asked by</th><th class="hide-sm">{{ ($byDay ?? false) ? 'At' : 'When' }}</th><th class="hide-sm col-num">Took</th></tr></thead>
    <tbody>
    @foreach ($tasks as $task)
        @php
            $at = ($task->finished_at ?? $task->created_at)?->timezone($zone);
            $today = $at?->isToday() ? 'Today' : ($at?->isYesterday() ? 'Yesterday' : $at?->format('l, F j'));
        @endphp
        @if (($byDay ?? false) && $today !== $day)
            <tr class="day-row"><th colspan="5" scope="colgroup">{{ $day = $today }}</th></tr>
        @endif
        <tr @if ($task->isActive()) data-task="{{ $task->id }}" @endif>
            <td><a href="{{ route('tasks.show', $task) }}" class="cell-main">{{ $task->kindLabel() }}</a><span class="cell-sub">{{ $task->subject() }}</span></td>
            <td class="task-said">@include('partials.task-badge')<span class="cell-sub" data-task-text>{{ Str::limit($states->text($task), 160) }}</span></td>
            <td class="muted text-sm hide-sm">{{ $task->asker() }}</td>
            <td class="muted text-sm hide-sm nowrap" title="{{ $at?->format('M j, Y H:i:s') }}">{{ ($byDay ?? false) ? $at?->format('H:i') : $at?->diffForHumans() }}</td>
            <td class="muted text-sm hide-sm col-num">{{ $task->seconds() === null ? '—' : Format::duration($task->seconds()) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>

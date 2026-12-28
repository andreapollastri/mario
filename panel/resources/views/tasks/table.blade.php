{{-- A list of tasks. Needs $tasks. --}}
@use('App\Support\Format')
<div class="table-wrap">
<table>
    <thead><tr><th>What</th><th>Database</th><th>State</th><th class="hide-sm">When</th><th class="hide-sm col-num">Took</th></tr></thead>
    <tbody>
    @foreach ($tasks as $task)
        <tr @if ($task->isActive()) data-task="{{ $task->id }}" @endif>
            <td><a href="{{ route('tasks.show', $task) }}" class="cell-main">{{ $task->kindLabel() }}</a><span class="cell-sub">{{ $task->user->name ?? ($task->sync_id ? 'repeated' : 'on schedule') }}</span></td>
            <td class="text-sm">{{ $task->subject() }}</td>
            <td>@include('partials.task-badge')<span class="cell-sub" data-task-step>{{ Str::limit($task->isActive() ? ($task->step ?? '') : (string) $task->message, 120) }}</span></td>
            <td class="muted text-sm hide-sm" title="{{ $task->created_at?->timezone(config('app.timezone'))->format('M j, Y H:i:s') }}">{{ $task->created_at?->diffForHumans() }}</td>
            <td class="muted text-sm hide-sm col-num">{{ $task->seconds() === null ? '—' : Format::duration($task->seconds()) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>

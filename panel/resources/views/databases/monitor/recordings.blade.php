@extends('layouts.database-monitor')

@use('App\Monitor\Recorder')
@use('App\Support\Format')

@section('monitor')
@php $running = $recordings->first(fn ($recording) => $recording->finished_at === null && $recording->task?->isActive()); @endphp
@if ($running)
<section class="card" data-task="{{ $running->task_id }}" data-reload>
    <div class="card-head"><h2 data-task-step>{{ $running->task->step ?? 'Starting' }}</h2><span class="badge badge-danger">recording</span></div>
    <span class="progress is-indeterminate"><span class="progress-fill" style="width:35%"></span></span>
    <p class="card-sub" style="margin-top:.9rem">Use the application now: open the pages that are slow, do what its visitors do.</p>
    @if ($manages)<form method="POST" action="{{ route('tasks.cancel', $running->task_id) }}" class="inline-form">@csrf<button type="submit" class="btn">Stop and see what it found</button></form>@endif
</section>
@elseif ($manages)
<form method="POST" action="{{ route('recordings.store', $database) }}" class="card">
    @csrf
    <h2>Record its queries</h2>
    <p class="card-sub">For a few minutes Mario listens to every query of {{ $database->name }}, not only the slow ones, and then says what is wrong with them: N+1 queries, missing indexes, the same thing asked over and over, SQL injection, passwords in clear.</p>
    <div class="form-grid">
        <div class="field"><label for="seconds">For</label><select id="seconds" name="seconds">@foreach (Recorder::SECONDS as $value => $label)<option value="{{ $value }}" @selected((int) old('seconds', 60) === $value)>{{ $label }}</option>@endforeach</select>@error('seconds')<p class="field-error">{{ $message }}</p>@enderror</div>
        <div class="field"><span class="field-label">Applications that keep connections open</span><label class="check"><input type="checkbox" name="reconnect" value="1" @checked(old('reconnect'))><span>Close the idle ones first <small>Octane, queue workers and pools are heard only from their next connection.</small></span></label></div>
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Record</button><span class="muted text-sm">It slows MariaDB down a little while it lasts.</span></div>
</form>
@endif

<section class="card card-flush">
    <div class="card-head"><h2>Recordings <span class="count">{{ $recordings->whereNotNull('finished_at')->count() }}</span></h2>@if ($manages)<a href="{{ route('databases.limits', $database) }}" class="btn btn-sm btn-ghost">{{ $database->record_every_hours ? 'One every '.Format::many($database->record_every_hours, 'hour') : 'Record by itself' }}</a>@endif</div>
    @if ($recordings->whereNotNull('finished_at')->isEmpty())
        <div class="empty"><p>None yet.</p></div>
    @else
    <div class="table-wrap"><table>
        <thead><tr><th>When</th><th>Problems</th><th class="col-num">Queries</th><th class="col-num hide-sm">Requests</th><th class="col-num hide-sm">Time in MariaDB</th><th class="col-actions"><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
        @foreach ($recordings->whereNotNull('finished_at') as $recording)
            @php $levels = array_count_values(array_column($recording->findings ?? [], 'level')); @endphp
            <tr>
                <td><a href="{{ route('recordings.show', [$database, $recording]) }}" class="cell-main">{{ $recording->started_at?->timezone(config('app.timezone'))->format('M j, H:i') }}</a><span class="cell-sub">{{ Format::duration($recording->seconds) }}, {{ $recording->scheduled ? 'by itself' : 'by '.($recording->user->name ?? 'a deleted user') }}</span></td>
                <td>@forelse (['error' => 'badge-danger', 'warning' => 'badge-warn', 'info' => 'badge-muted'] as $level => $class) @isset($levels[$level])<span class="badge {{ $class }}">{{ $levels[$level] }}</span>@endisset @empty @endforelse @if ($levels === [])<span class="muted text-sm">{{ $recording->statements === 0 ? 'nothing came in' : 'none' }}</span>@endif</td>
                <td class="col-num">{{ number_format($recording->statements) }}</td>
                <td class="col-num hide-sm">{{ number_format($recording->requests) }}</td>
                <td class="col-num hide-sm">{{ Format::ms($recording->total_ms) }}</td>
                <td class="col-actions">@if ($manages)<form method="POST" action="{{ route('recordings.destroy', [$database, $recording]) }}" class="inline-form">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost">Delete</button></form>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</section>
@endsection

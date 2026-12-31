@extends('layouts.backups', ['section' => 'overview'])

@use('App\Support\Format')
@use('App\Support\RuleSchedule')

@section('sub', 'Which databases could be brought back today, and which could not.')

@section('backups')
@php
    $zone = config('app.timezone');
    $safe = $rows->whereIn('state', ['ok', 'first'])->count();
    $wrong = $rows->whereIn('state', ['broken', 'failing', 'none'])->count();
    $last = $rows->pluck('last')->filter()->max('created_at');
    $next = $rows->pluck('next')->filter()->min();
@endphp
@include('partials.running')

@if ($rows->isEmpty())
    <section class="card empty">
        <h3>No databases to back up</h3>
        <p>Create a database, or import one from another server. Mirrors keep a history of their own.</p>
        <a class="btn btn-primary" href="{{ route('databases.create') }}">New database</a>
        <a class="btn" href="{{ route('transfers.create') }}">Import a database</a>
    </section>
@else
<div class="stat-tiles">
    <div class="stat-tile"><span>On a schedule</span><strong>{{ $safe }} of {{ $rows->count() }}</strong><small>{{ $safe === $rows->count() ? 'every database' : ($wrong > 0 ? Format::many($wrong, 'database needs', 'databases need').' you' : 'the others by hand') }}</small></div>
    <div class="stat-tile"><span>Last copy</span><strong>{{ $last?->diffForHumans(short: true) ?? 'none yet' }}</strong><small>{{ $last?->timezone($zone)->format('M j, H:i') ?? 'the first one makes the difference' }}</small></div>
    <div class="stat-tile"><span>Next one</span><strong>{{ $next?->timezone($zone)->format('H:i') ?? '—' }}</strong><small>{{ $next ? $next->diffForHumans() : 'nothing is scheduled' }}</small></div>
    <a class="stat-tile" href="{{ route('backups.history') }}"><span>On this server</span><strong>{{ Format::bytes($used) }}</strong><small>{{ Format::many($copies, 'copy', 'copies') }} in all</small></a>
</div>

<section class="card card-flush" id="schedules">
    <div class="card-head">
        <h2>Databases</h2>
        @if ($rows->count() > 5)<input type="search" class="input-sm" data-filter-list="#protection" placeholder="Find a database" aria-label="Find a database">@endif
    </div>
    <ul class="protection" id="protection">
        @foreach ($rows as $row)
            @php($plan = $row['database']->plan)
            <li class="protection-row" data-filter-value="{{ $row['database']->name }}">
                <div class="protection-name">
                    <a href="{{ route('databases.backups', $row['database']) }}">{{ $row['database']->name }}</a>
                    <span class="badge {{ $row['badge'] }}">{{ $row['label'] }}</span>
                </div>
                <div>
                    @if ($row['last'])
                        <span>Last copy <a href="{{ route('backups.show', $row['last']) }}" title="{{ $row['last']->created_at?->timezone($zone)->format('M j, Y H:i') }}">{{ $row['last']->created_at?->diffForHumans() }}</a></span>
                        <small>{{ Format::bytes($row['last']->size) }}{{ $row['last']->isRemote() ? ', also at '.($row['last']->remote->name ?? 'its destination') : ', on this server only' }}</small>
                    @else
                        <span>Never copied</span><small>If it is lost, it is gone</small>
                    @endif
                </div>
                <div>
                    @if ($plan?->enabled)
                        <span>{{ ucfirst(implode(', ', array_map(RuleSchedule::describe(...), $plan->rules))) }}</span>
                        <small>{{ $row['next'] ? 'Next '.$row['next']->diffForHumans() : '' }}{{ $plan->remote ? ' · to '.$plan->remote->name : '' }}</small>
                    @else
                        <span class="muted">By hand only</span>
                    @endif
                </div>
                <div class="actions">
                    <form method="POST" action="{{ route('backups.store', $row['database']) }}" class="inline-form">@csrf @if ($plan?->connection_id)<input type="hidden" name="connection_id" value="{{ $plan->connection_id }}">@endif<button type="submit" class="btn btn-sm">Back up now</button></form>
                    <a class="btn btn-sm {{ $plan ? '' : 'btn-primary' }}" href="{{ route('databases.backups', $row['database']) }}#schedule">{{ $plan ? 'Schedule' : 'Set a schedule' }}</a>
                </div>
                @if ($row['problem'])
                    <p class="protection-problem">{{ $row['problem'] }} @if ($row['task'])<a href="{{ route('tasks.show', $row['task']) }}">Details</a>@endif</p>
                @endif
            </li>
        @endforeach
    </ul>
</section>
@endif

@include('partials.how', ['title' => 'How backups work', 'steps' => [
    'A copy is made' => 'Mario writes the whole database, with its views and routines, in one compressed file. Applications keep working meanwhile.',
    'It is tried, if you want' => 'With the restore test on, the copy is loaded in a temporary database and its rows are counted. A copy that does not restore says so.',
    'It leaves the server' => 'With a destination, the file also goes to an S3 bucket or an SFTP server: it is still there if this server is not.',
    'It goes when its time is up' => 'Each frequency keeps its copies for as long as you say. The last scheduled copy of a database never expires.',
    'You take it back' => 'Restore everything, or only some tables, over the database or in a new one. What was there is copied first.',
], 'note' => 'What fails on a schedule is tried again after 10 and after 30 minutes, then you are told.'])
@endsection

@extends('layouts.app')

@use('App\Support\Format')
@use('App\Support\RuleSchedule')

@section('title', 'Backups — '.config('app.name'))
@section('crumbs')<span>Backups</span>@endsection

@section('content')
@include('partials.copy-nav')
@php
    $scheduled = $databases->filter(fn ($db) => $db->plan?->enabled);
    $zone = config('app.timezone');
    $usage = $scheduled->countBy(fn ($db) => $db->plan->connection_id ?? 0);
@endphp
<div class="page-head">
    <div>
        <h1 class="page-title">Backups</h1>
        <p class="page-sub">Choose a database, set the backup frequency and select a storage destination.</p>
    </div>
    <div class="page-actions">
        <a class="btn" href="#history">Backup history</a>
        <a class="btn btn-primary" href="#destinations">S3 &amp; SFTP destinations</a>
    </div>
</div>

<section class="card backup-section" id="schedules">
    <div class="card-head">
        <h2>Automatic backups <span class="count">{{ $scheduled->count() }} of {{ $databases->count() }} enabled</span></h2>
        @if ($databases->count() > 5)
            <input type="search" class="input-sm" data-filter-list="#schedule-list" placeholder="Find a database" aria-label="Find a database">
        @endif
    </div>
    @if ($databases->isEmpty())
        <div class="empty">
            <h3>No databases to schedule</h3>
            <p>Create a database or import one from another server. Mirrors keep copies on their own schedule.</p>
            <a class="btn btn-primary" href="{{ route('databases.create') }}">New database</a>
            <a class="btn" href="{{ route('transfers.create') }}">Import database</a>
        </div>
    @else
        <div id="schedule-list" class="schedule-list">
            @foreach ($databases as $db)
                @php
                    $plan = $db->plan;
                    $remote = $plan?->remote;
                @endphp
                <a class="schedule-item fact-link" href="{{ route('databases.backups', $db) }}#schedule" data-filter-value="{{ $db->name }}">
                    <span><strong>{{ $db->name }}</strong>
                        @if ($plan?->enabled)
                            <small>Next {{ $plan->next()?->timezone($zone)->format('M j, H:i') }} {{ $zone }}</small>
                        @endif
                    </span>
                    @if ($plan?->enabled)
                        <span>@foreach ($plan->rules as $rule)<span class="schedule-time">{{ ucfirst(RuleSchedule::describe($rule)) }}</span>@endforeach</span>
                        <span>{{ $remote?->name ?? 'This server only' }}
                            @if ($remote)
                                <small>{{ $remote->providerLabel() }}{{ $plan->keep_local ? ' + local' : '' }}</small>
                                @if ($remote->reachable() === false)<span class="badge badge-danger">Check failed</span>@endif
                            @endif
                        </span>
                    @else
                        <span><span class="badge badge-warn">{{ $plan ? 'Paused' : 'No schedule' }}</span></span>
                        <span class="muted text-sm">Manual backups only</span>
                    @endif
                    <span class="btn btn-sm">{{ $plan ? 'Edit schedule' : 'Set schedule' }}</span>
                </a>
            @endforeach
            <p class="muted text-sm">No matching databases.</p>
        </div>
    @endif
</section>

<section class="card backup-section" id="destinations">
    <div class="card-head">
        <h2>Backup destinations</h2>
        @include('backups.add-destination')
    </div>
    <p class="card-sub">Add and check a destination, then select it in a <a href="#schedules">database schedule</a>. S3 includes compatible providers such as Johnny, Cloudflare R2 and MinIO.</p>
    @foreach ($destinations as $destination)
        <a class="fact-row fact-link" href="{{ route('connections.show', $destination) }}">
            <span><strong>{{ $destination->name }}</strong><small>{{ $destination->providerLabel() }} · {{ Format::many($usage->get($destination->id, 0), 'active schedule') }}</small></span>
            @if ($destination->reachable() === null)
                <span class="badge badge-muted">Not checked</span>
            @elseif ($destination->reachable())
                <span class="badge badge-ok">Check passed</span>
            @else
                <span class="badge badge-danger">Check failed</span>
            @endif
        </a>
    @endforeach
    <div class="fact-row"><span><strong>This server</strong><small>{{ $root }}</small></span><span class="muted text-sm">{{ Format::bytes($used) }} used</span></div>
</section>

<section class="card card-flush backup-section" id="history">
    <div class="card-head">
        <h2>Backup history <span class="count">{{ $backups->total() }}</span></h2>
        @if ($names->count() > 1 || $name)
            <form method="GET" action="{{ route('backups.index') }}#history" class="inline-form">
                <select name="database" class="input-sm" aria-label="Filter backup history by database" data-submit-on-change>
                    <option value="">Every database</option>
                    @foreach ($names as $option)<option value="{{ $option }}" @selected($option === $name)>{{ $option }}</option>@endforeach
                </select>
                <noscript><button class="btn btn-sm">Show</button></noscript>
            </form>
        @endif
    </div>
    @if ($backups->isEmpty())
        <div class="empty"><h3>No backups yet</h3><p>Open a <a href="#schedules">database</a> to schedule backups or choose Back up now for a single copy.</p></div>
    @else
        @include('databases.partials.copies', ['showDatabase' => true])
    @endif
</section>
@endsection

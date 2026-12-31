@extends('layouts.app')

@section('title', 'Transfers — '.config('app.name'))
@section('crumbs')<span>Transfers</span>@endsection

@section('content')
@include('partials.copy-nav')
<div class="page-head">
    <div>
        <h1 class="page-title">Transfers</h1>
        <p class="page-sub">Copy a database between servers once or at regular intervals. For files on S3 or SFTP, <a href="{{ route('backups.index') }}">schedule a backup</a>.</p>
    </div>
    <div class="page-actions">
        <a href="{{ route('connections.create', ['provider' => 'mariadb']) }}" class="btn{{ $servers === [] ? ' btn-primary' : '' }}">Add database server</a>
    </div>
</div>

@if ($servers === [])
    <section class="card">
        <h2>Connect a MariaDB or MySQL server first</h2>
        <p class="text-sm">Add the server and check the connection. You can then import from it, export to it or create a read-only mirror.</p>
    </section>
@else
    <section class="card transfer-choices" aria-label="New transfer">
        <a href="{{ route('transfers.create') }}">
            <strong><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5"/></svg>Import</strong>
            <span>Copy a remote database to this server.</span>
        </a>
        <a href="{{ route('transfers.create', ['direction' => 'export']) }}">
            <strong><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V3m-5 5 5-5 5 5M4 15v5h16v-5"/></svg>Export</strong>
            <span>Copy a local database to another server.</span>
        </a>
        <a href="{{ route('mirrors.create') }}">
            <strong><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 10a8 8 0 0 1 14-4l2 3m0-5v5h-5m5 5a8 8 0 0 1-14 4l-2-3m0 5v-5h5"/></svg>Mirror</strong>
            <span>Refresh a read-only local copy and keep its history.</span>
        </a>
    </section>
@endif

<section class="card" id="syncs">
    <div class="card-head"><h2>Recurring transfers <span class="count">{{ $syncs->count() }}</span></h2></div>
    @forelse ($syncs as $sync)
        @php
            $last = $sync->tasks->first();
            $here = $sync->database->name ?? 'Deleted database';
            $there = $sync->remote_database.' on '.($sync->remote->name ?? 'deleted connection');
            $import = $sync->direction === 'import';
            $target = $import ? $here : $there;
        @endphp
        <article class="sync-row">
            <div class="sync-heading">
                <div>
                    <h3>{{ $import ? $there : $here }} → {{ $target }}</h3>
                    <p class="text-sm muted">{{ $import ? 'Import' : 'Export' }}{{ $sync->anonymize ? ' · anonymized' : '' }} · {{ $sync->intervalLabel() }}</p>
                </div>
                @if ($sync->enabled)
                    <span class="badge badge-ok">Active</span>
                @else
                    <span class="badge badge-warn">Paused</span>
                @endif
            </div>
            <div class="sync-info">
                <span>Last run
                    @if ($last)
                        <a href="{{ route('tasks.show', $last) }}">@include('partials.task-badge', ['task' => $last]) {{ $last->created_at?->diffForHumans() }}</a>
                    @else — @endif
                </span>
                @if ($sync->enabled)
                    <span>Next run <strong>{{ $sync->next_run_at?->timezone(config('app.timezone'))->format('M j, H:i T') ?? 'Pending' }}</strong></span>
                @endif
                @if ($sync->remote)<a href="{{ route('connections.show', $sync->remote) }}">Connection details</a>@endif
            </div>
            <div class="page-actions">
                <form method="POST" action="{{ route('syncs.run', $sync) }}">@csrf<button type="submit" class="btn btn-sm">Run now</button></form>
                <form method="POST" action="{{ route('syncs.update', $sync) }}">@csrf @method('PUT')
                    <input type="hidden" name="enabled" value="{{ $sync->enabled ? 0 : 1 }}">
                    <button type="submit" class="btn btn-sm">{{ $sync->enabled ? 'Pause' : 'Resume' }}</button>
                </form>
                <button type="button" class="btn btn-sm" data-toggle="#frequency-{{ $sync->id }}" aria-expanded="false">Edit frequency</button>
                <form method="POST" action="{{ route('syncs.destroy', $sync) }}" data-confirm="Future transfers to {{ $target }} will stop. Both databases and their data will remain." data-confirm-title="Remove this schedule?" data-confirm-label="Remove schedule" data-confirm-danger>
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-ghost">Remove schedule</button>
                </form>
            </div>
            <form method="POST" action="{{ route('syncs.update', $sync) }}" id="frequency-{{ $sync->id }}" class="form-actions" hidden>
                @csrf @method('PUT')
                @include('partials.interval-fields', ['minutes' => $sync->interval_minutes, 'useSavedInterval' => true])
                <button type="submit" class="btn btn-sm btn-primary">Save frequency</button>
                <span class="muted text-sm">Changing the interval resets the next run time.</span>
            </form>
        </article>
    @empty
        <p class="text-sm muted">Select “Repeat this transfer” when importing or exporting to set an interval. Manage the schedule here.</p>
    @endforelse
</section>

<section class="card card-flush" id="runs">
    <div class="card-head">
        <h2>Recent transfers</h2>
        <span class="actions">
            <a class="btn btn-sm" href="{{ route('tasks.index', ['kind' => 'import']) }}">All imports</a>
            <a class="btn btn-sm" href="{{ route('tasks.index', ['kind' => 'export']) }}">All exports</a>
        </span>
    </div>
    @if ($tasks->isEmpty())<div class="empty"><p>Progress and results will appear here after the first transfer.</p></div>
    @else @include('tasks.table') @endif
</section>
@endsection

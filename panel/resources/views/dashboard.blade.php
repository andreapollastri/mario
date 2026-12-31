@extends('layouts.app')

@use('App\Metrics\DatabaseMetrics')
@use('App\Support\Format')
@use('App\Support\SvgChart')

@section('title', 'Dashboard — '.config('app.name'))

@section('crumbs')<span>Dashboard</span>@endsection

@section('content')
@php($isAdmin = auth()->user()->isAdmin())
<div class="page-head">
    <h1 class="page-title">Dashboard</h1>
    @if ($isAdmin)
        <div class="page-actions"><a href="{{ route('databases.create') }}" class="btn btn-primary">New database</a></div>
    @endif
</div>

@foreach ($frozen as $mirror)
    <div class="flash flash-err" role="alert"><span><a href="{{ route('databases.mirror', $mirror->database) }}">{{ $mirror->database->name }}</a> is frozen: {{ $mirror->frozen_reason }}</span></div>
@endforeach

<section class="overview">
    <div class="overview-main">
        <p class="hero-label">{{ $isAdmin ? 'Data in your databases' : 'Data you can reach' }}</p>
        <p class="hero-figure">{{ Format::bytes($totalSize) }}</p>
        @if ($disk)
            <span @class(['meter', 'is-warn' => $disk['used_percent'] >= 80 && $disk['used_percent'] < 90, 'is-danger' => $disk['used_percent'] >= 90])><span class="meter-fill" style="width: {{ min(100, max(1, $disk['used_percent'])) }}%"></span></span>
            <p class="meter-caption"><span>Disk: <strong>{{ Format::bytes($disk['free']) }}</strong> free of {{ Format::bytes($disk['total']) }}</span><span>Backups here: {{ Format::bytes($disk['backups']) }}</span></p>
        @else
            <p class="muted text-sm">{{ $databases->count() }} {{ Str::plural('database', $databases->count()) }}</p>
        @endif
    </div>
    <div class="overview-side">
        <a href="{{ route('databases.index') }}" class="figure"><span class="figure-label">Databases</span><span class="figure-value">{{ $databases->count() }}</span><span class="figure-sub">{{ number_format($databases->sum('tables_count')) }} tables</span></a>
        @if ($isAdmin)
            <a href="{{ route('db-users.index') }}" class="figure"><span class="figure-label">Database users</span><span class="figure-value">{{ $dbUsers }}</span><span class="figure-sub">accounts of MariaDB</span></a>
        @else
            <span class="figure"><span class="figure-label">Rows</span><span class="figure-value">{{ Format::count((int) $databases->sum('rows_count')) }}</span><span class="figure-sub">about</span></span>
        @endif
        @php($worst = $isAdmin ? route('monitor.problems') : null)
        <{{ $worst ? 'a href='.$worst : 'span' }} class="figure"><span class="figure-label">To look at</span><span class="figure-value">{{ $problems }}</span><span class="figure-sub">{{ Str::plural('problem', $problems) }} found</span></{{ $worst ? 'a' : 'span' }}>
        <span class="figure"><span class="figure-label">Connections</span><span class="figure-value">{{ $status['connections'] }}</span><span class="figure-sub">of {{ number_format($status['max_connections']) }}</span></span>
    </div>
</section>

@if ($isAdmin || $databases->isNotEmpty())
@php($time = DatabaseMetrics::clock($range))
@php($over = $metrics['label'])
@include('partials.ranges', ['to' => fn (string $key): string => route('dashboard', ['range' => $key])])

<div class="grid-2">
    @if ($serverMetrics !== null)
    <section class="card">
        <div class="card-head"><h2>Queries</h2><span class="muted text-sm">{{ Format::count($serverMetrics['totals']['queries']) }} in {{ $over }}, {{ Format::count($serverMetrics['totals']['slow']) }} slow</span></div>
        {!! SvgChart::bars($serverMetrics['points'], ['queries' => 'queries'], $time, 'Queries over '.$over) !!}
    </section>
    <section class="card">
        <div class="card-head"><h2>Processor and memory</h2><div class="chart-legend"><span><i class="chart-cpu"></i> processor</span><span><i class="chart-memory"></i> memory</span></div></div>
        {!! SvgChart::lines($serverMetrics['points'], ['cpu' => 'processor', 'memory' => 'memory'], fn ($value) => round((float) $value).'%', $time, 'Processor and memory in use over '.$over, 100) !!}
    </section>
    @endif
    <section class="card">
        <div class="card-head"><h2>Activity</h2><div class="chart-legend"><span><i class="chart-reads"></i> {{ Format::count($metrics['totals']['reads']) }} rows read</span><span><i class="chart-writes"></i> {{ Format::count($metrics['totals']['writes']) }} changed</span></div></div>
        {!! SvgChart::bars($metrics['points'], ['writes' => 'changed', 'reads' => 'read'], $time, 'Rows read and changed over '.$over) !!}
    </section>
    <section class="card">
        <div class="card-head"><h2>Busiest databases</h2><div class="chart-legend"><span><i class="chart-reads"></i> rows read</span><span><i class="chart-writes"></i> changed</span></div></div>
        @if ($busiest === [])
            <div class="empty"><p>Nothing in this period.</p></div>
        @else
            @php($most = max(array_map(array_sum(...), $busiest)))
            <div class="rank">
                @foreach ($busiest as $name => $rows)
                    <div class="rank-row" title="{{ number_format($rows['reads']) }} read, {{ number_format($rows['writes']) }} changed">
                        <span class="rank-name"><a href="{{ route('databases.show', [$name, 'range' => $range]) }}">{{ $name }}</a></span>
                        <span class="rank-bar rank-bar-split">@foreach (['reads', 'writes'] as $kind)@if ($rows[$kind] > 0)<span class="chart-{{ $kind }}" style="width: {{ $rows[$kind] / $most * 100 }}%"></span>@endif @endforeach</span>
                        <span class="rank-value">{{ Format::count(array_sum($rows)) }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
    <section class="card">
        <div class="card-head"><h2>Data</h2><span class="muted text-sm">{{ Format::growth($metrics['growth']) }} in {{ $over }}</span></div>
        {!! SvgChart::size($metrics['points'], 'bytes', $time, 'Size of the databases over '.$over) !!}
    </section>
    <section class="card">
        @php($connected = $serverMetrics['points'] ?? $metrics['points'])
        @php($peak = max([null, ...array_column($connected, 'connections')]))
        <div class="card-head"><h2>Connections</h2>@if ($peak !== null)<span class="muted text-sm">at most {{ number_format($peak) }}</span>@endif</div>
        {!! SvgChart::area($connected, 'connections', fn ($value) => number_format((float) $value), $time, 'Connections over '.$over) !!}
    </section>
</div>
@endif

<div class="grid-2">
    <section class="card">
        <div class="card-head"><h2>Largest databases</h2><a href="{{ route('databases.index') }}" class="btn btn-sm btn-ghost">All</a></div>
        @if ($databases->isEmpty())
            <div class="empty"><p>{{ $isAdmin ? 'No databases yet.' : 'No database is assigned to you yet: ask an admin.' }}</p>@if ($isAdmin)<a href="{{ route('databases.create') }}" class="btn btn-primary">Create the first one</a>@endif</div>
        @else
            @php($most = max(1, (int) $databases->max('size')))
            <div class="rank">
                @foreach ($databases->take(7) as $database)
                    <div class="rank-row">
                        <span class="rank-name"><a href="{{ route('databases.show', $database) }}">{{ $database->name }}</a></span>
                        <span class="rank-bar"><span style="width: {{ max(1, (int) $database->size / $most * 100) }}%"></span></span>
                        <span class="rank-value">{{ Format::bytes((int) $database->size) }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <section class="card">
        <div class="card-head"><h2>Backups</h2>@if ($isAdmin)<a href="{{ route('backups.index') }}" class="btn btn-sm">Manage schedules</a>@endif</div>
        @php($watched = $databases->filter(fn ($database) => ! $database->isMirror()))
        @if ($watched->isEmpty())
            <div class="empty"><p>The state of the backups shows here.</p></div>
        @else
            <div class="rank">
                @foreach ($watched->sortBy(fn ($database) => $lastBackups[$database->id] ?? '')->take(7) as $database)
                    @php($last = isset($lastBackups[$database->id]) ? \Illuminate\Support\Carbon::parse($lastBackups[$database->id]) : null)
                    <div class="rank-row rank-row-2">
                        <span class="rank-name"><a href="{{ route('databases.show', $database) }}">{{ $database->name }}</a></span>
                        <span class="rank-value">
                            @if ($last === null)
                                <span class="badge badge-warn">never copied</span>
                            @elseif ($last->lt(now()->subDays(2)))
                                <span class="badge badge-warn">{{ $last->diffForHumans() }}</span>
                            @else
                                <span class="badge badge-ok">{{ $last->diffForHumans() }}</span>
                            @endif
                            @if (auth()->user()->canIn($database, \App\Access\DatabaseRole::Manager))
                                <a class="text-xs" href="{{ route('databases.backups', $database) }}#schedule">{{ $database->plan?->enabled ? 'Schedule' : 'Set schedule' }}</a>
                            @elseif (! $database->plan?->enabled)
                                <span class="muted text-xs">no schedule</span>
                            @endif
                        </span>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</div>

<section class="card card-flush">
    <div class="card-head"><h2>Recent activity</h2><a href="{{ route('tasks.index') }}" class="btn btn-sm btn-ghost">All</a></div>
    @if ($tasks->isEmpty())
        <div class="empty"><p>Backups, restores, mirrors and transfers show here.</p></div>
    @else
        @include('tasks.table')
    @endif
</section>

@if ($isAdmin)
<section class="card">
    <div class="card-head"><h2>MariaDB {{ $status['version'] }}</h2>@if ($update && ($update['available'] ?? null))<a href="{{ route('updates.show') }}" class="btn btn-sm">Mario {{ $update['available'] }} is available</a>@endif</div>
    <div class="stat-tiles" style="margin-bottom:0">
        <div class="stat-tile"><span>Up for</span><strong>{{ Format::duration($status['uptime']) }}</strong></div>
        <div class="stat-tile"><span>Queries a second</span><strong>{{ number_format($status['queries'] / max(1, $status['uptime']), 1) }}</strong><small>{{ number_format($status['slow_queries']) }} slow since it started</small></div>
        <div class="stat-tile"><span>Memory for data</span><strong>{{ Format::bytes($status['buffer_pool']) }}</strong><small>{{ $status['buffer_pool_hit'] === null ? '' : $status['buffer_pool_hit'].'% of the reads come from it' }}</small></div>
        <div class="stat-tile"><span>Encrypted connections</span><strong>{{ $status['tls'] ? 'On' : 'Off' }}</strong><small>{{ $status['tls'] ? \App\Access\DbUsers::host() : 'no certificate' }}</small></div>
    </div>
</section>
@endif
@endsection

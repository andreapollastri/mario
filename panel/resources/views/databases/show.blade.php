@extends('layouts.database', ['tab' => 'overview'])

@use('App\Access\DatabaseRole')
@use('App\Metrics\DatabaseMetrics')
@use('App\Support\Format')
@use('App\Support\SvgChart')
@use('Illuminate\Support\Carbon')

@php
    $time = DatabaseMetrics::clock($range);
    $points = $metrics['points'];
    $peak = max([null, ...array_column($points, 'connections')]);
    $percent = $database->limitPercent();
    $last = $lastBackup === null ? null : Carbon::parse($lastBackup);
@endphp

@section('actions')
    @if ($role->atLeast(DatabaseRole::Manager) && ! $database->isMirror())
        <a class="btn" href="{{ route('databases.backups', $database) }}#schedule">Backup schedule</a>
    @endif
    @if ($browser->owns())<button type="button" class="btn" data-dialog-open="#import">Import</button>@endif
    @include('databases.partials.export-menu')
@endsection

@section('database')
@include('partials.running')

<section class="overview">
    <div class="overview-main">
        <p class="hero-label">Size</p>
        <p class="hero-figure">{{ Format::bytes((int) $database->size) }}@if ($database->size_limit) <small>of {{ Format::bytes($database->size_limit) }}</small>@endif</p>
        @if ($percent !== null)
            <span @class(['meter', 'is-warn' => $percent >= 80 && $percent < 100, 'is-danger' => $percent >= 100])><span class="meter-fill" style="width: {{ min(100, max(1, $percent)) }}%"></span></span>
        @endif
        <p class="meter-caption">
            <span>{{ $percent !== null ? Format::percent($percent).' of its limit' : 'No size limit' }}</span>
            @if ($role->atLeast(DatabaseRole::Manager) && ! $database->isMirror())
                <span><a href="{{ route('databases.backups', $database) }}">Last backup</a>: @if ($last === null)<span class="badge badge-warn">never</span>@elseif ($last->lt(now()->subDays(2)))<span class="badge badge-warn">{{ $last->diffForHumans() }}</span>@else<strong>{{ $last->diffForHumans() }}</strong>@endif</span>
            @endif
        </p>
    </div>
    <div class="overview-side">
        <a href="{{ route('tables.index', $database) }}" class="figure"><span class="figure-label">Tables</span><span class="figure-value">{{ number_format((int) $database->tables_count) }}</span><span class="figure-sub">see their rows</span></a>
        <span class="figure"><span class="figure-label">Rows</span><span class="figure-value">{{ Format::count((int) $database->rows_count) }}</span><span class="figure-sub">about</span></span>
        @php($live = $role->atLeast(DatabaseRole::Manager) ? route('databases.live', $database) : null)
        <{{ $live ? 'a href='.$live : 'span' }} class="figure"><span class="figure-label">Connections</span><span class="figure-value">{{ number_format($connections) }}</span><span class="figure-sub">right now</span></{{ $live ? 'a' : 'span' }}>
        @if ($openProblems !== null)
            <a href="{{ route('monitor.database', $database) }}" class="figure"><span class="figure-label">To look at</span><span class="figure-value">{{ number_format($openProblems) }}</span><span class="figure-sub">{{ Str::plural('problem', $openProblems) }} found</span></a>
        @else
            <a href="{{ route('databases.connect', $database) }}" class="figure"><span class="figure-label">Open to</span><span class="figure-value figure-text">{{ $database->accessLabel() }}</span><span class="figure-sub">how to connect</span></a>
        @endif
    </div>
</section>

@include('partials.ranges', ['to' => fn (string $key): string => route('databases.show', [$database, 'range' => $key])])

<div class="grid-2">
    <section class="card">
        <div class="card-head"><h2>Activity</h2><div class="chart-legend"><span><i class="chart-reads"></i> {{ Format::count($metrics['totals']['reads']) }} rows read</span><span><i class="chart-writes"></i> {{ Format::count($metrics['totals']['writes']) }} changed</span></div></div>
        {!! SvgChart::bars($points, ['writes' => 'changed', 'reads' => 'read'], $time, 'Rows read and changed in '.$database->name.' over '.$metrics['label']) !!}
    </section>
    <section class="card">
        <div class="card-head"><h2>Size</h2><span class="muted text-sm">{{ Format::growth($metrics['growth']) }} in {{ $metrics['label'] }}</span></div>
        {!! SvgChart::size($points, 'bytes', $time, 'Size of '.$database->name.' over '.$metrics['label']) !!}
    </section>
    <section class="card">
        <div class="card-head"><h2>Connections</h2>@if ($peak !== null)<span class="muted text-sm">at most {{ number_format($peak) }}</span>@endif</div>
        {!! SvgChart::area($points, 'connections', fn ($value) => number_format((float) $value), $time, 'Connections to '.$database->name.' over '.$metrics['label']) !!}
    </section>
    <section class="card">
        <div class="card-head"><h2>Largest tables</h2><a href="{{ route('tables.index', $database) }}" class="btn btn-sm btn-ghost">All</a></div>
        @if ($largest === [])
            <div class="empty"><p>No tables yet.</p>@if ($browser->owns())<button type="button" class="btn" data-dialog-open="#import">Import a dump</button>@endif</div>
        @else
            @php($most = max(1, max(array_column($largest, 'size'))))
            <div class="rank">@foreach ($largest as $name => $table)<div class="rank-row"><span class="rank-name mono"><a href="{{ route('tables.show', [$database, $name]) }}">{{ $name }}</a></span><span class="rank-bar"><span style="width: {{ max(1, $table['size'] / $most * 100) }}%"></span></span><span class="rank-value">{{ Format::bytes($table['size']) }}</span></div>@endforeach</div>
        @endif
    </section>
    @if ($slow !== null)
    <section class="card">
        <div class="card-head"><h2>Where the time goes</h2><a href="{{ route('databases.slow', $database) }}" class="btn btn-sm btn-ghost">Slow queries</a></div>
        @forelse ($slow as $query)
            <a class="problem-line" href="{{ route('databases.slow.show', [$database, $query['digest']]) }}"><span class="mono text-sm">{{ Str::limit($query['shape'], 90) }}</span><small>{{ Format::ms($query['total_ms']) }}, {{ Format::many($query['calls'], 'time') }} in 7 days</small></a>
        @empty
            <div class="empty"><p>No slow queries in seven days.</p></div>
        @endforelse
    </section>
    <section class="card">
        <div class="card-head"><h2>To look at</h2><a href="{{ route('monitor.database', $database) }}" class="btn btn-sm btn-ghost">All</a></div>
        @forelse ($problems as $problem)
            <a class="problem-line is-{{ $problem->level }}" href="{{ route('monitor.database', $database) }}"><span>{{ $problem->title }}</span><small>{{ $problem->last_at->diffForHumans() }}</small></a>
        @empty
            <div class="empty"><p>Nothing to report.</p></div>
        @endforelse
    </section>
    @endif
</div>

@if ($tasks->isNotEmpty())
<section class="card card-flush">
    <div class="card-head"><h2>Recent activity</h2><a href="{{ route('tasks.index') }}" class="btn btn-sm btn-ghost">All</a></div>
    @include('tasks.table')
</section>
@endif

@if ($browser->owns()) @include('databases.partials.import') @endif
@endsection

@extends('layouts.monitor', ['section' => 'overview'])

@use('App\Metrics\DatabaseMetrics')
@use('App\Monitor\Finding')
@use('App\Support\Format')
@use('App\Support\SvgChart')
@use('Illuminate\Support\Carbon')

@php
    $time = fn (int $t) => Carbon::createFromTimestamp($t, config('app.timezone'))->format($range === '24h' ? 'H:i' : ($range === '3d' ? 'D H:i' : 'M j'));
    $percent = fn ($value) => round((float) $value).'%';
    $points = $metrics['points'];
@endphp

@section('monitor')
<div class="stat-tiles">
    <div class="stat-tile"><span>Processor</span><strong>{{ $now['cpu'] === null ? '—' : round($now['cpu']).'%' }}</strong><small>load {{ $now['load'] }} on {{ Format::many($now['cores'], 'core') }}</small></div>
    <div class="stat-tile"><span>Memory</span><strong>{{ $now['memory'] === null ? '—' : round($now['memory']).'%' }}</strong><small>{{ Format::bytes($now['memory_available']) }} left of {{ Format::bytes($now['memory_total']) }}</small></div>
    <div class="stat-tile"><span>Swap</span><strong>{{ $now['swap'] === null ? 'none' : round($now['swap']).'%' }}</strong><small>{{ $now['swap_total'] > 0 ? Format::bytes($now['swap_used']).' of '.Format::bytes($now['swap_total']) : 'not set up' }}</small></div>
    <div class="stat-tile"><span>Disk</span><strong>{{ $now['disk'] === null ? '—' : round($now['disk']).'%' }}</strong><small>{{ Format::bytes($now['disk_free']) }} free</small></div>
    <a href="{{ route('monitor.live') }}" class="stat-tile"><span>Connections</span><strong>{{ $status['connections'] }}</strong><small>of {{ number_format($status['max_connections']) }}</small></a>
    <div class="stat-tile"><span>Read from memory</span><strong>{{ $status['buffer_pool_hit'] === null ? '—' : $status['buffer_pool_hit'].'%' }}</strong><small>{{ Format::bytes($status['buffer_pool']) }} for data</small></div>
</div>

<div class="grid-2">
    <section class="card">
        <div class="card-head"><h2>To look at</h2><a href="{{ route('monitor.problems') }}" class="btn btn-sm btn-ghost">All</a></div>
        <p class="group-counts">@foreach (Finding::GROUPS as $key => $label)<a href="{{ route('monitor.problems', ['group' => $key]) }}" @class(['is-zero' => $counts[$key] === 0])><strong>{{ $counts[$key] }}</strong> {{ strtolower($label) }}</a>@endforeach</p>
        @forelse ($problems as $problem)
            <a class="problem-line is-{{ $problem->level }}" href="{{ $problem->database ? route('monitor.database', $problem->database) : route('monitor.problems') }}"><span>{{ $problem->title }}</span><small>{{ $problem->database->name ?? 'server' }}</small></a>
        @empty
            <div class="empty"><p>Nothing to report.</p></div>
        @endforelse
    </section>
    <section class="card">
        <div class="card-head"><h2>Where the time goes</h2><a href="{{ route('monitor.slow') }}" class="btn btn-sm btn-ghost">Slow queries</a></div>
        @forelse ($slow as $query)
            <a class="problem-line" href="{{ route('databases.slow.show', [$query['database'], $query['digest']]) }}"><span class="mono text-sm">{{ Str::limit($query['shape'], 90) }}</span><small>{{ Format::ms($query['total_ms']) }}, {{ Format::many($query['calls'], 'time') }} · {{ $query['database'] }}</small></a>
        @empty
            <div class="empty"><p>No slow queries in seven days.</p></div>
        @endforelse
    </section>
</div>

<div class="toolbar"><nav class="mini-tabs" aria-label="Period">@foreach (DatabaseMetrics::RANGES as $key => [$label])<a href="{{ route('monitor.index', ['range' => $key]) }}" @class(['is-active' => $key === $range])>{{ $label }}</a>@endforeach</nav></div>
<div class="grid-2">
    <section class="card"><h2>Processor</h2>{!! SvgChart::area($points, 'cpu', $percent, $time, 'Processor in use over '.$metrics['label'], 100) !!}</section>
    <section class="card"><h2>Memory</h2>{!! SvgChart::area($points, 'memory', $percent, $time, 'Memory in use over '.$metrics['label'], 100) !!}</section>
    <section class="card"><div class="card-head"><h2>Queries</h2><span class="muted text-sm">{{ Format::count($metrics['totals']['queries']) }} in {{ $metrics['label'] }}</span></div>{!! SvgChart::bars($points, ['queries' => 'queries'], $time, 'Queries over '.$metrics['label']) !!}</section>
    <section class="card"><h2>Connections</h2>{!! SvgChart::area($points, 'connections', fn ($value) => number_format((float) $value), $time, 'Connections over '.$metrics['label']) !!}</section>
    <section class="card"><div class="card-head"><h2>Slow queries</h2><span class="muted text-sm">{{ number_format($metrics['totals']['slow']) }}</span></div>{!! SvgChart::bars($points, ['slow' => 'slow queries'], $time, 'Slow queries over '.$metrics['label']) !!}</section>
    <section class="card"><div class="card-head"><h2>Refused sign-ins</h2><a href="{{ route('monitor.sign-ins') }}" class="muted text-sm">{{ number_format($metrics['totals']['refused']) }}</a></div>{!! SvgChart::bars($points, ['refused' => 'refused'], $time, 'Refused sign-ins over '.$metrics['label']) !!}</section>
</div>
@endsection

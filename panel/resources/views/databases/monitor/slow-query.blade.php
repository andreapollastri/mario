@extends('layouts.database-monitor')

@use('App\Support\Format')
@use('App\Support\SvgChart')
@use('Illuminate\Support\Carbon')

@section('here')<a href="{{ route('databases.slow', $database) }}">Slow queries</a><span class="sep">/</span><span>{{ $worst->verb }}</span>@endsection

@section('monitor')
<section class="card">
    <h2>The slowest run</h2>
    <p class="card-sub">{{ Format::ms($worst->max_ms) }}, by {{ $worst->db_user }} from {{ $worst->host }}.</p>
    <pre class="query-text">{{ $worst->sample }}</pre>
    <div class="form-actions">
        <button type="button" class="btn btn-sm" data-copy="{{ $worst->sample }}">Copy</button>
        @if ($worst->verb === 'SELECT')
            <a href="{{ route('sql.show', [$database, 'sql' => 'EXPLAIN '.$worst->sample]) }}" class="btn btn-sm">See its plan</a>
            <a href="{{ route('sql.show', [$database, 'sql' => $worst->sample]) }}" class="btn btn-sm">Open in the SQL tab</a>
        @endif
    </div>
</section>

@if ($problems->isNotEmpty())
<section class="card card-flush"><div class="card-head"><h2>What is wrong with it</h2></div><ul class="problems">@foreach ($problems as $problem) @include('monitor.partials.problem', ['ignore' => $manages ? route('databases.problems.ignore', [$database, $problem]) : null]) @endforeach</ul></section>
@endif

<div class="stat-tiles">
    <div class="stat-tile"><span>Times</span><strong>{{ number_format($totals->calls) }}</strong><small>in {{ \App\Monitor\SlowQueries::KEEP_DAYS }} days</small></div>
    <div class="stat-tile"><span>Average</span><strong>{{ Format::ms($totals->total_ms / max(1, $totals->calls)) }}</strong><small>{{ Format::ms((float) $totals->total_ms) }} in all</small></div>
    <div class="stat-tile"><span>Rows read</span><strong>{{ Format::count((int) ($totals->rows_examined / max(1, $totals->calls))) }}</strong><small>each time, for {{ Format::count((int) (($totals->rows_sent + $totals->rows_affected) / max(1, $totals->calls))) }}</small></div>
    <div class="stat-tile"><span>Last time</span><strong>{{ Carbon::parse($totals->last_at, 'UTC')->diffForHumans(short: true) }}</strong><small>first {{ Carbon::parse($totals->first_at, 'UTC')->diffForHumans() }}</small></div>
</div>

<section class="card">
    <h2>Times a day</h2>
    {!! SvgChart::bars(array_map(fn (array $day): array => ['t' => Carbon::parse($day['day'], 'UTC')->addHours(12)->timestamp, 'slow' => $day['calls']], $byDay), ['slow' => 'times'], fn (int $t): string => Carbon::createFromTimestampUTC($t)->format('M j'), 'Times a day') !!}
</section>
@endsection

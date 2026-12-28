@extends('layouts.database-monitor')

@use('App\Support\Format')

@section('here')<a href="{{ route('databases.recordings', $database) }}">Recorder</a><span class="sep">/</span><span>{{ $recording->started_at?->timezone(config('app.timezone'))->format('M j, H:i') }}</span>@endsection

@section('monitor')
@php
    $findings = $recording->findings ?? [];
    $queries = $recording->queries ?? [];
    $requests = $recording->timeline ?? [];
    $most = max(1, (float) max([0, ...array_column($queries, 'ms')]));
@endphp
<div class="stat-tiles">
    <div class="stat-tile"><span>Queries</span><strong>{{ number_format($recording->statements) }}</strong><small>in {{ Format::duration($recording->seconds) }}{{ $recording->truncated ? ', then it was full' : '' }}</small></div>
    <div class="stat-tile"><span>Requests</span><strong>{{ number_format($recording->requests) }}</strong><small>{{ $recording->requests > 0 ? 'about '.number_format($recording->statements / $recording->requests, 1).' queries each' : '' }}</small></div>
    <div class="stat-tile"><span>Time in MariaDB</span><strong>{{ Format::ms($recording->total_ms) }}</strong><small>{{ $recording->requests > 0 ? Format::ms($recording->total_ms / $recording->requests).' a request' : '' }}</small></div>
    <div class="stat-tile"><span>Problems</span><strong>{{ count($findings) }}</strong><small>&nbsp;</small></div>
</div>

@if ($recording->statements === 0)
<section class="card"><div class="empty"><p>Nothing came in. If the application was in use, it keeps its connections open: record again and tick “Close the idle ones first”.</p></div></section>
@else
<section class="card card-flush">
    <div class="card-head"><h2>What is wrong</h2></div>
    @if ($findings === [])<div class="empty"><p>Nothing. These queries are in good shape.</p></div>
    @else <ul class="problems">@foreach ($findings as $problem) @include('monitor.partials.problem', ['ignore' => null]) @endforeach</ul> @endif
</section>

<section class="card card-flush">
    <div class="card-head"><h2>Requests</h2><span class="muted text-sm">the ones that repeat themselves the most first</span></div>
    <div class="requests">
    @foreach ($requests as $i => $request)
        <details class="request">
            <summary>
                <span class="request-count">{{ number_format($request['count']) }} {{ Str::plural('query', $request['count']) }}</span>
                <span class="request-what mono">{{ Str::limit(collect($request['statements'])->first(fn ($one) => $one['digest'] !== null)['sql'] ?? '', 110) }}</span>
                @if ($request['repeats'] > 4)<span class="badge badge-warn">{{ $request['repeats'] }} repeated</span>@endif
                <span class="muted text-sm">{{ Format::ms($request['ms']) }}</span>
            </summary>
            <p class="muted text-sm">{{ substr($request['at'], 11, 8) }} UTC, {{ $request['user'] }} from {{ $request['host'] }}, over {{ Format::ms($request['span_ms']) }}</p>
            <ol>
                @php $seen = []; @endphp
                @foreach ($request['statements'] as $one)
                    @php $again = $one['digest'] !== null && isset($seen[$one['digest']]); $seen[$one['digest'] ?? ''] = true; @endphp
                    <li @class(['is-again' => $again])><code>{{ $one['sql'] }}</code><span class="muted text-xs">{{ Format::ms($one['ms']) }}@if ($one['examined'] > 100) · {{ number_format($one['examined']) }} rows read @endif</span></li>
                @endforeach
                @if ($request['count'] > count($request['statements']))<li class="muted text-sm">and {{ number_format($request['count'] - count($request['statements'])) }} more</li>@endif
            </ol>
        </details>
    @endforeach
    </div>
</section>

<section class="card card-flush">
    <div class="card-head"><h2>Queries <span class="count">{{ count($queries) }}</span></h2><span class="muted text-sm">by time in all</span></div>
    <div class="table-wrap"><table class="queries">
        <thead><tr><th>Query</th><th class="col-num">Times</th><th class="col-num hide-sm">Average</th><th class="col-num hide-sm">Slowest</th><th class="col-num">In all</th><th class="col-num hide-sm">Rows read</th></tr></thead>
        <tbody>
        @foreach ($queries as $query)
            <tr>
                <td class="query-cell"><details><summary><code>{{ Str::limit($query['shape'], 200) }}</code></summary><pre class="query-text">{{ $query['sample'] }}</pre></details><span class="rank-bar"><span style="width: {{ max(1, $query['ms'] / $most * 100) }}%"></span></span></td>
                <td class="col-num">{{ number_format($query['calls']) }}</td>
                <td class="col-num hide-sm">{{ Format::ms($query['ms'] / max(1, $query['calls'])) }}</td>
                <td class="col-num hide-sm">{{ Format::ms($query['max_ms']) }}</td>
                <td class="col-num"><strong>{{ Format::ms($query['ms']) }}</strong></td>
                <td class="col-num hide-sm">{{ Format::count((int) ($query['examined'] / max(1, $query['calls']))) }}<span class="cell-sub">for {{ Format::count((int) (($query['sent'] + $query['affected']) / max(1, $query['calls']))) }}</span></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</section>
@endif
@endsection

{{-- Slow queries by shape. Needs $queries, $days, $sort, $threshold, $byDay, and $database (null: all of them). --}}
@use('App\Monitor\SlowQueries')
@use('App\Support\Format')
@use('App\Support\SvgChart')
@use('Illuminate\Support\Carbon')
@php
    $here = fn (array $with): string => $database ? route('databases.slow', [$database] + $with + ['days' => $days, 'sort' => $sort]) : route('monitor.slow', $with + ['days' => $days, 'sort' => $sort]);
    $calls = array_sum(array_column($queries, 'calls'));
    $most = max(1, (float) max([0, ...array_column($queries, 'total_ms')]));
@endphp
<div class="toolbar">
    <nav class="mini-tabs" aria-label="Period">@foreach ([1 => 'Today', 7 => '7 days', 30 => '30 days'] as $value => $label)<a href="{{ $here(['days' => $value]) }}" @class(['is-active' => $days === $value])>{{ $label }}</a>@endforeach</nav>
    <nav class="mini-tabs" aria-label="Order">@foreach (SlowQueries::SORTS as $key => $label)<a href="{{ $here(['sort' => $key]) }}" @class(['is-active' => $sort === $key])>{{ $label }}</a>@endforeach</nav>
</div>

@if ($calls > 0)
<section class="card">
    <div class="card-head"><h2>Slow queries a day</h2><span class="muted text-sm">over {{ Format::ms($threshold * 1000) }}</span></div>
    {!! SvgChart::bars(array_map(fn (array $day): array => ['t' => Carbon::parse($day['day'], 'UTC')->addHours(12)->timestamp, 'slow' => $day['calls']], $byDay), ['slow' => 'slow queries'], fn (int $t): string => Carbon::createFromTimestampUTC($t)->format('M j'), 'Slow queries a day') !!}
</section>
@endif

<section class="card card-flush">
    @if ($queries === [])
        <div class="empty"><p>No query took more than {{ Format::ms($threshold * 1000) }} {{ $days === 1 ? 'today' : "in {$days} days" }}.</p></div>
    @else
    <div class="table-wrap"><table class="queries">
        <thead><tr><th>Query</th>@unless ($database)<th>Database</th>@endunless<th class="col-num">Times</th><th class="col-num hide-sm">Average</th><th class="col-num hide-sm">Slowest</th><th class="col-num">In all</th><th class="col-num hide-sm" title="Rows read for each row returned or changed">Rows read</th></tr></thead>
        <tbody>
        @foreach ($queries as $query)
            <tr>
                <td class="query-cell"><a href="{{ route('databases.slow.show', [$query['database'], $query['digest']]) }}"><code>{{ Str::limit($query['shape'], 220) }}</code></a><span class="cell-sub">{{ $query['user'] }}</span><span class="rank-bar"><span style="width: {{ max(1, $query['total_ms'] / $most * 100) }}%"></span></span></td>
                @unless ($database)<td class="mono text-sm"><a href="{{ route('monitor.database', $query['database']) }}">{{ $query['database'] }}</a></td>@endunless
                <td class="col-num">{{ number_format($query['calls']) }}</td>
                <td class="col-num hide-sm">{{ Format::ms($query['average_ms']) }}</td>
                <td class="col-num hide-sm">{{ Format::ms($query['max_ms']) }}</td>
                <td class="col-num"><strong>{{ Format::ms($query['total_ms']) }}</strong></td>
                <td class="col-num hide-sm">{{ Format::count((int) ($query['rows_examined'] / max(1, $query['calls']))) }}<span class="cell-sub">for {{ Format::count((int) (($query['rows_sent'] + $query['rows_affected']) / max(1, $query['calls']))) }}</span></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</section>

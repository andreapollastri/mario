@extends('layouts.database-monitor')

@use('App\Metrics\DatabaseMetrics')
@use('App\Support\Format')
@use('App\Support\SvgChart')
@use('Illuminate\Support\Carbon')

@php
    $time = fn (int $t) => Carbon::createFromTimestamp($t, config('app.timezone'))->format($range === '24h' ? 'H:i' : ($range === '3d' ? 'D H:i' : 'M j'));
    $bytes = fn ($value) => Format::bytes((int) $value);
    $percent = $database->limitPercent();
@endphp

@section('monitor')
<div class="stat-tiles">
    <div class="stat-tile"><span>Size</span><strong>{{ Format::bytes((int) $database->size) }}</strong><small>{{ $database->size_limit ? 'of '.Format::bytes($database->size_limit).', '.Format::percent($percent) : 'no limit' }}</small></div>
    <div class="stat-tile"><span>Tables</span><strong>{{ number_format((int) $database->tables_count) }}</strong><small>about {{ Format::count((int) $database->rows_count) }} rows</small></div>
    <div class="stat-tile"><span>Rows read</span><strong>{{ Format::count($metrics['totals']['reads']) }}</strong><small>in {{ $metrics['label'] }}</small></div>
    <div class="stat-tile"><span>Rows changed</span><strong>{{ Format::count($metrics['totals']['writes']) }}</strong><small>in {{ $metrics['label'] }}</small></div>
</div>

<div class="toolbar"><nav class="mini-tabs" aria-label="Period">@foreach (DatabaseMetrics::RANGES as $key => [$label])<a href="{{ route('databases.usage', [$database, 'range' => $key]) }}" @class(['is-active' => $key === $range])>{{ $label }}</a>@endforeach</nav></div>

<div class="grid-2">
    <section class="card"><h2>Size</h2>{!! SvgChart::area($metrics['points'], 'bytes', $bytes, $time, 'Size of '.$database->name.' over '.$metrics['label']) !!}</section>
    <section class="card">
        <div class="card-head"><h2>Activity</h2><div class="chart-legend"><span><i class="chart-reads"></i> rows read</span><span><i class="chart-writes"></i> rows changed</span></div></div>
        {!! SvgChart::bars($metrics['points'], ['writes' => 'changed', 'reads' => 'read'], $time, 'Rows read and changed in '.$database->name.' over '.$metrics['label']) !!}
    </section>
</div>

@if ($largest !== [])
<section class="card">
    <h2>Largest tables</h2>
    @php $most = max(1, max(array_column($largest, 'size'))); @endphp
    <div class="rank">@foreach ($largest as $name => $table)<div class="rank-row"><span class="rank-name mono"><a href="{{ route('tables.show', [$database, $name]) }}">{{ $name }}</a></span><span class="rank-bar"><span style="width: {{ max(1, $table['size'] / $most * 100) }}%"></span></span><span class="rank-value">{{ Format::bytes($table['size']) }}</span></div>@endforeach</div>
</section>
@endif

@endsection

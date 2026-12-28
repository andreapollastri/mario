@extends('layouts.database', ['tab' => 'data'])

{{-- A page of one table: the list of tables on the left. Needs $tables, $table and $part. --}}
@section('here')<span class="mono">{{ $table['name'] }}</span>@endsection

@section('database')
<div class="data-shell">
    <aside class="table-list" aria-label="Tables">
        <input type="search" class="input-sm" placeholder="Tables…" aria-label="Filter tables" data-filter-list="#table-list">
        <nav id="table-list">
            @foreach ($tables as $name => $info)
                <a href="{{ $part === 'structure' ? route('tables.structure', [$database, $name]) : route('tables.show', [$database, $name]) }}" @class(['table-link', 'is-active' => $name === $table['name']]) title="{{ $name }}"><span>{{ $name }}</span>@if ($info['kind'] !== 'table')<small>{{ $info['kind'] }}</small>@elseif ($info['rows'] !== null)<small>{{ \App\Support\Format::count($info['rows']) }}</small>@endif</a>
            @endforeach
        </nav>
    </aside>
    <div class="data-main">
        <div class="table-head">
            <h2 class="mono">{{ $table['name'] }} @if ($table['kind'] !== 'table')<span class="badge badge-muted">{{ $table['kind'] }}</span>@endif</h2>
            <nav class="mini-tabs" aria-label="Table">
                <a href="{{ route('tables.show', [$database, $table['name']]) }}" @class(['is-active' => $part === 'rows'])>Rows</a>
                <a href="{{ route('tables.structure', [$database, $table['name']]) }}" @class(['is-active' => $part === 'structure'])>Structure</a>
            </nav>
            <div class="table-actions">@yield('table-actions')</div>
        </div>
        @yield('table')
    </div>
</div>
@endsection

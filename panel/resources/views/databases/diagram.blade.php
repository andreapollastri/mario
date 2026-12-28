@extends('layouts.database', ['tab' => 'data'])

@section('here')<span>Diagram</span>@endsection

@php $keysOnly = request()->query('columns') === 'keys'; @endphp

@section('database')
@if ($diagram === null)
    <div class="card"><div class="empty"><h3>Too many tables to draw</h3><p>The diagram works up to {{ number_format(\App\Browser\Diagram::LIMIT) }} tables and views.</p></div></div>
@elseif ($diagram['nodes'] === [])
    <div class="card"><div class="empty"><h3>Nothing to draw yet</h3><p>Tables and their foreign keys show here.</p></div></div>
@else
<section class="card card-flush erd-card" aria-label="Diagram" data-erd>
    <div class="erd-bar">
        <nav class="mini-tabs" aria-label="Columns shown">
            <a href="{{ route('databases.diagram', $database) }}" @class(['is-active' => ! $keysOnly])>All columns</a>
            <a href="{{ route('databases.diagram', [$database, 'columns' => 'keys']) }}" @class(['is-active' => $keysOnly])>Keys only</a>
        </nav>
        <div class="erd-zoom" data-erd-tools hidden>
            <button type="button" class="btn btn-sm btn-ghost" data-erd-zoom="out" aria-label="Zoom out">−</button>
            <button type="button" class="btn btn-sm btn-ghost" data-erd-zoom="reset" title="Back to 100%"><span data-erd-level>100%</span></button>
            <button type="button" class="btn btn-sm btn-ghost" data-erd-zoom="in" aria-label="Zoom in">+</button>
            <button type="button" class="btn btn-sm btn-ghost" data-erd-zoom="fit">Fit</button>
            <button type="button" class="btn btn-sm" data-erd-save="{{ $database->name }}.svg">Download SVG</button>
        </div>
    </div>
    <div class="erd-wrap" data-erd-wrap tabindex="0">
        <svg class="erd" xmlns="http://www.w3.org/2000/svg" width="{{ $diagram['width'] }}" height="{{ $diagram['height'] }}" viewBox="0 0 {{ $diagram['width'] }} {{ $diagram['height'] }}" role="img" aria-label="Diagram of {{ $database->name }}: {{ count($diagram['nodes']) }} tables and views, {{ count($diagram['edges']) }} foreign keys" data-erd-svg>
            <defs>
                <marker id="erd-arrow" class="erd-arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto"><path d="M0 1 9 5 0 9z"/></marker>
                <marker id="erd-arrow-on" class="erd-arrow is-on" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto"><path d="M0 1 9 5 0 9z"/></marker>
            </defs>
            @foreach ($diagram['edges'] as $edge)
                <path class="erd-edge" d="{{ $edge['path'] }}" marker-end="url(#erd-arrow)" data-from="{{ $edge['from'] }}" data-to="{{ $edge['to'] }}"><title>{{ $edge['label'] }}</title></path>
            @endforeach
            @foreach ($diagram['labels'] as $label)
                <text class="erd-label" x="{{ $label['x'] }}" y="{{ $label['y'] }}">{{ $label['text'] }}</text>
            @endforeach
            @foreach ($diagram['nodes'] as $node)
                @php
                    [$x, $y, $w, $head] = [$node['x'], $node['y'], $node['w'], $node['head']];
                    $right = $x + $w;
                @endphp
                <g @class(['erd-node', 'is-view' => $node['kind'] === 'view']) data-table="{{ $node['key'] }}">
                    <rect class="erd-box" x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $node['h'] }}" rx="8"/>
                    <path class="erd-head" d="M{{ $x }} {{ $y + $head }}V{{ $y + 8 }}Q{{ $x }} {{ $y }} {{ $x + 8 }} {{ $y }}H{{ $right - 8 }}Q{{ $right }} {{ $y }} {{ $right }} {{ $y + 8 }}V{{ $y + $head }}Z"/>
                    <a href="{{ route('tables.show', [$database, $node['key']]) }}"><title>{{ $node['key'] }}</title><text class="erd-title" x="{{ $x + 12 }}" y="{{ $y + $head / 2 + 4 }}">{{ $node['label'] }}</text></a>
                    @if ($node['kind'] === 'view')<text class="erd-kind" x="{{ $right - 12 }}" y="{{ $y + $head / 2 + 3.5 }}" text-anchor="end">VIEW</text>@endif
                    @foreach ($node['rows'] as $row)
                        @if ($row['name'] === '')
                            <text class="erd-more" x="{{ $x + 12 }}" y="{{ $row['y'] + 4 }}">{{ $row['label'] }}</text>
                        @else
                            <g><title>{{ $row['title'] }}</title>
                                @if ($row['mark'] !== '')<text @class(['erd-mark', 'is-fk' => $row['foreign']]) x="{{ $x + 12 }}" y="{{ $row['y'] + 3.5 }}">{{ $row['mark'] }}</text>@endif
                                <text @class(['erd-column', 'is-pk' => $row['mark'] === 'PK', 'is-fk' => $row['foreign']]) x="{{ $x + 38 }}" y="{{ $row['y'] + 4 }}">{{ $row['label'] }}</text>
                                <text class="erd-type" x="{{ $right - 12 }}" y="{{ $row['y'] + 4 }}" text-anchor="end">{{ $row['type'] }}</text>
                            </g>
                        @endif
                    @endforeach
                </g>
            @endforeach
            {{-- Above the boxes, so the end of a line is never under one. --}}
            @foreach ($diagram['edges'] as $edge)
                <circle class="erd-dot" cx="{{ $edge['x'] }}" cy="{{ $edge['y'] }}" r="3" data-from="{{ $edge['from'] }}" data-to="{{ $edge['to'] }}"/>
            @endforeach
        </svg>
    </div>
    <p class="card-foot muted text-sm">{{ count($diagram['nodes']) }} {{ Str::plural('table', count($diagram['nodes'])) }}, {{ count($diagram['edges']) }} foreign {{ Str::plural('key', count($diagram['edges'])) }}. Click a table to follow its relations; its name opens it.</p>
</section>
@endif
@endsection

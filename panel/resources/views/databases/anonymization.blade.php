@extends('layouts.database', ['tab' => 'anonymization'])

@php
    $changes = fn (array $columns) => count(array_filter($columns, fn ($column) => $column['formatter'] !== 'keep'));
    $total = array_sum(array_map($changes, $plan));
@endphp

@section('actions')
    <form method="POST" action="{{ route('databases.export', $database) }}" class="inline-form">@csrf<button type="submit" name="anonymize" value="1" class="btn">Export without personal data</button></form>
@endsection

@section('database')
<p class="card-sub" style="max-width:52rem">What replaces personal data in anonymized exports, copies and mirrors, and what people with the “{{ \App\Access\DatabaseRole::Anonymized->label() }}” role see. The same value always becomes the same invented one, so relations still hold. The database itself never changes.</p>

@if ($plan === [])
    <div class="card"><div class="empty"><h3>No tables yet</h3><p>Their columns show here, with a proposal for each.</p></div></div>
@else
<div class="data-shell">
    <aside class="table-list" aria-label="Tables">
        <input type="search" class="input-sm" placeholder="Tables…" aria-label="Filter tables" data-filter-list="#mask-tables">
        <nav id="mask-tables">
            @foreach ($plan as $name => $columns)
                @php $count = $changes($columns); @endphp
                <a href="{{ route('anonymization.show', [$database, 'table' => $name]) }}" @class(['table-link', 'is-active' => $name === $table]) title="{{ $name }}"><span>{{ $name }}</span>@if ($count > 0)<small>{{ $count }}</small>@endif</a>
            @endforeach
        </nav>
        <form method="POST" action="{{ route('anonymization.locale', $database) }}" class="field" style="margin-top:1rem">
            @csrf @method('PUT')<input type="hidden" name="table" value="{{ $table }}">
            <label for="locale">Names and addresses from</label>
            <select id="locale" name="locale" class="input-sm" data-submit-on-change>@foreach ($locales as $value => $label)<option value="{{ $value }}" @selected($value === $locale)>{{ $label }}</option>@endforeach</select>
            <noscript><button class="btn btn-xs">Save</button></noscript>
        </form>
    </aside>
    <div class="data-main">
        <form method="POST" action="{{ route('anonymization.update', $database) }}" class="card card-flush">
            @csrf @method('PUT')<input type="hidden" name="table" value="{{ $table }}">
            <div class="card-head"><h2 class="mono">{{ $table }}</h2><span class="muted text-sm">{{ $total }} {{ Str::plural('column', $total) }} replaced in {{ count(array_filter($plan, fn ($columns) => $changes($columns) > 0)) }} {{ Str::plural('table', count(array_filter($plan, fn ($columns) => $changes($columns) > 0))) }}</span></div>
            <div class="table-wrap"><table>
                <thead><tr><th>Column</th><th>Becomes</th><th>For example</th></tr></thead>
                <tbody>
                @foreach ($plan[$table] as $i => $column)
                    <tr>
                        <td><span class="cell-main mono">{{ $column['name'] }}</span><span class="cell-sub">{{ Str::limit($column['type'], 40) }}</span></td>
                        <td>
                            <input type="hidden" name="columns[{{ $i }}][name]" value="{{ $column['name'] }}">
                            @if ($column['follows'])
                                <span class="muted text-sm">the same as <code>{{ $column['follows'] }}</code></span>
                                <input type="hidden" name="columns[{{ $i }}][formatter]" value="{{ $column['chosen'] }}">
                            @else
                                <select name="columns[{{ $i }}][formatter]" class="input-sm" aria-label="What {{ $column['name'] }} becomes">
                                    <option value="" @selected($column['chosen'] === null)>Proposed: {{ \App\Anonymize\Catalog::label($column['default'], $locale) }}</option>
                                    @foreach ($options as $group => $formatters)
                                        @continue($column['fixed'] && ! $loop->first)
                                        <optgroup label="{{ $group }}">@foreach ($formatters as $value => $label) @continue($column['fixed'] && $value === 'shape')<option value="{{ $value }}" @selected($column['chosen'] === $value)>{{ $label }}</option>@endforeach</optgroup>
                                    @endforeach
                                </select>
                            @endif
                        </td>
                        <td class="muted text-sm mono sample">{{ $column['formatter'] === 'keep' ? '' : Str::limit((string) ($column['sample'] ?? 'NULL'), 60) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <div class="card-foot"><button type="submit" class="btn btn-primary">Save {{ $table }}</button></div>
        </form>
    </div>
</div>
@endif
@endsection

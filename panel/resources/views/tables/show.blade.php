@extends('tables.partials.shell', ['part' => 'rows'])

@use('App\Browser\Rows')

@php
    $columns = $page['columns'];
    $keep = array_filter(['q' => $query['q'], 'sort' => $query['sort'], 'dir' => $query['dir'] === 'desc' ? 'desc' : null, 'per' => $query['per'] === (int) config('mario.browser.page_size') ? null : $query['per'], 'filter' => $query['filters']]);
    $to = fn (array $change = []) => route('tables.show', [$database, $table['name']] + array_filter(array_merge($keep, $change), fn ($v) => $v !== null && $v !== []));
    $writes = $browser->writes() && $table['kind'] === 'table';
    $selectable = $writes && $page['identity'] !== [];
    $exported = array_diff_key($keep, ['per' => 1]);
@endphp

@section('table-actions')
    <details class="menu">
        <summary class="btn btn-sm">Export</summary>
        <div class="menu-panel">
            @foreach (['csv' => 'CSV', 'json' => 'JSON', 'sql' => 'SQL'] as $format => $label)
                <a href="{{ route('tables.export', [$database, $table['name'], 'format' => $format] + $exported) }}" class="menu-item">{{ $label }}</a>
            @endforeach
            @unless ($browser->masked())
                @foreach (['csv' => 'CSV', 'json' => 'JSON', 'sql' => 'SQL'] as $format => $label)
                    <a href="{{ route('tables.export', [$database, $table['name'], 'format' => $format, 'anonymize' => 1] + $exported) }}" class="menu-item">{{ $label }}, without personal data</a>
                @endforeach
            @endunless
        </div>
    </details>
    @if ($writes)
        <button type="button" class="btn btn-sm" data-dialog-open="#import">Import CSV</button>
        <a href="{{ route('rows.create', [$database, $table['name']]) }}" class="btn btn-sm btn-primary">New row</a>
    @endif
@endsection

@section('table')
<form method="GET" action="{{ route('tables.show', [$database, $table['name']]) }}" class="grid-bar" data-grid-filter>
    @foreach (['sort', 'dir', 'per'] as $name) @if (isset($keep[$name])) <input type="hidden" name="{{ $name }}" value="{{ $keep[$name] }}"> @endif @endforeach
    <input type="search" name="q" value="{{ $query['q'] }}" class="input-sm" placeholder="Search in every column" aria-label="Search">
    <div class="filters" data-filters>
        @foreach ($query['filters'] as $i => $filter)
            @include('tables.partials.filter')
        @endforeach
    </div>
    <template data-filter-template>@include('tables.partials.filter', ['i' => '__i__', 'filter' => ['c' => array_key_first($columns), 'o' => 'eq', 'v' => '']])</template>
    <button type="button" class="btn btn-sm btn-ghost" data-add-filter>Add a filter</button>
    <button type="submit" class="btn btn-sm" @if ($query['filters'] === []) data-filter-apply hidden @endif>Apply</button>
    @if ($query['q'] !== null || $query['filters'] !== [])<a href="{{ $to(['q' => null, 'filter' => null]) }}" class="btn btn-sm btn-ghost">Clear</a>@endif
    @if ($grid !== null)<span class="grid-hint"><span class="by-mouse">Double-click a value to change it</span><span class="by-touch">Tap a value, then its pencil, to change it</span></span>@endif
</form>

@if ($hidden !== [])
    <p class="grid-note">You see anonymized data. {{ implode(', ', array_slice($hidden, 0, 6)) }}{{ count($hidden) > 6 ? '…' : '' }} {{ count($hidden) === 1 ? 'does' : 'do' }} not hold the real values, and cannot be searched or sorted by.</p>
@endif

@if ($table['kind'] === 'table' && ! $browser->masked() && $page['rows'] !== [] && $grid === null)
    <p class="grid-note">
        @if ($database->isMirror()) These rows cannot be changed here: this database is a mirror, and only follows the one it copies.
        @elseif (! $browser->writes()) These rows cannot be changed here: your role in this database only reads it.
        @else These rows cannot be changed here: the table has no primary key, and no unique index that is never NULL, to tell them apart. @if ($browser->owns())<a href="{{ route('tables.structure', [$database, $table['name']]) }}">Add one</a>, or use @else Use @endif <a href="{{ route('sql.show', $database) }}">SQL</a>.
        @endif
    </p>
@endif

<section class="card card-flush grid-card">
    @if ($page['rows'] === [])
        <div class="empty"><h3>{{ $query['q'] !== null || $query['filters'] !== [] ? 'Nothing matches' : 'No rows' }}</h3>@if ($writes && $query['q'] === null && $query['filters'] === [])<a href="{{ route('rows.create', [$database, $table['name']]) }}" class="btn">Add the first one</a>@endif</div>
    @else
    <form method="POST" action="{{ route('rows.destroy', [$database, $table['name']]) }}" data-select-form data-confirm="They are deleted for good, unless there is a backup." data-confirm-title="Delete the selected rows?" data-confirm-label="Delete" data-confirm-danger>
        @csrf @method('DELETE')<input type="hidden" name="back" value="1">
        <div class="table-wrap grid-wrap">
        <table class="grid" @if ($grid !== null) data-grid @endif>
            <thead><tr>
                @if ($selectable)<th class="col-check"><input type="checkbox" data-select-all aria-label="Select all"></th>@endif
                @if ($page['identity'] !== [] && $page['rows'][0]['key'] !== null)<th class="col-open"><span class="sr-only">Open</span></th>@endif
                @foreach ($columns as $name => $column)
                    <th @class(['col-num' => $column['category'] === 'numeric' && ! isset($links[$name])]) @if ($page['sort'] === (string) $name) aria-sort="{{ $page['dir'] === 'desc' ? 'descending' : 'ascending' }}" @endif>
                        @if (in_array($name, $hidden, true))
                            <span>{{ $name }}</span>
                        @else
                            <a href="{{ $to(['sort' => $name, 'dir' => $page['sort'] === (string) $name && $page['dir'] === 'asc' ? 'desc' : null, 'page' => null]) }}">{{ $name }}@if ($page['sort'] === (string) $name) <span aria-hidden="true">{{ $page['dir'] === 'desc' ? '↓' : '↑' }}</span>@endif</a>
                        @endif
                        <small title="{{ $column['type'] }}">{{ $column['primary'] ? 'key · ' : '' }}{{ Str::limit($column['type'], 18) }}</small>
                    </th>
                @endforeach
            </tr></thead>
            <tbody>
            @foreach ($page['rows'] as $row)
                <tr>
                    @if ($selectable)<td class="col-check"><input type="checkbox" name="keys[]" value="{{ $row['key'] }}" aria-label="Select this row"></td>@endif
                    @if ($row['key'] !== null)<td class="col-open"><a href="{{ route('rows.show', [$database, $table['name'], 'key' => $row['key']]) }}" aria-label="Open this row" title="Open"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9"/></svg></a>@if ($grid !== null)<a href="{{ route('rows.edit', [$database, $table['name'], 'key' => $row['key']]) }}" aria-label="Edit this row" title="Edit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4"/></svg></a>@endif</td>@endif
                    @foreach ($row['cells'] as $name => $cell)
                        <td @if ($grid !== null) data-cell="{{ $loop->index }}" @endif @class(['col-num' => $columns[$name]['category'] === 'numeric' && ! isset($links[$name])])>@include('tables.partials.cell', ['link' => isset($links[$name]) && $cell['value'] !== null ? route('tables.show', [$database, $links[$name][0], 'filter' => [['c' => $links[$name][1], 'o' => 'eq', 'v' => $cell['value']]]]) : null])</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @if ($grid !== null)<div class="select-bar" data-change-bar hidden><span data-change-count></span><button type="button" class="btn btn-sm" data-change-drop>Discard</button><button type="button" class="btn btn-sm btn-primary" data-change-review>Review and save</button></div>@endif
        @if ($selectable)<div class="select-bar" data-select-bar hidden><span data-select-count></span><button type="submit" class="btn btn-sm btn-danger">Delete</button></div>@endif
    </form>
    <div class="pager">
        <span class="muted text-sm" style="margin-right:auto;">
            {{ number_format(($page['page'] - 1) * $page['per'] + 1) }}–{{ number_format(($page['page'] - 1) * $page['per'] + count($page['rows'])) }}@if ($page['total'] !== null) of {{ $page['exact'] ? '' : 'about ' }}{{ number_format($page['total']) }}@endif
            @if ($page['identity'] === [] && $table['kind'] === 'table') · no key: rows cannot be opened one by one @endif
        </span>
        <span class="pager-sizes" aria-label="Rows on a page">@foreach ([25, 50, 100, 250] as $per)<a href="{{ $to(['per' => $per === (int) config('mario.browser.page_size') ? null : $per]) }}" @class(['is-active' => $page['per'] === $per])>{{ $per }}</a>@endforeach</span>
        @if ($page['page'] > 1) <a href="{{ $to(['page' => $page['page'] > 2 ? $page['page'] - 1 : null]) }}" class="btn btn-sm" rel="prev">Previous</a> @endif
        @if ($page['more']) <a href="{{ $to(['page' => $page['page'] + 1]) }}" class="btn btn-sm" rel="next">Next</a> @endif
    </div>
    @endif
</section>

@if ($grid !== null)
<script type="application/json" data-grid-data>@json($grid)</script>
<dialog id="changes" class="dialog-wide" aria-labelledby="changes-title">
    <div class="dialog-body">
        <h2 class="dialog-title" id="changes-title" data-change-title></h2>
        <p>They go into <strong class="mono">{{ $table['name'] }}</strong> right away, all of them or none. What was there before is only in the backups.</p>
        <div class="change-list"><table>
            <thead><tr><th>Row</th><th>Column</th><th>Now</th><th>Becomes</th><th><span class="sr-only">Undo</span></th></tr></thead>
            <tbody data-change-rows></tbody>
        </table></div>
        <p class="field-error" data-change-error role="alert" hidden></p>
    </div>
    <div class="dialog-actions"><button type="button" class="btn" data-dialog-close>Go on editing</button><button type="button" class="btn btn-primary" data-change-save></button></div>
</dialog>
@endif

@if ($writes)
<dialog id="import" aria-labelledby="import-title">
    <form method="POST" action="{{ route('rows.import', [$database, $table['name']]) }}" enctype="multipart/form-data">
        @csrf
        <div class="dialog-body">
            <h2 class="dialog-title" id="import-title">Import a CSV file</h2>
            <p>The first line names the columns. All the rows go in, or none.</p>
            <div class="field" style="margin-top:1rem"><input type="file" name="file" accept=".csv,.tsv,.txt,text/csv" required aria-label="File"></div>
            <div class="field"><label for="import-mode">Rows whose key is there already</label><select id="import-mode" name="mode"><option value="insert">Stop: nothing goes in</option><option value="update">Change them</option></select></div>
            <label class="checkbox-inline"><input type="checkbox" name="empty_is_null" value="1" checked> Empty values are NULL, where the column allows it</label>
        </div>
        <div class="dialog-actions"><button type="button" class="btn" data-dialog-close>Cancel</button><button type="submit" class="btn btn-primary">Import</button></div>
    </form>
</dialog>
@endif
@endsection

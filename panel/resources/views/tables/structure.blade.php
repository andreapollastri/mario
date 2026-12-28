@extends('tables.partials.shell', ['part' => 'structure'])

@use('App\Browser\Structure')
@use('App\Support\Format')

@php
    $owns = $browser->owns() && $table['kind'] === 'table';
    $tableNames = array_keys(array_filter($tables, fn ($info) => $info['kind'] === 'table'));
@endphp

@section('table')
@if ($edit !== null || $owns)
<form method="POST" action="{{ $edit ? route('columns.update', [$database, $table['name'], $edit['name']]) : route('columns.store', [$database, $table['name']]) }}" class="card" id="column-form" @if ($edit === null && ! ($errors->any() && old('default_kind') !== null)) hidden @endif>
    @csrf @if ($edit) @method('PUT') @endif
    @php
        $default = $edit['default'] ?? null;
        $kind = match (true) {
            $edit === null || ($default === null && ! $edit['nullable']) => 'none',
            $default === null || $default === 'NULL' => 'null',
            str_starts_with($default, "'") => 'value',
            is_numeric($default) => 'value',
            default => 'expression',
        };
        $default = $kind === 'value' ? str_replace("''", "'", preg_replace("/^'(.*)'$/s", '$1', (string) $default)) : ($kind === 'expression' ? $default : '');
    @endphp
    <h2>{{ $edit ? 'Column '.$edit['name'] : 'New column' }}</h2>
    <div class="form-grid">
        <div class="field"><label for="column-name">Name</label><input type="text" id="column-name" name="name" value="{{ old('name', $edit['name'] ?? '') }}" class="input-mono" maxlength="64" required autocomplete="off" spellcheck="false">@error('name') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="column-type">Type</label><input type="text" id="column-type" name="type" value="{{ old('type', $edit['type'] ?? 'varchar(255)') }}" class="input-mono" list="types" required autocomplete="off" spellcheck="false">@error('type') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field">
            <label for="default_kind">Starts as</label>
            <select id="default_kind" name="default_kind">
                @foreach (['none' => 'Nothing: a value is needed', 'null' => 'NULL', 'value' => 'This value', 'expression' => 'What a function gives'] as $value => $label)<option value="{{ $value }}" @selected(old('default_kind', $kind) === $value)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="field" data-show-if="default_kind=value,expression"><label for="column-default">Value or function</label><input type="text" id="column-default" name="default" value="{{ old('default', $default) }}" class="input-mono" placeholder="current_timestamp()" autocomplete="off">@error('default') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="column-after">Position</label><select id="column-after" name="after"><option value="">{{ $edit ? 'Where it is' : 'At the end' }}</option><option value=":first">First</option>@foreach (array_keys($columns) as $name) @unless ($edit && $name === $edit['name'])<option value="{{ $name }}" @selected(old('after') === (string) $name)>After {{ $name }}</option>@endunless @endforeach</select></div>
        <div class="field"><label for="column-comment">Comment</label><input type="text" id="column-comment" name="comment" value="{{ old('comment', $edit['comment'] ?? '') }}" maxlength="1024"></div>
    </div>
    <div class="stack">
        <label class="checkbox-inline"><input type="checkbox" name="nullable" value="1" @checked(old('_token') !== null ? old('nullable') : ($edit['nullable'] ?? false))> Can be NULL</label>
        <label class="checkbox-inline"><input type="checkbox" name="auto" value="1" @checked(old('_token') !== null ? old('auto') : ($edit['auto'] ?? false))> Counts up by itself</label>
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">{{ $edit ? 'Save the column' : 'Add the column' }}</button>@if ($edit)<a href="{{ route('tables.structure', [$database, $table['name']]) }}" class="btn">Cancel</a>@endif</div>
</form>
@endif

<section class="card card-flush">
    <div class="card-head"><h2>Columns <span class="count">{{ count($columns) }}</span></h2>@if ($owns && ! $edit)<button type="button" class="btn btn-sm" data-toggle="#column-form" aria-expanded="false">New column</button>@endif</div>
    <div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>Type</th><th>NULL</th><th>Starts as</th>@if ($owns)<th class="col-actions"><span class="sr-only">Actions</span></th>@endif</tr></thead>
        <tbody>
        @foreach ($columns as $name => $column)
            <tr>
                <td><span class="cell-main mono">{{ $name }}</span> @if ($column['primary'])<span class="badge">key</span>@elseif ($column['unique'])<span class="badge badge-muted">unique</span>@endif @if ($column['invisible'])<span class="badge badge-muted">invisible</span>@endif @if ($column['comment'])<span class="cell-sub">{{ $column['comment'] }}</span>@endif</td>
                <td class="mono text-sm">{{ $column['type'] }}@if ($column['collation'] && $column['collation'] !== $table['collation'])<span class="cell-sub">{{ $column['collation'] }}</span>@endif</td>
                <td class="muted text-sm">{{ $column['nullable'] ? 'yes' : 'no' }}</td>
                <td class="mono text-sm muted">{{ $column['generated'] !== null ? '= '.Str::limit($column['generated'], 60) : ($column['auto'] ? 'counts up' : ($column['default'] ?? '')) }}{{ $column['on_update'] ? ', set at each change' : '' }}</td>
                @if ($owns)
                <td class="col-actions"><span class="actions">
                    @if ($column['generated'] === null)<a href="{{ route('tables.structure', [$database, $table['name'], 'column' => $name]) }}" class="btn btn-sm btn-ghost">Edit</a>@endif
                    <form method="POST" action="{{ route('columns.destroy', [$database, $table['name'], $name]) }}" class="inline-form" data-confirm="The column goes with all its values." data-confirm-title="Delete the column {{ $name }}?" data-confirm-label="Delete" data-confirm-type="{{ $name }}" data-confirm-danger>@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost">Delete</button></form>
                </span></td>
                @endif
            </tr>
        @endforeach
        </tbody>
    </table></div>
</section>

@if ($table['kind'] === 'table')
<div class="grid-2">
    <section class="card">
        <div class="card-head"><h2>Indexes <span class="count">{{ count($indexes) }}</span></h2>@if ($owns)<button type="button" class="btn btn-sm" data-dialog-open="#index-dialog">New index</button>@endif</div>
        @forelse ($indexes as $index)
            <div class="fact-row"><span><strong class="mono">{{ $index['name'] }}</strong><small>{{ $index['name'] === 'PRIMARY' ? 'primary key' : ($index['unique'] ? 'unique' : ($index['type'] === 'BTREE' ? 'index' : strtolower($index['type']))) }} · {{ implode(', ', $index['parts']) }}</small></span>
                @if ($owns)<form method="POST" action="{{ route('indexes.destroy', [$database, $table['name'], $index['name']]) }}" class="inline-form" data-confirm="The rows stay. What looks them up this way gets slower{{ $index['unique'] ? ', and duplicates are let in' : '' }}." data-confirm-title="Delete the index {{ $index['name'] }}?" data-confirm-label="Delete" data-confirm-danger>@csrf @method('DELETE')<button type="submit" class="btn btn-xs btn-ghost">Delete</button></form>@endif
            </div>
        @empty <p class="muted text-sm">None.</p> @endforelse
    </section>
    <section class="card">
        <div class="card-head"><h2>Foreign keys <span class="count">{{ count($outgoing) }}</span></h2>@if ($owns)<button type="button" class="btn btn-sm" data-dialog-open="#foreign-dialog">New foreign key</button>@endif</div>
        @forelse ($outgoing as $key)
            <div class="fact-row"><span><strong class="mono">{{ implode(', ', $key['columns']) }} → <a href="{{ route('tables.structure', [$database, $key['to']]) }}">{{ $key['to'] }}</a>.{{ implode(', ', $key['to_columns']) }}</strong><small>{{ $key['name'] }} · on delete {{ strtolower($key['on_delete']) }}</small></span>
                @if ($owns)<form method="POST" action="{{ route('foreign-keys.destroy', [$database, $table['name'], $key['name']]) }}" class="inline-form" data-confirm="The rows stay; the server stops checking that they point at something." data-confirm-title="Delete the foreign key {{ $key['name'] }}?" data-confirm-label="Delete" data-confirm-danger>@csrf @method('DELETE')<button type="submit" class="btn btn-xs btn-ghost">Delete</button></form>@endif
            </div>
        @empty <p class="muted text-sm">None.</p> @endforelse
        @if ($incoming !== [])
            <h3 style="margin:1rem 0 .3rem">Pointed at by</h3>
            @foreach ($incoming as $key)<div class="fact-row"><span class="mono text-sm"><a href="{{ route('tables.structure', [$database, $key['table']]) }}">{{ $key['table'] }}</a>.{{ implode(', ', $key['columns']) }}</span></div>@endforeach
        @endif
    </section>
</div>
@endif

@if ($triggers !== [])
<section class="card">
    <h2>Triggers <span class="count">{{ count($triggers) }}</span></h2>
    @foreach ($triggers as $trigger)<details class="log"><summary><span class="mono">{{ $trigger['name'] }}</span> <span class="muted text-sm">{{ strtolower($trigger['timing'].' '.$trigger['event']) }}</span></summary><pre class="raw">{{ $trigger['statement'] }}</pre></details>@endforeach
</section>
@endif

@if ($create !== null)
<section class="card"><div class="card-head"><h2>SQL</h2><button type="button" class="btn btn-sm" data-copy-from="#create-sql">Copy</button></div><pre class="raw" id="create-sql">{{ $create }}</pre></section>
@endif

@if ($owns)
<section class="card">
    <h2>Table</h2>
    <form method="POST" action="{{ route('tables.update', [$database, $table['name']]) }}">
        @csrf @method('PUT')
        <div class="form-grid">
            <div class="field"><label for="rename">Name</label><input type="text" id="rename" name="name" value="{{ $table['name'] }}" class="input-mono" maxlength="64" required></div>
            <div class="field"><label for="recomment">Comment</label><input type="text" id="recomment" name="comment" value="{{ $table['comment'] }}" maxlength="1024"></div>
        </div>
        <div class="form-actions"><button type="submit" class="btn">Save</button></div>
    </form>
    <div class="setting-row">
        <div><h3>Upkeep</h3><p class="muted text-sm">{{ $table['engine'] }}, {{ $table['collation'] }}, {{ Format::bytes($table['size']) }}. Analyze refreshes what the server knows about the rows; optimize gives back the room of deleted ones, and takes a while on a large table.</p></div>
        <span class="actions">@foreach (['check' => 'Check', 'analyze' => 'Analyze', 'optimize' => 'Optimize'] as $action => $label)<form method="POST" action="{{ route('tables.maintain', [$database, $table['name']]) }}" class="inline-form">@csrf<input type="hidden" name="action" value="{{ $action }}"><button type="submit" class="btn btn-sm">{{ $label }}</button></form>@endforeach</span>
    </div>
</section>
@endif
@if ($browser->owns())
<section class="card danger-zone">
    <h2>Danger zone</h2>
    @if ($table['kind'] === 'table')
    <div class="danger-row">
        <div><h3>Empty the table</h3><p>Every row goes. The structure stays, and the counter starts again from 1.</p></div>
        <form method="POST" action="{{ route('tables.truncate', [$database, $table['name']]) }}" data-confirm="Every row of {{ $table['name'] }} is deleted for good, unless there is a backup." data-confirm-title="Empty {{ $table['name'] }}?" data-confirm-label="Empty it" data-confirm-type="{{ $table['name'] }}" data-confirm-danger>@csrf<input type="hidden" name="confirm" value="{{ $table['name'] }}"><button type="submit" class="btn btn-danger">Empty</button></form>
    </div>
    @endif
    <div class="danger-row">
        <div><h3>Delete the {{ $table['kind'] }}</h3><p>{{ $table['kind'] === 'table' ? 'The table goes with its rows.' : 'The rows it shows stay in their tables.' }}</p></div>
        <form method="POST" action="{{ route('tables.destroy', [$database, $table['name']]) }}" data-confirm="{{ $table['name'] }} is deleted for good, unless there is a backup." data-confirm-title="Delete {{ $table['name'] }}?" data-confirm-label="Delete" data-confirm-type="{{ $table['name'] }}" data-confirm-danger>@csrf @method('DELETE')<input type="hidden" name="confirm" value="{{ $table['name'] }}"><button type="submit" class="btn btn-danger">Delete</button></form>
    </div>
</section>
@endif

@if ($owns)
@include('tables.partials.types')
<dialog id="index-dialog" aria-labelledby="index-title"><form method="POST" action="{{ route('indexes.store', [$database, $table['name']]) }}">@csrf
    <div class="dialog-body"><h2 class="dialog-title" id="index-title">New index</h2>
        <div class="field" style="margin-top:1rem"><label for="index-type">Kind</label><select id="index-type" name="type"><option value="index">Index — finds rows faster</option><option value="unique">Unique — and allows no duplicates</option><option value="fulltext">Full text — searches words</option>@unless (isset($indexes['PRIMARY']))<option value="primary">Primary key</option>@endunless</select></div>
        <div class="field"><span class="field-label">Columns, in order</span><div class="pick" data-ordered-pick>@foreach (array_keys($columns) as $name)<label class="pick-option"><input type="checkbox" name="columns[]" value="{{ $name }}"><span>{{ $name }}</span></label>@endforeach</div></div>
        <div class="field"><label for="index-name">Name <span class="muted text-sm">— empty: from the columns</span></label><input type="text" id="index-name" name="name" class="input-mono" maxlength="64"></div>
    </div>
    <div class="dialog-actions"><button type="button" class="btn" data-dialog-close>Cancel</button><button type="submit" class="btn btn-primary">Add the index</button></div>
</form></dialog>
<dialog id="foreign-dialog" aria-labelledby="foreign-title"><form method="POST" action="{{ route('foreign-keys.store', [$database, $table['name']]) }}">@csrf
    <div class="dialog-body"><h2 class="dialog-title" id="foreign-title">New foreign key</h2>
        <div class="form-grid" style="margin-top:1rem">
            <div class="field"><label for="fk-column">Column</label><select id="fk-column" name="column">@foreach (array_keys($columns) as $name)<option>{{ $name }}</option>@endforeach</select></div>
            <div class="field"><label for="fk-to">Points at the table</label><select id="fk-to" name="to">@foreach ($tableNames as $name)<option>{{ $name }}</option>@endforeach</select></div>
            <div class="field"><label for="fk-to-column">Its column</label><input type="text" id="fk-to-column" name="to_column" value="id" class="input-mono" required></div>
            <div class="field"><label for="fk-delete">When that row is deleted</label><select id="fk-delete" name="on_delete"><option value="RESTRICT">It cannot be</option><option value="CASCADE">Rows here go too</option><option value="SET NULL">Set NULL here</option></select></div>
            <input type="hidden" name="on_update" value="CASCADE">
        </div>
    </div>
    <div class="dialog-actions"><button type="button" class="btn" data-dialog-close>Cancel</button><button type="submit" class="btn btn-primary">Add the foreign key</button></div>
</form></dialog>
@endif
@endsection

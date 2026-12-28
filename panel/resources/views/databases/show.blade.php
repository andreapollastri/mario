@extends('layouts.database', ['tab' => 'data'])

@use('App\Support\Format')

@section('actions')
    <a href="{{ route('databases.diagram', $database) }}" class="btn">Diagram</a>
    <details class="menu">
        <summary class="btn">Export</summary>
        <div class="menu-panel">
            @unless ($browser->masked())<a href="{{ route('databases.export', $database) }}" class="menu-item">SQL, compressed</a>@endunless
            <a href="{{ route('databases.export', [$database, 'anonymize' => 1]) }}" class="menu-item">SQL, without personal data</a>
        </div>
    </details>
    @if ($browser->owns())<button type="button" class="btn btn-primary" data-toggle="#new-table" aria-expanded="false">New table</button>@endif
@endsection

@section('database')
@if ($browser->owns())
<form method="POST" action="{{ route('tables.store', $database) }}" class="card" id="new-table" @unless ($errors->any()) hidden @endunless>
    @csrf
    <h2>New table</h2>
    <div class="form-grid">
        <div class="field"><label for="table-name">Name</label><input type="text" id="table-name" name="name" value="{{ old('name') }}" class="input-mono" maxlength="64" required autocomplete="off" spellcheck="false">@error('name') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="table-comment">Comment</label><input type="text" id="table-comment" name="comment" value="{{ old('comment') }}" maxlength="1024"></div>
    </div>
    <div class="stack" style="margin-bottom:1rem; gap:1.25rem">
        <label class="checkbox-inline"><input type="checkbox" name="id" value="1" @checked(old('_token') === null || old('id'))> <span><code>id</code>, counting up</span></label>
        <label class="checkbox-inline"><input type="checkbox" name="timestamps" value="1" @checked(old('timestamps'))> <span><code>created_at</code> and <code>updated_at</code></span></label>
    </div>
    <div class="table-wrap">
    <table class="rules" data-column-rows>
        <thead><tr><th>Column</th><th>Type</th><th>NULL</th></tr></thead>
        <tbody>
        @foreach ((array) old('columns', [[], [], []]) as $i => $column)
            <tr>
                <td><input type="text" name="columns[{{ $i }}][name]" value="{{ $column['name'] ?? '' }}" class="input-mono input-sm" maxlength="64" aria-label="Column name" autocomplete="off" spellcheck="false"></td>
                <td><input type="text" name="columns[{{ $i }}][type]" value="{{ $column['type'] ?? 'varchar(255)' }}" class="input-mono input-sm" list="types" aria-label="Type" autocomplete="off" spellcheck="false"></td>
                <td><input type="checkbox" name="columns[{{ $i }}][nullable]" value="1" @checked($column['nullable'] ?? false) aria-label="Can be NULL"></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @include('tables.partials.types')
    @error('type') <p class="field-error">{{ $message }}</p> @enderror
    @error('columns') <p class="field-error">{{ $message }}</p> @enderror
    <div class="form-actions"><button type="submit" class="btn btn-primary">Create the table</button><button type="button" class="btn" data-add-column>Another column</button></div>
</form>
@endif

<section class="card card-flush">
    @if ($tables === [])
        <div class="empty">
            <h3>No tables yet</h3>
            <p>{{ $browser->owns() ? 'Let your application create them, make one here, or restore a dump from the Backups tab.' : 'They show here as soon as somebody creates them.' }}</p>
            @if ($browser->owns())<a href="{{ route('databases.connect', $database) }}" class="btn">How to connect</a> <a href="{{ route('databases.backups', $database) }}#upload" class="btn">Upload a dump</a>@endif
        </div>
    @else
        <div class="card-head">
            <h2>Tables <span class="count">{{ count($tables) }}</span></h2>
            @if (count($tables) > 6)<input type="search" class="input-sm" placeholder="Filter…" aria-label="Filter tables" data-filter-table="#tables">@endif
        </div>
        <div class="table-wrap">
        <table id="tables">
            <thead><tr><th>Name</th><th class="col-num">Rows</th><th class="col-num">Size</th><th class="hide-sm">Engine</th><th class="hide-sm">Changed</th><th class="col-actions"><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
            @foreach ($tables as $name => $table)
                <tr data-filter-value="{{ $name }}">
                    <td><a href="{{ route('tables.show', [$database, $name]) }}" class="cell-main mono">{{ $name }}</a>@if ($table['kind'] !== 'table') <span class="badge badge-muted">{{ $table['kind'] }}</span>@endif @if ($table['comment'] && $table['kind'] === 'table')<span class="cell-sub">{{ $table['comment'] }}</span>@endif</td>
                    <td class="col-num muted" @if ($table['rows'] !== null) title="About {{ number_format($table['rows']) }}" @endif>{{ $table['rows'] === null ? '—' : Format::count($table['rows']) }}</td>
                    <td class="col-num muted">{{ $table['kind'] === 'table' ? Format::bytes($table['size']) : '—' }}</td>
                    <td class="muted text-sm hide-sm">{{ $table['engine'] ?? '—' }}</td>
                    <td class="muted text-sm hide-sm">{{ $table['updated'] ? \Illuminate\Support\Carbon::parse($table['updated'])->diffForHumans() : '—' }}</td>
                    <td class="col-actions"><span class="actions"><a href="{{ route('tables.structure', [$database, $name]) }}" class="btn btn-sm btn-ghost">Structure</a></span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    @endif
</section>

@if ($routines !== [])
<section class="card card-flush">
    <div class="card-head"><h2>Routines and events <span class="count">{{ count($routines) }}</span></h2></div>
    <div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>Kind</th><th>Returns</th></tr></thead>
        <tbody>@foreach ($routines as $routine)<tr><td class="mono">{{ $routine['name'] }}</td><td class="muted text-sm">{{ $routine['kind'] }}</td><td class="muted text-sm mono">{{ $routine['returns'] ?: '—' }}</td></tr>@endforeach</tbody>
    </table></div>
</section>
@endif
@endsection

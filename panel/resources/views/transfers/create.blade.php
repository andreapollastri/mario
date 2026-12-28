@extends('layouts.app')

@use('App\Support\Format')

@section('title', ucfirst($direction).' — '.config('app.name'))
@section('crumbs')<a href="{{ route('transfers.index') }}">Transfers</a><span class="sep">/</span><span>{{ ucfirst($direction) }}</span>@endsection

@section('content')
@php($import = $direction === 'import')
<div class="page-head"><div><h1 class="page-title">{{ $import ? 'Import a database' : 'Export a database' }}</h1><p class="page-sub">{{ $import ? 'From another server to this one. The other server is only read.' : 'From this server to another one, which must let this server in.' }}</p></div></div>
<nav class="subtabs" aria-label="Direction"><a href="{{ route('transfers.create', array_filter(['connection' => $connection?->id])) }}" @class(['subtab', 'is-active' => $import])>Import</a><a href="{{ route('transfers.create', array_filter(['direction' => 'export', 'connection' => $connection?->id])) }}" @class(['subtab', 'is-active' => ! $import])>Export</a></nav>
@include('partials.remote-picker', ['route' => route('transfers.create'), 'extra' => $import ? [] : ['direction' => 'export']])
@if ($connection && $remote !== null)
<form method="POST" action="{{ route('transfers.store') }}" class="card" data-confirm="{{ $import ? 'What the database here holds is replaced; a copy of it is made first.' : 'What the database on '.$connection->name.' holds is replaced.' }}" data-confirm-title="{{ $import ? 'Import?' : 'Export?' }}" data-confirm-label="{{ $import ? 'Import' : 'Export' }}">
    @csrf<input type="hidden" name="direction" value="{{ $direction }}"><input type="hidden" name="connection_id" value="{{ $connection->id }}">
    <h2>{{ $import ? 'What, and where' : 'What, and where' }}</h2>
    <div class="form-grid">
        @if ($import)
        <div class="field"><label for="remote">Database on {{ $connection->name }}</label><select id="remote" name="remote_database" required data-suggest="#new-database">@foreach ($remote as $item)<option value="{{ $item['name'] }}" @selected(old('remote_database') === $item['name'])>{{ $item['name'] }} — {{ $item['tables'] }} tables, {{ Format::bytes($item['size']) }}</option>@endforeach</select></div>
        <div class="field"><label for="database">Into</label><select id="database" name="database"><option value="">A new database</option>@foreach ($databases as $item) @continue($item->isMirror())<option value="{{ $item->name }}" @selected(old('database') === $item->name)>{{ $item->name }}</option>@endforeach</select>@error('database') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field" data-show-if="database="><label for="new-database">Its name</label><input type="text" id="new-database" name="new_database" value="{{ old('new_database', isset($remote[0]) ? strtolower(preg_replace('/[^A-Za-z0-9_-]+/', '_', $remote[0]['name'])) : '') }}" class="input-mono" maxlength="63" autocomplete="off" autocapitalize="none" spellcheck="false">@error('new_database') <p class="field-error">{{ $message }}</p> @enderror</div>
        @else
        <div class="field"><label for="database">Database here</label><select id="database" name="database" required>@foreach ($databases as $item)<option value="{{ $item->name }}" @selected(old('database') === $item->name)>{{ $item->name }}</option>@endforeach</select>@error('database') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="remote">Into, on {{ $connection->name }}</label><input type="text" id="remote" name="remote_database" value="{{ old('remote_database') }}" class="input-mono" list="remotes" maxlength="64" required autocomplete="off" spellcheck="false"><datalist id="remotes">@foreach ($remote as $item)<option value="{{ $item['name'] }}">{{ $item['tables'] }} tables</option>@endforeach</datalist><p class="field-hint">One that exists, or a new one if the user of the connection may create it.</p>@error('remote_database') <p class="field-error">{{ $message }}</p> @enderror</div>
        @endif
    </div>
    <div class="stack">
        @unless ($import)<label class="checkbox-inline"><input type="checkbox" name="anonymize" value="1" @checked(old('anonymize'))> Replace personal data</label>@endunless
        <label class="checkbox-inline"><input type="checkbox" name="tables_only" value="1" @checked(old('tables_only'))> Tables only: no views, routines, triggers and events</label>
        <label class="checkbox-inline"><input type="checkbox" name="repeat" value="1" @checked(old('repeat'))> Repeat it</label>
        <span data-show-if="repeat=1">@include('partials.interval-fields', ['minutes' => 1440])</span>
    </div>
    @error('interval') <p class="field-error">{{ $message }}</p> @enderror
    <div class="form-actions"><button type="submit" class="btn btn-primary">{{ $import ? 'Import' : 'Export' }}</button></div>
</form>
@endif
@endsection

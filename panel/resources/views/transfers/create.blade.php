@extends('layouts.app')

@use('App\Support\Format')

@section('title', ucfirst($direction).' — '.config('app.name'))
@section('crumbs')<a href="{{ route('transfers.index') }}">Transfers</a><span class="sep">/</span><span>{{ ucfirst($direction) }}</span>@endsection

@section('content')
@php($import = $direction === 'import')
<div class="page-head"><div><h1 class="page-title">{{ $import ? 'Import a database' : 'Export a database' }}</h1><p class="page-sub">{{ $import ? 'Read from another server and write to a new or existing database here.' : 'Read a local database and write to a database on another server.' }}</p></div></div>
<nav class="subtabs" aria-label="Direction"><a href="{{ route('transfers.create', array_filter(['connection' => $connection?->id])) }}" @class(['subtab', 'is-active' => $import])>Import to this server</a><a href="{{ route('transfers.create', array_filter(['direction' => 'export', 'connection' => $connection?->id])) }}" @class(['subtab', 'is-active' => ! $import])>Export to another server</a></nav>
@include('partials.remote-picker', ['route' => route('transfers.create'), 'extra' => $import ? [] : ['direction' => 'export'], 'pickerTitle' => $import ? '1. Source server' : '1. Destination server'])
@if ($connection && $remote !== null)
<form method="POST" action="{{ route('transfers.store') }}" class="card" data-confirm="{{ $import ? 'Mario replaces the local contents after backing up any existing data.' : 'Tables with matching names on '.$connection->name.' will be overwritten. Other tables stay in place.' }}" data-confirm-title="{{ $import ? 'Import?' : 'Export?' }}" data-confirm-label="{{ $import ? 'Import' : 'Export' }}">
    @csrf<input type="hidden" name="direction" value="{{ $direction }}"><input type="hidden" name="connection_id" value="{{ $connection->id }}">
    <h2>2. Source and destination</h2>
    <div class="form-grid">
        @if ($import)
        <div class="field"><label for="remote">From · {{ $connection->name }}</label><select id="remote" name="remote_database" required data-suggest="#new-database">@foreach ($remote as $item)<option value="{{ $item['name'] }}" @selected(old('remote_database') === $item['name'])>{{ $item['name'] }} — {{ $item['tables'] }} tables, {{ Format::bytes($item['size']) }}</option>@endforeach</select></div>
        <div class="field"><label for="database">To · This server</label><select id="database" name="database"><option value="">A new database</option>@foreach ($databases as $item) @continue($item->isMirror())<option value="{{ $item->name }}" @selected(old('database') === $item->name)>{{ $item->name }}</option>@endforeach</select>@error('database') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field" data-show-if="database="><label for="new-database">New database name</label><input type="text" id="new-database" name="new_database" value="{{ old('new_database', isset($remote[0]) ? strtolower(preg_replace('/[^A-Za-z0-9_-]+/', '_', $remote[0]['name'])) : '') }}" class="input-mono" maxlength="63" autocomplete="off" autocapitalize="none" spellcheck="false">@error('new_database') <p class="field-error">{{ $message }}</p> @enderror</div>
        @else
        <div class="field"><label for="database">From · This server</label><select id="database" name="database" required>@foreach ($databases as $item)<option value="{{ $item->name }}" @selected(old('database') === $item->name)>{{ $item->name }}</option>@endforeach</select>@error('database') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="remote">To · {{ $connection->name }}</label><input type="text" id="remote" name="remote_database" value="{{ old('remote_database') }}" class="input-mono" list="remotes" maxlength="64" required autocomplete="off" spellcheck="false"><datalist id="remotes">@foreach ($remote as $item)<option value="{{ $item['name'] }}">{{ $item['tables'] }} tables</option>@endforeach</datalist><p class="field-hint">Select an existing database or enter a new name if the remote account can create databases.</p>@error('remote_database') <p class="field-error">{{ $message }}</p> @enderror</div>
        @endif
    </div>
    <div class="plan-step transfer-options">
        <h3>3. Transfer options</h3>
        @unless ($import)<label class="checkbox-inline"><input type="checkbox" name="anonymize" value="1" @checked(old('anonymize'))> Replace personal data</label>@endunless
        <label class="checkbox-inline"><input type="checkbox" name="tables_only" value="1" @checked(old('tables_only'))> Tables only for this run (skip views, routines, triggers and events)</label>
        <label class="checkbox-inline"><input type="checkbox" name="repeat" value="1" @checked(old('repeat'))> Repeat this transfer</label>
        <div data-show-if="repeat=1">
            <div class="form-row">@include('partials.interval-fields', ['minutes' => 1440])</div>
            <p class="field-hint" data-show-if="tables_only=1">Tables only applies to the first run. Later runs also include views, routines, triggers and events.</p>
            <p class="field-hint">The first transfer starts now. Manage future runs in Transfers → Recurring transfers.</p>
        </div>
    </div>
    @error('interval') <p class="field-error">{{ $message }}</p> @enderror
    <p class="notice notice-warn">{{ $import ? 'Each import replaces the local contents. Mario first saves a safety copy if the database contains data.' : 'Tables with matching names on '.$connection->name.' will be overwritten. Other tables stay in place.' }}</p>
    <div class="form-actions"><button type="submit" class="btn btn-primary">{{ $import ? 'Import' : 'Export' }}</button></div>
</form>
@endif
@endsection

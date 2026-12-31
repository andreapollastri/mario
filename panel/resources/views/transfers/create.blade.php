@extends('layouts.app')

@use('App\Copies\Replacement')
@use('App\Support\Format')

@section('title', ucfirst($direction).' — '.config('app.name'))
@section('crumbs')<a href="{{ route('transfers.index') }}">Transfers</a><span class="sep">/</span><span>{{ ucfirst($direction) }}</span>@endsection

@section('content')
@php($import = $direction === 'import')
<div class="page-head">
    <div><h1 class="page-title">{{ $import ? 'Import a database' : 'Export a database' }}</h1><p class="page-sub">{{ $import ? 'From another server to this one.' : 'From this server to another one.' }}</p></div>
    <div class="page-actions"><a class="btn" href="{{ route('transfers.create', array_filter(['direction' => $import ? 'export' : null, 'connection' => $connection?->id])) }}">{{ $import ? 'Export instead' : 'Import instead' }}</a></div>
</div>
@include('partials.remote-picker', ['route' => route('transfers.create'), 'extra' => $import ? [] : ['direction' => 'export'], 'pickerTitle' => $import ? '1. Which server is it on?' : '1. Which server does it go to?'])
@if ($connection && $remote !== null)
@if ($import && $remote === [])
    <section class="card empty"><h3>No databases there</h3><p>The user of {{ $connection->name }} sees no database: check what it is allowed to read.</p></section>
@else
<form method="POST" action="{{ route('transfers.store') }}" class="card" @if ($import) data-confirm-unless="database=" @endif data-confirm="{{ $import ? 'What the database here holds now is replaced. Mario copies it first.' : 'Tables with the same name on '.$connection->name.' are replaced, and Mario keeps no copy of them.' }}" data-confirm-title="{{ $import ? 'Replace it?' : 'Export?' }}" data-confirm-label="{{ $import ? 'Import' : 'Export' }}">
    @csrf<input type="hidden" name="direction" value="{{ $direction }}"><input type="hidden" name="connection_id" value="{{ $connection->id }}">
    <h2>2. What goes where?</h2>
    <div class="form-grid">
        @if ($import)
        <div class="field"><label for="remote">From {{ $connection->name }}</label><select id="remote" name="remote_database" required data-suggest="#new-database">@foreach ($remote as $item)<option value="{{ $item['name'] }}" @selected(old('remote_database') === $item['name'])>{{ $item['name'] }} — {{ Format::many((int) $item['tables'], 'table') }}, {{ Format::bytes($item['size']) }}</option>@endforeach</select>@error('remote_database') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="database">Into</label><select id="database" name="database"><option value="">A new database</option>@foreach ($databases as $item) @continue($item->isMirror())<option value="{{ $item->name }}" @selected(old('database') === $item->name)>{{ $item->name }} — replaced</option>@endforeach</select>@error('database') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field" data-show-if="database="><label for="new-database">Name of the new database</label><input type="text" id="new-database" name="new_database" value="{{ old('new_database', isset($remote[0]) ? strtolower(preg_replace('/[^A-Za-z0-9_-]+/', '_', $remote[0]['name'])) : '') }}" class="input-mono" maxlength="63" autocomplete="off" autocapitalize="none" spellcheck="false">@error('new_database') <p class="field-error">{{ $message }}</p> @enderror</div>
        @else
        <div class="field"><label for="database">From this server</label><select id="database" name="database" required>@foreach ($databases as $item)<option value="{{ $item->name }}" @selected(old('database') === $item->name)>{{ $item->name }}</option>@endforeach</select>@error('database') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="remote">Into, on {{ $connection->name }}</label><input type="text" id="remote" name="remote_database" value="{{ old('remote_database') }}" class="input-mono" list="remotes" maxlength="64" required autocomplete="off" spellcheck="false"><datalist id="remotes">@foreach ($remote as $item)<option value="{{ $item['name'] }}">{{ Format::many((int) $item['tables'], 'table') }}</option>@endforeach</datalist><p class="field-hint">One that is there, or a new name if the user of that server can create databases.</p>@error('remote_database') <p class="field-error">{{ $message }}</p> @enderror</div>
        @endif
    </div>
    @if ($import)
        <p class="notice" data-show-if="database=">A new database is made: nothing else changes.</p>
        <p class="notice notice-warn" data-show-unless="database=">That database becomes what the other one is. What it holds now is copied first, and the copy stays among its backups for {{ Replacement::SAFETY_DAYS }} days.</p>
    @else
        <p class="notice notice-warn">On {{ $connection->name }}, tables with the same name are replaced and the others stay. Mario makes no copy there.</p>
    @endif

    <div class="plan-step transfer-options">
        <h3>3. Once, or again and again?</h3>
        <fieldset class="seg">
            <label class="seg-option"><input type="radio" name="repeat" value="0" @checked(! old('repeat'))><strong>Once</strong><span>It starts now, and that is all.</span></label>
            <label class="seg-option"><input type="radio" name="repeat" value="1" @checked(old('repeat'))><strong>On a schedule</strong><span>It starts now, then does the same at each interval.</span></label>
        </fieldset>
        <div data-show-if="repeat=1" class="form-row">@include('partials.interval-fields', ['minutes' => 1440])</div>
        <p class="field-hint" data-show-if="repeat=1">The time counts from now: with “Every day”, it runs each day at about this time.</p>
        @error('interval') <p class="field-error">{{ $message }}</p> @enderror
        @unless ($import)<label class="check"><input type="checkbox" name="anonymize" value="1" @checked(old('anonymize'))><span>Replace personal data<small>Names, emails and the rest become invented ones before they leave, as the Anonymization tab of the database says.</small></span></label>@endunless
        <label class="check"><input type="checkbox" name="tables_only" value="1" @checked(old('tables_only'))><span>Tables only<small>Without views, routines, triggers and events: for when they do not work on the other side.</small></span></label>
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">{{ $import ? 'Import' : 'Export' }}</button><a href="{{ route('transfers.index') }}" class="btn btn-ghost">Cancel</a></div>
</form>
@endif
@endif
@endsection

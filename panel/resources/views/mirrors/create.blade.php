@extends('layouts.app')

@use('App\Support\Format')

@section('title', 'New mirror — '.config('app.name'))
@section('crumbs')<a href="{{ route('transfers.index') }}">Transfers</a><span class="sep">/</span><a href="{{ route('mirrors.index') }}">Mirrors</a><span class="sep">/</span><span>New</span>@endsection

@section('content')
<div class="page-head"><div><h1 class="page-title">New mirror</h1><p class="page-sub">A copy nobody can write to, that refreshes itself and keeps its history.</p></div></div>
@include('partials.remote-picker', ['route' => route('mirrors.create'), 'pickerTitle' => '1. Where is the database?', 'here' => $local])
@if ($local || ($connection && $remote !== null))
@if (($local ? $databases->all() : $remote) === [])
    <section class="card empty"><h3>No databases there</h3><p>{{ $local ? 'Create or import a database first.' : 'The user of '.$connection->name.' sees no database: check what it is allowed to read.' }}</p></section>
@else
@php($first = $local ? $databases->first()->name.'_mirror' : strtolower(preg_replace('/[^A-Za-z0-9_-]+/', '_', $remote[0]['name'])))
<form method="POST" action="{{ route('mirrors.store-remote') }}" class="card" data-schedule>
    @csrf @if (! $local)<input type="hidden" name="connection_id" value="{{ $connection->id }}">@endif
    <h2>2. What does it copy, and what is it called?</h2>
    <div class="form-grid">
        @if ($local)
        <div class="field"><label for="source">Database of this server</label><select id="source" name="source" required data-suggest="#mirror-name" data-suggest-end="_mirror">@foreach ($databases as $item)<option value="{{ $item->name }}" @selected(old('source') === $item->name)>{{ $item->name }} — {{ Format::bytes((int) $item->size) }}</option>@endforeach</select>@error('source') <p class="field-error">{{ $message }}</p> @enderror</div>
        @else
        <div class="field"><label for="remote">Database on {{ $connection->name }}</label><select id="remote" name="remote_database" required data-suggest="#mirror-name">@foreach ($remote as $item)<option value="{{ $item['name'] }}" @selected(old('remote_database') === $item['name'])>{{ $item['name'] }} — {{ Format::many((int) $item['tables'], 'table') }}, {{ Format::bytes($item['size']) }}</option>@endforeach</select></div>
        @endif
        <div class="field"><label for="mirror-name">Name of the mirror</label><input type="text" id="mirror-name" name="name" value="{{ old('name', mb_substr($first, 0, 63)) }}" class="input-mono" maxlength="63" required autocomplete="off" autocapitalize="none" spellcheck="false">@error('name') <p class="field-error">{{ $message }}</p> @enderror</div>
    </div>
    <div class="plan-step">
        <h3>3. When does it refresh?</h3>
        <p class="card-sub">Each time the mirror becomes what the source is at that moment. The version stays in its history too, to look at or to take back.</p>
        @include('partials.rules', ['verb' => 'Refresh it', 'keeps' => 'and keep each version for', 'thing' => 'version'])
    </div>
    <div class="plan-step">
        <h3>4. Who reads it?</h3>
        <label class="check"><input type="checkbox" name="anonymize" value="1" @checked(old('anonymize'))><span>Replace personal data<small>Names, emails and the rest become invented ones before they are written in the mirror. {{ $local ? 'The Anonymization tab of the source says which columns, and with what.' : 'The Anonymization tab of the mirror says which columns, and with what.' }}</small></span></label>
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Create and fill it</button><a href="{{ route('mirrors.index') }}" class="btn btn-ghost">Cancel</a></div>
</form>
@endif
@endif
@include('mirrors.how')
@endsection

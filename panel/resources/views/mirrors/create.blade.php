@extends('layouts.app')

@use('App\Support\Format')

@section('title', 'Mirror another server — '.config('app.name'))
@section('crumbs')<a href="{{ route('databases.index') }}">Databases</a><span class="sep">/</span><span>Mirror another server</span>@endsection

@section('content')
<div class="page-head"><div><h1 class="page-title">Mirror another server</h1><p class="page-sub">A read-only copy, here, of a database that lives elsewhere. It refreshes itself and keeps its history. To mirror a database of this server, use its Mirrors tab.</p></div></div>
@include('partials.remote-picker', ['route' => route('mirrors.create')])
@if ($connection && $remote !== null)
<form method="POST" action="{{ route('mirrors.store-remote') }}" class="card">
    @csrf<input type="hidden" name="connection_id" value="{{ $connection->id }}">
    <h2>Mirror</h2>
    <div class="form-grid">
        <div class="field"><label for="remote">Database on {{ $connection->name }}</label><select id="remote" name="remote_database" required data-suggest="#mirror-name">@foreach ($remote as $item)<option value="{{ $item['name'] }}" @selected(old('remote_database') === $item['name'])>{{ $item['name'] }} — {{ $item['tables'] }} tables, {{ Format::bytes($item['size']) }}</option>@endforeach</select></div>
        <div class="field"><label for="mirror-name">Name here</label><input type="text" id="mirror-name" name="name" value="{{ old('name', isset($remote[0]) ? strtolower(preg_replace('/[^A-Za-z0-9_-]+/', '_', $remote[0]['name'])) : '') }}" class="input-mono" maxlength="63" required autocomplete="off" autocapitalize="none" spellcheck="false">@error('name') <p class="field-error">{{ $message }}</p> @enderror</div>
    </div>
    @include('partials.rules')
    <label class="toggle-row"><span><strong>Replace personal data</strong><br><span class="muted text-sm">Before it is written here. Which columns, and with what, is on the Anonymization tab of the mirror.</span></span><input type="checkbox" name="anonymize" value="1" @checked(old('anonymize'))></label>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Create the mirror</button></div>
</form>
@endif
@endsection

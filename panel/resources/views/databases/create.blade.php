@extends('layouts.app')

@use('App\MariaDb\Databases')
@use('App\MariaDb\Scope')

@section('title', 'New database — '.config('app.name'))
@section('crumbs')<a href="{{ route('databases.index') }}">Databases</a><span class="sep">/</span><span>New</span>@endsection

@section('content')
<div class="page-head"><div><h1 class="page-title">New database</h1><p class="page-sub">To bring one that exists: <a href="{{ route('transfers.create') }}">import it from another server</a>, or create it here and import its dump, a .zip included.</p></div></div>

<form method="POST" action="{{ route('databases.store') }}">
    @csrf
    <section class="card">
        <h2>Database</h2>
        <div class="form-grid">
            <div class="field">
                <label for="name">Name</label>
                <input type="text" id="name" name="name" value="{{ old('name') }}" class="input-mono" placeholder="shop" required maxlength="63" autocomplete="off" autocapitalize="none" spellcheck="false" autofocus data-suggest="#user_name">
                @error('name') <p class="field-error">{{ $message }}</p> @else <p class="field-hint">Lowercase letters, digits, dashes, underscores.</p> @enderror
            </div>
            <div class="field">
                <label for="note">Note <span class="muted text-sm">— what it is for</span></label>
                <input type="text" id="note" name="note" value="{{ old('note') }}" maxlength="255">
            </div>
            <div class="field">
                <label for="collation">Text</label>
                <select id="collation" name="collation">
                    @foreach (Databases::CHARSETS as $value => $label)<option value="{{ $value }}" @selected(old('collation') === $value)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="field">
                <label for="limit_value">Size limit <span class="muted text-sm">— empty: none</span></label>
                <div class="input-group">
                    <input type="number" id="limit_value" name="limit_value" value="{{ old('limit_value') }}" min="0.001" step="any">
                    <select name="limit_unit" aria-label="Unit">@foreach (['MB', 'GB', 'TB'] as $unit)<option @selected(old('limit_unit', 'GB') === $unit)>{{ $unit }}</option>@endforeach</select>
                </div>
            </div>
        </div>
    </section>

    <section class="card">
        <h2>User</h2>
        <div class="form-grid">
            <div class="field field-wide">
                <fieldset class="seg">
                    <label class="seg-option"><input type="radio" name="user" value="new" @checked(old('user', 'new') === 'new')><strong>Create a user for it</strong><span>The password shows on the next page, once.</span></label>
                    <label class="seg-option"><input type="radio" name="user" value="none" @checked(old('user') === 'none')><strong>Not now</strong><span>Add one later, or one that exists already.</span></label>
                </fieldset>
            </div>
            <div class="field" data-show-if="user=new">
                <label for="user_name">User name</label>
                <input type="text" id="user_name" name="user_name" value="{{ old('user_name') }}" class="input-mono" maxlength="32" autocomplete="off" autocapitalize="none" spellcheck="false">
                @error('user_name') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="field" data-show-if="user=new">
                <label for="user_scope">It can</label>
                <select id="user_scope" name="user_scope">
                    @foreach (array_reverse(Scope::cases()) as $scope)<option value="{{ $scope->value }}" @selected(old('user_scope', 'full') === $scope->value)>{{ $scope->label() }} — {{ $scope->description() }}</option>@endforeach
                </select>
            </div>
        </div>
    </section>

    <section class="card">
        <h2>Access</h2>
        <div class="form-grid">
            @include('databases.partials.access-fields', ['access' => 'list', 'networks' => '', 'ip' => request()->ip()])
        </div>
    </section>

    <section class="card">
        <label class="toggle-row"><span><strong>Back it up every night</strong><br><span class="muted text-sm">Daily at 03:00 ({{ config('app.timezone') }}). Keep local copies for 7 days. After creation, open Backups to change the frequency or add an S3 or SFTP destination.</span></span><input type="checkbox" name="backups" value="1" @checked(old('_token') === null || old('backups'))></label>
        <div class="form-actions"><button type="submit" class="btn btn-primary">Create the database</button><a href="{{ route('databases.index') }}" class="btn">Cancel</a></div>
    </section>
</form>
@endsection

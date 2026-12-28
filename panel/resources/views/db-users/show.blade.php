@extends('layouts.app')

@use('App\MariaDb\Scope')
@use('App\Access\DbUsers')

@section('title', $dbUser->name.' — '.config('app.name'))
@section('crumbs')<a href="{{ route('db-users.index') }}">Database users</a><span class="sep">/</span><span>{{ $dbUser->name }}</span>@endsection

@section('content')
@php
    $isAdmin = auth()->user()->isAdmin();
    $new = session('new_db_user');
    $host = DbUsers::host();
    $port = (int) config('mario.engine.public_port');
    $first = $grants->first()?->database;
@endphp
<div class="page-head"><div><h1 class="page-title mono">{{ $dbUser->name }} @if ($dbUser->locked)<span class="badge badge-warn">locked</span>@endif</h1>@if ($dbUser->note)<p class="page-sub">{{ $dbUser->note }}</p>@endif</div></div>

@include('partials.new-db-user', ['database' => $first])
@if ($new && $first)
<section class="card"><h2>Copy into your application</h2>@include('partials.connect-snippets', ['dbName' => $first->name, 'user' => $new['name'], 'password' => $new['password'], 'tls' => $dbUser->require_tls])</section>
@endif

<form method="POST" action="{{ route('db-users.grants', $dbUser) }}" class="card">
    @csrf @method('PUT')
    <h2>Databases</h2>
    @if ($dbUser->all_scope)<p class="card-sub">It reaches every database: {{ strtolower(Scope::from($dbUser->all_scope)->label()) }}. What is set here can only add to that.</p>@endif
    @include('db-users.partials.grants', ['chosen' => $grants->mapWithKeys(fn ($grant) => [$grant->database->name => $grant->scope])->all()])
    <div class="form-actions"><button type="submit" class="btn btn-primary">Save the databases</button></div>
</form>

@if ($manages)
<form method="POST" action="{{ route('db-users.update', $dbUser) }}" class="card">
    @csrf @method('PUT')
    <h2>Account and limits</h2>
    <p class="card-sub">MariaDB enforces the limits itself, on each network the user comes from: over them, the application gets an error.</p>
    <div class="form-grid">
        <div class="field"><label for="note">Note</label><input type="text" id="note" name="note" value="{{ old('note', $dbUser->note) }}" maxlength="255"></div>
        <div class="field"><label for="max">Connections at once <span class="muted text-sm">— empty: no limit</span></label><input type="number" id="max" name="max_connections" value="{{ old('max_connections', $dbUser->max_connections) }}" min="1" max="100000"></div>
        <div class="field"><label for="max-seconds">A query can last <span class="muted text-sm">— empty: any time</span></label><div class="input-group"><input type="number" id="max-seconds" name="max_statement_seconds" value="{{ old('max_statement_seconds', $dbUser->max_statement_seconds) }}" min="0.1" max="86400" step="0.1"><span class="input-suffix">seconds</span></div>@error('max_statement_seconds')<p class="field-error">{{ $message }}</p>@enderror</div>
        <div class="field"><label for="max-queries">Queries an hour <span class="muted text-sm">— empty: no limit</span></label><input type="number" id="max-queries" name="max_queries_per_hour" value="{{ old('max_queries_per_hour', $dbUser->max_queries_per_hour) }}" min="1"></div>
        <div class="field"><label for="max-updates">Changes an hour <span class="muted text-sm">— empty: no limit</span></label><input type="number" id="max-updates" name="max_updates_per_hour" value="{{ old('max_updates_per_hour', $dbUser->max_updates_per_hour) }}" min="1"></div>
        <div class="field"><label for="max-hour">New connections an hour <span class="muted text-sm">— empty: no limit</span></label><input type="number" id="max-hour" name="max_connections_per_hour" value="{{ old('max_connections_per_hour', $dbUser->max_connections_per_hour) }}" min="1"></div>
        @if ($isAdmin)<div class="field"><label for="all">Every database, future ones included</label><select id="all" name="all_scope"><option value="">No</option>@foreach (Scope::cases() as $scope)<option value="{{ $scope->value }}" @selected(old('all_scope', $dbUser->all_scope) === $scope->value)>{{ $scope->label() }}</option>@endforeach</select></div>@endif
    </div>
    <label class="toggle-row"><span><strong>Encrypted connections only</strong><br><span class="muted text-sm">From outside this server. Turn it off only for an application that cannot use TLS.</span></span><input type="checkbox" name="require_tls" value="1" @checked($dbUser->require_tls)></label>
    <label class="toggle-row"><span><strong>Locked</strong><br><span class="muted text-sm">It cannot sign in. Nothing else changes: unlock it and it works as before.</span></span><input type="checkbox" name="locked" value="1" @checked($dbUser->locked)></label>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Save</button></div>
</form>

<section class="card">
    <h2>Password</h2>
    <p class="card-sub">Changed {{ $dbUser->password_changed_at?->diffForHumans() ?? 'never' }}. The old one stops working at once; open connections stay.</p>
    <form method="POST" action="{{ route('db-users.password', $dbUser) }}" class="form-row" data-confirm="Applications that use {{ $dbUser->name }} need the new password at their next connection." data-confirm-title="Change the password?" data-confirm-label="Change it">@csrf<input type="password" name="password" class="input-mono" minlength="12" maxlength="200" placeholder="Empty: Mario makes one" autocomplete="new-password" aria-label="New password"><button type="submit" class="btn">Set a new password</button></form>
    @error('password') <p class="field-error">{{ $message }}</p> @enderror
</section>
@else
<p class="notice"><span>This user also works on databases you do not manage: only an admin changes its password or deletes it.</span></p>
@endif

@if ($hosts !== [])
<details class="card"><summary><strong>On MariaDB</strong> <span class="muted text-sm">{{ count($hosts) }} {{ Str::plural('account', count($hosts)) }}</span></summary><p class="card-sub" style="margin-top:.6rem">MariaDB ties an account to where it signs in from: Mario keeps one for each network of its databases.</p><div class="stack">@foreach ($hosts as $value)<code>{{ $dbUser->name.'@'.$value }}</code>@endforeach</div></details>
@endif

@if ($manages)
<section class="card danger-zone"><h2>Danger zone</h2><div class="danger-row"><div><h3>Delete this user</h3><p>Applications that sign in with it stop working. The data stays.</p></div><form method="POST" action="{{ route('db-users.destroy', $dbUser) }}" data-confirm="Applications that sign in as {{ $dbUser->name }} stop working." data-confirm-title="Delete {{ $dbUser->name }}?" data-confirm-label="Delete the user" data-confirm-danger>@csrf @method('DELETE')<button type="submit" class="btn btn-danger">Delete</button></form></div></section>
@endif
@endsection

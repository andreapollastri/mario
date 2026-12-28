@extends('layouts.app')

@use('App\MariaDb\Scope')

@section('title', 'Database users — '.config('app.name'))
@section('crumbs')<span>Database users</span>@endsection

@section('content')
@php($isAdmin = auth()->user()->isAdmin())
<div class="page-head"><div><h1 class="page-title">Database users</h1><p class="page-sub">The accounts applications sign in to MariaDB with. The people of this panel are in Settings.</p></div>
    <div class="page-actions"><button type="button" class="btn btn-primary" data-toggle="#new-user" aria-expanded="{{ $errors->any() ? 'true' : 'false' }}">New user</button></div></div>

<form method="POST" action="{{ route('db-users.store') }}" class="card" id="new-user" @unless ($errors->any()) hidden @endunless>
    @csrf
    <h2>New user</h2>
    <div class="form-grid">
        <div class="field"><label for="name">Name</label><input type="text" id="name" name="name" value="{{ old('name') }}" class="input-mono" maxlength="32" required autocomplete="off" autocapitalize="none" spellcheck="false">@error('name') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="note">Note</label><input type="text" id="note" name="note" value="{{ old('note') }}" maxlength="255" placeholder="The shop, in production"></div>
        <div class="field"><label for="password">Password <span class="muted text-sm">— empty: Mario makes one</span></label><input type="password" id="password" name="password" class="input-mono" minlength="12" maxlength="200" autocomplete="new-password">@error('password') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="max">Connections at once <span class="muted text-sm">— empty: no limit</span></label><input type="number" id="max" name="max_connections" value="{{ old('max_connections') }}" min="1" max="100000"></div>
        <div class="field field-wide"><span class="field-label">Databases</span>@include('db-users.partials.grants', ['chosen' => []])</div>
        @if ($isAdmin)<div class="field"><label for="all">And every database, future ones included</label><select id="all" name="all_scope"><option value="">No</option>@foreach (Scope::cases() as $scope)<option value="{{ $scope->value }}" @selected(old('all_scope') === $scope->value)>{{ $scope->label() }}</option>@endforeach</select></div>@endif
        <div class="field field-wide"><label class="checkbox-inline"><input type="checkbox" name="require_tls" value="1" @checked(old('_token') === null || old('require_tls'))> Only over an encrypted connection, from outside this server</label></div>
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Create the user</button></div>
</form>

<section class="card card-flush">
    @if ($users->isEmpty())<div class="empty"><h3>No database users yet</h3><p>Every application gets its own, so you can change or close one without touching the others.</p></div>
    @else
    <div class="card-head"><h2>All <span class="count">{{ $users->count() }}</span></h2>@if ($users->count() > 8)<input type="search" class="input-sm" placeholder="Filter…" aria-label="Filter users" data-filter-table="#db-users">@endif</div>
    <div class="table-wrap"><table id="db-users"><thead><tr><th>Name</th><th>Databases</th><th class="hide-sm">Connection</th><th class="hide-sm">Password</th></tr></thead><tbody>
        @foreach ($users as $user)
        @php($grants = $user->grants->filter(fn ($grant) => $grant->database !== null && ($managed === null || in_array($grant->database_id, $managed, true)))->sortBy('database.name'))
        <tr data-filter-value="{{ $user->name }} {{ $user->note }} {{ $grants->pluck('database.name')->implode(' ') }}">
            <td><a href="{{ route('db-users.show', $user) }}" class="cell-main mono">{{ $user->name }}</a> @if ($user->locked)<span class="badge badge-warn">locked</span>@endif<span class="cell-sub">{{ $user->note }}</span></td>
            <td class="text-sm">@if ($user->all_scope)every database <span class="muted">{{ strtolower(Scope::from($user->all_scope)->label()) }}</span>@if ($grants->isNotEmpty()), @endif @endif @foreach ($grants->take(4) as $grant)<a href="{{ route('databases.access', $grant->database) }}">{{ $grant->database->name }}</a> <span class="muted">{{ strtolower(Scope::from($grant->scope)->label()) }}</span>{{ $loop->last ? '' : ', ' }}@endforeach @if ($grants->count() > 4)<span class="muted">and {{ $grants->count() - 4 }} more</span>@endif @if ($grants->isEmpty() && ! $user->all_scope)<span class="muted">none</span>@endif</td>
            <td class="muted text-sm hide-sm">{{ $user->require_tls ? 'encrypted' : 'any' }}{{ $user->max_connections ? ', up to '.$user->max_connections : '' }}</td>
            <td class="muted text-sm hide-sm">{{ $user->password_changed_at?->diffForHumans() }}</td>
        </tr>
        @endforeach
    </tbody></table></div>
    @endif
</section>
@endsection

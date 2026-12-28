@extends('layouts.settings')

@section('title', 'Users — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('settings.show') }}">Settings</a>
    <span class="sep">/</span>
    <span>Users</span>
@endsection

@section('settings')
<div class="page-head">
    <div>
        <h1 class="page-title">Users</h1>
        <p class="page-sub">Who can sign in. An <strong>admin</strong> does everything, users included. A <strong>user</strong> works in the databases assigned to them, each with a role: from looking at anonymized data to managing everything in it.</p>
    </div>
    <div class="page-actions">
        <a href="{{ route('users.create') }}" class="btn btn-primary">Add a user</a>
    </div>
</div>

<section class="card card-flush">
    <div class="card-head">
        <h2>Accounts <span class="count">{{ $users->count() }}</span></h2>
    </div>
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Name</th>
                <th>Role</th>
                <th>Databases</th>
                <th class="hide-sm">Second factor</th>
                <th class="col-actions"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody>
        @foreach ($users as $u)
            @php($assigned = collect($databases[$u->id] ?? []))
            <tr>
                <td>
                    <a href="{{ route('users.edit', $u) }}" class="cell-main">{{ $u->name }}</a>
                    <span class="cell-sub">{{ $u->email }}@if ($u->is($me)) · you @endif</span>
                </td>
                <td><span @class(['badge', 'badge-muted' => ! $u->isAdmin()])>{{ $roles[$u->role] ?? $u->role }}</span></td>
                <td class="text-sm">
                    @if ($u->isAdmin())
                        <span class="muted">All</span>
                    @elseif ($assigned->isEmpty())
                        <span class="muted">None yet</span>
                    @else
                        @foreach ($assigned->take(3) as $membership){{ $membership->name }} <span class="muted">{{ strtolower(\App\Access\DatabaseRole::from($membership->role)->label()) }}</span>@unless ($loop->last), @endunless @endforeach @if ($assigned->count() > 3)<span class="muted">and {{ $assigned->count() - 3 }} more</span>@endif
                    @endif
                </td>
                <td class="muted text-sm hide-sm">
                    @if ($u->hasEnabledTwoFactorAuthentication()) App @endif
                    @if ($u->passkeys()->exists()) Passkey @endif
                    @if ($u->usesEmailCodes()) Email @endif
                    @if (! $u->hasEnabledTwoFactorAuthentication() && ! $u->passkeys()->exists() && ! $u->usesEmailCodes()) — @endif
                </td>
                <td class="col-actions">
                    <a href="{{ route('users.edit', $u) }}" class="btn btn-sm">Manage</a>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</section>
@endsection

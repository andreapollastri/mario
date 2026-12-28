@extends('layouts.app')

{{-- Every page of a database: its name, its state, its tabs. Needs $database, $role and $tab. --}}
@use('App\Access\DatabaseRole')

@section('title', $database->name.' — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('databases.index') }}">Databases</a>
    <span class="sep">/</span>
    @hasSection('here')
        <a href="{{ route('databases.show', $database) }}">{{ $database->name }}</a>
        <span class="sep">/</span>
        @yield('here')
    @else
        <span>{{ $database->name }}</span>
    @endif
@endsection

@section('content')
@php
    $isManager = $role->atLeast(DatabaseRole::Manager);
    $mirrorInfo = $database->mirror;
@endphp
<div class="page-head">
    <div>
        <h1 class="page-title">
            {{ $database->name }}
            @if ($database->isMirror())
                <span class="badge badge-mirror">mirror</span>
                @if ($mirrorInfo?->frozen()) <span class="badge badge-danger">frozen</span> @endif
            @endif
            @if ($database->over_limit) <span class="badge badge-danger">over its limit</span> @endif
            @if ($role === DatabaseRole::Anonymized) <span class="badge badge-warn" title="Personal data is replaced before it leaves the server">anonymized data</span> @endif
        </h1>
        @if ($database->isMirror())
            <p class="page-sub">A read-only copy of {{ $mirrorInfo?->sourceLabel() ?? 'a deleted database' }}{{ $mirrorInfo?->refreshed_at ? ', as it was '.$mirrorInfo->refreshed_at->diffForHumans() : ', not filled yet' }}.</p>
        @elseif ($database->note)
            <p class="page-sub">{{ $database->note }}</p>
        @endif
    </div>
    @hasSection('actions')
        <div class="page-actions">@yield('actions')</div>
    @endif
</div>

<nav class="tabs" aria-label="Database">
    <a href="{{ route('databases.show', $database) }}" @class(['tab', 'is-active' => $tab === 'data'])>Data</a>
    @if ($role->atLeast(DatabaseRole::Viewer))
        <a href="{{ route('sql.show', $database) }}" @class(['tab', 'is-active' => $tab === 'sql'])>SQL</a>
    @endif
    @if ($isManager)
        <a href="{{ route('databases.access', $database) }}" @class(['tab', 'is-active' => $tab === 'access'])>Access</a>
        @unless ($database->isMirror())<a href="{{ route('databases.backups', $database) }}" @class(['tab', 'is-active' => $tab === 'backups'])>Backups</a>@endunless
        <a href="{{ route('databases.mirror', $database) }}" @class(['tab', 'is-active' => $tab === 'mirror'])>{{ $database->isMirror() ? 'Mirror' : 'Mirrors' }}</a>
        <a href="{{ route('anonymization.show', $database) }}" @class(['tab', 'is-active' => $tab === 'anonymization'])>Anonymization</a>
    @endif
    @if ($role->atLeast(DatabaseRole::Viewer))
        <a href="{{ route('monitor.database', $database) }}" @class(['tab', 'is-active' => $tab === 'monitor'])>Monitor</a>
    @else
        <a href="{{ route('databases.usage', $database) }}" @class(['tab', 'is-active' => $tab === 'monitor'])>Usage</a>
    @endif
    <a href="{{ route('databases.connect', $database) }}" @class(['tab', 'is-active' => $tab === 'connect'])>Connect</a>
    @if ($isManager)
        <a href="{{ route('databases.settings', $database) }}" @class(['tab', 'is-active' => $tab === 'settings'])>Settings</a>
    @endif
</nav>

@yield('database')
@endsection

@extends('layouts.database', ['tab' => 'monitor'])

{{-- The pages of the Monitor tab. Needs $section. --}}
@use('App\Access\DatabaseRole')

@section('database')
@php
    $isManager = $role->atLeast(DatabaseRole::Manager);
    $openProblems = $role->atLeast(DatabaseRole::Viewer) ? $database->problems()->open()->count() : 0;
@endphp
<nav class="subtabs" aria-label="Monitor">
    @if ($role->atLeast(DatabaseRole::Viewer))
        <a href="{{ route('monitor.database', $database) }}" @class(['subtab', 'is-active' => $section === 'problems'])>Problems @if ($openProblems > 0)<span class="count">{{ $openProblems }}</span>@endif</a>
        <a href="{{ route('databases.slow', $database) }}" @class(['subtab', 'is-active' => $section === 'slow'])>Slow queries</a>
        <a href="{{ route('databases.recordings', $database) }}" @class(['subtab', 'is-active' => $section === 'recordings'])>Recorder</a>
    @endif
    @if ($isManager)
        <a href="{{ route('databases.live', $database) }}" @class(['subtab', 'is-active' => $section === 'live'])>Live</a>
    @endif
    <a href="{{ route('databases.usage', $database) }}" @class(['subtab', 'is-active' => $section === 'usage'])>Usage</a>
    @if ($isManager)
        <a href="{{ route('databases.limits', $database) }}" @class(['subtab', 'is-active' => $section === 'limits'])>Limits and alerts</a>
        <a href="{{ route('databases.doctor', $database) }}" @class(['subtab', 'is-active' => $section === 'doctor'])>Can't connect?</a>
    @endif
</nav>

@yield('monitor')
@endsection

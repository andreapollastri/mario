@extends('layouts.app')

{{-- The Monitor of the whole server. Needs $section. --}}
@section('title', 'Monitor — '.config('app.name'))

@section('crumbs')<span>Monitor</span>@endsection

@section('content')
@php $openProblems = \App\Models\Problem::query()->open()->count(); @endphp
<div class="page-head">
    <h1 class="page-title">Monitor</h1>
    @hasSection('actions')<div class="page-actions">@yield('actions')</div>@endif
</div>
<nav class="subtabs" aria-label="Monitor">
    <a href="{{ route('monitor.index') }}" @class(['subtab', 'is-active' => $section === 'overview'])>Overview</a>
    <a href="{{ route('monitor.problems') }}" @class(['subtab', 'is-active' => $section === 'problems'])>Problems @if ($openProblems > 0)<span class="count">{{ $openProblems }}</span>@endif</a>
    <a href="{{ route('monitor.slow') }}" @class(['subtab', 'is-active' => $section === 'slow'])>Slow queries</a>
    <a href="{{ route('monitor.live') }}" @class(['subtab', 'is-active' => $section === 'live'])>Live</a>
    <a href="{{ route('monitor.sign-ins') }}" @class(['subtab', 'is-active' => $section === 'sign-ins'])>Refused sign-ins</a>
    <a href="{{ route('monitor.log') }}" @class(['subtab', 'is-active' => $section === 'log'])>Error log</a>
    <a href="{{ route('monitor.performance') }}" @class(['subtab', 'is-active' => $section === 'performance'])>Performance</a>
    <a href="{{ route('monitor.settings') }}" @class(['subtab', 'is-active' => $section === 'settings'])>Limits and alerts</a>
</nav>
@yield('monitor')
@endsection

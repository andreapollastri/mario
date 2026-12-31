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
    <a href="{{ route('monitor.log') }}" @class(['subtab', 'is-active' => in_array($section, ['log', 'sign-ins'], true)])>Logs</a>
    <a href="{{ route('monitor.performance') }}" @class(['subtab', 'is-active' => in_array($section, ['performance', 'settings'], true)])>Settings</a>
</nav>
{{-- Two pages that go together share a tab. --}}
@foreach ([['log' => ['monitor.log', 'Errors of MariaDB'], 'sign-ins' => ['monitor.sign-ins', 'Refused sign-ins']], ['performance' => ['monitor.performance', 'Performance'], 'settings' => ['monitor.settings', 'Limits and alerts']]] as $pair)
    @if (isset($pair[$section]))
        <div class="toolbar"><nav class="mini-tabs" aria-label="In this tab">@foreach ($pair as $key => [$to, $label])<a href="{{ route($to) }}" @class(['is-active' => $key === $section]) @if ($key === $section) aria-current="page" @endif>{{ $label }}</a>@endforeach</nav></div>
    @endif
@endforeach
@yield('monitor')
@endsection

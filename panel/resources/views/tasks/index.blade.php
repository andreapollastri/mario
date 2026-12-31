@extends('layouts.app')

@use('App\Models\Task')
@use('App\Tasks\TaskStates')

@section('title', 'Activity — '.config('app.name'))
@section('crumbs')<span>Activity</span>@endsection

@section('content')
@php
    $zone = config('app.timezone');
    $here = fn (array $change): string => route('tasks.index', array_filter([...['group' => $group, 'state' => $failed ? 'failed' : null], ...$change])).'#done';
@endphp
<div class="page-head"><div><h1 class="page-title">Activity</h1><p class="page-sub">Everything Mario does in the background: what it is doing now, what comes next, and how it went.</p></div></div>
@include('partials.workers')

<div class="grid-2 activity-top">
    <section class="card jobs" data-tasks-shown="{{ $active->count() }}">
        <div class="card-head"><h2>Now</h2><span class="muted text-sm">{{ TaskStates::pool($pool['workers'], $pool['running'], $pool['waiting']) }}</span></div>
        @forelse ($active as $task) @include('partials.run')
        @empty <p class="muted text-sm">Nothing is running. What you start shows here, and goes on by itself when you close the page.</p>
        @endforelse
    </section>

    <section class="card">
        <div class="card-head"><h2>Coming up</h2><span class="muted text-sm">{{ $zone }}</span></div>
        @forelse ($upcoming as $run)
            <a class="fact-row fact-link" href="{{ $run['url'] }}"><span><strong>{{ $run['subject'] }}</strong><small>{{ $run['what'] }}</small></span><span class="muted text-sm nowrap" title="{{ $run['at']->timezone($zone)->format('M j, Y H:i') }}">{{ $run['at']->isPast() ? 'now' : $run['at']->diffForHumans(short: true) }}</span></a>
        @empty <p class="muted text-sm">Nothing is scheduled. Backups, mirrors and recurring transfers show here once they have a schedule.</p>
        @endforelse
    </section>
</div>

<section class="card card-flush backup-section" id="done">
    <div class="card-head">
        <h2>Done</h2>
        <a href="{{ $here(['state' => $failed ? null : 'failed']) }}" @class(['btn', 'btn-sm', 'is-on' => $failed]) @if ($failed) aria-current="true" @endif>{{ $failed ? 'Show everything' : 'Only what failed' }}@if (! $failed && $failures > 0) <span class="count">{{ $failures }} today</span>@endif</a>
    </div>
    <div class="toolbar toolbar-inset"><nav class="mini-tabs" aria-label="Kind">
        <a href="{{ $here(['group' => null]) }}" @class(['is-active' => $group === null])>All</a>
        @foreach (Task::GROUPS as $key => [$label])<a href="{{ $here(['group' => $key]) }}" @class(['is-active' => $group === $key]) @if ($group === $key) aria-current="true" @endif>{{ $label }}</a>@endforeach
    </nav></div>
    @if ($done->isEmpty())
        <div class="empty"><h3>{{ $failed ? 'Nothing failed' : 'Nothing here' }}</h3><p>What is done stays here for {{ config('mario.tasks.keep_days') }} days.</p></div>
    @else
        @include('tasks.table', ['tasks' => $done, 'byDay' => true])
        @include('partials.pager', ['pages' => $done])
    @endif
</section>
@endsection

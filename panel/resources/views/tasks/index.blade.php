@extends('layouts.app')

@section('title', 'Activity — '.config('app.name'))
@section('crumbs')<span>Activity</span>@endsection

@section('content')
@include('partials.copy-nav')
<div class="page-head"><div><h1 class="page-title">Activity</h1><p class="page-sub">Backups, restores, mirrors, transfers: what is running, and how it went.</p></div></div>
<nav class="subtabs" aria-label="Kind">
    <a href="{{ route('tasks.index') }}" @class(['subtab', 'is-active' => $kind === null])>All</a>
    @foreach (\App\Models\Task::KINDS as $key => $label)
        <a href="{{ route('tasks.index', ['kind' => $key]) }}" @class(['subtab', 'is-active' => $kind === $key])>{{ $label }}</a>
    @endforeach
</nav>
<section class="card card-flush">
    @if ($tasks->isEmpty())
        <div class="empty"><h3>Nothing here</h3><p>What runs in the background shows here for {{ config('mario.tasks.keep_days') }} days.</p></div>
    @else
        @include('tasks.table')
        @include('partials.pager', ['pages' => $tasks])
    @endif
</section>
@endsection

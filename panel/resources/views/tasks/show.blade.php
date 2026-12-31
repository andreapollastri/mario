@extends('layouts.app')

@use('App\Access\DatabaseRole')
@use('App\Models\Task')
@use('App\Support\Format')
@use('App\Tasks\TaskStates')

@section('title', $task->kindLabel().' — '.config('app.name'))
@section('crumbs')
    <a href="{{ route('tasks.index') }}">Activity</a><span class="sep">/</span><span>{{ $task->kindLabel() }} {{ $task->id }}</span>
@endsection

@section('content')
@php
    $state = app(TaskStates::class)->of($task);
    $zone = config('app.timezone');
    $database = $task->database;
    $isAdmin = auth()->user()->isAdmin();
    $manages = $database !== null && auth()->user()->canIn($database, DatabaseRole::Manager);
    // Where somebody goes on from here: the page this task belongs to.
    $page = match (true) {
        $isAdmin && in_array($task->kind, ['import', 'export'], true) => [route('transfers.index').($task->sync_id ? '#sync-'.$task->sync_id : ''), 'All transfers'],
        $manages && $task->kind === 'mirror' => [route('databases.mirror', $database), 'The mirror'],
        $manages && ! $database->isMirror() && in_array($task->kind, ['backup', 'verify', 'restore', 'upload'], true) => [route('databases.backups', $database).'#history', 'Backups of '.$database->name],
        $isAdmin && in_array($task->kind, ['discover', 'expire'], true) => [route('backups.history'), 'Backup history'],
        $database !== null && $task->kind === 'checkup' => [route('monitor.database', $database), 'Problems'],
        $isAdmin && $task->kind === 'checkup' => [route('monitor.problems'), 'Problems'],
        $database !== null && $task->kind === 'rows' => [route('tables.show', [$database, $task->input['table']]), 'The table'],
        $database !== null && $task->kind === 'maintain' => [route('tables.structure', [$database, $task->input['table']]), 'The table'],
        default => null,
    };
@endphp
<div class="page-head">
    <div>
        <h1 class="page-title">{{ $task->kindLabel() }}</h1>
        <p class="page-sub">{{ $task->subject() }}</p>
    </div>
    <div class="page-actions">
        @if ($page) <a class="btn" href="{{ $page[0] }}">{{ $page[1] }}</a> @endif
        @if ($database) <a href="{{ route('databases.show', $database) }}" class="btn">Open {{ $database->name }}</a> @endif
        @if ($task->isActive())
            <form method="POST" action="{{ route('tasks.cancel', $task) }}" class="inline-form" data-confirm="What it has done so far is thrown away; the databases stay as they are." data-confirm-title="Stop it?" data-confirm-label="Stop" data-confirm-danger>@csrf<button type="submit" class="btn btn-danger" @disabled($task->cancel_requested_at !== null)>Stop</button></form>
        @elseif ($retry)
            <form method="POST" action="{{ route('tasks.retry', $task) }}" class="inline-form">@csrf<button type="submit" class="btn btn-primary">Try again</button></form>
        @endif
    </div>
</div>
@include('partials.workers')

<section class="card" @if ($task->isActive()) data-task="{{ $task->id }}" data-reload data-with-log @endif>
    <div class="card-head"><h2 data-task-text>{{ $state['text'] }}</h2>@include('partials.task-badge')</div>
    @if ($task->isActive())
        @if ($task->status === Task::RUNNING)
            <span @class(['progress', 'is-indeterminate' => $state['percent'] === null])><span class="progress-fill" data-task-fill style="width: {{ $state['percent'] ?? 35 }}%"></span></span>
            <p class="meter-caption"><span data-task-bytes>{{ $state['progress'] }}</span><span data-task-percent>{{ $state['percent'] === null ? '' : $state['percent'].'%' }}</span></p>
        @endif
        <p class="field-hint">It goes on by itself: you can close this page.</p>
    @endif
    @if ($again)
        <p class="notice">It was tried again: <a href="{{ route('tasks.show', $again) }}">{{ lcfirst($again->statusLabel()) }}</a>.</p>
    @endif
    @if ($download)
        <div class="form-actions"><a href="{{ route('tasks.download', $task) }}" class="btn btn-primary">Download {{ Format::bytes((int) ($task->output['size'] ?? 0)) }}</a><span class="muted text-sm mono">{{ $task->output['name'] }}</span></div>
    @endif
    <dl class="kv" style="margin-top:1rem">
        <dt>Asked by</dt><dd>{{ $task->asker() }}{{ $task->attempt > 1 ? ', attempt '.$task->attempt.' of '.\App\Tasks\Tasks::ATTEMPTS : '' }}</dd>
        <dt>Asked</dt><dd>{{ $task->created_at?->timezone($zone)->format('M j, Y H:i:s') }}</dd>
        @if ($task->finished_at) <dt>Finished</dt><dd>{{ $task->finished_at->timezone($zone)->format('M j, Y H:i:s') }}@if ($task->seconds() !== null), in {{ Format::duration($task->seconds()) }}@endif</dd> @endif
        @if ($task->bytes_done > 0 && ! $task->isActive()) <dt>Data</dt><dd>{{ Format::bytes($task->bytes_done) }}</dd> @endif
    </dl>
    @if ($task->status === Task::COMPLETED)
        <div class="form-actions">
            @if ($id = $task->output['backup_id'] ?? $task->input['backup_id'] ?? null) @if (in_array($task->kind, ['backup', 'verify', 'upload'], true)) <a href="{{ route('backups.show', $id) }}" class="btn">The copy</a> @endif @endif
            @if ($id = $task->output['safety_backup_id'] ?? null) <a href="{{ route('backups.show', $id) }}" class="btn">What was there before</a> @endif
            @if (($name = $task->output['database'] ?? null) && $task->kind === 'copy') <a href="{{ route('databases.show', $name) }}" class="btn btn-primary">Open {{ $name }}</a> @endif
        </div>
    @endif
</section>

@if ($task->log || $task->isActive())
<section class="card"><h2>Log</h2><pre class="raw" data-task-log>{{ implode("\n", $task->log ?? []) }}</pre></section>
@endif
@endsection

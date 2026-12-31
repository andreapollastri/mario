@extends('layouts.app')

@use('App\Support\Format')

@section('title', $task->kindLabel().' — '.config('app.name'))
@section('crumbs')
    <a href="{{ route('tasks.index') }}">Activity</a><span class="sep">/</span><span>{{ $task->kindLabel() }} {{ $task->id }}</span>
@endsection

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">{{ $task->kindLabel() }}</h1>
        <p class="page-sub">{{ $task->subject() }}</p>
    </div>
    <div class="page-actions">
        @if (auth()->user()->isAdmin() && in_array($task->kind, ['import', 'export'], true))
            <a class="btn" href="{{ route('transfers.index') }}{{ $task->sync_id ? '#syncs' : '#runs' }}">Transfers</a>
        @elseif ($task->database && ! $task->database->isMirror() && in_array($task->kind, ['backup', 'verify', 'restore', 'upload'], true) && auth()->user()->canIn($task->database, \App\Access\DatabaseRole::Manager))
            <a class="btn" href="{{ route('databases.backups', $task->database) }}#history">Backup history</a>
        @endif
        @if ($task->isActive())
            <form method="POST" action="{{ route('tasks.cancel', $task) }}" class="inline-form" data-confirm="What it has done so far is thrown away; the databases stay as they are." data-confirm-title="Stop it?" data-confirm-label="Stop" data-confirm-danger>@csrf<button type="submit" class="btn btn-danger" @disabled($task->cancel_requested_at !== null)>Stop</button></form>
        @endif
        @if ($task->database) <a href="{{ route('databases.show', $task->database) }}" class="btn">Open {{ $task->database->name }}</a> @endif
    </div>
</div>

<section class="card" @if ($task->isActive()) data-task="{{ $task->id }}" data-reload data-with-log @endif>
    <div class="card-head"><h2 data-task-step>{{ $task->isActive() ? ($task->step ?? ($ahead > 0 ? "Waiting for its turn: {$ahead} before it" : 'Starting')) : ($task->message ?? $task->statusLabel()) }}</h2>@include('partials.task-badge')</div>
    @if ($task->isActive())
        <span @class(['progress', 'is-indeterminate' => $task->percent() === null])><span class="progress-fill" data-task-fill style="width: {{ $task->percent() ?? 35 }}%"></span></span>
        <p class="meter-caption"><span data-task-bytes>{{ $task->progressLabel() }}</span><span data-task-percent>{{ $task->percent() === null ? '' : $task->percent().'%' }}</span></p>
        <p class="field-hint">It goes on by itself: you can close this page.</p>
    @endif
    <dl class="kv" style="margin-top:1rem">
        <dt>Asked by</dt><dd>{{ $task->user->name ?? ($task->sync_id ? 'A repeated transfer' : 'The schedule') }}</dd>
        <dt>Asked</dt><dd>{{ $task->created_at?->timezone(config('app.timezone'))->format('M j, Y H:i:s') }}</dd>
        @if ($task->finished_at) <dt>Finished</dt><dd>{{ $task->finished_at->timezone(config('app.timezone'))->format('M j, Y H:i:s') }}@if ($task->seconds() !== null) · in {{ Format::duration($task->seconds()) }}@endif</dd> @endif
        @if ($task->bytes_done > 0 && ! $task->isActive()) <dt>Data</dt><dd>{{ Format::bytes($task->bytes_done) }}</dd> @endif
    </dl>
    @if (! $task->isActive() && $task->status === 'completed')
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

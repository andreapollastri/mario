@extends('layouts.settings')

@use('App\Services\MarioWorkers')
@use('App\Support\Format')

@section('title', 'Background work — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('settings.show') }}">Settings</a>
    <span class="sep">/</span>
    <span>Background work</span>
@endsection

@section('settings')
<div class="page-head">
    <div>
        <h1 class="page-title">Background work</h1>
        <p class="page-sub">Backups, restores, mirrors, imports and exports wait in a queue. Workers take them from there, and go on when you close the page. What they did is in <a href="{{ route('tasks.index') }}">Activity</a>.</p>
    </div>
    <div class="page-actions">
        <form method="POST" action="{{ route('workers.restart') }}">@csrf<button type="submit" @class(['btn', 'btn-primary' => ! $state['working']])>{{ $state['working'] ? 'Restart the workers' : 'Start the workers' }}</button></form>
    </div>
</div>
@include('partials.workers')

<div class="stat-tiles">
    <div class="stat-tile"><span>Workers</span><strong>{{ $state['workers'] }}</strong><small>{{ $state['working'] ? 'ready' : 'none is there'.($seenAt ? ', the last one '.$seenAt->diffForHumans() : '') }}</small></div>
    <a class="stat-tile" href="{{ route('tasks.index') }}"><span>Doing now</span><strong>{{ $state['running'] }}</strong><small>{{ $state['running'] === 1 ? 'task' : 'tasks' }}</small></a>
    <a class="stat-tile" href="{{ route('tasks.index') }}"><span>Waiting</span><strong>{{ $state['waiting'] }}</strong><small>{{ $state['waiting'] === 1 ? 'task' : 'tasks' }}</small></a>
</div>

<form method="POST" action="{{ route('workers.update') }}" class="card">
    @csrf @method('PUT')
    <h2>How many at the same time</h2>
    <p class="card-sub">More workers, less waiting, and more work for the disk and the processors. On the same database it is always one task after another, so nothing is copied while it is being replaced.</p>
    <div class="field">
        <label for="workers">Tasks at the same time</label>
        <select id="workers" name="workers">
            @foreach (range(1, MarioWorkers::MOST) as $number)
                <option value="{{ $number }}" @selected((int) old('workers', $wanted) === $number)>{{ $number }}{{ $number === 2 ? ' — right for most servers' : '' }}</option>
            @endforeach
        </select>
        <p class="field-hint">Each worker takes about 40 MB of memory, also when it has nothing to do.</p>
        @error('workers') <p class="field-error">{{ $message }}</p> @enderror
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Save</button></div>
</form>

@include('partials.how', ['title' => 'How background work goes', 'steps' => [
    'It is asked for' => 'By you, by a schedule or by the API. It shows in Activity at once.',
    'It waits its turn' => 'For a free worker, and for whatever else is happening on the same database. Activity says what it waits for.',
    'A worker does it' => 'Each step and how far it is are in Activity. You can stop it there: what was half done is put back.',
    'It is over' => 'Activity says how it went. What fails on a schedule is tried again after 10 and after 30 minutes, then you are told.',
], 'note' => 'Supervisor keeps the workers running, and starts them again if they stop. Recordings and checks have a worker of their own. From a shell: sudo mario workers.'])
@endsection

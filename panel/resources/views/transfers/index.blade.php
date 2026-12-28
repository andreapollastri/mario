@extends('layouts.app')

@section('title', 'Transfers — '.config('app.name'))
@section('crumbs')<span>Transfers</span>@endsection

@section('content')
<div class="page-head"><div><h1 class="page-title">Transfers</h1><p class="page-sub">Databases from and to other MariaDB and MySQL servers, once or again and again.</p></div>
    <div class="page-actions"><a href="{{ route('connections.index') }}" class="btn">Connections</a><a href="{{ route('transfers.create', ['direction' => 'export']) }}" class="btn">Export</a><a href="{{ route('transfers.create') }}" class="btn btn-primary">Import</a></div></div>

@if ($syncs->isNotEmpty())
<section class="card card-flush">
    <div class="card-head"><h2>Repeated <span class="count">{{ $syncs->count() }}</span></h2></div>
    <div class="table-wrap"><table><thead><tr><th>What</th><th>How often</th><th class="hide-sm">Last run</th><th class="col-actions"><span class="sr-only">Actions</span></th></tr></thead><tbody>
    @foreach ($syncs as $sync)
        @php($last = $sync->tasks->first())
        @php($here = $sync->database->name ?? 'a deleted database')
        @php($there = $sync->remote_database.' on '.($sync->remote->name ?? 'a deleted connection'))
        <tr>
            <td><span class="cell-main">{{ $sync->direction === 'import' ? "{$there} → {$here}" : "{$here} → {$there}" }}</span><span class="cell-sub">{{ $sync->direction === 'import' ? 'import' : 'export' }}{{ $sync->anonymize ? ', without personal data' : '' }}</span></td>
            <td class="text-sm">{{ $sync->intervalLabel() }}@unless ($sync->enabled) <span class="badge badge-warn">paused</span>@else<span class="cell-sub">next {{ $sync->next_run_at?->diffForHumans() }}</span>@endunless</td>
            <td class="text-sm hide-sm">@if ($last)<a href="{{ route('tasks.show', $last) }}">@include('partials.task-badge', ['task' => $last])</a><span class="cell-sub">{{ $last->created_at?->diffForHumans() }}</span>@else<span class="muted">not yet</span>@endif</td>
            <td class="col-actions"><span class="actions">
                <form method="POST" action="{{ route('syncs.run', $sync) }}" class="inline-form">@csrf<button type="submit" class="btn btn-sm">Run now</button></form>
                <form method="POST" action="{{ route('syncs.update', $sync) }}" class="inline-form">@csrf @method('PUT')<input type="hidden" name="enabled" value="{{ $sync->enabled ? 0 : 1 }}"><button type="submit" class="btn btn-sm btn-ghost">{{ $sync->enabled ? 'Pause' : 'Resume' }}</button></form>
                <form method="POST" action="{{ route('syncs.destroy', $sync) }}" class="inline-form" data-confirm="It does not run any more. The data stays on both sides." data-confirm-title="Stop repeating this transfer?" data-confirm-label="Stop repeating" data-confirm-danger>@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost">Delete</button></form>
            </span></td>
        </tr>
    @endforeach
    </tbody></table></div>
</section>
@endif

<section class="card card-flush">
    <div class="card-head"><h2>Runs</h2></div>
    @if ($tasks->isEmpty())<div class="empty"><h3>Nothing transferred yet</h3><p>{{ $servers === [] ? 'Start by adding the other server.' : 'Bring a database here, or send one away.' }}</p><a href="{{ $servers === [] ? route('connections.create', ['provider' => 'mariadb']) : route('transfers.create') }}" class="btn btn-primary">{{ $servers === [] ? 'Add a server' : 'Import a database' }}</a></div>
    @else @include('tasks.table') @endif
</section>
@endsection

@extends('layouts.app')

@use('App\Support\Format')

@section('title', 'Databases — '.config('app.name'))
@section('crumbs')<span>Databases</span>@endsection

@section('content')
@php($isAdmin = auth()->user()->isAdmin())
<div class="page-head">
    <h1 class="page-title">Databases</h1>
    @if ($isAdmin)
        <div class="page-actions">
            <a href="{{ route('mirrors.create') }}" class="btn">Mirror another server</a>
            <a href="{{ route('databases.create') }}" class="btn btn-primary">New database</a>
        </div>
    @endif
</div>

<section class="card card-flush">
    @if ($databases->isEmpty())
        <div class="empty">
            <h3>No databases yet</h3>
            <p>{{ $isAdmin ? 'Create one with its user, or bring one here from another server.' : 'An admin assigns you the databases you work on.' }}</p>
            @if ($isAdmin)<a href="{{ route('databases.create') }}" class="btn btn-primary">Create a database</a> <a href="{{ route('transfers.create') }}" class="btn">Import one</a>@endif
        </div>
    @else
        <div class="card-head">
            <h2>All <span class="count">{{ $databases->count() }}</span></h2>
            @if ($databases->count() > 6)<input type="search" class="input-sm" placeholder="Filter…" aria-label="Filter databases" data-filter-table="#databases">@endif
        </div>
        <div class="table-wrap">
        <table id="databases">
            <thead><tr><th>Name</th><th class="col-num">Size</th><th class="col-num hide-sm">Tables</th><th class="col-num hide-sm">Rows</th><th>Reached from</th><th class="hide-sm">Backups</th></tr></thead>
            <tbody>
            @foreach ($databases as $database)
                <tr data-filter-value="{{ $database->name }} {{ $database->note }}">
                    <td>
                        <a href="{{ route('databases.show', $database) }}" class="cell-main">{{ $database->name }}</a>
                        @if ($database->isMirror()) <span class="badge badge-mirror">mirror</span> @endif
                        @if ($database->mirror?->frozen()) <span class="badge badge-danger">frozen</span> @endif
                        <span class="cell-sub">{{ $database->isMirror() ? 'of '.$database->mirror?->sourceLabel() : $database->note }}@if ($roles !== null){{ $database->note || $database->isMirror() ? ' · ' : '' }}{{ $roles[$database->id]->label() }}@endif</span>
                    </td>
                    <td class="col-num">
                        {{ $database->size === null ? '—' : Format::bytes($database->size) }}
                        @if ($database->size_limit)
                            @php($percent = $database->limitPercent() ?? 0)
                            <span class="cell-sub">of {{ Format::bytes($database->size_limit) }}</span>
                            <span @class(['meter', 'is-warn' => $percent >= 80 && $percent < 100, 'is-danger' => $percent >= 100])><span class="meter-fill" style="width: {{ min(100, max(1, $percent)) }}%"></span></span>
                        @endif
                    </td>
                    <td class="col-num hide-sm">{{ number_format((int) $database->tables_count) }}</td>
                    <td class="col-num hide-sm" title="About {{ number_format((int) $database->rows_count) }}">{{ Format::count((int) $database->rows_count) }}</td>
                    <td class="text-sm">
                        <span @class(['badge', 'badge-warn' => $database->access === 'any', 'badge-muted' => $database->access === 'none'])>{{ $database->accessLabel() }}</span>
                        <span class="cell-sub">{{ $database->grants_count }} {{ Str::plural('user', $database->grants_count) }}</span>
                    </td>
                    <td class="text-sm hide-sm">
                        @if ($database->isMirror()) <span class="muted">every run</span>
                        @elseif ($isAdmin || $roles[$database->id] === \App\Access\DatabaseRole::Manager)
                            <a href="{{ route('databases.backups', $database) }}#schedule">{{ $database->plan?->enabled ? ucfirst(\App\Support\RuleSchedule::describe($database->plan->rules[0])) : 'Set schedule' }}</a>
                        @elseif ($database->plan?->enabled) {{ ucfirst(\App\Support\RuleSchedule::describe($database->plan->rules[0])) }}
                        @else <span class="badge badge-warn">no schedule</span> @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    @endif
</section>

@if ($unmanaged !== [])
<section class="card">
    <h2>On the server, not in Mario <span class="count">{{ count($unmanaged) }}</span></h2>
    <p class="card-sub">Databases made some other way. Mario can look after them too: nothing in them changes.</p>
    <div class="stack">
        @foreach ($unmanaged as $name)
            <form method="POST" action="{{ route('databases.adopt') }}" class="inline-form">@csrf<input type="hidden" name="name" value="{{ $name }}"><button type="submit" class="btn btn-sm">Add {{ $name }}</button></form>
        @endforeach
    </div>
</section>
@endif
@endsection

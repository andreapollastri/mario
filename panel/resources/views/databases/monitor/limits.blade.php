@extends('layouts.database-monitor')

@use('App\Monitor\MonitorSettings')
@use('App\Support\Format')

@section('monitor')
<form method="POST" action="{{ route('databases.limits.update', $database) }}">
    @csrf @method('PUT')
    <section class="card">
        <h2>What Mario stops</h2>
        <p class="card-sub">It looks every fifteen seconds, at the applications and at nobody else. The error they get says that the query was interrupted.</p>
        <div class="form-grid">
            <div class="field"><label for="max-query">Queries longer than <span class="muted text-sm">— empty: never</span></label><div class="input-group"><input type="number" id="max-query" name="max_query_seconds" value="{{ old('max_query_seconds', $database->max_query_seconds) }}" min="5" max="86400"><span class="input-suffix">seconds</span></div>@error('max_query_seconds')<p class="field-error">{{ $message }}</p>@enderror</div>
            <div class="field"><label for="max-idle">Transactions left open, doing nothing, for <span class="muted text-sm">— empty: never</span></label><div class="input-group"><input type="number" id="max-idle" name="max_idle_transaction_seconds" value="{{ old('max_idle_transaction_seconds', $database->max_idle_transaction_seconds) }}" min="5" max="86400"><span class="input-suffix">seconds</span></div>@error('max_idle_transaction_seconds')<p class="field-error">{{ $message }}</p>@enderror</div>
        </div>
        <p class="field-hint">Each database user can have limits of its own, which MariaDB enforces to the letter: connections, seconds for a query, queries and connections in an hour. They are on the page of the user. The size limit is in <a href="{{ route('databases.settings', $database) }}">Settings</a>.</p>
    </section>

    <section class="card">
        <h2>When to tell</h2>
        <p class="card-sub">In the bell of its managers, and wherever @if (auth()->user()->isAdmin())<a href="{{ route('notification-channels.index') }}">notifications</a>@else notifications @endif go. Empty: never.</p>
        <div class="form-grid">
            @foreach (MonitorSettings::DATABASE as $key => [$label, $unit])
            <div class="field"><label for="alert-{{ $key }}">{{ $label }}</label><div class="input-group"><input type="number" id="alert-{{ $key }}" name="alerts[{{ $key }}]" value="{{ old("alerts.{$key}", $alerts[$key]) }}" min="1">@if ($unit)<span class="input-suffix">{{ $unit }}</span>@endif</div>@error("alerts.{$key}")<p class="field-error">{{ $message }}</p>@enderror</div>
            @endforeach
        </div>
    </section>

    <section class="card">
        <h2>Record by itself</h2>
        <p class="card-sub">A minute of all its queries, now and then: N+1 queries and unsafe ones are found without anybody asking.</p>
        <div class="form-grid"><div class="field"><label for="record">A minute</label><select id="record" name="record_every_hours">@foreach (['' => 'Never', 1 => 'Every hour', 6 => 'Every 6 hours', 24 => 'Every day', 168 => 'Every week'] as $value => $label)<option value="{{ $value }}" @selected((string) old('record_every_hours', $database->record_every_hours) === (string) $value)>{{ $label }}</option>@endforeach @if ($database->record_every_hours && ! in_array($database->record_every_hours, [1, 6, 24, 168], true))<option value="{{ $database->record_every_hours }}" selected>Every {{ Format::many($database->record_every_hours, 'hour') }}</option>@endif</select></div></div>
    </section>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Save</button></div>
</form>
@endsection

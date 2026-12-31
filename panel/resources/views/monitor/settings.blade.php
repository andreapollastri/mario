@extends('layouts.monitor', ['section' => 'settings'])

@use('App\Monitor\MonitorSettings')
@use('App\Support\Format')
@use('Illuminate\Support\Arr')

@section('monitor')
<form method="POST" action="{{ route('monitor.settings.update') }}" class="card">
    @csrf @method('PUT')
    <h2>When to tell</h2>
    <p class="card-sub">In the bell of the panel, and wherever <a href="{{ route('notification-channels.index') }}">notifications</a> go. Empty: never. Each database has thresholds of its own, in its Monitor tab.</p>
    <div class="form-grid">
        @foreach (Arr::except(MonitorSettings::SERVER, 'ban_after') as $key => [$label, $unit])
        <div class="field"><label for="{{ $key }}">{{ $label }}</label><div class="input-group"><input type="number" id="{{ $key }}" name="{{ $key }}" value="{{ old($key, $thresholds[$key]) }}" step="{{ $key === 'slow_seconds' ? '0.01' : '1' }}" min="{{ MonitorSettings::SERVER[$key][3] }}" max="{{ MonitorSettings::SERVER[$key][4] }}" @required($key === 'slow_seconds')>@if ($unit)<span class="input-suffix">{{ $unit }}</span>@endif</div>@error($key)<p class="field-error">{{ $message }}</p>@enderror</div>
        @endforeach
    </div>
    <p class="field-hint">Applications see a new threshold for slow queries from their next connection.</p>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Save</button></div>
</form>

<form method="POST" action="{{ route('monitor.limits.update') }}" class="card">
    @csrf @method('PUT')
    <h2>Limits of the server</h2>
    <p class="card-sub">Applied at once, and again after every restart of MariaDB. Empty: what the server was set up with.</p>
    <div class="form-grid">
        @foreach ($limits as $name => $limit)
        <div class="field"><label for="{{ $name }}">{{ $limit['label'] }}</label><div class="input-group"><input type="number" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $limit['chosen']) }}" placeholder="{{ $limit['value'] }}" min="{{ $limit['min'] }}" max="{{ $limit['max'] }}">@if ($limit['unit'])<span class="input-suffix">{{ $limit['unit'] }}</span>@endif</div><p class="field-hint">{{ $limit['help'] }}</p>@error($name)<p class="field-error">{{ $message }}</p>@enderror</div>
        @endforeach
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Apply</button></div>
</form>

<section class="card">
    <div class="card-head">
        <h2>Firewall @if ($firewall['managed'])<span @class(['badge', 'badge-success' => $firewall['enabled'], 'badge-muted' => ! $firewall['enabled']])>{{ $firewall['enabled'] ? 'on' : 'off' }}</span>@endif</h2>
        @if ($firewall['managed'])
        <form method="POST" action="{{ route('monitor.firewall.update') }}" class="inline-form" @if ($firewall['enabled']) data-confirm="Open the port of MariaDB to everybody? MariaDB still refuses who is not in the lists of a database, but anybody can knock." @endif>@csrf @method('PUT')<input type="hidden" name="enabled" value="{{ $firewall['enabled'] ? 0 : 1 }}"><button type="submit" class="btn btn-sm">{{ $firewall['enabled'] ? 'Turn off' : 'Turn on' }}</button></form>
        @endif
    </div>
    <p class="card-sub">The server drops whoever is not in the list of a database before they reach MariaDB, and follows the lists by itself.@unless ($firewall['managed']) It is turned on from a shell: <code>sudo mario firewall on</code>.@endunless</p>
    @if ($firewall['open'])
        <p class="notice notice-warn"><span>A database is open to any address, so the port {{ $firewall['port'] }} is open to everybody.</span></p>
    @else
        <p class="text-sm">{{ $firewall['networks'] === [] ? 'No database lists an address: only this server connects.' : 'Port '.$firewall['port'].' for: ' }}@foreach (array_slice($firewall['networks'], 0, 30) as $network)<code>{{ $network }}</code> @endforeach @if (count($firewall['networks']) > 30) and {{ count($firewall['networks']) - 30 }} more @endif</p>
    @endif
    <form method="POST" action="{{ route('monitor.settings.update') }}" class="plan-step">
        @csrf @method('PUT')
        <input type="hidden" name="slow_seconds" value="{{ $thresholds['slow_seconds'] }}">
        <div class="field"><label for="ban_after">Block an address after</label><div class="input-group"><input type="number" id="ban_after" name="ban_after" value="{{ old('ban_after', $thresholds['ban_after']) }}" min="5" max="1000000"><span class="input-suffix">refused sign-ins</span></div><p class="field-hint">Counted since yesterday, for addresses that no list has. Empty: never. {{ $firewall['banned'] === [] ? 'None is blocked now.' : Format::many(count($firewall['banned']), 'address', 'addresses').' '.(count($firewall['banned']) === 1 ? 'is' : 'are').' blocked now: '.implode(', ', array_slice($firewall['banned'], 0, 10)).'.' }}</p>@error('ban_after')<p class="field-error">{{ $message }}</p>@enderror</div>
        <div class="form-actions"><button type="submit" class="btn">Save</button></div>
    </form>
</section>
@endsection

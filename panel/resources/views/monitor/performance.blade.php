@extends('layouts.monitor', ['section' => 'performance'])

@use('App\Support\Format')
@use('Illuminate\Support\Carbon')

@php
    $server = $state['server'] ?? [];
    $swap = ($state['swap'] ?? []) + ['total' => 0, 'used' => 0, 'files' => [], 'note' => null];
    $pool = (int) ($state['running']['innodb_buffer_pool_size'] ?? $status['buffer_pool'] ?? 0);
    $data = (int) ($server['data'] ?? 0);
    $disks = ['nvme' => 'NVMe', 'ssd' => 'SSD', 'hdd' => 'spinning disk'];
    $swapChoice = in_array($choices['swap'], ['auto', 'off'], true) ? $choices['swap'] : 'fixed';
@endphp

@section('monitor')
@unless ($managed)
    <p class="notice"><span>MariaDB is set by hand here: the tool that fits it to the server (<code>mario tune</code>) comes with the installer. Where it is installed, <code>sudo mario tune apply</code> turns this page on.</span></p>
@else
@if (! empty($state['error']))<p class="notice notice-warn"><span>{{ $state['error'] }}</span></p>@endif
@if (! empty($state['restart_needed']))
<div class="notice notice-warn">
    <span>{{ Format::many(count($state['restart_needed']), 'setting') }} {{ count($state['restart_needed']) === 1 ? 'waits' : 'wait' }} for a restart of MariaDB: it reads {{ count($state['restart_needed']) === 1 ? 'it' : 'them' }} only when it starts. @if ($atNight && $choices['auto'])It happens tonight by itself, between copies; or now.@endif</span>
    <form method="POST" action="{{ route('monitor.performance.restart') }}" class="inline-form" data-confirm="Restart MariaDB now? It takes a few seconds: applications lose their connection and have to connect again. It does not start while a copy or a restore is running." data-confirm-label="Restart">@csrf<button type="submit" class="btn btn-sm">Restart MariaDB</button></form>
</div>
@endif

<div class="stat-tiles">
    <div class="stat-tile"><span>This server</span><strong>{{ Format::bytes((int) ($server['ram'] ?? 0)) }}</strong><small>{{ Format::many((int) ($server['cpus'] ?? 1), 'core') }}, {{ $disks[$server['disk'] ?? 'ssd'] ?? 'SSD' }}</small></div>
    <div class="stat-tile"><span>Memory for the data</span><strong>{{ Format::bytes($pool) }}</strong><small>{{ $data <= $pool ? 'all the data fits: '.Format::bytes($data) : Format::bytes($data).' of data on disk' }}</small></div>
    <div class="stat-tile"><span>Read from memory</span><strong>{{ $status['buffer_pool_hit'] === null ? '—' : $status['buffer_pool_hit'].'%' }}</strong><small>since MariaDB started</small></div>
    <div class="stat-tile"><span>Swap</span><strong>{{ $swap['total'] > 0 ? Format::bytes($swap['total']) : 'none' }}</strong><small>{{ $swap['total'] > 0 ? Format::bytes($swap['used']).' in use' : ($swap['note'] ?: 'off') }}{{ count($swap['files']) > 1 ? ', grown '.Format::many(count($swap['files']) - 1, 'time') : '' }}</small></div>
    @if (($state['memory_pressure'] ?? null) !== null)
    <div class="stat-tile"><span>Waiting for memory</span><strong>{{ round((float) $state['memory_pressure'], 1) }}%</strong><small>{{ $state['memory_pressure'] < 1 ? 'of the time: there is enough' : ($state['memory_pressure'] < 10 ? 'of the time: it is getting tight' : 'of the time: it needs more memory') }}</small></div>
    @endif
</div>

<form method="POST" action="{{ route('monitor.performance.update') }}" class="card">
    @csrf @method('PUT')
    <h2>How to set it</h2>
    <p class="card-sub">Mario works out the settings from the memory, the processors and the disk of the server, and applies them without a restart wherever MariaDB can.</p>
    <fieldset class="seg seg-spaced">
        <legend class="sr-only">Writes</legend>
        <label class="seg-option"><input type="radio" name="profile" value="fast" @checked(old('profile', $choices['profile']) === 'fast')><strong>Fast</strong><span>Commits reach the disk once a second. A crash of the server, not of MariaDB, can lose the last second.</span></label>
        <label class="seg-option"><input type="radio" name="profile" value="safe" @checked(old('profile', $choices['profile']) === 'safe')><strong>Safe</strong><span>Every commit reaches the disk before the application goes on. For payments and orders; writing is slower.</span></label>
    </fieldset>
    <div class="form-grid">
        <div class="field"><label for="memory">Memory for the data</label><div class="input-group"><input type="number" id="memory" name="memory" value="{{ old('memory', is_numeric($choices['memory']) ? $choices['memory'] : '') }}" min="5" max="90" placeholder="automatic"><span class="input-suffix">% of the server</span></div><p class="field-hint">Empty: what is left after the system, the panel and the connections.</p>@error('memory')<p class="field-error">{{ $message }}</p>@enderror</div>
        <div class="field"><label for="swap">Swap</label><select id="swap" name="swap"><option value="auto" @selected(old('swap', $swapChoice) === 'auto')>Automatic: it grows when it fills up, and shrinks when it is quiet</option><option value="fixed" @selected(old('swap', $swapChoice) === 'fixed')>A fixed size</option><option value="off" @selected(old('swap', $swapChoice) === 'off')>None</option></select>@if ($swap['note'])<p class="field-hint">{{ $swap['note'] }}</p>@endif</div>
        <div class="field" data-show-if="swap=fixed"><label for="swap_size">Size of the swap</label><div class="input-group"><input type="number" id="swap_size" name="swap_size" value="{{ old('swap_size', $swapChoice === 'fixed' ? $choices['swap'] : '') }}" min="0.25" max="64" step="0.25"><span class="input-suffix">GB</span></div>@error('swap_size')<p class="field-error">{{ $message }}</p>@enderror</div>
    </div>
    <input type="hidden" name="auto" value="0">
    <label class="check"><input type="checkbox" name="auto" value="1" @checked(old('auto', $choices['auto']))> <span>Follow the server: when it gets more memory or processors, set MariaDB again</span></label>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Apply</button></div>
</form>

<section class="card card-flush">
    <div class="card-head"><h2>What was chosen</h2>@if (! empty($state['applied_at']))<span class="muted text-sm" title="{{ $state['applied_at'] }}">{{ Carbon::parse($state['applied_at'])->diffForHumans() }}</span>@endif</div>
    <div class="table-wrap"><table>
        <thead><tr><th>Setting</th><th class="col-num">Value</th></tr></thead>
        <tbody>
        @foreach ($settings as $setting)
            <tr><td><span class="cell-main mono">{{ $setting['name'] }}</span><span class="cell-sub">{{ $setting['about'] }}</span></td><td class="col-num">{{ $setting['chosen'] }}@if ($setting['waits'] || ($setting['now'] !== null && $setting['now'] !== $setting['chosen']))<span class="cell-sub">now {{ $setting['now'] }}</span>@endif</td></tr>
        @endforeach
        </tbody>
    </table></div>
    @if (! empty($state['own']))<p class="card-foot muted text-sm"><span>Set by you, and left alone: @foreach ($state['own'] as $name)<code>{{ $name }}</code>{{ $loop->last ? '.' : ', ' }}@endforeach</span></p>@endif
    <p class="card-foot muted text-sm"><span>Settings of your own go in <code>/etc/mysql/mariadb.conf.d/99-local.cnf</code>: they win over these. Connections and timeouts are in <a href="{{ route('monitor.settings') }}">Limits and alerts</a>.</span></p>
</section>

@if ($around !== [])
<section class="card card-flush" id="around">
    <div class="card-head"><h2>Around MariaDB</h2></div>
    <div class="table-wrap"><table>
        <thead><tr><th>The rest of the server</th><th class="col-num">How it is</th></tr></thead>
        <tbody>
        @foreach ($around as $line)
            <tr><td><span class="cell-main">{{ $line['name'] }}</span><span class="cell-sub">{{ $line['about'] }}</span></td><td class="col-num">{{ $line['value'] }}</td></tr>
        @endforeach
        </tbody>
    </table></div>
</section>
@endif
@endunless
@endsection

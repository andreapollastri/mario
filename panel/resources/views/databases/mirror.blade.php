@extends('layouts.database', ['tab' => 'mirror'])

@use('App\Models\Mirror')
@use('App\Support\RuleSchedule')

@php
    $isAdmin = auth()->user()->isAdmin();
    $zone = config('app.timezone');
@endphp

@section('actions')
    @if ($mirror && $isAdmin)
        <form method="POST" action="{{ route('mirrors.run', $database) }}" class="inline-form">@csrf<button type="submit" class="btn btn-primary" @disabled($mirror->frozen() || $running->isNotEmpty())>Refresh now</button></form>
    @endif
@endsection

@section('database')
@include('partials.running')
@if ($mirror)
    @php($state = $mirror->state())
    @if ($mirror->frozen())
    <section class="card danger-zone">
        <h2>It is frozen, and waits for you</h2>
        <p>{{ ucfirst((string) $mirror->frozen_reason) }}</p>
        <p class="muted text-sm">So as not to lose it too, the mirror keeps what it had on {{ $mirror->refreshed_at?->timezone($zone)->format('M j, Y H:i') }}, and nothing in its history expires.</p>
        <ul class="choices">
            <li><strong>The data was lost by mistake</strong><span>Take it back: open a version from the history below and restore it over the source.</span><a class="btn btn-sm" href="#history">Look at the history</a></li>
            @if ($isAdmin)<li><strong>The source is right</strong><span>It was cleaned up on purpose. The mirror follows it again, and its history starts expiring again.</span><form method="POST" action="{{ route('mirrors.accept', $database) }}" class="inline-form" data-confirm="The mirror becomes what the source is now, and its history starts expiring again." data-confirm-title="Follow the source again?" data-confirm-label="Follow it" data-confirm-danger>@csrf<button type="submit" class="btn btn-sm btn-danger">Follow it</button></form></li>@endif
        </ul>
    </section>
    @endif

    <section class="card">
        <div class="mirror-flow">
            <div class="mirror-end"><span class="muted text-sm">Source</span><strong>@if ($mirror->source && auth()->user()->canIn($mirror->source, \App\Access\DatabaseRole::Anonymized))<a href="{{ route('databases.show', $mirror->source) }}">{{ $mirror->source->name }}</a>@else{{ $mirror->connection_id !== null ? $mirror->remote_database : $mirror->sourceLabel() }}@endif</strong><small>{{ $mirror->connection_id !== null ? 'on '.($mirror->remote?->name ?? 'a deleted connection') : 'on this server' }}</small></div>
            <div class="mirror-way"><span class="path-arrow" aria-hidden="true">→</span><small>{{ $mirror->anonymize ? 'personal data replaced' : 'as it is' }}</small></div>
            <div class="mirror-end"><span class="muted text-sm">Mirror</span><strong>{{ $database->name }}</strong><small>nobody can write to it</small></div>
            <span class="badge {{ $state['badge'] }}">{{ $state['label'] }}</span>
        </div>
        <dl class="kv">
            <dt>Shows the source as it was</dt><dd>{{ $mirror->refreshed_at ? $mirror->refreshed_at->diffForHumans().', on '.$mirror->refreshed_at->timezone($zone)->format('M j, Y H:i') : 'It is not filled yet' }}</dd>
            <dt>Last refresh</dt><dd>@if ($mirror->status === 'failed')<span class="field-error">{{ $mirror->message }}</span> <span class="cell-sub">The mirror still has what it had before.</span>@else{{ $mirror->message ?? '—' }}@endif</dd>
            @if ($mirror->enabled)<dt>Refreshes</dt><dd>{{ ucfirst(implode('; ', array_map(RuleSchedule::describeKept(...), $mirror->rules))) }}</dd>@endif
            <dt>Next refresh</dt><dd>@if ($next = $mirror->next()){{ $next->diffForHumans() }}, on {{ $next->timezone($zone)->format('M j, H:i') }}@elseif ($mirror->frozen())When you decide what to do @else Only by hand: its schedule is off @endif</dd>
        </dl>
    </section>

    <section class="card card-flush backup-section" id="history">
        <div class="card-head"><h2>History <span class="count">{{ $history->total() }}</span></h2></div>
        @if ($history->isEmpty())<div class="empty"><p>Each refresh leaves its version here, for as long as its frequency says.</p></div>
        @else @include('databases.partials.copies', ['backups' => $history]) @endif
    </section>

    @if ($isAdmin)
    <form method="POST" action="{{ route('mirrors.update', $database) }}" class="card" id="schedule" data-schedule>
        @csrf @method('PUT')
        <h2>Schedule</h2>
        <label class="check"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $mirror->enabled))><span>Refresh it on a schedule<small>Off, it is refreshed only when somebody presses “Refresh now”.</small></span></label>
        <div class="plan-step" data-when-enabled>@include('partials.rules', ['rules' => $mirror->rules, 'verb' => 'Refresh it', 'keeps' => 'and keep each version for', 'thing' => 'version', 'saved' => true])</div>
        <div class="plan-step"><label class="check"><input type="checkbox" name="anonymize" value="1" @checked(old('anonymize', $mirror->anonymize))><span>Replace personal data<small>{{ $mirror->source ? 'As the Anonymization tab of '.$mirror->source->name.' says.' : 'As the Anonymization tab of this mirror says.' }} It counts from the next refresh: the versions already in the history stay as they are.</small></span></label></div>
        <div class="form-actions"><button type="submit" class="btn btn-primary">Save</button></div>
    </form>
    @endif
@else
    <section class="card card-flush">
        <div class="card-head"><h2>Mirrors of {{ $database->name }} <span class="count">{{ $mirrors->count() }}</span></h2></div>
        @if ($mirrors->isEmpty())
            <div class="empty"><p>None yet. For reports that must not slow {{ $database->name }} down, for developers who must not see personal data, or to have yesterday at hand.</p></div>
        @else
        <div class="table-wrap"><table><thead><tr><th>Mirror</th><th>State</th><th class="hide-sm">As it was</th><th class="hide-sm">Refreshes</th></tr></thead><tbody>
            @foreach ($mirrors as $item)
                @php($state = $item->state())
                <tr><td><a href="{{ route('databases.mirror', $item->database) }}" class="cell-main">{{ $item->database->name }}</a>@if ($item->anonymize)<span class="cell-sub">without personal data</span>@endif</td><td><span class="badge {{ $state['badge'] }}">{{ $state['label'] }}</span></td><td class="muted text-sm hide-sm">{{ $item->refreshed_at?->diffForHumans() ?? 'not filled yet' }}</td><td class="muted text-sm hide-sm">{{ $item->enabled ? implode(', ', array_map(RuleSchedule::describe(...), $item->rules)) : 'by hand' }}</td></tr>
            @endforeach
        </tbody></table></div>
        @endif
    </section>
    @if ($isAdmin)
    <form method="POST" action="{{ route('mirrors.store', $database) }}" class="card" data-schedule>
        @csrf
        <h2>New mirror of {{ $database->name }}</h2>
        <div class="field"><label for="mirror-name">Name of the mirror</label><input type="text" id="mirror-name" name="name" value="{{ old('name', Str::limit($database->name, 56, '').'_mirror') }}" class="input-mono" maxlength="63" required autocomplete="off" autocapitalize="none" spellcheck="false">@error('name') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="plan-step"><h3>When does it refresh?</h3>
            <p class="card-sub">Each time the mirror becomes what the source is at that moment. The version stays in its history too, to look at or to take back.</p>
            @include('partials.rules', ['rules' => Mirror::DEFAULT_RULES, 'verb' => 'Refresh it', 'keeps' => 'and keep each version for', 'thing' => 'version'])
        </div>
        <div class="plan-step"><label class="check"><input type="checkbox" name="anonymize" value="1" @checked(old('anonymize'))><span>Replace personal data<small>Names, emails and the rest become invented ones, as the <a href="{{ route('anonymization.show', $database) }}">Anonymization tab</a> says.</small></span></label></div>
        <div class="form-actions"><button type="submit" class="btn btn-primary">Create and fill it</button></div>
    </form>
    @endif
@endif
@include('mirrors.how')
@endsection

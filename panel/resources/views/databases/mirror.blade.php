@extends('layouts.database', ['tab' => 'mirror'])

@use('App\Models\Mirror')
@use('App\Support\RuleSchedule')

@php($isAdmin = auth()->user()->isAdmin())

@section('actions')
    @if ($mirror && $isAdmin)
        <form method="POST" action="{{ route('mirrors.run', $database) }}" class="inline-form">@csrf<button type="submit" class="btn btn-primary" @disabled($mirror->frozen() || $running->isNotEmpty())>Refresh now</button></form>
    @endif
@endsection

@section('database')
@include('partials.running')
@if ($mirror)
    @if ($mirror->frozen())
    <section class="card danger-zone">
        <h2>Frozen</h2>
        <p>{{ $mirror->frozen_reason }}</p>
        <p class="muted text-sm">The mirror keeps what it had on {{ $mirror->refreshed_at?->timezone(config('app.timezone'))->format('M j, Y H:i') }}, and nothing in its history expires, until somebody decides. If the data was lost by mistake, take it from here.</p>
        @if ($isAdmin)<form method="POST" action="{{ route('mirrors.accept', $database) }}" class="form-actions" data-confirm="The mirror becomes what the source is now, and its history starts expiring again." data-confirm-title="Follow the source again?" data-confirm-label="Follow it" data-confirm-danger>@csrf<button type="submit" class="btn btn-danger">The source is right: follow it</button></form>@endif
    </section>
    @endif

    <section class="card">
        <h2>State</h2>
        <dl class="kv">
            <dt>Copies</dt><dd>@if ($mirror->source)<a href="{{ route('databases.show', $mirror->source) }}">{{ $mirror->source->name }}</a>@else{{ $mirror->sourceLabel() }}@endif{{ $mirror->anonymize ? ', with personal data replaced' : '' }}</dd>
            <dt>As it was</dt><dd>{{ $mirror->refreshed_at ? $mirror->refreshed_at->timezone(config('app.timezone'))->format('M j, Y H:i').', '.$mirror->refreshed_at->diffForHumans() : 'not filled yet' }}</dd>
            <dt>Last run</dt><dd>@if ($mirror->status === 'failed')<span class="badge badge-danger">failed</span> {{ $mirror->message }}@else{{ $mirror->message ?? '—' }}@endif</dd>
            <dt>Next run</dt><dd>{{ $mirror->next()?->diffForHumans() ?? 'none' }}</dd>
        </dl>
        <p class="field-hint">Applications can read a mirror, never write to it. If the source suddenly holds far fewer rows, the mirror freezes instead of losing them too.</p>
    </section>

    <section class="card card-flush">
        <div class="card-head"><h2>History <span class="count">{{ $history->total() }}</span></h2></div>
        @if ($history->isEmpty())<div class="empty"><p>Each run leaves a copy here, for as long as its rule says.</p></div>
        @else @include('databases.partials.copies', ['backups' => $history]) @endif
    </section>

    @if ($isAdmin)
    <form method="POST" action="{{ route('mirrors.update', $database) }}" class="card">
        @csrf @method('PUT')
        <h2>When</h2>
        <label class="toggle-row"><span><strong>Refresh on a schedule</strong></span><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $mirror->enabled))></label>
        @include('partials.rules', ['rules' => $mirror->rules])
        <label class="toggle-row"><span><strong>Replace personal data</strong><br><span class="muted text-sm">{{ $mirror->source ? 'As the Anonymization tab of '.$mirror->source->name.' says.' : 'As the Anonymization tab of this mirror says.' }}</span></span><input type="checkbox" name="anonymize" value="1" @checked(old('anonymize', $mirror->anonymize))></label>
        <div class="form-actions"><button type="submit" class="btn btn-primary">Save</button></div>
    </form>
    @endif
@else
    <section class="card card-flush">
        <div class="card-head"><h2>Mirrors of {{ $database->name }} <span class="count">{{ $mirrors->count() }}</span></h2></div>
        @if ($mirrors->isEmpty())
            <div class="empty"><p>A mirror is a read-only copy that refreshes itself and keeps its history: for reports, for development without personal data, or to have yesterday's data at hand.</p></div>
        @else
        <div class="table-wrap"><table><thead><tr><th>Mirror</th><th>As it was</th><th class="hide-sm">Refreshed</th></tr></thead><tbody>
            @foreach ($mirrors as $item)
                <tr><td><a href="{{ route('databases.mirror', $item->database) }}" class="cell-main">{{ $item->database->name }}</a> @if ($item->frozen())<span class="badge badge-danger">frozen</span>@endif @if ($item->anonymize)<span class="badge badge-muted">anonymized</span>@endif</td><td class="muted text-sm">{{ $item->refreshed_at?->diffForHumans() ?? 'not filled yet' }}</td><td class="muted text-sm hide-sm">{{ $item->enabled ? implode(', ', array_map(RuleSchedule::describe(...), $item->rules)) : 'by hand' }}</td></tr>
            @endforeach
        </tbody></table></div>
        @endif
    </section>
    @if ($isAdmin)
    <form method="POST" action="{{ route('mirrors.store', $database) }}" class="card">
        @csrf
        <h2>New mirror</h2>
        <div class="field"><label for="mirror-name">Name of the mirror</label><input type="text" id="mirror-name" name="name" value="{{ old('name', Str::limit($database->name, 56, '').'_mirror') }}" class="input-mono" maxlength="63" required autocomplete="off" autocapitalize="none" spellcheck="false">@error('name') <p class="field-error">{{ $message }}</p> @enderror</div>
        @include('partials.rules', ['rules' => Mirror::DEFAULT_RULES])
        <label class="toggle-row"><span><strong>Replace personal data</strong><br><span class="muted text-sm">As the <a href="{{ route('anonymization.show', $database) }}">Anonymization tab</a> says.</span></span><input type="checkbox" name="anonymize" value="1" @checked(old('anonymize'))></label>
        <div class="form-actions"><button type="submit" class="btn btn-primary">Create the mirror</button></div>
    </form>
    @endif
@endif
@endsection

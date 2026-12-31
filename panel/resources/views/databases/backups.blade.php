@extends('layouts.database', ['tab' => 'backups'])

@use('App\Support\Format')
@use('App\Support\RuleSchedule')

@php($isAdmin = auth()->user()->isAdmin())

@section('actions')
    <button type="button" class="btn" data-dialog-open="#upload">Upload a dump</button>
    <button type="button" class="btn btn-primary" data-dialog-open="#backup-now">Back up now</button>
@endsection

@section('database')
@include('partials.running')

<section class="card backup-section plan-summary">
    <div class="mirror-flow">
        <div class="mirror-end"><span class="muted text-sm">Last copy</span><strong>@if ($last)<a href="{{ route('backups.show', $last) }}">{{ $last->created_at?->diffForHumans() }}</a>@else none yet @endif</strong><small>{{ $last ? Format::bytes($last->size).($last->isRemote() ? ', also at '.($last->remote->name ?? 'its destination') : ', on this server') : 'If it is lost, it is gone' }}</small></div>
        <div class="mirror-end"><span class="muted text-sm">Next one</span><strong>{{ $plan?->next()?->diffForHumans() ?? 'not scheduled' }}</strong><small>{{ $plan?->enabled ? implode(', ', array_map(RuleSchedule::describe(...), $plan->rules)) : 'only when somebody asks' }}</small></div>
        <div class="mirror-end"><span class="muted text-sm">Goes to</span><strong>{{ $plan?->remote?->name ?? 'this server only' }}</strong><small>{{ $plan?->remote ? ($plan->keep_local ? 'and stays here too' : 'and does not stay here') : 'lost with it, if it breaks' }}</small></div>
        @if ($plan?->enabled)<span class="badge badge-ok">Schedule on</span>
        @else<span class="badge badge-warn">{{ $plan ? 'Schedule off' : 'No schedule' }}</span>@endif
    </div>
    @if ($failed)<p class="field-error">The last backup failed {{ $failed->finished_at?->diffForHumans() }}: {{ $failed->message }} <a href="{{ route('tasks.show', $failed) }}">Details</a></p>@endif
</section>

<details class="card backup-section fold" id="schedule" @if ($plan === null || $errors->any()) open @endif>
<summary><strong>Schedule</strong><span class="muted text-sm">When copies are made, how long they stay, where else they go</span></summary>
<form method="POST" action="{{ route('backups.plan', $database) }}" data-schedule>
    @csrf @method('PUT')
    <label class="check">
        <input type="hidden" name="enabled" value="0">
        <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $plan === null || $plan->enabled))>
        <span>Back up {{ $database->name }} on a schedule<small>Off, copies are made only when somebody presses “Back up now”.</small></span>
    </label>

    <div data-when-enabled>
    <section class="plan-step">
        <h3>1. When?</h3>
        @include('partials.rules', ['keeps' => 'Keep here for'])
        <p class="field-hint" data-remote-only hidden>Copies do not stay on this server: this time counts for the ones that could not be sent.</p>
    </section>

    <section class="plan-step">
        <h3>2. Where else?</h3>
        @if ($isAdmin && $destinations !== [])
            <div class="form-grid">
                <div class="field">
                    <label for="plan-connection">Send each copy to</label>
                    <select id="plan-connection" name="connection_id">
                        <option value="">Nowhere: this server only</option>
                        @foreach ($destinations as $destination)
                            <option value="{{ $destination['id'] }}" @selected((int) old('connection_id', $plan?->connection_id) === $destination['id'])>{{ $destination['name'] }} — {{ $destination['location'] }}</option>
                        @endforeach
                    </select>
                    @error('connection_id') <p class="field-error">{{ $message }}</p> @enderror
                    <p class="field-hint"><a href="{{ route('backups.destinations') }}">All destinations</a></p>
                </div>
                <div class="field" data-remote-options>
                    <label for="remote-keep">Keep it there for</label>
                    <div class="input-group">
                        <input type="number" id="remote-keep" name="remote_keep_days" value="{{ old('remote_keep_days', $plan?->remote_keep_days) }}" min="1" max="3650" placeholder="for good">
                        <span class="input-suffix">days</span>
                    </div>
                    @error('remote_keep_days') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field field-wide" data-remote-options>
                    <input type="hidden" name="keep_local" value="0">
                    <label class="check">
                        <input type="checkbox" name="keep_local" value="1" @checked(old('keep_local', $plan?->keep_local ?? true))>
                        <span>Keep it on this server too<small>Restoring from here is faster. Off, the file goes as soon as it has arrived there.</small></span>
                    </label>
                </div>
            </div>
        @elseif ($isAdmin)
            <p class="text-sm">Copies stay on this server, and are lost with it. <a href="{{ route('connections.create', ['provider' => 'aws']) }}">Add an S3 bucket</a> or <a href="{{ route('connections.create', ['provider' => 'sftp']) }}">an SFTP server</a>, and choose it here.</p>
        @else
            <p class="text-sm">{{ $plan?->remote ? $plan->remote->name.($plan->keep_local ? ', and this server' : ' only') : 'This server only' }}. An administrator chooses where copies go.</p>
            <input type="hidden" name="keep_local" value="{{ (int) ($plan?->keep_local ?? true) }}">
        @endif
    </section>

    <section class="plan-step">
        <h3>3. Does it restore?</h3>
        <label class="check">
            <input type="checkbox" name="verify" value="1" @checked(old('verify', $plan?->verify))>
            <span>Try every scheduled copy<small>Mario restores it in a temporary database and counts the rows. It takes about as long as a restore, and nobody notices.</small></span>
        </label>
    </section>
    </div>
    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save the schedule</button>
        <span class="text-sm muted" role="status" data-plan-status data-off="No copy is made by itself. The ones there are keep their time."></span>
    </div>
</form>
</details>

<section class="card card-flush backup-section" id="history">
    <div class="card-head"><h2>Copies <span class="count">{{ $backups->total() }}</span></h2></div>
    @if ($backups->isEmpty())
        <div class="empty"><h3>No copies yet</h3><p>“Back up now” makes one, and changes nothing in the schedule.</p></div>
    @else
        @include('databases.partials.copies')
    @endif
</section>

<dialog id="backup-now" aria-labelledby="backup-now-title"><form method="POST" action="{{ route('backups.store', $database) }}">@csrf
    <div class="dialog-body"><h2 class="dialog-title" id="backup-now-title">Back up {{ $database->name }}</h2><p>This creates one copy now. Your automatic schedule stays the same.</p>
        <div class="field" style="margin-top:1rem"><label for="backup-note">Note</label><input type="text" id="backup-note" name="note" maxlength="200" placeholder="Before the release"></div>
        <div class="field"><label for="backup-keep">Keep it for <span class="muted text-sm">— empty: until you delete it</span></label><div class="input-group"><input type="number" id="backup-keep" name="keep_days" min="1" max="3650"><span class="input-suffix">days</span></div></div>
        @if ($isAdmin && $destinations !== [])<div class="field"><label for="backup-connection">Storage destination</label><select id="backup-connection" name="connection_id"><option value="">This server only</option>@foreach ($destinations as $destination)<option value="{{ $destination['id'] }}" @selected($plan?->connection_id === $destination['id'])>{{ $destination['name'] }}</option>@endforeach</select></div>
        @elseif ($plan?->remote)<label class="checkbox-inline"><input type="checkbox" name="connection_id" value="{{ $plan->connection_id }}" checked> Send it to {{ $plan->remote->name }} too</label>@endif
        <label class="checkbox-inline"><input type="checkbox" name="anonymize" value="1"> Without personal data</label>
        <label class="checkbox-inline"><input type="checkbox" name="verify" value="1"> Test restore in a temporary database</label>
    </div>
    <div class="dialog-actions"><button type="button" class="btn" data-dialog-close>Cancel</button><button type="submit" class="btn btn-primary">Back up</button></div>
</form></dialog>

<dialog id="upload" aria-labelledby="upload-title"><form method="POST" action="{{ route('backups.upload', $database) }}" data-upload data-max="{{ $maxBytes }}">@csrf
    <div class="dialog-body"><h2 class="dialog-title" id="upload-title">Upload a dump</h2><p>A <code>.sql</code>, <code>.sql.gz</code> or <code>.zip</code> file from mariadb-dump, mysqldump or another panel, up to {{ Format::bytes($maxBytes) }}. It becomes a copy like the others: nothing changes in {{ $database->name }} until you restore it.</p>
        <div class="field" style="margin-top:1rem"><input type="file" name="file" accept=".sql,.gz,.zip,application/sql,application/gzip,application/zip" required aria-label="File"></div>
        <div data-upload-progress hidden><span class="progress"><span class="progress-fill" data-upload-fill></span></span><p class="meter-caption"><span data-upload-text></span></p></div>
        <p class="field-error" data-upload-error hidden></p>
    </div>
    <div class="dialog-actions"><button type="button" class="btn" data-dialog-close>Cancel</button><button type="submit" class="btn btn-primary">Upload</button></div>
</form></dialog>
@endsection

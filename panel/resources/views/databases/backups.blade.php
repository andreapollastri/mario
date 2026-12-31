@extends('layouts.database', ['tab' => 'backups'])

@use('App\Support\Format')

@php($isAdmin = auth()->user()->isAdmin())

@section('actions')
    <button type="button" class="btn" data-dialog-open="#upload">Upload a dump</button>
    <button type="button" class="btn btn-primary" data-dialog-open="#backup-now">Back up now</button>
@endsection

@section('database')
@include('partials.running')

<form method="POST" action="{{ route('backups.plan', $database) }}" class="card backup-section" id="schedule" data-backup-plan>
    @csrf @method('PUT')
    <div class="card-head">
        <h2>Automatic backups
            @if ($plan?->enabled)<span class="badge badge-ok">Active</span>
            @else<span class="badge badge-muted">{{ $plan ? 'Paused' : 'Not set up' }}</span>@endif
        </h2>
        <a class="btn btn-sm" href="#history">Backup history ({{ $backups->total() }})</a>
    </div>
    @if ($plan?->enabled)
        <p class="card-sub">Next backup <strong>{{ $plan->next()?->timezone(config('app.timezone'))->format('M j, H:i T') }}</strong> · {{ $plan->remote?->name ?? 'This server only' }}{{ $plan->remote && $plan->keep_local ? ' + local copy' : '' }}</p>
    @else
        <p class="card-sub">Automatic backups are off. Save with the checkbox selected to start the schedule.</p>
    @endif
    <label class="check">
        <input type="hidden" name="enabled" value="0">
        <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $plan === null || $plan->enabled))>
        <strong>Enable scheduled backups for {{ $database->name }}</strong>
    </label>

    <section class="plan-step">
        <div class="card-head">
            <h3>1. Backup destination</h3>
            @if ($isAdmin) @include('backups.add-destination') @endif
        </div>
        @if ($isAdmin && $destinations !== [])
            <div class="form-grid">
                <div class="field field-wide">
                    <label for="plan-connection">Where should scheduled backups go?</label>
                    <select id="plan-connection" name="connection_id">
                        <option value="">This server only</option>
                        @foreach ($destinations as $destination)
                            <option value="{{ $destination['id'] }}" @selected((int) old('connection_id', $plan?->connection_id) === $destination['id'])>{{ $destination['name'] }} — {{ $destination['location'] }}</option>
                        @endforeach
                    </select>
                    @error('connection_id') <p class="field-error">{{ $message }}</p> @enderror
                    <p class="field-hint"><a href="{{ route('backups.index') }}#destinations">Manage destinations and check connections</a></p>
                </div>
                <div class="field" data-remote-options>
                    <label for="remote-keep">Remote retention</label>
                    <div class="input-group">
                        <input type="number" id="remote-keep" name="remote_keep_days" value="{{ old('remote_keep_days', $plan?->remote_keep_days) }}" min="1" max="3650" placeholder="No expiry">
                        <span class="input-suffix">days</span>
                    </div>
                    <p class="field-hint">Leave blank for no automatic expiry at the destination.</p>
                    @error('remote_keep_days') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="field" data-remote-options>
                    <input type="hidden" name="keep_local" value="0">
                    <label class="check">
                        <input type="checkbox" name="keep_local" value="1" @checked(old('keep_local', $plan?->keep_local ?? true))>
                        <span>Keep a local copy too<small>Uncheck to remove the local file after a successful upload.</small></span>
                    </label>
                </div>
            </div>
        @elseif ($isAdmin)
            <p class="text-sm">Backups stay on this server. To store them off site, add an S3-compatible bucket or SFTP server first, then select it here.</p>
        @else
            <p class="text-sm">{{ $plan?->remote ? $plan->remote->name.($plan->keep_local ? ' + a local copy' : ' only') : 'This server only' }}. An administrator manages S3 and SFTP destinations.</p>
            <input type="hidden" name="keep_local" value="{{ (int) ($plan?->keep_local ?? true) }}">
        @endif
    </section>

    <section class="plan-step">
        <div class="card-head">
            <h3>2. Frequency and retention</h3>
            <button type="button" class="btn btn-sm" data-add-rule hidden>+ Add frequency</button>
        </div>
        <p class="card-sub">Choose hourly, every 6 or 12 hours, daily or weekly. Combine up to six frequencies.</p>
        @include('partials.rules', ['backupRules' => true])
        <p class="field-hint" data-hourly hidden>For hourly backups, only the minutes in the time field apply.</p>
        <p class="field-hint" data-remote-only hidden>With local storage off, retention here applies to local files left after a failed upload. Remote retention is set above.</p>
    </section>

    <section class="plan-step">
        <h3>3. Restore test <span class="muted text-sm">(optional)</span></h3>
        <label class="check">
            <input type="checkbox" name="verify" value="1" @checked(old('verify', $plan?->verify))>
            <span>Test each scheduled backup<small>Mario restores it into a temporary database, counts the rows and removes the test database. This takes about as long as a restore.</small></span>
        </label>
    </section>
    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Save schedule</button>
        <span class="text-sm muted" role="status" data-plan-status></span>
    </div>
</form>
@push('scripts')
    <script src="{{ asset('js/backup-plan.js') }}?v={{ filemtime(public_path('js/backup-plan.js')) }}" defer></script>
@endpush

<section class="card card-flush backup-section" id="history">
    <div class="card-head">
        <h2>Backup history <span class="count">{{ $backups->total() }}</span></h2>
        @if ($isAdmin)<a href="{{ route('backups.index') }}#schedules" class="btn btn-sm">All schedules</a>@endif
    </div>
    @if ($backups->isEmpty())
        <div class="empty"><h3>No backups yet</h3><p>Use Back up now to create a single copy without changing the schedule.</p></div>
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

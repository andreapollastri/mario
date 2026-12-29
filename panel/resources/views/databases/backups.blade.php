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

<section class="card card-flush">
    <div class="card-head"><h2>Copies <span class="count">{{ $backups->total() }}</span></h2></div>
    @if ($backups->isEmpty())
        <div class="empty"><h3>No copies yet</h3><p>{{ $plan?->enabled ? 'The first one is made '.$plan->next()?->diffForHumans().'.' : 'Choose when below, or make one now.' }}</p></div>
    @else
        @include('databases.partials.copies')
    @endif
</section>

<form method="POST" action="{{ route('backups.plan', $database) }}" class="card">
    @csrf @method('PUT')
    <h2>Schedule</h2>
    <p class="card-sub">{{ $plan?->enabled ? ucfirst(implode(', ', array_map(RuleSchedule::describe(...), $plan->rules))).'. The next one is '.$plan->next()?->diffForHumans().'.' : 'Off: copies are made only when you ask.' }}</p>
    <label class="toggle-row"><span><strong>Back up on a schedule</strong></span><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $plan === null || $plan->enabled))></label>
    @include('partials.rules')
    <label class="toggle-row"><span><strong>Try every copy</strong><br><span class="muted text-sm">Each one is restored into an empty database, its rows are counted, and it is thrown away. It takes as long as a restore.</span></span><input type="checkbox" name="verify" value="1" @checked(old('verify', $plan?->verify))></label>

    <h3 style="margin:1.2rem 0 .4rem">Also outside this server</h3>
    @if ($isAdmin)
        @if ($destinations === [])
            <p class="muted text-sm">A copy next to the data is lost with it. <a href="{{ route('connections.create', ['provider' => 'aws']) }}">Add an S3 bucket</a> or <a href="{{ route('connections.create', ['provider' => 'sftp']) }}">an SFTP server</a> to send each copy there too.</p>
        @else
            <div class="form-grid">
                <div class="field"><label for="plan-connection">Send each copy to</label><select id="plan-connection" name="connection_id"><option value="">Nowhere else</option>@foreach ($destinations as $destination)<option value="{{ $destination['id'] }}" @selected((int) old('connection_id', $plan?->connection_id) === $destination['id'])>{{ $destination['name'] }} — {{ $destination['location'] }}</option>@endforeach</select>@error('connection_id') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div class="field"><label for="remote-keep">Keep them there for <span class="muted text-sm">— empty: as long as here</span></label><div class="input-group"><input type="number" id="remote-keep" name="remote_keep_days" value="{{ old('remote_keep_days', $plan?->remote_keep_days) }}" min="1" max="3650"><span class="input-suffix">days</span></div></div>
                <div class="field field-wide"><input type="hidden" name="keep_local" value="0"><label class="checkbox-inline"><input type="checkbox" name="keep_local" value="1" @checked(old('keep_local', $plan?->keep_local ?? true))> Keep a copy here too: restoring is faster</label></div>
            </div>
        @endif
    @else
        <p class="muted text-sm">{{ $plan?->remote ? 'Each copy is sent to '.$plan->remote->name.' too.' : 'Copies stay on this server. An admin can send them to S3 or SFTP.' }}</p>
        <input type="hidden" name="keep_local" value="{{ (int) ($plan?->keep_local ?? true) }}">
    @endif
    <div class="form-actions"><button type="submit" class="btn btn-primary">Save the schedule</button></div>
</form>

<dialog id="backup-now" aria-labelledby="backup-now-title"><form method="POST" action="{{ route('backups.store', $database) }}">@csrf
    <div class="dialog-body"><h2 class="dialog-title" id="backup-now-title">Back up {{ $database->name }}</h2><p>The database keeps working while it is copied.</p>
        <div class="field" style="margin-top:1rem"><label for="backup-note">Note</label><input type="text" id="backup-note" name="note" maxlength="200" placeholder="Before the release"></div>
        <div class="field"><label for="backup-keep">Keep it for <span class="muted text-sm">— empty: until you delete it</span></label><div class="input-group"><input type="number" id="backup-keep" name="keep_days" min="1" max="3650"><span class="input-suffix">days</span></div></div>
        @if ($isAdmin && $destinations !== [])<div class="field"><label for="backup-connection">Also send it to</label><select id="backup-connection" name="connection_id"><option value="">Nowhere else</option>@foreach ($destinations as $destination)<option value="{{ $destination['id'] }}" @selected($plan?->connection_id === $destination['id'])>{{ $destination['name'] }}</option>@endforeach</select></div>
        @elseif ($plan?->remote)<label class="checkbox-inline"><input type="checkbox" name="connection_id" value="{{ $plan->connection_id }}" checked> Send it to {{ $plan->remote->name }} too</label>@endif
        <label class="checkbox-inline"><input type="checkbox" name="anonymize" value="1"> Without personal data</label>
        <label class="checkbox-inline"><input type="checkbox" name="verify" value="1"> Try it: restore it into an empty database</label>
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

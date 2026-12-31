@extends('layouts.app')

@use('App\Support\Format')

@section('title', 'Copy of '.$backup->database_name.' — '.config('app.name'))
@section('crumbs')
    @if ($database)<a href="{{ route('databases.show', $database) }}">{{ $database->name }}</a><span class="sep">/</span><a href="{{ $database->isMirror() ? route('databases.mirror', $database) : route('databases.backups', $database) }}">{{ $database->isMirror() ? 'Mirror' : 'Backups' }}</a>
    @else<a href="{{ route('backups.index') }}">Backups</a><span class="sep">/</span><a href="{{ route('backups.history') }}">History</a>@endif
    <span class="sep">/</span><span>{{ $backup->created_at?->timezone(config('app.timezone'))->format('M j, H:i') }}</span>
@endsection

@section('content')
@php($isAdmin = auth()->user()->isAdmin())
@php($tables = array_map(strval(...), array_keys($backup->manifest ?? [])))
<div class="page-head">
    <div><h1 class="page-title">{{ $backup->database_name }}, {{ $backup->created_at?->timezone(config('app.timezone'))->format('M j, Y H:i') }}</h1><p class="page-sub">{{ $backup->kindLabel() }}{{ $backup->creator ? ', by '.$backup->creator->name : '' }}{{ $backup->note ? ' · '.$backup->note : '' }}</p></div>
    <div class="page-actions">
        @if ($database && ! $database->isMirror())
            <a class="btn" href="{{ route('databases.backups', $database) }}#schedule">Backup schedule</a>
        @endif
        <form method="POST" action="{{ route('backups.verify', $backup) }}" class="inline-form">@csrf<button type="submit" class="btn">Test restore</button></form>
        <a href="{{ route('backups.download', $backup) }}" class="btn btn-primary">Download</a>
    </div>
</div>

<section class="card">
    <dl class="kv">
        <dt>Size</dt><dd>{{ Format::bytes($backup->size) }}{{ $backup->raw_size ? ', '.Format::bytes($backup->raw_size).' of SQL' : '' }}</dd>
        <dt>Holds</dt><dd>@if ($backup->manifest === null)<span class="muted">not counted</span>@else{{ count($tables) }} {{ Str::plural('table', count($tables)) }}, {{ number_format((int) $backup->rows()) }} rows{{ $backup->anonymized ? ', without personal data' : '' }}@endif</dd>
        <dt>Where, and until when</dt><dd>@include('backups.retention')@if ($backup->isRemote())<span class="cell-sub mono">{{ $backup->remote_path }}</span>@endif @if ($backup->remote_error)<span class="field-error">Not sent: {{ $backup->remote_error }}</span>@endif</dd>
        <dt>Checked</dt><dd>@if ($backup->verify_error)<span class="field-error">{{ $backup->verify_error }}</span>@elseif ($backup->verified_at)Restored and counted {{ $backup->verified_at->diffForHumans() }}@else<span class="muted">Not tried yet. “Test restore” restores it in a temporary database, and counts the rows.</span>@endif</dd>
        @if ($backup->expires_at || $backup->pinned)<dt>Its time</dt><dd>{{ $backup->pinned ? 'It stays until you delete it.' : 'It goes by itself.' }} <form method="POST" action="{{ route('backups.pin', $backup) }}" class="inline-form">@csrf<button type="submit" class="link-btn">{{ $backup->pinned ? 'Let it expire' : 'Keep it for good' }}</button></form></dd>@endif
        @if ($backup->sha256)<dt>SHA-256</dt><dd class="mono text-sm" style="overflow-wrap:anywhere">{{ $backup->sha256 }}</dd>@endif
    </dl>
</section>

<section class="card backup-section" id="restore">
    <h2>Restore</h2>
    @if ($targets->isNotEmpty())
    @php($target = old('_target', $database && ! $database->isMirror() ? $database->name : ($targets->contains($backup->database_name) ? $backup->database_name : $targets->first())))
    <form method="POST" action="{{ route('backups.restore', [$target, $backup->id]) }}" data-restore data-action="{{ route('backups.restore', ['__name__', $backup->id]) }}">
        @csrf
        <p class="card-sub">What the database holds now is copied first, so you can go back.</p>
        <div class="form-grid">
            <div class="field"><label for="target">Into</label><select id="target" name="_target" data-restore-target>@foreach ($targets as $name)<option value="{{ $name }}" @selected($name === $target)>{{ $name }}</option>@endforeach</select></div>
            <div class="field"><label for="confirm">Type its name to replace what it holds</label><input type="text" id="confirm" name="confirm" class="input-mono" autocomplete="off" autocapitalize="none" spellcheck="false" required placeholder="{{ $target }}">@error('confirm') <p class="field-error">{{ $message }}</p> @enderror</div>
            @if (count($tables) > 1)
            <div class="field field-wide">
                <fieldset class="seg">
                    <label class="seg-option"><input type="radio" name="what" value="all" @checked(old('what', 'all') === 'all')><strong>Everything</strong><span>The database becomes what the copy is. Tables made since then go.</span></label>
                    <label class="seg-option"><input type="radio" name="what" value="some" @checked(old('what') === 'some')><strong>Some tables</strong><span>Only these are replaced. The others stay as they are.</span></label>
                </fieldset>
            </div>
            <div class="field field-wide" data-show-if="what=some"><div class="pick">@foreach ($tables as $name)<label class="pick-option"><input type="checkbox" name="tables[]" value="{{ $name }}" @checked(in_array($name, (array) old('tables', []), true))><span>{{ $name }} <small class="muted">{{ Format::count((int) $backup->manifest[$name]) }}</small></span></label>@endforeach</div>@error('tables') <p class="field-error">{{ $message }}</p> @enderror</div>
            @endif
        </div>
        <div class="form-actions"><button type="submit" class="btn btn-primary">Restore</button></div>
    </form>
    @endif
    @if ($isAdmin)
    <form method="POST" action="{{ route('backups.restore-new', $backup) }}" class="setting-row">
        @csrf
        <div><h3>Into a new database</h3><p class="muted text-sm">To look at it, or to take back only what you need.</p>@error('name') <p class="field-error">{{ $message }}</p> @enderror</div>
        <span class="form-row"><input type="text" name="name" value="{{ old('name', Str::limit($backup->database_name, 48, '').'_'.$backup->created_at?->format('md')) }}" class="input-mono" aria-label="Name of the new database" required maxlength="63"><button type="submit" class="btn">Create and restore</button></span>
    </form>
    @endif
</section>

@if ($isAdmin && $destinations !== [])
<form method="POST" action="{{ route('backups.send', $backup) }}" class="card">
    @csrf
    <h2>Send it to a destination</h2>
    <p class="card-sub">Only this copy.@if ($database && ! $database->isMirror()) To send the next ones too, choose the destination in the <a href="{{ route('databases.backups', $database) }}#schedule">schedule of {{ $database->name }}</a>.@endif</p>
    <div class="form-row"><select name="connection_id" aria-label="Destination">@foreach ($destinations as $destination)<option value="{{ $destination['id'] }}">{{ $destination['name'] }} — {{ $destination['location'] }}</option>@endforeach</select><button type="submit" class="btn">Send</button></div>
</form>
@endif

@if ($tables !== [])
<details class="card"><summary><strong>What is in it</strong></summary>
    <div class="table-wrap" style="margin-top:.8rem"><table><thead><tr><th>Table</th><th class="col-num">Rows</th></tr></thead><tbody>@foreach ($backup->manifest as $name => $rows)<tr><td class="mono">{{ $name }}</td><td class="col-num">{{ number_format((int) $rows) }}</td></tr>@endforeach</tbody></table></div>
</details>
@endif

<section class="card danger-zone"><h2>Danger zone</h2><div class="danger-row"><div><h3>Delete this copy</h3><p>{{ $backup->isRemote() ? 'It goes from here and from '.($backup->remote->name ?? 'its destination').'.' : 'The file goes for good.' }}</p></div><form method="POST" action="{{ route('backups.destroy', $backup) }}" data-confirm="The copy of {{ $backup->created_at?->timezone(config('app.timezone'))->format('M j, Y H:i') }} cannot be brought back." data-confirm-title="Delete this copy?" data-confirm-label="Delete" data-confirm-danger>@csrf @method('DELETE')<button type="submit" class="btn btn-danger">Delete</button></form></div></section>
@endsection

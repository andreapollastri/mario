@extends('layouts.database', ['tab' => 'settings'])

@php
    $isAdmin = auth()->user()->isAdmin();
    [$limit, $unit] = \App\Support\DatabaseInput::limitParts($database->size_limit);
@endphp

@section('database')
<form method="POST" action="{{ route('databases.update', $database) }}" class="card">
    @csrf @method('PUT')
    <h2>Details</h2>
    <div class="form-grid">
        <div class="field"><label for="note">Note</label><input type="text" id="note" name="note" value="{{ old('note', $database->note) }}" maxlength="255">@error('note') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="limit">Size limit <span class="muted text-sm">— empty: none</span></label>
            <div class="input-group"><input type="number" id="limit" name="limit_value" value="{{ old('limit_value', $limit) }}" min="0.001" step="any" @disabled(! $isAdmin)><select name="limit_unit" aria-label="Unit" @disabled(! $isAdmin)>@foreach (['MB', 'GB', 'TB'] as $option)<option @selected(old('limit_unit', $unit) === $option)>{{ $option }}</option>@endforeach</select></div>
            <p class="field-hint">{{ $isAdmin ? 'Over it, users can read and delete, but nothing new goes in. It is checked every five minutes.' : 'Set by an admin.' }}</p>@error('limit_value') <p class="field-error">{{ $message }}</p> @enderror</div>
    </div>
    <dl class="kv"><dt>Text</dt><dd class="mono text-sm">{{ $collation }}</dd><dt>Here since</dt><dd>{{ $database->created_at?->timezone(config('app.timezone'))->format('M j, Y') }}</dd></dl>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Save</button></div>
</form>

@if ($isAdmin)
<form method="POST" action="{{ route('databases.duplicate', $database) }}" class="card">
    @csrf
    <h2>Duplicate</h2>
    <p class="card-sub">Everything it holds now, in a new database that goes its own way. For a copy that follows this one, make a <a href="{{ route('databases.mirror', $database) }}">mirror</a>.</p>
    <div class="field"><label for="to">Name of the new database</label><input type="text" id="to" name="to" value="{{ old('to', Str::limit($database->name, 58, '').'_copy') }}" class="input-mono" maxlength="63" required autocomplete="off" autocapitalize="none" spellcheck="false">@error('to') <p class="field-error">{{ $message }}</p> @enderror</div>
    <label class="check"><input type="checkbox" name="anonymize" value="1" @checked(old('anonymize'))><span>Replace personal data<small>As its <a href="{{ route('anonymization.show', $database) }}">Anonymization</a> tab says.</small></span></label>
    <label class="check"><input type="checkbox" name="same_access" value="1" @checked(old('same_access'))><span>Reached from the same addresses<small>Off, only this server connects to it, until you say who else in its Access tab.</small></span></label>
    <div class="form-actions"><button type="submit" class="btn">Duplicate</button></div>
</form>

<section class="card danger-zone">
    <h2>Danger zone</h2>
    <form method="POST" action="{{ route('databases.destroy', $database) }}" class="danger-row" data-confirm="{{ $database->name }} is deleted, with everything in it. Applications that use it stop working." data-confirm-title="Delete {{ $database->name }}?" data-confirm-label="Delete the database" data-confirm-type="{{ $database->name }}" data-confirm-danger>
        @csrf @method('DELETE')<input type="hidden" name="confirm" value="{{ $database->name }}">
        <div><h3>Delete this database</h3><p>The copies already made stay in Backups.@if ($mirrors->isNotEmpty()) Its {{ Str::plural('mirror', $mirrors->count()) }} {{ $mirrors->pluck('database.name')->join(', ', ' and ') }} {{ $mirrors->count() === 1 ? 'stays' : 'stay' }}, with what {{ $mirrors->count() === 1 ? 'it has' : 'they have' }}.@endif</p><label class="checkbox-inline" style="margin-top:.5rem"><input type="checkbox" name="backup" value="1" checked> Make a last copy first</label></div>
        <button type="submit" class="btn btn-danger">Delete</button>
    </form>
</section>
@endif
@endsection

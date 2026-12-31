{{-- A transfer that repeats: what goes where, how the last one went, when the next one comes. Needs $sync. --}}
@php
    $last = $sync->tasks->first();
    $import = $sync->direction === 'import';
    $zone = config('app.timezone');
    $broken = $sync->database === null || $sync->remote === null;
    $editing = $errors->any() && (int) old('_sync') === $sync->id;
    $choices = array_filter([$sync->anonymize ? 'personal data replaced' : null, $sync->tables_only ? 'tables only' : null]);
@endphp
<article class="sync-row" id="sync-{{ $sync->id }}">
    <div class="sync-heading">
        <div>
            <h3 class="path"><span>{{ $sync->from() }}</span><span class="path-arrow" aria-label="to">→</span><span>{{ $sync->to() }}</span></h3>
            <p class="text-sm muted">{{ $import ? 'Import' : 'Export' }}, {{ lcfirst($sync->intervalLabel()) }}{{ $choices === [] ? '' : ', '.implode(', ', $choices) }}</p>
        </div>
        @if ($broken)<span class="badge badge-danger">Cannot run</span>
        @elseif (! $sync->enabled)<span class="badge badge-warn">Paused</span>
        @elseif ($last?->status === 'failed')<span class="badge badge-danger">Last run failed</span>
        @elseif ($last?->isActive()) @include('partials.task-badge', ['task' => $last])
        @else<span class="badge badge-ok">Active</span>@endif
    </div>
    <div class="sync-info">
        @if ($last && ! $last->isActive())<span>Last run <a href="{{ route('tasks.show', $last) }}">{{ $last->finished_at?->diffForHumans() }}</a></span>
        @elseif (! $last)<span class="muted">It has not run yet</span>@endif
        @if ($sync->enabled && ! $broken)<span>Next {{ $sync->next_run_at?->isFuture() ? $sync->next_run_at->diffForHumans().', '.$sync->next_run_at->timezone($zone)->format('M j H:i') : 'in a moment' }}</span>@endif
    </div>
    @if ($broken)<p class="field-error">Its database or its server was deleted: remove it, and make a new one.</p>
    @elseif ($last?->status === 'failed')<p class="field-error">{{ $last->message }}</p>@endif
    <div class="page-actions">
        @unless ($broken)
        <form method="POST" action="{{ route('syncs.run', $sync) }}">@csrf<button type="submit" class="btn btn-sm" @disabled($last?->isActive())>Run now</button></form>
        <form method="POST" action="{{ route('syncs.update', $sync) }}">@csrf @method('PUT')<input type="hidden" name="enabled" value="{{ $sync->enabled ? 0 : 1 }}"><button type="submit" class="btn btn-sm">{{ $sync->enabled ? 'Pause' : 'Resume' }}</button></form>
        <button type="button" class="btn btn-sm" data-toggle="#sync-edit-{{ $sync->id }}" aria-expanded="{{ $editing ? 'true' : 'false' }}">Edit</button>
        @endunless
        <form method="POST" action="{{ route('syncs.destroy', $sync) }}" data-confirm="It does not run any more. Both databases stay as they are, and so do their data." data-confirm-title="Remove it?" data-confirm-label="Remove" data-confirm-danger>@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost">Remove</button></form>
    </div>
    @unless ($broken)
    <form method="POST" action="{{ route('syncs.update', $sync) }}" id="sync-edit-{{ $sync->id }}" class="sync-edit" @unless ($editing) hidden @endunless>
        @csrf @method('PUT')<input type="hidden" name="_sync" value="{{ $sync->id }}"><input type="hidden" name="options" value="1">
        <div class="form-grid">
            <div class="field"><label for="sync-interval-{{ $sync->id }}">How often</label><div class="form-row" id="sync-interval-{{ $sync->id }}">@include('partials.interval-fields', ['minutes' => $sync->interval_minutes, 'useSavedInterval' => ! $editing])</div>@if ($editing) @error('interval') <p class="field-error">{{ $message }}</p> @enderror @endif</div>
            <div class="field"><label for="sync-remote-{{ $sync->id }}">Database on {{ $sync->remote->name }}</label><input type="text" id="sync-remote-{{ $sync->id }}" name="remote_database" value="{{ $editing ? old('remote_database') : $sync->remote_database }}" class="input-mono" maxlength="64" required autocomplete="off" spellcheck="false">@if ($editing) @error('remote_database') <p class="field-error">{{ $message }}</p> @enderror @endif</div>
        </div>
        @unless ($import)<label class="checkbox-inline"><input type="checkbox" name="anonymize" value="1" @checked($sync->anonymize)> Replace personal data</label>@endunless
        <label class="checkbox-inline"><input type="checkbox" name="tables_only" value="1" @checked($sync->tables_only)> Tables only, without views, routines, triggers and events</label>
        <div class="form-actions"><button type="submit" class="btn btn-sm btn-primary">Save</button><span class="muted text-sm">The time counts from when you save: with “Every day”, it runs each day at about that time.</span></div>
    </form>
    @endunless
</article>

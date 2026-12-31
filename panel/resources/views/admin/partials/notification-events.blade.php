{{-- The events a channel (or the bell) wants, by category. Folded, with how many, unless $open. --}}
@php
    $all = \App\Notify\Events::ALL;
    $picked = array_values(array_intersect(array_keys($all), (array) $chosen));
@endphp
<details class="extra" data-events @if (($open ?? false) || $errors->has('events')) open @endif>
    <summary><strong>What it tells</strong> <span class="muted text-sm"><span data-events-count>{{ count($picked) }}</span> of {{ count($all) }} events</span></summary>
    <p class="actions-row"><button type="button" class="btn btn-sm" data-events-pick="usual">The usual ones</button> <button type="button" class="btn btn-sm" data-events-pick="error">Only what went wrong</button> <button type="button" class="btn btn-sm" data-events-pick="all">Everything</button></p>
    <div class="event-groups">
        @foreach ($events as $category => $list)
            <fieldset class="event-group">
                <legend>{{ $category }}</legend>
                @foreach ($list as $key => $label)
                    <label class="checkbox-inline"><input type="checkbox" name="events[]" value="{{ $key }}" data-event="{{ $all[$key][2] }}{{ $all[$key][3] ? ' usual' : '' }}" @checked(in_array($key, $picked, true))> <span>{{ $label }}</span></label>
                @endforeach
            </fieldset>
        @endforeach
    </div>
</details>
@error('events') <p class="field-error">{{ $message }}</p> @enderror

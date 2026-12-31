@use('App\Support\Intervals')

{{-- How often: a preset, or a number and a unit. Needs $minutes. --}}
@php
    [$every, $unit] = Intervals::split($minutes);
    $interval = Intervals::preset($minutes);
    if (! ($useSavedInterval ?? false)) {
        $interval = old('interval', $interval);
        $every = old('every', $every);
        $unit = old('unit', $unit);
    }
@endphp
<select name="interval" class="input-sm" aria-label="How often">@foreach (Intervals::PRESETS as $value => $label)<option value="{{ $value }}" @selected((string) $interval === (string) $value)>{{ $label }}</option>@endforeach<option value="custom" @selected($interval === 'custom')>Custom interval…</option></select>
<span class="input-group" data-show-if="interval=custom"><input type="number" name="every" value="{{ $every }}" min="1" class="input-xs" aria-label="Every how many"><select name="unit" aria-label="Unit">@foreach (array_keys(Intervals::UNITS) as $name)<option @selected($unit === $name)>{{ $name }}</option>@endforeach</select></span>

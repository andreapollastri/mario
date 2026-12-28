@use('App\Support\Intervals')

{{-- How often: a preset, or a number and a unit. Needs $minutes. --}}
@php([$every, $unit] = Intervals::split($minutes))
<select name="interval" class="input-sm" aria-label="How often">@foreach (Intervals::PRESETS as $value => $label)<option value="{{ $value }}" @selected((string) old('interval', Intervals::preset($minutes)) === (string) $value)>{{ $label }}</option>@endforeach<option value="custom" @selected(old('interval', Intervals::preset($minutes)) === 'custom')>Every…</option></select>
<span class="input-group" data-show-if="interval=custom"><input type="number" name="every" value="{{ old('every', $every) }}" min="1" class="input-xs" aria-label="Every how many"><select name="unit" aria-label="Unit">@foreach (array_keys(Intervals::UNITS) as $name)<option @selected(old('unit', $unit) === $name)>{{ $name }}</option>@endforeach</select></span>

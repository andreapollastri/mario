@use('App\Support\Retention')

{{-- For how long, as a number and a unit; empty, for good. Needs $id, $name and $days; the server reads it with
     Retention::days(). --}}
@php([$number, $unit] = $days === null ? ['', 'days'] : Retention::split($days * 24))
<div class="input-group">
    <input type="number" id="{{ $id }}" name="{{ $name }}" value="{{ old($name, $number) }}" min="1" max="{{ Retention::MAX_DAYS }}" step="1" inputmode="numeric">
    <select name="{{ $name }}_unit" aria-label="Unit">@foreach (['days', 'weeks', 'months'] as $value)<option value="{{ $value }}" @selected(old("{$name}_unit", $unit) === $value)>{{ $value }}</option>@endforeach</select>
</div>
@if ($errors->has($name) || $errors->has("{$name}_days"))<p class="field-error">{{ $errors->first($name) ?: $errors->first("{$name}_days") }}</p>@endif

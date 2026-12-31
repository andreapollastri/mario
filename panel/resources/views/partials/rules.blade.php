@use('App\Support\RuleSchedule')

{{-- When, and how long each copy stays: one row for each frequency, added one at a time (schedule.js); rows
     left empty are not rules. In a form with data-schedule. Needs $rules; optional $keeps, the name of the last column. --}}
@php($rows = array_pad(array_values((array) old('rules', $rules)), RuleSchedule::MAX_RULES, []))
<div class="table-wrap">
<table class="rules">
    <thead><tr><th>How often</th><th>At</th><th>Day</th><th>{{ $keeps ?? 'Keep each copy for' }}</th><th><span class="sr-only">Actions</span></th></tr></thead>
    <tbody>
    @foreach ($rows as $i => $row)
        <tr>
            <td data-label="How often">
                <select name="rules[{{ $i }}][every]" aria-label="How often, frequency {{ $i + 1 }}">
                    <option value="">No frequency</option>
                    @foreach (RuleSchedule::EVERY as $value => $label)
                        <option value="{{ $value }}" @selected(($row['every'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </td>
            <td data-label="At"><input type="time" name="rules[{{ $i }}][at]" value="{{ $row['at'] ?? '04:00' }}" aria-label="At, frequency {{ $i + 1 }}"></td>
            <td data-label="Day">
                <select name="rules[{{ $i }}][day]" class="rule-day" aria-label="Day of the week, frequency {{ $i + 1 }}">
                    @foreach (RuleSchedule::DAYS as $value => $label)
                        <option value="{{ $value }}" @selected((int) ($row['day'] ?? 1) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </td>
            <td data-label="{{ $keeps ?? 'Keep each copy for' }}">
                <div class="input-group">
                    <input type="number" name="rules[{{ $i }}][keep_days]" value="{{ $row['keep_days'] ?? '' }}" min="1" max="3650" step="1" inputmode="numeric" placeholder="7" aria-label="Days to keep, frequency {{ $i + 1 }}">
                    <span class="input-suffix">days</span>
                </div>
            </td>
            <td><button type="button" class="btn btn-ghost btn-sm" data-remove-rule aria-label="Remove frequency {{ $i + 1 }}" hidden>Remove</button></td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>
@if ($errors->has('rules') || $errors->has('rules.*'))
    <p class="field-error">{{ $errors->first('rules') ?: collect($errors->get('rules.*'))->flatten()->first() }}</p>
@endif
<div class="rules-foot"><button type="button" class="btn btn-sm" data-add-rule hidden>+ Add a frequency</button><span class="field-hint">Times are in {{ config('app.timezone') }}. When two fall together, one copy is made and kept for the longer time.<span data-hourly hidden> Every hour, only the minutes count.</span></span></div>
@once
@push('scripts')
    <script src="{{ asset('js/schedule.js') }}?v={{ filemtime(public_path('js/schedule.js')) }}" defer></script>
@endpush
@endonce

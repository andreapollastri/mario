@use('App\Support\RuleSchedule')

{{-- The rules of a schedule: one row each; rows left empty are not rules. Needs $rules. --}}
@php
    $rows = array_values((array) old('rules', $rules));
    $rows = ($backupRules ?? false)
        ? array_pad($rows, RuleSchedule::MAX_RULES, [])
        : array_slice([...$rows, [], []], 0, max(3, count($rows) + 1));
@endphp
<div class="table-wrap">
<table class="rules">
    <thead><tr><th>How often</th><th>At</th><th>Day <span class="muted text-xs">(weekly)</span></th><th>{{ ($backupRules ?? false) ? 'Local retention' : 'Keep each copy' }}</th>@if ($backupRules ?? false)<th><span class="sr-only">Actions</span></th>@endif</tr></thead>
    <tbody>
    @foreach ($rows as $i => $row)
        <tr>
            <td>
                <select name="rules[{{ $i }}][every]" aria-label="How often, rule {{ $i + 1 }}">
                    <option value="">{{ ($backupRules ?? false) ? 'No frequency' : '—' }}</option>
                    @foreach (RuleSchedule::EVERY as $value => $label)
                        <option value="{{ $value }}" @selected(($row['every'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </td>
            <td><input type="time" name="rules[{{ $i }}][at]" value="{{ $row['at'] ?? '04:00' }}" aria-label="At, rule {{ $i + 1 }}"></td>
            <td>
                <select name="rules[{{ $i }}][day]" class="rule-day" aria-label="Day of the week, rule {{ $i + 1 }}">
                    @foreach (RuleSchedule::DAYS as $value => $label)
                        <option value="{{ $value }}" @selected((int) ($row['day'] ?? 1) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </td>
            <td>
                <div class="input-group">
                    <input type="number" name="rules[{{ $i }}][keep_days]" value="{{ $row['keep_days'] ?? '' }}" min="1" max="3650" step="1" inputmode="numeric" aria-label="Days to keep, rule {{ $i + 1 }}">
                    <span class="input-suffix">days</span>
                </div>
            </td>
            @if ($backupRules ?? false)
                <td><button type="button" class="btn btn-ghost btn-sm" data-remove-rule aria-label="Remove frequency {{ $i + 1 }}" hidden>Remove</button></td>
            @endif
        </tr>
    @endforeach
    </tbody>
</table>
</div>
@if ($errors->has('rules') || $errors->has('rules.*'))
    <p class="field-error">{{ $errors->first('rules') ?: collect($errors->get('rules.*'))->flatten()->first() }}</p>
@endif
<p class="field-hint">Times are in {{ config('app.timezone') }}. When two rules fall together, one copy is made and kept for the longer time.</p>

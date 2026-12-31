@use('App\Support\Retention')
@use('App\Support\RuleSchedule')

{{-- When, and how long each copy stays: a sentence for each frequency, added one at a time (schedule.js, which
     also says what comes of it); the ones left empty are not rules. The style sheet shows of each only what its
     frequency needs: a minute, a time, a day. In a form with data-schedule. Needs $rules; optional $verb, $keeps
     and $thing, the words of the sentence, and $saved: somebody chose these numbers, so nothing suggests others. --}}
@php
    $thing ??= 'copy';
    $things = $thing === 'copy' ? 'copies' : $thing.'s';
    $rows = array_pad(array_values((array) old('rules', $rules)), RuleSchedule::MAX_RULES, []);
    $suggested = array_map(fn (int $hours, string $every): array => Retention::split($hours, $every), RuleSchedule::SUGGESTED, array_keys(RuleSchedule::SUGGESTED));
@endphp
<div class="rules" data-thing="{{ $thing }}" data-things="{{ $things }}" data-offset="{{ now(config('app.timezone'))->utcOffset() }}" data-suggested="{{ json_encode(array_combine(array_keys(RuleSchedule::SUGGESTED), $suggested)) }}">
@foreach ($rows as $i => $row)
    @php
        $every = $row['every'] ?? '';
        $at = preg_match('/^\d\d:\d\d$/', (string) ($row['at'] ?? '')) ? $row['at'] : '04:00';
        [$keep, $unit] = isset($row['unit']) ? [$row['keep'] ?? '', $row['unit']] : ($every === '' ? $suggested[3] : Retention::split(RuleSchedule::keepHours($row), $every));
        $n = $i + 1;
    @endphp
    <div class="rule" data-rule @if (($saved ?? false) || old('rules') !== null) data-chosen @endif>
        <div class="rule-line">
            <span class="rule-part"><span>{{ $verb ?? 'Copy' }}</span>
                <select name="rules[{{ $i }}][every]" aria-label="How often, frequency {{ $n }}" data-every>
                    <option value="">never</option>
                    @foreach (RuleSchedule::EVERY as $value => $label)
                        <option value="{{ $value }}" @selected($every === $value)>{{ lcfirst($label) }}</option>
                    @endforeach
                </select>
            </span>
            <span class="rule-part rule-day"><span>on</span>
                <select name="rules[{{ $i }}][day]" aria-label="Day of the week, frequency {{ $n }}">
                    @foreach (RuleSchedule::DAYS as $value => $label)
                        <option value="{{ $value }}" @selected((int) ($row['day'] ?? 7) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </span>
            <span class="rule-part rule-time"><span class="rule-at">at</span><span class="rule-from">starting at</span>
                <input type="time" name="rules[{{ $i }}][at]" value="{{ $at }}" aria-label="Time, frequency {{ $n }}">
            </span>
            <span class="rule-part rule-minute"><span>at minute</span>
                <input type="number" name="rules[{{ $i }}][minute]" value="{{ $row['minute'] ?? (int) substr($at, 3) }}" min="0" max="59" step="1" inputmode="numeric" aria-label="Minute of the hour, frequency {{ $n }}">
            </span>
            <span class="rule-part rule-keep"><span>{{ $keeps ?? 'and keep each copy for' }}</span>
                <span class="input-group">
                    <input type="number" name="rules[{{ $i }}][keep]" value="{{ $keep }}" min="1" max="{{ Retention::MAX_HOURS }}" step="1" inputmode="numeric" aria-label="How long to keep, frequency {{ $n }}">
                    <select name="rules[{{ $i }}][unit]" aria-label="Unit of the time to keep, frequency {{ $n }}">
                        @foreach (array_keys(Retention::UNITS) as $value)<option value="{{ $value }}" @selected($unit === $value)>{{ $value }}</option>@endforeach
                    </select>
                </span>
            </span>
        </div>
        <button type="button" class="btn btn-ghost btn-sm" data-remove-rule aria-label="Remove frequency {{ $n }}" hidden>Remove</button>
        <p class="rule-says" data-says hidden></p>
    </div>
@endforeach
</div>
@if ($errors->has('rules') || $errors->has('rules.*'))
    <p class="field-error">{{ $errors->first('rules') ?: collect($errors->get('rules.*'))->flatten()->first() }}</p>
@endif
<div class="rules-foot">
    <button type="button" class="btn btn-sm" data-add-rule hidden>+ Add another frequency</button>
    <p class="field-hint"><span data-total hidden></span> Times are in {{ config('app.timezone') }}<span data-local></span>.</p>
</div>
@once
@push('scripts')
    <script src="{{ asset('js/schedule.js') }}?v={{ filemtime(public_path('js/schedule.js')) }}" defer></script>
@endpush
@endonce

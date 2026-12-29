@extends('tables.partials.shell', ['part' => 'row'])

@use('App\Browser\Rows')

@section('here')<a href="{{ route('tables.show', [$database, $table['name']]) }}" class="mono">{{ $table['name'] }}</a><span class="sep">/</span><span>{{ $row ? 'edit' : 'new row' }}</span>@endsection

@section('table')
<form method="POST" action="{{ $row ? route('rows.update', [$database, $table['name']]) : route('rows.store', [$database, $table['name']]) }}" enctype="multipart/form-data" class="card" data-row-form @if ($row) data-confirm="It goes into {{ $table['name'] }} right away. What was there before is only in the backups." data-confirm-title="Save this row?" data-confirm-label="Save" @endif>
    @csrf
    @if ($row) @method('PUT')<input type="hidden" name="key" value="{{ $row['key'] }}"><input type="hidden" name="version" value="{{ $row['version'] }}"> @endif
    <h2>{{ $row ? 'Edit the row' : ($from ? 'New row, from another one' : 'New row') }}</h2>
    @error('row') <div class="flash flash-err" role="alert"><span>{{ $message }}</span></div> @enderror
    <div class="row-fields">
    @foreach (array_values($columns) as $i => $column)
        @continue($column['generated'] !== null)
        @php
            $name = $column['name'];
            $cell = $row['cells'][$name] ?? (($from && ! $column['primary'] && ! $column['auto']) ? $from['cells'][$name] : null);
            $value = old("v.$i", $cell['value'] ?? '');
            $value = is_array($value) ? implode(',', $value) : (string) $value;
            $isNull = old('_token') !== null ? (bool) old("null.$i") : ($cell !== null ? $cell['value'] === null : false);
            $type = strtolower($column['type']);
            $locked = $row !== null && $cell['cut'];
            $functions = array_filter(['now' => in_array($column['category'], ['date', 'datetime', 'time'], true), 'uuid' => str_starts_with($type, 'uuid') || in_array($type, ['char(36)', 'varchar(36)'], true), 'default' => ! $row && ($column['default'] !== null && $column['default'] !== 'NULL')]);
        @endphp
        <div class="row-field" data-null-field>
            <div class="row-label">
                <label for="v{{ $i }}" class="mono">{{ $name }}</label>
                <small>{{ Str::limit($column['type'], 28) }}{{ $column['auto'] ? ' · counts up' : '' }}</small>
            </div>
            <div class="row-input">
                @if ($locked || $column['category'] === 'binary' && ($cell['bytes'] ?? 0) > 64)
                    <p class="muted text-sm">{{ $cell['bytes'] !== null ? \App\Support\Format::bytes($cell['bytes']).' of data' : 'Too long to edit here' }}: it stays as it is, unless you pick a file.</p>
                    <input type="file" name="f[{{ $i }}]" id="v{{ $i }}">
                @elseif ($column['category'] === 'enum' && str_starts_with($type, 'enum'))
                    <select name="v[{{ $i }}]" id="v{{ $i }}">
                        @if (! $row && ($column['default'] !== null || $column['nullable']))<option value="">{{ $column['default'] !== null && $column['default'] !== 'NULL' ? 'Default: '.trim($column['default'], "'") : '—' }}</option>@endif
                        @foreach ($column['options'] as $option)<option value="{{ $option }}" @selected($value === $option)>{{ $option }}</option>@endforeach
                    </select>
                @elseif ($column['options'] !== [])
                    <input type="hidden" name="v[{{ $i }}][]" value="" disabled>
                    <div class="pick">@foreach ($column['options'] as $option)<label class="pick-option"><input type="checkbox" name="v[{{ $i }}][]" value="{{ $option }}" @checked(in_array($option, explode(',', $value), true))><span>{{ $option }}</span></label>@endforeach</div>
                @elseif ($column['category'] === 'boolean')
                    <select name="v[{{ $i }}]" id="v{{ $i }}">
                        @if (! $row)<option value="">{{ $column['default'] !== null && $column['default'] !== 'NULL' ? 'Default: '.$column['default'] : '—' }}</option>@endif
                        <option value="1" @selected($value === '1')>1 — yes</option><option value="0" @selected($value === '0')>0 — no</option>
                        @if ($value !== '' && ! in_array($value, ['0', '1'], true))<option value="{{ $value }}" selected>{{ $value }}</option>@endif
                    </select>
                @elseif (in_array($column['category'], ['json'], true) || ($column['category'] === 'text' && ($column['length'] ?? 0) > 255))
                    <textarea name="v[{{ $i }}]" id="v{{ $i }}" @class(['input-mono' => $column['category'] === 'json']) rows="{{ min(14, max(3, substr_count($value, "\n") + 2)) }}">{{ $value }}</textarea>
                @else
                    <input type="text" name="v[{{ $i }}]" id="v{{ $i }}" value="{{ $value }}" @class(['input-mono' => $column['category'] !== 'text']) @if ($column['category'] === 'text' && $column['length']) maxlength="{{ $column['length'] }}" @endif
                        @if (isset($choices[$name])) list="choices{{ $i }}" @endif
                        placeholder="{{ ! $row && $column['auto'] ? 'Next number' : ($row ? '' : ($column['default'] !== null && $column['default'] !== 'NULL' ? 'Default: '.trim($column['default'], "'") : (['date' => '2026-12-31', 'datetime' => '2026-12-31 18:30:00', 'time' => '18:30:00', 'binary' => '0x00FF'][$column['category']] ?? ''))) }}" autocomplete="off">
                    @if (isset($choices[$name]))<datalist id="choices{{ $i }}">@foreach ($choices[$name] as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</datalist>@endif
                    @if ($column['category'] === 'binary')<input type="file" name="f[{{ $i }}]" aria-label="{{ $name }} from a file" style="margin-top:.4rem">@endif
                @endif
                <div class="row-options">
                    @if ($column['nullable'])<label class="checkbox-inline"><input type="checkbox" name="null[{{ $i }}]" value="1" data-null @checked($isNull)> NULL</label>@if ($isNull && $row)<input type="hidden" name="was_null[{{ $i }}]" value="1">@endif @endif
                    @if ($functions !== [])
                        <label class="checkbox-inline"><span class="sr-only">Function</span><select name="fn[{{ $i }}]" class="input-sm" data-function><option value="">As typed</option>@foreach (array_keys($functions) as $function)<option value="{{ $function }}" @selected(old("fn.$i") === $function)>{{ Rows::FUNCTIONS[$function] }}</option>@endforeach</select></label>
                    @endif
                    @if ($column['comment'])<span class="muted text-sm">{{ $column['comment'] }}</span>@endif
                    @if ($column['on_update'])<span class="muted text-sm">set by the server at each change</span>@endif
                </div>
            </div>
        </div>
    @endforeach
    </div>
    <div class="form-actions">
        <button type="submit" class="btn btn-primary">{{ $row ? 'Save' : 'Add the row' }}</button>
        @unless ($row)<button type="submit" name="again" value="1" class="btn">Add, and another one</button>@endunless
        <a href="{{ $row ? route('rows.show', [$database, $table['name'], 'key' => $row['key']]) : route('tables.show', [$database, $table['name']]) }}" class="btn btn-ghost">Cancel</a>
    </div>
</form>
@endsection

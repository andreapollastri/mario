<span class="filter" data-filter>
    <select name="filter[{{ $i }}][c]" class="input-sm" aria-label="Column">@foreach ($columns as $name => $column) @unless (in_array($name, $hidden, true))<option value="{{ $name }}" @selected((string) $name === (string) $filter['c'])>{{ $name }}</option>@endunless @endforeach</select>
    <select name="filter[{{ $i }}][o]" class="input-sm" aria-label="Comparison" data-filter-operator>@foreach (\App\Browser\Rows::OPERATORS as $value => $label)<option value="{{ $value }}" @selected($filter['o'] === $value)>{{ $label }}</option>@endforeach</select>
    <input type="text" name="filter[{{ $i }}][v]" value="{{ $filter['v'] }}" class="input-sm" aria-label="Value" @if (in_array($filter['o'], ['null', 'filled'], true)) hidden @endif>
    <button type="button" class="btn btn-xs btn-ghost" data-remove-filter aria-label="Remove this filter">×</button>
</span>

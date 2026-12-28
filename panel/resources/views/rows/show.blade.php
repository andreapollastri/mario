@extends('tables.partials.shell', ['part' => 'row'])

@use('App\Browser\RowKey')

@section('here')<a href="{{ route('tables.show', [$database, $table['name']]) }}" class="mono">{{ $table['name'] }}</a><span class="sep">/</span><span>row</span>@endsection

@section('table-actions')
    @if ($browser->writes() && $table['kind'] === 'table')
        <form method="POST" action="{{ route('rows.destroy', [$database, $table['name']]) }}" class="inline-form" data-confirm="It is deleted for good, unless there is a backup." data-confirm-title="Delete this row?" data-confirm-label="Delete" data-confirm-danger>@csrf @method('DELETE')<input type="hidden" name="keys[]" value="{{ $row['key'] }}"><button type="submit" class="btn btn-sm btn-danger">Delete</button></form>
        <a href="{{ route('rows.create', [$database, $table['name'], 'from' => $row['key']]) }}" class="btn btn-sm">Duplicate</a>
        <a href="{{ route('rows.edit', [$database, $table['name'], 'key' => $row['key']]) }}" class="btn btn-sm btn-primary">Edit</a>
    @endif
@endsection

@section('table')
<section class="card card-flush">
    <table class="row-view">
        <tbody>
        @foreach ($row['cells'] as $name => $cell)
            @php($column = $columns[$name])
            <tr>
                <th scope="row"><span class="mono">{{ $name }}</span><small>{{ $column['primary'] ? 'key · ' : '' }}{{ Str::limit($column['type'], 28) }}</small></th>
                <td>
                    @if (isset($links[$name]) && $cell['value'] !== null)
                        <a href="{{ route('rows.show', [$database, $links[$name][0], 'key' => RowKey::encode([$links[$name][1] => $cell['value']])]) }}">{{ $cell['value'] }}</a> <span class="muted text-sm">in {{ $links[$name][0] }}</span>
                    @elseif ($cell['value'] !== null && $cell['value'] !== '' && ! $cell['masked'] && $column['category'] === 'binary' && $cell['bytes'] > 0)
                        @if (preg_match('/^0x(89504E47|FFD8FF|47494638|52494646)/', $cell['value']) === 1 && $cell['bytes'] < 5_000_000)
                            <img src="{{ route('rows.cell', [$database, $table['name'], 'key' => $row['key'], 'column' => $name, 'inline' => 1]) }}" alt="" class="cell-image">
                        @endif
                        <span class="mono text-sm">{{ Str::limit($cell['value'], 66) }}</span> <span class="muted text-sm">{{ \App\Support\Format::bytes($cell['bytes']) }}</span>
                        <a href="{{ route('rows.cell', [$database, $table['name'], 'key' => $row['key'], 'column' => $name]) }}" class="btn btn-xs">Download</a>
                    @elseif ($cell['value'] !== null && $column['category'] === 'json' && json_validate($cell['value']))
                        <pre class="raw">{{ json_encode(json_decode($cell['value']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                    @elseif ($cell['value'] !== null && $cell['value'] !== '' && (strlen($cell['value']) > 120 || str_contains($cell['value'], "\n")))
                        <div @class(['long-text', 'masked' => $cell['masked']])>{{ $cell['value'] }}</div>
                        @if ($cell['cut']) <a href="{{ route('rows.cell', [$database, $table['name'], 'key' => $row['key'], 'column' => $name]) }}" class="btn btn-xs">Download the rest</a> @endif
                    @else
                        @include('tables.partials.cell', ['link' => null])
                    @endif
                    @if ($column['comment'])<span class="cell-sub">{{ $column['comment'] }}</span>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</section>

@if ($references !== [])
<section class="card">
    <h2>Points here</h2>
    <div class="stack">
        @foreach ($references as $reference)
            <a href="{{ route('tables.show', [$database, $reference['table'], 'filter' => [['c' => $reference['column'], 'o' => 'eq', 'v' => $reference['value']]]]) }}" class="btn btn-sm"><span class="mono">{{ $reference['table'] }}.{{ $reference['column'] }}</span> <span class="count">{{ number_format($reference['count']) }}</span></a>
        @endforeach
    </div>
</section>
@endif
@endsection

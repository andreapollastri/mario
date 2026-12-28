{{-- The value of a cell. Needs $cell; optional $link (url). --}}
@if ($cell['value'] === null)
    <span class="null" @if ($cell['masked']) title="Hidden" @endif>{{ $cell['masked'] ? 'hidden' : 'NULL' }}</span>
@elseif ($cell['value'] === '')
    <span class="null">empty</span>
@elseif ($link ?? null)
    <a href="{{ $link }}">{{ $cell['value'] }}</a>
@else
    <span @class(['masked' => $cell['masked']]) @if ($cell['masked']) title="Not the real value" @endif>{{ $cell['value'] }}{{ $cell['cut'] ? '…' : '' }}</span>@if ($cell['bytes'] !== null) <small class="muted">{{ \App\Support\Format::bytes($cell['bytes']) }}</small>@endif
@endif

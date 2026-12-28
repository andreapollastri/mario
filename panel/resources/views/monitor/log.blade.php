@extends('layouts.monitor', ['section' => 'log'])

@section('monitor')
<form method="GET" action="{{ route('monitor.log') }}" class="grid-bar"><input type="search" name="q" value="{{ $search }}" placeholder="Search the log" aria-label="Search the log"><button type="submit" class="btn">Search</button></form>
<section class="card card-flush">
    @if (! $readable)<div class="empty"><p>The panel cannot read {{ $path }}.</p></div>
    @elseif ($entries === [])<div class="empty"><p>{{ $search === '' ? 'The log is empty.' : 'No line says that.' }}</p></div>
    @else
    <div class="table-wrap"><table><tbody>
        @foreach ($entries as $entry)
        <tr><td class="mono text-xs nowrap muted">{{ $entry['at'] }}</td><td><span @class(['badge', 'badge-danger' => $entry['level'] === 'error', 'badge-warn' => $entry['level'] === 'warning', 'badge-muted' => $entry['level'] === 'note'])>{{ $entry['level'] }}</span></td><td class="log-line mono text-sm">{{ $entry['text'] }}</td></tr>
        @endforeach
    </tbody></table></div>
    @endif
</section>
<p class="muted text-sm">The end of {{ $path }}, newest first, in the time of the server.</p>
@endsection

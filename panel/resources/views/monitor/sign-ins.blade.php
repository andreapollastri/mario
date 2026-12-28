@extends('layouts.monitor', ['section' => 'sign-ins'])

@use('App\Support\Format')
@use('Illuminate\Support\Carbon')

@section('monitor')
<section class="card card-flush">
    <div class="card-head"><h2>Refused in seven days <span class="count">{{ number_format(array_sum(array_column($addresses, 'times'))) }}</span></h2></div>
    @if (! $readable && $addresses === [])<div class="empty"><p>The panel cannot read {{ \App\Monitor\SignIns::path() }}: refused sign-ins are not counted.</p></div>
    @elseif ($addresses === [])<div class="empty"><p>None: every application knows its password.</p></div>
    @else
    <div class="table-wrap"><table>
        <thead><tr><th>From</th><th>As</th><th class="col-num">Times</th><th class="hide-sm">Last</th><th class="col-actions"><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
        @foreach ($addresses as $entry)
            <tr>
                <td class="mono">{{ $entry['address'] }}</td>
                <td class="mono text-sm">{{ implode(', ', array_slice($entry['users'], 0, 6)) }}{{ count($entry['users']) > 6 ? ' and '.(count($entry['users']) - 6).' more' : '' }}@if ($entry['databases'] !== [])<span class="cell-sub">for {{ implode(', ', array_slice($entry['databases'], 0, 4)) }}</span>@endif</td>
                <td class="col-num">{{ number_format($entry['times']) }}</td>
                <td class="muted text-sm hide-sm">{{ Carbon::parse($entry['last_at'], 'UTC')->diffForHumans() }}</td>
                <td class="col-actions">@php $database = array_values(array_intersect($entry['databases'], $databases))[0] ?? $databases[0] ?? null; @endphp @if ($database !== null)<a href="{{ route('databases.doctor', [$database, 'user' => $entry['users'][0], 'address' => $entry['address']]) }}" class="btn btn-sm btn-ghost">Why?</a>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</section>
<p class="muted text-sm">Names you know, from an address you know: an application with an old password, or without TLS. Names like root and admin from addresses you do not know: somebody trying. They only get this far if a database is open to them: keep the lists of addresses short{{ config('mario.firewall.state') && is_file((string) config('mario.firewall.state')) ? '' : ', or let Mario close the port to everybody else with mario firewall on' }}.</p>
@endsection

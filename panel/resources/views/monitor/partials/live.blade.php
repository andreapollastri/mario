{{-- Connections, locks and the last deadlock. Needs $processes, $waits, $deadlock and $stop (a function that makes the route). --}}
@use('App\Support\Format')
@use('Illuminate\Support\Carbon')
@php
    $running = count(array_filter($processes, fn (array $process): bool => $process['command'] !== 'Sleep'));
@endphp
@if ($waits !== [])
<section class="card card-flush">
    <div class="card-head"><h2>Waiting for a lock <span class="count">{{ count($waits) }}</span></h2></div>
    <ul class="problems">
    @foreach ($waits as $wait)
        <li class="problem is-warning">
            <div class="problem-head"><h3>Connection {{ $wait['waiting'] }} has been waiting for connection {{ $wait['blocking'] }} for {{ Format::duration($wait['seconds']) }}</h3><span class="badge badge-muted mono">{{ $wait['table'] }}</span></div>
            <pre class="query-text">{{ $wait['waiting_sql'] }}</pre>
            <p>{{ $wait['blocking_sql'] === null ? 'The one in the way is doing nothing: it left a transaction open '.Format::duration($wait['blocking_seconds']).' ago.' : 'The one in the way is running:' }}</p>
            @if ($wait['blocking_sql'])<pre class="query-text">{{ $wait['blocking_sql'] }}</pre>@endif
            <form method="POST" action="{{ $stop($wait['blocking']) }}" class="inline-form" data-confirm="What it was doing is undone, and the other one goes on. The application can connect again." data-confirm-title="Close connection {{ $wait['blocking'] }}?" data-confirm-label="Close it" data-confirm-danger>@csrf @method('DELETE')<button type="submit" class="btn btn-sm">Close connection {{ $wait['blocking'] }}</button></form>
        </li>
    @endforeach
    </ul>
</section>
@endif

<section class="card card-flush">
    <div class="card-head"><h2>Connections <span class="count">{{ count($processes) }}</span> <span class="muted text-sm">{{ $running }} at work</span></h2><label class="check text-sm"><input type="checkbox" data-live> Keep up to date</label></div>
    @if ($processes === [])<div class="empty"><p>Nobody is connected right now.</p></div>
    @else
    <div class="table-wrap"><table>
        <thead><tr><th class="col-num">Id</th><th>User</th>@isset($known)<th>Database</th>@endisset<th>Doing</th><th class="col-num">For</th><th class="col-actions"><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
        @foreach ($processes as $process)
        <tr>
            <td class="col-num mono text-sm">{{ $process['id'] }}</td>
            <td><span class="mono text-sm">{{ $process['mario'] ? 'Mario' : $process['user'] }}</span><span class="cell-sub mono">{{ $process['host'] }}</span></td>
            @isset($known)<td class="mono text-sm">@if (isset($known[$process['database']]))<a href="{{ route('databases.live', $process['database']) }}">{{ $process['database'] }}</a>@else{{ $process['database'] ?? '—' }}@endif</td>@endisset
            <td class="query-cell text-sm">
                @if ($process['sql'])<code title="{{ $process['sql'] }}">{{ Str::limit($process['sql'], 240) }}</code>@else<span class="muted">{{ $process['command'] === 'Sleep' ? 'idle' : strtolower($process['command']) }}</span>@endif
                @if ($process['transaction_seconds'] !== null)<span class="cell-sub">in a transaction for {{ Format::duration($process['transaction_seconds']) }}@if ($process['blocks'] !== []), in the way of {{ implode(', ', $process['blocks']) }}@endif</span>@elseif ($process['sql'] && $process['state'])<span class="cell-sub">{{ $process['state'] }}</span>@endif
            </td>
            <td class="col-num text-sm">{{ Format::duration($process['seconds']) }}</td>
            <td class="col-actions">
                @unless ($process['mario'])
                @if ($process['sql'] && $process['command'] !== 'Sleep')<form method="POST" action="{{ $stop($process['id']) }}" class="inline-form">@csrf @method('DELETE')<input type="hidden" name="only" value="query"><button type="submit" class="btn btn-sm btn-ghost">Stop the query</button></form>@endif
                <form method="POST" action="{{ $stop($process['id']) }}" class="inline-form" data-confirm="What it was doing is undone. The application can connect again." data-confirm-title="Close this connection?" data-confirm-label="Close it" data-confirm-danger>@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost">Close</button></form>
                @endunless
            </td>
        </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</section>

@if ($deadlock !== null)
<section class="card">
    <h2>The last deadlock</h2>
    <p class="card-sub">{{ Carbon::parse($deadlock['at'], 'UTC')->diffForHumans() }}{{ $deadlock['database'] ? ', in '.$deadlock['database'] : '' }}: two transactions waited for each other, and MariaDB undid one. The application should try again; making every transaction touch the tables in the same order avoids it.</p>
    @foreach ($deadlock['statements'] as $sql)<pre class="query-text">{{ $sql }}</pre>@endforeach
    <details class="problem-sql"><summary>What InnoDB says</summary><pre class="raw">{{ $deadlock['text'] }}</pre></details>
</section>
@endif

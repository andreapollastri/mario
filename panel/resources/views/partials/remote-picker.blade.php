@use('App\Support\Format')

{{-- Which server, then which of its databases. Needs $servers, $connection, $remote, $error and $route; optional $extra query. --}}
<section class="card">
    <h2>{{ $pickerTitle ?? 'Source server' }}</h2>
    @if ($servers === [])
        <p class="muted">Add the server first: Mario needs a user that can read its database.</p>
        <a href="{{ route('connections.create', ['provider' => 'mariadb']) }}" class="btn btn-primary">Add a server</a>
    @else
        <form method="GET" action="{{ $route }}" class="form-row">
            @foreach ($extra ?? [] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <select name="connection" aria-label="Server" data-submit-on-change><option value="">Choose a database server…</option>@foreach ($servers as $id => $name)<option value="{{ $id }}" @selected($connection?->id === $id)>{{ $name }}</option>@endforeach</select>
            <noscript><button type="submit" class="btn">Go on</button></noscript>
            <a href="{{ route('connections.create', ['provider' => 'mariadb']) }}" class="btn btn-ghost">Add a server</a>
            @if ($connection)<a class="btn btn-ghost" href="{{ route('connections.show', $connection) }}">Connection details</a>@endif
        </form>
        @if ($error)<div class="flash flash-err" role="alert" style="margin-top:1rem"><span>{{ $error }} <a href="{{ route('connections.show', $connection) }}">Check the connection</a></span></div>@endif
    @endif
</section>

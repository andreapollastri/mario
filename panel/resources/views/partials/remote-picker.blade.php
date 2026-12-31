@use('App\Support\Format')

{{-- Which server; its databases come next. Needs $servers, $connection, $error and $route; optional $extra query, $here to offer this server too. --}}
<section class="card">
    <h2>{{ $pickerTitle ?? '1. Which server?' }}</h2>
    @if ($servers === [] && ! isset($here))
        <p class="card-sub">Add the server first: Mario needs a user that can read its databases.</p>
        <a href="{{ route('connections.create', ['provider' => 'mariadb']) }}" class="btn btn-primary">Add a server</a>
    @else
        <form method="GET" action="{{ $route }}" class="picks">
            @foreach ($extra ?? [] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            @isset($here)<label class="pick-card"><input type="radio" name="connection" value="here" data-submit-on-change @checked($here)><span><strong>This server</strong><small>One of the databases already here</small></span></label>@endisset
            @foreach ($servers as $id => $name)<label class="pick-card"><input type="radio" name="connection" value="{{ $id }}" data-submit-on-change @checked($connection?->id === $id)><span><strong>{{ $name }}</strong><small>MariaDB or MySQL</small></span></label>@endforeach
            <a class="pick-card pick-card-add" href="{{ route('connections.create', ['provider' => 'mariadb']) }}"><span><strong>+ Another server</strong><small>Its address, a user, a password</small></span></a>
            <noscript><button type="submit" class="btn">Go on</button></noscript>
        </form>
        @if ($error)<div class="flash flash-err" role="alert" style="margin-top:1rem"><span>{{ $error }} <a href="{{ route('connections.show', $connection) }}">Look at the connection</a></span></div>@endif
    @endif
</section>

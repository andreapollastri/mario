@extends('layouts.database', ['tab' => 'connect'])

@use('App\Models\Database')

@php
    $new = session('new_db_user');
    $user = $new['name'] ?? ($users->firstWhere('locked', false) ?? $users->first())?->name ?? 'USER';
    $password = $new['password'] ?? 'PASSWORD';
    $reachable = $database->lets($ip);
@endphp

@section('database')
@include('partials.new-db-user')

@unless ($reachable)
    <p class="notice notice-warn"><span>{{ $database->access === Database::ACCESS_NONE ? 'Only applications on this server can connect.' : "Your address, {$ip}, is not among the ones that can connect." }} @if ($role->atLeast(\App\Access\DatabaseRole::Manager))<a href="{{ route('databases.access', $database) }}">Change it</a>@else Ask who manages this database. @endif</span></p>
@endunless

@unless ($new)
<section class="card">
    <h2>Connection</h2>
    <div class="copy-fields">
        @foreach (['Host' => $host, 'Port' => $port, 'Database' => $database->name] as $label => $value)
            <div class="copy-field"><span class="copy-label">{{ $label }}</span><code id="connect-{{ $loop->index }}">{{ $value }}</code><button type="button" class="btn btn-sm" data-copy-from="#connect-{{ $loop->index }}">Copy</button></div>
        @endforeach
        <div class="copy-field"><span class="copy-label">Users</span><span>@forelse ($users as $dbUser)<code>{{ $dbUser->name }}</code>{{ $dbUser->locked ? ' (locked)' : '' }}{{ $loop->last ? '' : ', ' }}@empty<span class="muted">none yet</span>@endforelse</span></div>
    </div>
    <p class="field-hint">Mario never shows a password twice. If one is lost, set a new one on the page of the user.</p>
</section>
@endunless

<section class="card">
    <h2>Copy into your application</h2>
    @include('partials.connect-snippets', ['dbName' => $database->name])
    <p class="field-hint">@if ($tls && $privateCa) The connection is encrypted with a certificate that this server signed itself: put <a href="{{ route('databases.authority', $database) }}">mario-ca.pem</a> next to your application to check it. @elseif ($tls) The connection is encrypted, and the certificate is the one of {{ $host }}: clients can check it. @else This server has no certificate yet: connections from outside are not encrypted. @endif @if ($role->atLeast(\App\Access\DatabaseRole::Manager)) Does it not connect? <a href="{{ route('databases.doctor', $database) }}">Find out why</a>. @endif</p>
</section>

<section class="card">
    <h2>Through the API</h2>
    <p class="card-sub">Query and change the data over HTTPS, where MariaDB cannot be reached. The token comes from <a href="{{ route('settings.show', ['section' => 'tokens']) }}">Settings</a>.</p>
    <div class="snippet"><div class="snippet-pane" id="api-snippet"><button type="button" class="btn btn-xs" data-copy-from="#api-snippet pre">Copy</button>
<pre>curl {{ url('/api/databases/'.$database->name.'/query') }} \
  -H "Authorization: Bearer $MARIO_TOKEN" -H "Accept: application/json" \
  --json '{"sql": "SELECT 1"}'</pre></div></div>
</section>
@endsection

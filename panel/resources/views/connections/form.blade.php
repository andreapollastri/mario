@extends('layouts.app')

@use('App\Models\Connection')
@use('App\Support\Providers')

@php
    $provider = old('provider', $provider);
    $kind = Providers::kind($provider);
    $sameKind = array_filter(Providers::all(), fn ($id) => Providers::kind($id) === $kind, ARRAY_FILTER_USE_KEY);
    $info = Providers::get($provider);
    $title = $connection->name ?? match ($kind) { 'database' => 'Add a server', 'sftp' => 'Add an SFTP server', default => 'Add an S3 bucket' };
@endphp

@section('title', $title.' — '.config('app.name'))
@section('crumbs')@if ($kind === 'database')<a href="{{ route('transfers.index') }}">Transfers</a><span class="sep">/</span><a href="{{ route('transfers.servers') }}">Servers</a>@else<a href="{{ route('backups.index') }}">Backups</a><span class="sep">/</span><a href="{{ route('backups.destinations') }}">Destinations</a>@endif<span class="sep">/</span><span>{{ $title }}</span>@endsection

@section('content')
<div class="page-head"><div><h1 class="page-title">{{ $title }}</h1>@if ($connection)<p class="page-sub">{{ $connection->providerLabel() }}, {{ $connection->location() }}</p>@endif</div>
    @if ($connection)<div class="page-actions">
        @unless ($connection->isServer())<form method="POST" action="{{ route('connections.discover', $connection) }}" class="inline-form">@csrf<button type="submit" class="btn" title="Lists the copies that are there and that this panel does not know: after moving to a new server, for example">Find copies there</button></form>@endunless
        <form method="POST" action="{{ route('connections.check', $connection) }}" class="inline-form">@csrf<button type="submit" class="btn">Try it</button></form>
    </div>@endif</div>

@if ($kind === 'database' && $connection?->reachable())
    <div class="card">
        <h2>What do you want to do?</h2>
        <div class="page-actions">
            <a class="btn btn-sm" href="{{ route('transfers.create', ['connection' => $connection]) }}">Import from this server</a>
            <a class="btn btn-sm" href="{{ route('transfers.create', ['direction' => 'export', 'connection' => $connection]) }}">Export to this server</a>
            <a class="btn btn-sm" href="{{ route('mirrors.create', ['connection' => $connection]) }}">Create a mirror</a>
        </div>
    </div>
@elseif ($kind !== 'database')
    @if ($connection?->reachable())
        <div class="card sync-heading">
            <span><strong>It works{{ $uses === [] ? ', and nothing uses it yet' : '' }}</strong><small class="cell-sub">{{ $uses === [] ? 'Choose '.$connection->name.' in the backup schedule of a database: from then on its copies go there too.' : 'Used by '.implode(', ', array_slice($uses, 0, 5)).(count($uses) > 5 ? '…' : '').'.' }}</small></span>
            <a class="btn btn-primary btn-sm" href="{{ route('backups.index') }}">Choose a database</a>
        </div>
    @elseif (! $connection)
        <p class="notice">{{ $kind === 's3' ? 'Choose Amazon S3 or a compatible provider such as Cloudflare R2, MinIO or Johnny / Garage.' : 'Enter an SFTP server and the folder where Mario should write backups.' }} Save and check the connection, then select it in a database’s backup schedule.</p>
    @endif
@endif
<form method="POST" action="{{ $connection ? route('connections.update', $connection) : route('connections.store') }}" class="card" data-provider-form>
    @csrf @if ($connection) @method('PUT') @endif
    <div class="form-grid">
        <div class="field"><label for="name">Name</label><input type="text" id="name" name="name" value="{{ old('name', $connection?->name) }}" maxlength="64" required placeholder="{{ $kind === 'database' ? 'Old server' : 'Offsite backups' }}">@error('name') <p class="field-error">{{ $message }}</p> @enderror</div>
        @if (count($sameKind) > 1)
        <div class="field"><label for="provider">{{ $kind === 'database' ? 'Kind' : 'Provider' }}</label><select id="provider" name="provider" data-provider>@foreach ($sameKind as $id => $item)<option value="{{ $id }}" data-note="{{ $item['note'] }}" data-endpoint="{{ $item['endpoint'] }}" data-region="{{ $item['region'] }}" @selected($id === $provider)>{{ $item['label'] }}</option>@endforeach</select></div>
        @else <input type="hidden" name="provider" value="{{ $provider }}"> @endif

        @if ($kind !== 's3')
        <div class="field"><label for="host">Host</label><input type="text" id="host" name="host" value="{{ old('host', $connection?->host()) }}" class="input-mono" maxlength="255" required placeholder="db.example.com" autocomplete="off" spellcheck="false">@error('host') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="port">Port</label><input type="number" id="port" name="port" value="{{ old('port', $connection?->port() ?? ($kind === 'sftp' ? 22 : 3306)) }}" class="input-xs" min="1" max="65535"></div>
        <div class="field"><label for="username">User</label><input type="text" id="username" name="username" value="{{ old('username', $connection?->username) }}" class="input-mono" maxlength="128" required autocomplete="off" spellcheck="false">@error('username') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="password">Password</label><input type="password" id="password" name="password" class="input-mono" maxlength="1024" autocomplete="new-password" placeholder="{{ $connection ? 'Unchanged' : ($kind === 'sftp' ? 'Or a private key, below' : '') }}">@error('password') <p class="field-error">{{ $message }}</p> @enderror</div>
        @endif

        @if ($kind === 'database')
        <div class="field"><label for="tls">Encryption</label><select id="tls" name="tls">@foreach (Connection::TLS as $value => $label)<option value="{{ $value }}" @selected(old('tls', $connection?->tls ?? 'verify') === $value)>{{ $label }}</option>@endforeach</select></div>
        @elseif ($kind === 'sftp')
        <div class="field field-wide"><label for="private_key">Private key</label><textarea id="private_key" name="private_key" class="input-mono" rows="4" maxlength="16384" autocomplete="off" spellcheck="false" placeholder="{{ $connection?->usesPrivateKey() ? 'Unchanged' : '-----BEGIN OPENSSH PRIVATE KEY-----' }}"></textarea>@error('private_key') <p class="field-error">{{ $message }}</p> @enderror<p class="field-hint">Instead of the password: a key without a passphrase, whose public half is in the <code>authorized_keys</code> of the user. The host key of the server is remembered when it first answers; saving this page again accepts a new one.</p></div>
        <div class="field"><label for="path">Folder</label><input type="text" id="path" name="path" value="{{ old('path', $connection?->path) }}" class="input-mono" maxlength="255" placeholder="backups/mario" autocomplete="off" spellcheck="false">@error('path') <p class="field-error">{{ $message }}</p> @enderror</div>
        @else
        <div class="field"><label for="path">Bucket <span class="muted text-sm">— and a folder, if you want one</span></label><input type="text" id="path" name="path" value="{{ old('path', $connection?->path) }}" class="input-mono" maxlength="255" required placeholder="backups/mario" autocomplete="off" autocapitalize="none" spellcheck="false">@error('path') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="region">Region</label><input type="text" id="region" name="region" value="{{ old('region', $connection?->region) }}" class="input-mono" maxlength="64" placeholder="{{ $info['region'] }}" autocomplete="off" spellcheck="false" data-provider-region>@error('region') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field field-wide"><label for="endpoint">Endpoint</label><input type="url" id="endpoint" name="endpoint" value="{{ old('endpoint', $connection?->endpoint) }}" class="input-mono" maxlength="255" placeholder="{{ $info['endpoint'] ?: 'Empty for Amazon' }}" autocomplete="off" spellcheck="false" data-provider-endpoint>@error('endpoint') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="username">Access key ID</label><input type="text" id="username" name="username" value="{{ old('username', $connection?->username) }}" class="input-mono" maxlength="255" required autocomplete="off" spellcheck="false">@error('username') <p class="field-error">{{ $message }}</p> @enderror</div>
        <div class="field"><label for="password">Secret access key</label><input type="password" id="password" name="password" class="input-mono" maxlength="1024" autocomplete="new-password" placeholder="{{ $connection ? 'Unchanged' : '' }}">@error('password') <p class="field-error">{{ $message }}</p> @enderror</div>
        @if ($connection)<div class="field field-wide"><label class="checkbox-inline"><input type="checkbox" name="path_style" value="1" @checked(old('path_style', $connection->path_style))> The bucket goes in the path of the URL, not in the host name</label></div>@endif
        @endif

        @if ($kind !== 'database')
        <div class="field field-wide">
            @if ($connection)
                <span class="field-label">Encryption</span><p class="muted text-sm">{{ $connection->encrypts() ? 'Copies are encrypted before they leave. To read them on another server you need the password you typed when you added this connection.' : 'Copies are sent as they are. To encrypt them, add another connection with a password.' }}</p>
            @else
                <label for="crypt">Encrypt the copies with a password <span class="muted text-sm">— empty: they are sent as they are</span></label><input type="password" id="crypt" name="crypt_password" class="input-mono" minlength="12" maxlength="200" autocomplete="new-password">@error('crypt_password') <p class="field-error">{{ $message }}</p> @enderror
                <p class="field-hint">With encryption enabled, names and dates remain visible. Store the password separately. You will need it to restore backups on another server.</p>
            @endif
        </div>
        @endif
    </div>
    <p class="notice" @if ($info['note'] === '') hidden @endif><span data-provider-note>{{ $info['note'] }}</span></p>
    @error('check') <div class="flash flash-err" role="alert"><span>{{ $message }}</span></div> @enderror
    <div class="form-actions"><button type="submit" class="btn btn-primary">{{ $connection ? 'Save and try it' : 'Add and try it' }}</button>@unless ($connection)<a href="{{ route($kind === 'database' ? 'transfers.servers' : 'backups.destinations') }}" class="btn">Cancel</a>@endunless</div>
</form>

@if ($connection)
<section class="card danger-zone"><h2>Danger zone</h2><div class="danger-row"><div><h3>Delete this connection</h3><p>{{ $uses === [] ? 'Nothing uses it. What is there stays there.' : 'Used by '.implode(', ', array_slice($uses, 0, 5)).(count($uses) > 5 ? '…' : '').': change those first.' }}</p>@error('connection') <p class="field-error">{{ $message }}</p> @enderror</div><form method="POST" action="{{ route('connections.destroy', $connection) }}" data-confirm="Mario forgets how to reach {{ $connection->name }}. What is there stays there." data-confirm-title="Delete {{ $connection->name }}?" data-confirm-label="Delete" data-confirm-danger>@csrf @method('DELETE')<button type="submit" class="btn btn-danger" @disabled($uses !== [])>Delete</button></form></div></section>
@endif
@endsection

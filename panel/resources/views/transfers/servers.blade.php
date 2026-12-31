@extends('layouts.transfers', ['section' => 'servers'])

@use('App\Models\Connection')
@use('App\Support\Format')

@section('sub', 'The MariaDB and MySQL servers Mario copies from and to.')

@section('actions')
    <a class="btn btn-primary" href="{{ route('connections.create', ['provider' => 'mariadb']) }}">Add a server</a>
@endsection

@section('transfers')
<section class="card card-flush">
    @if ($servers->isEmpty())
        <div class="empty"><h3>No servers yet</h3><p>Add the server your databases are on now, or the one to copy them to. Mario needs its address, a user and a password.</p></div>
    @else
    <ul class="places">
        @foreach ($servers as $server)
            <li class="place">
                <span><a href="{{ route('connections.show', $server) }}">{{ $server->name }}</a><small>{{ $server->providerLabel() }} · {{ $server->location() }}</small></span>
                <span class="text-sm">{{ implode(', ', array_filter([$server->mirrors_count > 0 ? Format::many($server->mirrors_count, 'mirror') : null, $server->syncs_count > 0 ? Format::many($server->syncs_count, 'recurring transfer') : null])) }}@if ($server->mirrors_count + $server->syncs_count === 0)<span class="muted">Nothing repeats from here</span>@endif</span>
                <span class="actions actions-row">
                    @include('connections.state', ['connection' => $server])
                    <a class="btn btn-sm" href="{{ route('transfers.create', ['connection' => $server]) }}">Import</a>
                    <a class="btn btn-sm" href="{{ route('transfers.create', ['direction' => 'export', 'connection' => $server]) }}">Export</a>
                    <a class="btn btn-sm" href="{{ route('mirrors.create', ['connection' => $server]) }}">Mirror</a>
                </span>
            </li>
        @endforeach
    </ul>
    @endif
</section>
<p class="muted text-sm">Looking for S3 and SFTP? They are the <a href="{{ route('backups.destinations') }}">destinations of the backups</a>.</p>
@endsection

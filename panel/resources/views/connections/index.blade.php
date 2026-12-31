@extends('layouts.app')

@section('title', 'Connections — '.config('app.name'))
@section('crumbs')<a href="{{ route('transfers.index') }}">Transfers</a><span class="sep">/</span><span>Connections</span>@endsection

@section('content')
@include('partials.copy-nav')
<div class="page-head"><div><h1 class="page-title">Connections</h1><p class="page-sub">Manage servers for database transfers and destinations for backups.</p></div></div>
@foreach (['servers' => ['MariaDB and MySQL servers', 'For transfers and mirrors.', [['mariadb', 'Add a server']]], 'destinations' => ['Backup destinations', 'Add an S3-compatible bucket or SFTP folder.', [['aws', 'Add an S3 bucket'], ['sftp', 'Add an SFTP server']]]] as $group => [$title, $sub, $links])
<section class="card backup-section" id="{{ $group }}">
    <div class="card-head"><h2>{{ $title }}</h2><span class="actions">@foreach ($links as [$provider, $label])<a href="{{ route('connections.create', ['provider' => $provider]) }}" class="btn btn-sm">{{ $label }}</a>@endforeach</span></div>
    @if ($group === 'destinations')
        <p class="card-sub">After checking a destination, <a href="{{ route('backups.index') }}#schedules">choose a database and set its schedule</a>. Adding a connection alone does not start backups.</p>
    @endif
    @forelse ($connections[$group] ?? [] as $connection)
        <a href="{{ route('connections.show', $connection) }}" class="fact-row fact-link"><span><strong>{{ $connection->name }}</strong><small>{{ $connection->providerLabel() }} · {{ $connection->location() }}{{ $connection->encrypts() ? ' · encrypted copies' : '' }}</small></span>
            @if ($connection->reachable() === null)<span class="badge badge-muted">not checked</span>@elseif ($connection->reachable())<span class="badge badge-ok">Check passed</span>@else<span class="badge badge-danger" title="{{ $connection->check_error }}">Check failed</span>@endif</a>
    @empty <p class="muted text-sm">None yet. {{ $sub }}</p> @endforelse
</section>
@endforeach
@endsection

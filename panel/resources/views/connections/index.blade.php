@extends('layouts.app')

@section('title', 'Connections — '.config('app.name'))
@section('crumbs')<a href="{{ route('transfers.index') }}">Transfers</a><span class="sep">/</span><span>Connections</span>@endsection

@section('content')
<div class="page-head"><div><h1 class="page-title">Connections</h1><p class="page-sub">The other servers databases come from and go to, and the places backups are sent to.</p></div></div>
@foreach (['servers' => ['MariaDB and MySQL servers', 'For transfers and mirrors.', [['mariadb', 'Add a server']]], 'destinations' => ['Where backups go', 'S3 buckets and SFTP servers.', [['aws', 'Add an S3 bucket'], ['sftp', 'Add an SFTP server']]]] as $group => [$title, $sub, $links])
<section class="card">
    <div class="card-head"><h2>{{ $title }}</h2><span class="actions">@foreach ($links as [$provider, $label])<a href="{{ route('connections.create', ['provider' => $provider]) }}" class="btn btn-sm">{{ $label }}</a>@endforeach</span></div>
    @forelse ($connections[$group] ?? [] as $connection)
        <a href="{{ route('connections.show', $connection) }}" class="fact-row fact-link"><span><strong>{{ $connection->name }}</strong><small>{{ $connection->providerLabel() }} · {{ $connection->location() }}{{ $connection->encrypts() ? ' · encrypted copies' : '' }}</small></span>
            @if ($connection->reachable() === null)<span class="badge badge-muted">not checked</span>@elseif ($connection->reachable())<span class="badge badge-ok">works</span>@else<span class="badge badge-danger" title="{{ $connection->check_error }}">does not work</span>@endif</a>
    @empty <p class="muted text-sm">None yet. {{ $sub }}</p> @endforelse
</section>
@endforeach
@endsection

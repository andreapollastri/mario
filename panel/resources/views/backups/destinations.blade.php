@extends('layouts.backups', ['section' => 'destinations'])

@use('App\Support\Format')

@section('sub', 'Where copies go besides this server: S3 buckets and SFTP servers.')

@section('actions')
    <a class="btn" href="{{ route('connections.create', ['provider' => 'sftp']) }}">Add an SFTP server</a>
    <a class="btn btn-primary" href="{{ route('connections.create', ['provider' => 'aws']) }}">Add an S3 bucket</a>
@endsection

@section('backups')
<section class="card card-flush">
    <ul class="places">
        <li class="place">
            <span><strong>This server</strong><small class="mono">{{ $root }}</small></span>
            <span class="muted text-sm">{{ Format::bytes($used) }} used{{ $free === null ? '' : ', '.Format::bytes($free).' free' }}</span>
            <span class="muted text-sm">Every copy starts here</span>
        </li>
        @foreach ($destinations as $destination)
            @php($users = $usage->get($destination->id, collect()))
            <li class="place">
                <span><a href="{{ route('connections.show', $destination) }}">{{ $destination->name }}</a><small>{{ $destination->providerLabel() }} · {{ $destination->location() }}{{ $destination->encrypts() ? ' · encrypted' : '' }}</small></span>
                <span class="text-sm">@if ($users->isEmpty())<span class="muted">No schedule uses it yet</span>@else Used by {{ $users->take(3)->implode(', ') }}{{ $users->count() > 3 ? ' and '.($users->count() - 3).' more' : '' }}@endif<small class="muted">{{ Format::many((int) ($kept[$destination->id] ?? 0), 'copy', 'copies') }} there</small></span>
                @include('connections.state', ['connection' => $destination])
            </li>
        @endforeach
    </ul>
    @if ($destinations->isEmpty())
        <div class="empty"><h3>Copies are only on this server</h3><p>If the server is lost, so are they. Add an S3 bucket (Amazon, Cloudflare R2, MinIO, Johnny and the others) or an SFTP server, then choose it in the schedule of a database.</p></div>
    @endif
</section>
<p class="muted text-sm">A destination does nothing by itself: choose it in the <a href="{{ route('backups.index') }}">schedule of a database</a>.</p>
@endsection

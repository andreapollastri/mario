@extends('layouts.app')

@use('App\Support\Format')

@section('title', 'Backups — '.config('app.name'))
@section('crumbs')<span>Backups</span>@endsection

@section('content')
<div class="page-head"><div><h1 class="page-title">Backups</h1><p class="page-sub">{{ Format::bytes($used) }} in <code>{{ $root }}</code>.</p></div><div class="page-actions"><a href="{{ route('connections.index') }}" class="btn">S3 and SFTP destinations</a></div></div>

@if ($unplanned->isNotEmpty())
    <p class="notice notice-warn"><span>No schedule for @foreach ($unplanned->take(6) as $database)<a href="{{ route('databases.backups', $database) }}">{{ $database }}</a>{{ $loop->last ? '' : ', ' }}@endforeach{{ $unplanned->count() > 6 ? ' and '.($unplanned->count() - 6).' more' : '' }}.</span></p>
@endif

<section class="card card-flush">
    <div class="card-head"><h2>Copies <span class="count">{{ $backups->total() }}</span></h2>
        @if ($names->count() > 1)<form method="GET" action="{{ route('backups.index') }}" class="inline-form"><select name="database" class="input-sm" aria-label="Database" data-submit-on-change><option value="">Every database</option>@foreach ($names as $option)<option value="{{ $option }}" @selected($option === $name)>{{ $option }}</option>@endforeach</select><noscript><button class="btn btn-sm">Show</button></noscript></form>@endif
    </div>
    @if ($backups->isEmpty())
        <div class="empty"><h3>No copies yet</h3><p>The Backups tab of each database makes them, once or on a schedule.</p></div>
    @else
        @include('databases.partials.copies', ['showDatabase' => true])
    @endif
</section>
@endsection

@extends('layouts.backups', ['section' => 'history'])

@section('sub', 'Every copy, of every database: the ones of databases that are gone too.')

@section('backups')
<section class="card card-flush">
    <div class="card-head">
        <h2>Copies <span class="count">{{ $backups->total() }}</span></h2>
        @if ($names->count() > 1 || $name)
            <form method="GET" action="{{ route('backups.history') }}" class="inline-form">
                <select name="database" class="input-sm" aria-label="Show the copies of" data-submit-on-change>
                    <option value="">Every database</option>
                    @foreach ($names as $option)<option value="{{ $option }}" @selected($option === $name)>{{ $option }}</option>@endforeach
                </select>
                <noscript><button class="btn btn-sm">Show</button></noscript>
            </form>
        @endif
    </div>
    @if ($backups->isEmpty())
        <div class="empty"><h3>No copies yet</h3><p>Give a <a href="{{ route('backups.index') }}">database</a> a schedule, or back it up now. If you moved here from another server, look for its copies from the page of their <a href="{{ route('backups.destinations') }}">destination</a>.</p></div>
    @else
        @include('databases.partials.copies', ['showDatabase' => true])
    @endif
</section>
@endsection

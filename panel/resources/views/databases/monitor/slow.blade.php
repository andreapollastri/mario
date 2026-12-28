@extends('layouts.database-monitor')

@section('monitor')
@include('monitor.partials.slow-table')
<div class="page-end">
    <p class="muted text-sm">Queries that differ only by their values count as one. A query is slow after {{ \App\Support\Format::ms($threshold * 1000) }}@if (auth()->user()->isAdmin()): <a href="{{ route('monitor.settings') }}">change it</a>@endif. Passwords and tokens are covered; entries go after {{ \App\Monitor\SlowQueries::KEEP_DAYS }} days.</p>
    @if ($manages && $queries !== [])<form method="POST" action="{{ route('databases.slow.forget', $database) }}" class="inline-form" data-confirm="Useful after a change, to see only what is slow from now on." data-confirm-title="Forget these queries?" data-confirm-label="Forget them">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost">Start from zero</button></form>@endif
</div>
@endsection

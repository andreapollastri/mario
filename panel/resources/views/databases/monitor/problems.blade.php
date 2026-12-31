@extends('layouts.database-monitor')

@section('actions')
    @if ($manages)
        <form method="POST" action="{{ route('databases.checkup', $database) }}" class="inline-form">@csrf<button type="submit" class="btn">Check now</button></form>
        <a href="{{ route('databases.recordings', $database) }}" class="btn btn-primary">Record its queries</a>
    @endif
@endsection

@section('monitor')
@include('partials.running')
<section class="card card-flush">
    <div class="card-head">
        <h2>{{ ['open' => 'To look at', 'ignored' => 'Ignored', 'solved' => 'Solved'][$state] }} <span class="count">{{ $problems->count() }}</span></h2>
        <span class="mini-tabs">@foreach (['open' => 'Open', 'ignored' => 'Ignored', 'solved' => 'Solved'] as $key => $label)<a href="{{ route('monitor.database', array_filter([$database, 'state' => $key === 'open' ? null : $key])) }}" @class(['is-active' => $state === $key])>{{ $label }}</a>@endforeach</span>
    </div>
    @if ($problems->isEmpty())
        <div class="empty">
            <p>{{ $state === 'open' ? ($checkedAt === null ? 'Nothing was checked yet: it happens every night, or when you ask.' : 'Nothing to report.') : 'None.' }}</p>
        </div>
    @else
        <ul class="problems">@foreach ($problems as $problem) @include('monitor.partials.problem', ['ignore' => $manages ? route('databases.problems.ignore', [$database, $problem]) : null]) @endforeach</ul>
    @endif
</section>
<p class="muted text-sm">
    Its structure, its copies and who can get in are checked every night{{ $checkedAt ? ', the last time '.\Illuminate\Support\Carbon::parse($checkedAt)->diffForHumans() : '' }}.
    N+1 queries, missing indexes and SQL injection show in the queries of its applications: Mario finds them in the <a href="{{ route('databases.slow', $database) }}">slow ones</a>, and in all of them while it <a href="{{ route('databases.recordings', $database) }}">records</a>{{ $recordings->isEmpty() ? '. It never did for this database' : '' }}.
</p>
@endsection

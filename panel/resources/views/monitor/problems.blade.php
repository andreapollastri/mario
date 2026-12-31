@extends('layouts.monitor', ['section' => 'problems'])

@use('App\Monitor\Finding')

@section('actions')<form method="POST" action="{{ route('monitor.checkup') }}" class="inline-form">@csrf<button type="submit" class="btn">Check everything now</button></form>@endsection

@section('monitor')
@include('partials.running')
<div class="toolbar">
    <nav class="mini-tabs" aria-label="Kind"><a href="{{ route('monitor.problems', array_filter(['state' => $state === 'open' ? null : $state])) }}" @class(['is-active' => $group === null])>All</a>@foreach (Finding::GROUPS as $key => $label)<a href="{{ route('monitor.problems', array_filter(['group' => $key, 'state' => $state === 'open' ? null : $state])) }}" @class(['is-active' => $group === $key])>{{ $label }}@if ($counts[$key] > 0) <span class="count">{{ $counts[$key] }}</span>@endif</a>@endforeach</nav>
    <nav class="mini-tabs" aria-label="State">@foreach (['open' => 'Open', 'ignored' => 'Ignored', 'solved' => 'Solved'] as $key => $label)<a href="{{ route('monitor.problems', array_filter(['group' => $group, 'state' => $key === 'open' ? null : $key])) }}" @class(['is-active' => $state === $key])>{{ $label }}</a>@endforeach</nav>
</div>
<section class="card card-flush">
    @if ($problems->isEmpty())<div class="empty"><p>{{ $state === 'open' ? 'Nothing to report.' : 'None.' }}</p></div>
    @else <ul class="problems">@foreach ($problems as $problem) @include('monitor.partials.problem', ['ignore' => route('monitor.problems.ignore', $problem), 'database' => $problem->database, 'manages' => true, 'showDatabase' => true]) @endforeach</ul> @endif
</section>
@include('partials.pager', ['pages' => $problems])
<p class="muted text-sm">Every night Mario checks structure, copies, access, accounts and encryption{{ $checkedAt ? ', the last time '.\Illuminate\Support\Carbon::parse($checkedAt)->diffForHumans() : '' }}. Problems in the queries are found as they come in.</p>
@endsection

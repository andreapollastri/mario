@extends('layouts.monitor', ['section' => 'slow'])

@section('monitor')
@include('monitor.partials.slow-table')
<p class="muted text-sm">Queries that differ only by their values count as one. A query is slow after {{ \App\Support\Format::ms($threshold * 1000) }}: <a href="{{ route('monitor.settings') }}">change it</a>.</p>
@endsection

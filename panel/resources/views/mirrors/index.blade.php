@extends('layouts.transfers', ['section' => 'mirrors'])

@use('App\Support\Format')
@use('App\Support\RuleSchedule')

@section('sub', 'Copies nobody can write to, that refresh themselves and keep their history.')

@section('actions')
    <a class="btn btn-primary" href="{{ route('mirrors.create') }}">New mirror</a>
@endsection

@section('transfers')
@include('partials.running')

<section class="card card-flush">
    @if ($mirrors->isEmpty())
        <div class="empty"><h3>No mirrors yet</h3><p>For reports that must not slow the real database down, for developers who must not see personal data, or to have yesterday at hand.</p><a class="btn btn-primary" href="{{ route('mirrors.create') }}">New mirror</a></div>
    @else
    <ul class="protection">
        @foreach ($mirrors as $mirror)
            @php($state = $mirror->state())
            <li class="protection-row">
                <div class="protection-name">
                    <span class="path"><span class="muted">{{ $mirror->sourceLabel() }}</span><span class="path-arrow" aria-label="to">→</span><a href="{{ route('databases.mirror', $mirror->database) }}">{{ $mirror->database->name }}</a></span>
                    <span class="badge {{ $state['badge'] }}">{{ $state['label'] }}</span>@if ($mirror->anonymize) <span class="badge badge-muted">no personal data</span>@endif
                </div>
                <div>
                    <span>{{ $mirror->refreshed_at ? 'As it was '.$mirror->refreshed_at->diffForHumans() : 'Not filled yet' }}</span>
                    <small>{{ Format::many((int) ($history[$mirror->database_id] ?? 0), 'version', 'versions') }} in its history</small>
                </div>
                <div>
                    @if ($mirror->enabled)<span>{{ ucfirst(implode(', ', array_map(RuleSchedule::describe(...), $mirror->rules))) }}</span><small>{{ $mirror->next() ? 'Next '.$mirror->next()->diffForHumans() : 'Waiting for you' }}</small>
                    @else<span class="muted">By hand only</span>@endif
                </div>
                <div class="actions">
                    @if ($mirror->frozen())<a class="btn btn-sm btn-primary" href="{{ route('databases.mirror', $mirror->database) }}">Decide</a>
                    @else<form method="POST" action="{{ route('mirrors.run', $mirror->database) }}" class="inline-form">@csrf<button type="submit" class="btn btn-sm">Refresh now</button></form>
                    <a class="btn btn-sm" href="{{ route('databases.mirror', $mirror->database) }}">Open</a>@endif
                </div>
                @if ($mirror->frozen() || $mirror->status === 'failed')<p class="protection-problem">{{ ucfirst((string) ($mirror->frozen_reason ?? $mirror->message)) }}</p>@endif
            </li>
        @endforeach
    </ul>
    @endif
</section>

@include('mirrors.how')
@endsection

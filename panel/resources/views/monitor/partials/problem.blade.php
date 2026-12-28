{{-- A problem, or a finding of a recording. Needs $problem (Problem or array), $database (or null) and $ignore (a route, or null). --}}
@use('App\Monitor\Finding')
@php
    $p = is_array($problem) ? (object) $problem : $problem;
    $data = (array) ($p->data ?? []);
    $sample = $data['sample'] ?? $data['sql'] ?? $data['shape'] ?? null;
    $fix = $data['fix'] ?? null;
    $solved = isset($p->resolved_at);
@endphp
<li class="problem is-{{ $solved ? 'solved' : $p->level }}">
    <div class="problem-head">
        <span class="problem-kind">{{ Finding::label($p->kind) }}</span>
        <h3>{{ $p->title }}</h3>
        @isset($showDatabase) @if ($database) <a href="{{ route('monitor.database', $database) }}" class="badge badge-muted">{{ $database->name }}</a> @else <span class="badge badge-muted">server</span> @endif @endisset
    </div>
    <p>{{ $p->detail }}</p>
    @if ($p->advice) <p class="problem-advice">{{ $p->advice }}</p> @endif
    @if ($sample !== null || $fix !== null)
    <details class="problem-sql" @if (is_array($problem)) open @endif>
        <summary>{{ $sample !== null ? 'The query' : 'How to fix it' }}{{ $sample !== null && $fix !== null ? ' and how to fix it' : '' }}</summary>
        @if (! empty($data['parent'])) <p class="muted text-sm">After</p><pre class="query-text">{{ $data['parent'] }}</pre> <p class="muted text-sm">it asks, {{ $data['queries'] }} times</p> @endif
        @if ($sample !== null) <pre class="query-text">{{ $sample }}</pre> @endif
        @if ($fix !== null)
            <pre class="query-text is-fix">{{ $fix }};</pre>
            <div class="form-actions">
                <button type="button" class="btn btn-sm" data-copy="{{ $fix }};">Copy</button>
                @if ($database !== null && ! $database->isMirror() && ($manages ?? false)) <a href="{{ route('sql.show', [$database, 'sql' => $fix.';']) }}" class="btn btn-sm">Open in the SQL tab</a> @endif
            </div>
        @endif
    </details>
    @endif
    <div class="problem-foot">
        <span class="muted text-xs">
            @if ($solved) Solved {{ $p->resolved_at->diffForHumans() }}
            @elseif (isset($p->first_at)) Since {{ $p->first_at->diffForHumans() }}@if ($p->source === 'queries'), last seen {{ $p->last_at->diffForHumans() }}, {{ number_format($p->times) }} {{ Str::plural('time', $p->times) }}@endif
            @elseif (($p->times ?? 1) > 1) In {{ number_format($p->times) }} requests
            @endif
        </span>
        @if (($ignore ?? null) !== null && ! $solved)
            <form method="POST" action="{{ $ignore }}" class="inline-form">@csrf @if ($p->ignored_at)<input type="hidden" name="ignored" value="0">@endif<button type="submit" class="btn btn-sm btn-ghost">{{ $p->ignored_at ? 'Watch it again' : 'Ignore' }}</button></form>
        @endif
    </div>
</li>

{{-- The period of the charts below. Needs $range and $to, the address of a range. --}}
@use('App\Metrics\DatabaseMetrics')
<div class="toolbar"><nav class="mini-tabs" aria-label="Period">@foreach (DatabaseMetrics::RANGES as $key => [$label])<a href="{{ $to($key) }}" @class(['is-active' => $key === $range]) @if ($key === $range) aria-current="true" @endif>{{ $label }}</a>@endforeach</nav></div>

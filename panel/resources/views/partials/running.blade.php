{{-- What runs or waits, on the page it is about. Needs $running. --}}
@if ($running->isNotEmpty())
    <section class="card jobs" aria-label="Running now">@foreach ($running as $task) @include('partials.run') @endforeach</section>
@endif
@include('partials.workers')

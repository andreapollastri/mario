{{-- Previous and next. Needs $pages (a paginator). --}}
@if ($pages->hasPages())
<div class="pager">
    <span class="muted text-sm" style="margin-right:auto;">{{ $pages->firstItem() }}–{{ $pages->lastItem() }} of {{ number_format($pages->total()) }}</span>
    @if ($pages->previousPageUrl()) <a href="{{ $pages->previousPageUrl() }}" class="btn btn-sm" rel="prev">Previous</a> @endif
    @if ($pages->nextPageUrl()) <a href="{{ $pages->nextPageUrl() }}" class="btn btn-sm" rel="next">Next</a> @endif
</div>
@endif

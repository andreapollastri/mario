{{-- Whether a connection worked the last time it was tried. Needs $connection. --}}
<span class="nowrap" title="{{ $connection->check_error ?? '' }}">@if ($connection->reachable() === null)<span class="badge badge-muted">Not checked</span>@elseif ($connection->reachable())<span class="badge badge-ok">Works</span>@else<span class="badge badge-danger">Does not answer</span>@endif</span>

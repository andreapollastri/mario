{{-- Where a copy is, and for how long. Needs $backup. --}}
@php($until = fn ($at): string => $backup->pinned || $at === null ? 'until you delete it' : 'until '.$at->timezone(config('app.timezone'))->format($at->lt(now()->addDays(2)) ? 'M j, H:i' : 'M j, Y'))
@if ($backup->isLocal())<span class="where"><strong>This server</strong> <span class="muted">{{ $until($backup->expires_at) }}</span></span>@endif
@if ($backup->isRemote())<span class="where"><strong>{{ $backup->remote->name ?? 'A deleted connection' }}</strong> <span class="muted">{{ $until($backup->remote_expires_at) }}</span></span>@endif
@if (! $backup->isLocal() && ! $backup->isRemote())<span class="muted">Nowhere any more</span>@endif

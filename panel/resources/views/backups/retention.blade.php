@if ($backup->isLocal())
    <span class="cell-sub">Local · {{ ! $backup->pinned && $backup->expires_at ? $backup->expires_at->timezone(config('app.timezone'))->format('M j, Y') : 'No expiry' }}</span>
@endif
@if ($backup->isRemote())
    <span class="cell-sub">Remote · {{ ! $backup->pinned && $backup->remote_expires_at ? $backup->remote_expires_at->timezone(config('app.timezone'))->format('M j, Y') : 'No expiry' }}</span>
@endif

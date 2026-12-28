@use('App\Support\Format')

{{-- A list of copies. Needs $backups (paginator); $showDatabase for the page of all of them. --}}
<div class="table-wrap"><table>
    <thead><tr>@if ($showDatabase ?? false)<th>Database</th>@endif<th>Copy</th><th class="col-num">Size</th><th>Where</th><th class="hide-sm">Checked</th><th class="hide-sm">Kept until</th><th class="col-actions"><span class="sr-only">Actions</span></th></tr></thead>
    <tbody>
    @foreach ($backups as $backup)
        <tr>
            @if ($showDatabase ?? false)<td>@if ($backup->database)<a href="{{ route('databases.show', $backup->database) }}">{{ $backup->database_name }}</a>@else{{ $backup->database_name }} <span class="badge badge-muted">deleted</span>@endif</td>@endif
            <td><a href="{{ route('backups.show', $backup) }}" class="cell-main" title="{{ $backup->created_at?->diffForHumans() }}">{{ $backup->created_at?->timezone(config('app.timezone'))->format('M j, Y H:i') }}</a> @if ($backup->anonymized)<span class="badge badge-muted">anonymized</span>@endif<span class="cell-sub">{{ $backup->kindLabel() }}{{ $backup->note ? ' · '.$backup->note : '' }}</span></td>
            <td class="col-num">{{ Format::bytes($backup->size) }}@if ($backup->rows() !== null)<span class="cell-sub">{{ Format::count($backup->rows()) }} rows</span>@endif</td>
            <td class="text-sm">{{ implode(' and ', array_filter([$backup->isLocal() ? 'here' : null, $backup->isRemote() ? ($backup->remote->name ?? 'a deleted connection') : null])) ?: '—' }}@if ($backup->remote_error)<span class="badge badge-danger" title="{{ $backup->remote_error }}">not sent</span>@endif</td>
            <td class="text-sm hide-sm">@if ($backup->verify_error)<span class="badge badge-danger" title="{{ $backup->verify_error }}">does not restore</span>@elseif ($backup->verified_at)<span class="badge badge-ok">{{ $backup->verified_at->diffForHumans() }}</span>@else<span class="muted">—</span>@endif</td>
            <td class="muted text-sm hide-sm">{{ $backup->pinned ? 'you delete it' : ($backup->expires_at ? $backup->expires_at->timezone(config('app.timezone'))->format('M j, Y') : 'you delete it') }}</td>
            <td class="col-actions"><span class="actions"><a href="{{ route('backups.download', $backup) }}" class="btn btn-sm btn-ghost">Download</a><a href="{{ route('backups.show', $backup) }}" class="btn btn-sm">Restore</a></span></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@include('partials.pager', ['pages' => $backups])

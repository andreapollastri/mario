@use('App\Support\Format')

{{-- A list of copies. Needs $backups (paginator); $showDatabase for the page of all of them. --}}
<div class="table-wrap"><table class="copies">
    <thead><tr>@if ($showDatabase ?? false)<th>Database</th>@endif<th>Copy</th><th class="col-num">Size</th><th>Where, and until when</th><th class="hide-sm">Restore test</th><th class="col-actions"><span class="sr-only">Actions</span></th></tr></thead>
    <tbody>
    @foreach ($backups as $backup)
        <tr>
            @if ($showDatabase ?? false)<td>@if ($backup->database)<a href="{{ route('databases.show', $backup->database) }}">{{ $backup->database_name }}</a>@else{{ $backup->database_name }} <span class="badge badge-muted">deleted</span>@endif</td>@endif
            <td><a href="{{ route('backups.show', $backup) }}" class="cell-main nowrap" title="{{ $backup->created_at?->diffForHumans() }}">{{ $backup->created_at?->timezone(config('app.timezone'))->format('M j, Y H:i') }}</a> @if ($backup->anonymized)<span class="badge badge-muted">anonymized</span>@endif @if ($backup->pinned)<span class="badge badge-muted">kept</span>@endif<span class="cell-sub">{{ $backup->kindLabel() }}{{ $backup->note ? ' · '.$backup->note : '' }}</span></td>
            <td class="col-num nowrap">{{ Format::bytes($backup->size) }}@if ($backup->rows() !== null)<span class="cell-sub">{{ Format::count($backup->rows()) }} rows</span>@endif</td>
            <td class="text-sm">@include('backups.retention')@if ($backup->remote_error)<span class="badge badge-danger" title="{{ $backup->remote_error }}">not sent</span>@endif</td>
            <td class="text-sm hide-sm nowrap">@if ($backup->verify_error)<span class="badge badge-danger" title="{{ $backup->verify_error }}">does not restore</span>@elseif ($backup->verified_at)<span class="badge badge-ok">passed</span><span class="cell-sub">{{ $backup->verified_at->diffForHumans() }}</span>@else<span class="muted">not tried</span>@endif</td>
            <td class="col-actions"><span class="actions actions-row"><a href="{{ route('backups.download', $backup) }}" class="btn btn-sm btn-ghost" title="Download the file">Download</a><a href="{{ route('backups.show', $backup) }}#restore" class="btn btn-sm">Restore…</a></span></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@include('partials.pager', ['pages' => request()->routeIs('databases.mirror', 'backups.history') ? $backups : $backups->fragment('history')])

@if (auth()->user()->isAdmin())
    <nav class="tabs copy-nav" aria-label="Backups and transfers">
        @foreach (['backups' => 'Backups', 'transfers' => 'Transfers', 'connections' => 'Connections', 'tasks' => 'Activity'] as $page => $label)
            <a href="{{ route($page.'.index') }}" @class(['tab', 'is-active' => request()->routeIs($page.'.*')]) @if (request()->routeIs($page.'.*')) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
@endif

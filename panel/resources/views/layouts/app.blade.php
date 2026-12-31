<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name'))</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <script>
    (function(){
        try {
            var t = localStorage.getItem('theme');
            if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
        } catch (e) {}
    })();
    </script>
</head>
<body>
@auth
@php
    // Users work in their databases: transfers, copies of every database, updates and the audit log are for admins.
    $me = auth()->user();
    $isAdmin = $me->isAdmin();
    $manages = $isAdmin || in_array(\App\Access\DatabaseRole::Manager, $me->memberships(), true);
    $updateAvailable = $isAdmin ? app(\App\Services\MarioUpdates::class)->available() : null;
    // Each area has one menu of its own, under its title: this one only says which area it is.
    $destination = request()->routeIs('connections.*') && (request()->route('connection') instanceof \App\Models\Connection ? ! request()->route('connection')->isServer() : \App\Support\Providers::kind((string) (old('provider') ?? request()->query('provider', 'mariadb'))) !== 'database');
    $activeTasks = $manages ? \App\Models\Task::query()->active()->visibleTo($me)->count() : 0;
    $paletteItems = [
        ['label' => 'Dashboard', 'kind' => 'Page', 'url' => route('dashboard')],
        ['label' => 'Databases', 'kind' => 'Page', 'url' => route('databases.index')],
        ['label' => 'Database users', 'kind' => 'Page', 'url' => route('db-users.index'), 'show' => $manages],
        ['label' => 'Backup destinations · S3 and SFTP', 'kind' => 'Page', 'url' => route('backups.destinations'), 'show' => $isAdmin],
        ['label' => 'Backups', 'kind' => 'Page', 'url' => route('backups.index'), 'show' => $isAdmin],
        ['label' => 'Backup history', 'kind' => 'Page', 'url' => route('backups.history'), 'show' => $isAdmin],
        ['label' => 'Transfers', 'kind' => 'Page', 'url' => route('transfers.index'), 'show' => $isAdmin],
        ['label' => 'Mirrors', 'kind' => 'Page', 'url' => route('mirrors.index'), 'show' => $isAdmin],
        ['label' => 'Database servers · MariaDB and MySQL', 'kind' => 'Page', 'url' => route('transfers.servers'), 'show' => $isAdmin],
        ['label' => 'Monitor', 'kind' => 'Page', 'url' => route('monitor.index'), 'show' => $isAdmin],
        ['label' => 'Slow queries', 'kind' => 'Page', 'url' => route('monitor.slow'), 'show' => $isAdmin],
        ['label' => 'Live connections', 'kind' => 'Page', 'url' => route('monitor.live'), 'show' => $isAdmin],
        ['label' => 'Security problems', 'kind' => 'Page', 'url' => route('monitor.problems', ['group' => 'security']), 'show' => $isAdmin],
        ['label' => 'Error log', 'kind' => 'Page', 'url' => route('monitor.log'), 'show' => $isAdmin],
        ['label' => 'Refused sign-ins', 'kind' => 'Page', 'url' => route('monitor.sign-ins'), 'show' => $isAdmin],
        ['label' => 'Performance of MariaDB', 'kind' => 'Page', 'url' => route('monitor.performance'), 'show' => $isAdmin],
        ['label' => 'Limits and alerts of the server', 'kind' => 'Page', 'url' => route('monitor.settings'), 'show' => $isAdmin],
        ['label' => 'Activity', 'kind' => 'Page', 'url' => route('tasks.index')],
        ['label' => 'Settings', 'kind' => 'Page', 'url' => route('settings.show')],
        ['label' => 'Users of the panel', 'kind' => 'Page', 'url' => route('users.index'), 'show' => $isAdmin],
        ['label' => 'Audit log', 'kind' => 'Page', 'url' => route('audit.index'), 'show' => $isAdmin],
        ['label' => 'Updates', 'kind' => 'Page', 'url' => route('updates.show'), 'show' => $isAdmin],
        ['label' => 'Notifications', 'kind' => 'Page', 'url' => route('notifications.index')],
        ['label' => 'API docs', 'kind' => 'Page', 'url' => route('api.docs')],
        ['label' => 'Create a database', 'kind' => 'Action', 'url' => route('databases.create'), 'show' => $isAdmin],
        ['label' => 'Import or export a database', 'kind' => 'Action', 'url' => route('transfers.create'), 'show' => $isAdmin],
        ['label' => 'Create a mirror', 'kind' => 'Action', 'url' => route('mirrors.create'), 'show' => $isAdmin],
        ['label' => 'Switch between light and dark', 'kind' => 'Action', 'action' => 'theme'],
    ];
    $paletteItems = array_map(fn (array $item): array => array_diff_key($item, ['show' => 1]), array_filter($paletteItems, fn (array $item): bool => $item['show'] ?? true));
    foreach ($me->visibleDatabases()->orderBy('name')->limit(2000)->pluck('name') as $name) {
        $paletteItems[] = ['label' => $name, 'kind' => 'Database', 'url' => route('databases.show', $name)];
    }
    $paletteItems = array_values($paletteItems);
@endphp
<div class="app" id="app">
    <header class="bar">
        <div class="bar-inner">
            <button type="button" class="icon-btn bar-menu" data-nav-toggle aria-label="Menu" aria-controls="nav" aria-expanded="false">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>
            <a href="{{ route('dashboard') }}" class="brand" aria-label="{{ config('app.name') }}">
                <span class="brand-mark">@include('partials.mark')</span>
                <span>Mario</span>
            </a>

            <nav class="nav" id="nav" aria-label="Main">
                <a href="{{ route('dashboard') }}" @class(['nav-link', 'is-active' => request()->routeIs('dashboard')])>Dashboard</a>
                <a href="{{ route('databases.index') }}" @class(['nav-link', 'is-active' => request()->routeIs('databases.*', 'tables.*', 'rows.*', 'sql.*', 'anonymization.*', 'monitor.database', 'recordings.*')])>Databases</a>
                @if ($manages)
                <a href="{{ route('db-users.index') }}" @class(['nav-link', 'is-active' => request()->routeIs('db-users.*')])>Database users</a>
                @endif
                @if ($isAdmin)
                <a href="{{ route('backups.index') }}" @class(['nav-link', 'is-active' => request()->routeIs('backups.*') || $destination])>Backups</a>
                <a href="{{ route('transfers.index') }}" @class(['nav-link', 'is-active' => request()->routeIs('transfers.*', 'connections.*', 'mirrors.*') && ! $destination])>Transfers</a>
                @endif
                @if ($isAdmin)
                <a href="{{ route('monitor.index') }}" @class(['nav-link', 'is-active' => request()->routeIs('monitor.*') && ! request()->routeIs('monitor.database')])>Monitor</a>
                @endif
                @if ($manages)
                <a href="{{ route('tasks.index') }}" @class(['nav-link', 'is-active' => request()->routeIs('tasks.*')])>
                    Activity
                    <span class="nav-count" data-tasks-count title="Running or waiting" @if ($activeTasks === 0) hidden @endif>{{ $activeTasks }}</span>
                </a>
                @endif
            </nav>

            <div class="bar-tools">
                <button type="button" class="jump" data-palette-open aria-label="Jump to a page or a database">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <span>Jump to…</span>
                    <kbd>Ctrl K</kbd>
                </button>
                @if ($isAdmin)
                <a href="{{ route('updates.show') }}" @class(['icon-btn', 'is-active' => request()->routeIs('updates.*')]) title="{{ $updateAvailable ? 'Updates — '.$updateAvailable.' is available' : 'Updates' }}" aria-label="Updates">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="16 12 12 8 8 12"/><line x1="12" y1="16" x2="12" y2="8"/></svg>
                    @if ($updateAvailable)
                        <span class="nav-dot"></span>
                    @endif
                </a>
                @endif
                @php $unreadNotifications = auth()->user()->unreadNotifications()->count(); @endphp
                <a href="{{ route('notifications.index') }}" @class(['icon-btn', 'is-active' => request()->routeIs('notifications.*')]) style="position:relative" title="{{ $unreadNotifications > 0 ? $unreadNotifications.' unread notifications' : 'Notifications' }}" aria-label="Notifications{{ $unreadNotifications > 0 ? ', '.$unreadNotifications.' unread' : '' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                    @if ($unreadNotifications > 0)
                        <span class="nav-count-badge">{{ $unreadNotifications > 9 ? '9+' : $unreadNotifications }}</span>
                    @endif
                </a>
                <button type="button" class="icon-btn" data-theme-toggle title="Switch between light and dark" aria-label="Switch between light and dark">
                    <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
                </button>
                <details class="menu">
                    <summary class="avatar" aria-label="Account" title="{{ auth()->user()->email }}">{{ substr(auth()->user()->email, 0, 1) }}</summary>
                    <div class="menu-panel">
                        <div class="menu-label">{{ auth()->user()->email }}</div>
                        <a href="{{ route('settings.show') }}" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/></svg> Settings</a>
                        @if ($isAdmin)
                        <a href="{{ route('audit.index') }}" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 12h-5M15 8h-5M19 17V5a2 2 0 0 0-2-2H4"/><path d="M8 21h12a2 2 0 0 0 2-2v-1a1 1 0 0 0-1-1H11a1 1 0 0 0-1 1v1a2 2 0 1 1-4 0V5a2 2 0 1 0-4 0v2a1 1 0 0 0 1 1h3"/></svg> Audit log</a>
                        @endif
                        @if ($isAdmin)
                        <a href="{{ route('updates.show') }}" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="16 12 12 8 8 12"/><line x1="12" y1="16" x2="12" y2="8"/></svg> Updates</a>
                        @endif
                        <a href="{{ route('api.docs') }}" class="menu-item" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg> API docs</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="menu-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg> Log out</button>
                        </form>
                    </div>
                </details>
            </div>
        </div>
    </header>

    <main class="wrap">
        <nav class="crumbs" aria-label="Breadcrumb">
            @hasSection('crumbs')
                @yield('crumbs')
            @endif
        </nav>

        @hasSection('flash')
            @yield('flash')
        @else
            @include('partials.flash')
        @endif

        @yield('content')

        <footer class="app-foot">
            <a href="https://mario.web.ap.it" target="_blank" rel="noopener" class="version-link">Mario {{ app(\App\Services\MarioUpdates::class)->version() }}</a>
            <span aria-hidden="true">·</span>
            <a href="https://mario.web.ap.it/docs/" target="_blank" rel="noopener">Docs</a>
        </footer>
    </main>

    <div class="scrim" id="nav-scrim" hidden></div>
</div>

<dialog id="confirm-dialog" aria-labelledby="confirm-title">
    <div class="dialog-body">
        <h2 class="dialog-title" id="confirm-title" data-confirm-title>Confirm</h2>
        <p data-confirm-message></p>
    </div>
    <div class="dialog-actions">
        <button type="button" class="btn" data-dialog-close>Cancel</button>
        <button type="button" class="btn btn-primary" data-confirm-ok>Confirm</button>
    </div>
</dialog>

<dialog class="palette" id="palette" aria-label="Jump to">
    <input type="text" class="palette-input" placeholder="Jump to a page or a database…" aria-label="Search pages and databases" autocomplete="off" spellcheck="false">
    <ul class="palette-list" role="listbox"></ul>
    <div class="palette-foot"><span><kbd>↑</kbd> <kbd>↓</kbd> to move</span><span><kbd>Enter</kbd> to open</span><span><kbd>Esc</kbd> to close</span></div>
</dialog>
<script type="application/json" id="palette-data">@json($paletteItems)</script>

<div class="toasts" id="toasts" aria-live="polite"></div>
@else
{{-- The door: the form on one side, an abstract composition in Mario's colours on the other (from 1024px) — the sign-in of every product of the family looks like this. --}}
<div class="door">
    <div class="door-pane">
        <span class="brand">
            <span class="brand-mark">@include('partials.mark')</span>
            <span>Mario</span>
        </span>
        <main class="door-main">
            <div class="auth-main">
                @yield('content')
            </div>
        </main>
        <p class="auth-foot"><a href="https://mario.web.ap.it" target="_blank" rel="noopener" class="version-link">Mario {{ app(\App\Services\MarioUpdates::class)->version() }}</a> · Your databases. Your rules.</p>
    </div>
    @include('partials.door')
</div>
@endauth

<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
<script src="{{ asset('js/data.js') }}?v={{ filemtime(public_path('js/data.js')) }}" defer></script>
<script src="{{ asset('js/passkeys.js') }}?v={{ filemtime(public_path('js/passkeys.js')) }}" defer></script>
@stack('scripts')
</body>
</html>

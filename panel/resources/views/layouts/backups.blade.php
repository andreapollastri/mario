@extends('layouts.app')

{{-- The pages of Backups, for admins. Needs $section. --}}
@section('title', 'Backups — '.config('app.name'))

@section('crumbs')<span>Backups</span>@endsection

@section('content')
<div class="page-head">
    <div><h1 class="page-title">Backups</h1><p class="page-sub">@yield('sub')</p></div>
    @hasSection('actions')<div class="page-actions">@yield('actions')</div>@endif
</div>
<nav class="subtabs" aria-label="Backups">
    @foreach (['overview' => ['backups.index', 'Databases'], 'history' => ['backups.history', 'History'], 'destinations' => ['backups.destinations', 'Destinations']] as $key => [$to, $label])
        <a href="{{ route($to) }}" @class(['subtab', 'is-active' => $section === $key]) @if ($section === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@yield('backups')
@endsection

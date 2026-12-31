@extends('layouts.app')

{{-- The pages of Transfers, for admins. Needs $section. --}}
@section('title', 'Transfers — '.config('app.name'))

@section('crumbs')<span>Transfers</span>@endsection

@section('content')
<div class="page-head">
    <div><h1 class="page-title">Transfers</h1><p class="page-sub">@yield('sub')</p></div>
    @hasSection('actions')<div class="page-actions">@yield('actions')</div>@endif
</div>
<nav class="subtabs" aria-label="Transfers">
    @foreach (['transfers' => ['transfers.index', 'Import and export'], 'mirrors' => ['mirrors.index', 'Mirrors'], 'servers' => ['transfers.servers', 'Servers']] as $key => [$to, $label])
        <a href="{{ route($to) }}" @class(['subtab', 'is-active' => $section === $key]) @if ($section === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@yield('transfers')
@endsection

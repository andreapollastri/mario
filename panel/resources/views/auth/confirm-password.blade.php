@extends('layouts.app')

@section('title', 'Confirm password — '.config('app.name'))

{{-- Shown inside the panel (the user is signed in): the form below reports its own errors. --}}
@section('flash')<!-- -->@endsection

@section('content')
<div class="auth-card">
    <div class="brand">
        @include('partials.mark')
        {{ config('app.name') }}
    </div>
    <h1>Confirm it is you</h1>
    <p class="subtitle">This area asks again who you are: your password, a passkey, or the provider you signed in with.</p>

    @if ($errors->any())
        <div class="errors">{{ $errors->first() }}</div>
    @endif

    @if ($provider)
        <a class="btn btn-block" href="{{ route('sso.redirect', $provider['provider']) }}" style="margin-bottom:0.5rem;">Confirm with {{ $provider['name'] }}</a>
    @endif
    @if ($passkeys)
        <div data-passkey-only hidden style="margin-bottom:1rem;">
            <button type="button" class="btn btn-block" data-passkey-verify data-options="{{ url('/passkeys/confirm/options') }}" data-submit="{{ url('/passkeys/confirm') }}" data-error="#passkey-error">Confirm with a passkey</button>
            <p class="errors" id="passkey-error" hidden></p>
        </div>
    @endif

    <form method="POST" action="{{ route('password.confirm.store') }}">
        @csrf
        <div class="form-group">
            <label for="password">Password</label>
            <input id="password" type="password" name="password" required autocomplete="current-password" autofocus>
        </div>
        <button type="submit" class="btn btn-primary">Confirm</button>
    </form>
</div>
@endsection

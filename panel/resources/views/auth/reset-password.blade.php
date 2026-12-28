@extends('layouts.app')

@section('title', 'New password — '.config('app.name'))

@section('content')
<div class="auth-card">
    <div class="brand">
        @include('partials.mark')
        {{ config('app.name') }}
    </div>
    <h1>Set a new password</h1>
    <p class="subtitle">Choose a strong password for your account.</p>

    @if ($errors->any())
        <div class="errors">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <div class="form-group">
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email', $request->email) }}" required autocomplete="username">
        </div>
        <div class="form-group">
            <label for="password">New password</label>
            <input id="password" type="password" name="password" required autocomplete="new-password">
        </div>
        <div class="form-group">
            <label for="password_confirmation">Confirm password</label>
            <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
        </div>
        <button type="submit" class="btn btn-primary">Update password</button>
    </form>
</div>
@endsection

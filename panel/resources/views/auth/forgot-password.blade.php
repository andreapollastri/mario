@extends('layouts.app')

@section('title', 'Forgot password — '.config('app.name'))

@section('content')
<div class="auth-card">
    <div class="brand">
        @include('partials.mark')
        {{ config('app.name') }}
    </div>
    <h1>Reset password</h1>
    <p class="subtitle">We will email a reset link if the account exists.</p>

    @if (session('status'))
        <div class="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="errors">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <div class="form-group">
            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
        </div>
        <button type="submit" class="btn btn-primary">Send reset link</button>
    </form>
    <div class="auth-footer">
        <a href="{{ route('login') }}">Back to sign in</a>
    </div>
</div>
@endsection

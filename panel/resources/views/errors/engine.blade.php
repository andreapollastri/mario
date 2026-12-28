@extends('layouts.app')

@section('title', 'MariaDB — '.config('app.name'))

@section('content')
<div class="card"><div class="empty">
    <h3>MariaDB said no</h3>
    <p>{{ $message }}</p>
    <a href="{{ url()->current() }}" class="btn">Try again</a>
</div></div>
@endsection

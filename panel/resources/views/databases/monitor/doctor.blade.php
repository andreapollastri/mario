@extends('layouts.database-monitor')

@section('monitor')
<form method="POST" action="{{ route('databases.doctor', $database) }}" class="card">
    @csrf
    <h2>An application cannot connect</h2>
    <p class="card-sub">Mario makes the same checks MariaDB does, and says which one fails.</p>
    <div class="form-grid">
        <div class="field"><label for="user">Database user</label><input type="text" id="user" name="user" value="{{ old('user', $input['user']) }}" list="known-users" class="input-mono" required maxlength="128" autocomplete="off"><datalist id="known-users">@foreach ($users as $name)<option value="{{ $name }}">@endforeach</datalist>@error('user')<p class="field-error">{{ $message }}</p>@enderror</div>
        <div class="field"><label for="address">It comes from</label><input type="text" id="address" name="address" value="{{ old('address', $input['address']) }}" class="input-mono" placeholder="203.0.113.7" required autocomplete="off"><p class="field-hint">The public address of the server of the application. You are at {{ $here }}.</p>@error('address')<p class="field-error">{{ $message }}</p>@enderror</div>
        <div class="field"><label for="password">Password <span class="muted text-sm">— to check it too</span></label><input type="password" id="password" name="password" class="input-mono" maxlength="255" autocomplete="off"></div>
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Find out why</button></div>
</form>

@if ($result !== null)
<section class="card">
    <div class="card-head"><h2>{{ $result['summary'] }}</h2><span @class(['badge', 'badge-ok' => $result['ok'], 'badge-danger' => ! $result['ok']])>{{ $result['ok'] ? 'no obstacles' : 'refused' }}</span></div>
    <ul class="checks">
        @foreach ($result['checks'] as $check)
        <li class="is-{{ $check['status'] }}"><strong>{{ $check['title'] }}</strong>@if ($check['detail'])<span>{{ $check['detail'] }}</span>@endif</li>
        @endforeach
    </ul>
</section>
@endif
@endsection

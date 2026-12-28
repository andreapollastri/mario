{{-- The password of a database user that was just made or changed, shown once. Needs session "new_db_user"; $host, $port and optionally $database. --}}
@php($newUser = session('new_db_user'))
@if ($newUser)
<section class="card card-highlight">
    <h2>{{ $newUser['name'] }}</h2>
    <p class="card-sub">Copy the password now: Mario does not keep it, and never shows it again.</p>
    <div class="copy-fields">
        @foreach (['Host' => $host, 'Port' => $port, 'Database' => $database->name ?? null, 'User' => $newUser['name'], 'Password' => $newUser['password']] as $label => $value)
            @continue($value === null)
            <div class="copy-field">
                <span class="copy-label">{{ $label }}</span>
                <code id="new-user-{{ $loop->index }}">{{ $value }}</code>
                <button type="button" class="btn btn-sm" data-copy-from="#new-user-{{ $loop->index }}">Copy</button>
            </div>
        @endforeach
    </div>
</section>
@endif

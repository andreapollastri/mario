@extends('layouts.settings')

@section('title', match ($section) { 'security' => 'Sign-in and security', 'tokens' => 'API tokens', default => 'Profile and password' }.' — '.config('app.name'))

@section('crumbs')
    <a href="{{ route('settings.show') }}">Settings</a>
    <span class="sep">/</span>
    <span>{{ match ($section) { 'security' => 'Sign-in and security', 'tokens' => 'API tokens', default => 'Profile and password' } }}</span>
@endsection

{{-- Fortify reports two-factor changes as codes: say them in words. --}}
@section('flash')
    @if ($flashStatus = session('status'))
        <div class="flash flash-ok" role="status"><span>{{ match ($flashStatus) {
            'recovery-codes-generated' => 'Recovery codes have been regenerated. Save the new codes — the old ones no longer work.',
            'two-factor-authentication-disabled' => 'Two-factor authentication has been disabled.',
            'two-factor-authentication-enabled' => 'Two-factor authentication setup started. Confirm with your app to finish.',
            'two-factor-authentication-confirmed' => 'Two-factor authentication is now enabled.',
            'passkey-registered' => 'Passkey added.',
            'passkey-deleted' => 'Passkey removed.',
            'profile-information-updated' => 'Account saved.',
            'password-updated' => 'Password changed.',
            default => $flashStatus,
        } }}</span></div>
    @endif
    @if ($errors->any())
        <div class="flash flash-err" role="alert"><span>{{ $errors->first() }}</span></div>
    @endif
@endsection

@section('settings')
@php($user = auth()->user())

@if ($section === 'account')
<div class="page-head">
    <div>
        <h1 class="page-title">Profile and password</h1>
        <p class="page-sub">Your name, the email you sign in with, and your password.</p>
    </div>
</div>

@php($profileErrors = $errors->getBag('updateProfileInformation'))
@php($passwordErrors = $errors->getBag('updatePassword'))
<div class="card" id="account">
    <h2>Profile and password</h2>
    <p class="card-sub">You sign in with your email and password. Forgot the password and cannot get in? From the server: <code class="text-xs">sudo -u www-data php /opt/mario/panel/artisan mario:admin EMAIL PASSWORD</code>.</p>
    <div class="account-forms">
        <form method="POST" action="{{ route('user-profile-information.update') }}">
            @csrf
            @method('PUT')
            <h3>Name and email</h3>
            <div class="form-group">
                <label for="account-name">Name</label>
                <input type="text" name="name" id="account-name" value="{{ $profileErrors->any() ? old('name') : $user->name }}" maxlength="255" required autocomplete="name">
                @if ($profileErrors->has('name')) <p class="field-error">{{ $profileErrors->first('name') }}</p> @endif
            </div>
            <div class="form-group">
                <label for="account-email">Email <span class="muted text-sm">— you sign in with it</span></label>
                <input type="email" name="email" id="account-email" value="{{ $profileErrors->any() ? old('email') : $user->email }}" maxlength="255" required autocomplete="username" data-account-email data-current="{{ $user->email }}">
                @if ($profileErrors->has('email')) <p class="field-error">{{ $profileErrors->first('email') }}</p> @endif
            </div>
            <div class="form-group" data-account-email-password @unless ($profileErrors->has('current_password')) hidden @endunless>
                <label for="account-email-password">Current password <span class="muted text-sm">— to change the email</span></label>
                <input type="password" name="current_password" id="account-email-password" autocomplete="current-password">
                @if ($profileErrors->has('current_password')) <p class="field-error">{{ $profileErrors->first('current_password') }}</p> @endif
            </div>
            <button type="submit" class="btn btn-primary">Save</button>
        </form>

        <form method="POST" action="{{ route('user-password.update') }}">
            @csrf
            @method('PUT')
            <h3>Password</h3>
            <input type="email" name="email" value="{{ $user->email }}" autocomplete="username" hidden>
            <div class="form-group">
                <label for="password-current">Current password</label>
                <input type="password" name="current_password" id="password-current" required autocomplete="current-password">
                @if ($passwordErrors->has('current_password')) <p class="field-error">{{ $passwordErrors->first('current_password') }}</p> @endif
            </div>
            <div class="form-group">
                <label for="password-new">New password</label>
                <input type="password" name="password" id="password-new" required autocomplete="new-password">
                @if ($passwordErrors->has('password')) <p class="field-error">{{ $passwordErrors->first('password') }}</p> @endif
            </div>
            <div class="form-group">
                <label for="password-confirm">New password, again</label>
                <input type="password" name="password_confirmation" id="password-confirm" required autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primary">Change password</button>
        </form>
    </div>
</div>

@elseif ($section === 'security')
<div class="page-head">
    <div>
        <h1 class="page-title">Sign-in and security</h1>
        <p class="page-sub">The second factor after the password — an authenticator app, a passkey or a code by email — and the accounts of your organisation that sign you in.</p>
    </div>
</div>

<div class="card">
    <h2>Two-factor authentication</h2>

    @if ($user->hasEnabledTwoFactorAuthentication())
        <p class="tfa-state"><span class="badge badge-success">Enabled</span> <span class="muted">Sign-ins require a code from your authenticator app.</span></p>
        <form method="POST" action="{{ url('/user/two-factor-authentication') }}" class="mt-2" data-confirm="Sign-ins will no longer ask for a code from your authenticator app, and your recovery codes stop working." data-confirm-title="Disable two-factor authentication?" data-confirm-label="Disable 2FA">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger">Disable 2FA</button>
        </form>

        @if ($recoveryCodes !== null)
            <div class="recovery-codes-block" style="margin-top:1.25rem;">
                <h3 class="recovery-codes-heading">New recovery codes</h3>
                <p class="muted text-sm" style="margin-bottom:0.75rem;">Each code works once if you lose access to your authenticator. Save them now — they will not be shown again on this page.</p>
                @if (count($recoveryCodes) > 0)
                    <div class="recovery-codes-grid" id="recovery-codes-grid" role="list" aria-label="Two-factor recovery codes">
                        @foreach ($recoveryCodes as $code)
                            <div class="recovery-code-cell" role="listitem"><code>{{ $code }}</code></div>
                        @endforeach
                    </div>
                    <div class="recovery-codes-actions">
                        <button type="button" class="btn btn-sm" data-copy-from="#recovery-codes-plain">Copy all</button>
                        <form method="POST" action="{{ url('/user/two-factor-recovery-codes') }}" style="margin:0; display:inline;" data-confirm="Regenerate all recovery codes? The current codes will stop working immediately.">
                            @csrf
                            <button type="submit" class="btn btn-sm">Regenerate codes</button>
                        </form>
                    </div>
                    <pre id="recovery-codes-plain" class="recovery-codes-plain">{{ implode("\n", $recoveryCodes) }}</pre>
                @else
                    <p class="muted text-sm">No recovery codes left. Generate a new set.</p>
                    <form method="POST" action="{{ url('/user/two-factor-recovery-codes') }}" style="margin:0;" data-confirm="Generate new recovery codes?">
                        @csrf
                        <button type="submit" class="btn btn-sm">Generate recovery codes</button>
                    </form>
                @endif
            </div>
        @else
            <div style="margin-top:1.25rem;">
                <p class="muted text-sm" style="margin-bottom:0.75rem;">Recovery codes are not displayed here after setup. Regenerate to get a new set (you will see them once after each regeneration).</p>
                @if ($recoveryCodesExhausted)
                    <form method="POST" action="{{ url('/user/two-factor-recovery-codes') }}" style="margin:0;" data-confirm="Generate new recovery codes?">
                        @csrf
                        <button type="submit" class="btn btn-sm">Generate recovery codes</button>
                    </form>
                @else
                    <form method="POST" action="{{ url('/user/two-factor-recovery-codes') }}" style="margin:0;" data-confirm="Regenerate all recovery codes? The current codes will stop working immediately.">
                        @csrf
                        <button type="submit" class="btn btn-sm">Regenerate recovery codes</button>
                    </form>
                @endif
            </div>
        @endif

    @elseif ($user->two_factor_secret)
        <p class="muted">Scan the QR code with your authenticator app, then enter the code to confirm.</p>
        <div class="qr-frame mb-1" role="img" aria-label="Two-factor authentication QR code">
            {!! $user->twoFactorQrCodeSvg() !!}
        </div>

        @if ($twoFactorManualSecret)
            <p class="muted text-sm" style="margin-top:0.75rem;">If you cannot scan the code, add an account manually in your app (time-based / TOTP) and use this secret:</p>
            <pre class="raw" style="word-break:break-all; margin-bottom:0.75rem;">{{ implode(' ', str_split($twoFactorManualSecret, 4)) }}</pre>
        @endif

        <form method="POST" action="{{ url('/user/confirmed-two-factor-authentication') }}" class="mt-2">
            @csrf
            <div class="form-group">
                <label for="code">Authentication code</label>
                <input id="code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required>
            </div>
            <button type="submit" class="btn btn-primary">Confirm and enable</button>
        </form>
        <form method="POST" action="{{ url('/user/two-factor-authentication') }}" class="mt-1" data-confirm="Cancel two-factor setup? You can start again later.">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-ghost">Cancel setup</button>
        </form>

    @else
        <p class="tfa-state"><span class="badge badge-muted">Disabled</span> <span class="muted">Protect your account with time-based one-time passwords (TOTP).</span></p>
        <form method="POST" action="{{ url('/user/two-factor-authentication') }}" class="mt-2">
            @csrf
            <button type="submit" class="btn btn-primary">Enable 2FA</button>
        </form>
    @endif
</div>

<div class="card">
    <h2>Passkeys and security keys</h2>
    <p class="card-sub">Sign in with your fingerprint, your face or a security key instead of the password, and use them as the second factor after it. A passkey cannot be phished.</p>

    @if ($passkeys->isNotEmpty())
        <ul class="list-plain" style="margin-bottom:1rem;">
            @foreach ($passkeys as $passkey)
                <li>
                    <div>
                        <strong>{{ $passkey->name }}</strong>
                        <div class="muted text-sm">{{ $passkey->last_used_at ? 'Last used '.$passkey->last_used_at->diffForHumans() : 'Never used yet' }}</div>
                    </div>
                    <form method="POST" action="{{ url('/user/passkeys/'.$passkey->id) }}" data-confirm="Remove “{{ $passkey->name }}”? It will no longer sign you in." style="margin:0;">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif

    <form class="form-row" data-passkey-only hidden data-passkey-register data-options="{{ url('/user/passkeys/options') }}" data-submit="{{ url('/user/passkeys') }}" data-error="#passkey-register-error">
        <input type="text" name="name" placeholder="Name (e.g. MacBook, YubiKey)" maxlength="255">
        <button type="submit" class="btn btn-primary">Add a passkey</button>
    </form>
    <p class="errors" id="passkey-register-error" hidden></p>
    <p class="muted text-sm" data-passkey-unsupported hidden>This browser cannot create passkeys.</p>
</div>

<div class="card">
    <h2>Codes by email</h2>
    <p class="card-sub">A 6-digit code sent to {{ $user->email }} after the password: the second factor for when the authenticator app is not at hand.</p>

    @if ($emailCodes['enabled'])
        <p class="tfa-state"><span class="badge badge-success">Enabled</span></p>
        <form method="POST" action="{{ route('settings.email-codes.disable') }}" class="mt-2" data-confirm="Turn off codes by email?">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger">Turn off</button>
        </form>
    @elseif ($emailCodes['pending'])
        <form method="POST" action="{{ route('settings.email-codes.enable') }}" class="form-row">
            @csrf
            @method('PUT')
            <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="12" placeholder="Code from the email" required>
            <button type="submit" class="btn btn-primary">Turn on</button>
        </form>
    @else
        <form method="POST" action="{{ route('settings.email-codes.send') }}">
            @csrf
            <button type="submit" class="btn">Send me a code to turn them on</button>
        </form>
    @endif
</div>

@if (count($identities) > 0)
<div class="card">
    <h2>Single sign-on</h2>
    <p class="card-sub">The accounts of your organisation that sign you in to {{ config('app.name') }}.</p>
    <ul class="list-plain">
        @foreach ($identities as $identity)
            <li>
                <div>
                    <strong>{{ $identity['provider'] }}</strong>
                    <div class="muted text-sm">{{ $identity['email'] ?? '—' }}{{ $identity['last_login_at'] ? ' · last sign-in '.$identity['last_login_at']->diffForHumans() : '' }}</div>
                </div>
                <form method="POST" action="{{ route('settings.identities.destroy', $identity['id']) }}" data-confirm="Untie {{ $identity['provider'] }}?" style="margin:0;">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm">Untie</button>
                </form>
            </li>
        @endforeach
    </ul>
</div>
@endif

@else
<div class="page-head">
    <div>
        <h1 class="page-title">API tokens</h1>
        <p class="page-sub">A token acts as you, within the limits you give it. The <a target="_blank" rel="noopener" href="{{ route('api.docs') }}">API docs</a> list what it can do. Revoke a token as soon as it may have leaked.</p>
    </div>
</div>

@if (session('sanctum_token_plain'))
<div class="card card-highlight">
    <h2>New API token</h2>
    <p class="card-sub">Copy this token now — it will not be shown again. Use it as <code class="text-xs">Authorization: Bearer …</code></p>
    <div class="copy-fields">
        <div class="copy-field">
            <span class="copy-label">Token</span>
            <code id="new-api-token">{{ session('sanctum_token_plain') }}</code>
            <button type="button" class="btn btn-sm" data-copy-from="#new-api-token">Copy</button>
        </div>
    </div>
</div>
@endif

<form method="POST" action="{{ route('settings.tokens.store') }}" class="card">
    @csrf
    <h2>New API token</h2>
    <p class="card-sub">A token does through the <a href="{{ route('api.docs') }}">API</a> what you can do here, and no more. Limit it to what its script needs.</p>
    <div class="form-grid">
        <div class="field">
            <label for="token-name">Name</label>
            <input type="text" id="token-name" name="name" value="{{ old('name') }}" placeholder="Deploy script" required maxlength="255">
        </div>
        <div class="field">
            <label for="token-days">Expires</label>
            <select id="token-days" name="expires_in_days">
                @foreach (['' => 'Never', 7 => 'In a week', 30 => 'In 30 days', 90 => 'In 90 days', 365 => 'In a year'] as $value => $label)
                    <option value="{{ $value }}" @selected((string) old('expires_in_days', '') === (string) $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="field field-wide">
            <span class="field-label">What it can do</span>
            <fieldset class="seg">
                <label class="seg-option"><input type="radio" name="ability" value="read" @checked(old('ability', 'read') === 'read')><strong>Read only</strong><span>Looks at everything you see. Changes nothing, SQL included.</span></label>
                <label class="seg-option"><input type="radio" name="ability" value="write" @checked(old('ability') === 'write')><strong>Read and write</strong><span>Everything you can do yourself.</span></label>
            </fieldset>
        </div>
        <div class="field">
            <label for="token-networks">Works only from <span class="muted text-sm">— empty: anywhere</span></label>
            <textarea id="token-networks" name="networks" class="input-mono" rows="3" placeholder="203.0.113.7&#10;198.51.100.0/24" spellcheck="false">{{ old('networks') }}</textarea>
            @error('networks') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <div class="field">
            <label for="token-rate">Requests a minute <span class="muted text-sm">— empty: {{ \App\Access\ApiTokens::DEFAULT_PER_MINUTE }}</span></label>
            <input type="number" id="token-rate" name="per_minute" value="{{ old('per_minute') }}" min="1" max="6000">
            @error('per_minute') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        @php($tokenDatabases = auth()->user()->visibleDatabases()->orderBy('name')->pluck('name'))
        @if ($tokenDatabases->isNotEmpty())
        <div class="field">
            <span class="field-label">Only these databases <span class="muted text-sm">— none picked: all of yours</span></span>
            <div class="pick">
                @foreach ($tokenDatabases as $name)
                    <label class="pick-option"><input type="checkbox" name="databases[]" value="{{ $name }}" @checked(in_array($name, (array) old('databases', []), true))><span>{{ $name }}</span></label>
                @endforeach
            </div>
        </div>
        @endif
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Create the token</button></div>
</form>

@if ($tokens->isNotEmpty())
<div class="card card-flush">
    <div class="card-head"><h2>Your tokens <span class="count">{{ $tokens->count() }}</span></h2></div>
    <div class="table-wrap">
    <table>
        <thead>
            <tr>
                <th>Name</th>
                <th>Limits</th>
                <th>Last used</th>
                <th>Expires</th>
                <th class="col-actions"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody>
        @foreach ($tokens as $t)
            <tr>
                <td><span class="cell-main">{{ $t->name }}</span><span class="cell-sub">{{ $t->created_at->timezone(config('app.timezone'))->format('M j, Y') }}</span></td>
                <td class="text-sm">
                    <span @class(['badge', 'badge-muted' => ! $t->writes()])>{{ $t->writes() ? 'read and write' : 'read only' }}</span>
                    <span class="cell-sub">{{ $t->databases ? implode(', ', $t->databases) : 'all your databases' }} · {{ $t->networks ? implode(', ', $t->networks) : 'from anywhere' }}{{ $t->per_minute ? ' · '.$t->per_minute.' a minute' : '' }}</span>
                </td>
                <td class="muted text-sm">{{ $t->last_used_at ? $t->last_used_at->diffForHumans() : 'never' }}@if ($t->last_used_ip)<span class="cell-sub">{{ $t->last_used_ip }}</span>@endif</td>
                <td class="muted text-sm">{{ $t->expires_at ? ($t->expires_at->isPast() ? 'expired' : $t->expires_at->diffForHumans()) : 'never' }}</td>
                <td class="col-actions">
                    <form method="POST" action="{{ route('settings.tokens.destroy', $t->id) }}" data-confirm="What uses {{ $t->name }} stops working." data-confirm-title="Revoke this token?" class="inline-form">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-sm">Revoke</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>
</div>
@else
<div class="card">
    <div class="empty">
        <p>No API tokens yet. Create one to call the panel's API from scripts or CI.</p>
    </div>
</div>
@endif
@endif
@endsection

@push('scripts')
<script>
// Changing the email you sign in with asks for the password: show that field only then.
(function () {
    var email = document.querySelector('[data-account-email]');
    var box = document.querySelector('[data-account-email-password]');
    if (!email || !box) return;
    email.addEventListener('input', function () {
        if (email.value.trim().toLowerCase() !== email.getAttribute('data-current').toLowerCase()) box.hidden = false;
    });
})();
</script>
@endpush

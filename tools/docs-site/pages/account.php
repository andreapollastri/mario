<?php

return [
    'path' => '/docs/account/',
    'title' => 'Sign-in and 2FA',
    'description' => 'Sign in to the Mario panel with a passkey, single sign-on or a password and a second factor: authenticator app, security key or code by email; recovery codes and password resets.',
    'lead' => 'A passkey, the account of your organisation, or an email and a password followed by a second factor.',
    'og' => ['title' => 'A key, not {a password}', 'kicker' => 'Docs · People'],
    'body' => function () { ?>

<h2 id="sign-in">Sign in</h2>
<?= shot('login', 'The sign-in page: a passkey, single sign-on, or email and password') ?>
<p>Five attempts a minute for one email from one address, then it waits. <em>Forgot password?</em> sends a link, once <a href="/docs/email/">email</a> is set up; otherwise <code>sudo mario admin you@example.com</code> on the server sets a new one.</p>

<h2 id="two-factor">Second factor</h2>
<p>In <em>Settings → Sign-in and security</em>, one or more:</p>
<?= shot('security', 'Settings, Security: the authenticator app, passkeys and security keys, and codes by email') ?>
<?= table(['Second factor', 'How it works'], [
    ['Authenticator app', 'Scan the QR code, confirm with a code, and save the <strong>recovery codes</strong>: each works once if you lose the phone.'],
    ['Passkey or security key', 'A fingerprint, a face, a YubiKey. It signs in <strong>without the password</strong>, or confirms the step after it.'],
    ['Code by email', 'Six digits, for ten minutes, in this browser only. Needs <a href="/docs/email/">email</a>.'],
]) ?>
<p>A passkey belongs to the domain it was added on: when the panel <a href="/docs/domains/">moves to another one</a>, passkeys are removed and people add theirs again.</p>
<?= callout('<p>Whoever signs in as an admin can read every database and delete it. Give every account a second factor.</p>', 'warn') ?>

<h2 id="confirm">Asked again</h2>
<p>Before what cannot be undone, or opens a door — deleting a database, restoring over one, adding people, tokens, connections — the panel asks for your password or passkey again, unless it did a short time ago.</p>

<h2 id="you">Your account</h2>
<p>Name, email and password are in <em>Settings → Profile and password</em>; changing the last two asks for the current password. <a href="/docs/api/#tokens">API tokens</a> are in their own section.</p>
<?php },
];

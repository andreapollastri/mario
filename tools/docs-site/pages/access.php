<?php

return [
    'path' => '/docs/access/',
    'title' => 'Users and addresses',
    'description' => 'Who connects to a MariaDB database and from where: IP allowlists per database, database users with one scope per database, limits on connections and queries, TLS, passwords, locking.',
    'lead' => 'Two questions, answered database by database: where may a connection come from, and what may its user do.',
    'og' => ['title' => 'Who gets in, {and from where}', 'kicker' => 'Docs · Databases'],
    'body' => function () { ?>

<h2 id="addresses">Addresses</h2>
<?= shot('access', 'The Access tab: three choices — these addresses, only this server, anywhere — a list of addresses with notes, and the users of the database') ?>
<?= table(['It can be reached from', 'What it means'], [
    ['<strong>These addresses</strong>', 'A list: one address or network on each line, IPv4 or IPv6, with a note after <code>#</code>. Up to 100.'],
    ['<strong>Only this server</strong>', 'Applications that run on the same machine. The default.'],
    ['<strong>Anywhere</strong>', 'Only the passwords protect it. For addresses that keep changing; Mario reminds you that it is open.'],
]) ?>
<?= code(<<<'TXT'
203.0.113.24            # web server
203.0.113.25            # queue workers
198.51.100.0/24         # office
2001:db8:42::/48        # the VPN
TXT, 'ini', 'Addresses and networks') ?>
<p>A change works at once, for new connections. MariaDB checks the address before the password, and the <a href="/docs/firewall/">firewall</a> before that. Applications on the server itself always get in.</p>
<?= callout('<p>MariaDB filters IPv6 networks only on 16-bit boundaries — <code>/32</code>, <code>/48</code>, <code>/64</code>, <code>/80</code> — or by single address. Mario refuses the others instead of opening more than you wrote.</p>', 'note') ?>

<h2 id="scopes">What a user can do</h2>
<p>A database user has <strong>one scope on each database</strong>. The same user can write to one, read another, and not see the third.</p>
<?= table(['Scope', 'Allows', 'For'], [
    ['<strong>Read</strong>', '<code>SELECT</code>', 'Reports, dashboards, a second application'],
    ['<strong>Read and add</strong>', '<code>SELECT</code>, <code>INSERT</code>', 'Logs and events nobody rewrites'],
    ['<strong>Read and write</strong>', 'Rows, not tables: <code>SELECT</code>, <code>INSERT</code>, <code>UPDATE</code>, <code>DELETE</code>, routines', 'An application whose tables are managed by somebody else'],
    ['<strong>Full</strong>', 'Rows and tables', 'An application that runs its own migrations'],
]) ?>
<p>A user can also have one scope on <strong>every database, future ones included</strong>: for a backup tool, or a reporting server.</p>

<h2 id="users">Database users</h2>
<?= shot('db-user', 'The page of the user shop_app: its scope on each database, its limits, encryption, lock and password') ?>
<p>Create them from the <em>Access</em> tab of a database or from <em>Database users</em>. On the page of a user:</p>
<ul>
  <li><strong>Limits</strong>, enforced by MariaDB itself: connections at once, seconds a query can last, queries, changes and new connections in an hour. MariaDB counts them for each network the user comes from.</li>
  <li><strong>Encrypted connections only</strong> — on unless you turn it off, for connections from outside the server.</li>
  <li><strong>Locked</strong> — cannot sign in; everything else stays, for when a contract ends or a password may have leaked.</li>
  <li><strong>A new password</strong> — yours, or one of 28 characters made by Mario. Mario keeps only what MariaDB needs to check it, so nobody can read it afterwards. The old one stops working for new connections; you can close the open ones too.</li>
</ul>

<h2 id="managers">Who manages this</h2>
<p>Admins, and the <a href="/docs/users/#roles">managers</a> of a database for that database. Managers see and change only the users that work in their databases.</p>

<h2 id="doctor">An application cannot connect</h2>
<?= shot('doctor', 'Can’t connect? for shop_app from 192.0.2.55: MariaDB runs, it listens, the user exists, and the address is not in the list of shop') ?>
<p><em>Monitor → Can’t connect?</em> makes, for a user and an address, the checks MariaDB makes — is it running, is there room, does the user exist, is the address listed, is TLS needed, is the password right — and names the one that fails with what to do about it. If the address has been trying, it says since when and with which names.</p>

<h2 id="hand">Changes made by hand</h2>
<p>The panel is where accounts are decided. What somebody changes with <code>GRANT</code> on an account of Mario’s is put back at 04:40 every night, or with <code>sudo mario sync</code>. Accounts Mario did not make are left alone.</p>
<?php },
];

<?php

return [
    'path' => '/docs/security/',
    'title' => 'Security',
    'description' => 'The security model of a Mario server: layers around MariaDB, what the panel may run as root, where secrets are kept, uploaded dumps, and a checklist for the owner.',
    'lead' => 'What protects the data, what each piece is allowed to do, and what is left to you.',
    'og' => ['title' => 'Layers, {not luck}', 'kicker' => 'Docs · Run it'],
    'body' => function () { ?>

<h2 id="layers">In front of a database</h2>
<ol>
  <li><strong>The firewall</strong> drops packets from addresses in no list. <a href="/docs/firewall/">More</a></li>
  <li><strong>MariaDB accounts</strong> exist only from the addresses of their databases. <a href="/docs/how-it-works/#access">More</a></li>
  <li><strong>TLS</strong> with a certificate applications can check, required from outside unless you say otherwise.</li>
  <li><strong>Passwords</strong> of 28 random characters, kept nowhere but in MariaDB, as hashes.</li>
  <li><strong>Scopes</strong>: a leaked read-only password reads one database, from one address.</li>
  <li><strong>The monitor</strong> tells you about injections, guesses and doors left open. <a href="/docs/problems/#security">More</a></li>
  <li><strong>The system</strong>: MariaDB cannot write in the system or see the homes, change the clock or make setuid files, and AppArmor keeps it in its own directories. A library with a fix is used from the same night. <a href="/docs/updates/#mariadb">More</a></li>
  <li><strong>Copies elsewhere</strong>, encrypted, that were tried. <a href="/docs/backups/#elsewhere">More</a></li>
</ol>

<h2 id="panel">The panel</h2>
<ul>
  <li>Second factors and passkeys, single sign-on, lockout after failed attempts, a <a href="/docs/audit-log/">log</a> of who did what. What cannot be undone asks for the password again.</li>
  <li>People work in a database through a MariaDB account limited to it and to their role. The console is not a way out.</li>
  <li>It has its own data in <code>/var/lib/mario/panel.sqlite</code>. Passwords of connections, keys of S3 and secrets of channels are encrypted there with <code>APP_KEY</code>, from <code>/opt/mario/panel/.env</code>.</li>
  <li>If you can, put the panel behind a VPN or allow only your addresses to its port 443: MariaDB does not need it.</li>
</ul>

<h2 id="sudoers">What the panel may run as root</h2>
<p>The panel runs as <code>www-data</code>. <code>/etc/sudoers.d/mario-panel</code> lets it run <strong>these exact lines</strong> and nothing else — no wildcards, no arguments of its own:</p>
<ul>
  <li><code>mario update</code> <code>status</code>, <code>check</code>, <code>start</code>, <code>start --force</code>, <code>channel stable</code>, <code>channel beta</code>, <code>auto on</code>, <code>auto off</code>, <code>system-start</code>, <code>mariadb-start</code>, <code>system-auto on</code>, <code>system-auto off</code>;</li>
  <li><code>mario domains</code> <code>status</code>, <code>start</code>;</li>
  <li><code>mario tune</code> <code>status</code>, <code>configure</code>, <code>restart</code>;</li>
  <li><code>mario firewall</code> <code>sync</code>, <code>on</code>, <code>off</code>.</li>
</ul>
<p>What needs a value, such as a new domain, reads it on standard input and accepts only what looks like one. There is no way from the panel to a shell.</p>

<h2 id="dumps">Dumps from outside</h2>
<p>A dump is a program in SQL. Uploaded and imported ones are read line by line, without the statements that name other databases or accounts, and loaded by an account that can touch one database only. The same goes for a restore test.</p>

<h2 id="you">Left to you</h2>
<ul>
  <li><strong>SSH</strong>: keys, not passwords; from your addresses only. Whoever is root there has everything. The checkup tells you when a password is enough; Mario does not change it, because a mistake there leaves you out.</li>
  <li><strong>Anywhere</strong> as an answer to “who can connect” only while you need it.</li>
  <li><strong>One user for each application</strong>, with the smallest scope that works.</li>
  <li><strong>The password of encrypted copies</strong>, and <code>panel/.env</code>, somewhere that is not this server.</li>
  <li><strong>A disk that is encrypted</strong>, if your provider’s staff should not be able to read it: Mario does not encrypt the files of MariaDB.</li>
</ul>

<h2 id="report">Found something?</h2>
<p>Please use GitHub’s <a href="<?= REPO ?>/security/advisories/new">private report</a> rather than an issue.</p>
<?php },
];

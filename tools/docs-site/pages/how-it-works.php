<?php

return [
    'path' => '/docs/how-it-works/',
    'title' => 'How it works',
    'description' => 'The pieces of a Mario server: MariaDB reached directly, Caddy for certificates and the panel, a Laravel panel with an API, a few root tools, and what each one may do.',
    'lead' => 'MariaDB does the work and is reached directly. Everything else is there to configure it, copy it, watch it and keep it up to date.',
    'og' => ['title' => 'One server, {no magic}', 'kicker' => 'Docs · Start'],
    'body' => function () { ?>

<h2 id="pieces">The pieces</h2>
<?= tree(<<<'TXT'
applications ──TLS──▶ :3306  <span class="c">nftables: only the listed addresses</span>
                        └─▶ MariaDB 11.8      <span class="c"># users exist only from those addresses</span>
                              ▲ local socket
browser, API ──TLS──▶ :443  Caddy ─▶ PHP-FPM ─▶ the panel (Laravel)
                                                 ├─▶ mariadb-dump, mariadb, rclone   <span class="c"># copies, mirrors, transfers</span>
                                                 └─▶ sudo mario …                    <span class="c"># a few exact commands, as root</span>
cron, systemd ──────▶ mario update · mario tune · mario domains certificate
TXT, 'A Mario server') ?>
<?= table(['Piece', 'What it does'], [
    ['<strong>MariaDB</strong>', 'From Ubuntu’s archive, long-term release. Applications connect to it with their own drivers: nothing of Mario is on that path, and a panel that is down changes nothing for them.'],
    ['<strong>Caddy</strong>', 'Gets and renews the Let’s Encrypt certificates, serves the panel, and hands MariaDB the certificate of its name.'],
    ['<strong>The panel</strong>', 'A Laravel application with its own data in SQLite, away from the databases it manages. It signs in to MariaDB over the local socket.'],
    ['<strong>The <code>mario</code> tools</strong>', 'What needs root: updates, domains, tuning, the firewall. The panel may start exactly those commands, listed one by one in <code>/etc/sudoers.d/mario-panel</code>.'],
]) ?>

<h2 id="access">How access is enforced</h2>
<p>A MariaDB account is a name <em>and</em> the place it connects from. For each user Mario makes one account per address or network of the databases they use, with the rights of their scope there: <code>shop_app@203.0.113.24</code> can write to <code>shop</code>, <code>shop_app@localhost</code> too, and <code>shop_app</code> from anywhere else does not exist. MariaDB refuses the connection before it looks at the password.</p>
<p>In front of it, an nftables table of Mario’s own drops the packets of everybody who is in no list at all. The two follow the lists by themselves: see <a href="/docs/access/">Users and addresses</a> and <a href="/docs/firewall/">The firewall</a>.</p>
<p>People of the panel never use those accounts. When somebody browses a database, runs SQL or restores a copy, the panel works through an account of that database alone, limited to their role — so SQL typed in the console cannot leave the database it was opened on, whatever it says.</p>

<h2 id="tasks">Work in the background</h2>
<p>Copies, restores, mirrors, transfers and recordings are <strong>tasks</strong>: each one is a process of its own, started by the panel or by the scheduler that cron runs every minute. There is no queue worker to keep alive. Two run at the same time, the others wait; <em>Activity</em> shows them, with what they said and how long they took.</p>

<h2 id="nights">What happens at night</h2>
<?= table(['When (UTC)', 'What'], [
    ['02:00', 'Every Ubuntu package to its newest version, MariaDB included (<a href="/docs/updates/#mariadb">how</a>)'],
    ['02:30', 'Mario to the newest build of its channel'],
    ['03:00', 'The default hour of the copies; each database has its own <a href="/docs/backups/#schedule">schedule</a>'],
    ['04:00', 'The default hour of the mirrors'],
    ['04:40', 'The accounts of MariaDB compared with what the panel says, and put right'],
    ['05:20', 'The <a href="/docs/problems/#checkup">checkup</a>: structure, copies, access and passwords of every database'],
]) ?>

<h2 id="not">What Mario is not</h2>
<ul>
  <li><strong>Not a cluster.</strong> One server, one MariaDB. For another copy elsewhere, use <a href="/docs/mirrors/">mirrors</a>, <a href="/docs/transfers/">transfers</a> or copies on S3; there is no automatic failover.</li>
  <li><strong>Not point-in-time recovery.</strong> You go back to a copy, not to a second. Copy every hour if a day is too much to lose.</li>
  <li><strong>Not a fork.</strong> MariaDB, Caddy and PHP are Ubuntu’s own packages. Remove Mario and they keep working.</li>
</ul>
<?php },
];

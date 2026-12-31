<?php

return [
    'path' => '/docs/updates/',
    'title' => 'Updates',
    'description' => 'How a Mario server updates itself: Mario by channel with a rollback, MariaDB within its long-term release after the copies finish, every Ubuntu package at night, and how to do each one by hand.',
    'lead' => 'Three things need updating — Mario, MariaDB, Ubuntu — and all three do it at night: a copy first, a check after, and a way back.',
    'og' => ['title' => 'Updates {while you sleep}', 'kicker' => 'Docs · Run it'],
    'body' => function () { ?>

<?= shot('updates', 'Settings, Updates: the version of Mario and its channel, the version of MariaDB, and the packages of the server') ?>

<h2 id="mario">Mario</h2>
<p>Every night at 02:30, or with <strong>Update</strong> on <em>Settings → Updates</em>, or:</p>
<?= code(<<<'TXT'
sudo mario update apply
TXT, 'bash') ?>
<?= table(['Channel', 'What it follows'], [
    ['<strong>stable</strong>', 'The newest release'],
    ['<strong>beta</strong>', 'The head of <code>main</code>: sooner, and less tried'],
]) ?>
<p>An update never goes backwards. In order: the new build is fetched and checked; the panel’s own data is copied to <code>/var/backups/mario</code> (the newest five are kept); the panel goes in maintenance for a few seconds; the install steps run; MariaDB and the panel are asked whether they answer; each <a href="/docs/how-it-works/#tasks">worker</a> finishes its task and starts again with the new version. <strong>If anything fails, the previous build and its data come back</strong>, and you are told. Applications do not notice: MariaDB is not restarted. When a new version brings a setting that needs it, the restart comes with the update of the server.</p>

<h2 id="mariadb">MariaDB</h2>
<p>MariaDB comes from Ubuntu’s archive and stays on its long-term release: 11.8.6 becomes 11.8.8, never another series. It is updated with the server every night, or alone, from the same page or with:</p>
<?= code(<<<'TXT'
sudo mario update mariadb
TXT, 'bash') ?>
<ol>
  <li>Copies and restores under way finish; new ones wait.</li>
  <li>The accounts and their rights are saved to <code>/var/backups/mario</code>.</li>
  <li>The packages are replaced and MariaDB restarts: applications see a few seconds without it.</li>
  <li><code>mariadb-upgrade</code> runs, the <a href="/docs/performance/">settings</a> are worked out again for the new version, and the accounts are compared with the panel.</li>
  <li>If MariaDB does not start with those settings, they are taken away and it starts with the ones of the package. <em>Monitor → Settings → Performance</em> says so.</li>
</ol>
<p>MariaDB also restarts, at the same hour and between copies, when a library it uses was replaced — a fix in OpenSSL counts only from then — or when a <a href="/docs/performance/">setting</a> waits for it. Nothing is downloaded in the night when nothing is new: most nights there is no restart at all.</p>

<h2 id="server">Ubuntu</h2>
<p>Every night at 02:00 every package goes to its newest version: PHP, Caddy, the kernel. Off by default is the <strong>restart</strong> a new kernel needs; the page says when one is due.</p>

<h2 id="settings">Settings</h2>
<?= code(<<<'TXT'
UPDATE_CHANNEL=stable   # or beta
AUTO_UPDATE=1           # Mario at 02:30
SYSTEM_UPDATE=1         # Ubuntu and MariaDB at 02:00
SYSTEM_REBOOT=0         # 1: restart the server when an update asks for it
TXT, 'ini', '/etc/mario/update.env') ?>
<p>The first three are on the page too. The log is <code>/var/log/mario-update.log</code>.</p>
<?= callout('<p>Prefer to choose the moment? Turn the two nightly updates off and press the buttons. You are still told when there is something new.</p>', 'tip') ?>
<?php },
];

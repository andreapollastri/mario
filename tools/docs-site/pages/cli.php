<?php

return [
    'path' => '/docs/cli/',
    'title' => 'The CLI',
    'h1' => 'The <code>mario</code> command',
    'description' => 'Reference of the mario command on the server: status, admins, API tokens, account sync, checkup, updates of Mario, MariaDB and Ubuntu, workers, domains, tuning and firewall.',
    'lead' => '<code>sudo mario</code> on the server: for the first admin, for scripts, and for the day the panel does not open.',
    'og' => ['title' => '{sudo} mario', 'kicker' => 'Docs · Use it'],
    'body' => function () { ?>

<h2 id="everyday">Every day</h2>
<?= table(['Command', 'What it does'], [
    ['<code>sudo mario status</code>', 'MariaDB, the panel, the workers, the domains, the certificate, the updates, at a glance'],
    ['<code>sudo mario admin EMAIL</code>', 'An admin of the panel, or a new password for one: it is asked, and made when left empty'],
    ['<code>sudo mario token EMAIL …</code>', 'An API token: <code>--name=NAME</code>, <code>--read-only</code>, <code>--from=ADDRESS</code>, <code>--database=NAME</code>, <code>--per-minute=N</code>, <code>--days=N</code>'],
    ['<code>sudo mario sync</code>', 'Puts the accounts of MariaDB as the panel wants them'],
    ['<code>sudo mario checkup [DATABASE]</code>', 'Looks for <a href="/docs/problems/#checkup">problems</a> now'],
    ['<code>sudo mario artisan …</code>', 'Any other command of the panel, as the right account'],
]) ?>

<h2 id="update">Updates</h2>
<?= table(['Command', 'What it does'], [
    ['<code>sudo mario update check</code>', 'What the channel would install'],
    ['<code>sudo mario update apply [--force]</code>', 'Installs it; <code>--force</code> installs the newest build again'],
    ['<code>sudo mario update channel stable|beta</code>', 'Releases, or the head of <code>main</code>'],
    ['<code>sudo mario update auto on|off</code>', 'Mario by itself, every night at 02:30'],
    ['<code>sudo mario update system</code>', 'Every Ubuntu package, MariaDB included'],
    ['<code>sudo mario update mariadb</code>', 'Only MariaDB'],
    ['<code>sudo mario update system-auto on|off</code>', 'The server by itself, every night at 02:00'],
    ['<code>sudo mario update status</code>', 'The last check and the last run'],
    ['<code>sudo mario update ensure</code>', 'The install steps of this build, again: repairs a server somebody changed by hand'],
]) ?>
<p>More in <a href="/docs/updates/">Updates</a>.</p>

<h2 id="workers">Workers</h2>
<?= code(<<<'TXT'
sudo mario workers
sudo mario workers restart
sudo mario workers set 3
TXT, 'bash') ?>
<p>What takes time — copies, restores, mirrors, transfers — is done by <a href="/docs/how-it-works/#tasks">workers</a>. The first line says whether they run and what waits for them; <code>restart</code> lets each one finish its task first; <code>set</code> says how many tasks run at the same time, from 1 to 8.</p>

<h2 id="domains">Domains</h2>
<?= code(<<<'TXT'
sudo mario domains status
sudo mario domains set --database db.example.com --panel panel.example.com
TXT, 'bash') ?>
<p>One or both. The certificate comes first, the switch after: see <a href="/docs/domains/">Domains</a>.</p>

<h2 id="tune">Tuning</h2>
<?= code(<<<'TXT'
sudo mario tune status
sudo mario tune apply --restart
sudo mario tune set profile=safe memory=50 connections=300 swap=4
sudo mario tune set memory=auto connections=auto swap=auto
TXT, 'bash') ?>
<p>What the numbers mean: <a href="/docs/performance/#choices">Performance</a>.</p>

<h2 id="firewall">Firewall</h2>
<?= code(<<<'TXT'
sudo mario firewall status
sudo mario firewall on
sudo mario firewall off
TXT, 'bash') ?>
<p>See <a href="/docs/firewall/">The firewall</a>.</p>

<h2 id="mariadb">MariaDB itself</h2>
<?= code(<<<'TXT'
sudo mariadb
TXT, 'bash') ?>
<p>opens a console as root, as on any Ubuntu. What you do there is yours: Mario puts back only the accounts it made.</p>
<?php },
];

<?php

return [
    'path' => '/docs/configuration/',
    'title' => 'Configuration',
    'description' => 'Every setting and file of a Mario server: panel/.env, /etc/mario, the MariaDB configuration files, state, logs and copies, and which ones you can change.',
    'lead' => 'Most of it is in the panel. Here is the rest: the files, what is in them, and which ones are yours to change.',
    'og' => ['title' => 'Every file, {in one place}', 'kicker' => 'Docs · Deep dive'],
    'body' => function () { ?>

<h2 id="env">The panel’s .env</h2>
<p><code>/opt/mario/panel/.env</code>. The installer writes it, updates keep it. After a change:</p>
<?= code(<<<'TXT'
sudo mario artisan config:cache
TXT, 'bash') ?>
<?= table(['Variable', 'Unless you set it', 'What it is'], [
    ['<code>APP_URL</code>', 'the panel’s domain', 'Written by <a href="/docs/domains/">domains</a>'],
    ['<code>APP_KEY</code>', 'made once', 'Encrypts the secrets of the panel. Keep a copy elsewhere'],
    ['<code>MARIO_DB_PUBLIC_HOST</code>, <code>_PORT</code>', 'the database’s domain, <code>3306</code>', 'What applications are told to connect to'],
    ['<code>MARIO_DB_SOCKET</code>, <code>_USERNAME</code>, <code>_PASSWORD</code>', '<code>/run/mysqld/mysqld.sock</code>, <code>mario</code>', 'How the panel signs in to MariaDB'],
    ['<code>MARIO_BACKUPS_PATH</code>', '<code>/var/lib/mario/backups</code>', 'Where copies are kept: another disk is a good idea. <code>www-data</code> must own it'],
    ['<code>MARIO_BACKUPS_MIN_FREE</code>', '512 MB, in bytes', 'A copy that would leave less than this is refused'],
    ['<code>MARIO_BACKUPS_GZIP_LEVEL</code>', '<code>5</code>', '1 is faster, 9 is smaller'],
    ['<code>MARIO_MAX_UPLOAD</code>', '20 GB, in bytes', 'The largest dump that can be uploaded'],
    ['<code>MARIO_TASK_CONCURRENCY</code>', '<code>2</code>', 'Copies, restores and transfers at the same time. Set it in <em>Settings → Background work</em> or with <a href="/docs/cli/#workers"><code>mario workers set</code></a>, which start the workers too'],
    ['<code>MARIO_TASKS_KEEP_DAYS</code>', '<code>30</code>', 'How long <em>Activity</em> remembers'],
    ['<code>MARIO_QUERY_SECONDS</code>, <code>MARIO_QUERY_ROWS</code>', '<code>30</code>, <code>1000</code>', 'The limits of the SQL console'],
    ['<code>MARIO_EXPORT_BYTES</code>', '1 GB, in bytes', 'Above it, a database is downloaded through a copy'],
    ['<code>MARIO_MIRROR_FREEZE_PERCENT</code>, <code>_MIN_ROWS</code>', '<code>25</code>, <code>100</code>', 'When a <a href="/docs/mirrors/#freeze">mirror freezes</a>'],
    ['<code>MARIO_MAX_NETWORKS</code>', '<code>100</code>', 'Addresses one database can list'],
    ['<code>AUDIT_RETENTION_DAYS</code>, <code>AUDIT_MASK_IP</code>…', '<code>365</code>, <code>false</code>', 'The <a href="/docs/audit-log/#gdpr">audit log</a>'],
    ['<code>MAIL_*</code>', '<code>log</code>', '<a href="/docs/email/#env">Email</a>, if you do not set it in the panel'],
    ['<code>SSO_OIDC_*</code>', 'none', 'A <a href="/docs/single-sign-on/#environment">provider</a> set up as code'],
]) ?>

<h2 id="files">Files</h2>
<?= table(['Path', 'What', 'Yours?'], [
    ['<code>/opt/mario</code>', 'The checkout: panel, scripts, documentation', 'No: updates put it back'],
    ['<code>/etc/mario/server.env</code>', '<code>CADDY_TLS=internal</code> for <a href="/docs/domains/#private">private networks</a>', 'Yes'],
    ['<code>/etc/mario/update.env</code>', 'Channel and nightly <a href="/docs/updates/#settings">updates</a>', 'Yes'],
    ['<code>/etc/mysql/mariadb.conf.d/80-mario.cnf</code>, <code>90-mario-tuning.cnf</code>', 'What Mario sets in MariaDB', 'No'],
    ['<code>/etc/mysql/mariadb.conf.d/99-local.cnf</code>', 'What <a href="/docs/performance/#own">you</a> set', 'Yes: it wins'],
    ['<code>/etc/mysql/mario/</code>', 'The certificate of MariaDB', 'No'],
    ['<code>/etc/caddy/mario.caddy</code>', 'The sites of the panel and of the database', 'Once you change it, Mario leaves it alone'],
    ['<code>/etc/cron.d/mario</code>, <code>/etc/sudoers.d/mario-panel</code>', 'What runs by itself, what the panel may start', 'No'],
    ['<code>/etc/supervisor/conf.d/mario.conf</code>', 'The <a href="/docs/how-it-works/#tasks">workers</a>', 'No'],
    ['<code>/etc/sysctl.d/60-mario.conf</code>, <code>/var/lib/mario-swap/</code>', 'Kernel settings and <a href="/docs/performance/#swap">swap</a>', 'No'],
    ['<code>/var/lib/mariadb</code>', 'The databases', 'MariaDB’s'],
    ['<code>/var/lib/mario/</code>', 'The panel’s data and the copies', 'Back it up'],
    ['<code>/var/backups/mario/</code>', 'What updates save before they start', 'Read it'],
]) ?>

<h2 id="logs">Logs</h2>
<?= table(['Log', 'Of'], [
    ['<code>/var/log/mariadb/error.log</code>', 'MariaDB; also in <em>Monitor → Logs</em>'],
    ['<code>/opt/mario/panel/storage/logs/</code>', 'The panel'],
    ['<code>/var/log/supervisor/mario-*.log</code>', 'The workers. What each task said is in <em>Activity</em>'],
    ['<code>/var/log/mario-update.log</code>, <code>mario-domains.log</code>, <code>mario-packages.log</code>', 'Updates, domains, Ubuntu’s packages'],
    ['<code>journalctl -u mario-tune</code>', 'Tuning and swap'],
]) ?>

<h2 id="move">Move to another server</h2>
<ol>
  <li>Install Mario on the new one.</li>
  <li>Add the S3 or SFTP destination of the old one (<em>Backups → Destinations</em>) and <strong>Find copies there</strong>, or add the old server in <em>Transfers → Servers</em>.</li>
  <li>Restore or import each database, and create its users again: passwords do not travel with a copy.</li>
  <li>Point the DNS at the new server.</li>
</ol>
<?php },
];

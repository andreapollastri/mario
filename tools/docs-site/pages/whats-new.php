<?php

return [
    'path' => '/docs/whats-new/',
    'title' => 'What’s new',
    'description' => 'What is in Mario 1.2, 1.1 and 1.0: a MariaDB server with a panel and an API, access by address, copies that are tried, mirrors, anonymization, a monitor that finds N+1 queries, and a server that tunes and updates itself.',
    'lead' => 'What came with each release. The full list is in <code>CHANGELOG.md</code>.',
    'og' => ['title' => 'Mario {1.2}', 'kicker' => 'Docs · Start'],
    'body' => function () { ?>

<h2 id="v1-2-2">1.2.2</h2>
<div class="defs">
  <dl><dt>A patched dependency</dt><dd><code>spomky-labs/cbor-php</code> 3.5.2, which reads what a passkey sends at sign-in, for an advisory of December.</dd></dl>
  <dl><dt>Ready for PHP 8.6</dt><dd>The panel is tested on 8.5 and 8.6. Your server stays on Ubuntu’s own PHP.</dd></dl>
</div>

<h2 id="v1-2-1">1.2.1</h2>
<div class="defs">
  <dl><dt>Schedules that say what they do</dt><dd>When mirrors refresh and backups are made reads as a sentence, and asks only what matters: for every hour, the minute. Below: at what times, how far back you can go, how many versions stay. <a href="/docs/mirrors/#when">When it refreshes</a></dd></dl>
  <dl><dt>Hours, days, weeks or months</dt><dd>Keep the copies of every hour for 12 hours, and those of every week for 3 months. The API has <code>keep_hours</code> beside <code>keep_days</code>. <a href="/docs/backups/#schedule">Schedule a database backup</a></dd></dl>
</div>

<h2 id="v1-2-0">1.2.0</h2>
<div class="defs">
  <dl><dt>The whole server works for MariaDB</dt><dd>When copies, imports and applications want the processor together, MariaDB comes first: it keeps more than 80% of its speed, where it kept half. Short of memory, a copy ends before it does. <a href="/docs/performance/#server">The rest of the server</a></dd></dl>
  <dl><dt>Large sorts leave the memory alone</dt><dd>Sorts, temporary tables and new indexes work on the disk: Ubuntu keeps <code>/tmp</code> in memory, and one sort could take gigabytes of it. A query without an end stops before the disk is full. <a href="/docs/performance/#server">Temporary files</a></dd></dl>
  <dl><dt>Fixes that count from the same night</dt><dd>When a library MariaDB uses is updated, or a setting waits for it, MariaDB restarts at night, between copies. Ubuntu’s own updates no longer restart it at any other hour. <a href="/docs/updates/#mariadb">Updates of MariaDB</a></dd></dl>
  <dl><dt>A table is not closed for a day</dt><dd>An <code>ALTER</code> that waits for a table in use gives up after 5 minutes. Need more? <a href="/docs/performance/#own">Settings of your own</a>, which are now left alone in every case.</dd></dl>
  <dl><dt>SSH in the checkup</dt><dd>It says when a password is enough to come in, and what to do. <a href="/docs/security/#you">Left to you</a></dd></dl>
  <dl><dt>The database domain says how to connect</dt><dd>Open it in a browser: the host ready to copy, the port, and a link to the guide. <a href="/docs/domains/#page">The page of the database</a></dd></dl>
</div>

<h2 id="v1-1-1">1.1.1</h2>
<div class="defs">
  <dl><dt>Fixed: following a task from the API</dt><dd>The example of a copy before a migration read the id from the wrong field: it is <code>.task.id</code>. <a href="/docs/api/#tasks">Long work</a></dd></dl>
  <dl><dt>What 1.1 changes on your server</dt><dd>The update installs the <code>supervisor</code> package, lets the panel start its workers through <code>sudo</code>, and runs one migration. Each worker takes about 40 MB of memory. <a href="/docs/how-it-works/#tasks">Work in the background</a></dd></dl>
</div>

<h2 id="v1-1-0">1.1.0</h2>
<div class="defs">
  <dl><dt>Work in the background, by workers</dt><dd>Copies, restores, mirrors, imports, exports and duplicates wait in a queue, and workers kept running by Supervisor take them from there. Each one says in a sentence what it is doing or what it waits for. <a href="/docs/how-it-works/#tasks">Work in the background</a></dd></dl>
  <dl><dt>Backups says who is safe</dt><dd>One line for each database: protected or not, its last copy, the next one, and what went wrong. <a href="/docs/backups/#overview">Which databases are safe</a></dd></dl>
  <dl><dt>Mirrors have their page</dt><dd>How old each one is, how many versions it keeps, when it refreshes. A new one starts from there, from this server or another. <a href="/docs/mirrors/#make">Make one</a></dd></dl>
  <dl><dt>Transfers in three answers</dt><dd>Which server, what goes where, once or again and again. The recurring ones can be changed after they are made. <a href="/docs/transfers/#new">A new transfer</a></dd></dl>
  <dl><dt>Activity, in one look</dt><dd>What runs now, what comes next, how it went; <strong>Try again</strong> on what failed, and scheduled work tries again by itself.</dd></dl>
  <dl><dt>One menu, not two</dt><dd>Pages that said the same thing twice are one, and the tabs of Monitor went from eight to six.</dd></dl>
</div>

<h2 id="v1-0-2">1.0.2</h2>
<div class="defs">
  <dl><dt>Change values in the rows</dt><dd>Double-click a value in a table, or use its pencil. The changes wait until you have reviewed them, before and after, and go in all together or none. <a href="/docs/data/#rows">Rows</a></dd></dl>
  <dl><dt>Rows that cannot be changed say why</dt><dd>A table without a key, a mirror, a role that only reads.</dd></dl>
  <dl><dt>Fixed: spaces in texts</dt><dd>Saving a row from its form no longer takes away the ones at the ends.</dd></dl>
</div>

<h2 id="v1-0-1">1.0.1</h2>
<div class="defs">
  <dl><dt>Import over a database</dt><dd>A <code>.zip</code>, <code>.sql.gz</code> or <code>.sql</code> takes the place of what a database holds, after you type its name; what was there is copied first. <a href="/docs/databases/#import">Import a dump</a></dd></dl>
  <dl><dt>An Overview for each database</dt><dd>Size, activity and connections over time, its largest tables, its slow queries, what needs a look. <a href="/docs/databases/#overview">Overview</a></dd></dl>
  <dl><dt>Charts on the dashboard</dt><dd>Activity, data, connections and the busiest databases; for admins, the queries, the processor and the memory of the server too. <a href="/docs/monitor/#usage">Usage</a></dd></dl>
</div>

<h2 id="v1-0">1.0</h2>
<p>The first release.</p>
<div class="defs">
  <dl><dt>Databases</dt><dd>Create, duplicate, limit, adopt, delete; a user, its addresses and its copies in the same form. <a href="/docs/databases/">Databases</a></dd></dl>
  <dl><dt>Access by address</dt><dd>A list for each database, enforced by MariaDB’s accounts and by the firewall; users with a scope on each database and limits of their own. <a href="/docs/access/">Users and addresses</a></dd></dl>
  <dl><dt>The data browser</dt><dd>Rows, editor, CSV, structure, diagram and SQL. <a href="/docs/data/">Data and SQL</a></dd></dl>
  <dl><dt>Copies</dt><dd>Rules with their own retention, S3 and SFTP, encryption, a restore test for each one, restores of everything or of some tables. <a href="/docs/backups/">Backups</a></dd></dl>
  <dl><dt>Mirrors</dt><dd>Read-only, on a schedule, with a history, frozen when the source loses its rows. <a href="/docs/mirrors/">Mirrors</a></dd></dl>
  <dl><dt>Transfers</dt><dd>From and to other MariaDB and MySQL servers, once or on repeat. <a href="/docs/transfers/">Transfers</a></dd></dl>
  <dl><dt>Anonymization</dt><dd>Rules by column, invented values by country, relations that still hold. <a href="/docs/anonymization/">Anonymization</a></dd></dl>
  <dl><dt>Monitor</dt><dd>Slow queries, live queries and locks, a recorder that finds N+1 queries and injections, a checkup every night. <a href="/docs/problems/">Problems</a></dd></dl>
  <dl><dt>Limits and notifications</dt><dd>On users, databases, the server and tokens; bell, email, webhook, Slack, Discord, Telegram. <a href="/docs/limits/">Limits</a>, <a href="/docs/notifications/">Notifications</a></dd></dl>
  <dl><dt>API and CLI</dt><dd>A hundred endpoints with an OpenAPI spec; <code>mario</code> on the server. <a href="/docs/api/">API</a>, <a href="/docs/cli/">CLI</a></dd></dl>
  <dl><dt>People</dt><dd>Roles on each database, passkeys, two factors, single sign-on, audit log. <a href="/docs/users/">People and roles</a></dd></dl>
  <dl><dt>The server</dt><dd>Tuning from memory, processors and disk, swap that grows and shrinks, nightly updates of Mario, MariaDB and Ubuntu with a way back. <a href="/docs/performance/">Performance</a>, <a href="/docs/updates/">Updates</a></dd></dl>
</div>
<p><a class="more" href="<?= REPO ?>/blob/main/CHANGELOG.md">The full changelog <?= icon('arrow') ?></a></p>
<?php },
];

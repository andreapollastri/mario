<?php

return [
    'path' => '/docs/transfers/',
    'title' => 'Transfers',
    'description' => 'Import databases from other MariaDB and MySQL servers — RDS, Cloud SQL, a managed database, an old VPS — and export to them, once or on a schedule, from one minute to a year.',
    'lead' => 'Copy databases between MariaDB and MySQL servers once or at regular intervals.',
    'og' => ['title' => 'In, out, {on repeat}', 'kicker' => 'Docs · Databases'],
    'body' => function () { ?>

<?= shot('transfers', 'The Transfers page: an import that repeats every day, and the runs so far') ?>

<p><strong>Import</strong> brings a database from another server here. <strong>Export</strong> takes one there. For a copy that nobody writes to and that keeps its history, make a <a href="/docs/mirrors/">mirror</a>; for files on S3 or SFTP, a <a href="/docs/backups/#elsewhere">backup</a>.</p>

<h2 id="connections">The other server</h2>
<p><em>Transfers → Servers → Add a server</em>, for admins: a host, a port, a user and a password. Mario tries it at once and lists its databases. It can use TLS, and check the certificate of the other side. To be read, the user needs <code>SELECT</code>, <code>SHOW VIEW</code>, <code>TRIGGER</code>, <code>EVENT</code> and <code>LOCK TABLES</code>; to be written to, all rights on the target database.</p>
<p>Passwords are stored encrypted, never shown again, and never written to a log. The S3 and SFTP destinations of the copies are in <a href="/docs/backups/#elsewhere">Backups → Destinations</a>.</p>

<h2 id="new">A new transfer</h2>
<p>Choose <strong>Import</strong> or <strong>Export</strong>, then three answers: <em>which server</em>, <em>what goes where</em>, <em>once or again and again</em>. The form says what will be replaced before you start. The transfer runs <a href="/docs/how-it-works/#tasks">in the background</a>: follow it there or in <em>Activity</em>, or close the page.</p>

<h3 id="import">Import</h3>
<p>Into a new database, or over one that exists. The other server is only read. If the database here holds something, it is copied first, and goes back in if the import fails; the copy stays among its backups for a week. After it, the database is what the other one is: tables that are not there any more go.</p>
<p>Databases of MySQL 8 come in too: MariaDB 11.8 knows their collations (<code>utf8mb4_0900_ai_ci</code>…). The owners of views, routines and triggers (<code>DEFINER</code>) belong to the other server and are left out.</p>

<h3 id="export">Export</h3>
<p>Into a database of the other server, or a new name if its user can create databases. <strong>Tables with the same name there are replaced</strong>; the others stay. <strong>Replace personal data</strong> does it before anything leaves. <strong>Tables only</strong> leaves out views, routines, triggers and events, for when they do not work on the other side.</p>

<h2 id="repeat">On repeat</h2>
<p>Choose <strong>On a schedule</strong> and an interval, from one minute to a year. The first run starts at once, and the time counts from there: with <em>Every day</em>, it runs each day at about that time. Each run does the same over what the last one wrote. One that fails is tried again after 10 and after 30 minutes.</p>
<p><em>Transfers</em> lists them under <strong>Recurring</strong>: what goes where, how the last run went, when the next one comes. <strong>Edit</strong> changes how often, the database on the other side and the options; <strong>Pause</strong> stops them for a while; <strong>Remove</strong> leaves both databases as they are.</p>
<?= callout('<p>A transfer copies the whole database every time. It is right for a few gigabytes every night, not for keeping two servers identical to the second: that is replication, and Mario does not do it.</p>', 'note') ?>
<?php },
];

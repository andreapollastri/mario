<?php

return [
    'path' => '/docs/transfers/',
    'title' => 'Transfers',
    'description' => 'Import databases from other MariaDB and MySQL servers — RDS, Cloud SQL, a managed database, an old VPS — and export to them, once or on a schedule, from one minute to a year.',
    'lead' => 'Bring databases in from other MariaDB and MySQL servers, send them out, once or again and again.',
    'og' => ['title' => 'In, out, {on repeat}', 'kicker' => 'Docs · Databases'],
    'body' => function () { ?>

<?= shot('transfers', 'The Transfers page: an import that repeats every day, and the runs so far') ?>

<h2 id="connections">Connections</h2>
<p><em>Transfers → Connections</em>, for admins. A <strong>MariaDB or MySQL server</strong> needs a host, a port, a user and a password; Mario tries it at once and lists its databases. It can use TLS, and check the certificate of the other side. To read, the user needs <code>SELECT</code>, <code>SHOW VIEW</code>, <code>TRIGGER</code> and <code>LOCK TABLES</code>; to write, all rights on the target database.</p>
<p>The same page holds the <a href="/docs/backups/#elsewhere">S3 and SFTP destinations</a> of the copies. Passwords and keys are stored encrypted, never shown again, and never written to a log.</p>

<h2 id="import">Import</h2>
<p>Pick the server and its database, then a new database here or one that exists. The other server is only read. If the one here holds something, it is copied first, and goes back in if the import fails.</p>
<p>Databases of MySQL 8 come in too: MariaDB 11.8 knows their collations (<code>utf8mb4_0900_ai_ci</code>…). The owners of views, routines and triggers (<code>DEFINER</code>) belong to the other server and are left out.</p>

<h2 id="export">Export</h2>
<p>From a database here to one there: <strong>what the target holds is replaced</strong>, after you type its name. It can go <strong>without personal data</strong>, and with tables only — for managed servers that refuse triggers and routines.</p>

<h2 id="repeat">On repeat</h2>
<p><strong>Repeat it</strong> turns a transfer into one that runs by itself, from every minute to every week, or any number of minutes, hours or days. Runs of the same one never overlap. Pause it, run it now, or delete it: the databases stay.</p>
<?= callout('<p>A transfer copies the whole database every time. It is right for a few gigabytes every night, not for keeping two servers identical to the second: that is replication, and Mario does not do it.</p>', 'note') ?>
<?php },
];

<?php

return [
    'path' => '/docs/transfers/',
    'title' => 'Transfers',
    'description' => 'Import databases from other MariaDB and MySQL servers — RDS, Cloud SQL, a managed database, an old VPS — and export to them, once or on a schedule, from one minute to a year.',
    'lead' => 'Copy databases between MariaDB and MySQL servers once or at regular intervals.',
    'og' => ['title' => 'In, out, {on repeat}', 'kicker' => 'Docs · Databases'],
    'body' => function () { ?>

<?= shot('transfers', 'The Transfers page: an import that repeats every day, and the runs so far') ?>

<h2 id="connections">Connections</h2>
<p>To store scheduled database dumps on S3 or SFTP, go to <a href="/docs/backups/#schedule">Backups</a>. For a live database on another server, choose <strong>Import</strong> or <strong>Export</strong>. Choose <strong>Mirror</strong> for a read-only local copy with history.</p>
<p><em>Transfers → Connections</em>, for admins. A <strong>MariaDB or MySQL server</strong> needs a host, a port, a user and a password; Mario tries it at once and lists its databases. It can use TLS, and check the certificate of the other side. To read, the user needs <code>SELECT</code>, <code>SHOW VIEW</code>, <code>TRIGGER</code> and <code>LOCK TABLES</code>; to write, all rights on the target database.</p>
<p>The same page holds the <a href="/docs/backups/#elsewhere">S3 and SFTP destinations</a> of the copies. Passwords and keys are stored encrypted, never shown again, and never written to a log.</p>

<h2 id="import">Import</h2>
<p>Pick the server and its database, then a new database here or one that exists. The other server is only read. If the one here holds something, it is copied first, and goes back in if the import fails.</p>
<p>Databases of MySQL 8 come in too: MariaDB 11.8 knows their collations (<code>utf8mb4_0900_ai_ci</code>…). The owners of views, routines and triggers (<code>DEFINER</code>) belong to the other server and are left out.</p>

<h2 id="export">Export</h2>
<p>Choose the destination server, the local source database and the remote database name. <strong>Tables with matching names are overwritten.</strong> Other remote tables stay in place. You can replace personal data. <strong>Tables only</strong> skips views, routines, triggers and events on the first run.</p>

<h2 id="repeat">On repeat</h2>
<p>Check <strong>Repeat this transfer</strong> and select an interval. Choose <strong>Custom interval</strong> to enter minutes, hours or days, up to one year. The first run starts immediately.</p>
<p>Open <strong>Transfers → Recurring transfers</strong> to check the last result and next run, change the frequency, pause or resume a schedule, or run it now. Changing the interval resets the next run time. Removing a schedule leaves both databases intact.</p>
<?= callout('<p>A transfer copies the whole database every time. It is right for a few gigabytes every night, not for keeping two servers identical to the second: that is replication, and Mario does not do it.</p>', 'note') ?>
<?php },
];

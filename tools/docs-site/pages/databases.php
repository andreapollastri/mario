<?php

return [
    'path' => '/docs/databases/',
    'title' => 'Databases',
    'description' => 'Create MariaDB databases with their user and copies in one form, set size limits, duplicate them with or without personal data, adopt the ones already on the server, and delete them safely.',
    'lead' => 'A database, its user, its addresses and its copies: made together, seen in one place.',
    'og' => ['title' => 'A database, {ready to use}', 'kicker' => 'Docs · Databases'],
    'body' => function () { ?>

<?= shot('databases', 'The list of databases with size, tables, who can reach each one and its last copy') ?>

<h2 id="create">Create one</h2>
<p><strong>New database</strong> asks for a name — lowercase letters, digits, dashes and underscores — and, if you want, a note and a size limit. In the same form:</p>
<ul>
  <li><strong>A user for it</strong>, with a password made on the spot, and what it can do. The password shows on the next page, once.</li>
  <li><strong>Who gets in</strong>: only this server, a list of addresses, or anywhere.</li>
  <li><strong>A copy every night</strong> at 03:00, kept for a week. Times, S3 and SFTP are on its <a href="/docs/backups/">Backups</a> tab.</li>
</ul>
<p>Only admins create and delete databases. Everybody else works in the ones <a href="/docs/users/">assigned to them</a>.</p>
<p>To bring one from elsewhere, <a href="/docs/transfers/">import it from another server</a>, or create it here and <a href="#import">import its dump</a>.</p>

<h2 id="tabs">Its tabs</h2>
<?= table(['Tab', 'What is there'], [
    ['Overview', 'Its size, activity and connections over time, its largest tables, what needs a look: <a href="#overview">below</a>'],
    ['Data', 'Tables, rows, structure and the diagram: <a href="/docs/data/">the data browser</a>'],
    ['SQL', 'A console with saved queries and execution plans'],
    ['Access', 'Addresses and database users: <a href="/docs/access/">who gets in</a>'],
    ['Backups', 'Copies, their schedule, restores: <a href="/docs/backups/">backups</a>'],
    ['Mirrors', 'Read-only copies that refresh themselves: <a href="/docs/mirrors/">mirrors</a>'],
    ['Anonymization', 'What replaces personal data: <a href="/docs/anonymization/">anonymization</a>'],
    ['Monitor', 'Problems, slow queries, recordings, limits: <a href="/docs/monitor/">monitor</a>'],
    ['Connect', 'Host, port and lines to paste: <a href="/docs/connect/">connect your apps</a>'],
    ['Settings', 'Note, size limit, duplicate, delete'],
]) ?>

<h2 id="overview">Overview</h2>
<?= shot('usage', 'The Overview of the shop: its size and last copy, rows read and changed, size and connections over time, its largest tables') ?>
<p>The first page of a database: how big it is and how far from its limit, who is connected, when it was last copied. Under it, over 24 hours, 3, 7 or 30 days, the rows read and changed, the size and the connections; then its largest tables, the queries it spends its time on and the problems found. Each person sees the parts <a href="/docs/users/">their role</a> opens.</p>

<h2 id="import">Import a dump over it</h2>
<p><strong>Import</strong>, on the Overview, takes a <code>.zip</code>, <code>.sql.gz</code> or <code>.sql</code> dump and puts it in the place of <strong>everything the database holds</strong>. It is for the managers of the database, and you type its name to confirm. A <code>.zip</code> holds one <code>.sql</code> file, without a password.</p>
<p>What was there is copied first and kept for a week, like the file. If the dump does not load, that copy goes back in by itself. Its users, addresses and backups stay as they are. To look at a dump before it changes anything, <a href="/docs/backups/#upload">upload it among the copies</a> instead.</p>

<h2 id="limit">Size limit</h2>
<p>Set by admins in <em>Settings</em>, in megabytes or gigabytes. At 90% Mario <a href="/docs/notifications/">tells you</a>. Over the limit, the users of the database can still read and delete, but not add: they get the right to write back once it is under.</p>

<h2 id="duplicate">Duplicate</h2>
<p><em>Settings → Duplicate</em> makes a new database with everything this one holds now, which then goes its own way. It can <strong>replace personal data</strong> on the way, and be reached from the same addresses. For a copy that stays up to date, make a <a href="/docs/mirrors/">mirror</a>.</p>

<h2 id="adopt">Databases Mario did not make</h2>
<p>Databases that are already on the server, or that somebody created by hand, are named under the list, each with its <strong>Add</strong> button. Nothing in them changes; from then on they have the same tabs as the rest. The accounts made by hand keep working, and the <a href="/docs/problems/#checkup">checkup</a> points them out.</p>

<h2 id="delete">Delete</h2>
<p><em>Settings → Danger zone</em>. You type the name and confirm your password. <em>Make a last copy first</em> is ticked: if that copy fails, the database is not deleted. The copies already made stay in <em>Backups</em>, where a deleted database can be restored as a new one.</p>
<?php },
];

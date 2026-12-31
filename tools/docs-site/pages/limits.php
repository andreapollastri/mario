<?php

return [
    'path' => '/docs/limits/',
    'title' => 'Limits and alerts',
    'description' => 'Keep one application from taking the whole MariaDB server: connections and queries per user, queries that are stopped, idle transactions, size limits, API rate limits, and the thresholds of the alerts.',
    'lead' => 'One bad query should not stop everybody. Limits on users, on databases, on the server and on tokens, and a word before they are reached.',
    'og' => ['title' => 'One bad query {stops itself}', 'kicker' => 'Docs · Watch it'],
    'body' => function () { ?>

<?= shot('limits', 'Limits and alerts of the shop: stop queries after so many seconds, close idle transactions, and when to notify') ?>

<h2 id="where">Where they are</h2>
<?= table(['On', 'What you can limit', 'Who enforces it'], [
    ['A <a href="/docs/access/#users">database user</a>', 'Connections at once; seconds per query; queries, changes and new connections in an hour', 'MariaDB: the statement fails with its own error'],
    ['A database', 'Seconds a query can run; seconds a transaction can sit idle; <a href="/docs/databases/#limit">size</a>', 'Mario, which looks every 15 seconds: it stops the query, or closes the connection, and says so'],
    ['The server', 'Connections, for all and for one user; idle connections; how long to wait for a locked row; the largest statement', 'MariaDB'],
    ['An <a href="/docs/api/#tokens">API token</a>', 'Requests a minute, addresses, databases, days', 'The panel'],
]) ?>
<p>The limits of a database apply to its applications, not to Mario’s own copies and restores.</p>
<?= callout('<p>Start from the <strong>seconds a query can run</strong> on the databases with a public website: 30 is generous. An idle transaction keeps its locks: 60 seconds are plenty for nearly everybody.</p>', 'tip') ?>

<h2 id="server">The server</h2>
<?= shot('server-limits', 'Limits and alerts of the server: the thresholds of the alerts, and the limits of MariaDB') ?>
<p><em>Monitor → Settings → Limits and alerts</em>, for admins. The number of connections follows the memory of the server unless you set it here.</p>

<h2 id="alerts">When you are told</h2>
<?= table(['What', 'Usual threshold'], [
    ['A query is slow after', '1 second'],
    ['Slow queries of one database in an hour', '30'],
    ['A query has been running for', '300 seconds'],
    ['A query has been waiting for a lock for', '30 seconds'],
    ['Connections in use', '80% of the limit'],
    ['Processor busy for ten minutes', '90%'],
    ['Memory in use', '95%'],
    ['Swap in use', '75%'],
    ['Sign-ins refused in an hour', '50'],
    ['Disk, and the size limit of a database', '90%'],
]) ?>
<p>All but the last can be changed or emptied, for the server or for one database. What stays true is said once, not every minute. Where it is said: <a href="/docs/notifications/">Notifications</a>.</p>
<?php },
];

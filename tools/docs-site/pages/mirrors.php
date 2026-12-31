<?php

return [
    'path' => '/docs/mirrors/',
    'title' => 'Mirrors',
    'description' => 'Read-only MariaDB databases that refresh themselves on a schedule from another database, here or on another server, keep a history, can replace personal data, and freeze when the source loses its rows.',
    'lead' => 'A mirror is a read-only database that refreshes itself on a schedule from another one, and remembers what it was before.',
    'og' => ['title' => 'Yesterday’s data, {at hand}', 'kicker' => 'Docs · Databases'],
    'body' => function () { ?>

<?= shot('mirror', 'shop_dev, a mirror of shop with personal data replaced: how it was, the last run, its history and its schedule') ?>

<h2 id="which">Backup, mirror or transfer?</h2>
<?= table(['You want', 'Use'], [
    ['To go back if something goes wrong', 'A <a href="/docs/backups/">backup</a>: a file, here or on S3 or SFTP'],
    ['A second database to read from, always fresh', 'A <strong>mirror</strong>: a database nobody can write to, with a history'],
    ['To move a database, or hand it over', 'A <a href="/docs/transfers/">transfer</a>: what arrives is a normal database, that goes its own way'],
]) ?>

<h2 id="for">What for</h2>
<ul>
  <li><strong>Development and tests</strong> on the real shape and size, with <a href="/docs/anonymization/">invented people</a> in it, fresh every morning.</li>
  <li><strong>Reports</strong> that would slow production down.</li>
  <li><strong>Yesterday</strong>, one click away: “what did this row say before the import?”</li>
  <li><strong>A second home</strong> for a database that lives on another server: mirror it here.</li>
</ul>

<h2 id="make">Make one</h2>
<p><em>Transfers → Mirrors → New mirror</em>, or the <em>Mirrors</em> tab of a database. Choose where the source is — this server, or <a href="/docs/transfers/#connections">another MariaDB or MySQL server</a> — then the database, a name, one or more rules — every hour, 6 or 12 hours, every day, every week — and for how many days to keep each state. By default every day at 04:00, kept for 14 days. Admins make mirrors.</p>
<?= shot('mirrors', 'The Mirrors page: shop_dev follows shop, how old it is, how many versions it keeps and when it refreshes next') ?>
<p>The page lists every mirror with its source, how old its data is, how many versions it keeps and when it refreshes next. <strong>Refresh now</strong> does not wait for the schedule.</p>
<p>It has its own addresses and users, like any database. Whatever scope a user has, on a mirror it is <strong>Read</strong>: only Mario writes there. Triggers and events are not copied: a mirror does nothing by itself.</p>

<h2 id="refresh">What a refresh does</h2>
<ol>
  <li><strong>Copies the source</strong>, all at the same moment. Personal data is replaced here, if you asked for it.</li>
  <li><strong>Checks for losses</strong>: see <a href="#freeze">below</a>.</li>
  <li><strong>Prepares the new version beside the old one</strong>, in a temporary database. Applications go on reading the old one.</li>
  <li><strong>Exchanges all the tables in one statement.</strong> Nobody ever sees half a copy.</li>
  <li><strong>Keeps the copy</strong> in the history, for as long as its rule says.</li>
</ol>

<h2 id="history">History</h2>
<p>Each run keeps its copy. Restore one into the source, or into a new database, or download it. Old ones expire by their rule.</p>

<h2 id="freeze">It freezes</h2>
<p>If the source suddenly has far fewer rows or tables — a quarter of them gone — the mirror does <strong>not</strong> follow. It keeps what it had, nothing in its history expires, and the admins <a href="/docs/notifications/">are told</a>. Then a person decides:</p>
<ul>
  <li>the data was lost by mistake: restore it from the mirror;</li>
  <li>the source is right, somebody cleaned up: <strong>Accept</strong>, and it goes on from there.</li>
</ul>
<p>The threshold is <code>MARIO_MIRROR_FREEZE_PERCENT</code>, see <a href="/docs/configuration/">Configuration</a>.</p>
<?php },
];

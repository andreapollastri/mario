<?php

return [
    'path' => '/docs/problems/',
    'title' => 'Problems: N+1, indexes, injections',
    'nav' => 'Problems and N+1',
    'h1' => 'Problems it finds',
    'description' => 'Mario records the queries of an application and finds N+1 queries, missing indexes, writes one row at a time, SQL injection and passwords in clear, with the fix; a nightly checkup looks at structure, access and copies.',
    'lead' => 'Most databases are slow, or at risk, because of a few things nobody noticed. Mario looks for them and says, in plain words, what to do.',
    'og' => ['title' => 'It finds {your N+1}', 'kicker' => 'Docs · Watch it'],
    'body' => function () { ?>

<?= clips(['problems'], ['caption' => 'A minute of the sample shop, recorded: the N+1 behind the list of orders, and a condition that should not be there.']) ?>

<h2 id="recorder">The recorder</h2>
<p><em>Monitor → Problems → Record its queries</em>, on a database: every query it receives, for 30 seconds, 1, 3, 5 or 15 minutes. Mario splits what each connection sent into <strong>requests</strong>, and looks at each one the way you would with a debug bar — except that the application needs nothing installed, and it is production, with its real data.</p>
<?= shot('recording', 'A one-minute recording: 163 requests, 1,691 queries, the problems found, and the slowest requests query by query') ?>
<p>It can also run <strong>by itself</strong>, for a minute every few hours: a problem that comes with a deploy is in your notifications the same day.</p>
<?= callout('<p>Recording writes every statement of the server to a file, so expect it to be a little slower for that time; it stops by itself, one database at a time. Values are looked at and then replaced: what Mario keeps are the shapes of the queries, with an example.</p>', 'note') ?>

<h2 id="queries">In the queries</h2>
<?= table(['Problem', 'What it saw', 'What it says to do'], [
    ['<strong>N+1 queries</strong>', 'One list, then the same query once for each of its rows', 'Load them together: <code>Order::with(\'customer\')</code>, or one <code>WHERE id IN (…)</code>'],
    ['The same query again and again', 'Identical query and values in one request', 'Keep the answer for the request'],
    ['Writes one row at a time', 'Fifteen or more equal writes in a row', 'One <code>INSERT</code> with many rows, <code>upsert()</code>, or a transaction around them'],
    ['Reads the whole table', 'Thousands of rows read to return a few', 'The index to add'],
    ['Search that no index can help', '<code>LIKE \'%word%\'</code> on a large table', 'A full-text index, or a search that starts with the word'],
    ['Pages far from the first', '<code>OFFSET 20000</code>', 'Page by key: <code>cursorPaginate()</code>'],
    ['Random order', '<code>ORDER BY RAND()</code>', 'Pick random keys first'],
    ['Reads without a limit', 'More than a thousand rows for one request', 'A limit, or only the columns you need'],
    ['Transaction kept open', 'Locks held while the application does something else', 'Do the slow work before or after it'],
    ['Too many queries for one request', '150 or more', 'Where they come from, by shape'],
]) ?>
<p>The advice for N+1 is written for Laravel, because the shape of Eloquent’s queries says which relation is missing; the problem itself is found whatever the application is written in.</p>

<h2 id="security">Security, in the queries</h2>
<?= table(['Problem', 'What it saw'], [
    ['<strong>SQL injection</strong>', 'A condition that is always true (<code>OR 1=1</code>), a <code>UNION</code> on the system tables, <code>SLEEP()</code>, comments that cut the query: somebody’s input became SQL'],
    ['<strong>Attack attempt</strong>', 'The same, but inside a value: your application escaped it, and somebody is trying'],
    ['Password in clear', 'A column that looks like a password written or compared with something that is not a hash'],
    ['Write without a <code>WHERE</code>', '<code>UPDATE</code> or <code>DELETE</code> on every row'],
    ['Application signed in as root', 'An account that can do everything, used by an application'],
]) ?>
<p>The first two reach the admins at once, whatever hour it is. They are found in recordings and among the slow queries — where a <code>SLEEP()</code> ends up by itself.</p>
<?= callout('<p>It is a smoke detector, not a wall: it sees what passes while it looks. Prepared statements in your application are what stops an injection.</p>', 'warn') ?>

<h2 id="checkup">The checkup</h2>
<p>Every night at 05:20, or with <strong>Check now</strong>, and for each database:</p>
<?= table(['About', 'What it looks for'], [
    ['Structure', 'Tables without a primary key; indexes that repeat another, or that nobody used in a week; keys of different types on the two sides of a relation; counters near the end of their type; tables on MyISAM; <code>utf8</code> that cannot hold an emoji; space to take back'],
    ['Data', 'Passwords and tokens in clear, or with MD5 and SHA-1'],
    ['Access', 'Open to any address, or to a very wide network; without TLS; rights nobody uses; users not seen in 90 days; passwords older than a year, or that are easy to guess; accounts made outside Mario; SSH that lets in with a password'],
    ['Copies', 'None, or too old; only on this server; never tried'],
]) ?>
<?= shot('problems', 'The problems of the shop: SQL injection and N+1 first, each with what was seen and what to do') ?>
<p>Each problem has what was seen, what to do, and often the SQL. It goes away by itself when it is solved. <strong>Ignore</strong> it when it is on purpose. The same list is in <a href="/docs/api/">the API</a>, for a pipeline that wants to fail on it.</p>
<?php },
];

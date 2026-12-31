<?php

return [
    'path' => '/docs/monitor/',
    'title' => 'Monitor',
    'description' => 'See what a MariaDB server is doing: slow queries grouped by shape with their plan, live queries and locks, processor, memory and connections over time, refused sign-ins, the error log.',
    'lead' => 'What the server is doing now, what it did in the last month, and which query to look at first.',
    'og' => ['title' => 'Which query, {since when}', 'kicker' => 'Docs · Watch it'],
    'body' => function () { ?>

<?= shot('monitor', 'The Monitor page of the server: processor, memory, connections and queries over time') ?>
<p><em>Monitor</em> in the top bar is the whole server, for admins. Each database has its own <em>Monitor</em> tab, for its managers. Metrics are kept for 30 days.</p>

<h2 id="slow">Slow queries</h2>
<?= shot('slow-queries', 'Slow queries of the shop, grouped by shape: how many times, how long in all, the slowest run, the rows read') ?>
<p>MariaDB writes down every query that takes longer than a second (<em>Monitor → Settings → Limits and alerts</em> changes that). Mario groups them by <strong>shape</strong> — the same query with other values is one line — and sorts them by the time they took in all, which is usually where to start. A query that takes two seconds once a day matters less than one that takes a second every second.</p>
<?= shot('slow-query', 'One slow query: its last thirty days, its slowest run, its plan step by step, and the index to add') ?>
<p>Open one for its thirty days, its slowest run with the values it had, its <strong>plan</strong> drawn step by step, and — when an index would help — the <code>CREATE INDEX</code> to run. Mario tells you when it is worth it; it never adds one by itself.</p>

<h2 id="live">Live</h2>
<p>Who is connected, from where, what runs now and for how long. A query waiting for a lock names the one that holds it. Stop a query, or close a connection, from there.</p>

<h2 id="usage">Usage</h2>
<p>Size, rows read and changed, connections and largest tables of each database, over 24 hours, 3, 7 or 30 days, are on its <a href="/docs/databases/#overview">Overview</a>. The <em>Dashboard</em> adds them up for the databases you see, and names the busiest ones; admins also find there the queries, the processor and the memory of the server.</p>

<h2 id="recorder">The recorder</h2>
<p>Slow queries are only part of the story: an N+1 is made of fast ones. The recorder keeps <strong>every</strong> query of a database for 30 seconds to 15 minutes, and tells you what your application is really doing. See <a href="/docs/problems/#recorder">Problems</a>.</p>

<h2 id="sign-ins">Refused sign-ins</h2>
<p>From which addresses, as which users, since when. Names you know from an address you know are an application with an old password; <code>root</code> and <code>admin</code> from addresses you do not know are somebody trying. With the <a href="/docs/firewall/">firewall</a> on, an address is blocked after 100 of them in two days.</p>

<h2 id="log">Error log</h2>
<p>The end of MariaDB’s own log, with a search box and the levels: errors, warnings, notes.</p>

<h2 id="performance">Performance</h2>
<p>How MariaDB is set for this server and why, with the swap: see <a href="/docs/performance/">Performance</a>.</p>
<?php },
];

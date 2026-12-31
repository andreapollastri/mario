<?php

return [
    'path' => '/docs/performance/',
    'title' => 'Performance and swap',
    'nav' => 'Performance',
    'description' => 'How Mario tunes MariaDB by itself: buffer pool, connections, redo log and disk settings from the memory, processors and disk of the server, a safe and a fast profile, and swap that grows and shrinks.',
    'lead' => 'Out of the box MariaDB is set for a machine with 128 MB to spare. Mario sets it for the one it runs on, again whenever that changes, and shows you what and why.',
    'og' => ['title' => 'Set for {this server}', 'kicker' => 'Docs · Run it'],
    'body' => function () { ?>

<?= shot('performance', 'Monitor, Performance: memory, processors and disk of the server, what is set from them, the swap, and the choices') ?>

<h2 id="what">What it sets</h2>
<p>The system, PHP, its workers and Caddy get their part of the memory first, then the connections; what is left is the <strong>buffer pool</strong>, where MariaDB keeps the data it uses. Some examples:</p>
<?= table(['Server', 'Buffer pool', 'Connections', 'Redo log', 'Swap to begin with'], [
    ['1 GB, 1 processor, SSD', '400 MB', '60', '96 MB', '1.75 GB'],
    ['2 GB, 2 processors, SSD', '1 GB', '110', '256 MB', '2 GB'],
    ['4 GB, 2 processors, NVMe', '2.4 GB', '200', '512 MB', '4 GB'],
    ['8 GB, 4 processors, NVMe', '5.4 GB', '380', '2 GB', '4 GB'],
    ['16 GB, 8 processors, NVMe', '10.9 GB', '740', '4 GB', '4 GB'],
    ['64 GB, 16 processors, NVMe', '48 GB', '1,000', '8 GB', '4 GB'],
]) ?>
<ul>
  <li><strong>The disk</strong> decides how much work InnoDB gives it at once — 2,000 operations a second on NVMe, 1,000 on an SSD, 200 on spinning disks — and whether it groups neighbouring pages.</li>
  <li><strong>The processors</strong> decide how many threads read, write and clean up.</li>
  <li><strong>The query cache is off</strong>: on servers with more than one processor it costs more than it gives.</li>
  <li><strong>If memory runs short</strong>, MariaDB 11.8 gives some of the buffer pool back by itself, down to a floor, instead of being killed; the kernel is also told to end anything else before it.</li>
</ul>
<p>What can change while MariaDB runs changes at once. For the rest the page says that a restart is due and offers it — a few seconds, and never while a copy or a restore is running. Resize the server and Mario notices within two minutes.</p>

<h2 id="choices">Your choices</h2>
<?= table(['Choice', 'Values', 'What it means'], [
    ['Profile', '<strong>Fast</strong>, Safe', 'Fast writes commits to the disk once a second: a crash of the <em>server</em> — not of MariaDB — can lose the last second. Safe waits for the disk at every commit: for payments and orders. Writing is slower.'],
    ['Memory', 'automatic, or a percentage', 'The part of the memory for the buffer pool. Lower it when something else runs on the server.'],
    ['Connections', 'automatic, or a number', 'At the same time, for all databases together.'],
    ['Swap', 'automatic, off, or gigabytes', 'See below.'],
    ['Automatic', 'on, off', 'Off: Mario leaves the settings as they are, whatever happens to the server.'],
]) ?>
<p>From <em>Monitor → Settings → Performance</em>, or <code>sudo mario tune set profile=safe memory=50</code>.</p>

<h2 id="swap">Swap that follows</h2>
<p>A database server should not swap — but the night a report asks for twice the memory, swap is the difference between slow and dead. With <em>automatic</em>:</p>
<ul>
  <li>it starts with a file of 2 to 4 GB, never more than a tenth of the free disk;</li>
  <li>when <strong>more than 75%</strong> of it is in use, another file is added, up to twice the memory of the server, always leaving a tenth of the disk free;</li>
  <li>after <strong>half an hour of calm</strong>, the last one is taken away again;</li>
  <li><code>vm.swappiness</code> is 10, so memory comes first, and compressed swap in memory (zswap) is in front of the disk where the kernel has it.</li>
</ul>
<p>A swap file or partition of yours counts, and is never touched. In a container the swap belongs to the host, and Mario leaves it alone.</p>

<h2 id="own">Settings of your own</h2>
<p>Mario writes <code>/etc/mysql/mariadb.conf.d/90-mario-tuning.cnf</code> again at every change. Yours go in a file that comes after it, which wins and is never touched:</p>
<?= code(<<<'TXT'
[mariadbd]
innodb_ft_min_token_size = 2
long_query_time = 0.5
TXT, 'ini', '/etc/mysql/mariadb.conf.d/99-local.cnf') ?>

<h2 id="queries">The rest is in the queries</h2>
<p>No setting makes up for a missing index. When the server is busy, start from <a href="/docs/monitor/#slow">Slow queries</a> and <a href="/docs/problems/">Problems</a>.</p>
<?php },
];

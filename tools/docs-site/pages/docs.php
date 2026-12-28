<?php

return [
    'path' => '/docs/',
    'title' => 'Documentation',
    'nav' => 'Overview',
    'description' => 'The Mario documentation: install your own MariaDB server on one Ubuntu machine, run it from a panel, decide who connects and from where, keep copies that were tried, and find what is wrong in your queries.',
    'lead' => 'Mario turns an Ubuntu server into a MariaDB server you can hand out: databases, users and addresses from a web panel or a JSON API; copies, mirrors and transfers; a monitor that reads your queries; and a machine that tunes and updates itself.',
    'og' => ['title' => 'The Mario documentation', 'kicker' => 'Docs'],
    'body' => function () { ?>

<?= cards([
    ['/docs/quickstart/', 'Quickstart', 'Two DNS records and one command: what the installer asks, what it sets up, and the first connection.', 'terminal'],
    ['/docs/databases/', 'Databases', 'Create, duplicate, limit and delete them, or take over the ones that are already there.', 'database'],
    ['/docs/access/', 'Users and addresses', 'One scope per database, limits per user, and the list of addresses each database accepts.', 'key'],
    ['/docs/backups/', 'Backups', 'Copies on a schedule, here and on S3 or SFTP, each one restored to prove it works.', 'archive'],
    ['/docs/problems/', 'Problems', 'N+1 queries, missing indexes, SQL injection: what the monitor looks for and what to do.', 'bug'],
    ['/docs/api/', 'The API', 'A hundred JSON endpoints with an OpenAPI spec, and one call that makes a database ready for a deploy.', 'code'],
]) ?>

<h2>Mario in one minute</h2>
<?= clips(['access', 'problems', 'backups'], ['label' => 'The addresses of a database, the N+1 queries of an application, and copies that were tried, in the Mario panel']) ?>
<p>A database on its own server is the right place for it, until somebody has to look after that server. Mario does:</p>
<ul>
  <li><strong>MariaDB, as it is</strong> — the long-term release from Ubuntu’s archive, reached directly on port 3306 with TLS. No proxy in between, no driver of ours: whatever speaks MySQL works.</li>
  <li><strong>Access you can explain</strong> — a user has one scope on each database, a database has a list of addresses. Whoever is not in the list finds the port closed.</li>
  <li><strong>Copies you can trust</strong> — on a schedule, elsewhere too, and restored into an empty database to prove it. Mirrors with a history. Copies without personal data for developers.</li>
  <li><strong>Eyes on the queries</strong> — slow ones, N+1, missing indexes, injection attempts, in plain words with the fix.</li>
  <li><strong>A server that keeps itself</strong> — tuned to its memory and disk, with swap that grows and shrinks, and updated every night with a way back.</li>
</ul>

<h2>Where to go next</h2>
<?= cards([
    ['/docs/connect/', 'Connect your apps', 'Laravel, PHP, Node.js, Python and the command line, with the certificate checked.'],
    ['/docs/anonymization/', 'Anonymization', 'What replaces names, emails and phone numbers in the copies that leave production.'],
    ['/docs/performance/', 'Performance', 'What Mario sets, from what, and how to have it your way.'],
    ['/docs/updates/', 'Updates', 'Mario, MariaDB and Ubuntu: when, how, and the way back.'],
    ['/docs/cli/', 'The CLI', '<code>mario</code> on the server: status, admins, tokens, updates, tuning, firewall.'],
    ['/docs/local-demo/', 'Try it on your laptop', 'The whole panel with sample databases, in one container.'],
]) ?>

<?= callout('<p><strong>Prefer to read it all at once?</strong> The whole documentation is one plain-text file for you or your agent: <a href="/llms-full.txt">llms-full.txt</a>. Its index is <a href="/llms.txt">llms.txt</a>.</p>', 'tip') ?>
<?php },
];

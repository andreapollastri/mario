<?php

return [
    'path' => '/docs/users/',
    'title' => 'People and roles',
    'description' => 'Admins and users of the Mario panel: one role on each database — viewer with anonymized data, viewer, editor, manager — accounts by link, from the API and from single sign-on.',
    'lead' => 'People sign in to the panel; applications sign in to MariaDB. This page is about people: who they are, and what they can do in each database.',
    'og' => ['title' => 'One role, {each database}', 'kicker' => 'Docs · People'],
    'body' => function () { ?>

<?= shot('users', 'Settings, Users: an admin and three users, with the databases and the role of each one') ?>

<h2 id="kinds">Admins and users</h2>
<p>An <strong>admin</strong> runs the server: every database, connections, people, updates, settings. A <strong>user</strong> sees the databases assigned to them, and nothing else — not even that others exist.</p>

<h2 id="roles">Roles on a database</h2>
<?= table(['Role', 'Can'], [
    ['<strong>Viewer, anonymized data</strong>', 'Browse tables and export them with <a href="/docs/anonymization/">personal data replaced</a>. The real values never reach their browser. No SQL.'],
    ['<strong>Viewer</strong>', 'Browse, export, run <code>SELECT</code>s'],
    ['<strong>Editor</strong>', 'The same, and add, change and delete rows, with the editor or with SQL'],
    ['<strong>Manager</strong>', 'Everything in that database: structure, database users, addresses, copies, restores, anonymization, monitor, limits'],
]) ?>
<p>The role is enforced by MariaDB: what a viewer types in the SQL console runs with an account that can only read that database.</p>
<p>Creating and deleting databases, size limits, mirrors, transfers and connections are for admins.</p>

<h2 id="add">Add somebody</h2>
<p><em>Settings → Users → Add a user</em>: name, email, admin or user, and a role on each database. Type a password, or <strong>send them a link</strong> to choose their own (needs <a href="/docs/email/">email</a>). Accounts can also come from <a href="/docs/single-sign-on/">single sign-on</a> at the first sign-in, or from <code>/api/users</code>.</p>
<p>The first admin is made by the installer. From the server, another one — or a new password for one who forgot it:</p>
<?= code(<<<'TXT'
sudo mario admin you@example.com
TXT, 'bash') ?>

<h2 id="leave">When somebody leaves</h2>
<p>Delete the account: its sessions and API tokens stop at once. Database users are not tied to people, so if they knew a password of one, change it on its page. The <a href="/docs/audit-log/">audit log</a> says what they looked after.</p>
<p>Admins cannot delete themselves or change their own role, so a server always has one.</p>
<?php },
];

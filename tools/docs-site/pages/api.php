<?php

return [
    'path' => '/docs/api/',
    'title' => 'The API',
    'description' => 'A JSON API for a MariaDB server: provision a database with its user, addresses and copies in one call, tokens limited by address, database and rate, long work as tasks, and an OpenAPI spec with a hundred endpoints.',
    'lead' => 'Everything the panel does with databases, as JSON: a hundred endpoints, an OpenAPI spec, and tokens you can keep on a short leash.',
    'og' => ['title' => 'One call, {one database}', 'kicker' => 'Docs · Use it'],
    'body' => function () { ?>

<h2 id="spec">The spec</h2>
<p>On your panel: <code>/api/docs</code> is a page where you can read and try every call, <code>/api/openapi.yaml</code> the file for your generators and agents.</p>
<?= shot('api', 'The API page of the panel: the endpoints by group, each with its fields and a try-it form') ?>

<h2 id="tokens">Tokens</h2>
<p><em>Settings → API tokens</em>, or on the server:</p>
<?= code(<<<'TXT'
sudo mario token you@example.com --name=deploy --from=203.0.113.24 --database=shop --days=365
TXT, 'bash') ?>
<p>A token acts as its owner, never with more rights, and can have fewer:</p>
<?= table(['Limit', 'On the server'], [
    ['Read only', '<code>--read-only</code>'],
    ['Only from some addresses or networks', '<code>--from=ADDRESS</code>, once for each'],
    ['Only some databases', '<code>--database=NAME</code>, once for each'],
    ['Requests a minute (600 unless you say)', '<code>--per-minute=N</code>'],
    ['Until a day', '<code>--days=N</code>'],
]) ?>
<p>Send it with every request. <code>GET /api/me</code> says who it is and what it can do.</p>
<?= code(<<<'TXT'
curl https://panel.example.com/api/databases -H "Authorization: Bearer $MARIO_TOKEN"
TXT, 'bash') ?>

<h2 id="provisioning">A database in one call</h2>
<p>For deploys, staging environments, a database per customer:</p>
<?= code(<<<'TXT'
curl -X POST https://panel.example.com/api/databases/provision \
  -H "Authorization: Bearer $MARIO_TOKEN" -H "Content-Type: application/json" \
  -d '{"name": "shop", "networks": ["203.0.113.24"], "user": {"name": "shop_app"}}'
TXT, 'bash') ?>
<?= code(<<<'TXT'
{
  "data": {
    "database": { "name": "shop", "access": "list", "networks": [ … ], … },
    "user": { "name": "shop_app", "require_tls": true, … },
    "env": {
      "DB_CONNECTION": "mariadb",
      "DB_HOST": "db.example.com",
      "DB_PORT": 3306,
      "DB_DATABASE": "shop",
      "DB_USERNAME": "shop_app",
      "DB_PASSWORD": "…",
      "MYSQL_ATTR_SSL_CA": "/etc/ssl/certs/ca-certificates.crt"
    },
    "backup_plan": { "enabled": true, … }
  }
}
TXT, 'json') ?>
<p><code>env</code> goes straight into an <code>.env</code>. The password is in this answer only. If the user cannot be made, no database is left behind.</p>

<h2 id="tasks">Long work</h2>
<p>Copies, restores, mirrors, transfers and recordings answer <code>202</code> with a <strong>task</strong>: it waits in a queue, and a <a href="/docs/how-it-works/#tasks">worker</a> does it. Ask <code>GET /api/tasks/{id}</code> how it is going, or let a <a href="/docs/notifications/#webhook">webhook</a> tell you.</p>
<?= code(<<<'TXT'
task=$(curl -s -X POST https://panel.example.com/api/databases/shop/backups \
  -H "Authorization: Bearer $MARIO_TOKEN" | jq -r .task.id)

curl -s https://panel.example.com/api/tasks/$task -H "Authorization: Bearer $MARIO_TOKEN" | jq .data.status
TXT, 'bash', 'A copy before a migration') ?>
<?= table(['Field', 'What it says'], [
    ['<code>status</code>', '<code>pending</code>, <code>running</code>, <code>completed</code>, <code>failed</code> or <code>cancelled</code>'],
    ['<code>text</code>', 'The same in a sentence: what it is doing, what it waits for, or how it went'],
    ['<code>percent</code>', 'How far it is, when that can be known'],
    ['<code>attempt</code>, <code>run_after</code>', 'What fails on a schedule is tried again: which attempt this is, and when it starts'],
]) ?>
<p><code>POST /api/tasks/{id}/cancel</code> stops one, <code>POST /api/tasks/{id}/retry</code> tries again what failed. For a database too large to download on the spot, <code>POST /api/databases/{name}/exports</code> writes the file in the background; when the task is <code>completed</code>, it is at <code>GET /api/tasks/{id}/download</code> for a day.</p>

<h2 id="endpoints">What is there</h2>
<?= table(['Group', 'Under', 'What'], [
    ['Databases', '<code>/api/databases</code>', 'Create, provision, duplicate, change, delete; usage; the addresses it accepts'],
    ['Database users', '<code>/api/db-users</code>', 'Create, scopes, limits, lock, password'],
    ['Copies', '<code>/api/databases/{name}/backups</code>, <code>/api/backups</code>', 'Make, schedule, upload, download, restore, try, send elsewhere'],
    ['Mirrors', '<code>/api/mirrors</code>', 'Make, refresh, schedule, accept'],
    ['Data', '<code>/api/databases/{name}/tables</code>, <code>…/query</code>, <code>…/export</code>, <code>…/exports</code>', 'Structure, rows, SQL, exports on the spot or in the background, anonymization rules'],
    ['Monitor', '<code>/api/databases/{name}/problems</code>, <code>…/slow-queries</code>, <code>…/recordings</code>, <code>/api/server</code>', 'Problems, checkups, slow queries, recordings, who is connected, limits, metrics'],
    ['Transfers', '<code>/api/transfers</code>, <code>/api/syncs</code>, <code>/api/connections</code>', 'Imports, exports, the ones that repeat, other servers and storage'],
    ['Tasks', '<code>/api/tasks</code>', 'What runs, what waits and how it went; stop, try again, download'],
    ['People', '<code>/api/users</code>', 'Accounts of the panel and their databases'],
]) ?>

<h2 id="errors">Errors</h2>
<p><code>401</code> no token, or a wrong one; <code>403</code> not allowed, or not from this address; <code>404</code> not there — or not yours; <code>422</code> with an <code>errors</code> object, field by field; <code>429</code> too many requests, with <code>Retry-After</code>; <code>503</code> MariaDB does not answer.</p>
<?php },
];

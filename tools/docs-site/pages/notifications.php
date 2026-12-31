<?php

return [
    'path' => '/docs/notifications/',
    'title' => 'Notifications',
    'description' => 'What Mario tells you and where: the bell of the panel, email, signed webhooks, Slack, Discord and Telegram; failed backups, slow queries, N+1, injections, full disks, updates and refused sign-ins.',
    'lead' => 'Mario tells you when something needs you, in the bell of the panel and, if you add them, by email, webhook, Slack, Discord or Telegram. Each channel picks its events.',
    'og' => ['title' => 'Told when it matters, {where you look}', 'kicker' => 'Docs · Watch it'],
    'body' => function () { ?>

<h2 id="events">Events</h2>
<?= table(['Group', 'What'], [
    ['Errors', 'A backup failed, did not pass its restore test, or did not reach S3 or SFTP · a mirror could not be refreshed · a restore, a duplicate or a transfer failed · an update failed · no <a href="/docs/how-it-works/#tasks">worker</a> is there, so backups and transfers wait · MariaDB does not answer, or was restarted'],
    ['Performance', 'Many slow queries · a query running for too long, stopped by its limit, or waiting for a lock · deadlocks · a <a href="/docs/problems/">problem</a> found: N+1, a missing index, a counter near its end · processor, memory or swap at their limit'],
    ['Space and limits', 'The disk almost full · a database near its size limit, or over it · connections near their limit'],
    ['Backups and transfers', 'A backup finished · a restore, a duplicate or a transfer finished'],
    ['Updates', 'A new version is available · Mario was updated'],
    ['Sign-ins and security', 'SQL injection, or an attempt · a security problem · a database opened to any address · MariaDB refuses many sign-ins · too many failed sign-ins on the panel · an admin signed in · a panel user or a database user created · a mirror froze after its source lost data'],
]) ?>
<p>A few chatty ones — a backup finished, an admin signed in, a deadlock, a database user created — are not in the bell unless you add them. The thresholds are in <a href="/docs/limits/#alerts">Limits and alerts</a>.</p>

<h2 id="bell">The bell</h2>
<p>It counts what you have not read, and each entry links to what it is about. Admins get the events picked in <em>Settings → Notifications → In the panel</em>; the managers of a database get what is about their databases.</p>

<h2 id="channels">Channels</h2>
<?= shot('notifications', 'Settings, Notifications: the channels with their events and the last message of each one') ?>
<p><em>Settings → Notifications → Add a channel</em>: a name, where it goes, the events it wants. <em>Send a test</em> checks it at once.</p>
<?= table(['Channel', 'What it needs'], [
    ['Email', 'One or more addresses, and <a href="/docs/email/">email</a> set up'],
    ['Webhook', 'A URL and, if you want, a secret for the signature'],
    ['Slack', 'An incoming-webhook URL'],
    ['Discord', 'A channel webhook URL'],
    ['Telegram', 'A bot token and a chat id'],
]) ?>
<p>URLs, tokens and secrets are stored encrypted.</p>

<h2 id="webhook">Webhooks</h2>
<?= code(<<<'TXT'
POST /hooks/mario
X-Mario-Event: problem.found
X-Mario-Timestamp: 1775012400
X-Mario-Signature: sha256=5f1c…

{
  "event": "problem.found",
  "level": "warning",
  "title": "shop: N+1 queries",
  "body": "…",
  "url": "https://panel.example.com/databases/shop/monitor/problems",
  "database": "shop",
  "context": { … },
  "app": "Mario Panel",
  "panel": "https://panel.example.com",
  "sent_at": "2026-04-01T03:00:00+00:00"
}
TXT, 'text') ?>
<p>With a secret, the signature is the HMAC-SHA256 of the timestamp, a dot and the body. Refuse a request that does not match, or that is old:</p>
<?= code(<<<'TXT'
$expected = 'sha256='.hash_hmac('sha256', $request->header('X-Mario-Timestamp').'.'.$request->getContent(), $secret);

abort_unless(
    hash_equals($expected, (string) $request->header('X-Mario-Signature'))
        && abs(time() - (int) $request->header('X-Mario-Timestamp')) < 300,
    401,
);
TXT, 'php') ?>
<?php },
];

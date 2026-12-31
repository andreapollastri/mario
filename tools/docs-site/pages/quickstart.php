<?php

return [
    'path' => '/docs/quickstart/',
    'title' => 'Quickstart',
    'description' => 'Install Mario on a fresh Ubuntu 26.04 server: the DNS records, one command, what it asks, what it sets up and where, and the first database.',
    'lead' => 'A fresh Ubuntu 26.04 server, one or two DNS records, one command. The installer takes about a minute; most of it is Ubuntu’s packages.',
    'og' => ['title' => 'From a fresh server to {your first database}', 'kicker' => 'Docs · Start'],
    'body' => function () { ?>

<h2 id="before">Before you start</h2>
<ul>
  <li><strong>Ubuntu 26.04</strong> on a server or VPS of its own, x86-64 or ARM, with <code>sudo</code>. 1 GB of memory is enough to begin; Mario adapts to what it finds.</li>
  <li><strong>A name for the database</strong>, such as <code>db.example.com</code>, and one for the panel, such as <code>panel.example.com</code>: an <code>A</code> or <code>AAAA</code> record to the server. One name for both is fine.</li>
  <li><strong>Ports 80 and 443</strong> open to everybody (Let’s Encrypt, the panel), and <strong>3306</strong> open in the firewall of your provider: on the server, Mario opens it only to the addresses you list.</li>
</ul>
<?= callout('<p>Use a server that does nothing else. If MariaDB already runs there, its databases stay and Mario can <a href="/docs/databases/#adopt">take them over</a>, but its configuration becomes Mario’s.</p>', 'note') ?>

<h2 id="install">Install</h2>
<?= install() ?>
<?= install_player() ?>

<h3 id="flags">Without questions</h3>
<p>For scripts and images, answer in advance:</p>
<?= code(<<<'TXT'
curl -fsSL https://raw.githubusercontent.com/andreapollastri/mario/main/scripts/autoinstall.sh | sudo bash -s -- \
  --database db.example.com --panel panel.example.com --email you@example.com --yes
TXT, 'bash') ?>
<?= table(['Option', 'What it does'], [
    ['<code>--database DOMAIN</code>', 'Where applications connect.'],
    ['<code>--panel DOMAIN</code>', 'Where the panel opens. Left out, it is on the same name as the database.'],
    ['<code>--email EMAIL</code>', 'The first admin. The password is asked, or made and shown once.'],
    ['<code>--internal-tls</code>', 'Certificates signed by this server, for a private network that Let’s Encrypt cannot reach. The panel offers the file applications need to check them.'],
    ['<code>--no-firewall</code>', 'Leaves port 3306 open to everybody. MariaDB still refuses who is not listed.'],
    ['<code>--dir DIR</code>', 'Where the checkout goes: <code>/opt/mario</code>.'],
    ['<code>--ref REF</code>', 'A branch, a tag or a commit instead of the newest release.'],
    ['<code>--yes</code>', 'Asks for no confirmation.'],
]) ?>
<p>Running it again on the same server is safe: it finishes what is missing.</p>

<h2 id="first-database">The first database</h2>
<ol>
  <li>Open the panel, sign in, and choose <strong>New database</strong>. Give it a name; Mario proposes a user for it, with a password, and a copy every night.</li>
  <li>The password is on the next page, <strong>shown once</strong>, together with the lines to paste into Laravel, PHP, Node.js, Python or the command line.</li>
  <li>In the <strong>Access</strong> tab, list the addresses of the servers that connect. Until then only applications on the same server get in.</li>
</ol>
<?= shot('access', 'The Access tab of the shop database: its addresses with a note each, and its users with their scope', ['caption' => 'The addresses come before the password: whoever is not in the list does not even get an answer.']) ?>

<h2 id="what">What is on the server now</h2>
<?= table(['Piece', 'Where'], [
    ['MariaDB 11.8, from Ubuntu', 'port 3306 and <code>/run/mysqld/mysqld.sock</code>; data in <code>/var/lib/mariadb</code>'],
    ['The panel and its API', '<code>/opt/mario/panel</code>, behind Caddy on port 443; its own data in <code>/var/lib/mario/panel.sqlite</code>'],
    ['Copies', '<code>/var/lib/mario/backups</code>'],
    ['The command line', '<code>sudo mario help</code>'],
    ['Settings', '<code>/etc/mario</code>, <code>/etc/mysql/mariadb.conf.d/80-mario.cnf</code> and <code>90-mario-tuning.cnf</code>'],
    ['What runs by itself', '<code>/etc/cron.d/mario</code> and <code>mario-tune.timer</code>'],
    ['The <a href="/docs/how-it-works/#tasks">workers</a>, for what takes time', '<code>/etc/supervisor/conf.d/mario.conf</code>; <code>sudo mario workers</code> says how they are'],
]) ?>
<p>How they fit together: <a href="/docs/how-it-works/">How it works</a>.</p>

<h2 id="trouble">If something does not work</h2>
<ul>
  <li><strong>No certificate.</strong> The DNS does not point here yet, or port 80 is closed. Fix it, then <code>sudo mario domains set --database db.example.com --panel panel.example.com</code>.</li>
  <li><strong>An application cannot connect.</strong> <em>Monitor → Can’t connect?</em> of the database makes the same checks MariaDB does and names the one that fails. A connection that <em>times out</em> is a firewall — Mario’s, if the address is not listed, or your provider’s.</li>
  <li><strong>Everything at a glance:</strong> <code>sudo mario status</code>.</li>
</ul>
<?php },
];

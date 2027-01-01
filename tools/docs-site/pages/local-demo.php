<?php

return [
    'path' => '/docs/local-demo/',
    'title' => 'Try it on your laptop',
    'description' => 'Run the whole Mario panel on your computer with Docker: MariaDB, sample databases with their traffic, copies on an SFTP server, problems to find, in one container.',
    'lead' => 'The whole panel, with a shop that has customers, orders, copies and a few problems, in one container. Nothing touches your computer outside of it.',
    'og' => ['title' => 'Try it, {break it}', 'kicker' => 'Docs · Deep dive'],
    'body' => function () { ?>

<h2 id="start">Start it</h2>
<?= code(<<<'TXT'
git clone https://github.com/andreapollastri/mario.git
cd mario
demo/up.sh
TXT, 'bash') ?>
<p>You need Docker and nothing else. The first time takes a few minutes: it builds the image, starts MariaDB and fills it. Then open <code>http://127.0.0.1:8098</code>:</p>
<?= table(['Email', 'Password', 'Who'], [
    ['<code>demo@mario.test</code>', '<code>mario-demo</code>', 'An admin'],
]) ?>
<?= shot('dashboard', 'The dashboard of the demo: databases, space, queries and connections, the latest copies') ?>

<h2 id="what">What is in it</h2>
<ul>
  <li>A <strong>shop</strong> with customers, orders, products and payments, a <strong>crm</strong>, a <strong>blog</strong> and an <strong>analytics</strong> database, and mirrors — one of them without personal data.</li>
  <li>An application that uses the shop, and not too well: the N+1, the missing index and the injection of <em>Monitor</em> are real.</li>
  <li>Copies here and on an SFTP server, a month of charts, people with different roles.</li>
  <li>The queue and its workers, kept by Supervisor as on a server: start a copy, close the page, find it in <em>Activity</em>.</li>
</ul>
<p>What belongs to a real server — updates, domains, tuning, the firewall — is pretended: the pages work, nothing is changed.</p>

<h2 id="connect">Connect to it</h2>
<?= code(<<<'TXT'
mariadb --host=127.0.0.1 --port=13306 --user=YOUR_USER --password --skip-ssl shop
TXT, 'bash') ?>
<p>with a user you create in the panel, from <em>Database users</em>.</p>

<h2 id="stop">Stop it</h2>
<?= code(<<<'TXT'
demo/down.sh
demo/down.sh --wipe
TXT, 'bash') ?>
<p>The second one also forgets the data. Ports taken? <code>MARIO_DEMO_PORT=8099 MARIO_DEMO_DB_PORT=13307 demo/up.sh</code>.</p>

<h2 id="develop">Work on Mario</h2>
<p>The panel is a Laravel application with no build step: PHP 8.5 or 8.6, Composer, and CSS and JavaScript as they are. The tests need a MariaDB they can fill and empty:</p>
<?= code(<<<'TXT'
cd panel
composer install
cp .env.example .env && php artisan key:generate
MARIO_TEST_DB_HOST=127.0.0.1 MARIO_TEST_DB_PORT=3306 MARIO_TEST_DB_USERNAME=root MARIO_TEST_DB_PASSWORD=secret php artisan test
TXT, 'bash') ?>
<?php },
];

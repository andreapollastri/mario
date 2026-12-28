<?php

return [
    'path' => '/docs/connect/',
    'title' => 'Connect your apps',
    'description' => 'Connect Laravel, PHP, Node.js, Python, the command line and desktop clients to a Mario database: host, port 3306, TLS with a certificate that can be checked, and what the errors mean.',
    'lead' => 'It is MariaDB on port 3306: every MySQL driver works. The Connect tab of a database has these lines with your names already in them.',
    'og' => ['title' => 'Point your app {at it}', 'kicker' => 'Docs · Use it'],
    'body' => function () { ?>

<?= shot('connect', 'The Connect tab of the shop: host, port, user, and lines to copy for Laravel, PHP, Node.js, Python and the command line') ?>

<h2 id="laravel">Laravel</h2>
<?= code(<<<'TXT'
DB_CONNECTION=mariadb
DB_HOST=db.example.com
DB_PORT=3306
DB_DATABASE=shop
DB_USERNAME=shop_app
DB_PASSWORD=…
MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt
TXT, 'dotenv', '.env') ?>
<p>The last line turns encryption on and checks the certificate; Laravel’s <code>config/database.php</code> reads it already. Laravel 10 and older have no <code>mariadb</code> connection: use <code>mysql</code>.</p>

<h2 id="php">PHP</h2>
<?= code(<<<'TXT'
$pdo = new PDO(
    'mysql:host=db.example.com;port=3306;dbname=shop;charset=utf8mb4',
    'shop_app',
    $password,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        Pdo\Mysql::ATTR_SSL_CA => '/etc/ssl/certs/ca-certificates.crt',
    ],
);
TXT, 'php') ?>
<p>Before PHP 8.4 the constant is <code>PDO::MYSQL_ATTR_SSL_CA</code>.</p>

<h2 id="node">Node.js</h2>
<?= code(<<<'TXT'
import mysql from 'mysql2/promise';

const db = await mysql.createConnection({
  host: 'db.example.com',
  port: 3306,
  database: 'shop',
  user: 'shop_app',
  password: process.env.DB_PASSWORD,
  ssl: { rejectUnauthorized: true },
});
TXT, 'js') ?>

<h2 id="python">Python</h2>
<?= code(<<<'TXT'
import os
import pymysql

db = pymysql.connect(
    host="db.example.com",
    port=3306,
    database="shop",
    user="shop_app",
    password=os.environ["DB_PASSWORD"],
    ssl={"ca": "/etc/ssl/certs/ca-certificates.crt"},
)
TXT, 'python') ?>

<h2 id="cli">Command line and desktop clients</h2>
<?= code(<<<'TXT'
mariadb --host=db.example.com --user=shop_app --password --ssl-verify-server-cert shop
TXT, 'bash') ?>
<p>TablePlus, DBeaver, DataGrip, Sequel Ace, HeidiSQL: a MariaDB or MySQL connection with SSL required. Remember to list the address of your office or VPN in the <a href="/docs/access/#addresses">Access</a> tab.</p>

<h2 id="certificate">The certificate</h2>
<p>MariaDB shows the Let’s Encrypt certificate of its name, renewed by itself without closing connections. Applications check it with the authorities their system already trusts — on Debian and Ubuntu <code>/etc/ssl/certs/ca-certificates.crt</code>, on Red Hat <code>/etc/pki/tls/certs/ca-bundle.crt</code>, on macOS <code>/etc/ssl/cert.pem</code>.</p>
<p>On a server installed with <code>--internal-tls</code> the certificate is signed by the server itself: download its authority from the <em>Connect</em> tab and use that file instead.</p>

<h2 id="errors">What the errors mean</h2>
<?= table(['Error', 'Usually'], [
    ['<code>2002</code> Connection timed out', 'A firewall: the address is in no list, or your provider closes 3306'],
    ['<code>1130</code> Host … is not allowed', 'The address is in no list, and the firewall is off'],
    ['<code>1045</code> Access denied', 'Wrong password, or the address is listed for another database of this server and not for this user’s'],
    ['<code>1045</code>, with the right password', 'The user accepts encrypted connections only, and this one is not'],
    ['<code>1044</code> Access denied to database', 'The user has no scope on it, or not from this address'],
    ['<code>1142</code> … command denied', 'The scope does not allow it: <code>CREATE</code> without <em>Full</em>, or a write on a mirror or on a database over its size limit'],
    ['<code>1226</code> has exceeded the …', 'A limit of the user: see <a href="/docs/limits/">Limits</a>'],
    ['<code>1969</code> max_statement_time exceeded', 'The seconds a query can last, on the user'],
    ['<code>1317</code> interrupted, <code>2006</code> gone away', 'Stopped by the limits of the database, or by a person: <em>Notifications</em> says which'],
]) ?>
<p><em>Monitor → Can’t connect?</em> finds which one <a href="/docs/access/#doctor">for you</a>.</p>
<?php },
];

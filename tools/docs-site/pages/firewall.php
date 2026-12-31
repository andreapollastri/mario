<?php

return [
    'path' => '/docs/firewall/',
    'title' => 'The firewall',
    'nav' => 'Firewall',
    'description' => 'How Mario keeps port 3306 closed to every address that no database lists, with an nftables table of its own that follows the panel, and blocks the addresses that keep guessing passwords.',
    'lead' => 'Port 3306 is open to the addresses in the lists of your databases, and closed to everybody else. Nobody has to keep the two in step.',
    'og' => ['title' => 'Closed, {except for them}', 'kicker' => 'Docs · Run it'],
    'body' => function () { ?>

<h2 id="how">How it works</h2>
<p>MariaDB already refuses who is not listed. The firewall makes sure they do not even get an answer: no version, no sign-in to try, no bug to reach.</p>
<ul>
  <li>The addresses of <strong>all</strong> databases together get through to MariaDB, which then decides database by database.</li>
  <li>A change in the <em>Access</em> tab is there in a second. A check every minute catches anything that was missed.</li>
  <li>If one database is open to <em>anywhere</em>, the port is open to everybody, and MariaDB is the guard for the others.</li>
  <li>Local connections always work. The rules of the last time are loaded at boot, before the network is.</li>
</ul>

<h2 id="ban">Those who keep trying</h2>
<p>An address with <strong>100 refused sign-ins</strong> between yesterday and today is blocked, and let in again once those days have passed. The number is in <em>Monitor → Settings → Limits and alerts</em>; empty, nobody is blocked. An address that is in a list is never blocked: it is an application with an old password, and you <a href="/docs/notifications/">are told</a>.</p>

<h2 id="commands">On, off, and what is open</h2>
<?= code(<<<'TXT'
sudo mario firewall status
sudo mario firewall off
sudo mario firewall on
TXT, 'bash') ?>
<p>Also from <em>Monitor → Settings → Limits and alerts</em>, which says what is open. It is on after the installation, unless you asked for <code>--no-firewall</code>.</p>

<h2 id="others">With other firewalls</h2>
<p>Mario only has a say on the port of MariaDB, in an nftables table called <code>inet mario</code>. <code>ufw</code>, your own rules and your provider’s firewall stay as they are, and what they close stays closed. If your provider has one, open 3306 there to everybody and let Mario choose — or repeat your addresses for a second fence.</p>
<p>For the rest of the server you need very little:</p>
<?= code(<<<'TXT'
sudo ufw allow 80,443/tcp
sudo ufw allow 3306/tcp
sudo ufw allow from 198.51.100.7 to any port 22 proto tcp
sudo ufw enable
TXT, 'bash') ?>
<?php },
];

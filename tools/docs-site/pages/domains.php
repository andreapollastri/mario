<?php

return [
    'path' => '/docs/domains/',
    'title' => 'Domains and certificates',
    'nav' => 'Domains',
    'description' => 'The two names of a Mario server, how MariaDB gets a Let’s Encrypt certificate that applications can check, how to move to another domain without downtime, and private networks.',
    'lead' => 'A name for the database, a name for the panel, and certificates that renew themselves on both.',
    'og' => ['title' => 'A certificate {for MariaDB}', 'kicker' => 'Docs · Run it'],
    'body' => function () { ?>

<?= shot('domains', 'Settings, Domains: the name of the database and of the panel, with the state of their certificates') ?>

<h2 id="names">Two names, or one</h2>
<p>Applications connect to the first, people open the second; they can be the same. Both point at this server with an <code>A</code> or <code>AAAA</code> record. Behind Cloudflare, the name of the database must be <strong>DNS only</strong>: its proxy does not carry MariaDB.</p>

<h2 id="page">The page of the database</h2>
<p>MariaDB is not a website. Whoever opens its name in a browser finds a small page with the host, the port and a link to <a href="/docs/connect/">how to connect</a>. It does not say who may connect, nor where the panel is. When the two names are the same, the panel answers.</p>

<h2 id="certificate">The certificate of MariaDB</h2>
<p>Caddy asks Let’s Encrypt for both and renews them. Every hour, if the one of the database changed, MariaDB gets it and reads it again without closing a connection. Port 80 must stay reachable for that. The <a href="/docs/problems/#checkup">checkup</a> tells you if it is about to expire.</p>

<h2 id="move">Move to another name</h2>
<p><em>Settings → Domains</em>, or on the server:</p>
<?= code(<<<'TXT'
sudo mario domains set --database db.example.org --panel panel.example.org
TXT, 'bash') ?>
<p>Point the DNS first. Mario answers on the old name and the new one until the new certificate is there, then switches. If it does not come within two minutes, everything goes back as it was, and the old name never stopped working.</p>
<ul>
  <li><strong>After moving the database</strong>, change the host in your applications: the <em>Connect</em> tabs already show the new one. As long as the old name points here they still connect, but the certificate no longer matches it.</li>
  <li><strong id="after-panel">After moving the panel</strong>, passkeys are removed — they belong to the old domain — and people add theirs again; update the callback address at your <a href="/docs/single-sign-on/">single sign-on</a> provider.</li>
</ul>

<h2 id="private">On a private network</h2>
<p>Where Let’s Encrypt cannot reach the server, install with <code>--internal-tls</code>, or put <code>CADDY_TLS=internal</code> in <code>/etc/mario/server.env</code> and run <code>sudo mario update ensure</code>. The server signs its own certificates, and the <em>Connect</em> tab offers the file of its authority for applications to check them with.</p>
<?php },
];

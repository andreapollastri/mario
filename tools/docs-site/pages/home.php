<?php

$faq = [
    ['Is Mario free?', 'Yes. Mario is open source under the MIT license: install it on as many servers as you like. You pay for the server, and for the storage of your copies if you send them elsewhere.'],
    ['Is it a real MariaDB?', 'Yes: the package of Ubuntu 26.04, version 11.8, a long-term release. Applications connect to it directly on port 3306, with TLS. Nothing of Mario is between them and the database, and if the panel is down they do not notice. See <a href="/docs/how-it-works/">how it works</a>.'],
    ['What do I need to install it?', 'A fresh Ubuntu 26.04 server with <code>sudo</code>, 1 GB of memory or more, and one or two DNS records that point at it. One command does the rest in about a minute. See the <a href="/docs/quickstart/">Quickstart</a>.'],
    ['Does it work with Laravel?', 'With the <code>mariadb</code> connection Laravel already has: the panel gives you the lines of the <code>.env</code>, encryption included. And when the monitor finds an N+1, it tells you which relation to load. It works as well with anything else that speaks MySQL. See <a href="/docs/connect/">Connect your apps</a>.'],
    ['Can I bring my databases from RDS, Cloud SQL or an old server?', 'Yes, from any MariaDB or MySQL server you can reach, once or every night until you are ready to switch. Or upload a dump. See <a href="/docs/transfers/">Transfers</a>.'],
    ['How do I know my backups work?', 'Mario restores each copy into an empty database, counts its tables and rows, and throws it away. The list shows when it did. Copies also go to S3 or SFTP, encrypted if you want. See <a href="/docs/backups/#proof">Tried, not assumed</a>.'],
    ['Is it a cluster?', 'No. It is one server that looks after itself: no replicas, no automatic failover, no point-in-time recovery. For many applications one good server with copies elsewhere is enough, and simpler to live with. See <a href="/docs/how-it-works/#not">what Mario is not</a>.'],
    ['Can I try it without a server?', 'Yes, on your laptop with Docker: <code>git clone</code>, then <code>demo/up.sh</code>. It comes with sample databases, an application that uses them badly, and problems to find. See <a href="/docs/local-demo/">Try it on your laptop</a>.'],
];

return [
    'path' => '/',
    'title' => 'Mario — Your own MariaDB server, with a panel and an API',
    'seo_title' => 'Mario — Self-hosted MariaDB server with a web panel and an API',
    'description' => 'Turn an Ubuntu server into a MariaDB server you can hand out: databases and users by IP address, tested backups to S3 and SFTP, mirrors, anonymized copies, a monitor that finds N+1 queries, automatic tuning and updates. Open source.',
    'layout' => 'home',
    'og' => ['title' => 'Your own MariaDB. {Looked after.}', 'kicker' => 'Self-hosted database server'],
    'faq' => $faq,
    'body' => function () use ($faq) { ?>

<section class="hero">
  <div class="wrap hero-in">
    <a class="pill" href="/docs/whats-new/"><b>v<?= e(VERSION) ?></b><span>New: change values right in the rows of a table</span><?= icon('arrow') ?></a>
    <h1>Your own MariaDB<span class="line2"><span class="mark draw">that looks after itself.</span></span></h1>
    <p class="lede">Mario turns an Ubuntu server into a <strong>database server you can hand out</strong>: databases and users from a clean panel or an API, open only to the addresses you list; copies that were tried, mirrors, data without the people in it; and a monitor that tells you <strong>which query to fix, and how</strong>.</p>
    <div class="hero-cta">
      <a class="btn btn-primary" href="#install">Install Mario <?= icon('arrow') ?></a>
      <a class="btn btn-ghost" href="#tour"><?= icon('play') ?> Watch it work</a>
    </div>
    <div class="install-wrap">
      <?= install(INSTALL, 'install-hero') ?>
      <div class="install-note hand" aria-hidden="true">one command<?= scribble(3) ?></div>
    </div>
    <p class="tagline">It is just MariaDB. <strong>Tuned, watched, copied, updated.</strong> Nothing to rent.</p>
  </div>

  <div class="wrap">
    <div class="showcase reveal">
      <?= str_replace('<div class="clips" data-clips>', '<div class="clips" data-clips id="tour">', clips()) ?>
      <div class="annot annot-l" aria-hidden="true">the real panel, in motion<?= scribble(2) ?></div>
    </div>
    <div class="agents">
      Works with everything that speaks MySQL
      <ul><li>Laravel</li><li>Symfony</li><li>WordPress</li><li>Node.js</li><li>Python</li><li>Metabase</li><li>TablePlus</li><li>DBeaver</li></ul>
    </div>
  </div>
</section>

<section class="section section-alt" id="features">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Why</span>
      <h2>A managed database.<br>Managed by your own server.</h2>
      <p>Putting the database on a server of its own is the easy part. Then come the users, the firewall, the backups nobody tried, the config file with the wrong numbers, and the query that is slow since Tuesday. That is the part Mario does.</p>
    </div>
    <div class="trio">
      <div class="card reveal">
        <div class="was">“who can reach this database?”</div>
        <h3>A list, not a guess</h3>
        <p>Each database has the addresses it accepts, with a note each. Everybody else finds the port closed. Users have one scope per database, from read to full.</p>
      </div>
      <div class="card reveal">
        <div class="was">“do the backups work?”</div>
        <h3>They were restored last night</h3>
        <p>Each copy goes into an empty database, is counted, and thrown away. Then to S3 or SFTP, encrypted, with a retention of its own.</p>
      </div>
      <div class="card reveal">
        <div class="was">“the site is slow, no idea why”</div>
        <h3>It names the query</h3>
        <p>Slow ones, missing indexes, N+1: found in what your application really sends, with the line to change and the index to add.</p>
      </div>
      <div class="card reveal">
        <div class="was">“can I have a dump of production?”</div>
        <h3>Yes, without the people</h3>
        <p>A mirror refreshed every night where names, emails and phone numbers are invented — and relations still hold.</p>
      </div>
      <div class="card reveal">
        <div class="was">“which my.cnf do I copy?”</div>
        <h3>Set for this server</h3>
        <p>Memory, processors and disk decide the settings, again when they change. The swap grows when it is needed and shrinks when it is not.</p>
      </div>
      <div class="card reveal">
        <div class="was">“when did we last update it?”</div>
        <h3>Tonight, at two</h3>
        <p>Ubuntu, MariaDB and Mario, after the copies finish, with a check at the end and a way back.</p>
      </div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">How it works</span>
      <h2>MariaDB in front. Everything else behind.</h2>
      <p>Your applications talk to MariaDB, with their own drivers, over TLS. Mario prepares it, watches it and copies it from the side — so there is nothing new that can break between the two.</p>
    </div>
    <div class="feature">
      <div class="feature-text reveal">
        <?= term([
            ['c' => 'mariadb -h db.example.com -u shop_app -p shop', 'p' => 'forge@web:~$'],
            ['o' => 'Welcome to the MariaDB monitor.', 'd' => 700],
            ['c' => 'SELECT COUNT(*) FROM orders;', 'p' => 'shop>'],
            ['o' => '| 9600 |', 'd' => 400],
            ['o' => [['# the same user, from a café:', 'dim']], 'd' => 900],
            ['c' => 'mariadb -h db.example.com -u shop_app -p shop', 'p' => 'you@laptop:~$'],
            ['o' => [["ERROR 2002 (HY000): Can't connect to server on 'db.example.com' (110)", 'err']], 'd' => 1200],
            ['o' => [['✓ ', 'ok'], ['Not in the list: not even a password prompt.', '']], 'd' => 500],
        ], ['title' => 'Listed, and not', 'prompt' => 'forge@web:~$']) ?>
      </div>
      <div class="feature-media reveal">
        <div class="flow" aria-label="What happens underneath">
          <div class="flow-label">Your applications</div>
          <div class="flow-row"><code>any driver</code><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>firewall</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code class="cmd-primary">MariaDB :3306</code></span></div>
          <p class="flow-note">The firewall lets in the addresses of your lists. In MariaDB a user exists only from the addresses of the databases they use.</p>
          <div class="flow-label">You</div>
          <div class="flow-row"><code>browser, API</code><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>Caddy :443</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code class="cmd-primary">the panel</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>MariaDB</code></span></div>
          <p class="flow-note">What people browse, edit and type runs with an account limited to that database and to their role.</p>
          <div class="flow-label">What takes time</div>
          <div class="flow-row"><code>panel, API, schedule</code><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>a queue</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code class="cmd-primary">workers</code></span></div>
          <p class="flow-note">Copies, mirrors, imports and exports go on when you close the page. What fails on a schedule is tried again, and then you are told.</p>
          <div class="flow-label">Every night</div>
          <div class="flow-row"><code>02:00 Ubuntu, MariaDB</code><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>02:30 Mario</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code class="cmd-primary">03:00 copies</code></span><span class="flow-step"><span class="flow-arrow" aria-hidden="true"></span><code>05:20 checkup</code></span></div>
        </div>
        <p style="margin-top:22px"><a class="more" href="/docs/how-it-works/">The architecture, piece by piece <?= icon('arrow') ?></a></p>
      </div>
    </div>
    <div class="steps">
      <div class="step reveal"><h3>Install</h3><p>One command on a fresh Ubuntu 26.04: MariaDB, the panel, certificates, firewall, tuning.</p></div>
      <div class="step reveal"><h3>Create a database</h3><p>With its user, its addresses and its nightly copy in the same form — or in one API call.</p></div>
      <div class="step reveal"><h3>Paste the lines</h3><p>Laravel, PHP, Node.js, Python: host, user, password and TLS, ready to copy.</p></div>
      <div class="step reveal"><h3>Get on with it</h3><p>Mario copies, checks, tunes and updates, and speaks up when something needs you.</p></div>
    </div>
  </div>
</section>

<section class="section section-alt" id="monitor">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">01 — Find what is wrong</span>
        <h2>It finds the N+1 you shipped on Friday</h2>
        <p>Record a minute of production. Mario sees every query, puts them back into the requests they came from, and tells you what it would tell a colleague: this list asks for its customers one by one, that search reads the whole table, somebody is trying <code>' OR 1=1</code> on the login.</p>
        <ul class="ticks">
          <li><strong>N+1</strong>, repeated queries, writes one row at a time, forgotten transactions</li>
          <li><strong>Missing indexes</strong>, with the plan drawn and the <code>CREATE INDEX</code> to run</li>
          <li><strong>SQL injection</strong>, tried or succeeded; passwords in clear; weak hashes</li>
          <li>A checkup every night: structure, access, copies, counters about to run out</li>
          <li>Nothing to install in the application, whatever it is written in</li>
        </ul>
        <a class="more" href="/docs/problems/">What it looks for <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <div class="shot-stack">
          <?= shot('recording', 'A recording of one minute: 163 requests, 1,691 queries, with the N+1 queries behind the list of orders and the line that solves them', ['bare' => true]) ?>
          <?= shot('slow-query', 'A slow query with its last thirty days, its plan step by step and the index to add', ['bare' => true, 'url' => false]) ?>
        </div>
        <div class="media-note" style="left:-30px;bottom:-78px" aria-hidden="true">Order::with('customer')<?= scribble(1) ?></div>
      </div>
    </div>

    <div class="feature flip">
      <div class="feature-text reveal">
        <span class="eyebrow">02 — Access</span>
        <h2>Who gets in, and from where</h2>
        <p>“Allow 3306 from anywhere” is how databases end up for sale. Here every database has its list, every user its scope, and the firewall follows the lists by itself.</p>
        <ul class="ticks">
          <li>Addresses and networks, IPv4 and IPv6, with a note on each</li>
          <li><strong>Read</strong> · <strong>Read and add</strong> · <strong>Read and write</strong> · <strong>Full</strong>, database by database</li>
          <li>Limits per user: connections, seconds per query, queries an hour</li>
          <li>TLS required, with a certificate your applications can check</li>
          <li><em>Can’t connect?</em> tells you exactly which check fails</li>
        </ul>
        <a class="more" href="/docs/access/">Users and addresses <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <div class="shot-stack">
          <?= shot('access', 'The Access tab of the shop: a list of addresses with a note each, and its users with their scope', ['bare' => true]) ?>
          <?= shot('doctor', 'Can’t connect? for an address that is not in the list: every check passes but one, and it says which', ['bare' => true, 'url' => false]) ?>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="section" id="protect">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">03 — Copies and mirrors</span>
        <h2>A copy you never restored is a hope</h2>
        <p>So Mario restores them. Every six hours for three days, every night for a month, every Sunday for a year: each rule has its retention, and each copy a mark that says when it was tried.</p>
        <ul class="ticks">
          <li>To <strong>S3</strong> — Amazon, R2, Spaces, B2, Hetzner, MinIO… — or <strong>SFTP</strong>, encrypted before they leave</li>
          <li>Restore everything, some tables, or into a new database; what was there is copied first</li>
          <li>Download normal <code>.sql.gz</code> files, upload them or a <code>.zip</code>, up to 20 GB</li>
          <li><strong>Mirrors</strong>: read-only copies that refresh themselves, keep a history, and freeze when the source loses its rows</li>
        </ul>
        <a class="more" href="/docs/backups/">Backups <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <div class="shot-stack">
          <?= shot('backups', 'The Backups tab: seven copies, where each one is and when it was checked, and a schedule with three rules', ['bare' => true]) ?>
          <?= shot('mirror', 'A mirror of the shop with personal data replaced, its history and its schedule', ['bare' => true, 'url' => false]) ?>
        </div>
        <div class="media-note" style="left:-10px;bottom:-78px" aria-hidden="true">the green ones were restored<?= scribble(1) ?></div>
      </div>
    </div>

    <div class="feature flip">
      <div class="feature-text reveal">
        <span class="eyebrow">04 — Anonymization</span>
        <h2>Production’s shape, with nobody in it</h2>
        <p>Decide once what each column becomes. Mirrors, copies, exports and the people you invite as <em>Viewer, anonymized data</em> all get the invented version — the database itself never changes.</p>
        <ul class="ticks">
          <li>Proposals for every column, with an example beside each</li>
          <li>Names, addresses and documents in the language you choose</li>
          <li>The same value always becomes the same one, so joins still work</li>
          <li>Texts inside JSON and free notes too</li>
        </ul>
        <a class="more" href="/docs/anonymization/">Anonymization <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <?= shot('anonymization', 'The Anonymization tab for customers: what each column becomes, with an example of the invented value', ['bare' => true]) ?>
      </div>
    </div>
  </div>
</section>

<section class="section section-alt">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">05 — Data</span>
        <h2>Look inside without another client</h2>
        <p>Browse and edit rows, follow foreign keys, change the structure, draw the diagram, write SQL. With the rights of your role, inside that database — enforced by MariaDB, not by a menu that hides things.</p>
        <ul class="ticks">
          <li>Search, filters, CSV in and out</li>
          <li>Forms that know the type of each column, and notice if somebody else changed the row</li>
          <li>A diagram from the foreign keys, as SVG if you want it</li>
          <li>A console with saved queries, plans, and a limit so that a mistake ends</li>
        </ul>
        <a class="more" href="/docs/data/">The data browser <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <div class="shot-stack">
          <?= shot('rows', 'The customers table in the data browser, with the list of tables, a search box and filters', ['bare' => true]) ?>
          <?= shot('diagram', 'The diagram of the shop, joined by its foreign keys', ['bare' => true, 'url' => false]) ?>
        </div>
      </div>
    </div>
    <div class="connectors">
      <?php foreach ([
          ['database', 'MariaDB · MySQL', 'Import, export, on repeat', '/docs/transfers/'],
          ['cloud', 'Amazon S3 · R2', 'Copies, elsewhere', '/docs/backups/#elsewhere'],
          ['globe', 'Spaces · B2 · Wasabi', 'Copies, elsewhere', '/docs/backups/#elsewhere'],
          ['server', 'Hetzner · Scaleway · MinIO', 'Copies, elsewhere', '/docs/backups/#elsewhere'],
          ['box', 'Johnny', 'Your own S3', '/docs/backups/#elsewhere'],
          ['folder', 'SFTP server', 'A VPS, a NAS, a storage box', '/docs/backups/#elsewhere'],
          ['chat', 'Slack · Discord · Telegram', 'Told when it matters', '/docs/notifications/'],
          ['share', 'Email · webhooks', 'Signed, if you want', '/docs/notifications/#webhook'],
      ] as [$i, $n, $t, $href]): ?>
        <a class="connector reveal" href="<?= $href ?>"><?= icon($i) ?><span><b><?= e($n) ?></b><span><?= e($t) ?></span></span></a>
      <?php endforeach ?>
    </div>
  </div>
</section>

<section class="section" id="server">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">06 — The server</span>
        <h2>Tuned to the machine it is on</h2>
        <p>MariaDB’s own defaults use 128 MB, whatever you pay for. Mario looks at the memory, the processors and the disk, sets twenty-four values from them, and explains each one. Resize the server and it does it again.</p>
        <ul class="ticks">
          <li>Buffer pool, connections, redo log, threads and disk settings</li>
          <li><strong>Fast</strong>, or <strong>safe</strong> to the last commit: you choose</li>
          <li><strong>Swap that follows</strong>: more when memory runs short, less after half an hour of calm</li>
          <li>Ubuntu, MariaDB and Mario updated at night, with a rollback</li>
        </ul>
        <a class="more" href="/docs/performance/">Performance <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <?= shot('performance', 'Monitor, Performance: the server, what is set from it, the swap that grows and shrinks, and the choices', ['bare' => true]) ?>
      </div>
    </div>
  </div>
</section>

<section class="section section-alt" id="panel">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">07 — The panel</span>
      <h2>A panel you will actually open</h2>
      <p>One bar on top, one page per database, light and dark. Admins see the server; everybody else sees their databases.</p>
    </div>
    <?php
    $tour = [
        ['dashboard', 'Dashboard', 'Databases, space, queries, activity and connections over time, what is wrong and the latest copies, at a glance.'],
        ['databases', 'Databases', 'Size, tables, who can reach each one, and its last copy.'],
        ['problems', 'Problems', 'What was seen, what to do, and often the SQL. They go away by themselves when they are solved.'],
        ['slow-queries', 'Slow queries', 'Grouped by shape and sorted by the time they took in all.'],
        ['monitor', 'Monitor', 'Processor, memory, connections and queries of the server, up to 30 days back.'],
        ['structure', 'Structure', 'Columns, indexes and foreign keys, in both directions, to read and to change.'],
        ['sql', 'SQL', 'One statement or many, with plans and saved queries.'],
        ['db-user', 'A database user', 'Its scope on each database, its limits, its password, and a lock.'],
        ['backups-overview', 'Backups', 'One line for each database: protected or not, its last copy, the next one, what went wrong.'],
        ['transfers', 'Transfers', 'In from an old server, out to another one, once or every night.'],
        ['tasks', 'Activity', 'What runs now, what it waits for, how it went — and Try again on what failed.'],
        ['users', 'People', 'One role on each database, down to “sees invented data only”.'],
        ['palette', 'Jump to…', '⌘K, Ctrl K or / — any page or database by typing its name.'],
        ['dashboard-dark', 'Dark', 'The panel follows the system, or the switch in the bar.'],
    ];
    ?>
    <div class="tour-tabs" role="tablist" aria-label="The panel" data-tabs>
      <?php foreach ($tour as $i => [$n, $label]): ?><button type="button" role="tab" id="tab-<?= $n ?>" aria-controls="panel-<?= $n ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" tabindex="<?= $i === 0 ? '0' : '-1' ?>"><?= e($label) ?></button><?php endforeach ?>
    </div>
    <?php foreach ($tour as $i => [$n, $label, $text]): ?>
      <div class="tour-panel" role="tabpanel" id="panel-<?= $n ?>" aria-labelledby="tab-<?= $n ?>"<?= $i === 0 ? '' : ' hidden' ?>>
        <?= shot($n, 'The Mario panel: '.$label, ['bare' => true, 'sizes' => '(max-width: 1200px) 100vw, 1150px']) ?>
        <p><?= e($text) ?></p>
      </div>
    <?php endforeach ?>
    <p style="text-align:center;margin-top:28px"><a class="more" href="/docs/local-demo/">Try it on your laptop <?= icon('arrow') ?></a></p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">08 — The API</span>
        <h2>A database for a deploy, in one call</h2>
        <p>A hundred endpoints do what the panel does with databases. A staging environment, a database per customer, a copy before a migration: one line in your pipeline.</p>
        <ul class="ticks">
          <li>Tokens limited by address, database, rate and date</li>
          <li>The answer has an <code>env</code> ready for the application</li>
          <li>An OpenAPI spec at <code>/api/openapi.yaml</code>, and a page to try it at <code>/api/docs</code></li>
          <li>Long work waits in a queue: follow its task, or get a signed webhook</li>
        </ul>
        <a class="more" href="/docs/api/">The API <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <?= code(<<<'TXT'
curl -X POST https://panel.example.com/api/databases/provision \
  -H "Authorization: Bearer $MARIO_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"name": "acme", "networks": ["203.0.113.24"]}'
TXT, 'bash', 'A database for a customer') ?>
        <?= code(<<<'TXT'
{
  "data": {
    "database": { "name": "acme", … },
    "user": { "name": "acme", "require_tls": true, … },
    "env": {
      "DB_CONNECTION": "mariadb",
      "DB_HOST": "db.example.com",
      "DB_PORT": 3306,
      "DB_DATABASE": "acme",
      "DB_USERNAME": "acme",
      "DB_PASSWORD": "…",
      "MYSQL_ATTR_SSL_CA": "/etc/ssl/certs/ca-certificates.crt"
    },
    "backup_plan": { "enabled": true, … }
  }
}
TXT, 'json', '201 Created') ?>
      </div>
    </div>
  </div>
</section>

<section class="section section-alt" id="secure">
  <div class="wrap">
    <div class="secure">
      <div class="feature-text reveal">
        <span class="eyebrow">Secure by default</span>
        <h2>Closed, until you open it</h2>
        <p>After the installation nobody can reach a database from outside. You add the addresses, one by one, and each has a note that says why it is there.</p>
        <p>The rest is what a client’s questionnaire asks for: where the data is, who can reach it, who did, whether it is encrypted on the way, whether the copies work.</p>
        <a class="more" href="/docs/security/">Security, in detail <?= icon('arrow') ?></a>
      </div>
      <div class="connectors reveal">
        <?php foreach ([
            ['shield', 'A firewall that follows', 'Port 3306 opens to your lists, and to nobody else', '/docs/firewall/'],
            ['lock', 'TLS with a real certificate', 'Let’s Encrypt, on MariaDB too', '/docs/domains/#certificate'],
            ['fingerprint', 'Strong sign-in', 'Passkeys, a second factor, single sign-on', '/docs/account/'],
            ['users', 'Roles', 'One for each person on each database', '/docs/users/'],
            ['eye', 'Audit log', 'Sign-ins, changes, SQL that was run', '/docs/audit-log/'],
            ['alert', 'Injections, noticed', 'And who keeps guessing passwords', '/docs/problems/#security'],
            ['archive', 'Copies out of reach', 'Encrypted, on another provider', '/docs/backups/#encrypted'],
            ['code', 'Open source, MIT', 'Read every line; no licence, no lock-in', REPO],
        ] as [$i, $n, $t, $href]): ?>
          <a class="connector" href="<?= $href ?>"><?= icon($i) ?><span><b><?= e($n) ?></b><span><?= e($t) ?></span></span></a>
        <?php endforeach ?>
      </div>
    </div>
  </div>
</section>

<section class="section-tight">
  <div class="wrap">
    <div class="stats reveal">
      <div><b>1</b><span>command to install</span></div>
      <div><b>37</b><span>kinds of problem it looks for</span></div>
      <div><b>100</b><span>API endpoints</span></div>
      <div><b>0</b><span>lines to add to your application</span></div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Who it is for</span>
      <h2>One server, four jobs</h2>
      <p>The same machine holds the production of one client, the staging of another, and the copy developers work on.</p>
    </div>
    <div class="cases">
      <?php foreach ([
          ['Developers & freelancers', 'The database, off the web server', 'One server for the databases of all your projects, each one with its user, its addresses and its copies.', ['Lines ready for the .env', 'N+1 and slow queries, explained', 'The demo on your laptop'], 'n+1', '/docs/problems/'],
          ['Agencies', 'A database per client', 'One API call for each. Give the client a login that sees only theirs — or only invented data.', ['A role on each database', 'Size and query limits', 'Audit log of who did what'], 'provision', '/docs/api/#provisioning'],
          ['Teams', 'Production’s shape on every laptop', 'A mirror without personal data, fresh every morning, that everybody can use and nobody can break.', ['Anonymized mirrors', 'Duplicates for a risky migration', 'Read-only users for reports'], 'mirror', '/docs/anonymization/'],
          ['Sysadmins', 'One server less to nurse', 'Updated, tuned and copied by itself, and it tells you when it is not. Every file it writes is documented.', ['Nightly updates with rollback', 'Copies tried and sent elsewhere', 'Slack, Telegram, webhooks'], 'updates', '/docs/updates/'],
      ] as [$who, $h, $p, $list, $chip, $href]): ?>
        <a class="card case reveal" href="<?= $href ?>"><span class="who"><?= e($who) ?></span><h3><?= e($h) ?></h3><p><?= $p ?></p><ul><?php foreach ($list as $li): ?><li><?= e($li) ?></li><?php endforeach ?></ul><span class="role-chip"><?= e($chip) ?></span></a>
      <?php endforeach ?>
    </div>
  </div>
</section>

<section class="section section-alt" id="install">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Quickstart</span>
      <h2>From a fresh server to your first query</h2>
      <p>Ubuntu 26.04, two DNS records, one command. Pick a step to watch it run.</p>
    </div>
    <?= install_player() ?>
    <p style="text-align:center;margin-top:44px"><a class="btn btn-primary" href="/docs/quickstart/">Read the full guide <?= icon('arrow') ?></a></p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal"><span class="eyebrow">Questions</span><h2>Asked before installing</h2></div>
    <div class="faq">
      <?php foreach ($faq as [$q, $a]): ?><details><summary><?= e($q) ?></summary><p><?= $a ?></p></details><?php endforeach ?>
    </div>
  </div>
</section>

<section class="cta-band">
  <svg class="sketch-ring" viewBox="0 0 100 100" aria-hidden="true"><path d="M50 4C76 3 97 22 96 50S74 97 48 96 3 76 4 49 26 5 52 6" fill="none" stroke="currentColor" stroke-width=".9" stroke-linecap="round"/></svg>
  <?= logo() ?>
  <h2>Your own MariaDB.<br>Looked after.</h2>
  <p>One command on a fresh server. Your first database — closed to strangers, copied and watched — before the coffee is cold.</p>
  <div style="margin-top:32px"><?= install(INSTALL, 'install-cta') ?></div>
  <div class="hero-cta"><a class="btn btn-primary" href="/docs/quickstart/">Get started <?= icon('arrow') ?></a><a class="btn btn-ghost" href="<?= REPO ?>"><?= icon('github') ?> Star on GitHub</a></div>
</section>
<?php },
];

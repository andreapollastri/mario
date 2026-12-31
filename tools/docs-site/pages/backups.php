<?php

return [
    'path' => '/docs/backups/',
    'title' => 'Backups',
    'description' => 'Scheduled MariaDB backups with retention by rule, sent to S3 or SFTP, each one restored to prove it works; restore a whole database, some tables, or into a new one; download and upload dumps.',
    'lead' => 'Schedule automatic backups per database, keep them locally or on S3 or SFTP, and check that each copy restores.',
    'og' => ['title' => 'Copies that {were tried}', 'kicker' => 'Docs · Databases'],
    'body' => function () { ?>

<?= shot('backups', 'The Backups tab of the shop: seven copies, where each one is, when it was checked and until when it is kept, then the schedule with three rules') ?>

<h2 id="schedule">Schedule a database backup</h2>
<p>For example, to send a copy of <code>shop</code> to an S3 bucket every six hours and keep it there for 30 days, follow these steps.</p>
<ol>
  <li>As an admin, open <strong>Backups → S3 &amp; SFTP destinations</strong>. Choose <strong>Add S3 bucket</strong> or <strong>Add SFTP server</strong>, enter the connection details and click <strong>Add and check</strong>. Skip this step if the destination already exists.</li>
  <li>Under <strong>Automatic backups</strong>, find <code>shop</code> and choose <strong>Set schedule</strong> or <strong>Edit schedule</strong>. Check <strong>Enable scheduled backups</strong>.</li>
  <li>Select the destination and set <strong>Remote retention</strong> to 30 days. Choose whether to keep a local copy too.</li>
  <li>Choose <strong>Every 6 hours</strong>, enter <code>00:15</code> and set local retention to 7 days. The four daily runs are at 00:15, 06:15, 12:15 and 18:15 in the time zone shown on the form.</li>
  <li>Optionally enable the restore test, then click <strong>Save schedule</strong>. Check the next run under <strong>Automatic backups</strong>. Open <strong>Activity</strong> for progress or <strong>Backup history</strong> to see where each copy was stored.</li>
</ol>
<p>For local backups only, choose <strong>This server only</strong>. Database managers can edit the frequency from the database’s Backups tab. Admins choose the remote destination.</p>
<p>Up to six <strong>rules</strong> for each database, each with its own retention. When two fall together, one copy is made and kept for the longer time.</p>
<?= table(['How often', 'At', 'Keep each copy'], [
    ['Every 6 hours', '00:15', '3 days'],
    ['Every day', '03:00', '30 days'],
    ['Every week', 'Sunday, 04:00', '365 days'],
]) ?>
<p>Also every hour and every 12 hours. Times use the time zone displayed on the schedule. The database keeps working while it is copied: the copy is taken in one transaction, consistent across the tables, with views, routines, triggers and events.</p>
<p><strong>Back up now</strong> makes one on the spot, with a note, kept until you delete it or for as long as you say; it can leave personal data out. A copy you want to keep whatever the schedule says can be <strong>kept</strong> from its page.</p>

<h2 id="elsewhere">Elsewhere: S3 and SFTP</h2>
<p>Each schedule can use one remote destination. Leaving remote retention blank sets no automatic expiry there. When you clear <em>Keep a local copy too</em>, Mario removes the local file only after a successful upload.</p>
<?= shot('connection-new', 'The form of a new S3 connection: provider, bucket, region, access key and folder') ?>
<?= table(['Destination', 'Notes'], [
    ['Amazon S3, Cloudflare R2, DigitalOcean Spaces, Backblaze B2, Wasabi, Hetzner, Scaleway, MinIO', 'Pick the provider and the form fills in the endpoint. Any other S3-compatible storage works too.'],
    ['<a href="https://johnny.web.ap.it/">Johnny</a>', 'Your own S3: its URL and one access key. With a mirrored bucket there, not even who gets into this server can erase the copies.'],
    ['SFTP server', 'A password or a private key. The key of the server is remembered the first time and checked from then on.'],
]) ?>
<p>Files are named <code>shop/shop-20260401-030000-x7Kq.sql.gz</code>. <em>Check it</em> writes, reads and deletes a small file there. <em>Find copies there</em> looks for copies this panel does not know: how you get everything back on a new server.</p>
<p>A copy that cannot be sent stays on the server whatever the schedule says, and <a href="/docs/notifications/">you are told</a>; send it again from its page.</p>
<h3 id="encrypted">Encrypted before they leave</h3>
<p>Give a destination a <strong>password</strong> when you add it, and the copies are encrypted on this server before they are sent (rclone’s <code>crypt</code>: XSalsa20 and Poly1305). Whoever holds the storage sees names and dates of the copies, and files they cannot read. Keep that password somewhere else too: without it, a new server cannot read them either.</p>

<h2 id="proof">Tried, not assumed</h2>
<p>With <strong>Test each scheduled backup</strong>, each one is restored into an empty database, its tables and rows are counted, and it is thrown away. The list says when. Any copy can be tried from its page, one downloaded back from S3 included. The <a href="/docs/problems/#checkup">checkup</a> points out databases whose copies were never tried, are too old, or live only on this server.</p>

<h2 id="restore">Restore</h2>
<ul>
  <li><strong>Into the same database</strong> — everything, or only some tables. What it holds now is copied first and kept for a week, so you can go back. If the dump does not load, that copy goes back in by itself.</li>
  <li><strong>Into a new database</strong> — to look at it, or to take back only what you need.</li>
</ul>
<p>The managers of a database can do both on it. Applications keep their connections; you type the name to confirm.</p>

<h2 id="upload">Download and upload</h2>
<p><strong>Download</strong> gives you a normal <code>.sql.gz</code>: <code>zcat shop.sql.gz | mariadb shop</code> restores it anywhere, without Mario. <strong>Upload a dump</strong> takes a <code>.sql</code>, <code>.sql.gz</code> or <code>.zip</code> from <code>mariadb-dump</code>, <code>mysqldump</code> or another panel, up to 20 GB, in pieces, from the browser or the API. It becomes a copy like the others: nothing changes until you restore it. To replace a database with it in one step, <a href="/docs/databases/#import">import it</a>.</p>
<?= callout('<p>A dump is a list of SQL statements, and an uploaded one could hold anything. It is loaded with an account that can touch one database only, and statements that point elsewhere — <code>USE</code>, <code>CREATE DATABASE</code>, <code>DEFINER</code>s of other users — are left out.</p>', 'note') ?>

<h2 id="space">Space</h2>
<p>Copies are compressed as they are written. A run that would leave less than 512 MB free on the disk is refused, and you are told, rather than taking MariaDB down with it. <em>Backups</em> in the top bar lists all of them, those of deleted databases included.</p>
<?php },
];

<?php

return [
    'path' => '/docs/backups/',
    'title' => 'Backups',
    'description' => 'Scheduled MariaDB backups with retention by rule, sent to S3 or SFTP, each one restored to prove it works; restore a whole database, some tables, or into a new one; download and upload dumps.',
    'lead' => 'Schedule automatic backups per database, keep them locally or on S3 or SFTP, and check that each copy restores.',
    'og' => ['title' => 'Copies that {were tried}', 'kicker' => 'Docs · Databases'],
    'body' => function () { ?>

<?= shot('backups-overview', 'The Databases tab of Backups: for each database whether it is protected, its last copy, its schedule and the next run') ?>

<h2 id="overview">Which databases are safe</h2>
<p><em>Backups</em> in the top bar, for admins, has one line for each database. What needs you comes first.</p>
<?= table(['It says', 'What it means'], [
    ['<strong>Protected</strong>', 'It has a schedule, and its last copy went well'],
    ['<strong>First one coming</strong>', 'It has a schedule that has not run yet'],
    ['<strong>No schedule</strong>, <strong>Schedule paused</strong>', 'There is a copy, and nothing makes the next one'],
    ['<strong>Not sent yet</strong>', 'The last copy is here, and did not reach its destination'],
    ['<strong>No backups</strong>', 'If it is lost, it is gone'],
    ['<strong>Last backup failed</strong>', 'With the reason. The copies of before are still there'],
    ['<strong>Does not restore</strong>', 'The last copy was tried, and did not load as it should'],
]) ?>
<p><strong>History</strong> has every copy of every database, those of deleted databases included. <strong>Destinations</strong> are the S3 buckets and SFTP servers copies can go to.</p>

<h2 id="schedule">Schedule a database backup</h2>
<?= shot('backup-schedule', 'The schedule of the shop: three frequencies, copies sent to Offsite and kept here too, each one tried') ?>
<p>For example, to send a copy of <code>shop</code> to an S3 bucket every six hours and keep it there for 30 days:</p>
<ol>
  <li>As an admin, open <strong>Backups → Destinations</strong>, choose <strong>Add an S3 bucket</strong> or <strong>Add an SFTP server</strong>, and fill in the form. Mario tries it at once. Skip this step if the destination is already there.</li>
  <li>In <strong>Backups → Databases</strong>, choose <strong>Set a schedule</strong> next to <code>shop</code>. It opens the <em>Backups</em> tab of the database.</li>
  <li><strong>1. When?</strong> Copy it <em>every 6 hours</em> starting at <code>00:15</code>, and keep it here for 7 days. The form says what comes of it: at 00:15, 06:15, 12:15 and 18:15, with about 28 copies kept.</li>
  <li><strong>2. Where else?</strong> Choose the destination and keep it there for 30 days. Untick <em>Keep it on this server too</em> if you do not want a copy here.</li>
  <li><strong>3. Does it restore?</strong> Tick <em>Try every scheduled copy</em>, then <strong>Save the schedule</strong>.</li>
</ol>
<p>The card at the top of the tab then says when the last copy was made, when the next one comes and where it goes. The managers of a database can change when it is copied; admins choose the destination.</p>
<p>Up to six <strong>frequencies</strong> for each database, each with its own time to keep: hours, days, weeks or months. When two fall together, one copy is made and kept for the longer time.</p>
<?= table(['How often', 'When', 'Keep each copy', 'Copies kept'], [
    ['Every 6 hours', 'Starting at 00:15', '3 days', 'About 12'],
    ['Every day', 'At 03:00', '30 days', 'About 30'],
    ['Every week', 'On Sunday at 04:00', '365 days', 'About 52'],
]) ?>
<p>Also every 12 hours, and every hour, at the minute you choose. If a copy would go before the next one comes, the form warns you. Times use the time zone displayed on the schedule. The database keeps working while it is copied: the copy is taken in one transaction, consistent across the tables, with views, routines, triggers and events.</p>
<p><strong>Back up now</strong> makes one on the spot, with a note, kept until you delete it or for as long as you say; it can leave personal data out. A copy you want to keep whatever the schedule says can be <strong>kept</strong> from its page.</p>

<h2 id="elsewhere">Elsewhere: S3 and SFTP</h2>
<p>Each schedule can use one remote destination. Leave <em>Keep it there for</em> empty to keep the copies for good. Without <em>Keep it on this server too</em>, the file here goes only once it has arrived there.</p>
<?= shot('connection-new', 'The form of a new S3 connection: provider, bucket, region, access key and folder') ?>
<?= table(['Destination', 'Notes'], [
    ['Amazon S3, Cloudflare R2, DigitalOcean Spaces, Backblaze B2, Wasabi, Hetzner, Scaleway, MinIO', 'Pick the provider and the form fills in the endpoint. Any other S3-compatible storage works too.'],
    ['<a href="https://johnny.web.ap.it/">Johnny</a>', 'Your own S3: its URL and one access key. With a mirrored bucket there, not even who gets into this server can erase the copies.'],
    ['SFTP server', 'A password or a private key. The key of the server is remembered the first time and checked from then on.'],
]) ?>
<p>Files are named <code>shop/shop-20260401-030000-x7Kq.sql.gz</code>. <em>Try it</em> writes, reads and deletes a small file there. <em>Find copies there</em> looks for copies this panel does not know: how you get everything back on a new server.</p>
<p>A copy that cannot be sent stays on the server whatever the schedule says, and <a href="/docs/notifications/">you are told</a>; send it again from its page.</p>
<h3 id="encrypted">Encrypted before they leave</h3>
<p>Give a destination a <strong>password</strong> when you add it, and the copies are encrypted on this server before they are sent (rclone’s <code>crypt</code>: XSalsa20 and Poly1305). Whoever holds the storage sees names and dates of the copies, and files they cannot read. Keep that password somewhere else too: without it, a new server cannot read them either.</p>

<h2 id="proof">Tried, not assumed</h2>
<?= shot('backups', 'The Backups tab of the shop: the last copy, the next one, where they go, and seven copies with the date each one was tried') ?>
<p>With <strong>Try every scheduled copy</strong>, each one is restored into an empty database, its tables and rows are counted, and it is thrown away. The list says when. Any copy can be tried from its page with <strong>Test restore</strong>, one that is only on S3 included. The <a href="/docs/problems/#checkup">checkup</a> points out databases whose copies were never tried, are too old, or live only on this server.</p>

<h2 id="restore">Restore</h2>
<ul>
  <li><strong>Into the same database</strong> — everything, or only some tables. What it holds now is copied first and kept for a week, so you can go back. If the dump does not load, that copy goes back in by itself.</li>
  <li><strong>Into a new database</strong> — to look at it, or to take back only what you need.</li>
</ul>
<p>The managers of a database can do both on it. Applications keep their connections; you type the name to confirm.</p>

<h2 id="upload">Download and upload</h2>
<p><strong>Download</strong> gives you a normal <code>.sql.gz</code>, fetched back first if it is only at its destination: <code>zcat shop.sql.gz | mariadb shop</code> restores it anywhere, without Mario. <strong>Upload a dump</strong> takes a <code>.sql</code>, <code>.sql.gz</code> or <code>.zip</code> from <code>mariadb-dump</code>, <code>mysqldump</code> or another panel, up to 20 GB, in pieces, from the browser or the API. It becomes a copy like the others: nothing changes until you restore it. To replace a database with it in one step, <a href="/docs/databases/#import">import it</a>.</p>
<?= callout('<p>A dump is a list of SQL statements, and an uploaded one could hold anything. It is loaded with an account that can touch one database only, and statements that point elsewhere — <code>USE</code>, <code>CREATE DATABASE</code>, <code>DEFINER</code>s of other users — are left out.</p>', 'note') ?>

<h2 id="failed">When a copy fails</h2>
<p>A scheduled one is tried again after 10 and after 30 minutes; then <a href="/docs/notifications/">you are told</a>, and <em>Backups</em> shows the reason next to the database. The copies of before are not touched, and the last good one is never removed because its time is up. See <a href="/docs/how-it-works/#tasks">Work in the background</a>.</p>

<h2 id="space">Space</h2>
<p>Copies are compressed as they are written. A run that would leave less than 512 MB free on the disk is refused, and you are told, rather than taking MariaDB down with it. <em>Backups → Destinations</em> says how much room copies take here.</p>
<?php },
];

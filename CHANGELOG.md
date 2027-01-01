# Changelog

All notable changes to Mario. Versions follow the release tags; servers on the stable channel install them at night.

## 1.2.2

A security update of one package of the panel, which is ready for PHP 8.6.

### Security

- **`spomky-labs/cbor-php` 3.5.2**: it reads what a passkey sends at sign-in, and the version before had a known vulnerability (the advisory is public).

### PHP

- The panel runs on PHP 8.6 too: its tests pass on 8.5 and 8.6. Your server does not change: PHP is Ubuntu's own, 8.5, with its updates.

## 1.2.1

When a mirror refreshes, when a backup is made, and how long each version stays: now the page says it.

### Schedules

- A frequency reads as a sentence: *Refresh it every day at 04:00 and keep each version for 14 days*. It asks only what it needs. Every hour, that is a minute: before it asked for a time, and `04:00` meant nothing there.
- Below each one, what comes of it: at what times it runs, how far back you can go, and how many versions or copies that makes. Every hour for 7 days is 168 whole copies: now you see it before you save.
- Keep them for **hours, days, weeks or months**. It was always days: too long for every hour, and a sum to do for every week. *Keep it there for*, of a destination, and *Keep it for*, of a backup by hand, have a unit too.
- A new frequency suggests a time to keep that suits it. Before, the `7` you saw in the field was only an example, and saving without typing it was an error.
- It warns when a copy would go before the next one comes, and says what time it is where you are, if the server lives by another time zone.
- The page of a mirror says how often it refreshes and how long its versions stay, without opening the form.
- Transfers that repeat say from when the time counts: with *Every day*, each day at about the time they were started.

### API

- `keep_hours` in the rules of backups and mirrors, instead of `keep_days`, to count in hours. `keep_days` is still there in every answer: nothing changes for who uses it.
- Fixed in the reference: without `remote_keep_days`, the copies at the destination stay until somebody deletes them.

## 1.2.0

The whole server works for MariaDB: memory, processor, disk, the kernel and the nights. And the domain of the database says how to connect.

### A server that is there for MariaDB

- **Temporary files are on the disk, not in memory.** Ubuntu 26.04 keeps `/tmp` in memory, and MariaDB wrote there its large sorts, temporary tables and new indexes: sorting a table of 1.4 million rows took 4.6 GB of it, a new index 940 MB. They go to `/var/tmp`, and take none. A directory you chose yourself stays.
- Sorts and temporary tables never fill the disk: all together they can take half of what is free, one connection three quarters of that. A query without an end stops with an error; before, the limit was 1 TB. A new index takes the room it needs.
- MariaDB comes first. With four copies being compressed, it kept about half of its speed; now it keeps more than 80%. Short of memory, the kernel ends a copy before the panel, and the panel before MariaDB; one worker that ends does not take the others with it.
- What long transactions leave behind (the undo log) is given back to the disk. After a restart, 75% of the data in use comes back to memory by itself: it was 25%.
- An `ALTER` that waits for a table in use gives up after 5 minutes. While it waits nobody else can use that table, and it could last a day. For a longer wait: `lock_wait_timeout` in a file of your own.
- The service of MariaDB can do less on the server: change the clock or the name of the host, read the log of the kernel, make setuid files.
- When a library MariaDB uses gets a fix, or a setting waits for a restart, the update of the server restarts MariaDB at night, between copies. Before, it went on with the old library until somebody restarted it. PHP and the workers too.
- *Monitor → Settings → Performance* shows the rest of the server, and the settings that are yours. The checkup says when SSH lets in with a password: Mario does not change that by itself.
- Fixed: Ubuntu's own updates (`unattended-upgrades`, `needrestart`) could restart MariaDB at any hour, also in the middle of a copy. The file that prevents it was written only when the nightly updates were changed in the panel; now it is written by the installer and by every update.
- Fixed: a setting in `99-local.cnf` won only until Mario tuned MariaDB again, or after a restart. Now it is left alone.

### The page of the database

- The domain of the database says how to connect. Whoever opens it in a browser finds the host ready to copy, the port, and a link to the guide. Small and quiet, light or dark; it loads nothing from other servers. Before, it was a line of text.
- The page does not say who can connect, nor where the panel is. A database on the same domain as the panel has none: the panel answers there.
- Nothing to do after the update: Caddy's file is written again by itself. If you had changed `/etc/caddy/mario.caddy` by hand it is left alone, and the domain answers as before.

### Fixed

- The icon of your account, top right, had the first letter of your email. It has the initials of your name: change it in *Settings*.

### After the update

- The new settings are used at once, except the place of the temporary files and the limits of the service: they wait for a restart of MariaDB, which takes a few seconds. It happens by itself the first night after, between copies; or press *Restart MariaDB* in *Monitor → Settings → Performance*. With the nightly updates of the server off, it is up to you.

## 1.1.1

Documentation only: the panel and the scripts are the ones of 1.1.0.

- Fixed: in the API docs, the example of a copy before a migration read the id of the task from the wrong field. It is `.task.id`.
- What 1.1 changes on a server that was already there, which these notes did not say: the update installs the `supervisor` package, lets the panel start its workers through `sudo`, and runs one migration. Each worker takes about 40 MB of memory.

## 1.1.0

### What takes time

- Backups, restores, mirrors, imports, exports, duplicates and recordings are Laravel jobs in a queue. Workers take them from there, and Supervisor keeps the workers running. The queue is in the panel's own database: there is no Redis to look after.
- One task at a time on each database, in the order they were asked for; two at the same time on a server. *Settings → Background work* and `sudo mario workers` change how many, say how they are and start them again.
- What fails on a schedule is tried again after 10 and after 30 minutes, and only then somebody is told. What failed has a *Try again* button.
- A task whose worker went away says so within seconds, and its half file is removed. An alert says when no worker is there at all.
- A database is exported in the background: the file waits for a day. The API has `POST /api/databases/{database}/exports`, `POST /api/tasks/{task}/retry` and `GET /api/tasks/{task}/download`.

### Easier to understand

- Every task says in one sentence what it is doing, or what it is waiting for, and every page reads it from the same place.
- *Backups* has one line for each database: protected or not, its last copy, the next one, what went wrong. Its history and its destinations have a tab each.
- *Transfers* has a tab for the mirrors and one for the servers. A new transfer is three questions, and says what will be replaced before it starts. A recurring one can be changed after it is made: the other database, personal data, tables only.
- *Mirrors*: how old each one is, how many versions it keeps, when it refreshes. A mirror of a database of this server starts from there too.
- *Activity*: what runs now, what comes next, how it went.
- Menus that said the same thing twice are gone, and the tabs of *Monitor* are six. Links to the old pages still work.
- *Settings*: what few people need is folded away; the events of a notification channel can be chosen in one click.

### Fixed

- An update that was taken back replaced the panel's database file under the processes that had it open. SQLite restores it now.
- Two copies sent to the same SFTP server at the same moment could fail with "key is unknown".

## 1.0.2

- Change values right in the rows of a table: double-click one, or use its pencil. The changes wait until you have reviewed them, before and after, and go in all together or none. If somebody changed a value in the meantime, nothing is written.
- Each row has a pencil that opens its form, and the form asks before it saves.
- A table whose rows cannot be changed says why: no key, a mirror, a role that only reads.
- Fixed: saving a row from its form took away the spaces at the ends of its texts, also of the ones nobody had touched.

## 1.0.1

- Import a dump over a database from its page: a `.zip`, `.sql.gz` or `.sql` takes the place of what it holds, after you type its name. What was there is copied first, and goes back in by itself if the dump does not load.
- *Upload a dump* and the API take `.zip` files too.
- Each database opens on an *Overview*: size, activity and connections over time, largest tables, the queries it spends its time on, what needs a look. It replaces the *Usage* page; the list of tables is on the *Data* tab.
- Charts on the dashboard: queries, processor and memory for admins; activity, data, connections and the busiest databases for everybody, about the databases they see.

## 1.0.0

The first release.

### Databases

- Databases with their user, addresses and copies in one form or one API call; notes, size limits, duplicates, and the ones already on the server taken over.
- A list of addresses for each database, IPv4 and IPv6, enforced by MariaDB's accounts and by a firewall (nftables) that follows the lists and blocks who keeps guessing.
- Database users with one scope on each database — read, read and add, read and write, full — or on all of them; limits on connections, seconds per query, queries, changes and new connections an hour; TLS required; lock.
- *Can't connect?*, which makes the checks MariaDB makes and names the one that fails.
- A data browser: rows with search and filters, an editor, CSV import, exports in CSV, JSON and SQL, structure, ER diagram, SQL console with plans and saved queries.

### Copies

- Backups on up to six rules for each database, each with its own retention; copies to S3-compatible storage and SFTP, encrypted before they leave if you want.
- A restore test for each copy, in a throwaway database.
- Restores of everything, of some tables, or into a new database, with a safety copy first. Downloads and uploads of `.sql.gz` files.
- Mirrors: read-only, on a schedule, with a history, of databases here or on other servers; frozen when the source loses a quarter of its rows.
- Imports from and exports to other MariaDB and MySQL servers, once or on repeat.
- Anonymization by column, in 73 locales, for mirrors, copies, exports, downloads and for people who may only see invented data.

### Monitor

- Slow queries grouped by shape, with thirty days of history, the plan and the index to add; live queries and locks; charts of the server and of each database.
- A recorder that puts every query back in its request and finds N+1 queries, repeated ones, writes one row at a time, missing indexes, forgotten transactions, SQL injection and passwords in clear.
- A nightly checkup of structure, access, passwords, accounts, certificates and copies.
- Limits that stop long queries and idle transactions; thresholds; notifications in the bell, by email, webhook, Slack, Discord and Telegram.

### Panel and API

- Admins, and one role on each database for everybody else; passkeys, authenticator app, codes by email, single sign-on with OpenID Connect, audit log.
- A JSON API with 100 endpoints, an OpenAPI spec, and tokens limited by address, database, rate and date.

### Server

- A one-command installer for Ubuntu 26.04: MariaDB 11.8, Caddy and PHP from Ubuntu's archive.
- MariaDB and the kernel set for the memory, processors and disk of the server, again when they change; swap that grows when memory runs short and shrinks afterwards.
- Nightly updates of Mario, of MariaDB within its long-term release, and of Ubuntu, with a copy first, a health check and a rollback.
- Let's Encrypt certificates for the panel and for MariaDB; domains that can be moved without downtime; a mode for private networks.
- `mario`, the command line of the server.

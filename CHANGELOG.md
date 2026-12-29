# Changelog

All notable changes to Mario. Versions follow the release tags; servers on the stable channel install them at night.

## Unreleased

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

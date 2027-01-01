<h1 align="center">Mario</h1>

<p align="center">
  <strong>Your own MariaDB server, with a panel and an API. Looked after.</strong>
</p>

<p align="center">
  Databases and users open only to the addresses you list, backups that were really restored, mirrors,<br>
  copies without personal data, a monitor that finds your N+1 queries, and a server that tunes and updates itself.
</p>

<p align="center">
  <a href="https://mario.web.ap.it"><strong>Website and docs</strong></a> ·
  <a href="#install"><strong>Install</strong></a> ·
  <a href="#what-it-does"><strong>What it does</strong></a> ·
  <a href="#the-api"><strong>API</strong></a> ·
  <a href="#try-it-on-your-laptop"><strong>Local demo</strong></a> ·
  <a href="LICENSE">MIT</a>
</p>

![The dashboard of Mario: databases, space, queries, connections and problems](docs/img/shots/dashboard.webp)

## Install

On a fresh **Ubuntu 26.04** server, with a DNS record for the database and one for the panel (or one for both) that point to it:

```bash
curl -fsSL https://raw.githubusercontent.com/andreapollastri/mario/main/scripts/autoinstall.sh | sudo bash
```

It asks for the two names and the email of the first admin. About a minute later there are MariaDB 11.8 with TLS on port 3306, the panel on HTTPS, a firewall that follows your lists, settings for that server, and nightly updates. Everything comes from Ubuntu's own archive.

Without questions, for scripts:

```bash
curl -fsSL https://raw.githubusercontent.com/andreapollastri/mario/main/scripts/autoinstall.sh | sudo bash -s -- \
  --database db.example.com --panel panel.example.com --email you@example.com --yes
```

[The Quickstart](https://mario.web.ap.it/docs/quickstart/) has every option.

## What it does

| | |
|---|---|
| **Databases** | Create them with their user, addresses and copies in one form; duplicate, limit in size, take over the ones that are already there |
| **Access by address** | Each database lists the addresses it accepts, enforced by MariaDB's accounts *and* by the firewall. *Can't connect?* says which check fails |
| **Users with scopes** | Read, read and add, read and write, full: one scope on each database. Limits on connections, seconds per query, queries an hour; TLS required |
| **Backups** | Rules with their own retention, copies to **S3** and **SFTP**, encrypted if you want. **Each copy is restored into an empty database to prove it works.** Restore everything, some tables, or into a new database; download `.sql.gz`, upload it or a `.zip`, or import it over the database |
| **Mirrors** | Read-only copies that refresh themselves, with a history, of databases here or on other servers. They freeze when the source loses its rows |
| **Transfers** | Import from and export to other MariaDB and MySQL servers, once or on repeat |
| **Work in the background** | What takes time is a Laravel job in a queue, done by workers that Supervisor keeps running: no page to keep open. *Activity* says what runs, what it waits for and how it went, with *Try again* on what failed |
| **Anonymization** | What each column becomes in the copies that leave production: invented names, emails, documents, by country; the same value always becomes the same one, so relations still hold |
| **Data browser** | Rows with filters, an editor that knows the types, CSV in and out, structure, ER diagram, SQL console with plans and saved queries |
| **Monitor** | Slow queries by shape with their plan and the index to add, live queries and locks, a month of charts, refused sign-ins, the error log |
| **Problems** | Record a minute of production and find **N+1 queries**, missing indexes, writes one row at a time, **SQL injection** and passwords in clear, with the fix. A checkup every night: structure, access, copies |
| **Limits and alerts** | On users, databases, the server and API tokens. Bell, email, signed webhooks, Slack, Discord, Telegram |
| **API** | A hundred endpoints with an OpenAPI spec; tokens limited by address, database, rate and date |
| **People** | Admins, and one role on each database for everybody else, down to *sees anonymized data only*. Passkeys, two factors, single sign-on, audit log |
| **The server** | Settings worked out from memory, processors and disk; swap that grows and shrinks; nightly updates of Mario, MariaDB and Ubuntu, with a rollback |

<table>
  <tr>
    <td width="50%"><img src="docs/img/shots/recording.webp" alt="A recording with its N+1 queries"><br><sub><b>N+1, found</b> — every query of a minute, back in the requests they came from</sub></td>
    <td width="50%"><img src="docs/img/shots/access.webp" alt="The Access tab"><br><sub><b>Access</b> — who gets in, and from where</sub></td>
  </tr>
  <tr>
    <td><img src="docs/img/shots/backups.webp" alt="The Backups tab"><br><sub><b>Backups</b> — the green ones were restored</sub></td>
    <td><img src="docs/img/shots/anonymization.webp" alt="The Anonymization tab"><br><sub><b>Anonymization</b> — production's shape, with nobody in it</sub></td>
  </tr>
  <tr>
    <td><img src="docs/img/shots/rows.webp" alt="The data browser"><br><sub><b>Data</b> — rows, structure, diagram, SQL</sub></td>
    <td><img src="docs/img/shots/performance.webp" alt="Monitor, Performance"><br><sub><b>Performance</b> — set for this server, and why</sub></td>
  </tr>
</table>

## How it fits together

```mermaid
flowchart LR
  A[Applications] -- "TLS :3306" --> F{{Firewall: listed addresses}} --> M[(MariaDB 11.8)]
  B[Browser · API] -- "HTTPS :443" --> C[Caddy] --> P[Panel: Laravel, SQLite]
  P -- local socket --> M
  P -- queue --> W[Workers: Laravel jobs, kept by Supervisor]
  W -- "copies, mirrors, transfers" --> M
  W --> S[S3 · SFTP · other servers]
  P -- "a few exact commands" --> T[mario: update, tune, firewall, domains]
  T --> M
```

Applications reach MariaDB directly, with their own drivers: nothing of Mario is on that path. What takes time waits in a queue, and workers do it: no page has to stay open. [How it works](https://mario.web.ap.it/docs/how-it-works/) has the details, and [what Mario is not](https://mario.web.ap.it/docs/how-it-works/#not): one server, no replicas, no point-in-time recovery.

## The API

A database, its user, its addresses and its nightly copies, in one call:

```bash
curl -X POST https://panel.example.com/api/databases/provision \
  -H "Authorization: Bearer $MARIO_TOKEN" -H "Content-Type: application/json" \
  -d '{"name": "shop", "networks": ["203.0.113.24"]}'
```

The answer has an `env` ready for a Laravel application. The spec is on your panel at `/api/openapi.yaml`, with a page to try it at `/api/docs`. [More](https://mario.web.ap.it/docs/api/).

## On the server

```bash
sudo mario status
```

`mario` also makes admins and tokens, updates, tunes, moves domains and runs the firewall: `sudo mario help`, or [the CLI](https://mario.web.ap.it/docs/cli/).

## Try it on your laptop

Docker, and nothing else:

```bash
git clone https://github.com/andreapollastri/mario.git && cd mario && demo/up.sh
```

Then open <http://127.0.0.1:8098> and sign in as `demo@mario.test` with `mario-demo`. There are sample databases, an application that uses them badly, copies on an SFTP server, and problems to find. [demo/README.md](demo/README.md) has the rest.

## Work on it

| Where | What |
|---|---|
| `panel/` | The panel and the API: Laravel 13, PHP 8.5 (Ubuntu's) or 8.6, no JavaScript build |
| `scripts/` | The installer, the `mario` command and its tools, their tests |
| `config/` | What is written on the server: MariaDB, PHP-FPM, cron, sudo, systemd |
| `demo/` | The local demo, and the script that takes the screenshots |
| `tools/docs-site/` | The source of [mario.web.ap.it](https://mario.web.ap.it), built into `docs/` |

The tests of the panel run against a real MariaDB, in a container that is like a server:

```bash
scripts/tests/panel.sh
```

The tools of the server, and a whole installation with its updates and a change of domains:

```bash
python3 -B -m unittest discover -s scripts/tests
```

```bash
scripts/tests/install.sh
```

A release is a tag `X.Y.Z` whose `VERSION` file says the same; servers on the stable channel install it at night.

## Security

Found something? Please use GitHub's [private report](https://github.com/andreapollastri/mario/security/advisories/new) instead of an issue. The model is in [Security](https://mario.web.ap.it/docs/security/).

## License

[MIT](LICENSE). Mario grew out of [Johnny](https://github.com/andreapollastri/johnny), the same idea for S3 storage. MariaDB is a trademark of its owners; Mario is an independent project that installs [MariaDB Server](https://mariadb.org/) (GPLv2) from Ubuntu's archive, as it is.

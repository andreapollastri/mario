# The local demo

The whole panel on your computer, with sample databases, in one container. Not for production: [scripts/autoinstall.sh](../scripts/autoinstall.sh) sets up a server.

```bash
demo/up.sh
```

| What | Where |
|---|---|
| Panel | <http://127.0.0.1:8098> — `demo@mario.test` / `mario-demo` |
| MariaDB | `127.0.0.1:13306`, with a user you create in the panel |
| Logs | `docker exec mario-demo ls /state/logs` |
| Workers | `docker exec mario-demo supervisorctl status` |

`demo/down.sh` stops it and keeps the data; `demo/down.sh --wipe` deletes everything. Other ports: `MARIO_DEMO_PORT` and `MARIO_DEMO_DB_PORT`.

Marta (`marta@agency.test`, manager and editor) and Paolo (`paolo@agency.test`, who sees the shop with anonymized data) have the same password: sign in as them to see what a user sees.

## What is real and what is not

MariaDB, the copies, their restore tests, the SFTP server, the mirrors, the recorder and what it finds are real: `traffic.php` is an application that uses the shop badly. The month of charts is made up. Updates, domains, tuning and the firewall need a server: `demo/mario` stands for the root command and only pretends.

## Files

| File | What it does |
|---|---|
| `Dockerfile`, `up.sh`, `down.sh` | The container |
| `start.sh` | What runs inside: MariaDB, an SFTP server, the panel, its workers under Supervisor and its scheduler |
| `seed.php` | The databases, people, copies, mirrors, charts and problems |
| `traffic.php` | The application: N+1 queries, a missing index, an injection |
| `mario` | Answers in the place of the root command |
| `screenshots.mjs` | Takes the pictures of the website from the running demo |

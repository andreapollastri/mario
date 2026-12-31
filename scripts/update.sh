#!/usr/bin/env bash
# The install steps of the Mario checkout as it is, without touching git: packages, commands, MariaDB,
# PHP, the panel, its workers, and the numbered migrations of scripts/migrations/ that did not run yet.
#
# Run by mario-update after it checks a build out (and again on the previous build when an update
# fails), and by `sudo mario update ensure`. Updating to a newer build is `sudo mario update apply`.
#
# Usage: sudo bash scripts/update.sh [/path/to/the/checkout]
set -euo pipefail
umask 022

[ "$(id -u)" = 0 ] || { echo "Run as root (sudo)." >&2; exit 1; }
# Started with systemd-run (the panel's Update button) there is no HOME, and Composer needs one.
if [ -z "${HOME:-}" ]; then HOME=$(getent passwd 0 | cut -d: -f6); export HOME; fi

REPO_ROOT=${1:-$(tr -d '[:space:]' 2>/dev/null < /etc/mario/repo.path || true)}
[ -n "$REPO_ROOT" ] && [ -d "$REPO_ROOT/scripts" ] || { echo "The checkout of Mario was not found: pass its path." >&2; exit 1; }
REPO_ROOT=$(cd "$REPO_ROOT" && pwd)
export REPO_ROOT
# shellcheck source=lib/server.sh
. "$REPO_ROOT/scripts/lib/server.sh"

echo "Mario $(tr -d '[:space:]' < "$REPO_ROOT/VERSION") — install steps"
install_packages
install_commands
setup_panel
setup_mariadb
setup_mariadb_account
finish_panel
setup_php
setup_schedule
setup_caddy

# What a release changes on servers that are already there: NNN_*.sh, once each.
last=$(tr -d '[:space:]' 2>/dev/null < /etc/mario/migrations.state || true)
for step in "$REPO_ROOT"/scripts/migrations/[0-9][0-9][0-9]_*.sh; do
    [ -f "$step" ] || continue
    number=$(basename "$step" | cut -d_ -f1)
    if (( 10#$number <= 10#${last:-0} )); then continue; fi
    echo "Migration $(basename "$step")"
    bash "$step"
    echo "$number" > /etc/mario/migrations.state
done

/usr/local/bin/mario tune apply || echo "Warning: mario tune did not finish; MariaDB keeps the settings it has." >&2
# Last: until here a step that fails takes the update back, and the workers of before go on.
setup_workers
echo "Install steps finished."

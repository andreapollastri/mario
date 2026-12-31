#!/usr/bin/env bash
#
# Installs Mario on a fresh Ubuntu 26.04 server: MariaDB, the panel, Caddy with its certificates.
#
#   curl -fsSL https://raw.githubusercontent.com/andreapollastri/mario/main/scripts/autoinstall.sh | sudo bash
#
# It asks for the domains and the first account. To answer in advance, and be asked nothing:
#
#   … | sudo bash -s -- --database db.example.com --panel panel.example.com --email you@example.com --yes
#
#   --database DOMAIN   where applications connect
#   --panel DOMAIN      where the panel opens; the same one as the database is fine (the default)
#   --email EMAIL       the first admin; the password is asked, or made and shown once
#   --internal-tls      certificates signed by this server: for a private network, where Let's Encrypt
#                       cannot reach it
#   --no-firewall       leave the port of MariaDB open to everybody (MariaDB still refuses who is not listed)
#   --dir DIR           where the checkout goes (/opt/mario)
#   --ref REF           a branch, a tag or a commit instead of the newest release
#   --yes               do not ask for confirmation
#
# The DNS of both domains must point to this server first, with ports 80 and 443 open.
# Running it again on the same server is safe: it finishes what is missing.
#
set -euo pipefail
umask 022

REPOSITORY=${MARIO_REPO:-https://github.com/andreapollastri/mario.git}
DIR=/opt/mario DATABASE="" PANEL="" EMAIL="" PASSWORD="" REF="" TLS="" FIREWALL=1 YES=0

die() { echo "Error: $*" >&2; exit 1; }
title() { printf '\n\033[1m%s\033[0m\n' "$*"; }

main() {
    while [ $# -gt 0 ]; do
        case "$1" in
            --database|--panel|--email|--dir|--ref) [ $# -ge 2 ] || die "$1 needs a value" ;;&
            --database) DATABASE=$2; shift 2 ;;
            --panel) PANEL=$2; shift 2 ;;
            --email) EMAIL=$2; shift 2 ;;
            --dir) DIR=$2; shift 2 ;;
            --ref) REF=$2; shift 2 ;;
            --internal-tls) TLS=internal; shift ;;
            --no-firewall) FIREWALL=0; shift ;;
            --yes|-y) YES=1; shift ;;
            *) die "unknown option: $1" ;;
        esac
    done

    [ "$(id -u)" = 0 ] || die "run it as root (sudo)."
    # shellcheck disable=SC1091
    . /etc/os-release
    [ "${ID:-}" = ubuntu ] && [ "$(printf '%s\n' 26.04 "${VERSION_ID:-0}" | sort -V | head -n1)" = 26.04 ] || die "Mario needs Ubuntu 26.04 or newer (this is ${PRETTY_NAME:-something else})."
    [ -d /run/systemd/system ] || die "Mario needs systemd."
    [ "$(awk '/^MemTotal:/ {print int($2 / 1024)}' /proc/meminfo)" -ge 400 ] || die "Mario needs at least 512 MB of memory (1 GB is better)."
    if [ ! -f /etc/mario/repo.path ] && [ -n "$(find /var/lib/mariadb /var/lib/mysql -mindepth 1 -maxdepth 1 -type d ! -name mysql ! -name performance_schema ! -name sys ! -name test ! -name '#*' 2>/dev/null)" ]; then
        die "there are databases on this server already. Mario wants a server of its own: install it on a new one, then bring them over with Transfers."
    fi

    # Piped from curl, standard input is this script: the questions go to the terminal.
    if [ "$YES" = 0 ] || [ -z "$DATABASE" ] || [ -z "$EMAIL" ]; then
        { : </dev/tty; } 2>/dev/null || die "there is no terminal to ask on: use --database DOMAIN --email EMAIL --yes"
    fi
    title "Mario — MariaDB with a panel"
    if [ -z "$DATABASE" ]; then read -r -p "Domain of the database, such as db.example.com: " DATABASE </dev/tty; fi
    if [ -z "$PANEL" ] && [ "$YES" = 0 ]; then read -r -p "Domain of the panel [$DATABASE]: " PANEL </dev/tty; fi
    PANEL=${PANEL:-$DATABASE}
    DATABASE=$(domain "$DATABASE") PANEL=$(domain "$PANEL")
    if [ -z "$EMAIL" ]; then read -r -p "Email of the first admin: " EMAIL </dev/tty; fi
    [[ "$EMAIL" =~ ^[^@[:space:]]+@[^@[:space:]]+\.[^@[:space:]]+$ ]] || die "\"$EMAIL\" is not an email address."
    if [ "$YES" = 0 ]; then
        read -r -s -p "Password, 12 characters or more [make one]: " PASSWORD </dev/tty; echo
        [ -z "$PASSWORD" ] || [ ${#PASSWORD} -ge 12 ] || die "the password needs at least 12 characters."
        printf '\nThis server will run MariaDB for %s and the panel at https://%s.\n' "$DATABASE" "$PANEL"
        [ -n "$TLS" ] || check_dns "$DATABASE" "$PANEL"
        read -r -p "Go on? [Y/n] " answer </dev/tty
        [[ "${answer:-y}" =~ ^[Yy] ]] || exit 0
    fi

    title "Packages"
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -q >/dev/null
    apt-get install -y -q -o DPkg::Lock::Timeout=600 --no-install-recommends git ca-certificates curl sudo jq >/dev/null
    checkout

    # shellcheck source=lib/server.sh
    . "$REPO_ROOT/scripts/lib/server.sh"
    install_packages
    install_commands
    [ -f /etc/mario/server.env ] || printf '# internal: Caddy signs the certificates itself. Empty: Let'"'"'s Encrypt.\nCADDY_TLS=%s\n' "$TLS" > /etc/mario/server.env

    title "The panel"
    setup_panel
    set_env APP_URL "https://$PANEL"
    set_env MARIO_DB_PUBLIC_HOST "$DATABASE"

    title "MariaDB"
    setup_mariadb
    setup_mariadb_account
    finish_panel
    setup_php
    setup_workers
    setup_schedule
    /usr/local/bin/mario tune apply --restart || echo "Warning: mario tune did not finish; MariaDB keeps the settings it has." >&2

    title "Certificates"
    if command -v ufw >/dev/null 2>&1 && grep -q "^Status: active" <<<"$(ufw status 2>/dev/null)"; then
        for port in 80 443 3306; do ufw allow "$port/tcp" >/dev/null; done
        echo "ufw is on: opened ports 80, 443 and 3306"
    fi
    setup_caddy
    for _ in $(seq 40); do
        [ "$(curl -s -o /dev/null -w '%{http_code}' -k --noproxy '*' --resolve "$PANEL:443:127.0.0.1" --max-time 5 "https://$PANEL/up" || true)" != 200 ] || break
        sleep 3
    done
    /usr/local/bin/mario domains certificate
    if [ "$FIREWALL" = 1 ]; then /usr/local/bin/mario firewall on || echo "Warning: the firewall is not on; try again with: sudo mario firewall on" >&2; fi

    title "The first admin"
    [ -n "$PASSWORD" ] || { PASSWORD=$(openssl rand -base64 18 | tr -d '/+=' | cut -c1-20); MADE=1; }
    printf '%s\n' "$PASSWORD" | artisan mario:admin "$EMAIL" --stdin >/dev/null
    bash "$REPO_ROOT/scripts/mario-update" status >/dev/null || true

    title "Mario is ready"
    echo "Panel      https://$PANEL"
    echo "Sign in    $EMAIL"
    [ -z "${MADE:-}" ] || echo "Password   $PASSWORD   (shown only now)"
    echo "Database   $DATABASE, port 3306"
    echo
    echo "sudo mario status says how it is. Updates run by themselves every night."
    if [ "$(curl -s -o /dev/null -w '%{http_code}' -k --noproxy '*' --resolve "$PANEL:443:127.0.0.1" --max-time 5 "https://$PANEL/up" || true)" != 200 ]; then
        echo
        echo "The panel has no certificate yet: point the DNS of $PANEL and $DATABASE to this server and open"
        echo "ports 80 and 443. Caddy keeps trying, and MariaDB gets its certificate within the hour."
    fi
}

domain() {
    local name; name=$(printf '%s' "$1" | tr '[:upper:]' '[:lower:]' | sed -E -e 's#^https?://##' -e 's#[/.]+$##')
    [[ "$name" =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])?$ ]] || die "\"$1\" is not a domain name."
    echo "$name"
}

# check_dns DOMAIN… — only a hint: a proxy, or an address of the network, can be right too
check_dns() {
    local name here addresses
    here=" $(hostname -I 2>/dev/null) "
    for name in $(printf '%s\n' "$@" | sort -u); do
        addresses=$(getent ahosts "$name" | awk '{print $1}' | sort -u | paste -sd' ' - || true)
        if [ -z "$addresses" ]; then echo "Note: $name does not resolve yet. Point it to this server: the certificate needs it."
        elif ! grep -qF " ${addresses%% *} " <<<"$here"; then echo "Note: $name points to $addresses, which is not an address of this server's network cards."
        fi
    done
}

# The checkout Mario runs from and updates: this one when the script is inside of it, or a clone.
checkout() {
    local here=""
    if [ -f "${BASH_SOURCE[0]:-}" ]; then here=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd); fi
    if [ -n "$here" ] && [ -d "$here/.git" ] && [ -f "$here/panel/artisan" ]; then
        REPO_ROOT=$here
        case "$REPO_ROOT" in /root/*|/home/*) die "the panel cannot read $REPO_ROOT: clone Mario in /opt/mario." ;; esac
        return 0
    fi
    REPO_ROOT=$DIR
    if [ ! -d "$DIR/.git" ]; then
        echo "Fetching Mario into $DIR"
        git clone -q "$REPOSITORY" "$DIR"
    fi
    if [ -z "$REF" ]; then
        REF=$(git -c safe.directory="$DIR" -C "$DIR" tag -l | grep -E '^v?[0-9]+\.[0-9]+(\.[0-9]+)?$' | sort -V | tail -n1 || true)
        REF=${REF:-origin/main}
    fi
    git -c safe.directory="$DIR" -c advice.detachedHead=false -C "$DIR" checkout -q "$REF"
}

# Read to the end before anything runs: a download that is cut short does nothing.
main "$@"

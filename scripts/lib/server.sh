#!/usr/bin/env bash
# What this server needs to run Mario, step by step. Every step can run again: it changes only what is
# not as it should be. Sourced by autoinstall.sh (a new server) and update.sh (every update).
# Needs REPO_ROOT, the git checkout.

: "${REPO_ROOT:?REPO_ROOT must be set}"
PANEL_DIR=$REPO_ROOT/panel
SHARE=/usr/local/share/mario
DATA=/var/lib/mario

as_panel() { (cd / && sudo -u www-data "$@"); }
artisan() { as_panel php "$PANEL_DIR/artisan" "$@"; }

# put FILE MODE — standard input into FILE; 0 when that changed it
put() {
    local tmp; tmp=$(mktemp); cat > "$tmp"
    if [ -f "$1" ] && cmp -s "$tmp" "$1"; then rm -f "$tmp"; return 1; fi
    install -D -m "${2:-0644}" "$tmp" "$1"; rm -f "$tmp"
}

apt_get() {
    DEBIAN_FRONTEND=noninteractive NEEDRESTART_SUSPEND=1 apt-get -y -q -o DPkg::Lock::Timeout=600 -o Dpkg::Use-Pty=0 \
        -o Dpkg::Options::=--force-confdef -o Dpkg::Options::=--force-confold "$@"
}

# Everything comes from Ubuntu's own archive: nothing to add to apt, and the nightly update covers it all.
PACKAGES=(ca-certificates curl git unzip openssl openssh-client sudo cron jq sqlite3 python3 gzip zstd nftables logrotate supervisor
    mariadb-server mariadb-client rclone caddy composer
    php-fpm php-cli php-mysql php-sqlite3 php-mbstring php-xml php-curl php-intl php-bcmath php-zip php-gmp)

install_packages() {
    local missing=() name
    for name in "${PACKAGES[@]}"; do
        dpkg-query -W -f='${db:Status-Abbrev}' "$name" 2>/dev/null | grep -q '^ii' || missing+=("$name")
    done
    [ ${#missing[@]} -gt 0 ] || return 0
    echo "Installing: ${missing[*]}"
    local log=/var/log/mario-packages.log
    if ! { apt_get update && apt_get install --no-install-recommends "${missing[@]}"; } > "$log" 2>&1; then
        tail -n 20 "$log" >&2
        echo "The packages could not be installed: see $log" >&2
        return 1
    fi
}

# The commands: /usr/local/bin/mario and what is behind it, apart from the checkout, so that an update
# can replace the checkout while they run.
install_commands() {
    local name
    install -d -m 0755 "$SHARE" /etc/mario
    for name in mario-update mario-domains mario-firewall mario-tune mario-workers; do install -m 0755 "$REPO_ROOT/scripts/$name" "$SHARE/$name"; done
    install -m 0644 "$REPO_ROOT/VERSION" "$SHARE/VERSION"
    install -m 0755 "$REPO_ROOT/scripts/mario" /usr/local/bin/mario
    printf '%s\n' "$REPO_ROOT" > /etc/mario/repo.path
    # Git refuses a checkout of somebody else, and Composer calls git.
    git config --system --get-all safe.directory 2>/dev/null | grep -qxF "$REPO_ROOT" || git config --system --add safe.directory "$REPO_ROOT"
}

setup_mariadb() {
    local restart=0 host
    # Mario reads refused sign-ins here. AppArmor lets MariaDB write in this directory, and the group is the panel's.
    install -d -m 2750 -o mysql -g www-data /var/log/mariadb
    # A certificate of its own from the start: Caddy's takes its place as soon as it is there.
    if [ ! -f /etc/mysql/mario/cert.pem ]; then
        host=$(sed -n 's/^MARIO_DB_PUBLIC_HOST=//p' "$PANEL_DIR/.env" 2>/dev/null | tr -d '"' | tail -n1); host=${host:-$(hostname -f)}
        install -d -m 0755 /etc/mysql/mario
        openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:prime256v1 -nodes -days 3650 -subj "/CN=$host" -addext "subjectAltName=DNS:$host" \
            -keyout /etc/mysql/mario/key.pem -out /etc/mysql/mario/cert.pem 2>/dev/null
        chown root:mysql /etc/mysql/mario/key.pem; chmod 0640 /etc/mysql/mario/key.pem; chmod 0644 /etc/mysql/mario/cert.pem
        cp /etc/mysql/mario/cert.pem /etc/mysql/mario/ca.pem
    fi
    if put /etc/mysql/mariadb.conf.d/80-mario.cnf < "$REPO_ROOT/config/mariadb.cnf"; then restart=1; fi
    put /etc/logrotate.d/mario < "$REPO_ROOT/config/logrotate" || true
    systemctl enable mariadb >/dev/null 2>&1 || true
    if [ "$restart" = 1 ] || ! systemctl is-active --quiet mariadb; then systemctl restart mariadb; fi
}

# The account the panel works with: only from this server, with a password nobody needs to know.
setup_mariadb_account() {
    local password
    password=$(sed -n 's/^MARIO_DB_PASSWORD=//p' "$PANEL_DIR/.env" 2>/dev/null | tail -n1)
    if [ -n "$password" ] && mariadb --no-defaults --protocol=socket --skip-ssl -u mario "-p$password" -e 'SELECT 1' >/dev/null 2>&1; then return 0; fi
    password=$(openssl rand -hex 24)
    mariadb --protocol=socket -u root -e "CREATE OR REPLACE USER 'mario'@'localhost' IDENTIFIED BY '$password'; GRANT ALL PRIVILEGES ON *.* TO 'mario'@'localhost' WITH GRANT OPTION;"
    set_env MARIO_DB_PASSWORD "$password"
    # What the package leaves open to anybody on the server.
    mariadb --protocol=socket -u root -e "DROP DATABASE IF EXISTS test; DELETE FROM mysql.global_priv WHERE User = ''; FLUSH PRIVILEGES;"
}

# set_env KEY VALUE — one line of the panel's .env
set_env() {
    local text
    text=$(awk -v k="$1" -v v="$2" 'index($0, k "=") == 1 { print k "=" v; done = 1; next } { print } END { if (!done) print k "=" v }' "$PANEL_DIR/.env")
    printf '%s\n' "$text" | as_panel tee "$PANEL_DIR/.env" >/dev/null
}

setup_php() {
    local version children changed=0
    version=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
    # A page of the panel takes about 40 MB: a tenth of the memory, between 5 and 32 of them.
    children=$(awk '/^MemTotal:/ { n = int($2 / 1024 / 400); print (n < 5 ? 5 : (n > 32 ? 32 : n)) }' /proc/meminfo)
    if sed "s/@CHILDREN@/$children/" "$REPO_ROOT/config/php-fpm.conf" | put "/etc/php/$version/fpm/pool.d/mario.conf"; then changed=1; fi
    # The pool of the package has nothing to serve here.
    if [ -f "/etc/php/$version/fpm/pool.d/www.conf" ] && ! grep -rqs "php$version-fpm.sock\|php-fpm.sock" /etc/caddy /etc/nginx /etc/apache2; then
        mv "/etc/php/$version/fpm/pool.d/www.conf" "/etc/php/$version/fpm/pool.d/www.conf.disabled"; changed=1
    fi
    # After an upgrade to another PHP, the old one would hold the socket.
    local old
    for old in /etc/php/*/fpm/pool.d/mario.conf; do
        case "$old" in "/etc/php/$version/"*) ;; *) rm -f "$old"; systemctl disable --now "php$(cut -d/ -f4 <<<"$old")-fpm" >/dev/null 2>&1 || true ;; esac
    done
    systemctl enable "php$version-fpm" >/dev/null 2>&1 || true
    if [ "$changed" = 1 ]; then systemctl restart "php$version-fpm"; else systemctl start "php$version-fpm"; fi
}

setup_panel() {
    install -d -m 0750 -o www-data -g www-data "$DATA" "$DATA/backups"
    install -d -m 0755 "$PANEL_DIR/bootstrap/cache" "$PANEL_DIR"/storage/{logs,app,framework/{sessions,views,cache}}
    echo "The panel: composer install"
    COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet --working-dir="$PANEL_DIR"
    # The panel can write where it keeps things, and cannot change its own code.
    chown -R root:root "$PANEL_DIR"
    chown -R www-data:www-data "$PANEL_DIR/storage" "$PANEL_DIR/bootstrap/cache"
    if [ ! -f "$PANEL_DIR/.env" ]; then
        install -m 0600 -o www-data -g www-data "$PANEL_DIR/.env.example" "$PANEL_DIR/.env"
        # Little memory: one copy at a time, and the rest is for the data.
        if [ "$(awk '/^MemTotal:/ { print int($2 / 1024) }' /proc/meminfo)" -lt 1200 ]; then set_env MARIO_TASK_CONCURRENCY 1; fi
        set_env APP_KEY "base64:$(openssl rand -base64 32)"
    fi
    chown www-data:www-data "$PANEL_DIR/.env"; chmod 0600 "$PANEL_DIR/.env"
    [ -f "$DATA/panel.sqlite" ] || install -m 0600 -o www-data -g www-data /dev/null "$DATA/panel.sqlite"
}

# After MariaDB and its account are there.
finish_panel() {
    artisan migrate --force --quiet
    artisan config:cache --quiet
    artisan route:cache --quiet
    artisan view:cache --quiet
}

# What takes time runs here, and not in PHP-FPM: after the caches, so that the workers start with them.
setup_workers() {
    /usr/local/bin/mario workers write
    # The ones that were there finish their task, and start again with the code of now.
    /usr/local/bin/mario workers restart >/dev/null
}

setup_schedule() {
    visudo -cqf "$REPO_ROOT/config/mario-panel.sudoers.example" || { echo "the sudo rules of the panel are not valid" >&2; return 1; }
    put /etc/sudoers.d/mario-panel 0440 < "$REPO_ROOT/config/mario-panel.sudoers.example" || true
    sed "s#@PANEL@#$PANEL_DIR#g" "$REPO_ROOT/config/cron" | put /etc/cron.d/mario || true
    touch /var/log/mario-update.log /var/log/mario-domains.log; chmod 0640 /var/log/mario-update.log /var/log/mario-domains.log
    local unit changed=0
    for unit in mario-tune.service mario-tune.timer; do
        if put "/etc/systemd/system/$unit" < "$REPO_ROOT/config/$unit"; then changed=1; fi
    done
    if [ "$changed" = 1 ]; then systemctl daemon-reload; fi
    systemctl enable --now mario-tune.timer cron.service >/dev/null 2>&1 || true
    bash "$REPO_ROOT/scripts/mario-update" own-updates || echo "Warning: Ubuntu's own updates may restart MariaDB at any hour" >&2
}

setup_caddy() {
    # The page of the package on port 80 is of no use here; a Caddyfile somebody wrote stays, with one line more.
    if [ ! -f /etc/caddy/Caddyfile ] || grep -q 'The Caddyfile is an easy way to configure your Caddy web server' /etc/caddy/Caddyfile && ! grep -q 'mario.caddy' /etc/caddy/Caddyfile; then
        printf '# Sites of your own can go here.\nimport /etc/caddy/mario.caddy\n' > /etc/caddy/Caddyfile
    elif ! grep -q 'import /etc/caddy/mario.caddy' /etc/caddy/Caddyfile; then
        printf '\nimport /etc/caddy/mario.caddy\n' >> /etc/caddy/Caddyfile
    fi
    systemctl enable caddy >/dev/null 2>&1 || true
    /usr/local/bin/mario domains write
}

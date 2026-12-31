#!/usr/bin/env bash
# Runs inside the demo container (see Dockerfile): MariaDB, an SFTP server that stands for "somewhere
# else", the panel with its workers and its scheduler. The first start fills it (seed.php); the data is in /state.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
state="${MARIO_DEMO_STATE:-/state}"
port="${MARIO_DEMO_PORT:-8098}"
mkdir -p "$state"/{backups,offsite,logs}

echo "MariaDB…"
install -d -o mysql -g mysql "$state/mysql" /run/mysqld
if [ ! -d "$state/mysql/mysql" ]; then
  mariadb-install-db --user=mysql --datadir="$state/mysql" --skip-test-db >"$state/logs/mariadb-install.log" 2>&1
fi
mariadbd --user=mysql --datadir="$state/mysql" --socket=/run/mysqld/mysqld.sock --bind-address=0.0.0.0 \
  --skip-name-resolve --userstat=1 --log-bin-trust-function-creators=1 --event-scheduler=ON >"$state/logs/mariadb.log" 2>&1 &
for _ in $(seq 60); do mariadb-admin ping >/dev/null 2>&1 && break; sleep 1; done
mariadb -e "CREATE USER IF NOT EXISTS 'mario'@'localhost' IDENTIFIED BY 'mario-demo'; GRANT ALL PRIVILEGES ON *.* TO 'mario'@'localhost' WITH GRANT OPTION"

echo "SFTP…"
rclone serve sftp "$state/offsite" --addr 127.0.0.1:2022 --user mario --pass mario-demo >"$state/logs/sftp.log" 2>&1 &

echo "Panel…"
cd "$root/panel"
export APP_ENV=demo MARIO_DEMO_SERVER="$state/server"
if [ ! -f "$state/app.key" ]; then php -r 'echo "base64:".base64_encode(random_bytes(32));' >"$state/app.key"; fi
cat >.env.demo <<ENV
APP_NAME=Mario
APP_ENV=demo
APP_KEY=$(cat "$state/app.key")
APP_DEBUG=true
APP_URL=http://127.0.0.1:$port
DB_CONNECTION=sqlite
DB_DATABASE=$state/panel.sqlite
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
LOG_CHANNEL=single
MAIL_MAILER=log
MARIO_DB_SOCKET=/run/mysqld/mysqld.sock
MARIO_DB_USERNAME=mario
MARIO_DB_PASSWORD=mario-demo
MARIO_DB_PUBLIC_HOST=${MARIO_DEMO_HOST:-127.0.0.1}
MARIO_DB_PUBLIC_PORT=${MARIO_DEMO_DB_PORT:-13306}
MARIO_DB_DATA_DIR=$state/mysql
MARIO_BACKUPS_PATH=$state/backups
MARIO_UPDATE_SUDO=false
MARIO_DOMAINS_SUDO=false
MARIO_FIREWALL_SUDO=false
MARIO_TUNE_SUDO=false
MARIO_WORKERS_SUDO=false
MARIO_CLI_BINARY=$root/demo/mario
MARIO_TUNE_STATE=$state/server/tune.json
MARIO_UPDATE_STATE=$state/server/update.json
MARIO_FIREWALL_STATE=$state/server/firewall.json
MARIO_DOMAINS_STATE=$state/server/domains.json
ENV
new=0; [ -f "$state/panel.sqlite" ] || { new=1; touch "$state/panel.sqlite"; }
if [ "${MARIO_DEMO_FRESH:-0}" = 1 ]; then new=1; php artisan migrate:fresh --force --quiet; else php artisan migrate --force --quiet; fi
if [ "$new" = 1 ]; then echo "Filling it, about a minute…"; php "$root/demo/seed.php"; fi

echo "Workers…"
for worker in copies-1:copies copies-2:copies monitor:monitor; do
  sed -e '/^;/d' -e '/^environment=/d' -e 's/^user=.*/user=root/' -e "s#@NAME@#mario-${worker%%:*}#g" -e "s#@QUEUE@#${worker##*:}#g" -e "s#@PANEL@#$root/panel#g" "$root/config/supervisor.conf"
done >/etc/supervisor/conf.d/mario.conf
supervisord -c /etc/supervisor/supervisord.conf

php artisan schedule:work >"$state/logs/schedule.log" 2>&1 &
echo "Open http://127.0.0.1:$port — demo@mario.test / mario-demo"
# In a file and not with -d: the server that `artisan serve` starts does not get its options. An upload comes in pieces of 16 MB.
mkdir -p "$state/php"
printf 'upload_max_filesize = 64M\npost_max_size = 80M\n' >"$state/php/uploads.ini"
PHP_INI_SCAN_DIR=":$state/php" PHP_CLI_SERVER_WORKERS=6 exec php artisan serve --host=0.0.0.0 --port="$port" --no-reload >"$state/logs/panel.log" 2>&1

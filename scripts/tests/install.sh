#!/usr/bin/env bash
#
# Installs Mario on a server of its own (a container with systemd), uses it from outside, updates it
# and MariaDB, and moves it to other domains. Needs Docker, and takes about three minutes.
#
#   scripts/tests/install.sh [--keep|--again]
#
#   --keep    leaves the server there afterwards: docker exec -it mario-test bash
#   --again   goes on with the one that was kept, without installing: to work on this script
#
# Behind a proxy: MARIO_TEST_PROXY=http://address:port, reachable from a container, and
# MARIO_TEST_IMAGE for an image that trusts it.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../.."

NAME=mario-test
MODE=${1:-}
IMAGE=${MARIO_TEST_IMAGE:-mario-test-server}
PROXY=${MARIO_TEST_PROXY:-}
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"; [ -n "$MODE" ] || docker rm -f "$NAME" >/dev/null 2>&1 || true' EXIT

step() { printf '\n\033[1m%s\033[0m\n' "$*"; }
on() { docker exec -i "$NAME" "$@"; }
pass() { echo "  ok: $*"; }
fail() { echo "  FAILED: $*" >&2; on tail -n 40 /var/log/mario-update.log 2>/dev/null >&2 || true; exit 1; }
is() { if [ "$1" = "$2" ]; then pass "$3"; else fail "$3: \"$1\" instead of \"$2\""; fi; }
# wait_for SECONDS JQ_FILTER FILE — until the state of a tool is not "running" any more
wait_for() { on bash -c "for _ in \$(seq $1); do sleep 1; [ \"\$(jq -r '$2' $3)\" = running ] || break; done; jq -r '$2' $3"; }
# workers NUMBER — how many run, once they are that many or after a while
workers() { on bash -c "for _ in \$(seq 20); do n=\$(supervisorctl status | grep -c '^mario-.* RUNNING' || true); [ \"\$n\" != $1 ] || break; sleep 1; done; echo \"\$n\""; }
# copy — ask for a copy of the database, and say how it went
copy() {
    local task status=''; task=$(api /databases/shop/backups -X POST | jq -r '.task.id // empty')
    [ -n "$task" ] || { echo "not asked for"; return; }
    for _ in $(seq 40); do status=$(api "/tasks/$task" | jq -r .data.status); case "$status" in pending|running) sleep 1 ;; *) break ;; esac; done
    echo "$status"
}

# The project as it is on this disk, committed as the next release ($VERSION) in a repository of its own.
release() {
    if [ ! -d "$WORK/tree/.git" ]; then
        if [ "$MODE" = --again ]; then docker cp -q "$NAME:/srv/mario.git" "$WORK/last.git"; git -c safe.directory='*' clone -q "$WORK/last.git" "$WORK/tree"; else git init -q -b main "$WORK/tree"; fi
    fi
    VERSION=1.0.$(git -C "$WORK/tree" tag -l | grep -c . || true)
    git ls-files -co --exclude-standard -z | while IFS= read -r -d '' file; do if [ -f "$file" ]; then printf '%s\0' "$file"; fi; done | tar --null -T - -cf - | tar -C "$WORK/tree" -xf -
    echo "$VERSION" > "$WORK/tree/VERSION"
    git -C "$WORK/tree" add -A
    git -C "$WORK/tree" -c user.name=test -c user.email=test@example.com commit -qm "$VERSION"
    git -C "$WORK/tree" tag "$VERSION"
    publish
}
publish() {
    rm -rf "$WORK/mario.git"; git clone -q --bare "$WORK/tree" "$WORK/mario.git"
    on rm -rf /srv/mario.git; docker cp -q "$WORK/mario.git" "$NAME:/srv/mario.git"; on chown -R root:root /srv/mario.git
}

step "A server"
if [ "$MODE" != --again ]; then
    [ -n "${MARIO_TEST_IMAGE:-}" ] || docker build -q -t "$IMAGE" scripts/tests/server >/dev/null
    docker rm -f "$NAME" >/dev/null 2>&1 || true
    docker run -d --name "$NAME" --hostname srv1 --privileged --cgroupns=private --tmpfs /run --tmpfs /run/lock "$IMAGE" >/dev/null
    for _ in $(seq 30); do case "$(on systemctl is-system-running 2>/dev/null || true)" in running|degraded) break ;; esac; sleep 1; done
fi
IP=$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' "$NAME")
GATEWAY=$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.Gateway}}{{end}}' "$NAME")
[ -z "$PROXY" ] || on systemctl set-environment "https_proxy=$PROXY"
if [ "$MODE" != --again ]; then release; fi
pass "$IP"

if [ "$MODE" != --again ]; then
step "The installer, as in curl … | bash"
docker exec -i -e https_proxy="$PROXY" -e MARIO_REPO=/srv/mario.git "$NAME" bash -s -- \
    --database db.example.com --panel panel.example.com --email admin@example.com --internal-tls --yes < scripts/autoinstall.sh | tee "$WORK/install.log"
grep -q "Mario is ready" "$WORK/install.log" || fail "the installer did not finish"
else
on bash -c 'echo "127.0.0.1 db.example.com panel.example.com" >> /etc/hosts; mario domains set --database db.example.com --panel panel.example.com' | tail -n1
fi
is "$(on systemctl --failed --no-legend --plain | awk '{print $1}' | paste -sd' ' -)" "" "every service runs"
is "$(on systemctl is-active mariadb caddy cron supervisor mario-tune.timer mario-firewall 2>/dev/null | sort -u | paste -sd' ' -)" active "MariaDB, Caddy, cron, Supervisor, the tuning and the firewall are on"
on sed -i "s#^MARIO_REPO=.*#MARIO_REPO=/srv/mario.git#" /etc/mario/update.env
on mario status

step "From outside"
on cat /etc/mysql/mario/ca.pem > "$WORK/ca.pem"
TOKEN=$(on mario token admin@example.com --name=test | grep -oE '[0-9]+\|[A-Za-z0-9]+' | head -n1)
api() { # api PATH [curl options]
    local path=$1; shift
    curl -s --noproxy '*' --cacert "$WORK/ca.pem" --resolve "panel.example.com:443:$IP" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' "https://panel.example.com/api$path" "$@"
}
is "$(curl -s --noproxy '*' --cacert "$WORK/ca.pem" --resolve "panel.example.com:443:$IP" -o /dev/null -w '%{http_code}' https://panel.example.com/login)" 200 "the panel answers, with a certificate that can be checked"
site() { curl -s --noproxy '*' --cacert "$WORK/ca.pem" --resolve "$1:443:$IP" "${@:3}" "https://$1$2"; } # site DOMAIN PATH [curl options]
[[ "$(site db.example.com /)" == *"This server speaks"* ]] && pass "the domain of the database says how to connect" || fail "the page of the database: $(site db.example.com / -i | head -n5)"
is "$(site db.example.com /index.php -w ' %{http_code}')" "This is a MariaDB server: connect with a MariaDB or MySQL client. 404" "and serves nothing else"
api /databases/shop -X DELETE >/dev/null; api /db-users/shop_app -X DELETE >/dev/null
is "$(api /databases -X POST --json '{"name":"shop","access":"none"}' | jq -r .data.name)" shop "a database"
PASSWORD=$(api /db-users -X POST --json '{"name":"shop_app","databases":{"shop":"write"}}' | jq -r .connection.password)
# The answer of MariaDB to this machine: its first packet says its version, a refusal says why.
knock() { timeout 4 bash -c "exec 3<>/dev/tcp/$IP/3306 && head -c 90 <&3" 2>/dev/null | tr -cd '[:print:]' || true; }
is "$(knock)" "" "nobody gets in before the database lists an address"
api /databases/shop/access -X PUT --json "{\"access\":\"list\",\"networks\":[\"$GATEWAY\"]}" >/dev/null
[[ "$(knock)" == *MariaDB* ]] && pass "the address in the list gets in" || fail "the address in the list does not get in: $(knock)"
api /databases/shop/access -X PUT --json '{"access":"list","networks":["203.0.113.9"]}' >/dev/null
is "$(knock)" "" "and not when the list changes"
on mario firewall off >/dev/null
[[ "$(knock)" == *"not allowed"* ]] && pass "without the firewall, MariaDB itself refuses it" || fail "without the firewall: $(knock)"
on mario firewall on >/dev/null
is "$(on mariadb --no-defaults --protocol=tcp -h 127.0.0.1 --skip-ssl -u shop_app "-p$PASSWORD" shop -N -e 'SELECT 1' 2>&1)" 1 "applications on the server itself always get in"

step "What takes time"
is "$(workers 3)" 3 "two workers for the copies and one for the monitor, kept running by Supervisor"
is "$(copy)" completed "one of them makes a copy"
on bash -c 'kill -9 $(supervisorctl pid mario-copies-1)'
is "$(workers 3)" 3 "a worker that dies is started again"
is "$(on systemctl is-enabled supervisor)" enabled "and they come back with the server"

step "A server that is there for MariaDB"
is "$(on mariadb -N -e 'SELECT @@tmpdir, @@max_tmp_total_space_usage < 1e12')" "/var/tmp	1" "temporary files go to the disk, and cannot fill it"
is "$(on bash -c 'cat /proc/$(supervisorctl pid mario-copies-1)/oom_score_adj; systemctl show supervisor -p OOMPolicy --value' | paste -sd' ' -)" "500 continue" "short of memory, a copy ends before MariaDB, and alone"
is "$(on jq -c '.restart_needed' /var/lib/mario-tune/state.json)" "[]" "nothing waits for a restart after the installer"
is "$(on bash -c 'grep -c "mariadb" /etc/apt/apt.conf.d/52mario /etc/needrestart/conf.d/mario.conf | cut -d: -f2 | paste -sd" " -')" "1 1" "Ubuntu's own updates leave MariaDB alone"

step "What the panel asks root for"
is "$(on bash -c 'cd / && echo "{\"memory\": 30, \"profile\": \"safe\"}" | sudo -u www-data sudo -n /usr/local/bin/mario tune configure >/dev/null 2>&1; mariadb -N -e "SELECT @@innodb_flush_log_at_trx_commit"')" 1 "MariaDB is set another way, without a restart"
on bash -c 'cd / && echo "{\"memory\": null, \"profile\": \"fast\"}" | sudo -u www-data sudo -n /usr/local/bin/mario tune configure >/dev/null 2>&1'
is "$(on bash -c 'cd / && sudo -u www-data sudo -n /usr/local/bin/mario tune set memory=5 2>&1 | grep -c "password is required\|not allowed"')" 1 "and nothing else"
on bash -c 'cd / && echo "{\"workers\": 3}" | sudo -u www-data sudo -n /usr/local/bin/mario workers configure' >/dev/null
is "$(workers 4)" 4 "one more task at the same time"
is "$(on bash -c 'cd / && sudo -u www-data sudo -n /usr/local/bin/mario workers set 8 2>&1 | grep -c "password is required\|not allowed"')" 1 "with that number, and no other command"

step "Mario updates itself"
release; GOOD=$VERSION
on bash -c 'cd / && sudo -u www-data sudo -n /usr/local/bin/mario update start' >/dev/null
is "$(wait_for 90 .status /var/lib/mario-update/state.json)" ok "$(on jq -r .message /var/lib/mario-update/state.json)"
is "$(on mario version)" "$GOOD" "the new build runs"
is "$(workers 4)" 4 "with as many workers as before"
is "$(copy)" completed "that make a copy with the new code"
# A build whose install steps fail
release
sed -i 's/^install_packages$/false/' "$WORK/tree/scripts/update.sh"
git -C "$WORK/tree" -c user.name=test -c user.email=test@example.com commit -qam broken && git -C "$WORK/tree" tag -f "$VERSION" >/dev/null
publish
on mario update apply >/dev/null 2>&1 || true
is "$(on bash -c 'jq -r .status /var/lib/mario-update/state.json; mario version' | paste -sd' ' -)" "failed $GOOD" "a build that does not install goes back to the one before"
is "$(curl -s --noproxy '*' --cacert "$WORK/ca.pem" --resolve "panel.example.com:443:$IP" -o /dev/null -w '%{http_code}' https://panel.example.com/up)" 200 "and the panel answers"
is "$(workers 4)" 4 "the workers are still there"
is "$(copy)" completed "and still make copies, on the database that was put back"

step "A library of MariaDB is updated"
mariadb_pid() { on systemctl show mariadb -p MainPID --value; }
BEFORE=$(mariadb_pid)
on mario update mariadb >/dev/null 2>&1
is "$(mariadb_pid)" "$BEFORE" "with nothing new, MariaDB is not restarted"
on bash -c 'lib=$(realpath $(grep -oE "/[^ ]*libssl[^ ]*" /proc/'"$BEFORE"'/maps | head -n1)); cp -p "$lib" "$lib.new"; mv "$lib.new" "$lib"'
on mario update mariadb >/dev/null 2>&1
[ "$(mariadb_pid)" != "$BEFORE" ] || fail "MariaDB still runs with the old library"
is "$(on bash -c 'grep -c "\.so.*(deleted)" /proc/$(systemctl show mariadb -p MainPID --value)/maps; systemctl is-active mariadb; curl -s -o /dev/null -w "%{http_code}" -k --noproxy "*" --resolve panel.example.com:443:127.0.0.1 https://panel.example.com/up' | paste -sd' ' -)" "0 active 200" "with a new one, it starts again with it"

step "MariaDB is updated"
OLD=$(on bash -c "apt-cache madison mariadb-server | awk '{print \$3}' | sort -V | uniq | head -n1")
if [ "$OLD" != "$(on dpkg-query -W -f '${Version}' mariadb-server)" ]; then
    on bash -c "P=\$(dpkg-query -W -f '\${db:Status-Abbrev} \${Package}\n' 'mariadb-*' 'libmariadb*' | awk '\$1 ~ /^ii/ {print \$2 \"=$OLD\"}'); DEBIAN_FRONTEND=noninteractive apt-get install -y -q --allow-downgrades -o Dpkg::Options::=--force-confold \$P" >/dev/null 2>&1
    on bash -c 'cd / && sudo -u www-data sudo -n /usr/local/bin/mario update mariadb-start' >/dev/null
    is "$(wait_for 180 .system.status /var/lib/mario-update/state.json)" ok "$(on jq -r .system.message /var/lib/mario-update/state.json)"
    [ "$(on dpkg-query -W -f '${Version}' mariadb-server)" != "$OLD" ] || fail "MariaDB is still $OLD"
    is "$(on mariadb -N -e 'SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = "shop"')" 1 "with its databases"
else
    echo "  Ubuntu has only one version: nothing to update"
fi

step "Other domains"
on bash -c 'echo "127.0.0.1 db.example.org panel.example.org" >> /etc/hosts; mario domains set --database db.example.org --panel panel.example.org' | tail -n1
is "$(on jq -r '[.status, .certificate.names[0]] | join(" ")' /var/lib/mario-domains/state.json)" "ok db.example.org" "with the new certificate"
[[ "$(site db.example.org /)" == *"This server speaks"* ]] && pass "and the page of the database" || fail "the page of the database is not on its new domain"
is "$(on systemctl --failed --no-legend --plain | awk '{print $1}' | paste -sd' ' -)" "" "every service still runs"

step "Everything works."

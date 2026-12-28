#!/usr/bin/env bash
# Inside the container of scripts/tests/panel.sh: a MariaDB to fill and empty, an S3, and the checks.
set -euo pipefail
cd /mario/panel

install -d -o mysql -g mysql /run/mysqld /tmp/data
mariadb-install-db --user=mysql --datadir=/tmp/data --skip-test-db >/dev/null
mariadbd --no-defaults --user=mysql --datadir=/tmp/data --socket=/run/mysqld/mysqld.sock --port=3306 --bind-address=127.0.0.1 \
    --skip-name-resolve --userstat=1 --log-bin-trust-function-creators=1 --event-scheduler=ON >/tmp/mariadbd.log 2>&1 &
/opt/tools/bin/moto_server -H 127.0.0.1 -p 5000 >/tmp/s3.log 2>&1 &
for _ in $(seq 60); do mariadb-admin --no-defaults ping >/dev/null 2>&1 && break; sleep 0.5; done
mariadb --no-defaults -e "CREATE USER 'mario'@'localhost' IDENTIFIED BY 'test'; GRANT ALL PRIVILEGES ON *.* TO 'mario'@'localhost' WITH GRANT OPTION"
for _ in $(seq 60); do curl --silent --output /dev/null http://127.0.0.1:5000/ && break; sleep 0.5; done
curl --silent --fail --output /dev/null --request PUT http://127.0.0.1:5000/mario-copies

export MARIO_TEST_DB_SOCKET=/run/mysqld/mysqld.sock MARIO_TEST_DB_USERNAME=mario MARIO_TEST_DB_PASSWORD=test MARIO_TEST_DB_REQUIRED=1
export MARIO_TEST_S3_ENDPOINT=http://127.0.0.1:5000

# The checkout may belong to somebody else.
git config --global --add safe.directory /mario
[ -f vendor/autoload.php ] || composer install --no-interaction --no-progress --prefer-dist
if [ $# -gt 0 ]; then exec vendor/bin/phpunit "$@"; fi

# What needs no MariaDB runs next to what does: the tests that do share the server, one after another.
needs=$(grep -ln UsesMariaDb tests/Feature/*.php | sed 's#.*/##; s#\.php##' | paste -sd'|')
others=$(find tests/Feature -maxdepth 1 -name '*Test.php' | sed 's#.*/##; s#\.php##' | grep -Evx "$needs" | sort | paste -sd'|')
declare -A job
start() { local name=$1; shift; "$@" >"/tmp/$name.log" 2>&1 & job[$name]=$!; }
start style vendor/bin/pint --test
start openapi /opt/tools/bin/openapi-spec-validator resources/openapi/openapi.yaml
start unit vendor/bin/phpunit --no-progress --testsuite Unit
start panel vendor/bin/phpunit --no-progress --filter "($others)::"
start mariadb vendor/bin/phpunit --no-progress --filter "($needs)::"
failed=0
for name in style openapi unit panel mariadb; do
    if wait "${job[$name]}"; then echo "== $name: ok"; else echo "== $name: FAILED"; failed=1; fi
    grep -av "^$" "/tmp/$name.log" | tail -n "$([ "$failed" = 1 ] && echo 200 || echo 2)"
done
exit "$failed"

#!/usr/bin/env bash
# The local demo: builds the image, starts it, waits until it answers. Needs Docker only.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

port="${MARIO_DEMO_PORT:-8098}"
db_port="${MARIO_DEMO_DB_PORT:-13306}"

docker build --quiet --file demo/Dockerfile --tag mario-demo . >/dev/null
docker rm --force mario-demo >/dev/null 2>&1 || true
docker run --detach --name mario-demo \
  --publish "127.0.0.1:$port:8098" --publish "127.0.0.1:$db_port:3306" \
  --env MARIO_DEMO_DB_PORT="$db_port" --volume mario-demo:/state mario-demo >/dev/null

echo "Starting; the first time takes a couple of minutes…"
for _ in $(seq 300); do
  if curl --silent --fail --output /dev/null "http://127.0.0.1:$port/up"; then
    echo "Panel:   http://127.0.0.1:$port  (demo@mario.test / mario-demo)"
    echo "MariaDB: 127.0.0.1:$db_port"
    exit 0
  fi
  [ -n "$(docker ps --quiet --filter name=mario-demo)" ] || break
  sleep 1
done
docker logs mario-demo >&2
echo "The demo did not start." >&2
exit 1

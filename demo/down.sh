#!/usr/bin/env bash
# Stop the demo. --wipe deletes its data too: the next up.sh starts from scratch.
set -euo pipefail
docker rm --force mario-demo >/dev/null 2>&1 || true
if [ "${1:-}" = "--wipe" ]; then
  docker volume rm --force mario-demo >/dev/null
  docker image rm --force mario-demo >/dev/null 2>&1 || true
fi
echo "Stopped."

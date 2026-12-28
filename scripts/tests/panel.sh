#!/usr/bin/env bash
#
# The tests of the panel, in a container with the PHP, the MariaDB and the rclone of a server of Mario.
# Needs Docker, and takes about two minutes after the first time.
#
#   scripts/tests/panel.sh                          the style, the OpenAPI file and every test
#   scripts/tests/panel.sh --filter CopiesTest      what PHPUnit takes: only those
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../.."

docker build --quiet --tag mario-test-panel scripts/tests/panel >/dev/null
exec docker run --rm --init --volume "$PWD:/mario" mario-test-panel "$@"

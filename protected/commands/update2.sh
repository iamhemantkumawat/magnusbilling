#!/bin/bash

set -euo pipefail

SCRIPT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
export CYBERX_UPDATE_LOCK_HELD=1

exec "$SCRIPT_DIR/cyberx-update.sh" "$@"

#!/bin/bash

set -euo pipefail

SCRIPT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
export CYBERX_UPDATE_LOCK_HELD=1
export CYBERX_RELEASE_BASE_URL="${CYBERX_RELEASE_BASE_URL:-https://cyberxcalls.com/updater}"
export CYBERX_PACKAGE_NAME="${CYBERX_PACKAGE_NAME:-MagnusBilling-custom-current.tar.gz}"
export CYBERX_CHECKSUM_NAME="${CYBERX_CHECKSUM_NAME:-MagnusBilling-custom-current.tar.gz.sha256}"
export CYBERX_MANIFEST_NAME="${CYBERX_MANIFEST_NAME:-MagnusBilling-custom-current.json}"
export CYBERX_RELEASE_QUERY="${CYBERX_RELEASE_QUERY:-v=$(date -u +%Y%m%d%H%M%S)}"

exec "$SCRIPT_DIR/cyberx-update.sh" "$@"

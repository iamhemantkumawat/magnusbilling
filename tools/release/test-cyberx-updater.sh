#!/bin/bash

set -euo pipefail

ROOT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
TEST_DIR=$(mktemp -d "${TMPDIR:-/tmp}/cyberx-updater-test.XXXXXXXX")
trap 'rm -rf -- "$TEST_DIR"' EXIT

PACKAGE_NAME="MagnusBilling8-CyberX-current.tar.gz"
mkdir -p "$TEST_DIR/package/protected/commands" "$TEST_DIR/release"
touch "$TEST_DIR/package/index.php" "$TEST_DIR/package/cron.php"
touch "$TEST_DIR/package/protected/commands/updateCommand.sh"
cat > "$TEST_DIR/package/CYBERX_RELEASE" <<'EOF'
{"version":"test-1","commit":"0123456789abcdef"}
EOF

tar -czf "$TEST_DIR/release/$PACKAGE_NAME" -C "$TEST_DIR/package" .
sha=$(sha256sum "$TEST_DIR/release/$PACKAGE_NAME" | awk '{print $1}')
printf '%s  %s\n' "$sha" "$PACKAGE_NAME" > "$TEST_DIR/release/$PACKAGE_NAME.sha256"
printf '{"version":"test-1","commit":"0123456789abcdef","sha256":"%s"}\n' "$sha" \
    > "$TEST_DIR/release/MagnusBilling8-CyberX-current.json"

output=$(CYBERX_RELEASE_BASE_URL="file://$TEST_DIR/release" \
    bash "$ROOT_DIR/protected/commands/cyberx-update.sh" --check)
grep -q 'Check completed; no files were changed.' <<< "$output"

printf 'corruption' >> "$TEST_DIR/release/$PACKAGE_NAME"
if CYBERX_RELEASE_BASE_URL="file://$TEST_DIR/release" \
    bash "$ROOT_DIR/protected/commands/cyberx-update.sh" --check >/dev/null 2>&1; then
    echo "ERROR: corrupted package unexpectedly passed verification." >&2
    exit 1
fi

echo "CyberX updater verification tests passed."

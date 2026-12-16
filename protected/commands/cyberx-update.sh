#!/bin/bash

set -euo pipefail

MBILLING_DIR="${MBILLING_DIR:-/var/www/html/mbilling}"
RELEASE_REPO="${CYBERX_RELEASE_REPO:-iamhemantkumawat/magnusbilling}"
PACKAGE_NAME="MagnusBilling8-CyberX-current.tar.gz"
PACKAGE_NAME="${CYBERX_PACKAGE_NAME:-$PACKAGE_NAME}"
CHECKSUM_NAME="${CYBERX_CHECKSUM_NAME:-${PACKAGE_NAME}.sha256}"
MANIFEST_NAME="${CYBERX_MANIFEST_NAME:-MagnusBilling8-CyberX-current.json}"
RELEASE_QUERY="${CYBERX_RELEASE_QUERY:-}"
LOCK_FILE="${CYBERX_UPDATE_LOCK_FILE:-/run/lock/magnusbilling-update.lock}"
STATE_DIR="${CYBERX_UPDATE_STATE_DIR:-/var/lib/magnusbilling}"
MODE="install"
RELEASE_TAG="${CYBERX_RELEASE_TAG:-}"
FORCE=0

usage() {
    cat <<'EOF'
Usage: cyberx-update.sh [--check] [--tag TAG] [--force]

  --check    Download and verify the release without installing it.
  --tag TAG  Use a specific release, including a prerelease used for testing.
  --force    Reinstall even when the same commit is already installed.

Environment overrides:
  CYBERX_RELEASE_REPO       GitHub owner/repository.
  CYBERX_RELEASE_BASE_URL   Complete release asset base URL (mainly for tests).
  CYBERX_UPDATE_BACKUP=1    Save a code-only snapshot before installation.
EOF
}

while (($#)); do
    case "$1" in
        --check)
            MODE="check"
            ;;
        --tag)
            shift
            [[ $# -gt 0 ]] || { echo "ERROR: --tag requires a value." >&2; exit 2; }
            RELEASE_TAG="$1"
            ;;
        --force)
            FORCE=1
            ;;
        --help|-h)
            usage
            exit 0
            ;;
        *)
            echo "ERROR: unknown option: $1" >&2
            usage >&2
            exit 2
            ;;
    esac
    shift
done

if [[ -n "$RELEASE_TAG" && ! "$RELEASE_TAG" =~ ^[A-Za-z0-9._-]+$ ]]; then
    echo "ERROR: invalid release tag." >&2
    exit 2
fi

for command_name in curl tar sha256sum awk sed grep mktemp; do
    command -v "$command_name" >/dev/null || {
        echo "ERROR: required command not found: $command_name" >&2
        exit 1
    }
done

if [[ "$MODE" == "install" && "${CYBERX_UPDATE_LOCK_HELD:-0}" != "1" ]]; then
    command -v flock >/dev/null || { echo "ERROR: flock is required." >&2; exit 1; }
    mkdir -p "$(dirname "$LOCK_FILE")"
    exec 9>"$LOCK_FILE"
    flock -n 9 || {
        echo "ERROR: another MagnusBilling update is already running." >&2
        exit 1
    }
fi

if [[ -n "${CYBERX_RELEASE_BASE_URL:-}" ]]; then
    RELEASE_BASE_URL="${CYBERX_RELEASE_BASE_URL%/}"
elif [[ -n "$RELEASE_TAG" ]]; then
    RELEASE_BASE_URL="https://github.com/${RELEASE_REPO}/releases/download/${RELEASE_TAG}"
else
    RELEASE_BASE_URL="https://github.com/${RELEASE_REPO}/releases/latest/download"
fi

work_dir=$(mktemp -d "${TMPDIR:-/tmp}/cyberx-update.XXXXXXXX")
trap 'rm -rf -- "$work_dir"' EXIT

download() {
    local asset="$1"
    local url="$RELEASE_BASE_URL/$asset"
    if [[ -n "$RELEASE_QUERY" ]]; then
        url="$url?$RELEASE_QUERY"
    fi
    echo "Downloading ${asset}..."
    curl \
        --fail \
        --location \
        --proto '=https,file' \
        --retry 3 \
        --retry-delay 2 \
        --silent \
        --show-error \
        --output "$work_dir/$asset" \
        "$url"
}

download "$PACKAGE_NAME"
download "$CHECKSUM_NAME"
download "$MANIFEST_NAME"

expected_sha=$(awk -v package="$PACKAGE_NAME" '
    $2 == package || $2 == "*" package { print $1; exit }
' "$work_dir/$CHECKSUM_NAME")

if [[ ! "$expected_sha" =~ ^[0-9a-fA-F]{64}$ ]]; then
    echo "ERROR: release checksum file is invalid." >&2
    exit 1
fi

actual_sha=$(sha256sum "$work_dir/$PACKAGE_NAME" | awk '{print $1}')
if [[ "$actual_sha" != "$expected_sha" ]]; then
    echo "ERROR: package checksum verification failed." >&2
    exit 1
fi

manifest_sha=$(sed -n 's/.*"sha256"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' \
    "$work_dir/$MANIFEST_NAME" | head -1)
if [[ "$manifest_sha" != "$actual_sha" ]]; then
    echo "ERROR: release manifest checksum does not match the package." >&2
    exit 1
fi

tar -tzf "$work_dir/$PACKAGE_NAME" > "$work_dir/package-files.txt"
sed 's#^\./##' "$work_dir/package-files.txt" > "$work_dir/package-files-normalized.txt"
if grep -Eq '(^/|(^|/)\.\.(/|$))' "$work_dir/package-files-normalized.txt"; then
    echo "ERROR: package contains an unsafe path." >&2
    exit 1
fi

for required_file in index.php cron.php protected/commands/updateCommand.sh CYBERX_RELEASE; do
    if ! grep -Fxq "$required_file" "$work_dir/package-files-normalized.txt"; then
        echo "ERROR: package is missing $required_file." >&2
        exit 1
    fi
done

mkdir -p "$work_dir/package"
tar -xzf "$work_dir/$PACKAGE_NAME" -C "$work_dir/package" --no-same-owner

release_version=$(sed -n 's/.*"version"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' \
    "$work_dir/package/CYBERX_RELEASE" | head -1)
release_commit=$(sed -n 's/.*"commit"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' \
    "$work_dir/package/CYBERX_RELEASE" | head -1)

[[ -n "$release_version" && -n "$release_commit" ]] || {
    echo "ERROR: package release metadata is incomplete." >&2
    exit 1
}

echo "Verified CyberX MagnusBilling release $release_version ($release_commit)."

for field in commit version; do
    manifest_value=$(sed -n 's/.*"'"$field"'"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' "$work_dir/$MANIFEST_NAME" | head -1)
    expected="release_$field"
    [[ "$manifest_value" == "${!expected}" ]] || { echo "Release $field mismatch" >&2; exit 1; }
done

if [[ "$MODE" == "check" ]]; then
    echo "Check completed; no files were changed."
    exit 0
fi

[[ $EUID -eq 0 ]] || {
    echo "ERROR: installation must run as root." >&2
    exit 1
}
runtime="$work_dir/package/protected/commands/cyberx-runtime.sh"
test -s "$runtime" || { echo 'Missing custom runtime in package' >&2; exit 1; }
bash "$runtime" dependencies
command -v rsync >/dev/null || { echo "ERROR: rsync is required." >&2; exit 1; }
command -v php >/dev/null || { echo "ERROR: php is required." >&2; exit 1; }
[[ -d "$MBILLING_DIR/protected/commands" ]] || {
    echo "ERROR: MagnusBilling installation was not found at $MBILLING_DIR." >&2
    exit 1
}

if [[ -f "$STATE_DIR/cyberx-release.json" && $FORCE -eq 0 ]] && \
   grep -Fq "\"commit\": \"$release_commit\"" "$STATE_DIR/cyberx-release.json"; then
    echo "Release $release_version is already installed."
    exit 0
fi

if [[ "${CYBERX_UPDATE_BACKUP:-0}" == "1" ]]; then
    backup_dir="${CYBERX_UPDATE_BACKUP_DIR:-/var/backups/magnusbilling}"
    mkdir -p "$backup_dir"
    backup_file="$backup_dir/cyberx-code-$(date -u +%Y%m%dT%H%M%SZ).tar.gz"
    echo "Saving code snapshot to $backup_file..."
    tar \
        --exclude='./assets' \
        --exclude='./tmp' \
        --exclude='./protected/runtime' \
        --exclude='./resources/reports' \
        -czf "$backup_file" \
        -C "$MBILLING_DIR" .
fi

echo "Installing release into $MBILLING_DIR..."
rsync -a --exclude=/script/ --exclude=/protected/runtime/ --exclude=/assets/ --exclude=/resources/reports/ "$work_dir/package/" "$MBILLING_DIR/"
chmod 0755 \
    "$MBILLING_DIR/protected/commands/cyberx-update.sh" \
    "$MBILLING_DIR/protected/commands/update2.sh" \
    "$MBILLING_DIR/protected/commands/updateCommand.sh"

bash "$MBILLING_DIR/protected/commands/updateCommand.sh"

php -l "$MBILLING_DIR/index.php" >/dev/null
php -l "$MBILLING_DIR/cron.php" >/dev/null
php -l "$MBILLING_DIR/protected/commands/UpdateMysqlCommand.php" >/dev/null

mkdir -p "$STATE_DIR"
install -m 0644 "$work_dir/$MANIFEST_NAME" "$STATE_DIR/cyberx-release.json"

echo "CyberX MagnusBilling $release_version installed successfully."

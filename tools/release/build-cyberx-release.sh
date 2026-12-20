#!/bin/bash

set -euo pipefail

ROOT_DIR=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
BUILD_ROOT="${CYBERX_BUILD_ROOT:-$ROOT_DIR/build/production/MBilling}"
DIST_DIR="${CYBERX_DIST_DIR:-$ROOT_DIR/dist}"
STAGE_DIR="$DIST_DIR/stage"
PACKAGE_NAME="MagnusBilling8-CyberX-current.tar.gz"
VERSION="${CYBERX_RELEASE_VERSION:-dev}"
RELEASE_TAG="${CYBERX_RELEASE_TAG:-unreleased}"
COMMIT="${CYBERX_RELEASE_COMMIT:-$(git -C "$ROOT_DIR" rev-parse HEAD)}"
BUILT_AT="${CYBERX_RELEASE_BUILT_AT:-$(date -u +%Y-%m-%dT%H:%M:%SZ)}"
SOURCE_DATE_EPOCH="${SOURCE_DATE_EPOCH:-$(git -C "$ROOT_DIR" log -1 --format=%ct)}"

case "$DIST_DIR" in
    ""|/|"$ROOT_DIR")
        echo "ERROR: unsafe release output directory: $DIST_DIR" >&2
        exit 1
        ;;
esac

for command_name in rsync tar gzip sha256sum; do
    command -v "$command_name" >/dev/null || {
        echo "ERROR: required command not found: $command_name" >&2
        exit 1
    }
done

for profile in blue-triton blue-crisp blue-neptune crisp-touch; do
    [[ -s "$BUILD_ROOT/$profile/app.js" ]] || {
        echo "ERROR: compiled profile is missing: $profile/app.js" >&2
        exit 1
    }
done

rm -rf -- "$DIST_DIR"
mkdir -p "$STAGE_DIR"

rsync -a \
    --exclude='/.git/' \
    --exclude='/tests/' \
    --exclude='/tools/tests/' \
    --exclude='/protected/tests/' \
    --exclude='/.github/' \
    --exclude='/archive/' \
    --exclude='/build/' \
    --exclude='/dist/' \
    --exclude='/.sass-cache/' \
    --exclude='/protected/runtime/*' \
    --exclude='/assets/*' \
    --exclude='/sencha-error-*.log' \
    "$ROOT_DIR/" "$STAGE_DIR/"

rsync -a "$BUILD_ROOT/" "$STAGE_DIR/"

# Sencha Cmd may remove the source index during a production build. Restore the
# tracked entry point into the staged package when that happens.
for entry_point in index.html index.php; do
    if [[ ! -s "$STAGE_DIR/$entry_point" ]]; then
        git -C "$ROOT_DIR" show "HEAD:$entry_point" > "$STAGE_DIR/$entry_point"
    fi
done

# Color themes can retain an older Sencha manifest while sharing a rebuilt app.js.
# Version both the help dictionaries and the loader cache on every release.
[[ "$COMMIT" =~ ^[0-9a-fA-F]{7,64}$ ]] || exit 1
sed -i -e "/resources\/help\/help_/s/\.js\"/.js?v=$COMMIT\"/" \
    -e "s/Ext.manifest = theme;/Ext.manifest = theme; return function (manifest) { if (manifest.content \&\& manifest.content.loader) manifest.content.loader.cache = '$COMMIT'; };/" \
    "$STAGE_DIR/index.html"

for required_file in protected/commands/{cyberx-runtime,cyberx-update,update2,prepare-sip-files}.sh protected/components/{CampaignQueue,CampaignLive,PortalScope,WebphoneReadiness,SipConfigPublisher}.php protected/controllers/{Webphone,Campaign}Controller.php resources/webphone/{vendor,phone}.js resources/asterisk/{CampaignSpeech,MassiveCall}.php script/{asterisk-20.9.2.tar.gz,database.sql} index.html index.php blue-triton/app.js blue-crisp/app.js blue-neptune/app.js crisp-touch/app.js; do
    [[ -s "$STAGE_DIR/$required_file" ]] || {
        echo "ERROR: staged release is missing $required_file" >&2
        exit 1
    }
done

if [[ -f "$ROOT_DIR/app/model/CallSummaryDayPrefix.js" ]]; then
    for profile in blue-triton blue-crisp blue-neptune crisp-touch; do
        if grep -Fq 'webphone#manual' "$STAGE_DIR/$profile/app.js"; then
            echo "Unexpected sidebar Webphone shortcut in $profile" >&2
            exit 1
        fi
        for marker in MBilling.view.iaagent.{Module,Controller,List,Form,Lookup} MBilling.{model,store}.Iaagent campaignhistorymodule campaigndashboardmodule 'onWebphone' 'mbweb-' magnussentinelmodule callsummarydayprefixmodule callsummarymonthprefixmodule callsummaryperprefixmodule 'Endpoint Details' 'Simultaneous & CPS'; do
            grep -Fq "$marker" "$STAGE_DIR/$profile/app.js" || {
                echo "Missing $marker in $profile" >&2
                exit 1
            }
        done
        grep -q 'CallSummaryDayPrefix' "$STAGE_DIR/$profile/app.js" || {
            echo "ERROR: $profile was built without the prefix summary classes." >&2
            exit 1
        }
    done
fi

cat > "$STAGE_DIR/CYBERX_RELEASE" <<EOF
{
  "schema": 1,
  "product": "CyberX MagnusBilling",
  "version": "$VERSION",
  "tag": "$RELEASE_TAG",
  "commit": "$COMMIT",
  "built_at": "$BUILT_AT"
}
EOF

tar \
    --sort=name \
    --mtime="@$SOURCE_DATE_EPOCH" \
    --owner=0 \
    --group=0 \
    --numeric-owner \
    -C "$STAGE_DIR" \
    -cf - . | gzip -n > "$DIST_DIR/$PACKAGE_NAME"

package_sha=$(sha256sum "$DIST_DIR/$PACKAGE_NAME" | awk '{print $1}')
printf '%s  %s\n' "$package_sha" "$PACKAGE_NAME" > "$DIST_DIR/$PACKAGE_NAME.sha256"

cat > "$DIST_DIR/MagnusBilling8-CyberX-current.json" <<EOF
{
  "schema": 1,
  "product": "CyberX MagnusBilling",
  "version": "$VERSION",
  "tag": "$RELEASE_TAG",
  "commit": "$COMMIT",
  "built_at": "$BUILT_AT",
  "package": "$PACKAGE_NAME",
  "sha256": "$package_sha"
}
EOF

echo "Created $DIST_DIR/$PACKAGE_NAME"
echo "SHA256 $package_sha"

#!/usr/bin/env bash
# Build a zip + panel tarball to drop on a Raspberry Pi OS boot partition.
# Usage: ./scripts/pi_sd_pack.sh [output-dir]
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${1:-/tmp/yarbo-pi-sd-kit}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
BRANCH="$(git -C "$ROOT" rev-parse --abbrev-ref HEAD 2>/dev/null || echo main)"
SHA="$(git -C "$ROOT" rev-parse --short HEAD 2>/dev/null || echo unknown)"

rm -rf "$OUT"
mkdir -p "$OUT"

echo "==> Panel source tarball (no .git / vendor / data secrets)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
mkdir -p "$TMP/yarbo-control-panel"
# Prefer git archive, then overlay working-tree recovery scripts so an uncommitted
# kit still ships a complete panel tree.
if git -C "$ROOT" rev-parse --is-inside-work-tree >/dev/null 2>&1; then
  git -C "$ROOT" archive --format=tar HEAD | tar -x -C "$TMP/yarbo-control-panel"
else
  rsync -a --exclude .git --exclude vendor --exclude .venv --exclude data \
    --exclude node_modules --exclude '*.tgz' "$ROOT"/ "$TMP/yarbo-control-panel"/
fi
mkdir -p "$TMP/yarbo-control-panel/scripts" "$TMP/yarbo-control-panel/deploy/pi-sd"
cp -f "$ROOT/scripts/pi_sd_bootstrap.sh" "$ROOT/scripts/pi_sd_pack.sh" \
  "$ROOT/scripts/pi_sd_attach_boot.sh" "$TMP/yarbo-control-panel/scripts/" 2>/dev/null || true
cp -f "$ROOT/deploy/pi-sd/"* "$TMP/yarbo-control-panel/deploy/pi-sd/" 2>/dev/null || true
# Ensure bootstrap scripts are executable in the archive tree.
chmod +x "$TMP/yarbo-control-panel/scripts/"*.sh 2>/dev/null || true
chmod +x "$TMP/yarbo-control-panel/scripts/pi_sd_bootstrap.sh"
tar -C "$TMP" -czf "$OUT/yarbo-panel.tgz" yarbo-control-panel

echo "==> Boot-partition files"
cp "$ROOT/deploy/pi-sd/user-data" "$OUT/user-data"
cp "$ROOT/deploy/pi-sd/meta-data" "$OUT/meta-data"
cp "$ROOT/deploy/pi-sd/README.md" "$OUT/README.md"
cp "$ROOT/scripts/pi_sd_bootstrap.sh" "$OUT/yarbo-bootstrap.sh"
cp "$ROOT/scripts/pi_sd_attach_boot.sh" "$OUT/pi_sd_attach_boot.sh"
chmod +x "$OUT/yarbo-bootstrap.sh" "$OUT/pi_sd_attach_boot.sh"

cat >"$OUT/COPY-TO-BOOT.txt" <<EOF
Yarbo Pi SD kit — $STAMP ($BRANCH @ $SHA)

After Raspberry Pi Imager writes the OS (enable SSH + set a user):

Preferred (keeps Imager login):
  ./pi_sd_attach_boot.sh /Volumes/bootfs

Or copy onto the boot partition:
  - yarbo-bootstrap.sh
  - yarbo-panel.tgz
and ensure firstrun.sh calls yarbo-bootstrap.sh (attach script does this).

Then: eject → Pi + Ethernet + power → wait 10–25 min → http://192.168.20.253:8080
Log: ssh USER@IP → sudo tail -f /var/log/yarbo-sd-bootstrap.log

Full notes: README.md
EOF

echo "==> Zip"
(
  cd "$OUT"
  zip -q -r "yarbo-pi-sd-kit-${STAMP}.zip" \
    user-data meta-data yarbo-bootstrap.sh pi_sd_attach_boot.sh \
    yarbo-panel.tgz README.md COPY-TO-BOOT.txt
  ln -sf "yarbo-pi-sd-kit-${STAMP}.zip" yarbo-pi-sd-kit.zip
)

ls -lh "$OUT"
echo ""
echo "Kit ready: $OUT/yarbo-pi-sd-kit.zip"
echo "Copy contents of $OUT onto the Pi boot partition after flashing OS."

#!/usr/bin/env bash
# Copy the Yarbo recovery kit onto a Raspberry Pi OS boot partition AFTER Imager.
# Does not replace Imager's user/password cloud-init when firstrun.sh is present.
#
# Usage:
#   ./scripts/pi_sd_pack.sh
#   ./scripts/pi_sd_attach_boot.sh /Volumes/bootfs
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BOOT="${1:-}"
KIT="${YARBO_SD_KIT:-/tmp/yarbo-pi-sd-kit}"

if [[ -z "$BOOT" || ! -d "$BOOT" ]]; then
  echo "Usage: $0 /path/to/bootfs" >&2
  echo "Example (macOS after Imager): $0 /Volumes/bootfs" >&2
  exit 1
fi

if [[ ! -f "$KIT/yarbo-bootstrap.sh" || ! -f "$KIT/yarbo-panel.tgz" ]]; then
  echo "==> Kit missing — packing into $KIT"
  "$ROOT/scripts/pi_sd_pack.sh" "$KIT"
fi

cp -f "$KIT/yarbo-bootstrap.sh" "$BOOT/yarbo-bootstrap.sh"
cp -f "$KIT/yarbo-panel.tgz" "$BOOT/yarbo-panel.tgz"
chmod +x "$BOOT/yarbo-bootstrap.sh"
cp -f "$KIT/README.md" "$BOOT/YARBO-SD-README.md" 2>/dev/null || true
cp -f "$KIT/COPY-TO-BOOT.txt" "$BOOT/YARBO-COPY-TO-BOOT.txt" 2>/dev/null || true

HOOK='
# --- yarbo panel bootstrap (added by pi_sd_attach_boot.sh) ---
if [ -f /boot/firmware/yarbo-bootstrap.sh ]; then
  /bin/bash /boot/firmware/yarbo-bootstrap.sh || true
elif [ -f /boot/yarbo-bootstrap.sh ]; then
  /bin/bash /boot/yarbo-bootstrap.sh || true
fi
# --- end yarbo panel bootstrap ---
'

if [[ -f "$BOOT/firstrun.sh" ]]; then
  if grep -q 'yarbo-bootstrap.sh' "$BOOT/firstrun.sh"; then
    echo "==> firstrun.sh already calls yarbo-bootstrap.sh"
  else
    echo "==> Injecting bootstrap into existing firstrun.sh (keeps Imager user/SSH)"
    # Run before firstrun deletes itself / reboots.
    if grep -q 'rm -f /boot/firmware/firstrun.sh\|rm -f /boot/firstrun.sh' "$BOOT/firstrun.sh"; then
      # Insert immediately before the firstrun self-delete line.
      tmp="$(mktemp)"
      awk -v hook="$HOOK" '
        /rm -f \/boot\/firmware\/firstrun\.sh|rm -f \/boot\/firstrun\.sh/ && !done {
          print hook
          done=1
        }
        { print }
        END {
          if (!done) print hook
        }
      ' "$BOOT/firstrun.sh" >"$tmp"
      mv "$tmp" "$BOOT/firstrun.sh"
      chmod +x "$BOOT/firstrun.sh"
    else
      printf '%s\n' "$HOOK" >>"$BOOT/firstrun.sh"
      chmod +x "$BOOT/firstrun.sh"
    fi
  fi
else
  echo "==> No firstrun.sh — writing cloud-init user-data/meta-data"
  echo "    (Flash with Imager user+SSH first if you need a login before bootstrap.)"
  cp -f "$KIT/user-data" "$BOOT/user-data"
  cp -f "$KIT/meta-data" "$BOOT/meta-data"
fi

echo ""
echo "Boot partition ready: $BOOT"
echo "  yarbo-bootstrap.sh"
echo "  yarbo-panel.tgz"
ls -lh "$BOOT/yarbo-bootstrap.sh" "$BOOT/yarbo-panel.tgz"
echo ""
echo "Eject the card, insert in the Pi, wait 10–25 minutes, open http://192.168.20.253:8080"

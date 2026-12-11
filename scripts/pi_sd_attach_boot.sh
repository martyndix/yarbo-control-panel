#!/usr/bin/env bash
# Copy the Yarbo recovery kit onto a Raspberry Pi OS boot partition AFTER Imager.
# Keeps Imager login / SSH / Wi-Fi:
#   - Prefer injecting into firstrun.sh when present
#   - Else wrap existing cloud-init user-data (Imager v2) as multipart + Yarbo runcmd
#   - Never overwrite Imager user-data / network-config with the kit-only templates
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

# Belt-and-suspenders on older images; harmless if SSH is already enabled via cloud-init.
if [[ ! -e "$BOOT/ssh" && ! -e "$BOOT/ssh.enable" ]]; then
  : >"$BOOT/ssh"
  echo "==> Wrote empty ssh flag on bootfs (enables sshd on first boot)"
fi

HOOK='
# --- yarbo panel bootstrap (added by pi_sd_attach_boot.sh) ---
if [ -f /boot/firmware/yarbo-bootstrap.sh ]; then
  /bin/bash /boot/firmware/yarbo-bootstrap.sh || true
elif [ -f /boot/yarbo-bootstrap.sh ]; then
  /bin/bash /boot/yarbo-bootstrap.sh || true
fi
# --- end yarbo panel bootstrap ---
'

YARBO_CLOUD_SNIPPET='#cloud-config
# Added by pi_sd_attach_boot.sh — runs panel install after Imager cloud-init.
runcmd:
  - [ bash, -c, "if [ -f /boot/firmware/yarbo-bootstrap.sh ]; then /bin/bash /boot/firmware/yarbo-bootstrap.sh; elif [ -f /boot/yarbo-bootstrap.sh ]; then /bin/bash /boot/yarbo-bootstrap.sh; fi" ]
'

# Merge Imager user-data with Yarbo runcmd without dropping users/SSH/Wi-Fi.
wrap_imager_user_data() {
  local src="$1"
  local dest="$2"
  local boundary="===============YarboPiSdKit=="
  local body
  body="$(cat "$src")"
  # Strip a leading #cloud-config line so the MIME part is clean; keep the rest.
  if [[ "$body" == \#cloud-config* ]]; then
    body="$(printf '%s\n' "$body" | sed '1{/^#cloud-config[[:space:]]*$/d;}')"
  fi
  {
    printf '%s\n' "Content-Type: multipart/mixed; boundary=\"$boundary\""
    printf '%s\n' "MIME-Version: 1.0"
    printf '\n'
    printf '%s\n' "--$boundary"
    printf '%s\n' "Content-Type: text/cloud-config"
    printf '%s\n' "Content-Disposition: attachment; filename=\"imager.yaml\""
    printf '\n'
    printf '%s\n' "#cloud-config"
    printf '%s\n' "$body"
    printf '\n'
    printf '%s\n' "--$boundary"
    printf '%s\n' "Content-Type: text/cloud-config"
    printf '%s\n' "Content-Disposition: attachment; filename=\"yarbo.yaml\""
    printf '\n'
    printf '%s\n' "$YARBO_CLOUD_SNIPPET"
    printf '\n'
    printf '%s\n' "--$boundary--"
  } >"$dest"
}

if [[ -f "$BOOT/firstrun.sh" ]]; then
  if grep -q 'yarbo-bootstrap.sh' "$BOOT/firstrun.sh"; then
    echo "==> firstrun.sh already calls yarbo-bootstrap.sh"
  else
    echo "==> Injecting bootstrap into existing firstrun.sh (keeps Imager user/SSH)"
    # Run before firstrun deletes itself / reboots.
    if grep -q 'rm -f /boot/firmware/firstrun.sh\|rm -f /boot/firstrun.sh' "$BOOT/firstrun.sh"; then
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
elif [[ -f "$BOOT/user-data" ]]; then
  if grep -q 'yarbo-bootstrap\|YarboPiSdKit\|yarbo panel bootstrap' "$BOOT/user-data"; then
    echo "==> user-data already hooks Yarbo bootstrap — leaving it alone"
  elif grep -q 'Raspberry Pi OS (Bookworm+) first-boot cloud-init for Yarbo' "$BOOT/user-data"; then
    echo "==> user-data is the kit-only template (no Imager user/SSH)."
    echo "    Re-flash with Imager (user + SSH + Wi-Fi), then re-run this script."
    echo "    Not overwriting again — bootstrap files are on bootfs."
  else
    echo "==> No firstrun.sh (Imager v2) — wrapping existing user-data (keeps login/SSH/Wi-Fi)"
    cp -f "$BOOT/user-data" "$BOOT/user-data.imager.bak"
    wrap_imager_user_data "$BOOT/user-data.imager.bak" "$BOOT/user-data"
    echo "    Backup: $BOOT/user-data.imager.bak"
  fi
  # Never replace Imager meta-data / network-config.
else
  echo "==> No firstrun.sh or user-data — writing kit cloud-init templates"
  echo "    Flash with Imager user+SSH+Wi-Fi first next time; this path has no login."
  cp -f "$KIT/user-data" "$BOOT/user-data"
  cp -f "$KIT/meta-data" "$BOOT/meta-data"
fi

echo ""
echo "Boot partition ready: $BOOT"
echo "  yarbo-bootstrap.sh"
echo "  yarbo-panel.tgz"
ls -lh "$BOOT/yarbo-bootstrap.sh" "$BOOT/yarbo-panel.tgz"
if [[ -f "$BOOT/network-config" ]]; then
  echo "  network-config present (Wi-Fi from Imager)"
fi
if [[ -f "$BOOT/user-data" ]]; then
  echo "  user-data: $(head -1 "$BOOT/user-data")"
fi
echo ""
echo "Eject the card, insert in the Pi, wait 10–25 minutes."
echo "Find the Pi IP in UniFi (Wi-Fi or Ethernet), then:  http://IP:8080"
echo "SSH: ssh USER@IP   →  sudo tail -f /var/log/yarbo-sd-bootstrap.log"

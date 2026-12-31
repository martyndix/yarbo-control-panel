#!/usr/bin/env bash
# Rescue Yarbo Control Panel files from an old Raspberry Pi SD card on a Mac.
#
# The panel lives on the Linux (ext4) root partition — not the small bootfs volume.
# macOS cannot read ext4 without a helper. This script:
#   1) finds an already-mounted panel tree, or
#   2) mounts the SD’s Linux partition with ext4fuse (offers to install via Homebrew),
#   3) copies config.php + data/ (and builds a yarbo-home-backup JSON).
#
# Usage:
#   ./scripts/pi_sd_rescue_mac.sh
#   ./scripts/pi_sd_rescue_mac.sh /path/to/already/mounted/root
#   ./scripts/pi_sd_rescue_mac.sh --wait          # poll for the card for ~3 minutes
#   ./scripts/pi_sd_rescue_mac.sh --out ~/Desktop/yarbo-from-sd
#   YARBO_SD_RESCUE_OUT=~/Desktop/foo ./scripts/pi_sd_rescue_mac.sh
#
# Output (default): ~/Desktop/yarbo-sd-rescue-YYYYMMDD-HHMMSS/
#   config.php
#   data/…
#   yarbo-home-backup.json   ← Home ⚙️ → Restore (or Restore stable IDs only)
#   NEXT-STEPS.txt
#   MANIFEST.txt
set -euo pipefail

WAIT=0
OUT="${YARBO_SD_RESCUE_OUT:-}"
SOURCE_HINT=""
MOUNT_TMP=""
MOUNTED_BY_US=0

usage() {
  sed -n '2,22p' "$0" | sed 's/^# \{0,1\}//'
  exit "${1:-0}"
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    -h|--help) usage 0 ;;
    --wait) WAIT=1; shift ;;
    --out) OUT="${2:-}"; shift 2 ;;
    --out=*) OUT="${1#*=}"; shift ;;
    -*)
      echo "Unknown option: $1" >&2
      usage 1
      ;;
    *)
      SOURCE_HINT="$1"
      shift
      ;;
  esac
done

log() { printf '%s\n' "$*"; }
warn() { printf 'WARNING: %s\n' "$*" >&2; }
die() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }

have() { command -v "$1" >/dev/null 2>&1; }

stamp="$(date +%Y%m%d-%H%M%S)"
if [[ -z "$OUT" ]]; then
  OUT="${HOME}/Desktop/yarbo-sd-rescue-${stamp}"
fi
OUT="$(cd "$(dirname "$OUT")" 2>/dev/null && pwd)/$(basename "$OUT")" 2>/dev/null || OUT="$OUT"

looks_like_panel() {
  local root="$1"
  [[ -d "$root" ]] || return 1
  [[ -f "$root/config.php" ]] || return 1
  [[ -d "$root/data" ]] || return 1
  # Prefer a real panel: home.json and/or matter-server and/or public/index.php
  if [[ -f "$root/data/home.json" || -d "$root/data/matter-server" || -f "$root/public/index.php" ]]; then
    return 0
  fi
  return 1
}

# Search common panel install locations under a Linux root mount.
find_panel_under() {
  local base="$1"
  local cand
  local -a tries=(
    "$base/home/yarbo/yarbo"
    "$base/home/pi/yarbo"
    "$base/home/martyn/yarbo"
    "$base/home/admin/yarbo"
    "$base/opt/yarbo"
    "$base/var/www/yarbo"
    "$base/yarbo"
  )
  for cand in "${tries[@]}"; do
    if looks_like_panel "$cand"; then
      printf '%s\n' "$cand"
      return 0
    fi
  done
  # Any /home/*/yarbo
  if [[ -d "$base/home" ]]; then
    while IFS= read -r -d '' cand; do
      if looks_like_panel "$cand"; then
        printf '%s\n' "$cand"
        return 0
      fi
    done < <(find "$base/home" -maxdepth 3 -type d -name yarbo -print0 2>/dev/null || true)
  fi
  # Fallback: any config.php + data/ within depth 5
  while IFS= read -r -d '' cand; do
    local root
    root="$(dirname "$cand")"
    if looks_like_panel "$root"; then
      printf '%s\n' "$root"
      return 0
    fi
  done < <(find "$base" -maxdepth 5 -type f -name config.php -print0 2>/dev/null || true)
  return 1
}

# Scan /Volumes and optional hint for an already-readable panel.
scan_mounted_panels() {
  local vol panel
  if [[ -n "$SOURCE_HINT" ]]; then
    if looks_like_panel "$SOURCE_HINT"; then
      printf '%s\n' "$SOURCE_HINT"
      return 0
    fi
    if panel="$(find_panel_under "$SOURCE_HINT")"; then
      printf '%s\n' "$panel"
      return 0
    fi
  fi
  for vol in /Volumes/*; do
    [[ -d "$vol" ]] || continue
    # Skip the tiny FAT boot partition when it has no Linux home.
    if looks_like_panel "$vol"; then
      printf '%s\n' "$vol"
      return 0
    fi
    if panel="$(find_panel_under "$vol")"; then
      printf '%s\n' "$panel"
      return 0
    fi
  done
  return 1
}

list_external_linux_parts() {
  # diskXsY lines that look like Linux filesystem partitions on external disks.
  diskutil list external physical 2>/dev/null | awk '
    /^\/dev\/disk[0-9]+/ { disk=$1; next }
    /Linux|linux|ext4|Microsoft Basic|FFFF|disk[0-9]+s[0-9]+/ {
      for (i = 1; i <= NF; i++) {
        if ($i ~ /^disk[0-9]+s[0-9]+$/) print "/dev/" $i
      }
    }
  ' | sort -u
}

ensure_ext4_tools() {
  if have ext4fuse; then
    return 0
  fi
  log ""
  log "This Mac cannot read the Pi’s Linux (ext4) partition yet."
  log "Need: macFUSE + ext4fuse (read-only)."
  if ! have brew; then
    die "Install Homebrew from https://brew.sh then re-run, or mount the card elsewhere and pass the path."
  fi
  if [[ ! -t 0 ]]; then
    die "ext4fuse missing. Run interactively, or: brew install --cask macfuse && brew install ext4fuse"
  fi
  printf 'Install macFUSE + ext4fuse with Homebrew now? [y/N] '
  read -r ans || true
  case "$ans" in
    y|Y|yes|YES)
      brew install --cask macfuse || warn "macFUSE install reported an error — approve the system extension in System Settings → Privacy & Security if prompted, then re-run."
      brew install ext4fuse || die "Could not install ext4fuse"
      if ! have ext4fuse; then
        die "ext4fuse still not on PATH. Open a new Terminal tab after approving macFUSE, then re-run."
      fi
      ;;
    *)
      die "Aborted. Install with: brew install --cask macfuse && brew install ext4fuse"
      ;;
  esac
}

try_mount_linux_partition() {
  local part="$1"
  local mnt="$2"
  mkdir -p "$mnt"
  # ext4fuse is read-only — ideal for rescue.
  if ext4fuse "$part" "$mnt" -o allow_other 2>/tmp/yarbo-ext4fuse.err; then
    return 0
  fi
  # Some builds dislike allow_other.
  if ext4fuse "$part" "$mnt" 2>/tmp/yarbo-ext4fuse.err; then
    return 0
  fi
  return 1
}

mount_sd_root_if_needed() {
  local part mnt panel
  ensure_ext4_tools
  MOUNT_TMP="$(mktemp -d /tmp/yarbo-sd-root.XXXXXX)"
  log "==> Looking for a Linux partition on external disks…"
  local -a parts=()
  while IFS= read -r part; do
    [[ -n "$part" ]] || continue
    parts+=("$part")
  done < <(list_external_linux_parts)

  if [[ ${#parts[@]} -eq 0 ]]; then
    # Fallback: any diskNs2 / diskNs3 on external disks (Pi root is often s2).
    while IFS= read -r part; do
      [[ -n "$part" ]] || continue
      parts+=("$part")
    done < <(diskutil list external physical 2>/dev/null | awk '
      /Apple_partition|EFI|Windows_FAT|DOS_FAT|Volume boot|bootfs/ { next }
      {
        for (i = 1; i <= NF; i++) {
          if ($i ~ /^disk[0-9]+s[2-9]$/) print "/dev/" $i
        }
      }
    ' | sort -u)
  fi

  if [[ ${#parts[@]} -eq 0 ]]; then
    die "No external Linux partition found. Is the SD inserted? Check Disk Utility. Or pass a mounted path."
  fi

  for part in "${parts[@]}"; do
    log "    trying $part …"
    if try_mount_linux_partition "$part" "$MOUNT_TMP"; then
      MOUNTED_BY_US=1
      if panel="$(find_panel_under "$MOUNT_TMP")"; then
        printf '%s\n' "$panel"
        return 0
      fi
      warn "Mounted $part but no panel tree (config.php + data/) under it — unmounting."
      umount "$MOUNT_TMP" 2>/dev/null || diskutil unmount "$MOUNT_TMP" 2>/dev/null || true
      MOUNTED_BY_US=0
    else
      warn "Could not mount $part ($(tr '\n' ' ' </tmp/yarbo-ext4fuse.err 2>/dev/null))"
    fi
  done
  die "Mounted nothing that looked like the Yarbo panel. Pass the root path manually if you mounted it another way."
}

cleanup() {
  if [[ "$MOUNTED_BY_US" -eq 1 && -n "$MOUNT_TMP" ]]; then
    umount "$MOUNT_TMP" 2>/dev/null || diskutil unmount "$MOUNT_TMP" 2>/dev/null || true
    rmdir "$MOUNT_TMP" 2>/dev/null || true
  fi
}
trap cleanup EXIT

wait_for_panel() {
  local deadline=$((SECONDS + 180))
  log "==> Waiting for the SD card (up to 3 minutes). Insert it now…"
  while (( SECONDS < deadline )); do
    if panel="$(scan_mounted_panels)"; then
      printf '%s\n' "$panel"
      return 0
    fi
    # Also try mounting if tools already exist and a disk appeared.
    if have ext4fuse && [[ -n "$(diskutil list external physical 2>/dev/null || true)" ]]; then
      if panel="$(mount_sd_root_if_needed 2>/dev/null)"; then
        printf '%s\n' "$panel"
        return 0
      fi
    fi
    sleep 2
  done
  return 1
}

build_home_backup() {
  local data_dir="$1"
  local out_json="$2"
  python3 - "$data_dir" "$out_json" <<'PY'
import json, sys
from datetime import datetime, timezone
from pathlib import Path

data = Path(sys.argv[1])
out = Path(sys.argv[2])
home_path = data / "home.json"
auto_path = data / "home-automations.json"
vb_path = data / "vestaboard-config.json"
if not home_path.is_file():
    sys.exit(0)

home = json.loads(home_path.read_text(encoding="utf-8", errors="replace"))
automations = {}
if auto_path.is_file():
    raw = json.loads(auto_path.read_text(encoding="utf-8", errors="replace"))
    automations = raw if isinstance(raw, dict) else {}
date_messages = []
if vb_path.is_file():
    vb = json.loads(vb_path.read_text(encoding="utf-8", errors="replace"))
    raw_dates = vb.get("date_messages") if isinstance(vb, dict) else None
    if isinstance(raw_dates, list):
        for row in raw_dates:
            if not isinstance(row, dict):
                continue
            date = str(row.get("date") or "")
            codes = row.get("codes")
            if len(date) != 10 or not isinstance(codes, list):
                continue
            date_messages.append({
                "date": date,
                "codes": codes,
                "yearly": bool(row.get("yearly")),
            })

keys = [
    "names", "room_defs", "rooms", "group_defs", "groups", "scenes", "paper",
    "hidden", "hidden_keys", "revealed_keys", "device_order", "last_devices",
    "contact_kind", "doors_overview_off", "doors_section_order",
    "auto_off_sec", "motor_mode_w",
]
home_out = {}
for key in keys:
    if key in home and isinstance(home[key], (dict, list)):
        home_out[key] = home[key]

backup = {
    "kind": "yarbo-home-backup",
    "version": 1,
    "saved_at": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
    "home": home_out,
    "automations": automations,
    "vestaboard_date_messages": date_messages,
}
out.write_text(json.dumps(backup, indent=2) + "\n", encoding="utf-8")
print(out)
PY
}

copy_panel() {
  local src="$1"
  local dest="$2"
  mkdir -p "$dest"
  log "==> Copying from: $src"
  log "    into:         $dest"

  if [[ -f "$src/config.php" ]]; then
    cp -p "$src/config.php" "$dest/config.php"
  else
    warn "No config.php (Yarbo login / passwords missing)"
  fi

  mkdir -p "$dest/data"
  if have rsync; then
    rsync -a \
      --exclude '*.log' \
      --exclude '*.pid' \
      --exclude '*.lock' \
      --exclude 'airplay/audio.fifo' \
      --exclude 'airplay/metadata.fifo' \
      --exclude 'unifi-announce/' \
      --exclude 'unifi-snap/' \
      --exclude '.update-running' \
      "$src/data/" "$dest/data/"
  elif have ditto; then
    # ditto keeps macOS metadata; still fine for Linux files.
    ditto "$src/data" "$dest/data"
  else
    cp -a "$src/data/." "$dest/data/"
  fi
  find "$dest/data" \( -name '*.log' -o -name '*.pid' -o -name '*.lock' \) -type f -delete 2>/dev/null || true
  rm -rf "$dest/data/unifi-announce" "$dest/data/unifi-snap" 2>/dev/null || true
  rm -f "$dest/data/airplay/audio.fifo" "$dest/data/airplay/metadata.fifo" "$dest/data/.update-running" 2>/dev/null || true

  # Highlight critical pieces in the manifest.
  {
    echo "Rescued: $(date)"
    echo "Source:  $src"
    echo ""
    echo "Critical:"
    for f in \
      config.php \
      data/home.json \
      data/home.json.bak \
      data/home-automations.json \
      data/tahoma.json \
      data/hisense.json \
      data/shelly.json \
      data/http-switches.json \
      data/unifi-config.json \
      data/powerwall-config.json \
      data/vestaboard-config.json \
      data/papermono-devices.json \
      data/matter-server/chip.json
    do
      if [[ -e "$dest/$f" ]]; then
        echo "  OK  $f"
      else
        echo "  --  $f (not on card)"
      fi
    done
    echo ""
    echo "Tree (depth 3):"
    if have python3; then
      python3 - "$dest" <<'PY'
from pathlib import Path
import sys
root = Path(sys.argv[1])
for p in sorted(root.rglob("*")):
    if p.is_dir():
        rel = p.relative_to(root)
        if len(rel.parts) <= 3:
            print(f"  {rel}/")
    elif p.is_file() and len(p.relative_to(root).parts) <= 3:
        print(f"  {p.relative_to(root)}")
PY
    else
      find "$dest" -maxdepth 3 \( -type f -o -type d \) | sed "s|^$dest|  |" | head -200
    fi
  } >"$dest/MANIFEST.txt"

  if have python3 && [[ -f "$dest/data/home.json" ]]; then
    if build_home_backup "$dest/data" "$dest/yarbo-home-backup.json" >/dev/null; then
      log "==> Built yarbo-home-backup.json (for Home ⚙️ Restore)"
    fi
  fi

  local zip_path="${dest}.zip"
  if have ditto; then
    rm -f "$zip_path"
    ditto -c -k --sequesterRsrc --keepParent "$dest" "$zip_path" 2>/dev/null \
      || (cd "$(dirname "$dest")" && zip -r -q "$zip_path" "$(basename "$dest")")
  elif have zip; then
    rm -f "$zip_path"
    (cd "$(dirname "$dest")" && zip -r -q "$zip_path" "$(basename "$dest")")
  else
    zip_path=""
  fi
  if [[ -n "$zip_path" && -f "$zip_path" ]]; then
    log "==> Zip for panel upload: $zip_path"
  fi

  cat >"$dest/NEXT-STEPS.txt" <<EOF
Yarbo SD rescue — next steps
============================

Files are in:
  $dest
$([ -n "$zip_path" ] && [ -f "$zip_path" ] && echo "Zip for upload: $zip_path")

Preferred (web UI — no scp):
1) Bring the new Pi up (first-boot kit or install).
2) Open the panel → Settings → Recovery.
3) Upload the .zip (or yarbo-home-backup.json alone).
4) Leave “Stable IDs only” and module configs ticked; Apply restore.
5) Settings → Updates → Restart panel if you also restored Matter or logins.

Manual (scp) still works if you prefer:

  scp -r "$dest/config.php" USER@PI:~/yarbo/config.php
  scp -r "$dest/data" USER@PI:~/yarbo/
  ssh USER@PI 'sudo chown -R USER:USER ~/yarbo/config.php ~/yarbo/data && sudo systemctl restart yarbo-panel'

Keep this folder somewhere safe — it contains passwords and API tokens.
EOF
}

# --- main ---
if [[ "$(uname -s)" != "Darwin" ]]; then
  warn "This script is aimed at macOS; continuing anyway."
fi

PANEL=""
if [[ "$WAIT" -eq 1 ]]; then
  PANEL="$(wait_for_panel)" || true
fi
if [[ -z "$PANEL" ]]; then
  PANEL="$(scan_mounted_panels)" || true
fi
if [[ -z "$PANEL" ]]; then
  log "==> No mounted panel tree found under /Volumes yet."
  if [[ -t 0 ]]; then
    printf 'Try mounting the Linux partition with ext4fuse? [Y/n] '
    read -r ans || true
    case "${ans:-Y}" in
      n|N|no|NO) die "Pass a mounted path: $0 /path/to/root" ;;
      *) PANEL="$(mount_sd_root_if_needed)" ;;
    esac
  else
    PANEL="$(mount_sd_root_if_needed)"
  fi
fi

[[ -n "$PANEL" ]] || die "Could not find the panel on the SD."
looks_like_panel "$PANEL" || die "Not a panel root: $PANEL"

copy_panel "$PANEL" "$OUT"

log ""
log "Done."
log "  Folder:  $OUT"
log "  Backup:  $OUT/yarbo-home-backup.json"
[[ -f "${OUT}.zip" ]] && log "  Zip:     ${OUT}.zip  ← Settings → Recovery on the new Pi"
log "  Guide:   $OUT/NEXT-STEPS.txt"
log ""
if have open; then
  open "$OUT" 2>/dev/null || true
fi

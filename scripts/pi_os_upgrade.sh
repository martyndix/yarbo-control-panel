#!/usr/bin/env bash
# OS package upgrade before moving the SD card to another Pi.
# Run as root from the panel helper. Writes progress under data/.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
STATUS="${ROOT}/data/pi-os-upgrade.json"
LOG="${ROOT}/data/pi-os-upgrade.log"

mkdir -p "${ROOT}/data"

write_status() {
  local state="$1"
  local message="$2"
  php -r 'file_put_contents($argv[1], json_encode([
    "state" => $argv[2],
    "message" => $argv[3],
    "pid" => (int) $argv[4],
    "updated_at" => gmdate("c"),
  ], JSON_UNESCAPED_SLASHES) . "\n");' "$STATUS" "$state" "$message" "$$"
  chown --reference="${ROOT}/data" "$STATUS" "$LOG" 2>/dev/null || true
}

if [[ "$(id -u)" -ne 0 ]]; then
  echo "pi_os_upgrade: must run as root" >&2
  exit 1
fi

# Leave CPU for the house while apt works: half of the cores, low priority.
cores="$(nproc 2>/dev/null || echo 1)"
if (( cores > 1 )) && command -v taskset >/dev/null 2>&1; then
  taskset -cp "$(( cores - cores / 2 ))-$(( cores - 1 ))" $$ >/dev/null 2>&1 || true
fi
renice -n 15 -p $$ >/dev/null 2>&1 || true
ionice -c2 -n7 -p $$ >/dev/null 2>&1 || true

finished=0
on_exit() {
  local code=$?
  if [[ "$finished" -eq 1 ]]; then
    return 0
  fi
  if [[ "$code" -ne 0 ]]; then
    write_status "failed" "OS update failed. Check the Pi is online, then try again."
  fi
}
trap on_exit EXIT

if ! command -v apt-get >/dev/null 2>&1; then
  write_status "failed" "apt-get is not available on this machine"
  finished=1
  exit 1
fi

write_status "running" "Updating package lists"
{
  echo "==> apt-get update $(date -u +%Y-%m-%dT%H:%M:%SZ)"
  apt-get update
  write_status "running" "Installing OS updates"
  echo "==> apt-get full-upgrade $(date -u +%Y-%m-%dT%H:%M:%SZ)"
  DEBIAN_FRONTEND=noninteractive apt-get -y -o Dpkg::Options::=--force-confdef -o Dpkg::Options::=--force-confold full-upgrade
} >>"$LOG" 2>&1

if [[ -f /var/run/reboot-required ]]; then
  write_status "done" "OS update finished. Reboot the Pi before shutting down to move the card."
else
  write_status "done" "OS update finished. You can back up, then shut down and move the card."
fi
finished=1

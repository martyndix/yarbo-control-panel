#!/usr/bin/env bash
# Dry-run the Pi Wi-Fi helper against a fake sysfs tree. Does not change the host network.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

fail() { echo "$1" >&2; exit 1; }

bash -n "$ROOT/scripts/host_wifi.sh" || fail "host_wifi.sh syntax"

mkdir -p "$TMP/proc/device-tree" "$TMP/sys/class/net/end0" "$TMP/sys/class/net/wlan0/wireless"
printf 'Raspberry Pi 5 Model B\0' > "$TMP/proc/device-tree/model"
printf '1\n' > "$TMP/sys/class/net/end0/type"
printf '1\n' > "$TMP/sys/class/net/end0/carrier"
printf 'up\n' > "$TMP/sys/class/net/end0/operstate"
printf '1\n' > "$TMP/sys/class/net/wlan0/type"
printf '1\n' > "$TMP/sys/class/net/wlan0/carrier"
printf 'up\n' > "$TMP/sys/class/net/wlan0/operstate"

out="$(YARBO_WIFI_SYSROOT="$TMP" YARBO_WIFI_DRY=1 bash "$ROOT/scripts/host_wifi.sh" enforce)"
[[ "$out" == *"wifi-down wlan0"* ]] || fail "Ethernet carrier must take Wi-Fi down, got: $out"

printf '0\n' > "$TMP/sys/class/net/end0/carrier"
printf 'down\n' > "$TMP/sys/class/net/end0/operstate"
out="$(YARBO_WIFI_SYSROOT="$TMP" YARBO_WIFI_DRY=1 bash "$ROOT/scripts/host_wifi.sh" enforce)"
[[ "$out" == *"wifi-up wlan0"* ]] || fail "Without Ethernet, Wi-Fi radio should come back, got: $out"

# This machine is not the user's Pi. enforce must be a no-op and must not touch networking.
if [[ ! -r /proc/device-tree/model ]] || ! tr -d '\0' </proc/device-tree/model | grep -q 'Raspberry Pi'; then
  YARBO_WIFI_DRY=1 bash "$ROOT/scripts/host_wifi.sh" enforce >/dev/null
fi

echo "test_host_wifi.sh ok"

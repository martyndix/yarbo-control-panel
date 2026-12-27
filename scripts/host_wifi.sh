#!/usr/bin/env bash
# Raspberry Pi host Wi-Fi helper. Ethernet carrier keeps Wi-Fi down.
# Usage: host_wifi.sh enforce|connect|scan
# Password and SSID are read from data/host-wifi.json, never from argv.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SYSROOT="${YARBO_WIFI_SYSROOT:-}"
DRY="${YARBO_WIFI_DRY:-0}"
CONFIG="${ROOT}/data/host-wifi.json"
ACTION="${1:-}"

sys_path() {
  if [[ -n "$SYSROOT" && "$SYSROOT" != "/" ]]; then
    printf '%s%s' "${SYSROOT%/}" "$1"
  else
    printf '%s' "$1"
  fi
}

read_trim() {
  local path="$1"
  if [[ -r "$path" ]]; then
    tr -d '\0' < "$path" | tr -d '\r' | sed -e 's/^[[:space:]]*//' -e 's/[[:space:]]*$//'
  fi
}

is_pi() {
  local model=""
  model="$(read_trim "$(sys_path /proc/device-tree/model)")"
  if [[ -z "$model" ]]; then
    model="$(read_trim "$(sys_path /sys/firmware/devicetree/base/model)")"
  fi
  [[ "$model" == *"Raspberry Pi"* ]]
}

list_ifaces() {
  local dir
  dir="$(sys_path /sys/class/net)"
  [[ -d "$dir" ]] || return 0
  local name
  for name in "$dir"/*; do
    [[ -e "$name" ]] || continue
    basename "$name"
  done
}

is_wifi_iface() {
  local base
  base="$(sys_path "/sys/class/net/$1")"
  [[ -d "${base}/wireless" || -d "${base}/phy80211" ]]
}

is_ethernet_iface() {
  local name="$1"
  [[ "$name" =~ ^(eth|end|en) ]] || return 1
  [[ "$name" =~ ^(docker|br-|veth|tailscale|wg|tun|virbr) ]] && return 1
  is_wifi_iface "$name" && return 1
  local type
  type="$(read_trim "$(sys_path "/sys/class/net/${name}/type")")"
  [[ -z "$type" || "$type" == "1" ]]
}

iface_connected() {
  local name="$1"
  local carrier oper
  carrier="$(read_trim "$(sys_path "/sys/class/net/${name}/carrier")")"
  oper="$(read_trim "$(sys_path "/sys/class/net/${name}/operstate")")"
  [[ "$oper" == "down" ]] && return 1
  [[ "$carrier" == "1" ]] && return 0
  [[ -z "$carrier" && "$oper" == "up" ]]
}

wifi_iface() {
  local name
  while IFS= read -r name; do
    [[ -n "$name" ]] || continue
    if is_wifi_iface "$name"; then
      printf '%s' "$name"
      return 0
    fi
  done < <(list_ifaces)
  return 1
}

ethernet_connected() {
  local name
  while IFS= read -r name; do
    [[ -n "$name" ]] || continue
    if is_ethernet_iface "$name" && iface_connected "$name"; then
      return 0
    fi
  done < <(list_ifaces)
  return 1
}

need_root() {
  if [[ "$DRY" == "1" ]]; then
    return 0
  fi
  if [[ "$(id -u)" -ne 0 ]]; then
    echo "host_wifi: must run as root" >&2
    exit 1
  fi
}

nm_running() {
  command -v nmcli >/dev/null 2>&1 || return 1
  nmcli -t -f RUNNING general 2>/dev/null | grep -qx running
}

wifi_down() {
  local iface="$1"
  if [[ "$DRY" == "1" ]]; then
    echo "wifi-down ${iface}"
    return 0
  fi
  if nm_running; then
    nmcli radio wifi off >/dev/null 2>&1 || true
    nmcli device disconnect "$iface" >/dev/null 2>&1 || true
  fi
  if command -v rfkill >/dev/null 2>&1; then
    rfkill block wifi >/dev/null 2>&1 || true
  fi
  ip link set "$iface" down >/dev/null 2>&1 || true
}

wifi_up_radio() {
  local iface="$1"
  if [[ "$DRY" == "1" ]]; then
    echo "wifi-up ${iface}"
    return 0
  fi
  if command -v rfkill >/dev/null 2>&1; then
    rfkill unblock wifi >/dev/null 2>&1 || true
  fi
  if nm_running; then
    nmcli radio wifi on >/dev/null 2>&1 || true
  fi
  ip link set "$iface" up >/dev/null 2>&1 || true
}

read_saved() {
  if [[ ! -f "$CONFIG" ]]; then
    return 1
  fi
  php -r '
    $raw = @file_get_contents($argv[1]);
    $j = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($j)) { exit(1); }
    $ssid = trim((string)($j["ssid"] ?? ""));
    if ($ssid === "" || strlen($ssid) > 32) { exit(1); }
    $pass = (string)($j["password"] ?? "");
    echo base64_encode($ssid), "\n", base64_encode($pass), "\n";
  ' "$CONFIG"
}

connect_wifi() {
  local iface="$1"
  local encoded ssid pass
  encoded="$(read_saved)" || {
    echo "No saved Wi-Fi network" >&2
    exit 1
  }
  ssid="$(printf '%s' "$encoded" | sed -n '1p' | base64 -d)"
  pass="$(printf '%s' "$encoded" | sed -n '2p' | base64 -d)"
  if [[ "$DRY" == "1" ]]; then
    echo "wifi-connect ${iface}"
    return 0
  fi
  wifi_up_radio "$iface"
  if nm_running; then
    if nmcli -t -f NAME connection show | grep -Fxq 'yarbo-panel-wifi'; then
      nmcli connection delete 'yarbo-panel-wifi' >/dev/null 2>&1 || true
    fi
    if [[ -n "$pass" ]]; then
      nmcli device wifi connect "$ssid" password "$pass" ifname "$iface" name 'yarbo-panel-wifi'
    else
      nmcli device wifi connect "$ssid" ifname "$iface" name 'yarbo-panel-wifi'
    fi
    nmcli connection modify 'yarbo-panel-wifi' connection.autoconnect yes connection.autoconnect-priority 10 >/dev/null
    return 0
  fi

  local conf="/etc/wpa_supplicant/wpa_supplicant.conf"
  mkdir -p /etc/wpa_supplicant
  php -r '
    $path = $argv[1];
    $ssid = $argv[2];
    $pass = $argv[3];
    $existing = is_file($path) ? (string) file_get_contents($path) : "ctrl_interface=DIR=/var/run/wpa_supplicant GROUP=netdev\nupdate_config=1\n";
    $existing = preg_replace("/\n?network=\{.*?\n\}/s", "", $existing) ?? $existing;
    $escape = static function (string $value): string {
        return str_replace(["\\", "\""], ["\\\\", "\\\""], $value);
    };
    $block = "\nnetwork={\n\tssid=\"" . $escape($ssid) . "\"\n";
    if ($pass === "") {
        $block .= "\tkey_mgmt=NONE\n";
    } else {
        $block .= "\tpsk=\"" . $escape($pass) . "\"\n";
    }
    $block .= "}\n";
    if (file_put_contents($path, rtrim($existing) . "\n" . $block) === false) {
        fwrite(STDERR, "Could not write wpa_supplicant config\n");
        exit(1);
    }
    chmod($path, 0600);
  ' "$conf" "$ssid" "$pass"
  if command -v wpa_cli >/dev/null 2>&1; then
    wpa_cli -i "$iface" reconfigure >/dev/null 2>&1 || true
  fi
  if command -v dhcpcd >/dev/null 2>&1; then
    dhcpcd -n "$iface" >/dev/null 2>&1 || true
  elif command -v dhclient >/dev/null 2>&1; then
    dhclient "$iface" >/dev/null 2>&1 || true
  fi
}

scan_wifi() {
  local iface="$1"
  if ethernet_connected; then
    echo "Ethernet is connected. Wi-Fi stays off." >&2
    exit 1
  fi
  if [[ "$DRY" == "1" ]]; then
    echo '{"ok":true,"networks":[]}'
    return 0
  fi
  need_root
  wifi_up_radio "$iface"
  if ! nm_running; then
    echo "Network scan needs NetworkManager (nmcli)." >&2
    exit 1
  fi
  nmcli device wifi rescan ifname "$iface" >/dev/null 2>&1 || true
  php -r '
    $iface = $argv[1];
    $cmd = "nmcli -t -f SSID,SIGNAL,SECURITY device wifi list ifname " . escapeshellarg($iface);
    exec($cmd, $lines, $code);
    $seen = [];
    $networks = [];
    foreach ($lines as $line) {
        $line = str_replace("\\:", "\1", $line);
        $parts = explode(":", $line);
        if (count($parts) < 2) { continue; }
        $security = array_pop($parts);
        $signal = array_pop($parts);
        $ssid = str_replace("\1", ":", implode(":", $parts));
        if ($ssid === "" || isset($seen[$ssid])) { continue; }
        $seen[$ssid] = true;
        $networks[] = [
            "ssid" => $ssid,
            "signal" => (int) $signal,
            "security" => $security,
        ];
    }
    usort($networks, static fn($a, $b) => $b["signal"] <=> $a["signal"]);
    echo json_encode(["ok" => true, "networks" => $networks], JSON_UNESCAPED_SLASHES), "\n";
  ' "$iface"
}

if [[ "$ACTION" != "enforce" && "$ACTION" != "connect" && "$ACTION" != "scan" ]]; then
  echo "Usage: host_wifi.sh enforce|connect|scan" >&2
  exit 2
fi

if ! is_pi; then
  if [[ "$ACTION" == "scan" ]]; then
    echo "Wi-Fi settings are only available on a Raspberry Pi." >&2
    exit 1
  fi
  exit 0
fi

IFACE="$(wifi_iface || true)"
if [[ -z "$IFACE" ]]; then
  if [[ "$ACTION" == "enforce" ]]; then
    exit 0
  fi
  echo "This Raspberry Pi has no Wi-Fi interface." >&2
  exit 1
fi

case "$ACTION" in
  scan)
    scan_wifi "$IFACE"
    ;;
  connect)
    need_root
    if ethernet_connected; then
      wifi_down "$IFACE"
      echo "Ethernet is connected. Wi-Fi stays off." >&2
      exit 1
    fi
    connect_wifi "$IFACE"
    ;;
  enforce)
    need_root
    if ethernet_connected; then
      if iface_connected "$IFACE" || [[ "$DRY" == "1" ]]; then
        wifi_down "$IFACE"
      elif [[ "$DRY" == "1" ]]; then
        echo "wifi-down ${IFACE}"
      else
        # Keep the radio down even if it is not associated yet.
        wifi_down "$IFACE"
      fi
      exit 0
    fi
    wifi_up_radio "$IFACE"
    if read_saved >/dev/null 2>&1 && ! iface_connected "$IFACE"; then
      connect_wifi "$IFACE" || true
    fi
    ;;
esac

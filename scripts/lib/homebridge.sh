#!/usr/bin/env bash
# Install and start Homebridge (Config UI on port 8581) alongside the panel.
# Invoked as: bash scripts/lib/homebridge.sh [ROOT]
# Or via passwordless: sudo -n /usr/local/sbin/yarbo-matter-setup ROOT homebridge
set -u

# Preserve ROOT when sourced from yarbo-matter-setup / matter_server.sh.
if [[ -z "${ROOT:-}" || ! -d "${ROOT}/scripts" ]]; then
  ROOT="${1:-}"
  if [[ -z "$ROOT" || ! -d "$ROOT" ]]; then
    ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
  fi
fi
cd "$ROOT"

HB_PORT="${YARBO_HOMEBRIDGE_PORT:-8581}"
STATUS_FILE="${ROOT}/data/homebridge-setup.json"
NODE_STATUS_FILE="${ROOT}/data/homebridge-node.json"
PACKAGE_STATUS_FILE="${ROOT}/data/homebridge-package.json"
MONITOR_CACHE_FILE="${ROOT}/data/homebridge-monitor.json"
LOG_FILE="${ROOT}/data/homebridge-setup.log"
NODE_LOG_FILE="${ROOT}/data/homebridge-node.log"
PACKAGE_LOG_FILE="${ROOT}/data/homebridge-package.log"

yarbo_hb_root() {
  if [[ "${EUID:-$(id -u)}" -eq 0 ]]; then
    "$@"
  else
    sudo -n "$@"
  fi
}

yarbo_hb_write_status() {
  local state="$1"
  local message="${2:-}"
  local error="${3:-}"
  mkdir -p "${ROOT}/data"
  python3 - "$STATUS_FILE" "$state" "$message" "$error" <<'PY'
import json, sys, datetime
path, state, message, error = sys.argv[1:5]
payload = {
    "state": state,
    "message": message or None,
    "error": error or None,
    "updated_at": datetime.datetime.utcnow().replace(microsecond=0).isoformat() + "Z",
    "port": int(__import__("os").environ.get("YARBO_HOMEBRIDGE_PORT", "8581")),
}
with open(path, "w", encoding="utf-8") as fh:
    json.dump(payload, fh, separators=(",", ":"))
    fh.write("\n")
PY
}

yarbo_hb_write_node_status() {
  local state="$1"
  local message="${2:-}"
  local error="${3:-}"
  local version="${4:-}"
  mkdir -p "${ROOT}/data"
  python3 - "$NODE_STATUS_FILE" "$state" "$message" "$error" "$version" <<'PY'
import json, sys, datetime
path, state, message, error, version = sys.argv[1:6]
payload = {
    "state": state,
    "message": message or None,
    "error": error or None,
    "version": version or None,
    "updated_at": datetime.datetime.utcnow().replace(microsecond=0).isoformat() + "Z",
}
with open(path, "w", encoding="utf-8") as fh:
    json.dump(payload, fh, separators=(",", ":"))
    fh.write("\n")
PY
}

yarbo_hb_write_package_status() {
  local state="$1"
  local message="${2:-}"
  local error="${3:-}"
  local version="${4:-}"
  mkdir -p "${ROOT}/data"
  python3 - "$PACKAGE_STATUS_FILE" "$state" "$message" "$error" "$version" <<'PY'
import json, sys, datetime
path, state, message, error, version = sys.argv[1:6]
payload = {
    "state": state,
    "message": message or None,
    "error": error or None,
    "version": version or None,
    "updated_at": datetime.datetime.utcnow().replace(microsecond=0).isoformat() + "Z",
}
with open(path, "w", encoding="utf-8") as fh:
    json.dump(payload, fh, separators=(",", ":"))
    fh.write("\n")
PY
}

yarbo_hb_usable_version() {
  local ver="${1:-}"
  [[ -n "$ver" && "$ver" != "(none)" ]] || return 1
  # Apt wrapper package.json often reports 0.0.0 / 0.0.
  [[ "$ver" =~ ^0+(\.0+)*$ ]] && return 1
  return 0
}

yarbo_hb_package_version() {
  local ver path
  for path in \
    /opt/homebridge/lib/node_modules/homebridge/package.json \
    /opt/homebridge/node_modules/homebridge/package.json \
    /var/lib/homebridge/node_modules/homebridge/package.json \
    /usr/lib/node_modules/homebridge/package.json \
    /usr/local/lib/node_modules/homebridge/package.json
  do
    if [[ -f "$path" ]]; then
      ver="$(python3 - "$path" <<'PY' 2>/dev/null
import json, sys
print(json.load(open(sys.argv[1])).get("version") or "")
PY
)"
      if yarbo_hb_usable_version "$ver"; then
        printf '%s\n' "$ver"
        return 0
      fi
    fi
  done
  if command -v dpkg-query >/dev/null 2>&1; then
    ver="$(dpkg-query -W -f='${Version}' homebridge 2>/dev/null || true)"
    if yarbo_hb_usable_version "$ver"; then
      printf '%s\n' "$ver"
      return 0
    fi
  fi
  if [[ -f /opt/homebridge/package.json ]]; then
    ver="$(python3 - <<'PY' 2>/dev/null
import json
print(json.load(open("/opt/homebridge/package.json")).get("version") or "")
PY
)"
    if yarbo_hb_usable_version "$ver"; then
      printf '%s\n' "$ver"
      return 0
    fi
  fi
  return 1
}

yarbo_hb_node_bin() {
  local candidate
  for candidate in \
    /opt/homebridge/bin/node \
    /usr/lib/homebridge/bin/node \
    /var/lib/homebridge/.homebridge/node \
    "$(command -v node 2>/dev/null || true)"
  do
    if [[ -n "$candidate" && -x "$candidate" ]]; then
      printf '%s\n' "$candidate"
      return 0
    fi
  done
  return 1
}

yarbo_hb_node_version() {
  local bin ver
  bin="$(yarbo_hb_node_bin 2>/dev/null)" || return 1
  ver="$("$bin" -v 2>/dev/null | tr -d '\r\n')" || return 1
  [[ -n "$ver" ]] || return 1
  printf '%s\n' "$ver"
}

yarbo_hb_hb_service() {
  if command -v hb-service >/dev/null 2>&1; then
    command -v hb-service
    return 0
  fi
  for candidate in /opt/homebridge/bin/hb-service /usr/bin/hb-service /usr/local/bin/hb-service; do
    if [[ -x "$candidate" ]]; then
      printf '%s\n' "$candidate"
      return 0
    fi
  done
  return 1
}

# 32-bit ARM cannot install Node 24+; pin update-node to 22.
yarbo_hb_update_node_major() {
  local arch bits
  arch="$(uname -m 2>/dev/null || true)"
  bits="$(getconf LONG_BIT 2>/dev/null || echo 64)"
  if [[ "$bits" == "32" || "$arch" == armv6* || "$arch" == armv7* ]]; then
    printf '22\n'
    return 0
  fi
  return 1
}

yarbo_hb_port_up() {
  local port="$HB_PORT"
  if command -v ss >/dev/null 2>&1; then
    ss -ltn "( sport = :${port} )" 2>/dev/null | grep -q ":${port}" && return 0
  fi
  if command -v curl >/dev/null 2>&1; then
    curl -fsS --max-time 2 "http://127.0.0.1:${port}/" >/dev/null 2>&1 && return 0
  fi
  python3 - "$port" <<'PY' 2>/dev/null
import socket, sys
port = int(sys.argv[1])
s = socket.socket()
s.settimeout(1.5)
try:
    s.connect(("127.0.0.1", port))
except OSError:
    raise SystemExit(1)
finally:
    s.close()
PY
}

yarbo_hb_installed() {
  command -v homebridge >/dev/null 2>&1 && return 0
  [[ -x /usr/bin/homebridge || -x /usr/local/bin/homebridge ]] && return 0
  systemctl list-unit-files homebridge.service >/dev/null 2>&1 && return 0
  return 1
}

yarbo_hb_service_active() {
  systemctl is-active --quiet homebridge 2>/dev/null
}

yarbo_hb_add_apt_repo() {
  if [[ -f /etc/apt/sources.list.d/homebridge.list ]]; then
    return 0
  fi
  if ! command -v curl >/dev/null 2>&1; then
    yarbo_hb_root apt-get install -y curl ca-certificates gnupg >/dev/null 2>&1 || true
  fi
  mkdir -p /usr/share/keyrings
  if ! curl -fsSL https://repo.homebridge.io/KEY.gpg | gpg --dearmor -o /usr/share/keyrings/homebridge.gpg; then
    return 1
  fi
  echo "deb [signed-by=/usr/share/keyrings/homebridge.gpg] https://repo.homebridge.io stable main" \
    > /etc/apt/sources.list.d/homebridge.list
}

yarbo_hb_install_apt() {
  yarbo_hb_write_status "running" "Adding the Homebridge package repository"
  if ! yarbo_hb_add_apt_repo; then
    return 1
  fi
  yarbo_hb_write_status "running" "Installing Homebridge (first time can take a few minutes)"
  apt-get update -qq || return 1
  DEBIAN_FRONTEND=noninteractive apt-get install -y homebridge || return 1
  return 0
}

yarbo_hb_enable_start() {
  systemctl enable homebridge >/dev/null 2>&1 || true
  systemctl restart homebridge >/dev/null 2>&1 || systemctl start homebridge >/dev/null 2>&1 || true
}

yarbo_hb_setup() {
  mkdir -p "${ROOT}/data"
  : >>"$LOG_FILE"
  yarbo_hb_write_status "running" "Setting up Homebridge"

  if yarbo_hb_port_up; then
    yarbo_hb_write_status "done" "Homebridge is running"
    return 0
  fi

  if yarbo_hb_installed; then
    yarbo_hb_write_status "running" "Starting Homebridge"
    if [[ "${EUID:-$(id -u)}" -eq 0 ]]; then
      yarbo_hb_enable_start
    else
      yarbo_hb_root systemctl enable homebridge >/dev/null 2>&1 || true
      yarbo_hb_root systemctl restart homebridge >/dev/null 2>&1 || yarbo_hb_root systemctl start homebridge >/dev/null 2>&1 || true
    fi
  else
    if [[ "$(uname -s)" == "Darwin" ]]; then
      yarbo_hb_write_status "failed" "" "Homebridge install from Settings is for Raspberry Pi / Linux. On a Mac, install from https://homebridge.io"
      return 1
    fi
    if [[ "${EUID:-$(id -u)}" -ne 0 ]]; then
      # Prefer the passwordless matter wrapper (already on the Pi after install/update).
      if sudo -n /usr/local/sbin/yarbo-matter-setup "$ROOT" homebridge >/dev/null 2>&1; then
        if yarbo_hb_port_up || yarbo_hb_installed; then
          yarbo_hb_write_status "done" "Homebridge is running"
          return 0
        fi
      fi
      yarbo_hb_write_status "failed" "" "Need root to install Homebridge. Update the panel once (sudo bash scripts/update.sh / sudo ./scripts/install.sh), then tap Install Homebridge again."
      return 1
    fi
    if ! yarbo_hb_install_apt; then
      yarbo_hb_write_status "failed" "" "Could not install the Homebridge package. Check the Pi has internet, then try again."
      return 1
    fi
    yarbo_hb_enable_start
  fi

  local i
  for i in $(seq 1 45); do
    if yarbo_hb_port_up; then
      yarbo_hb_write_status "done" "Homebridge is running"
      return 0
    fi
    sleep 1
  done

  if yarbo_hb_installed || yarbo_hb_service_active; then
    yarbo_hb_write_status "done" "Homebridge is installed. Open the UI on port ${HB_PORT}."
    return 0
  fi

  yarbo_hb_write_status "failed" "" "Homebridge did not start listening on port ${HB_PORT}. Check data/homebridge-setup.log"
  return 1
}

yarbo_hb_update_node() {
  mkdir -p "${ROOT}/data"
  : >>"$NODE_LOG_FILE"
  local before after svc major
  before="$(yarbo_hb_node_version 2>/dev/null || true)"
  yarbo_hb_write_node_status "running" "Updating Node.js for Homebridge" "" "${before}"

  if [[ "$(uname -s)" == "Darwin" ]]; then
    yarbo_hb_write_node_status "failed" "" "Node.js updates from Settings are for Raspberry Pi / Linux." "${before}"
    return 1
  fi

  if ! yarbo_hb_installed; then
    yarbo_hb_write_node_status "failed" "" "Install Homebridge first, then tap Update Node.js." "${before}"
    return 1
  fi

  svc="$(yarbo_hb_hb_service 2>/dev/null || true)"
  if [[ -z "$svc" ]]; then
    yarbo_hb_write_node_status "failed" "" "hb-service was not found. Reinstall Homebridge from Settings, then try again." "${before}"
    return 1
  fi

  if [[ "${EUID:-$(id -u)}" -ne 0 ]]; then
    if sudo -n /usr/local/sbin/yarbo-matter-setup "$ROOT" homebridge-update-node >/dev/null 2>&1; then
      after="$(yarbo_hb_node_version 2>/dev/null || true)"
      if [[ -f "$NODE_STATUS_FILE" ]] && grep -Eq '"state":"(done|failed)"' "$NODE_STATUS_FILE" 2>/dev/null; then
        return 0
      fi
      if [[ -n "$after" && "$after" != "$before" ]]; then
        yarbo_hb_write_node_status "done" "Node.js is now ${after}" "" "${after}"
        return 0
      fi
    fi
    yarbo_hb_write_node_status "failed" "" "Need root to update Node.js. Update the panel once, then tap Update Node.js again." "${before}"
    return 1
  fi

  major=""
  if yarbo_hb_update_node_major >/dev/null 2>&1; then
    major="$(yarbo_hb_update_node_major)"
  fi
  if [[ -n "$major" ]]; then
    yarbo_hb_write_node_status "running" "Updating Node.js to the latest ${major}.x (32-bit Pi limit)" "" "${before}"
    if ! "$svc" update-node "$major" >>"$NODE_LOG_FILE" 2>&1; then
      yarbo_hb_write_node_status "failed" "" "hb-service update-node ${major} failed. Check data/homebridge-node.log" "${before}"
      return 1
    fi
  else
    yarbo_hb_write_node_status "running" "Updating Node.js to the latest LTS via hb-service" "" "${before}"
    if ! "$svc" update-node >>"$NODE_LOG_FILE" 2>&1; then
      yarbo_hb_write_node_status "failed" "" "hb-service update-node failed. Check data/homebridge-node.log" "${before}"
      return 1
    fi
  fi

  # Restart Homebridge so Config UI picks up the new runtime.
  yarbo_hb_enable_start
  after="$(yarbo_hb_node_version 2>/dev/null || true)"
  if [[ -n "$after" ]]; then
    yarbo_hb_write_node_status "done" "Node.js is now ${after}" "" "${after}"
  else
    yarbo_hb_write_node_status "done" "Node.js update finished" "" "${before}"
  fi
  # Keep the main Homebridge status friendly after a node bump.
  if yarbo_hb_port_up; then
    yarbo_hb_write_status "done" "Homebridge is running"
  fi
  return 0
}

# Upgrade the apt homebridge package (Config UI + bundled bits).
yarbo_hb_upgrade() {
  mkdir -p "${ROOT}/data"
  : >>"$PACKAGE_LOG_FILE"
  local before after
  before="$(yarbo_hb_package_version 2>/dev/null || true)"
  yarbo_hb_write_package_status "running" "Updating the Homebridge package" "" "${before}"
  rm -f "$MONITOR_CACHE_FILE" 2>/dev/null || true

  if [[ "$(uname -s)" == "Darwin" ]]; then
    yarbo_hb_write_package_status "failed" "" "Homebridge package updates from Settings are for Raspberry Pi / Linux." "${before}"
    return 1
  fi

  if ! yarbo_hb_installed; then
    yarbo_hb_write_package_status "failed" "" "Install Homebridge first, then tap Update Homebridge." "${before}"
    return 1
  fi

  if [[ "${EUID:-$(id -u)}" -ne 0 ]]; then
    if sudo -n /usr/local/sbin/yarbo-matter-setup "$ROOT" homebridge-upgrade >/dev/null 2>&1; then
      after="$(yarbo_hb_package_version 2>/dev/null || true)"
      if [[ -f "$PACKAGE_STATUS_FILE" ]] && grep -Eq '"state":"(done|failed)"' "$PACKAGE_STATUS_FILE" 2>/dev/null; then
        return 0
      fi
      if [[ -n "$after" ]]; then
        yarbo_hb_write_package_status "done" "Homebridge package is ${after}" "" "${after}"
        return 0
      fi
    fi
    yarbo_hb_write_package_status "failed" "" "Need root to update Homebridge. Update the panel once, then tap Update Homebridge again." "${before}"
    return 1
  fi

  yarbo_hb_write_package_status "running" "Refreshing the Homebridge package repository" "" "${before}"
  if ! yarbo_hb_add_apt_repo; then
    # Repo may already exist; continue with apt update.
    true
  fi
  apt-get update -qq >>"$PACKAGE_LOG_FILE" 2>&1 || true
  yarbo_hb_write_package_status "running" "Installing the latest Homebridge package" "" "${before}"
  if ! DEBIAN_FRONTEND=noninteractive apt-get install -y homebridge >>"$PACKAGE_LOG_FILE" 2>&1; then
    yarbo_hb_write_package_status "failed" "" "Could not upgrade the Homebridge package. Check data/homebridge-package.log" "${before}"
    return 1
  fi

  yarbo_hb_enable_start
  after="$(yarbo_hb_package_version 2>/dev/null || true)"
  rm -f "$MONITOR_CACHE_FILE" 2>/dev/null || true
  if [[ -n "$after" ]]; then
    yarbo_hb_write_package_status "done" "Homebridge package is ${after}" "" "${after}"
  else
    yarbo_hb_write_package_status "done" "Homebridge package update finished" "" "${before}"
  fi
  if yarbo_hb_port_up; then
    yarbo_hb_write_status "done" "Homebridge is running"
  fi
  return 0
}

# When sourced by matter_server.sh as a function library, do not auto-run.
if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then
  job="${YARBO_HB_JOB:-}"
  if [[ -z "$job" ]]; then
    if [[ "${1:-}" == "update-node" || "${2:-}" == "update-node" ]]; then
      job="update-node"
    elif [[ "${1:-}" == "upgrade" || "${2:-}" == "upgrade" ]]; then
      job="upgrade"
    fi
  fi
  if [[ "$job" == "update-node" ]]; then
    yarbo_hb_update_node
    exit $?
  fi
  if [[ "$job" == "upgrade" ]]; then
    yarbo_hb_upgrade
    exit $?
  fi
  yarbo_hb_setup
  exit $?
fi

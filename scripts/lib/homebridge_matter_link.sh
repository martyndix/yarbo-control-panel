#!/usr/bin/env bash
# Enable Homebridge Matter and extract a pairing code for this panel to commission.
# Invoked as: bash scripts/lib/homebridge_matter_link.sh [ROOT]
# Or: sudo -n /usr/local/sbin/yarbo-matter-setup ROOT homebridge-matter-link
set -u

if [[ -z "${ROOT:-}" || ! -d "${ROOT}/scripts" ]]; then
  ROOT="${1:-}"
  if [[ -z "$ROOT" || ! -d "$ROOT" ]]; then
    ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
  fi
fi
cd "$ROOT"

HB_CONFIG="${YARBO_HOMEBRIDGE_CONFIG:-/var/lib/homebridge/config.json}"
HB_MATTER_DIR="${YARBO_HOMEBRIDGE_MATTER_DIR:-/var/lib/homebridge/matter}"
STATUS_FILE="${ROOT}/data/homebridge-matter.json"
LOG_FILE="${ROOT}/data/homebridge-matter.log"
DEFAULT_PORT="${YARBO_HOMEBRIDGE_MATTER_PORT:-5540}"

yarbo_hb_ml_root() {
  if [[ "${EUID:-$(id -u)}" -eq 0 ]]; then
    "$@"
  else
    sudo -n "$@"
  fi
}

yarbo_hb_ml_write() {
  local state="$1"
  local message="${2:-}"
  local error="${3:-}"
  local code="${4:-}"
  local code_hint="${5:-}"
  mkdir -p "${ROOT}/data"
  python3 - "$STATUS_FILE" "$state" "$message" "$error" "$code" "$code_hint" <<'PY'
import json, sys, datetime
path, state, message, error, code, code_hint = sys.argv[1:7]
payload = {
    "state": state,
    "message": message or None,
    "error": error or None,
    "pairing_code": code or None,
    "code_hint": code_hint or None,
    "updated_at": datetime.datetime.utcnow().replace(microsecond=0).isoformat() + "Z",
}
with open(path, "w", encoding="utf-8") as fh:
    json.dump(payload, fh, separators=(",", ":"))
    fh.write("\n")
PY
}

yarbo_hb_ml_port_free() {
  local port="$1"
  if command -v ss >/dev/null 2>&1; then
    if ss -ltn "( sport = :${port} )" 2>/dev/null | grep -q ":${port}"; then
      return 1
    fi
  fi
  python3 - "$port" <<'PY' 2>/dev/null
import socket, sys
port = int(sys.argv[1])
s = socket.socket()
s.settimeout(0.3)
try:
    s.bind(("0.0.0.0", port))
except OSError:
    raise SystemExit(1)
finally:
    s.close()
raise SystemExit(0)
PY
}

yarbo_hb_ml_pick_port() {
  local p
  for p in "$DEFAULT_PORT" 5541 5542 5550 5560 5570; do
    if yarbo_hb_ml_port_free "$p"; then
      printf '%s\n' "$p"
      return 0
    fi
  done
  printf '%s\n' "$DEFAULT_PORT"
}

yarbo_hb_ml_enable_config() {
  local port
  port="$(yarbo_hb_ml_pick_port)"
  mkdir -p "$(dirname "$HB_CONFIG")"
  # Never invent a blank Homebridge config — that would wipe plugins/accessories
  # if Config UI had not written config.json yet (or the path was wrong).
  if [[ ! -f "$HB_CONFIG" ]]; then
    echo "Homebridge config.json missing at ${HB_CONFIG}; open Config UI once first" >&2
    return 1
  fi
  # Backup before Matter enable so a bad merge can be undone.
  cp -a "$HB_CONFIG" "${HB_CONFIG}.pre-matter-link" 2>/dev/null || true
  python3 - "$HB_CONFIG" "$port" <<'PY'
import json, sys
path, port = sys.argv[1], int(sys.argv[2])
with open(path, "r", encoding="utf-8") as fh:
    data = json.load(fh)
if not isinstance(data, dict):
    data = {}
bridge = data.get("bridge")
if not isinstance(bridge, dict):
    bridge = {}
matter = bridge.get("matter")
if not isinstance(matter, dict):
    matter = {}
# Keep an existing Matter port when already set and free-ish; otherwise use pick.
if not isinstance(matter.get("port"), int) or not (1025 <= int(matter["port"]) <= 65533):
    matter["port"] = port
matter["enabled"] = True
matter["disableIpv4"] = True
bridge["matter"] = matter
data["bridge"] = bridge
with open(path, "w", encoding="utf-8") as fh:
    json.dump(data, fh, indent=4)
    fh.write("\n")
PY
}

yarbo_hb_ml_restart() {
  systemctl enable homebridge >/dev/null 2>&1 || true
  systemctl restart homebridge >/dev/null 2>&1 || systemctl start homebridge >/dev/null 2>&1 || true
}

yarbo_hb_ml_parse_logs() {
  # Prefer QR MT:… then manual 11-digit code from recent journal / logs.
  local blob=""
  if command -v journalctl >/dev/null 2>&1; then
    blob="$(journalctl -u homebridge -u homebridge.service --no-pager -n 400 2>/dev/null || true)"
  fi
  if [[ -f /var/lib/homebridge/homebridge.log ]]; then
    blob+=$'\n'"$(tail -n 400 /var/lib/homebridge/homebridge.log 2>/dev/null || true)"
  fi
  if [[ -f "$LOG_FILE" ]]; then
    blob+=$'\n'"$(tail -n 200 "$LOG_FILE" 2>/dev/null || true)"
  fi
  YARBO_HB_ML_LOG_BLOB="$blob" python3 - <<'PY'
import os, re, sys
text = os.environ.get("YARBO_HB_ML_LOG_BLOB", "")
# Prefer the last QR / manual code in the log.
mts = re.findall(r"MT:[A-Za-z0-9._\-]+", text)
if mts:
    print(mts[-1])
    raise SystemExit(0)
manuals = re.findall(
    r"Manual Pairing Code:\s*([0-9]{4}[- ]?[0-9]{3}[- ]?[0-9]{4})",
    text,
    flags=re.I,
)
if manuals:
    digits = re.sub(r"\D", "", manuals[-1])
    print(digits)
    raise SystemExit(0)
# Also catch bare 11-digit after "pairing code"
bare = re.findall(r"pairing code[^0-9]{0,40}([0-9]{11})", text, flags=re.I)
if bare:
    print(bare[-1])
    raise SystemExit(0)
raise SystemExit(1)
PY
}

yarbo_hb_ml_wait_code() {
  local i code
  for i in $(seq 1 90); do
    code="$(yarbo_hb_ml_parse_logs 2>/dev/null || true)"
    if [[ -n "$code" ]]; then
      printf '%s\n' "$code"
      return 0
    fi
    # Matter storage appearing is a weak signal Matter started; keep waiting for log code.
    if [[ -d "$HB_MATTER_DIR" ]] && compgen -G "${HB_MATTER_DIR}/*" >/dev/null 2>&1; then
      :
    fi
    sleep 1
  done
  return 1
}

yarbo_hb_ml_code_hint() {
  local code="$1"
  if [[ "$code" == MT:* ]]; then
    printf 'MT:…\n'
    return
  fi
  local digits
  digits="$(printf '%s' "$code" | tr -cd '0-9')"
  if [[ ${#digits} -ge 4 ]]; then
    printf '%s…\n' "${digits:0:4}"
  else
    printf 'set\n'
  fi
}

# Root-only: patch config, restart, extract pairing code into status file.
yarbo_hb_matter_link_prepare() {
  mkdir -p "${ROOT}/data"
  : >>"$LOG_FILE"
  yarbo_hb_ml_write "running" "Enabling Matter on Homebridge" "" "" ""

  if [[ "$(uname -s)" == "Darwin" ]]; then
    yarbo_hb_ml_write "failed" "" "Matter link from Settings is for Raspberry Pi / Linux." "" ""
    return 1
  fi

  if [[ "${EUID:-$(id -u)}" -ne 0 ]]; then
    yarbo_hb_ml_write "failed" "" "Need root to enable Homebridge Matter. Update the panel once, then tap Link Matter again." "" ""
    return 1
  fi

  if [[ ! -d /var/lib/homebridge ]] && ! command -v homebridge >/dev/null 2>&1; then
    yarbo_hb_ml_write "failed" "" "Install Homebridge first, then tap Link Matter." "" ""
    return 1
  fi

  yarbo_hb_ml_write "running" "Writing Homebridge Matter settings" "" "" ""
  if ! yarbo_hb_ml_enable_config >>"$LOG_FILE" 2>&1; then
    yarbo_hb_ml_write "failed" "" "Could not update Homebridge config.json" "" ""
    return 1
  fi

  yarbo_hb_ml_write "running" "Restarting Homebridge with Matter enabled" "" "" ""
  yarbo_hb_ml_restart >>"$LOG_FILE" 2>&1

  yarbo_hb_ml_write "running" "Waiting for Homebridge Matter pairing code" "" "" ""
  local code hint
  if ! code="$(yarbo_hb_ml_wait_code)"; then
    yarbo_hb_ml_write "failed" "" "Homebridge did not publish a Matter pairing code. Open Homebridge Config UI → Matter, or check data/homebridge-matter.log" "" ""
    return 1
  fi
  hint="$(yarbo_hb_ml_code_hint "$code")"
  yarbo_hb_ml_write "code_ready" "Matter pairing code ready" "" "$code" "$hint"
  return 0
}

if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then
  yarbo_hb_matter_link_prepare
  exit $?
fi

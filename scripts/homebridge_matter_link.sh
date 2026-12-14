#!/usr/bin/env bash
# Enable Homebridge Matter, extract pairing code, then commission into this panel.
set -u
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
mkdir -p "$ROOT/data"
LOG="$ROOT/data/homebridge-matter.log"
: >>"$LOG"

wrapper="/usr/local/sbin/yarbo-matter-setup"
prepared=0
if [[ -x "$wrapper" ]] && grep -q 'homebridge-matter-link' "$wrapper" 2>/dev/null; then
  if sudo -n "$wrapper" "$ROOT" homebridge-matter-link >>"$LOG" 2>&1; then
    prepared=1
  fi
fi

if [[ "$prepared" -ne 1 ]]; then
  # shellcheck source=scripts/lib/homebridge_matter_link.sh
  source "$ROOT/scripts/lib/homebridge_matter_link.sh"
  if [[ "${EUID:-$(id -u)}" -eq 0 ]]; then
    yarbo_hb_matter_link_prepare >>"$LOG" 2>&1 || exit 1
  elif sudo -n true 2>/dev/null; then
    # Best-effort: re-exec prepare as root via bash -c sourcing.
    if ! sudo -n bash -c "ROOT=$(printf %q "$ROOT"); source \"\$ROOT/scripts/lib/homebridge_matter_link.sh\"; yarbo_hb_matter_link_prepare" >>"$LOG" 2>&1; then
      python3 - "$ROOT/data/homebridge-matter.json" <<'PY'
import json, sys, datetime
path = sys.argv[1]
payload = {
    "state": "failed",
    "message": None,
    "error": "Need root to enable Homebridge Matter. Update the panel once (Settings → Panel updates), then tap Link Matter again.",
    "pairing_code": None,
    "code_hint": None,
    "updated_at": datetime.datetime.utcnow().replace(microsecond=0).isoformat() + "Z",
}
with open(path, "w", encoding="utf-8") as fh:
    json.dump(payload, fh, separators=(",", ":"))
    fh.write("\n")
PY
      exit 1
    fi
  else
    python3 - "$ROOT/data/homebridge-matter.json" <<'PY'
import json, sys, datetime
path = sys.argv[1]
payload = {
    "state": "failed",
    "message": None,
    "error": "Need root to enable Homebridge Matter. Update the panel once, then tap Link Matter again.",
    "pairing_code": None,
    "code_hint": None,
    "updated_at": datetime.datetime.utcnow().replace(microsecond=0).isoformat() + "Z",
}
with open(path, "w", encoding="utf-8") as fh:
    json.dump(payload, fh, separators=(",", ":"))
    fh.write("\n")
PY
    exit 1
  fi
fi

# Commission into the panel Matter fabric (no root required).
if [[ -x "$(command -v php 2>/dev/null || true)" ]] || command -v php >/dev/null 2>&1; then
  php "$ROOT/scripts/homebridge_matter_commission.php" "$ROOT" >>"$LOG" 2>&1
  exit $?
fi
echo "php not found; cannot commission Homebridge Matter into the panel" >>"$LOG"
exit 1

#!/usr/bin/env bash
# Start / install Homebridge, update Node.js, or upgrade the apt package (Settings → Home).
set -u
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

job="${1:-setup}"
if [[ "$job" == "update-node" || "${YARBO_HB_JOB:-}" == "update-node" ]]; then
  job="update-node"
elif [[ "$job" == "upgrade" || "${YARBO_HB_JOB:-}" == "upgrade" ]]; then
  job="upgrade"
else
  job="setup"
fi

wrapper="/usr/local/sbin/yarbo-matter-setup"
wrapper_cmd="homebridge"
[[ "$job" == "update-node" ]] && wrapper_cmd="homebridge-update-node"
[[ "$job" == "upgrade" ]] && wrapper_cmd="homebridge-upgrade"

# Prefer the passwordless matter wrapper once it knows this subcommand
# (refreshed by Panel updates). An older wrapper ignores unknown cmds and may run
# full Matter setup instead — only trust it when the binary mentions the command.
if [[ -x "$wrapper" ]] && grep -q "$wrapper_cmd" "$wrapper" 2>/dev/null; then
  if sudo -n "$wrapper" "$ROOT" "$wrapper_cmd"; then
    if [[ "$job" == "update-node" ]]; then
      if [[ -f "$ROOT/data/homebridge-node.json" ]] \
        && grep -Eq '"state":"(done|failed)"' "$ROOT/data/homebridge-node.json" 2>/dev/null; then
        exit 0
      fi
    elif [[ "$job" == "upgrade" ]]; then
      if [[ -f "$ROOT/data/homebridge-package.json" ]] \
        && grep -Eq '"state":"(done|failed)"' "$ROOT/data/homebridge-package.json" 2>/dev/null; then
        exit 0
      fi
    else
      if [[ -f "$ROOT/data/homebridge-setup.json" ]]; then
        if grep -Eq '"state":"(done|running)"' "$ROOT/data/homebridge-setup.json" 2>/dev/null; then
          exit 0
        fi
      fi
      if command -v ss >/dev/null 2>&1 && ss -ltn "( sport = :8581 )" 2>/dev/null | grep -q ':8581'; then
        exit 0
      fi
    fi
  fi
fi

if [[ "$job" == "update-node" ]]; then
  export YARBO_HB_JOB=update-node
  exec bash "$ROOT/scripts/lib/homebridge.sh" "$ROOT" update-node
fi
if [[ "$job" == "upgrade" ]]; then
  export YARBO_HB_JOB=upgrade
  exec bash "$ROOT/scripts/lib/homebridge.sh" "$ROOT" upgrade
fi
exec bash "$ROOT/scripts/lib/homebridge.sh" "$ROOT"

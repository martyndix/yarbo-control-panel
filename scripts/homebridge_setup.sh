#!/usr/bin/env bash
# Start / install Homebridge without a terminal (Settings → Home).
set -u
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

wrapper="/usr/local/sbin/yarbo-matter-setup"
# Prefer the passwordless matter wrapper once it knows the homebridge subcommand
# (refreshed by Panel updates). An older wrapper ignores "homebridge" and may run
# full Matter setup instead — only trust it when the binary mentions homebridge.
if [[ -x "$wrapper" ]] && grep -q 'homebridge' "$wrapper" 2>/dev/null; then
  if sudo -n "$wrapper" "$ROOT" homebridge; then
    # Confirm install/start actually happened (status file or Config UI port).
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

exec bash "$ROOT/scripts/lib/homebridge.sh" "$ROOT"

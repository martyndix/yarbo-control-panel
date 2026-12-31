#!/usr/bin/env bash
# Offline smoke test for scripts/pi_sd_rescue_mac.sh (fake SD tree, no real card).
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SCRIPT="$ROOT/scripts/pi_sd_rescue_mac.sh"
FAKE="$(mktemp -d /tmp/yarbo-fake-sd.XXXXXX)"
OUT="$(mktemp -d /tmp/yarbo-rescue-out.XXXXXX)"
trap 'rm -rf "$FAKE" "$OUT"' EXIT

mkdir -p "$FAKE/home/pi/yarbo/data/matter-server" "$FAKE/home/pi/yarbo/data/home-backups"
cat >"$FAKE/home/pi/yarbo/config.php" <<'PHP'
<?php return ['yarbo' => ['email' => 'a@b.c']];
PHP
cat >"$FAKE/home/pi/yarbo/data/home.json" <<'JSON'
{
  "names": {"unifi:door:1": "Front"},
  "room_defs": {"r1": {"id": "r1", "name": "Hall"}},
  "rooms": {"unifi:door:1": "r1"},
  "group_defs": {},
  "groups": {},
  "scenes": {},
  "paper": {},
  "hidden": [],
  "device_order": ["unifi:door:1"],
  "last_devices": [{"id": "unifi:door:1", "name": "Front", "kind": "door"}]
}
JSON
cat >"$FAKE/home/pi/yarbo/data/home-automations.json" <<'JSON'
{"automations": [{"id": "a1", "name": "Demo"}]}
JSON
cat >"$FAKE/home/pi/yarbo/data/vestaboard-config.json" <<'JSON'
{"api_key":"secret-key","date_messages":[{"date":"2027-02-01","codes":[[8,5]],"yearly":true}]}
JSON
echo '{}' >"$FAKE/home/pi/yarbo/data/unifi-config.json"
echo '{}' >"$FAKE/home/pi/yarbo/data/tahoma.json"
echo '{"nodes":[]}' >"$FAKE/home/pi/yarbo/data/matter-server/chip.json"
echo 'noise' >"$FAKE/home/pi/yarbo/data/panel.log"
mkdir -p "$FAKE/home/pi/yarbo/public"
: >"$FAKE/home/pi/yarbo/public/index.php"

chmod +x "$SCRIPT"
"$SCRIPT" --out "$OUT" "$FAKE/home/pi/yarbo"

test -f "$OUT/config.php"
test -f "$OUT/data/home.json"
test -f "$OUT/data/tahoma.json"
test -f "$OUT/data/matter-server/chip.json"
test -f "$OUT/yarbo-home-backup.json"
test -f "$OUT/NEXT-STEPS.txt"
test ! -f "$OUT/data/panel.log"

python3 - <<PY
import json
from pathlib import Path
b = json.loads(Path("$OUT/yarbo-home-backup.json").read_text())
assert b["kind"] == "yarbo-home-backup", b
assert b["home"]["names"]["unifi:door:1"] == "Front"
assert "automations" in b
assert b["vestaboard_date_messages"][0]["date"] == "2027-02-01", b
assert b["vestaboard_date_messages"][0]["yearly"] is True, b
assert "secret-key" not in Path("$OUT/yarbo-home-backup.json").read_text()
print("backup ok")
PY

# Also finds panel under a fake Linux root mount point.
OUT2="$(mktemp -d /tmp/yarbo-rescue-out2.XXXXXX)"
trap 'rm -rf "$FAKE" "$OUT" "$OUT2"' EXIT
"$SCRIPT" --out "$OUT2" "$FAKE"
test -f "$OUT2/config.php"
test -f "$OUT2/yarbo-home-backup.json"

grep -q 'pi_sd_rescue_mac' "$ROOT/deploy/pi-sd/README.md"
grep -q '## \[5.0.226\]' "$ROOT/CHANGELOG.md"

echo "test_pi_sd_rescue_mac.sh ok"

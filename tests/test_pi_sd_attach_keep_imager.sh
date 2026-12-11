#!/usr/bin/env bash
# Ensure pi_sd_attach_boot.sh keeps Imager user-data (v2 path).
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SCRIPT="$ROOT/scripts/pi_sd_attach_boot.sh"
BOOT="$(mktemp -d /tmp/yarbo-bootfs.XXXXXX)"
KIT="$(mktemp -d /tmp/yarbo-kit.XXXXXX)"
trap 'rm -rf "$BOOT" "$KIT"' EXIT

mkdir -p "$KIT"
cat >"$KIT/yarbo-bootstrap.sh" <<'EOF'
#!/bin/bash
echo bootstrap
EOF
chmod +x "$KIT/yarbo-bootstrap.sh"
echo fake >"$KIT/yarbo-panel.tgz"
cat >"$KIT/user-data" <<'EOF'
#cloud-config
hostname: yarbo
# kit-only template marker
# Raspberry Pi OS (Bookworm+) first-boot cloud-init for Yarbo Control Panel recovery.
EOF
echo 'instance-id: kit' >"$KIT/meta-data"
echo 'kit readme' >"$KIT/README.md"
echo 'copy' >"$KIT/COPY-TO-BOOT.txt"

# Fake Imager v2 bootfs: user-data + network-config, no firstrun.sh
cat >"$BOOT/user-data" <<'EOF'
#cloud-config
hostname: mypi
manage_etc_hosts: true
users:
  - name: admin
    groups: users,sudo
    shell: /bin/bash
    lock_passwd: false
ssh_pwauth: true
EOF
cat >"$BOOT/network-config" <<'EOF'
version: 2
wifis:
  wlan0:
    dhcp4: true
EOF

YARBO_SD_KIT="$KIT" bash "$SCRIPT" "$BOOT"

test -f "$BOOT/yarbo-bootstrap.sh"
test -f "$BOOT/yarbo-panel.tgz"
test -f "$BOOT/user-data.imager.bak"
grep -q 'name: admin' "$BOOT/user-data"
grep -q 'YarboPiSdKit\|yarbo-bootstrap' "$BOOT/user-data"
grep -q 'multipart/mixed' "$BOOT/user-data"
grep -q 'wlan0' "$BOOT/network-config"
# Must not be kit-only hostname-only template
! grep -q 'first-boot cloud-init for Yarbo Control Panel recovery' "$BOOT/user-data"

# Second run is idempotent / leave alone
YARBO_SD_KIT="$KIT" bash "$SCRIPT" "$BOOT"
grep -q 'name: admin' "$BOOT/user-data"

grep -q '## \[5.0.228\]' "$ROOT/CHANGELOG.md"
echo "test_pi_sd_attach_keep_imager.sh ok"

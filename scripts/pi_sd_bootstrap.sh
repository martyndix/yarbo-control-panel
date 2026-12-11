#!/usr/bin/env bash
# First-boot / recovery installer for a fresh Raspberry Pi OS card.
# Invoked by cloud-init (deploy/pi-sd/user-data) or manually:
#   sudo bash /boot/firmware/yarbo-bootstrap.sh
#   sudo bash scripts/pi_sd_bootstrap.sh
set -euo pipefail

MARKER="${YARBO_BOOTSTRAP_MARKER:-/var/lib/yarbo-sd-bootstrap.done}"
LOG="${YARBO_BOOTSTRAP_LOG:-/var/log/yarbo-sd-bootstrap.log}"
PANEL_DIR="${YARBO_PANEL_DIR:-}"
BOOT_FW=""
for candidate in /boot/firmware /boot; do
  if [[ -d "$candidate" ]]; then
    BOOT_FW="$candidate"
    break
  fi
done

mkdir -p "$(dirname "$LOG")" "$(dirname "$MARKER")"
exec > >(tee -a "$LOG") 2>&1

echo "==== Yarbo SD bootstrap $(date -Is) ===="

if [[ -f "$MARKER" && "${YARBO_BOOTSTRAP_FORCE:-0}" != "1" ]]; then
  echo "Already completed ($MARKER). Set YARBO_BOOTSTRAP_FORCE=1 to re-run."
  exit 0
fi

if [[ "${EUID}" -ne 0 ]]; then
  echo "ERROR: run as root (sudo)." >&2
  exit 1
fi

OWNER="${SUDO_USER:-}"
if [[ -z "$OWNER" || "$OWNER" == "root" ]]; then
  # Prefer the interactive desktop/ssh user created by Imager / cloud-init.
  if id -u pi >/dev/null 2>&1; then
    OWNER=pi
  else
    OWNER="$(getent passwd | awk -F: '$3>=1000 && $1!="nobody"{print $1; exit}')"
  fi
fi
if [[ -z "$OWNER" ]] || ! id -u "$OWNER" >/dev/null 2>&1; then
  echo "ERROR: could not find a non-root owner user." >&2
  exit 1
fi
HOME_DIR="$(getent passwd "$OWNER" | cut -d: -f6)"
if [[ -z "$PANEL_DIR" ]]; then
  PANEL_DIR="${HOME_DIR}/yarbo"
fi

echo "Owner: $OWNER  Panel: $PANEL_DIR"

export DEBIAN_FRONTEND=noninteractive

echo "==> Waiting for network (up to 3 minutes)"
ok=0
for _ in $(seq 1 36); do
  if ping -c1 -W2 1.1.1.1 >/dev/null 2>&1 || ping -c1 -W2 8.8.8.8 >/dev/null 2>&1; then
    ok=1
    break
  fi
  # Link may be up before DNS/gateway — also accept a default route.
  if ip route show default 2>/dev/null | grep -q .; then
    ok=1
    break
  fi
  sleep 5
done
if [[ "$ok" -ne 1 ]]; then
  echo "WARNING: no internet yet — will still try apt/git; plug Ethernet if this fails."
fi

echo "==> Base packages"
apt-get update -qq
apt-get install -y git ca-certificates curl

install_from_tarball() {
  local tgz="$1"
  echo "==> Installing panel from $tgz"
  rm -rf "$PANEL_DIR"
  mkdir -p "$PANEL_DIR"
  tar -xzf "$tgz" -C "$PANEL_DIR" --strip-components=1
  chown -R "${OWNER}:${OWNER}" "$PANEL_DIR"
}

install_from_git() {
  local repo="${YARBO_GIT_URL:-https://github.com/martyndix/yarbo-control-panel.git}"
  local branch="${YARBO_GIT_BRANCH:-main}"
  local staging
  # Clone as root into a home-dir staging path, then chown — avoids Permission denied
  # when sudo -u OWNER cannot create a work tree under /tmp on some Pi images.
  staging="${HOME_DIR}/yarbo.git-stage.$$"
  rm -rf "$staging"
  echo "==> Cloning $repo ($branch) → $PANEL_DIR"
  if ! git clone --depth 1 --branch "$branch" "$repo" "$staging"; then
    rm -rf "$staging"
    return 1
  fi
  rm -rf "$PANEL_DIR"
  mv "$staging" "$PANEL_DIR"
  chown -R "${OWNER}:${OWNER}" "$PANEL_DIR"
}

# Prefer a real git clone whenever GitHub is reachable so Settings → Updates works.
# The bootfs tarball is only an offline / no-network fallback (no .git → no web updates).
TGZ=""
for candidate in \
  "${BOOT_FW}/yarbo-panel.tgz" \
  "${BOOT_FW}/yarbo-control-panel.tgz" \
  "/boot/firmware/yarbo-panel.tgz" \
  "/boot/yarbo-panel.tgz"
do
  if [[ -n "$candidate" && -f "$candidate" ]]; then
    TGZ="$candidate"
    break
  fi
done

GIT_OK=0
if install_from_git; then
  GIT_OK=1
else
  echo "WARNING: git clone failed — will try bootfs tarball if present."
fi

if [[ "$GIT_OK" -ne 1 ]]; then
  if [[ -n "$TGZ" ]]; then
    install_from_tarball "$TGZ"
    echo "WARNING: installed from tarball (no .git). After network works, run:"
    echo "  sudo bash ${PANEL_DIR}/scripts/pi_enable_git_updates.sh"
    echo "  (or: curl -fsSL https://raw.githubusercontent.com/martyndix/yarbo-control-panel/main/scripts/pi_enable_git_updates.sh | sudo bash -s -- ${PANEL_DIR})"
  else
    echo "ERROR: git clone failed and no yarbo-panel.tgz on the boot partition." >&2
    exit 1
  fi
fi

echo "==> Running panel installer (apt + systemd + Matter)"
cd "$PANEL_DIR"
chmod +x scripts/install.sh scripts/pi_sd_bootstrap.sh 2>/dev/null || true
sudo -u "$OWNER" -H true
# install.sh --deps must be root; it re-enters as SUDO_USER for composer.
SUDO_USER="$OWNER" ./scripts/install.sh --deps

HOSTNAME_WANTED="${YARBO_HOSTNAME:-yarbo}"
if [[ -n "$HOSTNAME_WANTED" ]]; then
  echo "==> Hostname → $HOSTNAME_WANTED"
  hostnamectl set-hostname "$HOSTNAME_WANTED" 2>/dev/null || echo "$HOSTNAME_WANTED" >/etc/hostname
  if grep -qE '^127\.0\.1\.1' /etc/hosts 2>/dev/null; then
    sed -i "s/^127\\.0\\.1\\.1.*/127.0.1.1\t${HOSTNAME_WANTED}/" /etc/hosts || true
  else
    echo -e "127.0.1.1\t${HOSTNAME_WANTED}" >>/etc/hosts
  fi
fi

# Optional: enable SSH if Imager did not (safe for LAN recovery).
if command -v systemctl >/dev/null 2>&1; then
  systemctl enable ssh >/dev/null 2>&1 || systemctl enable sshd >/dev/null 2>&1 || true
  systemctl start ssh >/dev/null 2>&1 || systemctl start sshd >/dev/null 2>&1 || true
fi

IP="$(hostname -I 2>/dev/null | awk '{print $1}')"
echo "$IP" >"${PANEL_DIR}/data/sd-bootstrap-ip.txt" 2>/dev/null || true
chown "${OWNER}:${OWNER}" "${PANEL_DIR}/data/sd-bootstrap-ip.txt" 2>/dev/null || true

date -Is >"$MARKER"
echo "==== Bootstrap complete $(date -Is) ===="
echo "Panel: http://${IP:-<pi-ip>}:8080"
echo "Log:   $LOG"
echo ""
echo "NEXT (in the browser Settings): Yarbo login, UniFi, Home Matter — Matter fabric"
echo "and home.json from the old SD are NOT on this card unless you restored a backup."

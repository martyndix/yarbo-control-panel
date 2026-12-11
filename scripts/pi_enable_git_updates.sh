#!/usr/bin/env bash
# Convert a tarball / zip panel install into a git clone so Settings → Updates works.
# Keeps config.php and data/ (logins, Home, Matter fabric).
#
# Usage (on the Pi):
#   cd ~/yarbo && sudo bash scripts/pi_enable_git_updates.sh
# Or without an existing tree:
#   curl -fsSL https://raw.githubusercontent.com/martyndix/yarbo-control-panel/main/scripts/pi_enable_git_updates.sh \
#     | sudo bash -s -- /home/admin/yarbo
set -euo pipefail

REPO_URL="${YARBO_GIT_URL:-https://github.com/martyndix/yarbo-control-panel.git}"
BRANCH="${YARBO_GIT_BRANCH:-main}"

if [[ "${EUID}" -ne 0 ]]; then
  echo "ERROR: run as root (sudo)." >&2
  exit 1
fi

OWNER="${SUDO_USER:-}"
if [[ -z "$OWNER" || "$OWNER" == "root" ]]; then
  if id -u admin >/dev/null 2>&1; then
    OWNER=admin
  elif id -u pi >/dev/null 2>&1; then
    OWNER=pi
  else
    OWNER="$(getent passwd | awk -F: '$3>=1000 && $1!="nobody"{print $1; exit}')"
  fi
fi
HOME_DIR="$(getent passwd "$OWNER" | cut -d: -f6)"
PANEL_DIR="${1:-${YARBO_PANEL_DIR:-}}"
if [[ -z "$PANEL_DIR" ]]; then
  PANEL_DIR="${HOME_DIR}/yarbo"
fi

echo "==== Enable git updates $(date -Is) ===="
echo "Owner: $OWNER"
echo "Panel: $PANEL_DIR"

if [[ -d "${PANEL_DIR}/.git" ]]; then
  echo "Already a git clone — nothing to do."
  echo "Try Settings → Panel updates → Check for updates."
  exit 0
fi

apt-get update -qq >/dev/null 2>&1 || true
apt-get install -y -qq git ca-certificates >/dev/null 2>&1 || true
if ! command -v git >/dev/null 2>&1; then
  echo "ERROR: git is not installed." >&2
  exit 1
fi

STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
BACKUP="${PANEL_DIR}.pre-git-${STAMP}"
# Stage under the owner's home (writable) and clone as root, then chown.
# Avoid sudo -u git clone into /tmp — some Pi images deny that with Permission denied.
CLONE_TMP="${HOME_DIR}/yarbo.git-stage-${STAMP}"
cleanup() {
  rm -rf "$CLONE_TMP"
}
trap cleanup EXIT
rm -rf "$CLONE_TMP"

echo "==> Stopping panel services"
systemctl stop yarbo-panel 2>/dev/null || true
systemctl stop yarbo-mqtt-agent 2>/dev/null || true
# Matter container is left running so fabric state on disk stays consistent.

echo "==> Cloning ${REPO_URL} (${BRANCH})"
git clone --depth 1 --branch "$BRANCH" "$REPO_URL" "$CLONE_TMP"
chown -R "${OWNER}:${OWNER}" "$CLONE_TMP"

if [[ -d "$PANEL_DIR" ]]; then
  echo "==> Backing up current tree → $BACKUP"
  mv "$PANEL_DIR" "$BACKUP"
  chown -R "${OWNER}:${OWNER}" "$BACKUP" 2>/dev/null || true
else
  echo "==> No existing panel at $PANEL_DIR (fresh clone)"
fi

echo "==> Installing clone at $PANEL_DIR"
mv "$CLONE_TMP" "$PANEL_DIR"
# trap still references CLONE_TMP; clear so cleanup is a no-op after successful move
CLONE_TMP=""
chown -R "${OWNER}:${OWNER}" "$PANEL_DIR"

if [[ -d "$BACKUP" ]]; then
  echo "==> Restoring config.php + data/ from backup"
  if [[ -f "${BACKUP}/config.php" ]]; then
    cp -a "${BACKUP}/config.php" "${PANEL_DIR}/config.php"
    chown "${OWNER}:${OWNER}" "${PANEL_DIR}/config.php"
  fi
  if [[ -d "${BACKUP}/data" ]]; then
    mkdir -p "${PANEL_DIR}/data"
    # Prefer existing live data over empty clone placeholders.
    rsync -a "${BACKUP}/data/" "${PANEL_DIR}/data/"
    chown -R "${OWNER}:${OWNER}" "${PANEL_DIR}/data"
  fi
  # Keep vendor/.venv if present so the panel comes back faster.
  if [[ -d "${BACKUP}/vendor" && ! -d "${PANEL_DIR}/vendor" ]]; then
    rsync -a "${BACKUP}/vendor/" "${PANEL_DIR}/vendor/"
    chown -R "${OWNER}:${OWNER}" "${PANEL_DIR}/vendor"
  fi
  if [[ -d "${BACKUP}/.venv" && ! -d "${PANEL_DIR}/.venv" ]]; then
    rsync -a "${BACKUP}/.venv/" "${PANEL_DIR}/.venv/"
    chown -R "${OWNER}:${OWNER}" "${PANEL_DIR}/.venv"
  fi
fi

echo "==> Running panel installer (keeps systemd + deps)"
cd "$PANEL_DIR"
chmod +x scripts/*.sh 2>/dev/null || true
SUDO_USER="$OWNER" ./scripts/install.sh

echo "==> Starting panel"
systemctl start yarbo-panel 2>/dev/null || true

IP="$(hostname -I 2>/dev/null | awk '{print $1}')"
echo "==== Done $(date -Is) ===="
echo "Panel is a git clone — Settings → Panel updates should work."
echo "Open: http://${IP:-<pi-ip>}:8080"
echo "Backup of the old tree (safe to delete later): $BACKUP"

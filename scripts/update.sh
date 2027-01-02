#!/usr/bin/env bash
# Yarbo Control Panel — pull latest code, refresh dependencies, restart service
#
# Usage:
#   ./scripts/update.sh              Update to latest origin/main
#   ./scripts/update.sh --check-only Report if updates are available (no changes)
#   ./scripts/update.sh --rollback   Restore the previous panel version (logins stay)
#
set -euo pipefail

# Prefer the real clone path when this script was copied under data/ so git
# cannot splice the running file mid-update.
if [[ -n "${YARBO_PANEL_ROOT:-}" && -d "${YARBO_PANEL_ROOT}/scripts" ]]; then
  ROOT="$YARBO_PANEL_ROOT"
else
  ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
fi
cd "$ROOT"

SERVICE_NAME="yarbo-panel"
BRANCH="${YARBO_PANEL_BRANCH:-main}"
CHECK_ONLY=false
ROLLBACK=false
STEPS=()
STATUS_FILE="${ROOT}/data/update-status.json"
LOCK_FILE="${ROOT}/data/.update-running"
UPDATE_LOCK_ACTIVE=false

for arg in "$@"; do
  case "$arg" in
    --check-only) CHECK_ONLY=true ;;
    --rollback) ROLLBACK=true ;;
    -h|--help)
      echo "Usage: ./scripts/update.sh [--check-only|--rollback]"
      exit 0
      ;;
  esac
done

# Keep the update on half of the CPU cores at low priority so the house keeps running.
if ! $CHECK_ONLY && [[ "${EUID}" -ne 0 && "${YARBO_HEADROOM:-}" != "1" && -f "${ROOT}/scripts/headroom.py" ]] \
  && command -v python3 >/dev/null 2>&1; then
  export YARBO_HEADROOM=1
  exec python3 "${ROOT}/scripts/headroom.py" --profile update --root "${ROOT}" --label "Panel update" \
    -- bash "${ROOT}/scripts/update.sh" "$@"
fi

# Trim fat AirPlay logs / stuck player state before git work so a stalled Pi can update.
if [[ -f "${ROOT}/scripts/panel_recover_speed.sh" ]]; then
  bash "${ROOT}/scripts/panel_recover_speed.sh" >/dev/null 2>&1 || true
fi

write_status() {
  local state="$1"
  local message="${2:-}"
  local error="${3:-}"
  mkdir -p "${ROOT}/data"
  php -r 'file_put_contents($argv[1], json_encode([
    "state" => $argv[2],
    "message" => $argv[3] !== "" ? $argv[3] : null,
    "error" => $argv[4] !== "" ? $argv[4] : null,
    "updated_at" => gmdate("c"),
  ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");' \
    "$STATUS_FILE" "$state" "$message" "$error"
}

acquire_update_lock() {
  if [[ -f "$LOCK_FILE" ]]; then
    local age=$(( $(date +%s) - $(stat -c %Y "$LOCK_FILE" 2>/dev/null || stat -f %m "$LOCK_FILE") ))
    if (( age < 900 )); then
      write_status "failed" "" "Another update is already running"
      exit 1
    fi
    rm -f "$LOCK_FILE"
  fi
  mkdir -p "${ROOT}/data"
  touch "$LOCK_FILE"
  UPDATE_LOCK_ACTIVE=true
  write_status "running" "Preparing update"
}

release_update_lock() {
  if $UPDATE_LOCK_ACTIVE; then
    rm -f "$LOCK_FILE"
    UPDATE_LOCK_ACTIVE=false
  fi
}

cleanup_update_lock() {
  release_update_lock
  if [[ "${YARBO_UPDATE_FROM_COPY:-}" == "1" ]]; then
    rm -f "${ROOT}/data/.update-script-copy"
  fi
}

fail() {
  local message="$1"
  if $UPDATE_LOCK_ACTIVE; then
    write_status "failed" "" "$message"
  fi
  php -r 'echo json_encode([
    "ok" => false,
    "error" => $argv[1],
    "steps" => array_values(array_filter(explode("\n", $argv[2]))),
  ], JSON_UNESCAPED_SLASHES) . "\n";' "$message" "$(printf '%s\n' "${STEPS[@]}")"
  exit 1
}

step() {
  STEPS+=("$1")
}

run_owner() {
  if [[ -n "${SUDO_USER:-}" && "${EUID}" -eq 0 ]]; then
    sudo -u "${SUDO_USER}" -H bash -c "cd '$ROOT' && $*"
  else
    bash -c "cd '$ROOT' && $*"
  fi
}

# Earlier sudo git/update left root-owned files under .git — admin then cannot fetch.
ensure_git_owner() {
  local owner=""
  if [[ -n "${SUDO_USER:-}" && "${EUID}" -eq 0 ]]; then
    owner="${SUDO_USER}"
  elif [[ "${EUID}" -ne 0 ]]; then
    owner="$(id -un)"
  else
    return 0
  fi
  if [[ -z "$owner" || ! -d "${ROOT}/.git" ]]; then
    return 0
  fi
  # Only fix when something under .git is not owned by the panel user.
  if find "${ROOT}/.git" ! -user "$owner" -print -quit 2>/dev/null | grep -q .; then
    if [[ "${EUID}" -eq 0 ]]; then
      chown -R "${owner}:${owner}" "${ROOT}/.git" 2>/dev/null || chown -R "${owner}" "${ROOT}/.git" || true
      step "Fixed .git ownership for ${owner}"
    else
      fail "git objects are owned by root. Run: sudo chown -R ${owner}:${owner} ${ROOT}/.git && sudo bash ${ROOT}/scripts/update.sh"
    fi
  fi
}

if [[ ! -d .git ]]; then
  fail "This folder is not a git clone. Reinstall with: git clone https://github.com/martyndix/yarbo-control-panel.git"
fi

if ! command -v git >/dev/null 2>&1; then
  fail "git is not installed"
fi

ensure_git_owner

CURRENT="$(git rev-parse HEAD)"
CURRENT_SHORT="$(git rev-parse --short HEAD)"
step "Current commit: ${CURRENT_SHORT}"

if ! git remote get-url origin >/dev/null 2>&1; then
  fail "No git remote named origin configured"
fi

step "Fetching origin/${BRANCH}"
# '+' updates origin/main even after a rewritten GitHub history (force-push / replaced tag).
# Prefer HTTP/1.1 on retry — some Pis stall on HTTP/2 to GitHub. Capture stderr for the UI.
# Always fetch as the panel user so sudo updates do not recreate root-owned objects.
fetch_origin() {
  local cfg=""
  if [[ "${1:-}" == "http11" ]]; then
    cfg="-c http.version=HTTP/1.1 "
  fi
  # Drop --quiet so a failure can include the real reason (DNS, TLS, proxy).
  run_owner "${cfg}git fetch --prune origin '+refs/heads/${BRANCH}:refs/remotes/origin/${BRANCH}'" 2>&1
}

FETCH_OUT=""
FETCH_OK=false
if FETCH_OUT="$(fetch_origin 2>&1)"; then
  FETCH_OK=true
else
  sleep 2
  if FETCH_OUT="$(fetch_origin http11 2>&1)"; then
    FETCH_OK=true
    step "Fetched with HTTP/1.1 after retry"
  fi
fi
if ! $FETCH_OK; then
  DETAIL="$(printf '%s' "$FETCH_OUT" | tr '\n' ' ' | sed 's/[[:space:]]\+/ /g' | cut -c1-180)"
  if [[ -n "$DETAIL" ]]; then
    fail "git fetch failed: ${DETAIL}"
  fi
  fail "git fetch failed (Pi cannot reach GitHub — check internet/DNS, or SSH: sudo chown -R \"\$USER\":\"\$USER\" ~/yarbo/.git && sudo bash ~/yarbo/scripts/update.sh)"
fi

REMOTE_REF="origin/${BRANCH}"
if ! git rev-parse --verify "${REMOTE_REF}" >/dev/null 2>&1; then
  fail "Remote branch ${REMOTE_REF} not found"
fi

REMOTE="$(git rev-parse "${REMOTE_REF}")"
REMOTE_SHORT="$(git rev-parse --short "${REMOTE_REF}")"
BEHIND=false
if [[ "$CURRENT" != "$REMOTE" ]]; then
  BEHIND=true
fi

CHANGELOG_VERSION=""
if [[ -f CHANGELOG.md ]]; then
  CHANGELOG_VERSION="$(grep '^## \[' CHANGELOG.md | grep -v '\[Unreleased\]' | head -n1 | sed 's/^## \[\([^]]*\)\].*/\1/' || true)"
fi

SYSTEMD_ACTIVE=false
SYSTEMD_UNIT=false
if command -v systemctl >/dev/null 2>&1 && systemctl cat "${SERVICE_NAME}.service" >/dev/null 2>&1; then
  SYSTEMD_UNIT=true
  if systemctl is-active --quiet "${SERVICE_NAME}" 2>/dev/null; then
    SYSTEMD_ACTIVE=true
  fi
fi

if $CHECK_ONLY; then
  php -r 'echo json_encode([
    "ok" => true,
    "check_only" => true,
    "current_commit" => $argv[1],
    "current_commit_short" => $argv[2],
    "remote_commit" => $argv[3],
    "remote_commit_short" => $argv[4],
    "update_available" => $argv[5] === "true",
    "changelog_version" => $argv[6] !== "" ? $argv[6] : null,
    "systemd_active" => $argv[7] === "true",
    "steps" => array_values(array_filter(explode("\n", $argv[8]))),
  ], JSON_UNESCAPED_SLASHES) . "\n";' \
    "$CURRENT" "$CURRENT_SHORT" "$REMOTE" "$REMOTE_SHORT" "$($BEHIND && echo true || echo false)" \
    "$CHANGELOG_VERSION" "$($SYSTEMD_ACTIVE && echo true || echo false)" "$(printf '%s\n' "${STEPS[@]}")"
  exit 0
fi

preserve_local_settings() {
  local name
  CREDENTIAL_FILES=(
    powerwall-config.json
    tesla-fleet-private.pem
    lymow-config.json
    lymow-cloud.json
    unifi-config.json
    vestaboard-config.json
    hub-config.json
    cloud-config.json
    home.json
    home.json.bak
    home.json.bak.1
    home-automations.json
    home-automations-state.json
    papermono-devices.json
    papermono-devices.json.bak
    paper-remote.json
    robot-name.json
    rain-config.json
  )
  PRESERVE_DIR="${ROOT}/data/.update-preserve"
  rm -rf "${PRESERVE_DIR}"
  mkdir -p "${PRESERVE_DIR}"
  PRESERVED=0
  for name in "${CREDENTIAL_FILES[@]}"; do
    if [[ -f "${ROOT}/data/${name}" ]]; then
      cp -a "${ROOT}/data/${name}" "${PRESERVE_DIR}/${name}"
      PRESERVED=$((PRESERVED + 1))
    fi
  done
  if [[ -d "${ROOT}/data/home-backups" ]]; then
    cp -a "${ROOT}/data/home-backups" "${PRESERVE_DIR}/home-backups"
    PRESERVED=$((PRESERVED + 1))
  fi
  TESLA_PUB="${ROOT}/public/.well-known/appspecific/com.tesla.3p.public-key.pem"
  if [[ -f "$TESLA_PUB" ]]; then
    mkdir -p "${PRESERVE_DIR}/tesla-well-known"
    cp -a "$TESLA_PUB" "${PRESERVE_DIR}/tesla-well-known/"
    PRESERVED=$((PRESERVED + 1))
  fi
  step "Preserved ${PRESERVED} local setting files"
}

restore_local_settings() {
  mkdir -p "${ROOT}/data"
  if [[ -d "${PRESERVE_DIR}" ]]; then
    local f
    for f in "${PRESERVE_DIR}"/*; do
      [[ -f "$f" ]] || continue
      cp -a "$f" "${ROOT}/data/$(basename "$f")"
    done
    if [[ -f "${PRESERVE_DIR}/tesla-well-known/com.tesla.3p.public-key.pem" ]]; then
      mkdir -p "${ROOT}/public/.well-known/appspecific"
      cp -a "${PRESERVE_DIR}/tesla-well-known/com.tesla.3p.public-key.pem" \
        "${ROOT}/public/.well-known/appspecific/"
    fi
    if [[ -d "${PRESERVE_DIR}/home-backups" ]]; then
      rm -rf "${ROOT}/data/home-backups"
      cp -a "${PRESERVE_DIR}/home-backups" "${ROOT}/data/home-backups"
    fi
    rm -rf "${PRESERVE_DIR}"
  fi
  step "Restored local setting files"
}

# Restore runs from its own copy, then stops. It must not continue into the
# installer for the version it just checked out.
if $ROLLBACK; then
  if [[ "${YARBO_UPDATE_FROM_COPY:-}" != "1" ]]; then
    mkdir -p "${ROOT}/data"
    UPDATE_COPY="${ROOT}/data/.update-script-copy"
    cp "$0" "$UPDATE_COPY"
    chmod +x "$UPDATE_COPY"
    export YARBO_UPDATE_FROM_COPY=1
    export YARBO_PANEL_ROOT="$ROOT"
    exec bash "$UPDATE_COPY" "$@"
  fi
  acquire_update_lock
  trap cleanup_update_lock EXIT
  preserve_local_settings
  TARGET=""
  ROLLBACK_FILE="${ROOT}/data/panel-rollback.json"
  if [[ -f "$ROLLBACK_FILE" ]]; then
    SAVED="$(php -r '$j=json_decode((string) file_get_contents($argv[1]), true); echo is_array($j) ? (string) ($j["commit"] ?? "") : "";' "$ROLLBACK_FILE" 2>/dev/null || true)"
    if [[ -n "$SAVED" ]] && git cat-file -e "${SAVED}^{commit}" >/dev/null 2>&1; then
      TARGET="$SAVED"
      step "Restoring the version saved before the last update"
    fi
  fi
  if [[ -z "$TARGET" ]]; then
    git fetch --quiet origin tag v4.0.388 || true
    if git rev-parse --verify v4.0.388 >/dev/null 2>&1; then
      TARGET="v4.0.388"
      step "Restoring panel 4.0.388"
    fi
  fi
  if [[ -z "$TARGET" ]]; then
    fail "No previous version is available to restore"
  fi
  write_status "pulling" "Restoring the previous version"
  if ! run_owner "git reset --hard '${TARGET}'"; then
    fail "Could not restore the previous version"
  fi
  restore_local_settings
  write_status "done" "Restored the previous version. Logins and Home rooms were kept."
  if $SYSTEMD_UNIT; then
    release_update_lock
    rm -f "${ROOT}/data/.update-script-copy"
    trap - EXIT
    sudo -n systemctl restart "${SERVICE_NAME}" >/dev/null 2>&1 || true
  fi
  exit 0
fi

if ! $BEHIND; then
  STARTED=false
  # The jump onto 5.0.0 ran the previous updater, which does not know about
  # the video library. A later "already latest" click still has to install it.
  if [[ -f "${ROOT}/scripts/lib/python_sdk.sh" ]]; then
    step "Live camera library"
    if run_owner "source '${ROOT}/scripts/lib/python_sdk.sh' && install_agora_camera_sdk '${ROOT}'"; then
      step "Live camera library ready"
    else
      step "Live camera library install failed — Start live view will try again"
    fi
    if run_owner "source '${ROOT}/scripts/lib/python_sdk.sh' && repair_yarbo_status_venv '${ROOT}'"; then
      step "Yarbo status library ready"
    else
      step "Yarbo status library still needs ./scripts/install.sh"
    fi
  fi
  if $SYSTEMD_UNIT && ! $SYSTEMD_ACTIVE; then
    step "Starting systemd service ${SERVICE_NAME}"
    if sudo -n systemctl start "${SERVICE_NAME}" 2>/dev/null; then
      STARTED=true
      step "Service started"
    else
      step "Could not start automatically — run: sudo systemctl start ${SERVICE_NAME}"
    fi
  fi
  write_status "done" "Already on latest commit"
  php -r 'echo json_encode([
    "ok" => true,
    "updated" => false,
    "message" => "Already on latest commit",
    "current_commit" => $argv[1],
    "current_commit_short" => $argv[2],
    "remote_commit" => $argv[3],
    "remote_commit_short" => $argv[4],
    "update_available" => false,
    "changelog_version" => $argv[5] !== "" ? $argv[5] : null,
    "systemd_active" => $argv[6] === "true",
    "restarted" => $argv[7] === "true",
    "steps" => array_values(array_filter(explode("\n", $argv[8]))),
  ], JSON_UNESCAPED_SLASHES) . "\n";' \
    "$CURRENT" "$CURRENT_SHORT" "$REMOTE" "$REMOTE_SHORT" "$CHANGELOG_VERSION" \
    "$($SYSTEMD_ACTIVE && echo true || echo false)" "$($STARTED && echo true || echo false)" "$(printf '%s\n' "${STEPS[@]}")"
  exit 0
fi

# Run from a copy under data/ so git reset --hard cannot change this file
# while bash is still reading it.
if ! $CHECK_ONLY && [[ "${YARBO_UPDATE_FROM_COPY:-}" != "1" ]]; then
  mkdir -p "${ROOT}/data"
  UPDATE_COPY="${ROOT}/data/.update-script-copy"
  cp "$0" "$UPDATE_COPY"
  chmod +x "$UPDATE_COPY"
  export YARBO_UPDATE_FROM_COPY=1
  export YARBO_PANEL_ROOT="$ROOT"
  exec bash "$UPDATE_COPY" "$@"
fi

acquire_update_lock
trap cleanup_update_lock EXIT

# git reset --hard removes tracked files that are not on origin/main. A login
# JSON that was once `git add`ed on this Pi (even if .gitignore lists it now)
# would vanish. Copy those files aside, then put them back after git.
CREDENTIAL_FILES=(
  powerwall-config.json
  tesla-fleet-private.pem
  lymow-config.json
  lymow-cloud.json
  unifi-config.json
  vestaboard-config.json
  hub-config.json
  cloud-config.json
  home.json
  home.json.bak
  home.json.bak.1
  home-automations.json
  home-automations-state.json
  papermono-devices.json
  papermono-devices.json.bak
  paper-remote.json
  robot-name.json
  rain-config.json
)
PRESERVE_DIR="${ROOT}/data/.update-preserve"
rm -rf "${PRESERVE_DIR}"
mkdir -p "${PRESERVE_DIR}"
PRESERVED=0
for name in "${CREDENTIAL_FILES[@]}"; do
  if [[ -f "${ROOT}/data/${name}" ]]; then
    cp -a "${ROOT}/data/${name}" "${PRESERVE_DIR}/${name}"
    PRESERVED=$((PRESERVED + 1))
  fi
done
if [[ -d "${ROOT}/data/home-backups" ]]; then
  cp -a "${ROOT}/data/home-backups" "${PRESERVE_DIR}/home-backups"
  PRESERVED=$((PRESERVED + 1))
fi
TESLA_PUB="${ROOT}/public/.well-known/appspecific/com.tesla.3p.public-key.pem"
if [[ -f "$TESLA_PUB" ]]; then
  mkdir -p "${PRESERVE_DIR}/tesla-well-known"
  cp -a "$TESLA_PUB" "${PRESERVE_DIR}/tesla-well-known/"
  PRESERVED=$((PRESERVED + 1))
fi
step "Preserved ${PRESERVED} local setting files"

step "Updating to origin/${BRANCH}"
write_status "pulling" "Pulling latest code from GitHub"
mkdir -p "${ROOT}/data"
php -r 'file_put_contents($argv[1], json_encode([
  "commit" => $argv[2],
  "version" => $argv[3] !== "" ? $argv[3] : null,
  "saved_at" => gmdate("c"),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");' \
  "${ROOT}/data/panel-rollback.json" "$CURRENT" "${CHANGELOG_VERSION:-}" || true
step "Saved this version so Settings can restore it"
if ! run_owner "git merge --ff-only '${REMOTE_REF}'"; then
  step "Fast-forward failed; resetting to origin/${BRANCH}"
  if ! run_owner "git reset --hard '${REMOTE_REF}'"; then
    fail "git update failed. Resolve local changes (e.g. git stash) and try again."
  fi
fi

mkdir -p "${ROOT}/data"
if [[ -d "${PRESERVE_DIR}" ]]; then
  for f in "${PRESERVE_DIR}"/*; do
    [[ -f "$f" ]] || continue
    cp -a "$f" "${ROOT}/data/$(basename "$f")"
  done
  if [[ -f "${PRESERVE_DIR}/tesla-well-known/com.tesla.3p.public-key.pem" ]]; then
    mkdir -p "${ROOT}/public/.well-known/appspecific"
    cp -a "${PRESERVE_DIR}/tesla-well-known/com.tesla.3p.public-key.pem" \
      "${ROOT}/public/.well-known/appspecific/"
  fi
  if [[ -d "${PRESERVE_DIR}/home-backups" ]]; then
    rm -rf "${ROOT}/data/home-backups"
    cp -a "${PRESERVE_DIR}/home-backups" "${ROOT}/data/home-backups"
  fi
  rm -rf "${PRESERVE_DIR}"
fi
step "Restored local setting files"
run_owner "git rm -f --cached --ignore-unmatch -- data/powerwall-config.json data/tesla-fleet-private.pem data/lymow-config.json data/lymow-cloud.json data/unifi-config.json data/vestaboard-config.json data/hub-config.json data/cloud-config.json data/home.json data/papermono-devices.json data/paper-remote.json data/robot-name.json data/rain-config.json public/.well-known/appspecific/com.tesla.3p.public-key.pem" >/dev/null 2>&1 || true

NEW="$(git rev-parse HEAD)"
NEW_SHORT="$(git rev-parse --short HEAD)"
step "Now at commit: ${NEW_SHORT}"
if [[ -f CHANGELOG.md ]]; then
  CHANGELOG_VERSION="$(grep '^## \[' CHANGELOG.md | grep -v '\[Unreleased\]' | head -n1 | sed 's/^## \[\([^]]*\)\].*/\1/' || true)"
fi

if ! command -v composer >/dev/null 2>&1; then
  fail "composer is not installed"
fi

step "Running composer install"
write_status "composer" "Installing PHP dependencies"
if ! run_owner "composer install --no-dev --optimize-autoloader"; then
  fail "composer install failed"
fi

step "Chart.js for sensor history"
write_status "composer" "Installing Chart.js"
# shellcheck source=scripts/lib/chart_js_ensure.sh
source "${ROOT}/scripts/lib/chart_js_ensure.sh"
chmod +x "${ROOT}/scripts/lib/chart_js_ensure.sh" "${ROOT}/scripts/sensor_history.php" 2>/dev/null || true
if yarbo_ensure_chart_js "${ROOT}"; then
  step "Chart.js $(yarbo_chart_js_version) ready"
else
  step "Chart.js download failed — sensor charts need network once (retry on next update)"
fi
# Catch up a climate sample after update without waiting for the 30-minute loop.
if [[ -f "${ROOT}/scripts/sensor_history.php" ]]; then
  run_owner "php ${ROOT}/scripts/sensor_history.php --once" >/dev/null 2>&1 || true
fi

PYTHON=""
if command -v python3 >/dev/null 2>&1; then
  PYTHON=python3
elif command -v python >/dev/null 2>&1; then
  PYTHON=python
fi

if [[ -n "$PYTHON" ]]; then
  step "Lymow MQTT libraries (paho-mqtt + websocket-client)"
  write_status "composer" "Installing Lymow MQTT libraries"
  LYMOW_PY="$PYTHON"
  if [[ -x "${ROOT}/.venv/bin/python" ]]; then
    LYMOW_PY="${ROOT}/.venv/bin/python"
  fi
  if "$LYMOW_PY" -c "import paho.mqtt.client, websocket" >/dev/null 2>&1; then
    step "Lymow MQTT libraries already installed"
  elif "$LYMOW_PY" -m pip install --disable-pip-version-check --break-system-packages paho-mqtt websocket-client >/dev/null 2>&1 \
    || "$LYMOW_PY" -m pip install --disable-pip-version-check --user --break-system-packages paho-mqtt websocket-client >/dev/null 2>&1; then
    step "Lymow MQTT libraries installed"
  else
    step "Lymow MQTT pip install failed (Sign in / Test Lymow will retry)"
  fi
  step "HomePod / AirPlay sender (pyatv)"
  write_status "composer" "Installing pyatv for HomePod speakers"
  # shellcheck source=scripts/lib/homepod_deps.sh
  source "${ROOT}/scripts/lib/homepod_deps.sh"
  chmod +x "${ROOT}/scripts/panel_homepod_ensure.sh" "${ROOT}/scripts/lib/homepod_deps.sh" 2>/dev/null || true
  if yarbo_ensure_pyatv "${ROOT}"; then
    step "pyatv installed ($(yarbo_homepod_python "${ROOT}"))"
  else
    step "pyatv pip install failed — Scan for HomePods will retry (see data/homepod-agent.log)"
  fi
  step "Checking yarbo-data-sdk"
  write_status "composer" "Checking yarbo-data-sdk"
  # shellcheck source=scripts/lib/python_sdk.sh
  source "${ROOT}/scripts/lib/python_sdk.sh"
  RESOLVED="$(yarbo_resolve_python "${ROOT}" || true)"
  if [[ -n "$RESOLVED" ]] && yarbo_sdk_installed "$RESOLVED"; then
    step "yarbo-data-sdk already installed (${RESOLVED})"
  elif run_owner "source '${ROOT}/scripts/lib/python_sdk.sh' && install_yarbo_data_sdk '${PYTHON}' '${ROOT}'"; then
    step "yarbo-data-sdk installed"
  else
    step "yarbo-data-sdk install failed (run ./scripts/install.sh to retry)"
  fi
  step "Live camera library"
  write_status "composer" "Installing the live camera library"
  if run_owner "source '${ROOT}/scripts/lib/python_sdk.sh' && install_agora_camera_sdk '${ROOT}'"; then
    step "Live camera library ready"
  else
    step "Live camera library install failed — Start live view stays off until the next update"
  fi
  if run_owner "source '${ROOT}/scripts/lib/python_sdk.sh' && repair_yarbo_status_venv '${ROOT}'"; then
    step "Yarbo status library ready"
  else
    step "Yarbo status library still needs ./scripts/install.sh"
  fi
fi

step "Setting up Matter server for the Home module"
write_status "composer" "Setting up Matter server"
chmod +x "${ROOT}/scripts/pi_os_upgrade.sh" "${ROOT}/scripts/pi_fan.sh" "${ROOT}/scripts/lib/matter_server.sh" "${ROOT}/scripts/matter_setup.sh" "${ROOT}/scripts/lib/homebridge.sh" "${ROOT}/scripts/homebridge_setup.sh" "${ROOT}/scripts/lib/homebridge_matter_link.sh" "${ROOT}/scripts/homebridge_matter_link.sh" "${ROOT}/scripts/homebridge_matter_commission.php" "${ROOT}/scripts/paper_remote.sh" 2>/dev/null || true
if [[ -f "${ROOT}/scripts/lib/matter_server.sh" ]]; then
  # shellcheck source=scripts/lib/matter_server.sh
  source "${ROOT}/scripts/lib/matter_server.sh"
  # Refresh /usr/local/sbin/yarbo-matter-setup before invoking it — an old binary
  # can early-return without Thread RIO sysctls or new subcommands.
  yarbo_matter_install_wrapper
  yarbo_matter_make_storage_readable
  if sudo -n /usr/local/sbin/yarbo-matter-setup "${ROOT}" >/dev/null 2>&1; then
    step "Matter server is running"
    # Refresh leaves the new helper in place; ask it to keep Wi-Fi off on Ethernet.
    sudo -n /usr/local/sbin/yarbo-matter-setup "${ROOT}" host-wifi enforce >/dev/null 2>&1 || true
  elif yarbo_matter_setup; then
    step "Matter server is running"
  else
    step "Matter server will finish from Settings → Home if needed"
  fi
fi

step "Installing AirPlay packages (shairport-sync, avahi-daemon)"
write_status "composer" "Installing AirPlay packages"
chmod +x "${ROOT}/scripts/lib/panel_airplay.sh" "${ROOT}/scripts/panel_airplay_ensure.sh" "${ROOT}/scripts/panel_airplay_stop.sh" "${ROOT}/scripts/panel_airplay_hook.sh" "${ROOT}/scripts/panel_airplay_bridge.php" "${ROOT}/scripts/panel_airplay_metadata.php" "${ROOT}/scripts/panel_airplay_watch.sh" "${ROOT}/scripts/homepod_agent.py" "${ROOT}/scripts/lib/homepod_agent.sh" "${ROOT}/scripts/lib/homepod_deps.sh" "${ROOT}/scripts/panel_homepod_ensure.sh" "${ROOT}/scripts/unifi_protect_events.py" "${ROOT}/scripts/lib/unifi_protect_events.sh" 2>/dev/null || true
# shellcheck source=scripts/lib/panel_airplay.sh
source "${ROOT}/scripts/lib/panel_airplay.sh"
AIRPLAY_LOG="${ROOT}/data/panel-airplay.log"
mkdir -p "${ROOT}/data"
# Drop stale “Playing · AirPlay” from builds that started the talkback bridge on Start
# without a client (ffmpeg blocks on the FIFO forever and looked permanently Playing).
step "Clearing stale AirPlay playing state if needed"
php -r '
$root = $argv[1];
$stateFile = $root . "/data/unifi-radio-state.json";
$sessionFile = $root . "/data/airplay/session.json";
$cleared = false;
if (is_file($stateFile)) {
  $state = json_decode((string) file_get_contents($stateFile), true);
  if (is_array($state) && trim((string) ($state["station_id"] ?? "")) === "airplay") {
    foreach ($state["streams"] ?? [] as $row) {
      $pid = (int) ($row["pid"] ?? 0);
      if ($pid > 1) {
        posix_kill($pid, 15);
        usleep(100000);
        posix_kill($pid, 9);
      }
    }
    $state["playing"] = false;
    $state["station_id"] = null;
    $state["station_name"] = null;
    $state["station_url"] = null;
    $state["streams"] = [];
    $state["ends_at"] = null;
    file_put_contents($stateFile, json_encode($state, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
    $cleared = true;
  }
}
if (is_file($sessionFile) || $cleared) {
  @mkdir(dirname($sessionFile), 0755, true);
  file_put_contents($sessionFile, json_encode([
    "active" => false,
    "client_name" => null,
    "updated_at" => time(),
  ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
}
echo $cleared ? "cleared\n" : "ok\n";
' "${ROOT}" >/dev/null 2>&1 || true
if yarbo_airplay_installed; then
  step "AirPlay packages already installed"
else
  # Old yarbo-matter-setup binaries ignore the airplay-deps subcommand and still exit 0
  # (they re-enter Matter setup, which succeeds when Matter is already up) — so never
  # trust exit status alone; always verify the binary, then fall back to sudoers apt.
  {
    echo "==> update.sh airplay-deps $(date -u +%Y-%m-%dT%H:%M:%SZ)"
    sudo -n /usr/local/sbin/yarbo-matter-setup "${ROOT}" airplay-deps || echo "matter-setup airplay-deps exit $?"
    if ! yarbo_airplay_installed; then
      yarbo_try_install_airplay_deps "${ROOT}" || true
    fi
    if ! yarbo_airplay_installed && [[ -x /usr/bin/apt-get ]]; then
      echo "direct sudoers apt-get fallback"
      # Exact argv must match install.sh sudoers rules.
      sudo -n /usr/bin/apt-get update -qq || true
      sudo -n /usr/bin/apt-get install -y shairport-sync avahi-daemon || true
    fi
  } >>"$AIRPLAY_LOG" 2>&1 || true
  if yarbo_airplay_installed; then
    step "AirPlay packages installed"
  else
    step "AirPlay packages not installed yet — tap Install & start AirPlay in Radio Player (see data/panel-airplay.log)"
  fi
fi

RESTARTED=false
# shellcheck source=scripts/lib/mqtt_agent.sh
source "${ROOT}/scripts/lib/mqtt_agent.sh"
# shellcheck source=scripts/lib/matter_agent.sh
source "${ROOT}/scripts/lib/matter_agent.sh"
# shellcheck source=scripts/lib/homepod_agent.sh
source "${ROOT}/scripts/lib/homepod_agent.sh"
# shellcheck source=scripts/lib/unifi_protect_events.sh
source "${ROOT}/scripts/lib/unifi_protect_events.sh"
step "Stopping MQTT, Matter, HomePod, and Protect events agents so the new code can load"
write_status "restarting" "Restarting MQTT, Matter, HomePod, and Protect events agents"
yarbo_stop_mqtt_agent
yarbo_stop_matter_agent
yarbo_stop_homepod_agent
yarbo_stop_unifi_protect_events
step "MQTT, Matter, HomePod, and Protect events agents stopped"

ensure_panel_sh_unit() {
  local unit_path="/etc/systemd/system/${SERVICE_NAME}.service"
  if [[ ! -f "$unit_path" ]]; then
    return 0
  fi
  if grep -q 'scripts/panel.sh' "$unit_path"; then
    return 0
  fi
  local owner php_bin host port
  owner="$(grep -E '^User=' "$unit_path" | head -n1 | cut -d= -f2-)"
  php_bin="$(grep -E '^Environment=YARBO_PHP_BIN=' "$unit_path" | head -n1 | cut -d= -f3-)"
  host="$(grep -E '^Environment=YARBO_PANEL_HOST=' "$unit_path" | head -n1 | cut -d= -f3-)"
  port="$(grep -E '^Environment=YARBO_PANEL_PORT=' "$unit_path" | head -n1 | cut -d= -f3-)"
  [[ -n "$owner" ]] || owner="$(stat -c '%U' "$ROOT" 2>/dev/null || echo pi)"
  [[ -n "$php_bin" ]] || php_bin="$(command -v php)"
  [[ -n "$host" ]] || host="0.0.0.0"
  [[ -n "$port" ]] || port="8080"
  step "Updating systemd unit to start panel.sh (MQTT agent + Vestaboard watcher)"
  local tmp
  tmp="$(mktemp)"
  cat > "$tmp" <<EOF
[Unit]
Description=Yarbo PHP Control Panel
After=network-online.target
Wants=network-online.target

[Service]
Type=simple
User=${owner}
WorkingDirectory=${ROOT}
Environment=YARBO_PANEL_HOST=${host}
Environment=YARBO_PANEL_PORT=${port}
Environment=YARBO_PHP_BIN=${php_bin}
ExecStart=${ROOT}/scripts/panel.sh
Restart=on-failure
RestartSec=5

[Install]
WantedBy=multi-user.target
EOF
  if sudo -n cp "$tmp" "$unit_path" 2>/dev/null && sudo -n systemctl daemon-reload 2>/dev/null; then
    step "systemd unit now starts panel.sh"
  else
    step "Could not rewrite systemd unit — run: sudo ./scripts/install.sh"
  fi
  rm -f "$tmp"
}

if $SYSTEMD_UNIT; then
  ensure_panel_sh_unit
  step "Restarting systemd service ${SERVICE_NAME}"
  write_status "restarting" "Restarting panel service"
  release_update_lock
  rm -f "${ROOT}/data/.update-script-copy"
  trap - EXIT
  if sudo -n systemctl restart "${SERVICE_NAME}" 2>/dev/null; then
    RESTARTED=true
    step "Service restarted (MQTT agent started with the panel)"
    write_status "done" "Panel updated successfully"
  else
    step "Could not restart automatically — run: sudo systemctl restart ${SERVICE_NAME}"
    write_status "done" "Update complete — restart the panel manually"
  fi
else
  step "MQTT agent will start again on the next panel request"
  write_status "done" "Panel updated successfully"
fi

php -r 'echo json_encode([
  "ok" => true,
  "updated" => true,
  "message" => "Panel updated successfully",
  "previous_commit" => $argv[1],
  "previous_commit_short" => $argv[2],
  "current_commit" => $argv[3],
  "current_commit_short" => $argv[4],
  "remote_commit" => $argv[3],
  "remote_commit_short" => $argv[4],
  "update_available" => false,
  "changelog_version" => $argv[5] !== "" ? $argv[5] : null,
  "systemd_active" => $argv[6] === "true",
  "restarted" => $argv[7] === "true",
  "steps" => array_values(array_filter(explode("\n", $argv[8]))),
], JSON_UNESCAPED_SLASHES) . "\n";' \
  "$CURRENT" "$CURRENT_SHORT" "$NEW" "$NEW_SHORT" "$CHANGELOG_VERSION" \
  "$($SYSTEMD_ACTIVE && echo true || echo false)" "$($RESTARTED && echo true || echo false)" \
  "$(printf '%s\n' "${STEPS[@]}")"

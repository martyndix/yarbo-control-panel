#!/usr/bin/env bash
# Persistent MQTT agent + PHP panel.
# Used by ./scripts/dev.sh (Mac/manual) and systemd (Pi).
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

PORT="${YARBO_PANEL_PORT:-8080}"
HOST="${YARBO_PANEL_HOST:-0.0.0.0}"
AGENT_PORT="${YARBO_MQTT_AGENT_PORT:-8765}"
PHP_BIN="${YARBO_PHP_BIN:-$(command -v php)}"

# shellcheck source=scripts/lib/mqtt_agent.sh
source "${ROOT}/scripts/lib/mqtt_agent.sh"
# shellcheck source=scripts/lib/matter_agent.sh
source "${ROOT}/scripts/lib/matter_agent.sh"
# shellcheck source=scripts/lib/homepod_agent.sh
source "${ROOT}/scripts/lib/homepod_agent.sh"
# shellcheck source=scripts/lib/unifi_protect_events.sh
source "${ROOT}/scripts/lib/unifi_protect_events.sh"
# shellcheck source=scripts/lib/panel_https.sh
source "${ROOT}/scripts/lib/panel_https.sh"
# shellcheck source=scripts/lib/python_sdk.sh
source "${ROOT}/scripts/lib/python_sdk.sh"

# A live-view install can leave .venv unable to import the cloud SDK. The
# status agent would then fall through to local MQTT, which this panel no
# longer accepts, and the robot stays Offline.
repair_yarbo_status_venv "$ROOT" || true

if [[ -z "$PHP_BIN" ]]; then
  echo "ERROR: php not found on PATH" >&2
  exit 1
fi

# Free a Pi that stalled on huge AirPlay/HomePod logs before anything else starts.
# Safe for settings (home.json, Matter, UniFi, etc. are not touched).
if [[ -f "${ROOT}/scripts/panel_recover_speed.sh" ]]; then
  echo "==> Speed recovery (trim logs / stop stale AirPlay helpers)"
  bash "${ROOT}/scripts/panel_recover_speed.sh" >/dev/null 2>&1 || true
fi

cleanup() {
  if [[ -n "${HTTPS_WATCH_PID:-}" ]]; then
    kill "${HTTPS_WATCH_PID}" 2>/dev/null || true
  fi
  if [[ -n "${HTTPS_PROXY_PID:-}" ]]; then
    kill "${HTTPS_PROXY_PID}" 2>/dev/null || true
  fi
  if [[ -n "${HTTPS_PICTURES_PID:-}" ]]; then
    kill "${HTTPS_PICTURES_PID}" 2>/dev/null || true
  fi
  if [[ -n "${PHP_PID:-}" ]]; then
    pkill -P "${PHP_PID}" 2>/dev/null || true
    kill "${PHP_PID}" 2>/dev/null || true
  fi
  if [[ -n "${AGENT_WATCH_PID:-}" ]]; then
    kill "${AGENT_WATCH_PID}" 2>/dev/null || true
  fi
  if [[ -n "${AGENT_PID:-}" ]]; then
    kill "${AGENT_PID}" 2>/dev/null || true
  fi
  if [[ -n "${VESTABOARD_PID:-}" ]]; then
    pkill -P "${VESTABOARD_PID}" 2>/dev/null || true
    kill "${VESTABOARD_PID}" 2>/dev/null || true
  fi
  if [[ -n "${PAPER_FW_PID:-}" ]]; then
    pkill -P "${PAPER_FW_PID}" 2>/dev/null || true
    kill "${PAPER_FW_PID}" 2>/dev/null || true
  fi
  if [[ -n "${HOME_AUTOMATIONS_PID:-}" ]]; then
    pkill -P "${HOME_AUTOMATIONS_PID}" 2>/dev/null || true
    kill "${HOME_AUTOMATIONS_PID}" 2>/dev/null || true
  fi
  if [[ -n "${METRICS_PID:-}" ]]; then
    pkill -P "${METRICS_PID}" 2>/dev/null || true
    kill "${METRICS_PID}" 2>/dev/null || true
  fi
  if [[ -n "${WIFI_WATCH_PID:-}" ]]; then
    pkill -P "${WIFI_WATCH_PID}" 2>/dev/null || true
    kill "${WIFI_WATCH_PID}" 2>/dev/null || true
  fi
  if [[ -n "${MATTER_PID:-}" ]]; then
    kill "${MATTER_PID}" 2>/dev/null || true
  fi
  if [[ -n "${HOMEPOD_PID:-}" ]]; then
    kill "${HOMEPOD_PID}" 2>/dev/null || true
  fi
  if [[ -n "${PROTECT_EVENTS_PID:-}" ]]; then
    kill "${PROTECT_EVENTS_PID}" 2>/dev/null || true
  fi
  pkill -f '[s]cripts/mqtt_agent.py' 2>/dev/null || true
  pkill -f '[s]cripts/mqtt_agent.php' 2>/dev/null || true
  pkill -f '[s]cripts/matter_agent.py' 2>/dev/null || true
  pkill -f '[s]cripts/yarbo_camera_agent.py' 2>/dev/null || true
  pkill -f '[s]cripts/homepod_agent.py' 2>/dev/null || true
  pkill -f '[s]cripts/unifi_protect_events.py' 2>/dev/null || true
  pkill -f '[s]cripts/panel_https_proxy.py' 2>/dev/null || true
  yarbo_stop_matter_agent 2>/dev/null || true
  yarbo_stop_homepod_agent 2>/dev/null || true
  yarbo_stop_unifi_protect_events 2>/dev/null || true
  pkill -f '[p]aper_remote_router.php' 2>/dev/null || true
}
trap cleanup EXIT INT TERM

start_mqtt_agent() {
  local py=""
  repair_yarbo_status_venv "$ROOT" || true
  if py="$(yarbo_status_python "$ROOT")"; then
    AGENT_CMD=("$py" "${ROOT}/scripts/mqtt_agent.py")
  elif [[ -x "${ROOT}/.venv/bin/python3" ]]; then
    AGENT_CMD=("${ROOT}/.venv/bin/python3" "${ROOT}/scripts/mqtt_agent.py")
  elif [[ -x "${ROOT}/.venv/bin/python" ]]; then
    AGENT_CMD=("${ROOT}/.venv/bin/python" "${ROOT}/scripts/mqtt_agent.py")
  else
    echo "ERROR: No Python for the Yarbo cloud status agent. Not starting local MQTT." >&2
    return 1
  fi
  echo "==> Starting MQTT agent on 127.0.0.1:${AGENT_PORT}"
  echo "    ${AGENT_CMD[*]}"
  mkdir -p "${ROOT}/data"
  {
    echo "---- $(date -u +%H:%M:%SZ) starting ${AGENT_CMD[*]}"
  } >> "${ROOT}/data/mqtt-agent.log"
  YARBO_MQTT_AGENT_PORT="${AGENT_PORT}" "${AGENT_CMD[@]}" >> "${ROOT}/data/mqtt-agent.log" 2>&1 &
  AGENT_PID=$!
}

yarbo_stop_mqtt_agent "${AGENT_PORT}"

if ! start_mqtt_agent; then
  echo "WARNING: Yarbo status agent did not start; the panel will keep retrying" >&2
elif ! yarbo_wait_mqtt_agent "${AGENT_PORT}" 10; then
  if ! kill -0 "${AGENT_PID}" 2>/dev/null; then
    echo "WARNING: MQTT agent exited. See data/mqtt-agent.log. The panel will retry." >&2
  else
    echo "WARNING: MQTT agent process is up but port ${AGENT_PORT} is not listening yet" >&2
  fi
fi

# The website stays up if this process dies. Bring the cloud agent back.
# A dead agent is what the status card calls "not running" even when the
# Yarbo account test on the Settings page succeeds.
(
  while true; do
    sleep 5
    if yarbo_agent_is_up "${AGENT_PORT}"; then
      continue
    fi
    echo "==> Yarbo status agent is not listening; starting it again"
    start_mqtt_agent || true
  done
) &
AGENT_WATCH_PID=$!

echo "==> Starting Vestaboard Note watcher"
(
  while true; do
    "$PHP_BIN" "${ROOT}/scripts/vestaboard_watch.php" && echo "vestaboard_watch: reloading" || echo "vestaboard_watch: exited, restarting" >&2
    sleep 1
  done
) &
VESTABOARD_PID=$!

echo "==> Starting PaperMono / Paper Colour firmware auto-build"
mkdir -p "${ROOT}/data"
# Automatic builds wait a few minutes after this so the house services start first.
touch "${ROOT}/data/panel-started" 2>/dev/null || true
(
  while true; do
    set +e
    "$PHP_BIN" "${ROOT}/scripts/paper_firmware_build.php" --loop >> "${ROOT}/data/paper-firmware-build.log" 2>&1
    code=$?
    set -e
    if [[ "$code" -eq 0 ]]; then
      echo "paper_firmware_build: reloading"
    else
      echo "paper_firmware_build: exited ${code}, retrying" >&2
    fi
    sleep 5
  done
) &
PAPER_FW_PID=$!

echo "==> Starting Home automations"
mkdir -p "${ROOT}/data"
(
  while true; do
    set +e
    "$PHP_BIN" "${ROOT}/scripts/home_automations.php" --root="${ROOT}" >> "${ROOT}/data/home-automations.log" 2>&1
    code=$?
    set -e
    if [[ "$code" -eq 75 ]]; then
      echo "home_automations: already running"
      sleep 5
    elif [[ "$code" -eq 0 ]]; then
      echo "home_automations: reloading"
    else
      echo "home_automations: exited, restarting" >&2
    fi
    sleep 1
  done
) &
HOME_AUTOMATIONS_PID=$!

echo "==> Starting sensor climate history sampler"
mkdir -p "${ROOT}/data/sensor-history"
# Keep the sampler log small.
if [[ -f "${ROOT}/data/sensor-history.log" ]]; then
  tail -n 200 "${ROOT}/data/sensor-history.log" > "${ROOT}/data/sensor-history.log.tmp" 2>/dev/null \
    && mv -f "${ROOT}/data/sensor-history.log.tmp" "${ROOT}/data/sensor-history.log" \
    || true
fi
(
  while true; do
    set +e
    "$PHP_BIN" "${ROOT}/scripts/sensor_history.php" >> "${ROOT}/data/sensor-history.log" 2>&1
    code=$?
    set -e
    if [[ "$code" -eq 0 ]]; then
      echo "sensor_history: reloading"
    else
      echo "sensor_history: exited ${code}, restarting" >&2
    fi
    sleep 2
  done
) &
SENSOR_HISTORY_PID=$!

MATTER_PY="${ROOT}/.venv/bin/python"
if [[ ! -x "$MATTER_PY" ]]; then
  MATTER_PY="$(command -v python3 || true)"
fi
if [[ "$(uname -s)" != "Darwin" && -f "${ROOT}/scripts/lib/matter_server.sh" ]]; then
    echo "==> Ensuring Matter server is running (Home module)"
  (
    set +e
    # shellcheck source=scripts/lib/matter_server.sh
    source "${ROOT}/scripts/lib/matter_server.sh" || exit 0
    yarbo_matter_make_storage_readable
    sudo -n /usr/local/sbin/yarbo-matter-setup "${ROOT}" >/dev/null 2>&1 && exit 0
    yarbo_matter_setup >/dev/null 2>&1 || true
  ) >/dev/null 2>&1 &
fi

if [[ -n "$MATTER_PY" && -f "${ROOT}/scripts/matter_agent.py" ]]; then
  echo "==> Starting Matter agent on 127.0.0.1:${YARBO_MATTER_AGENT_PORT:-8766}"
  mkdir -p "${ROOT}/data"
  yarbo_stop_matter_agent
  "$MATTER_PY" "${ROOT}/scripts/matter_agent.py" >> "${ROOT}/data/matter-agent.log" 2>&1 &
  MATTER_PID=$!
fi

PROTECT_EVENTS_PID=""
PROTECT_PY="${ROOT}/.venv/bin/python"
if [[ ! -x "$PROTECT_PY" ]]; then
  PROTECT_PY="$(command -v python3 || true)"
fi
if [[ -n "$PROTECT_PY" && -f "${ROOT}/scripts/unifi_protect_events.py" ]]; then
  echo "==> Starting UniFi Protect events subscriber"
  mkdir -p "${ROOT}/data"
  yarbo_stop_unifi_protect_events
  (
    while true; do
      set +e
      "$PROTECT_PY" "${ROOT}/scripts/unifi_protect_events.py" >> "${ROOT}/data/unifi-protect-events.log" 2>&1
      code=$?
      set -e
      if [[ "$code" -eq 0 ]]; then
        echo "unifi_protect_events: exited, restarting"
      else
        echo "unifi_protect_events: exited ${code}, restarting" >&2
      fi
      sleep 2
    done
  ) &
  PROTECT_EVENTS_PID=$!
else
  echo "==> UniFi Protect events subscriber skipped (no python3)" >&2
fi

HOMEPOD_PID=""
# shellcheck source=scripts/lib/homepod_deps.sh
source "${ROOT}/scripts/lib/homepod_deps.sh"
HOMEPOD_PY="$(yarbo_homepod_python "${ROOT}" || true)"
# Set YARBO_HOMEPOD=0 to skip the HomePod agent (rollback without uninstalling).
if [[ "${YARBO_HOMEPOD:-1}" == "0" || "${YARBO_HOMEPOD:-1}" == "false" || "${YARBO_HOMEPOD:-1}" == "off" ]]; then
  echo "==> HomePod agent skipped (YARBO_HOMEPOD=${YARBO_HOMEPOD})"
  yarbo_stop_homepod_agent 2>/dev/null || true
elif [[ -n "$HOMEPOD_PY" && -f "${ROOT}/scripts/homepod_agent.py" ]]; then
  # Best-effort pyatv install at start (also runs during Updates / Scan).
  yarbo_ensure_pyatv "${ROOT}" >/dev/null 2>&1 || true
  HOMEPOD_PY="$(yarbo_homepod_python "${ROOT}" || true)"
  echo "==> Starting HomePod agent on 127.0.0.1:$(yarbo_homepod_agent_port) (${HOMEPOD_PY})"
  mkdir -p "${ROOT}/data/homepod"
  yarbo_stop_homepod_agent
  YARBO_HOMEPOD_AGENT_PORT="$(yarbo_homepod_agent_port)" \
    "$HOMEPOD_PY" "${ROOT}/scripts/homepod_agent.py" >> "${ROOT}/data/homepod-agent.log" 2>&1 &
  HOMEPOD_PID=$!
fi

WIFI_WATCH_PID=""
PI_MODEL="$(tr -d '\0' </proc/device-tree/model 2>/dev/null || true)"
if [[ "$PI_MODEL" == *"Raspberry Pi"* && -f "${ROOT}/scripts/host_wifi.sh" ]]; then
  echo "==> Watching Pi network (Ethernet stays first; Wi-Fi off while the cable is connected)"
  (
    wifi_refreshed=0
    while true; do
      if sudo -n "${ROOT}/scripts/host_wifi.sh" enforce >/dev/null 2>&1; then
        :
      elif [[ -x /usr/local/sbin/yarbo-matter-setup ]]; then
        if [[ "$wifi_refreshed" -eq 0 ]] && ! grep -q 'host-wifi' /usr/local/sbin/yarbo-matter-setup 2>/dev/null; then
          sudo -n /usr/local/sbin/yarbo-matter-setup "${ROOT}" >/dev/null 2>&1 || true
          wifi_refreshed=1
        fi
        if grep -q 'host-wifi' /usr/local/sbin/yarbo-matter-setup 2>/dev/null; then
          sudo -n /usr/local/sbin/yarbo-matter-setup "${ROOT}" host-wifi enforce >/dev/null 2>&1 || true
        fi
      fi
      sleep "${YARBO_WIFI_WATCH_SECS:-8}"
    done
  ) &
  WIFI_WATCH_PID=$!
fi

echo "==> Starting anonymous usage ping"
(
  while true; do
    "$PHP_BIN" "${ROOT}/scripts/metrics_ping.php" >/dev/null 2>&1 || true
    sleep 86400
  done
) &
METRICS_PID=$!

if [[ -f "${ROOT}/scripts/paper_remote.sh" ]]; then
  if grep -q '"enabled": true' "${ROOT}/data/paper-remote.json" 2>/dev/null; then
    echo "==> Starting paper remote gate (tablets off-LAN)"
    bash "${ROOT}/scripts/paper_remote.sh" ensure >/dev/null 2>&1 || true
  fi
fi

# Stop a leftover TLS proxy from a previous crashed run (same port).
pkill -f '[s]cripts/panel_https_proxy.py' 2>/dev/null || true

echo "==> Starting panel on http://${HOST}:${PORT}"
echo "    Keep this process running. Hard-refresh the browser after start."
echo "    Close the official Yarbo app while testing controls/drive."
# Enough workers that a couple of slow Matter commands cannot block
# the Home list and a page reload at the same time.
PHP_CLI_SERVER_WORKERS=8 "$PHP_BIN" -d max_execution_time=1200 -S "${HOST}:${PORT}" -t "${ROOT}/public" &
PHP_PID=$!

# Wait until the HTTP listener accepts before binding HTTPS in front of it.
for _ in 1 2 3 4 5 6 7 8 9 10 11 12 13 14 15 16 17 18 19 20; do
  if ! kill -0 "${PHP_PID}" 2>/dev/null; then
    echo "ERROR: PHP panel failed to start" >&2
    wait "${PHP_PID}" || true
    exit 1
  fi
  if "$PHP_BIN" -r 'exit(@fsockopen("127.0.0.1", (int)($argv[1]??8080), $e, $s, 0.2) ? 0 : 1);' "${PORT}" 2>/dev/null; then
    break
  fi
  sleep 0.25
done

HTTPS_PROXY_PID=""
HTTPS_WATCH_PID=""
if yarbo_panel_https_enabled; then
  echo "==> Ensuring HTTPS on port $(yarbo_panel_https_port)"
  if [[ -x "${ROOT}/scripts/panel_https_ensure.sh" ]] || [[ -f "${ROOT}/scripts/panel_https_ensure.sh" ]]; then
    ensure_json="$(bash "${ROOT}/scripts/panel_https_ensure.sh" 2>/dev/null || true)"
    echo "    ${ensure_json}"
    if [[ "${ensure_json}" == *'"listening":true'* ]] || [[ "${ensure_json}" == *'"listening": true'* ]]; then
      echo "    HTTPS UI: https://<panel-ip>:$(yarbo_panel_https_port) (self-signed — accept once for mic / Announce)"
    else
      echo "    WARNING: HTTPS did not come up yet — watchdog will retry; see data/panel-https.log" >&2
    fi
  else
    yarbo_panel_start_https_proxy "${ROOT}" "${PORT}" || true
  fi

  # Keep :8443 up while HTTP :8080 is running (proxy can exit without taking the panel down).
  echo "==> Watching HTTPS proxy (auto-restart if :$(yarbo_panel_https_port) drops)"
  (
    while true; do
      sleep "${YARBO_PANEL_HTTPS_WATCH_SECS:-20}"
      if ! yarbo_panel_https_enabled; then
        continue
      fi
      if ! kill -0 "${PHP_PID}" 2>/dev/null; then
        break
      fi
      bash "${ROOT}/scripts/panel_https_ensure.sh" >/dev/null 2>&1 || true
    done
  ) &
  HTTPS_WATCH_PID=$!
fi

wait "${PHP_PID}"
exit $?

#!/usr/bin/env python3
"""Local Matter controller agent for the Yarbo panel.

Talks JSON HTTP on 127.0.0.1:8766 and forwards to python-matter-server
(WebSocket on 127.0.0.1:5580). Starts the Matter server via Docker when possible.

Usage:
  python3 scripts/matter_agent.py
  python3 scripts/matter_agent.py --restore-nodes
"""

from __future__ import annotations

import base64
import contextlib
import fcntl
import hashlib
import ipaddress
import json
import os
import re
import shutil
import socket
import struct
import subprocess
import sys
import tempfile
import threading
import time
import uuid
from concurrent.futures import ThreadPoolExecutor, as_completed
from datetime import datetime, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any

ROOT = Path(__file__).resolve().parents[1]
HOST = "127.0.0.1"
AGENT_PORT = int(os.environ.get("YARBO_MATTER_AGENT_PORT", "8766"))
SERVER_PORT = int(os.environ.get("YARBO_MATTER_SERVER_PORT", "5580"))
DOCKER_IMAGE = os.environ.get(
    "YARBO_MATTER_DOCKER_IMAGE",
    "ghcr.io/home-assistant-libs/python-matter-server:stable",
)
DOCKER_NAME = os.environ.get("YARBO_MATTER_DOCKER_NAME", "yarbo-matter-server")
SHARED_MATTER_NAME = os.environ.get("YARBO_SHARED_MATTER_NAME", "matter-server")
STORAGE = ROOT / "data" / "matter-server"
AGENT_VERSION = 204
STICKY_HOLD = 4.0
# After a Then / tap, ignore lagging POLL On/Off that fights the intended
# state until Hue catches up (subscriptions still apply immediately).
COMMAND_INTENT_HOLD_S = 25.0
STICKY_STATE_KEYS = ("on", "brightness", "color_hex", "hue", "saturation", "color_temp")
CMD_CHANNEL = "cmd"
LISTEN_CHANNEL = "listen"
POLL_CHANNEL = "poll"
COMMISSION_JOB_STATUSES = frozenset({"pending", "running", "ok", "error"})
COLOR_ACTIONS = frozenset({"color", "colour", "set_color", "set_colour"})
COLOR_TEMP_ACTIONS = frozenset({"color_temp", "colour_temp", "kelvin"})

ON_OFF = 6
LEVEL_CONTROL = 8
COLOR_CONTROL = 0x0300
THERMOSTAT = 0x0201
TEMP_MEASUREMENT = 0x0402
HUMIDITY_MEASUREMENT = 0x0405
OCCUPANCY_SENSING = 0x0406
BOOLEAN_STATE = 0x0045
ELECTRICAL_POWER = 0x0090
ELECTRICAL_MEASUREMENT = 0x0B04  # legacy ZCL; rare on Matter
RVC_RUN = 0x0054
RVC_CLEAN = 0x0055
RVC_OPERATIONAL = 0x0061
SERVICE_AREA = 0x0150
POWER_SOURCE = 0x002F
ATTR_SUPPORTED_MODES = 0
ATTR_CURRENT_MODE = 1
ATTR_MEASURED_HUMIDITY = 0
ATTR_OCCUPANCY = 0  # Occupancy Sensing — OccupancyBitmap bit0 = occupied
ATTR_BOOL_STATE_VALUE = 0
ATTR_VOLTAGE = 4  # Electrical Power Measurement — millivolts
ATTR_ACTIVE_CURRENT = 5  # milliamps
ATTR_ACTIVE_POWER = 8  # milliwatts
ATTR_RMS_VOLTAGE = 11  # millivolts (prefer for AC plugs)
ATTR_RMS_CURRENT = 12  # milliamps
ATTR_LEGACY_ACTIVE_POWER = 0x050B  # Electrical Measurement ActivePower (W*10 often)
DEVTYPE_ELECTRICAL_SENSOR = 0x0510
# Operational State cluster: PhaseList=0 … OperationalState=4, OperationalError=5.
ATTR_OPERATIONAL_STATE = 4
ATTR_OPERATIONAL_ERROR = 5
ATTR_SUPPORTED_AREAS = 0
ATTR_SUPPORTED_MAPS = 1
ATTR_SELECTED_AREAS = 2
ATTR_BAT_PERCENT_REMAINING = 12
ATTR_BAT_CHARGE_STATE = 14
BAT_CHARGE_IS_CHARGING = 1
BAT_CHARGE_IS_AT_FULL_CHARGE = 2
BAT_CHARGE_IS_NOT_CHARGING = 3
RUN_IDLE = 0x4000
RUN_CLEANING = 0x4001
RUN_MAPPING = 0x4002
# RvcCleanMode ModeTag (Matter / CHIP XML) — not the same as RvcRunMode tags.
CLEAN_DEEP = 0x4000
CLEAN_VACUUM = 0x4001
CLEAN_MOP = 0x4002
CLEAN_VACUUM_THEN_MOP = 0x4003
OP_STOPPED = 0
OP_RUNNING = 1
OP_PAUSED = 2
OP_ERROR = 3
OP_SEEKING = 0x40
OP_CHARGING = 0x41
OP_DOCKED = 0x42
OP_EMPTYING = 0x43
OP_WASHING = 0x44
OP_FILLING = 0x45
OP_UPDATING_MAPS = 0x46
VACUUM_MODE_SETTLE_S = 0.4
VACUUM_START_SETTLE_S = 2.0
DESCRIPTOR = 29
BASIC_INFO = 40
DEVICE_INFO = BASIC_INFO  # Basic Information cluster (0x0028)
BRIDGED_BASIC = 57
FIXED_LABEL = 64
USER_LABEL = 65
ATTR_ON_OFF = 0
ATTR_CURRENT_LEVEL = 0
ATTR_CURRENT_HUE = 0
ATTR_CURRENT_SATURATION = 1
ATTR_CURRENT_X = 3
ATTR_CURRENT_Y = 4
ATTR_COLOR_TEMP_MIREDS = 7
ATTR_COLOR_MODE = 8
ATTR_ENHANCED_CURRENT_HUE = 0x4000
ATTR_ENHANCED_COLOR_MODE = 0x4001
ATTR_COLOR_CAPABILITIES = 0x400A
ATTR_CT_PHYSICAL_MIN = 0x400B
ATTR_CT_PHYSICAL_MAX = 0x400C
ATTR_DEVICE_TYPES = 0
ATTR_SERVER_LIST = 1
ATTR_PARTS_LIST = 3
ATTR_VENDOR_NAME = 1
ATTR_PRODUCT_NAME = 3
ATTR_NODE_LABEL = 5
ATTR_FEATURE_MAP = 0xFFFC
ATTR_LOCAL_TEMPERATURE = 0
ATTR_ABS_MIN_HEAT_SETPOINT = 3
ATTR_ABS_MAX_HEAT_SETPOINT = 4
ATTR_OCCUPIED_HEATING_SETPOINT = 0x0012
ATTR_MIN_HEAT_SETPOINT = 0x0015
ATTR_MAX_HEAT_SETPOINT = 0x0016
ATTR_SYSTEM_MODE = 0x001C
ATTR_MEASURED_TEMP = 0
SYSTEM_MODE_OFF = 0
SYSTEM_MODE_AUTO = 1
SYSTEM_MODE_HEAT = 4
CHIP_STATUS_SUCCESS = 0
CHIP_STATUS_FAILURE = 1
CHIP_STATUS_CONSTRAINT = 0x87
CHIP_STATUS_UNSUPPORTED_WRITE = 0x88
CHIP_STATUS_UNSUPPORTED_CLUSTER = 0xC3
DEVTYPE_AGGREGATOR = 0x000E
DEVTYPE_GENERIC_SWITCH = 0x000F
DEVTYPE_BRIDGED_NODE = 0x0013
DEVTYPE_ONOFF_LIGHT_SWITCH = 0x0103
DEVTYPE_DIMMER_SWITCH = 0x0104
DEVTYPE_COLOR_DIMMER_SWITCH = 0x0105
DEVTYPE_ONOFF_LIGHT = 0x0100
DEVTYPE_DIMMABLE_LIGHT = 0x0101
DEVTYPE_COLOR_LIGHT = 0x0102
DEVTYPE_CT_LIGHT = 0x010C
DEVTYPE_EXTENDED_COLOR_LIGHT = 0x010D
DEVTYPE_THERMOSTAT = 0x0300
DEVTYPE_HEATING_COOLING = 0x0301
DEVTYPE_TEMP_SENSOR = 0x0302
DEVTYPE_HUMIDITY_SENSOR = 0x0303
# Matter device library: relative humidity sensor.
DEVTYPE_RELATIVE_HUMIDITY_SENSOR = 0x0307
DEVTYPE_CONTACT_SENSOR = 0x0015
DEVTYPE_OCCUPANCY_SENSOR = 0x0107
DEVTYPE_RVC = 0x0074
COLOR_CAP_HS = 1 << 0
COLOR_CAP_EHUE = 1 << 1
COLOR_CAP_XY = 1 << 3
COLOR_CAP_CT = 1 << 4

_ws_slots: dict[str, MatterWs | None] = {
    CMD_CHANNEL: None,
    LISTEN_CHANNEL: None,
    POLL_CHANNEL: None,
}
_ws_send_locks = {
    CMD_CHANNEL: threading.Lock(),
    LISTEN_CHANNEL: threading.Lock(),
    POLL_CHANNEL: threading.Lock(),
}
_ws_connect_locks = {
    CMD_CHANNEL: threading.Lock(),
    LISTEN_CHANNEL: threading.Lock(),
    POLL_CHANNEL: threading.Lock(),
}
_pending: dict[str, dict[str, Any]] = {}
_pending_lock = threading.Lock()
_recv_started = {CMD_CHANNEL: False, LISTEN_CHANNEL: False, POLL_CHANNEL: False}
_listening = False
_listen_lock = threading.Lock()
_start_lock = threading.Lock()
_started_docker = False
_recovered_storage = False
_recover_thread_started = False
_recover_done = threading.Event()
_recover_lock = threading.Lock()
_recover_last_at = 0.0
_restore_lock = threading.Lock()
_preferred_shared = False
_live_lock = threading.Lock()
_live_devices: list[dict[str, Any]] = []
# node:endpoint -> canonical id when temperature and humidity are split endpoints.
_climate_alias: dict[str, str] = {}
_motor_mode_cache: dict[str, int] = {}
_motor_mode_mtime: float = 0.0
_motor_high_until: dict[str, float] = {}
_motor_reon_lock = threading.Lock()
MOTOR_MODE_STICKY_S = 8.0
_state_poll_started = False
_scan_lock = threading.Lock()
_scan_due_at = 0.0
_scan_job_lock = threading.Lock()
_scan_job: dict[str, Any] | None = None
SCAN_INTERVAL_S = 15 * 60
FIRST_SCAN_DELAY_S = 90.0
SCAN_NODE_CAP = 2
SCAN_POST_INTERVIEW_S = 6.0
SCAN_RETRY_WAIT_S = 10.0
# Today's auto unavailable loop (interview / docker every ~45s) broke Hue.
# Match the Dec 1 baseline: poll skips available=false; recover only on a tap
# or a deliberate Look for devices restart. Never interview from the poll loop.
UNAVAILABLE_REFRESH_S = 15 * 60
# Manual Matter runtime restart only (Look for devices / recover_runtime).
# Long cooldown so we never bounce CHIP while a Hue Bridge is still subscribing.
UNAVAILABLE_RELOAD_COOLDOWN_S = 45 * 60
# Keep this short so Look for devices returns; CHIP may need minutes more.
UNAVAILABLE_POST_RESTART_WAIT_S = 20.0
# Deliberate Look for devices can bypass the long cooldown after this floor.
UNAVAILABLE_FORCE_COOLDOWN_S = 90.0
# After a Matter restart, keep get_nodes'ing so Hue flips off Unavailable when
# subscriptions land (node_updated alone is not always enough on large Bridges).
UNAVAILABLE_SUBSCRIBE_WATCH_S = 8 * 60
UNAVAILABLE_SUBSCRIBE_POLL_S = 12.0
# Auto path never restarts Docker and never interviews unavailable nodes.
UNAVAILABLE_AUTO_RESTART = False
_unavailable_refresh_at = 0.0
_unavailable_reload_at = 0.0
_unavailable_hue_down_since = 0.0
_unavailable_subscribe_watch_until = 0.0
_unavailable_last_restart: dict[str, Any] = {
    "at": 0.0,
    "ok": None,
    "runtime": "",
    "reason": "",
    "error": "",
}
_unavailable_fail_counts: dict[int, int] = {}
_unavailable_recover_lock = threading.Lock()
_unavailable_recovering = False
_hue_bridge_ready_lock = threading.Lock()
_hue_bridge_ready_running = False
# Bridged-child CHIP timeouts while Bridge looks healthy (listening/available).
# Keep a short POLL poke only — full Hue ready blocked every other light after a
# reboot once two flaky taps hit (runtime: reconnecting toast on Pond while Spot
# worked). Escalate to ready only when listen/available is already down.
_hue_child_timeout_lock = threading.Lock()
_hue_child_timeout_events: list[float] = []
HUE_CHILD_TIMEOUT_WINDOW_S = 90.0
# Kept for metrics/tests; healthy Bridges never escalate on count alone (v180).
HUE_CHILD_TIMEOUT_ESCALATE_N = 5
# Background reads share the Matter server with light commands. Keep each one
# short, and leave a node alone after it fails to answer so the next tap is
# not queued behind another full-bridge colour read.
POLL_READ_TIMEOUT = 2.5
POLL_PATH_CHUNK = 24
POLL_NODE_BACKOFF_S = 15.0
POLL_COLOR_INTERVAL_S = 30.0
# A handful of bulbs can be read in one pass. A Hue bridge cannot: each extra
# read sits in front of On/Off and the screen's next update.
POLL_LARGE_ENDPOINT_MIN = 5
POLL_LARGE_ENDPOINTS = 12
_poll_node_backoff: dict[int, float] = {}
_poll_color_at = 0.0
_poll_cursor = 0
_vacuum_poll_at = 0.0
_light_poll_at = 0.0
VACUUM_POLL_INTERVAL_S = 20.0
# While subscriptions are up, avoid reading the whole house every few seconds
# (that filled CHIP until taps timed out). Still sweep On/Off often enough that
# missed Hue Bridged pushes do not leave tiles stale for minutes.
LIGHT_POLL_LISTEN_S = 10.0
LIGHT_POLL_FALLBACK_S = 8.0
# Large Hue bridges only advance POLL_LARGE_ENDPOINTS per call — take a few
# On/Off slices per tick so ~150 lights refresh in tens of seconds, not minutes.
LIGHT_POLL_LARGE_SLICES = 3
# IKEA MYGGSPRAY reports occupancy once, then sleeps. A cached "occupied"
# from pairing otherwise stays on the tile and the light automation never
# sees the next rising edge.
MOTION_HOLD_S = 60.0
OCC_POLL_INTERVAL_S = 20.0
OCC_POLL_TIMEOUT = 1.5
# MYGGBETT / PARASOLL (and other sleepy Thread contacts) often miss
# BooleanState subscriptions — Apple Home shows Open while the panel stays
# Closed. Poll StateValue the same way occupancy is polled.
CONTACT_POLL_INTERVAL_S = 20.0
CONTACT_POLL_TIMEOUT = 1.5
# TIMMERFLOTTE keeps humidity on its own endpoint. A temperature report can
# arrive while that endpoint was never in the node cache, so the row shows
# only degrees. Read the humidity value on a slow timer, one sensor at a time.
CLIMATE_POLL_INTERVAL_S = 20.0
CLIMATE_POLL_TIMEOUT = 1.5
# Metering plugs (INSPELNING / GRILLPLATS) do not keep pushing watts. Without a
# read, voltage stays on the pairing sample and motor mode cannot see the load.
# On plugs are read every poll pass. Off plugs are sampled on a slower timer
# so a stuck voltage still clears without a meter read on every idle plug.
PLUG_POWER_ON_S = 3.0
PLUG_POWER_OFF_S = 20.0
ELECTRICAL_POLL_ATTRS = (
    ATTR_ACTIVE_POWER,
    ATTR_VOLTAGE,
    ATTR_ACTIVE_CURRENT,
)
ELECTRICAL_RMS_ATTRS = (
    ATTR_RMS_VOLTAGE,
    ATTR_RMS_CURRENT,
)
ATTR_PIR_OCCUPIED_TO_UNOCCUPIED = 0x0010
_occ_poll_at = 0.0
_contact_poll_at = 0.0
_climate_poll_at = 0.0
_climate_cursor = 0
_occ_cursor = 0
_contact_cursor = 0
_plug_power_at = 0.0
_plug_power_off_at = 0.0
_plug_power_cursor = 0
_plug_repair_at = 0.0
_reading_poll = False
_occupancy_idle: set[str] = set()
# device_id -> (wanted_on, until_monotonic)
_command_intent: dict[str, tuple[bool, float]] = {}
_command_intent_lock = threading.Lock()
# Endpoints to poll first after a scene / automation wave.
_poll_priority: list[tuple[int, int]] = []
_poll_priority_lock = threading.Lock()
# Parallel light taps / room commands share these. Keep a few free so one stuck
# recover cannot toast "Matter server is busy" for every other control.
COMMAND_SLOTS = 4
COMMAND_SLOT_WAIT_S = 12.0
_command_slots = threading.BoundedSemaphore(COMMAND_SLOTS)
# Hue Bridge CHIP cannot run several Bridged-child On/Offs at once — rapid taps
# toasted Matter server timed out (13:152 Off). One gate per Bridge node; waiters
# still get a fresh CHIP try under PHP's ~12s after the queue.
_hue_bridge_cmd_gates: dict[int, threading.Lock] = {}
_hue_bridge_cmd_gates_mu = threading.Lock()
# Interactive Hue taps must finish under PHP's ~16s light budget. Keep CHIP
# headroom high — a busy Bridge with 150 devices often needs >4s per Bridged child.
HUE_CMD_PHP_BUDGET_S = 14.0
HUE_CMD_CHIP_RESERVE_S = 2.0
HUE_CMD_CHIP_TRY_S = 7.0
# Large scenes run as one agent `commands` job with a shared deadline so
# Bridged-child taps do not each burn a fresh waiter budget.
HUE_CMD_BATCH_CHIP_TRY_S = 3.0
# First scene/room pass: fire On/Off fast, then poll who moved, resend misses.
# Waiting a full 3s CHIP ack per Bridged child made 20-light scenes crawl.
HUE_CMD_BATCH_FIRE_CHIP_TRY_S = 0.85
BATCH_FIRE_SETTLE_S = 0.4
BATCH_FIRE_WORKERS = max(2, min(COMMAND_SLOTS, 4))
_command_batch_ctx = threading.local()
_commission_job_lock = threading.Lock()
_commission_job: dict[str, Any] | None = None
_command_busy = 0
_command_busy_lock = threading.Lock()
_listen_starting = False
_listen_start_lock = threading.Lock()
_listen_fail_streak = 0
_listen_backoff_until = 0.0


def hue_bridge_cmd_gate(node_id: int) -> threading.Lock:
    """Serialize CHIP commands to one Hue Bridge node (not a generic node lock)."""
    try:
        nid = int(node_id)
    except (TypeError, ValueError):
        nid = 0
    with _hue_bridge_cmd_gates_mu:
        gate = _hue_bridge_cmd_gates.get(nid)
        if gate is None:
            gate = threading.Lock()
            _hue_bridge_cmd_gates[nid] = gate
        return gate


def command_batch_deadline() -> float | None:
    raw = getattr(_command_batch_ctx, "deadline", None)
    try:
        return float(raw) if raw is not None else None
    except (TypeError, ValueError):
        return None


def command_batch_fire_pass() -> bool:
    """True during the fast first pass of a scene/room wave (poll verifies)."""
    return bool(getattr(_command_batch_ctx, "fire_pass", False))


def begin_command_batch(deadline: float, *, fire_pass: bool = False) -> None:
    _command_batch_ctx.deadline = float(deadline)
    _command_batch_ctx.fire_pass = bool(fire_pass)


def end_command_batch() -> None:
    _command_batch_ctx.deadline = None
    _command_batch_ctx.fire_pass = False


def attr_key(endpoint: int, cluster: int, attr: int) -> str:
    return f"{endpoint}/{cluster}/{attr}"


class MatterWs:
    def __init__(self, sock: socket.socket, leftover: bytes = b"") -> None:
        self.sock = sock
        self.buf = bytearray(leftover)
        self._out = threading.Lock()

    def send_json(self, payload: dict[str, Any]) -> None:
        data = json.dumps(payload, separators=(",", ":")).encode()
        self._send_frame(0x1, data)

    def send_pong(self, payload: bytes = b"") -> None:
        self._send_frame(0xA, payload)

    def _send_frame(self, opcode: int, payload: bytes) -> None:
        key = os.urandom(4)
        header = bytearray()
        n = len(payload)
        if n < 126:
            header.append(0x80 | opcode)
            header.append(0x80 | n)
        elif n < 65536:
            header.append(0x80 | opcode)
            header.append(0x80 | 126)
            header.extend(struct.pack("!H", n))
        else:
            header.append(0x80 | opcode)
            header.append(0x80 | 127)
            header.extend(struct.pack("!Q", n))
        header.extend(key)
        masked = bytes(b ^ key[i % 4] for i, b in enumerate(payload))
        with self._out:
            # Wedged Matter must not pin this thread. Keep under PHP's ~12s
            # (Hue taps also budget the wait after send).
            self.sock.settimeout(4.0)
            self.sock.sendall(header + masked)

    def recv_json(self, timeout: float) -> dict[str, Any] | None:
        self.sock.settimeout(timeout)
        deadline = time.time() + timeout
        acc = bytearray()
        while time.time() < deadline:
            frame = self._read_frame(max(0.2, deadline - time.time()))
            if frame is None:
                return None
            fin, opcode, payload = frame
            if opcode == 0x9:
                try:
                    self.send_pong(payload)
                except OSError:
                    return None
                continue
            if opcode not in (0x1, 0x2, 0x0):
                acc.clear()
                continue
            acc.extend(payload)
            if not fin:
                continue
            try:
                parsed = json.loads(bytes(acc).decode())
            except (UnicodeDecodeError, json.JSONDecodeError):
                acc.clear()
                continue
            acc.clear()
            if isinstance(parsed, dict):
                return parsed
        return None

    def _read_frame(self, timeout: float) -> tuple[bool, int, bytes] | None:
        try:
            self.sock.settimeout(max(0.2, timeout))
            while len(self.buf) < 2:
                chunk = self.sock.recv(4096)
                if not chunk:
                    return None
                self.buf.extend(chunk)
            b1, b2 = self.buf[0], self.buf[1]
            fin = bool(b1 & 0x80)
            opcode = b1 & 0x0F
            masked = b2 & 0x80
            length = b2 & 0x7F
            idx = 2
            if length == 126:
                while len(self.buf) < 4:
                    chunk = self.sock.recv(4096)
                    if not chunk:
                        return None
                    self.buf.extend(chunk)
                length = struct.unpack("!H", self.buf[2:4])[0]
                idx = 4
            elif length == 127:
                while len(self.buf) < 10:
                    chunk = self.sock.recv(4096)
                    if not chunk:
                        return None
                    self.buf.extend(chunk)
                length = struct.unpack("!Q", self.buf[2:10])[0]
                idx = 10
            if masked:
                while len(self.buf) < idx + 4:
                    chunk = self.sock.recv(4096)
                    if not chunk:
                        return None
                    self.buf.extend(chunk)
                mask = self.buf[idx : idx + 4]
                idx += 4
            else:
                mask = b""
            total = idx + length
            while len(self.buf) < total:
                chunk = self.sock.recv(min(65536, total - len(self.buf)))
                if not chunk:
                    return None
                self.buf.extend(chunk)
            payload = bytes(self.buf[idx:total])
            del self.buf[:total]
            if mask:
                payload = bytes(b ^ mask[i % 4] for i, b in enumerate(payload))
            if opcode == 0x8:
                return None
            return fin, opcode, payload
        except (TimeoutError, socket.timeout, OSError):
            return None


def ws_connect() -> MatterWs:
    key = base64.b64encode(os.urandom(16)).decode()
    sock = socket.create_connection((HOST, SERVER_PORT), timeout=5)
    sock.sendall(
        (
            f"GET /ws HTTP/1.1\r\n"
            f"Host: {HOST}:{SERVER_PORT}\r\n"
            "Upgrade: websocket\r\n"
            "Connection: Upgrade\r\n"
            f"Sec-WebSocket-Key: {key}\r\n"
            "Sec-WebSocket-Version: 13\r\n"
            "\r\n"
        ).encode()
    )
    buf = b""
    while b"\r\n\r\n" not in buf:
        chunk = sock.recv(4096)
        if not chunk:
            sock.close()
            raise OSError("Matter server closed during websocket handshake")
        buf += chunk
    if b"101" not in buf.split(b"\r\n", 1)[0]:
        sock.close()
        raise OSError("Matter server rejected websocket")
    expected = hashlib.sha1((key + "258EAFA5-E914-47DA-95CA-C5AB0DC85B11").encode()).digest()
    accept = base64.b64encode(expected).decode()
    if accept.encode() not in buf:
        # Some stacks omit a strict accept check in tests; still require 101.
        pass
    leftover = buf.split(b"\r\n\r\n", 1)[1] if b"\r\n\r\n" in buf else b""
    return MatterWs(sock, leftover)


def docker_bin() -> str | None:
    which = subprocess.run("command -v docker", shell=True, capture_output=True, text=True)
    path = (which.stdout or "").strip()
    if path:
        return path
    for candidate in ("/usr/bin/docker", "/usr/local/bin/docker", "/opt/homebrew/bin/docker"):
        if os.access(candidate, os.X_OK):
            return candidate
    return None


def _docker_once(bin_path: str, args: list[str], timeout: float) -> subprocess.CompletedProcess:
    try:
        return subprocess.run([bin_path, *args], capture_output=True, text=True, timeout=timeout)
    except subprocess.TimeoutExpired:
        return subprocess.CompletedProcess(
            args=[bin_path, *args],
            returncode=124,
            stdout="",
            stderr="docker command timed out",
        )


def run_docker(args: list[str], timeout: float = 12.0) -> subprocess.CompletedProcess:
    docker = docker_bin()
    if docker is None:
        return subprocess.CompletedProcess(args=["docker", *args], returncode=127, stdout="", stderr="docker not found")
    result = _docker_once(docker, args, timeout)
    if result.returncode == 0:
        return result
    sudo = _docker_once("sudo", ["-n", docker, *args], timeout)
    if sudo.returncode == 0:
        return sudo
    if docker != "/usr/bin/docker" and os.access("/usr/bin/docker", os.X_OK):
        sudo_bin = _docker_once("sudo", ["-n", "/usr/bin/docker", *args], timeout)
        if sudo_bin.returncode == 0:
            return sudo_bin
    return result


def storage_json_files() -> list[Path]:
    STORAGE.mkdir(parents=True, exist_ok=True)
    files: list[Path] = []
    try:
        listing = list(STORAGE.iterdir())
    except OSError:
        return files
    for path in listing:
        if not path.is_file():
            continue
        name = path.name.lower()
        if name.endswith(".json") or name.endswith(".json.backup"):
            files.append(path)
    return sorted(files)


def write_storage_file(path: Path, text: str) -> bool:
    """Write Matter storage even when Docker left the file root-owned."""
    try:
        path.write_text(text, encoding="utf-8")
        return True
    except OSError:
        pass
    fd, tmp_name = tempfile.mkstemp(prefix="yarbo-matter-", suffix=".json")
    os.close(fd)
    tmp = Path(tmp_name)
    try:
        tmp.write_text(text, encoding="utf-8")
        copied = run_docker(["cp", str(tmp), f"{DOCKER_NAME}:/data/{path.name}"], timeout=15.0)
        if copied.returncode == 0:
            return True
        sudo_cp = subprocess.run(
            ["sudo", "-n", "cp", str(tmp), str(path)],
            capture_output=True,
            text=True,
            timeout=10,
        )
        return sudo_cp.returncode == 0
    except (OSError, subprocess.TimeoutExpired):
        return False
    finally:
        try:
            tmp.unlink()
        except OSError:
            pass


def read_storage_file(path: Path) -> str | None:
    """Read Matter storage even when Docker left the file root:600."""
    try:
        return path.read_text(encoding="utf-8")
    except OSError:
        pass
    fd, tmp_name = tempfile.mkstemp(prefix="yarbo-matter-read-", suffix=".json")
    os.close(fd)
    tmp = Path(tmp_name)
    try:
        copied = run_docker(["cp", f"{DOCKER_NAME}:/data/{path.name}", str(tmp)], timeout=15.0)
        if copied.returncode == 0:
            return tmp.read_text(encoding="utf-8")
        sudo_cat = subprocess.run(
            ["sudo", "-n", "cat", str(path)],
            capture_output=True,
            text=True,
            timeout=10,
        )
        if sudo_cat.returncode == 0:
            return sudo_cat.stdout
        return None
    except (OSError, subprocess.TimeoutExpired, UnicodeDecodeError):
        return None
    finally:
        try:
            tmp.unlink()
        except OSError:
            pass


def ensure_storage_readable() -> None:
    """Docker bind-mounts are often root:600; the panel user cannot flatten those files."""
    try:
        STORAGE.mkdir(parents=True, exist_ok=True)
        try:
            os.chmod(STORAGE, 0o755)
        except OSError:
            pass
        for path in storage_json_files():
            try:
                os.chmod(path, 0o644)
            except OSError:
                pass
        for path in STORAGE.glob("*.ini"):
            try:
                os.chmod(path, 0o644)
            except OSError:
                pass
    except OSError:
        pass
    run_docker(
        [
            "exec",
            DOCKER_NAME,
            "sh",
            "-c",
            "chmod a+r /data/*.json /data/*.json.backup /data/*.ini 2>/dev/null; chmod a+X /data",
        ],
        timeout=8.0,
    )


def restore_chip_backups() -> bool:
    restored = False
    chip = STORAGE / "chip.json"
    backup = STORAGE / "chip.json.backup"
    if backup.is_file() and (not chip.is_file() or chip.stat().st_size < 32):
        shutil.copy2(backup, chip)
        restored = True
    for path in list(STORAGE.glob("*.json.backup")):
        primary = Path(str(path)[: -len(".backup")])
        if path.name == "chip.json.backup":
            continue
        if path.is_file() and (not primary.is_file() or primary.stat().st_size < 32):
            shutil.copy2(path, primary)
            restored = True
    return restored


_nodes_disk_cache: list[dict[str, Any]] | None = None
_nodes_disk_cache_at = 0.0
_NODES_DISK_CACHE_S = 2.0


def nodes_from_disk(*, bypass_cache: bool = False) -> list[dict[str, Any]]:
    """Hue Bridge fabric dumps are large — cache briefly so Spot taps do not re-parse."""
    global _nodes_disk_cache, _nodes_disk_cache_at
    now = time.time()
    if (
        not bypass_cache
        and _nodes_disk_cache is not None
        and (now - _nodes_disk_cache_at) < _NODES_DISK_CACHE_S
    ):
        return _nodes_disk_cache
    found: dict[int, dict[str, Any]] = {}
    for path in storage_json_files():
        if path.name in ("chip.json", "chip.json.backup"):
            continue
        try:
            data = json.loads(path.read_text(encoding="utf-8"))
        except (OSError, UnicodeDecodeError, json.JSONDecodeError):
            continue
        for row in nodes_from_result(data):
            if not isinstance(row, dict):
                continue
            try:
                node_id = int(row.get("node_id") or row.get("nodeId") or 0)
            except (TypeError, ValueError):
                node_id = 0
            if node_id <= 0:
                continue
            prev = found.get(node_id)
            prev_attrs = prev.get("attributes") if isinstance(prev, dict) else None
            new_attrs = row.get("attributes") if isinstance(row.get("attributes"), dict) else {}
            if prev is None or (isinstance(new_attrs, dict) and len(new_attrs) > len(prev_attrs or {})):
                found[node_id] = row
    rows = [found[key] for key in sorted(found)]
    _nodes_disk_cache = rows
    _nodes_disk_cache_at = now
    return rows


def rewrite_device_id(device_id: str, old_node: int, new_node: int) -> str:
    if not isinstance(device_id, str) or ":" not in device_id:
        return device_id
    node_s, rest = device_id.split(":", 1)
    try:
        if int(node_s) == old_node:
            return f"{new_node}:{rest}"
    except ValueError:
        pass
    return device_id


def looks_like_matter_device_id(value: str) -> bool:
    """True for node:endpoint ids (including Hue endpoints that look like clock times)."""
    if not isinstance(value, str) or ":" not in value:
        return False
    if value.startswith("unifi:") or value.startswith("scene:"):
        return False
    node_s, rest = value.split(":", 1)
    if not node_s.isdigit() or not rest.isdigit():
        return False
    try:
        return int(node_s) > 0 and int(rest) > 0
    except ValueError:
        return False


def normalize_hue_label(name: str) -> str:
    return " ".join(str(name or "").strip().lower().split())


# Hue BSB Bridged light/plug children use high endpoint numbers. Endpoints 1–2
# are root/proxy junk — runtime toasted Matter server timed out (13:2 On).
HUE_MIN_BRIDGED_ENDPOINT = 10


def hue_bridged_endpoint_ok(endpoint: int) -> bool:
    try:
        return int(endpoint) >= HUE_MIN_BRIDGED_ENDPOINT
    except (TypeError, ValueError):
        return False


def _hue_skip_endpoint_label(name: str) -> bool:
    label = normalize_hue_label(name)
    if not label:
        return True
    if label.startswith("bsb00") or label.startswith("hue bridge"):
        return True
    # Dummy Hue Bridge child rows are often "BSB003 96".
    if re.fullmatch(r"bsb00\d+(?:\s+\d+)?", label):
        return True
    return False


def _hue_label_is_generic(label: str) -> bool:
    """True for Matter/Hue placeholder labels that must never drive rematch."""
    key = normalize_hue_label(label)
    if not key or _hue_skip_endpoint_label(key):
        return True
    if key in {
        "light",
        "lamp",
        "bulb",
        "device",
        "switch",
        "plug",
        "outlet",
        "on/off light",
        "on off light",
        "dimmable light",
        "extended color light",
        "color temperature light",
        "bridged node",
        "hue",
        "signify",
        "utility",  # FixedLabel junk seen rematching 4 Home lights onto one ep
    }:
        return True
    # "BSB003 12" / "Light 5" leftovers
    if looks_like_leftover_hue_endpoint(key, "", "", 0):
        return True
    if re.fullmatch(r"(?:light|lamp|bulb|device|switch)\s+\d+", key):
        return True
    return False


def match_hue_live_id(label: str, live_by_name: dict[str, str]) -> str | None:
    """Map a Home display name onto a live Hue endpoint id.

    Exact match first. Then longest live Matter label that is a prefix/extension
    of the Home name ("Spot 2" ↔ "Spot 2 Vestaboard"). Never match generics.
    """
    key = normalize_hue_label(label)
    if not key or _hue_label_is_generic(key) or not isinstance(live_by_name, dict):
        return None
    hit = live_by_name.get(key)
    if hit:
        return hit
    scored: list[tuple[int, str, str]] = []
    for live_name, device_id in live_by_name.items():
        live_key = normalize_hue_label(live_name)
        if (
            not live_key
            or _hue_label_is_generic(live_key)
            or len(live_key) < 4
            or not device_id
        ):
            continue
        if key == live_key:
            return device_id
        if key.startswith(live_key + " ") or live_key.startswith(key + " "):
            scored.append((len(live_key), live_key, str(device_id)))
    if not scored:
        return None
    scored.sort(reverse=True)
    top_len, _top_name, top_id = scored[0]
    for length, _name, device_id in scored[1:]:
        if length < top_len:
            break
        if device_id != top_id:
            return None
    return top_id


def hue_named_endpoints_from_attributes(node_id: int, attributes: dict[str, Any]) -> dict[str, str]:
    """normalized light name -> device id from a Matter node attribute dump.

    Hue puts the bulb name on the Bridged Node parent and On/Off on a child that
    is often still labeled "BSB003 96". Use parent names the same way flatten does.
    """
    out: dict[str, str] = {}
    if node_id <= 0 or not isinstance(attributes, dict):
        return out
    vendor = attr_str(attributes, 0, DEVICE_INFO, ATTR_VENDOR_NAME)
    product = attr_str(attributes, 0, DEVICE_INFO, ATTR_PRODUCT_NAME)
    source = attr_str(attributes, 0, DEVICE_INFO, ATTR_NODE_LABEL) or product or vendor
    parent_names = bridged_parent_names(attributes, vendor, product, source)
    for endpoint in sorted(endpoint_ids(attributes)):
        if endpoint <= 0:
            continue
        type_ids = device_type_ids(attr_raw(attributes, endpoint, DESCRIPTOR, ATTR_DEVICE_TYPES))
        if DEVTYPE_AGGREGATOR in type_ids:
            continue
        parts = parts_list(attributes, endpoint)
        if is_composed_parent(type_ids, parts):
            continue
        if not (
            attr_raw(attributes, endpoint, ON_OFF, ATTR_ON_OFF) is not None
            or endpoint_has_cluster(attributes, endpoint, ON_OFF)
        ):
            continue
        name = endpoint_name(attributes, endpoint, vendor, product)
        inherited = parent_names.get(endpoint) or ""
        if inherited and (
            not name
            or _hue_skip_endpoint_label(name)
            or looks_like_leftover_hue_endpoint(name, product, source, endpoint)
        ):
            name = inherited
        if _hue_skip_endpoint_label(name) or looks_like_leftover_hue_endpoint(
            name, product, source, endpoint
        ):
            continue
        key = normalize_hue_label(name)
        if not key:
            continue
        out[key] = f"{node_id}:{endpoint}"
    return out


def hue_endpoint_labels_from_attributes(attributes: dict[str, Any]) -> dict[int, str]:
    """endpoint -> normalized light name (Bridged Node parent aware)."""
    labels: dict[int, str] = {}
    if not isinstance(attributes, dict):
        return labels
    # Reuse name->id map with a throwaway node id, then invert.
    named = hue_named_endpoints_from_attributes(1, attributes)
    for name, device_id in named.items():
        try:
            ep = int(str(device_id).split(":", 1)[1])
        except (IndexError, ValueError):
            continue
        labels[ep] = name
    return labels


def _matter_node_by_id(node_id: int, *, allow_rpc: bool = True) -> dict[str, Any] | None:
    """Live get_node when allowed, else richest disk dump.

    Stale disk for a re-paired Hue Bridge made rematch no-op onto the same wrong
    endpoint numbers. Adopt must prefer a live attribute dump.
    """
    if node_id <= 0:
        return None
    best: dict[str, Any] | None = None
    best_n = -1
    for row in nodes_from_disk():
        if not isinstance(row, dict):
            continue
        try:
            nid = int(row.get("node_id") or row.get("nodeId") or 0)
        except (TypeError, ValueError):
            nid = 0
        if nid != node_id:
            continue
        attrs = row.get("attributes") if isinstance(row.get("attributes"), dict) else {}
        n = len(attrs)
        if n > best_n:
            best = row
            best_n = n
    if not allow_rpc:
        return best
    rpc = matter_rpc(
        "get_node",
        {"node_id": node_id},
        timeout=10.0,
        channel=POLL_CHANNEL,
        listen=False,
        retries=1,
    )
    node = rpc.get("result") if rpc.get("ok") else None
    if isinstance(node, dict):
        attrs = node.get("attributes") if isinstance(node.get("attributes"), dict) else {}
        if len(attrs) >= max(1, best_n):
            return node
    return best


def hue_unique_name_map(
    rows: list[dict[str, Any]],
    node_id: int,
    *,
    kinds: set[str],
) -> dict[str, str]:
    """unique non-generic name -> device id for rows whose kind is in kinds."""
    found: dict[str, str] = {}
    ambiguous: set[str] = set()
    want = {str(k) for k in kinds}
    for row in rows:
        if not isinstance(row, dict):
            continue
        try:
            row_node = int(row.get("node_id") or 0)
            row_ep = int(row.get("endpoint") or 0)
        except (TypeError, ValueError):
            row_node = 0
            row_ep = 0
        if row_node != node_id:
            continue
        # Never rematch onto Hue root/proxy endpoints (13:2 timed out under v175).
        if not hue_bridged_endpoint_ok(row_ep):
            continue
        kind = str(row.get("kind") or "")
        if kind not in want:
            continue
        if not row.get("has_on_off") and kind not in ("light",):
            continue
        name = normalize_hue_label(str(row.get("name") or ""))
        if _hue_label_is_generic(name):
            continue
        device_id = str(row.get("id") or "")
        if not looks_like_matter_device_id(device_id):
            continue
        prev = found.get(name)
        if prev and prev != device_id:
            ambiguous.add(name)
            continue
        found[name] = device_id
    for name in ambiguous:
        found.pop(name, None)
    return found


def hue_unique_light_name_map(rows: list[dict[str, Any]], node_id: int) -> dict[str, str]:
    """Back-compat: unique light names only (never plugs/sensors)."""
    return hue_unique_name_map(rows, node_id, kinds={"light"})


def hue_plug_rematch_name_map(rows: list[dict[str, Any]], node_id: int) -> dict[str, str]:
    """Unique plug names, plus Bridged On/Off lights Hue still types as lights.

    Fly Killer stuck on 13:2 with Home kind=plug could not rematch while the live
    Bridge child was still kind=light — plug-only maps missed it and taps toasted
    "not a Bridged light". Plug ids win; light-only names are fallbacks. Callers
    must force kind=plug and strip dimmers after a match.
    """
    plugs = hue_unique_name_map(rows, node_id, kinds={"plug"})
    lights = hue_unique_name_map(rows, node_id, kinds={"light"})
    merged = dict(lights)
    merged.update(plugs)
    return merged


def hue_named_endpoints(node_id: int, *, prefer_attributes: bool = False) -> dict[str, str]:
    """normalized light name -> device id for endpoints on a Hue Bridge node.

    Rematch must use the same flatten_nodes naming as Look for devices, keep only
    unique non-generic labels, and prefer a live get_node attribute dump.
    """
    if node_id <= 0:
        return {}

    def from_live() -> dict[str, str]:
        return hue_unique_light_name_map(current_live_devices(), node_id)

    def from_flatten() -> dict[str, str]:
        node = _matter_node_by_id(node_id, allow_rpc=prefer_attributes)
        if not isinstance(node, dict):
            return {}
        rows = flatten_nodes([node])
        return hue_unique_light_name_map(rows, node_id)

    if prefer_attributes:
        out = from_flatten()
        if out:
            return out
        return from_live()

    out = from_live()
    if len(out) >= 2:
        return out
    for key, device_id in from_flatten().items():
        out.setdefault(key, device_id)
    return out


def home_device_labels() -> dict[str, str]:
    """device id -> display name from home.json names + last_devices + live rows."""
    labels: dict[str, str] = {}
    path = ROOT / "data" / "home.json"
    try:
        store = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError):
        store = {}
    names = store.get("names") if isinstance(store, dict) else None
    if isinstance(names, dict):
        for key, value in names.items():
            kid = str(key or "")
            label = normalize_hue_label(str(value or ""))
            if looks_like_matter_device_id(kid) and label:
                labels[kid] = label
    if isinstance(store, dict):
        for row in store.get("last_devices") or []:
            if not isinstance(row, dict):
                continue
            device_id = str(row.get("id") or "")
            label = normalize_hue_label(str(row.get("name") or ""))
            if looks_like_matter_device_id(device_id) and label and device_id not in labels:
                labels[device_id] = label
    for row in current_live_devices():
        if not isinstance(row, dict):
            continue
        device_id = str(row.get("id") or "")
        label = normalize_hue_label(str(row.get("name") or ""))
        if looks_like_matter_device_id(device_id) and label and device_id not in labels:
            labels[device_id] = label
    return labels


def home_device_kinds() -> dict[str, str]:
    """device id -> kind from last_devices + live rows."""
    kinds: dict[str, str] = {}
    path = ROOT / "data" / "home.json"
    try:
        store = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError):
        store = {}
    if isinstance(store, dict):
        for row in store.get("last_devices") or []:
            if not isinstance(row, dict):
                continue
            device_id = str(row.get("id") or "")
            kind = str(row.get("kind") or "").strip().lower()
            if looks_like_matter_device_id(device_id) and kind:
                kinds[device_id] = kind
    for row in current_live_devices():
        if not isinstance(row, dict):
            continue
        device_id = str(row.get("id") or "")
        kind = str(row.get("kind") or "").strip().lower()
        if looks_like_matter_device_id(device_id) and kind and device_id not in kinds:
            kinds[device_id] = kind
    return kinds


def _hue_rematch_kind_bucket(kind: str) -> str:
    """Collapse Home/Matter kinds into rematch buckets so plugs stay plugs."""
    k = str(kind or "").strip().lower()
    if k in ("plug", "relay"):
        return "plug"
    if k in ("switch",):
        return "switch"
    if k in ("light", ""):
        return "light"
    return k


def rematch_home_to_live_hue_node(
    node_id: int,
    *,
    also_from_nodes: list[int] | None = None,
) -> dict[str, Any]:
    """Rewrite Home ids onto live Matter endpoints matched by light name.

    Blind node remaps (12:ep -> 13:ep) fail when a second Hue Bridge pairing uses
    different endpoint numbers. Prefer live Bridge attributes (with Bridged Node
    parent names). Also map stale endpoint numbers via the *old* Bridge disk dump
    so rooms rematch even when home.json only renamed a few lights.
    """
    node = _matter_node_by_id(node_id, allow_rpc=True)
    flat_rows = flatten_nodes([node]) if isinstance(node, dict) else []
    live_rows = [
        r
        for r in current_live_devices()
        if isinstance(r, dict)
        and int(r.get("node_id") or 0) == int(node_id)
    ]
    # After start_listening the in-memory dump has real bulb names; a stale
    # disk/get_node attribute map often still has the old endpoint numbers.
    named_live = sum(
        1
        for r in live_rows
        if r.get("has_on_off")
        and not _hue_label_is_generic(normalize_hue_label(str(r.get("name") or "")))
    )
    if named_live >= 3:
        flat_rows = live_rows
    elif not flat_rows:
        flat_rows = live_rows or [r for r in current_live_devices() if isinstance(r, dict)]
    live_by_bucket: dict[str, dict[str, str]] = {
        "light": hue_unique_name_map(flat_rows, node_id, kinds={"light"}),
        "plug": hue_unique_name_map(flat_rows, node_id, kinds={"plug"}),
        "switch": hue_unique_name_map(flat_rows, node_id, kinds={"switch"}),
    }
    live_by_name = {}
    for bucket_map in live_by_bucket.values():
        live_by_name.update(bucket_map)
    if not live_by_name:
        return {
            "ok": False,
            "changed": 0,
            "matched": [],
            "live_names": 0,
            "error": "No named Hue endpoints on the live Bridge yet.",
            "node_id": node_id,
        }
    labels = home_device_labels()
    kinds = home_device_kinds()
    # Old Bridge fabric still knows which bulb lived at each endpoint number.
    old_ep_name: dict[int, str] = {}
    for extra in also_from_nodes or []:
        try:
            old_nid = int(extra)
        except (TypeError, ValueError):
            continue
        if old_nid <= 0 or old_nid == node_id:
            continue
        # Dead Bridge: do not get_node (times out). Disk fabric still has labels.
        old_node = None
        for row in nodes_from_disk():
            if not isinstance(row, dict):
                continue
            try:
                nid = int(row.get("node_id") or row.get("nodeId") or 0)
            except (TypeError, ValueError):
                nid = 0
            if nid == old_nid:
                old_node = row
                break
        if not isinstance(old_node, dict):
            continue
        old_attrs = old_node.get("attributes") if isinstance(old_node.get("attributes"), dict) else {}
        for ep, name in hue_endpoint_labels_from_attributes(old_attrs).items():
            if _hue_label_is_generic(name):
                continue
            old_ep_name.setdefault(ep, name)

    matched: list[dict[str, str]] = []
    changed = 0
    accept_nodes = {node_id}
    for extra in also_from_nodes or []:
        try:
            accept_nodes.add(int(extra))
        except (TypeError, ValueError):
            pass

    # Candidates: every Home / live id on these nodes (not only renamed ones).
    candidates: set[str] = set()
    for device_id in list(labels.keys()):
        try:
            nid = int(device_id.split(":", 1)[0])
        except ValueError:
            continue
        if nid in accept_nodes:
            candidates.add(device_id)
    path = ROOT / "data" / "home.json"
    try:
        store = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError):
        store = {}
    if isinstance(store, dict):
        for key in ("names", "rooms", "groups"):
            block = store.get(key)
            if isinstance(block, dict):
                for kid in block.keys():
                    kid_s = str(kid or "")
                    if looks_like_matter_device_id(kid_s):
                        try:
                            if int(kid_s.split(":", 1)[0]) in accept_nodes:
                                candidates.add(kid_s)
                        except ValueError:
                            pass
        for row in store.get("last_devices") or []:
            if not isinstance(row, dict):
                continue
            kid_s = str(row.get("id") or "")
            if looks_like_matter_device_id(kid_s):
                try:
                    if int(kid_s.split(":", 1)[0]) in accept_nodes:
                        candidates.add(kid_s)
                except ValueError:
                    pass
        # Hidden ungrouped rows used to be skipped (no rooms/groups key), so
        # rematch left hidden on the old id and the tile came back after Update.
        for raw in store.get("hidden") or []:
            kid_s = str(raw or "")
            if looks_like_matter_device_id(kid_s):
                try:
                    if int(kid_s.split(":", 1)[0]) in accept_nodes:
                        candidates.add(kid_s)
                except ValueError:
                    pass
    for row in current_live_devices():
        if not isinstance(row, dict):
            continue
        kid_s = str(row.get("id") or "")
        if not looks_like_matter_device_id(kid_s):
            continue
        try:
            if int(kid_s.split(":", 1)[0]) in accept_nodes:
                candidates.add(kid_s)
        except ValueError:
            pass

    already = {m["from"] for m in matched}

    def apply_remap(device_id: str, new_id: str, label: str, *, kind: str) -> None:
        nonlocal changed
        if device_id in already or not new_id or new_id == device_id:
            return
        target = next(
            (
                row
                for row in flat_rows
                if isinstance(row, dict) and str(row.get("id") or "") == new_id
            ),
            None,
        )
        if rematch_target_collides(device_id, new_id, label):
            print(
                f"matter: Hue bulk rematch refused {device_id} -> {new_id} "
                f"(collides with another Home device) ({label})",
                flush=True,
            )
            return
        n = persist_remapped_endpoint(device_id, new_id)
        if n is None:
            print(
                f"matter: Hue bulk rematch deferred {device_id} -> {new_id} "
                f"(home.json lock busy) ({label})",
                flush=True,
            )
            return
        remap_live_device_id(device_id, new_id)
        try:
            new_ep = int(new_id.split(":", 1)[1])
        except (IndexError, ValueError):
            new_ep = 0
        # Hue often types plugs as lights — Home plug rematch must keep plug.
        want = str(kind or "").strip().lower()
        target_kind = (
            "plug"
            if want == "plug"
            else str((target or {}).get("kind") or kind or "light")
        )
        with _live_lock:
            found = False
            for row in _live_devices:
                if not isinstance(row, dict):
                    continue
                if str(row.get("id") or "") in (device_id, new_id):
                    row["id"] = new_id
                    row["node_id"] = node_id
                    if new_ep:
                        row["endpoint"] = new_ep
                    row["available"] = True
                    row["has_on_off"] = True
                    row["kind"] = target_kind
                    # Plugs/relays must not inherit light sliders from a bad remap.
                    if target_kind in ("plug", "relay", "switch"):
                        row["dimmable"] = False
                        row["colorable"] = False
                        row["color_hs"] = False
                        row["color_xy"] = False
                        row["color_ct"] = False
                        row["brightness"] = None
                        row["color_hex"] = ""
                    elif isinstance(target, dict):
                        for key in (
                            "dimmable",
                            "colorable",
                            "color_hs",
                            "color_xy",
                            "color_ct",
                            "brightness",
                            "color_hex",
                        ):
                            if key in target:
                                row[key] = target.get(key)
                    if label and not _hue_skip_endpoint_label(label) and not _hue_label_is_generic(label):
                        # Keep Home custom names; only fill blank Matter labels.
                        if not str(row.get("name") or "").strip():
                            row["name"] = label
                    found = True
            if not found and new_ep:
                row = {
                    "id": new_id,
                    "node_id": node_id,
                    "endpoint": new_ep,
                    "name": label,
                    "kind": target_kind,
                    "available": True,
                    "has_on_off": True,
                    "bridge": True,
                    "dimmable": False,
                    "colorable": False,
                }
                if isinstance(target, dict):
                    row = _prefer_richer_row(row, target)
                    row["id"] = new_id
                    row["node_id"] = node_id
                    row["endpoint"] = new_ep
                    row["kind"] = target_kind
                    row["available"] = True
                _live_devices.append(row)
        changed += max(1, int(n or 0))
        matched.append({"from": device_id, "to": new_id, "name": label, "kind": target_kind})
        already.add(device_id)
        if target_kind in ("plug", "relay", "switch"):
            persist_home_device_kind(new_id, target_kind)

    home_sample = sorted({labels[d] for d in candidates if labels.get(d) and not _hue_label_is_generic(labels[d])})[:12]
    live_sample = sorted(live_by_name.keys())[:12]
    taken_live: set[str] = set()

    for device_id in sorted(candidates):
        try:
            ep = int(device_id.split(":", 1)[1])
        except (IndexError, ValueError):
            continue
        home_kind = _hue_rematch_kind_bucket(kinds.get(device_id) or "light")
        if home_kind not in ("light", "plug", "switch"):
            continue
        label = labels.get(device_id) or ""
        if not label:
            for row in current_live_devices():
                if isinstance(row, dict) and str(row.get("id") or "") == device_id:
                    label = normalize_hue_label(str(row.get("name") or ""))
                    break
        # Prefer a unique live plug name even when Home still says light
        # (Fly Killer dimmers after a bad rematch).
        plug_bucket = live_by_bucket.get("plug") or {}
        if label and match_hue_live_id(label, plug_bucket):
            home_kind = "plug"
        bucket = live_by_bucket.get(home_kind) or {}
        # Load-relay switches can also match lights with On/Off.
        search_maps = [bucket]
        if home_kind == "switch":
            search_maps.append(live_by_bucket.get("light") or {})
        elif home_kind == "light":
            pass
        elif home_kind == "plug":
            # Plugs may be typed as On/Off lights under the SAME unique name
            # (Fountain / Fly Killer). Use the plug+light fallback map — never
            # a second pass over the whole light map (that risked landing a plug
            # on another bulb when names were confused).
            search_maps = [hue_plug_rematch_name_map(flat_rows, node_id)]

        new_id = None
        used = label
        for name_map in search_maps:
            new_id = match_hue_live_id(label, name_map) if label else None
            if new_id:
                break
        if not new_id:
            bridge_label = old_ep_name.get(ep) or ""
            if bridge_label and not _hue_label_is_generic(bridge_label):
                if match_hue_live_id(bridge_label, plug_bucket) or match_hue_live_id(
                    bridge_label, live_by_bucket.get("light") or {}
                ):
                    if match_hue_live_id(bridge_label, plug_bucket) or name_looks_plug(
                        bridge_label
                    ):
                        home_kind = "plug"
                        search_maps = [
                            plug_bucket,
                            live_by_bucket.get("light") or {},
                        ]
                for name_map in search_maps:
                    new_id = match_hue_live_id(bridge_label, name_map)
                    if new_id:
                        used = bridge_label
                        break
        if not new_id:
            continue
        try:
            _nid, new_ep = parse_id(new_id)
        except ValueError:
            continue
        if not hue_bridged_endpoint_ok(new_ep):
            print(
                f"matter: Hue rematch skipped bad endpoint {new_id} ({used})",
                flush=True,
            )
            continue
        if new_id == device_id:
            if home_kind == "plug":
                patch_live_device(
                    device_id,
                    {
                        "kind": "plug",
                        "dimmable": False,
                        "colorable": False,
                        "color_hs": False,
                        "color_xy": False,
                        "color_ct": False,
                        "brightness": None,
                        "color_hex": "",
                    },
                    sticky=True,
                )
                persist_home_device_kind(device_id, "plug")
            continue
        if new_id in taken_live:
            continue
        apply_remap(device_id, new_id, used or label, kind=home_kind)
        taken_live.add(new_id)

    err = None
    if not (changed or matched):
        err = (
            "Home names did not match live Hue endpoint labels. "
            f"home={home_sample or ['(none)']} live={live_sample or ['(none)']}."
        )
    return {
        "ok": True,
        "changed": changed,
        "matched": matched,
        "live_names": len(live_by_name),
        "home_sample": home_sample,
        "live_sample": live_sample,
        "node_id": node_id,
        "error": err,
    }


def remap_home_node_id(store: dict[str, Any], old_node: int, new_node: int) -> int:
    """Rewrite home.json-style ids from old_node:x to new_node:x. Returns how many strings changed."""
    if old_node == new_node or old_node <= 0 or new_node <= 0:
        return 0
    changed = 0

    def one(value: Any) -> Any:
        nonlocal changed
        if isinstance(value, str) and ":" in value:
            rewritten = rewrite_device_id(value, old_node, new_node)
            if rewritten != value:
                changed += 1
            return rewritten
        return value

    for key in ("names", "rooms", "groups"):
        mapping = store.get(key)
        if not isinstance(mapping, dict):
            continue
        next_map: dict[str, Any] = {}
        for map_key, map_val in mapping.items():
            if rewrite_device_id(str(map_key), old_node, new_node) == str(map_key):
                next_map[str(map_key)] = map_val
        for map_key, map_val in mapping.items():
            new_key = one(map_key)
            if new_key == map_key:
                continue
            next_map[str(new_key)] = map_val
        store[key] = next_map
    hidden = store.get("hidden")
    if isinstance(hidden, list):
        store["hidden"] = [one(item) for item in hidden]
    order = store.get("device_order")
    if isinstance(order, list):
        store["device_order"] = [one(item) for item in order]
    paper = store.get("paper")
    if isinstance(paper, dict):
        store["paper"] = {
            pk: [one(item) for item in lst] if isinstance(lst, list) else lst
            for pk, lst in paper.items()
        }
    for scene in store.get("scenes") or []:
        if not isinstance(scene, dict):
            continue
        actions = scene.get("actions")
        if not isinstance(actions, list):
            continue
        for action in actions:
            if isinstance(action, dict) and "id" in action:
                action["id"] = one(action.get("id"))
    devices = store.get("last_devices")
    if isinstance(devices, list):
        for row in devices:
            if not isinstance(row, dict):
                continue
            if "id" in row:
                row["id"] = one(row.get("id"))
            try:
                if int(row.get("node_id") or 0) == old_node:
                    row["node_id"] = new_node
                    changed += 1
            except (TypeError, ValueError):
                pass
    return changed


def rematch_target_collides(old_id: str, new_id: str, label: str) -> bool:
    """True when new_id already belongs to a differently named Home device.

    Remapping Fountain onto Pond Wall Light's endpoint merged live rows so taps
    on one tile controlled the other, and room assigns followed the wrong id.
    """
    if not new_id or new_id == old_id:
        return False
    key = normalize_hue_label(label)
    if not key or _hue_label_is_generic(key):
        return False

    def other_name(raw: str) -> bool:
        held = normalize_hue_label(raw)
        if not held or _hue_label_is_generic(held) or held == key:
            return False
        if key.startswith(held + " ") or held.startswith(key + " "):
            return False
        return True

    labels = home_device_labels()
    if other_name(str(labels.get(new_id) or "")):
        return True
    path = ROOT / "data" / "home.json"
    try:
        store = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError):
        store = {}
    if isinstance(store, dict):
        for row in store.get("last_devices") or []:
            if not isinstance(row, dict):
                continue
            if str(row.get("id") or "") != new_id:
                continue
            if other_name(str(row.get("name") or "")):
                return True
    live = live_row(new_id) or {}
    if other_name(str(live.get("name") or "")):
        return True
    return False


def rematch_one_hue_device(device_id: str, *, allow_rpc: bool = False) -> str | None:
    """Remap a single Home Hue id onto the live Bridge by unique name.

    Only rewrites that one existing Home id. Never invents vacuums/heaters and
    never maps plugs onto light endpoints. Used after a Matter timeout when
    blind 12:ep→13:ep still aims at the wrong CHIP endpoint.
    """
    try:
        node_id, cur_ep = parse_id(device_id)
    except ValueError:
        return None
    live = hue_bridge_replacement_fast(node_id) or node_id
    if not (is_hue_bridge_node(node_id) or is_hue_bridge_node(live)):
        return None
    target = live
    bad_ep = not hue_bridged_endpoint_ok(cur_ep)
    # Junk Home endpoints (13:2) need a live get_node flatten — listen dumps often
    # keep BSB003 labels on the On/Off child while "Fly Killer" sits on the parent.
    if bad_ep:
        allow_rpc = True
    labels = home_device_labels()
    kinds = home_device_kinds()
    label = normalize_hue_label(str(labels.get(device_id) or ""))
    if not label:
        held = live_row(device_id) or {}
        label = normalize_hue_label(str(held.get("name") or ""))
    if not label or _hue_label_is_generic(label):
        return None
    home_kind = _hue_rematch_kind_bucket(kinds.get(device_id) or "light")
    if name_looks_plug(label):
        home_kind = "plug"
    if home_kind not in ("light", "plug", "switch"):
        return None
    live_rows = [
        r
        for r in current_live_devices()
        if isinstance(r, dict) and int(r.get("node_id") or 0) == int(target)
    ]
    named_live = sum(
        1
        for r in live_rows
        if r.get("has_on_off")
        and not _hue_label_is_generic(normalize_hue_label(str(r.get("name") or "")))
    )
    # Start from the listen dump, then overlay a live attribute flatten so
    # Bridged-parent names (Fly Killer) replace BSB003 child labels. Junk Home
    # endpoints always take that overlay — otherwise rematch stays on 13:2
    # while Fountain (already on a Bridged child) keeps working.
    by_id: dict[str, dict[str, Any]] = {}
    for row in live_rows:
        if isinstance(row, dict) and row.get("id"):
            by_id[str(row["id"])] = row
    want_attrs = bad_ep or allow_rpc or named_live < 3
    if want_attrs:
        node = _matter_node_by_id(target, allow_rpc=allow_rpc or bad_ep)
        if isinstance(node, dict):
            for row in flatten_nodes([node]):
                if isinstance(row, dict) and row.get("id"):
                    by_id[str(row["id"])] = row
    flat: list[dict[str, Any]] = list(by_id.values())
    if not flat:
        return None
    plug_map = hue_unique_name_map(flat, target, kinds={"plug"})
    plug_fallback = hue_plug_rematch_name_map(flat, target)
    # Home last_devices may still say "light" after a bad rematch (Fly Killer).
    # Live Bridge may still type the child as light — fall back by unique name.
    if match_hue_live_id(label, plug_map) or (
        match_hue_live_id(label, plug_fallback)
        and (home_kind == "plug" or name_looks_plug(label) or bad_ep)
    ):
        home_kind = "plug"
    if home_kind == "plug":
        # Never search light map for plugs — Hue types many plugs as On/Off lights.
        name_map = plug_fallback
    elif home_kind == "switch":
        name_map = hue_unique_name_map(flat, target, kinds={"switch"})
        name_map = {**hue_unique_name_map(flat, target, kinds={"light"}), **name_map}
    else:
        name_map = hue_unique_name_map(flat, target, kinds={"light"})
    new_id = match_hue_live_id(label, name_map)
    if not new_id and bad_ep:
        # Last chance off 13:2: any Bridged On/Off child with this unique name.
        new_id = match_hue_live_id(label, plug_fallback) or match_hue_live_id(
            label, hue_unique_name_map(flat, target, kinds={"light", "plug", "switch"})
        )
        if new_id and (home_kind == "plug" or name_looks_plug(label)):
            home_kind = "plug"
    if not new_id:
        return None
    try:
        _nid, new_ep = parse_id(new_id)
    except ValueError:
        return None
    if not hue_bridged_endpoint_ok(new_ep):
        print(
            f"matter: Hue rematch skipped bad endpoint {new_id} for {device_id} ({label})",
            flush=True,
        )
        return None
    target_row = next(
        (row for row in flat if isinstance(row, dict) and str(row.get("id") or "") == new_id),
        {},
    )
    # Home/plug rematch must not inherit live "light" kind (Hue mis-types plugs).
    patch_kind = "plug" if home_kind == "plug" else str(target_row.get("kind") or home_kind)
    patch = {
        "has_on_off": True,
        "available": True,
        "kind": patch_kind,
    }
    if patch["kind"] in ("plug", "relay", "switch"):
        patch.update(
            {
                "dimmable": False,
                "colorable": False,
                "color_hs": False,
                "color_xy": False,
                "color_ct": False,
                "brightness": None,
                "color_hex": "",
            }
        )
    if new_id != device_id:
        if rematch_target_collides(device_id, new_id, label):
            print(
                f"matter: Hue rematch refused {device_id} -> {new_id} "
                f"(collides with another Home device) ({label})",
                flush=True,
            )
            return None
        persisted = persist_remapped_endpoint(device_id, new_id)
        if persisted is None:
            # Lock busy: keep the old id so rooms/groups stay addressable.
            print(
                f"matter: Hue rematch deferred {device_id} -> {new_id} "
                f"(home.json lock busy) ({label})",
                flush=True,
            )
            return None
        remap_live_device_id(device_id, new_id)
        patch_live_device(new_id, patch, sticky=True)
        if patch["kind"] in ("plug", "relay", "switch"):
            persist_home_device_kind(new_id, patch["kind"])
        print(
            f"matter: Hue one-device rematch {device_id} -> {new_id} ({label})",
            flush=True,
        )
        return new_id
    # Same endpoint but wrong kind/sliders — still repair the live + home rows.
    if patch["kind"] in ("plug", "relay", "switch"):
        patch_live_device(device_id, patch, sticky=True)
        persist_home_device_kind(device_id, patch["kind"])
        print(
            f"matter: Hue repaired {device_id} as {patch['kind']} ({label})",
            flush=True,
        )
    return None


def matter_command_timed_out(result: dict[str, Any]) -> bool:
    err = str(result.get("error") or "").lower()
    return "timed out" in err or "timeout" in err



@contextlib.contextmanager
def home_store_lock(timeout: float = 8.0):
    """Exclusive lock shared with PHP so rematch cannot wipe room/name saves."""
    path = ROOT / "data" / "home.json.lock"
    path.parent.mkdir(parents=True, exist_ok=True)
    fh = open(path, "a+", encoding="utf-8")
    deadline = time.time() + max(0.5, timeout)
    locked = False
    try:
        while True:
            try:
                fcntl.flock(fh.fileno(), fcntl.LOCK_EX | fcntl.LOCK_NB)
                locked = True
                break
            except BlockingIOError:
                if time.time() >= deadline:
                    break
                time.sleep(0.05)
        yield locked
    finally:
        if locked:
            try:
                fcntl.flock(fh.fileno(), fcntl.LOCK_UN)
            except OSError:
                pass
        fh.close()


def read_home_store() -> dict[str, Any] | None:
    path = ROOT / "data" / "home.json"
    try:
        store = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError):
        return None
    return store if isinstance(store, dict) else None


def write_home_store(store: dict[str, Any]) -> bool:
    """Atomic home.json write (caller should hold home_store_lock)."""
    path = ROOT / "data" / "home.json"
    path.parent.mkdir(parents=True, exist_ok=True)
    raw = json.dumps(store, indent=2) + "\n"
    tmp = path.with_suffix(".json.tmp")
    try:
        tmp.write_text(raw, encoding="utf-8")
        os.replace(tmp, path)
        return True
    except OSError:
        try:
            tmp.unlink(missing_ok=True)
        except OSError:
            pass
        return False


def persist_remapped_home(old_node: int, new_node: int) -> int:
    with home_store_lock() as locked:
        if not locked:
            print("matter: home.json lock busy — skip node remap persist", flush=True)
            return 0
        store = read_home_store()
        if store is None:
            return 0
        changed = remap_home_node_id(store, old_node, new_node)
        if changed:
            path = ROOT / "data" / "home.json"
            backup = path.with_suffix(".json.pre-remap")
            if not backup.exists():
                try:
                    shutil.copy2(path, backup)
                except OSError:
                    pass
            write_home_store(store)
        return changed


def rewrite_exact_device_id(value: Any, old_id: str, new_id: str) -> Any:
    if isinstance(value, str) and value == old_id:
        return new_id
    return value


def remap_home_endpoint_id(store: dict[str, Any], old_id: str, new_id: str) -> int:
    """Rewrite one Matter device id to another (same node, new endpoint)."""
    if old_id == new_id or not looks_like_matter_device_id(old_id) or not looks_like_matter_device_id(new_id):
        return 0
    changed = 0

    def one(value: Any) -> Any:
        nonlocal changed
        rewritten = rewrite_exact_device_id(value, old_id, new_id)
        if rewritten != value:
            changed += 1
        return rewritten

    for key in ("names", "rooms", "groups"):
        mapping = store.get(key)
        if not isinstance(mapping, dict):
            continue
        next_map: dict[str, Any] = {}
        # Pass 1: keep entries that stay on the same id.
        for map_key, map_val in mapping.items():
            if rewrite_exact_device_id(map_key, old_id, new_id) == map_key:
                next_map[str(map_key)] = map_val
        # Pass 2: remapped devices overwrite leftovers on the live id so rooms
        # and names follow the light (skipping used to drop assigns).
        for map_key, map_val in mapping.items():
            new_key = one(map_key)
            if new_key == map_key:
                continue
            next_map[str(new_key)] = map_val
        store[key] = next_map
    rooms_map = store.get("rooms") if isinstance(store.get("rooms"), dict) else {}
    hidden = store.get("hidden")
    if isinstance(hidden, list):
        # Remap hidden ids, but never hide a live id that already has a room —
        # that bounced Workbench/Light back to Hidden after every rematch refresh.
        next_hidden: list[Any] = []
        for item in hidden:
            rewritten = one(item)
            if (
                rewritten != item
                and str(rewritten) == str(new_id)
                and str(rooms_map.get(str(new_id)) or "").strip()
            ):
                changed += 1
                continue
            next_hidden.append(rewritten)
        store["hidden"] = next_hidden
    order = store.get("device_order")
    if isinstance(order, list):
        store["device_order"] = [one(item) for item in order]
    paper = store.get("paper")
    if isinstance(paper, dict):
        store["paper"] = {
            pk: [one(item) for item in lst] if isinstance(lst, list) else lst
            for pk, lst in paper.items()
        }
    for scene in store.get("scenes") or []:
        if not isinstance(scene, dict):
            continue
        actions = scene.get("actions")
        if not isinstance(actions, list):
            continue
        for action in actions:
            if isinstance(action, dict) and "id" in action:
                action["id"] = one(action.get("id"))
    devices = store.get("last_devices")
    if isinstance(devices, list):
        try:
            new_ep = int(new_id.split(":", 1)[1])
        except (IndexError, ValueError):
            new_ep = 0
        for row in devices:
            if not isinstance(row, dict):
                continue
            if str(row.get("id") or "") == old_id:
                row["id"] = new_id
                if new_ep > 0:
                    row["endpoint"] = new_ep
                changed += 1
    return changed


def repair_misclassified_hue_plugs() -> int:
    """Force Home Hue plugs off light sliders using the live listen dump.

    Fly Killer stayed a dimmer in the UI until something called rematch_one.
    Home refresh (states) must repair that without waiting for a tap.
    """
    fixed = 0
    live = [r for r in current_live_devices() if isinstance(r, dict)]
    by_node: dict[int, list[dict[str, Any]]] = {}
    for row in live:
        try:
            nid = int(row.get("node_id") or 0)
        except (TypeError, ValueError):
            nid = 0
        if nid > 0 and is_hue_bridge_node(nid):
            by_node.setdefault(nid, []).append(row)
    if not by_node:
        return 0
    labels = home_device_labels()
    for nid, rows in by_node.items():
        plug_map = hue_unique_name_map(rows, nid, kinds={"plug"})
        if not plug_map:
            continue
        # Home ids on this Bridge that uniquely match a live plug name.
        for device_id, label in list(labels.items()):
            try:
                did_node = int(str(device_id).split(":", 1)[0])
            except ValueError:
                continue
            if did_node != nid:
                continue
            if not match_hue_live_id(label, plug_map):
                continue
            before = _hue_rematch_kind_bucket(home_device_kinds().get(device_id) or "light")
            remapped = rematch_one_hue_device(device_id, allow_rpc=False)
            if remapped or before != "plug":
                fixed += 1
        # Live rows that are still painted as lights on a plug endpoint.
        for row in rows:
            did = str(row.get("id") or "")
            if not did or str(row.get("kind") or "") == "plug":
                continue
            name = normalize_hue_label(str(row.get("name") or ""))
            if not name or not match_hue_live_id(name, plug_map):
                continue
            plug_id = match_hue_live_id(name, plug_map)
            if not plug_id:
                continue
            if did != plug_id:
                rematch_one_hue_device(did, allow_rpc=False)
                fixed += 1
                continue
            if row.get("dimmable") or row.get("colorable") or str(row.get("kind") or "") != "plug":
                patch_live_device(
                    did,
                    {
                        "kind": "plug",
                        "dimmable": False,
                        "colorable": False,
                        "color_hs": False,
                        "color_xy": False,
                        "color_ct": False,
                        "brightness": None,
                        "color_hex": "",
                    },
                    sticky=True,
                )
                persist_home_device_kind(did, "plug")
                fixed += 1
    if fixed:
        print(f"matter: repaired {fixed} misclassified Hue plug row(s)", flush=True)
    return fixed


def repair_misclassified_plugs_by_name() -> int:
    """Force GRILLPLATS / *Plug* / Fly Killer rows off light sliders and junk endpoints.

    Hue Bridge often advertises smart plugs as On/Off lights and Home can still
    hold them on 13:2. Rematch by name onto a Bridged child, then strip dimmers.
    """
    fixed = 0
    labels = home_device_labels()
    kinds = home_device_kinds()
    for device_id, label in list(labels.items()):
        try:
            _nid, ep = parse_id(device_id)
        except ValueError:
            continue
        kind = str(kinds.get(device_id) or "")
        wants_plug = kind == "plug" or name_looks_plug(label)
        if not wants_plug:
            continue
        if not hue_bridged_endpoint_ok(ep) or kind != "plug":
            remapped = rematch_one_hue_device(
                device_id, allow_rpc=not hue_bridged_endpoint_ok(ep)
            )
            if remapped:
                fixed += 1
                continue
            # Same Bridged endpoint: rematch forces plug and returns None.
            if kind != "plug" and home_device_kinds().get(device_id) == "plug":
                fixed += 1
                continue
        if kind != "plug" and persist_home_device_kind(device_id, "plug"):
            fixed += 1
    for row in list(current_live_devices()):
        if not isinstance(row, dict):
            continue
        did = str(row.get("id") or "")
        if not did:
            continue
        text = " ".join(
            (
                str(row.get("name") or ""),
                str(row.get("product") or ""),
                str(row.get("source") or ""),
                str(row.get("vendor") or ""),
            )
        )
        try:
            _nid, ep = parse_id(did)
        except ValueError:
            ep = 0
        kind = str(row.get("kind") or "").lower()
        wants_plug = kind == "plug" or name_looks_plug(text)
        if not wants_plug:
            continue
        if not hue_bridged_endpoint_ok(ep):
            remapped = rematch_one_hue_device(did, allow_rpc=True)
            if remapped:
                fixed += 1
                continue
        if kind == "plug" and not row.get("dimmable") and not row.get("colorable"):
            continue
        patch_live_device(
            did,
            {
                "kind": "plug",
                "dimmable": False,
                "colorable": False,
                "color_hs": False,
                "color_xy": False,
                "color_ct": False,
                "brightness": None,
                "color_hex": "",
            },
            sticky=True,
        )
        persist_home_device_kind(did, "plug")
        fixed += 1
    if fixed:
        print(f"matter: repaired {fixed} name-based plug row(s)", flush=True)
    return fixed


def repair_orphaned_hidden() -> int:
    """Move hidden flags onto rematched live ids so hid devices do not reappear.

    After Hue rematch, a device can live at 13:200 while hidden still lists 13:50 —
    the tile comes back until Manage is touched. Follow the name onto the live id.
    """
    with home_store_lock() as locked:
        if not locked:
            return 0
        store = read_home_store()
        if store is None:
            return 0
        hidden = store.get("hidden")
        if not isinstance(hidden, list) or not hidden:
            return 0
        names = store.get("names") if isinstance(store.get("names"), dict) else {}
        rooms = store.get("rooms") if isinstance(store.get("rooms"), dict) else {}
        groups = store.get("groups") if isinstance(store.get("groups"), dict) else {}
        last_by_id: dict[str, str] = {}
        last_by_name: dict[str, str] = {}
        for row in store.get("last_devices") or []:
            if not isinstance(row, dict):
                continue
            did = str(row.get("id") or "")
            label = normalize_hue_label(str(row.get("name") or ""))
            if did:
                last_by_id[did] = label
            if did and label and not _hue_label_is_generic(label):
                last_by_name.setdefault(label, did)
        live_by_id: dict[str, str] = {}
        live_by_name: dict[str, str] = {}
        live_by_node: dict[int, list[str]] = {}
        for row in current_live_devices():
            if not isinstance(row, dict):
                continue
            did = str(row.get("id") or "")
            label = normalize_hue_label(str(row.get("name") or ""))
            if did:
                live_by_id[did] = label
                try:
                    nid = int(did.split(":", 1)[0])
                except ValueError:
                    nid = 0
                if nid > 0:
                    live_by_node.setdefault(nid, []).append(did)
            if did and label and not _hue_label_is_generic(label):
                live_by_name.setdefault(label, did)
        # Custom names keyed by *live* id still identify a rematched orphan when
        # the old hidden id has no names/last_devices entry left after Update.
        name_to_live: dict[str, str] = {}
        for did, label in live_by_id.items():
            custom = normalize_hue_label(str(names.get(did) or ""))
            use = custom if custom and not _hue_label_is_generic(custom) else label
            if use and not _hue_label_is_generic(use):
                name_to_live.setdefault(use, did)
        next_hidden: list[str] = []
        changed = 0
        seen: set[str] = set()
        for raw in hidden:
            hid = str(raw or "").strip()
            if not hid or hid in seen:
                continue
            # Still on the live fabric — keep as-is.
            if hid in live_by_id:
                next_hidden.append(hid)
                seen.add(hid)
                continue
            label = normalize_hue_label(
                str(names.get(hid) or last_by_id.get(hid) or "")
            )
            match = ""
            if label and not _hue_label_is_generic(label):
                match = str(
                    live_by_name.get(label)
                    or name_to_live.get(label)
                    or match_hue_live_id(label, live_by_name)
                    or match_hue_live_id(label, name_to_live)
                    or last_by_name.get(label)
                    or ""
                )
            if not match:
                # Same Bridge node: if rooms/groups already moved onto exactly one
                # live id that shares this node's fabric, follow that rematch.
                try:
                    nid = int(hid.split(":", 1)[0])
                except ValueError:
                    nid = 0
                room = str(rooms.get(hid) or "")
                group = str(groups.get(hid) or "")
                peers = [
                    did
                    for did in live_by_node.get(nid, [])
                    if did != hid
                    and (
                        (room and str(rooms.get(did) or "") == room)
                        or (group and str(groups.get(did) or "") == group)
                        or (
                            label
                            and not _hue_label_is_generic(label)
                            and normalize_hue_label(str(names.get(did) or live_by_id.get(did) or ""))
                            == label
                        )
                    )
                ]
                if len(peers) == 1:
                    match = peers[0]
            # Prefer the rematched live id even when last_devices still lists
            # the old hidden endpoint — otherwise the tile reappears.
            if match and match != hid:
                if match not in seen:
                    next_hidden.append(match)
                    seen.add(match)
                    changed += 1
                    print(
                        f"matter: hidden {hid} followed rematch onto {match} ({label or 'id'})",
                        flush=True,
                    )
                continue
            next_hidden.append(hid)
            seen.add(hid)
        if changed:
            store["hidden"] = next_hidden
            write_home_store(store)
        return changed


def maybe_repair_hue_plugs() -> None:
    """Throttle plug repairs so Home refresh does not rewrite home.json every tick."""
    global _plug_repair_at
    now = time.time()
    if now < _plug_repair_at:
        return
    _plug_repair_at = now + 10.0
    try:
        repair_misclassified_hue_plugs()
        repair_misclassified_plugs_by_name()
        repair_orphaned_hidden()
    except Exception as exc:  # noqa: BLE001
        print(f"matter: Hue plug repair failed: {exc}", flush=True)


def persist_home_device_kind(device_id: str, kind: str) -> bool:
    """Write kind into home.json last_devices so plugs stop rendering as lights."""
    want = str(kind or "").strip().lower()
    if not looks_like_matter_device_id(device_id) or want not in (
        "plug",
        "light",
        "switch",
        "relay",
        "heater",
        "vacuum",
        "sensor",
    ):
        return False
    with home_store_lock() as locked:
        if not locked:
            print("matter: home.json lock busy — skip kind persist", flush=True)
            return False
        store = read_home_store()
        if store is None:
            return False
        devices = store.get("last_devices")
        if not isinstance(devices, list):
            return False
        changed = False
        for row in devices:
            if not isinstance(row, dict):
                continue
            if str(row.get("id") or "") != device_id:
                continue
            if str(row.get("kind") or "").strip().lower() != want:
                row["kind"] = want
                changed = True
            if want in ("plug", "relay", "switch"):
                for key in ("dimmable", "colorable", "color_hs", "color_xy", "color_ct"):
                    if row.get(key):
                        row[key] = False
                        changed = True
                if row.get("brightness") is not None:
                    row["brightness"] = None
                    changed = True
                if row.get("color_hex"):
                    row["color_hex"] = ""
                    changed = True
        if changed:
            write_home_store(store)
        return changed


def persist_remapped_endpoint(old_id: str, new_id: str) -> int | None:
    """Rewrite home.json ids. Returns change count, or None if the lock was busy.

    Callers must NOT remap live rows when this returns None — otherwise Home shows
    the new id while rooms/groups stay on the old id (assigns look unsaved).
    """
    changed = 0
    locked_ok = False
    for attempt in range(4):
        with home_store_lock() as locked:
            if not locked:
                time.sleep(0.05 * (attempt + 1))
                continue
            locked_ok = True
            store = read_home_store()
            if store is None:
                return 0
            changed = remap_home_endpoint_id(store, old_id, new_id)
            if changed:
                write_home_store(store)
            break
    if not locked_ok:
        print("matter: home.json lock busy — skip endpoint remap persist", flush=True)
        return None
    autos_path = ROOT / "data" / "home-automations.json"
    try:
        autos = json.loads(autos_path.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError):
        autos = None
    if isinstance(autos, dict):
        auto_changed = 0

        def walk(value: Any) -> Any:
            nonlocal auto_changed
            if isinstance(value, str):
                rewritten = rewrite_exact_device_id(value, old_id, new_id)
                if rewritten != value:
                    auto_changed += 1
                return rewritten
            if isinstance(value, list):
                return [walk(item) for item in value]
            if isinstance(value, dict):
                return {k: walk(v) for k, v in value.items()}
            return value

        walked = walk(autos)
        if auto_changed and isinstance(walked, dict):
            autos_path.write_text(json.dumps(walked, indent=2) + "\n", encoding="utf-8")
            changed += auto_changed
    return changed


def remap_live_device_id(old_id: str, new_id: str) -> None:
    if old_id == new_id:
        return
    try:
        node_id, new_ep = parse_id(new_id)
    except ValueError:
        return
    with _live_lock:
        old_row = None
        new_row = None
        for row in _live_devices:
            did = str(row.get("id") or "")
            if did == old_id:
                old_row = row
            elif did == new_id:
                new_row = row
        if old_row is None:
            return
        if new_row is not None and new_row is not old_row:
            merged = _prefer_richer_row(new_row, old_row)
            merged["id"] = new_id
            merged["node_id"] = node_id
            merged["endpoint"] = new_ep
            new_row.clear()
            new_row.update(merged)
            _live_devices.remove(old_row)
            return
        old_row["id"] = new_id
        old_row["node_id"] = node_id
        old_row["endpoint"] = new_ep


def remap_device_endpoint(old_id: str, new_endpoint: int) -> str:
    try:
        node_id, _ = parse_id(old_id)
    except ValueError:
        return old_id
    if new_endpoint <= 0:
        return old_id
    new_id = f"{node_id}:{new_endpoint}"
    if new_id == old_id:
        return old_id
    if rematch_target_collides(old_id, new_id, str((live_row(old_id) or {}).get("name") or "")):
        return old_id
    persisted = persist_remapped_endpoint(old_id, new_id)
    if persisted is None:
        return old_id
    remap_live_device_id(old_id, new_id)
    return new_id


def looks_like_matter_id(value: str) -> bool:
    if not isinstance(value, str) or ":" not in value:
        return False
    if value.startswith("unifi:") or value.startswith("scene:"):
        return False
    node_s, rest = value.split(":", 1)
    if not node_s.isdigit() or not rest.isdigit():
        return False
    if len(node_s) == 2 and len(rest) == 2:
        hour = int(node_s)
        minute = int(rest)
        if 0 <= hour <= 23 and 0 <= minute <= 59:
            return False
    return True


def remap_automations_node_id(store: dict[str, Any], old_node: int, new_node: int) -> int:
    """Rewrite Matter device ids in home-automations.json without touching clock times."""
    if old_node == new_node or old_node <= 0 or new_node <= 0:
        return 0
    changed = 0

    def walk(value: Any) -> Any:
        nonlocal changed
        if isinstance(value, dict):
            items = list(value.items())
            value.clear()
            for key, item in items:
                new_key = key
                if looks_like_matter_id(str(key)):
                    rewritten = rewrite_device_id(str(key), old_node, new_node)
                    if rewritten != key:
                        changed += 1
                        new_key = rewritten
                value[new_key] = walk(item)
            return value
        if isinstance(value, list):
            for index, item in enumerate(value):
                value[index] = walk(item)
            return value
        if isinstance(value, str) and looks_like_matter_id(value):
            rewritten = rewrite_device_id(value, old_node, new_node)
            if rewritten != value:
                changed += 1
            return rewritten
        return value

    walk(store)
    return changed


def persist_remapped_automations(old_node: int, new_node: int) -> int:
    path = ROOT / "data" / "home-automations.json"
    try:
        store = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError):
        return 0
    if not isinstance(store, dict):
        return 0
    changed = remap_automations_node_id(store, old_node, new_node)
    if changed:
        path.write_text(json.dumps(store, indent=2) + "\n", encoding="utf-8")
    return changed


def persist_remapped_node(old_node: int, new_node: int) -> int:
    changed = persist_remapped_home(old_node, new_node)
    changed += persist_remapped_automations(old_node, new_node)
    cache = ROOT / "data" / "home-nodes-cache.json"
    try:
        blob = json.loads(cache.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError):
        blob = None
    if isinstance(blob, dict):
        devices = blob.get("devices")
        n = 0
        if isinstance(devices, list):
            for row in devices:
                if not isinstance(row, dict):
                    continue
                if "id" in row and looks_like_matter_id(str(row.get("id") or "")):
                    new_id = rewrite_device_id(str(row.get("id")), old_node, new_node)
                    if new_id != row.get("id"):
                        row["id"] = new_id
                        n += 1
                try:
                    if int(row.get("node_id") or 0) == old_node:
                        row["node_id"] = new_node
                        n += 1
                except (TypeError, ValueError):
                    pass
        if n:
            cache.write_text(json.dumps(blob) + "\n", encoding="utf-8")
            changed += n
    return changed


def motor_mode_map() -> dict[str, int]:
    """id -> watts threshold from home.json motor_mode_w (0 / missing = off)."""
    global _motor_mode_cache, _motor_mode_mtime
    path = ROOT / "data" / "home.json"
    try:
        mtime = path.stat().st_mtime
    except OSError:
        return {}
    if mtime == _motor_mode_mtime and _motor_mode_cache is not None:
        return dict(_motor_mode_cache)
    try:
        store = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError):
        _motor_mode_mtime = mtime
        _motor_mode_cache = {}
        return {}
    out: dict[str, int] = {}
    raw = store.get("motor_mode_w") if isinstance(store, dict) else None
    if isinstance(raw, dict):
        for key, value in raw.items():
            device_id = str(key or "").strip()
            if device_id == "":
                continue
            try:
                watts = int(value)
            except (TypeError, ValueError):
                continue
            if watts > 0:
                out[device_id] = max(1, min(100000, watts))
    _motor_mode_mtime = mtime
    _motor_mode_cache = out
    return dict(out)


def note_motor_high_power(device_id: str, power_w: float | None) -> None:
    limit = motor_mode_map().get(device_id)
    if not limit or power_w is None:
        return
    try:
        watts = float(power_w)
    except (TypeError, ValueError):
        return
    if watts >= float(limit):
        _motor_high_until[device_id] = time.time() + MOTOR_MODE_STICKY_S


def motor_pending_off_map() -> dict[str, int]:
    """Queued Off intents from Home (id -> watts limit) in data/home-motor-pending.json."""
    path = ROOT / "data" / "home-motor-pending.json"
    try:
        store = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError):
        return {}
    raw = store.get("pending") if isinstance(store, dict) else None
    if not isinstance(raw, dict):
        return {}
    out: dict[str, int] = {}
    for key, job in raw.items():
        device_id = str(key or "").strip()
        if device_id == "" or not isinstance(job, dict):
            continue
        try:
            watts = int(job.get("watts") or 0)
        except (TypeError, ValueError):
            watts = 0
        if watts <= 0:
            watts = int(motor_mode_map().get(device_id) or 0)
        if watts > 0:
            out[device_id] = watts
    return out


def clear_motor_pending_off(device_id: str) -> None:
    path = ROOT / "data" / "home-motor-pending.json"
    try:
        store = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError):
        return
    if not isinstance(store, dict):
        return
    pending = store.get("pending")
    if not isinstance(pending, dict) or device_id not in pending:
        return
    pending = dict(pending)
    pending.pop(device_id, None)
    store["pending"] = pending
    try:
        path.write_text(json.dumps(store, separators=(",", ":")) + "\n", encoding="utf-8")
    except OSError:
        pass


def effective_motor_watts(
    power_w: float | None,
    current_a: float | None = None,
    voltage_v: float | None = None,
) -> float | None:
    """Watts for motor-mode Off. ~0 A means the motor is not drawing — ignore a sticky high W."""
    amps: float | None = None
    if current_a is not None:
        try:
            amps = float(current_a)
        except (TypeError, ValueError):
            amps = None
    watts: float | None = None
    if power_w is not None:
        try:
            watts = float(power_w)
        except (TypeError, ValueError):
            watts = None
    # Tile can show 1099 W · 230 V · 0.000 A when ActivePower sticks and current updates.
    if amps is not None and abs(amps) < 0.05:
        if watts is None or watts > 1.0:
            volts = None
            if voltage_v is not None:
                try:
                    volts = float(voltage_v)
                except (TypeError, ValueError):
                    volts = None
            if volts is not None and volts > 0:
                return round(max(0.0, abs(amps) * volts), 1)
            return 0.0
    return watts


def reconcile_plug_meter_fields(device_id: str, fields: dict[str, Any]) -> dict[str, Any]:
    """When amps drop to idle, clear a leftover high watt reading so Off queued can finish."""
    if "power_w" not in fields and "current_a" not in fields and "voltage_v" not in fields:
        return fields
    live = live_row(device_id) or {}
    amps = fields["current_a"] if "current_a" in fields else live.get("current_a")
    watts = fields["power_w"] if "power_w" in fields else live.get("power_w")
    volts = fields["voltage_v"] if "voltage_v" in fields else live.get("voltage_v")
    effective = effective_motor_watts(
        float(watts) if watts is not None else None,
        float(amps) if amps is not None else None,
        float(volts) if volts is not None else None,
    )
    if effective is None:
        return fields
    try:
        shown = float(watts) if watts is not None else None
    except (TypeError, ValueError):
        shown = None
    if shown is None or abs(shown - effective) >= 0.05:
        fields = dict(fields)
        fields["power_w"] = effective
        fields["_meter_at"] = time.time()
    return fields


def maybe_motor_pending_off(device_id: str, power_w: float | None, current_a: float | None = None, voltage_v: float | None = None) -> None:
    """Watch queued Off load. Home flushMotorPendingOff sends Off after a sustained dip.

    Do not dispatch Off from the meter attribute path: begin_command() pauses every
    plug meter poll (poll_paused), so W/V/A freeze on the tile until Cancel — right
    when we need live watts to finish the queue.
    """
    pending = motor_pending_off_map()
    limit = pending.get(device_id)
    if not limit:
        return
    watts = effective_motor_watts(power_w, current_a, voltage_v)
    if watts is None or watts >= float(limit):
        return
    # Keep polling; PHP flush sees live watts and completes Off without nesting a command.


def maybe_motor_mode_reon(device_id: str, turned_on: bool) -> None:
    """Apple Home Off stays off. A high watt reading must not turn the plug back on.

    Panel, automation, and auto-off still queue Off until the load drops. If one of
    those was waiting, the plug is already off, so drop the queue and let the tile show Off.
    """
    if turned_on or device_id == "":
        return
    if device_id in motor_pending_off_map():
        clear_motor_pending_off(device_id)


def names_for_node(node_id: int) -> list[str]:
    prefix = f"{node_id}:"
    found: list[str] = []
    seen: set[str] = set()
    path = ROOT / "data" / "home.json"
    try:
        store = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError):
        return []
    if not isinstance(store, dict):
        return []
    mapping = store.get("names")
    if isinstance(mapping, dict):
        for key, label in mapping.items():
            if str(key).startswith(prefix):
                name = str(label or "").strip()
                if name and name not in seen:
                    seen.add(name)
                    found.append(name)
    for row in store.get("last_devices") or []:
        if not isinstance(row, dict):
            continue
        try:
            if int(row.get("node_id") or 0) != node_id:
                continue
        except (TypeError, ValueError):
            continue
        name = str(row.get("name") or "").strip()
        if name and name not in seen:
            seen.add(name)
            found.append(name)
    return found


def friendly_unavailable_error(node_id: int, raw: Any = "") -> str:
    names = names_for_node(node_id)
    if len(names) == 1:
        who = names[0]
    elif names:
        who = ", ".join(names[:3])
        if len(names) > 3:
            who += " and others"
    else:
        who = f"Matter node {node_id}"
    detail = (
        f"{who} is not available yet (Matter node {node_id}). "
        "That number is the Hue Bridge or other Matter device the light sits on, not a room name."
    )
    extra = str(raw or "").strip()
    if extra and extra.lower() not in detail.lower():
        return detail
    return detail


def live_present_and_available() -> tuple[list[int], list[int]]:
    rpc = matter_rpc("get_nodes", timeout=8.0, channel=CMD_CHANNEL)
    if not rpc.get("ok"):
        return [], []
    present: list[int] = []
    available: list[int] = []
    for node in nodes_from_result(rpc.get("result")):
        if not isinstance(node, dict):
            continue
        try:
            node_id = int(node.get("node_id") or node.get("nodeId") or 0)
        except (TypeError, ValueError):
            node_id = 0
        if node_id <= 0:
            continue
        present.append(node_id)
        if node.get("available"):
            available.append(node_id)
    return present, available


def replacement_node_id(
    wanted: int,
    present: list[int] | None = None,
    available: list[int] | None = None,
) -> int | None:
    """If the saved node is gone and exactly one other Matter node is live, use that."""
    if wanted <= 0:
        return None
    # Prefer Hue Bridge remap even when the dead Bridge is still "present"
    # (available=false) — pairing twice leaves both nodes in the fabric.
    hue_live = hue_bridge_replacement(wanted)
    if hue_live:
        return hue_live
    if present is None or available is None:
        present, available = live_present_and_available()
    if wanted in available:
        return None
    if wanted in present:
        return None
    others = [node_id for node_id in available if node_id != wanted]
    if len(others) == 1:
        return others[0]
    return None


def _node_vendor_product_blob(node: dict[str, Any]) -> str:
    attributes = node.get("attributes") if isinstance(node.get("attributes"), dict) else {}
    vendor = attr_str(attributes, 0, BASIC_INFO, ATTR_VENDOR_NAME).lower()
    product = attr_str(attributes, 0, DEVICE_INFO, ATTR_PRODUCT_NAME).lower()
    return f"{vendor} {product}".strip()


def _blob_looks_signify_hue(blob: str) -> bool:
    return "hue" in blob or "signify" in blob or "philips" in blob or "bsb00" in blob


def _node_looks_hue_bridge_row(node: dict[str, Any]) -> bool:
    """True only for a Signify/Philips Hue Bridge Matter node.

    Do not fall back to live-device ``bridge=True`` — vacuums and multi-endpoint
    robots also get that flag, which made adopt see live=3 (SwitchBot + Hue + K11).
    """
    blob = _node_vendor_product_blob(node)
    if not _blob_looks_signify_hue(blob):
        return False
    if bool(node.get("is_bridge") or node.get("isBridge") or False):
        return True
    # Some CHIP builds omit is_bridge; BSB00x / "bridge" product still counts.
    return "bsb00" in blob or "bridge" in blob


def _hue_bridge_rows_from_nodes(nodes: list[dict[str, Any]]) -> list[dict[str, Any]]:
    out: list[dict[str, Any]] = []
    for node in nodes:
        if not isinstance(node, dict) or not _node_looks_hue_bridge_row(node):
            continue
        try:
            node_id = int(node.get("node_id") or node.get("nodeId") or 0)
        except (TypeError, ValueError):
            node_id = 0
        if node_id <= 0:
            continue
        attributes = node.get("attributes") if isinstance(node.get("attributes"), dict) else {}
        out.append(
            {
                "node_id": node_id,
                "available": bool(node.get("available", True)),
                "vendor": attr_str(attributes, 0, DEVICE_INFO, ATTR_VENDOR_NAME),
                "product": attr_str(attributes, 0, DEVICE_INFO, ATTR_PRODUCT_NAME),
            }
        )
    out.sort(key=lambda row: int(row.get("node_id") or 0))
    return out


def _live_node_availability() -> dict[int, bool]:
    """Best-effort available flag per node_id from the in-memory live list."""
    avail: dict[int, bool] = {}
    for row in current_live_devices():
        if not isinstance(row, dict):
            continue
        try:
            node_id = int(row.get("node_id") or 0)
        except (TypeError, ValueError):
            node_id = 0
        if node_id <= 0:
            continue
        flag = bool(row.get("available", True))
        # Any available endpoint marks the node live.
        avail[node_id] = avail.get(node_id, False) or flag
    return avail


def list_hue_bridge_nodes(
    *,
    timeout: float = 12.0,
    channel: str = CMD_CHANNEL,
    allow_disk: bool = True,
) -> list[dict[str, Any]]:
    """Hue Bridge Matter nodes (available flag + product).

    Prefer a live get_nodes. When Matter is slow (post power-cut), fall back to
    disk fabric + live-list availability so adopt can still remap Home.
    """
    rpc = matter_rpc(
        "get_nodes",
        timeout=timeout,
        channel=channel,
        listen=False,
        retries=1,
    )
    if rpc.get("ok"):
        rows = _hue_bridge_rows_from_nodes(nodes_from_result(rpc.get("result")))
        if rows:
            return rows
    if not allow_disk:
        return []
    disk_rows = _hue_bridge_rows_from_nodes(nodes_from_disk())
    if not disk_rows:
        return []
    avail = _live_node_availability()
    for row in disk_rows:
        node_id = int(row["node_id"])
        if node_id in avail:
            row["available"] = avail[node_id]
    return disk_rows


def hue_bridge_replacement(wanted: int) -> int | None:
    """If wanted is an unavailable Hue Bridge and exactly one Hue Bridge is live, use it."""
    if wanted <= 0:
        return None
    bridges = list_hue_bridge_nodes()
    if not bridges:
        return None
    live = [int(row["node_id"]) for row in bridges if row.get("available")]
    dead = [int(row["node_id"]) for row in bridges if not row.get("available")]
    if len(live) != 1:
        return None
    new_id = live[0]
    if wanted == new_id:
        return None
    if wanted in dead:
        return new_id
    return None


def hue_bridge_replacement_fast(wanted: int) -> int | None:
    """Disk + live-list remap hint — no get_nodes RPC (safe on the light-command path).

    Home often still addresses the dead Bridge after a power-cut re-pair. Calling
    list_hue_bridge_nodes() before every tap burned the PHP 12s budget.
    """
    if wanted <= 0:
        return None
    rows = _hue_bridge_rows_from_nodes(nodes_from_disk())
    if not rows:
        return None
    avail = _live_node_availability()
    for row in rows:
        try:
            nid = int(row["node_id"])
        except (TypeError, ValueError, KeyError):
            continue
        if nid in avail:
            row["available"] = avail[nid]
    live = [int(row["node_id"]) for row in rows if row.get("available")]
    dead = [int(row["node_id"]) for row in rows if not row.get("available")]
    if len(live) != 1:
        return None
    new_id = live[0]
    if wanted == new_id:
        return None
    if wanted in dead:
        return new_id
    # Live list may not yet mark the dead Bridge unavailable; still redirect when
    # Home aims at a Hue Bridge node that is not the only live one.
    hue_ids = {int(row["node_id"]) for row in rows}
    if wanted in hue_ids and wanted != new_id and new_id in avail and avail.get(new_id):
        return new_id
    return None


def is_hue_bridge_node(node_id: int) -> bool:
    """Fast disk/live check — do not call get_nodes from a light-command path."""
    if node_id <= 0:
        return False
    for row in _hue_bridge_rows_from_nodes(nodes_from_disk()):
        try:
            if int(row.get("node_id") or 0) == node_id:
                return True
        except (TypeError, ValueError):
            continue
    try:
        summary = hue_bridge_summary()
        ids = summary.get("node_ids") if isinstance(summary, dict) else None
        if isinstance(ids, list) and node_id in {int(x) for x in ids if str(x).lstrip("-").isdigit()}:
            return True
    except Exception:
        pass
    for row in current_live_devices():
        if not isinstance(row, dict):
            continue
        try:
            if int(row.get("node_id") or 0) != node_id:
                continue
        except (TypeError, ValueError):
            continue
        blob = " ".join(
            str(row.get(k) or "") for k in ("vendor", "product", "name", "model")
        ).lower()
        if _blob_looks_signify_hue(blob) and (
            bool(row.get("bridge") or row.get("is_bridge"))
            or "bsb00" in blob
            or "bridge" in blob
        ):
            return True
    return False


def remap_live_device_node_ids(old_node: int, new_node: int, *, mark_available: bool = True) -> int:
    """Rewrite in-memory live device ids from a dead Bridge onto the live one."""
    if old_node <= 0 or new_node <= 0 or old_node == new_node:
        return 0
    changed = 0
    with _live_lock:
        for row in _live_devices:
            if not isinstance(row, dict):
                continue
            did = False
            try:
                row_node = int(row.get("node_id") or 0)
            except (TypeError, ValueError):
                row_node = 0
            device_id = str(row.get("id") or "")
            # Endpoint ids like 12:10 look like clock times to looks_like_matter_id.
            # When node_id already matches the dead Bridge, still rewrite the id.
            if row_node == old_node or looks_like_matter_id(device_id):
                new_id = rewrite_device_id(device_id, old_node, new_node)
                if new_id != device_id:
                    row["id"] = new_id
                    did = True
            if row_node == old_node:
                row["node_id"] = new_node
                did = True
            if did:
                if mark_available:
                    row["available"] = True
                changed += 1
    return changed


def adopt_live_hue_bridge() -> dict[str, Any]:
    """Remap Home from an unavailable Hue Bridge node onto the live one.

    Rewrite node ids (12→13) immediately, then rematch Hue endpoints in the
    background (kind-aware). Inline rematch blocked on get_node and toasted
    Matter command timed out under PHP's 45s adopt budget.
    """
    bridges = list_hue_bridge_nodes(timeout=8.0, channel=POLL_CHANNEL, allow_disk=True)
    live = [row for row in bridges if row.get("available")]
    dead = [row for row in bridges if not row.get("available")]
    if len(live) != 1:
        return {
            "ok": False,
            "error": (
                f"Need exactly one live Hue Bridge to adopt (live={len(live)}, dead={len(dead)}). "
                "Do not pair the Bridge again."
            ),
            "bridges": bridges,
            "version": AGENT_VERSION,
        }
    new_node = int(live[0]["node_id"])
    if not dead:
        return {
            "ok": True,
            "adopted": [],
            "matched": [],
            "live_node": new_node,
            "changed": 0,
            "message": (
                f"Hue Bridge node {new_node} is already the only live Bridge. "
                "If lights still fail, restore a Home backup from before the Hue fixes, "
                "then Restart panel and tap Look for devices once."
            ),
            "bridges": bridges,
            "version": AGENT_VERSION,
        }
    adopted: list[dict[str, Any]] = []
    changed = 0
    for row in dead:
        old_node = int(row["node_id"])
        if old_node == new_node:
            continue
        n = persist_remapped_node(old_node, new_node)
        n += remap_live_device_node_ids(old_node, new_node, mark_available=True)
        changed += n
        adopted.append({"from": old_node, "to": new_node, "changed": n})
        print(f"matter: adopted Hue Bridge node {old_node} -> {new_node} ({n} ids)", flush=True)

    dead_ids = [int(row["node_id"]) for row in dead]

    start_background_hue_bridge_ready(
        new_node,
        also_from_nodes=dead_ids,
        reason="hue-adopt",
    )
    matched: list[dict[str, Any]] = []
    if adopted:
        msg = (
            f"Moved Home from Hue Bridge node(s) "
            f"{', '.join(str(item['from']) for item in adopted)} onto live node {new_node}. "
            "Reconnecting the live Bridge in the background (~1 min) — then try a light. "
            "If taps still time out, tap Look for devices once."
        )
    else:
        msg = f"Nothing to remap onto live Hue Bridge node {new_node}."
    dead_ids = {int(row["node_id"]) for row in dead}
    bridges_out = []
    for row in bridges:
        nid = int(row["node_id"])
        if nid in dead_ids:
            continue
        item = dict(row)
        if nid == new_node:
            item["available"] = True
        bridges_out.append(item)
    if not any(int(row["node_id"]) == new_node for row in bridges_out):
        bridges_out = [dict(live[0])]
    return {
        "ok": True,
        "adopted": adopted,
        "matched": [],
        "live_names": 0,
        "rematch": "background",
        "live_node": new_node,
        "changed": changed,
        "message": msg,
        "bridges": bridges_out,
        "hue_bridge": hue_bridge_summary(),
        "devices": current_live_devices(),
        "version": AGENT_VERSION,
    }


def recover_unavailable_node(
    node_id: int,
    *,
    interview_timeout: float | None = None,
    wait_s: float | None = None,
) -> int:
    """Interview the saved node, or remap Home + automations onto the live Hue node.

    Defaults match the pre-today baseline (45s interview, 15s wait). Used from
    command retries only — not from the background poll loop.
    """
    interview_timeout = 45.0 if interview_timeout is None else float(interview_timeout)
    wait_s = 15.0 if wait_s is None else float(wait_s)
    replacement = replacement_node_id(node_id)
    if replacement:
        persist_remapped_node(node_id, replacement)
        print(f"matter: remapped node {node_id} -> {replacement} (live fabric)", flush=True)
        return replacement
    interview_node_ids([node_id], timeout=interview_timeout)
    if wait_node_available(node_id, wait_s):
        return node_id
    replacement = replacement_node_id(node_id)
    if replacement:
        persist_remapped_node(node_id, replacement)
        print(f"matter: remapped node {node_id} -> {replacement} after interview", flush=True)
        return replacement
    return node_id


def node_ids_from_home_store() -> list[int]:
    ids: set[int] = set()
    home = ROOT / "data" / "home.json"
    cache = ROOT / "data" / "home-nodes-cache.json"
    blobs: list[Any] = []
    for path in (home, cache):
        try:
            blobs.append(json.loads(path.read_text(encoding="utf-8")))
        except (OSError, UnicodeDecodeError, json.JSONDecodeError):
            continue
    for data in blobs:
        if not isinstance(data, dict):
            continue
        for key in ("names", "rooms", "groups"):
            mapping = data.get(key)
            if isinstance(mapping, dict):
                for device_id in mapping:
                    if isinstance(device_id, str) and ":" in device_id:
                        try:
                            ids.add(int(device_id.split(":", 1)[0]))
                        except ValueError:
                            pass
        for row in data.get("last_devices") or data.get("devices") or []:
            if isinstance(row, dict):
                try:
                    node_id = int(row.get("node_id") or 0)
                except (TypeError, ValueError):
                    node_id = 0
                if node_id > 0:
                    ids.add(node_id)
        for scene in data.get("scenes") or []:
            if not isinstance(scene, dict):
                continue
            for action in scene.get("actions") or []:
                if not isinstance(action, dict):
                    continue
                device_id = str(action.get("id") or "")
                if ":" in device_id:
                    try:
                        ids.add(int(device_id.split(":", 1)[0]))
                    except ValueError:
                        pass
        for device_id in data.get("device_order") or []:
            if isinstance(device_id, str) and ":" in device_id:
                try:
                    ids.add(int(device_id.split(":", 1)[0]))
                except ValueError:
                    pass
        paper = data.get("paper")
        if isinstance(paper, dict):
            for lst in paper.values():
                if not isinstance(lst, list):
                    continue
                for device_id in lst:
                    if isinstance(device_id, str) and ":" in device_id:
                        try:
                            ids.add(int(device_id.split(":", 1)[0]))
                        except ValueError:
                            pass
    return sorted(i for i in ids if i > 0)


def fabric_json_path() -> Path | None:
    best: Path | None = None
    best_size = -1
    for path in storage_json_files():
        name = path.name.lower()
        if name.startswith("chip.json") or name.endswith(".backup"):
            continue
        try:
            size = path.stat().st_size
        except OSError:
            continue
        if size > best_size:
            best = path
            best_size = size
    return best


def load_fabric_json() -> tuple[Path | None, dict[str, Any]]:
    path = fabric_json_path()
    if path is None:
        return None, {}
    raw = read_storage_file(path)
    if not raw:
        return path, {}
    try:
        data = json.loads(raw)
    except json.JSONDecodeError:
        return path, {}
    return path, data if isinstance(data, dict) else {}


def fabric_node_map(data: dict[str, Any]) -> dict[str, Any]:
    existing = data.get("nodes")
    return dict(existing) if isinstance(existing, dict) else {}


def fabric_needs_node_restore(node_ids: list[int] | None = None) -> bool:
    wanted = node_ids if node_ids is not None else node_ids_from_home_store()
    if not wanted:
        return False
    _path, data = load_fabric_json()
    nodes = fabric_node_map(data)
    for node_id in wanted:
        row = nodes.get(str(node_id))
        if not isinstance(row, dict):
            return True
    return False


def restore_nodes_into_fabric() -> list[int]:
    """Re-insert Matter node stubs so python-matter-server can interview the Hue fabric."""
    node_ids = node_ids_from_home_store()
    path, data = load_fabric_json()
    if not node_ids or path is None or not data:
        return []
    nodes = fabric_node_map(data)
    changed = False
    now = datetime.now(timezone.utc).replace(microsecond=0).isoformat().replace("+00:00", "Z")
    written: list[int] = []
    for node_id in node_ids:
        key = str(node_id)
        row = nodes.get(key)
        attrs = row.get("attributes") if isinstance(row, dict) else None
        if isinstance(attrs, dict) and attrs:
            continue
        nodes[key] = {
            "node_id": node_id,
            "date_commissioned": now,
            "last_interview": now,
            "interview_version": 0,
            "available": False,
            "is_bridge": False,
            "attributes": {},
            "attribute_subscriptions": [],
        }
        written.append(node_id)
        changed = True
    if not changed:
        return []
    data["nodes"] = nodes
    try:
        current_last = int(data.get("last_node_id") or 0)
    except (TypeError, ValueError):
        current_last = 0
    data["last_node_id"] = max(current_last, max(node_ids))
    backup = Path(str(path) + ".nodes-restore")
    payload = json.dumps(data, separators=(",", ":"))
    if not backup.exists():
        try:
            shutil.copy2(path, backup)
        except OSError:
            raw = read_storage_file(path)
            if raw:
                write_storage_file(backup, raw)
    if not write_storage_file(path, payload):
        return []
    ensure_storage_readable()
    return written


def stop_matter_server() -> None:
    reset_ws()
    run_docker(["stop", DOCKER_NAME], timeout=25.0)


def start_matter_container() -> bool:
    inspect = run_docker(["inspect", "-f", "{{.Id}}", DOCKER_NAME], timeout=8.0)
    if inspect.returncode != 0:
        return False
    run_docker(["start", DOCKER_NAME], timeout=25.0)
    return wait_matter_port(30.0)


def reload_matter_server() -> bool:
    stop_matter_server()
    return start_matter_container()


def _note_unavailable_restart(
    *,
    ok: bool | None,
    runtime: str,
    reason: str,
    error: str = "",
) -> None:
    global _unavailable_last_restart
    _unavailable_last_restart = {
        "at": time.time(),
        "ok": ok,
        "runtime": runtime,
        "reason": reason,
        "error": error[:240],
    }


def _arm_hue_subscribe_watch() -> None:
    """Keep refreshing get_nodes after Matter restart until Hue is available."""
    global _unavailable_subscribe_watch_until
    _unavailable_subscribe_watch_until = time.time() + UNAVAILABLE_SUBSCRIBE_WATCH_S


def remove_dead_hue_bridge_nodes(*, keep: int) -> list[int]:
    """Drop unavailable Signify Hue Bridge fabric nodes after Home remapped onto keep.

    Dual Bridge after a power cut left dead node 12 beside live 13. CHIP then
    toasted Matter server timed out on light taps even though 13 looked available.
    Removing the dead Bridge does not rewrite rooms — only fabric cleanup.
    """
    if keep <= 0:
        return []
    removed: list[int] = []
    try:
        bridges = list_hue_bridge_nodes(timeout=8.0, channel=CMD_CHANNEL, allow_disk=True)
    except Exception as exc:  # noqa: BLE001
        print(f"matter: list Hue bridges for cleanup failed: {exc}", flush=True)
        return []
    for row in bridges:
        try:
            nid = int(row.get("node_id") or 0)
        except (TypeError, ValueError):
            continue
        if nid <= 0 or nid == keep or row.get("available"):
            continue
        try:
            rpc = matter_rpc(
                "remove_node",
                {"node_id": nid},
                timeout=20.0,
                retries=1,
                listen=False,
                channel=CMD_CHANNEL,
            )
        except Exception as exc:  # noqa: BLE001
            print(f"matter: remove dead Hue Bridge {nid} failed: {exc}", flush=True)
            continue
        if rpc.get("ok"):
            removed.append(nid)
            print(f"matter: removed dead Hue Bridge node {nid} (kept {keep})", flush=True)
        else:
            print(
                f"matter: remove dead Hue Bridge {nid} refused: {rpc.get('error')}",
                flush=True,
            )
    return removed


def start_background_hue_bridge_ready(
    live_id: int,
    *,
    also_from_nodes: list[int] | None = None,
    reason: str = "hue-ready",
) -> bool:
    """Interview + rematch the live Hue Bridge off the request path.

    Node 13 can show available=True while get_node/device_command still toast
    Matter server timed out (no secure session / empty attrs). Doing this inline
    blew PHP's adopt budget; light taps only have ~12s.

    Polls pause while this runs (see poll_paused). Interview must use POLL —
    a 90s CMD interview made every Spot tap toast busy (13:150 On) on v178.
    Dead dual-Bridge nodes are removed after Home already remapped onto live_id.
    """
    global _hue_bridge_ready_running
    if live_id <= 0:
        return False
    with _hue_bridge_ready_lock:
        if _hue_bridge_ready_running:
            return False
        _hue_bridge_ready_running = True

    from_nodes = [int(n) for n in (also_from_nodes or []) if int(n) > 0]

    def worker() -> None:
        global _hue_bridge_ready_running
        try:
            print(f"matter: Hue ready ({reason}) for node {live_id}", flush=True)
            try:
                ensure_listening()
            except Exception as exc:  # noqa: BLE001
                print(f"matter: Hue ready listen failed: {exc}", flush=True)
                try:
                    kick_listening()
                except Exception:  # noqa: BLE001
                    pass
            try:
                removed = remove_dead_hue_bridge_nodes(keep=live_id)
                if removed:
                    print(
                        f"matter: Hue ready cleaned dead Bridge node(s) {removed}",
                        flush=True,
                    )
            except Exception as exc:  # noqa: BLE001
                print(f"matter: Hue dead Bridge cleanup failed: {exc}", flush=True)
            try:
                print(f"matter: interviewing live Hue Bridge node {live_id}", flush=True)
                # POLL — never hold CMD for 90s (v178 toasted busy on every tap).
                interview_node_ids([live_id], timeout=45.0, channel=POLL_CHANNEL)
            except Exception as exc:  # noqa: BLE001
                print(f"matter: Hue interview failed: {exc}", flush=True)
            match: dict[str, Any] = {"matched": [], "live_names": 0}
            try:
                match = rematch_home_to_live_hue_node(live_id, also_from_nodes=from_nodes)
                print(
                    f"matter: Hue rematch matched={len(match.get('matched') or [])} "
                    f"live_names={match.get('live_names') or 0}",
                    flush=True,
                )
            except Exception as exc:  # noqa: BLE001
                print(f"matter: Hue rematch failed: {exc}", flush=True)
            needs_restart = int(match.get("live_names") or 0) < 1
            try:
                needs_restart = needs_restart or hue_live_bridge_lacks_session()
            except Exception:  # noqa: BLE001
                pass
            if needs_restart:
                print(
                    "matter: Hue session still empty — restarting Matter for a fresh session",
                    flush=True,
                )
                try:
                    restart_matter_runtime_for_unavailable(
                        reason=f"{reason}-empty-session",
                        force=True,
                    )
                except Exception as exc:  # noqa: BLE001
                    print(f"matter: Hue Matter restart failed: {exc}", flush=True)
                try:
                    ensure_listening()
                except Exception:  # noqa: BLE001
                    kick_listening()
                try:
                    interview_node_ids([live_id], timeout=45.0, channel=POLL_CHANNEL)
                except Exception as exc:  # noqa: BLE001
                    print(f"matter: Hue re-interview failed: {exc}", flush=True)
                try:
                    match = rematch_home_to_live_hue_node(live_id, also_from_nodes=from_nodes)
                    print(
                        f"matter: Hue rematch after restart matched="
                        f"{len(match.get('matched') or [])} "
                        f"live_names={match.get('live_names') or 0}",
                        flush=True,
                    )
                except Exception as exc:  # noqa: BLE001
                    print(f"matter: Hue rematch after restart failed: {exc}", flush=True)
            try:
                repair_misclassified_hue_plugs()
            except Exception as exc:  # noqa: BLE001
                print(f"matter: Hue ready plug repair failed: {exc}", flush=True)
            _arm_hue_subscribe_watch()
            print(f"matter: Hue ready done for node {live_id}", flush=True)
        finally:
            with _hue_bridge_ready_lock:
                _hue_bridge_ready_running = False

    threading.Thread(target=worker, name="hue-bridge-ready", daemon=True).start()
    return True


def hue_bridge_ready_in_flight() -> bool:
    with _hue_bridge_ready_lock:
        return bool(_hue_bridge_ready_running)


def hue_live_bridge_lacks_session(bridges: list[dict[str, Any]] | None = None) -> bool:
    """True when a Hue Bridge is marked available but CHIP has no usable session yet.

    Diag showed node 13 available=True with no IPs while device_command timed out.
    Look for devices used to skip Matter restart in that case and then hang.
    """
    rows = bridges
    if rows is None:
        try:
            rows = list_hue_bridge_nodes(timeout=6.0, channel=POLL_CHANNEL, allow_disk=True)
        except Exception:  # noqa: BLE001
            rows = []
    live = [row for row in (rows or []) if row.get("available")]
    if not live:
        return False
    # Prefer live get_nodes addresses when present.
    rpc = matter_rpc("get_nodes", timeout=6.0, channel=POLL_CHANNEL, listen=False, retries=1)
    nodes = nodes_from_result(rpc.get("result")) if rpc.get("ok") else []
    by_id = {}
    for node in nodes:
        if not isinstance(node, dict):
            continue
        try:
            nid = int(node.get("node_id") or node.get("nodeId") or 0)
        except (TypeError, ValueError):
            nid = 0
        if nid > 0:
            by_id[nid] = node
    for row in live:
        try:
            nid = int(row.get("node_id") or 0)
        except (TypeError, ValueError):
            continue
        node = by_id.get(nid) or {}
        ips: list[str] = []
        for key in ("addresses", "ip_addresses", "ipAddresses"):
            ips.extend(_collect_ip_like_strings(node.get(key)))
        attrs = node.get("attributes") if isinstance(node.get("attributes"), dict) else {}
        # A useful Hue Bridge dump has many child attributes; empty/thin = no session.
        if ips:
            continue
        if len(attrs) >= 20:
            continue
        return True
    return False


def maybe_watch_hue_subscriptions() -> None:
    """Passive get_nodes while a post-restart Hue subscribe watch is armed."""
    global _unavailable_subscribe_watch_until, _unavailable_refresh_at, _unavailable_hue_down_since
    if _unavailable_subscribe_watch_until <= 0:
        return
    now = time.time()
    if now > _unavailable_subscribe_watch_until:
        _unavailable_subscribe_watch_until = 0.0
        return
    if poll_paused() or unavailable_recover_in_flight() or scan_job_is_running():
        return
    if now < _unavailable_refresh_at:
        return
    _unavailable_refresh_at = now + UNAVAILABLE_SUBSCRIBE_POLL_S
    refresh_live_from_nodes()
    still = [nid for nid in unavailable_light_node_ids() if node_id_looks_hue(nid)]
    if not still:
        _unavailable_subscribe_watch_until = 0.0
        _unavailable_hue_down_since = 0.0
        print("matter: Hue Bridge available again after subscribe watch", flush=True)


def restart_matter_runtime_for_unavailable(
    *,
    reason: str = "",
    force: bool = False,
) -> bool:
    """Restart the live Matter container so CHIP re-subscribes unavailable nodes.

    Manual / Look for devices only. force=True (Look for devices) may bypass the
    long cooldown after a short floor so a stuck Bridge can be retried.
    """
    global _unavailable_reload_at, _unavailable_subscribe_watch_until
    now = time.time()
    # force still respects a short floor so rapid taps cannot thrash Docker.
    if force:
        last_at = float(_unavailable_last_restart.get("at") or 0)
        if last_at > 0 and (now - last_at) < UNAVAILABLE_FORCE_COOLDOWN_S:
            left = int(UNAVAILABLE_FORCE_COOLDOWN_S - (now - last_at))
            print(
                f"matter: skip runtime restart (force floor {left}s left)"
                f"{(': ' + reason) if reason else ''}",
                flush=True,
            )
            return False
    elif now < _unavailable_reload_at:
        left = int(_unavailable_reload_at - now)
        print(
            f"matter: skip runtime restart (cooldown {left}s left){(': ' + reason) if reason else ''}",
            flush=True,
        )
        return False
    # Do not gate on scan_job_is_running — Look for devices runs restart from
    # inside the scan worker. Blocking on the scan job was a silent no-op race.
    if command_in_flight() or commission_job_is_running():
        print(
            f"matter: skip runtime restart (command/commission in flight)"
            f"{(': ' + reason) if reason else ''}",
            flush=True,
        )
        return False
    name = matter_runtime_container()
    detail = f" ({reason})" if reason else ""
    print(f"matter: restarting {name} to recover unavailable lights{detail}", flush=True)
    # Set cooldown before docker so overlapping recover jobs cannot stack restarts.
    _unavailable_reload_at = now + (UNAVAILABLE_FORCE_COOLDOWN_S if force else UNAVAILABLE_RELOAD_COOLDOWN_S)
    reset_ws()
    # stop+start clears CHIP sessions more reliably than restart on some hosts.
    stop = run_docker(["stop", name], timeout=40.0)
    if stop.returncode != 0:
        err = (stop.stderr or stop.stdout or "").strip()
        print(f"matter: stop {name} failed: {err[:240]}", flush=True)
        _note_unavailable_restart(ok=False, runtime=name, reason=reason, error=err or "docker stop failed")
        return False
    time.sleep(2.0)
    start = run_docker(["start", name], timeout=40.0)
    if start.returncode != 0:
        err = (start.stderr or start.stdout or "").strip()
        print(f"matter: start {name} failed: {err[:240]}", flush=True)
        _note_unavailable_restart(ok=False, runtime=name, reason=reason, error=err or "docker start failed")
        return False
    if not wait_matter_port(60.0):
        print(f"matter: {name} did not open the Matter port after restart", flush=True)
        _note_unavailable_restart(
            ok=False,
            runtime=name,
            reason=reason,
            error="Matter port did not open after restart",
        )
        return False
    reset_ws()
    time.sleep(6.0)
    try:
        ensure_listening()
    except Exception as exc:  # noqa: BLE001
        print(f"matter: listen after unavailable restart failed: {exc}", flush=True)
        try:
            kick_listening()
        except Exception:  # noqa: BLE001
            pass
    refresh_live_from_nodes()
    watch = unavailable_light_node_ids() or [
        row_node_id(row)
        for row in current_live_devices()
        if isinstance(row, dict) and _row_looks_hue_light(row)
    ]
    watch = [nid for nid in watch if nid > 0]
    if watch:
        interview_node_ids(watch[:SCAN_NODE_CAP], timeout=25.0)
        wait_any_node_available(watch[:SCAN_NODE_CAP], UNAVAILABLE_POST_RESTART_WAIT_S)
        refresh_live_from_nodes()
    leftover = unavailable_light_node_ids()
    hue_left = [nid for nid in leftover if node_id_looks_hue(nid)]
    ok = True
    note = ""
    if hue_left:
        note = "Hue still subscribing — leave Home open"
        print(
            f"matter: Hue still unavailable after restart of {name} "
            f"(subscribe watch armed): {hue_left}",
            flush=True,
        )
        _arm_hue_subscribe_watch()
    else:
        _unavailable_subscribe_watch_until = 0.0
    _note_unavailable_restart(
        ok=ok,
        runtime=name,
        reason=reason,
        error=note,
    )
    return ok


def row_node_id(row: dict[str, Any]) -> int:
    try:
        node_id = int(row.get("node_id") or 0)
    except (TypeError, ValueError):
        node_id = 0
    if node_id > 0:
        return node_id
    try:
        return int(str(row.get("id") or "").split(":", 1)[0])
    except (TypeError, ValueError):
        return 0


def node_id_looks_hue(node_id: int) -> bool:
    if node_id <= 0:
        return False
    for row in current_live_devices():
        if not isinstance(row, dict) or row_node_id(row) != node_id:
            continue
        if _row_looks_hue_light(row):
            return True
    return False


def hue_bridge_summary() -> dict[str, Any]:
    """Compact Hue Bridge health for the Home status line."""
    rows = [
        row
        for row in current_live_devices()
        if isinstance(row, dict) and _row_looks_hue_light(row)
    ]
    if not rows:
        return {"present": False}
    node_ids = sorted({row_node_id(row) for row in rows if row_node_id(row) > 0})
    unavailable = sum(1 for row in rows if row.get("available") is False)
    available = unavailable == 0
    fails = {
        str(node_id): _unavailable_fail_counts.get(node_id, 0)
        for node_id in node_ids
        if _unavailable_fail_counts.get(node_id, 0) > 0
    }
    cooldown = max(0, int(_unavailable_reload_at - time.time()))
    last = dict(_unavailable_last_restart)
    down_for = (
        max(0, int(time.time() - _unavailable_hue_down_since))
        if not available and _unavailable_hue_down_since > 0
        else 0
    )
    return {
        "present": True,
        "available": available,
        "node_ids": node_ids,
        "device_count": len(rows),
        "unavailable_count": unavailable,
        "fail_counts": fails,
        "down_for_s": down_for,
        "reload_cooldown_s": cooldown,
        "subscribe_watch_s": max(0, int(_unavailable_subscribe_watch_until - time.time()))
        if _unavailable_subscribe_watch_until > 0
        else 0,
        "auto_restart": bool(UNAVAILABLE_AUTO_RESTART),
        "last_restart_at": last.get("at") or 0,
        "last_restart_ok": last.get("ok"),
        "last_restart_error": last.get("error") or "",
        "runtime": last.get("runtime") or matter_runtime_container(),
    }


def start_recover_runtime_job(*, reason: str = "manual", force: bool = False) -> dict[str, Any]:
    """Kick a background Matter runtime restart; returns immediately for Funnel."""
    now = time.time()
    if now < _unavailable_reload_at:
        left = max(1, int(_unavailable_reload_at - now))
        return {
            "ok": True,
            "started": False,
            "message": f"Matter was restarted recently — wait ~{left // 60}m before trying again.",
            "version": AGENT_VERSION,
            "hue_bridge": hue_bridge_summary(),
        }
    if unavailable_recover_in_flight():
        return {
            "ok": True,
            "started": False,
            "message": "Matter recover is already running…",
            "version": AGENT_VERSION,
            "hue_bridge": hue_bridge_summary(),
        }

    def worker() -> None:
        restart_matter_runtime_for_unavailable(reason=reason, force=force)

    threading.Thread(
        target=worker,
        daemon=True,
        name="matter-recover-runtime",
    ).start()
    return {
        "ok": True,
        "started": True,
        "message": "Restarting Matter to reconnect Hue (leave Home open a few minutes)…",
        "version": AGENT_VERSION,
        "hue_bridge": hue_bridge_summary(),
    }


def interview_node_ids(
    node_ids: list[int],
    *,
    timeout: float = 45.0,
    channel: str = CMD_CHANNEL,
) -> None:
    for node_id in node_ids:
        matter_rpc(
            "interview_node",
            {"node_id": node_id},
            timeout=timeout,
            channel=channel,
            listen=False,
        )


def live_node_ids() -> list[int]:
    rpc = matter_rpc("get_nodes", timeout=8.0, channel=CMD_CHANNEL)
    if not rpc.get("ok"):
        return []
    found: list[int] = []
    for node in nodes_from_result(rpc.get("result")):
        if not isinstance(node, dict):
            continue
        try:
            node_id = int(node.get("node_id") or node.get("nodeId") or 0)
        except (TypeError, ValueError):
            node_id = 0
        if node_id > 0:
            found.append(node_id)
    return found


def wait_node_available(node_id: int, timeout: float) -> bool:
    deadline = time.time() + timeout
    while time.time() < deadline:
        rpc = matter_rpc("get_node", {"node_id": node_id}, timeout=4.0, channel=CMD_CHANNEL)
        node = rpc.get("result") if rpc.get("ok") else None
        if isinstance(node, dict) and node.get("available"):
            return True
        time.sleep(1.0)
    return False


def wait_any_node_available(node_ids: list[int], timeout: float) -> bool:
    if not node_ids:
        return False
    deadline = time.time() + timeout
    while time.time() < deadline:
        rpc = matter_rpc("get_nodes", timeout=8.0, channel=CMD_CHANNEL)
        if rpc.get("ok"):
            wanted = set(node_ids)
            for node in nodes_from_result(rpc.get("result")):
                if not isinstance(node, dict) or not node.get("available"):
                    continue
                try:
                    node_id = int(node.get("node_id") or node.get("nodeId") or 0)
                except (TypeError, ValueError):
                    node_id = 0
                if node_id in wanted:
                    return True
        time.sleep(1.5)
    return False


def persist_node_stubs_and_reload() -> list[int]:
    """Stop the Matter container, write missing node stubs, then start it again."""
    if shared_matter_container():
        prefer_shared_matter_server()
        return []
    wanted = node_ids_from_home_store()
    if not wanted:
        return []
    ensure_matter_server()
    with _restore_lock:
        live = live_node_ids()
        need_write = fabric_needs_node_restore(wanted)
        if not need_write and live:
            return wanted
        stop_matter_server()
        restore_nodes_into_fabric()
        start_matter_container()
    return wanted


def node_unavailable(result: dict[str, Any]) -> bool:
    err = str(result.get("error") or "").lower()
    return "not (yet) available" in err or "is not available" in err


def begin_command() -> None:
    global _command_busy
    with _command_busy_lock:
        _command_busy += 1


def end_command() -> None:
    global _command_busy
    with _command_busy_lock:
        _command_busy = max(0, _command_busy - 1)


def command_in_flight() -> bool:
    with _command_busy_lock:
        return _command_busy > 0


def command_with_reconnect(node_id: int, send) -> dict[str, Any]:
    """Send a Matter command; if the node is unavailable, recover then retry.

    Poll pause (begin_command) is only held while a send is in flight — not for the
    whole recover wait — so other taps keep moving while CHIP reconnects a node.
    """
    begin_command()
    try:
        result = _invoke_send(send, node_id)
        if result.get("ok") or not node_unavailable(result):
            return result
    finally:
        end_command()

    start_background_recover()
    use_id = recover_unavailable_node(node_id)
    _recover_done.wait(timeout=20.0)
    wait_node_available(use_id, 8.0)

    begin_command()
    try:
        result = _invoke_send(send, use_id)
        if result.get("ok") or not node_unavailable(result):
            return result
        return {
            "ok": False,
            "error": friendly_unavailable_error(use_id, result.get("error")),
        }
    finally:
        end_command()


def _invoke_send(send, node_id: int) -> dict[str, Any]:
    try:
        return send(node_id)
    except TypeError:
        return send()


def docker_data_mount() -> str:
    inspect = run_docker(
        [
            "inspect",
            "-f",
            '{{range .Mounts}}{{if eq .Destination "/data"}}{{.Source}}{{end}}{{end}}',
            DOCKER_NAME,
        ]
    )
    if inspect.returncode != 0:
        return ""
    return (inspect.stdout or "").strip()


def copy_container_storage() -> None:
    """Pull Matter files from Docker onto the host without wiping good host data.

    A previous `docker cp …:/data/.` onto the bind mount could replace a rich
    host fabric with an empty container view (wrong mount / fresh volume).
    """
    STORAGE.mkdir(parents=True, exist_ok=True)
    staging = STORAGE / ".docker-copy-staging"
    try:
        if staging.exists():
            shutil.rmtree(staging, ignore_errors=True)
        staging.mkdir(parents=True, exist_ok=True)
    except OSError:
        return
    copied = run_docker(["cp", f"{DOCKER_NAME}:/data/.", str(staging)], timeout=60.0)
    if copied.returncode != 0:
        shutil.rmtree(staging, ignore_errors=True)
        return
    try:
        for path in staging.rglob("*"):
            if not path.is_file():
                continue
            name = path.name.lower()
            if not (name.endswith(".json") or name.endswith(".json.backup") or name.endswith(".ini")):
                continue
            try:
                if path.stat().st_size <= 0:
                    continue
            except OSError:
                continue
            rel = path.relative_to(staging)
            dest = STORAGE / rel
            try:
                if dest.is_file() and dest.stat().st_size > 32:
                    # Keep the host copy — never overwrite with a thinner Docker file.
                    continue
            except OSError:
                pass
            try:
                dest.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy2(path, dest)
            except OSError:
                continue
    finally:
        shutil.rmtree(staging, ignore_errors=True)
    ensure_storage_readable()


def wait_matter_port(seconds: float = 25.0) -> bool:
    deadline = time.time() + seconds
    while time.time() < deadline:
        if matter_port_up():
            return True
        time.sleep(0.4)
    return False


def matter_port_up() -> bool:
    probe = socket.socket()
    probe.settimeout(0.2)
    try:
        probe.connect((HOST, SERVER_PORT))
        return True
    except OSError:
        return False
    finally:
        probe.close()


def iface_operstate(name: str) -> str:
    try:
        return Path(f"/sys/class/net/{name}/operstate").read_text(encoding="utf-8").strip().lower()
    except OSError:
        return ""


def iface_exists(name: str) -> bool:
    return bool(name) and Path(f"/sys/class/net/{name}").is_dir()


def iface_is_virtual(name: str) -> bool:
    """True for VPN/overlay NICs that must not be Matter primary or Thread routes."""
    n = str(name or "").strip().lower()
    if not n:
        return True
    needles = (
        "tailscale",
        "wg",
        "tun",
        "tap",
        "docker",
        "br-",
        "veth",
        "zt",
        "cni",
        "flannel",
        "virbr",
        "vmnet",
    )
    return any(n == p or n.startswith(p) or p in n for p in needles)


def iface_is_usable(name: str) -> bool:
    if not iface_exists(name) or iface_is_virtual(name):
        return False
    state = iface_operstate(name)
    # dormant is common on Wi‑Fi between scans; unknown/empty on some USB NICs.
    return state in ("up", "unknown", "dormant", "")


def iface_has_ipv6_ll(name: str) -> bool:
    """True when the NIC has a link-local fe80:: address (needed for Matter mDNS)."""
    if not name:
        return False
    try:
        out = subprocess.run(
            ["ip", "-6", "addr", "show", "dev", name, "scope", "link"],
            capture_output=True,
            text=True,
            timeout=3,
        )
    except (OSError, subprocess.TimeoutExpired):
        return False
    return "fe80:" in (out.stdout or "")


def default_ipv4_interface() -> str:
    try:
        out = subprocess.run(
            ["ip", "-4", "route", "show", "default"],
            capture_output=True,
            text=True,
            timeout=3,
        )
        parts = (out.stdout or "").split()
        if "dev" in parts:
            return parts[parts.index("dev") + 1]
    except (OSError, subprocess.TimeoutExpired, ValueError, IndexError):
        pass
    return ""


def primary_interface() -> str:
    """LAN NIC CHIP should bind for mDNS — prefer IPv6 link-local on the default route.

    Never pick Tailscale/VPN overlays — they break Apple Thread multi-admin discovery.
    """
    env = (os.environ.get("YARBO_MATTER_PRIMARY_INTERFACE") or "").strip()
    if env and iface_is_usable(env):
        return env
    route = default_ipv4_interface()
    if route and iface_is_virtual(route):
        route = ""
    if route and iface_is_usable(route) and iface_has_ipv6_ll(route):
        return route
    # Prefer common Pi LAN names that already have link-local IPv6.
    for name in ("end0", "eth0", "enp1s0", "enp0s3", "wlan0"):
        if iface_is_usable(name) and iface_has_ipv6_ll(name):
            return name
    if route and iface_is_usable(route):
        return route
    for name in ("end0", "eth0", "wlan0"):
        if iface_is_usable(name):
            return name
    return route or "eth0"


def _sysctl_w(key: str, value: str) -> bool:
    for cmd in (
        ["sudo", "-n", "sysctl", "-w", f"{key}={value}"],
        ["sudo", "-n", "/usr/sbin/sysctl", "-w", f"{key}={value}"],
    ):
        try:
            r = subprocess.run(cmd, capture_output=True, text=True, timeout=5)
            if r.returncode == 0:
                return True
            err = (r.stderr or r.stdout or "").strip()
            if err:
                print(f"matter: sysctl {key}={value} failed: {err[:160]}", flush=True)
        except (OSError, subprocess.TimeoutExpired) as exc:
            print(f"matter: sysctl {key}={value} error: {exc}", flush=True)
            continue
    return False


def read_sysctl(key: str) -> str:
    path = Path("/proc/sys") / key.replace(".", "/")
    try:
        return path.read_text(encoding="utf-8").strip()
    except OSError:
        return ""


def refresh_matter_setup_wrapper() -> None:
    """Copy scripts/lib/matter_server.sh → /usr/local/sbin/yarbo-matter-setup."""
    src = ROOT / "scripts" / "lib" / "matter_server.sh"
    dest = "/usr/local/sbin/yarbo-matter-setup"
    if not src.is_file():
        return
    for cmd in (
        ["sudo", "-n", "cp", str(src), dest],
        ["sudo", "-n", "chmod", "755", dest],
    ):
        try:
            subprocess.run(cmd, capture_output=True, text=True, timeout=8)
        except (OSError, subprocess.TimeoutExpired):
            pass


def rt_info_max_plen(iface: str | None = None) -> int:
    """Current accept_ra_rt_info_max_plen for iface (fallback all)."""
    targets = []
    if iface:
        targets.append(iface)
    targets.extend(["all", "default"])
    for name in targets:
        raw = read_sysctl(f"net.ipv6.conf.{name}.accept_ra_rt_info_max_plen")
        if raw.isdigit():
            return int(raw)
    return -1


def ensure_ipv6_default_route() -> None:
    """CHIP needs IPv6 LL + Apple Thread RIO routes for multi-admin discovery."""
    iface = primary_interface()
    if not iface:
        return
    before = rt_info_max_plen(iface)
    refresh_matter_setup_wrapper()
    # Prefer the install wrapper (passwordless) — it applies full iface fix + sysctl.d.
    try:
        subprocess.run(
            ["sudo", "-n", "/usr/local/sbin/yarbo-matter-setup", str(ROOT), "ipv6-route"],
            capture_output=True,
            text=True,
            timeout=20,
        )
    except (OSError, subprocess.TimeoutExpired):
        try:
            subprocess.run(
                ["sudo", "-n", "/usr/local/sbin/yarbo-matter-setup", "ipv6-route"],
                capture_output=True,
                text=True,
                timeout=20,
            )
        except (OSError, subprocess.TimeoutExpired):
            pass
    # accept_ra=2 works even when ip_forward=1; rt_info_max_plen accepts Thread /64 RIOs
    # advertised by HomePod / Apple TV border routers (required for Apple Home multi-admin).
    for target in ("all", "default", iface, "end0", "eth0", "wlan0"):
        _sysctl_w(f"net.ipv6.conf.{target}.disable_ipv6", "0")
        _sysctl_w(f"net.ipv6.conf.{target}.accept_ra", "2")
        _sysctl_w(f"net.ipv6.conf.{target}.accept_ra_rt_info_max_plen", "64")
    # Keep Tailscale from swallowing Apple Thread RIOs / confusing CHIP multi-homing.
    if tailscale_iface_present():
        for ts in ("tailscale0", "tailscale1"):
            if iface_exists(ts):
                _sysctl_w(f"net.ipv6.conf.{ts}.accept_ra", "0")
    # Matter discovery uses IPv6 multicast even when a default route already exists.
    for cmd in (
        ["ip", "-6", "route", "add", "multicast", "ff00::/8", "dev", iface, "table", "local"],
        ["sudo", "-n", "ip", "-6", "route", "add", "multicast", "ff00::/8", "dev", iface, "table", "local"],
        [
            "sudo",
            "-n",
            "/usr/sbin/ip",
            "-6",
            "route",
            "add",
            "multicast",
            "ff00::/8",
            "dev",
            iface,
            "table",
            "local",
        ],
    ):
        try:
            subprocess.run(cmd, capture_output=True, text=True, timeout=5)
        except (OSError, subprocess.TimeoutExpired):
            continue
    # Nudge the stack to re-learn RA / RIO from the border router.
    for cmd in (
        ["rdisc6", "-1", "-r", "1", "-w", "1000", iface],
        ["sudo", "-n", "rdisc6", "-1", "-r", "1", "-w", "1000", iface],
        ["ndisc6", "-1", "-r", "1", "-w", "1000", "ff02::2", iface],
    ):
        try:
            subprocess.run(cmd, capture_output=True, text=True, timeout=6)
            break
        except (OSError, subprocess.TimeoutExpired, FileNotFoundError):
            continue
    after = rt_info_max_plen(iface)
    if before < 64 <= after:
        print(
            f"matter: Thread RIO enabled on {iface} (accept_ra_rt_info_max_plen {before}->{after})",
            flush=True,
        )
        # CHIP may already have bound sockets; restart Matter so it sees new routes
        # (plain restart — avoid recreate→ensure_ipv6 recursion). Skip while pairing
        # / Tailscale shield is active — a mid-pair restart worsens discovery.
        if _tailscale_shield_depth > 0 or commission_job_is_running():
            print("matter: skip Matter restart during pairing/Tailscale shield", flush=True)
        else:
            try:
                target = shared_matter_container() if matter_port_up() else None
                target = target or DOCKER_NAME
                reset_ws()
                run_docker(["restart", target], timeout=40.0)
                wait_matter_port(30.0)
            except Exception as exc:  # noqa: BLE001
                print(f"matter: restart after RIO enable: {exc}", flush=True)
    try:
        shown = subprocess.run(
            ["ip", "-6", "route", "show", "default"],
            capture_output=True,
            text=True,
            timeout=3,
        )
        if (shown.stdout or "").strip():
            return
    except (OSError, subprocess.TimeoutExpired):
        return
    candidates = [
        ["ip", "-6", "route", "add", "default", "dev", iface],
        ["sudo", "-n", "ip", "-6", "route", "add", "default", "dev", iface],
        ["sudo", "-n", "/usr/sbin/ip", "-6", "route", "add", "default", "dev", iface],
    ]
    for cmd in candidates:
        try:
            r = subprocess.run(cmd, capture_output=True, text=True, timeout=5)
        except (OSError, subprocess.TimeoutExpired):
            continue
        if r.returncode == 0:
            return


def tailscale_iface_present() -> bool:
    return any(iface_exists(n) for n in ("tailscale0", "tailscale1"))


_tailscale_shield_depth = 0
_tailscale_shield_ok: bool | None = None  # None=n/a, True/False after last begin
_thread_route_attempted = False
_last_matterc_hits: list[dict[str, Any]] = []
_last_ra_proof = ""
_last_routes_installed: list[str] = []
_last_rio_prefixes: list[str] = []
_last_rio_rows: list[dict[str, str]] = []
_last_pios: list[dict[str, Any]] = []
_last_pio_label = ""
_last_mesh_sources: list[str] = []
_last_omr = ""
_mdns5353 = ""
_mdns_quiesced = False
_pase_target = ""
_last_br_heard = ""
_prefix_src = ""
_last_pair_src = ""
_last_pair_hop = ""
_last_alt_hops: list[str] = []
_last_ra_adv = ""
_saved_ra_pinfo: tuple[str, str] | None = None
_held_rio_addrs: list[tuple[str, str, str]] = []
# Routable source for PASE. A link-local source is not forwarded by a border router.
PAIR_SRC = "fd58:b000:1::1"
# A LAN prefix that is not the HomePod's Thread prefix. The plug paired because it
# had an address on the LAN subnet. The Pi's only other IPv6 address is inside the
# HomePod prefix, and a link-local source gets no reply. The HomePod only routes
# this prefix back when the Pi advertises it as a route from its link-local.
PAIR_LAN_PREFIX = "fd58:b000:2::/64"
PAIR_LAN_ADDR = "fd58:b000:2::253"


def commission_job_is_running() -> bool:
    with _commission_job_lock:
        job = _commission_job
        if not job:
            return False
        return str(job.get("status") or "") in ("queued", "running", "starting")


def scan_job_is_running() -> bool:
    with _scan_job_lock:
        job = _scan_job
        if not job:
            return False
        return str(job.get("status") or "") in ("pending", "running")


def unavailable_recover_in_flight() -> bool:
    with _unavailable_recover_lock:
        return _unavailable_recovering


def _run_matter_setup_cmd(*args: str, timeout: float = 25.0) -> bool:
    refresh_matter_setup_wrapper()
    last_err = ""
    for cmd in (
        ["sudo", "-n", "/usr/local/sbin/yarbo-matter-setup", str(ROOT), *args],
        ["sudo", "-n", "/usr/local/sbin/yarbo-matter-setup", *args],
    ):
        try:
            r = subprocess.run(cmd, capture_output=True, text=True, timeout=timeout)
            if r.returncode == 0:
                return True
            last_err = (r.stderr or r.stdout or f"exit {r.returncode}").strip()
        except (OSError, subprocess.TimeoutExpired) as exc:
            last_err = str(exc)
            continue
    if last_err:
        print(f"matter: setup {' '.join(args)} failed: {last_err[:200]}", flush=True)
    return False


def flush_tailscale_ipv6_routes() -> int:
    """Drop Tailscale ULA routes so CHIP cannot prefer fd7a:… over Apple Thread."""
    removed = 0
    try:
        shown = subprocess.run(
            ["ip", "-6", "route", "show"],
            capture_output=True,
            text=True,
            timeout=3,
        )
    except (OSError, subprocess.TimeoutExpired):
        return 0
    for line in (shown.stdout or "").splitlines():
        raw = line.strip()
        if not raw or not _is_tailscale_ula(raw):
            continue
        for cmd in (
            ["sudo", "-n", "ip", "-6", "route", "del"] + raw.split(),
            ["sudo", "-n", "/usr/sbin/ip", "-6", "route", "del"] + raw.split(),
        ):
            try:
                r = subprocess.run(cmd, capture_output=True, text=True, timeout=5)
                if r.returncode == 0:
                    removed += 1
                    break
            except (OSError, subprocess.TimeoutExpired):
                continue
    return removed


def tailscale_link_up() -> bool:
    for ts in ("tailscale0", "tailscale1"):
        if iface_exists(ts) and iface_operstate(ts) == "up":
            return True
    return False


def tailscale_routing_present() -> bool:
    try:
        shown = subprocess.run(
            ["ip", "-6", "route", "show"],
            capture_output=True,
            text=True,
            timeout=3,
        )
    except (OSError, subprocess.TimeoutExpired):
        return False
    return any(_is_tailscale_ula(line.strip()) for line in (shown.stdout or "").splitlines() if line.strip())


def tailscale_ipv6_disabled() -> bool:
    for ts in ("tailscale0", "tailscale1"):
        if not iface_exists(ts):
            continue
        raw = read_sysctl(f"net.ipv6.conf.{ts}.disable_ipv6")
        if raw == "1":
            return True
    return False


def verify_tailscale_matter_shield() -> bool:
    """True when Tailscale is not presenting IPv6 routes to Matter."""
    if not tailscale_iface_present():
        return True
    if tailscale_routing_present():
        return False
    if tailscale_link_up() and not tailscale_ipv6_disabled():
        return False
    return True


def wait_for_thread_route(seconds: float = 8.0) -> str | None:
    """See _matterc, drop panel fd routes, solicit one RA.

    The accessory that answers mDNS is on-link. A route to its fd address makes
    CHIP send PASE there, and the accessory never answers (message type 33).
    Only a router advertisement may install a /64.
    """
    global _thread_route_attempted, _last_ra_proof, _last_routes_installed
    prefer = primary_interface()
    if _thread_route_attempted:
        return thread_route_hint(prefer)
    _thread_route_attempted = True
    try:
        drop_static_fd_prefixes()
    except Exception as exc:  # noqa: BLE001
        print(f"matter: drop static fd/64: {exc}", flush=True)
    budget = min(8.0, max(1.5, seconds))
    try:
        browse_matterc_mdns(min(2.5, budget))
        # Drop again in case a host route was still present, then do not add one.
        drop_static_fd_prefixes()
        if _last_matterc_hits:
            print("matter: accessory answered _matterc; looking for a Thread border router", flush=True)
    except Exception as exc:  # noqa: BLE001
        print(f"matter: matterc route install: {exc}", flush=True)
    hint = thread_route_hint(prefer)
    if hint and " proto ra " in f" {hint.lower()} ":
        _last_ra_proof = "kernel"
        return hint
    accessory_vias = {
        str(hit.get("src") or "").split("%", 1)[0].lower()
        for hit in _last_matterc_hits
        if hit.get("matterc")
    }
    try:
        text = run_rdisc6_capture(prefer, wait_ms=2000) if prefer else ""
        rows = parse_rdisc6_rios(text)
        added: list[str] = []
        for row in rows:
            prefix = str(row.get("prefix") or "")
            via = str(row.get("via") or "")
            if via.lower() in accessory_vias:
                continue
            if prefix and via and add_ipv6_route(prefix, via, prefer):
                added.append(f"{prefix} via {via}")
        if added:
            _last_routes_installed = added
            _last_ra_proof = "installed"
        elif rows:
            _last_ra_proof = _last_ra_proof or "rio_seen"
        elif re.search(r"from\s+fe80:", text or "", re.I):
            _last_ra_proof = _last_ra_proof or "ra_no_rio"
        elif not _last_ra_proof:
            _last_ra_proof = "no_ra"
    except Exception as exc:  # noqa: BLE001
        print(f"matter: rdisc6 pass: {exc}", flush=True)
        if not _last_ra_proof:
            _last_ra_proof = "no_ra"
    if thread_route_hint(prefer) is None and _last_matterc_hits:
        onlink = any(
            h.get("matterc") and not any(str(a).lower().startswith("fd") for a in (h.get("aaaa") or []))
            for h in _last_matterc_hits
        )
        if onlink and _last_ra_proof in ("", "no_ra"):
            _last_ra_proof = "onlink"
    return thread_route_hint(prefer)


def ipv6_route_sample(prefer_iface: str | None = None, limit: int = 4) -> list[str]:
    """Short non-default IPv6 routes for empty-thread diag (sanitized)."""
    prefer = (prefer_iface or primary_interface() or "").strip()
    try:
        shown = subprocess.run(
            ["ip", "-6", "route", "show"],
            capture_output=True,
            text=True,
            timeout=3,
        )
    except (OSError, subprocess.TimeoutExpired):
        return []
    out: list[str] = []
    for line in (shown.stdout or "").splitlines():
        raw = line.strip()
        if not raw:
            continue
        low = raw.lower()
        if low.startswith("default") or low.startswith("unreachable") or low.startswith("local "):
            continue
        if prefer and f"dev {prefer}" not in low and not low.startswith("fd"):
            continue
        out.append(raw[:100])
        if len(out) >= limit:
            break
    return out



def ipv6_forwarding_on() -> bool:
    return read_sysctl("net.ipv6.conf.all.forwarding") == "1"


def container_network_mode(name: str | None = None) -> str:
    target = name or shared_matter_container() or DOCKER_NAME
    try:
        inspect = run_docker(["inspect", "-f", "{{.HostConfig.NetworkMode}}", target], timeout=8.0)
    except TypeError:
        # Tests may stub run_docker without timeout=
        inspect = run_docker(["inspect", "-f", "{{.HostConfig.NetworkMode}}", target])
    if inspect.returncode != 0:
        return ""
    return (inspect.stdout or "").strip().lower()


def ensure_matter_host_network() -> None:
    """CHIP must share the host FIB to use Apple Thread RIOs / static Thread routes."""
    shared = shared_matter_container()
    name = shared if shared and matter_port_up() else DOCKER_NAME
    mode = container_network_mode(name)
    if mode in ("", "host"):
        return
    # Only act on clear non-host modes (ignore inspect stubs / unknown strings).
    if mode not in ("bridge", "default", "none") and not mode.startswith("container:"):
        print(f"matter: {name} NetworkMode={mode!r}; leaving alone", flush=True)
        return
    print(f"matter: {name} NetworkMode={mode!r}; recreating with --network host", flush=True)
    want = primary_interface()
    if shared and name == shared:
        recreate_shared_matter_container(want)
    else:
        recreate_matter_container()


def parse_rdisc6_rios(text: str) -> list[dict[str, str]]:
    """Extract Apple-style Thread RIO prefixes + router LL from rdisc6 output."""
    rows: list[dict[str, str]] = []
    router = ""
    for raw in (text or "").splitlines():
        line = raw.strip()
        low = line.lower()
        if low.startswith("from "):
            parts = line.split()
            if len(parts) >= 2 and parts[1].lower().startswith("fe80:"):
                router = parts[1].split("%")[0]
            continue
        # "Route: fdxx::/64" or "Route                    : fdxx::/64"
        if "route" in low and ":" in line:
            # Prefer explicit Route Information Option lines.
            if "route preference" in low or "route lifetime" in low:
                continue
            m = re.search(r"(fd[0-9a-f:]+)/\s*(\d{1,3})", line, re.I)
            if not m:
                m = re.search(r"(fd[0-9a-f:]+)::/?(\d{0,3})", line, re.I)
            if not m:
                continue
            prefix = m.group(1)
            if not prefix.endswith("::"):
                # normalize bare fdaddr to /64 network if plen given
                pass
            plen = m.group(2) or "64"
            if not plen.isdigit():
                plen = "64"
            plen_i = int(plen)
            if plen_i < 48 or plen_i > 64:
                continue
            if _is_tailscale_ula(prefix):
                continue
            # Build CIDR
            if "/" in prefix:
                cidr = prefix
            else:
                base = prefix if prefix.endswith("::") else prefix.rstrip(":") + "::"
                cidr = f"{base}/{plen_i}"
            rows.append({"prefix": cidr, "via": router})
    # Attach last-seen router to rows that missed via (rdisc6 prints from at end).
    if router:
        for row in rows:
            if not row.get("via"):
                row["via"] = router
    # Dedup
    out: list[dict[str, str]] = []
    seen: set[str] = set()
    for row in rows:
        key = f"{row.get('prefix')}|{row.get('via')}"
        if key in seen:
            continue
        seen.add(key)
        out.append(row)
    return out


def run_rdisc6_capture(iface: str, wait_ms: int = 3500) -> str:
    """Solicit RAs and return rdisc6 stdout (needs ndisc6 package)."""
    for cmd in (
        ["rdisc6", "-1", "-n", "-r", "3", "-w", str(wait_ms), iface],
        ["sudo", "-n", "rdisc6", "-1", "-n", "-r", "3", "-w", str(wait_ms), iface],
        ["rdisc6", "-1", "-r", "3", "-w", str(wait_ms), iface],
        ["sudo", "-n", "rdisc6", "-1", "-r", "3", "-w", str(wait_ms), iface],
    ):
        try:
            r = subprocess.run(cmd, capture_output=True, text=True, timeout=max(6.0, wait_ms / 1000.0 + 3))
        except (OSError, subprocess.TimeoutExpired, FileNotFoundError):
            continue
        out = (r.stdout or "") + "\n" + (r.stderr or "")
        if out.strip():
            return out
    return ""


def resolve_matterc_thread_prefixes() -> list[str]:
    """Resolve _matterc AAAA records and return Thread ULA /64 prefixes (not Tailscale)."""
    prefixes: list[str] = []
    for cmd in (
        ["avahi-browse", "-t", "-r", "-p", "_matterc._udp"],
        ["timeout", "6", "avahi-browse", "-t", "-r", "-p", "_matterc._udp"],
    ):
        try:
            r = subprocess.run(cmd, capture_output=True, text=True, timeout=8)
        except (OSError, subprocess.TimeoutExpired, FileNotFoundError):
            continue
        for line in (r.stdout or "").splitlines():
            for m in re.finditer(r"(fd[0-9a-f:]{10,})", line, re.I):
                addr = m.group(1).lower()
                if _is_tailscale_ula(addr):
                    continue
                # Collapse to /64: first 4 hextets
                hextets = addr.split(":")
                # Expand poorly — take leading fdxx:yy:zz pattern commonly advertised
                parts = [p for p in addr.split(":") if p != ""]
                if len(parts) >= 3:
                    cidr = f"{parts[0]}:{parts[1]}:{parts[2]}::/64"
                else:
                    cidr = addr if "/" in addr else f"{addr}::/64"
                if cidr not in prefixes:
                    prefixes.append(cidr)
        if prefixes:
            break
    return prefixes[:6]


def discover_apple_thread_rios(iface: str | None = None) -> list[dict[str, str]]:
    """Find Thread prefixes via rdisc6 RIO and/or resolved _matterc addresses."""
    nic = (iface or primary_interface() or "").strip()
    if not nic:
        return []
    text = run_rdisc6_capture(nic)
    rows = parse_rdisc6_rios(text)
    # Fallback: Thread ULA from commissionable Matter DNS-SD + router LL from RA/from matterc.
    routers = [r.get("via") or "" for r in rows if r.get("via")]
    if not routers:
        # Prefer fe80 from rdisc6 "from" even without Route lines
        for m in re.finditer(r"from\s+(fe80:[0-9a-f:]+)", text or "", re.I):
            routers.append(m.group(1).split("%")[0])
        # Matterc responders are often the BR or on-link proxies
        for hit in browse_matterc_mdns(1.2)[:4]:
            m = re.search(r"(fe80:[0-9a-f:]+)", str(hit), re.I)
            if m:
                routers.append(m.group(1).split("%")[0])
    via = routers[0] if routers else ""
    for prefix in resolve_matterc_thread_prefixes():
        if any(r.get("prefix") == prefix for r in rows):
            continue
        if via:
            rows.append({"prefix": prefix, "via": via, "source": "matterc"})
        else:
            rows.append({"prefix": prefix, "via": "", "source": "matterc"})
    for r in rows:
        r.setdefault("source", "rdisc6")
    return rows


def delete_ipv6_prefix(prefix: str) -> None:
    """Remove every route for prefix, including a kernel router advertisement."""
    prefix = (prefix or "").strip()
    if not prefix or _is_tailscale_ula(prefix):
        return
    for _ in range(4):
        removed = False
        for cmd in (
            ["sudo", "-n", "ip", "-6", "route", "del", prefix],
            ["sudo", "-n", "/usr/sbin/ip", "-6", "route", "del", prefix],
            ["ip", "-6", "route", "del", prefix],
        ):
            try:
                result = subprocess.run(cmd, capture_output=True, text=True, timeout=5)
            except (OSError, subprocess.TimeoutExpired):
                continue
            if result.returncode == 0:
                removed = True
                print(f"matter: removed route {prefix}", flush=True)
                break
        if not removed:
            return


def add_ipv6_route(prefix: str, via: str, iface: str, src: str = "", metric: int = 100) -> bool:
    """Install Thread /64 via Apple BR link-local (same workaround as HA on broken RIO kernels)."""
    prefix = (prefix or "").strip()
    via = (via or "").strip().split("%")[0]
    iface = (iface or "").strip()
    src = (src or "").strip().split("%", 1)[0]
    if not prefix or not via or not iface:
        return False
    if not via.lower().startswith("fe80:"):
        return False
    if _is_tailscale_ula(prefix) or (src and _is_tailscale_ula(src)):
        return False
    tail = ["src", src, "metric", str(metric)] if src else ["metric", str(metric)]
    for cmd in (
        ["sudo", "-n", "ip", "-6", "route", "replace", prefix, "via", via, "dev", iface, *tail],
        ["sudo", "-n", "/usr/sbin/ip", "-6", "route", "replace", prefix, "via", via, "dev", iface, *tail],
        ["ip", "-6", "route", "replace", prefix, "via", via, "dev", iface, *tail],
    ):
        try:
            r = subprocess.run(cmd, capture_output=True, text=True, timeout=8)
            if r.returncode == 0:
                print(f"matter: installed Thread route {prefix} via {via} dev {iface}", flush=True)
                return True
            err = (r.stderr or r.stdout or "").strip()
            if err:
                print(f"matter: route replace failed: {err[:160]}", flush=True)
        except (OSError, subprocess.TimeoutExpired) as exc:
            print(f"matter: route replace error: {exc}", flush=True)
            continue
    # Passwordless wrapper fallback
    ok = _run_matter_setup_cmd("thread-route-add", prefix, via, iface)
    return ok


def install_discovered_thread_routes(iface: str | None = None) -> dict[str, Any]:
    """Discover Apple Thread RIOs and install static routes when kernel did not."""
    nic = (iface or primary_interface() or "").strip()
    result: dict[str, Any] = {
        "iface": nic,
        "rios": [],
        "installed": [],
        "ra_proof": "none",
        "forwarding": ipv6_forwarding_on(),
    }
    if not nic:
        return result
    # Ensure RIO sysctls + solicit
    ensure_ipv6_default_route()
    if Path(f"/proc/sys/net/ipv6/conf/{nic}/accept_ra_rt_info_min_plen").exists():
        _sysctl_w(f"net.ipv6.conf.{nic}.accept_ra_rt_info_min_plen", "0")
        _sysctl_w("net.ipv6.conf.all.accept_ra_rt_info_min_plen", "0")
    hint = thread_route_hint(nic)
    if hint:
        result["ra_proof"] = "kernel"
        result["rios"] = [{"prefix": hint, "via": "", "source": "kernel"}]
        return result
    rows = discover_apple_thread_rios(nic)
    result["rios"] = rows
    if not rows:
        # Distinguish no RA vs RA without Route option
        text = run_rdisc6_capture(nic, wait_ms=2500)
        if re.search(r"from\s+fe80:", text or "", re.I):
            result["ra_proof"] = "ra_no_rio"
        else:
            result["ra_proof"] = "no_ra"
        return result
    result["ra_proof"] = "rio_seen"
    for row in rows:
        prefix = str(row.get("prefix") or "")
        via = str(row.get("via") or "")
        if not via:
            continue
        if add_ipv6_route(prefix, via, nic):
            result["installed"].append(f"{prefix} via {via}")
    if result["installed"] or thread_route_hint(nic):
        result["ra_proof"] = "installed" if result["installed"] else "kernel"
    return result


def begin_tailscale_matter_shield() -> bool:
    """Hide Tailscale IPv6 for one pairing attempt. Leave the tunnel up."""
    global _tailscale_shield_depth, _tailscale_shield_ok
    if not (tailscale_iface_present() or iface_exists("tailscale0") or iface_exists("tailscale1")):
        _tailscale_shield_ok = None
        return False
    _tailscale_shield_depth += 1
    print("matter: hiding Tailscale IPv6 during pairing (tunnel stays up)", flush=True)
    setup_ok = _run_matter_setup_cmd("tailscale-shield")
    for ts in ("tailscale0", "tailscale1"):
        if iface_exists(ts):
            _sysctl_w(f"net.ipv6.conf.{ts}.disable_ipv6", "1")
            _sysctl_w(f"net.ipv6.conf.{ts}.accept_ra", "0")
    flush_tailscale_ipv6_routes()
    ok = verify_tailscale_matter_shield()
    _tailscale_shield_ok = ok and (setup_ok or ok)
    if not ok:
        print("matter: Tailscale IPv6 still visible (fd7a routes remain)", flush=True)
    # Re-learn Apple BR RIOs now that Tailscale IPv6 is out of the way.
    route = wait_for_thread_route(20.0)
    if route:
        print(f"matter: Thread route after shield: {route[:120]}", flush=True)
    else:
        print("matter: no Apple Thread RIO yet after Tailscale IPv6 hide", flush=True)
    return True


def end_tailscale_matter_shield() -> None:
    global _tailscale_shield_depth, _tailscale_shield_ok
    if _tailscale_shield_depth <= 0:
        return
    _tailscale_shield_depth -= 1
    if _tailscale_shield_depth > 0:
        return
    print("matter: restoring Tailscale IPv6 after pairing", flush=True)
    _run_matter_setup_cmd("tailscale-unshield")
    for ts in ("tailscale0", "tailscale1"):
        if iface_exists(ts):
            _sysctl_w(f"net.ipv6.conf.{ts}.disable_ipv6", "0")
    _tailscale_shield_ok = None


def _is_tailscale_ula(line: str) -> bool:
    """Tailscale IPv6 ULA is fd7a:115c:a1e0::/48 — not Apple Thread."""
    low = line.lower()
    return "fd7a:115c:a1e0:" in low or "dev tailscale" in low


def thread_route_hint(prefer_iface: str | None = None) -> str | None:
    """Best-effort Apple Thread RIO on the LAN NIC — never Tailscale/VPN overlays."""
    prefer = (prefer_iface or primary_interface() or "").strip()
    try:
        shown = subprocess.run(
            ["ip", "-6", "route", "show"],
            capture_output=True,
            text=True,
            timeout=3,
        )
    except (OSError, subprocess.TimeoutExpired):
        return None
    candidates: list[str] = []
    for line in (shown.stdout or "").splitlines():
        raw = line.strip()
        low = raw.lower()
        if not raw or "unreachable" in low or low.startswith("default"):
            continue
        if _is_tailscale_ula(raw) or any(
            f"dev {v}" in low for v in ("tailscale0", "tailscale1", "docker0", "wg0")
        ):
            continue
        # Require the route to land on a real LAN NIC.
        dev = ""
        parts = low.split()
        if "dev" in parts:
            try:
                dev = parts[parts.index("dev") + 1]
            except (ValueError, IndexError):
                dev = ""
        if dev in ("lo", "lo0"):
            continue
        if dev and iface_is_virtual(dev):
            continue
        # A /128 local address such as the v97 PASE source is not a Thread route.
        # A /64 proto kernel route is the prefix source used to keep the reply on-link.
        if " proto kernel " in f" {low} " and " via " not in low:
            dest = low.split()[0]
            if not dest.endswith("/64"):
                continue
        if low.startswith("fd58:b000:1::"):
            continue
        if prefer and dev and dev != prefer:
            # Keep as fallback only when nothing on the primary NIC.
            pass
        is_threadish = (
            (low.startswith("fd") and not _is_tailscale_ula(raw))
            or " proto ra " in f" {low} "
            or ("via fe80:" in low and "dev " in low)
        )
        if not is_threadish:
            continue
        if prefer and dev and dev != prefer:
            candidates.append(raw[:160])
            continue
        candidates.append(raw[:160])
    if not candidates:
        return None
    accessory_prefix = ""
    try:
        _host, accessory_prefix, _iface = matterc_fd_target()
    except Exception:  # noqa: BLE001
        accessory_prefix = ""

    def rank(line: str) -> tuple[int, int, int]:
        low = line.lower()
        dest = low.split()[0]
        covers = 0
        if accessory_prefix and (dest == accessory_prefix.lower() or dest.startswith(accessory_prefix.split("/")[0].lower())):
            covers = 1
        # A static route we installed must win over the kernel RA via the other router.
        static = 0 if " proto ra " in f" {low} " else 1
        return (covers, static, 1 if " via " in low else 0)

    candidates.sort(key=rank, reverse=True)
    return candidates[0]


def _read_dns_name(data: bytes, offset: int, depth: int = 0) -> tuple[str, int]:
    labels: list[str] = []
    jumped = False
    end_at = offset
    guard = 0
    while guard < 20 and 0 <= offset < len(data):
        guard += 1
        length = data[offset]
        if length == 0:
            offset += 1
            if not jumped:
                end_at = offset
            break
        if length & 0xC0 == 0xC0:
            if offset + 1 >= len(data):
                break
            ptr = ((length & 0x3F) << 8) | data[offset + 1]
            if not jumped:
                end_at = offset + 2
            jumped = True
            if depth > 8 or ptr >= len(data):
                break
            target, _ = _read_dns_name(data, ptr, depth + 1)
            if target:
                labels.append(target)
            break
        offset += 1
        if offset + length > len(data):
            break
        labels.append(data[offset : offset + length].decode("ascii", "replace"))
        offset += length
        if not jumped:
            end_at = offset
    return ".".join(labels), end_at


def parse_mdns_message(data: bytes) -> dict[str, Any]:
    """Pull _matterc names, AAAA addresses, and the SRV port out of one DNS message."""
    empty: dict[str, Any] = {"matterc": False, "aaaa": [], "a": [], "hosts": [], "response": False, "port": 0}
    if len(data) < 12:
        return empty
    flags, qd, an, ns, ar = struct.unpack("!HHHHH", data[2:12])
    is_response = bool(flags & 0x8000)
    offset = 12
    names: list[str] = []
    aaaas: list[str] = []
    ipv4s: list[str] = []
    hosts: list[str] = []
    port = 0
    other_srv: list[int] = []

    def take_name() -> str:
        nonlocal offset
        name, offset = _read_dns_name(data, offset)
        if name:
            names.append(name)
        return name

    try:
        for _ in range(qd):
            take_name()
            offset += 4
        for _ in range(an + ns + ar):
            name = take_name()
            if offset + 10 > len(data):
                break
            rtype, _rclass, _ttl, rdlen = struct.unpack("!HHIH", data[offset : offset + 10])
            offset += 10
            rdata = data[offset : offset + rdlen]
            rdata_at = offset
            offset += rdlen
            if rtype == 1 and len(rdata) == 4:
                ipv4s.append(socket.inet_ntop(socket.AF_INET, rdata))
            elif rtype == 28 and len(rdata) == 16:
                aaaas.append(socket.inet_ntop(socket.AF_INET6, rdata))
            elif rtype == 33 and len(rdata) >= 6:
                srv_port = struct.unpack("!HHH", rdata[:6])[2]
                if 0 < srv_port < 65536:
                    if "_matterc" in name.lower() and port == 0:
                        port = int(srv_port)
                    elif "_matterc" not in name.lower():
                        other_srv.append(int(srv_port))
            if rtype in (12, 33) and rdata:
                # PTR target, or SRV name after 6-byte header.
                start = rdata_at + (6 if rtype == 33 and len(rdata) > 6 else 0)
                target, _ = _read_dns_name(data, start)
                if target:
                    names.append(target)
                    if rtype == 33 and "_matterc" in name.lower() and "_matterc" not in target.lower():
                        if target not in hosts:
                            hosts.append(target)
    except Exception:  # noqa: BLE001
        return empty
    blob = " ".join(names).lower()
    matterc = bool(is_response and "_matterc" in blob)
    if matterc and port == 0 and len(other_srv) == 1:
        port = other_srv[0]
    return {
        "matterc": matterc,
        "aaaa": aaaas,
        "a": ipv4s,
        "hosts": hosts,
        "response": is_response,
        "port": port,
    }


def _mdns_name_query(fqdn: str, qtype: int) -> bytes:
    """QU query for one hostname so the HomePod unicasts A/AAAA to this socket."""
    labels = b"".join(
        bytes([len(part)]) + part.encode("ascii")
        for part in fqdn.strip(".").split(".")
        if part
    ) + b"\x00"
    return struct.pack("!HHHHHH", 0x1200, 0, 1, 0, 0, 0) + labels + struct.pack("!HH", qtype, 0x8001)


def query_mdns_addresses(fqdn: str, seconds: float = 1.2) -> dict[str, list[str]]:
    """A and AAAA for the _matterc hostname. The service reply often has only the mesh address."""
    found_a: list[str] = []
    found_aaaa: list[str] = []
    if not fqdn or fqdn.lower().startswith("_"):
        return {"a": found_a, "aaaa": found_aaaa}
    packets = [_mdns_name_query(fqdn, 1), _mdns_name_query(fqdn, 28)]
    ifaces = _lan_ifaces() or [""]
    sock = None
    try:
        sock = socket.socket(socket.AF_INET6, socket.SOCK_DGRAM)
        sock.setsockopt(socket.IPPROTO_IPV6, socket.IPV6_MULTICAST_HOPS, 1)
        try:
            sock.bind(("::", 0))
        except OSError:
            return {"a": found_a, "aaaa": found_aaaa}
        for iface in ifaces:
            scope = 0
            if iface:
                try:
                    scope = socket.if_nametoindex(iface)
                except OSError:
                    scope = 0
            if scope:
                try:
                    sock.setsockopt(socket.IPPROTO_IPV6, socket.IPV6_MULTICAST_IF, scope)
                except OSError:
                    pass
            for packet in packets:
                try:
                    sock.sendto(packet, ("ff02::fb", 5353, 0, scope))
                except OSError:
                    continue
        sock.settimeout(0.3)
        deadline = time.time() + max(0.6, seconds)
        while time.time() < deadline:
            try:
                data, _addr = sock.recvfrom(2048)
            except TimeoutError:
                continue
            except OSError:
                break
            parsed = parse_mdns_message(data)
            for addr in parsed.get("a") or []:
                if addr not in found_a:
                    found_a.append(addr)
            for addr in parsed.get("aaaa") or []:
                if addr not in found_aaaa:
                    found_aaaa.append(addr)
    except OSError as exc:
        print(f"matter: mdns host {fqdn}: {exc}", flush=True)
    finally:
        if sock is not None:
            sock.close()
    return {"a": found_a, "aaaa": found_aaaa}


def resolve_matter_host_addrs() -> None:
    """Ask for the hostname's other addresses. _matterc often carries only the mesh-local one."""
    names: list[str] = []
    for hit in _last_matterc_hits:
        for host in hit.get("hosts") or []:
            if host not in names:
                names.append(host)
    for name in names[:4]:
        try:
            found = query_mdns_addresses(name, 1.2)
        except Exception as exc:  # noqa: BLE001
            print(f"matter: host lookup {name}: {exc}", flush=True)
            continue
        if not found.get("a") and not found.get("aaaa"):
            continue
        print(
            f"matter: {name} a={','.join(found.get('a') or []) or '-'} "
            f"aaaa={','.join(found.get('aaaa') or []) or '-'}",
            flush=True,
        )
        for hit in _last_matterc_hits:
            if name not in (hit.get("hosts") or []):
                continue
            hit.setdefault("a", [])
            hit.setdefault("aaaa", [])
            for addr in found.get("a") or []:
                if addr not in hit["a"]:
                    hit["a"].append(addr)
            for addr in found.get("aaaa") or []:
                if addr not in hit["aaaa"]:
                    hit["aaaa"].append(addr)


def ipv6_prefix64(addr: str) -> str:
    packed = socket.inet_pton(socket.AF_INET6, addr.split("%", 1)[0])
    return socket.inet_ntop(socket.AF_INET6, packed[:8] + bytes(8)) + "/64"


def ipv6_host128(addr: str) -> str:
    raw = addr.split("%", 1)[0]
    socket.inet_pton(socket.AF_INET6, raw)
    return f"{raw}/128"


def drop_static_fd_prefixes() -> int:
    """Delete metric-100 fd routes this panel installed (not proto ra).

    Both the /64 and the later /128 sent PASE to the accessory fd address.
    The accessory did not answer that handshake. Link-local needs no route.
    """
    removed = 0
    try:
        shown = subprocess.run(
            ["ip", "-6", "route", "show"],
            capture_output=True,
            text=True,
            timeout=3,
        )
    except (OSError, subprocess.TimeoutExpired):
        return 0
    for raw in (shown.stdout or "").splitlines():
        line = raw.strip()
        low = line.lower()
        if not line or " proto ra " in f" {low} " or " via " not in low:
            continue
        dest = line.split()[0]
        dest_low = dest.lower()
        if not dest_low.startswith("fd") or _is_tailscale_ula(line):
            continue
        if "metric 100" not in low and "metric 50" not in low:
            continue
        # /64, explicit /128, or a host route shown without a prefix length.
        if "/" in dest and not dest.endswith("/64") and not dest.endswith("/128"):
            continue
        for cmd in (
            ["sudo", "-n", "ip", "-6", "route", "del", dest],
            ["sudo", "-n", "/usr/sbin/ip", "-6", "route", "del", dest],
            ["ip", "-6", "route", "del", dest],
        ):
            try:
                result = subprocess.run(cmd, capture_output=True, text=True, timeout=5)
            except (OSError, subprocess.TimeoutExpired):
                continue
            if result.returncode == 0:
                removed += 1
                print(f"matter: removed static fd route {dest}", flush=True)
                break
    return removed


def _matterc_query_packet() -> bytes:
    qname = "_matterc._udp.local"
    labels = b"".join(bytes([len(part)]) + part.encode("ascii") for part in qname.split(".")) + b"\x00"
    return struct.pack("!HHHHHH", 0x1200, 0, 1, 0, 0, 0) + labels + struct.pack("!HH", 12, 1)


def _lan_ifaces() -> list[str]:
    found: list[str] = []
    for name in (primary_interface(), "end0", "eth0", "wlan0"):
        if name and name not in found and iface_exists(name) and not iface_is_virtual(name):
            found.append(name)
    return found


def _matterc_line_is_real(text: str) -> bool:
    low = str(text or "").lower()
    if not low or "no _matterc" in low or "mdns " in low or "failed" in low or "error" in low:
        return False
    return "_matterc" in low or " matterc " in f" {low} "


def format_matterc_hit(hit: dict[str, Any]) -> str:
    aaaas = [str(a) for a in (hit.get("aaaa") or [])]
    fds = [a for a in aaaas if a.lower().startswith("fd") and not _is_tailscale_ula(a)]
    fd = ipv6_prefix64(fds[0]) if fds else "none"
    return f"{hit.get('src') or '?'} matterc fd={fd} via={hit.get('src') or 'none'} iface={hit.get('iface') or '?'}"


def install_routes_from_matterc_hits() -> list[str]:
    """Do not route the accessory fd address.

    v89 installed fdef:…/128 via the accessory link-local. CHIP then sent PASE
    to that address and timed out waiting for message 33 (PBKDFParamResponse).
    The accessory is on-link, so the handshake has to use its fe80 address.
    """
    return []


def clear_unreachable_fd_routes() -> int:
    """Delete unreachable fd routes left from the v92 pairing attempt.

    An unreachable prefix makes CHIP fail immediately with ENETUNREACH, which
    python-matter-server reports as error_code 1 and CHIP wraps as 0x03.
    """
    removed = 0
    try:
        shown = subprocess.run(
            ["ip", "-6", "route", "show"],
            capture_output=True,
            text=True,
            timeout=3,
        )
    except (OSError, subprocess.TimeoutExpired):
        return 0
    for raw in (shown.stdout or "").splitlines():
        parts = raw.split()
        if len(parts) < 2 or parts[0].lower() != "unreachable":
            continue
        dest = parts[1]
        if not dest.lower().startswith("fd") or _is_tailscale_ula(dest):
            continue
        for cmd in (
            ["sudo", "-n", "ip", "-6", "route", "del", "unreachable", dest],
            ["sudo", "-n", "/usr/sbin/ip", "-6", "route", "del", "unreachable", dest],
            ["ip", "-6", "route", "del", "unreachable", dest],
        ):
            try:
                result = subprocess.run(cmd, capture_output=True, text=True, timeout=5)
            except (OSError, subprocess.TimeoutExpired):
                continue
            if result.returncode == 0:
                removed += 1
                print(f"matter: cleared unreachable {dest}", flush=True)
                break
    return removed


def _ip_ok(args: list[str]) -> bool:
    for cmd in (
        ["sudo", "-n", "ip", *args],
        ["sudo", "-n", "/usr/sbin/ip", *args],
        ["ip", *args],
    ):
        try:
            result = subprocess.run(cmd, capture_output=True, text=True, timeout=5)
        except (OSError, subprocess.TimeoutExpired):
            continue
        if result.returncode == 0:
            return True
    return False


def eui64_to_mac(addr: str) -> str:
    """MAC from an fe80 address that embeds EUI-64, or ''."""
    try:
        packed = socket.inet_pton(socket.AF_INET6, addr.split("%", 1)[0])
    except OSError:
        return ""
    iid = packed[8:]
    if iid[3:5] != b"\xff\xfe":
        return ""
    mac = bytearray(iid[:3] + iid[5:])
    mac[0] ^= 0x02
    return ":".join(f"{b:02x}" for b in mac)


def release_local_v6(addr: str) -> None:
    addr = addr.split("%", 1)[0]
    if not addr:
        return
    _ip_ok(["-6", "addr", "del", f"{addr}/128", "dev", "lo"])


def install_onlink_accessory_route() -> str:
    """Retired. v94 delivered PASE to the accessory MAC and message 33 still never came."""
    return ""


def pick_border_router(candidates: list[str], accessory: set[str]) -> str:
    """Border router that is not the accessory. Prefer a link-local, else a routable address."""
    blocked = {item.split("%", 1)[0].lower() for item in accessory if item}
    fe80s: list[str] = []
    others: list[str] = []
    for raw in candidates:
        src = str(raw or "").split("%", 1)[0]
        low = src.lower()
        if not low or low in blocked or low.startswith("ff") or _is_tailscale_ula(low):
            continue
        if low.startswith("fe80:"):
            fe80s.append(src)
        elif ":" in low:
            others.append(src)
    if fe80s:
        return fe80s[0]
    return others[0] if others else ""


def local_fe80s() -> set[str]:
    """Link-locals on this Pi, so a border-router route is not via ourselves."""
    found: set[str] = set()
    try:
        shown = subprocess.run(
            ["ip", "-6", "-o", "addr", "show", "scope", "link"],
            capture_output=True,
            text=True,
            timeout=3,
        )
    except (OSError, subprocess.TimeoutExpired):
        return found
    for match in re.finditer(r"\b(fe80:[0-9a-f:]+)", shown.stdout or "", re.I):
        found.add(match.group(1).split("/", 1)[0].lower())
    return found


def accessory_link_locals() -> set[str]:
    found: set[str] = set()
    for hit in _last_matterc_hits:
        src = str(hit.get("src") or "").split("%", 1)[0].lower()
        if src.startswith("fe80:"):
            found.add(src)
    return found


def matterc_fd_target() -> tuple[str, str, str]:
    """Return (fd host, /64, iface) from the latest _matterc hit."""
    for hit in _last_matterc_hits:
        if not hit.get("matterc"):
            continue
        iface = str(hit.get("iface") or primary_interface() or "")
        for addr in hit.get("aaaa") or []:
            raw = str(addr).split("%", 1)[0]
            if raw.lower().startswith("fd") and not _is_tailscale_ula(raw):
                try:
                    return raw, ipv6_prefix64(raw), iface
                except OSError:
                    continue
    return "", "", ""


def drop_onlink_fd_host_routes() -> int:
    """Remove v94-style host routes that pin the accessory fd address to its own MAC.

    Those routes are more specific than a border-router /64, and the accessory
    never answered PASE on them.
    """
    removed = 0
    try:
        shown = subprocess.run(["ip", "-6", "route", "show"], capture_output=True, text=True, timeout=3)
    except (OSError, subprocess.TimeoutExpired):
        return 0
    for raw in (shown.stdout or "").splitlines():
        line = raw.strip()
        low = line.lower()
        if not line or " via " in low or " proto ra " in f" {low} " or " dev lo" in low:
            continue
        dest = line.split()[0]
        if not dest.lower().startswith("fd") or _is_tailscale_ula(dest):
            continue
        if "/" in dest and not dest.endswith("/128"):
            continue
        host = dest.split("/", 1)[0]
        iface = ""
        parts = low.split()
        if "dev" in parts:
            try:
                iface = parts[parts.index("dev") + 1]
            except (ValueError, IndexError):
                iface = ""
        deleted = _ip_ok(["-6", "route", "del", dest, "dev", iface]) if iface else _ip_ok(["-6", "route", "del", dest])
        if not deleted:
            continue
        removed += 1
        if iface:
            _ip_ok(["-6", "neigh", "del", host, "dev", iface])
        print(f"matter: removed on-link fd host route {dest}", flush=True)
    return removed


def iface_fe80(iface: str) -> str:
    """First link-local configured on a LAN NIC."""
    if not iface:
        return ""
    try:
        shown = subprocess.run(
            ["ip", "-6", "-o", "addr", "show", "dev", iface, "scope", "link"],
            capture_output=True,
            text=True,
            timeout=3,
        )
    except (OSError, subprocess.TimeoutExpired):
        return ""
    for match in re.finditer(r"\b(fe80:[0-9a-f:]+)", shown.stdout or "", re.I):
        return match.group(1).split("/", 1)[0]
    return ""


def _mdns_query(service: str) -> bytes:
    """PTR query with the QU bit so the answer is unicast to this socket.

    A normal mDNS reply is multicast to UDP 5353. v95 listened on an ephemeral
    port, so a HomePod's _meshcop answer never arrived and pairing reported nobr.
    """
    qname = f"{service}._udp.local"
    labels = b"".join(bytes([len(part)]) + part.encode("ascii") for part in qname.split(".")) + b"\x00"
    return struct.pack("!HHHHHH", 0x1200, 0, 1, 0, 0, 0) + labels + struct.pack("!HH", 12, 0x8001)


def _join_mdns(sock: socket.socket, scope: int) -> None:
    if not scope:
        return
    try:
        group = socket.inet_pton(socket.AF_INET6, "ff02::fb") + struct.pack("@I", scope)
        sock.setsockopt(socket.IPPROTO_IPV6, socket.IPV6_JOIN_GROUP, group)
    except OSError as exc:
        print(f"matter: mdns join {scope}: {exc}", flush=True)


def browse_mdns_sources(label: str, seconds: float = 3.0) -> list[str]:
    """Link-locals that answer an mDNS service, in arrival order."""
    needle = label.encode("ascii")
    packet = _mdns_query(label)
    found: list[str] = []
    ifaces = _lan_ifaces() or [""]
    sock = None
    try:
        sock = socket.socket(socket.AF_INET6, socket.SOCK_DGRAM)
        sock.setsockopt(socket.IPPROTO_IPV6, socket.IPV6_MULTICAST_HOPS, 1)
        try:
            sock.setsockopt(socket.IPPROTO_IPV6, socket.IPV6_V6ONLY, 1)
        except OSError:
            pass
        try:
            sock.bind(("::", 5353))
        except OSError:
            sock.bind(("::", 0))
        for iface in ifaces:
            scope = 0
            if iface:
                try:
                    scope = socket.if_nametoindex(iface)
                except OSError:
                    scope = 0
            _join_mdns(sock, scope)
            if scope:
                try:
                    sock.setsockopt(socket.IPPROTO_IPV6, socket.IPV6_MULTICAST_IF, scope)
                except OSError:
                    pass
            try:
                sock.sendto(packet, ("ff02::fb", 5353, 0, scope))
            except OSError as exc:
                print(f"matter: mdns send {label} {iface or '?'}: {exc}", flush=True)
        sock.settimeout(0.35)
        deadline = time.time() + max(0.8, seconds)
        while time.time() < deadline and len(found) < 8:
            try:
                data, addr = sock.recvfrom(2048)
            except TimeoutError:
                continue
            except OSError:
                break
            if needle not in data:
                continue
            src = str(addr[0]).split("%", 1)[0]
            low = src.lower()
            if not low or low.startswith("ff") or _is_tailscale_ula(low):
                continue
            if src not in found:
                found.append(src)
    except OSError as exc:
        print(f"matter: mdns browse {label}: {exc}", flush=True)
    finally:
        if sock is not None:
            sock.close()
    return found


def remember_mesh_sources(sources: list[str]) -> None:
    """Keep every _meshcop answer, including a ULA, for the pairing toast."""
    global _last_mesh_sources, _last_br_heard
    found: list[str] = []
    for raw in sources:
        src = str(raw or "").split("%", 1)[0]
        if not src or src.lower().startswith("ff") or src in found:
            continue
        found.append(src)
    _last_mesh_sources = found
    _last_br_heard = found[0] if found else "none"


def discover_border_router_via(iface: str) -> str:
    """HomePod/Apple TV (or other BR) link-local that can forward the Thread prefix."""
    global _last_br_heard
    accessory = accessory_link_locals()
    candidates: list[str] = []
    mesh: list[str] = []
    try:
        mesh = browse_mdns_sources("_meshcop", 3.0)
        candidates.extend(mesh)
    except Exception as exc:  # noqa: BLE001
        print(f"matter: meshcop browse: {exc}", flush=True)
    remember_mesh_sources(mesh)
    try:
        text = run_rdisc6_capture(iface, wait_ms=2000) if iface else ""
        for row in parse_rdisc6_rios(text):
            prefix = str(row.get("prefix") or "")
            via = str(row.get("via") or "").split("%", 1)[0]
            if prefix.lower().startswith("fd") and not _is_tailscale_ula(prefix) and via:
                candidates.append(via)
    except Exception as exc:  # noqa: BLE001
        print(f"matter: border-router rdisc6: {exc}", flush=True)
    blocked = accessory | local_fe80s()
    for hit in _last_matterc_hits:
        for addr in hit.get("aaaa") or []:
            raw = str(addr).split("%", 1)[0].lower()
            if raw.startswith("fd") and not _is_tailscale_ula(raw):
                blocked.add(raw)
    chosen = pick_border_router(candidates, blocked)
    heard: list[str] = []
    for raw in candidates:
        src = str(raw or "").split("%", 1)[0]
        if src.lower().startswith("fe80:") and src not in heard:
            heard.append(src)
    if chosen:
        _last_br_heard = chosen
        print(f"matter: Thread border router {chosen} heard={','.join(heard)}", flush=True)
    elif any(item.lower() in accessory for item in heard):
        _last_br_heard = "self"
        print(f"matter: meshcop only from the accessory ({','.join(heard)})", flush=True)
    else:
        _last_br_heard = "none"
        print("matter: no Thread border router answered _meshcop", flush=True)
    return chosen


def ipv6_network_text(raw16: bytes, plen: int) -> str:
    """Masked prefix from 16 prefix bytes and a bit length."""
    if plen <= 0 or plen > 128:
        plen = 64
    bits = int.from_bytes(raw16[:16].ljust(16, b"\x00"), "big")
    if plen < 128:
        bits &= ((1 << 128) - 1) << (128 - plen)
    addr = socket.inet_ntop(socket.AF_INET6, bits.to_bytes(16, "big"))
    return f"{addr}/{plen}"


def parse_ra_packet(data: bytes, src: str = "") -> dict[str, list[dict[str, Any]]]:
    """Prefix and route options from one ICMPv6 router advertisement."""
    found: dict[str, list[dict[str, Any]]] = {"rios": [], "pios": []}
    if len(data) < 16 or data[0] != 134:
        return found
    via = str(src or "").split("%", 1)[0]
    offset = 16
    while offset + 2 <= len(data):
        otype = data[offset]
        olen = data[offset + 1] * 8
        if olen < 8 or offset + olen > len(data):
            break
        opt = data[offset : offset + olen]
        if otype == 3 and olen >= 32:
            plen = int(opt[2])
            flags = int(opt[3])
            if 0 < plen <= 128:
                row: dict[str, Any] = {
                    "prefix": ipv6_network_text(opt[16:32], plen),
                    "length": plen,
                    "onlink": bool(flags & 0x80),
                    "auto": bool(flags & 0x40),
                }
                # Remember which router sent the PIO. A Thread hop only publishes
                # prefixes it advertised; a PIO from another router is a black hole.
                if via.lower().startswith("fe80:"):
                    row["via"] = via
                found["pios"].append(row)
        elif otype == 24 and olen >= 8 and via.lower().startswith("fe80:"):
            plen = int(opt[2])
            lifetime = struct.unpack("!I", opt[4:8])[0]
            if lifetime and 0 < plen <= 128:
                nbytes = (plen + 7) // 8
                prefix = ipv6_network_text(opt[8 : 8 + nbytes], plen)
                if prefix.lower().startswith("fd") and not _is_tailscale_ula(prefix):
                    found["rios"].append({"prefix": prefix, "via": via})
        offset += olen
    return found


def icmpv6_rs_packet() -> bytes:
    """Router Solicitation. The kernel fills the ICMPv6 checksum."""
    return struct.pack("!BBHI", 133, 0, 0, 0)


def solicit_routers_once(iface: str, wait_s: float = 2.5) -> dict[str, Any]:
    """Send one RS on iface and collect RAs. Needs a raw ICMPv6 socket."""
    result: dict[str, Any] = {"sent": False, "rios": [], "pios": [], "error": ""}
    if not iface or not re.fullmatch(r"[A-Za-z0-9._:-]+", iface):
        result["error"] = "bad iface"
        return result
    try:
        scope = socket.if_nametoindex(iface)
    except OSError as exc:
        result["error"] = str(exc)
        return result
    try:
        sock = socket.socket(socket.AF_INET6, socket.SOCK_RAW, socket.IPPROTO_ICMPV6)
    except OSError as exc:
        result["error"] = str(exc)
        return result
    try:
        sock.settimeout(0.4)
        try:
            sock.setsockopt(socket.IPPROTO_IPV6, socket.IPV6_MULTICAST_HOPS, 255)
        except OSError:
            pass
        if hasattr(socket, "SO_BINDTODEVICE"):
            try:
                sock.setsockopt(socket.SOL_SOCKET, socket.SO_BINDTODEVICE, iface.encode() + b"\x00")
            except OSError:
                pass
        sock.sendto(icmpv6_rs_packet(), ("ff02::2", 0, 0, scope))
        result["sent"] = True
        deadline = time.time() + max(0.5, wait_s)
        while time.time() < deadline and len(result["rios"]) < 4:
            try:
                data, addr = sock.recvfrom(1500)
            except TimeoutError:
                continue
            except OSError:
                break
            if not data or data[0] != 134:
                continue
            parsed = parse_ra_packet(data, str(addr[0]))
            result["rios"].extend(parsed["rios"])
            result["pios"].extend(parsed["pios"])
    except OSError as exc:
        result["error"] = str(exc)
    finally:
        sock.close()
    return result


def _run_matter_setup_text(*args: str, timeout: float = 20.0) -> str:
    refresh_matter_setup_wrapper()
    for cmd in (
        ["sudo", "-n", "/usr/local/sbin/yarbo-matter-setup", str(ROOT), *args],
        ["sudo", "-n", "/usr/local/sbin/yarbo-matter-setup", *args],
    ):
        try:
            result = subprocess.run(cmd, capture_output=True, text=True, timeout=timeout)
        except (OSError, subprocess.TimeoutExpired) as exc:
            print(f"matter: setup {' '.join(args)}: {exc}", flush=True)
            continue
        out = (result.stdout or "").strip()
        if out:
            return out
    return ""


def solicit_routers(iface: str) -> dict[str, Any]:
    """Ask the LAN for a router advertisement, without requiring the rdisc6 package."""
    global _last_ra_proof
    text = ""
    try:
        text = run_rdisc6_capture(iface, wait_ms=1500) if iface else ""
    except Exception as exc:  # noqa: BLE001
        print(f"matter: rdisc6: {exc}", flush=True)
    rows = parse_rdisc6_rios(text) if text else []
    if rows:
        _last_ra_proof = "rdisc6"
        # rdisc6 only lists routes. Collect PIOs (and their via) from a raw RS so
        # pairing can source from the same router as the Thread hop.
        pios: list[dict[str, Any]] = []
        try:
            local_pios = solicit_routers_once(iface, wait_s=1.2)
            pios = list(local_pios.get("pios") or [])
        except Exception as exc:  # noqa: BLE001
            print(f"matter: pio solicit after rdisc6: {exc}", flush=True)
        return {"sent": True, "rios": rows, "pios": pios, "error": ""}
    local = solicit_routers_once(iface)
    if local.get("rios") or local.get("pios"):
        _last_ra_proof = "ra"
        return local
    if not local.get("sent"):
        err = str(local.get("error") or "")
        if "no interface" in err.lower() or err == "bad iface":
            _last_ra_proof = "no_rs"
            print(f"matter: router solicitation not sent: {err}", flush=True)
            return local
        raw = _run_matter_setup_text("router-solicit", iface)
        payload: dict[str, Any] = {}
        if raw:
            try:
                loaded = json.loads(raw.splitlines()[-1])
            except (json.JSONDecodeError, IndexError):
                loaded = {}
            if isinstance(loaded, dict):
                payload = loaded
        if payload.get("rios") or payload.get("pios"):
            _last_ra_proof = "ra"
            return payload
        if payload.get("sent"):
            _last_ra_proof = "no_ra"
            return payload
        _last_ra_proof = "no_rs"
        if local.get("error"):
            print(f"matter: router solicitation not sent: {local['error']}", flush=True)
        return local
    _last_ra_proof = "no_ra"
    return local


def clear_pair_source() -> None:
    """Remove the v97 source address so it is not reported as the Thread route."""
    for iface in list(_lan_ifaces() or []) + [primary_interface() or ""]:
        if iface:
            _ip_ok(["-6", "addr", "del", f"{PAIR_SRC}/128", "dev", iface])


def addr_in_prefix(iface: str, prefix: str) -> str:
    try:
        net = ipaddress.IPv6Network(prefix, strict=False)
    except (ValueError, ipaddress.AddressValueError):
        return ""
    try:
        shown = subprocess.run(
            ["ip", "-6", "-o", "addr", "show", "dev", iface],
            capture_output=True,
            text=True,
            timeout=3,
        )
    except (OSError, subprocess.TimeoutExpired):
        return ""
    for match in re.finditer(r"\binet6\s+([0-9a-f:]+)", shown.stdout or "", re.I):
        raw = match.group(1).split("/", 1)[0]
        try:
            addr = ipaddress.IPv6Address(raw)
        except ipaddress.AddressValueError:
            continue
        if addr in net and not addr.is_link_local:
            return str(addr)
    return ""


def ensure_pio_source(iface: str, pios: list[dict[str, Any]]) -> str:
    """Use or add an address in a prefix the router said is on-link."""
    for pio in pios:
        if not pio.get("onlink"):
            continue
        prefix = str(pio.get("prefix") or "")
        if not prefix or _is_tailscale_ula(prefix):
            continue
        existing = addr_in_prefix(iface, prefix)
        if existing:
            return existing
        try:
            net = ipaddress.IPv6Network(prefix, strict=False)
        except (ValueError, ipaddress.AddressValueError):
            continue
        host = net.network_address + 0x5050
        if host not in net:
            continue
        if _ip_ok(["-6", "addr", "replace", f"{host}/{net.prefixlen}", "dev", iface, "nodad"]):
            return str(host)
    return ""


def matterc_alt_addrs() -> list[str]:
    """Addresses from _matterc that are not the accessory fd host or its /64."""
    host, prefix, _iface = matterc_fd_target()
    net = None
    if prefix:
        try:
            net = ipaddress.IPv6Network(prefix, strict=False)
        except (ValueError, ipaddress.AddressValueError):
            net = None
    found: list[str] = []
    for hit in _last_matterc_hits:
        for key in ("a", "aaaa"):
            for addr in hit.get(key) or []:
                raw = str(addr).split("%", 1)[0]
                if not raw or raw == host or _is_tailscale_ula(raw):
                    continue
                try:
                    parsed = ipaddress.ip_address(raw)
                except ValueError:
                    continue
                if net is not None and isinstance(parsed, ipaddress.IPv6Address) and parsed in net:
                    continue
                if raw not in found:
                    found.append(raw)
    return found


def install_advertised_routes(iface: str, solicitation: dict[str, Any]) -> str:
    """Install prefixes a router actually advertised. No host route to the mDNS fd address."""
    global _last_ra_proof, _last_routes_installed, _last_rio_prefixes
    rios = list(solicitation.get("rios") or [])
    if not rios or not iface:
        _last_rio_prefixes = []
        return ""
    via_used = ""
    installed: list[str] = []
    _last_rio_prefixes = []
    for row in rios:
        prefix = str(row.get("prefix") or "")
        via = str(row.get("via") or "").split("%", 1)[0]
        if not prefix or not via.lower().startswith("fe80:"):
            continue
        if prefix not in _last_rio_prefixes:
            _last_rio_prefixes.append(prefix)
        # No preferred source. The HomePod prefix (fd10:…) as src made replies
        # look like they belonged on the Thread mesh, so they never came back.
        if add_ipv6_route(prefix, via, iface):
            via_used = via
            installed.append(f"{prefix} via {via}")
    if not via_used:
        return ""
    _last_ra_proof = "ra"
    _last_routes_installed = installed
    return f"ra:{via_used}"


def install_pair_source(iface: str) -> bool:
    """Address the Pi can use as a PASE source. Link-local is not forwarded onto Thread."""
    if not iface:
        return False
    if _ip_ok(["-6", "addr", "replace", f"{PAIR_SRC}/128", "dev", iface, "nodad"]):
        return True
    return _ip_ok(["-6", "addr", "add", f"{PAIR_SRC}/128", "dev", iface, "nodad"])


def install_routable_agent_route(host: str, iface: str) -> str:
    """Send the accessory fd address via the border agent, from a routable source.

    v96 delivered it on-link from the Pi's fe80 (pase=llsrc). A border router does
    not forward a link-local source, and br=self means this accessory is that router.
    """
    via = ""
    for hit in _last_matterc_hits:
        src = str(hit.get("src") or "").split("%", 1)[0]
        if src.lower().startswith("fe80:"):
            via = src
            break
    if not host or not iface or not via:
        print(f"matter: routable route skipped host={host or '-'} via={via or '-'}", flush=True)
        return ""
    if not install_pair_source(iface):
        print("matter: routable source address was not added", flush=True)
        return ""
    if not add_ipv6_route(f"{host}/128", via, iface, PAIR_SRC):
        return ""
    return f"ulasrc:{PAIR_SRC}"


def prefix_source_address(prefix: str) -> str:
    """An address of ours inside prefix, not the network address itself."""
    try:
        net = ipaddress.IPv6Network(prefix, strict=False)
    except (ValueError, ipaddress.AddressValueError):
        return ""
    host = net.network_address + 0x5050
    if host not in net or host == net.network_address:
        return ""
    return str(host)


def release_prefix_source() -> None:
    """Drop the prefix address installed so a pairing reply can stay on the LAN."""
    global _prefix_src
    raw = _prefix_src
    _prefix_src = ""
    if not raw or "%" not in raw:
        return
    addr, iface = raw.split("%", 1)
    if addr and iface:
        _ip_ok(["-6", "addr", "del", f"{addr}/64", "dev", iface])


def iface_mac(iface: str) -> bytes:
    try:
        text = Path(f"/sys/class/net/{iface}/address").read_text().strip()
    except OSError:
        return b""
    parts = text.split(":")
    if len(parts) != 6:
        return b""
    try:
        return bytes(int(part, 16) for part in parts)
    except ValueError:
        return b""


def icmpv6_ra_packet(prefix: str, mac: bytes, router_lifetime: int = 0) -> bytes:
    """Router Advertisement with an on-link prefix and a route back to this host.

    Checksum is left for the kernel. Lifetime 0 keeps hosts from treating the Pi
    as their default router. A copy with a lifetime is sent only to routers.
    """
    try:
        net = ipaddress.IPv6Network(prefix, strict=False)
    except (ValueError, ipaddress.AddressValueError):
        return b""
    if net.prefixlen != 64 or len(mac) != 6:
        return b""
    lifetime = max(0, min(int(router_lifetime), 65535))
    header = struct.pack("!BBHBBHII", 134, 0, 0, 64, 0, lifetime, 0, 0)
    source_link = bytes([1, 1]) + mac
    pio = bytes([3, 4, 64, 0x80]) + struct.pack("!II", 600, 0) + (b"\x00" * 4) + net.network_address.packed
    # RFC 4191 Route Information, high preference. A HomePod publishes this into
    # Thread. An on-link prefix alone stays on the LAN, so the sensor reply is lost.
    rio = bytes([24, 2, 64, 0x08]) + struct.pack("!I", 600) + net.network_address.packed[:8]
    return header + source_link + pio + rio


def advertise_prefix_once(iface: str, prefix: str, hop: str = "") -> dict[str, Any]:
    """Tell the HomePod that prefix routes via this Pi's link-local address.

    v109 sent an on-link prefix to every host and did not name a route. The
    HomePod never published fd58:b000:2::/64 into Thread, so the reply to
    fd58:b000:2::253 did not come back. The source has to be link-local or the
    advertisement is discarded.
    """
    result: dict[str, Any] = {"sent": False, "error": "", "via": ""}
    if not iface or not re.fullmatch(r"[A-Za-z0-9._:-]+", iface):
        result["error"] = "bad iface"
        return result
    mac = iface_mac(iface)
    host_pkt = icmpv6_ra_packet(prefix, mac, 0)
    router_pkt = icmpv6_ra_packet(prefix, mac, 90)
    if not host_pkt or not router_pkt:
        result["error"] = "bad prefix"
        return result
    ll = iface_fe80(iface)
    if not ll:
        result["error"] = "no link-local"
        return result
    try:
        scope = socket.if_nametoindex(iface)
    except OSError as exc:
        result["error"] = str(exc)
        return result
    try:
        sock = socket.socket(socket.AF_INET6, socket.SOCK_RAW, socket.IPPROTO_ICMPV6)
    except OSError as exc:
        result["error"] = str(exc)
        return result
    try:
        for opt in (socket.IPV6_MULTICAST_HOPS, getattr(socket, "IPV6_UNICAST_HOPS", 16)):
            try:
                sock.setsockopt(socket.IPPROTO_IPV6, opt, 255)
            except OSError:
                pass
        if hasattr(socket, "IPV6_CHECKSUM"):
            try:
                sock.setsockopt(socket.IPPROTO_IPV6, socket.IPV6_CHECKSUM, 2)
            except OSError:
                pass
        if hasattr(socket, "SO_BINDTODEVICE"):
            try:
                sock.setsockopt(socket.SOL_SOCKET, socket.SO_BINDTODEVICE, iface.encode() + b"\x00")
            except OSError:
                pass
        try:
            sock.bind((ll, 0, 0, scope))
        except OSError as exc:
            result["error"] = f"bind {exc}"
            return result
        hop_addr = (hop or "").split("%", 1)[0]
        targets: list[tuple[str, bytes]] = [("ff02::1", host_pkt), ("ff02::2", router_pkt)]
        via = "multi"
        if hop_addr.lower().startswith("fe80:"):
            targets.append((hop_addr, router_pkt))
            via = "rio"
        for dest, packet in targets:
            for _ in range(3):
                sock.sendto(packet, (dest, 0, 0, scope))
        result["sent"] = True
        result["via"] = via
    except OSError as exc:
        result["error"] = str(exc)
    finally:
        sock.close()
    return result


def advertise_pair_route(iface: str, prefix: str, hop: str = "") -> str:
    """Advertise prefix as a route the HomePod can publish into Thread.

    Returns rio (unicast to the HomePod), multi (routers only), or fail.
    """
    local = advertise_prefix_once(iface, prefix, hop)
    if local.get("sent"):
        mode = str(local.get("via") or "multi")
        print(f"matter: advertised {prefix} {mode} on {iface}", flush=True)
        return mode
    err = str(local.get("error") or "")
    if "no interface" in err.lower() or err in ("bad iface", "bad prefix"):
        print(f"matter: route advertisement not sent: {err}", flush=True)
        return "fail"
    hop_addr = (hop or "").split("%", 1)[0]
    args = ["prefix-advertise", iface, prefix]
    if hop_addr.lower().startswith("fe80:"):
        args.append(hop_addr)
    raw = _run_matter_setup_text(*args)
    if raw:
        try:
            loaded = json.loads(raw.splitlines()[-1])
        except (json.JSONDecodeError, IndexError):
            loaded = {}
        if isinstance(loaded, dict) and loaded.get("sent"):
            mode = str(loaded.get("via") or ("rio" if hop_addr.lower().startswith("fe80:") else "multi"))
            print(f"matter: advertised {prefix} {mode} on {iface}", flush=True)
            return mode
    print(f"matter: route advertisement not sent: {err or 'no reply'}", flush=True)
    return "fail"


def advertise_prefix(iface: str, prefix: str, hop: str = "") -> bool:
    """Advertise prefix so a pairing reply can come back to this Pi."""
    return advertise_pair_route(iface, prefix, hop) != "fail"


def install_same_prefix_source(host: str, iface: str) -> str:
    """Send PASE to the accessory from an address in its own prefix.

    v99 used that source, but the accessory had no on-link route for the prefix,
    so its reply still followed the default gateway. Advertise the prefix first.
    """
    global _prefix_src, _last_routes_installed
    if not host or not iface:
        return ""
    mac = ""
    for hit in _last_matterc_hits:
        src = str(hit.get("src") or "").split("%", 1)[0]
        if src.lower().startswith("fe80:"):
            mac = eui64_to_mac(src)
            if mac:
                break
    if not mac:
        return ""
    try:
        prefix = ipv6_prefix64(host)
    except OSError:
        return ""
    src_addr = prefix_source_address(prefix)
    if not src_addr or src_addr == host.split("%", 1)[0]:
        return ""
    if not _ip_ok(["-6", "addr", "replace", f"{src_addr}/64", "dev", iface, "nodad"]):
        return ""
    if not _ip_ok(["-6", "neigh", "replace", host, "lladdr", mac, "dev", iface, "nud", "permanent"]):
        _ip_ok(["-6", "addr", "del", f"{src_addr}/64", "dev", iface])
        return ""
    _prefix_src = f"{src_addr}%{iface}"
    _last_routes_installed = [f"{prefix} dev {iface} src {src_addr}"]
    announced = advertise_prefix(iface, prefix)
    print(f"matter: PASE source {src_addr} on {prefix} to {host} mac {mac}", flush=True)
    return f"pfxra:{src_addr}" if announced else f"pfx:{src_addr}"


def accessory_omr_address() -> str:
    """HomePod prefix plus the accessory's interface id.

    mDNS often only carries the mesh-local address (fdef:…). The HomePod does
    not forward that prefix. The same interface id on the prefix the HomePod
    advertised (fd10:…) is the address the border router does forward.
    """
    host, _prefix, _iface = matterc_fd_target()
    if not host:
        return ""
    try:
        mesh = ipaddress.IPv6Address(host.split("%", 1)[0])
    except ValueError:
        return ""
    if mesh.is_link_local or mesh.is_unspecified:
        return ""
    iid = mesh.packed[8:]
    # Only a prefix the router advertised. The Pi's own fd10 address is on the
    # LAN; commissioning that prefix fails immediately and uses up the code.
    prefixes = list(_last_rio_prefixes)
    seen: set[str] = set()
    for raw in prefixes:
        if raw in seen:
            continue
        seen.add(raw)
        try:
            net = ipaddress.IPv6Network(raw, strict=False)
        except (ValueError, ipaddress.AddressValueError):
            continue
        if net.prefixlen != 64 or mesh in net:
            continue
        packed = bytearray(net.network_address.packed)
        packed[8:] = iid
        candidate = ipaddress.IPv6Address(bytes(packed))
        if candidate.is_link_local or candidate.is_unspecified or candidate.is_multicast:
            continue
        return str(candidate)
    return ""


def iface_global_addrs(iface: str) -> list[tuple[str, int]]:
    """Global IPv6 addresses on iface as (address, prefix length)."""
    if not iface:
        return []
    try:
        shown = subprocess.run(
            ["ip", "-6", "-o", "addr", "show", "dev", iface, "scope", "global"],
            capture_output=True,
            text=True,
            timeout=3,
        )
    except (OSError, subprocess.TimeoutExpired):
        return []
    found: list[tuple[str, int]] = []
    for match in re.finditer(r"inet6 ([0-9a-f:]+)/(\d+)", shown.stdout or "", re.I):
        plen = int(match.group(2))
        if 0 < plen <= 128:
            found.append((match.group(1), plen))
    return found


def pairing_source_address(iface: str, avoid_prefixes: list[str]) -> str:
    """LAN address that is not inside a Thread prefix.

    The sensor flashes because the request arrives. If the source is the Pi's
    address in the HomePod prefix, the HomePod treats the reply as Thread
    traffic and it never comes back.
    """
    nets: list[ipaddress.IPv6Network] = []
    for raw in avoid_prefixes:
        try:
            nets.append(ipaddress.IPv6Network(raw, strict=False))
        except (ValueError, ipaddress.AddressValueError):
            continue
    gua = ""
    for addr, _plen in iface_global_addrs(iface):
        if _is_tailscale_ula(addr):
            continue
        try:
            parsed = ipaddress.IPv6Address(addr)
        except ValueError:
            continue
        if not parsed.is_global:
            continue
        if any(parsed in net for net in nets):
            continue
        gua = gua or addr
    return gua


def homepod_ula_prefixes(iface: str) -> list[str]:
    """/64s of ULA addresses on the Pi. The HomePod prefix arrives as SLAAC, not always as a route."""
    found: list[str] = []
    for addr, plen in iface_global_addrs(iface):
        if _is_tailscale_ula(addr) or plen != 64:
            continue
        try:
            parsed = ipaddress.IPv6Address(addr)
            net = ipaddress.IPv6Network(f"{addr}/{plen}", strict=False)
        except (ValueError, ipaddress.AddressValueError):
            continue
        if not parsed.is_private:
            continue
        text = str(net)
        if text == PAIR_LAN_PREFIX:
            continue
        if text not in found:
            found.append(text)
    return found


def pause_onlink_prefix_info(iface: str) -> None:
    """Stop SLAAC from putting the Pi back inside the HomePod prefix mid-pair."""
    global _saved_ra_pinfo
    if not iface or _saved_ra_pinfo:
        return
    key = f"net.ipv6.conf.{iface}.accept_ra_pinfo"
    prev = read_sysctl(key) or "1"
    _saved_ra_pinfo = (iface, prev)
    _sysctl_w(key, "0")


def resume_onlink_prefix_info() -> None:
    global _saved_ra_pinfo
    if not _saved_ra_pinfo:
        return
    iface, prev = _saved_ra_pinfo
    _saved_ra_pinfo = None
    if iface:
        _sysctl_w(f"net.ipv6.conf.{iface}.accept_ra_pinfo", prev or "1")


def hold_thread_prefix_addresses(iface: str, prefixes: list[str]) -> None:
    """Remove the Pi's address in a Thread prefix for the duration of pairing."""
    global _held_rio_addrs
    nets: list[ipaddress.IPv6Network] = []
    for raw in prefixes:
        try:
            nets.append(ipaddress.IPv6Network(raw, strict=False))
        except (ValueError, ipaddress.AddressValueError):
            continue
    if not iface or not nets:
        return
    for addr, plen in iface_global_addrs(iface):
        try:
            parsed = ipaddress.IPv6Address(addr)
        except ValueError:
            continue
        if not any(parsed in net for net in nets):
            continue
        if _ip_ok(["-6", "addr", "del", f"{addr}/{plen}", "dev", iface]):
            _held_rio_addrs.append((addr, str(plen), iface))
            print(f"matter: held {addr} so the pairing reply is not aimed into Thread", flush=True)


def restore_thread_prefix_addresses() -> None:
    """Put back an address held during pairing and allow prefix info again."""
    global _held_rio_addrs
    held = list(_held_rio_addrs)
    _held_rio_addrs = []
    for addr, plen, iface in held:
        _ip_ok(["-6", "addr", "replace", f"{addr}/{plen}", "dev", iface, "nodad"])
    resume_onlink_prefix_info()


def install_pair_lan_address(iface: str, hop: str = "") -> str:
    """Address on a LAN prefix, plus a route the HomePod can publish into Thread."""
    global _last_ra_adv
    if not iface:
        return ""
    if not _ip_ok(["-6", "addr", "replace", f"{PAIR_LAN_ADDR}/64", "dev", iface, "nodad"]):
        return ""
    try:
        _last_ra_adv = advertise_pair_route(iface, PAIR_LAN_PREFIX, hop)
    except Exception as exc:  # noqa: BLE001
        _last_ra_adv = "fail"
        print(f"matter: pair LAN advertisement: {exc}", flush=True)
    if _last_ra_adv != "fail":
        # Thread network data takes a moment to carry the new route to the sensor.
        time.sleep(1.2)
    print(f"matter: pairing source {PAIR_LAN_ADDR} on {iface} adv={_last_ra_adv}", flush=True)
    return PAIR_LAN_ADDR


def remember_router_advertisement(solicitation: dict[str, Any]) -> None:
    """Keep the RIOs and PIOs a router actually sent, before any route rewrite."""
    global _last_rio_rows, _last_pios
    pios: list[dict[str, Any]] = []
    for row in solicitation.get("pios") or []:
        if isinstance(row, dict) and row.get("prefix"):
            pios.append(dict(row))
    rows: list[dict[str, str]] = []
    for row in solicitation.get("rios") or []:
        prefix = str(row.get("prefix") or "")
        via = str(row.get("via") or "").split("%", 1)[0]
        if prefix and via.lower().startswith("fe80:"):
            rows.append({"prefix": prefix, "via": via})
    _last_pios = pios
    _last_rio_rows = rows


def pio_flag_text(pio: dict[str, Any]) -> str:
    flags = ("A" if pio.get("auto") else "") + ("L" if pio.get("onlink") else "")
    return flags or "-"


def format_pio_label(pios: list[dict[str, Any]], accessory_prefix: str) -> str:
    """pio= text. `same` when the only prefix is the one the sensor already uses."""
    shown: list[str] = []
    for pio in pios:
        prefix = str(pio.get("prefix") or "")
        if not prefix or _is_tailscale_ula(prefix):
            continue
        via = str(pio.get("via") or "").split("%", 1)[0]
        label = f"{prefix},{pio_flag_text(pio)}"
        if via.lower().startswith("fe80:"):
            label = f"{label}@{via}"
        shown.append(label)
    if not shown:
        return "none"
    if (
        len(shown) == 1
        and accessory_prefix
        and shown[0].split(",", 1)[0].lower() == accessory_prefix.lower()
    ):
        return "same"
    return ";".join(shown)


def format_rio_label(rows: list[dict[str, str]]) -> str:
    parts = [f"{row['prefix']} via {row['via']}" for row in rows if row.get("prefix") and row.get("via")]
    return ",".join(parts) or "none"


def select_pio_source(iface: str, accessory_prefix: str, hop: str = "") -> str:
    """Address in an autonomous PIO the border router can publish into Thread.

    Prefer a PIO from the same router as the Thread hop when via tags exist.
    Untagged PIOs (or a hop with no matching PIO) keep the previous behaviour so
    already-paired Thread sensors are not broken. fd58 is not substituted.
    """
    autos = [
        pio for pio in _last_pios
        if pio.get("auto") and pio.get("prefix") and not _is_tailscale_ula(str(pio.get("prefix")))
    ]
    if not autos:
        return ""
    hop_l = str(hop or "").split("%", 1)[0].lower()
    tagged = [
        pio for pio in autos
        if str(pio.get("via") or "").split("%", 1)[0].lower().startswith("fe80:")
    ]
    if hop_l.startswith("fe80:") and tagged:
        from_hop = [
            pio for pio in tagged
            if str(pio.get("via") or "").split("%", 1)[0].lower() == hop_l
        ]
        if from_hop:
            autos = from_hop
    others = [
        pio for pio in autos
        if not accessory_prefix or str(pio.get("prefix")).lower() != accessory_prefix.lower()
    ]
    pool = others or autos
    for pio in pool:
        found = addr_in_prefix(iface, str(pio.get("prefix") or ""))
        if found:
            return found
    for pio in pool:
        if not pio.get("onlink"):
            continue
        found = ensure_pio_source(iface, [pio])
        if found:
            return found
    return ""


def drop_invented_pair_address() -> None:
    """Remove fd58 so the kernel cannot source pairing from a prefix Thread does not know."""
    for iface in list(_lan_ifaces() or []) + [primary_interface() or ""]:
        if iface:
            _ip_ok(["-6", "addr", "del", f"{PAIR_LAN_ADDR}/64", "dev", iface])


def install_thread_return_route(iface: str, hop: str, mesh_prefix: str) -> str:
    """Route the accessory prefix via hop, sourced from a PIO address when one exists.

    RIOs for other prefixes stay on the router that advertised them. The HomePod
    publishes infrastructure PIOs into Thread; it does not publish fd58.
    """
    global _last_pair_src, _last_routes_installed, _last_pio_label, _last_ra_adv
    if not iface or not str(hop or "").lower().startswith("fe80:"):
        return ""
    _last_pio_label = format_pio_label(_last_pios, mesh_prefix)
    _last_ra_adv = "none"
    src = select_pio_source(iface, mesh_prefix, hop)
    _last_pair_src = src or "none"
    if not mesh_prefix:
        return src or "none"
    advertised_via = ""
    for row in _last_rio_rows:
        if str(row.get("prefix") or "").lower() == mesh_prefix.lower():
            advertised_via = str(row.get("via") or "").split("%", 1)[0]
            break
    same_hop = bool(advertised_via) and advertised_via.lower() == hop.lower()
    if not same_hop:
        # Only the accessory prefix moves. Other RIOs keep the next hop that advertised them.
        delete_ipv6_prefix(mesh_prefix)
    if add_ipv6_route(mesh_prefix, hop, iface, src, metric=50):
        shown = f"{mesh_prefix} via {hop}" + (f" src {src}" if src else "")
        if shown not in _last_routes_installed:
            _last_routes_installed.append(shown)
        print(
            f"matter: accessory prefix {mesh_prefix} via {hop} src {src or 'pio-none'} pio={_last_pio_label}",
            flush=True,
        )
    elif same_hop:
        print(f"matter: accessory prefix {mesh_prefix} stays via {hop}", flush=True)
    return src or "none"


def matterc_router_via() -> str:
    """Link-local of the border router that sent this accessory's address.

    An EUI-64 fe80 (it contains ff:fe) is the sensor itself. When two routers
    answer, use the one whose reply contained the accessory, and the latest
    such reply. The other router's advertisement (fe80::1007:…) was black-holing
    the Timmerflotte.
    """
    host, _prefix, _iface = matterc_fd_target()
    found = ""
    fallback = ""
    for hit in _last_matterc_hits:
        src = str(hit.get("src") or "").split("%", 1)[0]
        if not src.lower().startswith("fe80:") or "ff:fe" in src.lower():
            continue
        fallback = src
        addrs = [str(a).split("%", 1)[0].lower() for a in (hit.get("aaaa") or [])]
        if host and host.lower() in addrs and not found:
            found = src
    return found or fallback


def _fe80_routers(raws: list[str]) -> list[str]:
    """Link-locals that can be routers. An fe80 with ff:fe is the sensor itself."""
    found: list[str] = []
    seen: set[str] = set()
    for raw in raws:
        src = str(raw or "").split("%", 1)[0]
        low = src.lower()
        if not low.startswith("fe80:") or "ff:fe" in low or low in seen:
            continue
        seen.add(low)
        found.append(src)
    return found


def accessory_matterc_sources() -> list[str]:
    """Link-locals whose _matterc reply contained the accessory address."""
    host, _prefix, _iface = matterc_fd_target()
    found: list[str] = []
    if not host:
        return found
    want = host.lower()
    for hit in _last_matterc_hits:
        src = str(hit.get("src") or "").split("%", 1)[0]
        if not src.lower().startswith("fe80:") or "ff:fe" in src.lower():
            continue
        addrs = [str(a).split("%", 1)[0].lower() for a in (hit.get("aaaa") or [])]
        if want in addrs and src not in found:
            found.append(src)
    return found


def choose_thread_hop(
    rio_vias: list[str],
    meshcop: list[str],
    rios: list[dict[str, Any]] | None = None,
) -> tuple[str, list[str]]:
    """Hop for the accessory prefix, plus every other router that was heard.

    Thread 1.3 sends the off-mesh prefix to the router that advertised it.
    When the only RIO sender is the router that reflected _matterc (fe80::1007:…)
    and another router answered _meshcop or sent a different RA, use that other
    router. A _meshcop answer that is not fe80 is recorded for the toast and is
    not used as a next hop.
    """
    accessory = _fe80_routers(accessory_matterc_sources())
    mesh = _fe80_routers(meshcop)
    rio_fe = _fe80_routers(rio_vias)
    accessory_l = {src.lower() for src in accessory}
    _host, prefix, _iface = matterc_fd_target()
    prefix_via = ""
    for row in rios or []:
        raw_prefix = str(row.get("prefix") or "")
        via = str(row.get("via") or "").split("%", 1)[0]
        if not raw_prefix or not via.lower().startswith("fe80:"):
            continue
        if prefix and raw_prefix.lower() == prefix.lower():
            prefix_via = via
            break
    other: list[str] = []
    for src in mesh + rio_fe:
        if src.lower() in accessory_l or src in other:
            continue
        other.append(src)
    chosen = ""
    rio_is_reflector = bool(rio_fe) and all(src.lower() in accessory_l for src in rio_fe)
    if prefix_via and prefix_via.lower() not in accessory_l:
        chosen = prefix_via
    elif prefix_via and prefix_via.lower() in accessory_l and other:
        chosen = other[0]
    elif rio_is_reflector and other:
        chosen = other[0]
    elif accessory and (not rio_fe or accessory[0].lower() not in {src.lower() for src in rio_fe}):
        chosen = accessory[0]
    elif prefix_via:
        chosen = prefix_via
    elif other:
        chosen = other[0]
    elif accessory:
        chosen = accessory[0]
    elif rio_fe:
        chosen = rio_fe[0]
    elif mesh:
        chosen = mesh[0]
    else:
        chosen = matterc_router_via()
    rest: list[str] = []
    for src in mesh + accessory + rio_fe:
        if not src or not chosen or src.lower() == chosen.lower() or src in rest:
            continue
        rest.append(src)
    return chosen, rest


def accessory_lan_address() -> str:
    """An address on the LAN, the kind the IKEA plug had once the HomePod shared the Pi's subnet.

    IPv4 wins. An fd address outside the mesh-local prefix is the HomePod route.
    The mesh-local fdef: address is not returned: the HomePod does not forward it.
    """
    host, prefix, _iface = matterc_fd_target()
    mesh = None
    if prefix:
        try:
            mesh = ipaddress.IPv6Network(prefix, strict=False)
        except (ValueError, ipaddress.AddressValueError):
            mesh = None
    ipv4 = ""
    ipv6 = ""
    for hit in _last_matterc_hits:
        for addr in hit.get("a") or []:
            raw = str(addr).split("%", 1)[0]
            try:
                parsed = ipaddress.ip_address(raw)
            except ValueError:
                continue
            if not isinstance(parsed, ipaddress.IPv4Address):
                continue
            if parsed.is_loopback or parsed.is_multicast or parsed.is_unspecified or parsed.is_link_local:
                continue
            ipv4 = ipv4 or raw
        for addr in hit.get("aaaa") or []:
            raw = str(addr).split("%", 1)[0]
            if not raw or raw == host or _is_tailscale_ula(raw):
                continue
            try:
                parsed = ipaddress.IPv6Address(raw)
            except ValueError:
                continue
            if parsed.is_link_local or parsed.is_loopback or parsed.is_multicast or parsed.is_unspecified:
                continue
            if mesh is not None and parsed in mesh:
                continue
            ipv6 = ipv6 or raw
    return ipv4 or ipv6


def install_lan_accessory_route(addr: str) -> None:
    """Send one LAN IPv6 address via the HomePod that advertised the accessory. No source address."""
    if ":" not in (addr or ""):
        return
    _host, _prefix, iface = matterc_fd_target()
    hop = matterc_router_via()
    if not iface or not hop.lower().startswith("fe80:"):
        return
    delete_ipv6_prefix(f"{addr}/128")
    if add_ipv6_route(f"{addr}/128", hop, iface, metric=50):
        _last_routes_installed.append(f"{addr}/128 via {hop}")


def try_commission_omr(code: str) -> dict[str, Any] | None:
    """Commission the address on the HomePod's prefix. Never a link-local."""
    global _last_omr
    omr = accessory_omr_address()
    pin = manual_pairing_pin(code)
    if omr:
        _last_omr = omr
    if not omr or not pin:
        return None
    try:
        parsed = ipaddress.IPv6Address(omr)
    except ValueError:
        return None
    if parsed.is_link_local:
        return None
    print(f"matter: commissioning {omr} on the HomePod prefix", flush=True)
    return matter_rpc(
        "commission_on_network",
        {"setup_pin_code": pin, "ip_addr": omr},
        timeout=90.0,
        retries=1,
    )


def rio_covers(prefix: str, rios: list[dict[str, Any]]) -> bool:
    """True when prefix is already inside a router-advertised route."""
    try:
        want = ipaddress.IPv6Network(prefix, strict=False)
    except (ValueError, ipaddress.AddressValueError):
        return False
    for row in rios:
        try:
            net = ipaddress.IPv6Network(str(row.get("prefix") or ""), strict=False)
        except (ValueError, ipaddress.AddressValueError):
            continue
        if want == net or want.subnet_of(net):
            return True
    return False


def install_border_router_route() -> str:
    """Install a prefix a router advertised, or leave the unanswered fd host alone.

    v97 pinned that host via the accessory and sourced from fd58:b000:1::1.
    The toast showed that source address, and PASE message 33 still never came.
    """
    global _last_ra_proof, _last_routes_installed, _last_pair_hop, _last_alt_hops, _last_pio_label
    try:
        clear_pair_source()
        drop_invented_pair_address()
        release_prefix_source()
    except Exception as exc:  # noqa: BLE001
        print(f"matter: clear pair source: {exc}", flush=True)
    try:
        drop_onlink_fd_host_routes()
    except Exception as exc:  # noqa: BLE001
        print(f"matter: drop on-link fd: {exc}", flush=True)
    try:
        drop_static_fd_prefixes()
    except Exception as exc:  # noqa: BLE001
        print(f"matter: drop static fd: {exc}", flush=True)
    host, prefix, iface = matterc_fd_target()
    if host:
        release_local_v6(host)
    if not iface:
        iface = primary_interface() or ""
    solicitation: dict[str, Any] = {"sent": False, "rios": [], "pios": []}
    if iface:
        try:
            solicitation = solicit_routers(iface)
        except Exception as exc:  # noqa: BLE001
            print(f"matter: router solicitation: {exc}", flush=True)
            solicitation = {"sent": False, "rios": [], "pios": []}
    remember_router_advertisement(solicitation)
    _last_pio_label = format_pio_label(_last_pios, prefix)
    if iface:
        advertised = install_advertised_routes(iface, solicitation)
        if advertised:
            via = advertised.split(":", 1)[1]
            rio_vias = [str(row.get("via") or "") for row in (solicitation.get("rios") or [])]
            mesh: list[str] = []
            try:
                mesh = browse_mdns_sources("_meshcop", 1.0)
            except Exception as exc:  # noqa: BLE001
                print(f"matter: meshcop browse: {exc}", flush=True)
            remember_mesh_sources(mesh)
            hop, alts = choose_thread_hop(rio_vias, mesh, solicitation.get("rios") or [])
            if not hop:
                hop = matterc_router_via() or via
            _last_alt_hops = alts
            _last_pair_hop = hop
            if hop.lower().startswith("fe80:"):
                # Keep each RIO on the router that sent it. The accessory prefix
                # follows that router, or the other border agent when the RIO
                # sender is only the mDNS reflector.
                install_thread_return_route(iface, hop, prefix)
            if hop.lower() != via.lower():
                return f"ra:{hop}"
            return advertised
    via = ""
    if iface:
        try:
            via = discover_border_router_via(iface)
        except Exception as exc:  # noqa: BLE001
            print(f"matter: border-router lookup: {exc}", flush=True)
            via = ""
    if via and prefix and iface and install_thread_return_route(iface, via, prefix):
        _last_pair_hop = via
        _last_ra_proof = "br"
        return f"br:{via}"
    alts = matterc_alt_addrs()
    if alts:
        print(f"matter: accessory also advertised {alts[0]}; not routing the fd host", flush=True)
        return f"alt:{alts[0]}"
    if host and iface:
        sourced = install_same_prefix_source(host, iface)
        if sourced:
            return sourced
    if solicitation.get("sent"):
        print("matter: no router advertisement; not pinning the fd host", flush=True)
        return "nora"
    print("matter: router solicitation was not sent; not pinning the fd host", flush=True)
    return "nors"


def browse_matterc_mdns(seconds: float = 2.0) -> list[str]:
    """Query _matterc and keep only DNS responses that actually name it."""
    global _last_matterc_hits
    structured: list[dict[str, Any]] = []
    packet = _matterc_query_packet()
    ifaces = _lan_ifaces() or [""]
    per = max(0.6, seconds / max(1, len(ifaces)))
    for iface in ifaces:
        scope = 0
        if iface:
            try:
                scope = socket.if_nametoindex(iface)
            except OSError:
                scope = 0
        sock = None
        try:
            sock = socket.socket(socket.AF_INET6, socket.SOCK_DGRAM)
            sock.setsockopt(socket.IPPROTO_IPV6, socket.IPV6_MULTICAST_HOPS, 1)
            if scope:
                try:
                    sock.setsockopt(socket.IPPROTO_IPV6, socket.IPV6_MULTICAST_IF, scope)
                except OSError:
                    pass
            sock.settimeout(0.35)
            try:
                sock.bind(("::", 0, 0, scope))
            except OSError:
                sock.bind(("::", 0))
            try:
                sock.sendto(packet, ("ff02::fb", 5353, 0, scope))
            except OSError as exc:
                print(f"matter: mdns send {iface or '?'}: {exc}", flush=True)
                continue
            deadline = time.time() + per
            while time.time() < deadline and len(structured) < 6:
                try:
                    data, addr = sock.recvfrom(2048)
                except TimeoutError:
                    continue
                except OSError:
                    break
                parsed = parse_mdns_message(data)
                if not parsed.get("matterc"):
                    continue
                src = str(addr[0]).split("%", 1)[0]
                nic = iface or primary_interface()
                port = int(parsed.get("port") or 0)
                merged = False
                for hit in structured:
                    if hit.get("src") == src and hit.get("iface") == nic:
                        for item in parsed.get("aaaa") or []:
                            if item not in hit["aaaa"]:
                                hit["aaaa"].append(item)
                        hit.setdefault("a", [])
                        for item in parsed.get("a") or []:
                            if item not in hit["a"]:
                                hit["a"].append(item)
                        if port and not hit.get("port"):
                            hit["port"] = port
                        hit.setdefault("hosts", [])
                        for host in parsed.get("hosts") or []:
                            if host not in hit["hosts"]:
                                hit["hosts"].append(host)
                        merged = True
                        break
                if not merged:
                    structured.append(
                        {
                            "src": src,
                            "iface": nic,
                            "aaaa": list(parsed.get("aaaa") or []),
                            "a": list(parsed.get("a") or []),
                            "port": port,
                            "hosts": list(parsed.get("hosts") or []),
                            "matterc": True,
                        }
                    )
        except OSError as exc:
            print(f"matter: mdns browse {iface or '?'}: {exc}", flush=True)
        finally:
            if sock is not None:
                sock.close()
        if structured:
            break
    if not structured and seconds >= 1.5:
        # avahi text fallback — still require the name _matterc, never raw byte counts.
        for cmd in (
            ["avahi-browse", "-t", "-r", "-p", "_matterc._udp"],
            ["timeout", "2", "avahi-browse", "-t", "-r", "-p", "_matterc._udp"],
        ):
            try:
                r = subprocess.run(cmd, capture_output=True, text=True, timeout=2.5)
            except (OSError, subprocess.TimeoutExpired, FileNotFoundError):
                continue
            aaaas = []
            port = 0
            for line in (r.stdout or "").splitlines():
                if "matterc" not in line.lower():
                    continue
                for m in re.finditer(r"(fe80:[0-9a-f:]+|fd[0-9a-f:]{8,})", line, re.I):
                    aaaas.append(m.group(1).split("%", 1)[0])
                parts = line.split(";")
                if len(parts) >= 9 and parts[8].isdigit():
                    port = int(parts[8])
            if aaaas or "matterc" in (r.stdout or "").lower():
                src = next((a for a in aaaas if a.lower().startswith("fe80:")), "")
                structured.append(
                    {
                        "src": src,
                        "iface": primary_interface(),
                        "aaaa": aaaas,
                        "a": [],
                        "port": port,
                        "matterc": True,
                    }
                )
                break
    _last_matterc_hits = structured
    try:
        resolve_matter_host_addrs()
    except Exception as exc:  # noqa: BLE001
        print(f"matter: host address lookup: {exc}", flush=True)
    if not structured:
        return ["no _matterc replies"]
    return [format_matterc_hit(hit) for hit in structured[:6]]



def discovery_diag() -> dict[str, Any]:
    """Snapshot used in pairing errors so remote Add device failures are actionable."""
    iface = primary_interface()
    shared = shared_matter_container()
    name = shared if shared and matter_port_up() else DOCKER_NAME
    have, state = container_primary_interface_state(name)
    if _last_matterc_hits:
        matterc = [format_matterc_hit(hit) for hit in _last_matterc_hits[:4]]
    else:
        matterc = browse_matterc_mdns(1.2)[:4]
    route = thread_route_hint(iface) or ""
    ts_present = tailscale_iface_present()
    ts_up = tailscale_link_up() if ts_present else False
    ts_routing = tailscale_routing_present() if ts_present else False
    shielded = _tailscale_shield_depth > 0
    if not ts_present:
        shield_state = "n/a"
    elif _tailscale_shield_ok is True or (shielded and verify_tailscale_matter_shield()):
        shield_state = "ok"
    elif shielded or _tailscale_shield_ok is False:
        shield_state = "fail"
    else:
        shield_state = "idle"
    routes_sample = ipv6_route_sample(iface) if not route else []
    netmode = container_network_mode(name)
    ra_proof = _last_ra_proof or ("kernel" if route else "none")
    installed = list(_last_routes_installed)
    fd_prefix = "none"
    via_addr = "none"
    mdns_port = 0
    v4s: list[str] = []
    advertised: list[str] = []
    for hit in _last_matterc_hits:
        src = str(hit.get("src") or "")
        if src.lower().startswith("fe80:"):
            via_addr = src.split("%", 1)[0]
        try:
            hit_port = int(hit.get("port") or 0)
        except (TypeError, ValueError):
            hit_port = 0
        if hit_port and not mdns_port:
            mdns_port = hit_port
        for addr in hit.get("a") or []:
            raw = str(addr).split("%", 1)[0]
            if raw and raw not in v4s:
                v4s.append(raw)
        for addr in hit.get("aaaa") or []:
            raw = str(addr).split("%", 1)[0]
            if raw and raw not in advertised:
                advertised.append(raw)
            if fd_prefix == "none" and raw.lower().startswith("fd") and not _is_tailscale_ula(raw):
                try:
                    fd_prefix = ipv6_prefix64(raw)
                except OSError:
                    pass
    chosen = _last_pair_hop or matterc_router_via()
    if chosen:
        via_addr = chosen
    return {
        "iface": iface,
        "container": name,
        "primary_have": have,
        "primary_state": state,
        "network_mode": netmode or "unknown",
        "accept_ra": read_sysctl(f"net.ipv6.conf.{iface}.accept_ra") if iface else "",
        "rt_info_max_plen": rt_info_max_plen(iface),
        "ipv6_ll": bool(iface and iface_has_ipv6_ll(iface)),
        "forwarding": ipv6_forwarding_on(),
        "thread_route": route,
        "tailscale": ts_present,
        "tailscale_up": ts_up,
        "tailscale_routing": ts_routing,
        "tailscale_shielded": shielded,
        "shield": shield_state,
        "ra_proof": ra_proof,
        "routes_installed": installed,
        "routes_sample": routes_sample,
        "fd": fd_prefix,
        "via": via_addr,
        "v4": v4s[0] if v4s else "none",
        "addrs": advertised[:3],
        "mdns5353": _mdns5353 or "unknown",
        "matterc": matterc,
        "matterc_seen": any(_matterc_line_is_real(str(x)) for x in matterc),
        "agent": AGENT_VERSION,
        "pase_target": _pase_target,
        "br": _last_br_heard or "none",
        "port": mdns_port,
        "omr": _last_omr,
        "pair_src": _last_pair_src or "auto",
        "ra_adv": _last_ra_adv or "none",
        "alt_hops": list(_last_alt_hops),
        "rio": format_rio_label(_last_rio_rows),
        "pio": _last_pio_label or format_pio_label(_last_pios, fd_prefix if fd_prefix != "none" else ""),
        "mesh": ",".join(_last_mesh_sources) or "none",
    }


def _host_iface_addrs(iface: str) -> dict[str, list[str]]:
    """IPv4/IPv6 addresses (+prefix) on one NIC for subnet debugging."""
    out: dict[str, list[str]] = {"ipv4": [], "ipv6": []}
    if not iface:
        return out
    try:
        result = subprocess.run(
            ["ip", "-o", "addr", "show", "dev", iface],
            capture_output=True,
            text=True,
            timeout=4.0,
            check=False,
        )
    except (OSError, subprocess.SubprocessError):
        return out
    for line in (result.stdout or "").splitlines():
        parts = line.split()
        # 2: eth0    inet 192.168.1.10/24 ...
        if len(parts) < 4:
            continue
        kind = parts[2]
        addr = parts[3]
        if kind == "inet" and addr not in out["ipv4"]:
            out["ipv4"].append(addr)
        elif kind == "inet6" and addr not in out["ipv6"]:
            out["ipv6"].append(addr)
    return out


def _collect_ip_like_strings(raw: Any, depth: int = 0) -> list[str]:
    """Pull IPv4/IPv6-looking strings out of a Matter node blob."""
    found: list[str] = []
    if depth > 8:
        return found
    if isinstance(raw, str):
        text = raw.strip()
        if not text or len(text) > 64:
            return found
        try:
            parsed = ipaddress.ip_address(text.split("%", 1)[0])
        except ValueError:
            return found
        if isinstance(parsed, (ipaddress.IPv4Address, ipaddress.IPv6Address)):
            found.append(str(parsed))
        return found
    if isinstance(raw, dict):
        for key in ("addresses", "ip_addresses", "ipAddresses", "address", "ip", "ipv4", "ipv6"):
            if key in raw:
                found.extend(_collect_ip_like_strings(raw.get(key), depth + 1))
        for value in raw.values():
            if isinstance(value, (dict, list, str)):
                found.extend(_collect_ip_like_strings(value, depth + 1))
        return found
    if isinstance(raw, list):
        for item in raw:
            found.extend(_collect_ip_like_strings(item, depth + 1))
    return found


def _subnet_overlap(host_cidrs: list[str], peer_ips: list[str]) -> list[str]:
    hits: list[str] = []
    nets: list[Any] = []
    for cidr in host_cidrs:
        try:
            nets.append(ipaddress.ip_network(cidr, strict=False))
        except ValueError:
            continue
    for raw in peer_ips:
        try:
            addr = ipaddress.ip_address(str(raw).split("%", 1)[0])
        except ValueError:
            continue
        for net in nets:
            if addr in net:
                hits.append(f"{addr} ∈ {net}")
                break
    return hits



def home_matter_node_ids() -> list[int]:
    """Matter node ids referenced by home.json (rooms/names/last_devices) — read only."""
    path = ROOT / "data" / "home.json"
    try:
        store = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError):
        return []
    if not isinstance(store, dict):
        return []
    found: set[int] = set()

    def note(raw: Any) -> None:
        text = str(raw or "").strip()
        if ":" not in text:
            return
        left = text.split(":", 1)[0].strip()
        if left.isdigit():
            nid = int(left)
            if nid > 0:
                found.add(nid)

    for key in ("names", "rooms", "groups"):
        blob = store.get(key)
        if isinstance(blob, dict):
            for device_id in blob.keys():
                note(device_id)
    for row in store.get("last_devices") or []:
        if isinstance(row, dict):
            note(row.get("id"))
            try:
                nid = int(row.get("node_id") or 0)
            except (TypeError, ValueError):
                nid = 0
            if nid > 0:
                found.add(nid)
    return sorted(found)


def hue_matter_diag() -> dict[str, Any]:
    """CLI-style Hue/Matter debug dump for Settings → Updates."""
    lines: list[str] = []
    iface = primary_interface() or ""
    host = _host_iface_addrs(iface)
    runtime = matter_runtime_container()
    port_up = matter_port_up()
    shared = shared_matter_container()
    hue = hue_bridge_summary()
    disc = discovery_diag()
    lines.append(f"matter agent v{AGENT_VERSION}")
    lines.append(f"runtime={runtime} shared={shared or 'no'} port_up={port_up}")
    lines.append(f"listening={_listening} network_mode={disc.get('network_mode') or '?'}")
    lines.append(f"pi iface={iface or '?'} ipv4={','.join(host['ipv4']) or 'none'}")
    # Prefer global/ULA lines; keep fe80 for completeness but mark them.
    v6_show = []
    for addr in host["ipv6"][:8]:
        if addr.lower().startswith("fe80:"):
            v6_show.append(f"{addr} (ll)")
        else:
            v6_show.append(addr)
    lines.append(f"pi ipv6={','.join(v6_show) or 'none'}")
    lines.append(
        f"hue present={hue.get('present')} available={hue.get('available')} "
        f"devices={hue.get('device_count')} unavailable={hue.get('unavailable_count')} "
        f"nodes={hue.get('node_ids')}"
    )
    lines.append(
        f"last_restart ok={hue.get('last_restart_ok')} "
        f"error={hue.get('last_restart_error') or '-'} "
        f"cooldown_s={hue.get('reload_cooldown_s')} "
        f"subscribe_watch_s={hue.get('subscribe_watch_s')}"
    )
    lines.append(format_discovery_diag(disc))

    # Live Matter nodes: focus Hue + a few others for comparison.
    rpc = matter_rpc("get_nodes", timeout=12.0, channel=CMD_CHANNEL, listen=False, retries=1)
    nodes = nodes_from_result(rpc.get("result")) if rpc.get("ok") else []
    if not rpc.get("ok"):
        lines.append(f"get_nodes failed: {rpc.get('error') or 'unknown'}")
    else:
        lines.append(f"get_nodes count={len(nodes)}")
    hue_nodes: list[dict[str, Any]] = []
    other_unavail: list[dict[str, Any]] = []
    avail_sample: list[dict[str, Any]] = []
    for node in nodes:
        if not isinstance(node, dict):
            continue
        try:
            node_id = int(node.get("node_id") or node.get("nodeId") or 0)
        except (TypeError, ValueError):
            node_id = 0
        available = bool(node.get("available", True))
        is_bridge = bool(node.get("is_bridge") or node.get("isBridge") or False)
        attributes = node.get("attributes") if isinstance(node.get("attributes"), dict) else {}
        vendor = attr_str(attributes, 0, BASIC_INFO, ATTR_VENDOR_NAME)
        product = attr_str(attributes, 0, BASIC_INFO, ATTR_PRODUCT_NAME)
        blob = f"{vendor} {product}".lower()
        looks_hue = is_bridge or "hue" in blob or "signify" in blob or "philips" in blob
        ips = []
        for key in ("addresses", "ip_addresses", "ipAddresses"):
            ips.extend(_collect_ip_like_strings(node.get(key)))
        ips.extend(_collect_ip_like_strings(attributes))
        # De-dupe preserving order.
        seen_ip: set[str] = set()
        clean_ips: list[str] = []
        for ip in ips:
            if ip in seen_ip:
                continue
            seen_ip.add(ip)
            clean_ips.append(ip)
        row = {
            "node_id": node_id,
            "available": available,
            "bridge": is_bridge,
            "vendor": vendor,
            "product": product,
            "ips": clean_ips[:8],
            "hue": looks_hue,
        }
        if looks_hue:
            hue_nodes.append(row)
        elif not available and len(other_unavail) < 6:
            other_unavail.append(row)
        elif available and len(avail_sample) < 4:
            avail_sample.append(row)

    def _fmt_node(row: dict[str, Any]) -> str:
        ips = ",".join(row.get("ips") or []) or "no-ip-in-node"
        return (
            f"node {row.get('node_id')} available={row.get('available')} "
            f"bridge={row.get('bridge')} {row.get('vendor') or '?'} / {row.get('product') or '?'} "
            f"ips={ips}"
        )

    if not hue_nodes:
        lines.append("hue nodes: none in get_nodes (Bridge missing from fabric view?)")
    for row in hue_nodes:
        lines.append("hue " + _fmt_node(row))
        overlap = _subnet_overlap(host["ipv4"] + host["ipv6"], list(row.get("ips") or []))
        if overlap:
            lines.append("  subnet_hit " + "; ".join(overlap[:6]))
        elif row.get("ips"):
            lines.append("  subnet_hit none (Hue IPs not on Pi iface subnets)")
        else:
            lines.append("  subnet_hit unknown (no IP published on node yet)")

    for row in other_unavail:
        lines.append("other_unavail " + _fmt_node(row))
    for row in avail_sample:
        lines.append("ok_sample " + _fmt_node(row))

    # Compare mDNS Matter advertisement IPs to Pi subnets.
    mdns_ips = list(disc.get("addrs") or [])
    if disc.get("v4") and disc.get("v4") != "none":
        mdns_ips = [str(disc.get("v4"))] + mdns_ips
    mdns_overlap = _subnet_overlap(host["ipv4"] + host["ipv6"], [str(x) for x in mdns_ips])
    lines.append(
        "mdns_addrs="
        + (",".join(str(x) for x in mdns_ips) or "none")
        + (" hit=" + ";".join(mdns_overlap[:4]) if mdns_overlap else " hit=none")
    )

    bridges = []
    try:
        bridges = list_hue_bridge_nodes()
    except Exception as exc:  # noqa: BLE001
        lines.append(f"hue_bridges list failed: {exc}")
    live_bridges = [row for row in bridges if row.get("available")]
    dead_bridges = [row for row in bridges if not row.get("available")]
    if bridges:
        lines.append(
            "hue_bridges "
            + "; ".join(
                f"node {row.get('node_id')} available={row.get('available')} "
                f"{row.get('product') or '?'}"
                for row in bridges
            )
        )
    home_nodes = home_matter_node_ids()
    if home_nodes:
        lines.append("home_matter_nodes " + ",".join(str(n) for n in home_nodes))
    live_ids = {int(row["node_id"]) for row in live_bridges}
    dead_ids = {int(row["node_id"]) for row in dead_bridges}
    home_on_dead = sorted(n for n in home_nodes if n in dead_ids)
    home_on_live = sorted(n for n in home_nodes if n in live_ids)
    if home_on_dead or home_on_live:
        lines.append(
            "home_hue_target "
            + (f"live={','.join(str(n) for n in home_on_live) or 'none'} ")
            + (f"dead={','.join(str(n) for n in home_on_dead) or 'none'}")
        )

    # Diag is the recovery button users actually press. Dual Bridge + listening=False
    # meant Hue ready never ran after Update — kick it here (background only).
    ready_note = "idle"
    live_id = int(live_bridges[0]["node_id"]) if len(live_bridges) == 1 else 0
    needs_ready = bool(
        live_id > 0
        and (
            dead_bridges
            or not _listening
            or not hue.get("present")
            or home_on_dead
        )
    )
    if needs_ready:
        try:
            kick_listening()
        except Exception as exc:  # noqa: BLE001
            lines.append(f"listen_kick failed: {exc}")
        also = [int(row["node_id"]) for row in dead_bridges]
        also.extend(n for n in home_on_dead if n not in also)
        started = start_background_hue_bridge_ready(
            live_id,
            also_from_nodes=also,
            reason="hue-diag",
        )
        ready_note = "started" if started else "already-running"
        lines.append(
            f"hue_ready={ready_note} live={live_id} "
            f"dead={','.join(str(n) for n in also) or 'none'} "
            "(removing dead Bridge + interviewing in background — wait ~1 min, then tap a light)"
        )
    else:
        lines.append(f"hue_ready={ready_note}")

    if len(live_bridges) >= 1 and len(dead_bridges) >= 1:
        if home_on_dead:
            lines.append(
                "DUAL HUE BRIDGE: Home still references the dead Bridge node. "
                "Light taps redirect to the live node; Hue ready is cleaning the fabric."
            )
        elif home_on_live:
            lines.append(
                "DUAL HUE BRIDGE: Home already targets the live Bridge. "
                "Dead fabric node remains — Hue ready is removing it and restoring the CHIP session."
            )
        else:
            lines.append(
                "DUAL HUE BRIDGE: live and dead Bridge nodes both present. "
                "Hue ready is cleaning the dead node and interviewing the live one."
            )

    hint = ""
    if ready_note in ("started", "already-running"):
        hint = (
            f"Hue ready {ready_note} for live Bridge node {live_id}. "
            "Wait about one minute (listening should become True, dead Bridge gone), "
            "then tap one light. Do not pair again."
        )
    elif len(live_bridges) == 1 and dead_bridges:
        hint = (
            f"Two Hue Bridge Matter nodes: live={live_bridges[0].get('node_id')} "
            f"dead={','.join(str(r.get('node_id')) for r in dead_bridges)}. "
            "Run Hue Matter diag again to start cleanup, or tap a light once."
        )
    elif hue.get("present") and not hue.get("available"):
        if not port_up:
            hint = "Matter port is down — Restart panel, then Run Hue Matter diag again."
        elif not disc.get("matterc_seen") and not (disc.get("thread_route") or "").strip():
            hint = (
                "No Matter mDNS / Thread route seen from the Pi — check LAN/Thread "
                "(HomePod/Apple TV as border router) and that the Hue Bridge is on the same LAN."
            )
        elif any(not (row.get("ips") or []) for row in hue_nodes) or not hue_nodes:
            hint = (
                "Hue Bridge is in fabric but CHIP has no live IP/subscription yet. "
                "Tap Look for devices once, leave Home open ~8 minutes. "
                "If still Unavailable, Restart panel then power-cycle the Bridge again."
            )
        else:
            hint = (
                "Hue has addresses but still unavailable — Matter session is stuck. "
                "Restart panel, tap Look for devices once, wait for subscribe. Do not re-pair."
            )
    elif not hue.get("present"):
        hint = (
            "No Hue Bridge lights in the live list yet (listening was off). "
            "If hue_ready just started, wait ~1 min and Run Hue Matter diag again."
        )
    else:
        hint = "Hue Bridge reports available."
    lines.append("hint: " + hint)

    text = "\n".join(lines)
    return {
        "ok": True,
        "text": text,
        "agent": AGENT_VERSION,
        "runtime": runtime,
        "iface": iface,
        "host": host,
        "hue_bridge": hue,
        "discovery": disc,
        "hue_nodes": hue_nodes,
        "bridges": bridges,
        "can_adopt": bool(len(live_bridges) == 1 and dead_bridges),
        "hint": hint,
        "version": AGENT_VERSION,
    }


def format_discovery_diag(diag: dict[str, Any] | None = None) -> str:
    row = diag or discovery_diag()
    route = str(row.get("thread_route") or "").strip() or "none"
    if not row.get("tailscale"):
        ts = "no"
    elif row.get("shield") == "ok" or row.get("tailscale_shielded"):
        ts = "shielded"
    elif row.get("tailscale_up") or row.get("tailscale_routing"):
        ts = "up"
    else:
        ts = "yes"
    mc = "yes" if row.get("matterc_seen") else "no"
    return (
        f"[diag v{row.get('agent')} matterc={mc} fd={row.get('fd') or 'none'} "
        f"via={row.get('via') or 'none'} ra={row.get('ra_proof') or 'none'} "
        f"v4={row.get('v4') or 'none'} addrs={','.join(row.get('addrs') or []) or 'none'} "
        f"mdns5353={row.get('mdns5353') or 'unknown'} net={row.get('network_mode') or '?'} "
        f"thread_route={route} iface={row.get('iface')} br={row.get('br') or 'none'} "
        f"pase={row.get('pase_target') or 'mdns'} "
        f"src={row.get('pair_src') or 'auto'} "
        f"adv={row.get('ra_adv') or 'none'} "
        f"alt={','.join(row.get('alt_hops') or []) or 'none'} "
        f"rio={row.get('rio') or 'none'} "
        f"pio={row.get('pio') or 'none'} "
        f"mesh={row.get('mesh') or 'none'} "
        f"port={row.get('port') or 0} ts={ts} shield={row.get('shield') or 'n/a'}"
        + (f" omr={row.get('omr')}" if row.get("omr") else "")
        + "]"
    )


def matter_container_args() -> list[str]:
    iface = primary_interface()
    return [
        "run",
        "-d",
        "--name",
        DOCKER_NAME,
        "--restart",
        "unless-stopped",
        "--security-opt",
        "apparmor=unconfined",
        "--network",
        "host",
        "-v",
        f"{STORAGE}:/data",
        DOCKER_IMAGE,
        "--storage-path",
        "/data",
        "--paa-root-cert-dir",
        "/data/credentials",
        "--primary-interface",
        iface,
    ]


def container_command_tokens(name: str | None = None) -> list[str]:
    """Args / Cmd / Entrypoint tokens for a Matter container (CHIP flags live in Args)."""
    target = name or DOCKER_NAME
    tokens: list[str] = []
    for fmt in ("{{json .Args}}", "{{json .Config.Cmd}}", "{{json .Config.Entrypoint}}"):
        inspect = run_docker(["inspect", "-f", fmt, target])
        if inspect.returncode != 0:
            continue
        raw = (inspect.stdout or "").strip()
        if not raw or raw == "null":
            continue
        try:
            parsed = json.loads(raw)
        except json.JSONDecodeError:
            continue
        if isinstance(parsed, list):
            tokens.extend(str(part) for part in parsed)
        elif isinstance(parsed, str) and parsed:
            tokens.append(parsed)
    return tokens


def container_primary_interface_state(name: str | None = None) -> tuple[str | None, str]:
    """Return (iface_or_None, 'ok'|'missing'|'unknown').

    unknown = Docker inspect returned no usable Args/Cmd (do not tear down).
    missing = Args parsed but --primary-interface was never set (recreate).
    """
    tokens = container_command_tokens(name)
    if not tokens:
        return None, "unknown"
    for i, part in enumerate(tokens):
        if part == "--primary-interface" and i + 1 < len(tokens):
            val = str(tokens[i + 1]).strip()
            if not val:
                return None, "missing"
            return val, "ok"
    return None, "missing"


def container_primary_interface(name: str | None = None) -> str | None:
    """`--primary-interface` currently baked into the Matter container, if any."""
    have, _state = container_primary_interface_state(name)
    return have


def _container_bind_args(name: str) -> list[str]:
    """Rebuild -v args from an existing container's mounts."""
    inspect = run_docker(["inspect", "-f", "{{json .Mounts}}", name], timeout=8.0)
    if inspect.returncode != 0:
        return []
    try:
        mounts = json.loads((inspect.stdout or "").strip() or "[]")
    except json.JSONDecodeError:
        return []
    out: list[str] = []
    if not isinstance(mounts, list):
        return out
    for row in mounts:
        if not isinstance(row, dict):
            continue
        src = str(row.get("Source") or "").strip()
        dst = str(row.get("Destination") or "").strip()
        if not src or not dst:
            continue
        mode = "ro" if row.get("RW") is False else "rw"
        out.extend(["-v", f"{src}:{dst}:{mode}"])
    return out


def recreate_shared_matter_container(want: str) -> bool:
    """Recreate Home Assistant matter-server with --primary-interface (keep mounts)."""
    shared = shared_matter_container()
    if not shared:
        return False
    image_i = run_docker(["inspect", "-f", "{{.Config.Image}}", shared], timeout=8.0)
    image = (image_i.stdout or "").strip() if image_i.returncode == 0 else ""
    if not image:
        image = DOCKER_IMAGE
    binds = _container_bind_args(shared)
    if not binds:
        # Fall back to common HA / yarbo data mounts.
        binds = ["-v", f"{STORAGE}:/data"]
    print(
        f"matter: recreating shared {shared} with --primary-interface {want}",
        flush=True,
    )
    reset_ws()
    ensure_ipv6_default_route()
    run_docker(["stop", shared], timeout=25.0)
    run_docker(["rm", shared], timeout=15.0)
    args = [
        "run",
        "-d",
        "--name",
        shared,
        "--restart",
        "unless-stopped",
        "--security-opt",
        "apparmor=unconfined",
        "--network",
        "host",
        *binds,
        image,
        "--storage-path",
        "/data",
        "--paa-root-cert-dir",
        "/data/credentials",
        "--primary-interface",
        want,
    ]
    created = run_docker(args, timeout=60.0)
    if created.returncode != 0:
        print(f"matter: shared recreate failed: {(created.stderr or created.stdout or '')[:240]}", flush=True)
        return False
    wait_matter_port(35.0)
    return matter_port_up()


def ensure_matter_primary_interface(*, force: bool = False) -> None:
    """Recreate Matter when CHIP is on the wrong NIC or missing --primary-interface.

    Leave a healthy listening server alone only when Docker inspect cannot read
    Args at all — not when the flag is known to be absent.
    """
    want = primary_interface()
    try:
        ensure_matter_host_network()
    except Exception as exc:  # noqa: BLE001
        print(f"matter: host-network ensure: {exc}", flush=True)
    shared = shared_matter_container()
    if shared and matter_port_up():
        # HA matter-server owns 5580 — still fix its --primary-interface for discovery.
        have, state = container_primary_interface_state(shared)
        mode = container_network_mode(shared)
        if have == want and state == "ok" and mode in ("", "host") and not force:
            return
        if state == "unknown" and not force:
            print(
                f"matter: shared primary-interface unknown (want {want}); leaving alone",
                flush=True,
            )
            return
        if state == "missing" or force or (have is not None and have != want):
            if recreate_shared_matter_container(want):
                return
            print("matter: shared recreate failed; falling through to yarbo container", flush=True)
        elif have == want and state == "ok":
            return
        else:
            return

    have, state = container_primary_interface_state(DOCKER_NAME)
    inspect = run_docker(["inspect", "-f", "{{.State.Running}}", DOCKER_NAME])
    exists = inspect.returncode == 0
    running = exists and (inspect.stdout or "").strip().lower() == "true"
    listening = matter_port_up()
    if have == want and state == "ok" and running and listening:
        return
    if have == want and state == "ok" and exists:
        if not running:
            run_docker(["start", DOCKER_NAME])
        wait_matter_port(20.0)
        return
    # Running + listening, but inspect returned no tokens: leave it alone during pair.
    if state == "unknown" and listening and not force:
        print(
            f"matter: primary-interface unknown (want {want}); leaving healthy server alone",
            flush=True,
        )
        return
    if state == "missing":
        print(
            f"matter: primary-interface missing (want {want}); recreate for mDNS discovery",
            flush=True,
        )
        recreate_matter_container()
        return
    if have is not None and have != want:
        print(
            f"matter: primary-interface {have!r} -> {want!r} (recreate container)",
            flush=True,
        )
        recreate_matter_container()
        return
    if force or (not listening and not running):
        print(
            f"matter: primary-interface recreate (have={have!r} want={want!r} "
            f"state={state} running={running} listening={listening})",
            flush=True,
        )
        recreate_matter_container()


def recreate_matter_container() -> None:
    if shared_matter_container() and matter_port_up():
        want = primary_interface()
        if recreate_shared_matter_container(want):
            return
    reset_ws()
    ensure_ipv6_default_route()
    run_docker(["stop", DOCKER_NAME])
    run_docker(["rm", DOCKER_NAME])
    run_docker(matter_container_args())
    wait_matter_port(30.0)


def discovery_preflight_error() -> str | None:
    """Catch obvious LAN/IPv6 problems before a long commission timeout."""
    iface = primary_interface()
    if not iface_is_usable(iface):
        return (
            f"Matter cannot use network interface {iface!r}. "
            "Connect the Pi to the same LAN as your HomePod/Apple TV, then try Add device again."
        )
    ensure_ipv6_default_route()
    try:
        ensure_matter_host_network()
    except Exception as exc:  # noqa: BLE001
        print(f"matter: host-network preflight: {exc}", flush=True)
    if not iface_has_ipv6_ll(iface):
        return (
            f"No IPv6 link-local address on {iface} (Matter needs IPv6 for discovery). "
            "Enable IPv6 on the Pi LAN, keep a HomePod/Apple TV online, then Turn On Pairing Mode "
            "again and Add device with a fresh code."
        )
    # Soft wait for Thread RIO routes from the Apple border router (non-fatal if absent —
    # Wi‑Fi Matter devices do not need them). Shield path already waited ~20s when Tailscale
    # is present; keep a shorter nudge here for Wi‑Fi-only / no-Tailscale installs.
    wait_s = 4.0 if _tailscale_shield_depth > 0 else 12.0
    if thread_route_hint() is None:
        wait_for_thread_route(wait_s)
    if thread_route_hint() is None:
        print(
            "matter: no Thread-like IPv6 route yet (Apple BR RIO may still arrive); continuing",
            flush=True,
        )
    return None


def recover_docker_storage() -> str:
    global _recovered_storage
    if _recovered_storage:
        return ""
    _recovered_storage = True
    inspect = run_docker(["inspect", "-f", "{{.Id}}", DOCKER_NAME])
    note = ""
    restored = restore_chip_backups()
    ensure_storage_readable()
    if inspect.returncode != 0:
        return "chip.json restored from backup" if restored else ""
    host_files = [p for p in storage_json_files() if p.stat().st_size > 32]
    if not host_files:
        copy_container_storage()
        restore_chip_backups()
        host_files = [p for p in storage_json_files() if p.stat().st_size > 32]
        if host_files:
            note = "Copied Matter storage out of Docker"
    mount = docker_data_mount()
    mount_ok = False
    if mount:
        try:
            mount_ok = Path(mount).resolve() == STORAGE.resolve()
        except OSError:
            mount_ok = False
    if restored or not mount_ok:
        recreate_matter_container()
        if not note:
            note = "Remounted Matter storage so the Hue fabric loads"
    return note


def start_background_recover() -> None:
    global _recover_thread_started, _recover_last_at
    now = time.time()
    with _recover_lock:
        if _recover_thread_started and not _recover_done.is_set():
            return
        if _recover_thread_started and (now - _recover_last_at) < 60.0:
            return
        _recover_thread_started = True
        _recover_last_at = now
        _recover_done.clear()
    threading.Thread(target=_background_recover, daemon=True).start()


def _background_recover() -> None:
    try:
        note = recover_docker_storage()
        if note:
            print(f"matter recover: {note}", flush=True)
        restored = persist_node_stubs_and_reload()
        if restored:
            print(f"matter recover: node stubs {restored}", flush=True)
            if not wait_any_node_available(restored, 35.0):
                interview_node_ids(restored)
                wait_any_node_available(restored, 20.0)
        rpc = matter_rpc("get_nodes", timeout=20.0, channel=CMD_CHANNEL)
        nodes = nodes_from_result(rpc.get("result")) if rpc.get("ok") else []
        if nodes and not flatten_nodes(nodes):
            ids: list[int] = []
            for node in nodes:
                try:
                    node_id = int(node.get("node_id") or node.get("nodeId") or 0)
                except (TypeError, ValueError):
                    node_id = 0
                if node_id > 0:
                    ids.append(node_id)
            interview_node_ids(ids)
    except Exception as exc:  # noqa: BLE001
        print(f"matter recover failed: {exc}", flush=True)
    finally:
        _recover_done.set()


def looks_like_leftover_hue_endpoint(
    name: str,
    product: str = "",
    source: str = "",
    endpoint: int = 0,
) -> bool:
    """Hue Bridge dummy endpoints are named like 'BSB003 96' (model + endpoint, no bulb label)."""
    if endpoint <= 0:
        return False
    label = (name or "").strip()
    if not label:
        return False
    if re.fullmatch(rf"[A-Z]{{2,}}[A-Z0-9]*[0-9][A-Z0-9]*\s+{endpoint}", label, re.I):
        return True
    suffix = f" {endpoint}"
    for base in (product or "", source or ""):
        base = base.strip()
        if not base or label.lower() != f"{base}{suffix}".lower():
            continue
        low = base.lower()
        if "bridge" in low or re.fullmatch(r"[a-z]{2,}[a-z0-9]*[0-9][a-z0-9]*", low):
            return True
    return False


def label_is_matter_bridge_shell(label: str) -> bool:
    """Homebridge / HA Matter host names — not accessories like 'Homebridge Lamp'.

    Any suffix that is not a clear accessory word (Lamp, Light, Plug, …) counts as
    the bridge host — including ids, versions, hyphens, and truncated labels.
    """
    low = re.sub(r"\s+", " ", (label or "").strip().lower())
    low = low.replace("…", " ").replace("...", " ").replace("·", " ").replace("•", " ")
    low = re.sub(r"\s+", " ", low).strip()
    if not low:
        return False
    m = re.match(
        r"^(homebridge|home\s*bridge|home\s*assistan(?:t)?|homeassistant|ha\s*bridge|matter\s*bridge)\b(.*)$",
        low,
    )
    if not m:
        return False
    rest = (m.group(2) or "").strip()
    if rest.startswith("server"):
        rest = rest[len("server") :].strip()
    if not rest:
        return True
    if re.search(
        r"\b(lamp|lamps|light|lights|bulb|bulbs|plug|plugs|outlet|outlets|switch|switches|"
        r"dimmer|dimmers|sensor|sensors|motion|contact|heater|heaters|fan|fans|lock|locks|"
        r"valve|cover|blind|blinds|curtain|speaker|camera|doorbell)\b",
        rest,
    ):
        return False
    return True


def looks_like_matter_bridge_shell(row: dict[str, Any]) -> bool:
    name = str(row.get("name") or "").strip()
    default_name = str(row.get("default_name") or "").strip()
    source = str(row.get("source") or "").strip()
    product = str(row.get("product") or "").strip()
    # Display / Matter default exactly Homebridge/HA → hide the host tile.
    for label in (name, default_name):
        if label and label_is_matter_bridge_shell(label):
            return True
    if not name and not default_name:
        return label_is_matter_bridge_shell(source) or label_is_matter_bridge_shell(product)
    return False


def looks_like_uninterviewed_stub(devices: list[dict[str, Any]]) -> bool:
    if not devices:
        return False
    for row in devices:
        if not isinstance(row, dict):
            return False
        name = str(row.get("name") or "")
        vendor = str(row.get("vendor") or "").strip()
        product = str(row.get("product") or "").strip()
        if not name.startswith("Matter node ") or vendor or product:
            return False
    return True


def _node_id_of_row(row: dict[str, Any]) -> int:
    try:
        nid = int(row.get("node_id") or 0)
    except (TypeError, ValueError):
        nid = 0
    if nid > 0:
        return nid
    device_id = str(row.get("id") or "")
    if ":" in device_id:
        try:
            return int(device_id.split(":", 1)[0])
        except ValueError:
            return 0
    return 0


def _count_rows_by_node(rows: list[dict[str, Any]]) -> dict[int, int]:
    counts: dict[int, int] = {}
    for row in rows:
        nid = _node_id_of_row(row)
        if nid > 0:
            counts[nid] = counts.get(nid, 0) + 1
    return counts


def remember_live_devices(devices: list[dict[str, Any]]) -> None:
    """Replace the live list, but keep endpoints a thin Hue get_nodes omitted.

    A busy Bridge often returns nodes without every child's On/Off yet. Flatten
    then drops those endpoints; replacing _live_devices with that snapshot made
    the Home count jump around (e.g. ~200 → ~150) while watching. Keep previous
    rows for a node when the new snapshot is thinner for that same node.
    """
    global _live_devices
    if not devices or looks_like_uninterviewed_stub(devices):
        return
    now = time.time()
    with _live_lock:
        previous = {
            str(row.get("id") or ""): row
            for row in _live_devices
            if isinstance(row, dict) and str(row.get("id") or "")
        }
        prev_rows = [row for row in previous.values()]
        prev_by_node = _count_rows_by_node(prev_rows)
        incoming_rows = [row for row in devices if isinstance(row, dict)]
        inc_by_node = _count_rows_by_node(incoming_rows)
        incoming_nodes = set(inc_by_node)
        merged: list[dict[str, Any]] = []
        seen_ids: set[str] = set()
        for row in incoming_rows:
            item = dict(row)
            device_id = str(item.get("id") or "")
            if not device_id or device_id in seen_ids:
                continue
            prev = previous.get(device_id)
            item = stabilize_motion(prev, _prefer_richer_row(prev, item))
            # Availability comes from the Matter server node list. Never keep a
            # stale available=false because a thinner recovery snapshot scored lower.
            if "available" in row:
                item["available"] = bool(row.get("available"))
            patched_at = float((prev or {}).get("_patched_at") or 0)
            if prev is not None and patched_at > 0 and (now - patched_at) < STICKY_HOLD:
                keys = prev.get("_sticky_keys") or STICKY_STATE_KEYS
                for key in keys:
                    name = str(key)
                    if name.startswith("_"):
                        continue
                    if name in prev:
                        item[name] = prev[name]
                item["_patched_at"] = patched_at
                item["_sticky_keys"] = [str(key) for key in keys if not str(key).startswith("_")]
            if prev is not None and prev.get("_meter_at"):
                # Keep a live attribute meter over a node-list snapshot. Once the
                # stamp ages past MOTOR_MODE_STICKY_S, prefer a *lower* snapshot
                # reading so queued Off can see the load drop (IKEA plugs often
                # only refresh watts on the node list, not a push).
                # Use the original row watts — _prefer_richer_row may have kept the
                # sticky high reading (and its _meter_at) on a sparse snapshot.
                age = now - float(prev.get("_meter_at") or 0)
                prev_w = prev.get("power_w")
                snap_w = row.get("power_w")
                prefer_snapshot = (
                    age >= MOTOR_MODE_STICKY_S
                    and snap_w is not None
                    and prev_w is not None
                    and float(snap_w) < float(prev_w)
                )
                if prefer_snapshot:
                    item["power_w"] = float(snap_w)
                    if row.get("voltage_v") is not None:
                        item["voltage_v"] = row.get("voltage_v")
                    if row.get("current_a") is not None:
                        item["current_a"] = row.get("current_a")
                    if row.get("meter_endpoint") is not None:
                        item["meter_endpoint"] = row.get("meter_endpoint")
                    item["_meter_at"] = now
                    maybe_motor_pending_off(
                        device_id,
                        item.get("power_w"),
                        item.get("current_a"),
                        item.get("voltage_v"),
                    )
                else:
                    for key in ("power_w", "voltage_v", "current_a", "meter_endpoint", "_meter_at"):
                        if key in prev and prev.get(key) is not None:
                            item[key] = prev[key]
                    # Node-list / RMS current can update while ActivePower sticks high.
                    snap_a = row.get("current_a")
                    if snap_a is not None:
                        try:
                            if abs(float(snap_a)) < 0.05:
                                item["current_a"] = float(snap_a)
                                if row.get("voltage_v") is not None:
                                    item["voltage_v"] = row.get("voltage_v")
                                effective = effective_motor_watts(
                                    item.get("power_w"),
                                    item.get("current_a"),
                                    item.get("voltage_v"),
                                )
                                if effective is not None:
                                    item["power_w"] = effective
                                    item["_meter_at"] = now
                                    maybe_motor_pending_off(
                                        device_id,
                                        item.get("power_w"),
                                        item.get("current_a"),
                                        item.get("voltage_v"),
                                    )
                        except (TypeError, ValueError):
                            pass
            if prev is not None and prev.get("_no_humidity") and item.get("humidity") is None:
                item["_no_humidity"] = True
            # A node list often still says On after Apple Home has turned the plug off.
            if (
                prev is not None
                and prev.get("_on_at")
                and str(prev.get("kind") or item.get("kind") or "") == "plug"
                and "on" in prev
            ):
                item["on"] = prev["on"]
                item["_on_at"] = prev["_on_at"]
            merged.append(item)
            seen_ids.add(device_id)
        # Keep endpoints a thin get_nodes omitted for a node that is still present.
        for device_id, prev in previous.items():
            if device_id in seen_ids:
                continue
            nid = _node_id_of_row(prev)
            if nid <= 0 or nid not in incoming_nodes:
                continue
            prev_n = prev_by_node.get(nid, 0)
            inc_n = inc_by_node.get(nid, 0)
            if prev_n <= 0 or inc_n >= prev_n:
                continue
            # Incomplete interview: keep the richer previous child list.
            if inc_n < max(1, int(prev_n * 0.85)):
                kept = dict(prev)
                merged.append(kept)
                seen_ids.add(device_id)
        if merged:
            merged = merge_split_climate_sensors(merged)
            _live_devices = merged
            index_climate_aliases(merged)


def current_live_devices() -> list[dict[str, Any]]:
    with _live_lock:
        return [dict(row) for row in _live_devices]


def node_id_from_any(raw: Any) -> int:
    if isinstance(raw, bool):
        return 0
    if isinstance(raw, int):
        return raw if raw > 0 else 0
    if isinstance(raw, dict):
        for key in ("node_id", "nodeId"):
            try:
                nid = int(raw.get(key) or 0)
            except (TypeError, ValueError):
                nid = 0
            if nid > 0:
                return nid
        for node in nodes_from_result(raw):
            if node is raw:
                continue
            nid = node_id_from_any(node)
            if nid > 0:
                return nid
    if isinstance(raw, list):
        for item in raw:
            nid = node_id_from_any(item)
            if nid > 0:
                return nid
    return 0


def merge_live_devices(extra: list[dict[str, Any]]) -> list[dict[str, Any]]:
    by_id: dict[str, dict[str, Any]] = {}
    for row in current_live_devices() + extra:
        if not isinstance(row, dict):
            continue
        did = str(row.get("id") or "")
        if did:
            by_id[did] = _prefer_richer_row(by_id.get(did), row)
    merged = list(by_id.values())
    if merged:
        remember_live_devices(merged)
    return current_live_devices()


def normalize_pairing_code(raw: str) -> str:
    """Accept 11-digit / XXXX-XXX-XXXX / MT:… codes from Apple Home or the device."""
    code = str(raw or "").strip()
    if not code:
        return ""
    if code.upper().startswith("MT:"):
        return "MT:" + code[3:].strip()
    digits = re.sub(r"[\s\-–—_.]", "", code)
    if digits.isdigit():
        return digits
    # Labeled paste ("Setup code 2462-204-0808") → pull 11 or 21 digits.
    only = re.sub(r"\D", "", code)
    if len(only) in (11, 21):
        return only
    return code


def verhoeff_ok(digits: str) -> bool:
    """True when digits (including trailing Verhoeff check digit) are valid."""
    if not digits or not digits.isdigit():
        return False
    # Dihedral D table + permutation P (Matter / CHIP Manual Pairing Code).
    d_table = (
        (0, 1, 2, 3, 4, 5, 6, 7, 8, 9),
        (1, 2, 3, 4, 0, 6, 7, 8, 9, 5),
        (2, 3, 4, 0, 1, 7, 8, 9, 5, 6),
        (3, 4, 0, 1, 2, 8, 9, 5, 6, 7),
        (4, 0, 1, 2, 3, 9, 5, 6, 7, 8),
        (5, 9, 8, 7, 6, 0, 4, 3, 2, 1),
        (6, 5, 9, 8, 7, 1, 0, 4, 3, 2),
        (7, 6, 5, 9, 8, 2, 1, 0, 4, 3),
        (8, 7, 6, 5, 9, 3, 2, 1, 0, 4),
        (9, 8, 7, 6, 5, 4, 3, 2, 1, 0),
    )
    p_table = (
        (0, 1, 2, 3, 4, 5, 6, 7, 8, 9),
        (1, 5, 7, 6, 2, 8, 3, 0, 9, 4),
        (5, 8, 0, 3, 7, 9, 6, 1, 4, 2),
        (8, 9, 1, 6, 0, 4, 3, 5, 2, 7),
        (9, 4, 5, 3, 1, 2, 6, 8, 7, 0),
        (4, 2, 8, 6, 5, 7, 3, 9, 0, 1),
        (2, 7, 9, 3, 8, 0, 6, 4, 1, 5),
        (7, 0, 4, 6, 9, 1, 3, 2, 5, 8),
    )
    c = 0
    for i, ch in enumerate(reversed(digits)):
        c = d_table[c][p_table[i % 8][int(ch)]]
    return c == 0


def pairing_code_problem(code: str) -> str | None:
    """Human-readable reason the pairing code cannot be used, or None if ok."""
    code = str(code or "").strip()
    if not code:
        return "Pairing code is required"
    if code.upper().startswith("MT:"):
        return None if len(code) > 4 else "Incomplete MT: QR text"
    if code.isdigit() and len(code) not in (11, 21):
        return (
            f"That code has {len(code)} digits; Matter needs the full 11-digit Apple Home code "
            "(XXXX-XXX-XXXX from Turn On Pairing Mode) or a 21-digit / MT:… QR code — not a partial PIN."
        )
    if code.isdigit() and len(code) in (11, 21):
        if int(code[0]) >= 8:
            return "That pairing code version is not supported. Copy a fresh code from Apple Home Turn On Pairing Mode."
        # Bit 2 of the first digit must match 11 vs 21 length (VID/PID present).
        wants_long = bool(int(code[0]) & 0x04)
        if wants_long != (len(code) == 21):
            return (
                "That pairing code length does not match its type bit. "
                "Paste the full code from Apple Home Turn On Pairing Mode."
            )
        if not verhoeff_ok(code):
            return (
                "That pairing code fails the Matter checksum (typo or incomplete). "
                "In Apple Home open the accessory → Turn On Pairing Mode and copy the code again."
            )
    return None


def manual_pairing_pin(code: str) -> int | None:
    """Setup PIN from an 11- or 21-digit manual pairing code, or None."""
    digits = normalize_pairing_code(code)
    if not digits.isdigit() or len(digits) not in (11, 21) or not verhoeff_ok(digits):
        return None
    body = digits[:-1]
    chunk2 = int(body[1:6])
    chunk3 = int(body[6:10])
    pin = (chunk2 & ((1 << 14) - 1)) | ((chunk3 & ((1 << 13) - 1)) << 14)
    if pin <= 0 or pin > 99999998:
        return None
    return pin


def commission_error_looks_retryable(err: str) -> bool:
    """CHIP stack not ready / busy — worth one more attempt after listen."""
    low = str(err or "").lower()
    needles = (
        "uninitialized",
        "incorrect state",
        "in use",
        "0x0000001c",
        "0x00000028",
        "0x00000003",
        "chip error 0x1c",
        "chip error 0x28",
        "chip error 0x03",
        "error_code 28",
        "error code 28",
        "error_code 40",
        "error code 40",
    )
    return any(n in low for n in needles)


def commission_log_looks_pase_failed(logs: str = "") -> bool:
    """Matter server logs show PASE / secure-session failure (often CHIP 0x03)."""
    low = str(logs or "").lower()
    needles = (
        "incorrect state",
        "0x00000003",
        "chip error 0x03",
        "failed to establish secure session",
        "secure pairing failed",
        "pasesession",
        "pase session",
    )
    return any(n in low for n in needles)


def commission_error_looks_discovery(err: str) -> bool:
    """Discovery / mDNS never saw the accessory — worth one NIC rebind retry."""
    low = str(err or "").lower()
    needles = (
        "error_code 1",
        "error code 1",
        "nodecommissionfailed",
        "timed out while discovering",
        "timeout while discovering",
        "pairing timed out",
        "discovery timed out",
        "failed to discover",
        "mdns",
    )
    return any(n in low for n in needles)


def failed_commission_node_id(err: str) -> int:
    match = re.search(r"\bnode\s+(\d+)\b", str(err or ""), re.I)
    if not match:
        return 0
    try:
        return int(match.group(1))
    except ValueError:
        return 0


def cleanup_failed_commission_node(err: str) -> None:
    """Remove the incomplete fabric node left after NodeCommissionFailed so the next try is clean."""
    node_id = failed_commission_node_id(err)
    if node_id <= 0:
        return
    try:
        removed = matter_rpc(
            "remove_node",
            {"node_id": node_id},
            timeout=15.0,
            retries=1,
            listen=False,
        )
        print(
            f"matter: cleanup failed commission node {node_id}: {removed.get('ok')}",
            flush=True,
        )
    except Exception as exc:  # noqa: BLE001
        print(f"matter: cleanup node {node_id} failed: {exc}", flush=True)


def recover_commission_stack(reason: str = "") -> None:
    """Restart Matter after a half-finished PASE so the next try is not Incorrect state."""
    detail = f" ({reason})" if reason else ""
    print(f"matter: recovering commission stack{detail}", flush=True)
    try:
        reset_ws()
    except Exception as exc:  # noqa: BLE001
        print(f"matter: reset after pase fail: {exc}", flush=True)
    name = matter_runtime_container()
    try:
        run_docker(["restart", name], timeout=40.0)
        wait_matter_port(30.0)
    except Exception as exc:  # noqa: BLE001
        print(f"matter: restart after pase fail: {exc}", flush=True)
        return
    try:
        ensure_listening()
    except Exception as exc:  # noqa: BLE001
        print(f"matter: listen after pase recover: {exc}", flush=True)


def friendly_commission_error(err: str) -> str:
    """Map opaque python-matter-server / CHIP errors into panel-facing pairing hints."""
    detail = str(err or "").strip() or "Pairing failed"
    low = detail.lower()
    if "connection refused" in low or (
        ("not ready" in low or "unavailable" in low) and not matter_port_up()
    ):
        return (
            "Matter server is not ready. Open Settings → Home and tap Set up Matter server, "
            "then try Add device again."
        )
    if "unavailable" in low or "not ready" in low:
        seen = False
        try:
            seen = bool(discovery_diag().get("matterc_seen"))
        except Exception:  # noqa: BLE001
            seen = False
        if seen:
            return (
                "The Matter server dropped the connection during pairing. "
                "Tap Add device again with a fresh Turn On Pairing Mode code."
            )
        return (
            "Could not talk to the Matter server just then (it still looks online). "
            "Wait a few seconds and tap Add device again with a fresh Apple Home pairing code."
        )
    # CHIP 0x1C (28) UNINITIALIZED — stack not ready yet.
    if (
        "uninitialized" in low
        or "0x0000001c" in low
        or "chip error 0x1c" in low
        or re.search(r"\b(error[_\s-]?code|chip error)\s*0*28\b", low)
    ):
        return (
            "Matter was not ready to pair (CHIP error 28 / uninitialized). "
            "Wait a few seconds after the Matter server shows running, then in Apple Home "
            "open the accessory → Turn On Pairing Mode and Add device with a fresh code."
        )
    # CHIP 0x28 (40) IN_USE — another commission or session is active.
    if (
        "in use" in low
        or "0x00000028" in low
        or "chip error 0x28" in low
        or re.search(r"\b(error[_\s-]?code|chip error)\s*0*40\b", low)
        or ("busy" in low and "commission" in low)
    ):
        return (
            "Pairing is busy (CHIP error 0x28 / in use). Wait ~30 seconds, then Turn On Pairing Mode "
            "again in Apple Home and paste the new code into Add device."
        )
    if "incorrect state" in low or "0x00000003" in low or "chip error 0x03" in low:
        return (
            "Matter pairing hit an incorrect state. Confirm the Matter server is running, "
            "Turn On Pairing Mode again in Apple Home, and retry Add device with a fresh code."
        )
    if (
        "invalid argument" in low
        or "0x0000002f" in low
        or "integrity check" in low
        or ("digit" in low and "code" in low)
        or "checksum" in low
    ):
        return (
            "That pairing code was rejected. Use the full 11-digit code from Apple Home → "
            "Turn On Pairing Mode (XXXX-XXX-XXXX), not the sticker QR and not a partial PIN."
        )
    # python-matter-server NodeCommissionFailed (error_code 1) — discovery or PASE.
    if (
        "commission with code failed" in low
        or "nodecommissionfailed" in low
        or re.search(r"\berror_code\s*1\b", low)
    ):
        seen = False
        try:
            seen = bool(discovery_diag().get("matterc_seen"))
        except Exception:  # noqa: BLE001
            seen = False
        logs = ""
        try:
            logs = matter_server_log_hint()
        except Exception:  # noqa: BLE001
            logs = ""
        raw = " ".join(detail.split())[:120]
        chip = f" chip={raw}" if raw else ""
        if seen and (
            commission_log_looks_pase_failed(logs)
            or "incorrect state" in low
            or "0x00000003" in low
        ):
            return (
                "The sensor was found on Thread, but the secure pairing session failed "
                "(CHIP incorrect state). That can happen after other pairing today or a "
                "half-finished try. Wait about 30 seconds, Turn On Pairing Mode again for a "
                "fresh code, then Add device."
                f"{chip}"
            )
        if seen:
            lan = ""
            try:
                lan = accessory_lan_address()
            except Exception:  # noqa: BLE001
                lan = ""
            if lan:
                return (
                    f"The accessory's LAN address {lan} did not finish pairing. "
                    "Use a fresh Turn On Pairing Mode code and Add device again."
                    f"{chip}"
                )
            return (
                "The sensor was seen on Thread (no LAN address — normal for MYGGBETT / "
                "Timmerflotte) but pairing did not finish. Use a fresh Turn On Pairing Mode "
                "code and keep a HomePod online."
                f"{chip}"
            )
        return (
            "Pairing started but the Pi never found the accessory on the network "
            "(Matter error_code 1 — usually Thread/mDNS discovery). Get a fresh code: Apple Home → "
            "accessory → Turn On Pairing Mode, paste within ~3 minutes. Keep a HomePod/Apple TV online, "
            "Pi on the same LAN/VLAN with IPv6 (not guest Wi‑Fi). Then Add device — not Look for devices."
        )
    if "timeout" in low or "timed out" in low:
        diag = None
        try:
            diag = discovery_diag()
        except Exception:  # noqa: BLE001
            diag = None
        matterc_seen = bool(diag and diag.get("matterc_seen"))
        no_thread = not (diag and str(diag.get("thread_route") or "").strip())
        has_ts = bool(diag and diag.get("tailscale"))
        shield = str((diag or {}).get("shield") or "")
        ts_active = bool(
            diag
            and diag.get("tailscale")
            and (diag.get("tailscale_up") or diag.get("tailscale_routing") or shield == "fail")
        )
        fd = str((diag or {}).get("fd") or "none")
        ra = str((diag or {}).get("ra_proof") or "none")
        pase = str((diag or {}).get("pase_target") or "")
        if matterc_seen and "matter server timed out" in low and pase == "nobr":
            base = (
                "The accessory answered on the LAN, but no other Thread border router did, "
                "so its fd address has nowhere to go. Use a fresh Turn On Pairing Mode code "
                "with a HomePod or Apple TV online on this LAN. "
            )
        elif matterc_seen and "matter server timed out" in low:
            base = (
                "The accessory answered on the LAN, but it sent no pairing reply "
                "(PASE message 33). Use a fresh Turn On Pairing Mode code. "
            )
        elif matterc_seen and no_thread and fd != "none":
            base = (
                f"Pairing timed out. _matterc included Thread prefix {fd} and the accessory is on-link. "
                "Use a fresh Turn On Pairing Mode code and Add device again. "
            )
        elif matterc_seen and no_thread:
            base = (
                "Pairing timed out. _matterc was real but had no Thread fd… address and no router advertisement "
                f"(ra={ra}). Put the HomePod on the same LAN as the Pi, then a fresh Turn On Pairing Mode code. "
            )
        elif matterc_seen:
            base = (
                "Pairing timed out after the Thread route was installed. "
                "Use a fresh Turn On Pairing Mode code. "
            )
        else:
            base = (
                "Pairing timed out. No _matterc DNS reply (a bare fe80 +byte count is not an accessory). "
                "Apple Home → Turn On Pairing Mode, then Add device within ~3 minutes. "
            )
        if shield == "fail":
            base += "Tailscale shield failed; pause Tailscale and retry. "
        raw = " ".join(err.split())[:110]
        if raw:
            base += f"chip={raw} "
        if "[diag " not in low:
            try:
                return f"{base} {format_discovery_diag(diag)}"
            except Exception:  # noqa: BLE001
                return base
        return base
    if "discover" in low or "not found" in low or "no device" in low:
        return (
            "Could not reach the device on the network. Use Apple Home → Turn On Pairing Mode "
            "(not the original QR), keep the HomePod/Apple TV online, then Add device."
        )
    if "invalid" in low and "code" in low:
        return (
            "That pairing code is invalid or expired. In Apple Home open the accessory → "
            "Turn On Pairing Mode and paste the new code (XXXX-XXX-XXXX)."
        )
    if "already" in low and ("commission" in low or "fabric" in low or "paired" in low):
        return (
            "This fabric may already have that device, or pairing mode expired. "
            "Check Hidden under Home ⚙️, or Turn On Pairing Mode again in Apple Home."
        )
    if "attest" in low:
        return (
            "Device attestation failed during pairing. Retry with a fresh Turn On Pairing Mode code; "
            "if it keeps failing, factory-reset the accessory and add it to Apple Home again first."
        )
    return (
        f"{detail} — For a device already in Apple Home: accessory → Turn On Pairing Mode → "
        "Add device (not Look for devices)."
    )


def format_matter_rpc_error(msg: dict[str, Any]) -> str:
    """Prefer details, then append numeric error_code when CHIP/server codes are otherwise lost."""
    details = str(msg.get("details") or msg.get("error") or "").strip()
    code = msg.get("error_code")
    if code is None or code == "":
        return details or "Matter error"
    code_s = str(code).strip()
    if not details:
        return f"error_code {code_s}"
    if code_s and code_s not in details:
        return f"{details} (error_code {code_s})"
    return details


def prepare_for_commission() -> str | None:
    """Ensure Docker Matter server + listen socket are up before commission_with_code."""
    ensure_ipv6_default_route()
    try:
        ensure_matter_primary_interface()
    except Exception as exc:  # noqa: BLE001
        print(f"matter: primary-interface ensure: {exc}", flush=True)
    err = ensure_matter_server()
    if err:
        return err
    pre = discovery_preflight_error()
    if pre:
        return pre
    try:
        ensure_listening()
    except Exception as exc:  # noqa: BLE001
        # Listening helps readiness but commission can still proceed on the cmd socket.
        print(f"matter: listen before commission: {exc}", flush=True)
        try:
            connected_ws(CMD_CHANNEL)
        except Exception as cmd_exc:  # noqa: BLE001
            return str(cmd_exc)
    return None


def commission_job_snapshot(job: dict[str, Any] | None = None) -> dict[str, Any]:
    """Public status payload for commission_start / commission_status."""
    with _commission_job_lock:
        row = dict(job if job is not None else (_commission_job or {}))
    if not row:
        return {"ok": True, "status": "idle", "job_id": ""}
    status = str(row.get("status") or "idle")
    out: dict[str, Any] = {
        "ok": True,
        "job_id": str(row.get("id") or ""),
        "status": status,
        "started_at": row.get("started_at"),
        "finished_at": row.get("finished_at"),
    }
    if status == "ok":
        out["devices"] = list(row.get("devices") or [])
        out["node_id"] = row.get("node_id")
        out["result"] = row.get("result")
        out["message"] = str(row.get("message") or "Device added.")
    elif status == "error":
        out["ok"] = False
        out["error"] = str(row.get("error") or "Pairing failed")
        if isinstance(row.get("diag"), dict):
            out["diag"] = row.get("diag")
    return out


def _set_commission_job(**fields: Any) -> None:
    global _commission_job
    with _commission_job_lock:
        if _commission_job is None:
            return
        _commission_job.update(fields)


def udp_listeners(port: int) -> list[str]:
    """Process command lines bound to a UDP port (IPv4 or IPv6)."""
    hexport = f"{port:04X}"
    inodes: set[str] = set()
    for path in ("/proc/net/udp", "/proc/net/udp6"):
        try:
            lines = Path(path).read_text(encoding="utf-8", errors="replace").splitlines()[1:]
        except OSError:
            continue
        for line in lines:
            parts = line.split()
            if len(parts) < 10:
                continue
            local = parts[1].upper()
            if not local.endswith(":" + hexport):
                continue
            inodes.add(parts[9])
    if not inodes:
        return []
    owners: list[str] = []
    proc = Path("/proc")
    try:
        pids = [p for p in proc.iterdir() if p.name.isdigit()]
    except OSError:
        return []
    for pid_dir in pids:
        fd_dir = pid_dir / "fd"
        try:
            fds = list(fd_dir.iterdir())
        except OSError:
            continue
        matched = False
        for fd in fds:
            try:
                target = os.readlink(fd)
            except OSError:
                continue
            if target.startswith("socket:[") and target[8:-1] in inodes:
                matched = True
                break
        if not matched:
            continue
        try:
            cmd = (pid_dir / "cmdline").read_bytes().replace(b"\x00", b" ").decode(errors="replace").strip()
        except OSError:
            cmd = pid_dir.name
        owners.append((cmd or pid_dir.name)[:80])
    return owners


def matter_runtime_container() -> str:
    shared = shared_matter_container()
    if shared:
        return shared
    return DOCKER_NAME


_ANSI_RE = re.compile(r"\x1b\[[0-9;]*m")


def matter_server_log_hint() -> str:
    """Last commission lines from the Matter container. Skip routine attribute errors."""
    name = matter_runtime_container()
    try:
        result = run_docker(["logs", "--tail", "400", name], timeout=8.0)
    except Exception:  # noqa: BLE001
        return ""
    text = _ANSI_RE.sub("", f"{result.stdout or ''}\n{result.stderr or ''}")
    skip = (
        "read_attribute",
        "subscribe_attribute",
        "write_attribute",
        "operational discovery",
        "operationalsessionsetup",
    )
    keys = ("commission", "discover", "pase", "pairing", "matterc", "failed to", "timeout", "operational")
    picked: list[str] = []
    now = datetime.now(timezone.utc).replace(tzinfo=None)
    for line in text.splitlines():
        low = line.lower()
        if any(item in low for item in skip):
            continue
        if "discovered on mdns" in low or "wifi statistic" in low:
            continue
        if "failed to advertise" in low:
            continue
        stamp = re.search(r"(20\d\d-\d\d-\d\d \d\d:\d\d:\d\d)", line)
        if stamp:
            try:
                logged = datetime.strptime(stamp.group(1), "%Y-%m-%d %H:%M:%S")
            except ValueError:
                logged = None
            if logged is not None and (now - logged).total_seconds() > 180:
                continue
        if any(key in low for key in keys):
            picked.append(line.strip())
    if not picked:
        return ""
    return " | ".join(picked[-2:])[:360]


def quiesce_host_mdns() -> bool:
    """Stop avahi when it owns UDP 5353 so CHIP can receive _matterc."""
    global _mdns5353, _mdns_quiesced
    owners = udp_listeners(5353)
    _mdns5353 = ",".join(owners)[:80] if owners else "free"
    if not any("avahi" in item.lower() for item in owners):
        print(f"matter: UDP 5353 owner: {_mdns5353}", flush=True)
        return False
    print(f"matter: stopping avahi (UDP 5353 was {_mdns5353}) so CHIP can discover", flush=True)
    _run_matter_setup_cmd("mdns-quiesce", timeout=20)
    _mdns_quiesced = True
    # CHIP binds 5353 at process start. Restart Matter now that the port is free.
    name = matter_runtime_container()
    try:
        reset_ws()
        run_docker(["restart", name], timeout=40.0)
        wait_matter_port(30.0)
    except Exception as exc:  # noqa: BLE001
        print(f"matter: restart after mdns quiesce: {exc}", flush=True)
    return True


def restore_host_mdns() -> None:
    global _mdns_quiesced
    if not _mdns_quiesced:
        return
    print("matter: restoring avahi after pairing", flush=True)
    _run_matter_setup_cmd("mdns-restore", timeout=20)
    _mdns_quiesced = False


def run_commission_with_code(code: str) -> dict[str, Any]:
    """Run prepare + commission. Used by sync and async paths."""
    global _thread_route_attempted, _last_matterc_hits, _last_ra_proof, _last_routes_installed, _last_rio_prefixes, _last_rio_rows, _last_pios, _last_pio_label, _last_mesh_sources, _last_omr, _mdns_quiesced, _pase_target, _last_br_heard, _last_pair_src, _last_ra_adv, _last_pair_hop, _last_alt_hops
    shielded = False
    _thread_route_attempted = False
    _last_matterc_hits = []
    _last_ra_proof = ""
    _last_routes_installed = []
    _last_rio_prefixes = []
    _last_rio_rows = []
    _last_pios = []
    _last_pio_label = ""
    _last_mesh_sources = []
    _last_omr = ""
    _last_pair_src = ""
    _last_ra_adv = ""
    _last_pair_hop = ""
    _last_alt_hops = []
    _mdns_quiesced = False
    _pase_target = ""
    _last_br_heard = ""
    keep_prefix = False
    try:
        shielded = begin_tailscale_matter_shield()
        try:
            quiesce_host_mdns()
        except Exception as exc:  # noqa: BLE001
            print(f"matter: mdns quiesce: {exc}", flush=True)
        ready_err = prepare_for_commission()
        if ready_err:
            return {"ok": False, "error": friendly_commission_error(ready_err)}
        if not _last_matterc_hits:
            try:
                wait_for_thread_route(8.0)
            except Exception as exc:  # noqa: BLE001
                print(f"matter: matterc lookup: {exc}", flush=True)
        try:
            clear_unreachable_fd_routes()
        except Exception as exc:  # noqa: BLE001
            print(f"matter: clear unreachable fd: {exc}", flush=True)
        try:
            border = install_border_router_route()
        except Exception as exc:  # noqa: BLE001
            border = ""
            print(f"matter: border-router route: {exc}", flush=True)
        if border:
            _pase_target = border
        elif _last_matterc_hits:
            _pase_target = "nobr"
        # CHIP uses the SRV port from the code. The handshake is sourced from
        # the accessory prefix so the reply stays on this LAN.
        long_wait = bool(_last_matterc_hits) or thread_route_hint() is not None
        if not _pase_target:
            _pase_target = "mdns"
        # The plug paired because it had an address on the LAN subnet. Use that
        # kind of address when the hostname has one. Do not invent an fd10 address
        # from the mesh id: that failed at once and used up the pairing code.
        lan = ""
        try:
            lan = accessory_lan_address()
        except Exception as exc:  # noqa: BLE001
            print(f"matter: lan address: {exc}", flush=True)
        lan_rpc: dict[str, Any] | None = None
        if lan:
            _last_omr = lan
            try:
                install_lan_accessory_route(lan)
            except Exception as exc:  # noqa: BLE001
                print(f"matter: lan route: {exc}", flush=True)
            pin = manual_pairing_pin(code)
            if pin:
                print(f"matter: commissioning LAN address {lan}", flush=True)
                lan_rpc = matter_rpc(
                    "commission_on_network",
                    {"setup_pin_code": pin, "ip_addr": lan},
                    timeout=90.0,
                    retries=1,
                )
        if lan_rpc and lan_rpc.get("ok"):
            rpc = lan_rpc
        else:
            lan_err = str((lan_rpc or {}).get("error") or "")
            if lan and lan_err and "unreachable" not in lan_err.lower():
                rpc = lan_rpc or {"ok": False, "error": lan_err}
            else:
                rpc = matter_rpc(
                    "commission_with_code",
                    {"code": code, "network_only": True},
                    timeout=180.0 if long_wait else 120.0,
                    retries=1,
                )
        err = str(rpc.get("error") or "")
        server_gave_up = "matter server timed out" in err.lower()
        first_logs = ""
        try:
            first_logs = matter_server_log_hint()
        except Exception:  # noqa: BLE001
            first_logs = ""
        pase_failed = commission_log_looks_pase_failed(first_logs) or commission_error_looks_retryable(err)
        if not rpc.get("ok") and not server_gave_up and pase_failed:
            print(f"matter: commission retry after {err!r}", flush=True)
            cleanup_failed_commission_node(err)
            if commission_log_looks_pase_failed(first_logs) or "incorrect state" in err.lower():
                # Other pairing today can leave CHIP in Incorrect state; bounce once.
                recover_commission_stack(err[:80])
                if shielded:
                    begin_tailscale_matter_shield()
                try:
                    install_border_router_route()
                except Exception as exc:  # noqa: BLE001
                    print(f"matter: border-router after pase recover: {exc}", flush=True)
            else:
                time.sleep(2.0)
            prepare_for_commission()
            rpc = matter_rpc(
                "commission_with_code",
                {"code": code, "network_only": True},
                timeout=90.0,
                retries=1,
            )
            err = str(rpc.get("error") or "")
        server_gave_up = "matter server timed out" in err.lower()
        # Discovery timeout: force-rebind Matter + Thread IPv6 RIOs, then one more try.
        if not rpc.get("ok") and not server_gave_up and commission_error_looks_discovery(err):
            print(f"matter: discovery retry with NIC rebind after {err!r}", flush=True)
            cleanup_failed_commission_node(err)
            try:
                ensure_matter_primary_interface(force=True)
            except Exception as exc:  # noqa: BLE001
                print(f"matter: force primary-interface: {exc}", flush=True)
            # Re-assert Tailscale shield after container bounce.
            if shielded:
                begin_tailscale_matter_shield()
            ensure_ipv6_default_route()
            time.sleep(3.0)
            prepare_for_commission()
            rpc = matter_rpc(
                "commission_with_code",
                {"code": code, "network_only": True},
                timeout=100.0,
                retries=1,
            )
            err = str(rpc.get("error") or "")
        if not rpc.get("ok"):
            detail = err or "Pairing failed"
            cleanup_failed_commission_node(detail)
            diag = discovery_diag()
            msg = friendly_commission_error(detail)
            logs = first_logs or matter_server_log_hint()
            if logs and "server=" not in msg:
                msg = f"{msg} server={logs}"
            if "[diag " not in msg.lower():
                msg = f"{msg} {format_discovery_diag(diag)}"
            return {
                "ok": False,
                "error": msg,
                "diag": diag,
            }
        devices = refresh_after_commission(rpc.get("result"))
        keep_prefix = True
        return {
            "ok": True,
            "result": rpc.get("result"),
            "devices": devices,
            "node_id": node_id_from_any(rpc.get("result")),
            "message": "Device added.",
        }
    finally:
        if not keep_prefix:
            try:
                release_prefix_source()
            except Exception as exc:  # noqa: BLE001
                print(f"matter: release prefix source: {exc}", flush=True)
        try:
            clear_unreachable_fd_routes()
        except Exception as exc:  # noqa: BLE001
            print(f"matter: clear unreachable fd: {exc}", flush=True)
        try:
            restore_thread_prefix_addresses()
        except Exception as exc:  # noqa: BLE001
            print(f"matter: restore thread address: {exc}", flush=True)
        try:
            restore_host_mdns()
        except Exception as exc:  # noqa: BLE001
            print(f"matter: mdns restore: {exc}", flush=True)
        if shielded:
            while _tailscale_shield_depth > 0:
                end_tailscale_matter_shield()


def _commission_worker(job_id: str, code: str) -> None:
    _set_commission_job(status="running")
    print(f"matter: commission job {job_id} running", flush=True)
    try:
        outcome = run_commission_with_code(code)
    except Exception as exc:  # noqa: BLE001
        outcome = {"ok": False, "error": friendly_commission_error(str(exc))}
    finished = time.time()
    if outcome.get("ok"):
        _set_commission_job(
            status="ok",
            finished_at=finished,
            devices=list(outcome.get("devices") or []),
            node_id=outcome.get("node_id"),
            result=outcome.get("result"),
            message=str(outcome.get("message") or "Device added."),
            error=None,
        )
        print(f"matter: commission job {job_id} ok", flush=True)
        return
    _set_commission_job(
        status="error",
        finished_at=finished,
        error=str(outcome.get("error") or "Pairing failed"),
        diag=outcome.get("diag"),
        devices=[],
        node_id=None,
        result=None,
    )
    print(f"matter: commission job {job_id} error: {outcome.get('error')}", flush=True)


def start_commission_job(code: str) -> dict[str, Any]:
    """Validate code and start a background commission job (returns quickly)."""
    global _commission_job
    normalized = normalize_pairing_code(code)
    problem = pairing_code_problem(normalized)
    if problem:
        return {"ok": False, "error": problem}
    with _commission_job_lock:
        current = _commission_job
        if current and str(current.get("status") or "") in ("pending", "running"):
            return {
                "ok": False,
                "error": (
                    "Another pairing is already in progress. Wait for it to finish, "
                    "then try Add device again with a fresh Apple Home code."
                ),
                "job_id": str(current.get("id") or ""),
                "status": str(current.get("status") or "running"),
            }
        job_id = uuid.uuid4().hex[:12]
        _commission_job = {
            "id": job_id,
            "status": "pending",
            "code": normalized,
            "started_at": time.time(),
            "finished_at": None,
            "error": None,
            "devices": [],
            "node_id": None,
            "result": None,
            "message": None,
        }
    threading.Thread(
        target=_commission_worker,
        args=(job_id, normalized),
        daemon=True,
        name=f"matter-commission-{job_id}",
    ).start()
    return {
        "ok": True,
        "job_id": job_id,
        "status": "pending",
        "message": "Pairing started.",
    }


def wait_commission_job(job_id: str, timeout: float = 400.0) -> dict[str, Any]:
    """Block until the named job finishes (used by sync op commission)."""
    deadline = time.time() + max(1.0, timeout)
    while time.time() < deadline:
        snap = commission_job_snapshot()
        if str(snap.get("job_id") or "") != job_id:
            return {"ok": False, "error": "Pairing job was replaced"}
        status = str(snap.get("status") or "")
        if status in ("ok", "error"):
            return snap
        time.sleep(0.4)
    return {
        "ok": False,
        "error": "Pairing timed out waiting for Matter. Try Add device again with a fresh code.",
        "job_id": job_id,
        "status": "error",
    }


def refresh_after_commission(result: Any) -> list[dict[str, Any]]:
    """Fold the newly paired node into the live list so Home can show it without a refresh."""
    node_id = node_id_from_any(result)
    devices = flatten_nodes(result) if result is not None else []
    if not devices:
        rpc = matter_rpc("get_nodes", timeout=8.0, channel=CMD_CHANNEL)
        if rpc.get("ok"):
            devices = flatten_nodes(rpc.get("result"))
    if devices:
        merge_live_devices(devices)
    elif node_id > 0:
        threading.Thread(
            target=_interview_commissioned_node,
            args=(node_id,),
            daemon=True,
        ).start()
    return current_live_devices()


def _interview_commissioned_node(node_id: int) -> None:
    try:
        interview_node_ids([node_id])
        rpc = matter_rpc("get_node", {"node_id": node_id}, timeout=12.0, channel=CMD_CHANNEL)
        extra = flatten_nodes(rpc.get("result")) if rpc.get("ok") else []
        if extra:
            merge_live_devices(extra)
            return
        rpc = matter_rpc("get_nodes", timeout=15.0, channel=CMD_CHANNEL)
        if rpc.get("ok"):
            merge_live_devices(flatten_nodes(rpc.get("result")))
    except Exception as exc:  # noqa: BLE001
        print(f"matter: interview after pair failed for node {node_id}: {exc}", flush=True)


def note_command_intent(
    device_id: str,
    wanted_on: bool | None,
    *,
    hold_s: float = COMMAND_INTENT_HOLD_S,
) -> None:
    """Remember the On/Off a tap/scene just asked for so lagging POLL cannot wipe it."""
    if not device_id or wanted_on is None:
        return
    until = time.time() + max(1.0, float(hold_s))
    with _command_intent_lock:
        _command_intent[device_id] = (bool(wanted_on), until)
    try:
        node_id, endpoint = parse_id(device_id)
    except ValueError:
        return
    with _poll_priority_lock:
        pair = (node_id, endpoint)
        _poll_priority[:] = [row for row in _poll_priority if row != pair]
        _poll_priority.insert(0, pair)
        del _poll_priority[80:]


def clear_command_intent(device_id: str) -> None:
    if not device_id:
        return
    with _command_intent_lock:
        _command_intent.pop(device_id, None)


def command_intent_blocks_poll(device_id: str, read_on: bool) -> bool:
    """True when a background On/Off read still fights a recent command."""
    if not device_id:
        return False
    now = time.time()
    with _command_intent_lock:
        row = _command_intent.get(device_id)
        if row is None:
            return False
        wanted, until = row
        if now >= until:
            _command_intent.pop(device_id, None)
            return False
        if bool(read_on) == bool(wanted):
            _command_intent.pop(device_id, None)
            return False
        return True


def patch_live_device(device_id: str, fields: dict[str, Any], *, sticky: bool = False) -> dict[str, Any] | None:
    if device_id == "" or not fields:
        return None
    now = time.time()
    with _live_lock:
        payload = {key: value for key, value in fields.items() if key not in ("_patched_at", "_sticky_keys")}
        if not payload:
            return None
        for row in _live_devices:
            if str(row.get("id") or "") != device_id:
                continue
            if sticky:
                sticky_keys = list(payload.keys())
                payload["_patched_at"] = now
                payload["_sticky_keys"] = sticky_keys
            else:
                patched_at = float(row.get("_patched_at") or 0)
                sticky_keys = {str(key) for key in (row.get("_sticky_keys") or [])}
                if patched_at > 0 and (now - patched_at) < STICKY_HOLD:
                    for key in list(payload.keys()):
                        if key in sticky_keys and key in row and row[key] != payload[key]:
                            payload.pop(key, None)
                    if not payload:
                        return dict(row)
                    row.update(payload)
                    return dict(row)
                payload["_patched_at"] = 0
                payload["_sticky_keys"] = []
            row.update(payload)
            return dict(row)
        seeded = {"id": device_id, **payload}
        if sticky:
            seeded["_patched_at"] = now
            seeded["_sticky_keys"] = [key for key in payload.keys()]
        _live_devices.append(seeded)
        return dict(seeded)


def refresh_live_devices(timeout: float = 5.0) -> list[dict[str, Any]]:
    ensure_listening()
    return current_live_devices()


COLOR_POLL_ATTRS = (
    ATTR_CURRENT_HUE,
    ATTR_CURRENT_SATURATION,
    ATTR_CURRENT_X,
    ATTR_CURRENT_Y,
    ATTR_COLOR_TEMP_MIREDS,
    ATTR_COLOR_MODE,
    ATTR_ENHANCED_CURRENT_HUE,
    ATTR_ENHANCED_COLOR_MODE,
)


def apply_read_attributes(node_id: int, values: Any) -> None:
    global _reading_poll
    _reading_poll = True
    try:
        _apply_read_attributes(node_id, values)
    finally:
        _reading_poll = False


def _apply_read_attributes(node_id: int, values: Any) -> None:
    if isinstance(values, dict) and "result" in values and not any(
        "/" in str(key) for key in values if key != "result"
    ):
        values = values.get("result")
    if isinstance(values, list):
        for item in values:
            if isinstance(item, dict):
                event = dict(item)
                event.setdefault("node_id", node_id)
                apply_attribute_event(event)
            elif isinstance(item, (list, tuple)) and len(item) >= 2:
                if len(item) >= 3:
                    apply_attribute_event(item)
                else:
                    apply_attribute_event([node_id, item[0], item[1]])
        return
    if not isinstance(values, dict):
        return
    for path, value in values.items():
        apply_attribute_event([node_id, str(path), value])


def light_poll_groups() -> dict[int, list[int]]:
    groups: dict[int, list[int]] = {}
    for row in current_live_devices():
        if not isinstance(row, dict):
            continue
        kind = str(row.get("kind") or "")
        if kind in ("switch", "vacuum", "plug", "heater", "sensor", "camera", "door", "hub"):
            continue
        # A node the server has already marked unavailable will sit on the
        # shared CHIP stack until the read times out. Skip it.
        if row.get("available") is False:
            continue
        try:
            node_id = int(row.get("node_id") or 0)
            endpoint = int(row.get("endpoint") or 0)
        except (TypeError, ValueError):
            node_id = 0
            endpoint = 0
        if node_id <= 0 or endpoint <= 0:
            try:
                node_s, ep_s = str(row.get("id") or "").split(":", 1)
                node_id, endpoint = int(node_s), int(ep_s)
            except (TypeError, ValueError):
                continue
        if node_id <= 0 or endpoint <= 0:
            continue
        bucket = groups.setdefault(node_id, [])
        if endpoint not in bucket:
            bucket.append(endpoint)
    return groups


def _row_looks_hue_light(row: dict[str, Any]) -> bool:
    if bool(row.get("bridge")):
        return True
    blob = " ".join(
        str(row.get(key) or "")
        for key in ("name", "product", "source", "vendor")
    ).lower()
    return "hue" in blob or "signify" in blob or "philips" in blob


def unavailable_light_node_ids() -> list[int]:
    """Matter node ids for lights marked unavailable (Hue Bridge first)."""
    scored: list[tuple[int, int]] = []
    seen: set[int] = set()
    for row in current_live_devices():
        if not isinstance(row, dict) or row.get("available") is not False:
            continue
        kind = str(row.get("kind") or "")
        if kind in ("switch", "vacuum", "plug", "heater", "sensor", "camera", "door", "hub"):
            continue
        try:
            node_id = int(row.get("node_id") or 0)
        except (TypeError, ValueError):
            node_id = 0
        if node_id <= 0:
            try:
                node_id = int(str(row.get("id") or "").split(":", 1)[0])
            except (TypeError, ValueError):
                node_id = 0
        if node_id <= 0 or node_id in seen:
            continue
        seen.add(node_id)
        scored.append((0 if _row_looks_hue_light(row) else 1, node_id))
    scored.sort()
    return [node_id for _, node_id in scored]


def maybe_refresh_unavailable_lights(*, background: bool = True) -> None:
    """Passive get_nodes only — never interview from the poll loop.

    Pre-today (Dec 1) behaviour: leave unavailable Hue alone until a tap or
    Look for devices. Cheap get_nodes still lets the UI clear Unavailable once
    CHIP re-subscribes on its own.
    """
    global _unavailable_refresh_at, _unavailable_hue_down_since
    if poll_paused() or unavailable_recover_in_flight() or scan_job_is_running():
        return
    now = time.time()
    if now < _unavailable_refresh_at:
        return
    stuck = unavailable_light_node_ids()
    if not stuck:
        _unavailable_hue_down_since = 0.0
        for node_id in list(_unavailable_fail_counts):
            _unavailable_fail_counts.pop(node_id, None)
        return
    if any(node_id_looks_hue(nid) for nid in stuck):
        if _unavailable_hue_down_since <= 0:
            _unavailable_hue_down_since = now
    else:
        _unavailable_hue_down_since = 0.0
    _unavailable_refresh_at = now + UNAVAILABLE_REFRESH_S
    if background:
        threading.Thread(
            target=refresh_unavailable_lights_now,
            daemon=True,
            name="matter-unavailable-refresh",
        ).start()
        return
    refresh_unavailable_lights_now()


def refresh_unavailable_lights_now() -> None:
    """Refresh live nodes without interviewing (baseline-safe)."""
    global _unavailable_recovering, _unavailable_hue_down_since
    with _unavailable_recover_lock:
        if _unavailable_recovering:
            return
        _unavailable_recovering = True
    try:
        if command_in_flight() or commission_job_is_running() or scan_job_is_running():
            return
        refresh_live_from_nodes()
        still = unavailable_light_node_ids()
        if not still:
            _unavailable_hue_down_since = 0.0
            for node_id in list(_unavailable_fail_counts):
                _unavailable_fail_counts.pop(node_id, None)
    finally:
        with _unavailable_recover_lock:
            _unavailable_recovering = False


def refresh_live_from_nodes() -> bool:
    rpc = matter_rpc(
        "get_nodes",
        timeout=15.0,
        channel=POLL_CHANNEL,
        listen=False,
        retries=1,
    )
    if not rpc.get("ok"):
        return False
    devices = flatten_nodes(nodes_from_result(rpc.get("result")))
    if not devices:
        return False
    remember_live_devices(devices)
    return True


def poll_paused() -> bool:
    """True when a light command, pairing, scan, or Hue recover should own Matter."""
    return (
        command_in_flight()
        or commission_job_is_running()
        or scan_job_is_running()
        or unavailable_recover_in_flight()
        or hue_bridge_ready_in_flight()
    )


def _poll_node_cooling(node_id: int, now: float) -> bool:
    until = _poll_node_backoff.get(node_id, 0.0)
    if until <= now:
        _poll_node_backoff.pop(node_id, None)
        return False
    return True


def _chunked(paths: list[str], size: int) -> list[list[str]]:
    return [paths[i : i + size] for i in range(0, len(paths), size)] if paths else []


def _poll_read(node_id: int, paths: list[str], timeout: float | None = None) -> dict[str, Any]:
    """One background read. A retry would send a second read while the first is still running."""
    return matter_rpc(
        "read_attribute",
        {"node_id": node_id, "attribute_path": paths},
        timeout=POLL_READ_TIMEOUT if timeout is None else timeout,
        channel=POLL_CHANNEL,
        listen=False,
        retries=1,
    )


def _poll_note_result(node_id: int, rpc: dict[str, Any]) -> bool:
    """Apply a poll read. Return True when the node should be left alone for a bit."""
    if rpc.get("ok"):
        apply_read_attributes(node_id, rpc.get("result"))
        _poll_node_backoff.pop(node_id, None)
        return False
    err = str(rpc.get("error") or "").lower()
    if "timed" in err or "timeout" in err:
        _poll_node_backoff[node_id] = time.time() + POLL_NODE_BACKOFF_S
        return True
    return False


def _poll_large_bridge(groups: dict[int, list[int]], now: float, read_color: bool) -> None:
    """Short On/Off slices for a big bridge — a few per tick, then yield to taps."""
    global _poll_cursor, _poll_color_at
    pairs: list[tuple[int, int]] = []
    for node_id, endpoints in groups.items():
        if _poll_node_cooling(node_id, now):
            continue
        for endpoint in endpoints:
            pairs.append((node_id, endpoint))
    if not pairs or poll_paused():
        return
    pair_set = set(pairs)
    priority: list[tuple[int, int]] = []
    with _poll_priority_lock:
        kept: list[tuple[int, int]] = []
        for pair in _poll_priority:
            if pair in pair_set:
                if pair not in priority:
                    priority.append(pair)
                kept.append(pair)
        _poll_priority[:] = kept
    slices = 1 if read_color else max(1, int(LIGHT_POLL_LARGE_SLICES))
    for _ in range(slices):
        if poll_paused():
            return
        window: list[tuple[int, int]] = []
        if priority:
            while priority and len(window) < POLL_LARGE_ENDPOINTS:
                window.append(priority.pop(0))
            with _poll_priority_lock:
                _poll_priority[:] = [
                    pair for pair in _poll_priority if pair not in window
                ]
        if len(window) < POLL_LARGE_ENDPOINTS:
            start = _poll_cursor % len(pairs)
            need = POLL_LARGE_ENDPOINTS - len(window)
            for offset in range(len(pairs)):
                if need <= 0:
                    break
                pair = pairs[(start + offset) % len(pairs)]
                if pair in window:
                    continue
                window.append(pair)
                need -= 1
            _poll_cursor = start + len(window)
        if not window:
            return
        # One node per CHIP read — Hue Bridged children share a Bridge node.
        node_id = window[0][0]
        endpoints = [ep for nid, ep in window if nid == node_id]
        if read_color:
            paths: list[str] = []
            for endpoint in endpoints[:3]:
                paths.extend(attr_key(endpoint, COLOR_CONTROL, attr) for attr in COLOR_POLL_ATTRS)
            _poll_color_at = time.time() + POLL_COLOR_INTERVAL_S
            slices = 1  # colour stays a single short pass
        else:
            paths = []
            for endpoint in endpoints:
                paths.append(attr_key(endpoint, ON_OFF, ATTR_ON_OFF))
                paths.append(attr_key(endpoint, LEVEL_CONTROL, ATTR_CURRENT_LEVEL))
        if not paths:
            continue
        if _poll_note_result(node_id, _poll_read(node_id, paths)):
            return
        if read_color:
            return


def poll_light_attributes() -> None:
    global _poll_color_at
    if poll_paused():
        return
    groups = light_poll_groups()
    if not groups:
        if poll_paused() or not refresh_live_from_nodes():
            return
        groups = light_poll_groups()
        if not groups:
            return
    now = time.time()
    read_color = now >= _poll_color_at
    endpoint_count = sum(len(endpoints) for endpoints in groups.values())
    if endpoint_count >= POLL_LARGE_ENDPOINT_MIN:
        _poll_large_bridge(groups, now, read_color)
        return
    any_ok = False
    saw_timeout = False
    color_started = False
    for node_id, endpoints in groups.items():
        if poll_paused():
            return
        if _poll_node_cooling(node_id, now):
            continue
        on_paths = [attr_key(endpoint, ON_OFF, ATTR_ON_OFF) for endpoint in endpoints]
        level_paths = [attr_key(endpoint, LEVEL_CONTROL, ATTR_CURRENT_LEVEL) for endpoint in endpoints]
        batches: list[list[str]] = [on_paths, level_paths]
        if read_color:
            color_paths: list[str] = []
            for endpoint in endpoints:
                color_paths.extend(attr_key(endpoint, COLOR_CONTROL, attr) for attr in COLOR_POLL_ATTRS)
            batches.append(color_paths)
            color_started = True
        node_timed_out = False
        for paths in batches:
            if node_timed_out or poll_paused():
                break
            for chunk in _chunked(paths, POLL_PATH_CHUNK):
                if poll_paused():
                    return
                rpc = _poll_read(node_id, chunk)
                if _poll_note_result(node_id, rpc):
                    node_timed_out = True
                    saw_timeout = True
                    # A failed colour batch used to fan out to one read per
                    # bulb. That queue is what made taps slower over uptime.
                    break
                if not rpc.get("ok"):
                    break
                any_ok = True
        if not node_timed_out:
            _poll_node_backoff.pop(node_id, None)
    if color_started and not poll_paused():
        _poll_color_at = time.time() + POLL_COLOR_INTERVAL_S
    if any_ok or poll_paused() or saw_timeout:
        return
    refresh_live_from_nodes()


def node_endpoint_count(node: dict[str, Any]) -> int:
    attributes = node.get("attributes") if isinstance(node.get("attributes"), dict) else {}
    return sum(1 for endpoint in endpoint_ids(attributes) if endpoint > 0)


def node_looks_hue_bridge(node: dict[str, Any]) -> bool:
    if bool(node.get("is_bridge") or node.get("isBridge") or False):
        return True
    attributes = node.get("attributes") if isinstance(node.get("attributes"), dict) else {}
    vendor = attr_str(attributes, 0, BASIC_INFO, ATTR_VENDOR_NAME)
    product = attr_str(attributes, 0, BASIC_INFO, ATTR_PRODUCT_NAME)
    name = attr_str(attributes, 0, BASIC_INFO, ATTR_NODE_LABEL)
    blob = f"{vendor} {product} {name}".lower()
    return "hue" in blob or "signify" in blob


def scan_candidate_node_ids(
    nodes: list[dict[str, Any]],
    cap: int = SCAN_NODE_CAP,
    *,
    hue_only: bool = False,
) -> list[int]:
    scored: list[tuple[int, int, int]] = []
    for node in nodes:
        if not isinstance(node, dict):
            continue
        try:
            node_id = int(node.get("node_id") or node.get("nodeId") or 0)
        except (TypeError, ValueError):
            node_id = 0
        if node_id <= 0:
            continue
        is_bridge = bool(node.get("is_bridge") or node.get("isBridge") or False)
        looks_hue = node_looks_hue_bridge(node)
        ep_count = node_endpoint_count(node)
        if hue_only and not looks_hue:
            continue
        if not is_bridge and not looks_hue and ep_count <= 3:
            continue
        scored.append((0 if looks_hue or is_bridge else 1, -ep_count, node_id))
    scored.sort()
    out: list[int] = []
    seen: set[int] = set()
    for _, _, node_id in scored:
        if node_id in seen:
            continue
        seen.add(node_id)
        out.append(node_id)
        if len(out) >= cap:
            break
    return out


def _scan_wait(seconds: float) -> None:
    if seconds > 0:
        time.sleep(seconds)


def _row_control_score(row: dict[str, Any]) -> int:
    score = 0
    if row.get("has_on_off"):
        score += 4
    if row.get("dimmable"):
        score += 2
    if row.get("colorable") or row.get("color_hs") or row.get("color_xy"):
        score += 2
    if row.get("color_ct"):
        score += 1
    if row.get("brightness") is not None:
        score += 1
    return score


def _strip_light_controls(row: dict[str, Any]) -> dict[str, Any]:
    item = dict(row)
    item["kind"] = "switch"
    item["dimmable"] = False
    item["colorable"] = False
    item["color_hs"] = False
    item["color_xy"] = False
    item["color_ct"] = False
    item["brightness"] = None
    item["color_hex"] = ""
    return item


def _row_looks_switch(row: dict[str, Any]) -> bool:
    # Wall-switch load relays with On/Off are plain lights, not remotes.
    if switch_row_is_load_relay(row):
        return False
    if str(row.get("kind") or "") == "switch":
        return True
    return name_looks_switch(
        " ".join(
            (
                str(row.get("name") or ""),
                str(row.get("product") or ""),
                str(row.get("source") or ""),
                str(row.get("vendor") or ""),
            )
        )
    )


def _strip_plug_light_controls(row: dict[str, Any]) -> dict[str, Any]:
    """Hue plugs must never keep brightness/colour from a bad light rematch."""
    item = dict(row)
    item["kind"] = "plug"
    item["dimmable"] = False
    item["colorable"] = False
    item["color_hs"] = False
    item["color_xy"] = False
    item["color_ct"] = False
    item["brightness"] = None
    item["color_hex"] = ""
    return item


def _prefer_richer_row(current: dict[str, Any] | None, incoming: dict[str, Any]) -> dict[str, Any]:
    item = dict(incoming)
    if _row_looks_switch(item) or (current is not None and _row_looks_switch(current)):
        return _strip_light_controls(item if _row_looks_switch(item) else current)
    # Fly Killer / GRILLPLATS: plugs must win over dimmable light overlays.
    # Hue often advertises smart plugs as On/Off lights — name/product must win.
    for candidate in (item, current or {}):
        if not isinstance(candidate, dict):
            continue
        text = " ".join(
            (
                str(candidate.get("name") or ""),
                str(candidate.get("product") or ""),
                str(candidate.get("source") or ""),
                str(candidate.get("vendor") or ""),
            )
        )
        if name_looks_plug(text):
            base = item if candidate is item else dict(current or item)
            out = _strip_plug_light_controls(base)
            if current is not None and "on" in current and candidate is item:
                out["on"] = current.get("on")
            if "on" in item and candidate is not item:
                out["on"] = item.get("on")
            if "available" in item:
                out["available"] = item.get("available")
            for key in ("power_w", "voltage_v", "current_a", "meter_endpoint"):
                if item.get(key) is not None:
                    out[key] = item.get(key)
            return out
    inc_kind = str(item.get("kind") or "").strip().lower()
    cur_kind = str((current or {}).get("kind") or "").strip().lower() if current else ""
    if inc_kind in ("plug", "relay"):
        out = _strip_plug_light_controls(item)
        if current is not None and "on" in current and "on" not in out:
            out["on"] = current.get("on")
        return out
    if cur_kind in ("plug", "relay") and inc_kind in ("light", ""):
        kept = _strip_plug_light_controls(current or item)
        if "on" in item:
            kept["on"] = item.get("on")
        if "available" in item:
            kept["available"] = item.get("available")
        for key in ("power_w", "voltage_v", "current_a", "meter_endpoint"):
            if item.get(key) is not None:
                kept[key] = item.get(key)
        return kept
    item = promote_switch_load_to_light(item)
    if current is None:
        return item
    if _row_control_score(item) >= _row_control_score(current):
        return item
    kept = dict(current)
    if item.get("has_on_off"):
        kept["has_on_off"] = True
        if "on" in item:
            kept["on"] = item.get("on")
        if item.get("brightness") is not None:
            kept["brightness"] = item.get("brightness")
    if "available" in item:
        kept["available"] = item.get("available")
    return kept


def _merge_device_rows(*groups: list[dict[str, Any]]) -> list[dict[str, Any]]:
    by_id: dict[str, dict[str, Any]] = {}
    for group in groups:
        for row in group:
            if not isinstance(row, dict):
                continue
            did = str(row.get("id") or "")
            if did:
                by_id[did] = _prefer_richer_row(by_id.get(did), row)
    return list(by_id.values())


def incomplete_hue_child_endpoints(nodes: list[dict[str, Any]]) -> list[tuple[int, int]]:
    """Hue Bridge lights that still need On/Off, brightness, or colour — not switches."""
    out: list[tuple[int, int]] = []
    for node in nodes:
        if not isinstance(node, dict):
            continue
        try:
            node_id = int(node.get("node_id") or node.get("nodeId") or 0)
        except (TypeError, ValueError):
            node_id = 0
        if node_id <= 0:
            continue
        is_bridge = bool(node.get("is_bridge") or node.get("isBridge") or False)
        attributes = node.get("attributes") if isinstance(node.get("attributes"), dict) else {}
        vendor = attr_str(attributes, 0, BASIC_INFO, ATTR_VENDOR_NAME)
        product = attr_str(attributes, 0, BASIC_INFO, ATTR_PRODUCT_NAME)
        node_name = attr_str(attributes, 0, BASIC_INFO, ATTR_NODE_LABEL)
        source = node_name or product or vendor or f"Matter node {node_id}"
        blob = f"{vendor} {product} {source}".lower()
        if not (is_bridge or "hue" in blob or "signify" in blob):
            continue
        parent_names = bridged_parent_names(attributes, vendor, product, source)
        for endpoint in sorted(endpoint_ids(attributes)):
            if endpoint == 0:
                continue
            types = attr_raw(attributes, endpoint, DESCRIPTOR, ATTR_DEVICE_TYPES)
            type_ids = device_type_ids(types)
            if DEVTYPE_AGGREGATOR in type_ids:
                continue
            parts = parts_list(attributes, endpoint)
            if is_composed_parent(type_ids, parts):
                continue
            label = endpoint_name(attributes, endpoint, vendor, product)
            inherited = parent_names.get(endpoint) or ""
            if inherited and (
                not label
                or looks_like_leftover_hue_endpoint(label, product, source, endpoint)
            ):
                label = inherited
            if looks_like_leftover_hue_endpoint(label, product, source, endpoint):
                continue
            if name_looks_switch(" ".join((label, product, source, vendor))):
                continue
            if device_kind(types) == "switch":
                continue
            on_val = attr_raw(attributes, endpoint, ON_OFF, ATTR_ON_OFF)
            has_on = on_val is not None or endpoint_has_cluster(attributes, endpoint, ON_OFF)
            has_level = (
                attr_raw(attributes, endpoint, LEVEL_CONTROL, ATTR_CURRENT_LEVEL) is not None
                or endpoint_has_cluster(attributes, endpoint, LEVEL_CONTROL)
            )
            has_color = endpoint_has_cluster(attributes, endpoint, COLOR_CONTROL)
            if has_on and has_level:
                continue
            if has_on and has_color:
                continue
            out.append((node_id, endpoint))
    return out


def read_hue_child_controls(node_id: int, endpoints: list[int]) -> None:
    if node_id <= 0 or not endpoints:
        return
    paths: list[str] = []
    for endpoint in endpoints:
        paths.append(attr_key(endpoint, ON_OFF, ATTR_ON_OFF))
        paths.append(attr_key(endpoint, LEVEL_CONTROL, ATTR_CURRENT_LEVEL))
        paths.append(attr_key(endpoint, DESCRIPTOR, ATTR_DEVICE_TYPES))
        paths.append(attr_key(endpoint, DESCRIPTOR, ATTR_SERVER_LIST))
        paths.append(attr_key(endpoint, DESCRIPTOR, ATTR_PARTS_LIST))
        paths.append(attr_key(endpoint, COLOR_CONTROL, ATTR_COLOR_CAPABILITIES))
        paths.extend(attr_key(endpoint, COLOR_CONTROL, attr) for attr in COLOR_POLL_ATTRS)
    chunk = 24
    for i in range(0, len(paths), chunk):
        rpc = matter_rpc(
            "read_attribute",
            {"node_id": node_id, "attribute_path": paths[i : i + chunk]},
            timeout=15.0,
            channel=CMD_CHANNEL,
        )
        if rpc.get("ok"):
            apply_read_attributes(node_id, rpc.get("result"))


def _fill_incomplete_hue_controls(nodes: list[dict[str, Any]]) -> list[tuple[int, int]]:
    incomplete = incomplete_hue_child_endpoints(nodes)
    by_node: dict[int, list[int]] = {}
    for node_id, endpoint in incomplete:
        bucket = by_node.setdefault(node_id, [])
        if endpoint not in bucket:
            bucket.append(endpoint)
    for node_id, endpoints in by_node.items():
        read_hue_child_controls(node_id, endpoints)
    return incomplete


def _nodes_from_live_rpc(timeout: float = 20.0) -> list[dict[str, Any]]:
    rpc = matter_rpc("get_nodes", timeout=timeout, channel=CMD_CHANNEL)
    return nodes_from_result(rpc.get("result")) if rpc.get("ok") else []


def _scan_collect_devices(*, wait: bool) -> list[dict[str, Any]]:
    nodes = _nodes_from_live_rpc(15.0)
    devices = flatten_nodes(nodes)
    if not wait:
        return devices
    first_count = len(devices)
    _fill_incomplete_hue_controls(nodes)
    _scan_wait(SCAN_POST_INTERVIEW_S)
    nodes = _nodes_from_live_rpc(15.0)
    devices = _merge_device_rows(devices, flatten_nodes(nodes))
    still = incomplete_hue_child_endpoints(nodes)
    if still or len(devices) <= first_count:
        if still:
            _fill_incomplete_hue_controls(nodes)
        _scan_wait(SCAN_RETRY_WAIT_S)
        nodes = _nodes_from_live_rpc(15.0)
        devices = _merge_device_rows(devices, flatten_nodes(nodes))
    return devices


def scan_existing_nodes(*, force: bool = False) -> dict[str, Any]:
    global _scan_due_at
    if not _scan_lock.acquire(blocking=force):
        return {"ok": True, "busy": True, "interviewed": [], "devices": current_live_devices()}
    try:
        rpc = matter_rpc("get_nodes", timeout=15.0, channel=CMD_CHANNEL)
        nodes = nodes_from_result(rpc.get("result")) if rpc.get("ok") else []
        if not nodes:
            nodes = nodes_from_disk()
        cap = 1 if force else SCAN_NODE_CAP
        candidates = scan_candidate_node_ids(nodes, cap=cap, hue_only=force)
        if force and not candidates:
            candidates = scan_candidate_node_ids(nodes, cap=SCAN_NODE_CAP)
        interviewed: list[int] = []
        for node_id in candidates:
            if command_in_flight() and not force:
                break
            matter_rpc(
                "interview_node",
                {"node_id": node_id},
                timeout=30.0 if force else 45.0,
                channel=CMD_CHANNEL,
            )
            interviewed.append(node_id)
        devices = _scan_collect_devices(wait=force and bool(interviewed))
        if devices:
            merge_live_devices(devices)
        _scan_due_at = time.time() + SCAN_INTERVAL_S
        return {
            "ok": True,
            "interviewed": interviewed,
            "devices": current_live_devices(),
        }
    finally:
        _scan_lock.release()


def scan_job_snapshot(job: dict[str, Any] | None = None) -> dict[str, Any]:
    """Public status payload for scan_start / scan_status (Look for devices)."""
    with _scan_job_lock:
        row = dict(job if job is not None else (_scan_job or {}))
        status = str(row.get("status") or "idle") if row else "idle"
        started = float(row.get("started_at") or 0) if row else 0.0
        # Large Hue fabrics can leave Look for devices spinning forever after a
        # Matter restart — expire so the UI can recover without Restart panel.
        if row and status in ("pending", "running") and started > 0 and (time.time() - started) > 180.0:
            row["status"] = "error"
            row["finished_at"] = time.time()
            row["error"] = (
                "Look for devices timed out. Restart panel, wait a minute, then try a light. "
                "Do not keep tapping Use live Hue Bridge."
            )
            if _scan_job and str(_scan_job.get("id") or "") == str(row.get("id") or ""):
                _scan_job.update(row)
            status = "error"
    if not row:
        return {"ok": True, "status": "idle", "job_id": ""}
    out: dict[str, Any] = {
        "ok": True,
        "job_id": str(row.get("id") or ""),
        "status": status,
        "started_at": row.get("started_at"),
        "finished_at": row.get("finished_at"),
    }
    if status == "ok":
        out["devices"] = list(row.get("devices") or [])
        out["interviewed"] = list(row.get("interviewed") or [])
        out["message"] = str(row.get("message") or "Looked for devices.")
    elif status == "error":
        out["ok"] = False
        out["error"] = str(row.get("error") or "Look for devices failed")
    elif status in ("pending", "running"):
        out["message"] = str(row.get("message") or "Looking for devices…")
    return out


def _set_scan_job(**fields: Any) -> None:
    global _scan_job
    with _scan_job_lock:
        if _scan_job is None:
            return
        _scan_job.update(fields)


def _scan_worker(job_id: str) -> None:
    print(f"matter: scan job {job_id} running", flush=True)
    recover_note = ""
    try:
        # Adopt's background Hue ready already interviews/restarts — do not stack
        # another full interview on the same CMD channel (that hit the 180s expiry).
        if hue_bridge_ready_in_flight():
            _set_scan_job(
                status="running",
                message="Waiting for Hue Bridge reconnect to finish…",
            )
            deadline = time.time() + 100.0
            while hue_bridge_ready_in_flight() and time.time() < deadline:
                time.sleep(2.0)
            refresh_live_from_nodes()
            _set_scan_job(
                status="ok",
                finished_at=time.time(),
                devices=current_live_devices(),
                interviewed=[],
                message=(
                    "Hue reconnect finished — try a light. "
                    "If it still times out, Restart panel once."
                ),
                error=None,
            )
            print(f"matter: scan job {job_id} ok (waited for Hue ready)", flush=True)
            return

        # When Hue is stuck Unavailable, restart Matter first so CHIP re-subscribes.
        # Soft interview alone never sets available=True on a large Bridge.
        stuck = unavailable_light_node_ids()
        bridges_now = list_hue_bridge_nodes(timeout=6.0, channel=POLL_CHANNEL, allow_disk=True)
        live_hue = [row for row in bridges_now if row.get("available")]
        session_dead = hue_live_bridge_lacks_session(bridges_now)
        # available=True with no IPs/attrs still needs a Matter restart — skipping
        # that made Look for devices hang on interview until the 180s job expiry.
        if (any(node_id_looks_hue(nid) for nid in stuck) and not live_hue) or session_dead:
            _set_scan_job(
                status="running",
                message="Restarting Matter to reconnect Hue (leave Home open)…",
            )
            restarted = restart_matter_runtime_for_unavailable(
                reason="look-for-devices",
                force=True,
            )
            last = dict(_unavailable_last_restart)
            if restarted:
                recover_note = (
                    "Matter restarted — leave Home open a few minutes while Hue re-subscribes."
                )
                if last.get("error"):
                    recover_note += f" ({last.get('error')})"
            elif last.get("error"):
                recover_note = f"Matter restart: {last.get('error')}"
            elif time.time() < _unavailable_reload_at:
                left = max(1, int(_unavailable_reload_at - time.time()))
                recover_note = f"Matter was restarted recently — wait ~{left // 60}m, then try again."
            else:
                recover_note = "Matter restart did not run (busy)."
            # After restart, rematch in background — do not block Look for devices.
            live_ids = [int(row["node_id"]) for row in live_hue] if live_hue else []
            if not live_ids:
                bridges_after = list_hue_bridge_nodes(
                    timeout=6.0, channel=POLL_CHANNEL, allow_disk=True
                )
                live_ids = [
                    int(row["node_id"]) for row in bridges_after if row.get("available")
                ]
            if live_ids:
                start_background_hue_bridge_ready(
                    live_ids[0],
                    reason="look-for-devices",
                )
            refresh_live_from_nodes()
            message = "Looked for devices."
            if recover_note:
                message = f"{recover_note} {message}".strip()
            message += " Hue rematch continues in the background — try a light in ~1 min."
            _set_scan_job(
                status="ok",
                finished_at=time.time(),
                devices=current_live_devices(),
                interviewed=live_ids[:1],
                message=message,
                error=None,
            )
            print(f"matter: scan job {job_id} ok (Matter restart + bg Hue ready)", flush=True)
            return
        _set_scan_job(status="running", message="Looking for new Hue lights…")
        outcome = scan_existing_nodes(force=True)
    except Exception as exc:  # noqa: BLE001
        outcome = {"ok": False, "error": str(exc)}
    finished = time.time()
    if outcome.get("ok") and not outcome.get("busy"):
        message = "Looked for devices."
        if recover_note:
            message = f"{recover_note} {message}".strip()
        _set_scan_job(
            status="ok",
            finished_at=finished,
            devices=list(outcome.get("devices") or current_live_devices()),
            interviewed=list(outcome.get("interviewed") or []),
            message=message,
            error=None,
        )
        print(f"matter: scan job {job_id} ok", flush=True)
        return
    if outcome.get("busy"):
        _set_scan_job(
            status="error",
            finished_at=finished,
            error="Another Look for devices is already running. Try again in a moment.",
            devices=[],
            interviewed=[],
        )
        return
    err = str(outcome.get("error") or "Look for devices failed")
    if recover_note:
        err = f"{recover_note} {err}".strip()
    _set_scan_job(
        status="error",
        finished_at=finished,
        error=err,
        devices=[],
        interviewed=[],
    )
    print(f"matter: scan job {job_id} error: {outcome.get('error')}", flush=True)


def start_scan_job() -> dict[str, Any]:
    """Start a background Hue Bridge interview (returns quickly for Funnel/524)."""
    global _scan_job
    with _scan_job_lock:
        current = _scan_job
        if current and str(current.get("status") or "") in ("pending", "running"):
            return {
                "ok": True,
                "job_id": str(current.get("id") or ""),
                "status": str(current.get("status") or "running"),
                "message": "Look for devices is already running.",
            }
        job_id = uuid.uuid4().hex[:12]
        _scan_job = {
            "id": job_id,
            "status": "pending",
            "started_at": time.time(),
            "finished_at": None,
            "error": None,
            "devices": [],
            "interviewed": [],
            "message": "Looking for devices…",
        }
    threading.Thread(
        target=_scan_worker,
        args=(job_id,),
        daemon=True,
        name=f"matter-scan-{job_id}",
    ).start()
    return {
        "ok": True,
        "job_id": job_id,
        "status": "pending",
        "message": "Looking for devices…",
    }


def maybe_scan_new_endpoints() -> None:
    global _scan_due_at
    now = time.time()
    if _scan_due_at <= 0:
        _scan_due_at = now + FIRST_SCAN_DELAY_S
        return
    if now < _scan_due_at or poll_paused():
        return
    _scan_due_at = now + SCAN_INTERVAL_S
    try:
        scan_existing_nodes(force=False)
    except Exception as exc:  # noqa: BLE001
        print(f"matter endpoint scan failed: {exc}", flush=True)


def start_state_poll() -> None:
    global _state_poll_started
    if _state_poll_started:
        return
    _state_poll_started = True

    def loop() -> None:
        global _light_poll_at, _occ_poll_at, _contact_poll_at, _climate_poll_at
        global _plug_power_at, _plug_power_off_at
        while True:
            try:
                # Listen dump can take tens of seconds on a Hue Bridge. Do not
                # wait for it here or Apple Home On/Off never gets polled.
                # A pairing job or a light tap owns the Matter server until it
                # finishes; another colour read piled on top is what made taps
                # time out after the Pi had been up for a while.
                if poll_paused():
                    time.sleep(0.4)
                    continue
                kick_listening()
                # Subscriptions already push On/Off. Reading the whole house
                # on every pass is what made the panel abort and then stop loading.
                now = time.time()
                # Meter reads go first so a Hue Bridge colour poll cannot freeze watts.
                if now >= _plug_power_at:
                    poll_plug_power(True)
                    _plug_power_at = time.time() + PLUG_POWER_ON_S
                if now >= _plug_power_off_at:
                    poll_plug_power(False)
                    _plug_power_off_at = time.time() + PLUG_POWER_OFF_S
                if now >= _light_poll_at:
                    poll_light_attributes()
                    gap = LIGHT_POLL_LISTEN_S if _listening else LIGHT_POLL_FALLBACK_S
                    _light_poll_at = time.time() + gap
                poll_vacuum_attributes()
                if now >= _occ_poll_at:
                    poll_occupancy_attributes()
                    _occ_poll_at = time.time() + OCC_POLL_INTERVAL_S
                if now >= _contact_poll_at:
                    poll_contact_attributes()
                    _contact_poll_at = time.time() + CONTACT_POLL_INTERVAL_S
                if now >= _climate_poll_at:
                    poll_climate_attributes()
                    _climate_poll_at = time.time() + CLIMATE_POLL_INTERVAL_S
                expire_stale_motion()
                # Passive get_nodes only while a post-restart Hue watch is armed.
                # Do not auto-interview — that thrash was today's regression.
                maybe_watch_hue_subscriptions()
                maybe_scan_new_endpoints()
            except Exception as exc:  # noqa: BLE001
                print(f"matter state poll failed: {exc}", flush=True)
                reset_ws(POLL_CHANNEL)
            time.sleep(3.0)

    threading.Thread(target=loop, daemon=True).start()


def collect_nodes(quick: bool = True) -> tuple[list[dict[str, Any]], dict[str, Any]]:
    start_background_recover()
    info: dict[str, Any] = {
        "source": "",
        "storage_files": [p.name for p in storage_json_files()],
        "storage_nodes": 0,
        "hint": "",
        "recover": "",
    }
    disk = nodes_from_disk()
    info["storage_nodes"] = len(disk)
    if quick and disk:
        info["source"] = "disk"
        return disk, info
    rpc = matter_rpc("get_nodes", timeout=15.0 if quick else 45.0, channel=CMD_CHANNEL)
    nodes = nodes_from_result(rpc.get("result")) if rpc.get("ok") else []
    if nodes:
        info["source"] = "live"
    if not nodes and disk:
        nodes = disk
        info["source"] = "disk"
    if not quick and not nodes:
        try:
            ensure_listening()
        except Exception as exc:  # noqa: BLE001
            print(f"matter listen during collect failed: {exc}", flush=True)
        if not nodes and disk:
            nodes = disk
            info["source"] = "disk"
        if nodes and not flatten_nodes(nodes):
            for node in nodes:
                try:
                    node_id = int(node.get("node_id") or node.get("nodeId") or 0)
                except (TypeError, ValueError):
                    node_id = 0
                if node_id > 0:
                    matter_rpc("interview_node", {"node_id": node_id}, timeout=40.0, channel=CMD_CHANNEL)
            rpc = matter_rpc("get_nodes", timeout=45.0, channel=CMD_CHANNEL)
            if rpc.get("ok"):
                interviewed = nodes_from_result(rpc.get("result"))
                if interviewed:
                    nodes = interviewed
                    info["source"] = "interview"
    if not nodes:
        info["hint"] = (
            "The Matter fabric on this Pi has no saved nodes. "
            "Add the Hue Bridge pairing code once (Hue app → Settings → Smart Home → Matter). "
            "Room names and scenes are still saved."
        )
    return nodes, info


def shared_matter_container() -> str | None:
    inspect = run_docker(["inspect", "-f", "{{.Id}}", SHARED_MATTER_NAME], timeout=8.0)
    if inspect.returncode == 0 and (inspect.stdout or "").strip():
        return SHARED_MATTER_NAME
    return None


def prefer_shared_matter_server() -> None:
    """Home Assistant's matter-server already owns the working Hue fabric. Do not steal 5580."""
    global _preferred_shared
    if _preferred_shared:
        return
    shared = shared_matter_container()
    if not shared:
        return
    _preferred_shared = True
    yarbo = run_docker(["inspect", "-f", "{{.State.Running}}", DOCKER_NAME], timeout=8.0)
    if yarbo.returncode == 0 and (yarbo.stdout or "").strip().lower() == "true":
        print(
            "matter: stopping yarbo-matter-server so Home Assistant can keep port 5580",
            flush=True,
        )
        run_docker(["stop", DOCKER_NAME], timeout=25.0)
        reset_ws()
    run_docker(["start", shared], timeout=25.0)
    wait_matter_port(35.0)


def ensure_matter_server(*, deadline: float | None = None) -> str | None:
    global _started_docker
    if matter_port_up():
        return None
    # Hue taps pass a short deadline — never start Docker on that path.
    if deadline is not None:
        return (
            "Matter server is not ready. Open Settings → Home and tap Set up Matter server."
        )
    prefer_shared_matter_server()
    if matter_port_up():
        return None

    got_start = _start_lock.acquire(timeout=2.0)
    if not got_start:
        return "Matter server is busy starting — try again"
    try:
        sock = socket.socket()
        sock.settimeout(0.4)
        try:
            sock.connect((HOST, SERVER_PORT))
            return None
        except OSError:
            pass
        finally:
            sock.close()

        docker = docker_bin()
        if docker is None:
            return (
                "Matter server is not ready. Open Settings → Home and tap Set up Matter server. "
                "A Raspberry Pi panel update installs Docker and the server automatically."
            )
        STORAGE.mkdir(parents=True, exist_ok=True)
        ensure_ipv6_default_route()
        inspect = run_docker(["inspect", "-f", "{{.State.Running}}", DOCKER_NAME])
        if inspect.returncode == 0:
            running = (inspect.stdout or "").strip().lower() == "true"
            if not running:
                run_docker(["start", DOCKER_NAME])
        else:
            run_docker(matter_container_args())
        _started_docker = True
        wait_until = time.time() + 25
        while time.time() < wait_until:
            probe = socket.socket()
            probe.settimeout(0.4)
            try:
                probe.connect((HOST, SERVER_PORT))
                return None
            except OSError:
                time.sleep(0.5)
            finally:
                probe.close()
        return (
            "Started the Matter Docker container, but it is not listening yet. "
            "Wait a minute, or tap Set up Matter server in Settings → Home."
        )
    finally:
        _start_lock.release()


def _channel_name(channel: str | None) -> str:
    if channel in (LISTEN_CHANNEL, POLL_CHANNEL, CMD_CHANNEL):
        return str(channel)
    return CMD_CHANNEL


def connected_ws(channel: str = CMD_CHANNEL, *, deadline: float | None = None) -> MatterWs:
    channel = _channel_name(channel)
    existing = _ws_slots.get(channel)
    if existing is not None:
        return existing
    lock = _ws_connect_locks[channel]
    # Hue taps must not block forever while another thread reconnects CMD.
    wait_for = 2.0
    if deadline is not None:
        wait_for = min(wait_for, max(0.05, float(deadline) - time.time()))
    if not lock.acquire(timeout=wait_for):
        raise RuntimeError("Matter server is busy — try again")
    try:
        existing = _ws_slots.get(channel)
        if existing is not None:
            return existing
        if deadline is not None and time.time() >= deadline:
            raise RuntimeError("Matter server timed out")
        err = ensure_matter_server(deadline=deadline)
        if err:
            raise RuntimeError(err)
        if deadline is not None and time.time() >= deadline:
            raise RuntimeError("Matter server timed out")
        client = ws_connect()
        _ws_slots[channel] = client
        start_recv_loop(channel)
        return client
    finally:
        lock.release()


def fail_pending(error: str, channel: str | None = None) -> None:
    with _pending_lock:
        if channel is None:
            waiters = list(_pending.values())
            _pending.clear()
        else:
            waiters = []
            for mid, waiter in list(_pending.items()):
                if waiter.get("channel") == channel:
                    waiters.append(waiter)
                    _pending.pop(mid, None)
    for waiter in waiters:
        waiter["error"] = error
        waiter["event"].set()


def reset_ws(channel: str | None = None) -> None:
    global _listening
    names = [_channel_name(channel)] if channel else [CMD_CHANNEL, LISTEN_CHANNEL, POLL_CHANNEL]
    if LISTEN_CHANNEL in names:
        _listening = False
    for name in names:
        client = _ws_slots.get(name)
        _ws_slots[name] = None
        if client is not None:
            try:
                client.sock.close()
            except OSError:
                pass
        fail_pending("Matter server unavailable", name)


def start_recv_loop(channel: str) -> None:
    channel = _channel_name(channel)
    if _recv_started.get(channel):
        return
    _recv_started[channel] = True

    def loop() -> None:
        while True:
            client = _ws_slots.get(channel)
            if client is None:
                time.sleep(0.15)
                continue
            try:
                if _ws_slots.get(channel) is not client:
                    time.sleep(0.05)
                    continue
                msg = client.recv_json(1.0)
            except Exception:  # noqa: BLE001
                if _ws_slots.get(channel) is client:
                    reset_ws(channel)
                time.sleep(0.4)
                continue
            if _ws_slots.get(channel) is not client:
                continue
            if msg is None:
                if _ws_slots.get(channel) is client:
                    try:
                        client.sock.getpeername()
                    except OSError:
                        reset_ws(channel)
                continue
            ingest_ws_message(msg)
            mid = str(msg.get("message_id") or "")
            if mid == "":
                continue
            with _pending_lock:
                waiter = _pending.get(mid)
            if waiter is not None:
                waiter["msg"] = msg
                waiter["event"].set()

    threading.Thread(target=loop, daemon=True, name=f"matter-recv-{channel}").start()


def kick_listening() -> None:
    global _listen_starting
    if _listening and _ws_slots.get(LISTEN_CHANNEL) is not None:
        return
    # When Matter Docker is missing/down, avoid hammering every state-poll tick
    # (was flooding matter-agent.log and burning CPU on "not ready").
    if time.time() < _listen_backoff_until:
        return
    with _listen_start_lock:
        if _listening and _ws_slots.get(LISTEN_CHANNEL) is not None:
            return
        if _listen_starting:
            return
        _listen_starting = True
    threading.Thread(target=_listen_worker, daemon=True).start()


def _listen_worker() -> None:
    global _listen_starting, _listen_fail_streak, _listen_backoff_until
    try:
        ensure_listening()
        _listen_fail_streak = 0
        _listen_backoff_until = 0.0
    except Exception as exc:  # noqa: BLE001
        print(f"matter listen failed: {exc}", flush=True)
        reset_ws(LISTEN_CHANNEL)
        _listen_fail_streak = min(8, _listen_fail_streak + 1)
        delay = min(60.0, float(2 ** _listen_fail_streak))
        _listen_backoff_until = time.time() + delay
    finally:
        with _listen_start_lock:
            _listen_starting = False


def ensure_listening() -> None:
    global _listening
    with _listen_lock:
        if _listening and _ws_slots.get(LISTEN_CHANNEL) is not None:
            return
        connected_ws(LISTEN_CHANNEL)
        rpc = matter_rpc("start_listening", timeout=45.0, channel=LISTEN_CHANNEL, listen=False)
        if not rpc.get("ok"):
            reset_ws(LISTEN_CHANNEL)
            raise RuntimeError(str(rpc.get("error") or "Matter listen failed"))
        devices = flatten_nodes(nodes_from_result(rpc.get("result")))
        remember_live_devices(devices)
        _listening = True


def matter_rpc(
    command: str,
    args: dict[str, Any] | None = None,
    timeout: float = 20.0,
    channel: str = CMD_CHANNEL,
    listen: bool = True,
    retries: int = 2,
    deadline: float | None = None,
    *,
    reset_on_timeout: bool = True,
) -> dict[str, Any]:
    if command == "start_listening":
        channel = LISTEN_CHANNEL
        listen = False
    else:
        channel = _channel_name(channel)
        if channel == LISTEN_CHANNEL and command != "start_listening":
            channel = CMD_CHANNEL
    payload: dict[str, Any] = {"command": command}
    if args:
        payload["args"] = args
    last_err: Exception | str | None = None
    attempt_count = max(1, int(retries))

    def _maybe_reset() -> None:
        if not reset_on_timeout:
            return
        with _pending_lock:
            busy = any(w.get("channel") == channel for w in _pending.values())
        if not busy:
            reset_ws(channel)

    for attempt in range(attempt_count):
        if deadline is not None:
            remain = float(deadline) - time.time()
            if remain <= 0.05:
                return {"ok": False, "error": "Matter server timed out"}
            attempt_timeout = min(float(timeout), remain)
        else:
            attempt_timeout = float(timeout)
        message_id = uuid.uuid4().hex[:12]
        payload["message_id"] = message_id
        waiter: dict[str, Any] = {
            "event": threading.Event(),
            "msg": None,
            "error": None,
            "channel": channel,
        }
        lock = _ws_send_locks[channel]
        got_lock = False
        try:
            if listen:
                kick_listening()
            client = connected_ws(channel, deadline=deadline)
            with _pending_lock:
                _pending[message_id] = waiter
            # Wedged CMD peers used to hold this lock through an 8s sendall, and
            # the next Spot tap blocked with no timeout → PHP Matter command timed out.
            lock_wait = min(1.0, max(0.05, attempt_timeout))
            got_lock = lock.acquire(timeout=lock_wait)
            if not got_lock:
                with _pending_lock:
                    _pending.pop(message_id, None)
                return {"ok": False, "error": "Matter server is busy — try again"}
            try:
                client.send_json(payload)
            finally:
                lock.release()
                got_lock = False
            wait_for = attempt_timeout
            if deadline is not None:
                wait_for = min(wait_for, max(0.05, float(deadline) - time.time()))
            if not waiter["event"].wait(wait_for):
                last_err = "Matter server timed out"
                with _pending_lock:
                    _pending.pop(message_id, None)
                # Hue Bridged On/Off: do not tear CMD down on the first miss —
                # quiet retry used to reconnect cold and toast (13:150 On) again.
                _maybe_reset()
                continue
            with _pending_lock:
                _pending.pop(message_id, None)
            if waiter.get("error"):
                last_err = str(waiter["error"])
                if attempt == 0:
                    _maybe_reset()
                continue
            msg = waiter.get("msg")
            if not isinstance(msg, dict):
                last_err = "Matter server unavailable"
                _maybe_reset()
                continue
            if "error_code" in msg or "error" in msg:
                return {"ok": False, "error": format_matter_rpc_error(msg)}
            return {"ok": True, "result": msg.get("result")}
        except Exception as exc:  # noqa: BLE001
            last_err = exc
            with _pending_lock:
                _pending.pop(message_id, None)
            _maybe_reset()
        finally:
            if got_lock:
                try:
                    lock.release()
                except RuntimeError:
                    pass
    return {"ok": False, "error": str(last_err) if last_err else "Matter server unavailable"}


def parse_attribute_event(data: Any) -> tuple[int, str, Any] | None:
    node_id = 0
    path = ""
    value: Any = None
    if isinstance(data, dict):
        try:
            node_id = int(data.get("node_id") or data.get("nodeId") or 0)
        except (TypeError, ValueError):
            node_id = 0
        path = str(data.get("attribute_path") or data.get("path") or data.get("attributePath") or "")
        value = data.get("value")
        if "new_value" in data:
            value = data.get("new_value")
    elif isinstance(data, (list, tuple)) and len(data) >= 3:
        try:
            node_id = int(data[0] or 0)
        except (TypeError, ValueError):
            node_id = 0
        path = str(data[1] or "")
        value = data[2]
    else:
        return None
    if isinstance(data, dict) and path == "":
        try:
            endpoint = int(data.get("endpoint") or data.get("endpoint_id") or 0)
            cluster = int(data.get("cluster") or data.get("cluster_id") or 0)
            attr = int(data.get("attribute") or data.get("attribute_id") or 0)
        except (TypeError, ValueError):
            endpoint = cluster = attr = 0
        if endpoint > 0:
            path = f"{endpoint}/{cluster}/{attr}"
    if node_id <= 0 or path == "":
        return None
    return node_id, path, value


def attr_path_parts(path: str) -> tuple[int, int, int] | None:
    nums: list[int] = []
    for part in str(path).replace(".", "/").split("/"):
        part = part.strip()
        if part == "":
            continue
        try:
            nums.append(int(part))
        except ValueError:
            return None
    if len(nums) >= 4:
        return nums[-3], nums[-2], nums[-1]
    if len(nums) >= 3:
        return nums[0], nums[1], nums[2]
    return None


def event_number(value: Any) -> float | None:
    if value is None or isinstance(value, bool):
        return None
    if isinstance(value, (int, float)):
        return float(value)
    if isinstance(value, str):
        try:
            return float(value.strip())
        except ValueError:
            return None
    if isinstance(value, dict):
        for key in ("value", "Value", "current_level", "CurrentLevel", 0, "0"):
            if key in value:
                found = event_number(value[key])
                if found is not None:
                    return found
        return None
    if isinstance(value, (list, tuple)) and value:
        return event_number(value[0])
    return None


def live_device_snapshot(device_id: str) -> dict[str, Any]:
    with _live_lock:
        for row in _live_devices:
            if str(row.get("id") or "") == device_id:
                return dict(row)
    return {"id": device_id}


def color_hex_from_row(row: dict[str, Any]) -> str | None:
    mode_raw = row.get("_color_mode")
    try:
        mode = int(mode_raw) if mode_raw is not None else None
    except (TypeError, ValueError):
        mode = None
    hue = row.get("_hue_254")
    sat = row.get("_sat_254")
    if hue is None and row.get("hue") is not None:
        try:
            hue = float(row["hue"]) * 254 / 360
        except (TypeError, ValueError):
            hue = None
    if sat is None and row.get("saturation") is not None:
        try:
            sat = float(row["saturation"]) * 254 / 100
        except (TypeError, ValueError):
            sat = None
    x = row.get("_color_x")
    y = row.get("_color_y")
    mireds = row.get("_mireds")
    kelvin: int | None = None
    if mireds is not None:
        kelvin = mireds_to_kelvin(mireds)
    elif row.get("color_temp") is not None:
        try:
            kelvin = int(row["color_temp"])
        except (TypeError, ValueError):
            kelvin = None
    if mode in (0, 3) and hue is not None and sat is not None:
        return hs_to_hex(hue, sat)
    if mode == 1 and x is not None and y is not None:
        return xy_to_hex(x, y)
    if mode == 2 and kelvin is not None:
        return kelvin_to_hex(kelvin)
    if hue is not None and sat is not None:
        return hs_to_hex(hue, sat)
    if x is not None and y is not None:
        return xy_to_hex(x, y)
    if kelvin is not None:
        return kelvin_to_hex(kelvin)
    return None


def apply_color_attribute(device_id: str, attr: int, value: Any) -> dict[str, Any]:
    fields: dict[str, Any] = {}
    number = event_number(value)
    if attr == ATTR_CURRENT_HUE and number is not None:
        fields["_hue_254"] = number
        fields["hue"] = clamp_int(number * 360 / 254, 0, 360)
    elif attr == ATTR_ENHANCED_CURRENT_HUE and number is not None:
        hue_254 = number / 256.0
        fields["_hue_254"] = hue_254
        fields["hue"] = clamp_int(hue_254 * 360 / 254, 0, 360)
    elif attr == ATTR_CURRENT_SATURATION and number is not None:
        fields["_sat_254"] = number
        fields["saturation"] = clamp_int(number * 100 / 254, 0, 100)
    elif attr == ATTR_CURRENT_X and number is not None:
        fields["_color_x"] = number
    elif attr == ATTR_CURRENT_Y and number is not None:
        fields["_color_y"] = number
    elif attr == ATTR_COLOR_TEMP_MIREDS and number is not None:
        fields["_mireds"] = number
        fields["color_temp"] = mireds_to_kelvin(number)
    elif attr in (ATTR_COLOR_MODE, ATTR_ENHANCED_COLOR_MODE) and number is not None:
        fields["_color_mode"] = int(number)
    if not fields:
        return fields
    merged = live_device_snapshot(device_id)
    merged.update(fields)
    hex_s = color_hex_from_row(merged)
    if hex_s:
        fields["color_hex"] = hex_s
    return fields


def apply_attribute_event(data: Any) -> None:
    global _plug_power_off_at
    parsed = parse_attribute_event(data)
    if parsed is None:
        return
    node_id, path, value = parsed
    parts = attr_path_parts(path)
    if parts is None:
        return
    endpoint, cluster, attr = parts
    device_id = f"{node_id}:{endpoint}"
    if cluster in (TEMP_MEASUREMENT, HUMIDITY_MEASUREMENT):
        device_id = climate_canonical_id(node_id, endpoint, device_id)
    if cluster in (THERMOSTAT, TEMP_MEASUREMENT) and live_row(device_id) is None:
        for row in current_live_devices():
            if not isinstance(row, dict):
                continue
            if str(row.get("kind") or "") != "heater":
                continue
            try:
                nid = int(row.get("node_id") or 0)
            except (TypeError, ValueError):
                nid = 0
            if nid == node_id or str(row.get("id") or "").startswith(f"{node_id}:"):
                device_id = str(row.get("id") or device_id)
                break
    fields: dict[str, Any] = {}
    if cluster == ON_OFF and attr == ATTR_ON_OFF:
        read_on = attr_bool(value)
        # Scene/automation Then On can land while Hue's OnOff attribute still
        # reads Off for a few seconds. Background POLL must not wipe the tile;
        # live subscription pushes still apply (not _reading_poll).
        if _reading_poll and command_intent_blocks_poll(device_id, bool(read_on)):
            return
        fields["on"] = read_on
        fields["has_on_off"] = True
    elif cluster == THERMOSTAT and attr == ATTR_LOCAL_TEMPERATURE:
        fields["local_temperature"] = matter_celsius(value)
    elif cluster == THERMOSTAT and attr == ATTR_OCCUPIED_HEATING_SETPOINT:
        fields["heating_setpoint"] = matter_celsius(value)
    elif cluster == THERMOSTAT and attr == ATTR_SYSTEM_MODE:
        on_mode = system_mode_is_on(value)
        if on_mode is not None:
            fields["on"] = on_mode
            fields["system_mode"] = int(event_number(value) or 0)
    elif cluster == TEMP_MEASUREMENT and attr == ATTR_MEASURED_TEMP:
        celsius = matter_celsius(value)
        # A poll of an endpoint without a temperature cluster, or an invalid
        # reading, must not wipe a temperature already on the row.
        if celsius is None:
            return
        fields["local_temperature"] = celsius
        fields["temperature"] = celsius
    elif cluster == HUMIDITY_MEASUREMENT and attr == ATTR_MEASURED_HUMIDITY:
        parsed_humidity = matter_humidity_percent(value)
        # A null reading must not wipe a humidity value already on the row.
        if parsed_humidity is None:
            return
        fields["humidity"] = parsed_humidity
    elif cluster == BOOLEAN_STATE and attr == ATTR_BOOL_STATE_VALUE:
        opened = contact_state_is_open(value)
        if opened is None:
            return
        fields["has_open"] = True
        fields["open"] = opened
        fields["on"] = opened
    elif cluster == OCCUPANCY_SENSING and attr == ATTR_PIR_OCCUPIED_TO_UNOCCUPIED:
        seconds = event_number(value)
        if seconds is None:
            return
        fields["motion_hold"] = max(30, min(600, int(seconds)))
    elif cluster == OCCUPANCY_SENSING and attr == ATTR_OCCUPANCY:
        occupied = matter_occupancy_occupied(value)
        if occupied is None:
            return
        already = (live_row(device_id) or {}).get("motion") is True
        # A background read of the cached occupied bit is not a person walking in.
        # A pushed report is. Repeat occupied while the tile is already on does
        # not start the light automation again.
        if occupied and _reading_poll and device_id not in _occupancy_idle:
            return
        if occupied and already:
            return
        fields["has_motion"] = True
        fields["motion"] = occupied
        fields["on"] = occupied
        if occupied:
            _occupancy_idle.discard(device_id)
            fields["motion_at"] = int(time.time())
        else:
            _occupancy_idle.add(device_id)
    elif cluster == ELECTRICAL_POWER and attr in (
        ATTR_ACTIVE_POWER,
        ATTR_VOLTAGE,
        ATTR_ACTIVE_CURRENT,
        ATTR_RMS_VOLTAGE,
        ATTR_RMS_CURRENT,
    ):
        device_id = electrical_live_device_id(node_id, device_id)
        if attr == ATTR_ACTIVE_POWER:
            fields["power_w"] = matter_power_watts(value)
        elif attr in (ATTR_RMS_VOLTAGE, ATTR_VOLTAGE):
            fields["voltage_v"] = matter_millivolts_to_volts(value)
        elif attr in (ATTR_RMS_CURRENT, ATTR_ACTIVE_CURRENT):
            fields["current_a"] = matter_milliamps_to_amps(value)
    elif cluster == ELECTRICAL_MEASUREMENT and attr == ATTR_LEGACY_ACTIVE_POWER:
        number = event_number(value)
        if number is not None:
            fields["power_w"] = round(float(number) / 10.0, 1)
    elif cluster == LEVEL_CONTROL and attr == ATTR_CURRENT_LEVEL:
        level = event_number(value)
        if level is None:
            return
        # Hue keeps CurrentLevel at the last brightness while Off. Never infer On from it.
        fields["brightness"] = max(0, min(100, int(round(level * 100 / 254)))) if level else 0
        live = live_device_snapshot(device_id)
        if not _row_looks_switch(live):
            fields["dimmable"] = True
            fields["has_on_off"] = True
    elif cluster == COLOR_CONTROL:
        live = live_device_snapshot(device_id)
        if _row_looks_switch(live):
            fields = {}
        else:
            fields = apply_color_attribute(device_id, attr, value)
            if attr in (ATTR_CURRENT_HUE, ATTR_CURRENT_SATURATION, ATTR_ENHANCED_CURRENT_HUE):
                fields["color_hs"] = True
                fields["colorable"] = True
            elif attr in (ATTR_CURRENT_X, ATTR_CURRENT_Y):
                fields["color_xy"] = True
                fields["colorable"] = True
            elif attr == ATTR_COLOR_TEMP_MIREDS:
                fields["color_ct"] = True
            elif attr == ATTR_COLOR_CAPABILITIES:
                cap_bits = int(event_number(value) or 0)
                if cap_bits & (COLOR_CAP_HS | COLOR_CAP_EHUE):
                    fields["color_hs"] = True
                    fields["colorable"] = True
                if cap_bits & COLOR_CAP_XY:
                    fields["color_xy"] = True
                    fields["colorable"] = True
                if cap_bits & COLOR_CAP_CT:
                    fields["color_ct"] = True
    elif cluster == RVC_OPERATIONAL and attr == ATTR_OPERATIONAL_STATE:
        fields.update(vacuum_runtime_fields(device_id, {"vacuum_op": int(event_number(value) or 0)}))
    elif cluster == RVC_OPERATIONAL and attr == ATTR_OPERATIONAL_ERROR:
        fields.update(vacuum_runtime_fields(device_id, {"vacuum_error": parse_operational_error(value)}))
    elif cluster == RVC_RUN and attr == ATTR_CURRENT_MODE:
        fields.update(vacuum_runtime_fields(device_id, {"vacuum_run_mode": int(event_number(value) or 0)}))
    elif cluster == POWER_SOURCE and attr in (ATTR_BAT_PERCENT_REMAINING, ATTR_BAT_CHARGE_STATE):
        vac_id = vacuum_live_id(node_id, device_id)
        if not vac_id:
            return
        device_id = vac_id
        live = live_row(device_id) or {}
        try:
            percent = int(live["vacuum_battery"]) if live.get("vacuum_battery") is not None else None
        except (TypeError, ValueError):
            percent = None
        extra: dict[str, Any] = {}
        if attr == ATTR_BAT_PERCENT_REMAINING:
            percent = decode_bat_percent(value)
            if percent is None:
                return
            extra["vacuum_battery"] = percent
            extra["vacuum_charge_complete"] = charge_is_complete(None, percent)
        else:
            raw = event_number(value)
            if raw is None:
                return
            extra["vacuum_charge_state"] = int(raw)
            extra["vacuum_charge_complete"] = charge_is_complete(int(raw), percent)
        fields.update(vacuum_runtime_fields(device_id, extra))
    elif cluster == RVC_CLEAN and attr == ATTR_CURRENT_MODE:
        fields.update(vacuum_runtime_fields(device_id, {"vacuum_clean_mode": int(event_number(value) or 0)}))
    elif cluster == SERVICE_AREA and attr == ATTR_SELECTED_AREAS:
        fields["selected_areas"] = parse_selected_areas(value)
    if fields:
        if any(
            k in fields
            for k in (
                "temperature",
                "humidity",
                "open",
                "has_open",
                "motion",
                "has_motion",
                "local_temperature",
            )
        ):
            live = live_row(device_id) or {}
            merged = {**live, **fields}
            open_val = merged.get("open")
            motion_val = merged.get("motion")
            has_motion = bool(merged.get("has_motion")) or motion_val is not None
            parts: list[str] = []
            if open_val is True:
                parts.append("Open")
            elif open_val is False:
                parts.append("Closed")
            if motion_val is True:
                parts.append("Motion")
            temp = merged.get("temperature")
            if temp is None:
                temp = merged.get("local_temperature")
            if temp is not None:
                parts.append(f"{temp}°")
            hum = merged.get("humidity")
            if hum is not None:
                try:
                    parts.append(f"{int(round(float(hum)))}% RH")
                except (TypeError, ValueError):
                    pass
            if not parts and has_motion and motion_val is False:
                parts.append("OK")
            if parts:
                fields["status"] = " · ".join(parts)
        if "power_w" in fields or "voltage_v" in fields or "current_a" in fields:
            fields = reconcile_plug_meter_fields(device_id, fields)
            fields["_meter_at"] = time.time()
            note_motor_high_power(device_id, fields.get("power_w"))
            maybe_motor_pending_off(
                device_id,
                fields.get("power_w"),
                fields.get("current_a"),
                fields.get("voltage_v"),
            )
        was_on = None
        if "on" in fields:
            fields["_on_at"] = time.time()
            live_before = live_row(device_id) or {}
            was_on = bool(live_before.get("on"))
        patch_live_device(device_id, fields)
        if "temperature" in fields or "humidity" in fields:
            coalesce_live_climate()
        if "on" in fields and was_on is True and fields.get("on") is False:
            # Read watts soon so an Off tile does not keep the last running load.
            _plug_power_off_at = 0.0
            maybe_motor_mode_reon(device_id, False)


def merge_live_nodes(nodes: list[dict[str, Any]]) -> None:
    devices = flatten_nodes(nodes)
    if not devices:
        return
    with _live_lock:
        by_id = {str(row.get("id") or ""): dict(row) for row in _live_devices if isinstance(row, dict)}
        for row in devices:
            if not isinstance(row, dict):
                continue
            device_id = str(row.get("id") or "")
            if device_id == "":
                continue
            prev = by_id.get(device_id, {})
            merged = dict(prev)
            merged.update(row)
            by_id[device_id] = stabilize_motion(prev or None, merged)
        merged_rows = merge_split_climate_sensors(list(by_id.values()))
        _live_devices.clear()
        _live_devices.extend(merged_rows)
        index_climate_aliases(list(_live_devices))


SWITCH_CLUSTER = 59
_button_recent: dict[str, tuple[float, str]] = {}


def button_gesture(event_id: int, data: Any) -> str | None:
    """Map a Matter Switch cluster event to press, double, or hold."""
    count = 1
    if isinstance(data, dict):
        for key in ("totalNumberOfPressesCounted", "TotalNumberOfPressesCounted", "1", 1):
            if key in data and data[key] is not None:
                try:
                    count = int(data[key])
                except (TypeError, ValueError):
                    count = 1
                break
    if event_id == 2:
        return "hold"
    if event_id == 3:
        return "press"
    if event_id in (5, 6):
        return "double" if count >= 2 else "press"
    return None


def note_button_press(device_id: str, gesture: str) -> None:
    now = time.time()
    recent = _button_recent.get(device_id)
    if gesture == "press" and recent and now - recent[0] < 1.2 and recent[1] in ("double", "hold"):
        return
    _button_recent[device_id] = (now, gesture)
    stamp = int(now)
    patch_live_device(device_id, {"press_gesture": gesture, "press_at": stamp, "kind": "button"})
    path = ROOT / "data" / "button-press.json"
    try:
        blob = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, UnicodeDecodeError, json.JSONDecodeError):
        blob = {}
    if not isinstance(blob, dict):
        blob = {}
    blob[device_id] = {"gesture": gesture, "at": stamp}
    try:
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(json.dumps(blob) + "\n", encoding="utf-8")
    except OSError:
        pass


def apply_node_event(data: Any) -> None:
    if not isinstance(data, dict):
        return
    try:
        cluster = int(data.get("cluster_id") or data.get("clusterId") or 0)
        event_id = int(data.get("event_id") or data.get("eventId") or 0)
        node_id = int(data.get("node_id") or data.get("nodeId") or 0)
        endpoint = int(data.get("endpoint_id") or data.get("endpointId") or data.get("endpoint") or 0)
    except (TypeError, ValueError):
        return
    if cluster != SWITCH_CLUSTER or node_id <= 0 or endpoint <= 0:
        return
    gesture = button_gesture(event_id, data.get("data"))
    if gesture is None:
        return
    note_button_press(f"{node_id}:{endpoint}", gesture)


def ingest_ws_message(msg: dict[str, Any]) -> None:
    event = str(msg.get("event") or "")
    if event == "attribute_updated":
        apply_attribute_event(msg.get("data"))
        return
    if event in ("node_event", "event"):
        apply_node_event(msg.get("data"))
        return
    if event in ("node_updated", "node_added"):
        data = msg.get("data")
        if isinstance(data, dict):
            merge_live_nodes([data])
        elif isinstance(data, list):
            merge_live_nodes([row for row in data if isinstance(row, dict)])


def looks_like_node(row: dict[str, Any]) -> bool:
    return "node_id" in row or "nodeId" in row or isinstance(row.get("attributes"), dict)


def collect_node_dicts(raw: Any, depth: int = 0) -> list[dict[str, Any]]:
    if depth > 6:
        return []
    if isinstance(raw, list):
        out: list[dict[str, Any]] = []
        for item in raw:
            out.extend(collect_node_dicts(item, depth + 1))
        return out
    if not isinstance(raw, dict):
        return []
    if looks_like_node(raw):
        return [raw]
    for key in ("nodes", "result", "data"):
        if key in raw:
            found = collect_node_dicts(raw[key], depth + 1)
            if found:
                return found
    nodeish = [v for v in raw.values() if isinstance(v, dict) and looks_like_node(v)]
    if nodeish:
        return nodeish
    out: list[dict[str, Any]] = []
    for value in raw.values():
        if isinstance(value, (dict, list)):
            out.extend(collect_node_dicts(value, depth + 1))
    return out


def nodes_from_result(raw: Any) -> list[dict[str, Any]]:
    return collect_node_dicts(raw)


def endpoint_ids(attributes: dict[str, Any]) -> set[int]:
    out: set[int] = set()
    for key in attributes:
        parsed = parse_attr_path(key)
        if parsed is not None:
            out.add(parsed[0])
            continue
        try:
            out.add(int(str(key).split("/", 1)[0], 0))
        except ValueError:
            continue
    return out


def device_type_id(item: Any) -> int | None:
    raw_id: Any = None
    if isinstance(item, (int, float)):
        raw_id = item
    elif isinstance(item, dict):
        for key in ("0", 0, "deviceType", "device_type", "DeviceType", "type"):
            if key in item:
                raw_id = item.get(key)
                break
    try:
        return int(raw_id) if raw_id is not None else None
    except (TypeError, ValueError):
        return None


def device_type_ids(types: Any) -> list[int]:
    ids: list[int] = []
    if isinstance(types, dict):
        types = types.get("value", types.get("0", [types]))
    if isinstance(types, (int, float)):
        types = [types]
    if not isinstance(types, list):
        return ids
    for item in types:
        parsed = device_type_id(item)
        if parsed is not None:
            ids.append(parsed)
    return ids


def name_looks_heater(text: str) -> bool:
    t = (text or "").lower()
    if re.search(r"\b(heater|radiator|thermostat|towel\s*rail)\b", t):
        return True
    return bool(re.search(r"\bmill\b", t) and re.search(r"\b(panel|wifi|wi-?fi|gen\s*\d)\b", t))


def name_looks_vacuum(text: str) -> bool:
    t = (text or "").lower()
    return bool(
        re.search(
            r"\b(vacuum|robot\s*vac|roborock|roomba|deebot|ecovacs|dreame|narwal|k11)\b",
            t,
        )
    )


def name_looks_switch_remote(text: str) -> bool:
    """Dimmer / tap dial / button remotes — not a switched load."""
    t = (text or "").lower()
    if not t:
        return False
    # Hue wall modules are load relays when they expose On/Off — not remotes.
    if re.search(
        r"\b(dimmer\s*switch|tap\s*dial|smart\s*button|hue\s*button)\b",
        t,
    ):
        return True
    return bool(re.search(r"\b(button|remote)\b", t) and "hue" in t)


def name_looks_switch(text: str) -> bool:
    t = (text or "").lower()
    if not t:
        return False
    if name_looks_switch_remote(t):
        return True
    if re.search(r"\bwall\s*(module|switch)\b", t):
        return True
    return bool(re.search(r"\bswitch\b", t) and not re.search(r"\b(light|lamp|bulb|spot|downlight)\b", t))


def name_looks_plug(text: str) -> bool:
    """Smart plugs often advertise as On/Off lights; GRILLPLATS/INSPELNING omit 'plug'."""
    t = (text or "").lower()
    if not t:
        return False
    if re.search(r"\b(smart\s*)?plugs?\b", t):
        return True
    if re.search(r"\b(outlet|socket)\b", t):
        return True
    # Fly Killer / Fountain omit "plug" in the Hue/Home label; GRILLPLATS/INSPELNING too.
    return bool(re.search(r"\b(grillplats|inspelning|fly\s*killer|fountain)\b", t))


def switch_row_is_load_relay(row: dict[str, Any]) -> bool:
    """On/Off switch actuators (Hue wall module) behave as plain lights.

    Custom names like Workbench still qualify when kind is already switch.
    """
    if not row.get("has_on_off"):
        return False
    text = " ".join(
        (
            str(row.get("name") or ""),
            str(row.get("product") or ""),
            str(row.get("source") or ""),
            str(row.get("vendor") or ""),
        )
    )
    if name_looks_switch_remote(text):
        return False
    if str(row.get("kind") or "").lower() == "switch":
        return True
    return name_looks_switch(text)


def classify_by_name(kind: str, *labels: str) -> str:
    text = " ".join(labels)
    if name_looks_vacuum(text):
        return "vacuum"
    if name_looks_heater(text):
        return "heater"
    if name_looks_plug(text):
        return "plug"
    if name_looks_switch(text):
        return "switch"
    return kind or "light"


def promote_switch_load_to_light(row: dict[str, Any]) -> dict[str, Any]:
    item = dict(row)
    if not switch_row_is_load_relay(item):
        return item
    item["kind"] = "light"
    item["dimmable"] = False
    item["colorable"] = False
    item["color_hs"] = False
    item["color_xy"] = False
    item["color_ct"] = False
    item["brightness"] = None
    item["color_hex"] = ""
    return item


def device_kind(types: Any) -> str:
    ids = device_type_ids(types)
    if any(i == DEVTYPE_RVC for i in ids):
        return "vacuum"
    if any(i in (DEVTYPE_THERMOSTAT, DEVTYPE_HEATING_COOLING) for i in ids):
        return "heater"
    if any(
        i in (
            DEVTYPE_TEMP_SENSOR,
            DEVTYPE_HUMIDITY_SENSOR,
            DEVTYPE_RELATIVE_HUMIDITY_SENSOR,
            DEVTYPE_CONTACT_SENSOR,
            DEVTYPE_OCCUPANCY_SENSOR,
        )
        for i in ids
    ):
        return "sensor"
    if any(i in (0x010A, 0x010B) for i in ids):
        return "plug"
    if any(i == DEVTYPE_GENERIC_SWITCH for i in ids):
        return "button"
    if any(
        i in (
            DEVTYPE_ONOFF_LIGHT_SWITCH,
            DEVTYPE_DIMMER_SWITCH,
            DEVTYPE_COLOR_DIMMER_SWITCH,
            0x010F,
        )
        for i in ids
    ):
        return "switch"
    if any(i in (0x0100, 0x0101, 0x0102, 0x010C, 0x010D) for i in ids):
        return "light"
    return "other"


def attr_str(attributes: dict[str, Any], endpoint: int, cluster: int, attr: int) -> str:
    val = attributes.get(attr_key(endpoint, cluster, attr))
    if isinstance(val, str) and val.strip():
        return val.strip()
    return ""


def label_list_text(val: Any) -> str:
    if not isinstance(val, list):
        return ""
    parts: list[str] = []
    for item in val:
        if not isinstance(item, dict):
            continue
        text = item.get("1") or item.get("value") or item.get("0") or item.get("label")
        if isinstance(text, str) and text.strip():
            parts.append(text.strip())
    return " · ".join(parts)


def endpoint_name(
    attributes: dict[str, Any],
    endpoint: int,
    vendor: str,
    product: str,
) -> str:
    for cluster in (BRIDGED_BASIC, BASIC_INFO):
        label = attr_str(attributes, endpoint, cluster, ATTR_NODE_LABEL)
        if label:
            return label[:48]
        product_ep = attr_str(attributes, endpoint, cluster, ATTR_PRODUCT_NAME)
        if product_ep:
            return product_ep[:48]
    for cluster in (FIXED_LABEL, USER_LABEL):
        listed = label_list_text(attributes.get(attr_key(endpoint, cluster, 0)))
        if listed:
            return listed[:48]
    base = product or vendor or "Device"
    return f"{base} {endpoint}"[:48]


def parse_attr_path(key: Any) -> tuple[int, int, int] | None:
    parts = str(key).replace(" ", "").split("/")
    if len(parts) < 3:
        return None
    try:
        return int(parts[0], 0), int(parts[1], 0), int(parts[2], 0)
    except ValueError:
        return None


def attr_raw(attributes: dict[str, Any], endpoint: int, cluster: int, attr: int) -> Any:
    key = attr_key(endpoint, cluster, attr)
    if key in attributes:
        return attributes[key]
    for stored, val in attributes.items():
        if parse_attr_path(stored) == (endpoint, cluster, attr):
            return val
    return None


def list_ints(val: Any) -> list[int]:
    out: list[int] = []
    if not isinstance(val, list):
        return out
    for item in val:
        raw: Any = None
        if isinstance(item, (int, float)):
            raw = item
        elif isinstance(item, dict):
            raw = item.get("0", item.get(0, item.get("value", item.get("clusterId"))))
        try:
            if raw is not None:
                out.append(int(raw))
        except (TypeError, ValueError):
            continue
    return out


def endpoint_has_cluster(attributes: dict[str, Any], endpoint: int, cluster: int) -> bool:
    for key in attributes:
        parsed = parse_attr_path(key)
        if parsed and parsed[0] == endpoint and parsed[1] == cluster:
            return True
    return cluster in list_ints(attr_raw(attributes, endpoint, DESCRIPTOR, ATTR_SERVER_LIST))


def parts_list(attributes: dict[str, Any], endpoint: int) -> list[int]:
    out: list[int] = []
    for ep in list_ints(attr_raw(attributes, endpoint, DESCRIPTOR, ATTR_PARTS_LIST)):
        if ep > 0 and ep != endpoint and ep not in out:
            out.append(ep)
    return out


def is_composed_parent(type_ids: list[int], parts: list[int]) -> bool:
    if not parts:
        return False
    return DEVTYPE_BRIDGED_NODE in type_ids or DEVTYPE_AGGREGATOR in type_ids


def bridged_parent_names(
    attributes: dict[str, Any],
    vendor: str,
    product: str,
    source: str,
) -> dict[int, str]:
    """Map lighting child endpoints to the Bridged Node name that owns them."""
    names: dict[int, str] = {}
    for endpoint in sorted(endpoint_ids(attributes)):
        if endpoint == 0:
            continue
        type_ids = device_type_ids(attr_raw(attributes, endpoint, DESCRIPTOR, ATTR_DEVICE_TYPES))
        parts = parts_list(attributes, endpoint)
        if DEVTYPE_BRIDGED_NODE not in type_ids or not parts:
            continue
        label = endpoint_name(attributes, endpoint, vendor, product)
        if not label or looks_like_leftover_hue_endpoint(label, product, source, endpoint):
            continue
        for child in parts:
            names.setdefault(child, label)
    return names


def attr_num(attributes: dict[str, Any], endpoint: int, cluster: int, attr: int) -> float | None:
    return event_number(attr_raw(attributes, endpoint, cluster, attr))


def contact_state_is_open(raw: Any) -> bool | None:
    """Contact Sensor StateValue is the contact: TRUE is closed, FALSE is open.

    MYGGBETT and PARASOLL follow that, and so does Apple Home.
    """
    if raw is None:
        return None
    return not attr_bool(raw)


def attr_bool(val: Any) -> bool:
    if val is None or val is False:
        return False
    if val is True:
        return True
    if isinstance(val, (int, float)) and not isinstance(val, bool):
        return val != 0
    if isinstance(val, str):
        s = val.strip().lower()
        if s in ("", "0", "false", "off", "no", "null", "none"):
            return False
        return s in ("1", "true", "on", "yes")
    if isinstance(val, dict):
        for key in ("value", "Value", "OnOff", "on", 0, "0"):
            if key in val:
                return attr_bool(val[key])
        return False
    if isinstance(val, (list, tuple)) and val:
        return attr_bool(val[0])
    return False


def on_off_from_read_result(values: Any, endpoint: int) -> bool | None:
    """Parse OnOff from a read_attribute result. None when the attribute is absent."""
    want = attr_key(endpoint, ON_OFF, ATTR_ON_OFF)
    if isinstance(values, dict) and "result" in values and not any(
        "/" in str(key) for key in values if key != "result"
    ):
        values = values.get("result")
    if isinstance(values, dict):
        for path, value in values.items():
            parsed = parse_attr_path(str(path))
            if parsed == (endpoint, ON_OFF, ATTR_ON_OFF) or str(path) == want:
                return attr_bool(value)
        if want in values:
            return attr_bool(values[want])
        return None
    if isinstance(values, list):
        for item in values:
            if isinstance(item, dict):
                path = str(item.get("attribute_path") or item.get("path") or "")
                if path == want or parse_attr_path(path) == (endpoint, ON_OFF, ATTR_ON_OFF):
                    if "value" in item:
                        return attr_bool(item.get("value"))
            elif isinstance(item, (list, tuple)) and len(item) >= 2:
                path = str(item[0])
                if path == want or parse_attr_path(path) == (endpoint, ON_OFF, ATTR_ON_OFF):
                    return attr_bool(item[1])
    return None


def clamp_int(value: float, lo: int, hi: int) -> int:
    return max(lo, min(hi, int(round(value))))


def hs_to_hex(hue_254: float, sat_254: float) -> str:
    h = (max(0.0, min(254.0, hue_254)) / 254.0) * 6.0
    s = max(0.0, min(254.0, sat_254)) / 254.0
    v = 1.0
    i = int(h)
    f = h - i
    p = v * (1.0 - s)
    q = v * (1.0 - f * s)
    t = v * (1.0 - (1.0 - f) * s)
    rgb = {
        0: (v, t, p),
        1: (q, v, p),
        2: (p, v, t),
        3: (p, q, v),
        4: (t, p, v),
    }.get(i % 6, (v, p, q))
    return "#{:02x}{:02x}{:02x}".format(*(clamp_int(c * 255, 0, 255) for c in rgb))


def hex_to_rgb(hex_s: str) -> tuple[int, int, int] | None:
    raw = hex_s.strip().lstrip("#")
    if len(raw) == 3:
        raw = "".join(ch * 2 for ch in raw)
    if len(raw) != 6:
        return None
    try:
        return int(raw[0:2], 16), int(raw[2:4], 16), int(raw[4:6], 16)
    except ValueError:
        return None


def hex_to_hs(hex_s: str) -> tuple[int, int] | None:
    rgb = hex_to_rgb(hex_s)
    if rgb is None:
        return None
    r, g, b = (c / 255.0 for c in rgb)
    mx, mn = max(r, g, b), min(r, g, b)
    df = mx - mn
    if df == 0:
        hue = 0.0
    elif mx == r:
        hue = (60 * ((g - b) / df) + 360) % 360
    elif mx == g:
        hue = (60 * ((b - r) / df) + 120) % 360
    else:
        hue = (60 * ((r - g) / df) + 240) % 360
    sat = 0.0 if mx == 0 else df / mx
    return clamp_int(hue * 254 / 360, 0, 254), clamp_int(sat * 254, 0, 254)


def hex_to_xy(hex_s: str) -> tuple[int, int] | None:
    rgb = hex_to_rgb(hex_s)
    if rgb is None:
        return None

    def linear(channel: int) -> float:
        c = channel / 255.0
        return ((c + 0.055) / 1.055) ** 2.4 if c > 0.04045 else c / 12.92

    red, green, blue = (linear(c) for c in rgb)
    x = red * 0.4124 + green * 0.3576 + blue * 0.1805
    y = red * 0.2126 + green * 0.7152 + blue * 0.0722
    z = red * 0.0193 + green * 0.1192 + blue * 0.9505
    total = x + y + z
    if total <= 0:
        return 19660, 19660
    return clamp_int((x / total) * 65536, 0, 65279), clamp_int((y / total) * 65536, 0, 65279)


def xy_to_hex(x_raw: float, y_raw: float) -> str:
    x = max(0.0, min(1.0, x_raw / 65536.0 if x_raw > 1.5 else x_raw))
    y = max(0.0, min(1.0, y_raw / 65536.0 if y_raw > 1.5 else y_raw))
    if y <= 0.0001:
        return "#ffffff"
    z = 1.0 - x - y
    Y = 1.0
    X = (x / y) * Y
    Z = (z / y) * Y
    r = X * 3.2406 + Y * -1.5372 + Z * -0.4986
    g = X * -0.9689 + Y * 1.8758 + Z * 0.0415
    b = X * 0.0557 + Y * -0.2040 + Z * 1.0570

    def gamma(channel: float) -> int:
        c = max(0.0, channel)
        c = 1.055 * (c ** (1 / 2.4)) - 0.055 if c > 0.0031308 else 12.92 * c
        return clamp_int(c * 255, 0, 255)

    return "#{:02x}{:02x}{:02x}".format(gamma(r), gamma(g), gamma(b))


def mireds_to_kelvin(mireds: float) -> int:
    if mireds <= 0:
        return 2700
    return clamp_int(1_000_000 / mireds, 1500, 8000)


def kelvin_to_mireds(kelvin: int) -> int:
    k = max(1500, min(8000, kelvin))
    return clamp_int(1_000_000 / k, 1, 1000)


def kelvin_to_hex(kelvin: int) -> str:
    # Approximate black-body for the UI swatch; not a photometric conversion.
    k = max(1000, min(12000, kelvin)) / 100.0
    if k <= 66:
        r = 255
        g = clamp_int(99.4705 * (k ** 0.5) - 161.1196, 0, 255)
        b = 0 if k <= 19 else clamp_int(138.5177 * ((k - 10) ** 0.5) - 305.0448, 0, 255)
    else:
        r = clamp_int(329.6987 * ((k - 60) ** -0.1332), 0, 255)
        g = clamp_int(288.1222 * ((k - 60) ** -0.0755), 0, 255)
        b = 255
    return "#{:02x}{:02x}{:02x}".format(r, g, b)


def color_payload(attributes: dict[str, Any], endpoint: int, type_ids: list[int] | None = None) -> dict[str, Any]:
    type_ids = type_ids or []
    hue = attr_num(attributes, endpoint, COLOR_CONTROL, ATTR_CURRENT_HUE)
    sat = attr_num(attributes, endpoint, COLOR_CONTROL, ATTR_CURRENT_SATURATION)
    x = attr_num(attributes, endpoint, COLOR_CONTROL, ATTR_CURRENT_X)
    y = attr_num(attributes, endpoint, COLOR_CONTROL, ATTR_CURRENT_Y)
    mireds = attr_num(attributes, endpoint, COLOR_CONTROL, ATTR_COLOR_TEMP_MIREDS)
    mode = attr_num(attributes, endpoint, COLOR_CONTROL, ATTR_COLOR_MODE)
    caps = attr_num(attributes, endpoint, COLOR_CONTROL, ATTR_COLOR_CAPABILITIES)
    if caps is None:
        caps = attr_num(attributes, endpoint, COLOR_CONTROL, ATTR_FEATURE_MAP)
    ct_min = attr_num(attributes, endpoint, COLOR_CONTROL, ATTR_CT_PHYSICAL_MIN)
    ct_max = attr_num(attributes, endpoint, COLOR_CONTROL, ATTR_CT_PHYSICAL_MAX)
    cap_bits = int(caps) if caps is not None else 0
    has_cc = endpoint_has_cluster(attributes, endpoint, COLOR_CONTROL)
    extended = any(i in (DEVTYPE_COLOR_LIGHT, DEVTYPE_EXTENDED_COLOR_LIGHT) for i in type_ids)
    ct_type = DEVTYPE_CT_LIGHT in type_ids
    color_hs = bool(cap_bits & (COLOR_CAP_HS | COLOR_CAP_EHUE))
    color_xy = bool(cap_bits & COLOR_CAP_XY)
    color_ct = bool(cap_bits & COLOR_CAP_CT)
    if not (color_hs or color_xy or color_ct):
        if extended:
            color_hs = True
            color_xy = True
            color_ct = True
        elif DEVTYPE_COLOR_LIGHT in type_ids:
            color_hs = True
            color_xy = True
        elif ct_type:
            color_ct = True
        elif has_cc and (ct_min is not None or ct_max is not None) and hue is None and x is None:
            # White ambiance: Color Control is present for CT only.
            color_ct = True
    hex_s = None
    hue_deg = clamp_int((hue or 0) * 360 / 254, 0, 360) if hue is not None else None
    sat_pct = clamp_int((sat or 0) * 100 / 254, 0, 100) if sat is not None else None
    kelvin = mireds_to_kelvin(mireds) if mireds is not None else None
    if mode == 0 and hue is not None and sat is not None:
        hex_s = hs_to_hex(hue, sat)
    elif mode == 1 and x is not None and y is not None:
        hex_s = xy_to_hex(x, y)
    elif mode == 2 and kelvin is not None:
        hex_s = kelvin_to_hex(kelvin)
    elif hue is not None and sat is not None:
        hex_s = hs_to_hex(hue, sat)
    elif x is not None and y is not None:
        hex_s = xy_to_hex(x, y)
    elif kelvin is not None:
        hex_s = kelvin_to_hex(kelvin)
    return {
        "colorable": color_hs or color_xy,
        "color_hs": color_hs,
        "color_xy": color_xy,
        "color_ct": color_ct,
        "color_hex": hex_s,
        "hue": hue_deg,
        "saturation": sat_pct,
        "color_temp": kelvin,
        "color_temp_min": mireds_to_kelvin(ct_max) if ct_max else (2000 if color_ct else None),
        "color_temp_max": mireds_to_kelvin(ct_min) if ct_min else (6500 if color_ct else None),
    }


def device_command(
    node_id: int,
    endpoint: int,
    cluster: int,
    name: str,
    payload: dict[str, Any],
    *,
    timeout: float | None = None,
    deadline: float | None = None,
) -> dict[str, Any]:
    """Send a lighting/plug cluster command — same shape as the working v148 path.

    python-matter-server expects: device_command(node_id, endpoint_id, cluster 6, On/Off).
    Hue lights are Bridged Device child endpoints on the Bridge node. Keep that simple.
    """
    request_start = time.time()
    # Dual Bridge after a re-pair: Home may still address the dead node id.
    redirect = hue_bridge_replacement_fast(node_id)
    if redirect and redirect != node_id:
        try:
            persist_remapped_node(node_id, redirect)
            remap_live_device_node_ids(node_id, redirect, mark_available=True)
        except Exception as exc:  # noqa: BLE001
            print(f"matter: Hue live redirect persist failed: {exc}", flush=True)
        print(f"matter: Hue command redirect node {node_id} -> {redirect}", flush=True)
        node_id = redirect

    hue = bool(is_hue_bridge_node(node_id) or hue_bridge_replacement_fast(node_id))
    # Hue must answer under PHP's ~12s for single taps. Scene batches share one
    # deadline so light #20 is not rejected because lights #1–#19 already ate
    # a parallel waiter's 10.5s budget. Take the Bridge gate first, then CHIP.
    # Do NOT hold the gate across a whole scene wave — that made Living Room /
    # Off taps wait out PHP's 12s and toast "Matter command timed out".
    batch_end = command_batch_deadline()
    in_batch = batch_end is not None
    fire_pass = in_batch and command_batch_fire_pass()
    php_end = float(batch_end) if in_batch else (request_start + HUE_CMD_PHP_BUDGET_S)
    if fire_pass:
        chip_try = HUE_CMD_BATCH_FIRE_CHIP_TRY_S
    elif in_batch:
        chip_try = HUE_CMD_BATCH_CHIP_TRY_S
    else:
        chip_try = HUE_CMD_CHIP_TRY_S
    hue_gate: threading.Lock | None = None
    if hue:
        hue_gate = hue_bridge_cmd_gate(node_id)
        reserve = (0.2 if fire_pass else 1.0) if in_batch else HUE_CMD_CHIP_RESERVE_S
        wait_for = max(0.05, php_end - time.time() - reserve)
        if not hue_gate.acquire(timeout=wait_for):
            return {
                "ok": False,
                "error": (
                    f"Hue Bridge is busy — try again shortly "
                    f"({node_id}:{endpoint} {name}) [matter v{AGENT_VERSION}]"
                ),
            }

    try:
        if hue:
            hue_deadline = min(time.time() + chip_try, php_end)
            if deadline is not None:
                hue_deadline = min(hue_deadline, float(deadline))
        elif deadline is not None:
            hue_deadline = float(deadline)
        else:
            hue_deadline = None
        if in_batch and hue_deadline is not None:
            hue_deadline = min(hue_deadline, php_end)
        if timeout is not None:
            chip_timeout = float(timeout)
        elif fire_pass:
            chip_timeout = HUE_CMD_BATCH_FIRE_CHIP_TRY_S if hue else 1.2
        elif hue and in_batch:
            chip_timeout = 3.0
        elif hue:
            chip_timeout = 6.0
        else:
            chip_timeout = 8.0

        def tag(err: str, use: int | None = None) -> str:
            base = str(err or "Matter server timed out")
            if use is not None and ":" not in base.split(" ", 1)[0]:
                if matter_command_timed_out({"error": base}) or "busy" in base.lower():
                    base = f"{base} ({use}:{endpoint} {name})"
            if f"[matter v{AGENT_VERSION}]" not in base:
                base = f"{base} [matter v{AGENT_VERSION}]"
            return base

        def send(nid: int | None = None) -> dict[str, Any]:
            use = node_id if nid is None else nid
            if hue_deadline is not None and time.time() >= hue_deadline:
                return {"ok": False, "error": tag("Matter server timed out", use)}
            started = time.time()
            remain = chip_timeout
            if hue_deadline is not None:
                remain = min(remain, max(0.2, hue_deadline - started))
            rpc = matter_rpc(
                "device_command",
                {
                    "node_id": use,
                    "endpoint_id": endpoint,
                    "cluster_id": cluster,
                    "command_name": name,
                    "payload": payload,
                },
                timeout=remain,
                retries=1,
                listen=not hue,
                deadline=hue_deadline,
                # Keep CMD up so dispatch-level quiet retry is not a cold reconnect.
                reset_on_timeout=not hue,
            )
            elapsed = time.time() - started
            if not rpc.get("ok"):
                err = str(rpc.get("error") or "Matter server timed out")
                print(
                    f"matter: device_command {use}:{endpoint} {name} failed in {elapsed:.1f}s: {err}",
                    flush=True,
                )
                return {"ok": False, "error": tag(err, use)}
            print(
                f"matter: device_command {use}:{endpoint} {name} ok in {elapsed:.1f}s",
                flush=True,
            )
            return {"ok": True}

        def attempt(nid: int) -> dict[str, Any]:
            begin_command()
            try:
                return _invoke_send(send, nid)
            finally:
                end_command()

        slot_wait = 0.8 if hue else 1.5
        if hue_deadline is not None:
            slot_wait = min(slot_wait, max(0.05, hue_deadline - time.time()))
        # Do not burn the PHP budget waiting for a slot.
        if not _command_slots.acquire(timeout=slot_wait):
            return {"ok": False, "error": tag("Matter server is busy — try again", node_id)}
        try:
            result = attempt(node_id)
            if result.get("ok"):
                return result
            # Matter server timed out = no CHIP session / wrong Bridge — same as
            # unavailable for Hue recovery (do not interview inline; PHP has ~12s).
            if not node_unavailable(result) and not matter_command_timed_out(result):
                return result
            if not hue:
                if node_unavailable(result):
                    pass  # fall through to generic recover
                else:
                    return result
            else:
                # Listening/available Hue: do not stack interview/restart on CMD —
                # that made the next taps also miss PHP's 12s window.
                return result
        finally:
            _command_slots.release()

        # Non-Hue unavailable only.
        start_background_recover()
        return {
            "ok": False,
            "error": tag(friendly_unavailable_error(node_id, result.get("error"))),
        }
    finally:
        if hue_gate is not None:
            try:
                hue_gate.release()
            except RuntimeError:
                pass


def _endpoint_has_on_off(attributes: dict[str, Any], endpoint: int) -> bool:
    return (
        attr_raw(attributes, endpoint, ON_OFF, ATTR_ON_OFF) is not None
        or endpoint_has_cluster(attributes, endpoint, ON_OFF)
    )


def lighting_alt_endpoint(node_id: int, endpoint: int, device_id: str) -> int | None:
    """PartsList child (preferred) or same-name On/Off sibling.

    Runtime: 13:149 timed out, alt 13:150 also timed out. Same-name live
    siblings can point at the wrong bulb; PartsList is the Hue parent→child
    link. Never rewrite plugs onto light endpoints.
    """
    held = live_row(device_id) or {}
    kind = str(held.get("kind") or "").lower()
    if kind in ("plug", "relay", "vacuum", "heater", "sensor", "button", "door"):
        return None
    name = str(held.get("name") or "").strip().lower()
    attributes: dict[str, Any] = {}
    for node in nodes_from_disk():
        try:
            nid = int(node.get("node_id") or node.get("nodeId") or 0)
        except (TypeError, ValueError):
            nid = 0
        if nid != node_id:
            continue
        raw = node.get("attributes")
        if isinstance(raw, dict):
            attributes = raw
            break
    if attributes:
        parts = parts_list(attributes, endpoint)
        for child in parts:
            if not hue_bridged_endpoint_ok(child):
                continue
            if _endpoint_has_on_off(attributes, child) or endpoint_has_cluster(
                attributes, child, LEVEL_CONTROL
            ):
                return child
        my_name = (endpoint_name(attributes, endpoint, "", "") or name).strip().lower()
        parent_names = bridged_parent_names(attributes, "", "", "")
        if parent_names.get(endpoint):
            my_name = str(parent_names.get(endpoint) or my_name).strip().lower()
        for ep in sorted(endpoint_ids(attributes)):
            if ep in (0, endpoint) or not hue_bridged_endpoint_ok(ep):
                continue
            # Only siblings linked by PartsList the other way, or exact inherited name.
            child_name = endpoint_name(attributes, ep, "", "")
            inherited = parent_names.get(ep) or ""
            if inherited and (
                not child_name
                or looks_like_leftover_hue_endpoint(child_name, "", "", ep)
            ):
                child_name = inherited
            if my_name and child_name.strip().lower() == my_name and _endpoint_has_on_off(
                attributes, ep
            ):
                return ep
    # Last resort: live same-name On/Off sibling (can be wrong after a bad rematch).
    for row in current_live_devices():
        if not isinstance(row, dict):
            continue
        if str(row.get("kind") or "").lower() in ("plug", "relay"):
            continue
        try:
            row_node = int(row.get("node_id") or 0)
            row_ep = int(row.get("endpoint") or 0)
        except (TypeError, ValueError):
            continue
        if row_node != node_id or row_ep in (0, endpoint):
            continue
        if not hue_bridged_endpoint_ok(row_ep):
            continue
        if name and str(row.get("name") or "").strip().lower() == name and row.get("has_on_off"):
            return row_ep
    return None


def note_hue_child_chip_timeout() -> int:
    """Record a Hue Bridged-child CHIP timeout; return count in the escalate window."""
    now = time.time()
    with _hue_child_timeout_lock:
        keep = [t for t in _hue_child_timeout_events if now - t < HUE_CHILD_TIMEOUT_WINDOW_S]
        keep.append(now)
        _hue_child_timeout_events[:] = keep
        return len(keep)


def clear_hue_child_chip_timeouts() -> None:
    """Successful Hue taps clear the streak so one later miss does not escalate."""
    with _hue_child_timeout_lock:
        _hue_child_timeout_events.clear()


def start_background_hue_session_poke(node_id: int, *, reason: str = "hue-cmd-timeout") -> None:
    """Short POLL interview after CHIP On/Off times out despite listening=True.

    available=True + listen dump can look healthy while device_command still
    times out (no usable secure session to Bridged children). Full Hue ready
    interviews on CMD for 90s and wedges the next taps — keep this on POLL.
    """
    if node_id <= 0:
        return

    def worker() -> None:
        try:
            print(f"matter: Hue session poke ({reason}) node {node_id}", flush=True)
            matter_rpc(
                "interview_node",
                {"node_id": node_id},
                timeout=25.0,
                channel=POLL_CHANNEL,
                listen=False,
                retries=1,
            )
            rematch_home_to_live_hue_node(node_id)
            repair_misclassified_hue_plugs()
        except Exception as exc:  # noqa: BLE001
            print(f"matter: Hue session poke failed: {exc}", flush=True)

    threading.Thread(target=worker, daemon=True, name="hue-session-poke").start()


def recover_after_hue_tap_timeout(
    node_id: int,
    *,
    reason: str = "hue-tap-timeout",
) -> None:
    """Off-CMD recovery after a Hue Bridged-child CHIP timeout.

    After a Pi reboot Hue works again; a couple of flaky child taps used to
    escalate to full Hue ready and toast "reconnecting" on every other light.
    While listen+available looks healthy: POLL poke only. Full ready only when
    the Bridge is already down (or diag/adopt kicks it).
    """
    live = hue_bridge_replacement_fast(node_id) or node_id
    if live <= 0:
        return
    count = note_hue_child_chip_timeout()
    hue = hue_bridge_summary()
    bridge_down = (
        not _listening
        or not hue.get("present")
        or not hue.get("available")
    )
    if bridge_down:
        if hue_bridge_ready_in_flight():
            print(
                f"matter: Hue ready already running after {reason} (timeouts={count})",
                flush=True,
            )
            return
        print(
            f"matter: Hue ready after {reason} (bridge down, timeouts={count})",
            flush=True,
        )
        start_background_hue_bridge_ready(
            live,
            also_from_nodes=[node_id] if node_id != live else [],
            reason=reason,
        )
        return
    print(
        f"matter: Hue session poke only after {reason} (healthy bridge, timeouts={count})",
        flush=True,
    )
    start_background_hue_session_poke(live, reason=reason)


LEVEL_ONOFF_PAYLOAD = {
    "transitionTime": 0,
    "optionsMask": 0,
    "optionsOverride": 0,
}


def retry_lighting_command(
    node_id: int,
    endpoint: int,
    device_id: str,
    cluster: int,
    name: str,
    payload: dict[str, Any],
    *,
    on: bool | None = None,
    deadline: float | None = None,
) -> tuple[dict[str, Any], str]:
    alt = lighting_alt_endpoint(node_id, endpoint, device_id)
    if alt is not None:
        rpc = device_command(node_id, alt, cluster, name, payload, deadline=deadline)
        if rpc.get("ok"):
            return rpc, remap_device_endpoint(device_id, alt)
    if cluster == ON_OFF:
        level = 254 if (on is True or name == "On") else 0
        level_payload = {"level": level, **LEVEL_ONOFF_PAYLOAD}
        rpc = device_command(
            node_id,
            endpoint,
            LEVEL_CONTROL,
            "MoveToLevelWithOnOff",
            level_payload,
            deadline=deadline,
        )
        if rpc.get("ok"):
            return rpc, device_id
        if alt is not None:
            rpc = device_command(
                node_id,
                alt,
                LEVEL_CONTROL,
                "MoveToLevelWithOnOff",
                level_payload,
                deadline=deadline,
            )
            if rpc.get("ok"):
                return rpc, remap_device_endpoint(device_id, alt)
    return (
        {
            "ok": False,
            "error": "Could not control that Hue light. Tap Look for devices so Home can use the working endpoint.",
        },
        device_id,
    )


def is_transport_error(result: dict[str, Any]) -> bool:
    err = str(result.get("error") or "").lower()
    return any(
        token in err
        for token in (
            "unavailable",
            "timed out",
            "timeout",
            "not listening",
            "not running",
            "not ready",
            "connection refused",
            "websocket",
        )
    )


def color_transition(execute_if_off: bool = True) -> dict[str, int]:
    return {
        "transitionTime": 0,
        "optionsMask": 1 if execute_if_off else 0,
        "optionsOverride": 1 if execute_if_off else 0,
    }


def try_color_commands(node_id: int, endpoint: int, attempts: list[tuple[str, dict[str, Any]]]) -> dict[str, Any]:
    last: dict[str, Any] = {"ok": False, "error": "Colour command failed"}
    for name, payload in attempts:
        last = device_command(node_id, endpoint, COLOR_CONTROL, name, payload)
        if last.get("ok"):
            return last
        if is_transport_error(last) or is_unsupported_cluster(last):
            return last
    return last


def color_command_should_turn_on(body: dict[str, Any]) -> bool:
    """Time of day ticks must not force On — that wakes lights that were turned off."""
    if body.get("adaptive") or body.get("adaptive_tick"):
        return False
    if "turn_on" in body:
        return bool(body.get("turn_on"))
    return True


def set_color(node_id: int, endpoint: int, body: dict[str, Any]) -> dict[str, Any]:
    hex_s = str(body.get("hex") or body.get("color_hex") or "").strip()
    hs = hex_to_hs(hex_s) if hex_s else None
    if hs is None and body.get("hue") is not None and body.get("saturation") is not None:
        hs = (
            clamp_int(float(body.get("hue") or 0) * 254 / 360, 0, 254),
            clamp_int(float(body.get("saturation") or 0) * 254 / 100, 0, 254),
        )
    if hs is None:
        return {"ok": False, "error": "Colour needs a hex value"}
    xy = hex_to_xy(hex_s) if hex_s else None
    if color_command_should_turn_on(body):
        on_result = device_command(node_id, endpoint, ON_OFF, "On", {})
        if is_transport_error(on_result):
            return on_result
    attempts: list[tuple[str, dict[str, Any]]] = []
    # Hue often applies XY more reliably than HS, and some stacks reject optionsMask.
    if xy is not None:
        attempts.append(("MoveToColor", {"colorX": xy[0], "colorY": xy[1], "transitionTime": 0}))
    attempts.append(
        ("MoveToHueAndSaturation", {"hue": hs[0], "saturation": hs[1], "transitionTime": 0})
    )
    attempts.append(
        (
            "MoveToHueAndSaturation",
            {"hue": hs[0], "saturation": hs[1], **color_transition(True)},
        )
    )
    attempts.append(
        (
            "EnhancedMoveToHueAndSaturation",
            {
                "enhancedHue": min(65535, hs[0] * 256),
                "saturation": hs[1],
                "transitionTime": 0,
            },
        )
    )
    if xy is not None:
        attempts.append(("MoveToColor", {"colorX": xy[0], "colorY": xy[1], **color_transition(True)}))
    turn_on = color_command_should_turn_on(body)
    result = try_color_commands(node_id, endpoint, attempts)
    if result.get("ok"):
        out = {**result, "color_hex": hex_s or None}
        if turn_on:
            out["on"] = True
        return out
    if is_transport_error(result) or is_unsupported_cluster(result):
        return result
    fallback: list[tuple[str, dict[str, Any]]] = [
        (
            "MoveToHueAndSaturation",
            {"hue": hs[0], "saturation": hs[1], **color_transition(False)},
        ),
    ]
    if xy is not None:
        fallback.append(("MoveToColor", {"colorX": xy[0], "colorY": xy[1], **color_transition(False)}))
    last = try_color_commands(node_id, endpoint, fallback)
    if last.get("ok"):
        out = {**last, "color_hex": hex_s or None}
        if turn_on:
            out["on"] = True
        return out
    return last


def set_color_temp(node_id: int, endpoint: int, kelvin: int, body: dict[str, Any] | None = None) -> dict[str, Any]:
    body = body or {}
    if color_command_should_turn_on(body):
        on_result = device_command(node_id, endpoint, ON_OFF, "On", {})
        if is_transport_error(on_result):
            return on_result
    payload_on = {
        "colorTemperatureMireds": kelvin_to_mireds(kelvin),
        **color_transition(True),
    }
    result = device_command(node_id, endpoint, COLOR_CONTROL, "MoveToColorTemperature", payload_on)
    if result.get("ok") or is_transport_error(result) or is_unsupported_cluster(result):
        return result
    payload_off = {
        "colorTemperatureMireds": kelvin_to_mireds(kelvin),
        **color_transition(False),
    }
    return device_command(node_id, endpoint, COLOR_CONTROL, "MoveToColorTemperature", payload_off)


def endpoint_looks_heater(attributes: dict[str, Any], endpoint: int) -> bool:
    return endpoint_has_cluster(attributes, endpoint, THERMOSTAT)


def endpoint_looks_climate_sensor(attributes: dict[str, Any], endpoint: int) -> bool:
    return endpoint_has_cluster(attributes, endpoint, TEMP_MEASUREMENT) or endpoint_has_cluster(
        attributes, endpoint, HUMIDITY_MEASUREMENT
    )


def endpoint_looks_contact_sensor(attributes: dict[str, Any], endpoint: int) -> bool:
    return endpoint_has_cluster(attributes, endpoint, BOOLEAN_STATE)


def endpoint_looks_occupancy_sensor(attributes: dict[str, Any], endpoint: int) -> bool:
    return endpoint_has_cluster(attributes, endpoint, OCCUPANCY_SENSING)


def endpoint_looks_sensor(attributes: dict[str, Any], endpoint: int) -> bool:
    return (
        endpoint_looks_climate_sensor(attributes, endpoint)
        or endpoint_looks_contact_sensor(attributes, endpoint)
        or endpoint_looks_occupancy_sensor(attributes, endpoint)
    )


def matter_occupancy_occupied(raw: Any) -> bool | None:
    """Occupancy Sensing OccupancyBitmap: bit 0 = occupied."""
    if isinstance(raw, bool):
        return raw
    if isinstance(raw, str):
        text = raw.strip().lower()
        if text in ("occupied", "motion", "detected"):
            return True
        if text in ("unoccupied", "clear", "none", "idle"):
            return False
    if isinstance(raw, dict):
        for key in ("Occupied", "occupied", "Occupancy", "occupancy", "value", "Value", 0, "0"):
            if key in raw:
                return matter_occupancy_occupied(raw[key])
        return None
    number = event_number(raw) if not isinstance(raw, (int, float)) else float(raw)
    if number is None:
        try:
            number = float(raw)
        except (TypeError, ValueError):
            return None
    return (int(number) & 0x01) != 0


def _status_without_motion(status: Any) -> str:
    parts = [part.strip() for part in str(status or "").split("·")]
    kept = [part for part in parts if part and part.lower() != "motion"]
    return " · ".join(kept) if kept else "OK"


def stabilize_motion(prev: dict[str, Any] | None, item: dict[str, Any]) -> dict[str, Any]:
    """A node snapshot must not refresh a stale occupied bit into a new motion event."""
    if not item.get("has_motion") and not (prev or {}).get("has_motion"):
        return item
    now = time.time()
    prev_hold = (prev or {}).get("motion_hold")
    if prev_hold and not item.get("motion_hold"):
        item["motion_hold"] = prev_hold
    hold = float(item.get("motion_hold") or MOTION_HOLD_S)
    prev_at = int((prev or {}).get("motion_at") or 0)
    prev_motion = (prev or {}).get("motion") is True
    if item.get("motion") is True:
        if prev is not None and prev_motion and prev_at > 0:
            item["motion_at"] = prev_at
        elif prev is not None:
            item["motion"] = False
            if not item.get("open"):
                item["on"] = False
            if prev_at > 0:
                item["motion_at"] = prev_at
            item["status"] = _status_without_motion(item.get("status"))
    elif prev_at > 0 and not item.get("motion_at"):
        item["motion_at"] = prev_at
    if item.get("motion") is True:
        at = int(item.get("motion_at") or 0)
        if at > 0 and (now - at) >= hold:
            item["motion"] = False
            if not item.get("open"):
                item["on"] = False
            item["status"] = _status_without_motion(item.get("status"))
    return item


def expire_stale_motion() -> None:
    """Drop Motion once the sensor's hold has passed without a new occupied report."""
    now = time.time()
    for row in current_live_devices():
        if not isinstance(row, dict) or row.get("motion") is not True:
            continue
        try:
            at = int(row.get("motion_at") or 0)
        except (TypeError, ValueError):
            at = 0
        if at <= 0:
            continue
        hold = float(row.get("motion_hold") or MOTION_HOLD_S)
        if (now - at) < hold:
            continue
        device_id = str(row.get("id") or "")
        patch_live_device(
            device_id,
            {
                "motion": False,
                "on": False if not row.get("open") else row.get("on"),
                "status": _status_without_motion(row.get("status")),
            },
        )


def occupancy_poll_groups() -> dict[int, list[int]]:
    groups: dict[int, list[int]] = {}
    for row in current_live_devices():
        if not isinstance(row, dict) or row.get("has_motion") is not True:
            continue
        if str(row.get("kind") or "") != "sensor":
            continue
        if row.get("available") is False:
            continue
        try:
            node_id = int(row.get("node_id") or 0)
            endpoint = int(row.get("endpoint") or 0)
        except (TypeError, ValueError):
            node_id = 0
            endpoint = 0
        if node_id <= 0 or endpoint <= 0:
            try:
                node_s, ep_s = str(row.get("id") or "").split(":", 1)
                node_id, endpoint = int(node_s), int(ep_s)
            except (TypeError, ValueError):
                continue
        if node_id <= 0 or endpoint <= 0:
            continue
        bucket = groups.setdefault(node_id, [])
        if endpoint not in bucket:
            bucket.append(endpoint)
    return groups


def contact_poll_groups() -> dict[int, list[int]]:
    """Door/window BooleanState endpoints that need a background StateValue read."""
    groups: dict[int, list[int]] = {}
    for row in current_live_devices():
        if not isinstance(row, dict) or row.get("has_open") is not True:
            continue
        if str(row.get("kind") or "") != "sensor":
            continue
        if row.get("available") is False:
            continue
        try:
            node_id = int(row.get("node_id") or 0)
            endpoint = int(row.get("endpoint") or 0)
        except (TypeError, ValueError):
            node_id = 0
            endpoint = 0
        if node_id <= 0 or endpoint <= 0:
            try:
                node_s, ep_s = str(row.get("id") or "").split(":", 1)
                node_id, endpoint = int(node_s), int(ep_s)
            except (TypeError, ValueError):
                continue
        if node_id <= 0 or endpoint <= 0:
            continue
        bucket = groups.setdefault(node_id, [])
        if endpoint not in bucket:
            bucket.append(endpoint)
    return groups


def electrical_meter_endpoint(attributes: dict[str, Any]) -> int | None:
    """Endpoint that actually measures power. GRILLPLATS uses a sibling of the plug."""
    found: int | None = None
    for endpoint in endpoint_ids(attributes):
        if endpoint <= 0:
            continue
        if endpoint_has_cluster(attributes, endpoint, ELECTRICAL_POWER) or endpoint_has_cluster(
            attributes, endpoint, ELECTRICAL_MEASUREMENT
        ):
            found = endpoint
    return found


def plug_meter_targets() -> list[tuple[int, int, bool, int]]:
    """(node_id, meter endpoint, on, plug endpoint) for plugs whose watts and On/Off the tile needs."""
    motor = set(motor_mode_map())
    targets: list[tuple[int, int, bool, int]] = []
    seen: set[tuple[int, int]] = set()
    for row in current_live_devices():
        if not isinstance(row, dict) or str(row.get("kind") or "") != "plug":
            continue
        if row.get("available") is False:
            continue
        device_id = str(row.get("id") or "")
        metered = device_id in motor or row.get("meter_endpoint") not in (None, "", 0)
        if not metered:
            metered = any(row.get(key) is not None for key in ("power_w", "voltage_v", "current_a"))
        if not metered:
            continue
        try:
            node_id = int(row.get("node_id") or 0)
        except (TypeError, ValueError):
            node_id = 0
        try:
            endpoint = int(row.get("meter_endpoint") or row.get("endpoint") or 0)
        except (TypeError, ValueError):
            endpoint = 0
        try:
            plug_endpoint = int(row.get("endpoint") or 0)
        except (TypeError, ValueError):
            plug_endpoint = 0
        if plug_endpoint <= 0:
            plug_endpoint = endpoint
        if node_id <= 0 or endpoint <= 0:
            continue
        key = (node_id, endpoint)
        if key in seen:
            continue
        seen.add(key)
        targets.append((node_id, endpoint, bool(row.get("on")), plug_endpoint))
    return targets


def read_plug_meter(node_id: int, endpoint: int, plug_endpoint: int = 0) -> None:
    """On/Off, then active power, voltage, and current. RMS is separate so a missing RMS attr cannot hide watts."""
    switch_ep = plug_endpoint or endpoint
    if not poll_paused():
        state = _poll_read(node_id, [attr_key(switch_ep, ON_OFF, ATTR_ON_OFF)])
        if state.get("ok"):
            _poll_note_result(node_id, state)
    primary = [attr_key(endpoint, ELECTRICAL_POWER, attr) for attr in ELECTRICAL_POLL_ATTRS]
    if poll_paused() or not primary:
        return
    rpc = _poll_read(node_id, primary)
    if rpc.get("ok"):
        _poll_note_result(node_id, rpc)
    else:
        for path in primary:
            if poll_paused():
                return
            one = _poll_read(node_id, [path])
            if one.get("ok"):
                _poll_note_result(node_id, one)
    if poll_paused():
        return
    rms = [attr_key(endpoint, ELECTRICAL_POWER, attr) for attr in ELECTRICAL_RMS_ATTRS]
    rms_rpc = _poll_read(node_id, rms)
    if rms_rpc.get("ok"):
        _poll_note_result(node_id, rms_rpc)


def poll_plug_power(live: bool) -> None:
    """On plugs every pass. Off plugs one at a time, on the slower timer."""
    global _plug_power_cursor
    if poll_paused():
        return
    now = time.time()
    targets = [
        item for item in plug_meter_targets()
        if bool(item[2]) is live and not _poll_node_cooling(item[0], now)
    ]
    if not targets:
        return
    if live:
        for node_id, endpoint, _on, plug_endpoint in targets:
            if poll_paused():
                return
            read_plug_meter(node_id, endpoint, plug_endpoint)
        return
    node_id, endpoint, _on, plug_endpoint = targets[_plug_power_cursor % len(targets)]
    _plug_power_cursor += 1
    read_plug_meter(node_id, endpoint, plug_endpoint)


def climate_product_combo(row: dict[str, Any]) -> bool:
    blob = f"{row.get('product') or ''} {row.get('source') or ''}".lower()
    return "timmerflotte" in blob or "temp/hmd" in blob or "temp/hum" in blob


def climate_should_poll(row: dict[str, Any]) -> bool:
    if not isinstance(row, dict) or str(row.get("kind") or "") != "sensor":
        return False
    if row.get("temperature") is None and row.get("humidity") is None:
        return False
    if row.get("has_open") and row.get("temperature") is None:
        return False
    combo = climate_product_combo(row)
    if row.get("humidity") is None:
        if row.get("_no_humidity") and not combo:
            return False
        return row.get("temperature") is not None
    return combo


def humidity_probe_endpoints(row: dict[str, Any]) -> list[int]:
    endpoints: list[int] = []

    def add(raw: Any) -> None:
        try:
            endpoint = int(raw or 0)
        except (TypeError, ValueError):
            return
        if endpoint > 0 and endpoint not in endpoints:
            endpoints.append(endpoint)

    add(row.get("endpoint"))
    listed = row.get("climate_endpoints")
    if isinstance(listed, list):
        for endpoint in listed:
            add(endpoint)
    if row.get("humidity") is None:
        add(2)
        add(3)
        add(1)
    return endpoints


def climate_poll_targets() -> list[tuple[int, list[int], str]]:
    targets: list[tuple[int, list[int], str]] = []
    seen: set[int] = set()
    for row in current_live_devices():
        if not climate_should_poll(row):
            continue
        node_id = _climate_node_id(row)
        if node_id <= 0 or node_id in seen:
            continue
        endpoints = humidity_probe_endpoints(row)
        if not endpoints:
            continue
        seen.add(node_id)
        targets.append((node_id, endpoints, str(row.get("id") or "")))
    return targets


def _node_has_humidity(node_id: int) -> bool:
    for row in current_live_devices():
        if _climate_node_id(row) == node_id and row.get("humidity") is not None:
            return True
    return False


def poll_climate_attributes() -> None:
    """Read humidity for a climate sensor whose row is still temperature only."""
    global _climate_cursor
    if poll_paused():
        return
    targets = climate_poll_targets()
    if not targets:
        return
    now = time.time()
    ready = [item for item in targets if not _poll_node_cooling(item[0], now)]
    if not ready:
        return
    node_id, endpoints, device_id = ready[_climate_cursor % len(ready)]
    _climate_cursor += 1
    # Battery sensors only send a temperature when it moves, so a poll reads it
    # too. Humidity alone left the temperature line behind the humidity line.
    temp_paths = [attr_key(endpoint, TEMP_MEASUREMENT, ATTR_MEASURED_TEMP) for endpoint in endpoints]
    if poll_paused():
        return
    if _poll_note_result(node_id, _poll_read(node_id, temp_paths, CLIMATE_POLL_TIMEOUT)):
        return
    hard = 0
    for endpoint in endpoints:
        if poll_paused():
            return
        path = attr_key(endpoint, HUMIDITY_MEASUREMENT, ATTR_MEASURED_HUMIDITY)
        rpc = _poll_read(node_id, [path], CLIMATE_POLL_TIMEOUT)
        err = str(rpc.get("error") or "").lower()
        if "timed" in err or "timeout" in err:
            _poll_node_backoff[node_id] = time.time() + POLL_NODE_BACKOFF_S
            return
        if rpc.get("ok"):
            _poll_note_result(node_id, rpc)
            if _node_has_humidity(node_id):
                return
            continue
        hard += 1
    if hard >= len(endpoints) and device_id and not _node_has_humidity(node_id):
        row = live_row(device_id) or {}
        if not climate_product_combo(row):
            patch_live_device(device_id, {"_no_humidity": True})


def poll_occupancy_attributes() -> None:
    """One short occupancy read. Sleepy IKEA sensors miss subscriptions; a read can still see clear."""
    global _occ_cursor
    if poll_paused():
        return
    groups = occupancy_poll_groups()
    if not groups:
        return
    now = time.time()
    node_ids = [node_id for node_id in groups if not _poll_node_cooling(node_id, now)]
    if not node_ids:
        return
    node_id = node_ids[_occ_cursor % len(node_ids)]
    _occ_cursor += 1
    paths: list[str] = []
    for endpoint in groups[node_id]:
        paths.append(attr_key(endpoint, OCCUPANCY_SENSING, ATTR_OCCUPANCY))
        paths.append(attr_key(endpoint, OCCUPANCY_SENSING, ATTR_PIR_OCCUPIED_TO_UNOCCUPIED))
    if poll_paused() or not paths:
        return
    _poll_note_result(node_id, _poll_read(node_id, paths, OCC_POLL_TIMEOUT))


def poll_contact_attributes() -> None:
    """One short BooleanState read. Sleepy MYGGBETT contacts miss Open/Closed pushes."""
    global _contact_cursor
    if poll_paused():
        return
    groups = contact_poll_groups()
    if not groups:
        return
    now = time.time()
    node_ids = [node_id for node_id in groups if not _poll_node_cooling(node_id, now)]
    if not node_ids:
        return
    node_id = node_ids[_contact_cursor % len(node_ids)]
    _contact_cursor += 1
    paths = [
        attr_key(endpoint, BOOLEAN_STATE, ATTR_BOOL_STATE_VALUE)
        for endpoint in groups[node_id]
    ]
    if poll_paused() or not paths:
        return
    _poll_note_result(node_id, _poll_read(node_id, paths, CONTACT_POLL_TIMEOUT))


def matter_humidity_percent(raw: Any) -> float | None:
    number = event_number(raw) if not isinstance(raw, (int, float)) else float(raw)
    if number is None:
        try:
            number = float(raw)
        except (TypeError, ValueError):
            return None
    n = int(round(number))
    if n < 0 or n > 10000:
        return None
    return round(n / 100.0, 1)


def matter_power_watts(raw: Any) -> float | None:
    """Electrical Power Measurement ActivePower is milliwatts."""
    number = event_number(raw) if not isinstance(raw, (int, float)) else float(raw)
    if number is None:
        try:
            number = float(raw)
        except (TypeError, ValueError):
            return None
    if number < 0 or number > 1_000_000_000:
        return None
    return round(number / 1000.0, 1)


def matter_millivolts_to_volts(raw: Any) -> float | None:
    number = event_number(raw) if not isinstance(raw, (int, float)) else float(raw)
    if number is None:
        try:
            number = float(raw)
        except (TypeError, ValueError):
            return None
    if number < 0 or number > 1_000_000_000:
        return None
    return round(number / 1000.0, 1)


def matter_milliamps_to_amps(raw: Any) -> float | None:
    number = event_number(raw) if not isinstance(raw, (int, float)) else float(raw)
    if number is None:
        try:
            number = float(raw)
        except (TypeError, ValueError):
            return None
    if number < 0 or number > 1_000_000_000:
        return None
    return round(number / 1000.0, 3)


def electrical_payload(attributes: dict[str, Any], endpoint: int) -> dict[str, Any]:
    """Read Electrical Power Measurement (IKEA GRILLPLATS puts this on a sibling endpoint)."""
    out: dict[str, Any] = {}
    if not endpoint_has_cluster(attributes, endpoint, ELECTRICAL_POWER):
        return out
    power = matter_power_watts(attr_raw(attributes, endpoint, ELECTRICAL_POWER, ATTR_ACTIVE_POWER))
    if power is not None:
        out["power_w"] = power
    voltage = matter_millivolts_to_volts(
        attr_raw(attributes, endpoint, ELECTRICAL_POWER, ATTR_RMS_VOLTAGE)
    )
    if voltage is None:
        voltage = matter_millivolts_to_volts(
            attr_raw(attributes, endpoint, ELECTRICAL_POWER, ATTR_VOLTAGE)
        )
    if voltage is not None:
        out["voltage_v"] = voltage
    current = matter_milliamps_to_amps(
        attr_raw(attributes, endpoint, ELECTRICAL_POWER, ATTR_RMS_CURRENT)
    )
    if current is None:
        current = matter_milliamps_to_amps(
            attr_raw(attributes, endpoint, ELECTRICAL_POWER, ATTR_ACTIVE_CURRENT)
        )
    if current is not None:
        out["current_a"] = current
    return out


def node_electrical_metrics(attributes: dict[str, Any]) -> dict[str, Any]:
    """Merge electrical metrics from any endpoint on the node (plug + Electrical Sensor)."""
    merged: dict[str, Any] = {}
    for endpoint in endpoint_ids(attributes):
        payload = electrical_payload(attributes, endpoint)
        for key, value in payload.items():
            if value is not None:
                merged[key] = value
    if endpoint_has_cluster(attributes, 1, ELECTRICAL_MEASUREMENT) or any(
        endpoint_has_cluster(attributes, ep, ELECTRICAL_MEASUREMENT) for ep in endpoint_ids(attributes)
    ):
        if "power_w" not in merged:
            for endpoint in endpoint_ids(attributes):
                if not endpoint_has_cluster(attributes, endpoint, ELECTRICAL_MEASUREMENT):
                    continue
                raw = attr_raw(attributes, endpoint, ELECTRICAL_MEASUREMENT, ATTR_LEGACY_ACTIVE_POWER)
                number = event_number(raw) if not isinstance(raw, (int, float)) else float(raw)
                if number is None:
                    continue
                merged["power_w"] = round(float(number) / 10.0, 1)
                break
    return merged


def electrical_live_device_id(node_id: int, device_id: str) -> str:
    """Map Electrical Sensor endpoint updates onto the plug row on the same node."""
    live = live_row(device_id)
    if isinstance(live, dict) and str(live.get("kind") or "") == "plug":
        return device_id
    for row in current_live_devices():
        if not isinstance(row, dict):
            continue
        if str(row.get("kind") or "") != "plug":
            continue
        try:
            nid = int(row.get("node_id") or 0)
        except (TypeError, ValueError):
            nid = 0
        if nid == node_id or str(row.get("id") or "").startswith(f"{node_id}:"):
            return str(row.get("id") or device_id)
    return device_id


def sibling_humidity(attributes: dict[str, Any], endpoint: int) -> tuple[float | None, int]:
    """Humidity measured on another endpoint of the same node.

    IKEA TIMMERFLOTTE puts degrees on endpoint 1 and relative humidity on
    endpoint 2. The humidity endpoint is sometimes not its own Home row, so
    the temperature row has to pick the value up itself.
    """
    for other in sorted(endpoint_ids(attributes)):
        if other <= 0 or other == endpoint:
            continue
        value = matter_humidity_percent(
            attr_raw(attributes, other, HUMIDITY_MEASUREMENT, ATTR_MEASURED_HUMIDITY)
        )
        if value is not None:
            return value, other
    return None, 0


def sensor_payload(attributes: dict[str, Any], endpoint: int) -> dict[str, Any]:
    temp = matter_celsius(attr_raw(attributes, endpoint, TEMP_MEASUREMENT, ATTR_MEASURED_TEMP))
    humidity = matter_humidity_percent(
        attr_raw(attributes, endpoint, HUMIDITY_MEASUREMENT, ATTR_MEASURED_HUMIDITY)
    )
    borrowed = 0
    if humidity is None and temp is not None:
        humidity, borrowed = sibling_humidity(attributes, endpoint)
    has_open = endpoint_looks_contact_sensor(attributes, endpoint)
    open_val = None
    if has_open:
        raw = attr_raw(attributes, endpoint, BOOLEAN_STATE, ATTR_BOOL_STATE_VALUE)
        if raw is not None:
            open_val = contact_state_is_open(raw)
    has_motion = endpoint_looks_occupancy_sensor(attributes, endpoint)
    motion_val = None
    if has_motion:
        raw_occ = attr_raw(attributes, endpoint, OCCUPANCY_SENSING, ATTR_OCCUPANCY)
        if raw_occ is not None:
            motion_val = matter_occupancy_occupied(raw_occ)
    parts: list[str] = []
    if open_val is True:
        parts.append("Open")
    elif open_val is False:
        parts.append("Closed")
    if motion_val is True:
        parts.append("Motion")
    if temp is not None:
        parts.append(f"{temp}°")
    if humidity is not None:
        parts.append(f"{int(round(humidity))}% RH")
    if not parts and has_motion and motion_val is False:
        parts.append("OK")
    if open_val is not None:
        on_val = bool(open_val)
    elif motion_val is not None:
        on_val = bool(motion_val)
    else:
        on_val = False
    payload = {
        "temperature": temp,
        "humidity": humidity,
        "has_open": has_open,
        "open": open_val,
        "has_motion": has_motion,
        "motion": motion_val,
        "motion_at": int(time.time()) if motion_val is True else 0,
        "status": " · ".join(parts) if parts else "",
        "on": on_val,
    }
    if borrowed:
        payload["climate_endpoints"] = [endpoint, borrowed]
    return payload


def matter_celsius(raw: Any) -> float | None:
    number = event_number(raw) if not isinstance(raw, (int, float)) else float(raw)
    if number is None:
        try:
            number = float(raw)
        except (TypeError, ValueError):
            return None
    n = int(round(number))
    if n in (0x8000, -32768):
        return None
    if n < -27315 or n > 32767:
        return None
    return round(n / 100.0, 1)


def system_mode_is_on(raw: Any) -> bool | None:
    number = event_number(raw)
    if number is None:
        try:
            number = int(raw)
        except (TypeError, ValueError):
            return None
    return int(number) not in (SYSTEM_MODE_OFF, 7)


def thermostat_payload(attributes: dict[str, Any], endpoint: int) -> dict[str, Any]:
    has_thermo = endpoint_has_cluster(attributes, endpoint, THERMOSTAT)
    local = matter_celsius(attr_raw(attributes, endpoint, THERMOSTAT, ATTR_LOCAL_TEMPERATURE))
    if local is None:
        local = matter_celsius(attr_raw(attributes, endpoint, TEMP_MEASUREMENT, ATTR_MEASURED_TEMP))
    setpoint = matter_celsius(attr_raw(attributes, endpoint, THERMOSTAT, ATTR_OCCUPIED_HEATING_SETPOINT))
    heat_min = matter_celsius(attr_raw(attributes, endpoint, THERMOSTAT, ATTR_MIN_HEAT_SETPOINT))
    if heat_min is None:
        heat_min = matter_celsius(attr_raw(attributes, endpoint, THERMOSTAT, ATTR_ABS_MIN_HEAT_SETPOINT))
    heat_max = matter_celsius(attr_raw(attributes, endpoint, THERMOSTAT, ATTR_MAX_HEAT_SETPOINT))
    if heat_max is None:
        heat_max = matter_celsius(attr_raw(attributes, endpoint, THERMOSTAT, ATTR_ABS_MAX_HEAT_SETPOINT))
    mode = attr_raw(attributes, endpoint, THERMOSTAT, ATTR_SYSTEM_MODE)
    on_from_mode = system_mode_is_on(mode) if mode is not None else None
    return {
        "has_thermostat": has_thermo or local is not None or setpoint is not None,
        "local_temperature": local,
        "heating_setpoint": setpoint,
        "heating_min": heat_min if heat_min is not None else (5.0 if has_thermo or setpoint is not None else None),
        "heating_max": heat_max if heat_max is not None else (35.0 if has_thermo or setpoint is not None else None),
        "system_mode": int(mode) if isinstance(mode, (int, float)) else None,
        "thermostat_on": on_from_mode,
    }


def write_status_code(result: Any) -> int:
    """CHIP Interaction Model status from a write_attribute result (0 = success)."""
    if result is None or result is True:
        return CHIP_STATUS_SUCCESS
    if isinstance(result, dict):
        for key in ("status", "Status", "statusCode", "StatusCode", "IMStatus"):
            if key not in result:
                continue
            val = result[key]
            if isinstance(val, dict):
                for nested in ("value", "status", "Status", "0"):
                    if nested in val and isinstance(val[nested], (int, float)):
                        return int(val[nested])
                name = str(val.get("name") or val.get("Name") or "").lower()
                if name == "success":
                    return CHIP_STATUS_SUCCESS
                if "constraint" in name:
                    return CHIP_STATUS_CONSTRAINT
                if "unsupportedcluster" in name.replace(" ", ""):
                    return CHIP_STATUS_UNSUPPORTED_CLUSTER
            if isinstance(val, (int, float)):
                return int(val)
            if isinstance(val, str):
                text = val.strip().lower()
                if text in ("0", "success", "ok"):
                    return CHIP_STATUS_SUCCESS
                if "constraint" in text or "0x87" in text:
                    return CHIP_STATUS_CONSTRAINT
                if "unsupportedcluster" in text.replace(" ", "") or "0xc3" in text:
                    return CHIP_STATUS_UNSUPPORTED_CLUSTER
                try:
                    return int(text, 0)
                except ValueError:
                    return CHIP_STATUS_FAILURE
        return CHIP_STATUS_SUCCESS
    if isinstance(result, (list, tuple)):
        if not result:
            return CHIP_STATUS_SUCCESS
        codes: list[int] = []
        for item in result:
            if isinstance(item, dict):
                codes.append(write_status_code(item))
            elif isinstance(item, (list, tuple)) and item:
                codes.append(write_status_code(item[-1]))
            else:
                codes.append(write_status_code(item))
        return next((code for code in codes if code), CHIP_STATUS_SUCCESS)
    return CHIP_STATUS_SUCCESS


def write_status_error(status: int) -> str:
    names = {
        CHIP_STATUS_FAILURE: "Failure",
        CHIP_STATUS_CONSTRAINT: "ConstraintError",
        CHIP_STATUS_UNSUPPORTED_WRITE: "UnsupportedWrite",
        CHIP_STATUS_UNSUPPORTED_CLUSTER: "UnsupportedCluster",
        0x85: "InvalidValue",
        0x86: "UnsupportedAttribute",
    }
    label = names.get(int(status), "Error")
    return f"{label} (0x{int(status):02x})"


def write_attribute(
    node_id: int,
    endpoint: int,
    cluster: int,
    attr: int,
    value: Any,
    *,
    reconnect: bool = True,
    timeout: float = 18.0,
    retries: int = 1,
) -> dict[str, Any]:
    def send(nid: int | None = None) -> dict[str, Any]:
        use = node_id if nid is None else nid
        rpc = matter_rpc(
            "write_attribute",
            {
                "node_id": use,
                "attribute_path": f"{endpoint}/{cluster}/{attr}",
                "value": value,
            },
            timeout=timeout,
            retries=retries,
        )
        if not rpc.get("ok"):
            return rpc
        status = write_status_code(rpc.get("result"))
        if status:
            return {"ok": False, "error": write_status_error(status), "status": status}
        return {"ok": True}

    if not reconnect:
        return send()
    return command_with_reconnect(node_id, send)


def is_unsupported_cluster(result: dict[str, Any]) -> bool:
    if int(result.get("status") or 0) == CHIP_STATUS_UNSUPPORTED_CLUSTER:
        return True
    err = str(result.get("error") or "").lower().replace(" ", "")
    return "unsupportedcluster" in err or "0xc3" in err


def is_mode_rejected(result: dict[str, Any]) -> bool:
    status = int(result.get("status") or 0)
    if status in (
        CHIP_STATUS_CONSTRAINT,
        CHIP_STATUS_UNSUPPORTED_WRITE,
        CHIP_STATUS_FAILURE,
        0x85,
        0x86,
    ):
        return True
    err = str(result.get("error") or "").lower().replace(" ", "")
    return any(
        token in err
        for token in (
            "constraint",
            "0x87",
            "unsupportedwrite",
            "0x88",
            "invalid",
            "unsupportedattribute",
            "0x86",
        )
    )


def live_row(device_id: str) -> dict[str, Any] | None:
    row = next((item for item in current_live_devices() if str(item.get("id") or "") == device_id), None)
    return row if isinstance(row, dict) else None


def vacuum_live_id(node_id: int, hint: str = "") -> str | None:
    if hint:
        row = live_row(hint)
        if isinstance(row, dict) and str(row.get("kind") or "") == "vacuum":
            return hint
    prefix = f"{int(node_id)}:"
    for row in current_live_devices():
        if not isinstance(row, dict) or str(row.get("kind") or "") != "vacuum":
            continue
        rid = str(row.get("id") or "")
        try:
            nid = int(row.get("node_id") or 0)
        except (TypeError, ValueError):
            nid = 0
        if nid == node_id or rid.startswith(prefix):
            return rid or None
    return None


def live_kind(device_id: str, hinted: str = "") -> str:
    hint = str(hinted or "").strip().lower()
    row = live_row(device_id)
    kind = str((row or {}).get("kind") or "").strip().lower()
    if hint == "heater" or kind == "heater":
        return "heater"
    if hint == "vacuum" or kind == "vacuum":
        return "vacuum"
    if row is not None:
        if (
            row.get("has_thermostat")
            or row.get("heating_setpoint") is not None
            or row.get("system_mode") is not None
        ):
            return "heater"
        labels = " ".join(str(row.get(key) or "") for key in ("name", "product", "vendor", "source"))
        if name_looks_heater(labels):
            return "heater"
        if name_looks_vacuum(labels) or row.get("areas") or row.get("can_mop") or row.get("can_vacuum"):
            return "vacuum"
    return kind or hint


def heater_setpoint_celsius(device_id: str, hinted: Any = None) -> float:
    for raw in (hinted, (live_row(device_id) or {}).get("heating_setpoint")):
        if raw is None or raw == "":
            continue
        try:
            value = float(raw)
        except (TypeError, ValueError):
            continue
        if value > 0:
            return max(5.0, min(35.0, value))
    return 21.0


def write_heater_setpoint(
    node_id: int, endpoint: int, celsius: float
) -> dict[str, Any]:
    hundredths = int(round(max(5.0, min(35.0, float(celsius))) * 100))
    return write_attribute(
        node_id,
        endpoint,
        THERMOSTAT,
        ATTR_OCCUPIED_HEATING_SETPOINT,
        hundredths,
        reconnect=False,
    )


def write_heater_heat(node_id: int, endpoint: int, timeout: float = 18.0) -> dict[str, Any]:
    return write_attribute(
        node_id,
        endpoint,
        THERMOSTAT,
        ATTR_SYSTEM_MODE,
        SYSTEM_MODE_HEAT,
        reconnect=False,
        timeout=timeout,
        retries=1,
    )


def row_node_endpoint(row: dict[str, Any]) -> tuple[int, int]:
    try:
        nid = int(row.get("node_id") or 0)
        ep = int(row.get("endpoint") or 0)
    except (TypeError, ValueError):
        nid, ep = 0, 0
    if nid <= 0 or ep <= 0:
        try:
            node_s, ep_s = str(row.get("id") or "").split(":", 1)
            nid, ep = int(node_s), int(ep_s)
        except (TypeError, ValueError):
            return 0, 0
    return nid, ep


def row_looks_heater(row: dict[str, Any]) -> bool:
    kind = str(row.get("kind") or "").strip().lower()
    if kind == "heater":
        return True
    return bool(
        row.get("has_thermostat")
        or row.get("heating_setpoint") is not None
        or row.get("local_temperature") is not None
        or row.get("system_mode") is not None
    )


def resolve_heater_endpoint(node_id: int, preferred: int) -> int:
    """Cached tiles may still be node:1 while flatten keeps the thermostat on EP2."""
    matches: list[int] = []
    for row in current_live_devices():
        if not isinstance(row, dict) or not row_looks_heater(row):
            continue
        nid, ep = row_node_endpoint(row)
        if nid == node_id and ep > 0 and ep not in matches:
            matches.append(ep)
    if preferred in matches:
        return preferred
    if matches:
        return matches[0]
    return preferred


def node_attributes(node_id: int) -> dict[str, Any]:
    rpc = matter_rpc("get_node", {"node_id": node_id}, timeout=6.0, retries=1, channel=CMD_CHANNEL)
    result = rpc.get("result") if rpc.get("ok") else None
    if not isinstance(result, dict):
        return {}
    attrs = result.get("attributes")
    if isinstance(attrs, dict):
        return attrs
    inner = result.get("node")
    if isinstance(inner, dict) and isinstance(inner.get("attributes"), dict):
        return inner["attributes"]
    return {}


def thermostat_endpoints_from_node(node_id: int) -> list[int]:
    attrs = node_attributes(node_id)
    if not attrs:
        return []
    found: list[int] = []
    for ep in sorted(endpoint_ids(attrs)):
        if ep != 0 and endpoint_looks_heater(attrs, ep) and ep not in found:
            found.append(ep)
    return found


def heater_write_endpoints(node_id: int, preferred: int) -> list[int]:
    """Prefer endpoints that actually have Thermostat. Do not Heat the OnOff sibling first."""
    order: list[int] = []
    for ep in thermostat_endpoints_from_node(node_id):
        if ep > 0 and ep not in order:
            order.append(ep)
    live = resolve_heater_endpoint(node_id, preferred)
    for ep in (live, preferred):
        if ep > 0 and ep not in order:
            order.append(ep)
    if order:
        return order
    return heater_thermo_endpoints(preferred)


def heater_onoff_endpoints(node_id: int, thermo_ep: int) -> list[int]:
    """Mill split nodes keep OnOff on a sibling (usually EP1) that flatten hides."""
    found: list[int] = []
    if thermo_ep != 1:
        found.append(1)
    for row in current_live_devices():
        if not isinstance(row, dict):
            continue
        nid, ep = row_node_endpoint(row)
        if nid == node_id and ep > 0 and ep != thermo_ep and ep not in found:
            found.append(ep)
    return found


def heater_thermo_endpoints(preferred: int) -> list[int]:
    order = [preferred]
    for extra in (1, 2, 3):
        if extra not in order:
            order.append(extra)
    return order


def write_heater_onoff(node_id: int, endpoint: int, on: bool, timeout: float = 4.0) -> dict[str, Any]:
    rpc = matter_rpc(
        "device_command",
        {
            "node_id": node_id,
            "endpoint_id": endpoint,
            "cluster_id": ON_OFF,
            "command_name": "On" if on else "Off",
            "payload": {},
        },
        timeout=timeout,
        retries=1,
    )
    return rpc if not rpc.get("ok") else {"ok": True}


def pulse_heater_siblings(node_id: int, thermo_ep: int, on: bool) -> None:
    for endpoint in heater_onoff_endpoints(node_id, thermo_ep):
        result = write_heater_onoff(node_id, endpoint, on, timeout=4.0)
        if result.get("ok") or is_unsupported_cluster(result):
            if result.get("ok"):
                return
            continue
        return


def set_heater_power(
    node_id: int,
    endpoint: int,
    on: bool,
    celsius: Any = None,
    device_id: str = "",
) -> dict[str, Any]:
    """On writes Heat on the thermostat endpoint, then the occupied-heating setpoint.

    Mill split nodes cache as node:1 (OnOff) while the thermostat is on EP2.
    Heat on the wrong endpoint times out; resolve the live thermostat first.
    """

    def send(nid: int | None = None) -> dict[str, Any]:
        use = node_id if nid is None else nid
        endpoints = heater_write_endpoints(use, endpoint)
        thermo = endpoints[0] if endpoints else endpoint
        last: dict[str, Any] = {"ok": False, "error": "Heater command failed"}
        if not on:
            for i, ep in enumerate(endpoints):
                last = write_attribute(
                    use,
                    ep,
                    THERMOSTAT,
                    ATTR_SYSTEM_MODE,
                    SYSTEM_MODE_OFF,
                    reconnect=False,
                    timeout=18.0 if i == 0 else 5.0,
                    retries=1,
                )
                if last.get("ok"):
                    pulse_heater_siblings(use, ep, False)
                    return {"ok": True, "on": False, "system_mode": SYSTEM_MODE_OFF}
                if is_unsupported_cluster(last) or is_mode_rejected(last) or is_transport_error(last):
                    continue
                return last
            onoff = write_heater_onoff(use, thermo, False)
            pulse_heater_siblings(use, thermo, False)
            if onoff.get("ok"):
                return {"ok": True, "on": False}
            return last
        target = heater_setpoint_celsius(device_id, celsius)
        for i, ep in enumerate(endpoints):
            wait = 18.0 if i == 0 else 5.0
            heat = write_heater_heat(use, ep, timeout=wait)
            last = heat
            if heat.get("ok"):
                write_heater_setpoint(use, ep, target)
                pulse_heater_siblings(use, ep, True)
                return {
                    "ok": True,
                    "on": True,
                    "system_mode": SYSTEM_MODE_HEAT,
                    "heating_setpoint": round(target, 1),
                }
            if is_mode_rejected(heat):
                setpoint = write_heater_setpoint(use, ep, target)
                if setpoint.get("ok") or not is_transport_error(setpoint):
                    retry = write_heater_heat(use, ep, timeout=wait)
                    last = retry
                    if retry.get("ok"):
                        pulse_heater_siblings(use, ep, True)
                        return {
                            "ok": True,
                            "on": True,
                            "system_mode": SYSTEM_MODE_HEAT,
                            "heating_setpoint": round(target, 1),
                        }
            if is_unsupported_cluster(heat) or is_mode_rejected(heat) or is_transport_error(heat):
                continue
            return heat
        onoff = write_heater_onoff(use, thermo, True)
        if onoff.get("ok"):
            pulse_heater_siblings(use, thermo, True)
            write_heater_setpoint(use, thermo, target)
            return {"ok": True, "on": True, "heating_setpoint": round(target, 1)}
        return last

    return command_with_reconnect(node_id, send)


def set_heater_setpoint(
    node_id: int,
    endpoint: int,
    celsius: float,
    device_id: str = "",
) -> dict[str, Any]:
    return set_heater_power(node_id, endpoint, True, celsius=celsius, device_id=device_id)


def endpoint_looks_vacuum(attributes: dict[str, Any], endpoint: int) -> bool:
    return (
        endpoint_has_cluster(attributes, endpoint, RVC_RUN)
        or endpoint_has_cluster(attributes, endpoint, RVC_CLEAN)
        or endpoint_has_cluster(attributes, endpoint, RVC_OPERATIONAL)
    )


def dict_field(item: Any, *names: Any) -> Any:
    if not isinstance(item, dict):
        return None
    for name in names:
        if name in item:
            return item[name]
        if isinstance(name, str) and name.isdigit():
            try:
                numbered = int(name)
            except ValueError:
                numbered = None
            if numbered is not None and numbered in item:
                return item[numbered]
    return None


def unwrap_attr(raw: Any) -> Any:
    current = raw
    for _ in range(4):
        if not isinstance(current, dict):
            return current
        if any(
            key in current
            for key in (
                "areaID",
                "area_id",
                "AreaID",
                "mode",
                "label",
                "modeTags",
                "locationInfo",
                "location_info",
                "areaInfo",
                "area_info",
                "mapID",
                "map_id",
            )
        ):
            return current
        if "value" in current:
            current = current["value"]
            continue
        if "Value" in current:
            current = current["Value"]
            continue
        keys = [key for key in current.keys() if str(key).isdigit()]
        if keys and len(keys) == len(current):
            return [current[key] for key in sorted(keys, key=lambda item: int(item))]
        return current
    return current


def as_list(raw: Any) -> list[Any]:
    current = unwrap_attr(raw)
    if isinstance(current, list):
        return current
    if isinstance(current, dict):
        keys = [key for key in current.keys() if str(key).isdigit()]
        if keys and len(keys) == len(current):
            return [current[key] for key in sorted(keys, key=lambda item: int(item))]
    return []


def parse_mode_tags(raw: Any) -> list[int]:
    out: list[int] = []
    current = unwrap_attr(raw)
    if isinstance(current, (int, float)):
        return [int(current)]
    for item in as_list(current):
        val: Any = item
        if isinstance(item, dict):
            val = dict_field(item, "value", "Value", "1", 1, "tag")
        try:
            if val is not None:
                out.append(int(val))
        except (TypeError, ValueError):
            continue
    return out


def parse_mode_options(raw: Any) -> list[dict[str, Any]]:
    out: list[dict[str, Any]] = []
    for item in as_list(raw):
        if not isinstance(item, dict):
            continue
        label = dict_field(item, "label", "Label", "0", 0)
        mode = dict_field(item, "mode", "Mode", "1", 1)
        tags = parse_mode_tags(dict_field(item, "modeTags", "mode_tags", "ModeTags", "2", 2))
        try:
            mode_n = int(mode) if mode is not None else None
        except (TypeError, ValueError):
            mode_n = None
        if mode_n is None:
            continue
        text = str(label or "").strip()
        out.append({"mode": mode_n, "label": text, "tags": tags})
    return out


def mode_has_tag(option: dict[str, Any], tag: int) -> bool:
    return tag in [int(t) for t in (option.get("tags") or []) if isinstance(t, (int, float))]


def pick_mode(options: list[dict[str, Any]], tags: tuple[int, ...], words: tuple[str, ...] = ()) -> dict[str, Any] | None:
    for option in options:
        if any(mode_has_tag(option, tag) for tag in tags):
            return option
    lowered = tuple(w.lower() for w in words)
    for option in options:
        label = str(option.get("label") or "").lower()
        if any(word in label for word in lowered):
            return option
    return None


def mode_is_mapping(option: dict[str, Any] | None, *, run_mode: bool = True) -> bool:
    """True for RVC *Run* Mapping modes.

    Clean Mode Mop is also 0x4002 (same number as Run Mapping) — never treat
    Clean Mode options via the Run Mapping tag.
    """
    if not option:
        return False
    label = str(option.get("label") or "").lower()
    if "map" in label:
        return True
    if run_mode and mode_has_tag(option, RUN_MAPPING):
        return True
    return False


def pick_cleaning_run_mode(options: list[dict[str, Any]]) -> dict[str, Any] | None:
    """Start must use the Cleaning tag. Mapping rebuilds the map.

    Alejandro (SwitchBot K11+) is typically Idle 0 / Cleaning 1 / Mapping 2.
    Martynas (SwitchBot S10) is typically Idle 0 / Mapping 1 / Cleaning 2.
    Never fall through to Mapping.
    """
    tagged = pick_mode(options, (RUN_CLEANING,), ())
    if tagged and not mode_is_mapping(tagged):
        return tagged
    for option in options:
        if mode_is_mapping(option) or mode_has_tag(option, RUN_IDLE):
            continue
        label = str(option.get("label") or "").lower()
        if "idle" in label or "map" in label:
            continue
        if "clean" in label:
            return option
    return None


# Matter AreaTypeTag (common-area namespace). Index is the tag value.
AREA_TYPE_LABELS = (
    "Aisle",
    "Attic",
    "Back door",
    "Back yard",
    "Balcony",
    "Bathroom",
    "Bedroom",
    "Border",
    "Boxroom",
    "Breakfast room",
    "Carport",
    "Cellar",
    "Cloakroom",
    "Closet",
    "Conservatory",
    "Corridor",
    "Craft room",
    "Cupboard",
    "Deck",
    "Den",
    "Dining",
    "Drawing room",
    "Dressing room",
    "Driveway",
    "Elevator",
    "Ensuite",
    "Entrance",
    "Entryway",
    "Family room",
    "Foyer",
    "Game room",
    "Garage",
    "Garage door",
    "Garden",
    "Garden door",
    "Guest bathroom",
    "Guest bedroom",
    "Guest room",
    "Gym",
    "Hallway",
    "Home office",
    "Kids room",
    "Kitchen",
    "Laundry room",
    "Lawn",
    "Library",
    "Living room",
    "Lounge",
    "Media room",
    "Mud room",
    "Music room",
    "Nursery",
    "Office",
    "Outdoor kitchen",
    "Outside",
    "Pantry",
    "Parking lot",
    "Parlor",
    "Patio",
    "Play room",
    "Pool room",
    "Porch",
    "Primary bathroom",
    "Primary bedroom",
    "Ramp",
    "Reception room",
    "Recreation room",
    "Roof",
    "Sauna",
    "Scullery",
    "Sewing room",
    "Shed",
    "Side door",
    "Side yard",
    "Sitting room",
    "Snug",
    "Spa",
    "Staircase",
    "Steam room",
    "Storage room",
    "Studio",
    "Study",
    "Sun room",
    "Swimming pool",
    "Terrace",
    "Toilet",
    "Utility room",
    "Ward",
    "Workshop",
)
PLACEHOLDER_AREA_NAMES = frozenset(
    {"unnamed", "unknown", "unknown area", "n/a", "na", "none", "null", "room"}
)


def clean_area_name(name: Any) -> str:
    if not isinstance(name, str):
        return ""
    text = name.strip()
    if not text:
        return ""
    if text.strip(" .").lower() in PLACEHOLDER_AREA_NAMES:
        return ""
    return text


def area_type_label(raw: Any) -> str:
    tag: Any = raw
    if isinstance(tag, dict):
        tag = dict_field(tag, "value", "Value", "areaType", "area_type", "0", 0)
    try:
        n = int(tag) if tag is not None else None
    except (TypeError, ValueError):
        return ""
    if n is None or n < 0 or n >= len(AREA_TYPE_LABELS):
        return ""
    return AREA_TYPE_LABELS[n]


def location_descriptor_name(info: Any, depth: int = 0) -> str:
    if depth > 4 or info is None:
        return ""
    if isinstance(info, str):
        return clean_area_name(info)
    if isinstance(info, (list, tuple)) and info:
        return location_descriptor_name(info[0], depth + 1)
    if not isinstance(info, dict):
        return ""
    name = dict_field(info, "locationName", "location_name", "LocationName", "0", 0)
    if isinstance(name, dict) or isinstance(name, (list, tuple)):
        found = location_descriptor_name(name, depth + 1)
        if found:
            return found
    else:
        found = clean_area_name(name)
        if found:
            return found
    loc = dict_field(info, "locationInfo", "location_info", "LocationInfo")
    if loc is not None and loc is not info:
        found = location_descriptor_name(loc, depth + 1)
        if found:
            return found
    return ""


def location_descriptor_type(info: Any, depth: int = 0) -> str:
    if depth > 4 or not isinstance(info, dict):
        return ""
    label = area_type_label(dict_field(info, "areaType", "area_type", "AreaType", "2", 2))
    if label:
        return label
    loc = dict_field(info, "locationInfo", "location_info", "LocationInfo", "0", 0)
    if isinstance(loc, dict) and loc is not info:
        return location_descriptor_type(loc, depth + 1)
    return ""


def parse_area_name(item: dict[str, Any], maps: dict[int, str] | None = None) -> str:
    _ = maps
    area_info = dict_field(item, "areaInfo", "area_info", "AreaInfo", "2", 2)
    loc = None
    if isinstance(area_info, dict):
        loc = dict_field(area_info, "locationInfo", "location_info", "LocationInfo", "0", 0)
    name = location_descriptor_name(loc) or location_descriptor_name(area_info)
    if not name:
        # Older fixtures flatten LocationDescriptorStruct onto AreaStruct.
        name = location_descriptor_name(
            dict_field(item, "locationInfo", "location_info", "LocationInfo")
        )
    if not name:
        name = clean_area_name(dict_field(item, "name", "label", "Name"))
    if not name:
        name = (
            location_descriptor_type(loc)
            or location_descriptor_type(area_info)
            or location_descriptor_type(
                dict_field(item, "locationInfo", "location_info", "LocationInfo")
            )
        )
    return name


def parse_maps(raw: Any) -> dict[int, str]:
    out: dict[int, str] = {}
    for item in as_list(raw):
        if not isinstance(item, dict):
            continue
        map_id = dict_field(item, "mapID", "map_id", "MapID", "0", 0)
        name = dict_field(item, "name", "Name", "1", 1)
        try:
            mid = int(map_id) if map_id is not None else None
        except (TypeError, ValueError):
            mid = None
        if mid is None:
            continue
        text = str(name or "").strip()
        if text:
            out[mid] = text
    return out


def parse_areas(raw: Any, maps: dict[int, str] | None = None) -> list[dict[str, Any]]:
    out: list[dict[str, Any]] = []
    for item in as_list(raw):
        if not isinstance(item, dict):
            continue
        area_id = dict_field(item, "areaID", "area_id", "AreaID", "0", 0)
        try:
            nid = int(area_id) if area_id is not None else None
        except (TypeError, ValueError):
            nid = None
        if nid is None:
            continue
        name = parse_area_name(item, maps) or f"Room {nid}"
        out.append({"id": nid, "name": name[:40]})
    return out


def parse_selected_areas(raw: Any) -> list[int]:
    out: list[int] = []
    for item in as_list(raw):
        val: Any = item
        if isinstance(item, dict):
            val = dict_field(item, "0", 0, "value", "areaID", "area_id", "AreaID")
        try:
            if val is not None:
                out.append(int(val))
        except (TypeError, ValueError):
            continue
    return out


def service_area_from_node(attributes: dict[str, Any], preferred: int) -> tuple[list[dict[str, Any]], list[int], int]:
    endpoints: list[int] = []
    for ep in [preferred, *endpoint_ids(attributes)]:
        if ep and ep not in endpoints:
            endpoints.append(ep)
    for ep in endpoints:
        maps = parse_maps(attr_raw(attributes, ep, SERVICE_AREA, ATTR_SUPPORTED_MAPS))
        areas = parse_areas(attr_raw(attributes, ep, SERVICE_AREA, ATTR_SUPPORTED_AREAS), maps)
        if not areas and not endpoint_has_cluster(attributes, ep, SERVICE_AREA):
            continue
        if areas:
            selected = parse_selected_areas(attr_raw(attributes, ep, SERVICE_AREA, ATTR_SELECTED_AREAS))
            return areas, selected, ep
    return [], [], preferred


def normalize_vacuum_error_text(text: Any) -> str:
    """Lowercase, split camelCase, collapse punctuation — for service matching."""
    s = str(text or "").strip()
    if not s:
        return ""
    spaced = re.sub(r"([a-z0-9])([A-Z])", r"\1 \2", s)
    spaced = spaced.replace("_", " ").replace("-", " ")
    return " ".join(spaced.lower().split())


def vacuum_error_is_service(text: Any) -> bool:
    s = normalize_vacuum_error_text(text)
    if not s:
        return False
    compact = s.replace(" ", "")
    needles = (
        "dust bin full",
        "dustbin full",
        "water tank empty",
        "watertank empty",
        "water tank missing",
        "dirty water tank full",
        "dirty water tank missing",
        "dirty water",
        "emptying",
        "filling",
        "refill",
        "washing",
        "wash mop",
        "cleaning mop",
        "mop cleaning",
        "water station",
        "water dock",
        "collecting water",
        "draining",
    )
    for n in needles:
        if n in s or n.replace(" ", "") in compact:
            return True
    return False


def vacuum_error_is_real(text: Any) -> bool:
    s = str(text or "").strip().lower()
    if s in (
        "",
        "0",
        "error 0",
        "error (0)",
        "[0]",
        "[]",
        "error ([0])",
        "noerror",
        "no error",
        "none",
    ):
        return False
    if vacuum_error_is_service(text):
        return False
    return True


def vacuum_service_status(op: int | None, error_text: Any = None) -> str | None:
    if op == OP_EMPTYING:
        return "Emptying"
    if op == OP_WASHING:
        return "Washing"
    if op == OP_FILLING:
        return "Refilling"
    s = normalize_vacuum_error_text(error_text)
    compact = s.replace(" ", "")
    if any(
        n in s or n.replace(" ", "") in compact
        for n in (
            "dust bin full",
            "dustbin full",
            "dirty water",
            "emptying",
            "draining",
        )
    ):
        return "Emptying"
    if any(
        n in s or n.replace(" ", "") in compact
        for n in (
            "water tank empty",
            "watertank empty",
            "water tank missing",
            "filling",
            "refill",
            "collecting water",
            "water station",
            "water dock",
        )
    ):
        return "Refilling"
    if any(
        n in s or n.replace(" ", "") in compact
        for n in ("washing", "wash mop", "cleaning mop", "mop cleaning")
    ):
        return "Washing"
    return None


def next_vacuum_activity(
    op: int | None,
    run_tags: list[int],
    previous: str | None,
    *,
    plugged_in: bool = False,
    error_text: str | None = None,
) -> str | None:
    prev = str(previous or "").strip().lower() or None
    if op in (OP_EMPTYING, OP_WASHING, OP_FILLING) or vacuum_error_is_service(error_text):
        return prev or "cleaning"
    if op == OP_ERROR:
        if vacuum_error_is_real(error_text):
            return None
        return prev
    if op == OP_PAUSED:
        return "paused"
    if op == OP_SEEKING:
        if plugged_in:
            return None
        return "returning"
    if op == OP_RUNNING:
        return "cleaning"
    if op in (OP_DOCKED, OP_CHARGING):
        if prev == "cleaning":
            return "cleaning"
        return None
    # Stopped/Idle with no Cleaning/Mapping run tag — clear sticky activity so
    # Start sees Idle on the pad (K11+ after charge) instead of leftover Cleaning.
    if op in (None, OP_STOPPED) and RUN_CLEANING not in run_tags and RUN_MAPPING not in run_tags:
        return None
    if prev in ("cleaning", "paused", "returning"):
        return prev
    return None


def vacuum_status_label(
    op: int | None,
    run_tags: list[int],
    *,
    charge_complete: bool = False,
    activity: str | None = None,
    plugged_in: bool = False,
    error_text: str | None = None,
) -> str:
    act = str(activity or "").strip().lower() or None
    # Water-dock service (empty/wash/refill) before Error — S10 often sets
    # OperationalState=Error with a tank/mop StatusText while vac+mop services.
    service = vacuum_service_status(op, error_text)
    if service:
        return service
    if op == OP_ERROR and vacuum_error_is_real(error_text):
        return "Error"
    if op == OP_UPDATING_MAPS:
        return "Mapping"
    if op == OP_PAUSED or act == "paused":
        return "Paused"
    if op == OP_SEEKING:
        if plugged_in:
            return "Docked"
        return "Returning"
    if act == "returning":
        return "Returning"
    if RUN_MAPPING in run_tags and (op == OP_RUNNING or act == "cleaning"):
        return "Mapping"
    if act == "cleaning" or op == OP_RUNNING:
        return "Cleaning"
    if op == OP_DOCKED or op == OP_CHARGING:
        return "Docked"
    # SwitchBot often reports Stopped/Idle (op 0) while still on the pad after
    # charge completes. Treat plugged-in Stopped as Docked so Start can recover.
    if plugged_in and op in (None, OP_STOPPED):
        return "Docked"
    if RUN_MAPPING in run_tags:
        return "Mapping"
    if RUN_CLEANING in run_tags:
        return "Cleaning"
    return "Idle"


def vacuum_runtime_fields(device_id: str, updates: dict[str, Any]) -> dict[str, Any]:
    live = dict(live_row(device_id) or {})
    live.update(updates)
    try:
        op = int(live["vacuum_op"]) if live.get("vacuum_op") is not None else None
    except (TypeError, ValueError):
        op = None
    tags = live_vacuum_tags(live)
    try:
        charge_state = (
            int(live["vacuum_charge_state"]) if live.get("vacuum_charge_state") is not None else None
        )
    except (TypeError, ValueError):
        charge_state = None
    plugged_in = charge_state in (BAT_CHARGE_IS_CHARGING, BAT_CHARGE_IS_AT_FULL_CHARGE)
    error_text = live.get("vacuum_error")
    activity = next_vacuum_activity(
        op,
        tags,
        live.get("vacuum_activity"),
        plugged_in=plugged_in,
        error_text=error_text,
    )
    status = vacuum_status_label(
        op,
        tags,
        charge_complete=bool(live.get("vacuum_charge_complete")),
        activity=activity,
        plugged_in=plugged_in,
        error_text=error_text,
    )
    fields = dict(updates)
    fields["vacuum_activity"] = activity
    fields["vacuum_status"] = status
    kind = live_vacuum_clean_kind(live)
    if status in ("Emptying", "Refilling", "Washing") and kind in ("", "vacuum"):
        if live.get("can_mop") or pick_clean_kind(live.get("clean_modes") or [], "vacuum_mop"):
            kind = "vacuum_mop"
    if kind:
        fields["vacuum_clean"] = kind
    fields["on"] = status in ("Cleaning", "Paused", "Emptying", "Washing", "Refilling")
    return fields


def charge_is_complete(charge_state: int | None, percent: int | None) -> bool:
    if charge_state == BAT_CHARGE_IS_AT_FULL_CHARGE:
        return True
    if charge_state == BAT_CHARGE_IS_NOT_CHARGING:
        return True
    if percent is not None and percent >= 100:
        return True
    return False


def live_vacuum_tags(live: dict[str, Any]) -> list[int]:
    try:
        mode_n = int(live["vacuum_run_mode"]) if live.get("vacuum_run_mode") is not None else None
    except (TypeError, ValueError):
        mode_n = None
    if mode_n is None:
        return []
    for row in live.get("run_modes") or []:
        if not isinstance(row, dict):
            continue
        try:
            if int(row["mode"]) == mode_n:
                return [int(t) for t in (row.get("tags") or []) if isinstance(t, (int, float))]
        except (TypeError, ValueError, KeyError):
            continue
    return []


def live_vacuum_clean_kind(live: dict[str, Any]) -> str:
    try:
        mode_n = int(live["vacuum_clean_mode"]) if live.get("vacuum_clean_mode") is not None else None
    except (TypeError, ValueError):
        mode_n = None
    if mode_n is not None:
        for row in live.get("clean_modes") or []:
            if not isinstance(row, dict):
                continue
            try:
                if int(row["mode"]) == mode_n:
                    kind = vacuum_clean_kind(row)
                    if kind:
                        return kind
            except (TypeError, ValueError, KeyError):
                continue
    return str(live.get("vacuum_clean") or "")


def pick_clean_kind(options: list[dict[str, Any]], kind: str) -> dict[str, Any] | None:
    for option in options:
        if vacuum_clean_kind(option) == kind:
            return option
    return None


def decode_bat_percent(raw: Any) -> int | None:
    """Matter BatPercentRemaining is 0-200 in half-percent units. 0 and 255 are unknown."""
    n = event_number(raw)
    if n is None:
        return None
    value = int(round(n))
    if value <= 0 or value == 255 or value > 200:
        return None
    percent = int(round(value / 2.0))
    if percent < 1:
        return None
    return min(100, percent)


def battery_from_node(attributes: dict[str, Any], preferred: int) -> tuple[int | None, int | None, bool]:
    percent: int | None = None
    charge_state: int | None = None
    endpoints: list[int] = []
    for ep in [preferred, 0, 1, 2, 3, *endpoint_ids(attributes)]:
        if ep not in endpoints:
            endpoints.append(ep)
    for ep in endpoints:
        raw_state = attr_num(attributes, ep, POWER_SOURCE, ATTR_BAT_CHARGE_STATE)
        found = decode_bat_percent(attr_raw(attributes, ep, POWER_SOURCE, ATTR_BAT_PERCENT_REMAINING))
        if raw_state is not None and charge_state is None:
            try:
                charge_state = int(raw_state)
            except (TypeError, ValueError):
                charge_state = None
        if found is not None and percent is None:
            percent = found
    return percent, charge_state, charge_is_complete(charge_state, percent)


def vacuum_clean_kind(option: dict[str, Any] | None) -> str:
    if not option:
        return ""
    label = str(option.get("label") or "").lower().replace("&", " ").replace("+", " ")
    has_vac_tag = mode_has_tag(option, CLEAN_VACUUM)
    has_mop_tag = mode_has_tag(option, CLEAN_MOP)
    # Spec: DeepClean=0x4000, Vacuum=0x4001, Mop=0x4002, VacuumThenMop=0x4003.
    has_combo_tag = mode_has_tag(option, CLEAN_VACUUM_THEN_MOP)
    has_deep_tag = mode_has_tag(option, CLEAN_DEEP)
    has_vac_word = any(word in label for word in ("vac", "sweep"))
    has_mop_word = "mop" in label
    if has_combo_tag or (has_vac_tag and has_mop_tag) or (has_vac_word and has_mop_word):
        return "vacuum_mop"
    if (has_mop_tag and not has_vac_tag) or (has_mop_word and not has_vac_word):
        return "mop"
    if has_vac_tag or has_vac_word:
        return "vacuum"
    # DeepClean alone is intensity (suction), not mopping.
    if has_deep_tag:
        return "vacuum"
    if any(word in label for word in ("quiet", "auto", "standard", "normal", "quick", "strong", "turbo", "deep")):
        return "vacuum"
    return ""


def pick_vacuum_clean_option(clean_modes: list[dict[str, Any]]) -> dict[str, Any] | None:
    """Best Clean Mode for a vacuum-only Start — prefer Vacuum tag, never mop."""
    # Prefer the Vacuum ModeTag (0x4001). Never DeepClean-first — that used to
    # steal Vacuum's old wrong constant and trigger mop-rack refusals.
    tagged = pick_mode(clean_modes, (CLEAN_VACUUM,), ("vacuum", "vac", "sweep"))
    if (
        tagged
        and not mode_is_mapping(tagged, run_mode=False)
        and vacuum_clean_kind(tagged) == "vacuum"
    ):
        return tagged
    only = pick_clean_kind(clean_modes, "vacuum")
    if only and not mode_is_mapping(only, run_mode=False):
        return only
    for item in clean_modes:
        if mode_is_mapping(item, run_mode=False):
            continue
        if vacuum_clean_kind(item) == "vacuum" and mode_has_tag(item, CLEAN_VACUUM):
            return item
    for item in clean_modes:
        if mode_is_mapping(item, run_mode=False):
            continue
        if vacuum_clean_kind(item) == "vacuum":
            return item
    for item in clean_modes:
        if mode_is_mapping(item, run_mode=False):
            continue
        label = str(item.get("label") or "").lower()
        if "mop" in label:
            continue
        if mode_has_tag(item, CLEAN_MOP) or mode_has_tag(item, CLEAN_VACUUM_THEN_MOP):
            continue
        return item
    return None


def vacuum_payload(attributes: dict[str, Any], endpoint: int) -> dict[str, Any]:
    run_modes = parse_mode_options(attr_raw(attributes, endpoint, RVC_RUN, ATTR_SUPPORTED_MODES))
    clean_modes = parse_mode_options(attr_raw(attributes, endpoint, RVC_CLEAN, ATTR_SUPPORTED_MODES))
    run_current = attr_num(attributes, endpoint, RVC_RUN, ATTR_CURRENT_MODE)
    clean_current = attr_num(attributes, endpoint, RVC_CLEAN, ATTR_CURRENT_MODE)
    op_raw = attr_num(attributes, endpoint, RVC_OPERATIONAL, ATTR_OPERATIONAL_STATE)
    op = int(op_raw) if op_raw is not None else None
    error_text = parse_operational_error(attr_raw(attributes, endpoint, RVC_OPERATIONAL, ATTR_OPERATIONAL_ERROR))
    run_option = next((row for row in run_modes if row["mode"] == int(run_current or -1)), None)
    clean_option = next((row for row in clean_modes if row["mode"] == int(clean_current or -1)), None)
    run_tags = [int(t) for t in (run_option.get("tags") if run_option else []) if isinstance(t, (int, float))]
    bat_percent, bat_state, charge_complete = battery_from_node(attributes, endpoint)
    plugged_in = bat_state in (BAT_CHARGE_IS_CHARGING, BAT_CHARGE_IS_AT_FULL_CHARGE)
    status = vacuum_status_label(
        op,
        run_tags,
        charge_complete=charge_complete,
        plugged_in=plugged_in,
        error_text=error_text,
    )
    areas, selected, area_endpoint = service_area_from_node(attributes, endpoint)
    if status in ("Emptying", "Refilling", "Washing") and (
        vacuum_clean_kind(clean_option) in ("", "vacuum")
    ):
        # Water-station trips are vac+mop (or mop), not a fault.
        if pick_clean_kind(clean_modes, "vacuum_mop") or pick_clean_kind(clean_modes, "mop"):
            clean_option = pick_clean_kind(clean_modes, "vacuum_mop") or clean_option
    can_vacuum = pick_clean_kind(clean_modes, "vacuum") is not None or clean_modes == []
    can_mop = pick_clean_kind(clean_modes, "mop") is not None or pick_clean_kind(clean_modes, "vacuum_mop") is not None
    can_vacuum_mop = (
        pick_clean_kind(clean_modes, "vacuum_mop") is not None
        or (can_vacuum and can_mop)
    )
    if status in ("Emptying", "Refilling", "Washing") and can_mop:
        can_vacuum_mop = True
    on = status in ("Cleaning", "Paused", "Emptying", "Washing", "Refilling")
    kind = vacuum_clean_kind(clean_option) or ("vacuum" if can_vacuum else "")
    if status in ("Emptying", "Refilling", "Washing") and kind in ("", "vacuum") and can_mop:
        kind = "vacuum_mop"
    return {
        "vacuum_status": status,
        "vacuum_clean": kind,
        "vacuum_op": op,
        "vacuum_error": error_text,
        "vacuum_run_mode": int(run_current) if run_current is not None else None,
        "vacuum_clean_mode": int(clean_current) if clean_current is not None else None,
        "vacuum_battery": bat_percent,
        "vacuum_charge_state": bat_state,
        "vacuum_charge_complete": charge_complete,
        "can_vacuum": can_vacuum,
        "can_mop": can_mop,
        "can_vacuum_mop": can_vacuum_mop,
        "can_pause": endpoint_has_cluster(attributes, endpoint, RVC_OPERATIONAL),
        "areas": areas,
        "selected_areas": selected,
        "area_endpoint": area_endpoint,
        "run_modes": run_modes,
        "clean_modes": clean_modes,
        "rvc_endpoint": endpoint,
        "on": on,
    }


def vacuum_response_status(result: Any) -> int:
    """ChangeToMode / SelectAreas / IM status. 0 = success.

    python-matter-server may return named fields or TLV numeric keys. Field 0 of
    ChangeToModeResponse / SelectAreasResponse is the cluster status enum.
    """
    if result is None or result is True:
        return 0
    if isinstance(result, dict):
        if "result" in result and not any(key in result for key in ("status", "Status", "0", 0)):
            return vacuum_response_status(result.get("result"))
        for key in ("status", "Status", "0", 0):
            if key not in result:
                continue
            val = result[key]
            if isinstance(val, dict):
                inner = dict_field(val, "value", "Value", "status", "Status", "0", 0)
                if isinstance(inner, (int, float)):
                    return int(inner)
                name = str(val.get("name") or val.get("Name") or "").lower().replace(" ", "")
                if name in ("success", "ksuccess"):
                    return 0
                if "invalidinmode" in name:
                    return 3
                if "unsupported" in name:
                    return CHIP_STATUS_UNSUPPORTED_CLUSTER
            if isinstance(val, (int, float)):
                return int(val)
            if isinstance(val, str):
                text = val.strip().lower().replace(" ", "")
                if text in ("0", "success", "ok", "ksuccess"):
                    return 0
                if "invalidinmode" in text:
                    return 3
                try:
                    return int(text, 0)
                except ValueError:
                    return CHIP_STATUS_FAILURE
        return write_status_code(result)
    return write_status_code(result)


def mode_command_status(result: Any) -> int:
    return vacuum_response_status(result)


def vacuum_command_status_label(name: str, status: int) -> str:
    code = int(status)
    if name == "ChangeToMode":
        labels = {1: "unsupported mode", 2: "generic failure", 3: "invalid in this mode"}
    elif name == "SelectAreas":
        labels = {1: "unsupported room", 2: "invalid in this mode", 3: "invalid rooms"}
    else:
        labels = {1: "unable to start", 2: "unable to complete", 3: "invalid in this state"}
    return labels.get(code) or str(code)


def vacuum_response_status_text(result: Any) -> str:
    """Optional StatusText from ChangeToModeResponse / SelectAreasResponse."""
    if not isinstance(result, dict):
        return ""
    if "result" in result and not any(key in result for key in ("statusText", "StatusText", "1", 1)):
        return vacuum_response_status_text(result.get("result"))
    for key in ("statusText", "StatusText", "1", 1):
        if key not in result:
            continue
        val = result[key]
        if isinstance(val, dict):
            inner = dict_field(val, "value", "Value", "statusText", "StatusText", "1", 1)
            text = str(inner or "").strip()
            if text:
                return text
            continue
        text = str(val or "").strip()
        if text and text.lower() not in ("genericfailure", "2", "0"):
            return text
    return ""


def vacuum_rpc_command(
    node_id: int,
    endpoint: int,
    cluster: int,
    name: str,
    payload: dict[str, Any],
    timeout: float = 18.0,
    timed_ms: int | None = None,
) -> dict[str, Any]:
    def send(nid: int | None = None) -> dict[str, Any]:
        use = node_id if nid is None else nid
        args: dict[str, Any] = {
            "node_id": use,
            "endpoint_id": endpoint,
            "cluster_id": cluster,
            "command_name": name,
            "payload": payload,
        }
        if timed_ms:
            args["timed_request_timeout_ms"] = int(timed_ms)
        rpc = matter_rpc(
            "device_command",
            args,
            timeout=timeout,
        )
        if not rpc.get("ok"):
            return rpc
        raw = rpc.get("result")
        status = vacuum_response_status(raw)
        if status:
            label = vacuum_command_status_label(name, status)
            detail = vacuum_response_status_text(raw)
            suffix = f": {detail}" if detail else ""
            return {
                "ok": False,
                "error": f"Vacuum rejected {name} ({label}{suffix})",
                "status": status,
            }
        return {"ok": True}

    return command_with_reconnect(node_id, send)


def vacuum_change_mode(
    node_id: int,
    endpoint: int,
    cluster: int,
    mode: int,
    *,
    device_id: str = "",
    row: dict[str, Any] | None = None,
    verify: bool = False,
    timed_ms: int | None = None,
) -> dict[str, Any]:
    last: dict[str, Any] = {"ok": False, "error": "Could not set vacuum mode"}
    # CHIP ChangeToMode.newMode defaults to 0 (Idle). Home Assistant sends only
    # {"newMode": n}. Aliases without that field (NewMode, "0") encode Idle and
    # undo Cleaning — toast still 0, wanted 1. Never send those.
    key = "vacuum_run_mode" if cluster == RVC_RUN else "vacuum_clean_mode"
    mode_n = int(mode)
    payloads: list[dict[str, Any]] = [{"newMode": mode_n}]

    def current_mode() -> int | None:
        try:
            raw = row.get(key) if row else None
            return int(raw) if raw is not None else None
        except (TypeError, ValueError):
            return None

    for payload in payloads:
        last = vacuum_rpc_command(
            node_id, endpoint, cluster, "ChangeToMode", payload, timed_ms=timed_ms
        )
        if is_transport_error(last):
            return last
        if not verify or row is None:
            if last.get("ok"):
                return last
            continue
        for _ in range(3):
            live = refresh_vacuum_capabilities(node_id, endpoint, device_id)
            if live:
                row.update(live)
            current = current_mode()
            if current is not None and current == mode_n:
                return {**last, "ok": True}
            if last.get("ok") and current is None:
                return last
            if VACUUM_MODE_SETTLE_S <= 0:
                break
            time.sleep(VACUUM_MODE_SETTLE_S)
    if verify and row is not None:
        current = current_mode()
        if current is not None and current != mode_n:
            return {
                "ok": False,
                "error": last.get("error")
                or f"Vacuum did not change mode (still {current}, wanted {mode})",
                "status": last.get("status"),
            }
    return last


def vacuum_select_areas(node_id: int, endpoint: int, areas: list[int]) -> dict[str, Any]:
    last: dict[str, Any] = {"ok": False, "error": "Could not select rooms"}
    ids = [int(item) for item in areas]
    payloads: list[dict[str, Any]] = [{"newAreas": ids}]
    for payload in payloads:
        last = vacuum_rpc_command(node_id, endpoint, SERVICE_AREA, "SelectAreas", payload)
        if last.get("ok") or is_transport_error(last) or is_unsupported_cluster(last):
            return last
    return last


def selected_area_ids(row: dict[str, Any]) -> list[int]:
    out: list[int] = []
    for item in row.get("selected_areas") or []:
        try:
            out.append(int(item))
        except (TypeError, ValueError):
            continue
    return out


def parse_operational_error(raw: Any) -> str:
    current = unwrap_attr(raw)
    if current in (None, 0, "0"):
        return ""
    # Matter ErrorStateStruct is often a list/tuple: [errorStateID, label, details].
    # SwitchBot leaves the dock with OperationalState=Error and [0] (NoError).
    label = ""
    code = 0
    if isinstance(current, (list, tuple)):
        if not current:
            return ""
        try:
            code = int(current[0]) if current[0] is not None else 0
        except (TypeError, ValueError):
            code = 0
        if len(current) > 1 and current[1] is not None:
            label = str(current[1]).strip()
    elif isinstance(current, (int, float)):
        code = int(current)
    elif isinstance(current, dict):
        val = dict_field(
            current,
            "errorStateID",
            "error_state_id",
            "ErrorStateID",
            "0",
            0,
        )
        try:
            code = int(val) if val is not None else 0
        except (TypeError, ValueError):
            code = 0
        label = str(
            dict_field(current, "errorStateLabel", "error_state_label", "ErrorStateLabel", "1", 1)
            or ""
        ).strip()
    else:
        return str(current).strip()
    if code == 0 and not label:
        return ""
    names = {
        1: "Unable to start",
        2: "Unable to complete",
        3: "Command invalid in this state",
        0x40: "Failed to find dock",
        0x41: "Stuck",
        0x42: "Dust bin missing",
        0x43: "Dust bin full",
        0x44: "Water tank empty",
        0x45: "Water tank missing",
        0x46: "Water tank lid open",
        0x47: "Mop pad missing",
        0x48: "Low battery",
        0x49: "Cannot reach target",
        0x4A: "Dirty water tank full",
        0x4B: "Dirty water tank missing",
        0x4C: "Wheels jammed",
        0x4D: "Brush jammed",
        0x4E: "Navigation sensor obscured",
    }
    # Prefer canonical names so camelCase device labels still match service heuristics.
    if code and code in names:
        return names[code]
    if label:
        return label
    return f"Error {code}" if code else ""


def read_result_attributes(result: Any) -> dict[str, Any]:
    attrs: dict[str, Any] = {}
    current = result
    if isinstance(current, dict) and "result" in current and not any(
        "/" in str(key) for key in current if key != "result"
    ):
        current = current.get("result")
    if isinstance(current, dict):
        for path, value in current.items():
            parsed = parse_attr_path(path)
            if parsed is None:
                continue
            endpoint, cluster, attr = parsed
            attrs[attr_key(endpoint, cluster, attr)] = value
        return attrs
    if isinstance(current, list):
        for item in current:
            if isinstance(item, dict):
                path = item.get("attribute_path") or item.get("path") or item.get("0")
                value = item.get("value") if "value" in item else item.get("1")
                parsed = parse_attr_path(path)
                if parsed is None:
                    continue
                endpoint, cluster, attr = parsed
                attrs[attr_key(endpoint, cluster, attr)] = value
            elif isinstance(item, (list, tuple)) and len(item) >= 2:
                path = item[0] if len(item) == 2 else item[1]
                value = item[-1]
                parsed = parse_attr_path(path)
                if parsed is None:
                    continue
                endpoint, cluster, attr = parsed
                attrs[attr_key(endpoint, cluster, attr)] = value
    return attrs


VACUUM_READ_ATTRS = (
    (RVC_RUN, ATTR_SUPPORTED_MODES),
    (RVC_RUN, ATTR_CURRENT_MODE),
    (RVC_CLEAN, ATTR_SUPPORTED_MODES),
    (RVC_CLEAN, ATTR_CURRENT_MODE),
    (RVC_OPERATIONAL, ATTR_OPERATIONAL_STATE),
    (RVC_OPERATIONAL, ATTR_OPERATIONAL_ERROR),
    (SERVICE_AREA, ATTR_SUPPORTED_AREAS),
    (SERVICE_AREA, ATTR_SUPPORTED_MAPS),
    (SERVICE_AREA, ATTR_SELECTED_AREAS),
    (POWER_SOURCE, ATTR_BAT_PERCENT_REMAINING),
    (POWER_SOURCE, ATTR_BAT_CHARGE_STATE),
)
VACUUM_STATUS_ATTRS = (
    (RVC_RUN, ATTR_CURRENT_MODE),
    (RVC_OPERATIONAL, ATTR_OPERATIONAL_STATE),
    (RVC_OPERATIONAL, ATTR_OPERATIONAL_ERROR),
    (POWER_SOURCE, ATTR_BAT_PERCENT_REMAINING),
    (POWER_SOURCE, ATTR_BAT_CHARGE_STATE),
)
VACUUM_RUNTIME_KEYS = (
    "vacuum_op",
    "vacuum_status",
    "vacuum_activity",
    "vacuum_error",
    "vacuum_run_mode",
    "vacuum_battery",
    "vacuum_charge_state",
    "vacuum_charge_complete",
    "on",
)


def apply_live_vacuum_activity(device_id: str, payload: dict[str, Any]) -> dict[str, Any]:
    live = dict(live_row(device_id) or {})
    merged = {**live, **payload}
    try:
        op = int(merged["vacuum_op"]) if merged.get("vacuum_op") is not None else None
    except (TypeError, ValueError):
        op = None
    tags = live_vacuum_tags(merged)
    try:
        charge_state = (
            int(merged["vacuum_charge_state"]) if merged.get("vacuum_charge_state") is not None else None
        )
    except (TypeError, ValueError):
        charge_state = None
    plugged_in = charge_state in (BAT_CHARGE_IS_CHARGING, BAT_CHARGE_IS_AT_FULL_CHARGE)
    error_text = merged.get("vacuum_error")
    activity = next_vacuum_activity(
        op,
        tags,
        live.get("vacuum_activity"),
        plugged_in=plugged_in,
        error_text=error_text,
    )
    payload = dict(payload)
    payload["vacuum_activity"] = activity
    payload["vacuum_status"] = vacuum_status_label(
        op,
        tags,
        charge_complete=bool(merged.get("vacuum_charge_complete")),
        activity=activity,
        plugged_in=plugged_in,
        error_text=error_text,
    )
    payload["on"] = payload["vacuum_status"] in ("Cleaning", "Paused")
    return payload


def refresh_vacuum_capabilities(
    node_id: int,
    endpoint: int,
    device_id: str = "",
    *,
    status_only: bool = False,
) -> dict[str, Any]:
    attrs = dict(node_attributes(node_id) or {})
    endpoints: list[int] = []
    for ep in [endpoint, 0, *endpoint_ids(attrs), 1, 2, 3]:
        if ep not in endpoints:
            endpoints.append(ep)
    want = VACUUM_STATUS_ATTRS if status_only else VACUUM_READ_ATTRS
    paths = [attr_key(ep, cluster, attr) for ep in endpoints for cluster, attr in want]
    rpc = matter_rpc(
        "read_attribute",
        {"node_id": node_id, "attribute_path": paths},
        timeout=18.0 if not status_only else 3.0,
        retries=1,
        channel=POLL_CHANNEL if status_only else CMD_CHANNEL,
        listen=not status_only,
    )
    if rpc.get("ok"):
        attrs.update(read_result_attributes(rpc.get("result")))
    if not attrs:
        return dict(live_row(device_id) or {})
    rvc_ep = endpoint
    for ep in endpoints:
        if endpoint_has_cluster(attrs, ep, RVC_RUN) or endpoint_has_cluster(attrs, ep, RVC_OPERATIONAL):
            rvc_ep = ep
            break
    payload = vacuum_payload(attrs, rvc_ep)
    if device_id:
        payload = apply_live_vacuum_activity(device_id, payload)
        patch = payload
        if status_only:
            patch = {key: payload[key] for key in VACUUM_RUNTIME_KEYS if key in payload}
        if patch.get("vacuum_battery") is None:
            patch.pop("vacuum_battery", None)
        patch_live_device(device_id, patch)
    return payload


def poll_vacuum_attributes() -> None:
    global _vacuum_poll_at
    if poll_paused():
        return
    now = time.time()
    if now < _vacuum_poll_at:
        return
    _vacuum_poll_at = now + VACUUM_POLL_INTERVAL_S
    for row in current_live_devices():
        if poll_paused():
            return
        if not isinstance(row, dict) or str(row.get("kind") or "") != "vacuum":
            continue
        if row.get("available") is False:
            continue
        nid, ep = row_node_endpoint(row)
        if nid <= 0 or ep <= 0:
            continue
        try:
            refresh_vacuum_capabilities(
                nid, ep, str(row.get("id") or ""), status_only=True
            )
        except Exception as exc:  # noqa: BLE001
            print(f"vacuum attribute read failed: {exc}", flush=True)


def set_vacuum_command(
    node_id: int,
    endpoint: int,
    action: str,
    body: dict[str, Any],
    device_id: str = "",
) -> dict[str, Any]:
    row = dict(live_row(device_id) or {}) if device_id else {}
    if action in ("start", "mop", "vacuum", "on", "dock", "pause", "resume", "select_areas", "rooms"):
        live = refresh_vacuum_capabilities(node_id, endpoint, device_id)
        if live:
            row.update(live)
    run_modes = list(row.get("run_modes") or [])
    clean_modes = list(row.get("clean_modes") or [])
    areas = list(row.get("areas") or [])
    try:
        area_endpoint = int(row.get("area_endpoint") or endpoint)
    except (TypeError, ValueError):
        area_endpoint = endpoint
    try:
        rvc_ep = int(row.get("rvc_endpoint") or endpoint)
        if rvc_ep <= 0:
            rvc_ep = endpoint
    except (TypeError, ValueError):
        rvc_ep = endpoint
    want_clean = str(body.get("clean_mode") or body.get("mode") or "").strip().lower()
    if action in ("mop",):
        want_clean = "mop"
    elif action in ("vacuum", "vac"):
        want_clean = "vacuum"
    requested_areas = body.get("areas")
    all_ids = [int(item["id"]) for item in areas if isinstance(item, dict) and "id" in item]
    all_rooms = requested_areas in ("all", True) or requested_areas is None
    requested_ids: list[int] | None
    if isinstance(requested_areas, list):
        requested_ids = []
        for item in requested_areas:
            try:
                requested_ids.append(int(item))
            except (TypeError, ValueError):
                continue
        all_rooms = not requested_ids or set(requested_ids) == set(all_ids)
        if not requested_ids:
            requested_ids = list(all_ids)
    elif all_rooms:
        requested_ids = list(all_ids)
    else:
        requested_ids = None

    def sync_row() -> dict[str, Any]:
        live = refresh_vacuum_capabilities(node_id, endpoint, device_id)
        if live:
            row.update(live)
        return row

    def settle_mode() -> None:
        if VACUUM_MODE_SETTLE_S > 0:
            time.sleep(VACUUM_MODE_SETTLE_S)

    def settle_start() -> None:
        if VACUUM_START_SETTLE_S > 0:
            time.sleep(VACUUM_START_SETTLE_S)

    def run_op() -> int | None:
        try:
            return int(row["vacuum_op"]) if row.get("vacuum_op") is not None else None
        except (TypeError, ValueError):
            return None

    def charge_complete() -> bool:
        return bool(row.get("vacuum_charge_complete"))

    def plugged_in() -> bool:
        try:
            state = int(row["vacuum_charge_state"]) if row.get("vacuum_charge_state") is not None else None
        except (TypeError, ValueError):
            state = None
        return state in (BAT_CHARGE_IS_CHARGING, BAT_CHARGE_IS_AT_FULL_CHARGE) or charge_complete()

    def at_charger() -> bool:
        status = str(row.get("vacuum_status") or "")
        if run_op() in (OP_DOCKED, OP_CHARGING) or status in ("Docked", "Charging"):
            return True
        # Stopped/Idle on the pad (common after charge complete on K11+ / S10).
        if status == "Idle" and plugged_in():
            return True
        if run_op() in (None, OP_STOPPED) and plugged_in():
            return True
        # K11+ has no Matter PowerSource — Idle/Stopped is almost always the pad
        # (survey: battery ✕). Without this, Start retries think the robot is
        # off-pad and skip the all-room SelectAreas fallback.
        if status == "Idle" and run_op() in (None, OP_STOPPED):
            return True
        return False

    def actively_charging() -> bool:
        if charge_complete():
            return False
        return run_op() == OP_CHARGING or str(row.get("vacuum_status") or "") == "Charging"

    def stuck_on_dock() -> bool:
        status = str(row.get("vacuum_status") or "")
        if run_op() == OP_DOCKED or status == "Docked":
            return True
        if status == "Idle" and plugged_in():
            return True
        return status == "Idle" and run_op() in (None, OP_STOPPED)

    def still_docked() -> bool:
        return at_charger()

    attempts: list[dict[str, Any]] = []

    def finish(rpc: dict[str, Any] | None = None) -> dict[str, Any]:
        status = str(row.get("vacuum_status") or "")
        op = run_op()
        running = status in ("Cleaning", "Paused", "Emptying", "Washing", "Refilling") or op == OP_RUNNING
        base = {
            "vacuum_clean": want_clean or "vacuum",
            "selected_areas": requested_ids or all_ids,
        }
        if status == "Mapping":
            return {
                "ok": False,
                "on": False,
                "vacuum_status": "Mapping",
                "error": "Vacuum started mapping instead of cleaning",
                **base,
            }
        if status == "Error" or (op == OP_ERROR and vacuum_error_is_real(row.get("vacuum_error"))):
            detail = str(row.get("vacuum_error") or (rpc or {}).get("error") or "").strip()
            return {
                "ok": False,
                "on": False,
                "vacuum_status": "Error",
                "error": f"Vacuum error ({detail})" if detail else "Vacuum reported an error",
                **base,
            }
        # Leftover Cleaning CurrentMode while Charging/Docked is not started.
        if op in (OP_DOCKED, OP_CHARGING) or stuck_on_dock() or status in ("Charging", "Docked"):
            detail = str((rpc or {}).get("error") or "").strip()
            return {
                "ok": False,
                "on": False,
                "vacuum_status": "Docked",
                "error": f"Vacuum did not start ({detail})" if detail else "Vacuum did not start",
                **base,
            }
        if running:
            return {**(rpc or {"ok": True}), "ok": True, "on": True, "vacuum_status": status, **base}
        if status == "Returning" or run_op() == OP_SEEKING:
            detail = str((rpc or {}).get("error") or "").strip()
            return {
                "ok": False,
                "on": False,
                "vacuum_status": "Returning",
                "error": f"Vacuum did not start ({detail})" if detail else "Vacuum is returning to the dock",
                **base,
            }
        return {
            "ok": False,
            "on": False,
            "vacuum_status": status or "Idle",
            "error": (rpc or {}).get("error") or "Could not start the vacuum",
            **base,
        }

    if action in ("select_areas", "rooms"):
        if requested_ids is None:
            return {"ok": False, "error": "Pick rooms"}
        rpc = vacuum_select_areas(node_id, area_endpoint, requested_ids)
        if rpc.get("ok"):
            rpc = {**rpc, "selected_areas": requested_ids}
        return rpc

    if action in ("pause",):
        rpc = vacuum_rpc_command(node_id, rvc_ep, RVC_OPERATIONAL, "Pause", {})
        if rpc.get("ok"):
            rpc = {**rpc, "on": True, "vacuum_status": "Paused", "vacuum_activity": "paused"}
        return rpc
    paused = str(row.get("vacuum_status") or "") == "Paused" or run_op() == OP_PAUSED
    if action in ("resume",) or (action in ("start", "on") and paused):
        rpc = vacuum_rpc_command(node_id, rvc_ep, RVC_OPERATIONAL, "Resume", {})
        if rpc.get("ok"):
            rpc = {**rpc, "on": True, "vacuum_status": "Cleaning", "vacuum_activity": "cleaning"}
        return rpc
    if action in ("dock", "go_home", "off", "stop"):
        rpc = vacuum_rpc_command(node_id, rvc_ep, RVC_OPERATIONAL, "GoHome", {})
        if not rpc.get("ok") and not is_transport_error(rpc):
            idle = pick_mode(run_modes, (RUN_IDLE,), ("idle", "dock", "stop"))
            if idle is not None:
                rpc = vacuum_change_mode(node_id, rvc_ep, RVC_RUN, int(idle["mode"]))
        if rpc.get("ok"):
            rpc = {
                **rpc,
                "on": False,
                "vacuum_status": "Returning",
                "vacuum_activity": "returning",
            }
        return rpc

    if action in ("mop", "vacuum", "vac", "vacuum_mop"):
        # Preference only — SwitchBot K11+/S10 refuse Clean Mode ChangeToMode on
        # the pad (GenericFailure toast). Apple Home also keeps Vacuum/Mop as a
        # tile preference; Start uses Run Mode Cleaning.
        kind = want_clean or action
        if kind in ("vac",):
            kind = "vacuum"
        if kind == "mop":
            if pick_clean_kind(clean_modes, "mop") is None and clean_modes:
                return {"ok": False, "error": "This vacuum cannot mop"}
            return {"ok": True, "vacuum_clean": "mop"}
        if kind in ("vacuum_mop", "both"):
            return {"ok": True, "vacuum_clean": "vacuum_mop"}
        return {"ok": True, "vacuum_clean": "vacuum"}

    cleaning = pick_cleaning_run_mode(run_modes)
    if cleaning is None:
        return {"ok": False, "error": "This vacuum has no Cleaning mode"}
    idle = pick_mode(run_modes, (RUN_IDLE,), ("idle", "dock", "stop"))

    def try_cleaning(*, verify: bool = True) -> dict[str, Any]:
        # Timed invoke while on the pad — untimed ChangeToMode often GenericFailure
        # on K11+ Charging/Idle dock (4.0.93 era).
        return vacuum_change_mode(
            node_id,
            rvc_ep,
            RVC_RUN,
            int(cleaning["mode"]),
            device_id=device_id,
            row=row,
            verify=verify,
            timed_ms=3000 if at_charger() else None,
        )

    def try_idle() -> dict[str, Any] | None:
        if idle is None:
            return None
        rpc = vacuum_change_mode(
            node_id,
            rvc_ep,
            RVC_RUN,
            int(idle["mode"]),
            device_id=device_id,
            row=row,
            verify=False,
        )
        attempts.append(rpc)
        return rpc

    def live_clean_kind() -> str:
        try:
            current = int(row["vacuum_clean_mode"]) if row.get("vacuum_clean_mode") is not None else None
        except (TypeError, ValueError):
            current = None
        if current is None:
            return str(row.get("vacuum_clean") or "")
        option = next((item for item in clean_modes if int(item.get("mode") or -1) == current), None)
        return vacuum_clean_kind(option) or str(row.get("vacuum_clean") or "")

    def prepare_clean_mode() -> dict[str, Any] | None:
        """Set RVC Clean Mode before Run Cleaning. Returns an error to abort Start.

        Vac/Mop chips are preference-only, so Matter may still be in mop/Vac+mop.
        Starting while mop-mode is active → "Refuse to start mopping" without a
        mop rack. Prefer Vacuum tag 0x4001 (never DeepClean 0x4000 first — that
        was the swapped-constant bug that left mop CurrentMode and mop-rack
        refusals).
        """
        if not clean_modes:
            return None
        kind = (want_clean or "vacuum").strip().lower()
        if kind in ("vac",):
            kind = "vacuum"
        if kind in ("both",):
            kind = "vacuum_mop"
        option = None
        if kind == "mop":
            option = pick_clean_kind(clean_modes, "mop")
        elif kind == "vacuum_mop":
            option = pick_clean_kind(clean_modes, "vacuum_mop") or pick_clean_kind(clean_modes, "mop")
        else:
            option = pick_vacuum_clean_option(clean_modes)
        if option is None or mode_is_mapping(option, run_mode=False):
            # No vacuum/suction mode to select — still try Run Cleaning (Apple path)
            # rather than hard-abort; device StatusText will explain mop-rack cases.
            return None
        if kind == "vacuum" and vacuum_clean_kind(option) in ("mop", "vacuum_mop"):
            return None
        try:
            current = int(row["vacuum_clean_mode"]) if row.get("vacuum_clean_mode") is not None else None
        except (TypeError, ValueError):
            current = None
        if current is not None and current == int(option["mode"]):
            return None
        rpc = vacuum_change_mode(
            node_id,
            rvc_ep,
            RVC_CLEAN,
            int(option["mode"]),
            device_id=device_id,
            row=row,
            verify=True,
            timed_ms=3000 if at_charger() else None,
        )
        attempts.append(rpc)
        if is_transport_error(rpc):
            return rpc
        settle_mode()
        sync_row()
        now = live_clean_kind()
        if kind == "vacuum" and now in ("mop", "vacuum_mop"):
            detail = str(rpc.get("error") or "").strip()
            # Still attempt Run Cleaning after a soft failure — mop rack StatusText
            # on Cleaning is clearer than blocking here when modes are mis-tagged.
            if detail and "mop" in detail.lower():
                return {
                    "ok": False,
                    "error": detail,
                    "status": rpc.get("status"),
                }
            return None
        if kind in ("mop", "vacuum_mop") and not rpc.get("ok"):
            # Surface mop-rack StatusText instead of a vague Run Cleaning failure.
            return rpc
        return None

    def started_ok(rpc: dict[str, Any]) -> dict[str, Any] | None:
        if not rpc.get("ok"):
            return None
        status = str(row.get("vacuum_status") or "")
        op = run_op()
        if status == "Mapping":
            return finish(rpc)
        if vacuum_error_is_real(row.get("vacuum_error")):
            return finish(rpc)
        if op == OP_DOCKED:
            return finish(rpc)
        # SwitchBot often keeps OperationalState=Charging briefly after it
        # accepts Cleaning — treat that as started (same as pre-58).
        if op == OP_CHARGING:
            pass
        elif at_charger() and status not in ("Cleaning", "Paused"):
            return None
        battery = row.get("vacuum_battery")
        return {
            **rpc,
            "ok": True,
            "on": True,
            "vacuum_status": "Cleaning",
            "vacuum_activity": "cleaning",
            "vacuum_clean": want_clean or "vacuum",
            "selected_areas": requested_ids or all_ids,
            **({"vacuum_battery": battery} if battery is not None else {}),
        }

    def area_strategies() -> list[list[int] | None]:
        """SelectAreas payloads to try before/with Cleaning. None = skip SelectAreas.

        SwitchBot treats SelectAreas([]) as "no rooms" — Cleaning stays Idle.
        Always send real room IDs (all rooms = every ID; subset = those IDs).
        Actively Charging: skip SelectAreas (4.0.93).
        """
        if actively_charging():
            return [None]
        if not areas and not all_ids:
            return [None]
        if all_rooms:
            return [list(all_ids), None] if all_ids else [None]
        ids = list(requested_ids or [])
        return [ids, None] if ids else [None]

    def run_mode_needs_idle_reset() -> bool:
        """Only Idle-reset when CurrentMode is leftover Cleaning/Mapping."""
        if idle is None:
            return False
        try:
            current = int(row["vacuum_run_mode"]) if row.get("vacuum_run_mode") is not None else None
        except (TypeError, ValueError):
            current = None
        if current is None:
            return True
        return current != int(idle["mode"])

    def run_clean_pass(select: list[int] | None) -> tuple[dict[str, Any] | None, dict[str, Any]]:
        if select is not None:
            areas_prep = vacuum_select_areas(node_id, area_endpoint, select)
            attempts.append(areas_prep)
            if is_transport_error(areas_prep):
                return areas_prep, areas_prep
            # SelectAreas may fail — still try Cleaning with that strategy.
            if areas_prep.get("ok"):
                settle_mode()
                sync_row()
                # Re-select if SelectedAreas did not stick (K11+ Maps quirk).
                if set(selected_area_ids(row)) != set(select):
                    again = vacuum_select_areas(node_id, area_endpoint, select)
                    attempts.append(again)
                    if again.get("ok"):
                        settle_mode()
                        sync_row()
        started_rpc = try_cleaning(verify=True)
        attempts.append(started_rpc)
        if is_transport_error(started_rpc):
            return started_rpc, started_rpc
        settle_start()
        sync_row()
        return started_ok(started_rpc), started_rpc

    def try_strategies() -> tuple[dict[str, Any] | None, dict[str, Any]]:
        last: dict[str, Any] = {"ok": False, "error": "Could not start the vacuum"}
        for select in area_strategies():
            done, started = run_clean_pass(select)
            last = started
            if done is not None:
                return done, started
            # Keep trying other SelectAreas shapes while still on the pad /
            # Cleaning GenericFailure. Never Mapping. No Operational Start (K11+).
            if int(started.get("status") or 0) not in (2, 3) and not still_docked():
                break
        return None, last

    # Clean Mode first (leave mop/Vac+mop when user wants Vacuum), then room
    # IDs, then timed Cleaning. Never Mapping. No Operational Start (K11+).
    clean_err = prepare_clean_mode()
    if clean_err is not None:
        if is_transport_error(clean_err):
            return clean_err
        detail = str(clean_err.get("error") or "Could not set clean mode")
        return finish({**clean_err, "ok": False, "error": f"{detail} [matter v{AGENT_VERSION}]"})
    done, started = try_strategies()
    if done is not None:
        return done

    status_code = int(started.get("status") or 0)
    # Leftover Cleaning/Mapping CurrentMode → Idle, then retry strategies.
    if (status_code in (2, 3) or still_docked()) and run_mode_needs_idle_reset():
        try_idle()
        settle_mode()
        sync_row()
        clean_err = prepare_clean_mode()
        if clean_err is not None:
            if is_transport_error(clean_err):
                return clean_err
            detail = str(clean_err.get("error") or "Could not set clean mode")
            return finish({**clean_err, "ok": False, "error": f"{detail} [matter v{AGENT_VERSION}]"})
        done, started = try_strategies()
        if done is not None:
            return done
    elif status_code in (2, 3) or still_docked():
        # Already Idle: one more pass (no no-op Idle ChangeToMode).
        settle_mode()
        clean_err = prepare_clean_mode()
        if clean_err is not None:
            if is_transport_error(clean_err):
                return clean_err
            detail = str(clean_err.get("error") or "Could not set clean mode")
            return finish({**clean_err, "ok": False, "error": f"{detail} [matter v{AGENT_VERSION}]"})
        done, started = try_strategies()
        if done is not None:
            return done
    # Resume only when paused — K11 accepts Resume but Charging+Resume → Error.
    if str(row.get("vacuum_status") or "") == "Paused" or run_op() == OP_PAUSED:
        resumed = vacuum_rpc_command(node_id, rvc_ep, RVC_OPERATIONAL, "Resume", {})
        attempts.append(resumed)
        if resumed.get("ok") and not is_transport_error(resumed):
            settle_start()
            sync_row()
            done = started_ok({**resumed, "ok": True})
            if done is not None:
                return done

    if int(started.get("status") or 0) == 2 and at_charger():
        detail = str(started.get("error") or "generic failure")
        started = {
            **started,
            "error": f"Vacuum refused Matter start from the dock ({detail}) [matter v{AGENT_VERSION}]",
        }
    elif int(started.get("status") or 0) == 2:
        detail = str(started.get("error") or "generic failure")
        started = {
            **started,
            "error": f"{detail} [matter v{AGENT_VERSION}]",
        }
    return finish(started)


def fallback_kind(attributes: dict[str, Any], endpoint: int) -> str:
    if endpoint_looks_heater(attributes, endpoint):
        return "heater"
    if endpoint_looks_vacuum(attributes, endpoint):
        return "vacuum"
    if endpoint_looks_sensor(attributes, endpoint):
        return "sensor"
    if endpoint_has_cluster(attributes, endpoint, COLOR_CONTROL) or endpoint_has_cluster(
        attributes, endpoint, LEVEL_CONTROL
    ):
        return "light"
    return "switch"


_CLIMATE_METRIC_TAIL = re.compile(
    r"(?i)(?:\s*[-–—:/|]\s*|\s+)(temperature|temp|humidity|humid|rh)\.?$"
)


def climate_name_stem(name: str) -> str:
    """Drop a trailing Temperature / Humidity label so both halves share one title."""
    text = str(name or "").strip()
    prev = None
    while text and text != prev:
        prev = text
        text = _CLIMATE_METRIC_TAIL.sub("", text).strip(" -–—:/|")
    return text


def combined_climate_name(rows: list[dict[str, Any]]) -> str:
    stems: list[str] = []
    seen: set[str] = set()
    for row in rows:
        stem = climate_name_stem(str(row.get("name") or ""))
        key = stem.lower()
        if stem and key not in seen:
            seen.add(key)
            stems.append(stem)
    if len(stems) == 1:
        return stems[0]
    if len(stems) >= 2:
        first, second = stems[0], stems[1]
        count = 0
        for left, right in zip(first, second):
            if left.lower() != right.lower():
                break
            count += 1
        prefix = first[:count].strip(" -–—:/|")
        if len(prefix) >= 3:
            return prefix
    for row in rows:
        product = str(row.get("product") or "").strip()
        if product and product.lower() not in ("sensor", "matter"):
            return product
    if stems:
        return stems[0]
    return str((rows[0].get("name") if rows else "") or "Sensor")


def climate_status_text(row: dict[str, Any]) -> str:
    parts: list[str] = []
    temp = row.get("temperature")
    if temp is not None:
        parts.append(f"{temp}°")
    hum = row.get("humidity")
    if hum is not None:
        try:
            parts.append(f"{int(round(float(hum)))}% RH")
        except (TypeError, ValueError):
            pass
    return " · ".join(parts)


def _climate_node_id(row: dict[str, Any]) -> int:
    try:
        node_id = int(row.get("node_id") or 0)
    except (TypeError, ValueError):
        node_id = 0
    if node_id > 0:
        return node_id
    ident = str(row.get("id") or "")
    head = ident.split(":", 1)[0]
    if head.isdigit():
        return int(head)
    return 0


def _climate_endpoint(row: dict[str, Any]) -> int:
    try:
        endpoint = int(row.get("endpoint") or 0)
    except (TypeError, ValueError):
        endpoint = 0
    if endpoint > 0:
        return endpoint
    ident = str(row.get("id") or "")
    if ":" not in ident:
        return 0
    tail = ident.split(":", 1)[1]
    return int(tail) if tail.isdigit() else 0


def is_split_climate_row(row: dict[str, Any]) -> bool:
    """A temperature or humidity endpoint with no contact, motion, or switch."""
    if not isinstance(row, dict):
        return False
    if str(row.get("kind") or "") not in ("sensor", ""):
        return False
    if row.get("has_open") or row.get("has_motion") or row.get("has_on_off"):
        return False
    if row.get("open") is not None or row.get("motion") is not None:
        return False
    return row.get("temperature") is not None or row.get("humidity") is not None


def index_climate_aliases(devices: list[dict[str, Any]]) -> None:
    global _climate_alias
    alias: dict[str, str] = {}
    for row in devices:
        if not isinstance(row, dict):
            continue
        canon = str(row.get("id") or "")
        endpoints = row.get("climate_endpoints")
        node_id = _climate_node_id(row)
        if canon == "" or node_id <= 0 or not isinstance(endpoints, list):
            continue
        for endpoint in endpoints:
            try:
                ep = int(endpoint)
            except (TypeError, ValueError):
                continue
            if ep > 0:
                alias[f"{node_id}:{ep}"] = canon
    _climate_alias = alias


def merge_split_climate_sensors(devices: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """One Home row when one Matter node exposes temperature and humidity apart.

    IKEA TIMMERFLOTTE (and Apple Home names like Workshop Temperature / Workshop
    Humidity) is one device with two endpoints. UniFi UP Sense already shows
    both readings on one line.
    """
    groups: dict[int, list[dict[str, Any]]] = {}
    for row in devices:
        if not is_split_climate_row(row):
            continue
        node_id = _climate_node_id(row)
        if node_id <= 0:
            continue
        groups.setdefault(node_id, []).append(row)
    drop: set[str] = set()
    merged_by_id: dict[str, dict[str, Any]] = {}
    for node_id, rows in groups.items():
        if len(rows) < 2:
            continue
        if not any(row.get("temperature") is not None for row in rows):
            continue
        if not any(row.get("humidity") is not None for row in rows):
            continue
        if all(row.get("temperature") is not None and row.get("humidity") is not None for row in rows):
            continue
        rows_sorted = sorted(rows, key=_climate_endpoint)
        base = dict(rows_sorted[0])
        endpoints: list[int] = []
        for row in rows_sorted:
            endpoint = _climate_endpoint(row)
            if endpoint > 0 and endpoint not in endpoints:
                endpoints.append(endpoint)
            if base.get("temperature") is None and row.get("temperature") is not None:
                base["temperature"] = row["temperature"]
            if base.get("humidity") is None and row.get("humidity") is not None:
                base["humidity"] = row["humidity"]
        base["available"] = any(row.get("available") is not False for row in rows_sorted)
        base["name"] = combined_climate_name(rows_sorted)
        base["status"] = climate_status_text(base)
        base["kind"] = "sensor"
        base["on"] = False
        base["climate_endpoints"] = endpoints
        base["node_id"] = node_id
        if endpoints:
            base["endpoint"] = endpoints[0]
        canon = str(base.get("id") or (f"{node_id}:{endpoints[0]}" if endpoints else ""))
        base["id"] = canon
        merged_by_id[canon] = base
        for endpoint in endpoints:
            key = f"{node_id}:{endpoint}"
            if key != canon:
                drop.add(key)
    out: list[dict[str, Any]] = []
    emitted: set[str] = set()
    for row in devices:
        if not isinstance(row, dict):
            continue
        rid = str(row.get("id") or "")
        if rid in drop:
            continue
        if rid in merged_by_id:
            if rid in emitted:
                continue
            emitted.add(rid)
            out.append(merged_by_id[rid])
            continue
        out.append(row)
    return out


def climate_canonical_id(node_id: int, endpoint: int, device_id: str) -> str:
    mapped = _climate_alias.get(f"{node_id}:{endpoint}")
    if mapped:
        return mapped
    for row in current_live_devices():
        if not isinstance(row, dict) or _climate_node_id(row) != node_id:
            continue
        endpoints = row.get("climate_endpoints")
        if not isinstance(endpoints, list):
            continue
        try:
            eps = [int(ep) for ep in endpoints]
        except (TypeError, ValueError):
            continue
        if endpoint in eps:
            return str(row.get("id") or device_id)
    return device_id


def coalesce_live_climate() -> None:
    global _live_devices
    with _live_lock:
        merged = merge_split_climate_sensors(list(_live_devices))
        _live_devices = merged
        index_climate_aliases(merged)


def flatten_nodes(raw: Any) -> list[dict[str, Any]]:
    nodes = nodes_from_result(raw)
    devices: list[dict[str, Any]] = []
    for node in nodes:
        node_id = int(node.get("node_id") or node.get("nodeId") or 0)
        available = bool(node.get("available", True))
        is_bridge = bool(node.get("is_bridge") or node.get("isBridge") or False)
        attributes = node.get("attributes") if isinstance(node.get("attributes"), dict) else {}
        vendor = attr_str(attributes, 0, BASIC_INFO, ATTR_VENDOR_NAME)
        product = attr_str(attributes, 0, BASIC_INFO, ATTR_PRODUCT_NAME)
        node_name = attr_str(attributes, 0, BASIC_INFO, ATTR_NODE_LABEL)
        source = node_name or product or vendor or f"Matter node {node_id}"
        ep_ids = endpoint_ids(attributes)
        node_has_thermo = any(ep != 0 and endpoint_looks_heater(attributes, ep) for ep in ep_ids)
        node_electrical = node_electrical_metrics(attributes)
        parent_names = bridged_parent_names(attributes, vendor, product, source)
        before = len(devices)
        for endpoint in sorted(ep_ids):
            if endpoint == 0:
                continue
            on_val = attr_raw(attributes, endpoint, ON_OFF, ATTR_ON_OFF)
            types = attr_raw(attributes, endpoint, DESCRIPTOR, ATTR_DEVICE_TYPES)
            type_ids = device_type_ids(types)
            kind = device_kind(types)
            parts = parts_list(attributes, endpoint)
            if is_composed_parent(type_ids, parts):
                continue
            label = endpoint_name(attributes, endpoint, vendor, product)
            inherited = parent_names.get(endpoint) or ""
            if inherited and (
                not label
                or looks_like_leftover_hue_endpoint(label, product, source, endpoint)
            ):
                label = inherited
            if looks_like_leftover_hue_endpoint(label, product, source, endpoint):
                continue
            if looks_like_matter_bridge_shell(
                {"name": label, "product": product, "source": source, "vendor": vendor}
            ):
                # Homebridge / HA Matter bridge host is not a controllable light.
                continue
            kind = classify_by_name(kind, label, vendor, product, source)
            if endpoint_looks_heater(attributes, endpoint):
                kind = "heater"
            elif endpoint_looks_vacuum(attributes, endpoint):
                kind = "vacuum"
            elif endpoint_looks_sensor(attributes, endpoint) and kind in ("other", "sensor"):
                kind = "sensor"
            elif kind == "other":
                if DEVTYPE_AGGREGATOR in type_ids and not endpoint_has_cluster(
                    attributes, endpoint, ON_OFF
                ) and not endpoint_looks_heater(attributes, endpoint) and not endpoint_looks_vacuum(
                    attributes, endpoint
                ) and not endpoint_looks_sensor(attributes, endpoint):
                    continue
                kind = fallback_kind(attributes, endpoint)
            if kind == "heater" and node_has_thermo and not endpoint_looks_heater(attributes, endpoint):
                continue
            has_on_off = on_val is not None or endpoint_has_cluster(attributes, endpoint, ON_OFF)
            if not has_on_off and (
                kind == "button" or endpoint_has_cluster(attributes, endpoint, 59)
            ):
                kind = "button"
            if not has_on_off and kind not in ("heater", "vacuum", "sensor", "button"):
                continue
            # Hue wall-switch / wall-module relays with On/Off are plain lights
            # (green On/Off tile). Custom names like Workbench still qualify via kind.
            if kind == "switch" and has_on_off and switch_row_is_load_relay(
                {
                    "name": label,
                    "product": product,
                    "source": source,
                    "vendor": vendor,
                    "has_on_off": True,
                    "kind": "switch",
                }
            ):
                kind = "light"
            is_light = kind == "light"
            thermo = thermostat_payload(attributes, endpoint) if kind == "heater" else {
                "has_thermostat": False,
                "local_temperature": None,
                "heating_setpoint": None,
                "heating_min": None,
                "heating_max": None,
                "system_mode": None,
                "thermostat_on": None,
            }
            vacuum = vacuum_payload(attributes, endpoint) if kind == "vacuum" else {}
            sensor = sensor_payload(attributes, endpoint) if kind == "sensor" else {}
            electrical = dict(node_electrical) if kind == "plug" and node_electrical else {}
            if kind == "plug":
                electrical.update(electrical_payload(attributes, endpoint))
            on = attr_bool(on_val)
            if thermo.get("thermostat_on") is not None:
                on = bool(thermo["thermostat_on"])
            elif vacuum:
                on = bool(vacuum.get("on"))
            elif sensor and (
                sensor.get("open") is not None or sensor.get("motion") is not None
            ):
                on = bool(sensor.get("on"))
            level = attr_num(attributes, endpoint, LEVEL_CONTROL, ATTR_CURRENT_LEVEL) if is_light else None
            brightness = None
            if level is not None and level >= 0:
                brightness = int(round(float(level) * 100 / 254))
            color = color_payload(attributes, endpoint, type_ids) if is_light else {
                "colorable": False,
                "color_hs": False,
                "color_xy": False,
                "color_ct": False,
                "color_hex": "",
            }
            row = {
                "id": f"{node_id}:{endpoint}",
                "node_id": node_id,
                "endpoint": endpoint,
                "name": label,
                "kind": kind,
                "vendor": vendor,
                "product": product,
                "source": source,
                "bridge": is_bridge or len(ep_ids) > 3,
                "on": on,
                "brightness": brightness,
                # LevelControl in the server list is enough for a dimmable
                # slider. Waiting only on CurrentLevel hid IKEA DUBBELKISEL
                # (and similar) until the first level read landed.
                "dimmable": is_light
                and (
                    attr_raw(attributes, endpoint, LEVEL_CONTROL, ATTR_CURRENT_LEVEL) is not None
                    or endpoint_has_cluster(attributes, endpoint, LEVEL_CONTROL)
                ),
                "has_on_off": bool(has_on_off),
                "available": available,
                **color,
                **({k: v for k, v in thermo.items() if k != "thermostat_on"} if kind == "heater" else {}),
                **(
                    {
                        k: v
                        for k, v in vacuum.items()
                        if k != "on"
                    }
                    if kind == "vacuum"
                    else {}
                ),
            }
            if kind == "sensor":
                row.update({k: v for k, v in sensor.items() if k != "on"})
            if kind == "plug" and electrical:
                for key in ("power_w", "voltage_v", "current_a"):
                    if key in electrical and electrical[key] is not None:
                        row[key] = electrical[key]
                meter_ep = electrical_meter_endpoint(attributes)
                if meter_ep:
                    row["meter_endpoint"] = meter_ep
            devices.append(row)
        if len(devices) == before and node_id > 0 and attributes:
            # Empty Homebridge Matter link used to invent a fake "Homebridge" light.
            if looks_like_matter_bridge_shell(
                {"name": source, "product": product, "source": source, "vendor": vendor}
            ):
                continue
            stub_kind = classify_by_name("light", source, vendor, product)
            devices.append(
                {
                    "id": f"{node_id}:1",
                    "node_id": node_id,
                    "endpoint": 1,
                    "name": source,
                    "kind": stub_kind,
                    "vendor": vendor,
                    "product": product,
                    "source": source,
                    "bridge": True,
                    "on": False,
                    "brightness": None,
                    "dimmable": False,
                    "available": available,
                    "colorable": False,
                    "color_hs": False,
                    "color_xy": False,
                    "color_ct": False,
                    "color_hex": "",
                }
            )
    devices = merge_split_climate_sensors(devices)
    devices.sort(key=lambda d: (str(d.get("source") or "").lower(), d["name"].lower(), d["id"]))
    return devices


def parse_id(device_id: str) -> tuple[int, int]:
    node_s, ep_s = device_id.split(":", 1)
    return int(node_s), int(ep_s)


def _batch_action_name(item: dict[str, Any]) -> str:
    return str(item.get("action") or item.get("command") or "").strip().lower()


def _batch_is_simple_lighting(item: dict[str, Any]) -> bool:
    """On/Off/brightness can fire-poll-retry; heaters/colour/vacuum stay serial."""
    if not isinstance(item, dict):
        return False
    action = _batch_action_name(item)
    if action not in ("on", "off", "toggle", "brightness"):
        return False
    kind = str(item.get("kind") or item.get("device_kind") or "").strip().lower()
    if kind in ("heater", "vacuum", "camera", "sensor", "button"):
        return False
    device_id = str(item.get("id") or "")
    if not device_id or ":" not in device_id:
        return False
    try:
        parse_id(device_id)
    except ValueError:
        return False
    return True


def _batch_wanted_on(item: dict[str, Any]) -> bool | None:
    action = _batch_action_name(item)
    if action == "on":
        return True
    if action == "off":
        return False
    if action == "brightness":
        try:
            return int(item.get("brightness") or 0) > 0
        except (TypeError, ValueError):
            return None
    if action == "toggle":
        row = live_row(str(item.get("id") or "")) or {}
        if "on" in row:
            return not bool(row.get("on"))
        return True
    return None


def _batch_dispatch_one(item: dict[str, Any]) -> dict[str, Any]:
    sub = dict(item)
    sub["op"] = "command"
    if "batch" not in sub:
        sub["batch"] = True
    try:
        return dispatch(sub)
    except Exception as exc:  # noqa: BLE001
        return {"ok": False, "error": str(exc) or "failed"}


def _batch_poll_on_off(
    targets: list[tuple[str, int, int]],
    deadline: float,
    wanted: dict[str, bool | None] | None = None,
) -> dict[str, bool | None]:
    """Read OnOff for scene targets on POLL (not CMD) so taps stay responsive.

    Returns device_id -> observed On/Off (None if unread). Only sticky-patches
    readings that match intent. Lagging mismatches are returned so resend can
    key off the poll, not fire-pass sticky alone.
    """
    observed: dict[str, bool | None] = {}
    by_node: dict[int, list[tuple[str, int]]] = {}
    for device_id, node_id, endpoint in targets:
        by_node.setdefault(node_id, []).append((device_id, endpoint))
    for node_id, rows in by_node.items():
        if time.time() >= deadline:
            return observed
        # Dedupe endpoints — several scene actions can share one child.
        paths: list[str] = []
        seen_ep: set[int] = set()
        for _did, endpoint in rows:
            if endpoint in seen_ep:
                continue
            seen_ep.add(endpoint)
            paths.append(attr_key(endpoint, ON_OFF, ATTR_ON_OFF))
        if not paths:
            continue
        remain = max(0.4, deadline - time.time())
        # Verify on POLL — scene reads on CMD used to fight interactive Off taps.
        rpc = matter_rpc(
            "read_attribute",
            {"node_id": node_id, "attribute_path": paths},
            timeout=min(4.0, remain),
            channel=POLL_CHANNEL,
            listen=False,
            retries=1,
            deadline=deadline,
            reset_on_timeout=False,
        )
        if not rpc.get("ok"):
            print(
                f"matter: scene poll node {node_id} failed: {rpc.get('error')}",
                flush=True,
            )
            continue
        # Apply confirming endpoints only — do not let a stale Off wipe fire-pass On.
        confirm_paths: list[str] = []
        pending: list[tuple[str, int, bool]] = []
        for device_id, endpoint in rows:
            read_on = on_off_from_read_result(rpc.get("result"), endpoint)
            if read_on is None:
                observed[device_id] = None
                continue
            observed[device_id] = bool(read_on)
            want = None if wanted is None else wanted.get(device_id)
            if want is not None and bool(read_on) != bool(want):
                # Keep fire-pass sticky intent; miss path resends using observed.
                print(
                    f"matter: scene poll lag {device_id} read={'on' if read_on else 'off'} "
                    f"want={'on' if want else 'off'} — not sticky-overwriting",
                    flush=True,
                )
                continue
            confirm_paths.append(attr_key(endpoint, ON_OFF, ATTR_ON_OFF))
            pending.append((device_id, endpoint, bool(read_on)))
        if not pending:
            continue
        # Narrow apply so mismatched endpoints are not written from the bulk result.
        if len(confirm_paths) == len(paths):
            apply_read_attributes(node_id, rpc.get("result"))
        else:
            narrowed: dict[str, Any] = {}
            raw = rpc.get("result")
            if isinstance(raw, dict):
                for path in confirm_paths:
                    if path in raw:
                        narrowed[path] = raw[path]
                    else:
                        for key, value in raw.items():
                            if str(key) == path or parse_attr_path(str(key)) == parse_attr_path(path):
                                narrowed[str(key)] = value
                                break
            if narrowed:
                apply_read_attributes(node_id, narrowed)
        for device_id, _endpoint, read_on in pending:
            patch: dict[str, Any] = {"on": bool(read_on)}
            if not read_on:
                patch["brightness"] = 0
                patch["color_hex"] = ""
            patch_live_device(device_id, patch, sticky=True)
    return observed


def _batch_state_matches(device_id: str, wanted_on: bool | None) -> bool:
    if wanted_on is None:
        return True
    row = live_row(device_id) or {}
    if "on" not in row:
        return False
    return bool(row.get("on")) == bool(wanted_on)


def _batch_poll_confirmed(
    device_id: str,
    wanted_on: bool | None,
    observed: dict[str, bool | None],
) -> bool:
    """True when POLL observed the intended On/Off (not fire-pass sticky alone)."""
    if wanted_on is None:
        return True
    if device_id not in observed:
        return False
    read = observed.get(device_id)
    if read is None:
        return False
    return bool(read) == bool(wanted_on)


def run_commands_fire_poll_retry(
    raw_cmds: list[Any], deadline: float
) -> list[dict[str, Any]]:
    """Fire simple lighting cmds, poll On/Off, resend only misses; rest serial."""
    results: list[dict[str, Any]] = [
        {"ok": False, "error": f"Scene timed out [matter v{AGENT_VERSION}]"}
        for _ in raw_cmds
    ]
    simple: list[tuple[int, dict[str, Any]]] = []
    other: list[tuple[int, dict[str, Any]]] = []
    for index, item in enumerate(raw_cmds):
        if not isinstance(item, dict):
            results[index] = {"ok": False, "error": "Invalid command"}
            continue
        if _batch_is_simple_lighting(item):
            simple.append((index, item))
        else:
            other.append((index, item))

    # --- Fire pass (short CHIP, parallel workers; Hue gate still serializes) ---
    begin_command_batch(deadline, fire_pass=True)
    try:
        if simple:
            workers = max(1, min(BATCH_FIRE_WORKERS, len(simple)))
            print(
                f"matter: scene fire pass {len(simple)} lighting "
                f"(workers={workers}) [matter v{AGENT_VERSION}]",
                flush=True,
            )
            with ThreadPoolExecutor(max_workers=workers) as pool:
                futs = {
                    pool.submit(_batch_dispatch_one, item): index
                    for index, item in simple
                }
                for fut in as_completed(futs):
                    index = futs[fut]
                    if time.time() >= deadline:
                        results[index] = {
                            "ok": False,
                            "error": f"Scene timed out [matter v{AGENT_VERSION}]",
                        }
                        continue
                    try:
                        results[index] = fut.result()
                    except Exception as exc:  # noqa: BLE001
                        results[index] = {"ok": False, "error": str(exc) or "failed"}
    finally:
        end_command_batch()

    # --- Poll who actually moved ---
    poll_targets: list[tuple[str, int, int]] = []
    wanted: dict[str, bool | None] = {}
    for index, item in simple:
        device_id = str(item.get("id") or "")
        want = _batch_wanted_on(item)
        wanted[device_id] = want
        try:
            node_id, endpoint = parse_id(device_id)
        except ValueError:
            continue
        poll_targets.append((device_id, node_id, endpoint))
    observed: dict[str, bool | None] = {}
    if poll_targets and time.time() + BATCH_FIRE_SETTLE_S < deadline:
        time.sleep(BATCH_FIRE_SETTLE_S)
        observed = _batch_poll_on_off(poll_targets, deadline, wanted)

    # --- Resend only mismatches (full CHIP budget, no fire pass) ---
    # Key off POLL readings — fire-pass sticky On must not hide a lagging Off.
    misses: list[tuple[int, dict[str, Any]]] = []
    for index, item in simple:
        device_id = str(item.get("id") or "")
        want = wanted.get(device_id)
        if _batch_poll_confirmed(device_id, want, observed):
            # Confirmed by poll (or no On/Off intent) — keep ok, drop pending_verify.
            row = results[index] if isinstance(results[index], dict) else {}
            if row.get("ok"):
                clean = dict(row)
                clean.pop("pending_verify", None)
                clean["verified"] = True
                if want is not None:
                    clean["on"] = bool(want)
                results[index] = clean
            continue
        misses.append((index, item))
    if misses and time.time() < deadline:
        print(
            f"matter: scene resend {len(misses)} miss(es) [matter v{AGENT_VERSION}]",
            flush=True,
        )
        begin_command_batch(deadline, fire_pass=False)
        try:
            for index, item in misses:
                if time.time() >= deadline:
                    results[index] = {
                        "ok": False,
                        "error": f"Scene timed out [matter v{AGENT_VERSION}]",
                    }
                    continue
                results[index] = _batch_dispatch_one(item)
        finally:
            end_command_batch()
        # Second poll for resent targets only.
        retry_clean: list[tuple[str, int, int]] = []
        retry_wanted: dict[str, bool | None] = {}
        for index, item in misses:
            device_id = str(item.get("id") or "")
            try:
                node_id, endpoint = parse_id(device_id)
            except ValueError:
                continue
            retry_clean.append((device_id, node_id, endpoint))
            retry_wanted[device_id] = wanted.get(device_id)
        if retry_clean and time.time() + 0.25 < deadline:
            time.sleep(0.25)
            observed.update(_batch_poll_on_off(retry_clean, deadline, retry_wanted))
            for index, item in misses:
                device_id = str(item.get("id") or "")
                want = wanted.get(device_id)
                if _batch_poll_confirmed(device_id, want, observed):
                    row = results[index] if isinstance(results[index], dict) else {}
                    results[index] = {
                        **(row if row.get("ok") else {"ok": True, "id": device_id}),
                        "ok": True,
                        "id": device_id,
                        "on": bool(want) if want is not None else row.get("on"),
                        "verified": True,
                    }

    # Trust a successful command over a lagging Hue attribute so Home tiles
    # stay On after automation Then even when POLL still reports Off.
    for index, item in simple:
        device_id = str(item.get("id") or "")
        want = wanted.get(device_id)
        row = results[index] if isinstance(results[index], dict) else {}
        if want is None or not row.get("ok"):
            continue
        note_command_intent(device_id, want)
        if not _batch_state_matches(device_id, want):
            patch: dict[str, Any] = {"on": bool(want)}
            if not want:
                patch["brightness"] = 0
                patch["color_hex"] = ""
            patch_live_device(device_id, patch, sticky=True)
        clean = dict(row)
        clean.pop("pending_verify", None)
        clean["on"] = bool(want)
        clean["verified"] = bool(clean.get("verified")) or _batch_poll_confirmed(
            device_id, want, observed
        )
        results[index] = clean
    # Kick an immediate On/Off slice for the wave so tiles catch Hue sooner
    # than the normal large-bridge cursor.
    if simple and not poll_paused():
        try:
            poll_light_attributes()
        except Exception as exc:  # noqa: BLE001
            print(f"matter: post-scene light poll failed: {exc}", flush=True)

    # --- Non-simple (heaters, colour, vacuum) stay serial ---
    if other:
        begin_command_batch(deadline, fire_pass=False)
        try:
            for index, item in other:
                if time.time() >= deadline:
                    results[index] = {
                        "ok": False,
                        "error": f"Scene timed out [matter v{AGENT_VERSION}]",
                    }
                    continue
                results[index] = _batch_dispatch_one(item)
        finally:
            end_command_batch()

    return results


def dispatch(body: dict[str, Any]) -> dict[str, Any]:
    op = str(body.get("op") or "")
    if op == "ping":
        return {
            "ok": True,
            "engine": "matter-agent",
            "version": AGENT_VERSION,
            "features": ["color", "color_temp", "thermostat", "vacuum", "scan", "commands"],
        }
    if op == "status":
        probe = socket.socket()
        probe.settimeout(0.4)
        listening = False
        try:
            probe.connect((HOST, SERVER_PORT))
            listening = True
        except OSError:
            listening = False
        finally:
            probe.close()
        if not listening:
            threading.Thread(target=ensure_matter_server, daemon=True).start()
        return {
            "ok": listening,
            "server": listening,
            "docker": _started_docker,
            "error": None if listening else "Matter server is not listening on port 5580",
        }
    if op == "nodes":
        quick = body.get("quick", True) is not False
        nodes, fabric = collect_nodes(quick=quick)
        devices = flatten_nodes(nodes)
        if fabric.get("source") == "live":
            remember_live_devices(devices)
        live = current_live_devices()
        if live:
            by_id = {str(row.get("id") or ""): row for row in live}
            for row in devices:
                device_id = str(row.get("id") or "")
                if device_id in by_id and "on" in by_id[device_id]:
                    row["on"] = attr_bool(by_id[device_id].get("on"))
                    held = by_id[device_id]
                    if "brightness" in held:
                        row["brightness"] = held.get("brightness")
                    for key in (
                        "local_temperature",
                        "heating_setpoint",
                        "heating_min",
                        "heating_max",
                        "has_thermostat",
                        "system_mode",
                        "temperature",
                        "humidity",
                        "has_open",
                        "open",
                        "has_motion",
                        "motion",
                        "motion_at",
                        "status",
                        "power_w",
                        "voltage_v",
                        "current_a",
                        "vacuum_status",
                        "vacuum_clean",
                        "can_mop",
                        "can_vacuum",
                        "can_vacuum_mop",
                        "can_pause",
                        "areas",
                        "selected_areas",
                        "run_modes",
                        "clean_modes",
                    ):
                        if key in held and held.get(key) not in (None, [], ""):
                            row[key] = held.get(key)
        return {
            "ok": True,
            "devices": devices,
            "node_count": len(nodes),
            "fabric": fabric,
        }
    if op == "states":
        start_state_poll()
        expire_stale_motion()
        coalesce_live_climate()
        maybe_repair_hue_plugs()
        return {
            "ok": True,
            "devices": current_live_devices(),
            "version": AGENT_VERSION,
            "runtime": matter_runtime_container(),
            "hue_bridge": hue_bridge_summary(),
        }
    if op == "scan":
        # Sync path for scripts/tests. UI uses scan_start + scan_status so
        # Cloudflare Funnel never waits ~100s+ for the Hue Bridge interview.
        return scan_existing_nodes(force=True)
    if op == "scan_start":
        # Hue reconnect (Matter restart) runs inside the scan worker so it is
        # not raced by scan_job_is_running() — that race made Look for devices
        # a silent no-op while Hue stayed Unavailable.
        started = start_scan_job()
        stuck = unavailable_light_node_ids()
        if any(node_id_looks_hue(nid) for nid in stuck):
            started = {
                **started,
                "recover_message": "Restarting Matter to reconnect Hue (leave Home open a few minutes)…",
            }
        return started
    if op == "scan_status":
        want = str(body.get("job_id") or "").strip()
        snap = scan_job_snapshot()
        if want and snap.get("job_id") and want != snap.get("job_id"):
            return {
                "ok": False,
                "error": "That Look for devices job is no longer active.",
                "job_id": want,
                "status": "error",
            }
        return snap
    if op == "recover_runtime":
        return start_recover_runtime_job(
            reason=str(body.get("reason") or "manual"),
            force=False,
        )
    if op == "restore_nodes":
        restored = persist_node_stubs_and_reload()
        if restored:
            threading.Thread(
                target=lambda: (
                    wait_any_node_available(restored, 35.0)
                    or interview_node_ids(restored)
                ),
                daemon=True,
            ).start()
        return {
            "ok": True,
            "restored": restored,
            "reloaded": bool(restored),
        }
    if op == "discovery_diag":
        return {"ok": True, "diag": discovery_diag(), "summary": format_discovery_diag()}
    if op == "hue_diag":
        return hue_matter_diag()
    if op == "adopt_hue_bridge":
        return adopt_live_hue_bridge()
    if op == "commission_start":
        return start_commission_job(str(body.get("code") or ""))
    if op == "commission_status":
        want = str(body.get("job_id") or "").strip()
        snap = commission_job_snapshot()
        if want and snap.get("job_id") and want != snap.get("job_id"):
            return {
                "ok": False,
                "error": "That pairing job is no longer active.",
                "job_id": want,
                "status": "error",
            }
        return snap
    if op == "commission":
        # Sync wrapper for scripts/tests: start background job and wait.
        started = start_commission_job(str(body.get("code") or ""))
        if not started.get("ok"):
            return started
        job_id = str(started.get("job_id") or "")
        return wait_commission_job(job_id, timeout=400.0)
    if op == "remove_node":
        try:
            node_id = int(body.get("node_id") or 0)
        except (TypeError, ValueError):
            node_id = 0
        if node_id <= 0:
            return {"ok": False, "error": "node_id is required"}
        rpc = matter_rpc("remove_node", {"node_id": node_id}, timeout=20.0)
        return rpc if not rpc.get("ok") else {"ok": True}
    if op == "commands":
        # One HTTP job for a whole scene / room / group. Fire On/Off (and simple
        # brightness) in parallel with short CHIP tries, poll who moved, resend
        # only misses. Hue Bridged children still take the Bridge gate per CHIP
        # call — never hold it for the whole wave. Heaters / colour / vacuum stay
        # sequential via dispatch.
        raw_cmds = body.get("commands")
        if not isinstance(raw_cmds, list) or not raw_cmds:
            return {"ok": False, "error": "commands list is required", "results": []}
        try:
            budget = float(body.get("budget_s") or 90.0)
        except (TypeError, ValueError):
            budget = 90.0
        budget = max(20.0, min(budget, 150.0))
        deadline = time.time() + budget
        try:
            results = run_commands_fire_poll_retry(raw_cmds, deadline)
        except Exception as exc:  # noqa: BLE001
            return {
                "ok": False,
                "error": str(exc) or "Scene failed",
                "results": [],
                "version": AGENT_VERSION,
            }
        ok_count = sum(1 for row in results if isinstance(row, dict) and row.get("ok"))
        tried = len(results)
        majority = ok_count > 0 and ok_count * 10 >= tried * 7
        out: dict[str, Any] = {
            "ok": majority or (tried > 0 and ok_count == tried),
            "ok_count": ok_count,
            "tried": tried,
            "results": results,
            "version": AGENT_VERSION,
        }
        if tried and ok_count < tried:
            first_err = next(
                (
                    str(row.get("error") or "failed")
                    for row in results
                    if isinstance(row, dict) and not row.get("ok")
                ),
                "failed",
            )
            if majority:
                out["partial"] = True
                out["warning"] = f"Scene mostly worked ({ok_count}/{tried}): {first_err}"
            else:
                out["error"] = f"Scene partly failed: {first_err}"
        return out
    if op == "command":
        device_id = str(body.get("id") or "")
        try:
            node_id, endpoint = parse_id(device_id)
        except ValueError:
            return {"ok": False, "error": "Invalid device id"}
        action = str(body.get("action") or body.get("command") or "").strip().lower()
        kind_hint = str(body.get("kind") or body.get("device_kind") or "")
        if live_kind(device_id, kind_hint) == "vacuum" or action in (
            "start",
            "mop",
            "vacuum",
            "pause",
            "resume",
            "dock",
            "go_home",
            "select_areas",
        ):
            if action == "toggle":
                current = live_row(device_id) or {}
                action = "dock" if current.get("on") else "start"
            elif action == "on":
                action = "start"
            rpc = set_vacuum_command(node_id, endpoint, action, body, device_id=device_id)
            if rpc.get("ok"):
                patch = {
                    k: rpc[k]
                    for k in (
                        "on",
                        "vacuum_status",
                        "vacuum_activity",
                        "vacuum_clean",
                        "vacuum_battery",
                        "selected_areas",
                    )
                    if k in rpc
                }
                if patch:
                    patch_live_device(device_id, patch)
                rpc = {**rpc, "id": device_id}
            return rpc
        if action in ("on", "off", "toggle"):
            name = {"on": "On", "off": "Off", "toggle": "Toggle"}[action]
            heater = live_kind(device_id, kind_hint) == "heater"
            on: bool | None
            if action == "on":
                on = True
            elif action == "off":
                on = False
            else:
                current = next(
                    (row for row in current_live_devices() if str(row.get("id") or "") == device_id),
                    None,
                )
                on = (not attr_bool(current.get("on"))) if current is not None else True
            fire_pass = command_batch_fire_pass()
            hue_tap = False
            if heater:
                hinted = body.get("celsius")
                if hinted is None:
                    hinted = body.get("setpoint")
                rpc = set_heater_power(
                    node_id,
                    endpoint,
                    bool(on),
                    celsius=hinted,
                    device_id=device_id,
                )
            else:
                # Never read_hue_child_controls here — that used a 15s CHIP read and
                # every unready Hue tap toasted PHP "Matter command timed out".
                cmd_name = name if action != "toggle" else ("On" if on else "Off")
                # Hue Bridged children are flaky under a busy Bridge (150 devices):
                # one CHIP miss used to toast Matter server timed out (13:136 On)
                # even though a second tap worked. Keep rematch off the hot path;
                # on timeout do one quiet same-endpoint retry, then one PartsList
                # alt — still under PHP's light budget, no interview on CMD.
                hue_tap = bool(
                    is_hue_bridge_node(node_id) or hue_bridge_replacement_fast(node_id)
                )
                hue_cmd_deadline = (time.time() + 14.0) if hue_tap else None
                if hue_tap and (
                    hue_bridge_ready_in_flight() or unavailable_recover_in_flight()
                ):
                    # Do not fight Hue ready / Matter restart for CMD slots —
                    # that was the v178 busy (13:150 On) toast during reconnect.
                    return {
                        "ok": False,
                        "error": (
                            f"Hue Bridge is reconnecting — try again shortly "
                            f"[matter v{AGENT_VERSION}]"
                        ),
                    }
                if hue_tap and not fire_pass:
                    # Only rematch junk Home endpoints (13:2) on the tap path.
                    # Rematching every On waited on home.json.lock (dashboard
                    # auto-hide / room saves) for up to 8s, then CHIP, so PHP's
                    # 12s cut-off toasted Matter command timed out [matter vNNN].
                    if not hue_bridged_endpoint_ok(endpoint):
                        remapped = rematch_one_hue_device(device_id, allow_rpc=True)
                        if remapped and remapped != device_id:
                            device_id = remapped
                            try:
                                node_id, endpoint = parse_id(device_id)
                            except ValueError:
                                pass
                        if not hue_bridged_endpoint_ok(endpoint):
                            recover_after_hue_tap_timeout(
                                hue_bridge_replacement_fast(node_id) or node_id,
                                reason="hue-bad-endpoint",
                            )
                            return {
                                "ok": False,
                                "error": (
                                    f"Hue endpoint {node_id}:{endpoint} is not a Bridged "
                                    f"device — waiting for rematch [matter v{AGENT_VERSION}]"
                                ),
                            }
                # Scene/room fire pass: one short CHIP try, then poll+resend.
                # Quiet retry / PartsList alt here made large scenes crawl.
                rpc = device_command(
                    node_id,
                    endpoint,
                    ON_OFF,
                    cmd_name,
                    {},
                    deadline=hue_cmd_deadline,
                )
                if not fire_pass and (
                    not rpc.get("ok")
                    and matter_command_timed_out(rpc)
                    and hue_tap
                    and hue_cmd_deadline is not None
                    and time.time() + 1.5 < float(hue_cmd_deadline)
                ):
                    # CMD was left up (reset_on_timeout=False). Brief pause then
                    # retry on the same session — cold reconnect after reset_ws
                    # was why Spot/Pond toasted again on v194.
                    print(
                        f"matter: Hue quiet retry {device_id} {cmd_name}",
                        flush=True,
                    )
                    time.sleep(0.2)
                    rpc = device_command(
                        node_id,
                        endpoint,
                        ON_OFF,
                        cmd_name,
                        {},
                        deadline=hue_cmd_deadline,
                    )
                if not fire_pass and (
                    not rpc.get("ok")
                    and matter_command_timed_out(rpc)
                    and hue_tap
                    and hue_cmd_deadline is not None
                    and time.time() + 1.2 < float(hue_cmd_deadline)
                ):
                    alt = lighting_alt_endpoint(node_id, endpoint, device_id)
                    if alt is not None and alt != endpoint:
                        print(
                            f"matter: Hue timeout alt {device_id} -> {node_id}:{alt}",
                            flush=True,
                        )
                        alt_rpc = device_command(
                            node_id,
                            alt,
                            ON_OFF,
                            cmd_name,
                            {},
                            deadline=hue_cmd_deadline,
                        )
                        if alt_rpc.get("ok"):
                            device_id = remap_device_endpoint(device_id, alt)
                            endpoint = alt
                            rpc = alt_rpc
                if (
                    not fire_pass
                    and not rpc.get("ok")
                    and matter_command_timed_out(rpc)
                    and hue_tap
                ):
                    recover_after_hue_tap_timeout(node_id, reason="hue-tap-timeout")
                if not fire_pass and not rpc.get("ok") and is_unsupported_cluster(rpc):
                    rpc, device_id = retry_lighting_command(
                        node_id,
                        endpoint,
                        device_id,
                        ON_OFF,
                        cmd_name,
                        {},
                        on=on,
                        deadline=hue_cmd_deadline,
                    )
                    try:
                        _, endpoint = parse_id(device_id)
                    except ValueError:
                        pass
                if rpc.get("ok") and hue_tap:
                    clear_hue_child_chip_timeouts()
            if not rpc.get("ok"):
                # Hue Bridged On/Off often applied on the Bridge even when CHIP
                # ack timed out — returning failure made the panel revert the
                # tile and toast while the light already moved. Only assume when
                # the Bridge still looks healthy (not the reconnecting path).
                # Scene fire pass always assumes on timeout so poll can verify.
                bridge_ok = bool((hue_bridge_summary() or {}).get("available")) and bool(
                    _listening
                )
                if (
                    on is not None
                    and matter_command_timed_out(rpc)
                    and (fire_pass or (hue_tap and bridge_ok))
                ):
                    print(
                        f"matter: Hue On/Off assume applied after timeout "
                        f"{device_id} on={bool(on)}"
                        + (" (fire pass)" if fire_pass else ""),
                        flush=True,
                    )
                    patch_live_device(
                        device_id,
                        {
                            "on": bool(on),
                            **({"brightness": 0, "color_hex": ""} if not on else {}),
                        },
                        sticky=True,
                    )
                    note_command_intent(device_id, bool(on))
                    if hue_tap:
                        clear_hue_child_chip_timeouts()
                    return {
                        "ok": True,
                        "id": device_id,
                        "on": bool(on),
                        "assumed": True,
                        "pending_verify": bool(fire_pass),
                    }
                return rpc
            # Hue wall-module relays often accept On/Off without echoing state.
            # Read OnOff back so the Home tile follows the hardware, not the tap guess.
            # Skip for Hue Bridge children — that extra 4s read after a slow On
            # pushed past PHP's 12s and toasted Matter command timed out.
            if (
                not heater
                and on is not None
                and not is_hue_bridge_node(node_id)
            ):
                time.sleep(0.2)
                read = matter_rpc(
                    "read_attribute",
                    {
                        "node_id": node_id,
                        "attribute_path": [attr_key(endpoint, ON_OFF, ATTR_ON_OFF)],
                    },
                    timeout=4.0,
                    channel=CMD_CHANNEL,
                    listen=False,
                    retries=1,
                )
                read_on = on_off_from_read_result(read.get("result"), endpoint) if read.get("ok") else None
                if read_on is not None:
                    apply_read_attributes(node_id, read.get("result"))
                    on = bool(read_on)
                    rpc = {**rpc, "on": on}
            if on is not None:
                patch = {"on": bool(rpc.get("on", on))}
                if not patch["on"]:
                    # Drop pulse RGB / level so UI cannot stay lit after Off.
                    patch["brightness"] = 0
                    patch["color_hex"] = ""
                if rpc.get("system_mode") is not None:
                    patch["system_mode"] = rpc["system_mode"]
                if rpc.get("heating_setpoint") is not None:
                    patch["heating_setpoint"] = rpc["heating_setpoint"]
                patch_live_device(device_id, patch, sticky=True)
                note_command_intent(device_id, bool(patch["on"]))
            out: dict[str, Any] = {"ok": True, "id": device_id}
            if on is not None:
                out["on"] = bool(rpc.get("on", on))
            if rpc.get("heating_setpoint") is not None:
                out["heating_setpoint"] = rpc["heating_setpoint"]
            if rpc.get("system_mode") is not None:
                out["system_mode"] = rpc["system_mode"]
            return out
        if action in ("setpoint", "temperature", "heating_setpoint"):
            try:
                celsius = float(body.get("celsius") or body.get("setpoint") or body.get("temperature") or 0)
            except (TypeError, ValueError):
                celsius = 0.0
            if celsius <= 0:
                return {"ok": False, "error": "Set a heating temperature"}
            rpc = set_heater_setpoint(node_id, endpoint, celsius, device_id=device_id)
            if rpc.get("ok"):
                patch = {"on": True, "heating_setpoint": rpc.get("heating_setpoint")}
                if rpc.get("system_mode") is not None:
                    patch["system_mode"] = rpc["system_mode"]
                patch_live_device(device_id, patch, sticky=True)
                rpc = {**rpc, "id": device_id}
            return rpc
        if action == "brightness":
            bright_kind = live_kind(
                device_id, str(body.get("kind") or body.get("device_kind") or "")
            )
            if bright_kind in ("plug", "relay", "switch"):
                return {
                    "ok": False,
                    "error": f"{bright_kind.title()} does not support brightness",
                    "id": device_id,
                }
            pct = max(0, min(100, int(body.get("brightness") or 0)))
            on = pct > 0
            if bright_kind == "heater":
                rpc = set_heater_power(node_id, endpoint, on, device_id=device_id)
                if rpc.get("ok"):
                    patch = {"on": bool(rpc.get("on", on))}
                    if rpc.get("system_mode") is not None:
                        patch["system_mode"] = rpc["system_mode"]
                    patch_live_device(device_id, patch, sticky=True)
                    rpc = {**rpc, "id": device_id, "on": bool(rpc.get("on", on))}
                return rpc
            # Matter level 1–254. IKEA DUBBELKISEL / similar drivers often restore the
            # last dim level on a bare On; MoveToLevelWithOnOff alone can also stick
            # at that level — turn On first, then force the level. Hue Bridged children
            # honour MoveToLevelWithOnOff alone; the extra On doubled scene CHIP time.
            level = max(0, min(254, int(round(pct * 254 / 100))))
            if pct >= 100:
                level = 254
            level_payload = {
                "level": level,
                **LEVEL_ONOFF_PAYLOAD,
            }
            hue_bright = bool(
                is_hue_bridge_node(node_id) or hue_bridge_replacement_fast(node_id)
            )
            batch_end = command_batch_deadline()
            if hue_bright and batch_end is not None:
                bright_deadline = min(time.time() + HUE_CMD_BATCH_CHIP_TRY_S, float(batch_end))
            elif hue_bright:
                bright_deadline = time.time() + 9.0
            else:
                bright_deadline = None
            if on and not hue_bright:
                device_command(
                    node_id,
                    endpoint,
                    ON_OFF,
                    "On",
                    {},
                    deadline=bright_deadline,
                )
            rpc = device_command(
                node_id,
                endpoint,
                LEVEL_CONTROL,
                "MoveToLevelWithOnOff",
                level_payload,
                deadline=bright_deadline,
            )
            if not rpc.get("ok"):
                rpc = device_command(
                    node_id,
                    endpoint,
                    LEVEL_CONTROL,
                    "MoveToLevel",
                    level_payload,
                    deadline=bright_deadline,
                )
            if rpc.get("ok"):
                bright_patch: dict[str, Any] = {"on": on, "brightness": pct}
                if not on or pct <= 0:
                    bright_patch["color_hex"] = ""
                patch_live_device(device_id, bright_patch, sticky=True)
                rpc = {**rpc, "id": device_id, "on": on, "brightness": pct}
                return rpc
            if is_unsupported_cluster(rpc):
                rpc, device_id = retry_lighting_command(
                    node_id,
                    endpoint,
                    device_id,
                    LEVEL_CONTROL,
                    "MoveToLevelWithOnOff",
                    level_payload,
                    on=on,
                    deadline=bright_deadline,
                )
                if rpc.get("ok"):
                    bright_patch = {"on": on, "brightness": pct}
                    if not on or pct <= 0:
                        bright_patch["color_hex"] = ""
                    patch_live_device(device_id, bright_patch, sticky=True)
                    return {**rpc, "id": device_id, "on": on, "brightness": pct}
                name = "On" if on else "Off"
                onoff = device_command(
                    node_id,
                    endpoint,
                    ON_OFF,
                    name,
                    {},
                    deadline=bright_deadline,
                )
                if onoff.get("ok"):
                    patch_live_device(device_id, {"on": on}, sticky=True)
                    return {"ok": True, "id": device_id, "on": on}
                return rpc
            return rpc
        if action in COLOR_ACTIONS or action in COLOR_TEMP_ACTIONS:
            color_kind = live_kind(device_id, kind_hint)
            if color_kind in ("plug", "relay", "switch"):
                return {
                    "ok": False,
                    "error": f"{color_kind.title()} does not support colour",
                    "id": device_id,
                }
        if action in COLOR_ACTIONS:
            rpc = set_color(node_id, endpoint, body)
            if not rpc.get("ok") and is_unsupported_cluster(rpc):
                alt = lighting_alt_endpoint(node_id, endpoint, device_id)
                if alt is not None:
                    rpc = set_color(node_id, alt, body)
                    if rpc.get("ok"):
                        device_id = remap_device_endpoint(device_id, alt)
            if rpc.get("ok"):
                fields: dict[str, Any] = {}
                if color_command_should_turn_on(body):
                    fields["on"] = True
                hex_s = rpc.get("color_hex") or body.get("hex") or body.get("color_hex")
                if hex_s:
                    fields["color_hex"] = hex_s
                if fields:
                    patch_live_device(device_id, fields, sticky=True)
                rpc = {**rpc, "id": device_id, **fields}
            return rpc
        if action in COLOR_TEMP_ACTIONS:
            try:
                kelvin = int(body.get("kelvin") or body.get("color_temp") or 0)
            except (TypeError, ValueError):
                kelvin = 0
            if kelvin <= 0:
                return {"ok": False, "error": "Colour temperature needs a kelvin value"}
            rpc = set_color_temp(node_id, endpoint, kelvin, body)
            if not rpc.get("ok") and is_unsupported_cluster(rpc):
                alt = lighting_alt_endpoint(node_id, endpoint, device_id)
                if alt is not None:
                    rpc = set_color_temp(node_id, alt, kelvin, body)
                    if rpc.get("ok"):
                        device_id = remap_device_endpoint(device_id, alt)
                        rpc = {**rpc, "id": device_id}
            if rpc.get("ok"):
                # Replace any prior RGB sticky (pulse colour) so the UI matches CT.
                fields = {"color_temp": kelvin, "color_hex": kelvin_to_hex(kelvin)}
                if color_command_should_turn_on(body):
                    fields["on"] = True
                patch_live_device(device_id, fields, sticky=True)
                rpc = {**rpc, "id": device_id, **fields}
            return rpc
        shown = action or "(empty)"
        return {"ok": False, "error": f"Unknown Matter command ({shown})"}
    return {"ok": False, "error": f"Unknown op {op}"}


class Handler(BaseHTTPRequestHandler):
    def log_message(self, fmt: str, *args: Any) -> None:  # noqa: A003
        sys.stderr.write("matter_agent: " + (fmt % args) + "\n")

    def do_POST(self) -> None:  # noqa: N802
        length = int(self.headers.get("Content-Length") or 0)
        raw = self.rfile.read(length) if length else b"{}"
        try:
            body = json.loads(raw.decode() or "{}")
        except json.JSONDecodeError:
            body = {}
        if not isinstance(body, dict):
            body = {}
        try:
            result = dispatch(body)
        except Exception as exc:  # noqa: BLE001
            result = {"ok": False, "error": str(exc)}
        data = json.dumps(result, separators=(",", ":")).encode()
        self.send_response(200)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)


def main() -> None:
    STORAGE.mkdir(parents=True, exist_ok=True)
    ensure_storage_readable()
    threading.Thread(target=ensure_matter_server, daemon=True).start()
    start_background_recover()
    start_state_poll()
    httpd = ThreadingHTTPServer((HOST, AGENT_PORT), Handler)
    print(f"matter_agent listening on {HOST}:{AGENT_PORT}", flush=True)
    try:
        httpd.serve_forever()
    except KeyboardInterrupt:
        pass


def restore_nodes_cli() -> int:
    STORAGE.mkdir(parents=True, exist_ok=True)
    ensure_storage_readable()
    restored = persist_node_stubs_and_reload()
    print(f"restored={restored}", flush=True)
    if restored:
        wait_any_node_available(restored, 40.0)
    return 0


if __name__ == "__main__":
    if len(sys.argv) > 2 and sys.argv[1] == "--solicit-ra":
        print(json.dumps(solicit_routers_once(sys.argv[2])), flush=True)
        raise SystemExit(0)
    if len(sys.argv) > 3 and sys.argv[1] == "--advertise-prefix":
        hop = sys.argv[4] if len(sys.argv) > 4 else ""
        print(json.dumps(advertise_prefix_once(sys.argv[2], sys.argv[3], hop)), flush=True)
        raise SystemExit(0)
    if len(sys.argv) > 1 and sys.argv[1] in ("--restore-nodes", "restore_nodes"):
        raise SystemExit(restore_nodes_cli())
    main()

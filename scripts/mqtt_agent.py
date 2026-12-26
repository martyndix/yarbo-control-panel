#!/usr/bin/env python3
"""Persistent Yarbo MQTT agent — one live **cloud** MQTT session.

Uses the Yarbo account in ``data/cloud-config.json`` (official SDK) so controls
keep working after firmware that closed LAN :1883. Local broker IP is not used.

Does not claim get_controller on connect. Watching telemetry must not stop a job.
Controller is claimed for explicit Controller/Lights or for work commands.
Start plan / dock wake until the job latches, then stop poking. Do not wait
on data_feedback while holding the agent lock (that blocks keepalive).

Talks JSON-lines over TCP 127.0.0.1:8765 (same protocol as before).

Usage:
  .venv/bin/python scripts/mqtt_agent.py
  # or via ./scripts/dev.sh
"""

from __future__ import annotations

import asyncio
import json
import os
import subprocess
import sys
import threading
import time
import traceback
from pathlib import Path
from typing import Any

ROOT = Path(__file__).resolve().parents[1]

# Dock, lights, and drive must not wait behind a status read. The camera
# listener used to ask for status every second and hold this one session.
_control_waiters = 0
_CONTROL_OPS = frozenset({
    "controller",
    "lights",
    "buzzer",
    "drive",
    "stop",
    "publish",
    "publish_variants",
    "start_plan",
    "return_to_dock",
})

# Match home-assistant-yarbo / python-yarbo exactly (no refresh — refresh flickers).
COMMUNITY_LIGHTS_ON = {
    "led_head": 255,
    "led_left_w": 255,
    "led_right_w": 255,
    "body_left_r": 255,
    "body_right_r": 255,
    "tail_left_r": 255,
    "tail_right_r": 255,
}
COMMUNITY_LIGHTS_OFF = {k: 0 for k in COMMUNITY_LIGHTS_ON}

# Soft keepalive: re-wake / re-light without get_controller (get_controller speaks every time).
CONTROLLER_KEEPALIVE_S = 40.0
CONTROLLER_KEEPALIVE_MIN_GAP_S = 15.0
VESTABOARD_TICK_S = 15.0
# Firmware drops back to idle ~0.5s after a single wake. Hold awake until the job latches.
WORK_STARTUP_S = 25.0
WORK_STARTUP_KEEPALIVE_GAP_S = 1.5
WORK_STARTUP_CMDS = frozenset({
    "start_plan",
    "cmd_recharge",
    "start_way_point",
    "resume",
})
# Fire-and-forget halt: chassis first, then official / python-yarbo plan stop.
STOP_COMMANDS: list[tuple[str, dict[str, Any]]] = [
    ("cmd_vel", {"vel": 0.0, "rev": 0.0}),
    ("dstopp", {}),
    ("dstop", {}),
    ("stop", {}),
    ("stop_plan", {}),
]
JOB_LATCH_KEYS = (
    "on_going_planning",
    "on_going_recharging",
    "on_going_to_start_point",
)
BATTERY_CELLS_CACHE_S = 30.0
PLAN_FEEDBACK_POLL_S = 15.0
# Browser status polls with prefer_cache: after a cold miss, skip live get_status
# briefly so offline robots do not burn ~2.5s on every 5s refresh.
TELEMETRY_MISS_COOLDOWN_S = 25.0
STATUS_LIVE_VIEW_S = 30.0
STATUS_STALE_S = 8.0
STATUS_NUDGE_EVERY_S = 5.0
STATUS_STALE_LOG_EVERY_S = 30.0


def telemetry_raw_usable(raw: Any) -> bool:
    """Keep last_raw only when a snapshot actually has robot fields."""
    if not isinstance(raw, dict) or not raw:
        return False
    return any(
        raw.get(key) is not None
        for key in ("StateMSG", "BatteryMSG", "CombinedOdom", "RTKMSG")
    )


def mark_telemetry_miss(state: dict[str, Any]) -> None:
    state["last_telemetry_miss_at"] = time.time()


def telemetry_miss_cooling(state: dict[str, Any]) -> bool:
    miss_at = float(state.get("last_telemetry_miss_at") or 0.0)
    return miss_at > 0.0 and (time.time() - miss_at) < TELEMETRY_MISS_COOLDOWN_S


def store_last_raw(state: dict[str, Any], raw: Any) -> bool:
    if not telemetry_raw_usable(raw):
        return False
    state["last_raw"] = raw
    state["last_raw_at"] = time.time()
    state["last_telemetry_miss_at"] = 0.0
    return True


def adopt_pushed_raw(state: dict[str, Any], client: Any) -> None:
    """Take the robot's own DeviceMSG push when it is newer than the cache.

    The page reads the cache. Before this, the cache only moved when
    something asked the robot for a snapshot, so the map sat still.
    """
    pushed = getattr(client, "pushed_snapshot", None)
    if not callable(pushed):
        return
    raw, at = pushed()
    if at > float(state.get("last_raw_at") or 0.0) and telemetry_raw_usable(raw):
        state["last_raw"] = raw
        state["last_raw_at"] = at
        state["last_telemetry_miss_at"] = 0.0


def answers_without_lock(req: dict[str, Any], state: dict[str, Any], client: Any) -> bool:
    """Requests that must not queue behind a robot wait.

    While the cameras are publishing the robot sends no acknowledgements, so
    a status read can hold the lock for seconds. The panel's ping then timed
    out and the panel killed this agent, which dropped the controller and
    the robot snapshot. A ping, a direction, and a cached status read do not
    wait on the robot.
    """
    op = str(req.get("op") or "")
    if op in ("ping", "drive", "read_plans"):
        return True
    if op == "telemetry" and req.get("prefer_cache"):
        adopt_pushed_raw(state, client)
        nudge_status_in_live_view(state, client)
        return isinstance(state.get("last_raw"), dict)
    return False


def nudge_status_in_live_view(state: dict[str, Any], client: Any) -> None:
    """Ask for a fresh status without waiting while live view holds camera check.

    The robot does not answer a status read while the cameras publish, so the
    page kept showing the snapshot from before live view. The answer, when
    the robot sends one, is stored by the cloud client.
    """
    now = time.time()
    if now - float(state.get("vision_at") or 0.0) > STATUS_LIVE_VIEW_S:
        return
    age = now - float(state.get("last_raw_at") or 0.0)
    if age < STATUS_STALE_S:
        return
    if now - float(state.get("status_nudge_at") or 0.0) >= STATUS_NUDGE_EVERY_S:
        state["status_nudge_at"] = now
        try:
            client.publish_on(client.drive_broker(), "get_device_msg", {})
        except Exception as exc:  # noqa: BLE001
            log(f"Status: live view status request not sent: {exc}")
    if now - float(state.get("status_stale_logged_at") or 0.0) >= STATUS_STALE_LOG_EVERY_S:
        state["status_stale_logged_at"] = now
        log(f"Status: live view on and the robot's last status is {int(age)}s old; asked again")


def plan_is_active(raw: Any) -> bool:
    """True while StateMSG says a work plan is in progress."""
    if not isinstance(raw, dict):
        return False
    state_msg = raw.get("StateMSG") if isinstance(raw.get("StateMSG"), dict) else {}
    try:
        return int(state_msg.get("on_going_planning") or 0) != 0
    except (TypeError, ValueError):
        return False


def unwrap_plan_feedback(payload: Any) -> dict[str, Any] | None:
    """Normalize plan_feedback MQTT payload to a dict of plan fields."""
    if isinstance(payload, str):
        text = payload.strip()
        if not text:
            return None
        try:
            payload = json.loads(text)
        except json.JSONDecodeError:
            return None
    if not isinstance(payload, dict) or not payload:
        return None
    data = payload.get("data")
    if isinstance(data, str):
        try:
            data = json.loads(data)
        except json.JSONDecodeError:
            data = None
    if isinstance(data, dict) and _looks_like_plan_feedback(data):
        return data
    if _looks_like_plan_feedback(payload):
        return payload
    if isinstance(data, dict) and data:
        return data
    return payload


def _looks_like_plan_feedback(payload: dict[str, Any]) -> bool:
    keys = {
        "actualCleanArea",
        "actual_clean_area",
        "finish_clean_area",
        "total_clean_area",
        "finishCleanArea",
        "totalCleanArea",
        "areaCovered",
        "area_covered",
        "area_ids",
        "areaIds",
        "finish_ids",
        "finishIds",
        "left_time",
        "leftTime",
        "total_time",
        "totalTime",
        "plan_id",
        "planId",
        "duration",
    }
    return any(key in payload for key in keys)


def attach_plan_feedback(raw: Any, state: dict[str, Any]) -> Any:
    """Copy DeviceMSG and attach cached plan_feedback for PHP percent math."""
    if not isinstance(raw, dict):
        return raw
    fb = state.get("last_plan_feedback")
    at = float(state.get("last_plan_feedback_at") or 0)
    if not isinstance(fb, dict) or not fb:
        return raw
    if not plan_is_active(raw) and (time.time() - at) > 180.0:
        return raw
    out = dict(raw)
    out["plan_feedback"] = fb
    return out


def job_is_latched(raw: Any) -> bool:
    if not isinstance(raw, dict):
        return False
    state_msg = raw.get("StateMSG") if isinstance(raw.get("StateMSG"), dict) else {}
    for key in JOB_LATCH_KEYS:
        try:
            if int(state_msg.get(key) or 0) != 0:
                return True
        except (TypeError, ValueError):
            continue
    return False


def mark_job_from_raw(state: dict[str, Any], raw: Any) -> None:
    if not state.get("work_hold") or state.get("work_latched"):
        return
    if job_is_latched(raw):
        state["work_latched"] = True
        state["keepalive_soon"] = False
        log("Work job latched (planning/docking); stopping startup wake")


def wants_wakeup(state: dict[str, Any]) -> bool:
    """Soft-wake (set_working_state=1) for lights / drive / Controller On.

    A dock releases this hold on purpose. Keeping it would leave the robot
    in manual mode until the controller button is turned off.

    After start_plan / dock, also wake until the job actually starts, then stop
    so keepalive does not keep re-entering app-awake over a running job.
    """
    if state.get("dock_release") or state.get("manual_drive"):
        return False
    if state.get("lights_on") or state.get("control_session"):
        return True
    if state.get("work_latched"):
        return False
    if state.get("work_hold"):
        started = float(state.get("work_started_at") or 0)
        return started > 0 and (time.time() - started) < WORK_STARTUP_S
    return False


def keepalive_min_gap(state: dict[str, Any]) -> float:
    if state.get("work_hold") and not state.get("work_latched"):
        return WORK_STARTUP_KEEPALIVE_GAP_S
    return CONTROLLER_KEEPALIVE_MIN_GAP_S


def session_mode(req: dict[str, Any]) -> str:
    mode = str(req.get("session") or "control").strip().lower()
    if mode == "vision":
        return "vision"
    return "work" if mode == "work" else "control"


def log(msg: str) -> None:
    print(f"[{time.strftime('%H:%M:%S', time.gmtime())}] {msg}", file=sys.stderr, flush=True)


async def maybe_request_plan_feedback(client: Any, state: dict[str, Any]) -> None:
    """Ask for plan_feedback while a plan is running. No get_controller, no wait."""
    if not plan_is_active(state.get("last_raw")):
        return
    now = time.time()
    last = float(state.get("last_plan_feedback_req_at") or 0)
    if now - last < PLAN_FEEDBACK_POLL_S:
        return
    state["last_plan_feedback_req_at"] = now
    try:
        await client.publish_command("get_plan_feedback", {})
    except Exception as e:
        log(f"get_plan_feedback failed: {e}")


def _store_plan_feedback_state(state: dict[str, Any], payload: dict[str, Any]) -> None:
    state["last_plan_feedback"] = payload
    state["last_plan_feedback_at"] = time.time()
    summary = ",".join(sorted(payload.keys())[:8])
    if summary != state.get("last_plan_feedback_log"):
        state["last_plan_feedback_log"] = summary
        log(f"plan_feedback cached keys={summary}")


async def plan_feedback_loop(client: Any, state: dict[str, Any]) -> None:
    """Cache plan progress (area done vs total) for Vestaboard WORK DONE n%."""
    while True:
        if not getattr(client, "is_connected", False):
            await asyncio.sleep(1.0)
            continue
        transport = getattr(client, "_transport", None)
        # Cloud MQTT has no local telemetry_stream — poll/cache via the cloud client.
        if transport is None or not hasattr(transport, "telemetry_stream"):
            try:
                take = getattr(client, "take_cached_plan_feedback", None)
                if callable(take):
                    pushed = take()
                    if isinstance(pushed, dict) and pushed:
                        _store_plan_feedback_state(state, pushed)
                if plan_is_active(state.get("last_raw")):
                    fetch = getattr(client, "fetch_plan_feedback", None)
                    if callable(fetch):
                        fb = await fetch(timeout=4.0)
                        if isinstance(fb, dict) and fb:
                            _store_plan_feedback_state(state, fb)
            except Exception as e:
                log(f"plan_feedback cloud poll: {e}")
            await asyncio.sleep(PLAN_FEEDBACK_POLL_S)
            continue
        try:
            async for envelope in transport.telemetry_stream():
                if getattr(envelope, "kind", "") != "plan_feedback":
                    continue
                payload = unwrap_plan_feedback(getattr(envelope, "payload", None))
                if not payload:
                    continue
                _store_plan_feedback_state(state, payload)
        except Exception as e:
            log(f"plan_feedback listener: {e}")
            await asyncio.sleep(2.0)


async def request_feedback_quiet(client: Any, cmd: str, timeout: float) -> dict[str, Any]:
    """Wait for data_feedback without get_controller (watching must not take control)."""
    transport = getattr(client, "_transport", None)
    if transport is None or not hasattr(transport, "create_wait_queue"):
        return {}
    wait_queue = transport.create_wait_queue()
    try:
        await client.publish_command(cmd, {})
        msg = await transport.wait_for_message(
            timeout=timeout,
            feedback_leaf="data_feedback",
            command_name=cmd,
            _queue=wait_queue,
        )
        extracted = extract_battery_cells(msg)
        return extracted if isinstance(extracted, dict) else {}
    except Exception as e:
        log(f"{cmd} quiet read failed: {e}")
        try:
            transport.release_queue(wait_queue)
        except Exception:
            pass
        return {}


def _is_plausible_temp(value: Any) -> bool:
    try:
        number = float(value)
    except (TypeError, ValueError):
        return False
    return -40.0 <= number <= 120.0


def extract_cell_values(data: Any) -> list[float]:
    """Pull individual cell °C readings from known battery_cell_temp_msg shapes."""
    if isinstance(data, list):
        return [float(item) for item in data if _is_plausible_temp(item)]
    if not isinstance(data, dict):
        return []
    inner = data.get("data")
    if isinstance(inner, (dict, list)) and inner is not data:
        nested = extract_cell_values(inner)
        if nested:
            return nested
    for key in ("temps", "cell_temps", "temperature_list", "battery_cell_temp", "cells"):
        value = data.get(key)
        if isinstance(value, list):
            nums = extract_cell_values(value)
            if nums:
                return nums
    cells: list[float] = []
    for i in range(1, 17):
        for name in (f"temperature{i}", f"temp{i}", f"cell{i}", f"cell_temp{i}", f"t{i}"):
            if name in data and _is_plausible_temp(data[name]):
                cells.append(float(data[name]))
                break
    return cells


def payload_has_temp(data: Any) -> bool:
    """True when the payload contains a real cell temperature, not an idle zero/ack."""
    values = extract_cell_values(data)
    if values:
        return any(abs(item) > 0.5 for item in values)
    skip = {"temp_err", "timestamp", "timeStamp", "state", "topic", "status", "msg"}
    if isinstance(data, dict):
        for key, value in data.items():
            name = str(key).lower()
            if name in skip:
                continue
            if "temp" in name and _is_plausible_temp(value) and abs(float(value)) > 0.5:
                return True
            if payload_has_temp(value):
                return True
        return False
    if isinstance(data, list):
        return any(payload_has_temp(item) for item in data)
    return False


def extract_battery_cells(msg: Any) -> dict[str, Any] | None:
    if not isinstance(msg, dict):
        return None
    data = msg.get("data") if "topic" in msg or "state" in msg else None
    if isinstance(data, dict) and payload_has_temp(data):
        return data
    if isinstance(data, list) and payload_has_temp(data):
        return {"cells": data}
    if payload_has_temp(msg):
        return {k: v for k, v in msg.items() if k not in {"topic", "state", "msg"}} or msg
    return None


async def cached_battery_cells(
    client: Any,
    state: dict[str, Any],
    timeout: float = 1.2,
    working_state: Any = None,
) -> dict[str, Any] | None:
    cached = state.get("last_battery_cells")
    cached_at = float(state.get("last_battery_cells_at") or 0)
    has_cache = isinstance(cached, dict) and payload_has_temp(cached)
    age = time.time() - cached_at
    idle = working_state == 0
    # Idle firmware often acks battery_cell_temp_msg with zeros / no temps.
    if has_cache and (idle or age < BATTERY_CELLS_CACHE_S):
        return cached
    cells = await request_feedback_quiet(client, "battery_cell_temp_msg", timeout)
    if isinstance(cells, dict) and payload_has_temp(cells):
        state["last_battery_cells"] = cells
        state["last_battery_cells_at"] = time.time()
        return cells
    return cached if has_cache else None


def load_config() -> dict[str, Any]:
    config_php = ROOT / "config.php"
    if not config_php.is_file():
        raise SystemExit("config.php not found")
    raw = subprocess.check_output(
        ["php", "-r", "echo json_encode(require $argv[1]);", str(config_php)],
        cwd=str(ROOT),
    )
    data = json.loads(raw.decode())
    if not isinstance(data, dict):
        raise SystemExit("config.php did not return an array")
    return data


def fix_buzzer_payload(cmd: str, payload: dict[str, Any]) -> dict[str, Any]:
    if cmd != "cmd_buzzer":
        return payload
    out = dict(payload)
    ts = out.get("timeStamp", out.get("timestamp"))
    if ts is None or (isinstance(ts, (int, float)) and ts < 10_000_000_000):
        out["timeStamp"] = int(time.time() * 1000)
    return out


async def force_controller(client: Any) -> dict[str, Any]:
    """Force get_controller — robot announces. Only for explicit Controller ON."""
    try:
        client._controller_acquired = False  # noqa: SLF001
    except Exception:
        pass
    result = await client.get_controller()
    await asyncio.sleep(0.45)
    raw = getattr(result, "raw", None) or {}
    return raw if isinstance(raw, dict) else {"msg": str(result)}


async def publish_quick(client: Any, cmd: str, payload: dict[str, Any], timeout: float = 0.8) -> bool:
    """Publish without waiting for an acknowledgement.

    data_feedback does not come back for cmd_vel while the cameras are
    publishing. Waiting for it held this session, and the page reported
    that the direction did not answer.
    """
    try:
        await asyncio.wait_for(client.publish_command(cmd, payload, wait=False), timeout=timeout)
        return True
    except Exception as exc:  # noqa: BLE001
        log(f"{cmd} did not finish in time ({exc})")
        return False


# The page repeats a held direction while the finger is down. Live cameras can
# fill the browser's connections so those repeats never arrive; one press must
# still keep the robot moving until release or this timeout.
DRIVE_STALE_S = 12.0
DRIVE_SEND_S = 0.1
DRIVE_CLAIM_EVERY_S = 3.0
DRIVE_PUSH_FRESH_S = 5.0
DRIVE_TRACE_S = 4.0
DRIVE_MIN_S = 0.4


def trace_robot_reply(state: dict[str, Any], data: dict[str, Any]) -> None:
    """Log what the robot answers while a direction is held and just after."""
    if time.time() > float(state.get("drive_trace_until") or 0):
        return
    topic = str(data.get("topic") or "?")
    body = json.dumps(data, separators=(",", ":"), default=str)
    log(f"Drive trace reply {topic}: {body[:300]}")


def robot_gives_app_control(client: Any) -> bool | None:
    """StateMSG.car_controller from a recent push: does the robot take the app's speed?"""
    try:
        raw, at = client.pushed_snapshot()
    except Exception:  # noqa: BLE001
        return None
    if not isinstance(raw, dict) or time.time() - at > DRIVE_PUSH_FRESH_S:
        return None
    state_msg = raw.get("StateMSG") if isinstance(raw.get("StateMSG"), dict) else {}
    if state_msg.get("car_controller") is None:
        return None
    return bool(state_msg.get("car_controller"))


def robot_state_line(client: Any) -> str:
    try:
        raw, at = client.pushed_snapshot()
    except Exception:  # noqa: BLE001
        return "no robot push"
    if not isinstance(raw, dict):
        return "no robot push yet"
    state_msg = raw.get("StateMSG") if isinstance(raw.get("StateMSG"), dict) else {}
    body = json.dumps(state_msg, separators=(",", ":"), default=str)
    return f"push {time.time() - at:.1f}s old StateMSG={body[:400]}"


class DriveMotion:
    """Stream the held direction to the robot about ten times a second.

    The robot only keeps moving while cmd_vel keeps arriving. This thread
    never takes the agent lock, so a status read or a camera keep-alive
    waiting on a silent robot cannot hold a direction back.

    A hold leaves camera check (live view keeps the robot in it, and in
    that mode it ignores a direction) and wakes the robot, then streams
    cmd_vel on the same broker connection Dock uses. It does not claim the
    controller; that is the Connect button's job.
    """

    def __init__(self, client: Any, state: dict[str, Any]) -> None:
        self.client = client
        self.state = state
        self._lock = threading.Lock()
        self._linear = 0.0
        self._angular = 0.0
        self._updated = 0.0
        self._press = (0.0, 0.0)
        self._press_until = 0.0
        self._stop = threading.Event()
        self._logged = 0.0
        self._claimed_at = 0.0
        self._thread = threading.Thread(target=self._run, name="yarbo-drive", daemon=True)
        self._thread.start()

    def set_velocity(self, linear: float, angular: float) -> None:
        now = time.time()
        moving = abs(linear) > 1e-6 or abs(angular) > 1e-6
        with self._lock:
            was_moving = abs(self._linear) > 1e-6 or abs(self._angular) > 1e-6
            if moving and not was_moving:
                self._press = (float(linear), float(angular))
                self._press_until = now + DRIVE_MIN_S
            elif moving:
                self._press = (float(linear), float(angular))
            self._linear = float(linear)
            self._angular = float(angular)
            self._updated = now

    def halt(self) -> None:
        with self._lock:
            self._press_until = 0.0
            self._linear = 0.0
            self._angular = 0.0
            self._updated = time.time()

    def _snapshot(self) -> tuple[float, float, float]:
        with self._lock:
            # A press that is let go before the next send still moves the
            # robot briefly; otherwise a quick tap never reached it.
            if self._linear == 0.0 and self._angular == 0.0 and time.time() < self._press_until:
                return self._press[0], self._press[1], self._updated
            return self._linear, self._angular, self._updated

    def _log_failure(self, exc: Exception) -> None:
        now = time.time()
        if now - self._logged > 1.0:
            self._logged = now
            log(f"drive publish failed: {exc}")

    def _start_hold(self, broker: Any) -> None:
        # The SDK's manual drive: get_controller, then working state, then
        # cmd_vel. Live view leaves the robot reporting car_controller false,
        # and then it ignores cmd_vel until something else changes its state.
        send = self.client.publish_on
        send(broker, "set_manul_camera_check", {"state": 0, "overtime": 0})
        if robot_gives_app_control(self.client) is not True:
            self._claim(broker, "start")
        send(broker, "set_working_state", {"state": 1, "source": "app"})
        send(broker, "wireless_charging_cmd", {"cmd": 0})
        send(broker, "emergency_unlock", {})

    def _claim(self, broker: Any, why: str) -> None:
        self.client.publish_on(broker, "get_controller", {})
        self._claimed_at = time.time()
        log(f"Drive: get_controller ({why}); {robot_state_line(self.client)}")

    def _run(self) -> None:
        while not self._stop.is_set():
            try:
                self._loop()
            except Exception:  # noqa: BLE001
                log("Drive sender failed; restarting it:\n" + traceback.format_exc())
                self._stop.wait(0.5)

    def _loop(self) -> None:
        broker: Any = None
        holding = False
        announced: tuple[float, float] | None = None
        last_trace = 0.0
        sent = 0
        zeros_left = 0
        while not self._stop.is_set():
            linear, angular, updated = self._snapshot()
            now = time.time()
            moving = abs(linear) > 1e-6 or abs(angular) > 1e-6
            if moving and now - updated > DRIVE_STALE_S:
                with self._lock:
                    if self._updated == updated:
                        self._linear = 0.0
                        self._angular = 0.0
                linear = angular = 0.0
                moving = False
                log("Drive: the page stopped repeating the direction; stopping")
            if not moving and zeros_left <= 0:
                self._stop.wait(0.05)
                continue
            try:
                if broker is None:
                    looked = time.time()
                    broker = self.client.drive_broker()
                    if time.time() - looked > 0.3:
                        log(f"Drive: broker lookup took {time.time() - looked:.1f}s")
                if moving:
                    self.state["drive_busy_until"] = now + 1.5
                    self.state["drive_trace_until"] = now + DRIVE_TRACE_S
                    if not holding:
                        log(f"Drive trace start: broker={getattr(broker, '_name', '?')} {robot_state_line(self.client)}")
                        self._start_hold(broker)
                        holding = True
                        last_trace = now
                        sent = 0
                    elif (
                        now - self._claimed_at >= DRIVE_CLAIM_EVERY_S
                        and robot_gives_app_control(self.client) is False
                    ):
                        self._claim(broker, "robot says car_controller false")
                        self.client.publish_on(broker, "set_working_state", {"state": 1, "source": "app"})
                    self.client.publish_on(broker, "cmd_vel", {"vel": linear, "rev": angular})
                    sent += 1
                    zeros_left = 3
                    if announced != (linear, angular):
                        announced = (linear, angular)
                        log(f"Drive: vel={linear:.2f} rev={angular:.2f}")
                    if now - last_trace >= 1.0:
                        last_trace = now
                        log(f"Drive trace hold: {sent} cmd_vel sent; {robot_state_line(self.client)}")
                else:
                    self.client.publish_on(broker, "cmd_vel", {"vel": 0.0, "rev": 0.0})
                    zeros_left -= 1
                    if zeros_left <= 0:
                        holding = False
                        broker = None
                        announced = None
                        self.state["manual_drive"] = False
                        log(f"Drive: stop after {sent} cmd_vel; {robot_state_line(self.client)}")
            except Exception as exc:  # noqa: BLE001
                self._log_failure(exc)
                broker = None
                holding = False
            self._stop.wait(DRIVE_SEND_S)


def drive_holds_session(state: dict[str, Any]) -> bool:
    """True while a direction is being carried out.

    Live view keeps sending set_manul_camera_check on. That puts the robot
    back into camera check, and a held direction only moved after the
    cameras were stopped. Skip those keep-alives for the hold.
    """
    if state.get("manual_drive"):
        return True
    return time.time() < float(state.get("drive_busy_until") or 0)


# Live-view keep-alives that put the robot back into camera check / vision.
VISION_DRIVE_BLOCK_CMDS = frozenset({
    "set_manul_camera_check",
    "smart_vision_control",
    "camera_toggle",
})


def queue_drive(client: Any, req: dict[str, Any], state: dict[str, Any]) -> dict[str, Any]:
    """Hand a direction to DriveMotion and answer at once.

    A direction needs the controller, and only the Connect button takes it.
    """
    linear = float(req.get("linear") or 0)
    angular = float(req.get("angular") or 0)
    moving = abs(linear) > 1e-6 or abs(angular) > 1e-6
    motion = state.get("motion")
    request = (round(linear, 2), round(angular, 2), str(req.get("why") or ""), str(req.get("pointer") or ""))
    if request != state.get("drive_request_seen"):
        state["drive_request_seen"] = request
        why = str(req.get("why") or "")
        pointer = str(req.get("pointer") or "")
        extra = ""
        if why or pointer:
            extra = f" why={why or '-'} pointer={pointer or '-'}"
        log(
            f"Drive request: vel={linear:.2f} rev={angular:.2f} "
            f"controller={bool(state.get('hold_controller'))}{extra}"
        )
    if moving and not state.get("hold_controller"):
        if isinstance(motion, DriveMotion):
            motion.halt()
        return {
            "ok": False,
            "op": "drive",
            "error": "Press Connect first, then hold a direction.",
            "needs_controller": True,
            **state_flags(state, client),
        }
    warning = None
    if moving:
        raw = state.get("last_raw") if isinstance(state.get("last_raw"), dict) else None
        state["work_hold"] = False
        state["work_latched"] = False
        state["dock_release"] = False
        state["manual_drive"] = True
        state["last_keepalive"] = time.time()
        warning = dock_block_reason(raw) or motion_fault_warning(raw)
        if warning and warning != state.get("drive_warning_seen"):
            log(f"Drive warning: {warning}")
        state["drive_warning_seen"] = warning
    # Camera keep-alives must not put the robot back into camera check for
    # the whole hold, even when the page cannot refresh the direction.
    state["drive_busy_until"] = time.time() + max(1.5, DRIVE_STALE_S)

    if isinstance(motion, DriveMotion):
        why = str(req.get("why") or "")
        # An explicit release must clear the short-press latch. Otherwise a
        # zero that races with a leftover hold can restart motion, and the
        # robot only twitches when Disconnect runs.
        if (not moving) and why in {
            "mouseup",
            "pointerup",
            "touchend",
            "touchcancel",
            "blur",
            "blind",
            "force-stop",
            "buttons-up",
            "toggle-off",
            "stop",
        }:
            motion.halt()
        else:
            motion.set_velocity(linear, angular)
    else:
        log("drive has no motion sender")
    out: dict[str, Any] = {
        "ok": True,
        "op": "drive",
        "linear": linear,
        "angular": angular,
        **state_flags(state, client),
    }
    if warning:
        out["warning"] = warning
    return out


async def wake_for_control(client: Any) -> None:
    """Leave idle so lights/actions are not dropped after ~0.5s (no voice prompt)."""
    await publish_quick(
        client,
        "set_working_state",
        {"state": 1, "source": "smart_home"},
        timeout=0.8,
    )


async def sleep_from_control(client: Any) -> None:
    """Return robot to idle when panel releases controller hold."""
    try:
        await client.publish_command("set_working_state", {"state": 0})
    except Exception as e:
        log(f"set_working_state 0 failed: {e}")


async def ensure_controller_role(client: Any) -> None:
    """Claim get_controller if the SDK flag was lost — no working_state change."""
    if getattr(client, "controller_acquired", False):
        return
    await client.get_controller()
    await asyncio.sleep(0.45)


async def ensure_session(client: Any) -> None:
    """Keep MQTT command session usable without re-announcing controller.

    get_controller only if the SDK flag was lost (reconnect). Otherwise wake only.
    """
    await ensure_controller_role(client)
    await wake_for_control(client)


async def claim_controller(client: Any) -> dict[str, Any]:
    """Explicit Controller ON: announce once + wake."""
    ack = await force_controller(client)
    await wake_for_control(client)
    return ack


async def assert_lights_on(client: Any) -> None:
    await ensure_session(client)
    await client.publish_command("light_ctrl", COMMUNITY_LIGHTS_ON)


def start_plan_payload(plan_id: Any, percent: int) -> dict[str, Any]:
    nid: Any = int(plan_id) if str(plan_id).isdigit() else plan_id
    return {"planId": nid, "id": nid, "percent": max(0, min(100, int(percent)))}


async def apply_command_session(
    client: Any,
    state: dict[str, Any],
    session: str,
    cmds: list[str] | None = None,
) -> None:
    """Claim controller, then wake for control or hold awake until a job latches."""
    if session == "work":
        await ensure_controller_role(client)
        if state.get("manual_drive"):
            try:
                await client.publish_command("cmd_vel", {"vel": 0.0, "rev": 0.0})
            except Exception as e:
                log(f"cmd_vel stop before work failed: {e}")
            state["manual_drive"] = False
        # Firmware drops start_plan / cmd_recharge while idle (working_state 0).
        await wake_for_control(client)
        state["hold_controller"] = True
        state["control_session"] = False
        state["work_hold"] = True
        state["last_keepalive"] = time.time()
        cmd_names = [str(c) for c in (cmds or []) if c]
        if any(c in WORK_STARTUP_CMDS for c in cmd_names):
            state["work_latched"] = False
            state["work_started_at"] = time.time()
            state["keepalive_soon"] = True
            state["quiet_until"] = time.time() + 4.0
            log("Work session: controller + wake; hold awake until the job latches")
        else:
            state["work_latched"] = True
            state["keepalive_soon"] = False
            log("Work session: controller + wake once (no startup hold)")
        return
    state["work_hold"] = False
    state["work_latched"] = False
    await ensure_session(client)
    state["hold_controller"] = True
    state["control_session"] = True
    state["last_keepalive"] = time.time()


def parse_controller_reality(raw: dict[str, Any]) -> dict[str, Any]:
    state_msg = raw.get("StateMSG") if isinstance(raw.get("StateMSG"), dict) else {}
    working = state_msg.get("working_state")
    led = raw.get("LedInfoMSG") if isinstance(raw.get("LedInfoMSG"), dict) else {}
    white = 0.0
    for channel in ("led_head", "led_left_w", "led_right_w"):
        if channel in led and isinstance(led[channel], (int, float)):
            white = max(white, float(led[channel]))
    # joy_usb/joy_state are hub health flags on this firmware — not "gamepad holding control".
    return {
        "car_controller": bool(state_msg.get("car_controller")),
        "machine_controller": (
            int(state_msg["machine_controller"])
            if state_msg.get("machine_controller") is not None
            else None
        ),
        "working_state": int(working) if working is not None else None,
        "control_awake": int(working or 0) == 1,
        "white_leds": white,
        "joy_connected": False,
    }


def state_flags(state: dict[str, Any], client: Any | None = None) -> dict[str, Any]:
    out: dict[str, Any] = {
        "hold_controller": bool(state.get("hold_controller")),
        "lights_on": bool(state.get("lights_on")),
    }
    if client is not None:
        out["controller_acquired"] = bool(getattr(client, "controller_acquired", False))
    raw_at = float(state.get("last_raw_at") or 0.0)
    if raw_at > 0.0:
        out["cache_age_s"] = max(0, int(time.time() - raw_at))
    miss_at = float(state.get("last_telemetry_miss_at") or 0.0)
    if miss_at > 0.0:
        out["miss_age_s"] = max(0, int(time.time() - miss_at))
    if isinstance(state.get("last_raw"), dict):
        out.update(parse_controller_reality(state["last_raw"]))
    return out


async def read_controller_reality(client: Any, state: dict[str, Any]) -> dict[str, Any]:
    try:
        snap = await client.get_status(timeout=2.5, acquire_controller=False)
        if snap and store_last_raw(state, getattr(snap, "raw", None)):
            mark_job_from_raw(state, state["last_raw"])
            return parse_controller_reality(state["last_raw"])
    except Exception:
        pass
    if isinstance(state.get("last_raw"), dict):
        return parse_controller_reality(state["last_raw"])
    return {
        "car_controller": False,
        "machine_controller": None,
        "working_state": None,
        "control_awake": False,
        "white_leds": 0.0,
        "joy_connected": False,
    }


async def soft_keepalive(client: Any, state: dict[str, Any]) -> None:
    """Quiet hold: wake (+ lights) without get_controller speech."""
    if time.time() < float(state.get("drive_busy_until") or 0):
        return
    if state.get("work_hold") and not state.get("lights_on") and not state.get("control_session"):
        await wake_for_control(client)
        return
    try:
        # A slow controller claim must not sit in front of a direction.
        await asyncio.wait_for(ensure_session(client), timeout=0.8)
    except TimeoutError:
        pass
    if state.get("lights_on"):
        await publish_quick(client, "light_ctrl", COMMUNITY_LIGHTS_ON, timeout=0.8)


def charging_status_of(raw: dict[str, Any] | None) -> int:
    if not isinstance(raw, dict):
        return 0
    state_msg = raw.get("StateMSG") if isinstance(raw.get("StateMSG"), dict) else {}
    try:
        return int(state_msg.get("charging_status") or 0)
    except (TypeError, ValueError):
        return 0


def battery_capacity_of(raw: dict[str, Any] | None) -> int | None:
    if not isinstance(raw, dict):
        return None
    battery = raw.get("BatteryMSG") if isinstance(raw.get("BatteryMSG"), dict) else {}
    cap = battery.get("capacity")
    try:
        return int(cap) if cap is not None else None
    except (TypeError, ValueError):
        return None


def dock_block_reason(raw: dict[str, Any] | None) -> str | None:
    """Warn only while still taking charge. Full on the pad is driveable after undock."""
    charging = charging_status_of(raw)
    if charging <= 0:
        return None
    capacity = battery_capacity_of(raw)
    if capacity is not None and capacity >= 95:
        return None
    return (
        f"Robot reports charging_status={charging}. "
        "Leave the charger before manual drive."
    )


def motion_fault_warning(raw: dict[str, Any] | None) -> str | None:
    """Surface firmware fault flags that often coincide with dead cmd_vel / buzzer."""
    if not isinstance(raw, dict):
        return None
    body = raw.get("BodyMsg") if isinstance(raw.get("BodyMsg"), dict) else {}
    abnormal = raw.get("abnormal_msg") if isinstance(raw.get("abnormal_msg"), dict) else {}
    power = body.get("power_fault_state")
    if power is None:
        power = abnormal.get("power_fault")
    try:
        power_i = int(power) if power is not None else 0
    except (TypeError, ValueError):
        power_i = 0
    if power_i > 0:
        return (
            f"Robot reports power_fault={power_i}. "
            "Chassis/buzzer may stay locked until this clears (check app / reboot robot)."
        )
    return None


async def handle_request(
    client: Any,
    req: dict[str, Any],
    state: dict[str, Any],
) -> dict[str, Any]:
    try:
        from yarbo.exceptions import YarboNotControllerError, YarboTimeoutError
    except ImportError:  # python-yarbo optional; cloud client raises RuntimeError instead
        class YarboNotControllerError(Exception):
            pass

        class YarboTimeoutError(Exception):
            pass

    op = str(req.get("op") or "")

    if op == "ping":
        return {
            "ok": True,
            "controller": bool(getattr(client, "controller_acquired", False)),
            "connected": bool(getattr(client, "is_connected", False)),
            "engine": "yarbo-cloud",
            "transport": "cloud",
            "telemetry": True,
            **state_flags(state, client),
        }

    if not getattr(client, "is_connected", False):
        return {
            "ok": False,
            "error": (
                "Cloud MQTT not connected. Check Yarbo account email/password and serial "
                "in Settings → Yarbo, then Save (that restarts the agent)."
            ),
        }

    try:
        if op == "read_plans":
            # Listing plans must not take the controller, and the wait must
            # not hold the agent lock (keepalive and drive stay free).
            timeout = float(req.get("timeout") or 20.0)
            reader = getattr(client, "read_all_plan", None)
            if not callable(reader):
                return {"ok": False, "error": "Plan list is not available on this agent"}
            try:
                envelope = await reader(timeout=timeout)
            except Exception as e:
                return {"ok": False, "op": "read_plans", "error": str(e)}
            return {"ok": True, "op": "read_plans", "data": envelope}

        if op == "telemetry":
            adopt_pushed_raw(state, client)
            # A dock / lights / drive click is already waiting. Hand back the
            # last snapshot and let that click use the session.
            if _control_waiters > 0 and telemetry_raw_usable(state.get("last_raw")):
                return {
                    "ok": True,
                    "op": "telemetry",
                    "raw": attach_plan_feedback(state["last_raw"], state),
                    "wifi": state.get("last_wifi"),
                    "battery_cells": state.get("last_battery_cells"),
                    "cached": True,
                    **state_flags(state, client),
                }
            timeout = float(req.get("timeout") or 4.0)
            want_wifi = bool(req.get("wifi", True))
            prefer_cache = bool(req.get("prefer_cache", False))
            # Quiet window after lights / work start — do not poke the robot.
            quiet_until = float(state.get("quiet_until") or 0)
            if time.time() < quiet_until:
                if isinstance(state.get("last_raw"), dict):
                    return {
                        "ok": True,
                        "op": "telemetry",
                        "raw": attach_plan_feedback(state["last_raw"], state),
                        "wifi": state.get("last_wifi"),
                        "battery_cells": state.get("last_battery_cells"),
                        "cached": True,
                        **state_flags(state, client),
                    }
                return {
                    "ok": False,
                    "error": "telemetry quiet after command",
                    "transient": True,
                    **state_flags(state, client),
                }
            # PaperMono compact polls every ~15s; serve last_raw immediately so the
            # tablet's 8s HTTP budget is not burned waiting on get_status.
            if prefer_cache and isinstance(state.get("last_raw"), dict):
                await maybe_request_plan_feedback(client, state)
                return {
                    "ok": True,
                    "op": "telemetry",
                    "raw": attach_plan_feedback(state["last_raw"], state),
                    "wifi": state.get("last_wifi"),
                    "battery_cells": state.get("last_battery_cells"),
                    "cached": True,
                    **state_flags(state, client),
                }
            # Offline robot + empty cache: do not re-wait get_status on every poll.
            if prefer_cache and telemetry_miss_cooling(state):
                return {
                    "ok": False,
                    "error": "telemetry timeout",
                    "transient": True,
                    "cooldown": True,
                    **state_flags(state, client),
                }

            try:
                status = await client.get_status(timeout=timeout, acquire_controller=False)
            except TimeoutError as exc:
                # Official SDK: "No data_feedback response for 'get_device_msg' within Xs"
                if telemetry_raw_usable(state.get("last_raw")):
                    await maybe_request_plan_feedback(client, state)
                    return {
                        "ok": True,
                        "op": "telemetry",
                        "raw": attach_plan_feedback(state["last_raw"], state),
                        "wifi": state.get("last_wifi"),
                        "battery_cells": state.get("last_battery_cells"),
                        "cached": True,
                        "transient": True,
                        **state_flags(state, client),
                    }
                mark_telemetry_miss(state)
                return {
                    "ok": False,
                    "error": str(exc) or "telemetry timeout",
                    "transient": True,
                    **state_flags(state, client),
                }
            raw = getattr(status, "raw", None) if status is not None else None
            stale = bool(getattr(status, "stale", False)) if status is not None else False
            if not store_last_raw(state, raw):
                if telemetry_raw_usable(state.get("last_raw")):
                    await maybe_request_plan_feedback(client, state)
                    return {
                        "ok": True,
                        "op": "telemetry",
                        "raw": attach_plan_feedback(state["last_raw"], state),
                        "wifi": state.get("last_wifi"),
                        "battery_cells": state.get("last_battery_cells"),
                        "cached": True,
                        "transient": True,
                        **state_flags(state, client),
                    }
                mark_telemetry_miss(state)
                return {
                    "ok": False,
                    "error": "telemetry timeout",
                    "transient": True,
                    **state_flags(state, client),
                }
            if stale:
                await maybe_request_plan_feedback(client, state)
                return {
                    "ok": True,
                    "op": "telemetry",
                    "raw": attach_plan_feedback(state["last_raw"], state),
                    "wifi": state.get("last_wifi"),
                    "battery_cells": state.get("last_battery_cells"),
                    "cached": True,
                    "transient": True,
                    **state_flags(state, client),
                }
            raw = state["last_raw"]
            await maybe_request_plan_feedback(client, state)
            if charging_status_of(raw) <= 0:
                state["pad_released"] = False
            mark_job_from_raw(state, raw)
            working_state = (raw.get("StateMSG") or {}).get("working_state")
            # Quiet soft-wake soon if a lights/drive session fell idle (not a latched job).
            if wants_wakeup(state) and working_state == 0:
                state["keepalive_soon"] = True
            if (
                state.get("hold_controller")
                and not state.get("work_hold")
                and not state.get("manual_drive")
                and not getattr(client, "controller_acquired", False)
            ):
                try:
                    await ensure_controller_role(client)
                    log("Re-claimed controller after session loss (quiet)")
                except Exception as e:
                    log(f"Quiet re-claim failed: {e}")
            wifi = None
            if want_wifi:
                try:
                    wifi = await client.get_connected_wifi(timeout=min(1.5, timeout))
                    state["last_wifi"] = wifi
                except Exception:
                    wifi = state.get("last_wifi")
            cells = await cached_battery_cells(
                client, state, timeout=min(1.2, timeout), working_state=working_state
            )
            return {
                "ok": True,
                "op": "telemetry",
                "raw": attach_plan_feedback(raw, state),
                "wifi": wifi,
                "battery_cells": cells,
                **state_flags(state, client),
            }

        if op == "controller":
            on = bool(req.get("on"))
            state["drive_trace_until"] = time.time() + DRIVE_TRACE_S
            log(f"Controller {'on' if on else 'off'} trace: {robot_state_line(client)}")
            if on:
                result = await claim_controller(client)
                state["hold_controller"] = True
                state["control_session"] = True
                state["work_hold"] = False
                state["work_latched"] = False
                state["dock_release"] = False
                state["manual_drive"] = False
                state["keepalive_soon"] = False
                state["last_keepalive"] = time.time()
                robot = await read_controller_reality(client, state)
                log(
                    "Controller HOLD on "
                    f"(single get_controller + wake; awake={robot.get('control_awake')} "
                    f"working={robot.get('working_state')} msg={result.get('msg')!r})"
                )
                return {
                    "ok": True,
                    "op": "controller",
                    "on": True,
                    "ack_msg": result.get("msg"),
                    **state_flags(state, client),
                    **robot,
                }

            motion = state.get("motion")
            if isinstance(motion, DriveMotion):
                motion.halt()
            # Releasing a lights/drive session returns to idle. A work hold
            # must not send set_working_state 0 — that would stop a running plan.
            had_control_session = bool(
                state.get("control_session")
                or state.get("lights_on")
                or state.get("manual_drive")
            )
            if state.get("lights_on"):
                try:
                    await client.publish_command("light_ctrl", COMMUNITY_LIGHTS_OFF)
                except Exception as e:
                    log(f"Lights off during controller release failed: {e}")
                state["lights_on"] = False
            if had_control_session:
                await sleep_from_control(client)
            state["hold_controller"] = False
            state["control_session"] = False
            state["work_hold"] = False
            state["work_latched"] = False
            state["manual_drive"] = False
            state["pad_released"] = False
            state["keepalive_soon"] = False
            try:
                client._controller_acquired = False  # noqa: SLF001
            except Exception:
                pass
            log(
                "Controller HOLD off"
                + (" (idle + stop keepalive)" if had_control_session else " (quiet; work state unchanged)")
            )
            robot = await read_controller_reality(client, state)
            return {
                "ok": True,
                "op": "controller",
                "on": False,
                **state_flags(state, client),
                **robot,
            }

        if op == "lights":
            on = bool(req.get("on"))

            # Charging (any status > 0): firmware often only flashes lights ~0.5s then drops them.
            charging_status = None
            try:
                snap = await client.get_status(timeout=2.5, acquire_controller=False)
                if snap and store_last_raw(state, getattr(snap, "raw", None)):
                    charging_status = (state["last_raw"].get("StateMSG") or {}).get("charging_status")
            except Exception:
                pass

            if on:
                await assert_lights_on(client)
                state["lights_on"] = True
                state["hold_controller"] = True
                state["control_session"] = True
                state["keepalive_soon"] = False
                state["last_keepalive"] = time.time()
                log(f"Lights ON (wake + light_ctrl) charging_status={charging_status}")
            else:
                await ensure_session(client)
                await client.publish_command("light_ctrl", COMMUNITY_LIGHTS_OFF)
                state["lights_on"] = False
                state["keepalive_soon"] = False
                log(f"Lights OFF charging_status={charging_status}")

            state["quiet_until"] = time.time() + 3.0
            await asyncio.sleep(0.15)
            return {
                "ok": True,
                "op": "lights",
                "on": on,
                "charging_status": charging_status,
                "charging": bool(charging_status),
                **state_flags(state, client),
            }

        if op == "stop":
            motion = state.get("motion")
            if isinstance(motion, DriveMotion):
                motion.halt()
            if not getattr(client, "controller_acquired", False):
                await ensure_controller_role(client)
            state["manual_drive"] = False
            state["dock_release"] = False
            state["work_hold"] = False
            state["work_latched"] = False
            state["keepalive_soon"] = False
            state["hold_controller"] = True
            raw = state.get("last_raw") if isinstance(state.get("last_raw"), dict) else None
            if charging_status_of(raw) <= 0:
                state["pad_released"] = False
            for cmd, payload in STOP_COMMANDS:
                try:
                    await client.publish_command(cmd, payload)
                except Exception as e:
                    log(f"stop {cmd} failed: {e}")
            log("Stop sent immediately (cmd_vel 0, dstopp, dstop, stop, stop_plan)")
            return {
                "ok": True,
                "op": "stop",
                "cmd": "stop",
                "via": "immediate",
                **state_flags(state, client),
            }

        if op == "drive":
            return queue_drive(client, req, state)

        if op == "buzzer":
            if not state.get("hold_controller"):
                return {
                    "ok": False,
                    "error": "Connect the Controller first, then use Buzzer.",
                }
            await ensure_session(client)
            state["last_keepalive"] = time.time()
            # Official SDK shape (ACK: "Sound settings updated successfully.") first.
            await client.publish_command(
                "set_sound_param",
                {"enable": True, "vol": 1.0, "mode": 0},
            )
            await asyncio.sleep(0.1)
            try:
                await client.set_sound_param(100, 1)
                await asyncio.sleep(0.05)
                await client.set_sound(100, 0)
                await asyncio.sleep(0.05)
            except Exception as e:
                log(f"set_sound* before buzzer failed: {e}")

            # Official Data SDK play-sound button path.
            await client.publish_command("song_cmd", {"song_name": "find yarbo"})
            await asyncio.sleep(0.4)
            # HA beep: hold buzzer on briefly (fire-and-forget, no data_feedback).
            await client.buzzer(state=1)
            await asyncio.sleep(2.0)
            await client.buzzer(state=0)
            for song_id in (0, 1, 2):
                try:
                    await client.play_song(song_id)
                    await asyncio.sleep(0.3)
                except Exception as e:
                    log(f"play_song({song_id}) failed: {e}")
            log("Buzzer: set_sound_param + find yarbo + hold 2s + songId 0..2")
            return {
                "ok": True,
                "op": "buzzer",
                "cmd": "cmd_buzzer",
                "note": (
                    "Sound commands sent. If you still hear nothing, check the robot "
                    "volume in the Yarbo app and whether power_fault is non-zero."
                ),
                **state_flags(state, client),
            }

        if op == "publish":
            cmd = str(req.get("cmd") or "")
            if not cmd:
                return {"ok": False, "error": "cmd required"}
            payload = req.get("payload") if isinstance(req.get("payload"), dict) else {}
            payload = fix_buzzer_payload(cmd, payload)
            # Live view must not call get_controller. That announces
            # "app controller connected" and can pause a running job.
            if session_mode(req) == "vision":
                state["vision_at"] = time.time()
                # Live view repeats set_manul_camera_check about every 10s.
                # That puts the robot back into camera check, and a held
                # direction only moved after the cameras were stopped.
                if cmd in VISION_DRIVE_BLOCK_CMDS and drive_holds_session(state):
                    return {
                        "ok": True,
                        "op": "publish",
                        "cmd": cmd,
                        "session": "vision",
                        "skipped": "drive",
                        **state_flags(state, client),
                    }
                # A camera keep-alive must not sit on this session while a
                # direction is waiting, and it must not hold the session for
                # the whole publish timeout.
                acked = False
                try:
                    if req.get("ack"):
                        waited = await asyncio.wait_for(
                            client.publish_and_wait(cmd, payload, timeout=1.5),
                            timeout=2.0,
                        )
                        acked = bool(waited.get("acked")) if isinstance(waited, dict) else False
                    else:
                        await asyncio.wait_for(
                            client.publish_command(cmd, payload, wait=False),
                            timeout=1.0,
                        )
                except TimeoutError:
                    log(f"vision {cmd} gave the session back for drive")
                return {
                    "ok": True,
                    "op": "publish",
                    "cmd": cmd,
                    "session": "vision",
                    "acked": acked,
                    **state_flags(state, client),
                }
            await apply_command_session(client, state, session_mode(req), [cmd])
            await client.publish_command(cmd, payload)
            if cmd in WORK_STARTUP_CMDS:
                await asyncio.sleep(0.35)
                await wake_for_control(client)
                state["last_keepalive"] = time.time()
            await asyncio.sleep(0.15)
            return {"ok": True, "op": "publish", "cmd": cmd, **state_flags(state, client)}

        if op == "publish_variants":
            variants = req.get("variants")
            if not isinstance(variants, list) or not variants:
                return {"ok": False, "error": "variants required"}
            cmds: list[str] = []
            prepared: list[tuple[str, dict[str, Any]]] = []
            for variant in variants:
                if not isinstance(variant, dict) or "cmd" not in variant:
                    continue
                cmd = str(variant["cmd"])
                payload = variant.get("payload") if isinstance(variant.get("payload"), dict) else {}
                payload = fix_buzzer_payload(cmd, payload)
                cmds.append(cmd)
                prepared.append((cmd, payload))
            await apply_command_session(client, state, session_mode(req), cmds)
            last_cmd = ""
            for cmd, payload in prepared:
                await client.publish_command(cmd, payload)
                last_cmd = cmd
            if last_cmd in WORK_STARTUP_CMDS:
                await asyncio.sleep(0.35)
                await wake_for_control(client)
                state["last_keepalive"] = time.time()
            await asyncio.sleep(0.2)
            return {
                "ok": True,
                "op": "publish_variants",
                "cmd": last_cmd,
                **state_flags(state, client),
            }

        if op == "start_plan":
            plan_id = req.get("plan_id", req.get("planId"))
            if plan_id is None or str(plan_id).strip() == "":
                return {"ok": False, "error": "plan_id is required"}
            percent = max(0, min(100, int(req.get("percent") or 0)))
            combined = start_plan_payload(plan_id, percent)
            # Do not wait on SDK data_feedback here: handle_request holds the
            # agent lock, so keepalive cannot wake the robot and idle firmware
            # drops start_plan. Official payload + work-hold until latch.
            await apply_command_session(client, state, "work", ["start_plan"])
            await client.publish_command("start_plan", combined)
            await asyncio.sleep(0.35)
            await wake_for_control(client)
            state["last_keepalive"] = time.time()
            log(f"start_plan official payload plan={combined['planId']} percent={percent}")
            return {
                "ok": True,
                "op": "start_plan",
                "cmd": "start_plan",
                "plan_id": combined["planId"],
                "percent": percent,
                "via": "official_payload",
                **state_flags(state, client),
            }

        if op == "return_to_dock":
            # Send the dock while the robot is awake, then let go of the
            # controller. Holding it keeps the robot in manual mode, so the
            # dock used to wait until the controller button was turned off.
            # Do not turn the cameras off; live view stays up on the way home.
            await publish_quick(client, "cmd_vel", {"vel": 0.0, "rev": 0.0})
            await publish_quick(client, "set_working_state", {"state": 1, "source": "smart_home"})
            await publish_quick(client, "wireless_charging_cmd", {"cmd": 0})
            sent = await publish_quick(client, "cmd_recharge", {"cmd": 2})
            if not sent:
                return {
                    "ok": False,
                    "error": "Dock did not reach the robot. Press Dock again.",
                    "op": "return_to_dock",
                }
            state["dock_release"] = True
            state["hold_controller"] = False
            state["control_session"] = False
            state["work_hold"] = False
            state["work_latched"] = False
            state["manual_drive"] = False
            state["keepalive_soon"] = False
            try:
                client._controller_acquired = False  # noqa: SLF001
            except Exception:
                pass
            log("return_to_dock sent and controller released so the robot can leave manual mode")
            return {
                "ok": True,
                "op": "return_to_dock",
                "cmd": "cmd_recharge",
                "via": "official_payload",
                **state_flags(state, client),
            }

        return {
            "ok": False,
            "error": "Unknown op. Valid: ping, telemetry, controller, lights, buzzer, drive, stop, publish, publish_variants, start_plan, return_to_dock",
        }
    except YarboNotControllerError as e:
        return {
            "ok": False,
            "error": "Robot did not grant controller role. Close the Yarbo mobile app and try again.",
            "detail": str(e),
        }
    except (YarboTimeoutError, TimeoutError) as e:
        try:
            client._controller_acquired = False  # noqa: SLF001
        except Exception:
            pass
        msg = str(e) or "telemetry timeout"
        if op == "telemetry" and telemetry_raw_usable(state.get("last_raw")):
            return {
                "ok": True,
                "op": "telemetry",
                "raw": attach_plan_feedback(state["last_raw"], state),
                "wifi": state.get("last_wifi"),
                "battery_cells": state.get("last_battery_cells"),
                "cached": True,
                "transient": True,
                **state_flags(state, client),
            }
        return {"ok": False, "error": msg, "transient": True}
    except Exception as e:
        log(f"Command error: {e}")
        traceback.print_exc(file=sys.stderr)
        try:
            client._controller_acquired = False  # noqa: SLF001
        except Exception:
            pass
        msg = str(e)
        transient = "data_feedback" in msg.lower() or "get_device_msg" in msg.lower()
        if op == "telemetry" and transient and telemetry_raw_usable(state.get("last_raw")):
            return {
                "ok": True,
                "op": "telemetry",
                "raw": attach_plan_feedback(state["last_raw"], state),
                "wifi": state.get("last_wifi"),
                "battery_cells": state.get("last_battery_cells"),
                "cached": True,
                "transient": True,
                **state_flags(state, client),
            }
        out: dict[str, Any] = {"ok": False, "error": msg}
        if transient:
            out["transient"] = True
        return out


async def controller_keepalive_loop(
    client: Any,
    lock: asyncio.Lock,
    state: dict[str, Any],
) -> None:
    """Soft hold while lights/drive/Controller On, and until a started job latches."""
    while True:
        await asyncio.sleep(0.5)
        if not getattr(client, "is_connected", False):
            continue
        if not wants_wakeup(state):
            continue
        now = time.time()
        since = now - float(state.get("last_keepalive") or 0)
        min_gap = keepalive_min_gap(state)
        if since < min_gap:
            continue
        work_startup = bool(state.get("work_hold") and not state.get("work_latched"))
        repeat_s = WORK_STARTUP_KEEPALIVE_GAP_S if work_startup else CONTROLLER_KEEPALIVE_S
        due = bool(state.get("keepalive_soon")) or since >= repeat_s
        if not due:
            continue
        try:
            if time.time() < float(state.get("drive_busy_until") or 0):
                continue
            async with lock:
                if not wants_wakeup(state):
                    continue
                if time.time() < float(state.get("drive_busy_until") or 0):
                    continue
                await soft_keepalive(client, state)
                state["last_keepalive"] = time.time()
                state["keepalive_soon"] = False
                if state.get("lights_on"):
                    state["quiet_until"] = time.time() + 2.0
                log(
                    "Controller keepalive: soft wake"
                    + (" + light_ctrl" if state.get("lights_on") else "")
                    + (" (work startup)" if work_startup else "")
                    + " (no get_controller)"
                )
        except Exception as e:
            log(f"Controller keepalive failed: {e}")
            try:
                client._controller_acquired = False  # noqa: SLF001
            except Exception:
                pass


async def handle_client(
    reader: asyncio.StreamReader,
    writer: asyncio.StreamWriter,
    client: Any,
    lock: asyncio.Lock,
    state: dict[str, Any],
) -> None:
    global _control_waiters
    try:
        while True:
            line = await reader.readline()
            if not line:
                break
            text = line.decode("utf-8", errors="replace").strip()
            if not text:
                continue
            try:
                req = json.loads(text)
            except json.JSONDecodeError:
                resp: dict[str, Any] = {"ok": False, "error": "Invalid JSON"}
                writer.write((json.dumps(resp) + "\n").encode())
                await writer.drain()
                continue

            req_id = req.get("id") if isinstance(req, dict) else None
            op = str(req.get("op") or "") if isinstance(req, dict) else ""
            vision = isinstance(req, dict) and op == "publish" and str(req.get("session") or "") == "vision"
            if not isinstance(req, dict):
                resp = {"ok": False, "error": "Invalid JSON"}
            elif answers_without_lock(req, state, client):
                resp = await handle_request(client, req, state)
            elif vision:
                # A camera keep-alive can wait 1.5s for an acknowledgement
                # the robot does not send while the cameras publish. It must
                # not hold Connect, Dock, or the panel's ping behind it.
                resp = await handle_request(client, req, state)
            else:
                control = op in _CONTROL_OPS
                if control:
                    _control_waiters += 1
                else:
                    waited = 0.0
                    while _control_waiters > 0 and waited < 2.0:
                        await asyncio.sleep(0.02)
                        waited += 0.02
                try:
                    async with lock:
                        resp = await handle_request(client, req, state)
                finally:
                    if control:
                        _control_waiters -= 1
            if req_id is not None:
                resp["id"] = req_id
            writer.write((json.dumps(resp, separators=(",", ":")) + "\n").encode())
            await writer.drain()
    except Exception as e:
        log(f"Client handler error: {e}")
    finally:
        try:
            writer.close()
            await writer.wait_closed()
        except Exception:
            pass


async def connect_mqtt(client: Any) -> None:
    delay = 1.0
    while True:
        try:
            if not getattr(client, "is_connected", False):
                await client.connect()
                log("Cloud MQTT connected (controller not held until panel requests it)")
            try:
                await client.start_polling(interval_seconds=15.0, acquire_controller=False)
                log("Cloud telemetry subscription ready")
            except Exception as e:
                log(f"WARNING: start_polling failed: {e}")
            return
        except Exception as e:
            log(f"Cloud MQTT connect failed: {e} (retry in {delay:.0f}s)")
            await asyncio.sleep(delay)
            delay = min(15.0, delay * 1.5)


async def vestaboard_tick_loop() -> None:
    """Backup Note push only when vestaboard_watch heartbeat is stale."""
    php = os.environ.get("YARBO_PHP_BIN") or "php"
    script = str(ROOT / "scripts" / "vestaboard_watch.php")
    heartbeat = ROOT / "data" / "vestaboard-watch.heartbeat"
    # Match PHP watcherStale default (90s) with a little slack so we do not
    # double-run beside a healthy panel.sh loop.
    stale_after_s = 75.0
    while True:
        await asyncio.sleep(VESTABOARD_TICK_S)
        try:
            if heartbeat.is_file():
                age = time.time() - heartbeat.stat().st_mtime
                if age < stale_after_s:
                    continue
        except OSError:
            pass
        try:
            proc = await asyncio.create_subprocess_exec(
                php,
                script,
                "--once",
                stdout=asyncio.subprocess.DEVNULL,
                stderr=asyncio.subprocess.DEVNULL,
            )
            await asyncio.wait_for(proc.wait(), timeout=25.0)
        except Exception as e:
            log(f"vestaboard tick failed: {e}")


def load_cloud_credentials() -> dict[str, str]:
    path = ROOT / "data" / "cloud-config.json"
    if not path.is_file():
        return {"email": "", "password": ""}
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError):
        return {"email": "", "password": ""}
    if not isinstance(data, dict):
        return {"email": "", "password": ""}
    return {
        "email": str(data.get("email") or "").strip(),
        "password": str(data.get("password") or ""),
    }


async def amain() -> int:
    try:
        from yarbo_cloud_control import YarboCloudControlClient
    except ImportError:
        sys.path.insert(0, str(ROOT / "scripts"))
        try:
            from yarbo_cloud_control import YarboCloudControlClient
        except ImportError as e:
            log(f"yarbo_cloud_control import failed: {e}")
            return 1

    try:
        import yarbo_robot_sdk  # noqa: F401
    except ImportError:
        log("yarbo-data-sdk is not installed. Run: ./scripts/install.sh")
        return 1

    config = load_config()
    serial = str(config.get("serial") or "").strip()
    cloud = load_cloud_credentials()
    email = cloud["email"]
    password = cloud["password"]
    agent_port = int(os.environ.get("YARBO_MQTT_AGENT_PORT") or 8765)

    if not serial:
        log("serial must be set in config.php")
        return 1
    if not email or not password:
        log("Cloud email/password required in data/cloud-config.json (Settings → Yarbo)")
        return 1

    # Bind the local control port before MQTT connect so the panel cannot
    # spawn a second agent onto 8765 while we are still reaching the robot.
    lock = asyncio.Lock()
    state: dict[str, Any] = {
        "hold_controller": False,
        "control_session": False,
        "work_hold": False,
        "work_latched": False,
        "work_started_at": 0.0,
        "lights_on": False,
        "manual_drive": False,
        "pad_released": False,
        "last_raw": None,
        "last_raw_at": 0.0,
        "last_telemetry_miss_at": 0.0,
        "last_plan_feedback": None,
        "last_plan_feedback_at": 0.0,
        "last_plan_feedback_req_at": 0.0,
        "last_plan_feedback_log": "",
        "last_wifi": None,
        "last_battery_cells": None,
        "last_battery_cells_at": 0.0,
        "quiet_until": 0.0,
        "last_keepalive": 0.0,
        "keepalive_soon": False,
        "drive_setup_sent": False,
    }
    client = YarboCloudControlClient(email=email, password=password, sn=serial)
    state["motion"] = DriveMotion(client, state)
    if hasattr(client, "feedback_listener"):
        client.feedback_listener = lambda data: trace_robot_reply(state, data)

    async def _on_client(reader: asyncio.StreamReader, writer: asyncio.StreamWriter) -> None:
        await handle_client(reader, writer, client, lock, state)

    try:
        server = await asyncio.start_server(_on_client, "127.0.0.1", agent_port)
    except OSError as e:
        log(f"Could not bind 127.0.0.1:{agent_port}: {e}")
        return 1

    sockets = ", ".join(str(s.getsockname()) for s in (server.sockets or []))
    log(f"Agent listening on {sockets} (cloud MQTT SN={serial} email={email})")

    asyncio.create_task(connect_mqtt(client))
    asyncio.create_task(plan_feedback_loop(client, state))
    asyncio.create_task(controller_keepalive_loop(client, lock, state))
    asyncio.create_task(vestaboard_tick_loop())

    async with server:
        await server.serve_forever()

    return 0


def main() -> None:
    try:
        raise SystemExit(asyncio.run(amain()))
    except KeyboardInterrupt:
        raise SystemExit(0)


if __name__ == "__main__":
    main()

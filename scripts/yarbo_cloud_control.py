#!/usr/bin/env python3
"""Async Yarbo control client over official cloud MQTT (app account).

Mirrors the subset of ``yarbo.local.YarboLocalClient`` that ``mqtt_agent.py``
uses, but talks to Yarbo's cloud brokers (legacy / new EMQX) after login —
local LAN :1883 is not used.
"""

from __future__ import annotations

import asyncio
import json
import logging
import threading
import time
from pathlib import Path
from types import SimpleNamespace
from typing import Any

_LOGGER = logging.getLogger("yarbo.cloud_control")

ROOT = Path(__file__).resolve().parents[1]
DEFAULT_TYPE_ID = "yarbo_Y"


class YarboCloudControlClient:
    """Persistent cloud MQTT session for one robot serial."""

    def __init__(
        self,
        email: str,
        password: str,
        sn: str,
        type_id: str = DEFAULT_TYPE_ID,
    ) -> None:
        self.email = email.strip()
        self.password = password
        self.sn = sn.strip()
        self.type_id = (type_id or DEFAULT_TYPE_ID).strip() or DEFAULT_TYPE_ID
        self._sdk: Any = None
        self._connected = False
        self._controller_acquired = False
        self._last_raw: dict[str, Any] | None = None
        self._last_raw_at = 0.0
        self._last_plan_feedback: dict[str, Any] | None = None
        self._last_plan_feedback_at = 0.0
        self._plan_feedback_event = threading.Event()
        self._last_cmd_feedback: dict[str, Any] | None = None
        self._last_cmd_feedback_topic = ""
        self._last_cmd_feedback_at = 0.0
        self._cmd_feedback_event = threading.Event()
        self._lock = asyncio.Lock()
        self.feedback_listener: Any = None

    @property
    def is_connected(self) -> bool:
        return self._connected

    @property
    def controller_acquired(self) -> bool:
        return self._controller_acquired

    async def connect(self) -> None:
        async with self._lock:
            await asyncio.to_thread(self._connect_sync)

    def _connect_sync(self) -> None:
        from yarbo_robot_sdk import YarboClient

        if not self.email or not self.password:
            raise RuntimeError("Cloud email and password are required in Settings → Yarbo")
        if not self.sn:
            raise RuntimeError("Serial number is required in Settings → Yarbo")

        client = YarboClient()
        client.login(self.email, self.password)
        devices = client.get_devices() or []
        matched = None
        for device in devices:
            sn = _device_serial(device)
            if sn and sn.lower() == self.sn.lower():
                matched = device
                break
        if matched is None:
            raise RuntimeError(
                f"Robot serial {self.sn} not found on this Yarbo account. "
                "Check Settings → Yarbo email and serial."
            )
        type_id = str(getattr(matched, "type_id", None) or self.type_id or DEFAULT_TYPE_ID)
        self.type_id = type_id
        self.sn = _device_serial(matched) or self.sn

        # Establish broker routing + DeviceMSG subscription.
        client.mqtt_connect()
        self._wait_for_broker(client)
        client.subscribe_device_message(self.sn, self.type_id, self._on_device_message)
        try:
            # Must keep a real callback — plan progress arrives on data_feedback
            # for get_plan_feedback (there is no local telemetry_stream on cloud).
            client.subscribe_data_feedback(self.sn, self.type_id, self._on_data_feedback)
        except Exception as exc:  # noqa: BLE001
            _LOGGER.warning("subscribe_data_feedback failed: %s", exc)
        try:
            self._subscribe_plan_feedback_topic(client)
        except Exception as exc:  # noqa: BLE001
            _LOGGER.warning("subscribe plan_feedback topic failed: %s", exc)

        self._sdk = client
        self._connected = True
        _LOGGER.info("Cloud MQTT ready for SN=%s type_id=%s", self.sn, self.type_id)

    def _wait_for_broker(self, client: Any, timeout: float = 10.0) -> None:
        """Let the broker connection finish before subscribing.

        Each SDK subscribe reconnects while the broker has not answered yet,
        and the SDK's connect handler walks the topic list while a subscribe
        adds to it. That crashed the SDK's network thread, and no robot
        message (status or acknowledgement) arrived until the agent restarted.
        """
        try:
            mqtt = client._ensure_mqtt_for(self.sn)
        except Exception as exc:  # noqa: BLE001
            _LOGGER.warning("broker route lookup failed: %s", exc)
            return
        deadline = time.time() + timeout
        while not getattr(mqtt, "is_connected", False) and time.time() < deadline:
            time.sleep(0.05)
        time.sleep(0.2)

    def _on_device_message(self, _topic: str, data: Any) -> None:
        if isinstance(data, dict) and data:
            self._last_raw = data
            self._last_raw_at = time.time()

    def _on_data_feedback(self, _topic: str, data: Any) -> None:
        if not isinstance(data, dict) or not data:
            return
        listener = self.feedback_listener
        if callable(listener):
            try:
                listener(data)
            except Exception:  # noqa: BLE001
                pass
        response_topic = str(data.get("topic") or "")
        payload = data.get("data") if isinstance(data.get("data"), (dict, str)) else data
        if response_topic in ("get_plan_feedback", "plan_feedback") or _looks_like_plan_feedback(payload):
            fb = _unwrap_plan_feedback(payload if isinstance(payload, dict) else data)
            if fb:
                self._store_plan_feedback(fb)
        if response_topic == "get_device_msg" and isinstance(payload, dict) and payload:
            # A status asked for without waiting (live view) is only kept here.
            snapshot = _unwrap_device_msg(payload)
            if any(k in snapshot for k in ("StateMSG", "BatteryMSG", "CombinedOdom", "RTKMSG")):
                self._last_raw = snapshot
                self._last_raw_at = time.time()
        if response_topic:
            self._last_cmd_feedback = data
            self._last_cmd_feedback_topic = response_topic
            self._last_cmd_feedback_at = time.time()
            self._cmd_feedback_event.set()

    def _subscribe_plan_feedback_topic(self, client: Any) -> None:
        """Legacy device push topic (still published by some firmware over cloud)."""
        from yarbo_robot_sdk.codec import decode_mqtt_payload

        mqtt = client._ensure_mqtt_for(self.sn)
        topic = f"snowbot/{self.sn}/device/plan_feedback"

        def _wrapper(_topic_str: str, payload: bytes) -> None:
            try:
                data = decode_mqtt_payload(payload)
            except Exception:  # noqa: BLE001
                try:
                    data = json.loads(payload.decode(errors="replace"))
                except Exception:  # noqa: BLE001
                    return
            fb = _unwrap_plan_feedback(data)
            if fb:
                self._store_plan_feedback(fb)

        mqtt.subscribe(topic, _wrapper)

    def _store_plan_feedback(self, feedback: dict[str, Any]) -> None:
        self._last_plan_feedback = feedback
        self._last_plan_feedback_at = time.time()
        self._plan_feedback_event.set()

    def take_cached_plan_feedback(self) -> dict[str, Any] | None:
        """Return last plan_feedback without clearing (agent attaches a copy)."""
        fb = self._last_plan_feedback
        return dict(fb) if isinstance(fb, dict) and fb else None

    async def read_all_plan(self, timeout: float = 20.0) -> dict[str, Any]:
        """Ask for saved plans on this session and return the data_feedback envelope."""
        return await asyncio.to_thread(self._read_all_plan_sync, timeout)

    def _read_all_plan_sync(self, timeout: float) -> dict[str, Any]:
        # Raw publish: the SDK read_all_plan helper would replace this session's
        # data_feedback callback, and a second cloud login races this agent.
        self._cmd_feedback_event.clear()
        started = time.time()
        self._publish_raw(self._require_sdk(), "read_all_plan", {})
        deadline = time.time() + max(1.0, timeout)
        while time.time() < deadline:
            if (
                self._last_cmd_feedback_at >= started
                and self._last_cmd_feedback_topic == "read_all_plan"
                and isinstance(self._last_cmd_feedback, dict)
            ):
                return dict(self._last_cmd_feedback)
            remaining = deadline - time.time()
            if remaining <= 0:
                break
            self._cmd_feedback_event.wait(timeout=min(0.4, remaining))
            self._cmd_feedback_event.clear()
        raise TimeoutError(f"No data_feedback response for 'read_all_plan' within {timeout:.1f}s")

    async def fetch_plan_feedback(self, timeout: float = 4.0) -> dict[str, Any] | None:
        """Ask for plan progress and wait for data_feedback / plan_feedback."""
        try:
            return await asyncio.to_thread(self._fetch_plan_feedback_sync, timeout)
        except Exception as exc:  # noqa: BLE001
            _LOGGER.debug("fetch_plan_feedback failed: %s", exc)
            return self.take_cached_plan_feedback()

    def _fetch_plan_feedback_sync(self, timeout: float) -> dict[str, Any] | None:
        self._plan_feedback_event.clear()
        before = self._last_plan_feedback_at
        # get_plan_feedback is not in the SDK control_topics registry — raw publish.
        self._publish_sync("get_plan_feedback", {})
        deadline = time.time() + max(0.5, timeout)
        while time.time() < deadline:
            if self._last_plan_feedback_at > before and isinstance(self._last_plan_feedback, dict):
                return dict(self._last_plan_feedback)
            remaining = deadline - time.time()
            if remaining <= 0:
                break
            self._plan_feedback_event.wait(timeout=min(0.5, remaining))
            self._plan_feedback_event.clear()
        return self.take_cached_plan_feedback()

    async def disconnect(self) -> None:
        async with self._lock:
            await asyncio.to_thread(self._disconnect_sync)

    def _disconnect_sync(self) -> None:
        self._connected = False
        self._controller_acquired = False
        sdk = self._sdk
        self._sdk = None
        if sdk is None:
            return
        close = getattr(sdk, "close", None)
        if callable(close):
            try:
                close()
            except Exception:  # noqa: BLE001
                pass

    async def start_polling(
        self,
        interval_seconds: float = 15.0,
        acquire_controller: bool = False,
    ) -> None:
        # DeviceMSG is already subscribed; optional snapshot warm-up.
        _ = interval_seconds
        _ = acquire_controller
        try:
            await self.get_status(timeout=8.0, acquire_controller=False)
        except Exception as exc:  # noqa: BLE001
            _LOGGER.warning("Initial cloud telemetry snapshot failed: %s", exc)

    async def publish_command(
        self,
        cmd: str,
        payload: dict[str, Any] | None = None,
        *,
        wait: bool = True,
    ) -> None:
        body = payload if isinstance(payload, dict) else {}
        await asyncio.to_thread(self._publish_sync, str(cmd), body, wait)

    def _publish_sync(self, cmd: str, payload: dict[str, Any], wait: bool = True) -> None:
        sdk = self._require_sdk()
        # A direction must not wait for data_feedback. While the cameras are
        # publishing, that acknowledgement does not come back, and the press
        # sits on the session until the page gives up.
        if not wait or cmd in {"cmd_vel", "set_working_state", "emergency_unlock", "wireless_charging_cmd"}:
            self._publish_raw(sdk, cmd, payload)
            return
        # Prefer the SDK registry when the topic is known (handles compression).
        try:
            sdk.mqtt_publish_command(self.sn, self.type_id, cmd, payload)
            if cmd == "get_controller":
                self._controller_acquired = True
            return
        except Exception as reg_err:  # noqa: BLE001
            # Drive / get_controller / community light payloads are not always registered.
            _LOGGER.debug("registry publish %s failed (%s); raw topic", cmd, reg_err)

        self._publish_raw(sdk, cmd, payload)

    def _publish_raw(self, sdk: Any, cmd: str, payload: dict[str, Any]) -> None:
        from yarbo_robot_sdk.codec import encode_mqtt_payload

        mqtt = sdk._ensure_mqtt_for(self.sn)
        topic = f"snowbot/{self.sn}/app/{cmd}"
        mqtt.publish(topic, encode_mqtt_payload(payload if payload else {}))
        if cmd == "get_controller":
            self._controller_acquired = True

    def drive_broker(self) -> Any:
        """The broker connection that carries this robot's status.

        The SDK's own lookup can ask the cloud for the robot's route and
        rebuild the connection, which held a direction back for longer
        than the press lasted. The connection already subscribed to this
        robot is the routed one.
        """
        sdk = self._require_sdk()
        for mqtt in (getattr(sdk, "_new_mqtt", None), getattr(sdk, "_legacy_mqtt", None)):
            topics = getattr(mqtt, "_callbacks", None) if mqtt is not None else None
            if isinstance(topics, dict) and any(self.sn in str(topic) for topic in topics):
                return mqtt
        return sdk._ensure_mqtt_for(self.sn)

    def publish_on(self, mqtt: Any, cmd: str, payload: dict[str, Any]) -> None:
        """Publish without waiting, in the same compressed form as Dock."""
        from yarbo_robot_sdk.codec import encode_mqtt_payload

        if not getattr(mqtt, "is_connected", True):
            raise RuntimeError(f"{cmd} not sent: the cloud broker is reconnecting")
        mqtt.publish(f"snowbot/{self.sn}/app/{cmd}", encode_mqtt_payload(payload if payload else {}))

    def pushed_snapshot(self) -> tuple[dict[str, Any] | None, float]:
        """The robot's latest DeviceMSG push and when it arrived."""
        raw = self._last_raw
        return (raw if isinstance(raw, dict) else None), float(self._last_raw_at or 0.0)

    async def publish_and_wait(
        self,
        cmd: str,
        payload: dict[str, Any] | None = None,
        timeout: float = 6.0,
    ) -> Any:
        """Publish and wait for the data_feedback ack. state 0 is success."""
        return await asyncio.to_thread(self._publish_wait_sync, str(cmd), payload or {}, timeout)

    def _publish_wait_sync(self, cmd: str, payload: dict[str, Any], timeout: float) -> dict[str, Any]:
        """Publish, then wait for data_feedback.

        smart_vision_control is not in the SDK registry for yarbo_Y.
        request_with_feedback raises "No control topic" and never sends
        the command. The raw snowbot/{sn}/app/{cmd} publish is the path
        the phone app and the working camera bridge use. A missing ack
        does not mean the publish failed.
        """
        self._cmd_feedback_event.clear()
        started = time.time()
        self._publish_sync(cmd, payload)
        deadline = time.time() + max(0.5, timeout)
        while time.time() < deadline:
            if (
                self._last_cmd_feedback_at >= started
                and self._last_cmd_feedback_topic == cmd
                and isinstance(self._last_cmd_feedback, dict)
            ):
                state = feedback_state(self._last_cmd_feedback)
                if state not in (None, 0):
                    raise RuntimeError(f"The robot refused {cmd} (state {state})")
                return {"acked": True, "state": 0 if state is None else state}
            remaining = deadline - time.time()
            if remaining <= 0:
                break
            self._cmd_feedback_event.wait(timeout=min(0.4, remaining))
            self._cmd_feedback_event.clear()
        return {"acked": False}

    async def get_controller(self, timeout: float | None = None) -> Any:
        _ = timeout
        await self.publish_command("get_controller", {})
        self._controller_acquired = True
        return SimpleNamespace(ok=True)

    async def get_status(
        self,
        timeout: float = 4.0,
        acquire_controller: bool = False,
    ) -> Any:
        if acquire_controller and not self._controller_acquired:
            await self.get_controller()

        # Prefer a fresh push; otherwise request a full snapshot.
        age = time.time() - self._last_raw_at
        if isinstance(self._last_raw, dict) and age <= max(1.0, timeout):
            return SimpleNamespace(raw=self._last_raw)

        try:
            raw = await asyncio.to_thread(self._get_device_msg_sync, timeout)
        except TimeoutError as exc:
            # SDK raises on missed data_feedback; keep last DeviceMSG push if any.
            _LOGGER.debug("get_device_msg timed out: %s", exc)
            if isinstance(self._last_raw, dict) and self._last_raw:
                return SimpleNamespace(raw=self._last_raw, stale=True)
            raise
        if isinstance(raw, dict) and raw:
            # request_with_feedback sometimes wraps under data / DeviceMSG
            unwrapped = _unwrap_device_msg(raw)
            self._last_raw = unwrapped
            self._last_raw_at = time.time()
            return SimpleNamespace(raw=unwrapped)
        if isinstance(self._last_raw, dict):
            return SimpleNamespace(raw=self._last_raw, stale=True)
        return SimpleNamespace(raw=None)

    def _get_device_msg_sync(self, timeout: float) -> Any:
        sdk = self._require_sdk()
        return sdk.get_device_msg(self.sn, self.type_id, timeout=timeout)

    async def get_connected_wifi(self, timeout: float = 1.5) -> Any:
        try:
            data = await asyncio.to_thread(self._wifi_sync, timeout)
            return data
        except Exception:  # noqa: BLE001
            return None

    def _wifi_sync(self, timeout: float) -> Any:
        sdk = self._require_sdk()
        return sdk.get_connect_wifi_name(self.sn, self.type_id, timeout=timeout)

    async def set_sound_param(self, volume: int, switch: int) -> None:
        await self.publish_command(
            "set_sound_param",
            {"volume": int(volume), "switch": int(switch)},
        )

    async def set_sound(self, volume: int, switch: int) -> None:
        await self.set_sound_param(volume, switch)

    async def buzzer(self, state: int = 1) -> None:
        await self.publish_command("buzzer", {"state": int(state)})

    async def play_song(self, song_id: Any) -> None:
        await self.publish_command("song_cmd", {"song_name": str(song_id)})

    def _require_sdk(self) -> Any:
        if self._sdk is None or not self._connected:
            raise RuntimeError("Cloud MQTT is not connected")
        return self._sdk


def feedback_state(data: dict[str, Any]) -> int | None:
    """Read state from a data_feedback envelope or its inner data object."""
    sources: list[Any] = [data]
    inner = data.get("data")
    if isinstance(inner, dict):
        sources.append(inner)
    for source in sources:
        if not isinstance(source, dict) or "state" not in source:
            continue
        try:
            return int(source["state"])
        except (TypeError, ValueError):
            return None
    return None


def _looks_like_plan_feedback(payload: Any) -> bool:
    if not isinstance(payload, dict) or not payload:
        return False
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


def _unwrap_plan_feedback(payload: Any) -> dict[str, Any] | None:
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
    return payload if _looks_like_plan_feedback(payload) else None


def _device_serial(device: Any) -> str:
    for attr in ("sn", "serial", "serial_number"):
        value = getattr(device, attr, None)
        if value:
            return str(value).strip()
    if isinstance(device, dict):
        for key in ("sn", "serial", "serial_number"):
            if device.get(key):
                return str(device[key]).strip()
    return ""


def _unwrap_device_msg(raw: dict[str, Any]) -> dict[str, Any]:
    if any(k in raw for k in ("StateMSG", "BatteryMSG", "CombinedOdom", "RTKMSG")):
        return raw
    data = raw.get("data")
    if isinstance(data, dict):
        if any(k in data for k in ("StateMSG", "BatteryMSG", "CombinedOdom", "RTKMSG")):
            return data
        nested = data.get("DeviceMSG") or data.get("device_msg")
        if isinstance(nested, dict):
            return nested
    nested = raw.get("DeviceMSG") or raw.get("device_msg")
    if isinstance(nested, dict):
        return nested
    return raw


def load_cloud_config(root: Path | None = None) -> dict[str, Any]:
    base = root or ROOT
    path = base / "data" / "cloud-config.json"
    if not path.is_file():
        return {}
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError):
        return {}
    return data if isinstance(data, dict) else {}


def load_panel_config(root: Path | None = None) -> dict[str, Any]:
    """Read serial (and optional leftover broker fields) from config.php via a tiny PHP eval."""
    base = root or ROOT
    config_php = base / "config.php"
    if not config_php.is_file():
        return {}
    # Prefer a sibling helper the agent already uses when available.
    try:
        import re

        text = config_php.read_text(encoding="utf-8", errors="replace")
        out: dict[str, Any] = {}
        for key in ("broker_host", "broker_port", "serial"):
            m = re.search(rf"['\"]{key}['\"]\s*=>\s*'([^']*)'", text)
            if not m:
                m = re.search(rf'["\']{key}["\']\s*=>\s*"([^"]*)"', text)
            if m:
                out[key] = m.group(1)
            else:
                m = re.search(rf"['\"]{key}['\"]\s*=>\s*(\d+)", text)
                if m:
                    out[key] = int(m.group(1))
        return out
    except OSError:
        return {}

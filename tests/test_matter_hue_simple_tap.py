#!/usr/bin/env python3
"""Hue On/Off: quiet retry on CHIP timeout; healthy Bridge only pokes after misses."""

from __future__ import annotations

import importlib.util
import sys
import threading
import time
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "scripts"))

spec = importlib.util.spec_from_file_location("matter_agent", ROOT / "scripts" / "matter_agent.py")
assert spec and spec.loader
agent = importlib.util.module_from_spec(spec)
spec.loader.exec_module(agent)


def main() -> None:
    assert agent.AGENT_VERSION == 199, agent.AGENT_VERSION
    src = (ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
    assert "recover_after_hue_tap_timeout" in src
    assert "clear_hue_child_chip_timeouts" in src
    assert "Hue session poke only" in src
    assert "Hue quiet retry" in src
    assert "Hue timeout alt" in src
    assert "Hue On/Off prefer alt endpoint" not in src

    calls: list[dict] = []
    poke = {"n": 0}
    ready = {"n": 0}

    def fake_rpc(command, args=None, timeout=20.0, channel="cmd", listen=True, retries=2, deadline=None, **_kw):
        calls.append({"command": command, "timeout": float(timeout), "deadline": deadline, **_kw})
        time.sleep(0.01)
        return {"ok": False, "error": "Matter server timed out"}

    agent.matter_rpc = fake_rpc  # type: ignore
    agent.is_hue_bridge_node = lambda nid: nid == 13  # type: ignore
    agent.hue_bridge_replacement_fast = lambda nid: None  # type: ignore
    agent.rematch_one_hue_device = lambda *a, **k: None  # type: ignore
    agent.lighting_alt_endpoint = lambda *a, **k: None  # type: ignore
    agent.live_kind = lambda *a, **k: "light"  # type: ignore
    agent.patch_live_device = lambda *a, **k: None  # type: ignore
    agent.hue_bridge_summary = lambda: {"present": True, "available": True}  # type: ignore
    agent._listening = True
    agent._command_slots = threading.BoundedSemaphore(4)
    agent._hue_child_timeout_events = []

    def fake_poke(*_a, **_k):
        poke["n"] += 1

    def fake_ready(*_a, **_k):
        ready["n"] += 1
        return True

    agent.start_background_hue_session_poke = fake_poke  # type: ignore
    agent.start_background_hue_bridge_ready = fake_ready  # type: ignore
    agent.hue_bridge_ready_in_flight = lambda: False  # type: ignore
    resets = {"n": 0}
    real_reset = agent.reset_ws

    def spy_reset(channel=None):
        resets["n"] += 1
        return real_reset(channel)

    agent.reset_ws = spy_reset  # type: ignore

    r1 = agent.dispatch({"op": "command", "id": "13:136", "action": "on", "kind": "light"})
    # Healthy Bridge + CHIP timeout → assume On applied (panel keeps the tile).
    assert r1.get("ok") and r1.get("assumed"), r1
    assert r1.get("on") is True, r1
    dc = [c for c in calls if c["command"] == "device_command"]
    assert len(dc) >= 2, calls
    assert all(c.get("reset_on_timeout") is False for c in dc), dc
    assert poke["n"] == 1, poke
    assert ready["n"] == 0, ready
    assert resets["n"] == 0, resets

    # Second timeout on a healthy Bridge still only pokes — no reconnecting lockout.
    calls.clear()
    r2 = agent.dispatch({"op": "command", "id": "13:49", "action": "on", "kind": "light"})
    assert r2.get("ok") and r2.get("assumed"), r2
    assert poke["n"] == 2, poke
    assert ready["n"] == 0, ready

    # Quiet retry succeeds — no poke.
    calls.clear()
    poke["n"] = 0
    seq = {"n": 0}

    def flaky_rpc(command, args=None, timeout=20.0, channel="cmd", listen=True, retries=2, deadline=None, **_kw):
        calls.append({"command": command, "reset_on_timeout": _kw.get("reset_on_timeout")})
        if command != "device_command":
            return {"ok": True, "result": None}
        seq["n"] += 1
        if seq["n"] == 1:
            return {"ok": False, "error": "Matter server timed out"}
        return {"ok": True, "result": None}

    agent.matter_rpc = flaky_rpc  # type: ignore
    ok = agent.dispatch({"op": "command", "id": "13:136", "action": "on", "kind": "light"})
    assert ok.get("ok"), ok
    assert poke["n"] == 0, poke
    assert sum(1 for c in calls if c["command"] == "device_command") == 2, calls

    # Bridge down → ready.
    agent.matter_rpc = fake_rpc  # type: ignore
    agent._listening = False
    agent.dispatch({"op": "command", "id": "13:150", "action": "off", "kind": "light"})
    assert ready["n"] == 1, ready

    # Success clears the streak.
    agent._listening = True
    agent._hue_child_timeout_events = [time.time(), time.time()]
    agent.matter_rpc = lambda *a, **k: {"ok": True, "result": None}  # type: ignore
    ok = agent.dispatch({"op": "command", "id": "13:96", "action": "on", "kind": "light"})
    assert ok.get("ok"), ok
    assert agent._hue_child_timeout_events == []

    print("ok: Hue quiet retry + soft ready escalate")


if __name__ == "__main__":
    main()

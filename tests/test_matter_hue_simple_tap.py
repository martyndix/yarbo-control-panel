#!/usr/bin/env python3
"""Hue On/Off tap matches Dec 1 shape: one CHIP try, escalate recovery off CMD."""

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
    assert agent.AGENT_VERSION == 179, agent.AGENT_VERSION
    src = (ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
    assert "recover_after_hue_tap_timeout" in src
    assert "HUE_CHILD_TIMEOUT_ESCALATE_N" in src
    # Prefer-alt / Level stacks must not sit on the Hue On/Off request path.
    assert "Hue On/Off prefer alt endpoint" not in src
    assert "Hue On/Off retry alt" not in src
    assert "Hue LevelWithOnOff retry" not in src

    calls: list[dict] = []
    poke = {"n": 0}
    ready = {"n": 0, "reasons": []}

    def fake_rpc(command, args=None, timeout=20.0, channel="cmd", listen=True, retries=2, deadline=None):
        calls.append({"command": command, "timeout": float(timeout), "deadline": deadline})
        time.sleep(0.05)
        return {"ok": False, "error": "Matter server timed out"}

    agent.matter_rpc = fake_rpc  # type: ignore
    agent.is_hue_bridge_node = lambda nid: nid == 13  # type: ignore
    agent.hue_bridge_replacement_fast = lambda nid: None  # type: ignore
    agent.rematch_one_hue_device = lambda *a, **k: None  # type: ignore
    agent.live_kind = lambda *a, **k: "light"  # type: ignore
    agent.patch_live_device = lambda *a, **k: None  # type: ignore
    agent.hue_bridge_summary = lambda: {"present": True, "available": True}  # type: ignore
    agent._listening = True
    agent._command_slots = threading.BoundedSemaphore(4)
    agent._hue_child_timeout_events = []
    def fake_poke(*_a, **_k):
        poke["n"] += 1

    def fake_ready(*_a, **k):
        ready["n"] += 1
        ready["reasons"].append(str(k.get("reason") or ""))
        return True

    agent.start_background_hue_session_poke = fake_poke  # type: ignore
    agent.start_background_hue_bridge_ready = fake_ready  # type: ignore
    agent.hue_bridge_ready_in_flight = lambda: False  # type: ignore

    started = time.time()
    r1 = agent.dispatch({"op": "command", "id": "13:150", "action": "on", "kind": "light"})
    assert not r1.get("ok"), r1
    assert "13:150" in str(r1.get("error") or ""), r1
    assert f"[matter v{agent.AGENT_VERSION}]" in str(r1.get("error") or ""), r1
    assert poke["n"] == 1, poke
    assert ready["n"] == 0, ready
    # Exactly one CHIP device_command — no alt/level stack.
    assert len([c for c in calls if c["command"] == "device_command"]) == 1, calls
    assert time.time() - started < 2.0

    # Second timeout within the window escalates to full Hue ready.
    calls.clear()
    r2 = agent.dispatch({"op": "command", "id": "13:49", "action": "on", "kind": "light"})
    assert not r2.get("ok"), r2
    assert "13:49" in str(r2.get("error") or ""), r2
    assert ready["n"] == 1, ready
    assert poke["n"] == 1, poke
    assert len([c for c in calls if c["command"] == "device_command"]) == 1, calls

    print("ok: Hue simple tap + escalate ready")


if __name__ == "__main__":
    main()

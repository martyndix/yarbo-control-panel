#!/usr/bin/env python3
"""Hue tap retries must share one wall clock so PHP never sees an empty 12s body."""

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
    assert agent.AGENT_VERSION == 177, agent.AGENT_VERSION
    src = (ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
    assert "hue_cmd_deadline" in src
    assert "deadline=hue_cmd_deadline" in src
    assert "bright_deadline" in src

    deadlines: list[float | None] = []
    sleeps = {"n": 0}

    def fake_rpc(command, args=None, timeout=20.0, channel="cmd", listen=True, retries=2, deadline=None):
        deadlines.append(deadline)
        # Simulate a slow CHIP that would stack past 12s if each call had its own 9s.
        sleeps["n"] += 1
        time.sleep(3.2)
        return {"ok": False, "error": "Matter server timed out"}

    agent.matter_rpc = fake_rpc  # type: ignore
    agent.is_hue_bridge_node = lambda nid: nid == 13  # type: ignore
    agent.hue_bridge_replacement_fast = lambda nid: None  # type: ignore
    agent.rematch_one_hue_device = lambda *a, **k: None  # type: ignore
    agent.lighting_alt_endpoint = lambda *a, **k: 151  # type: ignore
    agent.remap_device_endpoint = lambda did, ep: f"13:{ep}"  # type: ignore
    agent.live_kind = lambda *a, **k: "light"  # type: ignore
    agent.patch_live_device = lambda *a, **k: None  # type: ignore
    agent.start_background_hue_session_poke = lambda *a, **k: None  # type: ignore
    agent.start_background_hue_bridge_ready = lambda *a, **k: None  # type: ignore
    agent.hue_bridge_summary = lambda: {"present": True, "available": True}  # type: ignore
    agent._listening = True
    agent._command_slots = threading.BoundedSemaphore(4)
    agent._live_devices = [
        {
            "id": "13:149",
            "node_id": 13,
            "endpoint": 149,
            "name": "Unit",
            "kind": "light",
            "has_on_off": True,
        }
    ]

    started = time.time()
    result = agent.dispatch({"op": "command", "id": "13:149", "action": "on", "kind": "light"})
    elapsed = time.time() - started

    assert not result.get("ok"), result
    err = str(result.get("error") or "")
    assert "Matter server timed out" in err or "busy" in err.lower(), result
    assert f"[matter v{agent.AGENT_VERSION}]" in err, result
    # Must answer under PHP's 12s — shared 9s wall, not 3×9s.
    assert elapsed < 10.5, elapsed
    assert len(deadlines) >= 2, deadlines
    shared = [d for d in deadlines if d is not None]
    assert shared, deadlines
    assert max(shared) - min(shared) < 0.05, shared
    assert sleeps["n"] >= 2, sleeps

    # Nested device_command without shared deadline still defaults to its own clock,
    # but passing the same deadline keeps remain shrinking.
    deadlines.clear()
    shared_deadline = time.time() + 2.0

    def fake_rpc_fast(command, args=None, timeout=20.0, channel="cmd", listen=True, retries=2, deadline=None):
        deadlines.append(deadline)
        return {"ok": False, "error": "Matter server timed out"}

    agent.matter_rpc = fake_rpc_fast  # type: ignore
    r1 = agent.device_command(13, 149, agent.ON_OFF, "On", {}, deadline=shared_deadline)
    r2 = agent.device_command(
        13, 151, agent.ON_OFF, "On", {}, timeout=3.0, deadline=shared_deadline
    )
    assert not r1.get("ok") and not r2.get("ok")
    assert deadlines[0] == shared_deadline
    assert deadlines[1] == shared_deadline

    print("ok: Hue shared CMD deadline")


if __name__ == "__main__":
    main()

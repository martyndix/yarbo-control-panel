#!/usr/bin/env python3
"""Rapid Hue taps must serialize on one Bridge — not stack CHIP timeouts."""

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
    assert agent.AGENT_VERSION == 186, agent.AGENT_VERSION
    assert hasattr(agent, "hue_bridge_cmd_gate")
    assert agent.HUE_CMD_PHP_BUDGET_S >= 10.0

    active = {"n": 0}
    peak = {"n": 0}
    lock = threading.Lock()
    calls: list[tuple[int, int]] = []

    def fake_rpc(command, args=None, timeout=20.0, channel="cmd", listen=True, retries=2, deadline=None):
        if command != "device_command":
            return {"ok": True, "result": None}
        with lock:
            active["n"] += 1
            peak["n"] = max(peak["n"], active["n"])
            calls.append((int(args["node_id"]), int(args["endpoint_id"])))
        time.sleep(0.15)
        with lock:
            active["n"] -= 1
        return {"ok": True}

    agent.matter_rpc = fake_rpc  # type: ignore
    agent.is_hue_bridge_node = lambda nid: nid == 13  # type: ignore
    agent.hue_bridge_replacement_fast = lambda nid: None  # type: ignore
    agent._command_slots = threading.BoundedSemaphore(4)
    # Fresh gates for this process.
    agent._hue_bridge_cmd_gates.clear()

    results: list[dict] = []
    errors: list[BaseException] = []

    def tap(ep: int) -> None:
        try:
            results.append(agent.device_command(13, ep, agent.ON_OFF, "Off", {}))
        except BaseException as exc:  # noqa: BLE001
            errors.append(exc)

    threads = [threading.Thread(target=tap, args=(ep,), daemon=True) for ep in (152, 47, 150, 96)]
    started = time.time()
    for t in threads:
        t.start()
    for t in threads:
        t.join(timeout=8.0)
    elapsed = time.time() - started

    assert not errors, errors
    assert len(results) == 4, results
    assert all(r.get("ok") for r in results), results
    assert peak["n"] == 1, peak
    assert len(calls) == 4, calls
    assert elapsed >= 0.5, elapsed  # roughly 4 * 0.15 serial
    assert elapsed < 4.0, elapsed

    src = (ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
    assert "def hue_bridge_cmd_gate" in src
    assert "HUE_CMD_PHP_BUDGET_S" in src
    js = (ROOT / "public" / "assets" / "app.js").read_text(encoding="utf-8")
    assert "enqueueHomeMatterCommand" in js
    assert "homeMatterCommandChain" in js
    print("ok: Hue Bridge taps serialize one CHIP at a time")


if __name__ == "__main__":
    main()

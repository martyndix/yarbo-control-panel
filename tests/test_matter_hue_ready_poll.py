#!/usr/bin/env python3
"""Hue ready must interview on POLL and not busy-out taps on CMD."""

from __future__ import annotations

import importlib.util
import sys
import threading
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "scripts"))

spec = importlib.util.spec_from_file_location("matter_agent", ROOT / "scripts" / "matter_agent.py")
assert spec and spec.loader
agent = importlib.util.module_from_spec(spec)
spec.loader.exec_module(agent)


def main() -> None:
    assert agent.AGENT_VERSION == 188, agent.AGENT_VERSION
    src = (ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
    assert "never hold CMD for 90s" in src.lower() or "never hold CMD for 90s" in src
    assert "channel=POLL_CHANNEL)" in src or "channel=POLL_CHANNEL," in src
    # Ready worker interviews must not use CMD.
    ready_src = src.split("def start_background_hue_bridge_ready", 1)[1].split(
        "def hue_bridge_ready_in_flight", 1
    )[0]
    assert "channel=CMD_CHANNEL" not in ready_src, ready_src[:500]
    assert "channel=POLL_CHANNEL" in ready_src
    assert "timeout=45.0" in ready_src

    agent.is_hue_bridge_node = lambda nid: nid == 13  # type: ignore
    agent.hue_bridge_replacement_fast = lambda nid: None  # type: ignore
    agent.hue_bridge_ready_in_flight = lambda: True  # type: ignore
    agent.unavailable_recover_in_flight = lambda: False  # type: ignore
    agent._command_slots = threading.BoundedSemaphore(4)
    called = {"n": 0}

    def boom(*_a, **_k):
        called["n"] += 1
        raise AssertionError("device_command must not run while Hue ready is in flight")

    agent.device_command = boom  # type: ignore
    agent.rematch_one_hue_device = lambda *a, **k: None  # type: ignore

    result = agent.dispatch({"op": "command", "id": "13:150", "action": "on", "kind": "light"})
    assert not result.get("ok"), result
    err = str(result.get("error") or "")
    assert "reconnecting" in err.lower(), result
    assert f"[matter v{agent.AGENT_VERSION}]" in err, result
    assert called["n"] == 0, called

    print("ok: Hue ready on POLL; taps skip while reconnecting")


if __name__ == "__main__":
    main()

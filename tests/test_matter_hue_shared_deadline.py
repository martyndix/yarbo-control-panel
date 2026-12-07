#!/usr/bin/env python3
"""Hue device_command accepts a shared deadline so callers cannot stack fresh 9s clocks."""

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
    assert agent.AGENT_VERSION == 180, agent.AGENT_VERSION
    src = (ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
    assert "deadline=hue_cmd_deadline" in src or "deadline=bright_deadline" in src
    assert "hue_cmd_deadline" in src

    deadlines: list[float | None] = []

    def fake_rpc(command, args=None, timeout=20.0, channel="cmd", listen=True, retries=2, deadline=None):
        deadlines.append(deadline)
        return {"ok": False, "error": "Matter server timed out"}

    agent.matter_rpc = fake_rpc  # type: ignore
    agent.is_hue_bridge_node = lambda nid: nid == 13  # type: ignore
    agent.hue_bridge_replacement_fast = lambda nid: None  # type: ignore
    agent.start_background_recover = lambda: None  # type: ignore
    agent._command_slots = threading.BoundedSemaphore(4)

    shared = time.time() + 9.0
    r1 = agent.device_command(13, 150, agent.ON_OFF, "On", {}, deadline=shared)
    r2 = agent.device_command(
        13, 49, agent.ON_OFF, "On", {}, timeout=3.0, deadline=shared
    )
    assert not r1.get("ok") and not r2.get("ok")
    assert deadlines[0] == shared
    assert deadlines[1] == shared
    assert f"[matter v{agent.AGENT_VERSION}]" in str(r1.get("error") or "")

    print("ok: Hue shared CMD deadline")


if __name__ == "__main__":
    main()

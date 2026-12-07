#!/usr/bin/env python3
"""Hue On/Off must return under PHP's 12s — short CHIP budget, no interview stack."""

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
    assert agent.AGENT_VERSION == 172, agent.AGENT_VERSION

    calls: list[dict] = []
    recover_calls = {"n": 0}
    ready_calls = {"n": 0}

    def fake_rpc(command, args=None, timeout=20.0, channel="cmd", listen=True, retries=2):
        calls.append(
            {
                "command": command,
                "args": dict(args or {}),
                "timeout": float(timeout),
                "listen": bool(listen),
                "retries": int(retries),
            }
        )
        if command == "device_command":
            return {"ok": False, "error": "Matter server timed out"}
        return {"ok": True, "result": None}

    agent.matter_rpc = fake_rpc  # type: ignore
    agent.is_hue_bridge_node = lambda nid: nid == 13  # type: ignore
    agent.hue_bridge_replacement_fast = lambda nid: None  # type: ignore
    agent.start_background_recover = lambda: recover_calls.__setitem__("n", recover_calls["n"] + 1)  # type: ignore
    agent.start_background_hue_bridge_ready = (  # type: ignore
        lambda *a, **k: ready_calls.__setitem__("n", ready_calls["n"] + 1)
    )
    agent._listening = True
    agent._command_slots = threading.BoundedSemaphore(4)

    result = agent.device_command(13, 96, agent.ON_OFF, "On", {})
    assert not result.get("ok"), result
    err = str(result.get("error") or "")
    assert "13:96" in err, result
    assert "Matter server timed out" in err, result
    assert recover_calls["n"] == 0, recover_calls
    assert ready_calls["n"] == 0, ready_calls

    assert len(calls) == 1, calls
    call = calls[0]
    assert call["command"] == "device_command", call
    assert call["timeout"] == 5.0, call
    assert call["listen"] is False, call
    assert call["retries"] == 1, call
    assert call["args"]["node_id"] == 13, call
    assert call["args"]["endpoint_id"] == 96, call

    # Non-Hue keeps the longer try and may recover on unavailable.
    calls.clear()
    agent.is_hue_bridge_node = lambda nid: False  # type: ignore
    agent.node_unavailable = lambda rpc: True  # type: ignore
    agent.matter_command_timed_out = lambda rpc: False  # type: ignore
    agent.friendly_unavailable_error = lambda nid, err=None: f"node {nid} unavailable"  # type: ignore

    def fake_rpc_unavail(command, args=None, timeout=20.0, channel="cmd", listen=True, retries=2):
        calls.append({"timeout": float(timeout), "listen": bool(listen)})
        return {"ok": False, "error": "Node not available"}

    agent.matter_rpc = fake_rpc_unavail  # type: ignore
    result2 = agent.device_command(5, 1, agent.ON_OFF, "Off", {})
    assert not result2.get("ok"), result2
    assert recover_calls["n"] == 1, recover_calls
    assert calls[0]["timeout"] == 8.0, calls
    assert calls[0]["listen"] is True, calls

    print("ok")


if __name__ == "__main__":
    main()

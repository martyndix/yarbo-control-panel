#!/usr/bin/env python3
"""Hue On/Off must return under PHP's 12s — short CHIP budget, no interview stack."""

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

    calls: list[dict] = []
    recover_calls = {"n": 0}
    ready_calls = {"n": 0}

    def fake_rpc(command, args=None, timeout=20.0, channel="cmd", listen=True, retries=2, deadline=None):
        calls.append(
            {
                "command": command,
                "args": dict(args or {}),
                "timeout": float(timeout),
                "listen": bool(listen),
                "retries": int(retries),
                "deadline": deadline,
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
    assert f"[matter v{agent.AGENT_VERSION}]" in err, result
    assert recover_calls["n"] == 0, recover_calls
    assert ready_calls["n"] == 0, ready_calls

    assert len(calls) == 1, calls
    call = calls[0]
    assert call["command"] == "device_command", call
    assert call["timeout"] <= 4.0, call
    assert call["listen"] is False, call
    assert call["retries"] == 1, call
    assert call["deadline"] is not None, call
    assert call["deadline"] > time.time(), call
    assert call["args"]["node_id"] == 13, call
    assert call["args"]["endpoint_id"] == 96, call

    # Non-Hue keeps the longer try and may recover on unavailable.
    calls.clear()
    agent.is_hue_bridge_node = lambda nid: False  # type: ignore
    agent.node_unavailable = lambda rpc: True  # type: ignore
    agent.matter_command_timed_out = lambda rpc: False  # type: ignore
    agent.friendly_unavailable_error = lambda nid, err=None: f"node {nid} unavailable"  # type: ignore

    def fake_rpc_unavail(command, args=None, timeout=20.0, channel="cmd", listen=True, retries=2, deadline=None):
        calls.append({"timeout": float(timeout), "listen": bool(listen), "deadline": deadline})
        return {"ok": False, "error": "Node not available"}

    agent.matter_rpc = fake_rpc_unavail  # type: ignore
    result2 = agent.device_command(5, 1, agent.ON_OFF, "Off", {})
    assert not result2.get("ok"), result2
    assert recover_calls["n"] == 1, recover_calls
    assert calls[0]["timeout"] == 8.0, calls
    assert calls[0]["listen"] is True, calls
    assert calls[0]["deadline"] is None, calls

    # Timed send-lock: a held CMD lock must not block past the Hue deadline.
    # Reload real matter_rpc (previous cases stubbed it).
    spec2 = importlib.util.spec_from_file_location("matter_agent_lock", ROOT / "scripts" / "matter_agent.py")
    assert spec2 and spec2.loader
    fresh = importlib.util.module_from_spec(spec2)
    spec2.loader.exec_module(fresh)
    assert fresh.AGENT_VERSION == 177

    lock_held = threading.Event()
    release_lock = threading.Event()

    def hold_lock() -> None:
        fresh._ws_send_locks[fresh.CMD_CHANNEL].acquire()
        lock_held.set()
        release_lock.wait(30)
        fresh._ws_send_locks[fresh.CMD_CHANNEL].release()

    holder = threading.Thread(target=hold_lock, daemon=True)
    holder.start()
    assert lock_held.wait(2.0)

    def fake_connected(channel=fresh.CMD_CHANNEL, *, deadline=None):
        return object()

    fresh.connected_ws = fake_connected  # type: ignore
    fresh.kick_listening = lambda: None  # type: ignore
    fresh.matter_port_up = lambda: True  # type: ignore
    started = time.time()
    rpc = fresh.matter_rpc(
        "device_command",
        {"node_id": 13, "endpoint_id": 1, "cluster_id": 6, "command_name": "On", "payload": {}},
        timeout=4.0,
        retries=1,
        listen=False,
        deadline=time.time() + 2.0,
    )
    elapsed = time.time() - started
    release_lock.set()
    holder.join(2.0)
    assert not rpc.get("ok"), rpc
    assert "busy" in str(rpc.get("error") or "").lower(), rpc
    assert elapsed < 2.5, elapsed

    # Deadline path must not start Docker / wait 25s.
    fresh.matter_port_up = lambda: False  # type: ignore
    started = time.time()
    err = fresh.ensure_matter_server(deadline=time.time() + 1.0)
    assert err and "not ready" in err.lower(), err
    assert time.time() - started < 0.5

    print("ok")


if __name__ == "__main__":
    main()

#!/usr/bin/env python3
"""Dead dual Hue Bridge nodes are removed during Hue ready."""

from __future__ import annotations

import importlib.util
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "scripts"))

spec = importlib.util.spec_from_file_location("matter_agent", ROOT / "scripts" / "matter_agent.py")
assert spec and spec.loader
agent = importlib.util.module_from_spec(spec)
spec.loader.exec_module(agent)


def main() -> None:
    assert agent.AGENT_VERSION == 183, agent.AGENT_VERSION
    fabric = [
        {
            "node_id": 12,
            "available": False,
            "is_bridge": True,
            "attributes": {
                "0/40/1": "Signify Netherlands B.V.",
                "0/40/3": "BSB003",
            },
        },
        {
            "node_id": 13,
            "available": True,
            "is_bridge": True,
            "attributes": {
                "0/40/1": "Signify Netherlands B.V.",
                "0/40/3": "BSB003",
            },
        },
    ]
    removed_calls: list[int] = []

    def fake_rpc(command, args=None, **kwargs):
        if command == "get_nodes":
            return {"ok": True, "result": fabric}
        if command == "remove_node":
            nid = int((args or {}).get("node_id") or 0)
            removed_calls.append(nid)
            return {"ok": True, "result": None}
        return {"ok": False, "error": f"unexpected {command}"}

    agent.matter_rpc = fake_rpc  # type: ignore[method-assign]
    agent.nodes_from_disk = lambda: fabric  # type: ignore[method-assign]

    out = agent.remove_dead_hue_bridge_nodes(keep=13)
    assert out == [12], out
    assert removed_calls == [12], removed_calls

    # Keep node is never removed even if marked unavailable.
    fabric[1]["available"] = False
    removed_calls.clear()
    out = agent.remove_dead_hue_bridge_nodes(keep=13)
    assert out == [12], out
    assert removed_calls == [12], removed_calls

    assert agent.poll_paused.__doc__ or True
    agent._hue_bridge_ready_running = True
    assert agent.hue_bridge_ready_in_flight() is True
    assert agent.poll_paused() is True
    agent._hue_bridge_ready_running = False
    assert agent.poll_paused() is False

    print("ok: dead Hue Bridge cleanup + poll pause during Hue ready")


if __name__ == "__main__":
    main()

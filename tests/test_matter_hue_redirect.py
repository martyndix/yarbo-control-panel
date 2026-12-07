#!/usr/bin/env python3
"""Hue light commands redirect onto the live Bridge node before CHIP try."""

from __future__ import annotations

import importlib.util
import json
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "scripts"))

spec = importlib.util.spec_from_file_location("matter_agent", ROOT / "scripts" / "matter_agent.py")
assert spec and spec.loader
agent = importlib.util.module_from_spec(spec)
spec.loader.exec_module(agent)


def main() -> None:
    assert agent.AGENT_VERSION == 183, agent.AGENT_VERSION
    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        data = root / "data"
        data.mkdir()
        home = {
            "names": {"12:10": "Hall"},
            "rooms": {"12:10": "landing"},
            "groups": {},
            "hidden": [],
            "last_devices": [
                {"id": "12:10", "node_id": 12, "endpoint": 10, "name": "Hall"},
            ],
        }
        (data / "home.json").write_text(json.dumps(home), encoding="utf-8")
        (data / "home-automations.json").write_text("{}", encoding="utf-8")
        agent.ROOT = root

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
        agent.nodes_from_disk = lambda: fabric  # type: ignore[method-assign]
        agent.current_live_devices = lambda: [  # type: ignore[method-assign]
            {"id": "12:10", "node_id": 12, "endpoint": 10, "available": False, "name": "Hall"},
            {"id": "13:1", "node_id": 13, "endpoint": 1, "available": True, "name": "Bridge"},
        ]
        agent._live_devices = [
            {"id": "12:10", "node_id": 12, "endpoint": 10, "available": False, "name": "Hall"},
            {"id": "13:1", "node_id": 13, "endpoint": 1, "available": True, "name": "Bridge"},
        ]

        assert agent.hue_bridge_replacement_fast(12) == 13
        assert agent.hue_bridge_replacement_fast(13) is None
        assert agent.home_matter_node_ids() == [12]

        sent: list[tuple[int, int]] = []

        def fake_rpc(command, args=None, **kwargs):
            if command == "device_command":
                nid = int((args or {}).get("node_id") or 0)
                ep = int((args or {}).get("endpoint_id") or 0)
                sent.append((nid, ep))
                return {"ok": True, "result": None}
            if command == "get_nodes":
                return {"ok": True, "result": fabric}
            return {"ok": False, "error": "unexpected"}

        agent.matter_rpc = fake_rpc  # type: ignore[method-assign]
        remaps: list[tuple[int, int]] = []
        agent.persist_remapped_node = (  # type: ignore[method-assign]
            lambda old, new: remaps.append((old, new)) or 1
        )

        row = agent.device_command(12, 10, agent.ON_OFF, "On", {})
        assert row.get("ok") is True, row
        assert remaps == [(12, 13)], remaps
        assert sent == [(13, 10)], sent
        assert any(r.get("id") == "13:10" for r in agent._live_devices), agent._live_devices

        print("ok: Hue command redirects dead Bridge node onto live node")


if __name__ == "__main__":
    main()

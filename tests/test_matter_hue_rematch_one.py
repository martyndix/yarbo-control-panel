#!/usr/bin/env python3
"""One-device Hue rematch after Matter server timed out."""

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
    assert agent.AGENT_VERSION == 186, agent.AGENT_VERSION
    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        data = root / "data"
        data.mkdir()
        home = {
            "names": {"13:10": "Spot 2 Vestaboard", "13:50": "Fly Killer"},
            "rooms": {"13:10": "office", "13:50": "office"},
            "groups": {},
            "hidden": [],
            "last_devices": [
                {"id": "13:10", "node_id": 13, "endpoint": 10, "name": "Spot 2 Vestaboard", "kind": "light"},
                {"id": "13:50", "node_id": 13, "endpoint": 50, "name": "Fly Killer", "kind": "plug"},
            ],
        }
        (data / "home.json").write_text(json.dumps(home), encoding="utf-8")
        (data / "home-automations.json").write_text("{}", encoding="utf-8")
        agent.ROOT = root

        live_node = {
            "node_id": 13,
            "available": True,
            "is_bridge": True,
            "attributes": {
                "0/40/1": "Signify Netherlands B.V.",
                "0/40/3": "BSB003",
                # Bridged parent 96 = Spot 2, child 96 has OnOff
                "96/57/5": "Spot 2",
                "96/6/0": False,
                "96/8/0": 200,
                # Plug endpoint
                "200/57/5": "Fly Killer",
                "200/6/0": False,
            },
        }
        # Prefer the in-memory listen dump (named On/Off rows) over stale disk attrs.
        agent._matter_node_by_id = lambda nid, allow_rpc=False: live_node  # type: ignore
        agent.is_hue_bridge_node = lambda nid: nid == 13  # type: ignore
        agent.hue_bridge_replacement_fast = lambda nid: None  # type: ignore
        live_dump = [
            {
                "id": "13:96",
                "node_id": 13,
                "endpoint": 96,
                "name": "Spot 2",
                "kind": "light",
                "has_on_off": True,
                "dimmable": True,
            },
            {
                "id": "13:97",
                "node_id": 13,
                "endpoint": 97,
                "name": "Hall",
                "kind": "light",
                "has_on_off": True,
                "dimmable": True,
            },
            {
                "id": "13:98",
                "node_id": 13,
                "endpoint": 98,
                "name": "Kitchen",
                "kind": "light",
                "has_on_off": True,
                "dimmable": True,
            },
            {
                "id": "13:200",
                "node_id": 13,
                "endpoint": 200,
                "name": "Fly Killer",
                "kind": "plug",
                "has_on_off": True,
                "dimmable": False,
            },
        ]
        agent.flatten_nodes = lambda nodes: live_dump  # type: ignore
        remaps = []
        agent.persist_remapped_endpoint = (lambda o, n: remaps.append((o, n)) or 1)  # type: ignore
        agent.remap_live_device_id = lambda o, n: None  # type: ignore
        agent.patch_live_device = lambda *a, **k: None  # type: ignore
        agent._live_devices = list(live_dump)

        new_id = agent.rematch_one_hue_device("13:10", allow_rpc=False)
        assert new_id == "13:96", new_id
        assert ("13:10", "13:96") in remaps, remaps

        # Plug must not land on the light endpoint
        remaps.clear()
        plug_id = agent.rematch_one_hue_device("13:50", allow_rpc=False)
        assert plug_id == "13:200", plug_id
        assert ("13:50", "13:96") not in remaps, remaps

        assert agent.matter_command_timed_out({"error": "Matter server timed out"})
        assert not agent.matter_command_timed_out({"error": "busy"})
        print("ok: one-device Hue rematch for Spot + plug")


if __name__ == "__main__":
    main()

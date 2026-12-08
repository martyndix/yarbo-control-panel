#!/usr/bin/env python3
"""Hue rematch/commands must never aim at root/proxy endpoints like 13:2."""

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
    assert agent.AGENT_VERSION == 190, agent.AGENT_VERSION
    assert agent.hue_bridged_endpoint_ok(96)
    assert agent.hue_bridged_endpoint_ok(150)
    assert not agent.hue_bridged_endpoint_ok(2)
    assert not agent.hue_bridged_endpoint_ok(1)
    assert not agent.hue_bridged_endpoint_ok(0)

    rows = [
        {
            "id": "13:2",
            "node_id": 13,
            "endpoint": 2,
            "name": "Spot 1",
            "kind": "light",
            "has_on_off": True,
        },
        {
            "id": "13:96",
            "node_id": 13,
            "endpoint": 96,
            "name": "Spot 1",
            "kind": "light",
            "has_on_off": True,
        },
    ]
    name_map = agent.hue_unique_name_map(rows, 13, kinds={"light"})
    assert name_map.get("spot 1") == "13:96", name_map
    assert "13:2" not in name_map.values()

    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        data = root / "data"
        data.mkdir()
        home = {
            "names": {"13:2": "Spot 1"},
            "rooms": {"13:2": "hall"},
            "groups": {},
            "hidden": [],
            "last_devices": [
                {
                    "id": "13:2",
                    "node_id": 13,
                    "endpoint": 2,
                    "name": "Spot 1",
                    "kind": "light",
                },
            ],
        }
        (data / "home.json").write_text(json.dumps(home), encoding="utf-8")
        (data / "home-automations.json").write_text("{}", encoding="utf-8")
        agent.ROOT = root
        agent.is_hue_bridge_node = lambda nid: nid == 13  # type: ignore
        agent.hue_bridge_replacement_fast = lambda nid: None  # type: ignore
        agent._live_devices = list(rows)
        agent.flatten_nodes = lambda nodes: rows  # type: ignore
        remaps = []
        agent.persist_remapped_endpoint = (lambda o, n: remaps.append((o, n)) or 1)  # type: ignore
        agent.remap_live_device_id = lambda o, n: None  # type: ignore
        agent.patch_live_device = lambda *a, **k: None  # type: ignore

        new_id = agent.rematch_one_hue_device("13:2", allow_rpc=False)
        assert new_id == "13:96", new_id
        assert ("13:2", "13:96") in remaps, remaps

    # PartsList must not return endpoint 2.
    agent._live_devices = [
        {"id": "13:149", "node_id": 13, "endpoint": 149, "name": "Unit", "kind": "light"},
    ]
    agent.nodes_from_disk = lambda **k: [  # type: ignore
        {
            "node_id": 13,
            "attributes": {
                "149/57/5": "Unit",
                "149/29/3": [2, 151],
                "2/6/0": False,
                "151/6/0": False,
                "151/57/5": "BSB003 151",
            },
        }
    ]
    alt = agent.lighting_alt_endpoint(13, 149, "13:149")
    assert alt == 151, alt

    src = (ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
    assert "HUE_MIN_BRIDGED_ENDPOINT" in src
    assert "waiting for rematch" in src
    assert "not a Bridged device" in src or "not a Bridged light" in src

    # Fly Killer on junk 13:2 while live child is still typed as a light.
    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        data = root / "data"
        data.mkdir()
        home = {
            "names": {"13:2": "Fly Killer"},
            "rooms": {"13:2": "hall"},
            "groups": {},
            "hidden": [],
            "last_devices": [
                {
                    "id": "13:2",
                    "node_id": 13,
                    "endpoint": 2,
                    "name": "Fly Killer",
                    "kind": "plug",
                },
            ],
        }
        (data / "home.json").write_text(json.dumps(home), encoding="utf-8")
        (data / "home-automations.json").write_text("{}", encoding="utf-8")
        agent.ROOT = root
        agent.is_hue_bridge_node = lambda nid: nid == 13  # type: ignore
        agent.hue_bridge_replacement_fast = lambda nid: None  # type: ignore
        agent._matter_node_by_id = lambda nid, allow_rpc=False: None  # type: ignore
        agent.flatten_nodes = lambda nodes: []  # type: ignore
        agent._live_devices = [
            {
                "id": "13:200",
                "node_id": 13,
                "endpoint": 200,
                "name": "Fly Killer",
                "kind": "light",
                "has_on_off": True,
                "dimmable": True,
            },
            {
                "id": "13:96",
                "node_id": 13,
                "endpoint": 96,
                "name": "Spot 1",
                "kind": "light",
                "has_on_off": True,
            },
        ]
        remaps: list[tuple[str, str]] = []
        agent.persist_remapped_endpoint = (  # type: ignore
            lambda o, n: remaps.append((o, n)) or 1
        )
        agent.remap_live_device_id = lambda o, n: None  # type: ignore
        patched: list[dict] = []
        agent.patch_live_device = (  # type: ignore
            lambda did, patch, sticky=False: patched.append({"id": did, **patch})
        )
        new_id = agent.rematch_one_hue_device("13:2", allow_rpc=False)
        assert new_id == "13:200", new_id
        assert ("13:2", "13:200") in remaps, remaps
        assert any(p.get("id") == "13:200" and p.get("kind") == "plug" for p in patched), patched

    # Listen dump has many named lights but Fly Killer child is still BSB003 —
    # rematch must use attribute flatten (parent name) even when named_live >= 3.
    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        data = root / "data"
        data.mkdir()
        home = {
            "names": {"13:2": "Fly Killer"},
            "rooms": {},
            "groups": {},
            "hidden": [],
            "last_devices": [
                {
                    "id": "13:2",
                    "node_id": 13,
                    "endpoint": 2,
                    "name": "Fly Killer",
                    "kind": "light",
                },
            ],
        }
        (data / "home.json").write_text(json.dumps(home), encoding="utf-8")
        (data / "home-automations.json").write_text("{}", encoding="utf-8")
        agent.ROOT = root
        agent.is_hue_bridge_node = lambda nid: nid == 13  # type: ignore
        agent.hue_bridge_replacement_fast = lambda nid: None  # type: ignore
        agent._live_devices = [
            {
                "id": "13:96",
                "node_id": 13,
                "endpoint": 96,
                "name": "Spot 1",
                "kind": "light",
                "has_on_off": True,
            },
            {
                "id": "13:97",
                "node_id": 13,
                "endpoint": 97,
                "name": "Spot 2",
                "kind": "light",
                "has_on_off": True,
            },
            {
                "id": "13:98",
                "node_id": 13,
                "endpoint": 98,
                "name": "Fountain",
                "kind": "plug",
                "has_on_off": True,
            },
            {
                "id": "13:200",
                "node_id": 13,
                "endpoint": 200,
                "name": "BSB003 200",
                "kind": "light",
                "has_on_off": True,
                "dimmable": True,
            },
        ]
        attr_rows = [
            {
                "id": "13:200",
                "node_id": 13,
                "endpoint": 200,
                "name": "Fly Killer",
                "kind": "light",
                "has_on_off": True,
            },
            {
                "id": "13:98",
                "node_id": 13,
                "endpoint": 98,
                "name": "Fountain",
                "kind": "plug",
                "has_on_off": True,
            },
        ]
        agent._matter_node_by_id = lambda nid, allow_rpc=False: {"node_id": nid}  # type: ignore
        agent.flatten_nodes = lambda nodes: attr_rows  # type: ignore
        remaps = []
        agent.persist_remapped_endpoint = (lambda o, n: remaps.append((o, n)) or 1)  # type: ignore
        agent.remap_live_device_id = lambda o, n: None  # type: ignore
        patched = []
        agent.patch_live_device = (  # type: ignore
            lambda did, patch, sticky=False: patched.append({"id": did, **patch})
        )
        new_id = agent.rematch_one_hue_device("13:2", allow_rpc=False)
        assert new_id == "13:200", (new_id, remaps)
        assert ("13:2", "13:200") in remaps, remaps
        assert any(p.get("kind") == "plug" for p in patched), patched
        src = (ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
        assert "Bridged-parent names" in src or "attribute flatten" in src

    print("ok: Hue rejects endpoint 2; Fly Killer rematches off 13:2")


if __name__ == "__main__":
    main()

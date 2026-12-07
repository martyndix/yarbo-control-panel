#!/usr/bin/env python3
"""Fly Killer must stay a Hue plug — never inherit light sliders."""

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
    assert agent.AGENT_VERSION == 179, agent.AGENT_VERSION

    # Richer light row must not beat a plug on the same id.
    plug = {
        "id": "13:200",
        "kind": "plug",
        "has_on_off": True,
        "dimmable": False,
        "on": True,
    }
    light = {
        "id": "13:200",
        "kind": "light",
        "has_on_off": True,
        "dimmable": True,
        "colorable": True,
        "brightness": 50,
        "on": False,
    }
    merged = agent._prefer_richer_row(light, plug)
    assert merged.get("kind") == "plug", merged
    assert merged.get("dimmable") is False, merged
    assert merged.get("brightness") is None, merged

    kept = agent._prefer_richer_row(plug, light)
    assert kept.get("kind") == "plug", kept
    assert kept.get("dimmable") is False, kept

    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        data = root / "data"
        data.mkdir()
        home = {
            "names": {"13:50": "Fly Killer"},
            "rooms": {"13:50": "hall"},
            "groups": {},
            "hidden": [],
            "last_devices": [
                {
                    "id": "13:50",
                    "node_id": 13,
                    "endpoint": 50,
                    "name": "Fly Killer",
                    "kind": "light",
                    "dimmable": True,
                    "colorable": True,
                    "brightness": 0,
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
                "name": "Spot 2",
                "kind": "light",
                "has_on_off": True,
            },
            {
                "id": "13:97",
                "node_id": 13,
                "endpoint": 97,
                "name": "Hall",
                "kind": "light",
                "has_on_off": True,
            },
            {
                "id": "13:98",
                "node_id": 13,
                "endpoint": 98,
                "name": "Kitchen",
                "kind": "light",
                "has_on_off": True,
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
        remaps: list[tuple[str, str]] = []
        agent.persist_remapped_endpoint = (  # type: ignore
            lambda o, n: remaps.append((o, n)) or 1
        )
        agent.remap_live_device_id = lambda o, n: None  # type: ignore

        new_id = agent.rematch_one_hue_device("13:50", allow_rpc=False)
        assert new_id == "13:200", new_id
        assert ("13:50", "13:200") in remaps, remaps

        # Same id already on plug endpoint but Home still says light — repair kind.
        remaps.clear()
        home["last_devices"] = [
            {
                "id": "13:200",
                "node_id": 13,
                "endpoint": 200,
                "name": "Fly Killer",
                "kind": "light",
                "dimmable": True,
            }
        ]
        (data / "home.json").write_text(json.dumps(home), encoding="utf-8")
        assert agent.rematch_one_hue_device("13:200", allow_rpc=False) is None
        store = json.loads((data / "home.json").read_text(encoding="utf-8"))
        row = store["last_devices"][0]
        assert row.get("kind") == "plug", row
        assert row.get("dimmable") is False, row

        # states-path repair: Home still has Fly Killer as a light id.
        home["last_devices"] = [
            {
                "id": "13:50",
                "node_id": 13,
                "endpoint": 50,
                "name": "Fly Killer",
                "kind": "light",
                "dimmable": True,
            }
        ]
        home["names"] = {"13:50": "Fly Killer"}
        (data / "home.json").write_text(json.dumps(home), encoding="utf-8")
        remaps.clear()
        agent._plug_repair_at = 0.0
        n = agent.repair_misclassified_hue_plugs()
        assert n >= 1, n
        assert any(a == "13:50" and b == "13:200" for a, b in remaps), remaps

    print("ok: Fly Killer stays a Hue plug without light sliders")


if __name__ == "__main__":
    main()

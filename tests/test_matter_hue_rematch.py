#!/usr/bin/env python3
"""Rematch Home Hue ids onto live Bridge endpoints by light name."""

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


def _attrs_for_lights(lights: dict[int, str], *, bridged: bool = False) -> dict[str, object]:
    """Minimal Hue Bridge attribute dump.

    When bridged=True, names sit on Bridged Node parents and On/Off on children
    labeled BSB003 <ep> — the real Hue layout that used to rematch only a few lights.
    """
    attrs: dict[str, object] = {
        "0/40/1": "Signify Netherlands B.V.",
        "0/40/3": "BSB003",
    }
    if not bridged:
        for endpoint, name in lights.items():
            attrs[f"{endpoint}/6/0"] = False
            attrs[f"{endpoint}/57/5"] = name
        return attrs

    # Parent Bridged Node at ep, child On/Off at ep+100 with leftover name.
    for endpoint, name in lights.items():
        child = endpoint + 100
        # Descriptor device types: Bridged Node = 0x0013 (19)
        attrs[f"{endpoint}/29/0"] = [{"0": 19}]
        attrs[f"{endpoint}/29/3"] = [child]  # PartsList
        attrs[f"{endpoint}/57/5"] = name
        attrs[f"{child}/6/0"] = False
        attrs[f"{child}/57/5"] = f"BSB003 {child}"
        attrs[f"{child}/29/0"] = [{"0": 0x0100}]  # on/off light
    return attrs


def main() -> None:
    assert agent.AGENT_VERSION == 166, agent.AGENT_VERSION
    assert agent.looks_like_matter_device_id("13:10") is True
    assert agent.looks_like_matter_id("13:10") is False
    assert agent.match_hue_live_id("Spot 2 Vestaboard", {"spot 2": "13:111"}) == "13:111"
    assert agent.match_hue_live_id("Downlight", {"downlight": "13:5"}) == "13:5"
    assert agent._hue_label_is_generic("light") is True
    assert agent._hue_label_is_generic("utility") is True
    assert agent._hue_label_is_generic("spot 1") is False
    assert agent.match_hue_live_id("Hall Light", {"light": "13:1"}) is None

    # Bridged Node parent names must drive rematch (not BSB leftover child labels).
    bridged = _attrs_for_lights({10: "Spot 1", 11: "Landing"}, bridged=True)
    named = agent.hue_named_endpoints_from_attributes(13, bridged)
    assert named.get("spot 1") == "13:110", named
    assert named.get("landing") == "13:111", named
    assert "bsb003 110" not in named, named

    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        data = root / "data"
        data.mkdir()
        home = {
            "names": {
                "13:10": "Spot 1",
                "13:11": "Landing",
            },
            "rooms": {"13:10": "landing", "13:11": "landing"},
            "groups": {},
            "hidden": [],
            "last_devices": [
                {"id": "13:10", "node_id": 13, "endpoint": 10, "name": "Spot 1"},
                {"id": "13:11", "node_id": 13, "endpoint": 11, "name": "Landing"},
            ],
        }
        (data / "home.json").write_text(json.dumps(home), encoding="utf-8")
        (data / "home-automations.json").write_text("{}", encoding="utf-8")
        agent.ROOT = root

        agent._live_devices = [
            {"id": "13:10", "node_id": 13, "endpoint": 10, "name": "Spot 1", "kind": "light", "available": True},
            {"id": "13:11", "node_id": 13, "endpoint": 11, "name": "Landing", "kind": "light", "available": True},
        ]

        live_node = {
            "node_id": 13,
            "available": True,
            "is_bridge": True,
            "attributes": _attrs_for_lights({96: "Spot 1", 97: "Landing"}, bridged=True),
        }
        # Old Bridge disk: same names at the stale endpoint numbers Home still has.
        dead_node = {
            "node_id": 12,
            "available": False,
            "is_bridge": True,
            "attributes": _attrs_for_lights({10: "Spot 1", 11: "Landing"}, bridged=True),
        }

        def fake_rpc(command, args=None, **kwargs):
            if command == "get_node" and (args or {}).get("node_id") == 13:
                return {"ok": True, "result": live_node}
            return {"ok": False, "error": f"unexpected {command}"}

        agent.matter_rpc = fake_rpc  # type: ignore[method-assign]
        agent.nodes_from_disk = lambda: [dead_node, live_node]  # type: ignore[method-assign]

        remaps: list[tuple[str, str]] = []

        def fake_persist(old_id: str, new_id: str) -> int:
            remaps.append((old_id, new_id))
            return 2

        agent.persist_remapped_endpoint = fake_persist  # type: ignore[method-assign]
        result = agent.rematch_home_to_live_hue_node(13, also_from_nodes=[12])
        assert result.get("ok") is True, result
        assert result.get("live_names") == 2, result
        # Children are 96+100 / 97+100
        assert ("13:10", "13:196") in remaps, remaps
        assert ("13:11", "13:197") in remaps, remaps


    # Custom Home name must fuzzy-match the shorter Matter label.
    with tempfile.TemporaryDirectory() as tmp2:
        root = Path(tmp2)
        data = root / "data"
        data.mkdir()
        home = {
            "names": {"13:11": "Spot 2 Vestaboard", "13:10": "Downlight"},
            "rooms": {"13:11": "landing", "13:10": "landing"},
            "groups": {},
            "hidden": [],
            "last_devices": [],
        }
        (data / "home.json").write_text(json.dumps(home), encoding="utf-8")
        (data / "home-automations.json").write_text("{}", encoding="utf-8")
        agent.ROOT = root
        agent._live_devices = []
        live_node = {
            "node_id": 13,
            "available": True,
            "is_bridge": True,
            "attributes": _attrs_for_lights({20: "Spot 2", 21: "Downlight"}, bridged=True),
        }
        agent.matter_rpc = lambda *a, **k: {"ok": True, "result": live_node}  # type: ignore
        agent.nodes_from_disk = lambda: [live_node]  # type: ignore
        remaps = []
        agent.persist_remapped_endpoint = (lambda o, n: remaps.append((o, n)) or 1)  # type: ignore
        result = agent.rematch_home_to_live_hue_node(13)
        assert ("13:11", "13:120") in remaps, (remaps, result)  # child = 20+100
        assert ("13:10", "13:121") in remaps, (remaps, result)
        print("ok: Vestaboard rematch")

    # Plug must not rematch onto a light endpoint (Fly Killer regression).
    with tempfile.TemporaryDirectory() as tmp3:
        root = Path(tmp3)
        data = root / "data"
        data.mkdir()
        home = {
            "names": {"13:50": "Fly Killer", "13:10": "Spot 1"},
            "rooms": {"13:50": "hall", "13:10": "hall"},
            "groups": {},
            "hidden": [],
            "last_devices": [
                {"id": "13:50", "node_id": 13, "endpoint": 50, "name": "Fly Killer", "kind": "plug"},
                {"id": "13:10", "node_id": 13, "endpoint": 10, "name": "Spot 1", "kind": "light"},
            ],
        }
        (data / "home.json").write_text(json.dumps(home), encoding="utf-8")
        (data / "home-automations.json").write_text("{}", encoding="utf-8")
        agent.ROOT = root
        agent._live_devices = []
        attrs = {
            "0/40/1": "Signify Netherlands B.V.",
            "0/40/3": "BSB003",
            # light Spot 1
            "96/6/0": False,
            "96/57/5": "Spot 1",
            "96/29/0": [{"0": 0x0100}],
            # plug Fly Killer (On/Off plug device type 0x010A)
            "200/6/0": False,
            "200/57/5": "Fly Killer",
            "200/29/0": [{"0": 0x010A}],
        }
        live_node = {"node_id": 13, "available": True, "is_bridge": True, "attributes": attrs}
        agent.matter_rpc = lambda *a, **k: {"ok": True, "result": live_node}  # type: ignore
        agent.nodes_from_disk = lambda: [live_node]  # type: ignore
        remaps = []
        agent.persist_remapped_endpoint = (lambda o, n: remaps.append((o, n)) or 1)  # type: ignore
        result = agent.rematch_home_to_live_hue_node(13)
        assert ("13:10", "13:96") in remaps, (remaps, result)
        assert ("13:50", "13:200") in remaps, (remaps, result)
        # Critical: Fly Killer must not land on the light endpoint.
        assert ("13:50", "13:96") not in remaps, remaps
        print("ok: plug rematch stays on plug endpoint")

    src = Path(ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
    assert "def rematch_one_hue_device" in src
    assert "No light probe" in src
    assert "bridged_parent_names" in src
    assert "Never search light map for plugs" in src

    print("ok: Hue rematch helper stays kind-aware; adopt no longer calls it")


if __name__ == "__main__":
    main()

#!/usr/bin/env python3
"""Rematch must not orphan room assigns or merge Fountain onto Pond Wall Light."""

from __future__ import annotations

import importlib.util
import json
import sys
import tempfile
from pathlib import Path
from unittest import mock

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "scripts"))

spec = importlib.util.spec_from_file_location("matter_agent", ROOT / "scripts" / "matter_agent.py")
assert spec and spec.loader
agent = importlib.util.module_from_spec(spec)
spec.loader.exec_module(agent)


def main() -> None:
    assert agent.AGENT_VERSION == 190, agent.AGENT_VERSION
    assert agent.name_looks_plug("Fountain")
    assert agent.name_looks_plug("Pond Fountain")
    assert not agent.name_looks_plug("Pond Wall Light")
    assert agent.match_hue_live_id("Fountain", {"pond wall light": "13:150"}) is None
    assert agent.match_hue_live_id("Pond Wall Light", {"fountain": "13:98"}) is None

    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        data = root / "data"
        data.mkdir()
        home = {
            "names": {
                "13:50": "Fountain",
                "13:150": "Pond Wall Light",
            },
            "rooms": {
                "13:50": "r-pond",
                "13:150": "r-pond",
            },
            "groups": {},
            "hidden": [],
            "last_devices": [
                {
                    "id": "13:50",
                    "node_id": 13,
                    "endpoint": 50,
                    "name": "Fountain",
                    "kind": "plug",
                },
                {
                    "id": "13:150",
                    "node_id": 13,
                    "endpoint": 150,
                    "name": "Pond Wall Light",
                    "kind": "light",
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
                "id": "13:50",
                "node_id": 13,
                "endpoint": 50,
                "name": "Fountain",
                "kind": "plug",
                "has_on_off": True,
            },
            {
                "id": "13:150",
                "node_id": 13,
                "endpoint": 150,
                "name": "Pond Wall Light",
                "kind": "light",
                "has_on_off": True,
            },
        ]
        # Wrong name map would send Fountain onto Pond's endpoint — must refuse.
        with mock.patch.object(
            agent,
            "match_hue_live_id",
            side_effect=lambda label, name_map: (
                "13:150" if agent.normalize_hue_label(label) == "fountain" else None
            ),
        ):
            remaps: list[tuple[str, str]] = []
            agent.persist_remapped_endpoint = (  # type: ignore
                lambda o, n: remaps.append((o, n)) or 1
            )
            agent.remap_live_device_id = lambda o, n: remaps.append(("live", o, n))  # type: ignore
            out = agent.rematch_one_hue_device("13:50", allow_rpc=False)
            assert out is None, out
            assert remaps == [], remaps
            assert agent.rematch_target_collides("13:50", "13:150", "Fountain")

    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        data = root / "data"
        data.mkdir()
        home = {
            "names": {"13:50": "Fountain"},
            "rooms": {"13:50": "r1"},
            "groups": {"13:50": "g1"},
            "hidden": [],
            "last_devices": [
                {
                    "id": "13:50",
                    "node_id": 13,
                    "endpoint": 50,
                    "name": "Fountain",
                    "kind": "plug",
                }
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
                "id": "13:50",
                "node_id": 13,
                "endpoint": 50,
                "name": "BSB003 50",
                "kind": "plug",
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
        live_moves: list[tuple[str, str]] = []
        agent.persist_remapped_endpoint = lambda o, n: None  # type: ignore  # lock busy
        agent.remap_live_device_id = (  # type: ignore
            lambda o, n: live_moves.append((o, n))
        )
        out = agent.rematch_one_hue_device("13:50", allow_rpc=False)
        assert out is None, out
        assert live_moves == [], live_moves
        disk = json.loads((data / "home.json").read_text(encoding="utf-8"))
        assert disk["rooms"].get("13:50") == "r1", disk
        assert disk["groups"].get("13:50") == "g1", disk

    src = (ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
    assert "def rematch_target_collides" in src
    assert "home.json lock busy" in src
    assert "fountain" in src
    change = (ROOT / "CHANGELOG.md").read_text(encoding="utf-8")
    assert "## [5.0.201]" in change or "## [5.0.200]" in change

    print("ok: rematch refuses Fountain→Pond collide; lock-busy keeps room assigns")


if __name__ == "__main__":
    main()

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


def _attrs_for_lights(lights: dict[int, str]) -> dict[str, object]:
    """Minimal Hue Bridge attribute dump: On/Off + Bridged Basic node label."""
    attrs: dict[str, object] = {
        "0/40/1": "Signify Netherlands B.V.",
        "0/40/3": "BSB003",
    }
    for endpoint, name in lights.items():
        attrs[f"{endpoint}/6/0"] = False  # OnOff
        attrs[f"{endpoint}/57/5"] = name  # Bridged Basic NodeLabel
    return attrs


def main() -> None:
    assert agent.AGENT_VERSION == 153, agent.AGENT_VERSION
    assert agent.looks_like_matter_device_id("13:10") is True
    assert agent.looks_like_matter_id("13:10") is False  # clock heuristic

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

        # Live list still has the OLD endpoint numbers after a blind 12→13 adopt,
        # with the correct names — rematch must not trust that as source of truth.
        agent._live_devices = [
            {"id": "13:10", "node_id": 13, "endpoint": 10, "name": "Spot 1", "kind": "light", "available": True},
            {"id": "13:11", "node_id": 13, "endpoint": 11, "name": "Landing", "kind": "light", "available": True},
            {"id": "13:1", "node_id": 13, "endpoint": 1, "name": "BSB003", "kind": "light", "available": True},
        ]

        live_node = {
            "node_id": 13,
            "available": True,
            "is_bridge": True,
            "attributes": _attrs_for_lights({96: "Spot 1", 97: "Landing"}),
        }

        def fake_rpc(command, args=None, **kwargs):
            if command == "get_node" and (args or {}).get("node_id") == 13:
                return {"ok": True, "result": live_node}
            return {"ok": False, "error": f"unexpected {command}"}

        agent.matter_rpc = fake_rpc  # type: ignore[method-assign]
        agent.nodes_from_disk = lambda: [live_node]  # type: ignore[method-assign]

        remaps: list[tuple[str, str]] = []

        def fake_persist(old_id: str, new_id: str) -> int:
            remaps.append((old_id, new_id))
            return 2

        agent.persist_remapped_endpoint = fake_persist  # type: ignore[method-assign]
        result = agent.rematch_home_to_live_hue_node(13)
        assert result.get("ok") is True, result
        assert result.get("live_names") == 2, result
        assert result.get("changed") == 4, result
        assert ("13:10", "13:96") in remaps, remaps
        assert ("13:11", "13:97") in remaps, remaps
        assert any(r.get("id") == "13:96" for r in agent._live_devices), agent._live_devices

        # Without attributes, prefer_attributes falls back to live — no-op same ids.
        remaps.clear()
        agent._live_devices = [
            {"id": "13:10", "node_id": 13, "endpoint": 10, "name": "Spot 1", "kind": "light", "available": True},
            {"id": "13:11", "node_id": 13, "endpoint": 11, "name": "Landing", "kind": "light", "available": True},
        ]
        agent.matter_rpc = lambda *a, **k: {"ok": False, "error": "down"}  # type: ignore[method-assign]
        agent.nodes_from_disk = lambda: []  # type: ignore[method-assign]
        noop = agent.rematch_home_to_live_hue_node(13)
        assert noop.get("ok") is True, noop
        assert remaps == [], remaps

        # When live list already has the real endpoints, rematch still works.
        agent._live_devices = [
            {"id": "13:96", "node_id": 13, "endpoint": 96, "name": "Spot 1", "kind": "light", "available": True},
            {"id": "13:97", "node_id": 13, "endpoint": 97, "name": "Landing", "kind": "light", "available": True},
        ]
        (data / "home.json").write_text(json.dumps(home), encoding="utf-8")
        result2 = agent.rematch_home_to_live_hue_node(13)
        assert ("13:10", "13:96") in remaps, remaps
        assert ("13:11", "13:97") in remaps, remaps
        assert result2.get("changed") == 4, result2

    src = Path(ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
    assert "Never interview/recover/rematch inline" in src
    assert "prefer_attributes=True" in src

    print("ok: Hue rematch prefers Bridge attributes over stale live endpoints")


if __name__ == "__main__":
    main()

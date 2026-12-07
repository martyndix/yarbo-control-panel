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


def main() -> None:
    assert agent.AGENT_VERSION == 152, agent.AGENT_VERSION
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
        agent._live_devices = [
            {"id": "13:96", "node_id": 13, "endpoint": 96, "name": "Spot 1", "kind": "light", "available": True},
            {"id": "13:97", "node_id": 13, "endpoint": 97, "name": "Landing", "kind": "light", "available": True},
            {"id": "13:1", "node_id": 13, "endpoint": 1, "name": "BSB003", "kind": "light", "available": True},
        ]

        remaps: list[tuple[str, str]] = []

        def fake_persist(old_id: str, new_id: str) -> int:
            remaps.append((old_id, new_id))
            return 2

        agent.persist_remapped_endpoint = fake_persist  # type: ignore[method-assign]
        result = agent.rematch_home_to_live_hue_node(13)
        assert result.get("ok") is True, result
        assert result.get("changed") == 4, result
        assert ("13:10", "13:96") in remaps
        assert ("13:11", "13:97") in remaps
        assert any(r.get("id") == "13:96" for r in agent._live_devices)

    print("ok: Hue rematch by name rewrites clock-like endpoints")


if __name__ == "__main__":
    main()

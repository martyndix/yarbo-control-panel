#!/usr/bin/env python3
"""Hue On/Off must prefer PartsList / same-name OnOff child over a dead parent ep."""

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
    assert agent.AGENT_VERSION == 174, agent.AGENT_VERSION

    # Same-name sibling with OnOff.
    agent._live_devices = [
        {
            "id": "13:149",
            "node_id": 13,
            "endpoint": 149,
            "name": "Unit",
            "kind": "light",
            "has_on_off": True,
        },
        {
            "id": "13:150",
            "node_id": 13,
            "endpoint": 150,
            "name": "Unit",
            "kind": "light",
            "has_on_off": True,
        },
    ]
    agent.nodes_from_disk = lambda **k: []  # type: ignore
    alt = agent.lighting_alt_endpoint(13, 149, "13:149")
    assert alt == 150, alt

    # Disk PartsList child.
    agent._live_devices = [
        {
            "id": "13:149",
            "node_id": 13,
            "endpoint": 149,
            "name": "Unit",
            "has_on_off": False,
        },
    ]
    agent.nodes_from_disk = lambda **k: [  # type: ignore
        {
            "node_id": 13,
            "attributes": {
                "0/40/1": "Signify Netherlands B.V.",
                "0/40/3": "BSB003",
                "149/57/5": "Unit",
                "149/29/3": [151],
                "151/6/0": False,
                "151/57/5": "BSB003 151",
            },
        }
    ]
    alt2 = agent.lighting_alt_endpoint(13, 149, "13:149")
    assert alt2 == 151, alt2

    # Brief disk cache — Hue Bridge fabric is large.
    spec2 = importlib.util.spec_from_file_location("matter_agent_cache", ROOT / "scripts" / "matter_agent.py")
    assert spec2 and spec2.loader
    fresh = importlib.util.module_from_spec(spec2)
    spec2.loader.exec_module(fresh)
    calls = {"n": 0}
    real_files = fresh.storage_json_files

    def counting_files():
        calls["n"] += 1
        return []

    fresh.storage_json_files = counting_files  # type: ignore
    fresh._nodes_disk_cache = None
    fresh._nodes_disk_cache_at = 0.0
    fresh.nodes_from_disk()
    fresh.nodes_from_disk()
    assert calls["n"] == 1, calls
    fresh.storage_json_files = real_files  # type: ignore

    src = (ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
    assert "Hue On/Off prefer alt endpoint" in src
    assert "Hue On/Off retry alt" in src
    assert "Hue LevelWithOnOff retry" in src
    print("ok: Hue alt endpoint + disk cache")


if __name__ == "__main__":
    main()

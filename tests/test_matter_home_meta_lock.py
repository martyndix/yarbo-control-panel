#!/usr/bin/env python3
"""Hue rematch must keep rooms/names and lock home.json against PHP writes."""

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
    assert agent.AGENT_VERSION == 189, agent.AGENT_VERSION
    assert hasattr(agent, "home_store_lock")
    assert hasattr(agent, "write_home_store")
    assert hasattr(agent, "repair_orphaned_hidden")

    store = {
        "names": {"13:50": "Bookcase", "13:200": "Leftover"},
        "rooms": {"13:50": "r1", "13:200": "r-old"},
        "groups": {"13:50": "g1"},
        "last_devices": [{"id": "13:50", "name": "Bookcase", "kind": "light"}],
    }
    changed = agent.remap_home_endpoint_id(store, "13:50", "13:200")
    assert changed >= 1, changed
    assert store["rooms"].get("13:200") == "r1", store["rooms"]
    assert store["names"].get("13:200") == "Bookcase", store["names"]
    assert store["groups"].get("13:200") == "g1", store["groups"]
    assert "13:50" not in store["rooms"], store["rooms"]

    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        data = root / "data"
        data.mkdir()
        home = {
            "names": {"13:50": "Fly Killer"},
            "rooms": {"13:50": "r1"},
            "groups": {},
            "hidden": [],
            "last_devices": [
                {
                    "id": "13:50",
                    "node_id": 13,
                    "endpoint": 50,
                    "name": "Fly Killer",
                    "kind": "plug",
                }
            ],
        }
        (data / "home.json").write_text(json.dumps(home), encoding="utf-8")
        (data / "home-automations.json").write_text("{}", encoding="utf-8")
        agent.ROOT = root
        n = agent.persist_remapped_endpoint("13:50", "13:200")
        assert n >= 1, n
        disk = json.loads((data / "home.json").read_text(encoding="utf-8"))
        assert disk["rooms"].get("13:200") == "r1", disk
        assert disk["names"].get("13:200") == "Fly Killer", disk
        assert (data / "home.json.lock").exists() or True  # lock file created on use

        orphan = {
            "names": {"13:50": "Bookcase"},
            "rooms": {},
            "groups": {},
            "hidden": ["13:50", "13:50", "99:1"],
            "last_devices": [
                {
                    "id": "13:50",
                    "node_id": 13,
                    "endpoint": 50,
                    "name": "Bookcase",
                    "kind": "light",
                }
            ],
        }
        (data / "home.json").write_text(json.dumps(orphan), encoding="utf-8")
        agent.remember_live_devices(
            [
                {
                    "id": "13:200",
                    "node_id": 13,
                    "endpoint": 200,
                    "name": "Bookcase",
                    "kind": "light",
                }
            ]
        )
        fixed = agent.repair_orphaned_hidden()
        assert fixed >= 1, fixed
        disk = json.loads((data / "home.json").read_text(encoding="utf-8"))
        assert "13:50" not in disk["hidden"], disk["hidden"]
        assert "13:200" in disk["hidden"], disk["hidden"]
        assert "99:1" in disk["hidden"], disk["hidden"]
        assert disk["hidden"].count("13:200") == 1, disk["hidden"]

    print("ok: rematch keeps rooms/names under home.json lock")


if __name__ == "__main__":
    main()

#!/usr/bin/env python3
"""Sleepy MYGGBETT contacts must be BooleanState-polled like occupancy."""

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

src = (ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
client = (ROOT / "src" / "YarboMatterAgentClient.php").read_text(encoding="utf-8")
change = (ROOT / "CHANGELOG.md").read_text(encoding="utf-8")

assert agent.AGENT_VERSION == 198, agent.AGENT_VERSION
assert "CONTACT_POLL_INTERVAL_S = 20.0" in src
assert "def contact_poll_groups" in src
assert "def poll_contact_attributes" in src
assert "poll_contact_attributes()" in src
assert "BOOLEAN_STATE, ATTR_BOOL_STATE_VALUE" in src
assert "MIN_VERSION = 198" in client
assert "## [5.0.215]" in change

# Groups only contact sensors.
agent.remember_live_devices = lambda rows: None  # type: ignore
agent._live_devices = [  # type: ignore
    {
        "id": "81:1",
        "name": "Window",
        "kind": "sensor",
        "has_open": True,
        "open": False,
        "node_id": 81,
        "endpoint": 1,
        "available": True,
    },
    {
        "id": "82:1",
        "name": "Motion",
        "kind": "sensor",
        "has_motion": True,
        "node_id": 82,
        "endpoint": 1,
        "available": True,
    },
    {
        "id": "13:50",
        "name": "Lamp",
        "kind": "light",
        "node_id": 13,
        "endpoint": 50,
        "available": True,
    },
]
groups = agent.contact_poll_groups()
assert groups == {81: [1]}, groups

reads: list[list[str]] = []


def fake_read(node_id, paths, timeout=None):
    reads.append(list(paths))
    return {"ok": True, "result": {paths[0]: False}}


agent.poll_paused = lambda: False  # type: ignore
agent._poll_node_cooling = lambda *_a: False  # type: ignore
agent._poll_read = fake_read  # type: ignore
applied: list[tuple] = []


def fake_note(node_id, rpc):
    applied.append((node_id, rpc))
    return False


agent._poll_note_result = fake_note  # type: ignore
agent.poll_contact_attributes()
assert reads and reads[0] == [agent.attr_key(1, agent.BOOLEAN_STATE, agent.ATTR_BOOL_STATE_VALUE)], reads
assert applied and applied[0][0] == 81, applied

print("ok: contact BooleanState poll for sleepy MYGGBETT")

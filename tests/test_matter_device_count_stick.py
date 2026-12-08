#!/usr/bin/env python3
"""Partial Hue get_nodes must not shrink the live device count."""

from __future__ import annotations

import importlib.util
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location(
    "matter_agent", ROOT / "scripts" / "matter_agent.py"
)
assert spec and spec.loader
agent = importlib.util.module_from_spec(spec)
sys.modules["matter_agent"] = agent
spec.loader.exec_module(agent)

assert agent.AGENT_VERSION == 200, agent.AGENT_VERSION
client = (ROOT / "src" / "YarboMatterAgentClient.php").read_text(encoding="utf-8")
change = (ROOT / "CHANGELOG.md").read_text(encoding="utf-8")
app_js = (ROOT / "public" / "assets" / "app.js").read_text(encoding="utf-8")
home = (ROOT / "src" / "YarboHome.php").read_text(encoding="utf-8")
assert "MIN_VERSION = 200" in client
assert "## [5.0.218]" in change
assert "hiddenN" in app_js and "${hiddenN} hidden" in app_js
assert "unionDeviceLists($remembered, $fromDisk)" in home
assert "floor($prevN * 0.85)" in home or "floor(count($existing) * 0.85)" in home


def _row(nid: int, ep: int, name: str) -> dict:
    return {
        "id": f"{nid}:{ep}",
        "node_id": nid,
        "endpoint": ep,
        "name": name,
        "kind": "light",
        "vendor": "Signify Netherlands B.V.",
        "product": "Hue Bridge",
        "source": "Hue Bridge",
        "bridge": True,
        "on": False,
        "available": True,
        "has_on_off": True,
    }


# Seed a rich Bridge list (~20 lights).
rich = [_row(13, ep, f"Light {ep}") for ep in range(1, 21)]
agent._live_devices = []
agent.remember_live_devices(rich)
assert len(agent.current_live_devices()) == 20

# Thin snapshot keeps only 10 of those endpoints (busy Bridge / incomplete attrs).
thin = [_row(13, ep, f"Light {ep}") for ep in range(1, 11)]
agent.remember_live_devices(thin)
kept = {str(r.get("id")) for r in agent.current_live_devices()}
assert len(kept) == 20, kept
for ep in range(1, 21):
    assert f"13:{ep}" in kept

# Full interview that remaps endpoints can still drop old ids when counts hold up.
remapped = [_row(13, ep, f"Light {ep}") for ep in range(100, 120)]
agent.remember_live_devices(remapped)
kept2 = {str(r.get("id")) for r in agent.current_live_devices()}
assert len(kept2) == 20, kept2
assert "13:1" not in kept2
assert "13:100" in kept2

# Node gone from fabric: drop its previous rows.
other = [_row(40, 1, "Mill")]
agent.remember_live_devices(other)
kept3 = {str(r.get("id")) for r in agent.current_live_devices()}
assert kept3 == {"40:1"}, kept3

print("ok: Matter live device count sticks across thin Hue snapshots")

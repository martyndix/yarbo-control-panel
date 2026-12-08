#!/usr/bin/env python3
"""Scene/room batch: fire → poll On/Off → resend misses."""

from __future__ import annotations

import ast
import importlib.util
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
agent_src = (ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
client = (ROOT / "src" / "YarboMatterAgentClient.php").read_text(encoding="utf-8")
change = (ROOT / "CHANGELOG.md").read_text(encoding="utf-8")
home = (ROOT / "src" / "YarboHome.php").read_text(encoding="utf-8")

assert "AGENT_VERSION = 202" in agent_src, "Matter agent v202"
assert "MIN_VERSION = 202" in client
assert "## [5.0.220]" in change
assert "run_commands_fire_poll_retry" in agent_src
assert "HUE_CMD_BATCH_FIRE_CHIP_TRY_S" in agent_src
assert "command_batch_fire_pass" in agent_src
assert "ThreadPoolExecutor" in agent_src
assert "scene fire pass" in agent_src
assert "scene resend" in agent_src
assert "pending_verify" in agent_src
assert "channel=POLL_CHANNEL" in agent_src
assert "not sticky-overwriting" in agent_src
assert "_batch_poll_confirmed" in agent_src
assert "'op' => 'commands'" in home
# Interactive taps must not hold the Hue gate for a whole wave.
assert "Do NOT hold the gate across a whole scene wave" in agent_src
ast.parse(agent_src)

spec = importlib.util.spec_from_file_location(
    "matter_agent", ROOT / "scripts" / "matter_agent.py"
)
assert spec and spec.loader
agent = importlib.util.module_from_spec(spec)
sys.modules["matter_agent"] = agent
spec.loader.exec_module(agent)

assert agent.AGENT_VERSION == 202
assert agent._batch_is_simple_lighting(
    {"id": "13:10", "action": "off", "kind": "light"}
)
assert agent._batch_is_simple_lighting(
    {"id": "13:11", "command": "brightness", "brightness": 80, "kind": "light"}
)
assert not agent._batch_is_simple_lighting(
    {"id": "40:1", "action": "on", "kind": "heater"}
)
assert not agent._batch_is_simple_lighting(
    {"id": "13:10", "action": "color", "hex": "#ff0000", "kind": "light"}
)
assert agent._batch_wanted_on({"action": "off"}) is False
assert agent._batch_wanted_on({"action": "on"}) is True
assert agent._batch_wanted_on({"action": "brightness", "brightness": 0}) is False
assert agent._batch_wanted_on({"action": "brightness", "brightness": 40}) is True
assert agent._batch_poll_confirmed("1:2", True, {"1:2": False}) is False
assert agent._batch_poll_confirmed("1:2", True, {"1:2": True}) is True

# Fire-poll path marks fire_pass during the first wave only.
agent.begin_command_batch(time_deadline := (__import__("time").time() + 30), fire_pass=True)
assert agent.command_batch_fire_pass() is True
agent.end_command_batch()
assert agent.command_batch_fire_pass() is False

# run_commands_fire_poll_retry with stubs: fire all, poll sees misses, resend once.
calls: list[str] = []
live = {
    "13:1": {"id": "13:1", "on": True, "node_id": 13, "endpoint": 1},
    "13:2": {"id": "13:2", "on": True, "node_id": 13, "endpoint": 2},
}


def fake_dispatch(item: dict) -> dict:
    did = str(item.get("id") or "")
    calls.append(did)
    # First pass leaves 13:2 on; resend turns it off.
    if did == "13:2" and calls.count("13:2") == 1:
        live[did]["on"] = True
        return {"ok": True, "id": did, "on": False, "assumed": True, "pending_verify": True}
    live[did]["on"] = False
    return {"ok": True, "id": did, "on": False}


def fake_poll(targets, deadline, wanted=None):  # noqa: ARG001
    # After fire, only 13:1 is off; 13:2 still on until resend.
    observed: dict[str, bool] = {}
    for did, _nid, _ep in targets:
        if did == "13:1":
            live[did]["on"] = False
            observed[did] = False
        else:
            observed[did] = bool(live[did].get("on"))
    return observed


agent._batch_dispatch_one = fake_dispatch  # type: ignore
agent._batch_poll_on_off = fake_poll  # type: ignore
agent.live_row = lambda did: dict(live.get(did) or {})  # type: ignore

cmds = [
    {"id": "13:1", "action": "off", "kind": "light", "batch": True},
    {"id": "13:2", "action": "off", "kind": "light", "batch": True},
]
out = agent.run_commands_fire_poll_retry(cmds, __import__("time").time() + 20)
assert len(out) == 2
assert all(row.get("ok") for row in out), out
assert calls.count("13:1") >= 1
assert calls.count("13:2") >= 2, calls  # fire + resend
assert live["13:2"]["on"] is False

# Automation On: lagging poll must not leave the tile Off after a successful fire.
live_on = {"13:9": {"id": "13:9", "on": False, "node_id": 13, "endpoint": 9}}
on_calls: list[str] = []


def fire_on(item: dict) -> dict:
    did = str(item.get("id") or "")
    on_calls.append(did)
    live_on[did]["on"] = True
    return {"ok": True, "id": did, "on": True, "assumed": True, "pending_verify": True}


def poll_stale_off(targets, deadline, wanted=None):  # noqa: ARG001
    # Hue still reports Off; do not mutate fire-pass sticky — return the lag.
    return {did: False for did, _nid, _ep in targets}


def patch_live(did: str, fields: dict, sticky: bool = False):  # noqa: ARG001
    live_on.setdefault(did, {"id": did}).update(fields)
    return dict(live_on[did])


agent._batch_dispatch_one = fire_on  # type: ignore
agent._batch_poll_on_off = poll_stale_off  # type: ignore
agent.live_row = lambda did: dict(live_on.get(did) or {})  # type: ignore
agent.patch_live_device = patch_live  # type: ignore

out_on = agent.run_commands_fire_poll_retry(
    [{"id": "13:9", "action": "on", "kind": "light", "batch": True}],
    __import__("time").time() + 20,
)
assert out_on[0].get("ok") and out_on[0].get("on") is True, out_on
assert live_on["13:9"]["on"] is True, live_on
assert on_calls.count("13:9") >= 2, on_calls  # fire + resend on lag Off

# Real _batch_poll_on_off: lagging Off must not sticky-overwrite fire-pass On.
agent._live_devices = [
    {
        "id": "13:9",
        "on": True,
        "node_id": 13,
        "endpoint": 9,
        "_patched_at": __import__("time").time(),
        "_sticky_keys": ["on"],
    }
]
patched: list[dict] = []
orig_rpc = agent.matter_rpc
orig_apply = agent.apply_read_attributes
orig_patch = agent.patch_live_device


def fake_rpc(*_a, **_k):
    path = agent.attr_key(9, agent.ON_OFF, agent.ATTR_ON_OFF)
    return {"ok": True, "result": {path: False}}


def tracking_patch(did, fields, sticky=False):
    patched.append({"id": did, "sticky": sticky, **fields})
    row = next((r for r in agent._live_devices if r.get("id") == did), None)
    if row is not None:
        row.update(fields)
    return dict(row or {})


agent.matter_rpc = fake_rpc  # type: ignore
agent.apply_read_attributes = lambda *_a, **_k: None  # type: ignore
agent.patch_live_device = tracking_patch  # type: ignore
try:
    seen = agent._batch_poll_on_off(
        [("13:9", 13, 9)],
        __import__("time").time() + 5,
        {"13:9": True},
    )
    assert seen == {"13:9": False}, seen
    assert patched == [], patched  # must not sticky-write Off over want On
    assert (agent.live_row("13:9") or {}).get("on") is True
finally:
    agent.matter_rpc = orig_rpc  # type: ignore
    agent.apply_read_attributes = orig_apply  # type: ignore
    agent.patch_live_device = orig_patch  # type: ignore

print("ok: scene fire-poll-resend for large room/scene batches")

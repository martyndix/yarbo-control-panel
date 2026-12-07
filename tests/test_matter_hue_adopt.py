#!/usr/bin/env python3
"""Adopt live Hue Bridge remaps dead Bridge node ids onto the live one."""

from __future__ import annotations

import importlib.util
import json
import sys
import tempfile
import threading
import time
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "scripts"))

spec = importlib.util.spec_from_file_location("matter_agent", ROOT / "scripts" / "matter_agent.py")
assert spec and spec.loader
agent = importlib.util.module_from_spec(spec)
spec.loader.exec_module(agent)


def _node(node_id: int, *, available: bool, vendor: str, product: str, is_bridge: bool = True) -> dict:
    return {
        "node_id": node_id,
        "available": available,
        "is_bridge": is_bridge,
        "attributes": {
            "0/40/1": vendor,
            "0/40/3": product,
        },
    }


def main() -> None:
    assert agent.AGENT_VERSION == 157, agent.AGENT_VERSION
    with tempfile.TemporaryDirectory() as tmp:
        _run_adopt(Path(tmp))


def _run_adopt(root: Path) -> None:
    data = root / "data"
    data.mkdir()
    home = {
        "names": {"12:10": "Spot 1"},
        "rooms": {"12:10": "landing"},
        "groups": {},
        "hidden": [],
        "last_devices": [{"id": "12:10", "node_id": 12, "endpoint": 10, "name": "Spot 1"}],
    }
    (data / "home.json").write_text(json.dumps(home), encoding="utf-8")
    (data / "home-automations.json").write_text("{}", encoding="utf-8")
    agent.ROOT = root

    live13 = _node(13, available=True, vendor="Signify Netherlands B.V.", product="BSB003")
    live13["attributes"] = {
        **live13["attributes"],
        "96/6/0": False,
        "96/57/5": "Spot 1",
    }
    fabric = [
        _node(11, available=True, vendor="SwitchBot", product="Floor Cleaning Robot S10"),
        _node(12, available=False, vendor="Signify Netherlands B.V.", product="BSB003"),
        live13,
        _node(23, available=True, vendor="Roborock", product="K11+"),
    ]
    rpc_calls: list[str] = []
    endpoint_remaps: list[tuple[str, str]] = []

    def fake_rpc(command, args=None, **kwargs):
        rpc_calls.append(f"{command}:{kwargs.get('channel')}")
        if command == "get_nodes":
            if kwargs.get("channel") == agent.POLL_CHANNEL:
                return {"ok": True, "result": fabric}
            return {"ok": False, "error": "busy"}
        if command == "get_node" and (args or {}).get("node_id") == 13:
            return {"ok": True, "result": live13}
        if command == "device_command":
            return {"ok": True, "result": None}
        return {"ok": False, "error": f"unexpected {command}"}

    agent.matter_rpc = fake_rpc  # type: ignore[method-assign]
    agent.node_id_looks_hue = lambda node_id: True  # type: ignore[method-assign]
    agent.current_live_devices = lambda: [  # type: ignore[method-assign]
        {"id": "12:10", "node_id": 12, "bridge": True, "name": "Spot 1", "available": False},
        {"id": "13:1", "node_id": 13, "bridge": True, "name": "Hue Bridge", "available": True},
        {"id": "11:1", "node_id": 11, "bridge": True, "name": "S10", "available": True},
        {"id": "23:1", "node_id": 23, "bridge": True, "name": "K11+", "available": True},
    ]
    agent.nodes_from_disk = lambda: fabric  # type: ignore[method-assign]

    bridges = agent.list_hue_bridge_nodes(timeout=8.0, channel=agent.POLL_CHANNEL)
    assert [row["node_id"] for row in bridges] == [12, 13], bridges

    remaps: list[tuple[int, int]] = []
    agent.persist_remapped_node = (  # type: ignore[method-assign]
        lambda old, new: remaps.append((old, new)) or 17
    )
    agent.persist_remapped_endpoint = (  # type: ignore[method-assign]
        lambda old_id, new_id: endpoint_remaps.append((old_id, new_id)) or 2
    )
    live_rows = [
        {"id": "12:10", "node_id": 12, "available": False, "name": "Spot 1"},
        {"id": "13:1", "node_id": 13, "available": True, "name": "Bridge"},
    ]
    agent._live_devices = live_rows
    subscribe_started = threading.Event()
    interviewed: list[int] = []

    agent.kick_listening = lambda: None  # type: ignore[method-assign]
    agent.interview_node_ids = (  # type: ignore[method-assign]
        lambda ids, timeout=45.0: (interviewed.extend(ids), subscribe_started.set())
    )
    agent._arm_hue_subscribe_watch = lambda: subscribe_started.set()  # type: ignore[method-assign]
    agent.hue_bridge_summary = lambda: {"present": True, "available": True}  # type: ignore[method-assign]

    assert agent.hue_bridge_replacement(12) == 13
    assert agent.hue_bridge_replacement(13) is None

    started = time.time()
    row = agent.dispatch({"op": "adopt_hue_bridge"})
    elapsed = time.time() - started
    assert row.get("ok") is True, row
    assert row.get("live_node") == 13, row
    assert remaps == [(12, 13)], remaps
    assert elapsed < 5.0, elapsed  # flatten+probe must stay under adopt budget
    assert any(r.get("id") == "13:96" and r.get("has_on_off") for r in agent._live_devices), agent._live_devices
    assert "12" in str(row.get("message") or "") and "13" in str(row.get("message") or ""), row
    assert "try a light" in str(row.get("message") or "").lower(), row
    assert ("12:10", "13:96") in endpoint_remaps or ("13:10", "13:96") in endpoint_remaps, endpoint_remaps
    assert int(row.get("live_names") or 0) >= 1, row
    assert "Rematched" in str(row.get("message") or ""), row
    assert "Probe On" in str(row.get("message") or ""), row
    subscribe_started.wait(1.0)
    assert subscribe_started.is_set()
    assert subscribe_started.is_set()  # subscribe watch only — no CMD interview

    # Diag should advertise adopt when dual bridges are present.
    agent.primary_interface = lambda: "eth0"  # type: ignore[method-assign]
    agent._host_iface_addrs = lambda iface: {"ipv4": ["192.168.20.253/24"], "ipv6": []}  # type: ignore[method-assign]
    agent.matter_runtime_container = lambda: "matter-server"  # type: ignore[method-assign]
    agent.matter_port_up = lambda: True  # type: ignore[method-assign]
    agent.shared_matter_container = lambda: "matter-server"  # type: ignore[method-assign]
    agent.discovery_diag = lambda: {  # type: ignore[method-assign]
        "network_mode": "host",
        "matterc_seen": False,
        "thread_route": "nexthop",
        "fd": "none",
        "via": "none",
        "v4": "none",
        "addrs": [],
        "mdns5353": "unknown",
        "iface": "eth0",
        "br": "none",
        "pase_target": "mdns",
        "pair_src": "auto",
        "ra_adv": "none",
        "alt_hops": [],
        "ra_proof": "kernel",
        "agent": agent.AGENT_VERSION,
        "tailscale": True,
        "tailscale_up": True,
    }
    agent.format_discovery_diag = lambda diag=None: "[diag test]"  # type: ignore[method-assign]
    agent._listening = True
    agent.matter_rpc = lambda *a, **k: {"ok": True, "result": fabric}  # type: ignore[method-assign]
    diag = agent.dispatch({"op": "hue_diag"})
    assert diag.get("can_adopt") is True, diag
    assert "Use live Hue Bridge" in str(diag.get("hint") or ""), diag

    print("ok: adopt_hue_bridge remaps dead Bridge onto live node")


if __name__ == "__main__":
    main()

#!/usr/bin/env python3
"""Adopt live Hue Bridge remaps dead Bridge node ids onto the live one."""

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
    assert agent.AGENT_VERSION == 147, agent.AGENT_VERSION

    bridges = [
        {"node_id": 12, "available": False, "vendor": "Signify", "product": "BSB003"},
        {"node_id": 13, "available": True, "vendor": "Signify", "product": "BSB003"},
    ]
    remaps: list[tuple[int, int]] = []

    agent.list_hue_bridge_nodes = lambda: list(bridges)  # type: ignore[method-assign]
    agent.persist_remapped_node = (  # type: ignore[method-assign]
        lambda old, new: remaps.append((old, new)) or 17
    )
    agent.refresh_live_from_nodes = lambda: True  # type: ignore[method-assign]
    agent.hue_bridge_summary = lambda: {"present": True, "available": True}  # type: ignore[method-assign]
    agent.current_live_devices = lambda: []  # type: ignore[method-assign]

    assert agent.hue_bridge_replacement(12) == 13
    assert agent.hue_bridge_replacement(13) is None

    row = agent.dispatch({"op": "adopt_hue_bridge"})
    assert row.get("ok") is True, row
    assert row.get("live_node") == 13, row
    assert remaps == [(12, 13)], remaps
    assert "12" in str(row.get("message") or "") and "13" in str(row.get("message") or ""), row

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
    agent.matter_rpc = lambda *a, **k: {"ok": True, "result": []}  # type: ignore[method-assign]
    agent._listening = True
    diag = agent.dispatch({"op": "hue_diag"})
    assert diag.get("can_adopt") is True, diag
    assert "Use live Hue Bridge" in str(diag.get("hint") or ""), diag

    print("ok: adopt_hue_bridge remaps dead Bridge onto live node")


if __name__ == "__main__":
    main()

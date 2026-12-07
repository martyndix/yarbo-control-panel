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
    assert agent.AGENT_VERSION == 149, agent.AGENT_VERSION

    # Vacuums / robots often have is_bridge or multi-endpoint bridge=True live rows.
    # They must not count as Hue Bridges for adopt (that caused live=3, dead=1).
    fabric = [
        _node(11, available=True, vendor="SwitchBot", product="Floor Cleaning Robot S10"),
        _node(12, available=False, vendor="Signify Netherlands B.V.", product="BSB003"),
        _node(13, available=True, vendor="Signify Netherlands B.V.", product="BSB003"),
        _node(23, available=True, vendor="Roborock", product="K11+"),
    ]

    def fake_rpc(command, args=None, **kwargs):
        if command == "get_nodes":
            return {"ok": True, "result": fabric}
        return {"ok": False, "error": f"unexpected {command}"}

    agent.matter_rpc = fake_rpc  # type: ignore[method-assign]
    agent.node_id_looks_hue = lambda node_id: True  # type: ignore[method-assign]
    agent.current_live_devices = lambda: [  # type: ignore[method-assign]
        {"id": "11:1", "node_id": 11, "bridge": True, "name": "S10"},
        {"id": "23:1", "node_id": 23, "bridge": True, "name": "K11+"},
    ]

    bridges = agent.list_hue_bridge_nodes()
    assert [row["node_id"] for row in bridges] == [12, 13], bridges
    assert agent._node_looks_hue_bridge_row(fabric[0]) is False
    assert agent._node_looks_hue_bridge_row(fabric[3]) is False
    assert agent._node_looks_hue_bridge_row(fabric[1]) is True
    assert agent._node_looks_hue_bridge_row(fabric[2]) is True

    remaps: list[tuple[int, int]] = []
    agent.persist_remapped_node = (  # type: ignore[method-assign]
        lambda old, new: remaps.append((old, new)) or 17
    )
    agent.refresh_live_from_nodes = lambda: True  # type: ignore[method-assign]
    agent.hue_bridge_summary = lambda: {"present": True, "available": True}  # type: ignore[method-assign]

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
    agent._listening = True
    diag = agent.dispatch({"op": "hue_diag"})
    assert diag.get("can_adopt") is True, diag
    assert "Use live Hue Bridge" in str(diag.get("hint") or ""), diag
    text = str(diag.get("text") or "")
    assert "node 12" in text and "node 13" in text, text
    bridge_line = next((ln for ln in text.splitlines() if ln.startswith("hue_bridges ")), "")
    assert "BSB003" in bridge_line, bridge_line
    assert "Floor Cleaning Robot" not in bridge_line, bridge_line
    assert "K11" not in bridge_line, bridge_line

    print("ok: adopt_hue_bridge remaps dead Bridge onto live node")


if __name__ == "__main__":
    main()

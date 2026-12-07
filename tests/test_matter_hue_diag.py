#!/usr/bin/env python3
"""Hue Matter diag must return CLI text with subnet / bridge fields."""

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

    agent.primary_interface = lambda: "eth0"  # type: ignore[method-assign]
    agent._host_iface_addrs = lambda iface: {  # type: ignore[method-assign]
        "ipv4": ["192.168.1.10/24"],
        "ipv6": ["fe80::1/64", "fd11:2222:3333:1::10/64"],
    }
    agent.matter_runtime_container = lambda: "yarbo-matter-server"  # type: ignore[method-assign]
    agent.matter_port_up = lambda: True  # type: ignore[method-assign]
    agent.shared_matter_container = lambda: None  # type: ignore[method-assign]
    agent.hue_bridge_summary = lambda: {  # type: ignore[method-assign]
        "present": True,
        "available": False,
        "device_count": 155,
        "unavailable_count": 155,
        "node_ids": [9],
        "last_restart_ok": True,
        "last_restart_error": "Hue still subscribing — leave Home open",
        "reload_cooldown_s": 0,
        "subscribe_watch_s": 120,
    }
    agent.discovery_diag = lambda: {  # type: ignore[method-assign]
        "network_mode": "host",
        "matterc_seen": True,
        "thread_route": "fd11:2222:3333:1::/64",
        "fd": "fd11:2222:3333:1::/64",
        "via": "fe80::bridge",
        "v4": "192.168.1.50",
        "addrs": ["fd11:2222:3333:1::50"],
        "mdns5353": "free",
        "iface": "eth0",
        "br": "none",
        "pase_target": "mdns",
        "pair_src": "auto",
        "ra_adv": "none",
        "alt_hops": [],
        "ra_proof": "kernel",
        "agent": agent.AGENT_VERSION,
        "tailscale": False,
    }
    agent.format_discovery_diag = lambda diag=None: "[diag test]"  # type: ignore[method-assign]

    def fake_rpc(command, args=None, timeout=20.0, channel="cmd", listen=True, retries=2):
        if command == "get_nodes":
            return {
                "ok": True,
                "result": [
                    {
                        "node_id": 9,
                        "available": False,
                        "is_bridge": True,
                        "attributes": {
                            "0/40/1": "Signify Netherlands B.V.",
                            "0/40/3": "Hue Bridge",
                        },
                        "addresses": ["192.168.1.50", "fd11:2222:3333:1::50"],
                    },
                    {
                        "node_id": 4,
                        "available": True,
                        "attributes": {
                            "0/40/1": "IKEA of Sweden",
                            "0/40/3": "TRADFRI bulb",
                        },
                        "addresses": ["fd11:2222:3333:1::44"],
                    },
                ],
            }
        return {"ok": False, "error": "no"}

    agent.matter_rpc = fake_rpc  # type: ignore[method-assign]

    kicked: list[tuple[int, list[int], str]] = []

    def fake_ready(live_id, *, also_from_nodes=None, reason="hue-ready"):
        kicked.append((int(live_id), list(also_from_nodes or []), str(reason)))
        return True

    agent.start_background_hue_bridge_ready = fake_ready  # type: ignore[method-assign]
    agent.kick_listening = lambda: None  # type: ignore[method-assign]
    agent.list_hue_bridge_nodes = lambda *a, **k: [  # type: ignore[method-assign]
        {
            "node_id": 12,
            "available": False,
            "product": "BSB003",
            "attributes": {"0/40/1": "Signify Netherlands B.V.", "0/40/3": "BSB003"},
        },
        {
            "node_id": 13,
            "available": True,
            "product": "BSB003",
            "attributes": {"0/40/1": "Signify Netherlands B.V.", "0/40/3": "BSB003"},
        },
    ]
    agent.home_matter_node_ids = lambda: [13]  # type: ignore[method-assign]
    agent._listening = False

    row = agent.dispatch({"op": "hue_diag"})
    assert row.get("ok") is True, row
    text = str(row.get("text") or "")
    assert "matter agent v171" in text, text
    assert "192.168.1.10/24" in text, text
    assert "hue " in text and "node 9" in text, text
    assert "subnet_hit" in text and "192.168.1.50" in text, text
    assert "hint:" in text, text
    assert "hue_ready=started" in text, text
    assert "Home already targets the live Bridge" in text, text
    assert kicked and kicked[0][0] == 13 and kicked[0][2] == "hue-diag", kicked
    assert hasattr(agent, "home_matter_node_ids")
    assert hasattr(agent, "hue_bridge_replacement_fast")
    print("ok: hue_diag reports subnets and kicks Hue ready")


if __name__ == "__main__":
    main()

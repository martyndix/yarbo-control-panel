#!/usr/bin/env python3
"""Lymow Cognito clients are region-specific (ResourceNotFoundException otherwise)."""

from __future__ import annotations

import importlib.util
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
BRIDGE = ROOT / "scripts" / "lymow_bridge.py"


def fail(message: str) -> None:
    raise SystemExit(message)


def load_bridge():
    spec = importlib.util.spec_from_file_location("lymow_bridge", BRIDGE)
    if spec is None or spec.loader is None:
        fail("cannot load lymow_bridge.py")
    mod = importlib.util.module_from_spec(spec)
    # Avoid running CLI main; module only defines helpers at import.
    sys.modules["lymow_bridge"] = mod
    spec.loader.exec_module(mod)
    return mod


def test_per_region_client_ids() -> None:
    bridge = load_bridge()
    cfg = bridge.REGION_CONFIG
    expected = {
        "eu-west-1": "3h1sqv3hishjiofbv8giskjgb0",
        "us-east-2": "3ftv5jumkv375hic8dpdqodj8n",
        "ap-southeast-2": "2ch3nqqr0usf5sadvcrj2hp6ll",
        "ap-east-1": "46mirppdlu6mrbjd5bkiil0n20",
    }
    for region, client_id in expected.items():
        got = (cfg.get(region) or {}).get("client_id")
        if got != client_id:
            fail(f"{region} client_id: got {got!r}, want {client_id!r}")
        pool = (cfg.get(region) or {}).get("user_pool_id")
        if not pool or not str(pool).startswith(region + "_"):
            fail(f"{region} missing user_pool_id matching region: {pool!r}")
    ids = [cfg[r]["client_id"] for r in bridge.REGIONS]
    if len(set(ids)) != len(ids):
        fail("each region must use a distinct Cognito app client id")


def test_region_try_order() -> None:
    bridge = load_bridge()
    if bridge.region_try_order("eu-west-1", allow_fallback=False) != ["eu-west-1"]:
        fail("explicit Europe must not fall through to other Cognito pools")
    auto = bridge.region_try_order("auto", allow_fallback=True)
    if auto != list(bridge.REGIONS):
        fail(f"auto order drifted: {auto}")
    preferred = bridge.region_try_order("us-east-2", allow_fallback=True)
    if preferred[0] != "us-east-2" or set(preferred) != set(bridge.REGIONS):
        fail(f"preferred+fallback order wrong: {preferred}")


def test_auth_error_hints_region() -> None:
    bridge = load_bridge()
    msg = bridge._auth_error_message(
        RuntimeError(
            'HTTP 400: {"__type":"ResourceNotFoundException",'
            '"message":"User pool client 3h1sqv3hishjiofbv8giskjgb0 does not exist."}'
        ),
        "ap-southeast-2",
    )
    if "ap-southeast-2" not in msg or "Region" not in msg:
        fail(f"ResourceNotFound should name region and Region setting: {msg}")


def main() -> None:
    test_per_region_client_ids()
    test_region_try_order()
    test_auth_error_hints_region()
    print("ok")


if __name__ == "__main__":
    main()

#!/usr/bin/env python3
"""Lymow Settings login must not block on a long MQTT wait (PHP helper timeout)."""

from __future__ import annotations

import importlib.util
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]


def fail(message: str) -> None:
    raise SystemExit(message)


def load_bridge():
    path = ROOT / "scripts" / "lymow_bridge.py"
    spec = importlib.util.spec_from_file_location("lymow_bridge_login", path)
    if spec is None or spec.loader is None:
        fail("cannot load lymow_bridge.py")
    mod = importlib.util.module_from_spec(spec)
    sys.modules["lymow_bridge_login"] = mod
    spec.loader.exec_module(mod)
    return mod


def main() -> None:
    bridge = load_bridge()
    src = (ROOT / "scripts" / "lymow_bridge.py").read_text(encoding="utf-8")
    if "collect_live_state(config, str(bundle[\"thing\"]), 35.0)" in src:
        fail("cmd_login still waits 35s for MQTT during Sign in")
    if "collect_live_state(config, str(bundle[\"thing\"]), 8.0)" not in src:
        fail("cmd_login should use a short MQTT wait")
    msg = bridge._login_error_message(
        RuntimeError('HTTP 400: {"__type":"NotAuthorizedException","message":"Incorrect username or password."}')
    )
    if "Apple" not in msg or "password" not in msg.lower():
        fail(f"NotAuthorized should hint Apple/password: {msg}")
    php = (ROOT / "src" / "YarboLymow.php").read_text(encoding="utf-8")
    if "runBridge(['login'], 70.0)" in php or 'runBridge(["login"], 70.0)' in php:
        fail("PHP login timeout still 70s")
    if "100.0" not in php:
        fail("PHP login timeout should be raised")
    change = (ROOT / "CHANGELOG.md").read_text(encoding="utf-8")
    if "## [5.0.231]" not in change:
        fail("changelog 5.0.231 missing")
    print("ok")


if __name__ == "__main__":
    main()

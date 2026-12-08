#!/usr/bin/env python3
"""Hue device_command must not reset CMD on timeout (quiet retry needs the session)."""

from __future__ import annotations

import ast
import pathlib
import sys

ROOT = pathlib.Path(__file__).resolve().parents[1]
agent = (ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
client = (ROOT / "src" / "YarboMatterAgentClient.php").read_text(encoding="utf-8")
change = (ROOT / "CHANGELOG.md").read_text(encoding="utf-8")


def assert_true(ok: bool, message: str) -> None:
    if not ok:
        print(message, file=sys.stderr)
        raise SystemExit(1)


assert_true("AGENT_VERSION = 196" in agent, "Matter agent v195")
assert_true("MIN_VERSION = 196" in client, "PHP min agent 196")
assert_true("reset_on_timeout: bool = True" in agent, "matter_rpc reset_on_timeout flag")
assert_true("reset_on_timeout=not hue" in agent, "Hue device_command keeps CMD on timeout")
assert_true("HUE_CMD_CHIP_TRY_S = 7.0" in agent, "longer Hue CHIP try")
assert_true("HUE_CMD_PHP_BUDGET_S = 14.0" in agent, "longer Hue PHP budget")
assert_true("## [5.0.213]" in change, "changelog 5.0.213")
assert_true("cold reconnect" in agent or "reset_on_timeout=False" in agent or "Keep CMD up" in agent, "comment explains no-reset")

ast.parse(agent)
print("ok: Hue On/Off keeps CMD session across timeout retry")

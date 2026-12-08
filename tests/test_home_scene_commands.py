#!/usr/bin/env python3
"""Scene batch command path: Hue gate hold, no extra On, overlap non-Hue."""

from __future__ import annotations

import ast
import pathlib
import sys

ROOT = pathlib.Path(__file__).resolve().parents[1]
agent = (ROOT / "scripts" / "matter_agent.py").read_text(encoding="utf-8")
home = (ROOT / "src" / "YarboHome.php").read_text(encoding="utf-8")
client = (ROOT / "src" / "YarboMatterAgentClient.php").read_text(encoding="utf-8")
change = (ROOT / "CHANGELOG.md").read_text(encoding="utf-8")


def assert_true(ok: bool, message: str) -> None:
    if not ok:
        print(message, file=sys.stderr)
        raise SystemExit(1)


assert_true("AGENT_VERSION = 191" in agent, "Matter agent v191")
assert_true("MIN_VERSION = 191" in client, "PHP min agent 191")
assert_true("HUE_CMD_BATCH_CHIP_TRY_S = 2.0" in agent, "shorter batch CHIP try")
assert_true("command_batch_held_gates" in agent, "batch holds Hue gates")
assert_true("held_gates" in agent, "held_gates on batch ctx")
assert_true("ThreadPoolExecutor" in agent, "non-Hue overlap pool")
assert_true("take_slot = not (hue and in_batch)" in agent, "batch Hue skips COMMAND_SLOTS")
assert_true("if on and not hue_bright:" in agent, "Hue brightness skips bare On")
assert_true("array_chunk($matter, 48)" in home, "PHP scene wave fits 40 lights")
assert_true("## [5.0.206]" in change, "changelog 5.0.206")

# Smoke: agent source still parses.
ast.parse(agent)
print("ok: scene commands batch pace v191")

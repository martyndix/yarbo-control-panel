#!/usr/bin/env python3
"""Scene batch command path: fire-poll-resend; no whole-wave Hue gate hold."""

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


assert_true("AGENT_VERSION = 204" in agent, "Matter agent v200")
assert_true("MIN_VERSION = 204" in client, "PHP min agent 200")
assert_true("HUE_CMD_BATCH_CHIP_TRY_S = 3.0" in agent, "batch CHIP try 3s")
assert_true("HUE_CMD_BATCH_FIRE_CHIP_TRY_S" in agent, "short fire CHIP try")
assert_true("run_commands_fire_poll_retry" in agent, "fire-poll-resend scene runner")
assert_true("command_batch_held_gates" not in agent, "no whole-wave held gates")
assert_true("if on and not hue_bright:" in agent, "Hue brightness skips bare On")
assert_true("Do NOT hold the gate across a whole scene wave" in agent, "timeout regression note")
assert_true("array_chunk($matter, 48)" in home, "PHP scene wave fits 40 lights")
assert_true("## [5.0.222]" in change, "changelog 5.0.218")

ast.parse(agent)
print("ok: scene fire-poll-resend; no whole-wave gate hold")

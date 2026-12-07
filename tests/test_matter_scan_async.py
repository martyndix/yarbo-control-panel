#!/usr/bin/env python3
"""Look for devices must return quickly (scan_start) so Funnel/Cloudflare avoid 524."""

from __future__ import annotations

import importlib.util
import sys
import time
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "scripts"))

spec = importlib.util.spec_from_file_location("matter_agent", ROOT / "scripts" / "matter_agent.py")
assert spec and spec.loader
agent = importlib.util.module_from_spec(spec)
spec.loader.exec_module(agent)


def wait_job(job_id: str, timeout: float = 2.0) -> dict:
    deadline = time.time() + timeout
    while time.time() < deadline:
        snap = agent.dispatch({"op": "scan_status", "job_id": job_id})
        if str(snap.get("status") or "") in ("ok", "error"):
            return snap
        time.sleep(0.02)
    raise SystemExit(f"scan job {job_id} did not finish")


def main() -> None:
    assert agent.AGENT_VERSION == 161, agent.AGENT_VERSION

    gate = {"hold": True}
    interviews: list[int] = []

    def slow_scan(*, force: bool = False):
        while gate["hold"]:
            time.sleep(0.02)
        interviews.append(1 if force else 0)
        return {
            "ok": True,
            "interviewed": [9],
            "devices": [
                {
                    "id": "9:2",
                    "node_id": 9,
                    "endpoint": 2,
                    "kind": "light",
                    "available": True,
                    "name": "Bathroom 1",
                    "bridge": True,
                }
            ],
        }

    agent.scan_existing_nodes = slow_scan  # type: ignore[method-assign]
    with agent._scan_job_lock:
        agent._scan_job = None

    started = agent.dispatch({"op": "scan_start"})
    assert started.get("ok") is True, started
    job_id = str(started.get("job_id") or "")
    assert job_id, started
    assert started.get("status") in ("pending", "running"), started

    # Second start while running should reuse / acknowledge the active job quickly.
    again = agent.dispatch({"op": "scan_start"})
    assert again.get("ok") is True, again
    assert str(again.get("job_id") or "") == job_id, again

    mid = agent.dispatch({"op": "scan_status", "job_id": job_id})
    assert mid.get("status") in ("pending", "running"), mid

    gate["hold"] = False
    done = wait_job(job_id)
    assert done.get("ok") is True, done
    assert done.get("status") == "ok", done
    assert done.get("interviewed") == [9], done
    assert interviews == [1], interviews

    other = agent.dispatch({"op": "scan_status", "job_id": "not-this-job"})
    assert other.get("ok") is False, other

    # Hue stuck: restart must run from inside the scan worker (not raced by scan_job).
    restarts: list[dict] = []
    agent._unavailable_reload_at = 0.0
    agent._live_devices = [
        {
            "id": "9:2",
            "node_id": 9,
            "endpoint": 2,
            "kind": "light",
            "available": False,
            "name": "Bathroom 1",
            "vendor": "Signify Netherlands B.V.",
            "product": "Hue Bridge",
            "bridge": True,
        }
    ]

    def fake_restart(*, reason="", force=False):
        # Prove we are inside an active scan job when restart runs.
        assert agent.scan_job_is_running(), "restart must run under the scan worker"
        restarts.append({"reason": reason, "force": force})
        return True

    def quick_scan(*, force: bool = False):
        return {
            "ok": True,
            "interviewed": [9],
            "devices": list(agent._live_devices),
        }

    agent.restart_matter_runtime_for_unavailable = fake_restart  # type: ignore[method-assign]
    agent.scan_existing_nodes = quick_scan  # type: ignore[method-assign]
    with agent._scan_job_lock:
        agent._scan_job = None
    started = agent.dispatch({"op": "scan_start"})
    assert "reconnect Hue" in str(started.get("recover_message") or ""), started
    done = wait_job(str(started.get("job_id") or ""), timeout=3.0)
    assert done.get("status") == "ok", done
    assert restarts and restarts[0]["reason"] == "look-for-devices", restarts
    assert restarts[0].get("force") is True, restarts
    assert "Matter restarted" in str(done.get("message") or ""), done  # reconnect note

    print("ok: async Look for devices scan_start/status")


if __name__ == "__main__":
    main()

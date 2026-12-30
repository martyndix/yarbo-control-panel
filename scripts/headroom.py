#!/usr/bin/env python3
"""Run a maintenance job while leaving CPU and RAM for the house.

Usage: headroom.py --profile build|update --root DIR [--timeout SECS] [--watch-parent] -- CMD...

The job runs on at most half of the CPU cores at the lowest priority. While it
runs, this supervisor pauses it briefly whenever the rest of the machine is
busy, so overall CPU use stays near the ceiling. A build is also paused when
free RAM runs low and stopped if RAM stays critically low.
"""

import argparse
import ctypes
import json
import os
import signal
import subprocess
import sys
import time

EXIT_TIMEOUT = 124
EXIT_MEMORY = 125

CPU_CEILING = 0.70
PERIOD = 0.5
MIN_DUTY = 0.15
UPDATE_MIN_DUTY = 0.35
MEMORY_PAUSE_LIMIT = 120.0
MEMORY_CRITICAL_LIMIT = 8.0
LOCK_REFRESH_LIMIT = 4 * 3600
PAGE_SIZE = os.sysconf("SC_PAGE_SIZE") if hasattr(os, "sysconf") else 4096


def cpu_list():
    try:
        return sorted(os.sched_getaffinity(0))
    except (AttributeError, OSError):
        return list(range(os.cpu_count() or 1))


def job_cores(cores):
    """Half of the cores, taking the last ones so core 0 stays with the house."""
    count = max(1, len(cores) // 2)
    return cores[-count:]


def read_cpu():
    with open("/proc/stat", "r") as fh:
        parts = [int(x) for x in fh.readline().split()[1:9]]
    idle = parts[3] + (parts[4] if len(parts) > 4 else 0)
    total = sum(parts)
    return total - idle, total


def read_memory():
    info = {}
    with open("/proc/meminfo", "r") as fh:
        for line in fh:
            key, _, rest = line.partition(":")
            if key in ("MemTotal", "MemAvailable"):
                info[key] = int(rest.split()[0]) // 1024
    total = info.get("MemTotal", 0)
    return total, info.get("MemAvailable", total)


def memory_reserve(total_mb):
    return max(300, int(total_mb * 0.15))


def memory_critical(total_mb):
    return max(150, int(total_mb * 0.07))


def build_jobs(core_count, total_mb, available_mb):
    spare = available_mb - memory_reserve(total_mb)
    by_memory = max(1, spare // 400)
    return max(1, min(core_count, by_memory))


def duty_for(other_cores, total_cores, job_core_count, floor):
    """Share of time the job may run so the whole machine stays near the ceiling."""
    allowance = CPU_CEILING * total_cores - other_cores
    if allowance <= 0:
        return floor
    return max(floor, min(1.0, allowance / job_core_count))


def session_usage(sid):
    ticks = 0
    pages = 0
    for name in os.listdir("/proc"):
        if not name.isdigit():
            continue
        try:
            with open("/proc/%s/stat" % name, "r") as fh:
                raw = fh.read()
        except OSError:
            continue
        fields = raw[raw.rfind(")") + 2:].split()
        if len(fields) < 15 or int(fields[3]) != sid:
            continue
        ticks += int(fields[11]) + int(fields[12]) + int(fields[13]) + int(fields[14])
        if len(fields) > 21:
            pages += int(fields[21])
    return ticks, pages * PAGE_SIZE // (1024 * 1024)


def lower_priority(cores, build):
    try:
        os.sched_setaffinity(0, cores)
    except (AttributeError, OSError):
        pass
    try:
        os.setpriority(os.PRIO_PROCESS, 0, 19 if build else 15)
    except OSError:
        pass
    if sys.platform.startswith("linux"):
        try:
            libc = ctypes.CDLL(None, use_errno=True)
            nr = {"x86_64": 251, "aarch64": 30, "armv7l": 314, "armv6l": 314, "i686": 289}.get(os.uname().machine)
            if nr:
                # IOPRIO_WHO_PROCESS, idle class for builds, lowest best-effort otherwise.
                value = (3 << 13) if build else ((2 << 13) | 7)
                libc.syscall(nr, 1, 0, value)
        except (OSError, AttributeError):
            pass
        if build:
            try:
                with open("/proc/self/oom_score_adj", "w") as fh:
                    fh.write("800")
            except OSError:
                pass


def read_json(path):
    try:
        with open(path, "r") as fh:
            data = json.load(fh)
        return data if isinstance(data, dict) else {}
    except (OSError, ValueError):
        return {}


def update_running(root):
    lock = os.path.join(root, "data", ".update-running")
    try:
        age = time.time() - os.path.getmtime(lock)
    except OSError:
        return False
    return age < 900


class Supervisor:
    def __init__(self, args):
        self.args = args
        self.build = args.profile == "build"
        self.root = args.root
        self.proc = None
        self.stopped = False
        self.terminate = None
        self.status_path = os.path.join(self.root, "data", "headroom-%s.json" % args.profile)
        self.last_status = 0.0

    def signal_group(self, sig):
        if self.proc is None:
            return
        try:
            os.killpg(self.proc.pid, sig)
        except (ProcessLookupError, PermissionError):
            pass

    def pause(self):
        if not self.stopped:
            self.signal_group(signal.SIGSTOP)
            self.stopped = True

    def resume(self):
        if self.stopped:
            self.signal_group(signal.SIGCONT)
            self.stopped = False

    def kill(self):
        self.signal_group(signal.SIGCONT)
        self.stopped = False
        self.signal_group(signal.SIGTERM)
        try:
            self.proc.wait(timeout=5)
        except subprocess.TimeoutExpired:
            pass
        self.signal_group(signal.SIGKILL)
        self.proc.wait()

    def write_status(self, state, duty, cores, jobs, force=False):
        now = time.time()
        if not force and now - self.last_status < 2.0:
            return
        self.last_status = now
        payload = {
            "profile": self.args.profile,
            "label": self.args.label,
            "pid": os.getpid(),
            "state": state,
            "duty": round(duty, 2),
            "cores": cores,
            "jobs": jobs,
            "updated_at": int(now),
        }
        tmp = self.status_path + ".%d" % os.getpid()
        try:
            os.makedirs(os.path.dirname(self.status_path), exist_ok=True)
            with open(tmp, "w") as fh:
                json.dump(payload, fh)
            os.replace(tmp, self.status_path)
        except OSError:
            pass

    def clear_status(self):
        if read_json(self.status_path).get("pid") == os.getpid():
            try:
                os.unlink(self.status_path)
            except OSError:
                pass

    def keep_lock_fresh(self):
        name = "paper-firmware-build.lock" if self.build else ".update-running"
        path = os.path.join(self.root, "data", name)
        try:
            if os.path.exists(path):
                os.utime(path, None)
        except OSError:
            pass

    def run(self):
        cmd = list(self.args.cmd)
        cores_all = cpu_list()
        cores = job_cores(cores_all)
        linux = sys.platform.startswith("linux") and os.path.exists("/proc/stat")
        jobs = len(cores)
        if linux:
            total_mb, avail_mb = read_memory()
            if self.build:
                deadline = time.monotonic() + MEMORY_PAUSE_LIMIT
                while avail_mb < memory_reserve(total_mb) + 200 and time.monotonic() < deadline:
                    self.write_status("memory", 0.0, len(cores), 1)
                    time.sleep(2)
                    total_mb, avail_mb = read_memory()
                if avail_mb < memory_reserve(total_mb) + 200:
                    self.clear_status()
                    print("headroom: not enough free RAM to start the build", file=sys.stderr)
                    return EXIT_MEMORY
            jobs = build_jobs(len(cores), total_mb, avail_mb)
        if self.args.pio_jobs:
            cmd[2:2] = ["-j", str(jobs)]

        env = dict(os.environ)
        env["YARBO_HEADROOM"] = "1"
        env.setdefault("MAKEFLAGS", "-j%d" % jobs)
        env.setdefault("CMAKE_BUILD_PARALLEL_LEVEL", str(jobs))
        env.setdefault("COMPOSER_MAX_PARALLEL_HTTP", "4")
        env.setdefault("COMPOSER_MAX_PARALLEL_PROCESSES", str(jobs))

        parent = os.getppid()

        def on_signal(signum, _frame):
            self.terminate = signum

        for sig in (signal.SIGTERM, signal.SIGINT, signal.SIGHUP):
            if signal.getsignal(sig) == signal.SIG_IGN:
                continue
            signal.signal(sig, on_signal)

        me = os.getpid()

        def child_setup():
            lower_priority(cores, self.build)
            if linux and self.build:
                try:
                    ctypes.CDLL(None).prctl(1, signal.SIGKILL)
                    if os.getppid() != me:
                        os._exit(1)
                except (OSError, AttributeError):
                    pass

        try:
            self.proc = subprocess.Popen(cmd, env=env, start_new_session=True, preexec_fn=child_setup)
        except OSError as exc:
            print("headroom: could not start %s: %s" % (cmd[0], exc), file=sys.stderr)
            return 127

        if not linux:
            return self.run_plain()

        total_cores = len(cores_all)
        floor = MIN_DUTY if self.build else UPDATE_MIN_DUTY
        busy0, total0 = read_cpu()
        job0, _ = session_usage(self.proc.pid)
        width = jobs if self.build else len(cores)
        others = 0.0
        duty = 1.0
        active = 0.0
        started = time.monotonic()
        low_since = None
        critical_since = None
        last_sample = time.monotonic()
        last_lock = 0.0
        state = "running"
        self.write_status(state, duty, len(cores), jobs, True)

        try:
            while self.proc.poll() is None:
                if self.terminate is not None:
                    self.kill()
                    return 128 + self.terminate
                if self.args.watch_parent and os.getppid() != parent:
                    self.kill()
                    return 1

                now = time.monotonic()
                if now - last_sample >= 1.0:
                    busy1, total1 = read_cpu()
                    job1, job_mb = session_usage(self.proc.pid)
                    span = max(1, total1 - total0)
                    job_ticks = max(0, job1 - job0)
                    other_ticks = max(0, (busy1 - busy0) - job_ticks)
                    sample = other_ticks / span * total_cores
                    others = sample if others == 0.0 else others * 0.5 + sample * 0.5
                    busy0, total0, job0 = busy1, total1, job1
                    last_sample = now
                    duty = duty_for(others, total_cores, width, floor)
                    state = "running" if duty >= 0.95 else "slowed"

                    if self.build:
                        total_mb, avail_mb = read_memory()
                        reserve = memory_reserve(total_mb)
                        if avail_mb < memory_critical(total_mb):
                            critical_since = critical_since or now
                        else:
                            critical_since = None
                        # Only hold the build back when its own memory is what
                        # pushed the machine under the reserve.
                        low = avail_mb < reserve + (100 if low_since else 0) and job_mb > 150
                        if low:
                            low_since = low_since or now
                            duty = 0.0
                            state = "memory"
                        else:
                            low_since = None
                        if (critical_since and now - critical_since > MEMORY_CRITICAL_LIMIT) or (
                            low_since and now - low_since > MEMORY_PAUSE_LIMIT
                        ):
                            print("headroom: stopped the build to keep RAM free for the house", file=sys.stderr)
                            self.kill()
                            return EXIT_MEMORY
                        if update_running(self.root):
                            duty = 0.0
                            state = "waiting"
                            low_since = None
                    else:
                        progress = read_json(os.path.join(self.root, "data", "update-status.json"))
                        if progress.get("state") in ("restarting", "done", "failed"):
                            duty = 1.0
                            state = "running"
                    self.write_status(state, duty, len(cores), jobs)

                if now - last_lock > 30 and now - started < LOCK_REFRESH_LIMIT:
                    self.keep_lock_fresh()
                    last_lock = now

                if self.args.timeout and (active > self.args.timeout or now - started > self.args.timeout * 3):
                    print("headroom: timed out after %ds" % self.args.timeout, file=sys.stderr)
                    self.kill()
                    return EXIT_TIMEOUT

                on = PERIOD * duty
                if on > 0:
                    self.resume()
                    self.wait(on)
                    active += on
                if on < PERIOD and self.proc.poll() is None:
                    self.pause()
                    self.wait(PERIOD - on)
        finally:
            self.resume()
            self.clear_status()

        code = self.proc.returncode
        return code if code >= 0 else 128 - code

    def wait(self, seconds):
        end = time.monotonic() + seconds
        while self.terminate is None:
            left = end - time.monotonic()
            if left <= 0 or self.proc.poll() is not None:
                return
            time.sleep(min(left, 0.05))

    def run_plain(self):
        started = time.monotonic()
        while self.proc.poll() is None:
            if self.terminate is not None:
                self.kill()
                return 128 + self.terminate
            if self.args.timeout and time.monotonic() - started > self.args.timeout:
                self.kill()
                return EXIT_TIMEOUT
            time.sleep(0.2)
        code = self.proc.returncode
        return code if code >= 0 else 128 - code


def main(argv):
    if "--" not in argv:
        print(__doc__, file=sys.stderr)
        return 2
    split = argv.index("--")
    parser = argparse.ArgumentParser()
    parser.add_argument("--profile", choices=("build", "update"), default="build")
    parser.add_argument("--root", default=os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
    parser.add_argument("--label", default="")
    parser.add_argument("--timeout", type=float, default=0)
    parser.add_argument("--watch-parent", action="store_true")
    parser.add_argument("--pio-jobs", action="store_true")
    args = parser.parse_args(argv[:split])
    args.cmd = argv[split + 1:]
    if not args.cmd:
        return 2
    return Supervisor(args).run()


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))

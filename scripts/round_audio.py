#!/usr/bin/env python3
"""Decode radio or AirPlay audio into a rolling PCM buffer for Round companions.

Buffer layout (little endian):
  0  magic b'RAU1'
  4  uint32 sample rate
  8  uint64 total bytes written
  16 uint32 capacity
  20 uint32 flags (1 = finished)
  32 data ring
"""

import argparse
import mmap
import os
import signal
import socket
import struct
import subprocess
import sys
import time

HEADER = 32
RATE = 22050


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--out", required=True)
    ap.add_argument("--ffmpeg", default="ffmpeg")
    ap.add_argument("--url", default="")
    ap.add_argument("--udp", type=int, default=0)
    ap.add_argument("--seconds", type=int, default=20)
    args = ap.parse_args()

    capacity = RATE * 2 * max(4, args.seconds)
    fd = os.open(args.out, os.O_RDWR | os.O_CREAT | os.O_TRUNC, 0o644)
    os.ftruncate(fd, HEADER + capacity)
    buf = mmap.mmap(fd, HEADER + capacity)
    os.close(fd)
    struct.pack_into("<4sIQII", buf, 0, b"RAU1", RATE, 0, capacity, 0)
    written = 0

    def write(data: bytes) -> None:
        nonlocal written
        view = memoryview(data)
        while view:
            at = written % capacity
            n = min(len(view), capacity - at)
            buf[HEADER + at:HEADER + at + n] = view[:n]
            view = view[n:]
            written += n
        struct.pack_into("<Q", buf, 8, written)

    proc = None

    def finish(*_):
        if proc is not None and proc.poll() is None:
            proc.kill()
        struct.pack_into("<I", buf, 20, 1)
        sys.exit(0)

    signal.signal(signal.SIGTERM, finish)
    signal.signal(signal.SIGINT, finish)

    if args.udp:
        sock = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
        sock.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        sock.bind(("127.0.0.1", args.udp))
        carry = b""
        while True:
            data = carry + sock.recv(65536)
            cut = len(data) & ~1
            carry = data[cut:]
            if cut:
                write(data[:cut])

    cmd = [
        args.ffmpeg, "-nostdin", "-hide_banner", "-loglevel", "error",
        "-reconnect", "1", "-reconnect_streamed", "1", "-reconnect_on_network_error", "1",
        "-reconnect_delay_max", "5", "-rw_timeout", "15000000",
        "-re", "-i", args.url,
        "-vn", "-ac", "1", "-ar", str(RATE), "-f", "s16le", "pipe:1",
    ]
    failures = 0
    while failures < 5:
        started = time.monotonic()
        proc = subprocess.Popen(cmd, stdout=subprocess.PIPE, stdin=subprocess.DEVNULL)
        carry = b""
        while True:
            chunk = proc.stdout.read1(8192) if hasattr(proc.stdout, "read1") else proc.stdout.read(4096)
            if not chunk:
                break
            data = carry + chunk
            cut = len(data) & ~1
            carry = data[cut:]
            if cut:
                write(data[:cut])
        proc.wait()
        failures = 0 if time.monotonic() - started > 30 else failures + 1
        time.sleep(2)
    finish()
    return 0


if __name__ == "__main__":
    sys.exit(main())

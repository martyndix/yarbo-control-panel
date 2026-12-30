#!/usr/bin/env python3
"""USB helper for M5Stack PaperMono, Paper Colour and Round: list ports, flash firmware, push Wi-Fi config."""

from __future__ import annotations

import argparse
import json
import os
import subprocess
import sys
import time
from pathlib import Path

ROOT = Path(os.environ.get("PAPERMONO_ROOT") or Path(__file__).resolve().parents[1])
KIND_MONO = "papermono"
KIND_COLOR = "papercolor"
KIND_ROUND = "round"
KIND_LABELS = {KIND_MONO: "PaperMono", KIND_COLOR: "Paper Colour", KIND_ROUND: "Round"}
FIRMWARE_BINS = {
    KIND_MONO: ROOT / "firmware" / "papermono" / ".pio" / "build" / "papermono" / "firmware.bin",
    KIND_COLOR: ROOT / "firmware" / "papercolor" / ".pio" / "build" / "papercolor" / "firmware.bin",
    KIND_ROUND: ROOT / "firmware" / "round" / ".pio" / "build" / "round" / "firmware.bin",
}
PIO_HINTS = {
    KIND_MONO: "pip3 install platformio && pio run -d firmware/papermono",
    KIND_COLOR: "pip3 install platformio && pio run -e papercolor -d firmware/papercolor",
    KIND_ROUND: "pip3 install platformio && pio run -e round -d firmware/round",
}


def normalize_kind(kind: str | None) -> str:
    value = (kind or KIND_MONO).strip().lower().replace(" ", "")
    if value in ("papercolor", "papercolour", "color", "colour"):
        return KIND_COLOR
    if value in ("round", "amoled", "roundamoled"):
        return KIND_ROUND
    return KIND_MONO


def firmware_bin(kind: str) -> Path:
    return FIRMWARE_BINS[normalize_kind(kind)]


def emit(payload: dict) -> None:
    json.dump(payload, sys.stdout, ensure_ascii=False)
    sys.stdout.write("\n")
    sys.stdout.flush()


def _is_tablet_usb_port(device: str, desc: str = "") -> bool:
    blob = f"{device} {desc}".lower()
    name = device.rsplit("/", 1)[-1].lower()
    needles = (
        "usbmodem",
        "usbserial",
        "ttyacm",
        "ttyusb",
        "wchusbserial",
        "cp210",
        "ch340",
        "silabs",
        "esp32",
        "usb jtag",
        "usb-serial",
        "usb serial",
    )
    return any(token in name or token in blob for token in needles)


def _is_host_uart(info) -> bool:
    """Skip onboard / Bluetooth UARTs that are not a USB PaperMono."""
    device = (getattr(info, "device", None) or "").lower()
    desc = (getattr(info, "description", None) or "").lower()
    name = device.rsplit("/", 1)[-1]
    if name.startswith("ttyama") or name.startswith("ttys"):
        return True
    skip = ("bluetooth", "debug-console", "wlan-debug", "incoming-port")
    if any(token in device or token in desc for token in skip):
        return True
    # macOS Bluetooth serial (cu.JBLFlip5, …) is not the tablet USB CDC port.
    if name.startswith("cu.") or name.startswith("tty."):
        if not _is_tablet_usb_port(device, desc):
            return True
    return False


def list_ports() -> dict:
    try:
        from serial.tools import list_ports
    except ImportError:
        return {
            "ok": False,
            "needs_usb_tools": True,
            "error": "pyserial is not installed on this host.",
            "ports": [],
        }

    ports = []
    for info in list_ports.comports():
        if _is_host_uart(info):
            continue
        desc = f"{info.device} — {info.description or 'serial'}"
        ports.append(
            {
                "device": info.device,
                "description": info.description or "",
                "hwid": info.hwid or "",
                "label": desc,
            }
        )
    return {"ok": True, "ports": ports}


def listed_devices() -> list[str]:
    return [row["device"] for row in list_ports().get("ports") or []]


def wait_for_serial_port(preferred: str, timeout_s: float = 35.0) -> str:
    deadline = time.time() + timeout_s
    while time.time() < deadline:
        devices = listed_devices()
        if preferred in devices:
            return preferred
        if len(devices) == 1:
            return devices[0]
        time.sleep(0.4)
    return preferred


def wait_for_usb_reboot(preferred: str) -> str:
    """ESP32-S3 USB-Serial/JTAG drops off the bus after esptool's RTS reset, then reappears."""
    deadline = time.time() + 8.0
    while time.time() < deadline:
        if preferred not in listed_devices():
            break
        time.sleep(0.25)
    port = wait_for_serial_port(preferred, timeout_s=40.0)
    time.sleep(2.5)
    return port


def port_identity(path: str):
    """Identify a USB ACM node so a same-path re-enumerate can force a reopen."""
    try:
        st = os.stat(path)
    except OSError:
        return None
    return (st.st_dev, st.st_ino, getattr(st, "st_rdev", 0))


def serial_snippet(text: str, limit: int = 160) -> str:
    compact = " ".join((text or "").split())
    if not compact:
        return "(empty)"
    if len(compact) > limit:
        return compact[: limit - 3] + "..."
    return compact


def idle_modem_lines(ser) -> None:
    """Leave USB-Serial/JTAG out of reset, and stop close() from dropping DTR (HUPCL)."""
    for _ in range(2):
        try:
            ser.dtr = False
            ser.rts = False
        except Exception:
            pass
    try:
        import termios

        fd = ser.fileno()
        attrs = termios.tcgetattr(fd)
        attrs[2] &= ~termios.HUPCL
        termios.tcsetattr(fd, termios.TCSANOW, attrs)
    except Exception:
        pass


def cdc_host_present(ser) -> None:
    """Assert DTR after open so USB-OTG CDC TX is not dropped; keep RTS low (no reset)."""
    try:
        ser.rts = False
        ser.dtr = True
    except Exception:
        pass


def open_app_serial(port: str):
    import serial

    ser = serial.Serial()
    ser.port = port
    ser.baudrate = 115200
    ser.timeout = 0.4
    ser.write_timeout = 3
    ser.dsrdtr = False
    ser.rtscts = False
    try:
        ser.exclusive = True
    except Exception:
        pass
    try:
        ser.dtr = False
        ser.rts = False
    except Exception:
        pass
    ser.open()
    idle_modem_lines(ser)
    cdc_host_present(ser)
    return ser


def close_serial(ser) -> None:
    if ser is None:
        return
    idle_modem_lines(ser)
    try:
        ser.close()
    except Exception:
        pass


def read_serial_text(ser, timeout_s: float, stop: tuple[str, ...] = ("CFG_OK", "CFG_ERR")) -> str:
    buf = ""
    deadline = time.time() + timeout_s
    while time.time() < deadline:
        try:
            waiting = getattr(ser, "in_waiting", 0) or 0
            chunk = ser.read(waiting or 256)
        except Exception:
            break
        if chunk:
            buf += chunk.decode("utf-8", errors="replace")
            if any(token in buf for token in stop):
                break
        else:
            time.sleep(0.05)
    return buf


def wait_for_app_ready(ser, timeout_s: float = 40.0) -> str:
    """Wait until loop() is printing PAPER_READY, not just the one-shot at Serial.begin."""
    buf = ""
    deadline = time.time() + timeout_s
    while time.time() < deadline:
        remain = max(0.05, deadline - time.time())
        buf += read_serial_text(
            ser,
            min(0.8, remain),
            ("CFG_OK", "CFG_ERR", "PAPER_READY"),
        )
        if "CFG_OK" in buf or "CFG_ERR" in buf:
            return buf
        if buf.count("PAPER_READY") >= 2:
            return buf
    return buf


def config_payload_bytes(
    ssid: str,
    password: str,
    panel_url: str,
    token: str,
    name: str,
    extras: dict | None = None,
) -> bytes:
    body = {
        "ssid": ssid,
        "password": password,
        "panel_url": panel_url.rstrip("/"),
        "token": token,
        "name": name,
    }
    if extras:
        body.update({k: v for k, v in extras.items() if v is not None and v != ""})
    return ("CFG:" + json.dumps(body, ensure_ascii=False) + "\n").encode("utf-8")


def esptool_write_flash_argvs(port: str, image: Path) -> list[list[str]]:
    """esptool 5.x wants hyphens; 4.x still uses underscores. Try hyphenated first."""
    head = ["--chip", "esp32s3", "--port", port, "--baud", "460800"]
    hyphen = head + [
        "write-flash",
        "-z",
        "--flash-mode",
        "dio",
        "--flash-freq",
        "80m",
        "--flash-size",
        "16MB",
        "0x0",
        str(image),
    ]
    underscore = head + [
        "write_flash",
        "-z",
        "--flash_mode",
        "dio",
        "--flash_freq",
        "80m",
        "--flash_size",
        "16MB",
        "0x0",
        str(image),
    ]
    return [hyphen, underscore]


def _esptool_usage_error(log: str) -> bool:
    low = log.lower()
    return any(
        token in low
        for token in (
            "unrecognized arguments",
            "invalid choice",
            "unknown command",
            "ambiguous option",
        )
    )


def run_esptool(argv: list[str]) -> tuple[int, str]:
    proc = subprocess.run(
        [sys.executable, "-m", "esptool", *argv],
        check=False,
        stdout=subprocess.PIPE,
        stderr=subprocess.STDOUT,
        text=True,
    )
    log = proc.stdout or ""
    if log:
        sys.stderr.write(log)
        if not log.endswith("\n"):
            sys.stderr.write("\n")
        sys.stderr.flush()
    return proc.returncode, log


def send_config(
    port: str,
    ssid: str,
    password: str,
    panel_url: str,
    token: str,
    name: str,
    extras: dict | None = None,
) -> dict:
    try:
        import serial  # noqa: F401
    except ImportError:
        return {
            "ok": False,
            "needs_usb_tools": True,
            "error": "pyserial is not installed on this host.",
        }

    payload = config_payload_bytes(ssid, password, panel_url, token, name, extras)
    last_ack = ""
    last_error = ""
    current = wait_for_serial_port(port, timeout_s=40.0)
    ser = None
    opened_port = ""
    opened_id = None
    deadline = time.time() + 120.0
    attempt = 0
    empty_sends = 0
    try:
        while time.time() < deadline:
            attempt += 1
            current = wait_for_serial_port(current, timeout_s=12.0)
            identity = port_identity(current)
            try:
                devices = listed_devices()
                missing = bool(devices) and current not in devices
            except Exception:
                missing = False
            stale = (
                ser is None
                or not getattr(ser, "is_open", False)
                or opened_port != current
                or (opened_id is not None and identity is not None and identity != opened_id)
                or missing
            )
            if stale:
                close_serial(ser)
                ser = None
                try:
                    ser = open_app_serial(current)
                    opened_port = current
                    opened_id = port_identity(current)
                    print("Waiting for PAPER_READY (e-paper init, USB CDC) …", file=sys.stderr, flush=True)
                    boot = wait_for_app_ready(ser, 40.0)
                    if boot:
                        last_ack = boot
                    if "CFG_OK" in boot:
                        return {
                            "ok": True,
                            "error": None,
                            "ack": last_ack.strip()[:400],
                            "port": current,
                        }
                    if boot.count("PAPER_READY") < 2 and "CFG_ERR" not in boot and attempt < 3:
                        last_error = "no PAPER_READY yet"
                        print(
                            f"USB not listening yet ({serial_snippet(boot)}). Reopening …",
                            file=sys.stderr,
                            flush=True,
                        )
                        close_serial(ser)
                        ser = None
                        time.sleep(1.5)
                        continue
                except Exception as exc:
                    last_error = str(exc)
                    close_serial(ser)
                    ser = None
                    time.sleep(1.5)
                    continue
            try:
                ser.reset_input_buffer()
            except Exception:
                pass
            try:
                ser.write(b"\n")
                ser.flush()
                time.sleep(0.2)
                ser.write(payload)
                ser.flush()
                last_ack = read_serial_text(ser, 8.0)
            except Exception as exc:
                last_error = str(exc)
                last_ack = ""
                close_serial(ser)
                ser = None
                time.sleep(1.5)
                continue
            if "CFG_OK" in last_ack:
                return {
                    "ok": True,
                    "error": None,
                    "ack": last_ack.strip()[:400],
                    "port": current,
                }
            print(
                f"No CFG_OK yet (try {attempt}): {serial_snippet(last_ack)}",
                file=sys.stderr,
                flush=True,
            )
            if not last_ack.strip():
                empty_sends += 1
            else:
                empty_sends = 0
            if empty_sends >= 2 or "CFG_ERR" in last_ack:
                close_serial(ser)
                ser = None
            time.sleep(1.2)
    finally:
        close_serial(ser)

    detail = serial_snippet(last_ack) if last_ack.strip() else (last_error or "empty reply")
    return {
        "ok": False,
        "error": (
            "Tablet did not acknowledge Wi-Fi config (CFG_OK). "
            "Leave it on the setup screen, USB plugged in, then try Send Wi-Fi only. "
            "Last reply: " + detail
        ),
        "ack": last_ack.strip()[:400],
        "attempts": attempt,
    }


def extras_from_args(args) -> dict:
    extras = {}
    if getattr(args, "brightness", None) is not None:
        extras["brightness"] = args.brightness
    if getattr(args, "lock_screen", None):
        extras["lock_screen"] = args.lock_screen
    if getattr(args, "unlock_page", None):
        extras["unlock_page"] = args.unlock_page
    if getattr(args, "clock_offset", None) is not None:
        extras["clock_offset"] = args.clock_offset
    if getattr(args, "timezone", None):
        extras["clock_tz"] = args.timezone
    if getattr(args, "yarbo", None) is not None:
        extras["yarbo_enabled"] = bool(args.yarbo)
    if getattr(args, "powerwall", None) is not None:
        extras["powerwall_enabled"] = bool(args.powerwall)
    if getattr(args, "lymow", None) is not None:
        extras["lymow_enabled"] = bool(args.lymow)
    if getattr(args, "vestaboard", None) is not None:
        extras["vestaboard_enabled"] = bool(args.vestaboard)
    if getattr(args, "vestaboard_viewer", None) is not None:
        extras["vestaboard_viewer"] = bool(args.vestaboard_viewer)
    if getattr(args, "remote_url", None) is not None:
        extras["remote_url"] = str(args.remote_url).rstrip("/")
    return extras


def factory_bin(kind: str) -> Path:
    return firmware_bin(kind).parent / "firmware-factory.bin"


def flash_firmware(port: str, kind: str = KIND_MONO) -> dict:
    kind = normalize_kind(kind)
    app = firmware_bin(kind)
    path = factory_bin(kind)
    label = KIND_LABELS[kind]
    if not path.is_file() or path.stat().st_size < 1024:
        return {
            "ok": False,
            "error": (
                f"{label} USB factory image is not built yet. In Settings → Companions click Build firmware, "
                f"or from the project root run: {PIO_HINTS[kind]}"
            ),
            "firmware_path": str(app),
            "kind": kind,
        }

    last_log = ""
    for argv in esptool_write_flash_argvs(port, path):
        try:
            code, log = run_esptool(argv)
        except FileNotFoundError:
            return {
                "ok": False,
                "needs_usb_tools": True,
                "error": "esptool is not installed on this host.",
            }
        except Exception as exc:
            return {"ok": False, "error": f"esptool failed: {exc}"}
        last_log = log
        if code == 0:
            return {"ok": True, "firmware_path": str(path), "kind": kind}
        if "No module named esptool" in log or "No module named 'esptool'" in log:
            return {
                "ok": False,
                "needs_usb_tools": True,
                "error": "esptool is not installed on this host.",
            }
        if not _esptool_usage_error(log):
            return {"ok": False, "error": f"esptool exited with status {code}", "log": log[-1200:]}

    return {
        "ok": False,
        "error": "esptool did not accept write-flash arguments (tried hyphen and underscore forms).",
        "log": last_log[-1200:],
    }


def install_tools() -> dict:
    cmd = [sys.executable, "-m", "pip", "install", "--disable-pip-version-check", "pyserial", "esptool"]
    try:
        completed = subprocess.run(
            cmd,
            check=False,
            capture_output=True,
            text=True,
            timeout=120,
        )
    except Exception as exc:
        return {"ok": False, "error": f"Could not install USB tools: {exc}"}

    log = ((completed.stdout or "") + "\n" + (completed.stderr or "")).strip()
    if completed.returncode != 0:
        return {
            "ok": False,
            "error": "pip could not install pyserial and esptool.",
            "log": log[-1200:],
        }

    try:
        import esptool  # noqa: F401
        from serial.tools import list_ports  # noqa: F401
    except ImportError:
        return {
            "ok": False,
            "error": "pip finished but Python still cannot import pyserial/esptool.",
            "log": log[-1200:],
        }

    return {"ok": True, "log": log[-800:]}


def main() -> int:
    parser = argparse.ArgumentParser()
    sub = parser.add_subparsers(dest="cmd", required=True)
    sub.add_parser("ports")
    sub.add_parser("install_tools")
    flash = sub.add_parser("flash")
    cfg = sub.add_parser("config")
    for p in (flash, cfg):
        p.add_argument("--port", required=True)
        p.add_argument("--ssid", required=True)
        p.add_argument("--password", default="")
        p.add_argument("--panel-url", required=True)
        p.add_argument("--token", required=True)
        p.add_argument("--name", default="PaperMono")
        p.add_argument("--kind", default=KIND_MONO)
        p.add_argument("--brightness", type=int, default=None)
        p.add_argument("--lock-screen", default=None)
        p.add_argument("--unlock-page", default=None)
        p.add_argument("--clock-offset", type=int, default=None)
        p.add_argument("--timezone", default=None)
        p.add_argument("--yarbo", type=int, default=None)
        p.add_argument("--powerwall", type=int, default=None)
        p.add_argument("--lymow", type=int, default=None)
        p.add_argument("--vestaboard", type=int, default=None)
        p.add_argument("--vestaboard-viewer", type=int, default=None, dest="vestaboard_viewer")
        p.add_argument("--remote-url", default=None)
    args = parser.parse_args()

    if args.cmd == "ports":
        emit(list_ports())
        return 0

    if args.cmd == "install_tools":
        result = install_tools()
        emit(result)
        return 0 if result.get("ok") else 1

    if args.cmd == "flash":
        flashed = flash_firmware(args.port, args.kind)
        if not flashed.get("ok"):
            emit(flashed)
            return 1
        port = wait_for_usb_reboot(args.port)
        configured = send_config(
            port,
            args.ssid,
            args.password,
            args.panel_url,
            args.token,
            args.name,
            extras_from_args(args),
        )
        emit(
            {
                "ok": bool(configured.get("ok")),
                "flashed": True,
                "configured": bool(configured.get("ok")),
                "kind": normalize_kind(args.kind),
                "error": configured.get("error"),
                "ack": configured.get("ack"),
                "port": configured.get("port") or port,
            }
        )
        return 0 if configured.get("ok") else 1

    result = send_config(
        args.port,
        args.ssid,
        args.password,
        args.panel_url,
        args.token,
        args.name,
        extras_from_args(args),
    )
    emit(result)
    return 0 if result.get("ok") else 1


if __name__ == "__main__":
    raise SystemExit(main())

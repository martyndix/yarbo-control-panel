# Merge bootloader + partitions + app into firmware-factory.bin (USB flash at 0x0).
# PlatformIO's firmware.bin is the application only; writing that at 0x0 overwrites the bootloader.

Import("env")

from pathlib import Path


def merge_factory(source, target, env):
    import shutil
    import subprocess

    build = Path(env.subst("$BUILD_DIR"))
    app = Path(str(target[0]))
    bootloader = build / "bootloader.bin"
    partitions = build / "partitions.bin"
    factory = build / "firmware-factory.bin"
    platform = env.PioPlatform()
    framework = Path(platform.get_package_dir("framework-arduinoespressif32"))
    boot_app0_src = framework / "tools" / "partitions" / "boot_app0.bin"
    boot_app0 = build / "boot_app0.bin"
    if not boot_app0_src.is_file():
        raise Exception("boot_app0.bin is missing from the Arduino-ESP32 package.")
    shutil.copy(boot_app0_src, boot_app0)
    for path in (bootloader, partitions, app, boot_app0):
        if not path.is_file() or path.stat().st_size < 32:
            raise Exception(f"{path.name} is missing after the firmware build.")
    python = env.subst("$PYTHONEXE")
    images = ["0x0", str(bootloader), "0x8000", str(partitions), "0xe000", str(boot_app0), "0x10000", str(app)]
    args_underscore = ["-o", str(factory), "--flash_mode", "dio", "--flash_freq", "80m", "--flash_size", "16MB", *images]
    args_hyphen = ["-o", str(factory), "--flash-mode", "dio", "--flash-freq", "80m", "--flash-size", "16MB", *images]

    # Use the esptool that ships with the ESP32 platform. The panel's Python
    # environment only has its own copy after Install USB tools.
    tools = []
    candidates = [env.subst("$OBJCOPY")]
    package = platform.get_package_dir("tool-esptoolpy")
    if package:
        candidates.append(str(Path(package) / "esptool.py"))
    for candidate in candidates:
        if candidate and Path(candidate).is_file() and [python, candidate] not in tools:
            tools.append([python, candidate])
    tools.append([python, "-m", "esptool"])

    print("Merging USB factory image (bootloader + partitions + app) …")
    detail = ""
    for tool in tools:
        for sub, args in (("merge_bin", args_underscore), ("merge-bin", args_hyphen)):
            proc = subprocess.run([*tool, "--chip", "esp32s3", sub, *args], check=False,
                                  stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
            if proc.returncode == 0:
                if not factory.is_file() or factory.stat().st_size < 1024:
                    raise Exception("firmware-factory.bin was not created.")
                return
            if not detail:
                detail = (proc.stdout or "").strip()[-400:]
    raise Exception("esptool merge_bin failed: %s" % detail)


app_bin = Path(env.subst("$BUILD_DIR/${PROGNAME}.bin"))
factory_bin = app_bin.parent / "firmware-factory.bin"
# An earlier failed merge leaves firmware.bin behind, and PlatformIO would skip
# the merge on the next build. Rebuild firmware.bin so the merge runs again.
if app_bin.is_file() and (not factory_bin.is_file() or factory_bin.stat().st_mtime < app_bin.stat().st_mtime):
    app_bin.unlink()

env.AddPostAction("$BUILD_DIR/${PROGNAME}.bin", merge_factory)

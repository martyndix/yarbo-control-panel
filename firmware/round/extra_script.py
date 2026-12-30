# Merge bootloader + partitions + app into firmware-factory.bin (USB flash at 0x0).
# PlatformIO's firmware.bin is the application only; writing that at 0x0 overwrites the bootloader.

Import("env")

def merge_factory(source, target, env):
    import shutil
    import subprocess
    from pathlib import Path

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
    args_hyphen = [
        "-o",
        str(factory),
        "--flash-mode",
        "dio",
        "--flash-freq",
        "80m",
        "--flash-size",
        "16MB",
        "0x0",
        str(bootloader),
        "0x8000",
        str(partitions),
        "0xe000",
        str(boot_app0),
        "0x10000",
        str(app),
    ]
    args_underscore = [
        "-o",
        str(factory),
        "--flash_mode",
        "dio",
        "--flash_freq",
        "80m",
        "--flash_size",
        "16MB",
        "0x0",
        str(bootloader),
        "0x8000",
        str(partitions),
        "0xe000",
        str(boot_app0),
        "0x10000",
        str(app),
    ]
    print("Merging USB factory image (bootloader + partitions + app) …")
    last = None
    tools = [[python, "-m", "esptool"]]
    bundled = env.subst("$OBJCOPY")
    if bundled and Path(bundled).is_file():
        tools.insert(0, [python, bundled])
    for tool in tools:
        for sub, args in (("merge_bin", args_underscore), ("merge-bin", args_hyphen)):
            proc = subprocess.run([*tool, "--chip", "esp32s3", sub, *args], check=False)
            if proc.returncode == 0:
                last = None
                break
            last = proc.returncode
        if last is None:
            break
    if last is not None:
        raise Exception("esptool merge_bin failed (exit %s)." % last)
    if not factory.is_file() or factory.stat().st_size < 1024:
        raise Exception("firmware-factory.bin was not created.")

env.AddPostAction("$BUILD_DIR/${PROGNAME}.bin", merge_factory)

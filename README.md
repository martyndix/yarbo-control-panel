# Yarbo PHP Control Panel

A lightweight **web control panel** for [Yarbo](https://www.yarbo.com/) robot mowers and snow blowers. Open it in any browser on your home network to view live status, drive manually, run plans, and manage your robot.

**Cloud MQTT controls:** Start / Dock / Stop / lights / drive use your **Yarbo app account** over Yarbo cloud MQTT (official `yarbo-data-sdk`). Recent Yarbo firmware closed LAN port **1883**, so this panel no longer uses local robot MQTT for control. Enter serial + account email/password under **Settings → Yarbo**. Maps and work plans also load via that account.

Home, UniFi, Powerwall, and Lymow modules are unchanged and do not need the Yarbo account.

This project was originally built to run on a **Raspberry Pi** (alongside Homebridge) as an always-on panel you can open from any phone, tablet, or computer on your LAN. It also runs fine on a Mac, Linux PC, NAS, or any machine with PHP — useful for development and testing.

Control and telemetry go through the official [Yarbo Data SDK](https://github.com/YarboInc/YarboDataSDK) cloud MQTT path (`yarbo-data-sdk`). Older LAN `:1883` reverse-engineering ([home-assistant-yarbo](https://github.com/markus-lassfolk/home-assistant-yarbo), [python-yarbo](https://github.com/markus-lassfolk/python-yarbo)) is no longer used for panel control after recent Yarbo firmware closed that port.

> **Disclaimer — read before use**
>
> This is **unofficial** software. It is **not** affiliated with, endorsed by, or supported by Yarbo. By using this project you agree that:
>
> - You use it **entirely at your own risk**.
> - The author accepts **no liability** for any damage, injury, data loss, property damage, robot malfunction, or any other harm arising from its use.
> - There is **no guarantee** that it will work with your robot, firmware version, or network setup.
> - Commands sent via this panel (including manual drive) can move or stop your machine and may conflict with the official Yarbo app.
> - The MQTT protocol is reverse-engineered and **may change** without notice in future Yarbo firmware updates.
>
> **⚠️ Manual control — test with extreme care**
>
> The Manual Drive D-pad can move the robot immediately. Before testing, clear the area completely — keep people, pets, furniture, walls, and other obstacles well out of the way in case of collision. Use only on open, flat ground; stay ready to release the pad or press Stop. You are responsible for avoiding collisions.
>
> If you are not comfortable with these risks, do not use this software.

---

## Screenshots

Sample telemetry and map data shown for illustration (fictional coordinates and network details).

<p align="center">
  <img src="docs/screenshots/panel-desktop.png" alt="Yarbo Control Panel — desktop view showing status, manual drive, and controls" width="720">
</p>

<p align="center">
  <em>Status, manual drive, plans, and controls — runs in any modern browser on your LAN.</em>
</p>

<p align="center">
  <img src="docs/screenshots/panel-location-map.png" alt="Location map mock showing live GPS marker, heading line, and Street/Satellite toggle" width="720"><br>
  <sub>Location Map mock-up (example data)</sub>
</p>

<p align="center">
  <img src="docs/screenshots/panel-location-map-satellite.png" alt="Location map example using satellite imagery with GPS marker overlay" width="720"><br>
  <sub>Location Map satellite example (sample GPS fix)</sub>
</p>

<table>
  <tr>
    <td align="center" width="50%">
      <img src="docs/screenshots/panel-status.png" alt="Status panel with battery, state, heading, and head type" width="100%"><br>
      <sub>Live status from MQTT</sub>
    </td>
    <td align="center" width="50%">
      <img src="docs/screenshots/panel-mobile.png" alt="Yarbo Control Panel on a phone-sized screen" width="280"><br>
      <sub>Mobile-friendly layout</sub>
    </td>
  </tr>
</table>

---

## What it does

Open the panel in a browser and you can:

- **View live status** — battery, working state, charging, heading, attached head type, error codes (polled every 5 seconds)
- **View live GPS on a map** — Leaflet map with Street/Satellite layers, robot position, heading line, and GPS lock status
- **View connection & health diagnostics** — network type/status (HaLow/4G/WiFi when available), **WiFi network name, signal strength, and security** (via `get_connect_wifi_name`), battery temperature, wireless charge telemetry, RTK status, and link diagnostics
- **Probe saved mowing areas** — decodes compressed `get_map` MQTT payloads and draws `areas` / `pathways` on the map (optional cloud fallback)
- **Control the robot** — lights, buzzer, pause, resume, return to dock, graceful stop (MQTT payloads aligned with python-yarbo / Home Assistant)
- **Run work plans** — load saved plans (local or cloud), start at a chosen percentage, delete plans
- **Head-specific controls** — mower blade height/speed or snow chute angle when the attached head is detected
- **Navigate to waypoints** — send the robot to a stored waypoint by index
- **Manual drive** — hold-to-drive D-pad (forward, back, left, right) via MQTT `cmd_vel`
- **PaperMono companion** — optional [M5Stack PaperMono SKU C153](https://docs.m5stack.com/en/core/PaperMono) e-paper remote: Home (Stop / Dock / Pause / Lights), plus Status, Health, and Plans pages. Flash from **Settings**, or download a USB setup kit for a laptop. See [PaperMono](#papermono-companion)
- **Vestaboard Note (optional)** — push 3×15 status (mowing / charging / idle / rain / error) over Local or Cloud API. Enable in **Settings**. See [Vestaboard Note](#vestaboard-note-optional)
- **Modules (v4)** — header switcher for Yarbo, Tesla Powerwall, Lymow, Home (Matter), and UniFi (Protect + Access). Powerwall: [docs/powerwall.md](docs/powerwall.md). Lymow: [docs/lymow.md](docs/lymow.md). Home: [docs/home.md](docs/home.md). UniFi: [docs/unifi.md](docs/unifi.md). Vestaboard live module is chosen in Settings, on the Note card pills, or **Rotate** to cycle views.
- **Paper Colour companion** — no-touch M5Stack PaperColor. Same Settings flash path as PaperMono: pick **Paper Colour**, then flash or download a USB setup kit. See [docs/papercolor.md](docs/papercolor.md).
- **Round AMOLED companion** — 1.75″ round touch display with the PaperMono features, its own settings per device, and a live preview. See [docs/round.md](docs/round.md).
- **Camera streams** — *not currently functional for most users* (see [Camera support](#camera-support-not-currently-working) below)

Opening the panel only watches live telemetry. It does **not** take the MQTT controller role, so a job already running in the official app should keep going. Starting a plan, going to a waypoint, or turning **Controller On** (needed for lights/drive) does take that role — only one app can command at a time.

---

## How it works

```
Browser  →  PHP web server  →  mqtt_agent.py  →  Yarbo cloud MQTT  →  robot
           (this project)      (yarbo-data-sdk)   (account login)     (controls + live status)

PaperMono / Paper Colour (optional):
E-ink tablet  →  HTTP JSON  →  this panel  →  cloud MQTT agent  →  robot
(pick hardware in Settings, flash/Wi-Fi over USB)

Maps / plans:
Browser  →  PHP  →  cloud_bridge.py  →  Yarbo cloud  →  robot data
                     (yarbo-data-sdk)     (same account)
```

| Path | Used for | Account needed? |
|------|----------|-----------------|
| **Cloud MQTT** | Live status, GPS, drive, controls, plans start/delete, waypoints | Yes — Yarbo app email/password + serial in Settings |
| **Cloud reads** | Saved maps and work plans | Same Yarbo account |

1. The browser loads a simple HTML/JS UI from the PHP built-in web server (or systemd on a Pi).
2. `scripts/mqtt_agent.py` keeps one cloud MQTT session (official SDK) and the panel talks to it on `127.0.0.1:8765`.
3. Commands publish on Yarbo cloud topics (`snowbot/{sn}/app/...`); telemetry comes from DeviceMSG subscriptions.
4. Map/plan loads use the same account via `cloud_bridge.py`.

GPS map fields (`latitude`, `longitude`, `altitude`, `fix_quality`, `gps_valid`) are parsed from `rtk_base_data.rover.gngga` when the robot reports a valid GNSS/RTK fix.

You need your Yarbo **serial number** and the **Yarbo app account** email/password (Settings → Yarbo). A local broker IP is no longer required.

---

## Requirements

| Requirement | Notes |
|-------------|-------|
| **PHP 8.1+** | CLI and built-in web server |
| **PHP zlib extension** | Usually included by default |
| **Composer** | To install the MQTT client dependency |
| **Internet access** | Panel host must reach Yarbo cloud (account login + MQTT) |
| **Python 3 + yarbo-data-sdk** | Required for Yarbo controls and map/plan reads (`./scripts/install.sh` puts it in `.venv`) |
| **PaperMono / Paper Colour / Round (optional)** | USB flash from Settings → **Companions**, or **Download USB setup kit** to flash from a Mac/Windows laptop. Pick hardware so the matching firmware is written. **Install USB tools** adds `pyserial` + `esptool` on the panel host. Building firmware needs PlatformIO. |
| **Vestaboard Note (optional)** | Local API (LAN + local key) or Cloud API (Vestaboard token). Enable in Settings. See [Vestaboard Note](#vestaboard-note-optional) |
| **ffmpeg** | Only relevant if experimenting with cameras (not working for most users — see below) |

---

## Quick start

### Raspberry Pi / Linux (recommended — 2 commands)

On a fresh **Raspberry Pi OS** or Debian/Ubuntu host:

```bash
git clone https://github.com/martyndix/yarbo-control-panel.git ~/yarbo
cd ~/yarbo && sudo ./scripts/install.sh --deps
```

**Dead SD / new card:** pack a first-boot kit with `./scripts/pi_sd_pack.sh`, flash Raspberry Pi OS Lite in Imager (SSH + user), then `./scripts/pi_sd_attach_boot.sh /Volumes/bootfs`. Details: [`deploy/pi-sd/README.md`](deploy/pi-sd/README.md).

This one command:

1. Installs PHP, Composer, Git, Python, and Docker (apt)
2. Runs `composer install` and creates `config.php`
3. Starts the Matter server used by the Home module (turn Home on later in Settings)
4. Installs and **enables a systemd service** so the panel starts on boot
5. Starts the panel immediately

Then open the URL printed at the end (e.g. `http://192.168.0.50:8080`), click **Settings → Yarbo**, and enter your **serial number** plus **Yarbo app email/password**. No need to edit `config.php` by hand.

If PHP and Composer are already installed:

```bash
git clone https://github.com/martyndix/yarbo-control-panel.git ~/yarbo
cd ~/yarbo && sudo ./scripts/install.sh
```

(`--deps` is only needed the first time on a bare system.)

### macOS / manual / development

```bash
git clone https://github.com/martyndix/yarbo-control-panel.git
cd yarbo-control-panel
./scripts/install.sh
./scripts/dev.sh
```

`./scripts/dev.sh` starts the **persistent MQTT agent** (controls/drive) plus the PHP panel. Prefer this over `php -S` alone — lights and drive need a long-lived controller session (same model as Home Assistant / python-yarbo).

Hard-refresh the browser after start, and **close the official Yarbo app** while testing controls.

Open **http://localhost:8080**, click **Settings → Yarbo**, and enter serial + Yarbo app email/password. For browser microphone features (Radio **Announce** Record), use **https://localhost:8443** (self-signed — accept once); Paper tablets keep using HTTP :8080. macOS has no systemd — keep the terminal open, or run on a Pi for always-on use.

### After install

| Step | What to do |
|------|------------|
| **Connect robot** | Pi/host needs internet to reach Yarbo cloud MQTT |
| **Configure** | Web **Settings → Yarbo** → serial + app email/password (writes `config.php` + `data/cloud-config.json`). Panel name stays under **Connection**. |
| **Lymow (unofficial)** | Settings → Modules → Lymow, then app email/password + camera IP. See [docs/lymow.md](docs/lymow.md) |
| **Home (Matter)** | Settings → Modules → Home. Panel updates install the Matter server on a Pi. Pair Hue Bridge / Apple share / any Matter code. See [docs/home.md](docs/home.md) |
| **UniFi** | Settings → Modules → UniFi, then console host + Protect API key and/or Access token. Tick devices to show on Home. See [docs/unifi.md](docs/unifi.md) |
| **PaperMono / Paper Colour / Round** | Settings → Companions — pick hardware, USB flash + Wi-Fi, or download a USB setup kit for a laptop. See [PaperMono](#papermono-companion), [docs/papercolor.md](docs/papercolor.md) and [Round](#round-amoled-companion) |
| **Vestaboard Note (optional)** | Settings → enable Vestaboard Note — Local or Cloud API. See [Vestaboard Note](#vestaboard-note-optional) |
| **Check status** | `sudo systemctl status yarbo-panel` (Linux with systemd) |
| **Update panel** | Settings → **Panel updates**, or `./scripts/update.sh` (see [Updating](#updating-an-existing-install)) |
| **Pi network** | On a Raspberry Pi with Wi-Fi, Settings → **Updates** → **Pi network** shows Ethernet or Wi-Fi and can save the Wi-Fi name and password. Ethernet is used first; Wi-Fi stays off while the cable is connected. Saving from the web page is enough; no SSH step. |
| **Move the SD card** | Settings → **Recovery** → **Move this SD card** updates the Pi OS, downloads a backup, and shuts the Pi down. After the card boots in the new board, the same page shows the RAM. |

The install script runs `composer install`, creates `config.php` if missing, creates the `data/` directory, and installs the Python `yarbo-data-sdk` package for cloud MQTT controls and map/plan reads.

## Vestaboard Note (optional)

Push a 3×15 status line to a Vestaboard Note via the [Local API](https://docs.vestaboard.com/docs/local-api/introduction) on your LAN or Vestaboard’s [Cloud API](https://docs.vestaboard.com/docs/read-write-api/introduction/). Enable it in **Settings → Vestaboard Note**, choose Local or Cloud, paste the matching credential, and use the flap mockup. When enabled, the same board also appears as a dashboard section. The Note updates in the background while the panel or MQTT agent is running (`scripts/panel.sh` / systemd) — the browser does not need to stay open. The panel writes when the message changes (at most every 15 seconds). A message from the Vestaboard app pauses live status for one hour, or until Quiet hours end overnight; the dashboard has **Resume previous status**. Optional **Quiet hours** (Settings) pause those writes overnight and show a custom 3×15 message instead. Full walkthrough: [`docs/vestaboard.md`](docs/vestaboard.md).

<p align="center">
  <img src="docs/screenshots/vestaboard-note.jpg" alt="Vestaboard Note mockup — YARBO IDLE, battery 96% with a green chip, READY" width="480">
</p>
<p align="center"><em>Note mockup from the panel — idle, battery, ready. The physical board is 3×15.</em></p>

## PaperMono companion

Built for **[M5Stack PaperMono SKU C153](https://docs.m5stack.com/en/core/PaperMono)** ([shop listing](https://shop.m5stack.com/products/m5papermono-with-lora-nfc-800x480-3-97-eink-display)): 3.97″ **480×800** portrait 4-level grayscale e-paper (ESP32-S3R8, SSD1677, FT6336G touch, NFC + LoRa on the board). Not [PaperMono-Lite (C153-Lite)](https://docs.m5stack.com/en/core/PaperMono-Lite). It has **no web browser**, so this panel flashes a small native firmware over USB. After that, the tablet polls the panel over Wi-Fi (HTTP JSON). The panel remains the MQTT brain.

**On the e-ink screen:** Home still has battery plus **Stop**, **Dock**, **Pause**, and **Lights**. The two user keys cycle **Home → Status → Health → Plans** (and back). Status and Health show the same tiles as the web cards. Plans lists work plans — tap a row, then **START**. No map, cameras, or hold-to-drive (e-ink is too slow).

1. Plug the PaperMono into the computer that runs this panel, **or** download a **USB setup kit** from Settings and flash from a Mac/Windows laptop (same first USB flash, different computer).
2. Open **Settings → Companions** and pick **PaperMono** (or **Paper Colour** for the Spectra 6 tablet).
3. Wait for firmware to finish building (it starts automatically when missing/stale), then enter 2.4 GHz Wi-Fi, the panel URL (how the tablet reaches this host), and flash — or **Download USB setup kit** if the tablet is not plugged into this host. **Build firmware** still forces a rebuild.

If USB ports fail to list on the panel host, use **Install USB tools** on that Settings page (`pyserial` + `esptool`). Away-from-Pi Mac/Windows steps: [`docs/papermono.md`](docs/papermono.md#set-up-away-from-the-panel).

<p align="center">
  <img src="docs/screenshots/papermono-home.png" alt="PaperMono e-ink home mock — battery 87%, Stop and Dock buttons" width="240">
  <img src="docs/screenshots/papermono-status.png" alt="PaperMono e-ink status mock — 100 percent, idle, Full, Dry 6" width="240">
  <img src="docs/screenshots/papermono-health.png" alt="PaperMono e-ink health mock — HaLow, WiFi, RTK" width="240">
  <img src="docs/screenshots/papermono-plans.png" alt="PaperMono e-ink work plans mock — Front lawn selected, START" width="240">
</p>
<p align="center"><em>Home, Status, Health, and Plans (mocks). Hardware keys change page. Not photos of a flashed device.</em></p>

<p align="center">
  <img src="docs/screenshots/papermono-setup.png" alt="PaperMono e-ink first-boot setup mock with USB cable" width="240">
</p>
<p align="center"><em>First boot (mock) — until Wi-Fi is sent over USB from Settings.</em></p>

## Round AMOLED companion

Built for the **Waveshare ESP32-S3-Touch-AMOLED-1.75** and **1.75C**: a 466×466 round AMOLED with touch, battery, motion sensor and speaker. It covers the same features as PaperMono in an interface laid out for the circle. One firmware image detects which board revision it is running on.

1. Open **Settings → Companions** and pick **Round**.
2. Click **Build Round firmware**. After the first build it rebuilds automatically with panel updates.
3. Enter 2.4 GHz Wi-Fi and the panel URL, then flash over USB or **Download Round USB setup kit**.
4. Pick the device under **Round settings** to change its display, menu, sound, alerts and quick replies. The circular preview updates as you edit.

<p align="center">
  <img src="docs/screenshots/round-companion.png" alt="Round companion lock screen, menu, Yarbo and Heat screens" width="720">
</p>
<p align="center"><em>Lock, Menu, Yarbo and Heat, rendered from the firmware interface code.</em></p>

Full details: [`docs/round.md`](docs/round.md).

## Updating an existing install

When new commits are published on GitHub, update your panel without losing `config.php` or `data/`.

**Requirements:** the panel must be installed with `git clone` (not a zip download).

### From the web UI (recommended)

1. Open the panel → **Settings**
2. Scroll to **Panel updates**
3. Click **Check for updates**
4. If an update is available, click **Update to latest** and confirm

On a Pi with systemd, the installer configures passwordless `sudo systemctl restart yarbo-panel` so the panel restarts automatically after updating. The browser waits for the panel to come back and reloads the page (a brief outage during restart is normal). The same update also installs Docker and starts the Matter server used by the Home module — no terminal steps.

**Pi network:** after this update, open **Settings → Updates → Pi network** and save the Wi-Fi name and password there. The panel uses the permission it already has for updates, so there is no separate SSH step. Ethernet stays first, and Wi-Fi stays off while the cable is connected.

### From the command line

```bash
cd ~/yarbo
./scripts/update.sh
```

Check only (no changes):

```bash
./scripts/update.sh --check-only
```

Manual equivalent:

```bash
cd ~/yarbo
git fetch origin main
git pull --ff-only origin main
composer install --no-dev --optimize-autoloader
sudo systemctl restart yarbo-panel   # if using systemd
```

If `git pull` fails because of local changes, stash or reset them first. `config.php` and `data/` are gitignored and are not overwritten.

Re-run `sudo ./scripts/install.sh` only if you need to refresh the systemd service or sudoers rule — not for normal code updates.

Legacy manual install (if you prefer):

```bash
composer install
cp config.example.php config.php
./scripts/dev.sh
# Then use the web Settings page — editing config.php is optional
```

---

## Installation by platform

### Raspberry Pi (recommended — always-on server)

Ideal for a Pi running 24/7 (e.g. next to Homebridge). Tested on Raspberry Pi OS with PHP 8.4.

**Full install (copy-paste):**

```bash
git clone https://github.com/martyndix/yarbo-control-panel.git ~/yarbo
cd ~/yarbo && sudo ./scripts/install.sh --deps
```

Open the URL shown in the terminal, then **Settings** → enter Yarbo IP and serial.

**What `--deps` installs:** `php`, `composer`, `git`, `python3`, and related packages via apt.

**What the installer configures automatically:**

- PHP dependencies (`composer install`)
- `config.php` from the example template
- `data/` directory for waypoints and optional cloud credentials
- **systemd service** `yarbo-panel` — enabled on boot, restarts on failure

**Useful commands after install:**

```bash
sudo systemctl status yarbo-panel     # is it running?
sudo systemctl restart yarbo-panel    # after manual config.php edits (Settings usually avoids this)
sudo journalctl -u yarbo-panel -f     # live logs
```

A printable quick-reference for Pi administration is in [`docs/yarbo-pi-commands.html`](docs/yarbo-pi-commands.html).

<details>
<summary>Manual Pi steps (if you prefer not to use the installer)</summary>

**1. Install PHP and Composer**

```bash
sudo apt update
sudo apt install -y php php-cli php-mbstring php-xml php-zlib composer unzip git
```

**2. Clone and run installer (without apt deps)**

```bash
git clone https://github.com/martyndix/yarbo-control-panel.git ~/yarbo
cd ~/yarbo && sudo ./scripts/install.sh
```

**3. Configure in the browser**

Open `http://<pi-ip>:8080` → **Settings → Yarbo** → serial + app email/password.

</details>

---

### macOS

```bash
brew install php composer python
git clone https://github.com/martyndix/yarbo-control-panel.git
cd yarbo-control-panel
./scripts/install.sh
./scripts/dev.sh
```

Open **http://localhost:8080** → **Settings → Yarbo** → serial + app email/password.

Keep the `./scripts/dev.sh` terminal open. **Do not use `php -S` alone** — that starts the web UI without the cloud MQTT agent and can leave status tiles blank (“Failed to Fetch”) on macOS.

macOS does not use systemd. For always-on hosting, use a Raspberry Pi with `sudo ./scripts/install.sh --deps`. Zip downloads cannot use Settings → Panel updates (that needs a `git clone`).

---

### Linux (Debian/Ubuntu and similar)

Same as Raspberry Pi:

```bash
git clone https://github.com/martyndix/yarbo-control-panel.git ~/yarbo
cd ~/yarbo && sudo ./scripts/install.sh --deps
```

Configure in the browser via **Settings** (no need to edit `config.php`).

**Fedora/RHEL** (install packages manually, then run the installer):

```bash
sudo dnf install php php-cli composer git python3 python3-pip
git clone https://github.com/martyndix/yarbo-control-panel.git ~/yarbo
cd ~/yarbo && sudo ./scripts/install.sh
```

---

### Windows

Not the primary target platform, but it works if you have PHP and Composer installed:

1. Install [PHP for Windows](https://windows.php.net/download/) (8.1+) and [Composer](https://getcomposer.org/download/)
2. Clone this repo in PowerShell or Git Bash
3. Run `./scripts/install.sh` (or `composer install` and copy `config.example.php` to `config.php`)
4. Start the panel: `./scripts/dev.sh` (Git Bash) so the MQTT agent starts with the UI
5. Open **http://localhost:8080** → **Settings → Yarbo** → serial + app email/password

For an always-on setup, a Raspberry Pi with `sudo ./scripts/install.sh --deps` is simpler.

---

### Docker

Docker is not included yet. The panel is a single PHP process with no database — a Pi or small Linux host with systemd is the intended deployment.

---

## Configuration

The installer creates `config.php` from `config.example.php`. **`config.php` is git-ignored** — never commit your serial number or network details.

**Recommended:** click **Settings → Yarbo** and enter **serial number** plus **Yarbo app email/password**. This writes `config.php` and `data/cloud-config.json` for you — no SSH or text editor required.

| Setting | Description |
|---------|-------------|
| `serial` | Robot serial number — set via **Settings → Yarbo** |
| `broker_host` | Legacy leftover (unused for control after cloud MQTT) |
| `broker_port` | Legacy leftover (unused for control) |
| `cameras_enabled` | `false` — leave this off. It only covers the old RTSP ports. Live view does not use it. |
| `camera_host` | Override RTSP host; `null` falls back to `broker_host` (experimental only) |
| `ffmpeg_path` | Path to ffmpeg binary (only needed if experimenting with cameras) |

Yarbo account credentials for cloud MQTT are stored in `data/cloud-config.json` (also via **Settings → Yarbo**), not in `config.php`.

---

## GPS map support

The panel now includes a **Location Map** card (Leaflet) showing live robot GPS and heading.

- Base layers: **OpenStreetMap (Street)** and **Esri World Imagery (Satellite)**
- Marker updates from `/api/status.php` every 5 seconds
- While a plan is running (and on the way home), a shared lime **mow trail** paints where the robot has been — every open browser sees the same path; it clears when the mower is back on the charge pad
- **Center on Yarbo** button (bottom-right on the map) recenters on the live GPS fix
- Map shows a clear message when no valid fix is available

Notes:

- GPS depends on the robot reporting valid `gngga` telemetry.
- Indoors / under cover / without RTK lock, `gps_valid` may be `false`.
- If coordinates are missing, move the robot outdoors and wait for lock.

---

## Saved mowing areas (Location Map)

Use **Load saved mowing areas** on the Location Map card to draw zones from the robot on the Leaflet map.

### How it works

1. **Cloud MQTT** — the panel loads maps via the same Yarbo account used for controls ([Yarbo Data SDK](https://github.com/YarboInc/YarboDataSDK) / `cloud_bridge.py`).
2. **Decode** — many firmware versions return `get_map` as a **base64 + zlib** compressed blob; the panel decodes this automatically.
3. **Convert to GPS** — local metres use the official SDK frame (**X west, Y north**). App maps use `areas` / `pathways` with per-zone `ref` (lat/lon) and `range` points. Pathways are drawn as lines, not filled polygons.

Map load can take **20–30 seconds** while the cloud bridge fetches and decodes map data.

After a successful load, zones are **cached in the browser** so a page refresh redraws them without another fetch. Use **Load saved mowing areas** again to refresh from the robot.

### Map zones (read-only)

| Control | Behaviour |
|---------|-----------|
| **Map zones** | Collapsed until opened; lists loaded zones with type colours |
| **Export GeoJSON** | Download the currently loaded zones |

This panel **never writes** map geometry to Yarbo (`save_clean_area`, `save_pathway`, `upload_cloud_map_backup`, and `map_recovery` are blocked). Edit boundaries in the Yarbo app. **Load map backups** is optional (a stored Previous Maps file for viewing). Enable **Settings → cloud fallback** if the phone uses Yarbo’s cloud.

CLI equivalents (optional, listen / discover only):

```bash
# Log MQTT while you save/edit a map in the Yarbo app (default 5 minutes)
php scripts/capture_map_mqtt.php 300

# Cloud listen (Yardstick / official app)
.venv/bin/python scripts/capture_map_cloud.py 180

# List candidate write commands (dry run only — probes are not sent)
php scripts/discover_map.php --probe-writes
```

Capture output: `debug/map-dumps/mqtt_capture_*.jsonl`  
Discovery output: `debug/map-dumps/map_discovery_*.json`

### In the UI

| Map data | Behaviour |
|----------|-----------|
| **Auto** | Local MQTT first, then cloud if enabled and local is empty |
| **Local MQTT only** | Robot broker only |
| **Cloud only** | Yarbo account + Python SDK on the Pi/host |

### Troubleshooting

| Symptom | What to try |
|---------|-------------|
| **No areas / timeout** | Robot powered on, same network as panel, port 1883 open. Wait 30s and click again. |
| **GPS ref warning** | Usually means `get_map` did not respond — not a missing `read_gps_ref`. Check MQTT connection; run discovery below. |
| **Empty but map exists in Yarbo app** | Save the map again in the official app, then reload. Try **Cloud** in Map data if local MQTT is silent on your firmware. |
| **Probe shows `get_map=data` but no draw** | Share a `debug/map-dumps/` file (see below) — payload format may need a small adapter. |

### CLI discovery (optional)

After creating/saving a map in the Yarbo app:

```bash
php scripts/discover_map.php
```

Output is written to `debug/map-dumps/map_discovery_YYYYMMDD_HHMMSS.json` for inspection.

---

## Optional cloud reads (map & plans)

Local MQTT remains the default for **all controls** (drive, pause, plans start/delete, etc.). Cloud is only used for **reading** map/plan data when you enable it in **Settings**:

1. Run `./scripts/install.sh` (or `sudo ./scripts/install.sh --deps` on a fresh Pi — installs `python3-pip` and `yarbo-data-sdk` automatically, including on Python 3.13+ / Debian externally-managed environments)
2. Open **Settings** in the panel
3. Enable cloud fallback, enter Yarbo account email/password, choose data source (`auto` / `local` / `cloud`)
4. Use **Test cloud connection** to verify the bridge

Credentials are stored in `data/cloud-config.json` (gitignored), not in `config.php`.

---

### Saved mowing areas

The Location Map card includes **Load saved mowing areas**. It calls `/api/map.php`, decodes compressed `get_map` payloads when needed, and draws mowing zones and pathways when the robot returns them.

On tested hardware, local MQTT `get_map` works when the robot is online and a map is saved in the Yarbo app. If local MQTT returns nothing on your firmware, use **Settings → cloud fallback** or set Map data to **Cloud**.

If areas still do not render, please share:

- `debug/map-dumps/map_discovery_*.json` from `php scripts/discover_map.php`
- Firmware version and whether a map exists in the Yarbo app
- The status line under the map button (includes probe hints like `get_map=data`)

---

## Connection & health diagnostics

The dashboard now includes a **Connection & Health** card with additional operational metrics when your firmware reports them.

Metrics shown:

- `connection_type` and `connection_status` (from `net_type` / `halow_status` when present, otherwise the lowest non-negative `route_priority` iface: `hg0` HaLow, `wlan0` WiFi, `wwan0` 4G)
- WiFi network name, signal strength (%), security, and IP (from MQTT `get_connect_wifi_name` when the robot is on WiFi)
- battery temperature (`battery_diagnostics.temperature_c` and `cells`); click Battery Temp in the panel to see each cell. Cached from MQTT `battery_cell_temp_msg` so idle acks do not blank the reading
- wireless charging voltage/current
- RTK status and fix quality
- RTCM age and route priority

Notes:

- Some robots/firmware variants do not expose all fields all the time.
- Missing values are shown as `—` by design.
- Connection labels are best-effort interpretations of Yarbo telemetry keys and may vary by firmware.

---

## Work plans & waypoints

The panel can manage saved work plans and waypoint navigation using the same MQTT commands as the [Home Assistant Yarbo integration services](https://github.com/markus-lassfolk/home-assistant-yarbo/blob/main/docs/services.md).

### Work plans

- **Load plans** — `read_all_plan` via `GET /api/plans.php` (cached in the browser; quiet refresh about once a day)
- **Start plan** — one `start_plan` message with `planId`, `id`, and `percent` (0–100) on the live controller session. The agent waits for the robot ack. Confirmations use the plan name.
- Create / delete plans in the Yarbo app — this panel does not manage them.

UI: **Work Plans** card → adjust start percentage → **Load plans** → **Start**.

Note: some robots/firmware only respond to `read_all_plan` when the robot is active or while a plan is running. If loading returns empty, try again after waking the robot or starting a job from the Yarbo app.

### Waypoints

- **Go to waypoint** — `start_way_point` with `index` (0–9999)
- **Named bookmarks** — save friendly labels mapped to robot indices in `data/waypoints.json` (panel-side; not on the robot)

UI: **Waypoints** card → save **Name** + **Robot index** → **Go** on a saved entry. Use the **⋯** menu to edit or delete.

The robot does not expose a documented MQTT command to list stored waypoint names (probed commands such as `read_all_way_point` returned no response on test hardware). Named bookmarks live on the panel server so you do not have to remember indices.

---

## Controls

Controls and manual drive talk through a **persistent MQTT agent** (`scripts/mqtt_agent.py` via `python-yarbo`, or `scripts/mqtt_agent.php` if the package is missing). Start with `./scripts/dev.sh` locally. Connect–disconnect-per-request is not used for lights/drive (that makes lights flash then turn off).

| UI control | MQTT command | Notes |
|------------|--------------|-------|
| Lights On / Off | `light_ctrl` | All 7 LED channels (ints 0–255). Optional **Settings → Yarbo → Auto lights off dock** turns them on off-pad between sunset and sunrise (background loop; uses Home Automations sun location). |
| Buzzer | `cmd_buzzer` | `state` + millisecond `timeStamp` |
| Pause | `planning_paused` | |
| Resume | `resume` | |
| Return to Dock | `wireless_charging_cmd` then `cmd_recharge` | `{cmd: 0}` then `{cmd: 2}` on the live controller session |
| Stop | `cmd_vel` 0, `dstopp`, `dstop`, `stop`, `stop_plan` | Immediate; no confirmation |
| Start work plan | `start_plan` | One message: `planId`, `id`, and `percent` (0–100) |
| Go to waypoint | `start_way_point` | `index` 0–9999 |
| Manual drive D-pad | `set_working_state` (`state: 1`) + `cmd_vel` | Hold to move; **test with extreme care in a clear area** (see safety warning above) |

---

## Cameras

Live view uses the same cloud video path as the Yarbo phone app. The robot's Wi-Fi address in Settings is not the video source. The pictures leave the robot through Yarbo's video service, and the panel on your home network receives them and draws them in the browser.

Press **Start live view** on the Yarbo page. The panel installs the video library when you use Settings → Panel updates → Update to latest. Watch over HTTPS (`https://<your-pi>:8443`) in Chrome or Edge.

Live view refuses to start, and stops if it is already running, while the robot reports **4G**. Wi-Fi and HaLow are allowed. Stopping live view also stops Smart Vision in the phone app, so the robot stops uploading. It does not send the command that pauses a running job.

**Restore previous version** in Settings returns to 4.0.388 (or the commit saved before a later update). Logins and Home rooms stay.

The old RTSP code is still in the tree and still does nothing useful on current firmware. Leave `cameras_enabled` false. These ports are the unused local path, not the live view:

| Camera | Documented port | Documented URL |
|--------|-----------------|----------------|
| Front | 19201 | `rtsp://HOST:19201/live/chn0` |
| Left | 19202 | `rtsp://HOST:19202/live/chn0` |
| Right | 19203 | `rtsp://HOST:19203/live/chn0` |
| Rear | 19204 | `rtsp://HOST:19204/live/chn0` |

Do not install ffmpeg or spend time on camera tunnels unless you have independently verified RTSP access on your specific unit.

---

## Security

- Yarbo controls use your **app account** over cloud MQTT — protect that email/password the same way you protect the official Yarbo app.
- Keep this control panel on your **LAN only** — do not port-forward port 8080 to the internet. Optional Paper tablet **Remote access** uses an outbound Tailscale Funnel (or an HTTPS URL you already have) that only exposes `/api/device.php` with a pairing token.
- **Manual drive**: test with **extreme care**. Clear the area of people, pets, and obstacles before using the D-pad; stay ready to release / Stop. Use only on open, flat ground.

---

## Anonymous usage ping

While the panel is running it sends an **anonymous ping** after a version change and about once a day (at most about once per 20 hours otherwise). This is so the project can see how many installs exist. It is **not** tied to your robot.

**Included:** a random install id (not your Yarbo serial), panel version, which modules are on (Yarbo / Powerwall / Lymow / Home / UniFi / Vestaboard), how many PaperMono and Paper Colour tablets are paired, and `linux` or `darwin`.

**Never included:** serial number, broker IP, GPS, emails, Tesla/Lymow secrets, tablet names, or LAN URLs.

To turn it off, set `YARBO_METRICS=0` in the systemd unit (`sudo systemctl edit yarbo-panel`) or in `config.php` (`'metrics_enabled' => false`), then restart the panel.

---

## Troubleshooting

| Problem | What to check |
|---------|---------------|
| Status shows an error | Settings → Yarbo → **Test cloud connection**. Check internet + account email/password + serial. |
| Blank tiles / “Failed to Fetch” | Start with `./scripts/dev.sh`, not `php -S` alone. `killall php` then retry. |
| Commands do nothing / start is cancelled | The official app and this panel cannot both command at once. Close the Yarbo app (or leave its remote-control screen) and try again. Watching status does **not** require closing the app. |
| Lights flash then off | Cloud agent not running — start `./scripts/dev.sh` and confirm Settings → Yarbo account is saved |
| Map looks flipped vs the phone app | Reload saved areas after v1.3.1 (local X is west, matching the official SDK). The phone app is often not north-up; compare satellite overlay to the real yard. |
| Page won't load | Is PHP running? `curl http://127.0.0.1:8080/api/status.php` |
| Pi service won't start | `sudo journalctl -u yarbo-panel -n 50` — check PHP path in the service file |
| Zip / SD-kit tarball cannot update | Settings updates need a `git clone`. On the Pi: `curl -fsSL https://raw.githubusercontent.com/martyndix/yarbo-control-panel/main/scripts/pi_enable_git_updates.sh \| sudo bash -s -- ~/yarbo` (keeps `config.php` + `data/`). |
| Cloud login fails | Re-enter Yarbo app email/password under Settings → Yarbo; confirm the robot appears in that account |

**API smoke test:**

```bash
curl -s http://localhost:8080/api/status.php
curl -X POST -d "action=lights_on" http://localhost:8080/api/command.php
```

---

## Project structure

```
yarbo-control-panel/
├── CHANGELOG.md          # Release notes
├── config.example.php    # Template for config.php (created by install.sh)
├── public/               # Web root (index.php, assets, api/)
├── src/                  # MQTT client, telemetry, map, cloud helpers
├── scripts/
│   ├── install.sh        # One-command install (+ systemd when run with sudo)
│   ├── panel.sh          # MQTT agent + Matter agent + PHP panel (systemd and ./scripts/dev.sh)
│   ├── matter_agent.py   # Matter controller HTTP bridge to python-matter-server
│   ├── dev.sh            # Local/macOS wrapper around panel.sh
│   ├── lib/python_sdk.sh # Shared yarbo-data-sdk install helpers
│   ├── lib/matter_server.sh # Docker + python-matter-server for the Home module
│   ├── matter_setup.sh   # Settings button / no-terminal Matter setup
│   ├── update.sh         # Pull latest from GitHub, composer install, Matter server, restart panel + MQTT agent
│   └── cloud_bridge.py   # Optional Yarbo cloud map/plan reads
├── deploy/               # Reference systemd unit (install.sh generates the real one)
├── metrics-worker/       # Optional Cloudflare collector for anonymous install counts
└── docs/                 # Screenshots and Pi quick-reference (HTML)
```

---

## Changelog

Release notes: [`CHANGELOG.md`](CHANGELOG.md) — latest release **3.0.64** (2026-09-30).

---

## Credits

- Protocol and command reference: [home-assistant-yarbo](https://github.com/markus-lassfolk/home-assistant-yarbo) / [python-yarbo](https://github.com/markus-lassfolk/python-yarbo)
- MQTT client: [php-mqtt/client](https://github.com/php-mqtt/client)

---

## License and disclaimer

This is unofficial community software — **not affiliated with Yarbo**.

See the [disclaimer at the top of this README](#yarbo-php-control-panel) for the full terms. In short: **no warranty, no guarantee of fitness for any purpose, and no liability** to the author for any consequences of using this software. You assume all responsibility for how you use it and for the safety of people, property, and equipment around your robot.

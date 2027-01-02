# Round AMOLED companion

Firmware `1.4.9-round` for the **Waveshare ESP32-S3-Touch-AMOLED-1.75** and the cased **1.75C**. It gives the same features as [PaperMono](papermono.md) in an interface designed for a round screen.

| | |
| --- | --- |
| **SoC** | ESP32-S3R8 with 8 MB PSRAM |
| **Screen** | 466×466 CO5300 AMOLED, CST9217 touch |
| **Power** | AXP2101 battery management |
| **Motion** | QMI8658, used for lift to wake |
| **Sound** | ES8311 speaker and ES7210 microphones |
| **Network** | 2.4 GHz Wi-Fi. There is no LoRa radio, so Mail uses Wi-Fi only. |

One firmware image supports both revisions. At boot it looks for the original board's TCA9554 expander and PCF85063 clock chip. If neither answers, it uses the 1.75C pins for display reset, touch reset and the audio clock. The 16 MB partition layout fits both boards.

<p align="center">
  <img src="screenshots/round-companion.png" alt="Round companion lock screen, menu, Yarbo and Heat screens" width="720">
</p>

## First-time setup

On the **same machine that runs the panel**:

1. Plug the Round device in by USB-C.
2. Open the panel → **Settings → Companions** and choose **Round**.
3. Click **Build Round firmware**. The first build can take several minutes. After that, or once a Round device is paired, the panel rebuilds it automatically when it is out of date.
4. Refresh USB ports and select the device. If the list fails, click **Install USB tools**.
5. Enter 2.4 GHz Wi-Fi, the panel URL as the device will reach it on the home LAN (for example `http://192.168.1.50:8080`, not `localhost`), and a device name.
6. Open **Flash and setup kit** and click **Flash Round firmware & send Wi-Fi**. Leave Settings open until it finishes.

If flashing cannot connect, hold **BOOT** while plugging in USB-C and try again. **Send Wi-Fi only** reuses firmware that is already on the device.

Later updates go over Wi-Fi: click **Update** next to the device in the paired list.

## Set up away from the panel

1. On **Settings → Companions** pick **Round**.
2. Enter the **site** 2.4 GHz Wi-Fi, the panel URL the device will use there, and a device name.
3. Open **Flash and setup kit** and click **Download Round USB setup kit**.
4. Unzip the kit on a laptop and keep `firmware.bin`, `config.json`, `flash.py` and `README.txt` together.
5. Plug the device in by USB-C and run `python3 flash.py` on a Mac or `py flash.py` on Windows. The script installs `esptool` in a local `.venv`.
6. If flashing cannot connect, hold **BOOT** while plugging in and run it again. If it flashed but loops **No CFG_OK yet**, leave USB in on the setup screen and run `python3 flash.py --wifi-only`.

The zip contains the Wi-Fi password and pairing token, so keep it private. If you never use a kit, revoke its row in the paired list. Driver notes for Mac and Windows are in [docs/papermono.md](papermono.md#set-up-away-from-the-panel).

## Settings

Each Round device has its own settings. Choose it under **Round settings**, or click **Settings** next to it in the paired list. The circular preview shows the Lock, Menu, Mail and Alert screens and updates as you edit. Click **Save Round settings** and the device picks them up on its next poll.

| Group | Options |
| --- | --- |
| **Display** | Brightness, screen-off timeout, lock timeout, rotation, lock-screen content, lift to wake, accent colour (a saved preset, or any colour from the picker) |
| **Menu** | Which items show, their order and labels, and the page opened after unlocking |
| **Features** | Each extra control can be turned on or off and customised for that Round. See Features below |
| **Sound** | Volume, touch clicks, and staying quiet during night and quiet hours |
| **Alerts** | Message, Yarbo, Lymow, Powerwall and night door/window alerts, each with colour, Flash, Beep, and the screen it opens. Flash pulses the ring and turns the screen on, because the Round has no alert LED. Beep is optional and stays silent during night hours |
| **Mail** | Up to six quick replies |

## Features

Round firmware `1.4.4-round` reads these from the chosen Round's settings. House lights, covers, plugs and the TV still need to be assigned under **Companion HOUSE**.

| Feature | What it does |
| --- | --- |
| **Light level** | Tap a light to switch it. Hold a dimmable light to set the level. Hold a colour light to pick a colour, or a colour-temperature light to slide warm to cool |
| **TV input** | The TV screen lists the inputs the Hisense reports |
| **Radio on this speaker** | Pick a station, set this speaker's volume, and play |
| **Weather on the lock screen** | Outside temperature in Celsius or Fahrenheit, from the Home location |
| **Room temperature** | A chosen room sensor, or the first room with a temperature |
| **Blinds and covers** | Open, close, stop, or set a position. Hold to confirm open and close |
| **Camera still** | A still when the chosen camera, or the camera that alerted, sees a person, motion, or both |
| **Announce to one speaker** | A chosen speaker, or the Radio Player choice |
| **Timer** | A countdown that beeps, flashes the screen, or both when it finishes. Set the default minutes in Round settings, and change the minutes on the Round |
| **Night clock** | A dim clock during Vestaboard night hours, or between chosen times, only while the Round is plugged in. Press **PWR** to turn night mode off until those hours end |
| **Shake or double-tap** | Off until you turn it on. Opens House, Radio, Announce, or All off |
| **Vestaboard note** | A short note. Night and quiet hours still own the board |
| **Plug watts** | A metering plug on House shows its live watts |
| **Run a saved automation** | House lists automations that are on. Hold to run one. Editing stays on the web panel |
| **All off** | Hold to switch off the lights and plugs assigned to that Round |

The timezone is shared with the other companions. PaperMono and Paper Colour keep their own shared settings.

The header logo upload is shared. Round devices get a copy that keeps transparency, trims empty margins, and fits the lock screen at up to 200×108. An older saved logo is rewritten the next time a tablet downloads it.

Assign the 12 House buttons under **Companion HOUSE** in the Home settings. A Hisense TV on that list opens On/Off, volume, and mute.

## Navigation

- Swipe up on the lock screen to unlock.
- Swipe right from the left edge, or press **BOOT**, to go back.
- Swipe left and right to move between pages inside a section.
- Press **PWR** to lock and turn the screen off, the same way a phone locks. Press **PWR** again to wake the lock screen.
- After **Screen off after**, the Round locks and turns the screen off. A touch, **PWR**, **BOOT**, or lift to wake brings back the lock screen. It does not return to the page that was open.
- For a pocket, turn off **Lift to wake**. A touch can still light the lock screen. Swipe up to unlock before any control works. **Night clock** keeps a dim lock screen on during night hours only while the Round is plugged in. Press **PWR** to turn night mode off and keep the screen off until those hours end.
- Hold to confirm risky actions such as starting a robot, unlocking a door or powering off.

Commands show on screen straight away. If the panel rejects one, the screen goes back and shows a short message.

## Screens

| Screen | What it does |
| --- | --- |
| **Lock** | Clock, date, battery arc, Wi-Fi and remote indicator, unread mail, the logo, Vestaboard or both, and weather or room temperature when those features are on. When a logo is shown, the clock is smaller so the logo can be larger. With the logo and Vestaboard together, the clock sits lower and the Vestaboard sits lower inside the battery ring, with the date and temperatures under it. Vestaboard alone stays in the middle. If the Round has no Wi-Fi, or it cannot reach the panel, the lock screen says **No Wi-Fi** or **Panel offline**. At 20% or below, and not charging, it says **Low battery, recharge** |
| **Menu** | Up to eight icons around the rim. Drag around the ring to highlight one and see its summary, then tap to open it |
| **Robots** | Yarbo and Lymow with their pictures, and vacuums |
| **Yarbo** | A picture of the robot with its attached head, a battery ring with Stop, Dock and Pause, plus Status, Health, Plans and Lights pages. Start is disabled while rain is detected |
| **Lymow** | A picture of the mower, battery, status, zone picker, and Start, Pause, Resume, Dock and Cancel |
| **Vacuum** | Status, cleaning mode, room selection and controls |
| **Note** | The 3×15 Vestaboard with swipeable view chips. Views stay locked during night and quiet hours |
| **Power** | Powerwall charge ring with solar, home load and grid flow |
| **House** | The assigned lights, scenes, doors, covers and plugs. Tap a Hisense TV for On/Off, volume − / +, mute, and inputs when that feature is on |
| **Heat** | Swipe between heaters, set the temperature with the dial or −/+, and switch Heat/Off |
| **Access** | Doors and windows with last-change times, open items first, and hold-to-unlock |
| **Mail** | Inbox, messages with read receipts, reply and compose to All or one device, quick replies and a keyboard |
| **Device** | Battery, clock, connection, Home Wi-Fi, Travel Wi-Fi, Announce, and power off. Radio, timer, Vestaboard note, All off, and Camera appear when those features are on. Camera lists the panel cameras and opens the latest still |
| **Travel Wi-Fi** | Scan and join a network away from home, or type the network name and password when the network is hidden or the scan misses it. A phone hotspot works when there is no other Wi-Fi. The Round uses the same remote address as PaperMono |
| **Alerts** | Flash turns the screen on and pulses a coloured ring. Beep is optional and silent during night hours. Tap to open the chosen screen |

## Network

The device polls `GET /api/device.php?action=compact` about every 5 seconds while the screen is on and every 30 seconds while it is off. Networking runs on the second CPU core so touch stays smooth. It uses the same token, commands, Mail, remote access and update endpoints as PaperMono. Turn on **Remote access** in Settings → Companions before using Travel Wi-Fi.

**Locate** on a paired Round in Settings → Companions asks that Round to wake, flash, and beep. The beep also sounds during night hours. During night hours the panel warns first, and the Round shows **Night hours** on the Locate screen. The Round clears the request when it answers.

This board has Bluetooth LE only. A phone's Bluetooth internet sharing needs classic Bluetooth, which the ESP32-S3 does not have. Away from other Wi-Fi, join the phone hotspot from Travel Wi-Fi.

## Radio and announcements

Each paired Round device appears in the Radio Player speaker list. Tick it to play radio, AirPlay or an audio announcement on its speaker. This needs Round firmware `1.1.0-round` or later.

The panel converts the audio to 22.05 kHz mono PCM, and the device fetches it in short pieces from `GET /api/device.php?action=audio`. The device checks for new audio about every 1.5 seconds on the home network and every 4 seconds over remote access, including while the screen is off. Announcements always play from the beginning, and any radio they interrupted resumes afterwards.

The Radio Player volume slider sets the loudness. The Sound settings for the device cover alerts and touch sounds. While audio plays, the lock screen and the Device screen show what is playing. Tap that to open the Now Playing screen, where **Stop here** stops audio on that device and leaves other speakers playing.

Round firmware `1.3.1-round` and later can also send an announcement. The microphone path uses the ES7210 on both the 1.75 and the 1.75C. Open **Announce** from Device or Radio, hold the button, and speak for up to 20 seconds. The device uploads the recording to `POST /api/device.php?action=announce`. The panel plays it on the speakers already chosen in the Radio Player, or on the one speaker chosen in that Round's settings. If none are chosen, it plays on every available speaker. A radio station that was playing resumes afterwards. This also works over remote access.

## Development

```bash
pio run -e round -d firmware/round
```

`firmware/round/sim/` builds the same interface code for a desktop and writes each screen as an image. Build the firmware once first so the libraries are downloaded.

```bash
cd firmware/round/sim
cmake -S . -B build -DCMAKE_BUILD_TYPE=Release
cmake --build build -j8
mkdir -p /tmp/round-shots
build/round_sim /tmp/round-shots sample.json
```

Icons are generated into `src/ui/icons.h` by `firmware/round/tools/make_icons.py`. The Yarbo and Lymow pictures come from the cutouts in `firmware/round/tools/robots/`, and `firmware/round/tools/make_robots.py` turns them into `src/ui/robot_images.cpp`. When you change the firmware, bump `ROUND_FW_VERSION` in `src/version.h` and `FIRMWARE_VERSION_ROUND` in `src/YarboPaperDevice.php` together.

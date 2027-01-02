# Changelog

All notable changes to this project are documented in this file.

This project follows a simple Keep a Changelog style with newest entries first.

## [Unreleased]

### Added
- Pi SD recovery kit: `scripts/pi_sd_pack.sh` + `scripts/pi_sd_attach_boot.sh` + first-boot bootstrap so a fresh Raspberry Pi OS card can install the panel on first boot (`deploy/pi-sd/README.md`).

## [5.0.302] - 2027-01-02

### Fixed
- Host resources no longer shows fan helper errors about processes that have already exited.

## [5.0.301] - 2027-01-02

### Changed
- Host resources uses a fan speed slider when a Raspberry Pi fan is fitted. 0 is automatic, and 100 is the fan’s normal full speed. If the chosen speed is too slow to keep the Pi cool, the fan returns to automatic.

## [5.0.300] - 2027-01-02

### Fixed
- **Fan auto** stops holding the Raspberry Pi fan at full speed and puts it back under the normal temperature control.

## [5.0.299] - 2027-01-02

### Fixed
- **Fan full speed** keeps the Raspberry Pi fan at full speed until **Fan auto**. The temperature control was taking the fan back after a moment, while Host resources still said full speed and the page could show a gateway error.

## [5.0.298] - 2027-01-02

### Added
- Settings → Updates → Host resources shows the Raspberry Pi temperature. When a fan is fitted, **Fan full speed** forces the fan, and **Fan auto** puts it back under the normal temperature control.

## [5.0.297] - 2027-01-02

### Fixed
- Round firmware `1.4.9-round` moves the lock-screen clock down when the logo and Vestaboard are shown together, and moves the Vestaboard down inside the battery ring, so the time stays fully visible and the logo has more room. The settings preview uses the same spacing.

## [5.0.296] - 2027-01-02

### Added
- Round settings accent colour keeps the saved presets and adds a colour picker for any colour.
- Round firmware `1.4.8-round` lets you hold a colour light to pick a colour, or a colour-temperature light to slide warm to cool, the same way the desktop panel does. Dimmable lights still set the level on that screen.

## [5.0.295] - 2027-01-02

### Changed
- Round firmware `1.4.7-round` uses a smaller lock-screen clock when a logo is shown, and draws that logo larger. Logo and Vestaboard together keep the board in the middle.

## [5.0.294] - 2027-01-02

### Changed
- Companion logo upload measures the image, trims empty margins, and scales the artwork for the lock screens. E-paper gets a 240×240 PNG. Round keeps transparency and gets a logo up to 200×108. A logo already saved is rewritten the next time a tablet downloads it.

## [5.0.293] - 2027-01-02

### Fixed
- **Install Tailscale**, **Log in**, and **Start Funnel** run from Settings → Companions. The panel uses its existing website helper, so Tailscale setup does not need a command on the Pi. A failed install no longer says Tailscale was installed.

## [5.0.292] - 2027-01-02

### Added
- Round firmware `1.4.6-round` says **Panel offline** or **No Wi-Fi** on the lock screen, prompts to recharge at 20% or below, and can open a camera still from Device. Travel Wi-Fi can scan or take a typed network name, including a phone hotspot. **Locate** on a paired Round in Settings → Companions makes that Round ring and flash, including during night hours. During night hours the panel warns before Locate beeps.

## [5.0.291] - 2027-01-01

### Added
- Companions settings show which firmware is up to date and which still needs a build. **Update** starts that build, and **Update all** queues the rest so they build one at a time.

## [5.0.290] - 2027-01-01

### Changed
- Round firmware `1.4.4-round` ends the Timer with Beep, Flash screen, or Both. The option to turn assigned lights off is removed. A Round that still had that old choice uses Both.

## [5.0.289] - 2027-01-01

### Changed
- Round firmware `1.4.3-round` runs the night clock only while the Round is plugged in, and **PWR** turns night mode off until those hours end. Each Round alert has Flash, Beep, and a screen choice. Flash turns the screen on so the ring can pulse. Beep is optional and stays silent during night hours. The Round timer is called Timer. Round settings set the default minutes, and the Round can change the minutes with − and + without replacing that default.

## [5.0.288] - 2027-01-01

### Changed
- Round firmware `1.4.2-round` locks and turns the screen off after the screen-off timeout, and waking shows the lock screen. Alert Flash is the ring on the screen. The Round has no alert LED, so the ring flashes only while the screen is on.

## [5.0.287] - 2027-01-01

### Changed
- Round firmware `1.4.1-round` puts the lock-screen Vestaboard in the middle, a little larger, and keeps it inside the battery ring. The date and temperatures sit under the board. When the logo is shown, the time, date, and temperatures are smaller. The Round settings preview uses the same layout.

## [5.0.286] - 2027-01-01

### Added
- Round firmware `1.4.0-round` adds optional House, radio, lock-screen, camera, timer, night clock, gesture, Vestaboard note, plug watts, automation, and All off controls. Each Round keeps its own on/off switches and custom choices under **Settings → Companions → Round settings**.

### Changed
- Round settings are grouped into Display, Menu, Features, Sound, Alerts, and Mail, with the preview beside the chosen group.

## [5.0.285] - 2027-01-01

### Added
- Hisense TV volume on Home: − / +, a level slider, and Mute, using the same VIDAA login as On/Off. Assign the TV under Companion HOUSE and Round firmware `1.3.2-round` opens those controls from the House list.

## [5.0.284] - 2027-01-01

### Fixed
- Round firmware `1.3.1-round` records Announce from the ES7210 microphones on the Waveshare 1.75 and 1.75C. The previous image listened on the microphone pin but never started that chip, so a recording could be silent. Speaker playback is unchanged.

## [5.0.283] - 2026-12-31

### Fixed
- Home **Download backup** and the SD rescue Home backup keep the saved Vestaboard date messages. Restore puts that list back. The Recovery backup zip already includes the Vestaboard settings file.

## [5.0.282] - 2026-12-31

### Fixed
- Saving a Vestaboard date message adds that date and keeps the dates already saved. If the chosen date is already saved, the panel says so before Save replaces it.

## [5.0.281] - 2026-12-31

### Fixed
- Saved Vestaboard date messages can be edited and deleted. Each saved date has **Edit** and **Delete**. Edit loads the message so the flaps, date, or yearly repeat can be changed and saved again.

## [5.0.280] - 2026-12-31

### Added
- Vestaboard date messages can repeat every year on the same date. Tick **Every year on this date** before saving. A message saved for one exact date still wins on that day.

## [5.0.279] - 2026-12-31

### Added
- Date messages can start from what the Vestaboard is showing now. **Use current display** copies that 3×15 into the editor so you can pick a date and save it.

## [5.0.278] - 2026-12-30

### Added
- Round firmware `1.3.0-round` can record from the device microphone and send an announcement. Hold the button on Announce, opened from Device or Radio. The panel plays the clip on the speakers already chosen in the Radio Player, or on every available speaker if none are chosen.

## [5.0.277] - 2026-12-30

### Fixed
- PaperMono and Paper Colour firmware builds no longer fail with `esptool merge_bin failed` when USB tools are not installed. Builds use the esptool that comes with the ESP32 toolchain and recreate a missing USB factory image.
- One failed firmware build no longer stops the other companions from building. A failed automatic build waits 30 minutes before it tries again.
- The Companions firmware status shows the progress and errors of the selected companion only.

## [5.0.276] - 2026-12-30

### Changed
- Panel updates and companion firmware builds now leave headroom for the house. They run on at most half of the CPU cores at low priority and slow down while the rest of the machine is busy. A firmware build pauses when free RAM runs low and stops if RAM stays critically low. Settings → Updates → Host resources shows what is being limited.
- Automatic firmware builds wait until a panel update has finished and the panel has had three minutes to settle. **Build firmware**, **Flash** and the USB setup kit build in the background, one build at a time.
- The Pi OS update in Recovery runs on half of the CPU cores at low priority.

### Fixed
- A firmware build requested from Settings now starts straight away.

## [5.0.275] - 2026-12-30

### Added
- Round firmware `1.2.0-round` shows pictures of Yarbo and Lymow on their screens, the Robots list, the menu and their alerts. The Yarbo picture follows the attached head: mower, snow blower, leaf blower or the bare core.

## [5.0.274] - 2026-12-30

### Added
- Round companions can be ticked as speakers in the Radio Player. They play radio, AirPlay and audio announcements, and the Radio Player volume slider sets their loudness. The Radio Player also appears when a Round device is paired and UniFi is off.
- Round firmware `1.1.0-round` shows what is playing on the lock screen and Device screen, with a **Stop here** button that stops audio on that device.

## [5.0.273] - 2026-12-30

### Added
- Round AMOLED companion for the Waveshare ESP32-S3-Touch-AMOLED-1.75 and 1.75C. Firmware `1.0.0-round` in `firmware/round/` brings the PaperMono features to a circular touch interface, with rim gauges, swipe navigation, hold-to-confirm actions, Mail quick replies and an on-screen keyboard.
- Settings → Companions has a Round card with build, USB flash and setup kit controls, per-device Round settings and a live circular preview.
- Round devices receive the uploaded logo with its transparency kept, so it sits cleanly on black.

### Changed
- E-paper companions is now **Companions**, and PaperMono HOUSE is now **Companion HOUSE**, which also lists Round devices.

## [5.0.272] - 2026-12-27

### Fixed
- Settings → Recovery can download the SD card backup even when PHP zip support is missing. Unreadable files are skipped instead of failing the whole zip.

## [5.0.271] - 2026-12-27

### Added
- Settings → Recovery can update the Pi OS, download a backup, and shut the Pi down before moving the SD card. After the new Pi boots, the same page shows how much RAM it has.

## [5.0.270] - 2026-12-27

### Changed
- The empty Manual Drive section is gone. The direction pad stays with the cameras.
- Waypoints and Head controls start hidden. Turn them on under Settings → Yarbo → Yarbo dashboard sections.

## [5.0.269] - 2026-12-27

### Fixed
- Saving Pi network from Settings works after a panel update. The page no longer asks for an SSH command before it can change Wi-Fi.

## [5.0.268] - 2026-12-27

### Added
- Settings → Updates shows **Pi network** on a Raspberry Pi that has Wi-Fi. You can save the Wi-Fi name and password. If the Pi is on Ethernet, Settings says so, Wi-Fi stays off, and the cable stays the connection. Other computers do not get this setting.

## [5.0.266] - 2026-12-25

### Added
- Settings → Vestaboard Note can save a 3×15 message for a chosen date. On that day the Note shows it by default. Smart Display still follows a robot that is out, Night hours still shows a door or window open alert, and the date message replaces the house-secure screen while everything is closed.

## [5.0.265] - 2026-12-25

### Changed
- Settings, and Home **⚙️**, start with each section closed. Tap a heading to open that section.

## [5.0.264] - 2026-12-25

### Added
- Home **⚙️** can control **Shelly** relays and plugs (Gen1 and newer Plus/Pro) after an optional login, and **HTTP switches** the same way as the Homebridge plugin. HTTP switches default to stateful with a status URL. Inveo relays use toggle URLs and Basic login after the device asks for it.

## [5.0.263] - 2026-12-15

### Added
- Settings password fields have a **Show** button: tap to reveal the saved secret (Yarbo, Lymow, Powerwall, UniFi, Vestaboard, TaHoma, and typed Wi-Fi). **Hide** clears a revealed saved value again so Save still means “leave blank to keep”.

## [5.0.262] - 2026-12-15

### Changed
- Settings tidy: **Appearance** is colour scheme + panel name only; **Connection** tab removed; Yarbo / Vestaboard / Powerwall / Lymow each hold their dashboard section visibility; **Recovery** opens the SD rescue pane (it no longer bounced to Connection).

## [5.0.261] - 2026-12-15

### Fixed
- **Homebridge** colour tiles that still showed as `Homebridge 28…` are hidden: any name starting with Homebridge is treated as the bridge host unless it clearly names an accessory (Lamp, Light, Plug, …). The Home card also drops those tiles in the browser as a backup.

## [5.0.260] - 2026-12-15

### Fixed
- **Homebridge** tiles named like `Homebridge 28` (node/id suffix) no longer show as colour lights on Home. Only real accessory names (e.g. Homebridge Lamp) stay.

## [5.0.259] - 2026-12-15

### Added
- Settings → Updates shows **Host resources**: live CPU and RAM use, plus a spare-capacity verdict (fine / close to the limit / not enough headroom) for Matter, cameras, Homebridge, and updates.

## [5.0.258] - 2026-12-14

### Fixed
- **Homebridge** still showed as a colour light after 5.0.257 because Link Matter had saved `names["N:1"] = "Homebridge"` in `home.json`, renaming the bridge endpoint after filters ran. Home now drops that forced label (and clears leftover names), and commission no longer writes it.

## [5.0.257] - 2026-12-14

### Fixed
- Linked **Homebridge** Matter no longer appears on Home as a fake light (On / colour / Time of day). The bridge host itself is skipped; real accessories behind it still show.

## [5.0.256] - 2026-12-14

### Fixed
- Home no longer crashes with `str_contains(): … int given` when `home.json` has bare numeric name/room keys (PHP stores those keys as ints). That error showed as a duplicated Matter server line and hid normal Home content.

## [5.0.255] - 2026-12-14

### Fixed
- Hisense **Add TV** writes the typed IP to disk before probing the set, so an offline / not-yet-discoverable TV is kept even if the probe hangs or the following Home reload fails.
- Home shows that saved TV tile immediately after Add TV, and a Matter dashboard failure still returns Hisense/TaHoma rows from disk instead of an empty Home.

## [5.0.254] - 2026-12-14

### Fixed
- Home pairing / TV / TaHoma forms no longer open when the card is empty unless ⚙️ manage is pressed (that looked like Settings stuck on).
- Home dashboard load failures no longer duplicate “Empty response” under Set up Matter server, and `/api/home.php` returns JSON instead of a blank 500 when the dashboard throws.
- Homebridge **Link Matter** waits for an already-running Matter server instead of recreating Docker mid-link (that race left “disk 0 files”).
- Matter agent host copies no longer overwrite a rich `data/matter-server` fabric with an empty container view; container recreate backs up fabric JSON first.
- **Set up Matter server** restores `chip.json` from `home-pre-matter-link` / `matter-server-pre-recreate` / `chip.json.backup` when the fabric folder looks empty.

## [5.0.253] - 2026-12-14

### Fixed
- Homebridge Matter link no longer deletes the Home device cache when the bridge has no accessories yet (that made rooms and lights look wiped and Home could 500 while Matter was busy).
- Matter link snapshots `home.json`, automations/GPS, device cache, and Hisense/TaHoma settings to `data/home-pre-matter-link/` first, and refuses to invent a blank Homebridge `config.json`.
- Automations/GPS writes are atomic so a crash mid-save cannot leave an empty location file.

## [5.0.252] - 2026-12-14

### Fixed
- Settings → Home → Homebridge version no longer shows the apt wrapper’s stub `0.0.0`; it prefers the real `homebridge` package / `dpkg` version.

### Changed
- Home card no longer shows a Homebridge link; open Config UI from **Settings → Home → Open Homebridge** only.

### Added
- Settings → Home → Homebridge **Config UI address**: optional custom URL (subdomain or other host). Blank keeps the default same-host port 8581 link.

## [5.0.251] - 2026-12-14

### Added
- Settings → Home → Homebridge: local status monitor (systemd service, UI port, Homebridge / Config UI / Node versions, apt package update hint) and **Update Homebridge** to upgrade the apt package. Plugin updates stay in Config UI; no Homebridge admin password is stored.

## [5.0.250] - 2026-12-14

### Added
- Settings → Home → Homebridge: optional **Link Matter to this panel on install** (and a **Link Matter** button after install) enables Homebridge’s Matter bridge and commissions it directly into this panel — no Apple Home hop. Soft-fails separately from install; only Matter-capable plugins show devices here.

## [5.0.249] - 2026-12-14

### Added
- Settings → Home → **Install Homebridge** installs the official Homebridge package on the Pi (Config UI on port 8581). When it is running, **Open Homebridge** appears in Settings and a small **Homebridge** link shows on the Home card.
- Settings → Home → **Update Node.js** runs Homebridge’s `hb-service update-node` from the panel (Config UI often cannot). Shows the current Node version; on 32-bit Pi OS it stays on Node 22.

## [5.0.248] - 2026-12-13

### Changed
- Home ⚙️ add panel: Matter, Hisense TV, and Somfy TaHoma are separate labelled sections with dividers so the pairing form is easier to scan.

## [5.0.247] - 2026-12-13

### Fixed
- Somfy TaHoma **Load covers** now keeps the PIN / host / token when the gateway is offline or times out, and tells you the details were saved. Tap Load covers again later to pull shutters once the switch is online.

## [5.0.246] - 2026-12-13

### Fixed
- Hisense **Add TV** now saves the typed IP even when the set does not answer (off, asleep, or not on this network). The TV tile appears as unreachable until it comes online; Show code / On-Off still wait for a live connection.

## [5.0.245] - 2026-12-13

### Fixed
- Home **Add room** (and delete room / add group / save scene) did not refresh while ⚙️ Manage was open, so the new room only appeared after a full page reload. Manage mutations now force-refresh, and Add room paints immediately from the save response.
- **Add device** after an 11-digit / Matter code could also leave a stale list while Manage was open if the Home reload was aborted — forced reloads now retry once.

### Changed
- Long Home / Map / Cameras / Drive / Plans / UniFi help copy is behind compact **i** info popups instead of occupying the page.

## [5.0.244] - 2026-12-11

### Fixed
- Location Map **Cloud map read timed out after 20s**: live zone load waited only 12s for cloud MQTT (process kill at 20s). It now waits longer, retries once, and points at **Load map backups** when still empty (common after a fresh Pi rebuild with no local map cache).

## [5.0.243] - 2026-12-11

### Fixed
- Weather **fetch_failed** on the Pi when CLI `curl` reaches met.no but PHP curl does not: forecast HTTP now falls back to `curl -4`, and `php scripts/weather_refresh.php --verbose` prints coords / result.

## [5.0.242] - 2026-12-11

### Fixed
- Red banner **Yarbo cloud login or MQTT timed out** while Settings → Yarbo **Test cloud connection** succeeds: a slow status poll no longer gets rewritten as a bad password. It now says the panel status is slow / Retrying.

## [5.0.241] - 2026-12-11

### Fixed
- Vestaboard Weather: prefer **met.no** over Open-Meteo (Open-Meteo often returns **503** from home networks while met.no still works).

## [5.0.240] - 2026-12-11

### Fixed
- Settings → Home **Save location** no longer waits on Open-Meteo / Vestaboard (that hung Funnel and showed Safari **Load failed**). Coords save immediately; forecast refresh runs in the background.

## [5.0.239] - 2026-12-11

### Fixed
- Vestaboard Weather **OFFLINE / NO FORECAST**: if Open-Meteo is unreachable from the Pi, fall back to met.no; the Note card explains why Weather is offline.

## [5.0.238] - 2026-12-11

### Fixed
- Panel update **insufficient permission … .git/objects**: `update.sh` fixes root-owned `.git` files and fetches as the panel user so `sudo` updates no longer block the next `git fetch`.

## [5.0.237] - 2026-12-11

### Fixed
- Panel **Check for updates** / **git fetch failed**: retry fetch with HTTP/1.1, show the real git error, and keep **Update to latest** enabled so a temporary GitHub/DNS blip does not leave the Pi stuck.

## [5.0.236] - 2026-12-11

### Fixed
- Vestaboard Weather stayed **OFFLINE** after saving a location: Open-Meteo fetch now prefers IPv4 and retries, saving location reports whether the forecast worked, and Weather pages are written again when the forecast returns (instead of being skipped as “offline”).

## [5.0.235] - 2026-12-11

### Fixed
- **Update to latest** over Funnel/Cloudflare no longer re-runs a slow `git fetch` before starting the background job (that hung until **That command timed out**). The UI also treats poll timeouts as “still restarting” instead of failing the update.

## [5.0.234] - 2026-12-11

### Changed
- Home location (latitude/longitude) lives under **Settings → Home** with **Save location** and **Use this panel**, so Vestaboard Weather and sunrise/sunset no longer require saving an automation. Automations only link to that setting.

## [5.0.233] - 2026-12-11

### Changed
- Lymow Settings: Apple / Google sign-in is an **optional** collapsed section under the normal email/password form, so password login stays unchanged when that already works.

## [5.0.232] - 2026-12-11

### Added
- Lymow Settings: **Sign in with Apple / Google** via Cognito Hosted UI — open the link, continue with Apple, paste the failed `myapp://callback/?code=…` URL (DevTools → Network if needed). Region must be set (not Auto). Refresh uses the Hosted UI token endpoint for federated sessions.

## [5.0.231] - 2026-12-11

### Fixed
- Lymow Settings **Sign in** often showed **Lymow cloud helper timed out** — login no longer waits a full MQTT battery window inside the PHP helper; clearer error when Sign in with Apple / Google has no Cognito password.

## [5.0.230] - 2026-12-11

### Fixed
- SD kit / first-boot installs from `yarbo-panel.tgz` had **no `.git`**, so Settings → Panel updates said **Not a git clone**. Bootstrap now prefers `git clone` when the network works; offline tarball installs can convert with `scripts/pi_enable_git_updates.sh` (keeps `config.php` + `data/`).
- Lymow Settings sign-in: Cognito **ResourceNotFoundException** (`User pool client … does not exist`) — each AWS region now uses its own app client id (EU / US / AU / Asia), and an explicit Region no longer falls through to other pools (which overwrote the real login error with that message).

## [5.0.229] - 2026-12-11

### Fixed
- Pi install: drop non-existent apt package `php-zlib` (zlib ships with PHP on Debian) so first-boot `--deps` no longer stops with **Unable to locate package php-zlib**.

## [5.0.228] - 2026-12-11

### Fixed
- Pi SD attach: Imager **v2** (no `firstrun.sh`) no longer overwrites Imager `user-data` with the kit-only cloud-init (that dropped SSH/user). Existing `user-data` is wrapped as multipart cloud-config plus Yarbo bootstrap; `network-config` is left alone.

## [5.0.227] - 2026-12-09

### Added
- Settings → **Recovery**: upload the Mac SD-rescue `.zip` (or `yarbo-home-backup.json`) and apply Home (stable IDs), module configs (UniFi / TaHoma / Hisense / Powerwall / …), Yarbo login, and optional Matter fabric through the web UI — no scp required.

## [5.0.226] - 2026-12-09

### Added
- Mac helper `scripts/pi_sd_rescue_mac.sh`: insert the old Pi SD, run with `--wait` — mounts the Linux (ext4) partition (macFUSE/ext4fuse), copies `config.php` + `data/`, and builds `yarbo-home-backup.json` on the Desktop for Home ⚙️ restore.

## [5.0.225] - 2026-12-09

### Added
- Home: **Somfy TaHoma** covers — under ⚙️ paste the gateway PIN and a **Developer Mode** local token from the TaHoma app, then **Load covers**. Shutters, awnings, and screens appear as tiles with Open / Close / Stop and a % open slider when the motor reports position (Overkiz local API on `:8443`).

## [5.0.224] - 2026-12-09

### Added
- Home ⚙️ backup: **Restore stable IDs only** — same existing `yarbo-home-backup` JSON, but skips Matter `node:endpoint` ids (Hue `13:…`, IKEA `86:…`, buttons, …) that change after a new fabric, so a blank-SD restore brings back UniFi doors/sensors/cameras/relays, rooms, and UniFi-only scenes/automations without Unavailable Hue/IKEA ghosts. Full **Restore from file** is unchanged.

## [5.0.223] - 2026-12-08

### Fixed
- Home: room On/Off toasted **Room partly failed: Could not control that Hue light…** when one leftover/rematch endpoint failed while the real lights already moved — those rematch errors are soft when anything succeeded, and leftover / no-OnOff rows are skipped from the room wave.
- Home: USL-Relay **In 1 / In 2** (Cellar inputs) vanished from Ungrouped on every Protect sensors refresh, then came back on the relays refresh — sensor refresh now keeps relay-input rows.

## [5.0.222] - 2026-12-08

### Fixed
- Home: light On/Off tiles stayed stale for minutes (or never caught up) on a large Hue Bridge — while subscriptions were up the agent only polled 12 endpoints every 45s, and a lagging background Off could wipe a Then/tap On after the short sticky window. On/Off now sweeps several slices about every 10s, recent commands stay protected from conflicting POLL reads for ~25s, and a scene wave re-polls those lights immediately. Matter agent **v204**.

## [5.0.221] - 2026-12-08

### Fixed
- Home: scene/automation miss detection now keys off the POLL On/Off reading, not fire-pass sticky alone — a lagging Hue Off after Then On still triggers a resend instead of looking “confirmed” because sticky still said On. Matter agent **v203**.

## [5.0.220] - 2026-12-08

### Fixed
- Home: kitchen (and other) lights turned On by automations stayed Off on the panel — scene fire-poll sticky-wrote a lagging Hue Off over the fire-pass On. Verify only sticky-patches confirming reads, and a successful command re-asserts the intended On/Off for the tile. Matter agent **v202**.

## [5.0.219] - 2026-12-08

### Fixed
- Home: scene fire-poll verify now reads On/Off on the POLL Matter channel instead of CMD, so a large room Off does not starve interactive taps while checking who moved. Matter agent **v201**.

## [5.0.218] - 2026-12-08

### Fixed
- Home: large scenes / room Off crawled one light at a time and often stopped early — each Bridged child waited a full CHIP ack (~3s) plus retries. Scenes now **fire** On/Off (and simple brightness) with short CHIP tries in parallel, **poll** On/Off who moved, and **resend** only misses. Hue still serializes per Bridge gate so interactive taps are not starved. Matter agent **v200**.

## [5.0.217] - 2026-12-08

### Fixed
- Home: room / group On/Off toasted **Room partly failed: Matter agent is not running** while single light taps still worked — the batch `commands` wave used spawn=false and did not restart a recycled agent, so one missed HTTP reply failed the whole room. Room/group waves now restart and retry, treat “not running” as transient, and fall back to overlapped singles when the wave HTTP dies.

## [5.0.216] - 2026-12-08

### Fixed
- Home: device count jumped around (often ~50 lower) while watching — a busy Hue Bridge `get_nodes` can omit child On/Off, flatten drops those endpoints, and the live/cache lists were replaced with that thin snapshot. Partial node lists now keep the previous endpoints for that Bridge, disk rebuild unions remembered ids, and the status line shows how many are **hidden** (remotes) so they are not mistaken for missing. Matter agent **v199**.

## [5.0.215] - 2026-12-08

### Fixed
- Home: Bathroom window (and other MYGGBETT / Matter contacts) stayed **Closed** while Apple Home showed Open — sleepy Thread contacts often miss BooleanState subscriptions, and only occupancy was background-polled. Contacts now get the same StateValue poll. Matter agent **v198**.

## [5.0.214] - 2026-12-08

### Fixed
- Home: taps often toasted **The panel is busy — try again** or failed while the light already moved — HTTP timeouts were labeled busy, and soft failures reverted the optimistic On/Off. Timeouts are distinct from busy, soft failures reconcile live state instead of blind revert, and Hue Bridged On/Off that CHIP-acks late returns success with the intended state. Matter agent **v197**.

## [5.0.213] - 2026-12-08

### Fixed
- Home: Workbench, Light, and IKEA temp sensors still vanished after a refresh — climate/heater adopt rewrote orphan Hidden ids onto the live device, and `rememberDevices` could overwrite a just-saved room/Unhide with a stale whole-file write. Orphan hides are dropped (not promoted), remember/adopt persist under the lock, and Hue rematch no longer re-hides a roomed id. Matter agent **v196**.

## [5.0.212] - 2026-12-08

### Fixed
- Home: Workbench and Light kept returning to Hidden after Unhide or room assign — hide fingerprints were kind-specific (`switch|workbench` vs `light|workbench`), so a kind flip or rematch re-hid them. Unhide/room assign now clear every kind for that name, reveal across kinds, and roomed devices are not fingerprint-rehidden.

## [5.0.211] - 2026-12-08

### Fixed
- Home: Hue lights still toasted **Matter server timed out (13:150 On) [matter v194]** after the quiet retry — the first CHIP miss reset the CMD websocket, so the retry was a cold reconnect that also timed out. Hue On/Off no longer tears down CMD on timeout, gets a longer CHIP budget, and retries on the live session. Matter agent **v195**.

## [5.0.210] - 2026-12-08

### Fixed
- Home: Pond and other Hue lights intermittently toasted **Matter server timed out (13:136 On)** while a second tap worked — Bridged-child CHIP misses under a busy Bridge had no quiet retry. On/Off now retries once on the same endpoint, then once on a PartsList alt, before background recovery. Matter agent **v194**.

## [5.0.209] - 2026-12-08

### Fixed
- Home: Hide / Unhide did not stick — empty `hidden` was treated as “restore from backup”, Unhide often left `hidden_keys` so the next poll re-hid the device, and remote auto-hide ignored Unhide. Manual Hide/Unhide now wins (`revealed_keys`), fingerprints clear on Unhide, and bak no longer re-hides after Unhide all.

## [5.0.208] - 2026-12-08

### Fixed
- Home: single light taps still toasted **Matter command timed out [matter v192]** — every On rematched through `home.json.lock` while Home polls auto-hid remotes on that same lock, so CHIP started too late for PHP’s budget. Healthy Bridged endpoints skip rematch on tap; auto-hide only locks when new ids/keys appear; light commands wait 16s. Matter agent **v193**.

## [5.0.207] - 2026-12-08

### Fixed
- Home: after **5.0.206**, Off / Living Room taps felt sluggish then toasted **Matter command timed out** — a scene held the Hue Bridge gate for the whole wave (and overlapped other CMD traffic), so interactive taps waited out PHP’s 12s cut-off. Gate is per CHIP call again; Hue brightness still skips the extra bare On. Matter agent **v192**.

## [5.0.206] - 2026-12-08

### Fixed
- Home: large Hue scenes / automations still felt like a long serial queue after **5.0.204** — brightness sent a bare On plus MoveToLevelWithOnOff (two CHIP calls per light). Hue brightness now uses MoveToLevelWithOnOff alone (IKEA still gets On-then-level). Matter agent **v191**.

## [5.0.205] - 2026-12-08

### Fixed
- Home: Hue dimmer / tap dial remotes kept coming back after Update (often three copies under each Hue Bridge heading). They are now auto-hidden like buttons, and hides also store a stable `kind|name` fingerprint so rematch can re-apply to every live endpoint — not just one id. Manage → node headings get **Hide all**; the browser also skips remotes on the dashboard.

## [5.0.204] - 2026-12-08

### Fixed
- Home: a 20-light scene toasted **The panel is busy — try again** then finished ~30s later — the browser aborted at 20s while PHP kept going, and parallel Matter waiters burned the Hue Bridge budget. Scenes now use a 120s client wait, run as one Matter agent `commands` job with a shared Hue deadline, and say “still running” if the browser does abort. Matter agent **v190**.

## [5.0.203] - 2026-12-08

### Fixed
- Home: hidden devices came back after Update when Hue rematch moved ungrouped rows — rematch now seeds from `hidden`, PHP and the Matter agent repair orphaned hidden ids onto the live endpoint, and bak recovery restores `hidden` when the live list is empty. Matter agent **v189**.

### Added
- Home Manage: **Hide all** on the Ungrouped heading hides every device that is not in a room (one locked write).

## [5.0.202] - 2026-12-08

### Fixed
- Home: walking the house felt like a slow one-at-a-time queue — automation Thens that fire together now overlap Matter commands (curl_multi), scenes/rooms/groups fan out in parallel waves (Hue Bridged children still serialize safely inside the agent gate), brightness-only looks skip a separate On round-trip, and the adaptive colour pass waits until a tick that did not just fire sensor lights.

## [5.0.201] - 2026-12-08

### Fixed
- Home: hidden devices came back after Hue rematch left `hidden` on the old id — hide/unhide now uses the shared `home.json` lock, and refresh repairs orphaned hidden entries onto the rematched live id.
- Home: large scenes / room / group commands failed part-way (busy/timeout toast) — Matter version ping is skipped per device in a batch, Hue taps are paced (~120ms) with one busy/timeout retry, and majority success returns ok with a soft warning instead of failing the whole scene. Matter agent **v188**.

## [5.0.200] - 2026-12-08

### Fixed
- Home: room/group assigns still vanished after Hue rematch when `home.json` was locked — live ids moved while rooms stayed on the old id. Rematch now retries the lock and refuses to move live rows until disk meta follows. Also refuses remapping onto another Home device’s endpoint (Fountain plug vs Pond Wall Light bulb cross-control), treats **Fountain** as a plug by name, and stops bulk plug rematch from scanning the whole light map. Matter agent **v187**.

## [5.0.199] - 2026-12-08

### Fixed
- Home: tapping **Fly Killer** (Hue plug stuck on junk endpoint `13:2`) toasted **Hue endpoint 13:2 is not a Bridged device — waiting for rematch** while **Fountain** (already on a Bridged child) worked — listen dumps often keep `BSB003` labels on the On/Off child, so rematch never saw the real name when other lights were already named. Junk-endpoint rematch now forces a live attribute flatten (Bridged-parent names), treats Fly Killer as a plug, and retries with RPC before refusing the tap. Matter agent **v186**.

## [5.0.198] - 2026-12-08

### Fixed
- Home: moving lights into rooms/groups (and renames) still vanished after Manage on small homes — `recoverUserMeta` treated ≤3 rooms / &lt;8 assigns as a “sample” and replaced live assigns from a richer `home.json.bak` on every load. Recovery now only rebuilds rooms when they are completely empty, and never clobbers live names/assigns while organizing. Hue plugs (Fly Killer / GRILLPLATS) classify by name, reject brightness/colour commands, and stay On/Off-only. Matter agent **v185**.

## [5.0.197] - 2026-12-08

### Fixed
- Home: renaming lights and moving them into rooms/groups looked saved, then vanished — Matter rematch/plug repair rewrote `home.json` without a lock and could drop room/name keys on endpoint remap. PHP and the agent now share a `home.json.lock`, rematch keeps the device’s room/name/group, and Manage waits for in-flight meta saves before refresh. Matter agent **v184**.

## [5.0.196] - 2026-12-08

### Fixed
- Home: tapping several Hue lights quickly backed up and toasted **Matter server timed out (13:152 Off)** — the browser chains single-device commands, and the Matter agent runs one CHIP On/Off at a time per Hue Bridge (fresh try after queue, still under PHP’s ~12s). Matter agent **v183**.

## [5.0.195] - 2026-12-07

### Fixed
- Home: tapping **Fly Killer** (Hue plug stuck on junk endpoint `13:2`) toasted **Hue endpoint 13:2 is not a Bridged light — waiting for rematch** — rematch now finds the Bridged child even when Hue still types it as a light, forces plug, and repairs bad plug endpoints on refresh. Matter agent **v182**.

## [5.0.194] - 2026-12-07

### Fixed
- Home: **GRILLPLATS Plug** (and other plugs whose Matter/Hue type is On/Off light) no longer shows as a light with a brightness slider — name/product `plug` / GRILLPLATS / INSPELNING classifies as plug and strips dimmers. Matter agent **v181**.

## [5.0.193] - 2026-12-07

### Fixed
- Home: after a Pi reboot Hue worked again, then a couple of flaky light taps toasted **Hue Bridge is reconnecting [matter v179]** and blocked the rest — healthy Bridges no longer escalate those misses to full Hue ready (POLL poke only; ready still runs when listen/available is down). Successful taps clear the miss streak. Matter agent **v180**.

## [5.0.192] - 2026-12-07

### Added
- Settings → Panel updates → **Reboot Pi** does a full Raspberry Pi OS reboot (double confirm). Uses the existing Matter root helper so it works after Update without a fresh install. **Restart panel** still only reloads the yarbo-panel service.

## [5.0.191] - 2026-12-07

### Fixed
- Home: after **5.0.190**, Hue taps toasted **Matter server is busy (13:150 On) [matter v178]** while recovery ran — full Hue ready interviewed the Bridge on the **CMD** channel for up to 90s and wedged every On/Off. Ready interviews now use **POLL** (45s), and Hue taps return a clear reconnecting message instead of fighting for CMD slots. Matter agent **v179**.

## [5.0.190] - 2026-12-07

### Fixed
- Home: after **5.0.189**, Hue taps answered under budget but still failed with **Matter server is busy (13:150 On)** and **Matter server timed out (13:49 On)** — prefer-alt / Level stacks on the request path contended CMD slots and wandered endpoints, while a weak POLL session poke never restored Bridged children when the Bridge looked healthy. Hue On/Off is back to one CHIP try (Dec 1 shape); repeated child timeouts escalate to full Hue ready (interview/rematch, Matter restart when the session is empty). Matter agent **v178**.

## [5.0.189] - 2026-12-07

### Fixed
- Home: Hue On/Off / brightness still toasted PHP **Matter command timed out [matter v176]** when primary CHIP timed out and alt/Level retries each started a fresh **9s** wall clock (stacked past PHP’s 12s empty-body cut-off). One shared deadline now covers the whole tap; retries only run while budget remains. Matter agent **v177**.

## [5.0.188] - 2026-12-07

### Fixed
- Home: Hue taps toasted **Matter server timed out (13:2 On)** — rematch/alt could aim at Hue Bridge root/proxy endpoints. Bridged light/plug rematch and On/Off now require endpoint ≥ 10, refuse CHIP on junk endpoints, and rematch or return a clear error instead. Matter agent **v176**.

## [5.0.187] - 2026-12-07

### Fixed
- Home: after alt rematch, CHIP still failed with **Matter server timed out (13:150 On)** — Bridge children can look subscribed while `device_command` has no usable session. Prefer PartsList over same-name siblings, never rewrite plugs onto light alts, and poke a short Hue interview on the POLL channel after light timeouts (does not wedge CMD). Matter agent **v175**.

## [5.0.186] - 2026-12-07

### Fixed
- Home: Hue taps answered under budget but CHIP still failed with **Matter server timed out (13:149 On)** — Home often still stores the Bridged parent endpoint while On/Off lives on a PartsList child. Light taps now prefer that alt endpoint before CHIP, and on timeout do one short On/Off or LevelWithOnOff retry on the alt. Brief cache for Hue fabric disk reads. Matter agent **v174**.

## [5.0.185] - 2026-12-07

### Fixed
- Home: Hue Spot taps could still toast PHP **Matter command timed out** after **5.0.184** when the CMD websocket send/connect lock or Docker start blocked past the CHIP wait. Hue On/Off now has a hard **9s** wall clock, timed send + connect locks, no Docker start on that path, 4s CHIP try, and errors include `[matter v173]`. Light/plug commands force-recycle a stale agent like vacuum. Matter agent **v173**.

## [5.0.184] - 2026-12-07

### Fixed
- Home: Hue Spot taps still toasted PHP **Matter command timed out** when an 8s CHIP try plus Hue ready/interview on the same CMD channel overran the 12s client cut-off. Hue On/Off now uses a 5s CHIP budget, skips listen kick on that path, and only rematches in the background when the Bridge is already listening — no stacked interview/restart on every timeout. Errors include `node:endpoint`. Matter agent **v172**.

## [5.0.183] - 2026-12-07

### Fixed
- Home: **Fly Killer** kept brightness/colour until a tap rematched it. Home refresh now repairs misclassified Hue plugs from the live listen dump, and PHP strips plug light flags. Matter agent **v171**.

## [5.0.182] - 2026-12-07

### Fixed
- Home: Hue taps toasted **Matter command timed out** again from an 8s try plus a short retry. One CHIP try only. **Fly Killer** and other Hue plugs no longer keep brightness/colour after a bad light rematch — live plug kind wins and is written back to `home.json`. Matter agent **v170**.

## [5.0.181] - 2026-12-07

### Fixed
- Home: Hue taps still toasted **Matter server timed out** after the Bridge session recovered because Home kept old child endpoint numbers. Light taps now rematch that one id onto the live Bridge name from the listen dump before CHIP, with one short retry if the endpoint changes. Matter agent **v169**.

## [5.0.180] - 2026-12-07

### Fixed
- Home: Hue Matter diag showed dual Bridge + `listening=False` after Update because cleanup only ran on a light tap. **Run Hue Matter diag** now starts Hue ready (remove dead Bridge, interview live, restore listen). Matter agent **v168**.

## [5.0.179] - 2026-12-07

### Fixed
- Home: **Matter server timed out** on Hue taps after a dual Bridge / dead session. Hue ready now pauses light polls, interviews the live Bridge on the CMD channel, removes the dead Hue Bridge fabric node, and restores the known-good 8s command path with listen kick. Matter agent **v167**.

## [5.0.178] - 2026-12-07

### Fixed
- Home: **Matter command timed out** was PHP’s 12s cut-off while the agent stacked an 8s CHIP try, a second retry, and/or a Hue interview on the same CMD channel. Light taps now use one 6s try, skip Hue OnOff read-back, and Hue interview runs on the POLL channel so taps are not blocked. Matter agent **v166**.

## [5.0.177] - 2026-12-07

### Fixed
- Home: restore the known-good Hue On/Off command path (8s CHIP try, full slot wait, no per-tap “reconnecting” toast). Matter control of Hue is still `device_command` → Bridge `node_id` + child `endpoint` + OnOff cluster 6 — same as python-matter-server / Matter Bridge. Dual-Bridge node redirect and one quiet name rematch stay; endless reconnect spam does not. Matter agent **v165**.

## [5.0.176] - 2026-12-07

### Fixed
- Home: **Look for devices** no longer hangs for 3 minutes when the live Hue Bridge is marked available but has no CHIP session (no IPs). It restarts Matter or waits for the adopt reconnect job, then returns. Matter agent **v164**.

## [5.0.175] - 2026-12-07

### Fixed
- Home: after **Use live Hue Bridge**, the live Bridge is interviewed (and Matter restarted if rematch still has no names) in the background so Spot taps stop toasting **Matter server timed out** with a stale CHIP session. Light taps that still time out kick the same reconnect and say to wait ~1 minute. Matter agent **v163**.

## [5.0.174] - 2026-12-07

### Fixed
- Home: **Use live Hue Bridge** no longer waits on a live Hue `get_node` rematch (that toasted **Matter command timed out** under the 45s budget). Node remap returns immediately; endpoint rematch + listen run in the background. Matter agent **v162**.

## [5.0.173] - 2026-12-07

### Fixed
- Home: Spot lights that toasted **Matter server timed out** after a Bridge re-pair now rematch **that one** Home id onto the live Hue endpoint by name (kind-aware: plugs stay plugs), then retry once. **Use live Hue Bridge** also rematches existing Hue ids by name again (no full-fabric flatten / no probe). Matter agent **v161**.

## [5.0.172] - 2026-12-07

### Fixed
- Home: Hue light taps redirect onto the **live** Bridge node before the Matter command (node id only — no name rematch). Dead-Bridge timeouts no longer skip the remap. Hue Matter diag prints which Home ids still target dead vs live Bridge nodes. Matter agent **v160**.

## [5.0.171] - 2026-12-07

### Fixed
- Home: **step back** — **Use live Hue Bridge** only remaps dead Bridge node ids onto the live node (e.g. 12→13). Name rematch, Bridge flatten, and light probing are off again: those rewrote plugs/vacuums and dropped devices like Fly Killer. Light taps also no longer rematch Home ids. If Home looks wrong after recent Hue fixes, restore a Home backup, Restart panel, then Look for devices once. Matter agent **v159**.

## [5.0.170] - 2026-12-07

### Fixed
- Home: Hue rematch keeps plugs/relays as plugs (Fly Killer no longer picks up brightness/colour from a light endpoint). Rematch is kind-aware and unique. Matter agent **v158**.

## [5.0.169] - 2026-12-07

### Fixed
- Home: Hue rematch no longer maps lights onto generic Matter labels (`light` / `utility`) or collapses several Home lights onto one endpoint. It flattens the live Bridge like Look for devices, keeps unique real bulb names, and probes one rematched light. Matter agent **v157**.

## [5.0.168] - 2026-12-07

### Fixed
- Home: Hue taps no longer run a 15s `read_hue_child_controls` before On/Off (that was the **Matter command timed out** toast on Spot lights still marked Reading). Rematch prefers a live Bridge attribute dump over stale disk. Matter agent **v156**.

## [5.0.167] - 2026-12-07

### Fixed
- Home: Hue rematch fuzzy-matches custom names (e.g. Spot 2 Vestaboard → Matter Spot 2) and shows home/live label samples when rematch finds nothing. Light taps no longer run a blocking get_node rematch (that caused **Matter command timed out**). Matter agent **v155**.

## [5.0.166] - 2026-12-07

### Fixed
- Home: Hue rematch now uses Bridged Node parent names (not leftover `BSB003 N` child labels), so far more than a handful of lights get real endpoints after adopt. Post-adopt no longer runs `interview_node` on the command channel (that starved taps with **Matter server timed out**). Matter agent **v154**.

## [5.0.165] - 2026-12-07

### Fixed
- Home: after a Hue Bridge re-pair, **Use live Hue Bridge** rematches rooms from the live Bridge attribute dump (not the stale live-list endpoint numbers), so taps stop aiming at the wrong CHIP endpoints. Light commands no longer wait on inline Matter recover (that was the PHP “Matter command timed out” toast). Matter agent **v153**.

## [5.0.164] - 2026-12-07

### Fixed

- After adopting the live Hue Bridge, lights still toasted **Matter server timed out** while Apple Home / the Hue app worked: a second Bridge pairing can use different endpoint numbers, so blind `12:ep→13:ep` remaps aimed at the wrong CHIP endpoints. **Use live Hue Bridge** now rematches rooms by light name onto the live Bridge. Look for devices no longer Docker-restarts Matter when the live Bridge is already available (that hung on large fabrics / a new HomePod), and a stuck Looking… job expires after ~3 minutes. Matter agent **v152**.

## [5.0.163] - 2026-12-07

### Fixed

- After **Use live Hue Bridge** remapped onto the live node, light taps still toasted **Matter server timed out**: adopt kicked a full-fabric Hue refresh that kept CHIP busy. It now interviews only the live Bridge and arms the Hue subscribe watch in the background so On/Off can get through. Matter agent **v151**.

## [5.0.162] - 2026-12-07

### Fixed

- **Use live Hue Bridge** toasted **Matter command timed out** after a power cut: adopt waited on multiple slow `get_nodes` / full Hue refreshes under the panel’s 30s cut-off. Remap now uses one short POLL snapshot (disk fallback), rewrites Home + live ids immediately, and refreshes Matter in the background. Matter agent **v150**.

## [5.0.161] - 2026-12-07

### Fixed

- **Use live Hue Bridge** failed with **Need exactly one live Hue Bridge (live=3, dead=1)** after a power cut: SwitchBot / vacuum Matter nodes were counted as Hue Bridges because adopt fell back to any live `bridge=True` row. Adopt now matches Signify/Philips Hue Bridge nodes only (e.g. BSB003), so dead node 12 remaps onto live node 13. Matter agent **v149**.

## [5.0.160] - 2026-12-07

### Fixed

- Hue On/Off still failed after **5.0.156–5.0.159**: per-Bridge locking, long waits, and soft retries made Landing/Spot taps toast busy/timeout while the light stayed unchanged. Restored the pre-tonight slot-based command path (4 concurrent slots, 8s CHIP try, 12s/20s PHP waits, no soft retries). Matter agent **v148**.

## [5.0.159] - 2026-12-07

### Fixed

- Landing / Hue taps still toasted **Matter server is busy** and the light did not change: a global command slot was held while waiting on the Bridge lock (starving other taps), room On also fired a follow-up colour write per light, and the queue wait was shorter than a Bridge write ahead of it. Commands now queue only on the Bridge node (up to ~55s), room/group/scene skip the per-light colour follow-up, and room toggles wait/retry longer. Matter agent **v147**.

## [5.0.158] - 2026-12-07

### Fixed

- Hue taps still toasted **Matter command timed out** after **5.0.157**: the agent could wait ~24s for the Bridge lock plus two 10s CHIP tries (~44s), longer than PHP’s 40s cut-off, so the panel gave up while the write was still running. Queue/RPC budgets fit under that window, the browser waits a bit longer, and On/Off quietly retries once on timeout/busy. Matter agent **v146**.

## [5.0.157] - 2026-12-07

### Fixed

- Light taps after **5.0.156** could toast **Matter server is busy — try again** while another Hue Bridge write was in flight: command slots were taken before the per-Bridge lock, so other devices starved. Queue on the Bridge lock first (longer wait), then take a slot; Home waits up to ~40s. Matter agent **v145**.

## [5.0.156] - 2026-12-07

### Fixed

- Home light / plug taps could toast **Matter server timed out** while the Hue Bridge was busy re-subscribing: On/Off used a single 8s wait and several endpoints could hit the same CHIP node at once. Commands now wait longer with one retry, serialize per Matter node, and the panel gives the agent enough time. Matter agent **v144**.

## [5.0.155] - 2026-12-07

### Fixed

- Hisense TV On/Off could fail with a raw **The TV sent: …/sourcelist…** toast when the set answered with inputs but skipped `gettvstate`. A fresh source list now counts as on, gettvstate is asked once more while waiting, and the toast no longer dumps the MQTT payload.

## [5.0.154] - 2026-12-07

### Fixed

- Hue diag showed **two** Hue Bridge Matter nodes (e.g. 12 unavailable, 13 available) after the Bridge was paired twice — rooms stayed on the dead node. Settings → Updates now has **Use live Hue Bridge** to remap Home onto the live Bridge node. Diag calls this out explicitly. Do not pair the Bridge again. Matter agent **v143**.

## [5.0.153] - 2026-12-07

### Added

- Settings → Updates **Hue Matter diag**: CLI-style dump of agent/runtime, Pi LAN IPv4/IPv6 subnets, Hue Bridge availability, node IPs (when CHIP publishes them), mDNS/Thread hints, and a short next-step hint. Use this when Hue stays Unavailable after Look for devices / Bridge power-cycle. Matter agent **v142**.

## [5.0.152] - 2026-12-07

### Fixed

- Hue still **Unavailable (155)** after Look for devices on v140: Matter came back before CHIP finished re-subscribing the Bridge, and nothing kept refreshing availability. Look for devices now **stop/starts** Matter (force reconnect), arms an **8‑minute** passive get_nodes watch, and status shows “waiting for Hue subscribe”. If it still stays down after that, power-cycle the Hue Bridge (unplug ~10s) — do not re-pair. Matter agent **v141**.

## [5.0.151] - 2026-12-07

### Fixed

- Look for devices showed Safari **Load failed** while reconnecting Hue: Matter restart waited up to ~3 minutes inside the job, longer than the UI poll window, so status checks died on Funnel/network blips. Restart wait is short; the UI polls up to ~7 minutes and treats **Load failed** as a soft retry. Matter agent **v140**.

## [5.0.150] - 2026-12-07

### Fixed

- Hue still stuck **Unavailable** after Look for devices: starting a Matter restart and the scan job at the same time made the restart bail out because `scan_job_is_running()` was already true — a silent no-op. Look for devices now restarts Matter **inside** the scan worker first, then interviews. Status shows the last reconnect error/cooldown. Matter agent **v139**.

## [5.0.149] - 2026-12-07

### Fixed

- Hue still **Unavailable** after today’s recover attempts: compared to the last stable main (**39c3c24**, Dec 1), the new poll-loop soft-interviews every ~45s were hammering the Hue Bridge. Restored baseline behaviour — no auto interview from the poll loop; tap-to-recover keeps the old 45s/15s timeouts. **Look for devices** may restart Matter **once** (45‑minute cooldown) so CHIP can re-subscribe. Matter agent **v138**.

## [5.0.148] - 2026-12-07

### Fixed

- Hue lights that worked then went **Unavailable** again: today’s auto Matter **docker restart** was thrashing a large Hue Bridge (~150 lights). Each restart marks the whole Bridge unavailable until CHIP finishes re-subscribing. Auto restart is off; the agent only soft-interviews. Manual Matter reconnect keeps a **45‑minute** cooldown. Matter agent **v137**.

## [5.0.147] - 2026-12-07

### Fixed

- Hue could stay **Unavailable** after a Matter restart because the agent only waited ~16s for CHIP to re-subscribe a large Hue Bridge, then sat on a 15‑minute cooldown. Hue now escalates after one soft fail, waits up to ~90s after restart, retries sooner if Hue is still down, and **Look for devices** kicks a background Matter restart. Home status shows `agent v…` and `Hue Bridge unavailable (N)`. Matter agent **v136**.

## [5.0.146] - 2026-12-07

### Fixed

- All Hue lights could stay **Unavailable** forever while IKEA Matter lights still worked. Soft `interview_node` cannot mark the Hue Bridge available — Matter only does that after a live subscription. After soft recover fails twice, the agent now **restarts the Matter runtime in the background** (keeps the fabric; ~15 minute cooldown) so CHIP re-subscribes the Bridge without blocking Funnel/Home HTTP. Matter agent **v135**. Update the panel and wait a couple of minutes; do not pair the Hue Bridge again.

## [5.0.145] - 2026-12-07

### Fixed

- Tesla / Funnel **gateway 524** while Hue lights said **Unavailable**: auto Hue Bridge recover no longer stops the Matter container or runs long interviews on the request path, and **Look for devices** now starts a background job and polls (like Add device) so Cloudflare’s ~100s origin timeout is not hit. Matter agent **v134**.

## [5.0.144] - 2026-12-07

### Fixed

- All Philips Hue lights stayed **Unavailable** while IKEA Matter lights still worked. The Hue Bridge Matter node needed a real interview+wait (and, after repeated failures, a fabric reload / forced scan), not only a quick `get_nodes`. Home also restarts a stale Matter agent when the live states reply is below min version **133**, so an update actually loads the recovery. Do not pair the Hue Bridge again — update the panel, then optionally tap ⚙️ → **Look for devices** once.

## [5.0.143] - 2026-12-07

### Fixed

- Hue lights that say **Unavailable** while still working in the Hue and Apple Home apps recover faster. This panel talks to the Hue Bridge over Matter; when that Bridge node was marked unavailable, light polls skipped it and it could stay stuck until the 15‑minute scan. The agent now re-checks and briefly interviews those nodes about every 45 seconds (Matter agent **v132**). Room and group headers also show **Unavailable** when every member light is unavailable, instead of a misleading On/Off control.

## [5.0.142] - 2026-12-01

### Changed

- The Matter intro text on Home is hidden until you tap ⚙️. It still shows on an empty Home so first-time pairing hints stay visible.

## [5.0.141] - 2026-11-29

### Fixed

- Home taps no longer toast **Matter server is busy** while another light is recovering. Commands wait up to ~12 s for a free slot (four at once), and a long node reconnect no longer holds the slot or pauses every other control. Matter agent **v131**.

## [5.0.140] - 2026-11-29

### Fixed

- Home camera stills no longer stampede Protect (every tile fetched at once against one busy slot), which left Small / Workshop stuck and the live modal black with a busy error. Stills refresh one camera at a time, live view pauses that refresh and retries, and two snapshot fetches can run together.

## [5.0.139] - 2026-11-29

### Fixed

- Home, UniFi, and CCTV camera pictures no longer flicker black between snapshots. The last decoded JPEG stays on the tile while the next one loads; an unloaded image is kept invisible so it cannot cover that picture.

## [5.0.138] - 2026-11-29

### Fixed

- Hisense TV **On** after days off: the panel polls the set every few minutes while it still answers (keeps the MAC fresh), and when MQTT is gone On sends several Wake-on-LAN packets to the subnet and broadcast addresses, then retries with longer waits. Leave **Active Standby** / Wake on LAN (and Wake on Wireless) enabled on the set; Eco deep-sleep that powers the NIC off still cannot be woken by software.

## [5.0.137] - 2026-11-29

### Fixed

- Plug **Off queued** no longer freezes W/V/A on the tile. Completing Off from a meter update was pausing every plug poll (`poll_paused`), so values stuck until **Cancel off**. The agent keeps polling while queued; Home finishes Off from live watts after ~2 s below the limit. Matter agent **v130**.

## [5.0.136] - 2026-11-29

### Fixed

- Plug **Off queued** no longer sticks when the motor has stopped but ActivePower still shows a high watt reading (tile like `1099 W · 230 V · 0.000 A`). ~0 A is treated as idle so the queued Off can finish. Matter agent **v129**.
- Home / UniFi camera stills keep the previous picture visible while the next snapshot loads, instead of flashing black between refreshes.

## [5.0.135] - 2026-11-29

### Fixed

- PaperMono / Paper Colour pairings no longer disappear from Settings when tablet polls overlap a write. `data/papermono-devices.json` is saved atomically with a `.bak`; a torn read restores from the backup instead of saving an empty list over every tablet. If the list is already empty, plug each tablet in USB and use **Send Wi-Fi only** (or Flash) to pair again — the tablet token lives in that file, not on the panel update.

## [5.0.134] - 2026-11-28

### Added

- Home room door and window tiles show a muted **Last change …** caption under the name (same idea as Last motion, and the same stamp as the Doors tile). Matter contacts learn the time on Open↔Closed flips; Protect contacts use the controller stamp when present.

## [5.0.133] - 2026-11-28

### Fixed

- Home / UniFi camera live view no longer freezes on one Protect still (timestamp stuck on screen). Opening a camera refreshes snapshots while the modal is open; the MJPEG path keeps emitting frames while the browser stays connected instead of stopping after one still or 45 seconds of RTSP.

## [5.0.132] - 2026-11-28

### Fixed

- Automations that turn on dimmable lights (IKEA and others) now apply brightness **last** at **100%** (or the Then chip %) after colour / Time of day, so bulbs no longer stay on the last dim level. Matter brightness sends On then MoveToLevelWithOnOff at level 254, with MoveToLevel fallback. Matter agent **v128**.
- Hue wall-module load relays with a custom name (e.g. Workbench) promote to lights: green On/Off tile, room heading greens with them, badge says Light. Remotes stay switches. On/Off commands read the relay state back so the tile follows hardware instead of staying green from an optimistic tap.

## [5.0.131] - 2026-11-28

### Fixed

- Radio Player speaker ticks no longer snap back to the previous selection. Status polls were re-arming a Safari “ignore form restore” window every 2s, so real taps never posted `radio_targets` and the next poll forced the old boxes. Opening Radio Player clears that ignore; polls sync checkboxes without arming it. HomePod agent **v7**.
- HomePods that drop mid-station are pruned from Playing and restarted (about every 30s) while radio is still on. Icecast/HTTP ffmpeg pipes now reconnect like Protect talkback, Play retries a failed HomePod once, and the agent waits longer before claiming a remote stream started.

## [5.0.130] - 2026-11-28

### Fixed

- Hue wall-switch relays with On/Off show as lights: the name tile goes green when on and clears when off (same as other lights). Dimmer / tap dial remotes stay switches. Matter agent v127.

## [5.0.129] - 2026-11-28

### Fixed

- Home camera stills no longer jump on Safari when the picture refreshes. The frame size comes from a fixed 16:10 box (not the `<img>`), and the next still paints on a second layer before the old one is removed.

## [5.0.128] - 2026-11-28

### Fixed

- Home-tab camera stills keep their frame size while refreshing (decode-then-swap + aspect-ratio placeholder), so the room list no longer jumps when a picture reloads.
- Reloading the panel no longer calls `stop_pictures` on `pagehide` (that path could kill radio talkback). Form restores stay ignored for a minute after load.
- IKEA plug motor-mode **Off queued** can complete: after the live meter stamp ages, a lower node-list watt reading replaces a stuck high value so queued Off sees the load drop (Matter agent v126).
- Hue wall-switch relays with On/Off show a simple On/Off button and accept those commands (not a dead “Switch” label).
- Automations that turn on a dimmable light (including IKEA) now send brightness **100%** instead of bare On, which used to restore a dim last level.

## [5.0.127] - 2026-11-28

### Fixed

- Reloading the panel no longer stops radio. Three reload paths are closed: the update badge check no longer runs `stopLivePictures` (which could kill a recycled talkback ffmpeg PID), camera cleanup refuses radio/udp/adts processes, and the browser blocks Play/Stop/volume/speaker API calls unless they come from a real tap. Volume never kills streams; AirPlay “client gone” status no longer tears processes down on poll.

## [5.0.126] - 2026-11-28

### Fixed

- Radio no longer stops when the panel page is reloaded. A leftover Announcement `ends_at` on a normal station made every status poll time out and call HomePod **stop_all** (and kill talkback). Timeout handling is announce-only, volume no longer does a full stop+play, and speaker-tick updates while Playing never fall through to a rebuild.

## [5.0.125] - 2026-11-28

### Fixed

- Safari on iPhone no longer stops radio when you reopen a minimised tab. Restoring the volume slider used to fire `radio_volume` (stop+restart talkback). Volume / speaker / Speakers-enabled restores are ignored on pageshow, and the server only restarts ffmpeg when the volume actually changes with `apply_stream_gain`.

## [5.0.124] - 2026-11-28

### Fixed

- Safari on iPhone reloading the panel no longer stops radio. Status polls are read-only for live stations (they no longer reap talkback ffmpeg), and speaker checkbox restores after a reload are ignored so they cannot fire `radio_targets`. Only **Stop**, Speakers off, or an announcement ending stops playback.

## [5.0.123] - 2026-11-28

### Fixed

- Radio keeps playing when you leave the panel and come back. Returning to the phone tab no longer stops Protect/HomePod streams — playback is server-owned until you press **Stop** or turn Speakers off. Status polls that see a dead tracked pid while ffmpeg is still sending also leave the stream alone instead of cutting it.

## [5.0.122] - 2026-11-28

### Changed

- PaperMono **ACCESS** open/close sensors use the assigned Home **room** name when one is set (same as the Home Doors/Windows lists). Lockable doors keep their own names.

## [5.0.121] - 2026-11-28

### Changed

- Home **Doors** and **Windows** lists (not Controllable doors) show the assigned **room** name when one is set — the icon already says door vs window, so “Kitchen Window” in Kitchen reads as **Kitchen**.

## [5.0.120] - 2026-11-28

### Changed

- Vestaboard Night hours open alerts say **WINDOW OPEN** / **DOOR OPEN** on the top line. When the contact is named only “Window” or “Door”, the next line is the Home **room** (Master Bedroom → **MASTER BEDROOM**), not the redundant device name. Specific names stay as they are.

## [5.0.119] - 2026-11-28

### Fixed

- Vestaboard **Night hours** now watches Matter door/window contacts on Home (IKEA MYGGBETT, PARASOLL, and the same), not only UniFi Access. Opening that window overnight shows the red open alert the same way UniFi doors already did.

## [5.0.118] - 2026-11-28

### Fixed

- Pairing an IKEA MYGGBETT (and other Thread-only sensors) no longer shows the misleading “plug had a LAN address / this sensor has none” toast when the sensor was already found on Thread. That path was normal (`v4=none`) and already works for sensors you have paired. When the Matter log shows **CHIP incorrect state** / failed secure session after other pairing today, Add device now restarts the Matter stack once, cleans the half-finished node, and retries; the toast asks for a fresh Turn On Pairing Mode code. Pairing also prefers a PIO from the same HomePod as the Thread hop when more than one router advertises. Matter agent **v125**.

## [5.0.117] - 2026-11-27

### Added

- Home motion sensors (UniFi PIR, floodlight motion, Matter occupancy) show small muted **Last motion** text under the name, the same way Doors tile rows show **Last change**. UniFi uses the controller stamp; Matter remembers the last detection after motion clears.

## [5.0.116] - 2026-11-27

### Fixed

- Live view: "could not open its picture port". The camera picture server shared port 8767 with the HomePod agent, which `panel.sh` starts at boot. Live view now uses 8769, never takes the MQTT, Matter, or HomePod ports, and moves to the next free port (8770–8779) if 8769 is busy.

## [5.0.115] - 2026-11-27

### Added

- Settings → Panel updates warns when the yarbo-panel service still starts PHP directly instead of `scripts/panel.sh`, and shows the one-time `sudo ./scripts/install.sh` command to fix it. Without it, background jobs such as sensor history and the Vestaboard watcher do not run, and updates cannot restart the panel.

## [5.0.114] - 2026-11-27

### Fixed

- Sensor history saves every 30 minutes with no browser open. The Home automations runner now starts a sampling pass when the last one is 30 minutes old, as a backup to the sampler loop. Each loop pass runs as its own process with a 150 s limit, so a stuck read cannot stop sampling, and a Pi that boots before its clock is set no longer reloads the loop forever.

### Added

- The sensor chart shows when history was last saved, what saved it, and whether the background sampler is running.

## [5.0.113] - 2026-11-26

### Fixed

- Matter sensors: a temperature poll or report with no valid reading no longer clears the temperature already on the row, so the IKEA sensor temperature stays on the card.

## [5.0.112] - 2026-11-26

### Fixed

- Sensor history: a sampling run stamps every sensor with one time and runs at most every 25 minutes, whether it comes from the background loop or opening the chart. Sensor temperature and humidity no longer land a couple of minutes apart.

## [5.0.111] - 2026-11-26

### Fixed

- Matter climate sensors: each 20 s poll now also reads the temperature attribute, so battery temperature sensors no longer lag behind humidity in the history charts.

## [5.0.110] - 2026-11-26

### Fixed

- Power plug history (watts, volts, amps) uses the same live source as the climate sensors. The sampler asks the Matter agent for the newest meter readings on each 30-minute pass, instead of the Home cache file that only refreshes while Home is open. Cached values are still used when the agent is down.

## [5.0.109] - 2026-11-26

### Fixed

- Temperature and humidity history is recorded from the Matter agent's live readings, not the Home cache file. That cache was only rewritten while a browser had Home open, so with the page closed the 30-minute sampler saved the last readings from when someone last looked, or none at all. The sampler now asks the agent on every pass, and UniFi readings still take priority for UniFi sensors. If the agent is down, it falls back to the cache as before.

## [5.0.108] - 2026-11-24

### Fixed

- Driving through Tailscale Funnel no longer queues for many seconds. The controls socket cannot stay open on Funnel (`socket-close` to `wss://28lpc.mjdix.ch/.../controls`); retries and diagnostic posts were filling Chrome's HTTP queue, so a real direction arrived ~10s late with Disconnect. Funnel now skips that socket (no wait), closes the pictures, waits briefly, sends one HTTP direction at a time, and opens the pictures again when you stop.

## [5.0.107] - 2026-11-24

### Fixed

- Live view through Tailscale Funnel (`https://….ts.net` / custom domain with no `:8443` in the URL) works again. 5.0.106 sent pictures to port 8444, which Funnel does not expose, so the cameras stayed off and the agent said the page closed. Pictures on Funnel use the same origin again, and the panel HTTPS proxy bridges that stream to the local picture process. The controls socket still cannot stay open through Funnel (`socket-close` in the log); a direction then closes the pictures briefly, drives over HTTP, and opens the pictures again when you stop.

## [5.0.106] - 2026-11-24

### Fixed

- Driving when the controls socket cannot connect (your log showed every press as `via=http` with a ~15s delay). The page now closes the live picture stream for the hold, pauses status polls, and sends the direction over HTTP — the same idea as Connect. Pictures open again when you stop. If the controls socket fails to open, the agent log gets a `socket-close` / `socket-error` timing line with the URL. On Funnel-style HTTPS with no port in the address bar, pictures prefer port 8444 so they are not on the same origin as drive.

## [5.0.105] - 2026-11-24

### Fixed

- A direction with live view on no longer sits in Chrome for ~15 seconds and then arrives together with Disconnect. Timing logs showed `browser→php(skew) 15858ms` with every hold flushed in one second — the page was still sending HTTP as well as the controls socket, and hung HTTP requests filled Chrome's few panel slots. Drive now uses the controls socket alone when it is open, opens that socket as soon as the page loads on HTTPS, waits briefly for it before the first press, and aborts a fallback HTTP attempt after 2 seconds so slots cannot pile up. Each timing line now includes `via=socket` or `via=http`.

## [5.0.104] - 2026-11-24

### Fixed

- Driving with live cameras on reaches the robot while you click, not only when you Disconnect. Chrome only allows a few HTTP requests to the panel at once; with live view up those slots stayed full, so a direction sat in the browser until Disconnect freed one, and then press, stop and Disconnect arrived together. Live view now opens the quiet controls socket on the panel port again and sends each direction on that socket. Hold repeats no longer wait for an HTTP answer when that socket is not open.

## [5.0.103] - 2026-11-24

### Added

- Drive and status timing in `data/mqtt-agent.log`. With live view on, a whole test's clicks reached the panel in the same second, together with Disconnect, so the robot only got a moment of speed. Each direction now logs where its time went (`Drive timing why=press: click→send, queued, send→proxy, proxy→php`), and a status poll that is held up for a second or more logs `Status timing`. Nothing about driving changes in this version.

## [5.0.102] - 2026-11-24

### Fixed

- Driving with live view on moves the robot when you click, not only after Disconnect. Live view leaves the robot reporting that the panel is not its controller (`car_controller` false, `machine_controller` 1), and in that state it keeps the speed without moving. Each new direction now does what the Yarbo SDK requires before manual drive: if the robot does not say the panel is the controller, it sends `get_controller` first, and it claims again during a hold if the robot drops it. The extra wake and unlock every 2 seconds are gone. The agent log shows `Drive: get_controller (start)` when this happens.

## [5.0.101] - 2026-11-24

### Fixed

- A clicked direction keeps the robot moving until you click it again or press Stop. Only the first press reached the robot: the repeats went out on the picture connection, and that port throws away anything the page sends, so the panel stopped the robot after 12 seconds. Repeats now go to the panel as ordinary requests. The Disconnect step from 5.0.100 is gone (that is what flashed the lights on and off), and every new direction unlocks and wakes the robot the way the phone app does, so a second press moves it too.
- The robot status tile keeps updating while live view is on. The robot stops sending its status while the cameras run, so the panel now asks for it every few seconds and keeps the answer. If the robot still sends nothing, the agent log says `Status: live view on and the robot's last status is …s old`.

## [5.0.100] - 2026-11-24

### Fixed

- Driving with live view on moves the robot again. Streaming speed alone was not enough on this firmware — the wheels only turn when Disconnect carries out a stored speed. A clicked direction now arms the controller, publishes the speed, Disconnects, then settles before the next pulse, while Connect stays on for the pad. Click a direction to start; click again or Stop to halt.
- IKEA DUBBELKISEL Matter LED drivers show as dimmable lights (on/off and brightness, no colour). LevelControl alone is enough for the brightness slider, and the Home pairing hint covers these drivers.

## [5.0.99] - 2026-11-24

### Fixed

- Driving no longer depends on holding the D-pad. Chrome and Safari were ending every press in the same second (`press` then `pointerup` in the same log second), so the robot only twitched when you Disconnect. Click a direction to start, click it again or Stop to halt. The first speed command is sent without waiting on HTTP behind live cameras, and Connect keeps the D-pad off until the robot has actually taken the controller so an early click is not refused.

## [5.0.98] - 2026-11-24

### Fixed

- A held direction no longer dies after about three seconds when live view fills the browser's connections. One press now keeps the robot moving for up to 12 seconds even if the page cannot send hold repeats, those repeats go on the picture socket when it is open, and the buzzer no longer cancels a hold. Letting go still stops the robot.

## [5.0.97] - 2026-11-24

### Fixed

- A short D-pad press no longer leaves a leftover speed command that only runs when you Disconnect. Releasing the pad cancels any hold pulses that were still queued, and an early ghost mouse-up is ignored if the button is still down, so the robot keeps moving for the whole hold instead of twitching when the controller is released.

## [5.0.96] - 2026-11-24

### Fixed

- A held direction no longer stops after about two seconds when the pictures flicker. Leaving camera check so the robot will move can pause the live view briefly; the page kept that pause as "finger up" and stopped repeating the speed. It now keeps sending the speed through a short picture gap, and Disconnect clears any leftover hold so the robot cannot roll after you release the controller.

## [5.0.95] - 2026-11-24

### Fixed

- Holding a direction on Safari no longer ends when Safari invents a mouse click during the finger hold. The pad now uses touch events for a finger and ignores that ghost mouse click, so the hold lasts until you lift your finger.

## [5.0.94] - 2026-11-24

### Fixed

- Holding a direction on Safari no longer ends in the same second as the press. The pad was capturing the pointer and ending the hold when Safari dropped that capture during a page update, so only a few speed commands went out. The hold now lasts until you lift your finger, and a short camera flicker no longer stops it.

## [5.0.93] - 2026-11-24

### Fixed

- A direction is no longer lost before it reaches the robot. The drive sender looked up the cloud connection in a way that could stop to ask Yarbo's servers, and a short press could end before anything was sent. It now uses the connection that already carries the robot's status, and every press moves the robot for at least 0.4 seconds.
- The robot log now records each direction the page sends and any failure in the drive sender, so a press that does not move the robot can be traced.

## [5.0.92] - 2026-11-24

### Changed

- The robot log now records what happens while you drive: each reply the robot sends back to Connect and to a held direction, how many speed commands went out, and the robot's own state once a second during the hold. This is to find out why the robot ignores the drive pad while live view is on.

## [5.0.91] - 2026-11-24

### Fixed

- Live view no longer stops the rest of the robot page. While the cameras ran, the robot stopped answering status reads, the panel took the slow reply for a dead connection and restarted the robot link, and that restart dropped the controller and froze the map. Status, the map and the drive pad now answer straight away while live view is on, and a slow reply no longer restarts the link.
- The map keeps moving during live view. It now follows the positions the robot pushes on its own instead of waiting for a status read the robot is not answering.
- The robot link no longer goes silent after it starts. Subscribing before the cloud broker had answered could crash the link's network thread, after which no robot message arrived until the panel was restarted.
- Holding a direction now drives the robot the way the Yarbo app does: it leaves camera check, wakes the robot and keeps sending the speed about ten times a second while you hold, then stops when you let go. It no longer Disconnects after each press.
- The controller only connects when you press Connect. Opening the page no longer takes it, and the drive pad asks you to press Connect first.

## [5.0.90] - 2026-11-23

### Fixed

- A held direction no longer takes the controller again right after Disconnect. That re-arm cancelled the move within about a tenth of a second, so the robot only moved when you toggled Connect by hand. Disconnect is now left alone long enough for the wheels to turn.

## [5.0.89] - 2026-11-23

### Fixed

- Driving with live view on now moves the robot. The camera keep-alive was turning camera check back on about every 10 seconds, which blocked motion until the cameras were stopped. A held direction leaves camera check off and those keep-alives step aside for the hold.

## [5.0.88] - 2026-11-22

### Fixed

- A held direction now publishes the speed first, then Disconnects in the same request. The pad was answering before cmd_vel was on the wire and pressing Connect first, so Disconnect had nothing to carry out until you pressed the button yourself.

## [5.0.87] - 2026-11-22

### Fixed

- Holding a direction now presses the same Connect/Disconnect request as the button. The agent was re-arming right after Disconnect, which cancelled the move before the wheels turned. The pad stores the speed, then fires that button request and leaves it alone.

## [5.0.86] - 2026-11-22

### Fixed

- Holding a direction now presses Disconnect for the robot after each speed. That is the action that makes it move. Earlier updates tried Connect first and waited, so the direction stayed stored until you pressed Disconnect yourself.

## [5.0.85] - 2026-11-22

### Fixed

- Pressing a direction now runs the same request as the Connect button before the page is answered. The robot was storing the direction and moving only when that button was pressed.

## [5.0.84] - 2026-11-22

### Fixed

- The D-pad was still only moving the robot when Connect was pressed or the controller was turned off. Those two actions were happening together, so the robot stored the direction and never had time to move. A held direction now does one of them, the same way as the button, and leaves it in place while the wheels turn.

## [5.0.83] - 2026-11-22

### Fixed

- The D-pad moves the robot while a direction is held. The robot was only moving when Connect was pressed or the controller was turned off. Each direction now does one of those two actions, on the same path as the button.

## [5.0.82] - 2026-11-22

### Fixed

- The controller connects when the page opens. A direction was only carried out when Connect was pressed, because that button sends get_controller. The pad now does that itself, and the controller stays on.

## [5.0.81] - 2026-11-22

### Fixed

- The D-pad moves the robot while a direction is held. The robot was storing the direction and moving only when Connect changed its state, then the button fell back to Connect. Each direction now makes that change itself, and the button stays where it was put.

## [5.0.80] - 2026-11-22

### Fixed

- The D-pad moves the robot while the direction is held. Turning the controller off was the only command the robot treated as a release, so the machine waited for that click and the button then came back on. A direction now uses that same release, and a late reply cannot turn the button back on.

## [5.0.79] - 2026-11-22

### Fixed

- The D-pad moves the robot while the direction is held. The robot was storing the direction and only moving when the controller button was turned off, and that button then turned itself back on. A direction now lets go of the controller, the same moment that used to happen when the button was clicked, and it does not take the controller again.

## [5.0.78] - 2026-11-22

### Fixed

- The D-pad now sends a direction in the same plain form Dock uses. The direction was compressed, and this robot ignores that, so the pad could say Forward while the machine never moved.

## [5.0.77] - 2026-11-22

### Fixed

- The D-pad drives while the controller button is off. A held direction takes the controller, then sends speed. Dock no longer shows “Connect the Controller first, then use the drive pad” before it leaves.

## [5.0.76] - 2026-11-22

### Fixed

- The D-pad moves the robot while live view is up. Live view holds the robot in camera check, and in that mode it ignores a direction. A held direction steps out of camera check, the same step Dock needed before it would go home, and live view turns camera check back on when the direction is released.

## [5.0.75] - 2026-11-22

### Fixed

- Holding a direction keeps the robot awake the same way Dock does, and sends that direction on the cloud session that is already open. A single wake was wearing off, so the speed commands after it were ignored.

## [5.0.74] - 2026-11-22

### Fixed

- Holding a direction moves the robot while the cameras are showing. The panel accepts the press straight away, then keeps sending that direction about ten times a second, which is what the robot needs before it will roll. Dock is unchanged.

## [5.0.73] - 2026-11-22

### Fixed

- A direction answers the same way Dock does while the cameras are showing. The page no longer gives up before the panel has accepted it, and the robot is sent the latest direction after that answer.

## [5.0.72] - 2026-11-22

### Fixed

- A direction answers while the cameras are showing. It is sent straight to the robot and no longer waits for an acknowledgement that does not come back during live view.

## [5.0.71] - 2026-11-22

### Fixed

- UniFi cameras no longer pile up and take the panel down. The CCTV wall asks for one picture at a time, and closing a live picture stops ffmpeg instead of leaving it running.

## [5.0.70] - 2026-11-22

### Fixed

- Closing a UniFi camera, leaving the page, or starting a panel update stops that live picture. Only one camera picture can hold the panel at a time, so an update is no longer stuck behind cameras that kept running.

## [5.0.69] - 2026-11-22

### Fixed

- CCTV loads every UniFi camera together. A live picture that never ended was holding the browser’s few connections, so the other cameras waited. The wall keeps every camera updating, and the one you click still fills the screen.

## [5.0.68] - 2026-11-22

### Added

- CCTV is a full-screen page of every UniFi camera, shown while UniFi is on. Drag the pictures to rearrange them; that order is remembered. Click a picture and it fills the screen. The live pictures stop when you leave the page.

## [5.0.67] - 2026-11-21

### Added

- The outdoor temperature from the weather reading is saved, and each sensor’s temperature and humidity graph draws it as Outside.

## [5.0.66] - 2026-11-21

### Changed

- The drag handle and arrows on Doors, Windows, and Controllable doors appear only while the Home gear is open. The order is still remembered.

## [5.0.65] - 2026-11-21

### Fixed

- Doors, Windows, and Controllable doors can be reordered from the list itself. Drag a heading or use its arrows. That order is saved and comes back after a refresh.

## [5.0.64] - 2026-11-21

### Added

- Home settings can choose which doors and windows appear on DOORS / WINDOWS. They still show in the room they are assigned to. The list is split into Doors, Windows, and Controllable doors. Those sections collapse and can be reordered. A section name turns green when something in it is open.

## [5.0.63] - 2026-11-21

### Fixed

- Live view left every tile on waiting. The cameras were being switched off before a picture could arrive. All four stay subscribed again, and their threads give the processor to the panel whenever a page is loading. Update to latest, refresh Safari, press Stop view, then Start live view. The “pictures take turns” line goes away.

## [5.0.62] - 2026-11-21

### Fixed

- The cameras still kept the other device from loading, because all four pictures stayed downloaded the whole time. A short pause was not enough for the page to finish. Live view now lets one camera download at a time, and leaves the download off between turns. The picture line says “Pictures take turns so another device can open the panel.” Update to latest, refresh Safari, press Stop view, then Start live view. That line means this version is running.

## [5.0.61] - 2026-11-21

### Fixed

- Stopping the cameras made another device load at once, because the camera library was still downloading every picture onto the panel and using every core to do it. Throwing pictures away afterwards did not free the machine. Live view now stops that download when it gets ahead, and leaves the other cores for the page. Update to latest, refresh Safari, press Stop view, then Start live view.

## [5.0.60] - 2026-11-21

### Fixed

- Another device still could not load the panel while the cameras were streaming. The pictures were the large video stream, and that filled the network. Live view now uses the small stream, keeps the pictures to about 60 KB a second, and only asks for the large stream if the small one stays quiet. Update to latest, refresh Safari, press Stop view, then Start live view.

## [5.0.59] - 2026-11-21

### Fixed

- The cameras still stopped the rest of the panel, and another device could not open it, while the pictures were moving. Every encoded frame was being copied and sent, and that work crowded out the panel. Each camera now keeps about five pictures a second, and the picture process steps aside so the panel can answer. Update to latest, refresh Safari, press Stop view, then Start live view.

## [5.0.58] - 2026-11-20

### Fixed

- The cameras blocked the rest of the panel. The pictures now open on their own port, one above the panel (usually 8444), in their own process, and that connection only carries pictures. Connect, a direction, the status card and another device use the panel port and are not held up by the stream. Update to latest, refresh Safari, press Stop view, then Start live view. If the tiles stay blank, open the picture address once (the port one above the panel) and allow the certificate, then press Start live view again.

## [5.0.57] - 2026-11-20

### Fixed

- Connect said the robot did not answer while the cameras were showing. Safari does not bring that answer back on the picture connection. The pictures step aside for the Connect press, the controller command is sent, and the pictures open again. Update to latest, refresh Safari, press Stop view, then Start live view, then Connect.

## [5.0.56] - 2026-11-20

### Fixed

- Live view stayed on "waiting" and never showed a picture. The tiles were waiting for the quiet connection before opening the pictures, and a picture was being split before it had all been sent. The pictures open on their own again, and each picture is sent whole. Update to latest, refresh Safari, press Stop view, then Start live view.

## [5.0.55] - 2026-11-20

### Fixed

- Holding a direction while the cameras were showing answered "Drive did not answer" and the robot stayed still. The press now goes out on the quiet connection, which is not full of pictures. The view stays up. If that connection is not open, the pictures step aside for the press and come back when the finger lifts. Live view on the normal HTTPS address uses the same picture connection as the panel port, so a direction is not left with nowhere to go. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.54] - 2026-11-20

### Fixed

- Connect said the robot did not answer once the cameras were showing, and the status card stayed on the old time. Safari keeps reading the picture connection and does not deliver a press or a status card that arrives on the other one. Connect, Dock, lights and the status card now travel on the picture connection, ahead of the next frame, and the view stays open. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.53] - 2026-11-20

### Fixed

- The Workshop TIMMERFLOTTE showed only the temperature. That sensor keeps humidity on a second endpoint, and the row was built from the temperature endpoint alone. The temperature row now includes the humidity reading, and the panel keeps asking the sensor for it, so the badge shows degrees and humidity the same way the Cellar sensor does. Update to latest.

## [5.0.52] - 2026-11-20

### Fixed

- The cameras were still in the way of everything else. A button closed the pictures for the press, the status card stopped because its update was riding on the picture connection, and that same connection kept a PHP worker busy so another device could not load the panel. Presses and the status card now use the quiet connection, opened before the pictures. The picture connection only carries pictures, so the view stays live while you press a button and the status card keeps moving. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.51] - 2026-11-20

### Fixed

- Connecting the controller and then starting the cameras still answered with an error when you tried to move the robot. A direction now goes out on the live connection while the pictures stay up. Dock, lights and Connect step the pictures aside for that one press and open them again. Picture decoding no longer blocks the press, and a camera keep-alive no longer sits in front of a direction you are holding. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.50] - 2026-11-20

### Fixed

- Live cameras were taking the whole panel. The status card stayed on the old time, Connect answered that the robot did not answer, and another device could not load the site. The pictures now leave room for the rest of the panel: the status card comes through on a light request, one at a time, Connect uses the quiet connection that opens before the pictures, and a picture the browser is already behind is not encoded again. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.49] - 2026-11-20

### Fixed

- The status card stopped on the last time once the cameras were showing, because Safari will not finish that request while the pictures are open. The picture connection now brings a fresh status, so battery, heading and the updated time keep moving. Pressing Connect, Dock or a direction no longer closes the pictures for the press. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.48] - 2026-11-20

### Fixed

- Holding a direction while the cameras were showing answered "Drive did not answer" and the robot stayed still. The direction was riding on the picture connection, and that connection does not carry a press while frames are moving. The direction now goes out on its own quiet connection, opened before the pictures, so the robot moves and the pictures stay live. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.47] - 2026-11-20

### Fixed

- Holding a direction froze the live pictures, and with the cameras on another device could not open the panel. A direction now stays on the picture connection, so the pictures keep moving for the whole press. The panel also keeps only the newest picture on that connection, so it no longer fills the machine and another device can open the panel while the cameras are on. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.46] - 2026-11-20

### Fixed

- A direction while the cameras were showing answered "Drive did not answer" and the robot stayed still. The direction is sent with the pictures, and if that connection stays quiet it goes out on its own so the robot moves. The pictures open again when the finger lifts. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.45] - 2026-11-20

### Fixed

- Holding a direction froze the cameras for the whole press. The pictures now keep moving while the direction is sent, the same way they stay up for Dock. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.44] - 2026-11-20

### Fixed

- Connect showed "The robot did not answer" while the cameras stayed on screen. Connect, Dock, lights and the other buttons now step the pictures aside, send the press, and open the pictures again. A direction still shares the picture connection so the view can stay up while it is held. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.43] - 2026-11-20

### Fixed

- Dock, lights, and the direction pad did nothing while the cameras were showing. Safari will not send those presses beside a picture stream, so the presses now go out on the picture connection itself, on the same port as the page. The pictures stay up, including while the robot is docking. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.42] - 2026-11-20

### Fixed

- A direction and Dock were closing the pictures. The picture stream now stays open while those run. If the robot goes quiet on the way to the dock, live view asks it to publish again instead of leaving the tiles on waiting. Update to latest, then press Stop view and Start live view.

## [5.0.41] - 2026-11-20

### Fixed

- Holding a direction closed the cameras, so the robot could only be moved a short way at a time. A direction now goes out on the picture connection, and the cameras stay up while it is held. Update to latest and refresh in Safari.

## [5.0.40] - 2026-11-20

### Changed

- The controller button looked switched off even though it could be pressed. While it is disconnected it now says Connect and uses the same weight as the other toolbar buttons. Refresh in Safari.

## [5.0.39] - 2026-11-20

### Fixed

- Dock waited until the controller was disconnected, and the pictures stopped once the robot started home. Dock now lets go of the controller itself after the command, and leaves the cameras on. Refresh in Safari, press Dock, and the robot should head home while the pictures stay up. The controller button shows Off afterwards; press it again when you want to drive.

## [5.0.38] - 2026-11-20

### Fixed

- Dock did nothing while the cameras were on. Live view leaves the robot in camera-check mode, and that mode ignores a return-to-dock. Dock now turns camera check off, sends the robot home, and keeps the cameras from turning that mode straight back on. Refresh in Safari and press Dock again.

## [5.0.37] - 2026-11-20

### Fixed

- The drive pad’s left and right were swapped. Left now turns the robot left, and right turns it right. Refresh in Safari.

## [5.0.36] - 2026-11-19

### Fixed

- Cameras came back and the buttons stopped again. Safari will not send lights, dock, or drive while a picture connection to the robot is open, even on the picture port. A press now closes the pictures, sends the command, then opens the pictures again. Update to latest and refresh in Safari. The picture pauses while you hold a direction, then returns when you let go.

## [5.0.35] - 2026-11-19

### Fixed

- The buttons worked and the cameras went black. Pictures now use their own port, and lights, dock, and drive stay on the panel port, so both can run together. Update to latest, refresh in Safari, press Stop view, then Start live view. If the tiles stay on waiting, open `https://<panel-ip>:8444` once, allow the certificate, and press Start live view again.

## [5.0.34] - 2026-11-19

### Fixed

- Lights, dock, and drive did nothing while the cameras were showing. Safari kept the picture connection and never sent those presses. A press now goes out first, and the pictures continue afterwards. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.33] - 2026-11-19

### Fixed

- Lights, dock, and drive did nothing while the cameras were on, then the robot moved after the cameras were disconnected. Those presses were waiting behind the picture connection. Each picture reply now finishes so the buttons can run while the pictures stay on. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.32] - 2026-11-19

### Fixed

- Holding a direction while the cameras were on ended with “Drive did not answer.” The press waited behind a camera update and the page gave up before the robot was told to move. A direction is sent first now, and a camera update steps aside while you hold the pad. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.31] - 2026-11-19

### Fixed

- Drive showed “The string did not match the expected pattern” once the cameras were on. Safari was handing that press the picture stream instead of a drive reply. The pictures stay on their own connection, and a direction gets its own reply while they are showing. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.30] - 2026-11-19

### Fixed

- The four camera pictures are sent again the way they were when they last showed, before the change that took the picture stream off the page. Dock, lights, and driving still go ahead of a status read, so those buttons stay usable while the cameras are on. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.29] - 2026-11-19

### Fixed

- Safari still left the four camera tiles on **waiting**. It holds this picture stream until the connection ends, so a live view that stays open never draws. Each picture is now sent as its own piece, which is how the pictures reached Safari before. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.28] - 2026-11-19

### Fixed

- The camera tiles stayed on **waiting** after Start live view. The page asked for pictures once, Safari closed that request, and the page never asked again, so the four pictures never came back. It now asks again until a picture is on screen. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.27] - 2026-11-19

### Fixed

- Live view still showed “waiting” in Safari, with a note that no picture had arrived. The picture stream was being held until a large block built up, and wrapping that block made Safari close it. Pictures are sent again as soon as each one arrives, the same way they showed before. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.26] - 2026-11-19

### Fixed

- Safari still showed black camera tiles after the pictures were turned back on. It holds this kind of stream until the connection ends, so a live view that stays open never draws. The pictures are now sent in pieces Safari will show as they arrive. A picture process left running from the previous update is replaced when you press Start live view. The tile says **Online** only after a picture is actually drawn. Update to latest, refresh in Safari, press Stop view, then Start live view.

## [5.0.25] - 2026-11-19

### Fixed

- The camera tiles said **Online** but the pictures stayed black. Thinning the stream was dropping the keyframe each camera needs before it can draw, so the browser had nothing to show. Every picture frame is sent again. Dock and the lights still stay off the picture path, so those buttons keep working while the cameras are on. Update to latest, then press Stop view and Start live view.

## [5.0.24] - 2026-11-19

### Fixed

- Dock, lights, and the other buttons work while the cameras are on. The pictures were still being copied through the same PHP page that runs every button, and four full-rate streams kept that page and the robot connection busy, so a click did nothing until Stop view. The pictures stay on their own path, each camera is limited to about five frames a second, and a button goes ahead of a status read. The rest of the panel stays usable while live view is on. Update to latest, then restart the panel once (Settings → Panel updates, or restart) so the HTTPS proxy picks this up, and refresh.

## [5.0.23] - 2026-11-19

### Fixed

- Lights and the controller stay clickable after the first press. A direction that was still held had greyed those buttons out and left the lights tip saying “Turn lights on” while the label said On, so they could not be turned off or the controller released. Pressing lights, the controller, or another command now stops the direction first. Update to latest and refresh.

## [5.0.22] - 2026-11-19

### Fixed

- Holding a direction works again while the cameras are showing. Each picture was refreshing the drive buttons, and that refresh let go of the press, so the robot stopped before it could move. Lights still need the robot off the charger; the firmware only flashes them while it is charging. Update to latest and refresh.

## [5.0.21] - 2026-11-19

### Changed

- Controller, lights, buzzer, pause, dock, and stop are small buttons above the cameras. The separate Controls section is gone. Lights, buzzer, pause, and dock still need the controller. The direction buttons still need a live picture. Update to latest and refresh.

## [5.0.20] - 2026-11-19

### Changed

- Start, Stop, and the controller sit in one row above the cameras. The direction pad between the pictures is smaller, and each picture is capped so the four views fit on the screen.
- A live view no longer ties up the panel. The pictures were being copied through the same small set of PHP workers that load every other page, and the HTTPS proxy was holding the whole stream in memory until it ended. Other phones and tablets could not get a page while that was going on. The picture stream now goes straight from the camera agent out through HTTPS, and the rest of the panel stays available. Update to latest and refresh. Restart the panel once so the HTTPS proxy picks this up (Settings, Panel updates, or restart). The cameras themselves still use some processor time while they are on. That is the video, and it no longer blocks everyone else.

## [5.0.19] - 2026-11-19

### Changed

- The drive pad sits between the four cameras. Drag a camera name onto another camera to move it; that arrangement stays in this browser. **Prepare cameras** and **Recheck streams** are gone — Start and Stop already open and close the live pictures. The direction buttons stay off until a live picture is on screen, and they stop the robot if live view ends. Update to latest and refresh the page.

## [5.0.18] - 2026-11-19

### Fixed

- Turning an automation **On** snapped the switch back off and toasted **The panel is busy — try again**. The Home refresh was still using the panel, so the save was cancelled and the next refresh drew the old Off state. The switch now stays where you set it, the refresh waits, and the save is tried again if the panel was busy. Update to latest and refresh the page.

## [5.0.17] - 2026-11-19

### Fixed

- The four camera pictures were already on screen, but the yellow bar still said it was waiting and each tile still said **waiting**. As soon as a picture is drawn, that bar goes away and the tile says **Online** in green. Update to latest and refresh the page. If live view is already running, press Stop, then Start live view.

## [5.0.16] - 2026-11-19

### Fixed

- Live view reached **Live view is on** and then every tile stayed on **waiting**. The channel had joined, but the picture listener was attached to the wrong part of the video library, so no frames were delivered. It is now attached to the connection before the cameras connect. Live view also no longer drops the channel after 15 seconds, which removed that listener. Update to latest, open the panel with HTTPS, press Stop, then Start live view. Leave it alone while the robot is on 4G.

## [5.0.15] - 2026-11-19

### Fixed

- Start live view stopped with **No control topic 'smart_vision_control' defined for device type: yarbo_Y**, and the four pictures stayed offline. That command is not in the cloud library’s topic list for this robot, so the wait-for-a-reply path never sent it. Live view now sends it on the same cloud topic the phone app uses. If the robot does not answer, live view still starts. Update to latest, open the panel with HTTPS, press Stop, then Start live view. Leave it alone while the robot is on 4G.

## [5.0.14] - 2026-11-19

### Fixed

- Live view said it was on, but all four pictures stayed black and the tiles said offline. Camera tokens now come from the `/prod` service the working bridge uses. Each camera subscribes before it connects, and the robot is asked to publish only after all four have joined. The camera-awake commands repeat every 10 seconds, in the working order. A picture counts as a keyframe when it contains an IDR frame, which is what the browser needs before it can draw. The offline badge is no longer taken from the obstacle-camera fields while live view is running. Update to latest, open the panel with HTTPS, press Stop, then Start live view. Leave it alone while the robot is on 4G.

## [5.0.13] - 2026-11-19

### Fixed

- Start live view failed with **[Errno 98] Address already in use** and the four cameras stayed offline. Live view was opening the same local port as the Matter agent (8766). It now uses 8767, so Matter keeps its port and the cameras can start. Update to latest, then press Start live view again. Leave it alone while the robot is on 4G.

## [5.0.12] - 2026-11-19

### Fixed

- The status card went back to “cloud agent is not running” and told you to enter the account again. The account was already saved. Opening the Yarbo page now starts that status process if it is down, and if it still does not answer, the card shows the agent’s own log line. The cloud connection itself stays the version 4 code. Update to latest and refresh the Yarbo page.

## [5.0.11] - 2026-11-19

### Fixed

- Cloud login succeeded, but the status card said it could not connect to Yarbo cloud MQTT. The connection code had started waiting for an extra handshake flag and tearing the session down when that flag was slow. Version 4 did not do that: it subscribed and treated the session as connected, which is what filled in battery and state. That version 4 connection is restored. Update to latest and refresh the Yarbo page.

## [5.0.10] - 2026-11-19

### Fixed

- The status card said the Yarbo agent was not running and told you to enter the account email and password, while Settings → Test cloud connection already logged in and found the robot. That test uses `.venv/bin/python3`. The status process was still being started with a different Python check, so it never stayed up to deliver battery and state. The panel now starts the status agent with that same Python, restarts it if it exits, and a status refresh starts it when it is down. Update to latest, then refresh the Yarbo page.

## [5.0.9] - 2026-11-19

### Fixed

- Yarbo stayed Offline and battery, state, and the other metrics never filled in, even though the phone app showed the robot online. The cloud session tried once for a few seconds and then gave up, and a short status poll could hide a message that had already arrived. The session now subscribes the way the current Yarbo SDK requires, keeps requesting a snapshot until battery and state are in it, and the status card shows the real connection error while that is still in progress. Update to latest. Do not press Start live view until the status card shows the robot.

## [5.0.8] - 2026-11-19

### Fixed

- The robot stayed offline in the panel while the Yarbo phone app showed it online. Version 4 asked the cloud session for a status snapshot when the page did not have one yet. That request had been removed, so the status card never filled in. It is back. Update to latest. Do not press Start live view until the status card shows the robot.

## [5.0.7] - 2026-11-19

### Fixed

- Yarbo status could come back as **504** and the battery, state, and other metrics stayed blank. The page was waiting on a fresh cloud fetch instead of using the snapshot the cloud session already had, and the proxy cut that wait off. The status card reads the snapshot again, and a slow fetch no longer becomes a 504. Update to latest and leave the page open for a few seconds.

## [5.0.6] - 2026-11-19

### Fixed

- The robot stayed **Offline** after the live-view update, including when the phone app showed it online. Status is back to the version 4 connection: the same cloud account session, and the same status fetch that was working before version 5. Update to latest.

## [5.0.5] - 2026-11-19

### Fixed

- The status card stayed **Offline** while the Yarbo phone app showed the robot online. Status now comes from the Yarbo cloud API (`data-api.yarbo.ai`), the same account login as the phone app. The panel no longer starts the old local robot connection, which current firmware does not answer. Update to latest.

## [5.0.4] - 2026-11-19

### Fixed

- Yarbo stayed **Offline** with “waiting for Yarbo…” after the panel restarted. The phone app could still see the robot. A restart forgets the last snapshot, and the status check was discarding the robot’s live updates when a one-second fetch missed, which it does from France. The status card now uses those live updates again. Update to latest and leave the page open for a few seconds.

## [5.0.3] - 2026-11-19

### Fixed

- The robot could show **Offline** and “waiting for Yarbo…” after the live-view update. The North America video region did not do that. It is used only when you press **Start live view**, and it is not the robot’s home country. Start live view was opening a second Yarbo connection, which knocked the status connection off. The video library now installs beside that connection instead of into it. Update to latest, then wait until the robot shows online before starting live view.

## [5.0.2] - 2026-11-19

### Fixed

- Start live view follows the sequence that works on the robot. The cameras are switched on, the panel joins Yarbo's video service in the robot's North America region, and only then asks the robot to publish. It does not send the command that changes a running job.
- A failed start showed `[Errno 111] Connection refused` and the old SSH camera-tunnel steps. The panel now connects to the Yarbo first, and the message says to wait until the robot is online and press Start live view again. The tunnel steps are gone.

## [5.0.1] - 2026-11-19

### Fixed

- **Start live view** said the video library was not installed. The update that brought in 5.0.0 was still the previous updater, so it never downloaded that library, and Update to latest did nothing once the panel was already current. The panel now installs the library on update even when the code is already current, and Start live view installs it if it is still missing. The four camera tiles stay on the page while that happens.

## [5.0.0] - 2026-11-19

Panel version is 5.0.0. The previous release is 4.0.388.

### Added

- Live view for the four Yarbo cameras. On the Yarbo page, press **Start live view**. The pictures go through Yarbo's video service and come back to this panel on your home network. Settings → Panel updates installs the video library with the rest of the update. Open the panel at `https://<your-pi>:8443` (Chrome or Edge) so the browser can draw the pictures.
- Live view stays off, and stops if it was already on, while the robot reports 4G. Wi-Fi and HaLow are allowed. An unknown link does not block the start; the panel checks again while you watch.
- Stopping live view also stops Smart Vision in the Yarbo phone app, so the robot stops sending pictures. It does not pause a job that is already running.
- Settings → Panel updates → **Restore previous version** returns to the version from before the last update, or to 4.0.388 if this is the first 5.0 install. Logins, Home rooms, and settings stay. **Update to latest** brings 5.0 back.

## [4.0.388] - 2026-11-18

### Fixed

- Sending the Hisense code opened a second login, so the set ignored it and said it was not taken. **Show code** keeps that login open until **Send code**. On and Off wait until that finishes, so they do not replace the code on the screen.

## [4.0.387] - 2026-11-18

### Fixed

- A Hisense code could be marked accepted before the set agreed, so every **On** put a new code on the screen and the code box stayed on the row. The box is now under the gear (**Show code**, then the digits). **On** and **Off** use the saved login. The code is sent as a number, and the row updates only after the set returns its login.

## [4.0.386] - 2026-11-18

### Fixed

- Pressing On could put a code on the Hisense screen and then say to type it on the row, with no box to type in. The code box now sits on the TV row and under **Hisense TV IP**.

## [4.0.385] - 2026-11-18

### Fixed

- The Hisense row could connect and still say **No state from the TV**. It now logs in the way the VIDAA app does, tries the saved code and then the usual login, and reads power from a nested or plain state message. If the set shows a code, type it in the box on the TV row.

## [4.0.384] - 2026-11-18

### Fixed

- A Hisense TV that had accepted its code still showed as off, On did nothing, and the input list was missing. The set reports power as `remote_launcher` when it is on (including when the remote or Apple Home turned it on) and `fake_sleep_0` when it is in standby. Home now reads that, shows On or Off, and lists the inputs. Automations follow the same picture: **turns on** / **turns off**, and Then can switch on to a chosen input.

## [4.0.383] - 2026-11-18

### Changed

- A Bilresa When now reads as a sentence: **pressed starts it**, and the next choice **turns it off** (or **never**). Never means that button will not cancel what Then turned on.

## [4.0.382] - 2026-11-18

### Fixed

- A Hisense TV on firmware 9 was added, then the broker refused the login. The set only accepts the VIDAA app certificate over TLS, with the current app username. Add TV uses that certificate first. If the set then shows a code, enter it on Home.

## [4.0.381] - 2026-11-18

### Added

- **Hisense TV.** Apple Home does not share a pairing code for the set. Home **⚙️** can **Look for TV** or add it by IP. The row shows On/Off and the inputs the TV reports. An automation can turn it on to a chosen input and turn it off after a timer.
- **IKEA Bilresa.** Pair it with Turn On Pairing Mode. It stays out of rooms and shows up in Automations as pressed, double pressed, or held. A different gesture on the same When can stop the automation. Matter agent **v122**.

## [4.0.380] - 2026-11-18

### Added

- **Vestaboard weather.** A live page shows the temperature, a short condition with a colour chip, and the date. Settings → Vestaboard chooses Celsius or Fahrenheit, and the idle page can be Powerwall or Weather. Smart Display still follows a robot that is out, then returns to the page it left. PaperMono NOTE adds a **WEATHER** button. Firmware **0.1.98**.

## [4.0.379] - 2026-11-18

### Added

- Metering plugs keep a **power history**. Watts, volts, and amps are saved every 30 minutes for up to a year, the same way temperature and humidity are. Tap the **W · V · A** line on the plug to open the graph.

## [4.0.378] - 2026-11-18

### Fixed

- **Build Paper Colour firmware** failed on the Plans page. The **NEXT 1/2** label is an Arduino string, and the button only accepted a C string (`cannot convert 'StringSumHelper' to 'const char*'`). Buttons now take that string, so the build can finish. Firmware **0.2.31-colour** — build again, then flash or use Wi-Fi Update.

## [4.0.377] - 2026-11-18

### Fixed

- Turning a metering plug **off in Apple Home** now turns it off, and the Home tile shows **Off**. A high watt reading was turning the plug straight back on, so the off never stuck and the tile stayed on. An off that this panel queued still waits until the load drops. Matter agent **v121**.

## [4.0.376] - 2026-11-18

### Fixed

- A queued motor-mode **Off** stays obvious. The row turns amber, the button says **Cancel off**, and an **Off queued** chip stays up until the load drops or you cancel. A Home refresh was putting the normal Off button back a few seconds later.
- Plug **W · V · A** keep moving. While the plug is on, the meter is read about every 3 seconds and the tile is repainted. While it is off, the meter is read about every 20 seconds so a stuck voltage or a leftover watt reading clears. Matter agent **v120**.

## [4.0.375] - 2026-11-18

### Fixed

- Plug **motor mode** and the live **W · V · A** line. A metering plug (IKEA INSPELNING, GRILLPLATS, and the same) was read once at pairing, then those numbers never moved: voltage sat on the first reading, watts and amps stayed blank, and Off went through while the motor was still drawing. The Matter agent now reads the meter every few seconds, Home uses that reading, and Off waits until the draw drops below the limit. Matter agent **v119**.

## [4.0.374] - 2026-11-18

### Fixed

- An IKEA MYGGBETT (and any other Matter door or window contact already on the PaperMono Access page) now shows in the Home **DOORS / WINDOWS** tile, with the UniFi doors. That list is the same open/close sensors as Access, including a contact you renamed and put in a room. The UniFi “also show door sensors” tick does not hide it.

### Changed

- PaperMono Access pages through a long list: twelve tiles per page, with **PREV** and **NEXT**. The panel sends up to 96 doors and windows. Firmware **0.1.97** — update the tablet after the panel (USB or the E-paper Update button).

## [4.0.373] - 2026-11-18

### Fixed

- An IKEA TIMMERFLOTTE that Apple Home names as two sensors (temperature and humidity) now shows as one Home row, with both readings on the same line and the same climate graph. A contact sensor on that node stays its own row. Matter agent **v118**.

## [4.0.372] - 2026-11-18

### Fixed

- An IKEA MYGGBETT (and other Matter contact sensors such as PARASOLL) now shows **Closed** when the door or window is closed and **Open** when it is open, matching Apple Home. Matter reports the contact itself: true means the magnet is together. Matter agent **v117**.

## [4.0.371] - 2026-11-18

### Fixed

- A new UniFi UP Sense (UFP-SENSE) shows in the windows and doors strip as soon as Protect sees it, and now also in Ungrouped so it can be set to Door or Window and put in a room. The same row is on the PaperMono Access page. Motion sensors and a door-position sensor that already belongs to a lockable door stay off that list.

## [4.0.370] - 2026-11-18

### Fixed

- An IKEA MYGGSPRAY added from Apple Home no longer sits on **Motion** after the room is empty, and a motion automation can fire the next time someone walks in. The sensor reports occupied once and then sleeps, so the panel kept that first reading and never saw a new rising edge. Occupied now lasts about a minute without a fresh report, a saved node list cannot turn it back on, and the Home row follows that live state. Matter agent **v116**.

## [4.0.369] - 2026-11-18

### Fixed

- The Home page no longer ends in **Fetch is aborted** and then refuses to load. A slow light command held one of the four PHP workers for up to a minute after the browser had already given up, and starting that command aborted the Home refresh so the browser started another. After a while every worker was stuck and a reload sat until Safari aborted it. Commands now return in a few seconds, a tap does not cancel the refresh already on the way, the Home list no longer shells out to scan processes, and the Matter poll waits for subscriptions instead of reading the whole house every few seconds. Matter agent **v115**.

## [4.0.368] - 2026-11-18

### Fixed

- Home stays quick to tap and to refresh. v113 stopped the colour fan-out, but the poll was still reading every bulb in one pass, and the vacuum status read could sit for 8 seconds on the same Matter server. A light tap and the next screen update waited behind that. A large bridge is now one short read at a time, and the vacuum is checked every 20 seconds. Matter agent **v114**.

## [4.0.367] - 2026-11-18

### Fixed

- Light commands stay responsive after the Pi has been up. The background poll was reading every bulb’s colour on a long timeout and, once that read failed, reading each bulb again. Those reads use the same Matter server as On and Off, so a tap waited longer the longer the panel had been running. The poll now stops while a command or pairing is in progress, reads colour less often, skips bulbs the server already marks unavailable, and leaves a node alone for a minute after it times out. Matter agent **v113**.

## [4.0.366] - 2026-11-18

### Fixed

- Pairing follows the Thread 1.3 route the HomePod already advertised. v111 still sent the Timmerflotte through `fe80::1007:…` (`alt=` was the HomePod) and sourced from `fd58:b000:2::253`, a prefix the HomePod never publishes into Thread. Each route information option stays on the router that sent it. The sensor’s prefix uses that router, or the other border agent when the only advertisement came from the mDNS reflector. The handshake is sourced from the Pi’s address in a prefix the router advertised for autoconfiguration (`pio=`). `rio=` is that advertisement and `mesh=` is every `_meshcop` answer. Matter agent **v112**.

## [4.0.365] - 2026-11-17

### Fixed

- Pairing no longer sends the Timmerflotte through the other router (`fe80::1007:…`) when a Thread border agent answers `_meshcop`. v110 advertised the return route (`adv=rio`) but the session still used that other hop, which drops the sensor. The forward path is the border agent, and every other router is told the return route (`alt=`). Matter agent **v111**.

## [4.0.364] - 2026-11-17

### Fixed

- Add device no longer stops with **Fetch is aborted**. That was the browser giving up while the Pi was still starting pairing (Matter agent restart, or the Home list holding the only PHP worker). Pairing now waits, retries the start, and keeps going if the job is already running. The panel PHP server runs a few workers so that list and Add device can proceed together.

## [4.0.363] - 2026-11-17

### Fixed

- Pairing tells the HomePod that `fd58:b000:2::/64` is a route back to the Pi. v109 sourced the handshake from `fd58:b000:2::253` and only marked that prefix on-link. A HomePod does not publish an on-link prefix into Thread, so the sensor’s reply never returned. The advertisement now comes from the Pi’s link-local address and includes a route to the HomePod that advertised the sensor. `adv=rio` means that route was sent. Matter agent **v110**.

## [4.0.362] - 2026-11-17

### Fixed

- Pairing no longer falls back to a link-local source. v108 reported `src=ll` because the Pi’s only IPv6 address is inside the HomePod prefix, and the HomePod does not answer a link-local source. The IKEA plug paired from an address on the LAN subnet. The Pi now uses `fd58:b000:2::253` and tells the LAN that prefix is on-link. Matter agent **v109**.

## [4.0.361] - 2026-11-17

### Fixed

- Pairing no longer uses the Pi’s HomePod-prefix address as the packet source. v107 pinned `fd10:d687:e7bf:4ba8:2ecf:67ff:fe70:97e7` because that prefix was on-link rather than a recorded route. The IKEA plug paired without it: the plug had an address on the LAN subnet, and this sensor does not (`v4=none`). Matter agent **v108**.

## [4.0.360] - 2026-11-17

### Fixed

- The Timmerflotte flashes because the pairing request arrives, then the session stops. The Pi’s address in the HomePod prefix was the packet source, so the HomePod forwarded the reply into Thread. Pairing now uses a LAN address outside that prefix, holds the Thread-prefix address while the session runs, and sends both prefixes through the HomePod that the sensor answered. Matter agent **v107**.

## [4.0.359] - 2026-11-17

### Fixed

- Add device looks up the accessory hostname for a LAN address, the kind that let the IKEA plug pair once the HomePod was on the Pi’s subnet. The Timmerflotte reply still has only the Thread mesh address (`fdef:…`, `v4=none`). That mesh address is not forwarded by the HomePod, so a subnet move cannot pair it. A discovered LAN address is commissioned directly and routed through the advertising HomePod. A guessed `fd10:` address is still not used. Matter agent **v106**.

## [4.0.358] - 2026-11-17

### Fixed

- Add device sends the Timmerflotte through the HomePod that advertised it (`fe80::18e3:…`) instead of the other router advertisement (`fe80::1007:…`, `pref medium`). That other hop was dropping the Matter server connection during pairing. The kernel route for the sensor prefix is removed first and replaced at metric 50, with no Thread address as the source. A status check can no longer hang up the pairing connection. Matter agent **v105**.

## [4.0.357] - 2026-11-17

### Fixed

- Add device no longer commissions a guessed address in the Pi’s own `fd10:` prefix. That attempt failed at once (`Commissioning failed for node 18`) and used up the Timmerflotte pairing code. The sensor’s prefix is now routed through the HomePod that advertised it, without using the Thread prefix as the packet source. Matter agent **v104**.

## [4.0.356] - 2026-11-17

### Fixed

- Add device pairs a Thread sensor on the HomePod’s prefix before the mesh-local attempt. That first attempt was dropping the Matter server connection (`Matter server unavailable`) because the Timmerflotte’s `fdef:` address is not forwarded. The mesh-local route no longer forces the HomePod prefix as its source. Matter agent **v103**.

## [4.0.355] - 2026-11-17

### Fixed

- Add device commissions a Thread sensor on the prefix the HomePod advertises when mDNS only offers the mesh-local address. The Timmerflotte answered on `fdef:badd:6106::/64`, which the HomePod does not forward, while the plug was reachable on `fd10:…/64`. Matter agent **v102**.

## [4.0.354] - 2026-11-17

### Fixed

- Add device routes the accessory’s own prefix through the HomePod when that prefix is not the one the HomePod advertises. The Timmerflotte answered on `fdef:badd:6106::/64` while the HomePod route was `fd10:…/64`, so the pairing session never reached it. Matter agent **v101**.

## [4.0.353] - 2026-11-17

### Fixed

- Add device tells the LAN that the accessory prefix is on-link before the handshake (`pase=pfxra:`). v99 sourced the handshake from that prefix (`pase=pfx:`), but the accessory had no on-link route for it, so the reply still followed the accessory’s default gateway and PASE message 33 never arrived. Matter agent **v100**.

## [4.0.352] - 2026-11-17

### Fixed

- Add device sends the pairing handshake from an address in the accessory’s own prefix (`pase=pfx:`) and delivers it on the LAN to the MAC that answered mDNS. v98 got no router advertisement (`pase=nora`, `ra=no_ra`) and left that prefix unrouted, so the handshake followed the IPv6 default route. Earlier attempts used a source outside the prefix, so a reply could not come back on this link. Matter agent **v99**.

## [4.0.351] - 2026-11-17

### Fixed

- Add device asks the LAN for a router advertisement and installs a prefix that router advertised, sourced from an address in the on-link prefix. v97 sourced the handshake from `fd58:b000:1::1` and pinned the accessory `fd…` host; the toast then showed that Pi address (`pase=ulasrc`) and PASE message 33 still never arrived. When no router answers, that host is left alone (`pase=nora` or `pase=nors`). IPv4 and other addresses from `_matterc` are on the toast as `v4=` and `addrs=`. Matter agent **v98**.

## [4.0.350] - 2026-11-17

### Fixed

- Add device sends the accessory `fd…` address via the Thread border agent from a routable address on the Pi. v96 sourced that packet from the Pi’s link-local (`pase=llsrc`), which a border router does not forward onto Thread. `br=self` means the accessory itself is the only border agent on the LAN. Matter agent **v97**.

## [4.0.349] - 2026-11-17

### Fixed

- Add device listens for a Thread border router on UDP 5353. The previous search waited on a random port, so a HomePod answering mDNS was missed and the handshake followed the IPv6 default route (`pase=nobr`). When no border router answers, the accessory address is sent on the LAN from the Pi’s link-local instead of the gateway. Matter agent **v96**.

## [4.0.348] - 2026-11-17

### Fixed

- Add device no longer pins the accessory `fd…` address to the MAC that answered mDNS. That on-link route (v94) still got no PASE message 33. The host route and neighbor are removed, and the Thread prefix is installed via a border router (HomePod or Apple TV) that is not the accessory. Matter agent **v95**.

## [4.0.347] - 2026-11-17

### Fixed

- Add device no longer parks the accessory `fd…` address on `lo`. That relay aimed the handshake at the link-local on port 5540, which is the port mDNS already advertised, and the accessory never sent PASE message 33. The address is now on-link on the LAN NIC, with a neighbor entry for the MAC that answered `_matterc`. Matter agent **v94**.

## [4.0.346] - 2026-11-17

### Fixed

- Add device no longer marks the accessory `fd…` prefix unreachable. That made CHIP fail at once with network unreachable, which showed up as error_code 1 and CHIP 0x03. Pairing still uses the code and the port from mDNS, and relays those packets to the accessory link-local address. Leftover unreachable `fd` routes from 4.0.345 are removed. Matter agent **v93**.

## [4.0.345] - 2026-11-17

### Fixed

- Add device no longer aims the pairing handshake at the accessory link-local on port 5540. That path (v91) failed with CHIP 0x00000003 Incorrect state. Pairing again uses the code and the port from mDNS, and the accessory `fd…` prefix is unreachable only while that attempt runs so it cannot follow the IPv6 default route to the gateway. The unreachable route is removed when pairing ends. Matter agent **v92**.

### Added

- Plugs and UniFi relays with an auto-off timer show a live “Off in m:ss” countdown on the card while they are on.

## [4.0.344] - 2026-11-17

### Fixed

- Add device sends the pairing handshake to the accessory link-local (`fe80::…%eth0`) instead of the `fd…` address from mDNS. With no Thread route, that `fd` address follows the normal IPv6 default route to the gateway, which drops it, so PASE waits for message 33 and times out. The prefix is also marked unreachable so it cannot use that default route. Matter agent **v91**.

## [4.0.343] - 2026-11-17

### Fixed

- Add device no longer installs a route to the accessory `fd…` address. v89’s `/128` made CHIP send the pairing handshake there, and the accessory never answered (PASE message 33, PBKDFParamResponse). The accessory is on the LAN, so pairing uses its link-local. Existing metric-100 `fd` routes, including that `/128`, are removed at the start of pairing. Matter agent **v90**.

## [4.0.342] - 2026-11-17

### Fixed

- Add device no longer runs `tailscale down`. That rewrote DNS and dropped subnet routes for the whole pairing window, so UniFi Access and Protect showed every device disconnect and then reconnect. Tailscale IPv6 is hidden; the tunnel stays up.
- The Thread route learned from `_matterc` is now a /128 to the accessory address. The previous /64 used the accessory’s own link-local as the next hop (`fdef:badd:6106::/64 via fe80::2a70:…`), which blackholed the prefix. That static /64 is removed at the start of pairing. Matter agent **v89**.

## [4.0.341] - 2026-11-17

### Fixed

- Add device no longer hangs up on the Matter server after 75 seconds. A seen Thread accessory now gets one 3 minute `commission_with_code` call. A client timeout is not retried (that abort was the `Matter server timed out` toast). The error includes the last Matter container log line.

## [4.0.340] - 2026-11-17

### Fixed
- **Apple Home Add device still timing out after the Thread route exists:** the panel could see `_matterc` on a high port while Matter Server's own mDNS never got the replies, because `avahi-daemon` holds UDP 5353. Add device now stops avahi, restarts Matter so CHIP can bind that port, then starts avahi again (AirPlay pauses only during pairing). Diag includes `mdns5353=`. Matter agent **v87**.

## [4.0.339] - 2026-11-17

### Fixed
- **Apple Home Add device:** parse real `_matterc` DNS replies (ignore bare `fe80 +Nb` UDP), install one Thread `fd…/64` route from an AAAA when present, and stop the long RIO poll that burned Apple's pairing window. Diag leads with `matterc=` `fd=` `via=` `ra=`. Matter agent **v86**.

## [4.0.338] - 2026-11-17

### Fixed
- **Apple Home Thread pairing root cause:** when the kernel never installs Apple BR RIOs (`thread_route=none` with only `fe80::/64`), Add device now parses `rdisc6` / resolved `_matterc` Thread prefixes and installs a static `fd…/64 via fe80::…` route (same workaround as Home Assistant on broken RIO stacks), enforces Matter `--network host`, and reports `ra=` / `net=` / `fwd=` in diag. Matter agent **v85**.

## [4.0.337] - 2026-11-17

### Fixed
- **Apple Home Matter Thread RIO:** after pausing Tailscale, Add device waits longer for HomePod/Apple TV IPv6 RIOs on eth0, verifies the Tailscale shield actually took (diag `ts=shielded` / `shield=ok|fail`), skips Matter Docker restart mid-pair, and stops claiming Tailscale is “active” when only the iface node remains. Matter agent **v84**.

## [4.0.336] - 2026-11-17

### Fixed
- **Apple Home Matter + Tailscale:** Add device auto-pauses Tailscale (`tailscale down` / IPv6 off / flush `fd7a:…` routes) for the pairing window, then restores it — so Thread RIOs on eth0 are not drowned out. Matter agent **v83**.

## [4.0.335] - 2026-11-17

### Fixed
- **Tailscale mistaken for Thread:** discovery diag no longer treats Tailscale `fd7a:115c:a1e0::` / `tailscale0` as an Apple Thread route; Matter primary NIC skips VPN overlays; clearer timeout copy when `_matterc` was seen but eth0 has no Thread RIO. Matter agent **v82**.

## [4.0.334] - 2026-11-17

### Changed
- **Error toasts stay until clicked** (success toasts still auto-hide), so long Matter pairing / diag messages can be read or copied.

## [4.0.333] - 2026-11-17

### Fixed
- **Thread RIO sysctls actually applied on update:** refresh `yarbo-matter-setup` before Matter setup / `ipv6-route`, persist `/etc/sysctl.d/99-yarbo-matter-thread.conf`, verify `accept_ra_rt_info_max_plen`, restart Matter after enabling RIOs, and append a live discovery diag (iface / plen / Thread route / `_matterc`) to Add device timeouts. Matter agent **v81**.

## [4.0.332] - 2026-11-17

### Fixed
- **Apple Home Thread multi-admin discovery:** accept Apple border-router IPv6 RIOs (`accept_ra=2`, `accept_ra_rt_info_max_plen=64`), rebind shared HA `matter-server` when `--primary-interface` is wrong/missing, and keep the first discovery attempt shorter so a retry still fits the pairing-mode window. Matter agent **v80**.

## [4.0.331] - 2026-11-17

### Fixed
- **Apple Home Add device Thread/mDNS timeout:** recreate Matter when `--primary-interface` is missing (v77 only skipped unknown inspect), add IPv6 multicast route, and on discovery failure force-rebind the LAN NIC then retry once. Matter agent **v79**.

## [4.0.330] - 2026-11-17

### Fixed
- **Add device gateway 524 over Cloudflare:** pairing now starts a background Matter job and the UI polls with short requests, so Apple Home codes are no longer cut off by Cloudflare’s ~100s origin timeout. Matter agent **v78**.

## [4.0.329] - 2026-11-17

### Fixed
- **False “Matter server is not ready” on Add device:** a healthy Matter server (already showing connected devices) is no longer torn down when Docker inspect cannot read `--primary-interface`; only a known wrong NIC triggers recreate. Matter agent **v77**.

## [4.0.328] - 2026-11-17

### Fixed
- **Matter pairing timeouts / discovery:** pick a LAN NIC with IPv6 link-local for CHIP `--primary-interface`, recreate the Matter container when that NIC was wrong/missing, and preflight IPv6 before Add device — so Apple Home Thread share is less likely to time out. Matter agent **v76**.

## [4.0.327] - 2026-11-17

### Fixed
- **Matter Add device error_code 1:** when pairing starts but the Pi never finds the accessory (common with Apple Home Thread share), show a clear LAN/HomePod/fresh-code message, remove the incomplete node stub, validate Manual Pairing Code checksums, and allow a longer commission wait. Matter agent **v75**.

## [4.0.326] - 2026-11-17

### Fixed
- **Matter Add device “error 28”:** CHIP **0x1C / 28** (uninitialized) and **0x28** (in use) now show clear steps; the Matter server is warmed up before pairing, wrong-length codes are rejected early, and one automatic retry runs when the stack was not ready. Matter agent **v74**.

## [4.0.325] - 2026-11-17

### Added
- **Matter motion / occupancy sensors:** Occupancy Sensing cluster maps to the same `has_motion` / `motion` / `motion_at` fields as UniFi PIR — room 👤 alert, Automations When motion / no motion for. Matter contacts already share UniFi door/window workflows (opens/closes, ACCESS, Door/Window). Matter agent **v73**.

## [4.0.324] - 2026-11-17

### Fixed
- **IKEA / Matter plug pairing from Apple Home:** pairing codes with dashes or spaces are accepted, failed Add device shows clearer steps (Turn On Pairing Mode, not Look for devices / sticker QR), and the Home hint explains that Look for devices only finds Hue Bridge lights. Matter agent **v72**.

## [4.0.323] - 2026-11-17

### Fixed
- **Vestaboard stayed on night until the website opened:** Morning leave no longer soft-locks on `night_active` when the overnight window has ended. The watcher refreshes companions on leave and retries the live snapshot so the Note resumes without a browser poll.

## [4.0.322] - 2026-11-17

### Fixed
- **Vestaboard quiet/night still flicking Yarbo:** Overnight sticks until the scheduled end (+ ~90s grace). A refused morning leave no longer falls through to post Yarbo (flaps started toward Yarbo then night overwrote mid-change). Skipped live writes no longer clear `night_active`. Night/quiet layouts count as our own board so GET refresh does not arm a false app-hold. Config saves are atomic; timezone from the browser only fills empty/UTC; ticks are single-flight.

## [4.0.321] - 2026-11-17

### Fixed
- **Vestaboard quiet/night flickering to Yarbo:** Sticky overnight now needs ~90s outside the clock window before resuming live status, quiet no longer force-rewrites every tick, live POSTs are blocked while quiet/night is active, and status polls cannot replace a real timezone with UTC (that briefly dropped overnight and posted Yarbo).

## [4.0.320] - 2026-11-16

### Added
- **Panel weather:** A compact current-weather icon and temperature (°C) sit next to the Control Panel title on every page, using the same lat/lon as sunrise/sunset (saved coords, Yarbo GPS, or timezone city). Open-Meteo, no API key; cached ~12 minutes. Hidden when location is unknown or the fetch fails.

## [4.0.319] - 2026-11-15

### Added
- **Automations Then — Set all lights:** With two or more lights in Then, a bar lets you pick On / Off / Pulse (colour × times) or Brightness once and **Apply to all**, so you do not edit dozens of chips one by one.

## [4.0.318] - 2026-11-15

### Fixed
- **Pulse flashed only dimly:** The wave set colour without raising level, so lights stayed at their prior brightness. Each flash now drives **brightness 100** before the pulse colour.

## [4.0.317] - 2026-11-15

### Fixed
- **Pulsing ~100 lights at once flooded Hue and stuck them on:** Each Pulse Then spawned its own process and hammered the bridge. All Pulse actions in one Then now share a single wave worker: one state snapshot, colour→off in chunks of 12 with gaps, then restore. Far fewer dropped Offs and a clearer room-wide flash.

## [4.0.316] - 2026-11-15

### Fixed
- **Pulse barely flashed and lights stayed on:** Hue was flooded (brightness 100 + colour + off) so Off was dropped and sticky “on” restored the room. Pulse is now colour→off only with a longer visible dwell, always ends with a settling Off before restore, and the tick’s was-off wins so sticky live state cannot turn lights back on.

## [4.0.315] - 2026-11-14

### Fixed
- **Pulse still left lights green / yellow after the flash:** Sticky cache often treated the pulse RGB as the prior look, and a single Off after colour was ignored on Hue. Pulse now prefers a live look (and trusts “was off”), ignores restore colours that match the pulse hex, clears pulse chroma with colour-temp when resuming, and hard-offs with Level 0 retries when the light started off. Matter agent **v71** clears RGB sticky on Off.

## [4.0.314] - 2026-11-14

### Fixed
- **Automation Pulse left lights stuck on / on the pulse colour:** After the flash, lights now resume the look from before the pulse (brightness + colour, or Time of day white) instead of staying on the pulse colour or needing a manual Off. Lights that were off stay off. Matter agent **v70** also clears leftover RGB sticky when restoring colour temperature so the web tile matches.

## [4.0.313] - 2026-11-14

### Changed
- **Home room name-dot while a vacuum is working:** Hall / Landing (and other rooms) show the same green name-dot as an on plug when a vacuum in that room is Cleaning / Emptying / Washing / Refilling — not the full green room tile (that stays lights-only).

## [4.0.312] - 2026-11-14

### Fixed
- **S10 (Martynas) Vac+mop tile shows Error on the water collection dock:** Service stops (empty / wash / refill) often arrive as OperationalState Error with camelCase labels like `WaterTankEmpty`. Those now normalize to Emptying / Washing / Refilling (service before Error), not a hard fault. Matter agent **v69**.

## [4.0.311] - 2026-11-14

### Fixed
- **Vacuum Start toast `Vacuum error ([0])` after the robot already left the dock:** SwitchBot briefly reports OperationalState Error with OperationalError list `[0]` (NoError). That string was treated as a real fault and the Start response failed even though Cleaning had begun. List-form NoError is ignored again. Matter agent **v68**.

## [4.0.310] - 2026-11-14

### Fixed
- **Vacuum Start still `Refuse to start mopping` / no mop rack with Vacuum selected (v66):** RvcCleanMode tags were wrong (`Vacuum` was `0x4000`, `Mop` was `0x4001`). Matter/CHIP defines **DeepClean=`0x4000`, Vacuum=`0x4001`, Mop=`0x4002`**. Start was treating Vacuum as mop and switching to DeepClean (or leaving mop CurrentMode), so Run Cleaning refused without a mop rack. Matter agent **v67**.

## [4.0.309] - 2026-11-14

### Fixed
- **Vacuum Start blocked with `no vacuum-only Clean Mode` on v65:** `CLEAN_DEEP` (suction intensity) was misclassified as Vac+mop, so Idle on Deep looked like mop mode and Start aborted. Deep/Quiet/Auto count as vacuum; Start picks a non-mop Clean Mode and no longer hard-aborts when vacuum-only is missing. Matter agent **v66**.

## [4.0.308] - 2026-11-14

### Fixed
- **Vacuum Start `Refuse to start mopping` / no mop rack with Vacuum selected:** Vac/Mop chips are preference-only, so Matter could still be in mop/Vac+mop. Start now forces a **verified vacuum-only** Clean Mode before Run Cleaning (never falls back to Vac+mop via the Vacuum tag), and surfaces mop-rack StatusText without attempting Run Cleaning when mop is requested. Matter agent **v65**.

## [4.0.307] - 2026-11-14

### Fixed
- **Vacuum Start still fails with `[matter v63]` from the dock:** SwitchBot treats empty `SelectAreas([])` as *no rooms* (Cleaning stays Idle). Pad Start now sets **Clean Mode** first, selects **real room IDs** (all rooms = every ID; subset = those rooms — never `[]`), then **timed** ChangeToMode Cleaning (3s). Actively Charging still skips SelectAreas. Matter agent **v64**; errors include `[matter v64]` and any device StatusText.

## [4.0.306] - 2026-11-14

### Fixed
- **Vacuum Start still fails with `[matter v62]` while Idle:** K11+ has no Matter battery, so Idle/Stopped was treated as off-pad and All-rooms only tried empty `SelectAreas([])`. Start from the pad now cascades **all room IDs → `[]` → Cleaning-only**; actively Charging stays Cleaning-only. Room chips are preference-only until Start (no Matter SelectAreas on every tap). Matter agent **v63**; errors include `[matter v63]`.

## [4.0.305] - 2026-11-14

### Fixed
- **Vacuum Start still `ChangeToMode (generic failure)` after v61:** Cleaning-only from Idle/Docked on the pad was not enough. Start now matches Home Assistant again for Idle/Docked/charge-complete: **SelectAreas** (`[]` for All rooms, or the picked rooms) **then Cleaning**. SelectAreas is skipped only while *actively* Charging (**4.0.93**). Leftover Cleaning/Mapping still Idle-resets; already-Idle retries without a no-op Idle. Matter agent **v62**; errors include `[matter v62]`.

## [4.0.304] - 2026-11-14

### Fixed
- **Vacuum Start `ChangeToMode (generic failure)` on the pad again:** 4.0.299–300 reintroduced SelectAreas before Cleaning (Home Assistant order), but SwitchBot **K11+** refuses SelectAreas while Charging/Docked/Idle-on-pad — the same bug fixed in **4.0.93**. Start from the pad is **ChangeToMode Cleaning only** again (Apple Home / 4.0.100); SelectAreas runs only off the pad with a room subset. Matter agent **v61**; errors include `[matter v61]`.

## [4.0.303] - 2026-11-14

### Added
- **Lymow Plan hold / Plan resume in Automations:** When and Only if can use Vestaboard **PLAN HOLD** for Lymow (`work_status` PAUSE), same chips as Yarbo. Example: When Lymow Plan hold → turn on a light.

## [4.0.302] - 2026-11-14

### Added
- **Yarbo / Lymow Heading home in Automations:** When and Only if can use Vestaboard **HEADING HOME** / **DOCKING** — Yarbo `returning_to_dock`, Lymow docking / pause-docking / Returning. Example: When Heading home → turn on a gate light.

## [4.0.301] - 2026-11-14

### Added
- **Yarbo Plan hold / Plan resume in Automations:** When and Only if can use Vestaboard **PLAN HOLD** (`planning_paused`) and when that hold clears. Example: When Plan hold → turn on a light, or Only if Plan hold before another When fires.

## [4.0.300] - 2026-11-14

### Fixed
- **Alejandro (K11+) still toasting `ChangeToMode (generic failure)`:** K11+ does **not** accept Operational **Start** (only Pause/Resume/GoHome). Start now does SelectAreas → Cleaning, and on failure **Idle reset** → SelectAreas → Cleaning again (never Mapping). Vacuum/Mop chips are preference-only so they no longer toast Clean Mode refusals on the pad. Matter agent **v60**; vacuum commands force-restart a stale agent; errors include `[matter v60]` so you can confirm the update stuck.

## [4.0.299] - 2026-11-14

### Fixed
- **Matter vacuum Start still toasting `ChangeToMode (generic failure)`** on SwitchBot K11+/S10: Start now matches Home Assistant — **SelectAreas** (empty list for All rooms, or the picked rooms) **before** Cleaning — then Operational Start + retry if needed. Matter agent **v59**; the panel replaces a stale agent after Settings update when the version is below the minimum.

## [4.0.298] - 2026-11-14

### Fixed
- **Yarbo auto lights stayed off while mowing at night:** leftover `charging_status` during a running plan made the robot look docked, so sunset→sunrise dock lights never turned on. An active (non-paused) plan or return-to-dock now counts as off the pad, and the loop re-applies when the MQTT agent’s lights hold does not match.

## [4.0.297] - 2026-11-14

### Fixed
- **Matter vacuum Start `ChangeToMode (generic failure)`** on SwitchBot **K11+** (Alejandro) and **S10** when the tile showed **Idle** on the pad: Stopped + battery full/charging is treated as **Docked**, Start retries with Operational **Start** then Cleaning (never Mapping), and Vacuum/Mop chip refusals on the pad keep the preference instead of toasting a hard failure.

## [4.0.296] - 2026-11-14

### Fixed
- **Powerwall stayed offline until the web UI reloaded:** status is cache-only (by design), so recovery must be in the background. The automations loop now refreshes Powerwall **before** Home `tick()`, retries transient Tesla HTTP errors, serializes token refresh with `powerwall-api.lock`, backs off 45s after a failed fetch (instead of pretending it succeeded), and a stale/offline cache from status nudges the runner to retry without calling Tesla in the browser request.

## [4.0.295] - 2026-11-14

### Added
- **Yarbo dock lights (sunset → sunrise):** Settings → Yarbo opt-in turns robot lights **on** while off the charge pad between sunset and sunrise, and **off** on the pad or in daylight. Runs in the background automations loop (no browser needed). Uses Home Automations sun coordinates; a manual Lights tap is left alone until the next dock or sun change.

## [4.0.294] - 2026-11-14

### Fixed
- **Night / quiet hours stuck until the web UI opened:** leftover **UTC** Vestaboard timezone no longer waits for a browser poll — the watcher adopts the Home Automations or PaperMono zone (or the OS zone) so 07:00 means local morning. Morning leave also posts the saved live page **before** Tesla/Lymow companion refresh, and skips that refresh while exiting overnight, so exit does not hang behind a slow Powerwall probe. `nightHoursEndAt` matches clock-only night hours (no UniFi inventory gate).

## [4.0.293] - 2026-11-14

### Changed
- **Yarbo mow trail visibility:** thicker opaque orange stroke drawn above the zone fills (the old pale lime under the blue wash was nearly invisible).

## [4.0.292] - 2026-11-14

### Added
- **Yarbo mow trail on the Location Map:** while a plan is running (and on the way home), the panel stores a shared GPS breadcrumb in `data/yarbo-mow-trail.json` and every browser paints the same lime path behind the robot. The trail clears automatically once the mower is back on the charge pad.

## [4.0.291] - 2026-11-14

### Changed
- **Mobile module tabs:** Yarbo / Powerwall / Lymow / Home / UniFi sit on one compact row instead of stacking and eating the first screen.
- **Automations editor (desktop):** the Add devices tray sits in a sticky right-hand column beside When / Only if / Then so you can drag without scrolling the whole page. Mobile keeps the stacked layout.

## [4.0.290] - 2026-11-13

### Fixed
- **Lymow still showed `CHARGE · Orchard` after 4.0.289:** on the pad, State becomes **CHARGE** even when `work_status` is still WAIT/PAUSE/DOCKING, so the zone name stayed. Zone labels now clear whenever the mower is on-pad charging unless work is still **MOWING** (mid-mow top-up).

## [4.0.289] - 2026-11-13

### Fixed
- **Lymow State kept the last zone after docking** (for example `CHARGE · Orchard` and “Mowing Orchard…” while on charge). Zone names now clear when the mower is charging/idle after the job — only WAIT / MOWING / PAUSE / DOCKING / ESCAPE keep the active zone label.

## [4.0.288] - 2026-11-13

### Fixed
- **Vestaboard WORK DONE n% missing while mowing:** after cloud-only MQTT, `plan_feedback` was never cached because the cloud client had no `telemetry_stream` and ignored `data_feedback`. The agent now subscribes to plan progress (data_feedback + `device/plan_feedback`) and polls `get_plan_feedback` while a plan is running so the Note again shows **WORK DONE** percent instead of only the head name.

## [4.0.287] - 2026-11-13

### Fixed
- **Location Map spurious dock markers:** Yarbo `allchargingData` often includes zone-linked recharge approach points (ids like `5` / `1` / `3`, `hasChargingStation: 0`) that were drawn as green docks. The map now keeps the primary `chargingData` pose and only draws `allchargingData` entries that look like a real charging pad.

## [4.0.286] - 2026-11-13

### Fixed
- **Location Map zones listed but invisible on the satellite map:** after cloud-only MQTT, `get_map` often arrived without `read_gps_ref` / per-zone origins. The fallback walker treated local `{x,y}` metres as lon/lat, so GeoJSON landed near the equator while GPS lock kept the view on the yard (and skipped `fitBounds`). Cloud map load now also fetches `read_gps_ref`, app-zone extract uses that origin, `{x,y}` is never treated as GPS, and loading zones always re-adds the overlay layer and fits bounds.

## [4.0.285] - 2026-11-13

### Fixed
- **Vestaboard Night open/close lag (~45s):** overnight ticks no longer stack a Vestaboard GET plus full Protect sensors+/lights+Access refreshes on every loop. Night reuses inventory the automations runner just wrote (or refreshes only stale Access/Protect contacts, skipping lights), probes the Note for app-hold about once a minute, and idles ~1s so open/close reaches the flaps in a few seconds without extra UniFi load.

## [4.0.284] - 2026-11-13

### Fixed
- **Vestaboard Night hours dropping to Yarbo overnight:** the background watcher could leave night and write the daytime Yarbo page (or treat that Yarbo page as an app hold until morning). Opening the website forced night back via `sendNow`. Night hours now follow the **clock alone** once enabled (no UniFi inventory gate), leftover **UTC** timezone stamps upgrade to the OS zone, and Yarbo/Powerwall/Lymow live pages are recognized as ours so they clear overnight hold and get force-replaced with the night layout.

## [4.0.283] - 2026-11-12

### Changed
- **PaperMono / Paper Colour Yarbo + Lymow status (firmware 0.1.96 / 0.2.30-colour):** Plans and robot pages show **battery %** plus a clear status — Mowing, Heading home, On dock · Charging/Full, Idle, Paused, Rain — and a charge line. Lymow uses the same wording (was ALL-CAPS MOWING/DOCKING).

## [4.0.282] - 2026-11-12

### Changed
- **PaperMono Plans / Lymow (firmware 0.1.95):** more chips per page — **14** plans (7×2) and **12** Lymow zones (6×2), with row height stretched to fill the panel instead of leaving a blank band under PREV/NEXT.

## [4.0.281] - 2026-11-12

### Changed
- **Vestaboard Night open alerts:** when two or more doors/windows are open, rows 2 and 3 always show the first two names (no more `+N MORE`). As contacts close, the next open name slides onto the board. The overnight watcher polls about every **2 seconds**, and Home Automations nudges it when the open set changes.

### Added
- **Automations When / Only if — Night door/window open:** fires when the Vestaboard night open alert becomes active. The tray chip appears only while Night hours is enabled; existing rules stay saved and sit dormant until Night hours is on again.

## [4.0.280] - 2026-11-12

### Changed
- **PaperMono Plans page (firmware 0.1.94):** Lymow-style layout — **START / DOCK / STOP** on one row, denser two-column plan chips (8 per page) with **PREV / NEXT**, less empty space. When rain is detected the page shows **Rain detected — cannot start a plan while raining** and START stays inactive (server still blocks). Paper Colour **0.2.29-colour** gets the same layout.

## [4.0.279] - 2026-11-12

### Fixed
- **PaperMono / Paper Colour Start plan while raining:** tablet Plans Start posts to `/api/device.php`, which now uses the same rain gate as the website Plans page and Automations (was previously unguarded).

## [4.0.278] - 2026-11-12

### Fixed
- **Plans Start while raining:** the Plans page Start button (and `/api/plans.php` start) now refuse when Status shows rain — same gate as Automations Start plan. Use Automations **When Rain → Dock** to send Yarbo home; the panel does not auto-dock on its own.

## [4.0.277] - 2026-11-12

### Added
- **Yarbo Rain / Dry in Automations:** When and Only if can use Yarbo **Rain** (sensor wet at/above Settings → Rain sensitivity) and **Dry** (rain cleared). Example: When Rain → Dock. Automation **Start plan** is refused while rain is detected (the robot also blocks rain starts itself).

## [4.0.276] - 2026-11-12

### Fixed
- **Camera person (and other smart) detections not firing Automations:** Protect’s Integration event stream often sends person/vehicle on a later partial `update` frame (device/type omitted). The subscriber now merges those updates by event id before stamping cameras, lowercases detect types, keeps listening across restarts, and the UniFi status line shows detections live/offline so a dead WebSocket is obvious.

## [4.0.275] - 2026-11-12

### Added
- **Automations After Then → Resume previous state:** optional timer / when-When-stops / sunset / sunrise follow-up that restores each light’s prior on/off, brightness, and colour (instead of only turning off). Pick **Resume previous state after a timer** for camera detection → blue for N minutes → back to white.

## [4.0.274] - 2026-11-12

### Fixed
- **UniFi “Fetch is aborted” and empty Show on Home / no cameras in Automations:** the UniFi page no longer blocks on a live Protect inventory pull (that often exceeded the browser abort timeout). It serves the last inventory immediately and refreshes cameras in the same background job as sensors/lights/doors so Automations can list them without opening UniFi first.

## [4.0.273] - 2026-11-12

### Added
- **Camera smart detections as automation triggers:** UniFi Protect Integration `subscribe/events` feeds person / vehicle / animal / package / line crossing (and camera motion) into Home Automations When / Only if. Uses the official Protect API key WebSocket only — no private events API.
- **Only if “Copy from When” / “Copy from Then”:** one tap copies those devices into Only if as editable chips.

## [4.0.272] - 2026-11-12

### Fixed
- **“background updater idle — restart the panel” while Last written was just now:** successful Note writes and recent `last_sent_at` now count as updater activity (heartbeat alone was missing after browser/`--once` sends), status quietly nudges the watcher when it looks idle, and the UI no longer tells you to restart the panel for a brief catch-up.

## [4.0.271] - 2026-11-12

### Fixed
- **“Panel gateway timed out (504)” stuck for ages:** offline/transient status JSON was still raising the red banner, any client “Retrying…” text was rewritten as a Funnel 504, and opening Settings aborted status polls so the banner could not clear. Transient robot-offline responses now clear the banner (Offline hint only), gateway rewriting is limited to real proxy failures, and status keeps polling while Settings is open so Panel health stays live.

## [4.0.270] - 2026-11-12

### Fixed
- **Sluggish / blank dashboard after refresh:** the first status poll no longer waits for Settings to finish, browser telemetry uses a 1s prefer-cache budget, and the MQTT agent cools down after a cold miss so an offline Yarbo does not burn ~2.5s on every 5s poll. Status responses include a `timing` + Panel health strip (Settings → Updates) with server ms, client RTT, cache age, and Vestaboard watcher heartbeat.

## [4.0.269] - 2026-11-12

### Fixed
- **Night mode stayed on the Note until the web page opened:** writing the overnight layout also overwrote the saved live snapshot, so after night ended — especially with Powerwall/Lymow still offline from the overnight probe skip — the watcher could not restore live flaps and waited until a browser `send` did it. Night/quiet writes no longer replace `last_live_codes`, corrupted overnight snapshots are ignored, and leave-night will post the composed live/offline page without needing the UI open.

## [4.0.268] - 2026-11-12

### Fixed
- **Vestaboard “background updater idle — restart the panel”:** the Note watcher heartbeated only after Powerwall/Lymow probes (Lymow can take ~40s), so the UI regularly looked dead overnight even while the loop was running — and extra `vestaboard_watch --once` spawns from PaperMono + the MQTT agent raced the main loop and starved tablet polls. Heartbeat now updates first (and overnight skips Tesla/Lymow), PaperMono open/close only nudges the existing loop, and the MQTT backup runs only when the heartbeat is actually stale.

## [4.0.267] - 2026-11-12

### Fixed
- **Night door open stayed on HOUSE SECURE:** PaperMono could light the alert from inventory while the Vestaboard watcher had not yet written the open layout. Compact now composes the open-alert flaps for the tablet Note and nudges the watcher loop when inventory open state disagrees with the watcher sticky, so the physical Note updates without blocking Funnel.
- **PaperMono stayed unlocked after night alert cleared:** when a night/error alert navigated away from lock and the condition cleared (door closed), firmware now returns to the lock screen. Firmware **0.1.93**.

## [4.0.266] - 2026-11-12

### Fixed
- **PaperMono night door light:** compact looked for the wrong sticky flag (`night_open` instead of `night_last_open`) and, after the Funnel hang fix, always treated the overnight preview as secure — so the alert LED stayed off when a door/window opened. It now uses the watcher sticky, overnight flap text, or a cheap inventory-only contact read (no Access refresh) for `vestaboard_night_open`.

## [4.0.265] - 2026-11-12

### Fixed
- **PaperMono remote online then offline:** compact no longer pushes a browser client-certificate subdomain as `remote_url` (that overwrote the tablet’s stored Funnel URL after one successful poll). Tablets only receive Tailscale Funnel (`*.ts.net`); firmware **0.1.92** also refuses to replace a stored Funnel remurl with a non-Funnel host.
- **Night hours still showing Powerwall:** when the Vestaboard watcher was idle, sticky `night_active` could mirror leftover live Powerwall flaps while the UI said night mode. Preview/compact now keep the overnight layout unless the board already looks like night/quiet, and the watcher no longer runs a daytime UniFi `nightLayoutHash()` scan that stalled it into “background updater idle”.

## [4.0.264] - 2026-11-12

### Fixed
- **PaperMono remote / Panel URL subdomain:** opening Settings from a cert-gated public hostname no longer fills Panel URL with that subdomain (`http://….ch:8080`). Panel URL must be the Pi’s LAN IP for home Wi‑Fi. Travel Wi‑Fi keeps using Tailscale Funnel (`*.ts.net`); choosing a custom HTTPS URL no longer turns Funnel off, and tablets prefer the Funnel origin so they are not sent a browser client-certificate site they cannot use.

## [4.0.263] - 2026-11-12

### Fixed
- **Remote 504 during night hours (browser):** Vestaboard status no longer re-scans UniFi doors on every panel poll overnight — `isNightHours()` / the web Note preview were still kicking Access refreshes and rebuilding door lists, which tipped Funnel into HTML **504 Retrying…** even after 4.0.262 fixed PaperMono compact. The watcher keeps updating open/secure on the Note; the web preview uses the last board / secure night layout. Transient robot timeouts also return JSON 200 so proxies do not swap in a gateway error page.

## [4.0.262] - 2026-11-12

### Fixed
- **Remote 504 / PaperMono no R / blank Vestaboard overnight:** companion compact no longer blocks on MQTT agent spawn (Funnel tablets only wait ~8–12s), and night-hours compact no longer re-scans UniFi doors on every poll. That hang left tablets Offline without an **R**, wiped the Note preview, and queued the browser into gateway 504s. Firmware **0.1.91** also gives Funnel a slightly longer HTTP budget (Wi-Fi Update after this panel version).

## [4.0.261] - 2026-11-12

### Fixed
- **Slow remote panel / blank Vestaboard / “open on LAN”:** status polls no longer wait on MQTT agent spawn or a live Powerwall refresh (those were tipping Funnel into HTML 504s). They prefer cached robot telemetry, keep the last Vestaboard preview across timeouts, retry quietly instead of asking you to open the home network, and Home keeps retrying instead of stopping on “still starting”.

## [4.0.260] - 2026-11-12

### Changed
- **PaperMono alert Screen names:** the Alerts “Screen” dropdown uses the same page titles you set under Menu (for example MESSAGES / VESTABOARD / HOME CONTROL), not the fixed MAIL / NOTE / HOUSE labels. Yarbo, Lymow, Stay put, and Lock screen stay as they are.

## [4.0.259] - 2026-11-12

### Fixed
- **Panel very slow / radio orphans:** concurrent Play/volume/announce could leave many nohup Classic FM (and other talkback) ffmpeg processes running after state was cleared. Stop/Play now reaps those UDP talkback orphans under a lock, `panel_recover_speed.sh` matches `-f adts udp://…` (not only airplay/homepod argv), and Matter listen backs off when the server is not ready so it stops flooding the log.

## [4.0.258] - 2026-11-12

### Added
- **PaperMono alert backlight and screen:** each Alerts row can enable backlight, set brightness %, and choose which screen to open (including lock screen, or stay put). Holds until the error clears or the message is read. Firmware **0.1.90**.

## [4.0.257] - 2026-11-12

### Changed
- **Vestaboard night/quiet view lock:** on the web Note card and PaperMono NOTE page, Yarbo / Powerwall / Lymow / ALL / Rotate stay disabled during night or quiet hours, with a short note. Messages from the Vestaboard app still take over the board, and **Resume** remains available. Firmware **0.1.89**.

## [4.0.256] - 2026-11-12

### Fixed
- **Gateway 504 banner:** when Cloudflare (or another proxy) returns an HTML timeout page instead of JSON, the red banner now says to refresh on the home network instead of dumping `<!DOCTYPE html>…`. The last Vestaboard preview is kept until status succeeds again.

## [4.0.255] - 2026-11-12

### Added
- **PaperMono alert colours:** Settings → E-paper → Alerts lets you pick a colour and Flash for message received, Yarbo/Lymow/Powerwall errors, and a new **Night door/window open** light (only while Vestaboard Night hours is active and a watched UniFi contact is open). Firmware **0.1.88** (Wi-Fi Update after this panel version).

## [4.0.254] - 2026-11-12

### Fixed
- **PaperMono / Paper Colour home vs remote:** when Remote access (Funnel or a public subdomain) is on, a tablet on the home Wi-Fi that falls back to HTTPS no longer shows as **Online — remote**. Presence follows the flashed home SSID vs travel Wi-Fi. Firmware **0.1.87** / **0.2.28-colour** (Wi-Fi Update after this panel version).

## [4.0.253] - 2026-11-12

### Fixed
- **Vestaboard Night hours after Updates:** Night hours stayed enabled in Settings unless UniFi door/window contacts were already loaded. Right after an update that inventory is often empty for a bit, so a watcher save or Settings refresh cleared the preference. The setting is kept across those UniFi blips; you can still turn it off manually.

## [4.0.252] - 2026-11-11

### Fixed
- **Intermittent `get_device_msg` banner:** when cloud MQTT misses a 4s `data_feedback` reply, the panel keeps the last robot snapshot (and hides the red banner once status was already loaded) instead of showing the raw SDK timeout.

## [4.0.251] - 2026-11-11

### Fixed
- **Plug motor mode:** Home ⚙️ only offers motor mode on plugs that report watts (and the API rejects enabling it otherwise).

## [4.0.250] - 2026-11-11

### Added
- **Automations watts / volts / amps:** Matter plugs with Electrical Power Measurement (IKEA **GRILLPLATS** and similar; also INSPELNING when reported) can use **watts / volts / amps above or below** as a When trigger or Only-if condition.
- **Plug live electrical tile:** show **W · V · A** next to On/Off when the fabric reports them. GRILLPLATS puts metering on a sibling Electrical Sensor endpoint — those readings are merged onto the plug row.
- **Plug motor mode:** on Home ⚙️, next to auto-off — Off from the website, automations, or plug auto-off is **queued** while draw is at or above the limit, then completed when load drops (so the Off is not missed). The tile shows **Cancel off** while queued. If Apple Home turns it off while loaded, the Matter agent turns it back **On** until a queued Off can finish safely.

## [4.0.249] - 2026-11-11

### Added
- **Matter climate + contact sensors:** Temperature / Humidity Measurement and Boolean State endpoints (e.g. IKEA VINDSTYRKA / PARASOLL) show on Home without needing On/Off. Climate samples join the 30‑minute / 1‑year history charts; contacts appear on PaperMono **ACCESS** with last-change times.
- **Matter plug watts:** Electrical Power Measurement (and legacy ActivePower) surfaces as live **W** on plug tiles when the fabric reports it.
- **Climate history sampling:** heater temps stay in `last_devices`; the sampler also reads Matter fabric / home-nodes-cache and wakes on a due timer so restarts do not skip a full 30 minutes.

### Fixed
- Empty heater history and sparse UniFi climate samples after sampler restarts.

## [4.0.248] - 2026-11-11

### Fixed
- **Doors tile climate:** status pills that include temperature/humidity (e.g. `Closed · 17.8° · 64% RH`) open the same climate history chart as Home sensor tiles.

## [4.0.247] - 2026-11-11

### Added
- **Climate history:** UniFi Protect sensors and Mill/Matter heaters (any device with temperature, humidity when present) sample every 30 minutes into size-capped files kept for **1 year**. Tap a sensor status or heater room temp to open charts with date range, 30‑min / daily views, and trends. Chart.js is vendored under `public/vendor/` and installed automatically on panel update.

## [4.0.246] - 2026-11-09

### Fixed
- **PaperMono night/quiet faster:** compact uses the night/quiet clock (not only the watcher sticky flag) so the lock screen and NOTE switch as soon as the window starts, and lock-screen polls every 20s instead of 60s. Firmware **0.1.86**.

## [4.0.245] - 2026-11-09

### Changed
- **PaperMono ACCESS:** each door/window tile shows a compact last-change time (e.g. `14:32` or `2 Nov`) in the corner — no “Last change” label. Firmware **0.1.85**.

## [4.0.244] - 2026-11-09

### Fixed
- **PaperMono Vestaboard night/quiet:** lock screen and Note page show what is actually on the board during night or quiet hours (not the live Powerwall/Yarbo view). Note labels **NIGHT MODE** / **QUIET MODE**.
- **PaperMono mottling:** enforce a minimum gap between e-paper refreshes and stop DEVICE from redrawing every few seconds unless the Wi-Fi status line changed. Firmware **0.1.84**.

## [4.0.243] - 2026-11-09

### Fixed
- **PaperMono snappier navigation:** page switches paint first and defer plans/maps HTTP, and background status polls wait while you are tapping — so visible buttons respond immediately. Firmware **0.1.83**.

## [4.0.242] - 2026-11-09

### Changed
- **PaperMono / Paper Colour firmware auto-build:** missing or stale binaries compile in the background when the panel starts (and when E-paper Settings loads). You no longer need to click **Build firmware** after a panel update before USB flash or Wi-Fi Update — that button still forces a rebuild.

## [4.0.241] - 2026-11-09

### Changed
- **Vestaboard Smart Display:** also follows Yarbo / Lymow while **docking** or heading out (not only while mowing). Idle on the pad still restores ALL / Rotate / your previous page.

## [4.0.240] - 2026-11-09

### Fixed
- **PaperMono Lymow zones:** zones no longer arrive pre-selected. **START** stays inactive (and ignores taps) until at least one zone is chosen; **RESUME** is unchanged. Firmware **0.1.82**.

## [4.0.239] - 2026-11-09

### Fixed
- **PaperMono travel Wi-Fi:** DEVICE shows live join status (`joining…` / `On …` / `AP not found (need 2.4 GHz)` / password failed), a **JOIN** button to force the travel SSID, and prefers travel after home is missing once — so a tablet away from **Home** is not stuck waiting on the USB SSID. Firmware **0.1.81**.

## [4.0.238] - 2026-11-09

### Fixed
- **PaperMono USB setup kit:** ignores macOS Bluetooth serial ports (e.g. `cu.JBLFlip5`) and auto-picks `cu.usbmodem…` when that is the only real tablet port. Kits downloaded while the browser is on HTTPS `:8443` now store HTTP `:8080` for the tablet (self-signed browser HTTPS does not work on the ESP32).

## [4.0.237] - 2026-11-09

### Fixed
- **PaperMono / Paper Colour remote online (no R):** travel Wi-Fi no longer tries the home LAN IP when the Funnel URL is missing from NVS (that hang blocked Funnel and hid the **R**). Compact no longer sends an empty `remote_url` that wiped a stored Funnel origin. The **R** badge stays after a successful Funnel poll instead of clearing on the next failed attempt. Firmware **0.1.80** / **0.2.27-colour**.

## [4.0.236] - 2026-11-09

### Changed
- **Vestaboard Night hours — open alert:** when a door/window opens, the Note uses all three rows with red tiles — a short header plus truncated contact name(s) (`+N MORE` when three or more). Secure state is unchanged (custom top two + **HOUSE SECURE**). Settings adds **Simulate open** to preview the alert without writing the Note.

## [4.0.235] - 2026-11-09

### Changed
- **Vestaboard Night hours status copy:** bottom row is **HOUSE SECURE** with green pads (was BUILDING SECURE, which filled the row). Open phrases stay short (**DOOR OPEN** / **WIN OPEN** / **DOORS OPEN**) so red pads always fit.

## [4.0.234] - 2026-11-09

### Fixed
- **Vestaboard Night hours — live open/close:** each night-hours tick re-reads UniFi Access door position and Protect contacts, and rewrites the Note as soon as a door or window opens or closes (not only at the start of the window).

## [4.0.233] - 2026-11-09

### Added
- **Vestaboard Night hours:** overnight mode (mutually exclusive with Quiet hours) with a custom top two lines and a bottom status from UniFi doors/windows — **HOUSE SECURE** when closed, or **DOOR OPEN** / **WIN OPEN** / **DOORS OPEN** with red flaps when open. Only shown when UniFi is on and contacts exist; disclaimer that it cannot guarantee building security.

## [4.0.232] - 2026-11-09

### Fixed
- **PaperMono ACCESS — DPS fill:** ACCESS (and HOUSE door) tiles fill from the door-position / contact sensor — open when the DPS says open, empty when closed — not from unlock state. Covers unlocked+closed doors and uncovered Access position sensors that only have `dps` / `dps_label`.

## [4.0.231] - 2026-11-09

### Fixed
- **Automations — door position sensors:** When rules trigger on Access door / door-position open or close, they keep using the live DPS `open` state (including remotes and push buttons). Unlock `last_activity` and Doors-tile Last change stamps are not used. Access DPS sensor rows now expose `has_open` so opens/closes stay available in the Automations picker.

## [4.0.230] - 2026-11-09

### Fixed
- **Doors tile — Access DPS Last change:** Open/Closed and Last change for Access doors (Gates, Garage, Workshop, Utility, …) follow the door-position sensor on the controller, not unlock `last_activity`. Remotes and push buttons that bypass UniFi still update the time when the DPS flips. Stale unlock-based stamps are cleared once.

## [4.0.229] - 2026-11-09

### Changed
- **Doors tile — Last change:** the muted caption under each door/window is now `Last change …` (not `Opened` / `Closed`). Protect contact sensors use UniFi’s `openStatusChangedAt` so times show even when the panel missed the flip between polls; Access doors still remember flips when the controller has no stamp.

## [4.0.228] - 2026-11-08

### Fixed
- **Lymow Dock after Cancel:** Dock picks the MQTT code from work status — idle / after Cancel uses `DOCK` (2) because `RECHARGE_DOCK` (33) no-ops with no active task; mid-mow still uses 33 to keep progress.

## [4.0.227] - 2026-11-08

### Changed
- **Lymow Cancel stays put:** Cancel now uses ha-lymow `FORCE_REINIT` (28) — clears the mowing task without returning to dock. Use **Dock** when you want it home (keeps progress).

## [4.0.226] - 2026-11-08

### Added
- **Lymow active zone display:** after Start, State shows the zone name(s) being mowed (for example `MOWING · South Lawn`), the zone chips stay highlighted, and PaperMono (**0.1.79**) shows the same label. Cleared on Cancel or when the robot goes idle.

## [4.0.225] - 2026-11-08

### Added
- **Lymow Cancel:** docks and clears the current mowing task (`userCtrl` 2; Dock alone still keeps progress). On the web Lymow card, Automations Then, and PaperMono (**0.1.78**). PaperMono also pages zones six at a time with PREV/NEXT when there are many map zones.

## [4.0.224] - 2026-11-08

### Added
- **PaperMono Lymow controls (0.1.77):** Lymow page shows map zone chips (names from the Lymow account), Refresh, and Start selected zones / Pause / Resume / Dock via the same unofficial MQTT commands as the web panel.

## [4.0.223] - 2026-11-08

### Added
- **Lymow zone picker:** loads go-zone names from the Lymow map (`QUERY_MAP`) and Start mows only the selected zones (ha-lymow `encode_start_zones`). Bare “mow all” Start is no longer offered. Automations Then Start stores the chosen zone hash IDs.

## [4.0.222] - 2026-11-08

### Added
- **Lymow Start / Pause / Resume / Dock:** unofficial cloud MQTT controls on the Lymow card (same `userCtrl` codes as ha-lymow; Dock keeps mow progress). Also available as Automations Then actions. Login/config files are unchanged; tag `lymow-readonly-baseline` keeps the prior status-only build recoverable.

## [4.0.221] - 2026-11-07

### Fixed
- **Load map backups over cloud MQTT:** that button no longer tries LAN `:1883` first (which failed after Yarbo closed local MQTT and showed a connection error). Backups list/fetch via the same Yarbo cloud account as controls.

### Added
- **Hue / Matter plug auto-off:** in Home ⚙️ manage mode, each Matter plug (including Philips Hue plugs) can optionally turn Off after a timer whenever it is turned On (Home, scenes, or automations). Manual Off cancels it.

## [4.0.220] - 2026-11-07

### Changed
- **Map / Plans cloud-only UI:** removed the Auto / Local MQTT / Cloud data-source dropdowns from Location Map and Work Plans. Yarbo closed local MQTT, so those loads always use cloud now (same account as Settings → Yarbo).

## [4.0.219] - 2026-11-07

### Added
- **UniFi relay auto-off:** on Settings → UniFi, each Protect relay (USL-Relay / plug) can optionally turn Off after a timer. When enabled, that timer starts every time the relay is turned On (Home, UniFi, scenes, or automations). Manual Off cancels it.

## [4.0.218] - 2026-11-07

### Changed
- **Yarbo works on cloud MQTT only (required update):** Yarbo firmware closed LAN port **1883**, so local robot MQTT no longer works. This update moves Start / Dock / Stop / lights / drive / status onto your **Yarbo app account** over cloud MQTT (official SDK). Set serial + email/password under **Settings → Yarbo**. Without this update the panel cannot control the robot on current firmware.

## [4.0.217] - 2026-11-07

### Added
- **Doors tile — last opened/closed:** each row shows very small muted text under the name (e.g. `Opened 14:32` / `Closed 2 Nov 18:04`) after the panel sees an Open↔Closed change. UniFi does not report this, so the Pi remembers the last flip.

## [4.0.216] - 2026-11-07

### Added
- **Automations After Then — Off at sunset / sunrise:** turn Then lights or scenes off at the next sunset or sunrise without a second automation. Needs the same location as other sun rules.

## [4.0.215] - 2026-11-07

### Fixed
- **Collapsed rooms show a green name-dot** when a plug or relay inside is on, without painting the whole room tile green (lights still do). Motion 👤 and open door/window 🚪/🪟 icons beside the room name still update live.

## [4.0.214] - 2026-11-05

### Changed
- **Work Plans Manage removed:** create and delete plans in the Yarbo app. The panel still lists and starts plans.

## [4.0.213] - 2026-11-05

### Added
- **Work Plans stay in the browser:** after Load (or the first automatic fetch), the list is restored on revisit from `localStorage`. A quiet refresh runs about once a day when the cache is older than 24 hours; **Load plans** still refreshes immediately.

## [4.0.212] - 2026-11-05

### Changed
- **Location Map is read-only:** removed Edit map / Save to robot. The panel never publishes map writes (`save_clean_area`, `save_pathway`, `upload_cloud_map_backup`, `map_recovery`). Load and Export GeoJSON still work; edit zones in the Yarbo app.

## [4.0.211] - 2026-11-04

### Fixed
- **Settings checkboxes:** Enable / Smart Display (and other `settings-field` checkboxes) sit on one row with the label instead of stacking the control above the text.

## [4.0.210] - 2026-11-04

### Added
- **Vestaboard Smart Display setting:** Settings → Vestaboard explains and can turn off the mowing/error auto-switch. Off modules are skipped (no dual swap without both robots; idle default follows whatever is enabled). On by default.

## [4.0.209] - 2026-11-04

### Added
- **Vestaboard follows the mower:** while Yarbo or Lymow is mowing (or in error), the Note switches to that robot — All and Rotate yield. Both mowing swaps every 5 minutes; an error sticks until cleared, then the swap resumes. Idle default is **Powerwall** (when that module is on). **Rotate** stops after 24 hours and returns to Powerwall.

## [4.0.208] - 2026-11-04

### Fixed
- **PaperMono stuck on Updating… / blank HOUSE and Vestaboard:** Wi-Fi update runs even on the lock screen (0.1.75 deferred it and left compact stripped to `ota_pending`). Paired devices get a **Cancel** button to clear a stuck queue so status returns on the next poll. Firmware **0.1.76**.

## [4.0.207] - 2026-11-04

### Fixed
- **PaperMono lock screen freezes (clock stuck, Unlock dead):** never start a second e-paper refresh while BUSY (overlapping waveforms killed touch until power cycle); replace unbounded `waitDisplay()`; while locked poll less often with a short HTTP budget, skip logo/OTA downloads, and keep the clock on NTP; soft-reboot if BUSY sticks for 45s. Firmware **0.1.75**.

## [4.0.206] - 2026-11-03

### Added
- **Automations Only if — no motion for X:** device conditions can require **no motion** **now** or **for** N minutes/hours (true when the sensor is clear and last `motion_at` is at least that old).

## [4.0.205] - 2026-11-03

### Fixed
- **PaperMono Plans has no way back:** the work-plans page now has **BACK** (top, and bottom-right when MORE is not shown) to return to Yarbo Home status. Firmware **0.1.74**.

## [4.0.204] - 2026-11-03

### Added
- **Automations Only if — motion within last X:** device conditions can require motion **now** or **within last** N minutes/hours (uses the sensor’s last `motion_at`, so a brief PIR flash still counts).

## [4.0.203] - 2026-11-03

### Fixed
- **PaperMono Vestaboard HTTP 502 / empty board:** compact status no longer waits on a fresh MQTT `get_status` or a Powerwall refresh, and Matter live state is fetched once per request (HOUSE + vacuums + ACCESS + HEAT). On home Wi-Fi the tablet uses the full HTTP budget instead of failing over to Funnel after 2s mid-request. Firmware **0.1.73**.
- **Yarbo Idle while mowing:** `on_going_to_start_point` counts as a running plan, and a leftover `charging_status` no longer forces Idle / CHARGING over an active job (Vestaboard shows MOWING again).
- **Yarbo missing Dock / start plans:** tapping Yarbo opens **HOME** (Stop / Dock / Pause / **PLANS**) instead of read-only Status. **PLANS** opens the work-plan list with **START**. A/B cycles Home → Status → Health → Plans.

## [4.0.202] - 2026-11-03

### Fixed
- **Replacement Yarbo / MQTT not connected:** the MQTT agent only read Broker IP and serial at process start, so after you entered a new robot’s details, Controller On still talked to the old broker. Settings Save now restarts the agent when IP or serial change, and Controller / Dock / lights retry once with a reconnect if MQTT is down.

## [4.0.201] - 2026-11-03

### Fixed
- **AirPlay briefly plays then turns off:** a long-lived FIFO reader stays open with the receiver so `play_ends` / fan-out restarts cannot SIGPIPE `shairport-sync`. Client-inactive no longer stops the bridge immediately — `status()` waits 15s of real client-gone, and the TCP watcher debounces three polls before inactive.

## [4.0.200] - 2026-11-03

### Fixed
- **Unticking a speaker paused the others:** live `radio_targets` compared prefixed `homepod:…` ids with bare MAC ids, so every toggle looked like stop-all/start-all. Keepers now stay up; only the speakers you turn off (or on) change. Protect add/remove is surgical too.

## [4.0.199] - 2026-11-03

### Fixed
- **Toggle speakers while Playing:** ticking/unticking speakers in Radio Player applies live (`radio_targets`) — HomePod-only radio adds/removes streams without a full Stop/Play; Protect/AirPlay rebuilds the bridge. Picks are saved so other open browsers stay in sync.
- **Radio Player multi-browser sync:** status polls push station, volume, speaker ticks, Playing/Idle, and AirPlay status to every open tab (not only the one that pressed Play).
- **AirPlay dropouts:** brief `play_ends` / flaky client detection no longer tears the bridge down for 8 seconds, so gaps between tracks do not kill HomePod/Protect output.

## [4.0.198] - 2026-11-03

### Fixed
- AirPlay → HomePod **garbled audio** and **only one speaker**: MP3-over-FIFO (and earlier HTTP/UDP remux) either fractured frames or blocked the whole fanout when a HomePod reader was missing. Fanout now keeps **stereo 44100 PCM** for HomePods (Protect still gets mono 22050), sends each pod **PCM over loopback UDP** (no FIFO backpressure), and the agent encodes clean MP3 into RAOP.

## [4.0.197] - 2026-11-03

### Fixed
- AirPlay → HomePod **Connection refused** / silent bridge: fanout no longer uses ffmpeg HTTP `-listen` (it never bound while blocked on the audio FIFO). It now sends loopback **MPEG-TS/AAC over UDP**, holds the AirPlay FIFO open so ffmpeg can start, and the HomePod agent reads that UDP stream into RAOP.

## [4.0.196] - 2026-11-03

### Fixed
- **Pi too slow to update:** `scripts/panel_recover_speed.sh` trims fat AirPlay/HomePod logs, stops stale AirPlay/ffmpeg helpers, and clears stuck Playing — without touching lights, Home devices, or settings. Runs automatically on panel start and at the beginning of Updates. If the UI cannot update, SSH: `cd /home/admin/yarbo && bash scripts/panel_recover_speed.sh --update`.

## [4.0.195] - 2026-11-03

### Fixed
- AirPlay ensure **`/usr/bin/php: Argument list too long`**: stop stuffing `panel-airplay.log` into `php -r` argv; pass the log path and trim oversized logs (this was also stalling the Pi). HomePod-only **Announcement** no longer stays Playing forever when `ends_at` was missing.

## [4.0.194] - 2026-11-03

### Fixed
- HomePod **radio and AirPlay bridge** audio: feed stations / bridge MP3 through an ffmpeg **stdout pipe** into pyatv `stream_file` (same path announcements already used successfully). HTTP `-listen` URLs stayed silent. AirPlay status now notes when **nqptp** is missing (Control Center needs AirPlay 2; Music app AirPlay still works).

## [4.0.193] - 2026-11-03

### Fixed
- HomePod radio **401 UNAUTHORIZED** on ice streams (e.g. Classic FM): remux every remote station through local ffmpeg (browser User-Agent) to a loopback MP3 before RAOP, instead of letting the HomePod fetch the CDN URL itself.

## [4.0.192] - 2026-11-03

### Fixed
- HomePod **`SRPClientSession.__init__() takes 2 positional arguments but 3 were given`**: pin `srptools` to 1.x (`<2`). `srptools` 2.0 made the private key keyword-only and breaks pyatv HAP auth; Updates / Scan re-pin it automatically.

## [4.0.191] - 2026-11-03

### Fixed
- HomePod connect no longer fails with **Failed to set up remote control channel**: the agent disables Companion/MRP and the AirPlay MRP tunnel, and falls back to RAOP-only when needed (streaming does not use remote control).

## [4.0.190] - 2026-11-03

### Fixed
- **AirPlay not appearing on iPhones:** Start AirPlay now starts **avahi-daemon**, masks the packaged `shairport-sync` ALSA service (it was stealing the LAN name), and publishes with `mdns_backend = "avahi"`. Status warns if Avahi is still off.
- **HomePods paired but silent:** require `pyatv` ≥ 0.15.1; convert announcement WebM/Ogg to WAV before RAOP; remux HLS/AAC radio to a local MP3 for HomePods; surface real stream errors instead of a fake Playing state; set volume before and after play starts.

## [4.0.189] - 2026-11-03

### Fixed
- Saving the AirPlay bridge name restarts `shairport-sync` when it is already running so iPhones show the new label (e.g. **28LPC**) instead of a stale name.

## [4.0.188] - 2026-11-03

### Fixed
- HomePod Pair with **Anyone on the Same Network**: no spoken PIN is normal — Pair adds the speaker without a code. Settings also offers **No PIN — add anyway** when a PIN form appears but the pod stays silent.

## [4.0.187] - 2026-11-02

### Changed
- HomePod pairing copy: HomePods **speak** the PIN (no screen); Settings placeholder and docs match that.

## [4.0.186] - 2026-11-02

### Fixed
- HomePod **Scan** installs `pyatv` into the panel `.venv` automatically when it is missing (same as Updates) — no SSH. Updates use a shared ensure helper and restart the HomePod agent so a stale process does not keep “No module named pyatv”.

## [4.0.185] - 2026-11-02

### Added
- **HomePod speakers** as Radio / Announcement / AirPlay-bridge outputs: Settings → UniFi scans and pairs HomePods (`pyatv` RAOP), then they appear in the Radio Player checklist beside Protect readers. Announce and stations stream to ticked HomePods; the AirPlay bridge fans panel audio to them as well. Pairing credentials stay in `data/homepod/`. Opt-in only (nothing streams until you pair and tick). Soft rollback: Remove in Settings, or `YARBO_HOMEPOD=0` + restart; full revert: install **4.0.184**.

## [4.0.184] - 2026-11-02

### Fixed
- HTTPS **:8443** is watched while the panel runs and restarts automatically if the TLS proxy dies (HTTP :8080 can stay up). Settings also auto-starts HTTPS when it finds the port down.

## [4.0.183] - 2026-11-02

### Fixed
- AirPlay no longer stays on **Playing** with no device connected (classic fallback no longer starts talkback on Start; play-begins + TCP watcher gate the bridge; update clears a stuck Playing state).

## [4.0.182] - 2026-11-02

### Changed
- **Start AirPlay** only advertises the panel (Available / waiting). Play indicators and the 🔊 badge appear when a device is actually streaming; the status prefers the connected device name from AirPlay metadata.
- AirPlay status text no longer overlaps the Start button.

### Fixed
- Playing was shown as soon as AirPlay was started, even with no client connected.

## [4.0.181] - 2026-11-02

### Fixed
- **Install & start AirPlay** stays clickable when packages are missing (was disabled, so install could not retry). Update/Start now fall back to the panel’s passwordless `apt-get` rules when an older `yarbo-matter-setup` ignores `airplay-deps`.

## [4.0.180] - 2026-11-02

### Changed
- Panel **Updates** (and Start AirPlay) install **shairport-sync** and **avahi-daemon** automatically on the Pi — no SSH `apt install` required.

## [4.0.179] - 2026-11-02

### Added
- **AirPlay bridge** for Protect speakers: Start AirPlay in the Radio Player advertises the Pi on the LAN (`shairport-sync` → FIFO) and ffmpeg fans audio out to the ticked talkback speakers. Configure the name in Settings → UniFi. Needs `shairport-sync` / `avahi-daemon` on the Pi (`nqptp` for AirPlay 2). Announcement can interrupt AirPlay and resume it afterward.

## [4.0.178] - 2026-11-02

### Changed
- If radio is playing when you send an **Announcement**, the station is paused for the clip and **automatically resumes** when the announcement ends. **Stop** during the announcement cancels that resume.

## [4.0.177] - 2026-11-02

### Fixed
- Radio **🔊** / **📣** badge on *other* phones/tablets updates for every Play/Stop, not only the first. Status no longer keeps a stale local Idle over the live radio state, and the Radio watch keeps running while Idle so a Play from another device is noticed.

## [4.0.176] - 2026-11-02

### Fixed
- Radio header **🔊** / **📣** badge comes back on the next Play after Stop (or after an announcement ends). A late Idle `radio_status` poll no longer clears the new playing state.

## [4.0.175] - 2026-11-02

### Changed
- Radio Player section renamed **Announce** → **Announcement**.
- Header Radio badge uses **🔊** while a station is playing and **📣** during an announcement (replaces the green dot).

### Fixed
- After an **Announcement** finishes, status returns to **Idle** and the playing badge clears (server `ends_at` + light `radio_status` poll).

## [4.0.174] - 2026-11-02

### Changed
- Radio Player **Announcement** button order is now Hold to record → Listen → Choose file → Send.

## [4.0.173] - 2026-11-02

### Changed
- Radio Player modal no longer shows the “Play a station to Protect…” intro blurb.

## [4.0.172] - 2026-11-01

### Changed
- Radio Player **Announce** sits above Radio, uses **hold to record** (no Stop), and shows a live mic **level meter** while you speak.

## [4.0.171] - 2026-11-01

### Added
- Settings → Panel updates → **Start HTTPS** starts the :8443 TLS proxy from the UI (shows status + log). Use this when `https://<ip>:8443` will not connect after a restart. Also tries to open UFW for TCP 8443.

## [4.0.170] - 2026-11-01

### Fixed
- **Restart panel** no longer says an update is already running when a previous update left a stale “restarting” status (common after the service restarts mid-update).

## [4.0.169] - 2026-11-01

### Added
- Settings → Panel updates → **Restart panel** restarts the Pi `yarbo-panel` service (HTTPS :8443, agents) without SSH. It does not reboot the whole Pi.

## [4.0.168] - 2026-11-01

### Fixed
- HTTPS **:8443** now starts only after HTTP **:8080** is up, and uses a real HTTP reverse proxy (not a raw TLS tunnel) so the panel page loads in the browser. Restart the panel service after updating.

## [4.0.167] - 2026-11-01

### Added
- Panel **HTTPS** on port **8443** (self-signed cert via `scripts/panel_https_proxy.py`). Open `https://<panel-ip>:8443` for a secure browser context (mic / Announce Record). Accept the certificate warning once. HTTP **:8080** stays for Paper tablets. Disable with `YARBO_PANEL_HTTPS=0`.
- Announce **Choose file** (and Record fallback on plain HTTP) so you can still send a clip without live mic access.

## [4.0.166] - 2026-11-01

### Added
- Radio Player **Announce**: record a short message in the browser, listen back, then **Send** it to the speakers ticked in the modal (same volume / talkback path as radio). Max about 30 seconds.

## [4.0.165] - 2026-11-01

### Fixed
- Radio Player status line (**Idle** / playing text) no longer sits under the Play and Stop buttons.

## [4.0.164] - 2026-11-01

### Changed
- UniFi **Speakers** is now **Radio Player**: a header **Radio** button on every screen (when the UniFi module is on and Radio Player is enabled in Settings → UniFi) opens a modal for station, speakers, volume, Play/Stop. The inline Speakers block is removed from the UniFi page. Station editing stays in Settings.


## [4.0.163] - 2026-10-31

### Fixed
- UniFi **Speakers** volume no longer returns **HTTP 401**: the API key cannot authenticate the private Protect volume API. Loudness is applied in the ffmpeg stream (slider works immediately); Protect hardware volume is attempted only with a local UniFi OS admin session.

## [4.0.162] - 2026-10-31

### Fixed
- UniFi **Speakers** play no longer floods **Protect rejected that command** (public Integration API cannot set speaker volume). Volume uses the private Protect API (`speakerSettings.speakerVolume`) with the local UniFi OS admin when available, and volume failures no longer block talkback.
- Speakers ffmpeg talkback stays up more reliably: ADTS over plain UDP (dropped the bad MPEG-TS `pkt_size`), HTTP reconnect for Icecast/HLS, and a short post-start check so a dead encoder is reported instead of false **Playing**.

## [4.0.161] - 2026-10-31

### Fixed
- UniFi **Speakers** ticks no longer snap back on after a few seconds: hub status was re-entering the UniFi module and rebuilding the list as all-checked while Idle. Selection is kept in the UI (and remembered) across polls.

## [4.0.160] - 2026-10-31

### Fixed
- UniFi **Speakers** panel uses theme text/background colours so station labels and speaker names are readable in dark mode.

## [4.0.159] - 2026-10-31

### Fixed
- UniFi page no longer returns an empty **500** when Speakers/radio hits a PHP error (for example missing `mbstring`). Speakers failures stay isolated; the rest of UniFi still loads.

## [4.0.158] - 2026-10-31

### Added
- UniFi **Speakers / radio** on the UniFi page: pick a station, tick Protect speakers (including G3 Reader Pro), set volume, Play/Stop. Uses Protect talkback (same idea as Home Assistant), not AirPlay. Ships with UK national presets (Classic FM, Capital, Heart, BBC HLS, talkSPORT, …); edit or restore defaults in Settings → UniFi. Untick **Show Speakers / radio** to hide it and stop playback without rolling back the panel. Needs ffmpeg and UDP **7004** to each device.

## [4.0.157] - 2026-10-22

### Fixed
- Lymow Vestaboard Note shows **CHARGING** / **ON DOCK** when the mower is already on the pad (including a mid-mow top-up). Leftover docking status no longer keeps **DOCKING** / **HEADING HOME**.

## [4.0.156] - 2026-10-22

### Fixed
- **Time of day** no longer turns lights back on when it nudges colour temperature. Off lights keep the tick and stay off; they follow again when you turn them on. Needs Matter agent **57** (panel restarts it).

## [4.0.155] - 2026-10-21

### Fixed
- PaperMono **HEAT** rows use the Home **room** name when the heater is still called Heater (or a Mill stock product name). A custom Home name still wins. No firmware flash — next compact poll.

## [4.0.154] - 2026-10-21

### Added
- PaperMono **HEAT** page lists Home heaters on one screen. Each row shows now/set °C; tap the name for Heat/Off, −/+ steps the setpoint by 1°. Hidden when Home is off or there are no heaters. Firmware **0.1.72**.

## [4.0.153] - 2026-10-21

### Changed
- PaperMono **ACCESS** shrinks the tile grid (and switches to three columns when needed) so every door and window stays on one screen, up to 36 items. Controllable doors use a solid thick border instead of a double line. Firmware **0.1.71**.

## [4.0.152] - 2026-10-21

### Fixed
- PaperMono **ACCESS** no longer lists devices you hid on Home (UniFi Hide / Show on Home). Bound UA Hub tiles are skipped when that Access door is already on the page, same as the Doors tile.

## [4.0.151] - 2026-10-21

### Added
- PaperMono **ACCESS** page lists lockable UniFi Access doors and open/close sensors on one screen. Controllable doors have a lock mark and a double border; tap unlocks. Sensors show a door or window glyph and are not tappable. Open fills the tile. Firmware **0.1.70**.
- Each open/close sensor can be marked **Door** or **Window** on Home ⚙️. That chooses 🚪 or 🪟 on the Home page (room heading when open, and the device row) and on ACCESS. Names that include “window” start as Window until you change them. Lockable Access doors stay doors.

## [4.0.150] - 2026-10-21

### Added
- The Home **Doors** tile can also list door sensors (Open/Closed, no unlock): Access position sensors and Protect contacts. Tick **Also show door sensors** on Home ⚙️ or Settings → UniFi. Sensors for a door that already has Unlock/Lock are not duplicated.

## [4.0.149] - 2026-10-21

### Added
- Home can show a compact **Doors** tile under Vestaboard with every UniFi Access door that has Unlock/Lock, plus live Open/Closed. It does not need a Show on Home tick. Turn it off from Home ⚙️ or Settings → UniFi.

## [4.0.148] - 2026-10-21

### Added
- Hover a light on Home to see what last turned it on or off: Home, a room or group, a scene, an automation, or something else (Apple Home or a wall switch).

## [4.0.147] - 2026-10-21

### Changed
- Open sensors and doors no longer paint the whole Home tile green (that looked like a light on). Collapsed rooms stay green only when a light is on. The room name shows 👤 while a sensor sees motion and 🚪 when a door or contact is open.

## [4.0.146] - 2026-10-21

### Added
- Group and room headings can tick **Time of day** so every colour light in that group follows morning-cool to evening-warm. Plugs and on/off-only lights in a mixed group are skipped.
- Brightness sliders show the percent next to the handle (for example **40%**).

## [4.0.145] - 2026-10-21

### Fixed
- A group of dimmable lights (such as **TV** with Hue Play bars) now shows a brightness slider next to On/Off.
- **Time of day** is on colour lights as well as white ones: on the light tile, in a scene, and in a Then. Once ticked, the white keeps following morning-cool to evening-warm while that light stays on. Turning the light off no longer forgets it.
- UniFi **relay outputs** show on Home without a separate Show on Home tick, so they can be put in a room. Relay inputs still need the tick.

## [4.0.144] - 2026-10-21

### Fixed
- Room and group **On** / **Off** only switch lights. Camera groups, sensors, vacuums, heaters, and relays no longer show those buttons, and a mixed room no longer starts the vacuum or heater.

## [4.0.143] - 2026-10-21

### Fixed
- Hue lights such as **Landing** that toasted **That light is still being read from the Hue Bridge** after Look for devices now use the lighting endpoint behind the Bridged Node name. Extra same-name rows from the parent endpoint are dropped, and rooms stay on the working id. Tap **Look for devices** once after the update (wait for it to finish). Do not pair the Hue Bridge again.

## [4.0.142] - 2026-10-21

### Fixed
- Putting UniFi floodlights, relays, and cameras into Home groups (or rooms) no longer toasts **Home was busy**. Camera stills pause while ⚙️ is open so the save is not stuck behind Protect snapshots.

## [4.0.141] - 2026-10-21

### Fixed
- Hue **dimmer** and **tap dial** switches are switches again, not lights with brightness and colour. Real Hue bulbs that only had On/Off are interviewed for brightness and colour. Tap **Look for devices** after the update.

## [4.0.140] - 2026-10-21

### Fixed
- Hue lights that **Look for devices** had listed as name-only rows now wait for On/Off, brightness, and colour. Those rows no longer show a dead On button or toast **This device does not support that control**. Tap **Look for devices** again (wait for it to finish) so the missing bulb and the Landing lights get their real controls. Do not pair the Hue Bridge again.

## [4.0.139] - 2026-10-21

### Fixed
- **Look for devices** waits after interviewing the Hue Bridge and keeps lights a partial scan had dropped, so bulbs that already show in Apple Home appear on Home. Check **Hidden**, then tap Look for devices (wait for it to finish; try once more if needed). Do not pair the Hue Bridge again.

## [4.0.138] - 2026-10-21

### Fixed
- Philips Hue lights that are already in Apple Home show on Home again. A fabric-id allowlist was hiding bulbs **Look for devices** had found, and sleepy Hue lamps with the same name as another lamp were dropped as leftovers. Dummy BSB003 endpoints and an old Matter node named like **Spot 5** are still hidden.

## [4.0.137] - 2026-10-21

### Fixed
- Home no longer shows an extra **Spot 5** (or other named light) that is **not available** when the live Hue light with that name already works. Those rows were leftover Matter nodes from an older pairing, not a second bulb. Remaining unavailable lights say **Unavailable** instead of On/Off.

## [4.0.136] - 2026-10-21

### Fixed
- Home ⚙️ vacuum room and group dropdowns sit on their own rows at a usable width, instead of shrinking to a sliver next to Start and the clean-area chips.
- Home does not retry a dashboard GET while ⚙️ is open, so putting lights in rooms no longer toasts **Home was busy**. Leftover Hue endpoints and remembered ids that are not on the fabric are dropped from the saved list, so dead extra rows stop timing out On/Off.

## [4.0.135] - 2026-10-21

### Fixed
- Home no longer full-refreshes every few seconds while ⚙️ is open, so putting lights back into rooms does not abort fetches or lock out On/Off. Room/group changes save without waiting on Matter. Stale remembered device ids and leftover Hue endpoints are not shown as duplicates. Empty scenes no longer re-scan Pi backups on every poll.

## [4.0.134] - 2026-10-20

### Added
- Home ⚙️ **Download backup** / **Restore from file** saves names, rooms, groups, scenes, HOUSE buttons, and automations as a JSON file on this computer. Restore replaces those on the Pi; Matter pairing is not changed.

## [4.0.133] - 2026-10-20

### Fixed
- Home rooms and scenes are restored from `data/home.json.bak` (and dated copies in `data/home-backups/`) when the live file is empty or unreadable. Saving last_devices no longer writes an empty room/scene list over a good file. Panel updates also keep those backups.

## [4.0.132] - 2026-10-19

### Changed
- Paper Colour no longer runs a full Spectra 6 refresh for every clock tick or battery percent on the Vestaboard viewer. Time still draws when the board (or hour / 10% battery / plug) changes. Frames use nearest-palette `epd_fastest` instead of dithered `epd_quality`. A single changed flap still needs a full refresh — the 4″ ED2208 driver has no working regional update. Firmware **0.2.26-colour**.

## [4.0.131] - 2026-10-19

### Changed
- Paper Colour Vestaboard viewer uses the PaperMono battery badge (percent in the cell) and the charging bolt when USB is plugged in. Firmware **0.2.25-colour**.

## [4.0.130] - 2026-10-19

### Added
- Paper Colour Vestaboard viewer shows the tablet battery percent in the bottom-left. Firmware **0.2.24-colour**.

## [4.0.129] - 2026-10-19

### Changed
- Paper Colour Vestaboard viewer uses larger flap letters and shows the time above the board. Firmware **0.2.23-colour**.

## [4.0.128] - 2026-10-19

### Added
- Paper Colour **Vestaboard viewer only** (Settings, only while the Note is on): boot shows just the live board in landscape, using the IMU for left vs right when the tablet has one. Firmware **0.2.22-colour**.

### Changed
- Paper Colour A/B paging skips modules that are turned off, including before the first poll. Full Spectra 6 refreshes no longer run just because the clock ticked.

## [4.0.127] - 2026-10-19

### Added
- Paper Colour side **LEDs** follow the live Vestaboard: **red** when a device on the Note is in error, **blue** when Yarbo rain is on the board. Red always wins. Firmware **0.2.21-colour**.

## [4.0.126] - 2026-10-19

### Fixed
- Home **Hide** of a UniFi **USL-Relay** port (Out 1/2) stayed hidden. Tick any port still lists the other three, so Hide used to untick a row that was never ticked, toast success, then put Cellar Out 2 straight back.

## [4.0.125] - 2026-10-19

### Fixed
- **Time of day** now sends colour temperature (`color_temp` + kelvin) instead of a plain On. The follow-up updates were being turned into On, so Matter never saw a temperature command and the lights did not change.

## [4.0.124] - 2026-10-19

### Added
- Home scenes and automations can set white lights to **Time of day** (Apple Adaptive Lighting-style). Colour temperature stays warm at night and cooler in the day, and keeps changing gradually while the scene is on. A Then chip can do the same until that light is turned off. Changing colour by hand on the tile pauses it for that light.

## [4.0.123] - 2026-10-18

### Changed
- Home scenes can include UniFi **relay outputs** and floodlights as on/off members, like a switch. Relay inputs, cameras, sensors, and doors stay out of the scene editor.

## [4.0.122] - 2026-10-18

### Changed
- Each Protect **USL-Relay** shows as four Home rows: **Out 1**, **Out 2**, **In 1**, and **In 2**. Outputs stay On/Off relays; inputs are open/closed sensors. A leftover single “Patio Lights” tick still lists every port on that device.

## [4.0.121] - 2026-10-18

### Fixed
- Protect **USL-Relay** devices now show as Relays (Show on Home, the UniFi card, and automations). Nested Protect names/`outputsExpand` and output **0** were dropped before, so SuperLink relays never appeared even when floodlights did.

## [4.0.120] - 2026-10-18

### Fixed
- Lymow no longer stays **Error** from a leftover E77 after the app is mowing again. Error is the live robot state (or work status 7 / emergency stop), same as the Lymow app. A perimeter obstacle still shows Error while it is actually stuck, because that live state is 7 even when work status says MOWING.

## [4.0.119] - 2026-10-18

### Fixed
- Lymow **E77** (perimeter obstacle) and other error codes now count as Error even while work status stays MOWING. Home Automations Lymow Error, the Lymow card, PaperMono, and the Vestaboard Note can fire/show ERROR instead of looking like a normal mow.

## [4.0.118] - 2026-10-17

### Changed
- Home Automations Add list: search, **When** / **Then** / **All**, collapsible type groups and rooms, and a shorter scroll, so 100+ devices are not one long chip wall. Only if **Device is…** has a search box too.

## [4.0.117] - 2026-10-17

### Changed
- Home looks for new Hue lights on the paired Bridge about every 15 minutes, and ⚙️ has **Look for devices**. Lights added in the Hue or Apple Home app then show on the list — do not pair the Bridge again.
- Scene editor: search, **In scene** / **All**, collapsible rooms, and compact unticked rows, so 100+ Matter devices are not one long scroll.

### Fixed
- Paper Colour lock/Vestaboard was doing a full Spectra 6 refresh for almost every cell (tens of minutes). Frames now buffer with startWrite and refresh once. Firmware **0.2.20-colour**.

## [4.0.116] - 2026-10-17

### Fixed
- Matter vacuum tiles showed **Error** while heading to the water station to empty or refill during vac+mop. Emptying, washing, and refilling stay a working status; **Error** is only a real fault (stuck, missing pad, …). Vac + mop is its own chip when the robot can mop, including Vacuum+Mop Matter modes that used to look like Vacuum or Mop only.

## [4.0.115] - 2026-10-15

### Fixed
- Home cameras stay a neutral row (not green “on”). A connected camera no longer turns the room name green; lights and other switchable devices still do.

## [4.0.114] - 2026-10-15

### Fixed
- Home manage: camera stills sit under the room dropdown instead of covering it, so you can assign a camera to a room.

## [4.0.113] - 2026-10-15

### Fixed
- The red Yarbo connection timeout banner no longer appears when the Yarbo module is off. Home, Powerwall, Lymow, and UniFi keep working without a broker.

## [4.0.112] - 2026-10-14

### Fixed
- Panel updates copy Powerwall / Lymow / UniFi / Vestaboard logins aside before `git reset` and put them back after, so a file that was once tracked on the Pi is not deleted. The updater runs from a copy so replacing `update.sh` cannot skip that restore. Powerwall settings are written atomically so a restart cannot truncate the file.
- Local Gateway IP and sticker password now save when you enter them. Settings → **Test Powerwall** writes those fields first (it used to test the previously stored login). The Test button stays visible on Local Gateway.

## [4.0.111] - 2026-10-14

### Fixed
- Settings → Save no longer clears Tesla / Gateway fields that were left blank to keep the stored value. That wipe left Powerwall and the Vestaboard Note on stale numbers and **sending…**.

### Changed
- A warning banner lists enabled modules whose login is missing or rejected (Powerwall, Lymow, UniFi, Vestaboard). The same hint sits on each Settings pane. Stale Powerwall readings are no longer printed on the Note as live.

## [4.0.110] - 2026-10-11

### Changed
- Home and UniFi camera stills refresh every few seconds. Click a still to open a live view: Protect RTSPS through ffmpeg when the panel host has it, otherwise a fast snapshot stream.

## [4.0.109] - 2026-10-11

### Changed
- PaperMono ROBOTS list shows the Home **room** in small type under a Matter vacuum’s name when one is assigned. Vacuums with no room, plus Yarbo and Lymow, stay name-only. Firmware **0.1.69**.

## [4.0.108] - 2026-10-11

### Fixed
- PaperMono MENU / BACK / HOUSE / Unlock taps no longer wait inside an e-paper refresh or a Matter HTTP call. Long names (POWERWALL, VESTABOARD, Utility) shrink instead of wrapping one or two leftover letters. Custom menu labels, order, and which tiles are on are stored on the tablet so the holding menu is not NOTE/MAIL/DEVICE until Wi-Fi returns. Compact `ota_pending` no longer wipes the logo or module tiles. Overlapping fast refreshes (mottled panel, dead touch, reboot to unlock) are gated with a BUSY timeout. Firmware **0.1.68**.

## [4.0.107] - 2026-10-11

### Changed
- PaperMono vacuum room chips are taller so two-line names (Living room, Guest bedroom) sit inside the button, and the label shrinks a step if two lines still would clip. Taps invert the chip immediately; the panel ACKs before Matter runs so the next tap is not stuck behind a 60s robot command. Firmware **0.1.67**.

## [4.0.106] - 2026-10-11

### Changed
- Home Automations last-run sits on its own line as relative time (“3 minutes ago”, “2 days ago”).
- PaperMono unlock menu has one **ROBOTS** button for Yarbo, Lymow, and Matter vacuums. Rename it under Settings → E-paper like HOUSE/MAIL. The button is hidden when both robot modules are off and there are no vacuums. Website Yarbo/Lymow modules and homepage buttons are unchanged. Firmware **0.1.66**.

## [4.0.105] - 2026-10-11

### Fixed
- A custom message from the **Vestaboard app** now shows on PaperMono and Paper Colour for the same hold window as the dashboard. The tablets were still drawing the live Powerwall / Yarbo / Lymow layout.

## [4.0.104] - 2026-10-10

### Changed
- Home Automations lists devices by **room** under Lights / Heaters / Sensors (and the rest), and each chip shows the **product** — UniFi Floodlight, USP Sensor, Mill heater, Hue, and so on — so two devices can both be named Light without putting the room in brackets.

## [4.0.103] - 2026-10-10

### Fixed
- Matter vacuum Start briefly showed **Error (0)** then Cleaning. OperationalError 0 is NoError (the robot leaving the dock). The tile keeps **Cleaning** unless there is a real fault (stuck, dust bin, …). SwitchBot K11+ / S10 still do not expose battery over Matter.

## [4.0.102] - 2026-10-10

### Fixed
- Matter vacuum tiles showed **0%** battery when Matter had not reported a percent (`null` was treated as 0). The tile now shows battery only for a real 1–100% reading, unwraps Matter’s half-percent `BatPercentRemaining` values, and keeps looking if one PowerSource endpoint only has charge state.

## [4.0.101] - 2026-10-10

### Fixed
- Matter vacuum tiles stayed on **Charging** while cleaning, and on **Returning** after the robot was back on the dock. Status now follows the live job: **Cleaning** after Start (even if Matter still says Charging), **Returning** on Dock, then **Docked** once it is charging or idle on the dock. The tile also shows battery percent when Matter reports it.

## [4.0.100] - 2026-10-10

### Fixed
- Matter vacuum **Start** now matches Apple Home: **ChangeToMode Cleaning** only. Operational Start, SelectAreas, suction, Mapping, and Idle are not sent on Start. Rooms and Vacuum/Mop apply when those chips are tapped. Charging and Docked both show **Docked**. Mapping is still never sent.

## [4.0.99] - 2026-10-10

### Fixed
- Matter vacuum tiles showed **Charging** after the SwitchBot app said charging complete, and Start toasted **Vacuum cannot start while charging**. Matter OperationalState often stays Charging (0x41) when the battery is full. The panel now reads PowerSource charge/percent, shows **Docked** when charge is complete, skips Operational Start, retries Cleaning, and does not call a full battery “while charging”. Mapping is still never sent.

## [4.0.98] - 2026-10-10

### Fixed
- Matter vacuum **Start** was still sending **Mapping** to leave the dock, so Alejandro started a map job (toast: started mapping instead of cleaning). Dock/GoHome works. Start no longer sends Mapping. From the charger it tries Operational **Start**, then ChangeToMode Cleaning. Idle is not sent.

## [4.0.97] - 2026-10-10

### Fixed
- Matter vacuum **Start** waited after Mapping, so Alejandro ran a map job. Mapping is still the undock, but Cleaning is now sent repeatedly until the robot is actually Cleaning off the charger, instead of waiting then sending once. Idle is still never sent after Mapping.

## [4.0.96] - 2026-10-10

### Fixed
- Matter vacuum **Start** mapped for about five seconds, then docked. Mapping leaves the dock, but Cleaning was sent while still Charging (GenericFailure) and Idle aborted the map, which is docking. Start now waits until Charging/Docked clears, then sends Cleaning, and never sends Idle after Mapping.

## [4.0.95] - 2026-10-10

### Fixed
- Matter vacuum **Start** every second time toasted **Vacuum started** while SwitchBot showed standby then docking. After a real clean, CurrentMode stays Cleaning on the charger; Start sent **Idle** (standby/dock) and treated leftover Cleaning+Charging as started. Start no longer sends Idle on the charger, pulses Mapping if still docked, and only reports started after it leaves Charging/Docked.

## [4.0.94] - 2026-10-10

### Fixed
- Matter vacuum **Start** on SwitchBot **K11+** (Alejandro) still got **GenericFailure** from Charging after 4.0.93 — ChangeToMode Cleaning is refused on the dock. The only Matter command that has left a SwitchBot dock is **Mapping**. Start now pulses Mapping once, then immediately ChangeToMode Cleaning. If it stays Mapping, Idle aborts the remap. Idle Start never sends Mapping (**S10** / Martynas).

## [4.0.93] - 2026-10-10

### Fixed
- Matter vacuum **Start** on SwitchBot **K11+** (Alejandro) from Charging still got **GenericFailure** when Bathroom (or any room subset) was selected — SelectAreas while Charging is refused. Start from the charger now skips SelectAreas and sends timed ChangeToMode Cleaning. Idle Start still selects rooms. Mapping is still never sent (**S10** / Martynas).

## [4.0.92] - 2026-10-10

### Fixed
- Matter vacuum **Start** on SwitchBot **K11+** (Alejandro) still failed while Charging after 4.0.91. Starting from the SwitchBot app turns the tile green, so Matter state is fine — Clean Mode ChangeToMode (suction) and SelectAreas of every room were getting **GenericFailure**. All rooms is ChangeToMode Cleaning only; a room subset still selects those rooms first. Mapping is still never sent (**S10** / Martynas).

## [4.0.91] - 2026-10-10

### Fixed
- Matter vacuum **Start** on SwitchBot **K11+** (Alejandro) while Charging now gets ChangeToMode **GenericFailure (2)** — the Cleaning command is reaching the robot and being refused. Start sets suction (Auto/Vacuum) first, retries Cleaning once, and says it cannot start while charging instead of a raw `(2)`. Mapping is still never sent (**S10** / Martynas).

## [4.0.90] - 2026-10-10

### Fixed
- Matter vacuum **Start** on SwitchBot **K11+** (Alejandro) showed **Returning** with toast `still 0, wanted 1`. Clearing Error sent **Stop** (SeekingCharger) and ChangeToMode aliases without `newMode` encode Idle 0, which undoes Cleaning. Start now sends only Home Assistant’s `{"newMode": n}` / `{"newAreas": ids}`. Stop is not used. Mapping is still never sent (**S10** / Martynas).

## [4.0.89] - 2026-10-10

### Fixed
- Matter vacuum **Start** on SwitchBot **K11+** (Alejandro) sent **Resume** while Charging. That is `CommandInvalidInState` on RVC, so the tile toasted Vacuum started then showed **Error** and the robot never moved. Start no longer Resumes unless the robot is Paused. Error is cleared with Stop then Idle, and is never treated as started. Mapping is still never sent (**S10** / Martynas).

## [4.0.88] - 2026-10-10

### Fixed
- Matter vacuum **Start** on SwitchBot **K11+** (Alejandro) from Charging left CurrentMode Idle (`still 0, wanted 1`). ChangeToMode Cleaning is accepted but does not leave the dock; Start now waits for rooms to apply, then **Resume**, and writes CurrentMode if needed. Mapping is still never sent (**S10** / Martynas Mapping is mode 1).

## [4.0.87] - 2026-10-10

### Fixed
- Matter vacuum **Start** was sending ChangeToMode with a key python-matter-server ignores, so CHIP defaulted **newMode to Idle (0)** — toast `still 0, wanted 1` while Charging. The command now sets `newMode`/`NewMode`/`0` together. All rooms sends every room ID (SwitchBot treats `[]` as no rooms, so Cleaning never starts).

## [4.0.86] - 2026-10-10

### Fixed
- Matter vacuum **Start** from the charger selects rooms then ChangeToMode Cleaning (Home Assistant order). SwitchBot Cleaning is InvalidInMode without SelectAreas, which showed **Vacuum did not change mode** while Charging. Charging + Cleaning is treated as started; Docked + Cleaning is still stuck.

## [4.0.85] - 2026-10-10

### Fixed
- Matter vacuum **Start** sends only the RVC Run Mode with the Cleaning tag (`0x4001`). It no longer falls through to mode 1/2 or the first non-idle mode, which on SwitchBot S10 is **Mapping** and rebuilds the map. Mapping while running is shown as Mapping, not Cleaning.

## [4.0.84] - 2026-10-10

### Fixed
- Matter vacuum **Start** reads RVC OperationalState (attribute 4), not PhaseList (attribute 0). SwitchBot S10 and K11+ stay Docked while Run Mode is already Cleaning; the tile used to turn green from that. Start now drops to Idle first, then ChangeToMode Cleaning by tag (S10 Cleaning is mode 2). Commands go to the live RVC endpoint.

## [4.0.83] - 2026-10-10

### Fixed
- Matter vacuum **Start** is ChangeToMode Cleaning only (the Apple Home whole-house command). SelectAreas and Operational Start were sent first and left SwitchBot K11+ on the dock. Room chips still send SelectAreas before Cleaning. ChangeToMode is retried with `NewMode` if CurrentMode does not actually change (`newMode` can default to Idle).

## [4.0.82] - 2026-10-10

### Fixed
- Matter vacuum **Start** reads the live docked/idle state, selects the chosen rooms by ID, and only reports Cleaning if the robot leaves the dock. SwitchBot K11+ stays docked if Run Mode is already Cleaning, if Vacuum/Mop mode is changed on Start, or if All rooms sends an empty SelectAreas list. The tile no longer turns green from a no-op ChangeToMode.

## [4.0.81] - 2026-10-10

### Fixed
- Matter vacuum **room names** come from `areaInfo.locationInfo.locationName`. Map titles like Upstairs and placeholders like Unnamed are no longer used as room labels.
- **Start** with All rooms sends SelectAreas `[]` (full clean) instead of every room ID, and a failed Vacuum/Mop mode change no longer blocks Cleaning, so the robot actually leaves the dock.

## [4.0.80] - 2026-10-10

### Fixed
- Matter vacuums read **rooms** and **Vacuum / Mop** modes from the robot (Service Area + RVC) instead of only the cached snapshot. Start sends SelectAreas then ChangeToMode Cleaning, so the tile no longer turns green from a no-op Resume while the robot stays docked.

## [4.0.79] - 2026-10-10

### Added
- Matter robot vacuums (K11+ / RVC) show **Vacuum** / **Mop**, named rooms from Apple Home (Service Area), and **Start** / **Pause** / **Dock**. The old On button no longer sends a light On/Off that the robot does not support.

## [4.0.78] - 2026-10-10

### Changed
- Home Automations Then has a single **After Then** control (Stay on, Off when When stops, Off after a timer). Per-light stay-on menus are gone so the same choice is not set twice.

## [4.0.77] - 2026-10-10

### Added
- Home Automations Then **Pulse** on Matter lights: flash a chosen colour 1–10 times, then return the light to off, on, or its previous brightness/colour (including a scene look).

## [4.0.76] - 2026-10-10

### Added
- Home Automations **Yarbo** and **Lymow** chips when that module is on in Settings. When / Only if: **Error** (rising edge) and **OK**. Yarbo Then: **Start plan** (work-plan picker), **Dock**, and **Stop**. Lymow stays status-only — this panel does not send Lymow mow commands.

## [4.0.75] - 2026-10-10

### Changed
- PaperMono and Paper Colour **Update** is disabled below 50% battery unless the tablet is on USB charging. The same check applies to Update all and to the Wi-Fi queue, so a low pack cannot start a flash.

## [4.0.74] - 2026-10-09

### Added
- PaperMono and Paper Colour **POWERWALL** pages show Grid (Import / Export / Idle) and Battery flow (Charge / Discharge / Idle) next to Solar and Draw. Firmware **0.1.65** / **0.2.19-colour**.
- Home Automations Powerwall chips use a capital letter like Time: **Battery**, **Export**, **Solar**, **Load**.

## [4.0.73] - 2026-10-09

### Added
- Home Automations **Turn off after → When no longer true**: after Then runs, those lights, heaters, or scenes turn off once When (and Only if) has been false for the trigger delay. A brief solar dip does not chatter; the same 1–5 minute wait applies both ways. Stay on and Timer are unchanged.

## [4.0.72] - 2026-10-09

### Fixed
- Home **Hide** (and Unhide) updates the list immediately. The device was already hidden on the Pi; the page only showed it after a refresh because manage mode does not poll and a poll would not move a row from Home to Hidden.

## [4.0.71] - 2026-10-09

### Fixed
- Home **Add device** shows **Adding…** while the pairing code is in progress. After a successful add, the device list reloads so a new heater (or other Matter accessory) appears without refreshing the page.

## [4.0.70] - 2026-10-09

### Fixed
- Hue bulbs such as **BSB003 96 / 100** no longer show **UnsupportedCluster**. Home was dumping leftover live endpoints onto the list, then a failed On/Off retried as heater Heat.
- Ungrouped Mill heaters: On writes Heat on the thermostat cluster from `get_node` (usually endpoint 2), not the cached On/Off endpoint. Extra mill thermostat rows are merged in without copying Hue leftovers.

## [4.0.69] - 2026-10-09

### Fixed
- All eight Mill Gen4 heaters should now appear: live thermostat endpoints that the cache still had as `node:1` (or omitted) are merged in. A node with one heater keeps its name and room when the id moves from endpoint 1 to 2.
- The two ungrouped Mill heaters no longer flash **On** and then **Heater is still changing**. The page was writing Heat to the hidden On/Off endpoint, which timed out. On now writes Heat on the live thermostat endpoint, and the tile stays Off until that write succeeds.

## [4.0.68] - 2026-10-09

### Fixed
- Home **⚙️** edit rows keep a visible name box on its own row. Heater On/Off, brightness, and Hide/Remove no longer shrink the name field to nothing (only “He” from **Heater** showed).
- Two Mill panel heaters that Apple Home could control but this page could not: those nodes keep On/Off on a hidden sibling endpoint (usually endpoint 1) while the thermostat is on another. On now turns that sibling On first, then writes Heat and the setpoint (Off writes Off, then sibling Off).

## [4.0.67] - 2026-10-09

### Fixed
- Home heater **On** writes Thermostat **Heat** only (the same Heat mode Apple Home needs). It no longer falls through to **Auto**, which these heaters cannot use because they do not cool. Heat is written first, then the occupied-heating temperature. Off still only sets Off.

## [4.0.66] - 2026-10-09

### Fixed
- Home heater **On** now writes the occupied-heating setpoint and **Heat** together, the same as picking Heat (not Cool/Auto) in Apple Home. Off only sets SystemMode Off. A slow Matter write no longer shows **Matter agent is not running** while the agent is still listening — that was PHP timing out the HTTP read.

## [4.0.65] - 2026-10-09

### Fixed
- Home heater On/Off and temperature from this page now write the Matter thermostat (Heat, then Auto if the heater rejects Heat). Apple Home already updated the tiles; panel taps were sending On/Off or treating a CHIP ConstraintError as success, so Mill heaters never changed. The command includes the heater kind, failed writes are no longer reported as OK, and a slow write is not aborted by resetting the Matter websocket.

## [4.0.64] - 2026-10-09

### Added
- Home Automations can use **Powerwall** battery %, export W, solar W, and house load W as When chips (All-and with a room temperature, for example) or **Only if**. Export is grid export as positive watts. The runner reads the Powerwall cache, not a live Tesla call every second.
- Automations **Trigger delay** 1–5 minutes: When (and Only if) must stay true that long, then Then runs. If it drops, the wait starts over. Cooldown is at least as long as the delay so heaters do not chatter.

### Fixed
- Home heater On/Off and setpoint no longer abort after 25 seconds with **Fetch is aborted**. Those commands wait up to 90 seconds (Matter writes both heat and occupied-heating), setpoint changes debounce while you click the stepper, and a timeout shows a short retry message instead of the raw abort text.

## [4.0.63] - 2026-10-05

### Fixed
- PaperMono reconnects after a dropped AP instead of sitting idle or always retrying home first. Firmware **0.1.64** keeps the radio on, gives the driver a short chance to resume, then rejoins the last network (travel when away, home at home) before trying the other. A periodic look for the home SSID that knocks travel off is followed by an immediate travel rejoin.

## [4.0.62] - 2026-10-05

### Fixed
- PaperMono **DEVICE** shows the USB-flashed **Home** SSID separately from **Travel**. The old **Wi-Fi** line was the network you are on now, so travel looked like it had replaced home. Saving or clearing travel only writes `gssid`/`gpass`. Firmware **0.1.63**.

## [4.0.61] - 2026-10-05

### Fixed
- PaperMono on travel Wi-Fi no longer tries the home LAN IP first. That connect could hang past the HTTP timeout, so Funnel never ran: no **R**, empty Vestaboard, and door Unlock did nothing. Firmware **0.1.62** uses Funnel when the joined SSID is not home. E-paper waits for the panel BUSY flag after `display()` and does not run HOUSE HTTP during a refresh (overlapping waveforms mottled and darkened the screen). Boot uses one full refresh to clear that ghosting.

## [4.0.60] - 2026-10-05

### Changed
- PaperMono page changes use the fast e-paper update, and a tap is handled as soon as you can see the button — it no longer waits for the refresh to finish. Firmware **0.1.61**. A full refresh still runs every 10 updates so the panel stays healthy.

## [4.0.59] - 2026-10-05

### Fixed
- PaperMono **REMOTE WIFI** scan no longer returns empty while the tablet is away and still trying the home SSID. Firmware **0.1.60** stops that join, dwells ~400 ms per 2.4 GHz channel (and scans twice if needed), then lists nearby networks. **TYPE** lets you enter an SSID if the list is still empty. Funnel **Remote access** is still required to reach the panel.

## [4.0.58] - 2026-10-05

### Added
- PaperMono **DEVICE** can save a second **travel Wi-Fi** (scan nearby 2.4 GHz, type the password). That does not change the home SSID from USB flash. The tablet still joins home first; the travel network is used only when home is missing. Firmware **0.1.59**. Settings → E-paper **Remote access** (Funnel) is still required to reach the panel off the LAN.

## [4.0.57] - 2026-10-04

### Fixed
- PaperMono HOUSE now shows assigned UniFi Access **doors** (Garage, Gates, Utility), not only Matter lights and scenes. Firmware **0.1.58** draws a door glyph on those tiles. Invert follows the door position sensor (filled when **Open**, empty when **Closed**), not lock state. Tap still sends Unlock.

## [4.0.56] - 2026-10-03

### Fixed
- Home and Automations only show colour / colour-temperature when the bulb actually supports it. White Hue lights such as **Boiler** no longer get a colour chip (that sent **UnsupportedCluster (0xc3)**). Saved Then colour is ignored for those bulbs, and a colour tap that the bulb rejects still turns the light on.

## [4.0.55] - 2026-10-03

### Fixed
- Home automations Then **Boiler 100%** (and other lights that are not actually dimmable) no longer fail with **UnsupportedCluster (0xc3)**. Brightness falls back to On/Off, the rest of the Then still runs, Off after still turns those lights back off, and the error names the device.

## [4.0.54] - 2026-10-03

### Changed
- Home Automations **Delete** asks for confirmation (with the rule name) so a tap does not remove it immediately.

## [4.0.53] - 2026-10-03

### Added
- Home Automations **Only if** can be **Sunset / sunrise** (night) or the other way around (day), so a motion When can stay on after dark without a clock window.

### Changed
- Sunrise and sunset location no longer uses this browser’s GPS (that needs HTTPS). **Use this panel** looks up the Pi’s public IP, or uses this timezone / last Yarbo GPS, or coordinates you enter.

## [4.0.52] - 2026-10-03

### Added
- Home Automations **Copy** starts a new rule from an existing one so you can change the When or Then without rebuilding it.

### Changed
- The automation name follows When and Then when you edit, the same way it does on first create, unless you type a name yourself.

## [4.0.51] - 2026-10-03

### Fixed
- Home automations that failed with **Node 12 is not (yet) available** now say which light that is. Node 12 is the Matter id of the Hue Bridge (or other Matter device) the light sits on, not a room. If the Bridge was re-paired under a new id, the panel remaps Home and Automations onto the live node and retries. Names that already end in **motion** no longer read **motion motion**.

## [4.0.50] - 2026-10-03

### Fixed
- PaperMono / Paper Colour USB setup no longer loops **No CFG_OK yet** after esptool’s RTS reset. The helper waits for **PAPER_READY** (the tablet listening after e-paper init), reopens USB CDC when the port re-enumerates under the same `/dev/ttyACM*` name, and keeps reading past boot noise instead of giving up on the first pause. The laptop kit can skip a second flash with `python3 flash.py --wifi-only` (setup screen, USB in, do not hold power).

## [4.0.49] - 2026-10-03

### Fixed
- Anonymous install pings work again on 4.0. Adding UniFi left a syntax error in the ping payload, so every 4.0 panel failed to check in and the public installs list stayed on **3.0.70**. Vestaboard, Home, and UniFi flags are inside `modules` again, and the ping counts hardware tablets only (not the desktop MAIL client). Opening the panel (or the next daily ping) reports **4.0.49**.

## [4.0.48] - 2026-10-03

### Fixed
- PaperMono **Update** no longer sits on **Updating…** while the tablet keeps polling on the old firmware. While an update is queued, compact status is a tiny JSON (`ota_pending` + `firmware_latest`) so 0.1.56 can start the download before its 8-second timeout, and the firmware GET serves the binary instead of a 503. Reboot the tablet if it already tried once this boot.

## [4.0.47] - 2026-10-03

### Fixed
- Home automations restart the Matter agent when it has died, then retry the Then (scene or light). The runner used to try once per process, so a later crash showed **Matter agent is not running. Restart the panel after enabling Home.**

## [4.0.46] - 2026-10-03

### Fixed
- Settings → E-paper **Update** no longer sits on **Updating…** then returns to **Update** while the tablet is still on the old firmware. The panel keeps the queue until the tablet reports the new version (or 15 minutes), does not compile during the Wi-Fi download, and tells you to **Build firmware** first if that binary is missing or stale. 0.1.56 only tries an update once per boot — reboot the tablet if the first try failed.

## [4.0.45] - 2026-10-03

### Changed
- Settings → E-paper paired list shows **Online — home network**, **Online — remote**, or **Offline — last seen…**, and last seen as **DD-MMM-YYYY HH:MM:SS** in the companion timezone. Remote is recorded when a poll arrives through the Funnel gate.

## [4.0.44] - 2026-10-03

### Fixed
- Settings → E-paper **Start Funnel** no longer fails with **Command produced no output**. The Pi now runs `tailscale funnel --bg --yes` to `http://127.0.0.1:8089` (with sudo when the panel is allowed), always returns the Tailscale error, and tells you to run `sudo ./scripts/paper_remote.sh funnel-on` on the Pi if the web button still cannot start it.

## [4.0.43] - 2026-10-03

### Fixed
- Settings → E-paper **Remote access** Funnel help matches the current Tailscale admin console. Access controls opens **Policies → General access rules** (not Funnel). Enable Funnel in the left-sidebar **JSON editor** with `nodeAttrs`, or **Definitions → Node attributes**, then DNS **MagicDNS** and **HTTPS Certificates**.

## [4.0.42] - 2026-10-03

### Fixed
- Settings → E-paper **Remote access** no longer reports **Done** after Log in or Start Funnel with no next step. Log in shows (and tries to open) the Tailscale URL, or says the Pi is already logged in. Start Funnel explains that Funnel is **not** in the JSON ACL editor: **Access controls** → visual editor → **Funnel** → **Add Funnel to policy** (or paste `nodeAttrs`), then DNS **MagicDNS** and **HTTPS Certificates**.

## [4.0.41] - 2026-10-03

### Added
- Settings → E-paper **Remote access** lets PaperMono and Paper Colour reach the panel from another Wi-Fi. On the LAN they still use the usual Panel URL first; away they fall back to HTTPS. Built-in **Tailscale Funnel** (free, install on the Pi, one browser login) or paste an HTTPS URL you already have. The Funnel only exposes `/api/device.php` (token required), not Settings. PaperMono firmware **0.1.57** and Paper Colour **0.2.18-colour** pick up `remote_url` on the next poll and show a small **R** when they are on the remote URL. The lock-screen logo uses the same token so it works remotely.

## [4.0.40] - 2026-10-03

### Fixed
- Home **Hide** on UniFi floodlight **motion** sensors now works. They move to Hidden (Unhide brings them back) and still fire Automations, instead of staying on the Home grid because they follow the floodlight.

## [4.0.39] - 2026-10-03

### Added
- Home Automations **Then → On** can set how a device comes on: **brightness** and **colour** (or colour temperature) on lights that have those, and **setpoint** on heaters. UniFi floodlights stay On/Off. The chip stores that look, and the runner applies it the same way a scene does.

## [4.0.37] - 2026-10-03

### Added
- Home Automations **When** can have more than one condition, joined with **Any (or)** or **All (and)**. Drop extra Time, Sunset, or sensor chips onto When.
- UniFi Protect **floodlights** expose a companion **motion** sensor (the built-in PIR) as well as the light. It appears on Home with the floodlight and in Automations under Sensors.

## [4.0.36] - 2026-10-02

### Fixed
- Home **heaters** (Mill Wi-Fi Panel Heater Gen4 and other Matter thermostats) no longer send OnOff, which returned **UnsupportedCluster (0xc3)**. On/Off now uses Thermostat **SystemMode** (Heat/Off), with OnOff only as a fallback.

### Added
- Heater tiles show **On** and **Off**, the **room temperature** from the built-in thermometer, and a **set** temperature (°C). Scenes can store that setpoint instead of brightness or colour.

## [4.0.35] - 2026-10-02

### Fixed
- A time automation that **Last ran** at the right clock time but did not switch lights was treating a failed Then as a successful run. Automations now keeps that error (Tried HH:MM. Then failed: …) instead of clearing it on the next second, and retries after cooldown.
- The automations runner no longer kills a Matter agent that is already listening when a short ping times out (for example while Home is talking to the same agent). That restart dropped On/Off so Cooker Hood Then never reached the bulbs.

## [4.0.34] - 2026-10-02

### Changed
- Automations always shows whether the runner is **active** (with panel version and last tick) or not. Each rule shows **Last ran HH:MM** or **Not run yet**.

## [4.0.33] - 2026-10-02

### Fixed
- Home Automations starts the background runner when you open Home or Automations if it was not already running. Times cannot fire (and Last ran stays empty) without that process. The Automations page keeps polling so the warning clears once the runner is up.

## [4.0.32] - 2026-10-02

### Fixed
- Time automations can fire again the same day after a previous attempt (including a leftover “already ran today” from an older build). Saving a rule also clears that mark so a new time can be tested.
- Opening Home stores this browser’s timezone when the panel clock is still UTC, so 21:00 follows the wall clock without a separate Automations visit.
- The runner evaluates time rules before UniFi polls, so a slow Protect/Access refresh cannot skip the minute.

## [4.0.31] - 2026-10-02

### Fixed
- Home Automations **time** rules no longer stick on a saved **UTC** timezone. The runner uses the panel OS zone (or the browser’s zone when that is still UTC), so 21:00 means 21:00 local.
- A time or sunset rule whose Then fails is not marked as fired for the day. It retries after cooldown, including after the exact minute has passed.
- Motion When uses Protect `motionDetectedAt` as well as the short `isMotionDetected` pulse, and the runner polls sensors about every 2 seconds so a PIR blip is not missed.
- Live UniFi open/motion overwrites Home’s cached row instead of keeping a stale copy. The Automations page shows the last runner error when a Then fails.

## [4.0.30] - 2026-10-02

### Added
- Home Automations fills sunrise/sunset **latitude and longitude** from this browser’s GPS when the page loads (and **Use my location**). Saved coords are used by the background runner.
- Each Then chip has **off after** (stay on, 1–30 min, or 1 hr). If the When fires again, that timer restarts.

### Fixed
- When and Only if dropdowns only list states the selected device can do. A motion sensor does not show open/closed; a spotlight does not show open/closed.

## [4.0.29] - 2026-10-02

### Fixed
- Home Automations **time** rules use a saved timezone (the browser’s zone when the panel is on UTC) and show **now HH:MM**, so 21:00 means 21:00 local rather than UTC. If a tick skips the exact minute, the rule still fires later that day.
- The automations page warns when the background runner is not active.

### Changed
- **Only if → Device is…** is grouped by type (Lights, Sensors, Relays, Doors, and so on) and includes cameras, hidden devices, and UniFi devices that are not on the Home grid. Sensors can be **motion** / **no motion**.

## [4.0.28] - 2026-10-02

### Added
- Home Automations **Then** can run a **scene** (for example Kitchen motion → Outdoor Lights). Scenes stay in the Add tray under Scenes.
- **Turn off after** timer on Then: after the rule fires, those lights or the scene turn off. If the When fires again, the timer restarts.

## [4.0.27] - 2026-10-02

### Changed
- Home Automations **Add** chips are grouped by type (Time, Lights, Sensors, Relays, Doors, Controllers, Scenes, and so on) and sorted by name inside each group.

## [4.0.26] - 2026-10-02

### Added
- Home **Automations**: a When / Then page (drag chips, or tap) for time, sunrise/sunset, device edges, **open/on for X minutes**, and sensor thresholds. Rules are stored in `data/home-automations.json` and run from `scripts/home_automations.php` next to the Vestaboard watcher — not on `php -S`. Times follow the panel OS timezone. Settings → Panel updates restarts the sidecar.

### Fixed
- Room and group **On/Off** skip UniFi sensors, cameras, and Access doors so a Kitchen sensor no longer returns **That UniFi device is read-only on Home**. If nothing in the room can toggle, Home says **No controllable devices**.

## [4.0.25] - 2026-10-02

### Fixed
- Access **Lock** on a door controller is only a label. It still sends the same remote **Unlock** as before (`PUT /doors/{id}/unlock`). 4.0.24 sent Access `lock_rule`, which did not work. Controllers with no door-position sensor stay on Unlock.

## [4.0.24] - 2026-10-02

### Changed
- Access door controllers now rename **Unlock** to **Lock** when the door-position chip is **Open** (and back to Unlock when Closed). Pressing Lock sends Access `PUT /doors/{id}/lock_rule` (`lock_now`, then `lock_early` if the console rejects that type) instead of another unlock. Same on Home and the UniFi page.

## [4.0.23] - 2026-10-02

### Fixed
- UniFi floodlight On/Off on Home now follows the **Protect app** (and other clients). 4.0.22 kept the last website click and did not re-read `GET /lights` while you stayed on Home. A background poll updates the LED state; a short overlay still covers Protect lag after a website click so the green indicator does not snap back.

## [4.0.22] - 2026-10-02

### Fixed
- UniFi floodlight **On/Off on the website** now stays in sync with the lamp. A click that actually switched the light was still returning HTTP 401 from a later UniFi OS login, so the green indicator snapped back. A successful force PATCH now stores On/Off and is returned as success even if a follow-up login is 401. Home keeps that state across refreshes.

## [4.0.21] - 2026-10-02

### Fixed
- Protect **UP Sense** tiles (Open/Closed, temperature, humidity) now refresh in the same background job as Access door position. 4.0.19 only re-read Access `GET /doors`, so a Garage-style Protect sensor stayed on `Closed · 21.9° · 72% RH` while you stayed on Home. Access controllers are unchanged.
- UniFi floodlights now log into UniFi OS with the stored local admin (cookie + CSRF) and PATCH private `lightOnSettings.isLedForceOn` when the public Integration `isLightForceEnabled` response does not confirm the LED. A 200 HTML login page is still ignored. If no local admin is saved and the lamp does not switch, Test UniFi / the click error asks you to add one under Settings → UniFi.

## [4.0.20] - 2026-10-02

### Fixed
- UniFi floodlights now force the LED through Protect’s **public** Integration API (`PATCH /proxy/protect/integration/v1/lights/{id}` with `isLightForceEnabled` and `ledLevel` 6), which is what the Control Plane API key can authenticate. 4.0.17 tried the private `/proxy/protect/api` path first; that endpoint needs a login cookie, often returns the UniFi OS HTML page as HTTP 200, and the panel treated that as success so the real PATCH never ran. HTML/login responses are ignored; the private API remains a fallback only when it returns JSON.

## [4.0.19] - 2026-10-02

### Fixed
- Home **Open / Closed** on Access door controllers now follows the door. 4.0.17 stopped polling Access on every Home refresh so light clicks were not stuck behind GET `/doors`; that left the chip frozen. Home still returns the last inventory immediately, and a background process re-reads Access door position so the next 3-second Home refresh can show Open.

## [4.0.18] - 2026-10-01

### Fixed
- Apple Home / Hue app On/Off, brightness, and colour pull back onto the website again, without blocking website clicks. The Matter agent (v15) reads On/Off on the same poll as brightness (Hue often does not push those events), fills the live list from `get_nodes` if listen is empty, does not wait for the Hue `start_listening` dump before polling, and pauses that poll while a panel command is in flight. Settings → Panel updates restarts the agent; do not pair Hue again.

## [4.0.17] - 2026-10-01

### Fixed
- Home On/Off from the website reaches Hue and other Matter lights again. 4.0.15 polled Access door status on every Home refresh so Open/Closed stayed live; on the single-threaded panel server that blocked light clicks. Home now reads the last UniFi inventory; Open/Closed still updates on the UniFi page.
- UniFi floodlights now PATCH Protect’s private `lightOnSettings.isLedForceOn` (the same path Home Assistant uses) before the public `isLightForceEnabled` API.

## [4.0.16] - 2026-10-01

### Fixed
- UniFi floodlights now force the LED on/off (`isLightForceEnabled`, with brightness `ledLevel` 6 when turning on). The previous PATCH set Protect’s **schedule** to `always`/`off` and treated that as the light being on, so the website showed On while the floodlight stayed off.

## [4.0.15] - 2026-10-01

### Fixed
- Home now shows UniFi sensor readings and Access **Open / Closed** on the same tiles as Unlock. Those fields were on the UniFi page but dropped when Home built its grid, so controllers only had an Unlock button.

## [4.0.14] - 2026-10-01

### Added
- Access door position now shows as **Open** / **Closed** in the same actions box as Unlock on the door controller (and door) tile, like temperature and humidity on Protect sensors. Home refreshes that status from Access every few seconds. Tick the controller on Home — you do not need a separate door-sensor row.

## [4.0.13] - 2026-10-01

### Fixed
- Access doors still showed 0 when the same UniFi OS Control Plane key was pasted into Protect and Access. That page is shared; the key is only for Protect. Hitting `:12445` with it returns `you entered no-man zone`. Test UniFi now says to create a token **inside the Access app** (Settings → General → Advanced → API Token) and tries the Access proxy with `X-API-KEY` before the standalone OpenAPI port.

## [4.0.12] - 2026-10-01

### Fixed
- Home no longer marks every Hue light On just because brightness is stored while they are Off. The Matter agent (v14) takes On/Off only from the On/Off cluster; CurrentLevel updates the slider only. Settings → Panel updates restarts the agent; do not pair Hue again.

## [4.0.11] - 2026-10-01

### Fixed
- Home brightness and colour from Apple Home / the Hue app now pull onto the web tiles. Hue often does not push Level Control or Color Control subscription events (On/Off still does), so the Matter agent (v13) reads those attributes on a separate poll websocket every few seconds and never blocks On/Off/colour commands. Settings → Panel updates restarts the agent; do not pair Hue again.

## [4.0.10] - 2026-10-01

### Fixed
- Home brightness and colour tiles now follow Apple Home and the Hue app. The Matter agent (v12) applies live Level Control and Color Control events (HS, XY, colour temperature), not only On/Off. A panel On/Off click no longer blocks the brightness slider from those apps for a few seconds. Settings → Panel updates restarts the agent; do not pair Hue again.

## [4.0.9] - 2026-10-01

### Fixed
- White-ambiance Hue bulbs show two sliders on purpose: **brightness** (blue) and **colour temperature** (amber, warm to cool). They are not full-colour, so there is no colour picker.
- UniFi floodlights now PATCH `lightModeSettings.mode` `always`/`off` first (without `enableAt`, which some consoles reject), then force-on and LED level, and only keep a payload if the light reports on.
- Access follows the official OpenAPI host `https://CONSOLE:12445` with `Authorization: Bearer` ([API reference](https://assets.identity.ui.com/unifi-access/api_reference.pdf)). `GET /devices?refresh=true` lists hubs. If the token returns `CODE_UNAUTHORIZED` (“You do not have permission to perform this action”), Test UniFi explains that the token needs `view:space` and `view:device` from Access → Settings → General → Advanced → API Token — a Protect Integration key cannot list door controllers.

## [4.0.8] - 2026-10-01

### Fixed
- Mill Wi-Fi panel heaters (and other named heaters) no longer show as colour lights. They advertise as On/Off Light in Matter, so Home now classifies by product name, drops the colour picker, and labels them **Heater**. Old Home cache is discarded so a previous `kind=light` row cannot stick.
- Hue colour from the panel now sends XY `MoveToColor` first (then HS), keeps the optimistic colour, and does not reload the whole Home grid after a colour click. The Matter agent restarts (v11); do not pair Hue again.
- UniFi floodlights PATCH `isLightForceEnabled` together with `lightModeSettings.mode` `always`/`off`, then fall back to force-only if the console rejects extra fields.
- Access doors and controllers are discovered on UniFi OS **and** standalone `:12445`. Probe says when an Access API token is missing instead of reporting “Connected … 0 doors, 0 controllers”. Unlock uses the same URL fallback.

## [4.0.7] - 2026-10-01

### Fixed
- Home On/Off from the **web page** now reaches Hue and UniFi lights. Apple Home → panel already worked because the 3-second GET poll could run; that same poll (plus status) was occupying the single-threaded `php -S` server so click POSTs never ran, then the poll snapped the dots back Off. Clicks now pause those GETs, keep the optimistic On/Off for a few seconds, and Home polls reuse the device cache instead of re-parsing the Hue fabric every time. UniFi On/Off is written into the cached inventory so the next Home refresh stays in sync. Do not pair Hue again.

## [4.0.6] - 2026-10-01

### Fixed
- Home On/Off from the panel now uses a **command** websocket that never waits on the Hue `start_listening` dump. Live Apple Home updates stay on a second listen socket. Clicks were returning OK, then the dots snapped back off because the command was stuck behind the dump and the poll still showed Off. The update restarts the Matter agent (v10); do not pair Hue again.

## [4.0.5] - 2026-10-01

### Fixed
- Home On/Off now stays in sync both ways: panel clicks still reach the lights, and Apple Home / wall-switch changes update the dots. The Matter agent keeps one websocket, calls `start_listening` once, and applies `attribute_updated` events instead of dumping `get_nodes` every few seconds (that left the live list empty). An empty agent list no longer freezes the saved On/Off cache. The update restarts the agent (v9); do not pair Hue again.

## [4.0.4] - 2026-10-01

### Fixed
- Home On/Off from the panel no longer waits behind Matter `get_nodes` polling, so lights respond instead of appearing to do nothing. The green on/off dots update as you click and follow Apple Home within a couple of seconds.

## [4.0.3] - 2026-10-01

### Fixed
- Protect **floodlights** now PATCH `isLightForceEnabled` (official Integration API). Sending `lightMode` was rejected with `AJV_PARSE_ERROR` / additional properties.
- Protect **relays** (UL-Relay outputs) are no longer treated as Access doors. Relays use `POST /relays/{id}/outputs/{outputId}/activate`. Access **door controllers** (UA Hub / Gate Hub) stay on `/developer/devices` and unlock the bound door.

## [4.0.2] - 2026-10-01

### Fixed
- UniFi **Show on Home** ticks no longer snap back while the list is polling. Ticks save as you click, and dashboard refresh updates status in place so camera stills stay on screen.
- The Show on Home list is grouped (cameras, lights, hubs, doors, door sensors) with the checkbox on the same row as the name.

### Added
- Access **door hubs** (UA Hub / Gate Hub) from `/api/v1/developer/devices`, with Unlock on the bound door.
- **Door position sensors** when Access reports `door_position_status` on a door. Unlock uses PUT (with POST fallback) per the Access developer API.

## [4.0.1] - 2026-10-01

### Fixed
- Settings → **Save** now persists module ticks. Broker IP, serial, email, and URL fields on other panes are `display:none` while Modules is open, so the browser was blocking submit with no error. The form uses `novalidate`; empty broker/serial still fail in JavaScript (and jump to **Yarbo**) and on the server.

## [4.0.0] - 2026-10-01

### Added
- **UniFi** module: local Protect Integration API (cameras, lights, sensors) and Access Developer API (door unlock, Gate Hub open/close/stop). Settings → UniFi stores the console host, Protect API key, and Access token. Tick devices to show them on the Home grid like Matter rows. See [docs/unifi.md](docs/unifi.md).

### Changed
- Panel version is **4.0.0**. The previous release is **3.0.70** if you need to stay on 3.x.
- Settings treats Yarbo as a peer of Lymow, Powerwall, Home, and Vestaboard. **Connection** is only the panel name. Broker IP, serial, robot name, cloud fallback, and rain sensitivity live on **Settings → Yarbo**.

## [3.0.70] - 2026-09-30

### Fixed
- PaperMono firmware **0.1.56** draws the lock-screen Wi-Fi mark as upper arcs only. 0.1.55 left the bottom half of those circles visible.

## [3.0.69] - 2026-09-30

### Fixed
- PaperMono firmware **0.1.55** keeps the touchscreen working while USB is plugged in. Reading the charger every loop had put the IP2316 on the shared I2C bus with the FT6336G. Plugged-in / charging now uses PM1 VBUS a couple of times a second, and LoRa setup holds the charger off the bus. The lock-screen logo is drawn in full below the battery so the Vestaboard grid cannot cover the bottom half.

## [3.0.68] - 2026-09-30

### Fixed
- Home classifies thermostat heaters and robotic vacuums even when Matter also advertises them as dimmable lights. They show a **Heater** or **Vacuum** label and no colour picker.

## [3.0.67] - 2026-09-30

### Fixed
- Settings → E-paper shows **Charging** when a PaperMono / Paper Colour is on USB even if the battery is already full. PaperMono firmware **0.1.54** and Paper Colour **0.2.17-colour** also draw a lightning bolt to the right of the lock-screen battery when plugged in.
- Home no longer treats thermostat heaters and robotic vacuums as colour lights. They keep On/Off where Matter provides it, without a colour picker.

### Changed
- Paired-tablet **Save name** and **Revoke** sit behind a ⚙️. Revoke asks twice, then you must type the tablet name.

## [3.0.66] - 2026-09-30

### Fixed
- Settings → Modules now saves an unticked dashboard and hides it on the website, PaperMono, Paper Colour, and Vestaboard live / rotate lists. PaperMono firmware **0.1.53** also drops POWER, LYMOW, HOUSE, and NOTE view buttons when that module is off. Queue a Wi-Fi update after this panel update so existing tablets match.

## [3.0.65] - 2026-09-30

### Added
- Settings → E-paper **Paired devices** shows each PaperMono / Paper Colour tablet battery percent and **Charging** when the tablet is on USB. PaperMono firmware **0.1.52** and Paper Colour **0.2.16-colour** send this on every status poll. Queue a Wi-Fi update after this panel update so existing tablets report power.

## [3.0.64] - 2026-09-30

### Fixed
- Home can turn lights on again after the Hue fabric JSON was left with only CSA `vendor_info` (no `nodes`). The Matter agent reads/writes node stubs via Docker `cp` when the file is root-owned (`chmod 600`), reloads python-matter-server so it can interview the existing CHIP fabric, and retries a command that failed with **Node N is not (yet) available**. An uninterviewed stub is not shown as a single **Matter node** row — saved names, rooms, and scenes stay visible until Hue endpoints return. Matter Docker is started with `--primary-interface` on the default IPv4 route, and an IPv6 default route is added on that interface so CHIP mDNS can reach a Hue Bridge on IPv4-only ISPs. If Home Assistant already runs `matter-server` on this Pi, Yarbo leaves port 5580 with that container instead of starting a second copy, and does not cache a lone **Matter node** stub over saved lights. Do not pair the Hue Bridge a second time.

## [3.0.63] - 2026-09-30

### Fixed
- Home reads more Matter fabric JSON shapes (a bare `{"1": node}` map as well as `"nodes": {...}`) and rebuilds light rows from saved names, rooms, and scenes when the live list is empty. Do not pair the Hue Bridge a second time.

## [3.0.62] - 2026-09-30

### Fixed
- Settings → Panel updates starts `yarbo-panel` again after an update even if the service was stopped first. Previously it only restarted a service that was already running, so the web UI stayed down.

## [3.0.61] - 2026-09-30

### Fixed
- Home can read the Hue fabric after Docker writes `data/matter-server` as root-only (`chmod 600`). The panel now `chmod`s those JSON files via Docker on start/update, and no longer shows **Add device** as if the lights were gone.

## [3.0.60] - 2026-09-30

### Fixed
- The panel can load again while Matter/Docker is recovering. Home and PaperMono HOUSE now read saved lights from `data/matter-server` (and `last_devices`) instead of waiting on the Matter agent. PHP’s built-in server is single-threaded, so a hung Home request had blocked every other page.

### Added
- Pi diagnostic: from the panel folder run `sudo bash scripts/matter_diagnose.sh`, or paste the one-liner in [docs/home.md](docs/home.md).

## [3.0.59] - 2026-09-30

### Fixed
- Home no longer shows **Fetch is aborted** while recovering Matter storage. The dashboard returns saved lights immediately; Docker remount and interviews run in the background.

## [3.0.58] - 2026-09-30

### Fixed
- Home recovers Matter lights from the Pi’s `data/matter-server` files and from the Docker volume when the live server answers empty (wrong mount, reset `chip.json`, or a leftover empty container). The pairing box is shown when there are no lights so the Hue Bridge code can be added once if the fabric really is gone.

## [3.0.57] - 2026-09-30

### Fixed
- Home no longer drops Matter lights when the Matter server answers with an empty node list (Hue Bridge endpoints that only advertise Bridged Node + On/Off were skipped, and a successful empty reply overwrote the last known devices). The previous list is kept until the fabric answers again.
- PaperMono firmware **0.1.51**: lock screen keeps the logo above the Vestaboard preview so the board cannot cover it. A reboot opens the page menu instead of the old Home pad.

## [3.0.56] - 2026-09-30

### Changed
- PaperMono firmware **0.1.50**: the name you set on a menu button is the title at the top of that page (so a renamed NOTE is no longer stuck as VESTABOARD).

## [3.0.55] - 2026-09-30

### Changed
- PaperMono firmware **0.1.49**: the unlock menu has one **YARBO** button. Side buttons A/B then step Status, Health, and Plans. Menu button order is set in Settings → E-paper with ▲/▼.

## [3.0.54] - 2026-09-30

### Changed
- **Messages** is a header button next to Settings (not a dashboard card). It only appears when a PaperMono or Paper Colour is paired, and a blob matches the software-update badge when mail is unread. The To dropdown and message box use the same field styling as Settings.
- PaperMono firmware **0.1.48**: notes wait on the panel if the destination tablet is off, then show when it next polls. Messages older than **7 days** are deleted from the panel store and from tablet inboxes.

## [3.0.53] - 2026-09-30

### Changed
- PaperMono firmware **0.1.47**: Settings → E-paper can show or hide each unlock-menu button. Yarbo Status / Health / Plans sit in a **YARBO** group. Vestaboard is one **NOTE** page (live grid plus YARBO / POWER / LYMOW / ALL). Hidden pages are skipped on A/B.

## [3.0.52] - 2026-09-30

### Changed
- PaperMono firmware **0.1.46**: Unlock always opens the page menu (no HOME tile — Home is still on A/B). Menu button names are set in Settings → E-paper. HOUSE uses the same 2-column tiles as the menu; long names wrap onto two lines.
- Settings no longer has **Unlock to**. Paper Colour button C still uses the last stored page (default Home).

## [3.0.51] - 2026-09-30

### Changed
- PaperMono firmware **0.1.45**: Unlock opens a **MENU** of page buttons so you can jump without stepping A/B. **MAIL** shows a notification blob when a message is unread. Unlocked pages have a **MENU** chip (blob if mail is waiting) to return to that grid. Settings → **Unlock to** is still highlighted on the menu, and is still the Paper Colour C-button destination.

## [3.0.50] - 2026-09-30

### Added
- The web dashboard is a MAIL device. Set its name on the **Mail** card (or Settings → E-paper). Tablets see that name in To / inbox, same as another PaperMono. Send to one tablet or ALL; opening a note marks it read.

## [3.0.49] - 2026-09-29

### Changed
- Settings → E-paper companions keeps screen mocks behind a closed **Screen previews** section (HOUSE, MAIL, lock screen with envelope / Unlock / OFF). Open it only when you want the pictures.
- PaperMono firmware **0.1.44**: every screen tap resets the lock timer (including MAIL typing). An unread message holds the frontlight at 100% while the cyan LED is on, until the note is opened.

## [3.0.48] - 2026-09-29

### Added
- PaperMono MAIL read receipts: the sender’s inbox keeps the outgoing note and shows **Sent**, then **Read** (with time) once the other tablet opens it. Broadcasts show **Read by** names. Firmware **0.1.43**.

## [3.0.47] - 2026-09-29

### Fixed
- PaperMono MAIL text was white-on-black (leftover from the inverted WRITE button), so rows were hard to read and **No messages yet** sat off the left edge. Body text is black on white again.
- Lock-screen envelope outline is as thick as the battery badge.

### Changed
- MAIL inbox and the open message show the time and date (house timezone). Firmware **0.1.42**.

## [3.0.46] - 2026-09-29

### Changed
- Home **⚙️** PaperMono HOUSE assignment lists every tablet as a card (name, button count, and current buttons). Tapping a tablet immediately shows that tablet’s HOUSE list. Add with a filter, drag to order, and copy buttons from another tablet. Changes save as you go.
- PaperMono HOUSE shows up to **12** buttons on one screen (no MORE pager). Assign up to 12 lights or scenes per tablet. Firmware **0.1.41**.
- PaperMono **MAIL**: unread messages keep the cyan LED on until you open one. The lock screen shows an envelope; tap it for a newest-first inbox, then view and reply. Beeps are louder.

### Fixed
- Switching the PaperMono tablet dropdown left the previous tablet’s ticks on screen, so you could not see what that device actually had assigned.

## [3.0.45] - 2026-09-29

### Fixed
- PaperMono USB flash wrote firmware, then failed to send Wi-Fi: esptool’s RTS reset drops the ESP32-S3 USB serial, and opening `/dev/ttyACM0` again was resetting the chip before it could reply **CFG_OK**. The helper now waits for the port to come back, keeps serial open (DTR/RTS idle, no hangup on close), and retries config for longer. **Send Wi-Fi only** uses the same path. esptool 5.x is called with `write-flash` / `--flash-mode` so the deprecation warnings stop. Firmware **0.1.39** / **0.2.15-colour** announces `PAPER_READY` on USB during setup.

## [3.0.44] - 2026-09-29

### Added
- Home **⚙️** drag handles reorder rooms, groups, lights, and scenes. PaperMono HOUSE buttons can be ticked and dragged so the tablet shows them in that order.

## [3.0.43] - 2026-09-29

### Fixed
- Home colour pickers were hitting a leftover Matter agent that did not know the colour command, which showed **Unknown Matter command**. Panel updates now restart that agent, and the running panel replaces an old one so colour and colour-temperature writes reach the lights.

## [3.0.42] - 2026-09-29

### Changed
- Home **⚙️** hides the scene editor and PaperMono assignment. The dashboard keeps compact scene Run buttons.

### Fixed
- Colour pickers show on Matter/Hue lights even when the Hue Bridge omits Color Control values until you set a colour.

## [3.0.41] - 2026-09-29

### Added
- Home scene editor: tick which lights belong to a scene, set on/off, brightness, and colour, or **Use lights that are on**.
- Colour control on Matter/Hue colour bulbs (colour picker; warm–cool slider for colour-temperature-only lights).
- PaperMono HOUSE treats a matching scene as on; a second tap turns that scene’s lights off. No extra firmware flash.

### Fixed
- Saving a scene no longer includes every light (including ones that were off), so running it does not turn the whole house on.

## [3.0.40] - 2026-09-29

### Fixed
- PaperMono **HOUSE** buttons show the full light or scene name across the button, instead of cutting it at 18 characters. Firmware **0.1.38**.

## [3.0.39] - 2026-09-29

### Added
- Companion setting **Unlock to** picks which page opens after Unlock (PaperMono) or button C (Paper Colour). Firmware **0.1.37** / **0.2.14-colour**.

## [3.0.38] - 2026-09-29

### Changed
- PaperMono lock screen uses a larger logo and drops the Vestaboard grid further down so the two do not sit on top of each other. Firmware **0.1.36**.

## [3.0.37] - 2026-09-29

### Fixed
- PaperMono lock-screen logo is flattened to a 160×160 PNG, scaled to fit, and drawn below the battery so it cannot clip the outline. The firmware no longer clips the top-left of a larger image (that looked like a missing logo and a broken battery). Percent is back inside the icon. Firmware **0.1.35**.

## [3.0.36] - 2026-09-29

### Fixed
- PaperMono battery percent sits beside the icon instead of on a white plate that hid the fill. The outline is stroked (no leftover inner-corner blobs) and the cap joins the body. Firmware **0.1.34**.

## [3.0.35] - 2026-09-29

### Fixed
- Settings no longer stays on **Updating…** after a wireless flash: the queue clears once the tablet polls after a binary was served, even if it still reports the previous version.
- PaperMono battery outline is a thick complete shape with a white gutter so the fill does not erase the body. Vestaboard letters on the lock screen and BOARD page are larger. Firmware **0.1.33**.

## [3.0.34] - 2026-09-29

### Fixed
- PaperMono lock-screen Vestaboard uses the live Note layout instead of stored empty `board_codes`.
- Battery percent sits on a white plate so the fill no longer punches glyph boxes through the icon.
- Wireless Update no longer loops **UPDATING**: the panel drops `ota_pending` after it has served a binary (or if the tablet is still on the same version after 90 seconds), and the tablet only attempts OTA once per boot. The firmware endpoint builds first when the sources are newer. Firmware **0.1.32**.

## [3.0.33] - 2026-09-29

### Fixed
- PaperMono still receives Vestaboard, Home lights, and the tablet name when the Pi is not connected to the robot MQTT broker. Health shows that MQTT status; other pages no longer show **MQTT not connected**.
- Home PaperMono assignment ticks are not wiped by the dashboard refresh before you press Save. Firmware **0.1.31**.

## [3.0.32] - 2026-09-28

### Changed
- PaperMono no longer draws **A next / B prev** on the glass. The hardware keys still change page.
- Lock and unlock use a full refresh so the previous screen does not ghost through.

### Fixed
- The header padlock tap is read while the e-paper is refreshing, and the hit area is larger.
- Padlock frames are drawn after the icon so the shackle no longer breaks the box. Firmware **0.1.30**.

## [3.0.31] - 2026-09-28

### Fixed
- USB Wi-Fi config is retried until the tablet replies **CFG_OK**. Opening serial no longer resets the ESP32, and an empty reply is no longer treated as success (that left PaperMono on the setup screen). Firmware **0.1.29** / **0.2.13-colour**.

## [3.0.30] - 2026-09-28

### Changed
- PaperMono unlocked pages no longer show the device name or firmware version. The name stays on the lock screen and the powered-off card.
- Battery sits at the top of the header, Wi-Fi underneath, so the page title is not covered.
- Lock screen no longer draws a padlock in the top-right. Unlock uses a solid U-shaped shackle.
- Vestaboard 3×15 boxes stay on the lock screen until the panel says the module is off. USB flash stores that flag with Wi-Fi.
- Settings no longer labels e-paper as Beta. Firmware **0.1.28** / **0.2.12-colour**.

## [3.0.29] - 2026-09-27

### Changed
- PaperMono **A** and **B** keep working during an e-paper refresh (presses queue and both wrap around the page list).
- Lock-screen Vestaboard grid is hidden when the Vestaboard module is off.
- Home/lock Wi-Fi icon sits halfway between the battery and the left edge, with thicker arcs and a thicker “offline” slash. Padlock shackles are thicker. Firmware **0.1.27-beta**.

## [3.0.28] - 2026-09-27

### Changed
- PaperMono off card says **TAP RED BUTTON TO BEGIN**. Firmware **0.1.26-beta**.

## [3.0.27] - 2026-09-27

### Fixed
- PaperMono frontlight brightness actually changes. LoRa setup was resetting the power-chip PWM that drives the light.
- Companion timezone, brightness, and lock layout are stored on the tablet at USB flash, so they work before the Pi is reachable. Until a zone is saved, the clock uses CET/CEST instead of UTC.

### Changed
- Lock screen defaults to **Logo and Vestaboard** and draws empty 3×15 boxes offline.
- The powered-off e-paper card shows the device name, **OFF**, and **TAP SCREEN TO BEGIN**. Firmware **0.1.25-beta**.

## [3.0.26] - 2026-09-27

### Changed
- Vestaboard live views always include **Powerwall**, **Lymow**, and **ALL** (not only when those dashboards are ticked). PaperMono **NOTE** has the same four buttons.
- PaperMono lock screen **Logo and Vestaboard** draws the 3×15 grid even when the Note is off in Settings.
- PaperMono clock timezone is set in Settings → E-paper companions (the Pi often stays on UTC, which left the tablet two hours behind). Firmware **0.1.24-beta**.

## [3.0.25] - 2026-09-27

### Fixed
- PaperMono touch uses the panel’s native coordinates, so taps land on the buttons (the extra remap was shifting every press).
- The side **red LED** stays off in normal use. It is the power chip’s default after boot, not a Wi-Fi or device-error light. A real Yarbo error still blinks red. Firmware **0.1.23-beta**.

## [3.0.24] - 2026-09-27

### Changed
- PaperMono Radio keyboard uses a real Latin font at readable size; typed text is much larger. Labels on other pages are enlarged the same way.
- The header **padlock** is a boxed button and actually locks (touch mapping is applied on unlocked pages). The lock screen stays lit so you can see it change.
- Short-press the **side button** to power off. **DEVICE → OFF** hit area matches the large button. Hold ~2 seconds is still hardware flash mode. Firmware **0.1.22-beta**.

## [3.0.23] - 2026-09-27

### Changed
- PaperMono draws a whole page in memory, then **one** e-paper update (the keyboard no longer paints letter by letter). Fast waveform for those updates; full quality only every **10** changes, as the panel docs recommend.
- Typing on Radio only refreshes the message line, not the whole keyboard.
- Power off writes a huge **OFF** on the glass, then turns off the frontlight and LED. E-paper keeps **OFF** after shutdown. Lock screen has **OFF** next to Unlock. Firmware **0.1.21-beta**.

## [3.0.22] - 2026-09-27

### Changed
- PaperMono **page changes use a full refresh** so the previous screen does not ghost; live updates use the faster waveform.
- Unlock is a large **Unlock** padlock (same idea as the lock icon). The 1 then 2 corner taps are gone.
- Tiny page tabs are gone. Cycle screens with the **A** (next) and **B** (prev) keys. All pages stay in the loop (Yarbo, Powerwall, Lymow, Home, Radio, Device, …) even before the panel has sent module flags.
- Clock uses **NTP** when the tablet has internet, so the time is not stuck on `--:--` waiting for the Pi. Firmware **0.1.20-beta**.

## [3.0.21] - 2026-09-27

### Changed
- PaperMono uses the **fast** e-paper waveform for page changes (full quality refresh only every 10 updates). The factory demo felt quick for the same reason.
- PaperMono no longer auto-locks while Wi-Fi is down. Pages stay usable offline; Stop/Dock and other panel commands still need the server.
- Lock screen is a **padlock** on every page (top right). Short-press the side button also locks. Hold 2 seconds is still hardware flash mode — power off is **DEVICE → OFF**.
- Lock screen shows a Wi-Fi icon, or the same icon with a slash when it is not connected. Firmware **0.1.19-beta**.

## [3.0.20] - 2026-09-27

### Fixed
- PaperMono firmware builds again: `applyFrontlight` was dropped while adding the battery badge, so **Build firmware** failed.

## [3.0.19] - 2026-09-27

### Fixed
- PaperMono lock: tapping **1** then **2** unlocks even when the touch chip reports flipped or swapped coordinates (the frontlight was coming on, but the corner hit-test missed). Box **1** fills after the first tap.
- PaperMono battery is a battery outline with the percentage inside (no more **TAB** prefix). Needs a USB reflash of firmware **0.1.18-beta**.

## [3.0.18] - 2026-09-27

### Fixed
- PaperMono lock screen **unlock works without Wi-Fi** (touch was ignored while joining). Type is larger, with bigger 1 / 2 tap targets. Logo still loads from the panel after the tablet is on site Wi-Fi.

## [3.0.17] - 2026-09-27

### Fixed
- USB flash writes a **factory image** (bootloader + partitions + app). The previous kit put PlatformIO’s app-only `firmware.bin` at `0x0`, which overwrote the bootloader. The tablet then watchdog-looped and kept the factory e-paper demo.

## [3.0.16] - 2026-09-27

### Fixed
- USB setup kit waits for the tablet to boot after esptool, then retries Wi-Fi config until it sees `CFG_OK` (an empty serial reply is no longer treated as success).

## [3.0.15] - 2026-09-27

### Fixed
- USB setup kit on a Mac no longer asks for `python3 -m pip install` (Homebrew Python blocks that). `flash.py` creates a `.venv` in the unzipped folder and installs esptool there.

## [3.0.14] - 2026-09-27

### Fixed
- PaperMono firmware builds again: the Vestaboard Note page function name was dropped when HOUSE was added, so **Build firmware** failed on `drawNotePage`.

## [3.0.13] - 2026-09-27

### Added
- **USB setup kit** for PaperMono and Paper Colour: Settings → **Download USB setup kit** packs firmware, site Wi-Fi, and a laptop `flash.py` so the first USB flash can happen on a Mac or Windows PC instead of the panel host.

## [3.0.12] - 2026-09-27

### Added
- Home rooms can contain named **groups** (for example Living Room → Spots) with their own on/off and brightness. Add and assign them from **⚙️**.

### Changed
- **Add device** pairing stays hidden until you tap **⚙️** on Home.

## [3.0.11] - 2026-09-27

### Fixed
- Vestaboard rotate still lists Powerwall, Lymow, and ALL when the robot is offline. Home is not a Note view yet.

## [3.0.10] - 2026-09-27

### Fixed
- Home room status dot turns green when any light in the room is on.

## [3.0.9] - 2026-09-27

### Fixed
- An offline Yarbo no longer blocks the rest of the panel: module tabs, Vestaboard Note, Home, Powerwall, and Lymow still load. The robot error stays on the Yarbo screen.

## [3.0.8] - 2026-09-26

### Changed
- Home rooms stay collapsed: tap **+** beside the room name to show its lights.

## [3.0.7] - 2026-09-26

### Added
- Home **rooms** group devices. Create a room from **⚙️**, assign lights, and turn the whole room on/off or set brightness.

## [3.0.6] - 2026-09-26

### Added
- Home devices can be **renamed** on the panel (saved in `data/home.json`). Open **⚙️** to edit names, hide/remove, or see the Hidden list. Lights that are on use a green row.

## [3.0.5] - 2026-09-26

### Changed
- Home device tiles are compact single-row controls (name, on/off, brightness, hide/remove). Hidden devices are smaller still: name plus Unhide/Remove only.

## [3.0.4] - 2026-09-26

### Added
- Home devices can be **hidden** (stay paired, leave the dashboard and PaperMono list) or **removed**. A single Hue light cannot be unpaired from Matter; Hide applies to that light, and Remove on the group heading unpairs the whole bridge.

## [3.0.3] - 2026-09-26

### Fixed
- Home device list uses each light’s own Matter name (Hue app names on a shared Hue Bridge) instead of repeating the vendor on every row. Lights from one bridge are grouped, with **Remove this device** to forget the whole node.

## [3.0.2] - 2026-09-26

### Fixed
- **Set up Matter server** no longer shows “fetch is aborted”. The panel starts Docker in the background and the page keeps polling instead of waiting for the whole download.

## [3.0.1] - 2026-09-26

### Added
- **Home / Matter setup** is part of Settings → Panel updates and the installer: Docker, IPv6, and python-matter-server start without a terminal. Settings → Home and the Home dashboard have **Set up Matter server** if the first pass is still running.

## [3.0.0] - 2026-09-26

### Added
- **Home** module: Matter controller for lights, Hue Bridge endpoints, plugs, and heaters. Pair with a code from Hue, Apple Home, or the device. Panel scenes and PaperMono HOUSE assignment. See [docs/home.md](docs/home.md).

## [2.0.57] - 2026-09-26

### Fixed
- **Save to robot** retries the path write on the LAN when cloud `get_map` / `save_pathway` times out, instead of failing with a cache note. Load saved mowing areas is the encode source for Save; Load map backups stays optional for Previous Maps files.
- **Anonymous usage ping** now sends immediately after a panel version change, so the install stats page shows the version you just installed instead of waiting ~20 hours.

### Changed
- Location Map no longer has **Listen for map save**. Save confirmations are shorter.

## [2.0.56] - 2026-09-26

### Fixed
- **Load saved mowing areas** and **Save to robot** no longer hang when cloud `get_map` never returns (common right after an app map edit). The cloud Python process is killed on a deadline, live load uses one short attempt plus the last cached map, and Load map backups prefers the newest backup slot (including auto-save).

## [2.0.55] - 2026-09-26

### Fixed
- **Save to robot** no longer times out at 90s after an earlier write created a mowing **area** with the same name as a pathway. The zone list labels **area** vs **path**. Save skips that leftover area, sends one `save_pathway`, and tells you to delete the extra area in the Yarbo app. Load map backups is the stored backup; Load saved mowing areas is the live robot map.

## [2.0.54] - 2026-09-26

### Fixed
- **Save to robot** no longer waits many minutes. Pathway Save sends at most two `save_pathway` payloads (12s each), verifies `get_map` over cloud first, and the page stops after 90s.

## [2.0.53] - 2026-09-26

### Fixed
- **Save to robot** writes pathways with `save_pathway` (captured when renaming a path in the official app). Earlier builds skipped remaining payload shapes after the first timeout, so the real command never got a matching payload. Status still reports per-list metres so a path write is not confused with a mowing-area move.

## [2.0.52] - 2026-09-26

### Fixed
- **Save to robot** no longer probes `save_path_area` / `save_pathway` / `save_path` (the robot never replies; the official [Yarbo Data SDK](https://github.com/YarboInc/YarboDataSDK) has no map-write command). Pathway Save uses a Listen-captured command when one exists, otherwise `save_clean_area` with path-only wraps. If that still does not write the path, the panel asks you to Listen while renaming that pathway.

## [2.0.51] - 2026-09-26

### Fixed
- **Save to robot** no longer dies with MQTT error 66 (broker closed an idle LAN socket while probing pathway commands on cloud). The panel reconnects if the socket drops, skips unknown commands after one timeout, and still returns the save result.

## [2.0.50] - 2026-09-26

### Fixed
- **Save to robot** no longer sends a pathway through `save_clean_area`. That command moved 4.37 m, but not onto the pathway draft (it writes a mowing area), then Save stopped without trying pathway commands. Pathways now use `save_path_area` / `save_pathway` / `save_path`. A wrong move is rolled back by whatever list actually changed. Status reports per-list metres.

## [2.0.49] - 2026-09-26

### Fixed
- **Save to robot** no longer sends a pathway as `{pathways:[zone]}` on `save_clean_area` (that ACKs and leaves live vertices unchanged). Pathway edits retry a live-frame bare zone (the payload that moved ~86 m before rebase), then `save_path_area` / `save_pathway`. If none of those move `get_map`, the panel asks you to Listen while renaming that pathway.

## [2.0.48] - 2026-09-26

### Fixed
- **Save to robot** converts the edited zone into the live `get_map` frame before `save_clean_area`. Sending backup-file local metres as a bare zone moved the polygon ~80 m. Read-back is matched by zone id. Stale Listen results no longer appear on page load.

## [2.0.47] - 2026-09-26

### Fixed
- **Save to robot** writes with `save_clean_area` (captured when renaming an area), not `map_recovery` / a patched backup file. `upload_cloud_map_backup` is sent empty only after live `get_map` actually moves.

## [2.0.46] - 2026-09-26

### Fixed
- **Save to robot** no longer sends expanded map JSON to `upload_cloud_map_backup` (that was rejected with state `-1`, then `map_recovery` by id restored the original slot). The patched map is now sent as compressed `data` — the same wrapping as `get_map`. Recovery by id only runs if that stored slot actually changed.

## [2.0.45] - 2026-09-26

### Fixed
- **Save to robot** now stores the patched backup with `upload_cloud_map_backup`, then `map_recovery` by id. Sending edited vertices inside `map_recovery` ACKs (`state 0`) and leaves live `get_map` unchanged. If the stored slot is not replaced, Save says so instead of claiming the robot moved.

## [2.0.44] - 2026-09-26

### Fixed
- The same zone was drawn several times (five “Pathway 7” rows). Moving one copy left the others in place. The map now shows each unique zone once, and Save copies that edit onto every duplicate slot in the backup file.

## [2.0.43] - 2026-09-26

### Fixed
- Save no longer reports success when the live map is unchanged (`vs original 0`). LAN `map_recovery` can ACK and do nothing; the panel now retries over cloud and only treats the write as done if the robot vertices actually moved.
- Restore sends the patched backup file only (it was merging the original fetch envelope back in).
- Edit one zone at a time so the original line is not left on the map under a second set of vertex handles.

## [2.0.42] - 2026-09-26

### Fixed
- Editing a zone no longer leaves the original line in the draft. Save was writing the leftover original vertices (encode looked like metres of movement; the robot map did not change). Drag existing vertices only — drawing a new polygon on top is ignored. Read-back match is 25 cm so a 7 cm get_map residual counts as success.

## [2.0.41] - 2026-09-26

### Fixed
- Backup files from `get_map_buckup_from_id` use singular zone keys (`area`, `pathway`, `nogozone`, …). The panel now draws that blob and writes it back with those keys, so Save to robot can use the real backup file instead of live `get_map`.

## [2.0.40] - 2026-09-26

### Fixed
- **Load map backups** fetches the backup *file* (`id` only, 30s, LAN topic aliases) instead of treating the live `get_map` as a writable backup. `map_recovery` of get_map ACKs and does not change vertices. Save stays off until that file is in hand; the live map is still drawn for viewing.

## [2.0.39] - 2026-09-26

### Fixed
- **Save to robot** waits for the map to apply, verifies with LAN then cloud `get_map`, and only restores the Pi copy when a real backup blob was used and the robot map was read and did not match. A failed read-back no longer undoes a restore that may have worked.

## [2.0.38] - 2026-09-26

### Fixed
- **Load map backups** fetches the backup blob on LAN and cloud even when the ID list arrived without geometry, and falls back to the live `get_map` so Save to robot can still turn on. The status line shows list-entry keys and fetch errors when the blob is missing.

## [2.0.37] - 2026-09-26

### Fixed
- **Save to robot** no longer treats an empty backup-list wrapper (`areas: []`) as the map. It finds the nested get_map blob, draws that backup on the Location Map, and matches draft zones by id so edited vertices can be written back.

## [2.0.36] - 2026-09-26

### Fixed
- **Load map backups** uses Yarbo cloud MQTT after the LAN broker times out. Backup/restore is a phone-app cloud path; enable Settings → cloud fallback with the same account.

## [2.0.35] - 2026-09-26

### Added
- **Load map backups** on the Location Map: reads `get_all_map_backup` / `get_map_buckup_from_id` (read-only). If the blob matches `get_map`, **Save to robot** restores an edited copy via `map_recovery` while docked. Original backup is saved on the Pi and put back if read-back fails.

## [2.0.34] - 2026-09-26

### Added
- **Listen for map save** on the Location Map: a 2-minute background listen for the unpublished MQTT command Yardstick uses. Save a map in the official app while it runs. Does not change the robot map. **Save to robot** stays disabled.

## [2.0.33] - 2026-09-25

### Fixed
- Anonymous usage ping uses `curl` (the same HTTPS path as GitHub updates) and also fires from the web UI, so a Pi on the LAN can check in even if PHP URL wrappers are off.

## [2.0.32] - 2026-09-25

### Added
- Anonymous daily usage ping (install id, panel version, module flags, tablet counts, OS family). Documented in the README and Settings → Updates. Set `YARBO_METRICS=0` to turn it off.

## [2.0.31] - 2026-09-25

### Added
- After the first USB flash, PaperMono and Paper Colour firmware can be pushed over Wi-Fi from **Paired devices** or **Settings → Updates**. The tablet must be online. PaperMono shows **UPDATING**, beeps, and lights green; Colour shows the message. Wi-Fi stays up for the download, then the tablet reboots onto the new image. Firmware **0.1.14-beta** / **0.2.11-colour**.

## [2.0.30] - 2026-09-25

### Changed
- Single-page e-paper modules (Lymow, Powerwall, Radio, Device) show the module name once. Firmware **0.1.13-beta** / **0.2.10-colour**.

## [2.0.29] - 2026-09-25

### Changed
- PaperMono and Paper Colour top line follows the current module: **YARBO** (Colour: **YARBO · COLOUR**), **POWERWALL**, **LYMOW**, **VESTABOARD**, **RADIO**, or **DEVICE**. Firmware **0.1.12-beta** / **0.2.9-colour**.

## [2.0.28] - 2026-09-25

### Changed
- PaperMono header is **YARBO** (no BETA). Paper Colour header is **YARBO · COLOUR**. Firmware **0.1.11-beta** / **0.2.8-colour**.
- E-paper lock examples use the tablet names from Settings, and the Vestaboard 3×15 tiles stay inside the board.

### Removed
- Four Spectra colour squares on the Paper Colour home example.

## [2.0.27] - 2026-09-25

### Added
- Settings → Modules can turn **Yarbo** off like Powerwall and Lymow. At least one module must stay on. PaperMono **0.1.10-beta** and Paper Colour **0.2.7-color** hide Home / Status / Health / Plans when Yarbo is off, and PaperMono gains a Powerwall page.
- E-paper Settings examples follow the enabled modules, and the lock-screen mock uses the current tablet name, logo, and Vestaboard layout.

### Changed
- Broker IP and serial are required only when the Yarbo module is on. Vestaboard ALL and rotate views list only enabled modules.

## [2.0.26] - 2026-09-25

### Added
- Settings is a full page with a left sidebar of sections (Connection, Cloud, Rain, Modules, Vestaboard, E-paper, Appearance, Updates). Lymow and Powerwall appear in the sidebar when those modules are on. `#settings` and `#settings/papermono` open the matching section.

### Fixed
- PaperMono firmware **0.1.9-beta** compiles with RadioLib 7: LoRa `transmit()` uses a mutable String so Settings → **Build firmware** succeeds.

## [2.0.25] - 2026-09-25

### Added
- Settings **Build firmware** compiles PaperMono or Paper Colour on the panel host (installs PlatformIO if needed). **Flash** also builds first when the binary is missing or the source is newer, so you do not need a Pi terminal.

## [2.0.24] - 2026-09-25

### Added
- PaperMono **0.1.8-beta**: pocket lock (logo / live Vestaboard / both), opposite-corner unlock, DEVICE page (tablet battery, clock, power off), BOARD live Vestaboard preview, RADIO messaging over LoRa with Wi-Fi fallback, RGB + buzzer on receive and on Yarbo / Lymow / Powerwall errors.
- Paper Colour **0.2.6-color**: BOARD live Vestaboard preview and a lock screensaver (C toggles it). Same lock layout choice as PaperMono.
- Settings **E-paper companions**: rename each tablet, lock-screen layout, lock/frontlight timers, brightness, and alert toggles. All of these are central — tablets apply them on the next poll.

### Changed
- PaperMono red power button short-press returns to the lock screen. Full power-off is the DEVICE **OFF** control.

## [2.0.23] - 2026-09-24

### Changed
- Paper companion header logo is larger (about 180px on PaperMono, 140px on Paper Colour) and keeps a transparent PNG background. Re-upload the logo, then reflash **0.1.7-beta** / **0.2.5-color**.

## [2.0.22] - 2026-09-24

### Added
- Settings **Header logo** for PaperMono and Paper Colour (one PNG/JPEG, previewed on the mocks). After a reflash (**0.1.6-beta** / **0.2.4-color**) the tablet draws it top-right on every page.

## [2.0.21] - 2026-09-18

### Changed
- Vestaboard Rotate modal puts each checkbox on the same row as its label, in a tighter two-column view list.

## [2.0.20] - 2026-09-18

### Added
- Vestaboard **Rotate** on the Note card: pick which views to cycle (Yarbo, Powerwall, Lymow, ALL) and minutes per view. The board keeps rotating with the browser closed.

## [2.0.19] - 2026-09-18

### Changed
- Vestaboard Lymow page matches Yarbo: **LYMOW MOWING**, **BATTERY n%**, **WORK DONE n%** (and the same charging / idle / docking / paused lines).

## [2.0.18] - 2026-09-17

### Changed
- Map zones starts collapsed. The zone list, draft edit/export buttons, and hint only appear after opening **Map zones**.

## [2.0.17] - 2026-09-17

### Changed
- Vestaboard Lymow page shows **MOWING n%** (or **PAUSE n%**) on the middle row while a job is running, instead of **STATE n%**.

## [2.0.16] - 2026-09-16

### Fixed
- Panel updates follow GitHub `main` after a rewritten release (the first v2.0.15 was published then removed). Settings no longer stays on “update available” because `origin/main` was stuck on the deleted commit.

## [2.0.15] - 2026-09-16

### Changed
- Vestaboard Powerwall middle line shows **GRID** (import positive W, export negative W) when solar is 0W, and **SOLAR** again when generation resumes.

## [2.0.14] - 2026-09-14

### Fixed
- Powerwall battery % now polls Tesla when the 12s cache expires (the dashboard no longer keeps a 10-minute-old reading). Local Gateway SoC is converted to the Tesla-app scale. Vestaboard still holds 1% chatter for 2 minutes, but a jump of 2% or more writes immediately.

## [2.0.13] - 2026-09-13

### Changed
- Vestaboard **Powerwall**, **Lymow**, and **ALL** view buttons only appear when those modules are enabled (Note card, Settings, PaperMono **NOTE**). Paper Colour skips **WALL** / **LYMOW** pager pages the same way. Reflash PaperMono **0.1.5-beta** and Paper Colour **0.2.3-color**.
- Powerwall Vestaboard colour chip tracks live battery % on the same scale as Yarbo and Lymow: green ≥60%, yellow ≥40%, orange ≥20%, red below that. The printed % is still at most every 2 minutes.

## [2.0.12] - 2026-09-13

### Added
- Settings **Panel name** for the title (for example **28LPC Control Panel**). Leave blank for **Control Panel**.
- PaperMono **LYMOW** page, and Paper Colour Lymow page shows battery/state with the Lymow name. Reflash PaperMono **0.1.4-beta** and Paper Colour **0.2.2-color**.

### Changed
- The Lymow name sits under the title on the Lymow page, same place as the Yarbo name. The Lymow-app nickname is used when Settings is blank.

## [2.0.11] - 2026-09-13

### Added
- Settings **Lymow name**, shown on the Lymow page (uses the Lymow-app nickname when that field is blank).

### Changed
- Vestaboard view pills (Yarbo / Powerwall / Lymow / ALL) sit on the **Vestaboard Note** card so they are not mixed with the module tabs.
- The Yarbo name under the title only appears on the Yarbo page.

## [2.0.10] - 2026-09-13

### Added
- Header **Note** pills to switch the Vestaboard live view (Yarbo, Powerwall, Lymow, ALL) without opening Settings.
- PaperMono **NOTE** page for the same Vestaboard view (YARBO / WALL / LYMOW / ALL). Reflash PaperMono to **0.1.3-beta**.

### Changed
- Vestaboard Powerwall, Lymow, and ALL views no longer require those dashboards to be enabled.

## [2.0.9] - 2026-09-13

### Added
- Lymow **Progress** on the web card, and mowing **%** on the Vestaboard **STATE** row while a job is running.
- Vestaboard live module **Yarbo + Powerwall + Lymow batteries**: three rows of `%` with a colour chip on each.

### Changed
- Lymow card no longer shows the Camera up / signed in / IP hint; Battery, State, Progress, Charging, and Camera stay on the stats row.
- Vestaboard Lymow page is **LYMOW 99%**, **STATE WAIT** (or **STATE 42%** while mowing), **CHARGING YES/NO**. Colour chip stays on row 0.

### Fixed
- Lymow mowing percent was up to a minute late because the MQTT listener only wrote state after a 70s wait. It now stays connected and writes each status message as it arrives, and asks the mower for a refresh about every 15 seconds.

## [2.0.8] - 2026-09-13

### Fixed
- Lymow Sign in with region **Auto** no longer fails with `'auto'`. Settings can stay on Auto; the resolved AWS region (e.g. `eu-west-1`) is kept for MQTT.

## [2.0.7] - 2026-09-13

### Added
- Lymow MQTT libraries install themselves on the Pi when missing (`python3 -m pip install --break-system-packages paho-mqtt websocket-client`), on **Panel updates** and again when you **Sign in / Test Lymow**.

## [2.0.6] - 2026-09-13

### Fixed
- Lymow battery: install `websocket-client` with paho (required for AWS IoT websockets), register as a connected app, and fall back to the IoT device shadow over HTTPS if MQTT is quiet.
- Powerwall Vestaboard colour chip uses the same battery scale as Yarbo (green ≥60%, yellow ≥40%, orange ≥20%, red below).

## [2.0.5] - 2026-09-13

### Fixed
- Lymow battery/state after sign-in: subscribe once MQTT is actually connected, send the app’s read-only status query, wait long enough for a heartbeat, and keep a background MQTT listener. Missing `paho-mqtt` is shown on the card instead of a silent dash.

## [2.0.4] - 2026-09-13

### Added
- Lymow **app login** in Settings (email, password, region) for battery and work status. Unofficial; protocol notes from ha-lymow. No start/dock/pause from the panel.
- Lymow card: battery, state, charging, camera, plus **Stills** / **Stream**.

### Fixed
- Vestaboard Lymow page no longer clips **CAMERA** with the colour chip. Layout is **LYMOW 87%**, work state, **CAM UP/DOWN**.

## [2.0.3] - 2026-09-13

### Fixed
- Lymow camera: Settings is **IP only** (not a full RTSP URL). The dashboard shows JPEG stills about every 2–3 seconds with the ffmpeg error if a frame fails, instead of a broken MJPEG image.
- Settings → E-paper companions: large **PaperMono / Paper Colour** cards, Colour mockups, and **Flash Paper Colour firmware** so the Colour path is obvious. Colour setup screen on the tablet says Paper Colour (`0.2.1-color`).

## [2.0.2] - 2026-09-13

### Added
- Settings → **E-paper companions** lets you pick **PaperMono** or **Paper Colour**, then flash the matching firmware over USB (same Wi-Fi CFG as PaperMono).

### Changed
- Paired tablets store hardware kind. Compact status and firmware download use that kind so Paper Colour keeps `0.2.0-color` instead of the grayscale binary.

## [2.0.1] - 2026-09-13

### Fixed
- Powerwall Vestaboard: colour chip no longer eats the last character (`89%` and `OFFLINE` stay whole). Label is **POWERWALL**. Solar, draw, and grid show **watts** on the Note and the web card.
- Late Powerwall polls keep the last good reading instead of posting OFFLINE and tripping a false **Vestaboard app** hold.
- Vestaboard GET lag after our own write is not treated as an app message (recent hashes + 30s settle). Dashboard button is **Resume previous status**.

### Changed
- Powerwall Note updates: battery % at most every 2 minutes; solar and draw at most every 5 minutes.

## [2.0.0] - 2026-09-13

### Added
- **Modules:** header switcher for Yarbo, Tesla Powerwall, and Lymow. Enable them in Settings. Vestaboard shows one **live** module (Quiet hours and Vestaboard-app hold unchanged).
- **Tesla Powerwall:** house draw, solar, and battery % via **Tesla Fleet cloud** (setup in Settings and `docs/powerwall.md`) or optional local Gateway.
- **Lymow camera:** LAN RTSP (default `rtsp://192.168.40.154:10022/h264ESVideoTest`), same stream as Homebridge CameraUI.
- **Paper Colour** firmware tree (`firmware/papercolor/`, `docs/papercolor.md`) for the no-touch M5Stack PaperColor: A/B pages, C sleep.

## [1.3.53] - 2026-09-10

### Fixed
- Vestaboard dashboard preview now shows **white** and **violet** flaps (the smiley eyes were blank/black). Quiet hours colour chips include those two as well.

## [1.3.52] - 2026-09-10

### Added
- Vestaboard pauses Yarbo status when you write from the Vestaboard app: **one hour** during the day, or **until Quiet hours end** if that window is on (including a custom message already on the board). The dashboard preview shows the physical Note and **Resume Yarbo status** takes the panel back immediately.

### Changed
- README and Vestaboard docs use a clearer Note mockup (idle, 96%, READY).

## [1.3.51] - 2026-09-08

### Changed
- Work Plans live status is a compact card (Running / Paused / Idle, progress bar, remaining area) instead of a debug line with MQTT field names.

## [1.3.50] - 2026-09-08

### Fixed
- Vestaboard **WORK DONE** now uses the same Progress Ratio as the Yarbo app: **actual cleaned area ÷ plan total** (`actualCleanArea / totalCleanArea`). v1.3.49 used planned-path `finishCleanArea`, which read a few points high (85% on the Note vs 81.6% in the app). The Note still rounds to a whole number (82%); Work Plans **Plan activity** shows one decimal.

## [1.3.49] - 2026-09-08

### Fixed
- Vestaboard **WORK DONE n%** now uses live **plan_feedback** (finished area ÷ total area), not DeviceMSG. v1.3.47–1.3.48 kept **MOWER PRO** while mowing because this firmware never puts work-plan percent on the status snapshot. Work Plans **Plan activity** shows the same percent.

## [1.3.48] - 2026-09-08

### Fixed
- Vestaboard **WORK DONE n%** now looks for plan progress anywhere in DeviceMSG (not only `StateMSG.percent`). v1.3.47 kept **MOWER PRO** when this firmware omitted that one field. Work Plans **Plan activity** shows the percent and which field it came from.

## [1.3.47] - 2026-09-08

### Changed
- Vestaboard **MOWING** (and blowing) shows **WORK DONE** plus whole-number plan percent complete on the bottom row when the robot publishes it, instead of the attached module. Progress-only Note writes are limited to once every 2 minutes so the flaps do not chatter.

## [1.3.46] - 2026-09-07

### Fixed
- **Vestaboard Quiet hours** now end at 07:00 in your local timezone, not UTC. The background watcher uses that clock with no browser open, so the Note returns to live Yarbo status at the end of the window (the 07:50 screenshot was still in quiet hours because PHP was on UTC).

## [1.3.45] - 2026-09-04

### Changed
- Vestaboard **MOWING** now has a green tile after the word so the working state is easier to read at a glance.

## [1.3.44] - 2026-09-04

### Fixed
- **Vestaboard Quiet hours** now restore live Yarbo status when the window ends even if no browser tab is open. Overnight the robot is often asleep, so the watcher used to skip the morning write and wait for the dashboard. It now keeps last night’s live layout and posts that (or fresh telemetry) as soon as quiet hours end.

## [1.3.43] - 2026-09-03

### Fixed
- **Vestaboard Quiet hours** now posts live Yarbo status as soon as the window ends, even if the robot sat still all night (same layout as before quiet). Previously the Note stayed on the night message until telemetry changed.

## [1.3.42] - 2026-09-03

### Added
- **Vestaboard Quiet hours** in Settings: start/end on this host’s clock, plus a 3×15 editor for letters and colour chips. At the start of the window the Note shows that message once (no overnight flapping); live Yarbo status resumes at the end.

## [1.3.41] - 2026-09-02

### Added
- **PaperMono extra pages** (firmware **0.1.2-beta**): hardware keys cycle **Home → Status → Health → Plans**. Status and Health match the web cards. Plans lists saved work plans; tap a row then **START** (same MQTT start as the web panel). Stop / Dock / Pause / Lights stay on Home. Reflash the tablet after the panel update.

## [1.3.40] - 2026-09-02

### Changed
- **Robot name is set in Settings**, next to the serial, and that is what shows under the panel title and on PaperMono. MQTT/cloud often publish the serial itself (`24460102…`), so that is no longer used as a nickname.

## [1.3.39] - 2026-08-31

### Added
- **App-set mower name** under the panel title (and on PaperMono): MQTT nickname if the robot publishes one, otherwise the cloud `get_devices()` name from the Yarbo app Settings → Name. Cached about 6 hours so status polling does not log into the cloud every 5 seconds. Hidden until a name is known.

## [1.3.38] - 2026-08-31

### Fixed
- **Vestaboard stayed on DOCKING / HEADING HOME after a long charge** (Status Charging: No, battery already 99%): leftover `on_going_recharging` is ignored once the robot is sitting still at 95%+, and wireless pad current/voltage counts as on the dock even when `charging_status` stays 0. Status then shows Full; the Note shows **IDLE** / **CHARGED**.

## [1.3.37] - 2026-08-31

### Changed
- Vestaboard **PAUSED** centres **PLAN HOLD** with yellow tiles on both sides of the bottom row.

### Fixed
- **Vestaboard only updated while a browser tab was open**: a telemetry miss could skip the background writer, and older `php -S` units never started it. The watcher no longer overwrites the Note with OFFLINE on a single miss, ticks about every 8s, and the MQTT agent also pushes `--once` every 15s. Settings → Panel updates rewrites a leftover `php -S` unit to `panel.sh`.

## [1.3.36] - 2026-08-31

### Fixed
- **Vestaboard stayed on DOCKING / HEADING HOME after the robot was already charging**: leftover `on_going_recharging` is ignored once Charging is Yes (same pad rule as Status). The Note then shows **CHARGING** / **ON DOCK**, or **IDLE** / **CHARGED** when Full.

## [1.3.35] - 2026-08-31

### Fixed
- **Start plan and return-to-dock did nothing while manual drive still worked**: the agent waited up to 12s for a robot ack while holding the MQTT lock, so keepalive could not keep `working_state` 1 and idle firmware dropped those jobs. They now send the official payloads immediately and keep the robot awake until planning or docking actually starts.

## [1.3.34] - 2026-08-31

### Changed
- Rain on Status and the Vestaboard matches the Yarbo app slider (20–1000). Readings below 20 always clear. Set the value in **Settings → Rain sensitivity** (blank = 20).
- Vestaboard Settings layout no longer overlaps the token hint, preview caption, or buttons.

## [1.3.33] - 2026-08-30

### Changed
- Status **STATE** shows **Rain** instead of **rain**.

## [1.3.32] - 2026-08-30

### Changed
- Vestaboard rain layout is **IDLE** on the top line, attached head plus **RAIN** and a blue chip on the bottom (no DETECTED).

## [1.3.31] - 2026-08-30

### Changed
- Rain on Status and the Vestaboard follows the wet sensor reading (any value above 0), not only a start-plan rain error. Status shows **Rain** (Wet / Dry) and Connection & Health shows the raw MQTT rain fields.

## [1.3.30] - 2026-08-30

### Fixed
- Status and Vestaboard no longer treat leftover app-awake (`working_state` 1) as mowing while the robot is Full on the charger (for example after a rain-blocked plan is cancelled).

### Added
- Vestaboard shows **RAIN** and a blue chip when rain is detected; Status **STATE** is `rain`.

## [1.3.29] - 2026-08-30

### Changed
- Vestaboard no longer shows an error when the Cloud API says that message is already on the Note (HTTP 409).

## [1.3.28] - 2026-08-30

### Changed
- Vestaboard dashboard pushes when the mockup is ahead of the Note, and the watcher reloads after a panel update so it is not stuck on old PHP.

## [1.3.27] - 2026-08-30

### Changed
- Vestaboard dashboard shows **Last written** as how long ago (clock time on hover).
- Vestaboard battery percent matches Status (no longer rounded to 5%).

## [1.3.26] - 2026-08-30

### Added
- Vestaboard dashboard card shows when the Note was last updated.

## [1.3.25] - 2026-08-30

### Fixed
- Vestaboard digits were one code too high (`100%` showed as `200%` on the Note). The panel mockup used the text string, so it looked correct.

## [1.3.24] - 2026-08-30

### Added
- Vestaboard Note can use **Local API** or **Cloud API** (token from the Vestaboard app). Existing Local setups stay on Local.

## [1.3.23] - 2026-08-26

### Added
- Location Map can go full screen (header button or Escape to exit).

## [1.3.22] - 2026-08-26

### Added
- Battery colour next to the percentage: green (≥60% / Full), yellow (≥40%), orange (≥20%), red (low). The Vestaboard Note uses the same scale as a colour chip on the battery line.
- Error state is marked in red on the Status **Error** tile, and with red colour chips on the Vestaboard ERROR/CODE lines.

## [1.3.21] - 2026-08-26

### Changed
- Settings → Vestaboard Note now explains how to get the Local API key, with a link to Vestaboard’s [request form](https://www.vestaboard.com/local-api).

## [1.3.20] - 2026-08-26

### Changed
- Vestaboard dashboard card is flaps only — dropped the “Showing IDLE — same 3×15 layout” caption.

## [1.3.19] - 2026-08-26

### Added
- **Vestaboard Note dashboard section**: when enabled in Settings, the same 3×15 flap layout appears as a main-page card (hide or reorder it like the other sections).

## [1.3.18] - 2026-08-26

### Added
- **Vestaboard Note (optional)**: enable in Settings to push a 3×15 Yarbo status board (mowing / charging / idle / error) over the Local API. Live flap mockup in Settings; a background watcher updates the Note even with no browser open. See `docs/vestaboard.md`.

## [1.3.17] - 2026-08-23

### Fixed
- **Install USB tools looked stuck on “Refreshing USB ports…”**: the port list had already finished; Settings now marks that step done. Onboard Pi UARTs such as `/dev/ttyAMA10` are hidden so they are not mistaken for the PaperMono.

## [1.3.16] - 2026-08-23

### Added
- **Install USB tools** on Settings → PaperMono: installs `pyserial` and `esptool` into the panel’s `.venv` so you do not have to run `pip3` by hand. Missing-tool errors now show as a message, not inside the port dropdown.

## [1.3.15] - 2026-08-23

### Added
- **PaperMono companion (beta)**: flash **[M5Stack PaperMono SKU C153](https://docs.m5stack.com/en/core/PaperMono)** ([shop](https://shop.m5stack.com/products/m5papermono-with-lora-nfc-800x480-3-97-eink-display)) from **Settings**, then use its 480×800 SSD1677 e-paper for battery/state plus Stop, Dock, Pause, and Lights. Not PaperMono-Lite. The panel stays the MQTT brain. Firmware follows the maker’s e-paper rules (full refresh every 10 partials). See `docs/papermono.md`.

## [1.3.14] - 2026-08-22

### Fixed
- **Charging showed Full at 25%**: `BatteryMSG.status >= 3` is not a full-charge flag. Full / 100% is only used when the robot is on the pad and capacity is 95% or more.

## [1.3.13] - 2026-08-20

### Fixed
- **Battery temperature kept disappearing**: idle firmware often answers `battery_cell_temp_msg` with zeros or an empty ack. The agent now keeps the last real cell reading (and does not re-query while idle), and the UI holds that value.

### Added
- Click **Battery Temp** to see each cell’s temperature.

## [1.3.12] - 2026-08-20

### Fixed
- **Controls Stop did nothing useful and asked for confirmation**: it now sends immediately (no dialog). The agent publishes `cmd_vel` 0, hard/soft chassis stop (`dstopp` / `dstop`), then official `stop` / `stop_plan`, without waiting for a robot ack.
- **Manual drive did not move, especially from the dock**: hold-to-drive no longer opens a confirm dialog (that cancelled the pointer hold). A full robot on the pad now disables wireless charge before `cmd_vel`, and Stop no longer leaves a work-hold that starved drive keepalive.

## [1.3.11] - 2026-08-20

### Fixed
- **Status showed 95% and Charging: Yes while the Yarbo app said fully charged 100%**: MQTT `BatteryMSG.capacity` often sits at ~95% on the dock with `charging_status` still set. The panel now shows Full / 100% in that case, matching the official app.

## [1.3.10] - 2026-08-20

### Fixed
- **Battery temperature flashed then went back to a dash**: a later `battery_cell_temp_msg` ack (`{topic, state}` with no temps) was overwriting the real cell reading. The agent now keeps the last payload that actually contains a temperature, and the UI holds that value across empty polls.

## [1.3.9] - 2026-08-20

### Fixed
- **Battery temperature stayed blank on HaLow**: DeviceMSG `BatteryMSG` has capacity, not cell temps. Status now reads `battery_cell_temp_msg` (cached ~30s) without taking the controller.
- **Connection type showed Unknown while HaLow was the live link**: `wlan0: -1` is down, not primary. The panel uses the lowest non-negative `route_priority` (`hg0` → HaLow) and labels WiFi as down.
- **Start plan confirm used the numeric id**: the dialog and toasts now use the plan name (for example “Back to Charger 2”).
- **Delete was a red button on every plan row**: it is behind **Manage…** in a modal, with an in-modal confirm.

## [1.3.8] - 2026-08-20

### Fixed
- **Start plan and return-to-dock still no-op after Controller On / drive worked**: those jobs were sent on a separate work session with incomplete payloads (`start_plan` `{planId}` only, empty `cmd_recharge`). They now run on the live controller session. Start plan sends one `{planId, id, percent}` message; dock sends official `wireless_charging_cmd {cmd: 0}` then `cmd_recharge {cmd: 2}`. The agent waits for the robot ack and the UI shows that result instead of a false “sent” toast.

## [1.3.7] - 2026-08-20

### Fixed
- **Controls showed `Unknown op. Valid: ping, drive, publish, publish_variants`**: that is the PHP fallback MQTT agent, which had stolen port 8765 and did not implement Controller / Lights / Buzzer / telemetry. The panel now replaces that process with the Python agent when python-yarbo is installed. The PHP agent also implements those ops and keeps the robot awake for ~25s after start-plan, so either engine can run a job.

## [1.3.6] - 2026-08-19

### Fixed
- **Status tiles went blank after the 1.3.5 update**: killing leftover agents let a PHP fallback grab port 8765 before the Python agent finished connecting, and the panel hid those telemetry misses as "transient". The Python agent now listens immediately, status falls back when the agent cannot read telemetry, and the first failed poll shows an error instead of empty dashes.
- **Start plan still flashed then idled**: that PHP fallback only wakes twice and has no keepalive, so the job still dropped. Restarting now waits until the Python agent is actually listening.

## [1.3.5] - 2026-08-19

### Fixed
- **Start plan woke the robot then dropped it back to idle**: lights flashed, the panel showed a telemetry timeout, status flipped idle then active, and the plan never ran. Firmware only stays app-awake for about half a second unless something keeps holding it. The agent now keeps `set_working_state` 1 until planning/docking actually starts, then stops poking so the job can run.
- **Status poll fought the start command**: after a failed snapshot the panel opened a second MQTT client against the same broker. Status now stays on the persistent agent, and a brief gap after start/dock is treated as transient instead of a serial-number error.
- **Settings update could keep the old MQTT agent**: leftover `mqtt_agent` processes are stopped before the panel service restarts, so start-plan hold and other agent fixes actually load.

## [1.3.4] - 2026-08-19

### Fixed
- **Start plan and return-to-dock did nothing while manual drive still worked**: those commands need the robot awake (`set_working_state` 1). The quiet work session skipped that wake, so idle firmware dropped `start_plan` / `cmd_recharge`. They now wake once, stop the drive pad latch, and then leave keepalive off so the job can run.
- **Start plan sent two MQTT payloads**: only `planId` is sent (plus `percent` when it is above 0). The extra `id` variant could abort a start. 0% means from the beginning and no longer sends `percent: 0`.

## [1.3.3] - 2026-08-19

### Fixed
- **Heading line on the map stayed fixed**: the green line in front of the robot marker is facing direction. It now follows CombinedOdom yaw (which turns with the robot) instead of RTK compass heading, which often stays at 0 until dual-antenna heading is valid.

## [1.3.2] - 2026-08-19

### Fixed
- **Opening the panel stopped a running job**: the PHP MQTT agent no longer calls `get_controller` on startup, and map/plan reads no longer take the controller role. Watching live status does not interrupt work.
- **Starting a plan from the panel was cancelled if the phone app was open**: start/delete plan and waypoint go now use the persistent agent with a quiet controller hold (no manual wake / idle), so the official app cannot immediately steal the job back.

### Changed
- Pause, resume, stop, and return-to-dock also use a quiet work session instead of waking the robot into manual mode.
- Controls copy: watching does not need the official app closed; commanding still takes over from it.

## [1.3.1] - 2026-08-15

### Fixed
- **Blank panel / “Failed to Fetch” on macOS `php -S`**: auto-starting the MQTT agent no longer blocks the single-threaded PHP built-in server. Existing Pi systemd units that still run `php -S` keep working.
- **Map east–west flip**: local XY conversion now matches the official Yarbo Data SDK (X positive is west, Y positive is north). Reload saved areas after updating.
- **Duplicate / filled pathways**: `get_map` uses the app zone lists once; pathways, sidewalks, and dead-ends are LineStrings; charging points are Points.
- **Installer false success**: Homebrew venvs without pip no longer report `yarbo-data-sdk installed`. Optional Python packages no longer abort the PHP install.

### Changed
- **Start command**: Mac/manual installs should use `./scripts/dev.sh` (runs `scripts/panel.sh`: MQTT agent, then PHP). New systemd units do the same. Existing `php -S` services are unchanged until you re-run `sudo ./scripts/install.sh`.
- **Python venv**: create/repair with `ensurepip` / `--upgrade-deps` so `python-yarbo` can install on macOS.

## [1.3.0] - 2026-07-14

### Safety
- **Manual drive**: when testing the D-pad, use **extreme care**. Clear the area first — keep people, pets, furniture, and obstacles well out of the way. Assume the robot may accelerate or turn immediately while you hold a direction, and be ready to release / hit Stop. Manual control is for open, flat ground only; you are responsible for collision avoidance.

### Fixed
- **Buzzer**: now works via the persistent MQTT agent — official `set_sound_param` + `song_cmd` (`find yarbo`) plus millisecond-timestamped `cmd_buzzer`
- **Manual drive**: D-pad `cmd_vel` now moves the robot (firmware 3.13 ignores string `set_working_state: "manual"`; panel uses wake `state: 1`, `emergency_unlock`, and ~10 Hz `cmd_vel` bursts)
- **Lights sticking on**: sustained lights need app-controller hold + soft wake (`set_working_state=1`); no more connect–disconnect flash-then-off when the agent is running
- **Controller speech spam**: keepalive / lights / drive / buzzer no longer re-run `get_controller` (only explicit Controller On announces)
- **False charging / charge-pad block**: Charging UI and drive warnings use only `StateMSG.charging_status` (`BodyMsg.recharge_state` can false-positive)
- **Local php -S hang / Settings “Load failed”**: status polling pauses while Settings is open; fail-fast on unreachable MQTT
- **Controls feeling dead on php -S**: drive pulses no longer wait on a long controller ack; status polling pauses while driving
- **Agent keepalive / false success**: default agent is `scripts/mqtt_agent.py` (python-yarbo) so lights/drive stay reliable; PHP agent alone could look “ok” after the broker drop
- **Empty MQTT payloads**: PHP encodes empty payloads as JSON `{}` (matches python-yarbo / HA)
- **MQTT agent spawn cwd**: auto-started agent now `cd`s to the project root so `config.php` resolves

### Added
- **Persistent MQTT agent** (`scripts/mqtt_agent.py` / `mqtt_agent.php`, `./scripts/dev.sh`) — long-lived broker session for controller, lights, buzzer, and drive
- **Controller On/Off tile** (Controls + Manual Drive) — explicit app-controller hold with soft keepalive
- **Controller gate** — lights / buzzer / pause / dock / drive pad require Connected controller
- **`power_fault` awareness** — status Error line and drive banner when firmware reports a power fault that may lock chassis/audio

### Changed
- **Local controls** aligned with [python-yarbo](https://github.com/markus-lassfolk/python-yarbo) / [home-assistant-yarbo](https://github.com/markus-lassfolk/home-assistant-yarbo)
- Prefer `./scripts/dev.sh` for local development (agent + panel); hard-refresh the browser and close the official Yarbo app while testing controls
- Status prefers the MQTT agent so polling does not open competing MQTT clients
- Lights tile tracks agent desired state (firmware LED telemetry is often unreliable)

## [1.2.0] - 2026-07-09

### Added
- **Test local connection** in Settings: step-by-step diagnostics (TCP port 1883, MQTT connect, robot telemetry, cloud SDK)
- **Cloud login test**: Test cloud connection now performs a real Yarbo account login when credentials are saved

### Fixed
- **Cloud SDK detection**: installs `yarbo-data-sdk` into a project `.venv` so the panel always uses the same Python interpreter under systemd
- **Cloud bridge environment**: PHP passes `HOME` and `PATH` when spawning the Python bridge (matches update script behaviour)

### Changed
- **Connection errors**: dashboard and diagnostics distinguish MQTT connect failures from robot-not-responding (serial/wake) cases
- **Telemetry timeout**: increased from 3s to 6s on the status endpoint

## [1.1.9] - 2026-07-09

### Fixed
- **Update-available UI**: green Panel updates section, View release notes button, and settings badge now stay in sync; opening Settings no longer clears update UI on a failed re-check
- **Connection errors**: telemetry timeout (504) and MQTT errors now use the same friendly message on server and client

### Changed
- **View release notes button**: always visible in Settings; shows installed version notes when up to date, or pending update notes when an update is available
- **Asset cache busting**: `app.js` and `style.css` load with a version query string so browsers pick up updates after `git pull`

## [1.1.8] - 2026-07-09

### Fixed
- **Update changelog in Settings**: release notes appear inline when checking for updates; Panel updates section moves to the top with a stronger green highlight when an update is available
- **Remote changelog loading**: improved git access for release notes on the Pi (`safe.directory`, branch-aware remote ref, fallback when version compare finds no entries)

### Changed
- **View release notes button**: opens a read-only popup with changelog details when an update is available

## [1.1.7] - 2026-07-09

### Added
- **Hide dashboard sections**: Settings → Appearance checkboxes to show/hide panel sections (saved in browser)
- **Update changelog preview**: confirmation popup before installing an update, showing release notes from `CHANGELOG.md`

### Changed
- **Settings update highlight**: when an update is available, the Panel updates section is highlighted with a callout banner (matches the badge on the Settings button)
- **Reset dashboard layout**: restores default section order and visibility

## [1.1.6] - 2026-07-09

### Changed
- **Header**: removed "Local MQTT control" subtitle from the top of the panel

### Fixed
- **MQTT connection errors**: raw broker errors (e.g. "Connection refused") are now shown as plain-language guidance pointing users to Settings → Connection (broker IP, robot powered on, same network)

## [1.1.5] - 2026-07-09

### Added
- **Settings update badge**: green dot on the Settings button when a panel update is available (checked automatically on page load)
- **Lights control state**: tile icon and label reflect on/off (`💡` On / `🔅` Off), synced from robot telemetry when available
- **Reorderable dashboard sections**: drag ⋮⋮ handles to reorder cards; order saved in browser `localStorage`
- **Light / dark / auto themes**: Settings → Appearance (auto follows system colour scheme)
- **Compact control tiles**: icon-style controls with lights toggle, pause/resume from telemetry, and smaller footprint

### Fixed
- **Map zones panel in day mode**: zone list background now follows the active theme instead of staying dark
- **Settings update hang**: panel update polling now uses fetch timeouts, remembers restart progress, and reloads when the target git commit is detected (fixes "Waiting for panel to restart" stuck after a successful update)

## [1.1.4] - 2026-07-06

### Added
- **Map center button**: Leaflet control to recenter on the robot's live GPS fix
- **Map persistence**: loaded mowing areas and map viewport restore after page refresh (browser `localStorage`)
- **Map zones inspector**: per-zone visibility toggles, GeoJSON export, and per-zone **Edit** shortcut
- **Map load indicator**: spinner and progress bar overlay while saved areas fetch from the robot
- **Draft map editor**: drag vertices to adjust boundaries; draft syncs back to the map view when editing stops; **Save to robot** remains disabled until write commands are verified
- **Map MQTT discovery**: `scripts/capture_map_mqtt.php` to log traffic while saving in the Yarbo app; `discover_map.php --probe-writes` for safe write-command probes
- **`YarboGeo::gpsToLocal()`**: inverse coordinate helper for a future map encode path

### Fixed
- **Edit map button styling**: toggle no longer strips the base `btn` class (which caused native browser button chrome)
- **Panel update "already running"**: PHP no longer creates the update lock before `update.sh` starts; stale locks clear when progress is no longer active

## [1.1.3] - 2026-07-06

### Fixed
- **Saved mowing areas**: decode base64+zlib `get_map` payloads from MQTT; support Yarbo app map format (`areas` / `pathways` with per-zone `ref` and `range` points)
- **Map MQTT reliability**: batch `get_map` + `read_gps_ref` on one connection with retries (fixes empty map loads when sequential commands timed out)
- **Cloud map reads**: `cloud_bridge.py` follows yarbo-data-sdk v0.2 MQTT lifecycle; cloud payloads normalized like local feedback envelopes

## [1.1.2] - 2026-07-02

### Fixed
- **Settings panel update "Load failed"**: updates now run in the background so the service restart no longer drops the HTTP response; the UI polls until the panel is back and reloads automatically

## [1.1.1] - 2026-07-02

### Fixed
- **Cloud SDK install on fresh Pi/Linux**: installer and `update.sh` now install `yarbo-data-sdk` reliably on Debian/Python 3.13+ (auto `python3-pip`, `--break-system-packages` when needed, correct `yarbo_robot_sdk` import detection)

### Added
- **Panel updates**: Settings UI to check for and install updates from GitHub; `scripts/update.sh` CLI; passwordless `systemctl restart yarbo-panel` when installed with `sudo ./scripts/install.sh`

## [1.1.0] - 2026-07-02

### Added
- **One-command installer** (`scripts/install.sh`): Composer setup, `config.php`, `data/`, optional `yarbo-data-sdk`
- **`sudo ./scripts/install.sh --deps`**: apt packages on Debian/Pi, plus automatic **systemd** service (`yarbo-panel`) enabled on boot
- **Optional cloud reads** for saved maps/plans (`scripts/cloud_bridge.py`, `/api/cloud.php`) via Yarbo Data SDK
- **Web Settings** for broker IP, serial, and optional cloud credentials (no `config.php` editing required)
- **WiFi diagnostics** from `get_connect_wifi_name` (network name, signal %, security, IP)
- **Work plans** and **named waypoints** UI with local/cloud data source selectors
- **Head controls** card (mower blade height/speed, snow chute angle)
- **Map pipeline** improvements: `read_gps_ref`, local→GPS conversion (`YarboGeo`), zone GeoJSON extraction
- **Dual MQTT payload** compatibility for pause/stop/dock/start_plan (`YarboCommands`)
- Richer plan activity fields from `StateMSG`

### Changed
- **README** restructured for hybrid local-first + optional cloud; Pi quick-start is 2 commands with web Settings (no manual `config.php` editing)
- **Screenshots** refreshed with fictional demo data (no personal location/network details)
- Settings modal scrollable layout for connection, cloud, and panel updates sections

### Fixed
- Toast notifications appearing behind the Settings modal
- Map API JSON parse errors on Safari when MQTT payloads contained invalid UTF-8 sequences

## [1.0.0] - 2026-07-01

### Added
- Initial release: local MQTT control panel for Yarbo robots
- Status, drive, pause/stop/dock, work plans, waypoints, cameras (experimental), GPS map

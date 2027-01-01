# Home (Matter)

Optional module: control **Matter** lights, plugs, switches, and heaters from this panel, and show Matter climate / contact sensors (temperature, humidity, open/closed) plus plug **watts** when the device reports Electrical Power Measurement. Pair with a code from the **Hue app**, **Apple Home**, or the device itself. This is **not** a clone of the Home app.

A **Hisense TV** that is already in Apple Home does not share a Matter pairing code. On Home, open **⚙️**, then **Look for TV** or type the set’s IP and tap **Add TV** (panel **5.0.255+** saves that IP even when the set is off or not yet discoverable — pairing finishes later when it answers). Firmware 9 only accepts the VIDAA app certificate, which this panel sends. If the set shows a code, open the gear, tap **Show code** once, and enter that code under Hisense TV IP before it disappears. On and Off use that saved login. The TV appears as its own row with On/Off, the input names the set reports (Home, Apple TV, and so on), and volume − / +, a level slider, and Mute while the set is on. The row reads the set’s own power and input, so it still updates when the remote or Apple Home turns it on or changes the input. If the set returns the input list but skips power state (common on Live TV), the panel treats that as on so On/Off still work. Automations can use **turns on** and **turns off** for that, and Then can turn it on to a chosen input and turn it off after a timer. While the set still answers on the LAN, the panel polls it every few minutes so the MAC stays fresh for Wake-on-LAN; On after a deep sleep sends several magic packets (subnet + broadcast) and waits longer for MQTT to come back. On the TV, turn **Active Standby** on, and leave **Wake on LAN** (and **Wake on Wireless Network** if it is on Wi‑Fi) enabled. Avoid Eco / deep-sleep modes that power the network interface off entirely — no MQTT keep-alive can wake a NIC that is fully powered down. Ethernet is more reliable for Wake-on-LAN than Wi‑Fi. An **IKEA Bilresa** button is paired with **Turn On Pairing Mode** in Apple Home (not the printed QR). It does not appear in a room. In Automations it is a When: pressed, double pressed, or held, and a different gesture on the same chip can stop the automation.

**Shelly** relays and plugs are separate from Matter. On Home **⚙️**, enter the Shelly web username and password if the devices ask for one, then **Look for devices** or **Add IP**. Gen1 uses the local `/relay` API. Newer Plus/Pro devices use RPC and digest login (`admin` plus that password). Each relay channel is its own Home row. Dimmers, roller shutters, and sensors are listed as seen but not controlled yet. Login lives in `data/shelly.json`.

**HTTP switch** replaces the Homebridge HTTP-SWITCH plugin. On Home **⚙️**, save a name, on URL, and off URL. The default type is **Stateful**: add a status URL, and an optional pattern (blank means the body is exactly `1`). Your Inveo relays use type **Toggle**: `http://IP/stat.php?on=1` and `off=1`, username `admin`, and **Send login immediately** left off so the panel waits for the device’s Basic challenge. **Fill Inveo URLs** writes those addresses from the IP and switches the type to Toggle. Switches live in `data/http-switches.json`.

**Somfy TaHoma** (local Overkiz on the TaHoma switch) is separate from Matter and UniFi. On Home **⚙️**, enter the gateway PIN from the sticker (or the optional host / IP), paste a **Developer Mode** token created in the TaHoma app (Settings → Advanced → Developer Mode), and tap **Load covers**. Roller shutters, awnings, screens, and similar covers appear as Home tiles with Open / Close / Stop. Motors that support `setClosure` also get a % open slider (Overkiz closure 0 = open, 100 = closed; the tile shows open %). RTS remotes without position feedback still get Open / Close / Stop. Credentials live in `data/tahoma.json` on the Pi.

Not affiliated with Apple, Signify/Philips Hue, or the Connectivity Standards Alliance.

## What it can do

- Add any Matter device that is already on your LAN (Wi-Fi / Ethernet / Thread via an existing border router such as a HomePod or Apple TV).
- **Philips Hue:** pair the **Hue Bridge** once (Hue app → Settings → Smart Home → Matter). Zigbee Hue bulbs then appear as Matter light rows (one pairing, many lights). Tap **⚙️** on the Home card to rename a light, **Hide** it on this panel, or **Remove** (unpairs a standalone Matter device, or the whole Hue Bridge). Hidden lights stay off the dashboard until you open ⚙️ again.
- White-ambiance Hue bulbs show **brightness** (blue slider) and **colour temperature** (amber slider, warm to cool). Full-colour bulbs keep a colour picker. Named heaters such as **Mill Wi-Fi Panel Heater Gen4** stay heaters (On/Off and setpoint, no colour picker) even when Matter advertises them as lights. Tap the room temperature (or a UniFi climate sensor status) for **climate history** — 30‑minute samples kept for 1 year, with date range and daily charts (humidity only when the device reports it). Apple Home On/Off and temperature already update the tiles; taps on this page write Thermostat **Heat** (not Auto/Cool — these heaters do not cool) and then the occupied-heating temperature. After a panel update, Settings → Panel updates restarts the Matter agent so commands go out on their own websocket (not behind the Hue listen dump). Apple Home / Hue app On/Off, brightness, and colour are **read** from the Hue Bridge every few seconds on a separate poll socket (Hue often does not push those Matter events). That poll does not wait for the listen dump, and it pauses while a website click is in flight so panel On/Off still reaches the lamp. The Home tiles then follow both directions. The Home page applies On/Off immediately when you tap a row or On/Off; the 3-second Home refresh yields while that command runs so the single-threaded panel can send it.
- **Rooms:** tap **⚙️**, add a room, then put lights in it. While ⚙️ is open the 3-second Home refresh pauses so room changes and On/Off are not blocked. Rooms, groups, and scenes live in `data/home.json` on this Pi (not Apple Home). The panel keeps `data/home.json.bak` and dated copies under `data/home-backups/` so an empty save cannot wipe hours of grouping. If Home ever shows one ungrouped list, refresh after a Panel update — it will put the last good rooms and scenes back when a backup is there. Tap ⚙️ **Download backup** to keep a JSON file on this computer (names, rooms, groups, scenes, HOUSE buttons, automations, and saved Vestaboard date messages). **Restore from file** replaces those on the Pi; Matter pairing stays. The file does not include Vestaboard keys. After a blank SD, **Restore stable IDs only** uses that same JSON but keeps UniFi (and other non-Matter) ids and drops Hue/IKEA `node:endpoint` rows that would become ghosts until you re-pair. Drag the **⋮⋮** handle to reorder rooms, groups, and lights. The room row controls every light in it; tap **+** to see the individual lights. Inside a room you can add a **group** (for example Spots) with its own name, on/off, and brightness. Rooms and groups are this panel’s grouping — not Apple Home or Hue rooms. Room and group On/Off skip UniFi sensors, cameras, and Access doors (those are not toggles).
- Pairing (**Add device**) is behind **⚙️**. Each section there, and each section on **Settings**, stays closed until you tap its heading.
- **Automations:** tap **Automations** on the Home card. On a wide screen the device tray stays in a sticky column beside When / Only if / Then; on a phone it stays below. Drag a When (Time, Sunset, a door or sensor, including **open for 5 minutes**, or **Powerwall** battery / export / solar / load) and a Then (light, scene, heater setpoint, Unlock). Access door / door-position Whens follow the controller door-position sensor (remotes and push buttons count); they do not use unlock activity or the Doors-tile Last change stamp. Drop more than one When and pick **All (and)** for “room below 18° and battery above 50% and export above 500W”. **Trigger delay** (1–5 minutes) waits until that stays true, then runs Then; if it drops, the wait starts over. **Only if** can be a clock window, **Sunset / sunrise**, Powerwall, or another device — use **Copy from When** / **Copy from Then** to seed those chips, then edit them. UniFi cameras can When / Only if on **person / vehicle / animal / package / line crossing** (Protect Integration events). Yarbo can When / Only if on **Error / OK / Rain / Dry** (Rain matches Status); use When Rain → Dock to send it home when wet. Automation Start plan is blocked while rain is detected. When Vestaboard **Night hours** is on, Automations can When / Only if on **Night door/window open** (fires when the Note starts showing an open alert); the chip hides if Night hours is off, and existing rules stay dormant until Night hours is on again. **After Then** can turn lights off on a timer, or **Resume previous state** (on/off, brightness, colour) after a timer or when When stops. **Copy** starts a new automation from an existing one so you can change the When or Then. The name follows those chips unless you type your own. The Add list is grouped by type, then room (Powerwall, lights, sensors, doors, scenes, …). Each chip shows the product (UniFi Floodlight, USP Sensor, Hue, Mill heater) so names do not need the room in brackets. Rules keep running after you close the browser; `panel.sh` starts `scripts/home_automations.php`. Clock and sun use the **panel OS timezone** (the same clock as the rest of the Pi). Set **latitude/longitude** under **Settings → Home → Location** (or **Use this panel** for the Pi’s public IP / timezone / last Yarbo GPS) — not this browser’s GPS (HTTP pages cannot share it). That same saved location drives Vestaboard Weather and adaptive lighting. Heater On/Off and setpoint from the Home card wait long enough for Matter (not the old 25-second abort).
- **Panel scenes:** pick which lights and UniFi relay outputs belong to a scene and set on/off, brightness, and colour. Relays and Protect floodlights are on/off only. White lights can tick **Time of day** so colour temperature follows sunrise to sunset (warm at night, cooler in the day) while the scene is on — like Apple Adaptive Lighting. Off lights keep the tick but are not woken by colour updates; they follow again when turned on. Automations can set the same Then on a light. **Use devices that are on** snapshots only the members that are currently on. Tap a saved scene to edit it. These are not Apple Home scenes or Hue app scenes.
- Assign up to eight lights or panel scenes to a PaperMono **HOUSE** page. Drag assigned rows to set button order (top is first). A scene button fills when that scene is active; tap again to turn those lights off.
- Open/close sensors can be marked **Door** or **Window** on Home ⚙️. That chooses 🚪 or 🪟 on the room heading when one is open, on the device row, and on the PaperMono **ACCESS** page (lockable Access doors stay doors). ACCESS lists the lockable doors and contacts that are on Home (not hidden) on one shrinking grid — including Matter contact sensors (Boolean State) and UniFi Protect / Access contacts. Tap a lockable door to unlock. Controllable doors have a thick border.
- **Matter sensors** (IKEA VINDSTYRKA-style climate, PARASOLL-style contacts, Occupancy / motion sensors, and similar) appear even when they have no On/Off cluster. Climate readings feed the same **1‑year / 30‑minute** history charts as UniFi. **Contact** sensors use the same open/closed workflows as UniFi door/window sensors (room 🚪/🪟, Door/Window assign, ACCESS, Automations opens/closes). **Motion / occupancy** sensors set `has_motion` like UniFi PIR — room 👤 when detecting, Automations When **motion** / **no motion for**. **Plugs** with Electrical Power Measurement (IKEA **GRILLPLATS** — Matter replacement for TRETAKT/INSPELNING — and similar) show live **W · V · A** next to On/Off. GRILLPLATS reports metering on a sibling Electrical Sensor endpoint; the panel merges that onto the plug tile.
- **Plug motor mode** (Home ⚙️, next to auto-off): only shown on plugs that report watts. Set a watt threshold; Off from the website, automations, or plug auto-off is **queued** while draw is at or above that level, then applied when load drops — so you can tap Off (or let an automation fire) without waiting for the compressor to idle. The tile shows **Cancel off** while queued. Apple Home talks to the plug directly, so an Off under load is turned **back on** until a queued Off can finish. Automations can When / Only-if on **watts / volts / amps above or below**.

## What it cannot do

- Read Apple Home’s accessory list, rooms, or scenes.
- Run Hue entertainment / gradient extras or Hue app scenes.
- Commission a factory-new Thread device over Bluetooth from the Pi (no Thread radio on the Pi). Share from Apple Home or pair a device that is already on the network.

## Raspberry Pi setup

You do **not** need a terminal. On a Pi panel:

1. Open **Settings → Panel updates** and install the latest version (this pulls Docker and starts python-matter-server).
2. Turn on **Settings → Modules → Home**.
3. If the Home dashboard still says the Matter server is not running, tap **Set up Matter server** (also in Settings → Home). The first download can take a few minutes.

The panel talks to [python-matter-server](https://github.com/home-assistant-libs/python-matter-server) on port **5580** via `scripts/matter_agent.py`. Storage is `data/matter-server/`. Fresh installs with `sudo ./scripts/install.sh` do the same setup.

### Optional Homebridge

If you still want [Homebridge](https://homebridge.io) plugins or its Config UI next to this panel, open **Settings → Home → Install Homebridge**. On a Pi that installs the official apt package and starts the service (Config UI on port **8581**). When it is ready, **Open Homebridge** appears in that Settings section (not on the Home card). **Config UI address** defaults to this same host on port 8581; set a full URL there if you reach Homebridge via another hostname or subdomain.

After install, Settings shows a compact **status** block from local checks only (no Config UI password):

- **Service** — `systemctl is-active homebridge`, plus a note if the UI port is down while the service is active (or the reverse).
- **Versions** — Homebridge, Config UI, and Node from package metadata / the Node binary on disk.
- **Package** — whether `apt-cache policy homebridge` reports a newer candidate than Installed.

**Update Homebridge** runs `apt-get install -y homebridge` via the same passwordless wrapper as install (soft-fails with a status file if root is missing). Plugin-by-plugin updates stay in **Open Homebridge**.

**Update Node.js** (same Settings → Home section) runs Homebridge’s supported `hb-service update-node` from the panel when the Config UI cannot update Node itself. On 32-bit Raspberry Pi OS it pins to Node **22** (Node 24+ has no 32-bit ARM builds). The update can take a few minutes and restarts Homebridge when finished.

**Link Matter to this panel** (checkbox on install, or **Link Matter** after install) enables Homebridge’s Matter bridge and commissions it directly into this panel’s Matter fabric — no Apple Home hop. Only plugins that explicitly support Matter expose accessories that way; classic HAP-only plugins stay in Homebridge / Apple Home. A fresh install may pair an empty bridge until you add Matter-capable plugins — that does **not** clear your rooms, TVs, or saved location. Before linking, the panel copies `home.json`, automations (GPS), the device cache, Hisense/TaHoma settings, and Matter fabric JSON into `data/home-pre-matter-link/`. Link Matter waits for the Matter server already running — it does **not** recreate the Docker container mid-link (that race could leave **disk 0 files**). Install still succeeds if the Matter link soft-fails; tap **Link Matter** to retry. Open Homebridge Config UI once before Link Matter so `config.json` already exists (the panel will not invent a blank Homebridge config).

If Home says **disk 0 files** / no Matter devices after a link or container recreate: tap ⚙️ → **Set up Matter server** (panel **5.0.254+** restores `chip.json` from `home-pre-matter-link/latest-matter-server`, `matter-server-pre-recreate`, or `chip.json.backup` when the folder is empty). Rooms/names may still be in `home.json` or **Restore from file**. Do **not** re-pair the Hue Bridge until you check those files.

On a Mac, Matter pairing is optional and needs Docker Desktop; use the Pi for day-to-day Home.

### Pairing tips

- Hue Bridge: Matter code from the Hue app. Do **not** also share the same bridge from Apple Home (fabric slots are limited; Apple already uses two).
- Already in Apple Home (IKEA plugs, sensors, …): accessory → **Turn On Pairing Mode** → paste the ~5-minute code into **Add device** (the printed QR is not reused). **Look for devices** only finds Hue lights on a Bridge you already paired — it will not find a new IKEA plug.
- Other Matter devices: code or `MT:…` QR text from the vendor app.
- Matter server must show as running on the Home card (Settings → Home → **Set up Matter server** if needed). Thread plugs need a HomePod / Apple TV online as the border router.
- **Add device** (panel **4.0.330+**) runs pairing in the background and polls status, so remote access through Cloudflare no longer ends in **gateway 524** while Matter is still discovering. Stay on the page until it finishes or shows a Matter error. Panel **4.0.364+** keeps going when the browser would have shown **Fetch is aborted** during the start.
- **Look for devices** (panel **5.0.145+**) also runs in the background and polls, so Funnel/Tesla no longer hit **gateway 524** while the Hue Bridge is interviewed. Home shows `agent v…` and `Hue Bridge unavailable` on the status line. Panel **5.0.152+** / Matter agent **v141**: if Hue is stuck, **Look for devices** stop/starts Matter, then keeps a passive subscribe watch for ~8 minutes (status: waiting for Hue subscribe). Leave Home open. If it is still Unavailable after that, power-cycle the Hue Bridge (unplug ~10s). Do not pair the Hue Bridge again.
- Settings → Updates **Hue Matter diag** (panel **5.0.153+** / Matter agent **v142**) prints agent/runtime, Pi LAN subnets, Hue node IPs, and mDNS/Thread hints so you can see whether the Bridge is off-subnet or stuck without a live subscription.
- If diag shows **two Hue Bridge nodes** (one available, one not) after a power cut, panel **5.0.172+** / Matter agent **v160** redirects light taps onto the live Bridge node automatically (node id only). Or tap **Use live Hue Bridge** once to remap dead Bridge node ids onto the live node. It does **not** rematch rooms by light name any more — that path rewrote plugs/vacuums. Do not pair the Bridge again. Panel **5.0.196+** / Matter agent **v183** recovers Hue after a dual Bridge, rematches taps by live name (never onto root/proxy endpoints like `13:2`; Fly Killer plugs rematch even when Hue still types the child as a light), repairs Hue plugs like Fly Killer / GRILLPLATS on Home refresh (no brightness/colour; name/product `plug` wins over a light device type), keeps Spot On/Off to one CHIP try under PHP’s 12s cut-off (and serializes rapid multi-light taps per Hue Bridge so they do not stack CHIP timeouts), escalates repeated Bridged-child timeouts to full Hue ready, prefers PartsList children over same-name alts, and pokes a short Hue interview on POLL when Bridged children still time out while listening looks healthy.
- Panel **5.0.200+** / Matter agent **v187**: renaming lights and moving them into rooms/groups stays on disk — PHP and the Matter agent share a `home.json.lock`, rematch keeps the device’s room/name/group when endpoints move (and will not move a live id until disk meta follows), Manage waits for in-flight meta saves before refresh, and a richer `home.json.bak` no longer overwrites live assigns while a small home is still being organized. Hue plugs (Fly Killer / Fountain / GRILLPLATS) stay On/Off-only; rematch refuses to land one Home device on another’s endpoint (Fountain vs Pond Wall Light).
- Panel **5.0.201+** / Matter agent **v188**: hide/unhide uses the same `home.json` lock, and refresh repairs orphaned hidden ids onto the rematched live id so hidden devices do not reappear. Large scenes / room / group commands skip the per-device Matter version ping, pace Hue taps (~120ms) with one busy/timeout retry, and treat majority success as ok with a soft warning instead of failing the whole scene.
- Panel **5.0.202+**: sensor-driven automations and big scenes overlap Matter HTTP commands (the Hue Bridge gate still serializes Bridged children safely). Multiple rules that fire in the same second share one overlapped Then wave, and adaptive colour does not run on ticks that just fired lights — so walking room-to-room no longer waits out a long single-file queue.
- Panel **5.0.203+** / Matter agent **v189**: hidden devices stay hidden after Update/rematch (including ungrouped rows), bak can restore an empty `hidden` list, and Manage → Ungrouped has **Hide all**.
- Panel **5.0.204+** / Matter agent **v190**: large scenes (20+ Hue lights) run as one Matter `commands` job with a shared Bridge deadline and a 120s browser wait, so you no longer get **The panel is busy** while the last bulbs are still catching up.
- Panel **5.0.205+**: Hue dimmer / tap dial remotes stay off Home (auto-hidden with a `kind|name` fingerprint that survives rematch), and Manage node headings have **Hide all**.
- Panel **5.0.206+** / Matter agent **v191**: Hue scene brightness skips the extra bare On (MoveToLevelWithOnOff alone).
- Panel **5.0.207+** / Matter agent **v192**: scenes no longer hold the Hue Bridge gate for the whole wave (that made Off / room taps wait until **Matter command timed out**).
- Panel **5.0.208+** / Matter agent **v193**: light taps no longer rematch on every On (that fought Home’s `home.json` lock / remote auto-hide and toasted **Matter command timed out**).
- Panel **5.0.209+**: Hide / Unhide stay where you put them — Unhide clears fingerprints, remotes you Unhide are not auto-hidden again, and an empty hidden list is not restored from bak.
- Panel **5.0.210+** / Matter agent **v194**: flaky Hue Bridged On/Off (e.g. Pond **Matter server timed out (13:136 On)**) quietly retries once, then a PartsList alt, before recovery.
- Panel **5.0.211+** / Matter agent **v195**: Hue On/Off no longer resets the CMD websocket on the first CHIP miss (that made the quiet retry a cold reconnect and toasted every light).
- Panel **5.0.212+**: Unhide and room assign stick for Workbench / Light — hide fingerprints ignore kind flips, and assigning a room Unhides the device.
- Panel **5.0.213+** / Matter agent **v196**: Home refresh no longer re-hides roomed Workbench / Light / IKEA climate sensors (orphan sibling hides are dropped; rememberDevices cannot wipe room assigns; rematch skips hiding roomed ids).
- Panel **5.0.214+** / Matter agent **v197**: Home taps no longer toast busy/fail when the device already moved (timeout ≠ busy; soft failures reconcile live On/Off; late Hue CHIP acks count as success).
- Panel **5.0.215+** / Matter agent **v198**: MYGGBETT / Matter door-window contacts are BooleanState-polled so Open/Closed matches Apple Home when subscriptions are missed.
- Panel **5.0.216+** / Matter agent **v199**: a busy Hue Bridge no longer drops ~dozens of lights from the Home count on a thin `get_nodes`; the status line also shows how many devices are **hidden**.
- Panel **5.0.217+**: room / group On/Off no longer fails with **Matter agent is not running** when single taps still work — the batch wave restarts the agent and retries.
- Panel **5.0.218+** / Matter agent **v200**: large scenes / room Off fire many On/Offs, poll who moved, and resend only misses (instead of waiting a full CHIP ack per light).
- Panel **5.0.219+** / Matter agent **v201**: scene verify polls On/Off on the POLL channel so large scenes do not block interactive taps on CMD.
- Panel **5.0.220+** / Matter agent **v202**: automation / scene On no longer leaves tiles Off when Hue’s OnOff attribute lags — poll only sticky-confirms matches.
- Panel **5.0.221+** / Matter agent **v203**: scene resend keys off the POLL reading (not fire sticky), so a lagging Off after Then On still gets a retry.
- Panel **5.0.222+** / Matter agent **v204**: Hue light tiles refresh On/Off much sooner when Bridged subscription pushes are missed — faster multi-slice POLL, command-intent hold against lagging Off, priority re-poll after scenes/automations.
- Panel **5.0.223+**: room On/Off no longer hard-fails on one rematch Hue junk endpoint when the lights already moved; USL-Relay In 1/In 2 stay on Home across Protect sensor refreshes.
- If Home looks wrong after recent Hue fixes (missing plugs, duplicate vacuums, an IKEA plug with a dimmer): restore a **Home backup** from before those fixes, Restart panel, then tap **Look for devices** once. Do not keep tapping Use live Hue Bridge / rematch.
- Light taps that toasted **Matter server is busy** / timed out after tonight’s queue experiments: panel **5.0.160+** / Matter agent **v148** restores the working slot-based On/Off path (no per-Bridge lock, no soft retries). If a light stays Unavailable, use **Look for devices** / Hue Matter diag first.
- If Add device fails with **error 28** / uninitialized: wait until the Matter server shows running, then Turn On Pairing Mode again and paste a **fresh** 11-digit code. Error **0x28** / in use means wait ~30 seconds and retry with a new pairing-mode code.
- **error_code 1** / **Pairing timed out** usually means the Pi never saw the accessory on the LAN (Thread/mDNS discovery). Get a **fresh** Turn On Pairing Mode code within ~3 minutes, keep a HomePod/Apple TV online, and keep the Pi on the **same LAN/VLAN** with **IPv6** (not guest Wi‑Fi). A MYGGBETT / Timmerflotte with `v4=none` is normal (Thread only). If the toast mentions **CHIP incorrect state** / secure session after other pairing today, wait ~30 seconds and use a fresh Turn On Pairing Mode code — panel **5.0.118+** / Matter agent **v125** restarts Matter once and retries that path. Panel **4.0.366+** keeps each route on the router that advertised it (`rio=`) and sources the handshake from a prefix that router told the LAN to autoconfigure (`pio=`). `fd58` is not used: the HomePod does not publish a prefix the Pi invented. `mesh=` lists every `_meshcop` answer, including one that is not a link-local. When the only advertisement is from the router that reflected mDNS (`via=fe80::1007:…`), the sensor is sent through the other border agent. Panel **4.0.365+** sends the sensor through the Thread border agent (`_meshcop`) when another router reflected the mDNS answer (`via=fe80::1007:…` drops it). `alt=` lists the other routers told the return route. Panel **4.0.363+** tells the HomePod that `fd58:b000:2::/64` is a route back to the Pi (`adv=rio`). Panel **4.0.362+** sources pairing from `fd58:b000:2::253` when the Pi has no global IPv6 address outside the HomePod prefix (`src=ll` got no reply). An on-link advertisement alone did not give the sensor a way to reply. The IKEA plug paired from an address on the LAN subnet. Panel **4.0.361+** does not source pairing from the Pi’s address in the HomePod prefix. The IKEA plug paired on the LAN subnet; the sensor has no such address (`v4=none`). Panel **4.0.360+** keeps the pairing reply on the LAN. The sensor flashes when the request arrives; the reply was aimed at the Pi’s address inside the HomePod prefix, and the HomePod forwarded that into Thread. Panel **4.0.359+** uses a LAN address from the accessory hostname when one exists (that is how the IKEA plug paired once the HomePod shared the Pi’s subnet). A Thread sensor that advertises only its mesh address (`v4=none`, `fdef:…`) has no such address, and the HomePod does not forward the mesh address. Panel **4.0.358+** replaces the other router’s `pref medium` route and sends the sensor through the HomePod that advertised it (`pase=ra:fe80::18e3:…`), so the Matter server stays connected. Panel **4.0.357+** routes the sensor through the HomePod that advertised it and does not commission a guessed address on the Pi’s own prefix. Panel **4.0.356+** pairs the sensor on the HomePod prefix first, so the mesh-local attempt does not drop the Matter server connection. Panel **4.0.355+** commissions the sensor on the prefix the HomePod advertises when mDNS only offers the mesh-local address. Panel **4.0.354+** also routes the prefix the accessory advertised through the HomePod when that prefix is not the HomePod’s own route. Panel **4.0.353+** tells the LAN the accessory prefix is on-link before sending the handshake (`pase=pfxra:`). Panel **4.0.352+** sends the handshake from an address in the accessory’s own prefix and delivers it on the LAN to the MAC that answered mDNS (`pase=pfx:`). That reply still followed the accessory’s default gateway. Panel **4.0.351+** asks the LAN for a router advertisement and installs a prefix that router advertised. When no router answers it leaves the accessory `fd…` host unrouted (`pase=nora`), so the handshake follows the IPv6 default route. Panel **4.0.350+** sent that host via the border agent from a routable address on the Pi, and the toast showed the Pi’s own address. Panel **4.0.349** sourced that packet from the Pi’s link-local, which a border router does not forward onto Thread. Panel **4.0.349+** listens for the Thread border router on UDP 5353. Panel **4.0.348** searched from a random port, so a HomePod’s mDNS answer was missed and the handshake followed the IPv6 default route. Panel **4.0.348+** sends the accessory `fd…` prefix via a Thread border router (HomePod or Apple TV) that is not the accessory. Sending that address to the accessory’s own MAC (4.0.347) or parking it on `lo` (4.0.346) got no PASE reply; the mDNS port was already 5540. Panel **4.0.347+** had aimed the handshake at that MAC. Panel **4.0.343+** does not route the accessory `fd…` address. Panel **4.0.342+** leaves Tailscale up during pairing (hiding only its IPv6). Panel **4.0.341+** waits up to 3 minutes for `commission_with_code` when a Thread accessory was already seen, and does not hang up early (`Matter server timed out` was that hang-up). Panel **4.0.340+** stops `avahi-daemon` for the pairing attempt and restarts Matter so CHIP can use UDP 5353 (AirPlay comes back when pairing finishes). Panel **4.0.339+** parses `_matterc` DNS (a bare `fe80 +Nb` line is not an accessory) and installs one Thread route from any `fd…` address before commissioning. Panel **4.0.338+** auto-pauses Tailscale, verifies the pause, and if Apple Thread RIOs never appear in the kernel (`thread_route=none`), installs a static Thread route from `rdisc6` / `_matterc` (`ra=installed`). `[diag …]` shows `ra=` (`no_ra` / `ra_no_rio` / `installed`), `net=host`, `fwd=`. If `ra=no_ra`, HomePod RAs never hit eth0 — same LAN/VLAN as the Pi ethernet; on UniFi disable **mDNS** reflector / multicast enhancement that can break Matter. Then retry with a fresh Turn On Pairing Mode code.

Thread devices keep using Apple’s (or another) border router. IPv6 is turned on automatically on the Pi when the Matter server is set up.

## PaperMono

Flash firmware **0.1.97** (USB first, then Wi-Fi OTA). On the Home dashboard, tap **⚙️**, pick a tablet card (each shows how many HOUSE buttons it has), tick lights/scenes for that tablet (up to 12), and drag them into button order. Changes save as you go. The HOUSE page lists all assigned buttons on one screen. Scene buttons fill when the scene matches the lights, and a second tap turns those lights off (panel **3.0.41**, no extra flash required for that behaviour). The unlock **HEAT** page lists every heater that is on Home (not hidden): now/set temperatures, tap for Heat/Off, −/+ for the setpoint.

If the whole panel will not load (blank page, spinning forever), Home is probably blocking PHP. On the Pi paste this and send the output:

```bash
ROOT="$(systemctl show -p WorkingDirectory --value yarbo-panel 2>/dev/null)"
echo "=== $(date -Is) root=$ROOT ==="
systemctl is-active yarbo-panel; systemctl show yarbo-panel -p MainPID,ActiveState,SubState,NRestarts --no-pager
git -C "$ROOT" log -1 --oneline; git -C "$ROOT" describe --tags --always
ss -lntp | grep -E ':8080|:8766|:5580' || true
timeout 8 docker ps -a --filter name=yarbo-matter-server --format '{{.Names}} {{.Status}}' 2>/dev/null || timeout 8 sudo -n docker ps -a --filter name=yarbo-matter-server
ls -lah "$ROOT/data/matter-server" | head
echo "--- timed APIs ---"
timeout 6 curl -sS -o /tmp/yarbo-status.json -w "status http=%{http_code} time=%{time_total}\n" http://127.0.0.1:8080/api/status.php
timeout 6 curl -sS -o /tmp/yarbo-home.json -w "home http=%{http_code} time=%{time_total}\n" http://127.0.0.1:8080/api/home.php
head -c 400 /tmp/yarbo-home.json; echo
timeout 3 curl -sS -m 2 -H 'Content-Type: application/json' -d '{"op":"ping"}' http://127.0.0.1:8766/; echo
echo "--- logs ---"
tail -n 40 "$ROOT/data/matter-agent.log"
journalctl -u yarbo-panel -n 40 --no-pager
```

To unstick the panel immediately, make the Hue fabric readable, then install **3.0.61**:

```bash
ROOT="$(systemctl show -p WorkingDirectory --value yarbo-panel)"
sudo systemctl stop yarbo-panel
docker exec yarbo-matter-server sh -c 'chmod a+r /data/*.json /data/*.json.backup /data/*.ini; chmod a+X /data'
sudo chown -R "$(stat -c %U "$ROOT"):$(stat -c %G "$ROOT")" "$ROOT/data/matter-server"
cd "$ROOT"
git fetch origin main
./scripts/update.sh
```

Then hard-refresh. **Do not pair the Hue Bridge again** unless that folder is empty — pairing a second time uses another fabric slot.

If Home still says **0 devices**, paste this dump (do not stop the panel):

```bash
ROOT="$(systemctl show -p WorkingDirectory --value yarbo-panel)"
python3 - <<PY
import json, os, stat
from pathlib import Path
root = Path("$ROOT") / "data/matter-server"
print("dir", root, "readable", os.access(root, os.R_OK))
for p in sorted(root.glob("*")):
    if not p.is_file():
        continue
    st = p.stat()
    print(f"{p.name} size={st.st_size} mode={oct(st.st_mode & 0o777)} uid={st.st_uid} readable={os.access(p, os.R_OK)}")
    if not p.name.endswith(".json") or p.name.startswith("chip"):
        continue
    try:
        data = json.loads(p.read_text())
    except Exception as e:
        print("  json error", type(e).__name__, e)
        continue
    keys = list(data)[:12] if isinstance(data, dict) else type(data).__name__
    print("  top", keys)
    nodes = data.get("nodes") if isinstance(data, dict) else None
    print("  nodes", type(nodes).__name__, (len(nodes) if hasattr(nodes, "__len__") and not isinstance(nodes, str) else None))
    if isinstance(nodes, dict) and nodes:
        first = next(iter(nodes.values()))
        if isinstance(first, dict):
            attrs = first.get("attributes") if isinstance(first.get("attributes"), dict) else {}
            print("  first node keys", list(first)[:12], "attrs", len(attrs), "sample", list(attrs)[:8])
PY
echo "--- home.json ---"
php -r '$j=json_decode(file_get_contents($argv[1]), true); echo "names=".count($j["names"]??[])." last=".count($j["last_devices"]??[])." scenes=".count($j["scenes"]??[])."\n"; $ids=[]; foreach($j["scenes"]??[] as $s){ foreach($s["actions"]??[] as $a){ if(!empty($a["id"])) $ids[$a["id"]]=true; } } echo "scene_device_ids=".count($ids)."\n";' "$ROOT/data/home.json"
echo "--- /api/home.php ---"
curl -sS -m 4 http://127.0.0.1:8080/api/home.php | php -r '$d=json_decode(stream_get_contents(STDIN), true); echo "devices=".count($d["devices"]??[])." fabric=".json_encode($d["fabric"]??[])." err=".($d["server"]["error"]??"")."\n";'
```

After **3.0.60**, Home no longer waits on Docker during page load. **3.0.63** also reads a bare fabric node map and rebuilds lights from saved names/scenes. **3.0.64** puts node stubs back into the fabric JSON so python-matter-server can interview the existing CHIP fabric and commands work again. If that folder is truly empty, add the Hue Bridge pairing code once; names, rooms, and scenes stay in `data/home.json`. From 3.0.60 you can also run `sudo bash scripts/matter_diagnose.sh` in the panel folder.

If lights are listed but a room toggle says **Node N is not (yet) available**, and this Pi also runs **Home Assistant** with a `matter-server` container, Yarbo must not steal port 5580. On the Pi:

```bash
cd "$(systemctl show -p WorkingDirectory --value yarbo-panel)"
bash scripts/matter_use_ha.sh
```

That stops `yarbo-matter-server`, restarts Home Assistant’s Matter server, and rewrites saved `13:x` names onto the live node. Do **not** pair the Hue Bridge again.


```bash
python3 - <<'PY'
import json, socket, subprocess, time
from pathlib import Path

def docker(*args, required=True):
    for prefix in ([], ["sudo", "-n"]):
        try:
            r = subprocess.run(prefix + ["docker", *args], capture_output=True, text=True, timeout=40)
        except FileNotFoundError:
            continue
        print("docker", " ".join(args), "rc", r.returncode, (r.stderr or "")[-180:].strip())
        if r.returncode == 0:
            return r
    if not required:
        return None
    raise SystemExit("docker failed: " + " ".join(args))

name = "1415963636765591517.json"
incoming = Path("/tmp/yarbo-fabric-in.json")
outgoing = Path("/tmp/yarbo-fabric-out.json")
print("stopping yarbo-matter-server (ok if already stopped)")
docker("stop", "yarbo-matter-server", required=False)
print("copying fabric out as root")
docker("cp", f"yarbo-matter-server:/data/{name}", str(incoming))
data = json.loads(incoming.read_text())
print("top keys", list(data)[:12] if isinstance(data, dict) else type(data).__name__)
nodes = dict(data.get("nodes") or {}) if isinstance(data.get("nodes"), dict) else {}
now = time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime())
nodes["13"] = {
    "node_id": 13,
    "date_commissioned": now,
    "last_interview": now,
    "interview_version": 0,
    "available": False,
    "is_bridge": False,
    "attributes": {},
    "attribute_subscriptions": [],
}
data["nodes"] = nodes
data["last_node_id"] = max(int(data.get("last_node_id") or 0), 13)
outgoing.write_text(json.dumps(data, separators=(",", ":")))
print("copying fabric back")
docker("cp", str(outgoing), f"yarbo-matter-server:/data/{name}")
print("starting yarbo-matter-server")
docker("start", "yarbo-matter-server")
deadline = time.time() + 30
while time.time() < deadline:
    probe = socket.socket()
    probe.settimeout(0.4)
    try:
        probe.connect(("127.0.0.1", 5580))
        print("matter port 5580 is up")
        break
    except OSError:
        time.sleep(1)
    finally:
        probe.close()
else:
    print("port 5580 not up yet")
docker("exec", "yarbo-matter-server", "sh", "-c", "chmod a+r /data/*.json /data/*.json.backup; chmod a+X /data")
print("nodes now", list(nodes))
print("wait ~30s for Hue interview, then toggle a light. Do not pair again.")
PY
```

If Home then shows one row named **Matter node 13**, that is the empty stub, not a wipe. Names, rooms, and scenes are still in `data/home.json`. Interview the Hue Bridge (do not pair):

```bash
python3 - <<'PY'
import json, os, socket, struct, time, uuid
HOST, PORT, NODE = "127.0.0.1", 5580, 13

def send(sock, payload):
    data = json.dumps(payload, separators=(",", ":")).encode()
    key = os.urandom(4)
    n = len(data)
    header = bytearray([0x81])
    if n < 126:
        header.append(0x80 | n)
    elif n < 65536:
        header.extend([0x80 | 126])
        header.extend(struct.pack("!H", n))
    else:
        header.extend([0x80 | 127])
        header.extend(struct.pack("!Q", n))
    header.extend(key)
    sock.sendall(header + bytes(b ^ key[i % 4] for i, b in enumerate(data)))

def recv_json(sock, timeout):
    sock.settimeout(timeout)
    buf = bytearray()
    acc = bytearray()
    deadline = time.time() + timeout
    while time.time() < deadline:
        chunk = sock.recv(4096)
        if not chunk:
            return None
        buf.extend(chunk)
        while True:
            if len(buf) < 2:
                break
            ln = buf[1] & 0x7F
            idx = 2
            if ln == 126:
                if len(buf) < 4:
                    break
                ln = struct.unpack("!H", buf[2:4])[0]
                idx = 4
            elif ln == 127:
                if len(buf) < 10:
                    break
                ln = struct.unpack("!Q", buf[2:10])[0]
                idx = 10
            masked = buf[1] & 0x80
            if masked:
                idx += 4
            total = idx + ln
            if len(buf) < total:
                break
            payload = bytes(buf[idx:total])
            if masked:
                mask = buf[idx - 4 : idx]
                payload = bytes(b ^ mask[i % 4] for i, b in enumerate(payload))
            del buf[:total]
            if payload:
                return json.loads(payload.decode())
    return None

sock = socket.create_connection((HOST, PORT), timeout=5)
key = "dGhlIHNhbXBsZSBub25jZQ=="
sock.sendall(
    f"GET /ws HTTP/1.1\r\nHost: {HOST}:{PORT}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: {key}\r\nSec-WebSocket-Version: 13\r\n\r\n".encode()
)
buf = b""
while b"\r\n\r\n" not in buf:
    buf += sock.recv(4096)
hello = recv_json(sock, 8)
print("hello", {k: hello.get(k) for k in ("fabric_id", "compressed_fabric_id", "sdk_version")} if isinstance(hello, dict) else hello)
mid = uuid.uuid4().hex[:12]
send(sock, {"message_id": mid, "command": "interview_node", "args": {"node_id": NODE}})
print("interviewing node", NODE, "this can take a minute")
while True:
    msg = recv_json(sock, 90)
    if msg is None:
        raise SystemExit("interview timed out")
    print("event", msg.get("event") or msg.get("message_id") or list(msg)[:6])
    if msg.get("message_id") == mid:
        if msg.get("error_code") or msg.get("error"):
            raise SystemExit("interview failed: " + str(msg.get("details") or msg.get("error") or msg.get("error_code")))
        print("interview ok")
        break
mid2 = uuid.uuid4().hex[:12]
send(sock, {"message_id": mid2, "command": "get_nodes"})
while True:
    msg = recv_json(sock, 20)
    if msg is None:
        raise SystemExit("get_nodes timed out")
    if msg.get("message_id") == mid2:
        nodes = msg.get("result") or []
        if isinstance(nodes, dict):
            nodes = list(nodes.values())
        print("nodes", len(nodes) if hasattr(nodes, "__len__") else nodes)
        if isinstance(nodes, list) and nodes and isinstance(nodes[0], dict):
            attrs = nodes[0].get("attributes") or {}
            print("available", nodes[0].get("available"), "attrs", len(attrs), "sample", list(attrs)[:8])
        break
print("refresh Home. Names/rooms/scenes come from data/home.json. Do not pair.")
PY
```

If interview fails with **Failed to interview node 13**, names are still safe. The Hue Bridge did not answer Matter (CASE/mDNS), or `chip.json` no longer has that node’s credentials. On the Pi (still do not pair):

```bash
cd "$(systemctl show -p WorkingDirectory --value yarbo-panel)"
bash scripts/matter_fix_ipv6.sh
```

That adds an IPv6 default route if the ISP is IPv4-only, looks for the Hue Bridge over SSDP, restarts the Matter container, and retries the interview. Or paste this dump:

```bash
echo "=== logs ==="
timeout 8 docker logs --tail 80 yarbo-matter-server 2>&1 | tail -n 80
echo "=== chip keys ==="
python3 - <<'PY'
import json, re, subprocess
from pathlib import Path

def docker(*args):
    for prefix in ([], ["sudo", "-n"]):
        try:
            r = subprocess.run(prefix + ["docker", *args], capture_output=True, text=True, timeout=30)
        except FileNotFoundError:
            continue
        if r.returncode == 0:
            return r
    return subprocess.CompletedProcess(args=["docker"], returncode=1, stdout="", stderr="docker failed")

docker("cp", "yarbo-matter-server:/data/chip.json", "/tmp/yarbo-chip.json")
docker("cp", "yarbo-matter-server:/data/chip.json.backup", "/tmp/yarbo-chip.json.backup")
for label, path in [("chip", Path("/tmp/yarbo-chip.json")), ("backup", Path("/tmp/yarbo-chip.json.backup"))]:
    if not path.is_file():
        print(label, "missing")
        continue
    print(label, "size", path.stat().st_size)
    try:
        data = json.loads(path.read_text())
    except Exception as e:
        print(label, "json", type(e).__name__, e)
        continue
    sdk = data.get("sdk-config") if isinstance(data, dict) else None
    keys = list(sdk) if isinstance(sdk, dict) else list(data)[:20]
    print(label, "keys", len(keys))
    interesting = [k for k in keys if re.search(r"(^|/)s(/|$)|13|000000000000000[Dd]|node", str(k), re.I)]
    print(label, "node-ish", interesting[:40])
print("mdns", f"{1415963636765591517:016X}-000000000000000D._matter._tcp.local.")
PY
echo "=== mdns ==="
timeout 6 avahi-browse -t _matter._tcp 2>/dev/null | head -n 40 || timeout 6 avahi-browse -t -r _matter._tcp 2>/dev/null | head -n 40 || echo "no avahi-browse"
echo "=== ipv6 ==="
ip -6 addr show scope global | head -n 20
```


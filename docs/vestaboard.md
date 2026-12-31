# Vestaboard Note (optional)

Show live status on a [Vestaboard Note](https://docs.vestaboard.com/) (3 rows × 15 columns). In Settings you choose **Local API** (LAN only) or **Cloud API** (Vestaboard’s [Read/Write API](https://docs.vestaboard.com/docs/read-write-api/introduction/)).

This is optional. Leave **Enable Vestaboard Note** off if you do not have a board.

![Vestaboard Note mockup](screenshots/vestaboard-note.jpg)

## What it shows

Uppercase 15-character lines, for example:

```
YARBO    MOWING
BATTERY     85%
WORK DONE   58%
```

```
YARBO  CHARGING
BATTERY     55%
ON DOCK
```

```
YARBO      IDLE
BATTERY    FULL
CHARGED
```

Powerwall live module (watts, battery `%` kept on the last flap before the colour chip; chip follows live battery % on the same scale as Yarbo and Lymow: green ≥60%, yellow ≥40%, orange ≥20%, red below that):

```
POWERWALL   89%
SOLAR    2100W
DRAW     590W
```

When solar is 0W (or a small negative night reading), that line becomes **GRID** with signed watts (import positive, export negative):

```
POWERWALL   89%
GRID    -450W
DRAW     590W
```

Lymow live module uses the same 3-line pattern as Yarbo (activity on row 1, **BATTERY** with a colour chip on row 2, context on row 3):

```
LYMOW    MOWING
BATTERY     99%
WORK DONE   42%
```

```
LYMOW  CHARGING
BATTERY     55%
ON DOCK
```

```
LYMOW      IDLE
BATTERY    FULL
CHARGED
```

Combined batteries (Settings → Vestaboard live module; colour chip on each row):

```
YARBO       96%
POWERWALL   89%
LYMOW       99%
```

```
YARBO      IDLE
BATTERY    FULL
MOWER PRO  RAIN
```

```
YARBO      PAUSED
BATTERY     81%
■■■PLAN HOLD■■■
```

Paused centres **PLAN HOLD** and fills the empty flaps with yellow. While a work plan is running, the bottom row is **WORK DONE n%** (the Yarbo app’s Progress Ratio from cloud MQTT `plan_feedback` / `get_plan_feedback`, rounded to a whole number), not the attached module; progress-only writes are limited to once every 2 minutes. Battery percent matches the Status tile (not rounded). A colour chip sits at the end of the battery line: green at 60% or more (and Full), yellow from 40%, orange from 20%, red below that. Rain uses a blue chip on the bottom-right **RAIN** tile when the rain sensor is at or above the Yarbo app **Rain Sensitivity** slider (20–1000; set in panel Settings, or 20 if left blank). The top line stays **IDLE** and the third line shows the attached head. In an error state the Note shows red chips on the ERROR and CODE lines. Sitting on the charger is **CHARGING** (or **IDLE** when Full), even if `on_going_recharging` is still set after arrival. A leftover docking flag is also ignored once the robot is sitting still at 95% or more. Sitting Full on the charger is **IDLE** when the sensor is dry, even if the robot is still app-awake after a cancelled plan. Full uses the same rule as the panel (on the pad and capacity ≥ 95%). Updates are sent only when that 3-line message changes, and not more than once every 15 seconds (Vestaboard’s hardware rate limit). The MQTT agent also pushes the Note, so it still updates if the browser is closed.

## Quiet hours

In **Settings → Vestaboard Note**, enable **Quiet hours** and set start/end times on **this host’s clock** (the Pi). Overnight windows wrap midnight (for example 22:00–07:00).

At the start of the window the panel writes your custom 3×15 message once (tap each flap for a letter or colour chip). After that it does not push Yarbo status, so the flaps stay still. When the window ends, live status resumes on the next tick.

This is separate from Quiet Hours in the Vestaboard **app**. The app setting can still drop **Cloud** writes; panel Quiet Hours also covers Local API and actually stops the watcher.

**Quiet hours** and **Night hours** cannot both be on — only one overnight board owner.

## Date messages

In **Settings → Vestaboard Note → Date messages**, edit the 3×15 message the same way as the quiet-hours board. **Use current display** copies the 3×15 the Note is showing now into the editor, including an app message, night board, or quiet message. Pick a date, edit it if you want, then **Save date message** stores it. **Every year on this date** repeats that message on the same month and day in later years. A message saved for one exact date wins on that day. Saving a new date adds it and keeps the dates already saved. Choosing a date that already has a saved message loads that message and says the date is already saved. The first Save then stops and repeats that advice. Save again to replace it. Each saved date has **Edit** and **Delete**. Edit loads that message so you can change the flaps, the date, or every year, then save. Delete removes that saved date. Several dates can be saved. The copy does not save until you click Save. 29 February repeats only in leap years. Home **Download backup** and the Recovery backup zip keep that saved date list. Restoring the Home backup puts the list back. The Home backup file does not include Vestaboard keys.

On that calendar day, in the Vestaboard timezone, the Note shows the date message by default. A yearly message uses the same month and day each year. The next date starts at midnight. **Smart Display** still switches to Yarbo or Lymow while a robot is out, then returns to the date message when the job ends. **Rotate** does not advance away from the date message. A pill on the Vestaboard card (or PaperMono **NOTE**) can change the live page for the rest of that day.

**Quiet hours** still owns the overnight board. During **Night hours**, a door or window open alert still uses the alert layout. While every watched contact is closed, the date message replaces the house-secure screen. A message from the Vestaboard app still holds. The day after a saved date, the Note returns to the live page, the idle default, or Rotate.

## Night hours

In **Settings → Vestaboard Note**, enable **Night hours** when at least one UniFi Access door/window contact or a Matter door/window contact on Home (IKEA MYGGBETT, PARASOLL, and the same) is present. Edit the **top two rows** of a custom message for the secure state:

- **Closed:** your custom top two rows + **HOUSE SECURE** on the bottom row (green colour flaps), or the date message when one is saved for today
- **Open:** the Note uses **all three rows** with red colour flaps — a short header (**DOOR OPEN**, **WINDOW OPEN**, **DOORS OPEN**, **WINDOWS OPEN**, **OPEN**, or **N OPEN**) plus the contact name or room. When two or more are open, rows 2 and 3 show the first two names; as contacts close, the next open name slides onto the board so two stay visible until only one remains. The watcher polls about every **1 second** overnight (and reuses a fresh UniFi inventory from the automations runner) so open/close updates reach the Note quickly without hammering the console

Names are uppercased to Vestaboard characters and shortened to 15 flaps, preferring whole words (for example `Garage Side Entrance Door` → `GARAGE SIDE`). The top line is **WINDOW OPEN** or **DOOR OPEN**. A contact named only **Window** or **Door** and assigned to a room shows that room on the next line (`Master Bedroom` → `MASTER BEDROOM`), since the type is already in the header. Use **Simulate open** under the night editor (or the Preview dropdown **Night hours: something open**) to see the alert with your watched contacts without writing the Note.

Night hours uses UniFi Access doors/windows and Matter contacts on Home that this panel already knows. It cannot see any other sensors and **cannot guarantee the security of the building**. If no contacts exist, Night hours is hidden and cannot be newly enabled — but an already-on preference is kept across short UniFi gaps (for example right after a panel Update). Once enabled, the overnight clock runs in `vestaboard_watch` **without needing the website open**; a brief UniFi inventory gap no longer drops the Note back to the daytime Yarbo page.

While the window is active the watcher re-reads those contacts every tick (~8s) and rewrites the Note as soon as something opens, closes, or another contact joins the open set.

## Messages from the Vestaboard app

The watcher **GETs** the Note (same Local key or Cloud Read token) about every 15 seconds and shows that grid on the dashboard card.

If the flaps no longer match the last layout this panel wrote, live status pauses:

- During the day, for **one hour** (a later different app message resets that hour).
- During **Quiet hours**, until that window **ends** (not one hour). The same applies if a custom message is already on the board when quiet hours start — the overnight quiet template is not written over it.

If the Local key or Cloud token is missing or rejected, a warning banner appears while Vestaboard is enabled.

The dashboard shows **Resume previous status** while paused. That (or Settings → **Send now**) writes the panel’s current layout immediately. After the timer, the watcher resumes on its own.

The live page is **Yarbo**, **Powerwall**, **Lymow**, **ALL** (three battery rows), or **Weather**. Change it from Settings → **Modules**, the pills on the **Vestaboard Note** card, or PaperMono’s **NOTE** page. Powerwall, Lymow, and ALL buttons only appear when those dashboards are enabled. Weather is always available. App-hold and Quiet hours still apply. Lymow uses the same layout as Yarbo: **LYMOW** plus the activity verb (**MOWING**, **CHARGING**, **IDLE**, **DOCKING**, **PAUSED**, …), **BATTERY** plus **%** or **FULL** (colour chip on the last column), and a context line (**WORK DONE n%**, **ON DOCK**, **CHARGED**, **READY**, **HEADING HOME**, **PLAN HOLD**). Once Lymow is on the pad charging (including a mid-mow top-up), the Note shows **CHARGING** / **ON DOCK**, not **DOCKING** / **HEADING HOME**.

**Vestaboard Smart Display** (Settings → Vestaboard, on by default) makes the Note follow the robots that are out working. While **Yarbo** or **Lymow** is mowing, heading out to a job, docking home — or either is in error — the Note switches to that robot, including when the page showing was Weather. **ALL** and **Rotate** yield for the job; when both are active it swaps every **5 minutes**, and an error sticks on that robot until cleared (then the swap resumes). When they are idle on the dock again, the page it left comes back (Yarbo, Powerwall, Lymow, ALL, Weather, or Rotate). Modules that are off are skipped. Turn Smart Display off to keep the Note on the page you pick until you change it.

**Idle default** (Settings → Vestaboard) is **Powerwall** or **Weather**. That is the page when nothing else is chosen, and where Rotate goes when its 24 hours end. Powerwall is used only while that module is on; otherwise Yarbo, then Lymow. Saving a new idle default moves the Note there unless Smart Display is covering a job. **Weather temperature** is Celsius or Fahrenheit and stays saved. The weather page uses the same place as the panel weather chip:

```
WEATHER      18C
CLEAR
WED 18 NOV
```

The condition row ends with a colour chip: yellow for clear or mostly clear by day, violet on a clear night, white for cloud, fog, or snow, blue for rain or drizzle, orange for thunder. The date uses the Vestaboard timezone when the third row is free. Weather uses the location under **Settings → Home** (met.no from the Pi, with Open-Meteo as fallback). Saving that location checks the forecast and, when Weather is the live page, rewrites the Note. No location or a failed forecast shows **WEATHER** / **OFFLINE** / **NO FORECAST** with a red chip — the Note card and Settings → Home explain if the Pi cannot reach a forecast service.

**Rotate** on the Vestaboard Note card opens a modal to cycle those views automatically. Tick two or more (Yarbo, Powerwall, Lymow, ALL, Weather) and set minutes per view. The watcher on the Pi advances the live page even with the browser closed. A pill tap (or PaperMono **NOTE**) still switches immediately and starts a fresh dwell. Rotate runs for at most **24 hours**, then turns off and returns to the idle default. Quiet hours and a Vestaboard app message pause rotation with the rest of live status.

## Setup (either API)

1. Open the panel → **Settings → Vestaboard Note**.
2. Check **Enable Vestaboard Note**.
3. Choose **Local API** or **Cloud API** and enter that credential (below).
4. Use the 3×15 preview (live or samples).
5. **Test connection**, then **Save**. **Send now** writes the current layout immediately. A **Vestaboard Note** section also appears on the main dashboard with the same 3×15 layout (you can hide or reorder it under Appearance).
6. Restart the panel (or reboot the Pi) so `scripts/vestaboard_watch.php` is running beside the MQTT agent. After that, the Note updates with no browser open.

Credentials are stored in `data/vestaboard-config.json` (not committed). Local key and Cloud token are kept separately so you can switch modes without losing the unused one.

## Local API

Talks to the Note on your LAN (`http://{host}:7000/local-api/message`). The board never leaves the local network.

1. Request a one-time **enablement token** from Vestaboard’s [Local API request form](https://www.vestaboard.com/local-api). The Note must be paired and online. They email that token to the owner — it is **not** the API key. Official steps: [Authentication](https://docs.vestaboard.com/docs/local-api/authentication/).
2. On the same LAN (IPv4; `vestaboard.local` or the board’s IP), exchange the email token for the real key:

   ```bash
   curl -X POST \
     -H "X-Vestaboard-Local-Api-Enablement-Token: YOUR_EMAIL_TOKEN" \
     http://vestaboard.local:7000/local-api/enablement
   ```

   Copy `apiKey` from the JSON response. If `vestaboard.local` fails, use the Note’s IPv4 address. IPv6 is unreliable per Vestaboard.
3. In Settings, choose **Local API**, enter the host and that **apiKey**.

## Cloud API

Uses Vestaboard’s cloud (`https://cloud.vestaboard.com/`) with header `X-Vestaboard-Token`. The Note can be on another network as long as it is online in the Vestaboard app.

1. In the Vestaboard app go to **Settings → Advanced**, or open the [web app](https://web.vestaboard.com/) API tab. Official steps: [Authentication](https://docs.vestaboard.com/docs/read-write-api/authentication/).
2. **Create New Token**. Enable **Read** and **Write** (Test connection uses Read; Send uses Write). Name it and create it.
3. Copy the token immediately — Vestaboard will not show it again.
4. In Settings, choose **Cloud API** and paste that token.

The Cloud API does not accept a blank board. Quiet hours in the Vestaboard **app** can still drop Cloud writes. Use **Settings → Quiet hours** on this panel to stop Yarbo status updates overnight (Local and Cloud).

## Limits

- Vestaboard **Note** only (3×15), not Flagship 6×22. A Flagship GET is cropped to 3×15 for the preview.
- The watcher is started by `scripts/panel.sh` (and the systemd service) and the MQTT agent also pushes about every 15 seconds. Reloads if the Vestaboard PHP files change after a panel update. **The browser can be closed.**
- If the board is unreachable, the watcher backs off and retries; MQTT is not blocked. The dashboard preview can lag up to ~15 seconds after you change the board in the Vestaboard app.

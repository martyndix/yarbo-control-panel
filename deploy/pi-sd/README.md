# Pi SD recovery kit (Yarbo Control Panel)

Prepare a **new Raspberry Pi OS** card so first boot installs the panel (systemd, Docker/Matter, auto-start). For replacing a dead SD while on-site.

## Honest limits

| Included on first boot | Not on a blank card |
|------------------------|---------------------|
| Panel from `git clone` of `main` when online (tarball only if clone fails) | Old `config.php` / Yarbo passwords |
| `install.sh --deps` (PHP, Docker, Matter, systemd) | `data/home.json` rooms/scenes/automations |
| Hostname `yarbo`, SSH if Imager enabled it | Matter fabric (`data/matter-server/`) — re-pair or restore |
| | UniFi / Vestaboard / Hisense tokens |

If the old SD still mounts on a laptop, copy `config.php` and `data/` off it **before** or **after** first boot and restore them onto `~/yarbo/`.

### Rescue the old SD on a Mac (automatic)

The panel files sit on the **Linux (ext4) root** partition — not the small `bootfs` volume. macOS needs **macFUSE + ext4fuse** to read that. From a clone of this repo:

```bash
./scripts/pi_sd_rescue_mac.sh --wait
```

Or download the script alone, insert the old card, then:

```bash
curl -fsSL -o ~/Desktop/pi_sd_rescue_mac.sh \
  https://raw.githubusercontent.com/martyndix/yarbo-control-panel/main/scripts/pi_sd_rescue_mac.sh
chmod +x ~/Desktop/pi_sd_rescue_mac.sh
~/Desktop/pi_sd_rescue_mac.sh --wait
```

It mounts the Linux partition (offers Homebrew install of macFUSE/ext4fuse if needed), finds `~/yarbo` (or similar), and writes a dated folder on your Desktop with `config.php`, `data/`, `yarbo-home-backup.json`, a `.zip` of that folder, and `NEXT-STEPS.txt`.

On the new Pi: **Settings → Recovery** → upload the `.zip` → leave **Stable IDs only** and module configs ticked → **Apply restore**. That brings back rooms/scenes, UniFi / TaHoma / Hisense / Powerwall / Vestaboard / Paper / hub / cloud logins without scp. Optionally tick Matter fabric if you want to try keeping Hue pairings, then Restart panel.

UniFi fixed IP **192.168.20.253** is tied to the Pi’s **Ethernet MAC**, not the SD — DHCP should get the same address again.

## Fast path (recommended)

### A. On a Mac/PC with network (before you travel)

```bash
git clone https://github.com/martyndix/yarbo-control-panel.git
cd yarbo-control-panel
./scripts/pi_sd_pack.sh
# → /tmp/yarbo-pi-sd-kit/yarbo-pi-sd-kit.zip  (keep this zip on a USB stick)
```

### B. Flash OS

1. [Raspberry Pi Imager](https://www.raspberrypi.com/software/) → **Raspberry Pi OS Lite (64-bit)**.
2. **Edit settings**: username + password, **enable SSH**, locale. Ethernet preferred (no Wi‑Fi required if you have a cable).
3. Write to a new SD (16 GB+). **Do not eject yet.**

### C. Attach the Yarbo kit (keeps Imager user/SSH)

```bash
# macOS example — boot volume name may be bootfs:
./scripts/pi_sd_attach_boot.sh /Volumes/bootfs
```

Imager **v2** often has **no** `firstrun.sh` and puts login/Wi‑Fi in `user-data` + `network-config`. Attach must **not** replace that `user-data` with the kit-only template (that drops SSH). Current `pi_sd_attach_boot.sh` wraps Imager’s `user-data` and adds the bootstrap, or injects into `firstrun.sh` when present.

Or copy manually (safe if you are unsure):

```bash
cp /tmp/yarbo-pi-sd-kit/yarbo-bootstrap.sh /Volumes/bootfs/
cp /tmp/yarbo-pi-sd-kit/yarbo-panel.tgz /Volumes/bootfs/
chmod +x /Volumes/bootfs/yarbo-bootstrap.sh
touch /Volumes/bootfs/ssh
# Do NOT copy kit user-data over Imager’s user-data
```

Then either run attach (preferred) or, with only the two files above, you still need a first-boot hook — use the fixed attach script.

### D. At the Pi

1. Insert SD, Ethernet, PoE/power.
2. Wait **10–25 minutes** (apt + Docker Matter image + composer).
3. Open **http://192.168.20.253:8080** (or the IP UniFi shows for this MAC).
4. Debug: `ssh USER@192.168.20.253` → `sudo tail -f /var/log/yarbo-sd-bootstrap.log`

### E. Settings after it loads

1. **Yarbo** — serial + app email/password  
2. Enable modules (Home, UniFi, …) and paste tokens  
3. **Home** — Look for devices / re-pair Hue if fabric was not restored  

## Manual (SSH after a plain Imager flash)

```bash
sudo bash /boot/firmware/yarbo-bootstrap.sh
# or:
git clone https://github.com/martyndix/yarbo-control-panel.git ~/yarbo
cd ~/yarbo && sudo ./scripts/install.sh --deps
```

## Restore old panel data (if you rescued the old SD)

```bash
sudo systemctl stop yarbo-panel
# Copy old config.php → ~/yarbo/config.php
# Copy old data/ → ~/yarbo/data/  (keep ownership as the panel user)
sudo systemctl start yarbo-panel
```

Or, after `pi_sd_rescue_mac.sh`, follow `NEXT-STEPS.txt` in the Desktop rescue folder (scp + optional **Restore stable IDs only**).

## Files

| File | Role |
|------|------|
| `scripts/pi_sd_pack.sh` | Builds zip + `yarbo-panel.tgz` |
| `scripts/pi_sd_attach_boot.sh` | Copies kit onto bootfs; hooks `firstrun.sh` without wiping Imager user |
| `scripts/pi_sd_bootstrap.sh` | Root installer on the Pi |
| `scripts/pi_sd_rescue_mac.sh` | On a Mac: mount old SD Linux partition and copy `config.php` + `data/` (+ Home backup JSON) |
| `deploy/pi-sd/user-data` | Optional cloud-init if there is **no** `firstrun.sh` |

## Notes

- This kit installs the **Yarbo control panel**, not Homebridge. Re-add Homebridge later if you still want it.
- First boot needs internet once (apt/Docker/Composer). Bootstrap **prefers `git clone`** so Settings → Panel updates works; `yarbo-panel.tgz` is only used if clone fails (offline). A tarball-only install can convert later: `sudo bash ~/yarbo/scripts/pi_enable_git_updates.sh`.

#include <algorithm>
#include <cstdlib>

#include "../version.h"
#include "ui_internal.h"

namespace roundui {

using Impl = Ui::Impl;

static bool after(uint32_t now, uint32_t at) { return (int32_t) (now - at) >= 0; }

void Impl::applyTheme()
{
    th.bg = hex(0x000000);
    th.surface = hex(0x1A1B1E);
    th.surface2 = hex(0x2A2C30);
    th.text = hex(0xF4F4F5);
    th.dim = hex(0x9A9CA3);
    th.faint = hex(0x4A4C52);
    uint32_t accent = accentHex(m.prefs.accent);
    th.accent = hex(accent);
    int r = (int) ((accent >> 16) & 255);
    int g = (int) ((accent >> 8) & 255);
    int b = (int) (accent & 255);
    int luma = (r * 299 + g * 587 + b * 114) / 1000;
    th.onAccent = hex(luma > 140 ? 0x0A0A0A : 0xF4F4F5);
    th.amber = hex(0xFFB020);
    th.red = hex(0xFF4D4D);
    th.cyan = hex(0x35D6E8);
}

void Impl::tone(Tone t, bool force)
{
    if (!host.tone || m.prefs.volume <= 0) return;
    if (t == Tone::Click && !m.prefs.touchClicks) return;
    if (!force && m.prefs.quietNight && (m.night || m.quiet)) return;
    host.tone(t);
}

void Impl::go(Screen s, int p)
{
    if (screen == S_HEAT && s != S_HEAT) flushHeat();
    if (screen == S_ANNOUNCE && s != S_ANNOUNCE && talking) {
        talking = false;
        if (host.micDiscard) host.micDiscard();
    }
    screen = s;
    page = p;
    list = nullptr;
    dirty = true;
    if (s == S_YARBO && p == 3 && !m.plansLoaded && host.loadPlans) host.loadPlans(false);
    if (s == S_LYMOW && m.zones.empty() && !mapsAsked && m.lymowOn) {
        mapsAsked = true;
        send(cmd::simple("lymow_maps"));
    }
}

void Impl::rebuild()
{
    int keep = list ? lv_obj_get_scroll_y(list) : 0;
    lv_obj_clean(body);
    list = nullptr;
    clockLabel = nullptr;
    applyTheme();
    int n = pages();
    if (page >= n) page = n > 0 ? n - 1 : 0;
    if (page < 0) page = 0;
    switch (screen) {
    case S_SETUP: buildSetup(*this); break;
    case S_UPDATE: buildUpdate(*this); break;
    case S_LOCK: buildLock(*this); break;
    case S_MENU: buildMenu(*this); break;
    case S_ROBOTS: buildRobots(*this); break;
    case S_YARBO: buildYarbo(*this); break;
    case S_LYMOW: buildLymow(*this); break;
    case S_ZONES: buildZones(*this); break;
    case S_VACUUM: buildVacuum(*this); break;
    case S_ROOMS: buildRooms(*this); break;
    case S_NOTE: buildNote(*this); break;
    case S_POWER: buildPower(*this); break;
    case S_HOUSE: buildHouse(*this); break;
    case S_TV: buildTv(*this); break;
    case S_HEAT: buildHeat(*this); break;
    case S_ACCESS: buildAccess(*this); break;
    case S_MAIL: buildMail(*this); break;
    case S_MAIL_VIEW: buildMailView(*this); break;
    case S_COMPOSE: buildCompose(*this); break;
    case S_KEYBOARD: buildKeyboard(*this); break;
    case S_DEVICE: buildDevice(*this); break;
    case S_WIFI: buildWifi(*this); break;
    case S_RADIO: buildRadio(*this); break;
    case S_ANNOUNCE: buildAnnounce(*this); break;
    case S_LEVEL: buildLevel(*this); break;
    case S_COVER: buildCover(*this); break;
    case S_STILL: buildStill(*this); break;
    case S_CAMERAS: buildCameras(*this); break;
    case S_TIMER: buildTimer(*this); break;
    }
    if (list) {
        lv_obj_update_layout(list);
        if (keep > 0) lv_obj_scroll_to_y(list, keep, LV_ANIM_OFF);
        curveList(list);
    }
    shownRevision = m.revision;
    lastClock = m.dev.clock;
    dirty = false;
}

int Impl::pages() const
{
    if (screen == S_YARBO) return 5;
    if (screen == S_HEAT) return m.heat.empty() ? 1 : (int) m.heat.size();
    return 1;
}

void Impl::swipe(int dir)
{
    int n = pages();
    if (n < 2) return;
    int next = page + dir;
    if (next < 0 || next >= n) return;
    if (screen == S_HEAT) flushHeat();
    go(screen, next);
}

void Impl::back()
{
    if (finding) {
        closeFind();
        return;
    }
    if (alert >= 0) {
        closeAlert();
        return;
    }
    switch (screen) {
    case S_SETUP:
    case S_UPDATE:
    case S_LOCK: return;
    case S_MENU: lock(); return;
    case S_YARBO:
    case S_LYMOW:
    case S_VACUUM: go(S_ROBOTS); return;
    case S_ZONES: go(S_LYMOW); return;
    case S_ROOMS: go(S_VACUUM); return;
    case S_TV:
    case S_LEVEL:
    case S_COVER: go(S_HOUSE); return;
    case S_STILL:
        if (stillReturn == S_CAMERAS) go(S_CAMERAS);
        else lock();
        return;
    case S_CAMERAS: go(S_DEVICE); return;
    case S_TIMER: go(S_DEVICE); return;
    case S_MAIL_VIEW:
    case S_COMPOSE: go(S_MAIL); return;
    case S_KEYBOARD: go(kbReturn); return;
    case S_WIFI: go(S_DEVICE); return;
    case S_RADIO:
        if (radioReturn == S_LOCK) lock();
        else go(radioReturn);
        return;
    case S_ANNOUNCE:
        if (talking) {
            talking = false;
            if (host.micDiscard) host.micDiscard();
        }
        go(announceReturn);
        return;
    default: go(S_MENU); return;
    }
}

void Impl::lock()
{
    locked = true;
    go(S_LOCK);
}

void Impl::unlock()
{
    locked = false;
    lastInput = now;
    openPage(m.prefs.unlockPage);
}

void Impl::openMenu(int id)
{
    static const Screen map[M_COUNT] = {S_ROBOTS, S_NOTE, S_POWER, S_MAIL, S_DEVICE, S_HOUSE, S_HEAT, S_ACCESS};
    if (id < 0 || id >= M_COUNT) {
        go(S_MENU);
        return;
    }
    auto items = m.menu();
    for (size_t i = 0; i < items.size(); i++) {
        if (items[i] == id) menuSel = (int) i;
    }
    go(map[id]);
}

void Impl::openPage(const std::string &p)
{
    if (p == "lock") {
        lock();
        return;
    }
    if (p == "yarbo") {
        go(S_YARBO);
        return;
    }
    if (p == "lymow") {
        go(S_LYMOW);
        return;
    }
    int id = menuFromKey(p);
    if (id < 0 || !m.prefs.visible[id]) go(S_MENU);
    else openMenu(id);
}

void Impl::send(const std::string &payload, Action rollback, Action apply)
{
    if (!host.post) return;
    uint32_t id = nextCmd++;
    if (apply) apply();
    pending.push_back({id, rollback, apply, 0});
    host.post(id, payload);
    dirty = true;
}

void Impl::flushHeat()
{
    if (pendingHeatId.empty()) return;
    std::string id = pendingHeatId;
    float before = heatBefore;
    pendingHeatId.clear();
    for (auto &h : m.heat) {
        if (h.id != id) continue;
        float v = h.set;
        Model *mm = &m;
        auto setter = [mm, id](float val) {
            return [mm, id, val]() {
                for (auto &x : mm->heat) if (x.id == id) x.set = val;
            };
        };
        send(cmd::setpoint(id, v), setter(before), setter(v));
        return;
    }
}

void Impl::toast(const std::string &text)
{
    if (toastBox) lv_obj_delete(toastBox);
    toastBox = box(lv_layer_top(), 0, 0, LV_SIZE_CONTENT, LV_SIZE_CONTENT, hex(0x3A3C42), 22);
    lv_obj_set_style_pad_hor(toastBox, 20, 0);
    lv_obj_set_style_pad_ver(toastBox, 10, 0);
    lv_obj_t *l = label(toastBox, text.substr(0, 80), 16, th.text);
    lv_obj_set_style_max_width(l, 260, 0);
    lv_obj_set_style_text_align(l, LV_TEXT_ALIGN_CENTER, 0);
    lv_obj_align(toastBox, LV_ALIGN_BOTTOM_MID, 0, -60);
    toastUntil = now + 2600;
}

void Impl::keyboard(const std::string &t, const std::string &initial, int maxLen, std::function<void(const std::string &)> done)
{
    kbTitle = t;
    draft = initial;
    kbMax = maxLen;
    kbDone = std::move(done);
    kbReturn = screen;
    kbShift = false;
    kbSym = false;
    go(S_KEYBOARD);
}

void Impl::showAlert(int id)
{
    if (id < 0 || id >= A_COUNT || screen == S_UPDATE || screen == S_SETUP) return;
    const AlertCfg &a = m.prefs.alerts[id];
    if (a.beep && !nightHours(m)) tone(id == A_MESSAGE ? Tone::Message : Tone::Alert);
    if (!a.flash && !on) return;
    timerDone = false;
    if (overlay) lv_obj_delete(overlay);
    overlay = nullptr;
    alert = id;
    alertUntil = now + (id == A_MESSAGE ? 12000 : 30000);
    setAwake(true);
    if (host.brightness) host.brightness(m.prefs.brightness);
    lastInput = now;
    buildAlert(*this);
}

void Impl::closeAlert()
{
    if (overlay) lv_obj_delete(overlay);
    overlay = nullptr;
    alert = -1;
    if (host.brightness) host.brightness(nightClock ? m.prefs.nightClockBrightness : m.prefs.brightness);
}

void Impl::showTimerDone()
{
    if (screen == S_UPDATE || screen == S_SETUP || alert >= 0) return;
    if (overlay) lv_obj_delete(overlay);
    overlay = nullptr;
    timerDone = true;
    timerDoneUntil = now + 30000;
    setAwake(true);
    if (host.brightness) host.brightness(m.prefs.brightness);
    lastInput = now;
    buildTimerDone(*this);
}

void Impl::showFind()
{
    if (screen == S_UPDATE || screen == S_SETUP) return;
    if (alert >= 0) closeAlert();
    if (timerDone) closeTimerDone();
    if (overlay) lv_obj_delete(overlay);
    overlay = nullptr;
    finding = true;
    findingUntil = now + 30000;
    setAwake(true);
    if (host.brightness) host.brightness(m.prefs.brightness);
    lastInput = now;
    locked = false;
    buildFind(*this);
    if (nightHours(m)) findBeepAt = now + 1500;
    else {
        findBeepAt = 0;
        tone(Tone::Alert, true);
    }
    send(cmd::simple("round_found"));
}

void Impl::closeFind()
{
    if (!finding) return;
    if (overlay) lv_obj_delete(overlay);
    overlay = nullptr;
    finding = false;
    findBeepAt = 0;
    if (host.brightness) host.brightness(nightClock ? m.prefs.nightClockBrightness : m.prefs.brightness);
}

void Impl::closeTimerDone()
{
    if (!timerDone) return;
    if (overlay) lv_obj_delete(overlay);
    overlay = nullptr;
    timerDone = false;
    if (host.brightness) host.brightness(nightClock ? m.prefs.nightClockBrightness : m.prefs.brightness);
}

void Impl::setAwake(bool awake)
{
    if (awake == on) return;
    on = awake;
    if (awake) {
        heldOff = false;
        lastInput = now;
        dirty = true;
        if (host.brightness) host.brightness(m.prefs.brightness);
    } else {
        sleepAt = now;
        flushHeat();
        if (finding) closeFind();
        if (alert >= 0) closeAlert();
        if (timerDone) closeTimerDone();
    }
    if (host.display) host.display(awake);
}

Robot *Impl::robot()
{
    for (auto &r : m.robots) if (r.id == robotId) return &r;
    return nullptr;
}

static bool inChipRow(lv_obj_t *o)
{
    for (; o; o = lv_obj_get_parent(o)) {
        if (lv_obj_has_flag(o, LV_OBJ_FLAG_USER_1) || lv_obj_has_flag(o, LV_OBJ_FLAG_USER_2)) return true;
    }
    return false;
}

static void indevEvent(lv_event_t *e)
{
    Impl *u = (Impl *) lv_event_get_user_data(e);
    lv_indev_t *in = (lv_indev_t *) lv_event_get_current_target(e);
    lv_point_t p;
    lv_indev_get_point(in, &p);
    u->lastInput = u->now;
    if (lv_event_get_code(e) == LV_EVENT_PRESSED) {
        u->pressX = p.x;
        u->pressY = p.y;
        u->pressing = true;
        u->menuDrag = inChipRow((lv_obj_t *) lv_event_get_param(e));
        return;
    }
    if (!u->pressing) return;
    u->pressing = false;
    if (u->finding || u->alert >= 0 || u->timerDone || u->screen == S_KEYBOARD) return;
    int dx = p.x - u->pressX, dy = p.y - u->pressY;
    if (u->screen == S_LOCK) {
        if (dy < -60 && abs(dy) > abs(dx)) u->unlock();
        return;
    }
    if (u->menuDrag || abs(dx) < 70 || abs(dx) < abs(dy) * 3 / 2) return;
    if (u->screen == S_MENU) return;
    if (dx > 0 && u->pressX < 80) u->back();
    else u->swipe(dx < 0 ? 1 : -1);
}

Ui::Ui(Model &model, Host host) : impl(new Impl(model, std::move(host))) {}

void Ui::begin()
{
    Impl &u = *impl;
    u.applyTheme();
    u.root = lv_screen_active();
    lv_obj_remove_style_all(u.root);
    lv_obj_set_style_bg_color(u.root, u.th.bg, 0);
    lv_obj_set_style_bg_opa(u.root, LV_OPA_COVER, 0);
    lv_obj_remove_flag(u.root, LV_OBJ_FLAG_SCROLLABLE);
    u.body = clear(u.root, 0, 0, SZ, SZ);
    lv_obj_add_flag(u.body, LV_OBJ_FLAG_CLICKABLE);
    for (lv_indev_t *in = lv_indev_get_next(nullptr); in; in = lv_indev_get_next(in)) {
        lv_indev_add_event_cb(in, indevEvent, LV_EVENT_PRESSED, &u);
        lv_indev_add_event_cb(in, indevEvent, LV_EVENT_RELEASED, &u);
    }
    u.screen = u.m.dev.configured ? S_LOCK : S_SETUP;
    u.locked = true;
    if (u.host.brightness) u.host.brightness(u.m.prefs.brightness);
    u.rebuild();
}

void Ui::tick(uint32_t nowMs)
{
    Impl &u = *impl;
    if (!u.now) u.lastInput = nowMs;
    u.now = nowMs;
    Model &m = u.m;

    if (!u.pendingHeatId.empty() && after(nowMs, u.heatSendAt)) u.flushHeat();
    u.pending.erase(std::remove_if(u.pending.begin(), u.pending.end(),
                                   [nowMs](const Pending &p) { return p.until && after(nowMs, p.until); }),
                    u.pending.end());
    if (u.toastBox && after(nowMs, u.toastUntil)) {
        lv_obj_delete(u.toastBox);
        u.toastBox = nullptr;
    }
    if (u.alert >= 0 && after(nowMs, u.alertUntil)) u.closeAlert();
    if (u.timerDone && after(nowMs, u.timerDoneUntil)) u.closeTimerDone();
    if (u.finding && u.findBeepAt && after(nowMs, u.findBeepAt)) {
        u.findBeepAt = 0;
        u.tone(Tone::Alert, true);
    }
    if (u.finding && after(nowMs, u.findingUntil)) u.closeFind();
    bool low = m.dev.battery >= 0 && m.dev.battery <= 20 && !m.dev.charging;
    if (low && !u.lowWarned) {
        u.lowWarned = true;
        u.toast("Low battery, recharge");
        u.setAwake(true);
    } else if (!low) {
        u.lowWarned = false;
    }

    bool fixed = u.screen == S_SETUP || u.screen == S_UPDATE;
    if (!fixed) {
        uint32_t idle = nowMs - u.lastInput;
        if (!u.locked && idle > (uint32_t) m.prefs.lockAfter * 1000) u.lock();
        if (!nightClockHours(m)) u.nightClockOff = false;
        bool night = nightClockDue(m) && u.alert < 0 && !u.timerDone && !u.finding && !u.nightClockOff;
        if (night && u.locked && !u.heldOff) {
            if (!u.nightClock) {
                u.nightClock = true;
                u.dirty = true;
            }
            if (!u.on) u.setAwake(true);
            if (u.host.brightness) u.host.brightness(m.prefs.nightClockBrightness);
        } else if (u.nightClock) {
            u.nightClock = false;
            if (u.on && u.host.brightness) u.host.brightness(m.prefs.brightness);
            u.dirty = true;
        }
        if (u.on && u.alert < 0 && !u.timerDone && !u.finding && !night && idle > (uint32_t) m.prefs.screenOff * 1000) {
            if (!u.locked) u.lock();
            u.setAwake(false);
        }
        if (u.timerOn && after(nowMs, u.timerEnds)) {
            u.timerOn = false;
            bool flash = m.prefs.timerAction == "flash" || m.prefs.timerAction == "both" || m.prefs.timerAction == "off";
            bool beep = m.prefs.timerAction != "flash";
            if (beep) u.tone(Tone::Alert);
            u.setAwake(true);
            if (flash) u.showTimerDone();
            else u.toast("Timer finished");
            u.dirty = true;
        }
    }
    if (!u.on) return;

    if (u.pressing) {
        lv_indev_t *in = lv_indev_get_next(nullptr);
        if (!in || lv_indev_get_state(in) == LV_INDEV_STATE_RELEASED) u.pressing = false;
        else u.lastInput = nowMs;
    }
    bool scrolling = u.list && lv_obj_is_scrolling(u.list);
    if (u.talking || u.announceSending) u.lastInput = nowMs;
    if (!u.dirty && m.revision != u.shownRevision && u.screen != S_KEYBOARD && !u.talking && !u.announceSending) {
        if (!u.pressing && !scrolling) u.dirty = true;
    }
    if (u.dirty && !u.pressing && !u.talking) u.rebuild();
    if (u.screen == S_ANNOUNCE) u.updateTalk();
    if (u.screen == S_TIMER && u.timerOn) {
        int left = u.timerEnds > nowMs ? (int) ((u.timerEnds - nowMs) / 1000) : 0;
        if (left != u.timerShown) {
            u.timerShown = left;
            u.dirty = true;
        }
    }
    if (u.clockLabel && u.lastClock != m.dev.clock) {
        u.lastClock = m.dev.clock;
        lv_label_set_text(u.clockLabel, m.dev.clock.c_str());
    }
}

void Ui::statusApplied(const ApplyResult &r)
{
    Impl &u = *impl;
    for (auto &p : u.pending) {
        if (p.apply) p.apply();
    }
    if (!u.pendingHeatId.empty()) {
        for (auto &h : u.m.heat) if (h.id == u.pendingHeatId) h.set = u.heatTarget;
    }
    if (u.on && u.alert < 0 && u.host.brightness) {
        u.host.brightness(u.nightClock ? u.m.prefs.nightClockBrightness : u.m.prefs.brightness);
    }
    if (r.raisedCount > 0) {
        int pick = r.raised[0];
        for (int i = 0; i < r.raisedCount; i++) {
            if (r.raised[i] != A_MESSAGE) {
                pick = r.raised[i];
                break;
            }
        }
        u.showAlert(pick);
    }
    if (r.find) u.showFind();
    if (r.cameraAlert && u.m.prefs.featCamera && !u.m.cameraAlertId.empty()) {
        u.stillReturn = S_LOCK;
        u.stillWait = true;
        u.m.still.clear();
        u.m.stillFor = u.m.cameraAlertId;
        if (u.host.fetchStill) u.host.fetchStill(u.m.cameraAlertId);
        u.setAwake(true);
        u.locked = false;
        u.go(S_STILL);
    }
}

void Ui::stillArrived(bool ok)
{
    Impl &u = *impl;
    u.stillWait = false;
    if (!ok) u.toast("No camera picture");
    u.dirty = true;
}

void Ui::gesture()
{
    Impl &u = *impl;
    if (!u.m.prefs.featGesture || u.screen == S_SETUP || u.screen == S_UPDATE) return;
    u.setAwake(true);
    u.lastInput = u.now;
    u.locked = false;
    const std::string &act = u.m.prefs.gestureAction;
    if (act == "radio") {
        u.radioReturn = S_MENU;
        u.go(S_RADIO);
    } else if (act == "announce") {
        u.announceReturn = S_DEVICE;
        u.go(S_ANNOUNCE);
    } else if (act == "all_off" && u.m.prefs.featAllOff) {
        u.send(cmd::simple("home_all_off"));
        u.toast("Turning assigned lights off");
        u.go(S_HOUSE);
    } else {
        u.openMenu(M_HOUSE);
    }
    u.rebuild();
}

void Ui::commandDone(uint32_t id, bool ok, const std::string &error)
{
    Impl &u = *impl;
    for (size_t i = 0; i < u.pending.size(); i++) {
        if (u.pending[i].id != id) continue;
        if (ok) {
            if (u.pending[i].apply) u.pending[i].until = (u.now + ROUND_HOLD_MS) | 1;
            else u.pending.erase(u.pending.begin() + i);
            if (id == u.announceCmd) {
                u.announceSending = false;
                u.announceCmd = 0;
                u.toast("Announcement sent");
            }
        } else {
            Action rb = u.pending[i].rollback;
            u.pending.erase(u.pending.begin() + i);
            if (rb) rb();
            if (id == u.announceCmd) {
                u.announceSending = false;
                u.announceCmd = 0;
            }
            u.toast(error.empty() ? "Command failed" : error);
        }
        u.dirty = true;
        return;
    }
}

void Ui::back()
{
    impl->lastInput = impl->now;
    impl->back();
}

void Ui::togglePower()
{
    Impl &u = *impl;
    if (u.screen == S_UPDATE) return;
    if (u.on) {
        if (u.screen != S_SETUP) u.lock();
        if (u.nightClock) u.nightClockOff = true;
        u.heldOff = true;
        u.nightClock = false;
        u.setAwake(false);
    } else {
        u.heldOff = false;
        u.setAwake(true);
    }
}

void Ui::radioChanged(bool on, const std::string &name, bool announce, int volume)
{
    Impl &u = *impl;
    Device &d = u.m.dev;
    bool started = on && (!d.radioOn || d.radioAnnounce != announce || d.radioName != name);
    d.radioOn = on;
    d.radioAnnounce = on && announce;
    d.radioName = name;
    d.radioVolume = volume;
    u.m.revision++;
    if (!on && u.screen == S_RADIO) u.back();
    if (started && announce && u.screen != S_UPDATE && u.screen != S_SETUP) {
        if (!(u.m.prefs.quietNight && (u.m.night || u.m.quiet))) u.setAwake(true);
        u.toast("Announcement");
    }
}

void Ui::wake()
{
    Impl &u = *impl;
    if (u.screen != S_SETUP && u.screen != S_UPDATE) u.lock();
    u.setAwake(true);
}
bool Ui::awake() const { return impl->on; }

void Ui::open(Screen s, int page)
{
    Impl &u = *impl;
    u.locked = s == S_LOCK || s == S_SETUP;
    u.lastInput = u.now;
    u.go(s, page);
    u.rebuild();
}

void Ui::showAlert(int id) { impl->showAlert(id); }
void Ui::toast(const std::string &text) { impl->toast(text); }
Screen Ui::screen() const { return impl->screen; }

}  // namespace roundui

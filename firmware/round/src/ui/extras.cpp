#include <cstdio>

#include "ui_internal.h"

namespace roundui {

static HomeItem *findHome(Model &m, const std::string &id)
{
    for (auto &h : m.home) {
        if (h.id == id) return &h;
    }
    return nullptr;
}

static bool inHours(const std::string &clock, const std::string &start, const std::string &end)
{
    if (clock.size() < 5 || start.size() < 5 || end.size() < 5 || start == end) return false;
    if (start < end) return clock >= start && clock < end;
    return clock >= start || clock < end;
}

bool nightClockHours(const Model &m)
{
    if (!m.prefs.featNightClock) return false;
    if (m.prefs.nightClockFollow && m.boardOn) return m.night;
    return inHours(m.dev.clock, m.prefs.nightClockStart, m.prefs.nightClockEnd);
}

bool nightClockDue(const Model &m)
{
    return m.dev.charging && nightClockHours(m);
}

bool nightHours(const Model &m)
{
    if (m.night || m.quiet) return true;
    if (m.prefs.nightClockFollow && m.boardOn) return false;
    return inHours(m.dev.clock, m.prefs.nightClockStart, m.prefs.nightClockEnd);
}

void buildLevel(Ui::Impl &u)
{
    Ui::Impl *p = &u;
    HomeItem *item = findHome(u.m, u.homePick);
    if (!item) {
        title(u, "Level");
        empty(u, I_BULB, "That light is not on this House list.");
        return;
    }
    std::string id = item->id;
    int level = item->brightness >= 0 ? item->brightness : (item->on ? 100 : 1);
    title(u, item->name);
    centered(u.body, std::to_string(level) + "%", 150, 48, u.th.text, 240);
    roundBtn(u, u.body, I_MINUS, "", CX - 90, 280, 72, u.th.surface2, u.th.text, [p, id]() {
        HomeItem *row = findHome(p->m, id);
        if (!row) return;
        int next = (row->brightness >= 0 ? row->brightness : 50) - 10;
        if (next < 1) next = 1;
        row->brightness = next;
        row->on = true;
        p->send(cmd::level(id, next));
        p->refresh();
    });
    roundBtn(u, u.body, I_PLUS, "", CX + 90, 280, 72, u.th.surface2, u.th.text, [p, id]() {
        HomeItem *row = findHome(p->m, id);
        if (!row) return;
        int next = (row->brightness >= 0 ? row->brightness : 50) + 10;
        if (next > 100) next = 100;
        row->brightness = next;
        row->on = true;
        p->send(cmd::level(id, next));
        p->refresh();
    });
}

void buildCover(Ui::Impl &u)
{
    Ui::Impl *p = &u;
    HomeItem *item = findHome(u.m, u.homePick);
    if (!item) {
        title(u, "Cover");
        empty(u, I_WINDOW, "That cover is not on this House list.");
        return;
    }
    std::string id = item->id;
    title(u, item->name);
    std::string pos = item->openPct >= 0 ? std::to_string(item->openPct) + "% open" : (item->on ? "Open" : "Closed");
    centered(u.body, pos, 100, 22, u.th.dim, 260);
    pill(u, u.body, "Open", CX, 170, 180, true, nullptr, [p, id]() {
        p->send(cmd::cover(id, "open"));
        p->toast("Opening");
    });
    pill(u, u.body, "Stop", CX, 230, 180, false, [p, id]() {
        p->send(cmd::cover(id, "stop"));
        p->toast("Stopped");
    });
    pill(u, u.body, "Close", CX, 290, 180, false, nullptr, [p, id]() {
        p->send(cmd::cover(id, "close"));
        p->toast("Closing");
    });
    if (item->openPct >= 0) {
        roundBtn(u, u.body, I_MINUS, "", CX - 80, 370, 64, u.th.surface2, u.th.text, [p, id]() {
            HomeItem *row = findHome(p->m, id);
            if (!row) return;
            int next = (row->openPct >= 0 ? row->openPct : 50) - 10;
            if (next < 0) next = 0;
            row->openPct = next;
            p->send(cmd::cover(id, "position", next));
            p->refresh();
        });
        roundBtn(u, u.body, I_PLUS, "", CX + 80, 370, 64, u.th.surface2, u.th.text, [p, id]() {
            HomeItem *row = findHome(p->m, id);
            if (!row) return;
            int next = (row->openPct >= 0 ? row->openPct : 50) + 10;
            if (next > 100) next = 100;
            row->openPct = next;
            p->send(cmd::cover(id, "position", next));
            p->refresh();
        });
    }
}

void buildStill(Ui::Impl &u)
{
    title(u, u.m.cameraAlertName.empty() ? "Camera" : u.m.cameraAlertName);
    if (u.m.still.empty()) {
        empty(u, I_WINDOW, u.stillWait ? "Getting the picture" : "No picture yet");
        return;
    }
    u.stillCopy = u.m.still;
    lv_image_dsc_t &d = u.stillDsc;
    d = lv_image_dsc_t{};
    d.header.magic = LV_IMAGE_HEADER_MAGIC;
    d.header.cf = LV_COLOR_FORMAT_RGB565;
    d.header.w = u.m.stillW;
    d.header.h = u.m.stillH;
    d.header.stride = u.m.stillW * 2;
    d.data_size = u.stillCopy.size() * 2;
    d.data = (const uint8_t *) u.stillCopy.data();
    lv_obj_t *img = lv_image_create(u.body);
    lv_image_set_src(img, &d);
    int scale = 256;
    if (u.m.stillW > 0) scale = 280 * 256 / u.m.stillW;
    lv_image_set_scale(img, scale);
    lv_obj_set_pos(img, CX - (u.m.stillW * scale / 256) / 2, 150);
    if (!u.m.cameraAlertKind.empty()) {
        centered(u.body, u.m.cameraAlertKind == "person" ? "Person" : "Motion", 360, 18, u.th.dim, 240);
    }
}

void buildCameras(Ui::Impl &u)
{
    Ui::Impl *p = &u;
    title(u, "Camera");
    if (!u.m.dev.panelUp) {
        empty(u, I_WINDOW, "Panel offline");
        return;
    }
    if (u.m.cameras.empty()) {
        empty(u, I_WINDOW, "No cameras on the panel");
        return;
    }
    lv_obj_t *l = scrollList(u, 76, SZ);
    for (auto &cam : u.m.cameras) {
        std::string id = cam.id;
        std::string name = cam.name.empty() ? cam.id : cam.name;
        row(u, l, I_WINDOW, name, "Latest picture", "", false, u.th.accent, [p, id, name]() {
            p->stillReturn = S_CAMERAS;
            p->stillWait = true;
            p->m.still.clear();
            p->m.stillFor = id;
            p->m.cameraAlertName = name;
            p->m.cameraAlertKind.clear();
            if (p->host.fetchStill) p->host.fetchStill(id);
            p->go(S_STILL);
        });
    }
}

void buildFind(Ui::Impl &u)
{
    Ui::Impl *p = &u;
    u.overlay = box(lv_layer_top(), 0, 0, SZ, SZ, u.th.bg, 0);
    lv_obj_t *o = u.overlay;
    lv_obj_t *ring = arc(o, 460, 18, 100, u.th.cyan, u.th.cyan, 0, 360);
    lv_anim_t an;
    lv_anim_init(&an);
    lv_anim_set_var(&an, ring);
    lv_anim_set_exec_cb(&an, [](void *x, int32_t v) { lv_obj_set_style_opa((lv_obj_t *) x, (lv_opa_t) v, 0); });
    lv_anim_set_values(&an, 255, 50);
    lv_anim_set_duration(&an, 600);
    lv_anim_set_playback_duration(&an, 600);
    lv_anim_set_repeat_count(&an, LV_ANIM_REPEAT_INFINITE);
    lv_anim_start(&an);
    lv_obj_set_pos(icon(o, I_HOUSE, 64, u.th.cyan), CX - 32, 140);
    centered(o, "Here I am", 230, 28, u.th.text, 330);
    if (nightHours(u.m)) centered(o, "Night hours", 280, 18, u.th.amber, 240);
    centered(o, "Tap to dismiss", 340, 16, u.th.cyan, 240);
    onTap(o, [p]() { p->closeFind(); });
}

static void setTimerMinutes(Ui::Impl *p, int minutes)
{
    if (minutes < 1) minutes = 1;
    if (minutes > 180) minutes = 180;
    int before = p->m.prefs.timerMinutes;
    if (minutes == before) return;
    Model *mm = &p->m;
    auto set = [mm](int v) {
        return [mm, v]() { mm->prefs.timerMinutes = v; };
    };
    p->optimistic(cmd::timerMinutes(minutes), set(minutes), set(before));
}

void buildTimer(Ui::Impl &u)
{
    Ui::Impl *p = &u;
    title(u, "Timer");
    int left = 0;
    if (u.timerOn && u.timerEnds > u.now) left = (int) ((u.timerEnds - u.now + 999) / 1000);
    char shown[16];
    snprintf(shown, sizeof shown, "%d:%02d", left / 60, left % 60);
    centered(u.body, u.timerOn ? shown : std::to_string(u.m.prefs.timerMinutes) + " min", 140, 48, u.th.text, 260);
    const char *done = "Then beeps";
    if (u.m.prefs.timerAction == "flash") done = "Then flashes the screen";
    else if (u.m.prefs.timerAction == "both" || u.m.prefs.timerAction == "off") done = "Then beeps and flashes the screen";
    centered(u.body, done, 196, 16, u.th.dim, 300);
    if (!u.timerOn) {
        roundBtn(u, u.body, I_MINUS, "", CX - 90, 270, 72, u.th.surface2, u.th.text, [p]() {
            setTimerMinutes(p, p->m.prefs.timerMinutes - 1);
        }, [p]() {
            setTimerMinutes(p, p->m.prefs.timerMinutes - 5);
        });
        roundBtn(u, u.body, I_PLUS, "", CX + 90, 270, 72, u.th.surface2, u.th.text, [p]() {
            setTimerMinutes(p, p->m.prefs.timerMinutes + 1);
        }, [p]() {
            setTimerMinutes(p, p->m.prefs.timerMinutes + 5);
        });
    }
    if (u.timerOn) {
        pill(u, u.body, "Stop", CX, 340, 180, true, [p]() {
            p->timerOn = false;
            p->refresh();
        });
    } else {
        pill(u, u.body, "Start", CX, 360, 180, true, [p]() {
            p->timerOn = true;
            p->timerEnds = p->now + (uint32_t) p->m.prefs.timerMinutes * 60000;
            p->refresh();
        });
    }
}

}  // namespace roundui

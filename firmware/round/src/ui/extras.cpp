#include <algorithm>
#include <cmath>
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

static int clampLight(int v, int lo, int hi) { return v < lo ? lo : v > hi ? hi : v; }

static bool parseHex(const std::string &hex, int &r, int &g, int &b)
{
    const char *p = hex.c_str();
    if (*p == '#') p++;
    if (strlen(p) != 6) return false;
    char *end = nullptr;
    unsigned long v = strtoul(p, &end, 16);
    if (!end || *end) return false;
    r = (int) ((v >> 16) & 255);
    g = (int) ((v >> 8) & 255);
    b = (int) (v & 255);
    return true;
}

static void rgbToHs(int r, int g, int b, int &h, int &s)
{
    int mx = std::max(r, std::max(g, b));
    int mn = std::min(r, std::min(g, b));
    int d = mx - mn;
    s = mx == 0 ? 0 : d * 100 / mx;
    if (d == 0) {
        h = 0;
        return;
    }
    float hf;
    if (mx == r) hf = 60.f * fmodf((g - b) / (float) d, 6.f);
    else if (mx == g) hf = 60.f * ((b - r) / (float) d + 2.f);
    else hf = 60.f * ((r - g) / (float) d + 4.f);
    if (hf < 0) hf += 360.f;
    h = (int) (hf + 0.5f);
    if (h >= 360) h = 0;
}

static void hsToRgb(int h, int s, int &r, int &g, int &b)
{
    h = clampLight(h, 0, 359);
    float sat = clampLight(s, 0, 100) / 100.f;
    float x = sat * (1.f - fabsf(fmodf(h / 60.f, 2.f) - 1.f));
    float m = 1.f - sat;
    float rp = 0, gp = 0, bp = 0;
    if (h < 60) { rp = sat; gp = x; }
    else if (h < 120) { rp = x; gp = sat; }
    else if (h < 180) { gp = sat; bp = x; }
    else if (h < 240) { gp = x; bp = sat; }
    else if (h < 300) { rp = x; bp = sat; }
    else { rp = sat; bp = x; }
    r = (int) ((rp + m) * 255.f + 0.5f);
    g = (int) ((gp + m) * 255.f + 0.5f);
    b = (int) ((bp + m) * 255.f + 0.5f);
}

static std::string rgbHex(int r, int g, int b)
{
    char buf[8];
    snprintf(buf, sizeof buf, "#%02x%02x%02x", r, g, b);
    return buf;
}

struct ColourPick {
    Ui::Impl *u = nullptr;
    std::string id;
    lv_obj_t *hue = nullptr;
    lv_obj_t *sat = nullptr;
    lv_obj_t *swatch = nullptr;
};

static void paintSwatch(ColourPick *pick)
{
    if (!pick || !pick->swatch || !pick->hue || !pick->sat) return;
    int r, g, b;
    hsToRgb(lv_slider_get_value(pick->hue), lv_slider_get_value(pick->sat), r, g, b);
    lv_obj_set_style_bg_color(pick->swatch, hex(((uint32_t) r << 16) | ((uint32_t) g << 8) | (uint32_t) b), 0);
}

static void colourEvent(lv_event_t *e)
{
    ColourPick *pick = (ColourPick *) lv_event_get_user_data(e);
    lv_event_code_t code = lv_event_get_code(e);
    if (code == LV_EVENT_DELETE) {
        if (lv_event_get_target(e) == pick->hue) delete pick;
        return;
    }
    paintSwatch(pick);
    if (code != LV_EVENT_RELEASED || !pick->u) return;
    int r, g, b;
    hsToRgb(lv_slider_get_value(pick->hue), lv_slider_get_value(pick->sat), r, g, b);
    std::string hexColour = rgbHex(r, g, b);
    HomeItem *row = findHome(pick->u->m, pick->id);
    if (row) {
        row->colorHex = hexColour;
        row->on = true;
    }
    pick->u->send(cmd::colour(pick->id, hexColour));
}

struct KelvinPick {
    Ui::Impl *u = nullptr;
    std::string id;
    lv_obj_t *slider = nullptr;
    lv_obj_t *label = nullptr;
    int min = 2000;
    int max = 6500;
};

static int snapKelvin(int v, int lo, int hi)
{
    v = clampLight(v, lo, hi);
    int snapped = ((v + 25) / 50) * 50;
    return clampLight(snapped, lo, hi);
}

static void kelvinEvent(lv_event_t *e)
{
    KelvinPick *pick = (KelvinPick *) lv_event_get_user_data(e);
    lv_event_code_t code = lv_event_get_code(e);
    if (code == LV_EVENT_DELETE) {
        delete pick;
        return;
    }
    int value = snapKelvin(lv_slider_get_value(pick->slider), pick->min, pick->max);
    if (pick->label) lv_label_set_text(pick->label, (std::to_string(value) + " K").c_str());
    if (code != LV_EVENT_RELEASED || !pick->u) return;
    lv_slider_set_value(pick->slider, value, LV_ANIM_OFF);
    HomeItem *row = findHome(pick->u->m, pick->id);
    if (row) row->colorTemp = value;
    pick->u->send(cmd::kelvin(pick->id, value));
}

static lv_obj_t *lightSlider(Ui::Impl &u, int y, int min, int max, int value)
{
    lv_obj_t *s = lv_slider_create(u.body);
    lv_obj_set_size(s, 280, 28);
    lv_obj_set_pos(s, CX - 140, y);
    lv_slider_set_range(s, min, max);
    lv_slider_set_value(s, clampLight(value, min, max), LV_ANIM_OFF);
    lv_obj_add_flag(s, LV_OBJ_FLAG_USER_2);
    lv_obj_set_style_bg_color(s, u.th.surface2, LV_PART_MAIN);
    lv_obj_set_style_bg_opa(s, LV_OPA_COVER, LV_PART_MAIN);
    lv_obj_set_style_bg_color(s, u.th.accent, LV_PART_INDICATOR);
    lv_obj_set_style_bg_opa(s, LV_OPA_COVER, LV_PART_INDICATOR);
    lv_obj_set_style_bg_color(s, u.th.text, LV_PART_KNOB);
    lv_obj_set_style_pad_all(s, 6, LV_PART_KNOB);
    lv_obj_set_style_radius(s, LV_RADIUS_CIRCLE, LV_PART_MAIN);
    lv_obj_set_style_radius(s, LV_RADIUS_CIRCLE, LV_PART_INDICATOR);
    lv_obj_set_style_radius(s, LV_RADIUS_CIRCLE, LV_PART_KNOB);
    return s;
}

static void brightnessButtons(Ui::Impl &u, const std::string &id, int y, int size)
{
    Ui::Impl *p = &u;
    roundBtn(u, u.body, I_MINUS, "", CX - 90, y, size, u.th.surface2, u.th.text, [p, id]() {
        HomeItem *row = findHome(p->m, id);
        if (!row) return;
        int next = (row->brightness >= 0 ? row->brightness : 50) - 10;
        if (next < 1) next = 1;
        row->brightness = next;
        row->on = true;
        p->send(cmd::level(id, next));
        p->refresh();
    });
    roundBtn(u, u.body, I_PLUS, "", CX + 90, y, size, u.th.surface2, u.th.text, [p, id]() {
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

void buildLevel(Ui::Impl &u)
{
    HomeItem *item = findHome(u.m, u.homePick);
    if (!item) {
        title(u, "Level");
        empty(u, I_BULB, "That light is not on this House list.");
        return;
    }
    std::string id = item->id;
    bool dim = item->dimmable || item->brightness >= 0;
    int level = item->brightness >= 0 ? item->brightness : (item->on ? 100 : 1);
    title(u, item->name);
    if (item->colorable) {
        int r = 255, g = 210, b = 122, h = 36, s = 52;
        if (parseHex(item->colorHex, r, g, b)) rgbToHs(r, g, b, h, s);
        lv_obj_t *swatch = box(u.body, CX - 28, 72, 56, 56, hex(((uint32_t) r << 16) | ((uint32_t) g << 8) | (uint32_t) b), LV_RADIUS_CIRCLE);
        centered(u.body, "Hue", 136, 14, u.th.dim, 120);
        lv_obj_t *hue = lightSlider(u, 156, 0, 359, h);
        centered(u.body, "Saturation", 196, 14, u.th.dim, 160);
        lv_obj_t *sat = lightSlider(u, 216, 0, 100, s);
        ColourPick *pick = new ColourPick{&u, id, hue, sat, swatch};
        lv_obj_add_event_cb(hue, colourEvent, LV_EVENT_VALUE_CHANGED, pick);
        lv_obj_add_event_cb(hue, colourEvent, LV_EVENT_RELEASED, pick);
        lv_obj_add_event_cb(hue, colourEvent, LV_EVENT_DELETE, pick);
        lv_obj_add_event_cb(sat, colourEvent, LV_EVENT_VALUE_CHANGED, pick);
        lv_obj_add_event_cb(sat, colourEvent, LV_EVENT_RELEASED, pick);
        if (dim) {
            centered(u.body, std::to_string(level) + "%", 262, 28, u.th.text, 160);
            brightnessButtons(u, id, 340, 64);
        }
        return;
    }
    if (item->colorCt) {
        int lo = item->colorTempMin > 0 ? item->colorTempMin : 2000;
        int hi = item->colorTempMax > lo ? item->colorTempMax : 6500;
        int kelvin = item->colorTemp > 0 ? item->colorTemp : 2700;
        kelvin = snapKelvin(kelvin, lo, hi);
        lv_obj_t *value = centered(u.body, std::to_string(kelvin) + " K", dim ? 120 : 150, 36, u.th.text, 220);
        int sliderY = dim ? 198 : 232;
        lv_obj_t *warm = label(u.body, "Warm", 14, u.th.dim);
        lv_obj_set_pos(warm, CX - 168, sliderY + 32);
        lv_obj_t *cool = label(u.body, "Cool", 14, u.th.dim);
        lv_obj_set_pos(cool, CX + 128, sliderY + 32);
        lv_obj_t *slider = lightSlider(u, sliderY, lo, hi, kelvin);
        KelvinPick *pick = new KelvinPick{&u, id, slider, value, lo, hi};
        lv_obj_add_event_cb(slider, kelvinEvent, LV_EVENT_VALUE_CHANGED, pick);
        lv_obj_add_event_cb(slider, kelvinEvent, LV_EVENT_RELEASED, pick);
        lv_obj_add_event_cb(slider, kelvinEvent, LV_EVENT_DELETE, pick);
        if (dim) {
            centered(u.body, std::to_string(level) + "%", 262, 28, u.th.text, 160);
            brightnessButtons(u, id, 340, 64);
        }
        return;
    }
    centered(u.body, std::to_string(level) + "%", 150, 48, u.th.text, 240);
    brightnessButtons(u, id, 280, 72);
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

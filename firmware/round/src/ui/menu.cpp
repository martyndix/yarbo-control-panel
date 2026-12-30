#include <cmath>

#include "ui_internal.h"

namespace roundui {

static std::string summary(Model &m, int id)
{
    switch (id) {
    case M_ROBOTS:
        if (m.yarboOn && m.yarbo.ok) return m.yarbo.name + " " + pct(m.yarbo.battery);
        return std::to_string(m.robots.size()) + " robots";
    case M_NOTE:
        if (m.boardLocked()) return m.night ? "Night mode" : "Quiet hours";
        return m.live.empty() ? "Vestaboard" : "Showing " + m.live;
    case M_POWER: return "Powerwall " + pct(m.powerPct);
    case M_MAIL: return m.unread() ? std::to_string(m.unread()) + " unread" : "No new mail";
    case M_DEVICE: return m.dev.radioOn ? "Playing " + m.dev.radioName : "Battery " + pct(m.dev.battery);
    case M_HOUSE: {
        int on = 0;
        for (auto &h : m.home) on += h.on && h.kind != "door" && h.kind != "hub";
        return std::to_string(on) + " of " + std::to_string(m.home.size()) + " on";
    }
    case M_HEAT:
        if (m.heat.empty()) return "No heaters";
        return m.heat[0].name + " " + temp(m.heat[0].temp);
    case M_ACCESS: {
        int open = 0;
        for (auto &a : m.access) open += a.open;
        return open ? std::to_string(open) + " open" : "All closed";
    }
    }
    return "";
}

struct MenuState {
    Ui::Impl *u;
    std::vector<int> items;
    std::vector<lv_obj_t *> btns;
    lv_obj_t *name, *sum, *glyph;
    bool dragged = false;
    lv_point_t start{};
};

static void paint(MenuState *s)
{
    Ui::Impl &u = *s->u;
    for (size_t i = 0; i < s->btns.size(); i++) {
        bool sel = (int) i == u.menuSel;
        lv_obj_t *b = s->btns[i];
        lv_obj_set_style_bg_color(b, sel ? u.th.accent : u.th.surface, 0);
        lv_obj_t *img = lv_obj_get_child(lv_obj_get_child(b, 0), 0);
        lv_obj_set_style_image_recolor(img, sel ? u.th.onAccent : u.th.text, 0);
    }
    int id = s->items[u.menuSel];
    lv_label_set_text(s->name, u.m.prefs.labels[id].c_str());
    lv_label_set_text(s->sum, summary(u.m, id).c_str());
    lv_obj_clean(s->glyph);
    if (id == M_ROBOTS && u.m.yarboOn) lv_obj_center(robotPic(s->glyph, yarboPic(u.m), PS_SMALL, 0, 0));
    else if (id == M_ROBOTS && u.m.lymowOn) lv_obj_center(robotPic(s->glyph, P_LYMOW, PS_SMALL, 0, 0));
    else lv_obj_center(icon(s->glyph, menuIcon(id), 44, u.th.accent));
}

static int nearest(MenuState *s, lv_point_t p)
{
    float a = atan2f((float) (p.x - CX), (float) (CX - p.y));
    if (a < 0) a += 2 * (float) M_PI;
    int n = (int) s->items.size();
    return ((int) lroundf(a / (2 * (float) M_PI / n))) % n;
}

static void menuEvent(lv_event_t *e)
{
    MenuState *s = (MenuState *) lv_event_get_user_data(e);
    lv_event_code_t c = lv_event_get_code(e);
    if (c == LV_EVENT_DELETE) {
        delete s;
        return;
    }
    lv_indev_t *in = lv_indev_active();
    if (!in) return;
    lv_point_t p;
    lv_indev_get_point(in, &p);
    Ui::Impl &u = *s->u;
    float r = hypotf((float) (p.x - CX), (float) (p.y - CX));
    if (c == LV_EVENT_PRESSED) {
        s->start = p;
        s->dragged = false;
        if (r > 125) {
            u.menuSel = nearest(s, p);
            paint(s);
        }
    } else if (c == LV_EVENT_PRESSING) {
        if (abs(p.x - s->start.x) + abs(p.y - s->start.y) > 20) s->dragged = true;
        if (s->dragged && r > 90) {
            int n = nearest(s, p);
            if (n != u.menuSel) {
                u.menuSel = n;
                u.tone(Tone::Click);
                paint(s);
            }
        }
    } else if (c == LV_EVENT_RELEASED && !s->dragged) {
        u.tone(Tone::Click);
        u.openMenu(s->items[u.menuSel]);
    }
}

void buildMenu(Ui::Impl &u)
{
    MenuState *s = new MenuState{&u, u.m.menu(), {}, nullptr, nullptr, nullptr};
    int n = (int) s->items.size();
    if (u.menuSel >= n) u.menuSel = 0;
    lv_obj_t *pad = clear(u.body, 0, 0, SZ, SZ);
    lv_obj_add_flag(pad, LV_OBJ_FLAG_CLICKABLE);
    lv_obj_add_event_cb(pad, menuEvent, LV_EVENT_PRESSED, s);
    lv_obj_add_event_cb(pad, menuEvent, LV_EVENT_PRESSING, s);
    lv_obj_add_event_cb(pad, menuEvent, LV_EVENT_RELEASED, s);
    lv_obj_add_event_cb(pad, menuEvent, LV_EVENT_DELETE, s);

    const int R = 178, B = 72;
    for (int i = 0; i < n; i++) {
        float a = 2 * (float) M_PI * i / n;
        int x = CX + (int) lroundf(R * sinf(a)), y = CX - (int) lroundf(R * cosf(a));
        lv_obj_t *b = box(pad, x - B / 2, y - B / 2, B, B, u.th.surface, LV_RADIUS_CIRCLE);
        lv_obj_center(icon(b, menuIcon(s->items[i]), 34, u.th.text));
        if (s->items[i] == M_MAIL && u.m.unread()) box(b, B - 18, 4, 14, 14, u.th.cyan, LV_RADIUS_CIRCLE);
        s->btns.push_back(b);
    }
    s->glyph = clear(pad, CX - 50, 146, 100, 66);
    s->name = centered(pad, "", 218, 32, u.th.text, 230);
    s->sum = centered(pad, "", 264, 16, u.th.dim, 220);
    paint(s);
}

}  // namespace roundui

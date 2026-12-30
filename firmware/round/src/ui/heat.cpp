#include <cmath>

#include "ui_internal.h"

namespace roundui {

static Heater *find(Model &m, const std::string &id)
{
    for (auto &h : m.heat) if (h.id == id) return &h;
    return nullptr;
}

static void nudge(Ui::Impl &u, const std::string &id, float v)
{
    Heater *h = find(u.m, id);
    if (!h) return;
    if (!u.pendingHeatId.empty() && u.pendingHeatId != id) u.flushHeat();
    if (u.pendingHeatId.empty()) {
        u.pendingHeatId = id;
        u.heatBefore = h->set;
    }
    v = v < h->lo ? h->lo : v > h->hi ? h->hi : v;
    h->set = v;
    u.heatTarget = v;
    u.heatSendAt = u.now + 1200;
    u.refresh();
}

struct Dial {
    Ui::Impl *u;
    std::string id;
    lv_obj_t *value;
};

static void dialEvent(lv_event_t *e)
{
    Dial *d = (Dial *) lv_event_get_user_data(e);
    lv_event_code_t c = lv_event_get_code(e);
    if (c == LV_EVENT_DELETE) {
        delete d;
        return;
    }
    lv_obj_t *a = (lv_obj_t *) lv_event_get_current_target(e);
    float v = (float) lv_arc_get_value(a);
    if (c == LV_EVENT_VALUE_CHANGED) lv_label_set_text(d->value, temp(v).c_str());
    if (c == LV_EVENT_RELEASED) nudge(*d->u, d->id, v);
}

void buildHeat(Ui::Impl &u)
{
    Model &m = u.m;
    Ui::Impl *p = &u;
    if (m.heat.empty()) {
        title(u, m.prefs.labels[M_HEAT]);
        empty(u, I_FLAME, "No heaters to show.");
        return;
    }
    Heater &h = m.heat[u.page];
    std::string id = h.id;
    lv_color_t c = h.on ? u.th.amber : u.th.dim;
    lv_obj_t *a = arc(u.body, 440, 16, 50, c, u.th.surface, 135, 45);
    lv_arc_set_range(a, (int) roundf(h.lo), (int) roundf(h.hi));
    lv_arc_set_value(a, (int) roundf(h.set));
    lv_obj_add_flag(a, LV_OBJ_FLAG_CLICKABLE);
    lv_obj_add_flag(a, LV_OBJ_FLAG_USER_1);
    lv_obj_add_flag(a, LV_OBJ_FLAG_ADV_HITTEST);
    lv_obj_set_style_bg_color(a, u.th.text, LV_PART_KNOB);
    lv_obj_set_style_bg_opa(a, LV_OPA_COVER, LV_PART_KNOB);
    lv_obj_set_style_radius(a, LV_RADIUS_CIRCLE, LV_PART_KNOB);
    lv_obj_set_style_pad_all(a, 4, LV_PART_KNOB);

    centered(u.body, h.name, 74, 20, u.th.dim, 220);
    lv_obj_t *v = centered(u.body, temp(h.set), 112, 48, u.th.text, 220);
    centered(u.body, "Now " + temp(h.temp), 176, 18, u.th.dim, 220);
    Dial *d = new Dial{p, id, v};
    lv_obj_add_event_cb(a, dialEvent, LV_EVENT_VALUE_CHANGED, d);
    lv_obj_add_event_cb(a, dialEvent, LV_EVENT_RELEASED, d);
    lv_obj_add_event_cb(a, dialEvent, LV_EVENT_DELETE, d);

    roundBtn(u, u.body, I_MINUS, "", CX - 80, 262, 72, u.th.surface2, u.th.text, [p, id]() {
        if (Heater *x = find(p->m, id)) nudge(*p, id, x->set - 1);
    });
    roundBtn(u, u.body, I_PLUS, "", CX + 80, 262, 72, u.th.surface2, u.th.text, [p, id]() {
        if (Heater *x = find(p->m, id)) nudge(*p, id, x->set + 1);
    });
    bool on = h.on;
    lv_obj_t *b = button(u, u.body, CX, 356, 180, 52, on ? u.th.amber : u.th.surface2, [p, id, on]() {
        Model *mm = &p->m;
        auto set = [mm, id](bool val) {
            return [mm, id, val]() { if (Heater *x = find(*mm, id)) x->on = val; };
        };
        p->optimistic(cmd::toggle(id), set(!on), set(on));
    });
    lv_obj_center(label(b, on ? "Heat" : "Off", 20, on ? u.th.onAccent : u.th.text));
    dots(u, (int) m.heat.size(), u.page);
}

}  // namespace roundui

#include "ui_internal.h"

namespace roundui {

static void flow(Ui::Impl &u, int cx, int y, Icon i, lv_color_t c, const std::string &name, const std::string &v)
{
    lv_obj_set_pos(icon(u.body, i, 28, c), cx - 14, y);
    lv_obj_t *a = label(u.body, v, 18, u.th.text);
    lv_obj_set_width(a, 130);
    lv_obj_set_style_text_align(a, LV_TEXT_ALIGN_CENTER, 0);
    lv_label_set_long_mode(a, LV_LABEL_LONG_WRAP);
    lv_obj_set_pos(a, cx - 65, y + 34);
    lv_obj_t *b = label(u.body, name, 14, u.th.dim);
    lv_obj_set_width(b, 130);
    lv_obj_set_style_text_align(b, LV_TEXT_ALIGN_CENTER, 0);
    lv_obj_set_pos(b, cx - 65, y - 22);
}

void buildPower(Ui::Impl &u)
{
    Model &m = u.m;
    if (!m.powerOn) {
        title(u, m.prefs.labels[M_POWER]);
        empty(u, I_BOLT, "Powerwall is turned off on the panel.");
        return;
    }
    lv_color_t c = m.powerError ? u.th.red : m.powerPct >= 0 && m.powerPct < 20 ? u.th.amber : u.th.accent;
    arc(u.body, 454, 14, m.powerPct, c, u.th.surface, 135, 45);
    centered(u.body, "Powerwall", 56, 20, u.th.dim, 220);
    centered(u.body, pct(m.powerPct), 84, 48, u.th.text, 260);
    centered(u.body, m.batteryFlow, 146, 16, u.th.dim, 280);
    flow(u, CX - 120, 226, I_SUN, u.th.amber, "Solar", m.solar);
    flow(u, CX, 226, I_HOUSE, u.th.cyan, "Home", m.load);
    flow(u, CX + 120, 226, I_PYLON, u.th.text, "Grid", m.grid);
}

}  // namespace roundui

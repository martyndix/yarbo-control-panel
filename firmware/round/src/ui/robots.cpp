#include "ui_internal.h"

namespace roundui {

static void withPic(lv_obj_t *r, RobotPic pic)
{
    lv_obj_t *badge = lv_obj_get_child(r, 0);
    lv_obj_clean(badge);
    lv_obj_set_size(badge, 72, 54);
    lv_obj_set_style_radius(badge, 20, 0);
    lv_obj_set_style_bg_color(badge, hex(0x0B0C0E), 0);
    lv_obj_center(robotPic(badge, pic, PS_THUMB, 0, 0));
}

void buildRobots(Ui::Impl &u)
{
    Model &m = u.m;
    title(u, m.prefs.labels[M_ROBOTS]);
    if (m.robots.empty()) {
        empty(u, I_ROBOT, "No robots yet. Turn on Yarbo or Lymow, or add a vacuum.");
        return;
    }
    lv_obj_t *l = scrollList(u, 76, SZ);
    Ui::Impl *p = &u;
    for (auto &r : m.robots) {
        std::string id = r.id, kind = r.kind;
        if (kind == "yarbo") {
            withPic(row(u, l, I_ROBOT, r.name, m.yarbo.status, pct(m.yarbo.battery), m.yarboError, u.th.red, [p]() { p->go(S_YARBO); }), yarboPic(m));
        } else if (kind == "lymow") {
            withPic(row(u, l, I_ROBOT, r.name, m.lymowState, pct(m.lymowBattery), m.lymowError, u.th.red, [p]() { p->go(S_LYMOW); }), P_LYMOW);
        } else {
            std::string st = r.status.empty() ? "Idle" : r.status;
            if (!r.room.empty()) st += " - " + r.room;
            row(u, l, I_VACUUM, r.name, st, "", false, u.th.accent, [p, id]() {
                p->robotId = id;
                p->go(S_VACUUM);
            });
        }
    }
}

}  // namespace roundui

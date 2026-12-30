#include "ui_internal.h"

namespace roundui {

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
            row(u, l, I_ROBOT, r.name, m.yarbo.status, pct(m.yarbo.battery), m.yarboError, u.th.red, [p]() { p->go(S_YARBO); });
        } else if (kind == "lymow") {
            row(u, l, I_ROBOT, r.name, m.lymowState, pct(m.lymowBattery), m.lymowError, u.th.red, [p]() { p->go(S_LYMOW); });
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

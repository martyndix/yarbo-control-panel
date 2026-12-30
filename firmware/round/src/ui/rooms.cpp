#include "ui_internal.h"

namespace roundui {

static void sendRooms(Ui::Impl &u, Robot &r, const std::vector<Area> &before)
{
    Model *m = &u.m;
    std::string id = r.id;
    auto set = [m, id](std::vector<Area> v) {
        return [m, id, v]() {
            for (auto &x : m->robots) {
                if (x.id != id) continue;
                for (auto &a : x.areas) for (auto &b : v) if (a.id == b.id) a.on = b.on;
            }
        };
    };
    u.optimistic(cmd::vacuum(r, "select_areas", false, true), set(r.areas), set(before));
}

void buildRooms(Ui::Impl &u)
{
    Robot *r = u.robot();
    Ui::Impl *p = &u;
    title(u, "Rooms");
    if (!r) return;
    lv_obj_t *l = scrollList(u, 76, 340);
    bool all = true;
    for (auto &a : r->areas) all = all && a.on;
    row(u, l, I_CHECK, "All rooms", "", all ? "On" : "", all, u.th.accent, [p]() {
        Robot *rr = p->robot();
        if (!rr) return;
        auto before = rr->areas;
        for (auto &a : rr->areas) a.on = true;
        sendRooms(*p, *rr, before);
    });
    for (size_t i = 0; i < r->areas.size(); i++) {
        Area &a = r->areas[i];
        bool on = !all && a.on;
        row(u, l, on ? I_CHECK : I_HOUSE, a.name, "", on ? "On" : "", on, u.th.accent, [p, i, all]() {
            Robot *rr = p->robot();
            if (!rr || i >= rr->areas.size()) return;
            auto before = rr->areas;
            if (all) {
                for (auto &x : rr->areas) x.on = false;
                rr->areas[i].on = true;
            } else {
                rr->areas[i].on = !rr->areas[i].on;
                bool any = false;
                for (auto &x : rr->areas) any = any || x.on;
                if (!any) for (auto &x : rr->areas) x.on = true;
            }
            sendRooms(*p, *rr, before);
        });
    }
    pill(u, u.body, "Done", CX, 384, 180, true, [p]() { p->go(S_VACUUM); });
}

}  // namespace roundui

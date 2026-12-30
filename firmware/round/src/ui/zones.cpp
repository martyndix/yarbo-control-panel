#include "ui_internal.h"

namespace roundui {

void buildZones(Ui::Impl &u)
{
    Model &m = u.m;
    Ui::Impl *p = &u;
    title(u, "Zones");
    lv_obj_t *l = scrollList(u, 76, 340);
    bool all = !m.zones.empty();
    for (auto &z : m.zones) if (z.enabled && !z.on) all = false;
    if (!m.zones.empty()) {
        row(u, l, I_CHECK, "All zones", "", all ? "On" : "", all, u.th.accent, [p, all]() {
            for (auto &z : p->m.zones) z.on = z.enabled && !all;
            p->refresh();
        });
    }
    for (auto &z : m.zones) {
        std::string id = z.id;
        if (!z.enabled) {
            row(u, l, I_CLOSE, z.name, "Disabled", "", false, u.th.accent, nullptr);
            continue;
        }
        row(u, l, z.on ? I_CHECK : I_GRID, z.name, "", z.on ? "On" : "Off", z.on, u.th.accent, [p, id]() {
            for (auto &x : p->m.zones) if (x.id == id) x.on = !x.on;
            p->refresh();
        });
    }
    row(u, l, I_REFRESH, "Refresh zones", "", "", false, u.th.accent, [p]() {
        p->send(cmd::simple("lymow_maps"));
        p->toast("Loading zones");
    });
    pill(u, u.body, "Done", CX, 384, 180, true, [p]() { p->go(S_LYMOW); });
}

}  // namespace roundui

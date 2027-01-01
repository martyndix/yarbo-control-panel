#include "ui_internal.h"

namespace roundui {

void buildHouse(Ui::Impl &u)
{
    Model &m = u.m;
    Ui::Impl *p = &u;
    title(u, m.prefs.labels[M_HOUSE]);
    if (m.home.empty()) {
        empty(u, I_HOUSE, "Assign lights, scenes and doors in Companion HOUSE on the panel.");
        return;
    }
    lv_obj_t *l = scrollList(u, 76, SZ);
    for (auto &h : m.home) {
        HomeItem item = h;
        if (h.kind == "door" || h.kind == "hub") {
            row(u, l, I_DOOR, h.name, "Hold to unlock", h.on ? "Open" : "Closed", h.on, u.th.amber, nullptr, [p, item]() {
                p->send(cmd::home(item));
                p->toast("Unlocking " + item.name);
            });
            continue;
        }
        if (h.kind == "tv") {
            std::string sub = h.on ? "On" : "Off";
            if (h.on && h.muteKnown && h.muted) sub = "Muted";
            else if (h.on && h.volume >= 0) sub = "Volume " + std::to_string(h.volume);
            row(u, l, I_SPEAKER, h.name, "Tap for volume", sub, h.on, u.th.accent, [p, item]() {
                p->tvId = item.id;
                p->go(S_TV);
            });
            continue;
        }
        bool scene = h.kind == "scene";
        row(u, l, scene ? I_SPARK : I_BULB, h.name, scene ? "Scene" : "", h.on ? "On" : "Off", h.on, u.th.accent, [p, item]() {
            Model *mm = &p->m;
            std::string id = item.id;
            bool next = !item.on;
            auto set = [mm, id](bool v) {
                return [mm, id, v]() { for (auto &x : mm->home) if (x.id == id) x.on = v; };
            };
            p->optimistic(cmd::home(item), set(next), set(!next));
        });
    }
}

}  // namespace roundui

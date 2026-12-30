#include "ui_internal.h"

namespace roundui {

void buildAccess(Ui::Impl &u)
{
    Model &m = u.m;
    Ui::Impl *p = &u;
    title(u, m.prefs.labels[M_ACCESS]);
    if (m.access.empty()) {
        empty(u, I_DOOR, "No doors or windows to show.");
        return;
    }
    lv_obj_t *l = scrollList(u, 76, SZ);
    for (auto &a : m.access) {
        std::string sub = a.changed;
        if (a.unlock) sub = sub.empty() ? "Hold to unlock" : sub + " - hold to unlock";
        std::string id = a.id, name = a.name;
        Action hold = a.unlock ? Action([p, id, name]() {
            p->send(cmd::toggle(id));
            p->toast("Unlocking " + name);
        }) : Action(nullptr);
        Icon i = a.role == "window" ? I_WINDOW : a.unlock ? I_LOCK : I_DOOR;
        row(u, l, i, a.name, sub, a.open ? "Open" : "Closed", a.open, u.th.amber, nullptr, hold);
    }
}

}  // namespace roundui

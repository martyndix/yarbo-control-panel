#include "ui_internal.h"

namespace roundui {

void buildNote(Ui::Impl &u)
{
    Model &m = u.m;
    Ui::Impl *p = &u;
    title(u, m.prefs.labels[M_NOTE]);
    if (!m.boardOn) {
        empty(u, I_GRID, "Vestaboard is turned off on the panel.");
        return;
    }
    boardGrid(u, u.body, 168, 24);
    if (m.boardLocked()) {
        lv_obj_set_pos(icon(u.body, I_LOCK, 28, u.th.dim), CX - 14, 318);
        centered(u.body, m.night || m.boardMode == "night" ? "Locked for night hours" : "Locked for quiet hours", 354, 16, u.th.dim, 280);
        return;
    }
    std::vector<std::pair<const char *, const char *>> views;
    if (m.yarboOn) views.push_back({"yarbo", "Yarbo"});
    if (m.powerOn) views.push_back({"powerwall", "Power"});
    if (m.lymowOn) views.push_back({"lymow", "Lymow"});
    if ((int) m.yarboOn + (int) m.powerOn + (int) m.lymowOn >= 2) views.push_back({"batteries", "All"});
    views.push_back({"weather", "Weather"});
    lv_obj_t *r = chipRow(u.body, 320, 330);
    lv_obj_t *sel = nullptr;
    for (auto &v : views) {
        std::string id = v.first;
        bool on = m.live == id;
        lv_obj_t *c = chip(u, r, v.second, on, [p, id]() {
            Model *mm = &p->m;
            std::string old = mm->live;
            p->optimistic(cmd::simple("vestaboard_live", "vestaboard_live", id),
                          [mm, id]() { mm->live = id; }, [mm, old]() { mm->live = old; });
        });
        if (on) sel = c;
    }
    if (sel) {
        lv_obj_update_layout(r);
        lv_obj_scroll_to_view(sel, LV_ANIM_OFF);
    }
    centered(u.body, "Swipe to pick a view", 380, 14, u.th.faint, 240);
}

}  // namespace roundui

#include "ui_internal.h"

namespace roundui {

static void vacCmd(Ui::Impl &u, Robot &r, const char *c, const char *status)
{
    Model *m = &u.m;
    std::string id = r.id, old = r.status, ns = status;
    auto set = [m, id](std::string v) {
        return [m, id, v]() { for (auto &x : m->robots) if (x.id == id) x.status = v; };
    };
    u.optimistic(cmd::vacuum(r, c, false, false), set(ns), set(old));
}

void buildVacuum(Ui::Impl &u)
{
    Robot *r = u.robot();
    Ui::Impl *p = &u;
    if (!r) {
        title(u, "Vacuum");
        empty(u, I_VACUUM, "This vacuum is no longer available.");
        return;
    }
    title(u, r->name);
    std::string st = lower(r->status);
    bool isPaused = st.find("pause") != std::string::npos;
    bool isRunning = isPaused || st.find("clean") != std::string::npos || st.find("mop") != std::string::npos;
    lv_obj_set_pos(icon(u.body, I_VACUUM, 56, isRunning ? u.th.accent : u.th.dim), CX - 28, 76);
    centered(u.body, r->status.empty() ? "Idle" : r->status, 140, 24, u.th.text, 300);

    std::vector<std::pair<const char *, const char *>> modes{{"vacuum", "Vacuum"}};
    if (r->canMop) modes.push_back({"mop", "Mop"});
    if (r->canVacMop) modes.push_back({"vacuum_mop", "Vac+Mop"});
    int w = 110, gap = 8, total = (int) modes.size() * w + ((int) modes.size() - 1) * gap;
    for (size_t i = 0; i < modes.size(); i++) {
        std::string mode = modes[i].first;
        bool sel = r->clean == mode || (mode == "vacuum" && r->clean.empty());
        int x = CX - total / 2 + (int) i * (w + gap) + w / 2;
        lv_obj_t *b = button(u, u.body, x, 206, w, 44, sel ? u.th.accent : u.th.surface2, [p, mode]() {
            Robot *rr = p->robot();
            if (!rr) return;
            Model *m = &p->m;
            std::string id = rr->id, old = rr->clean;
            rr->clean = mode;
            auto set = [m, id](std::string v) {
                return [m, id, v]() { for (auto &x : m->robots) if (x.id == id) x.clean = v; };
            };
            p->optimistic(cmd::vacuum(*rr, mode.c_str(), true, false), set(mode), set(old));
        });
        lv_obj_center(label(b, modes[i].second, 16, sel ? u.th.onAccent : u.th.text));
    }

    auto act = [p](const char *c, const char *s) {
        return [p, c, s]() { if (Robot *rr = p->robot()) vacCmd(*p, *rr, c, s); };
    };
    bool showPause = isRunning && r->canPause;
    int dx = showPause ? 100 : 60;
    if (isPaused) roundBtn(u, u.body, I_PLAY, "Resume", CX - dx, 290, 72, u.th.accent, u.th.onAccent, act("resume", "Cleaning"));
    else roundBtn(u, u.body, I_PLAY, "Start", CX - dx, 290, 72, u.th.accent, u.th.onAccent, nullptr, act("start", "Cleaning"));
    if (showPause) roundBtn(u, u.body, I_PAUSE, "Pause", CX, 290, 72, u.th.surface2, u.th.text, act("pause", "Paused"));
    roundBtn(u, u.body, I_HOME, "Dock", CX + dx, 290, 72, u.th.surface2, u.th.text, act("dock", "Returning"));

    if (!r->areas.empty()) {
        int on = 0;
        for (auto &a : r->areas) on += a.on;
        std::string t = on == (int) r->areas.size() ? "All rooms" : std::to_string(on) + " rooms";
        lv_obj_t *b = button(u, u.body, CX, 396, 180, 44, u.th.surface2, [p]() { p->go(S_ROOMS); });
        lv_obj_center(label(b, t, 16, u.th.text));
    }
}

}  // namespace roundui

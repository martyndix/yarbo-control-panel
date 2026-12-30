#include "ui_internal.h"

namespace roundui {

static bool paused(int w) { return w == 3 || w == 10; }
static bool running(int w) { return w == 2 || w == 3 || w == 4 || w == 8 || w == 9 || w == 10; }

static int picked(Model &m)
{
    int n = 0;
    for (auto &z : m.zones) n += z.on && z.enabled;
    return n;
}

static void lyCmd(Ui::Impl &u, const char *c, const char *state, int work)
{
    Model *m = &u.m;
    std::string old = m->lymowState, ns = state;
    int ow = m->lymowWork;
    u.optimistic(cmd::lymow(c, m->zones),
                 [m, ns, work]() { m->lymowState = ns; m->lymowWork = work; },
                 [m, old, ow]() { m->lymowState = old; m->lymowWork = ow; });
}

void buildLymow(Ui::Impl &u)
{
    Model &m = u.m;
    Ui::Impl *p = &u;
    if (!m.lymowOn) {
        title(u, "Lymow");
        empty(u, I_ROBOT, "Lymow is turned off on the panel.");
        return;
    }
    lv_color_t c = m.lymowError ? u.th.red : m.lymowBattery >= 0 && m.lymowBattery < 20 ? u.th.amber : u.th.accent;
    arc(u.body, 454, 12, m.lymowBattery, c, u.th.surface, 135, 45);
    centered(u.body, m.lymowName, 52, 20, u.th.dim, 220);
    centered(u.body, pct(m.lymowBattery), 80, 48, u.th.text, 260);
    centered(u.body, m.lymowState, 140, 20, m.lymowError ? u.th.red : u.th.text, 300);
    centered(u.body, charge(m.lymowCharging), 168, 16, u.th.dim, 260);

    int n = picked(m);
    std::string zl = m.zones.empty() ? "Load zones" : n ? std::to_string(n) + " of " + std::to_string(m.zones.size()) + " zones" : "Choose zones";
    pill(u, u.body, zl, CX, 226, 240, false, [p]() { p->go(S_ZONES); });

    int w = m.lymowWork;
    bool isPaused = paused(w), isRunning = running(w);
    const int y = 318, sz = 64;
    if (isPaused) {
        roundBtn(u, u.body, I_PLAY, "Resume", CX - 126, y, sz, u.th.accent, u.th.onAccent,
                 [p]() { lyCmd(*p, "resume", "Mowing", 2); });
    } else if (n == 0) {
        roundBtn(u, u.body, I_PLAY, "Start", CX - 126, y, sz, u.th.surface2, u.th.dim,
                 [p]() { p->go(S_ZONES); p->toast("Choose a zone first"); });
    } else {
        roundBtn(u, u.body, I_PLAY, "Start", CX - 126, y, sz, u.th.accent, u.th.onAccent, nullptr,
                 [p]() { lyCmd(*p, "start", "Starting", 2); });
    }
    roundBtn(u, u.body, I_PAUSE, "Pause", CX - 42, y + 16, sz, isRunning && !isPaused ? u.th.accent : u.th.surface2,
             isRunning && !isPaused ? u.th.onAccent : u.th.text, [p]() { lyCmd(*p, "pause", "Paused", 3); });
    roundBtn(u, u.body, I_HOME, "Dock", CX + 42, y + 16, sz, u.th.surface2, u.th.text,
             [p]() { lyCmd(*p, "dock", "Docking", 4); });
    roundBtn(u, u.body, I_CLOSE, "Cancel", CX + 126, y, sz, u.th.surface2, u.th.red,
             [p]() { lyCmd(*p, "cancel", "Cancelled", 1); });
}

}  // namespace roundui

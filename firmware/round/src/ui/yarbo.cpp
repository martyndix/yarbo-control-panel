#include "ui_internal.h"

namespace roundui {

static void yarboCmd(Ui::Impl &u, const char *c, const char *state, const char *status)
{
    Model *m = &u.m;
    std::string oldState = m->yarbo.state, oldStatus = m->yarbo.status, ns = state, nl = status;
    u.optimistic(cmd::simple(c),
                 [m, ns, nl]() { m->yarbo.state = ns; m->yarbo.status = nl; },
                 [m, oldState, oldStatus]() { m->yarbo.state = oldState; m->yarbo.status = oldStatus; });
}

static void home(Ui::Impl &u)
{
    Yarbo &y = u.m.yarbo;
    Ui::Impl *p = &u;
    lv_color_t c = u.m.yarboError ? u.th.red : y.battery >= 0 && y.battery < 20 ? u.th.amber : u.th.accent;
    arc(u.body, 454, 12, y.battery, c, u.th.surface, 135, 45);
    centered(u.body, y.name.empty() ? "Yarbo" : y.name, 62, 20, u.th.dim, 240);
    centered(u.body, pct(y.battery), 96, 48, u.th.text, 260);
    centered(u.body, y.status, 158, 20, u.m.yarboError ? u.th.red : u.th.text, 320);
    if (y.raining) centered(u.body, "Rain detected", 188, 16, u.th.amber, 260);
    else centered(u.body, charge(y.charging), 188, 16, u.th.dim, 260);

    bool active = y.state == "active";
    roundBtn(u, u.body, I_STOP, "Stop", CX - 104, 280, 80, u.th.red, u.th.onAccent,
             [p]() { yarboCmd(*p, "stop", "idle", "Stopped"); });
    roundBtn(u, u.body, I_HOME, "Dock", CX, 300, 80, u.th.surface2, u.th.text,
             [p]() { yarboCmd(*p, "return_to_dock", "active", "Heading home"); });
    roundBtn(u, u.body, active ? I_PAUSE : I_PLAY, active ? "Pause" : "Resume", CX + 104, 280, 80,
             u.th.accent, u.th.onAccent,
             active ? Action([p]() { yarboCmd(*p, "pause", "paused", "Paused"); }) : Action(nullptr),
             active ? Action(nullptr) : Action([p]() { yarboCmd(*p, "resume", "active", "Resuming"); }));
}

static void status(Ui::Impl &u)
{
    Yarbo &y = u.m.yarbo;
    title(u, "Status");
    lv_obj_t *l = scrollList(u, 76, 420);
    kv(u, l, "Status", y.status);
    kv(u, l, "Battery", pct(y.battery));
    kv(u, l, "Charge", charge(y.charging));
    kv(u, l, "Activity", y.activity);
    kv(u, l, "Heading", y.heading);
    kv(u, l, "Head", y.head);
    kv(u, l, "Error", y.error);
    kv(u, l, "Rain", y.rain);
}

static void health(Ui::Impl &u)
{
    Yarbo &y = u.m.yarbo;
    title(u, "Health");
    lv_obj_t *l = scrollList(u, 76, 420);
    kv(u, l, "Connection", y.connType);
    kv(u, l, "Link", y.connStatus);
    kv(u, l, "Wi-Fi", y.wifi);
    kv(u, l, "Signal", y.signal);
    kv(u, l, "Security", y.security);
    kv(u, l, "Battery temp", y.battTemp);
    kv(u, l, "Charge pad", y.wireless);
    kv(u, l, "RTK", y.rtk);
    kv(u, l, "RTCM age", y.rtcm);
    kv(u, l, "Route", y.route);
    kv(u, l, "Rain sensor", y.rainSensor);
    kv(u, l, "Network", y.netModule);
}

static void plans(Ui::Impl &u)
{
    Model &m = u.m;
    Ui::Impl *p = &u;
    title(u, "Plans");
    if (!m.plansLoaded) {
        empty(u, I_REFRESH, "Loading plans...");
        return;
    }
    lv_obj_t *l = scrollList(u, 76, 330);
    if (u.planSel >= (int) m.plans.size()) u.planSel = 0;
    for (size_t i = 0; i < m.plans.size(); i++) {
        int idx = (int) i;
        row(u, l, I_GRID, m.plans[i].name, "", "", idx == u.planSel, u.th.accent, [p, idx]() {
            p->planSel = idx;
            p->refresh();
        });
    }
    if (m.plans.empty() && !m.plansNote.empty()) kv(u, l, "Plans", m.plansNote);
    row(u, l, I_REFRESH, "Refresh plans", "", "", false, u.th.accent, [p]() {
        p->m.plansLoaded = false;
        if (p->host.loadPlans) p->host.loadPlans(true);
        p->refresh();
    });
    if (m.yarbo.raining) {
        lv_obj_t *b = box(u.body, CX - 120, 344, 240, 52, u.th.surface, 26);
        lv_obj_center(label(b, "Rain - start disabled", 16, u.th.amber));
    } else if (!m.plans.empty()) {
        pill(u, u.body, "Hold to start", CX, 370, 220, true, nullptr, [p]() {
            Model &mm = p->m;
            if (p->planSel >= (int) mm.plans.size()) return;
            std::string id = mm.plans[p->planSel].id;
            std::string old = mm.yarbo.status, st = mm.yarbo.state;
            Model *mp = &mm;
            p->optimistic(cmd::simple("start_plan", "plan_id", id),
                          [mp]() { mp->yarbo.state = "active"; mp->yarbo.status = "Starting"; },
                          [mp, old, st]() { mp->yarbo.status = old; mp->yarbo.state = st; });
            p->go(S_YARBO, 0);
        });
    }
}

static void lights(Ui::Impl &u)
{
    Ui::Impl *p = &u;
    title(u, "Lights");
    bool on = u.m.yarbo.lights;
    auto set = [p](bool v) {
        return [p, v]() {
            Model *m = &p->m;
            bool old = m->yarbo.lights;
            p->optimistic(cmd::simple(v ? "lights_on" : "lights_off"),
                          [m, v]() { m->yarbo.lights = v; }, [m, old]() { m->yarbo.lights = old; });
        };
    };
    roundBtn(u, u.body, I_BULB, "On", CX - 70, 170, 96, on ? u.th.accent : u.th.surface2, on ? u.th.onAccent : u.th.text, set(true));
    roundBtn(u, u.body, I_POWER, "Off", CX + 70, 170, 96, u.th.surface2, u.th.text, set(false));
    pill(u, u.body, "Buzzer", CX, 310, 200, false, [p]() {
        p->send(cmd::simple("buzzer"));
        p->toast("Buzzer sent");
    });
}

void buildYarbo(Ui::Impl &u)
{
    if (!u.m.yarboOn) {
        title(u, "Yarbo");
        empty(u, I_ROBOT, "Yarbo is turned off on the panel.");
        return;
    }
    switch (u.page) {
    case 1: status(u); break;
    case 2: health(u); break;
    case 3: plans(u); break;
    case 4: lights(u); break;
    default: home(u); break;
    }
    dots(u, 5, u.page);
}

}  // namespace roundui

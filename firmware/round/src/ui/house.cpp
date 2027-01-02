#include <cstdio>

#include "ui_internal.h"

namespace roundui {

void buildHouse(Ui::Impl &u)
{
    Model &m = u.m;
    Ui::Impl *p = &u;
    title(u, m.prefs.labels[M_HOUSE]);
    if (m.home.empty() && !(m.prefs.featAutomation && !m.automations.empty()) && !m.prefs.featAllOff) {
        empty(u, I_HOUSE, "Assign lights, scenes and doors in Companion HOUSE on the panel.");
        return;
    }
    lv_obj_t *l = scrollList(u, 76, SZ);
    if (m.prefs.featAllOff) {
        row(u, l, I_POWER, "All off", "Hold to switch assigned lights and plugs off", "", false, u.th.amber, nullptr, [p]() {
            p->send(cmd::simple("home_all_off"));
            p->toast("Turning assigned lights off");
        });
    }
    if (m.prefs.featAutomation) {
        for (auto &a : m.automations) {
            NamedId item = a;
            row(u, l, I_SPARK, item.name, "Hold to run", "", false, u.th.accent, nullptr, [p, item]() {
                p->send(cmd::automation(item.id));
                p->toast("Running " + item.name);
            });
        }
    }
    for (auto &h : m.home) {
        HomeItem item = h;
        if (h.kind == "cover" && !m.prefs.featCovers) continue;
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
            if (m.prefs.featTvInput && !h.inputName.empty()) sub += " · " + h.inputName;
            row(u, l, I_SPEAKER, h.name, "Tap for controls", sub, h.on, u.th.accent, [p, item]() {
                p->tvId = item.id;
                p->go(S_TV);
            });
            continue;
        }
        if (h.kind == "cover") {
            std::string right = h.openPct >= 0 ? std::to_string(h.openPct) + "%" : (h.on ? "Open" : "Closed");
            row(u, l, I_WINDOW, h.name, "Open, close, stop", right, h.on, u.th.accent, [p, item]() {
                p->homePick = item.id;
                p->go(S_COVER);
            });
            continue;
        }
        bool scene = h.kind == "scene";
        std::string sub = scene ? "Scene" : "";
        std::string right = h.on ? "On" : "Off";
        if (!scene && m.prefs.featLightLevel && (h.dimmable || h.brightness >= 0) && h.brightness >= 0) {
            right = h.on ? std::to_string(h.brightness) + "%" : "Off";
        }
        if (!scene && m.prefs.featLightLevel && h.colorable) sub = "Hold for colour";
        else if (!scene && m.prefs.featLightLevel && h.colorCt) sub = "Hold for warmth";
        else if (!scene && m.prefs.featLightLevel && (h.dimmable || h.brightness >= 0)) sub = "Hold for level";
        if (!scene && m.prefs.featPlugWatts && h.watts >= 0) {
            char watts[16];
            snprintf(watts, sizeof watts, h.watts >= 10 ? "%.0f W" : "%.1f W", h.watts);
            sub = watts;
        }
        bool canLevel = !scene && m.prefs.featLightLevel && (h.dimmable || h.brightness >= 0 || h.colorable || h.colorCt);
        row(u, l, scene ? I_SPARK : I_BULB, h.name, sub, right, h.on, u.th.accent, [p, item]() {
            Model *mm = &p->m;
            std::string id = item.id;
            bool next = !item.on;
            auto set = [mm, id](bool v) {
                return [mm, id, v]() { for (auto &x : mm->home) if (x.id == id) x.on = v; };
            };
            p->optimistic(cmd::home(item), set(next), set(!next));
        }, canLevel ? Action([p, item]() {
            p->homePick = item.id;
            p->go(S_LEVEL);
        }) : Action());
    }
}

}  // namespace roundui

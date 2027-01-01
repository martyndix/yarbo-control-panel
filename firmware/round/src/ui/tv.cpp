#include "ui_internal.h"

namespace roundui {

static HomeItem *findTv(Model &m, const std::string &id)
{
    for (auto &h : m.home) {
        if (h.id == id && h.kind == "tv") return &h;
    }
    return nullptr;
}

void buildTv(Ui::Impl &u)
{
    Model &m = u.m;
    Ui::Impl *p = &u;
    HomeItem *tv = findTv(m, u.tvId);
    if (!tv) {
        title(u, "TV");
        empty(u, I_SPEAKER, "That TV is not on this House list.");
        return;
    }
    std::string id = tv->id;
    title(u, tv->name);
    std::string level = "Volume";
    if (tv->muteKnown && tv->muted) level = "Muted";
    else if (tv->volume >= 0) level = std::to_string(tv->volume);
    else if (!tv->on) level = "Off";
    centered(u.body, tv->on ? "On" : "Off", 78, 18, u.th.dim, 240);
    centered(u.body, level, 118, 48, tv->on ? u.th.text : u.th.dim, 260);

    if (tv->on) {
        roundBtn(u, u.body, I_MINUS, "", CX - 90, 230, 72, u.th.surface2, u.th.text, [p, id]() {
            HomeItem *item = findTv(p->m, id);
            if (!item) return;
            int before = item->volume;
            Model *mm = &p->m;
            auto set = [mm, id](int v) {
                return [mm, id, v]() {
                    if (HomeItem *x = findTv(*mm, id)) x->volume = v;
                };
            };
            int next = before >= 0 ? (before > 0 ? before - 1 : 0) : -1;
            p->optimistic(cmd::tv(id, "volume_down"), set(next), set(before));
        });
        roundBtn(u, u.body, I_PLUS, "", CX + 90, 230, 72, u.th.surface2, u.th.text, [p, id]() {
            HomeItem *item = findTv(p->m, id);
            if (!item) return;
            int before = item->volume;
            Model *mm = &p->m;
            auto set = [mm, id](int v) {
                return [mm, id, v]() {
                    if (HomeItem *x = findTv(*mm, id)) x->volume = v;
                };
            };
            int next = before >= 0 ? (before < 100 ? before + 1 : 100) : -1;
            p->optimistic(cmd::tv(id, "volume_up"), set(next), set(before));
        });
        bool muted = tv->muteKnown && tv->muted;
        pill(u, u.body, muted ? "Unmute" : "Mute", CX, tv->inputs.empty() || !m.prefs.featTvInput ? 318 : 292, 160, false, [p, id, muted]() {
            Model *mm = &p->m;
            auto set = [mm, id](bool known, bool value) {
                return [mm, id, known, value]() {
                    if (HomeItem *x = findTv(*mm, id)) {
                        x->muteKnown = known;
                        x->muted = value;
                    }
                };
            };
            HomeItem *item = findTv(p->m, id);
            bool wasKnown = item && item->muteKnown;
            bool wasMuted = item && item->muted;
            p->optimistic(cmd::tv(id, "mute"), set(true, !muted), set(wasKnown, wasMuted));
        });
    }

    if (tv->on && m.prefs.featTvInput && !tv->inputs.empty()) {
        lv_obj_t *chips = chipRow(u.body, 330, 320);
        for (auto &in : tv->inputs) {
            std::string inputId = in.first;
            bool selected = tv->input == inputId;
            chip(u, chips, in.second, selected, [p, id, inputId]() {
                p->send(cmd::tv(id, "input", -1, inputId));
                p->toast("Changing input");
            });
        }
    }

    bool on = tv->on;
    lv_obj_t *b = button(u, u.body, CX, tv->on && m.prefs.featTvInput && !tv->inputs.empty() ? 412 : 390, 180, 44, on ? u.th.accent : u.th.surface2, [p, id, on]() {
        Model *mm = &p->m;
        auto set = [mm, id](bool v) {
            return [mm, id, v]() {
                if (HomeItem *x = findTv(*mm, id)) x->on = v;
            };
        };
        p->optimistic(cmd::tv(id, on ? "off" : "on"), set(!on), set(on));
        p->toast(on ? "Turning TV off" : "Turning TV on");
    });
    lv_obj_center(label(b, on ? "Off" : "On", 20, on ? u.th.onAccent : u.th.text));
}

}  // namespace roundui

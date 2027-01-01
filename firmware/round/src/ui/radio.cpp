#include "ui_internal.h"

namespace roundui {

void buildRadio(Ui::Impl &u)
{
    Device &d = u.m.dev;
    Ui::Impl *p = &u;
    if (u.m.prefs.featRadio && !d.radioOn) {
        title(u, "Radio");
        if (u.m.stations.empty()) {
            empty(u, I_SPEAKER, "Add stations in the Radio Player.");
            return;
        }
        lv_obj_t *l = scrollList(u, 76, 300);
        for (auto &s : u.m.stations) {
            NamedId item = s;
            bool on = u.m.radioStation == item.id;
            row(u, l, I_SPEAKER, item.name, on ? "Last played" : "Play here", "", on, u.th.accent, [p, item]() {
                p->m.radioStation = item.id;
                p->send(cmd::radioPlay(item.id, p->m.radioStationVolume));
                p->toast("Playing " + item.name);
            });
        }
        roundBtn(u, u.body, I_MINUS, "", CX - 90, 360, 64, u.th.surface2, u.th.text, [p]() {
            int next = p->m.radioStationVolume - 5;
            if (next < 0) next = 0;
            p->m.radioStationVolume = next;
            p->send(cmd::radioVolume(next));
            p->refresh();
        });
        centered(u.body, "Volume " + pct(u.m.radioStationVolume), 352, 16, u.th.dim, 160);
        roundBtn(u, u.body, I_PLUS, "", CX + 90, 360, 64, u.th.surface2, u.th.text, [p]() {
            int next = p->m.radioStationVolume + 5;
            if (next > 100) next = 100;
            p->m.radioStationVolume = next;
            p->send(cmd::radioVolume(next));
            p->refresh();
        });
        return;
    }

    lv_color_t c = d.radioAnnounce ? u.th.amber : u.th.accent;
    arc(u.body, 454, 12, d.radioOn ? d.radioVolume : 0, c, u.th.surface, 135, 45);
    title(u, d.radioAnnounce ? "Now playing" : "Radio");
    lv_obj_t *badge = box(u.body, CX - 48, 84, 96, 96, u.th.surface, LV_RADIUS_CIRCLE);
    lv_obj_center(icon(badge, I_SPEAKER, 52, c));
    centered(u.body, d.radioOn ? d.radioName : "Nothing playing", 196, 24, u.th.text, 320);
    centered(u.body, d.radioOn ? "Volume " + pct(d.radioVolume) : "", 234, 16, u.th.dim, 260);
    if (d.radioOn && u.m.prefs.featRadio && !d.radioAnnounce) {
        roundBtn(u, u.body, I_MINUS, "", CX - 90, 300, 64, u.th.surface2, u.th.text, [p]() {
            int next = p->m.dev.radioVolume - 5;
            if (next < 0) next = 0;
            p->m.dev.radioVolume = next;
            p->send(cmd::radioVolume(next));
            p->refresh();
        });
        roundBtn(u, u.body, I_PLUS, "", CX + 90, 300, 64, u.th.surface2, u.th.text, [p]() {
            int next = p->m.dev.radioVolume + 5;
            if (next > 100) next = 100;
            p->m.dev.radioVolume = next;
            p->send(cmd::radioVolume(next));
            p->refresh();
        });
    }
    if (d.radioOn) {
        roundBtn(u, u.body, I_STOP, "Stop here", CX, u.m.prefs.featRadio && !d.radioAnnounce ? 372 : 308, 72, u.th.surface2, u.th.text, [p]() {
            if (p->host.muteRadio) p->host.muteRadio();
            p->m.dev.radioOn = false;
            p->send(cmd::simple("radio_stop"));
            p->toast("Stopped on this device");
            p->back();
        });
    }
    if (!u.m.prefs.featRadio || d.radioAnnounce) {
        pill(u, u.body, "Announce", CX, d.radioOn ? 392 : 330, 180, true, [p]() {
            p->announceReturn = S_RADIO;
            p->go(S_ANNOUNCE);
        });
    }
}

}  // namespace roundui

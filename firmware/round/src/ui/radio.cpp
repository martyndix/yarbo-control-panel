#include "ui_internal.h"

namespace roundui {

void buildRadio(Ui::Impl &u)
{
    Device &d = u.m.dev;
    Ui::Impl *p = &u;
    lv_color_t c = d.radioAnnounce ? u.th.amber : u.th.accent;
    arc(u.body, 454, 12, d.radioOn ? d.radioVolume : 0, c, u.th.surface, 135, 45);
    title(u, d.radioAnnounce ? "Now playing" : "Radio");
    lv_obj_t *badge = box(u.body, CX - 48, 84, 96, 96, u.th.surface, LV_RADIUS_CIRCLE);
    lv_obj_center(icon(badge, I_SPEAKER, 52, c));
    centered(u.body, d.radioOn ? d.radioName : "Nothing playing", 196, 24, u.th.text, 320);
    centered(u.body, d.radioOn ? "Volume " + pct(d.radioVolume) : "", 234, 16, u.th.dim, 260);
    if (!d.radioOn) return;
    roundBtn(u, u.body, I_STOP, "Stop here", CX, 318, 84, u.th.surface2, u.th.text, [p]() {
        if (p->host.muteRadio) p->host.muteRadio();
        p->m.dev.radioOn = false;
        p->send(cmd::simple("radio_stop"));
        p->toast("Stopped on this device");
        p->back();
    });
}

}  // namespace roundui

#include "ui_internal.h"

namespace roundui {

void buildAlert(Ui::Impl &u)
{
    Model &m = u.m;
    Ui::Impl *p = &u;
    int id = u.alert;
    const AlertCfg &a = m.prefs.alerts[id];
    lv_color_t c = hex(alertHex(a.color));
    u.overlay = box(lv_layer_top(), 0, 0, SZ, SZ, u.th.bg, 0);
    lv_obj_t *o = u.overlay;
    lv_obj_t *ring = arc(o, 460, 18, 100, c, c, 0, 360);
    if (a.flash) {
        lv_anim_t an;
        lv_anim_init(&an);
        lv_anim_set_var(&an, ring);
        lv_anim_set_exec_cb(&an, [](void *x, int32_t v) { lv_obj_set_style_opa((lv_obj_t *) x, (lv_opa_t) v, 0); });
        lv_anim_set_values(&an, 255, 50);
        lv_anim_set_duration(&an, 600);
        lv_anim_set_playback_duration(&an, 600);
        lv_anim_set_repeat_count(&an, LV_ANIM_REPEAT_INFINITE);
        lv_anim_start(&an);
    }
    std::string head, body;
    Icon i = I_WARN;
    switch (id) {
    case A_MESSAGE:
        i = I_MAIL;
        head = "New message";
        for (auto &msg : m.inbox) {
            if (msg.unread && !msg.mine) {
                head = msg.fromName;
                body = msg.text;
                break;
            }
        }
        break;
    case A_YARBO: head = "Yarbo needs attention"; body = m.yarbo.error; break;
    case A_LYMOW: head = "Lymow needs attention"; body = m.lymowState; break;
    case A_POWER: head = "Powerwall alert"; body = pct(m.powerPct); break;
    default: head = "Open at night"; body = "A door or window is open"; break;
    }
    if (id == A_YARBO || id == A_LYMOW) robotStage(o, id == A_YARBO ? yarboPic(m) : P_LYMOW, PS_MID, CX, 120, c);
    else lv_obj_set_pos(icon(o, i, 64, c), CX - 32, 100);
    centered(o, head, 186, 24, u.th.text, 330);
    lv_obj_t *b = label(o, body, 18, u.th.dim);
    lv_obj_set_size(b, 300, 72);
    lv_obj_set_style_text_align(b, LV_TEXT_ALIGN_CENTER, 0);
    lv_label_set_long_mode(b, LV_LABEL_LONG_DOT);
    lv_obj_set_pos(b, CX - 150, 230);
    std::string page = a.page;
    centered(o, page == "none" ? "Tap to dismiss" : "Tap to open", 340, 16, c, 240);
    onTap(o, [p, page]() {
        p->closeAlert();
        if (page != "none" && !page.empty()) {
            p->locked = false;
            p->openPage(page);
        }
    });
}

void buildTimerDone(Ui::Impl &u)
{
    Ui::Impl *p = &u;
    lv_color_t c = u.th.amber;
    u.overlay = box(lv_layer_top(), 0, 0, SZ, SZ, u.th.bg, 0);
    lv_obj_t *o = u.overlay;
    lv_obj_t *ring = arc(o, 460, 18, 100, c, c, 0, 360);
    lv_anim_t an;
    lv_anim_init(&an);
    lv_anim_set_var(&an, ring);
    lv_anim_set_exec_cb(&an, [](void *x, int32_t v) { lv_obj_set_style_opa((lv_obj_t *) x, (lv_opa_t) v, 0); });
    lv_anim_set_values(&an, 255, 50);
    lv_anim_set_duration(&an, 600);
    lv_anim_set_playback_duration(&an, 600);
    lv_anim_set_repeat_count(&an, LV_ANIM_REPEAT_INFINITE);
    lv_anim_start(&an);
    lv_obj_set_pos(icon(o, I_SUN, 64, c), CX - 32, 140);
    centered(o, "Timer finished", 230, 24, u.th.text, 330);
    centered(o, "Tap to dismiss", 340, 16, c, 240);
    onTap(o, [p]() { p->closeTimerDone(); });
}

}  // namespace roundui

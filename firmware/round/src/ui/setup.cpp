#include "ui_internal.h"

namespace roundui {

void buildSetup(Ui::Impl &u)
{
    arc(u.body, 450, 6, 100, u.th.accent, u.th.surface, 0, 360);
    lv_obj_set_pos(icon(u.body, I_WIFI, 56, u.th.accent), CX - 28, 110);
    centered(u.body, "Round companion", 190, 28, u.th.text);
    lv_obj_t *l = label(u.body, "Connect USB to the panel and flash Round from Settings > Companions.", 18, u.th.dim);
    lv_obj_set_width(l, 300);
    lv_obj_set_style_text_align(l, LV_TEXT_ALIGN_CENTER, 0);
    lv_obj_set_pos(l, CX - 150, 240);
    centered(u.body, u.m.dev.board, 350, 14, u.th.faint);
}

}  // namespace roundui

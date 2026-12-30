#include "ui_internal.h"

namespace roundui {

void buildUpdate(Ui::Impl &u)
{
    lv_obj_t *a = arc(u.body, 450, 10, 25, u.th.accent, u.th.surface, 0, 360);
    lv_anim_t an;
    lv_anim_init(&an);
    lv_anim_set_var(&an, a);
    lv_anim_set_exec_cb(&an, [](void *o, int32_t v) { lv_arc_set_rotation((lv_obj_t *) o, v); });
    lv_anim_set_values(&an, 0, 360);
    lv_anim_set_duration(&an, 1600);
    lv_anim_set_repeat_count(&an, LV_ANIM_REPEAT_INFINITE);
    lv_anim_start(&an);
    lv_obj_set_pos(icon(u.body, I_REFRESH, 56, u.th.accent), CX - 28, 130);
    centered(u.body, "Updating", 210, 32, u.th.text);
    centered(u.body, "Keep the device powered", 262, 18, u.th.dim);
}

}  // namespace roundui

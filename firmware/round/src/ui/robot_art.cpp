#include "ui_internal.h"

namespace roundui {

static lv_image_dsc_t picDsc[P_COUNT][PS_COUNT];

RobotPic yarboPic(const Model &m)
{
    std::string h = lower(m.yarbo.head);
    if (h.find("snow") != std::string::npos) return P_YARBO_SNOW;
    if (h.find("leaf") != std::string::npos || h == "blower") return P_YARBO_BLOWER;
    if (h == "none" || h.find("cover") != std::string::npos) return P_YARBO_CORE;
    return P_YARBO_MOWER;
}

lv_obj_t *robotPic(lv_obj_t *parent, RobotPic pic, PicSize size, int cx, int cy)
{
    const RobotImage &r = kRobotImages[pic][size];
    lv_image_dsc_t &d = picDsc[pic][size];
    if (!d.data) {
        d.header.magic = LV_IMAGE_HEADER_MAGIC;
        d.header.cf = LV_COLOR_FORMAT_RGB565A8;
        d.header.w = r.w;
        d.header.h = r.h;
        d.header.stride = r.w * 2;
        d.data_size = r.w * r.h * 3;
        d.data = r.data;
    }
    lv_obj_t *img = lv_image_create(parent);
    lv_image_set_src(img, &d);
    lv_obj_remove_flag(img, LV_OBJ_FLAG_CLICKABLE);
    lv_obj_set_pos(img, cx - r.w / 2, cy - r.h / 2);
    return img;
}

void robotStage(lv_obj_t *parent, RobotPic pic, PicSize size, int cx, int cy, lv_color_t glow)
{
    const RobotImage &r = kRobotImages[pic][size];
    int base = cy + r.h / 2 - r.h / 10;
    int gw = r.w / 2, gh = 6;
    lv_obj_t *g = box(parent, cx - gw / 2, base - gh / 2, gw, gh, glow, LV_RADIUS_CIRCLE);
    lv_obj_set_style_bg_opa(g, LV_OPA_10, 0);
    lv_obj_set_style_shadow_width(g, r.h * 2 / 5, 0);
    lv_obj_set_style_shadow_spread(g, 2, 0);
    lv_obj_set_style_shadow_color(g, glow, 0);
    lv_obj_set_style_shadow_opa(g, LV_OPA_50, 0);
    robotPic(parent, pic, size, cx, cy);
}

void robotReadout(Ui::Impl &u, int y, int battery, const std::string &status, const std::string &detail, bool error, bool warn)
{
    lv_obj_t *b = label(u.body, pct(battery), 32, u.th.text);
    lv_obj_set_width(b, 120);
    lv_obj_set_style_text_align(b, LV_TEXT_ALIGN_RIGHT, 0);
    lv_obj_set_pos(b, CX - 170, y + 2);
    box(u.body, CX - 38, y + 4, 2, 36, u.th.faint, 1);
    lv_obj_t *s = label(u.body, status, 18, error ? u.th.red : u.th.text);
    lv_obj_set_size(s, 190, lv_font_get_line_height(font(18)));
    lv_label_set_long_mode(s, LV_LABEL_LONG_DOT);
    lv_obj_set_pos(s, CX - 24, detail.empty() ? y + 11 : y + 1);
    if (detail.empty()) return;
    lv_obj_t *d = label(u.body, detail, 14, warn ? u.th.amber : u.th.dim);
    lv_obj_set_size(d, 190, lv_font_get_line_height(font(14)));
    lv_label_set_long_mode(d, LV_LABEL_LONG_DOT);
    lv_obj_set_pos(d, CX - 24, y + 25);
}

}  // namespace roundui

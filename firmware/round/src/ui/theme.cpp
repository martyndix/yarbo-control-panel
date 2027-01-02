#include <cmath>
#include <cstdio>
#include <cstdlib>
#include <cstring>

#include "icons.h"
#include "ui_internal.h"

namespace roundui {

const lv_font_t *font(int px)
{
    if (px <= 12) return &lv_font_montserrat_12;
    if (px <= 14) return &lv_font_montserrat_14;
    if (px <= 16) return &lv_font_montserrat_16;
    if (px <= 18) return &lv_font_montserrat_18;
    if (px <= 20) return &lv_font_montserrat_20;
    if (px <= 24) return &lv_font_montserrat_24;
    if (px <= 28) return &lv_font_montserrat_28;
    if (px <= 32) return &lv_font_montserrat_32;
    if (px <= 40) return &lv_font_montserrat_40;
    return &lv_font_montserrat_48;
}

lv_color_t hex(uint32_t v) { return lv_color_hex(v); }

uint32_t accentHex(const std::string &n)
{
    if (n == "blue") return 0x4DA3FF;
    if (n == "purple") return 0xB48CFF;
    if (n == "amber") return 0xFFB84D;
    if (n == "coral") return 0xFF7A6B;
    if (n == "white") return 0xF2F2F2;
    const char *p = n.c_str();
    if (*p == '#') p++;
    if (strlen(p) == 6) {
        char *end = nullptr;
        unsigned long v = strtoul(p, &end, 16);
        if (end && *end == 0) return (uint32_t) v;
    }
    return 0x3EE0A8;
}

uint32_t alertHex(const std::string &n)
{
    if (n == "green") return 0x3DDC84;
    if (n == "blue") return 0x4D8DFF;
    if (n == "yellow") return 0xFFD43B;
    if (n == "cyan") return 0x35D6E8;
    if (n == "magenta") return 0xE15CFF;
    if (n == "white") return 0xF5F5F5;
    return 0xFF4B4B;
}

Icon menuIcon(int id)
{
    static const Icon icons[M_COUNT] = {I_ROBOT, I_GRID, I_BOLT, I_MAIL, I_GEAR, I_HOUSE, I_FLAME, I_DOOR};
    return id >= 0 && id < M_COUNT ? icons[id] : I_GRID;
}

std::string pct(int v) { return v < 0 ? "--" : std::to_string(v) + "%"; }

std::string lower(std::string s)
{
    for (auto &c : s) c = (char) tolower((unsigned char) c);
    return s;
}

std::string temp(float v)
{
    if (v < -90) return "--";
    char b[16];
    if (fabsf(v - roundf(v)) < 0.05f) snprintf(b, sizeof b, "%d\xC2\xB0", (int) roundf(v));
    else snprintf(b, sizeof b, "%.1f\xC2\xB0", v);
    return b;
}

std::string charge(const std::string &v)
{
    if (v == "Yes") return "Charging";
    if (v == "No") return "Not charging";
    if (v == "Returning") return "Heading home";
    return v;
}

int chord(int y)
{
    float dy = (float) abs(y - CX);
    if (dy >= CX) return 0;
    return (int) (2.0f * sqrtf((float) CX * CX - dy * dy));
}

lv_obj_t *clear(lv_obj_t *parent, int x, int y, int w, int h)
{
    lv_obj_t *o = lv_obj_create(parent);
    lv_obj_remove_style_all(o);
    lv_obj_set_pos(o, x, y);
    lv_obj_set_size(o, w, h);
    lv_obj_remove_flag(o, LV_OBJ_FLAG_SCROLLABLE);
    lv_obj_remove_flag(o, LV_OBJ_FLAG_CLICKABLE);
    return o;
}

lv_obj_t *box(lv_obj_t *parent, int x, int y, int w, int h, lv_color_t color, int radius)
{
    lv_obj_t *o = clear(parent, x, y, w, h);
    lv_obj_set_style_bg_color(o, color, 0);
    lv_obj_set_style_bg_opa(o, LV_OPA_COVER, 0);
    lv_obj_set_style_radius(o, radius, 0);
    return o;
}

lv_obj_t *label(lv_obj_t *parent, const std::string &text, int px, lv_color_t color)
{
    lv_obj_t *l = lv_label_create(parent);
    lv_label_set_text(l, text.c_str());
    lv_obj_set_style_text_font(l, font(px), 0);
    lv_obj_set_style_text_color(l, color, 0);
    return l;
}

lv_obj_t *centered(lv_obj_t *parent, const std::string &text, int y, int px, lv_color_t color, int width)
{
    lv_obj_t *l = label(parent, text, px, color);
    int w = width > 0 ? width : chord(y < CX ? y : y + px) - 40;
    if (w < 80) w = 80;
    lv_obj_set_width(l, w);
    lv_obj_set_style_text_align(l, LV_TEXT_ALIGN_CENTER, 0);
    lv_label_set_long_mode(l, LV_LABEL_LONG_DOT);
    lv_obj_set_height(l, lv_font_get_line_height(font(px)));
    lv_obj_set_pos(l, CX - w / 2, y);
    return l;
}

lv_obj_t *title(Ui::Impl &u, const std::string &text)
{
    return centered(u.body, text, 40, 20, u.th.dim, 240);
}

lv_obj_t *arc(lv_obj_t *parent, int size, int width, int value, lv_color_t color, lv_color_t track, int start, int end)
{
    lv_obj_t *a = lv_arc_create(parent);
    lv_obj_remove_style_all(a);
    lv_obj_set_size(a, size, size);
    lv_obj_center(a);
    lv_obj_remove_flag(a, LV_OBJ_FLAG_CLICKABLE);
    lv_arc_set_rotation(a, 0);
    lv_arc_set_bg_angles(a, start, end);
    lv_arc_set_range(a, 0, 100);
    lv_arc_set_value(a, value < 0 ? 0 : value > 100 ? 100 : value);
    lv_obj_set_style_arc_width(a, width, LV_PART_MAIN);
    lv_obj_set_style_arc_color(a, track, LV_PART_MAIN);
    lv_obj_set_style_arc_rounded(a, true, LV_PART_MAIN);
    lv_obj_set_style_arc_opa(a, LV_OPA_COVER, LV_PART_MAIN);
    lv_obj_set_style_arc_width(a, width, LV_PART_INDICATOR);
    lv_obj_set_style_arc_color(a, color, LV_PART_INDICATOR);
    lv_obj_set_style_arc_rounded(a, true, LV_PART_INDICATOR);
    lv_obj_set_style_arc_opa(a, value > 0 ? LV_OPA_COVER : LV_OPA_TRANSP, LV_PART_INDICATOR);
    return a;
}

static lv_image_dsc_t iconDsc[33];

lv_obj_t *icon(lv_obj_t *parent, Icon i, int size, lv_color_t color)
{
    lv_image_dsc_t &d = iconDsc[i];
    if (!d.data) {
        d.header.magic = LV_IMAGE_HEADER_MAGIC;
        d.header.cf = LV_COLOR_FORMAT_A8;
        d.header.w = kIconPx;
        d.header.h = kIconPx;
        d.header.stride = kIconPx;
        d.data_size = kIconPx * kIconPx;
        d.data = kIconData[i];
    }
    lv_obj_t *holder = clear(parent, 0, 0, size, size);
    lv_obj_t *img = lv_image_create(holder);
    lv_image_set_src(img, &d);
    lv_obj_set_style_image_recolor(img, color, 0);
    lv_obj_set_style_image_recolor_opa(img, LV_OPA_COVER, 0);
    if (size != kIconPx) lv_image_set_scale(img, (uint32_t) (size * 256 / kIconPx));
    lv_obj_center(img);
    return holder;
}

struct TapData {
    Action tap, hold;
    lv_point_t at{};
};

static void tapEvent(lv_event_t *e)
{
    TapData *d = (TapData *) lv_event_get_user_data(e);
    lv_event_code_t c = lv_event_get_code(e);
    if (c == LV_EVENT_DELETE) {
        delete d;
        return;
    }
    lv_indev_t *in = lv_indev_active();
    lv_point_t p{};
    if (in) lv_indev_get_point(in, &p);
    if (c == LV_EVENT_PRESSED) {
        d->at = p;
        return;
    }
    if (abs(p.x - d->at.x) > 24 || abs(p.y - d->at.y) > 24) return;
    if (c == LV_EVENT_LONG_PRESSED && d->hold) {
        Action a = d->hold;
        if (in) lv_indev_wait_release(in);
        a();
    } else if (c == LV_EVENT_SHORT_CLICKED && d->tap) {
        Action a = d->tap;
        a();
    }
}

void onTap(lv_obj_t *o, Action tap, Action hold)
{
    TapData *d = new TapData{std::move(tap), std::move(hold)};
    lv_obj_add_flag(o, LV_OBJ_FLAG_CLICKABLE);
    lv_obj_add_event_cb(o, tapEvent, LV_EVENT_PRESSED, d);
    lv_obj_add_event_cb(o, tapEvent, LV_EVENT_SHORT_CLICKED, d);
    lv_obj_add_event_cb(o, tapEvent, LV_EVENT_LONG_PRESSED, d);
    lv_obj_add_event_cb(o, tapEvent, LV_EVENT_DELETE, d);
}

static Action clicked(Ui::Impl &u, Action a)
{
    if (!a) return nullptr;
    Ui::Impl *p = &u;
    return [p, a]() {
        p->tone(Tone::Click);
        a();
    };
}

static Action holdHint(Ui::Impl &u, Action tap, const Action &hold)
{
    if (tap || !hold) return clicked(u, tap);
    Ui::Impl *p = &u;
    return [p]() { p->toast("Hold to confirm"); };
}

lv_obj_t *button(Ui::Impl &u, lv_obj_t *parent, int cx, int cy, int w, int h, lv_color_t color, Action tap, Action hold)
{
    lv_obj_t *b = box(parent, cx - w / 2, cy - h / 2, w, h, color, h / 2);
    lv_obj_set_style_bg_opa(b, LV_OPA_70, LV_STATE_PRESSED);
    Action t = holdHint(u, tap, hold);
    onTap(b, t, clicked(u, hold));
    return b;
}

lv_obj_t *pill(Ui::Impl &u, lv_obj_t *parent, const std::string &text, int cx, int cy, int w, bool primary, Action tap, Action hold)
{
    lv_obj_t *b = button(u, parent, cx, cy, w, 52, primary ? u.th.accent : u.th.surface2, tap, hold);
    lv_obj_t *l = label(b, text, 18, primary ? u.th.onAccent : u.th.text);
    lv_obj_center(l);
    return b;
}

lv_obj_t *roundBtn(Ui::Impl &u, lv_obj_t *parent, Icon i, const std::string &caption, int cx, int cy, int size,
                   lv_color_t fill, lv_color_t fg, Action tap, Action hold)
{
    lv_obj_t *b = button(u, parent, cx, cy, size, size, fill, tap, hold);
    lv_obj_center(icon(b, i, size * 45 / 100, fg));
    if (!caption.empty()) {
        lv_obj_t *l = label(parent, caption, 14, u.th.dim);
        lv_obj_set_width(l, 100);
        lv_obj_set_style_text_align(l, LV_TEXT_ALIGN_CENTER, 0);
        lv_obj_set_pos(l, cx - 50, cy + size / 2 + 6);
    }
    return b;
}

lv_obj_t *chipRow(lv_obj_t *parent, int y, int width)
{
    lv_obj_t *r = clear(parent, CX - width / 2, y, width, 48);
    lv_obj_add_flag(r, LV_OBJ_FLAG_SCROLLABLE);
    lv_obj_add_flag(r, LV_OBJ_FLAG_CLICKABLE);
    lv_obj_add_flag(r, LV_OBJ_FLAG_USER_1);
    lv_obj_set_scroll_dir(r, LV_DIR_HOR);
    lv_obj_set_scrollbar_mode(r, LV_SCROLLBAR_MODE_OFF);
    lv_obj_set_flex_flow(r, LV_FLEX_FLOW_ROW);
    lv_obj_set_flex_align(r, LV_FLEX_ALIGN_START, LV_FLEX_ALIGN_CENTER, LV_FLEX_ALIGN_CENTER);
    lv_obj_set_style_pad_column(r, 8, 0);
    return r;
}

lv_obj_t *chip(Ui::Impl &u, lv_obj_t *parent, const std::string &text, bool selected, Action tap)
{
    lv_obj_t *c = box(parent, 0, 0, LV_SIZE_CONTENT, 42, selected ? u.th.accent : u.th.surface2, 21);
    lv_obj_set_style_pad_hor(c, 18, 0);
    lv_obj_t *l = label(c, text, 16, selected ? u.th.onAccent : u.th.text);
    lv_obj_align(l, LV_ALIGN_LEFT_MID, 0, 0);
    if (tap) onTap(c, clicked(u, tap));
    return c;
}

void dots(Ui::Impl &u, int count, int active)
{
    if (count < 2) return;
    int gap = 16;
    int x0 = CX - (count - 1) * gap / 2;
    for (int i = 0; i < count; i++) {
        int s = i == active ? 10 : 7;
        box(u.body, x0 + i * gap - s / 2, 440 - s / 2, s, s, i == active ? u.th.accent : u.th.faint, LV_RADIUS_CIRCLE);
    }
}

void empty(Ui::Impl &u, Icon i, const std::string &text)
{
    lv_obj_t *ic = icon(u.body, i, 56, u.th.faint);
    lv_obj_set_pos(ic, CX - 28, 160);
    lv_obj_t *l = label(u.body, text, 18, u.th.dim);
    lv_obj_set_width(l, 280);
    lv_obj_set_style_text_align(l, LV_TEXT_ALIGN_CENTER, 0);
    lv_obj_set_pos(l, CX - 140, 236);
}

void curveList(lv_obj_t *list)
{
    lv_obj_update_layout(list);
    uint32_t n = lv_obj_get_child_count(list);
    for (uint32_t i = 0; i < n; i++) {
        lv_obj_t *r = lv_obj_get_child(list, i);
        lv_area_t a;
        lv_obj_get_coords(r, &a);
        if (a.y2 < -20 || a.y1 > SZ + 20) continue;
        int edge = abs(a.y1 - CX) > abs(a.y2 - CX) ? a.y1 : a.y2;
        int mid = (a.y1 + a.y2) / 2;
        int w = chord((edge + mid) / 2) - 36;
        if (w > 380) w = 380;
        if (w < 220) w = 220;
        if (lv_obj_get_width(r) != w) lv_obj_set_width(r, w);
        int dist = abs(mid - CX);
        lv_opa_t opa = dist < 150 ? LV_OPA_COVER : (lv_opa_t) (dist > 230 ? 90 : 255 - (dist - 150) * 2);
        lv_obj_set_style_opa(r, opa, 0);
    }
}

static void listScroll(lv_event_t *e) { curveList((lv_obj_t *) lv_event_get_current_target(e)); }

lv_obj_t *scrollList(Ui::Impl &u, int top, int bottom)
{
    lv_obj_t *l = clear(u.body, 0, top, SZ, bottom - top);
    lv_obj_add_flag(l, LV_OBJ_FLAG_SCROLLABLE);
    lv_obj_add_flag(l, LV_OBJ_FLAG_CLICKABLE);
    lv_obj_set_scroll_dir(l, LV_DIR_VER);
    lv_obj_set_scrollbar_mode(l, LV_SCROLLBAR_MODE_OFF);
    lv_obj_set_flex_flow(l, LV_FLEX_FLOW_COLUMN);
    lv_obj_set_flex_align(l, LV_FLEX_ALIGN_START, LV_FLEX_ALIGN_CENTER, LV_FLEX_ALIGN_CENTER);
    lv_obj_set_style_pad_row(l, 10, 0);
    lv_obj_set_style_pad_top(l, 8, 0);
    lv_obj_set_style_pad_bottom(l, bottom >= SZ - 10 ? 110 : 20, 0);
    lv_obj_add_event_cb(l, listScroll, LV_EVENT_SCROLL, nullptr);
    u.list = l;
    return l;
}

lv_obj_t *row(Ui::Impl &u, lv_obj_t *list, Icon i, const std::string &name, const std::string &sub,
              const std::string &right, bool active, lv_color_t activeColor, Action tap, Action hold)
{
    lv_obj_t *r = box(list, 0, 0, 360, 70, u.th.surface, 35);
    lv_obj_set_style_bg_color(r, u.th.surface2, LV_STATE_PRESSED);
    if (active) {
        lv_obj_set_style_border_width(r, 2, 0);
        lv_obj_set_style_border_color(r, activeColor, 0);
        lv_obj_set_style_border_opa(r, LV_OPA_60, 0);
    }
    lv_obj_set_flex_flow(r, LV_FLEX_FLOW_ROW);
    lv_obj_set_flex_align(r, LV_FLEX_ALIGN_START, LV_FLEX_ALIGN_CENTER, LV_FLEX_ALIGN_CENTER);
    lv_obj_set_style_pad_left(r, 10, 0);
    lv_obj_set_style_pad_right(r, 20, 0);
    lv_obj_set_style_pad_column(r, 12, 0);
    lv_obj_t *badge = box(r, 0, 0, 46, 46, active ? activeColor : u.th.surface2, LV_RADIUS_CIRCLE);
    lv_obj_center(icon(badge, i, 26, active ? u.th.onAccent : u.th.text));
    lv_obj_t *txt = clear(r, 0, 0, 10, LV_SIZE_CONTENT);
    lv_obj_set_flex_grow(txt, 1);
    lv_obj_set_flex_flow(txt, LV_FLEX_FLOW_COLUMN);
    lv_obj_set_style_pad_row(txt, 2, 0);
    lv_obj_t *n = label(txt, name, 18, u.th.text);
    lv_obj_set_size(n, lv_pct(100), lv_font_get_line_height(font(18)));
    lv_label_set_long_mode(n, LV_LABEL_LONG_DOT);
    if (!sub.empty()) {
        lv_obj_t *s = label(txt, sub, 14, u.th.dim);
        lv_obj_set_size(s, lv_pct(100), lv_font_get_line_height(font(14)));
        lv_label_set_long_mode(s, LV_LABEL_LONG_DOT);
    }
    if (!right.empty()) {
        lv_obj_t *v = label(r, right, 16, active ? activeColor : u.th.dim);
        if (right.size() > 10) {
            lv_obj_set_size(v, 100, lv_font_get_line_height(font(16)));
            lv_obj_set_style_text_align(v, LV_TEXT_ALIGN_RIGHT, 0);
            lv_label_set_long_mode(v, LV_LABEL_LONG_DOT);
        }
    }
    if (tap || hold) {
        Action t = holdHint(u, tap, hold);
        onTap(r, t, clicked(u, hold));
    }
    return r;
}

void kv(Ui::Impl &u, lv_obj_t *list, const std::string &k, const std::string &v)
{
    lv_obj_t *r = box(list, 0, 0, 360, 50, u.th.surface, 25);
    lv_obj_t *a = label(r, k, 16, u.th.dim);
    lv_obj_align(a, LV_ALIGN_LEFT_MID, 20, 0);
    lv_obj_t *b = label(r, v.empty() ? "-" : v, 16, u.th.text);
    lv_obj_set_width(b, lv_pct(58));
    lv_obj_set_style_text_align(b, LV_TEXT_ALIGN_RIGHT, 0);
    lv_label_set_long_mode(b, LV_LABEL_LONG_DOT);
    lv_obj_set_height(b, lv_font_get_line_height(font(16)));
    lv_obj_align(b, LV_ALIGN_RIGHT_MID, -20, 0);
}

lv_obj_t *boardGrid(Ui::Impl &u, lv_obj_t *parent, int y, int cell)
{
    int ch = cell * 3 / 2;
    int gap = cell >= 22 ? 2 : 1;
    int w = 15 * cell + 14 * gap;
    int h = 3 * ch + 2 * gap;
    lv_obj_t *frame = box(parent, CX - w / 2 - 6, y, w + 12, h + 12, hex(0x101010), 10);
    for (int r = 0; r < 3; r++) {
        for (int c = 0; c < 15; c++) {
            int code = u.m.board[r][c];
            uint32_t col = boardColor(code);
            bool tile = code >= 63 && code <= 71;
            lv_obj_t *t = box(frame, 6 + c * (cell + gap), 6 + r * (ch + gap), cell, ch,
                              tile ? hex(col) : hex(0x262626), 3);
            char g = tile ? ' ' : boardGlyph(code);
            if (g != ' ') {
                char s[2] = {g, 0};
                lv_obj_center(label(t, s, cell >= 24 ? 18 : cell >= 18 ? 14 : 12, hex(0xF2F2F2)));
            }
        }
    }
    return frame;
}

}  // namespace roundui

#include "ui_internal.h"

namespace roundui {

static int boardFrameH(int cell)
{
    int ch = cell * 3 / 2;
    int gap = cell >= 22 ? 2 : 1;
    return 3 * ch + 2 * gap + 12;
}

static void logo(Ui::Impl &u, int cy, int maxH, int maxW)
{
    Model &m = u.m;
    if (m.logo.empty()) {
        int side = maxH > 64 ? 64 : maxH;
        lv_obj_set_pos(icon(u.body, I_HOUSE, side, u.th.accent), CX - side / 2, cy - side / 2);
        return;
    }
    u.logoCopy = m.logo;
    lv_image_dsc_t &d = u.logoDsc;
    d = lv_image_dsc_t{};
    d.header.magic = LV_IMAGE_HEADER_MAGIC;
    d.header.cf = LV_COLOR_FORMAT_RGB565;
    d.header.w = m.logoW;
    d.header.h = m.logoH;
    d.header.stride = m.logoW * 2;
    d.data_size = u.logoCopy.size() * 2;
    d.data = (const uint8_t *) u.logoCopy.data();
    lv_obj_t *img = lv_image_create(u.body);
    lv_image_set_src(img, &d);
    int scale = maxH * 256 / (m.logoH > 0 ? m.logoH : 1);
    if (m.logoW * scale / 256 > maxW) scale = maxW * 256 / (m.logoW > 0 ? m.logoW : 1);
    if (scale < 1) scale = 1;
    lv_image_set_scale(img, scale);
    lv_obj_set_pos(img, CX - m.logoW / 2, cy - m.logoH / 2);
}

void buildLock(Ui::Impl &u)
{
    Model &m = u.m;
    Device &d = m.dev;
    if (u.nightClock) {
        u.clockLabel = centered(u.body, d.clock, 190, 64, u.th.dim, 280);
        if (!d.wifiUp) centered(u.body, "No Wi-Fi", 270, 18, u.th.red, 240);
        else if (!d.panelUp) centered(u.body, "Panel offline", 270, 18, u.th.red, 240);
        else if (d.battery >= 0 && d.battery <= 20 && !d.charging) centered(u.body, "Low battery, recharge", 270, 16, u.th.amber, 280);
        return;
    }
    lv_color_t bc = d.battery >= 0 && d.battery <= 15 && !d.charging ? u.th.red : u.th.accent;
    arc(u.body, 454, 8, d.battery, bc, u.th.surface, 120, 60);

    std::string mode = m.prefs.lockScreen;
    bool wantBoard = (mode == "vestaboard" || mode == "both") && m.boardOn;
    bool wantLogo = mode == "logo" || mode == "both" || !wantBoard;

    lv_obj_t *top = clear(u.body, CX - 120, 44, 240, 24);
    lv_obj_set_flex_flow(top, LV_FLEX_FLOW_ROW);
    lv_obj_set_flex_align(top, LV_FLEX_ALIGN_CENTER, LV_FLEX_ALIGN_CENTER, LV_FLEX_ALIGN_CENTER);
    lv_obj_set_style_pad_column(top, 8, 0);
    icon(top, I_WIFI, 18, !d.wifiUp ? u.th.red : d.panelUp ? u.th.accent : u.th.amber);
    if (d.remote) label(top, "Remote", 14, u.th.cyan);
    label(top, pct(d.battery), 14, u.th.dim);
    if (d.charging) icon(top, I_BOLT, 16, u.th.amber);
    std::string warn;
    if (!d.wifiUp) warn = "No Wi-Fi";
    else if (!d.panelUp) warn = "Panel offline";
    if (d.battery >= 0 && d.battery <= 20 && !d.charging) {
        if (!warn.empty()) warn += " · ";
        warn += "Low battery, recharge";
    }

    int cell = 22;
    int boardY = CX - boardFrameH(cell) / 2;
    if (wantBoard && wantLogo) boardY = 196;  // lower than centre, still inside the ring
    int clockPx = wantLogo ? (wantBoard ? 20 : 24) : 44;
    int clockY = wantBoard && wantLogo ? 160 : (wantBoard ? 68 : (wantLogo ? 70 : 78));
    u.clockLabel = centered(u.body, d.clock, clockY, clockPx, u.th.text, 240);
    std::string extra;
    if (m.prefs.featLockWeather && !m.weatherTemp.empty()) extra = m.weatherTemp;
    if (m.prefs.featLockRoom && !m.roomTemp.empty()) {
        if (!extra.empty()) extra += "  ";
        extra += m.roomTemp;
    }
    int datePx = wantLogo ? 16 : 18;
    int extraPx = wantLogo ? 14 : 16;
    if (!wantBoard) {
        centered(u.body, d.date, wantLogo ? 106 : 128, datePx, u.th.dim, 240);
        if (!extra.empty()) centered(u.body, extra, wantLogo ? 128 : 150, extraPx, u.th.faint, 280);
    }

    if (wantBoard && wantLogo) {
        logo(u, 112, 76, 230);
        boardGrid(u, u.body, boardY, cell);
    } else if (wantBoard) {
        boardGrid(u, u.body, boardY, cell);
    } else {
        logo(u, 268, 148, 250);
    }
    if (wantBoard) {
        int below = boardY + boardFrameH(cell) + 10;
        centered(u.body, d.date, below, datePx, u.th.dim, 240);
        if (!warn.empty()) centered(u.body, warn, below + datePx + 4, extraPx, d.panelUp && d.wifiUp ? u.th.amber : u.th.red, 300);
        else if (!extra.empty()) centered(u.body, extra, below + datePx + 4, extraPx, u.th.faint, 280);
    }

    int unread = m.unread();
    if (d.radioOn) {
        Ui::Impl *p = &u;
        lv_obj_t *b = button(u, u.body, CX, 377, 200, 36, u.th.surface2, [p]() {
            if (p->screen != S_LOCK) return;
            p->locked = false;
            p->radioReturn = S_LOCK;
            p->go(S_RADIO);
        });
        lv_obj_set_pos(icon(b, I_SPEAKER, 18, d.radioAnnounce ? u.th.amber : u.th.accent), 14, 9);
        lv_obj_t *l = label(b, d.radioName, 16, u.th.text);
        lv_obj_set_size(l, 146, lv_font_get_line_height(font(16)));
        lv_label_set_long_mode(l, LV_LABEL_LONG_DOT);
        lv_obj_align(l, LV_ALIGN_LEFT_MID, 40, 0);
        if (unread > 0) icon(top, I_MAIL, 16, u.th.cyan);
    } else if (unread > 0) {
        lv_obj_t *b = box(u.body, CX - 70, wantBoard && wantLogo ? 364 : 348, 140, 34, u.th.surface2, 17);
        lv_obj_set_pos(icon(b, I_MAIL, 18, u.th.cyan), 16, 8);
        lv_obj_align(label(b, std::to_string(unread) + " new", 16, u.th.text), LV_ALIGN_LEFT_MID, 44, 0);
    }
    if (!warn.empty() && !wantBoard) {
        int warnY = (d.radioOn || unread > 0) ? 312 : 392;
        centered(u.body, warn, warnY, 14, d.panelUp && d.wifiUp ? u.th.amber : u.th.red, 300);
    }
    box(u.body, CX - 24, 418, 48, 5, u.th.faint, 3);
}

}  // namespace roundui

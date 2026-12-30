#include "ui_internal.h"

namespace roundui {

static const char *kLower[] = {"qwertyuiop", "asdfghjkl", "zxcvbnm"};
static const char *kSym[] = {"1234567890", "@#$%&*-+=", "!?.,:/_"};

static void key(Ui::Impl &u, const std::string &t, int cx, int cy, int w, lv_color_t fill, lv_color_t fg, Action a)
{
    lv_obj_t *b = button(u, u.body, cx, cy, w, 46, fill, a);
    lv_obj_set_style_radius(b, 12, 0);
    lv_obj_center(label(b, t, t.size() > 1 ? 14 : 18, fg));
}

void buildKeyboard(Ui::Impl &u)
{
    Ui::Impl *p = &u;
    centered(u.body, u.kbTitle, 34, 14, u.th.dim, 200);
    lv_obj_t *field = box(u.body, CX - 130, 58, 260, 50, u.th.surface, 16);
    std::string shown = u.draft;
    if (shown.size() > 22) shown = "..." + shown.substr(shown.size() - 20);
    lv_obj_t *t = label(field, shown + "|", 18, u.th.text);
    lv_obj_align(t, LV_ALIGN_LEFT_MID, 14, 0);

    const char **rows = u.kbSym ? kSym : kLower;
    auto add = [p](char ch) {
        return [p, ch]() {
            if ((int) p->draft.size() < p->kbMax) p->draft += ch;
            if (p->kbShift) p->kbShift = false;
            p->refresh();
        };
    };
    for (int r = 0; r < 3; r++) {
        std::string s = rows[r];
        int n = (int) s.size(), kw = 34, step = 37;
        int x0 = CX - (n - 1) * step / 2;
        int y = 148 + r * 52;
        for (int i = 0; i < n; i++) {
            char ch = s[i];
            if (u.kbShift && !u.kbSym) ch = (char) toupper(ch);
            key(u, std::string(1, ch), x0 + i * step, y, kw, u.th.surface2, u.th.text, add(ch));
        }
    }
    key(u, u.kbSym ? "abc" : "123", CX - 166, 252, 56, u.th.surface, u.th.text, [p]() { p->kbSym = !p->kbSym; p->refresh(); });
    key(u, "Del", CX + 166, 252, 56, u.th.surface, u.th.text, [p]() {
        if (!p->draft.empty()) p->draft.pop_back();
        p->refresh();
    });
    key(u, "Aa", CX - 120, 304, 64, u.kbShift ? u.th.accent : u.th.surface, u.kbShift ? u.th.onAccent : u.th.text,
        [p]() { p->kbShift = !p->kbShift; p->refresh(); });
    key(u, "space", CX + 36, 304, 236, u.th.surface2, u.th.dim, add(' '));
    key(u, "Back", CX - 70, 370, 110, u.th.surface, u.th.text, [p]() { p->go(p->kbReturn); });
    key(u, "Done", CX + 70, 370, 110, u.th.accent, u.th.onAccent, [p]() {
        auto done = p->kbDone;
        std::string text = p->draft;
        p->go(p->kbReturn);
        if (done) done(text);
    });
}

}  // namespace roundui

#include "ui_internal.h"

namespace roundui {

void buildMailView(Ui::Impl &u)
{
    Model &m = u.m;
    Ui::Impl *p = &u;
    const Message *msg = nullptr;
    for (auto &x : m.inbox) if (x.id == u.msgId) msg = &x;
    if (!msg) {
        title(u, "Message");
        empty(u, I_MAIL, "This message is gone.");
        return;
    }
    title(u, msg->mine ? "To " + msg->toName : msg->fromName);
    centered(u.body, msg->when, 68, 14, u.th.dim, 240);
    lv_obj_t *card = box(u.body, CX - 160, 98, 320, 200, u.th.surface, 24);
    lv_obj_add_flag(card, LV_OBJ_FLAG_SCROLLABLE);
    lv_obj_add_flag(card, LV_OBJ_FLAG_CLICKABLE);
    lv_obj_set_scroll_dir(card, LV_DIR_VER);
    lv_obj_set_style_pad_all(card, 18, 0);
    lv_obj_t *t = label(card, msg->text, 20, u.th.text);
    lv_obj_set_width(t, lv_pct(100));
    lv_label_set_long_mode(t, LV_LABEL_LONG_WRAP);
    std::string receipt = msg->status;
    if (receipt.empty()) receipt = msg->mine ? "Delivered" : "Read";
    centered(u.body, receipt, 310, 14, u.th.cyan, 300);
    if (!msg->mine) {
        std::string from = msg->from;
        pill(u, u.body, "Reply", CX, 372, 180, true, [p, from]() {
            p->composeTo = from.empty() ? "*" : from;
            p->go(S_COMPOSE);
        });
    }
}

}  // namespace roundui

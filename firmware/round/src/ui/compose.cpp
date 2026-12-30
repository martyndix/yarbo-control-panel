#include "../version.h"
#include "ui_internal.h"

namespace roundui {

static void sendMail(Ui::Impl &u, const std::string &text)
{
    if (text.empty()) return;
    Model *m = &u.m;
    Message msg;
    msg.id = "local" + std::to_string(u.nextCmd);
    msg.mine = true;
    msg.text = text;
    msg.when = m->dev.clock;
    msg.status = "Sending";
    msg.toName = "ALL";
    for (auto &peer : m->peers) if (peer.id == u.composeTo) msg.toName = peer.name;
    m->inbox.insert(m->inbox.begin(), msg);
    std::string id = msg.id;
    u.send(cmd::message(u.composeTo, text), [m, id]() {
        for (size_t i = 0; i < m->inbox.size(); i++) {
            if (m->inbox[i].id == id) {
                m->inbox.erase(m->inbox.begin() + i);
                break;
            }
        }
    });
    u.go(S_MAIL);
    u.toast("Message sent");
}

void buildCompose(Ui::Impl &u)
{
    Model &m = u.m;
    Ui::Impl *p = &u;
    title(u, "Send to");
    lv_obj_t *r = chipRow(u.body, 72, 300);
    lv_obj_t *sel = chip(u, r, "All", u.composeTo == "*", [p]() { p->composeTo = "*"; p->refresh(); });
    for (auto &peer : m.peers) {
        std::string id = peer.id;
        lv_obj_t *c = chip(u, r, peer.name, u.composeTo == id, [p, id]() { p->composeTo = id; p->refresh(); });
        if (u.composeTo == id) sel = c;
    }
    lv_obj_update_layout(r);
    lv_obj_scroll_to_view(sel, LV_ANIM_OFF);

    lv_obj_t *l = scrollList(u, 128, 340);
    for (auto &q : m.prefs.quickReplies) {
        std::string text = q;
        row(u, l, I_SEND, text, "", "", false, u.th.accent, [p, text]() { sendMail(*p, text); });
    }
    pill(u, u.body, "Type a message", CX, 384, 220, true, [p]() {
        p->keyboard("Message", "", ROUND_MSG_CHARS, [p](const std::string &t) { sendMail(*p, t); });
    });
}

}  // namespace roundui

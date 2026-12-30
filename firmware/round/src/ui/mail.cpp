#include "ui_internal.h"

namespace roundui {

void buildMail(Ui::Impl &u)
{
    Model &m = u.m;
    Ui::Impl *p = &u;
    title(u, m.prefs.labels[M_MAIL]);
    if (m.inbox.empty()) {
        empty(u, I_MAIL, "No messages yet.");
    } else {
        lv_obj_t *l = scrollList(u, 76, 340);
        for (auto &msg : m.inbox) {
            std::string id = msg.id;
            std::string who = msg.mine ? "To " + msg.toName : msg.fromName;
            row(u, l, msg.mine ? I_SEND : I_MAIL, who, msg.text, msg.when, msg.unread && !msg.mine, u.th.cyan, [p, id]() {
                p->msgId = id;
                for (auto &x : p->m.inbox) {
                    if (x.id == id && x.unread && !x.mine) {
                        Model *mm = &p->m;
                        auto set = [mm, id](bool v) {
                            return [mm, id, v]() { for (auto &y : mm->inbox) if (y.id == id) y.unread = v; };
                        };
                        p->optimistic(cmd::read(id), set(false), set(true));
                    }
                }
                p->go(S_MAIL_VIEW);
            });
        }
    }
    pill(u, u.body, "New message", CX, 384, 210, true, [p]() {
        p->composeTo = "*";
        p->go(S_COMPOSE);
    });
}

}  // namespace roundui

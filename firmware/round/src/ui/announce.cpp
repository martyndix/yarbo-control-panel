#include <cstdio>

#include "ui_internal.h"

namespace roundui {

static void showTalk(Ui::Impl &u, const char *status, const char *when, int level)
{
    if (u.talkStatus) lv_label_set_text(u.talkStatus, status);
    if (u.talkTime) lv_label_set_text(u.talkTime, when);
    if (u.talkArc) {
        lv_arc_set_value(u.talkArc, level);
        lv_obj_set_style_arc_opa(u.talkArc, level > 0 ? LV_OPA_COVER : LV_OPA_TRANSP, LV_PART_INDICATOR);
    }
}

void Ui::Impl::updateTalk()
{
    if (screen != S_ANNOUNCE) return;
    if (talking) {
        lastInput = now;
        uint32_t ms = host.micMs ? host.micMs() : 0;
        int level = host.micLevel ? host.micLevel() : 0;
        char when[16];
        snprintf(when, sizeof when, "%u.%us", (unsigned) (ms / 1000), (unsigned) ((ms / 100) % 10));
        showTalk(*this, "Recording", when, level);
        if (ms >= 20000) finishTalk();
        return;
    }
    if (announceSending) showTalk(*this, "Sending", "", 0);
}

void Ui::Impl::finishTalk()
{
    if (!talking) return;
    talking = false;
    if (host.micStop) host.micStop();
    uint32_t ms = host.micMs ? host.micMs() : 0;
    if (ms < 400) {
        if (host.micDiscard) host.micDiscard();
        toast("Hold to talk");
        dirty = true;
        return;
    }
    if (!host.sendAnnounce) {
        if (host.micDiscard) host.micDiscard();
        toast("Cannot send");
        dirty = true;
        return;
    }
    announceCmd = nextCmd++;
    announceSending = true;
    pending.push_back({announceCmd, nullptr, nullptr, 0});
    std::string speaker = m.prefs.featAnnounceSpeaker ? (announceSpeaker.empty() ? m.prefs.announceSpeaker : announceSpeaker) : "";
    host.sendAnnounce(announceCmd, speaker);
    dirty = true;
}

void buildAnnounce(Ui::Impl &u)
{
    Ui::Impl *p = &u;
    u.talkStatus = u.talkTime = u.talkArc = u.talkBtn = nullptr;
    title(u, "Announce");
    u.talkArc = arc(u.body, 454, 12, 0, u.th.amber, u.th.surface, 135, 45);
    u.talkBtn = box(u.body, CX - 78, 118, 156, 156, u.th.surface, LV_RADIUS_CIRCLE);
    lv_obj_center(icon(u.talkBtn, I_SPEAKER, 72, u.th.amber));
    lv_obj_add_flag(u.talkBtn, LV_OBJ_FLAG_CLICKABLE);
    lv_obj_add_event_cb(u.talkBtn, [](lv_event_t *e) {
        Ui::Impl *u = (Ui::Impl *) lv_event_get_user_data(e);
        lv_event_code_t code = lv_event_get_code(e);
        if (code == LV_EVENT_PRESSED) {
            if (u->talking || u->announceSending) return;
            if (!u->host.micStart || !u->host.micStart()) {
                u->toast("Microphone unavailable");
                return;
            }
            u->talking = true;
            u->lastInput = u->now;
            u->updateTalk();
        } else if (code == LV_EVENT_RELEASED || code == LV_EVENT_PRESS_LOST) {
            u->finishTalk();
        }
    }, LV_EVENT_ALL, p);
    u.talkStatus = centered(u.body, u.announceSending ? "Sending" : "Hold to talk", 292, 24, u.th.text, 300);
    u.talkTime = centered(u.body, "", 328, 18, u.th.dim, 220);
    std::string where = "Plays on the Radio Player speakers";
    if (u.m.prefs.featAnnounceSpeaker) {
        std::string pick = u.announceSpeaker.empty() ? u.m.prefs.announceSpeaker : u.announceSpeaker;
        where = "Radio Player speakers";
        for (auto &s : u.m.speakers) if (s.id == pick) where = s.name;
        if (!u.m.speakers.empty()) {
            lv_obj_t *chips = chipRow(u.body, 360, 300);
            chip(u, chips, "Player", pick.empty(), [p]() {
                p->announceSpeaker.clear();
                p->refresh();
            });
            for (auto &s : u.m.speakers) {
                NamedId item = s;
                chip(u, chips, item.name, pick == item.id, [p, item]() {
                    p->announceSpeaker = item.id;
                    p->refresh();
                });
            }
        }
    }
    if (!u.m.prefs.featAnnounceSpeaker || u.m.speakers.empty()) centered(u.body, where, 372, 14, u.th.faint, 300);
    if (u.talking) u.updateTalk();
}

}  // namespace roundui

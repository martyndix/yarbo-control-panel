#include "../version.h"
#include "ui_internal.h"

namespace roundui {

void buildDevice(Ui::Impl &u)
{
    Device &d = u.m.dev;
    Ui::Impl *p = &u;
    title(u, u.m.deviceName);
    lv_obj_t *l = scrollList(u, 76, SZ);
    if (d.radioOn) {
        row(u, l, I_SPEAKER, d.radioName, d.radioAnnounce ? "Playing announcement" : "Playing radio", "", true,
            d.radioAnnounce ? u.th.amber : u.th.accent, [p]() {
                p->radioReturn = S_DEVICE;
                p->go(S_RADIO);
            });
    }
    row(u, l, I_SPEAKER, "Announce", "Hold to talk to the house", "", false, u.th.accent, [p]() {
        p->announceReturn = S_DEVICE;
        p->go(S_ANNOUNCE);
    });
    if (u.m.prefs.featRadio) {
        row(u, l, I_PLAY, "Radio", "Stations and this speaker", "", false, u.th.accent, [p]() {
            p->radioReturn = S_DEVICE;
            p->go(S_RADIO);
        });
    }
    if (u.m.prefs.featTimer) {
        std::string sub = p->timerOn ? "Running" : std::to_string(u.m.prefs.timerMinutes) + " min";
        row(u, l, I_SUN, "Timer", sub, "", p->timerOn, u.th.amber, [p]() { p->go(S_TIMER); });
    }
    if (u.m.prefs.featVestaboardNote) {
        row(u, l, I_PENCIL, "Note", "Write a short Vestaboard note", "", false, u.th.accent, [p]() {
            p->keyboard("Note", "", 45, [p](const std::string &text) {
                if (text.empty()) return;
                p->send(cmd::note(text));
                p->toast("Sending note");
            });
        });
    }
    if (u.m.prefs.featAllOff) {
        row(u, l, I_POWER, "All off", "Hold to switch assigned lights off", "", false, u.th.amber, nullptr, [p]() {
            p->send(cmd::simple("home_all_off"));
            p->toast("Turning assigned lights off");
        });
    }
    kv(u, l, "Battery", pct(d.battery) + (d.charging ? " charging" : ""));
    kv(u, l, "Clock", d.clock + (d.date.empty() ? "" : "  " + d.date));
    kv(u, l, "Connection", d.linkStatus.empty() ? "Offline" : d.linkStatus);
    kv(u, l, "Home Wi-Fi", d.homeSsid.empty() ? "Not set" : asciiFold(d.homeSsid));
    row(u, l, I_WIFI, "Travel Wi-Fi", d.travelSsid.empty() ? "Scan and join" : asciiFold(d.travelSsid), "",
        !d.travelSsid.empty() && d.ssid == d.travelSsid, u.th.accent, [p]() {
            p->m.dev.scanning = true;
            p->m.dev.scan.clear();
            if (p->host.scanWifi) p->host.scanWifi();
            p->go(S_WIFI);
        });
    if (!d.travelSsid.empty()) {
        row(u, l, I_CLOSE, "Clear travel Wi-Fi", "", "", false, u.th.accent, [p]() {
            if (p->host.clearTravel) p->host.clearTravel();
            p->m.dev.travelSsid.clear();
            p->toast("Travel Wi-Fi cleared");
            p->refresh();
        });
    }
    kv(u, l, "Firmware", ROUND_FW_VERSION);
    kv(u, l, "Board", d.board);
    row(u, l, I_POWER, "Power off", "Hold to shut down", "", true, u.th.red, nullptr, [p]() {
        if (p->host.powerOff) p->host.powerOff();
    });
}

}  // namespace roundui

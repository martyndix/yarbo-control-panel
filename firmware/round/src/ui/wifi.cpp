#include "ui_internal.h"

namespace roundui {

static void join(Ui::Impl &u, const std::string &ssid, const std::string &pass)
{
    if (u.host.joinTravel) u.host.joinTravel(ssid, pass);
    u.m.dev.travelSsid = ssid;
    u.go(S_DEVICE);
    u.toast("Travel Wi-Fi saved");
}

void buildWifi(Ui::Impl &u)
{
    Device &d = u.m.dev;
    Ui::Impl *p = &u;
    title(u, "Travel Wi-Fi");
    if (d.scanning) {
        empty(u, I_WIFI, "Scanning for networks...");
        return;
    }
    lv_obj_t *l = scrollList(u, 76, SZ);
    row(u, l, I_PENCIL, "Enter network name", "Hidden or phone hotspot", "", false, u.th.accent, [p]() {
        p->keyboard("Network name", "", 32, [p](const std::string &ssid) {
            if (ssid.empty()) return;
            p->keyboard("Password", "", 63, [p, ssid](const std::string &pass) { join(*p, ssid, pass); });
        });
    });
    for (auto &h : d.scan) {
        WifiHit hit = h;
        row(u, l, I_WIFI, asciiFold(h.ssid), h.open ? "Open" : "Secured", std::to_string(h.rssi), false, u.th.accent, [p, hit]() {
            if (hit.open) {
                join(*p, hit.ssid, "");
                return;
            }
            std::string ssid = hit.ssid;
            p->keyboard(asciiFold(ssid), "", 63, [p, ssid](const std::string &pass) { join(*p, ssid, pass); });
        });
    }
    if (d.scan.empty()) kv(u, l, "Networks", "None found");
    row(u, l, I_REFRESH, "Scan again", "", "", false, u.th.accent, [p]() {
        p->m.dev.scanning = true;
        if (p->host.scanWifi) p->host.scanWifi();
        p->refresh();
    });
}

}  // namespace roundui

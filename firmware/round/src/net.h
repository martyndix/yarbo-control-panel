#pragma once

#include <cstdint>
#include <string>
#include <vector>

#include "model.h"

namespace net {

enum class EventKind { Status, Plans, Logo, Still, Command, Scan, Link, OtaStart, OtaFailed, Radio };

struct Event {
    EventKind kind = EventKind::Link;
    uint32_t id = 0;
    bool ok = false;
    std::string body;
    std::string error;
    std::vector<roundui::WifiHit> scan;
    bool wifiUp = false, remote = false, panelUp = false, configured = false;
    std::string ssid, homeSsid, travelSsid, linkStatus, name;
    bool announce = false;
    int volume = 0;
};

void begin();
void post(uint32_t id, const std::string &payload);
void announce(uint32_t id, const std::string &speaker = "");
void fetchStill(const std::string &camera);
void loadPlans(bool refresh);
void scanWifi();
void joinTravel(const std::string &ssid, const std::string &pass);
void clearTravel();
void setAwake(bool awake);
void muteRadio();
void setPower(int battery, bool charging);
bool next(Event &out);
void pollSerial();
void announceReady();
bool configured();
std::string cachedStatus();
std::string cachedLogo();
std::string deviceName();

}  // namespace net

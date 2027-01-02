#pragma once

#include <functional>
#include <string>

#include "../model.h"

namespace roundui {

enum class Tone { Click, Message, Alert, Update };

struct Host {
    /* Queue a POST to /api/device.php. The id comes back through Ui::commandDone. */
    std::function<void(uint32_t id, const std::string &payload)> post;
    std::function<void(bool refresh)> loadPlans;
    std::function<void()> scanWifi;
    std::function<void(const std::string &ssid, const std::string &pass)> joinTravel;
    std::function<void()> clearTravel;
    std::function<void()> powerOff;
    std::function<void(Tone)> tone;
    std::function<void(int pct)> brightness;
    std::function<void(bool on)> display;
    std::function<void()> muteRadio;
    std::function<bool()> micStart;
    std::function<void()> micStop;
    std::function<void()> micDiscard;
    std::function<bool()> micRecording;
    std::function<int()> micLevel;
    std::function<uint32_t()> micMs;
    std::function<void(uint32_t id, const std::string &speaker)> sendAnnounce;
    std::function<void(const std::string &camera)> fetchStill;
};

enum Screen {
    S_SETUP, S_LOCK, S_MENU, S_ROBOTS, S_YARBO, S_LYMOW, S_VACUUM, S_NOTE, S_POWER,
    S_HOUSE, S_TV, S_HEAT, S_ACCESS, S_MAIL, S_MAIL_VIEW, S_COMPOSE, S_KEYBOARD, S_DEVICE,
    S_WIFI, S_UPDATE, S_ZONES, S_ROOMS, S_RADIO, S_ANNOUNCE,
    S_LEVEL, S_COVER, S_STILL, S_TIMER, S_CAMERAS
};

class Ui {
public:
    Ui(Model &model, Host host);
    void begin();
    void tick(uint32_t nowMs);
    void statusApplied(const ApplyResult &r);
    void commandDone(uint32_t id, bool ok, const std::string &error);
    void back();
    void togglePower();
    void wake();
    bool awake() const;
    void open(Screen s, int page = 0);
    void showAlert(int id);
    void toast(const std::string &text);
    void radioChanged(bool on, const std::string &name, bool announce, int volume);
    void stillArrived(bool ok);
    void gesture();
    Screen screen() const;

    struct Impl;
    Impl *impl;
};

}  // namespace roundui

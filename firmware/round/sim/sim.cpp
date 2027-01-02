// Desktop renderer for the Round UI. Writes one PPM per screen.
#include <lvgl.h>
#include <cstdio>
#include <fstream>
#include <sstream>
#include <string>
#include <vector>

#include "model.h"
#include "ui/ui.h"
#include "ui/ui_internal.h"

using namespace roundui;

static std::vector<uint16_t> fb(466 * 466);
static uint32_t clockMs = 1000;
static int tx = 0, ty = 0;
static bool tdown = false;

static void flush(lv_display_t *d, const lv_area_t *, uint8_t *) { lv_display_flush_ready(d); }
static void read(lv_indev_t *, lv_indev_data_t *data)
{
    data->point.x = tx;
    data->point.y = ty;
    data->state = tdown ? LV_INDEV_STATE_PRESSED : LV_INDEV_STATE_RELEASED;
}

static void pump(Ui &ui, int ms = 100)
{
    for (int i = 0; i < ms; i += 20) {
        clockMs += 20;
        ui.tick(clockMs);
        lv_timer_handler();
    }
    lv_refr_now(nullptr);
}

static void save(const std::string &path)
{
    FILE *f = fopen(path.c_str(), "wb");
    fprintf(f, "P6\n466 466\n255\n");
    for (int y = 0; y < 466; y++) {
        for (int x = 0; x < 466; x++) {
            uint16_t v = fb[y * 466 + x];
            unsigned char px[3] = {(unsigned char) ((v >> 11) << 3), (unsigned char) (((v >> 5) & 63) << 2), (unsigned char) ((v & 31) << 3)};
            int dx = x - 233, dy = y - 233;
            if (dx * dx + dy * dy > 233 * 233) px[0] = px[1] = px[2] = 40;
            fwrite(px, 1, 3, f);
        }
    }
    fclose(f);
}

static void drag(Ui &ui, int x0, int y0, int x1, int y1)
{
    tx = x0; ty = y0; tdown = true; pump(ui, 60);
    for (int i = 1; i <= 8; i++) { tx = x0 + (x1 - x0) * i / 8; ty = y0 + (y1 - y0) * i / 8; pump(ui, 40); }
    tdown = false; pump(ui, 100);
}

static void tap(Ui &ui, int x, int y, int hold = 80)
{
    tx = x; ty = y; tdown = true; pump(ui, hold);
    tdown = false; pump(ui, 100);
}

static int failures = 0;
static void check(bool ok, const char *what)
{
    printf("%s %s\n", ok ? "ok  " : "FAIL", what);
    if (!ok) failures++;
}

int main(int argc, char **argv)
{
    std::string out = argc > 1 ? argv[1] : ".";
    std::ifstream in(argc > 2 ? argv[2] : "sample.json");
    std::stringstream ss;
    ss << in.rdbuf();
    std::string json = ss.str();

    lv_init();
    lv_tick_set_cb([]() -> uint32_t { return clockMs; });
    lv_display_t *d = lv_display_create(466, 466);
    lv_display_set_color_format(d, LV_COLOR_FORMAT_RGB565);
    lv_display_set_buffers(d, fb.data(), nullptr, fb.size() * 2, LV_DISPLAY_RENDER_MODE_DIRECT);
    lv_display_set_flush_cb(d, flush);
    lv_indev_t *indev = lv_indev_create();
    lv_indev_set_type(indev, LV_INDEV_TYPE_POINTER);
    lv_indev_set_read_cb(indev, read);
    lv_indev_set_long_press_time(indev, 800);

    Model m;
    applyStatus(m, json.data(), json.size());
    std::string plans = R"({"ok":true,"plans":[{"id":1,"name":"Front lawn"},{"id":2,"name":"Back garden"},{"id":3,"name":"Driveway"}]})";
    applyPlans(m, plans.data(), plans.size());
    m.dev.configured = true;
    m.dev.wifiUp = m.dev.panelUp = true;
    m.dev.battery = 82;
    m.dev.clock = "09:41";
    m.dev.date = "Wed 30 Dec";
    m.dev.homeSsid = m.dev.ssid = "HomeNet";
    m.dev.travelSsid = "Phone";
    m.dev.linkStatus = "Home network";
    m.dev.board = "AMOLED 1.75";
    m.dev.scan = {{"Cafe Guest", true, -52}, {"Phone", false, -60}, {"Hotel", false, -71}};

    std::vector<std::pair<uint32_t, std::string>> sent;
    uint32_t talkAt = 0, held = 0;
    bool talking = false;
    uint32_t announced = 0;
    Host h;
    h.post = [&](uint32_t id, const std::string &p) { sent.push_back({id, p}); };
    h.micStart = [&]() {
        talking = true;
        talkAt = clockMs;
        return true;
    };
    h.micStop = [&]() {
        if (talking) held = clockMs - talkAt;
        talking = false;
    };
    h.micDiscard = [&]() { talking = false; held = 0; };
    h.micRecording = [&]() { return talking; };
    h.micLevel = []() { return 42; };
    h.micMs = [&]() { return talking ? clockMs - talkAt : held; };
    h.sendAnnounce = [&](uint32_t id, const std::string &) { announced = id; };
    int tones = 0;
    h.tone = [&](Tone) { tones++; };
    Ui ui(m, h);
    ui.begin();
    pump(ui);
    save(out + "/lock.ppm");

    drag(ui, 233, 400, 233, 200);
    check(ui.screen() == S_MENU, "swipe up unlocks");
    save(out + "/menu.ppm");
    drag(ui, 233, 55, 411, 233);
    check(ui.screen() == S_MENU && ui.impl->menuSel == 2, "menu drag highlights");
    tap(ui, 233, 55);
    check(ui.screen() == S_ROBOTS, "menu tap opens");
    save(out + "/robots.ppm");
    tap(ui, 233, 120);
    check(ui.screen() == S_YARBO, "robot row opens Yarbo");
    save(out + "/yarbo.ppm");
    drag(ui, 330, 200, 150, 200);
    check(ui.impl->page == 1, "swipe left pages Yarbo");
    save(out + "/yarbo_status.ppm");
    const char *names[] = {"", "", "yarbo_health", "yarbo_plans", "yarbo_lights"};
    for (int i = 2; i < 5; i++) {
        ui.open(S_YARBO, i);
        pump(ui);
        save(out + "/" + names[i] + ".ppm");
    }
    drag(ui, 30, 233, 220, 233);
    check(ui.screen() == S_ROBOTS, "edge swipe goes back");

    ui.open(S_HOUSE);
    pump(ui);
    save(out + "/house.ppm");
    drag(ui, 233, 340, 233, 140);
    pump(ui);
    save(out + "/house_tv.ppm");
    drag(ui, 233, 140, 233, 340);
    pump(ui);
    bool before = m.home[0].on;
    tap(ui, 233, 190);
    check(m.home[0].on != before && !sent.empty(), "house toggle is optimistic");
    ui.commandDone(sent.back().first, false, "Device offline");
    pump(ui);
    check(m.home[0].on == before, "failed command rolls back");
    save(out + "/house_error.ppm");
    pump(ui, 3000);
    ui.impl->tvId = "hisense:192.168.1.50";
    ui.open(S_TV);
    pump(ui);
    save(out + "/tv.ppm");
    size_t tvSent = sent.size();
    tap(ui, 323, 230);
    check(sent.size() == tvSent + 1 && sent.back().second.find("volume_up") != std::string::npos, "TV volume up");
    ui.commandDone(sent.back().first, true, "");
    pump(ui);
    ui.back();
    check(ui.screen() == S_HOUSE, "TV back returns to House");

    ui.open(S_LYMOW);
    m.zones[0].on = true;
    ui.impl->rebuild();
    pump(ui);
    save(out + "/lymow.ppm");
    size_t n = sent.size();
    tap(ui, 119, 338);
    check(sent.size() == n, "short tap does not start Lymow");
    pump(ui, 3000);
    tap(ui, 119, 338, 1000);
    check(sent.size() == n + 1 && sent.back().second.find("start") != std::string::npos, "hold starts Lymow");

    ui.impl->robotId = "vac1";
    ui.impl->msgId = m.inbox[0].id;
    struct { Screen s; const char *n; } list[] = {
        {S_ZONES, "zones"}, {S_VACUUM, "vacuum"}, {S_ROOMS, "rooms"}, {S_NOTE, "note"}, {S_POWER, "power"},
        {S_HEAT, "heat"}, {S_ACCESS, "access"}, {S_MAIL, "mail"}, {S_MAIL_VIEW, "mail_view"},
        {S_COMPOSE, "compose"}, {S_DEVICE, "device"}, {S_WIFI, "wifi"}};
    for (auto &s : list) {
        ui.open(s.s);
        pump(ui);
        save(out + "/" + s.n + ".ppm");
    }
    ui.impl->keyboard("Message", "On my way", 180, nullptr);
    pump(ui);
    save(out + "/keyboard.ppm");
    ui.open(S_LOCK);
    ui.showAlert(A_YARBO);
    pump(ui, 20);
    save(out + "/alert.ppm");
    tap(ui, 233, 233);
    check(ui.screen() == S_YARBO, "alert tap opens target page");
    ui.togglePower();
    check(!ui.awake(), "power button sleeps");
    ui.togglePower();
    check(ui.awake() && ui.screen() == S_LOCK, "power button wakes to lock");
    ui.open(S_HOUSE);
    ui.impl->setAwake(false);
    check(!ui.awake() && ui.screen() == S_HOUSE, "screen can sleep on a control page");
    ui.wake();
    check(ui.awake() && ui.screen() == S_LOCK, "wake from a control page shows the lock screen");
    ui.radioChanged(true, "Classic FM", false, 60);
    pump(ui);
    save(out + "/lock_radio.ppm");
    drag(ui, 233, 377, 233, 200);
    check(ui.screen() == S_MENU, "swipe from radio chip unlocks");
    ui.open(S_DEVICE);
    pump(ui);
    save(out + "/device_radio.ppm");
    ui.open(S_TIMER);
    pump(ui);
    save(out + "/timer.ppm");
    n = sent.size();
    int minutes = ui.impl->m.prefs.timerMinutes;
    tap(ui, CX + 90, 270);
    check(sent.size() == n + 1 && sent.back().second.find("round_timer") != std::string::npos && ui.impl->m.prefs.timerMinutes == minutes + 1,
          "timer plus adds a minute");
    ui.commandDone(sent.back().first, true, "");
    pump(ui);
    save(out + "/timer_plus.ppm");
    tap(ui, CX, 360);
    check(ui.impl->timerOn, "timer start uses the chosen minutes");
    pump(ui);
    save(out + "/timer_run.ppm");
    ui.impl->timerOn = false;
    ui.impl->m.prefs.timerAction = "flash";
    ui.impl->timerOn = true;
    ui.impl->timerEnds = clockMs;
    tones = 0;
    pump(ui, 40);
    check(ui.impl->timerDone && ui.awake() && tones == 0, "timer flash finishes without a beep");
    save(out + "/timer_flash.ppm");
    tap(ui, 233, 233);
    check(!ui.impl->timerDone, "timer flash tap dismisses");
    ui.impl->m.prefs.timerAction = "both";
    ui.impl->timerOn = true;
    ui.impl->timerEnds = clockMs;
    tones = 0;
    pump(ui, 40);
    check(ui.impl->timerDone && tones == 1, "timer both beeps and flashes");
    tap(ui, 233, 233);
    ui.impl->m.prefs.timerAction = "beep";
    ui.impl->timerOn = true;
    ui.impl->timerEnds = clockMs;
    tones = 0;
    pump(ui, 40);
    check(!ui.impl->timerDone && tones == 1, "timer beep finishes without a flash");
    ui.open(S_TIMER);
    pump(ui);
    save(out + "/timer_beep.ppm");
    ui.open(S_ANNOUNCE);
    pump(ui);
    save(out + "/announce_send.ppm");
    tx = 233; ty = 196; tdown = true; pump(ui, 500);
    save(out + "/announce_talk.ppm");
    tdown = false; pump(ui, 80);
    check(announced != 0, "hold sends an announcement");
    ui.commandDone(announced, true, "");
    pump(ui);
    save(out + "/announce_sent.ppm");
    ui.open(S_LOCK);
    ui.impl->m.dev.panelUp = false;
    ui.impl->m.dev.linkStatus = "Panel unreachable";
    ui.impl->rebuild();
    pump(ui);
    save(out + "/lock_offline.ppm");
    ui.impl->m.dev.panelUp = true;
    ui.impl->m.dev.battery = 12;
    ui.impl->m.dev.charging = false;
    ui.impl->rebuild();
    pump(ui);
    save(out + "/lock_battery.ppm");
    ui.impl->m.dev.battery = 82;
    ui.impl->m.dev.panelUp = true;
    ui.open(S_WIFI);
    pump(ui);
    save(out + "/wifi.ppm");
    ui.open(S_CAMERAS);
    pump(ui);
    save(out + "/cameras.ppm");
    ui.impl->showFind();
    pump(ui, 20);
    save(out + "/find.ppm");
    check(ui.impl->finding && !sent.empty() && sent.back().second.find("round_found") != std::string::npos, "locate rings and tells the panel");
    tap(ui, 233, 233);
    check(!ui.impl->finding, "locate tap dismisses");
    ui.impl->m.night = true;
    tones = 0;
    ui.impl->showFind();
    pump(ui, 20);
    save(out + "/find_night.ppm");
    check(ui.impl->finding && tones == 0, "locate warns before the night beep");
    pump(ui, 1800);
    check(ui.impl->finding && tones == 1, "locate beeps during night hours");
    tap(ui, 233, 233);
    ui.impl->m.night = false;
    ui.open(S_LOCK);
    pump(ui, 2800);
    tap(ui, 233, 377);
    check(ui.screen() == S_RADIO, "lock chip opens radio");
    save(out + "/radio.ppm");
    n = sent.size();
    tap(ui, 233, 372);
    check(sent.size() == n + 1 && sent.back().second.find("radio_stop") != std::string::npos && ui.screen() == S_LOCK,
          "stop here returns to lock");
    pump(ui, 3000);
    ui.radioChanged(true, "Announcement", true, 80);
    pump(ui);
    save(out + "/lock_announce.ppm");
    pump(ui, 3000);
    tap(ui, 233, 377);
    save(out + "/announce.ppm");
    ui.radioChanged(false, "", false, 0);
    pump(ui);
    check(ui.screen() == S_LOCK, "finished announcement leaves radio screen");
    struct { const char *head, *n, *status; RobotPic pic; } heads[] = {
        {"Snow Blower", "yarbo_snow", "Clearing driveway", P_YARBO_SNOW},
        {"Leaf Blower", "yarbo_blower", "Clearing patio", P_YARBO_BLOWER},
        {"None", "yarbo_core", "Idle", P_YARBO_CORE}};
    for (auto &h : heads) {
        m.yarbo.head = h.head;
        m.yarbo.status = h.status;
        check(yarboPic(m) == h.pic, "Yarbo picture follows head");
        ui.open(S_YARBO);
        pump(ui);
        save(out + "/" + h.n + ".ppm");
    }
    ui.showAlert(A_LYMOW);
    pump(ui, 20);
    save(out + "/alert_lymow.ppm");

    ui.impl->closeAlert();
    m.prefs.featNightClock = true;
    m.prefs.nightClockFollow = false;
    m.prefs.nightClockStart = "22:00";
    m.prefs.nightClockEnd = "07:00";
    m.prefs.screenOff = 2;
    m.prefs.lockAfter = 1;
    m.dev.clock = "23:10";
    m.dev.charging = true;
    m.night = false;
    m.quiet = false;
    ui.open(S_LOCK);
    pump(ui, 100);
    check(ui.awake() && ui.impl->nightClock, "night clock stays on while plugged in");
    m.dev.charging = false;
    pump(ui, 100);
    check(!ui.impl->nightClock, "unplugging ends the night clock");
    pump(ui, 3500);
    check(!ui.awake(), "unplugged night clock lets the screen turn off");
    m.dev.charging = true;
    ui.wake();
    pump(ui, 100);
    check(ui.awake() && ui.impl->nightClock, "plugged-in night clock returns");
    ui.togglePower();
    check(!ui.awake() && !ui.impl->nightClock, "PWR turns night mode off");
    pump(ui, 3500);
    check(!ui.awake(), "PWR keeps night mode off");
    ui.togglePower();
    pump(ui, 100);
    check(ui.awake() && !ui.impl->nightClock, "waking after PWR stays out of night mode");

    ui.impl->closeAlert();
    m.dev.clock = "09:41";
    m.night = false;
    m.quiet = false;
    ui.impl->nightClockOff = false;
    ui.impl->setAwake(false);
    m.prefs.alerts[A_YARBO].flash = true;
    m.prefs.alerts[A_YARBO].beep = true;
    tones = 0;
    ui.showAlert(A_YARBO);
    check(ui.awake() && tones == 1, "flash turns the screen on and beep sounds");
    ui.impl->closeAlert();
    ui.impl->setAwake(false);
    m.prefs.alerts[A_YARBO].flash = false;
    tones = 0;
    ui.showAlert(A_YARBO);
    check(!ui.awake() && tones == 1, "beep can sound while the screen stays off");
    m.prefs.alerts[A_YARBO].flash = true;
    m.night = true;
    tones = 0;
    ui.showAlert(A_YARBO);
    check(ui.awake() && tones == 0, "alert beep stays silent at night");
    ui.impl->closeAlert();
    ui.impl->m.night = false;

    m.prefs.accent = "#2244ff";
    ui.open(S_MENU);
    pump(ui);
    save(out + "/accent.ppm");
    m.prefs.accent = "mint";

    ui.impl->homePick = "l1";
    ui.open(S_LEVEL);
    pump(ui);
    save(out + "/level_colour.ppm");
    n = sent.size();
    drag(ui, 150, 170, 310, 170);
    check(ui.screen() == S_LEVEL, "colour slider stays on the light screen");
    check(sent.size() == n + 1 && sent.back().second.find("home_colour") != std::string::npos, "colour slider sends a colour");
    if (sent.size() > n) ui.commandDone(sent.back().first, true, "");

    ui.impl->homePick = "l2";
    ui.open(S_LEVEL);
    pump(ui);
    save(out + "/level_kelvin.ppm");
    n = sent.size();
    drag(ui, 160, 212, 300, 212);
    check(ui.screen() == S_LEVEL, "warmth slider stays on the light screen");
    check(sent.size() == n + 1 && sent.back().second.find("home_kelvin") != std::string::npos, "warmth slider sends a colour temperature");
    return failures ? 1 : 0;
}

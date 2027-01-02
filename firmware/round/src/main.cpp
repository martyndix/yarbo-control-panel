#include <Arduino.h>
#include <esp_heap_caps.h>
#include <lvgl.h>
#include <sys/time.h>
#include <time.h>

#include "board.h"
#include "model.h"
#include "net.h"
#include "ui/ui.h"
#include "version.h"

using namespace roundui;

static Model model;
static Ui *ui = nullptr;
static int rotation = -1;
static bool clockSet = false;
static uint32_t lastRtcWrite = 0;
static bool swallow = false;

static void flushCb(lv_display_t *disp, const lv_area_t *a, uint8_t *px)
{
    board::flush(a->x1, a->y1, a->x2, a->y2, (uint16_t *) px);
    lv_display_flush_ready(disp);
}

static void rounderCb(lv_event_t *e)
{
    lv_area_t *a = (lv_area_t *) lv_event_get_param(e);
    a->x1 &= ~1;
    a->y1 &= ~1;
    a->x2 |= 1;
    a->y2 |= 1;
}

static void touchCb(lv_indev_t *, lv_indev_data_t *data)
{
    static int lx = 0, ly = 0;
    int x, y;
    bool down = board::touch(x, y);
    if (down && ui && !ui->awake()) {
        ui->wake();
        swallow = true;
    }
    if (!down) swallow = false;
    if (down) {
        lx = x;
        ly = y;
    }
    data->point.x = lx;
    data->point.y = ly;
    data->state = down && !swallow ? LV_INDEV_STATE_PRESSED : LV_INDEV_STATE_RELEASED;
}

static void setClock(long epoch)
{
    if (epoch < 1700000000) return;
    timeval tv{(time_t) epoch, 0};
    settimeofday(&tv, nullptr);
    clockSet = true;
}

static void updateClock()
{
    if (!clockSet) return;
    time_t t = time(nullptr) + model.clockOffset;
    struct tm tm;
    gmtime_r(&t, &tm);
    char b[24];
    strftime(b, sizeof b, "%H:%M", &tm);
    model.dev.clock = b;
    static const char *days[] = {"Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"};
    static const char *months[] = {"Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"};
    snprintf(b, sizeof b, "%s %d %s", days[tm.tm_wday], tm.tm_mday, months[tm.tm_mon]);
    model.dev.date = b;
}

static void applyRotation()
{
    if (rotation == model.prefs.rotation) return;
    rotation = model.prefs.rotation;
    board::setRotation(rotation);
    lv_obj_invalidate(lv_screen_active());
}

static void handle(net::Event &e)
{
    Device &d = model.dev;
    switch (e.kind) {
    case net::EventKind::Status: {
        ApplyResult r = applyStatus(model, e.body.data(), e.body.size());
        if (!r.ok) break;
        if (model.clockEpoch > 1700000000) {
            setClock(model.clockEpoch);
            if (!lastRtcWrite || millis() - lastRtcWrite > 3600000UL) {
                lastRtcWrite = millis();
                board::rtcWrite(model.clockEpoch);
            }
            updateClock();
        }
        applyRotation();
        ui->statusApplied(r);
        break;
    }
    case net::EventKind::Plans:
        applyPlans(model, e.body.data(), e.body.size());
        break;
    case net::EventKind::Still:
        if (e.ok) applyStill(model, (const uint8_t *) e.body.data(), e.body.size());
        ui->stillArrived(e.ok);
        break;
    case net::EventKind::Logo:
        if (e.ok) {
            applyLogo(model, (const uint8_t *) e.body.data(), e.body.size());
        } else {
            model.logo.clear();
            model.logoW = model.logoH = 0;
            model.revision++;
        }
        break;
    case net::EventKind::Command:
        ui->commandDone(e.id, e.ok, e.error);
        break;
    case net::EventKind::Scan:
        d.scan = std::move(e.scan);
        d.scanning = false;
        model.revision++;
        break;
    case net::EventKind::Link: {
        bool was = d.configured;
        d.wifiUp = e.wifiUp;
        d.remote = e.remote;
        d.panelUp = e.panelUp;
        d.configured = e.configured;
        d.ssid = e.ssid;
        d.homeSsid = e.homeSsid;
        d.travelSsid = e.travelSsid;
        d.linkStatus = e.linkStatus;
        if (!model.haveStatus && !e.name.empty()) model.deviceName = asciiFold(e.name);
        model.revision++;
        if (was != d.configured) ui->open(d.configured ? S_LOCK : S_SETUP);
        break;
    }
    case net::EventKind::Radio:
        ui->radioChanged(e.ok, e.name, e.announce, e.volume);
        break;
    case net::EventKind::OtaStart:
        d.updating = true;
        ui->wake();
        ui->open(S_UPDATE);
        board::sound(board::SND_UPDATE, model.prefs.volume);
        break;
    case net::EventKind::OtaFailed:
        d.updating = false;
        ui->open(S_LOCK);
        ui->toast("Update failed");
        break;
    }
}

void setup()
{
    Serial.setRxBufferSize(4096);
    Serial.begin(115200);
    Serial.setTxTimeoutMs(0);
    net::announceReady();

    board::begin();
    net::begin();
    net::announceReady();

    model.dev.board = board::name();
    model.dev.configured = net::configured();
    model.deviceName = asciiFold(net::deviceName());
    std::string cached = net::cachedStatus();
    if (!cached.empty()) applyStatus(model, cached.data(), cached.size());
    model.roundFind = false;
    model.otaPending = false;
    std::string logo = net::cachedLogo();
    if (!logo.empty()) applyLogo(model, (const uint8_t *) logo.data(), logo.size());
    setClock(board::rtcRead());
    updateClock();
    model.dev.battery = board::battery();
    model.dev.charging = board::charging();
    net::setPower(model.dev.battery, model.dev.charging);

    lv_init();
    lv_tick_set_cb([]() -> uint32_t { return millis(); });
    lv_display_t *disp = lv_display_create(ROUND_SCREEN, ROUND_SCREEN);
    lv_display_set_color_format(disp, LV_COLOR_FORMAT_RGB565);
    size_t bytes = ROUND_SCREEN * 48 * 2;
    void *buf = heap_caps_malloc(bytes, MALLOC_CAP_DMA | MALLOC_CAP_INTERNAL);
    if (!buf) buf = heap_caps_malloc(bytes, MALLOC_CAP_SPIRAM);
    lv_display_set_buffers(disp, buf, nullptr, bytes, LV_DISPLAY_RENDER_MODE_PARTIAL);
    lv_display_set_flush_cb(disp, flushCb);
    lv_display_add_event_cb(disp, rounderCb, LV_EVENT_INVALIDATE_AREA, nullptr);

    lv_indev_t *indev = lv_indev_create();
    lv_indev_set_type(indev, LV_INDEV_TYPE_POINTER);
    lv_indev_set_read_cb(indev, touchCb);
    lv_indev_set_long_press_time(indev, 800);

    Host h;
    h.post = [](uint32_t id, const std::string &p) { net::post(id, p); };
    h.loadPlans = [](bool refresh) { net::loadPlans(refresh); };
    h.scanWifi = []() { net::scanWifi(); };
    h.joinTravel = [](const std::string &s, const std::string &p) { net::joinTravel(s, p); };
    h.clearTravel = []() { net::clearTravel(); };
    h.powerOff = []() { board::powerOff(); };
    h.muteRadio = []() { net::muteRadio(); };
    h.micStart = []() {
        net::muteRadio();
        return board::micStart();
    };
    h.micStop = []() { board::micStop(); };
    h.micDiscard = []() { board::micDiscard(); };
    h.micRecording = []() { return board::micRecording(); };
    h.micLevel = []() { return board::micLevel(); };
    h.micMs = []() { return board::micMs(); };
    h.sendAnnounce = [](uint32_t id, const std::string &speaker) { net::announce(id, speaker); };
    h.fetchStill = [](const std::string &camera) { net::fetchStill(camera); };
    h.tone = [](Tone t) { board::sound((board::Sound) t, model.prefs.volume); };
    h.brightness = [](int pct) { board::setBrightness(pct); };
    h.display = [](bool on) {
        board::setDisplayOn(on);
        net::setAwake(on);
    };
    ui = new Ui(model, h);
    applyRotation();
    ui->begin();
}

void loop()
{
    static uint32_t lastReady = 0, lastPower = 0, lastClock = 0;
    uint32_t now = millis();
    net::pollSerial();
    if (!net::configured() && now - lastReady > 2000) {
        lastReady = now;
        net::announceReady();
    }

    net::Event e;
    while (net::next(e)) handle(e);

    if (board::powerPressed()) ui->togglePower();
    if (board::backPressed()) {
        if (ui->awake()) ui->back();
        else ui->wake();
    }
    if (!ui->awake() && model.prefs.liftToWake && board::lifted()) ui->wake();
    if (model.prefs.featGesture) {
        bool hit = model.prefs.gesture == "double_tap" ? board::doubleTapped() : board::shaken();
        if (hit) ui->gesture();
    }

    if (now - lastPower > 5000) {
        lastPower = now;
        int b = board::battery();
        bool c = board::charging();
        if (b != model.dev.battery || c != model.dev.charging) {
            model.dev.battery = b;
            model.dev.charging = c;
            model.revision++;
        }
        net::setPower(b, c);
    }
    if (now - lastClock > 1000) {
        lastClock = now;
        updateClock();
    }

    ui->tick(now);
    if (ui->awake()) {
        lv_timer_handler();
        delay(4);
    } else {
        int x, y;
        if (board::touch(x, y)) {
            swallow = true;
            ui->wake();
        }
        delay(40);
    }
}

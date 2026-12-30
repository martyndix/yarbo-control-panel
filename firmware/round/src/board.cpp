#include "board.h"

#include <Arduino.h>
#include <Wire.h>
#include <driver/i2s.h>
#include <esp_heap_caps.h>
#include <math.h>
#include <time.h>

#include "Arduino_GFX_Library.h"
#include "TouchDrvCSTXXX.hpp"
#include "SensorQMI8658.hpp"
#include "XPowersLib.h"
#include "codec/es8311.h"
#include "version.h"

namespace board {

namespace {

constexpr int PIN_SDA = 15, PIN_SCL = 14, PIN_TP_INT = 11, PIN_BOOT = 0;
constexpr int PIN_BCLK = 9, PIN_WS = 45, PIN_DOUT = 8, PIN_DIN = 10, PIN_PA = 46;
constexpr int RATE = 16000;

bool isC = false;
int pinLcdRst = 39, pinTpRst = 40, pinMclk = 42;

Arduino_DataBus *bus = nullptr;
Arduino_CO5300 *gfx = nullptr;
TouchDrvCST92xx tp;
SensorQMI8658 imu;
XPowersPMU pmu;
bool tpOk = false, imuOk = false, pmuOk = false, rtcOk = false;
es8311_handle_t codec = nullptr;
QueueHandle_t soundQueue = nullptr;
int rotation = 0;
int brightness = 70;
bool displayOn = true;
uint16_t *rotBuf = nullptr;
size_t rotCap = 0;

struct SoundReq { uint8_t kind; uint8_t volume; };

bool probe(uint8_t addr)
{
    Wire.beginTransmission(addr);
    return Wire.endTransmission() == 0;
}

bool readRegs(uint8_t addr, uint8_t reg, uint8_t *out, size_t n)
{
    Wire.beginTransmission(addr);
    Wire.write(reg);
    if (Wire.endTransmission(false) != 0) return false;
    if (Wire.requestFrom(addr, (uint8_t) n) != n) return false;
    for (size_t i = 0; i < n; i++) out[i] = Wire.read();
    return true;
}

bool writeRegs(uint8_t addr, uint8_t reg, const uint8_t *in, size_t n)
{
    Wire.beginTransmission(addr);
    Wire.write(reg);
    for (size_t i = 0; i < n; i++) Wire.write(in[i]);
    return Wire.endTransmission() == 0;
}

void tone(float hz, int ms, float amp)
{
    static int16_t buf[256 * 2];
    int total = RATE * ms / 1000;
    int done = 0;
    while (done < total) {
        int n = min(256, total - done);
        for (int i = 0; i < n; i++) {
            int t = done + i;
            float env = 1.0f;
            int fade = min(160, total / 4);
            if (t < fade) env = (float) t / fade;
            else if (total - t < fade) env = (float) (total - t) / fade;
            int16_t v = hz <= 0 ? 0 : (int16_t) (sinf(2.0f * PI * hz * t / RATE) * 12000.0f * amp * env);
            buf[i * 2] = v;
            buf[i * 2 + 1] = v;
        }
        size_t written = 0;
        i2s_write(I2S_NUM_0, buf, n * 4, &written, portMAX_DELAY);
        done += n;
    }
}

void audioTask(void *)
{
    SoundReq req;
    for (;;) {
        if (xQueueReceive(soundQueue, &req, portMAX_DELAY) != pdTRUE) continue;
        float amp = req.volume / 100.0f;
        digitalWrite(PIN_PA, HIGH);
        vTaskDelay(pdMS_TO_TICKS(10));
        switch (req.kind) {
        case SND_CLICK: tone(1800, 12, amp * 0.4f); break;
        case SND_MESSAGE: tone(880, 90, amp); tone(1320, 140, amp); break;
        case SND_ALERT:
            for (int i = 0; i < 3; i++) { tone(1100, 140, amp); tone(0, 80, 0); }
            break;
        case SND_UPDATE: tone(660, 100, amp); tone(990, 100, amp); tone(1320, 160, amp); break;
        }
        tone(0, 60, 0);
        if (uxQueueMessagesWaiting(soundQueue) == 0) digitalWrite(PIN_PA, LOW);
    }
}

void audioBegin()
{
    pinMode(PIN_PA, OUTPUT);
    digitalWrite(PIN_PA, LOW);
    if (!probe(ES8311_ADDRESS_0)) return;
    i2s_config_t cfg = {};
    cfg.mode = (i2s_mode_t) (I2S_MODE_MASTER | I2S_MODE_TX);
    cfg.sample_rate = RATE;
    cfg.bits_per_sample = I2S_BITS_PER_SAMPLE_16BIT;
    cfg.channel_format = I2S_CHANNEL_FMT_RIGHT_LEFT;
    cfg.communication_format = I2S_COMM_FORMAT_STAND_I2S;
    cfg.intr_alloc_flags = ESP_INTR_FLAG_LEVEL1;
    cfg.dma_buf_count = 6;
    cfg.dma_buf_len = 256;
    cfg.use_apll = false;
    cfg.tx_desc_auto_clear = true;
    cfg.fixed_mclk = RATE * 256;
    if (i2s_driver_install(I2S_NUM_0, &cfg, 0, nullptr) != ESP_OK) return;
    i2s_pin_config_t pins = {};
    pins.mck_io_num = pinMclk;
    pins.bck_io_num = PIN_BCLK;
    pins.ws_io_num = PIN_WS;
    pins.data_out_num = PIN_DOUT;
    pins.data_in_num = I2S_PIN_NO_CHANGE;
    i2s_set_pin(I2S_NUM_0, &pins);
    codec = es8311_create(0, ES8311_ADDRESS_0);
    es8311_clock_config_t clk = {};
    clk.mclk_from_mclk_pin = true;
    clk.mclk_frequency = RATE * 256;
    clk.sample_frequency = RATE;
    if (!codec || es8311_init(codec, &clk, ES8311_RESOLUTION_16, ES8311_RESOLUTION_16) != ESP_OK) {
        codec = nullptr;
        return;
    }
    es8311_sample_frequency_config(codec, clk.mclk_frequency, clk.sample_frequency);
    es8311_microphone_config(codec, false);
    es8311_voice_volume_set(codec, 85, nullptr);
    soundQueue = xQueueCreate(4, sizeof(SoundReq));
    xTaskCreatePinnedToCore(audioTask, "audio", 4096, nullptr, 2, nullptr, 0);
}

uint8_t bcd2(uint8_t v) { return (v >> 4) * 10 + (v & 0x0F); }
uint8_t toBcd(int v) { return (uint8_t) (((v / 10) << 4) | (v % 10)); }

bool edge(bool down, bool &was, uint32_t &at)
{
    uint32_t now = millis();
    bool fired = down && !was && now - at > 250;
    if (fired) at = now;
    was = down;
    return fired;
}

}  // namespace

bool begin()
{
    Wire.begin(PIN_SDA, PIN_SCL, 400000);
    delay(20);
    bool expander = probe(0x20);
    rtcOk = probe(0x51);
    isC = !expander && !rtcOk;
    if (isC) {
        pinLcdRst = 1;
        pinTpRst = 2;
        pinMclk = 16;
    }
    pinMode(PIN_BOOT, INPUT_PULLUP);

    pmuOk = pmu.begin(Wire, AXP2101_SLAVE_ADDRESS, PIN_SDA, PIN_SCL);
    if (pmuOk) {
        pmu.enableBattDetection();
        pmu.enableVbusVoltageMeasure();
        pmu.enableBattVoltageMeasure();
        pmu.enableSystemVoltageMeasure();
        pmu.setChargeTargetVoltage(XPOWERS_AXP2101_CHG_VOL_4V2);
        pmu.disableIRQ(XPOWERS_AXP2101_ALL_IRQ);
        pmu.clearIrqStatus();
        pmu.enableIRQ(XPOWERS_AXP2101_PKEY_SHORT_IRQ);
    }

    pinMode(pinTpRst, OUTPUT);
    digitalWrite(pinTpRst, LOW);
    delay(30);
    digitalWrite(pinTpRst, HIGH);
    delay(80);
    tp.setPins(pinTpRst, PIN_TP_INT);
    tpOk = tp.begin(Wire, 0x5A, PIN_SDA, PIN_SCL);
    if (tpOk) {
        tp.reset();
        tp.setMaxCoordinates(ROUND_SCREEN, ROUND_SCREEN);
        tp.setMirrorXY(true, true);
    }

    imuOk = imu.begin(Wire, QMI8658_L_SLAVE_ADDRESS, PIN_SDA, PIN_SCL);
    if (imuOk) {
        imu.configAccelerometer(SensorQMI8658::ACC_RANGE_4G, SensorQMI8658::ACC_ODR_125Hz, SensorQMI8658::LPF_MODE_0);
        imu.enableAccelerometer();
    }

    bus = new Arduino_ESP32QSPI(12, 38, 4, 5, 6, 7);
    gfx = new Arduino_CO5300(bus, pinLcdRst, 0, ROUND_SCREEN, ROUND_SCREEN, 6, 0, 0, 0);
    bool ok = gfx->begin();
    gfx->fillScreen(RGB565_BLACK);
    setBrightness(brightness);
    audioBegin();
    return ok;
}

const char *name() { return isC ? "AMOLED 1.75C" : "AMOLED 1.75"; }

void flush(int x1, int y1, int x2, int y2, uint16_t *px)
{
    int w = x2 - x1 + 1, h = y2 - y1 + 1;
    if (rotation == 0) {
        gfx->draw16bitRGBBitmap(x1, y1, px, w, h);
        return;
    }
    size_t n = (size_t) w * h;
    if (n > rotCap) {
        heap_caps_free(rotBuf);
        rotBuf = (uint16_t *) heap_caps_malloc(n * 2, MALLOC_CAP_SPIRAM);
        rotCap = rotBuf ? n : 0;
        if (!rotBuf) return;
    }
    const int S = ROUND_SCREEN;
    if (rotation == 180) {
        for (size_t i = 0; i < n; i++) rotBuf[n - 1 - i] = px[i];
        gfx->draw16bitRGBBitmap(S - 1 - x2, S - 1 - y2, rotBuf, w, h);
    } else if (rotation == 90) {
        for (int y = 0; y < h; y++)
            for (int x = 0; x < w; x++) rotBuf[x * h + (h - 1 - y)] = px[y * w + x];
        gfx->draw16bitRGBBitmap(S - 1 - y2, x1, rotBuf, h, w);
    } else {
        for (int y = 0; y < h; y++)
            for (int x = 0; x < w; x++) rotBuf[(w - 1 - x) * h + y] = px[y * w + x];
        gfx->draw16bitRGBBitmap(y1, S - 1 - x2, rotBuf, h, w);
    }
}

bool touch(int &x, int &y)
{
    if (!tpOk) return false;
    int16_t tx[5], ty[5];
    if (!tp.getPoint(tx, ty, 1)) return false;
    const int S = ROUND_SCREEN - 1;
    int px = constrain(tx[0], 0, S), py = constrain(ty[0], 0, S);
    switch (rotation) {
    case 90: x = py; y = S - px; break;
    case 180: x = S - px; y = S - py; break;
    case 270: x = S - py; y = px; break;
    default: x = px; y = py; break;
    }
    return true;
}

void setBrightness(int pct)
{
    brightness = constrain(pct, 0, 100);
    if (gfx && displayOn) gfx->setBrightness((uint8_t) (brightness * 255 / 100));
}

void setDisplayOn(bool on)
{
    if (!gfx || on == displayOn) return;
    displayOn = on;
    if (on) {
        gfx->displayOn();
        setBrightness(brightness);
    } else {
        gfx->setBrightness(0);
        gfx->displayOff();
    }
}

void setRotation(int degrees) { rotation = degrees; }

int battery()
{
    if (!pmuOk || !pmu.isBatteryConnect()) return -1;
    return constrain(pmu.getBatteryPercent(), 0, 100);
}

bool charging() { return pmuOk && (pmu.isCharging() || pmu.isVbusIn()); }

bool powerPressed()
{
    static uint32_t last = 0;
    if (!pmuOk || millis() - last < 80) return false;
    last = millis();
    pmu.getIrqStatus();
    bool pressed = pmu.isPekeyShortPressIrq();
    if (pressed) pmu.clearIrqStatus();
    return pressed;
}

bool backPressed()
{
    static bool was = false;
    static uint32_t at = 0;
    return edge(digitalRead(PIN_BOOT) == LOW, was, at);
}

bool lifted()
{
    static float lx = 0, ly = 0, lz = 0;
    static bool primed = false;
    static uint32_t last = 0;
    if (!imuOk || millis() - last < 150) return false;
    last = millis();
    float x, y, z;
    if (!imu.getAccelerometer(x, y, z)) return false;
    float d = fabsf(x - lx) + fabsf(y - ly) + fabsf(z - lz);
    lx = x; ly = y; lz = z;
    if (!primed) {
        primed = true;
        return false;
    }
    return d > 0.35f;
}

void powerOff()
{
    setDisplayOn(false);
    digitalWrite(PIN_PA, LOW);
    if (pmuOk) pmu.shutdown();
    delay(1000);
    esp_deep_sleep_start();
}

void sound(Sound s, int volume)
{
    if (!soundQueue || volume <= 0) return;
    SoundReq req{(uint8_t) s, (uint8_t) constrain(volume, 0, 100)};
    xQueueSend(soundQueue, &req, 0);
}

long rtcRead()
{
    uint8_t r[7];
    if (!rtcOk || !readRegs(0x51, 0x04, r, 7) || (r[0] & 0x80)) return 0;
    struct tm t = {};
    t.tm_sec = bcd2(r[0] & 0x7F);
    t.tm_min = bcd2(r[1] & 0x7F);
    t.tm_hour = bcd2(r[2] & 0x3F);
    t.tm_mday = bcd2(r[3] & 0x3F);
    t.tm_mon = bcd2(r[5] & 0x1F) - 1;
    t.tm_year = bcd2(r[6]) + 100;
    long e = (long) mktime(&t);
    return e > 1700000000 ? e : 0;
}

void rtcWrite(long epoch)
{
    if (!rtcOk || epoch < 1700000000) return;
    time_t e = epoch;
    struct tm t;
    gmtime_r(&e, &t);
    uint8_t r[7] = {toBcd(t.tm_sec), toBcd(t.tm_min), toBcd(t.tm_hour), toBcd(t.tm_mday),
                    (uint8_t) t.tm_wday, toBcd(t.tm_mon + 1), toBcd(t.tm_year - 100)};
    writeRegs(0x51, 0x04, r, 7);
}

}  // namespace board

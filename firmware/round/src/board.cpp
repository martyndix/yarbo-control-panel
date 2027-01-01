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
#include "codec/es7210.h"
#include "version.h"

namespace board {

namespace {

constexpr int PIN_SDA = 15, PIN_SCL = 14, PIN_TP_INT = 11, PIN_BOOT = 0;
constexpr int PIN_BCLK = 9, PIN_WS = 45, PIN_DOUT = 8, PIN_DIN = 10, PIN_PA = 46;
constexpr int RATE = ROUND_AUDIO_RATE;

bool isC = false;
int pinLcdRst = 39, pinTpRst = 40, pinMclk = 42;

Arduino_DataBus *bus = nullptr;
Arduino_CO5300 *gfx = nullptr;
TouchDrvCST92xx tp;
SensorQMI8658 imu;
XPowersPMU pmu;
bool tpOk = false, imuOk = false, pmuOk = false, rtcOk = false;
es8311_handle_t codec = nullptr;
bool micAdc = false;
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

/* Streamed radio audio. The network task fills the ring and the audio task drains it. */
SemaphoreHandle_t streamLock = nullptr;
int16_t *streamRing = nullptr;
constexpr size_t STREAM_CAP = RATE * 8;
size_t streamHead = 0, streamCount = 0;
bool streamOpen = false, streamEnded = false, streamRunning = false;
size_t streamPrebuffer = RATE;
int streamVolume = 60;
float streamGain = 0;

/* Mix one block of streamed audio into a stereo buffer. */
bool mixStream(int16_t *buf, int n)
{
    if (!streamLock) return false;
    xSemaphoreTake(streamLock, portMAX_DELAY);
    if (!streamOpen) {
        xSemaphoreGive(streamLock);
        return false;
    }
    if (!streamRunning && (streamCount >= streamPrebuffer || (streamEnded && streamCount > 0))) {
        streamRunning = true;
        streamGain = 0;
    }
    if (streamRunning) {
        float target = streamVolume / 100.0f;
        int take = (int) min((size_t) n, streamCount);
        for (int i = 0; i < take; i++) {
            streamGain += (target - streamGain) * 0.002f;
            int v = (int) (streamRing[streamHead] * streamGain) + buf[i * 2];
            v = constrain(v, -32768, 32767);
            buf[i * 2] = buf[i * 2 + 1] = (int16_t) v;
            streamHead = (streamHead + 1) % STREAM_CAP;
        }
        streamCount -= take;
        if (streamCount == 0) streamRunning = false;
    }
    xSemaphoreGive(streamLock);
    return true;
}

bool streaming()
{
    if (!streamLock) return false;
    xSemaphoreTake(streamLock, portMAX_DELAY);
    bool on = streamOpen;
    xSemaphoreGive(streamLock);
    return on;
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
            int fade = min(220, total / 4);
            if (t < fade) env = (float) t / fade;
            else if (total - t < fade) env = (float) (total - t) / fade;
            int16_t v = hz <= 0 ? 0 : (int16_t) (sinf(2.0f * PI * hz * t / RATE) * 12000.0f * amp * env);
            buf[i * 2] = v;
            buf[i * 2 + 1] = v;
        }
        mixStream(buf, n);
        size_t written = 0;
        i2s_write(I2S_NUM_0, buf, n * 4, &written, portMAX_DELAY);
        done += n;
    }
}

/* Microphone capture. The audio task clocks I2S and stores mono PCM while the UI holds the button. */
constexpr size_t MIC_CAP = (size_t) RATE * 20;
int16_t *micBuf = nullptr;
volatile size_t micCount = 0;
volatile int micPeak = 0;
volatile bool micWant = false;
volatile bool micBusy = false;

void captureMic()
{
    static int16_t stereo[256 * 2];
    micBusy = true;
    micCount = 0;
    micPeak = 0;
    digitalWrite(PIN_PA, LOW);
    streamStop();
    /* Drop the first blocks so the ADC settles and stale DMA data is gone. */
    for (int i = 0; i < 4; i++) {
        memset(stereo, 0, sizeof stereo);
        size_t written = 0, got = 0;
        i2s_write(I2S_NUM_0, stereo, sizeof stereo, &written, portMAX_DELAY);
        i2s_read(I2S_NUM_0, stereo, sizeof stereo, &got, pdMS_TO_TICKS(40));
    }
    while (micWant && micCount < MIC_CAP) {
        memset(stereo, 0, sizeof stereo);
        size_t written = 0, got = 0;
        i2s_write(I2S_NUM_0, stereo, sizeof stereo, &written, portMAX_DELAY);
        if (i2s_read(I2S_NUM_0, stereo, sizeof stereo, &got, pdMS_TO_TICKS(40)) != ESP_OK) continue;
        int frames = (int) (got / 4);
        int peak = 0;
        size_t at = micCount;
        for (int i = 0; i < frames && at < MIC_CAP; i++) {
            int16_t left = stereo[i * 2];
            int16_t right = stereo[i * 2 + 1];
            int16_t sample = abs(left) >= abs(right) ? left : right;
            micBuf[at++] = sample;
            int mag = sample < 0 ? -sample : sample;
            if (mag > peak) peak = mag;
        }
        micCount = at;
        micPeak = peak;
    }
    micWant = false;
    micBusy = false;
}

void audioTask(void *)
{
    static int16_t buf[512 * 2];
    SoundReq req;
    bool amp = false;
    for (;;) {
        if (micWant) {
            if (amp) {
                digitalWrite(PIN_PA, LOW);
                amp = false;
            }
            captureMic();
            continue;
        }
        bool live = streaming();
        if (xQueueReceive(soundQueue, &req, live ? 0 : pdMS_TO_TICKS(20)) == pdTRUE) {
            float level = req.volume / 100.0f;
            if (!amp) {
                digitalWrite(PIN_PA, HIGH);
                amp = true;
                vTaskDelay(pdMS_TO_TICKS(10));
            }
            switch (req.kind) {
            case SND_CLICK: tone(1800, 12, level * 0.4f); break;
            case SND_MESSAGE: tone(880, 90, level); tone(1320, 140, level); break;
            case SND_ALERT:
                for (int i = 0; i < 3; i++) { tone(1100, 140, level); tone(0, 80, 0); }
                break;
            case SND_UPDATE: tone(660, 100, level); tone(990, 100, level); tone(1320, 160, level); break;
            }
            tone(0, 60, 0);
            continue;
        }
        if (live) {
            if (!amp) {
                digitalWrite(PIN_PA, HIGH);
                amp = true;
                vTaskDelay(pdMS_TO_TICKS(10));
            }
            memset(buf, 0, sizeof buf);
            mixStream(buf, 512);
            size_t written = 0;
            i2s_write(I2S_NUM_0, buf, sizeof buf, &written, portMAX_DELAY);
        } else if (amp) {
            digitalWrite(PIN_PA, LOW);
            amp = false;
        }
    }
}

/* Dual mics are on the ES7210. GPIO10 carries that chip, not the ES8311 ADC. */
bool micBegin()
{
    if (!probe(ES7210_ADDR)) return false;
    audio_hal_codec_config_t cfg = {};
    cfg.adc_input = AUDIO_HAL_ADC_INPUT_ALL;
    cfg.codec_mode = AUDIO_HAL_CODEC_MODE_ENCODE;
    cfg.i2s_iface.mode = AUDIO_HAL_MODE_SLAVE;
    cfg.i2s_iface.fmt = AUDIO_HAL_I2S_NORMAL;
    cfg.i2s_iface.samples = AUDIO_HAL_22K_SAMPLES;
    cfg.i2s_iface.bits = AUDIO_HAL_BIT_LENGTH_16BITS;
    if (es7210_adc_init(&Wire, &cfg) != ESP_OK) return false;
    if (es7210_adc_config_i2s(cfg.codec_mode, &cfg.i2s_iface) != ESP_OK) return false;
    es7210_input_mics_t mics = (es7210_input_mics_t) (ES7210_INPUT_MIC1 | ES7210_INPUT_MIC2);
    if (es7210_mic_select(mics) != ESP_OK) return false;
    if (es7210_adc_set_gain(mics, GAIN_30DB) != ESP_OK) return false;
    if (es7210_adc_ctrl_state(cfg.codec_mode, AUDIO_HAL_CTRL_START) != ESP_OK) return false;
    return true;
}

void audioBegin()
{
    pinMode(PIN_PA, OUTPUT);
    digitalWrite(PIN_PA, LOW);
    if (!probe(ES8311_ADDRESS_0)) return;
    i2s_config_t cfg = {};
    cfg.mode = (i2s_mode_t) (I2S_MODE_MASTER | I2S_MODE_TX | I2S_MODE_RX);
    cfg.sample_rate = RATE;
    cfg.bits_per_sample = I2S_BITS_PER_SAMPLE_16BIT;
    cfg.channel_format = I2S_CHANNEL_FMT_RIGHT_LEFT;
    cfg.communication_format = I2S_COMM_FORMAT_STAND_I2S;
    cfg.intr_alloc_flags = ESP_INTR_FLAG_LEVEL1;
    cfg.dma_buf_count = 8;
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
    pins.data_in_num = PIN_DIN;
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
    es8311_voice_volume_set(codec, 85, nullptr);
    micAdc = micBegin();
    streamRing = (int16_t *) heap_caps_malloc(STREAM_CAP * 2, MALLOC_CAP_SPIRAM);
    if (streamRing) streamLock = xSemaphoreCreateMutex();
    if (micAdc) micBuf = (int16_t *) heap_caps_malloc(MIC_CAP * 2, MALLOC_CAP_SPIRAM);
    soundQueue = xQueueCreate(4, sizeof(SoundReq));
    xTaskCreatePinnedToCore(audioTask, "audio", 6144, nullptr, 3, nullptr, 0);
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

static bool motionDelta(float &d)
{
    static float lx = 0, ly = 0, lz = 0;
    static bool primed = false;
    static uint32_t last = 0;
    static float lastD = 0;
    uint32_t now = millis();
    if (!imuOk) return false;
    if (now - last < 40) {
        d = lastD;
        return primed;
    }
    last = now;
    float x, y, z;
    if (!imu.getAccelerometer(x, y, z)) return false;
    d = fabsf(x - lx) + fabsf(y - ly) + fabsf(z - lz);
    lx = x; ly = y; lz = z;
    lastD = d;
    if (!primed) {
        primed = true;
        return false;
    }
    return true;
}

bool lifted()
{
    static uint32_t last = 0;
    if (millis() - last < 150) return false;
    last = millis();
    float d = 0;
    if (!motionDelta(d)) return false;
    return d > 0.35f;
}

bool shaken()
{
    static uint32_t cool = 0;
    float d = 0;
    if (!motionDelta(d) || d < 1.4f) return false;
    if (millis() - cool < 1200) return false;
    cool = millis();
    return true;
}

bool doubleTapped()
{
    static uint32_t first = 0;
    static uint32_t cool = 0;
    float d = 0;
    if (!motionDelta(d)) return false;
    uint32_t now = millis();
    if (now - cool < 800) return false;
    if (d < 0.55f || d > 1.35f) return false;
    if (first && now - first > 80 && now - first < 450) {
        first = 0;
        cool = now;
        return true;
    }
    first = now;
    return false;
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

bool streamAvailable() { return streamLock != nullptr; }

void streamBegin(bool clip, int volume)
{
    if (!streamLock) return;
    xSemaphoreTake(streamLock, portMAX_DELAY);
    streamHead = streamCount = 0;
    streamOpen = true;
    streamEnded = streamRunning = false;
    streamPrebuffer = clip ? RATE / 2 : RATE;
    streamVolume = constrain(volume, 0, 100);
    xSemaphoreGive(streamLock);
}

void streamWrite(const uint8_t *pcm, size_t bytes)
{
    if (!streamLock) return;
    xSemaphoreTake(streamLock, portMAX_DELAY);
    size_t n = min(bytes / 2, STREAM_CAP - streamCount);
    size_t at = (streamHead + streamCount) % STREAM_CAP;
    for (size_t i = 0; i < n; i++) {
        streamRing[at] = (int16_t) (pcm[i * 2] | (pcm[i * 2 + 1] << 8));
        at = (at + 1) % STREAM_CAP;
    }
    streamCount += n;
    xSemaphoreGive(streamLock);
}

size_t streamBuffered()
{
    if (!streamLock) return 0;
    xSemaphoreTake(streamLock, portMAX_DELAY);
    size_t n = streamCount;
    xSemaphoreGive(streamLock);
    return n;
}

void streamSetVolume(int volume)
{
    if (!streamLock) return;
    xSemaphoreTake(streamLock, portMAX_DELAY);
    streamVolume = constrain(volume, 0, 100);
    xSemaphoreGive(streamLock);
}

void streamEnd()
{
    if (!streamLock) return;
    xSemaphoreTake(streamLock, portMAX_DELAY);
    streamEnded = true;
    xSemaphoreGive(streamLock);
}

void streamStop()
{
    if (!streamLock) return;
    xSemaphoreTake(streamLock, portMAX_DELAY);
    streamOpen = streamRunning = streamEnded = false;
    streamHead = streamCount = 0;
    xSemaphoreGive(streamLock);
}

bool micAvailable() { return micBuf != nullptr && micAdc; }

bool micStart()
{
    if (!micAvailable() || micWant || micBusy) return false;
    streamStop();
    micCount = 0;
    micPeak = 0;
    micWant = true;
    return true;
}

void micStop()
{
    micWant = false;
    uint32_t start = millis();
    while (micBusy && millis() - start < 500) delay(5);
}

void micDiscard()
{
    micStop();
    micCount = 0;
    micPeak = 0;
}

bool micRecording() { return micWant || micBusy; }

int micLevel()
{
    int peak = micPeak;
    if (peak <= 0) return 0;
    int pct = peak * 100 / 12000;
    return pct > 100 ? 100 : pct;
}

uint32_t micMs() { return (uint32_t) (micCount * 1000 / RATE); }

size_t micSamples() { return micCount; }

const int16_t *micPcm() { return micBuf; }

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

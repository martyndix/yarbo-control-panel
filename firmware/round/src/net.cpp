#include "net.h"

#include <Arduino.h>
#include <ArduinoJson.h>
#include <Preferences.h>
#include <esp_heap_caps.h>
#include <SPIFFS.h>
#include <deque>

#include "board.h"
#include "paper_net.h"
#include "version.h"

String panelUrl, remoteUrl, token, wifiSsid, guestSsid;
bool usingRemote = false;

namespace net {

namespace {

String wifiPass, guestPass, devName = "Round", logoHash;
Preferences prefs;
bool fsOk = false;

enum class JobKind { Post, Announce, Still, Plans, Scan, Join, Clear, Config };
struct Job {
    JobKind kind;
    uint32_t id = 0;
    std::string a, b;
    bool flag = false;
};

SemaphoreHandle_t lock;
std::deque<Job> jobs;
std::deque<Event> events;
volatile bool awake = true;
volatile int batt = -1;
volatile bool chg = false;
volatile bool isConfigured = false;
std::string bootStatus, bootLogo, bootName;

int tryStage = 0, lastOk = 0;
bool homeAbsent = false, everUp = false, panelUp = false, otaTried = false;
uint32_t tryAt = 0, lostAt = 0, homeLook = 0, lastPoll = 0, lastCache = 0;
volatile bool pollNow = true;
String linkStatus;
std::string lastLinkKey;

void emit(Event &&e)
{
    xSemaphoreTake(lock, portMAX_DELAY);
    events.push_back(std::move(e));
    xSemaphoreGive(lock);
}

void queue(Job &&j)
{
    xSemaphoreTake(lock, portMAX_DELAY);
    jobs.push_back(std::move(j));
    xSemaphoreGive(lock);
}

bool takeJob(Job &j)
{
    xSemaphoreTake(lock, portMAX_DELAY);
    bool have = !jobs.empty();
    if (have) {
        j = std::move(jobs.front());
        jobs.pop_front();
    }
    xSemaphoreGive(lock);
    return have;
}

std::string s(const String &v) { return std::string(v.c_str(), v.length()); }

void saveConfig()
{
    prefs.begin("round", false);
    prefs.putString("ssid", wifiSsid);
    prefs.putString("pass", wifiPass);
    prefs.putString("gssid", guestSsid);
    prefs.putString("gpass", guestPass);
    prefs.putString("url", panelUrl);
    prefs.putString("remurl", remoteUrl);
    prefs.putString("token", token);
    prefs.putString("name", devName);
    prefs.putString("logo", logoHash);
    prefs.end();
    isConfigured = wifiSsid.length() && token.length();
}

void loadConfig()
{
    prefs.begin("round", true);
    wifiSsid = prefs.getString("ssid", "");
    wifiPass = prefs.getString("pass", "");
    guestSsid = prefs.getString("gssid", "");
    guestPass = prefs.getString("gpass", "");
    panelUrl = prefs.getString("url", "");
    remoteUrl = prefs.getString("remurl", "");
    token = prefs.getString("token", "");
    devName = prefs.getString("name", "Round");
    logoHash = prefs.getString("logo", "");
    prefs.end();
    isConfigured = wifiSsid.length() && token.length();
}

std::string readFile(const char *path)
{
    std::string out;
    if (!fsOk || !SPIFFS.exists(path)) return out;
    File f = SPIFFS.open(path, FILE_READ);
    if (!f) return out;
    out.resize(f.size());
    if (!out.empty()) f.read((uint8_t *) &out[0], out.size());
    f.close();
    return out;
}

void writeFile(const char *path, const std::string &data)
{
    if (!fsOk) return;
    File f = SPIFFS.open("/tmp", FILE_WRITE);
    if (!f) return;
    size_t n = f.write((const uint8_t *) data.data(), data.size());
    f.close();
    if (n != data.size()) {
        SPIFFS.remove("/tmp");
        return;
    }
    SPIFFS.remove(path);
    SPIFFS.rename("/tmp", path);
}

/* Connection details copied for the radio task. */
struct RadioLink {
    String base, token;
    bool remote = false;
};
RadioLink radioLink;
volatile bool radioMuted = false;
volatile bool radioPaused = false;

void shareRadioLink(bool on)
{
    RadioLink next;
    if (on && WiFi.status() == WL_CONNECTED && token.length()) {
        bool lan = paperNetLanReachable();
        next.remote = !lan || usingRemote;
        next.base = next.remote ? remoteUrl : panelUrl;
        next.token = token;
    }
    xSemaphoreTake(lock, portMAX_DELAY);
    radioLink = next;
    xSemaphoreGive(lock);
}

void publishLink(bool force = false)
{
    static bool seenPanel = false;
    if (panelUp) seenPanel = true;
    shareRadioLink(seenPanel && !radioPaused);
    bool up = WiFi.status() == WL_CONNECTED;
    std::string ssid = up ? s(WiFi.SSID()) : "";
    std::string key = std::to_string(up) + std::to_string(usingRemote) + std::to_string(panelUp) +
                      std::to_string(isConfigured) + ssid + "|" + s(wifiSsid) + "|" + s(guestSsid) + "|" + s(linkStatus);
    if (!force && key == lastLinkKey) return;
    lastLinkKey = key;
    Event e;
    e.kind = EventKind::Link;
    e.wifiUp = up;
    e.remote = up && usingRemote;
    e.panelUp = up && panelUp;
    e.configured = isConfigured;
    e.ssid = ssid;
    e.homeSsid = s(wifiSsid);
    e.travelSsid = s(guestSsid);
    e.linkStatus = roundui::asciiFold(s(linkStatus));
    e.name = s(devName);
    emit(std::move(e));
}

void wifiBegin(const String &ssid, const String &pass)
{
    if (!ssid.length()) return;
    WiFi.persistent(false);
    WiFi.setAutoReconnect(true);
    WiFi.mode(WIFI_STA);
    wl_status_t st = WiFi.status();
    if (st == WL_CONNECTED || st == WL_CONNECT_FAILED || st == WL_CONNECTION_LOST) {
        WiFi.disconnect(false, false);
        delay(40);
    }
    WiFi.begin(ssid.c_str(), pass.c_str());
}

void startGuest()
{
    if (!guestSsid.length()) {
        tryStage = 0;
        return;
    }
    tryStage = 2;
    tryAt = millis();
    linkStatus = "Joining " + guestSsid;
    wifiBegin(guestSsid, guestPass);
}

void startHome()
{
    if (!wifiSsid.length()) {
        startGuest();
        return;
    }
    tryStage = 1;
    tryAt = millis();
    linkStatus = "Joining " + wifiSsid;
    wifiBegin(wifiSsid, wifiPass);
}

void retryLast()
{
    if ((lastOk == 2 || homeAbsent) && guestSsid.length()) startGuest();
    else startHome();
}

void wifiService()
{
    uint32_t now = millis();
    if (WiFi.status() == WL_CONNECTED) {
        if (tryStage != 0 || !everUp) {
            linkStatus = "Connected";
            pollNow = true;
        }
        tryStage = 0;
        lostAt = 0;
        everUp = true;
        String ssid = WiFi.SSID();
        if (ssid == wifiSsid) {
            lastOk = 1;
            homeAbsent = false;
        } else if (guestSsid.length() && ssid == guestSsid) {
            lastOk = 2;
            if (wifiSsid.length() && now - homeLook > 300000UL) {
                homeLook = now;
                int n = WiFi.scanNetworks(false, false);
                bool found = false;
                for (int i = 0; i < n; i++) found = found || WiFi.SSID(i) == wifiSsid;
                WiFi.scanDelete();
                if (found) startHome();
                else if (WiFi.status() != WL_CONNECTED) startGuest();
            }
        }
        return;
    }
    panelUp = false;
    if (!wifiSsid.length() && !guestSsid.length()) return;
    if (!lostAt) lostAt = now;
    if (tryStage == 0) {
        if (everUp && now - lostAt < 2000) return;
        retryLast();
        return;
    }
    wl_status_t st = WiFi.status();
    bool failed = st == WL_NO_SSID_AVAIL || st == WL_CONNECT_FAILED;
    if (now - tryAt < (failed ? 4000u : 12000u)) return;
    if (tryStage == 1) {
        if (st == WL_NO_SSID_AVAIL) homeAbsent = true;
        if (guestSsid.length()) {
            startGuest();
            return;
        }
    } else if (tryStage == 2 && wifiSsid.length()) {
        if (homeAbsent && now - homeLook < 300000UL) {
            startGuest();
            return;
        }
        homeLook = now;
        startHome();
        return;
    }
    retryLast();
    if (st == WL_NO_SSID_AVAIL) linkStatus = "Wi-Fi not found (2.4 GHz only)";
    else if (st == WL_CONNECT_FAILED) linkStatus = "Wi-Fi join failed";
}

bool ready()
{
    return WiFi.status() == WL_CONNECTED && (panelUrl.length() || remoteUrl.length()) && token.length();
}

String apiPath(const char *action)
{
    String url = String("/api/device.php?action=") + action + "&fw=" ROUND_FW_VERSION;
    if (batt >= 0) url += "&batt=" + String(constrain((int) batt, 0, 100));
    url += chg ? "&chg=1" : "&chg=0";
    return url;
}

std::string readBody(HTTPClient &http, size_t cap, uint32_t budget)
{
    std::string out;
    int len = http.getSize();
    if (len > (int) cap) return out;
    if (len > 0) out.reserve(len);
    WiFiClient *stream = http.getStreamPtr();
    uint8_t buf[1024];
    uint32_t start = millis();
    while ((len < 0 || out.size() < (size_t) len) && millis() - start < budget && out.size() < cap) {
        int avail = stream->available();
        if (avail <= 0) {
            if (!http.connected()) break;
            delay(5);
            continue;
        }
        int n = stream->readBytes(buf, min(avail, (int) sizeof buf));
        if (n <= 0) break;
        out.append((const char *) buf, n);
    }
    if (len > 0 && out.size() != (size_t) len) out.clear();
    return out;
}

void syncLogo(const String &hash)
{
    if (!hash.length()) {
        if (logoHash.length()) {
            logoHash = "";
            if (fsOk) SPIFFS.remove("/logo");
            saveConfig();
            Event e;
            e.kind = EventKind::Logo;
            emit(std::move(e));
        }
        return;
    }
    if (hash == logoHash && fsOk && SPIFFS.exists("/logo")) return;
    HTTPClient http;
    int code = paperNetGet(http, "/api/device.php?action=logo&format=rgb565", 20000);
    std::string data = code == 200 ? readBody(http, 128 * 1024, 20000) : std::string();
    http.end();
    if (data.size() < 8 || data.compare(0, 4, "RLG1") != 0) return;
    writeFile("/logo", data);
    logoHash = hash;
    saveConfig();
    Event e;
    e.kind = EventKind::Logo;
    e.ok = true;
    e.body = std::move(data);
    emit(std::move(e));
}

void runOta()
{
    radioPaused = true;
    shareRadioLink(false);
    Event e;
    e.kind = EventKind::OtaStart;
    emit(std::move(e));
    WiFi.setSleep(false);
    delay(1500);
    if (!paperNetOta("/api/device.php?action=firmware&token=" + token)) {
        radioPaused = false;
        Event f;
        f.kind = EventKind::OtaFailed;
        emit(std::move(f));
    }
}

void pollStatus()
{
    lastPoll = millis();
    pollNow = false;
    if (!ready()) return;
    HTTPClient http;
    int code = paperNetGet(http, apiPath("compact"), 20000);
    String body = code > 0 ? http.getString() : String();
    http.end();
    if (code != 200) {
        panelUp = false;
        linkStatus = code > 0 ? "Panel HTTP " + String(code) : String("Panel unreachable");
        return;
    }
    JsonDocument filter;
    for (const char *k : {"ok", "ota_pending", "firmware_latest", "remote_url", "logo_hash", "device_name", "device_id"}) {
        filter[k] = true;
    }
    JsonDocument doc;
    if (deserializeJson(doc, body, DeserializationOption::Filter(filter)) || !doc["ok"]) {
        panelUp = false;
        linkStatus = "Bad status from panel";
        return;
    }
    panelUp = true;
    linkStatus = usingRemote ? "Remote" : "Home network";
    if (doc["ota_pending"] | false) {
        String latest = doc["firmware_latest"] | "";
        if (latest.length() && latest != ROUND_FW_VERSION && !otaTried) {
            otaTried = true;
            runOta();
        }
        if (doc["device_id"].isNull()) return;
    }
    bool changed = false;
    String ru = doc["remote_url"] | "";
    paperNetNormalize(ru);
    if (ru.length() && ru != remoteUrl && !(remoteUrl.indexOf(".ts.net") >= 0 && ru.indexOf(".ts.net") < 0)) {
        remoteUrl = ru;
        changed = true;
    }
    String name = doc["device_name"] | "";
    if (name.length() && name != devName) {
        devName = name;
        changed = true;
    }
    if (changed) saveConfig();
    std::string data = s(body);
    if (!lastCache || millis() - lastCache > 300000UL) {
        lastCache = millis();
        writeFile("/status", data);
    }
    Event e;
    e.kind = EventKind::Status;
    e.ok = true;
    e.body = std::move(data);
    emit(std::move(e));
    if (!doc["logo_hash"].isNull()) syncLogo(String(doc["logo_hash"] | ""));
}

void put32(uint8_t *p, uint32_t v)
{
    p[0] = (uint8_t) v;
    p[1] = (uint8_t) (v >> 8);
    p[2] = (uint8_t) (v >> 16);
    p[3] = (uint8_t) (v >> 24);
}

void put16(uint8_t *p, uint16_t v)
{
    p[0] = (uint8_t) v;
    p[1] = (uint8_t) (v >> 8);
}

void doAnnounce(const Job &j)
{
    Event e;
    e.kind = EventKind::Command;
    e.id = j.id;
    board::micStop();
    size_t samples = board::micSamples();
    const int16_t *pcm = board::micPcm();
    if (!pcm || samples < (size_t) ROUND_AUDIO_RATE * 2 / 5) {
        board::micDiscard();
        e.error = "Hold longer to talk";
        emit(std::move(e));
        return;
    }
    if (!ready()) {
        board::micDiscard();
        e.error = "No connection";
        emit(std::move(e));
        return;
    }
    size_t bytes = samples * 2;
    size_t total = 44 + bytes;
    uint8_t *wav = (uint8_t *) heap_caps_malloc(total, MALLOC_CAP_SPIRAM);
    if (!wav) {
        board::micDiscard();
        e.error = "Not enough memory";
        emit(std::move(e));
        return;
    }
    memcpy(wav, "RIFF", 4);
    put32(wav + 4, (uint32_t) (36 + bytes));
    memcpy(wav + 8, "WAVEfmt ", 8);
    put32(wav + 16, 16);
    put16(wav + 20, 1);
    put16(wav + 22, 1);
    put32(wav + 24, ROUND_AUDIO_RATE);
    put32(wav + 28, ROUND_AUDIO_RATE * 2);
    put16(wav + 32, 2);
    put16(wav + 34, 16);
    memcpy(wav + 36, "data", 4);
    put32(wav + 40, (uint32_t) bytes);
    memcpy(wav + 44, pcm, bytes);
    board::micDiscard();

    HTTPClient http;
    String path = apiPath("announce");
    if (!j.a.empty()) path += "&speaker=" + String(j.a.c_str());
    int code = paperNetPostBytes(http, path, wav, total, "audio/wav", 45000);
    String body = code > 0 ? http.getString() : String();
    http.end();
    heap_caps_free(wav);
    JsonDocument res;
    deserializeJson(res, body);
    e.ok = code == 200 && (res["ok"] | false);
    if (!e.ok) {
        const char *err = res["error"] | "";
        e.error = err[0] ? roundui::asciiFold(err) : code > 0 ? "Panel HTTP " + std::to_string(code) : "Panel unreachable";
    }
    emit(std::move(e));
    pollNow = true;
}

void doStill(const Job &j)
{
    Event e;
    e.kind = EventKind::Still;
    if (!ready() || j.a.empty()) {
        emit(std::move(e));
        return;
    }
    HTTPClient http;
    String path = apiPath("round_still") + "&camera=" + String(j.a.c_str());
    int code = paperNetGet(http, path, 20000);
    std::string data = code == 200 ? readBody(http, 80 * 1024, 20000) : std::string();
    http.end();
    e.ok = data.size() >= 8 && data.compare(0, 4, "RLG1") == 0;
    e.body = std::move(data);
    emit(std::move(e));
}

void doPost(const Job &j)
{
    Event e;
    e.kind = EventKind::Command;
    e.id = j.id;
    if (!ready()) {
        e.error = "No connection";
        emit(std::move(e));
        return;
    }
    JsonDocument doc;
    deserializeJson(doc, j.a);
    doc["token"] = token;
    String payload;
    serializeJson(doc, payload);
    HTTPClient http;
    int code = paperNetPost(http, "/api/device.php", payload, 20000);
    String body = code > 0 ? http.getString() : String();
    http.end();
    JsonDocument res;
    deserializeJson(res, body);
    e.ok = code == 200 && (res["ok"] | false);
    if (!e.ok) {
        const char *err = res["error"] | "";
        e.error = err[0] ? roundui::asciiFold(err) : code > 0 ? "Panel HTTP " + std::to_string(code) : "Panel unreachable";
    }
    emit(std::move(e));
    pollNow = true;
}

void doPlans(bool refresh)
{
    Event e;
    e.kind = EventKind::Plans;
    if (ready()) {
        HTTPClient http;
        String url = apiPath("plans");
        if (refresh) url += "&refresh=1";
        int code = paperNetGet(http, url, 20000);
        if (code == 200) {
            e.body = s(http.getString());
            e.ok = true;
        }
        http.end();
    }
    emit(std::move(e));
}

void doScan()
{
    bool restore = WiFi.status() == WL_CONNECTED;
    String prev = restore ? String(WiFi.SSID()) : String();
    tryStage = 0;
    WiFi.mode(WIFI_STA);
    WiFi.scanDelete();
    WiFi.disconnect(false, false);
    uint32_t t0 = millis();
    while (WiFi.status() == WL_CONNECTED && millis() - t0 < 2000) delay(20);
    delay(300);
    Event e;
    e.kind = EventKind::Scan;
    for (int attempt = 0; attempt < 2 && e.scan.empty(); attempt++) {
        int n = WiFi.scanNetworks(false, false, false, 400);
        for (int i = 0; i < n && e.scan.size() < 16; i++) {
            String ssid = WiFi.SSID(i);
            if (!ssid.length() || ssid == wifiSsid) continue;
            std::string id = s(ssid);
            bool dup = false;
            for (const auto &h : e.scan) dup = dup || h.ssid == id;
            if (dup) continue;
            e.scan.push_back({id, WiFi.encryptionType(i) == WIFI_AUTH_OPEN, (int) WiFi.RSSI(i)});
        }
        WiFi.scanDelete();
        if (e.scan.empty()) delay(400);
    }
    if (restore && prev == wifiSsid) startHome();
    else if (restore && prev == guestSsid) startGuest();
    e.ok = true;
    emit(std::move(e));
}

void applyConfig(const std::string &json)
{
    JsonDocument doc;
    if (deserializeJson(doc, json)) {
        Serial.println("CFG_ERR");
        return;
    }
    if (!doc["ssid"].isNull()) {
        String next = doc["ssid"] | "";
        next.trim();
        if (next.length()) {
            wifiSsid = next;
            wifiPass = doc["password"] | wifiPass;
        }
    }
    panelUrl = doc["panel_url"] | panelUrl;
    if (!doc["remote_url"].isNull()) remoteUrl = doc["remote_url"] | remoteUrl;
    String nextToken = doc["token"] | token;
    if (nextToken != token && fsOk) SPIFFS.remove("/status");
    token = nextToken;
    devName = doc["name"] | devName;
    paperNetNormalize(panelUrl);
    paperNetNormalize(remoteUrl);
    saveConfig();
    Serial.println("CFG_OK");
    Serial.flush();
    homeAbsent = false;
    usingRemote = false;
    if (wifiSsid.length()) startHome();
    pollNow = true;
    publishLink(true);
}

uint32_t le32(const uint8_t *p) { return p[0] | (p[1] << 8) | (p[2] << 16) | ((uint32_t) p[3] << 24); }

void radioEvent(bool on, const std::string &name, bool announce, int volume)
{
    Event e;
    e.kind = EventKind::Radio;
    e.ok = on;
    e.name = roundui::asciiFold(name);
    e.announce = announce;
    e.volume = volume;
    emit(std::move(e));
}

void radioTask(void *)
{
    constexpr size_t CAP = ROUND_AUDIO_RATE * 4 + 256;
    uint8_t *buf = (uint8_t *) heap_caps_malloc(CAP, MALLOC_CAP_SPIRAM);
    if (!buf) vTaskDelete(nullptr);
    WiFiClient plain;
    WiFiClientSecure secure;
    secure.setCACert(PAPER_ISRG_ROOT_X1);
    HTTPClient http;
    http.setReuse(true);
    http.setTimeout(8000);
    http.setConnectTimeout(4000);
    http.setFollowRedirects(HTTPC_STRICT_FOLLOW_REDIRECTS);

    uint32_t session = 0, muted = 0;
    uint64_t pos = 0;
    bool clip = false, eof = false, announce = false;
    int volume = -1;
    std::string name;
    uint32_t lastGood = 0;
    int failures = 0;
    String lastBase;

    auto close = [&]() {
        http.end();
        plain.stop();
        secure.stop();
    };
    auto stop = [&]() {
        if (!session) return;
        board::streamStop();
        session = 0;
        pos = 0;
        eof = false;
        radioEvent(false, "", false, 0);
        if (!radioPaused) WiFi.setSleep(true);
    };

    for (;;) {
        xSemaphoreTake(lock, portMAX_DELAY);
        RadioLink link = radioLink;
        xSemaphoreGive(lock);
        if (radioMuted) {
            radioMuted = false;
            if (session) {
                muted = session;
                stop();
            }
        }
        if (!link.base.length() || WiFi.status() != WL_CONNECTED) {
            if (session && (radioPaused || millis() - lastGood > 10000)) stop();
            if (lastBase.length()) {
                close();
                lastBase = "";
            }
            vTaskDelay(pdMS_TO_TICKS(500));
            continue;
        }
        if (link.base != lastBase) {
            close();
            lastBase = link.base;
        }

        size_t buffered = board::streamBuffered();
        bool done = session && clip && eof && buffered == 0;
        bool peek = session && !done && (eof || buffered > ROUND_AUDIO_RATE * 4);
        char query[128];
        snprintf(query, sizeof query, "/api/device.php?action=audio&session=%lu&pos=%llu%s", (unsigned long) session,
                 (unsigned long long) pos, done ? "&done=1" : peek ? "&peek=1" : "");
        bool tls = paperNetIsHttps(link.base);
        WiFiClient &client = tls ? (WiFiClient &) secure : plain;
        int code = -1;
        int len = 0;
        if (http.begin(client, link.base + query)) {
            http.addHeader("X-PaperMono-Token", link.token);
            code = http.GET();
            len = code == 200 ? http.getSize() : 0;
            if (len >= 26 && (size_t) len <= CAP) {
                WiFiClient *in = http.getStreamPtr();
                int got = 0;
                uint32_t start = millis();
                while (got < len && millis() - start < 8000) {
                    int avail = in->available();
                    if (avail <= 0) {
                        if (!in->connected()) break;
                        vTaskDelay(2);
                        continue;
                    }
                    int n = in->read(buf + got, min(avail, len - got));
                    if (n <= 0) break;
                    got += n;
                }
                if (got != len) len = 0;
            } else {
                len = 0;
            }
        }
        if (len < 26 || memcmp(buf, "RAU1", 4) != 0) {
            close();
            failures++;
            if (session && millis() - lastGood > 10000) stop();
            vTaskDelay(pdMS_TO_TICKS(failures > 3 ? 10000 : 1000));
            continue;
        }
        http.end();
        failures = 0;
        lastGood = millis();

        uint8_t flags = buf[4];
        int vol = buf[5];
        uint32_t id = le32(buf + 8);
        uint64_t at = (uint64_t) le32(buf + 12) | ((uint64_t) le32(buf + 16) << 32);
        uint32_t size = le32(buf + 20);
        uint16_t nameLen = buf[24] | (buf[25] << 8);
        if (26u + nameLen + size > (uint32_t) len) {
            vTaskDelay(pdMS_TO_TICKS(1000));
            continue;
        }
        if (!(flags & 1) || !id || id == muted) {
            stop();
            if (tls) close();
            vTaskDelay(pdMS_TO_TICKS(link.remote ? 4000 : 1500));
            continue;
        }
        std::string title((const char *) buf + 26, nameLen);
        bool changed = false;
        if (id != session) {
            session = id;
            clip = flags & 2;
            announce = flags & 8;
            eof = false;
            board::streamBegin(clip, vol);
            WiFi.setSleep(false);
            changed = true;
        }
        if (vol != volume || title != name || changed) {
            volume = vol;
            name = title;
            board::streamSetVolume(vol);
            radioEvent(true, name, announce, vol);
        }
        if (!peek || changed) {
            board::streamWrite(buf + 26 + nameLen, size);
            pos = at + size;
            if (flags & 4) {
                eof = true;
                board::streamEnd();
            }
        }
        uint32_t wait = peek ? 800 : size >= ROUND_AUDIO_RATE * 4 ? 10 : 400;
        vTaskDelay(pdMS_TO_TICKS(wait));
    }
}

void task(void *)
{
    WiFi.persistent(false);
    WiFi.mode(WIFI_STA);
    if (wifiSsid.length()) startHome();
    publishLink(true);
    for (;;) {
        Job j;
        while (takeJob(j)) {
            switch (j.kind) {
            case JobKind::Post: doPost(j); break;
            case JobKind::Announce: doAnnounce(j); break;
            case JobKind::Still: doStill(j); break;
            case JobKind::Plans: doPlans(j.flag); break;
            case JobKind::Scan: doScan(); break;
            case JobKind::Config: applyConfig(j.a); break;
            case JobKind::Join:
                guestSsid = j.a.c_str();
                guestPass = j.b.c_str();
                saveConfig();
                if (WiFi.status() != WL_CONNECTED || WiFi.SSID() != wifiSsid) {
                    homeAbsent = true;
                    homeLook = millis();
                    lastOk = 2;
                    startGuest();
                }
                break;
            case JobKind::Clear: {
                bool onGuest = guestSsid.length() && WiFi.SSID() == guestSsid;
                guestSsid = "";
                guestPass = "";
                homeAbsent = false;
                saveConfig();
                if (onGuest) startHome();
                break;
            }
            }
            publishLink();
        }
        wifiService();
        uint32_t every = awake ? ROUND_POLL_MS : ROUND_SLEEP_POLL_MS;
        if (ready() && (pollNow || millis() - lastPoll >= every)) pollStatus();
        publishLink();
        vTaskDelay(pdMS_TO_TICKS(50));
    }
}

}  // namespace

void begin()
{
    lock = xSemaphoreCreateMutex();
    loadConfig();
    fsOk = SPIFFS.begin(true);
    bootStatus = readFile("/status");
    bootLogo = logoHash.length() ? readFile("/logo") : std::string();
    bootName = s(devName);
    xTaskCreatePinnedToCore(task, "net", 16384, nullptr, 1, nullptr, 0);
    if (board::streamAvailable()) xTaskCreatePinnedToCore(radioTask, "radio", 12288, nullptr, 2, nullptr, 0);
}

void muteRadio() { radioMuted = true; }

void post(uint32_t id, const std::string &payload) { Job j{JobKind::Post}; j.id = id; j.a = payload; queue(std::move(j)); }
void announce(uint32_t id, const std::string &speaker) { Job j{JobKind::Announce}; j.id = id; j.a = speaker; queue(std::move(j)); }
void fetchStill(const std::string &camera) { Job j{JobKind::Still}; j.a = camera; queue(std::move(j)); }
void loadPlans(bool refresh) { Job j{JobKind::Plans}; j.flag = refresh; queue(std::move(j)); }
void scanWifi() { queue(Job{JobKind::Scan}); }
void joinTravel(const std::string &ssid, const std::string &pass) { Job j{JobKind::Join}; j.a = ssid; j.b = pass; queue(std::move(j)); }
void clearTravel() { queue(Job{JobKind::Clear}); }

void setAwake(bool on)
{
    if (on && !awake) pollNow = true;
    awake = on;
}

void setPower(int battery, bool charging)
{
    batt = battery;
    chg = charging;
}

bool next(Event &out)
{
    xSemaphoreTake(lock, portMAX_DELAY);
    bool have = !events.empty();
    if (have) {
        out = std::move(events.front());
        events.pop_front();
    }
    xSemaphoreGive(lock);
    return have;
}

void pollSerial()
{
    static std::string line;
    while (Serial.available()) {
        char c = (char) Serial.read();
        if (c == '\n') {
            if (line.compare(0, 4, "CFG:") == 0) {
                Job j{JobKind::Config};
                j.a = line.substr(4);
                queue(std::move(j));
            }
            line.clear();
        } else if (c != '\r' && line.size() < 3000) {
            line += c;
        }
    }
}

void announceReady()
{
    Serial.println("PAPER_READY");
    Serial.flush();
}

bool configured() { return isConfigured; }
std::string cachedStatus() { return bootStatus; }
std::string cachedLogo() { return bootLogo; }
std::string deviceName() { return bootName; }

}  // namespace net

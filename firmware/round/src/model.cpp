#include "model.h"

#include <ArduinoJson.h>
#include <algorithm>
#include <cstdio>
#include <cstring>

namespace roundui {

static const char *kMenuKeys[M_COUNT] = {"robots", "note", "powerwall", "radio", "device", "house", "heat", "access"};
static const char *kMenuLabels[M_COUNT] = {"Robots", "Note", "Power", "Mail", "Device", "House", "Heat", "Access"};
static const char *kAlertKeys[A_COUNT] = {"message", "yarbo", "lymow", "powerwall", "night_open"};
static const char *kAlertPages[A_COUNT] = {"mail", "yarbo", "lymow", "powerwall", "note"};

const char *menuKey(int id) { return id >= 0 && id < M_COUNT ? kMenuKeys[id] : ""; }
const char *alertKey(int id) { return id >= 0 && id < A_COUNT ? kAlertKeys[id] : ""; }

int menuFromKey(const std::string &key)
{
    if (key == "mail") return M_MAIL;
    if (key == "board") return M_NOTE;
    if (key == "yarbo" || key == "lymow") return M_ROBOTS;
    for (int i = 0; i < M_COUNT; i++) {
        if (key == kMenuKeys[i]) return i;
    }
    return -1;
}

Prefs::Prefs()
{
    static const int defOrder[M_COUNT] = {M_ROBOTS, M_NOTE, M_POWER, M_MAIL, M_DEVICE, M_HEAT, M_ACCESS, M_HOUSE};
    for (int i = 0; i < M_COUNT; i++) {
        labels[i] = kMenuLabels[i];
        visible[i] = true;
        order[i] = defOrder[i];
    }
    for (int i = 0; i < A_COUNT; i++) alerts[i].page = kAlertPages[i];
    alerts[A_MESSAGE].color = "cyan";
    alerts[A_MESSAGE].flash = true;
    quickReplies = {"On my way", "OK", "Yes", "No", "Call me"};
}

int Model::unread() const
{
    int n = 0;
    for (const auto &m : inbox) n += (!m.mine && m.unread) ? 1 : 0;
    return n;
}

bool Model::boardLocked() const
{
    return night || quiet || boardMode == "night" || boardMode == "quiet";
}

std::vector<int> Model::menu() const
{
    std::vector<int> out;
    for (int i = 0; i < M_COUNT; i++) {
        int id = prefs.order[i];
        if (prefs.visible[id]) out.push_back(id);
    }
    if (out.empty()) out.push_back(M_DEVICE);
    return out;
}

std::string asciiFold(const std::string &s)
{
    std::string out;
    out.reserve(s.size());
    for (size_t i = 0; i < s.size();) {
        unsigned char c = (unsigned char) s[i];
        if (c < 0x80) {
            out += (char) c;
            i++;
            continue;
        }
        uint32_t cp = 0;
        int n = c >= 0xF0 ? 4 : c >= 0xE0 ? 3 : c >= 0xC0 ? 2 : 1;
        if (n == 1 || i + n > s.size()) {
            i++;
            continue;
        }
        cp = c & (0xFF >> (n + 1));
        for (int k = 1; k < n; k++) cp = (cp << 6) | ((unsigned char) s[i + k] & 0x3F);
        i += n;
        if (cp == 0xB0) out += "\xC2\xB0";
        else if (cp == 0x2013 || cp == 0x2014 || cp == 0x2212) out += '-';
        else if (cp == 0x2018 || cp == 0x2019) out += '\'';
        else if (cp == 0x201C || cp == 0x201D) out += '"';
        else if (cp == 0x2026) out += "...";
        else if (cp == 0xB7 || cp == 0x2022) out += '-';
        else if (cp == 0xA0) out += ' ';
        else if (cp >= 0xC0 && cp <= 0xFF) {
            static const char *latin = "AAAAAAACEEEEIIIIDNOOOOOxOUUUUYTsaaaaaaaceeeeiiiidnooooo/ouuuuyty";
            out += latin[cp - 0xC0];
        } else if (cp < 0x1F000) {
            out += '?';
        }
    }
    return out;
}

static std::string str(JsonVariantConst v, const std::string &fallback = "")
{
    if (v.isNull()) return fallback;
    if (v.is<const char *>()) return asciiFold(v.as<const char *>());
    if (v.is<long>()) return std::to_string(v.as<long>());
    if (v.is<float>()) {
        char b[24];
        snprintf(b, sizeof b, "%.1f", v.as<float>());
        return b;
    }
    return fallback;
}

static std::string raw(JsonVariantConst v, const char *fallback = "")
{
    if (v.is<const char *>()) return v.as<const char *>();
    if (v.is<long>()) return std::to_string(v.as<long>());
    return fallback;
}

static bool flag(JsonVariantConst v, bool fallback)
{
    if (v.is<bool>()) return v.as<bool>();
    if (v.is<int>()) return v.as<int>() != 0;
    return fallback;
}

static int num(JsonVariantConst v, int fallback)
{
    if (v.is<int>() || v.is<float>()) return (int) (v.as<float>() + (v.as<float>() < 0 ? -0.5f : 0.5f));
    return fallback;
}

static int clampi(int v, int lo, int hi) { return v < lo ? lo : v > hi ? hi : v; }

static void applyPrefs(Prefs &p, JsonObjectConst d)
{
    p.lockAfter = clampi(num(d["lock_after_s"], p.lockAfter), 10, 600);
    p.screenOff = clampi(num(d["light_off_s"], p.screenOff), 5, 300);
    p.brightness = clampi(num(d["brightness"], p.brightness), 5, 100);
    p.lockScreen = raw(d["lock_screen"], p.lockScreen.c_str());
    p.unlockPage = raw(d["unlock_page"], p.unlockPage.c_str());
    p.liftToWake = flag(d["lift_to_wake"], p.liftToWake);
    p.accent = raw(d["accent"], p.accent.c_str());
    int rot = num(d["rotation"], p.rotation);
    p.rotation = (rot == 90 || rot == 180 || rot == 270) ? rot : 0;
    p.volume = clampi(num(d["volume"], p.volume), 0, 100);
    p.touchClicks = flag(d["touch_clicks"], p.touchClicks);
    p.quietNight = flag(d["quiet_night"], p.quietNight);
    p.featLightLevel = flag(d["feat_light_level"], p.featLightLevel);
    p.featTvInput = flag(d["feat_tv_input"], p.featTvInput);
    p.featRadio = flag(d["feat_radio"], p.featRadio);
    p.featLockWeather = flag(d["feat_lock_weather"], p.featLockWeather);
    p.weatherUnit = raw(d["weather_unit"], p.weatherUnit.c_str());
    p.featLockRoom = flag(d["feat_lock_room"], p.featLockRoom);
    p.roomSensorId = raw(d["room_sensor_id"], p.roomSensorId.c_str());
    p.featCovers = flag(d["feat_covers"], p.featCovers);
    p.featCamera = flag(d["feat_camera"], p.featCamera);
    p.cameraId = raw(d["camera_id"], p.cameraId.c_str());
    p.cameraWhen = raw(d["camera_when"], p.cameraWhen.c_str());
    p.featAnnounceSpeaker = flag(d["feat_announce_speaker"], p.featAnnounceSpeaker);
    p.announceSpeaker = raw(d["announce_speaker"], p.announceSpeaker.c_str());
    p.featTimer = flag(d["feat_timer"], p.featTimer);
    p.timerMinutes = clampi(num(d["timer_minutes"], p.timerMinutes), 1, 180);
    p.timerAction = raw(d["timer_action"], p.timerAction.c_str());
    if (p.timerAction != "flash" && p.timerAction != "both" && p.timerAction != "off") p.timerAction = "beep";
    p.featNightClock = flag(d["feat_night_clock"], p.featNightClock);
    p.nightClockBrightness = clampi(num(d["night_clock_brightness"], p.nightClockBrightness), 1, 40);
    p.nightClockFollow = flag(d["night_clock_follow"], p.nightClockFollow);
    p.nightClockStart = raw(d["night_clock_start"], p.nightClockStart.c_str());
    p.nightClockEnd = raw(d["night_clock_end"], p.nightClockEnd.c_str());
    p.featGesture = flag(d["feat_gesture"], p.featGesture);
    p.gesture = raw(d["gesture"], p.gesture.c_str());
    p.gestureAction = raw(d["gesture_action"], p.gestureAction.c_str());
    p.featVestaboardNote = flag(d["feat_vestaboard_note"], p.featVestaboardNote);
    p.featPlugWatts = flag(d["feat_plug_watts"], p.featPlugWatts);
    p.featAutomation = flag(d["feat_automation"], p.featAutomation);
    p.featAllOff = flag(d["feat_all_off"], p.featAllOff);
    for (int i = 0; i < M_COUNT; i++) {
        p.labels[i] = str(d["menu_labels"][kMenuKeys[i]], p.labels[i]);
        p.visible[i] = flag(d["menu_visible"][kMenuKeys[i]], p.visible[i]);
    }
    JsonArrayConst order = d["menu_order"];
    if (!order.isNull()) {
        bool seen[M_COUNT] = {};
        int n = 0;
        for (JsonVariantConst v : order) {
            int id = menuFromKey(raw(v));
            if (id >= 0 && !seen[id]) {
                seen[id] = true;
                p.order[n++] = id;
            }
        }
        for (int i = 0; i < M_COUNT; i++) {
            if (!seen[i]) p.order[n++] = i;
        }
    }
    JsonArrayConst replies = d["quick_replies"];
    if (!replies.isNull()) {
        p.quickReplies.clear();
        for (JsonVariantConst v : replies) {
            std::string s = str(v);
            if (!s.empty() && p.quickReplies.size() < 6) p.quickReplies.push_back(s);
        }
    }
    for (int i = 0; i < A_COUNT; i++) {
        std::string k = std::string("alert_") + kAlertKeys[i];
        AlertCfg &a = p.alerts[i];
        a.on = flag(d[k], a.on);
        a.color = raw(d[k + "_color"], a.color.c_str());
        a.flash = flag(d[k + "_flash"], a.flash);
        a.beep = flag(d[k + "_beep"], a.beep);
        a.light = flag(d[k + "_light"], a.light);
        a.brightness = clampi(num(d[k + "_brightness"], a.brightness), 0, 100);
        a.page = raw(d[k + "_page"], a.page.c_str());
    }
}

ApplyResult applyStatus(Model &m, const char *json, size_t len)
{
    ApplyResult res;
    JsonDocument doc;
    if (deserializeJson(doc, json, len)) return res;
    JsonObjectConst d = doc.as<JsonObjectConst>();
    if (!flag(d["ok"], false)) return res;
    res.ok = true;
    m.otaPending = flag(d["ota_pending"], false);
    m.latest = raw(d["firmware_latest"], m.latest.c_str());
    if (m.otaPending && d["device_id"].isNull()) return res;

    bool before[A_COUNT] = {false, m.yarboOn && m.yarboError, m.lymowOn && m.lymowError,
                            m.powerOn && m.powerError, m.night && m.nightOpen};

    applyPrefs(m.prefs, d);
    m.deviceId = raw(d["device_id"], m.deviceId.c_str());
    m.deviceName = str(d["device_name"], m.deviceName);
    m.remoteUrl = raw(d["remote_url"]);
    m.logoHash = raw(d["logo_hash"]);
    if (d["clock_epoch"].is<long>()) {
        m.clockEpoch = d["clock_epoch"].as<long>();
        m.clockOffset = num(d["clock_offset"], m.clockOffset);
    }
    m.yarboOn = flag(d["yarbo_enabled"], m.yarboOn);
    m.powerOn = flag(d["powerwall_enabled"], m.powerOn);
    m.lymowOn = flag(d["lymow_enabled"], m.lymowOn);
    m.homeOn = flag(d["home_enabled"], m.homeOn);
    m.boardOn = flag(d["vestaboard_enabled"], m.boardOn);
    m.yarboError = flag(d["yarbo_error"], false);
    m.lymowError = flag(d["lymow_error"], false);
    m.powerError = flag(d["powerwall_error"], false);

    Yarbo &y = m.yarbo;
    y.ok = flag(d["yarbo_ok"], false);
    y.battery = num(d["battery"], y.ok ? y.battery : -1);
    y.charging = str(d["charging_label"], "-");
    y.state = raw(d["state"], "idle");
    y.status = str(d["status_label"], y.ok ? "Idle" : "Offline");
    y.head = str(d["head_type_name"], "-");
    y.name = str(d["robot_name"], "Yarbo");
    y.error = str(d["error_label"], "0");
    y.heading = d["heading"].is<float>() ? str(d["heading"]) + "\xC2\xB0" : str(d["heading"], "-");
    y.rain = str(d["rain_label"], "-");
    y.raining = flag(d["rain_detected"], false);
    y.connType = str(d["connection_type"], "-");
    y.connStatus = str(d["connection_status"], "-");
    y.wifi = str(d["wifi_network"], "-");
    y.signal = str(d["wifi_signal"], "-");
    y.security = str(d["wifi_security"], "-");
    y.battTemp = str(d["battery_temp"], "-");
    y.wireless = str(d["wireless_charge"], "-");
    y.rtk = str(d["rtk_status"], "-");
    y.rtcm = str(d["rtcm_age"], "-");
    y.route = str(d["route_priority"], "-");
    y.rainSensor = str(d["rain_sensor"], "-");
    y.netModule = str(d["net_module"], "-");
    y.activity = str(d["plan_activity"], "-");

    m.home.clear();
    for (JsonObjectConst o : d["home_items"].as<JsonArrayConst>()) {
        HomeItem h;
        h.id = raw(o["id"]);
        h.name = str(o["name"]);
        h.kind = raw(o["kind"], "light");
        h.on = flag(o["on"], false);
        h.volume = o["volume"].isNull() ? -1 : num(o["volume"], -1);
        if (!o["muted"].isNull()) {
            h.muteKnown = true;
            h.muted = flag(o["muted"], false);
        }
        h.brightness = o["brightness"].isNull() ? -1 : clampi(num(o["brightness"], -1), 0, 100);
        h.dimmable = flag(o["dimmable"], false);
        h.colorable = flag(o["colorable"], false);
        h.colorCt = flag(o["color_ct"], false);
        h.colorHex = raw(o["color_hex"]);
        h.colorTemp = o["color_temp"].isNull() ? -1 : num(o["color_temp"], -1);
        h.colorTempMin = o["color_temp_min"].isNull() ? 2000 : num(o["color_temp_min"], 2000);
        h.colorTempMax = o["color_temp_max"].isNull() ? 6500 : num(o["color_temp_max"], 6500);
        if (h.colorTempMax < h.colorTempMin) std::swap(h.colorTempMin, h.colorTempMax);
        h.watts = o["power_w"].isNull() ? -1 : o["power_w"].as<float>();
        h.openPct = o["open_pct"].isNull() ? -1 : clampi(num(o["open_pct"], -1), 0, 100);
        h.input = raw(o["input"]);
        h.inputName = str(o["input_name"]);
        for (JsonObjectConst in : o["inputs"].as<JsonArrayConst>()) {
            std::string iid = raw(in["id"]);
            std::string iname = str(in["name"]);
            if (!iid.empty() && h.inputs.size() < 8) h.inputs.push_back({iid, iname});
        }
        if (!h.id.empty() && m.home.size() < 12) m.home.push_back(h);
    }

    m.weatherTemp = str(d["round_weather"]["temp"]);
    m.weatherLabel = str(d["round_weather"]["label"]);
    m.roomName = str(d["round_room"]["name"]);
    m.roomTemp = str(d["round_room"]["temp"]);
    m.radioStation = raw(d["round_radio_station"]);
    m.radioStationVolume = clampi(num(d["round_radio_volume"], m.radioStationVolume), 0, 100);
    auto named = [](JsonArrayConst arr, std::vector<NamedId> &out, size_t cap) {
        out.clear();
        for (JsonObjectConst o : arr) {
            NamedId n{raw(o["id"]), str(o["name"])};
            if (!n.id.empty() && out.size() < cap) out.push_back(n);
        }
    };
    named(d["round_stations"].as<JsonArrayConst>(), m.stations, 8);
    named(d["round_speakers"].as<JsonArrayConst>(), m.speakers, 12);
    named(d["round_automations"].as<JsonArrayConst>(), m.automations, 8);
    named(d["round_cameras"].as<JsonArrayConst>(), m.cameras, 12);
    bool findNow = flag(d["round_find"], false);
    if (findNow && !m.roundFind) res.find = true;
    m.roundFind = findNow;
    std::string alertId = raw(d["round_camera_alert"]["id"]);
    long alertAt = d["round_camera_alert"]["at"].is<long>() ? d["round_camera_alert"]["at"].as<long>() : 0;
    if (alertId != m.cameraAlertId || alertAt != m.cameraAlertAt) {
        m.cameraAlertId = alertId;
        m.cameraAlertName = str(d["round_camera_alert"]["name"]);
        m.cameraAlertKind = raw(d["round_camera_alert"]["kind"]);
        m.cameraAlertAt = alertAt;
        if (!alertId.empty()) res.cameraAlert = true;
    }

    m.robots.clear();
    for (JsonObjectConst o : d["robot_items"].as<JsonArrayConst>()) {
        Robot r;
        r.id = raw(o["id"]);
        r.name = str(o["name"]);
        r.room = str(o["room"]);
        r.kind = raw(o["kind"]);
        r.status = str(o["status"]);
        r.clean = raw(o["vacuum_clean"], "vacuum");
        r.canMop = flag(o["can_mop"], false);
        r.canVacMop = flag(o["can_vacuum_mop"], false);
        r.canPause = flag(o["can_pause"], true);
        std::vector<int> sel;
        for (JsonVariantConst s : o["selected_areas"].as<JsonArrayConst>()) sel.push_back(s.as<int>());
        for (JsonObjectConst a : o["areas"].as<JsonArrayConst>()) {
            if (r.areas.size() >= 16) break;
            Area area{num(a["id"], 0), str(a["name"]), true};
            if (!sel.empty()) area.on = std::find(sel.begin(), sel.end(), area.id) != sel.end();
            r.areas.push_back(area);
        }
        if (!r.id.empty() && m.robots.size() < 12) m.robots.push_back(r);
    }

    m.access.clear();
    for (JsonObjectConst o : d["access_items"].as<JsonArrayConst>()) {
        AccessItem a{raw(o["id"]), str(o["name"]), raw(o["role"], "door"), str(o["changed"]),
                     flag(o["on"], false), flag(o["unlock"], false)};
        if (!a.id.empty() && m.access.size() < 96) m.access.push_back(a);
    }
    std::stable_sort(m.access.begin(), m.access.end(), [](const AccessItem &a, const AccessItem &b) {
        return a.open && !b.open;
    });

    m.heat.clear();
    for (JsonObjectConst o : d["heat_items"].as<JsonArrayConst>()) {
        Heater h;
        h.id = raw(o["id"]);
        h.name = str(o["name"]);
        h.on = flag(o["on"], false);
        h.temp = o["temp"].is<float>() ? o["temp"].as<float>() : -100;
        h.set = o["set"].is<float>() ? o["set"].as<float>() : 21;
        h.lo = o["min"].is<float>() ? o["min"].as<float>() : 5;
        h.hi = o["max"].is<float>() ? o["max"].as<float>() : 35;
        if (h.lo > h.hi) std::swap(h.lo, h.hi);
        if (!h.id.empty() && m.heat.size() < 12) m.heat.push_back(h);
    }

    m.powerPct = num(d["powerwall_pct"], -1);
    m.solar = str(d["powerwall_solar"], "-");
    m.load = str(d["powerwall_load"], "-");
    m.grid = str(d["powerwall_grid"], "-");
    m.batteryFlow = str(d["powerwall_battery"], "-");

    m.lymowName = str(d["lymow_name"], "Lymow");
    if (m.lymowName.empty()) m.lymowName = "Lymow";
    m.lymowBattery = num(d["lymow_battery"], -1);
    m.lymowState = str(d["lymow_state"], "-");
    m.lymowCharging = str(d["lymow_charging"], "-");
    m.lymowWork = num(d["lymow_work_status"], -1);
    std::vector<Zone> old = m.zones;
    m.zones.clear();
    for (JsonObjectConst o : d["lymow_zones"].as<JsonArrayConst>()) {
        Zone z;
        z.id = raw(o["hash_id"], raw(o["hashId"]).c_str());
        if (z.id.empty() || m.zones.size() >= 24) continue;
        z.name = str(o["name"], z.id);
        z.enabled = flag(o["enabled"], flag(o["isEnabled"], true));
        for (const auto &prev : old) {
            if (prev.id == z.id) z.on = prev.on && z.enabled;
        }
        m.zones.push_back(z);
    }

    m.live = raw(d["vestaboard_live"], m.live.c_str());
    m.night = flag(d["vestaboard_night"], false);
    m.quiet = flag(d["vestaboard_quiet"], false);
    m.nightOpen = flag(d["vestaboard_night_open"], false);
    m.boardMode = raw(d["vestaboard_mode"], m.night ? "night" : m.quiet ? "quiet" : "live");
    memset(m.board, 0, sizeof m.board);
    JsonArrayConst codes = d["vestaboard_codes"];
    for (int r = 0; r < 3; r++) {
        for (int c = 0; c < 15; c++) m.board[r][c] = (uint8_t) clampi(num(codes[r][c], 0), 0, 255);
    }

    m.peers.clear();
    for (JsonObjectConst o : d["paper_peers"].as<JsonArrayConst>()) {
        Peer p{raw(o["id"]), str(o["name"])};
        if (!p.id.empty() && m.peers.size() < 12) m.peers.push_back(p);
    }

    std::vector<Message> prev = m.inbox;
    m.inbox.clear();
    for (JsonObjectConst o : d["paper_messages"].as<JsonArrayConst>()) {
        Message msg;
        msg.id = raw(o["id"]);
        msg.from = raw(o["from"]);
        msg.fromName = str(o["from_name"], "Device");
        msg.toName = str(o["to_name"], "ALL");
        msg.text = str(o["text"]);
        msg.when = str(o["at_local"]);
        msg.status = str(o["read_label"]);
        msg.mine = flag(o["mine"], false);
        msg.unread = flag(o["unread"], false);
        if (msg.text.empty()) continue;
        if (msg.unread && !msg.mine) {
            bool known = false;
            for (const auto &p : prev) known = known || p.id == msg.id;
            if (!known) res.newMessage = true;
        }
        m.inbox.push_back(msg);
    }
    std::reverse(m.inbox.begin(), m.inbox.end());

    bool after[A_COUNT] = {res.newMessage, m.yarboOn && m.yarboError, m.lymowOn && m.lymowError,
                           m.powerOn && m.powerError, m.night && m.nightOpen};
    for (int i = 0; i < A_COUNT; i++) {
        if (after[i] && !before[i] && m.prefs.alerts[i].on) res.raised[res.raisedCount++] = i;
    }
    m.haveStatus = true;
    m.revision++;
    return res;
}

bool applyPlans(Model &m, const char *json, size_t len)
{
    JsonDocument doc;
    if (deserializeJson(doc, json, len) || !flag(doc["ok"], false)) {
        m.plansNote = "Could not load plans";
        m.plansLoaded = true;
        m.revision++;
        return false;
    }
    m.plans.clear();
    for (JsonObjectConst o : doc["plans"].as<JsonArrayConst>()) {
        Plan p{raw(o["id"]), str(o["name"])};
        if (!p.id.empty() && !p.name.empty() && m.plans.size() < 20) m.plans.push_back(p);
    }
    m.plansNote = str(doc["note"]);
    m.plansLoaded = true;
    m.revision++;
    return true;
}

bool applyStill(Model &m, const uint8_t *data, size_t len)
{
    if (!data || len < 8 || memcmp(data, "RLG1", 4) != 0) return false;
    int w = data[4] | (data[5] << 8);
    int h = data[6] | (data[7] << 8);
    if (w <= 0 || h <= 0 || w > 240 || h > 240) return false;
    size_t need = 8 + (size_t) w * (size_t) h * 2;
    if (len < need) return false;
    m.still.resize((size_t) w * (size_t) h);
    memcpy(m.still.data(), data + 8, m.still.size() * 2);
    m.stillW = w;
    m.stillH = h;
    m.revision++;
    return true;
}

bool applyLogo(Model &m, const uint8_t *data, size_t len)
{
    if (len < 8 || memcmp(data, "RLG1", 4) != 0) return false;
    int w = data[4] | (data[5] << 8);
    int h = data[6] | (data[7] << 8);
    if (w <= 0 || h <= 0 || w > 240 || h > 240 || len < 8 + (size_t) w * h * 2) return false;
    m.logo.assign((size_t) w * h, 0);
    memcpy(m.logo.data(), data + 8, (size_t) w * h * 2);
    m.logoW = w;
    m.logoH = h;
    m.revision++;
    return true;
}

char boardGlyph(int code)
{
    if (code >= 1 && code <= 26) return (char) (64 + code);
    if (code >= 27 && code <= 35) return (char) (code + 22);
    static const char punct[] = "0!@#$() - +&=;: '\"%,.  /?";
    if (code >= 36 && code <= 60) return punct[code - 36];
    return ' ';
}

uint32_t boardColor(int code)
{
    switch (code) {
    case 63: return 0xE53935;
    case 64: return 0xFB8C00;
    case 65: return 0xFDD835;
    case 66: return 0x43A047;
    case 67: return 0x1E88E5;
    case 68: return 0x8E24AA;
    case 69: return 0xF5F5F5;
    case 70: return 0x000000;
    case 71: return 0xFFFFFF;
    default: return 0;
    }
}

namespace cmd {

static std::string dump(JsonDocument &doc)
{
    std::string out;
    serializeJson(doc, out);
    return out;
}

static void base(JsonDocument &doc, const char *command)
{
    doc["action"] = "command";
    doc["command"] = command;
}

std::string simple(const char *command, const char *key, const std::string &value)
{
    JsonDocument doc;
    base(doc, command);
    if (key) doc[key] = value;
    return dump(doc);
}

std::string home(const HomeItem &item)
{
    return simple(item.kind == "scene" ? "home_scene" : "home_toggle", "home_id", item.id);
}

std::string tv(const std::string &id, const char *action, int volume, const std::string &input)
{
    JsonDocument doc;
    base(doc, "home_tv");
    doc["home_id"] = id;
    doc["home_action"] = action;
    if (volume >= 0) doc["volume"] = volume;
    if (!input.empty()) doc["input"] = input;
    return dump(doc);
}

std::string level(const std::string &id, int brightness)
{
    JsonDocument doc;
    base(doc, "home_level");
    doc["home_id"] = id;
    doc["brightness"] = brightness;
    return dump(doc);
}

std::string colour(const std::string &id, const std::string &hex)
{
    JsonDocument doc;
    base(doc, "home_colour");
    doc["home_id"] = id;
    doc["hex"] = hex;
    return dump(doc);
}

std::string kelvin(const std::string &id, int kelvin)
{
    JsonDocument doc;
    base(doc, "home_kelvin");
    doc["home_id"] = id;
    doc["kelvin"] = kelvin;
    return dump(doc);
}

std::string cover(const std::string &id, const char *action, int openPct)
{
    JsonDocument doc;
    base(doc, "home_cover");
    doc["home_id"] = id;
    doc["home_action"] = action;
    if (openPct >= 0) doc["open_pct"] = openPct;
    return dump(doc);
}

std::string radioPlay(const std::string &station, int volume)
{
    JsonDocument doc;
    base(doc, "radio_play");
    doc["station_id"] = station;
    doc["volume"] = volume;
    return dump(doc);
}

std::string radioVolume(int volume)
{
    JsonDocument doc;
    base(doc, "radio_volume");
    doc["volume"] = volume;
    return dump(doc);
}

std::string automation(const std::string &id)
{
    return simple("round_automation", "automation_id", id);
}

std::string note(const std::string &text)
{
    return simple("vestaboard_note", "text", text);
}

std::string allOff()
{
    return simple("home_all_off");
}

std::string timerMinutes(int minutes)
{
    JsonDocument doc;
    base(doc, "round_timer");
    doc["timer_minutes"] = minutes;
    return dump(doc);
}

std::string toggle(const std::string &id) { return simple("home_toggle", "home_id", id); }

std::string setpoint(const std::string &id, float celsius)
{
    JsonDocument doc;
    base(doc, "home_setpoint");
    doc["home_id"] = id;
    doc["celsius"] = celsius;
    return dump(doc);
}

std::string vacuum(const Robot &r, const char *vacCmd, bool withMode, bool withAreas)
{
    JsonDocument doc;
    base(doc, "home_vacuum");
    doc["home_id"] = r.id;
    doc["vacuum_cmd"] = vacCmd;
    if (withMode) doc["clean_mode"] = r.clean;
    if (withAreas) {
        bool all = true;
        for (const auto &a : r.areas) all = all && a.on;
        if (all) {
            doc["areas"] = "all";
        } else {
            JsonArray arr = doc["areas"].to<JsonArray>();
            for (const auto &a : r.areas) {
                if (a.on) arr.add(a.id);
            }
        }
    }
    return dump(doc);
}

std::string lymow(const char *lyCmd, const std::vector<Zone> &zones)
{
    JsonDocument doc;
    base(doc, "lymow_command");
    doc["lymow_cmd"] = lyCmd;
    if (!strcmp(lyCmd, "start")) {
        JsonArray arr = doc["zones"].to<JsonArray>();
        for (const auto &z : zones) {
            if (z.on && z.enabled) arr.add(z.id);
        }
    }
    return dump(doc);
}

std::string message(const std::string &to, const std::string &text)
{
    JsonDocument doc;
    doc["action"] = "paper_message";
    doc["to"] = to.empty() ? "*" : to;
    doc["text"] = text.substr(0, 180);
    return dump(doc);
}

std::string read(const std::string &id)
{
    JsonDocument doc;
    doc["action"] = "paper_read";
    doc["id"] = id;
    return dump(doc);
}

}  // namespace cmd
}  // namespace roundui

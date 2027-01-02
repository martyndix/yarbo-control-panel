#pragma once

#include <cstdint>
#include <string>
#include <utility>
#include <vector>

namespace roundui {

enum MenuId { M_ROBOTS, M_NOTE, M_POWER, M_MAIL, M_DEVICE, M_HOUSE, M_HEAT, M_ACCESS, M_COUNT };
enum AlertId { A_MESSAGE, A_YARBO, A_LYMOW, A_POWER, A_NIGHT, A_COUNT };

const char *menuKey(int id);
int menuFromKey(const std::string &key);
const char *alertKey(int id);

struct AlertCfg {
    bool on = true;
    std::string color = "red";
    bool flash = true;
    bool beep = true;
    bool light = true;
    int brightness = 100;
    std::string page = "none";
};

struct Prefs {
    int lockAfter = 60;
    int screenOff = 30;
    int brightness = 70;
    std::string lockScreen = "both";
    std::string unlockPage = "home";
    std::string labels[M_COUNT];
    bool visible[M_COUNT];
    int order[M_COUNT];
    bool liftToWake = true;
    std::string accent = "mint";
    int rotation = 0;
    int volume = 60;
    bool touchClicks = false;
    bool quietNight = true;
    std::vector<std::string> quickReplies;
    AlertCfg alerts[A_COUNT];
    bool featLightLevel = true;
    bool featTvInput = true;
    bool featRadio = true;
    bool featLockWeather = true;
    std::string weatherUnit = "c";
    bool featLockRoom = true;
    std::string roomSensorId;
    bool featCovers = true;
    bool featCamera = true;
    std::string cameraId;
    std::string cameraWhen = "both";
    bool featAnnounceSpeaker = true;
    std::string announceSpeaker;
    bool featTimer = true;
    int timerMinutes = 10;
    std::string timerAction = "beep";
    bool featNightClock = true;
    int nightClockBrightness = 8;
    bool nightClockFollow = true;
    std::string nightClockStart = "22:00";
    std::string nightClockEnd = "07:00";
    bool featGesture = false;
    std::string gesture = "shake";
    std::string gestureAction = "house";
    bool featVestaboardNote = true;
    bool featPlugWatts = true;
    bool featAutomation = true;
    bool featAllOff = true;
    Prefs();
};

struct HomeItem {
    std::string id, name, kind;
    bool on = false;
    int volume = -1;
    bool muted = false;
    bool muteKnown = false;
    int brightness = -1;
    bool dimmable = false;
    bool colorable = false;
    bool colorCt = false;
    std::string colorHex;
    int colorTemp = -1;
    int colorTempMin = 2000;
    int colorTempMax = 6500;
    float watts = -1;
    int openPct = -1;
    std::string input;
    std::string inputName;
    std::vector<std::pair<std::string, std::string>> inputs;
};
struct NamedId { std::string id, name; };
struct Area { int id = 0; std::string name; bool on = true; };
struct Robot {
    std::string id, name, room, kind, status, clean = "vacuum";
    bool canMop = false, canVacMop = false, canPause = true;
    std::vector<Area> areas;
};
struct AccessItem { std::string id, name, role, changed; bool open = false, unlock = false; };
struct Heater { std::string id, name; bool on = false; float temp = -100, set = 21, lo = 5, hi = 35; };
struct Zone { std::string id, name; bool enabled = true, on = false; };
struct Peer { std::string id, name; };
struct Message { std::string id, from, fromName, toName, text, when, status; bool mine = false, unread = false; };
struct Plan { std::string id, name; };
struct WifiHit { std::string ssid; bool open = false; int rssi = 0; };

struct Yarbo {
    bool ok = false;
    int battery = -1;
    std::string charging, state, status, head, name, error, heading, rain, connType, connStatus;
    std::string wifi, signal, security, battTemp, wireless, rtk, rtcm, route, rainSensor, netModule, activity;
    bool raining = false;
    bool lights = false;
};

struct Device {
    int battery = -1;
    bool charging = false;
    bool wifiUp = false;
    bool remote = false;
    bool panelUp = false;
    bool configured = false;
    bool updating = false;
    std::string ssid, homeSsid, travelSsid, linkStatus, board;
    std::string clock = "--:--", date;
    std::vector<WifiHit> scan;
    bool scanning = false;
    bool radioOn = false, radioAnnounce = false;
    std::string radioName;
    int radioVolume = 0;
};

struct Model {
    Prefs prefs;
    Device dev;
    Yarbo yarbo;
    std::string deviceId, deviceName = "Round";
    bool yarboOn = true, powerOn = true, lymowOn = true, homeOn = true, boardOn = false;
    bool yarboError = false, lymowError = false, powerError = false;
    std::vector<HomeItem> home;
    std::vector<Robot> robots;
    std::vector<AccessItem> access;
    std::vector<Heater> heat;
    int powerPct = -1;
    std::string solar = "-", load = "-", grid = "-", batteryFlow = "-";
    std::string lymowName, lymowState, lymowCharging;
    int lymowBattery = -1, lymowWork = -1;
    std::vector<Zone> zones;
    std::string live;
    std::string boardMode = "live";
    bool night = false, quiet = false, nightOpen = false;
    uint8_t board[3][15] = {};
    std::vector<Peer> peers;
    std::vector<Message> inbox;
    std::vector<Plan> plans;
    bool plansLoaded = false;
    std::string plansNote;
    std::string logoHash;
    std::vector<uint16_t> logo;
    int logoW = 0, logoH = 0;
    long clockEpoch = 0;
    int clockOffset = 0;
    bool otaPending = false;
    std::string latest, remoteUrl;
    uint32_t revision = 0;
    bool haveStatus = false;
    std::string weatherTemp, weatherLabel;
    std::string roomName, roomTemp;
    std::vector<NamedId> stations, speakers, automations, cameras;
    std::string radioStation;
    int radioStationVolume = 60;
    std::string cameraAlertId, cameraAlertName, cameraAlertKind;
    long cameraAlertAt = 0;
    bool roundFind = false;
    std::vector<uint16_t> still;
    int stillW = 0, stillH = 0;
    std::string stillFor;

    int unread() const;
    bool boardLocked() const;
    std::vector<int> menu() const;
};

/* Result of applying one compact status payload. */
struct ApplyResult {
    bool ok = false;
    bool newMessage = false;
    bool cameraAlert = false;
    bool find = false;
    int raised[A_COUNT] = {};
    int raisedCount = 0;
};

ApplyResult applyStatus(Model &m, const char *json, size_t len);
bool applyPlans(Model &m, const char *json, size_t len);
bool applyLogo(Model &m, const uint8_t *data, size_t len);
bool applyStill(Model &m, const uint8_t *data, size_t len);
char boardGlyph(int code);
uint32_t boardColor(int code);
std::string asciiFold(const std::string &s);

/* Command payloads for /api/device.php. The network layer adds the token. */
namespace cmd {
std::string simple(const char *command, const char *key = nullptr, const std::string &value = "");
std::string home(const HomeItem &item);
std::string tv(const std::string &id, const char *action, int volume = -1, const std::string &input = "");
std::string level(const std::string &id, int brightness);
std::string colour(const std::string &id, const std::string &hex);
std::string kelvin(const std::string &id, int kelvin);
std::string cover(const std::string &id, const char *action, int openPct = -1);
std::string radioPlay(const std::string &station, int volume);
std::string radioVolume(int volume);
std::string automation(const std::string &id);
std::string note(const std::string &text);
std::string allOff();
std::string timerMinutes(int minutes);
std::string toggle(const std::string &id);
std::string setpoint(const std::string &id, float celsius);
std::string vacuum(const Robot &r, const char *vacCmd, bool withMode, bool withAreas);
std::string lymow(const char *lyCmd, const std::vector<Zone> &zones);
std::string message(const std::string &to, const std::string &text);
std::string read(const std::string &id);
}

}  // namespace roundui

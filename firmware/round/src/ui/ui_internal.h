#pragma once

#include <lvgl.h>
#include <cctype>
#include <cstdlib>
#include <cstring>
#include <functional>
#include <map>
#include <string>
#include <vector>

#include "ui.h"

namespace roundui {

constexpr int SZ = 466;
constexpr int CX = 233;

enum Icon {
    I_ROBOT, I_GRID, I_BOLT, I_MAIL, I_GEAR, I_HOUSE, I_FLAME, I_DOOR, I_WINDOW, I_LOCK, I_BULB,
    I_SPARK, I_SUN, I_PYLON, I_WIFI, I_BATTERY, I_PLAY, I_PAUSE, I_STOP, I_HOME, I_PLUS, I_MINUS,
    I_PENCIL, I_WARN, I_CHECK, I_CLOSE, I_VACUUM, I_POWER, I_REFRESH, I_BACK, I_SEND, I_RAIN, I_SPEAKER
};

struct Theme {
    lv_color_t bg, surface, surface2, text, dim, faint, accent, onAccent, amber, red, cyan;
};

const lv_font_t *font(int px);
lv_color_t hex(uint32_t v);
uint32_t accentHex(const std::string &name);
uint32_t alertHex(const std::string &name);
Icon menuIcon(int id);

using Action = std::function<void()>;

struct Pending {
    uint32_t id;
    Action rollback;
    Action apply;
    uint32_t until = 0;
};

struct Ui::Impl {
    Model &m;
    Host host;
    Theme th;
    lv_obj_t *root = nullptr;
    lv_obj_t *body = nullptr;
    lv_obj_t *overlay = nullptr;
    lv_obj_t *toastBox = nullptr;
    lv_obj_t *list = nullptr;
    lv_obj_t *clockLabel = nullptr;
    Screen screen = S_LOCK;
    int page = 0;
    int menuSel = 0;
    std::string robotId;
    std::string tvId;
    std::string msgId;
    std::string composeTo = "*";
    std::string draft;
    std::string kbTitle;
    std::function<void(const std::string &)> kbDone;
    Screen kbReturn = S_MENU;
    int kbMax = 180;
    int planSel = 0;
    uint32_t now = 0;
    uint32_t lastInput = 0;
    uint32_t toastUntil = 0;
    uint32_t shownRevision = 0;
    float heatTarget = 0;
    bool dirty = true;
    bool on = true;
    bool locked = true;
    int alert = -1;
    uint32_t alertUntil = 0;
    uint32_t nextCmd = 1;
    std::vector<Pending> pending;
    std::string pendingHeatId;
    uint32_t heatSendAt = 0;
    float heatBefore = 0;
    int pressX = 0, pressY = 0;
    bool pressing = false;
    std::string lastClock;
    bool kbShift = false, kbSym = false;
    bool menuDrag = false;
    bool mapsAsked = false;
    Screen radioReturn = S_MENU;
    Screen announceReturn = S_DEVICE;
    bool talking = false;
    bool announceSending = false;
    uint32_t announceCmd = 0;
    lv_obj_t *talkStatus = nullptr;
    lv_obj_t *talkTime = nullptr;
    lv_obj_t *talkArc = nullptr;
    lv_obj_t *talkBtn = nullptr;
    uint32_t sleepAt = 0;
    lv_image_dsc_t logoDsc{};
    std::vector<uint16_t> logoCopy;
    std::string homePick;
    std::string announceSpeaker;
    bool stillWait = false;
    Screen stillReturn = S_LOCK;
    lv_image_dsc_t stillDsc{};
    std::vector<uint16_t> stillCopy;
    bool timerOn = false;
    uint32_t timerEnds = 0;
    int timerShown = -1;
    bool timerDone = false;
    uint32_t timerDoneUntil = 0;
    bool finding = false;
    uint32_t findingUntil = 0;
    uint32_t findBeepAt = 0;
    bool lowWarned = false;
    bool nightClock = false;
    bool nightClockOff = false;
    bool heldOff = false;

    Impl(Model &model, Host h) : m(model), host(std::move(h)) {}

    void applyTheme();
    void go(Screen s, int p = 0);
    void rebuild();
    void refresh() { dirty = true; }
    void back();
    void unlock();
    void lock();
    void openMenu(int id);
    void openPage(const std::string &page);
    void send(const std::string &payload, Action rollback = nullptr, Action apply = nullptr);
    void optimistic(const std::string &payload, Action apply, Action rollback) { send(payload, rollback, apply); }
    void flushHeat();
    void toast(const std::string &text);
    void keyboard(const std::string &title, const std::string &initial, int maxLen, std::function<void(const std::string &)> done);
    void showAlert(int id);
    void closeAlert();
    void showTimerDone();
    void closeTimerDone();
    void showFind();
    void closeFind();
    void setAwake(bool awake);
    void tone(Tone t, bool force = false);
    Robot *robot();
    int pages() const;
    void swipe(int dir);
    void finishTalk();
    void updateTalk();
};

/* Theme helpers */
lv_obj_t *box(lv_obj_t *parent, int x, int y, int w, int h, lv_color_t color, int radius = 0);
lv_obj_t *label(lv_obj_t *parent, const std::string &text, int px, lv_color_t color);
lv_obj_t *centered(lv_obj_t *parent, const std::string &text, int y, int px, lv_color_t color, int width = 0);
lv_obj_t *title(Ui::Impl &u, const std::string &text);
lv_obj_t *arc(lv_obj_t *parent, int size, int width, int pct, lv_color_t color, lv_color_t track, int start = 135, int end = 45);
lv_obj_t *icon(lv_obj_t *parent, Icon i, int size, lv_color_t color);
lv_obj_t *button(Ui::Impl &u, lv_obj_t *parent, int cx, int cy, int w, int h, lv_color_t color, Action tap, Action hold = nullptr);
lv_obj_t *pill(Ui::Impl &u, lv_obj_t *parent, const std::string &text, int cx, int cy, int w, bool primary, Action tap, Action hold = nullptr);
lv_obj_t *roundBtn(Ui::Impl &u, lv_obj_t *parent, Icon i, const std::string &caption, int cx, int cy, int size, lv_color_t fill, lv_color_t fg, Action tap, Action hold = nullptr);
lv_obj_t *chip(Ui::Impl &u, lv_obj_t *parent, const std::string &text, bool selected, Action tap);
lv_obj_t *chipRow(lv_obj_t *parent, int y, int width);
void dots(Ui::Impl &u, int count, int active);
void empty(Ui::Impl &u, Icon i, const std::string &text);
lv_obj_t *scrollList(Ui::Impl &u, int top, int bottom);
lv_obj_t *row(Ui::Impl &u, lv_obj_t *list, Icon i, const std::string &name, const std::string &sub, const std::string &right, bool active, lv_color_t activeColor, Action tap, Action hold = nullptr);
void kv(Ui::Impl &u, lv_obj_t *list, const std::string &k, const std::string &v);
lv_obj_t *boardGrid(Ui::Impl &u, lv_obj_t *parent, int y, int cell);
void onTap(lv_obj_t *o, Action tap, Action hold = nullptr);
void curveList(lv_obj_t *list);
lv_obj_t *clear(lv_obj_t *parent, int x, int y, int w, int h);
std::string temp(float v);
std::string charge(const std::string &v);
std::string pct(int v);
std::string lower(std::string s);
int chord(int y);

/* Robot pictures */
enum RobotPic { P_YARBO_MOWER, P_YARBO_SNOW, P_YARBO_BLOWER, P_YARBO_CORE, P_LYMOW, P_COUNT };
enum PicSize { PS_HERO, PS_MID, PS_SMALL, PS_THUMB, PS_COUNT };
struct RobotImage { const uint8_t *data; int w, h; };
extern const RobotImage kRobotImages[P_COUNT][PS_COUNT];
RobotPic yarboPic(const Model &m);
lv_obj_t *robotPic(lv_obj_t *parent, RobotPic pic, PicSize size, int cx, int cy);
void robotStage(lv_obj_t *parent, RobotPic pic, PicSize size, int cx, int cy, lv_color_t glow);

void robotReadout(Ui::Impl &u, int y, int battery, const std::string &status, const std::string &detail, bool error, bool warn = false);

/* Screens */
void buildSetup(Ui::Impl &u);
void buildUpdate(Ui::Impl &u);
void buildLock(Ui::Impl &u);
void buildMenu(Ui::Impl &u);
void buildRobots(Ui::Impl &u);
void buildYarbo(Ui::Impl &u);
void buildLymow(Ui::Impl &u);
void buildZones(Ui::Impl &u);
void buildVacuum(Ui::Impl &u);
void buildRooms(Ui::Impl &u);
void buildNote(Ui::Impl &u);
void buildPower(Ui::Impl &u);
void buildHouse(Ui::Impl &u);
void buildTv(Ui::Impl &u);
void buildHeat(Ui::Impl &u);
void buildAccess(Ui::Impl &u);
void buildMail(Ui::Impl &u);
void buildMailView(Ui::Impl &u);
void buildCompose(Ui::Impl &u);
void buildKeyboard(Ui::Impl &u);
void buildDevice(Ui::Impl &u);
void buildWifi(Ui::Impl &u);
void buildRadio(Ui::Impl &u);
void buildAnnounce(Ui::Impl &u);
void buildAlert(Ui::Impl &u);
void buildTimerDone(Ui::Impl &u);
void buildLevel(Ui::Impl &u);
void buildCover(Ui::Impl &u);
void buildStill(Ui::Impl &u);
void buildCameras(Ui::Impl &u);
void buildFind(Ui::Impl &u);
void buildTimer(Ui::Impl &u);
bool nightClockHours(const Model &m);
bool nightClockDue(const Model &m);
bool nightHours(const Model &m);

}  // namespace roundui

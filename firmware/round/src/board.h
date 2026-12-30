#pragma once

#include <cstdint>

namespace board {

enum Sound { SND_CLICK, SND_MESSAGE, SND_ALERT, SND_UPDATE };

bool begin();
const char *name();
void flush(int x1, int y1, int x2, int y2, uint16_t *pixels);
bool touch(int &x, int &y);
void setBrightness(int pct);
void setDisplayOn(bool on);
void setRotation(int degrees);
int battery();
bool charging();
bool powerPressed();
bool backPressed();
bool lifted();
void powerOff();
void sound(Sound s, int volume);
long rtcRead();
void rtcWrite(long epoch);

}  // namespace board

#pragma once

#include <cstddef>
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
bool shaken();
bool doubleTapped();
void powerOff();
void sound(Sound s, int volume);
bool streamAvailable();
void streamBegin(bool clip, int volume);
void streamWrite(const uint8_t *pcm, size_t bytes);
size_t streamBuffered();
void streamSetVolume(int volume);
void streamEnd();
void streamStop();
bool micAvailable();
bool micStart();
void micStop();
void micDiscard();
bool micRecording();
int micLevel();
uint32_t micMs();
size_t micSamples();
const int16_t *micPcm();
long rtcRead();
void rtcWrite(long epoch);

}  // namespace board

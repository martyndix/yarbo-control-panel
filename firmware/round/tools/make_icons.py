#!/usr/bin/env python3
"""Render the Round UI line icons into src/ui/icons.h (needs Pillow)."""
import math
from pathlib import Path
from PIL import Image, ImageDraw

S = 40
K = 8
W = int(2.6 * K)


def canvas():
    im = Image.new("L", (S * K, S * K), 0)
    return im, ImageDraw.Draw(im)


def P(x, y):
    return (x * K, y * K)


def line(d, pts, w=W):
    pts = [P(*p) for p in pts]
    d.line(pts, fill=255, width=w, joint="curve")
    r = w / 2
    for x, y in (pts[0], pts[-1]):
        d.ellipse((x - r, y - r, x + r, y + r), fill=255)


def rrect(d, x0, y0, x1, y1, r=3, fill=False):
    box = (*P(x0, y0), *P(x1, y1))
    if fill:
        d.rounded_rectangle(box, r * K, fill=255)
    else:
        d.rounded_rectangle(box, r * K, outline=255, width=W)


def circ(d, cx, cy, r, fill=False):
    box = (*P(cx - r, cy - r), *P(cx + r, cy + r))
    if fill:
        d.ellipse(box, fill=255)
    else:
        d.ellipse(box, outline=255, width=W)


def arc(d, cx, cy, r, a0, a1):
    d.arc((*P(cx - r, cy - r), *P(cx + r, cy + r)), a0, a1, fill=255, width=W)


def poly(d, pts):
    d.polygon([P(*p) for p in pts], fill=255)


icons = {}


def icon(f):
    icons[f.__name__] = f
    return f


@icon
def robot(d):
    rrect(d, 8, 12, 32, 31, 6)
    line(d, [(20, 12), (20, 7)]); circ(d, 20, 6, 2, True)
    circ(d, 15, 21, 2.4, True); circ(d, 25, 21, 2.4, True)
    line(d, [(5, 19), (5, 24)]); line(d, [(35, 19), (35, 24)])


@icon
def grid(d):
    for x, y in ((7, 7), (22, 7), (7, 22), (22, 22)):
        rrect(d, x, y, x + 11, y + 11, 3)


@icon
def bolt(d):
    line(d, [(23, 5), (10, 22), (19, 22), (17, 35), (30, 17), (21, 17), (23, 5)])


@icon
def mail(d):
    rrect(d, 5, 9, 35, 31, 4)
    line(d, [(7, 12), (20, 22), (33, 12)])


@icon
def gear(d):
    circ(d, 20, 20, 10); circ(d, 20, 20, 3.5)
    for i in range(8):
        a = i * math.pi / 4
        line(d, [(20 + 10 * math.cos(a), 20 + 10 * math.sin(a)), (20 + 14 * math.cos(a), 20 + 14 * math.sin(a))], int(3.4 * K))


@icon
def house(d):
    line(d, [(5, 19), (20, 6), (35, 19)])
    line(d, [(9, 16), (9, 33), (31, 33), (31, 16)])
    line(d, [(17, 33), (17, 24), (23, 24), (23, 33)])


@icon
def flame(d):
    pts = []
    for i in range(0, 361, 10):
        a = math.radians(i)
        r = 10
        x = 20 + r * math.sin(a)
        y = 24 + r * math.cos(a)
        if math.cos(a) < 0:
            t = -math.cos(a)
            x = 20 + r * math.sin(a) * (1 - 0.55 * t)
            y = 24 - 19 * t
        pts.append((x, y))
    line(d, pts)
    line(d, [(17, 27), (20, 21), (23, 27)])


@icon
def door(d):
    rrect(d, 11, 5, 29, 35, 2)
    circ(d, 24, 21, 1.8, True)


@icon
def window(d):
    rrect(d, 7, 7, 33, 33, 3)
    line(d, [(20, 8), (20, 32)]); line(d, [(8, 20), (32, 20)])


@icon
def lock(d):
    rrect(d, 9, 18, 31, 34, 4)
    arc(d, 20, 15, 7, 180, 360)
    line(d, [(13.5, 15), (13.5, 18)]); line(d, [(26.5, 15), (26.5, 18)])
    circ(d, 20, 26, 2, True)


@icon
def bulb(d):
    circ(d, 20, 15, 10)
    line(d, [(15, 28), (25, 28)]); line(d, [(17, 33), (23, 33)])


@icon
def spark(d):
    poly(d, [(17, 5), (20, 15), (30, 18), (20, 21), (17, 31), (14, 21), (4, 18), (14, 15)])
    poly(d, [(30, 24), (31.5, 28.5), (36, 30), (31.5, 31.5), (30, 36), (28.5, 31.5), (24, 30), (28.5, 28.5)])


@icon
def sun(d):
    circ(d, 20, 20, 7, True)
    for i in range(8):
        a = i * math.pi / 4
        line(d, [(20 + 11 * math.cos(a), 20 + 11 * math.sin(a)), (20 + 15 * math.cos(a), 20 + 15 * math.sin(a))])


@icon
def pylon(d):
    line(d, [(12, 35), (18, 6), (22, 6), (28, 35)])
    line(d, [(9, 12), (31, 12)]); line(d, [(11, 20), (29, 20)])
    line(d, [(15, 27), (25, 27)])


@icon
def wifi(d):
    arc(d, 20, 30, 22, 225, 315); arc(d, 20, 30, 15, 225, 315); arc(d, 20, 30, 8, 225, 315)
    circ(d, 20, 30, 2.4, True)


@icon
def battery(d):
    rrect(d, 4, 12, 32, 28, 3)
    rrect(d, 33, 17, 36, 23, 1, True)


@icon
def play(d):
    poly(d, [(12, 7), (32, 20), (12, 33)])


@icon
def pause(d):
    rrect(d, 10, 8, 17, 32, 2, True); rrect(d, 23, 8, 30, 32, 2, True)


@icon
def stop(d):
    rrect(d, 9, 9, 31, 31, 4, True)


@icon
def home(d):
    poly(d, [(20, 6), (35, 19), (31, 19), (31, 33), (23, 33), (23, 25), (17, 25), (17, 33), (9, 33), (9, 19), (5, 19)])


@icon
def plus(d):
    line(d, [(20, 9), (20, 31)], int(3.2 * K)); line(d, [(9, 20), (31, 20)], int(3.2 * K))


@icon
def minus(d):
    line(d, [(9, 20), (31, 20)], int(3.2 * K))


@icon
def pencil(d):
    line(d, [(8, 32), (10, 25), (27, 8), (32, 13), (15, 30), (8, 32)])
    line(d, [(23, 12), (28, 17)])


@icon
def warn(d):
    poly(d, [(20, 4), (37, 34), (3, 34)])
    d.rounded_rectangle((*P(18.3, 14), *P(21.7, 25)), K, fill=0)
    d.ellipse((*P(18, 27), *P(22, 31)), fill=0)


@icon
def check(d):
    line(d, [(8, 21), (16, 29), (32, 11)], int(3.4 * K))


@icon
def close(d):
    line(d, [(10, 10), (30, 30)], int(3.2 * K)); line(d, [(30, 10), (10, 30)], int(3.2 * K))


@icon
def vacuum(d):
    circ(d, 20, 20, 14); circ(d, 20, 20, 5)
    arc(d, 20, 20, 10, 200, 340)


@icon
def power(d):
    arc(d, 20, 21, 12, -50, 230); line(d, [(20, 5), (20, 19)])


@icon
def refresh(d):
    arc(d, 20, 20, 12, 30, 320)
    line(d, [(31, 7), (31, 15), (23, 15)])


@icon
def back(d):
    line(d, [(24, 9), (13, 20), (24, 31)], int(3.2 * K))


@icon
def send(d):
    poly(d, [(5, 7), (36, 20), (5, 33), (10, 21), (22, 20), (10, 19)])


@icon
def rain(d):
    arc(d, 14, 18, 7, 90, 270); arc(d, 21, 14, 8, 180, 360); arc(d, 28, 19, 6, 270, 90)
    line(d, [(14, 24), (28, 24)])
    for x in (13, 20, 27):
        line(d, [(x, 29), (x - 2, 34)])


@icon
def speaker(d):
    line(d, [(6, 15), (12, 15), (20, 8), (20, 32), (12, 25), (6, 25), (6, 15)])
    arc(d, 20, 20, 7, -45, 45)
    arc(d, 20, 20, 13, -45, 45)


out = ["// Generated by tools/make_icons.py", "#pragma once", "#include <lvgl.h>", ""]
names = list(icons)
for n in names:
    im, d = canvas()
    icons[n](d)
    data = im.resize((S, S), Image.LANCZOS).tobytes()
    out.append(f"static const uint8_t icon_{n}[{S * S}] = {{")
    for i in range(0, len(data), 40):
        out.append(",".join(str(b) for b in data[i:i + 40]) + ",")
    out.append("};")
out.append(f"static const uint8_t *const kIconData[{len(names)}] = {{" + ", ".join(f"icon_{n}" for n in names) + "};")
out.append(f"constexpr int kIconPx = {S};")
Path(__file__).resolve().parent.parent.joinpath("src/ui/icons.h").write_text("\n".join(out) + "\n")
print(len(names), names)

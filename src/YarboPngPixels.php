<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Small PNG reader for hosts without GD. Produces RGB565 pixels composited on black.
 */
final class YarboPngPixels
{
    private const MAX_PIXELS = 4_000_000;

    /**
     * @return array{w: int, h: int, pixels: string}|null
     */
    public static function rgb565(string $png, int $maxEdge): ?array
    {
        if (!str_starts_with($png, "\x89PNG\r\n\x1a\n") || !function_exists('gzuncompress')) {
            return null;
        }
        $len = strlen($png);
        $pos = 8;
        $ihdr = null;
        $palette = '';
        $trns = '';
        $idat = '';
        while ($pos + 8 <= $len) {
            $size = unpack('N', substr($png, $pos, 4))[1];
            $type = substr($png, $pos + 4, 4);
            if ($pos + 12 + $size > $len) {
                return null;
            }
            $data = substr($png, $pos + 8, $size);
            $pos += 12 + $size;
            if ($type === 'IHDR') {
                $ihdr = unpack('Nw/Nh/Cdepth/Ccolor/Ccomp/Cfilter/Cinterlace', $data);
            } elseif ($type === 'PLTE') {
                $palette = $data;
            } elseif ($type === 'tRNS') {
                $trns = $data;
            } elseif ($type === 'IDAT') {
                $idat .= $data;
            } elseif ($type === 'IEND') {
                break;
            }
        }
        if ($ihdr === null || $idat === '') {
            return null;
        }
        $w = (int) $ihdr['w'];
        $h = (int) $ihdr['h'];
        $depth = (int) $ihdr['depth'];
        $color = (int) $ihdr['color'];
        $channels = [0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4][$color] ?? 0;
        if ($w < 1 || $h < 1 || $w * $h > self::MAX_PIXELS || $channels === 0 || !in_array($depth, [1, 2, 4, 8, 16], true)) {
            return null;
        }
        $raw = @gzuncompress($idat, self::MAX_PIXELS * 8 + 65536);
        if (!is_string($raw)) {
            return null;
        }

        $scale = min(1.0, $maxEdge / max($w, $h));
        $ow = max(1, (int) round($w * $scale));
        $oh = max(1, (int) round($h * $scale));
        $out = array_fill(0, $ow * $oh, 0);
        $xMap = [];
        for ($x = 0; $x < $ow; $x++) {
            $xMap[min($w - 1, (int) floor(($x + 0.5) / $scale))][] = $x;
        }
        $yMap = [];
        for ($y = 0; $y < $oh; $y++) {
            $yMap[min($h - 1, (int) floor(($y + 0.5) / $scale))][] = $y;
        }

        $bits = $channels * $depth;
        $bpp = max(1, intdiv($bits, 8));
        $maxSample = (1 << $depth) - 1;
        $passes = $ihdr['interlace'] === 1
            ? [[0, 0, 8, 8], [4, 0, 8, 8], [0, 4, 4, 8], [2, 0, 4, 4], [0, 2, 2, 4], [1, 0, 2, 2], [0, 1, 1, 2]]
            : [[0, 0, 1, 1]];
        $key = null;
        if ($color === 0 && strlen($trns) >= 2) {
            $key = [unpack('n', $trns)[1]];
        } elseif ($color === 2 && strlen($trns) >= 6) {
            $key = array_values(unpack('n3', $trns));
        }

        $offset = 0;
        foreach ($passes as [$x0, $y0, $dx, $dy]) {
            $pw = intdiv($w - $x0 + $dx - 1, $dx);
            $ph = intdiv($h - $y0 + $dy - 1, $dy);
            if ($pw <= 0 || $ph <= 0) {
                continue;
            }
            $stride = intdiv($pw * $bits + 7, 8);
            $prev = array_fill(0, $stride, 0);
            for ($row = 0; $row < $ph; $row++) {
                if ($offset + 1 + $stride > strlen($raw)) {
                    return null;
                }
                $filter = ord($raw[$offset]);
                $line = array_values(unpack('C*', substr($raw, $offset + 1, $stride)));
                $offset += 1 + $stride;
                $line = self::unfilter($filter, $line, $prev, $bpp);
                $prev = $line;
                $y = $y0 + $row * $dy;
                if (!isset($yMap[$y])) {
                    continue;
                }
                for ($i = 0; $i < $pw; $i++) {
                    $x = $x0 + $i * $dx;
                    if (!isset($xMap[$x])) {
                        continue;
                    }
                    $s = [];
                    for ($c = 0; $c < $channels; $c++) {
                        $n = $i * $channels + $c;
                        if ($depth === 8) {
                            $s[] = $line[$n];
                        } elseif ($depth === 16) {
                            $s[] = ($line[$n * 2] << 8) | $line[$n * 2 + 1];
                        } else {
                            $bit = $n * $depth;
                            $s[] = ($line[$bit >> 3] >> (8 - $depth - ($bit & 7))) & $maxSample;
                        }
                    }
                    $to8 = static fn (int $v): int => $depth === 8 ? $v : ($depth === 16 ? $v >> 8 : intdiv($v * 255, $maxSample));
                    $a = 255;
                    if ($color === 3) {
                        $p = $s[0] * 3;
                        $r = isset($palette[$p]) ? ord($palette[$p]) : 0;
                        $g = isset($palette[$p + 1]) ? ord($palette[$p + 1]) : 0;
                        $b = isset($palette[$p + 2]) ? ord($palette[$p + 2]) : 0;
                        $a = isset($trns[$s[0]]) ? ord($trns[$s[0]]) : 255;
                    } elseif ($color === 0 || $color === 4) {
                        $r = $g = $b = $to8($s[0]);
                        $a = $color === 4 ? $to8($s[1]) : ($key === $s ? 0 : 255);
                    } else {
                        $r = $to8($s[0]);
                        $g = $to8($s[1]);
                        $b = $to8($s[2]);
                        $a = $color === 6 ? $to8($s[3]) : ($key === $s ? 0 : 255);
                    }
                    if ($a < 255) {
                        $r = intdiv($r * $a, 255);
                        $g = intdiv($g * $a, 255);
                        $b = intdiv($b * $a, 255);
                    }
                    $px = (($r >> 3) << 11) | (($g >> 2) << 5) | ($b >> 3);
                    foreach ($yMap[$y] as $oy) {
                        foreach ($xMap[$x] as $ox) {
                            $out[$oy * $ow + $ox] = $px;
                        }
                    }
                }
            }
        }

        return ['w' => $ow, 'h' => $oh, 'pixels' => pack('v*', ...$out)];
    }

    /**
     * Full-size RGBA bytes, including alpha. Used when GD is missing.
     *
     * @return array{w: int, h: int, rgba: string}|null
     */
    public static function rgba(string $png): ?array
    {
        if (!str_starts_with($png, "\x89PNG\r\n\x1a\n") || !function_exists('gzuncompress')) {
            return null;
        }
        $len = strlen($png);
        $pos = 8;
        $ihdr = null;
        $palette = '';
        $trns = '';
        $idat = '';
        while ($pos + 8 <= $len) {
            $size = unpack('N', substr($png, $pos, 4))[1];
            $type = substr($png, $pos + 4, 4);
            if ($pos + 12 + $size > $len) {
                return null;
            }
            $data = substr($png, $pos + 8, $size);
            $pos += 12 + $size;
            if ($type === 'IHDR') {
                $ihdr = unpack('Nw/Nh/Cdepth/Ccolor/Ccomp/Cfilter/Cinterlace', $data);
            } elseif ($type === 'PLTE') {
                $palette = $data;
            } elseif ($type === 'tRNS') {
                $trns = $data;
            } elseif ($type === 'IDAT') {
                $idat .= $data;
            } elseif ($type === 'IEND') {
                break;
            }
        }
        if ($ihdr === null || $idat === '') {
            return null;
        }
        $w = (int) $ihdr['w'];
        $h = (int) $ihdr['h'];
        $depth = (int) $ihdr['depth'];
        $color = (int) $ihdr['color'];
        $channels = [0 => 1, 2 => 3, 3 => 1, 4 => 2, 6 => 4][$color] ?? 0;
        if ($w < 1 || $h < 1 || $w * $h > self::MAX_PIXELS || $channels === 0 || !in_array($depth, [1, 2, 4, 8, 16], true)) {
            return null;
        }
        $raw = @gzuncompress($idat, self::MAX_PIXELS * 8 + 65536);
        if (!is_string($raw)) {
            return null;
        }

        $out = str_repeat("\0", $w * $h * 4);
        $bits = $channels * $depth;
        $bpp = max(1, intdiv($bits, 8));
        $maxSample = (1 << $depth) - 1;
        $passes = $ihdr['interlace'] === 1
            ? [[0, 0, 8, 8], [4, 0, 8, 8], [0, 4, 4, 8], [2, 0, 4, 4], [0, 2, 2, 4], [1, 0, 2, 2], [0, 1, 1, 2]]
            : [[0, 0, 1, 1]];
        $key = null;
        if ($color === 0 && strlen($trns) >= 2) {
            $key = [unpack('n', $trns)[1]];
        } elseif ($color === 2 && strlen($trns) >= 6) {
            $key = array_values(unpack('n3', $trns));
        }

        $offset = 0;
        foreach ($passes as [$x0, $y0, $dx, $dy]) {
            $pw = intdiv($w - $x0 + $dx - 1, $dx);
            $ph = intdiv($h - $y0 + $dy - 1, $dy);
            if ($pw <= 0 || $ph <= 0) {
                continue;
            }
            $stride = intdiv($pw * $bits + 7, 8);
            $prev = array_fill(0, $stride, 0);
            for ($row = 0; $row < $ph; $row++) {
                if ($offset + 1 + $stride > strlen($raw)) {
                    return null;
                }
                $filter = ord($raw[$offset]);
                $line = array_values(unpack('C*', substr($raw, $offset + 1, $stride)));
                $offset += 1 + $stride;
                $line = self::unfilter($filter, $line, $prev, $bpp);
                $prev = $line;
                $y = $y0 + $row * $dy;
                if ($y < 0 || $y >= $h) {
                    continue;
                }
                for ($i = 0; $i < $pw; $i++) {
                    $x = $x0 + $i * $dx;
                    if ($x < 0 || $x >= $w) {
                        continue;
                    }
                    $s = [];
                    for ($c = 0; $c < $channels; $c++) {
                        $n = $i * $channels + $c;
                        if ($depth === 8) {
                            $s[] = $line[$n];
                        } elseif ($depth === 16) {
                            $s[] = ($line[$n * 2] << 8) | $line[$n * 2 + 1];
                        } else {
                            $bit = $n * $depth;
                            $s[] = ($line[$bit >> 3] >> (8 - $depth - ($bit & 7))) & $maxSample;
                        }
                    }
                    $to8 = static fn (int $v): int => $depth === 8 ? $v : ($depth === 16 ? $v >> 8 : intdiv($v * 255, $maxSample));
                    $a = 255;
                    if ($color === 3) {
                        $p = $s[0] * 3;
                        $r = isset($palette[$p]) ? ord($palette[$p]) : 0;
                        $g = isset($palette[$p + 1]) ? ord($palette[$p + 1]) : 0;
                        $b = isset($palette[$p + 2]) ? ord($palette[$p + 2]) : 0;
                        $a = isset($trns[$s[0]]) ? ord($trns[$s[0]]) : 255;
                    } elseif ($color === 0 || $color === 4) {
                        $r = $g = $b = $to8($s[0]);
                        $a = $color === 4 ? $to8($s[1]) : ($key === $s ? 0 : 255);
                    } else {
                        $r = $to8($s[0]);
                        $g = $to8($s[1]);
                        $b = $to8($s[2]);
                        $a = $color === 6 ? $to8($s[3]) : ($key === $s ? 0 : 255);
                    }
                    $at = ($y * $w + $x) * 4;
                    $out[$at] = chr($r);
                    $out[$at + 1] = chr($g);
                    $out[$at + 2] = chr($b);
                    $out[$at + 3] = chr($a);
                }
            }
        }

        return ['w' => $w, 'h' => $h, 'rgba' => $out];
    }

    /**
     * @param list<int> $line
     * @param list<int> $prev
     * @return list<int>
     */
    private static function unfilter(int $filter, array $line, array $prev, int $bpp): array
    {
        $n = count($line);
        switch ($filter) {
            case 1:
                for ($i = $bpp; $i < $n; $i++) {
                    $line[$i] = ($line[$i] + $line[$i - $bpp]) & 0xFF;
                }
                break;
            case 2:
                for ($i = 0; $i < $n; $i++) {
                    $line[$i] = ($line[$i] + $prev[$i]) & 0xFF;
                }
                break;
            case 3:
                for ($i = 0; $i < $n; $i++) {
                    $left = $i >= $bpp ? $line[$i - $bpp] : 0;
                    $line[$i] = ($line[$i] + (($left + $prev[$i]) >> 1)) & 0xFF;
                }
                break;
            case 4:
                for ($i = 0; $i < $n; $i++) {
                    $a = $i >= $bpp ? $line[$i - $bpp] : 0;
                    $b = $prev[$i];
                    $c = $i >= $bpp ? $prev[$i - $bpp] : 0;
                    $p = $a + $b - $c;
                    $pa = abs($p - $a);
                    $pb = abs($p - $b);
                    $pc = abs($p - $c);
                    $pred = ($pa <= $pb && $pa <= $pc) ? $a : ($pb <= $pc ? $b : $c);
                    $line[$i] = ($line[$i] + $pred) & 0xFF;
                }
                break;
        }

        return $line;
    }
}

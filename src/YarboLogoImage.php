<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Measure an uploaded companion logo and rewrite it for the screens that draw it.
 *
 * E-paper lock screens scale a square PNG up to about 240 px, and Paper Colour
 * stretches that square into a 140 px header and a 180 px lock logo. Round draws
 * the lock logo up to 200×108 and keeps transparency.
 */
final class YarboLogoImage
{
    public const PAPER_EDGE = 240;
    public const PAPER_MARGIN = 8;
    public const ROUND_MAX_W = 200;
    public const ROUND_MAX_H = 108;
    private const MAX_EDGE = 4096;
    private const ALPHA_CUTOFF = 16;
    private const WHITE_CUTOFF = 248;

    /**
     * @return array{
     *   ok: bool,
     *   error?: string,
     *   source_width?: int,
     *   source_height?: int,
     *   source_bytes?: int,
     *   content_width?: int,
     *   content_height?: int,
     *   paper_png?: string,
     *   round_png?: string,
     *   paper_width?: int,
     *   paper_height?: int,
     *   paper_bytes?: int,
     *   round_width?: int,
     *   round_height?: int,
     *   round_bytes?: int
     * }
     */
    public static function prepare(string $raw): array
    {
        $decoded = self::decode($raw);
        if ($decoded === null) {
            if (!function_exists('imagecreatefromstring') && !str_starts_with($raw, "\x89PNG\r\n\x1a\n")) {
                return ['ok' => false, 'error' => 'This PHP has no GD. Upload a PNG.'];
            }

            return ['ok' => false, 'error' => 'Use a PNG or JPEG image.'];
        }

        $paperBox = self::contentBox($decoded['rgba'], $decoded['w'], $decoded['h'], true);
        $roundBox = self::contentBox($decoded['rgba'], $decoded['w'], $decoded['h'], !self::hasTransparency($decoded['rgba']));
        $paper = self::paperPng($decoded, $paperBox);
        $round = self::roundPng($decoded, $roundBox);
        if ($paper === null || $round === null) {
            return ['ok' => false, 'error' => 'Could not resize the logo.'];
        }

        return [
            'ok' => true,
            'source_width' => $decoded['w'],
            'source_height' => $decoded['h'],
            'source_bytes' => strlen($raw),
            'content_width' => $paperBox['w'],
            'content_height' => $paperBox['h'],
            'paper_png' => $paper['png'],
            'round_png' => $round['png'],
            'paper_width' => $paper['w'],
            'paper_height' => $paper['h'],
            'paper_bytes' => strlen($paper['png']),
            'round_width' => $round['w'],
            'round_height' => $round['h'],
            'round_bytes' => strlen($round['png']),
        ];
    }

    /**
     * @param array<string, mixed> $ready
     */
    public static function savedMessage(array $ready): string
    {
        $source = (int) ($ready['source_width'] ?? 0) . '×' . (int) ($ready['source_height'] ?? 0);
        $content = (int) ($ready['content_width'] ?? 0) . '×' . (int) ($ready['content_height'] ?? 0);
        $paper = (int) ($ready['paper_width'] ?? 0) . '×' . (int) ($ready['paper_height'] ?? 0);
        $round = (int) ($ready['round_width'] ?? 0) . '×' . (int) ($ready['round_height'] ?? 0);
        $from = self::kilobytes((int) ($ready['source_bytes'] ?? 0));
        $to = self::kilobytes((int) ($ready['paper_bytes'] ?? 0));

        return 'Logo saved. Upload ' . $source . ' (' . $from . '), artwork ' . $content
            . '. E-paper ' . $paper . ' (' . $to . '), Round ' . $round
            . '. The tablet picks it up on the next poll.';
    }

    /**
     * @return array{w: int, h: int, rgba: string}|null
     */
    private static function decode(string $raw): ?array
    {
        if (function_exists('imagecreatefromstring')) {
            $img = @imagecreatefromstring($raw);
            if ($img === false) {
                return null;
            }
            if (!imageistruecolor($img)) {
                imagepalettetotruecolor($img);
            }
            imagealphablending($img, false);
            imagesavealpha($img, true);
            $w = imagesx($img);
            $h = imagesy($img);
            if ($w < 1 || $h < 1 || $w > self::MAX_EDGE || $h > self::MAX_EDGE) {
                imagedestroy($img);

                return null;
            }
            $rgba = '';
            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    $c = imagecolorat($img, $x, $y);
                    $gdAlpha = ($c >> 24) & 0x7F;
                    $rgba .= chr(($c >> 16) & 0xFF) . chr(($c >> 8) & 0xFF) . chr($c & 0xFF)
                        . chr((int) round((127 - $gdAlpha) * 255 / 127));
                }
            }
            imagedestroy($img);

            return ['w' => $w, 'h' => $h, 'rgba' => $rgba];
        }

        $decoded = YarboPngPixels::rgba($raw);
        if ($decoded === null || $decoded['w'] > self::MAX_EDGE || $decoded['h'] > self::MAX_EDGE) {
            return null;
        }

        return $decoded;
    }

    private static function hasTransparency(string $rgba): bool
    {
        $len = strlen($rgba);
        for ($at = 3; $at < $len; $at += 4) {
            if (ord($rgba[$at]) < self::ALPHA_CUTOFF) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{x: int, y: int, w: int, h: int}
     */
    private static function contentBox(string $rgba, int $w, int $h, bool $trimWhite): array
    {
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if (self::isBackground($rgba, ($y * $w + $x) * 4, $trimWhite)) {
                    continue;
                }
                if ($x < $minX) {
                    $minX = $x;
                }
                if ($y < $minY) {
                    $minY = $y;
                }
                if ($x > $maxX) {
                    $maxX = $x;
                }
                if ($y > $maxY) {
                    $maxY = $y;
                }
            }
        }
        if ($maxX < $minX || $maxY < $minY) {
            return ['x' => 0, 'y' => 0, 'w' => $w, 'h' => $h];
        }

        return ['x' => $minX, 'y' => $minY, 'w' => $maxX - $minX + 1, 'h' => $maxY - $minY + 1];
    }

    private static function isBackground(string $rgba, int $at, bool $trimWhite): bool
    {
        $alpha = ord($rgba[$at + 3]);
        if ($alpha < self::ALPHA_CUTOFF) {
            return true;
        }
        if (!$trimWhite) {
            return false;
        }

        return ord($rgba[$at]) >= self::WHITE_CUTOFF
            && ord($rgba[$at + 1]) >= self::WHITE_CUTOFF
            && ord($rgba[$at + 2]) >= self::WHITE_CUTOFF;
    }

    /**
     * @param array{w: int, h: int, rgba: string} $decoded
     * @param array{x: int, y: int, w: int, h: int} $box
     * @return array{w: int, h: int, png: string}|null
     */
    private static function paperPng(array $decoded, array $box): ?array
    {
        $inner = self::PAPER_EDGE - 2 * self::PAPER_MARGIN;
        $scale = min($inner / $box['w'], $inner / $box['h']);
        $dw = max(1, (int) round($box['w'] * $scale));
        $dh = max(1, (int) round($box['h'] * $scale));
        $crop = self::crop($decoded['rgba'], $decoded['w'], $box);
        $scaled = self::scale($crop, $box['w'], $box['h'], $dw, $dh);
        $edge = self::PAPER_EDGE;
        $rgb = str_repeat("\xFF", $edge * $edge * 3);
        $ox = intdiv($edge - $dw, 2);
        $oy = intdiv($edge - $dh, 2);
        for ($y = 0; $y < $dh; $y++) {
            for ($x = 0; $x < $dw; $x++) {
                $src = ($y * $dw + $x) * 4;
                $alpha = ord($scaled[$src + 3]);
                $dst = (($oy + $y) * $edge + ($ox + $x)) * 3;
                for ($c = 0; $c < 3; $c++) {
                    $value = ord($scaled[$src + $c]);
                    $rgb[$dst + $c] = chr(intdiv($value * $alpha + 255 * (255 - $alpha), 255));
                }
            }
        }
        $png = self::encodePng($edge, $edge, $rgb, false);

        return $png === null ? null : ['w' => $edge, 'h' => $edge, 'png' => $png];
    }

    /**
     * @param array{w: int, h: int, rgba: string} $decoded
     * @param array{x: int, y: int, w: int, h: int} $box
     * @return array{w: int, h: int, png: string}|null
     */
    private static function roundPng(array $decoded, array $box): ?array
    {
        $scale = min(self::ROUND_MAX_W / $box['w'], self::ROUND_MAX_H / $box['h']);
        $dw = max(1, (int) round($box['w'] * $scale));
        $dh = max(1, (int) round($box['h'] * $scale));
        if ($dw > self::ROUND_MAX_W) {
            $dw = self::ROUND_MAX_W;
        }
        if ($dh > self::ROUND_MAX_H) {
            $dh = self::ROUND_MAX_H;
        }
        $crop = self::crop($decoded['rgba'], $decoded['w'], $box);
        $scaled = self::scale($crop, $box['w'], $box['h'], $dw, $dh);
        $png = self::encodePng($dw, $dh, $scaled, true);

        return $png === null ? null : ['w' => $dw, 'h' => $dh, 'png' => $png];
    }

    /**
     * @param array{x: int, y: int, w: int, h: int} $box
     */
    private static function crop(string $rgba, int $strideW, array $box): string
    {
        if ($box['x'] === 0 && $box['y'] === 0 && $box['w'] === $strideW && ($box['h'] * $strideW * 4) === strlen($rgba)) {
            return $rgba;
        }
        $out = '';
        for ($y = 0; $y < $box['h']; $y++) {
            $at = (($box['y'] + $y) * $strideW + $box['x']) * 4;
            $out .= substr($rgba, $at, $box['w'] * 4);
        }

        return $out;
    }

    private static function scale(string $rgba, int $sw, int $sh, int $dw, int $dh): string
    {
        if ($sw === $dw && $sh === $dh) {
            return $rgba;
        }
        $out = str_repeat("\0", $dw * $dh * 4);
        for ($y = 0; $y < $dh; $y++) {
            $fy = ($y + 0.5) * $sh / $dh - 0.5;
            $y0 = (int) floor($fy);
            $y1 = $y0 + 1;
            $wy = $fy - $y0;
            if ($y0 < 0) {
                $y0 = 0;
                $wy = 0.0;
            }
            if ($y1 >= $sh) {
                $y1 = $sh - 1;
            }
            if ($y0 >= $sh) {
                $y0 = $sh - 1;
            }
            for ($x = 0; $x < $dw; $x++) {
                $fx = ($x + 0.5) * $sw / $dw - 0.5;
                $x0 = (int) floor($fx);
                $x1 = $x0 + 1;
                $wx = $fx - $x0;
                if ($x0 < 0) {
                    $x0 = 0;
                    $wx = 0.0;
                }
                if ($x1 >= $sw) {
                    $x1 = $sw - 1;
                }
                if ($x0 >= $sw) {
                    $x0 = $sw - 1;
                }
                $dst = ($y * $dw + $x) * 4;
                for ($c = 0; $c < 4; $c++) {
                    $p00 = ord($rgba[($y0 * $sw + $x0) * 4 + $c]);
                    $p10 = ord($rgba[($y0 * $sw + $x1) * 4 + $c]);
                    $p01 = ord($rgba[($y1 * $sw + $x0) * 4 + $c]);
                    $p11 = ord($rgba[($y1 * $sw + $x1) * 4 + $c]);
                    $top = $p00 + ($p10 - $p00) * $wx;
                    $bot = $p01 + ($p11 - $p01) * $wx;
                    $out[$dst + $c] = chr((int) round($top + ($bot - $top) * $wy));
                }
            }
        }

        return $out;
    }

    private static function encodePng(int $w, int $h, string $pixels, bool $alpha): ?string
    {
        if (!function_exists('gzcompress') || $w < 1 || $h < 1) {
            return null;
        }
        $bpp = $alpha ? 4 : 3;
        if (strlen($pixels) !== $w * $h * $bpp) {
            return null;
        }
        $raw = '';
        $stride = $w * $bpp;
        for ($y = 0; $y < $h; $y++) {
            $raw .= "\0" . substr($pixels, $y * $stride, $stride);
        }
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));

        return "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, $alpha ? 6 : 2, 0, 0, 0))
            . $chunk('IDAT', gzcompress($raw, 6))
            . $chunk('IEND', '');
    }

    private static function kilobytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }

        return (string) (int) round($bytes / 1024) . ' KB';
    }
}

<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboLogoImage;
use Yarbo\YarboPaperDevice;
use Yarbo\YarboPngPixels;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

/** RGBA PNG with a coloured mark inset by $pad on every side. */
function logo_test_png(int $w, int $h, int $pad, int $r, int $g, int $b, bool $transparentPad): string
{
    $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    $rows = '';
    for ($y = 0; $y < $h; $y++) {
        $rows .= "\0";
        for ($x = 0; $x < $w; $x++) {
            $inside = $x >= $pad && $y >= $pad && $x < $w - $pad && $y < $h - $pad;
            if ($inside) {
                $rows .= chr($r) . chr($g) . chr($b) . "\xFF";
            } elseif ($transparentPad) {
                $rows .= "\x00\x00\x00\x00";
            } else {
                $rows .= "\xFF\xFF\xFF\xFF";
            }
        }
    }

    return "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 6, 0, 0, 0))
        . $chunk('IDAT', gzcompress($rows))
        . $chunk('IEND', '');
}

$png = logo_test_png(400, 200, 40, 20, 40, 180, true);
$ready = YarboLogoImage::prepare($png);
assert_true(($ready['ok'] ?? false) === true, 'prepare padded logo');
assert_true(($ready['source_width'] ?? 0) === 400 && ($ready['source_height'] ?? 0) === 200, 'source size');
assert_true(($ready['content_width'] ?? 0) === 320 && ($ready['content_height'] ?? 0) === 120, 'trimmed artwork size');
assert_true(($ready['paper_width'] ?? 0) === 240 && ($ready['paper_height'] ?? 0) === 240, 'paper display size');
assert_true(($ready['round_width'] ?? 0) === 200 && ($ready['round_height'] ?? 0) === 75, 'round display size');
assert_true(($ready['paper_bytes'] ?? 0) < strlen($png), 'paper file is smaller than the padded upload');

$paper = YarboPngPixels::rgba((string) $ready['paper_png']);
assert_true(is_array($paper) && $paper['w'] === 240 && $paper['h'] === 240, 'paper png decodes');
$edge = ord($paper['rgba'][0]) === 255 && ord($paper['rgba'][1]) === 255 && ord($paper['rgba'][2]) === 255;
$mid = (120 * 240 + 120) * 4;
$ink = ord($paper['rgba'][$mid + 2]) > 120 && ord($paper['rgba'][$mid]) < 80;
assert_true($edge && $ink, 'paper logo fills the square and keeps the mark');

$round = YarboPngPixels::rgba((string) $ready['round_png']);
assert_true(is_array($round) && $round['w'] === 200 && $round['h'] === 75, 'round png decodes');
assert_true(ord($round['rgba'][3]) > 200 && ord($round['rgba'][2]) > 120, 'round logo keeps the mark and drops the margin');

$again = YarboLogoImage::prepare((string) $ready['paper_png']);
assert_true(($again['paper_png'] ?? '') === ($ready['paper_png'] ?? 'x'), 'paper rewrite stays stable');
$roundAgain = YarboLogoImage::prepare((string) $ready['round_png']);
assert_true(($roundAgain['round_png'] ?? '') === ($ready['round_png'] ?? 'x'), 'round rewrite stays stable');

$small = logo_test_png(48, 48, 4, 180, 20, 20, false);
$smallReady = YarboLogoImage::prepare($small);
assert_true(($smallReady['ok'] ?? false) === true, 'small logo prepared');
assert_true(($smallReady['content_width'] ?? 0) === 40 && ($smallReady['round_height'] ?? 0) === 108, 'small logo scales up to the round lock');

$opaque = logo_test_png(800, 400, 160, 20, 40, 180, false);
$opaqueReady = YarboLogoImage::prepare($opaque);
assert_true(($opaqueReady['content_width'] ?? 0) === 480 && ($opaqueReady['content_height'] ?? 0) === 80, 'opaque white margins are measured');
assert_true(($opaqueReady['round_width'] ?? 0) === 200 && ($opaqueReady['round_height'] ?? 0) === 33, 'opaque logo is fitted for the round lock');

$root = sys_get_temp_dir() . '/yarbo-logo-' . bin2hex(random_bytes(3));
mkdir($root . '/data', 0775, true);
$device = new YarboPaperDevice($root);
$saved = $device->saveLogoBytes($png);
assert_true(($saved['ok'] ?? false) === true, 'logo saved');
assert_true(str_contains((string) ($saved['message'] ?? ''), '400×200'), 'save reports the upload size');
assert_true(str_contains((string) ($saved['message'] ?? ''), '240×240'), 'save reports the e-paper size');
$hash = $device->logoHash();
$device->prepareLogoForDevice();
assert_true($device->logoHash() === $hash, 'download rewrite does not change the saved logo');
$pixels = $device->roundLogoPixels();
$size = is_string($pixels) ? unpack('vw/vh', substr($pixels, 4, 4)) : ['w' => 0, 'h' => 0];
assert_true($size['w'] === 200 && $size['h'] === 75, 'round pixels match the fitted logo');

file_put_contents($device->logoPath(), logo_test_png(160, 160, 50, 20, 40, 180, false));
$before = $device->logoHash();
$device->prepareLogoForDevice();
assert_true($device->logoHash() !== $before, 'older square logo is rewritten for display');
$rewritten = YarboPngPixels::rgba((string) file_get_contents($device->logoPath()));
assert_true(is_array($rewritten) && $rewritten['w'] === 240 && $rewritten['h'] === 240, 'rewritten logo uses the display size');
$stable = $device->logoHash();
$device->prepareLogoForDevice();
assert_true($device->logoHash() === $stable, 'rewritten logo stays stable');

$device->clearLogo();
assert_true(!is_file($device->logoPath()) && !is_file($device->roundLogoPath()), 'clear removes optimised logos');

echo "ok\n";

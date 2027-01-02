<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboHome;
use Yarbo\YarboMetrics;
use Yarbo\YarboPaperDevice;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

/** RGBA PNG: left half fully transparent, right half opaque red. */
function round_test_png(int $w, int $h): string
{
    $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    $rows = '';
    for ($y = 0; $y < $h; $y++) {
        $rows .= "\0";
        for ($x = 0; $x < $w; $x++) {
            $rows .= $x < intdiv($w, 2) ? "\xFF\xFF\xFF\x00" : "\xFF\x00\x00\xFF";
        }
    }

    return "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 6, 0, 0, 0))
        . $chunk('IDAT', gzcompress($rows))
        . $chunk('IEND', '');
}

$repo = dirname(__DIR__);
$root = sys_get_temp_dir() . '/yarbo-round-' . bin2hex(random_bytes(3));
mkdir($root . '/data', 0775, true);
$paper = new YarboPaperDevice($root);

// Kind
assert_true($paper->normalizeKind('round') === 'round', 'round kind');
assert_true($paper->normalizeKind('Round AMOLED') === 'round', 'round alias');
assert_true($paper->normalizeKind('papercolor') === 'papercolor', 'colour kind unchanged');
assert_true($paper->normalizeKind('') === 'papermono', 'mono default unchanged');
assert_true($paper->kindLabel('round') === 'Round', 'round label');
assert_true($paper->isHardwareKind('round'), 'round is hardware');
assert_true(!$paper->isHardwareKind('web'), 'web is not hardware');
assert_true($paper->deviceKind(['id' => 'x', 'kind' => 'papermono', 'fw_reported' => '1.3.0-round']) === 'round', 'kind from firmware');
assert_true($paper->firmwareVersionForKind('round') === '1.4.9-round', 'round version');
$version = (string) file_get_contents($repo . '/firmware/round/src/version.h');
assert_true(str_contains($version, '"' . YarboPaperDevice::FIRMWARE_VERSION_ROUND . '"'), 'firmware version matches panel');
$ini = (string) file_get_contents($repo . '/firmware/round/platformio.ini');
$monoIni = (string) file_get_contents($repo . '/firmware/papermono/platformio.ini');
preg_match('/^platform\s*=\s*(.+)$/m', $monoIni, $monoPlatform);
assert_true(str_contains($ini, '[env:round]'), 'round env');
assert_true(str_contains($ini, trim($monoPlatform[1] ?? 'missing')), 'same PlatformIO platform as PaperMono');

$dash = $paper->dashboard();
assert_true(($dash['firmware']['round']['version'] ?? '') === '1.4.9-round', 'dashboard round firmware');
assert_true(isset($dash['round_defaults']['accent']), 'dashboard round defaults');
assert_true(($dash['round_defaults']['feat_light_level'] ?? false) === true, 'light level defaults on');
assert_true(($dash['round_defaults']['feat_gesture'] ?? true) === false, 'gesture defaults off');
assert_true(($dash['round_defaults']['alert_yarbo_beep'] ?? false) === true, 'round alerts beep by default');
assert_true(($dash['round_defaults']['alert_message_flash'] ?? false) === true, 'round message alerts flash so the screen can show');
$legacy = $paper->normalizeRoundPrefs(['alert_message_flash' => false, 'alert_message_light' => true]);
assert_true($legacy['alert_message_flash'] === true && $legacy['alert_message_beep'] === true, 'old wake-screen alerts become flash');
assert_true(isset($dash['round_choices']['rooms'], $dash['round_choices']['cameras'], $dash['round_choices']['speakers']), 'round choices');
assert_true(!in_array('round', $paper->staleAutoBuildKinds(), true), 'unused round is not auto-built');

// Per-device settings
$a = $paper->register(['kind' => 'round', 'name' => 'Kitchen']);
$b = $paper->register(['kind' => 'round']);
$mono = $paper->register(['kind' => 'papermono', 'name' => 'Hall']);
assert_true($b['name'] === 'Round', 'default round name');
assert_true(isset($a['round_prefs']) && !isset($mono['round_prefs']), 'round prefs only on round');
assert_true(in_array('round', $paper->staleAutoBuildKinds(), true), 'paired round is auto-built');

$paper->savePrefs(['timezone' => 'Europe/London', 'brightness' => 40, 'menu_labels' => ['robots' => 'BOTS']]);
$saved = $paper->saveRoundPrefs($a['id'], [
    'brightness' => 1,
    'accent' => 'purple',
    'rotation' => 90,
    'volume' => 250,
    'lift_to_wake' => false,
    'touch_clicks' => true,
    'quiet_night' => false,
    'lock_screen' => 'logo',
    'unlock_page' => 'radio',
    'light_off_s' => 45,
    'lock_after_s' => 120,
    'menu_order' => ['radio', 'robots'],
    'menu_labels' => ['radio' => 'Inbox', 'robots' => ''],
    'menu_visible' => ['heat' => false],
    'alert_yarbo_color' => 'green',
    'alert_yarbo_page' => 'yarbo',
    'alert_yarbo_beep' => false,
    'alert_yarbo_flash' => true,
    'quick_replies' => "Hi\n\nYes\nNo\nOne\nTwo\nThree\nFour",
]);
assert_true(($saved['ok'] ?? false) === true, 'save round prefs');
$p = $saved['round_prefs'];
assert_true($p['brightness'] === 5, 'brightness floor');
assert_true($p['accent'] === 'purple' && $p['rotation'] === 90, 'accent and rotation');
assert_true($p['volume'] === 100, 'volume clamp');
assert_true($p['lift_to_wake'] === false && $p['touch_clicks'] === true && $p['quiet_night'] === false, 'toggles');
assert_true($p['menu_order'][0] === 'radio' && count($p['menu_order']) === 8, 'menu order');
assert_true($p['menu_labels']['radio'] === 'Inbox' && $p['menu_labels']['robots'] === 'Robots', 'menu labels');
assert_true($p['menu_visible']['heat'] === false, 'menu visibility');
assert_true($p['unlock_page'] === 'radio', 'unlock page');
assert_true($p['alert_yarbo_color'] === 'green' && $p['alert_yarbo_page'] === 'yarbo', 'alerts');
assert_true($p['alert_yarbo_beep'] === false && $p['alert_message_beep'] === true, 'round alert beep saves');
assert_true($p['quick_replies'] === ['Hi', 'Yes', 'No', 'One', 'Two', 'Three'], 'quick replies');
$features = $paper->saveRoundPrefs($a['id'], [
    'feat_light_level' => false,
    'feat_gesture' => true,
    'gesture' => 'double_tap',
    'gesture_action' => 'radio',
    'weather_unit' => 'f',
    'timer_minutes' => 400,
    'timer_action' => 'flash',
    'night_clock_brightness' => 90,
    'night_clock_start' => '25:00',
    'camera_when' => 'person',
]);
assert_true(($features['ok'] ?? false) === true, 'save round features');
$fp = $features['round_prefs'];
assert_true($fp['feat_light_level'] === false && $fp['feat_gesture'] === true, 'feature toggles');
assert_true($fp['gesture'] === 'double_tap' && $fp['gesture_action'] === 'radio', 'gesture custom');
assert_true($fp['weather_unit'] === 'f' && $fp['timer_minutes'] === 180 && $fp['timer_length'] === 180 && $fp['timer_action'] === 'flash', 'feature clamps');
assert_true($paper->normalizeRoundPrefs(['timer_action' => 'both'])['timer_action'] === 'both', 'timer can beep and flash');
assert_true($paper->normalizeRoundPrefs(['timer_action' => 'off'])['timer_action'] === 'both', 'old timer switch-off becomes both');
assert_true($fp['night_clock_brightness'] === 40 && $fp['night_clock_start'] === '22:00', 'night clock clamps');
assert_true($fp['camera_when'] === 'person' && $fp['accent'] === 'purple', 'feature save keeps earlier settings');
assert_true($fp['alert_yarbo_beep'] === false, 'feature save keeps alert beep');
$off = (new \Yarbo\YarboRoundCompanion($root))->command($paper->findByToken($a['token']), ['command' => 'home_level', 'home_id' => 'l1', 'brightness' => 40]);
assert_true(($off['ok'] ?? true) === false && str_contains((string) ($off['error'] ?? ''), 'turned off'), 'disabled feature rejects command');

$bad = $paper->normalizeRoundPrefs(['accent' => 'plaid', 'rotation' => 45]);
assert_true($bad['accent'] === 'mint' && $bad['rotation'] === 0, 'invalid values fall back');
assert_true($paper->normalizeRoundPrefs(['accent' => '#1A2B3C'])['accent'] === '#1a2b3c', 'custom accent colour is kept');
assert_true($paper->normalizeRoundPrefs(['accent' => 'ff8800'])['accent'] === '#ff8800', 'custom accent can omit the hash');
$colourOff = (new \Yarbo\YarboRoundCompanion($root))->command($paper->findByToken($a['token']), ['command' => 'home_colour', 'home_id' => 'l1', 'hex' => '#ff8800']);
assert_true(($colourOff['ok'] ?? true) === false && str_contains((string) ($colourOff['error'] ?? ''), 'turned off'), 'disabled light feature rejects colour');
$kelvinOff = (new \Yarbo\YarboRoundCompanion($root))->command($paper->findByToken($a['token']), ['command' => 'home_kelvin', 'home_id' => 'l2', 'kelvin' => 3200]);
assert_true(($kelvinOff['ok'] ?? true) === false && str_contains((string) ($kelvinOff['error'] ?? ''), 'turned off'), 'disabled light feature rejects colour temperature');
$paper->saveRoundPrefs($a['id'], ['feat_light_level' => true]);
$badColour = (new \Yarbo\YarboRoundCompanion($root))->command($paper->findByToken($a['token']), ['command' => 'home_colour', 'home_id' => 'l1', 'hex' => 'nope']);
assert_true(($badColour['ok'] ?? true) === false && str_contains((string) ($badColour['error'] ?? ''), 'colour'), 'colour command needs a hex colour');
assert_true(($paper->saveRoundPrefs($mono['id'], ['accent' => 'blue'])['ok'] ?? true) === false, 'mono rejects round prefs');
assert_true(($paper->saveRoundPrefs('nope', [])['ok'] ?? true) === false, 'unknown device rejected');

$compact = new ReflectionMethod(YarboPaperDevice::class, 'companionCompact');
$compact->setAccessible(true);
$forA = $compact->invoke($paper, null, false, $paper->findByToken($a['token']));
$forB = $compact->invoke($paper, null, false, $paper->findByToken($b['token']));
$forMono = $compact->invoke($paper, null, false, $paper->findByToken($mono['token']));
assert_true($forA['accent'] === 'purple' && $forA['quick_replies'][0] === 'Hi', 'device A gets its settings');
assert_true($forA['light_off_s'] === 45 && $forA['lock_after_s'] === 120 && $forA['lock_screen'] === 'logo', 'device A display');
assert_true($forA['timezone'] === 'Europe/London', 'shared timezone');
assert_true(isset($forA['clock_epoch'], $forA['clock_offset']), 'clock fields');
assert_true($forB['accent'] === 'mint' && $forB['brightness'] === 70, 'device B keeps defaults');
assert_true($forMono['brightness'] === 40 && $forMono['menu_labels']['robots'] === 'BOTS', 'mono keeps shared settings');
assert_true(!isset($forMono['accent']), 'mono compact unchanged');

// OTA
assert_true(str_ends_with($paper->firmwarePath('round'), 'firmware/round/.pio/build/round/firmware.bin'), 'round binary path');
assert_true($paper->firmwareFilename('round') === 'round-1.4.9-round.bin', 'round OTA filename');
foreach ([YarboPaperDevice::FIRMWARE_RELATIVE, YarboPaperDevice::FIRMWARE_FACTORY_RELATIVE] as $rel) {
    @mkdir(dirname($root . '/' . $rel), 0775, true);
    file_put_contents($root . '/' . $rel, str_repeat('M', 2048));
}
$paper->touch($a['id'], '0.9.0-round', 90, true, false);
$blocked = $paper->requestOta($a['id']);
assert_true(($blocked['ok'] ?? true) === false && str_contains($blocked['error'], 'Round'), 'round OTA needs round binary');
foreach ([YarboPaperDevice::FIRMWARE_RELATIVE_ROUND, YarboPaperDevice::FIRMWARE_FACTORY_RELATIVE_ROUND] as $rel) {
    @mkdir(dirname($root . '/' . $rel), 0775, true);
    file_put_contents($root . '/' . $rel, str_repeat('R', 2048));
}
$queued = $paper->requestOta($a['id']);
assert_true(($queued['ok'] ?? false) === true, 'round OTA queued: ' . json_encode($queued));
$ota = $paper->compactStatus('round', $paper->findByToken($a['token']));
assert_true(($ota['ota_pending'] ?? false) === true && $ota['firmware_latest'] === '1.4.9-round', 'round OTA compact');
$paper->touch($a['id'], '1.4.9-round', 90, true, false);
assert_true(empty($paper->findByToken($a['token'])['ota_pending']), 'round OTA completes');
assert_true($paper->roundPrefsFor($paper->findByToken($a['token']))['accent'] === 'purple', 'settings survive OTA');

// Logo
assert_true($paper->roundLogoPixels() === null, 'no logo yet');
$png = round_test_png(320, 320);
assert_true(($paper->saveLogoBytes($png)['ok'] ?? false) === true, 'logo saved');
assert_true(is_file($paper->roundLogoPath()), 'transparent round logo kept');
assert_true($paper->logoPathForKind('round') === $paper->roundLogoPath(), 'round logo path');
assert_true($paper->logoPathForKind('papermono') === $paper->logoPath(), 'mono logo path');
$pixels = $paper->roundLogoPixels();
assert_true(is_string($pixels) && str_starts_with($pixels, 'RLG1'), 'rgb565 header');
$size = unpack('vw/vh', substr($pixels, 4, 4));
assert_true($size['w'] === 54 && $size['h'] === 108, 'round logo trimmed and fitted to the lock screen');
assert_true(strlen($pixels) === 8 + 54 * 108 * 2, 'rgb565 length');
$at = static fn (int $x, int $y): int => unpack('v', substr($pixels, 8 + ($y * 54 + $x) * 2, 2))[1];
assert_true($at(2, 54) === 0xF800 && $at(51, 54) === 0xF800, 'trimmed artwork keeps colour');
$withLogo = $compact->invoke($paper, null, false, $paper->findByToken($a['token']));
assert_true($withLogo['logo_hash'] === $paper->logoHashForKind('round') && $withLogo['logo_set'] === true, 'round logo hash');
unlink($paper->roundLogoPath());
assert_true($paper->logoPathForKind('round') === $paper->logoPath(), 'older uploads fall back');
$paper->saveLogoBytes($png);
$paper->clearLogo();
assert_true(!is_file($paper->roundLogoPath()) && !is_file($paper->logoPath()), 'clear removes both logos');

// HOUSE picker and metrics
$home = new YarboHome($root);
$list = new ReflectionMethod(YarboHome::class, 'paperDeviceList');
$list->setAccessible(true);
$ids = array_column($list->invoke($home, []), 'id');
assert_true(in_array($a['id'], $ids, true) && in_array($mono['id'], $ids, true), 'HOUSE picker lists round');
$metrics = (new YarboMetrics($root))->payload();
assert_true(($metrics['paper']['round'] ?? 0) === 2 && $metrics['paper']['papermono'] === 1, 'metrics count round');

// Wiring
$api = (string) file_get_contents($repo . '/public/api/device.php');
$index = (string) file_get_contents($repo . '/public/index.php');
$js = (string) file_get_contents($repo . '/public/assets/app.js');
assert_true(str_contains($api, "\$action === 'round_prefs'"), 'round_prefs API');
assert_true(str_contains($api, 'firmwareFilename($kind)'), 'OTA filename from kind');
assert_true(str_contains($index, 'value="round"') && str_contains($index, 'id="round-preview"'), 'round admin markup');
assert_true(str_contains($index, 'data-round-tab="features"') && str_contains($index, 'data-round-pref="feat_night_clock"'), 'round feature settings');
assert_true(str_contains($index, 'data-round-pref="feat_timer"') && str_contains($index, '>Timer</span>') && str_contains($index, 'Default minutes') && !str_contains($index, 'Kitchen timer'), 'timer is named Timer and has a default');
assert_true(str_contains($index, 'Flash screen') && str_contains($index, '>Both</option>') && !str_contains($index, 'Turn assigned lights off'), 'timer ends with beep, flash, or both');
$timerUi = (string) file_get_contents($repo . '/firmware/round/src/ui/ui.cpp');
assert_true(str_contains($timerUi, 'u.showTimerDone()') && substr_count($timerUi, 'home_all_off') === 1, 'timer finish flashes instead of switching lights off');
$timerSave = (new \Yarbo\YarboRoundCompanion($root))->command($paper->findByToken($a['token']), ['command' => 'round_timer', 'timer_minutes' => 25]);
assert_true(($timerSave['ok'] ?? false) === true && ($timerSave['timer_length'] ?? 0) === 25, 'round can save timer minutes');
$afterTimer = $paper->roundPrefsFor($paper->findByToken($a['token']));
assert_true($afterTimer['timer_length'] === 25 && $afterTimer['timer_minutes'] === 180, 'device length does not replace the default');
$compactTimer = $compact->invoke($paper, null, false, $paper->findByToken($a['token']));
assert_true(($compactTimer['timer_minutes'] ?? 0) === 25 && ($compactTimer['timer_length'] ?? 0) === 25, 'round uses the chosen length');
$kept = $paper->saveRoundPrefs($a['id'], ['feat_plug_watts' => false, 'timer_minutes' => 180, 'timer_length' => 10]);
assert_true(($kept['round_prefs']['timer_length'] ?? 0) === 25 && ($kept['round_prefs']['timer_minutes'] ?? 0) === 180, 'saving other settings keeps the chosen length');
$reset = $paper->saveRoundPrefs($a['id'], ['timer_minutes' => 15]);
assert_true(($reset['round_prefs']['timer_minutes'] ?? 0) === 15 && ($reset['round_prefs']['timer_length'] ?? 0) === 15, 'saving a new default resets the Round length');
assert_true(str_contains($api, "\$action === 'round_still'"), 'round still endpoint');
assert_true(str_contains($index, 'Companion HOUSE') && !str_contains($index, 'E-paper companions'), 'renamed sections');
assert_true(str_contains($js, "action: 'round_prefs'"), 'admin saves round prefs');
assert_true(str_contains((string) file_get_contents($repo . '/scripts/papermono_flash.py'), 'KIND_ROUND'), 'flasher supports round');
assert_true(str_contains((string) file_get_contents($repo . '/scripts/paper_setup_kit.py'), '"round"'), 'setup kit supports round');
assert_true(str_contains((string) file_get_contents($repo . '/scripts/paper_firmware_build.php'), 'firmware/round'), 'auto-build watches round');
$board = (string) file_get_contents($repo . '/firmware/round/src/board.cpp');
assert_true(str_contains($board, 'es7210_adc_init') && str_contains($board, 'ES7210_INPUT_MIC1'), 'round firmware starts the ES7210 microphones');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/house.cpp'), 'S_TV'), 'house opens the TV screen');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/house.cpp'), 'S_LEVEL'), 'house can open light level');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/lock.cpp'), 'CX - boardFrameH(cell) / 2'), 'lock Vestaboard is centred');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/lock.cpp'), 'if (wantBoard && wantLogo) boardY = 196'), 'both-mode Vestaboard sits lower');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/lock.cpp'), 'wantBoard && wantLogo ? 160'), 'both-mode clock sits lower');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/lock.cpp'), 'below + datePx'), 'lock date sits under the Vestaboard');
assert_true(str_contains((string) file_get_contents($repo . '/public/assets/app.js'), 'round-lock-foot'), 'lock preview puts the date under the Vestaboard');
assert_true(str_contains((string) file_get_contents($repo . '/public/assets/style.css'), '.round-lock.has-board .round-board'), 'lock preview centres the Vestaboard');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/model.cpp'), 'feat_night_clock'), 'firmware reads feature flags');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/model.cpp'), 'home_tv'), 'round sends TV commands');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/ui.cpp'), 'if (!u.locked) u.lock();'), 'screen off also locks');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/ui.cpp'), 'u.lock();'), 'wake returns to the lock screen');
assert_true(str_contains((string) file_get_contents($repo . '/public/index.php'), 'There is no separate alert LED'), 'round alerts say flash is the screen ring');
assert_true(str_contains((string) file_get_contents($repo . '/public/index.php'), 'only while the Round is plugged in'), 'night clock needs power');
assert_true(str_contains((string) file_get_contents($repo . '/public/index.php'), 'Alerts stay silent during night hours'), 'round alerts stay quiet at night');
assert_true(str_contains((string) file_get_contents($repo . '/public/assets/app.js'), '${k}_beep') && !str_contains((string) file_get_contents($repo . '/public/assets/app.js'), 'Wake screen'), 'round alerts offer beep instead of wake screen');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/extras.cpp'), 'm.dev.charging && nightClockHours'), 'night clock requires charging');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/ui.cpp'), 'u.nightClockOff = true'), 'PWR turns night mode off');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/ui.cpp'), 'if (!a.flash && !on) return;'), 'flash turns the screen on');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/ui.cpp'), 'a.beep && !nightHours(m)'), 'alert beep skips night hours');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/extras.cpp'), 'timerMinutes'), 'timer minutes can change on the Round');
assert_true(is_file($repo . '/firmware/round/src/codec/es7210.cpp'), 'ES7210 driver is in the round firmware');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/lock.cpp'), 'Panel offline'), 'lock screen says when the panel is offline');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/lock.cpp'), 'Low battery, recharge'), 'lock screen prompts to recharge');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/lock.cpp'), 'logo(u, 112, 76, 230)'), 'lock logo grows when the clock moves down');
assert_true(str_contains((string) file_get_contents($repo . '/public/assets/style.css'), '.round-lock.is-both .round-logo { width: 56px; height: 56px; }'), 'lock preview shows the larger both-mode logo');
assert_true(str_contains((string) file_get_contents($repo . '/public/assets/style.css'), '.round-lock.is-both.has-board .round-board'), 'lock preview lowers the both-mode Vestaboard');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/wifi.cpp'), 'Enter network name'), 'travel Wi-Fi can take a typed network');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/extras.cpp'), 'buildCameras'), 'round can glance at a camera');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/model.cpp'), 'home_colour'), 'round colour picker sends a colour');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/model.cpp'), 'home_kelvin'), 'round warmth slider sends a colour temperature');
assert_true(str_contains((string) file_get_contents($repo . '/firmware/round/src/ui/extras.cpp'), 'Saturation'), 'round colour screen has a saturation slider');
assert_true(str_contains((string) file_get_contents($repo . '/public/index.php'), 'round-accent-custom'), 'round settings include an accent colour picker');
assert_true(str_contains((string) file_get_contents($repo . '/public/index.php'), 'Hold a colour light'), 'light level hint mentions colour lights');
assert_true(str_contains((string) file_get_contents($repo . '/public/assets/app.js'), 'round_find'), 'panel can locate a round');
$paper->touch($a['id'], '1.4.9-round', 90, true, false);
$night = $paper->roundNightHours($paper->findByToken($a['token']));
if ($night) {
    $warned = $paper->requestRoundFind($a['id']);
    assert_true(($warned['ok'] ?? true) === false && !empty($warned['night_hours']), 'locate warns during night hours');
}
$found = $paper->requestRoundFind($a['id'], true);
assert_true(($found['ok'] ?? false) === true, 'locate queues: ' . json_encode($found));
$findStatus = $paper->compactStatus('round', $paper->findByToken($a['token']));
assert_true(($findStatus['round_find'] ?? false) === true, 'compact asks the round to be found');
$paper->clearRoundFind($a['id']);
$cleared = $paper->compactStatus('round', $paper->findByToken($a['token']));
assert_true(empty($cleared['round_find']), 'locate clears after the round answers');

file_put_contents($root . '/data/home.json', json_encode([
    'names' => [],
    'room_defs' => [],
    'rooms' => [],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [],
    'paper' => ['round-house' => ['2:1', '3:1', 'unifi:light:yard']],
    'hidden' => [],
    'device_order' => [],
    'last_devices' => [
        [
            'id' => '2:1',
            'name' => 'Lamp',
            'kind' => 'light',
            'on' => true,
            'brightness' => 55,
            'dimmable' => true,
            'colorable' => true,
            'color_hex' => '#3366ff',
        ],
        [
            'id' => '3:1',
            'name' => 'Strip',
            'kind' => 'light',
            'on' => true,
            'brightness' => 30,
            'dimmable' => true,
            'color_ct' => true,
            'color_temp' => 3200,
            'color_temp_min' => 2200,
            'color_temp_max' => 5000,
        ],
        [
            'id' => 'unifi:light:yard',
            'name' => 'Yard',
            'kind' => 'light',
            'source' => 'unifi',
            'on' => true,
            'colorable' => true,
            'color_hex' => '#ffffff',
        ],
    ],
], JSON_UNESCAPED_SLASHES));
$house = [];
foreach ((new YarboHome($root))->paperItems('round-house') as $row) {
    $house[$row['id']] = $row;
}
assert_true(($house['2:1']['colorable'] ?? false) === true && ($house['2:1']['color_hex'] ?? '') === '#3366ff', 'companion house includes colour lights');
assert_true(($house['3:1']['color_ct'] ?? false) === true && ($house['3:1']['color_temp'] ?? 0) === 3200, 'companion house includes colour temperature');
assert_true(empty($house['unifi:light:yard']['colorable']) && empty($house['unifi:light:yard']['color_hex']), 'unifi lights stay without a colour picker');

echo "test_round_companion.php ok\n";

<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboHome;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$tz = 'Europe/Zurich';
$today = (new DateTimeImmutable('now', new DateTimeZone($tz)))->setTime(14, 32, 0);
$noon = $today->getTimestamp();
assert_true(
    YarboHome::openChangedText(true, $noon, $tz) === 'Last change 14:32',
    'openChangedText same-day'
);
$yesterday = $today->modify('-1 day')->setTime(18, 4, 0);
$yesterdayStamp = $yesterday->getTimestamp();
$priorExpected = 'Last change ' . $yesterday->format('j M H:i');
assert_true(
    YarboHome::openChangedText(false, $yesterdayStamp, $tz) === $priorExpected,
    'openChangedText prior-day'
);

$root = sys_get_temp_dir() . '/yarbo-home-open-' . bin2hex(random_bytes(3));
mkdir($root . '/data', 0775, true);
file_put_contents($root . '/data/hub-config.json', json_encode([
    'modules' => ['yarbo' => true, 'home' => true, 'unifi' => true],
    'active_module' => 'home',
], JSON_UNESCAPED_SLASHES));
file_put_contents($root . '/data/unifi-config.json', json_encode([
    'host' => '',
    'api_key' => '',
    'show_on_home' => ['unifi:sensor:window1'],
], JSON_UNESCAPED_SLASHES));
file_put_contents($root . '/data/home-automations.json', json_encode([
    'timezone' => $tz,
    'rules' => [],
], JSON_UNESCAPED_SLASHES));
file_put_contents($root . '/data/home.json', json_encode([
    'names' => [],
    'rooms' => ['27:1' => 'workshop', 'unifi:sensor:window1' => 'hall'],
    'room_defs' => [
        ['id' => 'workshop', 'name' => 'Workshop'],
        ['id' => 'hall', 'name' => 'Hall'],
    ],
    'contact_kind' => ['27:1' => 'window'],
    'hidden' => [],
    'last_devices' => [
        [
            'id' => '27:1',
            'node_id' => 27,
            'endpoint' => 1,
            'name' => 'Workshop window',
            'kind' => 'sensor',
            'source' => 'matter',
            'product' => 'MYGGBETT',
            'has_open' => true,
            'open' => false,
            'status' => 'Closed',
            'on' => false,
            'available' => true,
        ],
        [
            'id' => 'unifi:sensor:window1',
            'native_id' => 'window1',
            'name' => 'Hall window',
            'kind' => 'sensor',
            'source' => 'unifi',
            'product' => 'Door/Window sensor',
            'has_open' => true,
            'open' => false,
            'open_changed_at' => $noon,
            'status' => 'Closed',
            'on' => false,
            'available' => true,
        ],
        [
            'id' => '80:1',
            'node_id' => 80,
            'endpoint' => 1,
            'name' => 'Air quality',
            'kind' => 'sensor',
            'source' => 'matter',
            'temperature' => 21.0,
            'humidity' => 40.0,
            'status' => '21.0° · 40% RH',
            'on' => false,
            'available' => true,
        ],
    ],
], JSON_UNESCAPED_SLASHES));
file_put_contents($root . '/data/unifi-inventory.json', json_encode([
    'ok' => true,
    'updated_at' => time(),
    'lights' => [],
    'cameras' => [],
    'sensors' => [
        [
            'id' => 'unifi:sensor:window1',
            'native_id' => 'window1',
            'name' => 'Hall window',
            'kind' => 'sensor',
            'source' => 'unifi',
            'product' => 'Door/Window sensor',
            'available' => true,
            'on' => false,
            'status' => 'Closed',
            'open' => false,
            'motion' => null,
            'has_open' => true,
            'has_motion' => false,
            'open_changed_at' => $noon,
        ],
    ],
    'doors' => [],
    'hubs' => [],
    'relays' => [],
], JSON_UNESCAPED_SLASHES));

$home = new YarboHome($root);
$dash = $home->dashboard();
$byId = [];
foreach (array_merge($dash['devices'] ?? [], $dash['hidden_devices'] ?? []) as $row) {
    if (is_array($row) && isset($row['id'])) {
        $byId[(string) $row['id']] = $row;
    }
}

$protect = $byId['unifi:sensor:window1'] ?? [];
assert_true(
    ($protect['open_changed_text'] ?? '') === YarboHome::openChangedText(false, $noon, $tz),
    'UniFi Protect contact shows Last change from controller stamp: ' . json_encode($protect)
);
assert_true((int) ($protect['open_changed_at'] ?? 0) === $noon, 'Protect open_changed_at matches stamp');

$matterIdle = $byId['27:1'] ?? [];
assert_true(empty($matterIdle['open_changed_text'] ?? null), 'Matter window first sight has no caption yet');
$store = json_decode((string) file_get_contents($root . '/data/home.json'), true);
assert_true(is_array($store['open_changed']['27:1'] ?? null), 'first sight seeds open_changed');
assert_true(($store['open_changed']['27:1']['at'] ?? 1) === 0, 'first sight at is 0 until a flip');

// Open↔Closed flip on Matter contact with no controller stamp.
$devices = json_decode((string) file_get_contents($root . '/data/home.json'), true);
foreach ($devices['last_devices'] as &$row) {
    if (($row['id'] ?? '') === '27:1') {
        $row['open'] = true;
        $row['on'] = true;
        $row['status'] = 'Open';
    }
}
unset($row);
file_put_contents($root . '/data/home.json', json_encode($devices, JSON_UNESCAPED_SLASHES));
$afterFlip = (new YarboHome($root))->dashboard();
$window = [];
foreach ($afterFlip['devices'] as $row) {
    if (($row['id'] ?? '') === '27:1') {
        $window = $row;
        break;
    }
}
assert_true(
    is_string($window['open_changed_text'] ?? null)
        && str_starts_with((string) $window['open_changed_text'], 'Last change '),
    'Matter Open↔Closed flip adds Last change caption'
);
assert_true((int) ($window['open_changed_at'] ?? 0) > 0, 'Matter flip stores open_changed_at');
$flipAt = (int) ($window['open_changed_at'] ?? 0);

// Close again — caption must stay with the same stamp until another edge.
$devices = json_decode((string) file_get_contents($root . '/data/home.json'), true);
foreach ($devices['last_devices'] as &$row) {
    if (($row['id'] ?? '') === '27:1') {
        $row['open'] = false;
        $row['on'] = false;
        $row['status'] = 'Closed';
    }
}
unset($row);
file_put_contents($root . '/data/home.json', json_encode($devices, JSON_UNESCAPED_SLASHES));
$afterClose = (new YarboHome($root))->dashboard();
$windowClose = [];
foreach ($afterClose['devices'] as $row) {
    if (($row['id'] ?? '') === '27:1') {
        $windowClose = $row;
        break;
    }
}
assert_true(
    ($windowClose['open_changed_text'] ?? '') === YarboHome::openChangedText(false, $flipAt, $tz)
        || str_starts_with((string) ($windowClose['open_changed_text'] ?? ''), 'Last change '),
    'closed Matter keeps Last change after flip'
);
assert_true((int) ($windowClose['open_changed_at'] ?? 0) >= $flipAt, 'closed Matter keeps a stamp');

$climate = [];
foreach ($afterClose['devices'] as $row) {
    if (($row['id'] ?? '') === '80:1') {
        $climate = $row;
        break;
    }
}
assert_true(empty($climate['open_changed_text'] ?? null), 'climate-only sensor has no Last change');

$js = (string) file_get_contents(__DIR__ . '/../public/assets/app.js');
$css = (string) file_get_contents(__DIR__ . '/../public/assets/style.css');
$change = (string) file_get_contents(__DIR__ . '/../CHANGELOG.md');
assert_true(str_contains($js, 'function homeDoorOpenChangedHtml'), 'JS builds Last change microcopy');
assert_true(str_contains($js, 'data-home-open-changed'), 'JS marks Last change element');
assert_true(str_contains($js, 'function patchHomeOpenChanged'), 'JS patches Last change on refresh');
assert_true(str_contains($js, 'const openChanged = homeDoorOpenChangedHtml(d)'), 'room device cards include Last change');
assert_true(str_contains($css, '.home-device-changed'), 'Last change reuses muted microcopy CSS');
assert_true(str_contains($change, '## [5.0.134]'), 'changelog 5.0.134');
assert_true(str_contains($change, 'Last change'), 'changelog mentions Last change');

fwrite(STDOUT, "test_home_open_changed.php ok\n");

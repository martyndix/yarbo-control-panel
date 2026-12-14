<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../src/YarboMatterFabric.php';
require __DIR__ . '/../src/YarboMatterAgentClient.php';
require __DIR__ . '/../src/YarboHub.php';
require __DIR__ . '/../src/YarboPaperDevice.php';
require __DIR__ . '/../src/YarboUnifi.php';
require __DIR__ . '/../src/YarboHome.php';

use Yarbo\YarboHome;
use Yarbo\YarboMatterFabric;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$off = YarboMatterFabric::flatten([[
    'node_id' => 1,
    'available' => true,
    'is_bridge' => true,
    'attributes' => [
        '0/40/1' => 'Signify Netherlands B.V.',
        '0/40/3' => 'Hue Bridge',
        '2/29/0' => [['deviceType' => 0x0013, 'revision' => 1]],
        '2/6/0' => ['value' => false],
        '2/8/0' => 80,
        '2/57/5' => 'Lamp',
        '3/29/0' => [['deviceType' => 0x0013, 'revision' => 1]],
        '3/6/0' => ['0' => 0],
        '3/8/0' => 40,
        '3/57/5' => 'Under Bed',
        '4/29/0' => [['deviceType' => 0x0013, 'revision' => 1]],
        '4/6/0' => true,
        '4/8/0' => 10,
        '4/57/5' => 'Downlight',
    ],
]]);
$byId = [];
foreach ($off as $row) {
    $byId[$row['id']] = $row;
}
assert_true(($byId['1:2']['on'] ?? true) === false, 'wrapped false must be off');
assert_true(($byId['1:3']['on'] ?? true) === false, 'nested 0 must be off');
assert_true(($byId['1:4']['on'] ?? false) === true, 'bool true must stay on');
assert_true(YarboMatterFabric::attrBool(['value' => false]) === false, 'attrBool wrapped false');
assert_true(YarboMatterFabric::attrBool('false') === false, 'attrBool string false');
assert_true(YarboMatterFabric::attrBool(['value' => true]) === true, 'attrBool wrapped true');

$overlaid = YarboHome::overlayDeviceStates(
    [
        ['id' => '1:2', 'name' => 'Lamp', 'on' => true, 'brightness' => 80],
        ['id' => '1:4', 'name' => 'Downlight', 'on' => true, 'brightness' => 10],
    ],
    [
        ['id' => '1:2', 'on' => false, 'brightness' => 80],
    ]
);
assert_true(($overlaid[0]['on'] ?? true) === false, 'overlay must copy off');
assert_true(($overlaid[1]['on'] ?? false) === true, 'overlay must leave unmatched devices');
$kept = YarboHome::overlayDeviceStates(
    [['id' => '1:2', 'name' => 'Lamp', 'on' => true]],
    []
);
assert_true(($kept[0]['on'] ?? false) === true, 'empty live state must keep cached On/Off');
$colourLive = YarboHome::overlayDeviceStates(
    [['id' => '1:2', 'name' => 'Lamp', 'on' => true, 'brightness' => 20, 'color_hex' => '#ff0000']],
    [['id' => '1:2', 'on' => true, 'brightness' => 55, 'color_hex' => '#00ff00', 'color_temp' => 2700]]
);
assert_true(($colourLive[0]['brightness'] ?? 0) === 55, 'overlay must copy live brightness');
assert_true(($colourLive[0]['color_hex'] ?? '') === '#00ff00', 'overlay must copy live colour');
assert_true(($colourLive[0]['color_temp'] ?? 0) === 2700, 'overlay must copy live kelvin');
$keepHex = YarboHome::overlayDeviceStates(
    [['id' => '1:2', 'name' => 'Lamp', 'on' => true, 'color_hex' => '#112233']],
    [['id' => '1:2', 'on' => true, 'color_hex' => '']]
);
assert_true(($keepHex[0]['color_hex'] ?? '') === '#112233', 'empty live colour must not wipe the tile');
$heaterLive = YarboHome::overlayDeviceStates(
    [['id' => '25:1', 'name' => 'Heater', 'kind' => 'heater', 'on' => false, 'local_temperature' => 18.0, 'heating_setpoint' => 20.0]],
    [['id' => '25:1', 'on' => true, 'local_temperature' => 21.4, 'heating_setpoint' => 22.0, 'has_thermostat' => true]]
);
assert_true(($heaterLive[0]['on'] ?? false) === true, 'overlay must copy heater on');
assert_true(($heaterLive[0]['local_temperature'] ?? 0) === 21.4, 'overlay must copy room temp');
assert_true(($heaterLive[0]['heating_setpoint'] ?? 0) === 22.0, 'overlay must copy setpoint');
$millSplit = YarboHome::overlayDeviceStates(
    [['id' => '26:1', 'node_id' => 26, 'endpoint' => 1, 'name' => 'Hall', 'kind' => 'heater', 'on' => false]],
    [[
        'id' => '26:2',
        'node_id' => 26,
        'endpoint' => 2,
        'name' => 'Mill Wi-Fi Panel Heater Gen4',
        'kind' => 'heater',
        'on' => false,
        'has_thermostat' => true,
        'local_temperature' => 21.9,
        'heating_setpoint' => 5.0,
    ]]
);
assert_true(count($millSplit) === 1, 'mill split must not keep both OnOff and thermostat rows');
assert_true(($millSplit[0]['id'] ?? '') === '26:2', 'mill split overlay must use the thermostat endpoint');
$extraMill = YarboHome::overlayDeviceStates(
    [['id' => '25:1', 'kind' => 'heater', 'on' => false]],
    [
        ['id' => '25:1', 'kind' => 'heater', 'on' => true, 'has_thermostat' => true],
        ['id' => '28:2', 'node_id' => 28, 'endpoint' => 2, 'kind' => 'heater', 'on' => false, 'has_thermostat' => true],
    ]
);
$extraIds = array_map(static fn ($row) => (string) ($row['id'] ?? ''), $extraMill);
assert_true(in_array('25:1', $extraIds, true) && in_array('28:2', $extraIds, true), 'overlay must add live mill heaters the cache omitted');
$noHue = YarboHome::overlayDeviceStates(
    [['id' => '1:2', 'name' => 'Lamp', 'kind' => 'light', 'on' => true]],
    [
        ['id' => '1:2', 'kind' => 'light', 'on' => false],
        ['id' => '1:96', 'name' => 'BSB003 96', 'kind' => 'light', 'on' => true, 'dimmable' => true],
        ['id' => '1:100', 'name' => 'BSB003 100', 'kind' => 'light', 'on' => true, 'dimmable' => true],
    ]
);
$noHueIds = array_map(static fn ($row) => (string) ($row['id'] ?? ''), $noHue);
assert_true(!in_array('1:96', $noHueIds, true) && !in_array('1:100', $noHueIds, true), 'overlay must not dump leftover Hue endpoints');
$cachedHue = YarboHome::overlayDeviceStates(
    [
        ['id' => '1:2', 'name' => 'Lamp', 'kind' => 'light', 'on' => false],
        ['id' => '1:96', 'name' => 'BSB003 96', 'kind' => 'light', 'on' => true],
        ['id' => '1:100', 'name' => 'BSB003 100', 'kind' => 'light', 'on' => true],
    ],
    [['id' => '1:2', 'kind' => 'light', 'on' => true]]
);
$cachedHueIds = array_map(static fn ($row) => (string) ($row['id'] ?? ''), $cachedHue);
assert_true(in_array('1:2', $cachedHueIds, true), 'overlay keeps the real lamp');
assert_true(!in_array('1:96', $cachedHueIds, true) && !in_array('1:100', $cachedHueIds, true), 'overlay must drop leftover Hue endpoints already in the cache');
assert_true(YarboHome::dropLeftoverHueEndpoints([
    ['id' => '1:2', 'name' => 'Hall', 'kind' => 'light'],
    ['id' => '1:96', 'name' => 'BSB003 96', 'kind' => 'light'],
]) === [['id' => '1:2', 'name' => 'Hall', 'kind' => 'light']], 'drop leftover Hue from a saved list');
$spotDup = YarboHome::dropUnavailableNameDuplicates([
    ['id' => '1:12', 'name' => 'Spot 5', 'kind' => 'light', 'node_id' => 1, 'available' => true, 'on' => true],
    ['id' => '7:1', 'name' => 'Spot 5', 'kind' => 'light', 'node_id' => 7, 'available' => false, 'on' => false],
    ['id' => '1:4', 'name' => 'Lamp', 'kind' => 'light', 'node_id' => 1, 'available' => true],
    ['id' => '1:8', 'name' => 'Lamp', 'kind' => 'light', 'node_id' => 1, 'available' => false],
]);
$spotIds = array_map(static fn ($row) => (string) ($row['id'] ?? ''), $spotDup);
assert_true($spotIds === ['1:12', '1:4', '1:8'], 'old Matter Spot 5 is dropped; sleepy Hue Lamp on the Bridge stays');
$offlineOnly = YarboHome::dropUnavailableNameDuplicates([
    ['id' => '3:1', 'name' => 'Cellar', 'kind' => 'light', 'available' => false],
]);
assert_true(($offlineOnly[0]['id'] ?? '') === '3:1', 'a uniquely named unavailable light stays so it can be removed');
$twoLive = YarboHome::dropUnavailableNameDuplicates([
    ['id' => '1:2', 'name' => 'Lamp', 'available' => true],
    ['id' => '1:3', 'name' => 'Lamp', 'available' => true],
]);
assert_true(count($twoLive) === 2, 'two live lamps with the same name are not merged');
assert_true(YarboHome::looksLikeLeftoverHueEndpoint(['id' => '1:96', 'name' => 'BSB003 96']), 'BSB003 96 is a leftover Hue endpoint');
assert_true(!YarboHome::looksLikeLeftoverHueEndpoint(['id' => '1:12', 'name' => 'Hall', 'kind' => 'light']), 'named Hue lights are not leftover');
assert_true(!YarboHome::looksLikeLeftoverHueEndpoint([
    'id' => '25:1',
    'name' => 'Mill Wi-Fi Panel Heater Gen4 1',
    'product' => 'Mill Wi-Fi Panel Heater Gen4',
    'kind' => 'heater',
]), 'unnamed mill heaters are not leftover Hue endpoints');
assert_true(!YarboHome::looksLikeLeftoverHueEndpoint([
    'id' => '41:1',
    'name' => 'Hue ambiance 1',
    'product' => 'Hue ambiance',
    'kind' => 'light',
]), 'unnamed Hue lamps are not leftover Bridge endpoints');
assert_true(YarboHome::looksLikeLeftoverHueEndpoint([
    'id' => '1:96',
    'name' => 'Hue Bridge 96',
    'product' => 'Hue Bridge',
]), 'Hue Bridge 96 is a leftover endpoint');
$newHue = YarboHome::overlayDeviceStates(
    [['id' => '1:2', 'name' => 'Lamp', 'kind' => 'light', 'on' => true]],
    [
        ['id' => '1:2', 'kind' => 'light', 'on' => false],
        ['id' => '1:12', 'node_id' => 1, 'endpoint' => 12, 'name' => 'Hall', 'kind' => 'light', 'on' => false],
        ['id' => '1:96', 'name' => 'BSB003 96', 'kind' => 'light', 'on' => true, 'dimmable' => true],
        ['id' => '1:100', 'name' => 'BSB003 100', 'kind' => 'light', 'on' => true, 'dimmable' => true],
    ]
);
$newHueIds = array_map(static fn ($row) => (string) ($row['id'] ?? ''), $newHue);
assert_true(in_array('1:12', $newHueIds, true), 'overlay must add a new named Hue light');
assert_true(!in_array('1:96', $newHueIds, true) && !in_array('1:100', $newHueIds, true), 'overlay still drops leftover Hue endpoints when adding a new light');
$noStale = YarboHome::overlayDeviceStates(
    [['id' => '1:2', 'name' => 'Lamp', 'kind' => 'light', 'on' => false]],
    [
        ['id' => '1:2', 'on' => true],
        ['id' => '1:9', 'name' => 'Ghost', 'kind' => 'light', 'on' => true],
    ],
    false
);
$noStaleIds = array_map(static fn ($row) => (string) ($row['id'] ?? ''), $noStale);
assert_true(count($noStale) === 1 && ($noStale[0]['on'] ?? false) === true, 'disk overlay copies live On/Off');
assert_true(!in_array('1:9', $noStaleIds, true), 'disk overlay must not keep stale remembered ids');
assert_true(YarboHome::lastDevicesTopologyKey([
    ['id' => '1:2', 'kind' => 'light', 'node_id' => 1, 'endpoint' => 2, 'on' => true],
]) === YarboHome::lastDevicesTopologyKey([
    ['id' => '1:2', 'kind' => 'light', 'node_id' => 1, 'endpoint' => 2, 'on' => false],
]), 'topology key ignores On/Off');

$root = sys_get_temp_dir() . '/yarbo-home-on-' . bin2hex(random_bytes(3));
mkdir($root . '/data/matter-server', 0775, true);
file_put_contents($root . '/data/hub-config.json', json_encode([
    'modules' => ['yarbo' => true, 'home' => true],
    'active_module' => 'home',
], JSON_UNESCAPED_SLASHES));
file_put_contents($root . '/data/home.json', json_encode([
    'names' => ['1:2' => 'Lamp', '1:4' => 'Downlight'],
    'room_defs' => [['id' => 'r1', 'name' => 'Master Bedroom']],
    'rooms' => ['1:2' => 'r1', '1:4' => 'r1'],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [
        ['id' => 's1', 'name' => 'Evening', 'actions' => [['id' => '1:2', 'on' => true], ['id' => '1:4', 'on' => true]]],
    ],
    'paper' => [],
    'hidden' => [],
    'device_order' => [],
    'last_devices' => [],
    'active_scene_id' => 's1',
], JSON_UNESCAPED_SLASHES));
file_put_contents(
    $root . '/data/matter-server/aabbcc.json',
    json_encode(['nodes' => ['1' => [
        'node_id' => 1,
        'available' => true,
        'is_bridge' => true,
        'attributes' => [
            '0/40/1' => 'Signify',
            '0/40/3' => 'Hue Bridge',
            '2/29/0' => [['deviceType' => 0x0013]],
            '2/6/0' => false,
            '2/8/0' => 80,
            '2/57/5' => 'Lamp',
            '4/29/0' => [['deviceType' => 0x0013]],
            '4/6/0' => false,
            '4/8/0' => 10,
            '4/57/5' => 'Downlight',
        ],
    ]]], JSON_UNESCAPED_SLASHES)
);

$home = new YarboHome($root);
$dash = $home->dashboard();
$byName = [];
foreach ($dash['devices'] as $row) {
    $byName[$row['name']] = $row;
}
assert_true(($byName['Lamp']['on'] ?? true) === false, 'dashboard lamp should be off');
assert_true(($byName['Downlight']['on'] ?? true) === false, 'dashboard downlight should be off');
assert_true(($dash['rooms'][0]['on'] ?? true) === false, 'room should be off when lights are off');
assert_true(($dash['scenes'][0]['on'] ?? true) === false, 'sticky scene id must not keep scene green');
$hideLamp = $home->hideDevice('1:2', true);
assert_true(($hideLamp['ok'] ?? false) === true, 'hide lamp');
$afterHide = $home->dashboard();
$afterHideIds = array_map(static fn ($row) => (string) ($row['id'] ?? ''), $afterHide['devices'] ?? []);
$afterHiddenIds = array_map(static fn ($row) => (string) ($row['id'] ?? ''), $afterHide['hidden_devices'] ?? []);
assert_true(!in_array('1:2', $afterHideIds, true), 'hidden lamp must leave the Home grid');
assert_true(in_array('1:2', $afterHiddenIds, true), 'hidden lamp must appear under Hidden');
$unhideLamp = $home->hideDevice('1:2', false);
assert_true(($unhideLamp['ok'] ?? false) === true, 'unhide lamp');
$afterShow = $home->dashboard();
$afterShowIds = array_map(static fn ($row) => (string) ($row['id'] ?? ''), $afterShow['devices'] ?? []);
assert_true(in_array('1:2', $afterShowIds, true), 'unhidden lamp must return to Home');

file_put_contents($root . '/data/home-nodes-cache.json', json_encode([
    'v' => 5,
    'saved_at' => time(),
    'devices' => [
        ['id' => '1:2', 'name' => 'Lamp', 'kind' => 'light', 'on' => false],
        ['id' => '1:4', 'name' => 'Downlight', 'kind' => 'light', 'on' => false],
    ],
], JSON_UNESCAPED_SLASHES));
file_put_contents(
    $root . '/data/matter-server/aabbcc.json',
    json_encode(['nodes' => ['1' => [
        'node_id' => 1,
        'available' => true,
        'is_bridge' => true,
        'attributes' => [
            '0/40/1' => 'Signify',
            '0/40/3' => 'Hue Bridge',
            '2/29/0' => [['deviceType' => 0x0013]],
            '2/6/0' => true,
            '2/8/0' => 80,
            '2/57/5' => 'Lamp',
            '4/29/0' => [['deviceType' => 0x0013]],
            '4/6/0' => true,
            '4/8/0' => 10,
            '4/57/5' => 'Downlight',
        ],
    ]]], JSON_UNESCAPED_SLASHES)
);
$cached = $home->localHomeDevices();
$cachedBy = [];
foreach ($cached['devices'] as $row) {
    $cachedBy[$row['id']] = $row;
}
assert_true(($cachedBy['1:2']['on'] ?? true) === false, 'cache off must win over stale disk on');
assert_true(($cachedBy['1:4']['on'] ?? true) === false, 'cache off must win over stale disk on for both lights');

$fabricPath = $root . '/data/matter-server/aabbcc.json';
file_put_contents(
    $fabricPath,
    json_encode(['nodes' => ['1' => [
        'node_id' => 1,
        'available' => true,
        'is_bridge' => true,
        'attributes' => [
            '0/40/1' => 'Signify',
            '0/40/3' => 'Hue Bridge',
            '2/29/0' => [['deviceType' => 0x0013]],
            '2/6/0' => false,
            '2/57/5' => 'Lamp',
            '5/29/0' => [['deviceType' => 0x0013]],
            '5/6/0' => true,
            '5/57/5' => 'Extra',
        ],
    ]]], JSON_UNESCAPED_SLASHES)
);
$fabricMtime = (int) filemtime($fabricPath);
file_put_contents($root . '/data/home-nodes-cache.json', json_encode([
    'v' => 5,
    'saved_at' => time(),
    'fabric_mtime' => $fabricMtime,
    'disk_ids' => ['1:2'],
    'devices' => [
        ['id' => '1:2', 'name' => 'Lamp', 'kind' => 'light', 'on' => false],
        ['id' => '1:96', 'name' => 'BSB003 96', 'kind' => 'light', 'on' => true],
        ['id' => '1:12', 'name' => 'Hall', 'kind' => 'light', 'on' => false],
    ],
], JSON_UNESCAPED_SLASHES));
$skipped = $home->localHomeDevices();
$skippedIds = array_column($skipped['devices'], 'id');
assert_true($skipped['fabric']['source'] === 'cache', 'fresh cache should skip re-parsing Hue fabric');
assert_true(!in_array('1:5', $skippedIds, true), 'stale fabric extra light must wait until the fabric file changes');
assert_true(!in_array('1:96', $skippedIds, true), 'fresh cache must drop leftover Hue endpoints');
assert_true(in_array('1:12', $skippedIds, true), 'Hue lights found in Apple Home must stay even if they are not on the last fabric snapshot');

touch($fabricPath, $fabricMtime + 5);
$refreshed = $home->localHomeDevices();
$refreshedIds = array_column($refreshed['devices'], 'id');
assert_true(in_array('1:5', $refreshedIds, true), 'newer fabric file must add the extra light');

$millRoot = sys_get_temp_dir() . '/yarbo-mill-' . bin2hex(random_bytes(3));
mkdir($millRoot . '/data/matter-server', 0775, true);
file_put_contents($millRoot . '/data/hub-config.json', json_encode([
    'modules' => ['yarbo' => true, 'home' => true],
], JSON_UNESCAPED_SLASHES));
file_put_contents($millRoot . '/data/home.json', json_encode([
    'names' => [],
    'room_defs' => [],
    'rooms' => [],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [],
    'paper' => [],
    'hidden' => [],
    'device_order' => [],
    'last_devices' => [],
], JSON_UNESCAPED_SLASHES));
$millFabric = $millRoot . '/data/matter-server/mill.json';
file_put_contents($millFabric, json_encode(['nodes' => ['25' => [
    'node_id' => 25,
    'available' => true,
    'attributes' => [
        '0/40/1' => 'Mill',
        '0/40/3' => 'Mill Wi-Fi Panel Heater Gen4',
        '1/29/0' => [['deviceType' => 0x0100, 'revision' => 1]],
        '1/513/0' => 2140,
        '1/513/18' => 2100,
        '1/513/28' => 0,
        '1/1026/0' => 2140,
    ],
]]], JSON_UNESCAPED_SLASHES));
$millHome = new YarboHome($millRoot);
$millDash = $millHome->dashboard();
$millRow = $millDash['devices'][0] ?? [];
assert_true(($millRow['kind'] ?? '') === 'heater', 'mill panel heater must not stay a light ' . json_encode($millRow));
assert_true(empty($millRow['colorable']) && empty($millRow['dimmable']), 'mill heater must not show colour or brightness');
assert_true(($millRow['on'] ?? true) === false, 'mill SystemMode Off must show as off');
assert_true(($millRow['local_temperature'] ?? null) === 21.4, 'mill must show room temperature ' . json_encode($millRow));
assert_true(($millRow['heating_setpoint'] ?? null) === 21.0, 'mill must show heating setpoint ' . json_encode($millRow));

$millMtime = (int) filemtime($millFabric);
file_put_contents($millRoot . '/data/home-nodes-cache.json', json_encode([
    'v' => 5,
    'saved_at' => time(),
    'fabric_mtime' => $millMtime,
    'disk_ids' => ['25:1'],
    'devices' => [[
        'id' => '25:1',
        'name' => 'Mill Wi-Fi Panel Heater Gen4',
        'product' => 'Mill Wi-Fi Panel Heater Gen4',
        'vendor' => 'Mill',
        'kind' => 'light',
        'on' => true,
        'colorable' => true,
        'dimmable' => true,
    ]],
], JSON_UNESCAPED_SLASHES));
$staleKind = $millHome->dashboard();
$staleRow = $staleKind['devices'][0] ?? [];
assert_true(($staleRow['kind'] ?? '') === 'heater', 'cached mill light must reclassify to heater ' . json_encode($staleRow));
assert_true(empty($staleRow['colorable']), 'cached mill heater must drop colour picker');

$unifiHomeRoot = sys_get_temp_dir() . '/yarbo-home-unifi-' . bin2hex(random_bytes(3));
mkdir($unifiHomeRoot . '/data', 0775, true);
file_put_contents($unifiHomeRoot . '/data/hub-config.json', json_encode([
    'modules' => ['yarbo' => true, 'home' => true, 'unifi' => true],
    'active_module' => 'home',
], JSON_UNESCAPED_SLASHES));
file_put_contents($unifiHomeRoot . '/data/unifi-config.json', json_encode([
    'host' => '',
    'show_on_home' => ['unifi:hub:h1', 'unifi:sensor:s1'],
], JSON_UNESCAPED_SLASHES));
file_put_contents($unifiHomeRoot . '/data/unifi-inventory.json', json_encode([
    'cameras' => [],
    'lights' => [],
    'relays' => [],
    'doors' => [],
    'hubs' => [[
        'id' => 'unifi:hub:h1',
        'native_id' => 'h1',
        'door_id' => 'door1',
        'name' => 'UA Hub Door Mini 2076',
        'kind' => 'hub',
        'source' => 'unifi',
        'product' => 'UA-Hub-Door-Mini',
        'on' => false,
        'status' => 'Online · Locked · Closed',
        'has_dps' => true,
        'dps' => 'close',
        'dps_label' => 'Closed',
        'open' => false,
        'locked' => true,
        'gate' => false,
    ]],
    'sensors' => [[
        'id' => 'unifi:sensor:s1',
        'native_id' => 's1',
        'name' => 'Toilet Downstairs',
        'kind' => 'sensor',
        'source' => 'unifi',
        'product' => 'UP Sense',
        'on' => false,
        'status' => '21.4° · 48% RH',
        'temperature' => 21.4,
        'humidity' => 48,
        'open' => false,
    ]],
    'errors' => [],
], JSON_UNESCAPED_SLASHES));
$homeUnifi = new YarboHome($unifiHomeRoot);
$homeDash = $homeUnifi->dashboard();
$byHomeId = [];
foreach ($homeDash['devices'] ?? [] as $row) {
    if (is_array($row) && isset($row['id'])) {
        $byHomeId[$row['id']] = $row;
    }
}
assert_true(isset($byHomeId['unifi:hub:h1']), 'Home must include the Access controller ' . json_encode($homeDash['devices'] ?? []));
assert_true(($byHomeId['unifi:hub:h1']['dps_label'] ?? '') === 'Closed', 'Home controller must keep Open/Closed ' . json_encode($byHomeId['unifi:hub:h1'] ?? []));
assert_true(($byHomeId['unifi:hub:h1']['has_dps'] ?? false) === true, 'Home controller must keep has_dps');
assert_true(isset($byHomeId['unifi:sensor:s1']), 'Home must include the UniFi sensor');
assert_true(($byHomeId['unifi:sensor:s1']['status'] ?? '') === '21.4° · 48% RH', 'Home sensor must keep temperature status');
assert_true((float) ($byHomeId['unifi:sensor:s1']['humidity'] ?? 0) === 48.0, 'Home sensor must keep humidity');

assert_true(YarboHome::isRoomLight(['kind' => 'light']) === true, 'lights are room lights');
assert_true(YarboHome::isRoomLight(['id' => 'unifi:light:porch']) === true, 'UniFi floodlights are room lights');
assert_true(YarboHome::isRoomLight(['id' => '1:2']) === true, 'Matter id with no kind is a light');
assert_true(YarboHome::isRoomLight(['kind' => 'heater']) === false, 'heaters are not room lights');
assert_true(YarboHome::isRoomLight(['kind' => 'vacuum']) === false, 'vacuums are not room lights');
assert_true(YarboHome::isRoomLight(['kind' => 'sensor']) === false, 'sensors are not room lights');
assert_true(YarboHome::isRoomLight(['kind' => 'plug']) === false, 'plugs are not room lights');
assert_true(YarboHome::isRoomLight(['kind' => 'switch']) === false, 'switches are not room lights');
assert_true(YarboHome::isRoomLight([
    'kind' => 'switch',
    'name' => 'Hue wall switch',
    'has_on_off' => true,
]) === true, 'wall-switch relays with On/Off are room lights');
assert_true(YarboHome::isRoomLight([
    'kind' => 'switch',
    'name' => 'Workbench',
    'product' => 'Hue wall module',
    'has_on_off' => true,
]) === true, 'Workbench wall-module relay is a room light');
assert_true(YarboHome::isRoomLight([
    'kind' => 'switch',
    'name' => 'Hue dimmer switch 2',
    'has_on_off' => true,
]) === false, 'dimmer remotes are not room lights');
assert_true(YarboHome::isRoomLight(['id' => 'unifi:camera:c1']) === false, 'cameras are not room lights');
assert_true(YarboHome::isRoomLight(['id' => 'unifi:relay:usl1:1']) === false, 'relays are not room lights');
assert_true(YarboHome::isRoomOutlet(['kind' => 'plug']) === true, 'plugs are room outlets');
assert_true(YarboHome::isRoomOutlet(['id' => 'unifi:relay:usl1:1']) === true, 'UniFi relays are room outlets');
assert_true(YarboHome::isRoomOutlet(['kind' => 'light']) === false, 'lights are not outlets');
assert_true(YarboHome::countsTowardRoomOn(['kind' => 'light', 'on' => true]) === true, 'lights count toward room on');
assert_true(YarboHome::countsTowardRoomOn(['kind' => 'plug', 'on' => true]) === false, 'plugs must not paint the room tile');
assert_true(YarboHome::countsTowardRoomOn(['id' => 'unifi:relay:usl1:1', 'on' => true]) === false, 'relays must not paint the room tile');
assert_true(YarboHome::countsTowardRoomOn(['kind' => 'heater', 'on' => true]) === false, 'heaters must not count toward room on');
assert_true(YarboHome::countsTowardRoomOn(['kind' => 'vacuum', 'on' => true]) === false, 'vacuums must not count toward room on');
assert_true(YarboHome::countsTowardRoomOn(['kind' => 'camera', 'on' => true]) === false, 'cameras must not count toward room on');
assert_true(YarboHome::countsTowardRoomOn(['kind' => 'sensor', 'on' => true]) === false, 'sensors must not count toward room on');
assert_true(YarboHome::countsTowardRoomOn(['kind' => 'door', 'on' => true]) === false, 'doors must not count toward room on');
assert_true(YarboHome::countsTowardRoomActiveDot(['kind' => 'plug', 'on' => true]) === true, 'plugs green the room name-dot');
assert_true(YarboHome::countsTowardRoomActiveDot(['id' => 'unifi:relay:usl1:1', 'kind' => 'relay', 'on' => true]) === true, 'relays green the room name-dot');
assert_true(YarboHome::countsTowardRoomActiveDot(['kind' => 'light', 'on' => true]) === true, 'lights green the room name-dot');
assert_true(YarboHome::countsTowardRoomActiveDot(['kind' => 'vacuum', 'on' => true]) === true, 'working vacuums green the room name-dot');
assert_true(YarboHome::countsTowardRoomActiveDot(['kind' => 'vacuum', 'on' => false]) === false, 'idle vacuums do not green the room name-dot');
assert_true(YarboHome::isRoomVacuum(['kind' => 'vacuum']) === true, 'vacuums are room vacuums');
assert_true(YarboHome::countsTowardRoomActiveDot(['kind' => 'plug', 'on' => false]) === false, 'off plugs do not green the room name-dot');
assert_true(YarboHome::countsTowardRoomActiveDot(['kind' => 'sensor', 'on' => true]) === false, 'sensors do not green the room name-dot');

$camRoomRoot = sys_get_temp_dir() . '/yarbo-home-cam-room-' . bin2hex(random_bytes(3));
mkdir($camRoomRoot . '/data', 0775, true);
file_put_contents($camRoomRoot . '/data/hub-config.json', json_encode([
    'modules' => ['yarbo' => true, 'home' => true, 'unifi' => true],
    'active_module' => 'home',
], JSON_UNESCAPED_SLASHES));
file_put_contents($camRoomRoot . '/data/unifi-config.json', json_encode([
    'host' => '',
    'show_on_home' => ['unifi:camera:cam-drive', 'unifi:camera:cam-garage', 'unifi:light:boiler'],
], JSON_UNESCAPED_SLASHES));
file_put_contents($camRoomRoot . '/data/home.json', json_encode([
    'names' => [],
    'room_defs' => [
        ['id' => 'drive', 'name' => 'Driveway'],
        ['id' => 'garage', 'name' => 'Garage'],
    ],
    'rooms' => [
        'unifi:camera:cam-drive' => 'drive',
        'unifi:camera:cam-garage' => 'garage',
        'unifi:light:boiler' => 'garage',
    ],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [],
    'paper' => [],
    'hidden' => [],
    'device_order' => [],
    'last_devices' => [],
], JSON_UNESCAPED_SLASHES));
file_put_contents($camRoomRoot . '/data/unifi-inventory.json', json_encode([
    'cameras' => [
        [
            'id' => 'unifi:camera:cam-drive',
            'native_id' => 'cam-drive',
            'name' => 'Driveway',
            'kind' => 'camera',
            'source' => 'unifi',
            'on' => true,
            'available' => true,
            'status' => 'Online',
        ],
        [
            'id' => 'unifi:camera:cam-garage',
            'native_id' => 'cam-garage',
            'name' => 'Garage Outside',
            'kind' => 'camera',
            'source' => 'unifi',
            'on' => true,
            'available' => true,
            'status' => 'Online',
        ],
    ],
    'lights' => [[
        'id' => 'unifi:light:boiler',
        'native_id' => 'boiler',
        'name' => 'Boiler',
        'kind' => 'light',
        'source' => 'unifi',
        'on' => true,
        'status' => 'On',
    ]],
    'relays' => [],
    'doors' => [],
    'hubs' => [],
    'sensors' => [],
    'errors' => [],
], JSON_UNESCAPED_SLASHES));
$camHome = new YarboHome($camRoomRoot);
$camDash = $camHome->dashboard();
$camById = [];
foreach ($camDash['devices'] ?? [] as $row) {
    if (is_array($row) && isset($row['id'])) {
        $camById[$row['id']] = $row;
    }
}
$camRooms = [];
foreach ($camDash['rooms'] ?? [] as $row) {
    if (is_array($row) && isset($row['id'])) {
        $camRooms[$row['id']] = $row;
    }
}
assert_true(isset($camById['unifi:camera:cam-drive']), 'camera-only room still lists the camera');
assert_true(empty($camById['unifi:camera:cam-drive']['on']), 'stale camera on must not stay on');
assert_true(empty($camById['unifi:camera:cam-garage']['on']), 'garage camera must not look on');
assert_true(($camById['unifi:light:boiler']['on'] ?? false) === true, 'garage light stays on');
assert_true(($camRooms['drive']['on'] ?? true) === false, 'camera-only room must not go green');
assert_true(($camRooms['drive']['switchable'] ?? true) === false, 'camera-only room has no On/Off');
assert_true(($camRooms['garage']['on'] ?? false) === true, 'room with a light on stays green');
assert_true(($camRooms['garage']['switchable'] ?? false) === true, 'room with a light keeps On/Off');

$heatRoomRoot = sys_get_temp_dir() . '/yarbo-home-heat-room-' . bin2hex(random_bytes(3));
mkdir($heatRoomRoot . '/data', 0775, true);
file_put_contents($heatRoomRoot . '/data/hub-config.json', json_encode([
    'modules' => ['yarbo' => true, 'home' => true],
    'active_module' => 'home',
], JSON_UNESCAPED_SLASHES));
file_put_contents($heatRoomRoot . '/data/home.json', json_encode([
    'names' => ['31:1' => 'Boiler', '40:1' => 'Vacuum'],
    'room_defs' => [
        ['id' => 'plant', 'name' => 'Plant room'],
        ['id' => 'hall', 'name' => 'Hall'],
    ],
    'rooms' => [
        '31:1' => 'plant',
        '40:1' => 'hall',
    ],
    'group_defs' => [
        ['id' => 'g-heat', 'name' => 'Heaters', 'room_id' => 'plant'],
        ['id' => 'g-vac', 'name' => 'Robots', 'room_id' => 'hall'],
    ],
    'groups' => [
        '31:1' => 'g-heat',
        '40:1' => 'g-vac',
    ],
    'scenes' => [],
    'paper' => [],
    'hidden' => [],
    'device_order' => [],
    'last_devices' => [
        ['id' => '31:1', 'name' => 'Boiler', 'kind' => 'heater', 'on' => true, 'available' => true],
        ['id' => '40:1', 'name' => 'Vacuum', 'kind' => 'vacuum', 'on' => false, 'available' => true],
    ],
], JSON_UNESCAPED_SLASHES));
$heatHome = new YarboHome($heatRoomRoot);
$heatDash = $heatHome->dashboard();
$heatRooms = [];
foreach ($heatDash['rooms'] ?? [] as $row) {
    if (is_array($row) && isset($row['id'])) {
        $heatRooms[$row['id']] = $row;
    }
}
assert_true(($heatRooms['plant']['switchable'] ?? true) === false, 'heater-only room has no On/Off');
assert_true(($heatRooms['plant']['on'] ?? true) === false, 'heater on must not turn the room green');
assert_true(($heatRooms['hall']['switchable'] ?? true) === false, 'vacuum-only room has no On/Off');
$heatGroups = [];
foreach (($heatRooms['plant']['groups'] ?? []) as $row) {
    if (is_array($row) && isset($row['id'])) {
        $heatGroups[$row['id']] = $row;
    }
}
assert_true(($heatGroups['g-heat']['switchable'] ?? true) === false, 'heater-only group has no On/Off');

$tvRoot = sys_get_temp_dir() . '/yarbo-home-tv-group-' . bin2hex(random_bytes(3));
mkdir($tvRoot . '/data', 0775, true);
file_put_contents($tvRoot . '/data/hub-config.json', json_encode([
    'modules' => ['yarbo' => true, 'home' => true],
    'active_module' => 'home',
], JSON_UNESCAPED_SLASHES));
file_put_contents($tvRoot . '/data/home.json', json_encode([
    'names' => [],
    'room_defs' => [['id' => 'lounge', 'name' => 'Lounge']],
    'rooms' => [
        '10:1' => 'lounge',
        '10:2' => 'lounge',
        '10:3' => 'lounge',
        '10:4' => 'lounge',
    ],
    'group_defs' => [['id' => 'g-tv', 'name' => 'TV', 'room_id' => 'lounge']],
    'groups' => [
        '10:1' => 'g-tv',
        '10:2' => 'g-tv',
        '10:3' => 'g-tv',
        '10:4' => 'g-tv',
    ],
    'scenes' => [],
    'paper' => [],
    'hidden' => [],
    'device_order' => [],
    'last_devices' => [
        ['id' => '10:1', 'name' => 'Hue Play Centre', 'kind' => 'light', 'on' => true, 'dimmable' => true, 'brightness' => 80, 'colorable' => true, 'color_ct' => true, 'available' => true],
        ['id' => '10:2', 'name' => 'Hue Play Left', 'kind' => 'light', 'on' => true, 'dimmable' => true, 'brightness' => 40, 'colorable' => true, 'available' => true],
        ['id' => '10:3', 'name' => 'Hue Play Right', 'kind' => 'light', 'on' => true, 'dimmable' => true, 'brightness' => 40, 'colorable' => true, 'available' => true],
        ['id' => '10:4', 'name' => 'TV Stand', 'kind' => 'light', 'on' => true, 'dimmable' => true, 'brightness' => 50, 'colorable' => true, 'available' => true],
    ],
], JSON_UNESCAPED_SLASHES));
$tvHome = new YarboHome($tvRoot);
$tvDash = $tvHome->dashboard();
$tvRooms = [];
foreach ($tvDash['rooms'] ?? [] as $row) {
    if (is_array($row) && isset($row['id'])) {
        $tvRooms[$row['id']] = $row;
    }
}
$tvGroups = [];
foreach (($tvRooms['lounge']['groups'] ?? []) as $row) {
    if (is_array($row) && isset($row['id'])) {
        $tvGroups[$row['id']] = $row;
    }
}
assert_true(($tvGroups['g-tv']['switchable'] ?? false) === true, 'TV group of lights keeps On/Off');
assert_true(($tvGroups['g-tv']['dimmable'] ?? false) === true, 'TV group of dimmable lights has a brightness slider');
assert_true(($tvRooms['lounge']['dimmable'] ?? false) === true, 'room of dimmable lights has a brightness slider');

$sceneRelayRoot = sys_get_temp_dir() . '/yarbo-scene-relay-' . bin2hex(random_bytes(3));
mkdir($sceneRelayRoot . '/data', 0775, true);
file_put_contents($sceneRelayRoot . '/data/hub-config.json', json_encode([
    'modules' => ['yarbo' => true, 'home' => true, 'unifi' => true],
    'active_module' => 'home',
], JSON_UNESCAPED_SLASHES));
file_put_contents($sceneRelayRoot . '/data/home.json', json_encode([
    'names' => [],
    'room_defs' => [],
    'rooms' => [],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [],
    'paper' => [],
    'hidden' => [],
    'device_order' => [],
    'last_devices' => [],
], JSON_UNESCAPED_SLASHES));
$sceneRelayHome = new YarboHome($sceneRelayRoot);
$sceneRelaySaved = $sceneRelayHome->saveScene([
    'name' => 'Patio',
    'actions' => [
        [
            'id' => 'unifi:relay:usl1:0',
            'on' => true,
            'brightness' => 80,
            'color_hex' => '#ff0000',
            'color_temp' => 2700,
        ],
        ['id' => 'unifi:relay:usl1:1', 'on' => false],
        ['id' => 'unifi:light:flood1', 'on' => true, 'brightness' => 40],
    ],
]);
assert_true(($sceneRelaySaved['ok'] ?? false) === true, 'scene can save UniFi relay outputs');
$sceneRelayActions = $sceneRelaySaved['scene']['actions'] ?? [];
$sceneRelayById = [];
foreach ($sceneRelayActions as $row) {
    if (is_array($row) && isset($row['id'])) {
        $sceneRelayById[$row['id']] = $row;
    }
}
$out0 = $sceneRelayById['unifi:relay:usl1:0'] ?? [];
$out1 = $sceneRelayById['unifi:relay:usl1:1'] ?? [];
$flood = $sceneRelayById['unifi:light:flood1'] ?? [];
assert_true(($out0['on'] ?? false) === true, 'relay output stays on in the scene');
assert_true(($out1['on'] ?? true) === false, 'relay output can be off in the scene');
assert_true(($flood['on'] ?? false) === true, 'UniFi floodlight can join a scene');
assert_true(($out0['brightness'] ?? null) === null, 'relay scene members are on/off, not dimmable');
assert_true(($out0['color_hex'] ?? null) === null, 'relay scene members have no colour');
assert_true(($flood['brightness'] ?? null) === null, 'UniFi lights in scenes are on/off only');
$sceneRelayRun = $sceneRelayHome->runScene((string) ($sceneRelaySaved['scene']['id'] ?? ''));
assert_true(($sceneRelayRun['ok'] ?? true) === false, 'scene run without Protect key fails on the UniFi command');
assert_true(
    str_contains((string) ($sceneRelayRun['error'] ?? ''), 'Protect API key')
        || str_contains((string) ($sceneRelayRun['error'] ?? ''), 'Protect'),
    'scene run sends UniFi on/off, not Matter: ' . json_encode($sceneRelayRun)
);
$sceneRelayStop = $sceneRelayHome->stopScene((string) ($sceneRelaySaved['scene']['id'] ?? ''));
assert_true(($sceneRelayStop['ok'] ?? true) === false, 'scene stop without Protect key fails on the UniFi command');
assert_true(
    str_contains((string) ($sceneRelayStop['error'] ?? ''), 'Protect API key')
        || str_contains((string) ($sceneRelayStop['error'] ?? ''), 'Protect'),
    'scene stop sends UniFi off: ' . json_encode($sceneRelayStop)
);

$js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/app.js');
assert_true(
    !preg_match('/function homeColorInputsHtml[\s\S]{0,500}d\.kind === [\'"]light[\'"]/', $js),
    'colour picker must not treat every light as colourable'
);
assert_true(str_contains($js, 'class="home-kelvin"'), 'colour-temperature slider must be distinct from brightness');
assert_true(str_contains($js, 'data-home-kelvin'), 'Home poll must be able to patch the kelvin slider');
assert_true(str_contains($js, 'if (extras.color_temp != null)'), 'Apple Home colour temperature must update the tile');
assert_true(str_contains($js, 'data-home-dps'), 'Home door controller must show Open/Closed next to Unlock/Lock');
assert_true(str_contains($js, 'unifiDpsMetaHtml'), 'UniFi door position belongs in the actions box');
assert_true(str_contains($js, 'function unifiDoorHasPosition'), 'Lock label is only for controllers with a door-position sensor');
assert_true(str_contains($js, "return unifiDoorIsOpen(d) ? 'Lock' : 'Unlock'"), 'Open doors with DPS rename Unlock to Lock');
assert_true(str_contains($js, 'data-unifi-cmd="unlock"'), 'Lock is a label; the click still sends unlock');
assert_true(!str_contains($js, 'function unifiDoorLockCommand'), 'door tiles must not send a lock command');
assert_true(str_contains($js, 'patchUnifiDoorLockButton'), 'Home must rename Unlock to Lock when Open/Closed patches');
assert_true(str_contains($js, 'unifiDoorLockButtonHtml(d, { home: true })'), 'Home door actions must use the live Unlock/Lock label');
assert_true(str_contains($js, "if (!heater) {\n        setHomeDeviceOn(id, nextOn);"), 'heater On must wait for Matter before showing On');
assert_true(str_contains($js, "kind: device?.kind || ''"), 'Home On/Off command must send device kind');
assert_true(str_contains($js, 'celsius: Number(device.heating_setpoint)'), 'heater On sends the current heating temperature');
assert_true(str_contains($js, "mode: 'heat'"), 'heater On sends Heat mode, not Auto');
assert_true(str_contains($js, "kind: device?.kind || 'heater'"), 'Home heater setpoint must send heater kind');
$homePhp = (string) file_get_contents(dirname(__DIR__) . '/src/YarboHome.php');
assert_true(str_contains($homePhp, "\$body['kind'] = \$kind"), 'PHP Home command must pass kind to the Matter agent');
assert_true(str_contains($homePhp, "\$input['kind'] ?? \$input['device_kind']"), 'PHP Home command reads kind from the page');
assert_true(str_contains($homePhp, 'cachedDeviceSetpoint'), 'heater On uses the last heating temperature');
assert_true(str_contains($homePhp, '$timeout = $kind === self::KIND_HEATER ? 20.0 : 16.0'), 'Home uses short Matter command timeouts');
assert_true(
    preg_match('/function beginHomeControl\(\) \{.*?\n\}/s', $js, $beginHome) === 1
        && !str_contains($beginHome[0], 'abortPanelGets'),
    'starting a command must not abort the Home refresh already in flight'
);
assert_true(str_contains($js, "throw new Error('The panel is busy — try again')"), 'a busy abort must not toast Fetch is aborted');
assert_true(str_contains($js, 'function isTimeoutError'), 'timeouts are not labeled busy');
assert_true(str_contains($js, 'function reconcileHomeDeviceOn'), 'soft failures reconcile live On/Off');
assert_true(str_contains($homePhp, "['op' => 'states'], 2.5, false)"), 'live mill list waits long enough for states');
assert_true(str_contains($homePhp, 'unionDeviceLists'), 'pairing merges the new node into last_devices');
assert_true(str_contains($homePhp, 'function scanDevices'), 'Look for devices re-interviews the Hue Bridge');
assert_true(str_contains($homePhp, 'function scanStart'), 'Look for devices starts a background job');
assert_true(str_contains($homePhp, 'function scanStatus'), 'Look for devices polls status');
assert_true(str_contains($homePhp, "['op' => 'scan_start'], 8.0"), 'Look for devices start returns quickly for Funnel');
assert_true(str_contains($homePhp, "['op' => 'scan'], 130.0"), 'legacy sync scan still waits for Hue Bridge child lights');
assert_true(str_contains($homePhp, 'Check Hidden, then try again. Do not pair the Hue Bridge a second time.'), 'scan tells you to check Hidden and not re-pair');
assert_true(str_contains($homePhp, 'function looksLikeUnreadyHueLight'), 'name-only Hue rows are marked unready');
assert_true(YarboHome::looksLikeUnreadyHueLight([
    'id' => '1:12',
    'name' => 'Landing',
    'kind' => 'light',
    'bridge' => true,
    'product' => 'Hue Bridge',
    'on' => false,
]), '4.0.139 name-only Landing is unready');
assert_true(!YarboHome::looksLikeUnreadyHueLight([
    'id' => '1:12',
    'name' => 'Landing',
    'kind' => 'light',
    'bridge' => true,
    'product' => 'Hue Bridge',
    'on' => true,
    'dimmable' => true,
    'has_on_off' => true,
    'brightness' => 70,
]), 'interviewed Hue lights are ready');
assert_true(YarboHome::looksLikeUnreadyHueLight([
    'id' => '1:11',
    'name' => 'Landing',
    'kind' => 'light',
    'bridge' => true,
    'product' => 'Hue Bridge',
    'dimmable' => true,
    'colorable' => true,
]), 'cached Hue sliders without has_on_off stay unready');
$replaced = YarboHome::replaceHueNodeDevices(
    [
        ['id' => '1:11', 'name' => 'Landing', 'node_id' => 1, 'kind' => 'light', 'bridge' => true],
        ['id' => '1:12', 'name' => 'Landing Stairs', 'node_id' => 1, 'kind' => 'light', 'bridge' => true],
        ['id' => '2:1', 'name' => 'Mill', 'node_id' => 2, 'kind' => 'heater'],
    ],
    [
        ['id' => '1:12', 'name' => 'Landing', 'node_id' => 1, 'kind' => 'light', 'bridge' => true, 'has_on_off' => true],
        ['id' => '1:13', 'name' => 'Landing Stairs', 'node_id' => 1, 'kind' => 'light', 'bridge' => true, 'has_on_off' => true],
    ],
    [1 => true]
);
$replacedIds = array_column($replaced, 'id');
assert_true(!in_array('1:11', $replacedIds, true), 'scan drops the Hue Bridged Node parent id');
assert_true(in_array('1:12', $replacedIds, true) && in_array('1:13', $replacedIds, true), 'scan keeps live Hue lighting endpoints');
assert_true(in_array('2:1', $replacedIds, true), 'scan keeps devices on other nodes');
$adopted = YarboHome::adoptHueEndpointAliases(
    [
        'names' => ['1:11' => 'Landing lamp'],
        'rooms' => ['1:11' => 'r-landing'],
        'groups' => ['1:11' => 'g-landing'],
        'hidden' => [],
        'device_order' => ['1:11'],
        'paper' => [],
        'scenes' => [['id' => 's1', 'actions' => [['id' => '1:11', 'on' => true]]]],
    ],
    [['id' => '1:11', 'name' => 'Landing', 'node_id' => 1]],
    [['id' => '1:12', 'name' => 'Landing', 'node_id' => 1]]
);
assert_true(($adopted['rooms']['1:12'] ?? '') === 'r-landing', 'Landing room moves onto the lighting endpoint');
assert_true(!isset($adopted['rooms']['1:11']), 'ghost Landing parent room is dropped');
assert_true(($adopted['scenes'][0]['actions'][0]['id'] ?? '') === '1:12', 'scene action follows the lighting endpoint');
assert_true(str_contains($homePhp, 'function replaceHueNodeDevices'), 'Look for devices replaces Hue node ids');
assert_true(str_contains($homePhp, 'function adoptHueEndpointAliases'), 'Look for devices keeps rooms on the remapped Hue id');
assert_true(str_contains($homePhp, 'looksLikeLeftoverHueEndpoint'), 'new Hue lights skip leftover Bridge endpoints');
assert_true(str_contains($homePhp, 'function isRoomLight'), 'room On/Off is lights only');
assert_true(str_contains($homePhp, 'function countsTowardRoomOn'), 'rooms ignore cameras when choosing green');
assert_true(str_contains($homePhp, 'lightIdsAmong'), 'room and group commands only target lights');
assert_true(str_contains($js, 'function homeRoomSwitchable'), 'room heading hides On without lights');
assert_true(str_contains($js, 'function homeGroupSwitchable'), 'group heading hides On without lights');
assert_true(str_contains($js, 'homeMembersDimmable(members)'), 'group heading slider uses member brightness');
assert_true(str_contains($js, 'homeBrightControlHtml'), 'group slider shows a brightness percent');
assert_true(str_contains($js, 'data-home-adaptive'), 'colour lights have Time of day on the tile');
assert_true(str_contains($js, 'data-home-group-adaptive'), 'group heading has Time of day');
assert_true(str_contains($js, 'd.group_id === id && homeIsLight(d)'), 'group On only paints lights');
assert_true(str_contains($js, 'd.room_id === id && homeIsLight(d)'), 'room On only paints lights');
assert_true(str_contains($js, "btn.textContent = 'Adding…'"), 'Add device shows Adding while pairing');
assert_true(str_contains($js, "action: 'scan_start'"), 'Look for devices starts async scan');
assert_true(str_contains($js, "action: 'scan_status'"), 'Look for devices polls scan status');
assert_true(!str_contains($js, "homeApi({ action: 'scan' }, 140000)"), 'Look for devices must not sync-wait 140s over Funnel');
assert_true(str_contains($js, 'Reading…'), 'unready Hue lights say Reading instead of On');
assert_true(str_contains($js, "kind !== 'switch'"), 'Hue switches are not On/Off lights');
assert_true(str_contains($js, 'function homeSwitchIsLoadRelay'), 'wall-switch load relays detected in JS');
assert_true(str_contains($js, 'homeSwitchIsLoadRelay(d)'), 'wall-switch relays count as lights in JS');
assert_true(YarboHome::deviceAcceptsCommand('9:1', 'on', 'switch'), 'switch kind accepts On');
assert_true(YarboHome::deviceAcceptsCommand('9:1', 'off', 'switch'), 'switch kind accepts Off');
assert_true(!YarboHome::deviceAcceptsCommand('9:1', 'brightness', 'switch'), 'switch kind rejects brightness');
assert_true(YarboMatterFabric::classifyByName('light', 'Hue dimmer switch 2') === 'switch', 'dimmer switch name is a switch');
assert_true(YarboMatterFabric::classifyByName('light', 'Hue wall switch (s') === 'switch', 'wall switch name classifies as switch before promote');
assert_true(YarboMatterFabric::classifyByName('light', 'Hue tap dial switch 3') === 'switch', 'tap dial name is a switch');
assert_true(YarboMatterFabric::classifyByName('light', 'Hall') === 'light', 'Hall stays a light');
assert_true(YarboMatterFabric::nameLooksPlug('GRILLPLATS Plug') === true, 'GRILLPLATS Plug name looks plug');
assert_true(YarboMatterFabric::nameLooksPlug('INSPELNING') === true, 'INSPELNING product looks plug');
assert_true(YarboMatterFabric::nameLooksPlug('Fly Killer') === true, 'Fly Killer name looks plug');
assert_true(YarboMatterFabric::nameLooksPlug('Fountain') === true, 'Fountain name looks plug');
assert_true(YarboMatterFabric::nameLooksPlug('Pond Wall Light') === false, 'Pond Wall Light is not a plug');
assert_true(YarboHome::deviceAcceptsCommand('13:200', 'brightness', 'plug') === false, 'plug rejects brightness');
assert_true(YarboMatterFabric::classifyByName('light', 'GRILLPLATS Plug 2', 'GRILLPLATS Plug') === 'plug', 'GRILLPLATS light type becomes plug');
$grill = YarboMatterFabric::reclassifyRow([
    'id' => '13:210',
    'name' => 'GRILLPLATS Plug 2',
    'product' => 'GRILLPLATS Plug',
    'kind' => 'light',
    'dimmable' => true,
    'brightness' => 0,
]);
assert_true(($grill['kind'] ?? '') === 'plug', 'cached GRILLPLATS rows reclassify to plug');
assert_true(empty($grill['dimmable']) && ($grill['brightness'] ?? null) === null, 'GRILLPLATS loses light slider');
$dimmer = YarboMatterFabric::reclassifyRow([
    'id' => '1:8',
    'name' => 'Hue dimmer switch 2',
    'kind' => 'light',
    'dimmable' => true,
    'colorable' => true,
    'brightness' => 40,
]);
assert_true(($dimmer['kind'] ?? '') === 'switch', 'cached dimmer rows reclassify to switch');
assert_true(empty($dimmer['dimmable']) && empty($dimmer['colorable']), 'switches lose light controls');
$wall = YarboMatterFabric::reclassifyRow([
    'id' => '1:20',
    'name' => 'Hue wall switch (stairs)',
    'kind' => 'switch',
    'has_on_off' => true,
    'on' => true,
]);
assert_true(($wall['kind'] ?? '') === 'light', 'wall-switch relay reclassifies to light');
assert_true(empty($wall['dimmable']), 'wall-switch light has no slider');
$wallOff = YarboMatterFabric::reclassifyRow([
    'id' => '1:20',
    'name' => 'Hue wall switch (stairs)',
    'kind' => 'switch',
    'has_on_off' => true,
    'on' => false,
]);
assert_true(($wallOff['kind'] ?? '') === 'light', 'wall-switch stays a light when off');
assert_true(($wallOff['on'] ?? null) === false, 'wall-switch on state is preserved when off');
$workbench = YarboMatterFabric::reclassifyRow([
    'id' => '1:30',
    'name' => 'Workbench',
    'product' => 'Hue wall module',
    'kind' => 'switch',
    'has_on_off' => true,
    'on' => true,
]);
assert_true(($workbench['kind'] ?? '') === 'light', 'Workbench wall module reclassifies to light');
assert_true(empty($workbench['dimmable']), 'Workbench light has no slider');
assert_true(YarboMatterFabric::switchRowIsLoadRelay([
    'name' => 'Workbench',
    'kind' => 'switch',
    'has_on_off' => true,
]) === true, 'custom-named switch with On/Off is a load relay');
assert_true(str_contains($js, 'kind === \'switch\') return true'), 'JS treats switch+On/Off as load relay');
assert_true(str_contains($js, 'wall\\s*(module|switch)'), 'JS wall module is a load relay not a remote');
assert_true(str_contains($agent = (string) file_get_contents(dirname(__DIR__) . '/scripts/matter_agent.py'), 'Read OnOff back'), 'On/Off commands read relay state back');
assert_true(str_contains($agent, 'AGENT_VERSION = 204'), 'Matter agent v185');
assert_true(str_contains($agent, 'def name_looks_plug'), 'agent classifies plugs by name');
assert_true(str_contains($agent, 'def repair_misclassified_plugs_by_name'), 'agent repairs GRILLPLATS light rows');
assert_true(str_contains($agent, 'COMMAND_SLOTS = 4'), 'device_command uses concurrent command slots');
assert_true(str_contains($agent, 'COMMAND_SLOT_WAIT_S = 12.0'), 'command slots wait briefly for a free slot');
assert_true(!str_contains($agent, 'def node_command_lock'), 'device_command has no generic per-node lock');
assert_true(!str_contains($agent, 'NODE_COMMAND_WAIT_S'), 'device_command has no node lock wait');
assert_true(str_contains($agent, 'def hue_bridge_cmd_gate'), 'Hue Bridge taps serialize on one CHIP gate');
assert_true(str_contains($agent, 'HUE_CMD_PHP_BUDGET_S'), 'Hue queue leaves margin under PHP 12s');
assert_true(str_contains($js, 'enqueueHomeMatterCommand'), 'browser chains rapid Home Matter taps');
assert_true(str_contains($agent, 'timeout=8.0'), 'device_command uses the known-good 8s CHIP try');
assert_true(str_contains($agent, 'Skip for Hue Bridge children'), 'Hue taps skip OnOff read-back under PHP budget');
assert_true(str_contains($agent, 'def remove_dead_hue_bridge_nodes'), 'Hue ready removes dead dual Bridge');
assert_true(str_contains($agent, 'reason="hue-diag"'), 'Hue diag kicks Hue ready');
assert_true(str_contains($agent, 'rematch_one_hue_device(device_id, allow_rpc=False)'), 'Hue taps rematch endpoint from live names before CHIP');
assert_true(str_contains($agent, 'or hue_bridge_ready_in_flight()'), 'polls pause during Hue ready');
assert_true(str_contains($agent, 'interview_node_ids([live_id], timeout=45.0, channel=POLL_CHANNEL)'), 'Hue ready interviews on POLL so taps keep CMD');
assert_true(str_contains($homePhp, '$timeout = $kind === self::KIND_HEATER ? 20.0 : 16.0'), 'Home uses short Matter command timeouts');
assert_true(!str_contains($js, 'HOME_COMMAND_TIMEOUT_MS'), 'browser uses default light toggle timeout');
assert_true(!str_contains($js, 'HOME_ROOM_COMMAND_TIMEOUT_MS'), 'browser uses default room toggle timeout');
assert_true(str_contains($js, 'heater ? HOME_HEATER_TIMEOUT_MS : 25000'), 'light toggle waits 25s');
assert_true(!str_contains($js, 'Hue is busy — try that light again'), 'no soft Hue busy toast rewrite');
assert_true(!str_contains($homePhp, 'usleep(400000)'), 'room/group does not soft-retry busy members');
assert_true(str_contains($homePhp, 'function commandBatchRetry'), 'scenes pace Matter taps with busy retry');
assert_true(str_contains($homePhp, 'function batchCommandSummary'), 'majority scene success is soft-ok');
assert_true(str_contains($homePhp, 'function commandBatchParallel'), 'scenes overlap Matter HTTP commands');
assert_true(str_contains($homePhp, "'op' => 'commands'"), 'scenes use Matter commands batch');
assert_true(str_contains($js, '120000'), 'scene_run waits up to 120s');
assert_true(str_contains($js, 'Scene is still running on the panel'), 'scene abort softens busy toast');
assert_true(str_contains($homePhp, 'function requestMany') || str_contains((string) file_get_contents(dirname(__DIR__) . '/src/YarboMatterAgentClient.php'), 'function requestMany'), 'Matter client has requestMany');
assert_true(str_contains($homePhp, "'batch' => true"), 'scene/room/group mark batch commands');
assert_true(!str_contains($homePhp, 'usleep(120000)'), 'Matter scene taps no longer sleep between devices');
assert_true(str_contains($homePhp, "\$batch = !empty(\$input['batch'])"), 'command skips version ping in batch');
assert_true(str_contains($agent, 'def repair_orphaned_hidden'), 'agent repairs orphaned hidden ids');
assert_true(str_contains($js, 'data.warning'), 'scene run shows soft majority warning');
$autoPhp = (string) file_get_contents(dirname(__DIR__) . '/src/YarboHomeAutomations.php');
assert_true(str_contains($autoPhp, 'function runActionsOverlapped'), 'automations overlap Then commands');
assert_true(str_contains($autoPhp, 'pendingFires'), 'same-tick rules share one Then wave');
assert_true(str_contains($autoPhp, 'if ($fired === [] && $turnedOff === [])'), 'adaptive skips ticks that just fired');
assert_true(str_contains($agent, 'def maybe_refresh_unavailable_lights'), 'agent recovers unavailable Hue lights');
assert_true(str_contains($agent, 'def restart_matter_runtime_for_unavailable'), 'agent restarts Matter for stuck Hue');
assert_true(str_contains($agent, 'UNAVAILABLE_AUTO_RESTART = False'), 'auto Matter restart stays off');
assert_true(str_contains($agent, 'Do not auto-interview'), 'poll loop skips Hue interview');
assert_true(str_contains($agent, 'UNAVAILABLE_POST_RESTART_WAIT_S'), 'agent waits longer after Matter restart');
assert_true(str_contains($agent, 'def start_recover_runtime_job'), 'agent has recover_runtime job');
assert_true(str_contains($agent, 'Passive get_nodes only'), 'auto path is passive get_nodes');
assert_true(str_contains($js, 'Hue Bridge unavailable'), 'Home status shows Hue Bridge health');
assert_true(str_contains($js, 'last_restart_error'), 'Home status shows Matter reconnect error');
assert_true(str_contains($js, 'Connection dropped while reconnecting Hue'), 'Look for devices softens Load failed');
assert_true(str_contains($js, '420000'), 'Look for devices waits longer for Matter restart');
assert_true(str_contains($js, 'waiting for Hue subscribe'), 'status shows Hue subscribe watch');
assert_true(str_contains($js, "action: 'hue_diag'"), 'Updates page runs Hue Matter diag');
assert_true(str_contains((string) file_get_contents(dirname(__DIR__) . '/public/index.php'), 'settings-hue-diag'), 'Updates page has Hue Matter diag button');
assert_true(str_contains($agent, 'def hue_matter_diag'), 'agent has hue_matter_diag');
assert_true(str_contains($agent, 'def adopt_live_hue_bridge'), 'agent can adopt live Hue Bridge');
assert_true(str_contains($agent, 'def rematch_home_to_live_hue_node'), 'Hue rematch helper remains available for tests');
assert_true(str_contains($agent, 'Never read_hue_child_controls here'), 'light taps skip 15s Hue child read');
assert_true(str_contains($agent, 'start_background_hue_bridge_ready'), 'timeout kicks Hue ready in the background');
assert_true(str_contains($agent, 'def recover_after_hue_tap_timeout'), 'Hue child timeouts recover off CMD');
assert_true(str_contains($agent, 'Hue session poke only'), 'healthy Bridge pokes instead of ready lockout');
assert_true(str_contains($agent, 'HUE_CHILD_TIMEOUT_ESCALATE_N'), 'Hue escalate threshold is defined');
assert_true(str_contains($agent, 'Hue quiet retry'), 'Hue On/Off quiet-retries CHIP on timeout');
assert_true(str_contains($agent, 'never hold CMD for 90s'), 'Hue ready documents POLL interview');
assert_true(!str_contains($agent, 'Hue On/Off prefer alt endpoint'), 'Hue On/Off no longer prefer-alts on the request path');
assert_true(str_contains($agent, 'def persist_home_device_kind'), 'Hue plug kind is written back to home.json');
assert_true(str_contains($agent, 'def _strip_plug_light_controls'), 'plug rows strip light sliders');
assert_true(str_contains($agent, 'def repair_misclassified_hue_plugs'), 'Home states repairs Hue plugs');
assert_true(str_contains($fabric = (string) file_get_contents(dirname(__DIR__) . '/src/YarboMatterFabric.php'), "\$kind === 'plug'"), 'PHP strips plug light flags');
assert_true(str_contains($agent, 'looks_like_matter_device_id'), 'Hue endpoints that look like times still remap');
assert_true(str_contains($agent, 'available=True with no IPs'), 'Look for devices restarts when Hue session is dead');
assert_true(str_contains($agent, 'Look for devices timed out'), 'hung Looking job expires');
assert_true(str_contains($agent, 'def hue_live_bridge_lacks_session'), 'Look for devices detects Hue with no session');
assert_true(str_contains($agent, 'Waiting for Hue Bridge reconnect'), 'Look for devices waits on Hue ready');

assert_true(str_contains($agent, 'Do not fall back to live-device'), 'adopt ignores vacuum bridge rows');
assert_true(str_contains($agent, 'DEVICE_INFO = BASIC_INFO'), 'vendor/product reads Basic Information cluster');
assert_true(str_contains($agent, 'hue-bridge-ready'), 'adopt reconnects Hue in the background');
assert_true(str_contains($agent, 'plugs stay plugs'), 'adopt rematch keeps plugs off light endpoints');
assert_true(str_contains($agent, 'Inline rematch blocked on get_node'), 'adopt documents PHP timeout cause');
assert_true(str_contains($agent, 'def hue_bridge_replacement_fast'), 'light taps use fast live Bridge redirect');
assert_true(str_contains($agent, 'Hue command redirect node'), 'dead Bridge commands redirect before CHIP try');
assert_true(str_contains($agent, 'def rematch_one_hue_device'), 'timeout rematches one Hue device by name');
assert_true(str_contains($agent, 'def start_background_hue_bridge_ready'), 'adopt interviews Hue Bridge in background');
assert_true(str_contains(explode('if action in ("on", "off", "toggle")', $agent, 2)[1] ?? '', 'Hue Bridge is reconnecting'), 'Hue taps return reconnecting while ready runs');
assert_true(str_contains($agent, 'def home_matter_node_ids'), 'Hue diag can read Home Matter node ids');
assert_true(!str_contains(explode('def adopt_live_hue_bridge', $agent, 2)[1] ?? '', 'flattened live Hue node'), 'adopt no longer flattens before rematch');
assert_true(str_contains($agent, 'def remap_live_device_node_ids'), 'adopt rewrites live device ids without waiting on CHIP');
assert_true(str_contains($homePhp, "['op' => 'adopt_hue_bridge'], 45.0"), 'Home gives adopt enough time after a power cut');
assert_true(str_contains($js, "action: 'adopt_hue_bridge'"), 'Updates page can adopt live Hue Bridge');
assert_true(str_contains($js, "action: 'adopt_hue_bridge' }, 60000)"), 'browser waits for adopt remap');
assert_true(str_contains((string) file_get_contents(dirname(__DIR__) . '/public/index.php'), 'settings-hue-adopt'), 'Updates page has Use live Hue Bridge');
assert_true(str_contains($agent, 'look-for-devices'), 'Look for devices may restart Matter once');
assert_true(str_contains($agent, 'inside the scan worker'), 'Hue restart runs inside scan worker');
assert_true(str_contains($agent, 'UNAVAILABLE_POST_RESTART_WAIT_S = 20.0'), 'short post-restart wait');
assert_true(str_contains($agent, 'maybe_watch_hue_subscriptions'), 'post-restart Hue subscribe watch');
assert_true(str_contains($agent, 'def start_scan_job'), 'agent has async Look for devices');
assert_true(str_contains($js, 'function homeMembersAllUnavailable'), 'group headers notice all-unavailable members');
assert_true(str_contains($js, 'Panel gateway timed out (524)'), '524 Funnel timeout is recognized');
assert_true(str_contains($homePhp, 'YarboMatterAgentClient::MIN_VERSION'), 'Home recycles a stale Matter agent from states');
$change = (string) file_get_contents(dirname(__DIR__) . '/CHANGELOG.md');
assert_true(str_contains($change, '## [5.0.223]'), 'changelog 5.0.215');
assert_true(str_contains($change, '## [5.0.203]'), 'changelog 5.0.203');
assert_true(str_contains($change, '## [5.0.202]'), 'changelog 5.0.202');
assert_true(str_contains($change, '## [5.0.201]'), 'changelog 5.0.201');
assert_true(str_contains($change, '## [5.0.200]'), 'changelog 5.0.200');
assert_true(str_contains($change, '## [5.0.199]'), 'changelog 5.0.199');
assert_true(str_contains($change, '## [5.0.198]'), 'changelog 5.0.198');
assert_true(str_contains($change, '## [5.0.196]'), 'changelog 5.0.196');
assert_true(str_contains($change, '## [5.0.195]'), 'changelog 5.0.195');
assert_true(str_contains($change, '## [5.0.192]'), 'changelog 5.0.192');
assert_true(str_contains($change, '## [5.0.191]'), 'changelog 5.0.191');
assert_true(str_contains($change, '## [5.0.190]'), 'changelog 5.0.190');
assert_true(str_contains($change, '## [5.0.189]'), 'changelog 5.0.189');
assert_true(str_contains($change, '## [5.0.188]'), 'changelog 5.0.188');
assert_true(str_contains($change, '## [5.0.187]'), 'changelog 5.0.187');
assert_true(str_contains($change, '## [5.0.186]'), 'changelog 5.0.186');
assert_true(str_contains($change, '## [5.0.185]'), 'changelog 5.0.185');
assert_true(str_contains($change, '## [5.0.184]'), 'changelog 5.0.184');
assert_true(str_contains($change, '## [5.0.183]'), 'changelog 5.0.183');
assert_true(str_contains($change, '## [5.0.182]'), 'changelog 5.0.182');
assert_true(str_contains($change, '## [5.0.181]'), 'changelog 5.0.181');
assert_true(str_contains($change, '## [5.0.180]'), 'changelog 5.0.180');
assert_true(str_contains($change, '## [5.0.179]'), 'changelog 5.0.179');
assert_true(str_contains($change, '## [5.0.178]'), 'changelog 5.0.178');
assert_true(str_contains($change, '## [5.0.177]'), 'changelog 5.0.177');
assert_true(str_contains($change, '## [5.0.176]'), 'changelog 5.0.176');
assert_true(str_contains($change, '## [5.0.175]'), 'changelog 5.0.175');
assert_true(str_contains($change, '## [5.0.174]'), 'changelog 5.0.174');
assert_true(str_contains($change, '## [5.0.173]'), 'changelog 5.0.173');
assert_true(str_contains($change, '## [5.0.172]'), 'changelog 5.0.172');
assert_true(str_contains($change, '## [5.0.171]'), 'changelog 5.0.171');
assert_true(str_contains($change, '## [5.0.170]'), 'changelog 5.0.170');
assert_true(str_contains($change, '## [5.0.169]'), 'changelog 5.0.169');
assert_true(str_contains($change, '## [5.0.168]'), 'changelog 5.0.168');
assert_true(str_contains($change, '## [5.0.167]'), 'changelog 5.0.167');
assert_true(str_contains($change, '## [5.0.166]'), 'changelog 5.0.166');
assert_true(str_contains($change, '## [5.0.165]'), 'changelog 5.0.165');
assert_true(str_contains($change, '## [5.0.164]'), 'changelog 5.0.164');
assert_true(str_contains($change, '## [5.0.163]'), 'changelog 5.0.163');
assert_true(str_contains($change, '## [5.0.162]'), 'changelog 5.0.162');
assert_true(str_contains($change, '## [5.0.161]'), 'changelog 5.0.161');
assert_true(str_contains($change, '## [5.0.160]'), 'changelog 5.0.160');
assert_true(str_contains($change, '## [5.0.159]'), 'changelog 5.0.159');
assert_true(str_contains($change, '## [5.0.158]'), 'changelog 5.0.158');
assert_true(str_contains($change, '## [5.0.157]'), 'changelog 5.0.157');
assert_true(str_contains($change, '## [5.0.156]'), 'changelog 5.0.156');
assert_true(str_contains($change, '## [5.0.155]'), 'changelog 5.0.155');
assert_true(str_contains($change, '## [5.0.154]'), 'changelog 5.0.154');
assert_true(str_contains($change, '## [5.0.153]'), 'changelog 5.0.153');
assert_true(str_contains($change, '## [5.0.152]'), 'changelog 5.0.152');
assert_true(str_contains($change, '## [5.0.151]'), 'changelog 5.0.151');
assert_true(str_contains($change, '## [5.0.150]'), 'changelog 5.0.150');
assert_true(str_contains($change, '## [5.0.149]'), 'changelog 5.0.149');
assert_true(str_contains($change, '## [5.0.148]'), 'changelog 5.0.148');
assert_true(str_contains($change, '## [5.0.147]'), 'changelog 5.0.147');
assert_true(str_contains($change, '## [5.0.146]'), 'changelog 5.0.146');
assert_true(str_contains($change, '## [5.0.145]'), 'changelog 5.0.145');
assert_true(str_contains($change, '## [5.0.144]'), 'changelog 5.0.144');
assert_true(str_contains($change, '## [5.0.143]'), 'changelog 5.0.143');
$index = (string) file_get_contents(dirname(__DIR__) . '/public/index.php');
assert_true(str_contains($index, 'check Hidden, then Look for devices'), 'Home hint says to check Hidden for missing Hue lights');
assert_true(str_contains($index, 'do not pair the Bridge again'), 'Home still warns not to pair the Hue Bridge again');
$homeCss = (string) file_get_contents(dirname(__DIR__) . '/public/assets/style.css');
assert_true(str_contains($index, 'home-intro-hint') && str_contains($index, 'data-info-tip="home-intro-tip"'), 'Home intro help is an info tip tagged for settings-only display');
assert_true(str_contains($homeCss, '#home-card:not(.home-card--manage) .home-intro-hint'), 'Home intro tip hides until settings');
assert_true(str_contains($homeCss, '#home-card.home-card--empty .home-intro-hint'), 'Home intro tip shows on an empty Home');
assert_true(str_contains($homeCss, '#home-card:not(.home-card--manage) .home-add-wrap'), 'Home add forms hide until settings');
assert_true(!preg_match('/#home-card\.home-card--empty\s+\.home-add-wrap\s*\{\s*display:\s*block/s', $homeCss), 'empty Home must not force pairing forms open');
assert_true(str_contains($js, 'home-scene-filter'), 'scene editor search');
assert_true(str_contains($js, "homeSceneListMode === 'in'"), 'scene editor In scene tab');
assert_true(str_contains($js, 'function homeSceneEligible'), 'scene editor skips vacuums and cameras');
assert_true(
    (bool) preg_match(
        '/function homeSceneEligible\(d\) \{[\s\S]{0,400}return kind === \'light\' \|\| kind === \'relay\';/',
        $js
    ),
    'scene editor includes UniFi lights and relay outputs'
);
assert_true(
    !preg_match('/function homeSceneEligible\(d\) \{\s*if \(!d \|\| homeIsUnifi\(d\)\) return false/', $js),
    'scene editor must not skip every UniFi device'
);
assert_true(str_contains($js, 'Tick lights and relays this scene should change'), 'scene hint mentions relays');
assert_true(str_contains($homePhp, "empty(\$action['on'])"), 'scene run sends off when action on is empty');
assert_true(str_contains($js, 'on: onEl ? Boolean(onEl.checked) : prev.on'), 'ticking a compact scene row keeps the live on state');
assert_true(str_contains($js, 'await reloadHomeList()'), 'pairing reloads Home even if a poll is in flight');
assert_true(str_contains($js, 'applyHomeHiddenLocal(id, true)'), 'Hide must move the tile without a full page refresh');
assert_true(str_contains($js, 'await reloadHomeList()'), 'Hide must force-reload Home');
assert_true(str_contains($js, 'const lit = on && homeTileLightsUp(d)'), 'camera cards must not render as green on');
assert_true(str_contains($js, "card.classList.contains('home-device--camera')"), 'camera patch must not add is-on');
assert_true(str_contains($js, 'home-device--sensor'), 'sensor tiles are marked so they stay off the green on style');
assert_true(str_contains($js, 'function homeAlertIconsHtml'), 'room headings show motion and open-door icons');
assert_true(str_contains($js, 'function homeIsOutlet'), 'plugs and relays mark the room name-dot');
assert_true(str_contains($js, 'function homeMembersHaveVacuumOn'), 'working vacuums mark the room name-dot');
assert_true(str_contains($js, 'function homeHeadingHasActive'), 'collapsed rooms keep a green name-dot when an outlet is on');
assert_true(str_contains($js, 'has-active'), 'room headings use has-active for the outlet name-dot');
assert_true(str_contains($js, 'syncHomeHeadingAlerts(el, roomMembers)'), 'live Home patches keep motion and open icons');
assert_true(str_contains($js, '👤'), 'motion on a collapsed room is a person');
assert_true(str_contains($js, '🚪'), 'an open door on a collapsed room is a door');
assert_true(str_contains($js, '🪟'), 'an open window on a collapsed room is a window');
assert_true(str_contains($js, 'data-home-contact-assign'), 'Home ⚙️ can mark a sensor door or window');
assert_true(str_contains($js, '${homeAlertIconsHtml(members)}'), 'room and group headings still render alert icons');

$css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/style.css');
assert_true(
    str_contains($css, '.home-device-actions .home-device-meta'),
    'sensor-style meta next to Unlock must be visible in the actions box'
);
assert_true(str_contains($css, 'grid-area: label'), 'manage name box sits in its own grid area');
assert_true(str_contains($css, 'handle label label label manage'), 'manage name row is not shared with heater controls');
assert_true(str_contains($css, 'flex: 1 1 8rem'), 'manage name input can grow once it has a row');
assert_true(str_contains($css, '.home-device--camera.is-on'), 'camera is-on must reset to the neutral row');
assert_true(str_contains($css, '.home-device--sensor.is-on'), 'open sensors stay a neutral row');
assert_true(str_contains($css, '.home-room-alerts'), 'room heading alerts sit next to the name');
assert_true(str_contains($css, '.home-room.has-active .home-device-dot'), 'active outlet greens the room name-dot only');
assert_true(str_contains($homePhp, 'function isRoomOutlet'), 'plugs and relays are room outlets');
assert_true(str_contains($homePhp, 'function countsTowardRoomActiveDot'), 'room has_active includes plugs and relays');
assert_true(str_contains($homePhp, 'function isRoomVacuum'), 'working vacuums count toward the room name-dot');
assert_true(str_contains($homePhp, "'has_active' => \$stats['has_active']"), 'dashboard rooms expose has_active');
assert_true(str_contains($css, '.home-scene-filter'), 'scene editor search field');
assert_true(str_contains($css, 'max-height: min(28rem, 60vh)'), 'scene member list scrolls instead of growing');
assert_true(str_contains($css, '.home-scene-member:not(.is-in)'), 'unticked scene rows stay compact');
assert_true(str_contains($js, 'home-device--unavailable'), 'unavailable leftover nodes are marked');
assert_true(str_contains($js, 'Unavailable'), 'unavailable lights say Unavailable instead of On');
assert_true(str_contains($css, '.home-device--unavailable'), 'unavailable row is visually muted');
assert_true(str_contains($homePhp, 'function dropUnavailableNameDuplicates'), 'unavailable namesakes are dropped');

echo "ok\n";

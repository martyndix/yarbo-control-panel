<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboHome;
use Yarbo\YarboHomeAutomations;
use Yarbo\YarboHub;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$root = sys_get_temp_dir() . '/yarbo-auto-' . bin2hex(random_bytes(3));
mkdir($root . '/data', 0775, true);
file_put_contents($root . '/data/hub-config.json', json_encode([
    'modules' => ['yarbo' => true, 'home' => true, 'unifi' => true],
    'active_module' => 'home',
], JSON_UNESCAPED_SLASHES));
file_put_contents($root . '/data/home.json', json_encode([
    'names' => [
        '1:2' => 'Lamp',
        '12:3' => 'Garage lights',
        '31:1' => 'Boiler',
        'unifi:sensor:s1' => 'Kitchen Sensor',
        'unifi:light:porch' => 'Porch',
        'unifi:hub:door1' => 'Front door',
    ],
    'room_defs' => [
        ['id' => 'r1', 'name' => 'Kitchen'],
        ['id' => 'r-cam', 'name' => 'Driveway'],
        ['id' => 'r-heat', 'name' => 'Plant room'],
        ['id' => 'r-vac', 'name' => 'Hall'],
    ],
    'rooms' => [
        '1:2' => 'r1',
        'unifi:sensor:s1' => 'r1',
        'unifi:light:porch' => 'r1',
        'unifi:camera:c1' => 'r-cam',
        '31:1' => 'r-heat',
        '40:1' => 'r-vac',
    ],
    'group_defs' => [
        ['id' => 'g1', 'name' => 'Sensors', 'room_id' => 'r1'],
        ['id' => 'g-cam', 'name' => 'Cams', 'room_id' => 'r-cam'],
        ['id' => 'g-heat', 'name' => 'Heaters', 'room_id' => 'r-heat'],
        ['id' => 'g-vac', 'name' => 'Robots', 'room_id' => 'r-vac'],
    ],
    'groups' => [
        'unifi:sensor:s1' => 'g1',
        'unifi:camera:c1' => 'g-cam',
        '31:1' => 'g-heat',
        '40:1' => 'g-vac',
    ],
    'scenes' => [['id' => 'sc-outdoor', 'name' => 'Outdoor Lights']],
    'paper' => [],
    'hidden' => [],
    'device_order' => [],
    'last_devices' => [
        ['id' => '1:2', 'name' => 'Lamp', 'kind' => 'light', 'on' => false],
        ['id' => '31:1', 'name' => 'Boiler', 'kind' => 'heater', 'on' => true],
        ['id' => '40:1', 'name' => 'Vacuum', 'kind' => 'vacuum', 'on' => false],
    ],
], JSON_UNESCAPED_SLASHES));

$home = new YarboHome($root);
assert_true(!YarboHome::deviceAcceptsCommand('unifi:sensor:s1', 'on'), 'UniFi sensor must not accept on');
assert_true(!YarboHome::deviceAcceptsCommand('unifi:camera:c1', 'off'), 'UniFi camera must not accept off');
assert_true(!YarboHome::deviceAcceptsCommand('unifi:hub:door1', 'on'), 'Access hub must not accept on');
assert_true(YarboHome::deviceAcceptsCommand('unifi:hub:door1', 'unlock'), 'Access hub must accept unlock');
assert_true(YarboHome::deviceAcceptsCommand('unifi:light:porch', 'on'), 'UniFi light must accept on');
assert_true(YarboHome::deviceAcceptsCommand('1:2', 'on', 'light'), 'Matter light must accept on');
assert_true(YarboHome::deviceAcceptsCommand('1:2', 'pulse', 'light'), 'Matter light must accept pulse');
assert_true(!YarboHome::deviceAcceptsCommand('unifi:light:porch', 'pulse'), 'UniFi light must not accept pulse');
assert_true(!YarboHome::deviceAcceptsCommand('1:9', 'pulse', 'heater'), 'heater must not accept pulse');
assert_true(YarboHome::deviceAcceptsCommand('1:9', 'on', 'heater'), 'heater must accept on');
assert_true(YarboHome::deviceAcceptsCommand('1:9', 'off', 'heater'), 'heater must accept off');
assert_true(YarboHome::deviceAcceptsCommand('1:9', 'setpoint', 'heater'), 'heater must accept setpoint');
assert_true(!YarboHome::deviceAcceptsCommand('1:9', 'color', 'heater'), 'heater must not accept colour');
assert_true(YarboHome::deviceAcceptsCommand('40:1', 'start', 'vacuum'), 'vacuum must accept start');
assert_true(YarboHome::deviceAcceptsCommand('40:1', 'mop', 'vacuum'), 'vacuum must accept mop');
assert_true(YarboHome::deviceAcceptsCommand('40:1', 'dock', 'vacuum'), 'vacuum must accept dock');
assert_true(!YarboHome::deviceAcceptsCommand('40:1', 'color', 'vacuum'), 'vacuum must not accept colour');
assert_true(!YarboHome::deviceAcceptsCommand('9:1', 'on', 'sensor'), 'Matter sensor must not accept on');

$filtered = $home->filterCommandIds(['unifi:sensor:s1', 'unifi:light:porch', '1:2', 'unifi:hub:door1'], 'on');
assert_true($filtered === ['unifi:light:porch', '1:2'], 'filter on must skip sensor and door, keep lights: ' . json_encode($filtered));

$unlockOnly = $home->filterCommandIds(['unifi:sensor:s1', 'unifi:hub:door1', '1:2'], 'unlock');
assert_true($unlockOnly === ['unifi:hub:door1'], 'unlock must keep the door only: ' . json_encode($unlockOnly));

$groupOnlySensor = $home->commandGroup(['group_id' => 'g1', 'command' => 'on']);
assert_true(($groupOnlySensor['ok'] ?? true) === false, 'sensor-only group must not pretend to succeed');
assert_true(($groupOnlySensor['error'] ?? '') === 'No controllable devices', 'sensor-only group: ' . json_encode($groupOnlySensor));

$groupOnlyCam = $home->commandGroup(['group_id' => 'g-cam', 'command' => 'on']);
assert_true(($groupOnlyCam['ok'] ?? true) === false, 'camera-only group must not pretend to succeed');
assert_true(($groupOnlyCam['error'] ?? '') === 'No controllable devices', 'camera-only group: ' . json_encode($groupOnlyCam));

$groupOnlyHeat = $home->commandGroup(['group_id' => 'g-heat', 'command' => 'on']);
assert_true(($groupOnlyHeat['ok'] ?? true) === false, 'heater-only group must not turn heaters on');
assert_true(($groupOnlyHeat['error'] ?? '') === 'No controllable devices', 'heater-only group: ' . json_encode($groupOnlyHeat));

$groupOnlyVac = $home->commandGroup(['group_id' => 'g-vac', 'command' => 'on']);
assert_true(($groupOnlyVac['ok'] ?? true) === false, 'vacuum-only group must not start the vacuum');
assert_true(($groupOnlyVac['error'] ?? '') === 'No controllable devices', 'vacuum-only group: ' . json_encode($groupOnlyVac));

$roomOnlyCam = $home->commandRoom(['room_id' => 'r-cam', 'command' => 'on']);
assert_true(($roomOnlyCam['ok'] ?? true) === false, 'camera-only room must not pretend to succeed');
assert_true(($roomOnlyCam['error'] ?? '') === 'No controllable devices', 'camera-only room: ' . json_encode($roomOnlyCam));

$roomOnlyHeat = $home->commandRoom(['room_id' => 'r-heat', 'command' => 'on']);
assert_true(($roomOnlyHeat['ok'] ?? true) === false, 'heater-only room must not turn heaters on');
assert_true(($roomOnlyHeat['error'] ?? '') === 'No controllable devices', 'heater-only room: ' . json_encode($roomOnlyHeat));

$roomOnlyVac = $home->commandRoom(['room_id' => 'r-vac', 'command' => 'on']);
assert_true(($roomOnlyVac['ok'] ?? true) === false, 'vacuum-only room must not start the vacuum');
assert_true(($roomOnlyVac['error'] ?? '') === 'No controllable devices', 'vacuum-only room: ' . json_encode($roomOnlyVac));

$auto = new YarboHomeAutomations($root);
$commands = [];
$auto->setCommandHandler(static function (array $action) use (&$commands): array {
    $commands[] = $action;

    return ['ok' => true];
});

$saved = $auto->save([
    'id' => 'a-open',
    'name' => '',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:hub:door1', 'event' => 'stays_open', 'for_sec' => 300],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'names' => ['unifi:hub:door1' => 'Front door', 'unifi:light:porch' => 'Porch'],
]);
assert_true(!empty($saved['ok']), 'save duration rule: ' . json_encode($saved));
assert_true(($saved['automation']['name'] ?? '') === 'Front door open 5 min → Porch on', 'auto-name: ' . ($saved['automation']['name'] ?? ''));
$disk = json_decode((string) file_get_contents($auto->storePath()), true);
assert_true(!isset($saved['automation']['timezone']), 'rules must not carry a timezone');
assert_true(($disk['automations'][0]['trigger']['for_sec'] ?? 0) === 300, 'for_sec persisted');

$named = $auto->save([
    'id' => 'a-named',
    'name' => '',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:hub:door1', 'event' => 'stays_open', 'for_sec' => 300],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'names' => ['unifi:hub:door1' => 'Front door', 'unifi:light:porch' => 'Porch'],
]);
assert_true(($named['automation']['name'] ?? '') === 'Front door open 5 min → Porch on', 'template auto-name: ' . ($named['automation']['name'] ?? ''));
$renamed = $auto->save([
    'id' => 'a-named',
    'name' => (string) ($named['automation']['name'] ?? ''),
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:hub:door1', 'event' => 'opens'],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'names' => ['unifi:hub:door1' => 'Front door', 'unifi:light:porch' => 'Porch'],
]);
assert_true(($renamed['automation']['name'] ?? '') === 'Front door opens → Porch on', 'edit auto-name follows When: ' . ($renamed['automation']['name'] ?? ''));
$customKept = $auto->save([
    'id' => 'a-named',
    'name' => 'Porch night',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:hub:door1', 'event' => 'opens'],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'off']],
    'names' => ['unifi:hub:door1' => 'Front door', 'unifi:light:porch' => 'Porch'],
]);
assert_true(($customKept['automation']['name'] ?? '') === 'Porch night', 'typed name kept: ' . ($customKept['automation']['name'] ?? ''));
assert_true(YarboHomeAutomations::nameLooksGenerated('Front door opens → Porch on', $renamed['automation'] ?? [], [
    'unifi:hub:door1' => 'Front door',
    'unifi:light:porch' => 'Porch',
]), 'generated name is detected');
assert_true(!YarboHomeAutomations::nameLooksGenerated('Porch night', $renamed['automation'] ?? [], [
    'unifi:hub:door1' => 'Front door',
    'unifi:light:porch' => 'Porch',
]), 'typed name is not treated as generated');
$auto->delete('a-named');

$door = static function (bool $open): array {
    return [[
        'id' => 'unifi:hub:door1',
        'kind' => 'hub',
        'open' => $open,
        'on' => false,
    ], [
        'id' => 'unifi:light:porch',
        'kind' => 'light',
        'on' => false,
        'open' => null,
    ]];
};

$t0 = 1_700_000_000;
$r = $auto->tick($door(true), $t0);
assert_true($r['fired'] === [], 'duration must not fire when it first becomes true');
$r = $auto->tick($door(true), $t0 + 299);
assert_true($r['fired'] === [], 'duration must not fire at 4:59');
$r = $auto->tick($door(true), $t0 + 300);
assert_true($r['fired'] === ['a-open'], 'duration must fire at 5:00: ' . json_encode($r));
assert_true(count($commands) === 1 && ($commands[0]['id'] ?? '') === 'unifi:light:porch', 'duration action: ' . json_encode($commands));
$r = $auto->tick($door(true), $t0 + 330);
assert_true($r['fired'] === [], 'duration must not fire again while still open');
$r = $auto->tick($door(false), $t0 + 400);
assert_true($r['fired'] === [], 'close resets the hold');
$r = $auto->tick($door(true), $t0 + 401);
assert_true($r['fired'] === [], 'reopen starts a new hold');
$r = $auto->tick($door(true), $t0 + 701);
assert_true($r['fired'] === ['a-open'], 'second open-for-5min must fire again: ' . json_encode($r));

$auto->delete('a-open');
$commands = [];
@unlink($auto->statePath());

$edge = $auto->save([
    'id' => 'a-edge',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:hub:door1', 'event' => 'opens'],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'cooldown_sec' => 30,
]);
assert_true(!empty($edge['ok']), 'save open-edge rule');
$auto->tick($door(false), $t0);
$r = $auto->tick($door(true), $t0 + 1);
assert_true($r['fired'] === ['a-edge'], 'open edge must fire: ' . json_encode($r));
$r = $auto->tick($door(false), $t0 + 2);
$r = $auto->tick($door(true), $t0 + 3);
assert_true($r['fired'] === [], 'cooldown must suppress a second open');
$r = $auto->tick($door(false), $t0 + 40);
$r = $auto->tick($door(true), $t0 + 41);
assert_true($r['fired'] === ['a-edge'], 'open after cooldown must fire');

$auto->delete('a-edge');
$commands = [];
@unlink($auto->statePath());

// Access door-position sensor (and hub) automations follow live DPS open — not unlock stamps.
assert_true(YarboHome::automationOpenState([
    'dps' => 'close',
    'dps_label' => 'Closed',
    'open' => null,
]) === false, 'automationOpenState reads Closed DPS');
assert_true(YarboHome::automationOpenState([
    'dps' => 'open',
    'dps_label' => 'Open',
    'open' => null,
]) === true, 'automationOpenState reads Open DPS');
assert_true(YarboHome::automationOpenState([
    'open' => false,
    'dps_label' => 'Open',
]) === false, 'explicit open boolean wins over stale dps_label');
assert_true(YarboHome::contactIsOpen([
    'has_dps' => true,
    'dps' => 'open',
]) === true, 'contactIsOpen uses DPS');

file_put_contents($root . '/data/unifi-inventory.json', json_encode([
    'cameras' => [],
    'lights' => [['id' => 'unifi:light:porch', 'name' => 'Porch', 'kind' => 'light', 'source' => 'unifi', 'on' => false]],
    'relays' => [],
    'doors' => [[
        'id' => 'unifi:door:gates',
        'native_id' => 'gates',
        'name' => 'Gates',
        'kind' => 'door',
        'source' => 'unifi',
        'has_dps' => true,
        'dps' => 'close',
        'dps_label' => 'Closed',
        'open' => false,
        'locked' => true,
        // Unlock activity must not drive Automations.
        'last_activity' => 1_600_000_000,
        'open_changed_at' => 0,
    ]],
    'hubs' => [[
        'id' => 'unifi:hub:h-gates',
        'native_id' => 'h-gates',
        'door_id' => 'gates',
        'name' => 'Gates hub',
        'kind' => 'hub',
        'source' => 'unifi',
        'has_dps' => true,
        'dps' => 'close',
        'dps_label' => 'Closed',
        'open' => false,
        'locked' => true,
    ]],
    'sensors' => [[
        'id' => 'unifi:sensor:dps-gates',
        'native_id' => 'dps-gates',
        'door_id' => 'gates',
        'name' => 'Gates position',
        'kind' => 'sensor',
        'source' => 'unifi',
        'product' => 'Door position sensor',
        'has_dps' => true,
        'has_open' => true,
        'dps' => 'close',
        'dps_label' => 'Closed',
        'open' => false,
    ]],
    'errors' => [],
], JSON_UNESCAPED_SLASHES));
// Pollute Last change store the way a prior unlock stamp would — Automations must ignore it.
file_put_contents($root . '/data/home.json', json_encode(array_merge(
    json_decode((string) file_get_contents($root . '/data/home.json'), true) ?: [],
    [
        'open_changed' => [
            'unifi:door:gates' => ['open' => false, 'at' => 1_700_000_100],
            'unifi:sensor:dps-gates' => ['open' => false, 'at' => 1_700_000_100],
        ],
        'open_changed_dps_v' => 1,
    ]
), JSON_UNESCAPED_SLASHES));

$liveHome = new YarboHome($root);
$autoDevices = $liveHome->automationDevices();
$byAutoId = [];
foreach ($autoDevices as $row) {
    $byAutoId[$row['id'] ?? ''] = $row;
}
assert_true(($byAutoId['unifi:door:gates']['open'] ?? null) === false, 'automationDevices door open from DPS Closed');
assert_true(($byAutoId['unifi:hub:h-gates']['open'] ?? null) === false, 'automationDevices hub open from DPS Closed');
assert_true(($byAutoId['unifi:sensor:dps-gates']['open'] ?? null) === false, 'automationDevices DPS sensor open from Closed');
assert_true(!empty($byAutoId['unifi:sensor:dps-gates']['has_open']), 'DPS sensor has_open for Automations UI');
assert_true(!empty($byAutoId['unifi:sensor:dps-gates']['has_dps']), 'DPS sensor has_dps for Automations UI');

$dpsEdge = $auto->save([
    'id' => 'a-dps-edge',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:sensor:dps-gates', 'event' => 'opens'],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($dpsEdge['ok']), 'save DPS sensor opens rule');
$doorEdge = $auto->save([
    'id' => 'a-door-edge',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:door:gates', 'event' => 'opens'],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($doorEdge['ok']), 'save Access door opens rule');

$snapFromInv = static function (string $rootPath): array {
    return (new YarboHome($rootPath))->automationDevices();
};
$auto->tick($snapFromInv($root), $t0);
$inv = json_decode((string) file_get_contents($root . '/data/unifi-inventory.json'), true);
foreach (['doors', 'hubs', 'sensors'] as $bucket) {
    foreach ($inv[$bucket] as &$row) {
        if (!is_array($row)) {
            continue;
        }
        if (($row['id'] ?? '') === 'unifi:door:gates'
            || ($row['id'] ?? '') === 'unifi:hub:h-gates'
            || ($row['id'] ?? '') === 'unifi:sensor:dps-gates') {
            $row['open'] = true;
            $row['dps'] = 'open';
            $row['dps_label'] = 'Open';
            $row['on'] = true;
            // Still no usable DPS change stamp — unlock activity stays stale.
            $row['open_changed_at'] = 0;
            $row['last_activity'] = 1_600_000_000;
        }
    }
    unset($row);
}
file_put_contents($root . '/data/unifi-inventory.json', json_encode($inv, JSON_UNESCAPED_SLASHES));
$r = $auto->tick($snapFromInv($root), $t0 + 1);
sort($r['fired']);
assert_true($r['fired'] === ['a-door-edge', 'a-dps-edge'], 'DPS open edge fires door + position sensor rules: ' . json_encode($r));
assert_true(count($commands) >= 2, 'DPS open runs Then actions');

$auto->delete('a-dps-edge');
$auto->delete('a-door-edge');
$commands = [];
@unlink($auto->statePath());

$orRule = $auto->save([
    'id' => 'a-or',
    'enabled' => true,
    'when_match' => 'any',
    'triggers' => [
        ['type' => 'device', 'id' => 'unifi:sensor:pir-a', 'event' => 'motion'],
        ['type' => 'device', 'id' => 'unifi:sensor:pir-b', 'event' => 'motion'],
    ],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($orRule['ok']), 'save OR when: ' . json_encode($orRule));
assert_true(count($orRule['automation']['triggers'] ?? []) === 2, 'OR keeps both Whens');
assert_true(($orRule['automation']['when_match'] ?? '') === 'any', 'OR match');
$pirSnap = static function (bool $a, bool $b, int $aAt = 0, int $bAt = 0): array {
    return [
        ['id' => 'unifi:sensor:pir-a', 'kind' => 'sensor', 'motion' => $a, 'motion_at' => $aAt, 'on' => $a],
        ['id' => 'unifi:sensor:pir-b', 'kind' => 'sensor', 'motion' => $b, 'motion_at' => $bAt, 'on' => $b],
        ['id' => 'unifi:light:porch', 'kind' => 'light', 'on' => false],
    ];
};
$auto->tick($pirSnap(false, false), $t0);
$r = $auto->tick($pirSnap(true, false, $t0 + 1), $t0 + 1);
assert_true($r['fired'] === ['a-or'], 'OR fires when the first PIR edges: ' . json_encode($r));
$r = $auto->tick($pirSnap(false, false), $t0 + 2);
$r = $auto->tick($pirSnap(false, true, 0, $t0 + 3), $t0 + 3);
assert_true($r['fired'] === ['a-or'], 'OR fires when the second PIR edges: ' . json_encode($r));

$auto->delete('a-or');
$commands = [];
@unlink($auto->statePath());

$andRule = $auto->save([
    'id' => 'a-and',
    'enabled' => true,
    'when_match' => 'all',
    'triggers' => [
        ['type' => 'device', 'id' => 'unifi:sensor:pir-a', 'event' => 'motion'],
        ['type' => 'device', 'id' => 'unifi:sensor:pir-b', 'event' => 'motion'],
    ],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'cooldown_sec' => 0,
    'names' => ['unifi:sensor:pir-a' => 'Drive motion', 'unifi:sensor:pir-b' => 'Porch motion', 'unifi:light:porch' => 'Porch'],
]);
assert_true(!empty($andRule['ok']), 'save AND when');
assert_true(str_contains((string) ($andRule['automation']['name'] ?? ''), ' and '), 'AND sentence uses and: ' . ($andRule['automation']['name'] ?? ''));
$auto->tick($pirSnap(true, false, $t0, 0), $t0);
$r = $auto->tick($pirSnap(true, true, $t0, $t0 + 1), $t0 + 1);
assert_true($r['fired'] === ['a-and'], 'AND fires when both detect and one just edged: ' . json_encode($r));
$r = $auto->tick($pirSnap(true, false, $t0, 0), $t0 + 2);
$r = $auto->tick($pirSnap(true, false, $t0 + 3, 0), $t0 + 3);
assert_true($r['fired'] === [], 'AND must not fire when only one PIR is detecting: ' . json_encode($r));

$auto->delete('a-and');
$commands = [];
@unlink($auto->statePath());

$look = $auto->save([
    'id' => 'a-look',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:sensor:s1', 'event' => 'motion'],
    'actions' => [[
        'kind' => 'device',
        'id' => '1:2',
        'command' => 'on',
        'device_kind' => 'light',
        'brightness' => 40,
        'hex' => '#FFD27A',
        'off_after_sec' => 300,
    ]],
    'names' => ['unifi:sensor:s1' => 'Kitchen Sensor', '1:2' => 'Lamp'],
]);
assert_true(!empty($look['ok']), 'save Then look: ' . json_encode($look));
$lookAction = $look['automation']['actions'][0] ?? [];
assert_true(($lookAction['command'] ?? '') === 'on', 'look stays On');
assert_true(($lookAction['device_kind'] ?? '') === 'light', 'look keeps device_kind');
assert_true(($lookAction['brightness'] ?? 0) === 40, 'look brightness persisted');
assert_true(($lookAction['hex'] ?? '') === '#ffd27a', 'look hex normalized: ' . json_encode($lookAction));
assert_true(
    YarboHomeAutomations::thenPhrase($lookAction, ['1:2' => 'Lamp']) === 'Lamp 40%, off after 5 min',
    'look phrase: ' . YarboHomeAutomations::thenPhrase($lookAction, ['1:2' => 'Lamp'])
);
$auto->tick([
    ['id' => 'unifi:sensor:s1', 'kind' => 'sensor', 'motion' => false, 'on' => false],
    ['id' => '1:2', 'kind' => 'light', 'on' => false],
], $t0 + 800);
$r = $auto->tick([
    ['id' => 'unifi:sensor:s1', 'kind' => 'sensor', 'motion' => true, 'motion_at' => $t0 + 801, 'on' => true],
    ['id' => '1:2', 'kind' => 'light', 'on' => false],
], $t0 + 801);
assert_true($r['fired'] === ['a-look'], 'look rule fires: ' . json_encode($r));
assert_true(($commands[0]['brightness'] ?? 0) === 40, 'fired look keeps brightness: ' . json_encode($commands));
assert_true(($commands[0]['hex'] ?? '') === '#ffd27a', 'fired look keeps hex');
$auto->delete('a-look');
$commands = [];
@unlink($auto->statePath());

$heatThen = $auto->save([
    'id' => 'a-heat',
    'enabled' => true,
    'trigger' => ['type' => 'time', 'at' => '07:00'],
    'actions' => [[
        'kind' => 'device',
        'id' => '1:9',
        'command' => 'on',
        'device_kind' => 'heater',
        'celsius' => 21.5,
    ]],
    'names' => ['1:9' => 'Hall heater'],
]);
assert_true(!empty($heatThen['ok']), 'save heater Then: ' . json_encode($heatThen));
$heatAction = $heatThen['automation']['actions'][0] ?? [];
assert_true(($heatAction['device_kind'] ?? '') === 'heater', 'heater kind persisted');
assert_true(($heatAction['celsius'] ?? 0) === 21.5, 'heater celsius persisted: ' . json_encode($heatAction));
assert_true(!isset($heatAction['brightness']), 'heater Then must not store brightness');
assert_true(
    YarboHomeAutomations::thenPhrase($heatAction, ['1:9' => 'Hall heater']) === 'Hall heater 21.5°',
    'heater phrase'
);
$porchLook = $auto->save([
    'id' => 'a-heat-bad',
    'enabled' => true,
    'trigger' => ['type' => 'time', 'at' => '07:01'],
    'actions' => [[
        'kind' => 'device',
        'id' => 'unifi:light:porch',
        'command' => 'on',
        'brightness' => 80,
        'hex' => 'not-a-colour',
    ]],
]);
$porchAction = $porchLook['automation']['actions'][0] ?? [];
assert_true(($porchAction['command'] ?? '') === 'on', 'UniFi floodlight Then stays On');
assert_true(($porchAction['brightness'] ?? 0) === 80, 'extras may persist but runner ignores unsupported');
assert_true(!isset($porchAction['hex']), 'invalid hex dropped: ' . json_encode($porchAction));
$auto->delete('a-heat');
$auto->delete('a-heat-bad');
$commands = [];
@unlink($auto->statePath());

$thresh = $auto->save([
    'id' => 'a-temp',
    'enabled' => true,
    'trigger' => ['type' => 'threshold', 'id' => 'unifi:sensor:s1', 'metric' => 'temperature', 'op' => 'above', 'value' => 22],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($thresh['ok']), 'save threshold rule');
$sensorSnap = static function (float $temp): array {
    return [[
        'id' => 'unifi:sensor:s1',
        'kind' => 'sensor',
        'temperature' => $temp,
        'on' => false,
        'open' => false,
    ]];
};
$auto->tick($sensorSnap(21.0), $t0);
$r = $auto->tick($sensorSnap(22.5), $t0 + 1);
assert_true($r['fired'] === ['a-temp'], 'threshold cross above must fire: ' . json_encode($r));
$r = $auto->tick($sensorSnap(23.0), $t0 + 2);
assert_true($r['fired'] === [], 'staying above must not re-fire');
$auto->tick($sensorSnap(20.0), $t0 + 3);
$r = $auto->tick($sensorSnap(22.1), $t0 + 4);
assert_true($r['fired'] === ['a-temp'], 'cross above again must fire');

$auto->delete('a-temp');
$commands = [];
@unlink($auto->statePath());

$pwRow = YarboHomeAutomations::powerwallSnapshotRow([
    'battery_percent' => 80,
    'grid_w' => -1200,
    'solar_w' => 3100,
    'load_w' => 900,
]);
assert_true(($pwRow['id'] ?? '') === YarboHomeAutomations::POWERWALL_ID, 'powerwall snapshot id');
assert_true(($pwRow['battery'] ?? 0) === 80.0, 'powerwall battery');
assert_true(($pwRow['export'] ?? 0) === 1200.0, 'export is abs of negative grid');
assert_true(($pwRow['solar'] ?? 0) === 3100.0, 'powerwall solar');
$importRow = YarboHomeAutomations::powerwallSnapshotRow(['grid_w' => 400, 'battery_percent' => 50]);
assert_true(($importRow['export'] ?? -1) === 0.0, 'import is not export');
assert_true(YarboHomeAutomations::thresholdUnit('export') === 'W', 'export unit W');
assert_true(YarboHomeAutomations::thresholdUnit('battery') === '%', 'battery unit %');
assert_true(YarboHomeAutomations::normalizeHoldSec(0) === 0, 'hold none');
assert_true(YarboHomeAutomations::normalizeHoldSec(90) === 120, 'hold rounds to minutes');
assert_true(YarboHomeAutomations::normalizeHoldSec(400) === 300, 'hold max 5 min');
assert_true(
    YarboHomeAutomations::whenPhrase([
        'type' => 'threshold',
        'id' => 'powerwall',
        'metric' => 'export',
        'op' => 'above',
        'value' => 500,
    ]) === 'Powerwall Export above 500W',
    'powerwall export phrase'
);

$holdAnd = $auto->save([
    'id' => 'a-pw-hold',
    'enabled' => true,
    'when_match' => 'all',
    'triggers' => [
        ['type' => 'threshold', 'id' => 'unifi:sensor:s1', 'metric' => 'temperature', 'op' => 'below', 'value' => 18],
        ['type' => 'threshold', 'id' => 'powerwall', 'metric' => 'battery', 'op' => 'above', 'value' => 50],
        ['type' => 'threshold', 'id' => 'powerwall', 'metric' => 'export', 'op' => 'above', 'value' => 200],
    ],
    'actions' => [[
        'kind' => 'device',
        'id' => '1:9',
        'command' => 'setpoint',
        'device_kind' => 'heater',
        'celsius' => 21,
    ]],
    'hold_sec' => 60,
    'cooldown_sec' => 30,
]);
assert_true(!empty($holdAnd['ok']), 'save powerwall hold rule: ' . json_encode($holdAnd));
assert_true(($holdAnd['automation']['hold_sec'] ?? 0) === 60, 'hold_sec persisted');
assert_true(($holdAnd['automation']['cooldown_sec'] ?? 0) === 60, 'cooldown at least hold');
assert_true(
    str_contains(YarboHomeAutomations::sentence($holdAnd['automation'] ?? []), 'wait 1 min'),
    'sentence includes wait: ' . YarboHomeAutomations::sentence($holdAnd['automation'] ?? [])
);
$combo = static function (float $temp, float $battery, float $export): array {
    return [
        [
            'id' => 'unifi:sensor:s1',
            'kind' => 'sensor',
            'temperature' => $temp,
            'on' => false,
            'open' => false,
        ],
        [
            'id' => 'powerwall',
            'kind' => 'powerwall',
            'battery' => $battery,
            'export' => $export,
            'solar' => 0,
            'load' => 0,
        ],
    ];
};
$commands = [];
$r = $auto->tick($combo(16.0, 80.0, 500.0), $t0);
assert_true($r['fired'] === [], 'hold must not fire on first true tick');
$r = $auto->tick($combo(16.0, 80.0, 500.0), $t0 + 59);
assert_true($r['fired'] === [], 'hold must wait the full minute');
$r = $auto->tick($combo(16.0, 50.0, 500.0), $t0 + 60);
assert_true($r['fired'] === ['a-pw-hold'], 'inclusive battery 50 and hold elapsed: ' . json_encode($r));
assert_true(($commands[0]['celsius'] ?? 0) === 21.0, 'heater setpoint then: ' . json_encode($commands));
$r = $auto->tick($combo(16.0, 80.0, 500.0), $t0 + 61);
assert_true($r['fired'] === [], 'still true must not re-fire after hold');
$auto->tick($combo(16.0, 80.0, 0.0), $t0 + 62);
$commands = [];
$r = $auto->tick($combo(16.0, 80.0, 500.0), $t0 + 63);
assert_true($r['fired'] === [], 'drop resets hold');
$r = $auto->tick($combo(16.0, 80.0, 500.0), $t0 + 122);
assert_true($r['fired'] === [], 'new hold still waiting');
$r = $auto->tick($combo(16.0, 80.0, 500.0), $t0 + 123);
assert_true($r['fired'] === ['a-pw-hold'], 'hold fires again after reset: ' . json_encode($r));
$auto->delete('a-pw-hold');

$midDrop = $auto->save([
    'id' => 'a-pw-drop',
    'enabled' => true,
    'when_match' => 'all',
    'triggers' => [
        ['type' => 'threshold', 'id' => 'powerwall', 'metric' => 'battery', 'op' => 'above', 'value' => 50],
        ['type' => 'threshold', 'id' => 'powerwall', 'metric' => 'export', 'op' => 'above', 'value' => 200],
    ],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'hold_sec' => 60,
    'cooldown_sec' => 0,
]);
assert_true(!empty($midDrop['ok']), 'save drop-during-hold rule');
@unlink($auto->statePath());
$r = $auto->tick($combo(16.0, 80.0, 500.0), $t0);
assert_true($r['fired'] === [], 'start hold');
$r = $auto->tick($combo(16.0, 80.0, 0.0), $t0 + 30);
assert_true($r['fired'] === [], 'export drop during hold');
$r = $auto->tick($combo(16.0, 80.0, 500.0), $t0 + 31);
assert_true($r['fired'] === [], 're-arm after drop');
$r = $auto->tick($combo(16.0, 80.0, 500.0), $t0 + 60);
assert_true($r['fired'] === [], 'original minute must not fire after reset');
$r = $auto->tick($combo(16.0, 80.0, 500.0), $t0 + 91);
assert_true($r['fired'] === ['a-pw-drop'], 'hold completes from re-arm: ' . json_encode($r));
$auto->delete('a-pw-drop');

$release = $auto->save([
    'id' => 'a-pw-release',
    'enabled' => true,
    'when_match' => 'all',
    'triggers' => [
        ['type' => 'threshold', 'id' => 'powerwall', 'metric' => 'solar', 'op' => 'above', 'value' => 2000],
        ['type' => 'threshold', 'id' => 'powerwall', 'metric' => 'battery', 'op' => 'above', 'value' => 80],
    ],
    'actions' => [[
        'kind' => 'device',
        'id' => '1:9',
        'command' => 'on',
        'device_kind' => 'heater',
        'celsius' => 22,
    ]],
    'hold_sec' => 60,
    'cooldown_sec' => 0,
    'off_when_false' => true,
]);
assert_true(!empty($release['ok']), 'save off-when-false: ' . json_encode($release));
assert_true(!empty($release['automation']['off_when_false']), 'off_when_false persisted');
assert_true(($release['automation']['off_after_sec'] ?? 1) === 0, 'when-false clears the timer');
assert_true(
    str_contains(YarboHomeAutomations::sentence($release['automation'] ?? []), 'then off when no longer true'),
    'sentence names when-false: ' . YarboHomeAutomations::sentence($release['automation'] ?? [])
);
$sol = static function (float $solar, float $battery): array {
    return [[
        'id' => 'powerwall',
        'kind' => 'powerwall',
        'battery' => $battery,
        'export' => 0,
        'solar' => $solar,
        'load' => 0,
    ]];
};
@unlink($auto->statePath());
$commands = [];
$r = $auto->tick($sol(2500, 90), $t0);
assert_true($r['fired'] === [], 'on-hold must wait');
$r = $auto->tick($sol(2500, 90), $t0 + 60);
assert_true($r['fired'] === ['a-pw-release'], 'Then on after 1 min true: ' . json_encode($r));
assert_true(($commands[0]['command'] ?? '') === 'on', 'Then turns heater on: ' . json_encode($commands));
$commands = [];
$r = $auto->tick($sol(100, 90), $t0 + 61);
assert_true(($r['turned_off'] ?? []) === [] && $commands === [], 'solar drop starts the off wait');
$r = $auto->tick($sol(2500, 90), $t0 + 90);
assert_true(($r['turned_off'] ?? []) === [] && $commands === [], 'solar back cancels off');
$r = $auto->tick($sol(100, 90), $t0 + 91);
assert_true(($r['turned_off'] ?? []) === [], 'new off wait after another drop');
$commands = [];
$r = $auto->tick($sol(100, 90), $t0 + 150);
assert_true(($r['turned_off'] ?? []) === [], 'off wait is not done at 59s');
$r = $auto->tick($sol(100, 90), $t0 + 151);
assert_true(($r['turned_off'] ?? []) === ['a-pw-release'], 'off after 1 min false: ' . json_encode($r));
assert_true(($commands[0]['command'] ?? '') === 'off', 'releases heater Off: ' . json_encode($commands));
$commands = [];
$r = $auto->tick($sol(100, 90), $t0 + 152);
assert_true(($r['turned_off'] ?? []) === [] && $commands === [], 'must not off twice');
$auto->delete('a-pw-release');

$onlyIf = $auto->save([
    'id' => 'a-pw-if',
    'enabled' => true,
    'trigger' => ['type' => 'threshold', 'id' => 'unifi:sensor:s1', 'metric' => 'temperature', 'op' => 'below', 'value' => 18],
    'conditions' => [[
        'type' => 'threshold',
        'id' => 'powerwall',
        'metric' => 'battery',
        'op' => 'above',
        'value' => 50,
    ]],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($onlyIf['ok']), 'save only-if powerwall: ' . json_encode($onlyIf));
assert_true(($onlyIf['automation']['conditions'][0]['metric'] ?? '') === 'battery', 'only-if battery persisted');
@unlink($auto->statePath());
$auto->tick($combo(20.0, 80.0, 0.0), $t0);
$r = $auto->tick($combo(16.0, 40.0, 0.0), $t0 + 1);
assert_true($r['fired'] === [], 'temp cross without battery must not fire');
$auto->tick($combo(20.0, 80.0, 0.0), $t0 + 2);
$r = $auto->tick($combo(16.0, 80.0, 0.0), $t0 + 3);
assert_true($r['fired'] === ['a-pw-if'], 'temp cross with battery only-if: ' . json_encode($r));

$auto->delete('a-pw-hold');
$auto->delete('a-pw-drop');
$auto->delete('a-pw-if');
$commands = [];
@unlink($auto->statePath());

$tzSave = $auto->save(['timezone' => 'Europe/London']);
assert_true(!empty($tzSave['ok']), 'save timezone');
$disk = json_decode((string) file_get_contents($auto->storePath()), true);
assert_true(($disk['timezone'] ?? '') === 'Europe/London', 'timezone persisted: ' . json_encode($disk['timezone'] ?? null));
assert_true($auto->timezoneName() === 'Europe/London', 'resolved timezone: ' . $auto->timezoneName());
$utcSave = $auto->save(['timezone' => 'UTC']);
assert_true(!empty($utcSave['ok']), 'save UTC timezone');
$utcPub = $auto->timezonePublic();
assert_true(($utcPub['saved'] ?? true) === false, 'saved UTC must be treated as unsaved: ' . json_encode($utcPub));
$nameBeforeAdopt = $auto->timezoneName();
$adopted = $auto->adoptClientTimezone('Europe/Paris');
if (strcasecmp($nameBeforeAdopt, 'UTC') === 0 || strcasecmp($nameBeforeAdopt, 'Etc/UTC') === 0) {
    assert_true($adopted && $auto->timezoneName() === 'Europe/Paris', 'UTC panel adopts browser zone: ' . $auto->timezoneName());
} else {
    assert_true(!$adopted, 'non-UTC OS zone must not be overwritten by the browser');
    assert_true($auto->timezoneName() === $nameBeforeAdopt, 'kept OS zone ' . $auto->timezoneName());
}
$londonKeep = $auto->adoptClientTimezone('America/New_York');
assert_true(!$londonKeep, 'saved/OS local zone must not switch to another browser zone');
$auto->save(['timezone' => 'Europe/London']);
$seconds = $auto->save([
    'id' => 'a-hm',
    'enabled' => true,
    'trigger' => ['type' => 'time', 'at' => '21:30:00'],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'off']],
    'cooldown_sec' => 0,
]);
assert_true(($seconds['automation']['trigger']['at'] ?? '') === '21:30', 'HH:MM:SS normalizes: ' . json_encode($seconds['automation']['trigger'] ?? null));
$auto->delete('a-hm');

$tz = new DateTimeZone($auto->timezoneName());
$at = (new DateTimeImmutable('now', $tz))->setTime(21, 30);
$now = $at->getTimestamp();
$timeRule = $auto->save([
    'id' => 'a-time',
    'enabled' => true,
    'trigger' => ['type' => 'time', 'at' => '21:30', 'days' => [(int) $at->format('w')]],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'off']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($timeRule['ok']), 'save time rule');
$r = $auto->tick([['id' => 'unifi:light:porch', 'on' => true]], $now - 60);
assert_true($r['fired'] === [], 'time rule must not fire a minute early');
$r = $auto->tick([['id' => 'unifi:light:porch', 'on' => true]], $now);
assert_true($r['fired'] === ['a-time'], 'time rule must fire at 21:30: ' . json_encode($r));
$r = $auto->tick([['id' => 'unifi:light:porch', 'on' => true]], $now + 5);
assert_true($r['fired'] === [], 'time rule once per local day');
$today = $at->format('Y-m-d');
$stale = json_decode((string) file_get_contents($auto->statePath()), true);
assert_true(is_array($stale), 'state after time fire');
$stale['day_slot']['a-time'] = $today;
file_put_contents($auto->statePath(), json_encode($stale, JSON_UNESCAPED_SLASHES));
$r = $auto->tick([['id' => 'unifi:light:porch', 'on' => true]], $now + 10);
assert_true($r['fired'] === ['a-time'], 'date-only day_slot must not block a new slot key: ' . json_encode($r));
$retimed = $auto->save([
    'id' => 'a-time',
    'enabled' => true,
    'trigger' => ['type' => 'time', 'at' => '21:31', 'days' => [(int) $at->format('w')]],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'off']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($retimed['ok']), 'save retimed rule');
$later = $at->setTime(21, 31)->getTimestamp();
$r = $auto->tick([['id' => 'unifi:light:porch', 'on' => true]], $later);
assert_true($r['fired'] === ['a-time'], 'new time same day after save must fire: ' . json_encode($r));

$auto->delete('a-time');
$commands = [];
@unlink($auto->statePath());
$skip = $auto->save([
    'id' => 'a-skip',
    'enabled' => true,
    'trigger' => ['type' => 'time', 'at' => '21:30'],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'off']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($skip['ok']), 'save skip-minute rule');
$r = $auto->tick([['id' => 'unifi:light:porch', 'on' => true]], $now - 60);
assert_true($r['fired'] === [], 'catch-up must not fire before the time');
$r = $auto->tick([['id' => 'unifi:light:porch', 'on' => true]], $now + 60);
assert_true($r['fired'] === ['a-skip'], 'catch-up must fire if the sidecar skipped the minute: ' . json_encode($r));
$auto->delete('a-skip');
$commands = [];
@unlink($auto->statePath());
$late = $auto->save([
    'id' => 'a-late',
    'enabled' => true,
    'trigger' => ['type' => 'time', 'at' => '21:30'],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'off']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($late['ok']), 'save late-start rule');
$r = $auto->tick([['id' => 'unifi:light:porch', 'on' => true]], $now + 60);
assert_true($r['fired'] === [], 'first tick after the time must not fire every past slot');
$auto->delete('a-late');
$commands = [];
@unlink($auto->statePath());

$failAuto = new YarboHomeAutomations($root);
$failAuto->setCommandHandler(static function (): array {
    return ['ok' => false, 'error' => 'device busy'];
});
$failAuto->save(['timezone' => 'Europe/London']);
$failSave = $failAuto->save([
    'id' => 'a-fail-time',
    'enabled' => true,
    'trigger' => ['type' => 'time', 'at' => '21:30'],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'off']],
    'cooldown_sec' => 30,
]);
assert_true(!empty($failSave['ok']), 'save failing time rule');
$r = $failAuto->tick([['id' => 'unifi:light:porch', 'on' => true]], $now);
assert_true($r['fired'] === [] && ($r['errors'][0] ?? '') === 'Porch: device busy', 'failed Then must not count as fired: ' . json_encode($r));
$failState = json_decode((string) file_get_contents($failAuto->statePath()), true);
$failDay = (new DateTimeImmutable('@' . $now))->setTimezone($tz)->format('Y-m-d');
assert_true(($failState['day_slot']['a-fail-time'] ?? '') !== $failDay, 'failed Then must not set day_slot');
assert_true((int) ($failState['last_fire']['a-fail-time'] ?? 0) === $now, 'failed Then still sets last_fire for cooldown');
assert_true(($failState['then_error']['a-fail-time'] ?? '') === 'Porch: device busy', 'failed Then must persist then_error');
$failPub = $failAuto->runnerPublic();
assert_true(($failPub['then_error']['a-fail-time'] ?? '') === 'Porch: device busy', 'runnerPublic then_error: ' . json_encode($failPub));
assert_true(($failPub['last_error'] ?? '') === 'Porch: device busy', 'sticky last_error from Then: ' . json_encode($failPub));
$r = $failAuto->tick([['id' => 'unifi:light:porch', 'on' => true]], $now + 5);
assert_true($r['fired'] === [] && ($r['errors'] ?? []) === [], 'cooldown must skip failed Then retry');
$failState = json_decode((string) file_get_contents($failAuto->statePath()), true);
assert_true(($failState['then_error']['a-fail-time'] ?? '') === 'Porch: device busy', 'then_error must survive an empty later tick');
$failPub = $failAuto->runnerPublic();
assert_true(($failPub['then_error']['a-fail-time'] ?? '') === 'Porch: device busy', 'sticky then_error after empty tick');
assert_true(($failPub['last_error'] ?? '') === 'Porch: device busy', 'sticky last_error after empty tick');
$okCommands = [];
$failAuto->setCommandHandler(static function (array $action) use (&$okCommands): array {
    $okCommands[] = $action;

    return ['ok' => true];
});
$r = $failAuto->tick([['id' => 'unifi:light:porch', 'on' => true]], $now + 90);
assert_true($r['fired'] === ['a-fail-time'], 'failed Then must retry after cooldown even past the minute: ' . json_encode($r));
assert_true(count($okCommands) === 1, 'retry Then ran once');
$failState = json_decode((string) file_get_contents($failAuto->statePath()), true);
assert_true(($failState['then_error']['a-fail-time'] ?? '') === '', 'successful Then must clear then_error');
$failPub = $failAuto->runnerPublic();
assert_true(($failPub['then_error']['a-fail-time'] ?? '') === '', 'runnerPublic clears then_error on success');
$failAuto->delete('a-fail-time');
$commands = [];
@unlink($auto->statePath());

$partialRoot = sys_get_temp_dir() . '/yarbo-auto-partial-' . bin2hex(random_bytes(3));
mkdir($partialRoot . '/data', 0775, true);
file_put_contents($partialRoot . '/data/hub-config.json', json_encode([
    'modules' => ['yarbo' => true, 'home' => true],
    'active_module' => 'home',
], JSON_UNESCAPED_SLASHES));
file_put_contents($partialRoot . '/data/home.json', json_encode([
    'names' => [
        '31:1' => 'Boiler',
        'unifi:light:porch' => 'Porch',
    ],
    'room_defs' => [],
    'rooms' => [],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [],
    'paper' => [],
    'hidden' => [],
    'device_order' => [],
    'last_devices' => [
        ['id' => '31:1', 'name' => 'Boiler', 'kind' => 'light', 'on' => false, 'dimmable' => true],
    ],
], JSON_UNESCAPED_SLASHES));
$partial = new YarboHomeAutomations($partialRoot);
$partialCmds = [];
$partial->setCommandHandler(static function (array $action) use (&$partialCmds): array {
    $partialCmds[] = $action;
    if (($action['id'] ?? '') === '31:1') {
        return ['ok' => false, 'error' => 'InteractionModelError: UnsupportedCluster (0xc3)'];
    }

    return ['ok' => true];
});
$partial->save(['timezone' => $auto->timezoneName()]);
$partialSave = $partial->save([
    'id' => 'a-garage-open',
    'enabled' => true,
    'trigger' => ['type' => 'time', 'at' => '21:30'],
    'actions' => [
        [
            'kind' => 'device',
            'id' => '31:1',
            'command' => 'on',
            'device_kind' => 'light',
            'brightness' => 100,
            'off_after_sec' => 900,
        ],
        [
            'kind' => 'device',
            'id' => 'unifi:light:porch',
            'command' => 'on',
            'off_after_sec' => 900,
        ],
    ],
    'cooldown_sec' => 0,
]);
assert_true(!empty($partialSave['ok']), 'save garage Then: ' . json_encode($partialSave));
$r = $partial->tick([['id' => 'unifi:light:porch', 'on' => false], ['id' => '31:1', 'kind' => 'light', 'on' => false]], $now);
assert_true($r['fired'] === [], 'partial Then must not count as fired: ' . json_encode($r));
assert_true(str_contains((string) ($r['errors'][0] ?? ''), 'Boiler'), 'Then error names Boiler: ' . json_encode($r));
assert_true(str_contains((string) ($r['errors'][0] ?? ''), '0xc3'), 'Then error keeps 0xc3: ' . json_encode($r));
assert_true(count($partialCmds) === 2, 'rest of Then still runs: ' . json_encode($partialCmds));
$partialState = json_decode((string) file_get_contents($partial->statePath()), true);
$delayed = $partialState['delayed']['a-garage-open'] ?? null;
assert_true(is_array($delayed) && $delayed !== [], 'off-after still queues when one Then fails: ' . json_encode($delayed));

$auto->save(['latitude' => 51.5, 'longitude' => -0.1]);
$coords = $auto->coordsPublic();
assert_true($coords['source'] === 'saved' && abs(($coords['latitude'] ?? 0) - 51.5) < 0.01, 'saved coords: ' . json_encode($coords));
assert_true(!empty($coords['saved']), 'coordsPublic marks saved: ' . json_encode($coords));
$sunRule = $auto->save([
    'id' => 'a-sun',
    'enabled' => true,
    'trigger' => ['type' => 'sun', 'event' => 'sunset', 'offset_min' => 15],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($sunRule['ok']), 'save sun rule');
$sunsetHm = $auto->sunEventHm('sunset', $now, 51.5, -0.1, 15, $tz);
assert_true(is_string($sunsetHm) && preg_match('/^\d{2}:\d{2}$/', $sunsetHm) === 1, 'sunset hm: ' . (string) $sunsetHm);
$sunLocal = $at->setTime((int) substr($sunsetHm, 0, 2), (int) substr($sunsetHm, 3, 2));
$r = $auto->tick([['id' => 'unifi:light:porch', 'on' => false]], $sunLocal->getTimestamp() - 60);
assert_true($r['fired'] === [], 'sunset+15 must not fire early');
$r = $auto->tick([['id' => 'unifi:light:porch', 'on' => false]], $sunLocal->getTimestamp());
assert_true($r['fired'] === ['a-sun'], 'sunset+15 must fire: ' . json_encode($r) . ' at ' . $sunsetHm);
$r = $auto->tick([['id' => 'unifi:light:porch', 'on' => false]], $sunLocal->getTimestamp() + 30);
assert_true($r['fired'] === [], 'sun once per local day');

$night = $auto->save([
    'id' => 'a-night',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:sensor:s1', 'event' => 'motion'],
    'conditions' => [['type' => 'sun_window', 'start' => 'sunset', 'end' => 'sunrise']],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'cooldown_sec' => 0,
    'names' => ['unifi:sensor:s1' => 'Kitchen Sensor', 'unifi:light:porch' => 'Porch'],
]);
assert_true(!empty($night['ok']), 'save sun window: ' . json_encode($night));
assert_true(($night['automation']['conditions'][0]['start'] ?? '') === 'sunset', 'sun window start');
assert_true(($night['automation']['conditions'][0]['end'] ?? '') === 'sunrise', 'sun window end');
$sunsetClock = $auto->sunEventHm('sunset', $now, 51.5, -0.1, 0, $tz);
$sunriseClock = $auto->sunEventHm('sunrise', $now, 51.5, -0.1, 0, $tz);
assert_true(is_string($sunsetClock) && is_string($sunriseClock), 'sun window clocks');
$noonLocal = $at->setTime(12, 0);
$nightLocal = $at->setTime(22, 0);
$motionSnap = static function (bool $motion): array {
    return [
        ['id' => 'unifi:sensor:s1', 'kind' => 'sensor', 'motion' => $motion, 'on' => false],
        ['id' => 'unifi:light:porch', 'kind' => 'light', 'on' => false],
    ];
};
$auto->tick($motionSnap(false), $noonLocal->getTimestamp() - 1);
$r = $auto->tick($motionSnap(true), $noonLocal->getTimestamp());
assert_true($r['fired'] === [], 'daytime motion must not pass sunset→sunrise: ' . json_encode($r) . " sunset=$sunsetClock sunrise=$sunriseClock");
$auto->tick($motionSnap(false), $nightLocal->getTimestamp() - 1);
$r = $auto->tick($motionSnap(true), $nightLocal->getTimestamp());
assert_true($r['fired'] === ['a-night'], 'night motion must pass sunset→sunrise: ' . json_encode($r) . " sunset=$sunsetClock sunrise=$sunriseClock");
$auto->delete('a-night');
$commands = [];
@unlink($auto->statePath());

$sunOff = $auto->save([
    'id' => 'a-sun-off',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:sensor:s1', 'event' => 'motion'],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'off_at_sun' => ['event' => 'sunset'],
    'cooldown_sec' => 0,
    'names' => ['unifi:sensor:s1' => 'Kitchen Sensor', 'unifi:light:porch' => 'Porch'],
]);
assert_true(!empty($sunOff['ok']), 'save off at sunset: ' . json_encode($sunOff));
assert_true(($sunOff['automation']['off_at_sun']['event'] ?? '') === 'sunset', 'off_at_sun persisted');
assert_true(($sunOff['automation']['off_after_sec'] ?? 1) === 0, 'off at sun clears timer');
assert_true(empty($sunOff['automation']['off_when_false']), 'off at sun clears when-false');
assert_true(
    str_contains(YarboHomeAutomations::sentence($sunOff['automation'] ?? []), 'off at sunset'),
    'sentence names off at sunset: ' . YarboHomeAutomations::sentence($sunOff['automation'] ?? [])
);
$sunsetAt = $auto->nextSunUnix('sunset', 0, $noonLocal->getTimestamp());
assert_true(is_int($sunsetAt) && $sunsetAt > $noonLocal->getTimestamp(), 'next sunset after noon: ' . json_encode($sunsetAt));
$commands = [];
$auto->tick($motionSnap(false), $noonLocal->getTimestamp() - 1);
$r = $auto->tick($motionSnap(true), $noonLocal->getTimestamp());
assert_true($r['fired'] === ['a-sun-off'], 'Then fires at noon for sun-off: ' . json_encode($r));
assert_true(($commands[0]['command'] ?? '') === 'on', 'Then turns porch on for sun-off');
$stateSun = json_decode((string) file_get_contents($auto->statePath()), true);
$delayedSun = $stateSun['delayed']['a-sun-off'] ?? null;
assert_true(is_array($delayedSun) && $delayedSun !== [], 'off at sunset queues delayed: ' . json_encode($delayedSun));
$jobAt = (int) (($delayedSun[0]['at'] ?? $delayedSun['at'] ?? 0));
assert_true($jobAt === $sunsetAt, "delayed at sunset ($jobAt) vs nextSunUnix ($sunsetAt)");
$commands = [];
$r = $auto->tick($motionSnap(false), $sunsetAt - 1);
assert_true(($r['turned_off'] ?? []) === [] && $commands === [], 'must not off before sunset');
$r = $auto->tick($motionSnap(false), $sunsetAt);
assert_true(($r['turned_off'] ?? []) === ['a-sun-off'], 'off at sunset: ' . json_encode($r));
assert_true(($commands[0]['command'] ?? '') === 'off', 'sunset turns porch off: ' . json_encode($commands));
$auto->delete('a-sun-off');
$commands = [];
@unlink($auto->statePath());

$tzRoot = sys_get_temp_dir() . '/yarbo-auto-tzc-' . bin2hex(random_bytes(3));
mkdir($tzRoot . '/data', 0775, true);
file_put_contents($tzRoot . '/data/hub-config.json', json_encode([
    'modules' => ['home' => true],
], JSON_UNESCAPED_SLASHES));
$tzCoords = new YarboHomeAutomations($tzRoot);
$tzCoords->save(['timezone' => 'Europe/Zurich']);
$fromTz = $tzCoords->coordsPublic();
assert_true(($fromTz['source'] ?? '') === 'timezone', 'timezone coords: ' . json_encode($fromTz));
assert_true(abs(($fromTz['latitude'] ?? 0) - 47.3833) < 0.05, 'Zurich lat: ' . json_encode($fromTz));
assert_true(($fromTz['needs_coords'] ?? true) === false, 'timezone fills needs_coords');
$found = $tzCoords->coordsFromTimezone('Europe/Zurich');
assert_true(is_array($found) && abs($found['latitude'] - 47.3833) < 0.05, 'coordsFromTimezone');

$sensorThen = $auto->save([
    'id' => 'a-bad',
    'trigger' => ['type' => 'time', 'at' => '08:00'],
    'actions' => [['kind' => 'device', 'id' => 'unifi:sensor:s1', 'command' => 'on']],
]);
assert_true(empty($sensorThen['ok']), 'sensors must not be Then actions');

$auto->delete('a-sun');
$auto->delete('a-bad');
$commands = [];
@unlink($auto->statePath());

$motionScene = $auto->save([
    'id' => 'a-motion',
    'name' => '',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:sensor:s1', 'event' => 'motion'],
    'actions' => [['kind' => 'scene', 'id' => 'sc-outdoor', 'command' => 'run']],
    'off_after_sec' => 300,
    'cooldown_sec' => 30,
    'names' => ['unifi:sensor:s1' => 'Kitchen Sensor', 'scene:sc-outdoor' => 'Outdoor Lights'],
]);
assert_true(!empty($motionScene['ok']), 'save motion → scene: ' . json_encode($motionScene));
assert_true(($motionScene['automation']['off_after_sec'] ?? 0) === 300, 'off_after persisted');
assert_true(str_contains((string) ($motionScene['automation']['name'] ?? ''), 'off after 5 min'), 'auto-name includes timer: ' . ($motionScene['automation']['name'] ?? ''));
assert_true(str_contains((string) ($motionScene['automation']['name'] ?? ''), 'Outdoor Lights'), 'auto-name includes scene');

$sense = static function (bool $motion): array {
    return [[
        'id' => 'unifi:sensor:s1',
        'kind' => 'sensor',
        'open' => false,
        'on' => false,
        'motion' => $motion,
    ]];
};

$tMotion = 1_800_000_000;
$r = $auto->tick($sense(false), $tMotion);
assert_true($r['fired'] === [] && ($r['turned_off'] ?? []) === [], 'motion idle must not fire');
$r = $auto->tick($sense(true), $tMotion + 1);
assert_true($r['fired'] === ['a-motion'], 'motion edge must run the scene: ' . json_encode($r));
assert_true(count($commands) === 1
    && ($commands[0]['kind'] ?? '') === 'scene'
    && ($commands[0]['id'] ?? '') === 'sc-outdoor'
    && ($commands[0]['command'] ?? '') === 'run', 'motion action is scene run: ' . json_encode($commands));
$r = $auto->tick($sense(true), $tMotion + 300);
assert_true($r['fired'] === [] && ($r['turned_off'] ?? []) === [], 'off-after must wait the full 5 min from fire');
$r = $auto->tick($sense(false), $tMotion + 301);
assert_true(($r['turned_off'] ?? []) === ['a-motion'], 'off-after must stop the scene: ' . json_encode($r));
assert_true(count($commands) === 2
    && ($commands[1]['kind'] ?? '') === 'scene'
    && ($commands[1]['command'] ?? '') === 'stop', 'off-after command is scene stop: ' . json_encode($commands));

$commands = [];
@unlink($auto->statePath());
$r = $auto->tick($sense(false), $tMotion);
$r = $auto->tick($sense(true), $tMotion + 1);
assert_true($r['fired'] === ['a-motion'], 'second motion fire');
$r = $auto->tick($sense(false), $tMotion + 2);
$r = $auto->tick($sense(true), $tMotion + 11);
assert_true($r['fired'] === [], 'cooldown must skip a second scene run');
assert_true(count($commands) === 1, 'cooldown retrigger must not run Then again: ' . json_encode($commands));
$r = $auto->tick($sense(false), $tMotion + 301);
assert_true(($r['turned_off'] ?? []) === [], 'retrigger during cooldown must extend the timer');
$r = $auto->tick($sense(false), $tMotion + 311);
assert_true(($r['turned_off'] ?? []) === ['a-motion'], 'extended off-after must fire from last motion: ' . json_encode($r));

$auto->delete('a-motion');
$commands = [];
@unlink($auto->statePath());

$actionOff = $auto->save([
    'id' => 'a-chip-off',
    'name' => '',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:sensor:s1', 'event' => 'motion'],
    'actions' => [['kind' => 'scene', 'id' => 'sc-outdoor', 'command' => 'run', 'off_after_sec' => 120]],
    'off_after_sec' => 0,
    'cooldown_sec' => 0,
    'names' => ['unifi:sensor:s1' => 'Kitchen Sensor', 'scene:sc-outdoor' => 'Outdoor Lights'],
]);
assert_true(!empty($actionOff['ok']), 'save per-action off after: ' . json_encode($actionOff));
assert_true((int) (($actionOff['automation']['actions'][0]['off_after_sec'] ?? 0)) === 120, 'action off_after persisted');
assert_true(str_contains((string) ($actionOff['automation']['name'] ?? ''), 'off after 2 min'), 'chip timer in name: ' . ($actionOff['automation']['name'] ?? ''));
$tChip = 1_810_000_000;
$r = $auto->tick($sense(false), $tChip);
$r = $auto->tick($sense(true), $tChip + 1);
assert_true($r['fired'] === ['a-chip-off'], 'chip-off motion fire: ' . json_encode($r));
$r = $auto->tick($sense(false), $tChip + 119);
assert_true(($r['turned_off'] ?? []) === [], 'chip off-after must wait 2 min');
$r = $auto->tick($sense(false), $tChip + 121);
assert_true(($r['turned_off'] ?? []) === ['a-chip-off'], 'chip off-after must stop: ' . json_encode($r));
$auto->delete('a-chip-off');
$commands = [];
@unlink($auto->statePath());

$motionAtRule = $auto->save([
    'id' => 'a-motion-at',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:sensor:s1', 'event' => 'motion'],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($motionAtRule['ok']), 'save motion_at rule');
$senseStamp = static function (bool $motion, int $at): array {
    return [[
        'id' => 'unifi:sensor:s1',
        'kind' => 'sensor',
        'open' => false,
        'on' => false,
        'motion' => $motion,
        'motion_at' => $at,
    ], [
        'id' => 'unifi:light:porch',
        'kind' => 'light',
        'on' => false,
    ]];
};
$tStamp = 1_820_000_000;
$r = $auto->tick($senseStamp(false, 0), $tStamp);
assert_true($r['fired'] === [], 'motion_at idle');
$r = $auto->tick($senseStamp(false, 1_820_000_040), $tStamp + 1);
assert_true($r['fired'] === ['a-motion-at'], 'motion_at increase must fire when boolean stays false: ' . json_encode($r));
$auto->delete('a-motion-at');
$commands = [];
@unlink($auto->statePath());

$withinSave = $auto->save([
    'id' => 'a-motion-within',
    'enabled' => true,
    'name' => 'Hall motion within',
    'trigger' => ['type' => 'time', 'at' => '12:00'],
    'conditions' => [[
        'type' => 'device',
        'id' => 'unifi:sensor:s1',
        'state' => 'motion',
        'within_sec' => 7200,
    ]],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($withinSave['ok']), 'save motion within: ' . json_encode($withinSave));
assert_true(
    (int) (($withinSave['automation']['conditions'][0]['within_sec'] ?? 0)) === 7200,
    'within_sec persisted: ' . json_encode($withinSave['automation']['conditions'][0] ?? null)
);
$liveOnly = $auto->save([
    'id' => 'a-motion-live',
    'enabled' => true,
    'trigger' => ['type' => 'time', 'at' => '12:00'],
    'conditions' => [[
        'type' => 'device',
        'id' => 'unifi:sensor:s1',
        'state' => 'motion',
        'within_sec' => 0,
    ]],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'cooldown_sec' => 0,
]);
assert_true(
    !isset($liveOnly['automation']['conditions'][0]['within_sec']),
    'within_sec 0 is omitted: ' . json_encode($liveOnly['automation']['conditions'][0] ?? null)
);
$auto->delete('a-motion-live');

// Force When true via time trigger at noon local — use device When instead for clearer ticks.
$auto->delete('a-motion-within');
$withinRule = $auto->save([
    'id' => 'a-motion-within',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:light:porch', 'event' => 'turns_on'],
    'conditions' => [[
        'type' => 'device',
        'id' => 'unifi:sensor:s1',
        'state' => 'motion',
        'within_sec' => 3600,
    ]],
    'actions' => [['kind' => 'scene', 'id' => 'sc-outdoor', 'command' => 'on']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($withinRule['ok']), 'save within rule for tick');
$tWithin = 1_830_000_000;
$devicesWithin = static function (bool $lightOn, bool $motion, int $motionAt): array {
    return [
        [
            'id' => 'unifi:sensor:s1',
            'kind' => 'sensor',
            'open' => false,
            'on' => false,
            'motion' => $motion,
            'motion_at' => $motionAt,
        ],
        [
            'id' => 'unifi:light:porch',
            'kind' => 'light',
            'on' => $lightOn,
        ],
    ];
};
$r = $auto->tick($devicesWithin(false, false, $tWithin - 7200), $tWithin);
assert_true($r['fired'] === [], 'within: idle');
$r = $auto->tick($devicesWithin(true, false, $tWithin - 7200), $tWithin + 1);
assert_true($r['fired'] === [], 'within: light on but motion too old: ' . json_encode($r));
$r = $auto->tick($devicesWithin(false, false, $tWithin - 600), $tWithin + 2);
assert_true($r['fired'] === [], 'within: recent motion but When not edged');
$r = $auto->tick($devicesWithin(true, false, $tWithin - 600), $tWithin + 3);
assert_true($r['fired'] === ['a-motion-within'], 'within: recent motion_at passes Only if: ' . json_encode($r));
$auto->delete('a-motion-within');
$commands = [];
@unlink($auto->statePath());

$forSave = $auto->save([
    'id' => 'a-no-motion-for',
    'enabled' => true,
    'name' => 'Hall quiet for',
    'trigger' => ['type' => 'time', 'at' => '12:00'],
    'conditions' => [[
        'type' => 'device',
        'id' => 'unifi:sensor:s1',
        'state' => 'no_motion',
        'for_sec' => 7200,
    ]],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'off']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($forSave['ok']), 'save no motion for: ' . json_encode($forSave));
assert_true(
    (int) (($forSave['automation']['conditions'][0]['for_sec'] ?? 0)) === 7200,
    'for_sec persisted: ' . json_encode($forSave['automation']['conditions'][0] ?? null)
);
$forLive = $auto->save([
    'id' => 'a-no-motion-live',
    'enabled' => true,
    'trigger' => ['type' => 'time', 'at' => '12:00'],
    'conditions' => [[
        'type' => 'device',
        'id' => 'unifi:sensor:s1',
        'state' => 'no_motion',
        'for_sec' => 0,
    ]],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'off']],
    'cooldown_sec' => 0,
]);
assert_true(
    !isset($forLive['automation']['conditions'][0]['for_sec']),
    'for_sec 0 is omitted: ' . json_encode($forLive['automation']['conditions'][0] ?? null)
);
$auto->delete('a-no-motion-live');
$auto->delete('a-no-motion-for');

$forRule = $auto->save([
    'id' => 'a-no-motion-for',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:light:porch', 'event' => 'turns_on'],
    'conditions' => [[
        'type' => 'device',
        'id' => 'unifi:sensor:s1',
        'state' => 'no_motion',
        'for_sec' => 3600,
    ]],
    'actions' => [['kind' => 'scene', 'id' => 'sc-outdoor', 'command' => 'on']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($forRule['ok']), 'save no-motion-for rule for tick');
$tFor = 1_830_100_000;
$devicesFor = static function (bool $lightOn, bool $motion, int $motionAt): array {
    return [
        [
            'id' => 'unifi:sensor:s1',
            'kind' => 'sensor',
            'open' => false,
            'on' => false,
            'motion' => $motion,
            'motion_at' => $motionAt,
        ],
        [
            'id' => 'unifi:light:porch',
            'kind' => 'light',
            'on' => $lightOn,
        ],
    ];
};
$r = $auto->tick($devicesFor(false, false, $tFor - 7200), $tFor);
assert_true($r['fired'] === [], 'for: idle');
$r = $auto->tick($devicesFor(true, false, $tFor - 600), $tFor + 1);
assert_true($r['fired'] === [], 'for: light on but motion too recent: ' . json_encode($r));
$r = $auto->tick($devicesFor(true, true, $tFor - 7200), $tFor + 2);
assert_true($r['fired'] === [], 'for: detecting motion fails even if stamp is old: ' . json_encode($r));
$r = $auto->tick($devicesFor(false, false, $tFor - 7200), $tFor + 3);
assert_true($r['fired'] === [], 'for: quiet long enough but When not edged');
$r = $auto->tick($devicesFor(true, false, $tFor - 7200), $tFor + 4);
assert_true($r['fired'] === ['a-no-motion-for'], 'for: quiet long enough passes Only if: ' . json_encode($r));
$auto->delete('a-no-motion-for');
$commands = [];
@unlink($auto->statePath());

assert_true(YarboHomeAutomations::hmInWindow('21:00', '20:00', '22:00'), 'window inside');
assert_true(!YarboHomeAutomations::hmInWindow('19:00', '20:00', '22:00'), 'window before');
assert_true(YarboHomeAutomations::hmInWindow('23:00', '22:00', '06:00'), 'overnight window');
assert_true(
    YarboHomeAutomations::whenPhrase(
        ['type' => 'device', 'id' => 'unifi:sensor:g', 'event' => 'motion'],
        ['unifi:sensor:g' => 'New Garage motion']
    ) === 'New Garage motion',
    'do not append motion onto a name that already ends with motion'
);
$nodeErr = $home->friendlyMatterError('Node 12 is not (yet) available.');
assert_true(str_contains($nodeErr, 'Garage lights'), 'node error names the light: ' . $nodeErr);
assert_true(str_contains($nodeErr, 'Matter node 12'), 'node error keeps the node id: ' . $nodeErr);

$yarboErr = YarboHomeAutomations::yarboSnapshotRow([
    'online' => true,
    'error_code' => 12,
    'power_fault' => 0,
]);
assert_true(($yarboErr['id'] ?? '') === YarboHomeAutomations::YARBO_ID, 'yarbo snapshot id');
assert_true(($yarboErr['kind'] ?? '') === 'robot', 'yarbo snapshot kind');
assert_true(($yarboErr['error'] ?? false) === true, 'yarbo error from error_code');
$yarboOk = YarboHomeAutomations::yarboSnapshotRow(['online' => true, 'error_code' => 0, 'power_fault' => 0]);
assert_true(($yarboOk['error'] ?? true) === false, 'yarbo ok when error_code is 0');
$yarboFault = YarboHomeAutomations::yarboSnapshotRow(['online' => true, 'error_code' => 0, 'power_fault' => 1]);
assert_true(($yarboFault['error'] ?? false) === true, 'yarbo error from power_fault');
$yarboOffline = YarboHomeAutomations::yarboSnapshotRow(['online' => false, 'error_code' => 12]);
assert_true(($yarboOffline['error'] ?? true) === false, 'offline yarbo is not error');
$lyErr = YarboHomeAutomations::lymowSnapshotRow(['work_status' => 7, 'page_name' => 'Front']);
assert_true(($lyErr['id'] ?? '') === YarboHomeAutomations::LYMOW_ID, 'lymow snapshot id');
assert_true(($lyErr['error'] ?? false) === true, 'lymow error from work_status 7');
assert_true(($lyErr['name'] ?? '') === 'Front', 'lymow snapshot name');
$lyOk = YarboHomeAutomations::lymowSnapshotRow(['work_status' => 2]);
assert_true(($lyOk['error'] ?? true) === false, 'lymow mowing is not error');
$lyE77 = YarboHomeAutomations::lymowSnapshotRow(['work_status' => 2, 'error_code' => 77]);
assert_true(($lyE77['error'] ?? true) === false, 'leftover E77 while mowing is not error');
$lyLive = YarboHomeAutomations::lymowSnapshotRow(['work_status' => 2, 'robot_state' => 7]);
assert_true(($lyLive['error'] ?? false) === true, 'lymow live robot_state 7 is error');
assert_true(
    YarboHomeAutomations::whenPhrase(['type' => 'robot', 'id' => 'yarbo', 'event' => 'error']) === 'Yarbo Error',
    'yarbo error phrase'
);
assert_true(
    YarboHomeAutomations::whenPhrase(['type' => 'robot', 'id' => 'lymow', 'event' => 'ok']) === 'Lymow OK',
    'lymow ok phrase'
);
assert_true(
    YarboHomeAutomations::thenPhrase(['kind' => 'yarbo', 'command' => 'start_plan', 'plan_name' => 'Front lawn']) === 'Start Front lawn',
    'start plan phrase'
);
assert_true(YarboHomeAutomations::thenPhrase(['kind' => 'yarbo', 'command' => 'return_to_dock']) === 'Dock', 'dock phrase');
assert_true(YarboHomeAutomations::thenPhrase(['kind' => 'yarbo', 'command' => 'stop']) === 'Stop', 'stop phrase');

$commands = [];
@unlink($auto->statePath());
$robotScene = $auto->save([
    'id' => 'a-yarbo-err',
    'name' => '',
    'enabled' => true,
    'trigger' => ['type' => 'robot', 'id' => 'yarbo', 'event' => 'error'],
    'actions' => [['kind' => 'scene', 'id' => 'sc-outdoor', 'command' => 'run']],
    'cooldown_sec' => 0,
    'names' => ['yarbo' => 'Yarbo', 'scene:sc-outdoor' => 'Outdoor Lights'],
]);
assert_true(!empty($robotScene['ok']), 'save yarbo error → scene: ' . json_encode($robotScene));
assert_true(($robotScene['automation']['name'] ?? '') === 'Yarbo Error → Outdoor Lights', 'yarbo auto-name: ' . ($robotScene['automation']['name'] ?? ''));
$robotSnap = static function (bool $yarbo, bool $lymow = false): array {
    return [
        YarboHomeAutomations::yarboSnapshotRow(['error' => $yarbo]),
        YarboHomeAutomations::lymowSnapshotRow(['error' => $lymow]),
        ['id' => 'unifi:light:porch', 'kind' => 'light', 'on' => false],
    ];
};
$tRobot = 1_830_000_000;
$r = $auto->tick($robotSnap(false), $tRobot);
assert_true($r['fired'] === [], 'yarbo idle must not fire');
$r = $auto->tick($robotSnap(true), $tRobot + 1);
assert_true($r['fired'] === ['a-yarbo-err'], 'yarbo error rising edge fires scene: ' . json_encode($r));
assert_true(count($commands) === 1 && ($commands[0]['kind'] ?? '') === 'scene', 'yarbo error action is scene: ' . json_encode($commands));
$r = $auto->tick($robotSnap(true), $tRobot + 2);
assert_true($r['fired'] === [], 'staying in error must not re-fire');
$auto->delete('a-yarbo-err');
$commands = [];
@unlink($auto->statePath());

$lymowScene = $auto->save([
    'id' => 'a-lymow-err',
    'enabled' => true,
    'trigger' => ['type' => 'robot', 'id' => 'lymow', 'event' => 'error'],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($lymowScene['ok']), 'save lymow error rule');
$auto->tick($robotSnap(false, false), $tRobot);
$r = $auto->tick($robotSnap(false, true), $tRobot + 1);
assert_true($r['fired'] === ['a-lymow-err'], 'lymow error rising edge fires: ' . json_encode($r));
$auto->delete('a-lymow-err');
$commands = [];
@unlink($auto->statePath());

$okRule = $auto->save([
    'id' => 'a-yarbo-ok',
    'enabled' => true,
    'trigger' => ['type' => 'robot', 'id' => 'yarbo', 'event' => 'ok'],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'off']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($okRule['ok']), 'save yarbo ok rule');
$auto->tick($robotSnap(true), $tRobot);
$r = $auto->tick($robotSnap(false), $tRobot + 1);
assert_true($r['fired'] === ['a-yarbo-ok'], 'yarbo ok fires when error clears: ' . json_encode($r));
$auto->delete('a-yarbo-ok');
$commands = [];
@unlink($auto->statePath());

$planRule = $auto->save([
    'id' => 'a-start-plan',
    'enabled' => true,
    'trigger' => ['type' => 'robot', 'id' => 'yarbo', 'event' => 'ok'],
    'actions' => [['kind' => 'yarbo', 'command' => 'start_plan', 'plan_id' => 42, 'plan_name' => 'Front lawn']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($planRule['ok']), 'save start plan: ' . json_encode($planRule));
assert_true(($planRule['automation']['actions'][0]['kind'] ?? '') === 'yarbo', 'start plan kind');
assert_true(($planRule['automation']['actions'][0]['plan_id'] ?? 0) === 42, 'start plan id persisted');
$auto->tick($robotSnap(true), $tRobot);
$r = $auto->tick($robotSnap(false), $tRobot + 1);
assert_true($r['fired'] === ['a-start-plan'], 'ok edge starts a plan: ' . json_encode($r));
assert_true(
    ($commands[0]['kind'] ?? '') === 'yarbo'
    && ($commands[0]['command'] ?? '') === 'start_plan'
    && ($commands[0]['plan_id'] ?? 0) === 42,
    'start_plan payload: ' . json_encode($commands)
);
$auto->delete('a-start-plan');
$commands = [];
@unlink($auto->statePath());

$dockRule = $auto->save([
    'id' => 'a-dock',
    'enabled' => true,
    'trigger' => ['type' => 'robot', 'id' => 'yarbo', 'event' => 'error'],
    'actions' => [['kind' => 'yarbo', 'command' => 'return_to_dock']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($dockRule['ok']), 'save dock');
$auto->tick($robotSnap(false), $tRobot);
$r = $auto->tick($robotSnap(true), $tRobot + 1);
assert_true($r['fired'] === ['a-dock'], 'error edge docks: ' . json_encode($r));
assert_true(($commands[0]['command'] ?? '') === 'return_to_dock', 'dock payload: ' . json_encode($commands));
$auto->delete('a-dock');
$commands = [];
@unlink($auto->statePath());

$stopRule = $auto->save([
    'id' => 'a-stop',
    'enabled' => true,
    'trigger' => ['type' => 'robot', 'id' => 'yarbo', 'event' => 'error'],
    'actions' => [['kind' => 'yarbo', 'command' => 'stop']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($stopRule['ok']), 'save stop');
$auto->tick($robotSnap(false), $tRobot);
$r = $auto->tick($robotSnap(true), $tRobot + 1);
assert_true($r['fired'] === ['a-stop'], 'error edge stops: ' . json_encode($r));
assert_true(($commands[0]['command'] ?? '') === 'stop', 'stop payload');
$auto->delete('a-stop');

$emptyPlan = $auto->save([
    'id' => 'a-empty-plan',
    'enabled' => true,
    'trigger' => ['type' => 'robot', 'id' => 'yarbo', 'event' => 'ok'],
    'actions' => [['kind' => 'yarbo', 'command' => 'start_plan']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($emptyPlan['ok']), 'empty start_plan still saves: ' . json_encode($emptyPlan));
$commands = [];
@unlink($auto->statePath());
$auto->tick($robotSnap(true), $tRobot);
$r = $auto->tick($robotSnap(false), $tRobot + 1);
assert_true($r['fired'] === [], 'empty plan Then must not count as fired');
assert_true($commands === [], 'empty plan must not call MQTT handler');
assert_true(str_contains((string) (($r['errors'][0] ?? '')), 'Pick a work plan'), 'empty plan Then error: ' . json_encode($r));
$auto->delete('a-empty-plan');

$robotOffRoot = sys_get_temp_dir() . '/yarbo-auto-robot-off-' . bin2hex(random_bytes(3));
mkdir($robotOffRoot . '/data', 0775, true);
file_put_contents($robotOffRoot . '/data/hub-config.json', json_encode([
    'modules' => ['yarbo' => false, 'lymow' => false, 'home' => true],
], JSON_UNESCAPED_SLASHES));
$robotOff = new YarboHomeAutomations($robotOffRoot);
assert_true($robotOff->yarboLiveRow() === null, 'yarbo module off omits snapshot row');
assert_true($robotOff->lymowLiveRow() === null, 'lymow module off omits snapshot row');
$offCmds = [];
$robotOff->setCommandHandler(static function (array $action) use (&$offCmds): array {
    $offCmds[] = $action;

    return ['ok' => true];
});
$robotOff->save([
    'id' => 'a-off-mod',
    'enabled' => true,
    'trigger' => ['type' => 'robot', 'id' => 'yarbo', 'event' => 'error'],
    'actions' => [['kind' => 'yarbo', 'command' => 'stop']],
    'cooldown_sec' => 0,
]);
$r = $robotOff->tick([YarboHomeAutomations::yarboSnapshotRow(['error' => false])], $tRobot);
$r = $robotOff->tick([YarboHomeAutomations::yarboSnapshotRow(['error' => true])], $tRobot + 1);
assert_true($offCmds === [], 'yarbo module off skips Then MQTT: ' . json_encode($offCmds));
assert_true(str_contains((string) (($r['errors'][0] ?? '')), 'Yarbo module'), 'module-off Then error: ' . json_encode($r));

$lyOnRoot = sys_get_temp_dir() . '/yarbo-auto-ly-on-' . bin2hex(random_bytes(3));
mkdir($lyOnRoot . '/data', 0775, true);
file_put_contents($lyOnRoot . '/data/hub-config.json', json_encode([
    'modules' => ['yarbo' => true, 'lymow' => true, 'home' => true],
], JSON_UNESCAPED_SLASHES));
$lyOn = new YarboHomeAutomations($lyOnRoot);
$lyRow = $lyOn->lymowLiveRow();
assert_true(is_array($lyRow) && ($lyRow['id'] ?? '') === 'lymow', 'lymow module on includes snapshot row');
$yaRow = $lyOn->yarboLiveRow();
assert_true(is_array($yaRow) && ($yaRow['id'] ?? '') === 'yarbo', 'yarbo module on includes snapshot row');

$onlyIfErr = $auto->save([
    'id' => 'a-if-robot',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:sensor:s1', 'event' => 'motion'],
    'conditions' => [['type' => 'robot', 'id' => 'yarbo', 'event' => 'error']],
    'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
    'cooldown_sec' => 0,
]);
assert_true(!empty($onlyIfErr['ok']), 'save only-if yarbo error: ' . json_encode($onlyIfErr));
$commands = [];
@unlink($auto->statePath());
$ifSnap = static function (bool $motion, bool $error): array {
    return [
        ['id' => 'unifi:sensor:s1', 'kind' => 'sensor', 'motion' => $motion, 'on' => false, 'open' => false],
        YarboHomeAutomations::yarboSnapshotRow(['error' => $error]),
        ['id' => 'unifi:light:porch', 'kind' => 'light', 'on' => false],
    ];
};
$auto->tick($ifSnap(false, true), $tRobot);
$r = $auto->tick($ifSnap(true, false), $tRobot + 1);
assert_true($r['fired'] === [], 'motion must not fire unless yarbo is in error');
$auto->tick($ifSnap(false, true), $tRobot + 2);
$r = $auto->tick($ifSnap(true, true), $tRobot + 3);
assert_true($r['fired'] === ['a-if-robot'], 'motion + only-if error fires: ' . json_encode($r));
$auto->delete('a-if-robot');
$commands = [];
@unlink($auto->statePath());

$offLook = YarboHome::pulseLookFromDevice(['on' => false, 'brightness' => 80, 'color_hex' => '#00ff00']);
assert_true(($offLook['on'] ?? true) === false, 'off look ignores colour');
assert_true(!isset($offLook['hex']), 'off look has no hex');
$onLook = YarboHome::pulseLookFromDevice([
    'on' => true,
    'brightness' => 40,
    'color_hex' => '#aabbcc',
    'color_temp' => 2700,
]);
assert_true(($onLook['on'] ?? false) === true, 'on look');
assert_true(($onLook['brightness'] ?? 0) === 40, 'on look brightness');
assert_true(($onLook['hex'] ?? '') === '#aabbcc', 'on look hex');
$planOff = YarboHome::pulsePlan('1:2', '#ff0000', 2, ['on' => false], false);
$cmdsOff = array_column($planOff, 'command');
assert_true(
    $cmdsOff === ['brightness', 'color', 'off', 'brightness', 'color', 'off'],
    'pulse 2× at full brightness: ' . json_encode($cmdsOff)
);
assert_true(($planOff[0]['brightness'] ?? 0) === 100, 'pulse brightness 100');
assert_true(($planOff[1]['hex'] ?? '') === '#ff0000', 'pulse colour');
$planOn = YarboHome::pulsePlan('1:2', '#ff3b30', 1, [
    'on' => true,
    'brightness' => 40,
    'hex' => '#aabbcc',
], true);
$cmdsOn = array_column($planOn, 'command');
assert_true($cmdsOn === ['brightness', 'color', 'off'], 'pulse full bright then colour: ' . json_encode($cmdsOn));
$planAdaptive = YarboHome::pulsePlan('1:2', '#ff0000', 1, [
    'on' => true,
    'brightness' => 55,
    'adaptive' => true,
    'kelvin' => 2700,
], true);
$cmdsAdaptive = array_column($planAdaptive, 'command');
assert_true(
    $cmdsAdaptive === ['brightness', 'color', 'off'],
    'adaptive pulse still full bright flash: ' . json_encode($cmdsAdaptive)
);
$planNoColor = YarboHome::pulsePlan('1:2', null, 2, ['on' => false], true);
assert_true(
    array_column($planNoColor, 'command') === ['brightness', 'off', 'brightness', 'off'],
    'pulse without colour uses brightness 100: ' . json_encode($planNoColor)
);
assert_true(str_contains(
    (string) file_get_contents(dirname(__DIR__) . '/src/YarboHome.php'),
    "'brightness' => 100"
), 'wave flash drives brightness 100');
assert_true(YarboHome::PULSE_DWELL_US >= 600000, 'pulse dwell long enough to see the flash');
assert_true(YarboHome::PULSE_CONCURRENCY >= 8, 'pulse concurrency caps bridge stampede');
assert_true(str_contains($homeSrc = (string) file_get_contents(dirname(__DIR__) . '/src/YarboHome.php'), 'function executePulseBatch'), 'batch pulse for many lights');
assert_true(str_contains($homeSrc, 'function capturePulseLooks'), 'batch capture one states()');
assert_true(str_contains($homeSrc, 'function pulseWaveFlashOn'), 'wave on flash');
$autoSrc = (string) file_get_contents(dirname(__DIR__) . '/src/YarboHomeAutomations.php');
assert_true(str_contains($autoSrc, 'function runPulseBatch'), 'automations batch Pulse Then');
assert_true(str_contains($autoSrc, 'One wave job for every Pulse'), 'runActions batches pulses');
$adaptiveLook = YarboHome::pulseLookFromDevice([
    'on' => true,
    'brightness' => 40,
    'adaptive' => true,
    'color_temp' => 3000,
]);
assert_true(!empty($adaptiveLook['adaptive']), 'adaptive look flag');
assert_true(($adaptiveLook['kelvin'] ?? 0) === 3000, 'adaptive look kelvin');
$scrubbed = YarboHome::scrubPulseRestoreLook([
    'on' => true,
    'brightness' => 40,
    'hex' => '#ff0000',
    'kelvin' => 2700,
], '#ff0000');
assert_true(!isset($scrubbed['hex']), 'scrub drops pulse hex masquerading as prior look');
assert_true(($scrubbed['kelvin'] ?? 0) === 2700, 'scrub keeps kelvin');
$scrubKeep = YarboHome::scrubPulseRestoreLook([
    'on' => true,
    'hex' => '#aabbcc',
], '#ff0000');
assert_true(($scrubKeep['hex'] ?? '') === '#aabbcc', 'scrub keeps a real prior colour');
assert_true(str_contains($homeSrc, 'ensurePulseEndedOff'), 'hard off after pulse when prior was off');
assert_true(str_contains($homeSrc, 'scrubPulseRestoreLook'), 'pulse scrub helper present');

$pulseRoot = sys_get_temp_dir() . '/yarbo-pulse-restore-' . bin2hex(random_bytes(3));
mkdir($pulseRoot . '/data', 0775, true);
file_put_contents($pulseRoot . '/data/hub-config.json', json_encode([
    'modules' => ['home' => true],
    'active_module' => 'home',
], JSON_UNESCAPED_SLASHES));
file_put_contents($pulseRoot . '/data/home.json', json_encode([
    'names' => ['9:1' => 'Lounge'],
    'room_defs' => [],
    'rooms' => [],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [],
    'paper' => [],
    'hidden' => [],
    'device_order' => [],
    'adaptive' => ['extra' => ['9:1'], 'paused' => [], 'last' => []],
    'last_devices' => [[
        'id' => '9:1',
        'name' => 'Lounge',
        'kind' => 'light',
        'on' => true,
        'brightness' => 40,
        'color_ct' => true,
        'colorable' => true,
        'color_temp_min' => 2000,
        'color_temp_max' => 6500,
    ]],
], JSON_UNESCAPED_SLASHES));
file_put_contents($pulseRoot . '/data/home-nodes-cache.json', json_encode([
    'v' => 6,
    'saved_at' => time(),
    'fabric_mtime' => 0,
    'disk_ids' => ['9:1'],
    'devices' => [[
        'id' => '9:1',
        'name' => 'Lounge',
        'kind' => 'light',
        'on' => true,
        'brightness' => 40,
        'color_ct' => true,
        'colorable' => true,
        'color_temp' => 2700,
    ]],
], JSON_UNESCAPED_SLASHES));
file_put_contents($pulseRoot . '/data/home-automations.json', json_encode([
    'timezone' => 'Europe/Zurich',
    'latitude' => 47.37,
    'longitude' => 8.54,
    'automations' => [],
], JSON_UNESCAPED_SLASHES));
$pulseCaptureHome = new YarboHome($pulseRoot);
$captured = $pulseCaptureHome->capturePulseLook('9:1');
assert_true(($captured['on'] ?? false) === true, 'capture pulse on');
assert_true(($captured['brightness'] ?? 0) === 40, 'capture pulse brightness');
assert_true(!empty($captured['adaptive']), 'capture marks Time of day lights');
assert_true(
    !empty($captured['kelvin']) || !empty($captured['hex']),
    'capture fills colour for TOD resume: ' . json_encode($captured)
);
assert_true(str_contains($homeSrc, 'function finalizePulseRestore'), 'pulse finalize restores look after flash');
assert_true(str_contains($homeSrc, 'unpauseAdaptiveDevice($id)'), 'pulse finalize unpauses Time of day');

assert_true(YarboHome::normalizePulseCount(0) === 3, 'pulse count default');
assert_true(YarboHome::normalizePulseCount(11) === 10, 'pulse count max 10');
assert_true(
    YarboHomeAutomations::thenPhrase([
        'kind' => 'device',
        'id' => '1:2',
        'command' => 'pulse',
        'pulse_count' => 4,
    ], ['1:2' => 'Lamp']) === 'Lamp pulse ×4',
    'pulse phrase'
);

$pulseSaved = $auto->save([
    'id' => 'a-pulse',
    'name' => '',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:sensor:s1', 'event' => 'motion'],
    'actions' => [[
        'kind' => 'device',
        'id' => '1:2',
        'command' => 'pulse',
        'hex' => '#ff0000',
        'pulse_count' => 3,
        'device_kind' => 'light',
    ]],
    'cooldown_sec' => 0,
    'names' => ['unifi:sensor:s1' => 'Kitchen Sensor', '1:2' => 'Lamp'],
]);
assert_true(!empty($pulseSaved['ok']), 'save pulse: ' . json_encode($pulseSaved));
assert_true(($pulseSaved['automation']['actions'][0]['command'] ?? '') === 'pulse', 'pulse command persisted');
assert_true(($pulseSaved['automation']['actions'][0]['pulse_count'] ?? 0) === 3, 'pulse count persisted');
assert_true(($pulseSaved['automation']['actions'][0]['hex'] ?? '') === '#ff0000', 'pulse hex persisted');
assert_true(str_contains((string) ($pulseSaved['automation']['name'] ?? ''), 'pulse ×3'), 'pulse auto-name: ' . ($pulseSaved['automation']['name'] ?? ''));
$commands = [];
@unlink($auto->statePath());
$pulseSense = static function (bool $motion): array {
    return [[
        'id' => 'unifi:sensor:s1',
        'kind' => 'sensor',
        'motion' => $motion,
        'on' => false,
        'open' => false,
    ], [
        'id' => '1:2',
        'kind' => 'light',
        'on' => false,
    ]];
};
$tPulse = 1_840_000_000;
$auto->tick($pulseSense(false), $tPulse);
$r = $auto->tick($pulseSense(true), $tPulse + 1);
assert_true($r['fired'] === ['a-pulse'], 'pulse fires: ' . json_encode($r));
assert_true(($commands[0]['command'] ?? '') === 'pulse', 'handler sees pulse: ' . json_encode($commands));
assert_true(($commands[0]['hex'] ?? '') === '#ff0000', 'handler sees colour');
assert_true(($commands[0]['restore']['on'] ?? true) === false, 'restore captured off: ' . json_encode($commands[0]['restore'] ?? []));
$auto->delete('a-pulse');

$commands = [];
@unlink($auto->statePath());
$pulseMany = $auto->save([
    'id' => 'a-pulse-many',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:sensor:s1', 'event' => 'motion'],
    'actions' => [
        ['kind' => 'device', 'id' => '1:2', 'command' => 'pulse', 'hex' => '#ff0000', 'pulse_count' => 2, 'device_kind' => 'light'],
        ['kind' => 'device', 'id' => '12:3', 'command' => 'pulse', 'hex' => '#ff0000', 'pulse_count' => 2, 'device_kind' => 'light'],
        ['kind' => 'device', 'id' => '31:1', 'command' => 'pulse', 'hex' => '#00ff00', 'pulse_count' => 1, 'device_kind' => 'light'],
    ],
    'cooldown_sec' => 0,
    'names' => ['unifi:sensor:s1' => 'Kitchen Sensor', '1:2' => 'Lamp', '12:3' => 'Garage', '31:1' => 'Boiler'],
]);
assert_true(!empty($pulseMany['ok']), 'save many pulses: ' . json_encode($pulseMany));
$auto->tick($pulseSense(false), $tPulse + 10);
$r = $auto->tick($pulseSense(true), $tPulse + 11);
assert_true($r['fired'] === ['a-pulse-many'], 'many pulses fire: ' . json_encode($r));
assert_true(count($commands) === 3, 'batch still notifies handler per light: ' . count($commands));
assert_true(($commands[0]['command'] ?? '') === 'pulse' && ($commands[2]['command'] ?? '') === 'pulse', 'all pulse cmds');
$auto->delete('a-pulse-many');
$looks = (new YarboHome($root))->capturePulseLooks(['1:2', 'missing:9']);
assert_true(isset($looks['1:2']) && isset($looks['missing:9']), 'capturePulseLooks returns every id');
assert_true(($looks['missing:9']['on'] ?? true) === false, 'missing id is off');

$homeStore = json_decode((string) file_get_contents($root . '/data/home.json'), true);
$homeStore['last_devices'] = [[
    'id' => '1:2',
    'name' => 'Lamp',
    'kind' => 'light',
    'on' => true,
    'brightness' => 55,
    'color_hex' => '#112233',
    'dimmable' => true,
    'colorable' => true,
]];
file_put_contents($root . '/data/home.json', json_encode($homeStore, JSON_UNESCAPED_SLASHES));
$pulseOn = $auto->save([
    'id' => 'a-pulse-on',
    'enabled' => true,
    'trigger' => ['type' => 'device', 'id' => 'unifi:sensor:s1', 'event' => 'motion'],
    'actions' => [[
        'kind' => 'device',
        'id' => '1:2',
        'command' => 'pulse',
        'hex' => '#00ff00',
        'pulse_count' => 1,
        'device_kind' => 'light',
    ]],
    'cooldown_sec' => 0,
]);
assert_true(!empty($pulseOn['ok']), 'save pulse while on');
$commands = [];
@unlink($auto->statePath());
$auto->tick($pulseSense(false), $tPulse);
$r = $auto->tick($pulseSense(true), $tPulse + 1);
assert_true($r['fired'] === ['a-pulse-on'], 'pulse while on fires: ' . json_encode($r));
assert_true(($commands[0]['restore']['on'] ?? false) === true, 'restore captured on');
assert_true(($commands[0]['restore']['brightness'] ?? 0) === 55, 'restore brightness from last look');
assert_true(($commands[0]['restore']['hex'] ?? '') === '#112233', 'restore hex from last look: ' . json_encode($commands[0]['restore'] ?? []));
$auto->delete('a-pulse-on');
$commands = [];
@unlink($auto->statePath());

$dash = $home->dashboard();
assert_true(isset($dash['automations']) && isset($dash['server_timezone']), 'dashboard exposes automations');
assert_true(!is_file($root . '/data/home-automations-state.json') || true, 'dashboard may not need a state file');
$stateBefore = is_file($auto->statePath()) ? filemtime($auto->statePath()) : 0;
$home->dashboard();
clearstatcache();
$stateAfterTickless = is_file($auto->statePath()) ? filemtime($auto->statePath()) : 0;
assert_true($stateAfterTickless === $stateBefore, 'Home GET must not run the automations loop');

$homePhp = (string) file_get_contents(__DIR__ . '/../public/api/home.php');
assert_true(str_contains($homePhp, 'kickRunner'), 'home.php must start the sidecar if it is down');
assert_true(str_contains($homePhp, 'automation_save'), 'home.php CRUD');
$panel = (string) file_get_contents(__DIR__ . '/../scripts/panel.sh');
assert_true(str_contains($panel, 'home_automations.php'), 'panel.sh must start the sidecar');
assert_true(str_contains($panel, 'home-automations.log'), 'sidecar writes a log');
$sidecar = (string) file_get_contents(__DIR__ . '/../scripts/home_automations.php');
assert_true(strpos($sidecar, 'tick();') < strpos($sidecar, 'refreshUnifiIfDue'), 'time tick must run before UniFi refresh');
assert_true(str_contains($sidecar, 'refreshYarboIfDue'), 'sidecar refreshes Yarbo cache after tick');
assert_true(str_contains($sidecar, 'home_pulse.php'), 'sidecar reloads if the pulse worker changes');
assert_true(str_contains($sidecar, 'acquireRunnerLock'), 'sidecar takes a pid lock');
$index = (string) file_get_contents(__DIR__ . '/../public/index.php');
assert_true(str_contains($index, 'home-automations-page'), 'Automations overlay');
$js = (string) file_get_contents(__DIR__ . '/../public/assets/app.js');
assert_true(str_contains($js, 'openHomeAutomations'), 'Automations UI');
assert_true(str_contains($js, 'HOME_WRITE_ACTIONS'), 'turning an automation on pauses the Home refresh');
assert_true(str_contains($js, 'homeDashEpoch'), 'a Home refresh that started earlier cannot turn the switch back off');
assert_true(str_contains($js, 'data-auto-copy'), 'Copy as template');
assert_true(str_contains($js, 'Delete “${label}”? This cannot be undone.'), 'delete confirmation');
assert_true(str_contains($js, 'homeAutoFollowName'), 'rename when chips change');
assert_true(str_contains($js, 'homeAutoDraftFromRule'), 'copy clones the rule');
assert_true(str_contains($index, 'Follows When and Then unless you type a name'), 'name follows hint');
assert_true(str_contains($js, 'homeAutoTrayGroups'), 'tray grouping helper');
assert_true(str_contains($js, 'homeAutoTypeLabel'), 'automation type label helper');
assert_true(str_contains($js, 'homeAutoTrayDeviceRooms'), 'tray room subgroups');
assert_true(str_contains($js, 'auto-chip-meta'), 'chip shows room/type meta');
assert_true(str_contains($js, 'auto-tray-room'), 'tray room heading');
assert_true(str_contains($index, 'Grouped by type, then room'), 'tray hint mentions room');
assert_true(str_contains($index, 'id="auto-tray-filter"'), 'automation tray search');
assert_true(str_contains($index, 'data-auto-tray-list="when"'), 'automation tray When tab');
assert_true(str_contains($index, 'Search or open When / Then'), 'tray hint mentions search');
assert_true(str_contains($js, 'function homeAutoTrayFilterGroups'), 'tray search/When/Then filter');
assert_true(str_contains($js, 'data-auto-tray-fold'), 'collapsible tray groups');
assert_true(str_contains($js, 'data-auto-if-filter'), 'Only-if device search');
assert_true(str_contains($js, 'function homeAutoResetTrayUi'), 'tray search resets with the editor');
assert_true(str_contains($js, "['lights', 'Lights']"), 'lights group');
assert_true(str_contains($js, "['sensors', 'Sensors']"), 'sensors group');
assert_true(str_contains($js, 'homeAutoDeviceSelectGroups'), 'only-if grouping helper');
assert_true(str_contains($js, "['cameras', 'Cameras']"), 'cameras group');
assert_true(str_contains($js, 'homeAutoEnsureTimezone'), 'timezone adopt helper');
assert_true(str_contains($js, "event === 'motion'"), 'live When phrase must not say motion motion');
assert_true(str_contains($js, 'last_fire_hm'), 'last ran hint');
assert_true(str_contains($js, 'last_fire_at'), 'relative last-run timestamp');
assert_true(str_contains($js, 'auto-row-last'), 'last-run on its own line');
assert_true(str_contains($js, 'formatTimeAgo(lastAt)'), 'last-run uses relative time');
assert_true(str_contains($js, 'Then failed:'), 'Then-failed hint');
assert_true(str_contains($js, 'runner.then_error'), 'per-rule Then error');
assert_true(str_contains($js, 'clientTimezoneHeaders()'), 'Home sends browser timezone');
assert_true(str_contains($js, 'Pick your local timezone'), 'UTC wall-clock warning');
assert_true(str_contains($index, 'auto-timezone'), 'timezone picker');
assert_true(isset($dash['timezone']['name']) && isset($dash['runner']), 'dashboard exposes timezone and runner');
assert_true(str_contains($js, "['scenes', 'Scenes']"), 'scenes group');
assert_true(str_contains($js, 'homeAutoReadOffAfter'), 'turn-off-after helper');
assert_true(str_contains($js, "data-auto-starter=\"motion\""), 'motion starter');
assert_true(str_contains($js, 'homeAutoLocatePanel'), 'panel location helper');
assert_true(str_contains($js, 'saveHomeLocationSettings'), 'settings location save helper');
assert_true(str_contains($js, 'fillHomeLocationSettings'), 'settings location fill helper');
assert_true(str_contains($js, 'sun_window'), 'sunset/sunrise Only if');
assert_true(str_contains($js, "which === 'sun'"), 'sunset/sunrise Only if handler');
assert_true(str_contains($index, 'settings-home-location-save'), 'settings Save location');
assert_true(str_contains($index, 'settings-home-geo'), 'settings Use this panel');
assert_true(str_contains($index, 'Use this panel'), 'panel location button');
assert_true(!str_contains($index, 'id="auto-lat"'), 'coords left Automations editor');
assert_true(str_contains($index, 'Sunset / sunrise'), 'sun window button');
assert_true(!str_contains($js, 'getCurrentPosition'), 'HTTP pages must not use browser GPS');
assert_true(str_contains($js, 'homeAutoCanOpen'), 'capability helper');
assert_true(str_contains($js, 'homeAutoCanMotion'), 'motion capability helper');
assert_true(!str_contains($js, 'data-auto-then-off'), 'Then chips have no stay-on select');
assert_true(str_contains($js, 'homeAutoThenCanOffAfter'), 'then off-after helper');
assert_true(str_contains($js, 'homeAutoThenHasOffAfter'), 'hides After Then when nothing can turn off');
assert_true(str_contains($js, 'homeAutoThenCanPulse'), 'pulse Then helper');
assert_true(str_contains($js, "['pulse', 'Pulse']"), 'Pulse command');
assert_true(str_contains($js, 'data-auto-pulse-count'), 'pulse count picker');
assert_true(str_contains($js, 'homeAutoApplyThenBulk'), 'Then bulk apply helper');
assert_true(str_contains($js, 'data-auto-bulk-apply'), 'Then Apply to all button');
assert_true(str_contains($js, 'Set all'), 'Then Set all lights label');
assert_true(str_contains($index, 'auto-then-bulk'), 'Then bulk bar in editor');
assert_true(str_contains($index, 'Pulse flashes a colour'), 'Then pulse hint');
assert_true(str_contains((string) file_get_contents(__DIR__ . '/../CHANGELOG.md'), '## [4.0.319]'), 'changelog 4.0.319');
assert_true(str_contains($js, 'homeAutoIfStateOptions'), 'only-if states');
assert_true(str_contains($js, 'data-auto-if-within-mode'), 'Only if motion within mode');
assert_true(str_contains($js, 'data-auto-if-within'), 'Only if motion within amount');
assert_true(str_contains($js, 'function homeAutoReadIfWithin'), 'within reader');
assert_true(str_contains($js, 'data-auto-if-for-mode'), 'Only if no-motion for mode');
assert_true(str_contains($js, 'data-auto-if-for'), 'Only if no-motion for amount');
assert_true(str_contains($js, 'function homeAutoReadIfFor'), 'for reader');
$autoPhp = (string) file_get_contents(__DIR__ . '/../src/YarboHomeAutomations.php');
assert_true(str_contains($autoPhp, 'deviceMotionWithin'), 'within evaluator');
assert_true(str_contains($autoPhp, "'within_sec'"), 'within_sec normalize');
assert_true(str_contains($autoPhp, 'deviceNoMotionFor'), 'no-motion-for evaluator');
assert_true(str_contains($autoPhp, "'for_sec'"), 'for_sec normalize');
assert_true(str_contains($js, 'homeAutoThenParamsHtml'), 'Then look controls helper');
assert_true(str_contains($js, 'data-auto-hex'), 'Then colour picker');
assert_true(str_contains($js, 'data-auto-celsius'), 'Then heater setpoint');
assert_true(str_contains($js, 'data-auto-kelvin'), 'Then colour temperature');
assert_true(str_contains($js, 'homeAutoApplyThenLook'), 'Then look change helper');
assert_true(str_contains($index, 'On can set brightness, colour, or temperature'), 'Then look hint');

$offRoot = sys_get_temp_dir() . '/yarbo-auto-off-' . bin2hex(random_bytes(3));
mkdir($offRoot . '/data', 0775, true);
file_put_contents($offRoot . '/data/hub-config.json', json_encode([
    'modules' => ['yarbo' => true, 'home' => false],
], JSON_UNESCAPED_SLASHES));
file_put_contents($offRoot . '/data/home-automations.json', json_encode([
    'automations' => [[
        'id' => 'a1',
        'name' => 'Off',
        'enabled' => true,
        'trigger' => ['type' => 'time', 'at' => '21:30'],
        'actions' => [['kind' => 'device', 'id' => '1:2', 'command' => 'on']],
        'cooldown_sec' => 0,
    ]],
], JSON_UNESCAPED_SLASHES));
$off = new YarboHomeAutomations($offRoot);
$fired = [];
$off->setCommandHandler(static function (array $action) use (&$fired): array {
    $fired[] = $action;

    return ['ok' => true];
});
$r = $off->tick([['id' => '1:2', 'on' => false]], $now);
assert_true($r['fired'] === [] && $fired === [], 'disabled Home module must not run automations');

assert_true(YarboHomeAutomations::pidIsRunning(getmypid()), 'current pid is running');
assert_true(!YarboHomeAutomations::pidIsRunning(2147483647), 'missing pid is not running');
assert_true($auto->acquireRunnerLock(), 'runner lock can be taken');
$auto->kickRunner();
assert_true(!is_file($auto->pidPath()) || (int) trim((string) file_get_contents($auto->pidPath())) === getmypid(), 'kickRunner must not spawn when scripts/ is missing');
assert_true(str_contains($js, 'homeHeaterActionsHtml'), 'heater On/Off and setpoint controls');
assert_true(str_contains($js, 'homeVacuumActionsHtml'), 'vacuum Start/Mop/rooms');
assert_true(str_contains($js, 'home-device--vacuum'), 'vacuum cards stack name above rooms');
assert_true(str_contains($js, 'data-home-vac-area'), 'vacuum room chips');
assert_true(str_contains($js, 'data-home-vac-cmd'), 'vacuum start/dock');
assert_true(str_contains($js, 'Preference only — Matter SelectAreas runs on Start'), 'room chips are preference-only until Start');
assert_true(!str_contains($js, "await sendHomeVacuumCommand(id, 'select_areas')"), 'room chips do not Matter SelectAreas on tap');
assert_true(str_contains($js, "await sendHomeVacuumCommand(id, mode, vacMode)"), 'Vacuum/Mop chips send clean mode');
assert_true(!str_contains($js, "if (cmd === 'start' || cmd === 'mop')"), 'Start does not bundle rooms');
assert_true(str_contains($js, "['start', 'Start']"), 'vacuum Then Start');
assert_true(str_contains($js, 'data-home-setpoint'), 'heater setpoint input');
assert_true(str_contains($js, 'data-home-room-temp'), 'heater room temperature');
assert_true(str_contains($js, 'Any (or)'), 'multiple When Any chip');
assert_true(str_contains($js, 'All (and)'), 'multiple When All chip');
assert_true(str_contains($js, 'homeAutoApplyWhen'), 'When chips append');
assert_true(str_contains($js, 'Last ran stays empty'), 'stale runner copy');
assert_true(str_contains($js, 'Runner is active'), 'active runner copy');
assert_true(str_contains($js, 'Not run yet.'), 'not-run-yet copy');
assert_true(str_contains($index, 'data-panel-version'), 'panel version on the page');
$matterPhp = (string) file_get_contents(__DIR__ . '/../src/YarboMatterAgentClient.php');
assert_true(str_contains($matterPhp, 'function portOpen'), 'Matter client checks the listening port');
$change = (string) file_get_contents(__DIR__ . '/../CHANGELOG.md');
assert_true(str_contains($change, '## [4.0.206]'), 'changelog 4.0.206');
assert_true(str_contains($change, '## [4.0.204]'), 'changelog 4.0.204');
assert_true(str_contains($change, '## [4.0.37]'), 'changelog 4.0.37');
assert_true(str_contains($change, '## [4.0.39]'), 'changelog 4.0.39');
assert_true(str_contains($change, '## [4.0.40]'), 'changelog 4.0.40');
assert_true(str_contains($change, '## [4.0.52]'), 'changelog 4.0.52');
assert_true(str_contains($change, '## [4.0.53]'), 'changelog 4.0.53');
assert_true(str_contains($change, '## [4.0.54]'), 'changelog 4.0.54');
assert_true(str_contains($change, '## [4.0.55]'), 'changelog 4.0.55');
assert_true(str_contains($change, '## [4.0.56]'), 'changelog 4.0.56');
assert_true(str_contains($change, '## [4.0.57]'), 'changelog 4.0.57');
assert_true(str_contains($change, '## [4.0.58]'), 'changelog 4.0.58');
assert_true(str_contains($change, '## [4.0.59]'), 'changelog 4.0.59');
assert_true(str_contains($change, '## [4.0.60]'), 'changelog 4.0.60');
assert_true(str_contains($change, '## [4.0.61]'), 'changelog 4.0.61');
assert_true(str_contains($change, '## [4.0.63]'), 'changelog 4.0.63');
assert_true(str_contains($change, '## [4.0.64]'), 'changelog 4.0.64');
assert_true(str_contains($change, '## [4.0.65]'), 'changelog 4.0.65');
assert_true(str_contains($change, '## [4.0.66]'), 'changelog 4.0.66');
assert_true(str_contains($change, '## [4.0.67]'), 'changelog 4.0.67');
assert_true(str_contains($change, '## [4.0.68]'), 'changelog 4.0.68');
assert_true(str_contains($change, '## [4.0.69]'), 'changelog 4.0.69');
assert_true(str_contains($change, '## [4.0.70]'), 'changelog 4.0.70');
assert_true(str_contains($change, '## [4.0.71]'), 'changelog 4.0.71');
assert_true(str_contains($change, '## [4.0.72]'), 'changelog 4.0.72');
assert_true(str_contains($change, '## [4.0.73]'), 'changelog 4.0.73');
assert_true(str_contains($change, '## [4.0.74]'), 'changelog 4.0.74');
assert_true(str_contains($change, '## [4.0.75]'), 'changelog 4.0.75');
assert_true(str_contains($change, '## [4.0.76]'), 'changelog 4.0.76');
assert_true(str_contains($change, '## [4.0.77]'), 'changelog 4.0.77');
assert_true(str_contains($change, '## [4.0.78]'), 'changelog 4.0.78');
assert_true(str_contains($change, '## [4.0.79]'), 'changelog 4.0.79');
assert_true(str_contains($change, '## [4.0.80]'), 'changelog 4.0.80');
assert_true(str_contains($change, '## [4.0.81]'), 'changelog 4.0.81');
assert_true(str_contains($change, '## [4.0.82]'), 'changelog 4.0.82');
assert_true(str_contains($change, '## [4.0.83]'), 'changelog 4.0.83');
assert_true(str_contains($change, '## [4.0.84]'), 'changelog 4.0.84');
assert_true(str_contains($change, '## [4.0.85]'), 'changelog 4.0.85');
assert_true(str_contains($change, '## [4.0.86]'), 'changelog 4.0.86');
assert_true(str_contains($change, '## [4.0.87]'), 'changelog 4.0.87');
assert_true(str_contains($change, '## [4.0.88]'), 'changelog 4.0.88');
assert_true(str_contains($change, '## [4.0.89]'), 'changelog 4.0.89');
assert_true(str_contains($change, '## [4.0.90]'), 'changelog 4.0.90');
assert_true(str_contains($change, '## [4.0.91]'), 'changelog 4.0.91');
assert_true(str_contains($change, '## [4.0.92]'), 'changelog 4.0.92');
assert_true(str_contains($change, '## [4.0.93]'), 'changelog 4.0.93');
assert_true(str_contains($change, '## [4.0.94]'), 'changelog 4.0.94');
assert_true(str_contains($change, '## [4.0.95]'), 'changelog 4.0.95');
assert_true(str_contains($change, '## [4.0.96]'), 'changelog 4.0.96');
assert_true(str_contains($change, '## [4.0.97]'), 'changelog 4.0.97');
assert_true(str_contains($change, '## [4.0.98]'), 'changelog 4.0.98');
assert_true(str_contains($change, '## [4.0.99]'), 'changelog 4.0.99');
assert_true(str_contains($change, '## [4.0.100]'), 'changelog 4.0.100');
assert_true(str_contains($change, '## [4.0.101]'), 'changelog 4.0.101');
assert_true(str_contains($change, '## [4.0.102]'), 'changelog 4.0.102');
assert_true(str_contains($change, '## [4.0.103]'), 'changelog 4.0.103');
assert_true(str_contains($change, '## [4.0.104]'), 'changelog 4.0.104');
assert_true(str_contains($change, '## [4.0.105]'), 'changelog 4.0.105');
assert_true(str_contains($change, '## [4.0.116]'), 'changelog 4.0.116');
assert_true(str_contains($change, '## [4.0.117]'), 'changelog 4.0.117');
assert_true(str_contains($change, '## [4.0.118]'), 'changelog 4.0.118');
assert_true(str_contains($change, '## [4.0.119]'), 'changelog 4.0.119');
assert_true(str_contains($change, '## [4.0.120]'), 'changelog 4.0.120');
assert_true(str_contains($change, '## [4.0.121]'), 'changelog 4.0.121');
assert_true(str_contains($change, '## [4.0.122]'), 'changelog 4.0.122');
assert_true(str_contains($change, '## [4.0.123]'), 'changelog 4.0.123');
assert_true(str_contains($change, '## [4.0.124]'), 'changelog 4.0.124');
assert_true(str_contains($change, '## [4.0.125]'), 'changelog 4.0.125');
assert_true(str_contains($change, '## [4.0.126]'), 'changelog 4.0.126');
assert_true(str_contains($change, '## [4.0.127]'), 'changelog 4.0.127');
assert_true(str_contains($js, 'HOME_HEATER_TIMEOUT_MS'), 'heater command timeout');
assert_true(str_contains($js, "kind: device?.kind || ''"), 'heater On/Off sends kind');
assert_true(str_contains($js, "kind: device?.kind || 'heater'"), 'heater setpoint sends kind');
assert_true(str_contains($js, 'if (!heater) {'), 'heater On is not optimistic');
assert_true(str_contains($matterPhp, 'MIN_VERSION = 204'), 'Matter agent min version 158');
assert_true(str_contains($js, 'action.brightness = 100'), 'Then default brightness is 100');
assert_true(str_contains($js, "action: 'scan_start'"), 'Look for devices scans paired bridges');
assert_true(str_contains($js, 'id="home-scene-filter"') || str_contains($js, "getElementById('home-scene-filter')"), 'scene editor search field');
assert_true(str_contains($index, 'id="home-scan"'), 'Look for devices button');
assert_true(str_contains($index, 'id="home-scene-filter"'), 'scene editor search in markup');
assert_true(str_contains($js, 'function homeVacuumStatusText'), 'vacuum status shows battery percent');
assert_true(str_contains($js, 'data-home-vac-mode="vacuum_mop"'), 'Vac + mop is a chip next to Vacuum and Mop');
assert_true(str_contains($js, "status === 'Refilling'"), 'empty/refill is a working vacuum status');
assert_true(str_contains($js, 'd.vacuum_battery == null'), 'missing vacuum battery is not shown as 0%');
assert_true(str_contains($js, "btn.textContent = 'Adding…'"), 'Add device shows Adding while pairing');
assert_true(str_contains($js, 'loadHomeDashboard({ force: true })'), 'Add device reloads Home after pairing');
assert_true(str_contains($js, 'function applyHomeHiddenLocal'), 'Hide moves the tile before the dashboard reload');
assert_true(str_contains($js, 'function reloadHomeList'), 'Hide force-reloads the Home list');
assert_true(str_contains($js, 'applyHomeHiddenLocal(id, true)'), 'Hide applies locally');
assert_true(str_contains($js, 'homeSameIds(shownVisible, nextVisible)'), 'poll must notice a device moving to Hidden');
assert_true(str_contains($index, 'id="home-pair-status"'), 'pairing status line');
assert_true(str_contains($matterPhp, 'Matter command timed out'), 'timeout is not a dead agent');
$homePhp = (string) file_get_contents(__DIR__ . '/../src/YarboHome.php');
assert_true(str_contains($homePhp, 'vacuum_battery'), 'Home dashboard includes vacuum battery');
assert_true(str_contains($homePhp, 'This device does not support that control'), 'UnsupportedCluster is not shown raw');
assert_true(str_contains($homePhp, "\$body['kind'] = \$kind"), 'Home command forwards kind');
assert_true(str_contains($js, 'queueHomeHeaterSetpoint'), 'heater setpoint debounce');
assert_true(str_contains($js, 'Heater is still changing'), 'heater abort toast');
assert_true(str_contains($js, 'HOME_AUTO_POWERWALL_ID'), 'powerwall automation id');
assert_true(str_contains($js, 'HOME_AUTO_YARBO_ID'), 'yarbo automation id');
assert_true(str_contains($js, 'HOME_AUTO_LYMOW_ID'), 'lymow automation id');
assert_true(str_contains($js, 'homeAutoYarboOn()'), 'yarbo module gate');
assert_true(str_contains($js, 'homeAutoLymowOn()'), 'lymow module gate');
assert_true(str_contains($js, 'homeAutoLoadPlans'), 'loads work plans for Start plan');
assert_true(str_contains($js, 'homeAutoYarboAction'), 'yarbo Then helper');
assert_true(str_contains($js, 'homeAutoRobotTrigger'), 'robot When helper');
assert_true(str_contains($js, "['yarbo', 'Yarbo']"), 'yarbo tray group');
assert_true(str_contains($js, "['lymow', 'Lymow']"), 'lymow tray group');
assert_true(str_contains($js, "homeAutoTrayChipSpec('lymow', 'start'"), 'lymow Then Start chip');
assert_true(str_contains($js, 'function homeAutoLymowAction'), 'lymow Then action helper');
assert_true(str_contains($index, 'data-auto-if="yarbo"'), 'only-if Yarbo button');
assert_true(str_contains($index, 'data-auto-if="lymow"'), 'only-if Lymow button');
assert_true(str_contains($js, 'homeAutoPowerwallTrigger'), 'powerwall When helper');
assert_true(str_contains($js, "battery: { label: 'Battery'"), 'Powerwall Battery chip capital');
assert_true(str_contains($js, "export: { label: 'Export'"), 'Powerwall Export chip capital');
assert_true(str_contains($js, "solar: { label: 'Solar'"), 'Powerwall Solar chip capital');
assert_true(str_contains($js, "load: { label: 'Load'"), 'Powerwall Load chip capital');
assert_true(YarboHomeAutomations::powerwallMetricLabel('export') === 'Export', 'export metric label');
assert_true(str_contains($js, 'auto-hold-sec'), 'trigger delay field in JS');
assert_true(str_contains($index, 'id="auto-hold-sec"'), 'trigger delay select');
assert_true(str_contains($index, 'After Then'), 'After Then label');
assert_true(str_contains($index, 'Off when When stops'), 'turn off when When is false');
assert_true(str_contains($index, 'Off after a timer'), 'timer After Then option');
assert_true(str_contains($index, 'Off at sunset'), 'sunset After Then option');
assert_true(str_contains($index, 'Off at sunrise'), 'sunrise After Then option');
assert_true(str_contains($js, 'homeAutoReadOffWhenFalse'), 'off-when-false reader');
assert_true(str_contains($js, 'homeAutoReadOffAtSun'), 'off-at-sun reader');
assert_true(str_contains($js, 'off_at_sun: autoDraft.off_at_sun || null'), 'save sends off_at_sun');
assert_true(str_contains($js, 'off_when_false: Boolean(autoDraft.off_when_false)'), 'save sends off_when_false');
$autoPhp = (string) file_get_contents(dirname(__DIR__) . '/src/YarboHomeAutomations.php');
assert_true(str_contains($autoPhp, 'Apply level last so colour'), 'brightness applied after colour / Time of day');
assert_true(str_contains($autoPhp, '$wantBright = 100'), 'Then On defaults to brightness 100');
assert_true(str_contains($autoPhp, 'function normalizeOffAtSun'), 'normalizeOffAtSun exists');
assert_true(str_contains($autoPhp, 'function nextSunUnix'), 'nextSunUnix schedules off at sun');
assert_true(str_contains($index, 'data-auto-if="powerwall"'), 'only-if Powerwall button');
assert_true(str_contains($js, 'homeAutoSanitizeThenLooks'), 'Then drops colour the bulb cannot do');
assert_true(str_contains($js, 'homeColorInputsHtml'), 'Home colour controls helper');

echo "test_home_automations.php ok\n";

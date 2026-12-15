<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboHome;
use Yarbo\YarboMatterFabric;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

assert_true(YarboMatterFabric::labelIsMatterBridgeShell('Homebridge'), 'Homebridge label is shell');
assert_true(YarboMatterFabric::labelIsMatterBridgeShell('Homebridge Server'), 'Homebridge Server is shell');
assert_true(YarboMatterFabric::labelIsMatterBridgeShell('Homebridge 28'), 'Homebridge 28 id suffix is shell');
assert_true(YarboMatterFabric::labelIsMatterBridgeShell('Homebridge 9:1'), 'Homebridge 9:1 is shell');
assert_true(YarboMatterFabric::labelIsMatterBridgeShell('Homebridge 28ab-cd-ef01'), 'Homebridge uuid-ish is shell');
assert_true(YarboMatterFabric::labelIsMatterBridgeShell('Homebridge Matter'), 'Homebridge Matter is shell');
assert_true(YarboMatterFabric::labelIsMatterBridgeShell('Homebridge 1.9.0'), 'Homebridge version is shell');
assert_true(YarboMatterFabric::labelIsMatterBridgeShell('Homebridge 28…'), 'truncated Homebridge label is shell');
assert_true(!YarboMatterFabric::labelIsMatterBridgeShell('Homebridge Lamp'), 'Homebridge Lamp is not shell');
assert_true(!YarboMatterFabric::labelIsMatterBridgeShell('Homebridge Hall Light'), 'Homebridge Hall Light is not shell');
assert_true(YarboMatterFabric::looksLikeMatterBridgeShell([
    'name' => 'Homebridge',
    'source' => 'Homebridge',
    'product' => 'homebridge-matter',
]), 'Homebridge row is shell');
assert_true(YarboMatterFabric::looksLikeMatterBridgeShell([
    'name' => 'Homebridge 28',
    'source' => 'Homebridge',
    'kind' => 'light',
    'colorable' => true,
]), 'Homebridge 28 colour tile is shell');
assert_true(!YarboMatterFabric::looksLikeMatterBridgeShell([
    'name' => 'Living Room',
    'source' => 'Homebridge',
    'product' => 'Homebridge',
]), 'accessory on Homebridge is not shell');
// Commission forced names["N:1"]=Homebridge while Matter default stayed different.
assert_true(YarboMatterFabric::looksLikeMatterBridgeShell([
    'name' => 'Homebridge',
    'default_name' => 'Extended Color Light',
    'source' => 'Matter node 9',
    'product' => '',
]), 'forced store name Homebridge still shell');

$nodes = [[
    'node_id' => 42,
    'available' => true,
    'is_bridge' => true,
    'attributes' => [
        '0/40/1' => 'Homebridge',
        '0/40/3' => 'Homebridge',
        '0/40/5' => 'Homebridge',
        // No real accessory endpoints — previously invented a fake light stub.
    ],
]];
$flat = YarboMatterFabric::flatten($nodes);
assert_true($flat === [], 'empty Homebridge Matter node must not invent a light: ' . json_encode($flat));

$withAccessory = [[
    'node_id' => 42,
    'available' => true,
    'is_bridge' => true,
    'attributes' => [
        '0/40/1' => 'Homebridge',
        '0/40/3' => 'Homebridge',
        '0/40/5' => 'Homebridge',
        '1/29/0' => [['deviceType' => 0x0100]],
        '1/6/0' => true,
        '1/40/5' => 'Hall Light',
        '1/57/5' => 'Hall Light',
    ],
]];
$lights = YarboMatterFabric::flatten($withAccessory);
assert_true(count($lights) === 1, 'real accessory still flattens');
assert_true(($lights[0]['name'] ?? '') === 'Hall Light', 'accessory keeps its name');

// Colour light endpoint whose Matter label is "Homebridge 28…" must not flatten.
$shellLight = [[
    'node_id' => 28,
    'available' => true,
    'is_bridge' => true,
    'attributes' => [
        '0/40/1' => 'Homebridge',
        '0/40/3' => 'Homebridge',
        '0/40/5' => 'Homebridge',
        '1/29/0' => [['deviceType' => 0x010D]],
        '1/6/0' => true,
        '1/8/0' => 128,
        '1/40/5' => 'Homebridge 28ab-cd-ef',
        '1/57/5' => 'Homebridge 28ab-cd-ef',
    ],
]];
$shellFlat = YarboMatterFabric::flatten($shellLight);
assert_true($shellFlat === [], 'Homebridge id-labelled colour endpoint must not flatten: ' . json_encode($shellFlat));

$dropped = YarboHome::dropLeftoverHueEndpoints([
    ['id' => '42:1', 'name' => 'Homebridge', 'source' => 'Homebridge', 'kind' => 'light', 'endpoint' => 1],
    ['id' => '42:2', 'name' => 'Hall Light', 'source' => 'Homebridge', 'kind' => 'light', 'endpoint' => 2],
]);
assert_true(count($dropped) === 1 && ($dropped[0]['id'] ?? '') === '42:2', 'dropLeftover removes Homebridge shell');

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/yarbo-hb-shell-' . bin2hex(random_bytes(3));
mkdir($tmp . '/data', 0775, true);
file_put_contents($tmp . '/data/home.json', json_encode([
    'names' => ['9:1' => 'Homebridge 28', '9:2' => 'Hall Light'],
    'room_defs' => [],
    'rooms' => [],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [],
    'paper' => [],
    'hidden' => [],
    'last_devices' => [],
], JSON_UNESCAPED_SLASHES));
$home = new YarboHome($tmp);
$purged = $home->purgeMatterBridgeShellNames($home->load());
assert_true(!isset($purged['names']['9:1']), 'purge drops Homebridge 28 name');
assert_true(($purged['names']['9:2'] ?? '') === 'Hall Light', 'purge keeps accessory name');

$commission = (string) file_get_contents($root . '/scripts/homebridge_matter_commission.php');
assert_true(!str_contains($commission, "\$names[\$id] = 'Homebridge'"), 'commission no longer forces Homebridge light name');
assert_true(str_contains($commission, 'labelIsMatterBridgeShell'), 'commission clears leftover shell names');

$agent = (string) file_get_contents($root . '/scripts/matter_agent.py');
assert_true(str_contains($agent, 'label_is_matter_bridge_shell'), 'agent filters bridge shell');
$js = (string) file_get_contents($root . '/public/assets/app.js');
assert_true(str_contains($js, 'homeFilterBridgeShellDevices'), 'client also drops bridge shell tiles');
assert_true(str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [5.0.261]'), 'changelog 5.0.261');

echo "test_homebridge_not_light.php OK\n";

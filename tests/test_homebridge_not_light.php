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
assert_true(!YarboMatterFabric::labelIsMatterBridgeShell('Homebridge Lamp'), 'Homebridge Lamp is not shell');
assert_true(YarboMatterFabric::looksLikeMatterBridgeShell([
    'name' => 'Homebridge',
    'source' => 'Homebridge',
    'product' => 'homebridge-matter',
]), 'Homebridge row is shell');
assert_true(!YarboMatterFabric::looksLikeMatterBridgeShell([
    'name' => 'Living Room',
    'source' => 'Homebridge',
    'product' => 'Homebridge',
]), 'accessory on Homebridge is not shell');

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

$dropped = YarboHome::dropLeftoverHueEndpoints([
    ['id' => '42:1', 'name' => 'Homebridge', 'source' => 'Homebridge', 'kind' => 'light', 'endpoint' => 1],
    ['id' => '42:2', 'name' => 'Hall Light', 'source' => 'Homebridge', 'kind' => 'light', 'endpoint' => 2],
]);
assert_true(count($dropped) === 1 && ($dropped[0]['id'] ?? '') === '42:2', 'dropLeftover removes Homebridge shell');

$root = dirname(__DIR__);
$agent = (string) file_get_contents($root . '/scripts/matter_agent.py');
assert_true(str_contains($agent, 'looks_like_matter_bridge_shell'), 'agent filters bridge shell');
assert_true(str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [5.0.257]'), 'changelog 5.0.257');

echo "test_homebridge_not_light.php OK\n";

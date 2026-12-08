<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/YarboHub.php';
require_once __DIR__ . '/../src/YarboUnifi.php';
require_once __DIR__ . '/../src/YarboMatterFabric.php';
require_once __DIR__ . '/../src/YarboHome.php';

use Yarbo\YarboHome;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$root = sys_get_temp_dir() . '/yarbo-home-assign-refresh-' . bin2hex(random_bytes(4));
mkdir($root . '/data', 0775, true);
$path = $root . '/data/home.json';

// IKEA climate: sibling endpoint was hidden; adopt must NOT hide the live id.
file_put_contents($path, json_encode([
    'names' => [
        '90:1' => 'Workshop',
        '90:2' => 'Workshop Humidity',
    ],
    'room_defs' => [['id' => 'r1', 'name' => 'Workshop']],
    'rooms' => ['90:1' => 'r1'],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [],
    'paper' => [],
    'hidden' => ['90:2'],
    'hidden_keys' => [],
    'revealed_keys' => [],
    'device_order' => [],
    'last_devices' => [
        [
            'id' => '90:1',
            'name' => 'Workshop',
            'kind' => 'sensor',
            'node_id' => 90,
            'endpoint' => 1,
            'climate_endpoints' => [1, 2],
        ],
    ],
], JSON_UNESCAPED_SLASHES));

$home = new YarboHome($root);
$store = $home->load();
$adopted = $home->adoptSplitClimateIds($store, [
    [
        'id' => '90:1',
        'name' => 'Workshop',
        'kind' => 'sensor',
        'node_id' => 90,
        'endpoint' => 1,
        'climate_endpoints' => [1, 2],
        'product' => 'TIMMERFLOTTE',
    ],
]);
assert_true(!in_array('90:1', $adopted['hidden'] ?? [], true), 'climate adopt does not hide live id');
assert_true(!in_array('90:2', $adopted['hidden'] ?? [], true), 'orphan sibling hide dropped');
assert_true(($adopted['rooms']['90:1'] ?? '') === 'r1', 'climate room kept');

// rememberDevices must not wipe a concurrent room assign (lock + field-only write).
file_put_contents($path, json_encode([
    'names' => ['13:50' => 'Workbench', '13:60' => 'Light'],
    'room_defs' => [['id' => 'r1', 'name' => 'Workshop']],
    'rooms' => ['13:50' => 'r1', '13:60' => 'r1'],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [],
    'paper' => [],
    'hidden' => [],
    'hidden_keys' => [],
    'revealed_keys' => ['light|workbench', 'switch|workbench', 'light|light'],
    'device_order' => [],
    'last_devices' => [
        ['id' => '13:50', 'name' => 'Workbench', 'kind' => 'light', 'node_id' => 13, 'endpoint' => 50],
        ['id' => '13:60', 'name' => 'Light', 'kind' => 'light', 'node_id' => 13, 'endpoint' => 60],
    ],
], JSON_UNESCAPED_SLASHES));

$home2 = new YarboHome($root);
$ref = new ReflectionClass($home2);
$remember = $ref->getMethod('rememberDevices');
$remember->setAccessible(true);
$remember->invoke($home2, [
    ['id' => '13:50', 'name' => 'Workbench', 'kind' => 'light', 'node_id' => 13, 'endpoint' => 50],
    ['id' => '13:60', 'name' => 'Light', 'kind' => 'light', 'node_id' => 13, 'endpoint' => 60],
    ['id' => '13:70', 'name' => 'Spot', 'kind' => 'light', 'node_id' => 13, 'endpoint' => 70],
]);
$after = json_decode((string) file_get_contents($path), true);
assert_true(($after['rooms']['13:50'] ?? '') === 'r1', 'rememberDevices keeps Workbench room');
assert_true(($after['rooms']['13:60'] ?? '') === 'r1', 'rememberDevices keeps Light room');
assert_true(($after['hidden'] ?? null) === [] || ($after['hidden'] ?? []) === [], 'rememberDevices keeps unhidden');
assert_true(in_array('light|workbench', $after['revealed_keys'] ?? [], true), 'rememberDevices keeps revealed');

$homePhp = (string) file_get_contents(__DIR__ . '/../src/YarboHome.php');
assert_true(str_contains($homePhp, 'persistAdoptedMeta'), 'persistAdoptedMeta helper');
assert_true(str_contains($homePhp, 'never promote them onto the live id'), 'heater orphan hide drop');
assert_true(str_contains($homePhp, 'IKEA temp sensors bounced back'), 'climate orphan hide drop');
$change = (string) file_get_contents(__DIR__ . '/../CHANGELOG.md');
assert_true(str_contains($change, '## [5.0.220]'), 'changelog 5.0.215');

echo "ok: assign survives refresh; climate sibling hide not promoted\n";

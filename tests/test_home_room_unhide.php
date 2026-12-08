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

assert_true(YarboHome::hiddenNameFromKey('switch|workbench') === 'workbench', 'name from key');
assert_true(YarboHome::rowIsRevealed(
    ['kind' => 'light', 'name' => 'Workbench'],
    ['switch|workbench' => true]
), 'reveal by name ignores kind flip');
assert_true(!YarboHome::rowIsRevealed(
    ['kind' => 'light', 'name' => 'Workbench'],
    ['switch|bookcase' => true]
), 'other name not revealed');

$root = sys_get_temp_dir() . '/yarbo-home-room-unhide-' . bin2hex(random_bytes(4));
mkdir($root . '/data', 0775, true);
$path = $root . '/data/home.json';
file_put_contents($path, json_encode([
    'names' => [
        '13:50' => 'Workbench',
        '13:60' => 'Light',
    ],
    'room_defs' => [['id' => 'r1', 'name' => 'Workshop']],
    'rooms' => [],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [],
    'paper' => [],
    'hidden' => ['13:50', '13:60'],
    // Kind flip left both fingerprints — Unhide of one used to leave the other.
    'hidden_keys' => ['switch|workbench', 'light|workbench', 'light|light'],
    'revealed_keys' => [],
    'device_order' => [],
    'last_devices' => [
        ['id' => '13:50', 'name' => 'Workbench', 'kind' => 'switch', 'node_id' => 13, 'endpoint' => 50],
        ['id' => '13:60', 'name' => 'Light', 'kind' => 'light', 'node_id' => 13, 'endpoint' => 60],
    ],
], JSON_UNESCAPED_SLASHES));

$home = new YarboHome($root);
$unhide = $home->hideDevices(['13:50'], false);
assert_true(($unhide['ok'] ?? false) === true, 'unhide Workbench');
$store = json_decode((string) file_get_contents($path), true);
assert_true(!in_array('13:50', $store['hidden'] ?? [], true), 'Workbench id out of hidden');
assert_true(!in_array('switch|workbench', $store['hidden_keys'] ?? [], true), 'switch fingerprint cleared');
assert_true(!in_array('light|workbench', $store['hidden_keys'] ?? [], true), 'light fingerprint cleared');
assert_true(in_array('light|workbench', $store['revealed_keys'] ?? [], true), 'light Workbench revealed');
assert_true(in_array('switch|workbench', $store['revealed_keys'] ?? [], true), 'switch Workbench revealed');

// Room assign while still hidden Unhides + reveals Light.
$room = $home->assignDeviceRoom('13:60', 'r1');
assert_true(($room['ok'] ?? false) === true, 'assign Light to room');
$store2 = json_decode((string) file_get_contents($path), true);
assert_true(($store2['rooms']['13:60'] ?? '') === 'r1', 'Light room saved');
assert_true(!in_array('13:60', $store2['hidden'] ?? [], true), 'Light unhidden by room assign');
assert_true(!in_array('light|light', $store2['hidden_keys'] ?? [], true), 'Light fingerprint cleared');
assert_true(in_array('light|light', $store2['revealed_keys'] ?? [], true), 'Light revealed');

// Orphan rematch must not re-hide a revealed/roomed device.
$repaired = $home->repairOrphanedHidden($store2, [
    ['id' => '13:150', 'name' => 'Workbench', 'kind' => 'light', 'node_id' => 13, 'endpoint' => 150],
    ['id' => '13:160', 'name' => 'Light', 'kind' => 'light', 'node_id' => 13, 'endpoint' => 160],
]);
assert_true(!in_array('13:150', $repaired['hidden'] ?? [], true), 'revealed Workbench not re-hidden');
assert_true(!in_array('13:160', $repaired['hidden'] ?? [], true), 'roomed Light not re-hidden');

$homePhp = (string) file_get_contents(__DIR__ . '/../src/YarboHome.php');
assert_true(str_contains($homePhp, 'function rowIsRevealed'), 'rowIsRevealed helper');
assert_true(str_contains($homePhp, 'revealKeysForName'), 'revealKeysForName helper');
assert_true(str_contains($homePhp, 'Room assign means Show'), 'room assign unhides');
$change = (string) file_get_contents(__DIR__ . '/../CHANGELOG.md');
assert_true(str_contains($change, '## [5.0.222]'), 'changelog 5.0.215');

echo "ok: room assign / Unhide sticks across kind flip\n";

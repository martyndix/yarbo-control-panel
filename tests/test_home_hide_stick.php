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

$root = sys_get_temp_dir() . '/yarbo-home-hide-stick-' . bin2hex(random_bytes(4));
mkdir($root . '/data', 0775, true);
$path = $root . '/data/home.json';
file_put_contents($path, json_encode([
    'names' => [
        '13:50' => 'Bookcase',
        '13:10' => 'Hue dimmer switch 4',
    ],
    'room_defs' => [['id' => 'r1', 'name' => 'Living']],
    'rooms' => ['13:50' => 'r1'],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [['id' => 's1', 'name' => 'Eve', 'actions' => []]],
    'paper' => [],
    'hidden' => ['13:50', '13:10'],
    'hidden_keys' => ['light|bookcase', 'switch|hue dimmer switch 4'],
    'revealed_keys' => [],
    'device_order' => [],
    'last_devices' => [
        ['id' => '13:50', 'name' => 'Bookcase', 'kind' => 'light', 'node_id' => 13, 'endpoint' => 50],
        ['id' => '13:10', 'name' => 'Hue dimmer switch 4', 'kind' => 'switch', 'node_id' => 13, 'endpoint' => 10],
    ],
], JSON_UNESCAPED_SLASHES));

$home = new YarboHome($root);
$unhide = $home->hideDevices(['13:50', '13:10'], false);
assert_true(($unhide['ok'] ?? false) === true, 'unhide ok');
$store = json_decode((string) file_get_contents($path), true);
assert_true(($store['hidden'] ?? null) === [] || ($store['hidden'] ?? null) === [], 'hidden cleared');
assert_true(!in_array('13:50', $store['hidden'] ?? [], true), 'bookcase id unhidden');
assert_true(!in_array('light|bookcase', $store['hidden_keys'] ?? [], true), 'bookcase fingerprint cleared');
assert_true(!in_array('switch|hue dimmer switch 4', $store['hidden_keys'] ?? [], true), 'remote fingerprint cleared');
assert_true(in_array('light|bookcase', $store['revealed_keys'] ?? [], true), 'bookcase revealed');
assert_true(in_array('switch|hue dimmer switch 4', $store['revealed_keys'] ?? [], true), 'remote revealed');

// Empty hidden must NOT come back from bak after Unhide all.
file_put_contents($root . '/data/home.json.bak', json_encode([
    'names' => ['13:50' => 'Bookcase'],
    'room_defs' => [['id' => 'r1', 'name' => 'Living']],
    'rooms' => ['13:50' => 'r1'],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [['id' => 's1', 'name' => 'Eve', 'actions' => []]],
    'paper' => [],
    'hidden' => ['13:50', '14:3'],
    'hidden_keys' => ['light|bookcase'],
    'device_order' => [],
    'last_devices' => [],
], JSON_UNESCAPED_SLASHES));
$home2 = new YarboHome($root);
$loaded = $home2->load();
assert_true(!in_array('13:50', $loaded['hidden'] ?? [], true), 'bak does not re-hide after unhide all');
assert_true(!in_array('14:3', $loaded['hidden'] ?? [], true), 'bak does not restore other hides');

$rehide = $home2->hideDevices(['13:50'], true);
assert_true(($rehide['ok'] ?? false) === true, 'hide again ok');
$store2 = json_decode((string) file_get_contents($path), true);
assert_true(in_array('13:50', $store2['hidden'] ?? [], true), 'bookcase hidden again');
assert_true(in_array('light|bookcase', $store2['hidden_keys'] ?? [], true), 'fingerprint back on hide');
assert_true(!in_array('light|bookcase', $store2['revealed_keys'] ?? [], true), 'revealed cleared on hide');

$homePhp = (string) file_get_contents(__DIR__ . '/../src/YarboHome.php');
assert_true(str_contains($homePhp, 'revealed_keys'), 'revealed_keys store');
assert_true(str_contains($homePhp, 'Empty hidden / hidden_keys is a valid Unhide-all'), 'no bak restore of empty hidden');
$change = (string) file_get_contents(__DIR__ . '/../CHANGELOG.md');
assert_true(str_contains($change, '## [5.0.209]'), 'changelog 5.0.209');

echo "ok: hide/unhide sticks\n";

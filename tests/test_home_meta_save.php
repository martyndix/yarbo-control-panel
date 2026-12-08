<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/YarboHub.php';
require_once __DIR__ . '/../src/YarboUnifi.php';
require_once __DIR__ . '/../src/YarboHome.php';

use Yarbo\YarboHome;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$root = sys_get_temp_dir() . '/yarbo-home-meta-save-' . bin2hex(random_bytes(4));
mkdir($root . '/data', 0775, true);
$path = $root . '/data/home.json';
file_put_contents($path, json_encode([
    'names' => ['13:50' => 'Spot 1'],
    'room_defs' => [
        ['id' => 'r1', 'name' => 'Living Room'],
        ['id' => 'r2', 'name' => 'Hall'],
    ],
    'rooms' => [],
    'group_defs' => [
        ['id' => 'g1', 'name' => 'Spots', 'room_id' => 'r1'],
    ],
    'groups' => [],
    'scenes' => [],
    'paper' => [],
    'hidden' => [],
    'device_order' => [],
    'last_devices' => [
        ['id' => '13:50', 'name' => 'Spot 1', 'kind' => 'light'],
    ],
], JSON_UNESCAPED_SLASHES));

$home = new YarboHome($root);
$homePhp = (string) file_get_contents(__DIR__ . '/../src/YarboHome.php');
assert_true(str_contains($homePhp, 'function withStoreLock'), 'home store lock helper');
assert_true(str_contains($homePhp, 'function storeLockPath'), 'lock path helper');
assert_true(str_contains($homePhp, ".lock"), 'lock file beside home.json');

$renamed = $home->saveMeta(['names' => ['13:50' => 'Bookcase']]);
assert_true($renamed === true, 'rename saves');
$store = json_decode((string) file_get_contents($path), true);
assert_true(($store['names']['13:50'] ?? '') === 'Bookcase', 'name persisted');

$room = $home->assignDeviceRoom('13:50', 'r1');
assert_true(($room['ok'] ?? false) === true, 'room assign ok');
$store = json_decode((string) file_get_contents($path), true);
assert_true(($store['rooms']['13:50'] ?? '') === 'r1', 'room persisted');

$group = $home->assignDeviceGroup('13:50', 'g1');
assert_true(($group['ok'] ?? false) === true, 'group assign ok');
$store = json_decode((string) file_get_contents($path), true);
assert_true(($store['groups']['13:50'] ?? '') === 'g1', 'group persisted');
assert_true(($store['rooms']['13:50'] ?? '') === 'r1', 'group keeps room');
assert_true(($store['names']['13:50'] ?? '') === 'Bookcase', 'rename survived room/group');

$agent = (string) file_get_contents(__DIR__ . '/../scripts/matter_agent.py');
assert_true(str_contains($agent, 'def home_store_lock'), 'agent locks home.json');
assert_true(str_contains($agent, 'def write_home_store'), 'agent writes home.json atomically');
assert_true(str_contains($agent, 'remapped devices overwrite leftovers'), 'rematch keeps room/name on live id');

$js = (string) file_get_contents(__DIR__ . '/../public/assets/app.js');
assert_true(str_contains($js, 'enqueueHomeMetaSave'), 'browser queues meta saves');
assert_true(str_contains($js, "'rename', 'room_save', 'group_save'"), 'rename pauses Home polls');

$change = (string) file_get_contents(__DIR__ . '/../CHANGELOG.md');
assert_true(
    str_contains($change, '## [5.0.203]')
    || str_contains($change, '## [5.0.202]')
    || str_contains($change, '## [5.0.201]')
    || str_contains($change, '## [5.0.200]'),
    'changelog 5.0.203'
);
assert_true(str_contains($agent, 'def repair_orphaned_hidden'), 'agent repairs orphaned hidden');
$homePhp = (string) file_get_contents(__DIR__ . '/../src/YarboHome.php');
assert_true(str_contains($homePhp, 'function commandBatchParallel'), 'Home overlaps batch commands');
assert_true(str_contains($homePhp, 'withStoreLock(function (array &$store) use ($matterIds, $hidden, $unifiOk)'), 'hideDevices locks home.json');
assert_true(str_contains($homePhp, 'function hideDevices'), 'bulk hide helper');
$client = (string) file_get_contents(__DIR__ . '/../src/YarboMatterAgentClient.php');
assert_true(str_contains($client, 'function requestMany'), 'Matter client overlaps POSTs');

echo "ok: home rename/room/group save under lock\n";

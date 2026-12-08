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

$root = sys_get_temp_dir() . '/yarbo-home-hide-ungrouped-' . bin2hex(random_bytes(4));
mkdir($root . '/data', 0775, true);
$path = $root . '/data/home.json';
file_put_contents($path, json_encode([
    'names' => ['13:50' => 'Bookcase'],
    'room_defs' => [['id' => 'r1', 'name' => 'Living']],
    'rooms' => [],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [],
    'paper' => [],
    'hidden' => ['13:50'],
    'device_order' => [],
    'last_devices' => [
        ['id' => '13:50', 'name' => 'Bookcase', 'kind' => 'light', 'node_id' => 13, 'endpoint' => 50],
    ],
], JSON_UNESCAPED_SLASHES));

$home = new YarboHome($root);
$repaired = $home->repairOrphanedHidden(json_decode((string) file_get_contents($path), true), [
    ['id' => '13:200', 'name' => 'Bookcase', 'kind' => 'light', 'node_id' => 13, 'endpoint' => 200],
]);
assert_true(in_array('13:200', $repaired['hidden'] ?? [], true), 'orphaned hidden follows rematch');
assert_true(!in_array('13:50', $repaired['hidden'] ?? [], true), 'old hidden id is replaced');

$bulk = $home->hideDevices(['13:200', '13:201'], true);
assert_true(($bulk['ok'] ?? false) === true, 'hide_many ok');
$store = json_decode((string) file_get_contents($path), true);
assert_true(in_array('13:200', $store['hidden'] ?? [], true), '13:200 hidden');
assert_true(in_array('13:201', $store['hidden'] ?? [], true), '13:201 hidden');

// Empty live hidden after Unhide all must stay empty (bak must not fight the user).
file_put_contents($path, json_encode([
    'names' => ['13:200' => 'Bookcase'],
    'room_defs' => [['id' => 'r1', 'name' => 'Living']],
    'rooms' => ['13:200' => 'r1'],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [['id' => 's1', 'name' => 'Eve', 'actions' => []]],
    'paper' => [],
    'hidden' => [],
    'device_order' => [],
    'last_devices' => [],
], JSON_UNESCAPED_SLASHES));
file_put_contents($root . '/data/home.json.bak', json_encode([
    'names' => ['13:200' => 'Bookcase'],
    'room_defs' => [['id' => 'r1', 'name' => 'Living']],
    'rooms' => ['13:200' => 'r1'],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [['id' => 's1', 'name' => 'Eve', 'actions' => []]],
    'paper' => [],
    'hidden' => ['13:200', '14:3'],
    'device_order' => [],
    'last_devices' => [],
], JSON_UNESCAPED_SLASHES));
$home2 = new YarboHome($root);
$loaded = $home2->load();
assert_true(($loaded['hidden'] ?? []) === [], 'bak does not re-hide after unhide all');

$homePhp = (string) file_get_contents(__DIR__ . '/../src/YarboHome.php');
assert_true(str_contains($homePhp, 'function hideDevices'), 'bulk hide helper');
assert_true(str_contains($homePhp, 'function repairOrphanedHidden'), 'PHP repairs orphaned hidden');
$api = (string) file_get_contents(__DIR__ . '/../public/api/home.php');
assert_true(str_contains($api, "'hide_many'"), 'API hide_many');
$js = (string) file_get_contents(__DIR__ . '/../public/assets/app.js');
assert_true(str_contains($js, 'data-home-hide-ungrouped'), 'Ungrouped Hide all button');
assert_true(str_contains($js, "action: 'hide_many'"), 'UI calls hide_many');
$agent = (string) file_get_contents(__DIR__ . '/../scripts/matter_agent.py');
assert_true(str_contains($agent, 'Hidden ungrouped rows used to be skipped'), 'rematch seeds from hidden');
assert_true(str_contains($agent, 'AGENT_VERSION = 199'), 'Matter agent v189');
$change = (string) file_get_contents(__DIR__ . '/../CHANGELOG.md');
assert_true(str_contains($change, '## [5.0.217]'), 'changelog 5.0.215');

echo "ok: hide ungrouped + orphaned hidden repair\n";

<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/YarboHub.php';
require_once __DIR__ . '/../src/YarboUnifi.php';
require_once __DIR__ . '/../src/YarboMatterFabric.php';
require_once __DIR__ . '/../src/YarboHome.php';

use Yarbo\YarboHome;
use Yarbo\YarboMatterFabric;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$root = sys_get_temp_dir() . '/yarbo-home-assign-stick-' . bin2hex(random_bytes(4));
mkdir($root . '/data', 0775, true);
$path = $root . '/data/home.json';

$live = [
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
        ['id' => '13:200', 'name' => 'Fly Killer', 'kind' => 'plug'],
    ],
];
file_put_contents($path, json_encode($live, JSON_UNESCAPED_SLASHES));

$richBak = $live;
for ($i = 0; $i < 10; $i++) {
    $richBak['room_defs'][] = ['id' => 'r-old-' . $i, 'name' => 'Old ' . $i];
    $richBak['rooms']['12:' . (10 + $i)] = 'r-old-0';
}
$richBak['scenes'] = [
    ['id' => 's1', 'name' => 'Evening', 'actions' => [['id' => '13:50', 'on' => true]]],
    ['id' => 's2', 'name' => 'Night', 'actions' => [['id' => '13:50', 'on' => false]]],
];
$richBak['names']['13:50'] = 'Old Spot Name';
file_put_contents($root . '/data/home.json.bak', json_encode($richBak, JSON_UNESCAPED_SLASHES));

$home = new YarboHome($root);
$room = $home->assignDeviceRoom('13:50', 'r1');
assert_true(($room['ok'] ?? false) === true, 'room assign ok');
$group = $home->assignDeviceGroup('13:50', 'g1');
assert_true(($group['ok'] ?? false) === true, 'group assign ok');
assert_true($home->saveMeta(['names' => ['13:50' => 'Bookcase']]) === true, 'rename ok');

$fresh = new YarboHome($root);
$store = $fresh->load();
assert_true(($store['rooms']['13:50'] ?? '') === 'r1', 'room survives reload with richer bak');
assert_true(($store['groups']['13:50'] ?? '') === 'g1', 'group survives reload with richer bak');
assert_true(($store['names']['13:50'] ?? '') === 'Bookcase', 'rename survives reload with richer bak');
assert_true(count($store['room_defs']) === 2, 'live room_defs not replaced by bak');
assert_true(count($store['scenes']) === 2, 'empty scenes still restore from bak');

assert_true(YarboMatterFabric::nameLooksPlug('Fly Killer') === true, 'Fly Killer looks like a plug');
assert_true(YarboMatterFabric::nameLooksPlug('GRILLPLATS') === true, 'GRILLPLATS looks like a plug');
assert_true(YarboHome::deviceAcceptsCommand('13:200', 'on', 'plug') === true, 'plug accepts on');
assert_true(YarboHome::deviceAcceptsCommand('13:200', 'brightness', 'plug') === false, 'plug rejects brightness');
assert_true(YarboHome::deviceAcceptsCommand('13:200', 'color', 'plug') === false, 'plug rejects colour');

$php = (string) file_get_contents(__DIR__ . '/../src/YarboHome.php');
assert_true(str_contains($php, 'Never clobber live room_defs'), 'recover comment documents assign stick');
$change = (string) file_get_contents(__DIR__ . '/../CHANGELOG.md');
assert_true(str_contains($change, '## [5.0.201]') || str_contains($change, '## [5.0.200]'), 'changelog 5.0.201');
$agent = (string) file_get_contents(__DIR__ . '/../scripts/matter_agent.py');
assert_true(str_contains($agent, 'AGENT_VERSION = 199'), 'Matter agent v187');
assert_true(str_contains($agent, 'fly\\s*killer'), 'agent nameLooksPlug includes Fly Killer');
assert_true(str_contains($agent, 'fountain'), 'agent nameLooksPlug includes Fountain');

echo "ok: room/group/rename stick despite richer bak; plugs On/Off-only\n";

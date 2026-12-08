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

assert_true(YarboHome::isHueRemoteSwitchRow([
    'kind' => 'switch',
    'name' => 'Hue dimmer switch 4',
    'product' => 'BSB003',
    'has_on_off' => true,
]), 'dimmer switch is a remote');

assert_true(YarboHome::isHueRemoteSwitchRow([
    'kind' => 'switch',
    'name' => 'Hue tap dial switch 1',
    'has_on_off' => false,
]), 'tap dial is a remote');

assert_true(YarboHome::isHueRemoteSwitchRow([
    'kind' => 'switch',
    'name' => 'Workbench',
    'product' => 'RDM002',
    'has_on_off' => true,
]), 'RDM002 product is a remote');

assert_true(!YarboHome::isHueRemoteSwitchRow([
    'kind' => 'switch',
    'name' => 'Workbench wall module',
    'has_on_off' => true,
]), 'wall module load relay is not a remote');

assert_true(YarboHome::hiddenKeyForRow([
    'kind' => 'switch',
    'name' => 'Hue dimmer switch 4',
]) === 'switch|hue dimmer switch 4', 'fingerprint uses kind|name');

assert_true(YarboMatterFabric::nameLooksSwitchRemote('hue dimmer switch 2'), 'nameLooksSwitchRemote dimmer');
assert_true(YarboMatterFabric::nameLooksSwitchRemote('rdm002'), 'nameLooksSwitchRemote product');

$root = sys_get_temp_dir() . '/yarbo-home-hide-remotes-' . bin2hex(random_bytes(4));
mkdir($root . '/data', 0775, true);
$path = $root . '/data/home.json';
file_put_contents($path, json_encode([
    'names' => [],
    'room_defs' => [['id' => 'r1', 'name' => 'Living']],
    'rooms' => [],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [],
    'paper' => [],
    'hidden' => ['13:10'],
    'hidden_keys' => ['switch|hue dimmer switch 4'],
    'device_order' => [],
    'last_devices' => [
        ['id' => '13:10', 'name' => 'Hue dimmer switch 4', 'kind' => 'switch', 'node_id' => 13, 'endpoint' => 10],
    ],
], JSON_UNESCAPED_SLASHES));

$home = new YarboHome($root);
$repaired = $home->repairOrphanedHidden(json_decode((string) file_get_contents($path), true), [
    ['id' => '13:210', 'name' => 'Hue dimmer switch 4', 'kind' => 'switch', 'node_id' => 13, 'endpoint' => 210],
    ['id' => '13:211', 'name' => 'Hue dimmer switch 4', 'kind' => 'switch', 'node_id' => 13, 'endpoint' => 211],
    ['id' => '13:212', 'name' => 'Hue dimmer switch 4', 'kind' => 'switch', 'node_id' => 13, 'endpoint' => 212],
]);
assert_true(in_array('13:210', $repaired['hidden'] ?? [], true), 'fingerprint hides first rematch id');
assert_true(in_array('13:211', $repaired['hidden'] ?? [], true), 'fingerprint hides duplicate rematch id');
assert_true(in_array('13:212', $repaired['hidden'] ?? [], true), 'fingerprint hides third rematch id');

$bulk = $home->hideDevices(['13:210'], true);
assert_true(($bulk['ok'] ?? false) === true, 'hide writes keys');
$store = json_decode((string) file_get_contents($path), true);
assert_true(in_array('switch|hue dimmer switch 4', $store['hidden_keys'] ?? [], true), 'hideDevices stores fingerprint');

$homePhp = (string) file_get_contents(__DIR__ . '/../src/YarboHome.php');
assert_true(str_contains($homePhp, 'function isHueRemoteSwitchRow'), 'remote helper');
assert_true(str_contains($homePhp, 'hidden_keys'), 'hidden_keys store');
assert_true(str_contains($homePhp, 'persistAutoHidden'), 'auto-hide remotes on dashboard');
$js = (string) file_get_contents(__DIR__ . '/../public/assets/app.js');
assert_true(str_contains($js, 'homeIsRemoteSwitch'), 'UI skips remotes');
assert_true(str_contains($js, 'data-home-hide-node'), 'node Hide all button');
$change = (string) file_get_contents(__DIR__ . '/../CHANGELOG.md');
assert_true(str_contains($change, '## [5.0.218]'), 'changelog 5.0.215');
assert_true(str_contains($homePhp, 'revealed_keys'), 'revealed_keys honors Unhide');

echo "ok: hide remotes + hidden_keys fingerprints\n";

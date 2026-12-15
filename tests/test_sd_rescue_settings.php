<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboSdRescue;

function assert_true(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "ok: {$msg}\n";
}

$root = sys_get_temp_dir() . '/yarbo-sd-rescue-panel-' . bin2hex(random_bytes(3));
$rescue = sys_get_temp_dir() . '/yarbo-sd-rescue-src-' . bin2hex(random_bytes(3));
mkdir($root . '/data', 0775, true);
mkdir($rescue . '/data/matter-server', 0775, true);
mkdir($rescue . '/data/homepod', 0775, true);

file_put_contents($root . '/config.php', "<?php\nreturn ['broker_host' => '1.1.1.1', 'broker_port' => 1883, 'serial' => 'OLD'];\n");
file_put_contents($rescue . '/config.php', "<?php\nreturn ['broker_host' => '192.168.20.10', 'broker_port' => 1883, 'serial' => 'ABC123'];\n");
file_put_contents($rescue . '/data/cloud-config.json', json_encode([
    'enabled' => true,
    'email' => 'me@example.com',
    'password' => 'secret',
    'data_source' => 'auto',
], JSON_PRETTY_PRINT));
file_put_contents($rescue . '/data/unifi-config.json', json_encode(['host' => '192.168.1.1', 'protect_api_key' => 'pk']));
file_put_contents($rescue . '/data/tahoma.json', json_encode(['pin' => '1234-5678-9012', 'token' => 'tok', 'enabled' => true, 'devices' => []]));
file_put_contents($rescue . '/data/matter-server/chip.json', '{"nodes":[1]}');
file_put_contents($rescue . '/data/homepod/one.json', '{"id":"hp1"}');
file_put_contents($rescue . '/yarbo-home-backup.json', json_encode([
    'kind' => 'yarbo-home-backup',
    'version' => 1,
    'home' => [
        'names' => ['unifi:door:1' => 'Front', '13:5' => 'Hue ghost'],
        'room_defs' => ['r1' => ['id' => 'r1', 'name' => 'Hall']],
        'rooms' => ['unifi:door:1' => 'r1', '13:5' => 'r1'],
        'group_defs' => [],
        'groups' => [],
        'scenes' => [],
        'paper' => [],
        'hidden' => [],
        'device_order' => ['unifi:door:1', '13:5'],
        'last_devices' => [
            ['id' => 'unifi:door:1', 'name' => 'Front', 'kind' => 'door'],
            ['id' => '13:5', 'name' => 'Hue ghost', 'kind' => 'light'],
        ],
    ],
    'automations' => ['automations' => []],
], JSON_PRETTY_PRINT));

$svc = new YarboSdRescue($root);
$parsed = $svc->parseConfigPhp($rescue . '/config.php');
assert_true(($parsed['serial'] ?? '') === 'ABC123', 'parse serial');
assert_true(($parsed['broker_host'] ?? '') === '192.168.20.10', 'parse broker');

$staged = $svc->stageLocalTree($rescue);
assert_true(($staged['ok'] ?? false) === true, 'stage local tree');
assert_true(!empty($staged['inventory']['home_backup']), 'inventory home backup');
assert_true(!empty($staged['inventory']['tahoma.json']) || in_array('tahoma.json', $staged['inventory']['modules'] ?? [], true), 'inventory tahoma');
assert_true(!empty($staged['inventory']['matter_server']), 'inventory matter');

$applied = $svc->apply([
    'home' => true,
    'home_stable_only' => true,
    'modules' => true,
    'yarbo_login' => true,
    'matter' => true,
]);
assert_true(($applied['ok'] ?? false) === true, 'apply ok');
assert_true(is_file($root . '/data/unifi-config.json'), 'copied unifi');
assert_true(is_file($root . '/data/tahoma.json'), 'copied tahoma');
assert_true(is_file($root . '/data/cloud-config.json'), 'copied cloud');
assert_true(is_file($root . '/data/matter-server/chip.json'), 'copied matter');
assert_true(is_file($root . '/data/homepod/one.json'), 'copied homepod');
assert_true(is_file($root . '/data/home.json'), 'home written');

$home = json_decode((string) file_get_contents($root . '/data/home.json'), true);
assert_true(isset($home['names']['unifi:door:1']), 'stable unifi name kept');
assert_true(!isset($home['names']['13:5']), 'matter ghost name dropped');
assert_true(!isset($home['rooms']['13:5']), 'matter ghost room assign dropped');

$config = require $root . '/config.php';
assert_true(($config['serial'] ?? '') === 'ABC123', 'config serial updated');
assert_true(($config['broker_host'] ?? '') === '192.168.20.10', 'config broker updated');

$cloud = json_decode((string) file_get_contents($root . '/data/cloud-config.json'), true);
assert_true(($cloud['email'] ?? '') === 'me@example.com', 'cloud email');

$index = file_get_contents(dirname(__DIR__) . '/public/index.php') ?: '';
$js = file_get_contents(dirname(__DIR__) . '/public/assets/app.js') ?: '';
$api = file_get_contents(dirname(__DIR__) . '/public/api/sd_rescue.php') ?: '';
$change = file_get_contents(dirname(__DIR__) . '/CHANGELOG.md') ?: '';
$docs = file_get_contents(dirname(__DIR__) . '/deploy/pi-sd/README.md') ?: '';
assert_true(str_contains($index, 'settings-sd-rescue-upload'), 'settings UI upload');
assert_true(str_contains($index, 'data-settings-nav="recovery"'), 'settings nav Recovery');
assert_true(!preg_match('/id="settings-recovery-section"[^>]*\bhidden\b/', $index), 'Recovery pane not class-hidden');
assert_true(str_contains($js, "'recovery'"), 'SETTINGS_PANES includes recovery');
assert_true(str_contains($js, 'uploadSdRescue'), 'JS upload handler');
assert_true(str_contains($js, '/api/sd_rescue.php'), 'JS hits API');
assert_true(str_contains($api, 'YarboSdRescue'), 'API wired');
assert_true(str_contains($change, '## [5.0.227]'), 'changelog 5.0.227');
assert_true(str_contains($docs, 'Settings → Recovery'), 'docs mention Settings Recovery');

echo "ALL PASSED\n";

<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboHomebridge;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/yarbo-homebridge-' . bin2hex(random_bytes(3));
mkdir($tmp . '/data', 0775, true);
mkdir($tmp . '/scripts/lib', 0775, true);

foreach (['scripts/lib/homebridge.sh', 'scripts/homebridge_setup.sh'] as $rel) {
    $src = $root . '/' . $rel;
    $dst = $tmp . '/' . $rel;
    assert_true(is_file($src), 'source exists: ' . $rel);
    if (!is_dir(dirname($dst))) {
        mkdir(dirname($dst), 0775, true);
    }
    copy($src, $dst);
    chmod($dst, 0755);
}

$hb = new YarboHomebridge($tmp);
$status = $hb->status();
assert_true(($status['ready'] ?? true) === false, 'not ready by default');
assert_true(($status['installed'] ?? true) === false, 'not installed by default');
assert_true((int) ($status['port'] ?? 0) === 8581, 'default port 8581');
assert_true(str_contains((string) ($status['url'] ?? ''), ':8581/'), 'url mentions port');
assert_true(isset($status['node']), 'status includes node');
assert_true(($status['node']['updating'] ?? true) === false, 'node not updating by default');

@file_put_contents($hb->statusPath(), json_encode([
    'state' => 'running',
    'message' => 'Installing…',
    'error' => null,
    'updated_at' => gmdate('c'),
], JSON_UNESCAPED_SLASHES) . "\n");
$running = $hb->status();
assert_true(($running['state'] ?? '') === 'running', 'reads running state from status file');

@file_put_contents($hb->statusPath(), json_encode([
    'state' => 'failed',
    'message' => null,
    'error' => 'Need root',
    'updated_at' => gmdate('c'),
], JSON_UNESCAPED_SLASHES) . "\n");
$failed = $hb->status();
assert_true(($failed['state'] ?? '') === 'failed', 'reads failed state');
assert_true(($failed['ok'] ?? true) === false, 'failed status not ok');
assert_true(str_contains((string) ($failed['error'] ?? ''), 'Need root'), 'failed error message');

@file_put_contents($hb->nodeStatusPath(), json_encode([
    'state' => 'running',
    'message' => 'Updating Node.js',
    'error' => null,
    'version' => 'v22.12.0',
    'updated_at' => gmdate('c'),
], JSON_UNESCAPED_SLASHES) . "\n");
$nodeRunning = $hb->status();
assert_true(($nodeRunning['node']['updating'] ?? false) === true, 'node updating from status file');
assert_true(
    ($nodeRunning['node']['version'] ?? '') !== '',
    'node version present (live binary or status file)'
);
assert_true(
    ($nodeRunning['node']['message'] ?? '') === 'Updating Node.js',
    'node update message from status file'
);

$blocked = $hb->startUpdateNode();
assert_true(($blocked['ok'] ?? true) === false, 'update_node blocked when homebridge not installed');
assert_true(str_contains((string) ($blocked['error'] ?? ''), 'Install Homebridge'), 'update_node asks to install first');

// Missing setup scripts → clear error (use empty scripts dir).
$empty = sys_get_temp_dir() . '/yarbo-homebridge-empty-' . bin2hex(random_bytes(3));
mkdir($empty . '/data', 0775, true);
$missing = (new YarboHomebridge($empty))->startSetup();
assert_true(($missing['ok'] ?? true) === false, 'setup fails without scripts');
assert_true(str_contains((string) ($missing['error'] ?? ''), 'missing'), 'mentions missing script');

$html = (string) file_get_contents($root . '/public/index.php');
$js = (string) file_get_contents($root . '/public/assets/app.js');
$css = (string) file_get_contents($root . '/public/assets/style.css');
$api = (string) file_get_contents($root . '/public/api/homebridge.php');
$matter = (string) file_get_contents($root . '/scripts/lib/matter_server.sh');
$install = (string) file_get_contents($root . '/scripts/install.sh');
$change = (string) file_get_contents($root . '/CHANGELOG.md');
$docs = (string) file_get_contents($root . '/docs/home.md');
$php = (string) file_get_contents($root . '/src/YarboHomebridge.php');

assert_true(str_contains($html, 'settings-homebridge-setup'), 'settings Install Homebridge button');
assert_true(str_contains($html, 'settings-homebridge-open'), 'settings Open Homebridge link');
assert_true(str_contains($html, 'settings-homebridge-update-node'), 'settings Update Node.js button');
assert_true(str_contains($html, 'settings-homebridge-node-status'), 'settings Node.js status line');
assert_true(str_contains($html, 'home-homebridge-open'), 'Home card Homebridge link');
assert_true(str_contains($js, 'startHomebridgeSetup'), 'app.js startHomebridgeSetup');
assert_true(str_contains($js, 'startHomebridgeUpdateNode'), 'app.js startHomebridgeUpdateNode');
assert_true(str_contains($js, 'update_node'), 'app.js update_node action');
assert_true(str_contains($js, '/api/homebridge.php'), 'app.js calls homebridge API');
assert_true(str_contains($js, 'applyHomebridgeUi'), 'app.js applyHomebridgeUi');
assert_true(str_contains($css, 'settings-homebridge-link'), 'homebridge link styles');
assert_true(str_contains($api, 'YarboHomebridge'), 'API uses YarboHomebridge');
assert_true(str_contains($api, "'setup'"), 'API setup action');
assert_true(str_contains($api, 'update_node'), 'API update_node action');
assert_true(str_contains($php, 'startUpdateNode'), 'PHP startUpdateNode');
assert_true(str_contains($php, 'nodeStatus'), 'PHP nodeStatus');
assert_true(str_contains($matter, 'homebridge'), 'matter_server homebridge subcommand');
assert_true(str_contains($matter, 'homebridge-update-node'), 'matter_server homebridge-update-node');
assert_true(str_contains($matter, 'yarbo_hb_setup'), 'matter_server calls yarbo_hb_setup');
assert_true(str_contains($matter, 'yarbo_hb_update_node'), 'matter_server calls yarbo_hb_update_node');
assert_true(str_contains($install, 'homebridge'), 'install.sh sudoers mention homebridge');
assert_true(str_contains($install, 'hb-service update-node'), 'install.sh sudoers mention hb-service update-node');
assert_true(str_contains($change, '## [5.0.249]'), 'changelog 5.0.249');
assert_true(str_contains($change, 'Update Node.js'), 'changelog mentions Update Node.js');
assert_true(str_contains($docs, 'Optional Homebridge'), 'docs mention Homebridge');
assert_true(str_contains($docs, 'Update Node.js'), 'docs mention Update Node.js');
assert_true(is_file($root . '/scripts/lib/homebridge.sh'), 'homebridge.sh present');
assert_true(is_file($root . '/scripts/homebridge_setup.sh'), 'homebridge_setup.sh present');
assert_true(is_file($root . '/src/YarboHomebridge.php'), 'YarboHomebridge.php present');

$lib = (string) file_get_contents($root . '/scripts/lib/homebridge.sh');
assert_true(str_contains($lib, 'repo.homebridge.io'), 'uses official Homebridge apt repo');
assert_true(str_contains($lib, '8581'), 'Config UI port 8581');
assert_true(str_contains($lib, 'yarbo_hb_update_node'), 'lib has update node');
assert_true(str_contains($lib, 'hb-service'), 'lib uses hb-service');
assert_true(str_contains($lib, 'update-node'), 'lib update-node');

$setup = (string) file_get_contents($root . '/scripts/homebridge_setup.sh');
assert_true(str_contains($setup, 'homebridge-update-node'), 'setup script knows update-node wrapper cmd');

echo "homebridge install ok\n";

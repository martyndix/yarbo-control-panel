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

foreach ([
    'scripts/lib/homebridge.sh',
    'scripts/homebridge_setup.sh',
    'scripts/lib/homebridge_matter_link.sh',
    'scripts/homebridge_matter_link.sh',
    'scripts/homebridge_matter_commission.php',
] as $rel) {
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
assert_true(array_key_exists('ui_url', $status), 'status includes ui_url');
assert_true(($status['ui_url'] ?? 'x') === '', 'ui_url empty by default');
assert_true(isset($status['node']), 'status includes node');
assert_true(isset($status['package']), 'status includes package');
assert_true(isset($status['monitor']), 'status includes monitor');
assert_true(isset($status['matter_link']), 'status includes matter_link');
assert_true(($status['node']['updating'] ?? true) === false, 'node not updating by default');
assert_true(($status['package']['updating'] ?? true) === false, 'package not updating by default');
assert_true(($status['matter_link']['linking'] ?? true) === false, 'matter not linking by default');
assert_true(($status['matter_link']['linked'] ?? true) === false, 'matter not linked by default');
assert_true(isset($status['monitor']['service']), 'monitor has service');
assert_true(isset($status['monitor']['ui_up']), 'monitor has ui_up');
assert_true(isset($status['monitor']['versions']), 'monitor has versions');
assert_true(isset($status['monitor']['updates']), 'monitor has updates');

@file_put_contents($hb->statusPath(), json_encode([
    'state' => 'running',
    'message' => 'Installing…',
    'error' => null,
    'link_matter' => true,
    'updated_at' => gmdate('c'),
], JSON_UNESCAPED_SLASHES) . "\n");
$running = $hb->status();
assert_true(($running['state'] ?? '') === 'running', 'reads running state from status file');
assert_true(($running['link_matter'] ?? false) === true, 'setup remembers link_matter intent');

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

@file_put_contents($hb->matterStatusPath(), json_encode([
    'state' => 'running',
    'message' => 'Linking…',
    'error' => null,
    'pairing_code' => '35588501938',
    'code_hint' => '3558…',
    'updated_at' => gmdate('c'),
], JSON_UNESCAPED_SLASHES) . "\n");
$matterRunning = $hb->status();
assert_true(($matterRunning['matter_link']['linking'] ?? false) === true, 'matter linking from status file');
assert_true(array_key_exists('pairing_code', $matterRunning['matter_link']), 'matter_link has pairing_code key');
assert_true($matterRunning['matter_link']['pairing_code'] === null, 'API status strips pairing code');
assert_true(($hb->matterPairingCodeFromDisk() ?? '') === '35588501938', 'disk helper keeps pairing code');
assert_true(($matterRunning['matter_link']['code_hint'] ?? '') === '3558…', 'code hint visible');

@file_put_contents($hb->matterStatusPath(), json_encode([
    'state' => 'done',
    'message' => 'Homebridge Matter is linked to this panel',
    'error' => null,
    'node_id' => '42',
    'updated_at' => gmdate('c'),
], JSON_UNESCAPED_SLASHES) . "\n");
$matterDone = $hb->status();
assert_true(($matterDone['matter_link']['linked'] ?? false) === true, 'matter linked when done');

$blocked = $hb->startUpdateNode();
assert_true(($blocked['ok'] ?? true) === false, 'update_node blocked when homebridge not installed');
assert_true(str_contains((string) ($blocked['error'] ?? ''), 'Install Homebridge'), 'update_node asks to install first');

$pkgBlocked = $hb->startUpgradePackage();
assert_true(($pkgBlocked['ok'] ?? true) === false, 'update_package blocked when homebridge not installed');
assert_true(str_contains((string) ($pkgBlocked['error'] ?? ''), 'Install Homebridge'), 'update_package asks to install first');

assert_true($hb->normalizeUiUrl('') === '', 'blank ui url normalizes empty');
assert_true($hb->normalizeUiUrl('https://homebridge.example.com') === 'https://homebridge.example.com/', 'https host gets trailing slash path');
assert_true($hb->normalizeUiUrl('homebridge.lan:8581') === 'http://homebridge.lan:8581/', 'host:port shorthand becomes http');
assert_true($hb->normalizeUiUrl('not a url') === '', 'garbage url rejected');
$saved = $hb->saveUiUrl('https://hb.example.com/');
assert_true(($saved['ok'] ?? false) === true, 'saveUiUrl ok');
assert_true(($saved['ui_url'] ?? '') === 'https://hb.example.com/', 'saveUiUrl stores custom');
assert_true($hb->uiUrl() === 'https://hb.example.com/', 'uiUrl reads custom');
assert_true(($hb->status()['ui_url'] ?? '') === 'https://hb.example.com/', 'status exposes custom ui_url');
$cleared = $hb->saveUiUrl('');
assert_true(($cleared['ok'] ?? false) === true, 'clear ui url ok');
assert_true($hb->uiUrl() === '', 'uiUrl cleared');
$bad = $hb->saveUiUrl('ftp://nope');
assert_true(($bad['ok'] ?? true) === false, 'ftp ui url rejected');

$linkBlocked = $hb->startMatterLink();
assert_true(($linkBlocked['ok'] ?? true) === false, 'link_matter blocked when homebridge not installed');
assert_true(str_contains((string) ($linkBlocked['error'] ?? ''), 'Install Homebridge'), 'link_matter asks to install first');

@file_put_contents($hb->packageStatusPath(), json_encode([
    'state' => 'running',
    'message' => 'Updating the Homebridge package',
    'error' => null,
    'version' => '1.8.0',
    'updated_at' => gmdate('c'),
], JSON_UNESCAPED_SLASHES) . "\n");
$pkgRunning = $hb->status();
assert_true(($pkgRunning['package']['updating'] ?? false) === true, 'package updating from status file');

@file_put_contents($hb->monitorCachePath(), json_encode([
    'service' => 'active',
    'ui_up' => true,
    'versions' => ['homebridge' => '1.8.0', 'ui' => '4.70.0', 'node' => 'v22.12.0'],
    'updates' => ['homebridge' => true, 'candidate' => '1.8.1', 'installed' => '1.8.0', 'known' => true],
    'updated_at' => gmdate('c'),
], JSON_UNESCAPED_SLASHES) . "\n");
$monitored = $hb->monitor();
assert_true(($monitored['service'] ?? '') === 'active', 'monitor cache service');
assert_true(($monitored['updates']['homebridge'] ?? false) === true, 'monitor cache update hint');
assert_true(($monitored['versions']['homebridge'] ?? '') === '1.8.0', 'monitor cache homebridge version');

// Missing setup scripts → clear error (use empty scripts dir).
$empty = sys_get_temp_dir() . '/yarbo-homebridge-empty-' . bin2hex(random_bytes(3));
mkdir($empty . '/data', 0775, true);
$missing = (new YarboHomebridge($empty))->startSetup();
assert_true(($missing['ok'] ?? true) === false, 'setup fails without scripts');
assert_true(str_contains((string) ($missing['error'] ?? ''), 'missing'), 'mentions missing script');

// Config merge helper: enable matter without wiping bridge.
$cfgDir = sys_get_temp_dir() . '/yarbo-hb-cfg-' . bin2hex(random_bytes(3));
mkdir($cfgDir, 0775, true);
$cfg = $cfgDir . '/config.json';
file_put_contents($cfg, json_encode([
    'bridge' => ['name' => 'Homebridge', 'username' => 'AA:BB:CC:DD:EE:FF', 'port' => 51826, 'pin' => '031-45-154'],
    'accessories' => [['name' => 'KeepMe']],
    'platforms' => [],
], JSON_PRETTY_PRINT));
$env = [
    'YARBO_HOMEBRIDGE_CONFIG' => $cfg,
    'YARBO_HOMEBRIDGE_MATTER_DIR' => $cfgDir . '/matter',
];
$cmd = 'ROOT=' . escapeshellarg($tmp)
    . ' YARBO_HOMEBRIDGE_CONFIG=' . escapeshellarg($cfg)
    . ' bash -c ' . escapeshellarg(
        'source ' . escapeshellarg($root . '/scripts/lib/homebridge_matter_link.sh')
        . '; yarbo_hb_ml_enable_config'
    );
exec($cmd . ' 2>&1', $out, $rc);
assert_true($rc === 0, 'config merge exit 0: ' . implode("\n", $out));
$merged = json_decode((string) file_get_contents($cfg), true);
assert_true(is_array($merged), 'merged config json');
assert_true(($merged['bridge']['matter']['enabled'] ?? false) === true, 'matter enabled in config');
assert_true(($merged['bridge']['matter']['disableIpv4'] ?? false) === true, 'disableIpv4 set');
assert_true(isset($merged['bridge']['matter']['port']), 'matter port set');
assert_true(($merged['accessories'][0]['name'] ?? '') === 'KeepMe', 'preserves accessories');
assert_true(($merged['bridge']['name'] ?? '') === 'Homebridge', 'preserves bridge name');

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
assert_true(str_contains($html, 'settings-homebridge-url'), 'settings Config UI address input');
assert_true(str_contains($html, 'settings-homebridge-url-save'), 'settings Save address button');
assert_true(str_contains($html, 'settings-homebridge-update-node'), 'settings Update Node.js button');
assert_true(str_contains($html, 'settings-homebridge-update-package'), 'settings Update Homebridge button');
assert_true(str_contains($html, 'settings-homebridge-monitor-service'), 'settings monitor service line');
assert_true(str_contains($html, 'settings-homebridge-monitor-versions'), 'settings monitor versions line');
assert_true(str_contains($html, 'settings-homebridge-monitor-update'), 'settings monitor update line');
assert_true(str_contains($html, 'settings-homebridge-package-status'), 'settings package status');
assert_true(str_contains($html, 'settings-homebridge-link-matter'), 'settings Link Matter checkbox');
assert_true(str_contains($html, 'settings-homebridge-link-matter-btn'), 'settings Link Matter button');
assert_true(str_contains($html, 'settings-homebridge-matter-status'), 'settings Matter link status');
assert_true(!str_contains($html, 'home-homebridge-open'), 'Home card has no Homebridge link');
assert_true(str_contains($js, 'startHomebridgeSetup'), 'app.js startHomebridgeSetup');
assert_true(!str_contains($js, 'home-homebridge-link-wrap'), 'app.js does not drive Home card Homebridge link');
assert_true(str_contains($js, 'startHomebridgeUpdateNode'), 'app.js startHomebridgeUpdateNode');
assert_true(str_contains($js, 'startHomebridgeUpdatePackage'), 'app.js startHomebridgeUpdatePackage');
assert_true(str_contains($js, 'saveHomebridgeUiUrl'), 'app.js saveHomebridgeUiUrl');
assert_true(str_contains($js, 'startHomebridgeMatterLink'), 'app.js startHomebridgeMatterLink');
assert_true(str_contains($js, 'update_node'), 'app.js update_node action');
assert_true(str_contains($js, 'update_package'), 'app.js update_package action');
assert_true(str_contains($js, 'save_ui_url'), 'app.js save_ui_url action');
assert_true(str_contains($js, 'link_matter'), 'app.js link_matter action');
assert_true(str_contains($js, '/api/homebridge.php'), 'app.js calls homebridge API');
assert_true(str_contains($css, 'settings-homebridge-link'), 'homebridge link styles');
assert_true(str_contains($api, 'YarboHomebridge'), 'API uses YarboHomebridge');
assert_true(str_contains($api, "'setup'"), 'API setup action');
assert_true(str_contains($api, 'update_node'), 'API update_node action');
assert_true(str_contains($api, 'update_package'), 'API update_package action');
assert_true(str_contains($api, 'save_ui_url'), 'API save_ui_url action');
assert_true(str_contains($api, 'link_matter'), 'API link_matter action');
assert_true(str_contains($php, 'startUpdateNode'), 'PHP startUpdateNode');
assert_true(str_contains($php, 'startUpgradePackage'), 'PHP startUpgradePackage');
assert_true(str_contains($php, 'startMatterLink'), 'PHP startMatterLink');
assert_true(str_contains($php, 'matterLinkStatus'), 'PHP matterLinkStatus');
assert_true(str_contains($php, 'saveUiUrl'), 'PHP saveUiUrl');
assert_true(str_contains($php, 'function monitor'), 'PHP monitor');
assert_true(str_contains($php, 'packageStatus'), 'PHP packageStatus');
assert_true(str_contains($php, 'usableVersion'), 'PHP skips stub package versions');
assert_true(($hb->usableVersion('0.0.0') ?? true) === false, 'rejects stub 0.0.0');
assert_true(($hb->usableVersion('1.8.5') ?? false) === true, 'accepts real version');
$stubRoot = sys_get_temp_dir() . '/yarbo-hb-ver-' . bin2hex(random_bytes(3));
mkdir($stubRoot . '/opt/homebridge/lib/node_modules/homebridge', 0775, true);
file_put_contents($stubRoot . '/opt/homebridge/package.json', json_encode(['name' => 'homebridge-apt', 'version' => '0.0.0']));
file_put_contents(
    $stubRoot . '/opt/homebridge/lib/node_modules/homebridge/package.json',
    json_encode(['name' => 'homebridge', 'version' => '1.9.0'])
);
// Probe via packageJsonVersion + usableVersion helpers (paths are absolute on the Pi).
assert_true($hb->packageJsonVersion($stubRoot . '/opt/homebridge/package.json') === null, 'stub root package.json ignored');
assert_true(
    $hb->packageJsonVersion($stubRoot . '/opt/homebridge/lib/node_modules/homebridge/package.json') === '1.9.0',
    'nested homebridge package version used'
);
$lib = (string) file_get_contents($root . '/scripts/lib/homebridge.sh');
$setup = (string) file_get_contents($root . '/scripts/homebridge_setup.sh');
assert_true(str_contains($lib, 'yarbo_hb_upgrade'), 'homebridge.sh has upgrade');
assert_true(str_contains($setup, 'homebridge-upgrade'), 'homebridge_setup mentions homebridge-upgrade');
assert_true(str_contains($matter, 'homebridge-matter-link'), 'matter_server homebridge-matter-link');
assert_true(str_contains($matter, 'homebridge-upgrade'), 'matter_server homebridge-upgrade');
assert_true(str_contains($matter, 'yarbo_hb_upgrade'), 'matter_server calls yarbo_hb_upgrade');
assert_true(str_contains($matter, 'yarbo_hb_matter_link_prepare'), 'matter_server calls prepare');
assert_true(str_contains($install, 'homebridge'), 'install.sh sudoers mention homebridge');
assert_true(str_contains($change, '## [5.0.254]'), 'changelog 5.0.254');
assert_true(str_contains($change, '## [5.0.253]'), 'changelog 5.0.253');
assert_true(str_contains($change, 'home-pre-matter-link'), 'changelog mentions pre-matter-link snapshot');
assert_true(str_contains($change, 'disk 0 files'), 'changelog mentions disk 0 fabric race');
assert_true(str_contains($change, '## [5.0.252]'), 'changelog 5.0.252');
assert_true(str_contains($change, '0.0.0'), 'changelog mentions stub version fix');
assert_true(str_contains($change, 'Config UI address'), 'changelog mentions Config UI address');
assert_true(str_contains($change, '## [5.0.251]'), 'changelog 5.0.251');
assert_true(str_contains($change, 'Update Homebridge'), 'changelog mentions Update Homebridge');
assert_true(str_contains($docs, 'Link Matter to this panel'), 'docs mention Link Matter');
assert_true(str_contains($docs, 'Update Homebridge'), 'docs mention Update Homebridge');
assert_true(str_contains($docs, 'local checks'), 'docs mention local status checks');
assert_true(str_contains($docs, 'Config UI address'), 'docs mention Config UI address');
assert_true(is_file($root . '/scripts/lib/homebridge_matter_link.sh'), 'matter link lib present');
assert_true(is_file($root . '/scripts/homebridge_matter_link.sh'), 'matter link orchestrator present');
assert_true(is_file($root . '/scripts/homebridge_matter_commission.php'), 'commission script present');

$ml = (string) file_get_contents($root . '/scripts/lib/homebridge_matter_link.sh');
assert_true(str_contains($ml, 'disableIpv4'), 'matter link sets disableIpv4');
assert_true(str_contains($ml, 'Manual Pairing Code'), 'matter link parses pairing code');
assert_true(str_contains($ml, 'pre-matter-link'), 'matter link backs up config.json');
assert_true(!str_contains($ml, '"accessories": []'), 'matter link does not invent empty HB config');
assert_true(str_contains($php, 'snapshotBeforeMatterLink'), 'PHP snapshots before Matter link');

$homePhp = (string) file_get_contents($root . '/src/YarboHome.php');
assert_true(str_contains($homePhp, 'must never wipe'), 'commission empty list must not wipe cache');
$mergeRoot = sys_get_temp_dir() . '/yarbo-hb-merge-' . bin2hex(random_bytes(3));
mkdir($mergeRoot . '/data', 0775, true);
file_put_contents($mergeRoot . '/data/home.json', json_encode([
    'names' => ['1:1' => 'KeepMe'],
    'rooms' => [],
    'room_defs' => [['id' => 'living', 'name' => 'Living']],
    'hidden' => [],
    'last_devices' => [['id' => '1:1', 'name' => 'KeepMe', 'kind' => 'light']],
], JSON_UNESCAPED_SLASHES));
file_put_contents($mergeRoot . '/data/home-nodes-cache.json', json_encode([
    'devices' => [['id' => '1:1', 'name' => 'KeepMe', 'kind' => 'light']],
    'fabric_mtime' => 1,
], JSON_UNESCAPED_SLASHES));
$mergeHome = new \Yarbo\YarboHome($mergeRoot);
$mergeFn = new ReflectionMethod(\Yarbo\YarboHome::class, 'mergeCommissionedDevices');
$mergeFn->setAccessible(true);
$mergeFn->invoke($mergeHome, []);
assert_true(is_file($mergeRoot . '/data/home-nodes-cache.json'), 'empty commission keeps device cache');
$mergeHome->snapshotBeforeMatterLink();
assert_true(is_file($mergeRoot . '/data/home-pre-matter-link/latest-home.json'), 'pre-matter-link snapshot written');

echo "homebridge install ok\n";

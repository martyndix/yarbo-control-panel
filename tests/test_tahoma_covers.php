<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboHome;
use Yarbo\YarboTahoma;

function assert_true(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "ok: {$msg}\n";
}

assert_true(YarboTahoma::openPctFromClosure(0) === 100, 'closure 0 = fully open');
assert_true(YarboTahoma::openPctFromClosure(100) === 0, 'closure 100 = closed');
assert_true(YarboTahoma::openPctFromClosure(25) === 75, 'closure 25 = 75% open');
assert_true(YarboTahoma::closureFromOpenPct(75) === 25, '75% open = closure 25');
assert_true(YarboTahoma::normalizePin('123456789012') === '1234-5678-9012', 'pin normalize');
assert_true(YarboTahoma::normalizePin('1234-5678-9012') === '1234-5678-9012', 'pin already dashed');

$url = 'io://1234-5678-9012/1234567';
$id = YarboTahoma::idForDeviceUrl($url);
assert_true(YarboTahoma::isHomeId($id), 'home id prefix');
assert_true(YarboTahoma::deviceUrlFromId($id) === $url, 'round-trip device URL');

$root = sys_get_temp_dir() . '/yarbo-tahoma-' . bin2hex(random_bytes(3));
mkdir($root . '/data', 0775, true);
$tahoma = new YarboTahoma($root);

$saved = $tahoma->saveSettings([
    'pin' => '123456789012',
    'token' => 'TEST-TOKEN',
    'enabled' => true,
]);
assert_true(($saved['ok'] ?? false) === true, 'save settings');
assert_true(($saved['settings']['pin'] ?? '') === '1234-5678-9012', 'saved pin dashed');
assert_true(($saved['settings']['has_token'] ?? false) === true, 'has token');
assert_true(str_contains((string) ($saved['settings']['endpoint'] ?? ''), 'gateway-1234-5678-9012.local:8443'), 'endpoint from pin');

$lastApply = null;
$tahoma->setHttp(static function (string $method, string $url, array $headers, ?string $body, array $store) use (&$lastApply): array {
    if (str_contains($url, 'setup/devices')) {
        return [
            'ok' => true,
            'status' => 200,
            'json' => [
                [
                    'deviceURL' => 'io://1234-5678-9012/111',
                    'label' => 'Patio awning',
                    'uiClass' => 'Awning',
                    'widget' => 'PositionableHorizontalAwning',
                    'definition' => [
                        'commands' => [
                            ['commandName' => 'open'],
                            ['commandName' => 'close'],
                            ['commandName' => 'stop'],
                            ['commandName' => 'setClosure'],
                        ],
                    ],
                    'states' => [
                        ['name' => 'core:ClosureState', 'value' => 40],
                    ],
                ],
                [
                    'deviceURL' => 'io://1234-5678-9012/222',
                    'label' => 'Kitchen light',
                    'uiClass' => 'Light',
                    'widget' => 'DimmerLight',
                    'definition' => ['commands' => [['commandName' => 'on'], ['commandName' => 'off']]],
                    'states' => [],
                ],
                [
                    'deviceURL' => 'rts://1234-5678-9012/333',
                    'label' => 'RTS screen',
                    'uiClass' => 'Screen',
                    'widget' => 'RTSGeneric',
                    'definition' => [
                        'commands' => [
                            ['commandName' => 'open'],
                            ['commandName' => 'close'],
                            ['commandName' => 'stop'],
                        ],
                    ],
                    'states' => [],
                ],
            ],
        ];
    }
    if (str_contains($url, 'exec/apply')) {
        $lastApply = json_decode((string) $body, true);

        return ['ok' => true, 'status' => 200, 'json' => ['execId' => 'exec-1'], 'body' => '{"execId":"exec-1"}'];
    }

    return ['ok' => false, 'error' => 'unexpected ' . $url];
});

$refresh = $tahoma->refresh();
assert_true(($refresh['ok'] ?? false) === true, 'refresh ok');
assert_true(($refresh['count'] ?? 0) === 2, 'two covers (light skipped)');
$rows = $tahoma->homeRows();
assert_true(count($rows) === 2, 'home rows');
$awning = null;
$rts = null;
foreach ($rows as $row) {
    if (($row['name'] ?? '') === 'Patio awning') {
        $awning = $row;
    }
    if (($row['name'] ?? '') === 'RTS screen') {
        $rts = $row;
    }
}
assert_true(is_array($awning), 'awning row');
assert_true(($awning['kind'] ?? '') === 'cover', 'awning kind');
assert_true(($awning['open_pct'] ?? null) === 60, 'awning 60% open from closure 40');
assert_true(($awning['positionable'] ?? false) === true, 'awning positionable');
assert_true(is_array($rts), 'rts row');
assert_true(($rts['open_pct'] ?? null) === null, 'rts no position');
assert_true(($rts['positionable'] ?? true) === false, 'rts not positionable');

$open = $tahoma->command((string) $awning['id'], 'open', []);
assert_true(($open['ok'] ?? false) === true, 'open ok');
assert_true(($lastApply['actions'][0]['commands'][0]['name'] ?? '') === 'open', 'sent open');
assert_true(($open['device']['open_pct'] ?? null) === 100, 'optimistic fully open');

$pct = $tahoma->command((string) $awning['id'], 'open_pct', ['open_pct' => 25]);
assert_true(($pct['ok'] ?? false) === true, 'open_pct ok');
assert_true(($lastApply['actions'][0]['commands'][0]['name'] ?? '') === 'setClosure', 'sent setClosure');
assert_true(($lastApply['actions'][0]['commands'][0]['parameters'][0] ?? null) === 75, 'closure 75 for 25% open');
assert_true(($pct['device']['open_pct'] ?? null) === 25, 'device 25% open');

$stop = $tahoma->command((string) $rts['id'], 'stop', []);
assert_true(($stop['ok'] ?? false) === true, 'rts stop ok');
assert_true(($lastApply['actions'][0]['commands'][0]['name'] ?? '') === 'stop', 'sent stop');

assert_true(YarboHome::deviceAcceptsCommand((string) $awning['id'], 'open', 'cover'), 'home allows open');
assert_true(YarboHome::deviceAcceptsCommand((string) $awning['id'], 'open_pct', 'cover'), 'home allows open_pct');
assert_true(YarboHome::deviceAcceptsCommand((string) $awning['id'], 'brightness', 'cover'), 'home allows brightness as open %');

$bright = $tahoma->command((string) $awning['id'], 'brightness', ['brightness' => 10]);
assert_true(($bright['ok'] ?? false) === true, 'brightness → setClosure');
assert_true(($lastApply['actions'][0]['commands'][0]['parameters'][0] ?? null) === 90, 'brightness 10 → closure 90');

$homePhp = file_get_contents(dirname(__DIR__) . '/src/YarboHome.php') ?: '';
assert_true(str_contains($homePhp, 'YarboTahoma::isHomeId'), 'Home routes TaHoma ids');
assert_true(str_contains($homePhp, "input['open_pct'] = \$input['brightness']"), 'Home maps brightness to open %');

$home = new YarboHome($root);
$removed = $home->removeDevice((string) $rts['id']);
assert_true(($removed['ok'] ?? false) === true, 'remove cover');
assert_true(count($tahoma->homeRows()) === 1, 'one cover left');

$offlineRoot = sys_get_temp_dir() . '/yarbo-tahoma-off-' . bin2hex(random_bytes(3));
mkdir($offlineRoot . '/data', 0775, true);
$offline = new YarboTahoma($offlineRoot);
$offline->setHttp(static function (): array {
    return ['ok' => false, 'error' => 'Connection timed out after 8002 milliseconds'];
});
$offline->saveSettings([
    'pin' => '999988887777',
    'token' => 'OFFLINE-TOKEN',
    'enabled' => true,
]);
$offlineRefresh = $offline->refresh();
assert_true(($offlineRefresh['ok'] ?? true) === false, 'refresh fails while gateway is down');
$api = file_get_contents(dirname(__DIR__) . '/public/api/home.php') ?: '';
assert_true(str_contains($api, "reachable' => false"), 'API keeps TaHoma details when gateway is offline');
assert_true(str_contains($api, 'TaHoma details saved'), 'API notes that credentials were kept');
$stored = json_decode((string) file_get_contents($offlineRoot . '/data/tahoma.json'), true);
assert_true(($stored['token'] ?? '') === 'OFFLINE-TOKEN', 'token kept after failed refresh');
assert_true(($stored['pin'] ?? '') === '9999-8888-7777', 'pin kept after failed refresh');

$appJs = file_get_contents(dirname(__DIR__) . '/public/assets/app.js') ?: '';
$index = file_get_contents(dirname(__DIR__) . '/public/index.php') ?: '';
$change = file_get_contents(dirname(__DIR__) . '/CHANGELOG.md') ?: '';
$docs = file_get_contents(dirname(__DIR__) . '/docs/home.md') ?: '';
assert_true(str_contains($appJs, 'home-tahoma-load'), 'app has Load covers');
assert_true(str_contains($appJs, "reachable === false"), 'UI treats offline TaHoma save as success');
assert_true(str_contains($appJs, 'data-home-cover-cmd'), 'app has cover commands');
assert_true(str_contains($appJs, 'data-home-cover-pct'), 'app has open % slider');
assert_true(str_contains($index, 'Developer Mode token'), 'index has token field');
assert_true(str_contains($index, 'home-tahoma-pin'), 'index has PIN field');
assert_true(str_contains($index, 'saves even if the gateway is offline'), 'pairing help mentions offline save');
assert_true(str_contains($api, 'tahoma_refresh'), 'API has tahoma_refresh');
assert_true(str_contains($change, '## [5.0.225]'), 'changelog 5.0.225');
assert_true(str_contains($change, '## [5.0.247]'), 'changelog 5.0.247');
assert_true(str_contains($docs, 'Somfy TaHoma'), 'docs mention TaHoma');

echo "ALL PASSED\n";

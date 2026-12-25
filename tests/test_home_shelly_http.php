<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboHome;
use Yarbo\YarboHttpSwitch;
use Yarbo\YarboLanHttp;
use Yarbo\YarboShelly;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "ok: {$message}\n";
}

$root = sys_get_temp_dir() . '/yarbo-lan-' . bin2hex(random_bytes(3));
mkdir($root . '/data', 0775, true);

$calls = [];
YarboLanHttp::setTransport(static function (string $method, string $url, array $headers, $body) use (&$calls): array {
    $calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers];
    $auth = '';
    foreach ($headers as $header) {
        if (stripos($header, 'Authorization:') === 0) {
            $auth = trim(substr($header, strlen('Authorization:')));
        }
    }
    if (str_contains($url, '192.168.1.199')) {
        if ($auth === '') {
            return [
                'ok' => false,
                'status' => 401,
                'body' => '',
                'headers' => ['www-authenticate' => 'Basic realm="Inveo"'],
                'error' => 'HTTP 401',
            ];
        }
        $expect = 'Basic ' . base64_encode('admin:secret');
        if ($auth !== $expect) {
            return ['ok' => false, 'status' => 401, 'body' => '', 'headers' => [], 'error' => 'bad auth'];
        }

        return ['ok' => true, 'status' => 200, 'body' => 'OK', 'headers' => [], 'error' => ''];
    }
    if (str_ends_with($url, '/shelly') && str_contains($url, '192.168.1.50')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['type' => 'SHSW-1', 'mac' => 'AABBCCDDEEFF', 'auth' => false]),
            'headers' => [],
            'error' => '',
        ];
    }
    if (str_ends_with($url, '/status') && str_contains($url, '192.168.1.50')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['relays' => [['ison' => false]], 'meters' => [['power' => 12.5]]]),
            'headers' => [],
            'error' => '',
        ];
    }
    if (str_contains($url, '/relay/0?turn=on')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['ison' => true]),
            'headers' => [],
            'error' => '',
        ];
    }
    if (str_ends_with($url, '/shelly') && str_contains($url, '192.168.1.51')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['gen' => 2, 'mac' => '112233445566', 'app' => 'Plus1PM', 'auth_en' => true, 'model' => 'SNSW-001P16EU']),
            'headers' => [],
            'error' => '',
        ];
    }
    if (str_contains($url, '/rpc/Shelly.GetStatus') && str_contains($url, '192.168.1.51')) {
        if ($auth === '') {
            return [
                'ok' => false,
                'status' => 401,
                'body' => '',
                'headers' => ['www-authenticate' => 'Digest qop="auth", realm="shellyplus1pm-112233445566", nonce="abc", algorithm=SHA-256'],
                'error' => 'HTTP 401',
            ];
        }
        if (!str_starts_with($auth, 'Digest ')) {
            return ['ok' => false, 'status' => 401, 'body' => '', 'headers' => [], 'error' => 'need digest'];
        }

        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['switch:0' => ['output' => true, 'apower' => 4.2, 'voltage' => 230.1, 'current' => 0.02]]),
            'headers' => [],
            'error' => '',
        ];
    }
    if (str_ends_with($url, '/shelly') && str_contains($url, '192.168.1.52')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['gen' => 2, 'mac' => 'AABBCCDDEE01', 'app' => 'PlusPlugS', 'auth_en' => false, 'model' => 'SNPL-00112EU']),
            'headers' => [],
            'error' => '',
        ];
    }
    if (str_contains($url, '/rpc/Shelly.GetStatus') && str_contains($url, '192.168.1.52')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['switch:0' => ['output' => false, 'apower' => 0.0]]),
            'headers' => [],
            'error' => '',
        ];
    }
    if (str_ends_with($url, '/shelly') && str_contains($url, '192.168.1.53')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['type' => 'SHSW-25', 'mac' => 'AABBCCDDEE53', 'auth' => false]),
            'headers' => [],
            'error' => '',
        ];
    }
    if (str_ends_with($url, '/settings') && str_contains($url, '192.168.1.53')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['name' => 'Garage', 'relays' => [['name' => 'Left door'], ['name' => 'Right door']]]),
            'headers' => [],
            'error' => '',
        ];
    }
    if (str_ends_with($url, '/status') && str_contains($url, '192.168.1.53')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['relays' => [['ison' => true], ['ison' => false]]]),
            'headers' => [],
            'error' => '',
        ];
    }
    if (str_ends_with($url, '/shelly') && str_contains($url, '192.168.1.54')) {
        return [
            'ok' => true,
            'status' => 200,
            'body' => json_encode(['type' => 'SHSW-1', 'mac' => 'AABBCCDDEE54', 'auth' => true]),
            'headers' => [],
            'error' => '',
        ];
    }
    if (str_contains($url, '192.168.1.54')) {
        return [
            'ok' => false,
            'status' => 401,
            'body' => '',
            'headers' => ['www-authenticate' => 'Basic realm="shelly"'],
            'error' => 'HTTP 401',
        ];
    }
    if (str_contains($url, '192.168.1.210/status')) {
        return ['ok' => true, 'status' => 200, 'body' => '<on>1</on>', 'headers' => [], 'error' => ''];
    }
    if (str_contains($url, '192.168.1.210/')) {
        return ['ok' => true, 'status' => 200, 'body' => 'OK', 'headers' => [], 'error' => ''];
    }

    return ['ok' => false, 'status' => 404, 'body' => '', 'headers' => [], 'error' => 'unexpected ' . $url];
});

$inveo = YarboHttpSwitch::inveoUrls('192.168.1.199');
assert_true(($inveo['on_url'] ?? '') === 'http://192.168.1.199/stat.php?on=1', 'Inveo on URL');
assert_true(($inveo['switch_type'] ?? '') === 'toggle', 'Inveo defaults to toggle');
assert_true(($inveo['send_immediately'] ?? true) === false, 'Inveo waits for the auth challenge');

$http = new YarboHttpSwitch($root);
$saved = $http->saveSwitch([
    'name' => 'Light',
    'switch_type' => 'toggle',
    'on_url' => 'http://192.168.1.199/stat.php?on=1',
    'off_url' => 'http://192.168.1.199/stat.php?off=1',
    'username' => 'admin',
    'password' => 'secret',
    'send_immediately' => false,
]);
assert_true(($saved['ok'] ?? false) === true, 'save Inveo toggle switch');
$id = (string) ($saved['switch']['id'] ?? '');
assert_true(YarboHttpSwitch::isHomeId($id), 'HTTP switch home id');
assert_true(($saved['switch']['password_set'] ?? false) === true, 'password stored');
assert_true(!array_key_exists('password', $saved['switch']), 'public switch hides password');

$calls = [];
$on = $http->command($id, 'on');
assert_true(($on['ok'] ?? false) === true, 'Inveo on after Basic challenge');
assert_true(($on['device']['on'] ?? false) === true, 'toggle remembers on');
assert_true(count($calls) === 2, 'challenge then authenticated retry');
assert_true(($on['device']['kind'] ?? '') === 'relay', 'HTTP switch is a relay row');

$needsStatus = $http->saveSwitch([
    'name' => 'Pump',
    'on_url' => 'http://192.168.1.210/on',
    'off_url' => 'http://192.168.1.210/off',
]);
assert_true(($needsStatus['ok'] ?? false) === false, 'default HTTP switch type is stateful and needs a status URL');
$stateful = $http->saveSwitch([
    'name' => 'Pump',
    'switch_type' => 'stateful',
    'on_url' => 'http://192.168.1.210/on',
    'off_url' => 'http://192.168.1.210/off',
    'status_url' => 'http://192.168.1.210/status',
    'status_pattern' => '<on>1',
]);
assert_true(($stateful['ok'] ?? false) === true, 'save stateful HTTP switch');
$statefulId = (string) ($stateful['switch']['id'] ?? '');
$http->refreshAll();
$statefulRow = null;
foreach ($http->homeRows() as $row) {
    if (($row['id'] ?? '') === $statefulId) {
        $statefulRow = $row;
    }
}
assert_true(($statefulRow['on'] ?? false) === true, 'status pattern marks the switch on');

$blank = $http->saveSwitch([
    'id' => $id,
    'name' => 'Light',
    'on_url' => 'http://192.168.1.199/stat.php?on=1',
    'off_url' => 'http://192.168.1.199/stat.php?off=1',
    'username' => 'admin',
    'password' => '',
]);
assert_true(($blank['switch']['password_set'] ?? false) === true, 'blank password keeps the saved one');

$shelly = new YarboShelly($root);
$gen1 = $shelly->addHost('192.168.1.50');
assert_true(($gen1['ok'] ?? false) === true && (int) ($gen1['channels'] ?? 0) === 1, 'Gen1 relay added');
$shellyId = 'shelly:aabbccddeeff:0';
$rows = $shelly->homeRows();
assert_true(($rows[0]['id'] ?? '') === $shellyId, 'Gen1 home id');
assert_true(($rows[0]['kind'] ?? '') === 'relay', 'Shelly 1 is a relay');
$cmd = $shelly->command($shellyId, 'on');
assert_true(($cmd['ok'] ?? false) === true && !empty($cmd['device']['on']), 'Gen1 relay turns on');

$shelly->saveSettings(['username' => 'admin', 'password' => 'shelly-pass']);
$gen2 = $shelly->addHost('192.168.1.51');
assert_true(($gen2['ok'] ?? false) === true, 'Gen2 relay added after digest challenge');
$gen2Rows = array_values(array_filter($shelly->homeRows(), static fn (array $row): bool => ($row['id'] ?? '') === 'shelly:112233445566:0'));
assert_true(($gen2Rows[0]['kind'] ?? '') === 'relay', 'Plus1PM is a relay');
assert_true(($gen2Rows[0]['power_w'] ?? null) === 4.2, 'Gen2 power copied');
$plug = $shelly->addHost('192.168.1.52');
assert_true(($plug['ok'] ?? false) === true, 'Gen2 plug added');
$plugRows = array_values(array_filter($shelly->homeRows(), static fn (array $row): bool => ($row['id'] ?? '') === 'shelly:aabbccddee01:0'));
assert_true(($plugRows[0]['kind'] ?? '') === 'plug', 'Plus Plug S is a plug');
$dual = $shelly->addHost('192.168.1.53');
assert_true(($dual['ok'] ?? false) === true && (int) ($dual['channels'] ?? 0) === 2, 'two-channel Shelly splits into two rows');
$dualRows = array_values(array_filter($shelly->homeRows(), static fn (array $row): bool => str_starts_with((string) ($row['id'] ?? ''), 'shelly:aabbccddee53:')));
assert_true(count($dualRows) === 2, 'channel split keeps both relays');
assert_true(($dualRows[0]['name'] ?? '') === 'Left door' && ($dualRows[1]['name'] ?? '') === 'Right door', 'channel names come from the device');
$denied = $shelly->addHost('192.168.1.54');
assert_true(($denied['ok'] ?? false) === false, 'Shelly auth failure is reported');

file_put_contents($root . '/data/hub-config.json', json_encode([
    'modules' => ['yarbo' => true, 'home' => true],
    'active_module' => 'home',
]));
$home = new YarboHome($root);
assert_true(YarboHome::isLanHomeId($id), 'HTTP id is a LAN home id');
assert_true(YarboHome::deviceAcceptsCommand($id, 'on', 'relay'), 'automations can turn the switch on');
assert_true(!YarboHome::deviceAcceptsCommand($id, 'brightness', 'relay'), 'no brightness on HTTP switch');
$dash = $home->dashboard();
$dashIds = [];
foreach (is_array($dash['devices'] ?? null) ? $dash['devices'] : [] as $row) {
    if (is_array($row)) {
        $dashIds[(string) ($row['id'] ?? '')] = $row;
    }
}
assert_true(isset($dashIds[$id]), 'HTTP switch appears on the Home dashboard');
assert_true(($dashIds[$id]['kind'] ?? '') === 'relay', 'named Light stays a relay');
assert_true(($dashIds[$id]['name'] ?? '') === 'Light', 'Inveo switch keeps the saved name');
$homeOn = $home->command(['id' => $id, 'command' => 'on']);
assert_true(($homeOn['ok'] ?? false) === true, 'Home command turns the Inveo switch on');
YarboLanHttp::setTransport(static function (): array {
    return ['ok' => false, 'status' => 0, 'body' => '', 'headers' => [], 'error' => 'Inveo timed out'];
});
$failed = $http->command($id, 'off');
assert_true(($failed['ok'] ?? false) === false, 'failed Inveo command reports the error');
$afterFail = $http->homeRows()[0] ?? [];
assert_true(($afterFail['available'] ?? false) === true, 'toggle stays controllable after a failed command');
assert_true(str_contains((string) ($afterFail['status'] ?? ''), 'timed out'), 'toggle shows the last command error');
YarboLanHttp::setTransport(null);

$public = $shelly->publicSettings();
assert_true(!isset($public['password']), 'Shelly public settings hide the password');
assert_true(($public['password_set'] ?? false) === true, 'Shelly password_set');

YarboLanHttp::setTransport(null);

$index = (string) file_get_contents(dirname(__DIR__) . '/public/index.php');
$js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/app.js');
$api = (string) file_get_contents(dirname(__DIR__) . '/public/api/home.php');
assert_true(str_contains($index, 'id="home-shelly-discover"'), 'Shelly look-for button');
assert_true(str_contains($index, 'id="home-http-inveo-fill"'), 'Inveo URL helper');
assert_true(str_contains($index, 'data-reveal="shelly_password"'), 'Shelly password Show');
assert_true(str_contains($index, 'id="home-http-password"'), 'HTTP switch password field');
assert_true(str_contains($js, 'http_switch_password:'), 'HTTP switch password Show uses the saved secret');
assert_true(str_contains($index, 'value="stateful" selected'), 'HTTP switch type defaults to stateful');
assert_true(str_contains($js, "action: 'shelly_discover'"), 'Shelly discovery wired');
assert_true(str_contains($js, "case 'relay':\n            return 'Relay';"), 'Home tiles label LAN relays');
assert_true(str_contains($js, "action: 'http_switch_save'"), 'HTTP switch save wired');
assert_true(str_contains($api, "'http_switch_save'"), 'home API saves HTTP switches');

echo "test_home_shelly_http.php OK\n";

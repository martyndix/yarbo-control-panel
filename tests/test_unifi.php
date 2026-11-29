<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

$root = sys_get_temp_dir() . '/yarbo-unifi-' . bin2hex(random_bytes(3));
mkdir($root . '/data', 0775, true);

$unifi = new Yarbo\YarboUnifi($root);

if (Yarbo\YarboUnifi::homeId('camera', 'abc') !== 'unifi:camera:abc') {
    fwrite(STDERR, "homeId failed\n");
    exit(1);
}
$parsed = Yarbo\YarboUnifi::parseHomeId('unifi:door:xyz');
if (($parsed['kind'] ?? '') !== 'door' || ($parsed['native_id'] ?? '') !== 'xyz') {
    fwrite(STDERR, 'parse ' . json_encode($parsed) . "\n");
    exit(1);
}
if (Yarbo\YarboUnifi::parseHomeId('1:2') !== null) {
    fwrite(STDERR, "matter id parsed as unifi\n");
    exit(1);
}
if (!Yarbo\YarboUnifi::isRelayHomeId('unifi:relay:usl1:1') || Yarbo\YarboUnifi::isRelayHomeId('unifi:sensor:rin-usl1-0')) {
    fwrite(STDERR, "isRelayHomeId should match relay outputs only\n");
    exit(1);
}
if (Yarbo\YarboUnifi::normalizeHost('https://192.168.1.1/protect') !== '192.168.1.1') {
    fwrite(STDERR, "host normalize failed\n");
    exit(1);
}
if (Yarbo\YarboUnifi::unlockPath('door-1', 'open') !== '/doors/door-1/unlock?control_cmd=open') {
    fwrite(STDERR, "unlock path " . Yarbo\YarboUnifi::unlockPath('door-1', 'open') . "\n");
    exit(1);
}

if (Yarbo\YarboUnifi::flattenAccessItems([[['id' => 'a'], ['id' => 'b']], ['id' => 'c']]) !== [['id' => 'a'], ['id' => 'b'], ['id' => 'c']]) {
    fwrite(STDERR, "flattenAccessItems failed\n");
    exit(1);
}

if (!$unifi->save([
    'unifi_host' => '192.168.1.1',
    'unifi_protect_api_key' => 'protect-secret',
    'unifi_access_token' => 'access-secret',
    'show_on_home' => ['unifi:camera:cam1', 'not-a-unifi-id'],
])) {
    fwrite(STDERR, "save failed\n");
    exit(1);
}
$view = $unifi->publicView();
if ($view['host'] !== '192.168.1.1' || empty($view['protect_api_key_set']) || empty($view['access_token_set'])) {
    fwrite(STDERR, 'publicView ' . json_encode($view) . "\n");
    exit(1);
}
if (isset($view['protect_api_key']) || isset($view['access_token'])) {
    fwrite(STDERR, "secrets leaked in publicView\n");
    exit(1);
}
if (!is_array($view['devices'] ?? null)) {
    fwrite(STDERR, "publicView devices missing\n");
    exit(1);
}
if ($view['show_on_home'] !== ['unifi:camera:cam1']) {
    fwrite(STDERR, 'show_on_home ' . json_encode($view['show_on_home']) . "\n");
    exit(1);
}
if (($view['doors_tile'] ?? null) !== true) {
    fwrite(STDERR, 'doors_tile default ' . json_encode($view['doors_tile'] ?? null) . "\n");
    exit(1);
}
if (($view['doors_tile_sensors'] ?? null) !== false) {
    fwrite(STDERR, 'doors_tile_sensors default ' . json_encode($view['doors_tile_sensors'] ?? null) . "\n");
    exit(1);
}

$calls = [];
$doorDps = 'close';
$lightPrivateHtml = true;
$lightPublicFail = false;
$sensorOpen = false;
$sensorTemp = 21.9;
$sensorHumidity = 72.0;
$liveLightOn = false;
$liveLightForce = false;
$livePirMotion = true;
$unifi->setTransport(function (string $method, string $url, array $headers, ?string $body, float $timeout, bool $binary) use (&$calls, &$doorDps, &$lightPrivateHtml, &$lightPublicFail, &$sensorOpen, &$sensorTemp, &$sensorHumidity, &$liveLightOn, &$liveLightForce, &$livePirMotion): array {
    $calls[] = [$method, $url, $headers, $body];
    if (str_contains($url, '/rtsps-stream')) {
        return [
            'status' => 200,
            'body' => json_encode([
                'high' => 'rtsps://192.168.1.1:7441/high',
                'medium' => 'rtsps://192.168.1.1:7441/token',
                'low' => 'rtsps://192.168.1.1:7441/low',
            ]),
            'content_type' => 'application/json',
        ];
    }
    if (str_contains($url, '/cameras') && !str_contains($url, '/snapshot')) {
        return [
            'status' => 200,
            'body' => json_encode([['id' => 'cam1', 'name' => 'Driveway', 'isConnected' => true, 'type' => 'G5']]),
            'content_type' => 'application/json',
        ];
    }
    if ($method === 'PATCH' && str_contains($url, '/lights/')) {
        $decoded = json_decode((string) $body, true);
        $private = str_contains($url, '/proxy/protect/api/lights');
        if ($private) {
            if ($lightPrivateHtml) {
                return [
                    'status' => 200,
                    'body' => '<html><title>UniFi OS</title></html>',
                    'content_type' => 'text/html',
                ];
            }
            if (!is_array($decoded) || !array_key_exists('isLedForceOn', $decoded['lightOnSettings'] ?? [])) {
                return [
                    'status' => 400,
                    'body' => json_encode(['error' => 'need isLedForceOn']),
                    'content_type' => 'application/json',
                    'error' => 'bad private light',
                ];
            }
            $force = (bool) $decoded['lightOnSettings']['isLedForceOn'];
            return [
                'status' => 200,
                'body' => json_encode([
                    'id' => 'light1',
                    'name' => 'Flood',
                    'isLightOn' => $force,
                    'lightOnSettings' => ['isLedForceOn' => $force],
                    'isLightForceEnabled' => $force,
                    'lightModeSettings' => ['mode' => 'always'],
                ]),
                'content_type' => 'application/json',
            ];
        }
        if (!is_array($decoded) || array_key_exists('lightMode', $decoded) || !array_key_exists('isLightForceEnabled', $decoded) || $lightPublicFail) {
            return [
                'status' => 400,
                'body' => json_encode([
                    'error' => "Failed to parse 'request-body'",
                    'name' => 'AJV_PARSE_ERROR',
                    'entity' => 'request-body',
                    'issues' => [['instancePath' => '', 'message' => 'must NOT have additional properties']],
                ]),
                'content_type' => 'application/json',
                'error' => 'bad light',
            ];
        }
        $force = (bool) ($decoded['isLightForceEnabled'] ?? false);
        return [
            'status' => 200,
            'body' => json_encode([
                'id' => 'light1',
                'name' => 'Flood',
                'isLightOn' => $force,
                'isLightForceEnabled' => $force,
                'lightModeSettings' => ['mode' => 'always'],
            ]),
            'content_type' => 'application/json',
        ];
    }
    if (str_contains($url, '/lights')) {
        return [
            'status' => 200,
            'body' => json_encode(['data' => [[
                'id' => 'light1',
                'name' => 'Flood',
                'isLightOn' => $liveLightOn,
                'isLightForceEnabled' => $liveLightForce,
                'isPirMotionDetected' => $livePirMotion,
                'lastMotion' => $livePirMotion ? 1_800_000_100_000 : 1_800_000_000_000,
                'lightModeSettings' => ['mode' => 'always'],
            ]]]),
            'content_type' => 'application/json',
        ];
    }
    if (str_contains($url, '/sensors')) {
        return [
            'status' => 200,
            'body' => json_encode([[
                'id' => 'sense1',
                'name' => 'Garage',
                'type' => 'UFP-SENSE',
                'isOpened' => $sensorOpen,
                'openStatusChangedAt' => 1_700_000_000_000,
                'stats' => [
                    'temperature' => ['value' => $sensorTemp],
                    'humidity' => ['value' => $sensorHumidity],
                ],
            ], [
                'id' => 'motion1',
                'name' => 'Bathroom motion',
                'type' => 'UFP-SENSE',
                'isOpened' => false,
                'isMotionDetected' => false,
                'motionDetectedAt' => 1_800_000_000_000,
            ]]),
            'content_type' => 'application/json',
        ];
    }
    if ($method === 'POST' && str_contains($url, '/relays/') && str_contains($url, '/activate')) {
        $decoded = json_decode((string) $body, true);
        if (($decoded['state'] ?? '') !== 'on') {
            return ['status' => 400, 'body' => '', 'content_type' => '', 'error' => 'bad relay'];
        }
        if (!str_contains($url, '/relays/relay1/outputs/1/activate')) {
            return ['status' => 404, 'body' => '', 'content_type' => '', 'error' => 'bad relay path'];
        }
        return ['status' => 200, 'body' => '{}', 'content_type' => 'application/json'];
    }
    if (str_contains($url, '/relays')) {
        return [
            'status' => 200,
            'body' => json_encode([[
                'id' => 'relay1',
                'name' => 'Garage',
                'type' => 'UL-Relay',
                'state' => 'CONNECTED',
                'outputs' => [
                    ['id' => 1, 'name' => 'Gate', 'state' => 'off'],
                ],
            ]]),
            'content_type' => 'application/json',
        ];
    }
    if (str_contains($url, '/doors') && $method === 'GET') {
        return [
            'status' => 200,
            'body' => json_encode([
                'code' => 'SUCCESS',
                'data' => [[
                    'id' => 'door1',
                    'name' => 'Front',
                    'door_lock_relay_status' => 'lock',
                    'door_position_status' => $doorDps,
                    // Unlock / credential activity — must not become Last change.
                    'last_activity' => 1_600_000_000_000,
                    'is_bind_hub' => true,
                ]],
            ]),
            'content_type' => 'application/json',
        ];
    }
    if (str_contains($url, '/unlock')) {
        if ($method !== 'PUT' && $method !== 'POST') {
            return ['status' => 405, 'body' => '', 'content_type' => '', 'error' => 'method'];
        }
        if (!str_contains($url, 'control_cmd=open')) {
            return ['status' => 400, 'body' => '', 'content_type' => '', 'error' => 'missing control_cmd'];
        }
        return ['status' => 200, 'body' => json_encode(['code' => 'SUCCESS']), 'content_type' => 'application/json'];
    }
    if (str_contains($url, '/devices')) {
        return [
            'status' => 200,
            'body' => json_encode([
                'code' => 'SUCCESS',
                'data' => [[
                    ['id' => '7483c2773855', 'name' => 'UA-HUB-3855', 'type' => 'UAH', 'location_id' => 'door1', 'full_name' => 'Front - UA-HUB-3855'],
                    ['id' => 'f492bfd28ced', 'name' => 'UA-LITE-8CED', 'type' => 'UDA-LITE'],
                ]],
            ]),
            'content_type' => 'application/json',
        ];
    }
    if (str_contains($url, '/snapshot')) {
        return ['status' => 200, 'body' => 'JFIF', 'content_type' => 'image/jpeg'];
    }

    return ['status' => 404, 'body' => '', 'content_type' => '', 'error' => 'unexpected ' . $url];
});

$probe = $unifi->probe();
if (!($probe['ok'] ?? false) || ($probe['counts']['cameras'] ?? 0) !== 1 || ($probe['counts']['doors'] ?? 0) !== 1) {
    fwrite(STDERR, 'probe ' . json_encode($probe) . "\n");
    exit(1);
}
if (($probe['counts']['hubs'] ?? 0) !== 1 || ($probe['counts']['relays'] ?? 0) !== 1) {
    fwrite(STDERR, 'hubs/relays ' . json_encode($probe['counts'] ?? []) . "\n");
    exit(1);
}
$probeIds = array_column($probe['devices'] ?? [], 'id');
if (!in_array('unifi:hub:7483c2773855', $probeIds, true) || !in_array('unifi:sensor:dps-door1', $probeIds, true) || !in_array('unifi:relay:relay1:1', $probeIds, true)) {
    fwrite(STDERR, 'access extras ' . json_encode($probeIds) . "\n");
    exit(1);
}
if (!in_array('unifi:sensor:pir-light1', $probeIds, true)) {
    fwrite(STDERR, 'floodlight PIR missing from catalog ' . json_encode($probeIds) . "\n");
    exit(1);
}
$pirRow = null;
foreach ($probe['devices'] ?? [] as $row) {
    if (is_array($row) && ($row['id'] ?? '') === 'unifi:sensor:pir-light1') {
        $pirRow = $row;
        break;
    }
}
if (($pirRow['kind'] ?? '') !== 'sensor' || ($pirRow['has_motion'] ?? false) !== true || ($pirRow['companion_of'] ?? '') !== 'unifi:light:light1') {
    fwrite(STDERR, 'floodlight PIR row ' . json_encode($pirRow) . "\n");
    exit(1);
}
if (($pirRow['motion'] ?? false) !== true || ($pirRow['name'] ?? '') !== 'Flood motion') {
    fwrite(STDERR, 'floodlight PIR motion ' . json_encode($pirRow) . "\n");
    exit(1);
}
$hubRow = null;
$doorRow = null;
foreach ($probe['devices'] ?? [] as $row) {
    if (!is_array($row)) {
        continue;
    }
    if (($row['id'] ?? '') === 'unifi:hub:7483c2773855') {
        $hubRow = $row;
    }
    if (($row['id'] ?? '') === 'unifi:door:door1') {
        $doorRow = $row;
    }
}
if (($hubRow['dps_label'] ?? '') !== 'Closed' || ($doorRow['dps_label'] ?? '') !== 'Closed') {
    fwrite(STDERR, 'hub/door missing Closed DPS ' . json_encode([$hubRow, $doorRow]) . "\n");
    exit(1);
}
if ((int) ($doorRow['open_changed_at'] ?? 0) !== 0) {
    fwrite(STDERR, 'Access last_activity must not set open_changed_at ' . json_encode($doorRow) . "\n");
    exit(1);
}
if (($doorRow['open'] ?? null) !== false) {
    fwrite(STDERR, 'Access DPS Closed must set open=false ' . json_encode($doorRow) . "\n");
    exit(1);
}
$doorDps = 'open';
$unifi->refreshAccessDoors();
$openedInv = json_decode((string) file_get_contents($root . '/data/unifi-inventory.json'), true);
$hubOpen = null;
$doorOpen = null;
foreach ($openedInv['hubs'] ?? [] as $row) {
    if (is_array($row) && ($row['id'] ?? '') === 'unifi:hub:7483c2773855') {
        $hubOpen = $row;
    }
}
foreach ($openedInv['doors'] ?? [] as $row) {
    if (is_array($row) && ($row['id'] ?? '') === 'unifi:door:door1') {
        $doorOpen = $row;
    }
}
if (($hubOpen['dps_label'] ?? '') !== 'Open' || ($hubOpen['open'] ?? false) !== true) {
    fwrite(STDERR, 'Access open did not reach the controller tile ' . json_encode($hubOpen) . "\n");
    exit(1);
}
if (($doorOpen['dps_label'] ?? '') !== 'Open') {
    fwrite(STDERR, 'Access open did not reach the door tile ' . json_encode($doorOpen) . "\n");
    exit(1);
}
$doorDps = 'opened';
$unifi->refreshAccessDoors();
$openedWord = json_decode((string) file_get_contents($root . '/data/unifi-inventory.json'), true);
$hubOpenedWord = null;
foreach ($openedWord['hubs'] ?? [] as $row) {
    if (is_array($row) && ($row['id'] ?? '') === 'unifi:hub:7483c2773855') {
        $hubOpenedWord = $row;
        break;
    }
}
if (($hubOpenedWord['dps_label'] ?? '') !== 'Open') {
    fwrite(STDERR, 'opened must map to Open ' . json_encode($hubOpenedWord) . "\n");
    exit(1);
}
$dpsSensor = null;
foreach ($openedWord['sensors'] ?? [] as $row) {
    if (is_array($row) && ($row['id'] ?? '') === 'unifi:sensor:dps-door1') {
        $dpsSensor = $row;
        break;
    }
}
if (($dpsSensor['has_open'] ?? false) !== true || ($dpsSensor['open'] ?? null) !== true) {
    fwrite(STDERR, 'Access DPS sensor must expose has_open + open for Automations ' . json_encode($dpsSensor) . "\n");
    exit(1);
}
if ((int) ($dpsSensor['open_changed_at'] ?? 0) !== 0) {
    fwrite(STDERR, 'Access DPS sensor must not use last_activity as open_changed_at ' . json_encode($dpsSensor) . "\n");
    exit(1);
}
$garage = null;
foreach ($probe['devices'] ?? [] as $row) {
    if (is_array($row) && ($row['id'] ?? '') === 'unifi:sensor:sense1') {
        $garage = $row;
        break;
    }
}
if (($garage['status'] ?? '') !== 'Closed · 21.9° · 72% RH' || ($garage['open'] ?? true) !== false) {
    fwrite(STDERR, 'Protect sensor mapping ' . json_encode($garage) . "\n");
    exit(1);
}
if (($garage['has_open'] ?? false) !== true || !empty($garage['has_motion'])) {
    fwrite(STDERR, 'Garage contact flags ' . json_encode($garage) . "\n");
    exit(1);
}
if ((int) ($garage['open_changed_at'] ?? 0) !== 1_700_000_000) {
    fwrite(STDERR, 'Protect openStatusChangedAt not mapped ' . json_encode($garage) . "\n");
    exit(1);
}
$bathMotion = null;
foreach ($probe['devices'] ?? [] as $row) {
    if (is_array($row) && ($row['id'] ?? '') === 'unifi:sensor:motion1') {
        $bathMotion = $row;
        break;
    }
}
if ($bathMotion === null
    || ($bathMotion['has_open'] ?? true) !== false
    || ($bathMotion['has_motion'] ?? false) !== true
    || ($bathMotion['open'] ?? null) !== null
    || (int) ($bathMotion['motion_at'] ?? 0) !== 1_800_000_000
) {
    fwrite(STDERR, 'Bathroom motion must not report open/closed ' . json_encode($bathMotion) . "\n");
    exit(1);
}
$sensorOpen = true;
$sensorTemp = 22.4;
$sensorHumidity = 65.0;
$unifi->refreshAccessDoors();
$senseInv = json_decode((string) file_get_contents($root . '/data/unifi-inventory.json'), true);
$garageLive = null;
$dpsKept = null;
foreach ($senseInv['sensors'] ?? [] as $row) {
    if (!is_array($row)) {
        continue;
    }
    if (($row['id'] ?? '') === 'unifi:sensor:sense1') {
        $garageLive = $row;
    }
    if (($row['id'] ?? '') === 'unifi:sensor:dps-door1') {
        $dpsKept = $row;
    }
}
if (($garageLive['open'] ?? false) !== true || ($garageLive['status'] ?? '') !== 'Open · 22.4° · 65% RH') {
    fwrite(STDERR, 'Protect sensor did not update Open/temp/RH ' . json_encode($garageLive) . "\n");
    exit(1);
}
if ($dpsKept === null) {
    fwrite(STDERR, "Protect sensor refresh dropped Access DPS rows\n");
    exit(1);
}
$sensorOpen = false;
$sensorTemp = 21.9;
$sensorHumidity = 72.0;
$doorDps = 'close';
$floodRow = null;
foreach ($probe['devices'] ?? [] as $row) {
    if (is_array($row) && ($row['id'] ?? '') === 'unifi:light:light1') {
        $floodRow = $row;
        break;
    }
}
if (($floodRow['on'] ?? true) !== false || ($floodRow['status'] ?? '') !== 'Off') {
    fwrite(STDERR, 'schedule always must not count as On ' . json_encode($floodRow) . "\n");
    exit(1);
}
$liveLightOn = true;
$liveLightForce = true;
$unifi->refreshAccessDoors();
$appOnInv = json_decode((string) file_get_contents($root . '/data/unifi-inventory.json'), true);
$appOnFlood = null;
foreach ($appOnInv['lights'] ?? [] as $row) {
    if (is_array($row) && ($row['id'] ?? '') === 'unifi:light:light1') {
        $appOnFlood = $row;
        break;
    }
}
if (($appOnFlood['on'] ?? false) !== true || ($appOnFlood['status'] ?? '') !== 'On') {
    fwrite(STDERR, 'Protect app On did not reach the floodlight tile ' . json_encode($appOnFlood) . "\n");
    exit(1);
}
$liveLightOn = false;
$liveLightForce = false;
$unifi->refreshAccessDoors();
$appOffInv = json_decode((string) file_get_contents($root . '/data/unifi-inventory.json'), true);
$appOffFlood = null;
foreach ($appOffInv['lights'] ?? [] as $row) {
    if (is_array($row) && ($row['id'] ?? '') === 'unifi:light:light1') {
        $appOffFlood = $row;
        break;
    }
}
if (($appOffFlood['on'] ?? true) !== false || ($appOffFlood['status'] ?? '') !== 'Off') {
    fwrite(STDERR, 'Protect app Off did not reach the floodlight tile ' . json_encode($appOffFlood) . "\n");
    exit(1);
}

$light = $unifi->command(['id' => 'unifi:light:light1', 'command' => 'on']);
if (!($light['ok'] ?? false) || empty($light['on'])) {
    fwrite(STDERR, 'light ' . json_encode($light) . "\n");
    exit(1);
}
$lightPatched = false;
$lightForceLed = false;
$firstJsonLight = true;
foreach ($calls as $call) {
    if (($call[0] ?? '') !== 'PATCH' || !str_contains((string) ($call[1] ?? ''), '/lights/')) {
        continue;
    }
    $decoded = json_decode((string) ($call[3] ?? ''), true);
    $url = (string) ($call[1] ?? '');
    if (isset($decoded['lightModeSettings']) || array_key_exists('lightMode', $decoded ?: [])) {
        fwrite(STDERR, "light PATCH must not set the schedule " . json_encode($decoded) . "\n");
        exit(1);
    }
    if (($decoded['isLightForceEnabled'] ?? null) === true && !isset($decoded['lightModeSettings'])) {
        $lightPatched = true;
    }
    if ($firstJsonLight) {
        $firstJsonLight = false;
        if (str_contains($url, '/proxy/protect/integration/v1/lights')
            && ($decoded['isLightForceEnabled'] ?? null) === true
            && (int) ($decoded['lightDeviceSettings']['ledLevel'] ?? 0) === 6) {
            $lightForceLed = true;
        }
    }
}
if (!$lightPatched) {
    fwrite(STDERR, "light did not force the LED\n");
    exit(1);
}
if (!$lightForceLed) {
    fwrite(STDERR, "light did not PATCH public isLightForceEnabled with ledLevel first\n");
    exit(1);
}

$lightOff = $unifi->command(['id' => 'unifi:light:light1', 'command' => 'off']);
if (!($lightOff['ok'] ?? false) || !array_key_exists('on', $lightOff) || !empty($lightOff['on'])) {
    fwrite(STDERR, 'light off ' . json_encode($lightOff) . "\n");
    exit(1);
}
$lightForceOff = false;
foreach (array_reverse($calls) as $call) {
    if (($call[0] ?? '') !== 'PATCH' || !str_contains((string) ($call[1] ?? ''), '/lights/')) {
        continue;
    }
    $decoded = json_decode((string) ($call[3] ?? ''), true);
    $lightForceOff = (($decoded['lightOnSettings']['isLedForceOn'] ?? null) === false
        || ($decoded['isLightForceEnabled'] ?? null) === false)
        && !isset($decoded['lightModeSettings']);
    break;
}
if (!$lightForceOff) {
    fwrite(STDERR, "light off did not force the LED off\n");
    exit(1);
}

$lightPublicFail = true;
$lightPrivateHtml = true;
$htmlTrap = $unifi->command(['id' => 'unifi:light:light1', 'command' => 'on']);
if ($htmlTrap['ok'] ?? false) {
    fwrite(STDERR, "HTML login page must not count as floodlight on " . json_encode($htmlTrap) . "\n");
    exit(1);
}
$lightPrivateHtml = false;
$privateFallback = $unifi->command(['id' => 'unifi:light:light1', 'command' => 'on']);
if (!($privateFallback['ok'] ?? false) || empty($privateFallback['on'])) {
    fwrite(STDERR, 'private JSON fallback ' . json_encode($privateFallback) . "\n");
    exit(1);
}
$usedPrivateJson = false;
foreach (array_reverse($calls) as $call) {
    if (($call[0] ?? '') !== 'PATCH' || !str_contains((string) ($call[1] ?? ''), '/proxy/protect/api/lights')) {
        continue;
    }
    $decoded = json_decode((string) ($call[3] ?? ''), true);
    $usedPrivateJson = ($decoded['lightOnSettings']['isLedForceOn'] ?? null) === true;
    break;
}
if (!$usedPrivateJson) {
    fwrite(STDERR, "public fail should fall back to private isLedForceOn\n");
    exit(1);
}
$lightPublicFail = false;
$lightPrivateHtml = true;

$relay = $unifi->command(['id' => 'unifi:relay:relay1:1', 'command' => 'on']);
if (!($relay['ok'] ?? false) || empty($relay['on'])) {
    fwrite(STDERR, 'relay ' . json_encode($relay) . "\n");
    exit(1);
}
$relayPosted = false;
foreach ($calls as $call) {
    if (($call[0] ?? '') === 'POST' && str_contains((string) ($call[1] ?? ''), '/relays/relay1/outputs/1/activate')) {
        $relayPosted = true;
        break;
    }
}
if (!$relayPosted) {
    fwrite(STDERR, "relay did not POST activate\n");
    exit(1);
}

if (!$unifi->setShowOnHome('unifi:light:light1', true) || !$unifi->setShowOnHome('unifi:relay:relay1:1', true)) {
    fwrite(STDERR, "show on home after command failed\n");
    exit(1);
}
$lightOnAgain = $unifi->command(['id' => 'unifi:light:light1', 'command' => 'on']);
if (!($lightOnAgain['ok'] ?? false) || empty($lightOnAgain['on'])) {
    fwrite(STDERR, 'light on again ' . json_encode($lightOnAgain) . "\n");
    exit(1);
}
$homeRows = [];
foreach ($unifi->homeRows() as $row) {
    if (is_array($row) && isset($row['id'])) {
        $homeRows[$row['id']] = $row;
    }
}
if (($homeRows['unifi:light:light1']['on'] ?? false) !== true) {
    fwrite(STDERR, 'homeRows light after on ' . json_encode($homeRows) . "\n");
    exit(1);
}
if (($homeRows['unifi:relay:relay1:1']['on'] ?? false) !== true) {
    fwrite(STDERR, 'homeRows relay after on ' . json_encode($homeRows) . "\n");
    exit(1);
}
$liveLights = [];
foreach ($unifi->dashboardPayload(true)['lights'] ?? [] as $row) {
    if (is_array($row) && isset($row['id'])) {
        $liveLights[$row['id']] = $row;
    }
}
if (($liveLights['unifi:light:light1']['on'] ?? false) !== true) {
    fwrite(STDERR, 'refresh light after on ' . json_encode($liveLights) . "\n");
    exit(1);
}
if (!$unifi->setShowOnHome('unifi:hub:7483c2773855', true)) {
    fwrite(STDERR, "show hub on home failed\n");
    exit(1);
}
$callsBeforeHome = count($calls);
$unifi->homeRows();
$homePolledDoors = false;
$homePolledSensors = false;
$homePolledLights = false;
foreach (array_slice($calls, $callsBeforeHome) as $call) {
    if (($call[0] ?? '') !== 'GET') {
        continue;
    }
    $url = (string) ($call[1] ?? '');
    if (str_contains($url, '/doors')) {
        $homePolledDoors = true;
    }
    if (str_contains($url, '/sensors')) {
        $homePolledSensors = true;
    }
    if (str_contains($url, '/lights')) {
        $homePolledLights = true;
    }
}
if ($homePolledDoors) {
    fwrite(STDERR, "homeRows must not poll Access doors (that blocks website light commands)\n");
    exit(1);
}
if ($homePolledSensors) {
    fwrite(STDERR, "homeRows must not poll Protect sensors (that blocks website light commands)\n");
    exit(1);
}
if ($homePolledLights) {
    fwrite(STDERR, "homeRows must not poll Protect lights (that blocks website light commands)\n");
    exit(1);
}

$unlock = $unifi->unlockDoor('door1', 'open');
if (!($unlock['ok'] ?? false)) {
    fwrite(STDERR, 'unlock ' . json_encode($unlock) . "\n");
    exit(1);
}
$putUnlock = false;
foreach ($calls as $call) {
    if (($call[0] ?? '') === 'PUT' && str_contains((string) ($call[1] ?? ''), '/unlock')) {
        $putUnlock = true;
        break;
    }
}
if (!$putUnlock) {
    fwrite(STDERR, "unlock did not PUT\n");
    exit(1);
}

$hubUnlock = $unifi->command(['id' => 'unifi:hub:7483c2773855', 'command' => 'unlock', 'control_cmd' => 'open']);
if (!($hubUnlock['ok'] ?? false)) {
    fwrite(STDERR, 'hub unlock ' . json_encode($hubUnlock) . "\n");
    exit(1);
}
$lockLabelUnlock = $unifi->command(['id' => 'unifi:hub:7483c2773855', 'command' => 'lock', 'control_cmd' => 'open']);
if (!($lockLabelUnlock['ok'] ?? false) || empty($lockLabelUnlock['unlocked'])) {
    fwrite(STDERR, 'lock label must still unlock ' . json_encode($lockLabelUnlock) . "\n");
    exit(1);
}

$snap = $unifi->snapshotJpeg('cam1');
if ($snap !== 'JFIF') {
    fwrite(STDERR, "snapshot $snap\n");
    exit(1);
}
$cache = $root . '/data/unifi-snap-cam1.jpg';
file_put_contents($cache, 'OLDJPEG');
$cachedSnap = $unifi->snapshotJpeg('cam1');
if ($cachedSnap !== 'OLDJPEG') {
    fwrite(STDERR, "snapshot cache $cachedSnap\n");
    exit(1);
}
$freshSnap = $unifi->snapshotJpeg('cam1', true);
if ($freshSnap !== 'JFIF') {
    fwrite(STDERR, "fresh snapshot $freshSnap\n");
    exit(1);
}
if (Yarbo\YarboUnifi::SNAPSHOT_CACHE_TTL !== 4) {
    fwrite(STDERR, 'snapshot ttl ' . Yarbo\YarboUnifi::SNAPSHOT_CACHE_TTL . "\n");
    exit(1);
}
file_put_contents($cache, 'STALEJPEG');
touch($cache, time() - 30);
$snapLock = fopen($cache . '.lock', 'c');
if (!is_resource($snapLock) || !flock($snapLock, LOCK_EX)) {
    fwrite(STDERR, "could not hold snapshot lock\n");
    exit(1);
}
$callsBeforeBusy = count($calls);
$busySnap = $unifi->snapshotJpeg('cam1');
if ($busySnap !== 'STALEJPEG') {
    flock($snapLock, LOCK_UN);
    fclose($snapLock);
    fwrite(STDERR, "busy snapshot should return stale $busySnap\n");
    exit(1);
}
if (count($calls) !== $callsBeforeBusy) {
    flock($snapLock, LOCK_UN);
    fclose($snapLock);
    fwrite(STDERR, "busy snapshot must not call Protect\n");
    exit(1);
}
flock($snapLock, LOCK_UN);
fclose($snapLock);
if (Yarbo\YarboUnifi::firstRtspsUrl('{"high":"rtsps://h","medium":"rtsps://m"}') !== 'rtsps://m') {
    fwrite(STDERR, "firstRtspsUrl should prefer medium\n");
    exit(1);
}
if (Yarbo\YarboUnifi::firstRtspsUrl('{"data":{"url":"rtsp://plain"}}') !== 'rtsp://plain') {
    fwrite(STDERR, "firstRtspsUrl nested url failed\n");
    exit(1);
}
$rtsp = $unifi->rtspsUrl('unifi:camera:cam1');
if ($rtsp !== 'rtsps://192.168.1.1:7441/token') {
    fwrite(STDERR, "rtspsUrl $rtsp\n");
    exit(1);
}

$unifi->setShowOnHome('unifi:light:light1', true);
$rows = $unifi->homeRows();
$ids = array_column($rows, 'id');
if (!in_array('unifi:camera:cam1', $ids, true) || !in_array('unifi:light:light1', $ids, true)) {
    fwrite(STDERR, 'homeRows ' . json_encode($ids) . "\n");
    exit(1);
}
$camHomeRow = null;
foreach ($rows as $row) {
    if (is_array($row) && ($row['id'] ?? '') === 'unifi:camera:cam1') {
        $camHomeRow = $row;
        break;
    }
}
if ($camHomeRow === null || !empty($camHomeRow['on'])) {
    fwrite(STDERR, 'connected camera must not be on ' . json_encode($camHomeRow) . "\n");
    exit(1);
}
if (!in_array('unifi:sensor:pir-light1', $ids, true)) {
    fwrite(STDERR, 'floodlight PIR must follow the light onto Home ' . json_encode($ids) . "\n");
    exit(1);
}

$hub = new Yarbo\YarboHub($root);
if (!$hub->save(['modules' => ['yarbo' => false, 'home' => true, 'unifi' => true, 'powerwall' => false, 'lymow' => false]])) {
    fwrite(STDERR, "hub save failed\n");
    exit(1);
}
$loaded = $hub->load();
if (empty($loaded['modules']['unifi']) || empty($loaded['modules']['home'])) {
    fwrite(STDERR, 'hub modules ' . json_encode($loaded['modules']) . "\n");
    exit(1);
}

$home = new Yarbo\YarboHome($root);
$dash = $home->dashboard();
$homeIds = array_column($dash['devices'] ?? [], 'id');
if (!in_array('unifi:camera:cam1', $homeIds, true) || !in_array('unifi:light:light1', $homeIds, true)) {
    fwrite(STDERR, 'home dash ' . json_encode($homeIds) . json_encode($dash) . "\n");
    exit(1);
}
if (!in_array('unifi:sensor:pir-light1', $homeIds, true)) {
    fwrite(STDERR, 'home dash missing floodlight PIR ' . json_encode($homeIds) . "\n");
    exit(1);
}
$autoIds = array_column($dash['automation_devices'] ?? [], 'id');
if (!in_array('unifi:sensor:pir-light1', $autoIds, true)) {
    fwrite(STDERR, 'automations missing floodlight PIR ' . json_encode($autoIds) . "\n");
    exit(1);
}

$hidePir = $home->hideDevice('unifi:sensor:pir-light1', true);
if (!($hidePir['ok'] ?? false)) {
    fwrite(STDERR, 'hide PIR ' . json_encode($hidePir) . "\n");
    exit(1);
}
$afterPirHide = $home->dashboard();
$afterPirIds = array_column($afterPirHide['devices'] ?? [], 'id');
$afterPirHidden = array_column($afterPirHide['hidden_devices'] ?? [], 'id');
$afterPirAuto = array_column($afterPirHide['automation_devices'] ?? [], 'id');
if (in_array('unifi:sensor:pir-light1', $afterPirIds, true)) {
    fwrite(STDERR, 'PIR stayed on Home after hide ' . json_encode($afterPirIds) . "\n");
    exit(1);
}
if (!in_array('unifi:sensor:pir-light1', $afterPirHidden, true)) {
    fwrite(STDERR, 'PIR missing from Hidden after hide ' . json_encode($afterPirHidden) . "\n");
    exit(1);
}
if (!in_array('unifi:sensor:pir-light1', $afterPirAuto, true)) {
    fwrite(STDERR, 'hidden PIR dropped from Automations ' . json_encode($afterPirAuto) . "\n");
    exit(1);
}
if (!in_array('unifi:light:light1', $afterPirIds, true)) {
    fwrite(STDERR, 'hiding PIR must leave the floodlight on Home ' . json_encode($afterPirIds) . "\n");
    exit(1);
}
$unhidePir = $home->hideDevice('unifi:sensor:pir-light1', false);
if (!($unhidePir['ok'] ?? false)) {
    fwrite(STDERR, 'unhide PIR ' . json_encode($unhidePir) . "\n");
    exit(1);
}
$afterPirShow = array_column($home->dashboard()['devices'] ?? [], 'id');
if (!in_array('unifi:sensor:pir-light1', $afterPirShow, true)) {
    fwrite(STDERR, 'PIR missing from Home after unhide ' . json_encode($afterPirShow) . "\n");
    exit(1);
}

$hide = $home->hideDevice('unifi:camera:cam1', true);
if (!($hide['ok'] ?? false)) {
    fwrite(STDERR, 'hide ' . json_encode($hide) . "\n");
    exit(1);
}
$afterHide = array_column($home->dashboard()['devices'] ?? [], 'id');
if (in_array('unifi:camera:cam1', $afterHide, true)) {
    fwrite(STDERR, 'camera stayed after hide ' . json_encode($afterHide) . "\n");
    exit(1);
}

$accessRoot = sys_get_temp_dir() . '/yarbo-access-' . bin2hex(random_bytes(3));
mkdir($accessRoot . '/data', 0775, true);
$access = new Yarbo\YarboUnifi($accessRoot);
if (!$access->save([
    'unifi_host' => '192.168.1.1',
    'unifi_protect_api_key' => 'protect-secret',
    'unifi_access_token' => 'access-secret',
])) {
    fwrite(STDERR, "access save failed\n");
    exit(1);
}
$accessCalls = [];
$access->setTransport(function (string $method, string $url, array $headers, ?string $body, float $timeout, bool $binary) use (&$accessCalls): array {
    $accessCalls[] = [$method, $url];
    if (str_contains($url, '/proxy/protect/')) {
        return ['status' => 200, 'body' => '[]', 'content_type' => 'application/json'];
    }
    if (str_contains($url, '/proxy/access/')) {
        return ['status' => 404, 'body' => '', 'content_type' => '', 'error' => 'Access HTTP 404'];
    }
    if (str_contains($url, ':12445/') && str_contains($url, '/doors') && $method === 'GET') {
        return [
            'status' => 200,
            'body' => json_encode([
                'code' => 'SUCCESS',
                'data' => [['id' => 'door1', 'name' => 'Front', 'door_lock_relay_status' => 'lock']],
            ]),
            'content_type' => 'application/json',
        ];
    }
    if (str_contains($url, ':12445/') && str_contains($url, '/devices')) {
        return [
            'status' => 200,
            'body' => json_encode([
                'code' => 'SUCCESS',
                'data' => [[['id' => 'hub1', 'name' => 'UA-HUB-1', 'type' => 'UAH', 'location_id' => 'door1']]],
            ]),
            'content_type' => 'application/json',
        ];
    }
    if (str_contains($url, ':12445/') && str_contains($url, '/unlock')) {
        return ['status' => 200, 'body' => json_encode(['code' => 'SUCCESS']), 'content_type' => 'application/json'];
    }

    return ['status' => 404, 'body' => '', 'content_type' => '', 'error' => 'unexpected ' . $url];
});
$accessProbe = $access->probe();
if (!($accessProbe['ok'] ?? false) || ($accessProbe['counts']['doors'] ?? 0) !== 1 || ($accessProbe['counts']['hubs'] ?? 0) !== 1) {
    fwrite(STDERR, '12445 probe ' . json_encode($accessProbe) . "\n");
    exit(1);
}
$usedStandalone = false;
foreach ($accessCalls as $call) {
    if (str_contains((string) ($call[1] ?? ''), ':12445/')) {
        $usedStandalone = true;
        break;
    }
}
if (!$usedStandalone) {
    fwrite(STDERR, "Access did not fall back to :12445\n");
    exit(1);
}
$accessUnlock = $access->unlockDoor('door1');
if (!($accessUnlock['ok'] ?? false)) {
    fwrite(STDERR, '12445 unlock ' . json_encode($accessUnlock) . "\n");
    exit(1);
}

$hintRoot = sys_get_temp_dir() . '/yarbo-access-hint-' . bin2hex(random_bytes(3));
mkdir($hintRoot . '/data', 0775, true);
$hint = new Yarbo\YarboUnifi($hintRoot);
$hint->save([
    'unifi_host' => '192.168.1.1',
    'unifi_protect_api_key' => 'protect-secret',
]);
$hint->setTransport(function (string $method, string $url) {
    if (str_contains($url, '/proxy/protect/')) {
        return [
            'status' => 200,
            'body' => json_encode([['id' => 'cam1', 'name' => 'Driveway', 'isConnected' => true]]),
            'content_type' => 'application/json',
        ];
    }

    return ['status' => 404, 'body' => '', 'content_type' => '', 'error' => 'no access'];
});
$hintProbe = $hint->probe();
if (!str_contains((string) ($hintProbe['message'] ?? ''), 'Access API token')) {
    fwrite(STDERR, 'missing Access token hint ' . json_encode($hintProbe) . "\n");
    exit(1);
}

$deniedBody = json_encode([
    'code' => 'CODE_UNAUTHORIZED',
    'msg' => 'You do not have permission to perform this action.',
]);
$permRoot = sys_get_temp_dir() . '/yarbo-access-perm-' . bin2hex(random_bytes(3));
mkdir($permRoot . '/data', 0775, true);
$perm = new Yarbo\YarboUnifi($permRoot);
$perm->save([
    'unifi_host' => '192.168.1.1',
    'unifi_protect_api_key' => 'protect-secret',
    'unifi_access_token' => 'access-no-scope',
]);
$perm->setTransport(function (string $method, string $url, array $headers) use ($deniedBody): array {
    if (str_contains($url, '/proxy/protect/')) {
        return [
            'status' => 200,
            'body' => json_encode([['id' => 'cam1', 'name' => 'Driveway', 'isConnected' => true]]),
            'content_type' => 'application/json',
        ];
    }
    $key = (string) ($headers['X-API-KEY'] ?? '');
    if ($key !== '' && (str_contains($url, '/doors') || str_contains($url, '/devices'))) {
        $data = str_contains($url, '/devices')
            ? [[['id' => 'hub1', 'name' => 'UA-HUB-1', 'type' => 'UAH', 'location_id' => 'door1']]]
            : [['id' => 'door1', 'name' => 'Front', 'door_lock_relay_status' => 'lock']];

        return [
            'status' => 200,
            'body' => json_encode(['code' => 'SUCCESS', 'data' => $data]),
            'content_type' => 'application/json',
        ];
    }

    return ['status' => 200, 'body' => $deniedBody, 'content_type' => 'application/json'];
});
$permProbe = $perm->probe();
if (($permProbe['counts']['doors'] ?? 0) !== 1 || ($permProbe['counts']['hubs'] ?? 0) !== 1) {
    fwrite(STDERR, 'X-API-KEY Access fallback ' . json_encode($permProbe) . "\n");
    exit(1);
}

$deniedRoot = sys_get_temp_dir() . '/yarbo-access-denied-' . bin2hex(random_bytes(3));
mkdir($deniedRoot . '/data', 0775, true);
$denied = new Yarbo\YarboUnifi($deniedRoot);
$denied->save([
    'unifi_host' => '192.168.1.1',
    'unifi_protect_api_key' => 'protect-secret',
    'unifi_access_token' => 'access-no-scope',
]);
$denied->setTransport(function (string $method, string $url) use ($deniedBody): array {
    if (str_contains($url, '/proxy/protect/')) {
        return [
            'status' => 200,
            'body' => json_encode([['id' => 'cam1', 'name' => 'Driveway', 'isConnected' => true]]),
            'content_type' => 'application/json',
        ];
    }

    return ['status' => 200, 'body' => $deniedBody, 'content_type' => 'application/json'];
});
$deniedProbe = $denied->probe();
$deniedMsg = (string) ($deniedProbe['message'] ?? '');
if (substr_count(strtolower($deniedMsg), 'you do not have permission') > 1) {
    fwrite(STDERR, "permission error not unique $deniedMsg\n");
    exit(1);
}
if (!str_contains($deniedMsg, 'view:space') || !str_contains($deniedMsg, 'view:device')) {
    fwrite(STDERR, 'missing Access scope hint ' . json_encode($deniedProbe) . "\n");
    exit(1);
}

$nomanBody = json_encode([
    'code' => 404,
    'codeS' => 'CODE_NOT_FOUND',
    'msg' => 'The API was not found.',
    'error' => 'you entered no-man zone',
]);
$nomanRoot = sys_get_temp_dir() . '/yarbo-access-noman-' . bin2hex(random_bytes(3));
mkdir($nomanRoot . '/data', 0775, true);
$noman = new Yarbo\YarboUnifi($nomanRoot);
$noman->save([
    'unifi_host' => '192.168.1.1',
    'unifi_protect_api_key' => 'same-console-key',
    'unifi_access_token' => 'same-console-key',
]);
$nomanCalls = [];
$noman->setTransport(function (string $method, string $url, array $headers) use ($nomanBody, &$nomanCalls): array {
    $nomanCalls[] = [$url, $headers];
    if (str_contains($url, '/proxy/protect/')) {
        return [
            'status' => 200,
            'body' => json_encode([['id' => 'cam1', 'name' => 'Driveway', 'isConnected' => true]]),
            'content_type' => 'application/json',
        ];
    }

    return ['status' => 404, 'body' => $nomanBody, 'content_type' => 'application/json', 'error' => 'you entered no-man zone'];
});
$nomanProbe = $noman->probe();
$nomanMsg = (string) ($nomanProbe['message'] ?? '');
if (($nomanProbe['counts']['doors'] ?? 1) !== 0 || ($nomanProbe['counts']['hubs'] ?? 1) !== 0) {
    fwrite(STDERR, 'same-key no-man still listed doors ' . json_encode($nomanProbe) . "\n");
    exit(1);
}
if (!str_contains($nomanMsg, 'Control Plane') || !str_contains($nomanMsg, 'inside the Access app')) {
    fwrite(STDERR, 'missing same-key Access hint ' . json_encode($nomanProbe) . "\n");
    exit(1);
}
if (substr_count(strtolower($nomanMsg), 'no-man zone') > 1) {
    fwrite(STDERR, "no-man zone not unique $nomanMsg\n");
    exit(1);
}
$nomanFirstAccess = '';
foreach ($nomanCalls as $call) {
    if (str_contains((string) ($call[0] ?? ''), '/access/') || str_contains((string) ($call[0] ?? ''), ':12445/')) {
        $nomanFirstAccess = (string) $call[0];
        $nomanFirstHeaders = is_array($call[1] ?? null) ? $call[1] : [];
        if (!str_contains($nomanFirstAccess, '/proxy/access/integration/') || !isset($nomanFirstHeaders['X-API-KEY'])) {
            fwrite(STDERR, "same-key Access should try proxy X-API-KEY first, got $nomanFirstAccess " . json_encode($nomanFirstHeaders) . "\n");
            exit(1);
        }
        break;
    }
}

$sameKeyOkRoot = sys_get_temp_dir() . '/yarbo-access-samekey-ok-' . bin2hex(random_bytes(3));
mkdir($sameKeyOkRoot . '/data', 0775, true);
$sameKeyOk = new Yarbo\YarboUnifi($sameKeyOkRoot);
$sameKeyOk->save([
    'unifi_host' => '192.168.1.1',
    'unifi_protect_api_key' => 'same-console-key',
    'unifi_access_token' => 'same-console-key',
]);
$sameKeyOk->setTransport(function (string $method, string $url, array $headers) use ($nomanBody): array {
    if (str_contains($url, '/proxy/protect/')) {
        return [
            'status' => 200,
            'body' => json_encode([['id' => 'cam1', 'name' => 'Driveway', 'isConnected' => true]]),
            'content_type' => 'application/json',
        ];
    }
    if (str_contains($url, ':12445/')) {
        return ['status' => 404, 'body' => $nomanBody, 'content_type' => 'application/json', 'error' => 'you entered no-man zone'];
    }
    if (($headers['X-API-KEY'] ?? '') === 'same-console-key' && str_contains($url, '/proxy/access/')) {
        $data = str_contains($url, '/devices')
            ? [[['id' => 'hub1', 'name' => 'UA-HUB-1', 'type' => 'UAH', 'location_id' => 'door1']]]
            : [['id' => 'door1', 'name' => 'Front', 'door_lock_relay_status' => 'lock']];

        return [
            'status' => 200,
            'body' => json_encode(['code' => 'SUCCESS', 'data' => $data]),
            'content_type' => 'application/json',
        ];
    }

    return ['status' => 404, 'body' => $nomanBody, 'content_type' => 'application/json', 'error' => 'you entered no-man zone'];
});
$sameKeyOkProbe = $sameKeyOk->probe();
if (($sameKeyOkProbe['counts']['doors'] ?? 0) !== 1 || ($sameKeyOkProbe['counts']['hubs'] ?? 0) !== 1) {
    fwrite(STDERR, 'same-key proxy X-API-KEY should list doors ' . json_encode($sameKeyOkProbe) . "\n");
    exit(1);
}

$js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/app.js');
$css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/style.css');
if (!str_contains($js, 'data-home-dps') || !str_contains($js, 'data-unifi-dps') || !str_contains($js, 'unifiDpsMetaHtml')) {
    fwrite(STDERR, "door position meta missing from controller actions\n");
    exit(1);
}
if (!str_contains($js, '/^Open\\b/i') || !str_contains($js, 'data-home-status')) {
    fwrite(STDERR, "Home Protect sensor Open prefix missing\n");
    exit(1);
}
if (!str_contains($js, "startsWith('unifi:')") || !str_contains($js, '8000')) {
    fwrite(STDERR, "UniFi Home On/Off sticky missing\n");
    exit(1);
}
if (!str_contains($css, '.home-device-actions .home-device-meta')) {
    fwrite(STDERR, "actions-box meta CSS missing\n");
    exit(1);
}
if (!str_contains($js, 'data-unifi-live') || !str_contains($js, 'UNIFI_SNAP_INTERVAL_MS') || !str_contains($js, 'openUnifiLive') || !str_contains($js, 'startUnifiLiveFallback')) {
    fwrite(STDERR, "UniFi live still refresh missing from app.js\n");
    exit(1);
}
if (!str_contains($js, 'frozen Protect timestamp') || !str_contains($js, 'startUnifiLiveFallback()')) {
    fwrite(STDERR, "UniFi live modal must refresh snapshots (not a one-shot stream)\n");
    exit(1);
}
$unifiPhpLive = (string) file_get_contents(dirname(__DIR__) . '/src/YarboUnifi.php');
if (!str_contains($unifiPhpLive, 'emitting Protect snapshots until the browser closes')) {
    fwrite(STDERR, "streamMjpeg must keep emitting snapshots while connected\n");
    exit(1);
}
if (str_contains($unifiPhpLive, ') > 45.0)')) {
    fwrite(STDERR, "RTSP live stream must not hard-stop at 45s\n");
    exit(1);
}
if (!str_contains($css, '.unifi-live-panel') || !str_contains($css, 'unifi-live-open')) {
    fwrite(STDERR, "UniFi live CSS missing\n");
    exit(1);
}
if (!str_contains($css, '.home-device--camera .unifi-live-open') || !str_contains($css, 'aspect-ratio: 16 / 10')) {
    fwrite(STDERR, "Home camera still placeholder aspect-ratio missing\n");
    exit(1);
}
if (!str_contains($css, 'min-height: 9rem') || !str_contains($css, 'position: absolute')) {
    fwrite(STDERR, "Home camera still box must reserve height without the img\n");
    exit(1);
}
if (!str_contains($js, 'function refreshUnifiStillImg') || !str_contains($js, 'is-still-pending')) {
    fwrite(STDERR, "Home still refresh must dual-layer swap\n");
    exit(1);
}
if (!str_contains($js, 'function paintUnifiStillFrame') || !str_contains($js, 'unifiStillRemembered')) {
    fwrite(STDERR, "Camera stills must keep the last picture until the next loads\n");
    exit(1);
}
if (!str_contains($js, 'unifi-still-slot')) {
    fwrite(STDERR, "Home camera button keeps a still slot placeholder\n");
    exit(1);
}
$api = (string) file_get_contents(dirname(__DIR__) . '/public/api/unifi.php');
$html = (string) file_get_contents(dirname(__DIR__) . '/public/index.php');
$docs = (string) file_get_contents(dirname(__DIR__) . '/docs/unifi.md');
$change = (string) file_get_contents(dirname(__DIR__) . '/CHANGELOG.md');
if (!str_contains($js, 'function jpegDataUrlFromImage') || !str_contains($js, 'is-still-shown')) {
    fwrite(STDERR, "Camera stills must keep a decoded frame and hide the next image until it loads\n");
    exit(1);
}
if (!str_contains($css, 'img.is-still-pending') || !str_contains($css, 'opacity: 0')) {
    fwrite(STDERR, "Pending camera stills must stay invisible\n");
    exit(1);
}
if (!str_contains($change, '## [5.0.139]') || !str_contains($change, 'flicker black')) {
    fwrite(STDERR, "changelog 5.0.139 must mention camera flicker\n");
    exit(1);
}
if (!str_contains($api, "action === 'stream'") || !str_contains($api, 'fresh')) {
    fwrite(STDERR, "unifi.php stream/fresh missing\n");
    exit(1);
}
if (!str_contains($html, 'unifi-live-modal')) {
    fwrite(STDERR, "live camera modal missing\n");
    exit(1);
}
if (!str_contains($docs, 'rtsps-stream') || !str_contains($change, '## [4.0.110]')) {
    fwrite(STDERR, "UniFi live docs/changelog missing\n");
    exit(1);
}

$sessionRoot = sys_get_temp_dir() . '/yarbo-unifi-session-' . bin2hex(random_bytes(3));
mkdir($sessionRoot . '/data', 0775, true);
$sessionUnifi = new Yarbo\YarboUnifi($sessionRoot);
if (!$sessionUnifi->save([
    'unifi_host' => '192.168.1.1',
    'unifi_protect_api_key' => 'protect-secret',
    'unifi_protect_username' => 'admin',
    'unifi_protect_password' => 'secret',
])) {
    fwrite(STDERR, "session save failed\n");
    exit(1);
}
$sessionCalls = [];
$sessionLiveForce = true;
$sessionUnifi->setTransport(function (string $method, string $url, array $headers, ?string $body) use (&$sessionCalls, &$sessionLiveForce): array {
    $sessionCalls[] = [$method, $url, $headers, $body];
    if ($method === 'POST' && str_contains($url, '/api/auth/login')) {
        $decoded = json_decode((string) $body, true);
        if (($decoded['username'] ?? '') !== 'admin' || ($decoded['password'] ?? '') !== 'secret') {
            return ['status' => 401, 'body' => '{"error":"bad login"}', 'content_type' => 'application/json', 'error' => 'bad login'];
        }
        return [
            'status' => 200,
            'body' => json_encode(['csrfToken' => 'csrf-token']),
            'content_type' => 'application/json',
            'response_headers' => [
                'set-cookie' => ['TOKEN=session-cookie; Path=/; HttpOnly'],
                'x-csrf-token' => ['csrf-token'],
            ],
        ];
    }
    if ($method === 'PATCH' && str_contains($url, '/proxy/protect/integration/v1/lights')) {
        $decoded = json_decode((string) $body, true);
        return [
            'status' => 200,
            'body' => json_encode([
                'id' => 'light1',
                'isLightForceEnabled' => (bool) ($decoded['isLightForceEnabled'] ?? false),
                'isLightOn' => false,
            ]),
            'content_type' => 'application/json',
        ];
    }
    if ($method === 'PATCH' && str_contains($url, '/proxy/protect/api/lights')) {
        if (($headers['Cookie'] ?? '') !== 'TOKEN=session-cookie' || ($headers['X-CSRF-Token'] ?? '') !== 'csrf-token') {
            return [
                'status' => 200,
                'body' => '<html><title>UniFi OS</title></html>',
                'content_type' => 'text/html',
            ];
        }
        $decoded = json_decode((string) $body, true);
        $force = (bool) ($decoded['lightOnSettings']['isLedForceOn'] ?? false);
        return [
            'status' => 200,
            'body' => json_encode([
                'id' => 'light1',
                'lightOnSettings' => ['isLedForceOn' => $force],
            ]),
            'content_type' => 'application/json',
        ];
    }
    if ($method === 'GET' && str_contains($url, '/proxy/protect/api/lights')) {
        if (($headers['Cookie'] ?? '') !== 'TOKEN=session-cookie') {
            return [
                'status' => 200,
                'body' => '<html><title>UniFi OS</title></html>',
                'content_type' => 'text/html',
            ];
        }
        return [
            'status' => 200,
            'body' => json_encode([[
                'id' => 'light1',
                'name' => 'Flood',
                'isLightOn' => $sessionLiveForce,
                'lightOnSettings' => ['isLedForceOn' => $sessionLiveForce],
            ]]),
            'content_type' => 'application/json',
        ];
    }
    if ($method === 'GET' && str_contains($url, '/proxy/protect/integration/v1/lights')) {
        return [
            'status' => 200,
            'body' => json_encode([[
                'id' => 'light1',
                'name' => 'Flood',
                'isLightOn' => false,
                'isLightForceEnabled' => false,
            ]]),
            'content_type' => 'application/json',
        ];
    }
    if (str_contains($url, '/proxy/protect/')) {
        return ['status' => 200, 'body' => '[]', 'content_type' => 'application/json'];
    }

    return ['status' => 404, 'body' => '', 'content_type' => '', 'error' => 'unexpected ' . $url];
});
$sessionOn = $sessionUnifi->command(['id' => 'unifi:light:light1', 'command' => 'on']);
if (!($sessionOn['ok'] ?? false) || empty($sessionOn['on'])) {
    fwrite(STDERR, 'session floodlight ' . json_encode($sessionOn) . "\n");
    exit(1);
}
$usedSessionCookie = false;
$loggedIn = false;
foreach ($sessionCalls as $call) {
    if (($call[0] ?? '') === 'POST' && str_contains((string) ($call[1] ?? ''), '/api/auth/login')) {
        $loggedIn = true;
    }
    if (($call[0] ?? '') === 'PATCH' && str_contains((string) ($call[1] ?? ''), '/proxy/protect/api/lights')) {
        $hdrs = is_array($call[2] ?? null) ? $call[2] : [];
        $decoded = json_decode((string) ($call[3] ?? ''), true);
        if (($hdrs['Cookie'] ?? '') === 'TOKEN=session-cookie'
            && ($decoded['lightOnSettings']['isLedForceOn'] ?? null) === true) {
            $usedSessionCookie = true;
        }
    }
}
if (!$loggedIn || !$usedSessionCookie) {
    fwrite(STDERR, "floodlight did not login and PATCH private isLedForceOn with cookie\n");
    exit(1);
}
$sessionInv = json_decode((string) file_get_contents($sessionRoot . '/data/unifi-inventory.json'), true);
if (($sessionInv['light_commands']['light1']['on'] ?? false) !== true) {
    fwrite(STDERR, 'session floodlight did not store On for the web indicator ' . json_encode($sessionInv['light_commands'] ?? null) . "\n");
    exit(1);
}
$sessionInv['light_commands'] = [];
file_put_contents($sessionRoot . '/data/unifi-inventory.json', json_encode($sessionInv));
$sessionLiveForce = true;
$sessionUnifi->refreshAccessDoors();
$sessionFollow = json_decode((string) file_get_contents($sessionRoot . '/data/unifi-inventory.json'), true);
$sessionFollowLight = null;
foreach ($sessionFollow['lights'] ?? [] as $row) {
    if (is_array($row) && ($row['id'] ?? '') === 'unifi:light:light1') {
        $sessionFollowLight = $row;
        break;
    }
}
if (($sessionFollowLight['on'] ?? false) !== true) {
    fwrite(STDERR, 'private GET isLedForceOn from another app did not reach Home ' . json_encode($sessionFollowLight) . "\n");
    exit(1);
}
$sessionLiveForce = false;
$sessionUnifi->refreshAccessDoors();
$sessionFollowOff = json_decode((string) file_get_contents($sessionRoot . '/data/unifi-inventory.json'), true);
$sessionFollowOffLight = null;
foreach ($sessionFollowOff['lights'] ?? [] as $row) {
    if (is_array($row) && ($row['id'] ?? '') === 'unifi:light:light1') {
        $sessionFollowOffLight = $row;
        break;
    }
}
if (($sessionFollowOffLight['on'] ?? true) !== false) {
    fwrite(STDERR, 'private GET Off from another app did not reach Home ' . json_encode($sessionFollowOffLight) . "\n");
    exit(1);
}

$authFailRoot = sys_get_temp_dir() . '/yarbo-unifi-401-' . bin2hex(random_bytes(3));
mkdir($authFailRoot . '/data', 0775, true);
$authFail = new Yarbo\YarboUnifi($authFailRoot);
if (!$authFail->save([
    'unifi_host' => '192.168.1.1',
    'unifi_protect_api_key' => 'protect-secret',
    'unifi_protect_username' => 'admin',
    'unifi_protect_password' => 'secret',
    'show_on_home' => ['unifi:light:light1'],
])) {
    fwrite(STDERR, "401 save failed\n");
    exit(1);
}
$authFail->setTransport(function (string $method, string $url, array $headers, ?string $body): array {
    if ($method === 'POST' && str_contains($url, '/api/auth/login')) {
        return ['status' => 401, 'body' => '{"error":"UNAUTHORIZED"}', 'content_type' => 'application/json', 'error' => 'HTTP 401'];
    }
    if ($method === 'PATCH' && str_contains($url, '/proxy/protect/integration/v1/lights')) {
        $decoded = json_decode((string) $body, true);
        return [
            'status' => 200,
            'body' => json_encode([
                'id' => 'light1',
                'isLightForceEnabled' => (bool) ($decoded['isLightForceEnabled'] ?? false),
                'isLightOn' => false,
            ]),
            'content_type' => 'application/json',
        ];
    }
    if (str_contains($url, '/lights')) {
        return [
            'status' => 200,
            'body' => json_encode([['id' => 'light1', 'name' => 'Flood', 'isLightOn' => false, 'isLightForceEnabled' => false]]),
            'content_type' => 'application/json',
        ];
    }
    if (str_contains($url, '/proxy/protect/')) {
        return ['status' => 200, 'body' => '[]', 'content_type' => 'application/json'];
    }

    return ['status' => 401, 'body' => '', 'content_type' => '', 'error' => 'HTTP 401'];
});
$authFail->probe();
$authFailOn = $authFail->command(['id' => 'unifi:light:light1', 'command' => 'on']);
if (!($authFailOn['ok'] ?? false) || empty($authFailOn['on'])) {
    fwrite(STDERR, 'public force then login 401 should still report On ' . json_encode($authFailOn) . "\n");
    exit(1);
}
$authHome = [];
foreach ($authFail->homeRows() as $row) {
    if (is_array($row) && isset($row['id'])) {
        $authHome[$row['id']] = $row;
    }
}
if (($authHome['unifi:light:light1']['on'] ?? false) !== true || ($authHome['unifi:light:light1']['status'] ?? '') !== 'On') {
    fwrite(STDERR, 'Home indicator stayed Off after floodlight On ' . json_encode($authHome['unifi:light:light1'] ?? null) . "\n");
    exit(1);
}

$uslRoot = sys_get_temp_dir() . '/yarbo-unifi-usl-' . bin2hex(random_bytes(3));
mkdir($uslRoot . '/data', 0775, true);
$usl = new Yarbo\YarboUnifi($uslRoot);
if (!$usl->save([
    'unifi_host' => '192.168.1.1',
    'unifi_protect_api_key' => 'protect-secret',
])) {
    fwrite(STDERR, "usl save failed\n");
    exit(1);
}
$uslPosted = [];
$usl->setTransport(function (string $method, string $url, array $headers, ?string $body, float $timeout, bool $binary) use (&$uslPosted): array {
    if ($method === 'POST' && str_contains($url, '/relays/') && str_contains($url, '/activate')) {
        $uslPosted[] = $url;
        return ['status' => 200, 'body' => '{}', 'content_type' => 'application/json'];
    }
    if (str_contains($url, '/relays')) {
        return [
            'status' => 200,
            'body' => json_encode([
                'relays' => [[
                    'id' => 'usl1',
                    'modelKey' => 'relay',
                    'state' => 'CONNECTED',
                    'name' => ['name' => 'Garage door'],
                    'type' => 'USL-Relay',
                    'outputsExpand' => [
                        ['id' => 0, 'name' => 'O1', 'state' => 'off'],
                        ['id' => 1, 'name' => 'O2', 'state' => 'on'],
                    ],
                    'inputsExpand' => [
                        ['id' => 0, 'name' => 'I1', 'state' => 'open'],
                        ['id' => 1, 'name' => 'I2', 'state' => 'short'],
                    ],
                ]],
            ]),
            'content_type' => 'application/json',
        ];
    }
    if (str_contains($url, '/proxy/protect/')) {
        return ['status' => 200, 'body' => '[]', 'content_type' => 'application/json'];
    }
    return ['status' => 404, 'body' => '', 'content_type' => '', 'error' => 'unexpected ' . $url];
});
$uslProbe = $usl->probe();
$uslIds = array_column($uslProbe['devices'] ?? [], 'id');
if (($uslProbe['counts']['relays'] ?? 0) !== 2) {
    fwrite(STDERR, 'USL-Relay count ' . json_encode($uslProbe) . "\n");
    exit(1);
}
foreach (['unifi:relay:usl1:0', 'unifi:relay:usl1:1', 'unifi:sensor:rin-usl1-0', 'unifi:sensor:rin-usl1-1'] as $need) {
    if (!in_array($need, $uslIds, true)) {
        fwrite(STDERR, "USL-Relay missing $need " . json_encode($uslIds) . "\n");
        exit(1);
    }
}
$uslById = [];
foreach ($uslProbe['devices'] ?? [] as $row) {
    if (is_array($row) && isset($row['id'])) {
        $uslById[$row['id']] = $row;
    }
}
if (($uslById['unifi:relay:usl1:0']['name'] ?? '') !== 'Garage door Out 1' || ($uslById['unifi:relay:usl1:0']['product'] ?? '') !== 'USL-Relay') {
    fwrite(STDERR, 'USL-Relay row ' . json_encode($uslById['unifi:relay:usl1:0'] ?? null) . "\n");
    exit(1);
}
if (($uslById['unifi:relay:usl1:1']['name'] ?? '') !== 'Garage door Out 2' || ($uslById['unifi:relay:usl1:1']['on'] ?? false) !== true) {
    fwrite(STDERR, 'USL-Relay O2 ' . json_encode($uslById['unifi:relay:usl1:1'] ?? null) . "\n");
    exit(1);
}
if (($uslById['unifi:sensor:rin-usl1-0']['name'] ?? '') !== 'Garage door In 1' || ($uslById['unifi:sensor:rin-usl1-0']['open'] ?? null) !== true) {
    fwrite(STDERR, 'USL-Relay In 1 ' . json_encode($uslById['unifi:sensor:rin-usl1-0'] ?? null) . "\n");
    exit(1);
}
if (($uslById['unifi:sensor:rin-usl1-1']['name'] ?? '') !== 'Garage door In 2' || ($uslById['unifi:sensor:rin-usl1-1']['on'] ?? false) !== true) {
    fwrite(STDERR, 'USL-Relay In 2 ' . json_encode($uslById['unifi:sensor:rin-usl1-1'] ?? null) . "\n");
    exit(1);
}
if (!$usl->setShowOnHome('unifi:relay:usl1:0', true)) {
    fwrite(STDERR, "USL-Relay show on home failed\n");
    exit(1);
}
$uslHomeIds = array_column($usl->homeRows(), 'id');
foreach (['unifi:relay:usl1:0', 'unifi:relay:usl1:1', 'unifi:sensor:rin-usl1-0', 'unifi:sensor:rin-usl1-1'] as $need) {
    if (!in_array($need, $uslHomeIds, true)) {
        fwrite(STDERR, "USL-Relay home missing $need " . json_encode($uslHomeIds) . "\n");
        exit(1);
    }
}
$usl->save(['show_on_home' => []]);
$alwaysRelayIds = array_column($usl->homeRows(), 'id');
foreach (['unifi:relay:usl1:0', 'unifi:relay:usl1:1'] as $need) {
    if (!in_array($need, $alwaysRelayIds, true)) {
        fwrite(STDERR, "relay missing from Home without Show on Home tick $need " . json_encode($alwaysRelayIds) . "\n");
        exit(1);
    }
}
if (in_array('unifi:sensor:rin-usl1-0', $alwaysRelayIds, true)) {
    fwrite(STDERR, 'relay input should still need a Show on Home tick ' . json_encode($alwaysRelayIds) . "\n");
    exit(1);
}
$usl->setShowOnHome('unifi:relay:usl1:0', true);
$uslHub = new Yarbo\YarboHub($uslRoot);
if (!$uslHub->save(['modules' => ['yarbo' => false, 'home' => true, 'unifi' => true, 'powerwall' => false, 'lymow' => false]])) {
    fwrite(STDERR, "USL hub save failed\n");
    exit(1);
}
$uslHome = new Yarbo\YarboHome($uslRoot);
$hideOut2 = $uslHome->hideDevice('unifi:relay:usl1:1', true);
if (!($hideOut2['ok'] ?? false) || empty($hideOut2['hidden'])) {
    fwrite(STDERR, 'hide USL Out 2 ' . json_encode($hideOut2) . "\n");
    exit(1);
}
$afterOut2Hide = $uslHome->dashboard();
$afterOut2Ids = array_column($afterOut2Hide['devices'] ?? [], 'id');
$afterOut2Hidden = array_column($afterOut2Hide['hidden_devices'] ?? [], 'id');
$afterOut2Auto = array_column($afterOut2Hide['automation_devices'] ?? [], 'id');
if (in_array('unifi:relay:usl1:1', $afterOut2Ids, true)) {
    fwrite(STDERR, 'USL Out 2 stayed on Home after hide ' . json_encode($afterOut2Ids) . "\n");
    exit(1);
}
if (!in_array('unifi:relay:usl1:1', $afterOut2Hidden, true)) {
    fwrite(STDERR, 'USL Out 2 missing from Hidden after hide ' . json_encode($afterOut2Hidden) . "\n");
    exit(1);
}
if (!in_array('unifi:relay:usl1:1', $afterOut2Auto, true)) {
    fwrite(STDERR, 'hidden USL Out 2 dropped from Automations ' . json_encode($afterOut2Auto) . "\n");
    exit(1);
}
foreach (['unifi:relay:usl1:0', 'unifi:sensor:rin-usl1-0', 'unifi:sensor:rin-usl1-1'] as $keep) {
    if (!in_array($keep, $afterOut2Ids, true)) {
        fwrite(STDERR, "hiding Out 2 must leave $keep on Home " . json_encode($afterOut2Ids) . "\n");
        exit(1);
    }
}
$unhideOut2 = $uslHome->hideDevice('unifi:relay:usl1:1', false);
if (!($unhideOut2['ok'] ?? false)) {
    fwrite(STDERR, 'unhide USL Out 2 ' . json_encode($unhideOut2) . "\n");
    exit(1);
}
$afterOut2Show = array_column($uslHome->dashboard()['devices'] ?? [], 'id');
if (!in_array('unifi:relay:usl1:1', $afterOut2Show, true)) {
    fwrite(STDERR, 'USL Out 2 missing from Home after unhide ' . json_encode($afterOut2Show) . "\n");
    exit(1);
}
$hideOut1 = $uslHome->hideDevice('unifi:relay:usl1:0', true);
if (!($hideOut1['ok'] ?? false)) {
    fwrite(STDERR, 'hide USL Out 1 ' . json_encode($hideOut1) . "\n");
    exit(1);
}
$afterOut1Hide = $uslHome->dashboard();
$afterOut1Ids = array_column($afterOut1Hide['devices'] ?? [], 'id');
$afterOut1Hidden = array_column($afterOut1Hide['hidden_devices'] ?? [], 'id');
if (in_array('unifi:relay:usl1:0', $afterOut1Ids, true) || !in_array('unifi:relay:usl1:0', $afterOut1Hidden, true)) {
    fwrite(STDERR, 'USL Out 1 hide ' . json_encode($afterOut1Ids) . json_encode($afterOut1Hidden) . "\n");
    exit(1);
}
foreach (['unifi:relay:usl1:1', 'unifi:sensor:rin-usl1-0', 'unifi:sensor:rin-usl1-1'] as $keep) {
    if (!in_array($keep, $afterOut1Ids, true)) {
        fwrite(STDERR, "hiding the ticked Out 1 must leave $keep on Home " . json_encode($afterOut1Ids) . "\n");
        exit(1);
    }
}
$uslHome->hideDevice('unifi:relay:usl1:0', false);
$uslOn = $usl->command(['id' => 'unifi:relay:usl1:0', 'command' => 'on']);
if (!($uslOn['ok'] ?? false) || empty($uslOn['on'])) {
    fwrite(STDERR, 'USL-Relay on ' . json_encode($uslOn) . "\n");
    exit(1);
}
$uslActivate = $uslPosted[0] ?? '';
if (!str_contains($uslActivate, '/relays/usl1/outputs/0/activate')) {
    fwrite(STDERR, "USL-Relay activate path $uslActivate\n");
    exit(1);
}

$sensorRelayRoot = sys_get_temp_dir() . '/yarbo-unifi-usl-sensor-' . bin2hex(random_bytes(3));
mkdir($sensorRelayRoot . '/data', 0775, true);
$sensorRelay = new Yarbo\YarboUnifi($sensorRelayRoot);
if (!$sensorRelay->save([
    'unifi_host' => '192.168.1.1',
    'unifi_protect_api_key' => 'protect-secret',
])) {
    fwrite(STDERR, "sensor relay save failed\n");
    exit(1);
}
$sensorRelay->setTransport(function (string $method, string $url, array $headers, ?string $body, float $timeout, bool $binary): array {
    if (str_contains($url, '/relays')) {
        return ['status' => 404, 'body' => '', 'content_type' => '', 'error' => 'Protect HTTP 404'];
    }
    if (str_contains($url, '/sensors')) {
        return [
            'status' => 200,
            'body' => json_encode([[
                'id' => 'usl2',
                'name' => 'Gate',
                'type' => 'USL-Relay',
                'modelKey' => 'relay',
                'state' => 'CONNECTED',
                'outputs' => [
                    ['id' => 0, 'state' => 'off'],
                ],
            ]]),
            'content_type' => 'application/json',
        ];
    }
    if (str_contains($url, '/proxy/protect/')) {
        return ['status' => 200, 'body' => '[]', 'content_type' => 'application/json'];
    }
    return ['status' => 404, 'body' => '', 'content_type' => '', 'error' => 'unexpected ' . $url];
});
$sensorProbe = $sensorRelay->probe();
$sensorIds = array_column($sensorProbe['devices'] ?? [], 'id');
if (($sensorProbe['counts']['relays'] ?? 0) !== 2 || !in_array('unifi:relay:usl2:0', $sensorIds, true) || !in_array('unifi:relay:usl2:1', $sensorIds, true)) {
    fwrite(STDERR, 'USL-Relay from sensors ' . json_encode($sensorProbe) . "\n");
    exit(1);
}
if (!in_array('unifi:sensor:rin-usl2-0', $sensorIds, true) || !in_array('unifi:sensor:rin-usl2-1', $sensorIds, true)) {
    fwrite(STDERR, 'USL-Relay inputs from sensors ' . json_encode($sensorIds) . "\n");
    exit(1);
}
if (in_array('unifi:sensor:usl2', $sensorIds, true)) {
    fwrite(STDERR, "USL-Relay should not stay a sensor\n");
    exit(1);
}

if (!str_contains($change, '## [4.0.121]')) {
    fwrite(STDERR, "changelog 4.0.121\n");
    exit(1);
}
if (!str_contains($change, '## [4.0.122]')) {
    fwrite(STDERR, "changelog 4.0.122\n");
    exit(1);
}
if (!str_contains($change, '## [4.0.123]')) {
    fwrite(STDERR, "changelog 4.0.123\n");
    exit(1);
}
if (!str_contains($change, '## [4.0.124]')) {
    fwrite(STDERR, "changelog 4.0.124\n");
    exit(1);
}
if (!str_contains($change, '## [4.0.125]')) {
    fwrite(STDERR, "changelog 4.0.125\n");
    exit(1);
}
if (!str_contains($change, '## [4.0.126]')) {
    fwrite(STDERR, "changelog 4.0.126\n");
    exit(1);
}
if (!str_contains($change, '## [4.0.127]')) {
    fwrite(STDERR, "changelog 4.0.127\n");
    exit(1);
}

$cctvRoot = sys_get_temp_dir() . '/yarbo-cctv-' . bin2hex(random_bytes(3));
mkdir($cctvRoot . '/data', 0775, true);
$cctv = new Yarbo\YarboUnifi($cctvRoot);
$savedOrder = $cctv->setCctvOrder(['unifi:camera:b', 'unifi:camera:a', 'not-a-camera', 'unifi:camera:b']);
if (($savedOrder['ok'] ?? false) !== true || ($savedOrder['cctv_order'] ?? null) !== ['unifi:camera:b', 'unifi:camera:a']) {
    fwrite(STDERR, 'cctv order ' . json_encode($savedOrder) . "\n");
    exit(1);
}
if ($cctv->load()['cctv_order'] !== ['unifi:camera:b', 'unifi:camera:a']) {
    fwrite(STDERR, "cctv order did not load\n");
    exit(1);
}
if (!$cctv->save(['host' => '10.1.1.1']) || $cctv->load()['cctv_order'] !== ['unifi:camera:b', 'unifi:camera:a']) {
    fwrite(STDERR, "saving UniFi settings wiped the CCTV order\n");
    exit(1);
}
if (($cctv->publicView()['cctv_order'] ?? null) !== ['unifi:camera:b', 'unifi:camera:a']) {
    fwrite(STDERR, "cctv order missing from public view\n");
    exit(1);
}
$cctvJs = file_get_contents(dirname(__DIR__) . '/public/assets/app.js');
$cctvHtml = file_get_contents(dirname(__DIR__) . '/public/index.php');
$cctvCss = file_get_contents(dirname(__DIR__) . '/public/assets/style.css');
foreach ([
    'id="cctv-page"' => $cctvHtml,
    '>CCTV<' => $cctvHtml,
    'function setCctvBig' => $cctvJs,
    'CCTV_SNAP_PARALLEL = 1' => $cctvJs,
    'CCTV_SNAP_EVERY_MS' => $cctvJs,
    'action=stop_pictures' => $cctvJs,
    'action=snapshot' => $cctvJs,
    "action: 'cctv_order'" => $cctvJs,
    'Drag a picture to move it' => $cctvJs,
    'moduleListWithCctv' => $cctvJs,
    '.cctv-tile.is-big' => $cctvCss,
    'body.cctv-open .container' => $cctvCss,
    '## [5.0.68]' => $change,
    '## [5.0.69]' => $change,
    '## [5.0.71]' => $change,
] as $needle => $hay) {
    if (!is_string($hay) || !str_contains($hay, $needle)) {
        fwrite(STDERR, "missing $needle\n");
        exit(1);
    }
}

$slotA = new Yarbo\YarboUnifi($cctvRoot);
$slotB = new Yarbo\YarboUnifi($cctvRoot);
$claim = new ReflectionMethod(Yarbo\YarboUnifi::class, 'claimStreamSlot');
$claim->setAccessible(true);
$release = new ReflectionMethod(Yarbo\YarboUnifi::class, 'releaseStreamSlot');
$release->setAccessible(true);
if ($claim->invoke($slotA) !== true || $claim->invoke($slotB) !== false) {
    fwrite(STDERR, "a second live camera must not take a panel worker\n");
    exit(1);
}
$slotA->stopLivePictures();
$gen = (int) trim((string) file_get_contents($cctvRoot . '/data/unifi-stream.gen'));
if ($gen < 1) {
    fwrite(STDERR, "stopping live pictures did not mark the stream finished\n");
    exit(1);
}
$release->invoke($slotA);
$release->invoke($slotB);
$begin = new ReflectionMethod(Yarbo\YarboUnifi::class, 'tryBeginSnapshotFetch');
$begin->setAccessible(true);
$endFetch = new ReflectionMethod(Yarbo\YarboUnifi::class, 'endSnapshotFetch');
$endFetch->setAccessible(true);
if ($begin->invoke($slotA) !== true) {
    fwrite(STDERR, "camera fetch did not start\n");
    exit(1);
}
if ($begin->invoke($slotB) !== false) {
    fwrite(STDERR, "the same panel worker must not take two snapshot slots\n");
    exit(1);
}
$endFetch->invoke($slotA);
if ($begin->invoke($slotB) !== true) {
    fwrite(STDERR, "camera fetch slot stayed taken\n");
    exit(1);
}
$endFetch->invoke($slotB);
if (Yarbo\YarboUnifi::SNAPSHOT_FETCH_SLOTS !== 2) {
    fwrite(STDERR, "snapshot fetch slots " . Yarbo\YarboUnifi::SNAPSHOT_FETCH_SLOTS . "\n");
    exit(1);
}
if (!str_contains($cctvJs, 'unifiStillCursor') || !str_contains($cctvJs, 'One camera per tick')) {
    fwrite(STDERR, "Home stills must refresh one camera at a time\n");
    exit(1);
}
if (!str_contains($cctvJs, 'Seed from the Home tile')) {
    fwrite(STDERR, "live modal must seed from the last still\n");
    exit(1);
}
$unifiSrc = file_get_contents(dirname(__DIR__) . '/src/YarboUnifi.php');
if (!str_contains($unifiSrc, 'SNAPSHOT_FETCH_SLOTS = 2')) {
    fwrite(STDERR, "Protect allows two workers to fetch snapshots together\n");
    exit(1);
}
if (!str_contains($unifiSrc, 'function killPidTree') || !str_contains($unifiSrc, 'function reapStrayCameraFfmpeg')) {
    fwrite(STDERR, "camera ffmpeg is not stopped with its children\n");
    exit(1);
}
if (str_contains($unifiSrc, 'function streamSnapshotLoop')) {
    fwrite(STDERR, "live picture still loops forever\n");
    exit(1);
}
$unifiApi = file_get_contents(dirname(__DIR__) . '/public/api/unifi.php');
if (!str_contains($unifiApi, 'stop_pictures')) {
    fwrite(STDERR, "panel cannot stop camera pictures\n");
    exit(1);
}
$updatePhp = file_get_contents(dirname(__DIR__) . '/public/api/update.php');
if (!str_contains($updatePhp, 'stopLivePictures')) {
    fwrite(STDERR, "update does not stop live pictures\n");
    exit(1);
}
if (!str_contains($cctvJs, 'function releaseLivePictures')) {
    fwrite(STDERR, "page does not release live pictures\n");
    exit(1);
}

echo "ok: unifi\n";

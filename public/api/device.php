<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Yarbo\YarboCommands;
use Yarbo\YarboHomeAutomations;
use Yarbo\YarboMqttAgentClient;
use Yarbo\YarboPaperDevice;

$devices = new YarboPaperDevice(dirname(__DIR__, 2));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string) ($_GET['action'] ?? '');
set_time_limit(180);

function device_token_from_request(): string
{
    $header = $_SERVER['HTTP_X_PAPERMONO_TOKEN'] ?? '';
    if (is_string($header) && $header !== '') {
        return trim($header);
    }
    $auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (stripos($auth, 'Bearer ') === 0) {
        return trim(substr($auth, 7));
    }

    return trim((string) ($_GET['token'] ?? ''));
}

function device_json_ack_continue(array $data, int $status = 200): void
{
    ignore_user_abort(true);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Connection: close');
    try {
        $json = json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
        );
    } catch (\JsonException $e) {
        $json = '{"ok":true}';
    }
    header('Content-Length: ' . (string) strlen($json));
    echo $json;
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
}

function device_json_input(): array
{
    $input = $_POST;
    if ($input !== []) {
        return $input;
    }
    $body = file_get_contents('php://input');
    if ($body === false || $body === '') {
        return [];
    }
    $decoded = json_decode($body, true);

    return is_array($decoded) ? $decoded : [];
}

if ($method === 'GET' && ($action === 'dashboard' || $action === '')) {
    json_response(['ok' => true] + $devices->dashboard());
}

if ($method === 'GET' && $action === 'mail') {
    json_response($devices->mailView());
}

if ($method === 'GET' && $action === 'ports') {
    json_response($devices->listSerialPorts());
}

function device_request_power(): array
{
    $src = $_GET;
    foreach (device_json_input() as $key => $value) {
        $src[$key] = $value;
    }
    $battery = YarboPaperDevice::parseBatteryLevel($src['batt'] ?? $src['battery'] ?? $src['battery_level'] ?? null);
    $charging = YarboPaperDevice::parseChargingFlag($src['chg'] ?? $src['charging'] ?? $src['is_charging'] ?? null);

    return [$battery, $charging];
}

function device_touch_seen(YarboPaperDevice $devices, array $device, bool $withPower = false): void
{
    $id = (string) ($device['id'] ?? '');
    if ($id === '') {
        return;
    }
    $fw = isset($_GET['fw']) ? (string) $_GET['fw'] : null;
    $remote = \Yarbo\YarboPaperRemote::requestIsRemote($_GET);
    $homeWifi = \Yarbo\YarboPaperRemote::requestHomeWifi($_GET);
    if ($withPower) {
        [$battery, $charging] = device_request_power();
        $devices->touch($id, $fw, $battery, $charging, $remote, $homeWifi);

        return;
    }
    $devices->touch($id, $fw, null, null, $remote, $homeWifi);
}

if ($method === 'GET' && $action === 'compact') {
    $token = device_token_from_request();
    $device = $devices->findByToken($token);
    if ($device === null) {
        json_response(['ok' => false, 'error' => 'Invalid PaperMono token'], 401);
    }
    device_touch_seen($devices, $device, true);
    $device = $devices->findByToken($token) ?? $device;
    json_response($devices->compactStatus($devices->deviceKind($device), $device));
}

if ($method === 'POST' && $action === 'announce') {
    $device = $devices->findByToken(device_token_from_request());
    if ($device === null || $devices->deviceKind($device) !== YarboPaperDevice::KIND_ROUND) {
        json_response(['ok' => false, 'error' => 'Invalid Round token'], 401);
    }
    device_touch_seen($devices, $device, true);
    set_time_limit(60);
    $wav = file_get_contents('php://input', false, null, 0, 3_000_001);
    if ($wav === false || $wav === '') {
        json_response(['ok' => false, 'error' => 'Recording upload missing'], 400);
    }
    if (strlen($wav) > 3_000_000) {
        json_response(['ok' => false, 'error' => 'Recording must be under 3 MB'], 400);
    }
    $root = dirname(__DIR__, 2);
    $radio = new \Yarbo\YarboUnifiRadio($root, new \Yarbo\YarboUnifi($root));
    $speaker = trim((string) ($_GET['speaker'] ?? ''));
    $prefs = $devices->roundPrefsFor($device);
    if ($speaker === '' && !empty($prefs['feat_announce_speaker'])) {
        $speaker = trim((string) ($prefs['announce_speaker'] ?? ''));
    }
    if ($speaker !== '' && empty($prefs['feat_announce_speaker'])) {
        $speaker = '';
    }
    $result = $radio->playRoundAnnounce($wav, (string) ($device['name'] ?? 'Round'), $speaker);
    json_response($result, ($result['ok'] ?? false) ? 200 : 400);
}

if ($method === 'GET' && $action === 'round_still') {
    $device = $devices->findByToken(device_token_from_request());
    if ($device === null || $devices->deviceKind($device) !== YarboPaperDevice::KIND_ROUND) {
        json_response(['ok' => false, 'error' => 'Invalid Round token'], 401);
    }
    $prefs = $devices->roundPrefsFor($device);
    if (empty($prefs['feat_camera'])) {
        json_response(['ok' => false, 'error' => 'Camera stills are turned off'], 400);
    }
    device_touch_seen($devices, $device, false);
    $camera = trim((string) ($_GET['camera'] ?? ''));
    if ($camera === '') {
        $camera = trim((string) ($prefs['camera_id'] ?? ''));
    }
    $pixels = (new \Yarbo\YarboRoundCompanion(dirname(__DIR__, 2)))->stillPixels($camera);
    if ($pixels === null) {
        json_response(['ok' => false, 'error' => 'No picture from that camera'], 404);
    }
    header('Content-Type: application/octet-stream');
    header('Cache-Control: no-store');
    header('Content-Length: ' . (string) strlen($pixels));
    echo $pixels;
    exit;
}

if ($method === 'GET' && $action === 'audio') {
    $device = $devices->findByToken(device_token_from_request());
    if ($device === null || $devices->deviceKind($device) !== YarboPaperDevice::KIND_ROUND) {
        json_response(['ok' => false, 'error' => 'Invalid Round token'], 401);
    }
    set_time_limit(20);
    $root = dirname(__DIR__, 2);
    $radio = new \Yarbo\YarboUnifiRadio($root, new \Yarbo\YarboUnifi($root));
    $frame = $radio->roundAudioFrame(
        (string) ($device['id'] ?? ''),
        (int) ($_GET['session'] ?? 0),
        (int) ($_GET['pos'] ?? 0),
        !empty($_GET['done']),
        !empty($_GET['peek']),
    );
    header('Content-Type: application/octet-stream');
    header('Cache-Control: no-store');
    header('Content-Length: ' . (string) strlen($frame));
    echo $frame;
    exit;
}

if ($method === 'GET' && $action === 'plans') {
    $device = $devices->findByToken(device_token_from_request());
    if ($device === null) {
        json_response(['ok' => false, 'error' => 'Invalid PaperMono token'], 401);
    }
    device_touch_seen($devices, $device, true);
    $device = $devices->findByToken(device_token_from_request()) ?? $device;
    $refresh = isset($_GET['refresh']) && $_GET['refresh'] !== '0';
    json_response($devices->compactPlans($refresh, $devices->deviceKind($device)));
}

if ($method === 'GET' && $action === 'paper_remote') {
    json_response(['ok' => true] + (new \Yarbo\YarboPaperRemote(dirname(__DIR__, 2)))->publicView());
}

if ($method === 'GET' && $action === 'logo') {
    $logoToken = device_token_from_request();
    $logoKind = isset($_GET['kind']) ? $devices->normalizeKind((string) $_GET['kind']) : null;
    if ($logoToken !== '') {
        $logoDevice = $devices->findByToken($logoToken);
        if ($logoDevice === null) {
            json_response(['ok' => false, 'error' => 'Invalid PaperMono token'], 401);
        }
        device_touch_seen($devices, $logoDevice);
        $logoKind = $devices->deviceKind($logoDevice);
    }
    if ($logoKind === YarboPaperDevice::KIND_ROUND && ($_GET['format'] ?? '') === 'rgb565') {
        $pixels = $devices->roundLogoPixels();
        if ($pixels === null) {
            json_response(['ok' => false, 'error' => 'No logo available'], 404);
        }
        header('Content-Type: application/octet-stream');
        header('Cache-Control: no-store');
        header('Content-Length: ' . (string) strlen($pixels));
        echo $pixels;
        exit;
    }
    $devices->prepareLogoForDevice();
    $path = $devices->logoPathForKind($logoKind);
    if (!is_file($path)) {
        json_response(['ok' => false, 'error' => 'No logo uploaded'], 404);
    }
    header('Content-Type: image/png');
    header('Cache-Control: public, max-age=3600');
    header('Content-Length: ' . (string) filesize($path));
    readfile($path);
    exit;
}

if ($method === 'GET' && $action === 'firmware') {
    set_time_limit(400);
    $device = $devices->findByToken(device_token_from_request());
    if ($device === null) {
        json_response(['ok' => false, 'error' => 'Invalid PaperMono token'], 401);
    }
    $kind = $devices->deviceKind($device);
    $path = $devices->firmwarePath($kind);
    if (!$devices->firmwareAvailable($kind)) {
        json_response([
            'ok' => false,
            'error' => 'Build firmware on the Companions page first, then press Update. The tablet cannot wait for a compile.',
        ], 503);
    }
    ignore_user_abort(true);
    @ini_set('zlib.output_compression', '0');
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $devices->markOtaServed((string) ($device['id'] ?? ''));
    $version = $devices->firmwareVersionForKind($kind);
    $filename = $devices->firmwareFilename($kind);
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-PaperMono-Version: ' . $version);
    header('Content-Length: ' . (string) filesize($path));
    header('Connection: close');
    header('Cache-Control: no-store');
    readfile($path);
    exit;
}

if ($method !== 'POST') {
    json_response(['ok' => false, 'error' => 'Unknown action'], 400);
}

$input = device_json_input();
$action = (string) ($input['action'] ?? $action);

if ($action === 'register') {
    json_response(['ok' => true, 'device' => $devices->register($input)]);
}

if ($action === 'revoke') {
    $id = trim((string) ($input['id'] ?? ''));
    if ($id === '' || !$devices->revoke($id)) {
        json_response(['ok' => false, 'error' => 'Device not found'], 404);
    }
    json_response(['ok' => true]);
}

if ($action === 'rename') {
    $id = trim((string) ($input['id'] ?? ''));
    $name = trim((string) ($input['name'] ?? ''));
    $device = $id !== '' ? $devices->rename($id, $name) : null;
    if ($device === null) {
        json_response(['ok' => false, 'error' => 'Could not rename that tablet'], 400);
    }
    json_response(['ok' => true, 'device' => $device]);
}

if ($action === 'ota') {
    $id = trim((string) ($input['id'] ?? ''));
    if ($id === '' || $id === '*') {
        json_response($devices->requestOtaAll());
    }
    json_response($devices->requestOta($id));
}

if ($action === 'round_find') {
    json_response($devices->requestRoundFind(trim((string) ($input['id'] ?? '')), !empty($input['confirm_night'])));
}

if ($action === 'ota_cancel') {
    $id = trim((string) ($input['id'] ?? ''));
    json_response($devices->cancelOta($id));
}

if ($action === 'prefs') {
    json_response($devices->savePrefs($input));
}

if ($action === 'round_prefs') {
    $roundInput = is_array($input['round_prefs'] ?? null) ? $input['round_prefs'] : $input;
    unset($roundInput['action'], $roundInput['id']);
    $saved = $devices->saveRoundPrefs((string) ($input['id'] ?? ''), $roundInput);
    json_response($saved, ($saved['ok'] ?? false) ? 200 : 400);
}

if ($action === 'paper_remote') {
    json_response((new \Yarbo\YarboPaperRemote(dirname(__DIR__, 2)))->save($input));
}

if ($action === 'paper_remote_step') {
    set_time_limit(180);
    $step = trim((string) ($input['step'] ?? ''));
    json_response((new \Yarbo\YarboPaperRemote(dirname(__DIR__, 2)))->runStep($step));
}

if ($action === 'paper_message') {
    $token = trim((string) ($input['token'] ?? device_token_from_request()));
    $device = $token !== '' ? $devices->findByToken($token) : $devices->webClient();
    if ($token !== '' && $device === null) {
        json_response(['ok' => false, 'error' => 'Invalid PaperMono token'], 401);
    }
    if ($device === null || ($token === '' && $devices->deviceKind($device) !== YarboPaperDevice::KIND_WEB)) {
        json_response(['ok' => false, 'error' => 'Invalid PaperMono token'], 401);
    }
    if ($token !== '') {
        $devices->touch(
            (string) $device['id'],
            null,
            null,
            null,
            \Yarbo\YarboPaperRemote::requestIsRemote($_GET),
            \Yarbo\YarboPaperRemote::requestHomeWifi($_GET)
        );
    }
    json_response($devices->postPaperMessage(
        $device,
        (string) ($input['to'] ?? '*'),
        (string) ($input['text'] ?? '')
    ));
}

if ($action === 'paper_read') {
    $token = trim((string) ($input['token'] ?? device_token_from_request()));
    $device = $token !== '' ? $devices->findByToken($token) : $devices->webClient();
    if ($token !== '' && $device === null) {
        json_response(['ok' => false, 'error' => 'Invalid PaperMono token'], 401);
    }
    if ($device === null || ($token === '' && $devices->deviceKind($device) !== YarboPaperDevice::KIND_WEB)) {
        json_response(['ok' => false, 'error' => 'Invalid PaperMono token'], 401);
    }
    if ($token !== '') {
        $devices->touch(
            (string) $device['id'],
            null,
            null,
            null,
            \Yarbo\YarboPaperRemote::requestIsRemote($_GET),
            \Yarbo\YarboPaperRemote::requestHomeWifi($_GET)
        );
    }
    json_response($devices->markPaperRead($device, (string) ($input['id'] ?? '')));
}

if ($action === 'flash') {
    set_time_limit(1200);
    json_response($devices->flash($input));
}

if ($action === 'setup_kit') {
    set_time_limit(1200);
    $result = $devices->setupKit($input);
    if (!($result['ok'] ?? false)) {
        json_response($result);
    }
    $path = (string) ($result['zip_path'] ?? '');
    $filename = (string) ($result['filename'] ?? 'paper-setup.zip');
    $filename = basename($filename);
    $filename = str_replace(['"', "\r", "\n"], '', $filename);
    if ($filename === '' || $path === '' || !is_file($path)) {
        json_response(['ok' => false, 'error' => 'Setup kit zip was not created.']);
    }
    $size = filesize($path);
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('X-PaperMono-Kit: 1');
    header('Cache-Control: no-store');
    if (is_int($size) && $size > 0) {
        header('Content-Length: ' . (string) $size);
    }
    readfile($path);
    @unlink($path);
    exit;
}

if ($action === 'build_firmware') {
    if (!empty($input['all'])) {
        json_response($devices->queueFirmwareBuildAll());
    }
    if (!empty($input['background'])) {
        json_response($devices->queueFirmwareBuild($input['kind'] ?? null));
    }
    set_time_limit(1200);
    json_response($devices->buildFirmware($input['kind'] ?? null, true));
}

if ($action === 'ensure_firmware_build') {
    json_response($devices->queueAutoBuild());
}

if ($action === 'configure_usb') {
    json_response($devices->configureUsb($input));
}

if ($action === 'install_usb_tools') {
    json_response($devices->installUsbTools());
}

if ($action === 'logo_upload') {
    json_response($devices->saveUploadedLogo($_FILES['logo'] ?? []));
}

if ($action === 'logo_clear') {
    json_response($devices->clearLogo());
}

if ($action === 'command') {
    $device = $devices->findByToken((string) ($input['token'] ?? device_token_from_request()));
    if ($device === null) {
        json_response(['ok' => false, 'error' => 'Invalid PaperMono token'], 401);
    }
    $devices->touch(
        (string) $device['id'],
        null,
        null,
        null,
        \Yarbo\YarboPaperRemote::requestIsRemote($_GET),
        \Yarbo\YarboPaperRemote::requestHomeWifi($_GET)
    );
        $cmd = (string) ($input['command'] ?? '');
    if ($cmd === 'radio_stop') {
        if ($devices->deviceKind($device) !== YarboPaperDevice::KIND_ROUND) {
            json_response(['ok' => false, 'error' => 'Radio is only available on Round devices'], 400);
        }
        device_json_ack_continue(['ok' => true, 'command' => $cmd]);
        $root = dirname(__DIR__, 2);
        (new \Yarbo\YarboUnifiRadio($root, new \Yarbo\YarboUnifi($root)))->stopRoundDevice((string) ($device['id'] ?? ''));
        exit;
    }
    if ($cmd === 'home_toggle' || $cmd === 'home_scene') {
        $homeId = (string) ($input['home_id'] ?? $input['id'] ?? '');
        if ($homeId === '') {
            json_response(['ok' => false, 'error' => 'Home id required'], 400);
        }
        device_json_ack_continue(['ok' => true, 'command' => $cmd]);
        (new \Yarbo\YarboHome(dirname(__DIR__, 2)))->paperCommand($homeId);
        exit;
    }
    if ($devices->deviceKind($device) === YarboPaperDevice::KIND_ROUND) {
        $extra = (new \Yarbo\YarboRoundCompanion(dirname(__DIR__, 2)))->command($device, $input);
        if (is_array($extra)) {
            json_response($extra, ($extra['ok'] ?? false) ? 200 : 400);
        }
    }
    if ($cmd === 'home_tv') {
        $homeId = (string) ($input['home_id'] ?? $input['id'] ?? '');
        $tvCmd = strtolower(trim((string) ($input['home_action'] ?? $input['tv_cmd'] ?? '')));
        $allowedTv = ['on', 'off', 'toggle', 'volume', 'volume_up', 'volume_down', 'mute', 'volume_mute', 'input'];
        if ($homeId === '' || !in_array($tvCmd, $allowedTv, true)) {
            json_response(['ok' => false, 'error' => 'Unsupported TV command'], 400);
        }
        $payload = [
            'id' => $homeId,
            'command' => $tvCmd,
            'kind' => 'tv',
        ];
        if ($tvCmd === 'volume') {
            if (!isset($input['volume']) || !is_numeric($input['volume'])) {
                json_response(['ok' => false, 'error' => 'Pick a volume from 0 to 100'], 400);
            }
            $payload['volume'] = (int) $input['volume'];
        }
        if ($tvCmd === 'input') {
            $prefs = $devices->roundPrefsFor($device);
            if ($devices->deviceKind($device) === YarboPaperDevice::KIND_ROUND && empty($prefs['feat_tv_input'])) {
                json_response(['ok' => false, 'error' => 'TV inputs are turned off'], 400);
            }
            $inputId = trim((string) ($input['input'] ?? ''));
            if ($inputId === '') {
                json_response(['ok' => false, 'error' => 'Pick an input'], 400);
            }
            $payload['input'] = $inputId;
        }
        device_json_ack_continue(['ok' => true, 'command' => $cmd, 'home_action' => $tvCmd]);
        (new \Yarbo\YarboHome(dirname(__DIR__, 2)))->command($payload);
        exit;
    }
    if ($cmd === 'home_setpoint') {
        $homeId = (string) ($input['home_id'] ?? $input['id'] ?? '');
        $celsius = $input['celsius'] ?? $input['setpoint'] ?? $input['temperature'] ?? null;
        if ($homeId === '' || $celsius === null || $celsius === '' || !is_numeric($celsius)) {
            json_response(['ok' => false, 'error' => 'Heater setpoint required'], 400);
        }
        device_json_ack_continue(['ok' => true, 'command' => $cmd]);
        (new \Yarbo\YarboHome(dirname(__DIR__, 2)))->command([
            'id' => $homeId,
            'command' => 'setpoint',
            'celsius' => (float) $celsius,
            'kind' => 'heater',
            'mode' => 'heat',
        ]);
        exit;
    }
    if ($cmd === 'home_vacuum') {
        $homeId = (string) ($input['home_id'] ?? $input['id'] ?? '');
        $vacCmd = strtolower(trim((string) ($input['vacuum_cmd'] ?? $input['home_action'] ?? '')));
        $allowedVac = ['start', 'pause', 'resume', 'dock', 'mop', 'vacuum', 'vacuum_mop', 'select_areas'];
        if ($homeId === '' || !in_array($vacCmd, $allowedVac, true)) {
            json_response(['ok' => false, 'error' => 'Unsupported vacuum command'], 400);
        }
        $mode = strtolower(trim((string) ($input['clean_mode'] ?? $input['mode'] ?? '')));
        device_json_ack_continue(['ok' => true, 'command' => $cmd, 'vacuum_cmd' => $vacCmd]);
        (new \Yarbo\YarboHome(dirname(__DIR__, 2)))->paperVacuumCommand(
            $homeId,
            $vacCmd,
            array_key_exists('areas', $input) ? $input['areas'] : null,
            $mode !== '' ? $mode : null,
        );
        exit;
    }
    if ($cmd === 'lymow_maps' || $cmd === 'lymow_zones') {
        device_json_ack_continue(['ok' => true, 'command' => 'lymow_maps']);
        (new \Yarbo\YarboLymow(dirname(__DIR__, 2)))->fetchZones(true);
        exit;
    }
    if ($cmd === 'lymow_command' || $cmd === 'lymow') {
        $lyCmd = strtolower(trim((string) ($input['lymow_cmd'] ?? $input['lymow_action'] ?? $input['home_action'] ?? '')));
        if (!in_array($lyCmd, \Yarbo\YarboLymow::COMMANDS, true)) {
            json_response(['ok' => false, 'error' => 'Unsupported Lymow command'], 400);
        }
        $zones = $input['zones'] ?? $input['zone_ids'] ?? $input['zone_hash_ids'] ?? [];
        $zoneIds = \Yarbo\YarboLymow::normalizeZoneIds(is_array($zones) || is_string($zones) ? $zones : []);
        if ($lyCmd === 'start' && $zoneIds === []) {
            json_response(['ok' => false, 'error' => 'Pick at least one Lymow zone'], 400);
        }
        device_json_ack_continue(['ok' => true, 'command' => 'lymow_command', 'lymow_cmd' => $lyCmd]);
        (new \Yarbo\YarboLymow(dirname(__DIR__, 2)))->sendCommand($lyCmd, $zoneIds);
        exit;
    }
    if ($cmd === 'vestaboard_live') {
        $live = (string) ($input['vestaboard_live'] ?? $input['live'] ?? '');
        $result = (new \Yarbo\YarboVestaboard(dirname(__DIR__, 2)))->setLiveModule($live);
        if (!($result['ok'] ?? false)) {
            json_response([
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'Could not set Vestaboard view'),
            ], 500);
        }
        json_response([
            'ok' => true,
            'command' => $cmd,
            'vestaboard_live' => $result['vestaboard_live'] ?? $live,
        ]);
    }
    $allowed = [
        'stop' => 'stop',
        'return_to_dock' => 'return_to_dock',
        'pause' => 'pause',
        'resume' => 'resume',
        'lights_on' => 'lights_on',
        'lights_off' => 'lights_off',
        'buzzer' => 'buzzer',
        'controller_on' => 'controller_on',
        'start_plan' => 'start_plan',
    ];
    if (!isset($allowed[$cmd])) {
        json_response(['ok' => false, 'error' => 'Unsupported command'], 400);
    }

    try {
        $agent = YarboMqttAgentClient::requireRunning();
    } catch (Throwable $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 503);
    }

    $mapped = $allowed[$cmd];
    if ($mapped === 'controller_on') {
        $result = $agent->controller(true);
    } elseif ($mapped === 'lights_on' || $mapped === 'lights_off') {
        $result = $agent->lights($mapped === 'lights_on');
    } elseif ($mapped === 'buzzer') {
        $result = $agent->buzzer();
    } elseif ($mapped === 'return_to_dock') {
        $result = $agent->returnToDock();
    } elseif ($mapped === 'stop') {
        $result = $agent->stop();
    } elseif ($mapped === 'pause') {
        $result = $agent->publishVariants(YarboCommands::pauseVariants(), 'work');
    } elseif ($mapped === 'start_plan') {
        $planId = $input['plan_id'] ?? $input['planId'] ?? null;
        if ($planId === null || $planId === '') {
            json_response(['ok' => false, 'error' => 'plan_id is required'], 400);
        }
        // PaperMono / Paper Colour Plans Start — same rain gate as website Plans.
        $rainBlock = YarboHomeAutomations::startPlanRainBlockMessage(dirname(__DIR__, 2), $agent);
        if ($rainBlock !== null) {
            json_response([
                'ok' => false,
                'error' => $rainBlock,
                'rain_detected' => true,
            ], 409);
        }
        $result = $agent->startPlan(is_numeric($planId) ? (int) $planId : (string) $planId, 0);
    } else {
        $result = $agent->publishVariants([['cmd' => 'resume', 'payload' => []]], 'work');
    }

    if (!($result['ok'] ?? false)) {
        json_response([
            'ok' => false,
            'error' => (string) ($result['error'] ?? 'Command failed'),
        ], 500);
    }

    json_response(['ok' => true, 'command' => $cmd, 'via' => 'agent']);
}

json_response(['ok' => false, 'error' => 'Unknown action'], 400);

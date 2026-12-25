<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Yarbo\YarboCloud;
use Yarbo\YarboCloudSettings;
use Yarbo\YarboConfig;
use Yarbo\YarboHub;
use Yarbo\YarboLymow;
use Yarbo\YarboMqttAgentClient;
use Yarbo\YarboPowerwall;
use Yarbo\YarboDockLightsSettings;
use Yarbo\YarboRainSettings;
use Yarbo\YarboTahoma;
use Yarbo\YarboUnifi;
use Yarbo\YarboRobotName;
use Yarbo\YarboVestaboard;

$projectRoot = dirname(__DIR__, 2);
$configPath = $projectRoot . '/config.php';
$dataDir = $projectRoot . '/data';
$cloudSettings = new YarboCloudSettings($dataDir);
$cloud = new YarboCloud($cloudSettings, $projectRoot);
$vestaboard = new YarboVestaboard($projectRoot);
$hub = new YarboHub($projectRoot);
$powerwall = new YarboPowerwall($projectRoot);
$lymow = new YarboLymow($projectRoot);
$unifi = new YarboUnifi($projectRoot);
$rainSettings = new YarboRainSettings($dataDir);
$dockLightsSettings = new YarboDockLightsSettings($dataDir);
$robotName = new YarboRobotName($projectRoot);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/**
 * Return one saved secret for Settings Show. Trusted LAN panel only.
 *
 * @return array{ok: bool, field?: string, value?: string, set?: bool, error?: string}
 */
function settings_reveal_secret(string $projectRoot, string $field): array
{
    $field = trim($field);
    $cloudSettings = new YarboCloudSettings($projectRoot . '/data');
    $map = [
        'cloud_password' => static function () use ($cloudSettings): string {
            return (string) ($cloudSettings->load()['password'] ?? '');
        },
        'lymow_password' => static function () use ($projectRoot): string {
            return (string) ((new YarboLymow($projectRoot))->load()['password'] ?? '');
        },
        'powerwall_client_secret' => static function () use ($projectRoot): string {
            return (string) ((new YarboPowerwall($projectRoot))->load()['client_secret'] ?? '');
        },
        'powerwall_refresh_token' => static function () use ($projectRoot): string {
            return (string) ((new YarboPowerwall($projectRoot))->load()['refresh_token'] ?? '');
        },
        'powerwall_gateway_password' => static function () use ($projectRoot): string {
            return (string) ((new YarboPowerwall($projectRoot))->load()['gateway_password'] ?? '');
        },
        'unifi_protect_api_key' => static function () use ($projectRoot): string {
            return (string) ((new YarboUnifi($projectRoot))->load()['protect_api_key'] ?? '');
        },
        'unifi_protect_password' => static function () use ($projectRoot): string {
            return (string) ((new YarboUnifi($projectRoot))->load()['protect_password'] ?? '');
        },
        'unifi_access_token' => static function () use ($projectRoot): string {
            return (string) ((new YarboUnifi($projectRoot))->load()['access_token'] ?? '');
        },
        'vestaboard_api_key' => static function () use ($projectRoot): string {
            return (string) ((new YarboVestaboard($projectRoot))->load()['api_key'] ?? '');
        },
        'vestaboard_cloud_token' => static function () use ($projectRoot): string {
            return (string) ((new YarboVestaboard($projectRoot))->load()['cloud_token'] ?? '');
        },
        'tahoma_token' => static function () use ($projectRoot): string {
            return (string) ((new YarboTahoma($projectRoot))->load()['token'] ?? '');
        },
        'shelly_password' => static function () use ($projectRoot): string {
            return (string) ((new \Yarbo\YarboShelly($projectRoot))->load()['password'] ?? '');
        },
    ];
    if (str_starts_with($field, 'http_switch_password:')) {
        $id = substr($field, strlen('http_switch_password:'));
        $value = (new \Yarbo\YarboHttpSwitch($projectRoot))->passwordFor($id);

        return [
            'ok' => true,
            'field' => $field,
            'value' => $value,
            'set' => $value !== '',
        ];
    }
    if (!isset($map[$field])) {
        return ['ok' => false, 'error' => 'Unknown secret'];
    }
    $value = $map[$field]();

    return [
        'ok' => true,
        'field' => $field,
        'value' => $value,
        'set' => $value !== '',
    ];
}

if ($method === 'GET') {
    $action = (string) ($_GET['action'] ?? '');
    if ($action === 'reveal') {
        json_response(settings_reveal_secret($projectRoot, (string) ($_GET['field'] ?? '')));
    }

    $includeCloudStatus = isset($_GET['cloud_status']) && $_GET['cloud_status'] !== '0';
    json_response([
        'ok' => true,
        'broker_host' => (string) ($config['broker_host'] ?? ''),
        'broker_port' => (int) ($config['broker_port'] ?? 1883),
        'serial' => (string) ($config['serial'] ?? ''),
        'robot_name' => $robotName->settingsName((string) ($config['serial'] ?? '')),
        'writable' => is_writable($configPath),
        'cloud' => $cloudSettings->publicView(),
        'vestaboard' => $vestaboard->publicView(),
        'hub' => $hub->publicView(),
        'powerwall' => $powerwall->publicView(),
        'lymow' => $lymow->publicView(),
        'unifi' => $unifi->publicView(),
        'rain' => $rainSettings->publicView(),
        'dock_lights' => $dockLightsSettings->publicView(),
        // Skip Python SDK probe by default — it can block the single-threaded php -S server.
        'cloud_status' => $includeCloudStatus ? $cloud->status() : null,
    ]);
}

if ($method !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$input = $_POST;
if ($input === []) {
    $body = file_get_contents('php://input');
    if ($body !== false && $body !== '') {
        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
            $input = $decoded;
        }
    }
}

$modules = YarboHub::modulesFromInput($input, $hub->load()['modules']);
if (!YarboHub::anyEnabled($modules)) {
    json_response(['ok' => false, 'error' => 'Keep at least one module on'], 400);
}
$yarboOn = !empty($modules[YarboHub::MODULE_YARBO]);
$input['modules'] = $modules;

$host = trim((string) ($input['broker_host'] ?? $input['host'] ?? ''));
$serial = trim((string) ($input['serial'] ?? ''));
$prevHost = trim((string) ($config['broker_host'] ?? ''));
$prevSerial = trim((string) ($config['serial'] ?? ''));
$brokerChanged = false;

$cloudEmail = trim((string) ($input['cloud_email'] ?? $input['email'] ?? ''));
$cloudPasswordIn = array_key_exists('cloud_password', $input) || array_key_exists('password', $input)
    ? (string) ($input['cloud_password'] ?? $input['password'] ?? '')
    : null;
$prevCloud = $cloudSettings->load();
$effectiveCloudEmail = $cloudEmail !== '' ? $cloudEmail : (string) ($prevCloud['email'] ?? '');
$effectiveCloudPassword = $cloudPasswordIn !== null && $cloudPasswordIn !== ''
    ? $cloudPasswordIn
    : (string) ($prevCloud['password'] ?? '');

if ($yarboOn) {
    if ($serial === '') {
        json_response(['ok' => false, 'error' => 'serial is required'], 400);
    }
    if ($effectiveCloudEmail === '' || $effectiveCloudPassword === '') {
        json_response([
            'ok' => false,
            'error' => 'Yarbo account email and password are required (cloud MQTT). Local LAN MQTT is no longer used.',
        ], 400);
    }
    if ($host !== '' && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
        json_response(['ok' => false, 'error' => 'broker_host must be a valid IPv4 address when set'], 400);
    }

    // Keep an optional broker IP in config for display/legacy tools; controls use cloud.
    $settingsWrite = ['serial' => $serial];
    if ($host !== '') {
        $settingsWrite['broker_host'] = $host;
    } elseif ($prevHost !== '') {
        $settingsWrite['broker_host'] = $prevHost;
        $host = $prevHost;
    } else {
        $settingsWrite['broker_host'] = '0.0.0.0';
        $host = '0.0.0.0';
    }
    $brokerChanged = ($host !== $prevHost || $serial !== $prevSerial);
    if (!YarboConfig::applySettings($configPath, $settingsWrite)) {
        json_response([
            'ok' => false,
            'error' => 'Could not write config.php. Check file permissions on the server.',
        ], 500);
    }
    // Controls require cloud — force enable + cloud data source.
    $input['cloud_enabled'] = true;
    if (!isset($input['data_source']) || (string) $input['data_source'] === 'local') {
        $input['data_source'] = 'cloud';
    }
    if ($cloudEmail === '') {
        $input['cloud_email'] = $effectiveCloudEmail;
    }
} elseif ($serial !== '') {
    if ($host !== '' && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
        json_response(['ok' => false, 'error' => 'broker_host must be a valid IPv4 address when set'], 400);
    }
    $settingsWrite = ['serial' => $serial];
    if ($host !== '') {
        $settingsWrite['broker_host'] = $host;
    }
    $brokerChanged = ($host !== $prevHost || $serial !== $prevSerial);
    if ($settingsWrite !== ['serial' => $serial] || $serial !== $prevSerial) {
        if (!YarboConfig::applySettings($configPath, $settingsWrite + ($host === '' && $prevHost !== '' ? ['broker_host' => $prevHost] : []))) {
            json_response([
                'ok' => false,
                'error' => 'Could not write config.php. Check file permissions on the server.',
            ], 500);
        }
    }
}

$cloudCredChanged = $yarboOn && (
    $effectiveCloudEmail !== (string) ($prevCloud['email'] ?? '')
    || ($cloudPasswordIn !== null && $cloudPasswordIn !== '' && $cloudPasswordIn !== (string) ($prevCloud['password'] ?? ''))
);

if (!$cloudSettings->save($input)) {
    json_response([
        'ok' => false,
        'error' => 'Could not write cloud settings. Check permissions on the data/ directory.',
    ], 500);
}

$prevIdleDefault = (string) ($vestaboard->load()['idle_default'] ?? 'powerwall');
if (!$vestaboard->save($input)) {
    json_response([
        'ok' => false,
        'error' => 'Could not write Vestaboard settings. Check permissions on the data/ directory.',
    ], 500);
}

if (!$hub->save($input)) {
    json_response([
        'ok' => false,
        'error' => 'Could not write module settings. Check permissions on the data/ directory.',
    ], 500);
}
$vestaboard->applyIdleDefaultChange($prevIdleDefault);

if (!$powerwall->save($input)) {
    json_response([
        'ok' => false,
        'error' => 'Could not write Powerwall settings. Check permissions on the data/ directory.',
    ], 500);
}

if (!$lymow->save($input)) {
    json_response([
        'ok' => false,
        'error' => 'Could not write Lymow settings. Check permissions on the data/ directory.',
    ], 500);
}

if (!$unifi->save($input)) {
    json_response([
        'ok' => false,
        'error' => 'Could not write UniFi settings. Check permissions on the data/ directory.',
    ], 500);
}

if (!$rainSettings->save($input)) {
    json_response([
        'ok' => false,
        'error' => 'Could not write rain settings. Check permissions on the data/ directory.',
    ], 500);
}

if (!$dockLightsSettings->save($input)) {
    json_response([
        'ok' => false,
        'error' => 'Could not write dock lights settings. Check permissions on the data/ directory.',
    ], 500);
}

if ($serial !== '' && !$robotName->saveFromInput($input, $serial)) {
    json_response([
        'ok' => false,
        'error' => 'Could not write robot name. Check permissions on the data/ directory.',
    ], 500);
}

// Agent loads serial + cloud credentials only at process start. Restart when they change.
$mqttAgentRestarted = false;
if ($brokerChanged || $cloudCredChanged) {
    try {
        $mqttAgentRestarted = YarboMqttAgentClient::fromEnv()->restart(true);
    } catch (Throwable) {
        $mqttAgentRestarted = false;
    }
}

// Skip cloud->status() on save — that spawns Python and can block the single-threaded
// php -S server. The client already has status from load; Test cloud connection refreshes it.
json_response([
    'ok' => true,
    'broker_host' => $host,
    'serial' => $serial,
    'robot_name' => $robotName->settingsName($serial),
    'mqtt_agent_restarted' => $mqttAgentRestarted,
    'cloud' => $cloudSettings->publicView(),
    'vestaboard' => $vestaboard->publicView(),
    'hub' => $hub->publicView(),
    'powerwall' => $powerwall->publicView(),
    'lymow' => $lymow->publicView(),
    'unifi' => $unifi->publicView(),
    'rain' => $rainSettings->publicView(),
    'dock_lights' => $dockLightsSettings->publicView(),
]);

<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Yarbo\YarboHomepod;
use Yarbo\YarboHub;
use Yarbo\YarboPanelAirPlay;
use Yarbo\YarboUnifi;
use Yarbo\YarboUnifiRadio;

$projectRoot = dirname(__DIR__, 2);
$hub = new YarboHub($projectRoot);
$unifi = new YarboUnifi($projectRoot);
$radio = static fn (): YarboUnifiRadio => new YarboUnifiRadio($projectRoot, $unifi);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string) ($_GET['action'] ?? '');
set_time_limit(20);

if (($method === 'GET' || $method === 'POST') && $action === 'stop_pictures') {
    $unifi->stopLivePictures();
    json_response(['ok' => true]);
}

if ($method === 'GET' && $action === 'snapshot') {
    if (!$hub->enabled(YarboHub::MODULE_UNIFI)) {
        json_response(['ok' => false, 'error' => 'Turn on the UniFi module in Settings.'], 403);
    }
    try {
        $fresh = YarboHub::asBool($_GET['fresh'] ?? false);
        $jpeg = $unifi->snapshotJpeg((string) ($_GET['id'] ?? ''), $fresh);
        header('Content-Type: image/jpeg');
        header('Cache-Control: ' . ($fresh ? 'no-store, no-cache, must-revalidate' : 'private, max-age=4'));
        header('Content-Length: ' . (string) strlen($jpeg));
        echo $jpeg;
        exit;
    } catch (Throwable $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 502);
    }
}

if ($method === 'GET' && $action === 'stream') {
    if (!$hub->enabled(YarboHub::MODULE_UNIFI)) {
        json_response(['ok' => false, 'error' => 'Turn on the UniFi module in Settings.'], 403);
    }
    try {
        ignore_user_abort(true);
        set_time_limit(60);
        $fps = (int) ($_GET['fps'] ?? 5);
        $unifi->streamMjpeg((string) ($_GET['id'] ?? ''), $fps);
        exit;
    } catch (Throwable $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 502);
    }
}

if ($method === 'GET' && ($action === '' || $action === 'status')) {
    try {
        // Serve the last inventory immediately. A live Protect refresh here used to
        // exceed the browser abort timeout ("Fetch is aborted") and blank Show on Home
        // / Automations cameras. Cameras refresh in the background with sensors/lights.
        $unifi->kickInventoryRefresh();
        json_response(['ok' => true] + $unifi->dashboardPayload(false));
    } catch (Throwable $e) {
        json_response(['ok' => false, 'error' => $e->getMessage()], 500);
    }
}

if ($method !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));
$raw = file_get_contents('php://input');
if (str_contains($contentType, 'multipart/form-data') || ($_FILES !== [] && $_POST !== [])) {
    $input = $_POST;
} else {
    $input = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
    if (!is_array($input)) {
        $input = $_POST;
    }
}
if (!is_array($input)) {
    $input = [];
}
$action = (string) ($input['action'] ?? $action);

if (str_starts_with($action, 'radio_') || $action === 'speakers_enabled' || str_starts_with($action, 'airplay_')) {
    $logDir = $projectRoot . '/data';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    @file_put_contents(
        $logDir . '/unifi-radio-api.log',
        gmdate('c') . ' ' . $method . ' ' . $action . "\n",
        FILE_APPEND | LOCK_EX
    );
}

if ($action === 'save') {
    if (!$unifi->save($input)) {
        json_response(['ok' => false, 'error' => 'Could not write UniFi settings.'], 500);
    }
    json_response(['ok' => true, 'config' => $unifi->publicView()]);
}

if ($action === 'probe' || $action === 'test') {
    $unifi->save($input);
    json_response($unifi->probe() + ['config' => $unifi->publicView()]);
}

$roundRadioAction = (str_starts_with($action, 'radio_') || str_starts_with($action, 'airplay_'))
    && !$hub->enabled(YarboHub::MODULE_UNIFI)
    && (new \Yarbo\YarboRoundAudio($projectRoot))->speakerRows() !== [];
if (!$hub->enabled(YarboHub::MODULE_UNIFI) && !$roundRadioAction && !in_array($action, ['save', 'probe', 'test'], true)) {
    json_response(['ok' => false, 'error' => 'Turn on the UniFi module in Settings.'], 403);
}

if ($action === 'cctv_order') {
    if (!$hub->enabled(YarboHub::MODULE_UNIFI)) {
        json_response(['ok' => false, 'error' => 'Turn on the UniFi module in Settings.'], 403);
    }
    json_response($unifi->setCctvOrder($input['ids'] ?? []));
}

if ($action === 'show_on_home') {
    $id = (string) ($input['id'] ?? '');
    $show = YarboHub::asBool($input['show'] ?? $input['on'] ?? true);
    if (!$unifi->setShowOnHome($id, $show)) {
        json_response(['ok' => false, 'error' => 'Could not update Home list'], 400);
    }
    json_response(['ok' => true, 'show_on_home' => $unifi->load()['show_on_home']]);
}

if ($action === 'auto_off') {
    $id = (string) ($input['id'] ?? '');
    $sec = (int) ($input['sec'] ?? $input['auto_off_sec'] ?? $input['seconds'] ?? 0);
    if (!$unifi->setAutoOff($id, $sec)) {
        json_response(['ok' => false, 'error' => 'Could not update auto-off (Protect relays only)'], 400);
    }
    json_response([
        'ok' => true,
        'id' => $id,
        'auto_off_sec' => $unifi->autoOffSec($id),
        'auto_off_map' => $unifi->autoOffMap(),
    ]);
}

if ($action === 'doors_tile') {
    $show = YarboHub::asBool($input['show'] ?? $input['on'] ?? $input['doors_tile'] ?? true);
    if (!$unifi->setDoorsTile($show)) {
        json_response(['ok' => false, 'error' => 'Could not update doors tile'], 400);
    }
    json_response(['ok' => true, 'doors_tile' => $unifi->doorsTileEnabled()]);
}

if ($action === 'doors_tile_sensors') {
    $show = YarboHub::asBool($input['show'] ?? $input['on'] ?? $input['doors_tile_sensors'] ?? false);
    if (!$unifi->setDoorSensorsTile($show)) {
        json_response(['ok' => false, 'error' => 'Could not update door sensors on the tile'], 400);
    }
    json_response(['ok' => true, 'doors_tile_sensors' => $unifi->doorSensorsTileEnabled()]);
}

if ($action === 'speakers_enabled') {
    $show = YarboHub::asBool($input['show'] ?? $input['on'] ?? $input['speakers_enabled'] ?? true);
    if (!$unifi->setSpeakersEnabled($show)) {
        json_response(['ok' => false, 'error' => 'Could not update Speakers setting'], 400);
    }
    if (!$show) {
        $radio()->stopAirplay(true);
    }
    json_response(['ok' => true, 'speakers_enabled' => $unifi->speakersEnabled()] + $radio()->dashboardSlice());
}

if ($action === 'radio_stations') {
    $stations = $radio()->saveStations(is_array($input['stations'] ?? null) ? $input['stations'] : []);
    json_response(['ok' => true, 'stations' => $stations]);
}

if ($action === 'radio_stations_restore') {
    json_response(['ok' => true, 'stations' => $radio()->restoreDefaultStations()]);
}

if ($action === 'radio_play') {
    set_time_limit(60);
    json_response($radio()->play($input));
}

if ($action === 'radio_announce') {
    set_time_limit(60);
    $upload = $_FILES['audio'] ?? $_FILES['clip'] ?? [];
    if (!is_array($upload)) {
        $upload = [];
    }
    json_response($radio()->playAnnounce($input, $upload));
}

if ($action === 'radio_stop') {
    json_response($radio()->stop());
}

if ($action === 'radio_status') {
    // May restart a silent HomePod (rate-limited) — allow connect + settle time.
    set_time_limit(45);
    json_response(['ok' => true] + $radio()->dashboardSlice());
}

if ($action === 'radio_volume') {
    json_response($radio()->setVolume($input));
}

if ($action === 'radio_targets') {
    set_time_limit(60);
    json_response($radio()->setTargets($input));
}

if ($action === 'airplay_status') {
    $airplay = new YarboPanelAirPlay($projectRoot);
    json_response(['ok' => true, 'airplay' => $airplay->status()] + $radio()->dashboardSlice());
}

if ($action === 'airplay_config') {
    set_time_limit(120);
    $airplay = new YarboPanelAirPlay($projectRoot);
    $cfg = $airplay->saveConfig($input);
    $status = $airplay->status();
    // saveConfig may have restarted the receiver to apply the new mDNS name.
    $status['config'] = [
        'name' => (string) ($cfg['name'] ?? $airplay->config()['name']),
    ];
    $status['name'] = (string) ($cfg['name'] ?? $status['name'] ?? '');
    if (!empty($cfg['message'])) {
        $status['message'] = (string) $cfg['message'];
    }
    if (array_key_exists('applied', $cfg)) {
        $status['applied'] = (bool) $cfg['applied'];
    }
    json_response([
        'ok' => empty($cfg['error']),
        'error' => $cfg['error'] ?? null,
        'airplay' => $status,
    ] + $radio()->dashboardSlice());
}

if ($action === 'airplay_start') {
    set_time_limit(180);
    json_response($radio()->armAirplay($input));
}

if ($action === 'airplay_stop') {
    $stopReceiver = !array_key_exists('stop_receiver', $input)
        || YarboHub::asBool($input['stop_receiver'] ?? true);
    json_response($radio()->stopAirplay($stopReceiver));
}

if ($action === 'homepod_status') {
    $homepod = YarboHomepod::fromEnv($projectRoot);
    json_response(['ok' => true, 'homepod' => $homepod->status()] + $radio()->dashboardSlice());
}

if ($action === 'homepod_ensure') {
    set_time_limit(180);
    $homepod = YarboHomepod::fromEnv($projectRoot);
    json_response($homepod->ensureDeps() + $radio()->dashboardSlice());
}

if ($action === 'homepod_scan') {
    // May pip-install pyatv on first scan when Updates did not (no SSH).
    set_time_limit(180);
    $homepod = YarboHomepod::fromEnv($projectRoot);
    json_response($homepod->scan(5.0) + $radio()->dashboardSlice());
}

if ($action === 'homepod_pair_start') {
    set_time_limit(60);
    $homepod = YarboHomepod::fromEnv($projectRoot);
    $id = trim((string) ($input['id'] ?? ''));
    // May complete immediately (no PIN) when AirPlay access is open — include speakers.
    json_response($homepod->pairStart($id) + $radio()->dashboardSlice());
}

if ($action === 'homepod_pair_finish') {
    set_time_limit(60);
    $homepod = YarboHomepod::fromEnv($projectRoot);
    $id = trim((string) ($input['id'] ?? ''));
    $pin = trim((string) ($input['pin'] ?? $input['code'] ?? ''));
    $result = $homepod->pairFinish($id, $pin);
    json_response($result + $radio()->dashboardSlice());
}

if ($action === 'homepod_add' || $action === 'homepod_pair_skip') {
    set_time_limit(60);
    $homepod = YarboHomepod::fromEnv($projectRoot);
    $id = trim((string) ($input['id'] ?? ''));
    $result = $homepod->addWithoutPin($id);
    json_response($result + $radio()->dashboardSlice());
}

if ($action === 'homepod_enable') {
    $homepod = YarboHomepod::fromEnv($projectRoot);
    $id = trim((string) ($input['id'] ?? ''));
    $enabled = YarboHub::asBool($input['enabled'] ?? $input['on'] ?? true);
    $result = $homepod->setEnabled($id, $enabled);
    json_response($result + $radio()->dashboardSlice());
}

if ($action === 'homepod_remove') {
    $homepod = YarboHomepod::fromEnv($projectRoot);
    $id = trim((string) ($input['id'] ?? ''));
    $result = $homepod->remove($id);
    json_response($result + $radio()->dashboardSlice());
}

if ($action === 'command' || $action === 'unlock' || $action === 'light') {
    json_response($unifi->command($input));
}

json_response(['ok' => false, 'error' => 'Unknown action'], 400);

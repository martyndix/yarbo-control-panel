<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Yarbo\YarboCloud;
use Yarbo\YarboCloudSettings;
use Yarbo\YarboCodec;
use Yarbo\YarboMap;
use Yarbo\YarboMapBackup;

// Cloud get_map MQTT can take well over 12s after a rebuild or while the robot
// is waking; keep PHP alive for the longer bridge wait + one gps_ref probe.
set_time_limit(120);

$projectRoot = dirname(__DIR__, 2);
$cloudSettings = new YarboCloudSettings($projectRoot . '/data');
$cloud = new YarboCloud($cloudSettings, $projectRoot);
// Local MQTT is closed on current Yarbo firmware — maps always load via cloud.
$serial = (string) ($config['serial'] ?? '');

/**
 * @param array<string, mixed>|null $payload
 * @return array<string, mixed>|null
 */
function wrap_cloud_feedback(string $cmd, ?array $payload): ?array
{
    if ($payload === null) {
        return null;
    }
    if (isset($payload['data']) && is_array($payload['data'])) {
        return $payload;
    }

    return [
        'topic' => $cmd,
        'state' => 0,
        'data' => $payload,
    ];
}

function load_map_cloud(YarboCloud $cloud, string $serial): array
{
    // 12s was too short over cloud MQTT (UI showed "timed out after 20s" = 12+8 process).
    $mapData = $cloud->fetch('get_map', $serial, 40.0);

    if ($mapData !== null && ($mapData['ok'] ?? true) === false) {
        $err = (string) ($mapData['error'] ?? 'Cloud map read failed');
        if (stripos($err, 'timed out') !== false) {
            // One retry — first ask often misses while the robot is busy or cloud session is cold.
            $mapData = $cloud->fetch('get_map', $serial, 25.0);
        }
    }

    if ($mapData !== null && ($mapData['ok'] ?? true) === false) {
        $err = (string) ($mapData['error'] ?? 'Cloud map read failed');
        if (stripos($err, 'timed out') !== false) {
            $err .= ' Try again when the robot is idle, or use Load map backups.';
        }

        return [
            'responses' => [],
            'via' => 'cloud',
            'error' => $err,
        ];
    }

    $responses = [];
    if (is_array($mapData) && ($mapData['ok'] ?? true) !== false) {
        $payload = is_array($mapData['data'] ?? null) ? $mapData['data'] : $mapData;
        $responses['get_map'] = wrap_cloud_feedback('get_map', is_array($payload) ? $payload : null);
    }

    // Origin for local x/y → WGS84 when zones omit per-zone ref (common on some firmwares).
    // Without this, walkNode used to treat metre {x,y} as lon/lat and draw zones off-yard.
    try {
        $gpsRef = $cloud->fetch('read_gps_ref', $serial, 8.0);
        if (is_array($gpsRef) && ($gpsRef['ok'] ?? true) !== false) {
            $gpsPayload = is_array($gpsRef['data'] ?? null) ? $gpsRef['data'] : $gpsRef;
            $wrapped = wrap_cloud_feedback('read_gps_ref', is_array($gpsPayload) ? $gpsPayload : null);
            if ($wrapped !== null) {
                $responses['read_gps_ref'] = $wrapped;
            }
        }
    } catch (Throwable) {
        // get_map alone still works when zones carry their own ref.
    }

    return ['responses' => $responses, 'via' => 'cloud'];
}

/**
 * Last successful live get_map, used when the robot does not reply after an app edit.
 *
 * @return array<string, mixed>|null
 */
function load_map_cache(string $projectRoot): ?array
{
    $path = $projectRoot . '/data/map-last.json';
    if (!is_file($path)) {
        return null;
    }
    $raw = json_decode((string) file_get_contents($path), true);
    if (!is_array($raw)) {
        return null;
    }
    $map = is_array($raw['data'] ?? null) ? $raw['data'] : $raw;
    if (!YarboMap::isAppMap($map)) {
        return null;
    }

    return [
        'responses' => [
            'get_map' => [
                'topic' => 'get_map',
                'state' => 0,
                'data' => $map,
            ],
        ],
        'via' => 'cache',
        'note' => 'Live get_map did not reply. Showing the last loaded map. Wait until the robot is idle after the app edit, then load again.',
    ];
}

/**
 * Cache the last decoded get_map payload for encode/round-trip. Never sent to the robot.
 *
 * @param array<string, mixed> $responses
 */
function persist_last_map(string $projectRoot, array $responses): void
{
    $envelope = $responses['get_map'] ?? null;
    if (!is_array($envelope)) {
        return;
    }

    $data = YarboCodec::decodePayloadField($envelope['data'] ?? null);
    if ($data === []) {
        $data = YarboCodec::decodePayloadField($envelope);
    }
    if ($data === []) {
        return;
    }

    $dir = $projectRoot . '/data';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return;
    }

    $payload = json_encode([
        'saved_at' => gmdate('c'),
        'data' => $data,
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $tmp = $dir . '/map-last.json.tmp';
    if (file_put_contents($tmp, $payload) === false) {
        return;
    }
    rename($tmp, $dir . '/map-last.json');
    try {
        (new YarboMapBackup($projectRoot))->persistLiveMap($data);
    } catch (Throwable) {
    }
}

try {
    $result = null;
    $note = null;

    $result = load_map_cloud($cloud, $serial);
    if (($result['error'] ?? null) !== null) {
        $note = (string) $result['error'];
    }

    $responses = $result['responses'] ?? [];
    $gpsRef = $responses['read_gps_ref'] ?? null;
    $normalized = YarboMap::normalize($responses, is_array($gpsRef) ? $gpsRef : null);
    if (($normalized['status'] ?? '') !== 'ready') {
        $cached = load_map_cache($projectRoot);
        if (is_array($cached)) {
            $result = $cached;
            $responses = $cached['responses'];
            $gpsRef = $responses['read_gps_ref'] ?? null;
            $normalized = YarboMap::normalize($responses, is_array($gpsRef) ? $gpsRef : null);
            if (($normalized['status'] ?? '') === 'ready') {
                $note = (string) ($cached['note'] ?? $note);
            }
        }
    }
    if (($normalized['status'] ?? '') === 'ready' && ($result['via'] ?? '') !== 'cache') {
        try {
            persist_last_map($projectRoot, $responses);
        } catch (Throwable) {
            // Cache is optional; map load still succeeds.
        }
    }

    if (($normalized['status'] ?? '') !== 'ready') {
        json_response([
            'ok' => false,
            'error' => ($note !== null && $note !== '')
                ? $note
                : 'Live get_map did not reply. The robot may still be applying an app edit. Wait until it is idle, then try again.',
            'status' => $normalized['status'] ?? 'empty',
            'data_via' => $result['via'] ?? 'cloud',
        ], 504);
    }

    json_response([
        'ok' => true,
        'status' => $normalized['status'],
        'source' => $normalized['source'],
        'data_via' => $result['via'] ?? 'cloud',
        'gps_ref' => $normalized['gps_ref'],
        'warnings' => $normalized['warnings'],
        'probes' => $normalized['probes'],
        'geojson' => $normalized['feature_collection'],
        'note' => $note,
        'updated_at' => gmdate('c'),
    ]);
} catch (Throwable $e) {
    json_response([
        'ok' => false,
        'error' => friendly_error($e),
    ], 500);
}

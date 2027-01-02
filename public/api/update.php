<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Yarbo\YarboHostResources;
use Yarbo\YarboPanelHttps;
use Yarbo\YarboUnifi;
use Yarbo\YarboUpdate;

set_time_limit(120);

$projectRoot = dirname(__DIR__, 2);
$update = new YarboUpdate($projectRoot);
$https = new YarboPanelHttps($projectRoot);
$hostResources = new YarboHostResources($projectRoot);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $action = (string) ($_GET['action'] ?? 'status');
    if ($action === 'progress') {
        json_response($update->readProgress());
    }

    if ($action === 'release-notes') {
        json_response($update->releaseNotes());
    }

    if ($action === 'https-status') {
        json_response($https->status());
    }

    if ($action === 'host') {
        // Short CPU sample (~120ms) for Settings → Updates host meters.
        $snapshot = $hostResources->snapshot(120);
        $snapshot['headroom'] = (new \Yarbo\YarboHeadroom($projectRoot))->publicView((int) $snapshot['cores']);
        json_response($snapshot);
    }

    // Badge / page-load status must not stop camera (or risk radio) ffmpeg.
    // stopLivePictures runs only for check/update/rollback below.
    // Skip CPU sample here so the update badge stays fast.
    json_response(array_merge(
        $update->status(true),
        [
            'service' => $update->serviceCheck(),
            'host' => $hostResources->snapshot(0),
        ]
    ));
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

$action = (string) ($input['action'] ?? '');

if ($action === 'check') {
    (new YarboUnifi($projectRoot))->stopLivePictures();
    json_response($update->status(true));
}

if ($action === 'update') {
    (new YarboUnifi($projectRoot))->stopLivePictures();
    if (!($input['confirm'] ?? false)) {
        json_response(['ok' => false, 'error' => 'confirm=true is required'], 400);
    }

    json_response($update->runUpdateAsync());
}

if ($action === 'rollback') {
    (new YarboUnifi($projectRoot))->stopLivePictures();
    if (!($input['confirm'] ?? false)) {
        json_response(['ok' => false, 'error' => 'confirm=true is required'], 400);
    }

    json_response($update->rollbackAsync());
}

if ($action === 'restart') {
    if (!($input['confirm'] ?? false)) {
        json_response(['ok' => false, 'error' => 'confirm=true is required'], 400);
    }

    json_response($update->restartPanelAsync());
}

if ($action === 'reboot' || $action === 'reboot_pi') {
    if (!($input['confirm'] ?? false)) {
        json_response(['ok' => false, 'error' => 'confirm=true is required'], 400);
    }

    json_response($update->rebootPiAsync());
}

if ($action === 'fan') {
    $speed = $input['speed'] ?? null;
    if ($speed === null && isset($input['mode'])) {
        $mode = (string) $input['mode'];
        $speed = $mode === 'auto' ? 0 : ($mode === 'full' ? 100 : $mode);
    }
    if (!is_numeric($speed)) {
        json_response(['ok' => false, 'error' => 'Fan speed must be from 0 to 100.'], 400);
    }
    json_response($hostResources->setFanSpeed((int) $speed));
}

if ($action === 'https_ensure' || $action === 'https-ensure') {
    set_time_limit(30);
    json_response($https->ensure());
}

json_response(['ok' => false, 'error' => 'Unknown action. Valid: check, update, rollback, restart, reboot, https_ensure, fan'], 400);

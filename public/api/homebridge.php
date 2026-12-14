<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Yarbo\YarboHomebridge;

$projectRoot = dirname(__DIR__, 2);
$hb = new YarboHomebridge($projectRoot);

$input = [];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $raw = file_get_contents('php://input');
    $decoded = json_decode(is_string($raw) ? $raw : '', true);
    $input = is_array($decoded) ? $decoded : [];
}
$action = (string) ($input['action'] ?? $_GET['action'] ?? 'status');

$long = $action === 'setup' || $action === 'update_node' || $action === 'update_package' || $action === 'link_matter';
set_time_limit($long ? 15 : 20);
ignore_user_abort($long);

try {
    if ($action === 'status') {
        json_response(['ok' => true, 'homebridge' => $hb->status()]);
    }
    if ($action === 'setup') {
        $linkMatter = (bool) ($input['link_matter'] ?? false);
        $result = $hb->startSetup($linkMatter);
        json_response($result, ($result['ok'] ?? false) ? 200 : 400);
    }
    if ($action === 'update_node') {
        $result = $hb->startUpdateNode();
        json_response($result, ($result['ok'] ?? false) ? 200 : 400);
    }
    if ($action === 'update_package') {
        $result = $hb->startUpgradePackage();
        json_response($result, ($result['ok'] ?? false) ? 200 : 400);
    }
    if ($action === 'link_matter') {
        $result = $hb->startMatterLink();
        json_response($result, ($result['ok'] ?? false) ? 200 : 400);
    }
    if ($action === 'save_ui_url') {
        $result = $hb->saveUiUrl((string) ($input['ui_url'] ?? ''));
        json_response($result, ($result['ok'] ?? false) ? 200 : 400);
    }
    json_response(['ok' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    json_response(['ok' => false, 'error' => friendly_error($e)], 500);
}

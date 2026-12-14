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

$long = $action === 'setup' || $action === 'update_node';
set_time_limit($long ? 15 : 20);
ignore_user_abort($long);

try {
    if ($action === 'status') {
        json_response(['ok' => true, 'homebridge' => $hb->status()]);
    }
    if ($action === 'setup') {
        $result = $hb->startSetup();
        json_response($result, ($result['ok'] ?? false) ? 200 : 400);
    }
    if ($action === 'update_node') {
        $result = $hb->startUpdateNode();
        json_response($result, ($result['ok'] ?? false) ? 200 : 400);
    }
    json_response(['ok' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    json_response(['ok' => false, 'error' => friendly_error($e)], 500);
}

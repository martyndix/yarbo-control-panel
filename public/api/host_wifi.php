<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Yarbo\YarboHostWifi;

$projectRoot = dirname(__DIR__, 2);
$wifi = new YarboHostWifi($projectRoot);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $action = (string) ($_GET['action'] ?? 'status');
    if ($action === 'scan') {
        set_time_limit(120);
        json_response($wifi->scan());
    }
    json_response($wifi->status(true));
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

$action = (string) ($input['action'] ?? 'save');
if ($action !== 'save') {
    json_response(['ok' => false, 'error' => 'Unknown action'], 400);
}

set_time_limit(120);
$ssid = (string) ($input['ssid'] ?? '');
$password = (string) ($input['password'] ?? '');
$open = !empty($input['open']);
$keep = !empty($input['keep_password']);
json_response($wifi->save($ssid, $password, $open, $keep));

<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Yarbo\YarboPiMove;

$projectRoot = dirname(__DIR__, 2);
$move = new YarboPiMove($projectRoot);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $action = (string) ($_GET['action'] ?? 'status');
    if ($action === 'backup') {
        $path = $move->backupPath();
        if ($path === null) {
            json_response(['ok' => false, 'error' => 'Could not build the backup zip'], 500);
        }
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="yarbo-pi-backup.zip"');
        header('Content-Length: ' . (string) filesize($path));
        readfile($path);
        @unlink($path);
        exit;
    }
    json_response($move->status());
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
if (!($input['confirm'] ?? false)) {
    json_response(['ok' => false, 'error' => 'confirm=true is required'], 400);
}

if ($action === 'upgrade') {
    json_response($move->startUpgrade());
}
if ($action === 'shutdown') {
    json_response($move->shutdown());
}

json_response(['ok' => false, 'error' => 'Unknown action'], 400);

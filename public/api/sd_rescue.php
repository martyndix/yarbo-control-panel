<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Yarbo\YarboSdRescue;

$projectRoot = dirname(__DIR__, 2);
$rescue = new YarboSdRescue($projectRoot);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    json_response($rescue->status());
}

if ($method !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
$input = [];
if (str_contains($contentType, 'multipart/form-data') || ($_FILES !== [] && $_POST !== [])) {
    $input = $_POST;
} else {
    $body = file_get_contents('php://input');
    if (is_string($body) && $body !== '') {
        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
            $input = $decoded;
        }
    }
}

$action = (string) ($input['action'] ?? '');
if ($action === '' && isset($_FILES['rescue'])) {
    $action = 'upload';
}

set_time_limit(180);

try {
    $result = match ($action) {
        'status' => $rescue->status(),
        'upload' => $rescue->ingestUpload($_FILES['rescue'] ?? $_FILES['file'] ?? []),
        'apply' => $rescue->apply($input),
        'clear' => (static function () use ($rescue): array {
            $rescue->clearStage();

            return ['ok' => true, 'staged' => false, 'message' => 'Cleared uploaded rescue'];
        })(),
        default => ['ok' => false, 'error' => 'Unknown action'],
    };
} catch (Throwable $e) {
    json_response(['ok' => false, 'error' => friendly_error($e)], 500);
}

json_response(is_array($result) ? $result : ['ok' => false, 'error' => 'Failed']);

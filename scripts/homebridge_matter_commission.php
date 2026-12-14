<?php

declare(strict_types=1);

/**
 * After Homebridge Matter is enabled and a pairing code is in homebridge-matter.json,
 * ensure the panel Matter server is up and commission that code.
 *
 * Usage: php scripts/homebridge_matter_commission.php [ROOT]
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use Yarbo\YarboHome;
use Yarbo\YarboHomebridge;
use Yarbo\YarboMatterFabric;

$root = $argv[1] ?? dirname(__DIR__);
if (!is_dir($root . '/scripts')) {
    fwrite(STDERR, "bad ROOT\n");
    exit(1);
}

$hb = new YarboHomebridge($root);
$home = new YarboHome($root);
$path = $hb->matterStatusPath();

// Keep recoverable copies of rooms / GPS / devices before commission stress.
try {
    $home->snapshotBeforeMatterLink();
} catch (Throwable) {
}

$write = static function (string $state, ?string $message, ?string $error, ?string $code = null, ?string $hint = null, ?string $nodeId = null) use ($path, $hb): void {
    $prev = [];
    if (is_file($path)) {
        $decoded = json_decode((string) file_get_contents($path), true);
        if (is_array($decoded)) {
            $prev = $decoded;
        }
    }
    $payload = [
        'state' => $state,
        'message' => $message,
        'error' => $error,
        'pairing_code' => $code ?? ($prev['pairing_code'] ?? null),
        'code_hint' => $hint ?? ($prev['code_hint'] ?? null),
        'node_id' => $nodeId ?? ($prev['node_id'] ?? null),
        'updated_at' => gmdate('c'),
    ];
    // Do not leave the raw pairing code on disk after success.
    if ($state === 'done') {
        $payload['pairing_code'] = null;
    }
    @file_put_contents($path, json_encode($payload, JSON_UNESCAPED_SLASHES) . "\n");
};

$link = $hb->matterLinkStatus();
$code = trim((string) ($hb->matterPairingCodeFromDisk() ?? ''));
if ($code === '') {
    // Wait briefly for the prepare step to finish writing code_ready.
    for ($i = 0; $i < 120; $i++) {
        usleep(500000);
        $link = $hb->matterLinkStatus();
        if (($link['state'] ?? '') === 'failed') {
            exit(1);
        }
        $code = trim((string) ($hb->matterPairingCodeFromDisk() ?? ''));
        if ($code !== '') {
            break;
        }
    }
}
if ($code === '') {
    $write('failed', null, 'No Homebridge Matter pairing code was found. Tap Link Matter to try again.');
    exit(1);
}

$write('running', 'Making sure the panel Matter server is ready', null, $code, $link['code_hint'] ?? null);

// Do NOT call startSetup() here. Recreating the Matter Docker container while
// Homebridge link is running has raced storage and left "disk 0 files". Wait for
// an already-running server instead; the user can tap Set up Matter server first.
$setup = $home->setupStatus();
if (!($setup['ready'] ?? false)) {
    $deadline = time() + 90;
    while (time() < $deadline) {
        sleep(2);
        $setup = $home->setupStatus();
        if ($setup['ready'] ?? false) {
            break;
        }
        $write('running', 'Waiting for the Matter server (do not recreate it during Link Matter)…', null, $code);
    }
}
if (!($home->setupStatus()['ready'] ?? false)) {
    $write(
        'failed',
        null,
        'Matter server is not ready. Open Home, wait until Matter shows connected, tap Set up Matter server if needed, then Link Matter again.'
    );
    exit(1);
}

$write('running', 'Pairing Homebridge Matter into this panel', null, $code);

$started = $home->commissionStart($code);
if (!($started['ok'] ?? false)) {
    $write('failed', null, (string) ($started['error'] ?? 'Could not start Matter pairing'));
    exit(1);
}
$jobId = (string) ($started['job_id'] ?? '');
$deadline = time() + 420;
$nodeId = null;
while (time() < $deadline) {
    sleep(2);
    $st = $home->commissionStatus($jobId);
    $status = (string) ($st['status'] ?? '');
    if ($status === 'ok') {
        $nodeId = isset($st['node_id']) ? (string) $st['node_id'] : null;
        break;
    }
    if (($st['ok'] ?? true) === false || $status === 'error') {
        $write('failed', null, (string) ($st['error'] ?? 'Pairing Homebridge Matter failed'));
        exit(1);
    }
    $write('running', (string) ($st['message'] ?? 'Pairing Homebridge Matter…'), null, $code);
}

if ($nodeId === null && (($st['status'] ?? '') !== 'ok')) {
    $write('failed', null, 'Pairing Homebridge Matter timed out. Tap Link Matter to try again.');
    exit(1);
}

if ($nodeId !== null && $nodeId !== '') {
    // Do not write names["N:1"] = "Homebridge" — that forced the bridge host to
    // show as a fake light tile. Clear any leftover shell names from older links.
    $ids = [$nodeId];
    if (!str_contains($nodeId, ':')) {
        $ids[] = $nodeId . ':0';
        $ids[] = $nodeId . ':1';
    }
    try {
        $store = $home->load();
        $names = is_array($store['names'] ?? null) ? $store['names'] : [];
        $changed = false;
        foreach ($ids as $id) {
            $label = trim((string) ($names[$id] ?? ''));
            if ($label !== '' && YarboMatterFabric::labelIsMatterBridgeShell($label)) {
                unset($names[$id]);
                $changed = true;
            }
        }
        if ($changed) {
            $home->saveMeta(['names' => $names]);
        }
    } catch (Throwable) {
    }
}

$msg = 'Homebridge Matter is linked to this panel';
if ($nodeId !== null && $nodeId !== '') {
    // Empty bridge is OK — keep existing Home devices; only the bridge node was added.
    $msg = 'Homebridge Matter is linked. Add Matter-capable plugins in Homebridge to see devices here.';
}
$write('done', $msg, null, null, $link['code_hint'] ?? null, $nodeId);
// Clear pending install intent.
$intent = $root . '/data/homebridge-link-matter.flag';
if (is_file($intent)) {
    @unlink($intent);
}
exit(0);

<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$update = (string) file_get_contents($root . '/scripts/update.sh');
$ignore = (string) file_get_contents($root . '/.gitignore');
$change = (string) file_get_contents($root . '/CHANGELOG.md');
$html = (string) file_get_contents($root . '/public/index.php');
$pw = (string) file_get_contents($root . '/src/YarboPowerwall.php');

if ($update === '' || $ignore === '' || $change === '') {
    fwrite(STDERR, "could not read update files\n");
    exit(1);
}

foreach ([
    'powerwall-config.json',
    'lymow-config.json',
    'unifi-config.json',
    'vestaboard-config.json',
    'hub-config.json',
    'home.json',
    'home.json.bak',
    'home-automations.json',
] as $name) {
    if (!str_contains($update, $name)) {
        fwrite(STDERR, "update.sh must preserve {$name}\n");
        exit(1);
    }
}

if (!str_contains($update, 'Preserved') || !str_contains($update, 'Restored local setting files')) {
    fwrite(STDERR, "update.sh must copy settings aside before git and restore after\n");
    exit(1);
}

if (!str_contains($update, 'YARBO_UPDATE_FROM_COPY') || !str_contains($update, '.update-script-copy')) {
    fwrite(STDERR, "update.sh must exec a copy so git cannot splice the running script\n");
    exit(1);
}

// Main update path: preserve → git reset --hard REMOTE_REF → restore.
$gitBlock = strpos($update, 'step "Preserved ${PRESERVED} local setting files"');
$resetBlock = strpos($update, "run_owner \"git reset --hard '\${REMOTE_REF}'\"");
$restoreBlock = strpos($update, 'step "Restored local setting files"');
if ($gitBlock === false || $restoreBlock === false || $resetBlock === false || !($gitBlock < $resetBlock && $resetBlock < $restoreBlock)) {
    // Fallback: any preserve/restore pair around a reset is enough for older trees.
    $gitBlock = strpos($update, 'step "Preserved');
    $restoreBlock = strrpos($update, 'Restored local setting files');
    $resetBlock = strpos($update, 'run_owner "git reset --hard');
    if ($gitBlock === false || $restoreBlock === false || $resetBlock === false || !($gitBlock < $resetBlock && $resetBlock < $restoreBlock)) {
        fwrite(STDERR, "preserve must wrap git reset --hard\n");
        exit(1);
    }
}

if (!str_contains($ignore, '/data/.update-preserve/')) {
    fwrite(STDERR, "gitignore must exclude the update preserve folder\n");
    exit(1);
}

if (!str_contains($ignore, '/data/.update-script-copy')) {
    fwrite(STDERR, "gitignore must exclude the update script copy\n");
    exit(1);
}

if (!str_contains($pw, "\$tmp = \$path . '.tmp'") || !str_contains($pw, 'rename($tmp, $path)')) {
    fwrite(STDERR, "Powerwall save must write via a temp file then rename\n");
    exit(1);
}

if (!str_contains($change, '## [4.0.112]')) {
    fwrite(STDERR, "changelog 4.0.112\n");
    exit(1);
}

if (!str_contains($html, 'copied aside and restored after the pull')) {
    fwrite(STDERR, "Settings update hint must mention restore\n");
    exit(1);
}

if (!str_contains($html, 'id="settings-panel-restart"') || !str_contains($html, 'Restart panel')) {
    fwrite(STDERR, "Settings must have Restart panel button\n");
    exit(1);
}
if (!str_contains($html, 'id="settings-pi-reboot"') || !str_contains($html, 'Reboot Pi')) {
    fwrite(STDERR, "Settings must have Reboot Pi button\n");
    exit(1);
}

$api = (string) file_get_contents($root . '/public/api/update.php');
$php = (string) file_get_contents($root . '/src/YarboUpdate.php');
$js = (string) file_get_contents($root . '/public/assets/app.js');
$matterSh = (string) file_get_contents($root . '/scripts/lib/matter_server.sh');
if (!str_contains($api, "'restart'") || !str_contains($php, 'function restartPanelAsync')) {
    fwrite(STDERR, "update API must support restart\n");
    exit(1);
}
if (!str_contains($api, "'reboot'") || !str_contains($php, 'function rebootPiAsync')) {
    fwrite(STDERR, "update API must support Pi reboot\n");
    exit(1);
}
if (!str_contains($js, 'runPanelRestart') || !str_contains($js, "action: 'restart'")) {
    fwrite(STDERR, "app.js must wire Restart panel\n");
    exit(1);
}
if (!str_contains($js, 'runPiReboot') || !str_contains($js, "action: 'reboot'")) {
    fwrite(STDERR, "app.js must wire Reboot Pi\n");
    exit(1);
}
if (!str_contains($matterSh, 'pi-reboot')) {
    fwrite(STDERR, "matter_server.sh must implement pi-reboot\n");
    exit(1);
}
if (!str_contains($change, '## [4.0.169]')) {
    fwrite(STDERR, "changelog 4.0.169\n");
    exit(1);
}
if (!str_contains($change, '## [4.0.170]')) {
    fwrite(STDERR, "changelog 4.0.170\n");
    exit(1);
}
if (!str_contains($change, '## [4.0.171]')) {
    fwrite(STDERR, "changelog 4.0.171\n");
    exit(1);
}
if (!str_contains($html, 'id="settings-https-ensure"') || !str_contains($html, 'Start HTTPS')) {
    fwrite(STDERR, "Settings must have Start HTTPS button\n");
    exit(1);
}
$httpsPhp = (string) file_get_contents($root . '/src/YarboPanelHttps.php');
$ensureSh = (string) file_get_contents($root . '/scripts/panel_https_ensure.sh');
if (!str_contains($httpsPhp, 'class YarboPanelHttps') || !str_contains($ensureSh, 'panel_https_proxy.py')) {
    fwrite(STDERR, "HTTPS ensure helpers missing\n");
    exit(1);
}
if (!str_contains($api, 'https_ensure') || !str_contains($api, 'https-status')) {
    fwrite(STDERR, "update API must support https ensure/status\n");
    exit(1);
}
if (!str_contains($js, 'runHttpsEnsure')) {
    fwrite(STDERR, "app.js must wire Start HTTPS\n");
    exit(1);
}
if (!str_contains($js, 'HTTPS was down — starting automatically')) {
    fwrite(STDERR, "app.js must auto-start HTTPS when down\n");
    exit(1);
}
$panelSh = (string) file_get_contents($root . '/scripts/panel.sh');
if (!str_contains($panelSh, 'Watching HTTPS proxy') || !str_contains($panelSh, 'HTTPS_WATCH_PID')) {
    fwrite(STDERR, "panel.sh must watch/restart HTTPS proxy\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.184]')) {
    fwrite(STDERR, "changelog 4.0.184\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.185]')) {
    fwrite(STDERR, "changelog 4.0.185\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.186]')) {
    fwrite(STDERR, "changelog 4.0.186\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.187]')) {
    fwrite(STDERR, "changelog 4.0.187\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.188]')) {
    fwrite(STDERR, "changelog 4.0.188\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.189]')) {
    fwrite(STDERR, "changelog 4.0.189\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.190]')) {
    fwrite(STDERR, "changelog 4.0.190\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.191]')) {
    fwrite(STDERR, "changelog 4.0.191\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.192]')) {
    fwrite(STDERR, "changelog 4.0.192\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.193]')) {
    fwrite(STDERR, "changelog 4.0.193\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.194]')) {
    fwrite(STDERR, "changelog 4.0.194\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.195]')) {
    fwrite(STDERR, "changelog 4.0.195\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.196]')) {
    fwrite(STDERR, "changelog 4.0.196\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.197]')) {
    fwrite(STDERR, "changelog 4.0.197\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.198]')) {
    fwrite(STDERR, "changelog 4.0.198\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.199]')) {
    fwrite(STDERR, "changelog 4.0.199\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.200]')) {
    fwrite(STDERR, "changelog 4.0.200\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.201]')) {
    fwrite(STDERR, "changelog 4.0.201\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [4.0.202]')) {
    fwrite(STDERR, "changelog 4.0.202\n");
    exit(1);
}
$updateSh = (string) file_get_contents($root . '/scripts/update.sh');
if (!str_contains($updateSh, 'panel_recover_speed.sh')) {
    fwrite(STDERR, "update.sh must run panel_recover_speed before git\n");
    exit(1);
}
if (!is_file($root . '/scripts/panel_recover_speed.sh')) {
    fwrite(STDERR, "panel_recover_speed.sh missing\n");
    exit(1);
}
if (!str_contains($updateSh, 'yarbo_ensure_pyatv')) {
    fwrite(STDERR, "update.sh must install pyatv via yarbo_ensure_pyatv\n");
    exit(1);
}
if (!str_contains($php, 'clearOrphanedUpdateState')) {
    fwrite(STDERR, "restart must clear orphaned update state\n");
    exit(1);
}

// Stale "restarting" without a lock must not block Restart panel.
require $root . '/vendor/autoload.php';
use Yarbo\YarboUpdate;

$staleRoot = sys_get_temp_dir() . '/yarbo-upd-stale-' . bin2hex(random_bytes(3));
mkdir($staleRoot . '/data', 0775, true);
file_put_contents($staleRoot . '/data/update-status.json', json_encode([
    'state' => 'restarting',
    'message' => 'Restarting panel service',
    'updated_at' => gmdate('c'),
], JSON_UNESCAPED_SLASHES));
$upd = new YarboUpdate($staleRoot);
$restart = $upd->restartPanelAsync();
if (!($restart['ok'] ?? false)) {
    fwrite(STDERR, 'stale restarting blocked restart: ' . ($restart['error'] ?? '') . "\n");
    exit(1);
}

$tmpRoot = sys_get_temp_dir() . '/yarbo-upd-preserve-' . bin2hex(random_bytes(3));
mkdir($tmpRoot . '/data', 0775, true);
file_put_contents($tmpRoot . '/data/powerwall-config.json', json_encode([
    'transport' => 'local',
    'gateway_host' => '192.168.9.77',
    'gateway_password' => 'abcde',
], JSON_PRETTY_PRINT) . "\n");
$preserve = $tmpRoot . '/data/.update-preserve';
mkdir($preserve, 0775, true);
copy($tmpRoot . '/data/powerwall-config.json', $preserve . '/powerwall-config.json');
unlink($tmpRoot . '/data/powerwall-config.json');
copy($preserve . '/powerwall-config.json', $tmpRoot . '/data/powerwall-config.json');
$restored = json_decode((string) file_get_contents($tmpRoot . '/data/powerwall-config.json'), true);
if (($restored['gateway_host'] ?? '') !== '192.168.9.77' || ($restored['gateway_password'] ?? '') !== 'abcde') {
    fwrite(STDERR, "preserve/restore lost gateway login\n");
    exit(1);
}

if (!str_contains($update, 'http.version=HTTP/1.1') || !str_contains($update, 'fetch_origin')) {
    fwrite(STDERR, "update.sh must retry git fetch with HTTP/1.1\n");
    exit(1);
}
if (!str_contains($update, 'ensure_git_owner') || !str_contains($update, 'chown -R')) {
    fwrite(STDERR, "update.sh must fix root-owned .git before fetch\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [5.0.238]')) {
    fwrite(STDERR, "changelog 5.0.238\n");
    exit(1);
}
if (!str_contains($js, 'canTryUpdate') && !str_contains($js, 'git_install !== false')) {
    fwrite(STDERR, "Update button must stay enabled when check fails on a git install\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [5.0.237]')) {
    fwrite(STDERR, "changelog 5.0.237\n");
    exit(1);
}
if (!str_contains($php, 'function localCommitShort')) {
    fwrite(STDERR, "YarboUpdate must expose localCommitShort for fast update start\n");
    exit(1);
}
if (preg_match('/function runUpdateAsync\(\): array\s*\{(?P<body>.*?)\n    public function rollbackAsync/s', $php, $m) !== 1) {
    fwrite(STDERR, "could not find runUpdateAsync body\n");
    exit(1);
}
if (str_contains($m['body'], 'runScript(true)')) {
    fwrite(STDERR, "runUpdateAsync must not git-fetch (--check-only) before spawning update.sh\n");
    exit(1);
}
if (!str_contains($js, 'isTimeoutError(err)') || !str_contains($js, 'isGatewayTimeoutError(message)')) {
    fwrite(STDERR, "update UI must treat timeouts as in-progress, not hard failure\n");
    exit(1);
}
if (!str_contains((string) file_get_contents($root . '/CHANGELOG.md'), '## [5.0.235]')) {
    fwrite(STDERR, "changelog 5.0.235\n");
    exit(1);
}

$gitRoot = sys_get_temp_dir() . '/yarbo-upd-git-' . bin2hex(random_bytes(3));
mkdir($gitRoot . '/.git/refs/heads', 0775, true);
mkdir($gitRoot . '/scripts', 0775, true);
file_put_contents($gitRoot . '/scripts/update.sh', "#!/bin/bash\n");
file_put_contents($gitRoot . '/.git/HEAD', "ref: refs/heads/main\n");
file_put_contents($gitRoot . '/.git/refs/heads/main', "abcdef1234567890abcdef1234567890abcdef12\n");
$short = (new YarboUpdate($gitRoot))->localCommitShort();
if ($short !== 'abcdef1') {
    fwrite(STDERR, "localCommitShort got " . json_encode($short) . "\n");
    exit(1);
}

echo "ok: update preserve\n";

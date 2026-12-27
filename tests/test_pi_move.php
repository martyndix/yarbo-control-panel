<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboPiMove;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
exec('php -l ' . escapeshellarg($root . '/src/YarboPiMove.php') . ' 2>&1', $lint, $lintCode);
assert_true($lintCode === 0, 'YarboPiMove.php parses');
exec('bash -n ' . escapeshellarg($root . '/scripts/pi_os_upgrade.sh') . ' 2>&1', $shLint, $shCode);
assert_true($shCode === 0, 'pi_os_upgrade.sh parses');

$html = (string) file_get_contents($root . '/public/index.php');
$js = (string) file_get_contents($root . '/public/assets/app.js');
$matter = (string) file_get_contents($root . '/scripts/lib/matter_server.sh');
$change = (string) file_get_contents($root . '/CHANGELOG.md');
assert_true(str_contains($html, 'id="settings-pi-move-upgrade"'), 'recovery has OS update');
assert_true(str_contains($html, 'id="settings-pi-move-backup"'), 'recovery has backup download');
assert_true(str_contains($html, 'id="settings-pi-move-shutdown"'), 'recovery has shutdown');
assert_true(str_contains($html, 'id="settings-pi-move-memory"'), 'recovery shows memory');
assert_true(str_contains($html, 'id="settings-pi-move-reboot"'), 'recovery can reboot after an OS update');
assert_true(str_contains($js, 'runPiMoveUpgrade') && str_contains($js, 'runPiMoveShutdown'), 'app.js wires the move buttons');
assert_true(str_contains($matter, 'os-upgrade') && str_contains($matter, 'pi-shutdown'), 'root helper can upgrade and shut down');
assert_true(str_contains($change, '## [5.0.271]'), 'changelog 5.0.271');
$upgradeSh = (string) file_get_contents($root . '/scripts/pi_os_upgrade.sh');
assert_true(str_contains($upgradeSh, 'apt-get update') && str_contains($upgradeSh, 'full-upgrade'), 'upgrade script runs apt update and full-upgrade');
assert_true(str_contains($upgradeSh, 'trap on_exit EXIT'), 'upgrade script records a failure');
exec('bash ' . escapeshellarg($root . '/scripts/pi_os_upgrade.sh') . ' >/dev/null 2>&1', $upgradeOut, $upgradeCode);
assert_true($upgradeCode !== 0, 'upgrade script refuses to run unless root');

$tmp = sys_get_temp_dir() . '/yarbo-pi-move-' . bin2hex(random_bytes(4));
mkdir($tmp . '/data/nested', 0775, true);
file_put_contents($tmp . '/config.php', "<?php\nreturn [];\n");
file_put_contents($tmp . '/data/home.json', "{\"ok\":true}\n");
file_put_contents($tmp . '/data/nested/keep.json', "{}\n");
file_put_contents($tmp . '/data/skip.log', "log\n");

$move = new YarboPiMove($tmp);
$zipPath = $move->backupPath();
assert_true(is_string($zipPath) && is_file($zipPath), 'backup zip created');
$zip = new ZipArchive();
assert_true($zip->open($zipPath) === true, 'backup zip opens');
assert_true($zip->locateName('config.php') !== false, 'backup includes config.php');
assert_true($zip->locateName('data/home.json') !== false, 'backup includes data');
assert_true($zip->locateName('data/nested/keep.json') !== false, 'backup includes nested data');
assert_true($zip->locateName('data/skip.log') === false, 'backup skips logs');
$zip->close();

$status = $move->status();
assert_true(($status['ok'] ?? false) === true, 'status ok');
assert_true(($status['mem_total_mb'] ?? 0) > 0, 'status reports memory');
assert_true(str_contains((string) ($status['mem_label'] ?? ''), 'GB RAM'), 'memory label mentions GB');
assert_true(($status['can_upgrade'] ?? null) === (bool) ($status['raspberry_pi'] ?? false), 'upgrade is offered only on a Pi');

file_put_contents($tmp . '/data/pi-os-upgrade.json', json_encode([
    'state' => 'running',
    'message' => 'Installing OS updates',
    'pid' => 999999,
    'updated_at' => gmdate('c', time() - 120),
]) . "\n");
$stale = $move->status();
assert_true(($stale['upgrade']['state'] ?? '') === 'failed', 'dead upgrade process is not left running');

$live = new YarboPiMove($root);
if (!$live->isRaspberryPi()) {
    $denied = $live->startUpgrade();
    assert_true(($denied['ok'] ?? true) === false, 'OS update refused off a Pi');
    $halt = $live->shutdown();
    assert_true(($halt['ok'] ?? true) === false, 'shutdown refused off a Pi');
}

echo "test_pi_move.php ok\n";

<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboHeadroom;
use Yarbo\YarboPaperDevice;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/yarbo-headroom-' . bin2hex(random_bytes(3));
mkdir($tmp . '/data', 0775, true);
mkdir($tmp . '/scripts', 0775, true);
copy($root . '/scripts/headroom.py', $tmp . '/scripts/headroom.py');

$headroom = new YarboHeadroom($tmp);
assert_true($headroom->settleRemaining() === 0, 'no settle wait without a start marker');
touch($tmp . '/data/panel-started');
assert_true($headroom->settleRemaining() > 0, 'settle wait after panel start');
unlink($tmp . '/data/panel-started');

$view = $headroom->publicView(4);
assert_true($view['active'] === [], 'nothing limited when idle');
assert_true(str_contains($view['summary'], '2 of 4'), 'idle summary names the core limit');

file_put_contents($tmp . '/data/headroom-build.json', json_encode([
    'profile' => 'build', 'label' => 'Round firmware build', 'pid' => getmypid(),
    'state' => 'slowed', 'duty' => 0.4, 'cores' => 2, 'updated_at' => time(),
]));
$view = $headroom->publicView(4);
assert_true(count($view['active']) === 1, 'active build reported');
assert_true(str_contains($view['summary'], 'slowed to 40%'), 'slowed message: ' . $view['summary']);
unlink($tmp . '/data/headroom-build.json');

$wrapped = $headroom->wrapBuild('python3', ['pio', 'run'], 'Build', 60, true);
assert_true(in_array('--pio-jobs', $wrapped, true) && end($wrapped) === 'run', 'wrap keeps the command last');

if (PHP_OS_FAMILY === 'Linux') {
    $py = 'import sys; sys.path.insert(0, sys.argv[1]); import headroom as h;'
        . 'assert h.job_cores([0,1,2,3]) == [2,3];'
        . 'assert h.job_cores([0]) == [0];'
        . 'assert h.duty_for(0.5, 4, 2, 0.15) == 1.0;'
        . 'assert abs(h.duty_for(2.0, 4, 2, 0.15) - 0.4) < 0.01;'
        . 'assert h.duty_for(3.5, 4, 2, 0.15) == 0.15;'
        . 'assert h.build_jobs(2, 4000, 1000) == 1;'
        . 'assert h.build_jobs(2, 4000, 2400) == 2';
    exec('python3 -B -c ' . escapeshellarg($py) . ' ' . escapeshellarg($tmp . '/scripts') . ' 2>&1', $out, $code);
    assert_true($code === 0, 'limiter maths: ' . implode("\n", $out));

    $out = [];
    exec('python3 ' . escapeshellarg($tmp . '/scripts/headroom.py') . ' --root ' . escapeshellarg($tmp)
        . ' --profile update -- bash -c ' . escapeshellarg('nproc; nice; exit 3') . ' 2>&1', $out, $code);
    assert_true($code === 3, 'exit code passes through: ' . $code);
    $cores = (int) trim((string) shell_exec('nproc'));
    assert_true((int) $out[0] === max(1, intdiv($cores, 2)), 'job sees half the cores');
    assert_true((int) $out[1] >= 15, 'job runs at low priority');
    assert_true(!is_file($tmp . '/data/headroom-update.json'), 'status cleared after the job');
}

// A queued request must be able to take the build lock.
file_put_contents($tmp . '/scripts/paper_firmware_build.php', "<?php\n");
$paper = new YarboPaperDevice($tmp);
$queued = $paper->queueFirmwareBuild('round');
assert_true(($queued['ok'] ?? false) && ($queued['queued'] ?? false), 'manual build queued');
assert_true($paper->autoBuildRunning(), 'queued build shows as running');
$again = $paper->queueFirmwareBuild('round');
assert_true(($again['ok'] ?? false) && !($again['queued'] ?? true), 'same kind joins the running build');
$other = $paper->queueFirmwareBuild('papermono');
assert_true(($other['ok'] ?? true) === false, 'a second kind waits its turn');
$lock = new ReflectionMethod(YarboPaperDevice::class, 'acquireAutoBuildLock');
$lock->setAccessible(true);
assert_true($lock->invoke($paper) === true, 'queued build can take the lock');
assert_true($lock->invoke($paper) === false, 'lock is exclusive');

$update = (string) file_get_contents($root . '/scripts/update.sh');
assert_true(str_contains($update, 'headroom.py') && str_contains($update, '--profile update'), 'update.sh is limited');
$panel = (string) file_get_contents($root . '/scripts/panel.sh');
assert_true(str_contains($panel, 'panel-started'), 'panel.sh records its start');
$js = (string) file_get_contents($root . '/public/assets/app.js');
assert_true(str_contains($js, "action: 'build_firmware', kind, background: true"), 'UI builds in the background');
assert_true(str_contains((string) file_get_contents($root . '/public/index.php'), 'host-resources-headroom'), 'headroom status shown');

exec('rm -rf ' . escapeshellarg($tmp));
echo "test_headroom.php ok\n";

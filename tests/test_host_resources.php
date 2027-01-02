<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboHostResources;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
exec('php -l ' . escapeshellarg($root . '/src/YarboHostResources.php') . ' 2>&1', $lint, $lintCode);
assert_true($lintCode === 0, 'YarboHostResources.php parses');

$host = new YarboHostResources();
$snap = $host->snapshot(0);
assert_true(is_array($snap), 'snapshot returns array');
assert_true(($snap['cores'] ?? 0) >= 1, 'cores >= 1');
assert_true(in_array($snap['level'] ?? '', ['ok', 'tight', 'low', 'unknown'], true), 'level known');
assert_true(is_string($snap['label'] ?? null) && $snap['label'] !== '', 'label present');
assert_true(is_string($snap['detail'] ?? null) && $snap['detail'] !== '', 'detail present');
if (PHP_OS_FAMILY === 'Linux' || PHP_OS_FAMILY === 'Darwin') {
    assert_true(($snap['ok'] ?? false) === true, 'ok on Linux/Darwin');
    assert_true(($snap['mem_total_mb'] ?? null) !== null, 'mem total present');
    assert_true(($snap['load_1'] ?? null) !== null, 'load present');
}

$api = (string) file_get_contents($root . '/public/api/update.php');
assert_true(str_contains($api, "action === 'host'"), 'update.php host action');
assert_true(str_contains($api, "action === 'fan'"), 'update.php fan action');
assert_true(str_contains($api, 'YarboHostResources'), 'update.php uses host resources');

$html = (string) file_get_contents($root . '/public/index.php');
assert_true(str_contains($html, 'Host resources'), 'settings Host resources heading');
assert_true(str_contains($html, 'host-resources-cpu'), 'cpu element');
assert_true(str_contains($html, 'host-resources-ram'), 'ram element');
assert_true(str_contains($html, 'host-resources-spare'), 'spare element');
assert_true(str_contains($html, 'host-resources-temp'), 'pi temperature element');
assert_true(str_contains($html, 'host-resources-fan-speed'), 'fan speed slider');
assert_true(str_contains($html, '0 is automatic'), 'fan slider says 0 is automatic');
assert_true(str_contains($html, 'too slow to keep the Pi cool'), 'fan slider says a slow speed returns to automatic');
assert_true(!str_contains($html, 'host-resources-fan-full'), 'fan full speed button is gone');

$js = (string) file_get_contents($root . '/public/assets/app.js');
assert_true(str_contains($js, 'applyHostResources'), 'app.js applyHostResources');
assert_true(str_contains($js, 'startHostResourcesPolling'), 'app.js polls host resources');
assert_true(str_contains($js, '/api/update.php?action=host'), 'app.js fetches host action');
assert_true(str_contains($js, "action: 'fan'"), 'app.js sends fan action');
assert_true(str_contains($js, 'setHostFanSpeed'), 'app.js sets fan speed from the slider');

$css = (string) file_get_contents($root . '/public/assets/style.css');
assert_true(str_contains($css, '#host-resources-spare[data-level="ok"]'), 'spare ok style');

$change = (string) file_get_contents($root . '/CHANGELOG.md');
assert_true(str_contains($change, '## [5.0.259]'), 'changelog 5.0.259');
assert_true(str_contains($change, '## [5.0.298]'), 'changelog 5.0.298');
assert_true(str_contains($change, '## [5.0.299]'), 'changelog 5.0.299');
assert_true(str_contains($change, '## [5.0.300]'), 'changelog 5.0.300');
assert_true(str_contains($change, '## [5.0.301]'), 'changelog 5.0.301');
assert_true(str_contains($change, '## [5.0.302]'), 'changelog 5.0.302');
assert_true(str_contains($change, 'fan speed slider'), 'changelog mentions fan speed slider');
assert_true(str_contains($js, 'loadHostResources({ silent: true })'), 'fan error rechecks the fan state');

$matter = (string) file_get_contents($root . '/scripts/lib/matter_server.sh');
assert_true(str_contains($matter, 'pi-fan'), 'panel helper can set the Pi fan');
$hostPhp = (string) file_get_contents($root . '/src/YarboHostResources.php');
assert_true(!str_contains($hostPhp, "escapeshellarg(\$wrapper) . ' ' . escapeshellarg(\$this->projectRoot));"), 'fan button does not start Matter setup');
assert_true(str_contains($hostPhp, 'timeout 8 sudo -n'), 'fan helper returns before the website gateway gives up');
exec('bash -n ' . escapeshellarg($root . '/scripts/pi_fan.sh') . ' 2>&1', $fanLint, $fanLintCode);
assert_true($fanLintCode === 0, 'pi_fan.sh parses');
$fanScript = (string) file_get_contents($root . '/scripts/pi_fan.sh');
assert_true(str_contains($fanScript, '{ tr \'\\0\' \' \' < "/proc/$pid/cmdline"; } 2>/dev/null'), 'fan helper hides a vanished process command line');
$gone = [];
exec('bash -c ' . escapeshellarg('cmd="$({ tr \'\\0\' \' \' < "/proc/999999/cmdline"; } 2>/dev/null || true)"; printf "%s" "$cmd"') . ' 2>&1', $gone, $goneCode);
assert_true($goneCode === 0 && $gone === [], 'a vanished process does not print a fan helper error');

$live = $host->snapshot(0);
assert_true(($live['raspberry_pi'] ?? true) === false || PHP_OS_FAMILY !== 'Linux' || is_file('/proc/device-tree/model'), 'non-Pi host is not reported as a Pi');
if (!is_file('/proc/device-tree/model')) {
    assert_true(($live['raspberry_pi'] ?? true) === false, 'this host is not a Pi');
    assert_true(($live['temp_c'] ?? null) === null, 'non-Pi host has no Pi temperature');
    assert_true(($live['fan']['fitted'] ?? true) === false, 'non-Pi host has no fan controls');
}

$tmp = sys_get_temp_dir() . '/yarbo-host-fan-' . bin2hex(random_bytes(3));
$write = static function (string $path, string $contents): void {
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('mkdir ' . $dir);
    }
    file_put_contents($path, $contents);
};
$write($tmp . '/proc/device-tree/model', "Raspberry Pi 5 Model B Rev 1.0\0");
$write($tmp . '/sys/class/thermal/thermal_zone0/type', "cpu-thermal\n");
$write($tmp . '/sys/class/thermal/thermal_zone0/temp', "48200\n");
$write($tmp . '/sys/class/hwmon/hwmon0/name', "pwmfan\n");
$write($tmp . '/sys/class/hwmon/hwmon0/pwm1', "80\n");
$write($tmp . '/sys/class/hwmon/hwmon0/pwm1_enable', "2\n");
$write($tmp . '/sys/class/hwmon/hwmon0/fan1_input', "2100\n");
$write($tmp . '/sys/class/thermal/cooling_device0/type', "pwm-fan\n");
$write($tmp . '/sys/class/thermal/cooling_device0/cur_state', "1\n");
$write($tmp . '/sys/class/thermal/cooling_device0/max_state', "4\n");

$pi = new YarboHostResources($root, $tmp);
$piSnap = $pi->snapshot(0);
assert_true(($piSnap['raspberry_pi'] ?? false) === true, 'fixture is a Pi');
assert_true(($piSnap['temp_c'] ?? null) === 48.2, 'Pi temperature is read in Celsius');
assert_true(($piSnap['fan']['fitted'] ?? false) === true, 'fixture fan is fitted');
assert_true(($piSnap['fan']['mode'] ?? '') === 'auto', 'fixture fan starts on auto');
assert_true(($piSnap['fan']['speed'] ?? null) === 0, 'fixture fan starts at slider 0');
assert_true(($piSnap['fan']['rpm'] ?? null) === 2100, 'fixture fan rpm');

register_shutdown_function(static function () use ($pi): void {
    $pi->setFanSpeed(0);
});

$manual = $pi->setFanSpeed(40);
assert_true(($manual['ok'] ?? false) === true, 'fan 40%: ' . json_encode($manual));
assert_true(trim((string) file_get_contents($tmp . '/sys/class/hwmon/hwmon0/pwm1')) === '102', '40% writes pwm 102');
assert_true(trim((string) file_get_contents($tmp . '/sys/class/hwmon/hwmon0/pwm1_enable')) === '1', 'manual speed uses manual fan control');
assert_true(trim((string) file_get_contents($tmp . '/sys/class/thermal/cooling_device0/cur_state')) === '1', 'manual speed leaves the cooling state to PWM');
assert_true(($manual['fan']['mode'] ?? '') === 'manual', 'snapshot reports manual fan');
assert_true(($manual['fan']['speed'] ?? null) === 40, 'snapshot reports 40%');

// The Pi temperature control can pull the fan back. The chosen speed has to win that.
file_put_contents($tmp . '/sys/class/hwmon/hwmon0/pwm1', "80\n");
file_put_contents($tmp . '/sys/class/hwmon/hwmon0/pwm1_enable', "2\n");
file_put_contents($tmp . '/sys/class/hwmon/hwmon0/fan1_input', "2418\n");
sleep(2);
assert_true(trim((string) file_get_contents($tmp . '/sys/class/hwmon/hwmon0/pwm1')) === '102', 'chosen speed is put back after the governor drops it');
assert_true(trim((string) file_get_contents($tmp . '/sys/class/hwmon/hwmon0/pwm1_enable')) === '1', 'manual fan control is put back after the governor drops it');
$held = $pi->snapshot(0);
assert_true(($held['fan']['mode'] ?? '') === 'manual' && ($held['fan']['speed'] ?? null) === 40, 'snapshot still reports 40% while it is held');

file_put_contents($tmp . '/sys/class/thermal/thermal_zone0/temp', "62000\n");
sleep(2);
assert_true(trim((string) file_get_contents($tmp . '/sys/class/hwmon/hwmon0/pwm1_enable')) === '2', '40% returns to automatic once the Pi is warm enough to need more cooling');
$warm = $pi->snapshot(0);
assert_true(($warm['fan']['mode'] ?? '') === 'auto', 'snapshot reports auto after 40% is released');
assert_true(str_contains((string) ($warm['fan']['note'] ?? ''), 'too slow'), 'snapshot explains the return to auto');
file_put_contents($tmp . '/sys/class/thermal/thermal_zone0/temp', "48200\n");

$full = $pi->setFanSpeed(100);
assert_true(($full['ok'] ?? false) === true, 'fan 100%: ' . json_encode($full));
assert_true(trim((string) file_get_contents($tmp . '/sys/class/hwmon/hwmon0/pwm1')) === '255', '100% writes the fan’s normal full pwm');

file_put_contents($tmp . '/sys/class/thermal/thermal_zone0/temp', "80000\n");
sleep(2);
assert_true(trim((string) file_get_contents($tmp . '/sys/class/hwmon/hwmon0/pwm1_enable')) === '2', 'manual control returns to automatic before the Pi can run too hot');
$cooled = $pi->snapshot(0);
assert_true(($cooled['fan']['mode'] ?? '') === 'auto', 'snapshot reports auto after the hot limit');

file_put_contents($tmp . '/sys/class/thermal/thermal_zone0/temp', "72000\n");
$tooSlow = $pi->setFanSpeed(40);
assert_true(($tooSlow['ok'] ?? false) === true, 'slow speed while hot: ' . json_encode($tooSlow));
assert_true(($tooSlow['fan']['mode'] ?? '') === 'auto', 'a slow speed is refused while the Pi is already warm');
assert_true(str_contains((string) ($tooSlow['message'] ?? ''), 'too slow'), 'slow speed while hot explains the return to auto');
assert_true(!str_contains((string) ($tooSlow['message'] ?? ''), 'No such file'), 'slow speed while hot does not show a vanished process error');
assert_true(!str_contains((string) ($tooSlow['message'] ?? ''), 'pi_fan.sh: line'), 'slow speed while hot does not show a fan helper line error');

file_put_contents($tmp . '/sys/class/thermal/thermal_zone0/temp', "48200\n");
$auto = $pi->setFanSpeed(0);
assert_true(($auto['ok'] ?? false) === true, 'fan auto: ' . json_encode($auto));
assert_true(trim((string) file_get_contents($tmp . '/sys/class/hwmon/hwmon0/pwm1_enable')) === '2', '0 restores automatic fan control');
assert_true(($auto['fan']['mode'] ?? '') === 'auto' && ($auto['fan']['speed'] ?? null) === 0, 'snapshot reports fan auto');
sleep(2);
assert_true(trim((string) file_get_contents($tmp . '/sys/class/hwmon/hwmon0/pwm1_enable')) === '2', 'fan stays on auto after the holder has stopped');
$stillAuto = $pi->snapshot(0);
assert_true(($stillAuto['fan']['mode'] ?? '') === 'auto', 'snapshot stays on auto after the holder has stopped');

file_put_contents($tmp . '/run/yarbo-pi-fan-mode', "40\n");
file_put_contents($tmp . '/sys/class/hwmon/hwmon0/pwm1', "80\n");
file_put_contents($tmp . '/sys/class/hwmon/hwmon0/pwm1_enable', "2\n");
$dropped = $pi->snapshot(0);
assert_true(($dropped['fan']['mode'] ?? '') === 'auto', 'a dropped fan is not reported as a manual speed');

$noFanRoot = sys_get_temp_dir() . '/yarbo-host-nofan-' . bin2hex(random_bytes(3));
$write($noFanRoot . '/proc/device-tree/model', "Raspberry Pi 4 Model B Rev 1.5\0");
$write($noFanRoot . '/sys/class/thermal/thermal_zone0/type', "cpu-thermal\n");
$write($noFanRoot . '/sys/class/thermal/thermal_zone0/temp', "51000\n");
$noFan = new YarboHostResources($root, $noFanRoot);
$noFanSnap = $noFan->snapshot(0);
assert_true(($noFanSnap['temp_c'] ?? null) === 51.0, 'Pi without a fan still reports temperature');
assert_true(($noFanSnap['fan']['fitted'] ?? true) === false, 'Pi without a fan hides fan controls');
$rejected = $noFan->setFanSpeed(40);
assert_true(($rejected['ok'] ?? true) === false, 'fan slider refuses a Pi with no fan');

$bad = $pi->setFanSpeed(140);
assert_true(($bad['ok'] ?? true) === false, 'fan speed above 100 is rejected');

echo "test_host_resources.php OK\n";

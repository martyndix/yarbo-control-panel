<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboPaperDevice;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
foreach (['papermono', 'papercolor', 'round'] as $kind) {
    $script = (string) file_get_contents($root . '/firmware/' . $kind . '/extra_script.py');
    assert_true(str_contains($script, 'tool-esptoolpy'), $kind . ' uses the bundled esptool');
    assert_true(str_contains($script, 'app_bin.unlink()'), $kind . ' recreates a missing factory image');
}

$tmp = sys_get_temp_dir() . '/yarbo-factory-' . bin2hex(random_bytes(3));
mkdir($tmp . '/data', 0775, true);
mkdir($tmp . '/scripts', 0775, true);
mkdir($tmp . '/.venv/bin', 0775, true);
file_put_contents($tmp . '/scripts/paper_firmware_build.php', "<?php\n");
symlink('/usr/bin/python3', $tmp . '/.venv/bin/python');
file_put_contents($tmp . '/.venv/bin/pio', <<<'SH'
#!/bin/bash
dir="${@: -1}"
kind="$(basename "$dir")"
echo "$kind" >> "$(dirname "$0")/calls"
if [ "$kind" = papermono ]; then echo "mono broke" >&2; exit 1; fi
mkdir -p "$dir/.pio/build/$kind"
head -c 2000 /dev/zero > "$dir/.pio/build/$kind/firmware.bin"
cp "$dir/.pio/build/$kind/firmware.bin" "$dir/.pio/build/$kind/firmware-factory.bin"
SH);
chmod($tmp . '/.venv/bin/pio', 0755);

$paper = new YarboPaperDevice($tmp);
$result = $paper->runAutoBuild();
assert_true(($result['ok'] ?? true) === false, 'failed build is reported');
assert_true($paper->firmwareFlashAvailable('papercolor'), 'Paper Colour still builds after PaperMono fails');
$status = $paper->autoBuildPublic();
assert_true(array_keys($status['failures']) === ['papermono'], 'failure is tied to PaperMono');
assert_true(str_contains($status['failures']['papermono']['log'], 'mono broke'), 'failure keeps its log');

$calls = (string) file_get_contents($tmp . '/.venv/bin/calls');
$again = $paper->runAutoBuild();
assert_true(($again['skipped'] ?? false) === true, 'failed build waits before retrying');
$queued = $paper->queueAutoBuild();
assert_true(($queued['queued'] ?? true) === false, 'Settings does not restart a failed build at once');
assert_true((string) file_get_contents($tmp . '/.venv/bin/calls') === $calls, 'no extra build ran');

$paper->runAutoBuild('papermono');
assert_true(substr_count((string) file_get_contents($tmp . '/.venv/bin/calls'), 'papermono') === 2, 'manual build retries at once');

exec('rm -rf ' . escapeshellarg($tmp));
echo "test_firmware_factory.php ok\n";

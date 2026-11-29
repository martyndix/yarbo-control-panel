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

$root = sys_get_temp_dir() . '/yarbo-paper-pair-' . bin2hex(random_bytes(3));
mkdir($root . '/data', 0775, true);

$devices = new YarboPaperDevice($root);
$a = $devices->register(['name' => 'Kitchen', 'kind' => 'papermono']);
$b = $devices->register(['name' => 'Hall', 'kind' => 'papermono']);
$c = $devices->register(['name' => 'Study', 'kind' => 'papercolor']);
assert_true(isset($a['id'], $b['id'], $c['id']), 'registered three tablets');
assert_true(count($devices->publicTablets()) === 3, 'three public tablets');

$path = $root . '/data/papermono-devices.json';
$bak = $root . '/data/papermono-devices.json.bak';
assert_true(is_file($bak), 'save keeps a .bak after pairing');
$good = (string) file_get_contents($path);
assert_true(str_contains($good, 'Kitchen') && str_contains($good, 'Study'), 'store has tablet names');

// Simulate a torn concurrent write that used to wipe every pairing.
file_put_contents($path, "{ \"devices\": [\n");
$afterTear = new YarboPaperDevice($root);
$tablets = $afterTear->publicTablets();
assert_true(count($tablets) === 3, 'torn file restores tablets from .bak: ' . json_encode($tablets));
$names = array_map(static fn (array $row): string => (string) ($row['name'] ?? ''), $tablets);
sort($names);
assert_true($names === ['Hall', 'Kitchen', 'Study'], 'restored names match: ' . json_encode($names));
$recovered = (string) file_get_contents($path);
assert_true(str_contains($recovered, 'Kitchen'), 'main store rewritten from bak');
assert_true(is_file($path . '.corrupt'), 'torn bytes kept as .corrupt');

// Empty main with a good bak must heal (the wipe-after-tear case).
file_put_contents($path, json_encode([
    'devices' => [
        ['id' => 'web', 'name' => 'Desktop', 'kind' => 'web', 'token' => ''],
    ],
    'prefs' => [],
    'messages' => [],
], JSON_UNESCAPED_SLASHES));
file_put_contents($bak, $good);
$healed = (new YarboPaperDevice($root))->publicTablets();
assert_true(count($healed) === 3, 'empty main heals from bak');

// Corrupt with no bak must not persist an empty pairing list over the damage.
@unlink($bak);
file_put_contents($path, "{ broken");
$lonely = new YarboPaperDevice($root);
assert_true($lonely->publicTablets() === [], 'no bak means empty list in memory');
$stillBroken = (string) file_get_contents($path);
assert_true(str_contains($stillBroken, '{ broken') || is_file($path . '.corrupt'), 'damaged bytes are not replaced with empty devices');

$js = (string) file_get_contents(__DIR__ . '/../public/assets/app.js');
$change = (string) file_get_contents(__DIR__ . '/../CHANGELOG.md');
assert_true(str_contains($js, 'None yet. Flash a tablet'), 'Settings empty copy still present');
assert_true(str_contains($change, '## [5.0.135]'), 'changelog 5.0.135');
assert_true(str_contains($change, 'papermono-devices'), 'changelog mentions pairing file');

fwrite(STDOUT, "test_paper_pair_keep.php ok\n");

<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboHome;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$root = sys_get_temp_dir() . '/yarbo-numeric-keys-' . bin2hex(random_bytes(3));
mkdir($root . '/data/matter-server', 0775, true);
file_put_contents($root . '/data/hub-config.json', json_encode([
    'modules' => ['home' => true],
    'active_module' => 'home',
], JSON_UNESCAPED_SLASHES));
// Bare numeric keys (PHP will keep them as int) must not crash Home with str_contains.
file_put_contents($root . '/data/home.json', json_encode([
    'names' => [
        13 => 'Legacy',
        '1:2' => 'Lamp',
    ],
    'rooms' => [
        13 => 'r1',
        '1:2' => 'r1',
    ],
    'room_defs' => [['id' => 'r1', 'name' => 'Room']],
    'groups' => [],
    'hidden' => [13],
    'device_order' => [13, '1:2'],
    'scenes' => [],
], JSON_UNESCAPED_SLASHES));
file_put_contents($root . '/data/hisense.json', json_encode([
    'client_uuid' => '',
    'tvs' => [
        'hisense:203.0.113.9' => [
            'id' => 'hisense:203.0.113.9',
            'host' => '203.0.113.9',
            'name' => 'Hisense TV',
            'connected' => false,
            'error' => 'TV not reachable yet — IP saved',
        ],
    ],
], JSON_UNESCAPED_SLASHES));

$home = new YarboHome($root);
try {
    $dash = $home->dashboard();
} catch (Throwable $e) {
    fwrite(STDERR, 'dashboard threw: ' . $e->getMessage() . "\n");
    exit(1);
}
assert_true(($dash['ok'] ?? false) === true, 'dashboard ok');
$ids = array_map(static fn (array $d): string => (string) ($d['id'] ?? ''), $dash['devices'] ?? []);
assert_true(in_array('hisense:203.0.113.9', $ids, true), 'TV still listed');
assert_true(
    !str_contains((string) ($dash['server']['error'] ?? ''), 'str_contains'),
    'server error must not be a str_contains TypeError: ' . ($dash['server']['error'] ?? '')
);

$src = (string) file_get_contents(dirname(__DIR__) . '/src/YarboHome.php');
assert_true(str_contains($src, 'cast back before str_contains'), 'devicesFromStoreHints casts numeric keys');
assert_true(str_contains((string) file_get_contents(dirname(__DIR__) . '/CHANGELOG.md'), '## [5.0.256]'), 'changelog 5.0.256');

echo "test_home_numeric_store_keys.php OK\n";

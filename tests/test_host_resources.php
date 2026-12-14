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
assert_true(str_contains($api, 'YarboHostResources'), 'update.php uses host resources');

$html = (string) file_get_contents($root . '/public/index.php');
assert_true(str_contains($html, 'Host resources'), 'settings Host resources heading');
assert_true(str_contains($html, 'host-resources-cpu'), 'cpu element');
assert_true(str_contains($html, 'host-resources-ram'), 'ram element');
assert_true(str_contains($html, 'host-resources-spare'), 'spare element');

$js = (string) file_get_contents($root . '/public/assets/app.js');
assert_true(str_contains($js, 'applyHostResources'), 'app.js applyHostResources');
assert_true(str_contains($js, 'startHostResourcesPolling'), 'app.js polls host resources');
assert_true(str_contains($js, '/api/update.php?action=host'), 'app.js fetches host action');

$css = (string) file_get_contents($root . '/public/assets/style.css');
assert_true(str_contains($css, '#host-resources-spare[data-level="ok"]'), 'spare ok style');

$change = (string) file_get_contents($root . '/CHANGELOG.md');
assert_true(str_contains($change, '## [5.0.259]'), 'changelog 5.0.259');

echo "test_host_resources.php OK\n";

<?php

declare(strict_types=1);

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$html = (string) file_get_contents($root . '/public/index.php');
$css = (string) file_get_contents($root . '/public/assets/style.css');
$change = (string) file_get_contents($root . '/CHANGELOG.md');

assert_true(str_contains($html, 'home-add-section'), 'Home add uses section blocks');
assert_true(str_contains($html, 'home-add-rule'), 'Home add has divider rules');
assert_true(str_contains($html, 'Matter</h3>') || str_contains($html, '>Matter</h3>'), 'Matter section title');
assert_true(str_contains($html, 'Hisense TV</h3>') || str_contains($html, '>Hisense TV</h3>'), 'TV section title');
assert_true(str_contains($html, 'Somfy TaHoma</h3>') || str_contains($html, '>Somfy TaHoma</h3>'), 'TaHoma section title');
assert_true(str_contains($css, '.home-add-rule'), 'divider styles');
assert_true(str_contains($css, '.home-add-section-title'), 'section title styles');
assert_true(str_contains($change, '## [5.0.248]'), 'changelog 5.0.248');

echo "home add sections ok\n";

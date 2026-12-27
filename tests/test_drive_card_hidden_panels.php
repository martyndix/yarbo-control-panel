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
$js = (string) file_get_contents($root . '/public/assets/app.js');
$change = (string) file_get_contents($root . '/CHANGELOG.md');

assert_true(!str_contains($html, 'data-panel-id="drive"'), 'empty Manual Drive card is removed');
assert_true(!str_contains($html, '<h2>Manual Drive</h2>'), 'Manual Drive heading is removed');
assert_true(!str_contains($html, 'data-panel-visible="drive"'), 'Manual drive visibility toggle is removed');
assert_true(str_contains($html, 'id="drive-pad"'), 'drive pad stays with the cameras');
assert_true(str_contains($js, "const DEFAULT_HIDDEN_PANELS = ['waypoints', 'head']"), 'waypoints and head start hidden');
assert_true(str_contains($html, 'data-panel-id="waypoints"'), 'waypoints section remains available');
assert_true(str_contains($html, 'data-panel-id="head"'), 'head controls remain available');
assert_true(str_contains($html, 'data-panel-visible="waypoints"><span>Waypoints</span>'), 'waypoints checkbox starts off');
assert_true(str_contains($html, 'data-panel-visible="head"><span>Head controls</span>'), 'head controls checkbox starts off');
assert_true(!str_contains($js, "drive: 'Manual drive'"), 'panel order no longer lists Manual drive');
assert_true(str_contains($change, '## [5.0.270]'), 'changelog 5.0.270');

echo "test_drive_card_hidden_panels.php ok\n";

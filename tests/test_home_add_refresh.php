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
$js = (string) file_get_contents($root . '/public/assets/app.js');
$html = (string) file_get_contents($root . '/public/index.php');
$css = (string) file_get_contents($root . '/public/assets/style.css');
$change = (string) file_get_contents($root . '/CHANGELOG.md');

assert_true(str_contains($js, 'await reloadHomeList();'), 'Add room / manage mutations force-refresh Home');
assert_true(
    str_contains($js, "homeDash.rooms = rooms")
    && str_contains($js, 'Room added'),
    'Add room paints the new room immediately before the forced reload'
);
assert_true(
    str_contains($js, 'opts.force && !opts._retried')
    && str_contains($js, '_retried: true'),
    'forced Home reload retries once if aborted while Manage is open'
);
assert_true(
    str_contains($js, 'homeManageOpen = true')
    && str_contains($js, 'await reloadHomeList()')
    && str_contains($js, "window.setTimeout(() => reloadHomeList(), 3000)"),
    'Add device uses reloadHomeList after pairing'
);
assert_true(str_contains($js, 'function bindInfoTips'), 'info tip popups are wired');
assert_true(str_contains($css, '.info-tip-btn') && str_contains($css, '.info-tip-panel'), 'info tip styles exist');
assert_true(str_contains($html, 'data-info-tip="home-pair-tip"'), 'pairing help is behind an info tip');
assert_true(str_contains($html, 'data-info-tip="home-backup-tip"'), 'backup help is behind an info tip');
assert_true(str_contains($html, 'data-info-tip="home-doors-tip"'), 'doors help is behind an info tip');
assert_true(!str_contains($html, 'Do not pair the same Hue Bridge twice. New Hue bulbs later appear after'), 'long pairing paragraph removed from the open page');
assert_true(str_contains($change, '## [5.0.245]'), 'changelog 5.0.245');

echo "home add refresh ok\n";

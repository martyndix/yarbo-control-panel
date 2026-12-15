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
$index = (string) file_get_contents($root . '/public/index.php');
$js = (string) file_get_contents($root . '/public/assets/app.js');
$change = (string) file_get_contents($root . '/CHANGELOG.md');

assert_true(!str_contains($index, 'data-settings-nav="connection"'), 'Connection nav removed');
assert_true(!str_contains($index, 'data-settings-pane="connection"'), 'Connection pane removed');
assert_true(str_contains($index, 'data-settings-nav="appearance"'), 'Appearance nav present');
assert_true(str_contains($index, 'data-settings-nav="recovery"'), 'Recovery nav present');
assert_true(preg_match('/id="settings-recovery-section"[^>]*data-settings-pane="recovery"/', $index) === 1, 'Recovery pane present');
assert_true(!preg_match('/id="settings-recovery-section"[^>]*\bhidden\b/', $index), 'Recovery section not class-hidden');
assert_true(str_contains($index, 'id="settings-house-name"'), 'Panel name field present');
assert_true(
    str_contains($index, 'data-settings-pane="appearance"')
    && strpos($index, 'id="settings-house-name"') > strpos($index, 'data-settings-pane="appearance"'),
    'Panel name lives under Appearance'
);
assert_true(str_contains($index, 'name="panel_theme"'), 'Colour scheme radios present');
assert_true(!str_contains($index, 'Visible sections'), 'Old Visible sections legend gone');
assert_true(str_contains($index, 'Yarbo dashboard sections'), 'Yarbo section visibility fieldset');
assert_true(str_contains($index, 'data-panel-visible="map"'), 'Yarbo map visibility checkbox');
assert_true(str_contains($index, 'data-panel-visible="vestaboard"'), 'Vestaboard visibility checkbox');
assert_true(str_contains($index, 'data-panel-visible="powerwall"'), 'Powerwall visibility checkbox');
assert_true(str_contains($index, 'data-panel-visible="lymow"'), 'Lymow visibility checkbox');
assert_true(str_contains($index, 'id="settings-reset-layout"'), 'Reset layout button present');

assert_true(str_contains($js, "'recovery'"), 'SETTINGS_PANES includes recovery');
assert_true(str_contains($js, "pane === 'connection') return 'appearance'"), 'hash connection → appearance');
assert_true(str_contains($js, "pane === 'connection') pane = 'appearance'"), 'showSettingsPane connection → appearance');
assert_true(str_contains($js, "|| 'appearance'"), 'nav fallback appearance');
assert_true(str_contains($js, 'function panelVisibilityInputs'), 'visibility queries all inputs');
assert_true(str_contains($js, "id === 'recovery'"), 'showSettingsPane refreshes recovery');

assert_true(str_contains($change, '## [5.0.262]'), 'changelog 5.0.262');

echo "test_settings_panes_tidy.php OK\n";

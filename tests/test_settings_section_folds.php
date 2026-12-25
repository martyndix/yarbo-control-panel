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
$css = (string) file_get_contents($root . '/public/assets/style.css');
$change = (string) file_get_contents($root . '/CHANGELOG.md');
$home = (string) file_get_contents($root . '/docs/home.md');

assert_true(str_contains($js, 'function initSettingsSectionFolds'), 'settings sections are folded in script');
assert_true(str_contains($js, 'function foldDirectHeadings'), 'settings headings become folds');
assert_true(str_contains($js, 'function foldHomeAddSections'), 'Home add sections fold');
assert_true(str_contains($js, "foldDirectHeadings(document.querySelector('.home-manage-extras'))"), 'Home manage extras fold');
assert_true(str_contains($js, "foldDirectHeadings(document.querySelector('.home-backup'))"), 'Home backup section folds');
assert_true(str_contains($js, 'setSettingsFoldOpen(fold, false)'), 'folds start closed');
assert_true(str_contains($js, 'initSettingsSectionFolds();'), 'folds start on page load');
assert_true(str_contains($js, "collapseSettingsFolds(document.getElementById('settings-page'))"), 'Settings closes sections again');
assert_true(str_contains($js, 'openSettingsFoldFor(els.settingsUpdateNotes)'), 'release notes open their section');
assert_true(str_contains($js, "openSettingsFoldFor(document.getElementById('home-scene-editor'))"), 'editing a scene opens the editor');
assert_true(str_contains($css, '.settings-fold-body[hidden]'), 'closed section bodies stay hidden');
assert_true(str_contains($css, '.settings-fold-title::before'), 'closed sections show a disclosure mark');
assert_true(str_contains($change, '## [5.0.265]'), 'changelog 5.0.265');
assert_true(str_contains($change, 'start with each section closed'), 'changelog describes closed sections');
assert_true(str_contains($home, 'stays closed until you tap its heading'), 'Home docs mention closed sections');

echo "test_settings_section_folds.php OK\n";

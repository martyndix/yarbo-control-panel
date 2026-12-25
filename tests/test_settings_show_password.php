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
$css = (string) file_get_contents($root . '/public/assets/style.css');
$api = (string) file_get_contents($root . '/public/api/settings.php');
$change = (string) file_get_contents($root . '/CHANGELOG.md');

$revealFields = [
    'cloud_password',
    'lymow_password',
    'powerwall_client_secret',
    'powerwall_refresh_token',
    'powerwall_gateway_password',
    'unifi_protect_api_key',
    'unifi_protect_password',
    'unifi_access_token',
    'vestaboard_api_key',
    'vestaboard_cloud_token',
    'tahoma_token',
    'shelly_password',
];

foreach ($revealFields as $field) {
    assert_true(
        str_contains($index, 'data-reveal="' . $field . '"'),
        'index has data-reveal=' . $field
    );
    assert_true(
        str_contains($api, "'" . $field . "'"),
        'settings reveal map has ' . $field
    );
}

assert_true(str_contains($index, 'data-password-toggle'), 'Show buttons present');
assert_true(str_contains($index, 'settings-password-wrap'), 'password wraps present');
assert_true(str_contains($index, 'id="papermono-wifi-password"'), 'Wi-Fi password field present');
assert_true(
    preg_match('/id="papermono-wifi-password"[^>]*>[\s\S]*?data-password-toggle/', $index) === 1
        || preg_match(
            '/settings-password-wrap[\s\S]*?id="papermono-wifi-password"[\s\S]*?data-password-toggle/',
            $index
        ) === 1,
    'Wi-Fi password has Show toggle'
);

assert_true(str_contains($api, "action === 'reveal'"), 'settings.php handles reveal action');
assert_true(str_contains($api, 'function settings_reveal_secret'), 'settings_reveal_secret helper');
assert_true(str_contains($api, 'use Yarbo\\YarboTahoma'), 'reveal can load TaHoma token');

assert_true(str_contains($js, 'function initSettingsPasswordToggles'), 'init toggles');
assert_true(str_contains($js, 'function toggleSettingsPassword'), 'toggle handler');
assert_true(str_contains($js, 'function resetSettingsPasswordReveals'), 'reset after load');
assert_true(str_contains($js, 'action=reveal&field='), 'fetch reveal endpoint');
assert_true(str_contains($js, 'initSettingsPasswordToggles()'), 'toggles wired on boot');
assert_true(str_contains($js, 'resetSettingsPasswordReveals()'), 'reset called from loadSettings');

assert_true(str_contains($css, '.settings-password-wrap'), 'password wrap CSS');
assert_true(str_contains($change, '## [5.0.263]'), 'changelog 5.0.263');
assert_true(str_contains($index, 'data-reveal="shelly_password"'), 'Shelly password Show');

echo "test_settings_show_password.php OK\n";

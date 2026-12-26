<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$index = (string) file_get_contents($root . '/public/index.php');
$js = (string) file_get_contents($root . '/public/assets/app.js');
$agent = (string) file_get_contents($root . '/scripts/mqtt_agent.py');
$cloud = (string) file_get_contents($root . '/scripts/yarbo_cloud_control.py');
$change = (string) file_get_contents($root . '/CHANGELOG.md');

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

assert_true(!str_contains($index, 'data-panel-id="drive"'), 'manual drive card removed');
assert_true(!str_contains($index, '<h2>Manual Drive</h2>'), 'manual drive heading removed');
assert_true(!str_contains($index, 'data-panel-visible="drive"'), 'manual drive visibility toggle removed');
assert_true(str_contains($index, 'id="drive-pad"'), 'direction pad stays with the cameras');
assert_true(!str_contains($js, "'drive', 'plans'"), 'dashboard order no longer includes the drive card');
assert_true(str_contains($agent, '"read_plans"'), 'agent can list plans without the lock');
assert_true(str_contains($agent, 'op == "read_plans"'), 'agent handles plan list reads');
assert_true(str_contains($cloud, 'def read_all_plan'), 'cloud session can read plans');
assert_true(str_contains($cloud, '_publish_raw(self._require_sdk(), "read_all_plan"'), 'plan list uses the existing session');
assert_true(str_contains($change, '## [5.0.267]'), 'changelog 5.0.267');
assert_true(str_contains($js, '90000'), 'browser waits for the plans retry');

echo "test_plans_agent_and_drive_card.php OK\n";

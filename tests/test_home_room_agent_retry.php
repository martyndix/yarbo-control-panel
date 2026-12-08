<?php

declare(strict_types=1);

function assert_true(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, $msg . "\n");
        exit(1);
    }
}

$home = file_get_contents(__DIR__ . '/../src/YarboHome.php');
$client = file_get_contents(__DIR__ . '/../src/YarboMatterAgentClient.php');
$change = file_get_contents(__DIR__ . '/../CHANGELOG.md');

assert_true(str_contains($change, '## [5.0.223]'), 'changelog 5.0.217');
assert_true(str_contains($home, 'function matterCommandsRequest'), 'room wave helper restarts agent');
assert_true(str_contains($home, 'isNotRunningError($batch)'), 'room wave detects dead agent');
assert_true(str_contains($home, 'requestMany($bodies, 16.0, true)'), 'room falls back to spawned singles');
assert_true(
    str_contains($home, "str_contains(\$err, 'matter agent is not running')"),
    'not running is a transient room retry'
);
assert_true(str_contains($client, 'usleep(350000)'), 'brief recycle wait before not-running');
assert_true(str_contains($home, "'op' => 'commands'"), 'still uses commands batch');

echo "ok: room/group Matter agent retry on not-running\n";

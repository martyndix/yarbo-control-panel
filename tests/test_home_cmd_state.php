<?php

declare(strict_types=1);

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$js = (string) file_get_contents(__DIR__ . '/../public/assets/app.js');
$agent = (string) file_get_contents(__DIR__ . '/../scripts/matter_agent.py');
$client = (string) file_get_contents(__DIR__ . '/../src/YarboMatterAgentClient.php');
$change = (string) file_get_contents(__DIR__ . '/../CHANGELOG.md');

assert_true(str_contains($js, 'function isTimeoutError'), 'timeout helper');
assert_true(str_contains($js, 'function isHomeCommandSoftFailure'), 'soft failure helper');
assert_true(str_contains($js, 'function reconcileHomeDeviceOn'), 'reconcile after soft fail');
assert_true(str_contains($js, 'timeoutErr.timeout = true'), 'fetchWithTimeout marks timeouts');
assert_true(str_contains($js, "throw new Error('The panel is busy — try again')"), 'busy message kept for real aborts');
assert_true(str_contains($js, 'if (body && isTimeoutError(err))'), 'timeouts are not remapped to busy');
assert_true(str_contains($js, 'opts.patch && !opts.force && homePollBlocked()'), 'force patch bypasses quiet window');
assert_true(str_contains($js, 'isHomeCommandSoftFailure(err)'), 'toggle uses soft failure path');
assert_true(str_contains($agent, 'Hue On/Off assume applied after timeout'), 'agent assumes Hue On/Off on timeout');
assert_true(str_contains($agent, 'AGENT_VERSION = 203'), 'Matter agent v197');
assert_true(str_contains($client, 'MIN_VERSION = 203'), 'PHP min agent 198');
assert_true(str_contains($change, '## [5.0.221]'), 'changelog 5.0.215');

echo "ok: Home command soft-fail keeps live state\n";

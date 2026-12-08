<?php

declare(strict_types=1);

require __DIR__ . '/../src/YarboHome.php';
require __DIR__ . '/../src/YarboHub.php';
require __DIR__ . '/../src/YarboUnifi.php';
require __DIR__ . '/../src/YarboMatterFabric.php';

function assert_true(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, $msg . "\n");
        exit(1);
    }
}

$homePhp = file_get_contents(__DIR__ . '/../src/YarboHome.php');
$client = file_get_contents(__DIR__ . '/../src/YarboMatterAgentClient.php');
$change = file_get_contents(__DIR__ . '/../CHANGELOG.md');
$js = file_get_contents(__DIR__ . '/../public/assets/app.js');
$agent = file_get_contents(__DIR__ . '/../scripts/matter_agent.py');

assert_true(str_contains($agent, 'AGENT_VERSION = 200'), 'Matter agent v199');
assert_true(str_contains($client, 'MIN_VERSION = 200'), 'PHP min agent 199');
assert_true(str_contains($change, '## [5.0.218]'), 'changelog 5.0.216');
assert_true(str_contains($js, '${hiddenN} hidden'), 'status shows hidden count');
assert_true(str_contains($homePhp, 'unionDeviceLists($remembered, $fromDisk)'), 'disk rebuild unions remembered');

$base = [];
for ($ep = 1; $ep <= 20; $ep++) {
    $base[] = [
        'id' => '13:' . $ep,
        'name' => 'Light ' . $ep,
        'node_id' => 13,
        'endpoint' => $ep,
        'kind' => 'light',
        'bridge' => true,
        'product' => 'Hue Bridge',
    ];
}
$thin = array_slice($base, 0, 10);
$kept = Yarbo\YarboHome::replaceHueNodeDevices($base, $thin, [13 => true]);
$keptIds = array_column($kept, 'id');
assert_true(count($keptIds) === 20, 'thin Hue interview keeps previous endpoints: ' . json_encode($keptIds));
assert_true(in_array('13:20', $keptIds, true), 'kept high endpoint from previous');

$full = [];
for ($ep = 100; $ep <= 119; $ep++) {
    $full[] = [
        'id' => '13:' . $ep,
        'name' => 'Light ' . ($ep - 99),
        'node_id' => 13,
        'endpoint' => $ep,
        'kind' => 'light',
        'bridge' => true,
        'product' => 'Hue Bridge',
        'has_on_off' => true,
    ];
}
$replaced = Yarbo\YarboHome::replaceHueNodeDevices($base, $full, [13 => true]);
$replacedIds = array_column($replaced, 'id');
assert_true(!in_array('13:1', $replacedIds, true), 'full interview still drops old Hue ids');
assert_true(in_array('13:100', $replacedIds, true), 'full interview keeps remapped ids');
assert_true(count($replacedIds) === 20, 'full interview size matches incoming');

echo "ok: Home device count sticks across thin Hue interviews\n";

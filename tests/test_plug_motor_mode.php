<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboHome;
use Yarbo\YarboHomeAutomations;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$root = sys_get_temp_dir() . '/yarbo-motor-mode-' . bin2hex(random_bytes(3));
mkdir($root . '/data', 0775, true);
$plugId = '12:1';
file_put_contents($root . '/data/home.json', json_encode([
    'hidden' => [],
    'last_devices' => [[
        'id' => $plugId,
        'name' => 'Compressor',
        'kind' => 'plug',
        'on' => true,
        'power_w' => 450.0,
        'available' => true,
    ]],
    'motor_mode_w' => [],
], JSON_UNESCAPED_SLASHES));
file_put_contents($root . '/data/home-nodes-cache.json', json_encode([
    'v' => 5,
    'devices' => [[
        'id' => $plugId,
        'name' => 'Compressor',
        'kind' => 'plug',
        'on' => true,
        'power_w' => 450.0,
        'available' => true,
    ]],
], JSON_UNESCAPED_SLASHES));

$home = new YarboHome($root);
assert_true($home->motorModeWatts($plugId) === 0, 'default motor mode off');
assert_true($home->plugReportsPowerMetrics($plugId), 'metering plug reports watts');
assert_true($home->setMotorMode($plugId, 200), 'enable motor mode');
assert_true($home->motorModeWatts($plugId) === 200, 'stores watts');
assert_true(!$home->setMotorMode('unifi:relay:1:0', 100), 'rejects UniFi ids');

$plainId = '13:1';
file_put_contents($root . '/data/home-nodes-cache.json', json_encode([
    'v' => 5,
    'devices' => [
        [
            'id' => $plugId,
            'name' => 'Compressor',
            'kind' => 'plug',
            'on' => true,
            'power_w' => 450.0,
            'available' => true,
        ],
        [
            'id' => $plainId,
            'name' => 'Lamp',
            'kind' => 'plug',
            'on' => true,
            'available' => true,
        ],
    ],
], JSON_UNESCAPED_SLASHES));
$homeGate = new YarboHome($root);
assert_true(!$homeGate->plugReportsPowerMetrics($plainId), 'plain plug has no watts');
assert_true(!$homeGate->setMotorMode($plainId, 100), 'rejects motor mode without watts');
assert_true($homeGate->setMotorMode($plainId, 0), 'clear motor mode always allowed');

assert_true($home->motorModeShouldDeferOff($plugId, 'off', 'plug'), 'defers off while drawing');
assert_true(!$home->motorModeShouldDeferOff($plugId, 'on', 'plug'), 'on never deferred');
assert_true(
    YarboHome::effectiveMotorWatts(['power_w' => 1099.9, 'voltage_v' => 230.0, 'current_a' => 0.0]) === 0.0,
    '0 A clears a sticky high watt reading'
);
assert_true(
    YarboHome::effectiveMotorWatts(['power_w' => 450.0, 'current_a' => 2.0]) === 450.0,
    'real draw keeps watts'
);

$home->scheduleMotorPendingOff($plugId);
assert_true($home->hasMotorPendingOff($plugId), 'pending off scheduled');
assert_true(is_file($home->motorPendingPath()), 'pending state file');

// Still high — flush keeps the queue.
assert_true($home->flushMotorPendingOff() === [], 'flush waits while high');
assert_true($home->hasMotorPendingOff($plugId), 'still pending while high');

// Drop load below limit — first flush only starts the low timer (no Off yet).
file_put_contents($root . '/data/home-nodes-cache.json', json_encode([
    'v' => 5,
    'devices' => [[
        'id' => $plugId,
        'name' => 'Compressor',
        'kind' => 'plug',
        'on' => true,
        'power_w' => 50.0,
        'available' => true,
    ]],
], JSON_UNESCAPED_SLASHES));
$homeLow = new YarboHome($root);
assert_true(!$homeLow->motorModeShouldDeferOff($plugId, 'off', 'plug'), 'allows immediate off under limit');
assert_true($homeLow->flushMotorPendingOff() === [], 'first low sample only starts below_since');
assert_true($homeLow->hasMotorPendingOff($plugId), 'still pending during low debounce');
$pendingRaw = json_decode((string) file_get_contents($homeLow->motorPendingPath()), true);
$belowSince = (int) ($pendingRaw['pending'][$plugId]['below_since'] ?? 0);
assert_true($belowSince > 0, 'records below_since on first low sample');
// Pretend the low reading has been sustained — flush may attempt Off (agent missing → may fail).
$pendingRaw['pending'][$plugId]['below_since'] = time() - YarboHome::MOTOR_PENDING_LOW_S - 1;
file_put_contents($homeLow->motorPendingPath(), json_encode($pendingRaw, JSON_UNESCAPED_SLASHES) . "\n");
$homeLow->flushMotorPendingOff();

$auto = new YarboHomeAutomations($root);
$norm = (new ReflectionClass($auto))->getMethod('normalizeThreshold');
$norm->setAccessible(true);
$thresh = $norm->invoke($auto, [
    'type' => 'threshold',
    'id' => $plugId,
    'metric' => 'power',
    'op' => 'above',
    'value' => 100,
]);
assert_true(is_array($thresh) && ($thresh['metric'] ?? '') === 'power', 'normalizes power threshold');
assert_true(YarboHomeAutomations::thresholdUnit('power') === 'W', 'power unit is W');
assert_true(YarboHomeAutomations::thresholdUnit('voltage') === 'V', 'voltage unit');
assert_true(YarboHomeAutomations::thresholdUnit('current') === 'A', 'current unit');

$api = (string) file_get_contents(__DIR__ . '/../public/api/home.php');
$js = (string) file_get_contents(__DIR__ . '/../public/assets/app.js');
$agent = (string) file_get_contents(__DIR__ . '/../scripts/matter_agent.py');
$homePhp = (string) file_get_contents(__DIR__ . '/../src/YarboHome.php');
$change = (string) file_get_contents(__DIR__ . '/../CHANGELOG.md');
assert_true(str_contains($api, "'motor_mode'"), 'API motor_mode');
assert_true(str_contains($api, 'flushMotorPendingOff'), 'dashboard flushes queued Off');
assert_true(str_contains($js, 'homePlugMotorModeHtml'), 'JS motor mode UI');
assert_true(str_contains($js, 'homePlugHasPowerMetrics'), 'JS hides motor mode without watts');
assert_true(str_contains($js, 'power_above'), 'JS watts above When');
assert_true(str_contains($js, 'voltage_above'), 'JS volts above When');
assert_true(str_contains($js, 'current_above'), 'JS amps above When');
assert_true(str_contains($js, 'homePlugElectricalMetaHtml'), 'JS shows V/A on plug tile');
assert_true(str_contains($js, 'Cancel off'), 'JS cancel queued Off');
assert_true(str_contains($js, 'Off queued'), 'JS keeps an Off queued chip');
assert_true(str_contains($js, 'is-pending-off'), 'JS marks a queued Off');
assert_true(str_contains($js, 'function patchHomePlugMeter'), 'JS repaints watts on refresh');
assert_true(str_contains($agent, 'PLUG_POWER_ON_S = 3.0'), 'agent rereads an on plug every pass');
assert_true(str_contains($agent, 'PLUG_POWER_OFF_S = 20.0'), 'agent rereads an off plug on a slower timer');
assert_true(str_contains($js, "action: 'motor_mode'"), 'JS saves motor mode');
assert_true(str_contains($agent, 'Apple Home Off stays off'), 'Apple Home Off is not turned back on');
assert_true(str_contains($agent, 'attr_key(switch_ep, ON_OFF, ATTR_ON_OFF)'), 'agent rereads plug On/Off');
assert_true(str_contains($agent, 'maybe_motor_pending_off'), 'agent watches queued Off load');
assert_true(str_contains($agent, 'Do not dispatch Off from the meter attribute path'), 'agent does not Off from meter path');
assert_true(str_contains($agent, 'prefer_snapshot'), 'aged sticky meter prefers lower watts');
assert_true(str_contains($agent, 'def effective_motor_watts'), 'agent treats idle amps as low watts');
assert_true(str_contains($agent, 'def reconcile_plug_meter_fields'), 'agent clears sticky watts when amps drop');
assert_true(str_contains($agent, 'AGENT_VERSION = 145'), 'agent v145');
assert_true(str_contains($agent, 'COMMAND_SLOTS = 4'), 'four command slots');
assert_true(str_contains($agent, 'COMMAND_SLOT_WAIT_S = 16.0'), 'commands wait for a free slot');
assert_true(str_contains($agent, 'NODE_COMMAND_WAIT_S = 24.0'), 'commands wait for the Hue Bridge lock');
assert_true(str_contains($agent, 'motor_mode_w'), 'agent reads motor_mode_w');
assert_true(str_contains($homePhp, 'MOTOR_PENDING_LOW_S'), 'Home debounces low watts before Off');
assert_true(str_contains($homePhp, 'agentDeviceStates'), 'flush reads live agent meters');
assert_true(str_contains($change, '## [5.0.141]'), 'changelog 5.0.141');
assert_true(str_contains($change, '## [5.0.137]'), 'changelog 5.0.137');
assert_true(str_contains($agent, 'ATTR_RMS_VOLTAGE'), 'agent reads RMS voltage');
assert_true(str_contains($agent, 'node_electrical_metrics'), 'agent merges sibling electrical endpoint');
assert_true(str_contains($agent, 'def poll_plug_power'), 'agent rereads plug meters');
$overlaid = YarboHome::overlayDeviceStates(
    [[
        'id' => $plugId,
        'kind' => 'plug',
        'on' => true,
        'voltage_v' => 230.0,
    ]],
    [[
        'id' => $plugId,
        'on' => true,
        'power_w' => 840,
        'voltage_v' => 229.4,
        'current_a' => 3.66,
    ]],
    false,
);
$overPlug = $overlaid[0] ?? [];
assert_true(($overPlug['power_w'] ?? null) === 840.0 || ($overPlug['power_w'] ?? null) === 840, 'live watts replace a blank meter');
assert_true(($overPlug['voltage_v'] ?? null) === 229.4, 'live volts replace a stuck voltage');
assert_true(abs((float) ($overPlug['current_a'] ?? 0) - 3.66) < 0.001, 'live amps reach the Home row');
assert_true(str_contains($homePhp, 'scheduleMotorPendingOff'), 'Home queues Off');
assert_true(str_contains($homePhp, 'plugReportsPowerMetrics'), 'Home gates motor mode on watts');
assert_true(str_contains($api, 'needs a plug that reports watts'), 'API rejects motor mode without watts');
assert_true(str_contains($change, '## [4.0.251]'), 'changelog 4.0.251');

echo "ok: plug motor mode + watts automations\n";

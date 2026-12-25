<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Yarbo\YarboHome;
use Yarbo\YarboHomeAutomations;
use Yarbo\YarboHub;
use Yarbo\YarboSensorHistory;
use Yarbo\YarboUnifi;

$projectRoot = dirname(__DIR__, 2);
$hub = new YarboHub($projectRoot);
$home = new YarboHome($projectRoot);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') {
    $getAction = trim((string) ($_GET['action'] ?? ''));
    if ($getAction === 'sensor_history') {
        set_time_limit(12);
        if (!$hub->enabled(YarboHub::MODULE_HOME) && !$hub->enabled(YarboHub::MODULE_UNIFI)) {
            json_response(['ok' => false, 'error' => 'Turn on Home or UniFi in Settings.'], 403);
        }
        $id = trim((string) ($_GET['id'] ?? ''));
        if ($id === '') {
            json_response(['ok' => false, 'error' => 'Pick a sensor'], 400);
        }
        $to = isset($_GET['to']) && is_numeric($_GET['to']) ? (int) $_GET['to'] : time();
        $from = isset($_GET['from']) && is_numeric($_GET['from']) ? (int) $_GET['from'] : ($to - 7 * 86400);
        $bucket = trim((string) ($_GET['bucket'] ?? '30m'));
        json_response((new YarboSensorHistory($projectRoot))->series($id, $from, $to, $bucket));
    }
    set_time_limit(15);
    try {
        (new YarboHomeAutomations($projectRoot))->kickRunner();
    } catch (Throwable) {
    }
    try {
        if ($hub->enabled(YarboHub::MODULE_UNIFI)) {
            (new YarboUnifi($projectRoot))->flushAutoOff();
        }
    } catch (Throwable) {
    }
    try {
        if ($hub->enabled(YarboHub::MODULE_HOME)) {
            $home->flushAutoOff();
            $home->flushMotorPendingOff();
        }
    } catch (Throwable) {
    }
    try {
        json_response($home->dashboard());
    } catch (Throwable $e) {
        // Keep disk-backed TVs / covers so a Matter failure after Add TV does not
        // look like the IP was never saved.
        $devices = [];
        try {
            foreach ((new \Yarbo\YarboHisense($projectRoot))->homeRows() as $tv) {
                if (is_array($tv) && ($tv['id'] ?? '') !== '') {
                    $devices[] = $tv;
                }
            }
        } catch (Throwable) {
        }
        try {
            foreach ((new \Yarbo\YarboTahoma($projectRoot))->homeRows() as $cover) {
                if (is_array($cover) && ($cover['id'] ?? '') !== '') {
                    $devices[] = $cover;
                }
            }
        } catch (Throwable) {
        }
        try {
            foreach ((new \Yarbo\YarboShelly($projectRoot))->homeRows() as $row) {
                if (is_array($row) && ($row['id'] ?? '') !== '') {
                    $devices[] = $row;
                }
            }
        } catch (Throwable) {
        }
        try {
            foreach ((new \Yarbo\YarboHttpSwitch($projectRoot))->homeRows() as $row) {
                if (is_array($row) && ($row['id'] ?? '') !== '') {
                    $devices[] = $row;
                }
            }
        } catch (Throwable) {
        }
        json_response([
            'ok' => false,
            'error' => friendly_error($e),
            'enabled' => true,
            'server' => ['ok' => false, 'error' => friendly_error($e)],
            'devices' => $devices,
            'hidden_devices' => [],
            'rooms' => [],
            'scenes' => [],
            'paper_devices' => [],
            'setup' => ['ok' => false, 'state' => 'failed', 'ready' => false, 'error' => friendly_error($e)],
            'fabric' => [],
        ], 500);
    }
}

$raw = file_get_contents('php://input');
$input = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
if (!is_array($input)) {
    json_response(['ok' => false, 'error' => 'Invalid JSON'], 400);
}

$action = (string) ($input['action'] ?? '');
if ($action === 'sensor_history_sample') {
    if (!$hub->enabled(YarboHub::MODULE_HOME) && !$hub->enabled(YarboHub::MODULE_UNIFI)) {
        json_response(['ok' => false, 'error' => 'Turn on Home or UniFi in Settings.'], 403);
    }
} elseif (!$hub->enabled(YarboHub::MODULE_HOME) && $action !== 'setup') {
    json_response(['ok' => false, 'error' => 'Turn on the Home module in Settings.'], 403);
}

set_time_limit($action === 'commission' || $action === 'scan' ? 150 : ($action === 'setup' ? 12 : ($action === 'room_command' || $action === 'group_command' || $action === 'scene_run' || $action === 'scene_off' ? 180 : ($action === 'command' ? 100 : (in_array($action, ['tv_discover', 'tv_add', 'tv_pin', 'tv_code', 'tv_refresh', 'tahoma_refresh', 'tahoma_save', 'shelly_discover', 'shelly_add', 'shelly_save', 'http_switch_save'], true) ? 120 : 70)))));
ignore_user_abort($action === 'setup' || $action === 'commission_start' || $action === 'commission_status' || $action === 'scan_start' || $action === 'scan_status' || $action === 'recover_runtime' || $action === 'tv_add' || $action === 'tahoma_refresh' || $action === 'tahoma_save' || $action === 'shelly_discover' || $action === 'shelly_add');

try {
    $result = match ($action) {
        'setup' => $home->startSetup(),
        'restore_fabric' => $home->restoreFabricFromSnapshots(),
        'commission' => $home->commission((string) ($input['code'] ?? '')),
        'commission_start' => $home->commissionStart((string) ($input['code'] ?? '')),
        'commission_status' => $home->commissionStatus((string) ($input['job_id'] ?? '')),
        'scan_start' => $home->scanStart(),
        'scan_status' => $home->scanStatus((string) ($input['job_id'] ?? '')),
        'scan' => $home->scanDevices(),
        'recover_runtime' => $home->recoverRuntime(),
        'hue_diag' => $home->hueDiag(),
        'adopt_hue_bridge' => $home->adoptHueBridge(),
        'tv_discover' => (new \Yarbo\YarboHisense($projectRoot))->discover(),
        'tv_add' => (new \Yarbo\YarboHisense($projectRoot))->add((string) ($input['host'] ?? $input['ip'] ?? '')),
        'tv_pin' => (new \Yarbo\YarboHisense($projectRoot))->submitPin(
            (string) ($input['id'] ?? ''),
            (string) ($input['pin'] ?? $input['code'] ?? '')
        ),
        'tv_code' => (new \Yarbo\YarboHisense($projectRoot))->requestCode((string) ($input['id'] ?? '')),
        'tv_refresh' => (new \Yarbo\YarboHisense($projectRoot))->refreshStale(0),
        'tahoma_settings' => (static function () use ($projectRoot): array {
            $settings = (new \Yarbo\YarboTahoma($projectRoot))->publicSettings();

            return ['ok' => true, 'settings' => $settings];
        })(),
        'tahoma_save' => (new \Yarbo\YarboTahoma($projectRoot))->saveSettings($input),
        'tahoma_refresh' => (static function () use ($projectRoot, $input): array {
            $tahoma = new \Yarbo\YarboTahoma($projectRoot);
            // Always persist PIN / host / token first so details can be saved
            // before the switch is online (same idea as Hisense Add TV).
            $saved = $tahoma->saveSettings(array_merge($input, ['enabled' => true]));
            $refresh = $tahoma->refresh();
            if ($refresh['ok'] ?? false) {
                return $refresh;
            }
            $settings = is_array($refresh['settings'] ?? null)
                ? $refresh['settings']
                : (is_array($saved['settings'] ?? null) ? $saved['settings'] : []);
            $hasCreds = !empty($settings['has_token'])
                && (trim((string) ($settings['pin'] ?? '')) !== '' || trim((string) ($settings['host'] ?? '')) !== '');
            if ($hasCreds) {
                return [
                    'ok' => true,
                    'reachable' => false,
                    'count' => (int) ($settings['device_count'] ?? 0),
                    'note' => 'TaHoma details saved. Covers will load when the gateway is online.',
                    'error' => (string) ($refresh['error'] ?? ''),
                    'settings' => $settings,
                ];
            }

            return $refresh;
        })(),
        'shelly_settings' => (static function () use ($projectRoot): array {
            return ['ok' => true, 'settings' => (new \Yarbo\YarboShelly($projectRoot))->publicSettings()];
        })(),
        'shelly_save' => (new \Yarbo\YarboShelly($projectRoot))->saveSettings($input),
        'shelly_discover' => (static function () use ($projectRoot, $input): array {
            $shelly = new \Yarbo\YarboShelly($projectRoot);
            $shelly->saveSettings($input);

            return $shelly->discover();
        })(),
        'shelly_add' => (static function () use ($projectRoot, $input): array {
            $shelly = new \Yarbo\YarboShelly($projectRoot);
            $shelly->saveSettings($input);

            return $shelly->addHost((string) ($input['host'] ?? $input['ip'] ?? ''));
        })(),
        'http_switch_settings' => (new \Yarbo\YarboHttpSwitch($projectRoot))->publicSettings(),
        'http_switch_save' => (new \Yarbo\YarboHttpSwitch($projectRoot))->saveSwitch($input),
        'http_switch_inveo' => \Yarbo\YarboHttpSwitch::inveoUrls((string) ($input['host'] ?? $input['ip'] ?? '')),
        'http_switch_remove' => (static function () use ($projectRoot, $input): array {
            $ok = (new \Yarbo\YarboHttpSwitch($projectRoot))->remove((string) ($input['id'] ?? ''));

            return $ok ? ['ok' => true] : ['ok' => false, 'error' => 'That HTTP switch is not added'];
        })(),
        'forget' => $home->forgetNode((int) ($input['node_id'] ?? 0)),
        'hide' => $home->hideDevice((string) ($input['id'] ?? ''), true),
        'hide_many' => $home->hideDevices(
            is_array($input['ids'] ?? null) ? $input['ids'] : [],
            true
        ),
        'unhide' => $home->hideDevice((string) ($input['id'] ?? ''), false),
        'remove' => $home->removeDevice((string) ($input['id'] ?? ''), (bool) ($input['whole_node'] ?? false)),
        'command' => $home->command($input),
        'auto_off' => (static function () use ($home, $input): array {
            $id = trim((string) ($input['id'] ?? ''));
            $sec = (int) ($input['sec'] ?? $input['auto_off_sec'] ?? 0);
            if ($id === '') {
                return ['ok' => false, 'error' => 'Pick a plug'];
            }
            if (!$home->setAutoOff($id, $sec)) {
                return ['ok' => false, 'error' => 'Auto-off is only for Matter/Hue plugs'];
            }

            return [
                'ok' => true,
                'id' => $id,
                'auto_off_sec' => $home->autoOffSec($id),
                'auto_off_map' => $home->autoOffMap(),
            ];
        })(),
        'motor_mode' => (static function () use ($home, $input): array {
            $id = trim((string) ($input['id'] ?? ''));
            $watts = (int) ($input['watts'] ?? $input['motor_mode_w'] ?? 0);
            if ($id === '') {
                return ['ok' => false, 'error' => 'Pick a plug'];
            }
            if ($watts > 0 && !$home->plugReportsPowerMetrics($id)) {
                return ['ok' => false, 'error' => 'Motor mode needs a plug that reports watts'];
            }
            if (!$home->setMotorMode($id, $watts)) {
                return ['ok' => false, 'error' => 'Motor mode is only for Matter/Hue plugs that report watts'];
            }

            return [
                'ok' => true,
                'id' => $id,
                'motor_mode_w' => $home->motorModeWatts($id),
                'motor_mode_map' => $home->motorModeMap(),
            ];
        })(),
        'rename' => $home->saveMeta(['names' => [$input['id'] ?? '' => $input['name'] ?? '']]),
        'room' => $home->assignDeviceRoom((string) ($input['id'] ?? ''), (string) ($input['room_id'] ?? $input['room'] ?? '')),
        'contact_kind' => $home->assignContactKind((string) ($input['id'] ?? ''), (string) ($input['contact_kind'] ?? $input['kind'] ?? '')),
        'doors_overview' => $home->setDoorOverview((string) ($input['id'] ?? ''), (bool) ($input['show'] ?? false)),
        'room_save' => $home->saveRoom($input),
        'room_delete' => $home->deleteRoom((string) ($input['id'] ?? '')),
        'room_command' => $home->commandRoom($input),
        'group' => $home->assignDeviceGroup((string) ($input['id'] ?? ''), (string) ($input['group_id'] ?? $input['group'] ?? '')),
        'group_save' => $home->saveGroup($input),
        'group_delete' => $home->deleteGroup((string) ($input['id'] ?? '')),
        'group_command' => $home->commandGroup($input),
        'scene_save' => $home->saveScene($input),
        'scene_delete' => $home->deleteScene((string) ($input['id'] ?? '')),
        'scene_run' => $home->toggleScene((string) ($input['id'] ?? '')),
        'scene_off' => $home->stopScene((string) ($input['id'] ?? '')),
        'paper_assign' => $home->assignPaper((string) ($input['tablet_id'] ?? ''), is_array($input['ids'] ?? null) ? $input['ids'] : []),
        'reorder' => $home->reorder($input),
        'backup_export' => $home->exportBackup(),
        'backup_import' => $home->importBackup($input),
        'automation_save' => (new YarboHomeAutomations($projectRoot))->save($input),
        'automation_delete' => (new YarboHomeAutomations($projectRoot))->delete((string) ($input['id'] ?? '')),
        'automation_enable' => (new YarboHomeAutomations($projectRoot))->setEnabled(
            (string) ($input['id'] ?? ''),
            (bool) ($input['enabled'] ?? false)
        ),
        'sensor_history_sample' => (new YarboSensorHistory($projectRoot))->sampleOnce(),
        default => ['ok' => false, 'error' => 'Unknown action'],
    };
} catch (Throwable $e) {
    json_response(['ok' => false, 'error' => friendly_error($e)], 500);
}

if ($action === 'rename') {
    json_response(['ok' => (bool) $result, 'error' => $result ? null : 'Could not save']);
}

json_response(is_array($result) ? $result : ['ok' => false, 'error' => 'Failed']);

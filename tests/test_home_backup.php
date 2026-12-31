<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/YarboHub.php';
require_once __DIR__ . '/../src/YarboUnifi.php';
require_once __DIR__ . '/../src/YarboHome.php';
require_once __DIR__ . '/../src/YarboHomeAutomations.php';

use Yarbo\YarboHome;
use Yarbo\YarboHomeAutomations;
use Yarbo\YarboVestaboard;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

function backupRoot(): string
{
    $root = sys_get_temp_dir() . '/yarbo-home-backup-' . bin2hex(random_bytes(4));
    mkdir($root . '/data', 0775, true);

    return $root;
}

function richHome(): array
{
    return [
        'names' => ['1:1' => 'Kitchen spots', '1:2' => 'Hall lamp'],
        'room_defs' => [
            ['id' => 'r1', 'name' => 'Kitchen'],
            ['id' => 'r2', 'name' => 'Hall'],
            ['id' => 'r3', 'name' => 'Cellar'],
        ],
        'rooms' => ['1:1' => 'r1', '1:2' => 'r2'],
        'group_defs' => [['id' => 'g1', 'name' => 'Spots', 'room_id' => 'r1']],
        'groups' => ['1:1' => 'g1'],
        'scenes' => [
            ['id' => 's1', 'name' => 'Evening', 'actions' => [['id' => '1:1', 'on' => true, 'brightness' => 40]]],
            ['id' => 's2', 'name' => 'Night', 'actions' => [['id' => '1:2', 'on' => false]]],
        ],
        'paper' => ['tab1' => ['1:1', 'scene:s1']],
        'hidden' => [],
        'device_order' => ['1:1', '1:2'],
        'last_devices' => [
            ['id' => '1:1', 'name' => 'Kitchen spots', 'kind' => 'light', 'on' => true],
        ],
    ];
}

function porchRule(): array
{
    return [
        'id' => 'a-porch',
        'name' => 'Front door opens → Porch on',
        'enabled' => true,
        'trigger' => ['type' => 'device', 'id' => 'unifi:hub:door1', 'event' => 'opens'],
        'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'on']],
        'names' => ['unifi:hub:door1' => 'Front door', 'unifi:light:porch' => 'Porch'],
    ];
}

$root = backupRoot();
file_put_contents($root . '/data/home.json', json_encode(richHome(), JSON_UNESCAPED_SLASHES));
$dateCodes = array_fill(0, 3, array_fill(0, 15, 0));
$dateCodes[0][0] = 8;
$dateCodes[0][1] = 5;
file_put_contents($root . '/data/vestaboard-config.json', json_encode([
    'enabled' => true,
    'api_key' => 'secret-key',
    'cloud_token' => 'secret-token',
    'date_messages' => [
        ['date' => '2027-02-01', 'codes' => $dateCodes, 'yearly' => false],
        ['date' => '2026-12-25', 'codes' => $dateCodes, 'yearly' => true],
    ],
], JSON_UNESCAPED_SLASHES));
$home = new YarboHome($root);
$auto = new YarboHomeAutomations($root);
$saved = $auto->save(porchRule());
assert_true(!empty($saved['ok']), 'seed automation: ' . json_encode($saved));

$exported = $home->exportBackup();
assert_true(!empty($exported['ok']), 'export ok');
$backup = $exported['backup'] ?? [];
assert_true(($backup['kind'] ?? '') === YarboHome::BACKUP_KIND, 'export kind');
assert_true(($backup['version'] ?? 0) === YarboHome::BACKUP_VERSION, 'export version');
assert_true(isset($backup['home']['room_defs'][0]['id']), 'export rooms');
assert_true(count($backup['home']['scenes'] ?? []) === 2, 'export scenes');
assert_true(count($backup['automations']['automations'] ?? []) === 1, 'export automations');
assert_true(($exported['summary']['rooms'] ?? 0) === 3, 'summary rooms');
assert_true(($exported['summary']['scenes'] ?? 0) === 2, 'summary scenes');
assert_true(($exported['summary']['automations'] ?? 0) === 1, 'summary automations');
assert_true(($exported['summary']['date_messages'] ?? 0) === 2, 'summary date messages');
assert_true(count($backup['vestaboard_date_messages'] ?? []) === 2, 'export date messages');
assert_true(($backup['vestaboard_date_messages'][0]['date'] ?? '') === '2026-12-25', 'yearly date exported');
assert_true(($backup['vestaboard_date_messages'][1]['yearly'] ?? true) === false, 'one-off date exported');
$exportJson = json_encode($backup);
assert_true(is_string($exportJson) && !str_contains($exportJson, 'secret-key') && !str_contains($exportJson, 'secret-token'), 'backup omits Vestaboard keys');

$wiped = richHome();
$wiped['room_defs'] = [['id' => 'rx', 'name' => 'Other']];
$wiped['rooms'] = [];
$wiped['group_defs'] = [];
$wiped['groups'] = [];
$wiped['scenes'] = [];
$wiped['paper'] = [];
$wiped['names'] = ['1:9' => 'Spare'];
file_put_contents($root . '/data/home.json', json_encode($wiped, JSON_UNESCAPED_SLASHES));
$auto->delete('a-porch');
assert_true($auto->publicList() === [], 'automations cleared before restore');
$board = new YarboVestaboard($root);
assert_true($board->save(['date_messages' => []]), 'date messages cleared before restore');

$roundtrip = $home->importBackup(['action' => 'backup_import', 'backup' => $backup]);
assert_true(!empty($roundtrip['ok']), 'roundtrip: ' . json_encode($roundtrip));
$after = $home->load();
assert_true(count($after['room_defs']) === 3, 'rooms restored');
assert_true(($after['rooms']['1:1'] ?? '') === 'r1', 'assignments restored');
assert_true(count($after['scenes']) === 2, 'scenes restored');
assert_true(($after['names']['1:1'] ?? '') === 'Kitchen spots', 'names restored');
assert_true(($after['paper']['tab1'][1] ?? '') === 'scene:s1', 'HOUSE restored');
$rules = $auto->publicList();
assert_true(count($rules) === 1, 'automations restored');
assert_true(($rules[0]['id'] ?? '') === 'a-porch', 'automation id restored');
$restoredDates = $board->load()['date_messages'];
assert_true(count($restoredDates) === 2, 'date messages restored');
assert_true(($restoredDates[1]['date'] ?? '') === '2027-02-01', 'one-off date restored');
assert_true(($board->load()['api_key'] ?? '') === 'secret-key', 'restore leaves Vestaboard key');

$kept = $board->save(['date_messages' => [
    ['date' => '2027-03-01', 'codes' => $dateCodes, 'yearly' => false],
]]);
assert_true($kept, 'seed a later date message');
$legacy = $backup;
unset($legacy['vestaboard_date_messages']);
$legacyRestore = $home->importBackup(['action' => 'backup_import', 'backup' => $legacy]);
assert_true(!empty($legacyRestore['ok']), 'legacy backup restores');
assert_true(($board->load()['date_messages'][0]['date'] ?? '') === '2027-03-01', 'legacy backup leaves date messages');

$garbage = $home->importBackup(['action' => 'backup_import', 'foo' => 'bar']);
assert_true(($garbage['ok'] ?? true) === false, 'garbage rejected');
assert_true(str_contains((string) ($garbage['error'] ?? ''), 'not a Home backup'), 'garbage error');

$keepRooms = $home->load();
$autoOnly = $home->importBackup([
    'action' => 'backup_import',
    'automations' => [
        [
            'id' => 'a-only',
            'enabled' => true,
            'trigger' => ['type' => 'device', 'id' => 'unifi:hub:door1', 'event' => 'closes'],
            'actions' => [['kind' => 'device', 'id' => 'unifi:light:porch', 'command' => 'off']],
        ],
    ],
]);
assert_true(!empty($autoOnly['ok']), 'automations-only: ' . json_encode($autoOnly));
$roomsStay = $home->load();
assert_true(($roomsStay['rooms']['1:1'] ?? '') === ($keepRooms['rooms']['1:1'] ?? ''), 'automations-only keeps rooms');
assert_true(count($roomsStay['scenes']) === count($keepRooms['scenes']), 'automations-only keeps scenes');
$onlyRules = $auto->publicList();
assert_true(count($onlyRules) === 1, 'automations-only replaces rules');
assert_true(($onlyRules[0]['id'] ?? '') === 'a-only', 'automations-only id');

$rawRoot = backupRoot();
file_put_contents($rawRoot . '/data/home.json', json_encode([
    'names' => ['1:9' => 'Spare'],
    'room_defs' => [['id' => 'rx', 'name' => 'Other']],
    'rooms' => [],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [],
    'paper' => [],
    'hidden' => [],
    'device_order' => [],
    'last_devices' => [],
], JSON_UNESCAPED_SLASHES));
$rawHome = new YarboHome($rawRoot);
$rawAuto = new YarboHomeAutomations($rawRoot);
$rawAuto->save(porchRule());
$rawResult = $rawHome->importBackup(richHome());
assert_true(!empty($rawResult['ok']), 'raw home.json: ' . json_encode($rawResult));
$rawAfter = $rawHome->load();
assert_true(($rawAfter['rooms']['1:1'] ?? '') === 'r1', 'raw home.json restores rooms');
assert_true(count($rawAfter['scenes']) === 2, 'raw home.json restores scenes');
assert_true(count($rawAuto->publicList()) === 1, 'raw home.json keeps automations');
assert_true(($rawAuto->publicList()[0]['id'] ?? '') === 'a-porch', 'raw home.json does not wipe automations');

$wrapped = YarboHome::normalizeBackupPayload([
    'ok' => true,
    'backup' => [
        'kind' => YarboHome::BACKUP_KIND,
        'home' => ['room_defs' => [['id' => 'r1', 'name' => 'Kitchen']], 'scenes' => []],
        'automations' => ['automations' => [porchRule()]],
    ],
]);
assert_true(($wrapped['kind'] ?? '') === YarboHome::BACKUP_KIND, 'unwrap nested backup');
assert_true(isset($wrapped['home']['room_defs'][0]), 'unwrap home');
assert_true(isset($wrapped['automations']['automations'][0]), 'unwrap automations');

assert_true(YarboHome::isMatterNodeEndpointId('13:142'), 'Hue endpoint is Matter id');
assert_true(YarboHome::isMatterNodeEndpointId('86:1'), 'IKEA window is Matter id');
assert_true(!YarboHome::isMatterNodeEndpointId('unifi:sensor:6949ca5b00707403e401748e'), 'UniFi sensor not Matter id');
assert_true(YarboHome::isStableBackupDeviceId('unifi:door:b46d4522-4065-47c1-89f6-2b38eb8bae1a'), 'UniFi door stable');
assert_true(!YarboHome::isStableBackupDeviceId('13:152'), 'Hue light not stable');

// Existing yarbo-home-backup shape (same kind/version as a downloaded file).
$mixedRoot = backupRoot();
file_put_contents($mixedRoot . '/data/home.json', json_encode([
    'names' => [],
    'room_defs' => [],
    'rooms' => [],
    'group_defs' => [],
    'groups' => [],
    'scenes' => [],
    'paper' => [],
    'hidden' => [],
    'device_order' => [],
    'last_devices' => [],
], JSON_UNESCAPED_SLASHES));
$mixedHome = new YarboHome($mixedRoot);
$mixedAuto = new YarboHomeAutomations($mixedRoot);
$existingStyle = [
    'kind' => YarboHome::BACKUP_KIND,
    'version' => YarboHome::BACKUP_VERSION,
    'saved_at' => '2026-12-07T20:15:16+00:00',
    'home' => [
        'names' => [
            '13:152' => 'Bookcase',
            '86:1' => 'Window',
            'unifi:sensor:6949ca5b00707403e401748e' => 'Kitchen Window',
            'unifi:door:b46d4522-4065-47c1-89f6-2b38eb8bae1a' => 'Utility',
        ],
        'room_defs' => [
            ['id' => 'r8207a4', 'name' => 'Kitchen'],
            ['id' => 'r16c91d', 'name' => 'Workshop'],
        ],
        'rooms' => [
            '13:152' => 'r8207a4',
            '86:1' => 'r16c91d',
            'unifi:sensor:6949ca5b00707403e401748e' => 'r8207a4',
            'unifi:door:b46d4522-4065-47c1-89f6-2b38eb8bae1a' => 'r43e787',
        ],
        'group_defs' => [['id' => 'gdfd242', 'name' => 'Spots', 'room_id' => 'r8207a4']],
        'groups' => ['13:152' => 'gdfd242'],
        'scenes' => [
            [
                'id' => 'd2e3fcc0',
                'name' => 'Living Room',
                'actions' => [
                    ['id' => '13:152', 'on' => true, 'brightness' => 100],
                ],
            ],
            [
                'id' => 'uni-scene',
                'name' => 'Cellar relay',
                'actions' => [
                    ['id' => 'unifi:relay:6aae5b8b023a3303e4028a3e:0', 'on' => true],
                ],
            ],
        ],
        'paper' => [
            '755da2f3' => ['scene:d2e3fcc0', 'scene:uni-scene', 'unifi:relay:6aae5b8b023a3303e4028a3e:0'],
        ],
        'hidden' => ['13:152'],
        'device_order' => [],
        'last_devices' => [
            ['id' => '86:1', 'name' => 'Window', 'kind' => 'sensor'],
            ['id' => 'unifi:sensor:6949ca5b00707403e401748e', 'name' => 'Kitchen Window', 'kind' => 'sensor'],
        ],
    ],
    'automations' => [
        'timezone' => 'Europe/Zurich',
        'automations' => [
            [
                'id' => 'a-matter',
                'name' => 'IKEA press → Living Room',
                'enabled' => true,
                'trigger' => ['type' => 'device', 'id' => '71:1', 'event' => 'press'],
                'triggers' => [['type' => 'device', 'id' => '71:1', 'event' => 'press']],
                'actions' => [['kind' => 'scene', 'id' => 'd2e3fcc0', 'command' => 'run']],
            ],
            [
                'id' => 'a-unifi',
                'name' => 'Utility opens → Cellar relay',
                'enabled' => true,
                'trigger' => [
                    'type' => 'device',
                    'id' => 'unifi:door:b46d4522-4065-47c1-89f6-2b38eb8bae1a',
                    'event' => 'opens',
                ],
                'triggers' => [[
                    'type' => 'device',
                    'id' => 'unifi:door:b46d4522-4065-47c1-89f6-2b38eb8bae1a',
                    'event' => 'opens',
                ]],
                'actions' => [[
                    'kind' => 'device',
                    'id' => 'unifi:relay:6aae5b8b023a3303e4028a3e:0',
                    'command' => 'on',
                ]],
            ],
            [
                'id' => 'a-mixed',
                'name' => 'Kitchen Window motion → Bookcase + cooker',
                'enabled' => true,
                'trigger' => [
                    'type' => 'device',
                    'id' => 'unifi:sensor:6949ca5b00707403e401748e',
                    'event' => 'motion',
                ],
                'triggers' => [[
                    'type' => 'device',
                    'id' => 'unifi:sensor:6949ca5b00707403e401748e',
                    'event' => 'motion',
                ]],
                'actions' => [
                    ['kind' => 'device', 'id' => '13:152', 'command' => 'on'],
                    ['kind' => 'device', 'id' => 'unifi:relay:6aae5b8b023a3303e4028a3e:0', 'command' => 'on'],
                ],
            ],
        ],
    ],
];
$stableImport = $mixedHome->importBackup([
    'action' => 'backup_import',
    'backup' => $existingStyle,
    'stable_ids_only' => true,
]);
assert_true(!empty($stableImport['ok']), 'stable import: ' . json_encode($stableImport));
assert_true(!empty($stableImport['stable_ids_only']), 'stable flag echoed');
$stableAfter = $mixedHome->load();
assert_true(count($stableAfter['room_defs']) === 2, 'stable keeps room defs');
assert_true(!isset($stableAfter['rooms']['13:152']), 'stable drops Hue room assign');
assert_true(!isset($stableAfter['rooms']['86:1']), 'stable drops IKEA room assign');
assert_true(($stableAfter['rooms']['unifi:sensor:6949ca5b00707403e401748e'] ?? '') === 'r8207a4', 'stable keeps UniFi room');
assert_true(($stableAfter['names']['unifi:door:b46d4522-4065-47c1-89f6-2b38eb8bae1a'] ?? '') === 'Utility', 'stable keeps UniFi name');
assert_true(!isset($stableAfter['names']['13:152']), 'stable drops Hue name');
assert_true(count($stableAfter['scenes']) === 1, 'stable keeps UniFi-only scene');
assert_true(($stableAfter['scenes'][0]['id'] ?? '') === 'uni-scene', 'stable scene id');
assert_true(($stableAfter['paper']['755da2f3'] ?? []) === ['scene:uni-scene', 'unifi:relay:6aae5b8b023a3303e4028a3e:0'], 'stable paper slots');
// last_devices never stores UniFi (live API); stable mode must not leave Matter ghosts there.
foreach ($stableAfter['last_devices'] as $row) {
    $lid = (string) ($row['id'] ?? '');
    assert_true($lid === '' || !YarboHome::isMatterNodeEndpointId($lid), 'stable last_devices has no Matter id: ' . $lid);
}
assert_true(!in_array('86:1', array_map(static fn ($r) => (string) ($r['id'] ?? ''), $stableAfter['last_devices']), true), 'stable dropped IKEA last_devices');
$stableRules = $mixedAuto->publicList();
$stableIds = array_map(static fn ($r) => (string) ($r['id'] ?? ''), $stableRules);
assert_true(!in_array('a-matter', $stableIds, true), 'stable drops Matter-only automation');
assert_true(in_array('a-unifi', $stableIds, true), 'stable keeps UniFi automation');
assert_true(in_array('a-mixed', $stableIds, true), 'stable keeps mixed automation');
$mixedRule = null;
foreach ($stableRules as $r) {
    if (($r['id'] ?? '') === 'a-mixed') {
        $mixedRule = $r;
        break;
    }
}
assert_true($mixedRule !== null, 'mixed rule present');
assert_true(count($mixedRule['actions'] ?? []) === 1, 'mixed rule drops Matter Then');
assert_true(($mixedRule['actions'][0]['id'] ?? '') === 'unifi:relay:6aae5b8b023a3303e4028a3e:0', 'mixed rule keeps UniFi Then');

$js = (string) file_get_contents(__DIR__ . '/../public/assets/app.js');
$html = (string) file_get_contents(__DIR__ . '/../public/index.php');
$api = (string) file_get_contents(__DIR__ . '/../public/api/home.php');
$change = (string) file_get_contents(__DIR__ . '/../CHANGELOG.md');
$docs = (string) file_get_contents(__DIR__ . '/../docs/home.md');
assert_true(str_contains($js, 'function downloadHomeBackup'), 'downloadHomeBackup exists');
assert_true(str_contains($js, 'function restoreHomeBackupFromInput'), 'restoreHomeBackupFromInput exists');
assert_true(str_contains($js, 'stable_ids_only'), 'JS sends stable_ids_only');
assert_true(str_contains($js, 'home-backup-restore-stable'), 'JS binds stable restore');
assert_true(str_contains($js, 'backup_export'), 'JS calls backup_export');
assert_true(str_contains($js, 'backup_import'), 'JS calls backup_import');
assert_true(str_contains($html, 'id="home-backup-download"'), 'Download backup button');
assert_true(str_contains($html, 'id="home-backup-restore"'), 'Restore from file button');
assert_true(str_contains($html, 'id="home-backup-restore-stable"'), 'Restore stable IDs only button');
assert_true(str_contains($api, "'backup_export'"), 'API export action');
assert_true(str_contains($api, "'backup_import'"), 'API import action');
assert_true(str_contains($change, '## [4.0.134]'), 'changelog 4.0.134');
assert_true(str_contains($change, '## [5.0.224]'), 'changelog 5.0.224');
assert_true(str_contains($docs, 'Download backup'), 'docs mention Download backup');
assert_true(str_contains($docs, 'Restore stable IDs only'), 'docs mention stable restore');
assert_true(str_contains($docs, 'Vestaboard date messages'), 'docs mention date messages in backup');
assert_true(str_contains($change, '## [5.0.283]'), 'changelog 5.0.283');

echo "test_home_backup.php ok\n";

<?php

declare(strict_types=1);

namespace Yarbo;

final class YarboHome
{
    public const KIND_LIGHT = 'light';
    public const PULSE_COUNT_MIN = 1;
    public const PULSE_COUNT_MAX = 10;
    public const PULSE_COUNT_DEFAULT = 3;
    public const PULSE_HEX_DEFAULT = '#ff3b30';
    /** On and off each hold this long so the flash is visible on Hue. */
    public const PULSE_DWELL_US = 650000;
    /** Max Matter/Hue commands in flight per wave chunk (≈100 lights must not stampede). */
    public const PULSE_CONCURRENCY = 12;
    /** Pause between chunks so the bridge can breathe. */
    public const PULSE_CHUNK_GAP_US = 30000;
    public const KIND_PLUG = 'plug';
    public const KIND_SWITCH = 'switch';
    public const KIND_BUTTON = 'button';
    public const KIND_TV = 'tv';
    public const KIND_HEATER = 'heater';
    public const KIND_VACUUM = 'vacuum';
    public const KIND_COVER = 'cover';
    public const KIND_SCENE = 'scene';
    public const CONTACT_DOOR = 'door';
    public const CONTACT_WINDOW = 'window';
    public const PAPER_MAX = 12;
    public const PAPER_ACCESS_MAX = 96;
    public const PAPER_HEAT_MAX = 12;
    /** Compact JSON names: long enough to fill a 480px PaperMono HOUSE row. */
    public const PAPER_NAME_MAX = 40;
    public const PAPER_ROBOT_AREA_MAX = 8;
    /** Seconds draw must stay below the motor-mode limit before a queued Off fires. */
    public const MOTOR_PENDING_LOW_S = 2;
    /** Warm night / cool midday for Time of day (Apple Adaptive Lighting-style). */
    public const ADAPTIVE_NIGHT_K = 2200;
    public const ADAPTIVE_SUNRISE_K = 3000;
    public const ADAPTIVE_NOON_K = 5000;
    public const ADAPTIVE_SUNSET_K = 2700;
    public const ADAPTIVE_STEP_K = 50;
    public const ADAPTIVE_MIN_INTERVAL_SEC = 60;
    public const BACKUP_KIND = 'yarbo-home-backup';
    public const BACKUP_VERSION = 1;

    /** Set when load() puts rooms/scenes back from a backup. */
    private string $restoredHomeFrom = '';

    /** @var array<string, mixed>|null */
    private ?array $loadedStore = null;

    private int $loadedMtime = -1;

    private int $loadedSize = -1;

    /** @var resource|null Exclusive flock for home.json mutations (shared with Matter agent). */
    private $storeLockFh = null;

    private int $storeLockDepth = 0;

    /** @var array{via: string, name: string}|null */
    private ?array $commandTrigger = null;

    /**
     * One Matter states() snapshot per YarboHome instance so PaperMono compact
     * (HOUSE + vacuums + ACCESS + HEAT) does not wait 2.5s four times.
     *
     * @var array{ok: bool, error: string, devices: list<array<string, mixed>>, fabric: array<string, mixed>}|null
     */
    private ?array $devicesLiveCache = null;

    /**
     * Agent version / Hue Bridge health from the last states() call.
     *
     * @var array{version?: int, runtime?: string, hue_bridge?: array<string, mixed>|null}|null
     */
    private ?array $matterAgentMeta = null;

    public function __construct(private readonly string $projectRoot)
    {
    }

    public function storePath(): string
    {
        return $this->projectRoot . '/data/home.json';
    }

    public function storeLockPath(): string
    {
        return $this->storePath() . '.lock';
    }

    /**
     * Run a home.json read-modify-write under the lock shared with matter_agent.
     * Forces a fresh load so rematch cannot clobber a just-saved room/name.
     *
     * @template T
     * @param callable(array<string, mixed> &$store): T $mutator
     * @return T
     */
    private function withStoreLock(callable $mutator): mixed
    {
        $this->acquireStoreLock();
        try {
            $this->forgetLoadedStore();
            $store = $this->load();
            // Mutators take &$store so room/name edits persist into write().
            $result = $mutator($store);
            if ($result !== false) {
                if (!$this->write($store)) {
                    return false;
                }
            }

            return $result;
        } finally {
            $this->releaseStoreLock();
        }
    }

    private function forgetLoadedStore(): void
    {
        $this->loadedStore = null;
        $this->loadedMtime = -1;
        $this->loadedSize = -1;
    }

    private function acquireStoreLock(): void
    {
        if ($this->storeLockDepth > 0) {
            $this->storeLockDepth++;

            return;
        }
        $path = $this->storeLockPath();
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        $fh = @fopen($path, 'c+');
        if ($fh === false) {
            return;
        }
        $deadline = microtime(true) + 8.0;
        while (!@flock($fh, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $deadline) {
                fclose($fh);

                return;
            }
            usleep(50000);
        }
        $this->storeLockFh = $fh;
        $this->storeLockDepth = 1;
    }

    private function releaseStoreLock(): void
    {
        if ($this->storeLockDepth <= 0) {
            return;
        }
        $this->storeLockDepth--;
        if ($this->storeLockDepth > 0) {
            return;
        }
        if (is_resource($this->storeLockFh)) {
            @flock($this->storeLockFh, LOCK_UN);
            @fclose($this->storeLockFh);
        }
        $this->storeLockFh = null;
    }

    /**
     * @return array{
     *   names: array<string, string>,
     *   room_defs: list<array{id: string, name: string}>,
     *   rooms: array<string, string>,
     *   group_defs: list<array{id: string, name: string, room_id: string}>,
     *   groups: array<string, string>,
     *   scenes: list<array<string, mixed>>,
     *   paper: array<string, list<string>>,
     *   hidden: list<string>,
     *   device_order: list<string>
     * }
     */
    public function load(): array
    {
        $path = $this->storePath();
        $stat = is_file($path) ? @stat($path) : false;
        $mtime = is_array($stat) ? (int) $stat['mtime'] : 0;
        $size = is_array($stat) ? (int) $stat['size'] : 0;
        if ($this->loadedStore !== null && $mtime === $this->loadedMtime && $size === $this->loadedSize) {
            return $this->loadedStore;
        }
        $defaults = [
            'names' => [],
            'room_defs' => [],
            'rooms' => [],
            'group_defs' => [],
            'groups' => [],
            'scenes' => [],
            'paper' => [],
            'hidden' => [],
            'hidden_keys' => [],
            // Keys the user explicitly Unhid — auto-hide remotes must not re-hide them.
            'revealed_keys' => [],
            'device_order' => [],
            'active_scene_id' => '',
            'last_devices' => [],
            'last_trigger' => [],
            'open_changed' => [],
            'open_changed_dps_v' => 0,
            'motion_changed' => [],
            'contact_kind' => [],
            'doors_overview_off' => [],
            'doors_section_order' => ['doors', 'windows', 'control'],
            'adaptive' => ['extra' => [], 'paused' => [], 'last' => []],
            'auto_off_sec' => [],
            'motor_mode_w' => [],
        ];
        if (!is_file($path)) {
            $recovered = $this->recoverUserMeta($defaults);
            if ($recovered === null) {
                return $this->rememberLoaded($defaults, 0, 0);
            }
            $this->writeRaw($recovered);
            return $recovered;
        }
        $raw = file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            if (is_string($raw) && trim($raw) !== '') {
                @file_put_contents($this->storePath() . '.corrupt', $raw);
            }
            $recovered = $this->recoverUserMeta($defaults);
            if ($recovered === null) {
                return $this->rememberLoaded($defaults, $mtime, $size);
            }
            $this->writeRaw($recovered);
            return $recovered;
        }
        $names = [];
        foreach (is_array($decoded['names'] ?? null) ? $decoded['names'] : [] as $id => $name) {
            $id = trim((string) $id);
            $name = YarboHub::normalizeDisplayName((string) $name, 48);
            if ($id !== '' && $name !== '') {
                $names[$id] = $name;
            }
        }
        $roomDefs = [];
        $defIds = [];
        foreach (is_array($decoded['room_defs'] ?? null) ? $decoded['room_defs'] : [] as $def) {
            if (!is_array($def)) {
                continue;
            }
            $id = trim((string) ($def['id'] ?? ''));
            $name = YarboHub::normalizeDisplayName((string) ($def['name'] ?? ''), 32);
            if ($id === '' || $name === '' || isset($defIds[$id])) {
                continue;
            }
            $roomDefs[] = ['id' => $id, 'name' => $name];
            $defIds[$id] = true;
        }
        $rooms = [];
        $migrated = false;
        foreach (is_array($decoded['rooms'] ?? null) ? $decoded['rooms'] : [] as $deviceId => $value) {
            $deviceId = trim((string) $deviceId);
            $value = trim((string) $value);
            if ($deviceId === '' || $value === '') {
                continue;
            }
            if (isset($defIds[$value])) {
                $rooms[$deviceId] = $value;
                continue;
            }
            $name = YarboHub::normalizeDisplayName($value, 32);
            if ($name === '') {
                continue;
            }
            $matchId = null;
            foreach ($roomDefs as $def) {
                if (strcasecmp($def['name'], $name) === 0) {
                    $matchId = $def['id'];
                    break;
                }
            }
            if ($matchId === null) {
                $matchId = 'r' . bin2hex(random_bytes(3));
                $roomDefs[] = ['id' => $matchId, 'name' => $name];
                $defIds[$matchId] = true;
                $migrated = true;
            }
            $rooms[$deviceId] = $matchId;
        }
        $scenes = [];
        foreach (is_array($decoded['scenes'] ?? null) ? $decoded['scenes'] : [] as $scene) {
            if (is_array($scene)) {
                $normalized = $this->normalizeScene($scene);
                if ($normalized !== null) {
                    $scenes[] = $normalized;
                }
            }
        }
        $paper = [];
        foreach (is_array($decoded['paper'] ?? null) ? $decoded['paper'] : [] as $deviceId => $ids) {
            $deviceId = trim((string) $deviceId);
            if ($deviceId === '' || !is_array($ids)) {
                continue;
            }
            $paper[$deviceId] = $this->normalizeIdList($ids);
        }
        $hidden = $this->normalizeIdList(is_array($decoded['hidden'] ?? null) ? $decoded['hidden'] : []);
        $hiddenKeys = $this->normalizeHiddenKeys(is_array($decoded['hidden_keys'] ?? null) ? $decoded['hidden_keys'] : []);
        $revealedKeys = $this->normalizeHiddenKeys(is_array($decoded['revealed_keys'] ?? null) ? $decoded['revealed_keys'] : []);
        $groupDefs = [];
        $groupIds = [];
        foreach (is_array($decoded['group_defs'] ?? null) ? $decoded['group_defs'] : [] as $def) {
            if (!is_array($def)) {
                continue;
            }
            $id = trim((string) ($def['id'] ?? ''));
            $name = YarboHub::normalizeDisplayName((string) ($def['name'] ?? ''), 32);
            $roomId = trim((string) ($def['room_id'] ?? ''));
            if ($id === '' || $name === '' || $roomId === '' || !isset($defIds[$roomId]) || isset($groupIds[$id])) {
                continue;
            }
            $groupDefs[] = ['id' => $id, 'name' => $name, 'room_id' => $roomId];
            $groupIds[$id] = $roomId;
        }
        $groups = [];
        foreach (is_array($decoded['groups'] ?? null) ? $decoded['groups'] : [] as $deviceId => $groupId) {
            $deviceId = trim((string) $deviceId);
            $groupId = trim((string) $groupId);
            if ($deviceId === '' || $groupId === '' || !isset($groupIds[$groupId])) {
                continue;
            }
            $groups[$deviceId] = $groupId;
            $rooms[$deviceId] = $groupIds[$groupId];
        }

        $store = [
            'names' => $names,
            'room_defs' => $roomDefs,
            'rooms' => $rooms,
            'group_defs' => $groupDefs,
            'groups' => $groups,
            'scenes' => $scenes,
            'paper' => $paper,
            'hidden' => $hidden,
            'hidden_keys' => $hiddenKeys,
            'revealed_keys' => $revealedKeys,
            'device_order' => $this->normalizeIdList(is_array($decoded['device_order'] ?? null) ? $decoded['device_order'] : []),
            'active_scene_id' => trim((string) ($decoded['active_scene_id'] ?? '')),
            'last_devices' => $this->normalizeLastDevices(
                is_array($decoded['last_devices'] ?? null) ? $decoded['last_devices'] : []
            ),
            'last_trigger' => $this->normalizeLastTrigger($decoded['last_trigger'] ?? null),
            'open_changed' => $this->normalizeOpenChanged($decoded['open_changed'] ?? null),
            'open_changed_dps_v' => max(0, (int) ($decoded['open_changed_dps_v'] ?? 0)),
            'motion_changed' => $this->normalizeMotionChanged($decoded['motion_changed'] ?? null),
            'contact_kind' => $this->normalizeContactKind($decoded['contact_kind'] ?? null),
            'doors_overview_off' => $this->normalizeIdList(is_array($decoded['doors_overview_off'] ?? null) ? $decoded['doors_overview_off'] : []),
            'doors_section_order' => self::normalizeDoorSectionOrder($decoded['doors_section_order'] ?? null),
            'adaptive' => $this->normalizeAdaptiveState($decoded['adaptive'] ?? null),
            'auto_off_sec' => $this->normalizeAutoOffMap($decoded['auto_off_sec'] ?? null),
            'motor_mode_w' => $this->normalizeMotorModeMap($decoded['motor_mode_w'] ?? null),
        ];
        $recovered = $this->recoverUserMeta($store);
        if ($recovered !== null) {
            $store = $recovered;
            $this->writeRaw($store);
        } elseif ($migrated) {
            $this->write($store);
        } elseif ($store['last_devices'] === []) {
            $cached = $this->readDeviceCache($this->projectRoot . '/data/home-nodes-cache.json');
            if ($cached !== []) {
                $store['last_devices'] = $this->normalizeLastDevices($cached);
                $this->write($store);
            }
        }
        if ($this->storeMetaScore($store) >= 4) {
            $this->snapshotStore($store);
        }

        $saved = is_file($path) ? @stat($path) : false;

        return $this->rememberLoaded(
            $store,
            is_array($saved) ? (int) $saved['mtime'] : $mtime,
            is_array($saved) ? (int) $saved['size'] : $size
        );
    }

    /**
     * @param array<string, mixed> $input
     */
    public function saveMeta(array $input): bool
    {
        $ok = $this->withStoreLock(function (array &$store) use ($input): bool {
            if (isset($input['names']) && is_array($input['names'])) {
                foreach ($input['names'] as $id => $name) {
                    $id = trim((string) $id);
                    $name = YarboHub::normalizeDisplayName((string) $name, 48);
                    if ($id === '') {
                        continue;
                    }
                    if ($name === '') {
                        unset($store['names'][$id]);
                    } else {
                        $store['names'][$id] = $name;
                    }
                }
            }
            if (isset($input['rooms']) && is_array($input['rooms'])) {
                $known = [];
                foreach ($store['room_defs'] as $def) {
                    $known[(string) ($def['id'] ?? '')] = true;
                }
                foreach ($input['rooms'] as $id => $room) {
                    $id = trim((string) $id);
                    $room = trim((string) $room);
                    if ($id === '') {
                        continue;
                    }
                    if ($room === '' || !isset($known[$room])) {
                        unset($store['rooms'][$id]);
                        unset($store['groups'][$id]);
                    } else {
                        $store['rooms'][$id] = $room;
                        $gid = (string) ($store['groups'][$id] ?? '');
                        if ($gid !== '' && ($this->groupRoomId($store, $gid) !== $room)) {
                            unset($store['groups'][$id]);
                        }
                    }
                }
            }
            if (isset($input['contact_kind']) && is_array($input['contact_kind'])) {
                if (!isset($store['contact_kind']) || !is_array($store['contact_kind'])) {
                    $store['contact_kind'] = [];
                }
                foreach ($input['contact_kind'] as $id => $role) {
                    $id = trim((string) $id);
                    if ($id === '') {
                        continue;
                    }
                    $store['contact_kind'][$id] = self::normalizeContactRole($role);
                }
            }

            return true;
        });

        return $ok === true;
    }

    /**
     * Names, rooms, groups, scenes, HOUSE buttons, and automations for a local file.
     *
     * @return array<string, mixed>
     */
    public function exportBackup(): array
    {
        $store = $this->load();
        $backup = [
            'kind' => self::BACKUP_KIND,
            'version' => self::BACKUP_VERSION,
            'saved_at' => gmdate('c'),
            'home' => [
                'names' => $store['names'],
                'room_defs' => $store['room_defs'],
                'rooms' => $store['rooms'],
                'group_defs' => $store['group_defs'],
                'groups' => $store['groups'],
                'scenes' => $store['scenes'],
                'paper' => $store['paper'],
                'hidden' => $store['hidden'],
                'hidden_keys' => $store['hidden_keys'] ?? [],
                'revealed_keys' => $store['revealed_keys'] ?? [],
                'device_order' => $store['device_order'],
                'last_devices' => $store['last_devices'],
                'contact_kind' => $store['contact_kind'] ?? [],
                'doors_overview_off' => $store['doors_overview_off'] ?? [],
                'doors_section_order' => $store['doors_section_order'] ?? ['doors', 'windows', 'control'],
                'auto_off_sec' => $store['auto_off_sec'] ?? [],
                'motor_mode_w' => $store['motor_mode_w'] ?? [],
            ],
            'automations' => (new YarboHomeAutomations($this->projectRoot))->exportStore(),
            // Date, flaps, and yearly repeat only. Vestaboard keys stay in vestaboard-config.json.
            'vestaboard_date_messages' => YarboVestaboard::normalizeDateMessages(
                (new YarboVestaboard($this->projectRoot))->load()['date_messages'] ?? null
            ),
        ];

        return [
            'ok' => true,
            'backup' => $backup,
            'summary' => self::backupSummary($backup),
        ];
    }

    /**
     * Replace rooms/scenes/names/HOUSE and/or automations from a downloaded backup.
     * Matter pairing is not changed.
     *
     * Pass stable_ids_only (or stable_only) to keep UniFi and other fixed ids, and skip
     * Matter node:endpoint ids (13:142, 86:1, …) that change after a new fabric.
     * Works with existing yarbo-home-backup JSON — no new file format.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function importBackup(array $payload): array
    {
        $backup = self::normalizeBackupPayload($payload);
        if ($backup === null) {
            return ['ok' => false, 'error' => 'That file is not a Home backup'];
        }
        $stableOnly = !empty($payload['stable_ids_only'])
            || !empty($payload['stable_only'])
            || !empty($payload['stable_ids']);
        $homeIn = is_array($backup['home'] ?? null) ? $backup['home'] : null;
        $autoIn = is_array($backup['automations'] ?? null) ? $backup['automations'] : null;
        if ($homeIn === [] || $homeIn === null) {
            $homeIn = null;
        }
        if ($autoIn === [] || $autoIn === null) {
            $autoIn = null;
        }
        if ($stableOnly) {
            $filtered = self::filterBackupToStableIds($homeIn, $autoIn);
            $homeIn = $filtered['home'];
            $autoIn = $filtered['automations'];
        }
        if ($homeIn === null && $autoIn === null) {
            return ['ok' => false, 'error' => $stableOnly
                ? 'That backup has no UniFi / stable-id rooms, scenes, or automations'
                : 'That backup has no rooms, scenes, or automations'];
        }
        $current = $this->load();
        if ($homeIn !== null) {
            $this->snapshotStore($current);
            foreach (['names', 'room_defs', 'rooms', 'group_defs', 'groups', 'scenes', 'paper', 'hidden', 'hidden_keys', 'revealed_keys', 'device_order', 'contact_kind', 'doors_overview_off', 'doors_section_order', 'auto_off_sec', 'motor_mode_w'] as $key) {
                if (isset($homeIn[$key]) && is_array($homeIn[$key])) {
                    $current[$key] = match ($key) {
                        'auto_off_sec' => $this->normalizeAutoOffMap($homeIn[$key]),
                        'motor_mode_w' => $this->normalizeMotorModeMap($homeIn[$key]),
                        'doors_overview_off' => $this->normalizeIdList($homeIn[$key]),
                        'hidden' => $this->normalizeIdList($homeIn[$key]),
                        'hidden_keys', 'revealed_keys' => $this->normalizeHiddenKeys($homeIn[$key]),
                        'doors_section_order' => self::normalizeDoorSectionOrder($homeIn[$key]),
                        default => $homeIn[$key],
                    };
                }
            }
            if (array_key_exists('last_devices', $homeIn) && is_array($homeIn['last_devices'])) {
                $remembered = $this->normalizeLastDevices($homeIn['last_devices']);
                // Stable-only may intentionally clear Matter ghosts from last_devices.
                $current['last_devices'] = $remembered;
            }
            if (!$this->writeRaw($current)) {
                return ['ok' => false, 'error' => 'Could not save rooms and scenes'];
            }
        }
        if ($autoIn !== null) {
            $autoResult = (new YarboHomeAutomations($this->projectRoot))->importStore($autoIn);
            if (!($autoResult['ok'] ?? false)) {
                return ['ok' => false, 'error' => (string) ($autoResult['error'] ?? 'Could not save automations')];
            }
        }
        $dateCount = null;
        if (array_key_exists('vestaboard_date_messages', $backup) && is_array($backup['vestaboard_date_messages'])) {
            $board = new YarboVestaboard($this->projectRoot);
            if (!$board->save(['date_messages' => $backup['vestaboard_date_messages']])) {
                return ['ok' => false, 'error' => 'Could not save Vestaboard date messages'];
            }
            $dateCount = count($board->load()['date_messages'] ?? []);
        }
        $fresh = $this->load();
        $summary = [
            'rooms' => count($fresh['room_defs']),
            'named' => count($fresh['names']),
            'assigned' => count($fresh['rooms']),
            'scenes' => count($fresh['scenes']),
            'automations' => count((new YarboHomeAutomations($this->projectRoot))->publicList()),
        ];
        if ($dateCount !== null) {
            $summary['date_messages'] = $dateCount;
        }

        return [
            'ok' => true,
            'stable_ids_only' => $stableOnly,
            'summary' => $summary,
        ];
    }

    /**
     * True for Matter fabric ids (node:endpoint) that get new numbers after re-pair.
     * UniFi and other prefixed ids stay stable across an SD rebuild.
     */
    public static function isMatterNodeEndpointId(string $id): bool
    {
        $id = trim($id);
        if ($id === '' || str_contains($id, '://')) {
            return false;
        }
        // 13:142, 86:1, 71:1 — Hue Bridge children and IKEA Matter endpoints.
        return (bool) preg_match('/^\d+:\d+$/', $id);
    }

    /**
     * Device id that survives a blank Pi + new Matter fabric (no old chip.json).
     */
    public static function isStableBackupDeviceId(string $id): bool
    {
        $id = trim($id);
        if ($id === '') {
            return false;
        }
        if (self::isMatterNodeEndpointId($id)) {
            return false;
        }
        // UniFi cameras/doors/sensors/relays/lights keep the same unifi:… ids.
        if (str_starts_with($id, 'unifi:')) {
            return true;
        }
        // Anything else that is not node:endpoint (future prefixes) — keep.
        // scene:… is handled separately as a paper/automation reference.
        return !str_starts_with($id, 'scene:');
    }

    /**
     * Strip Matter node:endpoint rows from a normalized backup home + automations block.
     * Room definitions stay; assignments/names/scenes/automations only keep stable ids.
     *
     * @param array<string, mixed>|null $home
     * @param array<string, mixed>|null $automations
     * @return array{home: ?array<string, mixed>, automations: ?array<string, mixed>}
     */
    public static function filterBackupToStableIds(?array $home, ?array $automations): array
    {
        $keptSceneIds = [];
        $outHome = null;
        if ($home !== null) {
            $outHome = $home;
            foreach (['names', 'rooms', 'groups', 'contact_kind', 'auto_off_sec', 'motor_mode_w'] as $mapKey) {
                if (!isset($outHome[$mapKey]) || !is_array($outHome[$mapKey])) {
                    continue;
                }
                $filtered = [];
                foreach ($outHome[$mapKey] as $id => $value) {
                    if (self::isStableBackupDeviceId((string) $id)) {
                        $filtered[$id] = $value;
                    }
                }
                $outHome[$mapKey] = $filtered;
            }
            foreach (['hidden', 'device_order', 'doors_overview_off'] as $listKey) {
                if (!isset($outHome[$listKey]) || !is_array($outHome[$listKey])) {
                    continue;
                }
                $outHome[$listKey] = array_values(array_filter(
                    $outHome[$listKey],
                    static fn ($id): bool => self::isStableBackupDeviceId((string) $id)
                ));
            }
            // hidden_keys / revealed_keys are kind|name fingerprints — keep (not Matter ids).
            if (isset($outHome['group_defs']) && is_array($outHome['group_defs'])) {
                $memberGroups = [];
                foreach ($outHome['groups'] ?? [] as $gid) {
                    $gid = (string) $gid;
                    if ($gid !== '') {
                        $memberGroups[$gid] = true;
                    }
                }
                $defs = [];
                foreach ($outHome['group_defs'] as $def) {
                    if (!is_array($def)) {
                        continue;
                    }
                    $gid = (string) ($def['id'] ?? '');
                    if ($gid !== '' && isset($memberGroups[$gid])) {
                        $defs[] = $def;
                    }
                }
                $outHome['group_defs'] = $defs;
            }
            if (isset($outHome['scenes']) && is_array($outHome['scenes'])) {
                $scenes = [];
                foreach ($outHome['scenes'] as $scene) {
                    if (!is_array($scene)) {
                        continue;
                    }
                    $actions = [];
                    foreach (is_array($scene['actions'] ?? null) ? $scene['actions'] : [] as $action) {
                        if (!is_array($action)) {
                            continue;
                        }
                        $aid = trim((string) ($action['id'] ?? ''));
                        if ($aid === '' || !self::isStableBackupDeviceId($aid)) {
                            continue;
                        }
                        $actions[] = $action;
                    }
                    if ($actions === []) {
                        continue;
                    }
                    $scene['actions'] = $actions;
                    $sid = trim((string) ($scene['id'] ?? ''));
                    if ($sid !== '') {
                        $keptSceneIds[$sid] = true;
                    }
                    $scenes[] = $scene;
                }
                $outHome['scenes'] = $scenes;
            } else {
                $keptSceneIds = [];
            }
            if (isset($outHome['paper']) && is_array($outHome['paper'])) {
                $paper = [];
                foreach ($outHome['paper'] as $tablet => $slots) {
                    if (!is_array($slots)) {
                        continue;
                    }
                    $kept = [];
                    foreach ($slots as $slot) {
                        $slot = trim((string) $slot);
                        if ($slot === '') {
                            continue;
                        }
                        if (str_starts_with($slot, 'scene:')) {
                            $sid = substr($slot, strlen('scene:'));
                            if ($sid !== '' && isset($keptSceneIds[$sid])) {
                                $kept[] = $slot;
                            }
                            continue;
                        }
                        if (self::isStableBackupDeviceId($slot)) {
                            $kept[] = $slot;
                        }
                    }
                    $paper[$tablet] = $kept;
                }
                $outHome['paper'] = $paper;
            }
            if (isset($outHome['last_devices']) && is_array($outHome['last_devices'])) {
                $rows = [];
                foreach ($outHome['last_devices'] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $id = trim((string) ($row['id'] ?? ''));
                    if ($id !== '' && self::isStableBackupDeviceId($id)) {
                        $rows[] = $row;
                    }
                }
                $outHome['last_devices'] = $rows;
            }
            // Room defs always kept (layout). Empty home still useful for UniFi assigns.
            $hasUseful = (is_array($outHome['rooms'] ?? null) && $outHome['rooms'] !== [])
                || (is_array($outHome['names'] ?? null) && $outHome['names'] !== [])
                || (is_array($outHome['scenes'] ?? null) && $outHome['scenes'] !== [])
                || (is_array($outHome['room_defs'] ?? null) && $outHome['room_defs'] !== [])
                || (is_array($outHome['last_devices'] ?? null) && $outHome['last_devices'] !== []);
            if (!$hasUseful) {
                $outHome = null;
            }
        }

        $outAuto = null;
        if ($automations !== null) {
            $outAuto = $automations;
            $rulesIn = is_array($outAuto['automations'] ?? null) ? $outAuto['automations'] : [];
            $rulesOut = [];
            foreach ($rulesIn as $rule) {
                if (!is_array($rule)) {
                    continue;
                }
                $filtered = self::filterAutomationRuleToStableIds($rule, $keptSceneIds);
                if ($filtered !== null) {
                    $rulesOut[] = $filtered;
                }
            }
            $outAuto['automations'] = $rulesOut;
            if ($rulesOut === [] && !isset($outAuto['latitude']) && !isset($outAuto['longitude']) && !isset($outAuto['timezone'])) {
                $outAuto = null;
            }
        }

        return ['home' => $outHome, 'automations' => $outAuto];
    }

    /**
     * @param array<string, mixed> $rule
     * @param array<string, true> $keptSceneIds
     * @return array<string, mixed>|null
     */
    public static function filterAutomationRuleToStableIds(array $rule, array $keptSceneIds = []): ?array
    {
        $filterTrigger = static function (array $t) use ($keptSceneIds): ?array {
            $type = strtolower(trim((string) ($t['type'] ?? '')));
            if (in_array($type, ['time', 'sun', 'threshold', 'robot', 'vestaboard_night'], true)) {
                return $t;
            }
            if ($type !== 'device') {
                return null;
            }
            $id = trim((string) ($t['id'] ?? ''));
            if ($id === '' || !self::isStableBackupDeviceId($id)) {
                return null;
            }

            return $t;
        };
        $triggers = [];
        $list = is_array($rule['triggers'] ?? null) ? $rule['triggers'] : [];
        if ($list === [] && is_array($rule['trigger'] ?? null)) {
            $list = [$rule['trigger']];
        }
        foreach ($list as $t) {
            if (!is_array($t)) {
                continue;
            }
            $ok = $filterTrigger($t);
            if ($ok !== null) {
                $triggers[] = $ok;
            }
        }
        if ($triggers === []) {
            return null;
        }
        $rule['triggers'] = $triggers;
        $rule['trigger'] = $triggers[0];

        $conditions = [];
        foreach (is_array($rule['conditions'] ?? null) ? $rule['conditions'] : [] as $cond) {
            if (!is_array($cond)) {
                continue;
            }
            $ctype = strtolower(trim((string) ($cond['type'] ?? '')));
            if (in_array($ctype, ['time_window', 'sun_window'], true)) {
                $conditions[] = $cond;
                continue;
            }
            if ($ctype === 'device') {
                $id = trim((string) ($cond['id'] ?? ''));
                if ($id !== '' && self::isStableBackupDeviceId($id)) {
                    $conditions[] = $cond;
                }
                continue;
            }
            // Unknown / threshold-style conditions without Matter ids — keep.
            if ($ctype !== '' && $ctype !== 'device') {
                $id = trim((string) ($cond['id'] ?? ''));
                if ($id === '' || self::isStableBackupDeviceId($id)) {
                    $conditions[] = $cond;
                }
            }
        }
        $rule['conditions'] = $conditions;

        $actions = [];
        foreach (is_array($rule['actions'] ?? null) ? $rule['actions'] : [] as $action) {
            if (!is_array($action)) {
                continue;
            }
            $kind = strtolower(trim((string) ($action['kind'] ?? 'device')));
            if (in_array($kind, ['yarbo', 'lymow'], true)) {
                $actions[] = $action;
                continue;
            }
            if ($kind === 'scene') {
                $sid = trim((string) ($action['id'] ?? ''));
                if ($sid !== '' && isset($keptSceneIds[$sid])) {
                    $actions[] = $action;
                }
                continue;
            }
            $id = trim((string) ($action['id'] ?? ''));
            if ($id !== '' && self::isStableBackupDeviceId($id)) {
                $actions[] = $action;
            }
        }
        if ($actions === []) {
            return null;
        }
        $rule['actions'] = $actions;

        if (isset($rule['names']) && is_array($rule['names'])) {
            $names = [];
            foreach ($rule['names'] as $id => $label) {
                if (self::isStableBackupDeviceId((string) $id)) {
                    $names[$id] = $label;
                }
            }
            $rule['names'] = $names;
        }

        return $rule;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{kind: string, home: ?array<string, mixed>, automations: ?array<string, mixed>, vestaboard_date_messages?: list<array<string, mixed>>}|null
     */
    public static function normalizeBackupPayload(array $payload): ?array
    {
        $data = $payload;
        for ($i = 0; $i < 3; $i++) {
            if (($data['kind'] ?? '') === self::BACKUP_KIND) {
                break;
            }
            if (isset($data['backup']) && is_array($data['backup'])) {
                $data = $data['backup'];
                continue;
            }
            break;
        }
        $dateMessages = null;
        if (array_key_exists('vestaboard_date_messages', $data) && is_array($data['vestaboard_date_messages'])) {
            $dateMessages = YarboVestaboard::normalizeDateMessages($data['vestaboard_date_messages']);
        }
        $autoWrap = static function (mixed $auto): ?array {
            if (!is_array($auto)) {
                return null;
            }
            if (array_is_list($auto)) {
                return ['automations' => $auto];
            }
            if (isset($auto['automations']) && is_array($auto['automations'])) {
                return $auto;
            }

            return null;
        };
        if (($data['kind'] ?? '') === self::BACKUP_KIND) {
            $home = is_array($data['home'] ?? null) ? $data['home'] : null;
            $auto = $autoWrap($data['automations'] ?? null);

            if ($home === null && $auto === null) {
                return null;
            }
            $out = ['kind' => self::BACKUP_KIND, 'home' => $home, 'automations' => $auto];
            if ($dateMessages !== null) {
                $out['vestaboard_date_messages'] = $dateMessages;
            }

            return $out;
        }
        if (isset($data['room_defs']) || isset($data['scenes']) || isset($data['names']) || isset($data['rooms'])) {
            $out = [
                'kind' => self::BACKUP_KIND,
                'home' => $data,
                'automations' => $autoWrap($data['automations'] ?? null),
            ];
            if ($dateMessages !== null) {
                $out['vestaboard_date_messages'] = $dateMessages;
            }

            return $out;
        }
        if (isset($data['automations']) && is_array($data['automations'])) {
            $out = [
                'kind' => self::BACKUP_KIND,
                'home' => null,
                'automations' => $autoWrap($data),
            ];
            if ($dateMessages !== null) {
                $out['vestaboard_date_messages'] = $dateMessages;
            }

            return $out;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $backup
     * @return array{rooms: int, named: int, assigned: int, scenes: int, automations: int, date_messages: int}
     */
    public static function backupSummary(array $backup): array
    {
        $home = is_array($backup['home'] ?? null) ? $backup['home'] : [];
        $auto = is_array($backup['automations'] ?? null) ? $backup['automations'] : [];
        $rules = is_array($auto['automations'] ?? null) ? $auto['automations'] : [];
        $dates = is_array($backup['vestaboard_date_messages'] ?? null) ? $backup['vestaboard_date_messages'] : [];

        return [
            'rooms' => count(is_array($home['room_defs'] ?? null) ? $home['room_defs'] : []),
            'named' => count(is_array($home['names'] ?? null) ? $home['names'] : []),
            'assigned' => count(is_array($home['rooms'] ?? null) ? $home['rooms'] : []),
            'scenes' => count(is_array($home['scenes'] ?? null) ? $home['scenes'] : []),
            'automations' => count($rules),
            'date_messages' => count($dates),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(): array
    {
        $hub = new YarboHub($this->projectRoot);
        $setup = $this->setupStatus();
        if (!$hub->enabled(YarboHub::MODULE_HOME)) {
            return [
                'ok' => true,
                'enabled' => false,
                'server' => ['ok' => false, 'error' => 'Home module is off'],
                'devices' => [],
                'hidden_devices' => [],
                'rooms' => [],
                'scenes' => [],
                'paper_devices' => [],
                'setup' => $setup,
            ];
        }
        $store = $this->load();
        // Live On/Off comes from the Matter agent when it answers quickly.
        // Device names and rooms still come from disk so a hung agent cannot freeze the panel.
        $live = $this->devicesWithLiveState();
        $live['devices'] = $this->mergeUnifiDevices($live['devices']);
        $live['devices'] = $this->mergeLanDevices($live['devices']);
        $store = $this->adoptLoneHeaterIds($this->load(), $live['devices']);
        $store = $this->adoptSplitClimateIds($store, $live['devices']);
        $store = $this->repairOrphanedHidden($store, $live['devices']);
        $store = $this->purgeMatterBridgeShellNames($store);
        $hidden = array_fill_keys($store['hidden'], true);
        $hiddenKeys = array_fill_keys(
            is_array($store['hidden_keys'] ?? null) ? $store['hidden_keys'] : [],
            true
        );
        $revealedKeys = array_fill_keys(
            is_array($store['revealed_keys'] ?? null) ? $store['revealed_keys'] : [],
            true
        );
        $adaptiveIds = array_fill_keys($this->adaptiveDeviceIds(), true);
        $triggers = is_array($store['last_trigger'] ?? null) ? $store['last_trigger'] : [];
        $devices = [];
        $hiddenDevices = [];
        $seenIds = [];
        $autoHideIds = [];
        $autoHideKeys = [];
        foreach ($live['devices'] as $device) {
            if (!is_array($device)) {
                continue;
            }
            $id = (string) ($device['id'] ?? '');
            if ($id === '' || isset($seenIds[$id]) || self::looksLikeLeftoverHueEndpoint($device)
                || YarboMatterFabric::looksLikeMatterBridgeShell($device)) {
                continue;
            }
            $seenIds[$id] = true;
            $isUnifi = YarboUnifi::isHomeId($id) || ((string) ($device['source'] ?? '')) === YarboUnifi::SOURCE;
            $isLan = self::isLanHomeId($id);
            if (!$isUnifi && !$isLan) {
                $device = YarboMatterFabric::reclassifyRow($device);
            }
            $defaultName = (string) ($device['name'] ?? $id);
            $name = $store['names'][$id] ?? $defaultName;
            // Link Matter saved names["N:1"] = "Homebridge" after commission; filter
            // again on the display name so that forced label cannot resurface as a light.
            if (YarboMatterFabric::looksLikeMatterBridgeShell([
                'name' => $name,
                'default_name' => $defaultName,
                'source' => (string) ($device['source'] ?? ''),
                'product' => (string) ($device['product'] ?? ''),
                'vendor' => (string) ($device['vendor'] ?? ''),
            ])) {
                continue;
            }
            $climateEps = $device['climate_endpoints'] ?? null;
            if (is_array($climateEps) && count($climateEps) > 1) {
                $stem = YarboMatterFabric::climateNameStem((string) $name);
                if ($stem !== '' && $stem !== $name) {
                    $name = $stem;
                }
            }
            $roomId = (string) ($store['rooms'][$id] ?? '');
            if ($roomId === '' && is_array($climateEps) && count($climateEps) > 1) {
                $nid = (int) ($device['node_id'] ?? 0);
                foreach ($climateEps as $ep) {
                    $sib = $nid . ':' . (int) $ep;
                    $sibRoom = trim((string) ($store['rooms'][$sib] ?? ''));
                    if ($sib !== $id && $sibRoom !== '') {
                        $roomId = $sibRoom;
                        break;
                    }
                }
            }
            $roomName = '';
            if ($roomId !== '') {
                foreach ($store['room_defs'] as $def) {
                    if (($def['id'] ?? '') === $roomId) {
                        $roomName = (string) ($def['name'] ?? '');
                        break;
                    }
                }
            }
            $isLight = self::isRoomLight($device);
            $colorable = $isLight && !$isUnifi && (
                (bool) ($device['colorable'] ?? false)
                || (bool) ($device['color_hs'] ?? false)
                || (bool) ($device['color_xy'] ?? false)
            );
            $row = [
                'id' => $id,
                'node_id' => (int) ($device['node_id'] ?? 0),
                'endpoint' => (int) ($device['endpoint'] ?? 0),
                'name' => $name,
                'default_name' => $defaultName,
                'kind' => (string) ($device['kind'] ?? self::KIND_LIGHT),
                'vendor' => (string) ($device['vendor'] ?? ''),
                'product' => (string) ($device['product'] ?? ''),
                'source' => $isUnifi ? YarboUnifi::SOURCE : (string) ($device['source'] ?? ''),
                'bridge' => (bool) ($device['bridge'] ?? false),
                'on' => ((string) ($device['kind'] ?? '')) === 'camera'
                    ? false
                    : YarboMatterFabric::attrBool($device['on'] ?? false),
                'brightness' => $isLight && !$isUnifi && isset($device['brightness']) ? (int) $device['brightness'] : null,
                'dimmable' => $isLight && !$isUnifi && (bool) ($device['dimmable'] ?? false),
                'colorable' => $colorable,
                'color_hs' => !$isUnifi && (bool) ($device['color_hs'] ?? false),
                'color_xy' => !$isUnifi && (bool) ($device['color_xy'] ?? false),
                'color_ct' => !$isUnifi && (bool) ($device['color_ct'] ?? false),
                'color_hex' => $this->normalizeHex((string) ($device['color_hex'] ?? '')),
                'hue' => isset($device['hue']) ? (int) $device['hue'] : null,
                'saturation' => isset($device['saturation']) ? (int) $device['saturation'] : null,
                'color_temp' => isset($device['color_temp']) ? (int) $device['color_temp'] : null,
                'color_temp_min' => isset($device['color_temp_min']) ? (int) $device['color_temp_min'] : null,
                'color_temp_max' => isset($device['color_temp_max']) ? (int) $device['color_temp_max'] : null,
                'available' => (bool) ($device['available'] ?? true),
                'has_on_off' => array_key_exists('has_on_off', $device) ? (bool) $device['has_on_off'] : null,
                'unready' => !$isUnifi && self::looksLikeUnreadyHueLight($device),
                'adaptive' => !$isUnifi && $isLight && isset($adaptiveIds[$id]),
                'room_id' => $roomName !== '' ? $roomId : '',
                'room' => $roomName,
                'group_id' => $this->deviceGroupId($store, $id, $roomId),
                'hidden' => isset($hidden[$id]),
                'status' => (string) ($device['status'] ?? ''),
                'snapshot' => (string) ($device['snapshot'] ?? ''),
                'gate' => (bool) ($device['gate'] ?? false),
                'locked' => array_key_exists('locked', $device) ? (bool) $device['locked'] : null,
            ];
            if (($row['kind'] ?? '') === self::KIND_HEATER) {
                $row['has_thermostat'] = (bool) ($device['has_thermostat'] ?? false)
                    || isset($device['local_temperature'])
                    || isset($device['heating_setpoint']);
                $row['local_temperature'] = self::optionalCelsius($device['local_temperature'] ?? null);
                $row['heating_setpoint'] = self::optionalCelsius($device['heating_setpoint'] ?? null);
                $row['heating_min'] = self::optionalCelsius($device['heating_min'] ?? 5) ?? 5.0;
                $row['heating_max'] = self::optionalCelsius($device['heating_max'] ?? 35) ?? 35.0;
            }
            $matterSensor = !$isUnifi && (
                ($row['kind'] ?? '') === 'sensor'
                || array_key_exists('has_open', $device)
                || array_key_exists('has_motion', $device)
                || isset($device['temperature'])
                || isset($device['humidity'])
            );
            if ($matterSensor && ($row['kind'] ?? '') !== 'sensor'
                && (array_key_exists('has_open', $device) || array_key_exists('has_motion', $device)
                    || isset($device['temperature']) || isset($device['humidity']))) {
                $row['kind'] = 'sensor';
            }
            if ($matterSensor) {
                $temp = self::optionalCelsius($device['temperature'] ?? $device['local_temperature'] ?? null);
                if ($temp !== null) {
                    $row['temperature'] = $temp;
                }
                if (isset($device['humidity']) && is_numeric($device['humidity'])) {
                    $row['humidity'] = round((float) $device['humidity'], 1);
                }
                if (array_key_exists('has_open', $device)) {
                    $row['has_open'] = (bool) $device['has_open'];
                }
                if (array_key_exists('open', $device)) {
                    $row['open'] = (bool) $device['open'];
                }
                if (array_key_exists('has_motion', $device)) {
                    $row['has_motion'] = (bool) $device['has_motion'];
                }
                if (array_key_exists('motion', $device) && $device['motion'] !== null) {
                    $row['motion'] = (bool) $device['motion'];
                }
                if (isset($device['motion_at']) && is_numeric($device['motion_at'])) {
                    $at = (int) $device['motion_at'];
                    if ($at > 0) {
                        $row['motion_at'] = $at;
                    }
                }
                if (array_key_exists('open', $device) && $device['open'] !== null) {
                    $row['on'] = (bool) $device['open'];
                } elseif (array_key_exists('motion', $device) && $device['motion'] !== null) {
                    $row['on'] = (bool) $device['motion'];
                }
                if (isset($device['status']) && is_string($device['status']) && $device['status'] !== '') {
                    $row['status'] = $device['status'];
                } else {
                    $parts = [];
                    if (($row['open'] ?? null) === true) {
                        $parts[] = 'Open';
                    } elseif (($row['open'] ?? null) === false) {
                        $parts[] = 'Closed';
                    }
                    if (($row['motion'] ?? null) === true) {
                        $parts[] = 'Motion';
                    }
                    if (isset($row['temperature'])) {
                        $parts[] = $row['temperature'] . '°';
                    }
                    if (isset($row['humidity'])) {
                        $parts[] = round((float) $row['humidity']) . '% RH';
                    }
                    if ($parts === [] && !empty($row['has_motion']) && ($row['motion'] ?? null) === false) {
                        $parts[] = 'OK';
                    }
                    if ($parts !== []) {
                        $row['status'] = implode(' · ', $parts);
                    }
                }
            }
            if (!$isUnifi && in_array((string) ($row['kind'] ?? ''), [self::KIND_PLUG, 'relay'], true)) {
                if (isset($device['power_w']) && is_numeric($device['power_w'])) {
                    $row['power_w'] = round((float) $device['power_w'], 1);
                }
                if (isset($device['voltage_v']) && is_numeric($device['voltage_v'])) {
                    $row['voltage_v'] = round((float) $device['voltage_v'], 1);
                }
                if (isset($device['current_a']) && is_numeric($device['current_a'])) {
                    $row['current_a'] = round((float) $device['current_a'], 3);
                }
            }
            if (($row['kind'] ?? '') === self::KIND_VACUUM) {
                $row['vacuum_status'] = (string) ($device['vacuum_status'] ?? '');
                $row['vacuum_clean'] = (string) ($device['vacuum_clean'] ?? 'vacuum');
                $battery = self::optionalPercent($device['vacuum_battery'] ?? null);
                if ($battery !== null && $battery > 0) {
                    $row['vacuum_battery'] = $battery;
                }
                $row['can_vacuum'] = array_key_exists('can_vacuum', $device) ? (bool) $device['can_vacuum'] : true;
                $row['can_mop'] = !empty($device['can_mop']);
                $row['can_vacuum_mop'] = !empty($device['can_vacuum_mop']);
                $row['can_pause'] = !empty($device['can_pause']);
                $row['areas'] = self::normalizeVacuumAreas($device['areas'] ?? []);
                $row['selected_areas'] = self::normalizeVacuumAreaIds($device['selected_areas'] ?? []);
            }
            if ($isUnifi) {
                foreach ([
                    'native_id',
                    'door_id',
                    'dps',
                    'dps_label',
                    'has_dps',
                    'open',
                    'temperature',
                    'humidity',
                    'motion',
                    'has_open',
                    'has_motion',
                    'motion_at',
                    'open_changed_at',
                    'companion_of',
                    'auto_off_sec',
                    'auto_off_at',
                ] as $key) {
                    if (array_key_exists($key, $device)) {
                        $row[$key] = $device[$key];
                    }
                }
            }
            if (self::isLockableDoor($row) || self::isOpenCloseSensor($row)) {
                $row['contact_kind'] = $this->contactRoleFor($row, $store);
                $row['can_assign_contact'] = self::isOpenCloseSensor($row);
            }
            $trig = $this->publicLastTrigger(
                is_array($triggers[$id] ?? null) ? $triggers[$id] : null,
                (bool) $row['on'],
                (string) ($row['kind'] ?? '')
            );
            if ($trig !== null) {
                $row['last_trigger'] = $trig;
            }
            if (!$isUnifi && ($row['kind'] ?? '') === self::KIND_PLUG) {
                $row['auto_off_sec'] = $this->autoOffSec($id);
                $row['auto_off_at'] = !empty($row['on']) ? $this->autoOffAt($id) : 0;
                $row['motor_mode_w'] = $this->motorModeWatts($id);
                $row['motor_pending_off'] = $this->hasMotorPendingOff($id);
            }
            if (($row['kind'] ?? '') === self::KIND_BUTTON) {
                $row['room_id'] = '';
                $row['room'] = '';
                $row['group_id'] = '';
                $row = $this->applyButtonPress($row);
            }
            // Hue dimmer / tap dial remotes are not loads — hide them by default
            // like buttons, but honor Unhide (revealed_keys) so they stay where
            // the user put them. Room assigns also win: Manage → room means Show
            // for auto-hide / fingerprints (explicit Hide still sticks).
            $remoteKey = '';
            $revealed = self::rowIsRevealed($row, $revealedKeys);
            $roomKept = $roomId !== '' && $roomName !== '';
            if (!$isUnifi && self::isHueRemoteSwitchRow($row)) {
                $row['remote_switch'] = true;
                $remoteKey = self::hiddenKeyForRow($row);
                if ($remoteKey !== '' && !$revealed && !$roomKept && !$row['hidden']) {
                    $row['hidden'] = true;
                    $autoHideIds[] = $id;
                    $autoHideKeys[] = $remoteKey;
                }
            }
            if (!$row['hidden'] && $remoteKey === '' && !$revealed && !$roomKept
                && $this->rowMatchesHiddenKeys($row, $hiddenKeys)) {
                // Fingerprints re-hide rematched lights — never override reveal/room.
                $row['hidden'] = true;
                $autoHideIds[] = $id;
            }
            if ($row['hidden']) {
                $hiddenDevices[] = $row;
            } else {
                $devices[] = $row;
            }
        }
        if ($autoHideIds !== [] || $autoHideKeys !== []) {
            $this->persistAutoHidden($autoHideIds, $autoHideKeys);
            $store = $this->load();
        }
        foreach ((new YarboHisense($this->projectRoot))->homeRows() as $tv) {
            $tvId = (string) ($tv['id'] ?? '');
            if ($tvId === '' || isset($seenIds[$tvId])) {
                continue;
            }
            $seenIds[$tvId] = true;
            $tv['name'] = (string) ($store['names'][$tvId] ?? $tv['name'] ?? 'Hisense TV');
            $tv['hidden'] = isset($hidden[$tvId]);
            if ($tv['hidden']) {
                $hiddenDevices[] = $tv;
            } else {
                $devices[] = $tv;
            }
        }
        foreach ((new YarboTahoma($this->projectRoot))->homeRows() as $cover) {
            $coverId = (string) ($cover['id'] ?? '');
            if ($coverId === '' || isset($seenIds[$coverId])) {
                continue;
            }
            $seenIds[$coverId] = true;
            $cover['name'] = (string) ($store['names'][$coverId] ?? $cover['name'] ?? 'Cover');
            $cover['hidden'] = isset($hidden[$coverId]);
            if ($cover['hidden']) {
                $hiddenDevices[] = $cover;
            } else {
                $devices[] = $cover;
            }
        }
        $devices = self::dropUnavailableNameDuplicates($devices);
        $devices = $this->applyIdOrder($devices, $store['device_order'] ?? []);
        // Last change for door/window contacts in rooms (same store as the Doors tile).
        $store = $this->load();
        $devices = $this->applyOpenChanged($devices, $store);
        $store = $this->load();
        $hiddenDevices = $this->applyOpenChanged($hiddenDevices, $store);
        // Last motion captions for PIR / occupancy / floodlight motion (and cameras with
        // has_motion). Reloads store in case applyOpenChanged already ran.
        $store = $this->load();
        $devices = $this->applyMotionChanged($devices, $store);
        $store = $this->load();
        $hiddenDevices = $this->applyMotionChanged($hiddenDevices, $store);
        $auto = new YarboHomeAutomations($this->projectRoot);
        $auto->adoptClientTimezone();

        return [
            'ok' => true,
            'enabled' => true,
            'server' => [
                'ok' => (bool) $live['ok'],
                'error' => (string) $live['error'],
                'agent_version' => (int) ($this->matterAgentMeta['version'] ?? 0),
                'runtime' => (string) ($this->matterAgentMeta['runtime'] ?? ''),
                'hue_bridge' => is_array($this->matterAgentMeta['hue_bridge'] ?? null)
                    ? $this->matterAgentMeta['hue_bridge']
                    : null,
            ],
            'devices' => $devices,
            'hidden_devices' => $hiddenDevices,
            'rooms' => $this->roomsPayload($store, $devices),
            'scenes' => $this->scenesPayload($store['scenes'], $devices),
            'paper_devices' => $this->paperDeviceList($store),
            'setup' => $this->setupStatus(),
            'fabric' => is_array($live['fabric'] ?? null) ? $live['fabric'] : [],
            'automations' => $auto->publicList(),
            'automation_devices' => $this->namedAutomationDevices($store),
            'server_timezone' => $auto->timezoneName(),
            'timezone' => $auto->timezonePublic(),
            'runner' => $auto->runnerPublic(),
            'sun_coords' => $auto->coordsPublic(),
            'weather' => $this->weatherPublic($auto),
            'restored_home' => $this->restoredHomeFrom,
            'doors_tile' => $this->unifiDoorsTileConfigured(),
            'doors_tile_sensors' => $this->unifiDoorSensorsTileConfigured(),
            'doors_overview_off' => $store['doors_overview_off'] ?? [],
            'doors_section_order' => self::normalizeDoorSectionOrder($store['doors_section_order'] ?? null),
            'unifi_doors' => $this->unifiDoorsPayload($store, $devices),
        ];
    }

    /**
     * Current weather at the same coords as sunrise/sunset (Open-Meteo, cached).
     *
     * @return array{ok: bool, icon?: string, label?: string, temp_c?: float|null, is_day?: bool, at?: int, error?: string}
     */
    private function weatherPublic(YarboHomeAutomations $auto): array
    {
        $coords = $auto->coordsPublic();
        $lat = isset($coords['latitude']) && is_numeric($coords['latitude'])
            ? (float) $coords['latitude']
            : null;
        $lon = isset($coords['longitude']) && is_numeric($coords['longitude'])
            ? (float) $coords['longitude']
            : null;

        return (new YarboWeather($this->projectRoot))->forCoords($lat, $lon);
    }

    /**
     * @param array{paper?: array<string, list<string>>} $store
     * @return list<array{id: string, name: string, assigned: list<string>}>
     */
    private function paperDeviceList(array $store): array
    {
        $paper = [];
        foreach ((new YarboPaperDevice($this->projectRoot))->publicDevices() as $tablet) {
            if (!in_array($tablet['kind'] ?? '', [YarboPaperDevice::KIND_MONO, YarboPaperDevice::KIND_ROUND], true)) {
                continue;
            }
            $tid = (string) ($tablet['id'] ?? '');
            if ($tid === '') {
                continue;
            }
            $paper[] = [
                'id' => $tid,
                'name' => (string) ($tablet['name'] ?? 'PaperMono'),
                'assigned' => $store['paper'][$tid] ?? [],
            ];
        }

        return $paper;
    }

    /**
     * @return array{ok: bool, state: string, message: ?string, error: ?string, ready: bool, updated_at: ?string}
     */
    public function setupStatus(): array
    {
        $ready = $this->matterPortUp();
        $path = $this->projectRoot . '/data/matter-setup.json';
        $state = $ready ? 'done' : 'idle';
        $message = $ready ? 'Matter server is running' : null;
        $error = null;
        $updatedAt = null;
        if (is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (is_array($decoded)) {
                $fileState = (string) ($decoded['state'] ?? '');
                $updatedAt = isset($decoded['updated_at']) ? (string) $decoded['updated_at'] : null;
                if ($ready) {
                    $state = 'done';
                    $message = (string) ($decoded['message'] ?? $message);
                    $error = null;
                } else {
                    $state = $fileState !== '' ? $fileState : 'idle';
                    $message = isset($decoded['message']) ? (string) $decoded['message'] : null;
                    $error = isset($decoded['error']) ? (string) $decoded['error'] : null;
                    if ($state === 'running' && $updatedAt !== '') {
                        $stamp = strtotime($updatedAt) ?: 0;
                        if ($stamp > 0 && (time() - $stamp) > 240) {
                            $state = 'failed';
                            $error = $error !== null && $error !== ''
                                ? $error
                                : 'Matter setup took too long. Tap Set up Matter server to try again.';
                        }
                    }
                }
            }
        }

        return [
            'ok' => $ready || $state !== 'failed',
            'state' => $state,
            'message' => $message !== '' ? $message : null,
            'error' => $error !== '' ? $error : null,
            'ready' => $ready,
            'updated_at' => $updatedAt !== '' ? $updatedAt : null,
        ];
    }

    /**
     * When Matter storage looks empty (disk 0 files), copy fabric JSON back from
     * known snapshots so Set up Matter server / Link Matter does not start from nothing.
     *
     * @return array{ok: bool, restored: list<string>, source: string, error?: string}
     */
    public function restoreFabricFromSnapshots(): array
    {
        $dest = $this->projectRoot . '/data/matter-server';
        if (!is_dir($dest) && !@mkdir($dest, 0775, true) && !is_dir($dest)) {
            return ['ok' => false, 'restored' => [], 'source' => '', 'error' => 'Could not create Matter storage folder'];
        }
        $existing = YarboMatterFabric::storageFileNames($dest);
        $chip = $dest . '/chip.json';
        $chipBak = $dest . '/chip.json.backup';
        if ($existing !== [] && is_file($chip) && @filesize($chip) > 32) {
            return ['ok' => true, 'restored' => [], 'source' => 'present'];
        }
        // Prefer in-place chip.json.backup when chip.json itself was wiped.
        if ((!is_file($chip) || (int) @filesize($chip) <= 32) && is_file($chipBak) && (int) @filesize($chipBak) > 32) {
            if (@copy($chipBak, $chip)) {
                return ['ok' => true, 'restored' => ['chip.json'], 'source' => 'chip.json.backup'];
            }
        }
        $candidates = [
            $this->projectRoot . '/data/home-pre-matter-link/latest-matter-server',
            $this->projectRoot . '/data/matter-server-pre-recreate',
        ];
        foreach ($candidates as $src) {
            if (!is_dir($src)) {
                continue;
            }
            $names = YarboMatterFabric::storageFileNames($src);
            if ($names === []) {
                $probe = [];
                foreach (['chip.json', 'chip.json.backup'] as $name) {
                    if (is_file($src . '/' . $name) && (int) @filesize($src . '/' . $name) > 32) {
                        $probe[] = $name;
                    }
                }
                if ($probe === []) {
                    continue;
                }
                $names = $probe;
            }
            $copied = [];
            foreach ($names as $name) {
                $from = $src . '/' . $name;
                $to = $dest . '/' . $name;
                if (!is_file($from) || (int) @filesize($from) <= 0) {
                    continue;
                }
                if (is_file($to) && (int) @filesize($to) > 32) {
                    continue;
                }
                if (@copy($from, $to)) {
                    $copied[] = $name;
                }
            }
            if ($copied !== []) {
                return [
                    'ok' => true,
                    'restored' => $copied,
                    'source' => basename($src) === 'latest-matter-server'
                        ? 'home-pre-matter-link'
                        : basename($src),
                ];
            }
        }
        // Flat stamped copies: data/home-pre-matter-link/<stamp>-matter-chip.json
        $stamped = glob($this->projectRoot . '/data/home-pre-matter-link/[0-9]*-matter-*.json') ?: [];
        rsort($stamped);
        $copied = [];
        foreach ($stamped as $from) {
            $base = basename((string) $from);
            if (!preg_match('/^[0-9]+-matter-(.+)$/', $base, $m)) {
                continue;
            }
            $name = $m[1];
            $to = $dest . '/' . $name;
            if (is_file($to) && (int) @filesize($to) > 32) {
                continue;
            }
            if ((int) @filesize($from) <= 0) {
                continue;
            }
            if (@copy($from, $to)) {
                $copied[] = $name;
            }
        }
        if ($copied !== []) {
            return ['ok' => true, 'restored' => array_values(array_unique($copied)), 'source' => 'home-pre-matter-link'];
        }

        return [
            'ok' => false,
            'restored' => [],
            'source' => '',
            'error' => 'No Matter fabric snapshot found (home-pre-matter-link or matter-server-pre-recreate)',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function startSetup(): array
    {
        $status = $this->setupStatus();
        if (($status['ready'] ?? false) === true) {
            return [
                'ok' => true,
                'started' => false,
                'message' => 'Matter server is already running',
                'setup' => $status,
            ];
        }
        if (($status['state'] ?? '') === 'running') {
            return [
                'ok' => true,
                'started' => false,
                'message' => (string) ($status['message'] ?? 'Setup is already running'),
                'setup' => $status,
            ];
        }
        $script = $this->projectRoot . '/scripts/matter_setup.sh';
        $fallback = $this->projectRoot . '/scripts/lib/matter_server.sh';
        if (!is_file($script) && !is_file($fallback)) {
            return ['ok' => false, 'error' => 'Matter setup script is missing. Update the panel first.'];
        }
        $dataDir = $this->projectRoot . '/data';
        if (!is_dir($dataDir) && !mkdir($dataDir, 0775, true) && !is_dir($dataDir)) {
            return ['ok' => false, 'error' => 'Could not create data directory'];
        }
        $fabricRestore = $this->restoreFabricFromSnapshots();
        $setupMessage = 'Setting up the Matter server. First time can take a few minutes.';
        if (($fabricRestore['restored'] ?? []) !== []) {
            $setupMessage = 'Restored Matter fabric from '
                . (string) ($fabricRestore['source'] ?? 'snapshot')
                . ', then setting up the Matter server…';
        }
        @file_put_contents($dataDir . '/matter-setup.json', json_encode([
            'state' => 'running',
            'message' => $setupMessage,
            'error' => null,
            'updated_at' => gmdate('c'),
            'fabric_restore' => $fabricRestore,
        ], JSON_UNESCAPED_SLASHES) . "\n");
        $log = $dataDir . '/matter-setup.log';
        $cmd = is_file($script)
            ? sprintf(
                'nohup bash %s >> %s 2>&1 < /dev/null &',
                escapeshellarg($script),
                escapeshellarg($log)
            )
            : sprintf(
                'nohup bash %s %s >> %s 2>&1 < /dev/null &',
                escapeshellarg($fallback),
                escapeshellarg($this->projectRoot),
                escapeshellarg($log)
            );
        if (!$this->spawnBackground($cmd, $log)) {
            @file_put_contents($dataDir . '/matter-setup.json', json_encode([
                'state' => 'failed',
                'message' => null,
                'error' => 'Could not start Matter setup',
                'updated_at' => gmdate('c'),
            ], JSON_UNESCAPED_SLASHES) . "\n");

            return ['ok' => false, 'error' => 'Could not start Matter setup'];
        }
        $status = $this->setupStatus();
        $status['state'] = 'running';
        $status['ready'] = false;
        $status['message'] = $setupMessage;

        return [
            'ok' => true,
            'started' => true,
            'message' => $status['message'],
            'fabric_restore' => $fabricRestore,
            'setup' => $status,
        ];
    }

    private function spawnBackground(string $command, string $logFile): bool
    {
        $descriptorSpec = [
            0 => ['pipe', 'r'],
            1 => ['file', $logFile, 'a'],
            2 => ['file', $logFile, 'a'],
        ];
        $home = getenv('HOME') ?: $this->projectRoot;
        $process = proc_open(
            ['bash', '-c', $command],
            $descriptorSpec,
            $pipes,
            $this->projectRoot,
            [
                'HOME' => $home,
                'PATH' => getenv('PATH') ?: '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
            ]
        );
        if (!is_resource($process)) {
            return false;
        }
        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }
        proc_close($process);

        return true;
    }

    private function matterPortUp(): bool
    {
        $fp = @fsockopen('127.0.0.1', 5580, $errno, $errstr, 0.15);
        if (!is_resource($fp)) {
            return false;
        }
        fclose($fp);

        return true;
    }

    /**
     * Start Apple Home / Matter pairing in the background (survives Cloudflare ~100s).
     *
     * @return array<string, mixed>
     */
    public function commissionStart(string $code): array
    {
        $code = self::normalizeMatterPairingCode($code);
        if ($code === '') {
            return ['ok' => false, 'error' => 'Paste a Matter pairing code or QR text'];
        }
        $agent = YarboMatterAgentClient::fromEnv();
        $result = $agent->request(['op' => 'commission_start', 'code' => $code], 8.0);
        if (!($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'Could not start pairing'),
                'job_id' => (string) ($result['job_id'] ?? ''),
                'status' => (string) ($result['status'] ?? 'error'),
            ];
        }

        return [
            'ok' => true,
            'job_id' => (string) ($result['job_id'] ?? ''),
            'status' => (string) ($result['status'] ?? 'pending'),
            'message' => (string) ($result['message'] ?? 'Pairing started.'),
        ];
    }

    /**
     * Poll a background commission job. Merges devices into Home cache on success.
     *
     * @return array<string, mixed>
     */
    public function commissionStatus(string $jobId): array
    {
        $jobId = trim($jobId);
        $agent = YarboMatterAgentClient::fromEnv();
        $payload = ['op' => 'commission_status'];
        if ($jobId !== '') {
            $payload['job_id'] = $jobId;
        }
        $result = $agent->request($payload, 5.0);
        $status = (string) ($result['status'] ?? 'idle');
        if ($status === 'error' || (($result['ok'] ?? true) === false && $status !== 'pending' && $status !== 'running' && $status !== 'idle')) {
            return [
                'ok' => false,
                'job_id' => (string) ($result['job_id'] ?? $jobId),
                'status' => $status === '' ? 'error' : $status,
                'error' => (string) ($result['error'] ?? 'Pairing failed. Check the code is still valid and the device is on the LAN.'),
            ];
        }
        if ($status !== 'ok') {
            return [
                'ok' => true,
                'job_id' => (string) ($result['job_id'] ?? $jobId),
                'status' => $status === '' ? 'idle' : $status,
                'message' => (string) ($result['message'] ?? 'Pairing…'),
            ];
        }

        $incoming = is_array($result['devices'] ?? null) ? $result['devices'] : [];
        if ($incoming === []) {
            $states = $agent->request(['op' => 'states'], 2.5, false);
            $incoming = is_array($states['devices'] ?? null) ? $states['devices'] : [];
        }
        $this->mergeCommissionedDevices($incoming);

        return [
            'ok' => true,
            'job_id' => (string) ($result['job_id'] ?? $jobId),
            'status' => 'ok',
            'message' => (string) ($result['message'] ?? 'Device added.'),
            'node_id' => $result['node_id'] ?? null,
        ];
    }

    /**
     * Sync commission (scripts / legacy). Prefer commissionStart + commissionStatus from the UI.
     *
     * @return array<string, mixed>
     */
    public function commission(string $code): array
    {
        $code = self::normalizeMatterPairingCode($code);
        if ($code === '') {
            return ['ok' => false, 'error' => 'Paste a Matter pairing code or QR text'];
        }
        $agent = YarboMatterAgentClient::fromEnv();
        $result = $agent->request(['op' => 'commission', 'code' => $code], 130.0);
        if (!($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'Pairing failed. Check the code is still valid and the device is on the LAN.'),
            ];
        }

        $incoming = is_array($result['devices'] ?? null) ? $result['devices'] : [];
        if ($incoming === []) {
            $states = $agent->request(['op' => 'states'], 2.5, false);
            $incoming = is_array($states['devices'] ?? null) ? $states['devices'] : [];
        }
        $this->mergeCommissionedDevices($incoming);

        return ['ok' => true, 'message' => 'Device added.'];
    }

    /**
     * Snapshot Home panel data before Matter pairing that can stress the agent.
     * Never used as an automatic restore — keeps a recoverable copy on disk.
     */
    public function snapshotBeforeMatterLink(): void
    {
        $dir = $this->projectRoot . '/data/home-pre-matter-link';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        $stamp = gmdate('Ymd-His');
        foreach ([
            'home.json',
            'home-automations.json',
            'home-nodes-cache.json',
            'hisense.json',
            'tahoma.json',
        ] as $name) {
            $src = $this->projectRoot . '/data/' . $name;
            if (!is_file($src)) {
                continue;
            }
            @copy($src, $dir . '/' . $stamp . '-' . $name);
            // Keep a stable “latest” copy for quick recovery.
            @copy($src, $dir . '/latest-' . $name);
        }
        // Matter fabric (Hue pairings live here). Copy JSON only — credentials tree can be huge.
        $fabricSrc = $this->projectRoot . '/data/matter-server';
        $fabricDest = $dir . '/latest-matter-server';
        if (is_dir($fabricSrc)) {
            if (!is_dir($fabricDest)) {
                @mkdir($fabricDest, 0755, true);
            }
            foreach (YarboMatterFabric::storageFileNames($fabricSrc) as $name) {
                $from = $fabricSrc . '/' . $name;
                if (is_file($from)) {
                    @copy($from, $fabricDest . '/' . $name);
                    @copy($from, $dir . '/' . $stamp . '-matter-' . $name);
                }
            }
        }
        $stamped = glob($dir . '/[0-9]*-home.json') ?: [];
        rsort($stamped);
        foreach (array_slice($stamped, 8) as $oldHome) {
            $prefix = substr(basename((string) $oldHome), 0, 15); // Ymd-His-
            foreach (glob($dir . '/' . $prefix . '*') ?: [] as $old) {
                @unlink($old);
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $incoming
     */
    private function mergeCommissionedDevices(array $incoming): void
    {
        $cachePath = $this->projectRoot . '/data/home-nodes-cache.json';
        // Empty commission (e.g. Homebridge Matter with no accessories yet, or
        // states() still empty while the agent is busy) must never wipe the
        // remembered device cache — that made rooms/lights look deleted.
        if ($incoming === []) {
            return;
        }
        $merged = self::unionDeviceLists($this->load()['last_devices'] ?? [], $incoming);
        $this->writeDeviceCache(
            $cachePath,
            $merged,
            YarboMatterFabric::storageMtime($this->projectRoot . '/data/matter-server')
        );
        $this->rememberDevices($merged);
    }

    /**
     * Start a background Hue Bridge interview (returns quickly for Funnel/524).
     *
     * @return array<string, mixed>
     */
    public function scanStart(): array
    {
        $agent = YarboMatterAgentClient::fromEnv();
        $result = $agent->request(['op' => 'scan_start'], 8.0);
        if (!($result['ok'] ?? false) && YarboMatterAgentClient::isUnknownCommandError($result)) {
            // Older agent: fall back to sync scan (LAN only — Funnel will 524).
            return $this->scanDevices();
        }
        if (!($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'Could not start Look for devices'),
            ];
        }

        return [
            'ok' => true,
            'job_id' => (string) ($result['job_id'] ?? ''),
            'status' => (string) ($result['status'] ?? 'pending'),
            'message' => (string) ($result['message'] ?? 'Looking for devices…'),
        ];
    }

    /**
     * Poll a background Look for devices job. Merges devices into Home on success.
     *
     * @return array<string, mixed>
     */
    public function scanStatus(string $jobId): array
    {
        $jobId = trim($jobId);
        $agent = YarboMatterAgentClient::fromEnv();
        $payload = ['op' => 'scan_status'];
        if ($jobId !== '') {
            $payload['job_id'] = $jobId;
        }
        $result = $agent->request($payload, 5.0);
        if (!($result['ok'] ?? true) && YarboMatterAgentClient::isUnknownCommandError($result)) {
            return [
                'ok' => false,
                'error' => 'Update the panel so Look for devices can finish over Funnel.',
                'status' => 'error',
                'job_id' => $jobId,
            ];
        }
        $status = (string) ($result['status'] ?? 'idle');
        if ($status === 'error' || (($result['ok'] ?? true) === false && $status !== 'pending' && $status !== 'running' && $status !== 'idle')) {
            return [
                'ok' => false,
                'job_id' => (string) ($result['job_id'] ?? $jobId),
                'status' => $status === '' ? 'error' : $status,
                'error' => (string) ($result['error'] ?? 'Look for devices failed'),
            ];
        }
        if ($status !== 'ok') {
            return [
                'ok' => true,
                'job_id' => (string) ($result['job_id'] ?? $jobId),
                'status' => $status === '' ? 'idle' : $status,
                'message' => (string) ($result['message'] ?? 'Looking for devices…'),
            ];
        }

        return $this->finishScanResult($result);
    }

    /**
     * Sync Look for devices (scripts / legacy). Prefer scanStart + scanStatus from the UI.
     *
     * @return array<string, mixed>
     */
    public function scanDevices(): array
    {
        $agent = YarboMatterAgentClient::fromEnv();
        $result = $agent->request(['op' => 'scan'], 130.0);
        if (!($result['ok'] ?? false) && YarboMatterAgentClient::isUnknownCommandError($result)) {
            $result = $agent->request(['op' => 'nodes', 'quick' => false], 130.0);
        }
        if (!($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'Could not look for devices'),
            ];
        }

        return $this->finishScanResult($result);
    }

    /**
     * Merge a finished Matter scan into Home cache and return the UI message.
     *
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private function finishScanResult(array $result): array
    {
        $incoming = [];
        foreach (is_array($result['devices'] ?? null) ? $result['devices'] : [] as $row) {
            if (!is_array($row) || self::looksLikeLeftoverHueEndpoint($row) || self::looksLikeUnreadyHueLight($row)) {
                continue;
            }
            $incoming[] = $row;
        }
        $store = $this->load();
        $previous = is_array($store['last_devices'] ?? null) ? $store['last_devices'] : [];
        $before = [];
        foreach ($previous as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id !== '') {
                $before[$id] = true;
            }
        }
        $hueNodes = [];
        foreach (is_array($result['interviewed'] ?? null) ? $result['interviewed'] : [] as $nid) {
            $nid = (int) $nid;
            if ($nid > 0) {
                $hueNodes[$nid] = true;
            }
        }
        foreach ($incoming as $row) {
            if (self::rowLooksHueBridge($row)) {
                $nid = self::rowNodeId($row);
                if ($nid > 0) {
                    $hueNodes[$nid] = true;
                }
            }
        }
        $merged = $incoming === []
            ? $previous
            : self::replaceHueNodeDevices($previous, $incoming, $hueNodes);
        if ($incoming !== []) {
            $merged = self::overlayDeviceStates($merged, $incoming);
        }
        $added = 0;
        foreach ($merged as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id !== '' && !isset($before[$id])) {
                $added++;
            }
        }
        if ($incoming !== []) {
            $store = self::adoptHueEndpointAliases($store, $previous, $merged);
            $this->write($store);
        }
        $cachePath = $this->projectRoot . '/data/home-nodes-cache.json';
        if ($merged !== []) {
            $mtime = YarboMatterFabric::storageMtime($this->projectRoot . '/data/matter-server');
            $known = $this->readDeviceCacheBundle($cachePath)['disk_ids'];
            foreach ($incoming as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $id = trim((string) ($row['id'] ?? ''));
                if ($id !== '') {
                    $known[] = $id;
                }
            }
            $this->writeDeviceCache($cachePath, $merged, $mtime, array_values(array_unique($known)));
            $this->rememberDevices($merged);
        }
        $message = $added === 0
            ? 'No new devices. Look for devices only finds Hue lights on a paired Bridge — for an IKEA/Matter plug already in Apple Home, use Add device with Turn On Pairing Mode. Check Hidden, then try again. Do not pair the Hue Bridge a second time.'
            : ($added === 1 ? 'Found 1 new device.' : 'Found ' . $added . ' new devices.');

        return [
            'ok' => true,
            'status' => 'ok',
            'job_id' => (string) ($result['job_id'] ?? ''),
            'message' => $message,
            'added' => $added,
        ];
    }

    /**
     * Accept 11-digit, XXXX-XXX-XXXX, or MT:… codes from Apple Home / device labels.
     */
    public static function normalizeMatterPairingCode(string $raw): string
    {
        $code = trim($raw);
        if ($code === '') {
            return '';
        }
        if (strncasecmp($code, 'MT:', 3) === 0) {
            return 'MT:' . trim(substr($code, 3));
        }
        $digits = preg_replace('/[\s\-–—_.]+/u', '', $code) ?? $code;
        if ($digits !== '' && ctype_digit($digits)) {
            return $digits;
        }
        $only = preg_replace('/\D+/', '', $code) ?? '';
        if ($only !== '' && (strlen($only) === 11 || strlen($only) === 21)) {
            return $only;
        }

        return $code;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function command(array $input): array
    {
        $id = trim((string) ($input['id'] ?? ''));
        $action = strtolower(trim((string) ($input['command'] ?? $input['home_action'] ?? '')));
        if ($action === 'colour' || $action === 'set_color' || $action === 'set_colour') {
            $action = 'color';
        }
        if ($action === 'colour_temp' || $action === 'kelvin') {
            $action = 'color_temp';
        }
        if ($id === '' || $action === '') {
            return ['ok' => false, 'error' => 'Device and action are required'];
        }
        if (str_starts_with($id, YarboHisense::ID_PREFIX)) {
            $result = (new YarboHisense($this->projectRoot))->command($id, $action, $input);
            if ($result['ok'] ?? false) {
                $this->rememberCommandTrigger($id, $action, $input, $result);
            }

            return $result;
        }
        if (YarboShelly::isHomeId($id)) {
            $result = (new YarboShelly($this->projectRoot))->command($id, $action);
            if ($result['ok'] ?? false) {
                $this->rememberCommandTrigger($id, $action, $input, $result);
            }

            return $result;
        }
        if (YarboHttpSwitch::isHomeId($id)) {
            $result = (new YarboHttpSwitch($this->projectRoot))->command($id, $action, $input);
            if ($result['ok'] ?? false) {
                $this->rememberCommandTrigger($id, $action, $input, $result);
            }

            return $result;
        }
        if (YarboTahoma::isHomeId($id)) {
            // Brightness slider on covers = open % (100 = fully open).
            if ($action === 'brightness' && array_key_exists('brightness', $input) && !array_key_exists('open_pct', $input)) {
                $input['open_pct'] = $input['brightness'];
            }
            $result = (new YarboTahoma($this->projectRoot))->command($id, $action, $input);
            if ($result['ok'] ?? false) {
                $this->rememberCommandTrigger($id, $action, $input, $result);
            }

            return $result;
        }
        if ($id !== '' && !YarboUnifi::isHomeId($id)) {
            $cached = $this->cachedDeviceRow($id);
            if (is_array($cached) && self::looksLikeLeftoverHueEndpoint($cached)) {
                return ['ok' => false, 'error' => 'That row is not a real light. Hide or Remove it.'];
            }
            if (is_array($cached) && self::looksLikeUnreadyHueLight($cached)) {
                return ['ok' => false, 'error' => 'That light is still being read from the Hue Bridge. Tap Look for devices.'];
            }
            if (is_array($cached) && (YarboMatterFabric::reclassifyRow($cached)['kind'] ?? '') === 'switch') {
                // On/Off actuators named "switch" (wall switch relays) are controllable.
                if (empty($cached['has_on_off'])) {
                    return ['ok' => false, 'error' => 'That is a Hue switch, not a light.'];
                }
            }
        }
        if (!YarboUnifi::isHomeId($id) && $action === 'adaptive') {
            return $this->commandAdaptiveFollow($id, $input);
        }
        if (!YarboUnifi::isHomeId($id)) {
            if (in_array($action, ['color', 'color_temp', 'kelvin'], true) && empty($input['adaptive'])) {
                $this->pauseAdaptiveDevice($id);
            }
        }
        if (YarboUnifi::isHomeId($id)) {
            $result = (new YarboUnifi($this->projectRoot))->command($input);
            if ($result['ok'] ?? false) {
                $this->rememberCommandTrigger($id, $action, $input, $result);
            }

            return $result;
        }
        $agent = YarboMatterAgentClient::fromEnv();
        $body = ['op' => 'command', 'id' => $id, 'action' => $action];
        $kind = strtolower(trim((string) ($input['kind'] ?? $input['device_kind'] ?? '')));
        if ($kind === '') {
            $kind = $this->deviceKindMap()[$id] ?? '';
        }
        if ($kind !== '') {
            $body['kind'] = $kind;
        }
        if ($action === 'brightness' && array_key_exists('brightness', $input)) {
            $body['brightness'] = (int) $input['brightness'];
        }
        if ($kind === self::KIND_VACUUM) {
            $clean = strtolower(trim((string) ($input['clean_mode'] ?? $input['mode'] ?? '')));
            if (in_array($clean, ['vacuum', 'mop', 'vacuum_mop'], true)) {
                $body['clean_mode'] = $clean;
            }
            if (array_key_exists('areas', $input)) {
                $body['areas'] = $input['areas'] === 'all'
                    ? 'all'
                    : self::normalizeVacuumAreaIds($input['areas']);
            }
        }
        if ($action === 'color') {
            $hex = $this->normalizeHex((string) ($input['hex'] ?? $input['color_hex'] ?? ''));
            if ($hex !== null) {
                $body['hex'] = $hex;
            }
            if (array_key_exists('hue', $input) && $input['hue'] !== null && $input['hue'] !== '') {
                $body['hue'] = max(0, min(360, (int) $input['hue']));
            }
            if (array_key_exists('saturation', $input) && $input['saturation'] !== null && $input['saturation'] !== '') {
                $body['saturation'] = max(0, min(100, (int) $input['saturation']));
            }
            if (!isset($body['hex']) && !isset($body['hue'])) {
                return ['ok' => false, 'error' => 'Colour needs a hex value'];
            }
        }
        if (($action === 'color_temp' || $action === 'kelvin') && array_key_exists('kelvin', $input)) {
            $body['kelvin'] = max(1500, min(8000, (int) $input['kelvin']));
        }
        if (!empty($input['adaptive'])) {
            $body['adaptive'] = true;
        }
        if (in_array($action, ['setpoint', 'temperature', 'heating_setpoint'], true)) {
            $celsius = $input['celsius'] ?? $input['setpoint'] ?? $input['temperature'] ?? null;
            if ($celsius === null || $celsius === '') {
                return ['ok' => false, 'error' => 'Set a heating temperature'];
            }
            $body['celsius'] = max(5.0, min(35.0, (float) $celsius));
        }
        if (in_array($action, ['on', 'off', 'toggle'], true) && $kind === self::KIND_HEATER) {
            $celsius = $input['celsius'] ?? $input['setpoint'] ?? $input['temperature'] ?? null;
            if ($celsius === null || $celsius === '') {
                $celsius = $this->cachedDeviceSetpoint($id);
            }
            if ($celsius !== null) {
                $body['celsius'] = max(5.0, min(35.0, (float) $celsius));
            }
            if ($action === 'on' || $action === 'toggle') {
                $body['mode'] = 'heat';
            }
        }
        if (in_array($action, ['setpoint', 'temperature', 'heating_setpoint'], true)) {
            $body['mode'] = 'heat';
        }
        if (in_array($action, ['on', 'off', 'toggle'], true) && ($kind === self::KIND_PLUG || $kind === '')) {
            if ($action === 'on' || ($action === 'toggle' && !$this->deviceIsOn($id))) {
                $this->cancelMotorPendingOff($id);
            } elseif ($this->motorModeShouldDeferOff($id, $action, $kind)) {
                $this->scheduleMotorPendingOff($id);
                $this->patchCachedDeviceState($id, ['on' => true, 'motor_pending_off' => true]);

                return [
                    'ok' => true,
                    'on' => true,
                    'motor_pending_off' => true,
                    'motor_mode' => true,
                    'id' => $id,
                ];
            } else {
                $this->cancelMotorPendingOff($id);
            }
        }
        // Heaters need longer. Lights must finish under the browser's command
        // wait — 12s was too tight when home.json.lock or CHIP ran long.
        $timeout = $kind === self::KIND_HEATER ? 20.0 : 16.0;
        // Scenes / room / group batches skip the per-device version ping — twenty
        // lights used to each hit ping and then stack Hue CHIP until some failed.
        $batch = !empty($input['batch']);
        if (!$batch && ($kind === self::KIND_VACUUM
            || $kind === self::KIND_LIGHT
            || $kind === self::KIND_PLUG
            || $kind === ''
        )) {
            $probe = $agent->ping();
            $version = (int) ($probe['version'] ?? 0);
            if ($version > 0 && $version < YarboMatterAgentClient::MIN_VERSION) {
                $agent->forceRestart();
            }
        }
        $result = $agent->request($body, $timeout);
        if (!($result['ok'] ?? false) && YarboMatterAgentClient::isUnknownCommandError($result)) {
            $agent->forceRestart();
            $result = $agent->request($body, $timeout);
        }
        if ($action === 'brightness' && !($result['ok'] ?? false)
            && YarboMatterFabric::isUnsupportedCluster((string) ($result['error'] ?? ''))) {
            $pct = (int) ($body['brightness'] ?? 0);
            $action = $pct > 0 ? 'on' : 'off';
            $body = ['op' => 'command', 'id' => $id, 'action' => $action];
            $result = $agent->request($body, $timeout);
        }
        $dropColor = [];
        $adaptiveCmd = !empty($input['adaptive']) || !empty($body['adaptive']);
        if (in_array($action, ['color_temp', 'kelvin'], true) && !($result['ok'] ?? false)
            && YarboMatterFabric::isUnsupportedCluster((string) ($result['error'] ?? ''))) {
            $hex = self::kelvinToHex((int) ($body['kelvin'] ?? $this->adaptiveKelvinForDevice($id)));
            $action = 'color';
            $body = ['op' => 'command', 'id' => $id, 'action' => 'color', 'hex' => $hex];
            if ($adaptiveCmd) {
                $body['adaptive'] = true;
            }
            $result = $agent->request($body, $timeout);
        }
        if (in_array($action, ['color', 'color_temp', 'kelvin'], true) && !($result['ok'] ?? false)
            && YarboMatterFabric::isUnsupportedCluster((string) ($result['error'] ?? ''))) {
            // Time of day must not fall back to On — that turns off lights back on.
            if ($adaptiveCmd) {
                return ['ok' => false, 'error' => $this->friendlyMatterError((string) ($result['error'] ?? 'Command failed'))];
            }
            $dropColor = $action === 'color'
                ? ['colorable' => false, 'color_hs' => false, 'color_xy' => false]
                : ['color_ct' => false];
            $action = 'on';
            $body = ['op' => 'command', 'id' => $id, 'action' => 'on'];
            $result = $agent->request($body, $timeout);
        }
        if (!($result['ok'] ?? false)) {
            return ['ok' => false, 'error' => $this->friendlyMatterError((string) ($result['error'] ?? 'Command failed'))];
        }
        $patch = $this->commandStatePatch($id, $action, $body, $result);
        if ($dropColor !== []) {
            $patch = $dropColor + $patch;
        }
        if ($patch !== []) {
            $this->patchCachedDeviceState($id, $patch);
        }
        $out = ['ok' => true] + $patch;
        if (in_array($action, ['on', 'toggle'], true) && empty($input['adaptive'])) {
            $follow = $this->followAdaptiveAfterOn($id);
            if ($follow !== []) {
                $out = $follow + $out;
                $out['ok'] = true;
                $out['adaptive'] = true;
            }
        }
        $this->rememberCommandTrigger($id, $action, $input, $out);
        $this->maybeSchedulePlugAutoOff($id, $kind, $action, $out);
        if (($out['ok'] ?? false) && in_array($action, ['off', 'toggle'], true) && empty($out['on'])) {
            $this->cancelMotorPendingOff($id);
            $out['motor_pending_off'] = false;
        } elseif (($out['ok'] ?? false) && $action === 'on') {
            $out['motor_pending_off'] = false;
        }

        return $out;
    }

    /**
     * Optional auto-off for Matter/Hue plugs. 0 clears.
     */
    public function setAutoOff(string $id, int $seconds): bool
    {
        $id = trim($id);
        if ($id === '' || YarboUnifi::isHomeId($id)) {
            return false;
        }
        $kind = $this->deviceKindMap()[$id] ?? '';
        if ($kind !== '' && $kind !== self::KIND_PLUG) {
            return false;
        }
        if ($kind === '') {
            $knownPlug = false;
            foreach ($this->load()['last_devices'] ?? [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                if ((string) ($row['id'] ?? '') === $id && (string) ($row['kind'] ?? '') === self::KIND_PLUG) {
                    $knownPlug = true;
                    break;
                }
            }
            // UI only offers this for plugs; allow first-time configure when kind is not cached yet.
            if (!$knownPlug && !preg_match('/^\d+:\d+$/', $id)) {
                return false;
            }
        }
        $seconds = self::clampAutoOffSec($seconds);
        $store = $this->load();
        $map = is_array($store['auto_off_sec'] ?? null) ? $store['auto_off_sec'] : [];
        if ($seconds <= 0) {
            if (!isset($map[$id])) {
                $this->cancelAutoOff($id);

                return true;
            }
            unset($map[$id]);
        } else {
            $map[$id] = $seconds;
        }
        $store['auto_off_sec'] = $map;
        if (!$this->write($store)) {
            return false;
        }
        if ($seconds <= 0) {
            $this->cancelAutoOff($id);
        }

        return true;
    }

    public function autoOffSec(string $id): int
    {
        $id = trim($id);
        if ($id === '') {
            return 0;
        }
        $map = $this->load()['auto_off_sec'] ?? [];

        return is_array($map) ? self::clampAutoOffSec((int) ($map[$id] ?? 0)) : 0;
    }

    /** Unix time the plug turns off, or 0 when no timer is running. */
    public function autoOffAt(string $id): int
    {
        $id = trim($id);
        if ($id === '') {
            return 0;
        }
        $job = $this->readAutoOffState()['pending'][$id] ?? null;
        if (!is_array($job)) {
            return 0;
        }
        $at = (int) ($job['at'] ?? 0);

        return $at > time() ? $at : 0;
    }

    /**
     * @return array<string, int>
     */
    public function autoOffMap(): array
    {
        $map = $this->load()['auto_off_sec'] ?? [];

        return is_array($map) ? $this->normalizeAutoOffMap($map) : [];
    }

    public static function clampAutoOffSec(int $seconds): int
    {
        if ($seconds <= 0) {
            return 0;
        }

        return max(1, min(86400, $seconds));
    }

    public function autoOffStatePath(): string
    {
        return $this->projectRoot . '/data/home-auto-off.json';
    }

    /**
     * Turn due Matter/Hue plugs Off. Safe to call on every Home dashboard poll.
     *
     * @return list<string>
     */
    public function flushAutoOff(?int $now = null): array
    {
        $now = $now ?? time();
        $state = $this->readAutoOffState();
        $pending = is_array($state['pending'] ?? null) ? $state['pending'] : [];
        if ($pending === []) {
            return [];
        }
        $due = [];
        $keep = [];
        foreach ($pending as $id => $job) {
            $id = trim((string) $id);
            if ($id === '' || YarboUnifi::isHomeId($id)) {
                continue;
            }
            $at = (int) (is_array($job) ? ($job['at'] ?? 0) : 0);
            if ($at > 0 && $at <= $now) {
                $due[$id] = is_array($job) ? $job : ['at' => $at, 'sec' => 0];
            } else {
                $keep[$id] = is_array($job) ? $job : ['at' => $at, 'sec' => 0];
            }
        }
        if ($due === []) {
            return [];
        }
        $this->writeAutoOffState(['pending' => $keep]);
        $done = [];
        foreach ($due as $id => $job) {
            if ($this->motorModeShouldDeferOff($id, 'off', self::KIND_PLUG)) {
                // Keep the Off intent: turn off as soon as load drops below motor mode.
                $this->scheduleMotorPendingOff($id);
                $this->cancelAutoOff($id);
                $done[] = $id;
                continue;
            }
            $res = $this->command(['id' => $id, 'command' => 'off', 'kind' => self::KIND_PLUG]);
            if (($res['ok'] ?? false) === true) {
                $done[] = $id;
                $this->cancelAutoOff($id);
                continue;
            }
            $retry = $this->readAutoOffState();
            $pendingRetry = is_array($retry['pending'] ?? null) ? $retry['pending'] : [];
            $pendingRetry[$id] = [
                'at' => $now + 30,
                'sec' => self::clampAutoOffSec((int) ($job['sec'] ?? 0)),
            ];
            $this->writeAutoOffState(['pending' => $pendingRetry]);
        }

        return $done;
    }

    /**
     * @param array<string, mixed> $result
     */
    private function maybeSchedulePlugAutoOff(string $id, string $kind, string $action, array $result): void
    {
        if (!($result['ok'] ?? false) || YarboUnifi::isHomeId($id)) {
            return;
        }
        if ($kind === '') {
            $kind = $this->deviceKindMap()[$id] ?? '';
        }
        if ($kind !== self::KIND_PLUG || !in_array($action, ['on', 'off', 'toggle'], true)) {
            return;
        }
        $on = $action === 'on' || ($action === 'toggle' && !empty($result['on']));
        if ($action === 'off' || ($action === 'toggle' && empty($result['on']))) {
            $this->cancelAutoOff($id);

            return;
        }
        if ($on) {
            $this->scheduleAutoOff($id);
        }
    }

    private function scheduleAutoOff(string $id, ?int $now = null): void
    {
        $id = trim($id);
        $sec = $this->autoOffSec($id);
        if ($id === '' || $sec <= 0) {
            $this->cancelAutoOff($id);

            return;
        }
        $now = $now ?? time();
        $state = $this->readAutoOffState();
        $pending = is_array($state['pending'] ?? null) ? $state['pending'] : [];
        $pending[$id] = ['at' => $now + $sec, 'sec' => $sec];
        $this->writeAutoOffState(['pending' => $pending]);
    }

    private function cancelAutoOff(string $id): void
    {
        $id = trim($id);
        if ($id === '') {
            return;
        }
        $state = $this->readAutoOffState();
        $pending = is_array($state['pending'] ?? null) ? $state['pending'] : [];
        if (!isset($pending[$id])) {
            return;
        }
        unset($pending[$id]);
        $this->writeAutoOffState(['pending' => $pending]);
    }

    /**
     * @return array{pending: array<string, array{at: int, sec: int}>}
     */
    private function readAutoOffState(): array
    {
        $path = $this->autoOffStatePath();
        if (!is_file($path)) {
            return ['pending' => []];
        }
        $raw = file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            return ['pending' => []];
        }
        $pending = [];
        foreach (is_array($decoded['pending'] ?? null) ? $decoded['pending'] : [] as $id => $job) {
            $id = trim((string) $id);
            if ($id === '' || YarboUnifi::isHomeId($id) || !is_array($job)) {
                continue;
            }
            $at = isset($job['at']) && is_numeric($job['at']) ? (int) $job['at'] : 0;
            if ($at <= 0) {
                continue;
            }
            $pending[$id] = [
                'at' => $at,
                'sec' => self::clampAutoOffSec((int) ($job['sec'] ?? 0)),
            ];
        }

        return ['pending' => $pending];
    }

    /**
     * @param array{pending?: array<string, array{at: int, sec: int}>} $state
     */
    private function writeAutoOffState(array $state): void
    {
        $dir = dirname($this->autoOffStatePath());
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $pending = [];
        foreach (is_array($state['pending'] ?? null) ? $state['pending'] : [] as $id => $job) {
            $id = trim((string) $id);
            if ($id === '' || !is_array($job)) {
                continue;
            }
            $at = (int) ($job['at'] ?? 0);
            if ($at <= 0) {
                continue;
            }
            $pending[$id] = [
                'at' => $at,
                'sec' => self::clampAutoOffSec((int) ($job['sec'] ?? 0)),
            ];
        }
        $json = json_encode(['pending' => $pending], JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return;
        }
        @file_put_contents($this->autoOffStatePath(), $json . "\n", LOCK_EX);
    }

    /**
     * @return array<string, int>
     */
    private function normalizeAutoOffMap(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $id => $sec) {
            $id = trim((string) $id);
            if ($id === '' || YarboUnifi::isHomeId($id)) {
                continue;
            }
            $seconds = self::clampAutoOffSec((int) $sec);
            if ($seconds > 0) {
                $out[$id] = $seconds;
            }
        }

        return $out;
    }

    /**
     * Motor mode: queue Off while the plug draws at least this many watts. 0 clears.
     * Enabling requires the plug to report live power_w (metering plugs only).
     */
    public function setMotorMode(string $id, int $watts): bool
    {
        $id = trim($id);
        if ($id === '' || YarboUnifi::isHomeId($id)) {
            return false;
        }
        $kind = $this->deviceKindMap()[$id] ?? '';
        if ($kind !== '' && $kind !== self::KIND_PLUG) {
            return false;
        }
        if ($kind === '') {
            $knownPlug = false;
            foreach ($this->load()['last_devices'] ?? [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                if ((string) ($row['id'] ?? '') === $id && (string) ($row['kind'] ?? '') === self::KIND_PLUG) {
                    $knownPlug = true;
                    break;
                }
            }
            if (!$knownPlug && !preg_match('/^\d+:\d+$/', $id)) {
                return false;
            }
        }
        $watts = self::clampMotorModeWatts($watts);
        $store = $this->load();
        $map = is_array($store['motor_mode_w'] ?? null) ? $store['motor_mode_w'] : [];
        if ($watts <= 0) {
            if (!isset($map[$id])) {
                return true;
            }
            unset($map[$id]);
        } else {
            if (!$this->plugReportsPowerMetrics($id)) {
                return false;
            }
            $map[$id] = $watts;
        }
        $store['motor_mode_w'] = $map;

        return $this->write($store);
    }

    /** True when the plug currently reports Electrical Power Measurement watts. */
    public function plugReportsPowerMetrics(string $id): bool
    {
        $id = trim($id);
        if ($id === '') {
            return false;
        }
        $row = $this->cachedDeviceRow($id);
        if (is_array($row) && isset($row['power_w']) && is_numeric($row['power_w'])) {
            return true;
        }
        foreach ($this->load()['last_devices'] ?? [] as $one) {
            if (!is_array($one) || (string) ($one['id'] ?? '') !== $id) {
                continue;
            }
            if (isset($one['power_w']) && is_numeric($one['power_w'])) {
                return true;
            }
        }

        return false;
    }

    public function motorModeWatts(string $id): int
    {
        $id = trim($id);
        if ($id === '') {
            return 0;
        }
        $map = $this->load()['motor_mode_w'] ?? [];

        return is_array($map) ? self::clampMotorModeWatts((int) ($map[$id] ?? 0)) : 0;
    }

    /**
     * @return array<string, int>
     */
    public function motorModeMap(): array
    {
        $map = $this->load()['motor_mode_w'] ?? [];

        return is_array($map) ? $this->normalizeMotorModeMap($map) : [];
    }

    public static function clampMotorModeWatts(int $watts): int
    {
        if ($watts <= 0) {
            return 0;
        }

        return max(1, min(100000, $watts));
    }

    /**
     * @return array<string, int>
     */
    private function normalizeMotorModeMap(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $id => $watts) {
            $id = trim((string) $id);
            if ($id === '' || YarboUnifi::isHomeId($id)) {
                continue;
            }
            $w = self::clampMotorModeWatts((int) $watts);
            if ($w > 0) {
                $out[$id] = $w;
            }
        }

        return $out;
    }

    /**
     * True when Off should wait until live watts drop below the motor-mode limit.
     */
    public function motorModeShouldDeferOff(string $id, string $action, string $kind = ''): bool
    {
        $id = trim($id);
        $action = strtolower(trim($action));
        if ($id === '' || !in_array($action, ['off', 'toggle'], true)) {
            return false;
        }
        if ($kind === '') {
            $kind = $this->deviceKindMap()[$id] ?? '';
        }
        if ($kind !== '' && $kind !== self::KIND_PLUG) {
            return false;
        }
        $limit = $this->motorModeWatts($id);
        if ($limit <= 0) {
            return false;
        }
        $row = $this->cachedDeviceRow($id);
        if ($action === 'toggle') {
            $on = is_array($row) ? YarboMatterFabric::attrBool($row['on'] ?? false) : false;
            if (!$on) {
                return false;
            }
        }
        $power = self::effectiveMotorWatts($row);

        return $power !== null && $power >= $limit;
    }

    /**
     * Live watts for motor-mode Off. ~0 A means the motor is idle even if ActivePower stuck high.
     *
     * @param array<string, mixed>|null $row
     */
    public static function effectiveMotorWatts(?array $row): ?float
    {
        if (!is_array($row)) {
            return null;
        }
        $amps = isset($row['current_a']) && is_numeric($row['current_a']) ? (float) $row['current_a'] : null;
        $watts = isset($row['power_w']) && is_numeric($row['power_w']) ? (float) $row['power_w'] : null;
        $volts = isset($row['voltage_v']) && is_numeric($row['voltage_v']) ? (float) $row['voltage_v'] : null;
        if ($amps !== null && abs($amps) < 0.05) {
            if ($watts === null || $watts > 1.0) {
                if ($volts !== null && $volts > 0) {
                    return round(max(0.0, abs($amps) * $volts), 1);
                }

                return 0.0;
            }
        }

        return $watts;
    }

    /** @deprecated Use motorModeShouldDeferOff — kept for older tests/callers. */
    public function motorModeOffBlock(string $id, string $action, string $kind = ''): ?string
    {
        if (!$this->motorModeShouldDeferOff($id, $action, $kind)) {
            return null;
        }
        $row = $this->cachedDeviceRow($id);
        $power = is_array($row) && isset($row['power_w']) && is_numeric($row['power_w'])
            ? (float) $row['power_w']
            : 0.0;
        $limit = $this->motorModeWatts($id);

        return 'Motor mode: Off queued until below ' . $limit . ' W (now ' . round($power, 1) . ' W)';
    }

    private function deviceIsOn(string $id): bool
    {
        $row = $this->cachedDeviceRow($id);

        return is_array($row) ? YarboMatterFabric::attrBool($row['on'] ?? false) : false;
    }

    public function motorPendingPath(): string
    {
        return $this->projectRoot . '/data/home-motor-pending.json';
    }

    public function hasMotorPendingOff(string $id): bool
    {
        $id = trim($id);
        if ($id === '') {
            return false;
        }
        $state = $this->readMotorPendingState();

        return isset($state['pending'][$id]);
    }

    /**
     * @return array{pending: array<string, array{at: int, watts: int, below_since?: int}>}
     */
    private function readMotorPendingState(): array
    {
        $path = $this->motorPendingPath();
        if (!is_file($path)) {
            return ['pending' => []];
        }
        $raw = file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            return ['pending' => []];
        }
        $pending = [];
        foreach (is_array($decoded['pending'] ?? null) ? $decoded['pending'] : [] as $id => $job) {
            $id = trim((string) $id);
            if ($id === '' || YarboUnifi::isHomeId($id) || !is_array($job)) {
                continue;
            }
            $entry = [
                'at' => isset($job['at']) && is_numeric($job['at']) ? (int) $job['at'] : time(),
                'watts' => self::clampMotorModeWatts((int) ($job['watts'] ?? 0)),
            ];
            if (isset($job['below_since']) && is_numeric($job['below_since']) && (int) $job['below_since'] > 0) {
                $entry['below_since'] = (int) $job['below_since'];
            }
            $pending[$id] = $entry;
        }

        return ['pending' => $pending];
    }

    /**
     * @param array{pending: array<string, array{at: int, watts: int, below_since?: int}>} $state
     */
    private function writeMotorPendingState(array $state): void
    {
        $dir = dirname($this->motorPendingPath());
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $json = json_encode(['pending' => $state['pending'] ?? []], JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return;
        }
        @file_put_contents($this->motorPendingPath(), $json . "\n", LOCK_EX);
    }

    public function scheduleMotorPendingOff(string $id, ?int $now = null): void
    {
        $id = trim($id);
        $watts = $this->motorModeWatts($id);
        if ($id === '' || $watts <= 0) {
            return;
        }
        $now = $now ?? time();
        $state = $this->readMotorPendingState();
        $pending = is_array($state['pending'] ?? null) ? $state['pending'] : [];
        $pending[$id] = ['at' => $now, 'watts' => $watts];
        $this->writeMotorPendingState(['pending' => $pending]);
    }

    public function cancelMotorPendingOff(string $id): void
    {
        $id = trim($id);
        if ($id === '') {
            return;
        }
        $state = $this->readMotorPendingState();
        $pending = is_array($state['pending'] ?? null) ? $state['pending'] : [];
        if (!isset($pending[$id])) {
            return;
        }
        unset($pending[$id]);
        $this->writeMotorPendingState(['pending' => $pending]);
        $this->patchCachedDeviceState($id, ['motor_pending_off' => false]);
    }

    /**
     * Complete queued motor-mode Offs once live watts stay below the limit.
     *
     * Uses agent live states (not only the nodes cache) so a stale high reading
     * cannot keep Off stuck — and never fires Off on a one-sample flicker, which
     * would pause meter polls via begin_command and freeze W/V/A on the tile.
     *
     * @return list<string>
     */
    public function flushMotorPendingOff(): array
    {
        $pending = $this->readMotorPendingState()['pending'] ?? [];
        if (!is_array($pending) || $pending === []) {
            return [];
        }
        $liveById = [];
        foreach ($this->agentDeviceStates() as $live) {
            if (!is_array($live)) {
                continue;
            }
            $liveId = trim((string) ($live['id'] ?? ''));
            if ($liveId !== '') {
                $liveById[$liveId] = $live;
            }
        }
        $done = [];
        $keep = $pending;
        $now = time();
        foreach ($pending as $rawId => $job) {
            $id = trim((string) $rawId);
            if ($id === '' || !is_array($job)) {
                unset($keep[$rawId]);
                continue;
            }
            $limit = self::clampMotorModeWatts((int) ($job['watts'] ?? 0));
            if ($limit <= 0) {
                $limit = $this->motorModeWatts($id);
            }
            if ($limit <= 0) {
                unset($keep[$rawId], $keep[$id]);
                continue;
            }
            $row = $liveById[$id] ?? $this->cachedDeviceRow($id);
            if (isset($liveById[$id]) && is_array($row)) {
                $patch = [];
                foreach (['power_w', 'voltage_v', 'current_a', 'on'] as $field) {
                    if (array_key_exists($field, $row)) {
                        $patch[$field] = $row[$field];
                    }
                }
                if ($patch !== []) {
                    $this->patchCachedDeviceState($id, $patch);
                }
            }
            $power = self::effectiveMotorWatts(is_array($row) ? $row : null);
            if ($power === null || $power >= $limit) {
                $keep[$id] = ['at' => (int) ($job['at'] ?? $now), 'watts' => $limit];
                continue;
            }
            $belowSince = (int) ($job['below_since'] ?? 0);
            if ($belowSince <= 0) {
                $keep[$id] = [
                    'at' => (int) ($job['at'] ?? $now),
                    'watts' => $limit,
                    'below_since' => $now,
                ];
                continue;
            }
            if (($now - $belowSince) < self::MOTOR_PENDING_LOW_S) {
                $keep[$id] = [
                    'at' => (int) ($job['at'] ?? $now),
                    'watts' => $limit,
                    'below_since' => $belowSince,
                ];
                continue;
            }
            unset($keep[$rawId], $keep[$id]);
            $this->writeMotorPendingState(['pending' => $keep]);
            $res = $this->command(['id' => $id, 'command' => 'off', 'kind' => self::KIND_PLUG]);
            if (($res['ok'] ?? false) === true && empty($res['motor_pending_off'])) {
                $done[] = $id;
                $this->cancelMotorPendingOff($id);
            } else {
                $keep[$id] = [
                    'at' => $now,
                    'watts' => $limit,
                    'below_since' => $belowSince,
                ];
                $this->writeMotorPendingState(['pending' => $keep]);
            }
        }
        $this->writeMotorPendingState(['pending' => $keep]);

        return $done;
    }

    public function friendlyMatterError(string $error): string
    {
        if (YarboMatterFabric::isUnsupportedCluster($error)) {
            return 'This device does not support that control';
        }
        if (!preg_match('/Node (\d+) is not \(yet\) available/i', $error, $matches)) {
            return $error;
        }
        $node = (int) $matches[1];
        $names = [];
        foreach ($this->load()['names'] as $id => $name) {
            if (!str_starts_with((string) $id, $node . ':')) {
                continue;
            }
            $label = trim((string) $name);
            if ($label !== '' && !in_array($label, $names, true)) {
                $names[] = $label;
            }
        }
        if ($names === []) {
            $who = 'Matter node ' . $node;
        } elseif (count($names) === 1) {
            $who = $names[0];
        } else {
            $who = implode(', ', array_slice($names, 0, 3));
            if (count($names) > 3) {
                $who .= ' and others';
            }
        }

        return $who . ' is not available yet (Matter node ' . $node
            . '). That number is the Hue Bridge or other Matter device the light sits on, not a room name.';
    }

    /**
     * @return array<string, mixed>
     */
    public function forgetNode(int $nodeId): array
    {
        if ($nodeId <= 0) {
            return ['ok' => false, 'error' => 'Pick a device to remove'];
        }
        $agent = YarboMatterAgentClient::fromEnv();
        $result = $agent->request(['op' => 'remove_node', 'node_id' => $nodeId], 25.0);
        @unlink($this->projectRoot . '/data/home-nodes-cache.json');
        if (!($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'Could not remove that Matter device'),
            ];
        }
        $store = $this->load();
        $prefix = $nodeId . ':';
        foreach (array_keys($store['names']) as $id) {
            if (str_starts_with((string) $id, $prefix)) {
                unset($store['names'][$id], $store['rooms'][$id]);
            }
        }
        $store['hidden'] = array_values(array_filter(
            $store['hidden'],
            static fn (string $id): bool => !str_starts_with($id, $prefix)
        ));
        $this->write($store);

        return ['ok' => true, 'message' => 'Removed from this panel'];
    }

    /**
     * @return array<string, mixed>
     */
    public function hideDevice(string $id, bool $hidden = true): array
    {
        $id = trim($id);
        if ($id === '') {
            return ['ok' => false, 'error' => 'Pick a device'];
        }

        return $this->hideDevices([$id], $hidden);
    }

    /**
     * Hide or show several Home rows in one locked write (Ungrouped → Hide all).
     *
     * @param list<string> $ids
     * @return array<string, mixed>
     */
    public function hideDevices(array $ids, bool $hidden = true): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn ($id): string => trim((string) $id),
            $ids
        ), static fn (string $id): bool => $id !== '')));
        if ($ids === []) {
            return ['ok' => false, 'error' => 'Pick a device'];
        }
        $unifi = new YarboUnifi($this->projectRoot);
        $matterIds = [];
        $unifiOk = 0;
        foreach ($ids as $id) {
            // Relay outputs and PIR/rin companions stay on the UniFi Show on Home
            // tick (one port lists the whole USL-Relay). Hide them on this panel
            // instead of unticking, or homeRows expansion puts them straight back.
            if (YarboUnifi::isHomeId($id) && !YarboUnifi::isCompanionSensorId($id) && !YarboUnifi::isRelayHomeId($id)) {
                if ($unifi->setShowOnHome($id, !$hidden)) {
                    $unifiOk++;
                }
                continue;
            }
            $matterIds[] = $id;
        }
        if ($matterIds === []) {
            if ($unifiOk === 0) {
                return ['ok' => false, 'error' => 'Could not update the UniFi Home list'];
            }

            return [
                'ok' => true,
                'hidden' => $hidden,
                'count' => $unifiOk,
                'message' => $hidden
                    ? 'Removed from Home. The UniFi devices stay on your console.'
                    : 'Shown on the Home dashboard again',
            ];
        }
        $keysById = $this->hiddenKeysForIds($matterIds);
        $out = $this->withStoreLock(function (array &$store) use ($matterIds, $hidden, $unifiOk, $keysById): array {
            $list = is_array($store['hidden'] ?? null) ? $store['hidden'] : [];
            $keys = is_array($store['hidden_keys'] ?? null) ? $store['hidden_keys'] : [];
            $revealed = is_array($store['revealed_keys'] ?? null) ? $store['revealed_keys'] : [];
            if ($hidden) {
                foreach ($matterIds as $id) {
                    if (!in_array($id, $list, true)) {
                        $list[] = $id;
                    }
                    $key = (string) ($keysById[$id] ?? '');
                    if ($key !== '' && !in_array($key, $keys, true)) {
                        $keys[] = $key;
                    }
                    $name = self::hiddenNameFromKey($key);
                    if ($name === '') {
                        $name = self::hiddenNameKey((string) ($store['names'][$id] ?? ''));
                    }
                    if ($name !== '') {
                        $revealed = self::stripHiddenKeysForName($revealed, $name);
                    } elseif ($key !== '') {
                        $revealed = array_values(array_filter(
                            $revealed,
                            static fn (string $item): bool => $item !== $key
                        ));
                    }
                    foreach ($store['paper'] as $tid => $paperIds) {
                        if (!is_array($paperIds)) {
                            continue;
                        }
                        $store['paper'][$tid] = array_values(array_filter(
                            $paperIds,
                            static fn (string $item): bool => $item !== $id
                        ));
                    }
                }
            } else {
                $drop = array_fill_keys($matterIds, true);
                $list = array_values(array_filter(
                    $list,
                    static fn (string $item): bool => !isset($drop[$item])
                ));
                foreach ($matterIds as $id) {
                    $key = (string) ($keysById[$id] ?? '');
                    $name = self::hiddenNameFromKey($key);
                    if ($name === '') {
                        // Fall back to store name when last_devices kind/name missing.
                        $name = self::hiddenNameKey((string) (($store['names'][$id] ?? '') ?: ''));
                        if ($name === '') {
                            continue;
                        }
                    }
                    // Clear every kind|name fingerprint — Workbench flipped
                    // switch↔light and Unhide of one kind left the other to re-hide.
                    $keys = self::stripHiddenKeysForName($keys, $name);
                    foreach (self::revealKeysForName($name) as $rk) {
                        if (!in_array($rk, $revealed, true)) {
                            $revealed[] = $rk;
                        }
                    }
                }
            }
            $store['hidden'] = $this->normalizeIdList($list);
            $store['hidden_keys'] = $this->normalizeHiddenKeys($keys);
            $store['revealed_keys'] = $this->normalizeHiddenKeys($revealed);
            $count = count($matterIds) + $unifiOk;

            return [
                'ok' => true,
                'hidden' => $hidden,
                'count' => $count,
                'message' => $hidden
                    ? ($count === 1 ? 'Hidden on this panel' : "Hidden {$count} on this panel")
                    : ($count === 1 ? 'Shown on the Home dashboard again' : "Shown {$count} on the Home dashboard again"),
            ];
        });

        return is_array($out) ? $out : ['ok' => false, 'error' => 'Could not save'];
    }

    /**
     * Unpair a standalone Matter node, or hide one light on a Hue Bridge.
     *
     * @return array<string, mixed>
     */
    public function removeDevice(string $id, bool $wholeNode = false): array
    {
        $id = trim($id);
        if (str_starts_with($id, YarboHisense::ID_PREFIX)) {
            return (new YarboHisense($this->projectRoot))->remove($id)
                ? ['ok' => true]
                : ['ok' => false, 'error' => 'That TV is not added'];
        }
        if (YarboTahoma::isHomeId($id)) {
            return (new YarboTahoma($this->projectRoot))->remove($id)
                ? ['ok' => true]
                : ['ok' => false, 'error' => 'That TaHoma cover is not added'];
        }
        if (YarboShelly::isHomeId($id)) {
            return (new YarboShelly($this->projectRoot))->remove($id)
                ? ['ok' => true]
                : ['ok' => false, 'error' => 'That Shelly device is not added'];
        }
        if (YarboHttpSwitch::isHomeId($id)) {
            return (new YarboHttpSwitch($this->projectRoot))->remove($id)
                ? ['ok' => true]
                : ['ok' => false, 'error' => 'That HTTP switch is not added'];
        }
        if (YarboUnifi::isHomeId($id)) {
            return $this->hideDevice($id, true);
        }
        if ($id === '' || !str_contains($id, ':')) {
            return ['ok' => false, 'error' => 'Pick a device'];
        }
        [$nodeS] = explode(':', $id, 2);
        $nodeId = (int) $nodeS;
        if ($nodeId <= 0) {
            return ['ok' => false, 'error' => 'Pick a device'];
        }
        $live = $this->liveDevices(8.0);
        $onNode = 0;
        foreach ($live['devices'] as $device) {
            if (!is_array($device)) {
                continue;
            }
            if ((int) ($device['node_id'] ?? 0) === $nodeId) {
                $onNode++;
            }
        }
        if ($wholeNode || $onNode <= 1) {
            return $this->forgetNode($nodeId);
        }

        return [
            'ok' => false,
            'needs_hide' => true,
            'node_id' => $nodeId,
            'error' => 'This light is on a Hue Bridge (or similar). Matter cannot unpair one bulb. Hide it on this panel, or remove the whole bridge.',
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function saveScene(array $input): array
    {
        $store = $this->load();
        $id = trim((string) ($input['id'] ?? ''));
        if ($id === '') {
            $id = bin2hex(random_bytes(4));
        }
        $scene = $this->normalizeScene([
            'id' => $id,
            'name' => $input['name'] ?? '',
            'actions' => $input['actions'] ?? [],
        ]);
        if ($scene === null) {
            return ['ok' => false, 'error' => 'A scene needs a name and at least one device'];
        }
        $found = false;
        foreach ($store['scenes'] as $i => $existing) {
            if (($existing['id'] ?? '') === $id) {
                $store['scenes'][$i] = $scene;
                $found = true;
                break;
            }
        }
        if (!$found) {
            $store['scenes'][] = $scene;
        }
        $this->write($store);

        return ['ok' => true, 'scene' => $scene];
    }

    public function deleteScene(string $id): array
    {
        $id = trim($id);
        $store = $this->load();
        $store['scenes'] = array_values(array_filter(
            $store['scenes'],
            static fn (array $scene): bool => ($scene['id'] ?? '') !== $id
        ));
        foreach ($store['paper'] as $tid => $ids) {
            $store['paper'][$tid] = array_values(array_filter(
                $ids,
                static fn (string $assigned): bool => $assigned !== 'scene:' . $id
            ));
        }
        if (($store['active_scene_id'] ?? '') === $id) {
            $store['active_scene_id'] = '';
        }
        $this->write($store);

        return ['ok' => true];
    }

    /**
     * @return array<string, mixed>
     */
    public function runScene(string $id): array
    {
        $scene = $this->findScene($id);
        if ($scene === null) {
            return ['ok' => false, 'error' => 'Scene not found'];
        }
        return $this->withTrigger('scene', (string) ($scene['name'] ?? ''), function () use ($scene, $id) {
        $errors = [];
        $okCount = 0;
        $tried = 0;
        $kinds = $this->deviceKindMap();
        // Wave 1: on/off/brightness/setpoint for every member in parallel.
        // Wave 2: colour / CT follow-ups (also parallel). Hue gate still
        // serializes Bridged children inside the agent.
        $primary = [];
        $follow = [];
        $adaptiveApplied = [];
        foreach ($scene['actions'] as $action) {
            $deviceId = (string) ($action['id'] ?? '');
            if ($deviceId === '') {
                continue;
            }
            $kind = $kinds[$deviceId] ?? '';
            $isHeater = $kind === self::KIND_HEATER;
            $batch = ['batch' => true];
            if (empty($action['on'])) {
                $primary[] = array_merge($batch, [
                    'id' => $deviceId,
                    'command' => 'off',
                ]);
                continue;
            }
            if ($isHeater) {
                $setpoint = self::optionalCelsius($action['heating_setpoint'] ?? $action['celsius'] ?? null);
                if ($setpoint !== null) {
                    $primary[] = array_merge($batch, [
                        'id' => $deviceId,
                        'command' => 'setpoint',
                        'celsius' => $setpoint,
                    ]);
                } else {
                    $primary[] = array_merge($batch, [
                        'id' => $deviceId,
                        'command' => 'on',
                    ]);
                }
                continue;
            }
            $sentPrimary = false;
            if (array_key_exists('brightness', $action) && $action['brightness'] !== null) {
                $primary[] = array_merge($batch, [
                    'id' => $deviceId,
                    'command' => 'brightness',
                    'brightness' => (int) $action['brightness'],
                ]);
                $sentPrimary = true;
            }
            $hex = $this->normalizeHex((string) ($action['color_hex'] ?? ''));
            $adaptive = !empty($action['adaptive']);
            $kelvin = null;
            if ($adaptive) {
                $hex = null;
                $this->unpauseAdaptiveDevice($deviceId);
                $kelvin = $this->adaptiveKelvinForDevice($deviceId);
            } elseif (!empty($action['color_temp'])) {
                $kelvin = (int) $action['color_temp'];
            }
            $caps = $this->deviceControlCaps($deviceId);
            if ($hex !== null && !$caps['colorable']) {
                $hex = null;
            }
            if ($kelvin && !$caps['color_ct'] && !$adaptive) {
                $kelvin = null;
            }
            if (($hex !== null || $kelvin) && !$sentPrimary) {
                $primary[] = array_merge($batch, [
                    'id' => $deviceId,
                    'command' => 'on',
                ]);
                $sentPrimary = true;
            }
            if ($hex !== null) {
                $follow[] = array_merge($batch, [
                    'id' => $deviceId,
                    'command' => 'color',
                    'hex' => $hex,
                ]);
            } elseif ($kelvin) {
                $follow[] = [
                    'id' => $deviceId,
                    'kelvin' => (int) $kelvin,
                    'adaptive' => $adaptive,
                    'caps' => $caps,
                ];
                if ($adaptive) {
                    $adaptiveApplied[$deviceId] = (int) $kelvin;
                }
            }
            if (!$sentPrimary && $hex === null && !$kelvin) {
                $primary[] = array_merge($batch, [
                    'id' => $deviceId,
                    'command' => 'on',
                ]);
            }
        }
        $this->commandBatchParallel($primary, $errors, $okCount, $tried);
        $colorPayloads = [];
        foreach ($follow as $row) {
            if (isset($row['command'])) {
                $colorPayloads[] = $row;
                continue;
            }
            $deviceId = (string) ($row['id'] ?? '');
            $kelvin = (int) ($row['kelvin'] ?? 0);
            $adaptive = !empty($row['adaptive']);
            $caps = is_array($row['caps'] ?? null) ? $row['caps'] : $this->deviceControlCaps($deviceId);
            if (!empty($caps['color_ct'])) {
                $payload = [
                    'id' => $deviceId,
                    'command' => 'color_temp',
                    'kelvin' => $kelvin,
                    'batch' => true,
                ];
                if ($adaptive) {
                    $payload['adaptive'] = true;
                }
                $colorPayloads[] = $payload;
            } elseif (!empty($caps['colorable'])) {
                $payload = [
                    'id' => $deviceId,
                    'command' => 'color',
                    'hex' => self::kelvinToHex($kelvin),
                    'batch' => true,
                ];
                if ($adaptive) {
                    $payload['adaptive'] = true;
                }
                $colorPayloads[] = $payload;
            }
        }
        if ($colorPayloads !== []) {
            $this->commandBatchParallel($colorPayloads, $errors, $okCount, $tried);
        }
        if ($adaptiveApplied !== []) {
            $this->rememberAdaptiveApplied($adaptiveApplied);
        }
        $summary = $this->batchCommandSummary($okCount, $tried, $errors, 'Scene');
        if (!($summary['ok'] ?? false)) {
            return $summary;
        }
        $this->setActiveSceneId($id);

        return array_merge($summary, ['on' => true]);
        });
    }

    /**
     * Turn off lights this scene turns on. Lights the scene leaves off stay off.
     *
     * @return array<string, mixed>
     */
    public function stopScene(string $id): array
    {
        $scene = $this->findScene($id);
        if ($scene === null) {
            return ['ok' => false, 'error' => 'Scene not found'];
        }

        return $this->withTrigger('scene', (string) ($scene['name'] ?? ''), function () use ($scene, $id) {
        $errors = [];
        $okCount = 0;
        $tried = 0;
        $payloads = [];
        foreach ($scene['actions'] as $action) {
            $deviceId = (string) ($action['id'] ?? '');
            if ($deviceId === '' || empty($action['on'])) {
                continue;
            }
            $payloads[] = [
                'id' => $deviceId,
                'command' => 'off',
                'batch' => true,
            ];
        }
        $this->commandBatchParallel($payloads, $errors, $okCount, $tried);
        $summary = $this->batchCommandSummary($okCount, $tried, $errors, 'Scene');
        if (!($summary['ok'] ?? false)) {
            return $summary;
        }
        if ($this->load()['active_scene_id'] === $id) {
            $this->setActiveSceneId('');
        }

        return array_merge($summary, ['on' => false]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function toggleScene(string $id): array
    {
        $scene = $this->findScene($id);
        if ($scene === null) {
            return ['ok' => false, 'error' => 'Scene not found'];
        }
        $live = $this->liveDevices(6.0);
        $byId = [];
        foreach ($live['devices'] as $device) {
            if (!is_array($device)) {
                continue;
            }
            $deviceId = (string) ($device['id'] ?? '');
            if ($deviceId !== '') {
                $byId[$deviceId] = $device;
            }
        }
        $tracked = ($this->load()['active_scene_id'] ?? '') === $id;
        if ($this->sceneIsActive($scene, $byId) || $tracked) {
            return $this->stopScene($id);
        }

        return $this->runScene($id);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function saveRoom(array $input): array
    {
        $id = trim((string) ($input['id'] ?? ''));
        $name = YarboHub::normalizeDisplayName((string) ($input['name'] ?? ''), 32);
        if ($name === '') {
            return ['ok' => false, 'error' => 'Room needs a name'];
        }
        $out = $this->withStoreLock(function (array &$store) use (&$id, $name): array|false {
            if ($id === '') {
                $id = 'r' . bin2hex(random_bytes(3));
                $store['room_defs'][] = ['id' => $id, 'name' => $name];

                return ['ok' => true, 'room' => ['id' => $id, 'name' => $name]];
            }
            $found = false;
            foreach ($store['room_defs'] as $i => $def) {
                if (($def['id'] ?? '') === $id) {
                    $store['room_defs'][$i]['name'] = $name;
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                return false;
            }

            return ['ok' => true, 'room' => ['id' => $id, 'name' => $name]];
        });
        if ($out === false) {
            return ['ok' => false, 'error' => 'Unknown room'];
        }

        return is_array($out) ? $out : ['ok' => false, 'error' => 'Could not save'];
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteRoom(string $id): array
    {
        $id = trim($id);
        if ($id === '') {
            return ['ok' => false, 'error' => 'Pick a room'];
        }
        $store = $this->load();
        $store['room_defs'] = array_values(array_filter(
            $store['room_defs'],
            static fn (array $def): bool => ($def['id'] ?? '') !== $id
        ));
        foreach ($store['rooms'] as $deviceId => $roomId) {
            if ($roomId === $id) {
                unset($store['rooms'][$deviceId]);
                unset($store['groups'][$deviceId]);
            }
        }
        $store['group_defs'] = array_values(array_filter(
            $store['group_defs'],
            static fn (array $def): bool => ($def['room_id'] ?? '') !== $id
        ));
        $this->write($store);

        return ['ok' => true];
    }

    /**
     * @return array<string, mixed>
     */
    public function assignDeviceRoom(string $deviceId, string $roomId): array
    {
        $deviceId = trim($deviceId);
        $roomId = trim($roomId);
        if ($deviceId === '') {
            return ['ok' => false, 'error' => 'Pick a device'];
        }

        $out = $this->withStoreLock(function (array &$store) use ($deviceId, $roomId): array|false {
            if ($roomId === '') {
                unset($store['rooms'][$deviceId]);
                unset($store['groups'][$deviceId]);

                return ['ok' => true];
            }
            $known = false;
            foreach ($store['room_defs'] as $def) {
                if (($def['id'] ?? '') === $roomId) {
                    $known = true;
                    break;
                }
            }
            if (!$known) {
                return false;
            }
            $store['rooms'][$deviceId] = $roomId;
            $gid = (string) ($store['groups'][$deviceId] ?? '');
            if ($gid !== '' && $this->groupRoomId($store, $gid) !== $roomId) {
                unset($store['groups'][$deviceId]);
            }
            // Room assign means Show — Workbench/Light kept bouncing back to
            // Hidden after Manage because fingerprints re-hid on the next poll.
            $name = trim((string) ($store['names'][$deviceId] ?? ''));
            if ($name === '') {
                foreach ($store['last_devices'] ?? [] as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    if (trim((string) ($row['id'] ?? '')) === $deviceId) {
                        $name = trim((string) ($row['name'] ?? ''));
                        break;
                    }
                }
            }
            $hidden = is_array($store['hidden'] ?? null) ? $store['hidden'] : [];
            $store['hidden'] = $this->normalizeIdList(array_values(array_filter(
                $hidden,
                static fn (string $item): bool => $item !== $deviceId
            )));
            $keys = is_array($store['hidden_keys'] ?? null) ? $store['hidden_keys'] : [];
            $revealed = is_array($store['revealed_keys'] ?? null) ? $store['revealed_keys'] : [];
            if ($name !== '') {
                $keys = self::stripHiddenKeysForName($keys, $name);
                foreach (self::revealKeysForName($name) as $rk) {
                    if (!in_array($rk, $revealed, true)) {
                        $revealed[] = $rk;
                    }
                }
            }
            $store['hidden_keys'] = $this->normalizeHiddenKeys($keys);
            $store['revealed_keys'] = $this->normalizeHiddenKeys($revealed);

            return ['ok' => true];
        });
        if ($out === false) {
            return ['ok' => false, 'error' => 'Unknown room'];
        }

        return is_array($out) ? $out : ['ok' => false, 'error' => 'Could not save'];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function commandRoom(array $input): array
    {
        $roomId = trim((string) ($input['room_id'] ?? $input['id'] ?? ''));
        $action = strtolower(trim((string) ($input['command'] ?? $input['home_action'] ?? '')));
        if ($roomId === '' || $action === '') {
            return ['ok' => false, 'error' => 'Room and action are required'];
        }
        $known = false;
        $roomName = '';
        foreach ($this->load()['room_defs'] as $def) {
            if (($def['id'] ?? '') === $roomId) {
                $known = true;
                $roomName = (string) ($def['name'] ?? '');
                break;
            }
        }
        if (!$known) {
            return ['ok' => false, 'error' => 'Unknown room'];
        }
        $ids = $this->visibleDeviceIdsInRoom($roomId);
        if ($ids === []) {
            return ['ok' => false, 'error' => 'No devices in that room'];
        }
        $ids = $this->lightIdsAmong($ids);
        if ($action === 'brightness') {
            $ids = $this->dimmableIdsAmong($ids);
        }
        if ($action === 'adaptive') {
            $ids = $this->adaptiveIdsAmong($ids);
        }

        return $this->withTrigger('room', $roomName, function () use ($ids, $action, $input) {
            return $this->commandIdList($ids, $action, $input, 'No controllable devices', 'Room partly failed: ');
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function saveGroup(array $input): array
    {
        $id = trim((string) ($input['id'] ?? ''));
        $roomId = trim((string) ($input['room_id'] ?? ''));
        $name = YarboHub::normalizeDisplayName((string) ($input['name'] ?? ''), 32);
        if ($name === '') {
            return ['ok' => false, 'error' => 'Group needs a name'];
        }
        $creating = $id === '';
        $out = $this->withStoreLock(function (array &$store) use (&$id, &$roomId, $name): array|false {
            if ($id === '') {
                $knownRoom = false;
                foreach ($store['room_defs'] as $def) {
                    if (($def['id'] ?? '') === $roomId) {
                        $knownRoom = true;
                        break;
                    }
                }
                if (!$knownRoom) {
                    return false;
                }
                $id = 'g' . bin2hex(random_bytes(3));
                $store['group_defs'][] = ['id' => $id, 'name' => $name, 'room_id' => $roomId];

                return ['ok' => true, 'group' => ['id' => $id, 'name' => $name, 'room_id' => $roomId]];
            }
            $found = false;
            foreach ($store['group_defs'] as $i => $def) {
                if (($def['id'] ?? '') === $id) {
                    $store['group_defs'][$i]['name'] = $name;
                    $found = true;
                    $roomId = (string) ($def['room_id'] ?? $roomId);
                    break;
                }
            }
            if (!$found) {
                return false;
            }

            return ['ok' => true, 'group' => ['id' => $id, 'name' => $name, 'room_id' => $roomId]];
        });
        if ($out === false) {
            return ['ok' => false, 'error' => $creating ? 'Pick a room first' : 'Unknown group'];
        }

        return is_array($out) ? $out : ['ok' => false, 'error' => 'Could not save'];
    }

    /**
     * @return array<string, mixed>
     */
    public function deleteGroup(string $id): array
    {
        $id = trim($id);
        if ($id === '') {
            return ['ok' => false, 'error' => 'Pick a group'];
        }
        $store = $this->load();
        $store['group_defs'] = array_values(array_filter(
            $store['group_defs'],
            static fn (array $def): bool => ($def['id'] ?? '') !== $id
        ));
        foreach ($store['groups'] as $deviceId => $groupId) {
            if ($groupId === $id) {
                unset($store['groups'][$deviceId]);
            }
        }
        $this->write($store);

        return ['ok' => true];
    }

    /**
     * @return array<string, mixed>
     */
    public function assignDeviceGroup(string $deviceId, string $groupId): array
    {
        $deviceId = trim($deviceId);
        $groupId = trim($groupId);
        if ($deviceId === '') {
            return ['ok' => false, 'error' => 'Pick a device'];
        }

        $out = $this->withStoreLock(function (array &$store) use ($deviceId, $groupId): array|false {
            if ($groupId === '') {
                unset($store['groups'][$deviceId]);

                return ['ok' => true];
            }
            $roomId = $this->groupRoomId($store, $groupId);
            if ($roomId === '') {
                return false;
            }
            $store['groups'][$deviceId] = $groupId;
            $store['rooms'][$deviceId] = $roomId;

            return ['ok' => true];
        });
        if ($out === false) {
            return ['ok' => false, 'error' => 'Unknown group'];
        }

        return is_array($out) ? $out : ['ok' => false, 'error' => 'Could not save'];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function commandGroup(array $input): array
    {
        $groupId = trim((string) ($input['group_id'] ?? $input['id'] ?? ''));
        $action = strtolower(trim((string) ($input['command'] ?? $input['home_action'] ?? '')));
        if ($groupId === '' || $action === '') {
            return ['ok' => false, 'error' => 'Group and action are required'];
        }
        $groupName = '';
        foreach ($this->load()['group_defs'] as $def) {
            if (($def['id'] ?? '') === $groupId) {
                $groupName = (string) ($def['name'] ?? '');
                break;
            }
        }
        if ($groupName === '' || $this->groupRoomId($this->load(), $groupId) === '') {
            return ['ok' => false, 'error' => 'Unknown group'];
        }
        $ids = $this->visibleDeviceIdsInGroup($groupId);
        if ($ids === []) {
            return ['ok' => false, 'error' => 'No devices in that group'];
        }
        $ids = $this->lightIdsAmong($ids);
        if ($action === 'brightness') {
            $ids = $this->dimmableIdsAmong($ids);
        }
        if ($action === 'adaptive') {
            $ids = $this->adaptiveIdsAmong($ids);
        }

        return $this->withTrigger('group', $groupName, function () use ($ids, $action, $input) {
            return $this->commandIdList($ids, $action, $input, 'No controllable devices', 'Group partly failed: ');
        });
    }

    /**
     * @param list<string> $ids
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function commandIdList(array $ids, string $action, array $input, string $emptyError, string $partialPrefix): array
    {
        if ($ids === []) {
            return ['ok' => false, 'error' => $emptyError];
        }
        $ids = $this->filterCommandIds($ids, $action);
        if ($ids === []) {
            return ['ok' => false, 'error' => 'No controllable devices'];
        }
        $errors = [];
        $okCount = 0;
        $tried = 0;
        $payloads = [];
        foreach ($ids as $id) {
            $payload = ['id' => $id, 'command' => $action, 'batch' => true];
            if ($action === 'brightness' && array_key_exists('brightness', $input)) {
                $payload['brightness'] = (int) $input['brightness'];
            }
            if ($action === 'adaptive' && array_key_exists('adaptive', $input)) {
                $payload['adaptive'] = !empty($input['adaptive']);
            }
            if ($action === 'color' || $action === 'colour') {
                if (array_key_exists('hex', $input)) {
                    $payload['hex'] = $input['hex'];
                }
                if (array_key_exists('color_hex', $input)) {
                    $payload['color_hex'] = $input['color_hex'];
                }
            }
            if (($action === 'color_temp' || $action === 'kelvin') && array_key_exists('kelvin', $input)) {
                $payload['kelvin'] = (int) $input['kelvin'];
            }
            $payloads[] = $payload;
        }
        $this->commandBatchParallel($payloads, $errors, $okCount, $tried);
        $label = str_starts_with($partialPrefix, 'Room') ? 'Room'
            : (str_starts_with($partialPrefix, 'Group') ? 'Group' : 'Batch');

        return $this->batchCommandSummary($okCount, $tried, $errors, $label);
    }

    /**
     * Public entry for automation / callers that already built command payloads.
     *
     * @param list<array<string, mixed>> $payloads
     * @return array<string, mixed>
     */
    public function commandBatch(array $payloads, string $label = 'Batch'): array
    {
        $errors = [];
        $okCount = 0;
        $tried = 0;
        $this->commandBatchParallel($payloads, $errors, $okCount, $tried);

        return $this->batchCommandSummary($okCount, $tried, $errors, $label);
    }

    /**
     * Run many Home commands with Matter overlapped (curl_multi). Hue Bridged
     * children still serialize inside the agent gate; IKEA / other nodes use
     * COMMAND_SLOTS. Old PHP awaited each light, so walking the house felt like
     * one long queue.
     *
     * @param list<array<string, mixed>> $payloads
     * @param list<string> $errors
     */
    private function commandBatchParallel(array $payloads, array &$errors, int &$okCount, int &$tried): void
    {
        if ($payloads === []) {
            return;
        }
        $serial = [];
        $matter = [];
        foreach ($payloads as $payload) {
            if (!is_array($payload)) {
                continue;
            }
            $payload['batch'] = true;
            $id = trim((string) ($payload['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            if (YarboUnifi::isHomeId($id) || str_starts_with($id, YarboHisense::ID_PREFIX) || YarboTahoma::isHomeId($id) || self::isLanHomeId($id)) {
                $serial[] = $payload;
            } else {
                $matter[] = $payload;
            }
        }
        foreach ($serial as $payload) {
            $this->commandBatchRetry($payload, $errors, $okCount, $tried);
        }
        if ($matter === []) {
            return;
        }
        // One agent `commands` job per wave — Hue Bridged children serialize on
        // the Bridge gate under a shared deadline. curl_multi of 6 used to make
        // later waiters hit "Hue Bridge is busy" while the browser aborted at 20s.
        $agent = YarboMatterAgentClient::fromEnv();
        $agent->ensureStarted();
        // One wave covers a typical 20–40 light scene; avoid a second HTTP RTT.
        foreach (array_chunk($matter, 48) as $chunk) {
            $this->commandMatterWave($agent, $chunk, $errors, $okCount, $tried);
        }
    }

    /**
     * @param list<array<string, mixed>> $chunk
     * @param list<string> $errors
     */
    private function commandMatterWave(
        YarboMatterAgentClient $agent,
        array $chunk,
        array &$errors,
        int &$okCount,
        int &$tried
    ): void {
        $bodies = [];
        $meta = [];
        foreach ($chunk as $payload) {
            $built = $this->matterCommandBody($payload);
            if ($built === null) {
                $tried++;
                $errors[] = 'Device and action are required';
                continue;
            }
            $body = $built['body'];
            $body['batch'] = true;
            $bodies[] = $body;
            $meta[] = $built;
            $tried++;
        }
        if ($bodies === []) {
            return;
        }
        $budget = max(30.0, min(120.0, 8.0 + (count($bodies) * 4.0)));
        $batch = $this->matterCommandsRequest($agent, $bodies, $budget);
        $results = is_array($batch['results'] ?? null) ? $batch['results'] : [];
        // Older agents without `commands` — fall back to overlapped singles.
        if ($results === [] && YarboMatterAgentClient::isUnknownCommandError($batch)) {
            $results = $agent->requestMany($bodies, 16.0, true);
        } elseif ($results === [] && YarboMatterAgentClient::isNotRunningError($batch)) {
            // Whole-wave HTTP died (agent restart mid-room). Singles spawn/restart.
            $results = $agent->requestMany($bodies, 16.0, true);
        } elseif ($results === [] && !($batch['ok'] ?? false) && count($bodies) === 1) {
            $results = [$batch];
        }
        $retryBodies = [];
        $retryMeta = [];
        foreach ($meta as $i => $built) {
            $result = is_array($results[$i] ?? null) ? $results[$i] : ['ok' => false, 'error' => (string) ($batch['error'] ?? 'failed')];
            $applied = $this->applyMatterCommandResult($built['payload'], $built['body'], $built['action'], $result);
            if ($applied['ok'] ?? false) {
                $okCount++;
                continue;
            }
            $err = (string) ($applied['error'] ?? 'failed');
            if ($this->isTransientMatterError($err)) {
                $retryBodies[] = $built['body'] + ['batch' => true];
                $retryMeta[] = $built;
            } else {
                $errors[] = $err;
            }
        }
        if ($retryBodies === []) {
            return;
        }
        $retryBudget = max(20.0, min(60.0, 5.0 + (count($retryBodies) * 4.0)));
        $retryBatch = $this->matterCommandsRequest($agent, $retryBodies, $retryBudget);
        $retryResults = is_array($retryBatch['results'] ?? null) ? $retryBatch['results'] : [];
        if ($retryResults === [] && (
            YarboMatterAgentClient::isUnknownCommandError($retryBatch)
            || YarboMatterAgentClient::isNotRunningError($retryBatch)
        )) {
            $retryResults = $agent->requestMany($retryBodies, 16.0, true);
        }
        foreach ($retryMeta as $i => $built) {
            $result = is_array($retryResults[$i] ?? null) ? $retryResults[$i] : ['ok' => false, 'error' => 'failed'];
            $applied = $this->applyMatterCommandResult($built['payload'], $built['body'], $built['action'], $result);
            if ($applied['ok'] ?? false) {
                $okCount++;
            } else {
                $errors[] = (string) ($applied['error'] ?? 'failed');
            }
        }
    }

    /**
     * One agent `commands` wave. Single taps use request(spawn=true) so a dead
     * agent is restarted; room/group used spawn=false and toasted
     * "Matter agent is not running" when the agent was killed mid-wave (Update
     * recycle / concurrent ensureStarted). Restart and retry once.
     *
     * @param list<array<string, mixed>> $bodies
     * @return array<string, mixed>
     */
    private function matterCommandsRequest(YarboMatterAgentClient $agent, array $bodies, float $budget): array
    {
        $payload = [
            'op' => 'commands',
            'batch' => true,
            'budget_s' => $budget,
            'commands' => $bodies,
        ];
        $timeout = $budget + 15.0;
        $batch = $agent->request($payload, $timeout, false);
        $results = is_array($batch['results'] ?? null) ? $batch['results'] : [];
        if ($results !== [] || ($batch['ok'] ?? false)) {
            return $batch;
        }
        if (
            YarboMatterAgentClient::isNotRunningError($batch)
            || YarboMatterAgentClient::isUnknownCommandError($batch)
            || $this->isTransientMatterError((string) ($batch['error'] ?? ''))
        ) {
            $agent->forceRestart();
            $batch = $agent->request($payload, $timeout, false);
            $results = is_array($batch['results'] ?? null) ? $batch['results'] : [];
            if ($results !== [] || ($batch['ok'] ?? false) || !YarboMatterAgentClient::isNotRunningError($batch)) {
                return $batch;
            }
            return $agent->request($payload, $timeout, true);
        }

        return $batch;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{payload: array<string, mixed>, body: array<string, mixed>, action: string, id: string, kind: string}|null
     */
    private function matterCommandBody(array $payload): ?array
    {
        $id = trim((string) ($payload['id'] ?? ''));
        $action = strtolower(trim((string) ($payload['command'] ?? $payload['home_action'] ?? '')));
        if ($action === 'colour' || $action === 'set_color' || $action === 'set_colour') {
            $action = 'color';
        }
        if ($action === 'colour_temp' || $action === 'kelvin') {
            $action = 'color_temp';
        }
        if ($id === '' || $action === '') {
            return null;
        }
        $kind = strtolower(trim((string) ($payload['kind'] ?? $payload['device_kind'] ?? '')));
        if ($kind === '') {
            $kind = $this->deviceKindMap()[$id] ?? '';
        }
        $body = ['op' => 'command', 'id' => $id, 'action' => $action];
        if ($kind !== '') {
            $body['kind'] = $kind;
        }
        if ($action === 'brightness' && array_key_exists('brightness', $payload)) {
            $body['brightness'] = (int) $payload['brightness'];
        }
        if ($action === 'color') {
            $hex = $this->normalizeHex((string) ($payload['hex'] ?? $payload['color_hex'] ?? ''));
            if ($hex !== null) {
                $body['hex'] = $hex;
            }
            if (!isset($body['hex'])) {
                return null;
            }
        }
        if (($action === 'color_temp' || $action === 'kelvin') && array_key_exists('kelvin', $payload)) {
            $body['kelvin'] = max(1500, min(8000, (int) $payload['kelvin']));
        }
        if (!empty($payload['adaptive'])) {
            $body['adaptive'] = true;
        }

        return [
            'payload' => $payload,
            'body' => $body,
            'action' => $action,
            'id' => $id,
            'kind' => $kind,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $body
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private function applyMatterCommandResult(array $payload, array $body, string $action, array $result): array
    {
        $id = trim((string) ($payload['id'] ?? $body['id'] ?? ''));
        if (!($result['ok'] ?? false)) {
            return ['ok' => false, 'error' => $this->friendlyMatterError((string) ($result['error'] ?? 'Command failed'))];
        }
        $patch = $this->commandStatePatch($id, $action, $body, $result);
        if ($patch !== []) {
            $this->patchCachedDeviceState($id, $patch);
        }
        $out = ['ok' => true] + $patch;
        $this->rememberCommandTrigger($id, $action, $payload, $out);

        return $out;
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string> $errors
     */
    private function commandBatchRetry(array $payload, array &$errors, int &$okCount, int &$tried): void
    {
        $tried++;
        $result = $this->command($payload);
        if ($result['ok'] ?? false) {
            $okCount++;

            return;
        }
        $err = (string) ($result['error'] ?? 'failed');
        if ($this->isTransientMatterError($err)) {
            $result = $this->command($payload);
            if ($result['ok'] ?? false) {
                $okCount++;

                return;
            }
            $err = (string) ($result['error'] ?? $err);
        }
        $errors[] = $err;
    }

    /**
     * @param list<string> $errors
     * @return array<string, mixed>
     */
    private function batchCommandSummary(int $okCount, int $tried, array $errors, string $label): array
    {
        if ($tried === 0) {
            return ['ok' => false, 'error' => 'No controllable devices'];
        }
        if ($errors === []) {
            return ['ok' => true, 'ok_count' => $okCount, 'tried' => $tried];
        }
        $softOnly = $errors !== [] && array_reduce(
            $errors,
            static fn (bool $carry, string $err): bool => $carry && self::isSoftRoomControlError($err),
            true
        );
        // Big Hue scenes often get a couple of busy/timeouts after most lights
        // already switched — treat majority success as ok with a soft warning.
        // A leftover / rematch Hue endpoint also must not toast "Room partly
        // failed" when the real lights already moved.
        if ($okCount > 0 && ($softOnly || $okCount * 10 >= $tried * 7)) {
            return [
                'ok' => true,
                'partial' => true,
                'ok_count' => $okCount,
                'tried' => $tried,
                'warning' => $label . ' mostly worked (' . $okCount . '/' . $tried . '): ' . $errors[0],
            ];
        }

        return [
            'ok' => false,
            'error' => $label . ' partly failed: ' . $errors[0],
            'ok_count' => $okCount,
            'tried' => $tried,
        ];
    }

    /**
     * Rematch / leftover Hue rows and sensor-like misses are not a room failure
     * when other lights already switched.
     */
    public static function isSoftRoomControlError(string $error): bool
    {
        $err = strtolower($error);

        return str_contains($err, 'could not control that hue light')
            || str_contains($err, 'look for devices')
            || str_contains($err, 'not a real light')
            || str_contains($err, 'hue switch, not a light')
            || str_contains($err, 'still being read from the hue bridge')
            || str_contains($err, 'binary_sensor')
            || str_contains($err, 'that is a sensor');
    }

    private function isTransientMatterError(string $error): bool
    {
        $err = strtolower($error);

        return str_contains($err, 'busy')
            || str_contains($err, 'timed out')
            || str_contains($err, 'timeout')
            || str_contains($err, 'reconnecting')
            || str_contains($err, 'try again')
            || str_contains($err, 'matter agent is not running');
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function withTrigger(string $via, string $name, callable $fn): mixed
    {
        $prev = $this->commandTrigger;
        $this->commandTrigger = ['via' => $via, 'name' => $name];
        try {
            return $fn();
        } finally {
            $this->commandTrigger = $prev;
        }
    }

    public function recordLastTrigger(string $id, bool $on, string $via = 'home', string $name = '', ?int $at = null): void
    {
        $id = trim($id);
        if ($id === '' || !$this->recordsLastTrigger($id)) {
            return;
        }
        $via = strtolower(trim($via));
        if (!in_array($via, ['home', 'room', 'group', 'scene', 'automation', 'elsewhere'], true)) {
            $via = 'home';
        }
        $name = YarboHub::normalizeDisplayName($name, 48);
        $at = $at ?? time();
        $store = $this->load();
        $all = is_array($store['last_trigger'] ?? null) ? $store['last_trigger'] : [];
        $all[$id] = [
            'on' => $on,
            'at' => $at,
            'via' => $via,
            'name' => $name,
            'text' => self::lastTriggerText($on, $via, $name, $at, $this->triggerTimezone()),
        ];
        if (count($all) > 300) {
            uasort($all, static fn (array $a, array $b): int => ((int) ($a['at'] ?? 0)) <=> ((int) ($b['at'] ?? 0)));
            $all = array_slice($all, -250, null, true);
        }
        $store['last_trigger'] = $all;
        $this->write($store);
    }

    public static function lastTriggerText(bool $on, string $via, string $name, int $at, string $timezone = 'Europe/Zurich'): string
    {
        $state = $on ? 'On' : 'Off';
        if ($via === 'elsewhere') {
            return $state . ' by something else (Apple Home or a switch)';
        }
        $who = match ($via) {
            'scene' => $name !== '' ? 'scene ' . $name : 'a scene',
            'automation' => $name !== '' ? 'automation ' . $name : 'an automation',
            'room' => $name !== '' ? 'room ' . $name : 'the room',
            'group' => $name !== '' ? 'group ' . $name : 'the group',
            default => 'Home',
        };
        $when = self::lastTriggerClock($at, $timezone);

        return $state . ' by ' . $who . ($when !== '' ? ' · ' . $when : '');
    }

    /**
     * @param array<string, mixed>|null $trig
     * @return array{on: bool, at: int, via: string, name: string, text: string}|null
     */
    private function publicLastTrigger(?array $trig, bool $on, string $kind): ?array
    {
        $kind = strtolower(trim($kind));
        if (in_array($kind, ['sensor', 'camera', 'door', 'hub', 'switch'], true)) {
            return null;
        }
        if ($trig === null) {
            return null;
        }
        $via = strtolower(trim((string) ($trig['via'] ?? 'home')));
        $name = (string) ($trig['name'] ?? '');
        $at = (int) ($trig['at'] ?? 0);
        if ((bool) ($trig['on'] ?? false) !== $on) {
            return [
                'on' => $on,
                'at' => 0,
                'via' => 'elsewhere',
                'name' => '',
                'text' => self::lastTriggerText($on, 'elsewhere', '', 0, $this->triggerTimezone()),
            ];
        }
        $text = trim((string) ($trig['text'] ?? ''));
        if ($text === '') {
            $text = self::lastTriggerText($on, $via, $name, $at, $this->triggerTimezone());
        }

        return [
            'on' => $on,
            'at' => $at,
            'via' => $via,
            'name' => $name,
            'text' => $text,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $result
     */
    private function rememberCommandTrigger(string $id, string $action, array $input, array $result): void
    {
        if (!$this->recordsLastTrigger($id) || !empty($input['adaptive'])) {
            return;
        }
        $on = $this->triggerOnFromCommand($action, $input, $result);
        if ($on === null) {
            return;
        }
        $via = trim((string) ($input['trigger_via'] ?? $this->commandTrigger['via'] ?? 'home'));
        $name = trim((string) ($input['trigger_name'] ?? $this->commandTrigger['name'] ?? ''));
        $this->recordLastTrigger($id, $on, $via !== '' ? $via : 'home', $name);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $result
     */
    private function triggerOnFromCommand(string $action, array $input, array $result): ?bool
    {
        if (array_key_exists('on', $result)) {
            if (in_array($action, ['on', 'off', 'toggle', 'brightness'], true)) {
                return (bool) $result['on'];
            }

            return null;
        }
        if ($action === 'on') {
            return true;
        }
        if ($action === 'off') {
            return false;
        }
        if ($action === 'brightness') {
            $pct = (int) ($input['brightness'] ?? $result['brightness'] ?? -1);

            return $pct < 0 ? null : $pct > 0;
        }

        return null;
    }

    private function recordsLastTrigger(string $id): bool
    {
        $parsed = YarboUnifi::parseHomeId($id);
        if ($parsed !== null) {
            $kind = (string) ($parsed['kind'] ?? '');

            return $kind === YarboUnifi::KIND_LIGHT || $kind === YarboUnifi::KIND_RELAY;
        }
        $kind = strtolower(trim((string) ($this->deviceKindMap()[$id] ?? self::KIND_LIGHT)));

        return !in_array($kind, ['sensor', 'camera', 'door', 'hub', 'switch'], true);
    }

    /**
     * @return array<string, string>
     */
    private function normalizeContactKind(mixed $raw): array
    {
        $out = [];
        if (!is_array($raw)) {
            return $out;
        }
        foreach ($raw as $id => $role) {
            $id = trim((string) $id);
            if ($id === '') {
                continue;
            }
            $out[$id] = self::normalizeContactRole($role);
        }

        return $out;
    }

    /**
     * @param mixed $raw
     * @return array<string, array{on: bool, at: int, via: string, name: string, text: string}>
     */
    private function normalizeLastTrigger(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $tz = $this->triggerTimezone();
        $out = [];
        foreach ($raw as $id => $row) {
            $id = trim((string) $id);
            if ($id === '' || !is_array($row)) {
                continue;
            }
            $on = !empty($row['on']);
            $via = strtolower(trim((string) ($row['via'] ?? 'home')));
            if (!in_array($via, ['home', 'room', 'group', 'scene', 'automation', 'elsewhere'], true)) {
                $via = 'home';
            }
            $name = YarboHub::normalizeDisplayName((string) ($row['name'] ?? ''), 48);
            $at = isset($row['at']) && is_numeric($row['at']) ? (int) $row['at'] : 0;
            $out[$id] = [
                'on' => $on,
                'at' => $at,
                'via' => $via,
                'name' => $name,
                'text' => self::lastTriggerText($on, $via, $name, $at, $tz),
            ];
        }

        return $out;
    }

    private function triggerTimezone(): string
    {
        try {
            $name = (new YarboHomeAutomations($this->projectRoot))->timezoneName();
        } catch (\Throwable) {
            $name = 'Europe/Zurich';
        }

        return $name !== '' ? $name : 'Europe/Zurich';
    }

    public static function lastTriggerClock(int $at, string $timezone = 'Europe/Zurich'): string
    {
        if ($at <= 0) {
            return '';
        }
        try {
            $tz = new \DateTimeZone($timezone !== '' ? $timezone : 'Europe/Zurich');
        } catch (\Exception) {
            $tz = new \DateTimeZone('Europe/Zurich');
        }
        $when = (new \DateTimeImmutable('@' . $at))->setTimezone($tz);
        $now = new \DateTimeImmutable('now', $tz);
        if ($when->format('Y-m-d') === $now->format('Y-m-d')) {
            return $when->format('H:i');
        }

        return $when->format('j M H:i');
    }

    /**
     * Tiny Doors-tile caption: "Last change 14:32" / "Last change 2 Nov 18:04".
     * $open is kept for callers; the caption no longer says Opened/Closed.
     */
    public static function openChangedText(bool $open, int $at, string $timezone = 'Europe/Zurich'): string
    {
        unset($open);
        if ($at <= 0) {
            return '';
        }
        $when = self::lastTriggerClock($at, $timezone);
        if ($when === '') {
            return '';
        }

        return 'Last change ' . $when;
    }

    /**
     * Tiny Home-tile caption for motion sensors: "Last motion 14:32".
     */
    public static function motionChangedText(int $at, string $timezone = 'Europe/Zurich'): string
    {
        if ($at <= 0) {
            return '';
        }
        $when = self::lastTriggerClock($at, $timezone);
        if ($when === '') {
            return '';
        }

        return 'Last motion ' . $when;
    }

    /**
     * Compact PaperMono ACCESS caption — clock only, no "Last change" prefix.
     * Today: "14:32". Earlier this year: "2 Nov". Older: "2 Nov 25".
     */
    public static function openChangedShort(int $at, string $timezone = 'Europe/Zurich'): string
    {
        if ($at <= 0) {
            return '';
        }
        try {
            $tz = new \DateTimeZone($timezone !== '' ? $timezone : 'Europe/Zurich');
        } catch (\Exception) {
            $tz = new \DateTimeZone('Europe/Zurich');
        }
        $when = (new \DateTimeImmutable('@' . $at))->setTimezone($tz);
        $now = new \DateTimeImmutable('now', $tz);
        if ($when->format('Y-m-d') === $now->format('Y-m-d')) {
            return $when->format('H:i');
        }
        if ($when->format('Y') === $now->format('Y')) {
            return $when->format('j M');
        }

        return $when->format('j M y');
    }

    /**
     * @param mixed $raw
     * @return array<string, array{open: bool, at: int}>
     */
    private function normalizeOpenChanged(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $id => $row) {
            $id = trim((string) $id);
            if ($id === '' || !is_array($row)) {
                continue;
            }
            if (!array_key_exists('open', $row) || ($row['open'] !== true && $row['open'] !== false && $row['open'] !== 0 && $row['open'] !== 1 && $row['open'] !== '0' && $row['open'] !== '1')) {
                continue;
            }
            $at = isset($row['at']) && is_numeric($row['at']) ? (int) $row['at'] : 0;
            if ($at < 0) {
                $at = 0;
            }
            $entry = [
                'open' => (bool) $row['open'],
                'at' => $at,
            ];
            if (!empty($row['observed'])) {
                $entry['observed'] = true;
            }
            $out[$id] = $entry;
        }

        return $out;
    }

    /**
     * Last Open↔Closed time for door/window contacts (Doors tile and Home room tiles).
     * Prefer UniFi timestamps that track the contact/DPS (Protect openStatusChangedAt,
     * Access door-position stamps). Access unlock last_activity is ignored — remotes
     * and push buttons still move the door-position sensor. When Access has no DPS
     * stamp, remember Open↔Closed flips the panel observes between polls.
     *
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $store
     * @return list<array<string, mixed>>
     */
    private function applyOpenChanged(array $rows, array $store): array
    {
        $all = is_array($store['open_changed'] ?? null) ? $store['open_changed'] : [];
        $tz = $this->triggerTimezone();
        $now = time();
        $dirty = false;
        // Drop Access unlock-based stamps from before DPS-only Last change (4.0.230).
        if ((int) ($store['open_changed_dps_v'] ?? 0) < 1) {
            foreach (array_keys($all) as $id) {
                $id = (string) $id;
                if (str_starts_with($id, 'unifi:door:') || str_starts_with($id, 'unifi:hub:')) {
                    unset($all[$id]);
                    $dirty = true;
                }
            }
            $store['open_changed_dps_v'] = 1;
            $dirty = true;
        }
        foreach ($rows as &$row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $open = $row['open'] ?? null;
            if ($open !== true && $open !== false) {
                continue;
            }
            $reported = isset($row['open_changed_at']) && is_numeric($row['open_changed_at'])
                ? (int) $row['open_changed_at']
                : 0;
            if ($reported < 0) {
                $reported = 0;
            }
            // Access controller DPS: only trust a real door-position change stamp, never unlock activity.
            $accessDps = !empty($row['has_dps']) && empty($row['has_open']);
            $prev = is_array($all[$id] ?? null) ? $all[$id] : null;
            $prevAt = (int) ($prev['at'] ?? 0);
            $prevOpen = array_key_exists('open', $prev ?? []) ? (bool) $prev['open'] : null;
            if ($reported > 0) {
                // Controller knows the real last change — use it even on first sight.
                if ($prev === null || $prevOpen !== $open || $prevAt !== $reported) {
                    $all[$id] = ['open' => $open, 'at' => $reported];
                    $dirty = true;
                }
            } elseif ($prev === null) {
                // No UniFi stamp yet: seed state, hide caption until a real edge.
                $all[$id] = ['open' => $open, 'at' => 0];
                $dirty = true;
            } elseif ($prevOpen !== $open) {
                // DPS (or Protect) open state flipped — stamp now (covers remote / button opens).
                $all[$id] = ['open' => $open, 'at' => $now];
                $dirty = true;
            } elseif ($accessDps && $prevAt > 0 && $reported < 1 && empty($prev['observed'])) {
                // Legacy unlock stamp with no DPS report: drop until the next DPS edge.
                $all[$id] = ['open' => $open, 'at' => 0];
                $dirty = true;
            }
            if (isset($all[$id]) && $reported < 1 && (int) ($all[$id]['at'] ?? 0) > 0) {
                $all[$id]['observed'] = true;
            }
            $at = (int) ($all[$id]['at'] ?? 0);
            if ($at > 0) {
                $row['open_changed_at'] = $at;
                $row['open_changed_text'] = self::openChangedText($open, $at, $tz);
            } else {
                unset($row['open_changed_at'], $row['open_changed_text']);
            }
        }
        unset($row);
        if ($dirty) {
            if (count($all) > 400) {
                uasort($all, static fn (array $a, array $b): int => ((int) ($a['at'] ?? 0)) <=> ((int) ($b['at'] ?? 0)));
                $all = array_slice($all, -300, null, true);
            }
            $fresh = $this->load();
            $fresh['open_changed'] = $all;
            $fresh['open_changed_dps_v'] = 1;
            $this->write($fresh);
        }

        return $rows;
    }

    /**
     * @param mixed $raw
     * @return array<string, array{motion: bool, at: int}>
     */
    private function normalizeMotionChanged(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $id => $row) {
            $id = trim((string) $id);
            if ($id === '' || !is_array($row)) {
                continue;
            }
            if (!array_key_exists('motion', $row)
                || ($row['motion'] !== true && $row['motion'] !== false && $row['motion'] !== 0 && $row['motion'] !== 1
                    && $row['motion'] !== '0' && $row['motion'] !== '1')) {
                continue;
            }
            $at = isset($row['at']) && is_numeric($row['at']) ? (int) $row['at'] : 0;
            if ($at < 0) {
                $at = 0;
            }
            $out[$id] = [
                'motion' => (bool) $row['motion'],
                'at' => $at,
            ];
        }

        return $out;
    }

    /**
     * Last motion time for Home tiles (PIR, occupancy, floodlight motion, cameras).
     * Prefer controller motion_at / lastMotion. When that is missing (Matter occupancy
     * only reports live occupancy), remember the rising edge between polls and keep the
     * stamp after motion clears so "Last motion …" stays visible.
     *
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $store
     * @return list<array<string, mixed>>
     */
    private function applyMotionChanged(array $rows, array $store): array
    {
        $all = is_array($store['motion_changed'] ?? null) ? $store['motion_changed'] : [];
        $tz = $this->triggerTimezone();
        $now = time();
        $dirty = false;
        foreach ($rows as &$row) {
            if (!is_array($row)) {
                continue;
            }
            if (empty($row['has_motion'])) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $motion = $row['motion'] ?? null;
            if ($motion !== true && $motion !== false) {
                // Cameras may only expose motion_at / detect stamps without a live boolean.
                $motion = null;
            }
            $reported = isset($row['motion_at']) && is_numeric($row['motion_at'])
                ? (int) $row['motion_at']
                : 0;
            if ($reported < 0) {
                $reported = 0;
            }
            $prev = is_array($all[$id] ?? null) ? $all[$id] : null;
            $prevAt = (int) ($prev['at'] ?? 0);
            $prevMotion = array_key_exists('motion', $prev ?? []) ? (bool) $prev['motion'] : null;

            if ($reported > 0) {
                if ($prev === null) {
                    $all[$id] = ['motion' => $motion === true, 'at' => $reported];
                    $dirty = true;
                } elseif ($motion === true && $prevMotion !== true) {
                    // Rising edge — take the controller stamp.
                    $all[$id] = ['motion' => true, 'at' => $reported];
                    $dirty = true;
                } elseif ($motion === false && ($prevMotion !== false || $prevAt !== $reported)) {
                    // Idle: UniFi lastMotion stays authoritative after clear.
                    $all[$id] = ['motion' => false, 'at' => $reported];
                    $dirty = true;
                } elseif ($motion === null && $prevAt !== $reported) {
                    $all[$id] = ['motion' => (bool) ($prev['motion'] ?? false), 'at' => $reported];
                    $dirty = true;
                } elseif ($motion === true && $prevMotion === true && $prevAt <= 0) {
                    $all[$id] = ['motion' => true, 'at' => $reported];
                    $dirty = true;
                }
                // While motion stays true, keep the first stamp (Matter re-stamps every poll).
            } elseif ($motion === true) {
                if ($prev === null || $prevMotion !== true || $prevAt <= 0) {
                    $all[$id] = ['motion' => true, 'at' => $now];
                    $dirty = true;
                }
            } elseif ($prev === null) {
                $all[$id] = ['motion' => false, 'at' => 0];
                $dirty = true;
            } elseif ($prevMotion !== false) {
                $all[$id] = ['motion' => false, 'at' => $prevAt];
                $dirty = true;
            }

            $at = (int) ($all[$id]['at'] ?? 0);
            if ($at > 0) {
                $row['motion_changed_at'] = $at;
                $row['motion_changed_text'] = self::motionChangedText($at, $tz);
                // Keep motion_at filled when the live source cleared it (Matter idle).
                if ($reported < 1) {
                    $row['motion_at'] = $at;
                }
            } else {
                unset($row['motion_changed_at'], $row['motion_changed_text']);
            }
        }
        unset($row);
        if ($dirty) {
            if (count($all) > 400) {
                uasort($all, static fn (array $a, array $b): int => ((int) ($a['at'] ?? 0)) <=> ((int) ($b['at'] ?? 0)));
                $all = array_slice($all, -300, null, true);
            }
            $fresh = $this->load();
            $fresh['motion_changed'] = $all;
            $this->write($fresh);
        }

        return $rows;
    }

    /**
     * Room and group On/Off only switch lights (Hue, Matter bulbs, UniFi floodlights).
     * Cameras, sensors, heaters, vacuums, relays, plugs, and switches are not lights.
     *
     * @param array<string, mixed> $device
     */
    public static function isRoomLight(array $device): bool
    {
        $id = trim((string) ($device['id'] ?? ''));
        $kind = strtolower(trim((string) ($device['kind'] ?? '')));
        $parsed = $id !== '' ? YarboUnifi::parseHomeId($id) : null;
        $isUnifi = $parsed !== null || strtolower((string) ($device['source'] ?? '')) === YarboUnifi::SOURCE;
        if ($isUnifi) {
            if ($parsed !== null) {
                $kind = strtolower((string) ($parsed['kind'] ?? $kind));
            }

            return $kind === self::KIND_LIGHT;
        }

        if ($kind === '' || $kind === self::KIND_LIGHT) {
            return true;
        }
        // Controllable Hue wall-switch relays count as lights for the green name tile.
        return $kind === self::KIND_SWITCH && !empty($device['has_on_off'])
            && YarboMatterFabric::switchRowIsLoadRelay($device);

    }

    /**
     * Room headers stay fully green only when a light is on.
     *
     * @param array<string, mixed> $device
     */
    public static function countsTowardRoomOn(array $device): bool
    {
        return self::isRoomLight($device);
    }

    /**
     * Plugs and relays light their own tiles when on, but must not paint the room row.
     * Collapsed rooms still get a green name-dot via has_active.
     *
     * @param array<string, mixed> $device
     */
    public static function isRoomOutlet(array $device): bool
    {
        $id = trim((string) ($device['id'] ?? ''));
        $kind = strtolower(trim((string) ($device['kind'] ?? '')));
        $parsed = $id !== '' ? YarboUnifi::parseHomeId($id) : null;
        $isUnifi = $parsed !== null || strtolower((string) ($device['source'] ?? '')) === YarboUnifi::SOURCE;
        if ($isUnifi) {
            if ($parsed !== null) {
                $kind = strtolower((string) ($parsed['kind'] ?? $kind));
            }

            return $kind === YarboUnifi::KIND_RELAY;
        }

        return $kind === self::KIND_PLUG || $kind === 'relay';
    }

    /**
     * Working vacuum (Cleaning / Emptying / …) greens the room name-dot like a plug,
     * without painting the full room tile (that stays lights-only).
     *
     * @param array<string, mixed> $device
     */
    public static function isRoomVacuum(array $device): bool
    {
        return strtolower(trim((string) ($device['kind'] ?? ''))) === self::KIND_VACUUM;
    }

    /**
     * Green name-dot on a room/group when a light, plug, relay, or vacuum is on.
     *
     * @param array<string, mixed> $device
     */
    public static function countsTowardRoomActiveDot(array $device): bool
    {
        if (empty($device['on'])) {
            return false;
        }

        return self::isRoomLight($device) || self::isRoomOutlet($device) || self::isRoomVacuum($device);
    }

    /**
     * Match the website: sensors/cameras are not On/Off, and Access doors only unlock.
     */
    public static function deviceAcceptsCommand(string $id, string $action, ?string $kind = null): bool
    {
        $action = strtolower(trim($action));
        if ($action === 'colour') {
            $action = 'color';
        }
        if ($action === 'kelvin') {
            $action = 'color_temp';
        }
        $parsed = YarboUnifi::parseHomeId($id);
        if ($parsed !== null) {
            $kind = $parsed['kind'];
            if ($kind === YarboUnifi::KIND_SENSOR || $kind === YarboUnifi::KIND_CAMERA) {
                return false;
            }
            if ($kind === YarboUnifi::KIND_DOOR || $kind === YarboUnifi::KIND_HUB) {
                return in_array($action, ['unlock', 'lock', 'open', 'close', 'stop'], true);
            }
            if ($kind === YarboUnifi::KIND_LIGHT || $kind === YarboUnifi::KIND_RELAY) {
                return in_array($action, ['on', 'off', 'toggle'], true);
            }

            return false;
        }
        if (str_starts_with($id, YarboHisense::ID_PREFIX) || $kind === self::KIND_TV) {
            return in_array($action, ['on', 'off', 'toggle', 'input', 'volume', 'volume_up', 'volume_down', 'mute', 'volume_mute'], true);
        }
        if (self::isLanHomeId($id)) {
            return in_array($action, ['on', 'off', 'toggle'], true);
        }
        if (YarboTahoma::isHomeId($id) || $kind === self::KIND_COVER) {
            return in_array($action, [
                'on', 'off', 'toggle', 'open', 'close', 'stop', 'my',
                'brightness', 'position', 'set_position', 'open_pct',
            ], true);
        }
        if ($kind === self::KIND_BUTTON) {
            return false;
        }
        $kind = strtolower(trim((string) $kind));
        if (in_array($action, ['start', 'dock', 'pause', 'resume', 'mop', 'vacuum', 'select_areas'], true)) {
            return $kind === '' || $kind === self::KIND_VACUUM;
        }
        if ($kind === '') {
            $kind = self::KIND_LIGHT;
        }
        if (in_array($kind, ['camera', 'sensor', 'door', 'hub', self::KIND_BUTTON], true)) {
            return false;
        }
        if ($kind === self::KIND_SWITCH) {
            // Hue wall-switch relays are On/Off actuators named "switch".
            return in_array($action, ['on', 'off', 'toggle'], true);
        }
        if ($kind === self::KIND_TV) {
            return in_array($action, ['on', 'off', 'toggle', 'input'], true);
        }
        if ($kind === self::KIND_HEATER) {
            return in_array($action, ['on', 'off', 'toggle', 'setpoint', 'temperature', 'heating_setpoint'], true);
        }
        if ($kind === self::KIND_VACUUM) {
            return in_array($action, [
                'on', 'off', 'toggle', 'start', 'stop', 'pause', 'resume', 'dock',
                'mop', 'vacuum', 'select_areas',
            ], true);
        }
        if ($kind === self::KIND_LIGHT) {
            return in_array($action, ['on', 'off', 'toggle', 'brightness', 'color', 'color_temp', 'pulse', 'adaptive'], true);
        }
        // Plugs/relays: On/Off only — Hue often types them as lights; never accept dim/colour.
        if (in_array($kind, [self::KIND_PLUG, 'relay'], true)) {
            return in_array($action, ['on', 'off', 'toggle'], true);
        }

        return in_array($action, ['on', 'off', 'toggle', 'brightness', 'color', 'color_temp'], true);
    }

    /**
     * Live dim/colour flags from the last Matter snapshot. Missing rows look like a plain on/off light.
     *
     * @return array{kind: string, dimmable: bool, colorable: bool, color_ct: bool}
     */
    public function deviceControlCaps(string $id): array
    {
        $id = trim($id);
        $row = [];
        foreach ($this->readDeviceCache($this->projectRoot . '/data/home-nodes-cache.json') as $one) {
            if (is_array($one) && trim((string) ($one['id'] ?? '')) === $id) {
                $row = $one;
                break;
            }
        }
        if ($row === []) {
            foreach ($this->load()['last_devices'] ?? [] as $one) {
                if (is_array($one) && trim((string) ($one['id'] ?? '')) === $id) {
                    $row = $one;
                    break;
                }
            }
        }
        if ($row !== [] && !self::isLanHomeId($id)) {
            $row = YarboMatterFabric::reclassifyRow($row);
        }
        $kind = strtolower(trim((string) ($row['kind'] ?? self::KIND_LIGHT)));
        if ($kind === '') {
            $kind = self::KIND_LIGHT;
        }

        return [
            'kind' => $kind,
            'dimmable' => !empty($row['dimmable']),
            'colorable' => !empty($row['colorable']) || !empty($row['color_hs']) || !empty($row['color_xy']),
            'color_ct' => !empty($row['color_ct']),
        ];
    }

    /**
     * @param list<string> $ids
     * @return list<string>
     */
    public function filterCommandIds(array $ids, string $action): array
    {
        $kinds = $this->deviceKindMap();
        $out = [];
        foreach ($ids as $id) {
            $id = trim((string) $id);
            if ($id === '') {
                continue;
            }
            $cached = $this->cachedDeviceRow($id);
            if (is_array($cached) && self::looksLikeLeftoverHueEndpoint($cached)) {
                continue;
            }
            if (is_array($cached) && array_key_exists('has_on_off', $cached) && $cached['has_on_off'] === false
                && in_array($action, ['on', 'off', 'toggle', 'brightness', 'color', 'color_temp', 'adaptive', 'pulse'], true)) {
                continue;
            }
            $kind = is_array($cached) ? (string) ($cached['kind'] ?? '') : '';
            if ($kind === '') {
                $kind = $kinds[$id] ?? null;
            }
            if (self::deviceAcceptsCommand($id, $action, $kind)) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /**
     * Cache-only device rows for the automations runner (no agent wait).
     *
     * @return list<array<string, mixed>>
     */
    public function automationDevices(): array
    {
        $local = $this->localHomeDevices();
        $cache = $this->readDeviceCache($this->projectRoot . '/data/home-nodes-cache.json');
        $devices = $cache !== []
            ? self::overlayDeviceStates($local['devices'], $cache)
            : $local['devices'];
        $devices = $this->mergeUnifiDevices($devices, true);
        $devices = $this->mergeLanDevices($devices);
        $out = [];
        foreach ($devices as $device) {
            if (!is_array($device)) {
                continue;
            }
            $id = trim((string) ($device['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            // Automations edge on live open/closed from the door-position sensor (not unlock
            // last_activity / Last change stamps). Fall back to dps / dps_label when needed.
            $open = self::automationOpenState($device);
            $hasDps = !empty($device['has_dps'])
                || trim((string) ($device['dps'] ?? '')) !== ''
                || trim((string) ($device['dps_label'] ?? '')) !== ''
                || (string) ($device['product'] ?? '') === 'Door position sensor'
                || str_starts_with((string) ($device['native_id'] ?? ''), 'dps-');
            $row = [
                'id' => $id,
                'name' => (string) ($device['name'] ?? $id),
                'kind' => (string) ($device['kind'] ?? self::KIND_LIGHT),
                'source' => (string) ($device['source'] ?? ''),
                'vendor' => (string) ($device['vendor'] ?? ''),
                'product' => (string) ($device['product'] ?? ''),
                'on' => YarboMatterFabric::attrBool($device['on'] ?? false),
                'open' => $open,
                'motion' => array_key_exists('motion', $device) && $device['motion'] !== null ? (bool) $device['motion'] : null,
                'has_open' => !empty($device['has_open']) || $hasDps || ((string) ($device['kind'] ?? '') === 'door')
                    || ((string) ($device['kind'] ?? '') === 'hub'),
                'has_motion' => !empty($device['has_motion'])
                    || ((string) ($device['kind'] ?? '') === 'camera' && (string) ($device['source'] ?? '') === 'unifi'),
                'has_dps' => $hasDps,
                'motion_at' => isset($device['motion_at']) && is_numeric($device['motion_at'])
                    ? (int) $device['motion_at']
                    : 0,
                'press_at' => isset($device['press_at']) && is_numeric($device['press_at'])
                    ? (int) $device['press_at']
                    : 0,
                'press_gesture' => (string) ($device['press_gesture'] ?? ''),
                'inputs' => is_array($device['inputs'] ?? null) ? $device['inputs'] : [],
                'input' => (string) ($device['input'] ?? ''),
                'input_name' => (string) ($device['input_name'] ?? ''),
                'needs_pin' => !empty($device['needs_pin']),
                'person' => !empty($device['person']),
                'vehicle' => !empty($device['vehicle']),
                'animal' => !empty($device['animal']),
                'package' => !empty($device['package']),
                'line_crossing' => !empty($device['line_crossing']),
                'detect_person_at' => isset($device['detect_person_at']) && is_numeric($device['detect_person_at'])
                    ? (int) $device['detect_person_at'] : 0,
                'detect_vehicle_at' => isset($device['detect_vehicle_at']) && is_numeric($device['detect_vehicle_at'])
                    ? (int) $device['detect_vehicle_at'] : 0,
                'detect_animal_at' => isset($device['detect_animal_at']) && is_numeric($device['detect_animal_at'])
                    ? (int) $device['detect_animal_at'] : 0,
                'detect_package_at' => isset($device['detect_package_at']) && is_numeric($device['detect_package_at'])
                    ? (int) $device['detect_package_at'] : 0,
                'detect_line_crossing_at' => isset($device['detect_line_crossing_at']) && is_numeric($device['detect_line_crossing_at'])
                    ? (int) $device['detect_line_crossing_at'] : 0,
                'temperature' => isset($device['temperature']) && is_numeric($device['temperature'])
                    ? (float) $device['temperature']
                    : (isset($device['local_temperature']) && is_numeric($device['local_temperature'])
                        ? (float) $device['local_temperature']
                        : null),
                'humidity' => isset($device['humidity']) && is_numeric($device['humidity'])
                    ? (float) $device['humidity']
                    : null,
                'power' => isset($device['power_w']) && is_numeric($device['power_w'])
                    ? (float) $device['power_w']
                    : null,
                'power_w' => isset($device['power_w']) && is_numeric($device['power_w'])
                    ? (float) $device['power_w']
                    : null,
                'voltage' => isset($device['voltage_v']) && is_numeric($device['voltage_v'])
                    ? (float) $device['voltage_v']
                    : null,
                'voltage_v' => isset($device['voltage_v']) && is_numeric($device['voltage_v'])
                    ? (float) $device['voltage_v']
                    : null,
                'current' => isset($device['current_a']) && is_numeric($device['current_a'])
                    ? (float) $device['current_a']
                    : null,
                'current_a' => isset($device['current_a']) && is_numeric($device['current_a'])
                    ? (float) $device['current_a']
                    : null,
                'companion_of' => (string) ($device['companion_of'] ?? ''),
                'dimmable' => !empty($device['dimmable']),
                'colorable' => !empty($device['colorable']),
                'color_hs' => !empty($device['color_hs']),
                'color_xy' => !empty($device['color_xy']),
                'color_ct' => !empty($device['color_ct']),
                'color_hex' => (string) ($device['color_hex'] ?? ''),
                'brightness' => isset($device['brightness']) && is_numeric($device['brightness'])
                    ? (int) $device['brightness']
                    : null,
                'color_temp' => isset($device['color_temp']) && is_numeric($device['color_temp'])
                    ? (int) $device['color_temp']
                    : null,
                'color_temp_min' => isset($device['color_temp_min']) && is_numeric($device['color_temp_min'])
                    ? (int) $device['color_temp_min']
                    : null,
                'color_temp_max' => isset($device['color_temp_max']) && is_numeric($device['color_temp_max'])
                    ? (int) $device['color_temp_max']
                    : null,
                'has_thermostat' => !empty($device['has_thermostat']),
                'heating_setpoint' => isset($device['heating_setpoint']) && is_numeric($device['heating_setpoint'])
                    ? (float) $device['heating_setpoint']
                    : null,
                'heating_min' => isset($device['heating_min']) && is_numeric($device['heating_min'])
                    ? (float) $device['heating_min']
                    : null,
                'heating_max' => isset($device['heating_max']) && is_numeric($device['heating_max'])
                    ? (float) $device['heating_max']
                    : null,
            ];
            $out[] = $this->applyButtonPress($row);
        }
        $seen = [];
        foreach ($out as $row) {
            $seen[(string) ($row['id'] ?? '')] = true;
        }
        foreach ((new YarboHisense($this->projectRoot))->homeRows() as $tv) {
            $tvId = (string) ($tv['id'] ?? '');
            if ($tvId === '' || isset($seen[$tvId])) {
                continue;
            }
            $out[] = $tv;
        }
        foreach ((new YarboTahoma($this->projectRoot))->homeRows() as $cover) {
            $coverId = (string) ($cover['id'] ?? '');
            if ($coverId === '' || isset($seen[$coverId])) {
                continue;
            }
            $out[] = $cover;
        }

        return $out;
    }

    /**
     * @return array<string, array{gesture?: string, at?: int}>
     */
    public static function buttonPresses(string $projectRoot): array
    {
        $path = $projectRoot . '/data/button-press.json';
        if (!is_file($path)) {
            return [];
        }
        $raw = file_get_contents($path);
        $json = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($json)) {
            return [];
        }
        $out = [];
        foreach ($json as $id => $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[(string) $id] = $row;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function applyButtonPress(array $row): array
    {
        $id = (string) ($row['id'] ?? '');
        if ($id === '') {
            return $row;
        }
        $hit = self::buttonPresses($this->projectRoot)[$id] ?? null;
        if (!is_array($hit)) {
            return $row;
        }
        if (isset($hit['at']) && is_numeric($hit['at']) && (int) $hit['at'] > (int) ($row['press_at'] ?? 0)) {
            $row['press_at'] = (int) $hit['at'];
        }
        $gesture = strtolower(trim((string) ($hit['gesture'] ?? '')));
        if (in_array($gesture, ['press', 'double', 'hold'], true)) {
            $row['press_gesture'] = $gesture;
        }

        return $row;
    }

    /**
     * Full device list for Automations (includes UniFi not shown on Home).
     *
     * @param array<string, mixed> $store
     * @return list<array<string, mixed>>
     */
    private function namedAutomationDevices(array $store): array
    {
        $roomsById = [];
        foreach ($store['room_defs'] ?? [] as $def) {
            if (!is_array($def)) {
                continue;
            }
            $roomId = (string) ($def['id'] ?? '');
            $roomName = (string) ($def['name'] ?? '');
            if ($roomId !== '' && $roomName !== '') {
                $roomsById[$roomId] = $roomName;
            }
        }
        $out = [];
        foreach ($this->automationDevices() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (string) ($row['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $row['name'] = (string) ($store['names'][$id] ?? $row['name'] ?? $id);
            $roomId = (string) ($store['rooms'][$id] ?? '');
            $roomName = $roomsById[$roomId] ?? '';
            $row['room_id'] = $roomName !== '' ? $roomId : '';
            $row['room'] = $roomName;
            $row['type_label'] = self::automationTypeLabel($row);
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Product / model line for Automations (not the custom name).
     *
     * @param array<string, mixed> $row
     */
    public static function automationTypeLabel(array $row): string
    {
        $id = (string) ($row['id'] ?? '');
        $source = strtolower((string) ($row['source'] ?? ''));
        $product = trim((string) ($row['product'] ?? ''));
        $vendor = trim((string) ($row['vendor'] ?? ''));
        $kind = strtolower(trim((string) ($row['kind'] ?? '')));
        $name = trim((string) ($row['name'] ?? ''));
        $isUnifi = YarboUnifi::isHomeId($id) || $source === YarboUnifi::SOURCE;
        if ($isUnifi) {
            return self::unifiAutomationTypeLabel($kind, $product, $id);
        }
        if ($product !== '' && strcasecmp($product, $name) !== 0) {
            return $product;
        }
        if ($vendor !== '' && strcasecmp($vendor, $name) !== 0) {
            return $vendor;
        }

        return match ($kind) {
            self::KIND_HEATER => 'Heater',
            self::KIND_VACUUM => 'Vacuum',
            self::KIND_PLUG => 'Plug',
            self::KIND_SWITCH => 'Switch',
            self::KIND_BUTTON => 'Button',
            self::KIND_TV => 'TV',
            'sensor' => 'Sensor',
            default => '',
        };
    }

    private static function unifiAutomationTypeLabel(string $kind, string $product, string $id): string
    {
        $blob = strtolower($product . ' ' . $id);
        if (str_contains($blob, 'floodlight motion') || str_contains($blob, ':pir-') || str_contains($id, 'pir-')) {
            return 'Floodlight motion';
        }
        if (str_contains($id, 'rin-') || str_contains($blob, 'relay input')) {
            return 'UniFi Relay input';
        }
        if ($product === 'Door position sensor' || str_contains($blob, ':dps-') || str_contains($id, 'dps-')) {
            return 'Door sensor';
        }
        if (preg_match('/\b(usp|ufp-?sense|up\s*sense|up-sense)\b/i', $product) === 1) {
            return 'USP Sensor';
        }
        if ($kind === 'light' || preg_match('/flood|ufl/i', $product) === 1) {
            return 'UniFi Floodlight';
        }
        if ($kind === 'relay' || preg_match('/\b(usl|ul)[-_ ]?relay\b/i', $product) === 1) {
            return 'UniFi Relay';
        }
        if ($kind === 'hub' || preg_match('/ua-?hub|gate.?hub/i', $product) === 1) {
            return 'UniFi Hub';
        }
        if ($kind === 'door') {
            return 'UniFi Door';
        }
        if ($kind === 'camera') {
            if ($product !== '' && preg_match('/protect camera/i', $product) !== 1) {
                return 'UniFi ' . $product;
            }

            return 'UniFi Camera';
        }
        if ($kind === 'sensor') {
            if ($product !== '' && preg_match('/protect sensor/i', $product) !== 1) {
                return $product;
            }

            return 'UniFi Sensor';
        }

        return $product !== '' ? $product : 'UniFi';
    }

    /**
     * @return array<string, string>
     */
    private function deviceKindMap(): array
    {
        $map = [];
        foreach ($this->load()['last_devices'] ?? [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id !== '') {
                if (!self::isLanHomeId($id)) {
                    $row = YarboMatterFabric::reclassifyRow($row);
                }
                $map[$id] = (string) ($row['kind'] ?? self::KIND_LIGHT);
            }
        }
        foreach ($this->readDeviceCache($this->projectRoot . '/data/home-nodes-cache.json') as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id !== '') {
                if (!self::isLanHomeId($id)) {
                    $row = YarboMatterFabric::reclassifyRow($row);
                }
                $map[$id] = (string) ($row['kind'] ?? $map[$id] ?? self::KIND_LIGHT);
            }
        }
        foreach ($this->lanHomeRows() as $row) {
            $id = trim((string) ($row['id'] ?? ''));
            if ($id !== '') {
                $map[$id] = (string) ($row['kind'] ?? 'relay');
            }
        }

        return $map;
    }

    /**
     * @param list<mixed> $ids
     * @return array<string, mixed>
     */
    public function assignPaper(string $tabletId, array $ids): array
    {
        $tabletId = trim($tabletId);
        if ($tabletId === '') {
            return ['ok' => false, 'error' => 'Tablet is required'];
        }
        $store = $this->load();
        $store['paper'][$tabletId] = array_slice($this->normalizeIdList($ids), 0, self::PAPER_MAX);
        if (!$this->write($store)) {
            return ['ok' => false, 'error' => 'Could not save assignment'];
        }

        return ['ok' => true, 'assigned' => $store['paper'][$tabletId]];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function reorder(array $input): array
    {
        $ids = $this->normalizeIdList(is_array($input['ids'] ?? null) ? $input['ids'] : []);
        $kind = strtolower(trim((string) ($input['kind'] ?? $input['what'] ?? '')));
        if ($ids === [] && $kind !== 'paper') {
            return ['ok' => false, 'error' => 'Nothing to reorder'];
        }
        $store = $this->load();
        if ($kind === 'rooms') {
            $store['room_defs'] = $this->reorderById($store['room_defs'], $ids);
        } elseif ($kind === 'groups') {
            $store['group_defs'] = $this->reorderGroupsInRoom(
                $store['group_defs'],
                $ids,
                trim((string) ($input['room_id'] ?? ''))
            );
        } elseif ($kind === 'scenes') {
            $store['scenes'] = $this->reorderById($store['scenes'], $ids);
        } elseif ($kind === 'devices') {
            $store['device_order'] = $ids;
        } elseif ($kind === 'paper') {
            return $this->assignPaper((string) ($input['tablet_id'] ?? ''), $ids);
        } elseif ($kind === 'door_sections') {
            $store['doors_section_order'] = self::normalizeDoorSectionOrder($ids);
        } else {
            return ['ok' => false, 'error' => 'Unknown reorder'];
        }
        if (!$this->write($store)) {
            return ['ok' => false, 'error' => 'Could not save order'];
        }
        $saved = ['ok' => true];
        if ($kind === 'door_sections') {
            $saved['doors_section_order'] = $store['doors_section_order'];
        }

        return $saved;
    }

    /**
     * Lights from Matter storage / last_devices. Does not contact the agent.
     *
     * @return array{ok: bool, error: string, devices: list<array<string, mixed>>, fabric: array<string, mixed>}
     */
    public function localHomeDevices(): array
    {
        $cachePath = $this->projectRoot . '/data/home-nodes-cache.json';
        $storageDir = $this->projectRoot . '/data/matter-server';
        $store = $this->load();
        $bundle = $this->readDeviceCacheBundle($cachePath);
        $remembered = $bundle['devices'] !== [] ? $bundle['devices'] : ($store['last_devices'] ?? []);
        $fromMeta = $this->devicesFromStoreHints($store);
        $fabricMtime = YarboMatterFabric::storageMtime($storageDir);
        $cacheFresh = $remembered !== []
            && !self::looksLikeUninterviewedStub($remembered)
            && $bundle['fabric_mtime'] > 0
            && $bundle['fabric_mtime'] >= $fabricMtime;
        if ($cacheFresh) {
            $devices = [];
            foreach ($remembered as $row) {
                if (!is_array($row) || self::looksLikeLeftoverHueEndpoint($row)
                    || YarboMatterFabric::looksLikeMatterBridgeShell($row)) {
                    continue;
                }
                $id = trim((string) ($row['id'] ?? ''));
                if ($id === '') {
                    continue;
                }
                $devices[] = YarboMatterFabric::reclassifyRow($row);
            }

            return [
                'ok' => true,
                'error' => '',
                'devices' => $devices,
                'fabric' => [
                    'source' => 'cache',
                    'storage_files' => YarboMatterFabric::storageFileNames($storageDir),
                    'storage_nodes' => 0,
                    'unreadable_files' => [],
                    'hint' => '',
                ],
            ];
        }
        $nodes = YarboMatterFabric::nodesFromDisk($storageDir);
        $fromDisk = YarboMatterFabric::flatten($nodes);
        $unreadable = YarboMatterFabric::unreadableStorageFiles($storageDir);
        $diskReady = $fromDisk !== [] && !self::looksLikeUninterviewedStub($fromDisk);
        if ($diskReady) {
            // Union first so a thin disk flatten (Hue still interviewing) cannot
            // drop remembered endpoints, then overlay live On/Off from disk.
            $devices = $remembered !== []
                ? self::overlayDeviceStates(self::unionDeviceLists($remembered, $fromDisk), $fromDisk, false)
                : $fromDisk;
            $devices = self::dropLeftoverHueEndpoints($devices);
            $source = 'disk';
            $this->writeDeviceCache($cachePath, $devices, $fabricMtime, self::deviceIdList($fromDisk));
            $this->rememberDevices($devices);
        } else {
            $devices = self::preferLiveOrRemembered($fromDisk, $remembered);
            $devices = self::preferLiveOrRemembered($devices, $fromMeta);
            $source = $remembered !== [] ? 'cache' : ($fromMeta !== [] ? 'meta' : '');
            if ($devices !== [] && !self::looksLikeUninterviewedStub($devices)) {
                $this->rememberDevices($devices);
            }
        }
        $ready = $this->matterPortUp();
        $ok = $devices !== [] || $ready;
        $hint = '';
        $storageNames = YarboMatterFabric::storageFileNames($storageDir);
        if ($devices === [] && $unreadable !== []) {
            $hint = 'Matter lights are saved on this Pi but the panel cannot read them (Docker wrote root-only files). Run: docker exec yarbo-matter-server sh -c \'chmod a+r /data/*.json /data/*.json.backup\' then refresh.';
        } elseif ($devices === [] && $storageNames !== []) {
            $hint = 'A Matter fabric file is on disk but no lights were found in it. Do not pair the Hue Bridge again — paste the fabric dump from docs/home.md.';
        } elseif ($devices === [] && $storageNames === []) {
            $snapFabric = $this->projectRoot . '/data/home-pre-matter-link/latest-matter-server';
            $bakChip = is_file($storageDir . '/chip.json.backup')
                || (is_dir($snapFabric) && is_file($snapFabric . '/chip.json'));
            $hint = $bakChip
                ? 'Matter fabric folder looks empty (disk 0 files). Try Settings → Home → Set up Matter server, then Restart panel. If lights stay gone, restore from data/home-pre-matter-link/latest-matter-server or chip.json.backup — see docs/home.md. Do not re-pair Hue until you check those files.'
                : 'Matter fabric folder looks empty (disk 0 files). Tap Set up Matter server. Rooms/names may still be in home.json or Home ⚙️ Restore from file. Re-pair Hue only if chip.json is truly gone.';
        }

        return [
            'ok' => $ok,
            'error' => $hint !== '' ? $hint : ($ok ? '' : 'Matter server is not running yet'),
            'devices' => $devices,
            'fabric' => [
                'source' => $source,
                'storage_files' => $storageNames,
                'storage_nodes' => count($nodes),
                'unreadable_files' => $unreadable,
                'hint' => $hint,
            ],
        ];
    }

    private function unifiDoorsTileConfigured(): bool
    {
        try {
            return (new YarboUnifi($this->projectRoot))->doorsTileEnabled();
        } catch (\Throwable) {
            return true;
        }
    }

    private function unifiDoorSensorsTileConfigured(): bool
    {
        try {
            return (new YarboUnifi($this->projectRoot))->doorSensorsTileEnabled();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Compact door and window rows for the Home strip under Vestaboard.
     * UniFi lockable doors are always listed when the tile is on. UniFi contact
     * sensors follow the sensors tick. Matter door/window contacts that are on
     * Home (IKEA MYGGBETT and the same) are listed with the doors.
     *
     * @param array<string, mixed> $store
     * @param list<array<string, mixed>> $homeDevices
     * @return list<array<string, mixed>>
     */
    private function unifiDoorsPayload(array $store, array $homeDevices = []): array
    {
        if (!$this->unifiDoorsTileConfigured()) {
            return [];
        }
        $names = is_array($store['names'] ?? null) ? $store['names'] : [];
        $out = [];
        $unifiOn = (new YarboHub($this->projectRoot))->enabled(YarboHub::MODULE_UNIFI);
        if ($unifiOn) {
            try {
                $rows = (new YarboUnifi($this->projectRoot))->doorsTileRows();
            } catch (\Throwable) {
                $rows = [];
            }
            foreach ($rows as $device) {
                if (!is_array($device)) {
                    continue;
                }
                $id = (string) ($device['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $defaultName = (string) ($device['name'] ?? $id);
                $row = [
                    'id' => $id,
                    'name' => is_string($names[$id] ?? null) && $names[$id] !== '' ? $names[$id] : $defaultName,
                    'kind' => (string) ($device['kind'] ?? YarboUnifi::KIND_DOOR),
                    'source' => YarboUnifi::SOURCE,
                    'gate' => (bool) ($device['gate'] ?? false),
                    'locked' => array_key_exists('locked', $device) ? (bool) $device['locked'] : null,
                    'status' => (string) ($device['status'] ?? ''),
                ];
                foreach ([
                    'native_id',
                    'door_id',
                    'dps',
                    'dps_label',
                    'has_dps',
                    'has_open',
                    'open',
                    'product',
                    'open_changed_at',
                    'temperature',
                    'humidity',
                ] as $key) {
                    if (array_key_exists($key, $device)) {
                        $row[$key] = $device[$key];
                    }
                }
                $row['contact_kind'] = $this->contactRoleFor($row + $device, $store);
                $row['can_assign_contact'] = self::isOpenCloseSensor($row + $device);
                $out[] = $row;
            }
        }
        $seen = [];
        foreach ($out as $row) {
            $seen[(string) ($row['id'] ?? '')] = true;
        }
        $byId = [];
        foreach ($homeDevices as $device) {
            if (!is_array($device)) {
                continue;
            }
            $id = trim((string) ($device['id'] ?? ''));
            if ($id !== '') {
                $byId[$id] = $device;
            }
        }
        // Same open/close contacts as the PaperMono Access page. UniFi sensors
        // stay behind the sensors tick; Matter contacts (MYGGBETT and the same) do not.
        foreach ($this->paperAccessItems() as $item) {
            if (!is_array($item)) {
                continue;
            }
            $id = trim((string) ($item['id'] ?? ''));
            if ($id === '' || isset($seen[$id]) || !empty($item['unlock'])) {
                continue;
            }
            if (YarboUnifi::isHomeId($id)) {
                continue;
            }
            $device = $byId[$id] ?? [
                'id' => $id,
                'name' => (string) ($item['name'] ?? $id),
                'kind' => 'sensor',
                'source' => 'matter',
                'has_open' => true,
                'open' => !empty($item['on']),
                'status' => !empty($item['on']) ? 'Open' : 'Closed',
                'contact_kind' => (string) ($item['role'] ?? ''),
            ];
            if (!empty($device['hidden'])) {
                continue;
            }
            $defaultName = (string) ($device['name'] ?? $item['name'] ?? $id);
            $row = [
                'id' => $id,
                'name' => is_string($names[$id] ?? null) && $names[$id] !== '' ? $names[$id] : $defaultName,
                'kind' => 'sensor',
                'source' => (string) ($device['source'] ?? 'matter'),
                'status' => (string) ($device['status'] ?? (!empty($item['on']) ? 'Open' : 'Closed')),
                'has_open' => true,
                'product' => (string) ($device['product'] ?? ''),
                'contact_kind' => (string) ($device['contact_kind'] ?? '') !== ''
                    ? (string) $device['contact_kind']
                    : (string) ($item['role'] ?? $this->contactRoleFor($device, $store)),
                'can_assign_contact' => true,
                'open' => array_key_exists('open', $device) && $device['open'] !== null
                    ? self::paperContactOpen($device)
                    : !empty($item['on']),
            ];
            foreach (['temperature', 'humidity', 'open_changed_at'] as $key) {
                if (array_key_exists($key, $device)) {
                    $row[$key] = $device[$key];
                }
            }
            $out[] = $row;
            $seen[$id] = true;
        }

        return $this->markDoorOverview($this->applyOpenChanged($out, $store), $store);
    }

    /**
     * Overview membership is separate from the room a contact is assigned to.
     *
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed> $store
     * @return list<array<string, mixed>>
     */
    private function markDoorOverview(array $rows, array $store): array
    {
        $off = array_fill_keys(
            $this->normalizeIdList(is_array($store['doors_overview_off'] ?? null) ? $store['doors_overview_off'] : []),
            true
        );
        $roomNames = [];
        foreach (is_array($store['room_defs'] ?? null) ? $store['room_defs'] : [] as $def) {
            if (!is_array($def)) {
                continue;
            }
            $rid = trim((string) ($def['id'] ?? ''));
            if ($rid === '') {
                continue;
            }
            $roomNames[$rid] = trim((string) ($def['name'] ?? ''));
        }
        $rooms = is_array($store['rooms'] ?? null) ? $store['rooms'] : [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (string) ($row['id'] ?? '');
            $row['overview'] = $id === '' || !isset($off[$id]);
            $row['section'] = self::doorSectionFor($row);
            $roomId = trim((string) ($rooms[$id] ?? ''));
            $roomName = $roomId !== '' ? (string) ($roomNames[$roomId] ?? '') : '';
            $row['room_id'] = $roomName !== '' ? $roomId : '';
            $row['room'] = $roomName;
            $rows[$index] = $row;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function doorSectionFor(array $row): string
    {
        $kind = strtolower((string) ($row['kind'] ?? ''));
        if ($kind === 'door' || $kind === 'hub' || !empty($row['gate'])) {
            return 'control';
        }
        $role = strtolower(trim((string) ($row['contact_kind'] ?? '')));
        if ($role === self::CONTACT_WINDOW) {
            return 'windows';
        }

        return 'doors';
    }

    /**
     * @return list<string>
     */
    public static function normalizeDoorSectionOrder(mixed $value): array
    {
        $known = ['doors', 'windows', 'control'];
        $out = [];
        foreach (is_array($value) ? $value : [] as $id) {
            $id = strtolower(trim((string) $id));
            if (in_array($id, $known, true) && !in_array($id, $out, true)) {
                $out[] = $id;
            }
        }
        foreach ($known as $id) {
            if (!in_array($id, $out, true)) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function setDoorOverview(string $id, bool $show): array
    {
        $id = trim($id);
        if ($id === '') {
            return ['ok' => false, 'error' => 'Pick a door or window'];
        }
        $store = $this->load();
        $off = $this->normalizeIdList(is_array($store['doors_overview_off'] ?? null) ? $store['doors_overview_off'] : []);
        $off = array_values(array_filter($off, static fn (string $item): bool => $item !== $id));
        if (!$show) {
            $off[] = $id;
        }
        $store['doors_overview_off'] = $off;
        if (!$this->write($store)) {
            return ['ok' => false, 'error' => 'Could not save'];
        }

        return ['ok' => true, 'id' => $id, 'show' => $show, 'doors_overview_off' => $off];
    }

    /**
     * Selected UniFi devices appear on Home like Matter rows.
     *
     * @param list<array<string, mixed>> $devices
     * @return list<array<string, mixed>>
     */
    private function mergeUnifiDevices(array $devices, bool $all = false): array
    {
        if (!(new YarboHub($this->projectRoot))->enabled(YarboHub::MODULE_UNIFI)) {
            return $devices;
        }
        try {
            $unifi = new YarboUnifi($this->projectRoot);
            $extra = $all ? $unifi->allRows() : $unifi->homeRows();
        } catch (\Throwable) {
            return $devices;
        }
        if ($extra === []) {
            return $devices;
        }
        $byId = [];
        foreach ($extra as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $byId[$id] = $row;
        }
        $out = [];
        foreach ($devices as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (string) ($row['id'] ?? '');
            if ($id !== '' && isset($byId[$id])) {
                $out[] = $byId[$id];
                unset($byId[$id]);
                continue;
            }
            $out[] = $row;
        }
        foreach ($byId as $row) {
            $out[] = $row;
        }

        return $out;
    }

    public static function isLanHomeId(string $id): bool
    {
        return YarboShelly::isHomeId($id) || YarboHttpSwitch::isHomeId($id);
    }

    /**
     * Shelly and HTTP switches join Home before rooms are applied, like UniFi.
     *
     * @param list<array<string, mixed>> $devices
     * @return list<array<string, mixed>>
     */
    private function mergeLanDevices(array $devices): array
    {
        $extra = $this->lanHomeRows();
        if ($extra === []) {
            return $devices;
        }
        $byId = [];
        foreach ($extra as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id !== '') {
                $byId[$id] = $row;
            }
        }
        $out = [];
        foreach ($devices as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (string) ($row['id'] ?? '');
            if ($id !== '' && isset($byId[$id])) {
                $out[] = $byId[$id];
                unset($byId[$id]);
                continue;
            }
            $out[] = $row;
        }
        foreach ($byId as $row) {
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lanHomeRows(): array
    {
        $rows = [];
        try {
            foreach ((new YarboShelly($this->projectRoot))->homeRows() as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
        } catch (\Throwable) {
        }
        try {
            foreach ((new YarboHttpSwitch($this->projectRoot))->homeRows() as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
        } catch (\Throwable) {
        }

        return $rows;
    }

    /**
     * Disk topology plus the latest On/Off the agent has, without waiting on get_nodes.
     *
     * @return array{ok: bool, error: string, devices: list<array<string, mixed>>, fabric: array<string, mixed>}
     */
    private function devicesWithLiveState(): array
    {
        if ($this->devicesLiveCache !== null) {
            return $this->devicesLiveCache;
        }
        $local = $this->localHomeDevices();
        $states = $this->agentDeviceStates();
        // Empty live state must not overwrite the On/Off cache (stale agent / listen still starting).
        if ($states === []) {
            return $this->devicesLiveCache = $local;
        }
        $devices = self::overlayDeviceStates($local['devices'], $states);
        $this->writeDeviceCache($this->projectRoot . '/data/home-nodes-cache.json', $devices);
        $local['devices'] = $devices;

        return $this->devicesLiveCache = $local;
    }

    /**
     * Fast in-memory On/Off from the Matter agent. Never starts Docker.
     *
     * @return list<array<string, mixed>>
     */
    private function agentDeviceStates(): array
    {
        $agent = YarboMatterAgentClient::fromEnv();
        $result = $agent->request(['op' => 'states'], 2.5, false);
        // Home polls with spawn=false so an old agent can sit on 8766 after an
        // update. Recycle it when states reports a version below MIN_VERSION.
        $version = (int) ($result['version'] ?? 0);
        if ($version > 0 && $version < YarboMatterAgentClient::MIN_VERSION) {
            $agent->ensureStarted();
            $result = $agent->request(['op' => 'states'], 2.5, false);
            $version = (int) ($result['version'] ?? 0);
        }
        if (($result['ok'] ?? false) !== true) {
            return [];
        }
        $this->matterAgentMeta = [
            'version' => $version,
            'runtime' => (string) ($result['runtime'] ?? ''),
            'hue_bridge' => is_array($result['hue_bridge'] ?? null) ? $result['hue_bridge'] : null,
        ];
        $devices = is_array($result['devices'] ?? null) ? $result['devices'] : [];
        if ($devices === [] || self::looksLikeUninterviewedStub($devices)) {
            return [];
        }

        return $devices;
    }

    /**
     * Kick a background Matter runtime restart so CHIP re-subscribes the Hue Bridge.
     *
     * @return array<string, mixed>
     */
    /**
     * CLI-style Hue/Matter debug dump for Settings → Updates.
     *
     * @return array<string, mixed>
     */
    public function hueDiag(): array
    {
        $agent = YarboMatterAgentClient::fromEnv();
        $result = $agent->request(['op' => 'hue_diag'], 20.0);
        if (!($result['ok'] ?? false) && YarboMatterAgentClient::isUnknownCommandError($result)) {
            return [
                'ok' => false,
                'error' => 'Update the panel so Hue Matter diag is available.',
            ];
        }
        if (!($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'Hue Matter diag failed'),
            ];
        }

        return [
            'ok' => true,
            'text' => (string) ($result['text'] ?? ''),
            'hint' => (string) ($result['hint'] ?? ''),
            'version' => (int) ($result['version'] ?? $result['agent'] ?? 0),
            'runtime' => (string) ($result['runtime'] ?? ''),
            'iface' => (string) ($result['iface'] ?? ''),
            'host' => is_array($result['host'] ?? null) ? $result['host'] : [],
            'hue_bridge' => is_array($result['hue_bridge'] ?? null) ? $result['hue_bridge'] : null,
            'hue_nodes' => is_array($result['hue_nodes'] ?? null) ? $result['hue_nodes'] : [],
            'bridges' => is_array($result['bridges'] ?? null) ? $result['bridges'] : [],
            'can_adopt' => (bool) ($result['can_adopt'] ?? false),
        ];
    }

    /**
     * Remap Home from an unavailable Hue Bridge Matter node onto the live Bridge.
     *
     * @return array<string, mixed>
     */
    public function adoptHueBridge(): array
    {
        $agent = YarboMatterAgentClient::fromEnv();
        // Remap is mostly file IO; keep headroom if get_nodes is slow after a power cut.
        $result = $agent->request(['op' => 'adopt_hue_bridge'], 45.0);
        if (!($result['ok'] ?? false) && YarboMatterAgentClient::isUnknownCommandError($result)) {
            return [
                'ok' => false,
                'error' => 'Update the panel so Use live Hue Bridge is available.',
            ];
        }
        if (!($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'Could not adopt live Hue Bridge'),
            ];
        }

        // persist_remapped_node already rewrote home.json / cache. Refresh the
        // dashboard device list from the agent snapshot when present.
        $devices = is_array($result['devices'] ?? null) ? $result['devices'] : [];
        if ($devices !== []) {
            $this->finishScanResult([
                'ok' => true,
                'devices' => $devices,
                'interviewed' => [],
                'message' => (string) ($result['message'] ?? ''),
            ]);
        }

        return [
            'ok' => true,
            'message' => (string) ($result['message'] ?? 'Adopted live Hue Bridge'),
            'adopted' => is_array($result['adopted'] ?? null) ? $result['adopted'] : [],
            'live_node' => (int) ($result['live_node'] ?? 0),
            'changed' => (int) ($result['changed'] ?? 0),
            'version' => (int) ($result['version'] ?? 0),
            'bridges' => is_array($result['bridges'] ?? null) ? $result['bridges'] : [],
        ];
    }

    public function recoverRuntime(): array
    {
        $agent = YarboMatterAgentClient::fromEnv();
        $result = $agent->request(['op' => 'recover_runtime', 'reason' => 'home'], 8.0);
        if (!($result['ok'] ?? false) && YarboMatterAgentClient::isUnknownCommandError($result)) {
            return [
                'ok' => false,
                'error' => 'Update the panel so Matter can restart and reconnect Hue.',
            ];
        }
        if (!($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'Could not restart Matter for Hue'),
            ];
        }

        return [
            'ok' => true,
            'started' => (bool) ($result['started'] ?? true),
            'message' => (string) ($result['message'] ?? 'Restarting Matter to reconnect Hue…'),
            'version' => (int) ($result['version'] ?? 0),
            'hue_bridge' => is_array($result['hue_bridge'] ?? null) ? $result['hue_bridge'] : null,
        ];
    }

    /**
     * Copy live on/brightness/colour onto the saved device list. Missing ids are left unchanged.
     *
     * @param list<array<string, mixed>> $devices
     * @param list<array<string, mixed>> $states
     * @return list<array<string, mixed>>
     */
    public static function overlayDeviceStates(array $devices, array $states, bool $appendMissing = true): array
    {
        $byId = [];
        foreach ($states as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id !== '') {
                $byId[$id] = $row;
            }
        }
        if ($byId === []) {
            return $devices;
        }
        $heatersByNode = [];
        $climateCovered = [];
        foreach ($byId as $liveId => $live) {
            $eps = $live['climate_endpoints'] ?? null;
            if (!is_array($eps) || count($eps) < 2) {
                continue;
            }
            $nid = self::rowNodeId($live, (string) $liveId);
            if ($nid <= 0) {
                continue;
            }
            foreach ($eps as $ep) {
                $ep = (int) $ep;
                if ($ep > 0) {
                    $climateCovered[$nid . ':' . $ep] = (string) $liveId;
                }
            }
        }
        foreach ($byId as $liveId => $live) {
            if (!self::liveRowLooksHeater($live)) {
                continue;
            }
            $nid = self::rowNodeId($live, $liveId);
            if ($nid > 0) {
                $heatersByNode[$nid][] = $liveId;
            }
        }
        $used = [];
        $out = [];
        foreach ($devices as $device) {
            if (!is_array($device) || self::looksLikeLeftoverHueEndpoint($device)) {
                continue;
            }
            $id = (string) ($device['id'] ?? '');
            if ($id !== '' && isset($used[$id])) {
                continue;
            }
            if ($id !== '' && isset($climateCovered[$id]) && $climateCovered[$id] !== $id) {
                continue;
            }
            if ($id !== '' && isset($byId[$id])) {
                $out[] = self::copyLiveDeviceFields($device, $byId[$id]);
                $used[$id] = true;
                continue;
            }
            $nid = self::rowNodeId($device, $id);
            $candidates = $heatersByNode[$nid] ?? [];
            $unused = [];
            foreach ($candidates as $liveId) {
                if (!isset($used[$liveId])) {
                    $unused[] = $liveId;
                }
            }
            if (self::cachedRowLooksHeater($device) && $nid > 0 && count($candidates) === 1 && $unused !== []) {
                $liveId = $unused[0];
                $used[$liveId] = true;
                $out[] = $byId[$liveId];
                continue;
            }
            $out[] = $device;
        }
        foreach ($byId as $liveId => $live) {
            if (!$appendMissing || isset($used[$liveId]) || self::looksLikeLeftoverHueEndpoint($live)) {
                continue;
            }
            if (self::liveRowLooksHeater($live)) {
                $nid = self::rowNodeId($live, $liveId);
                $already = false;
                foreach ($out as $existing) {
                    if (!is_array($existing) || !self::liveRowLooksHeater($existing)) {
                        continue;
                    }
                    if ($nid > 0 && self::rowNodeId($existing) === $nid) {
                        $already = true;
                        break;
                    }
                }
                if (!$already) {
                    $out[] = $live;
                }
                continue;
            }
            if (self::liveRowLooksAddableDevice($live)) {
                $out[] = $live;
                continue;
            }
            $eps = $live['climate_endpoints'] ?? null;
            if (is_array($eps) && count($eps) > 1) {
                $out[] = $live;
            }
        }

        return $out;
    }

    /**
     * An old Matter node that is offline but still named "Spot 5" next to the live Hue Spot 5.
     *
     * @param list<array<string, mixed>> $devices
     * @return list<array<string, mixed>>
     */
    public static function dropUnavailableNameDuplicates(array $devices): array
    {
        $liveNodesByName = [];
        foreach ($devices as $row) {
            if (!is_array($row) || ($row['available'] ?? true) === false) {
                continue;
            }
            if (YarboUnifi::isHomeId((string) ($row['id'] ?? ''))) {
                continue;
            }
            $name = self::duplicateNameKey($row);
            $nid = self::rowNodeId($row);
            if ($name !== '' && $nid > 0) {
                $liveNodesByName[$name][$nid] = true;
            }
        }
        $out = [];
        foreach ($devices as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (string) ($row['id'] ?? '');
            if (($row['available'] ?? true) === false && !YarboUnifi::isHomeId($id)) {
                $name = self::duplicateNameKey($row);
                $nid = self::rowNodeId($row);
                $liveNodes = $liveNodesByName[$name] ?? [];
                $otherNode = false;
                foreach ($liveNodes as $liveNid => $_) {
                    if ((int) $liveNid !== $nid) {
                        $otherNode = true;
                        break;
                    }
                }
                if ($name !== '' && $otherNode) {
                    continue;
                }
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function duplicateNameKey(array $row): string
    {
        $name = strtolower(trim((string) ($row['name'] ?? '')));
        if ($name === '' || str_contains($name, ':') || str_starts_with($name, 'matter node ')) {
            return '';
        }

        return $name;
    }

    /**
     * @param list<array<string, mixed>> $devices
     * @return list<array<string, mixed>>
     */
    public static function dropLeftoverHueEndpoints(array $devices): array
    {
        $out = [];
        $seen = [];
        foreach ($devices as $row) {
            if (!is_array($row) || self::looksLikeLeftoverHueEndpoint($row)
                || YarboMatterFabric::looksLikeMatterBridgeShell($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Drop leftover home.json names that force the Homebridge host to look like a light.
     *
     * @param array<string, mixed> $store
     * @return array<string, mixed>
     */
    public function purgeMatterBridgeShellNames(array $store): array
    {
        $names = is_array($store['names'] ?? null) ? $store['names'] : [];
        if ($names === []) {
            return $store;
        }
        $clear = [];
        foreach ($names as $id => $label) {
            $id = (string) $id;
            if ($id !== '' && YarboMatterFabric::labelIsMatterBridgeShell((string) $label)) {
                $clear[$id] = '';
                unset($store['names'][$id]);
            }
        }
        if ($clear === []) {
            return $store;
        }
        try {
            $this->saveMeta(['names' => $clear]);
        } catch (Throwable) {
        }

        return $store;
    }

    /**
     * @param list<array<string, mixed>> $devices
     * @return list<string>
     */
    public static function deviceIdList(array $devices): array
    {
        $ids = [];
        foreach ($devices as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id !== '') {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function cachedDeviceRow(string $id): ?array
    {
        foreach ($this->readDeviceCache($this->projectRoot . '/data/home-nodes-cache.json') as $row) {
            if (is_array($row) && (string) ($row['id'] ?? '') === $id) {
                return $row;
            }
        }
        foreach ($this->load()['last_devices'] ?? [] as $row) {
            if (is_array($row) && (string) ($row['id'] ?? '') === $id) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Hue Bridged Node that only has a name so far — no On/Off, brightness, or colour yet.
     *
     * @param array<string, mixed> $row
     */
    public static function looksLikeUnreadyHueLight(array $row): bool
    {
        if (YarboUnifi::isHomeId((string) ($row['id'] ?? ''))) {
            return false;
        }
        $kind = strtolower(trim((string) ($row['kind'] ?? 'light')));
        if ($kind !== '' && $kind !== 'light') {
            return false;
        }
        if (array_key_exists('has_on_off', $row)) {
            return $row['has_on_off'] === false;
        }
        $blob = strtolower(trim(implode(' ', [
            (string) ($row['product'] ?? ''),
            (string) ($row['vendor'] ?? ''),
            (string) ($row['source'] ?? ''),
        ])));
        $hueish = !empty($row['bridge'])
            || str_contains($blob, 'hue')
            || str_contains($blob, 'signify');
        if (!$hueish) {
            return false;
        }

        return true;
    }

    /**
     * Dummy Hue Bridge endpoints named like "BSB003 96" (product + endpoint, no bulb label).
     *
     * @param array<string, mixed> $row
     */
    public static function looksLikeLeftoverHueEndpoint(array $row): bool
    {
        $name = trim((string) ($row['name'] ?? ''));
        $endpoint = (int) ($row['endpoint'] ?? 0);
        if ($endpoint <= 0) {
            $id = trim((string) ($row['id'] ?? ''));
            if (str_contains($id, ':')) {
                $endpoint = (int) explode(':', $id, 2)[1];
            }
        }
        if ($name === '' || $endpoint <= 0) {
            return false;
        }
        if (preg_match('/^[A-Z]{2,}[A-Z0-9]*[0-9][A-Z0-9]*\s+' . preg_quote((string) $endpoint, '/') . '$/i', $name)) {
            return true;
        }
        $suffix = ' ' . $endpoint;
        foreach ([(string) ($row['product'] ?? ''), (string) ($row['source'] ?? '')] as $base) {
            $base = trim($base);
            if ($base === '' || strcasecmp($name, $base . $suffix) !== 0) {
                continue;
            }
            $low = strtolower($base);
            if (str_contains($low, 'bridge') || preg_match('/^[a-z]{2,}[a-z0-9]*[0-9][a-z0-9]*$/', $low)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Extra live lights/plugs/switches the cache has not stored yet (new Hue bulbs on the Bridge).
     *
     * @param array<string, mixed> $row
     */
    public static function liveRowLooksAddableDevice(array $row): bool
    {
        $kind = strtolower(trim((string) ($row['kind'] ?? '')));

        return in_array($kind, [self::KIND_LIGHT, self::KIND_PLUG, self::KIND_SWITCH], true);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function liveRowLooksHeater(array $row): bool
    {
        if (strtolower(trim((string) ($row['kind'] ?? ''))) === self::KIND_HEATER) {
            return true;
        }
        if (!empty($row['has_thermostat'])) {
            return true;
        }

        return self::optionalCelsius($row['heating_setpoint'] ?? null) !== null
            || self::optionalCelsius($row['local_temperature'] ?? null) !== null
            || (isset($row['system_mode']) && $row['system_mode'] !== null && $row['system_mode'] !== '');
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function cachedRowLooksHeater(array $row): bool
    {
        if (self::liveRowLooksHeater($row)) {
            return true;
        }
        $labels = strtolower(trim(implode(' ', [
            (string) ($row['name'] ?? ''),
            (string) ($row['product'] ?? ''),
            (string) ($row['vendor'] ?? ''),
            (string) ($row['source'] ?? ''),
        ])));

        return YarboMatterFabric::nameLooksHeater($labels);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function rowNodeId(array $row, string $id = ''): int
    {
        $nid = (int) ($row['node_id'] ?? 0);
        if ($nid > 0) {
            return $nid;
        }
        $id = $id !== '' ? $id : trim((string) ($row['id'] ?? ''));
        if (!str_contains($id, ':')) {
            return 0;
        }

        return (int) explode(':', $id, 2)[0];
    }

    /**
     * @param array<string, mixed> $device
     * @param array<string, mixed> $live
     * @return array<string, mixed>
     */
    public static function copyLiveDeviceFields(array $device, array $live): array
    {
        if (array_key_exists('on', $live)) {
            $device['on'] = YarboMatterFabric::attrBool($live['on']);
        }
        if (array_key_exists('brightness', $live)) {
            $device['brightness'] = $live['brightness'] === null || $live['brightness'] === ''
                ? null
                : (int) $live['brightness'];
        }
        if (array_key_exists('available', $live)) {
            $device['available'] = (bool) $live['available'];
        }
        foreach (['hue', 'saturation', 'color_temp'] as $key) {
            if (array_key_exists($key, $live) && $live[$key] !== null && $live[$key] !== '') {
                $device[$key] = $live[$key];
            }
        }
        if (array_key_exists('color_hex', $live)) {
            $hex = trim((string) ($live['color_hex'] ?? ''));
            if ($hex !== '') {
                $device['color_hex'] = $hex;
            }
        }
        foreach (['dimmable', 'colorable', 'color_hs', 'color_xy', 'color_ct', 'has_on_off'] as $flag) {
            if (array_key_exists($flag, $live)) {
                $device[$flag] = (bool) $live[$flag];
            }
        }
        foreach (['local_temperature', 'heating_setpoint', 'heating_min', 'heating_max'] as $key) {
            if (!array_key_exists($key, $live) || $live[$key] === null || $live[$key] === '') {
                continue;
            }
            $celsius = self::optionalCelsius($live[$key]);
            if ($celsius !== null) {
                $device[$key] = $celsius;
            }
        }
        if (array_key_exists('has_thermostat', $live)) {
            $device['has_thermostat'] = (bool) $live['has_thermostat'];
        }
        if (array_key_exists('system_mode', $live) && $live['system_mode'] !== null && $live['system_mode'] !== '') {
            $device['system_mode'] = (int) $live['system_mode'];
        }
        if (array_key_exists('kind', $live) && trim((string) $live['kind']) !== '') {
            $device['kind'] = (string) $live['kind'];
        }
        if (array_key_exists('endpoint', $live) && $live['endpoint'] !== null && $live['endpoint'] !== '') {
            $device['endpoint'] = (int) $live['endpoint'];
        }
        if (array_key_exists('node_id', $live) && (int) $live['node_id'] > 0) {
            $device['node_id'] = (int) $live['node_id'];
        }
        foreach (['vacuum_status', 'vacuum_clean'] as $key) {
            if (array_key_exists($key, $live) && $live[$key] !== null && $live[$key] !== '') {
                $device[$key] = (string) $live[$key];
            }
        }
        if (array_key_exists('vacuum_battery', $live)) {
            $percent = self::optionalPercent($live['vacuum_battery']);
            if ($percent !== null && $percent > 0) {
                $device['vacuum_battery'] = $percent;
            }
        }
        foreach (['can_vacuum', 'can_mop', 'can_vacuum_mop', 'can_pause'] as $flag) {
            if (array_key_exists($flag, $live)) {
                $device[$flag] = (bool) $live[$flag];
            }
        }
        if (!empty($live['areas'])) {
            $device['areas'] = self::normalizeVacuumAreas($live['areas']);
        }
        if (!empty($live['selected_areas'])) {
            $device['selected_areas'] = self::normalizeVacuumAreaIds($live['selected_areas']);
        }
        foreach (['has_motion', 'has_open'] as $flag) {
            if (array_key_exists($flag, $live)) {
                $device[$flag] = (bool) $live[$flag];
            }
        }
        if (array_key_exists('motion', $live) && $live['motion'] !== null) {
            $device['motion'] = (bool) $live['motion'];
        }
        if (array_key_exists('open', $live) && $live['open'] !== null) {
            $device['open'] = (bool) $live['open'];
        }
        if (isset($live['motion_at']) && is_numeric($live['motion_at']) && (int) $live['motion_at'] > 0) {
            $device['motion_at'] = (int) $live['motion_at'];
        }
        if (isset($live['press_at']) && is_numeric($live['press_at']) && (int) $live['press_at'] > 0) {
            $device['press_at'] = (int) $live['press_at'];
        }
        if (isset($live['press_gesture']) && is_string($live['press_gesture']) && $live['press_gesture'] !== '') {
            $device['press_gesture'] = $live['press_gesture'];
        }
        if (array_key_exists('status', $live) && is_string($live['status']) && $live['status'] !== '') {
            $device['status'] = $live['status'];
        }
        if (array_key_exists('temperature', $live)) {
            $celsius = self::optionalCelsius($live['temperature']);
            if ($celsius !== null) {
                $device['temperature'] = $celsius;
            }
        }
        if (array_key_exists('humidity', $live) && is_numeric($live['humidity'])) {
            $device['humidity'] = round((float) $live['humidity'], 1);
        }
        if (isset($device['humidity']) && is_numeric($device['humidity'])) {
            $status = (string) ($device['status'] ?? '');
            if (!str_contains($status, 'RH')) {
                $suffix = (string) (int) round((float) $device['humidity']) . '% RH';
                $device['status'] = $status !== '' ? ($status . ' · ' . $suffix) : $suffix;
            }
        }
        foreach (['power_w' => 1, 'voltage_v' => 1, 'current_a' => 3] as $key => $precision) {
            if (!array_key_exists($key, $live) || !is_numeric($live[$key])) {
                continue;
            }
            $device[$key] = round((float) $live[$key], $precision);
        }
        $eps = $live['climate_endpoints'] ?? null;
        if (is_array($eps) && $eps !== []) {
            $device['climate_endpoints'] = array_values(array_map(static fn ($ep): int => (int) $ep, $eps));
            $liveName = trim((string) ($live['name'] ?? ''));
            if (count($device['climate_endpoints']) > 1 && $liveName !== '') {
                $device['name'] = $liveName;
            }
        }

        return $device;
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private function commandStatePatch(string $id, string $action, array $body, array $result): array
    {
        $patch = [];
        if (array_key_exists('on', $result)) {
            $patch['on'] = YarboMatterFabric::attrBool($result['on']);
        } elseif ($action === 'on') {
            $patch['on'] = true;
        } elseif ($action === 'off') {
            $patch['on'] = false;
        } elseif ($action === 'toggle') {
            $current = $this->cachedDeviceOn($id);
            if ($current !== null) {
                $patch['on'] = !$current;
            }
        }
        if ($action === 'off' || (array_key_exists('on', $patch) && empty($patch['on']) && $action !== 'brightness')) {
            // Clear pulse RGB / level so the web tile cannot stay lit after Off.
            $patch['brightness'] = 0;
            $patch['color_hex'] = '';
        }
        if ($action === 'brightness' && array_key_exists('brightness', $body)) {
            $patch['brightness'] = max(0, min(100, (int) $body['brightness']));
            $patch['on'] = $patch['brightness'] > 0;
            if ($patch['brightness'] <= 0) {
                $patch['color_hex'] = '';
            }
        } elseif ($action === 'color' || $action === 'color_temp' || $action === 'kelvin') {
            if (empty($body['adaptive'])) {
                $patch['on'] = true;
            }
            if ($action === 'color') {
                $hex = $this->normalizeHex((string) ($result['color_hex'] ?? $body['hex'] ?? ''));
                if ($hex !== null) {
                    $patch['color_hex'] = $hex;
                }
            }
            if (($action === 'color_temp' || $action === 'kelvin') && isset($body['kelvin'])) {
                $kelvin = (int) $body['kelvin'];
                $patch['color_temp'] = $kelvin;
                // Drop any prior RGB sticky (e.g. pulse red) so the web tile matches CT.
                $patch['color_hex'] = self::kelvinToHex($kelvin);
            }
        }
        if (in_array($action, ['setpoint', 'temperature', 'heating_setpoint'], true)) {
            $celsius = self::optionalCelsius($result['heating_setpoint'] ?? $body['celsius'] ?? null);
            if ($celsius !== null) {
                $patch['heating_setpoint'] = $celsius;
            }
            $patch['on'] = true;
        } elseif ($action === 'on') {
            $celsius = self::optionalCelsius($result['heating_setpoint'] ?? $body['celsius'] ?? null);
            if ($celsius !== null) {
                $patch['heating_setpoint'] = $celsius;
            }
        }
        if (array_key_exists('system_mode', $result) && $result['system_mode'] !== null && $result['system_mode'] !== '') {
            $patch['system_mode'] = (int) $result['system_mode'];
        }
        if (!empty($result['vacuum_status'])) {
            $patch['vacuum_status'] = (string) $result['vacuum_status'];
        }
        if (!empty($result['vacuum_clean'])) {
            $patch['vacuum_clean'] = (string) $result['vacuum_clean'];
        }
        $battery = self::optionalPercent($result['vacuum_battery'] ?? null);
        if ($battery !== null && $battery > 0) {
            $patch['vacuum_battery'] = $battery;
        }
        if (array_key_exists('selected_areas', $result)) {
            $patch['selected_areas'] = self::normalizeVacuumAreaIds($result['selected_areas']);
        }

        return $patch;
    }

    private function cachedDeviceOn(string $id): ?bool
    {
        foreach ($this->readDeviceCache($this->projectRoot . '/data/home-nodes-cache.json') as $row) {
            if (is_array($row) && (string) ($row['id'] ?? '') === $id && array_key_exists('on', $row)) {
                return YarboMatterFabric::attrBool($row['on']);
            }
        }
        foreach ($this->load()['last_devices'] ?? [] as $row) {
            if (is_array($row) && (string) ($row['id'] ?? '') === $id && array_key_exists('on', $row)) {
                return YarboMatterFabric::attrBool($row['on']);
            }
        }

        return null;
    }

    private function cachedDeviceSetpoint(string $id): ?float
    {
        foreach ($this->readDeviceCache($this->projectRoot . '/data/home-nodes-cache.json') as $row) {
            if (!is_array($row) || (string) ($row['id'] ?? '') !== $id) {
                continue;
            }
            $celsius = self::optionalCelsius($row['heating_setpoint'] ?? null);
            if ($celsius !== null) {
                return $celsius;
            }
        }
        foreach ($this->load()['last_devices'] ?? [] as $row) {
            if (!is_array($row) || (string) ($row['id'] ?? '') !== $id) {
                continue;
            }
            $celsius = self::optionalCelsius($row['heating_setpoint'] ?? null);
            if ($celsius !== null) {
                return $celsius;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function patchCachedDeviceState(string $id, array $fields): void
    {
        $path = $this->projectRoot . '/data/home-nodes-cache.json';
        $devices = $this->readDeviceCache($path);
        if ($devices === []) {
            $devices = $this->load()['last_devices'] ?? [];
        }
        $found = false;
        foreach ($devices as $i => $row) {
            if (!is_array($row) || (string) ($row['id'] ?? '') !== $id) {
                continue;
            }
            $devices[$i] = $row + [];
            foreach ($fields as $key => $value) {
                $devices[$i][$key] = $value;
            }
            $found = true;
            break;
        }
        if (!$found && $id !== '') {
            $devices[] = ['id' => $id] + $fields;
        }
        if ($devices !== []) {
            $this->writeDeviceCache($path, $devices);
        }
    }

    /**
     * @return array{ok: bool, error: string, devices: list<array<string, mixed>>, fabric?: array<string, mixed>}
     */
    private function liveDevices(float $timeout): array
    {
        $local = $this->devicesWithLiveState();
        if ($timeout <= 0 || $local['devices'] !== []) {
            return $local;
        }
        $agent = YarboMatterAgentClient::fromEnv();
        $nodes = $agent->request(['op' => 'nodes', 'quick' => true], max(8.0, $timeout), false);
        $liveOk = ($nodes['ok'] ?? false) === true;
        $devices = is_array($nodes['devices'] ?? null) ? $nodes['devices'] : [];
        $classified = [];
        foreach ($devices as $row) {
            $classified[] = is_array($row) ? YarboMatterFabric::reclassifyRow($row) : $row;
        }
        $devices = $classified;
        $fabric = is_array($nodes['fabric'] ?? null) ? $nodes['fabric'] : ($local['fabric'] ?? []);
        $error = (string) ($nodes['error'] ?? $local['error']);
        if ($liveOk && $devices !== [] && !self::looksLikeUninterviewedStub($devices)) {
            $localDevices = is_array($local['devices'] ?? null) ? $local['devices'] : [];
            // A thin get_nodes (Hue still interviewing) must not replace a richer cache.
            if (
                $localDevices !== []
                && count($devices) < max(1, (int) floor(count($localDevices) * 0.85))
            ) {
                $devices = self::unionDeviceLists($localDevices, $devices);
            }
            $cachePath = $this->projectRoot . '/data/home-nodes-cache.json';
            $this->writeDeviceCache($cachePath, $devices);
            $this->rememberDevices($devices);

            return [
                'ok' => true,
                'error' => '',
                'devices' => $devices,
                'fabric' => $fabric,
            ];
        }

        $devices = self::preferLiveOrRemembered($devices, $local['devices']);

        return [
            'ok' => $liveOk || $devices !== [],
            'error' => ($liveOk || $devices !== []) ? '' : $error,
            'devices' => $devices,
            'fabric' => $fabric,
        ];
    }

    /**
     * Add newly paired rows onto the remembered list without dropping existing devices.
     *
     * @param list<array<string, mixed>> $base
     * @param list<array<string, mixed>> $incoming
     * @return list<array<string, mixed>>
     */
    /**
     * @param array<string, mixed> $row
     */
    public static function rowLooksHueBridge(array $row): bool
    {
        if (!empty($row['bridge'])) {
            return true;
        }
        $blob = strtolower(trim(implode(' ', [
            (string) ($row['product'] ?? ''),
            (string) ($row['vendor'] ?? ''),
            (string) ($row['source'] ?? ''),
        ])));

        return str_contains($blob, 'hue') || str_contains($blob, 'signify');
    }

    /**
     * Drop remembered Hue ids on interviewed nodes that the live flatten no longer has.
     * A thin / partial interview (busy Bridge) must not wipe the previous child list.
     *
     * @param list<array<string, mixed>> $base
     * @param list<array<string, mixed>> $incoming
     * @param array<int, true> $hueNodeIds
     * @return list<array<string, mixed>>
     */
    public static function replaceHueNodeDevices(array $base, array $incoming, array $hueNodeIds): array
    {
        if ($incoming === [] || $hueNodeIds === []) {
            return self::unionDeviceLists($base, $incoming);
        }
        $prevByNode = [];
        $incByNode = [];
        foreach ($base as $row) {
            if (!is_array($row) || self::looksLikeLeftoverHueEndpoint($row)) {
                continue;
            }
            $nid = self::rowNodeId($row);
            if ($nid > 0 && isset($hueNodeIds[$nid])) {
                $prevByNode[$nid] = ($prevByNode[$nid] ?? 0) + 1;
            }
        }
        foreach ($incoming as $row) {
            if (!is_array($row) || self::looksLikeLeftoverHueEndpoint($row)) {
                continue;
            }
            $nid = self::rowNodeId($row);
            if ($nid > 0 && isset($hueNodeIds[$nid])) {
                $incByNode[$nid] = ($incByNode[$nid] ?? 0) + 1;
            }
        }
        $thinNodes = [];
        foreach ($hueNodeIds as $nid => $_) {
            $nid = (int) $nid;
            $prevN = (int) ($prevByNode[$nid] ?? 0);
            $incN = (int) ($incByNode[$nid] ?? 0);
            if ($prevN > 0 && $incN > 0 && $incN < max(1, (int) floor($prevN * 0.85))) {
                $thinNodes[$nid] = true;
            }
        }
        $byId = [];
        foreach ($base as $row) {
            if (!is_array($row) || self::looksLikeLeftoverHueEndpoint($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $nid = self::rowNodeId($row, $id);
            // Full interview: drop old Hue ids on that node. Thin interview: keep them.
            if ($nid > 0 && isset($hueNodeIds[$nid]) && !isset($thinNodes[$nid])) {
                continue;
            }
            $byId[$id] = $row;
        }
        foreach ($incoming as $row) {
            if (!is_array($row) || self::looksLikeLeftoverHueEndpoint($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            if (!isset($byId[$id])) {
                $byId[$id] = $row;
                continue;
            }
            $byId[$id] = self::copyLiveDeviceFields($byId[$id], $row);
        }

        return array_values($byId);
    }

    /**
     * Copy room/group/name from a dropped Hue parent id onto the live child with the same name.
     *
     * @param array<string, mixed> $store
     * @param list<array<string, mixed>> $previous
     * @param list<array<string, mixed>> $live
     * @return array<string, mixed>
     */
    public static function adoptHueEndpointAliases(array $store, array $previous, array $live): array
    {
        $liveIds = [];
        $liveByNodeName = [];
        foreach ($live as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $liveIds[$id] = true;
            $nid = self::rowNodeId($row, $id);
            $name = self::duplicateNameKey($row);
            if ($name === '' && isset($store['names'][$id])) {
                $name = strtolower(trim((string) $store['names'][$id]));
            }
            if ($nid > 0 && $name !== '') {
                $liveByNodeName[$nid][$name][] = $id;
            }
        }
        foreach ($previous as $row) {
            if (!is_array($row)) {
                continue;
            }
            $oldId = trim((string) ($row['id'] ?? ''));
            if ($oldId === '' || isset($liveIds[$oldId])) {
                continue;
            }
            $nid = self::rowNodeId($row, $oldId);
            $name = self::duplicateNameKey($row);
            if ($name === '' && isset($store['names'][$oldId])) {
                $name = strtolower(trim((string) $store['names'][$oldId]));
            }
            $candidates = $liveByNodeName[$nid][$name] ?? [];
            if ($nid <= 0 || $name === '' || count($candidates) !== 1) {
                continue;
            }
            $newId = $candidates[0];
            foreach (['rooms', 'groups', 'names', 'contact_kind'] as $mapKey) {
                $mapping = is_array($store[$mapKey] ?? null) ? $store[$mapKey] : [];
                if (!isset($mapping[$newId]) && isset($mapping[$oldId])) {
                    $mapping[$newId] = $mapping[$oldId];
                }
                unset($mapping[$oldId]);
                $store[$mapKey] = $mapping;
            }
            if (is_array($store['hidden'] ?? null)) {
                $hidden = [];
                foreach ($store['hidden'] as $item) {
                    $hid = trim((string) $item);
                    $hidden[] = $hid === $oldId ? $newId : $item;
                }
                $store['hidden'] = array_values(array_unique($hidden));
            }
            if (is_array($store['device_order'] ?? null)) {
                $store['device_order'] = array_map(
                    static fn ($item) => trim((string) $item) === $oldId ? $newId : $item,
                    $store['device_order']
                );
            }
            if (is_array($store['paper'] ?? null)) {
                foreach ($store['paper'] as $tablet => $ids) {
                    if (!is_array($ids)) {
                        continue;
                    }
                    $store['paper'][$tablet] = array_map(
                        static fn ($item) => trim((string) $item) === $oldId ? $newId : $item,
                        $ids
                    );
                }
            }
            foreach ($store['scenes'] ?? [] as $i => $scene) {
                if (!is_array($scene) || !is_array($scene['actions'] ?? null)) {
                    continue;
                }
                foreach ($scene['actions'] as $j => $action) {
                    if (is_array($action) && trim((string) ($action['id'] ?? '')) === $oldId) {
                        $store['scenes'][$i]['actions'][$j]['id'] = $newId;
                    }
                }
            }
        }

        return $store;
    }

    /**
     * Add newly paired rows onto the remembered list without dropping existing devices.
     *
     * @param list<array<string, mixed>> $base
     * @param list<array<string, mixed>> $incoming
     * @return list<array<string, mixed>>
     */
    public static function unionDeviceLists(array $base, array $incoming): array
    {
        $byId = [];
        foreach ($base as $row) {
            if (!is_array($row) || self::looksLikeLeftoverHueEndpoint($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id !== '') {
                $byId[$id] = $row;
            }
        }
        foreach ($incoming as $row) {
            if (!is_array($row) || self::looksLikeLeftoverHueEndpoint($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            if (!isset($byId[$id])) {
                $byId[$id] = $row;
                continue;
            }
            $merged = self::copyLiveDeviceFields($byId[$id], $row);
            foreach (['name', 'vendor', 'product', 'source'] as $key) {
                $value = trim((string) ($row[$key] ?? ''));
                if ($value !== '') {
                    $merged[$key] = $value;
                }
            }
            $byId[$id] = $merged;
        }

        return array_values($byId);
    }

    /**
     * Keep the last non-empty Matter list. An empty live reply must not wipe devices.
     *
     * @param list<array<string, mixed>> $live
     * @param list<array<string, mixed>> $remembered
     * @return list<array<string, mixed>>
     */
    public static function preferLiveOrRemembered(array $live, array $remembered): array
    {
        if ($live === [] || (self::looksLikeUninterviewedStub($live) && $remembered !== [])) {
            return $remembered;
        }

        return $live;
    }

    /**
     * An empty Matter node stub (no Hue endpoints yet) must not hide saved lights.
     *
     * @param list<array<string, mixed>> $devices
     */
    public static function looksLikeUninterviewedStub(array $devices): bool
    {
        if ($devices === []) {
            return false;
        }
        foreach ($devices as $row) {
            if (!is_array($row)) {
                return false;
            }
            $name = (string) ($row['name'] ?? '');
            $vendor = trim((string) ($row['vendor'] ?? ''));
            $product = trim((string) ($row['product'] ?? ''));
            if (!str_starts_with($name, 'Matter node ') || $vendor !== '' || $product !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<mixed> $rows
     * @return list<array<string, mixed>>
     */
    private function normalizeLastDevices(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '' || YarboUnifi::isHomeId($id) || self::isLanHomeId($id)
                || self::looksLikeLeftoverHueEndpoint($row)
                || YarboMatterFabric::looksLikeMatterBridgeShell($row)) {
                continue;
            }
            $slim = [
                'id' => $id,
                'node_id' => (int) ($row['node_id'] ?? 0),
                'endpoint' => (int) ($row['endpoint'] ?? 0),
                'name' => (string) ($row['name'] ?? $id),
                'kind' => (string) ($row['kind'] ?? self::KIND_LIGHT),
                'vendor' => (string) ($row['vendor'] ?? ''),
                'product' => (string) ($row['product'] ?? ''),
                'source' => (string) ($row['source'] ?? ''),
                'bridge' => (bool) ($row['bridge'] ?? false),
                'on' => YarboMatterFabric::attrBool($row['on'] ?? false),
                'brightness' => isset($row['brightness']) ? (int) $row['brightness'] : null,
                'dimmable' => (bool) ($row['dimmable'] ?? false),
                'colorable' => (bool) ($row['colorable'] ?? false),
                'color_hs' => (bool) ($row['color_hs'] ?? false),
                'color_xy' => (bool) ($row['color_xy'] ?? false),
                'color_ct' => (bool) ($row['color_ct'] ?? false),
                'color_hex' => (string) ($row['color_hex'] ?? ''),
                'available' => (bool) ($row['available'] ?? true),
            ];
            foreach (['color_temp', 'color_temp_min', 'color_temp_max'] as $kelvinKey) {
                if (isset($row[$kelvinKey]) && is_numeric($row[$kelvinKey])) {
                    $slim[$kelvinKey] = (int) $row[$kelvinKey];
                }
            }
            $kind = strtolower((string) ($row['kind'] ?? ''));
            if ($kind === self::KIND_HEATER || YarboMatterFabric::nameLooksHeater((string) ($row['name'] ?? '') . ' ' . (string) ($row['product'] ?? ''))) {
                $slim['has_thermostat'] = (bool) ($row['has_thermostat'] ?? false)
                    || isset($row['local_temperature'])
                    || isset($row['heating_setpoint']);
                $temp = self::optionalCelsius($row['local_temperature'] ?? null);
                if ($temp !== null) {
                    $slim['local_temperature'] = $temp;
                }
                $set = self::optionalCelsius($row['heating_setpoint'] ?? null);
                if ($set !== null) {
                    $slim['heating_setpoint'] = $set;
                }
                $min = self::optionalCelsius($row['heating_min'] ?? null);
                if ($min !== null) {
                    $slim['heating_min'] = $min;
                }
                $max = self::optionalCelsius($row['heating_max'] ?? null);
                if ($max !== null) {
                    $slim['heating_max'] = $max;
                }
            }
            if ($kind === 'sensor') {
                $temp = self::optionalCelsius($row['temperature'] ?? $row['local_temperature'] ?? null);
                if ($temp !== null) {
                    $slim['temperature'] = $temp;
                }
                if (isset($row['humidity']) && is_numeric($row['humidity'])) {
                    $slim['humidity'] = round((float) $row['humidity'], 1);
                }
                if (array_key_exists('has_open', $row)) {
                    $slim['has_open'] = (bool) $row['has_open'];
                }
                if (array_key_exists('open', $row)) {
                    $slim['open'] = (bool) $row['open'];
                }
                if (array_key_exists('has_motion', $row)) {
                    $slim['has_motion'] = (bool) $row['has_motion'];
                }
                if (array_key_exists('motion', $row) && $row['motion'] !== null) {
                    $slim['motion'] = (bool) $row['motion'];
                }
                if (isset($row['motion_at']) && is_numeric($row['motion_at']) && (int) $row['motion_at'] > 0) {
                    $slim['motion_at'] = (int) $row['motion_at'];
                }
                if (isset($row['status']) && is_string($row['status']) && $row['status'] !== '') {
                    $slim['status'] = $row['status'];
                }
                if (is_array($row['climate_endpoints'] ?? null) && $row['climate_endpoints'] !== []) {
                    $slim['climate_endpoints'] = array_values(array_map(static fn ($ep): int => (int) $ep, $row['climate_endpoints']));
                }
            }
            if ($kind === self::KIND_BUTTON) {
                if (isset($row['press_at']) && is_numeric($row['press_at']) && (int) $row['press_at'] > 0) {
                    $slim['press_at'] = (int) $row['press_at'];
                }
                $gesture = strtolower(trim((string) ($row['press_gesture'] ?? '')));
                if (in_array($gesture, ['press', 'double', 'hold'], true)) {
                    $slim['press_gesture'] = $gesture;
                }
            }
            if ($kind === self::KIND_PLUG) {
                if (isset($row['power_w']) && is_numeric($row['power_w'])) {
                    $slim['power_w'] = round((float) $row['power_w'], 1);
                }
                if (isset($row['voltage_v']) && is_numeric($row['voltage_v'])) {
                    $slim['voltage_v'] = round((float) $row['voltage_v'], 1);
                }
                if (isset($row['current_a']) && is_numeric($row['current_a'])) {
                    $slim['current_a'] = round((float) $row['current_a'], 3);
                }
            }
            if ($kind === self::KIND_VACUUM || YarboMatterFabric::nameLooksVacuum((string) ($row['name'] ?? '') . ' ' . (string) ($row['product'] ?? ''))) {
                $slim['vacuum_status'] = (string) ($row['vacuum_status'] ?? '');
                $slim['vacuum_clean'] = (string) ($row['vacuum_clean'] ?? 'vacuum');
                $battery = self::optionalPercent($row['vacuum_battery'] ?? null);
                if ($battery !== null && $battery > 0) {
                    $slim['vacuum_battery'] = $battery;
                }
                $slim['can_vacuum'] = array_key_exists('can_vacuum', $row) ? (bool) $row['can_vacuum'] : true;
                $slim['can_mop'] = !empty($row['can_mop']);
                $slim['can_vacuum_mop'] = !empty($row['can_vacuum_mop']);
                $slim['can_pause'] = !empty($row['can_pause']);
                $slim['areas'] = self::normalizeVacuumAreas($row['areas'] ?? []);
                $slim['selected_areas'] = self::normalizeVacuumAreaIds($row['selected_areas'] ?? []);
            }
            $out[] = YarboMatterFabric::reclassifyRow($slim);
        }

        return $out;
    }

    /**
     * @return array{devices: list<array<string, mixed>>, fabric_mtime: int, disk_ids: list<string>}
     */
    private function readDeviceCacheBundle(string $path): array
    {
        $empty = ['devices' => [], 'fabric_mtime' => 0, 'disk_ids' => []];
        if (!is_file($path)) {
            return $empty;
        }
        $cached = json_decode((string) file_get_contents($path), true);
        if (!is_array($cached) || (int) ($cached['v'] ?? 0) < 5 || !is_array($cached['devices'] ?? null)) {
            return $empty;
        }
        $devices = [];
        foreach ($cached['devices'] as $row) {
            if (is_array($row) && trim((string) ($row['id'] ?? '')) !== '') {
                $devices[] = $row;
            }
        }
        $diskIds = [];
        foreach (is_array($cached['disk_ids'] ?? null) ? $cached['disk_ids'] : [] as $id) {
            $id = trim((string) $id);
            if ($id !== '') {
                $diskIds[] = $id;
            }
        }

        return [
            'devices' => $devices,
            'fabric_mtime' => (int) ($cached['fabric_mtime'] ?? 0),
            'disk_ids' => $diskIds,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function readDeviceCache(string $path): array
    {
        return $this->readDeviceCacheBundle($path)['devices'];
    }

    /**
     * @param list<array<string, mixed>> $devices
     * @param list<string>|null $diskIds
     */
    private function writeDeviceCache(string $path, array $devices, ?int $fabricMtime = null, ?array $diskIds = null): void
    {
        $prev = $this->readDeviceCacheBundle($path);
        $mtime = $fabricMtime ?? $prev['fabric_mtime'];
        $ids = $diskIds ?? $prev['disk_ids'];
        @file_put_contents($path, json_encode([
            'v' => 6,
            'saved_at' => time(),
            'fabric_mtime' => $mtime,
            'disk_ids' => array_values($ids),
            'devices' => self::dropLeftoverHueEndpoints($devices),
        ], JSON_UNESCAPED_SLASHES));
    }

    /**
     * Rebuild light rows from names, rooms, groups, and scene members when live/disk lists are empty.
     *
     * @param array<string, mixed> $store
     * @return list<array<string, mixed>>
     */
    private function devicesFromStoreHints(array $store): array
    {
        $ids = [];
        foreach (array_keys($store['names'] ?? []) as $id) {
            $ids[(string) $id] = true;
        }
        foreach (array_keys($store['rooms'] ?? []) as $id) {
            $ids[(string) $id] = true;
        }
        foreach (array_keys($store['groups'] ?? []) as $id) {
            $ids[(string) $id] = true;
        }
        foreach ($store['device_order'] ?? [] as $id) {
            $ids[(string) $id] = true;
        }
        foreach ($store['scenes'] ?? [] as $scene) {
            if (!is_array($scene)) {
                continue;
            }
            foreach ($scene['actions'] ?? [] as $action) {
                if (!is_array($action)) {
                    continue;
                }
                $id = trim((string) ($action['id'] ?? ''));
                if ($id !== '' && !str_starts_with($id, 'scene:')) {
                    $ids[$id] = true;
                }
            }
        }
        foreach ($store['paper'] ?? [] as $list) {
            if (!is_array($list)) {
                continue;
            }
            foreach ($list as $id) {
                $id = trim((string) $id);
                if ($id !== '' && !str_starts_with($id, 'scene:')) {
                    $ids[$id] = true;
                }
            }
        }
        $out = [];
        foreach (array_keys($ids) as $rawId) {
            // PHP casts numeric string keys to int — cast back before str_contains.
            $id = (string) $rawId;
            if ($id === '' || !str_contains($id, ':')) {
                continue;
            }
            [$nodeS, $epS] = explode(':', $id, 2);
            $nodeId = (int) $nodeS;
            $endpoint = (int) $epS;
            if ($nodeId <= 0 || $endpoint < 0) {
                continue;
            }
            $row = YarboMatterFabric::reclassifyRow([
                'id' => $id,
                'node_id' => $nodeId,
                'endpoint' => $endpoint,
                'name' => (string) ($store['names'][$id] ?? $id),
                'kind' => self::KIND_LIGHT,
                'vendor' => '',
                'product' => '',
                'source' => 'saved',
                'bridge' => true,
                'on' => false,
                'brightness' => null,
                'dimmable' => false,
                'colorable' => false,
                'color_hs' => false,
                'color_xy' => false,
                'color_ct' => false,
                'color_hex' => '',
                'available' => false,
            ]);
            if (self::looksLikeLeftoverHueEndpoint($row) || YarboMatterFabric::looksLikeMatterBridgeShell($row)) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Hue dimmer / tap dial remotes (not wall-module load relays).
     *
     * @param array<string, mixed> $row
     */
    public static function isHueRemoteSwitchRow(array $row): bool
    {
        $kind = strtolower(trim((string) ($row['kind'] ?? '')));
        if ($kind === self::KIND_BUTTON) {
            return true;
        }
        if ($kind !== self::KIND_SWITCH) {
            return false;
        }

        return !YarboMatterFabric::switchRowIsLoadRelay($row);
    }

    /**
     * Stable hide fingerprint so rematch can re-apply after endpoint ids move.
     *
     * @param array<string, mixed> $row
     */
    public static function hiddenKeyForRow(array $row): string
    {
        $kind = strtolower(trim((string) ($row['kind'] ?? 'light')));
        if ($kind === '') {
            $kind = 'light';
        }
        $name = self::hiddenNameKey((string) ($row['name'] ?? ''));
        if ($name === '') {
            return '';
        }

        return $kind . '|' . $name;
    }

    /** Normalized name half of a hide fingerprint (`kind|name`). */
    public static function hiddenNameKey(string $name): string
    {
        $name = strtolower(trim($name));
        $name = preg_replace('/\s+/', ' ', $name) ?? $name;

        return $name;
    }

    /**
     * Name from a fingerprint, ignoring kind (Workbench may flip light↔switch).
     */
    public static function hiddenNameFromKey(string $key): string
    {
        $key = strtolower(trim($key));
        $pos = strpos($key, '|');
        if ($pos === false) {
            return '';
        }

        return self::hiddenNameKey(substr($key, $pos + 1));
    }

    /**
     * Unhide must stick across kind flips (wall-module Workbench → light).
     *
     * @param array<string, mixed> $row
     * @param array<string, true> $revealedKeys
     */
    public static function rowIsRevealed(array $row, array $revealedKeys): bool
    {
        if ($revealedKeys === []) {
            return false;
        }
        $key = self::hiddenKeyForRow($row);
        if ($key !== '' && isset($revealedKeys[$key])) {
            return true;
        }
        $name = self::hiddenNameKey((string) ($row['name'] ?? ''));
        if ($name === '') {
            return false;
        }
        foreach ($revealedKeys as $rk => $_true) {
            if (self::hiddenNameFromKey((string) $rk) === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $keys
     * @return list<string>
     */
    public static function stripHiddenKeysForName(array $keys, string $name): array
    {
        $name = self::hiddenNameKey($name);
        if ($name === '') {
            return $keys;
        }

        return array_values(array_filter(
            $keys,
            static fn (string $key): bool => self::hiddenNameFromKey($key) !== $name
        ));
    }

    /**
     * Reveal every common kind for a name so rematch/kind flip cannot re-hide.
     *
     * @return list<string>
     */
    public static function revealKeysForName(string $name): array
    {
        $name = self::hiddenNameKey($name);
        if ($name === '') {
            return [];
        }
        $out = [];
        foreach (['light', 'switch', 'plug', 'button', 'sensor', 'heater', 'vacuum'] as $kind) {
            $out[] = $kind . '|' . $name;
        }

        return $out;
    }

    /**
     * @param list<string>|mixed $keys
     * @return list<string>
     */
    private function normalizeHiddenKeys(mixed $keys): array
    {
        if (!is_array($keys)) {
            return [];
        }
        $out = [];
        $seen = [];
        foreach ($keys as $key) {
            $key = strtolower(trim((string) $key));
            if ($key === '' || !str_contains($key, '|') || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $key;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, true> $hiddenKeys
     */
    private function rowMatchesHiddenKeys(array $row, array $hiddenKeys): bool
    {
        if ($hiddenKeys === []) {
            return false;
        }
        $key = self::hiddenKeyForRow($row);

        return $key !== '' && isset($hiddenKeys[$key]);
    }

    /**
     * @param list<string> $ids
     * @return array<string, string>
     */
    private function hiddenKeysForIds(array $ids): array
    {
        $store = $this->load();
        $names = is_array($store['names'] ?? null) ? $store['names'] : [];
        $kindById = [];
        $nameById = [];
        foreach ($store['last_devices'] ?? [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $kindById[$id] = (string) ($row['kind'] ?? 'light');
            $nameById[$id] = (string) ($row['name'] ?? '');
        }
        $out = [];
        foreach ($ids as $id) {
            $id = trim((string) $id);
            if ($id === '') {
                continue;
            }
            $name = trim((string) (($names[$id] ?? null) ?: ($nameById[$id] ?? '')));
            if ($name === '') {
                continue;
            }
            $key = self::hiddenKeyForRow([
                'id' => $id,
                'name' => $name,
                'kind' => (string) ($kindById[$id] ?? 'light'),
            ]);
            if ($key !== '') {
                $out[$id] = $key;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $ids
     * @param list<string> $keys
     */
    private function persistAutoHidden(array $ids, array $keys): void
    {
        $ids = $this->normalizeIdList($ids);
        $keys = $this->normalizeHiddenKeys($keys);
        if ($ids === [] && $keys === []) {
            return;
        }
        // Avoid taking home.json.lock on every Home poll once remotes are already
        // recorded — that lock contended with Matter rematch and made light taps
        // toast Matter command timed out.
        $current = $this->load();
        $haveIds = array_fill_keys(
            is_array($current['hidden'] ?? null) ? $current['hidden'] : [],
            true
        );
        $haveKeys = array_fill_keys(
            is_array($current['hidden_keys'] ?? null) ? $current['hidden_keys'] : [],
            true
        );
        $needIds = [];
        foreach ($ids as $id) {
            if (!isset($haveIds[$id])) {
                $needIds[] = $id;
            }
        }
        $needKeys = [];
        foreach ($keys as $key) {
            if (!isset($haveKeys[$key])) {
                $needKeys[] = $key;
            }
        }
        if ($needIds === [] && $needKeys === []) {
            return;
        }
        $this->withStoreLock(function (array &$store) use ($needIds, $needKeys): array|false {
            $list = is_array($store['hidden'] ?? null) ? $store['hidden'] : [];
            $keyList = is_array($store['hidden_keys'] ?? null) ? $store['hidden_keys'] : [];
            $changed = false;
            foreach ($needIds as $id) {
                if (!in_array($id, $list, true)) {
                    $list[] = $id;
                    $changed = true;
                }
            }
            foreach ($needKeys as $key) {
                if (!in_array($key, $keyList, true)) {
                    $keyList[] = $key;
                    $changed = true;
                }
            }
            if (!$changed) {
                return false;
            }
            $store['hidden'] = $this->normalizeIdList($list);
            $store['hidden_keys'] = $this->normalizeHiddenKeys($keyList);

            return ['ok' => true];
        });
    }

    /**
     * After Hue rematch, hidden may still list the old endpoint while live uses a
     * new one — follow the name (or same-node room/group) onto the live id.
     *
     * @param array<string, mixed> $store
     * @param list<array<string, mixed>> $devices
     * @return array<string, mixed>
     */
    public function repairOrphanedHidden(array $store, array $devices): array
    {
        $hidden = is_array($store['hidden'] ?? null) ? $store['hidden'] : [];
        $hiddenKeys = $this->normalizeHiddenKeys(
            is_array($store['hidden_keys'] ?? null) ? $store['hidden_keys'] : []
        );
        if ($hidden === [] && $hiddenKeys === []) {
            return $store;
        }
        $names = is_array($store['names'] ?? null) ? $store['names'] : [];
        $rooms = is_array($store['rooms'] ?? null) ? $store['rooms'] : [];
        $groups = is_array($store['groups'] ?? null) ? $store['groups'] : [];
        $lastById = [];
        foreach ($store['last_devices'] ?? [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $did = trim((string) ($row['id'] ?? ''));
            if ($did !== '') {
                $lastById[$did] = strtolower(trim((string) ($row['name'] ?? '')));
            }
        }
        $liveById = [];
        $liveByName = [];
        $liveByNode = [];
        $liveRows = [];
        foreach ($devices as $row) {
            if (!is_array($row)) {
                continue;
            }
            $did = trim((string) ($row['id'] ?? ''));
            if ($did === '') {
                continue;
            }
            $label = strtolower(trim((string) ($names[$did] ?? $row['name'] ?? '')));
            $liveById[$did] = $label;
            $liveRows[$did] = $row + ['name' => $label !== '' ? $label : (string) ($row['name'] ?? '')];
            if ($label !== '' && !preg_match('/^(?:light|lamp|bulb|device|switch)\s*\d*$/', $label)) {
                // Keep every live id for a name — Hue remotes often share one label.
                $liveByName[$label][] = $did;
            }
            $nid = self::rowNodeId($row, $did);
            if ($nid > 0) {
                $liveByNode[$nid][] = $did;
            }
        }
        $next = [];
        $seen = [];
        $changed = false;
        foreach ($hidden as $raw) {
            $hid = trim((string) $raw);
            if ($hid === '' || isset($seen[$hid])) {
                continue;
            }
            if (isset($liveById[$hid])) {
                $next[] = $hid;
                $seen[$hid] = true;
                continue;
            }
            $label = strtolower(trim((string) ($names[$hid] ?? $lastById[$hid] ?? '')));
            $matches = [];
            if ($label !== '' && !preg_match('/^(?:light|lamp|bulb|device|switch)\s*\d*$/', $label)) {
                $matches = $liveByName[$label] ?? [];
            }
            if ($matches === []) {
                $nid = 0;
                if (str_contains($hid, ':')) {
                    $nid = (int) explode(':', $hid, 2)[0];
                }
                $room = (string) ($rooms[$hid] ?? '');
                $group = (string) ($groups[$hid] ?? '');
                $peers = [];
                foreach ($liveByNode[$nid] ?? [] as $did) {
                    if ($did === $hid) {
                        continue;
                    }
                    $sameRoom = $room !== '' && (string) ($rooms[$did] ?? '') === $room;
                    $sameGroup = $group !== '' && (string) ($groups[$did] ?? '') === $group;
                    $sameName = $label !== '' && ($liveById[$did] ?? '') === $label;
                    if ($sameRoom || $sameGroup || $sameName) {
                        $peers[] = $did;
                    }
                }
                if (count($peers) === 1) {
                    $matches = [$peers[0]];
                }
            }
            if ($matches !== []) {
                $revealedEarly = array_fill_keys(
                    $this->normalizeHiddenKeys(
                        is_array($store['revealed_keys'] ?? null) ? $store['revealed_keys'] : []
                    ),
                    true
                );
                foreach ($matches as $match) {
                    $match = trim((string) $match);
                    if ($match === '' || isset($seen[$match])) {
                        continue;
                    }
                    $probe = $liveRows[$match] ?? ['id' => $match, 'name' => $liveById[$match] ?? $label];
                    $probe['name'] = (string) ($names[$match] ?? $probe['name'] ?? '');
                    // Orphan rematch must not re-hide a light the user Unhid or roomed.
                    if (self::rowIsRevealed($probe, $revealedEarly)) {
                        $changed = true;
                        continue;
                    }
                    if (trim((string) ($rooms[$match] ?? '')) !== '') {
                        $changed = true;
                        continue;
                    }
                    $next[] = $match;
                    $seen[$match] = true;
                    if ($match !== $hid) {
                        $changed = true;
                    }
                }
                continue;
            }
            $next[] = $hid;
            $seen[$hid] = true;
        }
        // Fingerprints re-hide every live row that matches (all three "Hue dimmer switch 4"),
        // unless the user Unhid (any kind) or assigned a room.
        $keySet = array_fill_keys($hiddenKeys, true);
        $revealed = array_fill_keys(
            $this->normalizeHiddenKeys(
                is_array($store['revealed_keys'] ?? null) ? $store['revealed_keys'] : []
            ),
            true
        );
        foreach ($liveRows as $did => $row) {
            if (isset($seen[$did])) {
                continue;
            }
            $probe = [
                'id' => $did,
                'name' => (string) ($names[$did] ?? $row['name'] ?? ''),
                'kind' => (string) ($row['kind'] ?? 'light'),
            ];
            if (self::rowIsRevealed($probe, $revealed)) {
                continue;
            }
            if (trim((string) ($rooms[$did] ?? '')) !== '') {
                continue;
            }
            if (!$this->rowMatchesHiddenKeys($probe, $keySet)) {
                continue;
            }
            $next[] = $did;
            $seen[$did] = true;
            $changed = true;
        }
        if (!$changed) {
            return $store;
        }
        $normalized = $this->normalizeIdList($next);
        $store['hidden'] = $normalized;
        $this->withStoreLock(function (array &$locked) use ($normalized): array {
            $locked['hidden'] = $normalized;

            return ['ok' => true];
        });

        return $store;
    }

    /**
     * Mill split nodes change id from node:1 (OnOff) to node:2 (thermostat).
     * Copy name/room/group/hidden from the old endpoint when this node has one heater.
     *
     * @param array<string, mixed> $store
     * @param list<array<string, mixed>> $devices
     * @return array<string, mixed>
     */
    public function adoptLoneHeaterIds(array $store, array $devices): array
    {
        $byNode = [];
        foreach ($devices as $device) {
            if (!is_array($device) || !self::liveRowLooksHeater($device)) {
                continue;
            }
            $id = trim((string) ($device['id'] ?? ''));
            $nid = self::rowNodeId($device, $id);
            if ($id === '' || $nid <= 0) {
                continue;
            }
            $byNode[$nid][] = $id;
        }
        $changed = false;
        foreach ($byNode as $nid => $ids) {
            $ids = array_values(array_unique($ids));
            if (count($ids) !== 1) {
                continue;
            }
            $newId = $ids[0];
            $prefix = $nid . ':';
            foreach (['names', 'rooms', 'groups', 'contact_kind'] as $key) {
                $map = is_array($store[$key] ?? null) ? $store[$key] : [];
                if (isset($map[$newId])) {
                    continue;
                }
                foreach ($map as $oldId => $val) {
                    if (is_string($oldId) && str_starts_with($oldId, $prefix) && $oldId !== $newId) {
                        $store[$key][$newId] = $val;
                        $changed = true;
                        break;
                    }
                }
            }
            // Drop orphan endpoint hides — never promote them onto the live id
            // (that re-hid heaters / IKEA climate after every Home refresh).
            $hidden = is_array($store['hidden'] ?? null) ? $store['hidden'] : [];
            $nextHidden = [];
            $hideChanged = false;
            foreach ($hidden as $oldId) {
                if (!is_string($oldId)) {
                    continue;
                }
                if (str_starts_with($oldId, $prefix) && $oldId !== $newId) {
                    $hideChanged = true;
                    continue;
                }
                $nextHidden[] = $oldId;
            }
            if ($hideChanged) {
                $store['hidden'] = $this->normalizeIdList($nextHidden);
                $changed = true;
            }
            $order = is_array($store['device_order'] ?? null) ? $store['device_order'] : [];
            if (!in_array($newId, $order, true)) {
                foreach ($order as $i => $oldId) {
                    if (is_string($oldId) && str_starts_with($oldId, $prefix) && $oldId !== $newId) {
                        $store['device_order'][$i] = $newId;
                        $changed = true;
                        break;
                    }
                }
            }
        }
        if ($changed) {
            $this->persistAdoptedMeta($store);
        }

        return $this->load();
    }

    /**
     * TIMMERFLOTTE temperature and humidity endpoints share one id.
     * Keep the room, group, and a single name on that id.
     *
     * @param array<string, mixed> $store
     * @param list<array<string, mixed>> $devices
     * @return array<string, mixed>
     */
    public function adoptSplitClimateIds(array $store, array $devices): array
    {
        $changed = false;
        foreach ($devices as $device) {
            if (!is_array($device)) {
                continue;
            }
            $eps = $device['climate_endpoints'] ?? null;
            if (!is_array($eps) || count($eps) < 2) {
                continue;
            }
            $id = trim((string) ($device['id'] ?? ''));
            $nid = (int) ($device['node_id'] ?? 0);
            if ($id === '' || $nid <= 0) {
                continue;
            }
            $siblings = [];
            foreach ($eps as $ep) {
                $sib = $nid . ':' . (int) $ep;
                if ($sib !== $id) {
                    $siblings[] = $sib;
                }
            }
            foreach (['rooms', 'groups', 'contact_kind'] as $key) {
                $map = is_array($store[$key] ?? null) ? $store[$key] : [];
                if (isset($map[$id]) && trim((string) $map[$id]) !== '') {
                    continue;
                }
                foreach ($siblings as $sib) {
                    if (isset($map[$sib]) && trim((string) $map[$sib]) !== '') {
                        $store[$key][$id] = $map[$sib];
                        $changed = true;
                        break;
                    }
                }
            }
            $labels = [];
            foreach (array_merge([$id], $siblings) as $sid) {
                $saved = trim((string) ($store['names'][$sid] ?? ''));
                if ($saved !== '') {
                    $labels[] = $saved;
                }
            }
            $deviceName = trim((string) ($device['name'] ?? ''));
            if ($deviceName !== '') {
                $labels[] = $deviceName;
            }
            $stem = YarboMatterFabric::combinedClimateName($labels, (string) ($device['product'] ?? ''));
            $current = trim((string) ($store['names'][$id] ?? ''));
            $currentIsMetric = $current !== '' && YarboMatterFabric::climateNameStem($current) !== $current;
            if ($stem !== '' && ($current === '' || $currentIsMetric) && $current !== $stem) {
                $store['names'][$id] = $stem;
                $changed = true;
            }
            // Drop orphan sibling hides — never rewrite them onto the live
            // climate id (IKEA temp sensors bounced back to Hidden on refresh).
            $hidden = is_array($store['hidden'] ?? null) ? $store['hidden'] : [];
            $nextHidden = [];
            $hideChanged = false;
            $sibSet = array_fill_keys($siblings, true);
            foreach ($hidden as $oldId) {
                if (!is_string($oldId)) {
                    continue;
                }
                if (isset($sibSet[$oldId])) {
                    $hideChanged = true;
                    continue;
                }
                $nextHidden[] = $oldId;
            }
            if ($hideChanged) {
                $store['hidden'] = $this->normalizeIdList($nextHidden);
                $changed = true;
            }
            $order = is_array($store['device_order'] ?? null) ? $store['device_order'] : [];
            if (!in_array($id, $order, true)) {
                foreach ($order as $i => $oldId) {
                    if (is_string($oldId) && in_array($oldId, $siblings, true)) {
                        $store['device_order'][$i] = $id;
                        $changed = true;
                        break;
                    }
                }
            }
        }
        if ($changed) {
            $this->persistAdoptedMeta($store);
        }

        return $this->load();
    }

    /**
     * Persist heater/climate adopt under the shared lock so a concurrent room
     * assign / Unhide is not overwritten by a stale whole-file write.
     *
     * @param array<string, mixed> $store
     */
    private function persistAdoptedMeta(array $store): void
    {
        $names = is_array($store['names'] ?? null) ? $store['names'] : [];
        $rooms = is_array($store['rooms'] ?? null) ? $store['rooms'] : [];
        $groups = is_array($store['groups'] ?? null) ? $store['groups'] : [];
        $contact = is_array($store['contact_kind'] ?? null) ? $store['contact_kind'] : [];
        $hidden = $this->normalizeIdList(is_array($store['hidden'] ?? null) ? $store['hidden'] : []);
        $order = is_array($store['device_order'] ?? null) ? $store['device_order'] : [];
        $this->withStoreLock(function (array &$locked) use ($names, $rooms, $groups, $contact, $hidden, $order): array {
            foreach ($names as $id => $name) {
                $id = trim((string) $id);
                $name = trim((string) $name);
                if ($id !== '' && $name !== '' && trim((string) ($locked['names'][$id] ?? '')) === '') {
                    $locked['names'][$id] = $name;
                }
            }
            foreach ($rooms as $id => $roomId) {
                $id = trim((string) $id);
                $roomId = trim((string) $roomId);
                if ($id !== '' && $roomId !== '' && trim((string) ($locked['rooms'][$id] ?? '')) === '') {
                    $locked['rooms'][$id] = $roomId;
                }
            }
            foreach ($groups as $id => $groupId) {
                $id = trim((string) $id);
                $groupId = trim((string) $groupId);
                if ($id !== '' && $groupId !== '' && trim((string) ($locked['groups'][$id] ?? '')) === '') {
                    $locked['groups'][$id] = $groupId;
                }
            }
            foreach ($contact as $id => $role) {
                $id = trim((string) $id);
                if ($id !== '' && trim((string) ($locked['contact_kind'][$id] ?? '')) === '') {
                    $locked['contact_kind'][$id] = $role;
                }
            }
            // Prefer the adopted hidden list only when it removed ids (orphans).
            // Never re-add hides the user just cleared.
            $liveHidden = $this->normalizeIdList(is_array($locked['hidden'] ?? null) ? $locked['hidden'] : []);
            $drop = array_diff($liveHidden, $hidden);
            if ($drop !== []) {
                $dropSet = array_fill_keys($drop, true);
                $locked['hidden'] = array_values(array_filter(
                    $liveHidden,
                    static fn (string $id): bool => !isset($dropSet[$id])
                ));
            }
            foreach ($order as $i => $id) {
                $id = trim((string) $id);
                if ($id === '' || in_array($id, $locked['device_order'] ?? [], true)) {
                    continue;
                }
                // Replace orphan sibling slots when present.
                if (isset($locked['device_order'][$i])) {
                    $locked['device_order'][$i] = $id;
                }
            }

            return ['ok' => true];
        });
    }

    private function rememberDevices(array $devices): void
    {
        $slim = $this->normalizeLastDevices($devices);
        if ($slim === []) {
            return;
        }
        // Only touch last_devices under the lock — a whole-file write of a store
        // loaded before Unhide/room assign was wiping those edits on refresh.
        $this->withStoreLock(function (array &$store) use ($slim): array|false {
            $existing = $store['last_devices'] ?? [];
            // A thinner live/disk snapshot must not erase remembered devices.
            if (is_array($existing) && $existing !== [] && count($slim) < max(1, (int) floor(count($existing) * 0.85))) {
                $slim = self::normalizeLastDevices(self::unionDeviceLists($existing, $slim));
            }
            if ($existing === $slim || self::lastDevicesTopologyKey($existing) === self::lastDevicesTopologyKey($slim)) {
                return false;
            }
            $store['last_devices'] = $slim;

            return ['ok' => true];
        });
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    public static function lastDevicesTopologyKey(array $rows): string
    {
        $parts = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $parts[] = $id
                . ':' . (string) ($row['kind'] ?? '')
                . ':' . (int) ($row['node_id'] ?? 0)
                . ':' . (int) ($row['endpoint'] ?? 0);
        }
        sort($parts);

        return implode('|', $parts);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rememberedOrCached(string $cachePath): array
    {
        $cached = $this->readDeviceCache($cachePath);
        if ($cached !== []) {
            return $cached;
        }

        return $this->load()['last_devices'] ?? [];
    }

    /**
     * @param list<array<string, mixed>> $devices
     * @return list<array<string, mixed>>
     */
    private function markDevicesUnavailable(array $devices): array
    {
        $out = [];
        foreach ($devices as $row) {
            if (!is_array($row)) {
                continue;
            }
            $row['available'] = false;
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @return list<array{id: string, name: string, kind: string, on: bool}>
     */
    public function paperItems(?string $tabletId): array
    {
        if ($tabletId === null || $tabletId === '') {
            return [];
        }
        $store = $this->load();
        $live = $this->devicesWithLiveState();
        $live['devices'] = $this->mergeUnifiDevices($live['devices'], true);
        $live['devices'] = $this->mergeLanDevices($live['devices']);
        $byId = [];
        foreach ($live['devices'] as $device) {
            if (!is_array($device)) {
                continue;
            }
            $id = (string) ($device['id'] ?? '');
            if ($id === '' || in_array($id, $store['hidden'], true)) {
                continue;
            }
            $byId[$id] = $this->paperItemFromDevice($device, $store);
        }
        // Dashboard adds Hisense after the Matter list. Companions need the same rows.
        foreach ((new YarboHisense($this->projectRoot))->homeRows() as $tv) {
            if (!is_array($tv)) {
                continue;
            }
            $id = (string) ($tv['id'] ?? '');
            if ($id === '' || in_array($id, $store['hidden'], true) || isset($byId[$id])) {
                continue;
            }
            $byId[$id] = $this->paperItemFromDevice($tv, $store);
        }
        foreach ($store['scenes'] as $scene) {
            if (!is_array($scene)) {
                continue;
            }
            $sid = 'scene:' . (string) ($scene['id'] ?? '');
            $byId[$sid] = [
                'id' => $sid,
                'name' => (string) ($scene['name'] ?? 'Scene'),
                'kind' => self::KIND_SCENE,
                'on' => $this->sceneIsActive($scene, $byId),
            ];
        }
        $assigned = $store['paper'][$tabletId] ?? [];
        $out = [];
        foreach ($assigned as $id) {
            if (!isset($byId[$id])) {
                continue;
            }
            $item = $byId[$id];
            $row = [
                'id' => (string) $item['id'],
                'name' => YarboHub::normalizeDisplayName((string) $item['name'], self::PAPER_NAME_MAX) ?: (string) $item['id'],
                'kind' => (string) ($item['kind'] ?? self::KIND_LIGHT),
                'on' => YarboMatterFabric::attrBool($item['on'] ?? false),
            ];
            if (($row['kind'] ?? '') === 'tv') {
                $row['volume'] = array_key_exists('volume', $item) && $item['volume'] !== null && is_numeric($item['volume'])
                    ? max(0, min(100, (int) $item['volume']))
                    : null;
                $row['muted'] = array_key_exists('muted', $item) && $item['muted'] !== null ? (bool) $item['muted'] : null;
                $row['inputs'] = is_array($item['inputs'] ?? null) ? $item['inputs'] : [];
                $row['input'] = (string) ($item['input'] ?? '');
                $row['input_name'] = (string) ($item['input_name'] ?? '');
            }
            foreach (['brightness', 'dimmable', 'power_w', 'open_pct', 'colorable', 'color_ct', 'color_hex', 'color_temp', 'color_temp_min', 'color_temp_max'] as $extra) {
                if (array_key_exists($extra, $item)) {
                    $row[$extra] = $item[$extra];
                }
            }
            $out[] = $row;
            if (count($out) >= self::PAPER_MAX) {
                break;
            }
        }

        return $out;
    }

    /**
     * Matter vacuums for the PaperMono ROBOTS page. Not tablet HOUSE assignment.
     *
     * @return list<array<string, mixed>>
     */
    public function paperRobotVacuums(): array
    {
        $store = $this->load();
        $hidden = array_fill_keys($store['hidden'], true);
        $live = $this->devicesWithLiveState();
        $out = [];
        foreach ($live['devices'] as $device) {
            if (!is_array($device)) {
                continue;
            }
            $id = trim((string) ($device['id'] ?? ''));
            if ($id === '' || isset($hidden[$id])) {
                continue;
            }
            $kind = strtolower(trim((string) ($device['kind'] ?? '')));
            $looksVac = $kind === self::KIND_VACUUM
                || YarboMatterFabric::nameLooksVacuum((string) ($device['name'] ?? '') . ' ' . (string) ($device['product'] ?? ''));
            if (!$looksVac) {
                continue;
            }
            $areas = array_slice(self::normalizeVacuumAreas($device['areas'] ?? []), 0, self::PAPER_ROBOT_AREA_MAX);
            $areaIds = [];
            foreach ($areas as $area) {
                $areaIds[] = (int) $area['id'];
            }
            $selected = [];
            foreach (self::normalizeVacuumAreaIds($device['selected_areas'] ?? []) as $areaId) {
                if (in_array($areaId, $areaIds, true)) {
                    $selected[] = $areaId;
                }
            }
            $status = trim((string) ($device['vacuum_status'] ?? ''));
            if ($status === '') {
                $status = !empty($device['on']) ? 'Cleaning' : 'Idle';
            }
            if ($status === 'Charging') {
                $status = !empty($device['on']) ? 'Cleaning' : 'Docked';
            }
            $battery = self::optionalPercent($device['vacuum_battery'] ?? null);
            $label = $status;
            if ($battery !== null && $battery > 0) {
                $label .= ' · ' . $battery . '%';
            }
            $clean = strtolower(trim((string) ($device['vacuum_clean'] ?? 'vacuum')));
            if (!in_array($clean, ['vacuum', 'mop', 'vacuum_mop'], true)) {
                $clean = 'vacuum';
            }
            $row = [
                'id' => $id,
                'kind' => 'vacuum',
                'name' => YarboHub::normalizeDisplayName(
                    (string) ($store['names'][$id] ?? $device['name'] ?? $id),
                    self::PAPER_NAME_MAX,
                ) ?: $id,
                'status' => $label,
                'vacuum_clean' => $clean,
                'can_mop' => !empty($device['can_mop']),
                'can_vacuum_mop' => !empty($device['can_vacuum_mop']),
                'can_pause' => array_key_exists('can_pause', $device) ? !empty($device['can_pause']) : true,
                'areas' => $areas,
                'selected_areas' => $selected,
            ];
            $roomId = trim((string) ($store['rooms'][$id] ?? ''));
            if ($roomId !== '') {
                foreach ($store['room_defs'] as $def) {
                    if ((string) ($def['id'] ?? '') === $roomId) {
                        $roomName = YarboHub::normalizeDisplayName((string) ($def['name'] ?? ''), 24);
                        if ($roomName !== '') {
                            $row['room'] = $roomName;
                        }
                        break;
                    }
                }
            }
            $out[] = $row;
            if (count($out) >= self::PAPER_MAX) {
                break;
            }
        }

        return $out;
    }

    /**
     * Temperature sensors and heaters for the Round lock screen.
     *
     * @return list<array<string, mixed>>
     */
    public function paperClimateDevices(): array
    {
        $live = $this->devicesWithLiveState();

        return is_array($live['devices'] ?? null) ? $live['devices'] : [];
    }

    /**
     * Matter heaters for the PaperMono HEAT page. Not tablet HOUSE assignment.
     * Row titles prefer the Home room when the device still has a stock Heater name.
     *
     * @return list<array{id: string, name: string, on: bool, set: float, min: float, max: float, temp?: float}>
     */
    public function paperHeatItems(): array
    {
        $store = $this->load();
        $hidden = array_fill_keys($store['hidden'], true);
        $live = $this->devicesWithLiveState();
        $items = [];
        foreach ($live['devices'] as $device) {
            if (!is_array($device)) {
                continue;
            }
            $id = trim((string) ($device['id'] ?? ''));
            if ($id === '' || isset($hidden[$id])) {
                continue;
            }
            $kind = strtolower(trim((string) ($device['kind'] ?? '')));
            if ($kind === self::KIND_VACUUM || $kind === self::KIND_SCENE) {
                continue;
            }
            if ($kind !== self::KIND_HEATER
                && !self::liveRowLooksHeater($device)
                && !self::cachedRowLooksHeater($device)) {
                continue;
            }
            $min = self::optionalCelsius($device['heating_min'] ?? 5) ?? 5.0;
            $max = self::optionalCelsius($device['heating_max'] ?? 35) ?? 35.0;
            if ($min > $max) {
                $tmp = $min;
                $min = $max;
                $max = $tmp;
            }
            $set = self::optionalCelsius($device['heating_setpoint'] ?? null);
            if ($set === null) {
                $set = 21.0;
            }
            $set = max($min, min($max, $set));
            $row = [
                'id' => $id,
                'name' => $this->paperHeatLabel($store, $id, (string) ($device['name'] ?? '')),
                'on' => YarboMatterFabric::attrBool($device['on'] ?? false),
                'set' => $set,
                'min' => $min,
                'max' => $max,
            ];
            $temp = self::optionalCelsius($device['local_temperature'] ?? null);
            if ($temp !== null) {
                $row['temp'] = $temp;
            }
            $items[] = $row;
        }
        $items = $this->applyIdOrder($items, $store['device_order'] ?? []);
        if (count($items) > self::PAPER_HEAT_MAX) {
            $items = array_slice($items, 0, self::PAPER_HEAT_MAX);
        }

        return $items;
    }

    /**
     * HEAT row title: Home room when the heater still has a stock name (Mill “Heater”),
     * otherwise the custom Home name, then the Matter name.
     *
     * @param array{names?: array<string, string>, rooms?: array<string, string>, room_defs?: list<array{id?: string, name?: string}>} $store
     */
    private function paperHeatLabel(array $store, string $id, string $deviceName): string
    {
        $custom = YarboHub::normalizeDisplayName((string) ($store['names'][$id] ?? ''), self::PAPER_NAME_MAX);
        $fallback = YarboHub::normalizeDisplayName($deviceName, self::PAPER_NAME_MAX);
        $candidate = $custom !== '' ? $custom : $fallback;
        $roomName = '';
        $roomId = trim((string) ($store['rooms'][$id] ?? ''));
        if ($roomId !== '') {
            foreach ($store['room_defs'] ?? [] as $def) {
                if (!is_array($def) || (string) ($def['id'] ?? '') !== $roomId) {
                    continue;
                }
                $roomName = YarboHub::normalizeDisplayName((string) ($def['name'] ?? ''), self::PAPER_NAME_MAX);
                break;
            }
        }
        if ($roomName !== '' && ($candidate === '' || self::paperHeatLabelIsGeneric($candidate))) {
            return $roomName;
        }
        if ($candidate !== '') {
            return $candidate;
        }
        if ($roomName !== '') {
            return $roomName;
        }

        return $id;
    }

    /** Stock Matter / kind labels that are useless on a multi-heater HEAT list. */
    public static function paperHeatLabelIsGeneric(string $name): bool
    {
        $n = strtolower(trim($name));
        if ($n === '' || $n === 'heater' || $n === 'radiator' || $n === 'thermostat') {
            return true;
        }

        return (bool) preg_match('/\bmill\b.*\b(heater|panel|radiator|thermostat)\b/', $n);
    }

    /**
     * Matter (and other non-UniFi) open/close contacts for Vestaboard Night hours.
     * Same sensors as the Home DOORS / WINDOWS tile and PaperMono Access page.
     *
     * @return list<array<string, mixed>>
     */
    public function nightWatchMatterRows(): array
    {
        $store = $this->load();
        $hidden = array_fill_keys(
            $this->normalizeIdList(is_array($store['hidden'] ?? null) ? $store['hidden'] : []),
            true
        );
        $names = is_array($store['names'] ?? null) ? $store['names'] : [];
        try {
            $live = $this->devicesWithLiveState();
            $devices = is_array($live['devices'] ?? null) ? $live['devices'] : [];
        } catch (\Throwable) {
            $devices = is_array($store['last_devices'] ?? null) ? $store['last_devices'] : [];
        }
        $out = [];
        foreach ($devices as $device) {
            if (!is_array($device)) {
                continue;
            }
            $id = trim((string) ($device['id'] ?? ''));
            if ($id === '' || isset($hidden[$id]) || YarboUnifi::isHomeId($id)) {
                continue;
            }
            if (!self::isOpenCloseSensor($device) || self::isLockableDoor($device)) {
                continue;
            }
            $defaultName = (string) ($device['name'] ?? $id);
            $out[] = [
                'id' => $id,
                'name' => is_string($names[$id] ?? null) && $names[$id] !== '' ? $names[$id] : $defaultName,
                'kind' => 'sensor',
                'source' => (string) ($device['source'] ?? 'matter'),
                'has_open' => true,
                'open' => self::paperContactOpen($device),
                'product' => (string) ($device['product'] ?? ''),
                'contact_kind' => $this->contactRoleFor($device, $store),
                'status' => self::paperContactOpen($device) ? 'Open' : 'Closed',
            ];
        }

        return $out;
    }

    /**
     * Cheap count of Matter open/close contacts (no agent call) for Night hours availability.
     */
    public function nightWatchMatterInventoryCount(): int
    {
        $store = $this->load();
        $hidden = array_fill_keys(
            $this->normalizeIdList(is_array($store['hidden'] ?? null) ? $store['hidden'] : []),
            true
        );
        $devices = is_array($store['last_devices'] ?? null) ? $store['last_devices'] : [];
        if ($devices === []) {
            $cached = $this->readDeviceCache($this->projectRoot . '/data/home-nodes-cache.json');
            $devices = is_array($cached) ? $cached : [];
        }
        $count = 0;
        foreach ($devices as $device) {
            if (!is_array($device)) {
                continue;
            }
            $id = trim((string) ($device['id'] ?? ''));
            if ($id === '' || isset($hidden[$id]) || YarboUnifi::isHomeId($id)) {
                continue;
            }
            if (!self::isOpenCloseSensor($device) || self::isLockableDoor($device)) {
                continue;
            }
            $count++;
        }

        return $count;
    }

    /**
     * Lockable Access doors plus open/close sensors for the PaperMono ACCESS page.
     *
     * @return list<array{id: string, name: string, kind: string, role: string, on: bool, unlock: bool}>
     */
    public function paperAccessItems(): array
    {
        $store = $this->load();
        $hidden = array_fill_keys($store['hidden'], true);
        $live = $this->devicesWithLiveState();
        // Home rows only: UniFi Hide unticks Show on Home, which allRows() ignores.
        $live['devices'] = $this->mergeUnifiDevices($live['devices']);
        $live['devices'] = $this->mergeLanDevices($live['devices']);
        $visible = [];
        foreach ($live['devices'] as $device) {
            if (!is_array($device)) {
                continue;
            }
            $id = trim((string) ($device['id'] ?? ''));
            if ($id === '' || isset($hidden[$id])) {
                continue;
            }
            $visible[] = $device;
        }
        $lockable = [];
        $sensors = [];
        $covered = [];
        foreach ($visible as $device) {
            $kind = strtolower(trim((string) ($device['kind'] ?? '')));
            if ($kind !== 'door') {
                continue;
            }
            $lockable[] = $device;
            self::coverAccessDoor($device, $covered);
        }
        foreach ($visible as $device) {
            $kind = strtolower(trim((string) ($device['kind'] ?? '')));
            if ($kind !== 'hub') {
                continue;
            }
            $doorId = trim((string) ($device['door_id'] ?? ''));
            if ($doorId === '' || isset($covered[$doorId])) {
                continue;
            }
            $lockable[] = $device;
            self::coverAccessDoor($device, $covered);
        }
        foreach ($visible as $device) {
            if (!self::isOpenCloseSensor($device)) {
                continue;
            }
            $doorId = trim((string) ($device['door_id'] ?? ''));
            if ($doorId !== '' && isset($covered[$doorId])) {
                continue;
            }
            $sensors[] = $device;
        }
        $combined = array_merge($lockable, $sensors);
        foreach ($combined as &$device) {
            if (!is_array($device)) {
                continue;
            }
            // applyOpenChanged keys off bool open — fill from DPS / contact.
            $device['open'] = self::paperContactOpen($device);
        }
        unset($device);
        $merged = $this->applyOpenChanged($combined, $store);
        $tz = $this->triggerTimezone();
        $out = [];
        foreach ($merged as $device) {
            $id = trim((string) ($device['id'] ?? ''));
            $kind = strtolower(trim((string) ($device['kind'] ?? 'sensor')));
            if ($kind === '') {
                $kind = 'sensor';
            }
            $row = [
                'id' => $id,
                'name' => $this->paperAccessLabel($store, $device),
                'kind' => $kind,
                'role' => $this->contactRoleFor($device, $store),
                // Filled = physically open from DPS / contact — never unlock/on.
                'on' => self::paperContactOpen($device),
                'unlock' => self::isLockableDoor($device),
            ];
            $at = isset($device['open_changed_at']) && is_numeric($device['open_changed_at'])
                ? (int) $device['open_changed_at']
                : 0;
            if ($at > 0) {
                $short = self::openChangedShort($at, $tz);
                if ($short !== '') {
                    $row['changed_at'] = $at;
                    $row['changed'] = $short;
                }
            }
            $out[] = $row;
            if (count($out) >= self::PAPER_ACCESS_MAX) {
                break;
            }
        }

        return $out;
    }

    /**
     * ACCESS tile title. Lockable doors keep their name. Open/close sensors use the
     * Home room when assigned (glyph already says door vs window), same as the Home
     * Doors/Windows lists.
     *
     * @param array{names?: array<string, string>, rooms?: array<string, string>, room_defs?: list<array{id?: string, name?: string}>} $store
     * @param array<string, mixed> $device
     */
    private function paperAccessLabel(array $store, array $device): string
    {
        $id = trim((string) ($device['id'] ?? ''));
        $fallback = YarboHub::normalizeDisplayName(
            (string) ($store['names'][$id] ?? $device['name'] ?? $id),
            self::PAPER_NAME_MAX,
        );
        if (!self::isLockableDoor($device)) {
            $roomId = trim((string) ($store['rooms'][$id] ?? ''));
            if ($roomId !== '') {
                foreach ($store['room_defs'] ?? [] as $def) {
                    if (!is_array($def) || (string) ($def['id'] ?? '') !== $roomId) {
                        continue;
                    }
                    $roomName = YarboHub::normalizeDisplayName(
                        (string) ($def['name'] ?? ''),
                        self::PAPER_NAME_MAX,
                    );
                    if ($roomName !== '') {
                        return $roomName;
                    }
                    break;
                }
            }
        }
        if ($fallback !== '') {
            return $fallback;
        }

        return $id !== '' ? $id : 'Door';
    }

    /**
     * @param array<string, mixed> $device
     * @param array<string, true> $covered
     */
    private static function coverAccessDoor(array $device, array &$covered): void
    {
        $native = trim((string) ($device['native_id'] ?? ''));
        if ($native !== '') {
            $covered[$native] = true;
        }
        $doorId = trim((string) ($device['door_id'] ?? ''));
        if ($doorId !== '') {
            $covered[$doorId] = true;
        }
    }

    public static function isLockableDoor(array $row): bool
    {
        $kind = strtolower(trim((string) ($row['kind'] ?? '')));

        return $kind === 'door' || $kind === 'hub';
    }

    /**
     * Open/close contacts that are not lockable Access doors.
     *
     * @param array<string, mixed> $row
     */
    public static function isOpenCloseSensor(array $row): bool
    {
        if (self::isLockableDoor($row)) {
            return false;
        }
        $kind = strtolower(trim((string) ($row['kind'] ?? '')));
        $native = (string) ($row['native_id'] ?? $row['id'] ?? '');
        $product = (string) ($row['product'] ?? '');
        $name = (string) ($row['name'] ?? '');
        if (str_starts_with($native, 'pir-') || str_contains($native, ':pir-')) {
            return false;
        }
        if (str_starts_with($native, 'rin-') || str_contains($native, ':rin-')) {
            return false;
        }
        if ($product === 'Door position sensor' || str_starts_with($native, 'dps-') || str_contains($native, ':dps-')) {
            return true;
        }
        if (preg_match('/\b(myggbett|parasoll)\b/i', $name . ' ' . $product) === 1) {
            return true;
        }
        if (!empty($row['has_open']) || !empty($row['has_dps'])) {
            return true;
        }
        if ($kind !== 'sensor') {
            return false;
        }
        $blob = $name . ' ' . $product;
        if (preg_match('/motion|occupancy|presence|pir/i', $blob) === 1
            && preg_match('/contact|door|window|magnet/i', $blob) !== 1) {
            return false;
        }

        return preg_match('/contact|door|window|magnet/i', $blob) === 1;
    }

    public static function looksLikeWindowName(string $blob): bool
    {
        return preg_match('/window/i', $blob) === 1;
    }

    public static function normalizeContactRole(mixed $value): string
    {
        return strtolower(trim((string) $value)) === self::CONTACT_WINDOW
            ? self::CONTACT_WINDOW
            : self::CONTACT_DOOR;
    }

    /**
     * @param array<string, mixed> $device
     * @param array<string, mixed>|null $store
     */
    public function contactRoleFor(array $device, ?array $store = null): string
    {
        if (self::isLockableDoor($device)) {
            return self::CONTACT_DOOR;
        }
        $id = trim((string) ($device['id'] ?? ''));
        $store ??= $this->load();
        $map = is_array($store['contact_kind'] ?? null) ? $store['contact_kind'] : [];
        $assigned = strtolower(trim((string) ($map[$id] ?? '')));
        if ($assigned === self::CONTACT_WINDOW || $assigned === self::CONTACT_DOOR) {
            return $assigned;
        }
        $blob = (string) ($store['names'][$id] ?? $device['name'] ?? '') . ' ' . (string) ($device['product'] ?? '');
        if (self::looksLikeWindowName($blob)) {
            return self::CONTACT_WINDOW;
        }

        return self::CONTACT_DOOR;
    }

    /**
     * @param array<string, mixed> $device
     */
    public static function contactIsOpen(array $device): bool
    {
        return self::automationOpenState($device) === true;
    }

    /**
     * Live open/closed for Automations and Home contact chips.
     * Prefer the boolean, then Access door-position (dps / dps_label). Never uses
     * unlock last_activity or Last change stamps.
     *
     * @param array<string, mixed> $device
     */
    public static function automationOpenState(array $device): ?bool
    {
        if (($device['open'] ?? null) === true || ($device['open'] ?? null) === 1 || ($device['open'] ?? null) === '1') {
            return true;
        }
        if (($device['open'] ?? null) === false || ($device['open'] ?? null) === 0 || ($device['open'] ?? null) === '0') {
            return false;
        }
        $dps = strtolower(trim((string) ($device['dps'] ?? '')));
        if (in_array($dps, ['open', 'opened', 'opening'], true)) {
            return true;
        }
        if (in_array($dps, ['close', 'closed', 'closing'], true)) {
            return false;
        }
        $label = trim((string) ($device['dps_label'] ?? ''));
        if ($label === '' && is_string($device['status'] ?? null)) {
            $label = (string) $device['status'];
        }
        if (preg_match('/(^|[·\s])Open(\s|$|[·])/i', $label) === 1) {
            return true;
        }
        if (preg_match('/(^|[·\s])Closed(\s|$|[·])/i', $label) === 1) {
            return false;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function assignContactKind(string $deviceId, string $role): array
    {
        $deviceId = trim($deviceId);
        if ($deviceId === '') {
            return ['ok' => false, 'error' => 'Pick a device'];
        }
        $store = $this->load();
        if (!isset($store['contact_kind']) || !is_array($store['contact_kind'])) {
            $store['contact_kind'] = [];
        }
        $store['contact_kind'][$deviceId] = self::normalizeContactRole($role);
        $this->write($store);

        return ['ok' => true];
    }

    /**
     * @return array<string, mixed>
     */
    public function paperVacuumCommand(string $id, string $command, mixed $areas = null, ?string $mode = null): array
    {
        $input = [
            'id' => $id,
            'command' => $command,
            'kind' => self::KIND_VACUUM,
        ];
        if ($areas !== null) {
            $input['areas'] = $areas;
        }
        if ($mode !== null && $mode !== '') {
            $input['clean_mode'] = $mode;
        }

        return $this->command($input);
    }

    /**
     * @param array<string, mixed> $device
     * @param array<string, mixed> $store
     * @return array{id: string, name: string, kind: string, on: bool}
     */
    private function paperItemFromDevice(array $device, array $store): array
    {
        $id = (string) ($device['id'] ?? '');
        $kind = strtolower(trim((string) ($device['kind'] ?? self::KIND_LIGHT)));
        if ($kind === '') {
            $kind = self::KIND_LIGHT;
        }
        $on = YarboMatterFabric::attrBool($device['on'] ?? false);
        // Access doors/hubs and door-position / contact sensors invert from DPS open.
        if ($kind === 'door' || $kind === 'hub' || self::isOpenCloseSensor($device)) {
            $on = self::paperContactOpen($device);
        }

        $item = [
            'id' => $id,
            'name' => $store['names'][$id] ?? (string) ($device['name'] ?? $id),
            'kind' => $kind,
            'on' => $on,
        ];
        if ($kind === 'tv') {
            $item['volume'] = array_key_exists('volume', $device) && $device['volume'] !== null && is_numeric($device['volume'])
                ? max(0, min(100, (int) $device['volume']))
                : null;
            $item['muted'] = array_key_exists('muted', $device) && $device['muted'] !== null ? (bool) $device['muted'] : null;
            $inputs = [];
            foreach (is_array($device['inputs'] ?? null) ? $device['inputs'] : [] as $input) {
                if (!is_array($input)) {
                    continue;
                }
                $sid = trim((string) ($input['id'] ?? ''));
                $sname = trim((string) ($input['name'] ?? ''));
                if ($sid === '' || $sname === '') {
                    continue;
                }
                $inputs[] = ['id' => $sid, 'name' => $sname];
                if (count($inputs) >= 8) {
                    break;
                }
            }
            $item['inputs'] = $inputs;
            $item['input'] = trim((string) ($device['input'] ?? ''));
            $item['input_name'] = trim((string) ($device['input_name'] ?? ''));
        }
        if (isset($device['brightness']) && is_numeric($device['brightness'])) {
            $item['brightness'] = max(0, min(100, (int) $device['brightness']));
        }
        if (array_key_exists('dimmable', $device)) {
            $item['dimmable'] = (bool) $device['dimmable'];
        }
        if (isset($device['power_w']) && is_numeric($device['power_w'])) {
            $item['power_w'] = round((float) $device['power_w'], 1);
        }
        if (isset($device['open_pct']) && is_numeric($device['open_pct'])) {
            $item['open_pct'] = max(0, min(100, (int) $device['open_pct']));
        }
        $isUnifi = YarboUnifi::isHomeId($id) || strtolower((string) ($device['source'] ?? '')) === YarboUnifi::SOURCE;
        $isLight = self::isRoomLight($device) && !$isUnifi;
        $colorable = $isLight && (
            !empty($device['colorable'])
            || !empty($device['color_hs'])
            || !empty($device['color_xy'])
        );
        if ($colorable) {
            $item['colorable'] = true;
            $hex = $this->normalizeHex((string) ($device['color_hex'] ?? ''));
            if ($hex !== null) {
                $item['color_hex'] = $hex;
            }
        }
        if ($isLight && !empty($device['color_ct'])) {
            $item['color_ct'] = true;
            if (isset($device['color_temp']) && is_numeric($device['color_temp'])) {
                $item['color_temp'] = (int) $device['color_temp'];
            }
            $item['color_temp_min'] = isset($device['color_temp_min']) && is_numeric($device['color_temp_min'])
                ? (int) $device['color_temp_min']
                : 2000;
            $item['color_temp_max'] = isset($device['color_temp_max']) && is_numeric($device['color_temp_max'])
                ? (int) $device['color_temp_max']
                : 6500;
        }

        return $item;
    }

    /**
     * PaperMono ACCESS / HOUSE fill for doors and position sensors.
     * True when the door-position / contact sensor says open — not when unlocked.
     *
     * @param array<string, mixed> $device
     */
    public static function paperContactOpen(array $device): bool
    {
        return self::contactIsOpen($device);
    }

    /**
     * @return array<string, mixed>
     */
    public function paperCommand(string $id): array
    {
        $id = trim($id);
        if (str_starts_with($id, 'scene:')) {
            return $this->toggleScene(substr($id, 6));
        }
        $parsed = YarboUnifi::parseHomeId($id);
        if ($parsed !== null
            && ($parsed['kind'] === YarboUnifi::KIND_DOOR || $parsed['kind'] === YarboUnifi::KIND_HUB)) {
            return $this->command(['id' => $id, 'command' => 'unlock']);
        }

        return $this->command(['id' => $id, 'command' => 'toggle']);
    }

    /**
     * @param array<string, mixed> $scene
     * @return array{id: string, name: string, actions: list<array{id: string, on: bool, brightness: ?int, color_hex: ?string, color_temp: ?int, heating_setpoint: ?float, adaptive: bool}>}|null
     */
    private function normalizeScene(array $scene): ?array
    {
        $id = trim((string) ($scene['id'] ?? ''));
        $name = YarboHub::normalizeDisplayName((string) ($scene['name'] ?? ''), 32);
        $actions = [];
        foreach (is_array($scene['actions'] ?? null) ? $scene['actions'] : [] as $action) {
            if (!is_array($action)) {
                continue;
            }
            $deviceId = trim((string) ($action['id'] ?? ''));
            if ($deviceId === '') {
                continue;
            }
            $brightness = array_key_exists('brightness', $action) && $action['brightness'] !== null && $action['brightness'] !== ''
                ? max(0, min(100, (int) $action['brightness']))
                : null;
            $on = array_key_exists('on', $action)
                ? !empty($action['on'])
                : ($brightness !== null && $brightness > 0);
            $hex = $this->normalizeHex((string) ($action['color_hex'] ?? $action['hex'] ?? ''));
            $kelvin = array_key_exists('color_temp', $action) && $action['color_temp'] !== null && $action['color_temp'] !== ''
                ? max(1500, min(8000, (int) $action['color_temp']))
                : null;
            $setpoint = self::optionalCelsius($action['heating_setpoint'] ?? $action['celsius'] ?? null);
            if ($setpoint !== null) {
                $setpoint = max(5.0, min(35.0, $setpoint));
            }
            $adaptive = !empty($action['adaptive']) && $on && !YarboUnifi::isHomeId($deviceId);
            if (YarboUnifi::isHomeId($deviceId) || self::isLanHomeId($deviceId)) {
                $brightness = null;
                $hex = null;
                $kelvin = null;
                $setpoint = null;
                $adaptive = false;
            }
            if ($adaptive) {
                $hex = null;
                $kelvin = null;
            }
            if (!$on) {
                $brightness = null;
                $hex = null;
                $kelvin = null;
                $setpoint = null;
                $adaptive = false;
            }
            $actions[] = [
                'id' => $deviceId,
                'on' => $on,
                'brightness' => $brightness,
                'color_hex' => $hex,
                'color_temp' => $kelvin,
                'heating_setpoint' => $setpoint,
                'adaptive' => $adaptive,
            ];
        }
        if ($id === '' || $name === '' || $actions === []) {
            return null;
        }

        return ['id' => $id, 'name' => $name, 'actions' => $actions];
    }

    /**
     * @param list<mixed> $scenes
     * @param list<array<string, mixed>> $devices
     * @return list<array<string, mixed>>
     */
    private function scenesPayload(array $scenes, array $devices): array
    {
        $byId = [];
        foreach ($devices as $device) {
            $id = (string) ($device['id'] ?? '');
            if ($id !== '') {
                $byId[$id] = $device;
            }
        }
        $out = [];
        foreach ($scenes as $scene) {
            if (!is_array($scene)) {
                continue;
            }
            $normalized = $this->normalizeScene($scene);
            if ($normalized === null) {
                continue;
            }
            $out[] = [
                'id' => $normalized['id'],
                'name' => $normalized['name'],
                'actions' => $normalized['actions'],
                'count' => count($normalized['actions']),
                'on' => $this->sceneIsActive($normalized, $byId),
            ];
        }

        return $out;
    }

    /**
     * @return array{id: string, name: string, actions: list<array<string, mixed>>}|null
     */
    private function findScene(string $id): ?array
    {
        $id = trim($id);
        if ($id === '') {
            return null;
        }
        foreach ($this->load()['scenes'] as $candidate) {
            if (is_array($candidate) && ($candidate['id'] ?? '') === $id) {
                return $this->normalizeScene($candidate) ?? $candidate;
            }
        }

        return null;
    }

    /**
     * @param array{actions?: list<array<string, mixed>>} $scene
     * @param array<string, array<string, mixed>> $liveById
     */
    private function sceneIsActive(array $scene, array $liveById): bool
    {
        $actions = is_array($scene['actions'] ?? null) ? $scene['actions'] : [];
        if ($actions === []) {
            return false;
        }
        $anyOn = false;
        foreach ($actions as $action) {
            if (!is_array($action)) {
                continue;
            }
            $id = (string) ($action['id'] ?? '');
            if ($id === '' || !isset($liveById[$id])) {
                continue;
            }
            $live = $liveById[$id];
            $wantOn = !empty($action['on']);
            $isOn = !empty($live['on']);
            if ($wantOn) {
                $anyOn = true;
                if (!$isOn) {
                    return false;
                }
                if (isset($action['brightness'], $live['brightness'])
                    && $action['brightness'] !== null
                    && $live['brightness'] !== null
                    && abs((int) $live['brightness'] - (int) $action['brightness']) > 15) {
                    return false;
                }
            } elseif ($isOn) {
                return false;
            }
        }

        return $anyOn;
    }

    /**
     * @param mixed $raw
     * @return list<array{id: int, name: string}>
     */
    public static function normalizeVacuumAreas(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $id = $item['id'] ?? $item['areaID'] ?? $item['area_id'] ?? null;
            if (!is_numeric($id)) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? ''));
            if ($name === '') {
                $name = 'Room ' . (int) $id;
            }
            $out[] = ['id' => (int) $id, 'name' => substr($name, 0, 40)];
        }

        return $out;
    }

    /**
     * @param mixed $raw
     * @return list<int>
     */
    public static function normalizeVacuumAreaIds(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $item) {
            if (is_array($item)) {
                $item = $item['id'] ?? $item['areaID'] ?? null;
            }
            if (is_numeric($item)) {
                $out[] = (int) $item;
            }
        }

        return $out;
    }

    private static function optionalCelsius(mixed $value): ?float
    {
        if ($value === null || $value === '' || is_bool($value)) {
            return null;
        }
        if (!is_numeric($value)) {
            return null;
        }

        return round((float) $value, 1);
    }

    private static function optionalPercent(mixed $value): ?int
    {
        if ($value === null || $value === '' || is_bool($value)) {
            return null;
        }
        if (!is_numeric($value)) {
            return null;
        }

        return max(0, min(100, (int) round((float) $value)));
    }

    /**
     * Snapshot on/brightness/colour so a pulse can restore a scene look.
     *
     * @param array<string, mixed> $row
     * @return array{on: bool, brightness?: int, hex?: string, kelvin?: int, adaptive?: bool}
     */
    public static function pulseLookFromDevice(array $row): array
    {
        $on = !empty($row['on']);
        $look = ['on' => $on];
        if (!empty($row['adaptive'])) {
            $look['adaptive'] = true;
        }
        if (!$on) {
            return $look;
        }
        if (isset($row['brightness']) && is_numeric($row['brightness'])) {
            $bright = max(0, min(100, (int) $row['brightness']));
            if ($bright > 0) {
                $look['brightness'] = $bright;
            }
        }
        $hex = self::normalizeHexValue((string) ($row['color_hex'] ?? $row['hex'] ?? ''));
        if ($hex !== null) {
            $look['hex'] = $hex;
        }
        $kelvin = $row['kelvin'] ?? $row['color_temp'] ?? null;
        if ($kelvin !== null && $kelvin !== '' && is_numeric($kelvin)) {
            $look['kelvin'] = max(1500, min(8000, (int) $kelvin));
        }

        return $look;
    }

    public static function normalizePulseCount(mixed $raw): int
    {
        $n = (int) $raw;
        if ($n < self::PULSE_COUNT_MIN) {
            $n = self::PULSE_COUNT_DEFAULT;
        }
        if ($n > self::PULSE_COUNT_MAX) {
            $n = self::PULSE_COUNT_MAX;
        }

        return $n;
    }

    /**
     * Flash steps only (colour/on → off). Restore is always done in finalizePulseRestore
     * so a mid-plan brightness restore cannot leave Hue stuck on.
     *
     * @param array{on: bool, brightness?: int, hex?: string, kelvin?: int, adaptive?: bool} $restore
     * @return list<array<string, mixed>>
     */
    public static function pulsePlan(
        string $id,
        ?string $hex,
        int $count,
        array $restore,
        bool $dimmable = false
    ): array {
        $id = trim($id);
        $count = self::normalizePulseCount($count);
        $hex = $hex !== null ? self::normalizeHexValue($hex) : null;
        $steps = [];
        for ($i = 0; $i < $count; $i++) {
            // Full brightness so the flash is not stuck at a prior dim level.
            $steps[] = ['id' => $id, 'command' => 'brightness', 'brightness' => 100];
            if ($hex !== null) {
                $steps[] = ['id' => $id, 'command' => 'color', 'hex' => $hex];
            }
            $steps[] = ['id' => $id, 'command' => 'off'];
        }
        // $restore / $dimmable kept for callers; restore runs after the flash.
        unset($restore, $dimmable);

        return $steps;
    }

    /**
     * Drop a restore colour that is only the pulse flash (sticky cache contamination).
     *
     * @param array{on?: bool, brightness?: int, hex?: string, kelvin?: int, adaptive?: bool} $restore
     * @return array{on?: bool, brightness?: int, hex?: string, kelvin?: int, adaptive?: bool}
     */
    public static function scrubPulseRestoreLook(array $restore, ?string $pulseHex): array
    {
        $pulseHex = $pulseHex !== null ? self::normalizeHexValue($pulseHex) : null;
        $restoreHex = isset($restore['hex']) ? self::normalizeHexValue((string) $restore['hex']) : null;
        if ($pulseHex !== null && $restoreHex !== null && strcasecmp($pulseHex, $restoreHex) === 0) {
            unset($restore['hex']);
        }

        return $restore;
    }

    /**
     * @param array<string, mixed> $job Single light ({id,...}) or batch ({lights:[...]}).
     * @return array<string, mixed>
     */
    public function executePulse(array $job, int $dwellUs = self::PULSE_DWELL_US): array
    {
        if (isset($job['lights']) && is_array($job['lights'])) {
            return $this->executePulseBatch($job['lights'], $dwellUs);
        }
        $id = trim((string) ($job['id'] ?? ''));
        if ($id === '') {
            return ['ok' => false, 'error' => 'Pick a light'];
        }

        return $this->executePulseBatch([[
            'id' => $id,
            'hex' => $job['hex'] ?? $job['color_hex'] ?? self::PULSE_HEX_DEFAULT,
            'pulse_count' => $job['pulse_count'] ?? $job['count'] ?? self::PULSE_COUNT_DEFAULT,
            'restore' => is_array($job['restore'] ?? null) ? $job['restore'] : null,
            'kind' => (string) ($job['kind'] ?? $job['device_kind'] ?? 'light'),
        ]], $dwellUs);
    }

    /**
     * Synchronized colour→off waves for many lights without spawning one process each.
     *
     * @param list<array<string, mixed>> $rawLights
     * @return array<string, mixed>
     */
    public function executePulseBatch(array $rawLights, int $dwellUs = self::PULSE_DWELL_US): array
    {
        $lights = [];
        foreach ($rawLights as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $hex = self::normalizeHexValue((string) ($row['hex'] ?? $row['color_hex'] ?? self::PULSE_HEX_DEFAULT))
                ?? self::PULSE_HEX_DEFAULT;
            $count = self::normalizePulseCount($row['pulse_count'] ?? $row['count'] ?? self::PULSE_COUNT_DEFAULT);
            $restore = is_array($row['restore'] ?? null) ? $row['restore'] : ['on' => false];
            $restore = self::scrubPulseRestoreLook($restore, $hex);
            if (empty($restore['on'])) {
                $keepAdaptive = !empty($restore['adaptive']);
                $restore = ['on' => false];
                if ($keepAdaptive) {
                    $restore['adaptive'] = true;
                }
            } elseif (empty($restore['hex']) && empty($restore['kelvin'])) {
                $restore['kelvin'] = $this->adaptiveKelvinForDevice($id);
            }
            $lights[] = [
                'id' => $id,
                'hex' => $hex,
                'pulse_count' => $count,
                'restore' => $restore,
                'kind' => (string) ($row['kind'] ?? $row['device_kind'] ?? 'light'),
            ];
        }
        if ($lights === []) {
            return ['ok' => false, 'error' => 'Pick a light'];
        }

        $maxCount = 1;
        foreach ($lights as $one) {
            $maxCount = max($maxCount, (int) $one['pulse_count']);
        }
        $errors = [];
        for ($beat = 0; $beat < $maxCount; $beat++) {
            $flash = [];
            foreach ($lights as $one) {
                if ($beat < (int) $one['pulse_count']) {
                    $flash[] = $one;
                }
            }
            $onErrors = $this->pulseWaveFlashOn($flash);
            if ($onErrors !== []) {
                $errors[] = $onErrors[0];
            }
            if ($dwellUs > 0) {
                usleep($dwellUs);
            }
            $offErrors = $this->pulseWaveOff($flash);
            if ($offErrors !== []) {
                $errors[] = $offErrors[0];
            }
            if ($dwellUs > 0) {
                usleep($dwellUs);
            }
        }

        // Settle every light off before restore so Hue is not mid-colour.
        $this->pulseWaveOff($lights);
        if ($dwellUs > 0) {
            usleep((int) max(100000, $dwellUs / 2));
        }

        foreach (array_chunk($lights, self::PULSE_CONCURRENCY) as $chunk) {
            foreach ($chunk as $one) {
                $final = $this->finalizePulseRestore($one['id'], $one['restore'], $dwellUs);
                if (!($final['ok'] ?? false)) {
                    $errors[] = (string) ($final['error'] ?? 'restore failed');
                }
            }
            if (count($lights) > self::PULSE_CONCURRENCY) {
                usleep(self::PULSE_CHUNK_GAP_US);
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'error' => $errors[0], 'pulsed' => count($lights)];
        }

        return ['ok' => true, 'pulsed' => count($lights)];
    }

    /**
     * @param list<array{id: string, hex: string, kind?: string}> $lights
     * @return list<string>
     */
    private function pulseWaveFlashOn(array $lights): array
    {
        // Brightness 100 first — colour alone often leaves Hue at the prior dim level.
        $errors = $this->pulseWaveCommands($lights, static function (array $one): array {
            return [
                'id' => $one['id'],
                'command' => 'brightness',
                'brightness' => 100,
                'kind' => (string) ($one['kind'] ?? 'light'),
            ];
        });
        $withColor = [];
        foreach ($lights as $one) {
            $hex = self::normalizeHexValue((string) ($one['hex'] ?? ''));
            if ($hex === null) {
                continue;
            }
            $withColor[] = $one + ['hex' => $hex];
        }
        if ($withColor === []) {
            return $errors;
        }
        $colorErrors = $this->pulseWaveCommands($withColor, static function (array $one): array {
            return [
                'id' => $one['id'],
                'command' => 'color',
                'hex' => $one['hex'],
                'kind' => (string) ($one['kind'] ?? 'light'),
            ];
        });

        return array_merge($errors, $colorErrors);
    }

    /**
     * @param list<array<string, mixed>> $lights
     * @param callable(array<string, mixed>): array<string, mixed> $payloadFor
     * @return list<string>
     */
    private function pulseWaveCommands(array $lights, callable $payloadFor): array
    {
        $errors = [];
        foreach (array_chunk($lights, self::PULSE_CONCURRENCY) as $i => $chunk) {
            if ($i > 0) {
                usleep(self::PULSE_CHUNK_GAP_US);
            }
            foreach ($chunk as $one) {
                $result = $this->command($payloadFor($one));
                if (!($result['ok'] ?? false)) {
                    $errors[] = (string) ($result['error'] ?? 'failed');
                }
            }
        }

        return $errors;
    }

    /**
     * @param list<array{id: string, kind?: string}> $lights
     * @return list<string>
     */
    private function pulseWaveOff(array $lights): array
    {
        return $this->pulseWaveCommands($lights, static function (array $one): array {
            return [
                'id' => $one['id'],
                'command' => 'off',
                'kind' => (string) ($one['kind'] ?? 'light'),
            ];
        });
    }

    /**
     * One live/cache snapshot for many lights (do not call capturePulseLook×N).
     *
     * @param list<string> $ids
     * @return array<string, array{on: bool, brightness?: int, hex?: string, kelvin?: int, adaptive?: bool}>
     */
    public function capturePulseLooks(array $ids): array
    {
        $want = [];
        foreach ($ids as $id) {
            $id = trim((string) $id);
            if ($id !== '') {
                $want[$id] = true;
            }
        }
        if ($want === []) {
            return [];
        }
        $byId = [];
        foreach ($this->agentDeviceStates() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id !== '' && isset($want[$id])) {
                $byId[$id] = $row;
            }
        }
        foreach ($this->automationDevices() as $row) {
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '' || !isset($want[$id]) || isset($byId[$id])) {
                continue;
            }
            $byId[$id] = $row;
        }
        $adaptive = array_fill_keys($this->adaptiveDeviceIds(), true);
        $out = [];
        foreach (array_keys($want) as $id) {
            $row = $byId[$id] ?? null;
            if (!is_array($row)) {
                $out[$id] = ['on' => false];
                continue;
            }
            $look = self::pulseLookFromDevice($row);
            if (!empty($look['on']) && isset($look['brightness']) && (int) $look['brightness'] <= 0) {
                $look = ['on' => false];
            }
            if (isset($adaptive[$id])) {
                $look['adaptive'] = true;
                if (!empty($look['on']) && empty($look['hex']) && empty($look['kelvin'])) {
                    $look['kelvin'] = $this->adaptiveKelvinForDevice($id);
                }
            }
            if (empty($look['on'])) {
                $keepAdaptive = !empty($look['adaptive']);
                $look = ['on' => false];
                if ($keepAdaptive) {
                    $look['adaptive'] = true;
                }
            }
            $out[$id] = $look;
        }

        return $out;
    }

    /**
     * After the flash: leave off if it was off; otherwise resume prior look / Time of day.
     * Pulse colour pauses adaptive — always unpause when the light was following TOD.
     *
     * @param array{on?: bool, brightness?: int, hex?: string, kelvin?: int, adaptive?: bool} $restore
     * @return array<string, mixed>
     */
    public function finalizePulseRestore(string $id, array $restore, int $dwellUs = self::PULSE_DWELL_US): array
    {
        $id = trim($id);
        if ($id === '') {
            return ['ok' => false, 'error' => 'Pick a light'];
        }
        $resumeAdaptive = !empty($restore['adaptive']);
        if ($resumeAdaptive) {
            $this->unpauseAdaptiveDevice($id);
        }

        if (empty($restore['on'])) {
            return $this->ensurePulseEndedOff($id, $dwellUs);
        }

        $last = ['ok' => true, 'on' => true];
        if (isset($restore['brightness']) && is_numeric($restore['brightness'])) {
            $bright = max(1, min(100, (int) $restore['brightness']));
            $last = $this->command([
                'id' => $id,
                'command' => 'brightness',
                'brightness' => $bright,
            ]);
            if (!($last['ok'] ?? false)) {
                return $last;
            }
        }

        if ($resumeAdaptive) {
            $follow = $this->followAdaptiveAfterOn($id);
            if ($follow !== []) {
                $kelvin = isset($follow['color_temp']) && is_numeric($follow['color_temp'])
                    ? (int) $follow['color_temp']
                    : $this->adaptiveKelvinForDevice($id);
                $this->patchCachedDeviceState($id, [
                    'on' => true,
                    'color_temp' => $kelvin,
                    'color_hex' => self::kelvinToHex($kelvin),
                ]);

                return ['ok' => true, 'on' => true, 'adaptive' => true] + $follow;
            }
        }

        $restoreHex = isset($restore['hex']) ? self::normalizeHexValue((string) $restore['hex']) : null;
        if ($restoreHex !== null) {
            $last = $this->command(['id' => $id, 'command' => 'color', 'hex' => $restoreHex]);
            if (!($last['ok'] ?? false)) {
                return $last;
            }
            $this->patchCachedDeviceState($id, [
                'on' => true,
                'color_hex' => $restoreHex,
            ]);

            return ['ok' => true, 'on' => true, 'color_hex' => $restoreHex] + $last;
        }

        $kelvin = isset($restore['kelvin']) && is_numeric($restore['kelvin'])
            ? max(1500, min(8000, (int) $restore['kelvin']))
            : $this->adaptiveKelvinForDevice($id);
        $caps = $this->deviceControlCaps($id);
        if (!empty($caps['color_ct']) || !empty($caps['colorable'])) {
            // Always clear pulse RGB — brightness alone leaves the flash colour on Hue/Matter.
            $payload = [
                'id' => $id,
                'command' => !empty($caps['color_ct']) ? 'color_temp' : 'color',
                'kelvin' => $kelvin,
                'hex' => self::kelvinToHex($kelvin),
            ];
            if ($resumeAdaptive) {
                $payload['adaptive'] = true;
            }
            $last = $this->command($payload);
            if (!($last['ok'] ?? false)) {
                return $last;
            }
            $warmHex = self::kelvinToHex($kelvin);
            $this->patchCachedDeviceState($id, [
                'on' => true,
                'color_temp' => $kelvin,
                'color_hex' => $warmHex,
            ]);

            return ['ok' => true, 'on' => true, 'color_temp' => $kelvin, 'color_hex' => $warmHex] + $last;
        }

        if (!isset($restore['brightness'])) {
            $last = $this->command(['id' => $id, 'command' => 'on']);
            if (!($last['ok'] ?? false)) {
                return $last;
            }
        }
        $this->patchCachedDeviceState($id, ['on' => true]);

        return ['ok' => true, 'on' => true] + $last;
    }

    /**
     * Hue often ignores a single Off right after colour — retry Off and Level 0.
     *
     * @return array<string, mixed>
     */
    private function ensurePulseEndedOff(string $id, int $dwellUs = self::PULSE_DWELL_US): array
    {
        $wait = $dwellUs > 0 ? $dwellUs : self::PULSE_DWELL_US;
        $last = ['ok' => false, 'error' => 'Off failed'];
        foreach ([['command' => 'off'], ['command' => 'brightness', 'brightness' => 0], ['command' => 'off']] as $i => $step) {
            if ($i > 0) {
                usleep($wait);
            }
            $last = $this->command(['id' => $id] + $step);
        }
        $this->patchCachedDeviceState($id, [
            'on' => false,
            'brightness' => 0,
            'color_hex' => '',
        ]);
        if (!($last['ok'] ?? false)) {
            return $last;
        }

        return ['ok' => true, 'on' => false];
    }

    /**
     * @return array{on: bool, brightness?: int, hex?: string, kelvin?: int, adaptive?: bool}
     */
    public function capturePulseLook(string $id, bool $preferLive = false): array
    {
        $id = trim($id);
        $row = null;
        if ($preferLive) {
            foreach ($this->agentDeviceStates() as $one) {
                if (is_array($one) && trim((string) ($one['id'] ?? '')) === $id) {
                    $row = $one;
                    break;
                }
            }
        }
        if ($row === null) {
            foreach ($this->automationDevices() as $one) {
                if (trim((string) ($one['id'] ?? '')) === $id) {
                    $row = $one;
                    break;
                }
            }
        }
        if ($row === null) {
            $cached = $this->cachedDeviceRow($id);
            if (!is_array($cached)) {
                return ['on' => false];
            }
            $row = $cached;
        }

        $look = self::pulseLookFromDevice($row);
        // Inconsistent sticky: on + brightness 0 means off.
        if (!empty($look['on']) && isset($look['brightness']) && (int) $look['brightness'] <= 0) {
            $look = ['on' => false];
        }
        if (!empty($look['on']) && empty($look['hex']) && empty($look['kelvin'])) {
            $cached = $this->cachedDeviceRow($id);
            if (is_array($cached)) {
                $extra = self::pulseLookFromDevice($cached);
                if (!empty($extra['hex'])) {
                    $look['hex'] = $extra['hex'];
                }
                if (!empty($extra['kelvin'])) {
                    $look['kelvin'] = $extra['kelvin'];
                }
            }
        }

        // Pulse colour pauses Time of day — remember so we can resume after the flash.
        if (in_array($id, $this->adaptiveDeviceIds(), true)) {
            $look['adaptive'] = true;
            if (!empty($look['on']) && empty($look['hex']) && empty($look['kelvin'])) {
                $look['kelvin'] = $this->adaptiveKelvinForDevice($id);
            }
        }

        return $look;
    }

    private function normalizeHex(string $value): ?string
    {
        return self::normalizeHexValue($value);
    }

    public static function normalizeHexValue(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if ($value[0] !== '#') {
            $value = '#' . $value;
        }
        if (preg_match('/^#([0-9a-fA-F]{3})$/', $value, $short)) {
            $hex = $short[1];

            return '#' . strtolower($hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2]);
        }
        if (!preg_match('/^#([0-9a-fA-F]{6})$/', $value, $full)) {
            return null;
        }

        return '#' . strtolower($full[1]);
    }

    /**
     * @param list<mixed> $ids
     * @return list<string>
     */
    private function normalizeIdList(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $id = trim((string) $id);
            if ($id !== '' && !in_array($id, $out, true)) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param list<string> $ids
     * @return list<array<string, mixed>>
     */
    private function applyIdOrder(array $items, array $ids): array
    {
        $byId = [];
        foreach ($items as $item) {
            $id = (string) ($item['id'] ?? '');
            if ($id !== '') {
                $byId[$id] = $item;
            }
        }
        $out = [];
        $seen = [];
        foreach ($ids as $id) {
            if (isset($byId[$id]) && !isset($seen[$id])) {
                $out[] = $byId[$id];
                $seen[$id] = true;
            }
        }
        foreach ($items as $item) {
            $id = (string) ($item['id'] ?? '');
            if ($id !== '' && !isset($seen[$id])) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param list<string> $ids
     * @return list<array<string, mixed>>
     */
    private function reorderById(array $items, array $ids): array
    {
        return $this->applyIdOrder($items, $ids);
    }

    /**
     * @param list<array{id?: string, name?: string, room_id?: string}> $groupDefs
     * @param list<string> $ids
     * @return list<array{id?: string, name?: string, room_id?: string}>
     */
    private function reorderGroupsInRoom(array $groupDefs, array $ids, string $roomId): array
    {
        if ($roomId === '') {
            return $this->reorderById($groupDefs, $ids);
        }
        $byId = [];
        foreach ($groupDefs as $def) {
            $id = (string) ($def['id'] ?? '');
            if ($id !== '') {
                $byId[$id] = $def;
            }
        }
        $wanted = [];
        foreach ($ids as $id) {
            if (isset($byId[$id]) && (string) ($byId[$id]['room_id'] ?? '') === $roomId && !in_array($id, $wanted, true)) {
                $wanted[] = $id;
            }
        }
        $out = [];
        $queue = $wanted;
        $placed = [];
        foreach ($groupDefs as $def) {
            if ((string) ($def['room_id'] ?? '') !== $roomId) {
                $out[] = $def;
                continue;
            }
            while ($queue !== [] && isset($placed[$queue[0]])) {
                array_shift($queue);
            }
            if ($queue === []) {
                continue;
            }
            $next = array_shift($queue);
            $out[] = $byId[$next];
            $placed[$next] = true;
        }
        foreach ($queue as $id) {
            if (!isset($placed[$id]) && isset($byId[$id])) {
                $out[] = $byId[$id];
            }
        }

        return $out;
    }

    /**
     * @param array{room_defs?: list<array{id: string, name: string}>, group_defs?: list<array{id: string, name: string, room_id: string}>} $store
     * @param list<array<string, mixed>> $visibleDevices
     * @return list<array{id: string, name: string, on: bool, has_active: bool, brightness: ?int, dimmable: bool, switchable: bool, count: int, groups: list<array<string, mixed>>}>
     */
    private function roomsPayload(array $store, array $visibleDevices): array
    {
        $rooms = [];
        foreach ($store['room_defs'] ?? [] as $def) {
            $id = (string) ($def['id'] ?? '');
            $name = (string) ($def['name'] ?? '');
            if ($id === '' || $name === '') {
                continue;
            }
            $inRoom = array_values(array_filter(
                $visibleDevices,
                static fn (array $device): bool => (string) ($device['room_id'] ?? '') === $id
            ));
            $stats = $this->aggregateDeviceStats($inRoom);
            $rooms[] = [
                'id' => $id,
                'name' => $name,
                'on' => $stats['on'],
                'has_active' => $stats['has_active'],
                'brightness' => $stats['brightness'],
                'dimmable' => $stats['dimmable'],
                'switchable' => $stats['switchable'],
                'count' => $stats['count'],
                'groups' => $this->groupsPayload($store, $id, $inRoom),
            ];
        }

        return $rooms;
    }

    /**
     * @param array{group_defs?: list<array{id: string, name: string, room_id: string}>} $store
     * @param list<array<string, mixed>> $inRoom
     * @return list<array{id: string, name: string, room_id: string, on: bool, has_active: bool, brightness: ?int, dimmable: bool, switchable: bool, count: int}>
     */
    private function groupsPayload(array $store, string $roomId, array $inRoom): array
    {
        $out = [];
        foreach ($store['group_defs'] ?? [] as $def) {
            $id = (string) ($def['id'] ?? '');
            $name = (string) ($def['name'] ?? '');
            if ($id === '' || $name === '' || (string) ($def['room_id'] ?? '') !== $roomId) {
                continue;
            }
            $members = array_values(array_filter(
                $inRoom,
                static fn (array $device): bool => (string) ($device['group_id'] ?? '') === $id
            ));
            $stats = $this->aggregateDeviceStats($members);
            $out[] = [
                'id' => $id,
                'name' => $name,
                'room_id' => $roomId,
                'on' => $stats['on'],
                'has_active' => $stats['has_active'],
                'brightness' => $stats['brightness'],
                'dimmable' => $stats['dimmable'],
                'switchable' => $stats['switchable'],
                'count' => $stats['count'],
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $devices
     * @return array{on: bool, has_active: bool, dimmable: bool, switchable: bool, brightness: ?int, count: int}
     */
    private function aggregateDeviceStats(array $devices): array
    {
        $on = false;
        $hasActive = false;
        $dimmable = false;
        $switchable = false;
        $brightSum = 0;
        $brightN = 0;
        foreach ($devices as $device) {
            if (self::countsTowardRoomActiveDot($device)) {
                $hasActive = true;
            }
            if (!self::isRoomLight($device)) {
                continue;
            }
            $switchable = true;
            if (!empty($device['on'])) {
                $on = true;
            }
            if (!empty($device['dimmable']) || (isset($device['brightness']) && is_numeric($device['brightness']))) {
                $dimmable = true;
                $value = isset($device['brightness']) ? (int) $device['brightness'] : (!empty($device['on']) ? 100 : 0);
                $brightSum += $value;
                $brightN++;
            }
        }

        return [
            'on' => $on,
            'has_active' => $hasActive || $on,
            'dimmable' => $dimmable,
            'switchable' => $switchable,
            'brightness' => $brightN > 0 ? (int) round($brightSum / $brightN) : null,
            'count' => count($devices),
        ];
    }

    /**
     * @param array{groups?: array<string, string>, group_defs?: list<array{id: string, room_id: string}>} $store
     */
    private function deviceGroupId(array $store, string $deviceId, string $roomId): string
    {
        $groupId = (string) ($store['groups'][$deviceId] ?? '');
        if ($groupId === '' || $roomId === '') {
            return '';
        }

        return $this->groupRoomId($store, $groupId) === $roomId ? $groupId : '';
    }

    /**
     * @param array{group_defs?: list<array{id: string, room_id: string}>} $store
     */
    private function groupRoomId(array $store, string $groupId): string
    {
        foreach ($store['group_defs'] ?? [] as $def) {
            if ((string) ($def['id'] ?? '') === $groupId) {
                return (string) ($def['room_id'] ?? '');
            }
        }

        return '';
    }

    /**
     * @param list<string> $ids
     * @return list<string>
     */
    private function lightIdsAmong(array $ids): array
    {
        $kinds = $this->deviceKindMap();
        $rows = [];
        foreach ($this->localHomeDevices()['devices'] as $device) {
            if (!is_array($device)) {
                continue;
            }
            $did = trim((string) ($device['id'] ?? ''));
            if ($did !== '') {
                $rows[$did] = $device;
            }
        }
        $out = [];
        foreach ($ids as $id) {
            $id = trim((string) $id);
            if ($id === '') {
                continue;
            }
            $row = $rows[$id] ?? ['id' => $id, 'kind' => $kinds[$id] ?? ''];
            if (!isset($row['kind']) || $row['kind'] === '') {
                $row['kind'] = $kinds[$id] ?? ($row['kind'] ?? '');
            }
            // Leftover Hue Bridge endpoints and sensors must not join room On/Off.
            if (self::looksLikeLeftoverHueEndpoint($row)) {
                continue;
            }
            $kind = strtolower(trim((string) ($row['kind'] ?? $kinds[$id] ?? '')));
            if (in_array($kind, ['sensor', 'camera', 'door', 'hub', self::KIND_BUTTON, self::KIND_TV], true)) {
                continue;
            }
            if (array_key_exists('has_on_off', $row) && $row['has_on_off'] === false) {
                continue;
            }
            if (self::isRoomLight(['id' => $id, 'kind' => $kind !== '' ? $kind : ($kinds[$id] ?? '')] + $row)) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $ids
     * @return list<string>
     */
    private function dimmableIdsAmong(array $ids): array
    {
        $dimmable = [];
        $live = $this->localHomeDevices();
        foreach ($live['devices'] as $device) {
            if (!is_array($device)) {
                continue;
            }
            $id = (string) ($device['id'] ?? '');
            if ($id !== '' && in_array($id, $ids, true)
                && (!empty($device['dimmable']) || (isset($device['brightness']) && is_numeric($device['brightness'])))) {
                $dimmable[] = $id;
            }
        }

        return $dimmable;
    }

    /**
     * Colour lights that can follow Time of day (CT or RGB white).
     *
     * @param list<string> $ids
     * @return list<string>
     */
    private function adaptiveIdsAmong(array $ids): array
    {
        $adaptive = [];
        $live = $this->localHomeDevices();
        foreach ($live['devices'] as $device) {
            if (!is_array($device)) {
                continue;
            }
            $id = (string) ($device['id'] ?? '');
            if ($id === '' || !in_array($id, $ids, true)) {
                continue;
            }
            if (YarboUnifi::isHomeId($id) || strtolower((string) ($device['source'] ?? '')) === YarboUnifi::SOURCE) {
                continue;
            }
            $kind = strtolower(trim((string) ($device['kind'] ?? self::KIND_LIGHT)));
            if ($kind !== '' && $kind !== self::KIND_LIGHT) {
                continue;
            }
            if (!empty($device['color_ct']) || !empty($device['colorable'])
                || !empty($device['color_hs']) || !empty($device['color_xy'])) {
                $adaptive[] = $id;
            }
        }

        return $adaptive;
    }

    /**
     * @return list<string>
     */
    private function visibleDeviceIdsInGroup(string $groupId): array
    {
        $store = $this->load();
        $hidden = array_fill_keys($store['hidden'], true);
        $ids = [];
        foreach ($store['groups'] as $deviceId => $assigned) {
            if ($assigned !== $groupId || isset($hidden[$deviceId])) {
                continue;
            }
            $ids[] = (string) $deviceId;
        }

        return $ids;
    }

    /**
     * @return list<string>
     */
    private function visibleDeviceIdsInRoom(string $roomId): array
    {
        $store = $this->load();
        $hidden = array_fill_keys($store['hidden'], true);
        $ids = [];
        foreach ($store['rooms'] as $deviceId => $assigned) {
            if ($assigned !== $roomId || isset($hidden[$deviceId])) {
                continue;
            }
            $ids[] = (string) $deviceId;
        }

        return $ids;
    }

    /**
     * Approximate RGB white for colour lights that have no Colour Temperature cluster.
     * Tanner Helland's Kelvin-to-RGB curve, clamped to sRGB.
     */
    public static function kelvinToHex(int $kelvin): string
    {
        $k = max(1000, min(40000, $kelvin)) / 100.0;
        if ($k <= 66) {
            $r = 255.0;
            $g = 99.4708025861 * log($k) - 161.1195681661;
        } else {
            $r = 329.698727446 * (($k - 60.0) ** -0.1332047592);
            $g = 288.1221695283 * (($k - 60.0) ** -0.0755148492);
        }
        if ($k >= 66) {
            $b = 255.0;
        } elseif ($k <= 19) {
            $b = 0.0;
        } else {
            $b = 138.5177312231 * log($k - 10.0) - 305.0447927307;
        }
        $clamp = static fn (float $n): int => max(0, min(255, (int) round($n)));

        return sprintf('#%02x%02x%02x', $clamp($r), $clamp($g), $clamp($b));
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function commandAdaptiveFollow(string $id, array $input): array
    {
        $enable = array_key_exists('adaptive', $input) ? !empty($input['adaptive']) : true;
        if (!$enable) {
            $this->clearAdaptiveDevice($id);

            return ['ok' => true, 'adaptive' => false];
        }
        $this->addAdaptiveExtra($id);
        $cached = $this->cachedDeviceRow($id);
        if (is_array($cached) && array_key_exists('on', $cached) && empty($cached['on'])) {
            return ['ok' => true, 'adaptive' => true];
        }
        $kelvin = $this->adaptiveKelvinForDevice($id);
        $result = $this->commandAdaptiveColor($id, $kelvin, true, $this->deviceControlCaps($id));
        if (!($result['ok'] ?? false)) {
            return $result;
        }

        return ['ok' => true, 'adaptive' => true] + $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function followAdaptiveAfterOn(string $id): array
    {
        if (!in_array($id, $this->adaptiveDeviceIds(), true)) {
            return [];
        }
        $kelvin = $this->adaptiveKelvinForDevice($id);
        $result = $this->commandAdaptiveColor($id, $kelvin, true, $this->deviceControlCaps($id));
        if (!($result['ok'] ?? false)) {
            return [];
        }
        $this->rememberAdaptiveApplied([$id => $kelvin]);

        return $result;
    }

    /**
     * @param array{kind?: string, dimmable?: bool, colorable?: bool, color_ct?: bool} $caps
     * @return array<string, mixed>
     */
    public function commandAdaptiveColor(
        string $id,
        int $kelvin,
        bool $adaptive = true,
        ?array $caps = null,
        bool $batch = false
    ): array {
        $caps ??= $this->deviceControlCaps($id);
        $kelvin = max(1500, min(8000, $kelvin));
        if (!empty($caps['color_ct'])) {
            $payload = [
                'id' => $id,
                'command' => 'color_temp',
                'kelvin' => $kelvin,
            ];
            if ($adaptive) {
                $payload['adaptive'] = true;
            }
            if ($batch) {
                $payload['batch'] = true;
            }

            return $this->command($payload);
        }
        if (!empty($caps['colorable'])) {
            $payload = [
                'id' => $id,
                'command' => 'color',
                'hex' => self::kelvinToHex($kelvin),
            ];
            if ($adaptive) {
                $payload['adaptive'] = true;
            }
            if ($batch) {
                $payload['batch'] = true;
            }

            return $this->command($payload);
        }

        return ['ok' => false, 'error' => 'This device does not support that control'];
    }

    /**
     * Colour temperature (K) for Time of day at $now.
     * Uses sunrise/sunset when lat/lon are set, otherwise a clock curve.
     */
    public static function adaptiveKelvinAt(int $now, ?float $lat, ?float $lon, string $timezone = 'UTC'): int
    {
        $raw = self::adaptiveKelvinRaw($now, $lat, $lon, $timezone);

        return (int) (round($raw / self::ADAPTIVE_STEP_K) * self::ADAPTIVE_STEP_K);
    }

    /**
     * Devices that should follow Time of day right now, and the kelvin to write.
     *
     * @return list<array{id: string, kelvin: int}>
     */
    public function adaptiveUpdates(int $now, bool $force = false): array
    {
        $ids = $this->adaptiveDeviceIds();
        if ($ids === []) {
            return [];
        }
        $store = $this->load();
        $last = is_array($store['adaptive']['last'] ?? null) ? $store['adaptive']['last'] : [];
        $byId = [];
        foreach ($store['last_devices'] as $row) {
            if (is_array($row) && ($row['id'] ?? '') !== '') {
                $byId[(string) $row['id']] = $row;
            }
        }
        $out = [];
        foreach ($ids as $id) {
            $row = $byId[$id] ?? [];
            // Prefer the live cache (updated by Apple Home / Hue / panel Off).
            // Only nudge lights that are confirmed on — never wake an off lamp.
            $on = $this->cachedDeviceOn($id);
            if ($on === null && $row !== [] && array_key_exists('on', $row)) {
                $on = YarboMatterFabric::attrBool($row['on']);
            }
            if ($on !== true) {
                continue;
            }
            $kelvin = $this->adaptiveKelvinForDevice($id, $now);
            $prev = is_array($last[$id] ?? null) ? $last[$id] : [];
            $prevK = isset($prev['kelvin']) ? (int) $prev['kelvin'] : null;
            $prevAt = isset($prev['at']) ? (int) $prev['at'] : 0;
            if (!$force && $prevK !== null && $prevK === $kelvin) {
                continue;
            }
            if (!$force && $prevAt > 0 && ($now - $prevAt) < self::ADAPTIVE_MIN_INTERVAL_SEC) {
                continue;
            }
            $out[] = ['id' => $id, 'kelvin' => $kelvin];
        }

        return $out;
    }

    public function addAdaptiveExtra(string $id): void
    {
        $id = trim($id);
        if ($id === '' || YarboUnifi::isHomeId($id)) {
            return;
        }
        $store = $this->load();
        $extra = $store['adaptive']['extra'] ?? [];
        if (!is_array($extra)) {
            $extra = [];
        }
        if (!in_array($id, $extra, true)) {
            $extra[] = $id;
        }
        $store['adaptive']['extra'] = array_values($extra);
        unset($store['adaptive']['paused'][$id]);
        $this->write($store);
    }

    /**
     * @param array<string, int> $applied id => kelvin
     */
    public function rememberAdaptiveApplied(array $applied, ?int $now = null): void
    {
        if ($applied === []) {
            return;
        }
        $now ??= time();
        $store = $this->load();
        $last = is_array($store['adaptive']['last'] ?? null) ? $store['adaptive']['last'] : [];
        foreach ($applied as $id => $kelvin) {
            $id = trim((string) $id);
            if ($id === '') {
                continue;
            }
            $last[$id] = ['kelvin' => (int) $kelvin, 'at' => $now];
        }
        $store['adaptive']['last'] = $last;
        $this->write($store);
    }

    /**
     * @return list<string>
     */
    public function adaptiveDeviceIds(): array
    {
        $store = $this->load();
        $paused = is_array($store['adaptive']['paused'] ?? null) ? $store['adaptive']['paused'] : [];
        $ids = [];
        foreach (is_array($store['adaptive']['extra'] ?? null) ? $store['adaptive']['extra'] : [] as $id) {
            $id = trim((string) $id);
            if ($id !== '' && !isset($paused[$id])) {
                $ids[$id] = true;
            }
        }
        $sceneId = (string) ($store['active_scene_id'] ?? '');
        if ($sceneId !== '') {
            foreach ($store['scenes'] as $scene) {
                if (!is_array($scene) || (string) ($scene['id'] ?? '') !== $sceneId) {
                    continue;
                }
                foreach (is_array($scene['actions'] ?? null) ? $scene['actions'] : [] as $action) {
                    if (!is_array($action) || empty($action['adaptive']) || empty($action['on'])) {
                        continue;
                    }
                    $id = trim((string) ($action['id'] ?? ''));
                    if ($id !== '' && !isset($paused[$id])) {
                        $ids[$id] = true;
                    }
                }
            }
        }

        return array_keys($ids);
    }

    public function adaptiveKelvinForDevice(string $id, ?int $now = null): int
    {
        $now ??= time();
        $auto = new YarboHomeAutomations($this->projectRoot);
        $coords = $auto->resolveCoords();
        $kelvin = self::adaptiveKelvinAt(
            $now,
            $coords['latitude'],
            $coords['longitude'],
            $auto->timezoneName()
        );
        $row = [];
        foreach ($this->load()['last_devices'] as $one) {
            if (is_array($one) && trim((string) ($one['id'] ?? '')) === $id) {
                $row = $one;
                break;
            }
        }
        $min = isset($row['color_temp_min']) && is_numeric($row['color_temp_min'])
            ? (int) $row['color_temp_min']
            : 2000;
        $max = isset($row['color_temp_max']) && is_numeric($row['color_temp_max'])
            ? (int) $row['color_temp_max']
            : 6500;
        if ($min > $max) {
            return $kelvin;
        }

        return max($min, min($max, $kelvin));
    }

    private function pauseAdaptiveDevice(string $id): void
    {
        $id = trim($id);
        if ($id === '') {
            return;
        }
        $store = $this->load();
        if (!isset($store['adaptive']['paused']) || !is_array($store['adaptive']['paused'])) {
            $store['adaptive']['paused'] = [];
        }
        $store['adaptive']['paused'][$id] = time();
        $this->write($store);
    }

    private function unpauseAdaptiveDevice(string $id): void
    {
        $id = trim($id);
        if ($id === '') {
            return;
        }
        $store = $this->load();
        if (isset($store['adaptive']['paused']) && is_array($store['adaptive']['paused'])) {
            unset($store['adaptive']['paused'][$id]);
            $this->write($store);
        }
    }

    private function clearAdaptiveDevice(string $id): void
    {
        $id = trim($id);
        if ($id === '') {
            return;
        }
        $store = $this->load();
        $extra = [];
        foreach (is_array($store['adaptive']['extra'] ?? null) ? $store['adaptive']['extra'] : [] as $one) {
            $one = trim((string) $one);
            if ($one !== '' && $one !== $id) {
                $extra[] = $one;
            }
        }
        $store['adaptive']['extra'] = $extra;
        unset($store['adaptive']['paused'][$id], $store['adaptive']['last'][$id]);
        $this->write($store);
    }

    /**
     * @param mixed $raw
     * @return array{extra: list<string>, paused: array<string, int>, last: array<string, array{kelvin: int, at: int}>}
     */
    private function normalizeAdaptiveState(mixed $raw): array
    {
        $out = ['extra' => [], 'paused' => [], 'last' => []];
        if (!is_array($raw)) {
            return $out;
        }
        foreach (is_array($raw['extra'] ?? null) ? $raw['extra'] : [] as $id) {
            $id = trim((string) $id);
            if ($id !== '' && !YarboUnifi::isHomeId($id)) {
                $out['extra'][] = $id;
            }
        }
        $out['extra'] = array_values(array_unique($out['extra']));
        foreach (is_array($raw['paused'] ?? null) ? $raw['paused'] : [] as $id => $at) {
            $id = trim((string) $id);
            if ($id !== '') {
                $out['paused'][$id] = (int) $at;
            }
        }
        foreach (is_array($raw['last'] ?? null) ? $raw['last'] : [] as $id => $row) {
            $id = trim((string) $id);
            if ($id === '' || !is_array($row)) {
                continue;
            }
            $kelvin = isset($row['kelvin']) ? (int) $row['kelvin'] : 0;
            $at = isset($row['at']) ? (int) $row['at'] : 0;
            if ($kelvin > 0) {
                $out['last'][$id] = ['kelvin' => $kelvin, 'at' => $at];
            }
        }

        return $out;
    }

    /**
     * @return array{dawn: int, sunrise: int, noon: int, sunset: int, dusk: int}|null
     */
    private static function adaptiveSunAnchors(int $now, float $lat, float $lon): ?array
    {
        $info = @date_sun_info($now, $lat, $lon);
        if (!is_array($info)) {
            return null;
        }
        $sunrise = $info['sunrise'] ?? null;
        $sunset = $info['sunset'] ?? null;
        $noon = $info['transit'] ?? null;
        if (!is_int($sunrise) || !is_int($sunset) || !is_int($noon) || $sunrise <= 0 || $sunset <= 0 || $noon <= 0) {
            return null;
        }
        $dawn = $info['civil_twilight_begin'] ?? null;
        $dusk = $info['civil_twilight_end'] ?? null;
        if (!is_int($dawn) || $dawn <= 0) {
            $dawn = $sunrise - 3600;
        }
        if (!is_int($dusk) || $dusk <= 0) {
            $dusk = $sunset + 3600;
        }
        if (!($dawn < $sunrise && $sunrise < $noon && $noon < $sunset && $sunset < $dusk)) {
            return null;
        }

        return [
            'dawn' => $dawn,
            'sunrise' => $sunrise,
            'noon' => $noon,
            'sunset' => $sunset,
            'dusk' => $dusk,
        ];
    }

    private static function adaptiveKelvinRaw(int $now, ?float $lat, ?float $lon, string $timezone): float
    {
        if ($lat !== null && $lon !== null && $lat >= -90.0 && $lat <= 90.0 && $lon >= -180.0 && $lon <= 180.0) {
            $sun = self::adaptiveSunAnchors($now, $lat, $lon);
            if ($sun !== null) {
                return self::adaptiveKelvinFromAnchors($now, $sun);
            }
        }
        try {
            $tz = new \DateTimeZone($timezone !== '' ? $timezone : 'UTC');
        } catch (\Exception) {
            $tz = new \DateTimeZone('UTC');
        }
        $local = (new \DateTimeImmutable('@' . $now))->setTimezone($tz);
        $sec = ((int) $local->format('G')) * 3600 + ((int) $local->format('i')) * 60 + (int) $local->format('s');

        return self::adaptiveKelvinFromAnchors($sec, [
            'dawn' => 5 * 3600 + 30 * 60,
            'sunrise' => 7 * 3600,
            'noon' => 12 * 3600,
            'sunset' => 18 * 3600,
            'dusk' => 21 * 3600,
        ]);
    }

    /**
     * @param array{dawn: int, sunrise: int, noon: int, sunset: int, dusk: int} $anchors
     */
    private static function adaptiveKelvinFromAnchors(int $t, array $anchors): float
    {
        if ($t < $anchors['dawn'] || $t >= $anchors['dusk']) {
            return (float) self::ADAPTIVE_NIGHT_K;
        }
        if ($t < $anchors['sunrise']) {
            return self::lerpKelvin($t, $anchors['dawn'], $anchors['sunrise'], self::ADAPTIVE_NIGHT_K, self::ADAPTIVE_SUNRISE_K);
        }
        if ($t < $anchors['noon']) {
            return self::lerpKelvin($t, $anchors['sunrise'], $anchors['noon'], self::ADAPTIVE_SUNRISE_K, self::ADAPTIVE_NOON_K);
        }
        if ($t < $anchors['sunset']) {
            return self::lerpKelvin($t, $anchors['noon'], $anchors['sunset'], self::ADAPTIVE_NOON_K, self::ADAPTIVE_SUNSET_K);
        }

        return self::lerpKelvin($t, $anchors['sunset'], $anchors['dusk'], self::ADAPTIVE_SUNSET_K, self::ADAPTIVE_NIGHT_K);
    }

    private static function lerpKelvin(int $t, int $t0, int $t1, int $k0, int $k1): float
    {
        if ($t1 === $t0) {
            return (float) $k1;
        }
        $u = ($t - $t0) / ($t1 - $t0);
        if ($u < 0.0) {
            $u = 0.0;
        }
        if ($u > 1.0) {
            $u = 1.0;
        }

        return $k0 + ($k1 - $k0) * $u;
    }

    private function setActiveSceneId(string $id): void
    {
        $store = $this->load();
        $store['active_scene_id'] = trim($id);
        $this->write($store);
    }

    /**
     * @param array<string, mixed> $store
     */
    private function write(array $store): bool
    {
        $path = $this->storePath();
        $existing = $this->readDecodedFile($path);
        if (is_array($existing)) {
            $store = $this->preserveUserMeta($store, $existing);
            $keep = $this->storeMetaScore($existing) >= $this->storeMetaScore($store) ? $existing : $store;
            $this->snapshotStore($keep);
        } elseif (is_file($path)) {
            $raw = (string) file_get_contents($path);
            if (trim($raw) !== '' && $this->storeMetaScore($store) < 4) {
                @file_put_contents($path . '.corrupt', $raw);
                $backup = $this->bestBackupStore();
                if (!is_array($backup) || $this->storeMetaScore($backup) < 4) {
                    return false;
                }
                $store = $this->preserveUserMeta($store, $backup);
            }
        }

        return $this->writeRaw($store);
    }

    /**
     * @param array<string, mixed> $store
     */
    private function writeRaw(array $store): bool
    {
        $dir = dirname($this->storePath());
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        $json = json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return false;
        }
        if ($this->storeMetaScore($store) >= 4) {
            $this->snapshotStore($store);
        }
        $path = $this->storePath();
        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            return false;
        }
        if (!@rename($tmp, $path)) {
            return false;
        }
        $this->rememberLoaded($store, (int) @filemtime($path), strlen($json) + 1);

        return true;
    }

    /**
     * @param array<string, mixed> $store
     * @return array<string, mixed>
     */
    private function rememberLoaded(array $store, int $mtime, int $size): array
    {
        $this->loadedStore = $store;
        $this->loadedMtime = $mtime;
        $this->loadedSize = $size;

        return $store;
    }

    /**
     * @param array<string, mixed> $incoming
     * @param array<string, mixed> $existing
     * @return array<string, mixed>
     */
    private function preserveUserMeta(array $incoming, array $existing): array
    {
        $incomingEmpty = ($incoming['room_defs'] ?? []) === [] && ($incoming['scenes'] ?? []) === [];
        $existingRich = ($existing['room_defs'] ?? []) !== [] || ($existing['scenes'] ?? []) !== [];
        if (!$incomingEmpty || !$existingRich) {
            return $incoming;
        }
        foreach (['names', 'room_defs', 'rooms', 'group_defs', 'groups', 'scenes', 'paper', 'hidden', 'hidden_keys', 'revealed_keys', 'device_order', 'contact_kind', 'doors_overview_off', 'doors_section_order'] as $key) {
            if (($existing[$key] ?? []) !== []) {
                $incoming[$key] = $existing[$key];
            }
        }

        return $incoming;
    }

    /**
     * @param array<string, mixed> $store
     * @return array<string, mixed>|null
     */
    private function recoverUserMeta(array $store): ?array
    {
        // Only rebuild room structure when it is completely gone. A "tiny" home
        // (few rooms / assigns while the user is still organizing) must NOT be
        // replaced from a richer bak — that wiped fresh room/group moves and renames
        // on the next Home load after Manage.
        $needRooms = ($store['room_defs'] ?? []) === [] && ($store['rooms'] ?? []) === [];
        $needScenes = ($store['scenes'] ?? []) === [];
        $needNames = ($store['names'] ?? []) === [];
        $needPaper = ($store['paper'] ?? []) === [];
        // Empty hidden / hidden_keys is a valid Unhide-all — never treat that as
        // "restore from bak" or hides fight the user on every Home poll.
        $tinyCurrent = count($store['room_defs'] ?? []) <= 3
            && count($store['rooms'] ?? []) < 8
            && count($store['scenes'] ?? []) === 0;
        // Empty scenes alone must not scan backups on every Home poll while regrouping.
        if (!$needRooms && !$tinyCurrent) {
            return null;
        }
        $best = $this->bestBackupStore();
        if ($best === null) {
            return null;
        }
        if ($this->storeMetaScore($best) <= $this->storeMetaScore($store)) {
            return null;
        }
        $richBackup = count($best['room_defs'] ?? []) >= 8
            || count($best['rooms'] ?? []) >= 10
            || count($best['scenes'] ?? []) >= 2;
        if (!$needRooms && !($tinyCurrent && $richBackup)) {
            return null;
        }
        if ($tinyCurrent && $richBackup) {
            // Fill only missing buckets. Never clobber live room_defs / rooms /
            // groups / names — Manage assigns and renames live there.
            // Also never restore hidden* here — Unhide must stick.
            if (($store['paper'] ?? []) === []) {
                $needPaper = true;
            }
        }
        $changed = false;
        if ($needRooms && ($best['room_defs'] ?? []) !== []) {
            $store['room_defs'] = $best['room_defs'];
            $store['rooms'] = is_array($best['rooms'] ?? null) ? $best['rooms'] : [];
            $store['group_defs'] = is_array($best['group_defs'] ?? null) ? $best['group_defs'] : [];
            $store['groups'] = is_array($best['groups'] ?? null) ? $best['groups'] : [];
            // Full room wipe: bring back hides too (catastrophic recovery only).
            if (($store['hidden'] ?? []) === [] && is_array($best['hidden'] ?? null) && $best['hidden'] !== []) {
                $store['hidden'] = $this->normalizeIdList($best['hidden']);
            }
            if (($store['hidden_keys'] ?? []) === [] && is_array($best['hidden_keys'] ?? null) && $best['hidden_keys'] !== []) {
                $store['hidden_keys'] = $this->normalizeHiddenKeys($best['hidden_keys']);
            }
            if (($store['revealed_keys'] ?? []) === [] && is_array($best['revealed_keys'] ?? null) && $best['revealed_keys'] !== []) {
                $store['revealed_keys'] = $this->normalizeHiddenKeys($best['revealed_keys']);
            }
            $changed = true;
        }
        if ($needScenes && ($best['scenes'] ?? []) !== []) {
            $store['scenes'] = $best['scenes'];
            $changed = true;
        }
        if ($needPaper && ($best['paper'] ?? []) !== []) {
            $store['paper'] = $best['paper'];
            $changed = true;
        }
        if ($needNames && ($best['names'] ?? []) !== []) {
            $store['names'] = $best['names'];
            $changed = true;
        }
        if (!$changed) {
            return null;
        }
        $this->restoredHomeFrom = 'backup';

        return $store;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function bestBackupStore(): ?array
    {
        $best = null;
        $bestScore = 0;
        foreach ($this->backupCandidatePaths(false) as $path) {
            $decoded = $this->readDecodedFile($path);
            if (!is_array($decoded)) {
                continue;
            }
            $score = $this->storeMetaScore($decoded);
            if ($score > $bestScore) {
                $best = $decoded;
                $bestScore = $score;
            }
        }
        if ($bestScore < 4) {
            foreach ($this->backupCandidatePaths(true) as $path) {
                $decoded = $this->readDecodedFile($path);
                if (!is_array($decoded)) {
                    continue;
                }
                $score = $this->storeMetaScore($decoded);
                if ($score > $bestScore) {
                    $best = $decoded;
                    $bestScore = $score;
                }
            }
        }

        return $bestScore >= 4 ? $best : null;
    }

    /**
     * @return list<string>
     */
    private function backupCandidatePaths(bool $datedOnly = false): array
    {
        $dir = $this->projectRoot . '/data';
        if ($datedOnly) {
            $backupDir = $dir . '/home-backups';
            if (!is_dir($backupDir)) {
                return [];
            }
            $files = glob($backupDir . '/home-*.json') ?: [];
            rsort($files);

            return $files;
        }

        $paths = [
            $dir . '/home.json.bak',
            $dir . '/home.json.bak.1',
            $dir . '/home.json.bak.2',
            $dir . '/home.json~',
            $dir . '/home.json.corrupt',
            $dir . '/.update-preserve/home.json',
            $dir . '/home-pre-matter-link/latest-home.json',
        ];
        $preLink = glob($dir . '/home-pre-matter-link/[0-9]*-home.json') ?: [];
        rsort($preLink);

        return array_values(array_merge($paths, array_slice($preLink, 0, 6)));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readDecodedFile(string $path): ?array
    {
        if ($path === '' || !is_file($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed> $store
     */
    private function storeMetaScore(array $store): int
    {
        $rooms = is_array($store['room_defs'] ?? null) ? $store['room_defs'] : [];
        $scenes = is_array($store['scenes'] ?? null) ? $store['scenes'] : [];
        $assigned = is_array($store['rooms'] ?? null) ? $store['rooms'] : [];
        $names = is_array($store['names'] ?? null) ? $store['names'] : [];
        $groups = is_array($store['group_defs'] ?? null) ? $store['group_defs'] : [];
        $paper = is_array($store['paper'] ?? null) ? $store['paper'] : [];

        $hidden = is_array($store['hidden'] ?? null) ? $store['hidden'] : [];
        $hiddenKeys = is_array($store['hidden_keys'] ?? null) ? $store['hidden_keys'] : [];

        return (count($rooms) * 100)
            + (count($scenes) * 50)
            + count($assigned)
            + count($names)
            + (count($groups) * 10)
            + count($paper)
            + count($hidden)
            + (count($hiddenKeys) * 2);
    }

    /**
     * @param array<string, mixed> $store
     */
    private function snapshotStore(array $store): void
    {
        if ($this->storeMetaScore($store) < 4) {
            return;
        }
        $json = json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return;
        }
        $dir = $this->projectRoot . '/data';
        $bak = $dir . '/home.json.bak';
        $existing = $this->readDecodedFile($bak);
        $existingScore = is_array($existing) ? $this->storeMetaScore($existing) : 0;
        $score = $this->storeMetaScore($store);
        if ($score <= $existingScore) {
            return;
        }
        if (is_file($bak) && $score > $existingScore) {
            @copy($bak, $dir . '/home.json.bak.1');
        }
        @file_put_contents($bak, $json . "\n", LOCK_EX);
        $stampDir = $dir . '/home-backups';
        if (!is_dir($stampDir) && !mkdir($stampDir, 0755, true) && !is_dir($stampDir)) {
            return;
        }
        $stamp = $stampDir . '/home-' . gmdate('Ymd-His') . '.json';
        if (!is_file($stamp)) {
            @file_put_contents($stamp, $json . "\n", LOCK_EX);
        }
        $stamped = glob($stampDir . '/home-*.json') ?: [];
        rsort($stamped);
        foreach (array_slice($stamped, 12) as $old) {
            @unlink($old);
        }
    }
}

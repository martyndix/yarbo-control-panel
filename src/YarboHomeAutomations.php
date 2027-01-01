<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Home When / Then rules. Times use a saved timezone, then the panel OS zone.
 * The runner (scripts/home_automations.php) calls tick(); Home GET only reads disk.
 */
final class YarboHomeAutomations
{
    private const DURATION_EVENTS = ['stays_on', 'stays_off', 'stays_open', 'stays_closed', 'no_motion'];
    private const DETECT_EVENTS = ['person', 'vehicle', 'animal', 'package', 'line_crossing'];
    private const BUTTON_EVENTS = ['press', 'double', 'hold'];
    private const EDGE_EVENTS = [
        'turns_on', 'turns_off', 'opens', 'closes', 'motion',
        'person', 'vehicle', 'animal', 'package', 'line_crossing',
        'press', 'double', 'hold',
    ];
    private const DEVICE_EVENTS = [
        'turns_on', 'turns_off', 'opens', 'closes', 'motion',
        'person', 'vehicle', 'animal', 'package', 'line_crossing',
        'stays_on', 'stays_off', 'stays_open', 'stays_closed', 'no_motion',
        'press', 'double', 'hold',
    ];
    private const DEVICE_STATES = [
        'on', 'off', 'open', 'closed', 'motion', 'no_motion',
        'person', 'vehicle', 'animal', 'package', 'line_crossing',
    ];
    private const DEVICE_COMMANDS = [
        'on', 'off', 'toggle', 'unlock', 'lock', 'open', 'close', 'stop',
        'brightness', 'color', 'color_temp', 'setpoint', 'pulse',
        'start', 'dock', 'pause', 'resume', 'mop', 'vacuum', 'input',
    ];
    public const POWERWALL_ID = 'powerwall';
    public const POWERWALL_METRICS = ['battery', 'export', 'solar', 'load'];
    public const YARBO_ID = 'yarbo';
    public const LYMOW_ID = 'lymow';
    /** Synthetic When for Vestaboard night-hours door/window open alert. */
    public const VESTABOARD_NIGHT_ID = 'vestaboard_night';
    public const VESTABOARD_NIGHT_EVENTS = ['open'];
    public const ROBOT_EVENTS = ['error', 'ok', 'rain', 'dry', 'plan_hold', 'plan_resume', 'heading_home'];
    /** Yarbo-only rain / dry (Lymow has no rain sensor). */
    public const YARBO_RAIN_EVENTS = ['rain', 'dry'];
    /** Yarbo + Lymow: Vestaboard PLAN HOLD / resume. */
    public const ROBOT_PLAN_HOLD_EVENTS = ['plan_hold', 'plan_resume'];
    /** Yarbo + Lymow: Vestaboard HEADING HOME / DOCKING. */
    public const ROBOT_HEADING_HOME_EVENTS = ['heading_home'];
    public const YARBO_COMMANDS = ['start_plan', 'return_to_dock', 'stop'];
    public const LYMOW_COMMANDS = ['start', 'pause', 'resume', 'dock', 'cancel'];
    public const HOLD_MIN_SEC = 60;
    public const HOLD_MAX_SEC = 300;

    /** @var callable|null */
    private $commandHandler;

    public function __construct(private readonly string $projectRoot)
    {
    }

    public function storePath(): string
    {
        return $this->projectRoot . '/data/home-automations.json';
    }

    public function statePath(): string
    {
        return $this->projectRoot . '/data/home-automations-state.json';
    }

    public function setCommandHandler(?callable $handler): void
    {
        $this->commandHandler = $handler;
    }

    public function timezoneName(): string
    {
        $saved = self::usableTimezone((string) ($this->load()['timezone'] ?? ''));
        if ($saved !== '') {
            return $saved;
        }
        $os = YarboVestaboard::osTimezone();
        if ($os !== '') {
            return $os;
        }
        $php = date_default_timezone_get();

        return is_string($php) && $php !== '' ? $php : 'UTC';
    }

    /**
     * @return array{name: string, source: string, clock: string, saved: bool}
     */
    public function timezonePublic(): array
    {
        $name = $this->timezoneName();
        $saved = self::usableTimezone((string) ($this->load()['timezone'] ?? '')) !== '';

        return [
            'name' => $name,
            'source' => $saved ? 'saved' : 'os',
            'clock' => $this->clockHm(),
            'saved' => $saved,
        ];
    }

    /**
     * When the panel clock is still UTC, store the browser zone from Home GET.
     */
    public function adoptClientTimezone(?string $raw = null): bool
    {
        if (!self::isUtcZone($this->timezoneName())) {
            return false;
        }
        $raw = $raw ?? (string) ($_SERVER['HTTP_X_CLIENT_TIMEZONE'] ?? '');
        $zone = self::usableTimezone($raw);
        if ($zone === '') {
            return false;
        }
        $store = $this->load();
        $store['timezone'] = $zone;

        return $this->write($store);
    }

    public function clockHm(?int $now = null): string
    {
        $now ??= time();
        try {
            $tz = new \DateTimeZone($this->timezoneName());
        } catch (\Exception) {
            $tz = new \DateTimeZone('UTC');
        }

        return (new \DateTimeImmutable('@' . $now))->setTimezone($tz)->format('H:i');
    }

    /**
     * @return array{at: int, age_sec: int|null, running: bool, last_error: string, last_fired: list<string>, last_fire_hm: array<string, string>, last_fire_at: array<string, string>, then_error: array<string, string>, clock_hm: string, timezone: string}
     */
    public function runnerPublic(): array
    {
        $state = $this->loadState();
        $at = (int) ($state['clock'] ?? 0);
        $age = $at > 0 ? max(0, time() - $at) : null;
        $result = is_array($state['last_result'] ?? null) ? $state['last_result'] : [];
        $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [];
        $fired = [];
        foreach (is_array($result['fired'] ?? null) ? $result['fired'] : [] as $id) {
            $id = trim((string) $id);
            if ($id !== '') {
                $fired[] = $id;
            }
        }

        $lastFireHm = [];
        $lastFireAt = [];
        try {
            $tz = new \DateTimeZone($this->timezoneName());
        } catch (\Exception) {
            $tz = new \DateTimeZone('UTC');
        }
        foreach (is_array($state['last_fire'] ?? null) ? $state['last_fire'] : [] as $id => $ts) {
            $id = trim((string) $id);
            $ts = (int) $ts;
            if ($id === '' || $ts <= 0) {
                continue;
            }
            $when = (new \DateTimeImmutable('@' . $ts))->setTimezone($tz);
            $lastFireHm[$id] = $when->format('H:i');
            $lastFireAt[$id] = $when->format('c');
        }

        $thenError = [];
        foreach (is_array($state['then_error'] ?? null) ? $state['then_error'] : [] as $id => $err) {
            $id = trim((string) $id);
            $err = trim((string) $err);
            if ($id !== '' && $err !== '') {
                $thenError[$id] = $err;
            }
        }
        $stickyError = $thenError !== [] ? (string) array_values($thenError)[0] : '';

        return [
            'at' => $at,
            'age_sec' => $age,
            'running' => $at > 0 && $age !== null && $age < 20,
            'last_error' => $stickyError !== '' ? $stickyError : ($errors !== [] ? (string) $errors[0] : (string) ($state['unifi_error'] ?? '')),
            'last_fired' => $fired,
            'last_fire_hm' => $lastFireHm,
            'last_fire_at' => $lastFireAt,
            'then_error' => $thenError,
            'clock_hm' => $this->clockHm(),
            'timezone' => $this->timezoneName(),
        ];
    }

    public function pidPath(): string
    {
        return $this->projectRoot . '/data/home-automations.pid';
    }

    public static function pidIsRunning(int $pid): bool
    {
        if ($pid <= 1) {
            return false;
        }
        if (function_exists('posix_kill')) {
            return @posix_kill($pid, 0);
        }

        return is_dir('/proc/' . $pid);
    }

    public function acquireRunnerLock(): bool
    {
        $path = $this->pidPath();
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        $pid = is_file($path) ? (int) trim((string) file_get_contents($path)) : 0;
        if ($pid > 1 && $pid !== getmypid() && self::pidIsRunning($pid)) {
            return false;
        }

        return file_put_contents($path, (string) getmypid() . "\n", LOCK_EX) !== false;
    }

    /**
     * Start scripts/home_automations.php if the loop is not already alive.
     * Home GET is single-threaded; this only spawns a background process.
     */
    public function kickRunner(): void
    {
        $pub = $this->runnerPublic();
        if (!empty($pub['running'])) {
            return;
        }
        $pidPath = $this->pidPath();
        $pid = is_file($pidPath) ? (int) trim((string) file_get_contents($pidPath)) : 0;
        if ($pid > 1 && self::pidIsRunning($pid)) {
            return;
        }
        if (is_file($pidPath) && (time() - (int) @filemtime($pidPath)) < 8) {
            return;
        }
        $script = $this->projectRoot . '/scripts/home_automations.php';
        if (!is_file($script)) {
            return;
        }
        $dir = dirname($pidPath);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        @file_put_contents($pidPath, "0\n");
        $php = PHP_BINARY !== '' ? PHP_BINARY : 'php';
        $log = $this->projectRoot . '/data/home-automations.log';
        $command = sprintf(
            'cd %s && %s %s --root=%s >> %s 2>&1 < /dev/null &',
            escapeshellarg($this->projectRoot),
            escapeshellarg($php),
            escapeshellarg($script),
            escapeshellarg($this->projectRoot),
            escapeshellarg($log)
        );
        $descriptorSpec = [
            0 => ['pipe', 'r'],
            1 => ['file', $log, 'a'],
            2 => ['file', $log, 'a'],
        ];
        $process = @proc_open(
            ['bash', '-c', $command],
            $descriptorSpec,
            $pipes,
            $this->projectRoot
        );
        if (is_resource($process)) {
            if (isset($pipes[0]) && is_resource($pipes[0])) {
                fclose($pipes[0]);
            }
            proc_close($process);
        }
    }

    /**
     * @return array{latitude: ?float, longitude: ?float, timezone: string, automations: list<array<string, mixed>>}
     */
    public function load(): array
    {
        $defaults = [
            'latitude' => null,
            'longitude' => null,
            'timezone' => '',
            'automations' => [],
        ];
        if (!is_file($this->storePath())) {
            return $defaults;
        }
        $decoded = json_decode((string) file_get_contents($this->storePath()), true);
        if (!is_array($decoded)) {
            return $defaults;
        }
        $lat = self::optionalFloat($decoded['latitude'] ?? null);
        $lon = self::optionalFloat($decoded['longitude'] ?? null);
        $list = [];
        foreach (is_array($decoded['automations'] ?? null) ? $decoded['automations'] : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rule = $this->normalizeRule($row, false);
            if ($rule !== null) {
                $list[] = $rule;
            }
        }

        return [
            'latitude' => $lat,
            'longitude' => $lon,
            'timezone' => YarboVestaboard::normalizeTimezone((string) ($decoded['timezone'] ?? '')),
            'automations' => $list,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function publicList(): array
    {
        return $this->load()['automations'];
    }

    /**
     * @return array{latitude: ?float, longitude: ?float, timezone: string, automations: list<array<string, mixed>>}
     */
    public function exportStore(): array
    {
        $store = $this->load();

        return [
            'latitude' => $store['latitude'],
            'longitude' => $store['longitude'],
            'timezone' => $store['timezone'],
            'automations' => $store['automations'],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function importStore(array $input): array
    {
        $store = $this->load();
        if (array_key_exists('latitude', $input)) {
            $store['latitude'] = self::optionalFloat($input['latitude']);
        }
        if (array_key_exists('longitude', $input)) {
            $store['longitude'] = self::optionalFloat($input['longitude']);
        }
        if (array_key_exists('timezone', $input)) {
            $store['timezone'] = YarboVestaboard::normalizeTimezone((string) $input['timezone']);
        }
        if (isset($input['automations']) && is_array($input['automations'])) {
            $list = [];
            foreach ($input['automations'] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $rule = $this->normalizeRule($row, false);
                if ($rule !== null) {
                    $list[] = $rule;
                }
            }
            $store['automations'] = $list;
        }
        if (!$this->write($store)) {
            return ['ok' => false, 'error' => 'Could not save automations'];
        }

        return ['ok' => true, 'count' => count($store['automations'])];
    }

    /**
     * @return array{latitude: ?float, longitude: ?float, source: ?string, needs_coords: bool, saved: bool}
     */
    public function coordsPublic(): array
    {
        $store = $this->load();
        $resolved = $this->resolveCoords();
        $saved = $store['latitude'] !== null && $store['longitude'] !== null;

        return [
            'latitude' => $resolved['latitude'],
            'longitude' => $resolved['longitude'],
            'source' => $resolved['source'],
            'needs_coords' => $resolved['latitude'] === null || $resolved['longitude'] === null,
            'saved' => $saved,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function save(array $input): array
    {
        $store = $this->load();
        if (array_key_exists('timezone', $input)) {
            $store['timezone'] = YarboVestaboard::normalizeTimezone((string) $input['timezone']);
        }
        if (!empty($input['locate'])) {
            $found = $this->findPanelCoords();
            if ($found['latitude'] === null || $found['longitude'] === null) {
                return [
                    'ok' => false,
                    'error' => 'Could not find this panel’s location. Enter latitude and longitude.',
                    'sun_coords' => $this->coordsPublic(),
                    'server_timezone' => $this->timezoneName(),
                    'timezone' => $this->timezonePublic(),
                    'runner' => $this->runnerPublic(),
                    'automations' => $store['automations'],
                ];
            }
            $store['latitude'] = $found['latitude'];
            $store['longitude'] = $found['longitude'];
        }
        if (array_key_exists('latitude', $input) || array_key_exists('longitude', $input)) {
            if (array_key_exists('latitude', $input)) {
                $store['latitude'] = self::optionalFloat($input['latitude']);
            }
            if (array_key_exists('longitude', $input)) {
                $store['longitude'] = self::optionalFloat($input['longitude']);
            }
        }
        $meta = [
            'automations' => $store['automations'],
            'sun_coords' => $this->coordsPublic(),
            'server_timezone' => $this->timezoneName(),
            'timezone' => $this->timezonePublic(),
            'runner' => $this->runnerPublic(),
        ];
        $coordsTouched = !empty($input['locate'])
            || array_key_exists('latitude', $input)
            || array_key_exists('longitude', $input);
        $hasRule = isset($input['trigger']) || isset($input['triggers']) || isset($input['actions']) || isset($input['name']) || isset($input['id']);
        if ($hasRule && !isset($input['trigger']) && !isset($input['triggers']) && !isset($input['actions'])) {
            if (!$this->write($store)) {
                return ['ok' => false, 'error' => 'Could not save'];
            }
            $meta['sun_coords'] = $this->coordsPublic();
            if ($coordsTouched) {
                $meta = array_merge($meta, $this->weatherAfterCoordsSave());
            }

            return ['ok' => true] + $meta;
        }
        if (!$hasRule) {
            if (!$this->write($store)) {
                return ['ok' => false, 'error' => 'Could not save'];
            }
            $meta['sun_coords'] = $this->coordsPublic();
            if ($coordsTouched) {
                $meta = array_merge($meta, $this->weatherAfterCoordsSave());
            }

            return ['ok' => true] + $meta;
        }
        $rule = $this->normalizeRule($input, true);
        if ($rule === null) {
            return ['ok' => false, 'error' => 'An automation needs a When and at least one Then'];
        }
        $names = [];
        foreach (is_array($input['names'] ?? null) ? $input['names'] : [] as $id => $label) {
            $names[(string) $id] = (string) $label;
        }
        $previous = null;
        foreach ($store['automations'] as $existing) {
            if (($existing['id'] ?? '') === $rule['id']) {
                $previous = $existing;
                break;
            }
        }
        if ($previous !== null && self::nameLooksGenerated((string) ($input['name'] ?? ''), $previous, $names)) {
            $fresh = YarboHub::normalizeDisplayName(self::sentence($rule, $names), 64);
            if ($fresh !== '') {
                $rule['name'] = $fresh;
            }
        }
        $found = false;
        foreach ($store['automations'] as $i => $existing) {
            if (($existing['id'] ?? '') === $rule['id']) {
                $store['automations'][$i] = $rule;
                $found = true;
                break;
            }
        }
        if (!$found) {
            $store['automations'][] = $rule;
        }
        if (!$this->write($store)) {
            return ['ok' => false, 'error' => 'Could not save'];
        }
        $state = $this->loadState();
        unset(
            $state['day_slot'][$rule['id']],
            $state['last_fire'][$rule['id']],
            $state['then_error'][$rule['id']],
            $state['hold'][$rule['id']],
            $state['latched'][$rule['id']],
            $state['release'][$rule['id']]
        );
        $this->writeState($state);
        $this->syncDelayedForRule($rule);
        $meta['automations'] = $store['automations'];
        $meta['runner'] = $this->runnerPublic();
        $meta['sun_coords'] = $this->coordsPublic();
        if ($coordsTouched) {
            $meta = array_merge($meta, $this->weatherAfterCoordsSave());
        }

        return ['ok' => true, 'automation' => $rule] + $meta;
    }

    /**
     * Kick a background forecast refresh after a location save.
     * Do not call Open-Meteo / Vestaboard on the request path — that caused Safari
     * “Load failed” / Funnel timeouts while Save location waited on the network.
     *
     * @return array{weather: array{ok: bool, pending: bool}}
     */
    private function weatherAfterCoordsSave(): array
    {
        $this->spawnWeatherRefresh();

        return ['weather' => ['ok' => true, 'pending' => true]];
    }

    private function spawnWeatherRefresh(): void
    {
        $script = $this->projectRoot . '/scripts/weather_refresh.php';
        if (!is_file($script)) {
            return;
        }
        $log = $this->projectRoot . '/data/weather-refresh.log';
        $cmd = sprintf(
            'nohup php %s >> %s 2>&1 &',
            escapeshellarg($script),
            escapeshellarg($log)
        );
        $descriptorSpec = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $env = [
            'HOME' => getenv('HOME') ?: $this->projectRoot,
            'PATH' => getenv('PATH') ?: '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
        ];
        $process = @proc_open(['bash', '-c', $cmd], $descriptorSpec, $pipes, $this->projectRoot, $env);
        if (!is_resource($process)) {
            return;
        }
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        proc_close($process);
    }

    /**
     * @return array<string, mixed>
     */
    public function delete(string $id): array
    {
        $id = trim($id);
        if ($id === '') {
            return ['ok' => false, 'error' => 'Pick an automation'];
        }
        $store = $this->load();
        $store['automations'] = array_values(array_filter(
            $store['automations'],
            static fn (array $row): bool => ($row['id'] ?? '') !== $id
        ));
        if (!$this->write($store)) {
            return ['ok' => false, 'error' => 'Could not save'];
        }
        $state = $this->loadState();
        unset($state['held'][$id], $state['hold'][$id], $state['last_fire'][$id], $state['day_slot'][$id], $state['delayed'][$id], $state['then_error'][$id], $state['latched'][$id], $state['release'][$id], $state['resume'][$id]);
        $this->writeState($state);

        return ['ok' => true, 'automations' => $store['automations']];
    }

    /**
     * @return array<string, mixed>
     */
    public function setEnabled(string $id, bool $enabled): array
    {
        $id = trim($id);
        $store = $this->load();
        $found = false;
        foreach ($store['automations'] as $i => $row) {
            if (($row['id'] ?? '') === $id) {
                $store['automations'][$i]['enabled'] = $enabled;
                $found = true;
                break;
            }
        }
        if (!$found) {
            return ['ok' => false, 'error' => 'Unknown automation'];
        }
        if (!$this->write($store)) {
            return ['ok' => false, 'error' => 'Could not save'];
        }
        if (!$enabled) {
            $state = $this->loadState();
            unset($state['delayed'][$id], $state['latched'][$id], $state['release'][$id], $state['resume'][$id]);
            $this->writeState($state);
        }

        return ['ok' => true, 'automations' => $store['automations']];
    }

    /**
     * Run a saved automation now. Editing stays on the web panel.
     *
     * @return array<string, mixed>
     */
    public function runNow(string $id): array
    {
        $id = trim($id);
        if ($id === '') {
            return ['ok' => false, 'error' => 'Pick an automation'];
        }
        foreach ($this->load()['automations'] as $rule) {
            if (!is_array($rule) || (string) ($rule['id'] ?? '') !== $id) {
                continue;
            }
            if (empty($rule['enabled'])) {
                return ['ok' => false, 'error' => 'That automation is turned off'];
            }
            $actions = is_array($rule['actions'] ?? null) ? $rule['actions'] : [];
            if ($actions === []) {
                return ['ok' => false, 'error' => 'That automation has nothing to run'];
            }
            $result = $this->runActions($actions, [
                'via' => 'round',
                'name' => (string) ($rule['name'] ?? 'Automation'),
            ]);
            if (!($result['ok'] ?? false)) {
                return ['ok' => false, 'error' => (string) ($result['error'] ?? 'Automation failed')];
            }

            return ['ok' => true, 'id' => $id, 'name' => (string) ($rule['name'] ?? '')];
        }

        return ['ok' => false, 'error' => 'Unknown automation'];
    }

    /**
     * One evaluation pass. Pass $snapshot in tests; the sidecar omits it.
     *
     * @param list<array<string, mixed>>|null $snapshot
     * @return array{ok: bool, fired: list<string>, turned_off: list<string>, errors: list<string>}
     */
    public function tick(?array $snapshot = null, ?int $now = null): array
    {
        $now ??= time();
        $hub = new YarboHub($this->projectRoot);
        if (!$hub->enabled(YarboHub::MODULE_HOME)) {
            $state = $this->loadState();
            $state['clock'] = $now;
            $this->writeState($state);

            return ['ok' => true, 'fired' => [], 'turned_off' => [], 'errors' => []];
        }
        if ($this->commandHandler === null) {
            YarboMatterAgentClient::fromEnv()->ensureStarted();
        }
        $store = $this->load();
        $enabled = array_values(array_filter(
            $store['automations'],
            static fn (array $row): bool => !empty($row['enabled'])
        ));
        if ($enabled === []) {
            $state = $this->loadState();
            $state['delayed'] = [];
            $state['latched'] = [];
            $state['release'] = [];
            $state['clock'] = $now;
            $this->writeState($state);
            $this->applyAdaptiveLighting($now);

            return ['ok' => true, 'fired' => [], 'turned_off' => [], 'errors' => []];
        }
        $rows = $snapshot ?? $this->liveSnapshot();
        $curr = $this->indexSnapshot($rows);
        $state = $this->loadState();
        $prev = is_array($state['prev'] ?? null) ? $state['prev'] : [];
        $fired = [];
        $errors = [];
        $tzName = $this->timezoneName();
        try {
            $tz = new \DateTimeZone($tzName);
        } catch (\Exception) {
            $tz = new \DateTimeZone('UTC');
        }
        $local = (new \DateTimeImmutable('@' . $now))->setTimezone($tz);
        $today = $local->format('Y-m-d');
        $hm = $local->format('H:i');
        $dow = (int) $local->format('w');
        $coords = $this->resolveCoords();
        $enabledById = [];
        foreach ($enabled as $rule) {
            $enabledById[(string) $rule['id']] = $rule;
        }

        /** @var list<array{rule: array<string, mixed>, matched: list<int>}> $pendingFires */
        $pendingFires = [];
        foreach ($enabled as $rule) {
            $id = (string) $rule['id'];
            if ($this->buttonStopFired($rule, $prev, $curr)) {
                $offs = $this->offActions(is_array($rule['actions'] ?? null) ? $rule['actions'] : []);
                if ($offs !== []) {
                    $this->runActions($offs, [
                        'via' => 'automation',
                        'name' => (string) ($rule['name'] ?? ''),
                    ]);
                }
                unset($state['delayed'][$id], $state['latched'][$id]);
                $state['last_fire'][$id] = $now;
                continue;
            }
            $cooldown = (int) ($rule['cooldown_sec'] ?? 30);
            $lastFire = (int) (($state['last_fire'][$id] ?? 0));
            $inCooldown = $cooldown > 0 && $lastFire > 0 && ($now - $lastFire) < $cooldown;
            $eval = $this->evaluateTriggers($rule, $prev, $curr, $state, $now, $local, $today, $hm, $dow, $coords);
            $this->updateHeld($state, $id, $rule, $curr, $now);
            $conditionsOk = $this->conditionsPass($rule['conditions'] ?? [], $curr, $hm, $dow, $now, $local, $coords);
            $holdSec = (int) ($rule['hold_sec'] ?? 0);
            if ($holdSec > 0) {
                $armed = $this->whenLevelTrue($rule, $prev, $curr, $state, $now, $local, $today, $hm, $dow, $coords)
                    && $conditionsOk;
                $should = $this->holdShouldFire($state, $id, $armed, $holdSec, $now);
                $matched = $eval['matched'];
                if ($should && $matched === []) {
                    $matched = $this->currentlyTrueIndexes($rule, $prev, $curr, $state, $now, $local, $today, $hm, $dow, $coords);
                }
            } else {
                $should = $eval['should'] && $conditionsOk;
                $matched = $eval['matched'];
                $this->clearHold($state, $id);
            }
            if (!$should) {
                continue;
            }
            if ($inCooldown) {
                if ($this->offFollowJobs($rule, $now, $state) !== []) {
                    $this->queueOffAfter($state, $rule, $now);
                }
                continue;
            }
            if (!empty($rule['resume_previous']) && $this->followUpTargets($rule['actions'] ?? []) !== []) {
                $this->storeResumeSnapshot($state, $id, $rule['actions'] ?? []);
            } else {
                unset($state['resume'][$id]);
            }
            // Defer Then until every matching rule this tick is known — then
            // overlap their Matter commands instead of awaiting hallway before kitchen.
            $pendingFires[] = [
                'rule' => $rule,
                'matched' => is_array($matched) ? $matched : [],
            ];
        }
        if ($pendingFires !== []) {
            $bundle = [];
            $names = [];
            foreach ($pendingFires as $item) {
                $rule = $item['rule'];
                $id = (string) $rule['id'];
                $names[] = (string) ($rule['name'] ?? $id);
                foreach ($rule['actions'] ?? [] as $action) {
                    if (is_array($action)) {
                        $bundle[] = $action;
                    }
                }
            }
            $result = $this->runActions($bundle, [
                'via' => 'automation',
                'name' => implode(' + ', array_filter($names)),
            ]);
            $ok = (bool) ($result['ok'] ?? false);
            $err = (string) ($result['error'] ?? 'failed');
            if (!$ok) {
                $errors[] = $err;
            }
            foreach ($pendingFires as $item) {
                $rule = $item['rule'];
                $id = (string) $rule['id'];
                $matched = $item['matched'];
                $state['last_fire'][$id] = $now;
                $this->markHoldFired($state, $id);
                if (!$ok) {
                    if (!isset($state['then_error']) || !is_array($state['then_error'])) {
                        $state['then_error'] = [];
                    }
                    $state['then_error'][$id] = $err;
                } else {
                    unset($state['then_error'][$id]);
                    $fired[] = $id;
                    $this->markFiredSlots($state, $id, $rule, $matched, $today, $hm);
                    $this->markDurationFired($state, $id, $rule, $matched);
                    $curr = $this->applyActionSnapshot($curr, $rule['actions'] ?? []);
                    if (!empty($rule['off_when_false']) && $this->followUpActions($rule, $rule['actions'] ?? [], $state) !== []) {
                        $state['latched'][$id] = true;
                        unset($state['release'][$id]);
                    }
                }
                $this->queueOffAfter($state, $rule, $now);
            }
        }

        $released = $this->releaseWhenFalse($state, $enabled, $enabledById, $prev, $curr, $now, $local, $today, $hm, $dow, $coords, $errors);
        $turnedOff = array_values(array_unique(array_merge(
            $released,
            $this->flushDelayed($state, $now, $enabledById, $curr, $errors)
        )));
        $state['prev'] = $curr;
        $state['clock'] = $now;
        $state['last_result'] = [
            'at' => $now,
            'hm' => $hm,
            'timezone' => $tzName,
            'fired' => $fired,
            'errors' => $errors,
        ];
        $this->writeState($state);
        // Sensor-driven Then already occupies the Hue/Matter queue — skip the
        // adaptive pass this tick so hallway lights are not stuck behind CT
        // updates for the rest of the house.
        if ($fired === [] && $turnedOff === []) {
            $this->applyAdaptiveLighting($now);
        }

        return [
            'ok' => $errors === [],
            'fired' => $fired,
            'turned_off' => $turnedOff,
            'errors' => $errors,
            'hm' => $hm,
            'timezone' => $tzName,
        ];
    }

    /**
     * Follow Time of day on active scene members and Then lights that opted in.
     *
     * @return array{ok: bool, applied: list<string>, errors: list<string>}
     */
    public function applyAdaptiveLighting(?int $now = null): array
    {
        $now ??= time();
        $home = new YarboHome($this->projectRoot);
        $updates = $home->adaptiveUpdates($now);
        if ($updates === []) {
            return ['ok' => true, 'applied' => [], 'errors' => []];
        }
        if ($this->commandHandler === null) {
            YarboMatterAgentClient::fromEnv()->ensureStarted();
        }
        $applied = [];
        $errors = [];
        foreach ($updates as $row) {
            $kelvin = (int) $row['kelvin'];
            if ($this->commandHandler !== null) {
                $caps = $home->deviceControlCaps($row['id']);
                $payload = !empty($caps['color_ct'])
                    ? [
                        'id' => $row['id'],
                        'command' => 'color_temp',
                        'kelvin' => $kelvin,
                        'adaptive' => true,
                    ]
                    : [
                        'id' => $row['id'],
                        'command' => 'color',
                        'hex' => YarboHome::kelvinToHex($kelvin),
                        'adaptive' => true,
                    ];
                $result = ($this->commandHandler)($payload + [
                    'kind' => 'device',
                    'adaptive_tick' => true,
                ]);
            } else {
                $result = $home->commandAdaptiveColor($row['id'], $kelvin, true);
            }
            if ($result['ok'] ?? false) {
                $applied[$row['id']] = $kelvin;
            } else {
                $errors[] = (string) ($result['error'] ?? 'failed');
            }
        }
        $home->rememberAdaptiveApplied($applied, $now);

        return ['ok' => $errors === [], 'applied' => array_keys($applied), 'errors' => $errors];
    }

    public function refreshUnifiIfDue(int $now, int $everySec = 5): void
    {
        $hub = new YarboHub($this->projectRoot);
        if (!$hub->enabled(YarboHub::MODULE_UNIFI)) {
            return;
        }
        $state = $this->loadState();
        $unifi = new YarboUnifi($this->projectRoot);
        $unifi->kickProtectEventsSubscriber();
        $errors = [];
        $sensorsAt = (int) ($state['sensors_at'] ?? 0);
        $doorsAt = (int) ($state['doors_at'] ?? 0);
        $lightsAt = (int) ($state['lights_at'] ?? 0);
        if ($sensorsAt <= 0 || ($now - $sensorsAt) >= 2) {
            try {
                $unifi->refreshProtectSensorsNow(1.5);
                $state['sensors_at'] = $now;
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
        if ($doorsAt <= 0 || ($now - $doorsAt) >= $everySec) {
            try {
                $unifi->refreshAccessDoorsNow(1.5);
                $state['doors_at'] = $now;
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
        if ($lightsAt <= 0 || ($now - $lightsAt) >= 15) {
            try {
                $unifi->refreshProtectLightsNow(1.5);
                $state['lights_at'] = $now;
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
        $state['unifi_at'] = $now;
        $state['unifi_error'] = $errors !== [] ? $errors[0] : '';
        // Night hours: nudge the Vestaboard watcher as soon as the open set changes
        // so the Note does not wait for the next idle sleep.
        try {
            $vb = new YarboVestaboard($this->projectRoot);
            if ($vb->isNightHours()) {
                $ids = [];
                foreach ($vb->nightOpenContacts(false) as $row) {
                    $id = trim((string) ($row['id'] ?? ''));
                    if ($id !== '') {
                        $ids[] = $id;
                    }
                }
                sort($ids);
                $openKey = implode('|', $ids);
                $prevKey = (string) ($state['night_open_key'] ?? '');
                $state['night_open_key'] = $openKey;
                if ($openKey !== $prevKey) {
                    $vb->requestTickNudge();
                }
            }
        } catch (\Throwable) {
            // UniFi / Vestaboard optional for this nudge.
        }
        $this->writeState($state);
    }

    public function runnerNudgePath(): string
    {
        return rtrim($this->projectRoot, '/') . '/data/home-automations.nudge';
    }

    /** Soft wake from status.php when Powerwall cache looks dead — no Tesla call in the request. */
    public function requestRunnerNudge(): void
    {
        $dir = rtrim($this->projectRoot, '/') . '/data';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        @file_put_contents($this->runnerNudgePath(), (string) time() . "\n", LOCK_EX);
    }

    public function consumeRunnerNudge(): bool
    {
        $path = $this->runnerNudgePath();
        if (!is_file($path)) {
            return false;
        }
        @unlink($path);

        return true;
    }

    /** Clear the Powerwall due stamp so the next refreshPowerwallIfDue runs immediately. */
    public function forcePowerwallDue(): void
    {
        $state = $this->loadState();
        $state['powerwall_at'] = 0;
        $state['powerwall_ok'] = false;
        $this->writeState($state);
    }

    public function refreshPowerwallIfDue(int $now, int $everySec = 12): void
    {
        $hub = new YarboHub($this->projectRoot);
        if (!$hub->enabled(YarboHub::MODULE_POWERWALL)) {
            return;
        }
        $state = $this->loadState();
        $at = (int) ($state['powerwall_at'] ?? 0);
        $lastOk = !empty($state['powerwall_ok']);
        // After a failed fetch, retry sooner than the normal 12s cadence (45s backoff).
        $interval = $lastOk || $at === 0 ? $everySec : 45;
        if ($at > 0 && ($now - $at) < $interval) {
            return;
        }
        $ok = false;
        try {
            $ok = (new YarboPowerwall($this->projectRoot))->refreshIfStale();
        } catch (\Throwable) {
            $ok = false;
        }
        $state['powerwall_at'] = $now;
        $state['powerwall_ok'] = $ok;
        $this->writeState($state);
    }

    /**
     * Light Hisense MQTT poll so the MAC stays fresh while the set still answers.
     * Runs even when no automations are enabled. Does not send Wake-on-LAN.
     */
    public function refreshHisenseIfDue(int $now, int $everySec = YarboHisense::KEEPALIVE_S): void
    {
        $hub = new YarboHub($this->projectRoot);
        if (!$hub->enabled(YarboHub::MODULE_HOME)) {
            return;
        }
        $state = $this->loadState();
        $at = (int) ($state['hisense_at'] ?? 0);
        if ($at > 0 && ($now - $at) < $everySec) {
            return;
        }
        try {
            (new YarboHisense($this->projectRoot))->keepAlive($everySec);
        } catch (\Throwable) {
        }
        $state['hisense_at'] = $now;
        $this->writeState($state);
    }

    /**
     * Cached Yarbo error flag. MQTT stays off the 1 Hz tick.
     */
    public function refreshYarboIfDue(int $now, int $everySec = 5): void
    {
        $hub = new YarboHub($this->projectRoot);
        if (!$hub->enabled(YarboHub::MODULE_YARBO)) {
            return;
        }
        $state = $this->loadState();
        $at = (int) ($state['yarbo_at'] ?? 0);
        if ($at > 0 && ($now - $at) < $everySec) {
            return;
        }
        try {
            $result = YarboMqttAgentClient::fromEnv()->telemetry(2.0, false);
            $raw = is_array($result['raw'] ?? null) ? $result['raw'] : [];
            $online = !empty($result['ok']) && $raw !== [];
            $rainSens = (new YarboRainSettings($this->projectRoot . '/data'))->sensitivity();
            $parsed = $online ? YarboTelemetry::parse($raw, null, $rainSens) : [];
            $this->writeYarboCache([
                'online' => $online,
                'error_code' => $parsed['error_code'] ?? 0,
                'power_fault' => $parsed['power_fault'] ?? 0,
                'rain_detected' => !empty($parsed['rain_detected']),
                'planning_paused' => !empty($parsed['planning_paused']),
                'returning_to_dock' => !empty($parsed['returning_to_dock']),
                'name' => trim((string) ($parsed['mqtt_robot_name'] ?? $parsed['robot_name'] ?? '')) ?: 'Yarbo',
            ]);
        } catch (\Throwable) {
        }
        $state['yarbo_at'] = $now;
        $this->writeState($state);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function liveSnapshot(): array
    {
        try {
            (new YarboHisense($this->projectRoot))->refreshStale(15);
        } catch (\Throwable) {
        }
        $rows = (new YarboHome($this->projectRoot))->automationDevices();
        $pw = $this->powerwallLiveRow();
        if ($pw !== null) {
            $rows[] = $pw;
        }
        $yarbo = $this->yarboLiveRow();
        if ($yarbo !== null) {
            $rows[] = $yarbo;
        }
        $lymow = $this->lymowLiveRow();
        if ($lymow !== null) {
            $rows[] = $lymow;
        }
        $night = $this->vestaboardNightLiveRow();
        if ($night !== null) {
            $rows[] = $night;
        }

        return $rows;
    }

    /**
     * Aggregate night-hours open alert for When / Only-if.
     * Null when Night hours is not enabled — existing rules stay dormant.
     *
     * @return array<string, mixed>|null
     */
    public function vestaboardNightLiveRow(): ?array
    {
        try {
            $vb = new YarboVestaboard($this->projectRoot);
            $config = $vb->load();
        } catch (\Throwable) {
            return null;
        }
        if (empty($config['night_hours_enabled'])) {
            return null;
        }
        $open = false;
        $openKey = '';
        if ($vb->isNightHours()) {
            $opens = $vb->nightOpenContacts(false);
            $ids = [];
            foreach ($opens as $row) {
                $id = trim((string) ($row['id'] ?? ''));
                if ($id !== '') {
                    $ids[] = $id;
                }
            }
            sort($ids);
            $openKey = implode('|', $ids);
            $open = $ids !== [];
        }

        return [
            'id' => self::VESTABOARD_NIGHT_ID,
            'kind' => 'vestaboard_night',
            'name' => 'Night door/window',
            'open' => $open,
            'open_key' => $openKey,
        ];
    }

    /**
     * Cached Powerwall numbers for When / Only-if. Does not call Tesla.
     *
     * @return array<string, mixed>|null
     */
    public function powerwallLiveRow(): ?array
    {
        $hub = new YarboHub($this->projectRoot);
        if (!$hub->enabled(YarboHub::MODULE_POWERWALL)) {
            return null;
        }

        return self::powerwallSnapshotRow(
            (new YarboPowerwall($this->projectRoot))->dashboardPayload(false)
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    public static function powerwallSnapshotRow(array $data): ?array
    {
        $battery = isset($data['battery_percent']) && is_numeric($data['battery_percent'])
            ? (float) $data['battery_percent']
            : null;
        $solar = isset($data['solar_w']) && is_numeric($data['solar_w']) ? (float) $data['solar_w'] : null;
        $load = isset($data['load_w']) && is_numeric($data['load_w']) ? (float) $data['load_w'] : null;
        $grid = isset($data['grid_w']) && is_numeric($data['grid_w']) ? (float) $data['grid_w'] : null;
        if ($battery === null && $solar === null && $load === null && $grid === null) {
            return null;
        }

        return [
            'id' => self::POWERWALL_ID,
            'kind' => 'powerwall',
            'name' => 'Powerwall',
            'battery' => $battery,
            'export' => $grid === null ? null : ($grid < 0 ? abs($grid) : 0.0),
            'solar' => $solar,
            'load' => $load,
        ];
    }

    /**
     * Cached Yarbo error for When / Only-if. Does not call MQTT.
     *
     * @return array<string, mixed>|null
     */
    public function yarboLiveRow(): ?array
    {
        $hub = new YarboHub($this->projectRoot);
        if (!$hub->enabled(YarboHub::MODULE_YARBO)) {
            return null;
        }

        return self::yarboSnapshotRow($this->readYarboCache());
    }

    /**
     * Cached Lymow error. dashboardPayload() only reads disk.
     *
     * @return array<string, mixed>|null
     */
    public function lymowLiveRow(): ?array
    {
        $hub = new YarboHub($this->projectRoot);
        if (!$hub->enabled(YarboHub::MODULE_LYMOW)) {
            return null;
        }

        return self::lymowSnapshotRow(
            (new YarboLymow($this->projectRoot))->dashboardPayload()
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function yarboSnapshotRow(array $data): array
    {
        $name = trim((string) ($data['name'] ?? $data['robot_name'] ?? $data['mqtt_robot_name'] ?? ''));
        if ($name === '') {
            $name = 'Yarbo';
        }

        return [
            'id' => self::YARBO_ID,
            'kind' => 'robot',
            'name' => $name,
            'error' => self::yarboErrorFromData($data),
            'rain' => self::yarboRainFromData($data),
            'plan_hold' => self::yarboPlanHoldFromData($data),
            'heading_home' => self::yarboHeadingHomeFromData($data),
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function lymowSnapshotRow(array $data): array
    {
        $name = trim((string) ($data['name'] ?? $data['page_name'] ?? $data['display_name'] ?? $data['device_name'] ?? ''));
        if ($name === '') {
            $name = 'Lymow';
        }

        return [
            'id' => self::LYMOW_ID,
            'kind' => 'robot',
            'name' => $name,
            'error' => self::lymowErrorFromData($data),
            'plan_hold' => self::lymowPlanHoldFromData($data),
            'heading_home' => self::lymowHeadingHomeFromData($data),
        ];
    }

    /**
     * Online and (error_code ≠ 0 or power_fault > 0) — same as Paper yarbo_error.
     *
     * @param array<string, mixed> $data
     */
    public static function yarboErrorFromData(array $data): bool
    {
        if (array_key_exists('error', $data) && is_bool($data['error'])) {
            return $data['error'];
        }
        $online = self::truthy($data['online'] ?? $data['yarbo_ok'] ?? false);
        $errorCode = (int) ($data['error_code'] ?? 0);
        $powerFault = (int) ($data['power_fault'] ?? 0);

        return $online && ($errorCode !== 0 || $powerFault > 0);
    }

    /**
     * Same rain_detected flag as Status / Vestaboard (sensor vs Settings threshold).
     *
     * @param array<string, mixed> $data
     */
    public static function yarboRainFromData(array $data): bool
    {
        if (array_key_exists('rain', $data) && is_bool($data['rain'])) {
            return $data['rain'];
        }

        return self::truthy($data['rain_detected'] ?? false);
    }

    /**
     * Same planning_paused flag as Vestaboard PLAN HOLD (yellow flaps).
     *
     * @param array<string, mixed> $data
     */
    public static function yarboPlanHoldFromData(array $data): bool
    {
        if (array_key_exists('plan_hold', $data) && is_bool($data['plan_hold'])) {
            return $data['plan_hold'];
        }

        return self::truthy($data['planning_paused'] ?? false);
    }

    /**
     * Same returning_to_dock flag as Vestaboard HEADING HOME / DOCKING.
     *
     * @param array<string, mixed> $data
     */
    public static function yarboHeadingHomeFromData(array $data): bool
    {
        if (array_key_exists('heading_home', $data) && is_bool($data['heading_home'])) {
            return $data['heading_home'];
        }

        return self::truthy($data['returning_to_dock'] ?? false);
    }

    /**
     * Same as Vestaboard Lymow PLAN HOLD: work_status PAUSE (3).
     *
     * @param array<string, mixed> $data
     */
    public static function lymowPlanHoldFromData(array $data): bool
    {
        if (array_key_exists('plan_hold', $data) && is_bool($data['plan_hold'])) {
            return $data['plan_hold'];
        }
        $work = isset($data['work_status']) && is_numeric($data['work_status'])
            ? (int) $data['work_status']
            : null;

        return $work === 3;
    }

    /**
     * Same as Vestaboard Lymow HEADING HOME: docking / pause-docking / Returning, not on pad charge.
     *
     * @param array<string, mixed> $data
     */
    public static function lymowHeadingHomeFromData(array $data): bool
    {
        if (array_key_exists('heading_home', $data) && is_bool($data['heading_home'])) {
            return $data['heading_home'];
        }
        $label = (string) ($data['charging_label'] ?? '');
        $charging = $label === 'Yes';
        if ($charging) {
            return false;
        }
        $returning = $label === 'Returning';
        $work = isset($data['work_status']) && is_numeric($data['work_status'])
            ? (int) $data['work_status']
            : null;

        return $returning || in_array($work, [4, 10], true);
    }

    /**
     * Shared gate for Plans / PaperMono / Automations Start plan.
     * Prefers live MQTT telemetry; falls back to the automations rain cache.
     *
     * @return string|null Error when start should be refused, else null
     */
    public static function startPlanRainBlockMessage(string $projectRoot, ?YarboMqttAgentClient $agent = null): ?string
    {
        $msg = 'Yarbo rain detected — start plan blocked';
        if ($agent !== null) {
            try {
                $tel = $agent->telemetry(2.0, false);
                $raw = is_array($tel['raw'] ?? null) ? $tel['raw'] : [];
                if ($raw !== []) {
                    $rainSens = (new YarboRainSettings($projectRoot . '/data'))->sensitivity();
                    $parsed = YarboTelemetry::parse($raw, null, $rainSens);
                    if (self::yarboRainFromData($parsed)) {
                        return $msg;
                    }

                    return null;
                }
            } catch (\Throwable) {
                // Fall through to disk cache.
            }
        }
        $live = (new self($projectRoot))->yarboLiveRow();
        if ($live !== null && !empty($live['rain'])) {
            return $msg;
        }

        return null;
    }

    /**
     * Live robot_state / work_status in {7, 13} (E77 keeps work_status MOWING).
     *
     * @param array<string, mixed> $data
     */
    public static function lymowErrorFromData(array $data): bool
    {
        return YarboLymow::hasError($data);
    }

    public function yarboCachePath(): string
    {
        return $this->projectRoot . '/data/yarbo-auto-cache.json';
    }

    /**
     * @return array<string, mixed>
     */
    private function readYarboCache(): array
    {
        if (!is_file($this->yarboCachePath())) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($this->yarboCachePath()), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function writeYarboCache(array $data): void
    {
        $dir = dirname($this->yarboCachePath());
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            file_put_contents($this->yarboCachePath(), $json . "\n", LOCK_EX);
        }
    }

    private static function truthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return $value != 0;
        }
        $text = strtolower(trim((string) $value));

        return in_array($text, ['1', 'true', 'yes', 'on'], true);
    }

    public static function normalizeHoldSec(mixed $raw): int
    {
        $sec = (int) $raw;
        if ($sec <= 0) {
            return 0;
        }
        $sec = (int) (round($sec / 60) * 60);
        if ($sec < self::HOLD_MIN_SEC) {
            $sec = self::HOLD_MIN_SEC;
        }
        if ($sec > self::HOLD_MAX_SEC) {
            $sec = self::HOLD_MAX_SEC;
        }

        return $sec;
    }

    public static function thresholdUnit(string $metric): string
    {
        return match ($metric) {
            'humidity', 'battery' => '%',
            'export', 'solar', 'load', 'power' => 'W',
            'voltage' => 'V',
            'current' => 'A',
            default => '°',
        };
    }

    public static function powerwallMetricLabel(string $metric): string
    {
        return match ($metric) {
            'battery' => 'Battery',
            'export' => 'Export',
            'solar' => 'Solar',
            'load' => 'Load',
            default => $metric,
        };
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    private function normalizeThreshold(array $row): ?array
    {
        $id = trim((string) ($row['id'] ?? ''));
        $metric = strtolower(trim((string) ($row['metric'] ?? 'temperature')));
        if ($metric === 'power_w' || $metric === 'watts') {
            $metric = 'power';
        }
        if ($metric === 'voltage_v') {
            $metric = 'voltage';
        }
        if ($metric === 'current_a' || $metric === 'amps') {
            $metric = 'current';
        }
        if ($id === self::POWERWALL_ID) {
            if (!in_array($metric, self::POWERWALL_METRICS, true)) {
                $metric = 'battery';
            }
        } elseif (!in_array($metric, ['temperature', 'humidity', 'power', 'voltage', 'current'], true)) {
            $metric = 'temperature';
        }
        $op = strtolower(trim((string) ($row['op'] ?? 'above')));
        if ($op !== 'above' && $op !== 'below') {
            $op = 'above';
        }
        if ($id === '' || !is_numeric($row['value'] ?? null)) {
            return null;
        }

        return [
            'type' => 'threshold',
            'id' => $id,
            'metric' => $metric,
            'op' => $op,
            'value' => (float) $row['value'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    private function normalizeRobot(array $row): ?array
    {
        $id = strtolower(trim((string) ($row['id'] ?? '')));
        if ($id !== self::YARBO_ID && $id !== self::LYMOW_ID) {
            return null;
        }
        $event = strtolower(trim((string) ($row['event'] ?? $row['state'] ?? 'error')));
        if (in_array($event, self::YARBO_RAIN_EVENTS, true) && $id !== self::YARBO_ID) {
            $event = 'error';
        }
        if (!in_array($event, self::ROBOT_EVENTS, true)) {
            $event = 'error';
        }

        return ['type' => 'robot', 'id' => $id, 'event' => $event];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    private function normalizeVestaboardNight(array $row): ?array
    {
        $event = strtolower(trim((string) ($row['event'] ?? $row['state'] ?? 'open')));
        if (!in_array($event, self::VESTABOARD_NIGHT_EVENTS, true)) {
            $event = 'open';
        }

        return ['type' => 'vestaboard_night', 'event' => $event];
    }

    /**
     * Rising edge: night open alert becomes active (Vestaboard displaying open).
     *
     * @param array<string, mixed> $trigger
     * @param array<string, array<string, mixed>> $prev
     * @param array<string, array<string, mixed>> $curr
     */
    private function vestaboardNightEdgeFired(array $trigger, array $prev, array $curr): bool
    {
        $id = self::VESTABOARD_NIGHT_ID;
        if (!isset($prev[$id]) || !isset($curr[$id])) {
            return false;
        }
        $event = (string) ($trigger['event'] ?? 'open');
        if ($event !== 'open') {
            return false;
        }
        $was = !empty($prev[$id]['open']);
        $is = !empty($curr[$id]['open']);

        return !$was && $is;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, array<string, mixed>> $curr
     */
    private function vestaboardNightCurrentlyTrue(array $row, array $curr): bool
    {
        $id = self::VESTABOARD_NIGHT_ID;
        $snap = $curr[$id] ?? null;
        if ($snap === null) {
            return false;
        }
        $event = (string) ($row['event'] ?? $row['state'] ?? 'open');

        return $event === 'open' && !empty($snap['open']);
    }

    /**
     * @param array<string, mixed> $trigger
     * @param array<string, array<string, mixed>> $rows
     */
    private function thresholdValue(array $trigger, array $rows): ?float
    {
        $id = (string) ($trigger['id'] ?? '');
        $metric = (string) ($trigger['metric'] ?? 'temperature');
        $val = $rows[$id][$metric] ?? null;
        if (!is_float($val) && !is_int($val)) {
            return null;
        }

        return (float) $val;
    }

    /**
     * Powerwall metrics use >= / <= so a battery sitting at 80% still matches "above 50".
     *
     * @param array<string, mixed> $trigger
     */
    private function thresholdCompare(array $trigger, float $curr): bool
    {
        $op = (string) ($trigger['op'] ?? 'above');
        $value = (float) ($trigger['value'] ?? 0);
        $metric = (string) ($trigger['metric'] ?? '');
        $inclusive = in_array($metric, self::POWERWALL_METRICS, true)
            || in_array($metric, ['power', 'voltage', 'current'], true);
        if ($op === 'below') {
            return $inclusive ? $curr <= $value : $curr < $value;
        }

        return $inclusive ? $curr >= $value : $curr > $value;
    }

    /**
     * Rising edge: error becomes true, or OK when error clears.
     *
     * @param array<string, mixed> $trigger
     * @param array<string, array<string, mixed>> $prev
     * @param array<string, array<string, mixed>> $curr
     */
    private function robotEdgeFired(array $trigger, array $prev, array $curr): bool
    {
        $id = (string) ($trigger['id'] ?? '');
        if (!isset($prev[$id]) || !isset($curr[$id])) {
            return false;
        }
        $event = (string) ($trigger['event'] ?? 'error');
        if (in_array($event, self::YARBO_RAIN_EVENTS, true)) {
            $was = !empty($prev[$id]['rain']);
            $is = !empty($curr[$id]['rain']);

            return $event === 'dry' ? ($was && !$is) : (!$was && $is);
        }
        if (in_array($event, self::ROBOT_PLAN_HOLD_EVENTS, true)) {
            $was = !empty($prev[$id]['plan_hold']);
            $is = !empty($curr[$id]['plan_hold']);

            return $event === 'plan_resume' ? ($was && !$is) : (!$was && $is);
        }
        if (in_array($event, self::ROBOT_HEADING_HOME_EVENTS, true)) {
            $was = !empty($prev[$id]['heading_home']);
            $is = !empty($curr[$id]['heading_home']);

            return !$was && $is;
        }
        $was = !empty($prev[$id]['error']);
        $is = !empty($curr[$id]['error']);
        if ($event === 'ok') {
            return $was && !$is;
        }

        return !$was && $is;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, array<string, mixed>> $curr
     */
    private function robotCurrentlyTrue(array $row, array $curr): bool
    {
        $id = (string) ($row['id'] ?? '');
        $snap = $curr[$id] ?? null;
        if ($snap === null) {
            return false;
        }
        $event = (string) ($row['event'] ?? $row['state'] ?? 'error');
        if (in_array($event, self::YARBO_RAIN_EVENTS, true)) {
            if (!array_key_exists('rain', $snap) || $snap['rain'] === null) {
                return false;
            }
            $is = !empty($snap['rain']);

            return $event === 'dry' ? !$is : $is;
        }
        if (in_array($event, self::ROBOT_PLAN_HOLD_EVENTS, true)) {
            if (!array_key_exists('plan_hold', $snap) || $snap['plan_hold'] === null) {
                return false;
            }
            $is = !empty($snap['plan_hold']);

            return $event === 'plan_resume' ? !$is : $is;
        }
        if (in_array($event, self::ROBOT_HEADING_HOME_EVENTS, true)) {
            if (!array_key_exists('heading_home', $snap) || $snap['heading_home'] === null) {
                return false;
            }

            return !empty($snap['heading_home']);
        }
        if (!array_key_exists('error', $snap) || $snap['error'] === null) {
            return false;
        }
        $is = !empty($snap['error']);
        if ($event === 'ok') {
            return !$is;
        }

        return $is;
    }

    /**
     * @param array<string, mixed> $rule
     * @param array<string, array<string, mixed>> $prev
     * @param array<string, array<string, mixed>> $curr
     * @param array<string, mixed> $state
     * @param array{latitude: ?float, longitude: ?float, source: ?string} $coords
     */
    private function whenLevelTrue(
        array $rule,
        array $prev,
        array $curr,
        array $state,
        int $now,
        \DateTimeImmutable $local,
        string $today,
        string $hm,
        int $dow,
        array $coords
    ): bool {
        $indexes = $this->currentlyTrueIndexes($rule, $prev, $curr, $state, $now, $local, $today, $hm, $dow, $coords);
        if ($indexes === []) {
            return false;
        }
        if (self::whenMatch($rule) === 'all') {
            return count($indexes) === count(self::triggersOf($rule));
        }

        return true;
    }

    /**
     * @param array<string, mixed> $rule
     * @param array<string, array<string, mixed>> $prev
     * @param array<string, array<string, mixed>> $curr
     * @param array<string, mixed> $state
     * @param array{latitude: ?float, longitude: ?float, source: ?string} $coords
     * @return list<int>
     */
    private function currentlyTrueIndexes(
        array $rule,
        array $prev,
        array $curr,
        array $state,
        int $now,
        \DateTimeImmutable $local,
        string $today,
        string $hm,
        int $dow,
        array $coords
    ): array {
        $id = (string) ($rule['id'] ?? '');
        $matched = [];
        foreach (self::triggersOf($rule) as $i => $trigger) {
            if ($this->triggerCurrentlyTrue($trigger, $id, $i, $prev, $curr, $state, $now, $local, $today, $hm, $dow, $coords)) {
                $matched[] = $i;
            }
        }

        return $matched;
    }

    /**
     * Stay-true delay: When (and Only if) must remain true for hold_sec, then fire once.
     *
     * @param array<string, mixed> $state
     */
    private function holdShouldFire(array &$state, string $id, bool $armed, int $holdSec, int $now): bool
    {
        if ($id === '' || $holdSec <= 0) {
            $this->clearHold($state, $id);

            return false;
        }
        if (!$armed) {
            $this->clearHold($state, $id);

            return false;
        }
        if (!isset($state['hold']) || !is_array($state['hold'])) {
            $state['hold'] = [];
        }
        $row = is_array($state['hold'][$id] ?? null) ? $state['hold'][$id] : [];
        $since = (int) ($row['since'] ?? 0);
        if ($since <= 0) {
            $state['hold'][$id] = ['since' => $now, 'fired' => false];

            return false;
        }
        if (!empty($row['fired'])) {
            return false;
        }

        return ($now - $since) >= $holdSec;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function markHoldFired(array &$state, string $id): void
    {
        if ($id === '' || !isset($state['hold'][$id]) || !is_array($state['hold'][$id])) {
            return;
        }
        $state['hold'][$id]['fired'] = true;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function clearHold(array &$state, string $id): void
    {
        if ($id !== '') {
            unset($state['hold'][$id]);
        }
    }

    /**
     * @param array<string, mixed> $rule
     */
    public static function sentence(array $rule, array $names = []): string
    {
        $when = self::whenJoinPhrase($rule, $names);
        $thenParts = [];
        foreach (is_array($rule['actions'] ?? null) ? $rule['actions'] : [] as $action) {
            if (!is_array($action)) {
                continue;
            }
            $thenParts[] = self::thenPhrase($action, $names);
        }
        $then = $thenParts !== [] ? implode(', ', $thenParts) : '…';
        $hold = (int) ($rule['hold_sec'] ?? 0);
        $text = $hold > 0
            ? $when . ' (wait ' . self::formatDuration($hold) . ') → ' . $then
            : $when . ' → ' . $then;
        $actionOff = false;
        foreach (is_array($rule['actions'] ?? null) ? $rule['actions'] : [] as $action) {
            if (is_array($action) && (int) ($action['off_after_sec'] ?? 0) > 0) {
                $actionOff = true;
                break;
            }
        }
        $offAfter = (int) ($rule['off_after_sec'] ?? 0);
        $offAtSun = self::normalizeOffAtSun($rule['off_at_sun'] ?? null);
        $resume = !empty($rule['resume_previous']);
        if ($resume && !empty($rule['off_when_false'])) {
            $text .= ', then resume previous state when no longer true';
        } elseif ($resume && $offAtSun !== null) {
            $text .= ', resume previous state at ' . $offAtSun['event'];
            if (($offAtSun['offset_min'] ?? 0) !== 0) {
                $mins = (int) $offAtSun['offset_min'];
                $text .= ($mins > 0 ? ' +' : ' ') . $mins . ' min';
            }
        } elseif ($resume && !$actionOff && $offAfter > 0) {
            $text .= ', resume previous state after ' . self::formatDuration($offAfter);
        } elseif (!empty($rule['off_when_false'])) {
            $text .= ', then off when no longer true';
        } elseif ($offAtSun !== null) {
            $text .= ', off at ' . $offAtSun['event'];
            if (($offAtSun['offset_min'] ?? 0) !== 0) {
                $mins = (int) $offAtSun['offset_min'];
                $text .= ($mins > 0 ? ' +' : ' ') . $mins . ' min';
            }
        } elseif (!$actionOff && $offAfter > 0) {
            $text .= ', off after ' . self::formatDuration($offAfter);
        }

        return $text;
    }

    /**
     * True when the name is the generated sentence (or empty), so an edit can rename it.
     *
     * @param array<string, mixed> $rule
     * @param array<string, string> $names
     */
    public static function nameLooksGenerated(?string $name, array $rule, array $names = []): bool
    {
        $name = YarboHub::normalizeDisplayName((string) $name, 64);
        if ($name === '' || $name === 'Automation') {
            return true;
        }
        $sentence = YarboHub::normalizeDisplayName(self::sentence($rule, $names), 64);
        if ($name === $sentence) {
            return true;
        }

        return strlen($name) >= 64 && str_starts_with($sentence, $name);
    }

    /**
     * @param array<string, mixed> $rule
     * @param array<string, string> $names
     */
    public static function whenJoinPhrase(array $rule, array $names = []): string
    {
        $parts = [];
        foreach (self::triggersOf($rule) as $trigger) {
            $parts[] = self::whenPhrase($trigger, $names);
        }
        if ($parts === []) {
            return 'When';
        }
        $join = self::whenMatch($rule) === 'all' ? ' and ' : ' or ';

        return implode($join, $parts);
    }

    /**
     * @param array<string, mixed> $rule
     * @return list<array<string, mixed>>
     */
    public static function triggersOf(array $rule): array
    {
        $out = [];
        foreach (is_array($rule['triggers'] ?? null) ? $rule['triggers'] : [] as $row) {
            if (is_array($row)) {
                $out[] = $row;
            }
        }
        if ($out === [] && is_array($rule['trigger'] ?? null)) {
            $out[] = $rule['trigger'];
        }

        return $out;
    }

    public static function whenMatch(array $rule): string
    {
        return strtolower(trim((string) ($rule['when_match'] ?? 'any'))) === 'all' ? 'all' : 'any';
    }

    /**
     * @param array<string, mixed>|null $trigger
     * @param array<string, string> $names
     */
    public static function whenPhrase(?array $trigger, array $names = []): string
    {
        if (!is_array($trigger)) {
            return 'When';
        }
        $type = (string) ($trigger['type'] ?? '');
        if ($type === 'time') {
            $at = (string) ($trigger['at'] ?? '');

            return $at !== '' ? 'At ' . $at : 'At a time';
        }
        if ($type === 'sun') {
            $event = (string) ($trigger['event'] ?? 'sunset');
            $offset = (int) ($trigger['offset_min'] ?? 0);
            $label = $event === 'sunrise' ? 'Sunrise' : 'Sunset';
            if ($offset === 0) {
                return $label;
            }
            $abs = abs($offset);

            return $label . ' ' . ($offset < 0 ? '-' : '+') . $abs . ' min';
        }
        if ($type === 'threshold') {
            $id = (string) ($trigger['id'] ?? '');
            $name = $id === self::POWERWALL_ID
                ? 'Powerwall'
                : ($names[$id] ?? 'Sensor');
            $metric = (string) ($trigger['metric'] ?? 'temperature');
            $op = (string) ($trigger['op'] ?? 'above');
            $value = $trigger['value'] ?? '';
            $unit = self::thresholdUnit($metric);
            $metricLabel = $id === self::POWERWALL_ID
                ? self::powerwallMetricLabel($metric)
                : match ($metric) {
                    'power' => 'watts',
                    'voltage' => 'volts',
                    'current' => 'amps',
                    default => $metric,
                };

            return $name . ' ' . $metricLabel . ' ' . $op . ' ' . $value . $unit;
        }
        if ($type === 'robot') {
            $id = (string) ($trigger['id'] ?? '');
            $name = $names[$id] ?? ($id === self::LYMOW_ID ? 'Lymow' : 'Yarbo');
            $event = (string) ($trigger['event'] ?? 'error');
            $label = match ($event) {
                'ok' => 'OK',
                'rain' => 'Rain',
                'dry' => 'Dry',
                'plan_hold' => 'Plan hold',
                'plan_resume' => 'Plan resume',
                'heading_home' => 'Heading home',
                default => 'Error',
            };

            return $name . ' ' . $label;
        }
        if ($type === 'vestaboard_night') {
            return 'Night door/window open';
        }
        $name = $names[(string) ($trigger['id'] ?? '')] ?? 'Device';
        $event = (string) ($trigger['event'] ?? 'turns_on');
        $for = (int) ($trigger['for_sec'] ?? 0);
        $labels = [
            'turns_on' => 'turns on',
            'turns_off' => 'turns off',
            'opens' => 'opens',
            'closes' => 'closes',
            'motion' => 'motion',
            'person' => 'person detected',
            'vehicle' => 'vehicle detected',
            'animal' => 'animal detected',
            'package' => 'package detected',
            'line_crossing' => 'line crossing',
            'stays_on' => 'on',
            'stays_off' => 'off',
            'stays_open' => 'open',
            'stays_closed' => 'closed',
            'no_motion' => 'no motion',
            'press' => 'pressed',
            'double' => 'double pressed',
            'hold' => 'held',
        ];
        $phrase = $labels[$event] ?? $event;
        if ($event === 'motion' && preg_match('/motion$/i', trim($name))) {
            $phrase = '';
        }
        if (in_array($event, self::DURATION_EVENTS, true) && $for > 0) {
            return $phrase === '' ? $name . ' ' . self::formatDuration($for) : ($name . ' ' . $phrase . ' ' . self::formatDuration($for));
        }

        $text = $phrase === '' ? $name : ($name . ' ' . $phrase);
        $stop = strtolower(trim((string) ($trigger['stop_event'] ?? '')));
        if (in_array($event, self::BUTTON_EVENTS, true) && in_array($stop, self::BUTTON_EVENTS, true) && $stop !== $event) {
            $text .= ', ' . ($labels[$stop] ?? $stop) . ' turns it off';
        }

        return $text;
    }

    /**
     * @param array<string, mixed> $action
     * @param array<string, string> $names
     */
    public static function thenPhrase(array $action, array $names = []): string
    {
        if (($action['kind'] ?? '') === 'yarbo') {
            $cmd = (string) ($action['command'] ?? '');
            $text = match ($cmd) {
                'start_plan' => 'Start ' . (trim((string) ($action['plan_name'] ?? '')) !== ''
                    ? (string) $action['plan_name']
                    : 'plan'),
                'return_to_dock' => 'Dock',
                'stop' => 'Stop',
                default => 'Yarbo',
            };
        } elseif (($action['kind'] ?? '') === 'lymow') {
            $cmd = (string) ($action['command'] ?? '');
            if ($cmd === 'start') {
                $names = [];
                foreach (is_array($action['zone_names'] ?? null) ? $action['zone_names'] : [] as $label) {
                    $label = trim((string) $label);
                    if ($label !== '') {
                        $names[] = $label;
                    }
                }
                if ($names === [] && is_array($action['zones'] ?? null)) {
                    foreach ($action['zones'] as $zid) {
                        $zid = trim((string) $zid);
                        if ($zid !== '') {
                            $names[] = $zid;
                        }
                    }
                }
                $text = $names === []
                    ? 'Lymow Start'
                    : ('Lymow Start ' . implode(', ', array_slice($names, 0, 3)) . (count($names) > 3 ? '…' : ''));
            } else {
                $text = match ($cmd) {
                    'pause' => 'Lymow Pause',
                    'resume' => 'Lymow Resume',
                    'dock' => 'Lymow Dock',
                    'cancel' => 'Lymow Cancel',
                    default => 'Lymow',
                };
            }
        } elseif (($action['kind'] ?? '') === 'scene') {
            $name = $names['scene:' . ($action['id'] ?? '')] ?? $names[(string) ($action['id'] ?? '')] ?? 'Scene';
            $cmd = (string) ($action['command'] ?? 'run');
            $text = $cmd === 'stop' ? $name . ' off' : $name;
        } else {
            $name = $names[(string) ($action['id'] ?? '')] ?? 'Device';
            $cmd = (string) ($action['command'] ?? 'on');
            if ($cmd === 'off') {
                $text = $name . ' off';
            } elseif ($cmd === 'start') {
                $text = $name . ' start';
            } elseif ($cmd === 'dock') {
                $text = $name . ' dock';
            } elseif ($cmd === 'pause') {
                $text = $name . ' pause';
            } elseif ($cmd === 'mop') {
                $text = $name . ' mop';
            } elseif ($cmd === 'pulse') {
                $n = YarboHome::normalizePulseCount($action['pulse_count'] ?? YarboHome::PULSE_COUNT_DEFAULT);
                $text = $name . ' pulse ×' . $n;
            } elseif ($cmd === 'unlock') {
                $text = $name . ' unlock';
            } elseif (isset($action['celsius']) || isset($action['heating_setpoint'])) {
                $deg = $action['celsius'] ?? $action['heating_setpoint'];
                $text = $name . ' ' . rtrim(rtrim(number_format((float) $deg, 1, '.', ''), '0'), '.') . '°';
            } elseif (isset($action['brightness'])) {
                $text = $name . ' ' . (int) $action['brightness'] . '%';
            } else {
                $text = $name . ' on';
            }
        }
        $off = (int) ($action['off_after_sec'] ?? 0);
        if ($off > 0) {
            $text .= ', off after ' . self::formatDuration($off);
        }

        return $text;
    }

    public static function formatDuration(int $sec): string
    {
        if ($sec % 3600 === 0 && $sec >= 3600) {
            $n = intdiv($sec, 3600);

            return $n . ' hr';
        }
        if ($sec % 60 === 0 && $sec >= 60) {
            $n = intdiv($sec, 60);

            return $n . ' min';
        }

        return $sec . ' sec';
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    public function normalizeRule(array $row, bool $requireComplete): ?array
    {
        $id = trim((string) ($row['id'] ?? ''));
        if ($id === '') {
            $id = 'a' . bin2hex(random_bytes(4));
        }
        $triggers = [];
        foreach (is_array($row['triggers'] ?? null) ? $row['triggers'] : [] as $one) {
            if (!is_array($one)) {
                continue;
            }
            $norm = $this->normalizeTrigger($one);
            if ($norm !== null) {
                $triggers[] = $norm;
            }
        }
        if ($triggers === []) {
            $one = $this->normalizeTrigger(is_array($row['trigger'] ?? null) ? $row['trigger'] : null);
            if ($one !== null) {
                $triggers[] = $one;
            }
        }
        $trigger = $triggers[0] ?? null;
        $whenMatch = strtolower(trim((string) ($row['when_match'] ?? 'any'))) === 'all' ? 'all' : 'any';
        $actions = [];
        foreach (is_array($row['actions'] ?? null) ? $row['actions'] : [] as $action) {
            if (!is_array($action)) {
                continue;
            }
            $norm = $this->normalizeAction($action);
            if ($norm !== null) {
                $actions[] = $norm;
            }
        }
        $conditions = [];
        foreach (is_array($row['conditions'] ?? null) ? $row['conditions'] : [] as $cond) {
            if (!is_array($cond)) {
                continue;
            }
            $norm = $this->normalizeCondition($cond);
            if ($norm !== null) {
                $conditions[] = $norm;
            }
        }
        if ($requireComplete && ($trigger === null || $actions === [])) {
            return null;
        }
        if ($trigger === null && $actions === [] && $requireComplete) {
            return null;
        }
        $names = is_array($row['names'] ?? null) ? $row['names'] : [];
        $offAfter = (int) ($row['off_after_sec'] ?? 0);
        if ($offAfter < 0) {
            $offAfter = 0;
        }
        if ($offAfter > 86400) {
            $offAfter = 86400;
        }
        $cooldown = (int) ($row['cooldown_sec'] ?? 30);
        if ($cooldown < 0) {
            $cooldown = 0;
        }
        if ($cooldown > 86400) {
            $cooldown = 86400;
        }
        $hold = self::normalizeHoldSec($row['hold_sec'] ?? 0);
        if ($hold > $cooldown) {
            $cooldown = $hold;
        }
        $offWhenFalse = self::truthy($row['off_when_false'] ?? false);
        $offAtSun = self::normalizeOffAtSun($row['off_at_sun'] ?? null);
        $resumePrevious = self::truthy($row['resume_previous'] ?? false);
        if ($offWhenFalse || $offAtSun !== null) {
            $offAfter = 0;
            foreach ($actions as $i => $action) {
                if (isset($action['off_after_sec'])) {
                    unset($actions[$i]['off_after_sec']);
                }
            }
            $actions = array_values($actions);
        }
        if ($offAtSun !== null) {
            $offWhenFalse = false;
        }
        if (!$offWhenFalse && $offAtSun === null && $offAfter <= 0) {
            $resumePrevious = false;
        }
        $name = YarboHub::normalizeDisplayName((string) ($row['name'] ?? ''), 64);
        if ($name === '' && $trigger !== null) {
            $name = YarboHub::normalizeDisplayName(self::sentence([
                'trigger' => $trigger,
                'triggers' => $triggers,
                'when_match' => $whenMatch,
                'actions' => $actions,
                'off_after_sec' => $offAfter,
                'off_when_false' => $offWhenFalse,
                'off_at_sun' => $offAtSun,
                'resume_previous' => $resumePrevious,
                'hold_sec' => $hold,
            ], $names), 64);
        }
        if ($name === '') {
            $name = 'Automation';
        }

        return [
            'id' => $id,
            'name' => $name,
            'enabled' => array_key_exists('enabled', $row) ? (bool) $row['enabled'] : true,
            'trigger' => $trigger,
            'triggers' => $triggers,
            'when_match' => $whenMatch,
            'conditions' => $conditions,
            'actions' => $actions,
            'off_after_sec' => $offAfter,
            'off_when_false' => $offWhenFalse,
            'off_at_sun' => $offAtSun,
            'resume_previous' => $resumePrevious,
            'cooldown_sec' => $cooldown,
            'hold_sec' => $hold,
        ];
    }

    /**
     * @param mixed $raw
     * @return array{event: string, offset_min: int}|null
     */
    public static function normalizeOffAtSun(mixed $raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }
        $event = strtolower(trim((string) ($raw['event'] ?? '')));
        if ($event !== 'sunset' && $event !== 'sunrise') {
            return null;
        }
        $offset = (int) ($raw['offset_min'] ?? 0);
        if ($offset < -180) {
            $offset = -180;
        }
        if ($offset > 180) {
            $offset = 180;
        }

        return [
            'event' => $event,
            'offset_min' => $offset,
        ];
    }

    /**
     * @param array<string, mixed>|null $trigger
     * @return array<string, mixed>|null
     */
    private function normalizeTrigger(?array $trigger): ?array
    {
        if ($trigger === null) {
            return null;
        }
        $type = strtolower(trim((string) ($trigger['type'] ?? '')));
        if ($type === 'time') {
            $at = self::normalizeHm((string) ($trigger['at'] ?? ''));
            if ($at === null) {
                return null;
            }
            $out = ['type' => 'time', 'at' => $at];
            $days = self::normalizeDays($trigger['days'] ?? null);
            if ($days !== []) {
                $out['days'] = $days;
            }

            return $out;
        }
        if ($type === 'sun') {
            $event = strtolower(trim((string) ($trigger['event'] ?? 'sunset')));
            if ($event !== 'sunrise' && $event !== 'sunset') {
                $event = 'sunset';
            }
            $offset = (int) ($trigger['offset_min'] ?? 0);
            $offset = max(-180, min(180, $offset));

            return ['type' => 'sun', 'event' => $event, 'offset_min' => $offset];
        }
        if ($type === 'threshold') {
            return $this->normalizeThreshold($trigger);
        }
        if ($type === 'robot') {
            return $this->normalizeRobot($trigger);
        }
        if ($type === 'vestaboard_night') {
            return $this->normalizeVestaboardNight($trigger);
        }
        if ($type !== 'device') {
            return null;
        }
        $id = trim((string) ($trigger['id'] ?? ''));
        $event = strtolower(trim((string) ($trigger['event'] ?? 'turns_on')));
        if ($id === '' || !in_array($event, self::DEVICE_EVENTS, true)) {
            return null;
        }
        $out = ['type' => 'device', 'id' => $id, 'event' => $event];
        $stop = strtolower(trim((string) ($trigger['stop_event'] ?? '')));
        if (in_array($event, self::BUTTON_EVENTS, true) && in_array($stop, self::BUTTON_EVENTS, true) && $stop !== $event) {
            $out['stop_event'] = $stop;
        }
        if (in_array($event, self::DURATION_EVENTS, true)) {
            $sec = (int) ($trigger['for_sec'] ?? 300);
            $out['for_sec'] = max(1, min(86400, $sec));
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $action
     * @return array<string, mixed>|null
     */
    private function normalizeAction(array $action): ?array
    {
        $kind = strtolower(trim((string) ($action['kind'] ?? 'device')));
        if ($kind === 'yarbo') {
            $cmd = strtolower(trim((string) ($action['command'] ?? '')));
            if (!in_array($cmd, self::YARBO_COMMANDS, true)) {
                return null;
            }
            $out = ['kind' => 'yarbo', 'command' => $cmd];
            if ($cmd === 'start_plan') {
                $planId = $action['plan_id'] ?? $action['planId'] ?? '';
                if ($planId !== null && $planId !== '') {
                    $out['plan_id'] = is_numeric($planId) ? (int) $planId : trim((string) $planId);
                }
                $planName = trim((string) ($action['plan_name'] ?? ''));
                if ($planName !== '') {
                    $out['plan_name'] = $planName;
                }
            }

            return $out;
        }
        if ($kind === 'lymow') {
            $cmd = strtolower(trim((string) ($action['command'] ?? '')));
            if (!in_array($cmd, self::LYMOW_COMMANDS, true)) {
                return null;
            }
            $out = ['kind' => 'lymow', 'command' => $cmd];
            if ($cmd === 'start') {
                $zones = YarboLymow::normalizeZoneIds($action['zones'] ?? $action['zone_ids'] ?? $action['zone_hash_ids'] ?? []);
                if ($zones === []) {
                    return null;
                }
                $out['zones'] = $zones;
                $names = [];
                $rawNames = $action['zone_names'] ?? $action['zoneNames'] ?? [];
                if (is_array($rawNames)) {
                    foreach ($rawNames as $label) {
                        $label = trim((string) $label);
                        if ($label !== '') {
                            $names[] = $label;
                        }
                    }
                }
                if ($names !== []) {
                    $out['zone_names'] = $names;
                }
            }

            return $out;
        }
        if ($kind === 'scene') {
            $id = trim((string) ($action['id'] ?? ''));
            if ($id === '') {
                return null;
            }
            $cmd = strtolower(trim((string) ($action['command'] ?? 'run')));
            if ($cmd !== 'run' && $cmd !== 'stop') {
                $cmd = 'run';
            }

            return ['kind' => 'scene', 'id' => $id, 'command' => $cmd] + self::actionOffAfter($action);
        }
        $id = trim((string) ($action['id'] ?? ''));
        $cmd = strtolower(trim((string) ($action['command'] ?? 'on')));
        if ($cmd === 'colour') {
            $cmd = 'color';
        }
        if ($cmd === 'kelvin') {
            $cmd = 'color_temp';
        }
        if ($id === '' || !in_array($cmd, self::DEVICE_COMMANDS, true)) {
            return null;
        }
        $deviceKind = strtolower(trim((string) ($action['device_kind'] ?? '')));
        if (!in_array($deviceKind, ['light', 'heater', 'plug', 'switch', 'vacuum', 'relay', 'tv'], true)) {
            $deviceKind = '';
        }
        $accept = $cmd === 'lock' ? 'unlock' : $cmd;
        if (!YarboHome::deviceAcceptsCommand($id, $accept, $deviceKind !== '' ? $deviceKind : null)) {
            return null;
        }
        $out = ['kind' => 'device', 'id' => $id, 'command' => $cmd];
        if ($deviceKind !== '') {
            $out['device_kind'] = $deviceKind;
        }
        if ($cmd === 'pulse') {
            $hex = trim((string) ($action['hex'] ?? $action['color_hex'] ?? YarboHome::PULSE_HEX_DEFAULT));
            if ($hex !== '' && $hex[0] !== '#') {
                $hex = '#' . $hex;
            }
            $normHex = YarboHome::normalizeHexValue($hex);
            $out['hex'] = $normHex ?? YarboHome::PULSE_HEX_DEFAULT;
            $out['pulse_count'] = YarboHome::normalizePulseCount($action['pulse_count'] ?? YarboHome::PULSE_COUNT_DEFAULT);

            return $out;
        }
        if ($deviceKind === 'tv' || str_starts_with($id, 'hisense:')) {
            $inputId = trim((string) ($action['input'] ?? $action['source_id'] ?? ''));
            if ($inputId !== '') {
                $out['input'] = $inputId;
            }
            $inputName = trim((string) ($action['input_name'] ?? ''));
            if ($inputName !== '') {
                $out['input_name'] = $inputName;
            }
        }
        if (in_array($cmd, ['on', 'brightness', 'color', 'color_temp', 'setpoint'], true)) {
            if (array_key_exists('brightness', $action) && $action['brightness'] !== null && $action['brightness'] !== '') {
                $out['brightness'] = max(1, min(100, (int) $action['brightness']));
            }
            $hex = trim((string) ($action['hex'] ?? $action['color_hex'] ?? ''));
            if ($hex !== '' && $hex[0] !== '#') {
                $hex = '#' . $hex;
            }
            if (preg_match('/^#([0-9a-fA-F]{3})$/', $hex, $short)) {
                $out['hex'] = '#' . strtolower($short[1][0] . $short[1][0] . $short[1][1] . $short[1][1] . $short[1][2] . $short[1][2]);
            } elseif (preg_match('/^#([0-9a-fA-F]{6})$/', $hex, $full)) {
                $out['hex'] = '#' . strtolower($full[1]);
            }
            if (array_key_exists('kelvin', $action) && $action['kelvin'] !== null && $action['kelvin'] !== '') {
                $out['kelvin'] = max(1500, min(8000, (int) $action['kelvin']));
            } elseif (array_key_exists('color_temp', $action) && $action['color_temp'] !== null && $action['color_temp'] !== '') {
                $out['kelvin'] = max(1500, min(8000, (int) $action['color_temp']));
            }
            $celsius = $action['celsius'] ?? $action['heating_setpoint'] ?? $action['setpoint'] ?? null;
            if ($celsius !== null && $celsius !== '') {
                $out['celsius'] = max(5.0, min(35.0, (float) $celsius));
            }
            if (!empty($action['adaptive'])) {
                $out['adaptive'] = true;
                unset($out['kelvin'], $out['hex']);
            }
        }

        return $out + self::actionOffAfter($action);
    }

    /**
     * @param array<string, mixed> $action
     * @return array<string, int>
     */
    private static function actionOffAfter(array $action): array
    {
        $sec = (int) ($action['off_after_sec'] ?? 0);
        if ($sec < 0) {
            $sec = 0;
        }
        if ($sec > 86400) {
            $sec = 86400;
        }
        if ($sec <= 0) {
            return [];
        }

        return ['off_after_sec' => $sec];
    }

    /**
     * @param array<string, mixed> $cond
     * @return array<string, mixed>|null
     */
    private function normalizeCondition(array $cond): ?array
    {
        $type = strtolower(trim((string) ($cond['type'] ?? '')));
        if ($type === 'time_window') {
            $start = self::normalizeHm((string) ($cond['start'] ?? ''));
            $end = self::normalizeHm((string) ($cond['end'] ?? ''));
            if ($start === null || $end === null) {
                return null;
            }
            $out = ['type' => 'time_window', 'start' => $start, 'end' => $end];
            $days = self::normalizeDays($cond['days'] ?? null);
            if ($days !== []) {
                $out['days'] = $days;
            }

            return $out;
        }
        if ($type === 'sun_window') {
            $start = self::sunEventName((string) ($cond['start'] ?? 'sunset'));
            $end = self::sunEventName((string) ($cond['end'] ?? 'sunrise'));
            if ($start === $end) {
                $end = $start === 'sunset' ? 'sunrise' : 'sunset';
            }

            return ['type' => 'sun_window', 'start' => $start, 'end' => $end];
        }
        if ($type === 'threshold') {
            return $this->normalizeThreshold($cond);
        }
        if ($type === 'robot') {
            return $this->normalizeRobot($cond);
        }
        if ($type === 'vestaboard_night') {
            return $this->normalizeVestaboardNight($cond);
        }
        if ($type !== 'device') {
            return null;
        }
        $id = trim((string) ($cond['id'] ?? ''));
        $state = strtolower(trim((string) ($cond['state'] ?? '')));
        if ($id === '' || !in_array($state, self::DEVICE_STATES, true)) {
            return null;
        }
        $out = ['type' => 'device', 'id' => $id, 'state' => $state];
        // Optional look-back for motion / smart detections: true if currently
        // detecting or last stamp was within within_sec. 0 / omitted = live only.
        if (
            ($state === 'motion' || in_array($state, self::DETECT_EVENTS, true))
            && isset($cond['within_sec'])
        ) {
            $within = (int) $cond['within_sec'];
            if ($within > 0) {
                $out['within_sec'] = max(1, min(604800, $within));
            }
        }
        // Optional quiet window for no_motion: true when not detecting and last
        // motion_at is at least for_sec ago. 0 / omitted = live state only.
        if ($state === 'no_motion' && isset($cond['for_sec'])) {
            $for = (int) $cond['for_sec'];
            if ($for > 0) {
                $out['for_sec'] = max(1, min(604800, $for));
            }
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<string, array<string, mixed>>
     */
    private function indexSnapshot(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $out[$id] = [
                'on' => array_key_exists('on', $row) ? ($row['on'] === null ? null : (bool) $row['on']) : null,
                'open' => array_key_exists('open', $row) ? ($row['open'] === null ? null : (bool) $row['open']) : null,
                'motion' => array_key_exists('motion', $row) ? ($row['motion'] === null ? null : (bool) $row['motion']) : null,
                'motion_at' => isset($row['motion_at']) && is_numeric($row['motion_at']) ? (int) $row['motion_at'] : 0,
                'press_at' => isset($row['press_at']) && is_numeric($row['press_at']) ? (int) $row['press_at'] : 0,
                'press_gesture' => (string) ($row['press_gesture'] ?? ''),
                'person' => !empty($row['person']),
                'vehicle' => !empty($row['vehicle']),
                'animal' => !empty($row['animal']),
                'package' => !empty($row['package']),
                'line_crossing' => !empty($row['line_crossing']),
                'detect_person_at' => isset($row['detect_person_at']) && is_numeric($row['detect_person_at'])
                    ? (int) $row['detect_person_at'] : 0,
                'detect_vehicle_at' => isset($row['detect_vehicle_at']) && is_numeric($row['detect_vehicle_at'])
                    ? (int) $row['detect_vehicle_at'] : 0,
                'detect_animal_at' => isset($row['detect_animal_at']) && is_numeric($row['detect_animal_at'])
                    ? (int) $row['detect_animal_at'] : 0,
                'detect_package_at' => isset($row['detect_package_at']) && is_numeric($row['detect_package_at'])
                    ? (int) $row['detect_package_at'] : 0,
                'detect_line_crossing_at' => isset($row['detect_line_crossing_at']) && is_numeric($row['detect_line_crossing_at'])
                    ? (int) $row['detect_line_crossing_at'] : 0,
                'temperature' => isset($row['temperature']) && is_numeric($row['temperature']) ? (float) $row['temperature'] : null,
                'humidity' => isset($row['humidity']) && is_numeric($row['humidity']) ? (float) $row['humidity'] : null,
                'power' => isset($row['power']) && is_numeric($row['power'])
                    ? (float) $row['power']
                    : (isset($row['power_w']) && is_numeric($row['power_w']) ? (float) $row['power_w'] : null),
                'voltage' => isset($row['voltage']) && is_numeric($row['voltage'])
                    ? (float) $row['voltage']
                    : (isset($row['voltage_v']) && is_numeric($row['voltage_v']) ? (float) $row['voltage_v'] : null),
                'current' => isset($row['current']) && is_numeric($row['current'])
                    ? (float) $row['current']
                    : (isset($row['current_a']) && is_numeric($row['current_a']) ? (float) $row['current_a'] : null),
                'error' => array_key_exists('error', $row) ? (bool) $row['error'] : null,
                'rain' => array_key_exists('rain', $row)
                    ? (bool) $row['rain']
                    : (array_key_exists('rain_detected', $row) ? (bool) $row['rain_detected'] : null),
                'plan_hold' => array_key_exists('plan_hold', $row)
                    ? (bool) $row['plan_hold']
                    : (array_key_exists('planning_paused', $row) ? (bool) $row['planning_paused'] : null),
                'heading_home' => array_key_exists('heading_home', $row)
                    ? (bool) $row['heading_home']
                    : (array_key_exists('returning_to_dock', $row) ? (bool) $row['returning_to_dock'] : null),
            ];
            foreach (self::POWERWALL_METRICS as $metric) {
                $out[$id][$metric] = isset($row[$metric]) && is_numeric($row[$metric]) ? (float) $row[$metric] : null;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $rule
     * @param array<string, array<string, mixed>> $prev
     * @param array<string, array<string, mixed>> $curr
     * @param array<string, mixed> $state
     * @param array{latitude: ?float, longitude: ?float, source: ?string} $coords
     * @return array{should: bool, matched: list<int>}
     */
    private function evaluateTriggers(
        array $rule,
        array $prev,
        array $curr,
        array $state,
        int $now,
        \DateTimeImmutable $local,
        string $today,
        string $hm,
        int $dow,
        array $coords
    ): array {
        $triggers = self::triggersOf($rule);
        if ($triggers === []) {
            return ['should' => false, 'matched' => []];
        }
        $id = (string) ($rule['id'] ?? '');
        $matched = [];
        $true = [];
        foreach ($triggers as $i => $trigger) {
            if ($this->triggerMatches($trigger, $id, $i, $prev, $curr, $state, $now, $local, $today, $hm, $dow, $coords)) {
                $matched[] = $i;
            }
            if ($this->triggerCurrentlyTrue($trigger, $id, $i, $prev, $curr, $state, $now, $local, $today, $hm, $dow, $coords)) {
                $true[] = $i;
            }
        }
        if (self::whenMatch($rule) === 'all') {
            return [
                'should' => count($true) === count($triggers) && $matched !== [],
                'matched' => $matched,
            ];
        }

        return ['should' => $matched !== [], 'matched' => $matched];
    }

    /**
     * @param array<string, mixed> $trigger
     * @param array<string, array<string, mixed>> $prev
     * @param array<string, array<string, mixed>> $curr
     * @param array<string, mixed> $state
     * @param array{latitude: ?float, longitude: ?float, source: ?string} $coords
     */
    private function triggerMatches(
        array $trigger,
        string $id,
        int $index,
        array $prev,
        array $curr,
        array $state,
        int $now,
        \DateTimeImmutable $local,
        string $today,
        string $hm,
        int $dow,
        array $coords
    ): bool {
        $type = (string) ($trigger['type'] ?? '');
        if ($type === 'time') {
            if ($this->daySlotUsed($state, $id, $this->slotKeyForTrigger($trigger, $today, $hm))) {
                return false;
            }
            $days = is_array($trigger['days'] ?? null) ? $trigger['days'] : [];
            if ($days !== [] && !in_array($dow, $days, true)) {
                return false;
            }
            $at = (string) $trigger['at'];

            return $this->clockReached($at, $hm, $today, $state, $now)
                || $this->failedTimeRetry($id, $at, $hm, $today, $state);
        }
        if ($type === 'sun') {
            if ($this->daySlotUsed($state, $id, $this->slotKeyForTrigger($trigger, $today, $hm))) {
                return false;
            }
            if ($coords['latitude'] === null || $coords['longitude'] === null) {
                return false;
            }
            $eventHm = $this->sunEventHm(
                (string) $trigger['event'],
                $now,
                (float) $coords['latitude'],
                (float) $coords['longitude'],
                (int) ($trigger['offset_min'] ?? 0),
                $local->getTimezone()
            );

            return $eventHm !== null && (
                $this->clockReached($eventHm, $hm, $today, $state, $now)
                || $this->failedTimeRetry($id, $eventHm, $hm, $today, $state)
            );
        }
        if ($type === 'threshold') {
            $currVal = $this->thresholdValue($trigger, $curr);
            $prevVal = $this->thresholdValue($trigger, $prev);
            if ($currVal === null || !$this->thresholdCompare($trigger, $currVal)) {
                return false;
            }
            if ($prevVal === null) {
                return false;
            }

            return !$this->thresholdCompare($trigger, $prevVal);
        }
        if ($type === 'robot') {
            return $this->robotEdgeFired($trigger, $prev, $curr);
        }
        if ($type === 'vestaboard_night') {
            return $this->vestaboardNightEdgeFired($trigger, $prev, $curr);
        }
        $deviceId = (string) ($trigger['id'] ?? '');
        $event = (string) ($trigger['event'] ?? '');
        if (in_array($event, self::DURATION_EVENTS, true)) {
            $held = $this->heldBuckets($state, $id)[$index] ?? null;
            if ($held === null || !empty($held['fired'])) {
                return false;
            }
            $since = (int) ($held['since'] ?? 0);
            $for = (int) ($trigger['for_sec'] ?? 300);

            return $since > 0 && ($now - $since) >= $for && $this->durationActive($event, $curr[$deviceId] ?? null);
        }
        if (!in_array($event, self::EDGE_EVENTS, true)) {
            return false;
        }
        if (!isset($prev[$deviceId]) || !isset($curr[$deviceId])) {
            return false;
        }

        return $this->edgeFired($event, $prev[$deviceId], $curr[$deviceId]);
    }

    /**
     * State of a When for AND: currently true, not only the rising edge.
     *
     * @param array<string, mixed> $trigger
     * @param array<string, array<string, mixed>> $prev
     * @param array<string, array<string, mixed>> $curr
     * @param array<string, mixed> $state
     * @param array{latitude: ?float, longitude: ?float, source: ?string} $coords
     */
    private function triggerCurrentlyTrue(
        array $trigger,
        string $id,
        int $index,
        array $prev,
        array $curr,
        array $state,
        int $now,
        \DateTimeImmutable $local,
        string $today,
        string $hm,
        int $dow,
        array $coords
    ): bool {
        $type = (string) ($trigger['type'] ?? '');
        if ($type === 'time') {
            $days = is_array($trigger['days'] ?? null) ? $trigger['days'] : [];
            if ($days !== [] && !in_array($dow, $days, true)) {
                return false;
            }

            return $this->clockReached((string) $trigger['at'], $hm, $today, $state, $now);
        }
        if ($type === 'sun') {
            if ($coords['latitude'] === null || $coords['longitude'] === null) {
                return false;
            }
            $eventHm = $this->sunEventHm(
                (string) $trigger['event'],
                $now,
                (float) $coords['latitude'],
                (float) $coords['longitude'],
                (int) ($trigger['offset_min'] ?? 0),
                $local->getTimezone()
            );

            return $eventHm !== null && $this->clockReached($eventHm, $hm, $today, $state, $now);
        }
        if ($type === 'threshold') {
            $currVal = $this->thresholdValue($trigger, $curr);

            return $currVal !== null && $this->thresholdCompare($trigger, $currVal);
        }
        if ($type === 'robot') {
            return $this->robotCurrentlyTrue($trigger, $curr);
        }
        if ($type === 'vestaboard_night') {
            return $this->vestaboardNightCurrentlyTrue($trigger, $curr);
        }
        $deviceId = (string) ($trigger['id'] ?? '');
        $event = (string) ($trigger['event'] ?? '');
        $row = $curr[$deviceId] ?? null;
        if (in_array($event, self::DURATION_EVENTS, true)) {
            return $this->triggerMatches($trigger, $id, $index, $prev, $curr, $state, $now, $local, $today, $hm, $dow, $coords);
        }
        if ($row === null) {
            return false;
        }

        return match ($event) {
            'press', 'double', 'hold' => (string) ($row['press_gesture'] ?? '') === $event
                && (int) ($row['press_at'] ?? 0) > 0
                && ($now - (int) ($row['press_at'] ?? 0)) <= 8,
            'turns_on' => $row['on'] === true,
            'turns_off' => $row['on'] === false,
            'opens' => $row['open'] === true,
            'closes' => $row['open'] === false,
            'motion' => $row['motion'] === true
                || ((int) ($row['motion_at'] ?? 0) > 0 && (int) ($row['motion_at'] ?? 0) > (int) ($prev[$deviceId]['motion_at'] ?? 0)),
            'person', 'vehicle', 'animal', 'package', 'line_crossing' => ($row[$event] ?? false) === true
                || ((int) ($row['detect_' . $event . '_at'] ?? 0) > 0
                    && (int) ($row['detect_' . $event . '_at'] ?? 0) > (int) ($prev[$deviceId]['detect_' . $event . '_at'] ?? 0)),
            default => false,
        };
    }

    /**
     * Exact minute, or catch-up when the sidecar skipped past it on the same local day.
     *
     * @param array<string, mixed> $state
     */
    private function clockReached(string $at, string $hm, string $today, array $state, int $now): bool
    {
        $at = self::normalizeHm($at) ?? $at;
        if ($hm === $at) {
            return true;
        }
        $last = (int) ($state['clock'] ?? 0);
        if ($last <= 0 || $last >= $now) {
            return false;
        }
        try {
            $tz = new \DateTimeZone($this->timezoneName());
        } catch (\Exception) {
            return false;
        }
        $prev = (new \DateTimeImmutable('@' . $last))->setTimezone($tz);
        if ($prev->format('Y-m-d') !== $today) {
            return false;
        }
        $prevHm = $prev->format('H:i');

        return $prevHm < $at && $hm > $at;
    }

    /**
     * One fire per local day per time-of-day (or sun event). Older date-only
     * day_slot values do not match, so a stuck “already ran today” can retry.
     *
     * @param array<string, mixed> $trigger
     */
    private function slotKeyForTrigger(array $trigger, string $today, string $hm): string
    {
        $type = (string) ($trigger['type'] ?? '');
        if ($type === 'time') {
            $at = self::normalizeHm((string) ($trigger['at'] ?? '')) ?? $hm;

            return $today . 'T' . $at;
        }
        if ($type === 'sun') {
            $event = (string) ($trigger['event'] ?? 'sunset');
            $offset = (int) ($trigger['offset_min'] ?? 0);

            return $today . 'Tsun-' . $event . '-' . $offset;
        }

        return $today;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function daySlotSet(array $state, string $id): array
    {
        $raw = $state['day_slot'][$id] ?? null;
        if (is_string($raw) && $raw !== '') {
            return [$raw => true];
        }
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $key => $value) {
            if (is_string($key) && $key !== '' && $value) {
                $out[$key] = true;
            } elseif (is_string($value) && $value !== '') {
                $out[$value] = true;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function daySlotUsed(array $state, string $id, string $key): bool
    {
        return isset($this->daySlotSet($state, $id)[$key]);
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, mixed> $rule
     * @param list<int> $matched
     */
    private function markFiredSlots(
        array &$state,
        string $id,
        array $rule,
        array $matched,
        string $today,
        string $hm
    ): void {
        $triggers = self::triggersOf($rule);
        $slots = $this->daySlotSet($state, $id);
        $wrote = false;
        foreach ($matched as $i) {
            $trigger = $triggers[$i] ?? null;
            if (!is_array($trigger)) {
                continue;
            }
            $type = (string) ($trigger['type'] ?? '');
            if ($type !== 'time' && $type !== 'sun') {
                continue;
            }
            $slots[$this->slotKeyForTrigger($trigger, $today, $hm)] = true;
            $wrote = true;
        }
        if ($wrote) {
            $state['day_slot'][$id] = $slots;
        }
    }

    /**
     * Then failed at this slot (no day_slot) — retry after cooldown even once the minute has passed.
     *
     * @param array<string, mixed> $state
     */
    private function failedTimeRetry(string $id, string $at, string $hm, string $today, array $state): bool
    {
        $at = self::normalizeHm($at) ?? $at;
        if ($hm < $at) {
            return false;
        }
        $lastFire = (int) ($state['last_fire'][$id] ?? 0);
        if ($lastFire <= 0) {
            return false;
        }
        try {
            $tz = new \DateTimeZone($this->timezoneName());
        } catch (\Exception) {
            return false;
        }
        $firedAt = (new \DateTimeImmutable('@' . $lastFire))->setTimezone($tz);
        if ($firedAt->format('Y-m-d') !== $today) {
            return false;
        }

        return $firedAt->format('H:i') >= $at;
    }

    /**
     * @param array<string, mixed> $state
     * @return array<int, array<string, mixed>>
     */
    private function heldBuckets(array $state, string $id): array
    {
        $raw = $state['held'][$id] ?? null;
        if (!is_array($raw)) {
            return [];
        }
        if (isset($raw['since'])) {
            return [0 => $raw];
        }
        $out = [];
        foreach ($raw as $key => $row) {
            if (is_array($row)) {
                $out[(int) $key] = $row;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, mixed> $rule
     * @param array<string, array<string, mixed>> $curr
     */
    private function updateHeld(array &$state, string $id, array $rule, array $curr, int $now): void
    {
        $buckets = $this->heldBuckets($state, $id);
        $keep = [];
        foreach (self::triggersOf($rule) as $i => $trigger) {
            $event = (string) ($trigger['event'] ?? '');
            if (!in_array($event, self::DURATION_EVENTS, true)) {
                continue;
            }
            $deviceId = (string) ($trigger['id'] ?? '');
            if (!$this->durationActive($event, $curr[$deviceId] ?? null)) {
                continue;
            }
            $prev = $buckets[$i] ?? null;
            $keep[$i] = is_array($prev) ? $prev : ['since' => $now, 'fired' => false];
        }
        if ($keep === []) {
            unset($state['held'][$id]);
        } else {
            $state['held'][$id] = $keep;
        }
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, mixed> $rule
     * @param list<int> $matched
     */
    private function markDurationFired(array &$state, string $id, array $rule, array $matched): void
    {
        $triggers = self::triggersOf($rule);
        $buckets = $this->heldBuckets($state, $id);
        $wrote = false;
        foreach ($matched as $i) {
            $event = (string) (($triggers[$i]['event'] ?? ''));
            if (!in_array($event, self::DURATION_EVENTS, true)) {
                continue;
            }
            if (!isset($buckets[$i]) || !is_array($buckets[$i])) {
                $buckets[$i] = ['since' => time(), 'fired' => true];
            } else {
                $buckets[$i]['fired'] = true;
            }
            $wrote = true;
        }
        if ($wrote) {
            $state['held'][$id] = $buckets;
        }
    }

    /**
     * @param array<string, mixed>|null $row
     */
    private function durationActive(string $event, ?array $row): bool
    {
        if ($row === null) {
            return false;
        }
        return match ($event) {
            'stays_on' => $row['on'] === true,
            'stays_off' => $row['on'] === false,
            'stays_open' => $row['open'] === true,
            'stays_closed' => $row['open'] === false,
            'no_motion' => $row['motion'] === false,
            default => false,
        };
    }

    /**
     * @param array<string, mixed> $prev
     * @param array<string, mixed> $curr
     */
    /**
     * @param array<string, mixed> $rule
     * @param array<string, array<string, mixed>> $prev
     * @param array<string, array<string, mixed>> $curr
     */
    private function buttonStopFired(array $rule, array $prev, array $curr): bool
    {
        foreach (self::triggersOf($rule) as $trigger) {
            if (!is_array($trigger)) {
                continue;
            }
            $stop = (string) ($trigger['stop_event'] ?? '');
            $id = (string) ($trigger['id'] ?? '');
            if ($stop === '' || $id === '' || !isset($prev[$id], $curr[$id])) {
                continue;
            }
            if ($this->buttonEdge($stop, $prev[$id], $curr[$id])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $prev
     * @param array<string, mixed> $curr
     */
    private function buttonEdge(string $event, array $prev, array $curr): bool
    {
        if (!in_array($event, self::BUTTON_EVENTS, true)) {
            return false;
        }
        $at = (int) ($curr['press_at'] ?? 0);
        if ($at <= 0 || $at <= (int) ($prev['press_at'] ?? 0)) {
            return false;
        }

        return (string) ($curr['press_gesture'] ?? '') === $event;
    }

    private function edgeFired(string $event, array $prev, array $curr): bool
    {
        return match ($event) {
            'turns_on' => $prev['on'] === false && $curr['on'] === true,
            'turns_off' => $prev['on'] === true && $curr['on'] === false,
            'opens' => $prev['open'] === false && $curr['open'] === true,
            'closes' => $prev['open'] === true && $curr['open'] === false,
            'motion' => ($prev['motion'] === false && $curr['motion'] === true)
                || ((int) ($curr['motion_at'] ?? 0) > 0 && (int) ($curr['motion_at'] ?? 0) > (int) ($prev['motion_at'] ?? 0)),
            'press', 'double', 'hold' => $this->buttonEdge($event, $prev, $curr),
            'person', 'vehicle', 'animal', 'package', 'line_crossing' => $this->detectEdgeFired($event, $prev, $curr),
            default => false,
        };
    }

    /**
     * @param array<string, mixed> $prev
     * @param array<string, mixed> $curr
     */
    private function detectEdgeFired(string $event, array $prev, array $curr): bool
    {
        if (!in_array($event, self::DETECT_EVENTS, true)) {
            return false;
        }
        $stamp = 'detect_' . $event . '_at';
        if ((int) ($curr[$stamp] ?? 0) > 0 && (int) ($curr[$stamp] ?? 0) > (int) ($prev[$stamp] ?? 0)) {
            return true;
        }

        return ($prev[$event] ?? false) === false && ($curr[$event] ?? false) === true;
    }

    /**
     * @param list<array<string, mixed>> $conditions
     * @param array<string, array<string, mixed>> $curr
     * @param array{latitude: ?float, longitude: ?float, source: ?string} $coords
     */
    private function conditionsPass(
        array $conditions,
        array $curr,
        string $hm,
        int $dow,
        int $now,
        \DateTimeImmutable $local,
        array $coords
    ): bool {
        foreach ($conditions as $cond) {
            $type = (string) ($cond['type'] ?? '');
            if ($type === 'time_window') {
                $days = is_array($cond['days'] ?? null) ? $cond['days'] : [];
                if ($days !== [] && !in_array($dow, $days, true)) {
                    return false;
                }
                if (!self::hmInWindow($hm, (string) $cond['start'], (string) $cond['end'])) {
                    return false;
                }
                continue;
            }
            if ($type === 'sun_window') {
                if ($coords['latitude'] === null || $coords['longitude'] === null) {
                    return false;
                }
                $startHm = $this->sunEventHm(
                    self::sunEventName((string) ($cond['start'] ?? 'sunset')),
                    $now,
                    (float) $coords['latitude'],
                    (float) $coords['longitude'],
                    0,
                    $local->getTimezone()
                );
                $endHm = $this->sunEventHm(
                    self::sunEventName((string) ($cond['end'] ?? 'sunrise')),
                    $now,
                    (float) $coords['latitude'],
                    (float) $coords['longitude'],
                    0,
                    $local->getTimezone()
                );
                if ($startHm === null || $endHm === null) {
                    return false;
                }
                if (!self::hmInWindow($hm, $startHm, $endHm)) {
                    return false;
                }
                continue;
            }
            if ($type === 'threshold') {
                $currVal = $this->thresholdValue($cond, $curr);
                if ($currVal === null || !$this->thresholdCompare($cond, $currVal)) {
                    return false;
                }
                continue;
            }
            if ($type === 'robot') {
                if (!$this->robotCurrentlyTrue($cond, $curr)) {
                    return false;
                }
                continue;
            }
            if ($type === 'vestaboard_night') {
                if (!$this->vestaboardNightCurrentlyTrue($cond, $curr)) {
                    return false;
                }
                continue;
            }
            if ($type === 'device') {
                $row = $curr[(string) ($cond['id'] ?? '')] ?? null;
                if ($row === null) {
                    return false;
                }
                $want = (string) ($cond['state'] ?? '');
                $within = (int) ($cond['within_sec'] ?? 0);
                $for = (int) ($cond['for_sec'] ?? 0);
                $ok = match ($want) {
                    'on' => $row['on'] === true,
                    'off' => $row['on'] === false,
                    'open' => $row['open'] === true,
                    'closed' => $row['open'] === false,
                    'motion' => $this->deviceMotionWithin($row, $within, $now),
                    'no_motion' => $this->deviceNoMotionFor($row, $for, $now),
                    'person', 'vehicle', 'animal', 'package', 'line_crossing' => $this->deviceDetectWithin($row, $want, $within, $now),
                    default => false,
                };
                if (!$ok) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Live motion, or last motion_at still inside the look-back window.
     *
     * @param array<string, mixed> $row
     */
    private function deviceMotionWithin(array $row, int $withinSec, int $now): bool
    {
        if ($row['motion'] === true) {
            return true;
        }
        if ($withinSec <= 0) {
            return false;
        }
        $at = (int) ($row['motion_at'] ?? 0);
        if ($at <= 0) {
            return false;
        }

        return ($now - $at) <= $withinSec;
    }

    /**
     * Live smart detection, or last detect_*_at still inside the look-back window.
     *
     * @param array<string, mixed> $row
     */
    private function deviceDetectWithin(array $row, string $kind, int $withinSec, int $now): bool
    {
        if (!in_array($kind, self::DETECT_EVENTS, true)) {
            return false;
        }
        if (($row[$kind] ?? false) === true) {
            return true;
        }
        if ($withinSec <= 0) {
            return false;
        }
        $at = (int) ($row['detect_' . $kind . '_at'] ?? 0);
        if ($at <= 0) {
            return false;
        }

        return ($now - $at) <= $withinSec;
    }

    /**
     * Live no-motion, or last motion_at at least for_sec ago (and not detecting now).
     *
     * @param array<string, mixed> $row
     */
    private function deviceNoMotionFor(array $row, int $forSec, int $now): bool
    {
        if ($row['motion'] !== false) {
            return false;
        }
        if ($forSec <= 0) {
            return true;
        }
        $at = (int) ($row['motion_at'] ?? 0);
        if ($at <= 0) {
            return false;
        }

        return ($now - $at) >= $forSec;
    }

    /**
     * @param list<array<string, mixed>> $actions
     * @param array{via?: string, name?: string} $trigger
     * @return array<string, mixed>
     */
    private function runActions(array $actions, array $trigger = []): array
    {
        $home = new YarboHome($this->projectRoot);
        $run = function () use ($home, $actions): array {
            $store = $home->load();
            $names = is_array($store['names'] ?? null) ? $store['names'] : [];
            $errors = [];
            $pulses = [];
            $rest = [];
            foreach ($actions as $action) {
                if (!is_array($action)) {
                    continue;
                }
                if ((string) ($action['command'] ?? '') === 'pulse'
                    && ($action['kind'] ?? '') !== 'scene'
                    && ($action['kind'] ?? '') !== 'yarbo'
                    && ($action['kind'] ?? '') !== 'lymow') {
                    $pulses[] = $action;
                } else {
                    $rest[] = $action;
                }
            }
            // Overlap independent device Thens (and expand scenes) so walking
            // room-to-room does not await each rule's lights one-by-one in PHP.
            $result = $this->runActionsOverlapped($home, $rest);
            if (!($result['ok'] ?? false)) {
                foreach (($result['errors'] ?? []) as $err) {
                    if (is_string($err) && $err !== '') {
                        $errors[] = $err;
                    }
                }
                if ($errors === []) {
                    $errors[] = (string) ($result['error'] ?? 'failed');
                }
            }
            if ($pulses !== []) {
                // One wave job for every Pulse Then — never spawn N processes for N lights.
                $result = $this->runPulseBatch($home, $pulses);
                if (!($result['ok'] ?? false)) {
                    $errors[] = (string) ($result['error'] ?? 'pulse failed');
                }
            }
            if ($errors !== []) {
                return ['ok' => false, 'error' => $errors[0]];
            }

            return ['ok' => true];
        };
        $via = trim((string) ($trigger['via'] ?? ''));
        if ($via === '') {
            return $run();
        }

        return $home->withTrigger($via, (string) ($trigger['name'] ?? ''), $run);
    }

    /**
     * @param array<string, mixed> $action
     * @param array<string, string> $names
     */
    private function namedActionError(array $action, string $error, array $names): string
    {
        $error = trim($error);
        if ($error === '') {
            $error = 'failed';
        }
        if (($action['kind'] ?? '') === 'scene') {
            $label = $names['scene:' . ($action['id'] ?? '')] ?? $names[(string) ($action['id'] ?? '')] ?? '';
        } elseif (($action['kind'] ?? '') === 'yarbo') {
            $label = 'Yarbo';
        } elseif (($action['kind'] ?? '') === 'lymow') {
            $label = 'Lymow';
        } else {
            $label = $names[(string) ($action['id'] ?? '')] ?? '';
        }
        $label = trim((string) $label);
        if ($label === '' || str_contains($error, $label)) {
            return $error;
        }

        return $label . ': ' . $error;
    }

    /**
     * @param array<string, mixed> $rule
     */
    private function syncDelayedForRule(array $rule): void
    {
        $id = (string) ($rule['id'] ?? '');
        if ($id === '') {
            return;
        }
        $state = $this->loadState();
        if (!isset($state['delayed'][$id]) || !is_array($state['delayed'][$id])) {
            return;
        }
        $now = time();
        $jobs = $this->offFollowJobs($rule, $now, $state);
        if (empty($rule['enabled']) || $jobs === []) {
            unset($state['delayed'][$id]);
            $this->writeState($state);

            return;
        }
        $existing = $state['delayed'][$id];
        $list = isset($existing['at']) ? [$existing] : (array_is_list($existing) ? $existing : [$existing]);
        $isSun = self::normalizeOffAtSun($rule['off_at_sun'] ?? null) !== null;
        foreach ($jobs as $i => $job) {
            if ($isSun) {
                // Keep the absolute sun deadline from offFollowJobs.
                continue;
            }
            if (isset($list[$i]['at'])) {
                $jobs[$i]['at'] = (int) $list[$i]['at'];
            } else {
                $jobs[$i]['at'] = $now + (int) ($job['at'] ?? 0);
            }
        }
        $state['delayed'][$id] = $jobs;
        $this->writeState($state);
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, mixed> $rule
     */
    private function queueOffAfter(array &$state, array $rule, int $now): void
    {
        $id = (string) ($rule['id'] ?? '');
        $jobs = $this->offFollowJobs($rule, $now, $state);
        if ($id === '' || $jobs === []) {
            unset($state['delayed'][$id]);

            return;
        }
        if (!isset($state['delayed']) || !is_array($state['delayed'])) {
            $state['delayed'] = [];
        }
        $state['delayed'][$id] = $jobs;
    }

    /**
     * Timer or next sunset/sunrise follow-ups (mutually exclusive with off_when_false).
     *
     * @param array<string, mixed> $rule
     * @param array<string, mixed> $state
     * @return list<array{at: int, actions: list<array<string, mixed>>}>
     */
    private function offFollowJobs(array $rule, int $now, array $state = []): array
    {
        $timer = $this->offAfterJobs($rule, $now, $state);
        if ($timer !== []) {
            return $timer;
        }

        return $this->offAtSunJobs($rule, $now, $state);
    }

    /**
     * @param array<string, mixed> $rule
     * @param array<string, mixed> $state
     * @return list<array{at: int, actions: list<array<string, mixed>>}>
     */
    private function offAfterJobs(array $rule, int $now, array $state = []): array
    {
        if (self::normalizeOffAtSun($rule['off_at_sun'] ?? null) !== null) {
            return [];
        }
        $ruleSec = (int) ($rule['off_after_sec'] ?? 0);
        $jobs = [];
        foreach (is_array($rule['actions'] ?? null) ? $rule['actions'] : [] as $action) {
            if (!is_array($action)) {
                continue;
            }
            $sec = (int) ($action['off_after_sec'] ?? 0);
            if ($sec <= 0) {
                $sec = $ruleSec;
            }
            $follow = $this->followUpActions($rule, [$action], $state);
            if ($sec <= 0 || $follow === []) {
                continue;
            }
            $jobs[] = ['at' => $now + $sec, 'actions' => $follow];
        }

        return $jobs;
    }

    /**
     * @param array<string, mixed> $rule
     * @param array<string, mixed> $state
     * @return list<array{at: int, actions: list<array<string, mixed>>}>
     */
    private function offAtSunJobs(array $rule, int $now, array $state = []): array
    {
        $sun = self::normalizeOffAtSun($rule['off_at_sun'] ?? null);
        if ($sun === null) {
            return [];
        }
        $follow = $this->followUpActions(
            $rule,
            is_array($rule['actions'] ?? null) ? $rule['actions'] : [],
            $state
        );
        if ($follow === []) {
            return [];
        }
        $at = $this->nextSunUnix($sun['event'], (int) $sun['offset_min'], $now);
        if ($at === null || $at <= $now) {
            return [];
        }

        return [['at' => $at, 'actions' => $follow]];
    }

    public function nextSunUnix(string $event, int $offsetMin, int $now): ?int
    {
        $event = self::sunEventName($event);
        $coords = $this->resolveCoords();
        $lat = $coords['latitude'] ?? null;
        $lon = $coords['longitude'] ?? null;
        if (!is_float($lat) && !is_int($lat)) {
            return null;
        }
        if (!is_float($lon) && !is_int($lon)) {
            return null;
        }
        $tz = new \DateTimeZone($this->timezoneName());
        for ($day = 0; $day <= 1; $day++) {
            $probe = $now + ($day * 86400);
            $hm = $this->sunEventHm($event, $probe, (float) $lat, (float) $lon, $offsetMin, $tz);
            if ($hm === null || !preg_match('/^(\d{2}):(\d{2})$/', $hm, $m)) {
                continue;
            }
            $local = (new \DateTimeImmutable('@' . $probe))->setTimezone($tz);
            $at = $local->setTime((int) $m[1], (int) $m[2], 0)->getTimestamp();
            if ($at > $now) {
                return $at;
            }
        }

        return null;
    }

    /**
     * @param list<array<string, mixed>> $actions
     * @return list<array<string, mixed>>
     */
    private function offActions(array $actions): array
    {
        $out = [];
        foreach ($actions as $action) {
            if (!is_array($action)) {
                continue;
            }
            if (($action['kind'] ?? '') === 'scene') {
                $cmd = (string) ($action['command'] ?? 'run');
                if ($cmd === 'stop') {
                    continue;
                }
                $out[] = ['kind' => 'scene', 'id' => (string) $action['id'], 'command' => 'stop'];
                continue;
            }
            if (($action['kind'] ?? '') === 'yarbo' || ($action['kind'] ?? '') === 'lymow') {
                continue;
            }
            $cmd = (string) ($action['command'] ?? 'on');
            if ($cmd === 'pulse') {
                continue;
            }
            if (in_array($cmd, ['off', 'unlock', 'lock', 'open', 'close', 'stop'], true)) {
                continue;
            }
            $id = (string) ($action['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $out[] = ['kind' => 'device', 'id' => $id, 'command' => 'off'];
        }

        return $out;
    }

    /**
     * Device / scene targets that After Then can turn off or restore.
     *
     * @param list<array<string, mixed>> $actions
     * @return list<string>
     */
    private function followUpTargets(array $actions): array
    {
        $ids = [];
        foreach ($this->offActions($actions) as $action) {
            $id = trim((string) ($action['id'] ?? ''));
            if ($id !== '') {
                $ids[$id] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Off or restore-previous follow-up actions for a rule.
     *
     * @param array<string, mixed> $rule
     * @param list<array<string, mixed>> $actions
     * @param array<string, mixed> $state
     * @return list<array<string, mixed>>
     */
    private function followUpActions(array $rule, array $actions, array $state = []): array
    {
        if (empty($rule['resume_previous'])) {
            return $this->offActions($actions);
        }
        $ruleId = (string) ($rule['id'] ?? '');
        $looks = [];
        if ($ruleId !== '' && isset($state['resume'][$ruleId]) && is_array($state['resume'][$ruleId])) {
            $looks = is_array($state['resume'][$ruleId]['looks'] ?? null)
                ? $state['resume'][$ruleId]['looks']
                : [];
        }
        $out = [];
        foreach ($this->expandThenDeviceIds($actions) as $deviceId) {
            $look = is_array($looks[$deviceId] ?? null) ? $looks[$deviceId] : ['on' => false];
            foreach ($this->restoreActionsFromLook($deviceId, $look) as $action) {
                $out[] = $action;
            }
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $actions
     * @return list<string>
     */
    private function expandThenDeviceIds(array $actions): array
    {
        $home = new YarboHome($this->projectRoot);
        $ids = [];
        foreach ($actions as $action) {
            if (!is_array($action)) {
                continue;
            }
            $kind = (string) ($action['kind'] ?? 'device');
            if ($kind === 'yarbo' || $kind === 'lymow') {
                continue;
            }
            $cmd = (string) ($action['command'] ?? ($kind === 'scene' ? 'run' : 'on'));
            if (in_array($cmd, ['off', 'stop', 'unlock', 'lock', 'open', 'close', 'pulse'], true)) {
                continue;
            }
            if ($kind === 'scene') {
                $sceneId = trim((string) ($action['id'] ?? ''));
                if ($sceneId === '') {
                    continue;
                }
                foreach ($home->load()['scenes'] ?? [] as $scene) {
                    if (!is_array($scene) || (string) ($scene['id'] ?? '') !== $sceneId) {
                        continue;
                    }
                    foreach (is_array($scene['actions'] ?? null) ? $scene['actions'] : [] as $member) {
                        if (!is_array($member)) {
                            continue;
                        }
                        $memberId = trim((string) ($member['id'] ?? ''));
                        if ($memberId !== '') {
                            $ids[$memberId] = true;
                        }
                    }
                }
                continue;
            }
            $id = trim((string) ($action['id'] ?? ''));
            if ($id !== '') {
                $ids[$id] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * @param list<array<string, mixed>> $actions
     * @param array<string, mixed> $state
     */
    private function storeResumeSnapshot(array &$state, string $ruleId, array $actions): void
    {
        if ($ruleId === '') {
            return;
        }
        $home = new YarboHome($this->projectRoot);
        $adaptive = array_fill_keys($home->adaptiveDeviceIds(), true);
        $looks = [];
        foreach ($this->expandThenDeviceIds($actions) as $deviceId) {
            $look = $home->capturePulseLook($deviceId);
            if (isset($adaptive[$deviceId])) {
                $look['adaptive'] = true;
            }
            $looks[$deviceId] = $look;
        }
        if (!isset($state['resume']) || !is_array($state['resume'])) {
            $state['resume'] = [];
        }
        $state['resume'][$ruleId] = [
            'at' => time(),
            'looks' => $looks,
        ];
    }

    /**
     * @param array<string, mixed> $look
     * @return list<array<string, mixed>>
     */
    private function restoreActionsFromLook(string $id, array $look): array
    {
        $id = trim($id);
        if ($id === '') {
            return [];
        }
        if (empty($look['on'])) {
            return [['kind' => 'device', 'id' => $id, 'command' => 'off']];
        }
        $action = ['kind' => 'device', 'id' => $id, 'command' => 'on'];
        if (isset($look['brightness']) && is_numeric($look['brightness'])) {
            $action['brightness'] = max(1, min(100, (int) $look['brightness']));
        }
        $hex = isset($look['hex']) ? YarboHome::normalizeHexValue((string) $look['hex']) : null;
        if ($hex !== null) {
            $action['hex'] = $hex;
        } elseif (isset($look['kelvin']) && is_numeric($look['kelvin'])) {
            $action['kelvin'] = max(1500, min(8000, (int) $look['kelvin']));
        }
        if (!empty($look['adaptive'])) {
            $action['adaptive'] = true;
        }

        return [$action];
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, array<string, mixed>> $enabledById
     * @param array<string, array<string, mixed>> $curr
     * @param list<string> $errors
     * @return list<string>
     */
    /**
     * After Then has run, turn those devices/scenes off once When (and Only if) stays false.
     *
     * @param array<string, mixed> $state
     * @param list<array<string, mixed>> $enabled
     * @param array<string, array<string, mixed>> $enabledById
     * @param array<string, array<string, mixed>> $prev
     * @param array<string, array<string, mixed>> $curr
     * @param array{latitude: ?float, longitude: ?float, source: ?string} $coords
     * @param list<string> $errors
     * @return list<string>
     */
    private function releaseWhenFalse(
        array &$state,
        array $enabled,
        array $enabledById,
        array $prev,
        array &$curr,
        int $now,
        \DateTimeImmutable $local,
        string $today,
        string $hm,
        int $dow,
        array $coords,
        array &$errors
    ): array {
        if (!isset($state['latched']) || !is_array($state['latched'])) {
            $state['latched'] = [];
        }
        if (!isset($state['release']) || !is_array($state['release'])) {
            $state['release'] = [];
        }
        foreach (array_keys($state['latched']) as $id) {
            $id = (string) $id;
            if (!isset($enabledById[$id]) || empty($enabledById[$id]['off_when_false'])) {
                unset($state['latched'][$id], $state['release'][$id]);
            }
        }
        $turnedOff = [];
        foreach ($enabled as $rule) {
            if (!is_array($rule) || empty($rule['off_when_false'])) {
                continue;
            }
            $id = (string) ($rule['id'] ?? '');
            if ($id === '' || empty($state['latched'][$id])) {
                unset($state['release'][$id]);
                continue;
            }
            $armed = $this->whenLevelTrue($rule, $prev, $curr, $state, $now, $local, $today, $hm, $dow, $coords)
                && $this->conditionsPass($rule['conditions'] ?? [], $curr, $hm, $dow, $now, $local, $coords);
            if ($armed) {
                unset($state['release'][$id]);
                continue;
            }
            $holdSec = (int) ($rule['hold_sec'] ?? 0);
            if (!$this->releaseShouldFire($state, $id, $holdSec, $now)) {
                continue;
            }
            $follow = $this->followUpActions($rule, $rule['actions'] ?? [], $state);
            unset($state['latched'][$id], $state['release'][$id], $state['delayed'][$id], $state['resume'][$id]);
            if ($follow === []) {
                continue;
            }
            $result = $this->runActions($follow, [
                'via' => 'automation',
                'name' => (string) ($rule['name'] ?? ''),
            ]);
            if (!($result['ok'] ?? false)) {
                $errors[] = (string) ($result['error'] ?? 'failed');
            }
            $curr = $this->applyActionSnapshot($curr, $follow);
            $turnedOff[] = $id;
        }

        return $turnedOff;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function releaseShouldFire(array &$state, string $id, int $holdSec, int $now): bool
    {
        if (!isset($state['release']) || !is_array($state['release'])) {
            $state['release'] = [];
        }
        $since = (int) (($state['release'][$id]['since'] ?? 0));
        if ($since <= 0) {
            $state['release'][$id] = ['since' => $now];

            return $holdSec <= 0;
        }

        return $holdSec <= 0 || ($now - $since) >= $holdSec;
    }

    /**
     * @param array<string, mixed> $state
     * @param array<string, array<string, mixed>> $enabledById
     * @param array<string, array<string, mixed>> $curr
     * @param list<string> $errors
     * @return list<string>
     */
    private function flushDelayed(array &$state, int $now, array $enabledById, array &$curr, array &$errors): array
    {
        $turnedOff = [];
        if (!isset($state['delayed']) || !is_array($state['delayed'])) {
            $state['delayed'] = [];

            return $turnedOff;
        }
        foreach ($state['delayed'] as $id => $job) {
            $id = (string) $id;
            if (!is_array($job) || !isset($enabledById[$id])) {
                unset($state['delayed'][$id]);
                continue;
            }
            $jobs = isset($job['at']) ? [$job] : (array_is_list($job) ? $job : [$job]);
            $keep = [];
            $did = false;
            foreach ($jobs as $one) {
                if (!is_array($one)) {
                    continue;
                }
                $at = (int) ($one['at'] ?? 0);
                if ($at <= 0 || $now < $at) {
                    $keep[] = $one;
                    continue;
                }
                $actions = is_array($one['actions'] ?? null) ? $one['actions'] : [];
                $result = $this->runActions($actions, [
                    'via' => 'automation',
                    'name' => (string) ($enabledById[$id]['name'] ?? ''),
                ]);
                if (!($result['ok'] ?? false)) {
                    $errors[] = (string) ($result['error'] ?? 'failed');
                }
                $curr = $this->applyActionSnapshot($curr, $actions);
                $did = true;
            }
            if ($did) {
                $turnedOff[] = $id;
                if ($keep === []) {
                    unset($state['resume'][$id]);
                }
            }
            if ($keep === []) {
                unset($state['delayed'][$id]);
            } else {
                $state['delayed'][$id] = $keep;
            }
        }

        return $turnedOff;
    }

    /**
     * Overlap device Then commands (and run scenes, which themselves overlap).
     *
     * @param list<array<string, mixed>> $actions
     * @return array{ok: bool, error?: string, errors?: list<string>}
     */
    private function runActionsOverlapped(YarboHome $home, array $actions): array
    {
        if ($actions === []) {
            return ['ok' => true];
        }
        if ($this->commandHandler !== null) {
            $errors = [];
            $store = $home->load();
            $names = is_array($store['names'] ?? null) ? $store['names'] : [];
            foreach ($actions as $action) {
                if (!is_array($action)) {
                    continue;
                }
                $result = $this->runOneAction($home, $action);
                if (!($result['ok'] ?? false)) {
                    $errors[] = $this->namedActionError($action, (string) ($result['error'] ?? 'failed'), $names);
                }
            }

            return $errors === []
                ? ['ok' => true]
                : ['ok' => false, 'error' => $errors[0], 'errors' => $errors];
        }
        $store = $home->load();
        $names = is_array($store['names'] ?? null) ? $store['names'] : [];
        $errors = [];
        $wave1 = [];
        $wave2 = [];
        $wave3 = [];
        $special = [];
        foreach ($actions as $action) {
            if (!is_array($action)) {
                continue;
            }
            $kind = (string) ($action['kind'] ?? '');
            if ($kind === 'yarbo' || $kind === 'lymow' || $kind === 'scene') {
                $special[] = $action;
                continue;
            }
            if (!empty($action['adaptive']) && empty($action['adaptive_tick'])) {
                $id = trim((string) ($action['id'] ?? ''));
                if ($id !== '') {
                    $home->addAdaptiveExtra($id);
                }
            }
            $cmd = (string) ($action['command'] ?? 'on');
            if ($cmd === 'lock') {
                $cmd = 'unlock';
            }
            $deviceKind = strtolower(trim((string) ($action['device_kind'] ?? '')));
            if ($deviceKind === 'tv' || str_starts_with((string) ($action['id'] ?? ''), YarboHisense::ID_PREFIX)) {
                $special[] = $action;
                continue;
            }
            if (in_array($cmd, ['on', 'brightness', 'color', 'color_temp', 'setpoint'], true)) {
                [$first, $second, $third] = $this->deviceLookPayloads($home, $action);
                foreach ($first as $payload) {
                    $wave1[] = $payload;
                }
                foreach ($second as $payload) {
                    $wave2[] = $payload;
                }
                foreach ($third as $payload) {
                    $wave3[] = $payload;
                }
                continue;
            }
            $wave1[] = [
                'id' => (string) ($action['id'] ?? ''),
                'command' => $cmd,
                'batch' => true,
            ];
        }
        // Scenes / robots first (scenes already fan out in parallel).
        foreach ($special as $action) {
            $result = $this->runOneAction($home, $action);
            if (!($result['ok'] ?? false)) {
                $errors[] = $this->namedActionError($action, (string) ($result['error'] ?? 'failed'), $names);
            }
        }
        foreach ([$wave1, $wave2, $wave3] as $wave) {
            if ($wave === []) {
                continue;
            }
            $result = $home->commandBatch($wave, 'Then');
            if (!($result['ok'] ?? false)) {
                $errors[] = (string) ($result['error'] ?? $result['warning'] ?? 'failed');
            }
        }

        return $errors === []
            ? ['ok' => true]
            : ['ok' => false, 'error' => $errors[0], 'errors' => $errors];
    }

    /**
     * Split a Then look into primary + follow-up Matter payloads (brightness
     * alone turns the light on — skips a separate On CHIP round-trip).
     *
     * @param array<string, mixed> $action
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: list<array<string, mixed>>}
     */
    private function deviceLookPayloads(YarboHome $home, array $action): array
    {
        $id = (string) ($action['id'] ?? '');
        $caps = $home->deviceControlCaps($id);
        $kind = strtolower(trim((string) ($action['device_kind'] ?? '')));
        if ($kind === '') {
            $kind = $caps['kind'];
        }
        $first = [];
        $second = [];
        $third = [];
        if ($kind === 'heater') {
            $celsius = $action['celsius'] ?? $action['heating_setpoint'] ?? null;
            if ($celsius !== null && $celsius !== '') {
                $first[] = [
                    'id' => $id,
                    'command' => 'setpoint',
                    'celsius' => (float) $celsius,
                    'batch' => true,
                ];
            } else {
                $first[] = ['id' => $id, 'command' => 'on', 'batch' => true];
            }

            return [$first, $second, $third];
        }
        $acceptKind = $kind !== '' ? $kind : null;
        $cmd = strtolower(trim((string) ($action['command'] ?? 'on')));
        $wantBright = null;
        if (YarboHome::deviceAcceptsCommand($id, 'brightness', $acceptKind)
            && in_array($cmd, ['on', 'brightness'], true)) {
            if (array_key_exists('brightness', $action) && $action['brightness'] !== null && $action['brightness'] !== '') {
                $wantBright = max(1, min(100, (int) $action['brightness']));
            } elseif ($cmd === 'on' || $cmd === 'brightness') {
                $wantBright = 100;
            }
        }
        $hex = trim((string) ($action['hex'] ?? $action['color_hex'] ?? ''));
        if ($hex !== '' && !$caps['colorable']) {
            $hex = '';
        }
        $kelvin = 0;
        if (isset($action['kelvin']) && $action['kelvin'] !== '') {
            $kelvin = (int) $action['kelvin'];
        } elseif (isset($action['color_temp']) && $action['color_temp'] !== '') {
            $kelvin = (int) $action['color_temp'];
        }
        $adaptive = !empty($action['adaptive']);
        if ($adaptive) {
            $hex = '';
            if ($kelvin <= 0) {
                $kelvin = $home->adaptiveKelvinForDevice($id);
            }
        } elseif ($kelvin > 0 && !$caps['color_ct'] && !$caps['colorable']) {
            $kelvin = 0;
        }
        $hadColor = false;
        if ($hex !== '' && YarboHome::deviceAcceptsCommand($id, 'color', $acceptKind)) {
            $first[] = ['id' => $id, 'command' => 'on', 'batch' => true];
            $second[] = ['id' => $id, 'command' => 'color', 'hex' => $hex, 'batch' => true];
            $hadColor = true;
        } elseif ($kelvin > 0 && ($adaptive || $caps['color_ct'] || $caps['colorable'])) {
            // CT / adaptive alone — Matter colour-temp turns the load on.
            $payload = [
                'id' => $id,
                'command' => !empty($caps['color_ct']) ? 'color_temp' : 'color',
                'batch' => true,
            ];
            if (!empty($caps['color_ct'])) {
                $payload['kelvin'] = $kelvin;
            } else {
                $payload['hex'] = YarboHome::kelvinToHex($kelvin);
            }
            if ($adaptive) {
                $payload['adaptive'] = true;
            }
            $first[] = $payload;
            $hadColor = true;
        }
        if ($wantBright !== null) {
            $level = [
                'id' => $id,
                'command' => 'brightness',
                'brightness' => $wantBright,
                'batch' => true,
            ];
            // Level last so colour / Time of day cannot leave the bulb dim.
            if ($hadColor) {
                $third[] = $level;
            } else {
                $first[] = $level;
            }
        } elseif ($first === []) {
            $first[] = ['id' => $id, 'command' => 'on', 'batch' => true];
        }

        return [$first, $second, $third];
    }

    /**
     * @param array<string, mixed> $action
     * @return array<string, mixed>
     */
    private function runOneAction(YarboHome $home, array $action): array
    {
        if (($action['kind'] ?? '') === 'yarbo') {
            return $this->runYarboAction($action);
        }
        if (($action['kind'] ?? '') === 'lymow') {
            return $this->runLymowAction($action);
        }
        if ((string) ($action['command'] ?? '') === 'pulse') {
            return $this->runPulseAction($home, $action);
        }
        if (!empty($action['adaptive']) && empty($action['adaptive_tick'])
            && ($action['kind'] ?? '') !== 'scene'
            && ($action['kind'] ?? '') !== 'yarbo'
            && ($action['kind'] ?? '') !== 'lymow') {
            $id = trim((string) ($action['id'] ?? ''));
            if ($id !== '') {
                $home->addAdaptiveExtra($id);
            }
        }
        if ($this->commandHandler !== null) {
            return ($this->commandHandler)($action);
        }
        if (($action['kind'] ?? '') === 'scene') {
            $cmd = (string) ($action['command'] ?? 'run');

            return $cmd === 'stop'
                ? $home->stopScene((string) $action['id'])
                : $home->runScene((string) $action['id']);
        }
        $cmd = (string) ($action['command'] ?? 'on');
        if ($cmd === 'lock') {
            $cmd = 'unlock';
        }
        $deviceKind = strtolower(trim((string) ($action['device_kind'] ?? '')));
        if ($deviceKind === 'tv' || str_starts_with((string) ($action['id'] ?? ''), YarboHisense::ID_PREFIX)) {
            $payload = [
                'id' => (string) ($action['id'] ?? ''),
                'command' => $cmd,
                'kind' => 'tv',
            ];
            if (trim((string) ($action['input'] ?? '')) !== '') {
                $payload['input'] = (string) $action['input'];
            }

            return $home->command($payload);
        }
        if (in_array($cmd, ['on', 'brightness', 'color', 'color_temp', 'setpoint'], true)) {
            return $this->runDeviceLook($home, $action);
        }
        $payload = ['id' => (string) $action['id'], 'command' => $cmd];

        return $home->command($payload);
    }

    /**
     * @param array<string, mixed> $action
     * @return array<string, mixed>
     */
    private function runYarboAction(array $action): array
    {
        $hub = new YarboHub($this->projectRoot);
        if (!$hub->enabled(YarboHub::MODULE_YARBO)) {
            return ['ok' => false, 'error' => 'Turn on the Yarbo module first'];
        }
        $cmd = (string) ($action['command'] ?? '');
        if ($cmd === 'start_plan') {
            $planId = $action['plan_id'] ?? '';
            if ($planId === null || $planId === '') {
                return ['ok' => false, 'error' => 'Pick a work plan'];
            }
            $rainBlock = self::startPlanRainBlockMessage($this->projectRoot);
            if ($rainBlock !== null) {
                return ['ok' => false, 'error' => $rainBlock];
            }
        }
        if ($this->commandHandler !== null) {
            return ($this->commandHandler)($action);
        }
        try {
            $agent = YarboMqttAgentClient::fromEnv();

            return match ($cmd) {
                'start_plan' => $agent->startPlan($action['plan_id'], 0),
                'return_to_dock' => $agent->returnToDock(),
                'stop' => $agent->stop(),
                default => ['ok' => false, 'error' => 'Unknown Yarbo command'],
            };
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * @param array<string, mixed> $action
     * @return array<string, mixed>
     */
    private function runLymowAction(array $action): array
    {
        $hub = new YarboHub($this->projectRoot);
        if (!$hub->enabled(YarboHub::MODULE_LYMOW)) {
            return ['ok' => false, 'error' => 'Turn on the Lymow module first'];
        }
        $cmd = strtolower(trim((string) ($action['command'] ?? '')));
        if (!in_array($cmd, self::LYMOW_COMMANDS, true)) {
            return ['ok' => false, 'error' => 'Unknown Lymow command'];
        }
        $zones = YarboLymow::normalizeZoneIds($action['zones'] ?? $action['zone_ids'] ?? []);
        if ($cmd === 'start' && $zones === []) {
            return ['ok' => false, 'error' => 'Pick at least one Lymow zone'];
        }
        if ($this->commandHandler !== null) {
            return ($this->commandHandler)($action);
        }
        try {
            return (new YarboLymow($this->projectRoot))->sendCommand($cmd, $zones);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Flash a colour then restore on/off/scene look. Does not block the 1 Hz tick.
     *
     * @param array<string, mixed> $action
     * @return array<string, mixed>
     */
    private function runPulseAction(YarboHome $home, array $action): array
    {
        return $this->runPulseBatch($home, [$action]);
    }

    /**
     * Batch every Pulse Then into one wave worker (safe for ~100 lights).
     *
     * @param list<array<string, mixed>> $actions
     * @return array<string, mixed>
     */
    private function runPulseBatch(YarboHome $home, array $actions): array
    {
        $ids = [];
        foreach ($actions as $action) {
            $id = trim((string) ($action['id'] ?? ''));
            if ($id !== '') {
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return ['ok' => false, 'error' => 'Pick a light'];
        }
        // One states() for the whole batch — never capturePulseLook×N.
        $looks = $home->capturePulseLooks($ids);
        $lights = [];
        foreach ($actions as $action) {
            $id = trim((string) ($action['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $hex = YarboHome::normalizeHexValue((string) ($action['hex'] ?? $action['color_hex'] ?? YarboHome::PULSE_HEX_DEFAULT))
                ?? YarboHome::PULSE_HEX_DEFAULT;
            $restore = $looks[$id] ?? ['on' => false];
            $restore = YarboHome::scrubPulseRestoreLook($restore, $hex);
            if (empty($restore['on'])) {
                $keepAdaptive = !empty($restore['adaptive']);
                $restore = ['on' => false];
                if ($keepAdaptive) {
                    $restore['adaptive'] = true;
                }
            }
            $lights[] = [
                'id' => $id,
                'hex' => $hex,
                'pulse_count' => YarboHome::normalizePulseCount(
                    $action['pulse_count'] ?? YarboHome::PULSE_COUNT_DEFAULT
                ),
                'restore' => $restore,
                'kind' => (string) ($action['device_kind'] ?? 'light'),
            ];
            if ($this->commandHandler !== null) {
                ($this->commandHandler)($action + ['restore' => $restore, 'command' => 'pulse']);
            }
        }
        if ($lights === []) {
            return ['ok' => false, 'error' => 'Pick a light'];
        }
        if ($this->commandHandler !== null) {
            return ['ok' => true, 'pulsing' => true, 'pulsed' => count($lights)];
        }
        $job = ['lights' => $lights];
        if ($this->spawnPulseJob($job)) {
            return ['ok' => true, 'pulsing' => true, 'pulsed' => count($lights)];
        }

        return $home->executePulse($job);
    }

    /**
     * @param array<string, mixed> $job
     */
    private function spawnPulseJob(array $job): bool
    {
        $script = $this->projectRoot . '/scripts/home_pulse.php';
        if (!is_file($script)) {
            return false;
        }
        $dir = $this->projectRoot . '/data';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        $path = $dir . '/home-pulse-' . bin2hex(random_bytes(4)) . '.json';
        $json = json_encode($job, JSON_UNESCAPED_SLASHES);
        if ($json === false || file_put_contents($path, $json . "\n", LOCK_EX) === false) {
            return false;
        }
        $php = PHP_BINARY !== '' ? PHP_BINARY : 'php';
        $log = $dir . '/home-pulse.log';
        $command = sprintf(
            'cd %s && %s %s --root=%s --job=%s >> %s 2>&1 < /dev/null &',
            escapeshellarg($this->projectRoot),
            escapeshellarg($php),
            escapeshellarg($script),
            escapeshellarg($this->projectRoot),
            escapeshellarg($path),
            escapeshellarg($log)
        );
        $descriptorSpec = [
            0 => ['pipe', 'r'],
            1 => ['file', $log, 'a'],
            2 => ['file', $log, 'a'],
        ];
        $process = @proc_open(
            ['bash', '-c', $command],
            $descriptorSpec,
            $pipes,
            $this->projectRoot
        );
        if (!is_resource($process)) {
            @unlink($path);

            return false;
        }
        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }
        proc_close($process);

        return true;
    }

    /**
     * On, plus brightness / colour / setpoint when the Then chip stored them.
     *
     * @param array<string, mixed> $action
     * @return array<string, mixed>
     */
    private function runDeviceLook(YarboHome $home, array $action): array
    {
        $id = (string) ($action['id'] ?? '');
        $caps = $home->deviceControlCaps($id);
        $kind = strtolower(trim((string) ($action['device_kind'] ?? '')));
        if ($kind === '') {
            $kind = $caps['kind'];
        }
        $isHeater = $kind === 'heater';
        $errors = [];
        $last = ['ok' => true];
        $celsius = $action['celsius'] ?? $action['heating_setpoint'] ?? null;
        if ($isHeater) {
            if ($celsius !== null && $celsius !== '') {
                $last = $home->command([
                    'id' => $id,
                    'command' => 'setpoint',
                    'celsius' => (float) $celsius,
                ]);
            } else {
                $last = $home->command(['id' => $id, 'command' => 'on']);
            }
            if (!($last['ok'] ?? false)) {
                return ['ok' => false, 'error' => (string) ($last['error'] ?? 'failed')];
            }

            return $last;
        }
        $acceptKind = $kind !== '' ? $kind : null;
        $sent = false;
        $cmd = strtolower(trim((string) ($action['command'] ?? 'on')));
        // Then → On means full brightness unless the chip set another %. Colour / Time of day
        // used to run after a bare On and left IKEA drivers on the last dim level.
        $wantBright = null;
        if (YarboHome::deviceAcceptsCommand($id, 'brightness', $acceptKind)
            && in_array($cmd, ['on', 'brightness'], true)) {
            if (array_key_exists('brightness', $action) && $action['brightness'] !== null && $action['brightness'] !== '') {
                $wantBright = max(1, min(100, (int) $action['brightness']));
            } elseif ($cmd === 'on' || $cmd === 'brightness') {
                $wantBright = 100;
            }
        }
        $hex = trim((string) ($action['hex'] ?? $action['color_hex'] ?? ''));
        if ($hex !== '' && !$caps['colorable']) {
            $hex = '';
        }
        $kelvin = 0;
        if (isset($action['kelvin']) && $action['kelvin'] !== '') {
            $kelvin = (int) $action['kelvin'];
        } elseif (isset($action['color_temp']) && $action['color_temp'] !== '') {
            $kelvin = (int) $action['color_temp'];
        }
        $adaptive = !empty($action['adaptive']);
        if ($adaptive) {
            $hex = '';
            if (empty($action['adaptive_tick'])) {
                $home->addAdaptiveExtra($id);
            }
            if ($kelvin <= 0) {
                $kelvin = $home->adaptiveKelvinForDevice($id);
            }
        } elseif ($kelvin > 0 && !$caps['color_ct'] && !$caps['colorable']) {
            $kelvin = 0;
        }
        if ($hex !== '' && YarboHome::deviceAcceptsCommand($id, 'color', $acceptKind)) {
            $last = $home->command(['id' => $id, 'command' => 'on']);
            $sent = true;
            if (!($last['ok'] ?? false)) {
                $errors[] = (string) ($last['error'] ?? 'failed');
            }
            $last = $home->command(['id' => $id, 'command' => 'color', 'hex' => $hex]);
            $sent = true;
            if (!($last['ok'] ?? false)) {
                $errors[] = (string) ($last['error'] ?? 'failed');
            }
        } elseif ($kelvin > 0 && ($adaptive || $caps['color_ct'] || $caps['colorable'])) {
            $last = $home->command(['id' => $id, 'command' => 'on']);
            $sent = true;
            if (!($last['ok'] ?? false)) {
                $errors[] = (string) ($last['error'] ?? 'failed');
            }
            $last = $home->commandAdaptiveColor($id, $kelvin, $adaptive, $caps);
            $sent = true;
            if (!($last['ok'] ?? false)) {
                $errors[] = (string) ($last['error'] ?? 'failed');
            } elseif ($adaptive) {
                $home->rememberAdaptiveApplied([$id => $kelvin]);
            }
        }
        // Apply level last so colour / Time of day cannot leave the bulb dim.
        if ($wantBright !== null) {
            $last = $home->command([
                'id' => $id,
                'command' => 'brightness',
                'brightness' => $wantBright,
            ]);
            $sent = true;
            if (!($last['ok'] ?? false)) {
                $errors[] = (string) ($last['error'] ?? 'failed');
            }
        } elseif (!$sent) {
            $last = $home->command(['id' => $id, 'command' => 'on']);
            if (!($last['ok'] ?? false)) {
                $errors[] = (string) ($last['error'] ?? 'failed');
            }
        }
        if ($errors !== []) {
            return ['ok' => false, 'error' => $errors[0]];
        }

        return $last;
    }

    /**
     * @param array<string, array<string, mixed>> $curr
     * @param list<array<string, mixed>> $actions
     * @return array<string, array<string, mixed>>
     */
    private function applyActionSnapshot(array $curr, array $actions): array
    {
        foreach ($actions as $action) {
            if (($action['kind'] ?? '') === 'scene'
                || ($action['kind'] ?? '') === 'yarbo'
                || ($action['kind'] ?? '') === 'lymow') {
                continue;
            }
            if ((string) ($action['command'] ?? '') === 'pulse') {
                continue;
            }
            $id = (string) ($action['id'] ?? '');
            if ($id === '') {
                continue;
            }
            if (!isset($curr[$id])) {
                $curr[$id] = ['on' => null, 'open' => null, 'motion' => null, 'temperature' => null, 'humidity' => null];
            }
            $cmd = (string) ($action['command'] ?? '');
            if (in_array($cmd, ['on', 'brightness', 'color', 'color_temp', 'setpoint'], true)) {
                $curr[$id]['on'] = true;
            } elseif ($cmd === 'off') {
                $curr[$id]['on'] = false;
            } elseif ($cmd === 'unlock' || $cmd === 'open') {
                $curr[$id]['open'] = true;
            } elseif ($cmd === 'close') {
                $curr[$id]['open'] = false;
            }
        }

        return $curr;
    }

    public function sunEventHm(
        string $event,
        int $now,
        float $lat,
        float $lon,
        int $offsetMin,
        \DateTimeZone $tz
    ): ?string {
        $local = (new \DateTimeImmutable('@' . $now))->setTimezone($tz);
        $noon = $local->setTime(12, 0)->getTimestamp();
        $info = @date_sun_info($noon, $lat, $lon);
        if (!is_array($info)) {
            return null;
        }
        $key = $event === 'sunrise' ? 'sunrise' : 'sunset';
        $ts = $info[$key] ?? false;
        if (!is_int($ts) || $ts <= 0) {
            return null;
        }
        $ts += $offsetMin * 60;

        return (new \DateTimeImmutable('@' . $ts))->setTimezone($tz)->format('H:i');
    }

    /**
     * @return array{latitude: ?float, longitude: ?float, source: ?string}
     */
    public function resolveCoords(): array
    {
        $store = $this->load();
        if ($store['latitude'] !== null && $store['longitude'] !== null) {
            return [
                'latitude' => $store['latitude'],
                'longitude' => $store['longitude'],
                'source' => 'saved',
            ];
        }
        $gps = $this->gpsFromMap();
        if ($gps !== null) {
            return $gps + ['source' => 'gps'];
        }
        $zone = $this->coordsFromTimezone();
        if ($zone !== null) {
            return $zone + ['source' => 'timezone'];
        }

        return ['latitude' => null, 'longitude' => null, 'source' => null];
    }

    /**
     * @return array{latitude: ?float, longitude: ?float, source: ?string}
     */
    public function findPanelCoords(): array
    {
        $gps = $this->gpsFromMap();
        if ($gps !== null) {
            return $gps + ['source' => 'gps'];
        }
        $ip = $this->locateFromPublicIp();
        if ($ip !== null) {
            return $ip + ['source' => 'ip'];
        }
        $zone = $this->coordsFromTimezone();
        if ($zone !== null) {
            return $zone + ['source' => 'timezone'];
        }

        return ['latitude' => null, 'longitude' => null, 'source' => null];
    }

    /**
     * @return array{latitude: float, longitude: float}|null
     */
    public function coordsFromTimezone(?string $name = null): ?array
    {
        $zone = $name ?? $this->timezoneName();
        if ($zone === '' || $zone === 'UTC' || str_starts_with($zone, 'Etc/')) {
            return null;
        }
        try {
            $tz = new \DateTimeZone($zone);
        } catch (\Exception) {
            return null;
        }
        $loc = $tz->getLocation();
        if (!is_array($loc)) {
            return null;
        }
        $lat = isset($loc['latitude']) ? (float) $loc['latitude'] : 0.0;
        $lon = isset($loc['longitude']) ? (float) $loc['longitude'] : 0.0;
        $cc = (string) ($loc['country_code'] ?? '');
        if ($cc === '' || $cc === '??' || ($lat == 0.0 && $lon == 0.0)) {
            return null;
        }

        return [
            'latitude' => round($lat, 4),
            'longitude' => round($lon, 4),
        ];
    }

    public static function sunEventName(string $raw): string
    {
        return strtolower(trim($raw)) === 'sunrise' ? 'sunrise' : 'sunset';
    }

    /**
     * @return array{latitude: float, longitude: float}|null
     */
    private function locateFromPublicIp(): ?array
    {
        $raw = $this->httpGetShort('http://ip-api.com/json/?fields=status,lat,lon');
        if ($raw === null) {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || ($decoded['status'] ?? '') !== 'success') {
            return null;
        }
        $lat = isset($decoded['lat']) && is_numeric($decoded['lat']) ? (float) $decoded['lat'] : null;
        $lon = isset($decoded['lon']) && is_numeric($decoded['lon']) ? (float) $decoded['lon'] : null;
        if ($lat === null || $lon === null || ($lat == 0.0 && $lon == 0.0)) {
            return null;
        }

        return [
            'latitude' => round($lat, 4),
            'longitude' => round($lon, 4),
        ];
    }

    private function httpGetShort(string $url): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 4,
                CURLOPT_FOLLOWLOCATION => true,
            ]);
            $raw = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (!is_string($raw) || $raw === '' || $code < 200 || $code >= 300) {
                return null;
            }

            return $raw;
        }
        $ctx = stream_context_create(['http' => ['timeout' => 4, 'ignore_errors' => true]]);
        $raw = @file_get_contents($url, false, $ctx);
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        return $raw;
    }

    /**
     * @return array{latitude: float, longitude: float}|null
     */
    private function gpsFromMap(): ?array
    {
        foreach (['/data/map-last.json', '/data/map-backup-last.json'] as $rel) {
            $path = $this->projectRoot . $rel;
            if (!is_file($path)) {
                continue;
            }
            $raw = json_decode((string) file_get_contents($path), true);
            if (!is_array($raw)) {
                continue;
            }
            $ref = $raw['gps_ref'] ?? null;
            if (!is_array($ref) && is_array($raw['data'] ?? null)) {
                $ref = $raw['data']['gps_ref'] ?? null;
            }
            if (is_array($ref)) {
                $extracted = YarboGeo::extractGpsRef($ref);
                if ($extracted !== null) {
                    return $extracted;
                }
            }
            $direct = YarboGeo::extractGpsRef($raw);
            if ($direct !== null) {
                return $direct;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadState(): array
    {
        $defaults = [
            'prev' => [],
            'held' => [],
            'hold' => [],
            'latched' => [],
            'release' => [],
            'resume' => [],
            'last_fire' => [],
            'then_error' => [],
            'day_slot' => [],
            'delayed' => [],
            'clock' => 0,
            'powerwall_at' => 0,
            'yarbo_at' => 0,
            'unifi_at' => 0,
            'sensors_at' => 0,
            'doors_at' => 0,
            'lights_at' => 0,
            'unifi_error' => '',
            'last_result' => ['at' => 0, 'fired' => [], 'errors' => []],
        ];
        if (!is_file($this->statePath())) {
            return $defaults;
        }
        $decoded = json_decode((string) file_get_contents($this->statePath()), true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        return [
            'prev' => is_array($decoded['prev'] ?? null) ? $decoded['prev'] : [],
            'held' => is_array($decoded['held'] ?? null) ? $decoded['held'] : [],
            'hold' => is_array($decoded['hold'] ?? null) ? $decoded['hold'] : [],
            'latched' => is_array($decoded['latched'] ?? null) ? $decoded['latched'] : [],
            'release' => is_array($decoded['release'] ?? null) ? $decoded['release'] : [],
            'resume' => is_array($decoded['resume'] ?? null) ? $decoded['resume'] : [],
            'last_fire' => is_array($decoded['last_fire'] ?? null) ? $decoded['last_fire'] : [],
            'then_error' => is_array($decoded['then_error'] ?? null) ? $decoded['then_error'] : [],
            'day_slot' => is_array($decoded['day_slot'] ?? null) ? $decoded['day_slot'] : [],
            'delayed' => is_array($decoded['delayed'] ?? null) ? $decoded['delayed'] : [],
            'clock' => (int) ($decoded['clock'] ?? 0),
            'powerwall_at' => (int) ($decoded['powerwall_at'] ?? 0),
            'yarbo_at' => (int) ($decoded['yarbo_at'] ?? 0),
            'unifi_at' => (int) ($decoded['unifi_at'] ?? 0),
            'sensors_at' => (int) ($decoded['sensors_at'] ?? 0),
            'doors_at' => (int) ($decoded['doors_at'] ?? 0),
            'lights_at' => (int) ($decoded['lights_at'] ?? 0),
            'unifi_error' => (string) ($decoded['unifi_error'] ?? ''),
            'last_result' => is_array($decoded['last_result'] ?? null) ? $decoded['last_result'] : $defaults['last_result'],
        ];
    }

    /**
     * @param array<string, mixed> $state
     */
    private function writeState(array $state): void
    {
        $dir = dirname($this->statePath());
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            file_put_contents($this->statePath(), $json . "\n", LOCK_EX);
        }
    }

    /**
     * @param array<string, mixed> $store
     */
    private function write(array $store): bool
    {
        $dir = dirname($this->storePath());
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        $json = json_encode([
            'latitude' => $store['latitude'] ?? null,
            'longitude' => $store['longitude'] ?? null,
            'timezone' => YarboVestaboard::normalizeTimezone((string) ($store['timezone'] ?? '')),
            'automations' => $store['automations'] ?? [],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return false;
        }
        // Atomic replace so a crash mid-write cannot leave an empty/partial file
        // (GPS + automations live here).
        $path = $this->storePath();
        $tmp = $path . '.tmp.' . getmypid();
        if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            @unlink($tmp);

            return false;
        }
        if (!@rename($tmp, $path)) {
            $ok = @copy($tmp, $path);
            @unlink($tmp);

            return $ok;
        }

        return true;
    }

    private static function optionalFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            return null;
        }
        $n = (float) $value;
        if ($n < -180 || $n > 180) {
            return null;
        }

        return $n;
    }

    private static function normalizeHm(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $value, $m) !== 1) {
            return null;
        }
        $h = (int) $m[1];
        $min = (int) $m[2];
        if ($h > 23 || $min > 59) {
            return null;
        }

        return sprintf('%02d:%02d', $h, $min);
    }

    private static function isUtcZone(string $zone): bool
    {
        return strcasecmp($zone, 'UTC') === 0 || strcasecmp($zone, 'Etc/UTC') === 0;
    }

    private static function usableTimezone(string $value): string
    {
        $zone = YarboVestaboard::normalizeTimezone($value);
        if ($zone === '' || self::isUtcZone($zone)) {
            return '';
        }

        return $zone;
    }

    /**
     * @return list<int>
     */
    private static function normalizeDays(mixed $days): array
    {
        if (!is_array($days)) {
            return [];
        }
        $out = [];
        foreach ($days as $day) {
            $n = (int) $day;
            if ($n >= 0 && $n <= 6) {
                $out[$n] = $n;
            }
        }
        sort($out);

        return array_values($out);
    }

    public static function hmInWindow(string $hm, string $start, string $end): bool
    {
        if ($start === $end) {
            return true;
        }
        if ($start < $end) {
            return $hm >= $start && $hm < $end;
        }

        return $hm >= $start || $hm < $end;
    }
}

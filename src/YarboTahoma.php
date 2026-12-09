<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Somfy TaHoma switch (and other Overkiz local gateways) on the LAN.
 * Uses Developer Mode token from the TaHoma app → local API on :8443.
 * Covers (shutters / awnings / screens) appear on Home with open/close/stop and % open when setClosure exists.
 */
final class YarboTahoma
{
    public const ID_PREFIX = 'tahoma:';
    public const KIND_COVER = 'cover';

    /** @var list<string> */
    private const COVER_UI = [
        'Awning',
        'Curtain',
        'ExteriorScreen',
        'ExteriorVenetianBlind',
        'GarageDoor',
        'Gate',
        'RollerShutter',
        'Screen',
        'Shutter',
        'SwingingShutter',
        'VenetianBlind',
        'Window',
        'PositionableWindow',
        'PositionableSlidingWindow',
        'PositionableTiltedWindow',
        'DropArmAwning',
        'AwningValance',
        'DiscreteAwning',
        'DynamicAwning',
        'DynamicCurtain',
        'DynamicExteriorVenetianBlind',
        'DynamicGarageDoor',
        'DynamicGate',
        'DynamicRollerShutter',
        'DynamicScreen',
        'DynamicShutter',
        'DynamicVenetianBlind',
        'AdjustableSlatsRollerShutter',
    ];

    /** @var callable|null */
    private $http;

    public function __construct(private readonly string $projectRoot)
    {
    }

    public function setHttp(?callable $http): void
    {
        $this->http = $http;
    }

    public function storePath(): string
    {
        return $this->projectRoot . '/data/tahoma.json';
    }

    public static function isHomeId(string $id): bool
    {
        return str_starts_with(trim($id), self::ID_PREFIX);
    }

    public static function idForDeviceUrl(string $deviceUrl): string
    {
        return self::ID_PREFIX . rawurlencode(trim($deviceUrl));
    }

    public static function deviceUrlFromId(string $id): string
    {
        $id = trim($id);
        if (!self::isHomeId($id)) {
            return '';
        }

        return rawurldecode(substr($id, strlen(self::ID_PREFIX)));
    }

    /**
     * Overkiz closure 0 = fully open, 100 = fully closed.
     * Home shows open % (100 − closure).
     */
    public static function openPctFromClosure(int|float|null $closure): ?int
    {
        if ($closure === null) {
            return null;
        }
        $c = (int) round((float) $closure);
        $c = max(0, min(100, $c));

        return 100 - $c;
    }

    public static function closureFromOpenPct(int|float|null $openPct): int
    {
        $o = (int) round((float) ($openPct ?? 0));
        $o = max(0, min(100, $o));

        return 100 - $o;
    }

    /**
     * @return array{
     *   host: string,
     *   pin: string,
     *   token: string,
     *   verify_ssl: bool,
     *   enabled: bool,
     *   devices: array<string, array<string, mixed>>,
     *   last_error: string,
     *   last_ok_at: int
     * }
     */
    public function load(): array
    {
        $defaults = [
            'host' => '',
            'pin' => '',
            'token' => '',
            'verify_ssl' => false,
            'enabled' => false,
            'devices' => [],
            'last_error' => '',
            'last_ok_at' => 0,
        ];
        $path = $this->storePath();
        if (!is_file($path)) {
            return $defaults;
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            return $defaults;
        }
        $out = $defaults;
        $out['host'] = trim((string) ($decoded['host'] ?? ''));
        $out['pin'] = self::normalizePin((string) ($decoded['pin'] ?? ''));
        $out['token'] = trim((string) ($decoded['token'] ?? ''));
        $out['verify_ssl'] = !empty($decoded['verify_ssl']);
        $out['enabled'] = !empty($decoded['enabled']);
        $out['last_error'] = (string) ($decoded['last_error'] ?? '');
        $out['last_ok_at'] = (int) ($decoded['last_ok_at'] ?? 0);
        $devices = [];
        if (isset($decoded['devices']) && is_array($decoded['devices'])) {
            foreach ($decoded['devices'] as $id => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $id = trim((string) ($row['id'] ?? $id));
                if ($id === '' || !self::isHomeId($id)) {
                    continue;
                }
                $devices[$id] = $row;
            }
        }
        $out['devices'] = $devices;

        return $out;
    }

    /**
     * @param array<string, mixed> $store
     */
    public function save(array $store): bool
    {
        $dir = dirname($this->storePath());
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $payload = [
            'host' => trim((string) ($store['host'] ?? '')),
            'pin' => self::normalizePin((string) ($store['pin'] ?? '')),
            'token' => trim((string) ($store['token'] ?? '')),
            'verify_ssl' => !empty($store['verify_ssl']),
            'enabled' => !empty($store['enabled']),
            'devices' => is_array($store['devices'] ?? null) ? $store['devices'] : [],
            'last_error' => (string) ($store['last_error'] ?? ''),
            'last_ok_at' => (int) ($store['last_ok_at'] ?? 0),
        ];

        return file_put_contents(
            $this->storePath(),
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
        ) !== false;
    }

    public static function normalizePin(string $pin): string
    {
        $digits = preg_replace('/\D+/', '', $pin) ?? '';
        if (strlen($digits) !== 12) {
            return trim($pin);
        }

        return substr($digits, 0, 4) . '-' . substr($digits, 4, 4) . '-' . substr($digits, 8, 4);
    }

    /**
     * Build local API base URL from host or gateway PIN.
     */
    public function endpointBase(?array $store = null): string
    {
        $store ??= $this->load();
        $host = trim((string) ($store['host'] ?? ''));
        $pin = self::normalizePin((string) ($store['pin'] ?? ''));
        if ($host === '' && $pin !== '') {
            $host = 'gateway-' . strtolower($pin) . '.local';
        }
        $host = preg_replace('#^https?://#i', '', $host) ?? $host;
        $host = rtrim($host, '/');
        if ($host === '') {
            return '';
        }
        if (!str_contains($host, ':')) {
            $host .= ':8443';
        }

        return 'https://' . $host . '/enduser-mobile-web/1/enduserAPI/';
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function saveSettings(array $input): array
    {
        $store = $this->load();
        if (array_key_exists('host', $input)) {
            $store['host'] = trim((string) $input['host']);
        }
        if (array_key_exists('pin', $input)) {
            $store['pin'] = self::normalizePin((string) $input['pin']);
        }
        if (array_key_exists('token', $input)) {
            $token = trim((string) $input['token']);
            if ($token !== '') {
                $store['token'] = $token;
            }
        }
        if (array_key_exists('verify_ssl', $input)) {
            $store['verify_ssl'] = !empty($input['verify_ssl']);
        }
        if (array_key_exists('enabled', $input)) {
            $store['enabled'] = !empty($input['enabled']);
        }
        if (($store['host'] === '' && $store['pin'] === '') || $store['token'] === '') {
            $store['enabled'] = false;
        }
        $this->save($store);

        return ['ok' => true, 'settings' => $this->publicSettings($store)];
    }

    /**
     * @return array<string, mixed>
     */
    public function publicSettings(?array $store = null): array
    {
        $store ??= $this->load();

        return [
            'host' => (string) ($store['host'] ?? ''),
            'pin' => (string) ($store['pin'] ?? ''),
            'has_token' => trim((string) ($store['token'] ?? '')) !== '',
            'verify_ssl' => !empty($store['verify_ssl']),
            'enabled' => !empty($store['enabled']),
            'endpoint' => $this->endpointBase($store),
            'device_count' => count($store['devices'] ?? []),
            'last_error' => (string) ($store['last_error'] ?? ''),
            'last_ok_at' => (int) ($store['last_ok_at'] ?? 0),
        ];
    }

    /**
     * Test login + pull cover devices from the gateway.
     *
     * @return array<string, mixed>
     */
    public function refresh(): array
    {
        $store = $this->load();
        if (trim((string) ($store['token'] ?? '')) === '' || $this->endpointBase($store) === '') {
            return [
                'ok' => false,
                'error' => 'Enter the TaHoma PIN or host and a Developer Mode token',
                'settings' => $this->publicSettings($store),
            ];
        }
        $result = $this->request('GET', 'setup/devices', null, $store);
        if (!($result['ok'] ?? false)) {
            $store['last_error'] = (string) ($result['error'] ?? 'Could not reach TaHoma');
            $this->save($store);

            return [
                'ok' => false,
                'error' => $store['last_error'],
                'settings' => $this->publicSettings($store),
            ];
        }
        $raw = $result['json'] ?? null;
        if (!is_array($raw)) {
            $store['last_error'] = 'TaHoma returned an unexpected device list';
            $this->save($store);

            return ['ok' => false, 'error' => $store['last_error'], 'settings' => $this->publicSettings($store)];
        }
        $prev = is_array($store['devices'] ?? null) ? $store['devices'] : [];
        $devices = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $mapped = $this->mapDevice($row, $prev);
            if ($mapped === null) {
                continue;
            }
            $devices[$mapped['id']] = $mapped;
        }
        $store['devices'] = $devices;
        $store['enabled'] = true;
        $store['last_error'] = '';
        $store['last_ok_at'] = time();
        $this->save($store);

        return [
            'ok' => true,
            'count' => count($devices),
            'devices' => array_values(array_map([$this, 'publicRow'], $devices)),
            'settings' => $this->publicSettings($store),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function homeRows(): array
    {
        $store = $this->load();
        if (empty($store['enabled'])) {
            return [];
        }
        $rows = [];
        foreach ($store['devices'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rows[] = $this->publicRow($row);
        }

        return $rows;
    }

    public function remove(string $id): bool
    {
        $id = trim($id);
        if ($id === '' || !self::isHomeId($id)) {
            return false;
        }
        $store = $this->load();
        if (!isset($store['devices'][$id])) {
            return false;
        }
        unset($store['devices'][$id]);
        $this->save($store);

        return true;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function command(string $id, string $action, array $input = []): array
    {
        $id = trim($id);
        $action = strtolower(trim($action));
        $store = $this->load();
        $row = is_array($store['devices'][$id] ?? null) ? $store['devices'][$id] : null;
        if ($row === null) {
            return ['ok' => false, 'error' => 'Unknown TaHoma device'];
        }
        $deviceUrl = (string) ($row['device_url'] ?? self::deviceUrlFromId($id));
        if ($deviceUrl === '') {
            return ['ok' => false, 'error' => 'Missing TaHoma device URL'];
        }
        $commands = $this->commandsForAction($row, $action, $input);
        if ($commands === null) {
            return ['ok' => false, 'error' => 'That action is not supported on this cover'];
        }
        $payload = [
            'label' => 'Yarbo Home',
            'actions' => [[
                'deviceURL' => $deviceUrl,
                'commands' => $commands,
            ]],
        ];
        $result = $this->request('POST', 'exec/apply', $payload, $store);
        if (!($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'error' => (string) ($result['error'] ?? 'TaHoma command failed'),
            ];
        }
        // Optimistic UI for io motors that report closure.
        if ($action === 'open') {
            $row['closure'] = 0;
            $row['open_pct'] = 100;
            $row['on'] = true;
        } elseif ($action === 'close') {
            $row['closure'] = 100;
            $row['open_pct'] = 0;
            $row['on'] = false;
        } elseif ($action === 'position' || $action === 'set_position' || $action === 'open_pct') {
            $openPct = self::openPctFromClosure(self::closureFromOpenPct($input['open_pct'] ?? $input['position'] ?? $input['brightness'] ?? null));
            $row['open_pct'] = $openPct;
            $row['closure'] = self::closureFromOpenPct($openPct);
            $row['on'] = ($openPct ?? 0) > 0;
        }
        $row['available'] = true;
        $row['seen_at'] = time();
        $store['devices'][$id] = $row;
        $this->save($store);

        return [
            'ok' => true,
            'id' => $id,
            'device' => $this->publicRow($row),
            'exec_id' => is_array($result['json'] ?? null)
                ? (string) (($result['json']['execId'] ?? $result['json']['id'] ?? '') ?: '')
                : (is_string($result['body'] ?? null) ? trim((string) $result['body']) : ''),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $input
     * @return list<array{name: string, parameters?: list<int|string>}>|null
     */
    private function commandsForAction(array $row, string $action, array $input): ?array
    {
        $supported = array_fill_keys(
            array_map('strval', is_array($row['commands'] ?? null) ? $row['commands'] : []),
            true
        );
        $has = static function (string $name) use ($supported): bool {
            return $supported === [] || isset($supported[$name]);
        };
        if ($action === 'open' || $action === 'on') {
            if ($has('open')) {
                return [['name' => 'open']];
            }
            if ($has('setClosure')) {
                return [['name' => 'setClosure', 'parameters' => [0]]];
            }

            return null;
        }
        if ($action === 'close' || $action === 'off') {
            if ($has('close')) {
                return [['name' => 'close']];
            }
            if ($has('setClosure')) {
                return [['name' => 'setClosure', 'parameters' => [100]]];
            }

            return null;
        }
        if ($action === 'stop' || $action === 'my') {
            if ($action === 'my' && $has('my')) {
                return [['name' => 'my']];
            }
            if ($has('stop')) {
                return [['name' => 'stop']];
            }

            return $action === 'stop' ? null : ($has('myPosition') ? [['name' => 'myPosition']] : null);
        }
        if (in_array($action, ['position', 'set_position', 'open_pct', 'brightness'], true)) {
            if (!$has('setClosure')) {
                return null;
            }
            $raw = $input['open_pct'] ?? $input['position'] ?? $input['brightness'] ?? null;
            if ($raw === null || $raw === '') {
                return null;
            }
            $closure = self::closureFromOpenPct($raw);

            return [['name' => 'setClosure', 'parameters' => [$closure]]];
        }
        if ($action === 'toggle') {
            $openPct = $row['open_pct'] ?? null;
            if ($openPct === null) {
                return $has('open') ? [['name' => 'open']] : null;
            }

            return $this->commandsForAction($row, ((int) $openPct) > 0 ? 'close' : 'open', $input);
        }

        return null;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, array<string, mixed>> $prev
     * @return array<string, mixed>|null
     */
    private function mapDevice(array $row, array $prev): ?array
    {
        $deviceUrl = trim((string) ($row['deviceURL'] ?? $row['device_url'] ?? ''));
        if ($deviceUrl === '') {
            return null;
        }
        $uiClass = (string) ($row['uiClass'] ?? '');
        $widget = (string) ($row['widget'] ?? '');
        if (!$this->isCoverUi($uiClass, $widget)) {
            return null;
        }
        $definition = is_array($row['definition'] ?? null) ? $row['definition'] : [];
        $cmdNames = [];
        foreach (is_array($definition['commands'] ?? null) ? $definition['commands'] : [] as $cmd) {
            if (is_array($cmd) && isset($cmd['commandName'])) {
                $cmdNames[] = (string) $cmd['commandName'];
            } elseif (is_string($cmd)) {
                $cmdNames[] = $cmd;
            }
        }
        if ($cmdNames === []) {
            // Controllable list sometimes lives under states only — still allow open/close guess.
            $cmdNames = ['open', 'close', 'stop', 'setClosure'];
        }
        $id = self::idForDeviceUrl($deviceUrl);
        $states = [];
        foreach (is_array($row['states'] ?? null) ? $row['states'] : [] as $state) {
            if (!is_array($state)) {
                continue;
            }
            $name = (string) ($state['name'] ?? '');
            if ($name !== '') {
                $states[$name] = $state['value'] ?? null;
            }
        }
        $closure = null;
        foreach (['core:ClosureState', 'core:DeploymentState', 'io:ClosureState', 'io:DeploymentState'] as $key) {
            if (isset($states[$key]) && is_numeric($states[$key])) {
                $closure = (int) round((float) $states[$key]);
                break;
            }
        }
        $openPct = self::openPctFromClosure($closure);
        $label = trim((string) ($row['label'] ?? ''));
        $old = is_array($prev[$id] ?? null) ? $prev[$id] : [];
        $positionable = in_array('setClosure', $cmdNames, true);

        return [
            'id' => $id,
            'device_url' => $deviceUrl,
            'name' => $label !== '' ? $label : (string) ($old['name'] ?? 'Cover'),
            'kind' => self::KIND_COVER,
            'vendor' => 'Somfy',
            'product' => $widget !== '' ? $widget : $uiClass,
            'source' => 'TaHoma',
            'ui_class' => $uiClass,
            'widget' => $widget,
            'commands' => array_values(array_unique($cmdNames)),
            'positionable' => $positionable,
            'closure' => $closure,
            'open_pct' => $openPct,
            'on' => $openPct === null ? false : $openPct > 0,
            'available' => true,
            'dimmable' => $positionable,
            'brightness' => $openPct,
            'colorable' => false,
            'bridge' => false,
            'seen_at' => time(),
        ];
    }

    private function isCoverUi(string $uiClass, string $widget): bool
    {
        if (in_array($uiClass, self::COVER_UI, true)) {
            return true;
        }
        $blob = strtolower($uiClass . ' ' . $widget);

        return (bool) preg_match(
            '/\b(awning|blind|curtain|garage|gate|roller|screen|shutter|awning|venetian|window)\b/',
            $blob
        );
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function publicRow(array $row): array
    {
        $openPct = isset($row['open_pct']) && is_numeric($row['open_pct'])
            ? (int) $row['open_pct']
            : self::openPctFromClosure(isset($row['closure']) && is_numeric($row['closure']) ? $row['closure'] : null);
        $positionable = !empty($row['positionable'])
            || in_array('setClosure', is_array($row['commands'] ?? null) ? $row['commands'] : [], true);
        $status = $openPct === null
            ? (!empty($row['available']) ? 'Cover' : 'Unavailable')
            : ($openPct . '% open');

        return [
            'id' => (string) ($row['id'] ?? ''),
            'device_url' => (string) ($row['device_url'] ?? ''),
            'name' => (string) ($row['name'] ?? 'Cover'),
            'kind' => self::KIND_COVER,
            'vendor' => 'Somfy',
            'product' => (string) ($row['product'] ?? 'TaHoma'),
            'source' => 'TaHoma',
            'ui_class' => (string) ($row['ui_class'] ?? ''),
            'on' => $openPct === null ? false : $openPct > 0,
            'available' => $row['available'] ?? true,
            'positionable' => $positionable,
            'open_pct' => $openPct,
            'closure' => isset($row['closure']) && is_numeric($row['closure']) ? (int) $row['closure'] : null,
            'dimmable' => $positionable,
            'brightness' => $openPct,
            'colorable' => false,
            'bridge' => false,
            'status' => $status,
            'has_on_off' => true,
            'cover' => true,
        ];
    }

    /**
     * @param array<string, mixed>|null $json
     * @param array<string, mixed>|null $store
     * @return array{ok: bool, status?: int, body?: string, json?: mixed, error?: string}
     */
    private function request(string $method, string $path, ?array $json = null, ?array $store = null): array
    {
        $store ??= $this->load();
        $base = $this->endpointBase($store);
        $token = trim((string) ($store['token'] ?? ''));
        if ($base === '' || $token === '') {
            return ['ok' => false, 'error' => 'TaHoma is not configured'];
        }
        $url = $base . ltrim($path, '/');
        $headers = [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
        ];
        $body = null;
        if ($json !== null) {
            $body = json_encode($json, JSON_UNESCAPED_SLASHES);
            $headers[] = 'Content-Type: application/json';
        }
        if ($this->http !== null) {
            return ($this->http)($method, $url, $headers, $body, $store);
        }
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => 'PHP curl is required for TaHoma'];
        }
        $ch = curl_init($url);
        if ($ch === false) {
            return ['ok' => false, 'error' => 'Could not start TaHoma request'];
        }
        $opts = [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => !empty($store['verify_ssl']),
            CURLOPT_SSL_VERIFYHOST => !empty($store['verify_ssl']) ? 2 : 0,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if (!is_string($raw)) {
            return ['ok' => false, 'error' => $err !== '' ? $err : 'No response from TaHoma'];
        }
        $decoded = json_decode($raw, true);
        if ($status >= 200 && $status < 300) {
            return ['ok' => true, 'status' => $status, 'body' => $raw, 'json' => $decoded];
        }
        $msg = is_array($decoded) ? (string) ($decoded['error'] ?? $decoded['message'] ?? $decoded['errorCode'] ?? '') : '';
        if ($msg === '') {
            $msg = trim($raw) !== '' ? trim(mb_substr($raw, 0, 180)) : ('HTTP ' . $status);
        }

        return ['ok' => false, 'status' => $status, 'body' => $raw, 'json' => $decoded, 'error' => $msg];
    }
}

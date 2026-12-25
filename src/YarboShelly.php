<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Local Shelly relays and plugs. Gen1 uses /shelly + /relay; Gen2/Gen3 use RPC.
 * Discovery confirms every candidate with GET /shelly, which works even when auth is on.
 */
final class YarboShelly
{
    public const ID_PREFIX = 'shelly:';

    public function __construct(private readonly string $projectRoot)
    {
    }

    public function storePath(): string
    {
        return $this->projectRoot . '/data/shelly.json';
    }

    public static function isHomeId(string $id): bool
    {
        return str_starts_with(trim($id), self::ID_PREFIX);
    }

    /**
     * @return array{
     *   username: string,
     *   password: string,
     *   devices: array<string, array<string, mixed>>,
     *   skipped: list<string>,
     *   last_error: string,
     *   last_ok_at: int
     * }
     */
    public function load(): array
    {
        $defaults = [
            'username' => '',
            'password' => '',
            'devices' => [],
            'skipped' => [],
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
        $out['username'] = trim((string) ($decoded['username'] ?? ''));
        $out['password'] = (string) ($decoded['password'] ?? '');
        $out['last_error'] = (string) ($decoded['last_error'] ?? '');
        $out['last_ok_at'] = (int) ($decoded['last_ok_at'] ?? 0);
        $devices = [];
        foreach (is_array($decoded['devices'] ?? null) ? $decoded['devices'] : [] as $id => $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? $id));
            if ($id === '' || !self::isHomeId($id)) {
                continue;
            }
            $devices[$id] = $row;
        }
        $out['devices'] = $devices;
        $skipped = [];
        foreach (is_array($decoded['skipped'] ?? null) ? $decoded['skipped'] : [] as $note) {
            $note = trim((string) $note);
            if ($note !== '') {
                $skipped[] = $note;
            }
        }
        $out['skipped'] = $skipped;

        return $out;
    }

    /**
     * @param array<string, mixed> $store
     */
    public function save(array $store): bool
    {
        $dir = dirname($this->storePath());
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $payload = [
            'username' => trim((string) ($store['username'] ?? '')),
            'password' => (string) ($store['password'] ?? ''),
            'devices' => is_array($store['devices'] ?? null) ? $store['devices'] : [],
            'skipped' => is_array($store['skipped'] ?? null) ? array_values($store['skipped']) : [],
            'last_error' => (string) ($store['last_error'] ?? ''),
            'last_ok_at' => (int) ($store['last_ok_at'] ?? 0),
        ];

        return file_put_contents(
            $this->storePath(),
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
        ) !== false;
    }

    /**
     * @return array<string, mixed>
     */
    public function publicSettings(?array $store = null): array
    {
        $store ??= $this->load();

        return [
            'username' => (string) ($store['username'] ?? ''),
            'password_set' => (string) ($store['password'] ?? '') !== '',
            'device_count' => count($store['devices'] ?? []),
            'skipped' => is_array($store['skipped'] ?? null) ? $store['skipped'] : [],
            'last_error' => (string) ($store['last_error'] ?? ''),
            'last_ok_at' => (int) ($store['last_ok_at'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function saveSettings(array $input): array
    {
        $store = $this->load();
        if (array_key_exists('username', $input)) {
            $store['username'] = trim((string) $input['username']);
        }
        if (array_key_exists('password', $input)) {
            $password = (string) $input['password'];
            if ($password !== '') {
                $store['password'] = $password;
            }
        }
        if (!$this->save($store)) {
            return ['ok' => false, 'error' => 'Could not save Shelly login'];
        }

        return ['ok' => true, 'settings' => $this->publicSettings($store)];
    }

    /**
     * @return array<string, mixed>
     */
    public function discover(): array
    {
        $store = $this->load();
        $hosts = $this->mdnsHosts();
        foreach ($store['devices'] as $row) {
            $host = trim((string) ($row['host'] ?? ''));
            if ($host !== '') {
                $hosts[$host] = true;
            }
        }
        $added = 0;
        $skipped = [];
        $errors = [];
        foreach (array_keys($hosts) as $host) {
            $result = $this->probeHost((string) $host, $store);
            if (!($result['ok'] ?? false)) {
                $errors[] = $host . ': ' . (string) ($result['error'] ?? 'no reply');
                continue;
            }
            if (!empty($result['skipped'])) {
                $skipped[] = (string) $result['skipped'];
                continue;
            }
            $added += (int) ($result['channels'] ?? 0);
            $store = $this->load();
        }
        $store = $this->load();
        $store['skipped'] = $skipped;
        $store['last_error'] = $errors === [] ? '' : implode('; ', array_slice($errors, 0, 4));
        $store['last_ok_at'] = time();
        $this->save($store);

        return [
            'ok' => true,
            'added' => $added,
            'count' => count($store['devices']),
            'skipped' => $skipped,
            'settings' => $this->publicSettings($store),
            'note' => $hosts === []
                ? 'No Shelly devices answered on the LAN. Add one by IP if discovery is blocked.'
                : '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function addHost(string $host): array
    {
        $host = $this->normalizeHost($host);
        if ($host === '') {
            return ['ok' => false, 'error' => 'Enter the Shelly IP or hostname'];
        }
        $store = $this->load();
        $result = $this->probeHost($host, $store);
        if (!($result['ok'] ?? false)) {
            return $result;
        }
        $store = $this->load();

        return [
            'ok' => true,
            'skipped' => (string) ($result['skipped'] ?? ''),
            'channels' => (int) ($result['channels'] ?? 0),
            'count' => count($store['devices']),
            'settings' => $this->publicSettings($store),
        ];
    }

    public function remove(string $id): bool
    {
        $id = trim($id);
        $store = $this->load();
        if ($id === '' || !isset($store['devices'][$id])) {
            return false;
        }
        unset($store['devices'][$id]);

        return $this->save($store);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function homeRows(): array
    {
        $this->kickRefresh();
        $rows = [];
        foreach ($this->load()['devices'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rows[] = $this->homeRow($row);
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function command(string $id, string $action): array
    {
        $id = trim($id);
        $action = strtolower(trim($action));
        $store = $this->load();
        $row = $store['devices'][$id] ?? null;
        if (!is_array($row)) {
            return ['ok' => false, 'error' => 'Unknown Shelly device'];
        }
        if ($action === 'toggle') {
            $action = !empty($row['on']) ? 'off' : 'on';
        }
        if ($action !== 'on' && $action !== 'off') {
            return ['ok' => false, 'error' => 'Shelly relays only support on and off'];
        }
        $host = (string) ($row['host'] ?? '');
        $channel = (int) ($row['channel'] ?? 0);
        $gen = (int) ($row['gen'] ?? 1);
        $on = $action === 'on';
        if ($gen >= 2) {
            $url = 'http://' . $host . '/rpc/Switch.Set?id=' . $channel . '&on=' . ($on ? 'true' : 'false');
            $user = 'admin';
        } else {
            $url = 'http://' . $host . '/relay/' . $channel . '?turn=' . ($on ? 'on' : 'off');
            $user = (string) ($store['username'] ?? '');
        }
        $result = $this->get($url, $store, $user, $gen >= 2);
        if (!($result['ok'] ?? false)) {
            $row['available'] = false;
            $store['devices'][$id] = $row;
            $this->save($store);

            return ['ok' => false, 'error' => (string) ($result['error'] ?? 'Shelly did not answer')];
        }
        $row['on'] = $on;
        $row['available'] = true;
        $row['seen_at'] = time();
        $store['devices'][$id] = $row;
        $store['last_ok_at'] = time();
        $this->save($store);

        return ['ok' => true, 'id' => $id, 'device' => $this->homeRow($row)];
    }

    public function refreshAll(): void
    {
        $store = $this->load();
        $hosts = [];
        foreach ($store['devices'] as $row) {
            $host = trim((string) ($row['host'] ?? ''));
            if ($host !== '') {
                $hosts[$host] = true;
            }
        }
        foreach (array_keys($hosts) as $host) {
            $this->probeHost((string) $host, $this->load());
        }
    }

    public function kickRefresh(): void
    {
        $store = $this->load();
        if (($store['devices'] ?? []) === []) {
            return;
        }
        if ((time() - (int) ($store['last_ok_at'] ?? 0)) < 4) {
            return;
        }
        (new YarboHttpSwitch($this->projectRoot))->kickRefresh();
        $script = $this->projectRoot . '/scripts/home_lan_refresh.php';
        if (!is_file($script)) {
            return;
        }
        $lock = $this->projectRoot . '/data/home-lan-refresh.lock';
        if (is_file($lock) && (time() - (int) @filemtime($lock)) < 8) {
            return;
        }
        if (!is_dir($this->projectRoot . '/data')) {
            @mkdir($this->projectRoot . '/data', 0775, true);
        }
        @file_put_contents($lock, (string) time());
        $php = PHP_BINARY !== '' ? PHP_BINARY : 'php';
        $log = $this->projectRoot . '/data/home-lan-refresh.log';
        $command = sprintf(
            'cd %s && %s %s %s >> %s 2>&1 < /dev/null &',
            escapeshellarg($this->projectRoot),
            escapeshellarg($php),
            escapeshellarg($script),
            escapeshellarg($this->projectRoot),
            escapeshellarg($log)
        );
        $process = proc_open(['bash', '-c', $command], [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $this->projectRoot);
        if (is_resource($process)) {
            if (isset($pipes[0]) && is_resource($pipes[0])) {
                fclose($pipes[0]);
            }
            proc_close($process);
        }
    }

    /**
     * @param array<string, mixed> $store
     * @return array<string, mixed>
     */
    private function probeHost(string $host, array $store): array
    {
        $host = $this->normalizeHost($host);
        if ($host === '') {
            return ['ok' => false, 'error' => 'Bad Shelly host'];
        }
        $infoRes = $this->get('http://' . $host . '/shelly', $store, '', false);
        if (!($infoRes['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($infoRes['error'] ?? 'No Shelly reply')];
        }
        $info = json_decode((string) ($infoRes['body'] ?? ''), true);
        if (!is_array($info)) {
            return ['ok' => false, 'error' => 'Not a Shelly device'];
        }
        $gen = (int) ($info['gen'] ?? 1);
        if ($gen < 1) {
            $gen = 1;
        }
        $mac = strtoupper(preg_replace('/[^A-Fa-f0-9]/', '', (string) ($info['mac'] ?? $info['id'] ?? '')) ?? '');
        if ($mac === '') {
            $mac = strtoupper(substr(sha1($host), 0, 12));
        }
        $model = trim((string) ($info['type'] ?? $info['model'] ?? $info['app'] ?? 'Shelly'));
        $auth = !empty($info['auth']) || !empty($info['auth_en']);
        $deviceName = '';
        $channelNames = [];
        if ($gen >= 2) {
            $deviceRes = $this->get('http://' . $host . '/rpc/Shelly.GetDeviceInfo', $store, $auth ? 'admin' : '', true);
            if (($deviceRes['ok'] ?? false)) {
                $deviceInfo = json_decode((string) ($deviceRes['body'] ?? ''), true);
                if (is_array($deviceInfo)) {
                    $deviceName = trim((string) ($deviceInfo['name'] ?? ''));
                    $model = trim((string) ($deviceInfo['model'] ?? $deviceInfo['app'] ?? $model)) ?: $model;
                }
            }
            $statusRes = $this->get('http://' . $host . '/rpc/Shelly.GetStatus', $store, $auth ? 'admin' : '', true);
        } else {
            $settingsRes = $this->get('http://' . $host . '/settings', $store, $auth ? (string) ($store['username'] ?? '') : '', false);
            if (($settingsRes['ok'] ?? false)) {
                $settings = json_decode((string) ($settingsRes['body'] ?? ''), true);
                if (is_array($settings)) {
                    $deviceName = trim((string) ($settings['name'] ?? ''));
                    foreach (is_array($settings['relays'] ?? null) ? $settings['relays'] : [] as $i => $relay) {
                        if (is_array($relay)) {
                            $channelNames[(int) $i] = trim((string) ($relay['name'] ?? ''));
                        }
                    }
                }
            }
            $statusRes = $this->get('http://' . $host . '/status', $store, $auth ? (string) ($store['username'] ?? '') : '', false);
        }
        if (!($statusRes['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($statusRes['error'] ?? 'Could not read Shelly status')];
        }
        $status = json_decode((string) ($statusRes['body'] ?? ''), true);
        if (!is_array($status)) {
            return ['ok' => false, 'error' => 'Shelly status was not JSON'];
        }
        $channels = $gen >= 2 ? $this->gen2Channels($status) : $this->gen1Channels($status);
        if ($channels === []) {
            $note = $model . ' at ' . $host . ' has no relay or plug channel yet';

            return ['ok' => true, 'channels' => 0, 'skipped' => $note];
        }
        $store = $this->load();
        $plug = $this->looksLikePlug($model);
        foreach ($channels as $channel) {
            $id = self::ID_PREFIX . strtolower($mac) . ':' . $channel['channel'];
            $prev = is_array($store['devices'][$id] ?? null) ? $store['devices'][$id] : [];
            $name = trim((string) ($prev['name'] ?? ''));
            if ($name === '') {
                $channelName = trim((string) ($channelNames[$channel['channel']] ?? ''));
                if ($channelName !== '') {
                    $name = $channelName;
                } elseif ($deviceName !== '') {
                    $name = $deviceName . (count($channels) > 1 ? ' ' . ($channel['channel'] + 1) : '');
                } else {
                    $name = $model . (count($channels) > 1 ? ' ' . ($channel['channel'] + 1) : '');
                }
            }
            $store['devices'][$id] = [
                'id' => $id,
                'host' => $host,
                'mac' => strtolower($mac),
                'channel' => $channel['channel'],
                'gen' => $gen,
                'model' => $model,
                'name' => $name,
                'kind' => $plug ? 'plug' : 'relay',
                'on' => !empty($channel['on']),
                'available' => true,
                'power_w' => $channel['power_w'],
                'voltage_v' => $channel['voltage_v'],
                'current_a' => $channel['current_a'],
                'seen_at' => time(),
            ];
        }
        $store['last_ok_at'] = time();
        $store['last_error'] = '';
        $this->save($store);

        return ['ok' => true, 'channels' => count($channels)];
    }

    /**
     * @param array<string, mixed> $status
     * @return list<array{channel: int, on: bool, power_w: ?float, voltage_v: ?float, current_a: ?float}>
     */
    private function gen1Channels(array $status): array
    {
        if (isset($status['rollers']) && is_array($status['rollers']) && $status['rollers'] !== []) {
            return [];
        }
        $relays = is_array($status['relays'] ?? null) ? $status['relays'] : [];
        $meters = is_array($status['meters'] ?? null) ? $status['meters'] : [];
        $out = [];
        foreach ($relays as $i => $relay) {
            if (!is_array($relay)) {
                continue;
            }
            $meter = is_array($meters[$i] ?? null) ? $meters[$i] : [];
            $out[] = [
                'channel' => (int) $i,
                'on' => !empty($relay['ison']),
                'power_w' => isset($meter['power']) && is_numeric($meter['power']) ? (float) $meter['power'] : null,
                'voltage_v' => null,
                'current_a' => null,
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $status
     * @return list<array{channel: int, on: bool, power_w: ?float, voltage_v: ?float, current_a: ?float}>
     */
    private function gen2Channels(array $status): array
    {
        $out = [];
        foreach ($status as $key => $value) {
            if (!is_string($key) || !preg_match('/^switch:(\d+)$/', $key, $match) || !is_array($value)) {
                continue;
            }
            $out[] = [
                'channel' => (int) $match[1],
                'on' => !empty($value['output']),
                'power_w' => isset($value['apower']) && is_numeric($value['apower']) ? (float) $value['apower'] : null,
                'voltage_v' => isset($value['voltage']) && is_numeric($value['voltage']) ? (float) $value['voltage'] : null,
                'current_a' => isset($value['current']) && is_numeric($value['current']) ? (float) $value['current'] : null,
            ];
        }
        usort($out, static fn (array $a, array $b): int => $a['channel'] <=> $b['channel']);

        return $out;
    }

    /**
     * @return array<string, true>
     */
    private function mdnsHosts(): array
    {
        $hosts = [];
        if (!function_exists('shell_exec')) {
            return $hosts;
        }
        foreach (['_shelly._tcp', '_http._tcp'] as $service) {
            $cmd = 'timeout 3 avahi-browse -rpt ' . escapeshellarg($service) . ' 2>/dev/null';
            $raw = shell_exec($cmd);
            if (!is_string($raw) || $raw === '') {
                continue;
            }
            foreach (preg_split('/\R/', $raw) ?: [] as $line) {
                if (!str_starts_with($line, '=')) {
                    continue;
                }
                $parts = explode(';', $line);
                $ip = trim((string) ($parts[7] ?? ''));
                if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
                    $hosts[$ip] = true;
                }
            }
            if (count($hosts) >= 32) {
                break;
            }
        }

        return $hosts;
    }

    /**
     * @param array<string, mixed> $store
     * @return array{ok: bool, status: int, body: string, headers: array<string, string>, error: string}
     */
    private function get(string $url, array $store, string $username, bool $digest): array
    {
        $password = (string) ($store['password'] ?? '');
        $user = $username;
        if ($user === '' && $password !== '' && !$digest) {
            $user = (string) ($store['username'] ?? '');
        }
        if ($digest && $password !== '' && $user === '') {
            $user = 'admin';
        }

        return YarboLanHttp::request('GET', $url, [
            'username' => $user,
            'password' => $password,
            'send_immediately' => false,
            'timeout' => 3.0,
        ]);
    }

    private function normalizeHost(string $host): string
    {
        $host = trim($host);
        $host = preg_replace('#^https?://#i', '', $host) ?? $host;
        $host = explode('/', $host)[0];
        if ($host === '' || !preg_match('/^[A-Za-z0-9._:-]+$/', $host)) {
            return '';
        }

        return $host;
    }

    private function looksLikePlug(string $model): bool
    {
        return (bool) preg_match('/plug|plg|snpl|s3pl/i', $model);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function homeRow(array $row): array
    {
        $on = !empty($row['on']);
        $available = !empty($row['available']);
        $kind = ((string) ($row['kind'] ?? '')) === 'plug' ? 'plug' : 'relay';
        $out = [
            'id' => (string) ($row['id'] ?? ''),
            'name' => (string) ($row['name'] ?? 'Shelly'),
            'kind' => $kind,
            'vendor' => 'Shelly',
            'product' => (string) ($row['model'] ?? 'Shelly'),
            'source' => 'shelly',
            'on' => $on,
            'available' => $available,
            'dimmable' => false,
            'colorable' => false,
            'has_on_off' => true,
            'bridge' => false,
            'status' => $available ? ($on ? 'On' : 'Off') : 'Unavailable',
        ];
        if (isset($row['power_w']) && is_numeric($row['power_w'])) {
            $out['power_w'] = round((float) $row['power_w'], 1);
        }
        if (isset($row['voltage_v']) && is_numeric($row['voltage_v'])) {
            $out['voltage_v'] = round((float) $row['voltage_v'], 1);
        }
        if (isset($row['current_a']) && is_numeric($row['current_a'])) {
            $out['current_a'] = round((float) $row['current_a'], 3);
        }

        return $out;
    }
}

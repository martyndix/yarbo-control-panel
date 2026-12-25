<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Generic HTTP switches, same idea as Homebridge HTTP-SWITCH.
 * Inveo relays use toggle mode: on/off URLs only, Basic auth after a 401.
 */
final class YarboHttpSwitch
{
    public const ID_PREFIX = 'http:';
    public const KIND = 'relay';

    public function __construct(private readonly string $projectRoot)
    {
    }

    public function storePath(): string
    {
        return $this->projectRoot . '/data/http-switches.json';
    }

    public static function isHomeId(string $id): bool
    {
        return str_starts_with(trim($id), self::ID_PREFIX);
    }

    /**
     * @return array{switches: array<string, array<string, mixed>>}
     */
    public function load(): array
    {
        $defaults = ['switches' => []];
        $path = $this->storePath();
        if (!is_file($path)) {
            return $defaults;
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            return $defaults;
        }
        $switches = [];
        foreach (is_array($decoded['switches'] ?? null) ? $decoded['switches'] : [] as $id => $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? $id));
            if ($id === '' || !self::isHomeId($id)) {
                continue;
            }
            $switches[$id] = $this->normalizeRow($id, $row);
        }

        return ['switches' => $switches];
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
        $switches = [];
        foreach (is_array($store['switches'] ?? null) ? $store['switches'] : [] as $id => $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? $id));
            if ($id === '' || !self::isHomeId($id)) {
                continue;
            }
            $switches[$id] = $this->normalizeRow($id, $row);
        }

        return file_put_contents(
            $this->storePath(),
            json_encode(['switches' => $switches], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
        ) !== false;
    }

    /**
     * @return array<string, mixed>
     */
    public function publicSettings(): array
    {
        $rows = [];
        foreach ($this->load()['switches'] as $row) {
            $rows[] = $this->publicSwitch($row);
        }

        return ['ok' => true, 'switches' => $rows];
    }

    public function passwordFor(string $id): string
    {
        $id = $this->normalizeId($id);
        $row = $this->load()['switches'][$id] ?? null;

        return is_array($row) ? (string) ($row['password'] ?? '') : '';
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function saveSwitch(array $input): array
    {
        $store = $this->load();
        $id = $this->normalizeId((string) ($input['id'] ?? ''));
        $existing = $id !== '' && isset($store['switches'][$id]) ? $store['switches'][$id] : null;
        if ($id === '') {
            $id = self::ID_PREFIX . bin2hex(random_bytes(4));
        }
        $name = YarboHub::normalizeDisplayName((string) ($input['name'] ?? ($existing['name'] ?? '')), 48);
        if ($name === '') {
            return ['ok' => false, 'error' => 'Enter a name'];
        }
        $onUrl = YarboLanHttp::normalizeUrl((string) ($input['on_url'] ?? ($existing['on_url'] ?? '')));
        $offUrl = YarboLanHttp::normalizeUrl((string) ($input['off_url'] ?? ($existing['off_url'] ?? '')));
        if ($onUrl === '' || $offUrl === '') {
            return ['ok' => false, 'error' => 'Enter on and off URLs'];
        }
        $type = strtolower(trim((string) ($input['switch_type'] ?? ($existing['switch_type'] ?? 'stateful'))));
        if (!in_array($type, ['toggle', 'stateful', 'stateless'], true)) {
            $type = 'stateful';
        }
        $statusUrl = YarboLanHttp::normalizeUrl((string) ($input['status_url'] ?? ($existing['status_url'] ?? '')));
        if ($type === 'stateful' && $statusUrl === '') {
            return ['ok' => false, 'error' => 'Stateful switches need a status URL'];
        }
        $password = (string) ($input['password'] ?? '');
        if ($password === '' && is_array($existing)) {
            $password = (string) ($existing['password'] ?? '');
        }
        $row = $this->normalizeRow($id, [
            'id' => $id,
            'name' => $name,
            'switch_type' => $type,
            'on_url' => $onUrl,
            'off_url' => $offUrl,
            'status_url' => $statusUrl,
            'status_pattern' => trim((string) ($input['status_pattern'] ?? ($existing['status_pattern'] ?? ''))),
            'username' => trim((string) ($input['username'] ?? ($existing['username'] ?? ''))),
            'password' => $password,
            'send_immediately' => array_key_exists('send_immediately', $input)
                ? !empty($input['send_immediately'])
                : !empty($existing['send_immediately']),
            'on_method' => strtoupper(trim((string) ($input['on_method'] ?? ($existing['on_method'] ?? 'GET')))) ?: 'GET',
            'off_method' => strtoupper(trim((string) ($input['off_method'] ?? ($existing['off_method'] ?? 'GET')))) ?: 'GET',
            'status_method' => strtoupper(trim((string) ($input['status_method'] ?? ($existing['status_method'] ?? 'GET')))) ?: 'GET',
            'on' => !empty($existing['on']),
            'available' => $existing['available'] ?? true,
            'last_error' => (string) ($existing['last_error'] ?? ''),
            'last_ok_at' => (int) ($existing['last_ok_at'] ?? 0),
        ]);
        $store['switches'][$id] = $row;
        if (!$this->save($store)) {
            return ['ok' => false, 'error' => 'Could not save HTTP switch'];
        }

        return ['ok' => true, 'switch' => $this->publicSwitch($row), 'settings' => $this->publicSettings()];
    }

    /**
     * Fill Inveo Nano URLs from a host. Auth stays challenge-first, matching the Homebridge plugin.
     *
     * @return array{ok: bool, on_url?: string, off_url?: string, status_url?: string, switch_type?: string, username?: string, send_immediately?: bool, error?: string}
     */
    public static function inveoUrls(string $host): array
    {
        $host = trim($host);
        $host = preg_replace('#^https?://#i', '', $host) ?? $host;
        $host = explode('/', $host)[0];
        if ($host === '' || !preg_match('/^[A-Za-z0-9._:-]+$/', $host)) {
            return ['ok' => false, 'error' => 'Enter the Inveo IP or hostname'];
        }

        return [
            'ok' => true,
            'on_url' => 'http://' . $host . '/stat.php?on=1',
            'off_url' => 'http://' . $host . '/stat.php?off=1',
            'status_url' => 'http://' . $host . '/status.xml',
            'switch_type' => 'toggle',
            'username' => 'admin',
            'send_immediately' => false,
        ];
    }

    public function remove(string $id): bool
    {
        $id = $this->normalizeId($id);
        $store = $this->load();
        if ($id === '' || !isset($store['switches'][$id])) {
            return false;
        }
        unset($store['switches'][$id]);

        return $this->save($store);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function homeRows(): array
    {
        $this->kickRefresh();
        $rows = [];
        foreach ($this->load()['switches'] as $row) {
            $rows[] = $this->homeRow($row);
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function command(string $id, string $action, array $input = []): array
    {
        $id = $this->normalizeId($id);
        $action = strtolower(trim($action));
        $store = $this->load();
        $row = $store['switches'][$id] ?? null;
        if (!is_array($row)) {
            return ['ok' => false, 'error' => 'Unknown HTTP switch'];
        }
        if ($action === 'toggle') {
            $action = !empty($row['on']) ? 'off' : 'on';
        }
        if ($action !== 'on' && $action !== 'off') {
            return ['ok' => false, 'error' => 'HTTP switches only support on and off'];
        }
        $url = $action === 'on' ? (string) $row['on_url'] : (string) $row['off_url'];
        $method = $action === 'on' ? (string) $row['on_method'] : (string) $row['off_method'];
        $result = $this->call($row, $method, $url);
        if (!($result['ok'] ?? false)) {
            // Toggle switches have no status poll, so a failed command must leave On/Off usable.
            $row['available'] = ($row['switch_type'] ?? '') === 'toggle' || ($row['switch_type'] ?? '') === 'stateless';
            $row['last_error'] = (string) ($result['error'] ?? 'HTTP switch did not answer');
            $store['switches'][$id] = $row;
            $this->save($store);

            return ['ok' => false, 'error' => $row['last_error']];
        }
        $row['on'] = $action === 'on';
        $row['available'] = true;
        $row['last_error'] = '';
        $row['last_ok_at'] = time();
        if (($row['switch_type'] ?? '') === 'stateless') {
            $row['on'] = false;
        } elseif (($row['switch_type'] ?? '') === 'stateful') {
            $this->refreshOne($row);
        }
        $store['switches'][$id] = $row;
        $this->save($store);

        return ['ok' => true, 'id' => $id, 'device' => $this->homeRow($row)];
    }

    public function refreshAll(): void
    {
        $store = $this->load();
        $changed = false;
        foreach ($store['switches'] as $id => $row) {
            if (($row['switch_type'] ?? '') !== 'stateful') {
                continue;
            }
            $before = $row;
            $this->refreshOne($row);
            if ($row !== $before) {
                $store['switches'][$id] = $row;
                $changed = true;
            }
        }
        if ($changed) {
            $this->save($store);
        }
    }

    public function kickRefresh(): void
    {
        $store = $this->load();
        $needs = false;
        $oldest = time();
        foreach ($store['switches'] as $row) {
            if (($row['switch_type'] ?? '') !== 'stateful') {
                continue;
            }
            $needs = true;
            $oldest = min($oldest, (int) ($row['last_ok_at'] ?? 0));
        }
        if (!$needs || (time() - $oldest) < 4) {
            return;
        }
        $this->kickScript();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function refreshOne(array &$row): void
    {
        $url = (string) ($row['status_url'] ?? '');
        if ($url === '') {
            return;
        }
        $result = $this->call($row, (string) ($row['status_method'] ?? 'GET'), $url);
        if (!($result['ok'] ?? false)) {
            $row['available'] = false;
            $row['last_error'] = (string) ($result['error'] ?? 'Status request failed');

            return;
        }
        $body = (string) ($result['body'] ?? '');
        $pattern = trim((string) ($row['status_pattern'] ?? ''));
        if ($pattern === '') {
            $row['on'] = trim($body) === '1';
        } else {
            $row['on'] = @preg_match('/' . str_replace('/', '\\/', $pattern) . '/', $body) === 1;
        }
        $row['available'] = true;
        $row['last_error'] = '';
        $row['last_ok_at'] = time();
    }

    /**
     * @param array<string, mixed> $row
     * @return array{ok: bool, status: int, body: string, headers: array<string, string>, error: string}
     */
    private function call(array $row, string $method, string $url): array
    {
        return YarboLanHttp::request($method, $url, [
            'username' => (string) ($row['username'] ?? ''),
            'password' => (string) ($row['password'] ?? ''),
            'send_immediately' => !empty($row['send_immediately']),
            'timeout' => 4.0,
        ]);
    }

    private function kickScript(): void
    {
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

    private function normalizeId(string $id): string
    {
        $id = trim($id);
        if ($id === '') {
            return '';
        }
        if (!str_starts_with($id, self::ID_PREFIX)) {
            $id = self::ID_PREFIX . $id;
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normalizeRow(string $id, array $row): array
    {
        $type = strtolower(trim((string) ($row['switch_type'] ?? 'stateful')));
        if (!in_array($type, ['toggle', 'stateful', 'stateless'], true)) {
            $type = 'stateful';
        }

        return [
            'id' => $id,
            'name' => YarboHub::normalizeDisplayName((string) ($row['name'] ?? 'HTTP switch'), 48) ?: 'HTTP switch',
            'switch_type' => $type,
            'on_url' => YarboLanHttp::normalizeUrl((string) ($row['on_url'] ?? '')),
            'off_url' => YarboLanHttp::normalizeUrl((string) ($row['off_url'] ?? '')),
            'status_url' => YarboLanHttp::normalizeUrl((string) ($row['status_url'] ?? '')),
            'status_pattern' => trim((string) ($row['status_pattern'] ?? '')),
            'username' => trim((string) ($row['username'] ?? '')),
            'password' => (string) ($row['password'] ?? ''),
            'send_immediately' => !empty($row['send_immediately']),
            'on_method' => strtoupper(trim((string) ($row['on_method'] ?? 'GET'))) ?: 'GET',
            'off_method' => strtoupper(trim((string) ($row['off_method'] ?? 'GET'))) ?: 'GET',
            'status_method' => strtoupper(trim((string) ($row['status_method'] ?? 'GET'))) ?: 'GET',
            'on' => !empty($row['on']),
            'available' => array_key_exists('available', $row) ? (bool) $row['available'] : true,
            'last_error' => (string) ($row['last_error'] ?? ''),
            'last_ok_at' => (int) ($row['last_ok_at'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function publicSwitch(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'name' => (string) $row['name'],
            'switch_type' => (string) $row['switch_type'],
            'on_url' => (string) $row['on_url'],
            'off_url' => (string) $row['off_url'],
            'status_url' => (string) $row['status_url'],
            'status_pattern' => (string) $row['status_pattern'],
            'username' => (string) $row['username'],
            'password_set' => (string) ($row['password'] ?? '') !== '',
            'send_immediately' => !empty($row['send_immediately']),
            'on_method' => (string) $row['on_method'],
            'off_method' => (string) $row['off_method'],
            'status_method' => (string) $row['status_method'],
            'on' => !empty($row['on']),
            'available' => !empty($row['available']),
            'last_error' => (string) ($row['last_error'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function homeRow(array $row): array
    {
        $on = !empty($row['on']);
        $type = (string) ($row['switch_type'] ?? '');
        $available = !empty($row['available']) || $type === 'toggle' || $type === 'stateless';
        $lastError = (string) ($row['last_error'] ?? '');
        $status = !$available
            ? ($lastError !== '' ? $lastError : 'Unavailable')
            : ($on ? 'On' : 'Off');
        if ($type === 'toggle' && $available) {
            $status = $lastError !== '' ? $lastError : (($on ? 'On' : 'Off') . ' · last command');
        }

        return [
            'id' => (string) $row['id'],
            'name' => (string) $row['name'],
            'kind' => self::KIND,
            'vendor' => 'HTTP',
            'product' => 'HTTP switch',
            'source' => 'http',
            'on' => $on,
            'available' => $available,
            'dimmable' => false,
            'colorable' => false,
            'has_on_off' => true,
            'bridge' => false,
            'status' => $status,
        ];
    }
}

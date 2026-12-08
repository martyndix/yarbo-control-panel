<?php

declare(strict_types=1);

namespace Yarbo;

final class YarboMatterAgentClient
{
    public const MIN_VERSION = 203;
    private const SPAWN_COOLDOWN_S = 3.0;

    private static bool $spawnAttempted = false;
    private static float $lastSpawnAt = 0.0;

    public function __construct(
        private readonly string $host = '127.0.0.1',
        private readonly int $port = 8766,
    ) {
    }

    public static function fromEnv(): self
    {
        $port = (int) (getenv('YARBO_MATTER_AGENT_PORT') ?: 8766);

        return new self('127.0.0.1', $port);
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    public function request(array $body, float $timeoutSeconds = 12.0, bool $spawn = true): array
    {
        if ($spawn) {
            $this->ensureStarted();
        }

        $result = $this->post($body, $timeoutSeconds);
        if ($spawn && $this->shouldRestartDeadAgent($result)) {
            $this->forceRestart();
            $result = $this->post($body, $timeoutSeconds);
        }

        return $result;
    }

    /**
     * Fire several Matter agent POSTs at once (ThreadingHTTPServer + Hue gate /
     * COMMAND_SLOTS serialize what must stay serial). Scenes used to await each
     * light in PHP, so the agent's free slots never overlapped.
     *
     * @param list<array<string, mixed>> $bodies
     * @return list<array<string, mixed>>
     */
    public function requestMany(array $bodies, float $timeoutSeconds = 12.0, bool $spawn = true): array
    {
        if ($bodies === []) {
            return [];
        }
        if ($spawn) {
            $this->ensureStarted();
        }
        if (count($bodies) === 1) {
            return [$this->request($bodies[0], $timeoutSeconds, false)];
        }
        if (!function_exists('curl_multi_init')) {
            $out = [];
            foreach ($bodies as $body) {
                $out[] = $this->request(is_array($body) ? $body : [], $timeoutSeconds, false);
            }

            return $out;
        }

        $url = sprintf('http://%s:%d/', $this->host, $this->port);
        $multi = curl_multi_init();
        if ($multi === false) {
            $out = [];
            foreach ($bodies as $body) {
                $out[] = $this->request(is_array($body) ? $body : [], $timeoutSeconds, false);
            }

            return $out;
        }
        /** @var list<array{ch: \CurlHandle|resource, index: int}> $handles */
        $handles = [];
        foreach ($bodies as $index => $body) {
            if (!is_array($body)) {
                continue;
            }
            $payload = json_encode($body, JSON_UNESCAPED_SLASHES);
            if (!is_string($payload)) {
                continue;
            }
            $ch = curl_init($url);
            if ($ch === false) {
                continue;
            }
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => (int) max(1, ceil($timeoutSeconds)),
                CURLOPT_CONNECTTIMEOUT => 2,
            ]);
            curl_multi_add_handle($multi, $ch);
            $handles[] = ['ch' => $ch, 'index' => (int) $index];
        }

        $running = null;
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 0.2);
            }
        } while ($running && $status === CURLM_OK);

        $out = array_fill(0, count($bodies), ['ok' => false, 'error' => 'Matter command timed out']);
        foreach ($handles as $row) {
            $ch = $row['ch'];
            $raw = curl_multi_getcontent($ch);
            $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                $out[$row['index']] = $decoded;
            } elseif ($this->portOpen()) {
                $out[$row['index']] = ['ok' => false, 'error' => 'Matter command timed out'];
            } else {
                usleep(350000);
                $out[$row['index']] = $this->portOpen()
                    ? ['ok' => false, 'error' => 'Matter command timed out']
                    : ['ok' => false, 'error' => 'Matter agent is not running'];
            }
            curl_multi_remove_handle($multi, $ch);
            curl_close($ch);
        }
        curl_multi_close($multi);

        return $out;
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function post(array $body, float $timeoutSeconds): array
    {
        $payload = json_encode($body, JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            return ['ok' => false, 'error' => 'Could not encode Matter request'];
        }
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\n",
                'content' => $payload,
                'timeout' => $timeoutSeconds,
                'ignore_errors' => true,
            ],
        ]);
        $url = sprintf('http://%s:%d/', $this->host, $this->port);
        $raw = @file_get_contents($url, false, $ctx);
        if (!is_string($raw) || $raw === '') {
            if ($this->portOpen()) {
                $hint = '';
                $probe = $this->post(['op' => 'ping'], 0.6);
                $version = (int) ($probe['version'] ?? 0);
                if ($version > 0) {
                    $hint = " [matter v{$version}]";
                }

                return ['ok' => false, 'error' => 'Matter command timed out' . $hint];
            }
            // Brief recycle (Update / ensureStarted) can close the port for a
            // moment while a room `commands` wave is in flight — wait once
            // before declaring the agent dead (single taps already retry).
            usleep(350000);
            if ($this->portOpen()) {
                return ['ok' => false, 'error' => 'Matter command timed out'];
            }

            return ['ok' => false, 'error' => 'Matter agent is not running'];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : ['ok' => false, 'error' => 'Matter agent returned invalid JSON'];
    }

    public function ping(): array
    {
        return $this->request(['op' => 'ping'], 1.5);
    }

    public function isAvailable(): bool
    {
        return (bool) ($this->ping()['ok'] ?? false);
    }

    public static function agentSupportsColor(array $probe): bool
    {
        if (($probe['ok'] ?? false) !== true) {
            return false;
        }
        $version = (int) ($probe['version'] ?? 0);
        if ($version > 0 && $version < self::MIN_VERSION) {
            return false;
        }
        $features = $probe['features'] ?? null;
        if (is_array($features) && in_array('color', $features, true)) {
            return true;
        }

        return $version >= self::MIN_VERSION;
    }

    public static function isUnknownCommandError(array $result): bool
    {
        $error = strtolower((string) ($result['error'] ?? ''));

        return $error !== '' && (str_contains($error, 'unknown matter command') || str_contains($error, 'unknown op'));
    }

    public static function isNotRunningError(array $result): bool
    {
        $error = strtolower((string) ($result['error'] ?? ''));

        return $error !== '' && str_contains($error, 'matter agent is not running');
    }

    /**
     * @param array<string, mixed> $result
     */
    private function shouldRestartDeadAgent(array $result): bool
    {
        return self::isNotRunningError($result) && !$this->portOpen();
    }

    public function forceRestart(): void
    {
        self::$spawnAttempted = false;
        self::$lastSpawnAt = 0.0;
        $this->stopAgentProcesses();
        $this->ensureStarted();
    }

    public function ensureStarted(): void
    {
        if ($this->portOpen()) {
            $probe = $this->post(['op' => 'ping'], 1.5);
            if (self::agentSupportsColor($probe)) {
                self::$spawnAttempted = true;

                return;
            }
            // Stale agent still listening after a Settings update — replace it.
            if (($probe['ok'] ?? false) === true) {
                $version = (int) ($probe['version'] ?? 0);
                if ($version > 0 && $version < self::MIN_VERSION) {
                    $this->spawnAgent();

                    return;
                }
            }
            if (self::$spawnAttempted) {
                return;
            }
            self::$spawnAttempted = true;
            if (($probe['ok'] ?? false) !== true) {
                return;
            }
            $this->spawnAgent();

            return;
        }
        $now = microtime(true);
        if (self::$spawnAttempted && self::$lastSpawnAt > 0 && ($now - self::$lastSpawnAt) < self::SPAWN_COOLDOWN_S) {
            return;
        }
        self::$spawnAttempted = true;
        $this->spawnAgent();
    }

    public function portOpen(): bool
    {
        $fp = @fsockopen($this->host, $this->port, $errno, $errstr, 0.2);
        if (!is_resource($fp)) {
            return false;
        }
        fclose($fp);

        return true;
    }

    private function spawnAgent(): void
    {
        $root = dirname(__DIR__);
        $override = getenv('YARBO_MATTER_AGENT_SCRIPT');
        $script = is_string($override) && $override !== '' && is_file($override)
            ? $override
            : $root . '/scripts/matter_agent.py';
        if (!is_file($script)) {
            return;
        }
        self::$lastSpawnAt = microtime(true);
        $this->stopAgentProcesses();
        $log = $root . '/data/matter-agent.log';
        if (!is_dir($root . '/data')) {
            @mkdir($root . '/data', 0775, true);
        }
        $python = $root . '/.venv/bin/python';
        if (!is_executable($python)) {
            $python = 'python3';
        }
        $setsid = is_executable('/usr/bin/setsid') ? '/usr/bin/setsid ' : '';
        $nohup = is_executable('/usr/bin/nohup') || is_executable('/bin/nohup') ? 'nohup ' : '';
        $cmd = sprintf(
            'cd %s && YARBO_MATTER_AGENT_PORT=%d %s%s%s %s >> %s 2>&1 < /dev/null & echo $!',
            escapeshellarg($root),
            $this->port,
            $nohup,
            $setsid,
            escapeshellarg($python),
            escapeshellarg($script),
            escapeshellarg($log)
        );
        exec($cmd);
        $deadline = microtime(true) + 4.0;
        while (microtime(true) < $deadline) {
            usleep(200000);
            $ready = $this->post(['op' => 'ping'], 0.4);
            if (self::agentSupportsColor($ready)) {
                return;
            }
        }
    }

    private function stopAgentProcesses(): void
    {
        $port = (int) $this->port;
        @exec('lsof -ti tcp:' . $port . ' 2>/dev/null | xargs kill -9 2>/dev/null');
        @exec('fuser -k ' . $port . '/tcp >/dev/null 2>&1');
        @exec("pkill -f '[s]cripts/matter_agent.py' 2>/dev/null");
        usleep(250000);
    }
}

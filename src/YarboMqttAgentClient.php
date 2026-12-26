<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Client for the persistent MQTT agent (scripts/mqtt_agent.py / .php).
 */
final class YarboMqttAgentClient
{
    private static bool $spawnAttempted = false;
    private static bool $pythonReplaceAttempted = false;

    public function __construct(
        private readonly string $host = '127.0.0.1',
        private readonly int $port = 8765,
        private readonly float $timeoutSeconds = 8.0,
    ) {
    }

    public static function fromEnv(): self
    {
        $port = (int) (getenv('YARBO_MQTT_AGENT_PORT') ?: 8765);

        return new self('127.0.0.1', $port);
    }

    /**
     * Return a client, starting (or replacing a PHP fallback with) the preferred agent.
     */
    public static function requireRunning(): self
    {
        $client = self::fromEnv();
        $client->ensurePreferredEngine();
        if ($client->isAvailable()) {
            return $client;
        }

        $client->ensureStarted();
        if (!$client->isAvailable()) {
            throw new \RuntimeException(
                'Yarbo cloud agent is not running. Set account email/password in Settings → Yarbo, '
                . 'install yarbo-data-sdk (./scripts/install.sh), then start with ./scripts/dev.sh.'
            );
        }

        return $client;
    }

    public function isAvailable(): bool
    {
        $result = $this->ping();

        return (bool) ($result['ok'] ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function ping(float $timeoutSeconds = 1.5): array
    {
        try {
            return $this->request(['op' => 'ping'], $timeoutSeconds, false);
        } catch (\Throwable) {
            return ['ok' => false];
        }
    }

    /**
     * Whether something accepts connections on the agent port.
     */
    private function listening(): bool
    {
        $socket = @stream_socket_client("tcp://{$this->host}:{$this->port}", $errno, $errstr, 0.4);
        if ($socket === false) {
            return false;
        }
        fclose($socket);

        return true;
    }

    /**
     * Prefer the cloud Python agent; replace a stale local/PHP agent when needed.
     */
    public function ensurePreferredEngine(): void
    {
        $ping = $this->ping();
        if (!($ping['ok'] ?? false) && $this->listening()) {
            // Busy is not gone. Killing a slow agent dropped the controller
            // and the robot snapshot, and the map and the pad stopped with it.
            $ping = $this->ping(4.0);
        }
        $engine = (string) ($ping['engine'] ?? '');
        if (($ping['ok'] ?? false) && ($engine === 'yarbo-cloud' || ($ping['transport'] ?? '') === 'cloud')) {
            return;
        }

        $root = dirname(__DIR__);
        $pythonArgv = $this->pythonAgentArgv($root);
        if ($pythonArgv === null) {
            if (!($ping['ok'] ?? false)) {
                $this->ensureStarted();
            }

            return;
        }

        if (self::$pythonReplaceAttempted) {
            if (!($ping['ok'] ?? false)) {
                $this->ensureStarted();
            }

            return;
        }
        self::$pythonReplaceAttempted = true;

        $this->stopAgentProcesses();
        usleep(250000);
        $log = $root . '/data/mqtt-agent.log';
        if (!is_dir($root . '/data')) {
            @mkdir($root . '/data', 0775, true);
        }
        $this->spawnDetached($root, $pythonArgv, $log);

        $deadline = microtime(true) + 8.0;
        while (microtime(true) < $deadline) {
            usleep(250000);
            $again = $this->ping();
            $againEngine = (string) ($again['engine'] ?? '');
            if (($again['ok'] ?? false) && ($againEngine === 'yarbo-cloud' || ($again['transport'] ?? '') === 'cloud')) {
                return;
            }
        }
    }

    /**
     * Spawn scripts/mqtt_agent.py (or .php) once if the TCP port is closed.
     */
    public function ensureStarted(): void
    {
        if (self::$spawnAttempted) {
            return;
        }
        self::$spawnAttempted = true;

        $ping = $this->ping();
        if (!($ping['ok'] ?? false) && $this->listening()) {
            return;
        }
        $engine = (string) ($ping['engine'] ?? '');
        if (($ping['ok'] ?? false) && ($engine === 'yarbo-cloud' || ($ping['transport'] ?? '') === 'cloud')) {
            return;
        }

        $root = dirname(__DIR__);
        $log = $root . '/data/mqtt-agent.log';
        if (!is_dir($root . '/data')) {
            @mkdir($root . '/data', 0775, true);
        }

        $argv = $this->pythonAgentArgv($root);
        if ($argv === null) {
            // Local PHP MQTT agent is retired — controls require cloud Python + account.
            return;
        }

        $this->spawnDetached($root, $argv, $log);

        $deadline = microtime(true) + 5.0;
        while (microtime(true) < $deadline) {
            usleep(200000);
            if ($this->isAvailable()) {
                return;
            }
        }
    }

    /**
     * Kill and respawn the cloud agent so it re-reads serial + cloud-config.json.
     * Needed after swapping robots or updating Yarbo account credentials.
     *
     * @param bool $waitForBroker when true, wait until ping reports MQTT connected
     */
    public function restart(bool $waitForBroker = false): bool
    {
        self::$spawnAttempted = false;
        self::$pythonReplaceAttempted = false;
        $this->stopAgentProcesses();
        usleep(350000);
        $this->ensureStarted();

        $deadline = microtime(true) + ($waitForBroker ? 12.0 : 6.0);
        while (microtime(true) < $deadline) {
            $ping = $this->ping(1.0);
            if (!($ping['ok'] ?? false)) {
                usleep(250000);
                continue;
            }
            if (!$waitForBroker || !empty($ping['connected'])) {
                return true;
            }
            usleep(250000);
        }

        $ping = $this->ping(1.0);

        return ($ping['ok'] ?? false) && (!$waitForBroker || !empty($ping['connected']));
    }

    /**
     * @return list<string>|null already escapeshellarg()'d binary + args
     */
    private function pythonAgentArgv(string $root): ?array
    {
        $pyAgent = $root . '/scripts/mqtt_agent.py';
        if (!is_file($pyAgent)) {
            return null;
        }

        $candidates = [
            $root . '/.venv/bin/python3',
            $root . '/.venv/bin/python',
        ];
        $pathPy = trim((string) @exec('command -v python3 2>/dev/null'));
        if ($pathPy !== '') {
            $candidates[] = $pathPy;
        }

        foreach ($candidates as $python) {
            if ($python === '' || !is_executable($python)) {
                continue;
            }
            $code = 1;
            @exec(
                escapeshellarg($python) . ' -c ' . escapeshellarg('import yarbo_robot_sdk') . ' 2>/dev/null',
                $out,
                $code
            );
            if ($code === 0) {
                return [escapeshellarg($python), escapeshellarg($pyAgent)];
            }
        }

        return null;
    }

    private function stopAgentProcesses(): void
    {
        $port = (int) $this->port;
        @exec('lsof -ti tcp:' . $port . ' 2>/dev/null | xargs kill -9 2>/dev/null');
        @exec("pkill -f '[s]cripts/mqtt_agent.py' 2>/dev/null");
        @exec("pkill -f '[s]cripts/mqtt_agent.php' 2>/dev/null");
    }

    /**
     * Start the agent without blocking the single-threaded php -S request.
     *
     * PHP exec() waits on inherited sockets unless stdin is closed and the
     * child is fully detached (nohup / setsid). That hang is what produced
     * blank panels and "Failed to Fetch" on macOS php -S.
     *
     * @param list<string> $escapedArgv already escapeshellarg()'d binary + args
     */
    private function spawnDetached(string $root, array $escapedArgv, string $log): void
    {
        $setsid = is_executable('/usr/bin/setsid') ? '/usr/bin/setsid ' : '';
        $nohup = is_executable('/usr/bin/nohup') || is_executable('/bin/nohup') ? 'nohup ' : '';
        // echo $! so exec() returns as soon as the shell backgrounds the agent.
        $cmd = sprintf(
            'cd %s && YARBO_MQTT_AGENT_PORT=%d %s%s%s >> %s 2>&1 < /dev/null & echo $!',
            escapeshellarg($root),
            $this->port,
            $nohup,
            $setsid,
            implode(' ', $escapedArgv),
            escapeshellarg($log)
        );
        @exec($cmd);
    }

    /**
     * @return array<string, mixed>
     */
    public function drive(
        float $linear,
        float $angular,
        bool $enterManual,
        string $why = '',
        string $pointer = '',
    ): array {
        // A direction has to come back while the cameras are publishing.
        // Restarting the agent, or waiting out a slow acknowledgement, is
        // what made the page say the drive did not answer.
        $payload = [
            'op' => 'drive',
            'linear' => $linear,
            'angular' => $angular,
            'enter_manual' => $enterManual,
        ];
        if ($why !== '') {
            $payload['why'] = $why;
        }
        if ($pointer !== '') {
            $payload['pointer'] = $pointer;
        }

        return $this->request($payload, 12.0, false);
    }

    /**
     * @param array<string, mixed> $payload
     * @param 'control'|'work' $session control wakes lights/drive; work wakes until a job latches
     * @return array<string, mixed>
     */
    public function publish(string $cmd, array $payload, string $session = 'control'): array
    {
        return $this->request([
            'op' => 'publish',
            'cmd' => $cmd,
            'payload' => $payload,
            'session' => $session,
        ]);
    }

    /**
     * @param array<int, array{cmd: string, payload: array<string, mixed>}> $variants
     * @param 'control'|'work' $session
     * @return array<string, mixed>
     */
    public function publishVariants(array $variants, string $session = 'control'): array
    {
        return $this->request([
            'op' => 'publish_variants',
            'variants' => $variants,
            'session' => $session,
        ]);
    }

    /**
     * Fetch telemetry via the persistent agent (avoids competing MQTT clients).
     *
     * @return array<string, mixed>
     */
    /**
     * Read saved plans on the agent's cloud session.
     *
     * @return array<string, mixed>
     */
    public function readPlans(float $timeoutSeconds = 20.0): array
    {
        return $this->request([
            'op' => 'read_plans',
            'timeout' => $timeoutSeconds,
        ], max(8.0, $timeoutSeconds + 4.0));
    }

    public function telemetry(
        float $timeoutSeconds = 4.0,
        bool $wifi = true,
        bool $preferCache = false,
        bool $autoStart = true,
    ): array {
        $payload = [
            'op' => 'telemetry',
            'timeout' => $timeoutSeconds,
            'wifi' => $wifi,
        ];
        if ($preferCache) {
            $payload['prefer_cache'] = true;
        }
        // Cached / browser polls should not wait out a full get_status window.
        $socketWait = $preferCache
            ? max(2.0, $timeoutSeconds + 1.0)
            : max(12.0, $timeoutSeconds + 6.0);

        return $this->request($payload, $socketWait, $autoStart);
    }

    /**
     * Turn lights on/off with agent-side hold (re-publishes light_ctrl so they stay lit).
     *
     * @return array<string, mixed>
     */
    public function lights(bool $on): array
    {
        return $this->request([
            'op' => 'lights',
            'on' => $on,
        ]);
    }

    /**
     * Hold or release desired app-controller role (force get_controller when on).
     *
     * @return array<string, mixed>
     */
    public function controller(bool $on): array
    {
        return $this->request([
            'op' => 'controller',
            'on' => $on,
        ], 12.0);
    }

    /**
     * Sound buzzer (wakes controller session; also tries song_cmd).
     *
     * @return array<string, mixed>
     */
    public function buzzer(): array
    {
        // Holds cmd_buzzer on for ~1.6s plus song probes.
        return $this->request([
            'op' => 'buzzer',
        ], 20.0);
    }

    /**
     * @param int|string $planId
     * @return array<string, mixed>
     */
    public function startPlan(int|string $planId, int $percent = 0): array
    {
        return $this->request([
            'op' => 'start_plan',
            'plan_id' => $planId,
            'percent' => $percent,
        ], 12.0);
    }

    /**
     * @return array<string, mixed>
     */
    public function returnToDock(): array
    {
        return $this->request([
            'op' => 'return_to_dock',
        ], 12.0);
    }

    /**
     * Immediate stop (no confirm, no data_feedback wait).
     *
     * @return array<string, mixed>
     */
    public function stop(): array
    {
        return $this->request([
            'op' => 'stop',
        ], 6.0);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function request(array $payload, ?float $timeoutSeconds = null, bool $autoStart = true): array
    {
        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            "tcp://{$this->host}:{$this->port}",
            $errno,
            $errstr,
            0.4
        );
        if ($socket === false && $autoStart) {
            $this->ensureStarted();
            $socket = @stream_socket_client(
                "tcp://{$this->host}:{$this->port}",
                $errno,
                $errstr,
                0.4
            );
        }
        if ($socket === false) {
            throw new \RuntimeException(
                'Yarbo cloud agent is not running. Set account email/password in Settings → Yarbo, '
                . 'then start with ./scripts/dev.sh.'
            );
        }

        $timeout = $timeoutSeconds ?? $this->timeoutSeconds;
        $payload['id'] = bin2hex(random_bytes(4));
        fwrite($socket, json_encode($payload, JSON_UNESCAPED_SLASHES) . "\n");

        $line = $this->readLine($socket, $timeout);
        fclose($socket);

        if ($line === false || trim($line) === '') {
            throw new \RuntimeException('No response from MQTT agent');
        }

        $decoded = json_decode($line, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Invalid response from MQTT agent');
        }

        return $decoded;
    }

    /**
     * Read one line, and give up when the deadline passes.
     *
     * stream_set_timeout does not always stop fgets, so a direction waited
     * until the browser gave up.
     */
    private function readLine($socket, float $timeoutSeconds): string
    {
        $deadline = microtime(true) + max(0.2, $timeoutSeconds);
        $buf = '';
        stream_set_blocking($socket, false);
        while (microtime(true) < $deadline) {
            $remaining = $deadline - microtime(true);
            $read = [$socket];
            $write = null;
            $except = null;
            $ready = @stream_select($read, $write, $except, 0, (int) min(200000, max(0, $remaining) * 1000000));
            if ($ready === false) {
                break;
            }
            if ($ready === 0) {
                continue;
            }
            $chunk = fread($socket, 8192);
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($socket);
                if (!empty($meta['eof'])) {
                    break;
                }
                continue;
            }
            $buf .= $chunk;
            $nl = strpos($buf, "\n");
            if ($nl !== false) {
                return substr($buf, 0, $nl);
            }
        }

        return '';
    }
}

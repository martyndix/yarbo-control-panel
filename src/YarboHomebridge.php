<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Optional Homebridge companion (Config UI on port 8581).
 * Installed from Settings → Home; runs beside the panel, not as a Yarbo module.
 */
final class YarboHomebridge
{
    public const PORT = 8581;

    public function __construct(private readonly string $projectRoot)
    {
    }

    public function statusPath(): string
    {
        return $this->projectRoot . '/data/homebridge-setup.json';
    }

    public function nodeStatusPath(): string
    {
        return $this->projectRoot . '/data/homebridge-node.json';
    }

    public function port(): int
    {
        $env = trim((string) (getenv('YARBO_HOMEBRIDGE_PORT') ?: ''));
        if ($env !== '' && ctype_digit($env)) {
            return max(1, min(65535, (int) $env));
        }

        return self::PORT;
    }

    public function portUp(): bool
    {
        $port = $this->port();
        $errno = 0;
        $err = '';
        $socket = @fsockopen('127.0.0.1', $port, $errno, $err, 0.8);
        if ($socket === false) {
            return false;
        }
        fclose($socket);

        return true;
    }

    public function installed(): bool
    {
        foreach (['/usr/bin/homebridge', '/usr/local/bin/homebridge'] as $bin) {
            if (is_file($bin) || is_executable($bin)) {
                return true;
            }
        }
        if (is_file('/lib/systemd/system/homebridge.service') || is_file('/etc/systemd/system/homebridge.service')) {
            return true;
        }
        $unit = trim((string) shell_exec('systemctl list-unit-files homebridge.service 2>/dev/null | grep -c homebridge.service'));

        return $unit !== '' && (int) $unit > 0;
    }

    public function nodeBinary(): ?string
    {
        foreach ([
            '/opt/homebridge/bin/node',
            '/usr/lib/homebridge/bin/node',
        ] as $bin) {
            if (is_file($bin) && is_executable($bin)) {
                return $bin;
            }
        }
        $which = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($which !== '' && is_executable($which)) {
            return $which;
        }

        return null;
    }

    public function nodeVersion(): ?string
    {
        $bin = $this->nodeBinary();
        if ($bin === null) {
            return null;
        }
        $out = trim((string) shell_exec(escapeshellarg($bin) . ' -v 2>/dev/null'));

        return $out !== '' ? $out : null;
    }

    /**
     * @return array{state: string, updating: bool, version: ?string, message: ?string, error: ?string, updated_at: ?string}
     */
    public function nodeStatus(): array
    {
        $version = $this->nodeVersion();
        $state = 'idle';
        $message = null;
        $error = null;
        $updatedAt = null;
        $path = $this->nodeStatusPath();
        if (is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (is_array($decoded)) {
                $state = (string) ($decoded['state'] ?? 'idle');
                $message = isset($decoded['message']) ? (string) $decoded['message'] : null;
                $error = isset($decoded['error']) ? (string) $decoded['error'] : null;
                $updatedAt = isset($decoded['updated_at']) ? (string) $decoded['updated_at'] : null;
                $fileVer = isset($decoded['version']) ? (string) $decoded['version'] : null;
                if ($version === null && $fileVer !== null && $fileVer !== '') {
                    $version = $fileVer;
                }
                if ($state === 'running' && $updatedAt !== null && $updatedAt !== '') {
                    $stamp = strtotime($updatedAt) ?: 0;
                    // Node downloads can take several minutes.
                    if ($stamp > 0 && (time() - $stamp) > 900) {
                        $state = 'failed';
                        $error = $error !== null && $error !== ''
                            ? $error
                            : 'Node.js update took too long. Tap Update Node.js to try again.';
                    }
                }
            }
        }

        return [
            'state' => $state !== '' ? $state : 'idle',
            'updating' => $state === 'running',
            'version' => $version,
            'message' => $message !== '' ? $message : null,
            'error' => $error !== '' ? $error : null,
            'updated_at' => $updatedAt !== '' ? $updatedAt : null,
        ];
    }

    /**
     * @return array{ok: bool, state: string, message: ?string, error: ?string, ready: bool, installed: bool, port: int, url: string, updated_at: ?string, node: array<string, mixed>}
     */
    public function status(): array
    {
        $ready = $this->portUp();
        $installed = $ready || $this->installed();
        $port = $this->port();
        $node = $this->nodeStatus();
        $state = $ready ? 'done' : ($installed ? 'installed' : 'idle');
        $message = $ready
            ? 'Homebridge is running'
            : ($installed ? 'Homebridge is installed but not listening yet' : null);
        $error = null;
        $updatedAt = null;
        $path = $this->statusPath();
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
                    $state = $fileState !== '' ? $fileState : $state;
                    $message = isset($decoded['message']) ? (string) $decoded['message'] : $message;
                    $error = isset($decoded['error']) ? (string) $decoded['error'] : null;
                    if ($state === 'running' && $updatedAt !== '') {
                        $stamp = strtotime($updatedAt) ?: 0;
                        if ($stamp > 0 && (time() - $stamp) > 420) {
                            $state = 'failed';
                            $error = $error !== null && $error !== ''
                                ? $error
                                : 'Homebridge setup took too long. Tap Install Homebridge to try again.';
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
            'installed' => $installed,
            'port' => $port,
            'url' => 'http://HOST:' . $port . '/',
            'updated_at' => $updatedAt !== '' ? $updatedAt : null,
            'node' => $node,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function startSetup(): array
    {
        $status = $this->status();
        if (($status['node']['updating'] ?? false) === true) {
            return ['ok' => false, 'error' => 'Node.js update is still running. Wait for it to finish.'];
        }
        if (($status['ready'] ?? false) === true) {
            return [
                'ok' => true,
                'started' => false,
                'message' => 'Homebridge is already running',
                'homebridge' => $status,
            ];
        }
        if (($status['state'] ?? '') === 'running') {
            return [
                'ok' => true,
                'started' => false,
                'message' => (string) ($status['message'] ?? 'Setup is already running'),
                'homebridge' => $status,
            ];
        }

        return $this->spawnJob('setup', 'Setting up Homebridge. First time can take a few minutes.');
    }

    /**
     * @return array<string, mixed>
     */
    public function startUpdateNode(): array
    {
        $status = $this->status();
        if (!($status['installed'] ?? false)) {
            return ['ok' => false, 'error' => 'Install Homebridge first, then tap Update Node.js.'];
        }
        if (($status['state'] ?? '') === 'running') {
            return ['ok' => false, 'error' => 'Homebridge setup is still running. Wait for it to finish.'];
        }
        if (($status['node']['updating'] ?? false) === true) {
            return [
                'ok' => true,
                'started' => false,
                'message' => (string) ($status['node']['message'] ?? 'Node.js update is already running'),
                'homebridge' => $status,
            ];
        }

        return $this->spawnJob('update-node', 'Updating Node.js for Homebridge. This can take a few minutes.');
    }

    /**
     * @return array<string, mixed>
     */
    private function spawnJob(string $job, string $runningMessage): array
    {
        $script = $this->projectRoot . '/scripts/homebridge_setup.sh';
        $fallback = $this->projectRoot . '/scripts/lib/homebridge.sh';
        if (!is_file($script) && !is_file($fallback)) {
            return ['ok' => false, 'error' => 'Homebridge setup script is missing. Update the panel first.'];
        }
        $dataDir = $this->projectRoot . '/data';
        if (!is_dir($dataDir) && !mkdir($dataDir, 0775, true) && !is_dir($dataDir)) {
            return ['ok' => false, 'error' => 'Could not create data directory'];
        }

        $isNode = $job === 'update-node';
        $statusPath = $isNode ? $this->nodeStatusPath() : $this->statusPath();
        $log = $dataDir . ($isNode ? '/homebridge-node.log' : '/homebridge-setup.log');
        $payload = [
            'state' => 'running',
            'message' => $runningMessage,
            'error' => null,
            'updated_at' => gmdate('c'),
        ];
        if ($isNode) {
            $payload['version'] = $this->nodeVersion();
        } else {
            $payload['port'] = $this->port();
        }
        @file_put_contents($statusPath, json_encode($payload, JSON_UNESCAPED_SLASHES) . "\n");

        if (is_file($script)) {
            $cmd = $isNode
                ? sprintf(
                    'nohup bash %s update-node >> %s 2>&1 < /dev/null &',
                    escapeshellarg($script),
                    escapeshellarg($log)
                )
                : sprintf(
                    'nohup bash %s >> %s 2>&1 < /dev/null &',
                    escapeshellarg($script),
                    escapeshellarg($log)
                );
        } else {
            $cmd = $isNode
                ? sprintf(
                    'YARBO_HB_JOB=update-node nohup bash %s %s update-node >> %s 2>&1 < /dev/null &',
                    escapeshellarg($fallback),
                    escapeshellarg($this->projectRoot),
                    escapeshellarg($log)
                )
                : sprintf(
                    'nohup bash %s %s >> %s 2>&1 < /dev/null &',
                    escapeshellarg($fallback),
                    escapeshellarg($this->projectRoot),
                    escapeshellarg($log)
                );
        }

        if (!$this->spawnBackground($cmd, $log)) {
            @file_put_contents($statusPath, json_encode([
                'state' => 'failed',
                'message' => null,
                'error' => $isNode ? 'Could not start Node.js update' : 'Could not start Homebridge setup',
                'updated_at' => gmdate('c'),
            ], JSON_UNESCAPED_SLASHES) . "\n");

            return ['ok' => false, 'error' => $isNode ? 'Could not start Node.js update' : 'Could not start Homebridge setup'];
        }

        $status = $this->status();
        if ($isNode) {
            $status['node']['state'] = 'running';
            $status['node']['updating'] = true;
            $status['node']['message'] = $runningMessage;
            $status['node']['error'] = null;
        } else {
            $status['state'] = 'running';
            $status['ready'] = false;
            $status['message'] = $runningMessage;
        }

        return [
            'ok' => true,
            'started' => true,
            'message' => $runningMessage,
            'homebridge' => $status,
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
}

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

    /**
     * @return array{ok: bool, state: string, message: ?string, error: ?string, ready: bool, installed: bool, port: int, url: string, updated_at: ?string}
     */
    public function status(): array
    {
        $ready = $this->portUp();
        $installed = $ready || $this->installed();
        $port = $this->port();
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
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function startSetup(): array
    {
        $status = $this->status();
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
        $script = $this->projectRoot . '/scripts/homebridge_setup.sh';
        $fallback = $this->projectRoot . '/scripts/lib/homebridge.sh';
        if (!is_file($script) && !is_file($fallback)) {
            return ['ok' => false, 'error' => 'Homebridge setup script is missing. Update the panel first.'];
        }
        $dataDir = $this->projectRoot . '/data';
        if (!is_dir($dataDir) && !mkdir($dataDir, 0775, true) && !is_dir($dataDir)) {
            return ['ok' => false, 'error' => 'Could not create data directory'];
        }
        @file_put_contents($this->statusPath(), json_encode([
            'state' => 'running',
            'message' => 'Setting up Homebridge. First time can take a few minutes.',
            'error' => null,
            'port' => $this->port(),
            'updated_at' => gmdate('c'),
        ], JSON_UNESCAPED_SLASHES) . "\n");
        $log = $dataDir . '/homebridge-setup.log';
        $cmd = is_file($script)
            ? sprintf('nohup bash %s >> %s 2>&1 < /dev/null &', escapeshellarg($script), escapeshellarg($log))
            : sprintf(
                'nohup bash %s %s >> %s 2>&1 < /dev/null &',
                escapeshellarg($fallback),
                escapeshellarg($this->projectRoot),
                escapeshellarg($log)
            );
        if (!$this->spawnBackground($cmd, $log)) {
            @file_put_contents($this->statusPath(), json_encode([
                'state' => 'failed',
                'message' => null,
                'error' => 'Could not start Homebridge setup',
                'updated_at' => gmdate('c'),
            ], JSON_UNESCAPED_SLASHES) . "\n");

            return ['ok' => false, 'error' => 'Could not start Homebridge setup'];
        }

        $status = $this->status();
        $status['state'] = 'running';
        $status['ready'] = false;
        $status['message'] = 'Setting up Homebridge. First time can take a few minutes.';

        return [
            'ok' => true,
            'started' => true,
            'message' => $status['message'],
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

<?php

declare(strict_types=1);

namespace Yarbo;

final class YarboUpdate
{
    private const LOCK_STALE_SECONDS = 900;

    /** @var list<string> */
    private const ACTIVE_PROGRESS_STATES = ['running', 'pulling', 'composer', 'restarting', 'rebooting'];

    public const SERVICE_UNIT = '/etc/systemd/system/yarbo-panel.service';

    public function __construct(private readonly string $projectRoot)
    {
    }

    /**
     * An install from before panel.sh starts php -S straight from systemd, so
     * the background loops (sensor history, Vestaboard watcher, firmware builds)
     * never run. Updates cannot rewrite the unit without root, so tell the owner.
     *
     * @return array{needs_install: bool, command: string, message: string}
     */
    public function serviceCheck(string $unitPath = self::SERVICE_UNIT): array
    {
        $ok = ['needs_install' => false, 'command' => '', 'message' => ''];
        if (!is_file($unitPath) || !is_readable($unitPath)) {
            return $ok;
        }
        $unit = (string) @file_get_contents($unitPath);
        if ($unit === '' || str_contains($unit, 'scripts/panel.sh')) {
            return $ok;
        }

        return [
            'needs_install' => true,
            'command' => sprintf('cd %s && sudo ./scripts/install.sh', $this->projectRoot),
            'message' => 'The yarbo-panel service starts PHP directly instead of scripts/panel.sh, so background jobs '
                . '(sensor history, Vestaboard watcher, firmware builds) do not run and updates cannot restart the panel. '
                . 'Run this once on the Pi:',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function status(bool $fetchRemote = true): array
    {
        if (!$this->isGitInstall()) {
            $convert = sprintf(
                'curl -fsSL https://raw.githubusercontent.com/martyndix/yarbo-control-panel/main/scripts/pi_enable_git_updates.sh | sudo bash -s -- %s',
                $this->projectRoot
            );

            return [
                'ok' => true,
                'git_install' => false,
                'can_update' => false,
                'message' => 'Not a git clone (common after SD kit tarball). Convert once over SSH, then Updates work.',
                'convert_command' => $convert,
            ];
        }

        $result = $this->runScript($fetchRemote);
        if (!($result['ok'] ?? false)) {
            return array_merge([
                'git_install' => true,
                'can_update' => false,
            ], $result);
        }

        $merged = array_merge([
            'ok' => true,
            'git_install' => true,
            'can_update' => true,
        ], $result);

        if (($merged['update_available'] ?? false)) {
            $notes = YarboChangelog::pendingReleases($this->projectRoot);
            if ($notes['release_notes'] === []) {
                $notes = YarboChangelog::latestRemoteRelease($this->projectRoot);
            }
            $merged = array_merge($merged, $notes);
        }

        return $merged;
    }

    /**
     * @return array<string, mixed>
     */
    public function releaseNotes(): array
    {
        $installed = YarboChangelog::installedRelease($this->projectRoot);
        $check = $this->status(true);

        if (($check['update_available'] ?? false)) {
            $pending = $check['release_notes'] ?? [];
            if ($pending !== []) {
                return [
                    'ok' => true,
                    'mode' => 'pending',
                    'version' => $check['pending_version'] ?? null,
                    'release_notes' => $pending,
                    'update_available' => true,
                    'current_commit_short' => $check['current_commit_short'] ?? null,
                    'remote_commit_short' => $check['remote_commit_short'] ?? null,
                ];
            }
        }

        return [
            'ok' => true,
            'mode' => 'installed',
            'version' => $installed['version'],
            'release_notes' => $installed['release_notes'],
            'update_available' => (bool) ($check['update_available'] ?? false),
        ];
    }

    /**
     * Restart the systemd panel service (or signal panel.sh so systemd brings it back).
     *
     * @return array<string, mixed>
     */
    public function restartPanelAsync(): array
    {
        // Updates often die mid-"restarting" when systemctl kills the service cgroup,
        // leaving a stale progress/lock that blocked this button. Clear orphans first.
        $this->clearOrphanedUpdateState();

        if ($this->isUpdateRunning()) {
            return [
                'ok' => false,
                'error' => 'An update is already running — wait for it to finish',
                'progress' => $this->readProgress(),
            ];
        }

        if (!$this->ensureDataDir()) {
            return ['ok' => false, 'error' => 'Could not create data directory'];
        }

        $this->writeProgress([
            'state' => 'restarting',
            'message' => 'Panel restart requested from Settings',
            'started_at' => gmdate('c'),
            'updated_at' => gmdate('c'),
        ]);

        $logFile = $this->projectRoot . '/data/panel-restart.log';
        $statusFileArg = escapeshellarg($this->progressPath());
        $script = <<<BASH
set -euo pipefail
sleep 1
finish() {
  php -r 'file_put_contents(\$argv[1], json_encode([
    "state" => "done",
    "message" => "Panel restart finished",
    "updated_at" => gmdate("c"),
  ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");' {$statusFileArg} || true
}
if command -v systemctl >/dev/null 2>&1 && systemctl cat yarbo-panel.service >/dev/null 2>&1; then
  if sudo -n systemctl restart yarbo-panel 2>/dev/null; then
    echo "restarted via systemctl"
    finish
    exit 0
  fi
  echo "systemctl restart failed (sudoers?); signalling panel.sh" >&2
fi
# Fallback without sudo: stop panel.sh so systemd Restart=on-failure brings it back.
pkill -TERM -f '[s]cripts/panel.sh' 2>/dev/null || true
pkill -TERM -f '[s]cripts/panel_https_proxy.py' 2>/dev/null || true
echo "signalled panel processes"
finish
BASH;

        $cmd = sprintf(
            'nohup bash -c %s >> %s 2>&1 &',
            escapeshellarg($script),
            escapeshellarg($logFile)
        );

        if (!$this->spawnBackgroundCommand($cmd)) {
            $this->writeProgress([
                'state' => 'failed',
                'message' => 'Could not start panel restart',
                'error' => 'Could not start panel restart',
                'updated_at' => gmdate('c'),
            ]);

            return ['ok' => false, 'error' => 'Could not start panel restart'];
        }

        return [
            'ok' => true,
            'started' => true,
            'message' => 'Panel restart started. The page will reload when it is back.',
        ];
    }

    /**
     * Reboot the whole Raspberry Pi (not just yarbo-panel).
     *
     * Uses the existing passwordless yarbo-matter-setup root helper so a
     * Settings Update is enough — no second sudoers install required.
     *
     * @return array<string, mixed>
     */
    public function rebootPiAsync(): array
    {
        $this->clearOrphanedUpdateState();

        if ($this->isUpdateRunning()) {
            return [
                'ok' => false,
                'error' => 'An update is already running — wait for it to finish',
                'progress' => $this->readProgress(),
            ];
        }

        if (!$this->ensureDataDir()) {
            return ['ok' => false, 'error' => 'Could not create data directory'];
        }

        $wrapper = '/usr/local/sbin/yarbo-matter-setup';
        $script = $this->projectRoot . '/scripts/lib/matter_server.sh';
        if (!is_file($script) && !is_file($wrapper)) {
            return [
                'ok' => false,
                'error' => 'Pi reboot helper missing — run sudo ./scripts/install.sh once',
            ];
        }

        $this->writeProgress([
            'state' => 'rebooting',
            'message' => 'Full Pi reboot requested from Settings',
            'started_at' => gmdate('c'),
            'updated_at' => gmdate('c'),
        ]);

        $logFile = $this->projectRoot . '/data/panel-reboot.log';
        $rootArg = escapeshellarg($this->projectRoot);
        $wrapperArg = escapeshellarg($wrapper);
        $scriptArg = escapeshellarg($script);
        $logArg = escapeshellarg($logFile);
        $bash = <<<BASH
set -euo pipefail
sleep 1
ROOT={$rootArg}
WRAPPER={$wrapperArg}
SCRIPT={$scriptArg}
LOG={$logArg}
# Refresh the root helper from the panel tree, then reboot as root.
if [[ -f "\$SCRIPT" ]]; then
  sudo -n cp "\$SCRIPT" "\$WRAPPER" 2>/dev/null || true
  sudo -n chmod 755 "\$WRAPPER" 2>/dev/null || true
fi
if [[ -x "\$WRAPPER" ]] && sudo -n "\$WRAPPER" "\$ROOT" pi-reboot >> "\$LOG" 2>&1; then
  exit 0
fi
# Fallback when the wrapper is missing but reboot is already in sudoers.
if sudo -n /sbin/reboot >> "\$LOG" 2>&1; then
  exit 0
fi
if sudo -n /usr/sbin/reboot >> "\$LOG" 2>&1; then
  exit 0
fi
if command -v systemctl >/dev/null 2>&1 && sudo -n systemctl reboot >> "\$LOG" 2>&1; then
  exit 0
fi
echo "reboot failed — run: sudo ./scripts/install.sh" >> "\$LOG"
exit 1
BASH;

        $cmd = sprintf(
            'nohup bash -c %s >> %s 2>&1 &',
            escapeshellarg($bash),
            escapeshellarg($logFile)
        );

        if (!$this->spawnBackgroundCommand($cmd)) {
            $this->writeProgress([
                'state' => 'failed',
                'message' => 'Could not start Pi reboot',
                'error' => 'Could not start Pi reboot',
                'updated_at' => gmdate('c'),
            ]);

            return ['ok' => false, 'error' => 'Could not start Pi reboot'];
        }

        return [
            'ok' => true,
            'started' => true,
            'message' => 'Pi reboot started. Wait about a minute, then reload this page.',
        ];
    }

    /**
     * Drop leftover update lock/progress left when systemctl killed the updater mid-restart.
     */
    private function clearOrphanedUpdateState(): void
    {
        $lock = $this->lockPath();
        $progress = $this->readProgress();
        $state = (string) ($progress['state'] ?? '');
        $hasLock = is_file($lock);
        $age = 0;
        $stamp = strtotime((string) ($progress['started_at'] ?? $progress['updated_at'] ?? ''));
        if ($stamp > 0) {
            $age = time() - $stamp;
        }
        if ($hasLock) {
            $lockAge = time() - (int) filemtime($lock);
            // Lock with no live updater after a short window is orphaned.
            if ($lockAge > 45) {
                @unlink($lock);
                $hasLock = false;
            }
        }

        if ($hasLock) {
            return;
        }

        // No lock: active-looking progress is leftover from a killed update/restart.
        if (in_array($state, self::ACTIVE_PROGRESS_STATES, true)) {
            $this->writeProgress([
                'state' => 'done',
                'message' => 'Cleared stale update state',
                'updated_at' => gmdate('c'),
                'previous_state' => $state,
                'stale_age_seconds' => $age,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function runUpdateAsync(): array
    {
        if (!$this->isGitInstall()) {
            return [
                'ok' => false,
                'error' => 'Not a git clone — cannot update automatically',
            ];
        }

        if ($this->isUpdateRunning()) {
            return [
                'ok' => false,
                'error' => 'An update is already running',
                'progress' => $this->readProgress(),
            ];
        }

        if (!$this->ensureDataDir()) {
            return ['ok' => false, 'error' => 'Could not create data directory'];
        }

        // Do not run update.sh --check-only here: a remote git fetch can exceed
        // Funnel/Cloudflare (~100s) and the browser never sees "started". The
        // background job does the fetch/pull; already-latest finishes quickly.
        $this->writeProgress([
            'state' => 'running',
            'message' => 'Update started',
            'started_at' => gmdate('c'),
        ]);

        $script = $this->projectRoot . '/scripts/update.sh';
        $logFile = $this->projectRoot . '/data/update.log';
        $cmd = sprintf(
            'nohup bash %s >> %s 2>&1 &',
            escapeshellarg($script),
            escapeshellarg($logFile)
        );

        if (!$this->spawnBackgroundCommand($cmd)) {
            $this->writeProgress([
                'state' => 'failed',
                'message' => 'Could not start background update',
                'error' => 'Could not start background update',
                'updated_at' => gmdate('c'),
            ]);

            return ['ok' => false, 'error' => 'Could not start background update'];
        }

        return [
            'ok' => true,
            'started' => true,
            'message' => 'Update started. The panel will restart when finished.',
            'update_available' => true,
            'current_commit_short' => $this->localCommitShort(),
            'remote_commit_short' => null,
        ];
    }

    /**
     * Check out the version saved before the last update, or the 4.0.388 tag.
     *
     * @return array<string, mixed>
     */
    public function rollbackAsync(): array
    {
        if (!$this->isGitInstall()) {
            return [
                'ok' => false,
                'error' => 'Not a git clone — cannot restore a previous version',
            ];
        }

        if ($this->isUpdateRunning()) {
            return [
                'ok' => false,
                'error' => 'An update is already running',
                'progress' => $this->readProgress(),
            ];
        }

        if (!$this->ensureDataDir()) {
            return ['ok' => false, 'error' => 'Could not create data directory'];
        }

        $this->writeProgress([
            'state' => 'running',
            'message' => 'Restoring the previous version',
            'started_at' => gmdate('c'),
        ]);

        $script = $this->projectRoot . '/scripts/update.sh';
        $logFile = $this->projectRoot . '/data/update.log';
        $cmd = sprintf(
            'nohup bash %s --rollback >> %s 2>&1 &',
            escapeshellarg($script),
            escapeshellarg($logFile)
        );

        if (!$this->spawnBackgroundCommand($cmd)) {
            $this->writeProgress([
                'state' => 'failed',
                'message' => 'Could not start the restore',
                'error' => 'Could not start the restore',
                'updated_at' => gmdate('c'),
            ]);

            return ['ok' => false, 'error' => 'Could not start the restore'];
        }

        return [
            'ok' => true,
            'started' => true,
            'message' => 'Restoring the previous version. Logins and Home rooms stay.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function readProgress(): array
    {
        $path = $this->progressPath();
        if (!is_file($path)) {
            return ['ok' => true, 'state' => 'idle'];
        }

        $raw = file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            return ['ok' => true, 'state' => 'unknown'];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return ['ok' => true, 'state' => 'unknown'];
        }

        return array_merge(['ok' => true], $decoded);
    }

    public function isGitInstall(): bool
    {
        return is_dir($this->projectRoot . '/.git') && is_file($this->projectRoot . '/scripts/update.sh');
    }

    public function localCommitShort(): ?string
    {
        $git = $this->projectRoot . '/.git';
        if (!is_dir($git)) {
            return null;
        }
        $head = @file_get_contents($git . '/HEAD');
        if (!is_string($head)) {
            return null;
        }
        $head = trim($head);
        if (preg_match('/^[0-9a-f]{7,40}$/i', $head) === 1) {
            return strtolower(substr($head, 0, 7));
        }
        if (preg_match('#^ref:\s*(.+)$#', $head, $m) !== 1) {
            return null;
        }
        $ref = trim($m[1]);
        $refFile = $git . '/' . $ref;
        if (is_file($refFile)) {
            $sha = trim((string) @file_get_contents($refFile));
            if (preg_match('/^[0-9a-f]{7,40}$/i', $sha) === 1) {
                return strtolower(substr($sha, 0, 7));
            }
        }
        $packed = @file_get_contents($git . '/packed-refs');
        if (!is_string($packed) || $packed === '') {
            return null;
        }
        foreach (preg_split('/\R/', $packed) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '^')) {
                continue;
            }
            if (preg_match('/^([0-9a-f]{7,40})\s+' . preg_quote($ref, '/') . '$/i', $line, $pm) === 1) {
                return strtolower(substr($pm[1], 0, 7));
            }
        }

        return null;
    }

    public function isUpdateRunning(): bool
    {
        $this->clearStaleUpdateLock();

        if (is_file($this->lockPath())) {
            return true;
        }

        $progress = $this->readProgress();
        $state = (string) ($progress['state'] ?? '');
        if (!in_array($state, self::ACTIVE_PROGRESS_STATES, true)) {
            return false;
        }

        // Without a lock file the updater is not alive — progress alone is stale
        // (common after systemctl restart kills the update cgroup mid-"restarting").
        if ($state === 'restarting' || $state === 'rebooting') {
            $this->writeProgress([
                'state' => 'done',
                'message' => $state === 'rebooting'
                    ? 'Cleared stale rebooting state'
                    : 'Cleared stale restarting state',
                'updated_at' => gmdate('c'),
            ]);

            return false;
        }

        $startedAt = strtotime((string) ($progress['started_at'] ?? $progress['updated_at'] ?? ''));
        if ($startedAt > 0 && (time() - $startedAt) < 120) {
            return true;
        }

        return false;
    }

    private function clearStaleUpdateLock(): void
    {
        $lock = $this->lockPath();
        if (!is_file($lock)) {
            return;
        }

        $progress = $this->readProgress();
        $state = (string) ($progress['state'] ?? '');
        if (!in_array($state, self::ACTIVE_PROGRESS_STATES, true)) {
            @unlink($lock);

            return;
        }

        $age = time() - (int) filemtime($lock);
        if ($age > self::LOCK_STALE_SECONDS) {
            @unlink($lock);
            $this->writeProgress(array_merge($progress, [
                'state' => 'failed',
                'message' => 'Update timed out',
                'error' => 'Update lock expired after ' . self::LOCK_STALE_SECONDS . ' seconds',
                'updated_at' => gmdate('c'),
            ]));
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function writeProgress(array $payload): void
    {
        $this->ensureDataDir();
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            file_put_contents($this->progressPath(), $json . "\n", LOCK_EX);
        }
    }

    private function progressPath(): string
    {
        return $this->projectRoot . '/data/update-status.json';
    }

    private function lockPath(): string
    {
        return $this->projectRoot . '/data/.update-running';
    }

    private function ensureDataDir(): bool
    {
        $dataDir = $this->projectRoot . '/data';

        return is_dir($dataDir) || mkdir($dataDir, 0755, true) || is_dir($dataDir);
    }

    private function spawnBackgroundCommand(string $command): bool
    {
        $descriptorSpec = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open(
            ['bash', '-c', $command],
            $descriptorSpec,
            $pipes,
            $this->projectRoot,
            $this->processEnvironment()
        );

        if (!is_resource($process)) {
            return false;
        }

        fclose($pipes[0]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        return true;
    }

    /**
     * @return array<string, string>
     */
    private function processEnvironment(): array
    {
        $home = getenv('HOME') ?: '';
        if ($home === '') {
            $home = $this->projectRoot;
        }

        return [
            'HOME' => $home,
            'PATH' => getenv('PATH') ?: '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
            'GIT_TERMINAL_PROMPT' => '0',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function runScript(bool $checkOnly): array
    {
        $script = $this->projectRoot . '/scripts/update.sh';
        if (!is_file($script)) {
            return ['ok' => false, 'error' => 'update.sh not found'];
        }

        $args = ['bash', $script];
        if ($checkOnly) {
            $args[] = '--check-only';
        }

        $descriptorSpec = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($args, $descriptorSpec, $pipes, $this->projectRoot, $this->processEnvironment());
        if (!is_resource($process)) {
            return ['ok' => false, 'error' => 'Could not start update script'];
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]) ?: '';
        $stderr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        $decoded = $this->decodeScriptOutput($stdout);
        if (!is_array($decoded)) {
            return [
                'ok' => false,
                'error' => trim($stderr !== '' ? $stderr : 'Invalid JSON from update script'),
                'stdout' => $stdout,
                'exit_code' => $exitCode,
            ];
        }

        if ($exitCode !== 0 && ($decoded['ok'] ?? true)) {
            $decoded['ok'] = false;
            $decoded['error'] = (string) ($decoded['error'] ?? 'Update script failed');
        }

        return $decoded;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeScriptOutput(string $stdout): ?array
    {
        $trimmed = trim($stdout);
        if ($trimmed === '') {
            return null;
        }

        $decoded = json_decode($trimmed, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $lines = preg_split('/\R/', $trimmed) ?: [];
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $line = trim($lines[$i]);
            if ($line === '' || $line[0] !== '{') {
                continue;
            }
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }
}

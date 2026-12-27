<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Settings → Recovery steps for moving the SD card to another Pi.
 */
final class YarboPiMove
{
    private string $backupError = '';

    public function __construct(private readonly string $projectRoot)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $mem = $this->memory();
        $progress = $this->readProgress();
        $pi = $this->isRaspberryPi();
        $running = ($progress['state'] ?? '') === 'running';
        $rebootRequired = is_file('/var/run/reboot-required');

        return [
            'ok' => true,
            'raspberry_pi' => $pi,
            'model' => $this->model(),
            'mem_total_mb' => $mem['total_mb'],
            'mem_available_mb' => $mem['available_mb'],
            'mem_label' => $this->memoryLabel($mem['total_mb'], $mem['available_mb']),
            'reboot_required' => $rebootRequired,
            'upgrade' => $progress,
            'shutdown' => $this->readShutdown(),
            'can_upgrade' => $pi && !$running,
            'can_shutdown' => $pi && !$running && !$rebootRequired,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function startUpgrade(): array
    {
        if (!$this->isRaspberryPi()) {
            return ['ok' => false, 'error' => 'OS update from Settings runs on the Raspberry Pi.'];
        }
        $progress = $this->readProgress();
        if (($progress['state'] ?? '') === 'running') {
            return ['ok' => false, 'error' => 'An OS update is already running.', 'upgrade' => $progress];
        }
        if (!$this->ensureDataDir()) {
            return ['ok' => false, 'error' => 'Could not create data directory'];
        }

        $this->writeProgress('running', 'Starting OS update');
        $log = $this->projectRoot . '/data/pi-os-upgrade.log';
        @file_put_contents($log, '');
        $root = escapeshellarg($this->projectRoot);
        $wrapper = escapeshellarg($this->wrapperPath());
        $script = escapeshellarg($this->projectRoot . '/scripts/lib/matter_server.sh');
        $status = $this->statusArg();
        $bash = <<<BASH
set -euo pipefail
ROOT={$root}
WRAPPER={$wrapper}
SCRIPT={$script}
STATUS={$status}
fail() {
  php -r 'file_put_contents(\$argv[1], json_encode(["state"=>"failed","message"=>\$argv[2],"updated_at"=>gmdate("c")])."\\n");' "\$STATUS" "\$1"
  exit 1
}
if [[ -f "\$SCRIPT" ]] && { [[ ! -r "\$WRAPPER" ]] || ! grep -q 'os-upgrade' "\$WRAPPER" 2>/dev/null; }; then
  sudo -n "\$WRAPPER" "\$ROOT" >/dev/null 2>&1 || true
fi
if [[ ! -x "\$WRAPPER" ]] || ! grep -q 'os-upgrade' "\$WRAPPER" 2>/dev/null; then
  fail "OS update could not start. Update the panel, then try again."
fi
if sudo -n "\$WRAPPER" "\$ROOT" os-upgrade; then
  exit 0
fi
if php -r '\$j=json_decode((string)@file_get_contents(\$argv[1]), true); exit(is_array(\$j) && ((\$j["state"]??"")==="failed" || (\$j["state"]??"")==="done") ? 0 : 1);' "\$STATUS"; then
  exit 1
fi
fail "OS update failed. Check the Pi is online, then try again."
BASH;
        $cmd = 'nohup bash -c ' . escapeshellarg($bash) . ' >> ' . escapeshellarg($log) . ' 2>&1 &';
        exec($cmd);

        return [
            'ok' => true,
            'started' => true,
            'message' => 'OS update started. This can take several minutes. Leave this page open.',
            'upgrade' => $this->readProgress(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function shutdown(): array
    {
        if (!$this->isRaspberryPi()) {
            return ['ok' => false, 'error' => 'Shut down from Settings runs on the Raspberry Pi.'];
        }
        $progress = $this->readProgress();
        if (($progress['state'] ?? '') === 'running') {
            return ['ok' => false, 'error' => 'Wait for the OS update to finish before shutting down.'];
        }
        if (is_file('/var/run/reboot-required')) {
            return ['ok' => false, 'error' => 'Reboot the Pi first so the OS update is running, then shut down.'];
        }
        if (!$this->ensureDataDir()) {
            return ['ok' => false, 'error' => 'Could not create data directory'];
        }

        $this->writeShutdown('starting', 'Shutting down');
        $root = escapeshellarg($this->projectRoot);
        $wrapper = escapeshellarg($this->wrapperPath());
        $script = escapeshellarg($this->projectRoot . '/scripts/lib/matter_server.sh');
        $status = escapeshellarg($this->projectRoot . '/data/pi-shutdown.json');
        $log = escapeshellarg($this->projectRoot . '/data/pi-shutdown.log');
        $bash = <<<BASH
set -euo pipefail
sleep 1
ROOT={$root}
WRAPPER={$wrapper}
SCRIPT={$script}
STATUS={$status}
fail() {
  php -r 'file_put_contents(\$argv[1], json_encode(["state"=>"failed","message"=>\$argv[2],"updated_at"=>gmdate("c")])."\\n");' "\$STATUS" "\$1"
  exit 1
}
if [[ -f "\$SCRIPT" ]] && { [[ ! -r "\$WRAPPER" ]] || ! grep -q 'pi-shutdown' "\$WRAPPER" 2>/dev/null; }; then
  sudo -n "\$WRAPPER" "\$ROOT" >/dev/null 2>&1 || true
fi
if [[ ! -x "\$WRAPPER" ]] || ! grep -q 'pi-shutdown' "\$WRAPPER" 2>/dev/null; then
  fail "Shutdown could not start. Update the panel, then try again."
fi
if sudo -n "\$WRAPPER" "\$ROOT" pi-shutdown; then
  exit 0
fi
fail "Shutdown failed. The Pi is still on."
BASH;
        $cmd = 'nohup bash -c ' . escapeshellarg($bash) . ' >> ' . $log . ' 2>&1 &';
        exec($cmd);

        return [
            'ok' => true,
            'message' => 'Shutting down. Wait until the Pi is off, then unplug the power before moving the card.',
        ];
    }

    public function backupPath(): ?string
    {
        $this->backupError = '';
        if (!$this->ensureDataDir()) {
            $this->backupError = 'Could not create the data directory for the backup.';

            return null;
        }
        $path = $this->projectRoot . '/data/yarbo-pi-backup.zip';
        if (is_file($path)) {
            @unlink($path);
        }
        if (class_exists(\ZipArchive::class) && $this->writeZipArchive($path)) {
            return $path;
        }
        if ($this->writePythonZip($path)) {
            return $path;
        }
        if ($this->backupError === '') {
            $this->backupError = 'Could not build the backup zip.';
        }

        return null;
    }

    public function backupError(): string
    {
        return $this->backupError !== '' ? $this->backupError : 'Could not build the backup zip.';
    }

    private function writeZipArchive(string $path): bool
    {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            $this->backupError = 'Could not create the backup zip.';

            return false;
        }
        $config = $this->projectRoot . '/config.php';
        if (is_file($config) && is_readable($config)) {
            $zip->addFile($config, 'config.php');
        }
        $data = $this->projectRoot . '/data';
        if (is_dir($data)) {
            $this->addData($zip, $data, 'data');
        }
        if ($zip->close() !== true || !is_file($path) || filesize($path) < 1) {
            @unlink($path);
            $this->backupError = 'The backup zip could not be finished.';

            return false;
        }

        return true;
    }

    private function writePythonZip(string $path): bool
    {
        $python = '';
        foreach (['/usr/bin/python3', '/usr/local/bin/python3'] as $candidate) {
            if (is_executable($candidate)) {
                $python = $candidate;
                break;
            }
        }
        if ($python === '') {
            $this->backupError = 'Could not build the backup zip. Python 3 is not available.';

            return false;
        }
        $code = <<<'PY'
import os, sys, zipfile
root, dest = sys.argv[1], sys.argv[2]
skip_names = {"yarbo-pi-backup.zip"}
def skip(name):
    return name in skip_names or name.endswith(".log") or name.endswith(".pid")
with zipfile.ZipFile(dest, "w", compression=zipfile.ZIP_DEFLATED) as archive:
    config = os.path.join(root, "config.php")
    if os.path.isfile(config) and os.access(config, os.R_OK):
        archive.write(config, "config.php")
    data = os.path.join(root, "data")
    if os.path.isdir(data):
        for dirpath, dirnames, filenames in os.walk(data):
            dirnames[:] = [name for name in dirnames if not skip(name)]
            for name in filenames:
                if skip(name):
                    continue
                full = os.path.join(dirpath, name)
                if not os.path.isfile(full) or not os.access(full, os.R_OK):
                    continue
                archive.write(full, os.path.relpath(full, root))
PY;
        $cmd = escapeshellarg($python) . ' -c ' . escapeshellarg($code) . ' '
            . escapeshellarg($this->projectRoot) . ' ' . escapeshellarg($path);
        $lines = [];
        $codeExit = 0;
        exec($cmd . ' 2>&1', $lines, $codeExit);
        if ($codeExit !== 0 || !is_file($path) || filesize($path) < 1) {
            @unlink($path);
            $detail = trim(implode(' ', $lines));
            $this->backupError = 'Could not build the backup zip.'
                . ($detail !== '' ? ' ' . $detail : '');

            return false;
        }

        return true;
    }

    private function addData(\ZipArchive $zip, string $dir, string $prefix): void
    {
        $items = @scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            if ($name === 'yarbo-pi-backup.zip' || str_ends_with($name, '.log') || str_ends_with($name, '.pid')) {
                continue;
            }
            $full = $dir . '/' . $name;
            $local = $prefix . '/' . $name;
            if (is_link($full)) {
                continue;
            }
            if (is_dir($full)) {
                $zip->addEmptyDir($local);
                $this->addData($zip, $full, $local);
            } elseif (is_file($full) && is_readable($full)) {
                $zip->addFile($full, $local);
            }
        }
    }

    /**
     * @return array{state: string, message: string}
     */
    public function readProgress(): array
    {
        $path = $this->projectRoot . '/data/pi-os-upgrade.json';
        $empty = ['state' => 'idle', 'message' => ''];
        if (!is_file($path)) {
            return $empty;
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            return $empty;
        }

        $state = (string) ($decoded['state'] ?? 'idle');
        $message = (string) ($decoded['message'] ?? '');
        if ($state === 'running' && $this->upgradeStopped($decoded)) {
            return [
                'state' => 'failed',
                'message' => 'OS update stopped before it finished. Try again.',
            ];
        }

        return [
            'state' => $state,
            'message' => $message,
        ];
    }

    /**
     * @param array<string, mixed> $decoded
     */
    private function upgradeStopped(array $decoded): bool
    {
        $updated = strtotime((string) ($decoded['updated_at'] ?? '')) ?: 0;
        $age = $updated > 0 ? time() - $updated : 0;
        $pid = (int) ($decoded['pid'] ?? 0);
        if ($pid > 0) {
            return !is_dir('/proc/' . $pid) && $age > 20;
        }

        return $age > 600;
    }

    /**
     * @return array{state: string, message: string}
     */
    private function readShutdown(): array
    {
        $path = $this->projectRoot . '/data/pi-shutdown.json';
        $empty = ['state' => 'idle', 'message' => ''];
        if (!is_file($path)) {
            return $empty;
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            return $empty;
        }

        return [
            'state' => (string) ($decoded['state'] ?? 'idle'),
            'message' => (string) ($decoded['message'] ?? ''),
        ];
    }

    private function writeShutdown(string $state, string $message): void
    {
        file_put_contents($this->projectRoot . '/data/pi-shutdown.json', json_encode([
            'state' => $state,
            'message' => $message,
            'updated_at' => gmdate('c'),
        ], JSON_UNESCAPED_SLASHES) . "\n");
    }

    private function writeProgress(string $state, string $message): void
    {
        file_put_contents($this->projectRoot . '/data/pi-os-upgrade.json', json_encode([
            'state' => $state,
            'message' => $message,
            'updated_at' => gmdate('c'),
        ], JSON_UNESCAPED_SLASHES) . "\n");
    }

    private function statusArg(): string
    {
        return escapeshellarg($this->projectRoot . '/data/pi-os-upgrade.json');
    }

    /**
     * @return array{total_mb: int|null, available_mb: int|null}
     */
    private function memory(): array
    {
        $raw = @file_get_contents('/proc/meminfo');
        if (!is_string($raw)) {
            return ['total_mb' => null, 'available_mb' => null];
        }
        $total = null;
        $available = null;
        if (preg_match('/^MemTotal:\s+(\d+)/m', $raw, $match) === 1) {
            $total = (int) round(((int) $match[1]) / 1024);
        }
        if (preg_match('/^MemAvailable:\s+(\d+)/m', $raw, $match) === 1) {
            $available = (int) round(((int) $match[1]) / 1024);
        }

        return ['total_mb' => $total, 'available_mb' => $available];
    }

    private function memoryLabel(?int $totalMb, ?int $availableMb): string
    {
        if ($totalMb === null || $totalMb <= 0) {
            return 'Memory unknown';
        }
        $label = $this->gbLabel($totalMb) . ' GB RAM';
        if ($availableMb !== null && $availableMb > 0) {
            $label .= ', ' . $this->gbLabel($availableMb) . ' GB free';
        }

        return $label;
    }

    private function gbLabel(int $mb): string
    {
        $gb = $mb / 1024;

        return $gb >= 10 ? (string) (int) round($gb) : number_format($gb, 1);
    }

    public function isRaspberryPi(): bool
    {
        return str_contains($this->model(), 'Raspberry Pi');
    }

    private function model(): string
    {
        foreach (['/proc/device-tree/model', '/sys/firmware/devicetree/base/model'] as $path) {
            $raw = @file_get_contents($path);
            if (!is_string($raw) || $raw === '') {
                continue;
            }
            $model = trim(str_replace("\0", '', $raw));
            if ($model !== '') {
                return $model;
            }
        }

        return '';
    }

    private function wrapperPath(): string
    {
        return '/usr/local/sbin/yarbo-matter-setup';
    }

    private function ensureDataDir(): bool
    {
        $dir = $this->projectRoot . '/data';

        return is_dir($dir) || mkdir($dir, 0775, true) || is_dir($dir);
    }
}

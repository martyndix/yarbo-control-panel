<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Pi / host CPU + RAM snapshot for Settings → Updates.
 */
final class YarboHostResources
{
    /** @var callable|null */
    private $runner;

    public function __construct(
        private readonly string $projectRoot = '',
        private readonly string $sysRoot = '',
        ?callable $runner = null
    ) {
        $this->runner = $runner;
    }

    /**
     * @return array{
     *   ok: bool,
     *   cores: int,
     *   load_1: float|null,
     *   load_ratio: float|null,
     *   cpu_pct: float|null,
     *   mem_total_mb: int|null,
     *   mem_available_mb: int|null,
     *   mem_used_mb: int|null,
     *   mem_used_pct: float|null,
     *   mem_available_pct: float|null,
     *   level: string,
     *   label: string,
     *   detail: string,
     *   cpu_level: string,
     *   mem_level: string,
     *   os: string,
     *   raspberry_pi: bool,
     *   temp_c: float|null,
     *   fan: array{fitted: bool, mode: string, speed: int, rpm: int|null, note: string}
     * }
     */
    public function snapshot(int $cpuSampleMs = 120): array
    {
        $os = PHP_OS_FAMILY === 'Darwin' ? 'darwin' : (PHP_OS_FAMILY === 'Linux' ? 'linux' : 'other');
        $cores = max(1, $this->cpuCount());
        $load1 = $this->loadOne();
        $loadRatio = $load1 !== null ? round($load1 / $cores, 2) : null;
        $cpuPct = $this->cpuBusyPercent($cpuSampleMs);
        $mem = $this->memory();

        $pi = $this->isRaspberryPi();
        $cpuLevel = $this->cpuLevel($loadRatio, $cpuPct);
        $memLevel = $this->memLevel($mem);
        $level = $this->worstLevel($cpuLevel, $memLevel);
        $label = match ($level) {
            'ok' => 'Spare capacity looks fine',
            'tight' => 'Running close to the limit',
            'low' => 'Not enough spare headroom',
            default => 'Host resources unknown',
        };
        $detail = $this->detail($level, $cpuLevel, $memLevel, $cores, $load1, $cpuPct, $mem);

        return [
            'ok' => $load1 !== null || ($mem['total_mb'] ?? null) !== null,
            'cores' => $cores,
            'load_1' => $load1,
            'load_ratio' => $loadRatio,
            'cpu_pct' => $cpuPct,
            'mem_total_mb' => $mem['total_mb'],
            'mem_available_mb' => $mem['available_mb'],
            'mem_used_mb' => $mem['used_mb'],
            'mem_used_pct' => $mem['used_pct'],
            'mem_available_pct' => $mem['available_pct'],
            'level' => $level,
            'label' => $label,
            'detail' => $detail,
            'cpu_level' => $cpuLevel,
            'mem_level' => $memLevel,
            'os' => $os,
            'raspberry_pi' => $pi,
            'temp_c' => $pi ? $this->piTempC() : null,
            'fan' => $pi ? $this->fanStatus() : ['fitted' => false, 'mode' => 'auto', 'speed' => 0, 'rpm' => null, 'note' => ''],
        ];
    }

    /**
     * Set the Pi fan speed. 0 returns it to automatic control.
     *
     * @return array<string, mixed>
     */
    public function setFanSpeed(int $speed): array
    {
        if ($speed < 0 || $speed > 100) {
            return ['ok' => false, 'error' => 'Fan speed must be from 0 to 100.'];
        }
        if (!$this->isRaspberryPi()) {
            return ['ok' => false, 'error' => 'Fan control is only available on a Raspberry Pi.'];
        }
        $fan = $this->fanStatus();
        if (!$fan['fitted']) {
            return ['ok' => false, 'error' => 'No fan is fitted on this Pi.'];
        }
        $result = $this->runFanHelper((string) $speed);
        if (($result['code'] ?? 1) !== 0) {
            $output = trim((string) ($result['output'] ?? ''));
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $output) ?: []), static function (string $line): bool {
                return $line !== '' && !str_contains($line, 'No such file or directory') && !str_contains($line, 'pi_fan.sh: line');
            }));
            $error = $lines !== [] ? implode(' ', $lines) : 'Could not change the fan.';
            if (str_contains($error, 'password is required')) {
                $error = 'The panel could not get permission to change the fan. Update the panel from Settings → Updates, then try again.';
            }

            return ['ok' => false, 'error' => $error];
        }
        $snapshot = $this->snapshot(120);
        $actualSpeed = (int) ($snapshot['fan']['speed'] ?? -1);
        $actualMode = (string) ($snapshot['fan']['mode'] ?? '');
        $output = trim((string) ($result['output'] ?? ''));
        if ($speed > 0 && $actualMode === 'auto' && str_contains($output, 'too slow')) {
            $note = trim((string) ($snapshot['fan']['note'] ?? ''));
            $snapshot['ok'] = true;
            $snapshot['message'] = $note !== ''
                ? $note
                : 'Fan returned to auto because that speed is too slow to keep the Pi cool.';

            return $snapshot;
        }
        $matched = $speed === 0
            ? $actualMode === 'auto'
            : $actualMode === 'manual' && abs($actualSpeed - $speed) <= 1;
        if (!$matched) {
            $snapshot['ok'] = false;
            $snapshot['error'] = $speed === 0
                ? 'The fan did not return to auto.'
                : 'The fan did not stay at that speed.';

            return $snapshot;
        }
        $snapshot['ok'] = true;
        $snapshot['message'] = $speed === 0 ? 'Fan is back on auto.' : 'Fan speed is ' . $speed . '%.';

        return $snapshot;
    }

    private function cpuCount(): int
    {
        if (is_file('/proc/cpuinfo')) {
            $raw = @file_get_contents('/proc/cpuinfo');
            if (is_string($raw) && preg_match_all('/^processor\s*:/m', $raw, $m) > 0) {
                return max(1, count($m[0]));
            }
        }
        if (PHP_OS_FAMILY === 'Darwin') {
            $n = trim((string) @shell_exec('sysctl -n hw.logicalcpu 2>/dev/null'));
            if ($n !== '' && ctype_digit($n)) {
                return max(1, (int) $n);
            }
        }
        $nproc = trim((string) @shell_exec('nproc 2>/dev/null'));
        if ($nproc !== '' && ctype_digit($nproc)) {
            return max(1, (int) $nproc);
        }

        return 1;
    }

    private function loadOne(): ?float
    {
        if (function_exists('sys_getloadavg')) {
            $avg = @sys_getloadavg();
            if (is_array($avg) && isset($avg[0]) && is_numeric($avg[0])) {
                return round((float) $avg[0], 2);
            }
        }
        if (is_file('/proc/loadavg')) {
            $raw = @file_get_contents('/proc/loadavg');
            if (is_string($raw) && preg_match('/^([0-9.]+)/', $raw, $m)) {
                return round((float) $m[1], 2);
            }
        }

        return null;
    }

    /**
     * Short busy sample from /proc/stat (Linux). Null on macOS / if unavailable.
     */
    private function cpuBusyPercent(int $sampleMs): ?float
    {
        if ($sampleMs <= 0 || !is_file('/proc/stat')) {
            return null;
        }
        $a = $this->readProcStatTotals();
        if ($a === null) {
            return null;
        }
        usleep(max(40, $sampleMs) * 1000);
        $b = $this->readProcStatTotals();
        if ($b === null) {
            return null;
        }
        $idleDelta = max(0, $b['idle'] - $a['idle']);
        $totalDelta = max(0, $b['total'] - $a['total']);
        if ($totalDelta <= 0) {
            return null;
        }
        $busy = 100.0 * (1.0 - ($idleDelta / $totalDelta));

        return round(max(0.0, min(100.0, $busy)), 1);
    }

    /**
     * @return array{idle: float, total: float}|null
     */
    private function readProcStatTotals(): ?array
    {
        $raw = @file_get_contents('/proc/stat');
        if (!is_string($raw) || !preg_match('/^cpu\s+(.+)$/m', $raw, $m)) {
            return null;
        }
        $parts = preg_split('/\s+/', trim($m[1])) ?: [];
        $nums = [];
        foreach ($parts as $part) {
            if (!is_numeric($part)) {
                continue;
            }
            $nums[] = (float) $part;
        }
        if (count($nums) < 4) {
            return null;
        }
        $idle = $nums[3] + ($nums[4] ?? 0.0);
        $total = array_sum($nums);

        return ['idle' => $idle, 'total' => $total];
    }

    /**
     * @return array{
     *   total_mb: int|null,
     *   available_mb: int|null,
     *   used_mb: int|null,
     *   used_pct: float|null,
     *   available_pct: float|null
     * }
     */
    private function memory(): array
    {
        $empty = [
            'total_mb' => null,
            'available_mb' => null,
            'used_mb' => null,
            'used_pct' => null,
            'available_pct' => null,
        ];
        if (is_file('/proc/meminfo')) {
            $raw = @file_get_contents('/proc/meminfo');
            if (!is_string($raw)) {
                return $empty;
            }
            $map = [];
            foreach (explode("\n", $raw) as $line) {
                if (preg_match('/^([A-Za-z_()]+):\s+(\d+)/', $line, $m)) {
                    $map[$m[1]] = (int) $m[2];
                }
            }
            $totalKb = $map['MemTotal'] ?? 0;
            if ($totalKb <= 0) {
                return $empty;
            }
            $availableKb = $map['MemAvailable']
                ?? (($map['MemFree'] ?? 0) + ($map['Buffers'] ?? 0) + ($map['Cached'] ?? 0));
            $availableKb = max(0, min($totalKb, $availableKb));
            $usedKb = max(0, $totalKb - $availableKb);

            return $this->memPayload($totalKb, $availableKb, $usedKb);
        }
        if (PHP_OS_FAMILY === 'Darwin') {
            $totalBytes = trim((string) @shell_exec('sysctl -n hw.memsize 2>/dev/null'));
            $totalKb = is_numeric($totalBytes) ? (int) floor(((int) $totalBytes) / 1024) : 0;
            if ($totalKb <= 0) {
                return $empty;
            }
            $vm = (string) @shell_exec('vm_stat 2>/dev/null');
            $page = 4096;
            if (preg_match('/page size of\s+(\d+)\s+bytes/i', $vm, $m)) {
                $page = max(1, (int) $m[1]);
            }
            $pages = static function (string $label) use ($vm): int {
                if (preg_match('/Pages\s+' . preg_quote($label, '/') . ':\s+(\d+)/i', $vm, $m)) {
                    return (int) $m[1];
                }

                return 0;
            };
            $freePages = $pages('free') + $pages('inactive') + $pages('speculative') + $pages('purgeable');
            $availableKb = (int) floor(($freePages * $page) / 1024);
            $availableKb = max(0, min($totalKb, $availableKb));
            $usedKb = max(0, $totalKb - $availableKb);

            return $this->memPayload($totalKb, $availableKb, $usedKb);
        }

        return $empty;
    }

    /**
     * @return array{
     *   total_mb: int,
     *   available_mb: int,
     *   used_mb: int,
     *   used_pct: float,
     *   available_pct: float
     * }
     */
    private function memPayload(int $totalKb, int $availableKb, int $usedKb): array
    {
        $totalMb = (int) round($totalKb / 1024);
        $availableMb = (int) round($availableKb / 1024);
        $usedMb = (int) round($usedKb / 1024);

        return [
            'total_mb' => $totalMb,
            'available_mb' => $availableMb,
            'used_mb' => $usedMb,
            'used_pct' => $totalMb > 0 ? round(100.0 * $usedMb / $totalMb, 1) : null,
            'available_pct' => $totalMb > 0 ? round(100.0 * $availableMb / $totalMb, 1) : null,
        ];
    }

    private function cpuLevel(?float $loadRatio, ?float $cpuPct): string
    {
        $fromLoad = 'unknown';
        if ($loadRatio !== null) {
            if ($loadRatio <= 0.70) {
                $fromLoad = 'ok';
            } elseif ($loadRatio <= 1.05) {
                $fromLoad = 'tight';
            } else {
                $fromLoad = 'low';
            }
        }
        $fromPct = 'unknown';
        if ($cpuPct !== null) {
            if ($cpuPct <= 70.0) {
                $fromPct = 'ok';
            } elseif ($cpuPct <= 88.0) {
                $fromPct = 'tight';
            } else {
                $fromPct = 'low';
            }
        }

        return $this->worstLevel($fromLoad, $fromPct);
    }

    /**
     * @param array{
     *   total_mb: int|null,
     *   available_mb: int|null,
     *   used_mb: int|null,
     *   used_pct: float|null,
     *   available_pct: float|null
     * } $mem
     */
    private function memLevel(array $mem): string
    {
        $availableMb = $mem['available_mb'];
        $availablePct = $mem['available_pct'];
        if ($availableMb === null || $availablePct === null) {
            return 'unknown';
        }
        // Matter + Docker + cameras need spare free RAM, not just “used looks OK”.
        if ($availablePct >= 25.0 && $availableMb >= 400) {
            return 'ok';
        }
        if ($availablePct >= 12.0 && $availableMb >= 180) {
            return 'tight';
        }

        return 'low';
    }

    private function worstLevel(string ...$levels): string
    {
        $rank = ['low' => 3, 'tight' => 2, 'ok' => 1, 'unknown' => 0];
        $best = 'unknown';
        $bestRank = 0;
        foreach ($levels as $level) {
            $r = $rank[$level] ?? 0;
            if ($r > $bestRank) {
                $bestRank = $r;
                $best = $level;
            }
        }

        return $best;
    }

    /**
     * @param array{
     *   total_mb: int|null,
     *   available_mb: int|null,
     *   used_mb: int|null,
     *   used_pct: float|null,
     *   available_pct: float|null
     * } $mem
     */
    private function detail(
        string $level,
        string $cpuLevel,
        string $memLevel,
        int $cores,
        ?float $load1,
        ?float $cpuPct,
        array $mem
    ): string {
        $parts = [];
        if ($cpuPct !== null) {
            $parts[] = 'CPU ' . rtrim(rtrim(number_format($cpuPct, 1, '.', ''), '0'), '.') . '% busy';
        } elseif ($load1 !== null) {
            $parts[] = 'load ' . number_format($load1, 2) . ' on ' . $cores . ' core' . ($cores === 1 ? '' : 's');
        }
        if (($mem['used_mb'] ?? null) !== null && ($mem['total_mb'] ?? null) !== null) {
            $parts[] = 'RAM ' . (int) $mem['used_mb'] . ' / ' . (int) $mem['total_mb'] . ' MB used'
                . (($mem['available_mb'] ?? null) !== null ? (' · ' . (int) $mem['available_mb'] . ' MB free') : '');
        }
        $stats = $parts !== [] ? implode(' · ', $parts) . '. ' : '';
        if ($level === 'ok') {
            return $stats . 'Enough spare CPU and RAM for Matter, cameras, Homebridge, and updates.';
        }
        if ($level === 'tight') {
            $hint = $memLevel === 'tight' || $memLevel === 'low'
                ? 'Pause live cameras before updating or pairing.'
                : 'Wait for CPU to settle before a heavy update or Matter pair.';

            return $stats . $hint;
        }
        if ($level === 'low') {
            return $stats . 'Free memory or reboot before adding services or running an update.';
        }

        return $stats !== '' ? $stats : 'Could not read CPU/RAM on this host.';
    }

    public function isRaspberryPi(): bool
    {
        foreach (['/proc/device-tree/model', '/sys/firmware/devicetree/base/model'] as $path) {
            $raw = @file_get_contents($this->hostPath($path));
            if (!is_string($raw) || $raw === '') {
                continue;
            }
            $model = trim(str_replace("\0", '', $raw));
            if ($model !== '' && str_contains($model, 'Raspberry Pi')) {
                return true;
            }
        }

        return false;
    }

    private function piTempC(): ?float
    {
        $thermal = $this->hostPath('/sys/class/thermal');
        $fallback = null;
        foreach (glob($thermal . '/thermal_zone*') ?: [] as $zone) {
            $raw = @file_get_contents($zone . '/temp');
            if (!is_string($raw) || !is_numeric(trim($raw))) {
                continue;
            }
            $value = (float) trim($raw);
            $celsius = $value > 200 ? $value / 1000.0 : $value;
            if ($celsius < -20 || $celsius > 125) {
                continue;
            }
            $type = strtolower(trim((string) @file_get_contents($zone . '/type')));
            $rounded = round($celsius, 1);
            if (str_contains($type, 'cpu') || str_contains($type, 'soc')) {
                return $rounded;
            }
            if ($fallback === null) {
                $fallback = $rounded;
            }
        }

        return $fallback;
    }

    /**
     * @return array{fitted: bool, mode: string, speed: int, rpm: int|null, note: string}
     */
    private function fanStatus(): array
    {
        $found = $this->findFan();
        if ($found === null) {
            return ['fitted' => false, 'mode' => 'auto', 'speed' => 0, 'rpm' => null, 'note' => ''];
        }
        $rpm = null;
        if ($found['rpm'] !== '' && is_readable($found['rpm'])) {
            $raw = trim((string) @file_get_contents($found['rpm']));
            if ($raw !== '' && ctype_digit($raw)) {
                $rpm = (int) $raw;
            }
        }
        $mode = 'auto';
        $speed = 0;
        $enable = '';
        if ($found['enable'] !== '' && is_readable($found['enable'])) {
            $enable = trim((string) @file_get_contents($found['enable']));
        }
        $pwm = null;
        if ($found['pwm'] !== '' && is_readable($found['pwm'])) {
            $rawPwm = trim((string) @file_get_contents($found['pwm']));
            if ($rawPwm !== '' && ctype_digit($rawPwm)) {
                $pwm = (int) $rawPwm;
            }
        }
        $saved = $this->savedFanSpeed();
        // The mode file alone is not enough. The Pi temperature control can
        // pull the fan back while that file still asks for a manual speed.
        if ($this->fanHolding() || $enable === '1') {
            $mode = 'manual';
            if ($saved !== null) {
                $speed = $saved;
            } elseif ($pwm !== null) {
                $speed = (int) round($pwm * 100 / 255);
            }
        }

        $note = '';
        $noteFile = $this->fanRunDir() . '/yarbo-pi-fan-note';
        if ($mode === 'auto' && is_readable($noteFile)) {
            $note = trim((string) @file_get_contents($noteFile));
        }

        return ['fitted' => true, 'mode' => $mode, 'speed' => $speed, 'rpm' => $rpm, 'note' => $note];
    }

    /**
     * @return array{pwm: string, enable: string, rpm: string, cooling: string, cooling_max: string}|null
     */
    private function findFan(): ?array
    {
        $pwm = '';
        $enable = '';
        $rpm = '';
        $hwmons = glob($this->hostPath('/sys/class/hwmon') . '/hwmon*') ?: [];
        foreach ([true, false] as $preferPwmfan) {
            foreach ($hwmons as $hwmon) {
                $name = strtolower(trim((string) @file_get_contents($hwmon . '/name')));
                $hasPwm = is_file($hwmon . '/pwm1');
                $hasRpm = is_file($hwmon . '/fan1_input');
                if (!$hasPwm && !$hasRpm) {
                    continue;
                }
                if ($preferPwmfan && !str_contains($name, 'pwmfan')) {
                    continue;
                }
                $fanName = str_contains($name, 'fan') || str_contains($name, 'pwmfan');
                if (!$preferPwmfan && !$fanName && !$hasRpm) {
                    continue;
                }
                if ($hasPwm) {
                    $pwm = $hwmon . '/pwm1';
                }
                if (is_file($hwmon . '/pwm1_enable')) {
                    $enable = $hwmon . '/pwm1_enable';
                }
                if ($hasRpm) {
                    $rpm = $hwmon . '/fan1_input';
                }
                break 2;
            }
        }
        $cooling = '';
        $coolingMax = '';
        foreach (glob($this->hostPath('/sys/class/thermal') . '/cooling_device*') ?: [] as $device) {
            $type = strtolower(trim((string) @file_get_contents($device . '/type')));
            if (!str_contains($type, 'fan')) {
                continue;
            }
            $cooling = $device . '/cur_state';
            $coolingMax = $device . '/max_state';
            break;
        }
        if ($pwm === '' && $rpm === '' && $cooling === '') {
            return null;
        }

        return [
            'pwm' => $pwm,
            'enable' => $enable,
            'rpm' => $rpm,
            'cooling' => $cooling,
            'cooling_max' => $coolingMax,
        ];
    }

    /**
     * @return array{code: int, output: string}
     */
    private function runFanHelper(string $mode): array
    {
        if ($this->runner !== null) {
            $result = ($this->runner)($mode);

            return [
                'code' => (int) ($result['code'] ?? 1),
                'output' => (string) ($result['output'] ?? ''),
            ];
        }
        $script = $this->projectRoot . '/scripts/pi_fan.sh';
        if ($this->projectRoot === '' || !is_file($script)) {
            return ['code' => 1, 'output' => 'Fan helper is missing.'];
        }
        if ($this->sysRoot !== '' || $this->isRoot()) {
            return $this->execFan(
                'YARBO_PI_SYS=' . escapeshellarg($this->sysRoot)
                . ' YARBO_PI_RUN=' . escapeshellarg($this->fanRunDir())
                . ' bash ' . escapeshellarg($script) . ' ' . escapeshellarg($mode)
            );
        }
        $wrapper = '/usr/local/sbin/yarbo-matter-setup';
        // Calling the helper with only the project root starts Matter setup.
        // That can stall the website and return a gateway error. An old helper
        // also treats an unknown fan command as Matter setup.
        if (!is_readable($wrapper) || !str_contains((string) file_get_contents($wrapper), 'pi-fan')) {
            return ['code' => 1, 'output' => 'The panel helper cannot change the fan yet. Update the panel from Settings → Updates, then try again.'];
        }

        return $this->execFan(
            'timeout 8 sudo -n ' . escapeshellarg($wrapper) . ' ' . escapeshellarg($this->projectRoot)
            . ' pi-fan ' . escapeshellarg($mode)
        );
    }

    /**
     * @return array{code: int, output: string}
     */
    private function execFan(string $cmd): array
    {
        $lines = [];
        $code = 0;
        exec($cmd . ' 2>&1', $lines, $code);

        return ['code' => $code, 'output' => trim(implode("\n", $lines))];
    }

    private function isRoot(): bool
    {
        return function_exists('posix_geteuid') && posix_geteuid() === 0;
    }

    private function fanRunDir(): string
    {
        return $this->sysRoot === '' ? '/run' : rtrim($this->sysRoot, '/') . '/run';
    }

    private function savedFanSpeed(): ?int
    {
        $modeFile = $this->fanRunDir() . '/yarbo-pi-fan-mode';
        if (!is_readable($modeFile)) {
            return null;
        }
        $saved = trim((string) @file_get_contents($modeFile));
        if ($saved === 'full') {
            return 100;
        }
        if ($saved !== '' && ctype_digit($saved)) {
            $speed = (int) $saved;
            if ($speed >= 1 && $speed <= 100) {
                return $speed;
            }
        }

        return null;
    }

    private function fanHolding(): bool
    {
        $pidFile = $this->fanRunDir() . '/yarbo-pi-fan-hold.pid';
        if (is_readable($pidFile)) {
            $pid = trim((string) @file_get_contents($pidFile));
            if ($pid !== '' && ctype_digit($pid) && is_dir('/proc/' . $pid)) {
                return true;
            }
        }
        if ($this->sysRoot !== '' || !is_executable('/bin/systemctl')) {
            return false;
        }
        $lines = [];
        $code = 0;
        exec('systemctl is-active yarbo-pi-fan-hold.service 2>/dev/null', $lines, $code);

        return $code === 0 && trim(implode('', $lines)) === 'active';
    }

    private function hostPath(string $path): string
    {
        if ($this->sysRoot === '') {
            return $path;
        }

        return rtrim($this->sysRoot, '/') . $path;
    }
}

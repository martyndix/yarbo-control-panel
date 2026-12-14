<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Pi / host CPU + RAM snapshot for Settings → Updates.
 */
final class YarboHostResources
{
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
     *   os: string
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
        ];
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
}

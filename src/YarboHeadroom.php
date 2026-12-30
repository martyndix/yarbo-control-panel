<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Keeps updates and firmware builds from taking the whole machine.
 * scripts/headroom.py does the limiting; this class reads what it reports.
 */
final class YarboHeadroom
{
    public const EXIT_TIMEOUT = 124;
    public const EXIT_MEMORY = 125;

    /** Seconds after the panel starts before automatic firmware builds begin. */
    public const SETTLE_SECONDS = 180;

    public function __construct(private readonly string $projectRoot)
    {
    }

    public function scriptPath(): string
    {
        return $this->projectRoot . '/scripts/headroom.py';
    }

    /**
     * @param list<string> $cmd
     * @return list<string>
     */
    public function wrapBuild(string $python, array $cmd, string $label, int $timeout, bool $pioJobs): array
    {
        $wrapped = [
            $python,
            $this->scriptPath(),
            '--profile', 'build',
            '--root', $this->projectRoot,
            '--label', $label,
            '--timeout', (string) $timeout,
            '--watch-parent',
        ];
        if ($pioJobs) {
            $wrapped[] = '--pio-jobs';
        }

        return array_merge($wrapped, ['--'], $cmd);
    }

    public function settleRemaining(): int
    {
        $path = $this->projectRoot . '/data/panel-started';
        if (!is_file($path)) {
            return 0;
        }
        $age = time() - (int) @filemtime($path);
        if ($age < 0) {
            return 0;
        }

        return max(0, self::SETTLE_SECONDS - $age);
    }

    public function updateRunning(): bool
    {
        $lock = $this->projectRoot . '/data/.update-running';

        return is_file($lock) && (time() - (int) @filemtime($lock)) < 900;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function job(string $profile): ?array
    {
        $path = $this->projectRoot . '/data/headroom-' . $profile . '.json';
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($path), true);
        if (!is_array($data) || time() - (int) ($data['updated_at'] ?? 0) > 20) {
            return null;
        }
        $pid = (int) ($data['pid'] ?? 0);
        if ($pid > 1 && is_dir('/proc/self') && !is_dir('/proc/' . $pid)) {
            return null;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $job
     */
    public static function describe(array $job): string
    {
        $label = trim((string) ($job['label'] ?? ''));
        if ($label === '') {
            $label = ($job['profile'] ?? '') === 'update' ? 'Panel update' : 'Firmware build';
        }
        $cores = max(1, (int) ($job['cores'] ?? 1));
        $share = (int) round(100 * (float) ($job['duty'] ?? 1));

        return match ((string) ($job['state'] ?? '')) {
            'memory' => $label . ' is paused to keep RAM free for the house.',
            'waiting' => $label . ' is paused until the panel update finishes.',
            'slowed' => $label . ' is slowed to ' . $share . '% speed while the house is busy.',
            default => $label . ' is limited to ' . $cores . ' CPU core' . ($cores === 1 ? '' : 's') . ' at low priority.',
        };
    }

    /**
     * @return array{summary: string, active: list<array<string, mixed>>}
     */
    public function publicView(int $cores): array
    {
        $active = [];
        foreach (['update', 'build'] as $profile) {
            $job = $this->job($profile);
            if ($job !== null) {
                $job['message'] = self::describe($job);
                $active[] = $job;
            }
        }
        $limit = max(1, intdiv($cores, 2));
        $summary = $active !== []
            ? implode(' ', array_column($active, 'message'))
            : 'Updates and firmware builds use at most ' . $limit . ' of ' . max(1, $cores)
                . ' CPU core' . ($cores === 1 ? '' : 's')
                . ' at low priority and slow down while the house is busy.';

        return ['summary' => $summary, 'active' => $active];
    }
}

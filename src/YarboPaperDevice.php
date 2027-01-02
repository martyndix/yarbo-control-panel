<?php

declare(strict_types=1);

namespace Yarbo;

require_once __DIR__ . '/YarboPaperRemote.php';
require_once __DIR__ . '/YarboPngPixels.php';

/**
 * Paper companion devices: pairing tokens, compact status, USB flash.
 * Hardware: M5Stack PaperMono SKU C153, PaperColor (Spectra 6, no touch),
 * or the Round 1.75 inch AMOLED (ESP32-S3-Touch-AMOLED-1.75 / 1.75C).
 */
final class YarboPaperDevice
{
    public const KIND_MONO = 'papermono';
    public const KIND_COLOR = 'papercolor';
    public const KIND_ROUND = 'round';
    public const KIND_WEB = 'web';
    public const WEB_CLIENT_ID = 'web';
    public const FIRMWARE_VERSION = '0.1.98';
    public const MENU_LABEL_MAX = 20;
    public const FIRMWARE_VERSION_COLOR = '0.2.31-colour';
    public const FIRMWARE_VERSION_ROUND = '1.4.6-round';
    public const ROUND_LOGO_EDGE = 160;
    public const ROUND_QUICK_REPLIES_MAX = 6;
    public const ROUND_QUICK_REPLY_CHARS = 60;
    public const OTA_ONLINE_MONO_S = 120;
    public const OTA_ONLINE_COLOR_S = 180;
    public const OTA_PENDING_TTL_S = 900;
    public const OTA_MIN_BATTERY_PCT = 50;
    public const MESSAGE_MAX = 50;
    public const MESSAGE_CHARS = 180;
    public const MESSAGE_TTL_S = 604800;
    public const COMPACT_INBOX = 8;
    public const LOGO_MAX_EDGE = 160;
    public const LOGO_MAX_UPLOAD_BYTES = 2097152;
    private const PLANS_CACHE_TTL_S = 300;
    public const FIRMWARE_RELATIVE = 'firmware/papermono/.pio/build/papermono/firmware.bin';
    public const FIRMWARE_RELATIVE_COLOR = 'firmware/papercolor/.pio/build/papercolor/firmware.bin';
    public const FIRMWARE_FACTORY_RELATIVE = 'firmware/papermono/.pio/build/papermono/firmware-factory.bin';
    public const FIRMWARE_FACTORY_RELATIVE_COLOR = 'firmware/papercolor/.pio/build/papercolor/firmware-factory.bin';
    public const FIRMWARE_RELATIVE_ROUND = 'firmware/round/.pio/build/round/firmware.bin';
    public const FIRMWARE_FACTORY_RELATIVE_ROUND = 'firmware/round/.pio/build/round/firmware-factory.bin';
    public const AUTO_BUILD_LOCK_MAX_S = 2400;
    public const AUTO_BUILD_RETRY_S = 1800;

    /**
     * One row per hardware companion. auto_build 'when_used' only compiles in the
     * background once that kind is paired or has been built before.
     *
     * @var array<string, array{label: string, version: string, dir: string, env: ?string, bin: string, factory: string, pio: string, auto_build: string, online_s: int, hold: string}>
     */
    public const HARDWARE = [
        self::KIND_MONO => [
            'label' => 'PaperMono',
            'version' => self::FIRMWARE_VERSION,
            'dir' => 'firmware/papermono',
            'env' => null,
            'bin' => self::FIRMWARE_RELATIVE,
            'factory' => self::FIRMWARE_FACTORY_RELATIVE,
            'pio' => 'pio run -d firmware/papermono',
            'auto_build' => 'always',
            'online_s' => self::OTA_ONLINE_MONO_S,
            'hold' => 'about 2 seconds',
        ],
        self::KIND_COLOR => [
            'label' => 'Paper Colour',
            'version' => self::FIRMWARE_VERSION_COLOR,
            'dir' => 'firmware/papercolor',
            'env' => 'papercolor',
            'bin' => self::FIRMWARE_RELATIVE_COLOR,
            'factory' => self::FIRMWARE_FACTORY_RELATIVE_COLOR,
            'pio' => 'pio run -e papercolor -d firmware/papercolor',
            'auto_build' => 'always',
            'online_s' => self::OTA_ONLINE_COLOR_S,
            'hold' => 'about 3 seconds',
        ],
        self::KIND_ROUND => [
            'label' => 'Round',
            'version' => self::FIRMWARE_VERSION_ROUND,
            'dir' => 'firmware/round',
            'env' => 'round',
            'bin' => self::FIRMWARE_RELATIVE_ROUND,
            'factory' => self::FIRMWARE_FACTORY_RELATIVE_ROUND,
            'pio' => 'pio run -e round -d firmware/round',
            'auto_build' => 'when_used',
            'online_s' => self::OTA_ONLINE_MONO_S,
            'hold' => 'about 2 seconds',
        ],
    ];

    public function __construct(private readonly string $projectRoot)
    {
    }

    public function autoBuildLockPath(): string
    {
        return $this->projectRoot . '/data/paper-firmware-build.lock';
    }

    public function autoBuildStatusPath(): string
    {
        return $this->projectRoot . '/data/paper-firmware-build.json';
    }

    public function storePath(): string
    {
        return $this->projectRoot . '/data/papermono-devices.json';
    }

    public function firmwarePath(?string $kind = null): string
    {
        return $this->projectRoot . '/' . $this->hardware($kind)['bin'];
    }

    /**
     * @return array{label: string, version: string, dir: string, env: ?string, bin: string, factory: string, pio: string, auto_build: string, online_s: int, hold: string}
     */
    public function hardware(?string $kind = null): array
    {
        return self::HARDWARE[$this->normalizeKind($kind)] ?? self::HARDWARE[self::KIND_MONO];
    }

    public function firmwareFilename(?string $kind = null): string
    {
        $kind = $this->normalizeKind($kind);
        if (!isset(self::HARDWARE[$kind])) {
            $kind = self::KIND_MONO;
        }

        return $kind . '-' . self::HARDWARE[$kind]['version'] . '.bin';
    }

    public function firmwareFlashPath(?string $kind = null): string
    {
        return $this->projectRoot . '/' . $this->hardware($kind)['factory'];
    }

    public function firmwareAvailable(?string $kind = null): bool
    {
        $path = $this->firmwarePath($kind);

        return is_file($path) && filesize($path) > 1024;
    }

    /**
     * Wi-Fi Update must serve the current app image, not start a PlatformIO build.
     */
    public function firmwareReadyForOta(?string $kind = null): bool
    {
        return $this->firmwareAvailable($kind) && !$this->firmwareNeedsBuild($kind);
    }

    public function firmwareFlashAvailable(?string $kind = null): bool
    {
        $path = $this->firmwareFlashPath($kind);

        return is_file($path) && filesize($path) > 1024;
    }

    /**
     * @return array<string, mixed>
     */
    private function firmwareDashboard(): array
    {
        $out = [];
        foreach (self::HARDWARE as $kind => $hw) {
            $out[$kind] = [
                'label' => $hw['label'],
                'version' => $hw['version'],
                'built' => $this->firmwareAvailable($kind),
                'needs_build' => $this->firmwareNeedsBuild($kind),
                'path' => $hw['bin'],
                'pio' => $hw['pio'],
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(): array
    {
        return [
            'beta' => false,
            'firmware_version' => self::FIRMWARE_VERSION,
            'firmware_built' => $this->firmwareAvailable(self::KIND_MONO),
            'firmware_path' => self::FIRMWARE_RELATIVE,
            'firmware' => $this->firmwareDashboard(),
            'auto_build' => $this->autoBuildPublic(),
            'devices' => $this->publicTablets(),
            'web_client' => $this->publicDevice($this->webClient()),
            'prefs' => $this->publicPrefs(),
            'round_defaults' => $this->defaultRoundPrefs(),
            'round_choices' => (new YarboRoundCompanion($this->projectRoot))->choices(),
            'paper_remote' => (new YarboPaperRemote($this->projectRoot))->publicView(),
            'suggested_panel_url' => YarboPaperRemote::suggestLanPanelUrl(),
        ] + $this->logoPublicView();
    }

    /**
     * @return array{running: bool, state: string, message: ?string, kinds: list<string>, updated_at: ?string, error: ?string}
     */
    public function autoBuildPublic(): array
    {
        $status = $this->readAutoBuildStatus();
        $running = $this->autoBuildRunning();
        $message = isset($status['message']) && is_string($status['message'])
            ? $status['message']
            : null;
        $job = $running ? (new YarboHeadroom($this->projectRoot))->job('build') : null;
        if ($job !== null && ($job['state'] ?? '') !== 'running') {
            $message = YarboHeadroom::describe($job);
        }

        return [
            'running' => $running,
            'state' => $running
                ? 'running'
                : (string) ($status['state'] ?? 'idle'),
            'message' => $message,
            'log' => isset($status['log']) && is_string($status['log']) ? $status['log'] : null,
            'current' => $running && isset($status['current']) && is_string($status['current']) ? $status['current'] : null,
            'failures' => !$running && isset($status['failures']) && is_array($status['failures']) ? $status['failures'] : [],
            'kinds' => isset($status['kinds']) && is_array($status['kinds'])
                ? array_values(array_filter($status['kinds'], 'is_string'))
                : [],
            'updated_at' => isset($status['updated_at']) && is_string($status['updated_at'])
                ? $status['updated_at']
                : null,
            'error' => isset($status['error']) && is_string($status['error'])
                ? $status['error']
                : null,
            'needed' => $this->staleAutoBuildKinds() !== [],
            'pending' => array_map(static fn (array $item): string => $item['kind'], $this->readPendingBuilds()),
        ];
    }

    /**
     * @return list<string>
     */
    public function staleAutoBuildKinds(): array
    {
        $paired = null;
        $out = [];
        foreach (self::HARDWARE as $kind => $hw) {
            if ($hw['auto_build'] === 'when_used' && !$this->firmwareAvailable($kind)) {
                if ($paired === null) {
                    $paired = [];
                    $store = is_file($this->storePath()) ? $this->decodeStoreFile($this->storePath()) : null;
                    foreach ($store['devices'] ?? [] as $device) {
                        if (is_array($device)) {
                            $paired[$this->deviceKind($device)] = true;
                        }
                    }
                }
                if (!isset($paired[$kind])) {
                    continue;
                }
            }
            if ($this->firmwareNeedsBuild($kind)) {
                $out[] = $kind;
            }
        }

        return $out;
    }

    /**
     * Start a background compile when PaperMono / Paper Colour binaries are missing or stale.
     *
     * @return array<string, mixed>
     */
    public function queueAutoBuild(): array
    {
        $needed = $this->staleAutoBuildKinds();
        if ($needed === []) {
            return [
                'ok' => true,
                'queued' => false,
                'needed' => false,
                'message' => 'Companion firmware binaries are current.',
                'auto_build' => $this->autoBuildPublic(),
            ] + $this->dashboard();
        }
        if ($this->autoBuildRunning()) {
            return [
                'ok' => true,
                'queued' => false,
                'needed' => true,
                'running' => true,
                'message' => 'Firmware build already running in the background.',
                'auto_build' => $this->autoBuildPublic(),
            ] + $this->dashboard();
        }

        $previous = $this->readAutoBuildStatus();
        if (($previous['state'] ?? '') === 'failed' && is_array($previous['failures'] ?? null)) {
            $failedAt = (int) strtotime((string) ($previous['updated_at'] ?? ''));
            $waiting = time() - $failedAt < self::AUTO_BUILD_RETRY_S;
            foreach ($needed as $kind) {
                if (!isset($previous['failures'][$kind]) || $this->firmwareSourceMtime($kind) > $failedAt) {
                    $waiting = false;
                }
            }
            if ($waiting) {
                return [
                    'ok' => true,
                    'queued' => false,
                    'needed' => true,
                    'message' => 'Waiting before retrying a failed firmware build.',
                ] + $this->dashboard();
            }
        }

        $this->writeAutoBuildStatus([
            'state' => 'queued',
            'message' => 'Queued automatic firmware build for '
                . implode(' and ', array_map([$this, 'kindLabel'], $needed)) . '.',
            'kinds' => $needed,
            'error' => null,
        ]);

        if (!$this->spawnAutoBuildProcess()) {
            $this->writeAutoBuildStatus([
                'state' => 'failed',
                'message' => 'Could not start the automatic firmware build.',
                'kinds' => $needed,
                'error' => 'Could not start the automatic firmware build.',
            ]);

            return [
                'ok' => false,
                'queued' => false,
                'needed' => true,
                'error' => 'Could not start the automatic firmware build.',
                'auto_build' => $this->autoBuildPublic(),
            ];
        }

        return [
            'ok' => true,
            'queued' => true,
            'needed' => true,
            'kinds' => $needed,
            'message' => 'Building '
                . implode(' and ', array_map([$this, 'kindLabel'], $needed))
                . ' firmware in the background…',
            'auto_build' => $this->autoBuildPublic(),
        ] + $this->dashboard();
    }

    /**
     * Called by scripts/paper_firmware_build.php — builds every stale kind.
     *
     * @return array<string, mixed>
     */
    /**
     * @param list<string> $queuedKinds
     * @return array<string, mixed>
     */
    public function runAutoBuild(?string $forceKind = null, array $queuedKinds = []): array
    {
        if (!$this->acquireAutoBuildLock()) {
            return [
                'ok' => true,
                'skipped' => true,
                'message' => 'Another firmware build is already running.',
                'auto_build' => $this->autoBuildPublic(),
            ];
        }

        $forced = ($forceKind !== null && $forceKind !== '') || $queuedKinds !== [];
        $work = [];
        if ($forceKind !== null && $forceKind !== '') {
            $work[] = ['kind' => $this->normalizeKind($forceKind), 'force' => true];
        } elseif ($queuedKinds !== []) {
            foreach ($queuedKinds as $queuedKind) {
                if (!is_string($queuedKind) || $queuedKind === '') {
                    continue;
                }
                $kind = $this->normalizeKind($queuedKind);
                if (isset(self::HARDWARE[$kind])) {
                    $work[] = ['kind' => $kind, 'force' => false];
                }
            }
        } else {
            foreach ($this->staleAutoBuildKinds() as $kind) {
                $work[] = ['kind' => $kind, 'force' => false];
            }
        }
        $work = $this->appendPendingBuilds($work);
        $kinds = array_values(array_unique(array_map(static fn (array $item): string => $item['kind'], $work)));
        $previous = $this->readAutoBuildStatus();
        if (!$forced && $kinds !== [] && ($previous['state'] ?? '') === 'failed' && is_array($previous['failures'] ?? null)) {
            $failedAt = (int) strtotime((string) ($previous['updated_at'] ?? ''));
            if (time() - $failedAt < self::AUTO_BUILD_RETRY_S) {
                $retry = array_values(array_filter(
                    $kinds,
                    fn (string $kind): bool => !isset($previous['failures'][$kind]) || $this->firmwareSourceMtime($kind) > $failedAt
                ));
                if ($retry === []) {
                    $this->releaseAutoBuildLock();

                    return [
                        'ok' => true,
                        'skipped' => true,
                        'message' => 'Waiting before retrying a failed firmware build.',
                        'auto_build' => $this->autoBuildPublic(),
                    ];
                }
                $kinds = $retry;
                $work = array_values(array_filter(
                    $work,
                    static fn (array $item): bool => in_array($item['kind'], $retry, true)
                ));
            }
        }
        if ($kinds === []) {
            $this->writeAutoBuildStatus([
                'state' => 'idle',
                'message' => 'Companion firmware binaries are current.',
                'kinds' => [],
                'error' => null,
            ]);
            $this->releaseAutoBuildLock();

            return [
                'ok' => true,
                'skipped' => true,
                'message' => 'Nothing to build.',
                'auto_build' => $this->autoBuildPublic(),
            ];
        }

        $built = [];
        $logs = [];
        $failures = [];
        try {
            $this->waitForHouseToSettle($kinds, $forced);
            $done = [];
            while ($work !== []) {
                $item = array_shift($work);
                $kind = $item['kind'];
                if (isset($done[$kind])) {
                    $work = $this->appendPendingBuilds($work, $done);
                    continue;
                }
                $label = $this->kindLabel($kind);
                $kinds = array_values(array_unique(array_merge(
                    array_keys($done),
                    [$kind],
                    array_map(static fn (array $queued): string => $queued['kind'], $work)
                )));
                $this->writeAutoBuildStatus([
                    'state' => 'running',
                    'message' => 'Building ' . $label . ' firmware…',
                    'kinds' => $kinds,
                    'current' => $kind,
                    'error' => null,
                ]);
                $result = $this->buildFirmware($kind, !empty($item['force']));
                $logs[$kind] = $this->tailLog((string) ($result['log'] ?? ''), 600);
                if (!($result['ok'] ?? false)) {
                    // Keep going so one broken build does not hold back the other companions.
                    $failures[$kind] = [
                        'error' => (string) ($result['error'] ?? ('Could not build ' . $label . ' firmware.')),
                        'log' => $logs[$kind],
                    ];
                    $done[$kind] = true;
                    $work = $this->appendPendingBuilds($work, $done);
                    continue;
                }
                if (empty($result['skipped'])) {
                    $built[] = $kind;
                }
                $done[$kind] = true;
                $work = $this->appendPendingBuilds($work, $done);
            }
            if ($failures !== []) {
                $first = reset($failures);
                $error = implode(' ', array_column($failures, 'error'));
                $this->writeAutoBuildStatus([
                    'state' => 'failed',
                    'message' => $error,
                    'kinds' => $kinds,
                    'built' => $built,
                    'error' => $error,
                    'log' => $first['log'],
                    'failures' => $failures,
                ]);

                return [
                    'ok' => false,
                    'error' => $error,
                    'built' => $built,
                    'auto_build' => $this->autoBuildPublic(),
                    'log' => $first['log'],
                ];
            }
            $labels = array_map([$this, 'kindLabel'], $built !== [] ? $built : $kinds);
            $message = $built === []
                ? 'Companion firmware binaries are current.'
                : implode(' and ', $labels) . ($forced ? ' firmware is built.' : ' firmware built automatically.');
            $this->writeAutoBuildStatus([
                'state' => 'done',
                'message' => $message,
                'kinds' => $kinds,
                'built' => $built,
                'error' => null,
            ]);

            return [
                'ok' => true,
                'built' => $built,
                'kinds' => $kinds,
                'message' => $message,
                'auto_build' => $this->autoBuildPublic(),
            ];
        } finally {
            @unlink($this->projectRoot . '/data/firmware-build-now');
            $this->releaseAutoBuildLock();
        }
    }

    /**
     * Hold a build back while an update runs, and for a few minutes after the
     * panel starts so Matter, cameras and automations come up first.
     *
     * @param list<string> $kinds
     */
    private function waitForHouseToSettle(array $kinds, bool $forced): void
    {
        $headroom = new YarboHeadroom($this->projectRoot);
        $deadline = time() + 1800;
        $shown = '';
        while (time() < $deadline) {
            clearstatcache();
            $message = '';
            if ($headroom->updateRunning()) {
                $message = 'Firmware build will start when the panel update finishes.';
            } elseif (!$forced && $headroom->settleRemaining() > 0 && !is_file($this->projectRoot . '/data/firmware-build-now')) {
                $message = 'Firmware build will start in a few minutes, once the panel has settled.';
            }
            if ($message === '') {
                @unlink($this->projectRoot . '/data/firmware-build-now');

                return;
            }
            if ($message !== $shown) {
                $shown = $message;
                $this->writeAutoBuildStatus([
                    'state' => 'running',
                    'message' => $message,
                    'kinds' => $kinds,
                    'error' => null,
                ]);
            }
            @touch($this->autoBuildLockPath());
            sleep(5);
        }
    }

    /**
     * Build one kind in the background, so a slow build is not tied to a web request.
     *
     * @return array<string, mixed>
     */
    public function queueFirmwareBuild(?string $kind): array
    {
        $kind = $this->normalizeKind($kind);
        if (!isset(self::HARDWARE[$kind])) {
            return ['ok' => false, 'error' => 'This companion has no firmware to build.'];
        }
        $label = $this->kindLabel($kind);
        if ($this->autoBuildRunning()) {
            $status = $this->readAutoBuildStatus();
            $kinds = is_array($status['kinds'] ?? null) ? $status['kinds'] : [];
            $pending = array_map(static fn (array $item): string => $item['kind'], $this->readPendingBuilds());
            if (in_array($kind, $kinds, true) || in_array($kind, $pending, true) || (($status['current'] ?? '') === $kind)) {
                @touch($this->projectRoot . '/data/firmware-build-now');

                return [
                    'ok' => true,
                    'queued' => false,
                    'running' => true,
                    'message' => $label . ' firmware is already building or queued.',
                ] + $this->dashboard();
            }
            $this->enqueuePendingBuild($kind, true);
            @touch($this->projectRoot . '/data/firmware-build-now');

            return [
                'ok' => true,
                'queued' => true,
                'running' => true,
                'message' => 'Queued ' . $label . ' firmware. It builds when the current build finishes.',
            ] + $this->dashboard();
        }
        $this->writeAutoBuildStatus([
            'state' => 'queued',
            'message' => 'Queued ' . $label . ' firmware build.',
            'kinds' => [$kind],
            'error' => null,
        ]);
        if (!$this->spawnAutoBuildProcess($kind)) {
            $error = 'Could not start the ' . $label . ' firmware build.';
            $this->writeAutoBuildStatus(['state' => 'failed', 'message' => $error, 'kinds' => [$kind], 'error' => $error]);

            return ['ok' => false, 'error' => $error];
        }

        return [
            'ok' => true,
            'queued' => true,
            'running' => true,
            'message' => 'Building ' . $label . ' firmware in the background…',
        ] + $this->dashboard();
    }

    /**
     * Queue every companion firmware that still needs a build. One build runs at a time.
     *
     * @return array<string, mixed>
     */
    public function queueFirmwareBuildAll(): array
    {
        $needed = [];
        foreach (array_keys(self::HARDWARE) as $kind) {
            if ($this->firmwareNeedsBuild($kind)) {
                $needed[] = $kind;
            }
        }
        if ($needed === []) {
            return [
                'ok' => true,
                'queued' => false,
                'needed' => false,
                'message' => 'Companion firmware is up to date.',
            ] + $this->dashboard();
        }
        if ($this->autoBuildRunning()) {
            $status = $this->readAutoBuildStatus();
            $active = is_array($status['kinds'] ?? null) ? $status['kinds'] : [];
            $current = is_string($status['current'] ?? null) ? $status['current'] : '';
            $added = [];
            foreach ($needed as $kind) {
                $pending = array_map(static fn (array $item): string => $item['kind'], $this->readPendingBuilds());
                if ($kind === $current || in_array($kind, $active, true) || in_array($kind, $pending, true)) {
                    continue;
                }
                $this->enqueuePendingBuild($kind, false);
                $added[] = $kind;
            }
            @touch($this->projectRoot . '/data/firmware-build-now');

            return [
                'ok' => true,
                'queued' => $added !== [],
                'running' => true,
                'needed' => true,
                'message' => $added === []
                    ? 'Those firmware builds are already queued.'
                    : 'Queued ' . implode(' and ', array_map([$this, 'kindLabel'], $added)) . '. Builds run one at a time.',
            ] + $this->dashboard();
        }

        $this->writeAutoBuildStatus([
            'state' => 'queued',
            'message' => 'Queued firmware builds for ' . implode(' and ', array_map([$this, 'kindLabel'], $needed)) . '. They run one at a time.',
            'kinds' => $needed,
            'error' => null,
        ]);
        if (!$this->spawnAutoBuildProcess(null, $needed)) {
            $error = 'Could not start the firmware builds.';
            $this->writeAutoBuildStatus(['state' => 'failed', 'message' => $error, 'kinds' => $needed, 'error' => $error]);

            return ['ok' => false, 'error' => $error];
        }

        return [
            'ok' => true,
            'queued' => true,
            'running' => true,
            'needed' => true,
            'message' => 'Building companion firmware one at a time…',
        ] + $this->dashboard();
    }

    public function logoPath(): string
    {
        return $this->projectRoot . '/data/paper-logo.png';
    }

    /**
     * @return array{logo_hash: string, logo_set: bool, logo_url: ?string}
     */
    public function logoPublicView(): array
    {
        $hash = $this->logoHash();

        return [
            'logo_hash' => $hash,
            'logo_set' => $hash !== '',
            'logo_url' => $hash !== '' ? '/api/device.php?action=logo&v=' . substr($hash, 0, 16) : null,
        ];
    }

    public function logoHash(): string
    {
        $path = $this->logoPath();
        if (!is_file($path) || filesize($path) < 8) {
            return '';
        }
        $hash = hash_file('sha256', $path);

        return is_string($hash) ? $hash : '';
    }

    /**
     * @param array<string, mixed> $file $_FILES['logo']
     * @return array<string, mixed>
     */
    public function saveUploadedLogo(array $file): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Choose a PNG or JPEG image (max 2 MB).'];
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => 'Could not read the uploaded image.'];
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::LOGO_MAX_UPLOAD_BYTES) {
            return ['ok' => false, 'error' => 'Image is larger than 2 MB.'];
        }
        $raw = file_get_contents($tmp);
        if (!is_string($raw) || $raw === '') {
            return ['ok' => false, 'error' => 'Could not read the uploaded image.'];
        }
        $dir = $this->projectRoot . '/data';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'error' => 'Could not create the data folder.'];
        }
        return $this->saveLogoBytes($raw);
    }

    /**
     * @return array<string, mixed>
     */
    public function saveLogoBytes(string $raw): array
    {
        $saved = $this->writeLogoPng($raw);
        if ($saved !== null) {
            return ['ok' => false, 'error' => $saved];
        }
        $this->writeRoundLogoPng($raw);

        return ['ok' => true, 'message' => 'Logo saved. The tablet picks it up on the next poll.'] + $this->logoPublicView();
    }

    public function roundLogoPath(): string
    {
        return $this->projectRoot . '/data/round-logo.png';
    }

    /** Round devices get the transparent logo; older uploads fall back to the shared one. */
    public function logoPathForKind(?string $kind): string
    {
        if ($this->normalizeKind($kind) === self::KIND_ROUND && is_file($this->roundLogoPath())) {
            return $this->roundLogoPath();
        }

        return $this->logoPath();
    }

    public function logoHashForKind(?string $kind): string
    {
        $path = $this->logoPathForKind($kind);
        if (!is_file($path) || filesize($path) < 8) {
            return '';
        }
        $hash = hash_file('sha256', $path);

        return is_string($hash) ? $hash : '';
    }

    private function writeRoundLogoPng(string $raw): void
    {
        $path = $this->roundLogoPath();
        if (is_file($path)) {
            @unlink($path);
        }
        if (!function_exists('imagecreatefromstring')) {
            if (str_starts_with($raw, "\x89PNG\r\n\x1a\n")) {
                @file_put_contents($path, $raw);
            }

            return;
        }
        $src = @imagecreatefromstring($raw);
        if ($src === false) {
            return;
        }
        $sw = imagesx($src);
        $sh = imagesy($src);
        $box = self::ROUND_LOGO_EDGE;
        $scale = min($box / max(1, $sw), $box / max(1, $sh));
        $dw = max(1, (int) round($sw * $scale));
        $dh = max(1, (int) round($sh * $scale));
        $dst = imagecreatetruecolor($box, $box);
        if ($dst === false) {
            imagedestroy($src);

            return;
        }
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefilledrectangle($dst, 0, 0, $box - 1, $box - 1, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $src, intdiv($box - $dw, 2), intdiv($box - $dh, 2), 0, 0, $dw, $dh, $sw, $sh);
        imagedestroy($src);
        imagepng($dst, $path, 6);
        imagedestroy($dst);
    }

    /**
     * Raw RGB565 pixels composited on black, so the Round firmware needs no PNG decoder.
     * Layout: 'RLG1', uint16 LE width, uint16 LE height, then width*height uint16 LE pixels.
     */
    public function roundLogoPixels(): ?string
    {
        $path = $this->logoPathForKind(self::KIND_ROUND);
        if (!is_file($path)) {
            return null;
        }
        if (!function_exists('imagecreatefrompng')) {
            $raw = file_get_contents($path);
            $decoded = is_string($raw) ? YarboPngPixels::rgb565($raw, self::ROUND_LOGO_EDGE) : null;

            return $decoded === null ? null : 'RLG1' . pack('vv', $decoded['w'], $decoded['h']) . $decoded['pixels'];
        }
        $img = @imagecreatefrompng($path);
        if ($img === false) {
            return null;
        }
        if (!imageistruecolor($img)) {
            imagepalettetotruecolor($img);
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $out = 'RLG1' . pack('vv', $w, $h);
        for ($y = 0; $y < $h; $y++) {
            $row = '';
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($img, $x, $y);
                $alpha = 127 - (($c >> 24) & 0x7F);
                $r = intdiv((($c >> 16) & 0xFF) * $alpha, 127);
                $g = intdiv((($c >> 8) & 0xFF) * $alpha, 127);
                $b = intdiv(($c & 0xFF) * $alpha, 127);
                $row .= pack('v', (($r >> 3) << 11) | (($g >> 2) << 5) | ($b >> 3));
            }
            $out .= $row;
        }
        imagedestroy($img);

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function clearLogo(): array
    {
        foreach ([$this->logoPath(), $this->roundLogoPath()] as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        return ['ok' => true, 'message' => 'Logo removed.'] + $this->logoPublicView();
    }

    /**
     * @return ?string error
     */
    private function writeLogoPng(string $raw): ?string
    {
        if (function_exists('imagecreatefromstring')) {
            $src = @imagecreatefromstring($raw);
            if ($src === false) {
                return 'Use a PNG or JPEG image.';
            }
            $sw = imagesx($src);
            $sh = imagesy($src);
            if ($sw < 1 || $sh < 1) {
                imagedestroy($src);

                return 'That image has no size.';
            }
            $scale = min(1.0, self::LOGO_MAX_EDGE / max($sw, $sh));
            $dw = max(1, (int) round($sw * $scale));
            $dh = max(1, (int) round($sh * $scale));
            $box = self::LOGO_MAX_EDGE;
            $dst = imagecreatetruecolor($box, $box);
            if ($dst === false) {
                imagedestroy($src);

                return 'Could not resize the logo.';
            }
            imagealphablending($dst, true);
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefilledrectangle($dst, 0, 0, $box, $box, $white);
            $ox = (int) floor(($box - $dw) / 2);
            $oy = (int) floor(($box - $dh) / 2);
            imagecopyresampled($dst, $src, $ox, $oy, 0, 0, $dw, $dh, $sw, $sh);
            imagedestroy($src);
            imagesavealpha($dst, false);
            $ok = imagepng($dst, $this->logoPath(), 6);
            imagedestroy($dst);

            return $ok ? null : 'Could not save the logo.';
        }
        if (!str_starts_with($raw, "\x89PNG\r\n\x1a\n")) {
            return 'This PHP has no GD. Upload a PNG (max 200 KB).';
        }
        if (strlen($raw) > 204800) {
            return 'This PHP has no GD. Upload a PNG of 200 KB or less.';
        }

        return file_put_contents($this->logoPath(), $raw) !== false ? null : 'Could not save the logo.';
    }

    public function prepareLogoForDevice(): void
    {
        $path = $this->logoPath();
        if (!is_file($path) || filesize($path) < 8) {
            return;
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return;
        }
        $this->writeLogoPng($raw);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function publicDevices(): array
    {
        $out = [];
        foreach ($this->load()['devices'] as $device) {
            if (is_array($device)) {
                $out[] = $this->publicDevice($device);
            }
        }

        return $out;
    }

    /**
     * Paired Round companions that can act as Radio Player speakers.
     *
     * @return list<array{id: string, name: string, online: bool, fw_reported: string}>
     */
    public function roundSpeakers(): array
    {
        $out = [];
        foreach ($this->load()['devices'] as $device) {
            if (!is_array($device) || $this->deviceKind($device) !== self::KIND_ROUND) {
                continue;
            }
            $id = (string) ($device['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $out[] = [
                'id' => $id,
                'name' => (string) ($device['name'] ?? $this->kindLabel(self::KIND_ROUND)),
                'online' => $this->deviceIsOnline($device),
                'fw_reported' => (string) ($device['fw_reported'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Hardware tablets only (not the desktop MAIL client).
     *
     * @return list<array<string, mixed>>
     */
    public function publicTablets(): array
    {
        $out = [];
        foreach ($this->publicDevices() as $device) {
            if ($this->isHardwareKind((string) ($device['kind'] ?? ''))) {
                $out[] = $device;
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function webClient(): array
    {
        foreach ($this->load()['devices'] as $device) {
            if (is_array($device) && $this->deviceKind($device) === self::KIND_WEB) {
                return $device;
            }
        }

        return [
            'id' => self::WEB_CLIENT_ID,
            'name' => 'Desktop',
            'kind' => self::KIND_WEB,
        ];
    }

    /**
     * Dashboard MAIL inbox for the desktop client.
     *
     * @return array<string, mixed>
     */
    public function mailView(): array
    {
        $web = $this->webClient();
        $id = (string) ($web['id'] ?? self::WEB_CLIENT_ID);
        $tz = $this->prefsTimezone();
        $inbox = [];
        $unread = 0;
        foreach ($this->load()['messages'] as $message) {
            if (!is_array($message)) {
                continue;
            }
            $row = $this->paperMessageForDevice($message, $id, $tz);
            if ($row === null) {
                continue;
            }
            if (!empty($row['unread'])) {
                $unread++;
            }
            $inbox[] = $row;
        }
        $inbox = array_reverse($inbox);
        $peers = [];
        foreach ($this->load()['devices'] as $device) {
            if (!is_array($device) || $this->deviceKind($device) === self::KIND_WEB) {
                continue;
            }
            $peerId = (string) ($device['id'] ?? '');
            if ($peerId === '') {
                continue;
            }
            $kind = $this->deviceKind($device);
            $peers[] = [
                'id' => $peerId,
                'name' => (string) ($device['name'] ?? $this->kindLabel($kind)),
                'kind' => $kind,
                'kind_label' => $this->kindLabel($kind),
                'online' => $this->deviceIsOnline($device),
            ];
        }

        return [
            'ok' => true,
            'web_client' => $this->publicDevice($web),
            'peers' => $peers,
            'has_tablets' => $peers !== [],
            'messages' => array_slice($inbox, 0, 40),
            'unread' => $unread,
            'message_chars' => self::MESSAGE_CHARS,
            'message_ttl_s' => self::MESSAGE_TTL_S,
        ];
    }

    public function isHardwareKind(string $kind): bool
    {
        return isset(self::HARDWARE[$kind]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function register(array $input): array
    {
        $kind = $this->normalizeKind($input['kind'] ?? $input['hardware'] ?? null);
        if ($kind === self::KIND_WEB) {
            $kind = self::KIND_MONO;
        }
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            $name = $this->hardware($kind)['label'];
        }
        $device = [
            'id' => bin2hex(random_bytes(4)),
            'name' => $name,
            'kind' => $kind,
            'token' => bin2hex(random_bytes(16)),
            'created_at' => gmdate('c'),
            'last_seen_at' => null,
            'fw_reported' => null,
            'ota_pending' => false,
        ];
        $store = $this->load();
        $store['devices'][] = $device;
        $this->save($store);

        return $this->publicDevice($device, true);
    }

    public function revoke(string $id): bool
    {
        $id = trim($id);
        if ($id === '' || $id === self::WEB_CLIENT_ID) {
            return false;
        }
        $existing = $this->findById($id);
        if ($existing !== null && $this->deviceKind($existing) === self::KIND_WEB) {
            return false;
        }
        $store = $this->load();
        $before = count($store['devices']);
        $store['devices'] = array_values(array_filter(
            $store['devices'],
            static fn (mixed $device): bool => is_array($device) && (string) ($device['id'] ?? '') !== $id
        ));
        if (count($store['devices']) === $before) {
            return false;
        }
        $this->save($store);

        return true;
    }

    public function rename(string $id, string $name): ?array
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 40) {
            return null;
        }
        $store = $this->load();
        foreach ($store['devices'] as &$device) {
            if (!is_array($device) || (string) ($device['id'] ?? '') !== $id) {
                continue;
            }
            $device['name'] = $name;
            $this->save($store);

            return $this->publicDevice($device);
        }
        unset($device);

        return null;
    }

    /**
     * Ask one Round to ring and flash so it can be found.
     *
     * @return array<string, mixed>
     */
    public function requestRoundFind(string $id, bool $confirmNight = false): array
    {
        $id = trim($id);
        $store = $this->load();
        foreach ($store['devices'] as &$device) {
            if (!is_array($device) || (string) ($device['id'] ?? '') !== $id) {
                continue;
            }
            if ($this->deviceKind($device) !== self::KIND_ROUND) {
                return ['ok' => false, 'error' => 'Locate is only for a Round'];
            }
            if (!$this->deviceIsOnline($device)) {
                $label = (string) ($device['name'] ?? 'Round');

                return ['ok' => false, 'error' => $label . ' is not online. Wait until it polls, then try again.'];
            }
            if ($this->roundNightHours($device) && !$confirmNight) {
                return [
                    'ok' => false,
                    'night_hours' => true,
                    'error' => 'Night hours. Locate will beep this Round.',
                ];
            }
            $device['find_pending'] = true;
            $device['find_requested_at'] = gmdate('c');
            $this->save($store);
            $label = (string) ($device['name'] ?? 'Round');

            return [
                'ok' => true,
                'device' => $this->publicDevice($device),
                'message' => 'Finding ' . $label . '. It rings and flashes on the next poll.',
            ];
        }
        unset($device);

        return ['ok' => false, 'error' => 'Device not found'];
    }

    /**
     * Same night rule the Round uses for alert beeps.
     *
     * @param array<string, mixed> $device
     */
    public function roundNightHours(array $device): bool
    {
        $vbObj = new YarboVestaboard($this->projectRoot);
        $vb = $vbObj->load();
        $night = !empty($vb['night_active']) || $vbObj->isNightHours();
        $quiet = !$night && (!empty($vb['quiet_active']) || $vbObj->isQuietHours());
        if ($night || $quiet) {
            return true;
        }
        $prefs = $this->roundPrefsFor($device);
        if (!empty($prefs['night_clock_follow']) && !empty($vb['enabled'])) {
            return false;
        }
        $now = (new \DateTimeImmutable('now'))->format('H:i');
        $start = (string) ($prefs['night_clock_start'] ?? '22:00');
        $end = (string) ($prefs['night_clock_end'] ?? '07:00');
        if ($start === '' || $end === '' || $start === $end) {
            return false;
        }
        if ($start < $end) {
            return $now >= $start && $now < $end;
        }

        return $now >= $start || $now < $end;
    }

    public function clearRoundFind(string $id): void
    {
        $id = trim($id);
        if ($id === '') {
            return;
        }
        $store = $this->load();
        foreach ($store['devices'] as &$device) {
            if (!is_array($device) || (string) ($device['id'] ?? '') !== $id) {
                continue;
            }
            $device['find_pending'] = false;
            $device['find_requested_at'] = null;
            $this->save($store);

            return;
        }
        unset($device);
    }

    /**
     * @param array<string, mixed> $device
     */
    public function roundFindActive(array $device): bool
    {
        if (empty($device['find_pending'])) {
            return false;
        }
        $at = strtotime((string) ($device['find_requested_at'] ?? ''));
        if ($at === false || (time() - $at) > 90) {
            $this->clearRoundFind((string) ($device['id'] ?? ''));

            return false;
        }

        return true;
    }

    public function requestOta(string $id): array
    {
        $id = trim($id);
        $existing = $this->findById($id);
        if ($existing !== null && $this->deviceKind($existing) === self::KIND_WEB) {
            return ['ok' => false, 'error' => 'The desktop client does not take firmware updates.'];
        }
        $store = $this->load();
        foreach ($store['devices'] as &$device) {
            if (!is_array($device) || (string) ($device['id'] ?? '') !== $id) {
                continue;
            }
            $kind = $this->deviceKind($device);
            $latest = $this->firmwareVersionForKind($kind);
            $label = (string) ($device['name'] ?? $this->kindLabel($kind));
            if (!$this->firmwareReadyForOta($kind)) {
                return [
                    'ok' => false,
                    'error' => 'Build ' . $this->kindLabel($kind) . ' firmware on the Companions page first, then press Update. A stale or missing binary cannot be pushed over Wi-Fi.',
                ];
            }
            if (!$this->deviceIsOnline($device)) {
                return [
                    'ok' => false,
                    'error' => $label . ' is not online. Wait until it polls, then try again.',
                ];
            }
            if (!$this->deviceOtaChargeOk($device)) {
                return [
                    'ok' => false,
                    'error' => $this->otaChargeBlockMessage($device, $label),
                ];
            }
            $reported = (string) ($device['fw_reported'] ?? '');
            if ($reported !== '' && $reported === $latest) {
                return [
                    'ok' => false,
                    'error' => $label . ' is already on ' . $latest . '.',
                ];
            }
            $device['ota_pending'] = true;
            $device['ota_requested_at'] = gmdate('c');
            $device['ota_served_at'] = null;
            $this->save($store);

            return [
                'ok' => true,
                'device' => $this->publicDevice($device),
                'message' => 'Update queued for ' . $label . '. It starts on the next poll (beep and green LED on PaperMono).',
            ];
        }
        unset($device);

        return ['ok' => false, 'error' => 'Device not found'];
    }

    /**
     * Clear a stuck Updating… queue so compact status (HOUSE / Vestaboard) returns.
     *
     * @return array<string, mixed>
     */
    public function cancelOta(string $id): array
    {
        $id = trim($id);
        if ($id === '') {
            return ['ok' => false, 'error' => 'Device not found'];
        }
        $store = $this->load();
        foreach ($store['devices'] as &$device) {
            if (!is_array($device) || (string) ($device['id'] ?? '') !== $id) {
                continue;
            }
            $label = (string) ($device['name'] ?? $this->kindLabel($this->deviceKind($device)));
            if (empty($device['ota_pending'])) {
                return [
                    'ok' => true,
                    'device' => $this->publicDevice($device),
                    'message' => $label . ' is not waiting for an update.',
                ];
            }
            $device['ota_pending'] = false;
            $device['ota_requested_at'] = null;
            $device['ota_served_at'] = null;
            $this->save($store);

            return [
                'ok' => true,
                'device' => $this->publicDevice($device),
                'message' => 'Cancelled update for ' . $label . '. HOUSE and Vestaboard return on the next poll. Queue Update again after a reboot if you still need ' . $this->firmwareVersionForKind($this->deviceKind($device)) . '.',
            ];
        }
        unset($device);

        return ['ok' => false, 'error' => 'Device not found'];
    }

    /**
     * @return array<string, mixed>
     */
    public function requestOtaAll(): array
    {
        $queued = [];
        $errors = [];
        foreach ($this->load()['devices'] as $device) {
            if (!is_array($device)) {
                continue;
            }
            $kind = $this->deviceKind($device);
            if (!$this->isHardwareKind($kind)) {
                continue;
            }
            $id = (string) ($device['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $public = $this->publicDevice($device);
            if (empty($public['ota_available']) || empty($public['online'])) {
                continue;
            }
            $result = $this->requestOta($id);
            if ($result['ok'] ?? false) {
                $queued[] = $public['name'] ?? $id;
            } else {
                $errors[] = (string) ($result['error'] ?? 'Could not queue an update');
            }
        }
        if ($queued === []) {
            return [
                'ok' => false,
                'error' => $errors[0] ?? 'No online tablets need a firmware update.',
            ];
        }

        return [
            'ok' => true,
            'queued' => $queued,
            'errors' => $errors,
            'message' => 'Update queued for ' . implode(', ', $queued) . '.',
        ];
    }

    /**
     * @param array<string, mixed> $device
     */
    public function deviceIsOnline(array $device): bool
    {
        $seen = (string) ($device['last_seen_at'] ?? '');
        if ($seen === '') {
            return false;
        }
        $ts = strtotime($seen);
        if ($ts === false) {
            return false;
        }
        $kind = $this->deviceKind($device);
        if ($kind === self::KIND_WEB) {
            return true;
        }
        $window = $this->hardware($kind)['online_s'];

        return (time() - $ts) <= $window;
    }

    /**
     * True when the tablet is away from home Wi-Fi (travel), or — for older
     * firmware that does not report SSID — when the last poll used Funnel.
     *
     * @param array<string, mixed> $device
     */
    public function deviceIsRemote(array $device): bool
    {
        if (!$this->deviceIsOnline($device)) {
            return false;
        }
        $net = (string) ($device['last_net'] ?? '');
        if ($net === 'home') {
            return false;
        }
        if ($net === 'travel') {
            return true;
        }

        return (($device['last_via'] ?? '') === 'remote');
    }

    /**
     * @param array<string, mixed> $device
     */
    public function presenceLabel(array $device): string
    {
        $via = (string) ($device['last_via'] ?? '');
        $net = (string) ($device['last_net'] ?? '');
        $away = $net === 'travel' || ($net === '' && $via === 'remote');
        if (!$this->deviceIsOnline($device)) {
            if ((string) ($device['last_seen_at'] ?? '') === '') {
                return 'Offline — never seen';
            }
            if ($away) {
                return 'Offline — last seen remotely';
            }

            return 'Offline — last seen on the home network';
        }
        if ($away) {
            return 'Online — remote';
        }

        return 'Online — home network';
    }

    public function formatLastSeen(?string $iso): string
    {
        $iso = trim((string) $iso);
        if ($iso === '') {
            return 'Never seen';
        }
        $ts = strtotime($iso);
        if ($ts === false) {
            return 'Never seen';
        }
        $zoneName = YarboVestaboard::normalizeTimezone((string) ($this->publicPrefs()['timezone'] ?? ''));
        if ($zoneName === '') {
            $zoneName = 'Europe/Zurich';
        }
        try {
            $dt = (new \DateTimeImmutable('@' . $ts))->setTimezone(new \DateTimeZone($zoneName));
        } catch (\Exception) {
            $dt = new \DateTimeImmutable('@' . $ts);
        }
        $months = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec'];

        return sprintf(
            '%02d-%s-%04d %02d:%02d:%02d',
            (int) $dt->format('d'),
            $months[(int) $dt->format('n')] ?? $dt->format('M'),
            (int) $dt->format('Y'),
            (int) $dt->format('H'),
            (int) $dt->format('i'),
            (int) $dt->format('s')
        );
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function savePrefs(array $input): array
    {
        $store = $this->load();
        $store['prefs'] = $this->normalizePrefs($input + $store['prefs']);
        $this->save($store);

        return ['ok' => true, 'prefs' => $this->publicPrefs($store['prefs'])];
    }

    /**
     * @return list<string>
     */
    public static function roundAccents(): array
    {
        return ['mint', 'blue', 'purple', 'amber', 'coral', 'white'];
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultRoundPrefs(): array
    {
        $prefs = $this->defaultPrefs();
        $prefs['light_off_s'] = 30;
        $prefs['lock_after_s'] = 60;
        $prefs['brightness'] = 70;
        $prefs['lock_screen'] = 'both';
        $prefs['menu_labels'] = [
            'robots' => 'Robots',
            'note' => 'Note',
            'powerwall' => 'Power',
            'radio' => 'Mail',
            'device' => 'Device',
            'house' => 'House',
            'heat' => 'Heat',
            'access' => 'Access',
        ];
        $prefs['menu_order'] = ['robots', 'note', 'powerwall', 'radio', 'device', 'heat', 'access', 'house'];
        $prefs['alert_message_flash'] = true;

        return $prefs + [
            'lift_to_wake' => true,
            'accent' => 'mint',
            'rotation' => 0,
            'volume' => 60,
            'touch_clicks' => false,
            'quiet_night' => true,
            'quick_replies' => ['On my way', 'OK', 'Yes', 'No', 'Call me'],
        ] + [
            'alert_message_beep' => true,
            'alert_yarbo_beep' => true,
            'alert_lymow_beep' => true,
            'alert_powerwall_beep' => true,
            'alert_night_open_beep' => true,
        ] + YarboRoundCompanion::defaultFeatures();
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function normalizeRoundPrefs(array $input): array
    {
        $defaults = $this->defaultRoundPrefs();
        $merged = $input + $defaults;
        $labels = is_array($merged['menu_labels']) ? $merged['menu_labels'] : [];
        foreach ($defaults['menu_labels'] as $key => $fallback) {
            if (trim((string) ($labels[$key] ?? '')) === '') {
                $labels[$key] = $fallback;
            }
        }
        $merged['menu_labels'] = $labels;
        $out = $this->normalizePrefs($merged);
        $out['brightness'] = max(5, min(100, (int) $out['brightness']));
        $out['vestaboard_viewer'] = false;
        $out['timezone'] = '';
        foreach (['message', 'yarbo', 'lymow', 'powerwall', 'night_open'] as $alertKey) {
            if (!array_key_exists('alert_' . $alertKey . '_beep', $input)
                && !empty($out['alert_' . $alertKey . '_light'])
                && empty($out['alert_' . $alertKey . '_flash'])) {
                $out['alert_' . $alertKey . '_flash'] = true;
            }
        }
        $bool = static function (mixed $value): bool {
            if (is_bool($value)) {
                return $value;
            }

            return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
        };
        $accent = strtolower(trim((string) $merged['accent']));
        $rotation = (int) $merged['rotation'];
        $replies = $merged['quick_replies'];
        if (is_string($replies)) {
            $replies = preg_split('/\r?\n/', $replies) ?: [];
        }
        $clean = [];
        foreach (is_array($replies) ? $replies : [] as $reply) {
            $reply = trim((string) preg_replace('/[\x00-\x1F\x7F]/', ' ', (string) $reply));
            if ($reply === '') {
                continue;
            }
            $reply = function_exists('mb_substr')
                ? mb_substr($reply, 0, self::ROUND_QUICK_REPLY_CHARS)
                : substr($reply, 0, self::ROUND_QUICK_REPLY_CHARS);
            $clean[] = $reply;
            if (count($clean) >= self::ROUND_QUICK_REPLIES_MAX) {
                break;
            }
        }

        return $out + [
            'lift_to_wake' => $bool($merged['lift_to_wake']),
            'accent' => in_array($accent, self::roundAccents(), true) ? $accent : 'mint',
            'rotation' => in_array($rotation, [0, 90, 180, 270], true) ? $rotation : 0,
            'volume' => max(0, min(100, (int) $merged['volume'])),
            'touch_clicks' => $bool($merged['touch_clicks']),
            'quiet_night' => $bool($merged['quiet_night']),
            'quick_replies' => $clean,
            'alert_message_beep' => $bool($merged['alert_message_beep']),
            'alert_yarbo_beep' => $bool($merged['alert_yarbo_beep']),
            'alert_lymow_beep' => $bool($merged['alert_lymow_beep']),
            'alert_powerwall_beep' => $bool($merged['alert_powerwall_beep']),
            'alert_night_open_beep' => $bool($merged['alert_night_open_beep']),
        ] + YarboRoundCompanion::normalizeFeatures($merged);
    }

    /**
     * @param array<string, mixed> $device
     * @return array<string, mixed>
     */
    public function roundPrefsFor(array $device): array
    {
        return $this->normalizeRoundPrefs(is_array($device['round_prefs'] ?? null) ? $device['round_prefs'] : []);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function saveRoundPrefs(string $id, array $input): array
    {
        $id = trim($id);
        $store = $this->load();
        foreach ($store['devices'] as &$device) {
            if (!is_array($device) || $id === '' || (string) ($device['id'] ?? '') !== $id) {
                continue;
            }
            if ($this->deviceKind($device) !== self::KIND_ROUND) {
                return ['ok' => false, 'error' => 'That device is not a Round companion.'];
            }
            $before = $this->roundPrefsFor($device);
            $next = $this->normalizeRoundPrefs($input + $before);
            $defaultChanged = array_key_exists('timer_minutes', $input)
                && (int) $next['timer_minutes'] !== (int) $before['timer_minutes'];
            if ($defaultChanged) {
                $next['timer_length'] = (int) $next['timer_minutes'];
            } elseif (array_key_exists('timer_length', $input) && !array_key_exists('timer_minutes', $input)) {
                $next['timer_length'] = max(1, min(180, (int) $input['timer_length']));
            } else {
                $next['timer_length'] = (int) $before['timer_length'];
            }
            $device['round_prefs'] = $next;
            $saved = $device;
            unset($device);
            $this->save($store);

            return ['ok' => true, 'device' => $this->publicDevice($saved), 'round_prefs' => $saved['round_prefs']];
        }
        unset($device);

        return ['ok' => false, 'error' => 'Device not found'];
    }

    /**
     * @return array<string, mixed>
     */
    public function publicPrefs(?array $prefs = null): array
    {
        return $this->normalizePrefs($prefs ?? $this->load()['prefs']);
    }

    /**
     * @param array<string, mixed> $fromDevice
     * @return array<string, mixed>
     */
    public function postPaperMessage(array $fromDevice, string $to, string $text): array
    {
        $text = trim($text);
        if ($text === '') {
            return ['ok' => false, 'error' => 'Message is empty'];
        }
        if (strlen($text) > self::MESSAGE_CHARS) {
            $text = substr($text, 0, self::MESSAGE_CHARS);
        }
        $to = trim($to);
        if ($to === '' || $to === '*') {
            $to = '*';
        }
        $fromId = (string) ($fromDevice['id'] ?? '');
        $fromName = (string) ($fromDevice['name'] ?? 'PaperMono');
        $toName = 'ALL';
        if ($to !== '*') {
            $peer = $this->findById($to);
            if ($peer === null) {
                return ['ok' => false, 'error' => 'Unknown recipient'];
            }
            $toName = (string) ($peer['name'] ?? $to);
        }
        if ($to !== '*' && $to === $fromId) {
            return ['ok' => false, 'error' => 'Cannot send a note to yourself'];
        }
        $store = $this->load();
        $message = [
            'id' => bin2hex(random_bytes(4)),
            'from' => $fromId,
            'from_name' => $fromName,
            'to' => $to,
            'to_name' => $toName,
            'text' => $text,
            'at' => gmdate('c'),
            'reads' => [],
        ];
        $store['messages'][] = $message;
        if (count($store['messages']) > self::MESSAGE_MAX) {
            $store['messages'] = array_slice($store['messages'], -self::MESSAGE_MAX);
        }
        $this->save($store);

        return ['ok' => true, 'message' => $message];
    }

    /**
     * @param array<string, mixed> $device
     * @return array<string, mixed>
     */
    public function markPaperRead(array $device, string $messageId): array
    {
        $messageId = trim($messageId);
        $readerId = (string) ($device['id'] ?? '');
        $readerName = (string) ($device['name'] ?? 'PaperMono');
        if ($messageId === '' || $readerId === '') {
            return ['ok' => false, 'error' => 'Message is required'];
        }
        $store = $this->load();
        $found = false;
        foreach ($store['messages'] as &$message) {
            if (!is_array($message) || (string) ($message['id'] ?? '') !== $messageId) {
                continue;
            }
            $found = true;
            $from = (string) ($message['from'] ?? '');
            $to = (string) ($message['to'] ?? '*');
            if ($from === $readerId) {
                break;
            }
            if ($to !== '*' && $to !== $readerId) {
                break;
            }
            $reads = is_array($message['reads'] ?? null) ? $message['reads'] : [];
            foreach ($reads as $read) {
                if (is_array($read) && (string) ($read['id'] ?? '') === $readerId) {
                    unset($message);

                    return ['ok' => true, 'already' => true];
                }
            }
            $reads[] = [
                'id' => $readerId,
                'name' => $readerName,
                'at' => gmdate('c'),
            ];
            $message['reads'] = $reads;
            break;
        }
        unset($message);
        if (!$found) {
            return ['ok' => false, 'error' => 'Unknown message'];
        }
        $this->save($store);

        return ['ok' => true];
    }

    public function findById(string $id): ?array
    {
        $id = trim($id);
        if ($id === '') {
            return null;
        }
        foreach ($this->load()['devices'] as $device) {
            if (is_array($device) && (string) ($device['id'] ?? '') === $id) {
                return $device;
            }
        }

        return null;
    }

    public function findByToken(?string $token): ?array
    {
        $token = trim((string) $token);
        if ($token === '') {
            return null;
        }
        foreach ($this->load()['devices'] as $device) {
            if (is_array($device) && hash_equals((string) ($device['token'] ?? ''), $token)) {
                return $device;
            }
        }

        return null;
    }

    public function markOtaServed(string $id): void
    {
        $id = trim($id);
        if ($id === '') {
            return;
        }
        $store = $this->load();
        foreach ($store['devices'] as &$device) {
            if (!is_array($device) || (string) ($device['id'] ?? '') !== $id) {
                continue;
            }
            $device['ota_served_at'] = gmdate('c');
            $this->save($store);
            unset($device);

            return;
        }
        unset($device);
    }

    /**
     * @param array<string, mixed> $device
     */
    private function shouldDropOtaPending(array $device): bool
    {
        if (empty($device['ota_pending'])) {
            return false;
        }
        $reported = (string) ($device['fw_reported'] ?? '');
        $latest = $this->firmwareVersionForKind($this->deviceKind($device));
        if ($reported !== '' && $reported === $latest) {
            return true;
        }
        $requestedAt = strtotime((string) ($device['ota_requested_at'] ?? '')) ?: 0;

        return $requestedAt > 0 && (time() - $requestedAt) >= self::OTA_PENDING_TTL_S;
    }

    /**
     * Keep Updating until the tablet reports the latest firmware, or the
     * queue times out. Serving a binary is not enough — 0.1.56 only tries
     * OTA once per boot, and a failed download must still look queued.
     *
     * @param array<string, mixed>|null $device
     */
    private function otaPendingActive(?array $device): bool
    {
        if (!is_array($device) || empty($device['ota_pending'])) {
            return false;
        }

        return !$this->shouldDropOtaPending($device);
    }

    public function touch(
        string $id,
        ?string $fwReported = null,
        ?int $batteryLevel = null,
        ?bool $charging = null,
        ?bool $viaRemote = null,
        ?bool $onHomeWifi = null,
    ): void {
        $store = $this->load();
        foreach ($store['devices'] as &$device) {
            if (!is_array($device) || (string) ($device['id'] ?? '') !== $id) {
                continue;
            }
            $device['last_seen_at'] = gmdate('c');
            if ($viaRemote !== null) {
                $device['last_via'] = $viaRemote ? 'remote' : 'lan';
            }
            if ($onHomeWifi !== null) {
                $device['last_net'] = $onHomeWifi ? 'home' : 'travel';
            }
            if ($fwReported !== null && $fwReported !== '') {
                $device['fw_reported'] = $fwReported;
                $inferred = $this->kindFromFirmware($fwReported);
                if ($inferred !== null) {
                    $device['kind'] = $inferred;
                }
            }
            if ($batteryLevel !== null) {
                $device['battery_level'] = max(0, min(100, $batteryLevel));
                $device['battery_updated_at'] = gmdate('c');
            }
            if ($charging !== null) {
                $device['is_charging'] = $charging;
                if ($batteryLevel === null) {
                    $device['battery_updated_at'] = gmdate('c');
                }
            }
            if ($this->shouldDropOtaPending($device)) {
                $device['ota_pending'] = false;
                $device['ota_requested_at'] = null;
                $device['ota_served_at'] = null;
            }
        }
        unset($device);
        $this->save($store);
    }

    /**
     * Wi-Fi Update needs 50% or USB charging so a low pack cannot die mid-flash.
     */
    public static function otaChargeOk(?int $battery, bool $charging): bool
    {
        if ($charging) {
            return true;
        }
        if ($battery === null) {
            return true;
        }

        return $battery >= self::OTA_MIN_BATTERY_PCT;
    }

    /**
     * @param array<string, mixed> $device
     */
    private function deviceOtaChargeOk(array $device): bool
    {
        $battery = self::parseBatteryLevel($device['battery_level'] ?? null);
        $charging = self::parseChargingFlag($device['is_charging'] ?? null) ?? false;

        return self::otaChargeOk($battery, $charging);
    }

    /**
     * @param array<string, mixed> $device
     */
    private function otaChargeBlockMessage(array $device, string $label): string
    {
        $battery = self::parseBatteryLevel($device['battery_level'] ?? null);
        $pct = $battery !== null ? $battery . '%' : 'unknown';

        return $label . ' is at ' . $pct . '. Charge to ' . self::OTA_MIN_BATTERY_PCT
            . '% or plug in USB, then press Update.';
    }

    public static function parseBatteryLevel(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            return null;
        }
        $n = (int) round((float) $value);
        if ($n < 0 || $n > 100) {
            return null;
        }

        return $n;
    }

    public static function parseChargingFlag(mixed $value): ?bool
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_bool($value)) {
            return $value;
        }
        $s = strtolower(trim((string) $value));
        if (in_array($s, ['1', 'true', 'yes', 'on', 'charging'], true)) {
            return true;
        }
        if (in_array($s, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param array<string, mixed>|null $forDevice
     * @return array<string, mixed>
     */
    public function compactStatus(?string $kind = null, ?array $forDevice = null): array
    {
        $latest = $this->firmwareVersionForKind($kind);
        if (is_array($forDevice) && $this->otaPendingActive($forDevice)) {
            return [
                'ok' => true,
                'ota_pending' => true,
                'firmware_latest' => $latest,
            ];
        }
        $agent = YarboMqttAgentClient::fromEnv();
        // Prefer cached last_raw so companion + Vestaboard fit the tablet HTTP budget.
        // Never spawn/restart the MQTT agent here — Funnel tablets only wait ~8s, and a
        // hung ensureStarted() left them with no R, a blank Vestaboard, and Offline.
        try {
            $result = $agent->telemetry(2.0, false, true, false);
        } catch (\Throwable $e) {
            $result = ['ok' => false, 'error' => $e->getMessage()];
        }
        $raw = $result['raw'] ?? null;
        if (!($result['ok'] ?? false) || !is_array($raw) || $raw === []) {
            $mqttError = trim((string) ($result['error'] ?? 'MQTT not connected'));
            if ($mqttError === '') {
                $mqttError = 'MQTT not connected';
            }

            return [
                'ok' => true,
                'yarbo_ok' => false,
                'connection_type' => 'MQTT',
                'connection_status' => self::clip($mqttError, 28),
                'firmware_latest' => $latest,
                'error_code' => 0,
            ] + $this->companionCompact(null, false, $forDevice);
        }

        $cells = is_array($result['battery_cells'] ?? null) ? $result['battery_cells'] : null;
        $parsed = YarboTelemetry::parseForPanel($raw, $cells, $this->projectRoot);
        $config = @include $this->projectRoot . '/config.php';
        $serial = is_array($config) ? (string) ($config['serial'] ?? '') : '';
        $parsed = (new YarboRobotName($this->projectRoot))->apply($parsed, $serial);

        $wifiEnvelope = is_array($result['wifi'] ?? null)
            ? ['data' => $result['wifi'], 'topic' => 'get_connect_wifi_name']
            : null;
        $wifi = YarboWifi::parse($wifiEnvelope);
        $batteryDiag = is_array($parsed['battery_diagnostics'] ?? null) ? $parsed['battery_diagnostics'] : [];
        $rtkDiag = is_array($parsed['rtk_diagnostics'] ?? null) ? $parsed['rtk_diagnostics'] : [];
        $network = is_array($parsed['network'] ?? null) ? $parsed['network'] : [];
        $planStatus = is_array($parsed['plan_status'] ?? null) ? $parsed['plan_status'] : [];
        $errorCode = $parsed['error_code'] ?? 0;
        $powerFault = isset($parsed['power_fault']) ? (int) $parsed['power_fault'] : 0;
        $errorLabel = (string) $errorCode;
        if ($powerFault > 0) {
            $errorLabel .= ' (power ' . $powerFault . ')';
        }
        $planName = trim((string) ($planStatus['plan_name'] ?? ''));
        $statusLabel = self::yarboCompanionStatus($parsed, $planName);
        $planActivity = match (true) {
            str_starts_with($statusLabel, 'Mowing') => $statusLabel,
            $statusLabel === 'Paused' => 'paused',
            $statusLabel === 'Heading home' => 'docking',
            default => strtolower($statusLabel),
        };

        return [
            'ok' => true,
            'yarbo_ok' => true,
            'battery' => $parsed['battery'] ?? null,
            'charging_label' => $parsed['charging_label'] ?? 'No',
            'state' => $parsed['state'] ?? 'idle',
            'status_label' => $statusLabel,
            'head_type_name' => $parsed['head_type_name'] ?? 'Unknown',
            'robot_name' => $parsed['robot_name'] ?? null,
            'error_code' => $errorCode,
            'error_label' => $errorLabel,
            'heading' => $parsed['heading'] ?? null,
            'rain_label' => self::formatRainLabel($parsed),
            'rain_detected' => !empty($parsed['rain_detected']),
            'connection_type' => self::clip((string) ($parsed['connection_type'] ?? ''), 28) ?: '—',
            'connection_status' => self::clip((string) ($parsed['connection_status'] ?? ''), 28) ?: '—',
            'wifi_network' => self::formatWifiNetwork($wifi),
            'wifi_signal' => self::formatWifiSignal($wifi),
            'wifi_security' => self::formatWifiSecurity($wifi),
            'battery_temp' => self::formatBatteryTemp($batteryDiag),
            'wireless_charge' => self::formatWirelessCharge($batteryDiag),
            'rtk_status' => self::formatRtkStatus($rtkDiag),
            'rtcm_age' => isset($network['rtcm_age']) ? self::clip((string) $network['rtcm_age'], 20) : '—',
            'route_priority' => self::formatRoutePriority($network['route_priority'] ?? null),
            'rain_sensor' => self::formatRainSensor($parsed),
            'net_module' => self::formatNetModule($network['net_module_status'] ?? null),
            'plan_activity' => self::clip($planActivity, 40),
            'hold_controller' => (bool) ($result['hold_controller'] ?? false),
            'firmware_latest' => $latest,
            'updated_at' => $parsed['updated_at'] ?? gmdate('c'),
        ] + $this->companionCompact($parsed, true, $forDevice);
    }

    /**
     * @param array<string, mixed>|null $parsed
     * @param array<string, mixed>|null $forDevice
     * @return array<string, mixed>
     */
    private function companionCompact(?array $parsed = null, bool $online = false, ?array $forDevice = null): array
    {
        $hub = new YarboHub($this->projectRoot);
        // Cache only — never refresh Powerwall on the PaperMono hot path.
        $pw = (new YarboPowerwall($this->projectRoot))->dashboardPayload(false);
        $ly = (new YarboLymow($this->projectRoot))->dashboardPayload();
        $vbObj = new YarboVestaboard($this->projectRoot);
        $vb = $vbObj->load();
        $yarboEnabled = $hub->enabled(YarboHub::MODULE_YARBO);
        $pwEnabled = $hub->enabled(YarboHub::MODULE_POWERWALL);
        $lyEnabled = $hub->enabled(YarboHub::MODULE_LYMOW);
        $homeEnabled = $hub->enabled(YarboHub::MODULE_HOME);
        $home = new YarboHome($this->projectRoot);
        $homeItems = [];
        $tabletId = is_array($forDevice) ? (string) ($forDevice['id'] ?? '') : '';
        if ($homeEnabled) {
            $homeItems = $home->paperItems($tabletId);
        }
        // paperRobotVacuums / access / heat reuse one devicesWithLiveState() cache on $home.
        $vacuums = $home->paperRobotVacuums();
        $accessItems = $homeEnabled ? $home->paperAccessItems() : [];
        $heatItems = $homeEnabled ? $home->paperHeatItems() : [];
        $robotItems = [];
        if ($yarboEnabled) {
            $yarboName = trim((string) (is_array($parsed) ? ($parsed['robot_name'] ?? '') : ''));
            $robotItems[] = [
                'id' => 'yarbo',
                'kind' => 'yarbo',
                'name' => $yarboName !== '' ? YarboHub::normalizeDisplayName($yarboName, YarboHome::PAPER_NAME_MAX) : 'Yarbo',
            ];
        }
        if ($lyEnabled) {
            $lyName = trim((string) ($ly['page_name'] ?? ''));
            $robotItems[] = [
                'id' => 'lymow',
                'kind' => 'lymow',
                'name' => $lyName !== '' ? YarboHub::normalizeDisplayName($lyName, YarboHome::PAPER_NAME_MAX) : 'Lymow',
            ];
        }
        foreach ($vacuums as $vacuum) {
            if (count($robotItems) >= YarboHome::PAPER_MAX) {
                break;
            }
            $robotItems[] = $vacuum;
        }
        $errorCode = is_array($parsed) ? ($parsed['error_code'] ?? 0) : 0;
        $powerFault = is_array($parsed) ? (int) ($parsed['power_fault'] ?? 0) : 0;
        $out = [
            'hub' => $hub->publicView(),
            'vestaboard_enabled' => !empty($vb['enabled']),
            'vestaboard_live' => $hub->vestaboardLive(),
            'yarbo_enabled' => $yarboEnabled,
            'powerwall_enabled' => $pwEnabled,
            'lymow_enabled' => $lyEnabled,
            'home_enabled' => $homeEnabled,
            'home_items' => $homeItems,
            'robot_items' => $robotItems,
            'access_items' => $accessItems,
            'heat_items' => $heatItems,
            'powerwall_pct' => isset($pw['battery_percent']) ? (int) round((float) $pw['battery_percent']) : -1,
            'powerwall_solar' => (string) ($pw['solar_label'] ?? '—'),
            'powerwall_load' => (string) ($pw['load_label'] ?? '—'),
            'powerwall_grid' => self::powerwallFlowLabel($pw, 'grid_w', 'grid_flow_label', 'Import', 'Export'),
            'powerwall_battery' => self::powerwallFlowLabel($pw, 'battery_w', 'battery_flow_label', 'Discharge', 'Charge'),
            'powerwall_ok' => !empty($pw['ok']) || !empty($pw['online']),
            'lymow_ok' => !empty($ly['ok']) || !empty($ly['online']),
            'lymow_battery' => isset($ly['battery']) ? (int) $ly['battery'] : -1,
            'lymow_state' => $this->lymowCompanionState($ly),
            'lymow_charging' => (string) ($ly['charging_label'] ?? '—'),
            'lymow_name' => (string) ($ly['page_name'] ?? ''),
            'lymow_work_status' => isset($ly['work_status']) && is_numeric($ly['work_status'])
                ? (int) $ly['work_status']
                : -1,
            'lymow_zones' => $lyEnabled ? YarboLymow::zonesFromData($ly) : [],
            'lymow_zones_fetched_at' => $lyEnabled
                ? (isset($ly['zones_fetched_at']) && is_string($ly['zones_fetched_at']) ? $ly['zones_fetched_at'] : null)
                : null,
            'yarbo_error' => $yarboEnabled && $online && ((int) $errorCode !== 0 || $powerFault > 0),
            'powerwall_error' => false,
            'lymow_error' => $lyEnabled && YarboLymow::hasError($ly),
        ] + $this->vestaboardLedFlags(
            $vbObj,
            $vb,
            $parsed,
            $online,
            $yarboEnabled,
            $lyEnabled,
            $ly
        ) + [
            'ota_pending' => $this->otaPendingActive($forDevice),
        ] + $this->logoPublicView()
            + $this->prefsCompact($forDevice)
            + $this->vestaboardCompact($vbObj, $vb, $parsed, $online)
            + $this->clockCompact($vbObj);
        // Only send remote_url when set — an empty string used to wipe the
        // tablet's stored Funnel origin and break travel Wi-Fi (no R / offline).
        $remoteOrigin = (new YarboPaperRemote($this->projectRoot))->tabletOrigin();
        if ($remoteOrigin !== '') {
            $out['remote_url'] = $remoteOrigin;
        }
        $out['menu_visible'] = YarboHub::menuVisibleForModules(
            is_array($out['menu_visible'] ?? null) ? $out['menu_visible'] : [],
            [
                YarboHub::MODULE_YARBO => $yarboEnabled,
                YarboHub::MODULE_POWERWALL => $pwEnabled,
                YarboHub::MODULE_LYMOW => $lyEnabled,
                YarboHub::MODULE_HOME => $homeEnabled,
            ],
            $vacuums !== [],
        );
        if ($accessItems === []) {
            $out['menu_visible']['access'] = false;
        }
        if ($heatItems === []) {
            $out['menu_visible']['heat'] = false;
        }
        $out['vestaboard_viewer'] = !empty($out['vestaboard_viewer']) && !empty($out['vestaboard_enabled']);
        if (is_array($forDevice) && $this->deviceKind($forDevice) === self::KIND_ROUND) {
            $hash = $this->logoHashForKind(self::KIND_ROUND);
            $out['logo_hash'] = $hash;
            $out['logo_set'] = $hash !== '';
            $out['logo_url'] = $hash !== '' ? '/api/device.php?action=logo&v=' . substr($hash, 0, 16) : null;
            if (!isset($out['clock_epoch'])) {
                $tz = new \DateTimeZone(date_default_timezone_get() ?: 'UTC');
                $now = new \DateTimeImmutable('now', $tz);
                $out['clock_tz'] = $tz->getName();
                $out['clock_local'] = $now->format('H:i');
                $out['clock_date'] = $now->format('D j M');
                $out['clock_epoch'] = $now->getTimestamp();
                $out['clock_offset'] = $now->getOffset();
            }
            $out += (new YarboRoundCompanion($this->projectRoot))->compactExtras(
                $this->roundPrefsFor($forDevice),
                $forDevice
            );
            if ($this->roundFindActive($forDevice)) {
                $out['round_find'] = true;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $pw
     */
    private static function powerwallFlowLabel(
        array $pw,
        string $wattsKey,
        string $labelKey,
        string $positive,
        string $negative
    ): string {
        $ready = (string) ($pw[$labelKey] ?? '');
        if ($ready !== '') {
            return $ready;
        }
        if (!isset($pw[$wattsKey]) || !is_numeric($pw[$wattsKey])) {
            return '—';
        }

        return YarboPowerwall::formatFlowLabel((float) $pw[$wattsKey], $positive, $negative);
    }

    /**
     * Human status for PaperMono / Paper Colour (Mowing, Heading home, On dock…).
     *
     * @param array<string, mixed> $parsed
     */
    private static function yarboCompanionStatus(array $parsed, string $planName = ''): string
    {
        if (!empty($parsed['rain_detected'])) {
            return 'Rain';
        }
        if (!empty($parsed['planning_paused'])) {
            return 'Paused';
        }
        if (!empty($parsed['returning_to_dock'])) {
            return 'Heading home';
        }
        if ($planName === '') {
            $planStatus = is_array($parsed['plan_status'] ?? null) ? $parsed['plan_status'] : [];
            $planName = trim((string) ($planStatus['plan_name'] ?? ''));
        }
        if (!empty($parsed['plan_running'])) {
            return $planName !== '' ? 'Mowing · ' . self::clip($planName, 18) : 'Mowing';
        }
        $chg = (string) ($parsed['charging_label'] ?? 'No');
        if ($chg === 'Full') {
            return 'On dock · Full';
        }
        if ($chg === 'Yes') {
            return 'On dock · Charging';
        }
        if (($parsed['state'] ?? '') === 'active') {
            return 'Active';
        }

        return 'Idle';
    }

    /**
     * @param array<string, mixed> $ly
     */
    private function lymowCompanionState(array $ly): string
    {
        $base = strtoupper(trim((string) ($ly['work_label_base'] ?? '')));
        if ($base === '') {
            $raw = (string) ($ly['work_label'] ?? '—');
            $base = strtoupper(trim(explode('·', $raw, 2)[0]));
        }
        $friendly = match ($base) {
            'MOWING' => 'Mowing',
            'DOCKING' => 'Heading home',
            'CHARGE' => 'Charging',
            'FULL' => 'On dock · Full',
            'IDLE' => 'Idle',
            'PAUSE' => 'Paused',
            'WAIT' => 'Waiting',
            'ERROR' => 'Error',
            'REMOTE' => 'Remote',
            'UPDATE' => 'Updating',
            'STOP' => 'Stopped',
            'ESCAPE' => 'Escaping',
            default => ($base !== '' && $base !== '—')
                ? ucwords(strtolower($base))
                : '—',
        };
        $zones = '';
        $wl = (string) ($ly['work_label'] ?? '');
        if (str_contains($wl, '·')) {
            $zones = trim((string) (explode('·', $wl, 2)[1] ?? ''));
        }
        $progress = (string) ($ly['mow_progress_label'] ?? '—');
        $out = $friendly;
        if ($zones !== '') {
            $out .= ' · ' . $zones;
        } elseif ($progress !== '' && $progress !== '—' && in_array($base, ['MOWING', 'PAUSE'], true)) {
            $out .= ' ' . $progress;
        }

        return self::clip($out, 36);
    }

    /**
     * @param array<string, mixed>|null $forDevice
     * @return array<string, mixed>
     */
    private function prefsCompact(?array $forDevice): array
    {
        $store = $this->load();
        $prefs = $this->normalizePrefs($store['prefs']);
        $id = (string) ($forDevice['id'] ?? '');
        if (is_array($forDevice) && $this->deviceKind($forDevice) === self::KIND_ROUND) {
            $stored = $forDevice;
            foreach ($store['devices'] as $device) {
                if (is_array($device) && (string) ($device['id'] ?? '') === $id) {
                    $stored = $device;
                    break;
                }
            }
            $round = $this->roundPrefsFor($stored);
            $round['timer_minutes'] = (int) $round['timer_length'];
            $round['timezone'] = $prefs['timezone'];
            $prefs = $round;
        }
        $name = (string) ($forDevice['name'] ?? '');
        $web = [];
        $others = [];
        foreach ($store['devices'] as $device) {
            if (!is_array($device)) {
                continue;
            }
            $peerId = (string) ($device['id'] ?? '');
            if ($peerId === '' || $peerId === $id) {
                continue;
            }
            $kind = $this->deviceKind($device);
            $row = [
                'id' => $peerId,
                'name' => (string) ($device['name'] ?? $this->kindLabel($kind)),
                'kind' => $kind,
            ];
            if ($kind === self::KIND_WEB) {
                $web[] = $row;
            } else {
                $others[] = $row;
            }
        }
        $peers = array_merge($web, $others);
        $inbox = [];
        $tz = $this->prefsTimezone();
        foreach ($store['messages'] as $message) {
            if (!is_array($message)) {
                continue;
            }
            $row = $this->paperMessageForDevice($message, $id, $tz);
            if ($row !== null) {
                $inbox[] = $row;
            }
        }
        $inbox = $this->compactInboxForDevice($inbox);

        return $prefs + [
            'device_id' => $id,
            'device_name' => $name,
            'paper_peers' => $peers,
            'paper_messages' => $inbox,
            'radio_sync' => $this->radioSyncWord(),
        ];
    }

    /**
     * Paper Colour RGB LEDs follow the live Vestaboard: red if a shown device
     * is in error, blue if Yarbo rain is on the Note. Red always wins.
     *
     * @param array<string, mixed> $vb
     * @param array<string, mixed>|null $parsed
     * @param array<string, mixed> $ly
     * @return array{vestaboard_error: bool, vestaboard_rain: bool}
     */
    private function vestaboardLedFlags(
        YarboVestaboard $vbObj,
        array $vb,
        ?array $parsed,
        bool $online,
        bool $yarboEnabled,
        bool $lyEnabled,
        array $ly
    ): array {
        if (empty($vb['enabled']) || $vbObj->isExternalHoldActive($vb)) {
            return ['vestaboard_error' => false, 'vestaboard_rain' => false];
        }
        $live = (new YarboHub($this->projectRoot))->vestaboardLive();
        $yarboError = $yarboEnabled && $online && (
            (int) ($parsed['error_code'] ?? 0) !== 0
            || (int) ($parsed['power_fault'] ?? 0) > 0
        );
        $lymowError = $lyEnabled && YarboLymow::hasError($ly);
        $rain = $yarboEnabled && $online && !empty($parsed['rain_detected']);
        $error = false;
        $showRain = false;
        if ($live === YarboHub::LIVE_BATTERIES) {
            $error = $yarboError || $lymowError;
        } elseif ($live === YarboHub::MODULE_LYMOW) {
            $error = $lymowError;
        } elseif ($live === YarboHub::MODULE_POWERWALL) {
            $error = false;
        } else {
            $error = $yarboError;
            $showRain = $rain;
        }

        return [
            'vestaboard_error' => $error,
            'vestaboard_rain' => $showRain && !$error,
        ];
    }

    /**
     * @param array<string, mixed> $vb
     * @param array<string, mixed>|null $parsed
     * @return array<string, mixed>
     */
    private function vestaboardCompact(YarboVestaboard $vbObj, array $vb, ?array $parsed, bool $online): array
    {
        $codes = null;
        $lines = null;
        // Sticky flags flip when vestaboard_watch writes; also use the clock so
        // PaperMono does not wait up to a watcher tick after night/quiet starts.
        $nightPosted = !empty($vb['night_active']);
        $quietPosted = !empty($vb['quiet_active']);
        $night = $nightPosted || $vbObj->isNightHours();
        $quiet = !$night && ($quietPosted || $vbObj->isQuietHours());
        $hold = $vbObj->isExternalHoldActive($vb);
        // Mirror what is actually on the Note during app hold / night / quiet.
        // Do not recompose Powerwall/Yarbo live over NIGHT MODE / SLEEP WELL.
        if ($hold || $night || $quiet) {
            $onBoard = YarboVestaboard::normalizeLiveCodes($vb['board_codes'] ?? null);
            // Before the watcher posts overnight — or when it is idle and board_codes
            // are still leftover live Powerwall — prefer the composed night/quiet layout.
            $overnightBoard = is_array($onBoard) && $vbObj->codesLookLikeOvernight($onBoard);
            $mirrorBoard = $hold
                || ($night && $nightPosted && $overnightBoard)
                || ($quiet && $quietPosted && $overnightBoard);
            if ($mirrorBoard && !$this->vestaboardCodesBlank($onBoard)) {
                $codes = $onBoard;
                $lines = YarboVestaboard::linesFromCodes($onBoard);
            } elseif ($night) {
                // Secure preview until the watcher posts — do not scan UniFi here.
                $layout = $vbObj->nightLayout(false);
                $codes = YarboVestaboard::normalizeLiveCodes($layout['codes'] ?? null);
                $lines = is_array($layout['lines'] ?? null) ? array_values($layout['lines']) : null;
            } elseif ($quiet) {
                $layout = $vbObj->quietLayout();
                $codes = YarboVestaboard::normalizeLiveCodes($layout['codes'] ?? null);
                $lines = is_array($layout['lines'] ?? null) ? array_values($layout['lines']) : null;
            } elseif (!$this->vestaboardCodesBlank($onBoard)) {
                $codes = $onBoard;
                $lines = YarboVestaboard::linesFromCodes($onBoard);
            }
        }
        if ($this->vestaboardCodesBlank($codes)) {
            $layout = $vbObj->layoutForLiveModule($parsed, $online);
            $codes = YarboVestaboard::normalizeLiveCodes($layout['codes'] ?? null);
            $lines = is_array($layout['lines'] ?? null) ? array_values($layout['lines']) : null;
        }
        if ($this->vestaboardCodesBlank($codes)) {
            $codes = YarboVestaboard::normalizeLiveCodes($vb['last_live_codes'] ?? null);
            $lines = null;
        }
        if ($this->vestaboardCodesBlank($codes)) {
            $codes = YarboVestaboard::normalizeLiveCodes($vb['board_codes'] ?? null);
            $lines = null;
        }
        if ($codes === null) {
            $codes = [
                array_fill(0, 15, 0),
                array_fill(0, 15, 0),
                array_fill(0, 15, 0),
            ];
        }
        if (!is_array($lines) || count($lines) < 3) {
            $lines = YarboVestaboard::linesFromCodes($codes);
        }
        $mode = 'live';
        if ($hold) {
            $mode = 'hold';
        } elseif ($night) {
            $mode = 'night';
        } elseif ($quiet) {
            $mode = 'quiet';
        }
        // Night-open alert: sticky + flaps + inventory-only contacts (no Access kick).
        $stickyOpen = !empty($vb['night_last_open']);
        $linesOpen = false;
        if (is_array($lines)) {
            foreach ($lines as $line) {
                if (!is_string($line)) {
                    continue;
                }
                $row = strtoupper($line);
                if (str_contains($row, 'OPEN') || str_contains($row, 'DOOR') || str_contains($row, 'WINDOW')) {
                    $linesOpen = true;
                    break;
                }
            }
        }
        $invOpens = [];
        if ($night) {
            try {
                $invOpens = $vbObj->nightOpenContacts(false);
            } catch (\Throwable) {
                $invOpens = [];
            }
        }
        $invOpen = $invOpens !== [];
        $nightOpen = $night && ($stickyOpen || $linesOpen || $invOpen);

        // Inventory says open but preview/board still secure — show the open alert
        // on the tablet Note and nudge the watcher to write the physical Note.
        if ($night && $invOpen && !$linesOpen) {
            try {
                $openLayout = $vbObj->nightOpenAlertLayout($invOpens);
                $codes = YarboVestaboard::normalizeLiveCodes($openLayout['codes'] ?? null) ?? $codes;
                $lines = is_array($openLayout['lines'] ?? null)
                    ? array_values($openLayout['lines'])
                    : YarboVestaboard::linesFromCodes($codes);
            } catch (\Throwable) {
                // Keep secure preview.
            }
        }
        if ($night && $invOpen !== $stickyOpen) {
            // Nudge the existing watcher loop — do not spawn vestaboard_watch --once
            // from Funnel compact (that raced the loop and starved tablet polls).
            try {
                $vbObj->requestTickNudge();
            } catch (\Throwable) {
                // Preview still shows the open alert above.
            }
        }

        return [
            'vestaboard_codes' => $codes,
            'vestaboard_lines' => $lines,
            'vestaboard_hash' => hash('sha256', json_encode($codes)),
            'vestaboard_mode' => $mode,
            'vestaboard_night' => $night,
            'vestaboard_quiet' => $quiet,
            'vestaboard_night_open' => $nightOpen,
        ];
    }

    /**
     * @param list<list<int>>|null $codes
     */
    private function vestaboardCodesBlank(?array $codes): bool
    {
        if ($codes === null) {
            return true;
        }
        foreach ($codes as $row) {
            if (!is_array($row)) {
                continue;
            }
            foreach ($row as $n) {
                if ((int) $n !== 0) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function clockCompact(YarboVestaboard $vbObj): array
    {
        $prefs = $this->normalizePrefs($this->load()['prefs']);
        $zoneName = YarboVestaboard::normalizeTimezone((string) ($prefs['timezone'] ?? ''));
        if ($zoneName === '') {
            return [];
        }
        try {
            $tz = new \DateTimeZone($zoneName);
        } catch (\Exception $e) {
            $tz = new \DateTimeZone('UTC');
            $zoneName = 'UTC';
        }
        $now = new \DateTimeImmutable('now', $tz);

        return [
            'clock_tz' => $zoneName,
            'clock_local' => $now->format('H:i'),
            'clock_date' => $now->format('D j M'),
            'clock_epoch' => $now->getTimestamp(),
            'clock_offset' => $now->getOffset(),
        ];
    }

    private function prefsTimezone(): \DateTimeZone
    {
        $prefs = $this->normalizePrefs($this->load()['prefs']);
        $zoneName = YarboVestaboard::normalizeTimezone((string) ($prefs['timezone'] ?? ''));
        if ($zoneName === '') {
            $zoneName = 'UTC';
        }
        try {
            return new \DateTimeZone($zoneName);
        } catch (\Exception $e) {
            return new \DateTimeZone('UTC');
        }
    }

    private function formatMessageLocal(string $iso, \DateTimeZone $tz): string
    {
        $iso = trim($iso);
        if ($iso === '') {
            return '';
        }
        try {
            return (new \DateTimeImmutable($iso))->setTimezone($tz)->format('D j M H:i');
        } catch (\Exception $e) {
            return '';
        }
    }

    /**
     * @param array<string, mixed> $message
     * @return array<string, mixed>|null
     */
    private function paperMessageForDevice(array $message, string $deviceId, \DateTimeZone $tz): ?array
    {
        $from = (string) ($message['from'] ?? '');
        $to = (string) ($message['to'] ?? '*');
        $mine = $from !== '' && $from === $deviceId;
        $incoming = !$mine && ($to === '*' || $to === $deviceId);
        if (!$mine && !$incoming) {
            return null;
        }
        $reads = is_array($message['reads'] ?? null) ? $message['reads'] : [];
        $readNames = [];
        $firstReadAt = '';
        $readerHasRead = false;
        foreach ($reads as $read) {
            if (!is_array($read)) {
                continue;
            }
            $rid = (string) ($read['id'] ?? '');
            if ($rid === '' || $rid === $from) {
                continue;
            }
            if ($rid === $deviceId) {
                $readerHasRead = true;
            }
            $rname = trim((string) ($read['name'] ?? ''));
            if ($rname !== '') {
                $readNames[] = $rname;
            }
            if ($firstReadAt === '') {
                $firstReadAt = (string) ($read['at'] ?? '');
            }
        }
        $readLocal = $this->formatMessageLocal($firstReadAt, $tz);
        $readLabel = '';
        if ($mine) {
            if ($readNames === []) {
                $readLabel = 'Sent';
            } elseif ($to === '*') {
                $readLabel = 'Read by ' . implode(', ', $readNames);
            } else {
                $readLabel = $readLocal !== '' ? ('Read  ' . $readLocal) : 'Read';
            }
        }

        return [
            'id' => (string) ($message['id'] ?? ''),
            'from' => $from,
            'from_name' => (string) ($message['from_name'] ?? ''),
            'to' => $to,
            'to_name' => (string) ($message['to_name'] ?? ''),
            'text' => (string) ($message['text'] ?? ''),
            'at' => (string) ($message['at'] ?? ''),
            'at_local' => $this->formatMessageLocal((string) ($message['at'] ?? ''), $tz),
            'mine' => $mine,
            'unread' => $incoming && !$readerHasRead,
            'read' => $readNames !== [],
            'read_by' => implode(', ', $readNames),
            'read_local' => $readLocal,
            'read_label' => $readLabel,
        ];
    }

    /**
     * Keep unread notes (so an offline tablet still receives them) then fill with newest others.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function compactInboxForDevice(array $rows): array
    {
        if (count($rows) <= self::COMPACT_INBOX) {
            return array_values($rows);
        }
        $unread = [];
        $rest = [];
        foreach ($rows as $row) {
            if (!empty($row['unread'])) {
                $unread[] = $row;
            } else {
                $rest[] = $row;
            }
        }
        $unread = array_slice($unread, -self::COMPACT_INBOX);
        $need = self::COMPACT_INBOX - count($unread);
        $rest = $need > 0 ? array_slice($rest, -$need) : [];
        $keep = [];
        foreach (array_merge($unread, $rest) as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id !== '') {
                $keep[$id] = true;
            }
        }
        $out = [];
        foreach ($rows as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id !== '' && isset($keep[$id])) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $messages
     * @return list<array<string, mixed>>
     */
    private function messagesWithinTtl(array $messages, ?int $now = null): array
    {
        $now ??= time();
        $kept = [];
        foreach ($messages as $message) {
            if (!is_array($message)) {
                continue;
            }
            if ($this->messageIsExpired($message, $now)) {
                continue;
            }
            $kept[] = $message;
        }

        return $kept;
    }

    /**
     * @param array<string, mixed> $message
     */
    private function messageIsExpired(array $message, int $now): bool
    {
        $at = trim((string) ($message['at'] ?? ''));
        if ($at === '') {
            return false;
        }
        $ts = strtotime($at);

        return $ts !== false && ($now - $ts) > self::MESSAGE_TTL_S;
    }

    public function radioSyncWord(): int
    {
        $config = @include $this->projectRoot . '/config.php';
        $serial = is_array($config) ? (string) ($config['serial'] ?? '') : '';
        $hash = hexdec(substr(hash('sha256', 'yarbo-paper-lora|' . $serial), 0, 2));
        $word = $hash & 0xFF;
        if ($word === 0 || $word === 0x12 || $word === 0x34) {
            $word = 0xA5;
        }

        return $word;
    }

    /**
     * Prefs copied into USB CFG so the tablet works before it can reach the Pi.
     *
     * @return array<string, mixed>
     */
    private function usbCompanionFields(): array
    {
        $prefs = $this->publicPrefs();
        $clock = $this->clockCompact(new YarboVestaboard($this->projectRoot));
        $vb = (new YarboVestaboard($this->projectRoot))->load();
        $hub = new YarboHub($this->projectRoot);
        $out = [
            'brightness' => (int) $prefs['brightness'],
            'lock_screen' => (string) $prefs['lock_screen'],
            'unlock_page' => (string) $prefs['unlock_page'],
            'yarbo_enabled' => $hub->enabled(YarboHub::MODULE_YARBO),
            'powerwall_enabled' => $hub->enabled(YarboHub::MODULE_POWERWALL),
            'lymow_enabled' => $hub->enabled(YarboHub::MODULE_LYMOW),
            'vestaboard_enabled' => !empty($vb['enabled']),
            'vestaboard_viewer' => !empty($prefs['vestaboard_viewer']) && !empty($vb['enabled']),
            'remote_url' => (new YarboPaperRemote($this->projectRoot))->tabletOrigin(),
        ];
        if (isset($clock['clock_offset'])) {
            $out['clock_offset'] = (int) $clock['clock_offset'];
            $out['clock_tz'] = (string) ($clock['clock_tz'] ?? '');
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function usbCompanionCliArgs(): array
    {
        $fields = $this->usbCompanionFields();
        $args = [
            '--brightness',
            (string) $fields['brightness'],
            '--lock-screen',
            (string) $fields['lock_screen'],
            '--unlock-page',
            (string) $fields['unlock_page'],
            '--yarbo',
            !empty($fields['yarbo_enabled']) ? '1' : '0',
            '--powerwall',
            !empty($fields['powerwall_enabled']) ? '1' : '0',
            '--lymow',
            !empty($fields['lymow_enabled']) ? '1' : '0',
            '--vestaboard',
            !empty($fields['vestaboard_enabled']) ? '1' : '0',
            '--vestaboard-viewer',
            !empty($fields['vestaboard_viewer']) ? '1' : '0',
            '--remote-url',
            (string) ($fields['remote_url'] ?? ''),
        ];
        if (isset($fields['clock_offset'])) {
            $args[] = '--clock-offset';
            $args[] = (string) $fields['clock_offset'];
            if (($fields['clock_tz'] ?? '') !== '') {
                $args[] = '--timezone';
                $args[] = (string) $fields['clock_tz'];
            }
        }

        return $args;
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultPrefs(): array
    {
        return [
            'lock_after_s' => 60,
            'light_off_s' => 15,
            'brightness' => 80,
            'lock_screen' => 'both',
            'unlock_page' => 'home',
            'menu_labels' => self::defaultMenuLabels(),
            'menu_visible' => self::defaultMenuVisible(),
            'menu_order' => self::defaultMenuKeys(),
            'timezone' => '',
            'alert_message' => true,
            'alert_message_color' => 'cyan',
            'alert_message_flash' => false,
            'alert_message_light' => true,
            'alert_message_brightness' => 100,
            'alert_message_page' => 'mail',
            'alert_yarbo' => true,
            'alert_yarbo_color' => 'red',
            'alert_yarbo_flash' => true,
            'alert_yarbo_light' => true,
            'alert_yarbo_brightness' => 100,
            'alert_yarbo_page' => 'yarbo',
            'alert_lymow' => true,
            'alert_lymow_color' => 'red',
            'alert_lymow_flash' => true,
            'alert_lymow_light' => true,
            'alert_lymow_brightness' => 100,
            'alert_lymow_page' => 'lymow',
            'alert_powerwall' => true,
            'alert_powerwall_color' => 'red',
            'alert_powerwall_flash' => true,
            'alert_powerwall_light' => true,
            'alert_powerwall_brightness' => 100,
            'alert_powerwall_page' => 'powerwall',
            'alert_night_open' => true,
            'alert_night_open_color' => 'red',
            'alert_night_open_flash' => true,
            'alert_night_open_light' => true,
            'alert_night_open_brightness' => 100,
            'alert_night_open_page' => 'note',
            'vestaboard_viewer' => false,
        ];
    }

    /**
     * Named RGB combinations PaperMono can light (R/G/B on/off only).
     *
     * @return list<string>
     */
    public static function alertColors(): array
    {
        return ['red', 'green', 'blue', 'yellow', 'cyan', 'magenta', 'white'];
    }

    /**
     * Screens an alert can open (plus stay / lock).
     *
     * @return list<string>
     */
    public static function alertPages(): array
    {
        return [
            'none',
            'lock',
            'mail',
            'note',
            'yarbo',
            'lymow',
            'powerwall',
            'robots',
            'access',
            'house',
            'heat',
            'device',
        ];
    }

    public static function normalizeAlertColor(mixed $value, string $fallback = 'red'): string
    {
        $color = strtolower(trim((string) $value));
        if ($color === 'purple' || $color === 'violet') {
            $color = 'magenta';
        }
        if (!in_array($color, self::alertColors(), true)) {
            return $fallback;
        }

        return $color;
    }

    public static function normalizeAlertPage(mixed $value, string $fallback = 'none'): string
    {
        $page = strtolower(trim((string) $value));
        if ($page === 'radio') {
            $page = 'mail';
        }
        if ($page === 'home' || $page === 'status' || $page === 'health' || $page === 'plans') {
            $page = 'yarbo';
        }
        if ($page === 'board') {
            $page = 'note';
        }
        if (!in_array($page, self::alertPages(), true)) {
            return $fallback;
        }

        return $page;
    }

    public static function normalizeAlertBrightness(mixed $value, int $fallback = 100): int
    {
        if ($value === null || $value === '') {
            return max(0, min(100, $fallback));
        }

        return max(0, min(100, (int) $value));
    }

    /**
     * @return list<string>
     */
    public static function defaultMenuKeys(): array
    {
        return ['robots', 'note', 'powerwall', 'radio', 'device', 'house', 'heat', 'access'];
    }

    /**
     * @return array<string, string>
     */
    public static function defaultMenuLabels(): array
    {
        return [
            'robots' => 'ROBOTS',
            'note' => 'NOTE',
            'powerwall' => 'POWER',
            'radio' => 'MAIL',
            'device' => 'DEVICE',
            'house' => 'HOUSE',
            'heat' => 'HEAT',
            'access' => 'ACCESS',
        ];
    }

    /**
     * @return array<string, bool>
     */
    public static function defaultMenuVisible(): array
    {
        $out = [];
        foreach (array_keys(self::defaultMenuLabels()) as $id) {
            $out[$id] = true;
        }

        return $out;
    }

    /**
     * @return array<string, bool>
     */
    private function normalizeMenuVisible(mixed $input): array
    {
        $defaults = self::defaultMenuVisible();
        $src = is_array($input) ? $input : [];
        $out = [];
        $bool = static function (mixed $value, bool $fallback): bool {
            if ($value === null) {
                return $fallback;
            }
            if (is_bool($value)) {
                return $value;
            }
            $s = strtolower(trim((string) $value));

            return in_array($s, ['1', 'true', 'yes', 'on'], true);
        };
        if (!array_key_exists('robots', $src)) {
            $any = false;
            $saw = false;
            foreach (['robots', 'yarbo', 'lymow', 'status', 'health', 'plans'] as $id) {
                if (!array_key_exists($id, $src)) {
                    continue;
                }
                $saw = true;
                $any = $any || $bool($src[$id] ?? null, true);
            }
            if ($saw) {
                $src['robots'] = $any;
            }
        }
        foreach ($defaults as $id => $fallback) {
            $out[$id] = $bool($src[$id] ?? null, $fallback);
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private function normalizeMenuLabels(mixed $input): array
    {
        $defaults = self::defaultMenuLabels();
        $src = is_array($input) ? $input : [];
        $out = [];
        foreach ($defaults as $id => $fallback) {
            $raw = trim((string) ($src[$id] ?? ''));
            $raw = preg_replace('/\s+/u', ' ', $raw) ?? $raw;
            $raw = preg_replace('/[\x00-\x1F\x7F]/u', '', $raw) ?? $raw;
            if (function_exists('mb_substr')) {
                $raw = mb_substr($raw, 0, self::MENU_LABEL_MAX);
            } else {
                $raw = substr($raw, 0, self::MENU_LABEL_MAX);
            }
            $raw = trim($raw);
            $out[$id] = $raw !== '' ? $raw : $fallback;
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function normalizeMenuOrder(mixed $input): array
    {
        $keys = self::defaultMenuKeys();
        $allowed = array_fill_keys($keys, true);
        $out = [];
        $seen = [];
        if (is_array($input)) {
            foreach ($input as $id) {
                $id = strtolower(trim((string) $id));
                if (in_array($id, ['status', 'health', 'plans', 'yarbo', 'lymow'], true)) {
                    $id = 'robots';
                }
                if (!isset($allowed[$id]) || isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                $out[] = $id;
            }
        }
        foreach ($keys as $id) {
            if (!isset($seen[$id])) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function normalizePrefs(array $input): array
    {
        $defaults = $this->defaultPrefs();
        $lockScreen = strtolower(trim((string) ($input['lock_screen'] ?? $defaults['lock_screen'])));
        if (!in_array($lockScreen, ['logo', 'vestaboard', 'both'], true)) {
            $lockScreen = 'logo';
        }
        $unlockPage = strtolower(trim((string) ($input['unlock_page'] ?? $defaults['unlock_page'])));
        if (in_array($unlockPage, ['yarbo', 'status', 'health', 'plans', 'lymow'], true)) {
            $unlockPage = 'robots';
        }
        if (!in_array($unlockPage, [
            'home', 'robots', 'note', 'board',
            'powerwall', 'radio', 'device', 'house', 'heat', 'access',
        ], true)) {
            $unlockPage = 'home';
        }
        $timezone = YarboVestaboard::normalizeTimezone((string) ($input['timezone'] ?? $defaults['timezone']));
        $bool = static function (mixed $value, bool $fallback): bool {
            if ($value === null) {
                return $fallback;
            }
            if (is_bool($value)) {
                return $value;
            }
            $s = strtolower(trim((string) $value));

            return in_array($s, ['1', 'true', 'yes', 'on'], true);
        };

        return [
            'lock_after_s' => max(10, min(600, (int) ($input['lock_after_s'] ?? $defaults['lock_after_s']))),
            'light_off_s' => max(5, min(300, (int) ($input['light_off_s'] ?? $defaults['light_off_s']))),
            'brightness' => max(0, min(100, (int) ($input['brightness'] ?? $defaults['brightness']))),
            'lock_screen' => $lockScreen,
            'unlock_page' => $unlockPage,
            'menu_labels' => $this->normalizeMenuLabels($input['menu_labels'] ?? []),
            'menu_visible' => $this->normalizeMenuVisible($input['menu_visible'] ?? []),
            'menu_order' => $this->normalizeMenuOrder($input['menu_order'] ?? []),
            'timezone' => $timezone,
            'alert_message' => $bool($input['alert_message'] ?? null, $defaults['alert_message']),
            'alert_message_color' => self::normalizeAlertColor(
                $input['alert_message_color'] ?? null,
                (string) $defaults['alert_message_color']
            ),
            'alert_message_flash' => $bool($input['alert_message_flash'] ?? null, $defaults['alert_message_flash']),
            'alert_message_light' => $bool($input['alert_message_light'] ?? null, $defaults['alert_message_light']),
            'alert_message_brightness' => self::normalizeAlertBrightness(
                $input['alert_message_brightness'] ?? null,
                (int) $defaults['alert_message_brightness']
            ),
            'alert_message_page' => self::normalizeAlertPage(
                $input['alert_message_page'] ?? null,
                (string) $defaults['alert_message_page']
            ),
            'alert_yarbo' => $bool($input['alert_yarbo'] ?? null, $defaults['alert_yarbo']),
            'alert_yarbo_color' => self::normalizeAlertColor(
                $input['alert_yarbo_color'] ?? null,
                (string) $defaults['alert_yarbo_color']
            ),
            'alert_yarbo_flash' => $bool($input['alert_yarbo_flash'] ?? null, $defaults['alert_yarbo_flash']),
            'alert_yarbo_light' => $bool($input['alert_yarbo_light'] ?? null, $defaults['alert_yarbo_light']),
            'alert_yarbo_brightness' => self::normalizeAlertBrightness(
                $input['alert_yarbo_brightness'] ?? null,
                (int) $defaults['alert_yarbo_brightness']
            ),
            'alert_yarbo_page' => self::normalizeAlertPage(
                $input['alert_yarbo_page'] ?? null,
                (string) $defaults['alert_yarbo_page']
            ),
            'alert_lymow' => $bool($input['alert_lymow'] ?? null, $defaults['alert_lymow']),
            'alert_lymow_color' => self::normalizeAlertColor(
                $input['alert_lymow_color'] ?? null,
                (string) $defaults['alert_lymow_color']
            ),
            'alert_lymow_flash' => $bool($input['alert_lymow_flash'] ?? null, $defaults['alert_lymow_flash']),
            'alert_lymow_light' => $bool($input['alert_lymow_light'] ?? null, $defaults['alert_lymow_light']),
            'alert_lymow_brightness' => self::normalizeAlertBrightness(
                $input['alert_lymow_brightness'] ?? null,
                (int) $defaults['alert_lymow_brightness']
            ),
            'alert_lymow_page' => self::normalizeAlertPage(
                $input['alert_lymow_page'] ?? null,
                (string) $defaults['alert_lymow_page']
            ),
            'alert_powerwall' => $bool($input['alert_powerwall'] ?? null, $defaults['alert_powerwall']),
            'alert_powerwall_color' => self::normalizeAlertColor(
                $input['alert_powerwall_color'] ?? null,
                (string) $defaults['alert_powerwall_color']
            ),
            'alert_powerwall_flash' => $bool(
                $input['alert_powerwall_flash'] ?? null,
                $defaults['alert_powerwall_flash']
            ),
            'alert_powerwall_light' => $bool(
                $input['alert_powerwall_light'] ?? null,
                $defaults['alert_powerwall_light']
            ),
            'alert_powerwall_brightness' => self::normalizeAlertBrightness(
                $input['alert_powerwall_brightness'] ?? null,
                (int) $defaults['alert_powerwall_brightness']
            ),
            'alert_powerwall_page' => self::normalizeAlertPage(
                $input['alert_powerwall_page'] ?? null,
                (string) $defaults['alert_powerwall_page']
            ),
            'alert_night_open' => $bool($input['alert_night_open'] ?? null, $defaults['alert_night_open']),
            'alert_night_open_color' => self::normalizeAlertColor(
                $input['alert_night_open_color'] ?? null,
                (string) $defaults['alert_night_open_color']
            ),
            'alert_night_open_flash' => $bool(
                $input['alert_night_open_flash'] ?? null,
                $defaults['alert_night_open_flash']
            ),
            'alert_night_open_light' => $bool(
                $input['alert_night_open_light'] ?? null,
                $defaults['alert_night_open_light']
            ),
            'alert_night_open_brightness' => self::normalizeAlertBrightness(
                $input['alert_night_open_brightness'] ?? null,
                (int) $defaults['alert_night_open_brightness']
            ),
            'alert_night_open_page' => self::normalizeAlertPage(
                $input['alert_night_open_page'] ?? null,
                (string) $defaults['alert_night_open_page']
            ),
            'vestaboard_viewer' => $bool($input['vestaboard_viewer'] ?? null, $defaults['vestaboard_viewer']),
        ];
    }

    /**
     * Named work plans for PaperMono. Cached so status polling does not hit read_all_plan.
     *
     * @return array<string, mixed>
     */
    public function compactPlans(bool $forceRefresh = false, ?string $kind = null): array
    {
        $latest = $this->firmwareVersionForKind($kind);
        $cachePath = $this->projectRoot . '/data/papermono-plans.json';
        if (!$forceRefresh && is_file($cachePath)) {
            $raw = file_get_contents($cachePath);
            $cached = is_string($raw) ? json_decode($raw, true) : null;
            $at = is_array($cached) ? strtotime((string) ($cached['updated_at'] ?? '')) : false;
            if (is_array($cached) && $at !== false && (time() - $at) < self::PLANS_CACHE_TTL_S) {
                $cached['ok'] = true;
                $cached['cached'] = true;
                $cached['firmware_latest'] = $latest;

                return $cached;
            }
        }

        $fetched = $this->fetchPlans();
        $plans = [];
        foreach ($fetched['plans'] as $plan) {
            if (!is_array($plan)) {
                continue;
            }
            $id = $plan['id'] ?? null;
            $name = trim((string) ($plan['name'] ?? ''));
            if ($id === null || $name === '') {
                continue;
            }
            $plans[] = [
                'id' => is_numeric($id) ? (int) $id : (string) $id,
                'name' => self::clip($name, 28),
            ];
            if (count($plans) >= 20) {
                break;
            }
        }

        $payload = [
            'ok' => true,
            'plans' => $plans,
            'count' => count($plans),
            'responded' => (bool) ($fetched['responded'] ?? false),
            'source' => (string) ($fetched['via'] ?? 'none'),
            'note' => $this->plansNote($fetched, $plans),
            'updated_at' => gmdate('c'),
            'firmware_latest' => $latest,
        ];

        $dir = $this->projectRoot . '/data';
        if (is_dir($dir) || mkdir($dir, 0755, true)) {
            file_put_contents(
                $cachePath,
                json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
                LOCK_EX
            );
        }

        $payload['cached'] = false;

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function listSerialPorts(): array
    {
        return $this->runPython(['ports']);
    }

    /**
     * Install pyserial and esptool into the project .venv (create it if missing).
     *
     * @return array<string, mixed>
     */
    public function installUsbTools(): array
    {
        $venv = $this->ensureProjectVenv();
        if (!($venv['ok'] ?? false)) {
            return $venv;
        }

        return $this->runPython(['install_tools'], 120.0);
    }

    /**
     * Install PlatformIO if needed, then compile the selected tablet firmware.
     *
     * @return array<string, mixed>
     */
    public function buildFirmware(?string $kind, bool $force = true): array
    {
        $kind = $this->normalizeKind($kind);
        $label = $this->kindLabel($kind);
        $dataDir = $this->projectRoot . '/data';
        if (!is_dir($dataDir)) {
            @mkdir($dataDir, 0755, true);
        }
        // One compile at a time, so two builds never share the machine.
        $slot = @fopen($dataDir . '/firmware-build.flock', 'c');
        if ($slot !== false && !flock($slot, LOCK_EX | LOCK_NB)) {
            fclose($slot);

            return [
                'ok' => false,
                'kind' => $kind,
                'error' => 'Another firmware build is already running. Try again when it finishes.',
            ];
        }
        try {
            return $this->compileFirmware($kind, $label, $force);
        } finally {
            if ($slot !== false) {
                flock($slot, LOCK_UN);
                fclose($slot);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function compileFirmware(string $kind, string $label, bool $force): array
    {
        $venv = $this->ensureProjectVenv();
        if (!($venv['ok'] ?? false)) {
            return $venv;
        }
        $pio = $this->ensurePlatformio();
        if (!($pio['ok'] ?? false)) {
            return $pio;
        }
        if (!$force && !$this->firmwareNeedsBuild($kind)) {
            return [
                'ok' => true,
                'skipped' => true,
                'built' => true,
                'kind' => $kind,
                'version' => $this->firmwareVersionForKind($kind),
                'message' => $label . ' firmware is already built.',
            ] + $this->dashboard();
        }

        $dir = $this->firmwareDir($kind);
        $cmd = [$this->pioBin(), 'run', '-d', $dir];
        $env = $this->hardware($kind)['env'];
        if ($env !== null) {
            $cmd = [$this->pioBin(), 'run', '-e', $env, '-d', $dir];
        }
        $result = $this->runLimited(
            $cmd,
            $kind === self::KIND_ROUND ? 3600 : 2700,
            $label . ' firmware build',
            true
        );
        $log = (string) ($result['log'] ?? '');
        if (!($result['ok'] ?? false) || !$this->firmwareAvailable($kind) || !$this->firmwareFlashAvailable($kind)) {
            $detail = trim((string) ($result['error'] ?? ''));
            if ($detail === '') {
                $detail = 'PlatformIO did not produce a USB factory image (firmware-factory.bin).';
            }

            return [
                'ok' => false,
                'kind' => $kind,
                'error' => 'Could not build ' . $label . ' firmware. ' . $detail,
                'log' => $this->tailLog($log, 1800),
            ];
        }

        return [
            'ok' => true,
            'kind' => $kind,
            'built' => true,
            'version' => $this->firmwareVersionForKind($kind),
            'message' => $label . ' firmware ' . $this->firmwareVersionForKind($kind) . ' is built. You can flash it over USB.',
            'log' => $this->tailLog($log, 800),
        ] + $this->dashboard();
    }

    /**
     * @return array<string, mixed>
     */
    private function readAutoBuildStatus(): array
    {
        $path = $this->autoBuildStatusPath();
        if (!is_file($path)) {
            return [];
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, mixed> $status
     */
    private function writeAutoBuildStatus(array $status): void
    {
        $dir = dirname($this->autoBuildStatusPath());
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        $status['updated_at'] = gmdate('c');
        file_put_contents(
            $this->autoBuildStatusPath(),
            json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
        );
    }

    public function autoBuildRunning(): bool
    {
        $lock = $this->autoBuildLockPath();
        if (!is_file($lock)) {
            $status = $this->readAutoBuildStatus();
            $state = (string) ($status['state'] ?? '');

            return in_array($state, ['queued', 'running'], true)
                && isset($status['updated_at'])
                && is_string($status['updated_at'])
                && (time() - (int) strtotime($status['updated_at'])) < 30;
        }
        $age = time() - (int) @filemtime($lock);
        if ($age > self::AUTO_BUILD_LOCK_MAX_S) {
            @unlink($lock);

            return false;
        }
        $pid = (int) trim((string) @file_get_contents($lock));
        if ($pid > 1 && function_exists('posix_kill') && @posix_kill($pid, 0)) {
            return true;
        }
        // Lock without a live pid — treat recent locks as running (Windows / no posix).
        if ($age < 15) {
            return true;
        }
        @unlink($lock);

        return false;
    }

    private function acquireAutoBuildLock(): bool
    {
        $lock = $this->autoBuildLockPath();
        // A queued status without a lock file is the request this process answers.
        if (is_file($lock) && $this->autoBuildRunning()) {
            return false;
        }
        $dir = dirname($lock);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        $handle = @fopen($lock, 'x');
        if ($handle === false) {
            return false;
        }
        fwrite($handle, (string) getmypid() . "\n");
        fclose($handle);

        return true;
    }

    private function releaseAutoBuildLock(): void
    {
        $lock = $this->autoBuildLockPath();
        if (is_file($lock)) {
            @unlink($lock);
        }
    }

    private function pendingBuildPath(): string
    {
        return $this->projectRoot . '/data/paper-firmware-pending.json';
    }

    /**
     * @return list<array{kind: string, force: bool}>
     */
    private function readPendingBuilds(): array
    {
        $path = $this->pendingBuildPath();
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            return [];
        }
        $out = [];
        foreach ($decoded as $item) {
            if (!is_array($item) || !is_string($item['kind'] ?? null)) {
                continue;
            }
            $kind = $this->normalizeKind($item['kind']);
            if (!isset(self::HARDWARE[$kind])) {
                continue;
            }
            $out[] = ['kind' => $kind, 'force' => !empty($item['force'])];
        }

        return $out;
    }

    private function enqueuePendingBuild(string $kind, bool $force): void
    {
        $kind = $this->normalizeKind($kind);
        $items = $this->readPendingBuilds();
        foreach ($items as $item) {
            if ($item['kind'] === $kind) {
                return;
            }
        }
        $items[] = ['kind' => $kind, 'force' => $force];
        $dir = dirname($this->pendingBuildPath());
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        file_put_contents($this->pendingBuildPath(), json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    }

    /**
     * @param list<array{kind: string, force: bool}> $work
     * @param array<string, bool> $done
     * @return list<array{kind: string, force: bool}>
     */
    private function appendPendingBuilds(array $work, array $done = []): array
    {
        $pending = $this->readPendingBuilds();
        if ($pending === []) {
            return $work;
        }
        $queued = [];
        foreach ($work as $item) {
            $queued[$item['kind']] = true;
        }
        foreach ($pending as $item) {
            if (isset($done[$item['kind']]) || isset($queued[$item['kind']])) {
                continue;
            }
            $work[] = $item;
            $queued[$item['kind']] = true;
        }
        @unlink($this->pendingBuildPath());

        return $work;
    }

    /**
     * @param list<string>|null $kinds
     */
    private function spawnAutoBuildProcess(?string $forceKind = null, ?array $kinds = null): bool
    {
        $script = $this->projectRoot . '/scripts/paper_firmware_build.php';
        if (!is_file($script)) {
            return false;
        }
        $php = PHP_BINARY !== '' ? PHP_BINARY : 'php';
        $log = $this->projectRoot . '/data/paper-firmware-build.log';
        $extra = '';
        if ($forceKind !== null) {
            $extra = ' ' . escapeshellarg('--force=' . $forceKind);
        } elseif ($kinds !== null && $kinds !== []) {
            $extra = ' ' . escapeshellarg('--kinds=' . implode(',', $kinds));
        }
        $command = sprintf(
            'cd %s && %s %s --once%s >> %s 2>&1 < /dev/null &',
            escapeshellarg($this->projectRoot),
            escapeshellarg($php),
            escapeshellarg($script),
            $extra,
            escapeshellarg($log)
        );
        $descriptorSpec = [
            0 => ['pipe', 'r'],
            1 => ['file', $log, 'a'],
            2 => ['file', $log, 'a'],
        ];
        $process = @proc_open(
            ['bash', '-c', $command],
            $descriptorSpec,
            $pipes,
            $this->projectRoot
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

    public function firmwareNeedsBuild(?string $kind = null): bool
    {
        if (!$this->firmwareAvailable($kind) || !$this->firmwareFlashAvailable($kind)) {
            return true;
        }
        return $this->firmwareSourceMtime($kind) > (int) filemtime($this->firmwarePath($kind));
    }

    private function firmwareSourceMtime(?string $kind): int
    {
        $dir = $this->firmwareDir($kind);
        $latest = 0;
        foreach ([$dir . '/platformio.ini', $dir . '/src'] as $path) {
            if (is_file($path)) {
                $latest = max($latest, (int) filemtime($path));
            }
            if (!is_dir($path)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $latest = max($latest, (int) $file->getMTime());
                }
            }
        }

        return $latest;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function flash(array $input): array
    {
        $kind = $this->normalizeKind($input['kind'] ?? null);
        $port = trim((string) ($input['port'] ?? ''));
        $ssid = trim((string) ($input['wifi_ssid'] ?? ''));
        $password = (string) ($input['wifi_password'] ?? '');
        $panelUrl = rtrim(trim((string) ($input['panel_url'] ?? '')), '/');
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            $name = $this->hardware($kind)['label'];
        }
        $label = $this->hardware($kind)['label'];

        if ($port === '') {
            return ['ok' => false, 'error' => 'Select the USB serial port for the ' . $label . '.'];
        }
        if ($ssid === '') {
            return ['ok' => false, 'error' => 'Wi-Fi name (SSID) is required.'];
        }
        $panelCheck = $this->normalizeCompanionPanelUrl($panelUrl);
        if (!($panelCheck['ok'] ?? false)) {
            return $panelCheck;
        }
        $panelUrl = (string) $panelCheck['panel_url'];

        $builtNow = false;
        if ($this->firmwareNeedsBuild($kind)) {
            $build = $this->buildFirmware($kind, true);
            if (!($build['ok'] ?? false)) {
                return $build;
            }
            $builtNow = true;
        }

        $registered = $this->register(['name' => $name, 'kind' => $kind]);
        $result = $this->runPython(array_merge([
            'flash',
            '--port', $port,
            '--ssid', $ssid,
            '--password', $password,
            '--panel-url', $panelUrl,
            '--token', (string) $registered['token'],
            '--name', $name,
            '--kind', $kind,
        ], $this->usbCompanionCliArgs()), 360.0);
        $result['device'] = $registered;
        $result['built'] = $builtNow;
        if (!($result['ok'] ?? false)) {
            $this->revoke((string) $registered['id']);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function configureUsb(array $input): array
    {
        $kind = $this->normalizeKind($input['kind'] ?? null);
        $port = trim((string) ($input['port'] ?? ''));
        $ssid = trim((string) ($input['wifi_ssid'] ?? ''));
        $password = (string) ($input['wifi_password'] ?? '');
        $panelUrl = rtrim(trim((string) ($input['panel_url'] ?? '')), '/');
        $token = trim((string) ($input['token'] ?? ''));
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            $name = $this->hardware($kind)['label'];
        }

        if ($port === '' || $ssid === '' || $panelUrl === '') {
            return ['ok' => false, 'error' => 'USB port, Wi-Fi name, and panel URL are required.'];
        }
        $panelCheck = $this->normalizeCompanionPanelUrl($panelUrl);
        if (!($panelCheck['ok'] ?? false)) {
            return $panelCheck;
        }
        $panelUrl = (string) $panelCheck['panel_url'];

        if ($token === '') {
            $device = $this->register(['name' => $name, 'kind' => $kind]);
            $token = (string) $device['token'];
        } else {
            $device = $this->findByToken($token);
            if ($device === null) {
                return ['ok' => false, 'error' => 'Unknown device token. Leave it blank to create a new companion entry.'];
            }
            $device = $this->publicDevice($device, true);
        }

        $result = $this->runPython(array_merge([
            'config',
            '--port', $port,
            '--ssid', $ssid,
            '--password', $password,
            '--panel-url', $panelUrl,
            '--token', $token,
            '--name', $name,
            '--kind', $kind,
        ], $this->usbCompanionCliArgs()), 180.0);
        $result['device'] = $device;

        return $result;
    }

    /**
     * Build a laptop USB setup zip (firmware + CFG JSON + flash.py). No USB on this host.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function setupKit(array $input): array
    {
        $kind = $this->normalizeKind($input['kind'] ?? null);
        $ssid = trim((string) ($input['wifi_ssid'] ?? ''));
        $password = (string) ($input['wifi_password'] ?? '');
        $panelUrl = rtrim(trim((string) ($input['panel_url'] ?? '')), '/');
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            $name = $this->hardware($kind)['label'];
        }
        $label = $this->kindLabel($kind);

        if ($ssid === '') {
            return ['ok' => false, 'error' => 'Wi-Fi name (SSID) is required.'];
        }
        $panelCheck = $this->normalizeCompanionPanelUrl($panelUrl);
        if (!($panelCheck['ok'] ?? false)) {
            return $panelCheck;
        }
        $panelUrl = (string) $panelCheck['panel_url'];

        $builtNow = false;
        if ($this->firmwareNeedsBuild($kind)) {
            $build = $this->buildFirmware($kind, true);
            if (!($build['ok'] ?? false)) {
                return $build;
            }
            $builtNow = true;
        }

        if (!$this->firmwareAvailable($kind) || !$this->firmwareFlashAvailable($kind)) {
            return ['ok' => false, 'error' => $label . ' firmware is not built yet. Click Build firmware first.'];
        }

        $script = $this->projectRoot . '/scripts/paper_setup_kit.py';
        if (!is_file($script)) {
            return ['ok' => false, 'error' => 'scripts/paper_setup_kit.py is missing.'];
        }

        $registered = $this->register(['name' => $name, 'kind' => $kind]);
        $stamp = bin2hex(random_bytes(4));
        $kitDir = sys_get_temp_dir() . '/yarbo-paper-kit-' . $stamp;
        if (!mkdir($kitDir, 0700, true) && !is_dir($kitDir)) {
            $this->revoke((string) $registered['id']);

            return ['ok' => false, 'error' => 'Could not create a temporary folder for the setup kit.'];
        }

        $config = [
            'ssid' => $ssid,
            'password' => $password,
            'panel_url' => $panelUrl,
            'token' => (string) $registered['token'],
            'name' => $name,
            'kind' => $kind,
            'version' => $this->firmwareVersionForKind($kind),
        ] + $this->usbCompanionFields();
        $packed = $this->writeSetupKitArchive($kitDir, $kind, $config, $script);
        if (!($packed['ok'] ?? false)) {
            $this->revoke((string) $registered['id']);
            $this->removeTree($kitDir);
            if (isset($packed['zip_path']) && is_string($packed['zip_path']) && is_file($packed['zip_path'])) {
                @unlink($packed['zip_path']);
            }

            return $packed;
        }

        $this->removeTree($kitDir);

        return [
            'ok' => true,
            'zip_path' => $packed['zip_path'],
            'filename' => $packed['filename'],
            'device' => $registered,
            'built' => $builtNow,
            'kind' => $kind,
        ];
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function writeSetupKitArchive(string $kitDir, string $kind, array $config, string $script): array
    {
        $label = $this->kindLabel($kind);
        $firmwareSrc = $this->firmwareFlashPath($kind);
        $firmwareDst = $kitDir . '/firmware.bin';
        if (!@copy($firmwareSrc, $firmwareDst) || !is_file($firmwareDst)) {
            return ['ok' => false, 'error' => 'Could not copy the USB factory image into the setup kit. Click Build firmware first.'];
        }
        $configJson = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($configJson) || @file_put_contents($kitDir . '/config.json', $configJson . "\n") === false) {
            return ['ok' => false, 'error' => 'Could not write config.json for the setup kit.'];
        }
        if (!@copy($script, $kitDir . '/flash.py')) {
            return ['ok' => false, 'error' => 'Could not copy flash.py into the setup kit.'];
        }
        $readme = $this->setupKitReadme($kind, $config);
        if (@file_put_contents($kitDir . '/README.txt', $readme) === false) {
            return ['ok' => false, 'error' => 'Could not write README.txt for the setup kit.'];
        }

        $filename = $this->setupKitFilename($kind, (string) $config['name'], (string) $config['version']);
        $zipPath = $kitDir . '.zip';
        $files = [
            $kitDir . '/firmware.bin',
            $kitDir . '/config.json',
            $kitDir . '/flash.py',
            $kitDir . '/README.txt',
        ];
        $zipped = $this->writeZipArchive($zipPath, $files);
        if (!($zipped['ok'] ?? false)) {
            return $zipped + ['zip_path' => $zipPath];
        }

        return [
            'ok' => true,
            'zip_path' => $zipPath,
            'filename' => $filename,
            'kind' => $kind,
            'label' => $label,
        ];
    }

    /**
     * Panel URL for USB flash / home Wi-Fi — LAN only (not a public browser subdomain).
     *
     * @return array{ok: bool, panel_url?: string, error?: string}
     */
    private function normalizeCompanionPanelUrl(string $panelUrl): array
    {
        $panelUrl = rtrim(trim($panelUrl), '/');
        if ($panelUrl === '' || !preg_match('#^https?://#i', $panelUrl)) {
            return ['ok' => false, 'error' => 'Panel URL must start with http:// or https://'];
        }
        if (preg_match('#^https?://(localhost|127\.0\.0\.1)(:|/|$)#i', $panelUrl)) {
            return [
                'ok' => false,
                'error' => 'Panel URL must be how the tablet will reach this server at the site, not localhost.',
            ];
        }
        // Browser HTTPS :8443 is self-signed. Tablets need HTTP :8080 on the LAN.
        if (preg_match('#^https://([^/:]+):8443$#i', $panelUrl, $httpsMatch) === 1) {
            $panelUrl = 'http://' . $httpsMatch[1] . ':8080';
        }
        if (!YarboPaperRemote::panelUrlLooksLan($panelUrl)) {
            $suggest = YarboPaperRemote::suggestLanPanelUrl();

            return [
                'ok' => false,
                'error' => 'Panel URL must be this Pi on the home LAN (for example '
                    . $suggest
                    . '), not a public subdomain. Remote travel Wi-Fi uses Tailscale Funnel under Remote access — tablets cannot use a browser client-certificate hostname.',
            ];
        }

        return ['ok' => true, 'panel_url' => $panelUrl];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function setupKitReadme(string $kind, array $config): string
    {
        $label = $this->kindLabel($kind);
        $hold = $this->hardware($kind)['hold'];
        $name = (string) ($config['name'] ?? $label);
        $url = (string) ($config['panel_url'] ?? '');
        $ssid = (string) ($config['ssid'] ?? '');

        if ($kind === self::KIND_ROUND) {
            return $label . " USB setup kit\n"
                . "Device: {$name}\n"
                . "Site Wi-Fi: {$ssid}\n"
                . "Panel URL: {$url}\n"
                . "\n"
                . "This zip holds the firmware, the site Wi-Fi password, and the pairing token.\n"
                . "Keep it private. Do not email it.\n"
                . "\n"
                . "Unzip the whole folder and keep firmware.bin, config.json, flash.py, and this file together.\n"
                . "1. Plug the Round device in by USB-C.\n"
                . "2. Mac: python3 flash.py   Windows: py flash.py\n"
                . "3. If flashing cannot connect, hold BOOT while plugging in USB-C and run it again.\n"
                . "4. If it flashed but loops No CFG_OK yet: python3 flash.py --wifi-only\n"
                . "\n"
                . "Later firmware updates go over Wi-Fi from Settings → Companions.\n";
        }

        return $label . " USB setup kit\n"
            . "Tablet: {$name}\n"
            . "Site Wi-Fi: {$ssid}\n"
            . "Panel URL: {$url}\n"
            . "\n"
            . "This zip holds the firmware, the site Wi-Fi password, and the pairing token.\n"
            . "Keep it private. Do not email it.\n"
            . "\n"
            . "Unzip the whole folder (firmware.bin, config.json, flash.py, and this file must stay together).\n"
            . "\n"
            . "Mac\n"
            . "1. Install Python 3 if Terminal says python3 is missing (python.org or Homebrew).\n"
            . "2. cd into the unzipped folder, then: python3 flash.py\n"
            . "   The script creates .venv in that folder and installs esptool there.\n"
            . "   Do not use python3 -m pip install on Homebrew Python (externally-managed-environment).\n"
            . "   If you already tried that, from this folder:\n"
            . "     python3 -m venv .venv && .venv/bin/pip install esptool pyserial && .venv/bin/python flash.py\n"
            . "3. Plug the tablet in by USB-C. Hold power {$hold} for download mode (red LED blinks).\n"
            . "4. If more than one serial device: python3 flash.py --port /dev/cu.usbmodemXXXX\n"
            . "   Use the usbmodem port for the tablet — not a Bluetooth speaker (cu.JBL…).\n"
            . "   List ports: python3 flash.py --list-ports\n"
            . "5. If it flashed but loops No CFG_OK yet: leave USB in on the setup screen\n"
            . "   (do not hold power) and run: python3 flash.py --wifi-only\n"
            . "\n"
            . "Windows\n"
            . "1. Install Python from python.org and tick Add python.exe to PATH.\n"
            . "2. In the unzipped folder: py flash.py\n"
            . "   That also creates .venv and installs esptool. Or: py flash.py --port COM3\n"
            . "3. If no COM port appears, install Espressif USB JTAG/serial (ESP32-S3 native USB).\n"
            . "4. Plug USB-C, hold power {$hold} for download mode.\n"
            . "5. If it flashed but loops No CFG_OK yet: py flash.py --wifi-only\n"
            . "\n"
            . "Keep USB in until the setup screen clears, then ship the tablet to the site 2.4 GHz Wi-Fi.\n"
            . "Later firmware updates go over Wi-Fi from the panel (Settings → paired device Update).\n";
    }

    private function setupKitFilename(string $kind, string $name, string $version): string
    {
        $prefix = $this->isHardwareKind($kind) ? $kind : self::KIND_MONO;
        $slug = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $name));
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = $prefix;
        }
        $ver = strtolower((string) preg_replace('/[^a-zA-Z0-9._-]+/', '-', $version));
        $ver = trim($ver, '-');
        if ($ver === '') {
            $ver = 'kit';
        }

        return $prefix . '-setup-' . $slug . '-' . $ver . '.zip';
    }

    /**
     * @param list<string> $files
     * @return array<string, mixed>
     */
    private function writeZipArchive(string $zipPath, array $files): array
    {
        if (is_file($zipPath)) {
            @unlink($zipPath);
        }
        if (class_exists('ZipArchive')) {
            $zip = new \ZipArchive();
            if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                return ['ok' => false, 'error' => 'Could not create the setup kit zip.'];
            }
            foreach ($files as $path) {
                if (!is_file($path) || !$zip->addFile($path, basename($path))) {
                    $zip->close();
                    @unlink($zipPath);

                    return ['ok' => false, 'error' => 'Could not add ' . basename($path) . ' to the setup kit.'];
                }
            }
            if ($zip->close() !== true || !is_file($zipPath) || filesize($zipPath) < 1024) {
                @unlink($zipPath);

                return ['ok' => false, 'error' => 'Setup kit zip is empty.'];
            }

            return ['ok' => true];
        }

        $python = $this->pythonBin();
        $code = 'import os,sys,zipfile; z=sys.argv[1]; a=zipfile.ZipFile(z,"w",compression=zipfile.ZIP_DEFLATED);'
            . ' [a.write(p, os.path.basename(p)) for p in sys.argv[2:]]; a.close()';
        $cmd = array_merge([$python, '-c', $code, $zipPath], $files);
        $escaped = implode(' ', array_map('escapeshellarg', $cmd));
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($escaped, $spec, $pipes, $this->projectRoot);
        if (!is_resource($proc)) {
            return ['ok' => false, 'error' => 'Could not start Python to zip the setup kit. Install php-zip.'];
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);
        if ($exit !== 0 || !is_file($zipPath) || filesize($zipPath) < 1024) {
            @unlink($zipPath);
            $detail = trim((string) ((is_string($stderr) && $stderr !== '') ? $stderr : $stdout));

            return [
                'ok' => false,
                'error' => 'Could not zip the setup kit. Install php-zip, or Python 3.'
                    . ($detail !== '' ? ' ' . $detail : ''),
            ];
        }

        return ['ok' => true];
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            @rmdir($dir);

            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    /**
     * @param list<string> $args
     * @return array<string, mixed>
     */
    private function runPython(array $args, float $timeout = 20.0): array
    {
        $script = $this->projectRoot . '/scripts/papermono_flash.py';
        if (!is_file($script)) {
            return ['ok' => false, 'error' => 'scripts/papermono_flash.py is missing.'];
        }

        $cmd = array_merge([$this->pythonBin(), $script], $args);
        $escaped = implode(' ', array_map('escapeshellarg', $cmd));
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($escaped, $spec, $pipes, $this->projectRoot, [
            'PAPERMONO_ROOT' => $this->projectRoot,
        ]);
        if (!is_resource($proc)) {
            return ['ok' => false, 'error' => 'Could not start the PaperMono flash helper.'];
        }
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], (int) ceil($timeout));
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        $decoded = json_decode((string) $stdout, true);
        if (!is_array($decoded)) {
            $decoded = $this->decodeLastJsonObject((string) $stdout);
        }
        if (!is_array($decoded)) {
            $decoded = $this->decodeLastJsonObject((string) $stderr);
        }
        if (is_array($decoded)) {
            if (is_string($stderr) && trim($stderr) !== '') {
                $decoded['log'] = trim($stderr);
            }

            return $decoded;
        }

        return [
            'ok' => false,
            'error' => 'Flash helper failed (exit ' . $code . '). '
                . trim((string) ((is_string($stderr) && $stderr !== '') ? $stderr : $stdout)),
        ];
    }

    private function decodeLastJsonObject(string $text): ?array
    {
        $lines = preg_split("/\r\n|\n|\r/", $text) ?: [];
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $line = trim($lines[$i]);
            if ($line === '' || !str_starts_with($line, '{')) {
                continue;
            }
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function ensureProjectVenv(): array
    {
        $venvPython = $this->projectRoot . '/.venv/bin/python';
        if (is_file($venvPython)) {
            return ['ok' => true];
        }

        $cmd = implode(' ', array_map('escapeshellarg', [
            'python3',
            '-m',
            'venv',
            $this->projectRoot . '/.venv',
        ]));
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($cmd, $spec, $pipes, $this->projectRoot);
        if (!is_resource($proc)) {
            return ['ok' => false, 'error' => 'Could not create a Python virtualenv for USB tools.'];
        }
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], 60);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        if ($code !== 0 || !is_file($venvPython)) {
            $detail = trim((string) ((is_string($stderr) && $stderr !== '') ? $stderr : $stdout));

            return [
                'ok' => false,
                'error' => 'Could not create .venv. Install Python 3 venv support, then try again.'
                    . ($detail !== '' ? ' ' . $detail : ''),
            ];
        }

        return ['ok' => true];
    }

    private function pythonBin(): string
    {
        $venv = $this->projectRoot . '/.venv/bin/python';
        if (is_file($venv)) {
            return $venv;
        }

        return 'python3';
    }

    public function firmwareDir(?string $kind = null): string
    {
        return $this->projectRoot . '/' . $this->hardware($kind)['dir'];
    }

    private function pioBin(): string
    {
        $venv = $this->projectRoot . '/.venv/bin/pio';
        if (is_file($venv)) {
            return $venv;
        }

        return 'pio';
    }

    /**
     * @return array<string, mixed>
     */
    private function ensurePlatformio(): array
    {
        if (is_file($this->projectRoot . '/.venv/bin/pio')) {
            return ['ok' => true];
        }
        $result = $this->runLimited(
            [$this->pythonBin(), '-m', 'pip', 'install', '--disable-pip-version-check', 'platformio'],
            600,
            'PlatformIO install',
            false
        );
        if (!($result['ok'] ?? false) || !is_file($this->projectRoot . '/.venv/bin/pio')) {
            return [
                'ok' => false,
                'error' => 'Could not install PlatformIO into this panel’s Python environment. '
                    . trim((string) ($result['error'] ?? 'pip install platformio failed.')),
                'log' => $this->tailLog((string) ($result['log'] ?? ''), 1200),
            ];
        }

        return ['ok' => true];
    }

    /**
     * @return array<string, string>
     */
    private function pioEnv(): array
    {
        $path = $this->projectRoot . '/.venv/bin';
        $existing = (string) getenv('PATH');
        if ($existing === '') {
            $existing = '/usr/local/bin:/usr/bin:/bin';
        }
        $path .= PATH_SEPARATOR . $existing;
        $home = getenv('HOME');
        if (!is_string($home) || $home === '') {
            $home = $this->projectRoot;
        }

        return [
            'HOME' => $home,
            'PATH' => $path,
            'PLATFORMIO_CORE_DIR' => $this->projectRoot . '/.pio-core',
            'PLATFORMIO_NO_ANALYTICS' => '1',
        ];
    }

    /**
     * Run a build step under scripts/headroom.py so the house keeps spare CPU and RAM.
     *
     * @param list<string> $cmd
     * @return array<string, mixed>
     */
    private function runLimited(array $cmd, int $timeout, string $label, bool $pioJobs): array
    {
        $headroom = new YarboHeadroom($this->projectRoot);
        if (!is_file($headroom->scriptPath())) {
            return $this->runProcess($cmd, (float) $timeout, $this->pioEnv());
        }
        $wrapped = $headroom->wrapBuild($this->pythonBin(), $cmd, $label, $timeout, $pioJobs);
        $result = $this->runProcess($wrapped, $timeout * 3.0 + 300.0, $this->pioEnv());
        $code = (int) ($result['code'] ?? 0);
        if ($code === YarboHeadroom::EXIT_TIMEOUT) {
            $result['error'] = 'Timed out after ' . $timeout . 's.';
        } elseif ($code === YarboHeadroom::EXIT_MEMORY) {
            $result['error'] = 'Stopped to keep RAM free for the house. It will try again later.';
        }

        return $result;
    }

    /**
     * @param list<string> $cmd
     * @param array<string, string> $env
     * @return array<string, mixed>
     */
    private function runProcess(array $cmd, float $timeout, array $env = []): array
    {
        $escaped = 'exec ' . implode(' ', array_map('escapeshellarg', $cmd));
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $fullEnv = $env + $_ENV;
        $proc = proc_open($escaped, $spec, $pipes, $this->projectRoot, $fullEnv !== [] ? $fullEnv : null);
        if (!is_resource($proc)) {
            return ['ok' => false, 'error' => 'Could not start ' . ($cmd[0] ?? 'command') . '.'];
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        $deadline = microtime(true) + $timeout;
        $timedOut = false;
        $exitCode = null;
        while (true) {
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);
            if (strlen($stdout) > 262144) {
                $stdout = substr($stdout, -131072);
            }
            if (strlen($stderr) > 262144) {
                $stderr = substr($stderr, -131072);
            }
            $status = proc_get_status($proc);
            if (empty($status['running'])) {
                $exitCode = (int) ($status['exitcode'] ?? -1);
                break;
            }
            if (microtime(true) > $deadline) {
                $timedOut = true;
                proc_terminate($proc, 15);
                for ($i = 0; $i < 40 && !empty(proc_get_status($proc)['running']); $i++) {
                    usleep(200000);
                }
                proc_terminate($proc, 9);
                break;
            }
            usleep(150000);
        }
        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($exitCode !== null && $exitCode >= 0) {
            $code = $exitCode;
        }
        $log = trim($stdout . "\n" . $stderr);
        if ($timedOut) {
            return [
                'ok' => false,
                'error' => 'Timed out after ' . (int) $timeout . 's.',
                'log' => $log,
            ];
        }
        if ($code !== 0) {
            return [
                'ok' => false,
                'error' => 'Command failed (exit ' . $code . ').',
                'code' => $code,
                'log' => $log,
            ];
        }

        return ['ok' => true, 'log' => $log];
    }

    private function tailLog(string $log, int $limit = 1200): string
    {
        $log = trim($log);
        if (strlen($log) <= $limit) {
            return $log;
        }

        return substr($log, -$limit);
    }

    public function normalizeKind(mixed $kind): string
    {
        $value = strtolower(str_replace([' ', '_', '-'], '', (string) $kind));
        if (in_array($value, ['papercolor', 'papercolour', 'color', 'colour'], true)) {
            return self::KIND_COLOR;
        }
        if (in_array($value, ['round', 'amoled', 'roundamoled'], true)) {
            return self::KIND_ROUND;
        }
        if (in_array($value, ['web', 'desktop', 'browser', 'panel'], true)) {
            return self::KIND_WEB;
        }

        return self::KIND_MONO;
    }

    public function kindLabel(string $kind): string
    {
        $kind = $this->normalizeKind($kind);
        if ($kind === self::KIND_WEB) {
            return 'Desktop';
        }

        return $this->hardware($kind)['label'];
    }

    public function firmwareVersionForKind(?string $kind): string
    {
        if ($this->normalizeKind($kind) === self::KIND_WEB) {
            return '';
        }

        return $this->hardware($kind)['version'];
    }

    /**
     * @param array<string, mixed> $device
     */
    public function deviceKind(array $device): string
    {
        $id = (string) ($device['id'] ?? '');
        $raw = strtolower(trim((string) ($device['kind'] ?? '')));
        if ($id === self::WEB_CLIENT_ID || in_array($raw, ['web', 'desktop', 'browser', 'panel'], true)) {
            return self::KIND_WEB;
        }
        $inferred = $this->kindFromFirmware((string) ($device['fw_reported'] ?? ''));
        if ($inferred !== null) {
            return $inferred;
        }
        if (isset($device['kind']) && (string) $device['kind'] !== '') {
            return $this->normalizeKind($device['kind']);
        }

        return self::KIND_MONO;
    }

    private function kindFromFirmware(string $fw): ?string
    {
        $fw = strtolower($fw);
        if ($fw === '') {
            return null;
        }
        if (str_contains($fw, 'round')) {
            return self::KIND_ROUND;
        }
        if (str_contains($fw, 'color') || str_contains($fw, 'colour')) {
            return self::KIND_COLOR;
        }
        if (str_contains($fw, 'beta') || str_starts_with($fw, '0.1')) {
            return self::KIND_MONO;
        }

        return null;
    }

    public function storeBakPath(): string
    {
        return $this->storePath() . '.bak';
    }

    /**
     * @return array{devices: list<array<string, mixed>>, prefs: array<string, mixed>, messages: list<array<string, mixed>>}
     */
    private function load(): array
    {
        $empty = [
            'devices' => [],
            'prefs' => $this->defaultPrefs(),
            'messages' => [],
        ];
        $path = $this->storePath();
        $decoded = $this->decodeStoreFile($path);
        if ($decoded === null && is_file($path)) {
            // Torn concurrent write used to decode as null → empty devices, then
            // ensureWebClient saved over the pairing file and wiped every tablet.
            $raw = (string) @file_get_contents($path);
            if (trim($raw) !== '') {
                @file_put_contents($path . '.corrupt', $raw);
            }
            $bak = $this->decodeStoreFile($this->storeBakPath());
            if ($bak !== null && $this->hardwareTabletCount($bak) > 0) {
                $restored = $this->ensureWebClient($bak, false);
                $this->save($restored);

                return $restored;
            }

            // Keep the damaged file on disk until a real register/flash write;
            // never persist an empty pairing list over it.
            return $this->ensureWebClient($empty, false);
        }
        if ($decoded === null) {
            $fresh = $this->ensureWebClient($empty, false);
            $this->save($fresh);

            return $fresh;
        }
        if ($this->hardwareTabletCount($decoded) === 0) {
            $bak = $this->decodeStoreFile($this->storeBakPath());
            if ($bak !== null && $this->hardwareTabletCount($bak) > 0) {
                $restored = $this->ensureWebClient($bak, false);
                $this->save($restored);

                return $restored;
            }
        }
        $messages = is_array($decoded['messages'] ?? null) ? $decoded['messages'] : [];
        $kept = $this->messagesWithinTtl($messages);
        $hadWeb = false;
        foreach ($decoded['devices'] as $device) {
            if (is_array($device) && $this->deviceKind($device) === self::KIND_WEB) {
                $hadWeb = true;
                break;
            }
        }
        $store = $this->ensureWebClient([
            'devices' => array_values($decoded['devices']),
            'prefs' => $this->normalizePrefs(is_array($decoded['prefs'] ?? null) ? $decoded['prefs'] : []),
            'messages' => $kept,
        ], false);
        if (!$hadWeb || count($kept) !== count($messages)) {
            $this->save($store);
        }

        return $store;
    }

    /**
     * @return array{devices: list<array<string, mixed>>, prefs: array<string, mixed>, messages: list<array<string, mixed>>}|null
     */
    private function decodeStoreFile(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded) || !isset($decoded['devices']) || !is_array($decoded['devices'])) {
            return null;
        }
        $messages = [];
        if (isset($decoded['messages']) && is_array($decoded['messages'])) {
            foreach ($decoded['messages'] as $message) {
                if (is_array($message)) {
                    $messages[] = $message;
                }
            }
        }

        return [
            'devices' => array_values($decoded['devices']),
            'prefs' => $this->normalizePrefs(is_array($decoded['prefs'] ?? null) ? $decoded['prefs'] : []),
            'messages' => $messages,
        ];
    }

    /**
     * @param array{devices: list<array<string, mixed>>, prefs?: array<string, mixed>, messages?: list<array<string, mixed>>} $store
     */
    private function hardwareTabletCount(array $store): int
    {
        $n = 0;
        foreach ($store['devices'] ?? [] as $device) {
            if (is_array($device) && $this->isHardwareKind($this->deviceKind($device))) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * @param array{devices: list<array<string, mixed>>, prefs: array<string, mixed>, messages: list<array<string, mixed>>} $store
     * @return array{devices: list<array<string, mixed>>, prefs: array<string, mixed>, messages: list<array<string, mixed>>}
     */
    private function ensureWebClient(array $store, bool $persist = true): array
    {
        foreach ($store['devices'] as $device) {
            if (is_array($device) && $this->deviceKind($device) === self::KIND_WEB) {
                return $store;
            }
        }
        $store['devices'][] = [
            'id' => self::WEB_CLIENT_ID,
            'name' => 'Desktop',
            'kind' => self::KIND_WEB,
            'token' => '',
            'created_at' => gmdate('c'),
            'last_seen_at' => gmdate('c'),
        ];
        if ($persist) {
            $this->save($store);
        }

        return $store;
    }

    /**
     * @param array{devices: list<array<string, mixed>>} $store
     */
    private function save(array $store): void
    {
        $dir = dirname($this->storePath());
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        $store['messages'] = $this->messagesWithinTtl(is_array($store['messages'] ?? null) ? $store['messages'] : []);
        $json = json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return;
        }
        $path = $this->storePath();
        // Atomic replace — readers must never see a half-written pairing file
        // (that decoded as null and wiped every PaperMono / Paper Colour row).
        $tmp = $path . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(2));
        if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            @unlink($tmp);

            return;
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            if (@file_put_contents($path, $json . "\n", LOCK_EX) === false) {
                return;
            }
        }
        // Last known-good snapshot for recovery (same generation as main).
        if ($this->hardwareTabletCount($store) > 0) {
            @copy($path, $this->storeBakPath());
        }
    }

    /**
     * @param array<string, mixed> $device
     * @return array<string, mixed>
     */
    private function publicDevice(array $device, bool $includeToken = false): array
    {
        $kind = $this->deviceKind($device);
        if ($kind === self::KIND_WEB) {
            $row = [
                'id' => (string) ($device['id'] ?? self::WEB_CLIENT_ID),
                'name' => (string) ($device['name'] ?? 'Desktop'),
                'kind' => self::KIND_WEB,
                'kind_label' => $this->kindLabel(self::KIND_WEB),
                'created_at' => $device['created_at'] ?? null,
                'last_seen_at' => $device['last_seen_at'] ?? null,
                'last_seen_label' => $this->formatLastSeen(isset($device['last_seen_at']) ? (string) $device['last_seen_at'] : null),
                'last_via' => '',
                'remote' => false,
                'presence_label' => 'Online — this computer',
                'fw_reported' => null,
                'firmware_latest' => '',
                'firmware_built' => false,
                'online' => true,
                'ota_pending' => false,
                'ota_available' => false,
            ];
            if ($includeToken) {
                $row['token'] = '';
            }

            return $row;
        }
        $battery = self::parseBatteryLevel($device['battery_level'] ?? null);
        $charging = self::parseChargingFlag($device['is_charging'] ?? null) ?? false;
        $hasPower = $battery !== null || !empty($device['battery_updated_at']);
        $row = [
            'id' => (string) ($device['id'] ?? ''),
            'name' => (string) ($device['name'] ?? $this->kindLabel($kind)),
            'kind' => $kind,
            'kind_label' => $this->kindLabel($kind),
            'created_at' => $device['created_at'] ?? null,
            'last_seen_at' => $device['last_seen_at'] ?? null,
            'last_seen_label' => $this->formatLastSeen(isset($device['last_seen_at']) ? (string) $device['last_seen_at'] : null),
            'last_via' => (string) ($device['last_via'] ?? ''),
            'last_net' => (string) ($device['last_net'] ?? ''),
            'remote' => $this->deviceIsRemote($device),
            'presence_label' => $this->presenceLabel($device),
            'fw_reported' => $device['fw_reported'] ?? null,
            'firmware_latest' => $this->firmwareVersionForKind($kind),
            'firmware_built' => $this->firmwareAvailable($kind),
            'online' => $this->deviceIsOnline($device),
            'ota_pending' => $this->otaPendingActive($device),
            'ota_available' => $this->firmwareReadyForOta($kind)
                && (string) ($device['fw_reported'] ?? '') !== $this->firmwareVersionForKind($kind),
            'ota_charge_ok' => self::otaChargeOk($battery, $charging),
            'battery_level' => $battery,
            'is_charging' => $charging,
            'battery_updated_at' => $device['battery_updated_at'] ?? null,
            'battery_label' => $battery !== null ? $battery . '%' : '—',
            'charging_label' => !$hasPower ? '—' : ($charging ? 'Charging' : 'Not charging'),
        ];
        if ($kind === self::KIND_ROUND) {
            $row['round_prefs'] = $this->roundPrefsFor($device);
            $row['find_pending'] = $this->roundFindActive($device);
            $row['night_hours'] = $this->roundNightHours($device);
        }
        if ($includeToken) {
            $row['token'] = (string) ($device['token'] ?? '');
        }

        return $row;
    }

    /**
     * @return array{plans: list<array<string, mixed>>, responded: bool, via: string, error?: string}
     */
    private function fetchPlans(): array
    {
        $empty = ['plans' => [], 'responded' => false, 'via' => 'none'];
        $config = @include $this->projectRoot . '/config.php';
        if (!is_array($config)) {
            return $empty;
        }
        $serial = (string) ($config['serial'] ?? '');
        $cloudSettings = new YarboCloudSettings($this->projectRoot . '/data');
        $cloudConfig = $cloudSettings->load();
        $cloud = new YarboCloud($cloudSettings, $this->projectRoot);

        // Cloud first: PaperMono must not open a competing MQTT session while the agent runs.
        if ($cloudConfig['enabled']) {
            $cloudResult = $this->fetchPlansCloud($cloud, $serial);
            if ($cloudResult['responded'] && $cloudResult['plans'] !== []) {
                return $cloudResult;
            }
        }

        try {
            $client = new YarboMqtt(
                (string) ($config['broker_host'] ?? ''),
                (int) ($config['broker_port'] ?? 1883),
                $serial,
            );
            $client->connect();
            $response = $client->requestDataFeedback('read_all_plan', [], 8.0, false);
            $client->disconnect();
            $local = [
                'plans' => YarboPlans::parseList($response),
                'responded' => $response !== null,
                'via' => 'local',
            ];
            if ($local['responded'] && $local['plans'] !== []) {
                return $local;
            }
            if ($cloudConfig['enabled']) {
                $cloudResult = $this->fetchPlansCloud($cloud, $serial);
                if ($cloudResult['responded'] && $cloudResult['plans'] !== []) {
                    return $cloudResult;
                }
            }

            return $local;
        } catch (\Throwable) {
            if ($cloudConfig['enabled']) {
                return $this->fetchPlansCloud($cloud, $serial);
            }

            return $empty;
        }
    }

    /**
     * @return array{plans: list<array<string, mixed>>, responded: bool, via: string, error?: string}
     */
    private function fetchPlansCloud(YarboCloud $cloud, string $serial): array
    {
        $response = $cloud->fetch('read_all_plan', $serial, 15.0);
        if ($response === null) {
            return ['plans' => [], 'responded' => false, 'via' => 'cloud', 'error' => 'Cloud not configured'];
        }
        if (($response['ok'] ?? true) === false) {
            return [
                'plans' => [],
                'responded' => false,
                'via' => 'cloud',
                'error' => (string) ($response['error'] ?? 'Cloud read failed'),
            ];
        }
        $envelope = is_array($response['data'] ?? null) ? $response['data'] : $response;

        return [
            'plans' => YarboPlans::parseList($envelope),
            'responded' => $envelope !== null,
            'via' => 'cloud',
        ];
    }

    /**
     * @param array{plans?: list<mixed>, responded?: bool, via?: string, error?: string} $fetched
     * @param list<array<string, mixed>> $plans
     */
    private function plansNote(array $fetched, array $plans): string
    {
        if ($plans !== []) {
            return '';
        }
        if (isset($fetched['error']) && is_string($fetched['error']) && $fetched['error'] !== '') {
            return self::clip($fetched['error'], 48);
        }
        if (!($fetched['responded'] ?? false)) {
            return 'No plans — wake the robot or try again';
        }

        return 'Robot returned no saved plans';
    }

    /**
     * @param array<string, mixed> $parsed
     */
    private static function formatRainLabel(array $parsed): string
    {
        $reading = $parsed['rain_sensor_data'] ?? null;
        $detected = (bool) ($parsed['rain_detected'] ?? false);
        $num = is_numeric($reading) ? (string) (0 + $reading) : null;
        if ($detected) {
            return $num !== null ? 'Wet ' . $num : 'Wet';
        }
        if ($num !== null) {
            return 'Dry ' . $num;
        }

        return '—';
    }

    /**
     * @param array<string, mixed> $wifi
     */
    private static function formatWifiNetwork(array $wifi): string
    {
        if (!($wifi['available'] ?? false)) {
            return '—';
        }
        $name = (string) ($wifi['network_name'] ?? 'Unknown');

        return self::clip($name, 28);
    }

    /**
     * @param array<string, mixed> $wifi
     */
    private static function formatWifiSignal(array $wifi): string
    {
        if (!($wifi['available'] ?? false) || !isset($wifi['signal_percent'])) {
            return '—';
        }
        $pct = (int) $wifi['signal_percent'];
        $label = (string) ($wifi['signal_label'] ?? '');

        return self::clip($label !== '' ? $pct . '% (' . $label . ')' : $pct . '%', 28);
    }

    /**
     * @param array<string, mixed> $wifi
     */
    private static function formatWifiSecurity(array $wifi): string
    {
        if (!($wifi['available'] ?? false)) {
            return '—';
        }
        $security = trim((string) ($wifi['security'] ?? ''));

        return $security !== '' ? self::clip($security, 28) : '—';
    }

    /**
     * @param array<string, mixed> $diag
     */
    private static function formatBatteryTemp(array $diag): string
    {
        $temp = $diag['temperature_c'] ?? null;
        if (!is_numeric($temp)) {
            return '—';
        }
        $cells = is_array($diag['cells'] ?? null) ? $diag['cells'] : [];
        $n = 0;
        foreach ($cells as $cell) {
            if (is_array($cell) && isset($cell['temperature_c']) && is_numeric($cell['temperature_c'])) {
                $n++;
            }
        }
        $label = number_format((float) $temp, 1) . '°C';
        if ($n > 0) {
            $label .= ' · ' . $n . ' cells';
        }

        return self::clip($label, 28);
    }

    /**
     * @param array<string, mixed> $diag
     */
    private static function formatWirelessCharge(array $diag): string
    {
        $volts = $diag['wireless_charge_voltage'] ?? null;
        $amps = $diag['wireless_charge_current'] ?? null;
        if (!is_numeric($volts) && !is_numeric($amps)) {
            return '—';
        }
        if (is_numeric($volts) && is_numeric($amps)) {
            return number_format((float) $volts, 2) . 'V / ' . number_format((float) $amps, 2) . 'A';
        }
        if (is_numeric($volts)) {
            return number_format((float) $volts, 2) . 'V';
        }

        return number_format((float) $amps, 2) . 'A';
    }

    /**
     * @param array<string, mixed> $rtk
     */
    private static function formatRtkStatus(array $rtk): string
    {
        $status = $rtk['rtk_status'] ?? null;
        $fix = $rtk['fix_quality'] ?? null;
        if ($status === null && $fix === null) {
            return '—';
        }
        $label = $status !== null ? (string) $status : '';
        if ($fix !== null) {
            $label = trim($label . ' (fix ' . $fix . ')');
        }

        return self::clip($label !== '' ? $label : '—', 28);
    }

    private static function formatRoutePriority(mixed $value): string
    {
        if (!is_array($value)) {
            return '—';
        }
        $names = ['hg0' => 'HaLow', 'wlan0' => 'WiFi', 'wwan0' => '4G'];
        $best = null;
        $bestPri = null;
        foreach ($value as $iface => $priority) {
            if (!is_numeric($priority)) {
                continue;
            }
            $pri = (float) $priority;
            if ($pri < 0) {
                continue;
            }
            if ($bestPri === null || $pri < $bestPri) {
                $bestPri = $pri;
                $best = $names[(string) $iface] ?? (string) $iface;
            }
        }

        return $best !== null ? self::clip($best, 28) : '—';
    }

    /**
     * @param array<string, mixed> $parsed
     */
    private static function formatRainSensor(array $parsed): string
    {
        $fields = is_array($parsed['rain_fields'] ?? null) ? $parsed['rain_fields'] : [];
        if ($fields !== []) {
            $parts = [];
            foreach ($fields as $key => $val) {
                $parts[] = $key . '=' . $val;
            }

            return self::clip(implode(', ', $parts), 28);
        }
        $reading = $parsed['rain_sensor_data'] ?? null;

        return is_numeric($reading) ? (string) (0 + $reading) : '—';
    }

    private static function formatNetModule(mixed $value): string
    {
        if (!is_array($value)) {
            return '—';
        }
        $statusRaw = isset($value['lte_status']) && is_numeric($value['lte_status'])
            ? (int) $value['lte_status']
            : null;
        $label = $statusRaw === 1 ? 'LTE connected' : ($statusRaw === 0 ? 'LTE down' : 'LTE unknown');

        return self::clip($label, 28);
    }

    private static function clip(string $value, int $max): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (strlen($value) <= $max) {
            return $value;
        }

        return rtrim(substr($value, 0, $max - 1)) . '...';
    }
}

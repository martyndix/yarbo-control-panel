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

    public function matterStatusPath(): string
    {
        return $this->projectRoot . '/data/homebridge-matter.json';
    }

    public function linkMatterFlagPath(): string
    {
        return $this->projectRoot . '/data/homebridge-link-matter.flag';
    }

    public function packageStatusPath(): string
    {
        return $this->projectRoot . '/data/homebridge-package.json';
    }

    public function monitorCachePath(): string
    {
        return $this->projectRoot . '/data/homebridge-monitor.json';
    }

    public function settingsPath(): string
    {
        return $this->projectRoot . '/data/homebridge-settings.json';
    }

    public function port(): int
    {
        $env = trim((string) (getenv('YARBO_HOMEBRIDGE_PORT') ?: ''));
        if ($env !== '' && ctype_digit($env)) {
            return max(1, min(65535, (int) $env));
        }

        return self::PORT;
    }

    /**
     * Optional Config UI URL override (empty = same host + port).
     */
    public function uiUrl(): string
    {
        $path = $this->settingsPath();
        if (!is_file($path)) {
            return '';
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            return '';
        }

        return $this->normalizeUiUrl((string) ($decoded['ui_url'] ?? ''));
    }

    /**
     * @return array{ok: bool, ui_url?: string, error?: string, homebridge?: array<string, mixed>}
     */
    public function saveUiUrl(string $raw): array
    {
        $normalized = $this->normalizeUiUrl($raw);
        if ($raw !== '' && trim($raw) !== '' && $normalized === '') {
            return ['ok' => false, 'error' => 'Enter a full http(s) URL, or leave blank for this host on port ' . $this->port() . '.'];
        }
        $dataDir = $this->projectRoot . '/data';
        if (!is_dir($dataDir) && !mkdir($dataDir, 0775, true) && !is_dir($dataDir)) {
            return ['ok' => false, 'error' => 'Could not create data directory'];
        }
        $payload = [
            'ui_url' => $normalized,
            'updated_at' => gmdate('c'),
        ];
        if (@file_put_contents($this->settingsPath(), json_encode($payload, JSON_UNESCAPED_SLASHES) . "\n") === false) {
            return ['ok' => false, 'error' => 'Could not save Homebridge URL'];
        }
        $status = $this->status();

        return [
            'ok' => true,
            'ui_url' => $normalized,
            'homebridge' => $status,
        ];
    }

    /**
     * Accept absolute http(s) URLs; blank clears the override.
     */
    public function normalizeUiUrl(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if (!preg_match('#^https?://#i', $raw)) {
            // Allow host-only or host:port shorthand → assume http.
            if (preg_match('#^[a-z0-9.-]+(:\d+)?(/.*)?$#i', $raw) === 1) {
                $raw = 'http://' . $raw;
            } else {
                return '';
            }
        }
        $parts = parse_url($raw);
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? 'http'));
        if ($scheme !== 'http' && $scheme !== 'https') {
            return '';
        }
        $host = (string) $parts['host'];
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        $path = (string) ($parts['path'] ?? '/');
        if ($path === '') {
            $path = '/';
        }
        // Drop query/fragment — Config UI open link only.
        return $scheme . '://' . $host . $port . $path;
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

    public function serviceState(): string
    {
        $out = trim((string) shell_exec('systemctl is-active homebridge 2>/dev/null'));
        if ($out === 'active' || $out === 'inactive' || $out === 'activating' || $out === 'failed') {
            return $out === 'activating' ? 'active' : ($out === 'failed' ? 'inactive' : $out);
        }

        return 'unknown';
    }

    public function packageJsonVersion(string $path): ?string
    {
        if (!is_file($path)) {
            return null;
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            return null;
        }
        $ver = trim((string) ($decoded['version'] ?? ''));

        return $this->usableVersion($ver) ? $ver : null;
    }

    /**
     * Apt's /opt/homebridge/package.json is often a stub with version 0.0.0.
     */
    public function usableVersion(?string $ver): bool
    {
        $ver = trim((string) $ver);
        if ($ver === '' || $ver === '(none)') {
            return false;
        }
        // Placeholder / unset package versions from the Homebridge apt wrapper.
        if (preg_match('/^0+(\.0+)*$/', $ver) === 1) {
            return false;
        }

        return true;
    }

    public function homebridgeVersion(): ?string
    {
        // Prefer the real homebridge npm package, then dpkg, then the apt tree root
        // (which is often a stub reporting 0.0.0).
        foreach ([
            '/opt/homebridge/lib/node_modules/homebridge/package.json',
            '/opt/homebridge/node_modules/homebridge/package.json',
            '/var/lib/homebridge/node_modules/homebridge/package.json',
            '/usr/lib/node_modules/homebridge/package.json',
            '/usr/local/lib/node_modules/homebridge/package.json',
        ] as $path) {
            $ver = $this->packageJsonVersion($path);
            if ($ver !== null) {
                return $ver;
            }
        }
        $dpkg = trim((string) shell_exec("dpkg-query -W -f='\${Version}' homebridge 2>/dev/null"));
        if ($this->usableVersion($dpkg)) {
            return $dpkg;
        }
        $root = $this->packageJsonVersion('/opt/homebridge/package.json');
        if ($root !== null) {
            return $root;
        }

        return null;
    }

    public function configUiVersion(): ?string
    {
        foreach ([
            '/opt/homebridge/node_modules/homebridge-config-ui-x/package.json',
            '/opt/homebridge/lib/node_modules/homebridge-config-ui-x/package.json',
            '/var/lib/homebridge/node_modules/homebridge-config-ui-x/package.json',
            '/usr/lib/node_modules/homebridge-config-ui-x/package.json',
        ] as $path) {
            $ver = $this->packageJsonVersion($path);
            if ($ver !== null) {
                return $ver;
            }
        }

        return null;
    }

    /**
     * @return array{available: bool, installed: ?string, candidate: ?string, known: bool}
     */
    public function aptHomebridgeUpdate(): array
    {
        $policy = (string) shell_exec('apt-cache policy homebridge 2>/dev/null');
        if (trim($policy) === '') {
            return ['available' => false, 'installed' => null, 'candidate' => null, 'known' => false];
        }
        $installed = null;
        $candidate = null;
        if (preg_match('/Installed:\s*(\S+)/', $policy, $m)) {
            $installed = $m[1] === '(none)' ? null : $m[1];
        }
        if (preg_match('/Candidate:\s*(\S+)/', $policy, $m)) {
            $candidate = $m[1] === '(none)' ? null : $m[1];
        }
        $available = $installed !== null && $candidate !== null && $installed !== $candidate;

        return [
            'available' => $available,
            'installed' => $installed,
            'candidate' => $candidate,
            'known' => $installed !== null || $candidate !== null,
        ];
    }

    /**
     * Local service/version/update snapshot (cached ~60s).
     *
     * @return array<string, mixed>
     */
    public function monitor(bool $force = false): array
    {
        $cachePath = $this->monitorCachePath();
        if (!$force && is_file($cachePath)) {
            $decoded = json_decode((string) file_get_contents($cachePath), true);
            if (is_array($decoded)) {
                $stamp = strtotime((string) ($decoded['updated_at'] ?? '')) ?: 0;
                if ($stamp > 0 && (time() - $stamp) < 60) {
                    return $decoded;
                }
            }
        }

        $uiUp = $this->portUp();
        $service = $this->serviceState();
        $hbVer = $this->homebridgeVersion();
        $uiVer = $this->configUiVersion();
        $nodeVer = $this->nodeVersion();
        $apt = $this->aptHomebridgeUpdate();
        $payload = [
            'service' => $service,
            'ui_up' => $uiUp,
            'versions' => [
                'homebridge' => $hbVer,
                'ui' => $uiVer,
                'node' => $nodeVer,
            ],
            'updates' => [
                'homebridge' => (bool) ($apt['available'] ?? false),
                'candidate' => $apt['candidate'] ?? null,
                'installed' => $apt['installed'] ?? null,
                'known' => (bool) ($apt['known'] ?? false),
            ],
            'updated_at' => gmdate('c'),
        ];
        $dataDir = $this->projectRoot . '/data';
        if (!is_dir($dataDir)) {
            @mkdir($dataDir, 0775, true);
        }
        @file_put_contents($cachePath, json_encode($payload, JSON_UNESCAPED_SLASHES) . "\n");

        return $payload;
    }

    /**
     * @return array{state: string, updating: bool, version: ?string, message: ?string, error: ?string, updated_at: ?string}
     */
    public function packageStatus(): array
    {
        $state = 'idle';
        $message = null;
        $error = null;
        $updatedAt = null;
        $version = $this->homebridgeVersion();
        $path = $this->packageStatusPath();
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
                    if ($stamp > 0 && (time() - $stamp) > 900) {
                        $state = 'failed';
                        $error = $error !== null && $error !== ''
                            ? $error
                            : 'Homebridge package update took too long. Tap Update Homebridge to try again.';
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
     * @return array{
     *   state: string,
     *   linking: bool,
     *   linked: bool,
     *   pending: bool,
     *   message: ?string,
     *   error: ?string,
     *   code_hint: ?string,
     *   pairing_code: ?string,
     *   node_id: ?string,
     *   updated_at: ?string
     * }
     */
    public function matterLinkStatus(): array
    {
        $state = 'idle';
        $message = null;
        $error = null;
        $codeHint = null;
        $pairingCode = null;
        $nodeId = null;
        $updatedAt = null;
        $path = $this->matterStatusPath();
        if (is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (is_array($decoded)) {
                $state = (string) ($decoded['state'] ?? 'idle');
                $message = isset($decoded['message']) ? (string) $decoded['message'] : null;
                $error = isset($decoded['error']) ? (string) $decoded['error'] : null;
                $codeHint = isset($decoded['code_hint']) ? (string) $decoded['code_hint'] : null;
                $pairingCode = isset($decoded['pairing_code']) ? (string) $decoded['pairing_code'] : null;
                $nodeId = isset($decoded['node_id']) ? (string) $decoded['node_id'] : null;
                $updatedAt = isset($decoded['updated_at']) ? (string) $decoded['updated_at'] : null;
                if (($state === 'running' || $state === 'code_ready') && $updatedAt !== null && $updatedAt !== '') {
                    $stamp = strtotime($updatedAt) ?: 0;
                    // Enable + commission can take several minutes.
                    if ($stamp > 0 && (time() - $stamp) > 900) {
                        $state = 'failed';
                        $error = $error !== null && $error !== ''
                            ? $error
                            : 'Matter link took too long. Tap Link Matter to try again.';
                    }
                }
            }
        }
        $pending = is_file($this->linkMatterFlagPath());
        $linking = $state === 'running' || $state === 'code_ready';
        $linked = $state === 'done';

        return [
            'state' => $state !== '' ? $state : 'idle',
            'linking' => $linking,
            'linked' => $linked,
            'pending' => $pending && !$linked && !$linking,
            'message' => $message !== '' ? $message : null,
            'error' => $error !== '' ? $error : null,
            'code_hint' => $codeHint !== '' ? $codeHint : null,
            // Never expose the raw code to the browser status payload.
            'pairing_code' => null,
            'node_id' => $nodeId !== '' ? $nodeId : null,
            'updated_at' => $updatedAt !== '' ? $updatedAt : null,
        ];
    }

    /**
     * Internal: pairing code for the commission CLI (not returned by status()).
     */
    public function matterPairingCodeFromDisk(): ?string
    {
        $path = $this->matterStatusPath();
        if (!is_file($path)) {
            return null;
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            return null;
        }
        $code = trim((string) ($decoded['pairing_code'] ?? ''));

        return $code !== '' ? $code : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $ready = $this->portUp();
        $installed = $ready || $this->installed();
        $port = $this->port();
        $node = $this->nodeStatus();
        $package = $this->packageStatus();
        $matterLink = $this->matterLinkStatus();
        // Re-read pairing code only for internal callers; strip for API.
        $matterLink['pairing_code'] = null;
        $monitor = $installed || $ready ? $this->monitor() : [
            'service' => 'unknown',
            'ui_up' => false,
            'versions' => ['homebridge' => null, 'ui' => null, 'node' => null],
            'updates' => ['homebridge' => false, 'candidate' => null, 'installed' => null, 'known' => false],
            'updated_at' => null,
        ];
        $state = $ready ? 'done' : ($installed ? 'installed' : 'idle');
        $message = $ready
            ? 'Homebridge is running'
            : ($installed ? 'Homebridge is installed but not listening yet' : null);
        $error = null;
        $updatedAt = null;
        $linkMatterIntent = false;
        $path = $this->statusPath();
        if (is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (is_array($decoded)) {
                $fileState = (string) ($decoded['state'] ?? '');
                $updatedAt = isset($decoded['updated_at']) ? (string) $decoded['updated_at'] : null;
                $linkMatterIntent = (bool) ($decoded['link_matter'] ?? false);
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
        if (is_file($this->linkMatterFlagPath())) {
            $linkMatterIntent = true;
        }

        $uiUrl = $this->uiUrl();

        return [
            'ok' => $ready || $state !== 'failed',
            'state' => $state,
            'message' => $message !== '' ? $message : null,
            'error' => $error !== '' ? $error : null,
            'ready' => $ready,
            'installed' => $installed,
            'port' => $port,
            'url' => 'http://HOST:' . $port . '/',
            'ui_url' => $uiUrl,
            'updated_at' => $updatedAt !== '' ? $updatedAt : null,
            'node' => $node,
            'package' => $package,
            'monitor' => $monitor,
            'matter_link' => $matterLink,
            'link_matter' => $linkMatterIntent,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function startSetup(bool $linkMatter = false): array
    {
        $status = $this->status();
        if (($status['node']['updating'] ?? false) === true) {
            return ['ok' => false, 'error' => 'Node.js update is still running. Wait for it to finish.'];
        }
        if (($status['package']['updating'] ?? false) === true) {
            return ['ok' => false, 'error' => 'Homebridge package update is still running. Wait for it to finish.'];
        }
        if (($status['matter_link']['linking'] ?? false) === true) {
            return ['ok' => false, 'error' => 'Matter link is still running. Wait for it to finish.'];
        }
        if ($linkMatter) {
            $this->setLinkMatterPending(true);
        }
        if (($status['ready'] ?? false) === true) {
            $out = [
                'ok' => true,
                'started' => false,
                'message' => 'Homebridge is already running',
                'homebridge' => $status,
                'link_matter' => $linkMatter,
            ];
            if ($linkMatter) {
                $out['start_link'] = true;
            }

            return $out;
        }
        if (($status['state'] ?? '') === 'running') {
            return [
                'ok' => true,
                'started' => false,
                'message' => (string) ($status['message'] ?? 'Setup is already running'),
                'homebridge' => $status,
                'link_matter' => $linkMatter,
            ];
        }

        $result = $this->spawnJob('setup', 'Setting up Homebridge. First time can take a few minutes.', $linkMatter);
        $result['link_matter'] = $linkMatter;
        if ($linkMatter) {
            $result['start_link'] = false; // UI starts link after ready
        }

        return $result;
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
        if (($status['package']['updating'] ?? false) === true) {
            return ['ok' => false, 'error' => 'Homebridge package update is still running. Wait for it to finish.'];
        }
        if (($status['matter_link']['linking'] ?? false) === true) {
            return ['ok' => false, 'error' => 'Matter link is still running. Wait for it to finish.'];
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
     * Upgrade the apt Homebridge package (Config UI + bundled runtime bits).
     *
     * @return array<string, mixed>
     */
    public function startUpgradePackage(): array
    {
        $status = $this->status();
        if (!($status['installed'] ?? false)) {
            return ['ok' => false, 'error' => 'Install Homebridge first, then tap Update Homebridge.'];
        }
        if (($status['state'] ?? '') === 'running') {
            return ['ok' => false, 'error' => 'Homebridge setup is still running. Wait for it to finish.'];
        }
        if (($status['node']['updating'] ?? false) === true) {
            return ['ok' => false, 'error' => 'Node.js update is still running. Wait for it to finish.'];
        }
        if (($status['matter_link']['linking'] ?? false) === true) {
            return ['ok' => false, 'error' => 'Matter link is still running. Wait for it to finish.'];
        }
        if (($status['package']['updating'] ?? false) === true) {
            return [
                'ok' => true,
                'started' => false,
                'message' => (string) ($status['package']['message'] ?? 'Homebridge package update is already running'),
                'homebridge' => $status,
            ];
        }

        return $this->spawnJob('upgrade', 'Updating the Homebridge package. This can take a few minutes.');
    }

    /**
     * Enable Homebridge Matter and commission it into this panel's fabric.
     *
     * @return array<string, mixed>
     */
    public function startMatterLink(): array
    {
        $status = $this->status();
        if (!($status['installed'] ?? false) && !($status['ready'] ?? false)) {
            return ['ok' => false, 'error' => 'Install Homebridge first, then tap Link Matter.'];
        }
        if (($status['state'] ?? '') === 'running') {
            return ['ok' => false, 'error' => 'Homebridge setup is still running. Wait for it to finish.'];
        }
        if (($status['node']['updating'] ?? false) === true) {
            return ['ok' => false, 'error' => 'Node.js update is still running. Wait for it to finish.'];
        }
        if (($status['package']['updating'] ?? false) === true) {
            return ['ok' => false, 'error' => 'Homebridge package update is still running. Wait for it to finish.'];
        }
        if (($status['matter_link']['linking'] ?? false) === true) {
            return [
                'ok' => true,
                'started' => false,
                'message' => (string) ($status['matter_link']['message'] ?? 'Matter link is already running'),
                'homebridge' => $status,
            ];
        }
        if (($status['matter_link']['linked'] ?? false) === true) {
            return [
                'ok' => true,
                'started' => false,
                'message' => 'Homebridge Matter is already linked',
                'homebridge' => $status,
            ];
        }

        $script = $this->projectRoot . '/scripts/homebridge_matter_link.sh';
        if (!is_file($script)) {
            return ['ok' => false, 'error' => 'Matter link script is missing. Update the panel first.'];
        }
        $dataDir = $this->projectRoot . '/data';
        if (!is_dir($dataDir) && !mkdir($dataDir, 0775, true) && !is_dir($dataDir)) {
            return ['ok' => false, 'error' => 'Could not create data directory'];
        }

        $this->setLinkMatterPending(true);
        // Snapshot rooms / GPS / device cache / TVs before Matter commission.
        try {
            (new YarboHome($this->projectRoot))->snapshotBeforeMatterLink();
        } catch (Throwable) {
        }
        @file_put_contents($this->matterStatusPath(), json_encode([
            'state' => 'running',
            'message' => 'Linking Homebridge Matter to this panel…',
            'error' => null,
            'pairing_code' => null,
            'code_hint' => null,
            'updated_at' => gmdate('c'),
        ], JSON_UNESCAPED_SLASHES) . "\n");

        $log = $dataDir . '/homebridge-matter.log';
        $cmd = sprintf(
            'nohup bash %s >> %s 2>&1 < /dev/null &',
            escapeshellarg($script),
            escapeshellarg($log)
        );
        if (!$this->spawnBackground($cmd, $log)) {
            @file_put_contents($this->matterStatusPath(), json_encode([
                'state' => 'failed',
                'message' => null,
                'error' => 'Could not start Matter link',
                'updated_at' => gmdate('c'),
            ], JSON_UNESCAPED_SLASHES) . "\n");

            return ['ok' => false, 'error' => 'Could not start Matter link'];
        }

        $status = $this->status();
        $status['matter_link']['state'] = 'running';
        $status['matter_link']['linking'] = true;
        $status['matter_link']['message'] = 'Linking Homebridge Matter to this panel…';
        $status['matter_link']['error'] = null;

        return [
            'ok' => true,
            'started' => true,
            'message' => 'Linking Homebridge Matter to this panel…',
            'homebridge' => $status,
        ];
    }

    public function setLinkMatterPending(bool $pending): void
    {
        $path = $this->linkMatterFlagPath();
        $dataDir = $this->projectRoot . '/data';
        if (!is_dir($dataDir)) {
            @mkdir($dataDir, 0775, true);
        }
        if ($pending) {
            @file_put_contents($path, "1\n");
        } elseif (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function spawnJob(string $job, string $runningMessage, bool $linkMatter = false): array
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
        $isUpgrade = $job === 'upgrade';
        if ($isNode) {
            $statusPath = $this->nodeStatusPath();
            $log = $dataDir . '/homebridge-node.log';
        } elseif ($isUpgrade) {
            $statusPath = $this->packageStatusPath();
            $log = $dataDir . '/homebridge-package.log';
        } else {
            $statusPath = $this->statusPath();
            $log = $dataDir . '/homebridge-setup.log';
        }
        $payload = [
            'state' => 'running',
            'message' => $runningMessage,
            'error' => null,
            'updated_at' => gmdate('c'),
        ];
        if ($isNode) {
            $payload['version'] = $this->nodeVersion();
        } elseif ($isUpgrade) {
            $payload['version'] = $this->homebridgeVersion();
        } else {
            $payload['port'] = $this->port();
            $payload['link_matter'] = $linkMatter;
        }
        @file_put_contents($statusPath, json_encode($payload, JSON_UNESCAPED_SLASHES) . "\n");

        $jobArg = $isNode ? 'update-node' : ($isUpgrade ? 'upgrade' : '');
        if (is_file($script)) {
            $cmd = $jobArg !== ''
                ? sprintf(
                    'nohup bash %s %s >> %s 2>&1 < /dev/null &',
                    escapeshellarg($script),
                    escapeshellarg($jobArg),
                    escapeshellarg($log)
                )
                : sprintf(
                    'nohup bash %s >> %s 2>&1 < /dev/null &',
                    escapeshellarg($script),
                    escapeshellarg($log)
                );
        } else {
            $cmd = $jobArg !== ''
                ? sprintf(
                    'YARBO_HB_JOB=%s nohup bash %s %s %s >> %s 2>&1 < /dev/null &',
                    escapeshellarg($jobArg),
                    escapeshellarg($fallback),
                    escapeshellarg($this->projectRoot),
                    escapeshellarg($jobArg),
                    escapeshellarg($log)
                )
                : sprintf(
                    'nohup bash %s %s >> %s 2>&1 < /dev/null &',
                    escapeshellarg($fallback),
                    escapeshellarg($this->projectRoot),
                    escapeshellarg($log)
                );
        }

        $failMsg = $isNode
            ? 'Could not start Node.js update'
            : ($isUpgrade ? 'Could not start Homebridge package update' : 'Could not start Homebridge setup');
        if (!$this->spawnBackground($cmd, $log)) {
            @file_put_contents($statusPath, json_encode([
                'state' => 'failed',
                'message' => null,
                'error' => $failMsg,
                'updated_at' => gmdate('c'),
            ], JSON_UNESCAPED_SLASHES) . "\n");

            return ['ok' => false, 'error' => $failMsg];
        }

        // Bust monitor cache after kicking an upgrade.
        if ($isUpgrade && is_file($this->monitorCachePath())) {
            @unlink($this->monitorCachePath());
        }

        $status = $this->status();
        if ($isNode) {
            $status['node']['state'] = 'running';
            $status['node']['updating'] = true;
            $status['node']['message'] = $runningMessage;
            $status['node']['error'] = null;
        } elseif ($isUpgrade) {
            $status['package']['state'] = 'running';
            $status['package']['updating'] = true;
            $status['package']['message'] = $runningMessage;
            $status['package']['error'] = null;
        } else {
            $status['state'] = 'running';
            $status['ready'] = false;
            $status['message'] = $runningMessage;
            $status['link_matter'] = $linkMatter;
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

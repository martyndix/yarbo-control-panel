<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Restore a Mac SD-rescue folder / zip through Settings → Recovery.
 * Accepts the Desktop output of scripts/pi_sd_rescue_mac.sh (zip or loose files).
 */
final class YarboSdRescue
{
    public const STAGE_DIR = 'sd-rescue-stage';

    /** Safe data files / dirs to copy from a rescue tree (relative to data/). */
    private const DATA_FILES = [
        'unifi-config.json',
        'unifi-radio-stations.json',
        'unifi-auto-off.json',
        'tahoma.json',
        'hisense.json',
        'hisense-client.pem',
        'hisense-client.key',
        'hisense-pin.json',
        'hisense-pair.json',
        'powerwall-config.json',
        'tesla-fleet-private.pem',
        'vestaboard-config.json',
        'papermono-devices.json',
        'paper-remote.json',
        'paper-logo.png',
        'hub-config.json',
        'cloud-config.json',
        'yarbo-dock-lights.json',
        'rain-config.json',
        'lymow-config.json',
        'robot-name.json',
    ];

    /** @var list<string> */
    private const DATA_DIRS = [
        'homepod',
        'home-backups',
    ];

    public function __construct(private readonly string $projectRoot)
    {
    }

    private function stageRoot(): string
    {
        return $this->projectRoot . '/data/' . self::STAGE_DIR;
    }

    /**
     * @param array<string, mixed> $upload $_FILES['rescue'] style
     * @return array<string, mixed>
     */
    public function ingestUpload(array $upload): array
    {
        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => $this->uploadErrorMessage($error)];
        }
        $tmp = (string) ($upload['tmp_name'] ?? '');
        $name = (string) ($upload['name'] ?? 'upload');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => 'Upload missing'];
        }

        return $this->stageFile($tmp, $name);
    }

    /**
     * Stage a local rescue directory (tests / advanced). Does not execute anything from the tree.
     *
     * @return array<string, mixed>
     */
    public function stageLocalTree(string $dir): array
    {
        $dir = rtrim($dir, '/');
        if (!$this->isRescueTree($dir)) {
            return ['ok' => false, 'error' => 'That folder is not a Yarbo SD rescue tree'];
        }
        $this->clearStage();
        $stage = $this->stageRoot();
        mkdir($stage . '/tree', 0775, true);
        if (!$this->copyDir($dir, $stage . '/tree')) {
            $this->clearStage();

            return ['ok' => false, 'error' => 'Could not copy the rescue tree into staging'];
        }
        $tree = $stage . '/tree';
        file_put_contents($stage . '/tree-path.txt', $tree . "\n");
        $inventory = $this->inventory($tree);

        return [
            'ok' => true,
            'staged' => true,
            'source_name' => basename($dir),
            'inventory' => $inventory,
            'defaults' => $this->defaultOptions($inventory),
            'message' => 'Upload ready — review what to restore, then Apply',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stageFile(string $tmp, string $name): array
    {
        $this->clearStage();
        $stage = $this->stageRoot();
        mkdir($stage, 0775, true);
        $lower = strtolower($name);
        if (str_ends_with($lower, '.zip')) {
            $extracted = $this->extractZip($tmp, $stage . '/extract');
            if (!($extracted['ok'] ?? false)) {
                $this->clearStage();

                return $extracted;
            }
            $tree = $this->normalizeTree($stage . '/extract');
        } elseif (str_ends_with($lower, '.json')) {
            mkdir($stage . '/tree', 0775, true);
            if (!@copy($tmp, $stage . '/tree/yarbo-home-backup.json')) {
                return ['ok' => false, 'error' => 'Could not store the JSON upload'];
            }
            $tree = $stage . '/tree';
        } else {
            return ['ok' => false, 'error' => 'Upload a .zip from the Mac rescue folder, or yarbo-home-backup.json'];
        }
        if ($tree === null) {
            $this->clearStage();

            return ['ok' => false, 'error' => 'That zip did not look like a Yarbo SD rescue (need config.php, data/, or yarbo-home-backup.json)'];
        }
        file_put_contents($stage . '/tree-path.txt', $tree . "\n");
        $inventory = $this->inventory($tree);

        return [
            'ok' => true,
            'staged' => true,
            'source_name' => $name,
            'inventory' => $inventory,
            'defaults' => $this->defaultOptions($inventory),
            'message' => 'Upload ready — review what to restore, then Apply',
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function apply(array $input): array
    {
        $tree = $this->stagedTreePath();
        if ($tree === null) {
            return ['ok' => false, 'error' => 'Upload a rescue zip or Home backup JSON first'];
        }
        $inventory = $this->inventory($tree);
        $opts = $this->normalizeOptions($input, $inventory);
        $applied = [];
        $skipped = [];
        $errors = [];

        if ($opts['home']) {
            $homeResult = $this->applyHome($tree, $opts['home_stable_only']);
            if ($homeResult['ok'] ?? false) {
                $applied[] = $opts['home_stable_only']
                    ? 'Home rooms/scenes (stable IDs only)'
                    : 'Home rooms/scenes (full ids)';
                if (!empty($homeResult['summary']) && is_array($homeResult['summary'])) {
                    $applied[] = 'Home summary: ' . json_encode($homeResult['summary'], JSON_UNESCAPED_SLASHES);
                }
            } else {
                $errors[] = (string) ($homeResult['error'] ?? 'Home restore failed');
            }
        } else {
            $skipped[] = 'Home backup';
        }

        if ($opts['modules']) {
            $copy = $this->copyModuleData($tree);
            $applied = array_merge($applied, $copy['applied']);
            $skipped = array_merge($skipped, $copy['skipped']);
            $errors = array_merge($errors, $copy['errors']);
        } else {
            $skipped[] = 'Module configs';
        }

        if ($opts['matter']) {
            $matter = $this->copyMatterFabric($tree);
            if ($matter['ok'] ?? false) {
                $applied[] = 'Matter fabric (data/matter-server) — Restart panel after this';
            } else {
                $errors[] = (string) ($matter['error'] ?? 'Matter copy failed');
            }
        } elseif (!empty($inventory['matter_server'])) {
            $skipped[] = 'Matter fabric';
        }

        if ($opts['yarbo_login']) {
            $login = $this->applyYarboLogin($tree);
            $applied = array_merge($applied, $login['applied']);
            $errors = array_merge($errors, $login['errors']);
            if ($login['applied'] === [] && $login['errors'] === []) {
                $skipped[] = 'Yarbo login (nothing useful in the rescue)';
            }
        } else {
            $skipped[] = 'Yarbo login';
        }

        $ok = $errors === [] && $applied !== [];
        if ($applied === [] && $errors === []) {
            return ['ok' => false, 'error' => 'Nothing selected to restore', 'inventory' => $inventory];
        }

        return [
            'ok' => $ok || $applied !== [],
            'applied' => $applied,
            'skipped' => $skipped,
            'errors' => $errors,
            'inventory' => $inventory,
            'restart_hint' => $opts['matter'] || $opts['yarbo_login'] || $opts['modules'],
            'message' => $ok
                ? 'Restore finished'
                : ($applied !== [] ? 'Restored with some issues' : 'Restore failed'),
        ];
    }

    public function clearStage(): void
    {
        $stage = $this->stageRoot();
        if (!is_dir($stage)) {
            return;
        }
        $this->rmTree($stage);
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $tree = $this->stagedTreePath();
        if ($tree === null) {
            return ['ok' => true, 'staged' => false];
        }

        return [
            'ok' => true,
            'staged' => true,
            'inventory' => $this->inventory($tree),
            'defaults' => $this->defaultOptions($this->inventory($tree)),
        ];
    }

    private function stagedTreePath(): ?string
    {
        $marker = $this->stageRoot() . '/tree-path.txt';
        if (!is_file($marker)) {
            return null;
        }
        $path = trim((string) file_get_contents($marker));
        if ($path === '' || !is_dir($path)) {
            return null;
        }

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractZip(string $zipPath, string $dest): array
    {
        if (!class_exists(\ZipArchive::class)) {
            return ['ok' => false, 'error' => 'PHP ZipArchive is required to unpack the rescue zip'];
        }
        mkdir($dest, 0775, true);
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['ok' => false, 'error' => 'Could not open that zip'];
        }
        // Guard against zip-slip.
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if ($name === '' || str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, '\\')) {
                $zip->close();

                return ['ok' => false, 'error' => 'Zip contains an unsafe path'];
            }
        }
        if (!$zip->extractTo($dest)) {
            $zip->close();

            return ['ok' => false, 'error' => 'Could not extract the zip'];
        }
        $zip->close();

        return ['ok' => true];
    }

    /**
     * Find the rescue tree root inside an extracted zip (may have one top folder).
     */
    private function normalizeTree(string $extractDir): ?string
    {
        if ($this->isRescueTree($extractDir)) {
            return $extractDir;
        }
        $children = @scandir($extractDir) ?: [];
        foreach ($children as $child) {
            if ($child === '.' || $child === '..') {
                continue;
            }
            $path = $extractDir . '/' . $child;
            if (is_dir($path) && $this->isRescueTree($path)) {
                return $path;
            }
            // Nested Desktop/yarbo-sd-rescue-…/
            if (is_dir($path)) {
                $nested = $this->normalizeTree($path);
                if ($nested !== null) {
                    return $nested;
                }
            }
        }

        return null;
    }

    private function isRescueTree(string $dir): bool
    {
        if (!is_dir($dir)) {
            return false;
        }
        if (is_file($dir . '/yarbo-home-backup.json')) {
            return true;
        }
        if (is_file($dir . '/config.php') && is_dir($dir . '/data')) {
            return true;
        }
        if (is_dir($dir . '/data') && (
            is_file($dir . '/data/home.json')
            || is_file($dir . '/data/unifi-config.json')
            || is_file($dir . '/data/tahoma.json')
            || is_dir($dir . '/data/matter-server')
        )) {
            return true;
        }

        return false;
    }

    /**
     * @return array{
     *   home_backup: bool,
     *   home_json: bool,
     *   config_php: bool,
     *   matter_server: bool,
     *   modules: list<string>,
     *   dirs: list<string>
     * }
     */
    public function inventory(string $tree): array
    {
        $data = $tree . '/data';
        $modules = [];
        foreach (self::DATA_FILES as $rel) {
            if (is_file($data . '/' . $rel) || is_file($tree . '/' . $rel)) {
                $modules[] = $rel;
            }
        }
        $dirs = [];
        foreach (self::DATA_DIRS as $rel) {
            $path = $data . '/' . $rel;
            if (is_dir($path)) {
                $dirs[] = $rel;
            }
        }

        return [
            'home_backup' => is_file($tree . '/yarbo-home-backup.json'),
            'home_json' => is_file($data . '/home.json'),
            'home_automations' => is_file($data . '/home-automations.json'),
            'config_php' => is_file($tree . '/config.php'),
            'cloud_config' => is_file($data . '/cloud-config.json'),
            'matter_server' => is_dir($data . '/matter-server') && (
                is_file($data . '/matter-server/chip.json')
                || is_file($data . '/matter-server/chip.json.backup')
            ),
            'modules' => $modules,
            'dirs' => $dirs,
        ];
    }

    /**
     * @param array<string, mixed> $inventory
     * @return array{home: bool, home_stable_only: bool, modules: bool, matter: bool, yarbo_login: bool}
     */
    private function defaultOptions(array $inventory): array
    {
        $hasHome = !empty($inventory['home_backup']) || !empty($inventory['home_json']);

        return [
            'home' => $hasHome,
            'home_stable_only' => true,
            'modules' => ($inventory['modules'] ?? []) !== [] || ($inventory['dirs'] ?? []) !== [],
            'matter' => false,
            'yarbo_login' => !empty($inventory['config_php']) || !empty($inventory['cloud_config']),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $inventory
     * @return array{home: bool, home_stable_only: bool, modules: bool, matter: bool, yarbo_login: bool}
     */
    private function normalizeOptions(array $input, array $inventory): array
    {
        $defaults = $this->defaultOptions($inventory);
        $bool = static function (mixed $v, bool $default) use ($input): bool {
            if ($v === null) {
                return $default;
            }
            if (is_bool($v)) {
                return $v;
            }
            $s = strtolower(trim((string) $v));

            return in_array($s, ['1', 'true', 'yes', 'on'], true);
        };

        return [
            'home' => $bool($input['home'] ?? null, $defaults['home']),
            'home_stable_only' => $bool($input['home_stable_only'] ?? $input['stable_ids_only'] ?? null, true),
            'modules' => $bool($input['modules'] ?? null, $defaults['modules']),
            'matter' => $bool($input['matter'] ?? $input['matter_fabric'] ?? null, false),
            'yarbo_login' => $bool($input['yarbo_login'] ?? null, $defaults['yarbo_login']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function applyHome(string $tree, bool $stableOnly): array
    {
        $backupPath = $tree . '/yarbo-home-backup.json';
        $payload = null;
        if (is_file($backupPath)) {
            $decoded = json_decode((string) file_get_contents($backupPath), true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }
        if ($payload === null && is_file($tree . '/data/home.json')) {
            // Build the same shape the Mac script writes.
            $home = json_decode((string) file_get_contents($tree . '/data/home.json'), true);
            $auto = [];
            if (is_file($tree . '/data/home-automations.json')) {
                $autoRaw = json_decode((string) file_get_contents($tree . '/data/home-automations.json'), true);
                $auto = is_array($autoRaw) ? $autoRaw : [];
            }
            if (!is_array($home)) {
                return ['ok' => false, 'error' => 'home.json in the rescue is not valid JSON'];
            }
            $keys = [
                'names', 'room_defs', 'rooms', 'group_defs', 'groups', 'scenes', 'paper',
                'hidden', 'hidden_keys', 'revealed_keys', 'device_order', 'last_devices',
                'contact_kind', 'doors_overview_off', 'doors_section_order',
                'auto_off_sec', 'motor_mode_w',
            ];
            $homeOut = [];
            foreach ($keys as $key) {
                if (isset($home[$key]) && (is_array($home[$key]))) {
                    $homeOut[$key] = $home[$key];
                }
            }
            $payload = [
                'kind' => YarboHome::BACKUP_KIND,
                'version' => YarboHome::BACKUP_VERSION,
                'saved_at' => gmdate('c'),
                'home' => $homeOut,
                'automations' => $auto,
            ];
        }
        if ($payload === null) {
            return ['ok' => false, 'error' => 'No Home backup or home.json in the rescue'];
        }
        if (!array_key_exists('vestaboard_date_messages', $payload)) {
            $vbPath = $tree . '/data/vestaboard-config.json';
            if (is_file($vbPath)) {
                $vb = json_decode((string) file_get_contents($vbPath), true);
                if (is_array($vb) && array_key_exists('date_messages', $vb) && is_array($vb['date_messages'])) {
                    $payload['vestaboard_date_messages'] = $vb['date_messages'];
                }
            }
        }
        $payload['stable_ids_only'] = $stableOnly;

        return (new YarboHome($this->projectRoot))->importBackup($payload);
    }

    /**
     * @return array{applied: list<string>, skipped: list<string>, errors: list<string>}
     */
    private function copyModuleData(string $tree): array
    {
        $applied = [];
        $skipped = [];
        $errors = [];
        $srcData = $tree . '/data';
        $destData = $this->projectRoot . '/data';
        if (!is_dir($destData)) {
            mkdir($destData, 0775, true);
        }
        foreach (self::DATA_FILES as $rel) {
            $src = is_file($srcData . '/' . $rel) ? $srcData . '/' . $rel : (
                is_file($tree . '/' . $rel) ? $tree . '/' . $rel : null
            );
            if ($src === null) {
                continue;
            }
            $dest = $destData . '/' . $rel;
            $dir = dirname($dest);
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            if (@copy($src, $dest)) {
                $applied[] = 'data/' . $rel;
            } else {
                $errors[] = 'Could not copy data/' . $rel;
            }
        }
        foreach (self::DATA_DIRS as $rel) {
            $src = $srcData . '/' . $rel;
            if (!is_dir($src)) {
                continue;
            }
            $dest = $destData . '/' . $rel;
            if ($this->copyDir($src, $dest)) {
                $applied[] = 'data/' . $rel . '/';
            } else {
                $errors[] = 'Could not copy data/' . $rel . '/';
            }
        }
        if ($applied === []) {
            $skipped[] = 'No module config files present in the rescue';
        }

        return compact('applied', 'skipped', 'errors');
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    private function copyMatterFabric(string $tree): array
    {
        $src = $tree . '/data/matter-server';
        if (!is_dir($src)) {
            return ['ok' => false, 'error' => 'No matter-server folder in the rescue'];
        }
        $dest = $this->projectRoot . '/data/matter-server';
        if (is_dir($dest)) {
            // Keep a copy of the empty/new fabric before overwrite.
            $bak = $this->projectRoot . '/data/matter-server.before-rescue-' . date('Ymd-His');
            @rename($dest, $bak);
        }
        if (!$this->copyDir($src, $dest)) {
            return ['ok' => false, 'error' => 'Could not copy matter-server'];
        }

        return ['ok' => true];
    }

    /**
     * @return array{applied: list<string>, errors: list<string>}
     */
    private function applyYarboLogin(string $tree): array
    {
        $applied = [];
        $errors = [];
        $configPath = $this->projectRoot . '/config.php';
        $rescued = is_file($tree . '/config.php') ? $this->parseConfigPhp($tree . '/config.php') : [];
        if ($rescued !== []) {
            if (YarboConfig::applySettings($configPath, $rescued)) {
                $bits = [];
                if (isset($rescued['serial'])) {
                    $bits[] = 'serial';
                }
                if (isset($rescued['broker_host'])) {
                    $bits[] = 'broker';
                }
                $applied[] = 'config.php (' . implode(', ', $bits) . ')';
            } else {
                $errors[] = 'Could not write serial/broker into config.php (is it writable?)';
            }
        }
        $cloudSrc = $tree . '/data/cloud-config.json';
        if (is_file($cloudSrc)) {
            $decoded = json_decode((string) file_get_contents($cloudSrc), true);
            if (is_array($decoded) && ((string) ($decoded['email'] ?? '') !== '' || (string) ($decoded['password'] ?? '') !== '')) {
                $cloud = new YarboCloudSettings($this->projectRoot . '/data');
                $cloud->save([
                    'cloud_enabled' => array_key_exists('enabled', $decoded) ? !empty($decoded['enabled']) : true,
                    'cloud_email' => (string) ($decoded['email'] ?? ''),
                    'cloud_password' => (string) ($decoded['password'] ?? ''),
                    'data_source' => (string) ($decoded['data_source'] ?? 'auto'),
                ]);
                $applied[] = 'Yarbo cloud email/password (data/cloud-config.json)';
            }
        }

        return compact('applied', 'errors');
    }

    /**
     * Never execute uploaded PHP — only pull string/int keys we need.
     *
     * @return array<string, mixed>
     */
    public function parseConfigPhp(string $path): array
    {
        $raw = (string) file_get_contents($path);
        if ($raw === '' || !str_contains($raw, 'return')) {
            return [];
        }
        $out = [];
        foreach (['serial', 'broker_host'] as $key) {
            if (preg_match("/['\"]" . preg_quote($key, '/') . "['\"]\s*=>\s*['\"]([^'\"]*)['\"]/", $raw, $m)) {
                $val = trim($m[1]);
                if ($val !== '' && $val !== 'YOUR_SERIAL_HERE') {
                    $out[$key] = $val;
                }
            }
        }
        if (preg_match("/['\"]broker_port['\"]\s*=>\s*(\d+)/", $raw, $m)) {
            $out['broker_port'] = (int) $m[1];
        }

        return $out;
    }

    private function copyDir(string $src, string $dest): bool
    {
        if (!is_dir($src)) {
            return false;
        }
        if (!is_dir($dest) && !mkdir($dest, 0775, true) && !is_dir($dest)) {
            return false;
        }
        $ok = true;
        $items = @scandir($src) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            // Skip bulky / live junk inside matter-server or homepod.
            if (preg_match('/\.(log|pid|lock)$/', $item)) {
                continue;
            }
            $from = $src . '/' . $item;
            $to = $dest . '/' . $item;
            if (is_dir($from)) {
                if (!$this->copyDir($from, $to)) {
                    $ok = false;
                }
            } else {
                if (!@copy($from, $to)) {
                    $ok = false;
                }
            }
        }

        return $ok;
    }

    private function rmTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = @scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->rmTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    private function uploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File is too large for this PHP upload limit — zip without matter-server, or raise upload_max_filesize',
            UPLOAD_ERR_PARTIAL => 'Upload was interrupted — try again',
            UPLOAD_ERR_NO_FILE => 'Choose a zip or JSON file first',
            UPLOAD_ERR_NO_TMP_DIR => 'Server temp folder missing',
            UPLOAD_ERR_CANT_WRITE => 'Server could not write the upload',
            default => 'Upload failed (code ' . $error . ')',
        };
    }
}

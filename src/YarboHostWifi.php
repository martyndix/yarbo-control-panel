<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Raspberry Pi host network for Settings → Updates.
 *
 * Changing the Wi-Fi network is Pi-specific (NetworkManager or wpa_supplicant).
 * Ethernet wins: while a cable has carrier, Wi-Fi stays down so the Pi does
 * not take a second address.
 */
final class YarboHostWifi
{
    private string $sysRoot;

    /** @var callable(string): array{code: int, output: string}|null */
    private $runner;

    public function __construct(
        private readonly string $projectRoot,
        ?string $sysRoot = null,
        ?callable $runner = null,
    ) {
        $this->sysRoot = $sysRoot ?? '';
        $this->runner = $runner;
    }

    /**
     * @return array<string, mixed>
     */
    public function status(bool $enforce = false): array
    {
        $pi = $this->isRaspberryPi();
        $wifi = $this->wifiInterfaces();
        $ethernet = $this->ethernetLinks();
        $ethUp = $this->firstConnected($ethernet);
        $wifiIface = $wifi[0] ?? null;
        $wifiLink = $wifiIface !== null ? $this->linkState($wifiIface) : null;
        $available = $pi && $wifiIface !== null;
        $saved = $this->readSaved();

        if ($enforce && $available && $ethUp !== null && ($wifiLink['connected'] ?? false) && $this->helperReady()) {
            $this->runHelper('enforce');
            $wifiLink = $this->linkState($wifiIface);
        }

        $helperReady = $available ? $this->helperReady() : false;
        $link = 'none';
        if ($ethUp !== null) {
            $link = 'ethernet';
        } elseif (($wifiLink['connected'] ?? false) === true) {
            $link = 'wifi';
        }

        $summary = $this->summary($available, $pi, $wifiIface, $ethUp, $wifiLink, $link);

        return [
            'ok' => true,
            'available' => $available,
            'raspberry_pi' => $pi,
            'wifi_capable' => $wifiIface !== null,
            'link' => $link,
            'ethernet_connected' => $ethUp !== null,
            'ethernet' => $ethUp,
            'wifi_interface' => $wifiIface,
            'wifi_connected' => (bool) ($wifiLink['connected'] ?? false),
            'wifi_ssid' => $wifiLink['ssid'] ?? null,
            'wifi_ip' => $wifiLink['ip'] ?? null,
            'wifi_held_off' => $available && $ethUp !== null,
            'saved_ssid' => $saved['ssid'],
            'password_set' => $saved['password_set'],
            'helper_ready' => $helperReady,
            'helper_hint' => $helperReady || !$available
                ? ''
                : 'The panel could not get permission to change Wi-Fi. Update the panel from Settings → Updates, then open Pi network again.',
            'can_scan' => $available && $ethUp === null && $helperReady,
            'summary' => $summary,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function scan(): array
    {
        $status = $this->status(false);
        if (!($status['available'] ?? false)) {
            return ['ok' => false, 'error' => 'Wi-Fi settings are only available on a Raspberry Pi with Wi-Fi.'];
        }
        if ($status['ethernet_connected'] ?? false) {
            return ['ok' => false, 'error' => 'Ethernet is connected. Wi-Fi stays off, so nearby networks are not scanned.'];
        }
        if (!($status['helper_ready'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($status['helper_hint'] ?? 'Network helper is not allowed yet.')];
        }

        $result = $this->runHelper('scan');
        if ($result['code'] !== 0) {
            return ['ok' => false, 'error' => $this->helperError($result['output'], 'Could not scan for Wi-Fi networks')];
        }
        $decoded = json_decode($result['output'], true);
        if (!is_array($decoded) || !($decoded['ok'] ?? false)) {
            return ['ok' => false, 'error' => 'Wi-Fi scan did not return a network list'];
        }

        return [
            'ok' => true,
            'networks' => is_array($decoded['networks'] ?? null) ? $decoded['networks'] : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function save(string $ssid, string $password, bool $openNetwork, bool $keepPassword): array
    {
        $status = $this->status(false);
        if (!($status['available'] ?? false)) {
            return ['ok' => false, 'error' => 'Wi-Fi settings are only available on a Raspberry Pi with Wi-Fi.'];
        }

        $ssid = trim($ssid);
        if ($ssid === '' || strlen($ssid) > 32) {
            return ['ok' => false, 'error' => 'Enter the Wi-Fi network name (up to 32 characters).'];
        }

        $saved = $this->readSaved();
        if ($openNetwork) {
            $password = '';
        } elseif ($keepPassword && $password === '' && $saved['ssid'] === $ssid && $saved['password_set']) {
            $password = $saved['password'];
        } elseif ($password === '') {
            return ['ok' => false, 'error' => 'Enter the Wi-Fi password, or tick that the network has no password.'];
        }

        if ($password !== '' && (strlen($password) < 8 || strlen($password) > 64)) {
            return ['ok' => false, 'error' => 'Wi-Fi password must be 8 to 63 characters, or 64 hex digits.'];
        }

        if (!$this->writeSaved($ssid, $password)) {
            return ['ok' => false, 'error' => 'Could not save the Wi-Fi details on this Pi.'];
        }

        if ($status['ethernet_connected'] ?? false) {
            $this->runHelper('enforce');
            $fresh = $this->status(false);

            return [
                'ok' => true,
                'applied' => false,
                'status' => $fresh,
                'message' => 'Saved. This Pi is on Ethernet, so Wi-Fi stays off. It will join ' . $ssid . ' if the cable is unplugged.',
            ];
        }

        $result = $this->runHelper('connect');
        $fresh = $this->status(false);
        if ($result['code'] !== 0) {
            return [
                'ok' => false,
                'applied' => false,
                'status' => $fresh,
                'error' => $this->helperError($result['output'], 'Saved the details, but the Pi did not join that network.'),
            ];
        }

        return [
            'ok' => true,
            'applied' => true,
            'status' => $fresh,
            'message' => 'Joining ' . $ssid . '. If this page drops, open the panel at the Pi’s new address.',
        ];
    }

    public function isRaspberryPi(): bool
    {
        $model = $this->readModel();

        return $model !== '' && str_contains($model, 'Raspberry Pi');
    }

    /**
     * @return list<string>
     */
    public function wifiInterfaces(): array
    {
        $found = [];
        foreach ($this->interfaceNames() as $name) {
            $base = $this->netPath($name);
            if (is_dir($base . '/wireless') || is_dir($base . '/phy80211')) {
                $found[] = $name;
            }
        }
        sort($found);

        return $found;
    }

    /**
     * @return list<array{interface: string, connected: bool, ip: string|null}>
     */
    public function ethernetLinks(): array
    {
        $links = [];
        foreach ($this->interfaceNames() as $name) {
            if (!$this->isEthernetInterface($name)) {
                continue;
            }
            $state = $this->linkState($name);
            $links[] = [
                'interface' => $name,
                'connected' => $state['connected'],
                'ip' => $state['ip'],
            ];
        }

        return $links;
    }

    private function summary(
        bool $available,
        bool $pi,
        ?string $wifiIface,
        ?array $ethUp,
        ?array $wifiLink,
        string $link,
    ): string {
        if (!$pi) {
            return 'Wi-Fi settings are shown only on a Raspberry Pi.';
        }
        if ($wifiIface === null) {
            return 'This Raspberry Pi has no Wi-Fi interface.';
        }
        if ($ethUp !== null) {
            $where = $ethUp['interface'];
            if (($ethUp['ip'] ?? null) !== null && $ethUp['ip'] !== '') {
                $where .= ', ' . $ethUp['ip'];
            }

            return 'Connected by Ethernet (' . $where . '). Ethernet is used first. Wi-Fi is off while the cable is connected.';
        }
        if ($link === 'wifi') {
            $ssid = (string) ($wifiLink['ssid'] ?? '');
            $ip = (string) ($wifiLink['ip'] ?? '');
            $text = 'Connected by Wi-Fi';
            if ($ssid !== '') {
                $text .= ' to ' . $ssid;
            }
            if ($ip !== '') {
                $text .= ' (' . $ip . ')';
            }

            return $text . '. Plug in Ethernet and Wi-Fi turns off.';
        }

        return 'Not connected by Ethernet. Save a Wi-Fi network to connect this Pi.';
    }

    /**
     * @param list<array{interface: string, connected: bool, ip: string|null}> $links
     * @return array{interface: string, connected: bool, ip: string|null}|null
     */
    private function firstConnected(array $links): ?array
    {
        foreach ($links as $link) {
            if ($link['connected']) {
                return $link;
            }
        }

        return null;
    }

    /**
     * @return array{connected: bool, ssid: string|null, ip: string|null}
     */
    private function linkState(string $iface): array
    {
        $base = $this->netPath($iface);
        $carrier = $this->readTrim($base . '/carrier');
        $oper = $this->readTrim($base . '/operstate');
        $connected = $carrier === '1' || ($carrier === '' && $oper === 'up');
        if ($oper === 'down') {
            $connected = false;
        }
        $ip = $connected ? $this->ipv4($iface) : null;
        $ssid = null;
        if ($connected && (is_dir($base . '/wireless') || is_dir($base . '/phy80211'))) {
            $ssid = $this->currentSsid($iface);
        }

        return [
            'connected' => $connected,
            'ssid' => $ssid,
            'ip' => $ip,
        ];
    }

    private function isEthernetInterface(string $name): bool
    {
        if (preg_match('/^(lo|docker|br-|veth|tailscale|wg|tun|virbr|hass|cni|flannel)/', $name) === 1) {
            return false;
        }
        if (preg_match('/^(eth|end|en)/', $name) !== 1) {
            return false;
        }
        $base = $this->netPath($name);
        if (is_dir($base . '/wireless') || is_dir($base . '/phy80211')) {
            return false;
        }
        $type = $this->readTrim($base . '/type');

        return $type === '' || $type === '1';
    }

    /**
     * @return list<string>
     */
    private function interfaceNames(): array
    {
        $dir = $this->sys('/sys/class/net');
        if (!is_dir($dir)) {
            return [];
        }
        $names = [];
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            if (preg_match('/^[A-Za-z0-9_.:-]+$/', $name) !== 1) {
                continue;
            }
            $names[] = $name;
        }

        return $names;
    }

    private function readModel(): string
    {
        foreach (['/proc/device-tree/model', '/sys/firmware/devicetree/base/model'] as $path) {
            $raw = @file_get_contents($this->sys($path));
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

    private function ipv4(string $iface): ?string
    {
        if ($this->sysRoot !== '' && $this->sysRoot !== '/') {
            $fixture = $this->netPath($iface) . '/ipv4';
            $ip = $this->readTrim($fixture);

            return $ip !== '' ? $ip : null;
        }
        $lines = [];
        $code = 0;
        exec('ip -4 -o addr show dev ' . escapeshellarg($iface) . ' scope global 2>/dev/null', $lines, $code);
        foreach ($lines as $line) {
            if (preg_match('/\binet\s+(\d+\.\d+\.\d+\.\d+)\b/', $line, $match) === 1) {
                return $match[1];
            }
        }

        return null;
    }

    private function currentSsid(string $iface): ?string
    {
        if ($this->sysRoot !== '' && $this->sysRoot !== '/') {
            $ssid = $this->readTrim($this->netPath($iface) . '/ssid');

            return $ssid !== '' ? $ssid : null;
        }
        $lines = [];
        exec('iwgetid -r ' . escapeshellarg($iface) . ' 2>/dev/null', $lines);
        $ssid = trim($lines[0] ?? '');

        return $ssid !== '' ? $ssid : null;
    }

    /**
     * @return array{ssid: string, password: string, password_set: bool}
     */
    private function readSaved(): array
    {
        $path = $this->savedPath();
        $empty = ['ssid' => '', 'password' => '', 'password_set' => false];
        if (!is_file($path)) {
            return $empty;
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded)) {
            return $empty;
        }
        $ssid = trim((string) ($decoded['ssid'] ?? ''));
        $password = (string) ($decoded['password'] ?? '');

        return [
            'ssid' => $ssid,
            'password' => $password,
            'password_set' => $password !== '',
        ];
    }

    private function writeSaved(string $ssid, string $password): bool
    {
        $dir = $this->projectRoot . '/data';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $payload = json_encode([
            'ssid' => $ssid,
            'password' => $password,
            'updated_at' => gmdate('c'),
        ], JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            return false;
        }
        $path = $this->savedPath();
        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $payload . "\n", LOCK_EX) === false) {
            return false;
        }
        chmod($tmp, 0600);
        if (!rename($tmp, $path)) {
            @unlink($tmp);

            return false;
        }
        chmod($path, 0600);

        return true;
    }

    private function savedPath(): string
    {
        return $this->projectRoot . '/data/host-wifi.json';
    }

    private function helperReady(): bool
    {
        if ($this->runner !== null) {
            $result = ($this->runner)('ready');

            return ($result['code'] ?? 1) === 0;
        }
        $script = $this->helperPath();
        if (!is_file($script)) {
            return false;
        }
        if ($this->isRoot()) {
            return true;
        }
        if ($this->sudoAllowed($script)) {
            return true;
        }

        return $this->sudoAllowed($this->wrapperPath());
    }

    /**
     * @return array{code: int, output: string}
     */
    private function runHelper(string $action): array
    {
        if (!in_array($action, ['enforce', 'connect', 'scan'], true)) {
            return ['code' => 1, 'output' => 'unsupported action'];
        }
        if ($this->runner !== null) {
            $result = ($this->runner)($action);

            return [
                'code' => (int) ($result['code'] ?? 1),
                'output' => (string) ($result['output'] ?? ''),
            ];
        }
        $script = $this->helperPath();
        if (!is_file($script)) {
            return ['code' => 1, 'output' => 'host_wifi.sh missing'];
        }
        if ($this->isRoot()) {
            return $this->execCommand('bash ' . escapeshellarg($script) . ' ' . escapeshellarg($action));
        }

        $direct = $this->execCommand('sudo -n ' . escapeshellarg($script) . ' ' . escapeshellarg($action));
        if ($direct['code'] === 0) {
            return $direct;
        }
        if (!$this->sudoAllowed($this->wrapperPath())) {
            return $direct;
        }
        if (!$this->wrapperSupportsHostWifi()) {
            $this->refreshWrapper();
        }
        $viaWrapper = $this->execCommand(
            'sudo -n ' . escapeshellarg($this->wrapperPath()) . ' ' . escapeshellarg($this->projectRoot)
            . ' host-wifi ' . escapeshellarg($action)
        );
        if ($viaWrapper['code'] === 0 && $this->wrapperOutputLooksRight($action, $viaWrapper['output'])) {
            return $viaWrapper;
        }
        if (!$this->wrapperSupportsHostWifi()) {
            $this->refreshWrapper();
            $viaWrapper = $this->execCommand(
                'sudo -n ' . escapeshellarg($this->wrapperPath()) . ' ' . escapeshellarg($this->projectRoot)
                . ' host-wifi ' . escapeshellarg($action)
            );
        }

        return $viaWrapper['output'] !== '' ? $viaWrapper : $direct;
    }

    /**
     * @return array{code: int, output: string}
     */
    private function execCommand(string $cmd): array
    {
        $lines = [];
        $code = 0;
        exec($cmd . ' 2>&1', $lines, $code);

        return ['code' => $code, 'output' => trim(implode("\n", $lines))];
    }

    private function sudoAllowed(string $command): bool
    {
        if (!is_file($command)) {
            return false;
        }
        $lines = [];
        $code = 0;
        exec('sudo -n -l ' . escapeshellarg($command) . ' >/dev/null 2>&1', $lines, $code);

        return $code === 0;
    }

    private function wrapperPath(): string
    {
        return '/usr/local/sbin/yarbo-matter-setup';
    }

    private function wrapperSupportsHostWifi(): bool
    {
        $wrapper = $this->wrapperPath();
        if (!is_readable($wrapper)) {
            return false;
        }
        $body = (string) file_get_contents($wrapper);

        return str_contains($body, 'host-wifi');
    }

    private function refreshWrapper(): void
    {
        // The installed helper can already run as root. Invoking it copies the
        // updated script from this panel, including the Pi network command.
        $this->execCommand(
            'sudo -n ' . escapeshellarg($this->wrapperPath()) . ' ' . escapeshellarg($this->projectRoot)
        );
    }

    private function wrapperOutputLooksRight(string $action, string $output): bool
    {
        if ($action !== 'scan') {
            return true;
        }
        $decoded = json_decode($output, true);

        return is_array($decoded) && ($decoded['ok'] ?? false) === true;
    }

    private function helperError(string $output, string $fallback): string
    {
        $output = trim($output);
        if ($output === '') {
            return $fallback;
        }
        if (str_contains($output, 'password is required') || str_contains($output, 'a password is required')) {
            return 'The panel could not get permission to change Wi-Fi. Update the panel from Settings → Updates, then save again.';
        }
        $line = trim(explode("\n", $output)[0]);

        return $line !== '' ? $line : $fallback;
    }

    private function helperPath(): string
    {
        return $this->projectRoot . '/scripts/host_wifi.sh';
    }

    private function isRoot(): bool
    {
        return function_exists('posix_geteuid') && posix_geteuid() === 0;
    }

    private function netPath(string $iface): string
    {
        return $this->sys('/sys/class/net/' . $iface);
    }

    private function sys(string $path): string
    {
        if ($this->sysRoot === '' || $this->sysRoot === '/') {
            return $path;
        }

        return rtrim($this->sysRoot, '/') . $path;
    }

    private function readTrim(string $path): string
    {
        $raw = @file_get_contents($path);
        if (!is_string($raw)) {
            return '';
        }

        return trim($raw);
    }
}

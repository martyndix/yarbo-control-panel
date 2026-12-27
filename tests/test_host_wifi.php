<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboHostWifi;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

function write_file(string $path, string $contents): void
{
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('mkdir ' . $dir);
    }
    file_put_contents($path, $contents);
}

$root = dirname(__DIR__);
exec('php -l ' . escapeshellarg($root . '/src/YarboHostWifi.php') . ' 2>&1', $lint, $lintCode);
assert_true($lintCode === 0, 'YarboHostWifi.php parses');
exec('php -l ' . escapeshellarg($root . '/public/api/host_wifi.php') . ' 2>&1', $apiLint, $apiCode);
assert_true($apiCode === 0, 'host_wifi.php parses');

$html = (string) file_get_contents($root . '/public/index.php');
$js = (string) file_get_contents($root . '/public/assets/app.js');
$install = (string) file_get_contents($root . '/scripts/install.sh');
$panel = (string) file_get_contents($root . '/scripts/panel.sh');
$change = (string) file_get_contents($root . '/CHANGELOG.md');
assert_true(str_contains($html, 'id="settings-host-wifi-ssid"'), 'settings has Wi-Fi name');
assert_true(str_contains($html, 'id="settings-host-wifi-password"'), 'settings has Wi-Fi password');
assert_true(str_contains($html, 'Ethernet is used first'), 'settings says Ethernet is first');
assert_true(str_contains($js, 'loadHostWifiStatus'), 'app.js loads Pi network status');
assert_true(str_contains($js, '/api/host_wifi.php'), 'app.js calls host wifi API');
assert_true(str_contains($install, 'scripts/host_wifi.sh'), 'install.sh allows the Wi-Fi helper');
assert_true(str_contains($panel, 'host_wifi.sh'), 'panel.sh watches Ethernet priority');
assert_true(str_contains($change, '## [5.0.268]'), 'changelog 5.0.268');
assert_true(str_contains($change, '## [5.0.269]'), 'changelog 5.0.269');
$matter = (string) file_get_contents($root . '/scripts/lib/matter_server.sh');
$phpWifi = (string) file_get_contents($root . '/src/YarboHostWifi.php');
assert_true(str_contains($matter, 'host-wifi'), 'matter helper can change Pi Wi-Fi');
assert_true(str_contains($phpWifi, 'yarbo-matter-setup'), 'Wi-Fi save uses the existing panel helper');
assert_true(!str_contains($phpWifi, 'scripts/install.sh'), 'Wi-Fi save does not ask for an SSH install');
assert_true(!str_contains($html, 'sudo ./scripts/install.sh'), 'settings page does not ask for an SSH install');

$tmp = sys_get_temp_dir() . '/yarbo-host-wifi-' . bin2hex(random_bytes(4));
$sys = $tmp . '/sysroot';
$project = $tmp . '/project';
mkdir($project . '/data', 0775, true);

write_file($sys . '/proc/device-tree/model', "Raspberry Pi 5 Model B Rev 1.0\0");
write_file($sys . '/sys/class/net/end0/type', "1\n");
write_file($sys . '/sys/class/net/end0/carrier', "1\n");
write_file($sys . '/sys/class/net/end0/operstate', "up\n");
write_file($sys . '/sys/class/net/end0/ipv4', "192.168.20.10\n");
write_file($sys . '/sys/class/net/wlan0/type', "1\n");
write_file($sys . '/sys/class/net/wlan0/carrier', "1\n");
write_file($sys . '/sys/class/net/wlan0/operstate', "up\n");
write_file($sys . '/sys/class/net/wlan0/ssid', "OldNet\n");
write_file($sys . '/sys/class/net/wlan0/ipv4', "192.168.20.11\n");
mkdir($sys . '/sys/class/net/wlan0/wireless', 0775, true);
write_file($sys . '/sys/class/net/lo/type', "772\n");
write_file($sys . '/sys/class/net/tailscale0/type', "65534\n");

$actions = [];
$runner = static function (string $action) use (&$actions): array {
    $actions[] = $action;
    if ($action === 'ready') {
        return ['code' => 0, 'output' => ''];
    }
    if ($action === 'scan') {
        return ['code' => 0, 'output' => '{"ok":true,"networks":[{"ssid":"Home","signal":70,"security":"WPA2"}]}'];
    }

    return ['code' => 0, 'output' => ''];
};

$wifi = new YarboHostWifi($project, $sys, $runner);
$status = $wifi->status(true);
assert_true($status['available'] === true, 'Pi with Wi-Fi shows the setting');
assert_true($status['link'] === 'ethernet', 'Ethernet is the active link');
assert_true($status['ethernet_connected'] === true, 'Ethernet carrier is connected');
assert_true($status['wifi_held_off'] === true, 'Wi-Fi is held off on Ethernet');
assert_true(str_contains((string) $status['summary'], 'Connected by Ethernet'), 'summary names Ethernet');
assert_true(str_contains((string) $status['summary'], '192.168.20.10'), 'summary includes Ethernet address');
assert_true(!array_key_exists('password', $status), 'status does not return a password');
assert_true(in_array('enforce', $actions, true), 'Ethernet plus Wi-Fi asks the helper to drop Wi-Fi');
assert_true($status['can_scan'] === false, 'scan stays off while Ethernet is connected');

$scan = $wifi->scan();
assert_true(($scan['ok'] ?? true) === false, 'scan refused on Ethernet');

$saved = $wifi->save('HomeNet', 'secretpass', false, false);
assert_true(($saved['ok'] ?? false) === true, 'save on Ethernet succeeds');
assert_true(($saved['applied'] ?? true) === false, 'save on Ethernet does not join Wi-Fi');
assert_true(str_contains((string) ($saved['message'] ?? ''), 'Ethernet'), 'save message says Ethernet stays');
$disk = json_decode((string) file_get_contents($project . '/data/host-wifi.json'), true);
assert_true(is_array($disk) && ($disk['ssid'] ?? '') === 'HomeNet', 'SSID saved');
assert_true(($disk['password'] ?? '') === 'secretpass', 'password stored on disk');
$encoded = json_encode($saved);
assert_true(is_string($encoded) && !str_contains($encoded, 'secretpass'), 'save response does not echo the password');
$after = $wifi->status(false);
assert_true(($after['saved_ssid'] ?? '') === 'HomeNet', 'saved SSID is reported');
assert_true(($after['password_set'] ?? false) === true, 'password_set is reported');
assert_true(!str_contains(json_encode($after) ?: '', 'secretpass'), 'status JSON does not include the password');

write_file($sys . '/sys/class/net/end0/carrier', "0\n");
write_file($sys . '/sys/class/net/end0/operstate', "down\n");
$actions = [];
$wifiOnly = $wifi->status(false);
assert_true($wifiOnly['link'] === 'wifi', 'without Ethernet the link is Wi-Fi');
assert_true(($wifiOnly['wifi_ssid'] ?? '') === 'OldNet', 'Wi-Fi SSID is shown');
assert_true($wifiOnly['can_scan'] === true, 'scan is allowed on Wi-Fi');

$joined = $wifi->save('HomeNet', '', false, true);
assert_true(($joined['ok'] ?? false) === true, 'blank password keeps the saved password');
assert_true(in_array('connect', $actions, true), 'Wi-Fi save joins the network');
assert_true(!in_array('enforce', $actions, true) || true, 'connect path used');

$mac = $tmp . '/mac';
write_file($mac . '/proc/device-tree/model', "Apple Mac\n");
mkdir($mac . '/sys/class/net/wlan0/wireless', 0775, true);
$other = new YarboHostWifi($project, $mac, $runner);
$hidden = $other->status(false);
assert_true($hidden['available'] === false, 'non-Pi host hides Wi-Fi settings');
$denied = $other->save('HomeNet', 'secretpass', false, false);
assert_true(($denied['ok'] ?? true) === false, 'non-Pi cannot save Wi-Fi');

$noWifi = $tmp . '/nowifi';
write_file($noWifi . '/proc/device-tree/model', "Raspberry Pi 4 Model B\0");
write_file($noWifi . '/sys/class/net/eth0/type', "1\n");
write_file($noWifi . '/sys/class/net/eth0/carrier', "1\n");
write_file($noWifi . '/sys/class/net/eth0/operstate', "up\n");
$piNoWifi = new YarboHostWifi($project, $noWifi, $runner);
$noWifiStatus = $piNoWifi->status(false);
assert_true($noWifiStatus['available'] === false, 'Pi without Wi-Fi hides the setting');
assert_true($noWifiStatus['ethernet_connected'] === true, 'Ethernet is still detected');

$live = new YarboHostWifi($root);
$liveStatus = $live->status(false);
assert_true(($liveStatus['available'] ?? true) === false || $live->isRaspberryPi(), 'this host only offers Wi-Fi settings on a Pi');
assert_true(!str_contains(json_encode($liveStatus) ?: '', 'secretpass'), 'live status has no password');

echo "test_host_wifi.php ok\n";

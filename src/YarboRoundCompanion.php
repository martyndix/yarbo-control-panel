<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Optional Round companion features. Each one is a per-device setting.
 * Compact status only includes the lists a turned-on feature needs.
 */
final class YarboRoundCompanion
{
    public const STILL_W = 200;
    public const STILL_H = 150;
    public const ALERT_WINDOW_S = 120;

    public function __construct(private readonly string $projectRoot)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultFeatures(): array
    {
        return [
            'feat_light_level' => true,
            'feat_tv_input' => true,
            'feat_radio' => true,
            'feat_lock_weather' => true,
            'weather_unit' => 'c',
            'feat_lock_room' => true,
            'room_sensor_id' => '',
            'feat_covers' => true,
            'feat_camera' => true,
            'camera_id' => '',
            'camera_when' => 'both',
            'feat_announce_speaker' => true,
            'announce_speaker' => '',
            'feat_timer' => true,
            'timer_minutes' => 10,
            'timer_action' => 'beep',
            'feat_night_clock' => true,
            'night_clock_brightness' => 8,
            'night_clock_follow' => true,
            'night_clock_start' => '22:00',
            'night_clock_end' => '07:00',
            'feat_gesture' => false,
            'gesture' => 'shake',
            'gesture_action' => 'house',
            'feat_vestaboard_note' => true,
            'feat_plug_watts' => true,
            'feat_automation' => true,
            'feat_all_off' => true,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalizeFeatures(array $input): array
    {
        $defaults = self::defaultFeatures();
        $merged = $input + $defaults;
        $bool = static function (mixed $value): bool {
            if (is_bool($value)) {
                return $value;
            }

            return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
        };
        $id = static function (mixed $value): string {
            $text = trim((string) $value);
            if ($text === '' || strlen($text) > 80 || preg_match('/[\x00-\x1F\x7F]/', $text) === 1) {
                return '';
            }

            return $text;
        };
        $hm = static function (mixed $value, string $fallback): string {
            $text = trim((string) $value);
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $text) === 1) {
                return $text;
            }

            return $fallback;
        };
        $unit = strtolower(trim((string) $merged['weather_unit']));
        $when = strtolower(trim((string) $merged['camera_when']));
        $timerAction = strtolower(trim((string) $merged['timer_action']));
        $gesture = strtolower(trim((string) $merged['gesture']));
        $gestureAction = strtolower(trim((string) $merged['gesture_action']));

        return [
            'feat_light_level' => $bool($merged['feat_light_level']),
            'feat_tv_input' => $bool($merged['feat_tv_input']),
            'feat_radio' => $bool($merged['feat_radio']),
            'feat_lock_weather' => $bool($merged['feat_lock_weather']),
            'weather_unit' => $unit === 'f' ? 'f' : 'c',
            'feat_lock_room' => $bool($merged['feat_lock_room']),
            'room_sensor_id' => $id($merged['room_sensor_id']),
            'feat_covers' => $bool($merged['feat_covers']),
            'feat_camera' => $bool($merged['feat_camera']),
            'camera_id' => $id($merged['camera_id']),
            'camera_when' => in_array($when, ['person', 'motion', 'both'], true) ? $when : 'both',
            'feat_announce_speaker' => $bool($merged['feat_announce_speaker']),
            'announce_speaker' => $id($merged['announce_speaker']),
            'feat_timer' => $bool($merged['feat_timer']),
            'timer_minutes' => max(1, min(180, (int) $merged['timer_minutes'])),
            'timer_length' => max(1, min(180, (int) ($merged['timer_length'] ?? $merged['timer_minutes']))),
            'timer_action' => in_array($timerAction, ['flash', 'both'], true) ? $timerAction : ($timerAction === 'off' ? 'both' : 'beep'),
            'feat_night_clock' => $bool($merged['feat_night_clock']),
            'night_clock_brightness' => max(1, min(40, (int) $merged['night_clock_brightness'])),
            'night_clock_follow' => $bool($merged['night_clock_follow']),
            'night_clock_start' => $hm($merged['night_clock_start'], '22:00'),
            'night_clock_end' => $hm($merged['night_clock_end'], '07:00'),
            'feat_gesture' => $bool($merged['feat_gesture']),
            'gesture' => $gesture === 'double_tap' ? 'double_tap' : 'shake',
            'gesture_action' => in_array($gestureAction, ['house', 'radio', 'announce', 'all_off'], true) ? $gestureAction : 'house',
            'feat_vestaboard_note' => $bool($merged['feat_vestaboard_note']),
            'feat_plug_watts' => $bool($merged['feat_plug_watts']),
            'feat_automation' => $bool($merged['feat_automation']),
            'feat_all_off' => $bool($merged['feat_all_off']),
        ];
    }

    /**
     * Lists the settings page uses to customise a Round.
     *
     * @return array<string, mixed>
     */
    public function choices(): array
    {
        return [
            'rooms' => $this->roomSensors(),
            'cameras' => $this->cameras(),
            'speakers' => $this->speakers(),
            'automations' => $this->automations(),
            'stations' => $this->stations(),
        ];
    }

    /**
     * @param array<string, mixed> $prefs
     * @param array<string, mixed> $device
     * @return array<string, mixed>
     */
    public function compactExtras(array $prefs, array $device): array
    {
        $out = [];
        if (!empty($prefs['feat_lock_weather'])) {
            $weather = $this->weather((string) ($prefs['weather_unit'] ?? 'c'));
            if ($weather !== null) {
                $out['round_weather'] = $weather;
            }
        }
        if (!empty($prefs['feat_lock_room'])) {
            $room = $this->roomReading((string) ($prefs['room_sensor_id'] ?? ''), (string) ($prefs['weather_unit'] ?? 'c'));
            if ($room !== null) {
                $out['round_room'] = $room;
            }
        }
        if (!empty($prefs['feat_radio'])) {
            $out['round_stations'] = $this->stations();
            $radio = $this->radioStatus();
            $out['round_radio_station'] = (string) ($radio['station_id'] ?? '');
            $out['round_radio_volume'] = (int) ($radio['volume'] ?? 60);
        }
        if (!empty($prefs['feat_announce_speaker'])) {
            $out['round_speakers'] = $this->speakers();
        }
        if (!empty($prefs['feat_automation'])) {
            $out['round_automations'] = $this->automations();
        }
        if (!empty($prefs['feat_camera'])) {
            $out['round_cameras'] = $this->cameras();
            $alert = $this->cameraAlert($prefs);
            if ($alert !== null) {
                $out['round_camera_alert'] = $alert;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $device
     * @param array<string, mixed> $input
     * @return array<string, mixed>|null null when the command is not a Round extra
     */
    public function command(array $device, array $input): ?array
    {
        $cmd = (string) ($input['command'] ?? '');
        $paper = new YarboPaperDevice($this->projectRoot);
        $prefs = $paper->roundPrefsFor($device);
        $home = new YarboHome($this->projectRoot);

        return match ($cmd) {
            'round_found' => (function () use ($paper, $device): array {
                $paper->clearRoundFind((string) ($device['id'] ?? ''));

                return ['ok' => true, 'command' => 'round_found'];
            })(),
            'home_colour' => $this->need($prefs, 'feat_light_level', function () use ($home, $input): array {
                $id = trim((string) ($input['home_id'] ?? ''));
                $hex = YarboHome::normalizeHexValue((string) ($input['hex'] ?? ''));
                if ($id === '' || $hex === null) {
                    return ['ok' => false, 'error' => 'Pick a light and a colour'];
                }

                return $home->command([
                    'id' => $id,
                    'command' => 'color',
                    'hex' => $hex,
                ]);
            }),
            'home_kelvin' => $this->need($prefs, 'feat_light_level', function () use ($home, $input): array {
                $id = trim((string) ($input['home_id'] ?? ''));
                if ($id === '' || !isset($input['kelvin']) || !is_numeric($input['kelvin'])) {
                    return ['ok' => false, 'error' => 'Pick a light and a colour temperature'];
                }

                return $home->command([
                    'id' => $id,
                    'command' => 'color_temp',
                    'kelvin' => max(1500, min(8000, (int) $input['kelvin'])),
                ]);
            }),
            'home_level' => $this->need($prefs, 'feat_light_level', function () use ($home, $input): array {
                $id = trim((string) ($input['home_id'] ?? ''));
                if ($id === '' || !isset($input['brightness']) || !is_numeric($input['brightness'])) {
                    return ['ok' => false, 'error' => 'Pick a light and a level'];
                }

                return $home->command([
                    'id' => $id,
                    'command' => 'brightness',
                    'brightness' => max(1, min(100, (int) $input['brightness'])),
                ]);
            }),
            'home_cover' => $this->need($prefs, 'feat_covers', function () use ($home, $input): array {
                $id = trim((string) ($input['home_id'] ?? ''));
                $action = strtolower(trim((string) ($input['home_action'] ?? '')));
                if ($id === '' || !in_array($action, ['open', 'close', 'stop', 'position'], true)) {
                    return ['ok' => false, 'error' => 'Unsupported cover command'];
                }
                $payload = ['id' => $id, 'command' => $action];
                if ($action === 'position') {
                    if (!isset($input['open_pct']) || !is_numeric($input['open_pct'])) {
                        return ['ok' => false, 'error' => 'Pick how far to open'];
                    }
                    $payload['open_pct'] = max(0, min(100, (int) $input['open_pct']));
                }

                return $home->command($payload);
            }),
            'home_all_off' => $this->need($prefs, 'feat_all_off', function () use ($home, $device): array {
                return $this->allOff($home, (string) ($device['id'] ?? ''));
            }),
            'round_automation' => $this->need($prefs, 'feat_automation', function () use ($input): array {
                return (new YarboHomeAutomations($this->projectRoot))->runNow((string) ($input['automation_id'] ?? ''));
            }),
            'vestaboard_note' => $this->need($prefs, 'feat_vestaboard_note', function () use ($input): array {
                return (new YarboVestaboard($this->projectRoot))->sendRoundNote((string) ($input['text'] ?? ''));
            }),
            'radio_play' => $this->need($prefs, 'feat_radio', function () use ($device, $input, $prefs): array {
                return $this->radioPlay($device, $input, $prefs);
            }),
            'round_timer' => $this->need($prefs, 'feat_timer', function () use ($paper, $device, $input): array {
                if (!isset($input['timer_minutes']) || !is_numeric($input['timer_minutes'])) {
                    return ['ok' => false, 'error' => 'Pick a timer length'];
                }
                $saved = $paper->saveRoundPrefs((string) ($device['id'] ?? ''), [
                    'timer_length' => max(1, min(180, (int) $input['timer_minutes'])),
                ]);
                if (!($saved['ok'] ?? false)) {
                    return ['ok' => false, 'error' => (string) ($saved['error'] ?? 'Could not save the timer')];
                }

                return [
                    'ok' => true,
                    'timer_minutes' => (int) ($saved['round_prefs']['timer_length'] ?? 10),
                    'timer_length' => (int) ($saved['round_prefs']['timer_length'] ?? 10),
                ];
            }),
            'radio_volume' => $this->need($prefs, 'feat_radio', function () use ($device, $input): array {
                if (!isset($input['volume']) || !is_numeric($input['volume'])) {
                    return ['ok' => false, 'error' => 'Pick a volume from 0 to 100'];
                }
                $radio = $this->radio();

                return $radio->setVolume([
                    'volume' => max(0, min(100, (int) $input['volume'])),
                    'targets' => [YarboRoundAudio::withPrefix((string) ($device['id'] ?? ''))],
                ]);
            }),
            default => null,
        };
    }

    /**
     * RGB565 still for the Round, same layout as the logo.
     */
    public function stillPixels(string $cameraId): ?string
    {
        $cameraId = trim($cameraId);
        if ($cameraId === '') {
            return null;
        }
        try {
            $jpeg = (new YarboUnifi($this->projectRoot))->snapshotJpeg($cameraId, false);
        } catch (\Throwable) {
            return null;
        }
        if ($jpeg === '' || !function_exists('imagecreatefromstring')) {
            return null;
        }
        $src = @imagecreatefromstring($jpeg);
        if ($src === false) {
            return null;
        }
        $dst = imagecreatetruecolor(self::STILL_W, self::STILL_H);
        if ($dst === false) {
            imagedestroy($src);

            return null;
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, self::STILL_W, self::STILL_H, imagesx($src), imagesy($src));
        imagedestroy($src);
        $out = 'RLG1' . pack('vv', self::STILL_W, self::STILL_H);
        for ($y = 0; $y < self::STILL_H; $y++) {
            for ($x = 0; $x < self::STILL_W; $x++) {
                $c = imagecolorat($dst, $x, $y);
                $r = ($c >> 16) & 0xFF;
                $g = ($c >> 8) & 0xFF;
                $b = $c & 0xFF;
                $out .= pack('v', (($r >> 3) << 11) | (($g >> 2) << 5) | ($b >> 3));
            }
        }
        imagedestroy($dst);

        return $out;
    }

    /**
     * @param array<string, mixed> $prefs
     * @param callable(): array<string, mixed> $run
     * @return array<string, mixed>
     */
    private function need(array $prefs, string $flag, callable $run): array
    {
        if (empty($prefs[$flag])) {
            return ['ok' => false, 'error' => 'That Round option is turned off'];
        }

        return $run();
    }

    /**
     * @return array<string, mixed>
     */
    private function allOff(YarboHome $home, string $tabletId): array
    {
        $errors = [];
        $turned = 0;
        foreach ($home->paperItems($tabletId) as $item) {
            $kind = (string) ($item['kind'] ?? '');
            if (!in_array($kind, ['light', 'plug', 'switch'], true) || empty($item['on'])) {
                continue;
            }
            $result = $home->command(['id' => (string) $item['id'], 'command' => 'off']);
            if ($result['ok'] ?? false) {
                $turned++;
            } else {
                $errors[] = (string) ($result['error'] ?? 'failed');
            }
        }
        if ($errors !== [] && $turned === 0) {
            return ['ok' => false, 'error' => $errors[0]];
        }

        return ['ok' => true, 'turned_off' => $turned];
    }

    /**
     * @param array<string, mixed> $device
     * @param array<string, mixed> $input
     * @param array<string, mixed> $prefs
     * @return array<string, mixed>
     */
    private function radioPlay(array $device, array $input, array $prefs): array
    {
        $station = trim((string) ($input['station_id'] ?? ''));
        if ($station === '') {
            return ['ok' => false, 'error' => 'Pick a radio station'];
        }
        $volume = isset($input['volume']) && is_numeric($input['volume'])
            ? max(0, min(100, (int) $input['volume']))
            : (int) ($prefs['volume'] ?? 60);
        $target = YarboRoundAudio::withPrefix((string) ($device['id'] ?? ''));

        return $this->radio()->play([
            'station_id' => $station,
            'targets' => [$target],
            'volume' => $volume,
        ]);
    }

    /**
     * @return array{temp: string, label: string}|null
     */
    private function weather(string $unit): ?array
    {
        $coords = (new YarboHomeAutomations($this->projectRoot))->resolveCoords();
        $lat = isset($coords['latitude']) && is_numeric($coords['latitude']) ? (float) $coords['latitude'] : null;
        $lon = isset($coords['longitude']) && is_numeric($coords['longitude']) ? (float) $coords['longitude'] : null;
        try {
            $weather = (new YarboWeather($this->projectRoot))->forCoords($lat, $lon);
        } catch (\Throwable) {
            return null;
        }
        $temp = $weather['temp_c'] ?? null;
        if (!($weather['ok'] ?? false) || !is_numeric($temp)) {
            return null;
        }
        $c = (float) $temp;
        $shown = $unit === 'f' ? (int) round($c * 9 / 5 + 32) : (int) round($c);
        $label = trim((string) ($weather['label'] ?? ''));

        return [
            'temp' => $shown . ($unit === 'f' ? 'F' : 'C'),
            'label' => $label !== '' ? $label : 'Outside',
        ];
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function roomSensors(): array
    {
        $out = [];
        foreach ($this->sensorRows() as $row) {
            $out[] = ['id' => $row['id'], 'name' => $row['name']];
            if (count($out) >= 16) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return array{name: string, temp: string}|null
     */
    private function roomReading(string $wanted, string $unit): ?array
    {
        $rows = $this->sensorRows($unit);
        if ($rows === []) {
            return null;
        }
        $pick = $rows[0];
        if ($wanted !== '') {
            foreach ($rows as $row) {
                if ($row['id'] === $wanted) {
                    $pick = $row;
                    break;
                }
            }
        }

        return ['name' => $pick['name'], 'temp' => $pick['temp']];
    }

    /**
     * @return list<array{id: string, name: string, temp: string}>
     */
    private function sensorRows(string $unit = 'c'): array
    {
        $home = new YarboHome($this->projectRoot);
        $store = $home->load();
        $hidden = array_fill_keys($store['hidden'] ?? [], true);
        $rows = [];
        foreach ($home->paperClimateDevices() as $device) {
            if (!is_array($device)) {
                continue;
            }
            $id = trim((string) ($device['id'] ?? ''));
            if ($id === '' || isset($hidden[$id])) {
                continue;
            }
            $temp = $device['temperature'] ?? $device['local_temperature'] ?? $device['temp'] ?? null;
            if (!is_numeric($temp)) {
                continue;
            }
            $kind = strtolower((string) ($device['kind'] ?? ''));
            if (!in_array($kind, ['sensor', 'heater', ''], true) && !isset($device['temperature'])) {
                continue;
            }
            $name = YarboHub::normalizeDisplayName((string) ($store['names'][$id] ?? $device['name'] ?? $id), 24) ?: $id;
            $c = (float) $temp;
            $shown = $unit === 'f' ? (int) round($c * 9 / 5 + 32) : (int) round($c);
            $rows[] = [
                'id' => $id,
                'name' => $name,
                'temp' => $shown . ($unit === 'f' ? 'F' : 'C'),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function cameras(): array
    {
        $out = [];
        try {
            $rows = (new YarboUnifi($this->projectRoot))->allRows();
        } catch (\Throwable) {
            return [];
        }
        foreach ($rows as $row) {
            if (!is_array($row) || (string) ($row['kind'] ?? '') !== YarboUnifi::KIND_CAMERA) {
                continue;
            }
            $id = trim((string) ($row['native_id'] ?? ''));
            if ($id === '') {
                $parsed = YarboUnifi::parseHomeId((string) ($row['id'] ?? ''));
                $id = is_array($parsed) ? (string) ($parsed['native_id'] ?? '') : '';
            }
            $name = trim((string) ($row['name'] ?? ''));
            if ($id === '' || $name === '') {
                continue;
            }
            $out[] = ['id' => $id, 'name' => $name];
            if (count($out) >= 12) {
                break;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $prefs
     * @return array{id: string, name: string, kind: string, at: int}|null
     */
    private function cameraAlert(array $prefs): ?array
    {
        $when = (string) ($prefs['camera_when'] ?? 'both');
        $wanted = trim((string) ($prefs['camera_id'] ?? ''));
        $names = [];
        foreach ($this->cameras() as $camera) {
            $names[$camera['id']] = $camera['name'];
        }
        try {
            $detections = (new YarboUnifi($this->projectRoot))->protectCameraDetections();
        } catch (\Throwable) {
            return null;
        }
        $best = null;
        $now = time();
        foreach ($detections as $nativeId => $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (string) $nativeId;
            if ($wanted !== '' && $id !== $wanted) {
                continue;
            }
            $kind = '';
            $at = 0;
            if (($when === 'person' || $when === 'both') && !empty($row['person'])) {
                $stamp = (int) ($row['detect_person_at'] ?? 0);
                if ($stamp > $at) {
                    $at = $stamp;
                    $kind = 'person';
                }
            }
            if (($when === 'motion' || $when === 'both') && !empty($row['motion'])) {
                $stamp = (int) ($row['motion_at'] ?? 0);
                if ($stamp > $at) {
                    $at = $stamp;
                    $kind = 'motion';
                }
            }
            if ($kind === '' || $at <= 0 || ($now - $at) > self::ALERT_WINDOW_S) {
                continue;
            }
            if ($best === null || $at > $best['at']) {
                $best = [
                    'id' => $id,
                    'name' => $names[$id] ?? 'Camera',
                    'kind' => $kind,
                    'at' => $at,
                ];
            }
        }

        return $best;
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function speakers(): array
    {
        $out = [];
        try {
            $slice = $this->radio()->dashboardSlice();
        } catch (\Throwable) {
            return [];
        }
        foreach ($slice['speakers'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            if ($id === '' || $name === '') {
                continue;
            }
            $out[] = ['id' => $id, 'name' => $name];
            if (count($out) >= 12) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function stations(): array
    {
        $out = [];
        try {
            $rows = $this->radio()->stations();
        } catch (\Throwable) {
            return [];
        }
        foreach ($rows as $row) {
            $id = trim((string) ($row['id'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            if ($id === '' || $name === '') {
                continue;
            }
            $out[] = ['id' => $id, 'name' => $name];
            if (count($out) >= 8) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function automations(): array
    {
        $out = [];
        try {
            $rows = (new YarboHomeAutomations($this->projectRoot))->publicList();
        } catch (\Throwable) {
            return [];
        }
        foreach ($rows as $row) {
            if (!is_array($row) || empty($row['enabled'])) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            if ($id === '' || $name === '') {
                continue;
            }
            $out[] = ['id' => $id, 'name' => $name];
            if (count($out) >= 8) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function radioStatus(): array
    {
        try {
            return $this->radio()->status();
        } catch (\Throwable) {
            return [];
        }
    }

    private function radio(): YarboUnifiRadio
    {
        return new YarboUnifiRadio($this->projectRoot, new YarboUnifi($this->projectRoot));
    }
}

<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Radio Player output for Round companions.
 *
 * The panel decodes radio and announcements to 22.05 kHz mono PCM. Each Round
 * device fetches short chunks through /api/device.php, so playback works on the
 * home network and through remote access without opening another port.
 */
final class YarboRoundAudio
{
    public const ID_PREFIX = 'round:';
    public const RATE = 22050;
    public const BYTES_PER_SECOND = self::RATE * 2;
    public const AIRPLAY_PORT = 8790;
    public const MIN_FIRMWARE = '1.1.0';

    public const FLAG_ACTIVE = 1;
    public const FLAG_CLIP = 2;
    public const FLAG_EOF = 4;
    public const FLAG_ANNOUNCE = 8;

    private const RING_HEADER = 32;
    private const CHUNK = self::BYTES_PER_SECOND * 2;

    private string $root;

    public function __construct(string $root)
    {
        $this->root = rtrim($root, '/');
    }

    public static function isRoundId(string $id): bool
    {
        return str_starts_with(strtolower(trim($id)), self::ID_PREFIX);
    }

    public static function stripPrefix(string $id): string
    {
        $id = trim($id);

        return self::isRoundId($id) ? substr($id, strlen(self::ID_PREFIX)) : $id;
    }

    public static function withPrefix(string $id): string
    {
        $native = self::stripPrefix($id);

        return $native === '' ? '' : self::ID_PREFIX . $native;
    }

    /**
     * @param list<string> $ids
     * @return list<string>
     */
    public static function filterRoundIds(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $id = (string) $id;
            if (self::isRoundId($id)) {
                $full = self::withPrefix($id);
                if ($full !== '' && !in_array($full, $out, true)) {
                    $out[] = $full;
                }
            }
        }

        return $out;
    }

    public static function firmwareSupportsAudio(string $version): bool
    {
        if (!preg_match('/^(\d+(?:\.\d+)*)/', trim($version), $m)) {
            return false;
        }

        return version_compare($m[1], self::MIN_FIRMWARE, '>=');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function speakerRows(): array
    {
        $rows = [];
        foreach ($this->devices() as $device) {
            $id = (string) ($device['id'] ?? '');
            $rows[] = [
                'id' => self::withPrefix($id),
                'native_id' => self::withPrefix($id),
                'name' => (string) ($device['name'] ?? 'Round'),
                'kind' => 'round',
                'model' => 'Round AMOLED',
                'has_speaker' => true,
                'available' => !empty($device['online']),
                'audio_ready' => self::firmwareSupportsAudio((string) ($device['fw_reported'] ?? '')),
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function devices(): array
    {
        if (!is_file($this->root . '/data/papermono-devices.json')) {
            return [];
        }
        $out = [];
        foreach ((new YarboPaperDevice($this->root))->roundSpeakers() as $device) {
            $out[$device['id']] = $device;
        }

        return $out;
    }

    /**
     * Split requested Round targets into usable ones and reasons for the rest.
     *
     * @param list<string> $ids
     * @return array{ids: list<string>, errors: list<string>}
     */
    public function usable(array $ids): array
    {
        $devices = $this->devices();
        $ok = [];
        $errors = [];
        foreach (self::filterRoundIds($ids) as $id) {
            $device = $devices[self::stripPrefix($id)] ?? null;
            if ($device === null) {
                $errors[] = 'That Round device is no longer paired';
                continue;
            }
            $name = (string) ($device['name'] ?? 'Round');
            if (!self::firmwareSupportsAudio((string) ($device['fw_reported'] ?? ''))) {
                $errors[] = $name . ' needs Round firmware ' . YarboPaperDevice::FIRMWARE_VERSION_ROUND . ' to play audio';
                continue;
            }
            $ok[] = $id;
        }

        return ['ids' => $ok, 'errors' => $errors];
    }

    public function directory(): string
    {
        $base = is_dir('/dev/shm') && is_writable('/dev/shm') ? '/dev/shm' : sys_get_temp_dir();
        $dir = $base . '/yarbo-round-audio-' . substr(sha1($this->root), 0, 10);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        return $dir;
    }

    /**
     * Start a new playback session.
     *
     * @return array{ok: bool, error?: string, session?: array<string, mixed>}
     */
    public function start(string $ffmpeg, string $source, string $mode): array
    {
        $this->stop();
        $dir = $this->directory();
        $id = random_int(1, 0x7FFFFFFF);
        $file = $dir . '/' . $id . '.pcm';

        if ($mode === 'clip') {
            $cmd = escapeshellarg($ffmpeg)
                . ' -nostdin -hide_banner -loglevel error -y -i ' . escapeshellarg($source)
                . ' -vn -ac 1 -ar ' . self::RATE . ' -t 600 -f s16le ' . escapeshellarg($file)
                . ' 2>&1';
            $output = [];
            $code = 0;
            exec($cmd, $output, $code);
            clearstatcache(true, $file);
            if ($code !== 0 || !is_file($file) || filesize($file) < 2) {
                @unlink($file);

                return ['ok' => false, 'error' => 'Could not decode audio for Round'];
            }

            return ['ok' => true, 'session' => [
                'id' => $id,
                'mode' => 'clip',
                'file' => $file,
                'pid' => 0,
                'seconds' => filesize($file) / self::BYTES_PER_SECOND,
            ]];
        }

        $script = $this->root . '/scripts/round_audio.py';
        if (!is_file($script)) {
            return ['ok' => false, 'error' => 'Round audio helper is missing'];
        }
        $input = $mode === 'airplay'
            ? ' --udp ' . self::AIRPLAY_PORT
            : ' --ffmpeg ' . escapeshellarg($ffmpeg) . ' --url ' . escapeshellarg($source);
        $log = $this->root . '/data/round-audio.log';
        $pid = (int) trim((string) shell_exec(
            'nohup python3 ' . escapeshellarg($script) . ' --out ' . escapeshellarg($file) . $input
            . ' >' . escapeshellarg($log) . ' 2>&1 </dev/null & echo $!'
        ));
        $deadline = microtime(true) + 1.5;
        while ($pid > 0 && microtime(true) < $deadline) {
            clearstatcache(true, $file);
            if (is_file($file) && filesize($file) > self::RING_HEADER) {
                break;
            }
            if (!self::pidAlive($pid)) {
                break;
            }
            usleep(50000);
        }
        if ($pid <= 0 || !self::pidAlive($pid)) {
            @unlink($file);

            return ['ok' => false, 'error' => 'Could not start Round audio'];
        }

        return ['ok' => true, 'session' => [
            'id' => $id,
            'mode' => 'live',
            'file' => $file,
            'pid' => $pid,
        ]];
    }

    /**
     * @param array<string, mixed>|null $session
     */
    public static function alive(?array $session): bool
    {
        if (!is_array($session) || empty($session['id'])) {
            return false;
        }
        $file = (string) ($session['file'] ?? '');
        if ($file === '' || !is_file($file)) {
            return false;
        }
        if (($session['mode'] ?? '') === 'clip') {
            return true;
        }

        return self::pidAlive((int) ($session['pid'] ?? 0));
    }

    public static function pidAlive(int $pid): bool
    {
        if ($pid <= 1) {
            return false;
        }
        $cmdline = @file_get_contents('/proc/' . $pid . '/cmdline');
        if (is_string($cmdline)) {
            return str_contains($cmdline, 'round_audio.py');
        }
        if (is_dir('/proc/self')) {
            return false;
        }

        return function_exists('posix_kill') && @posix_kill($pid, 0);
    }

    public function stop(): void
    {
        $dir = $this->directory();
        foreach (glob('/proc/[0-9]*/cmdline') ?: [] as $path) {
            $cmdline = @file_get_contents($path);
            if (!is_string($cmdline) || !str_contains($cmdline, 'round_audio.py') || !str_contains($cmdline, $dir . '/')) {
                continue;
            }
            $pid = (int) basename(dirname($path));
            if ($pid > 1 && $pid !== getmypid()) {
                exec('kill ' . $pid . ' 2>/dev/null');
                $deadline = microtime(true) + 1.0;
                while (self::pidAlive($pid) && microtime(true) < $deadline) {
                    usleep(50000);
                }
                if (self::pidAlive($pid)) {
                    exec('kill -9 ' . $pid . ' 2>/dev/null');
                }
            }
        }
        foreach (glob($dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
    }

    /**
     * @param array<string, mixed> $session
     */
    public function markDone(array $session, string $deviceId): void
    {
        $id = (int) ($session['id'] ?? 0);
        if ($id > 0) {
            @touch($this->directory() . '/' . $id . '.done-' . preg_replace('/[^A-Za-z0-9_-]/', '', $deviceId));
        }
    }

    /**
     * @param array<string, mixed> $session
     */
    public function isDone(array $session, string $deviceId): bool
    {
        $id = (int) ($session['id'] ?? 0);

        return $id > 0 && is_file($this->directory() . '/' . $id . '.done-' . preg_replace('/[^A-Za-z0-9_-]/', '', $deviceId));
    }

    public static function idleFrame(): string
    {
        return self::frame(0, 0, 0, 0, '', '');
    }

    /**
     * Build one audio response for a device.
     *
     * @param array<string, mixed> $session
     */
    public function chunk(array $session, int $clientSession, int $pos, int $volume, string $name, bool $announce, bool $peek = false): string
    {
        $id = (int) ($session['id'] ?? 0);
        $file = (string) ($session['file'] ?? '');
        $clip = ($session['mode'] ?? '') === 'clip';
        $flags = self::FLAG_ACTIVE | ($clip ? self::FLAG_CLIP : 0) | ($announce ? self::FLAG_ANNOUNCE : 0);
        if ($peek && $clientSession === $id) {
            return self::frame($flags, $volume, $id, $pos, $name, '');
        }
        $fh = @fopen($file, 'rb');
        if ($fh === false) {
            return self::idleFrame();
        }
        $pos = max(0, $pos) & ~1;
        $fresh = $clientSession !== $id;

        if ($clip) {
            $size = (int) (fstat($fh)['size'] ?? 0) & ~1;
            $start = $fresh ? 0 : min($pos, $size);
            $len = min(self::CHUNK, $size - $start);
            fseek($fh, $start);
            $data = $len > 0 ? (string) fread($fh, $len) : '';
            fclose($fh);
            if ($start + strlen($data) >= $size) {
                $flags |= self::FLAG_EOF;
            }

            return self::frame($flags, $volume, $id, $start, $name, $data);
        }

        $header = (string) fread($fh, self::RING_HEADER);
        if (strlen($header) < self::RING_HEADER || substr($header, 0, 4) !== 'RAU1') {
            fclose($fh);

            return self::frame($flags, $volume, $id, 0, $name, '');
        }
        $h = unpack('Vrate/Pwritten/Vcapacity/Vflags', substr($header, 4, 20));
        $written = (int) $h['written'] & ~1;
        $capacity = (int) $h['capacity'];
        if ($capacity <= 0) {
            fclose($fh);

            return self::idleFrame();
        }
        $live = max(0, $written - self::BYTES_PER_SECOND) & ~1;
        $oldest = max(0, $written - $capacity + self::BYTES_PER_SECOND);
        $start = $fresh ? $live : $pos;
        if ($start < $oldest || $start > $written || $written - $start > self::BYTES_PER_SECOND * 8) {
            $start = $live;
        }
        $len = min(self::CHUNK, $written - $start);
        $data = '';
        if ($len > 0) {
            $at = $start % $capacity;
            $first = min($len, $capacity - $at);
            fseek($fh, self::RING_HEADER + $at);
            $data = (string) fread($fh, $first);
            if ($first < $len) {
                fseek($fh, self::RING_HEADER);
                $data .= (string) fread($fh, $len - $first);
            }
        }
        fclose($fh);

        return self::frame($flags, $volume, $id, $start, $name, $data);
    }

    /**
     * Frame: 'RAU1', u8 flags, u8 volume, u16 rate, u32 session, u64 pos,
     * u32 length, u16 name length, name, PCM.
     */
    public static function frame(int $flags, int $volume, int $session, int $pos, string $name, string $data): string
    {
        $name = substr($name, 0, 64);

        return 'RAU1'
            . pack('CCvVPV', $flags, max(0, min(100, $volume)), self::RATE, $session, $pos, strlen($data))
            . pack('v', strlen($name))
            . $name
            . $data;
    }
}

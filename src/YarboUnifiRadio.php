<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Protect talkback radio → camera/reader speakers (HA-style media_player).
 */
final class YarboUnifiRadio
{
    /** Seconds a Round device gets to fetch and finish an announcement. */
    private const ROUND_CLIP_GRACE = 12;

    /** Prevent status() → play() → stop() → status() from re-entering resume. */
    private bool $resumingRadio = false;

    /** Same-request nesting for withRadioLock (flock is not re-entrant). */
    private int $radioLockDepth = 0;

    /** @var resource|null */
    private $radioLockFh = null;

    /** Rate-limit HomePod heal attempts across status polls. */
    private static float $lastHomepodHealAt = 0.0;

    public function __construct(
        private readonly string $projectRoot,
        private readonly YarboUnifi $unifi,
    ) {
    }

    public function defaultsPath(): string
    {
        return $this->projectRoot . '/src/defaults/unifi-radio-stations.json';
    }

    public function stationsPath(): string
    {
        return $this->projectRoot . '/data/unifi-radio-stations.json';
    }

    public function statePath(): string
    {
        return $this->projectRoot . '/data/unifi-radio-state.json';
    }

    /**
     * @return list<array{id: string, name: string, url: string, format: string}>
     */
    public function defaultStations(): array
    {
        return $this->normalizeStations($this->readJsonFile($this->defaultsPath()));
    }

    /**
     * @return list<array{id: string, name: string, url: string, format: string}>
     */
    public function stations(): array
    {
        if (!is_file($this->stationsPath())) {
            $defaults = $this->defaultStations();
            $this->writeStations($defaults);

            return $defaults;
        }

        return $this->normalizeStations($this->readJsonFile($this->stationsPath()));
    }

    /**
     * @param list<mixed>|array<string, mixed> $raw
     * @return list<array{id: string, name: string, url: string, format: string}>
     */
    public function saveStations(array $raw): array
    {
        $stations = $this->normalizeStations($raw);
        $this->writeStations($stations);

        return $stations;
    }

    /**
     * @return list<array{id: string, name: string, url: string, format: string}>
     */
    public function restoreDefaultStations(): array
    {
        $defaults = $this->defaultStations();
        $this->writeStations($defaults);

        return $defaults;
    }

    /**
     * @return array{playing: bool, station_id: ?string, station_name: ?string, targets: list<string>, active_targets: list<string>, volume: int, error: ?string, started_at: ?int, ends_at: ?int}
     */
    public function status(): array
    {
        $state = $this->loadState();
        $alive = [];
        foreach ($state['streams'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $pid = (int) ($row['pid'] ?? 0);
            if ($pid > 0 && $this->pidAlive($pid)) {
                $alive[] = $row;
            }
        }

        $homepodTargets = [];
        if (is_array($state['homepod_targets'] ?? null)) {
            foreach ($state['homepod_targets'] as $id) {
                $id = trim((string) $id);
                if ($id !== '') {
                    $homepodTargets[] = $id;
                }
            }
        }
        $homepodAlive = $homepodTargets !== [];
        $roundActive = $this->activeRoundTargets($state);
        $roundAlive = $roundActive !== [];

        // AirPlay fan-out blocks on an empty FIFO forever — never treat it as Playing
        // unless a real client session is active (play-begins hook / TCP watcher).
        // Grace: play_ends / flaky ss can flicker for several seconds between tracks
        // and during the initial handshake — do not tear the bridge down yet.
        // status() only clears Playing here — never kill processes (page-load polls
        // used to stop radio when session flicker looked like client-gone).
        if (
            trim((string) ($state['station_id'] ?? '')) === 'airplay'
            && (!empty($state['playing']) || $alive !== [] || $homepodAlive)
        ) {
            $airplay = new YarboPanelAirPlay($this->projectRoot);
            if (!$airplay->clientIsPresent()) {
                $sess = $airplay->session();
                $goneFor = time() - (int) ($sess['updated_at'] ?? 0);
                if ($goneFor < 0 || $goneFor >= 15) {
                    $airplay->markSessionActive(false);
                    $state['playing'] = false;
                    // Keep station_id airplay + streams so an explicit Stop / new Play
                    // can still clean up; do not kill from status.
                    $this->writeState($state);
                }
            }
        }

        $endsAt = isset($state['ends_at']) ? (int) $state['ends_at'] : 0;
        $stationIdNow = trim((string) ($state['station_id'] ?? ''));
        $isAnnounce = $stationIdNow === 'announce';
        // ends_at is only for Announcement clips. A leftover ends_at on a normal station
        // (after announce / setTargets / volume) made every status poll "time out" and
        // call Homepod stop_all — that cut radio when Safari reloaded the panel.
        if (!$isAnnounce && $endsAt > 0) {
            $state['ends_at'] = null;
            $endsAt = 0;
            $this->writeState($state);
        }
        // HomePod-only announcements with a missing ends_at used to stay Playing forever
        // (no local ffmpeg pid to reap). Bound them from started_at.
        if ($isAnnounce && $homepodAlive && $endsAt <= 0) {
            $startedAt = (int) ($state['started_at'] ?? 0);
            $endsAt = $startedAt > 0 ? $startedAt + 45 : time();
            $state['ends_at'] = $endsAt;
            $this->writeState($state);
        }
        if ($isAnnounce && $roundAlive && $endsAt <= 0) {
            $startedAt = (int) ($state['started_at'] ?? 0);
            $clipSeconds = (float) ($state['round_session']['seconds'] ?? 30);
            $endsAt = ($startedAt > 0 ? $startedAt : time()) + (int) ceil($clipSeconds) + self::ROUND_CLIP_GRACE;
            $state['ends_at'] = $endsAt;
            $this->writeState($state);
        }
        if ($isAnnounce && $roundAlive && $alive === [] && $this->roundClipFinished($state, $roundActive, $homepodAlive)) {
            $endsAt = time();
        }
        $announceTimedOut = $isAnnounce && $endsAt > 0 && time() >= $endsAt;
        // Finite clips (Announcement) must return to Idle when ffmpeg exits or ends_at passes.
        // HomePod-only radio stays Playing while homepod_targets is set (no local ffmpeg pid).
        $markedPlaying = !empty($state['playing']);
        $trackedGone = $alive === [] && !$homepodAlive && !$roundAlive && $markedPlaying;
        // Safari (and other phones) reload the panel often; that kicks several status()
        // polls at once. status() must not kill radio — only Stop / Speakers-off /
        // announce timeout / AirPlay client-gone may. A false-negative pid check plus
        // an orphan reap was cutting Classic FM when the tab came back.
        $liveFfmpeg = $trackedGone && !$announceTimedOut && !$isAnnounce
            ? $this->listPanelRadioFfmpegPids()
            : [];
        if ($trackedGone && $liveFfmpeg !== []) {
            $adopted = [];
            $oldRows = is_array($state['streams'] ?? null) ? $state['streams'] : [];
            foreach ($liveFfmpeg as $i => $pid) {
                $cam = '';
                if (isset($oldRows[$i]) && is_array($oldRows[$i])) {
                    $cam = trim((string) ($oldRows[$i]['camera_id'] ?? ''));
                }
                if ($cam === '' || $cam === 'orphan') {
                    $cam = 'stream-' . ($i + 1);
                }
                $adopted[] = ['camera_id' => $cam, 'pid' => $pid];
            }
            $state['streams'] = $adopted;
            $state['playing'] = true;
            $this->writeState($state);
            $alive = $adopted;
        } elseif ($announceTimedOut || ($trackedGone && $isAnnounce)) {
            // Announcement ended (or timed out) — stop streams and maybe resume radio.
            // Never pass null to Homepod::stop from here (that is stop_all).
            if ($announceTimedOut && $alive !== []) {
                foreach ($alive as $row) {
                    $pid = (int) ($row['pid'] ?? 0);
                    if ($pid > 1) {
                        $this->killPidTree($pid);
                    }
                }
            }
            if ($homepodTargets !== []) {
                YarboHomepod::fromEnv($this->projectRoot)->stop($homepodTargets);
                $this->stopHomepodBridgeHttp();
            }
            if (!empty($state['round_session'])) {
                $this->roundAudio()->stop();
            }
            $state['round_targets'] = [];
            $state['round_session'] = null;
            $roundActive = [];
            $roundAlive = false;
            $wasAnnounce = $isAnnounce;
            $resume = is_array($state['resume_after'] ?? null) ? $state['resume_after'] : null;
            $state['playing'] = false;
            $state['streams'] = [];
            $state['homepod_targets'] = [];
            $state['ends_at'] = null;
            $state['resume_after'] = null;
            $state['error'] = $state['error'] ?? null;
            $this->writeState($state);
            $alive = [];
            $homepodTargets = [];
            $homepodAlive = false;

            if (
                !$this->resumingRadio
                && $wasAnnounce
                && $this->resumeAfterLooksValid($resume)
            ) {
                $this->resumingRadio = true;
                try {
                    $replay = $this->resumeAfterPlayback($resume);
                    if (($replay['ok'] ?? false) && is_array($replay['radio'] ?? null)) {
                        return $replay['radio'];
                    }
                } finally {
                    $this->resumingRadio = false;
                }
                $state = $this->loadState();
            }
        } elseif ($trackedGone) {
            // Radio station: tracked pids gone and no live ffmpeg found — mark Idle only.
            // Do not reap here (see note above). Explicit Stop cleans orphans.
            $state['playing'] = false;
            $state['streams'] = [];
            $state['ends_at'] = null;
            $this->writeState($state);
            $alive = [];
        } elseif (count($alive) !== count($state['streams'])) {
            $state['streams'] = $alive;
            $state['playing'] = $alive !== [] || $homepodAlive || $roundAlive;
            if ($alive === [] && !$homepodAlive && !$roundAlive) {
                $state['ends_at'] = null;
            }
            $this->writeState($state);
        }

        // Re-read after possible writes above.
        $homepodAlive = is_array($state['homepod_targets'] ?? null) && $state['homepod_targets'] !== [];

        // Do not reap orphans from status(). Page-load polls used to kill live radio
        // when a tracked pid looked dead. Stop() / Speakers-off / recover_speed reap.

        // Drop HomePods the agent is no longer streaming, and restart missing ones
        // (rate-limited) so a dropped RAOP session does not leave the UI "Playing"
        // while the room is silent.
        $state = $this->reconcileHomepodPlayback($state);

        $aliveIds = array_values(array_map(
            static fn (array $r): string => (string) ($r['camera_id'] ?? ''),
            $alive
        ));
        $savedTargets = [];
        if (is_array($state['targets'] ?? null)) {
            foreach ($state['targets'] as $id) {
                $id = trim((string) $id);
                if ($id !== '') {
                    $savedTargets[] = $id;
                }
            }
        }
        // Keep last chosen speakers for the UI while Idle; only fall back to live
        // streams when nothing was saved yet.
        $targets = $savedTargets !== [] ? array_values(array_unique($savedTargets)) : $aliveIds;

        $homepodActive = [];
        if (is_array($state['homepod_targets'] ?? null)) {
            foreach ($state['homepod_targets'] as $id) {
                $id = trim((string) $id);
                if ($id !== '') {
                    $homepodActive[] = $id;
                }
            }
        }

        return [
            'playing' => (!empty($state['playing']) && ($alive !== [] || $roundActive !== [])) || $homepodActive !== [],
            'station_id' => isset($state['station_id']) ? (string) $state['station_id'] : null,
            'station_name' => isset($state['station_name']) ? (string) $state['station_name'] : null,
            'targets' => $targets,
            'active_targets' => array_values(array_unique(array_merge($aliveIds, $homepodActive, $roundActive))),
            'homepod_targets' => $homepodActive,
            'round_targets' => $roundActive,
            'volume' => max(0, min(100, (int) ($state['volume'] ?? 60))),
            'error' => isset($state['error']) && is_string($state['error']) && $state['error'] !== ''
                ? $state['error']
                : null,
            'started_at' => isset($state['started_at']) ? (int) $state['started_at'] : null,
            'ends_at' => isset($state['ends_at']) && (int) $state['ends_at'] > 0
                ? (int) $state['ends_at']
                : null,
        ];
    }

    /**
     * Align homepod_targets with the agent, and restart silent pods for live radio.
     *
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private function reconcileHomepodPlayback(array $state): array
    {
        if ($this->resumingRadio || !YarboHomepod::isEnabled()) {
            return $state;
        }
        $stationId = trim((string) ($state['station_id'] ?? ''));
        $wantedNative = YarboHomepod::filterHomepodIds(
            is_array($state['targets'] ?? null) ? $state['targets'] : []
        );
        $tracked = [];
        if (is_array($state['homepod_targets'] ?? null)) {
            foreach ($state['homepod_targets'] as $id) {
                $native = YarboHomepod::stripPrefix(trim((string) $id));
                if ($native !== '') {
                    $tracked[] = $native;
                }
            }
        }
        $tracked = array_values(array_unique($tracked));
        if ($wantedNative === [] && $tracked === []) {
            return $state;
        }

        $hp = YarboHomepod::fromEnv($this->projectRoot);
        $live = $hp->playingNativeIds();
        // Agent blip — leave tracked HomePods alone so a slow status does not
        // wipe Playing mid-station.
        if ($live === null) {
            return $state;
        }
        $alivePrefixed = [];
        foreach ($live as $native) {
            if (in_array($native, $wantedNative, true) || in_array($native, $tracked, true)) {
                $alivePrefixed[] = YarboHomepod::withPrefix($native);
            }
        }
        $alivePrefixed = array_values(array_unique($alivePrefixed));

        $contentUrl = trim((string) ($state['station_url'] ?? ''));
        $canHeal = !empty($state['playing'])
            && $stationId !== ''
            && $stationId !== 'announce'
            && $stationId !== 'airplay'
            && preg_match('#^https?://#i', $contentUrl) === 1
            && $wantedNative !== [];
        $missing = $canHeal ? array_values(array_diff($wantedNative, $live)) : [];

        $trackedPrefixed = array_values(array_map(
            static fn (string $id): string => YarboHomepod::withPrefix($id),
            $tracked
        ));
        sort($trackedPrefixed);
        $sortedAlive = $alivePrefixed;
        sort($sortedAlive);
        $changed = $trackedPrefixed !== $sortedAlive;

        if ($missing !== [] && (microtime(true) - self::$lastHomepodHealAt) >= 30.0) {
            self::$lastHomepodHealAt = microtime(true);
            $volume = max(0, min(100, (int) ($state['volume'] ?? 60)));
            $result = $hp->streamToMany($missing, $contentUrl, $volume);
            foreach ($result['started'] as $id) {
                $alivePrefixed[] = YarboHomepod::withPrefix(YarboHomepod::stripPrefix((string) $id));
            }
            $alivePrefixed = array_values(array_unique($alivePrefixed));
            if (($result['errors'] ?? []) !== []) {
                $state['error'] = implode('; ', $result['errors']);
            } elseif ($alivePrefixed !== []) {
                $state['error'] = null;
            }
            $changed = true;
        }

        if ($changed) {
            $state['homepod_targets'] = $alivePrefixed;
            $this->writeState($state);
        }

        return $state;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function play(array $input): array
    {
        if (!$this->unifi->speakersEnabled()) {
            return ['ok' => false, 'error' => 'Speakers are turned off in Settings → UniFi'];
        }
        $ffmpeg = $this->unifi->ffmpegPath();
        if ($ffmpeg === '') {
            return ['ok' => false, 'error' => 'ffmpeg is not installed on this panel'];
        }

        $stationId = trim((string) ($input['station_id'] ?? $input['station'] ?? ''));
        if ($stationId === 'airplay') {
            return $this->playAirplay($input);
        }
        $customUrl = trim((string) ($input['url'] ?? ''));
        $station = null;
        foreach ($this->stations() as $row) {
            if ($row['id'] === $stationId) {
                $station = $row;
                break;
            }
        }
        if ($station === null && $customUrl !== '') {
            $station = [
                'id' => 'custom',
                'name' => 'Custom stream',
                'url' => $customUrl,
                'format' => $this->guessFormat($customUrl),
            ];
        }
        if ($station === null && $stationId === 'announce') {
            $clip = trim((string) ($input['clip_path'] ?? $this->loadState()['station_url'] ?? ''));
            if ($clip !== '' && is_file($clip)) {
                return $this->playLocalClip($clip, $input, 'Announcement');
            }
        }
        if ($station === null) {
            return ['ok' => false, 'error' => 'Pick a radio station'];
        }

        $targets = $this->normalizeTargetIds($input['targets'] ?? $input['speakers'] ?? []);
        if ($targets === []) {
            return ['ok' => false, 'error' => 'Pick at least one speaker'];
        }

        $volume = array_key_exists('volume', $input)
            ? max(0, min(100, (int) $input['volume']))
            : max(0, min(100, (int) ($this->loadState()['volume'] ?? 60)));

        // Radio station takes the speakers — stop advertising AirPlay so a late
        // client connect cannot yank talkback away from the station.
        (new YarboPanelAirPlay($this->projectRoot))->stopReceiver();

        return $this->startStreams(
            $ffmpeg,
            (string) $station['url'],
            false,
            (string) $station['id'],
            (string) $station['name'],
            $targets,
            $volume,
            null,
        );
    }

    /**
     * Play a short browser-recorded clip to the ticked speakers (talkback).
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $upload from $_FILES['audio']
     * @return array<string, mixed>
     */
    public function playAnnounce(array $input, array $upload): array
    {
        if (!$this->unifi->speakersEnabled()) {
            return ['ok' => false, 'error' => 'Speakers are turned off in Settings → UniFi'];
        }
        $ffmpeg = $this->unifi->ffmpegPath();
        if ($ffmpeg === '') {
            return ['ok' => false, 'error' => 'ffmpeg is not installed on this panel'];
        }

        $targets = $this->normalizeTargetIds($input['targets'] ?? $input['speakers'] ?? []);
        if ($targets === []) {
            $rawTargets = $input['targets'] ?? null;
            if (is_string($rawTargets) && $rawTargets !== '') {
                $decoded = json_decode($rawTargets, true);
                $targets = $this->normalizeTargetIds(is_array($decoded) ? $decoded : []);
            }
        }
        if ($targets === []) {
            return ['ok' => false, 'error' => 'Pick at least one speaker'];
        }

        $saved = $this->storeAnnounceUpload($upload);
        if (!($saved['ok'] ?? false)) {
            return ['ok' => false, 'error' => (string) ($saved['error'] ?? 'Could not save recording')];
        }
        $clipPath = (string) $saved['path'];

        $volume = array_key_exists('volume', $input)
            ? max(0, min(100, (int) $input['volume']))
            : max(0, min(100, (int) ($this->loadState()['volume'] ?? 60)));

        return $this->playLocalClip($clipPath, [
            'targets' => $targets,
            'volume' => $volume,
        ], 'Announcement');
    }

    /**
     * Play a WAV recorded on a Round device through the Radio Player speakers.
     *
     * @return array<string, mixed>
     */
    public function playRoundAnnounce(string $wav, string $fromName = '', string $speaker = ''): array
    {
        if (!$this->unifi->speakersEnabled()) {
            return ['ok' => false, 'error' => 'Speakers are turned off in Settings → UniFi'];
        }
        $ffmpeg = $this->unifi->ffmpegPath();
        if ($ffmpeg === '') {
            return ['ok' => false, 'error' => 'ffmpeg is not installed on this panel'];
        }
        $bad = $this->roundWavError($wav);
        if ($bad !== null) {
            return ['ok' => false, 'error' => $bad];
        }

        $speaker = trim($speaker);
        $targets = $speaker !== ''
            ? $this->normalizeTargetIds([$speaker])
            : $this->normalizeTargetIds($this->status()['targets'] ?? []);
        if ($targets === [] && $speaker === '') {
            $targets = $this->readySpeakerIds();
        }
        if ($targets === []) {
            return ['ok' => false, 'error' => 'No speakers are available for announcements'];
        }

        $dir = $this->projectRoot . '/data/unifi-announce';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'error' => 'Could not create announce folder'];
        }
        $path = $dir . '/clip-' . bin2hex(random_bytes(8)) . '.wav';
        if (@file_put_contents($path, $wav) === false) {
            return ['ok' => false, 'error' => 'Could not save recording'];
        }

        $volume = max(0, min(100, (int) ($this->loadState()['volume'] ?? 60)));
        $name = trim($fromName) !== '' ? trim($fromName) : 'Announcement';

        return $this->playLocalClip($path, [
            'targets' => $targets,
            'volume' => $volume,
        ], $name);
    }

    private function roundWavError(string $wav): ?string
    {
        $size = strlen($wav);
        if ($size < 44 || $size > 3_000_000) {
            return 'Recording must be a short WAV clip';
        }
        if (substr($wav, 0, 4) !== 'RIFF' || substr($wav, 8, 4) !== 'WAVE') {
            return 'Recording must be a WAV file';
        }
        $at = 12;
        $fmt = null;
        $dataBytes = 0;
        while ($at + 8 <= $size) {
            $id = substr($wav, $at, 4);
            $len = unpack('V', substr($wav, $at + 4, 4))[1] ?? 0;
            $at += 8;
            if ($len < 0 || $at + $len > $size) {
                return 'Recording WAV is incomplete';
            }
            if ($id === 'fmt ' && $len >= 16) {
                $fmt = unpack('vformat/vchannels/Vrate/Vbytes/valign/vbits', substr($wav, $at, 16));
            } elseif ($id === 'data') {
                $dataBytes = $len;
            }
            $at += $len + ($len & 1);
        }
        if (!is_array($fmt) || (int) $fmt['format'] !== 1 || (int) $fmt['bits'] !== 16) {
            return 'Recording must be 16-bit PCM';
        }
        $channels = (int) $fmt['channels'];
        $rate = (int) $fmt['rate'];
        if ($channels < 1 || $channels > 2 || $rate < 8000 || $rate > 48000) {
            return 'Recording sample rate is not supported';
        }
        if ($dataBytes < (int) ($rate * $channels * 2 * 0.4)) {
            return 'Hold longer to talk';
        }

        return null;
    }

    /** @return list<string> */
    private function readySpeakerIds(): array
    {
        $ids = [];
        foreach ($this->dashboardSlice()['speakers'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? $row['native_id'] ?? ''));
            if ($id === '') {
                continue;
            }
            if (($row['kind'] ?? '') === 'round' && empty($row['audio_ready'])) {
                continue;
            }
            $ids[] = $id;
        }

        return $this->normalizeTargetIds($ids);
    }

    /**
     * Bridge AirPlay FIFO PCM → Protect talkback (one ffmpeg, multi UDP).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    /**
     * Advertise AirPlay on the LAN and remember speakers — never mark Playing here.
     * Talkback starts only from play-begins / TCP-watch hooks when a device streams.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function armAirplay(array $input): array
    {
        if (!$this->unifi->speakersEnabled()) {
            return ['ok' => false, 'error' => 'Speakers are turned off in Settings → UniFi'];
        }
        $ffmpeg = $this->unifi->ffmpegPath();
        if ($ffmpeg === '') {
            return ['ok' => false, 'error' => 'ffmpeg is not installed on this panel'];
        }

        $targets = $this->normalizeTargetIds($input['targets'] ?? $input['speakers'] ?? []);
        if ($targets === []) {
            $status = $this->status();
            $targets = $this->normalizeTargetIds($status['targets'] ?? []);
        }
        if ($targets === []) {
            return ['ok' => false, 'error' => 'Pick at least one speaker'];
        }

        $volume = array_key_exists('volume', $input)
            ? max(0, min(100, (int) $input['volume']))
            : max(0, min(100, (int) ($this->loadState()['volume'] ?? 60)));

        $airplay = new YarboPanelAirPlay($this->projectRoot);
        $airplay->saveBridge($targets, $volume, true);
        $airplay->markSessionActive(false);

        // Stop any current station/fanout; receiver restart is handled by ensure().
        $this->withRadioLock(function () use ($targets, $volume): void {
            $prevClip = (string) ($this->loadState()['clip_path'] ?? '');
            $this->stopLocked(false);
            if ($prevClip !== '' && is_file($prevClip)) {
                @unlink($prevClip);
            }
            // Idle until a device connects (session play-begins hook and/or TCP watcher).
            $state = $this->loadState();
            $state['playing'] = false;
            $state['station_id'] = null;
            $state['station_name'] = null;
            $state['station_url'] = null;
            $state['streams'] = [];
            $state['targets'] = $targets;
            $state['volume'] = $volume;
            $state['ends_at'] = null;
            $state['resume_after'] = null;
            $state['error'] = null;
            $this->writeState($state);
        });

        $ensured = $airplay->ensure();
        if (!($ensured['ok'] ?? false) || empty($ensured['running'])) {
            $airplay->clearBridge();

            return [
                'ok' => false,
                'error' => (string) ($ensured['error'] ?? $ensured['message'] ?? 'AirPlay receiver did not start'),
                'radio' => $this->status(),
                'airplay' => $airplay->status(),
            ];
        }

        return [
            'ok' => true,
            'error' => null,
            'radio' => $this->status(),
            'airplay' => $airplay->status(),
        ];
    }

    /**
     * Start FIFO → talkback fan-out (client active, announcement resume, or classic).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function playAirplay(array $input): array
    {
        if (!$this->unifi->speakersEnabled()) {
            return ['ok' => false, 'error' => 'Speakers are turned off in Settings → UniFi'];
        }
        $ffmpeg = $this->unifi->ffmpegPath();
        if ($ffmpeg === '') {
            return ['ok' => false, 'error' => 'ffmpeg is not installed on this panel'];
        }

        $airplay = new YarboPanelAirPlay($this->projectRoot);
        $bridge = $airplay->bridge();

        $targets = $this->normalizeTargetIds($input['targets'] ?? $input['speakers'] ?? []);
        if ($targets === []) {
            $targets = $this->normalizeTargetIds($bridge['targets']);
        }
        if ($targets === []) {
            $status = $this->status();
            $targets = $this->normalizeTargetIds($status['targets'] ?? []);
        }
        if ($targets === []) {
            return ['ok' => false, 'error' => 'Pick at least one speaker', 'airplay' => $airplay->status()];
        }

        $volume = array_key_exists('volume', $input)
            ? max(0, min(100, (int) $input['volume']))
            : ($bridge['volume'] > 0 ? $bridge['volume'] : max(0, min(100, (int) ($this->loadState()['volume'] ?? 60))));

        $airplay->saveBridge($targets, $volume, true);

        $ensureReceiver = !array_key_exists('ensure_receiver', $input)
            || YarboHub::asBool($input['ensure_receiver'] ?? true);
        if ($ensureReceiver) {
            $ensured = $airplay->ensure();
            if (!($ensured['ok'] ?? false) || empty($ensured['running'])) {
                return [
                    'ok' => false,
                    'error' => (string) ($ensured['error'] ?? $ensured['message'] ?? 'AirPlay receiver did not start'),
                    'airplay' => $airplay->status(),
                ];
            }
        } elseif (!$airplay->status()['running']) {
            return [
                'ok' => false,
                'error' => 'AirPlay receiver is not running',
                'airplay' => $airplay->status(),
            ];
        }

        $fifo = $airplay->fifoPath();
        if (!file_exists($fifo)) {
            @mkdir(dirname($fifo), 0755, true);
            @posix_mkfifo($fifo, 0666);
            if (!file_exists($fifo)) {
                @shell_exec('mkfifo -m 666 ' . escapeshellarg($fifo) . ' 2>/dev/null');
            }
        }
        if (!file_exists($fifo)) {
            return ['ok' => false, 'error' => 'AirPlay audio FIFO missing', 'airplay' => $airplay->status()];
        }

        $protectIds = YarboHomepod::filterProtectIds($targets);
        $homepodIds = YarboHomepod::filterHomepodIds($targets);

        foreach ($protectIds as $cameraId) {
            $this->unifi->setCameraSpeakerVolume($cameraId, $volume);
        }

        $sessions = [];
        $errors = [];
        foreach ($protectIds as $cameraId) {
            $session = $this->unifi->createTalkbackSession($cameraId);
            if (!($session['ok'] ?? false)) {
                $errors[] = (string) ($session['error'] ?? 'talkback failed') . ' (' . $cameraId . ')';
                continue;
            }
            $sessions[] = [
                'camera_id' => $cameraId,
                'talkback_url' => (string) ($session['url'] ?? ''),
                'codec' => (string) ($session['codec'] ?? 'aac'),
                'sampling_rate' => (int) ($session['sampling_rate'] ?? 22050),
            ];
        }
        $roundCheck = $this->roundAudio()->usable($targets);
        $roundIds = $roundCheck['ids'];
        $errors = array_merge($errors, $roundCheck['errors']);
        if ($sessions === [] && $homepodIds === [] && $roundIds === []) {
            return [
                'ok' => false,
                'error' => $errors !== [] ? implode('; ', $errors) : 'No speakers started',
                'airplay' => $airplay->status(),
            ];
        }

        $sessionMeta = $airplay->session();
        $client = trim((string) ($sessionMeta['client_name'] ?? ''));
        $displayName = $client !== '' ? $client : 'AirPlay';
        $homepodCount = count($homepodIds);

        // Hold the radio lock across stop → spawn → writeState so status() cannot
        // reap the new fan-out pid as an "orphan" before it is tracked.
        return $this->withRadioLock(function () use (
            $airplay,
            $ffmpeg,
            $fifo,
            $sessions,
            $volume,
            $homepodCount,
            $homepodIds,
            $errors,
            $displayName,
            $targets,
            $roundIds,
        ): array {
            $prevClip = (string) ($this->loadState()['clip_path'] ?? '');
            $this->stopLocked(false);
            if ($prevClip !== '' && is_file($prevClip)) {
                @unlink($prevClip);
            }

            $roundSession = null;
            if ($roundIds !== []) {
                $started = $this->roundAudio()->start($ffmpeg, '', 'airplay');
                if ($started['ok']) {
                    $roundSession = $started['session'];
                } else {
                    $errors[] = (string) ($started['error'] ?? 'Could not start Round audio');
                    $roundIds = [];
                }
            }
            $pid = $this->spawnAirplayFanout($ffmpeg, $fifo, $sessions, $volume, $homepodCount, $roundSession !== null);
            if ($pid <= 0) {
                if ($roundSession !== null) {
                    $this->roundAudio()->stop();
                }
                return [
                    'ok' => false,
                    'error' => 'Could not start AirPlay → speaker bridge (see data/unifi-radio-airplay.log)',
                    'airplay' => $airplay->status(),
                ];
            }

            $streams = [];
            foreach ($sessions as $row) {
                $streams[] = [
                    'camera_id' => $row['camera_id'],
                    'pid' => $pid,
                    'talkback_url' => $row['talkback_url'],
                    'codec' => $row['codec'],
                ];
            }
            // HomePod-only bridge still tracks the shared ffmpeg pid so Stop/status can reap it.
            if ($sessions === [] && ($homepodCount > 0 || $roundSession !== null)) {
                $streams[] = [
                    'camera_id' => 'homepod-bridge',
                    'pid' => $pid,
                    'talkback_url' => '',
                    'codec' => 'mp3',
                ];
            }

            $localErrors = $errors;
            $homepodTargets = [];
            if ($homepodCount > 0) {
                // Each HomePod gets its own loopback PCM UDP port; start them together.
                usleep(300000);
                $hp = YarboHomepod::fromEnv($this->projectRoot);
                $items = [];
                foreach ($homepodIds as $i => $nativeId) {
                    $items[] = [
                        'id' => $nativeId,
                        'source' => $this->homepodBridgeUrl((int) $i),
                        'volume' => $volume,
                    ];
                }
                $hpResult = $hp->streamManyItems($items);
                foreach ($hpResult['errors'] as $err) {
                    $localErrors[] = $err;
                }
                foreach ($hpResult['started'] as $id) {
                    $homepodTargets[] = $id;
                }
            }

            $state = [
                'playing' => true,
                'station_id' => 'airplay',
                'station_name' => $displayName,
                'station_url' => $fifo,
                'clip_path' => null,
                'volume' => $volume,
                'streams' => $streams,
                'homepod_targets' => $homepodTargets,
                'round_targets' => $roundIds,
                'round_session' => $roundSession,
                'targets' => $targets,
                'started_at' => time(),
                'ends_at' => null,
                'resume_after' => null,
                'error' => $localErrors !== [] ? implode('; ', $localErrors) : null,
            ];
            $this->writeState($state);
            // Session active flag is owned by play-begins / TCP watcher — do not set it here.

            return [
                'ok' => true,
                'error' => null,
                'warning' => $localErrors !== [] ? implode('; ', $localErrors) : null,
                'radio' => $this->status(),
                'airplay' => $airplay->status(),
            ];
        });
    }

    /**
     * shairport-sync play begins / TCP client seen — start talkback fan-out if armed.
     *
     * @return array<string, mixed>
     */
    public function onAirplayClientActive(): array
    {
        $airplay = new YarboPanelAirPlay($this->projectRoot);
        $bridge = $airplay->bridge();
        if (!$bridge['armed']) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'not armed', 'airplay' => $airplay->status()];
        }
        $state = $this->loadState();
        // Don't interrupt an announcement; resume_after already points at AirPlay.
        if (trim((string) ($state['station_id'] ?? '')) === 'announce' && !empty($state['playing'])) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'announce playing', 'airplay' => $airplay->status()];
        }
        if (
            !empty($state['playing'])
            && trim((string) ($state['station_id'] ?? '')) === 'airplay'
            && is_array($state['streams'] ?? null)
            && $state['streams'] !== []
        ) {
            // Already bridging — refresh client name in status if known.
            $client = trim((string) ($airplay->session()['client_name'] ?? ''));
            if ($client !== '') {
                $state['station_name'] = $client;
                $this->writeState($state);
            }

            return ['ok' => true, 'skipped' => true, 'reason' => 'already playing', 'radio' => $this->status(), 'airplay' => $airplay->status()];
        }

        return $this->playAirplay([
            'targets' => $bridge['targets'],
            'volume' => $bridge['volume'],
            'ensure_receiver' => false,
        ]);
    }

    /**
     * shairport-sync left active state — defer fan-out teardown.
     *
     * Brief play_ends / TCP flicker during handshake used to call stop() here,
     * which killed the FIFO reader and SIGPIPE'd shairport (AirPlay off after a
     * blip of sound). Session is already marked inactive by the bridge CLI;
     * status() tears the bridge down only after the client-gone grace window.
     *
     * @return array<string, mixed>
     */
    public function onAirplayClientInactive(): array
    {
        $airplay = new YarboPanelAirPlay($this->projectRoot);
        $state = $this->loadState();
        $stationId = trim((string) ($state['station_id'] ?? ''));
        // Announcement owns the speakers; leave resume_after alone.
        if ($stationId === 'announce') {
            return [
                'ok' => true,
                'skipped' => true,
                'reason' => 'announce',
                'radio' => $this->status(),
                'airplay' => $airplay->status(),
            ];
        }

        return [
            'ok' => true,
            'deferred' => $stationId === 'airplay',
            'radio' => $this->status(),
            'airplay' => $airplay->status(),
        ];
    }

    /**
     * Stop talkback bridge and optionally the AirPlay LAN receiver.
     *
     * @return array<string, mixed>
     */
    public function stopAirplay(bool $stopReceiver = true): array
    {
        $stop = $this->stop(true);
        $airplay = new YarboPanelAirPlay($this->projectRoot);
        $recv = $stopReceiver ? $airplay->stopReceiver() : $airplay->status();
        if (!$stopReceiver) {
            $airplay->markSessionActive(false);
        }

        return [
            'ok' => (bool) ($stop['ok'] ?? false),
            'radio' => $stop['radio'] ?? $this->status(),
            'airplay' => $recv,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function playLocalClip(string $clipPath, array $input, string $name): array
    {
        $ffmpeg = $this->unifi->ffmpegPath();
        if ($ffmpeg === '') {
            return ['ok' => false, 'error' => 'ffmpeg is not installed on this panel'];
        }
        if (!is_file($clipPath)) {
            return ['ok' => false, 'error' => 'Recording file missing'];
        }
        $targets = $this->normalizeTargetIds($input['targets'] ?? $input['speakers'] ?? []);
        if ($targets === []) {
            return ['ok' => false, 'error' => 'Pick at least one speaker'];
        }
        $volume = array_key_exists('volume', $input)
            ? max(0, min(100, (int) $input['volume']))
            : max(0, min(100, (int) ($this->loadState()['volume'] ?? 60)));

        // Capture the live station before stop() so we can restart it when the clip ends.
        $resumeAfter = $this->captureResumeAfter();

        return $this->startStreams(
            $ffmpeg,
            $clipPath,
            true,
            'announce',
            $name,
            $targets,
            $volume,
            $clipPath,
            $resumeAfter,
        );
    }

    /**
     * Restart the station / AirPlay bridge captured before an announcement.
     *
     * @param array{station_id: string, url: string, targets: list<string>, volume: int} $resume
     * @return array<string, mixed>
     */
    private function resumeAfterPlayback(array $resume): array
    {
        $resumeId = (string) ($resume['station_id'] ?? '');
        if ($resumeId === 'airplay') {
            $airplay = new YarboPanelAirPlay($this->projectRoot);
            $targets = $this->normalizeTargetIds($resume['targets'] ?? []);
            $volume = max(0, min(100, (int) ($resume['volume'] ?? 60)));
            $airplay->saveBridge($targets, $volume, true);
            // If the Apple device dropped during the announcement, stay Available
            // (waiting) instead of showing Playing with a silent FIFO reader.
            if (!$airplay->clientIsPresent()) {
                return [
                    'ok' => true,
                    'skipped' => true,
                    'radio' => $this->status(),
                    'airplay' => $airplay->status(),
                ];
            }

            return $this->playAirplay([
                'targets' => $targets,
                'volume' => $volume,
                'ensure_receiver' => false,
            ]);
        }

        return $this->play([
            'station_id' => $resumeId,
            'url' => (string) ($resume['url'] ?? ''),
            'targets' => $resume['targets'] ?? [],
            'volume' => $resume['volume'] ?? 60,
        ]);
    }

    /**
     * @return array{station_id: string, url: string, targets: list<string>, volume: int}|null
     */
    private function captureResumeAfter(): ?array
    {
        $state = $this->loadState();
        $existing = is_array($state['resume_after'] ?? null) ? $state['resume_after'] : null;
        $stationId = trim((string) ($state['station_id'] ?? ''));
        if ($stationId === '' || $stationId === 'announce') {
            // Stacked announcements keep the original station / AirPlay resume.
            return $this->resumeAfterLooksValid($existing) ? $existing : null;
        }
        // AirPlay bridge is resumable after Announcement (receiver stays up).

        $alive = false;
        foreach ($state['streams'] ?? [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            if ($this->pidAlive((int) ($row['pid'] ?? 0))) {
                $alive = true;
                break;
            }
        }
        if (!$alive && empty($state['playing'])) {
            return null;
        }

        $targets = [];
        if (is_array($state['targets'] ?? null)) {
            foreach ($state['targets'] as $id) {
                $id = trim((string) $id);
                if ($id !== '') {
                    $targets[] = $id;
                }
            }
        }
        if ($targets === []) {
            foreach ($state['streams'] ?? [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $id = trim((string) ($row['camera_id'] ?? ''));
                if ($id !== '') {
                    $targets[] = $id;
                }
            }
        }
        $targets = array_values(array_unique($targets));
        if ($targets === []) {
            return null;
        }

        return [
            'station_id' => $stationId,
            'url' => trim((string) ($state['station_url'] ?? '')),
            'targets' => $targets,
            'volume' => max(0, min(100, (int) ($state['volume'] ?? 60))),
        ];
    }

    /**
     * @param mixed $resume
     */
    private function resumeAfterLooksValid(mixed $resume): bool
    {
        if (!is_array($resume)) {
            return false;
        }
        $stationId = trim((string) ($resume['station_id'] ?? ''));
        if ($stationId === '' || $stationId === 'announce') {
            return false;
        }
        $targets = $this->normalizeTargetIds($resume['targets'] ?? []);

        return $targets !== [];
    }

    /**
     * @param list<array{camera_id: string, talkback_url: string, codec: string, sampling_rate: int}> $sessions
     */
    private function spawnAirplayFanout(
        string $ffmpeg,
        string $fifo,
        array $sessions,
        int $volume,
        int $homepodCount = 0,
        bool $round = false,
    ): int {
        $homepodCount = max(0, $homepodCount);
        if ($sessions === [] && $homepodCount < 1 && !$round) {
            return 0;
        }
        $volume = max(0, min(100, $volume));
        $gain = number_format($volume / 100, 4, '.', '');
        $n = count($sessions);
        if ($n + $homepodCount < 1 && !$round) {
            return 0;
        }

        // Protect needs mono@22050 AAC; HomePods need clean stereo@44100 PCM.
        // Split before the Protect downmix so HomePod audio is not garbled, and
        // use UDP (not FIFOs) so a missing/slow HomePod cannot backpressure the
        // whole fanout and stall every other speaker.
        $filterParts = ['[0:a]volume=' . $gain . '[vol]'];
        if ($round) {
            // Round applies volume on the device, so it takes the untouched signal.
            $roundChain = 'pan=mono|c0=0.5*c0+0.5*c1,aresample=' . YarboRoundAudio::RATE . '[rd0]';
            if ($n + $homepodCount < 1) {
                $filterParts = ['[0:a]' . $roundChain];
            } else {
                $filterParts = ['[0:a]asplit=2[src][rd_src]', '[src]volume=' . $gain . '[vol]', '[rd_src]' . $roundChain];
            }
        }
        if ($n + $homepodCount < 1) {
            // Round only.
        } elseif ($n > 0 && $homepodCount > 0) {
            $filterParts[] = '[vol]asplit=2[pr_src][hp_src]';
            $prLabels = [];
            for ($i = 0; $i < $n; $i++) {
                $prLabels[] = '[a' . $i . ']';
            }
            $filterParts[] = '[pr_src]pan=mono|c0=0.5*c0+0.5*c1,aresample=22050,asplit='
                . $n . implode('', $prLabels);
            $hpLabels = [];
            for ($i = 0; $i < $homepodCount; $i++) {
                $hpLabels[] = '[hm' . $i . ']';
            }
            if ($homepodCount === 1) {
                $filterParts[] = '[hp_src]anull[hm0]';
            } else {
                $filterParts[] = '[hp_src]asplit=' . $homepodCount . implode('', $hpLabels);
            }
        } elseif ($n > 0) {
            $prLabels = [];
            for ($i = 0; $i < $n; $i++) {
                $prLabels[] = '[a' . $i . ']';
            }
            $filterParts[] = '[vol]pan=mono|c0=0.5*c0+0.5*c1,aresample=22050,asplit='
                . $n . implode('', $prLabels);
        } else {
            $hpLabels = [];
            for ($i = 0; $i < $homepodCount; $i++) {
                $hpLabels[] = '[hm' . $i . ']';
            }
            if ($homepodCount === 1) {
                $filterParts[] = '[vol]anull[hm0]';
            } else {
                $filterParts[] = '[vol]asplit=' . $homepodCount . implode('', $hpLabels);
            }
        }
        $filter = implode(';', $filterParts);

        $log = $this->projectRoot . '/data/unifi-radio-airplay.log';
        @file_put_contents($log, '');
        $ff = escapeshellarg($ffmpeg);
        $fifoEsc = escapeshellarg($fifo);
        $logEsc = escapeshellarg($log);
        $filterEsc = escapeshellarg($filter);
        $cmd = "{$ff} -nostdin -hide_banner -loglevel warning"
            . " -f s16le -ar 44100 -ac 2 -i {$fifoEsc}"
            . " -filter_complex {$filterEsc}";
        foreach ($sessions as $i => $row) {
            $parsed = parse_url((string) ($row['talkback_url'] ?? ''));
            $host = (string) ($parsed['host'] ?? '');
            $port = (int) ($parsed['port'] ?? 7004);
            if ($host === '') {
                return 0;
            }
            $udp = escapeshellarg('udp://' . $host . ':' . $port);
            $cmd .= ' -map "[a' . $i . ']" -c:a aac -profile:a aac_low -b:a 32k -f adts ' . $udp;
        }
        if ($homepodCount > 0) {
            @file_put_contents($this->homepodBridgePidPath(), '');
            for ($i = 0; $i < $homepodCount; $i++) {
                // Raw stereo PCM — agent encodes MP3 for RAOP. UDP = no FIFO stall.
                $udpHp = escapeshellarg($this->homepodBridgeUdp((int) $i));
                $cmd .= ' -map "[hm' . $i . ']" -c:a pcm_s16le -f s16le ' . $udpHp;
            }
        }
        if ($round) {
            $udpRound = escapeshellarg('udp://127.0.0.1:' . YarboRoundAudio::AIRPLAY_PORT . '?pkt_size=1400');
            $cmd .= ' -map "[rd0]" -c:a pcm_s16le -f s16le ' . $udpRound;
        }
        // Hold the AirPlay FIFO open RDWR so ffmpeg can open the input even before
        // shairport writes — otherwise open(O_RDONLY) blocks forever.
        $inner = 'exec 3<>' . $fifoEsc . '; exec ' . $cmd;
        $full = 'nohup bash -c ' . escapeshellarg($inner) . ' > ' . $logEsc . ' 2>&1 & echo $!';
        $pid = (int) trim((string) shell_exec($full));
        if ($pid <= 1) {
            return 0;
        }
        if ($homepodCount > 0) {
            @file_put_contents($this->homepodBridgePidPath(), (string) $pid);
        }
        usleep(400000);
        if (!$this->pidAlive($pid)) {
            return 0;
        }

        return $pid;
    }

    private function homepodBridgePort(): int
    {
        $port = (int) (getenv('YARBO_HOMEPOD_BRIDGE_PORT') ?: 8768);

        return $port > 0 ? $port : 8768;
    }

    private function homepodBridgeUdp(int $index = 0): string
    {
        return 'udp://127.0.0.1:' . ($this->homepodBridgePort() + max(0, $index)) . '?pkt_size=1400';
    }

    private function homepodBridgeUrl(int $index = 0): string
    {
        // Agent understands pcm:… and opens the UDP as s16le 44100 stereo.
        return 'pcm:s16le:44100:2:' . $this->homepodBridgeUdp($index);
    }

    private function homepodBridgePidPath(): string
    {
        return $this->projectRoot . '/data/homepod/bridge-http.pid';
    }

    private function stopHomepodBridgeHttp(): void
    {
        $pf = $this->homepodBridgePidPath();
        // Fanout pid is shared with talkback — do not kill it here; stop() already kills streams.
        @unlink($pf);
    }

    /**
     * @param list<string> $targets
     * @param array{station_id: string, url: string, targets: list<string>, volume: int}|null $resumeAfter
     * @return array<string, mixed>
     */
    private function startStreams(
        string $ffmpeg,
        string $contentUrl,
        bool $localFile,
        string $stationId,
        string $stationName,
        array $targets,
        int $volume,
        ?string $clipPath,
        ?array $resumeAfter = null,
    ): array {
        return $this->withRadioLock(function () use (
            $ffmpeg,
            $contentUrl,
            $localFile,
            $stationId,
            $stationName,
            $targets,
            $volume,
            $clipPath,
            $resumeAfter,
        ): array {
            return $this->startStreamsLocked(
                $ffmpeg,
                $contentUrl,
                $localFile,
                $stationId,
                $stationName,
                $targets,
                $volume,
                $clipPath,
                $resumeAfter,
            );
        });
    }

    /**
     * @param list<string> $targets
     * @param array<string, mixed>|null $resumeAfter
     * @return array<string, mixed>
     */
    private function startStreamsLocked(
        string $ffmpeg,
        string $contentUrl,
        bool $localFile,
        string $stationId,
        string $stationName,
        array $targets,
        int $volume,
        ?string $clipPath,
        ?array $resumeAfter = null,
    ): array {
        $prevClip = (string) ($this->loadState()['clip_path'] ?? '');
        $this->stopLocked(false);
        if ($prevClip !== '' && is_file($prevClip) && ($clipPath === null || $prevClip !== $clipPath)) {
            @unlink($prevClip);
        }

        $protectIds = YarboHomepod::filterProtectIds($targets);
        $homepodIds = YarboHomepod::filterHomepodIds($targets);

        // Best-effort Protect hardware volume (needs local UniFi OS admin). Playback
        // loudness is always applied in ffmpeg so the slider works without that.
        foreach ($protectIds as $cameraId) {
            $this->unifi->setCameraSpeakerVolume($cameraId, $volume);
        }

        $streams = [];
        $errors = [];
        $started = 0;
        foreach ($protectIds as $cameraId) {
            $session = $this->unifi->createTalkbackSession($cameraId);
            if (!($session['ok'] ?? false)) {
                $errors[] = (string) ($session['error'] ?? 'talkback failed') . ' (' . $cameraId . ')';
                continue;
            }
            $pid = $this->spawnFfmpeg(
                $ffmpeg,
                $contentUrl,
                (string) ($session['url'] ?? ''),
                (string) ($session['codec'] ?? 'aac'),
                (int) ($session['sampling_rate'] ?? 22050),
                $cameraId,
                $volume,
                $localFile,
            );
            if ($pid <= 0) {
                $detail = $this->tailRadioLog($cameraId);
                $errors[] = 'Could not start audio for ' . $cameraId
                    . ($detail !== '' ? ' — ' . $detail : '');
                continue;
            }
            $started++;
            if ($this->pidAlive($pid)) {
                $streams[] = [
                    'camera_id' => $cameraId,
                    'pid' => $pid,
                    'talkback_url' => (string) ($session['url'] ?? ''),
                    'codec' => (string) ($session['codec'] ?? ''),
                ];
            }
        }

        $homepodTargets = [];
        if ($homepodIds !== []) {
            $hp = YarboHomepod::fromEnv($this->projectRoot);
            $hpResult = $hp->streamToMany($homepodIds, $contentUrl, $volume);
            $startedHp = [];
            foreach ($hpResult['started'] as $id) {
                $startedHp[] = YarboHomepod::withPrefix(YarboHomepod::stripPrefix((string) $id));
            }
            $failedHp = [];
            foreach ($homepodIds as $native) {
                $prefixed = YarboHomepod::withPrefix($native);
                $hit = false;
                foreach ($startedHp as $id) {
                    if (YarboHomepod::stripPrefix($id) === $native) {
                        $hit = true;
                        break;
                    }
                }
                if (!$hit) {
                    $failedHp[] = $native;
                }
            }
            // One retry for pods that failed the first connect (common after idle).
            if ($failedHp !== [] && !$localFile) {
                usleep(400000);
                $retry = $hp->streamToMany($failedHp, $contentUrl, $volume);
                foreach ($retry['started'] as $id) {
                    $startedHp[] = YarboHomepod::withPrefix(YarboHomepod::stripPrefix((string) $id));
                }
                $hpResult['errors'] = array_values(array_unique(array_merge(
                    $hpResult['errors'] ?? [],
                    $retry['errors'] ?? []
                )));
                // Drop errors for pods that started on retry.
                $startedNative = array_map(
                    static fn (string $id): string => YarboHomepod::stripPrefix($id),
                    $startedHp
                );
                $hpResult['errors'] = array_values(array_filter(
                    $hpResult['errors'],
                    static function (string $err) use ($startedNative): bool {
                        foreach ($startedNative as $native) {
                            if (str_contains($err, $native)) {
                                return false;
                            }
                        }

                        return true;
                    }
                ));
            }
            foreach ($hpResult['errors'] as $err) {
                $errors[] = $err;
            }
            foreach (array_values(array_unique($startedHp)) as $id) {
                $homepodTargets[] = $id;
                $started++;
            }
        }

        $round = $this->startRound($ffmpeg, $contentUrl, $localFile ? 'clip' : 'live', $targets);
        $roundTargets = $round['targets'];
        $roundSession = $round['session'];
        $errors = array_merge($errors, $round['errors']);
        $started += count($roundTargets);

        $protectPlaying = $streams !== [];
        $homepodPlaying = $homepodTargets !== [];
        $playing = $protectPlaying || $homepodPlaying || $roundTargets !== [];
        // Short announce clips may finish before we return; still count as ok if ffmpeg/HomePod started.
        $ok = $localFile ? $started > 0 : $playing;
        $playError = $ok
            ? ($errors !== [] ? implode('; ', $errors) : null)
            : ($errors !== [] ? implode('; ', $errors) : 'No speakers started');
        $endsAt = null;
        if ($ok && $localFile) {
            // Always set ends_at for announcements — HomePod-only clips have no ffmpeg
            // pid, so without this the UI can stay on Playing forever.
            $seconds = $this->probeClipDurationSeconds($contentUrl);
            $pad = 2;
            $endsAt = time() + max(2, (int) ceil(($seconds ?? 30) + $pad));
            if ($roundSession !== null) {
                // Round devices pick the clip up on their next check-in.
                $endsAt = max($endsAt, time() + (int) ceil((float) $roundSession['seconds']) + self::ROUND_CLIP_GRACE);
            }
            if (!$playing) {
                // Already finished on every target before we returned.
                $endsAt = time();
            }
        }
        $state = [
            'playing' => $playing,
            'station_id' => $stationId,
            'station_name' => $stationName,
            'station_url' => $contentUrl,
            'clip_path' => $localFile ? $clipPath : null,
            'volume' => $volume,
            'streams' => $streams,
            'homepod_targets' => $homepodTargets,
            'round_targets' => $roundTargets,
            'round_session' => $roundSession,
            // Remember the speakers the user ticked, even if some failed to start.
            'targets' => $targets,
            'started_at' => $ok ? time() : null,
            'ends_at' => $endsAt,
            // Only announcements carry a station to restore; a normal Play clears it.
            'resume_after' => ($ok && $localFile && $this->resumeAfterLooksValid($resumeAfter))
                ? [
                    'station_id' => (string) $resumeAfter['station_id'],
                    'url' => (string) ($resumeAfter['url'] ?? ''),
                    'targets' => $this->normalizeTargetIds($resumeAfter['targets'] ?? []),
                    'volume' => max(0, min(100, (int) ($resumeAfter['volume'] ?? $volume))),
                ]
                : null,
            'error' => $playError,
        ];
        $this->writeState($state);

        // Clip finished before we returned — resume the interrupted station immediately.
        if (
            $ok
            && $localFile
            && !$playing
            && !$this->resumingRadio
            && $this->resumeAfterLooksValid($state['resume_after'] ?? null)
        ) {
            $resume = $state['resume_after'];
            $state['resume_after'] = null;
            $this->writeState($state);
            $this->resumingRadio = true;
            try {
                $replay = $this->resumeAfterPlayback($resume);

                return [
                    'ok' => true,
                    'error' => null,
                    'warning' => $ok && $errors !== [] ? implode('; ', $errors) : null,
                    'radio' => is_array($replay['radio'] ?? null) ? $replay['radio'] : $this->status(),
                ];
            } finally {
                $this->resumingRadio = false;
            }
        }

        return [
            'ok' => $ok,
            'error' => $ok ? null : ($state['error'] ?? 'Play failed'),
            'warning' => $ok && $errors !== [] ? implode('; ', $errors) : null,
            'radio' => $this->status(),
        ];
    }

    /**
     * @param array<string, mixed> $upload
     * @return array{ok: bool, path?: string, error?: string}
     */
    private function storeAnnounceUpload(array $upload): array
    {
        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Recording upload failed'];
        }
        $tmp = (string) ($upload['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => 'Recording upload missing'];
        }
        $size = (int) ($upload['size'] ?? 0);
        if ($size <= 0 || $size > 3_000_000) {
            return ['ok' => false, 'error' => 'Recording must be under 3 MB (keep it under ~30 seconds)'];
        }
        $mime = strtolower(trim((string) ($upload['type'] ?? '')));
        $name = strtolower((string) ($upload['name'] ?? ''));
        $allowed = [
            'audio/webm', 'video/webm', 'audio/ogg', 'application/ogg',
            'audio/mp4', 'audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/wave',
            'audio/x-m4a', 'audio/aac',
        ];
        $ext = 'webm';
        if (str_contains($mime, 'ogg') || str_ends_with($name, '.ogg') || str_ends_with($name, '.opus')) {
            $ext = 'ogg';
        } elseif (str_contains($mime, 'mp4') || str_contains($mime, 'm4a') || str_ends_with($name, '.m4a') || str_ends_with($name, '.mp4')) {
            $ext = 'm4a';
        } elseif (str_contains($mime, 'mpeg') || str_contains($mime, 'mp3') || str_ends_with($name, '.mp3')) {
            $ext = 'mp3';
        } elseif (str_contains($mime, 'wav') || str_ends_with($name, '.wav')) {
            $ext = 'wav';
        } elseif (str_contains($mime, 'aac') || str_ends_with($name, '.aac')) {
            $ext = 'aac';
        }
        if ($mime !== '' && !in_array($mime, $allowed, true)
            && !str_starts_with($mime, 'audio/') && $mime !== 'video/webm' && $mime !== 'application/ogg') {
            return ['ok' => false, 'error' => 'Unsupported recording format'];
        }

        $dir = $this->projectRoot . '/data/unifi-announce';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'error' => 'Could not create announce folder'];
        }
        $path = $dir . '/clip-' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!@move_uploaded_file($tmp, $path)) {
            return ['ok' => false, 'error' => 'Could not save recording'];
        }

        return ['ok' => true, 'path' => $path];
    }

    /**
     * @return array<string, mixed>
     */
    public function stop(bool $clearError = true): array
    {
        return $this->withRadioLock(function () use ($clearError): array {
            return $this->stopLocked($clearError);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function stopLocked(bool $clearError = true): array
    {
        $this->logRadioStop('stopLocked clearError=' . ($clearError ? '1' : '0'));
        $state = $this->loadState();
        $tracked = [];
        foreach ($state['streams'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $pid = (int) ($row['pid'] ?? 0);
            if ($pid > 1) {
                $tracked[] = $pid;
                $this->killPidTree($pid);
            }
        }
        // Concurrent Play/volume/announce can leave nohup ffmpeg orphans that are
        // no longer in state — reap every Protect talkback / AirPlay fan-out.
        $this->killOrphanRadioFfmpeg($tracked);
        $homepodIds = [];
        if (is_array($state['homepod_targets'] ?? null)) {
            $homepodIds = $state['homepod_targets'];
        }
        // Always stop HomePod streams tied to radio/announce/bridge.
        YarboHomepod::fromEnv($this->projectRoot)->stop($homepodIds !== [] ? $homepodIds : null);
        $this->stopHomepodBridgeHttp();
        $this->roundAudio()->stop();
        $state['round_targets'] = [];
        $state['round_session'] = null;
        $clip = trim((string) ($state['clip_path'] ?? ''));
        // Keep the last announce file while Idle so volume changes can replay it;
        // only delete when clearing after a fresh stop request with clearError.
        if ($clearError && $clip !== '' && is_file($clip)) {
            // Leave file for a short window — cleaned on next play/announce.
        }
        $state['playing'] = false;
        $state['streams'] = [];
        $state['homepod_targets'] = [];
        $state['started_at'] = null;
        $state['ends_at'] = null;
        if ($clearError) {
            $state['error'] = null;
            // Explicit Stop cancels “resume radio after announcement”.
            $state['resume_after'] = null;
        }
        $this->writeState($state);

        return ['ok' => true, 'radio' => $this->status()];
    }

    /**
     * Best-effort clip length for Announcement Idle timeout (seconds).
     */
    private function probeClipDurationSeconds(string $path): ?float
    {
        if ($path === '' || !is_file($path)) {
            return null;
        }
        $ffmpeg = $this->unifi->ffmpegPath();
        $ffprobe = 'ffprobe';
        if ($ffmpeg !== '' && str_contains($ffmpeg, '/')) {
            $candidate = dirname($ffmpeg) . '/ffprobe';
            if (is_executable($candidate)) {
                $ffprobe = $candidate;
            }
        }
        $cmd = escapeshellarg($ffprobe)
            . ' -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 '
            . escapeshellarg($path)
            . ' 2>/dev/null';
        $out = trim((string) shell_exec($cmd));
        if ($out === '' || !is_numeric($out)) {
            return null;
        }
        $seconds = (float) $out;
        if ($seconds <= 0 || $seconds > 120) {
            return null;
        }

        return $seconds;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function setVolume(array $input): array
    {
        $volume = max(0, min(100, (int) ($input['volume'] ?? 60)));
        $targets = $this->normalizeTargetIds($input['targets'] ?? $input['speakers'] ?? []);
        if ($targets === []) {
            $status = $this->status();
            $targets = !empty($status['active_targets'])
                ? $status['active_targets']
                : ($status['targets'] ?? []);
        }
        $state = $this->loadState();
        $prevVolume = max(0, min(100, (int) ($state['volume'] ?? 60)));
        $state['volume'] = $volume;
        if (empty($state['round_targets'])) {
            $state['ends_at'] = null;
        }
        if ($targets !== []) {
            $state['targets'] = $targets;
        }
        $this->writeState($state);

        if ($volume === $prevVolume) {
            return [
                'ok' => true,
                'error' => null,
                'volume' => $volume,
                'radio' => $this->status(),
            ];
        }

        // Hardware + HomePod volume only — never kill/respawn talkback ffmpeg from here.
        foreach (YarboHomepod::filterProtectIds($targets) as $cameraId) {
            $this->unifi->setCameraSpeakerVolume($cameraId, $volume);
        }

        $homepodIds = YarboHomepod::filterHomepodIds(
            $targets !== [] ? $targets : (is_array($state['homepod_targets'] ?? null) ? $state['homepod_targets'] : [])
        );
        if ($homepodIds !== []) {
            YarboHomepod::fromEnv($this->projectRoot)->setVolume($homepodIds, $volume);
        }

        return [
            'ok' => true,
            'error' => null,
            'volume' => $volume,
            'radio' => $this->status(),
        ];
    }

    /**
     * Update speaker ticks (and apply live while Playing / AirPlay armed).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function setTargets(array $input): array
    {
        if (!$this->unifi->speakersEnabled()) {
            return [
                'ok' => false,
                'error' => 'Speakers are turned off in Settings → UniFi',
                'radio' => $this->status(),
            ];
        }
        $targets = $this->normalizeTargetIds($input['targets'] ?? $input['speakers'] ?? []);
        $state = $this->loadState();
        $stationId = trim((string) ($state['station_id'] ?? ''));
        $volume = max(0, min(100, (int) ($state['volume'] ?? 60)));
        if (array_key_exists('volume', $input)) {
            $volume = max(0, min(100, (int) $input['volume']));
            $state['volume'] = $volume;
        }
        $playing = (!empty($state['playing']) && is_array($state['streams']) && $state['streams'] !== [])
            || (is_array($state['homepod_targets'] ?? null) && $state['homepod_targets'] !== [])
            || (!empty($state['playing']) && $this->activeRoundTargets($state) !== []);
        $airplay = new YarboPanelAirPlay($this->projectRoot);
        $bridge = $airplay->bridge();
        $armed = !empty($bridge['armed']);

        if ($targets === [] && ($playing || ($stationId === 'airplay' && $airplay->clientIsPresent()))) {
            return [
                'ok' => false,
                'error' => 'Tick at least one speaker',
                'radio' => $this->status(),
                'airplay' => $airplay->status(),
            ];
        }

        $prevTargets = [];
        if (is_array($state['targets'] ?? null)) {
            foreach ($state['targets'] as $id) {
                $id = trim((string) $id);
                if ($id !== '') {
                    $prevTargets[] = $id;
                }
            }
        }
        $prevSorted = $prevTargets;
        $nextSorted = $targets;
        sort($prevSorted);
        sort($nextSorted);
        // Same ticks as last time — persist only, never rebuild streams (Safari restore).
        if ($prevSorted === $nextSorted && !array_key_exists('volume', $input)) {
            return [
                'ok' => true,
                'error' => null,
                'radio' => $this->status(),
                'airplay' => $airplay->status(),
            ];
        }

        $state['targets'] = $targets;
        $this->writeState($state);

        if ($armed || $stationId === 'airplay') {
            $airplay->saveBridge(
                $targets !== [] ? $targets : (is_array($bridge['targets']) ? $bridge['targets'] : []),
                $volume,
                $armed || $stationId === 'airplay',
            );
        }

        // Idle / AirPlay waiting — just persist picks for other browsers.
        if (!$playing && !($stationId === 'airplay' && $airplay->clientIsPresent())) {
            return [
                'ok' => true,
                'error' => null,
                'radio' => $this->status(),
                'airplay' => $airplay->status(),
            ];
        }

        if ($stationId === 'airplay' && $airplay->clientIsPresent()) {
            $prefixHp = static function (array $ids): array {
                $out = [];
                foreach ($ids as $id) {
                    $id = trim((string) $id);
                    if ($id === '') {
                        continue;
                    }
                    $out[] = YarboHomepod::withPrefix(YarboHomepod::stripPrefix($id));
                }

                return array_values(array_unique($out));
            };
            $oldHp = [];
            if (is_array($state['homepod_targets'] ?? null)) {
                $oldHp = $prefixHp($state['homepod_targets']);
            }
            $oldPr = [];
            foreach ($state['streams'] ?? [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $id = trim((string) ($row['camera_id'] ?? ''));
                if ($id !== '' && $id !== 'homepod-bridge') {
                    $oldPr[] = $id;
                }
            }
            $oldPr = array_values(array_unique($oldPr));
            $newPr = YarboHomepod::filterProtectIds($targets);
            $newHp = $prefixHp(YarboHomepod::filterHomepodIds($targets));
            $onlyRemoveHp = array_values(array_diff($oldHp, $newHp));
            $onlyAddHp = array_values(array_diff($newHp, $oldHp));
            sort($oldPr);
            $newPrSorted = $newPr;
            sort($newPrSorted);
            // Removing HomePods: stop those RAOP streams only — fanout UDP can keep
            // sending unused ports. Adding HomePods or changing Protect needs a rebuild.
            $oldRound = $this->activeRoundTargets($state);
            $newRound = YarboRoundAudio::filterRoundIds($targets);
            sort($oldRound);
            sort($newRound);
            if ($oldPr === $newPrSorted && $onlyAddHp === [] && $onlyRemoveHp !== [] && $oldRound === $newRound) {
                YarboHomepod::fromEnv($this->projectRoot)->stop($onlyRemoveHp);
                $kept = array_values(array_intersect($oldHp, $newHp));
                $state = $this->loadState();
                $state['targets'] = $targets;
                $state['homepod_targets'] = $kept;
                $state['volume'] = $volume;
                $this->writeState($state);

                return [
                    'ok' => true,
                    'error' => null,
                    'radio' => $this->status(),
                    'airplay' => $airplay->status(),
                ];
            }
            $replay = $this->playAirplay([
                'targets' => $targets,
                'volume' => $volume,
                'ensure_receiver' => false,
            ]);

            return [
                'ok' => (bool) ($replay['ok'] ?? false),
                'error' => $replay['error'] ?? null,
                'warning' => $replay['warning'] ?? null,
                'radio' => $replay['radio'] ?? $this->status(),
                'airplay' => $replay['airplay'] ?? $airplay->status(),
            ];
        }

        // State stores HomePods as homepod:MAC; filterHomepodIds returns bare MAC.
        // Normalize both sides or every toggle looks like stop-all + start-all and
        // briefly kills speakers that should keep playing.
        $prefixHomepod = static function (array $ids): array {
            $out = [];
            foreach ($ids as $id) {
                $id = trim((string) $id);
                if ($id === '') {
                    continue;
                }
                $out[] = YarboHomepod::withPrefix(YarboHomepod::stripPrefix($id));
            }

            return array_values(array_unique($out));
        };
        $oldHomepod = [];
        if (is_array($state['homepod_targets'] ?? null)) {
            $oldHomepod = $prefixHomepod($state['homepod_targets']);
        }
        $oldProtect = [];
        foreach ($state['streams'] ?? [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['camera_id'] ?? ''));
            if ($id !== '' && $id !== 'homepod-bridge') {
                $oldProtect[] = $id;
            }
        }
        $oldProtect = array_values(array_unique($oldProtect));
        $newProtect = YarboHomepod::filterProtectIds($targets);
        $newHomepod = $prefixHomepod(YarboHomepod::filterHomepodIds($targets));

        $contentUrl = trim((string) ($state['station_url'] ?? ''));
        $ffmpeg = $this->unifi->ffmpegPath();
        $hp = YarboHomepod::fromEnv($this->projectRoot);

        // Prefer surgical add/remove so keepers never restart.
        if (
            $stationId !== ''
            && $stationId !== 'announce'
            && $contentUrl !== ''
            && $ffmpeg !== ''
        ) {
            $toStopHp = array_values(array_diff($oldHomepod, $newHomepod));
            $toStartHp = array_values(array_diff($newHomepod, $oldHomepod));
            $toStopPr = array_values(array_diff($oldProtect, $newProtect));
            $toStartPr = array_values(array_diff($newProtect, $oldProtect));
            $errors = [];

            // Remove first so we free talkback / RAOP before adding.
            if ($toStopHp !== []) {
                $hp->stop($toStopHp);
            }
            $streams = [];
            foreach ($state['streams'] ?? [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $cam = trim((string) ($row['camera_id'] ?? ''));
                $pid = (int) ($row['pid'] ?? 0);
                if ($cam !== '' && in_array($cam, $toStopPr, true)) {
                    if ($pid > 1) {
                        $this->killPidTree($pid);
                    }
                    continue;
                }
                if ($cam !== '' && $cam !== 'homepod-bridge') {
                    $streams[] = $row;
                }
            }

            foreach ($toStartPr as $cameraId) {
                $this->unifi->setCameraSpeakerVolume($cameraId, $volume);
                $session = $this->unifi->createTalkbackSession($cameraId);
                if (!($session['ok'] ?? false)) {
                    $errors[] = (string) ($session['error'] ?? 'talkback failed') . ' (' . $cameraId . ')';
                    continue;
                }
                $pid = $this->spawnFfmpeg(
                    $ffmpeg,
                    $contentUrl,
                    (string) ($session['url'] ?? ''),
                    (string) ($session['codec'] ?? 'aac'),
                    (int) ($session['sampling_rate'] ?? 22050),
                    $cameraId,
                    $volume,
                    false,
                );
                if ($pid <= 0) {
                    $detail = $this->tailRadioLog($cameraId);
                    $errors[] = 'Could not start audio for ' . $cameraId
                        . ($detail !== '' ? ' — ' . $detail : '');
                    continue;
                }
                if ($this->pidAlive($pid)) {
                    $streams[] = [
                        'camera_id' => $cameraId,
                        'pid' => $pid,
                        'talkback_url' => (string) ($session['url'] ?? ''),
                        'codec' => (string) ($session['codec'] ?? ''),
                    ];
                }
            }

            $startedHp = array_values(array_intersect($oldHomepod, $newHomepod));
            if ($toStartHp !== []) {
                $hpResult = $hp->streamToMany($toStartHp, $contentUrl, $volume);
                foreach ($hpResult['errors'] as $err) {
                    $errors[] = $err;
                }
                foreach ($hpResult['started'] as $id) {
                    $startedHp[] = YarboHomepod::withPrefix(YarboHomepod::stripPrefix((string) $id));
                }
            }
            $startedHp = array_values(array_unique($startedHp));

            $roundSession = is_array($state['round_session'] ?? null) ? $state['round_session'] : null;
            $roundCheck = $this->roundAudio()->usable($targets);
            $roundTargets = $roundCheck['ids'];
            $errors = array_merge($errors, $roundCheck['errors']);
            if ($roundTargets === []) {
                if ($roundSession !== null) {
                    $this->roundAudio()->stop();
                }
                $roundSession = null;
            } elseif (!YarboRoundAudio::alive($roundSession)) {
                $round = $this->startRound($ffmpeg, $contentUrl, 'live', $roundTargets);
                $roundTargets = $round['targets'];
                $roundSession = $round['session'];
                $errors = array_merge($errors, $round['errors']);
            }

            $state = $this->loadState();
            $state['round_targets'] = $roundTargets;
            $state['round_session'] = $roundSession;
            $roundOn = $roundTargets !== [];
            $state['targets'] = $targets;
            $state['volume'] = $volume;
            $state['streams'] = $streams;
            $state['homepod_targets'] = $startedHp;
            $state['playing'] = $streams !== [] || $startedHp !== [] || $roundOn;
            $state['ends_at'] = null;
            $state['error'] = $errors !== [] ? implode('; ', $errors) : null;
            $this->writeState($state);

            return [
                'ok' => ($streams !== [] || $startedHp !== [] || $roundOn) || $errors === [],
                'error' => ($streams === [] && $startedHp === [] && !$roundOn && $errors !== [])
                    ? implode('; ', $errors)
                    : null,
                'warning' => (($streams !== [] || $startedHp !== [] || $roundOn) && $errors !== [])
                    ? implode('; ', $errors)
                    : null,
                'radio' => $this->status(),
                'airplay' => $airplay->status(),
            ];
        }

        // Announce — restart so sessions match the new ticks.
        if ($stationId === 'announce') {
            $clip = trim((string) ($state['clip_path'] ?? $state['station_url'] ?? ''));
            if ($clip !== '' && is_file($clip)) {
                return $this->playLocalClip($clip, [
                    'targets' => $targets,
                    'volume' => $volume,
                ], 'Announcement');
            }
        }

        // Already Playing a normal station: never fall through to play() (stop+restart).
        // Persist the ticks only — a Safari reload must not rebuild talkback.
        if ($playing && $stationId !== '' && $stationId !== 'announce') {
            $state = $this->loadState();
            $state['targets'] = $targets;
            $state['volume'] = $volume;
            $state['ends_at'] = null;
            $this->writeState($state);

            return [
                'ok' => true,
                'error' => null,
                'radio' => $this->status(),
                'airplay' => $airplay->status(),
            ];
        }

        return $this->play([
            'station_id' => $stationId,
            'targets' => $targets,
            'volume' => $volume,
        ]);
    }

    /**
     * @return array{stations: list<array{id: string, name: string, url: string, format: string}>, speakers: list<array<string, mixed>>, radio: array<string, mixed>, speakers_enabled: bool}
     */
    public function dashboardSlice(): array
    {
        $airplay = new YarboPanelAirPlay($this->projectRoot);
        $homepod = YarboHomepod::fromEnv($this->projectRoot);
        $speakers = array_merge($this->unifi->speakerCameras(), $homepod->speakerRows(), $this->roundAudio()->speakerRows());

        return [
            'stations' => $this->stations(),
            'speakers' => $speakers,
            'radio' => $this->status(),
            'speakers_enabled' => $this->unifi->speakersEnabled(),
            'airplay' => $airplay->status(),
            'homepod' => $homepod->status(),
        ];
    }

    private function roundAudio(): YarboRoundAudio
    {
        return new YarboRoundAudio($this->projectRoot);
    }

    /**
     * @param list<string> $targets
     * @return array{targets: list<string>, session: ?array<string, mixed>, errors: list<string>}
     */
    private function startRound(string $ffmpeg, string $source, string $mode, array $targets): array
    {
        if (YarboRoundAudio::filterRoundIds($targets) === []) {
            return ['targets' => [], 'session' => null, 'errors' => []];
        }
        $audio = $this->roundAudio();
        $check = $audio->usable($targets);
        if ($check['ids'] === []) {
            return ['targets' => [], 'session' => null, 'errors' => $check['errors']];
        }
        $started = $audio->start($ffmpeg, $source, $mode);
        if (!$started['ok']) {
            $check['errors'][] = (string) ($started['error'] ?? 'Could not start Round audio');

            return ['targets' => [], 'session' => null, 'errors' => $check['errors']];
        }

        return ['targets' => $check['ids'], 'session' => $started['session'], 'errors' => $check['errors']];
    }

    /**
     * @param array<string, mixed> $state
     * @return list<string>
     */
    private function activeRoundTargets(array $state): array
    {
        $ids = is_array($state['round_targets'] ?? null) ? YarboRoundAudio::filterRoundIds($state['round_targets']) : [];
        $session = is_array($state['round_session'] ?? null) ? $state['round_session'] : null;
        if ($ids === [] || !YarboRoundAudio::alive($session)) {
            return [];
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $state
     * @param list<string> $ids
     */
    private function roundClipFinished(array $state, array $ids, bool $homepodAlive): bool
    {
        $session = $state['round_session'] ?? null;
        if (!is_array($session) || ($session['mode'] ?? '') !== 'clip') {
            return false;
        }
        if ($homepodAlive && time() < (int) ($state['started_at'] ?? 0) + (int) ceil((float) ($session['seconds'] ?? 0)) + 2) {
            return false;
        }
        $audio = $this->roundAudio();
        foreach ($ids as $id) {
            if (!$audio->isDone($session, YarboRoundAudio::stripPrefix($id))) {
                return false;
            }
        }

        return true;
    }

    /**
     * One audio chunk for a Round device. Also ends finished announcements so
     * radio resumes even when no browser has the panel open.
     */
    public function roundAudioFrame(string $deviceId, int $clientSession, int $pos, bool $done = false, bool $peek = false): string
    {
        $target = YarboRoundAudio::withPrefix($deviceId);
        $state = $this->loadState();
        $session = is_array($state['round_session'] ?? null) ? $state['round_session'] : null;
        $isAnnounce = trim((string) ($state['station_id'] ?? '')) === 'announce';
        if ($session !== null && $isAnnounce) {
            $audio = $this->roundAudio();
            if ($done && $clientSession === (int) ($session['id'] ?? 0)) {
                $audio->markDone($session, $deviceId);
            }
            $endsAt = (int) ($state['ends_at'] ?? 0);
            $ids = $this->activeRoundTargets($state);
            $homepodAlive = is_array($state['homepod_targets'] ?? null) && $state['homepod_targets'] !== [];
            if (($endsAt > 0 && time() >= $endsAt) || ($ids !== [] && $this->roundClipFinished($state, $ids, $homepodAlive))) {
                $this->withRadioLock(fn (): array => $this->status());
                $state = $this->loadState();
                $session = is_array($state['round_session'] ?? null) ? $state['round_session'] : null;
                $isAnnounce = trim((string) ($state['station_id'] ?? '')) === 'announce';
            }
        }
        if (
            $session === null
            || empty($state['playing'])
            || !in_array($target, $this->activeRoundTargets($state), true)
            || ($isAnnounce && $this->roundAudio()->isDone($session, $deviceId))
        ) {
            return YarboRoundAudio::idleFrame();
        }

        return $this->roundAudio()->chunk(
            $session,
            $clientSession,
            $pos,
            max(0, min(100, (int) ($state['volume'] ?? 60))),
            (string) ($state['station_name'] ?? 'Radio'),
            $isAnnounce,
            $peek,
        );
    }

    /**
     * Stop radio on one Round device and leave the other speakers playing.
     *
     * @return array<string, mixed>
     */
    public function stopRoundDevice(string $deviceId): array
    {
        $target = YarboRoundAudio::withPrefix($deviceId);
        $state = $this->loadState();
        $ids = is_array($state['round_targets'] ?? null) ? YarboRoundAudio::filterRoundIds($state['round_targets']) : [];
        if (!in_array($target, $ids, true)) {
            return ['ok' => true];
        }
        $stationId = trim((string) ($state['station_id'] ?? ''));
        $others = array_values(array_diff($this->normalizeTargetIds($state['targets'] ?? []), [$target]));
        $active = array_values(array_diff($this->status()['active_targets'], [$target, 'homepod-bridge']));
        if ($stationId === 'announce') {
            $session = is_array($state['round_session'] ?? null) ? $state['round_session'] : [];
            $this->roundAudio()->markDone($session, $deviceId);
            $resume = $state['resume_after'] ?? null;
            if (is_array($resume)) {
                $resume['targets'] = array_values(array_diff($this->normalizeTargetIds($resume['targets'] ?? []), [$target]));
                $state['resume_after'] = $resume['targets'] !== [] ? $resume : null;
                $this->writeState($state);
            }
            $this->status();

            return ['ok' => true];
        }
        if ($active === [] || $others === []) {
            $this->stop();

            return ['ok' => true];
        }
        $result = $this->setTargets(['targets' => $others]);

        return ['ok' => (bool) ($result['ok'] ?? false), 'error' => $result['error'] ?? null];
    }

    /**
     * @param mixed $raw
     * @return list<array{id: string, name: string, url: string, format: string}>
     */
    private function normalizeStations(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $list = array_is_list($raw) ? $raw : ($raw['stations'] ?? []);
        if (!is_array($list)) {
            return [];
        }
        $out = [];
        $seen = [];
        foreach ($list as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            $url = trim((string) ($row['url'] ?? ''));
            if ($name === '' || $url === '' || !preg_match('#^https?://#i', $url)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            if ($id === '') {
                $id = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name) ?? 'station');
                $id = trim($id, '-') ?: 'station';
            }
            $base = $id;
            $n = 2;
            while (isset($seen[$id])) {
                $id = $base . '-' . $n;
                $n++;
            }
            $seen[$id] = true;
            $format = strtolower(trim((string) ($row['format'] ?? '')));
            if (!in_array($format, ['mp3', 'aac', 'hls'], true)) {
                $format = $this->guessFormat($url);
            }
            $out[] = [
                'id' => $id,
                'name' => function_exists('mb_substr') ? mb_substr($name, 0, 64) : substr($name, 0, 64),
                'url' => $url,
                'format' => $format,
            ];
        }

        return $out;
    }

    private function guessFormat(string $url): string
    {
        $lower = strtolower($url);
        if (str_contains($lower, '.m3u8') || str_contains($lower, 'hls')) {
            return 'hls';
        }
        if (str_contains($lower, 'aac') || str_contains($lower, '.aac')) {
            return 'aac';
        }

        return 'mp3';
    }

    /**
     * @param mixed $raw
     * @return list<string>
     */
    private function normalizeTargetIds(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $id) {
            $id = trim((string) $id);
            if ($id === '') {
                continue;
            }
            if (YarboHomepod::isHomepodTargetId($id)) {
                $id = YarboHomepod::withPrefix(YarboHomepod::stripPrefix($id));
            } elseif (YarboRoundAudio::isRoundId($id)) {
                $id = YarboRoundAudio::withPrefix($id);
            } else {
                $parsed = YarboUnifi::parseHomeId($id);
                if ($parsed !== null && $parsed['kind'] === YarboUnifi::KIND_CAMERA) {
                    $id = $parsed['native_id'];
                }
            }
            if ($id !== '' && !in_array($id, $out, true)) {
                $out[] = $id;
            }
        }

        return $out;
    }

    private function spawnFfmpeg(
        string $ffmpeg,
        string $contentUrl,
        string $talkbackUrl,
        string $codec,
        int $sampleRate,
        string $cameraId,
        int $volume = 60,
        bool $localFile = false,
    ): int {
        $talkbackUrl = trim($talkbackUrl);
        if ($talkbackUrl === '') {
            return 0;
        }
        $sampleRate = $sampleRate > 0 ? $sampleRate : 22050;
        $codec = strtolower(trim($codec));
        $volume = max(0, min(100, $volume));
        // Linear gain in the stream so the UI slider works without Protect hardware volume.
        $gain = number_format($volume / 100, 4, '.', '');
        $volFilter = escapeshellarg('volume=' . $gain);
        $logDir = $this->projectRoot . '/data';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $log = $this->radioLogPath($cameraId);
        @file_put_contents($log, '');

        $input = escapeshellarg($contentUrl);
        $ff = escapeshellarg($ffmpeg);
        $logEsc = escapeshellarg($log);
        // Icecast/HLS drop briefly; reconnect so Play does not die after a few seconds.
        // Local announce clips skip reconnect flags (they confuse file inputs).
        $httpIn = $localFile
            ? ''
            : '-reconnect 1 -reconnect_streamed 1 -reconnect_on_network_error 1'
                . ' -reconnect_delay_max 5 -rw_timeout 15000000';

        $parsed = parse_url($talkbackUrl);
        $host = (string) ($parsed['host'] ?? '');
        $port = (int) ($parsed['port'] ?? 7004);
        if ($host === '') {
            return 0;
        }

        $inFlags = trim($httpIn . ' -re');
        if ($codec === 'opus') {
            $out = escapeshellarg($talkbackUrl);
            $cmd = "{$ff} -nostdin -hide_banner -loglevel warning {$inFlags} -i {$input}"
                . " -vn -ac 1 -ar {$sampleRate} -af {$volFilter} -c:a libopus -application lowdelay -f rtp {$out}";
        } else {
            // AAC talkback: ADTS over UDP to the camera (same as Home Assistant / go2rtc).
            // Avoid MPEG-TS packet sizing on this ADTS path — it makes ffmpeg exit immediately.
            $udp = escapeshellarg('udp://' . $host . ':' . $port);
            $cmd = "{$ff} -nostdin -hide_banner -loglevel warning {$inFlags} -i {$input}"
                . " -vn -ac 1 -ar {$sampleRate} -af {$volFilter} -c:a aac -profile:a aac_low -b:a 32k -f adts {$udp}";
        }

        $full = 'nohup ' . $cmd . ' > ' . $logEsc . ' 2>&1 & echo $!';
        $pid = (int) trim((string) shell_exec($full));
        if ($pid <= 1) {
            return 0;
        }
        // Talkback dies if the encoder never sends; catch immediate ffmpeg exits.
        // Short announce clips may finish within this window — treat clean exits as ok.
        usleep($localFile ? 200000 : 500000);
        if (!$this->pidAlive($pid)) {
            if ($localFile && !$this->radioLogLooksFailed($cameraId)) {
                return $pid;
            }

            return 0;
        }

        return $pid;
    }

    private function radioLogLooksFailed(string $cameraId): bool
    {
        $path = $this->radioLogPath($cameraId);
        if (!is_file($path)) {
            return false;
        }
        $raw = strtolower((string) @file_get_contents($path));
        if ($raw === '') {
            return false;
        }
        foreach (['error', 'invalid data', 'does not contain', 'conversion failed', 'no such file'] as $needle) {
            if (str_contains($raw, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function radioLogPath(string $cameraId): string
    {
        return $this->projectRoot . '/data/unifi-radio-'
            . preg_replace('/[^a-zA-Z0-9_-]+/', '_', $cameraId) . '.log';
    }

    private function tailRadioLog(string $cameraId): string
    {
        $path = $this->radioLogPath($cameraId);
        if (!is_file($path)) {
            return '';
        }
        $raw = trim((string) @file_get_contents($path));
        if ($raw === '') {
            return '';
        }
        $lines = preg_split('/\R/', $raw) ?: [];
        $last = trim((string) end($lines));
        $last = preg_replace('/\s+/', ' ', $last) ?? $last;
        if ($last === '') {
            return '';
        }

        return strlen($last) > 160 ? substr($last, 0, 157) . '…' : $last;
    }

    private function pidAlive(int $pid): bool
    {
        if ($pid <= 1) {
            return false;
        }
        if (function_exists('posix_kill')) {
            return @posix_kill($pid, 0);
        }
        $out = trim((string) shell_exec('kill -0 ' . $pid . ' 2>/dev/null; echo $?'));

        return $out === '0';
    }

    private function killPidTree(int $pid): void
    {
        if ($pid <= 1) {
            return;
        }
        @shell_exec('kill -TERM ' . $pid . ' 2>/dev/null');
        usleep(150000);
        if ($this->pidAlive($pid)) {
            @shell_exec('kill -KILL ' . $pid . ' 2>/dev/null');
        }
    }

    /**
     * Live panel radio/AirPlay ffmpeg pids (Protect talkback, fan-out, remux).
     *
     * @return list<int>
     */
    public function listPanelRadioFfmpegPids(): array
    {
        $out = (string) @shell_exec('ps -eo pid=,args= 2>/dev/null');
        if ($out === '') {
            return [];
        }
        $pids = [];
        foreach (preg_split('/\R/', $out) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || !preg_match('/^(\d+)\s+(.+)$/s', $line, $m)) {
                continue;
            }
            $pid = (int) $m[1];
            if ($pid <= 1 || !$this->isPanelRadioFfmpegArgs((string) $m[2])) {
                continue;
            }
            $pids[] = $pid;
        }

        return array_values(array_unique($pids));
    }

    /**
     * Kill panel radio/AirPlay ffmpeg processes that are no longer tracked.
     * Orphans (PPID 1 after nohup) burn CPU/network and stall the Pi — recover_speed
     * used to miss Classic FM talkback because argv has udp://…:7004, not "unifi-radio".
     *
     * @param list<int> $keepPids
     */
    public function killOrphanRadioFfmpeg(array $keepPids = []): void
    {
        $keep = [];
        foreach ($keepPids as $pid) {
            $pid = (int) $pid;
            if ($pid > 1) {
                $keep[$pid] = true;
            }
        }
        foreach ($this->listPanelRadioFfmpegPids() as $pid) {
            if (isset($keep[$pid])) {
                continue;
            }
            $this->killPidTree($pid);
        }
    }

    /**
     * Non-blocking orphan sweep for status() — skips when Play/Stop holds the lock.
     *
     * @param list<int> $keepPids
     */
    private function tryKillOrphanRadioFfmpeg(array $keepPids = []): void
    {
        if ($this->radioLockDepth > 0) {
            return;
        }
        $dir = $this->projectRoot . '/data';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        $path = $dir . '/unifi-radio.lock';
        $fh = @fopen($path, 'c+');
        if ($fh === false) {
            return;
        }
        try {
            if (!flock($fh, LOCK_EX | LOCK_NB)) {
                return;
            }
            $this->killOrphanRadioFfmpeg($keepPids);
            flock($fh, LOCK_UN);
        } finally {
            fclose($fh);
        }
    }

    /**
     * Serialize Play/Stop so concurrent requests cannot orphan nohup ffmpeg.
     * Re-entrant in-process so announce → resumeAfterPlayback → play cannot deadlock.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function withRadioLock(callable $fn): mixed
    {
        if ($this->radioLockDepth > 0) {
            $this->radioLockDepth++;
            try {
                return $fn();
            } finally {
                $this->radioLockDepth--;
            }
        }
        $dir = $this->projectRoot . '/data';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return $fn();
        }
        $path = $dir . '/unifi-radio.lock';
        $fh = @fopen($path, 'c+');
        if ($fh === false) {
            return $fn();
        }
        $this->radioLockFh = $fh;
        $this->radioLockDepth = 1;
        try {
            flock($fh, LOCK_EX);

            return $fn();
        } finally {
            $this->radioLockDepth = 0;
            $this->radioLockFh = null;
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private function isPanelRadioFfmpegArgs(string $args): bool
    {
        if (!preg_match('/(^|[\s\/])ffmpeg(\s|$)/', $args)) {
            return false;
        }
        if (str_contains($args, 'round_audio.py') || str_contains($args, '-f s16le pipe:1')) {
            return false;
        }
        // Protect talkback (ADTS/RTP UDP) and AirPlay→HomePod PCM UDP fan-out.
        if (
            str_contains($args, 'udp://')
            && (
                str_contains($args, '-f adts')
                || str_contains($args, '-f rtp')
                || str_contains($args, 'pcm_s16le')
                || str_contains($args, '-f s16le')
            )
        ) {
            return true;
        }
        // Named AirPlay / bridge helpers.
        if (
            str_contains($args, 'airplay')
            || str_contains($args, 'live.mp3')
            || str_contains($args, 'unifi-radio')
            || str_contains($args, 'homepod')
        ) {
            return true;
        }
        // Stuck remux FIFOs from older HomePod paths.
        if (str_contains($args, '.fifo') && (str_contains($args, '-f mp3') || str_contains($args, 'out.mp3'))) {
            return true;
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadState(): array
    {
        $defaults = [
            'playing' => false,
            'station_id' => null,
            'station_name' => null,
            'station_url' => null,
            'clip_path' => null,
            'volume' => 60,
            'streams' => [],
            'homepod_targets' => [],
            'round_targets' => [],
            'round_session' => null,
            'targets' => [],
            'started_at' => null,
            'ends_at' => null,
            'resume_after' => null,
            'error' => null,
        ];
        $decoded = $this->readJsonFile($this->statePath());
        if (!is_array($decoded)) {
            return $defaults;
        }

        return array_merge($defaults, $decoded);
    }

    /**
     * @param array<string, mixed> $state
     */
    private function writeState(array $state): void
    {
        $dir = $this->projectRoot . '/data';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            file_put_contents($this->statePath(), $json . "\n", LOCK_EX);
        }
    }

    private function logRadioStop(string $reason): void
    {
        $dir = $this->projectRoot . '/data';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $line = gmdate('c') . ' ' . $reason . "\n";
        @file_put_contents($dir . '/unifi-radio-stop.log', $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * @param list<array{id: string, name: string, url: string, format: string}> $stations
     */
    private function writeStations(array $stations): void
    {
        $dir = $this->projectRoot . '/data';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $json = json_encode($stations, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            file_put_contents($this->stationsPath(), $json . "\n", LOCK_EX);
        }
    }

    private function readJsonFile(string $path): mixed
    {
        if (!is_file($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        return json_decode($raw, true);
    }
}

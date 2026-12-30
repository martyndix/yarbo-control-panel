<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboHomepod;
use Yarbo\YarboPaperDevice;
use Yarbo\YarboPaperRemote;
use Yarbo\YarboRoundAudio;
use Yarbo\YarboUnifi;
use Yarbo\YarboUnifiRadio;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

/** @return array{flags: int, volume: int, rate: int, session: int, pos: int, name: string, pcm: string} */
function round_frame(string $raw): array
{
    assert_true(substr($raw, 0, 4) === 'RAU1', 'audio frame magic');
    $h = unpack('Cflags/Cvolume/vrate/Vsession/Ppos/Vlen/vname', substr($raw, 4, 22));
    $name = substr($raw, 26, $h['name']);
    $pcm = substr($raw, 26 + $h['name']);
    assert_true(strlen($pcm) === $h['len'], 'audio frame length');

    return [
        'flags' => $h['flags'], 'volume' => $h['volume'], 'rate' => $h['rate'],
        'session' => $h['session'], 'pos' => $h['pos'], 'name' => $name, 'pcm' => $pcm,
    ];
}

$repo = dirname(__DIR__);
$root = sys_get_temp_dir() . '/yarbo-round-radio-' . bin2hex(random_bytes(3));
mkdir($root . '/data', 0775, true);
mkdir($root . '/src/defaults', 0775, true);
mkdir($root . '/scripts', 0775, true);
mkdir($root . '/www', 0775, true);
copy($repo . '/src/defaults/unifi-radio-stations.json', $root . '/src/defaults/unifi-radio-stations.json');
copy($repo . '/scripts/round_audio.py', $root . '/scripts/round_audio.py');

$paper = new YarboPaperDevice($root);
$kitchen = $paper->register(['kind' => 'round', 'name' => 'Kitchen']);
$study = $paper->register(['kind' => 'round', 'name' => 'Study']);
$old = $paper->register(['kind' => 'round', 'name' => 'Old']);
$paper->register(['kind' => 'papermono', 'name' => 'Hall']);
$paper->touch($kitchen['id'], '1.1.0-round', 80, false, false);
$paper->touch($study['id'], '1.1.0-round', 80, false, false);
$paper->touch($old['id'], '1.0.0-round', 80, false, false);

$k = 'round:' . $kitchen['id'];
$s = 'round:' . $study['id'];
$o = 'round:' . $old['id'];

assert_true(YarboHomepod::filterProtectIds([$k, 'cam1']) === ['cam1'], 'Round ids are not Protect cameras');
assert_true(in_array('audio', YarboPaperRemote::GET_ACTIONS, true), 'audio works through remote access');
assert_true(in_array('announce', YarboPaperRemote::POST_ACTIONS, true), 'announce works through remote access');
assert_true(YarboRoundAudio::firmwareSupportsAudio(YarboPaperDevice::FIRMWARE_VERSION_ROUND), 'current firmware plays audio');
$version = (string) file_get_contents($repo . '/firmware/round/src/version.h');
assert_true(str_contains($version, 'ROUND_AUDIO_RATE ' . YarboRoundAudio::RATE), 'firmware sample rate matches panel');
assert_true(str_contains((string) file_get_contents($repo . '/scripts/round_audio.py'), 'RATE = ' . YarboRoundAudio::RATE), 'helper sample rate');

$unifi = new YarboUnifi($root);
$radio = new YarboUnifiRadio($root, $unifi);
$audio = new YarboRoundAudio($root);

$rows = array_values(array_filter($radio->dashboardSlice()['speakers'], static fn (array $r): bool => ($r['kind'] ?? '') === 'round'));
assert_true(count($rows) === 3, 'only Round companions are speakers');
assert_true($rows[0]['native_id'] === $k && $rows[0]['name'] === 'Kitchen' && $rows[0]['audio_ready'], 'Round speaker row');
assert_true($rows[2]['audio_ready'] === false, 'old firmware is flagged');

$short = $radio->playRoundAnnounce('RIFF');
assert_true(($short['ok'] ?? true) === false, 'short clip is rejected');

$ffmpeg = $unifi->ffmpegPath();
if ($ffmpeg === '' || trim((string) shell_exec('command -v python3')) === '') {
    echo "skip round radio playback (ffmpeg or python3 missing)\n";
    exit(0);
}

exec(escapeshellarg($ffmpeg) . ' -loglevel error -f lavfi -i sine=frequency=440:duration=30 ' . escapeshellarg($root . '/www/radio.wav'));
$clip = $root . '/data/clip.wav';
exec(escapeshellarg($ffmpeg) . ' -loglevel error -f lavfi -i sine=frequency=660:duration=3 ' . escapeshellarg($clip));

$port = random_int(20000, 40000);
$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root . '/www'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(static function () use ($radio, $audio, $server): void {
    $radio->stop();
    $audio->stop();
    @rmdir($audio->directory());
    proc_terminate($server);
});
usleep(400000);
$url = 'http://127.0.0.1:' . $port . '/radio.wav';

$refused = $radio->play(['url' => $url, 'targets' => [$o]]);
assert_true(($refused['ok'] ?? true) === false && str_contains((string) $refused['error'], 'firmware'), 'old firmware asks for an update');

$play = $radio->play(['url' => $url, 'targets' => [$k], 'volume' => 40]);
assert_true(($play['ok'] ?? false) === true, 'play on Round: ' . json_encode($play));
assert_true($play['radio']['playing'] && $play['radio']['active_targets'] === [$k], 'Round is the active speaker');

$f = round_frame($radio->roundAudioFrame($kitchen['id'], 0, 0));
assert_true(($f['flags'] & YarboRoundAudio::FLAG_ACTIVE) && !($f['flags'] & YarboRoundAudio::FLAG_CLIP), 'live frame');
assert_true($f['volume'] === 40 && $f['rate'] === 22050 && $f['name'] === 'Custom stream', 'live frame details');
$session = $f['session'];
$pos = $f['pos'] + strlen($f['pcm']);
$got = strlen($f['pcm']);
for ($i = 0; $i < 30 && $got < 20000; $i++) {
    usleep(200000);
    $f = round_frame($radio->roundAudioFrame($kitchen['id'], $session, $pos));
    assert_true($f['session'] === $session && $f['pos'] === $pos, 'live audio is continuous');
    $pos += strlen($f['pcm']);
    $got += strlen($f['pcm']);
}
assert_true($got >= 20000, 'live audio arrives');
assert_true(round_frame($radio->roundAudioFrame($study['id'], 0, 0))['flags'] === 0, 'unticked Round stays idle');

$radio->setVolume(['volume' => 70, 'targets' => [$k]]);
$peek = round_frame($radio->roundAudioFrame($kitchen['id'], $session, $pos, false, true));
assert_true($peek['volume'] === 70 && $peek['pcm'] === '' && $peek['session'] === $session, 'volume applies live');

$added = $radio->setTargets(['targets' => [$k, $s]]);
assert_true(($added['ok'] ?? false) && count($added['radio']['active_targets']) === 2, 'add a second Round');
assert_true(round_frame($radio->roundAudioFrame($study['id'], 0, 0))['session'] === $session, 'second Round joins the same stream');
$radio->stopRoundDevice($study['id']);
assert_true($radio->status()['active_targets'] === [$k], 'stop on one device keeps the other');

$announce = $radio->play(['station_id' => 'announce', 'clip_path' => $clip, 'targets' => [$k]]);
assert_true(($announce['ok'] ?? false) && $announce['radio']['station_id'] === 'announce' && $announce['radio']['playing'], 'announce on Round');
assert_true($announce['radio']['ends_at'] >= time() + 10, 'announcement waits for the device');
$radio->setVolume(['volume' => 50, 'targets' => [$k]]);
assert_true($radio->status()['ends_at'] !== null, 'volume keeps announcement end');

$a = round_frame($radio->roundAudioFrame($kitchen['id'], $session, $pos));
assert_true(($a['flags'] & YarboRoundAudio::FLAG_ANNOUNCE) && ($a['flags'] & YarboRoundAudio::FLAG_CLIP), 'announcement frame');
assert_true($a['pos'] === 0 && $a['session'] !== $session, 'announcement starts at the beginning');
$clipSession = $a['session'];
$clipPos = strlen($a['pcm']);
$b = round_frame($radio->roundAudioFrame($kitchen['id'], $clipSession, $clipPos));
assert_true(($b['flags'] & YarboRoundAudio::FLAG_EOF) && $b['pos'] === $clipPos, 'announcement end');
assert_true(abs(($clipPos + strlen($b['pcm'])) / YarboRoundAudio::BYTES_PER_SECOND - 3) < 0.1, 'whole announcement delivered');

$after = round_frame($radio->roundAudioFrame($kitchen['id'], $clipSession, $clipPos + strlen($b['pcm']), true));
assert_true(($after['flags'] & YarboRoundAudio::FLAG_ACTIVE) && !($after['flags'] & YarboRoundAudio::FLAG_CLIP), 'radio resumes after announcement');
assert_true($radio->status()['station_id'] === 'custom', 'status shows resumed radio');

$spokenPath = $root . '/data/spoken.wav';
exec(escapeshellarg($ffmpeg) . ' -loglevel error -f lavfi -i sine=frequency=660:duration=1 ' . escapeshellarg($spokenPath));
$spoken = (string) file_get_contents($spokenPath);
$sent = $radio->playRoundAnnounce($spoken, 'Kitchen');
assert_true(($sent['ok'] ?? false) === true && ($sent['radio']['station_id'] ?? '') === 'announce', 'Round microphone clip plays: ' . json_encode($sent));
assert_true(($sent['radio']['station_name'] ?? '') === 'Kitchen', 'announcement is named after the device');
$radio->stop();

$radio->stopRoundDevice($kitchen['id']);
assert_true(!$radio->status()['playing'], 'stopping the last Round stops radio');
assert_true(round_frame($radio->roundAudioFrame($kitchen['id'], 0, 0))['flags'] === 0, 'idle after stop');

// AirPlay fan-out feeds the Round buffer.
$fifo = $root . '/data/test.fifo';
exec('mkfifo ' . escapeshellarg($fifo));
$started = $audio->start($ffmpeg, '', 'airplay');
assert_true($started['ok'], 'airplay buffer');
$fanout = new ReflectionMethod(YarboUnifiRadio::class, 'spawnAirplayFanout');
$fanout->setAccessible(true);
$pid = $fanout->invoke($radio, $ffmpeg, $fifo, [], 50, 0, true);
assert_true($pid > 0, 'Round-only AirPlay fan-out: ' . @file_get_contents($root . '/data/unifi-radio-airplay.log'));
$feeder = (int) shell_exec('cat /dev/zero > ' . escapeshellarg($fifo) . ' 2>/dev/null & echo $!');
$len = 0;
for ($i = 0; $i < 60 && $len === 0; $i++) {
    usleep(150000);
    $len = strlen(round_frame($audio->chunk($started['session'], 0, 0, 50, 'AirPlay', false))['pcm']);
}
exec('kill ' . $feeder . ' ' . $pid . ' 2>/dev/null');
assert_true($len > 0, 'AirPlay audio reaches the Round buffer');
$audio->stop();

echo "ok round radio\n";

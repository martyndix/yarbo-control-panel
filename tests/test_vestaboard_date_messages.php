<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

function codes_for(string $text): array
{
    $row = array_fill(0, 15, 0);
    $chars = str_split(strtoupper($text));
    foreach ($chars as $i => $ch) {
        if ($i >= 15) {
            break;
        }
        $ord = ord($ch);
        $row[$i] = ($ord >= 65 && $ord <= 90) ? $ord - 64 : 0;
    }

    return [$row, array_fill(0, 15, 0), array_fill(0, 15, 0)];
}

$root = sys_get_temp_dir() . '/yarbo-vb-date-' . bin2hex(random_bytes(3));
mkdir($root . '/data', 0775, true);
file_put_contents($root . '/data/hub-config.json', json_encode([
    'modules' => [
        'yarbo' => true,
        'powerwall' => true,
        'lymow' => true,
        'home' => false,
        'unifi' => false,
    ],
    'vestaboard_live' => 'powerwall',
], JSON_UNESCAPED_SLASHES));
file_put_contents($root . '/data/vestaboard-config.json', json_encode([
    'enabled' => true,
    'transport' => 'local',
    'api_key' => 'test-key',
    'quiet_timezone' => 'Europe/Zurich',
    'smart_display' => true,
    'rotate_enabled' => true,
    'rotate_views' => ['yarbo', 'powerwall'],
    'rotate_minutes' => 5,
    'rotate_at' => gmdate('c', time() - 400),
    'rotate_started_at' => gmdate('c'),
], JSON_UNESCAPED_SLASHES));

$hub = new Yarbo\YarboHub($root);
$vb = new Yarbo\YarboVestaboard($root);
$vb->setNowForTest(new DateTimeImmutable('2026-12-25 15:00:00', new DateTimeZone('Europe/Zurich')));

assert_true($vb->save([
    'date_messages' => [
        ['date' => '2026-12-26', 'codes' => codes_for('BOXING')],
        ['date' => '2026-12-25', 'codes' => codes_for('MERRY')],
        ['date' => 'not-a-date', 'codes' => codes_for('NOPE')],
    ],
]), 'save date messages');
$saved = $vb->load()['date_messages'];
assert_true(count($saved) === 2, 'invalid date dropped: ' . json_encode($saved));
assert_true($saved[0]['date'] === '2026-12-25' && $saved[1]['date'] === '2026-12-26', 'dates sorted');

assert_true($vb->save([
    'date_messages' => [
        ['date' => '2026-12-25', 'codes' => codes_for('XMAS')],
        ['date' => '2026-12-26', 'codes' => codes_for('BOXING')],
    ],
]), 'replace same date');
assert_true($vb->dateMessageCodes('2026-12-25') === Yarbo\YarboVestaboard::normalizeQuietCodes(codes_for('XMAS')), 'same date replaced');

assert_true($vb->panelDate() === '2026-12-25', 'panel date uses Vestaboard timezone');
assert_true($vb->dateMessageShouldShow() === true, 'today message is the daytime default');
$day = $vb->dateMessageLayout();
assert_true(($day['verb'] ?? '') === 'DATE', 'date layout verb');
assert_true(str_starts_with((string) ($day['lines'][0] ?? ''), 'XMAS'), 'date layout text: ' . json_encode($day['lines'] ?? null));

$preview = $vb->preview('live');
assert_true(($preview['verb'] ?? '') === 'DATE', 'live preview shows the date message');

$dash = $vb->dashboardPayload(null, true);
assert_true(($dash['verb'] ?? '') === 'DATE', 'dashboard shows the date message: ' . json_encode($dash['verb'] ?? null));

$ref = new ReflectionClass($vb);
$rotate = $ref->getMethod('maybeAdvanceRotation');
$rotate->setAccessible(true);
assert_true($rotate->invoke($vb) === false, 'rotate does not leave the date message');
assert_true($hub->vestaboardLive() === 'powerwall', 'rotate left the live page alone');

$r = $vb->applyActivityLivePolicy(
    ['mowing' => true, 'error' => false],
    ['mowing' => false, 'error' => false]
);
assert_true(!empty($r['active']) && $hub->vestaboardLive() === 'yarbo', 'smart display still switches to the mower');
assert_true($vb->dateMessageShouldShow() === false, 'date message yields while the robot is out');

$r = $vb->applyActivityLivePolicy(
    ['mowing' => false, 'error' => false],
    ['mowing' => false, 'error' => false]
);
assert_true(empty($r['active']), 'job ended');
assert_true($vb->dateMessageShouldShow() === true, 'smart display returns to the date message');

$vb->save(['date_live_override' => '2026-12-25']);
assert_true($vb->dateMessageShouldShow() === false, 'a pill tap holds the live page for the rest of the day');
$vb->save(['date_live_override' => null]);

$cfgPath = $root . '/data/vestaboard-config.json';
$cfg = json_decode((string) file_get_contents($cfgPath), true);
$cfg['night_hours_enabled'] = true;
$cfg['night_start'] = '22:00';
$cfg['night_end'] = '07:00';
$cfg['quiet_hours_enabled'] = false;
file_put_contents($cfgPath, json_encode($cfg));
$vb->setNowForTest(new DateTimeImmutable('2026-12-25 23:10:00', new DateTimeZone('Europe/Zurich')));
assert_true($vb->isNightHours() === true, 'night hours active');
$secure = $vb->nightLayout(false);
assert_true(($secure['verb'] ?? '') === 'DATE', 'secure night uses the date message');
assert_true(str_starts_with((string) ($secure['lines'][0] ?? ''), 'XMAS'), 'secure night text');
assert_true(!str_contains(implode(' ', $secure['lines']), 'HOUSE SECURE'), 'house secure replaced');
$open = $vb->nightLayout(true, 'door');
assert_true(($open['verb'] ?? '') === 'NIGHT_OPEN' || str_contains(implode(' ', $open['lines'] ?? []), 'OPEN'), 'open alert unchanged: ' . json_encode($open));

$nightDash = $vb->dashboardPayload(null, true);
assert_true(($nightDash['night_hours'] ?? false) === true, 'dashboard still in night hours');
assert_true(($nightDash['verb'] ?? '') === 'DATE', 'night dashboard shows the date message while secure');

$cfg = json_decode((string) file_get_contents($cfgPath), true);
$cfg['night_hours_enabled'] = false;
$cfg['quiet_hours_enabled'] = true;
$cfg['quiet_start'] = '22:00';
$cfg['quiet_end'] = '07:00';
file_put_contents($cfgPath, json_encode($cfg));
assert_true($vb->isQuietHours() === true, 'quiet hours active');
$quietDash = $vb->dashboardPayload(null, true);
assert_true(($quietDash['quiet_hours'] ?? false) === true, 'quiet hours still wins over the date message');
assert_true(($quietDash['verb'] ?? '') === 'QUIET', 'quiet layout stays');

$cfg = json_decode((string) file_get_contents($cfgPath), true);
$cfg['quiet_hours_enabled'] = false;
$cfg['night_hours_enabled'] = false;
file_put_contents($cfgPath, json_encode($cfg));
$vb->setNowForTest(new DateTimeImmutable('2026-12-26 00:05:00', new DateTimeZone('Europe/Zurich')));
assert_true($vb->panelDate() === '2026-12-26', 'midnight moves the panel date');
assert_true(str_starts_with((string) ($vb->dateMessageLayout()['lines'][0] ?? ''), 'BOXING'), 'next date message applies after midnight');

$vb->save(['date_live_override' => '2026-12-25']);
assert_true($vb->dateMessageShouldShow() === true, 'yesterday pill override does not hold today');

$vb->setNowForTest(new DateTimeImmutable('2026-12-27 10:00:00', new DateTimeZone('Europe/Zurich')));
assert_true($vb->dateMessageShouldShow() === false, 'a day with no message returns to the live page');
$live = $vb->preview('live');
assert_true(($live['verb'] ?? '') !== 'DATE', 'live preview is the normal page the next day');

assert_true($vb->save([
    'date_messages' => [
        ['date' => '2026-12-26', 'codes' => codes_for('BOXING')],
    ],
]), 'remove a date');
assert_true($vb->dateMessageCodes('2026-12-25') === null, 'removed date is gone');

$shown = codes_for('NOW SHOWING');
$shown[1] = codes_for('ON THE NOTE')[0];
assert_true($vb->save(['board_codes' => $shown]), 'remember the board write');
$displayed = $vb->displayedBoard();
assert_true(($displayed['ok'] ?? false) === true, 'displayed board ok');
assert_true(($displayed['source'] ?? '') === 'board', 'displayed board prefers the last write');
assert_true(($displayed['codes'] ?? null) === Yarbo\YarboVestaboard::normalizeLiveCodes($shown), 'displayed codes match the board: ' . json_encode($displayed['lines'] ?? null));
assert_true(str_starts_with((string) ($displayed['lines'][0] ?? ''), 'NOW SHOWING'), 'displayed line 1');
assert_true(str_starts_with((string) ($displayed['lines'][1] ?? ''), 'ON THE NOTE'), 'displayed line 2');

$cfg = json_decode((string) file_get_contents($cfgPath), true);
$cfg['board_codes'] = null;
file_put_contents($cfgPath, json_encode($cfg));
$fallback = $vb->displayedBoard();
assert_true(($fallback['ok'] ?? false) === true, 'displayed board falls back when nothing has been written');
assert_true(($fallback['source'] ?? '') === 'live', 'fallback source is the live layout');
assert_true(is_array($fallback['codes'] ?? null) && count($fallback['codes']) === 3, 'fallback codes are 3x15');

assert_true($vb->save([
    'date_messages' => [
        ['date' => '2025-12-25', 'codes' => codes_for('OLDER'), 'yearly' => true],
        ['date' => '2024-02-29', 'codes' => codes_for('LEAP'), 'yearly' => true],
        ['date' => '2027-12-25', 'codes' => codes_for('ONCE'), 'yearly' => false],
        ['date' => '2026-12-25', 'codes' => codes_for('XMAS'), 'yearly' => true],
    ],
]), 'save yearly date messages');
$yearlySaved = $vb->load()['date_messages'];
$yearlyRows = array_values(array_filter($yearlySaved, static fn(array $row): bool => !empty($row['yearly'])));
assert_true(count($yearlyRows) === 2, 'one yearly message per month and day: ' . json_encode($yearlySaved));
assert_true($vb->dateMessageCodes('2026-12-25') === Yarbo\YarboVestaboard::normalizeQuietCodes(codes_for('XMAS')), 'later yearly save replaces the same month and day');
assert_true($vb->dateMessageCodes('2028-12-25') === Yarbo\YarboVestaboard::normalizeQuietCodes(codes_for('XMAS')), 'yearly message matches the next year');
assert_true($vb->dateMessageCodes('2027-12-25') === Yarbo\YarboVestaboard::normalizeQuietCodes(codes_for('ONCE')), 'exact date wins over the yearly message');
assert_true($vb->dateMessageCodes('2028-12-26') === null, 'yearly message stays on its own date');
assert_true($vb->dateMessageCodes('2028-02-29') === Yarbo\YarboVestaboard::normalizeQuietCodes(codes_for('LEAP')), '29 February repeats in a leap year');
assert_true($vb->dateMessageCodes('2027-02-28') === null, '29 February does not move in a non-leap year');
assert_true($vb->dateMessageCodes('2027-03-01') === null, '29 February does not move to 1 March');

$vb->setNowForTest(new DateTimeImmutable('2028-12-25 15:00:00', new DateTimeZone('Europe/Zurich')));
assert_true($vb->dateMessageShouldShow() === true, 'yearly message is the daytime default next year');
assert_true(str_starts_with((string) ($vb->dateMessageLayout()['lines'][0] ?? ''), 'XMAS'), 'yearly layout text');

echo "test_vestaboard_date_messages.php OK\n";

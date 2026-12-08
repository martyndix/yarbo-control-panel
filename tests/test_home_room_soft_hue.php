<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/YarboHome.php';
require_once dirname(__DIR__) . '/src/YarboUnifi.php';

function assert_true(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, $msg . "\n");
        exit(1);
    }
}

$homePhp = (string) file_get_contents(dirname(__DIR__) . '/src/YarboHome.php');
$unifiPhp = (string) file_get_contents(dirname(__DIR__) . '/src/YarboUnifi.php');
$change = (string) file_get_contents(dirname(__DIR__) . '/CHANGELOG.md');

assert_true(str_contains($change, '## [5.0.223]'), 'changelog 5.0.223');
assert_true(str_contains($homePhp, 'function isSoftRoomControlError'), 'soft room rematch helper');
assert_true(
    Yarbo\YarboHome::isSoftRoomControlError(
        'Could not control that Hue light. Tap Look for devices so Home can use the working endpoint.'
    ),
    'Hue rematch toast is soft'
);
assert_true(
    !Yarbo\YarboHome::isSoftRoomControlError('Matter command timed out (13:10 On)'),
    'hard timeout stays hard'
);
assert_true(str_contains($homePhp, '$softOnly'), 'batch summary soft-only path');
assert_true(str_contains($homePhp, 'looksLikeLeftoverHueEndpoint($row)'), 'room lights skip leftover Hue');
assert_true(str_contains($unifiPhp, 'keptRin'), 'Protect sensors refresh keeps USL In rows');
assert_true(
    str_contains($unifiPhp, 'wipe them or Cellar inputs vanish'),
    'comment documents Cellar input flicker'
);

echo "ok: room soft Hue rematch + USL In stick across sensor refresh\n";

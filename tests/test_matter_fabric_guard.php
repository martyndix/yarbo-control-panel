<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Yarbo\YarboHome;

function assert_true(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, $message . "\n");
        exit(1);
    }
}

$root = dirname(__DIR__);
$homePhp = (string) file_get_contents($root . '/src/YarboHome.php');
$agent = (string) file_get_contents($root . '/scripts/matter_agent.py');
$commission = (string) file_get_contents($root . '/scripts/homebridge_matter_commission.php');
$matterSh = (string) file_get_contents($root . '/scripts/lib/matter_server.sh');
$css = (string) file_get_contents($root . '/public/assets/style.css');
$js = (string) file_get_contents($root . '/public/assets/app.js');
$api = (string) file_get_contents($root . '/public/api/home.php');
$change = (string) file_get_contents($root . '/CHANGELOG.md');
$docs = (string) file_get_contents($root . '/docs/home.md');

assert_true(str_contains($agent, 'docker-copy-staging'), 'matter agent copies via staging dir');
assert_true(str_contains($agent, 'never overwrite with a thinner Docker file'), 'matter agent keeps richer host fabric');
assert_true(str_contains($commission, 'Do NOT call startSetup()'), 'Link Matter does not recreate Matter server');
assert_true(str_contains($matterSh, 'yarbo_matter_backup_storage_before_recreate'), 'matter_server backs up before recreate');
assert_true(str_contains($homePhp, 'restoreFabricFromSnapshots'), 'Home can restore fabric from snapshots');
assert_true(str_contains($homePhp, 'latest-matter-server'), 'Home snapshots matter-server into pre-matter-link');
assert_true(str_contains($api, "'restore_fabric'"), 'API exposes restore_fabric');
assert_true(str_contains($api, 'friendly_error($e)'), 'Home GET returns JSON on dashboard failure');

assert_true(str_contains($css, '#home-card:not(.home-card--manage) .home-add-wrap'), 'add forms hide until manage');
assert_true(!preg_match('/#home-card\.home-card--empty\s+\.home-add-wrap\s*\{\s*display:\s*block/s', $css), 'empty Home must not force add forms open');
assert_true(str_contains($css, '#home-card.home-card--empty:not(.home-card--manage) #home-setup'), 'setup button hides on empty until manage');
assert_true(str_contains($js, 'Tap ⚙️ to pair'), 'empty hint points at manage gear');
assert_true(str_contains($js, 'Do not treat a dashboard fetch failure as Matter setup failure'), 'load error must not fake Matter setup fail');

assert_true(str_contains($change, '## [5.0.254]'), 'changelog 5.0.254');
assert_true(str_contains($docs, 'disk 0 files'), 'docs mention disk 0 fabric recovery');

$tmp = sys_get_temp_dir() . '/yarbo-fabric-restore-' . bin2hex(random_bytes(3));
mkdir($tmp . '/data/matter-server', 0775, true);
mkdir($tmp . '/data/home-pre-matter-link/latest-matter-server', 0775, true);
file_put_contents(
    $tmp . '/data/home-pre-matter-link/latest-matter-server/chip.json',
    json_encode(['ok' => true, 'fabric' => 'restored-test'], JSON_UNESCAPED_SLASHES)
);
$home = new YarboHome($tmp);
$result = $home->restoreFabricFromSnapshots();
assert_true(($result['ok'] ?? false) === true, 'restore reports ok');
assert_true(in_array('chip.json', $result['restored'] ?? [], true), 'restore copies chip.json');
assert_true(is_file($tmp . '/data/matter-server/chip.json'), 'chip.json landed in matter-server');
$again = $home->restoreFabricFromSnapshots();
assert_true(($again['source'] ?? '') === 'present', 'second restore is a no-op when fabric present');

echo "test_matter_fabric_guard.php OK\n";

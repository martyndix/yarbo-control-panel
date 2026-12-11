<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/src/YarboUpdate.php';

function assert_true(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
}

$change = file_get_contents($root . '/CHANGELOG.md');
assert_true(is_string($change) && str_contains($change, '## [5.0.230]'), 'changelog 5.0.230');
assert_true(str_contains($change, 'pi_enable_git_updates'), 'changelog mentions convert script');

$enable = $root . '/scripts/pi_enable_git_updates.sh';
assert_true(is_file($enable), 'pi_enable_git_updates.sh exists');
$enableBody = (string) file_get_contents($enable);
assert_true(str_contains($enableBody, 'git clone'), 'convert script clones');
assert_true(str_contains($enableBody, 'config.php'), 'convert script restores config.php');
assert_true(str_contains($enableBody, 'data/'), 'convert script restores data/');

$boot = (string) file_get_contents($root . '/scripts/pi_sd_bootstrap.sh');
assert_true(str_contains($boot, 'Prefer a real git clone'), 'bootstrap prefers git');
assert_true(str_contains($boot, 'install_from_git'), 'bootstrap still has git install');
assert_true(str_contains($boot, 'pi_enable_git_updates'), 'bootstrap points at convert script');

$tmp = sys_get_temp_dir() . '/yarbo-nogit-' . bin2hex(random_bytes(4));
mkdir($tmp . '/scripts', 0777, true);
file_put_contents($tmp . '/scripts/update.sh', "#!/bin/sh\n");

$updater = new Yarbo\YarboUpdate($tmp);
assert_true(!$updater->isGitInstall(), 'no .git → not git install');
$status = $updater->status(false);
assert_true(($status['git_install'] ?? true) === false, 'status git_install false');
assert_true(isset($status['convert_command']) && str_contains((string) $status['convert_command'], 'pi_enable_git_updates.sh'), 'status includes convert_command');

$js = (string) file_get_contents($root . '/public/assets/app.js');
assert_true(str_contains($js, 'convert_command'), 'UI uses convert_command');
assert_true(str_contains($js, 'SSH to the Pi and run once'), 'UI points at SSH convert');

fwrite(STDOUT, "ok\n");

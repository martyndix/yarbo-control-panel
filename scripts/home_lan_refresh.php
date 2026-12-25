#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Background Shelly status and stateful HTTP-switch status so Home can
 * follow the devices without blocking the panel.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

$root = $argv[1] ?? dirname(__DIR__);
if (!is_dir($root)) {
    fwrite(STDERR, "home_lan_refresh: bad root\n");
    exit(1);
}

(new Yarbo\YarboShelly($root))->refreshAll();
(new Yarbo\YarboHttpSwitch($root))->refreshAll();
@unlink($root . '/data/home-lan-refresh.lock');

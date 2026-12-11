#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Background: refresh weather cache after a location save and nudge Vestaboard Weather.
 * Keep this off the Settings save HTTP path — Open-Meteo / met.no can exceed Funnel timeouts.
 */

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use Yarbo\YarboHomeAutomations;
use Yarbo\YarboHub;
use Yarbo\YarboVestaboard;
use Yarbo\YarboWeather;

$auto = new YarboHomeAutomations($root);
$coords = $auto->resolveCoords();
$lat = isset($coords['latitude']) && is_numeric($coords['latitude']) ? (float) $coords['latitude'] : null;
$lon = isset($coords['longitude']) && is_numeric($coords['longitude']) ? (float) $coords['longitude'] : null;
$weather = (new YarboWeather($root))->forCoords($lat, $lon);
if (!($weather['ok'] ?? false) || !is_numeric($weather['temp_c'] ?? null)) {
    fwrite(STDERR, 'weather refresh: ' . (string) ($weather['error'] ?? 'failed') . "\n");
    exit(1);
}

try {
    $vb = new YarboVestaboard($root);
    if (!($vb->load()['enabled'] ?? false)) {
        exit(0);
    }
    $hub = new YarboHub($root);
    if ($hub->vestaboardLive() !== YarboHub::LIVE_WEATHER) {
        exit(0);
    }
    $vb->sendNow();
} catch (Throwable $e) {
    fwrite(STDERR, 'weather refresh vestaboard: ' . $e->getMessage() . "\n");
    exit(1);
}

exit(0);

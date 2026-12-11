#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Background: refresh weather cache after a location save and nudge Vestaboard Weather.
 * Keep this off the Settings save HTTP path — forecast HTTP can exceed Funnel timeouts.
 *
 * Usage:
 *   php scripts/weather_refresh.php
 *   php scripts/weather_refresh.php --verbose
 */

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use Yarbo\YarboHomeAutomations;
use Yarbo\YarboHub;
use Yarbo\YarboVestaboard;
use Yarbo\YarboWeather;

$verbose = in_array('--verbose', $argv, true) || in_array('-v', $argv, true);

$auto = new YarboHomeAutomations($root);
$coords = $auto->resolveCoords();
$lat = isset($coords['latitude']) && is_numeric($coords['latitude']) ? (float) $coords['latitude'] : null;
$lon = isset($coords['longitude']) && is_numeric($coords['longitude']) ? (float) $coords['longitude'] : null;
$source = (string) ($coords['source'] ?? '');

if ($verbose) {
    fwrite(STDOUT, sprintf(
        "coords: lat=%s lon=%s source=%s\n",
        $lat === null ? 'null' : (string) $lat,
        $lon === null ? 'null' : (string) $lon,
        $source !== '' ? $source : 'none'
    ));
}

$weather = (new YarboWeather($root))->forCoords($lat, $lon);
if (!($weather['ok'] ?? false) || !is_numeric($weather['temp_c'] ?? null)) {
    $err = (string) ($weather['error'] ?? 'failed');
    fwrite(STDERR, 'weather refresh: ' . $err . "\n");
    if ($verbose) {
        fwrite(STDERR, "hint: CLI curl to met.no may work while PHP curl fails — update to 5.0.243+ uses curl -4 as fallback.\n");
        fwrite(STDERR, "try: curl -4 -fsS -A 'YarboControlPanel/weather' 'https://api.met.no/weatherapi/locationforecast/2.0/compact?lat={$lat}&lon={$lon}' | head -c 200\n");
    }
    exit(1);
}

if ($verbose) {
    fwrite(STDOUT, sprintf(
        "forecast ok: %.1f°C %s (cache written)\n",
        (float) $weather['temp_c'],
        (string) ($weather['label'] ?? '')
    ));
}

try {
    $vb = new YarboVestaboard($root);
    if (!($vb->load()['enabled'] ?? false)) {
        if ($verbose) {
            fwrite(STDOUT, "vestaboard disabled — cache only\n");
        }
        exit(0);
    }
    $hub = new YarboHub($root);
    if ($hub->vestaboardLive() !== YarboHub::LIVE_WEATHER) {
        if ($verbose) {
            fwrite(STDOUT, 'vestaboard live is ' . $hub->vestaboardLive() . " — switch to Weather to rewrite the Note\n");
        }
        exit(0);
    }
    $sent = $vb->sendNow();
    if ($verbose) {
        fwrite(STDOUT, !empty($sent['sent']) ? "vestaboard weather sent\n" : "vestaboard send: " . json_encode($sent) . "\n");
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'weather refresh vestaboard: ' . $e->getMessage() . "\n");
    exit(1);
}

exit(0);

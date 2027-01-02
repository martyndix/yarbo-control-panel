<?php

declare(strict_types=1);

function panel_version(): string
{
    $changelog = dirname(__DIR__) . '/CHANGELOG.md';
    if (!is_file($changelog)) {
        return '0';
    }

    $handle = fopen($changelog, 'rb');
    if ($handle === false) {
        return '0';
    }

    while (($line = fgets($handle)) !== false) {
        if (preg_match('/^## \[([^\]]+)\]/', $line, $matches) && $matches[1] !== 'Unreleased') {
            fclose($handle);

            return $matches[1];
        }
    }

    fclose($handle);

    return '0';
}

$panelVersion = panel_version();
$jsMtime = (int) (@filemtime(__DIR__ . '/assets/app.js') ?: 0);
$cssMtime = (int) (@filemtime(__DIR__ . '/assets/style.css') ?: 0);
$assetVersion = $panelVersion . '.' . (string) (max($jsMtime, $cssMtime) ?: time());
require_once dirname(__DIR__) . '/src/YarboHub.php';
$hub = new \Yarbo\YarboHub(dirname(__DIR__));
$panelTitle = \Yarbo\YarboHub::panelTitle($hub->houseName());
$panelTitleSafe = htmlspecialchars($panelTitle, ENT_QUOTES | ENT_HTML5, 'UTF-8');
$credentialBannerText = implode("\n", array_values(array_filter(array_map(
    static fn(array $row): string => trim((string) ($row['message'] ?? '')),
    $hub->connectionWarnings()
))));
$credentialBannerSafe = htmlspecialchars($credentialBannerText, ENT_QUOTES | ENT_HTML5, 'UTF-8');

/**
 * Shared backlight / screen controls for each PaperMono alert row.
 */
function papermono_alert_goto_controls(string $key, string $defaultPage, bool $lightDefault = true): string
{
    // value => [fallback label, menu_labels key or '' for fixed names]
    $pages = [
        'none' => ['Stay put', ''],
        'lock' => ['Lock screen', ''],
        'mail' => ['MAIL', 'radio'],
        'note' => ['NOTE', 'note'],
        'yarbo' => ['Yarbo', ''],
        'lymow' => ['Lymow', ''],
        'powerwall' => ['POWER', 'powerwall'],
        'robots' => ['ROBOTS', 'robots'],
        'access' => ['ACCESS', 'access'],
        'house' => ['HOUSE', 'house'],
        'heat' => ['HEAT', 'heat'],
        'device' => ['DEVICE', 'device'],
    ];
    $keySafe = htmlspecialchars($key, ENT_QUOTES, 'UTF-8');
    $lightChecked = $lightDefault ? ' checked' : '';
    $opts = '';
    foreach ($pages as $value => [$label, $menuKey]) {
        $sel = $value === $defaultPage ? ' selected' : '';
        $menuAttr = $menuKey !== ''
            ? ' data-menu-label-for="' . htmlspecialchars($menuKey, ENT_QUOTES, 'UTF-8') . '"'
            : '';
        $opts .= '<option value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"'
            . ' data-default-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '"'
            . $menuAttr . $sel . '>'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</option>';
    }

    return <<<HTML
<label class="settings-checkbox"><input type="checkbox" data-alert-light="{$keySafe}"{$lightChecked}><span>Backlight</span></label>
<label class="papermono-alert-bright"><span class="label">%</span>
    <input type="number" data-alert-brightness="{$keySafe}" min="0" max="100" step="5" value="100">
</label>
<label class="papermono-alert-page"><span class="label">Screen</span>
    <select data-alert-page="{$keySafe}">{$opts}</select>
</label>
HTML;
}
?>
<!DOCTYPE html>
<html lang="en" data-panel-version="<?= htmlspecialchars($panelVersion, ENT_QUOTES, 'UTF-8') ?>" data-yarbo-module="<?= $hub->enabled(\Yarbo\YarboHub::MODULE_YARBO) ? '1' : '0' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $panelTitleSafe ?></title>
    <script>
        (function () {
            try {
                var theme = localStorage.getItem('yarbo_theme') || 'auto';
                var resolved = theme;
                if (theme === 'auto') {
                    resolved = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
                }
                document.documentElement.setAttribute('data-theme', resolved);
            } catch (e) {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
        })();
    </script>
    <link rel="stylesheet" href="/assets/style.css?v=<?= htmlspecialchars($assetVersion, ENT_QUOTES, 'UTF-8') ?>">
    <link
        rel="stylesheet"
        href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
        integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY="
        crossorigin=""
    >
</head>
<body>
<?php
$config = require dirname(__DIR__) . '/config.php';
?>
    <main class="container">
        <header class="app-header">
            <div class="app-header-top">
            <div class="app-header-brand">
                <h1 id="panel-title"><?= $panelTitleSafe ?></h1>
                <span id="panel-weather" class="panel-weather home-weather hidden" hidden aria-live="polite"></span>
                <p class="robot-name hidden" id="device-name"></p>
            </div>
            <div class="header-actions">
                <div id="radio-open-wrap" class="header-action-wrap hidden">
                    <button
                        type="button"
                        id="radio-open"
                        class="btn btn-secondary btn-settings"
                        aria-controls="radio-player-modal"
                        aria-expanded="false"
                        aria-label="Radio Player"
                    >Radio</button>
                    <span
                        id="radio-playing-badge"
                        class="radio-playing-badge hidden"
                        aria-hidden="true"
                        title="Radio playing"
                    ></span>
                </div>
                <div id="mail-open-wrap" class="header-action-wrap hidden">
                    <button
                        type="button"
                        id="mail-open"
                        class="btn btn-secondary btn-settings"
                        aria-controls="mail-page"
                        aria-expanded="false"
                    >Messages</button>
                    <span
                        id="mail-unread-badge"
                        class="settings-update-badge hidden"
                        aria-hidden="true"
                        title="Unread messages"
                    ></span>
                </div>
                <div class="header-action-wrap">
                    <button
                        type="button"
                        id="settings-open"
                        class="btn btn-secondary btn-settings"
                        aria-controls="settings-page"
                        aria-expanded="false"
                    >Settings</button>
                    <span
                        id="settings-update-badge"
                        class="settings-update-badge hidden"
                        aria-hidden="true"
                        title="Panel update available"
                    ></span>
                </div>
            </div>
            </div>
            <nav class="module-switcher hidden" id="module-switcher" aria-label="Modules"></nav>
        </header>

        <section id="error-banner" class="banner error hidden" role="alert"></section>
        <section
            id="credential-banner"
            class="banner warning<?= $credentialBannerText === '' ? ' hidden' : '' ?>"
            role="status"
        ><?= $credentialBannerSafe ?></section>

        <div id="panel-sections" class="panel-sections">

        <section class="card panel-section status-card" data-panel-id="status" data-module="yarbo">
            <div class="section-header section-header--simple">
                <h2>Status</h2>
                <button type="button" class="section-drag-handle" draggable="true" aria-label="Drag to reorder" title="Drag to reorder">⋮⋮</button>
            </div>
            <div class="status-grid">
                <div class="stat">
                    <span class="label">Battery</span>
                    <span id="battery" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">State</span>
                    <span id="state" class="value badge">—</span>
                </div>
                <div class="stat">
                    <span class="label">Charging</span>
                    <span id="charging" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">Heading</span>
                    <span id="heading" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">Head</span>
                    <span id="head-type" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">Error</span>
                    <span id="error-code" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">Rain</span>
                    <span id="rain" class="value">—</span>
                </div>
            </div>
            <p class="updated">Last updated: <span id="updated-at">never</span></p>
        </section>

        <section class="card panel-section vestaboard-card hidden" id="vestaboard-card" data-panel-id="vestaboard" data-module="shared">
            <div class="section-header section-header--simple vestaboard-card-header">
                <div class="vestaboard-card-heading">
                    <h2>Vestaboard Note</h2>
                    <nav class="vestaboard-live-switch hidden" id="vestaboard-live-switch" aria-label="Vestaboard view">
                        <button type="button" class="module-switcher-btn" data-vestaboard-live="yarbo">Yarbo</button>
                        <button type="button" class="module-switcher-btn" data-vestaboard-live="powerwall">Powerwall</button>
                        <button type="button" class="module-switcher-btn" data-vestaboard-live="lymow">Lymow</button>
                        <button type="button" class="module-switcher-btn" data-vestaboard-live="batteries">ALL</button>
                        <button type="button" class="module-switcher-btn" data-vestaboard-live="weather">Weather</button>
                        <button type="button" class="module-switcher-btn" id="vestaboard-rotate-open" aria-haspopup="dialog" aria-controls="vestaboard-rotate-modal">Rotate</button>
                    </nav>
                </div>
                <button type="button" class="section-drag-handle" draggable="true" aria-label="Drag to reorder" title="Drag to reorder">⋮⋮</button>
            </div>
            <p class="hint vestaboard-overnight-hint hidden" id="vestaboard-overnight-hint">Live views are locked during night or quiet hours. Messages from the Vestaboard app still appear, and <strong>Resume</strong> stays available when one is showing.</p>
            <div class="vestaboard-preview vestaboard-preview--dashboard" id="vestaboard-board" aria-label="Vestaboard Note 3 by 15 live display"></div>
            <p class="updated">Last written: <span id="vestaboard-updated-at">never</span><span id="vestaboard-updated-detail"></span></p>
            <button type="button" class="btn btn-secondary vestaboard-resume hidden" id="vestaboard-resume">Resume previous status</button>
        </section>

        <section class="card panel-section home-doors-card hidden module-pane-hidden" id="home-doors-card" data-panel-id="home-doors" data-module="home">
            <div class="section-header section-header--simple">
                <h2>DOORS / WINDOWS</h2>
            </div>
            <div id="home-doors-grid" class="home-device-grid home-doors-grid"></div>
        </section>

        <section class="card panel-section diagnostics-card" data-panel-id="diagnostics" data-module="yarbo">
            <div class="section-header section-header--simple">
                <h2>Connection &amp; Health</h2>
                <button type="button" class="section-drag-handle" draggable="true" aria-label="Drag to reorder" title="Drag to reorder">⋮⋮</button>
            </div>
            <div class="diagnostics-grid">
                <div class="stat">
                    <span class="label">Connection Type</span>
                    <span id="connection-type" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">Connection Status</span>
                    <span id="connection-status" class="value badge">—</span>
                </div>
                <div class="stat">
                    <span class="label">WiFi Network</span>
                    <span id="wifi-network" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">WiFi Signal</span>
                    <span id="wifi-signal" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">WiFi Security</span>
                    <span id="wifi-security" class="value">—</span>
                </div>
                <div class="stat" id="battery-temp-stat">
                    <span class="label">Battery Temp</span>
                    <button type="button" id="battery-temp" class="value value-button" disabled title="Cell temperatures">—</button>
                </div>
                <div class="stat">
                    <span class="label">Wireless Charge</span>
                    <span id="wireless-charge" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">RTK Status</span>
                    <span id="rtk-status" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">RTCM Age</span>
                    <span id="rtcm-age" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">Route Priority</span>
                    <span id="route-priority" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">Rain Sensor</span>
                    <span id="rain-sensor" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">Net Module</span>
                    <span id="net-module-status" class="value">—</span>
                </div>
            </div>
        </section>

        <section class="card panel-section map-card" data-panel-id="map" data-module="yarbo">
            <div class="section-header">
                <h2>Location Map</h2>
                <div class="section-header-actions">
                    <div class="map-mode">
                    <label>
                        <input type="radio" name="map-layer" value="street" checked>
                        Street
                    </label>
                    <label>
                        <input type="radio" name="map-layer" value="satellite">
                        Satellite
                    </label>
                    </div>
                    <button
                        type="button"
                        class="map-fullscreen-btn"
                        id="map-fullscreen"
                        aria-pressed="false"
                        title="Full screen"
                        aria-label="Full screen map"
                    >
                        <span class="map-fullscreen-btn__enter" aria-hidden="true">
                            <svg viewBox="0 0 16 16" width="16" height="16" focusable="false">
                                <path fill="currentColor" d="M2 6V2h4v1.5H3.5V6H2zm8-4h4v4h-1.5V3.5H10V2zM2 10h1.5v2.5H6V14H2v-4zm12 0v4h-4v-1.5h2.5V10H14z"/>
                            </svg>
                        </span>
                        <span class="map-fullscreen-btn__exit hidden" aria-hidden="true">
                            <svg viewBox="0 0 16 16" width="16" height="16" focusable="false">
                                <path fill="currentColor" d="M6 2v4H2V4.5h2.5V2H6zm4 0h1.5v2.5H14V6h-4V2zM2 11.5h2.5V14H6v-4H2v1.5zM10 10h4v1.5h-2.5V14H10v-4z"/>
                            </svg>
                        </span>
                    </button>
                    <button type="button" class="section-drag-handle" draggable="true" aria-label="Drag to reorder" title="Drag to reorder">⋮⋮</button>
                </div>
            </div>
            <p class="info-tip-inline">
                <button type="button" class="info-tip-btn" data-info-tip="map-intro-tip" aria-expanded="false" aria-controls="map-intro-tip" title="About Location Map">i</button>
                <span>Live GPS · read-only map</span>
            </p>
            <div id="map-intro-tip" class="info-tip-panel" hidden role="region" aria-label="About Location Map">
                <p>Live GPS from RTK telemetry. Valid GPS lock is required (outdoors). Map view is read-only — this panel never writes zones to Yarbo. Saved areas load via Yarbo cloud MQTT (local MQTT is closed on current firmware).</p>
            </div>
            <div class="map-actions">
                <button type="button" class="btn btn-secondary" id="map-load-areas">Load saved mowing areas</button>
                <button type="button" class="btn btn-secondary" id="map-load-backups">Load map backups</button>
            </div>
            <p id="map-listen-status" class="map-areas-status">Load the live map or a backup to view zones. Editing and Save to robot are disabled.</p>
            <div class="map-wrap">
                <div id="map" class="map"></div>
                <div id="map-loading" class="map-loading hidden" aria-live="polite" aria-busy="false">
                    <div class="map-loading-spinner" aria-hidden="true"></div>
                    <div class="map-loading-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100">
                        <div class="map-loading-bar-fill"></div>
                    </div>
                    <p id="map-loading-text" class="map-loading-text">Loading saved map areas…</p>
                </div>
            </div>
            <p id="map-status" class="map-status">Waiting for GPS fix...</p>
            <p id="map-areas-status" class="map-areas-status">Saved areas: not loaded yet.</p>
            <div id="map-inspector" class="map-inspector hidden">
                <details>
                    <summary>Map zones</summary>
                    <ul id="map-zone-list" class="map-zone-list"></ul>
                    <div class="map-editor-actions">
                        <button type="button" class="btn btn-secondary" id="map-export">Export GeoJSON</button>
                    </div>
                    <p class="hint map-editor-hint">Zones are view-only. Change boundaries in the Yarbo app — this panel only reads maps.</p>
                </details>
            </div>
        </section>

        <section class="card panel-section cameras-card" data-panel-id="cameras" data-module="yarbo">
            <div class="section-header">
                <h2>Cameras</h2>
                <div class="section-header-actions">
                    <div class="camera-mode">
                    <label>
                        <input type="radio" name="camera-mode" value="stream" checked>
                        Live
                    </label>
                    <label>
                        <input type="radio" name="camera-mode" value="snapshot">
                        Snapshot
                    </label>
                    </div>
                    <button type="button" class="section-drag-handle" draggable="true" aria-label="Drag to reorder" title="Drag to reorder">⋮⋮</button>
                </div>
            </div>
            <p class="info-tip-inline">
                <button type="button" class="info-tip-btn" data-info-tip="camera-intro-tip" aria-expanded="false" aria-controls="camera-intro-tip" title="About cameras">i</button>
                <span>Live cameras · HTTPS on home network</span>
            </p>
            <div id="camera-intro-tip" class="info-tip-panel" hidden role="region" aria-label="About cameras">
                <p>Start live view opens the four cameras via Yarbo’s video service on your home network. It stays off (and stops) on 4G. Use HTTPS so the browser can show pictures. Stopping here also stops Smart Vision in the Yarbo app. Drag a camera name onto another to move it. Drive stays off until a live picture is showing.</p>
            </div>
            <div id="camera-alert" class="banner warning hidden" role="status"></div>
            <ol id="camera-setup" class="camera-setup hidden"></ol>
            <div class="camera-toolbar" id="camera-toolbar">
                <div class="camera-actions">
                    <button type="button" class="btn" id="camera-live-start">Start live view</button>
                    <button type="button" class="btn btn-secondary" id="camera-live-stop" disabled>Stop view</button>
                </div>
                <div class="camera-controls" id="control-tiles">
                    <button type="button" class="control-tile" id="control-controller" data-control="controller" aria-pressed="false" title="Connect app controller">
                        <span class="control-tile-icon" data-controller-icon aria-hidden="true">📡</span>
                        <span class="control-tile-label" data-controller-label>Connect</span>
                    </button>
                    <button type="button" class="control-tile" id="control-lights" data-control="lights" data-needs-controller aria-pressed="false" title="Turn lights on" disabled>
                        <span class="control-tile-icon" id="control-lights-icon" data-lights-icon aria-hidden="true">🔅</span>
                        <span class="control-tile-label" id="control-lights-label" data-lights-label>Off</span>
                    </button>
                    <button type="button" class="control-tile" data-action="buzzer" data-needs-controller title="Sound buzzer" disabled>
                        <span class="control-tile-icon" aria-hidden="true">🔊</span>
                        <span class="control-tile-label">Buzzer</span>
                    </button>
                    <button type="button" class="control-tile" id="control-pause-resume" data-control="pause_resume" data-needs-controller title="Pause or resume" disabled>
                        <span class="control-tile-icon" id="control-pause-resume-icon" aria-hidden="true">⏸</span>
                        <span class="control-tile-label" id="control-pause-resume-label">Pause</span>
                    </button>
                    <button type="button" class="control-tile" data-action="return_to_dock" data-needs-controller title="Return to dock" disabled>
                        <span class="control-tile-icon" aria-hidden="true">🏠</span>
                        <span class="control-tile-label">Dock</span>
                    </button>
                    <button type="button" class="control-tile control-tile-danger" data-action="stop" title="Stop immediately — no confirmation">
                        <span class="control-tile-icon" aria-hidden="true">⛔</span>
                        <span class="control-tile-label">Stop</span>
                    </button>
                </div>
                <p class="drive-status" id="drive-status">Ready</p>
                <p class="drive-controller-note" id="drive-controller-note">Drive stays off until a live picture is showing.</p>
                <p class="drive-block-banner hidden" id="drive-block-banner" role="status"></p>
            </div>
            <div class="camera-stage" id="camera-stage">
                <div id="camera-grid" class="camera-grid"></div>
                <div class="camera-hub">
                    <div class="dpad" id="drive-pad">
                        <button type="button" class="btn btn-drive" data-drive="forward" aria-label="Forward" disabled>▲</button>
                        <button type="button" class="btn btn-drive" data-drive="left" aria-label="Turn left" disabled>◀</button>
                        <button type="button" class="btn btn-drive btn-drive-stop" data-drive="stop" aria-label="Stop">■</button>
                        <button type="button" class="btn btn-drive" data-drive="right" aria-label="Turn right" disabled>▶</button>
                        <button type="button" class="btn btn-drive" data-drive="backward" aria-label="Backward" disabled>▼</button>
                    </div>
                </div>
            </div>
            <p id="camera-note" class="camera-note hidden"></p>
        </section>

        <section class="card panel-section plans-card" data-panel-id="plans" data-module="yarbo">
            <div class="section-header section-header--simple">
                <h2>Work Plans</h2>
                <button type="button" class="section-drag-handle" draggable="true" aria-label="Drag to reorder" title="Drag to reorder">⋮⋮</button>
            </div>
            <p class="info-tip-inline">
                <button type="button" class="info-tip-btn" data-info-tip="plans-intro-tip" aria-expanded="false" aria-controls="plans-intro-tip" title="About plans">i</button>
                <span>Start plans from the Yarbo app · cloud MQTT</span>
            </p>
            <div id="plans-intro-tip" class="info-tip-panel" hidden role="region" aria-label="About plans">
                <p>Saved plans stay in this browser after Load (or the first automatic fetch). They refresh about once a day, or when you click Load plans. Listing does not stop a running job. Create or delete plans in the Yarbo app — this panel only starts them via cloud MQTT. Start at 0% means from the beginning. Starting wakes the robot and holds control so the official app cannot cancel it.</p>
            </div>
            <div class="plans-toolbar">
                <label class="plan-percent">
                    Start at
                    <input type="range" id="plan-start-percent" min="0" max="100" value="0">
                    <span id="plan-start-percent-label">0%</span>
                </label>
                <button type="button" class="btn btn-secondary" id="plans-load">Load plans</button>
            </div>
            <div id="plans-status" class="plan-activity is-idle">
                <div class="plan-activity-row">
                    <span id="plans-activity-badge" class="badge">Idle</span>
                    <span id="plans-activity-title" class="plan-activity-title">No plan running</span>
                </div>
                <div id="plans-activity-progress" class="plan-activity-progress hidden">
                    <div
                        id="plans-activity-bar-wrap"
                        class="plan-activity-bar"
                        role="progressbar"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-valuenow="0"
                        aria-label="Work plan progress"
                    >
                        <div id="plans-activity-bar" class="plan-activity-bar-fill"></div>
                    </div>
                    <span id="plans-activity-pct" class="plan-activity-pct"></span>
                </div>
                <p id="plans-activity-detail" class="plan-activity-detail hidden"></p>
            </div>
            <p id="plans-note" class="plans-note">Loading saved plans…</p>
            <div id="plans-list" class="plans-list"></div>
        </section>

        <section class="card panel-section waypoints-card panel-section--user-hidden" data-panel-id="waypoints" data-module="yarbo">
            <div class="section-header section-header--simple">
                <h2>Waypoints</h2>
                <button type="button" class="section-drag-handle" draggable="true" aria-label="Drag to reorder" title="Drag to reorder">⋮⋮</button>
            </div>
            <p class="hint">The robot does not expose a documented MQTT command to list stored waypoints. Save friendly names here (mapped to robot indices) for one-click navigation via <code>start_way_point</code>.</p>
            <div id="waypoints-list" class="waypoints-list"></div>
            <p id="waypoints-note" class="waypoints-note">No saved waypoints yet.</p>
            <form id="waypoint-save-form" class="waypoint-save-form">
                <label class="settings-field">
                    <span class="label">Name</span>
                    <input type="text" id="waypoint-name" maxlength="80" placeholder="Front gate" required>
                </label>
                <label class="settings-field">
                    <span class="label">Robot index</span>
                    <input type="number" id="waypoint-index" min="0" max="9999" value="0" inputmode="numeric" required>
                </label>
                <button type="submit" class="btn btn-secondary" id="waypoint-save">Save waypoint</button>
            </form>
        </section>

        <section class="card panel-section head-card hidden panel-section--user-hidden" id="head-controls-card" data-panel-id="head" data-module="yarbo">
            <div class="section-header section-header--simple">
                <h2>Head controls</h2>
                <button type="button" class="section-drag-handle" draggable="true" aria-label="Drag to reorder" title="Drag to reorder">⋮⋮</button>
            </div>
            <p class="hint" id="head-controls-hint">Controls for the attached Yarbo head (mower or snow blower).</p>
            <div id="head-mower-controls" class="head-controls hidden">
                <label class="settings-field">
                    <span class="label">Blade height</span>
                    <input type="range" id="mower-blade-height" min="0" max="100" value="50">
                    <span id="mower-blade-height-label">50</span>
                </label>
                <button type="button" class="btn btn-secondary" id="mower-blade-height-send">Set blade height</button>
                <label class="settings-field">
                    <span class="label">Blade speed</span>
                    <input type="range" id="mower-blade-speed" min="0" max="100" value="50">
                    <span id="mower-blade-speed-label">50</span>
                </label>
                <button type="button" class="btn btn-secondary" id="mower-blade-speed-send">Set blade speed</button>
            </div>
            <div id="head-snow-controls" class="head-controls hidden">
                <label class="settings-field">
                    <span class="label">Chute angle</span>
                    <input type="range" id="snow-chute-angle" min="0" max="180" value="90">
                    <span id="snow-chute-angle-label">90°</span>
                </label>
                <button type="button" class="btn btn-secondary" id="snow-chute-angle-send">Set chute angle</button>
            </div>
        </section>

        <section class="card panel-section module-pane-hidden" data-panel-id="powerwall" data-module="powerwall" id="powerwall-card">
            <div class="section-header section-header--simple">
                <h2>Powerwall</h2>
                <button type="button" class="section-drag-handle" draggable="true" aria-label="Drag to reorder" title="Drag to reorder">⋮⋮</button>
            </div>
            <div class="status-grid">
                <div class="stat">
                    <span class="label">House draw</span>
                    <span id="powerwall-load" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">Solar</span>
                    <span id="powerwall-solar" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">Battery</span>
                    <span id="powerwall-battery" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">Grid</span>
                    <span id="powerwall-grid" class="value">—</span>
                </div>
            </div>
            <p class="updated">Source: <span id="powerwall-source">—</span> · <span id="powerwall-updated">never</span><span id="powerwall-error"></span></p>
        </section>

        <section class="card panel-section module-pane-hidden" data-panel-id="lymow" data-module="lymow" id="lymow-card">
            <div class="section-header section-header--simple">
                <div>
                    <h2 id="lymow-heading">Lymow</h2>
                    <p class="robot-name hidden" id="lymow-device-name"></p>
                </div>
                <button type="button" class="section-drag-handle" draggable="true" aria-label="Drag to reorder" title="Drag to reorder">⋮⋮</button>
            </div>
            <div class="status-grid">
                <div class="stat">
                    <span class="label">Battery</span>
                    <span id="lymow-battery" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">State</span>
                    <span id="lymow-state" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">Progress</span>
                    <span id="lymow-progress" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">Charging</span>
                    <span id="lymow-charging" class="value">—</span>
                </div>
                <div class="stat">
                    <span class="label">Camera</span>
                    <span id="lymow-cam" class="value">—</span>
                </div>
            </div>
            <div class="lymow-zones" id="lymow-zones">
                <div class="lymow-zones-head">
                    <span class="label">Zones</span>
                    <div class="lymow-zones-actions">
                        <button type="button" class="btn btn-secondary btn-compact" id="lymow-zones-all">All</button>
                        <button type="button" class="btn btn-secondary btn-compact" id="lymow-zones-none">None</button>
                        <button type="button" class="btn btn-secondary btn-compact" id="lymow-zones-refresh">Refresh</button>
                    </div>
                </div>
                <div id="lymow-zones-list" class="lymow-zones-list" role="group" aria-label="Lymow mowing zones"></div>
                <p id="lymow-zones-hint" class="hint lymow-zones-hint">Sign in under Settings, then tap Refresh to load zone names from the Lymow map.</p>
            </div>
            <div class="lymow-controls" role="group" aria-label="Lymow controls">
                <button type="button" class="btn btn-secondary btn-compact" data-lymow-cmd="start" id="lymow-cmd-start" disabled title="Select one or more zones">Start</button>
                <button type="button" class="btn btn-secondary btn-compact" data-lymow-cmd="pause">Pause</button>
                <button type="button" class="btn btn-secondary btn-compact" data-lymow-cmd="resume">Resume</button>
                <button type="button" class="btn btn-secondary btn-compact" data-lymow-cmd="dock" title="Return to dock (keeps progress while a task is active; still works after Cancel)">Dock</button>
                <button type="button" class="btn btn-secondary btn-compact" data-lymow-cmd="cancel" title="Clear the current mowing task without docking">Cancel</button>
            </div>
            <p id="lymow-cmd-status" class="hint lymow-cmd-status" role="status" aria-live="polite"></p>
            <div class="camera-mode lymow-mode" role="radiogroup" aria-label="Lymow camera mode">
                <label>
                    <input type="radio" name="lymow-cam-mode" value="stills" checked>
                    Stills
                </label>
                <label>
                    <input type="radio" name="lymow-cam-mode" value="stream">
                    Stream
                </label>
            </div>
            <div class="lymow-video-wrap">
                <img id="lymow-stream" class="lymow-stream" alt="Lymow camera" width="640" height="480">
                <p id="lymow-stream-error" class="lymow-stream-error hidden" role="status"></p>
            </div>
        </section>

        <section class="card panel-section module-pane-hidden" data-panel-id="home" data-module="home" id="home-card">
            <div class="section-header section-header--simple">
                <h2>Home <button type="button" class="info-tip-btn home-intro-hint" data-info-tip="home-intro-tip" aria-expanded="false" aria-controls="home-intro-tip" title="About Home">i</button></h2>
                <div class="section-header-actions">
                    <button type="button" class="btn btn-secondary btn-compact" id="home-automations-open" aria-controls="home-automations-page" aria-expanded="false">Automations</button>
                    <button type="button" class="home-manage-toggle" id="home-manage-toggle" aria-pressed="false" aria-label="Show Home settings" title="Rename, reorder, rooms, scenes, backup, companion assignment, hide, and add devices">⚙️</button>
                    <button type="button" class="section-drag-handle" draggable="true" aria-label="Drag to reorder" title="Drag to reorder">⋮⋮</button>
                </div>
            </div>
            <div id="home-intro-tip" class="info-tip-panel" hidden role="region" aria-label="About Home">
                <p>Matter devices. Pair with a code from the Hue app, Apple Home, or the device itself. Tick UniFi devices in Settings → UniFi to show them here too.</p>
                <p>A Hue Bridge is one pairing: every Hue light then appears as its own row. New Hue bulbs show up after Look for devices, or within about 15 minutes — do not pair the Bridge again. If a light is in Apple Home but missing here, tap ⚙️, check Hidden, then Look for devices.</p>
                <p>This is not a clone of the Home app — Hue scenes and Apple scenes stay in those apps. Tap ⚙️ to drag rooms, groups, lights, and scenes into the order you want.</p>
            </div>
            <p id="home-server-status" class="updated">Matter server: —</p>
            <p id="home-setup-status" class="hint hidden"></p>
            <button type="button" class="btn btn-secondary hidden" id="home-setup">Set up Matter server</button>
            <div class="home-add-wrap">
                <section class="home-add-section" aria-label="Matter pairing">
                    <h3 class="home-add-section-title">Matter</h3>
                    <div class="home-add">
                        <label class="settings-field">
                            <span class="label">Pairing code or QR text</span>
                            <input type="text" id="home-pair-code" spellcheck="false" autocomplete="off" placeholder="11-digit code or MT:…">
                        </label>
                        <button type="button" class="btn" id="home-pair">Add device</button>
                        <button type="button" class="btn btn-secondary" id="home-scan">Look for devices</button>
                    </div>
                    <p id="home-pair-status" class="hint hidden" role="status"></p>
                </section>
                <hr class="home-add-rule" aria-hidden="true">
                <section class="home-add-section" aria-label="Hisense TV">
                    <h3 class="home-add-section-title">Hisense TV</h3>
                    <div class="home-add">
                        <label class="settings-field">
                            <span class="label">Hisense TV IP</span>
                            <input type="text" id="home-tv-host" spellcheck="false" autocomplete="off" placeholder="192.168.1.20" inputmode="decimal">
                        </label>
                        <button type="button" class="btn btn-secondary" id="home-tv-look">Look for TV</button>
                        <button type="button" class="btn" id="home-tv-add">Add TV</button>
                    </div>
                    <p id="home-tv-status" class="hint hidden" role="status"></p>
                    <div id="home-tv-found" class="home-tv-found"></div>
                    <div id="home-tv-pin" class="home-add hidden">
                        <button type="button" class="btn btn-secondary" id="home-tv-pin-show">Show code</button>
                        <label class="settings-field">
                            <span class="label">Code on the TV</span>
                            <input type="text" id="home-tv-pin-code" inputmode="numeric" maxlength="8" autocomplete="off" placeholder="4 digits">
                        </label>
                        <button type="button" class="btn" id="home-tv-pin-send">Send code</button>
                    </div>
                </section>
                <hr class="home-add-rule" aria-hidden="true">
                <section class="home-add-section" aria-label="Somfy TaHoma">
                    <h3 class="home-add-section-title">Somfy TaHoma</h3>
                    <div class="home-add home-tahoma-add">
                        <label class="settings-field">
                            <span class="label">TaHoma PIN</span>
                            <input type="text" id="home-tahoma-pin" spellcheck="false" autocomplete="off" placeholder="xxxx-xxxx-xxxx" maxlength="14">
                        </label>
                        <label class="settings-field">
                            <span class="label">Host (optional)</span>
                            <input type="text" id="home-tahoma-host" spellcheck="false" autocomplete="off" placeholder="gateway-xxxx-xxxx-xxxx.local or IP">
                        </label>
                        <label class="settings-field">
                            <span class="label">Developer Mode token</span>
                            <span class="settings-password-wrap">
                                <input type="password" id="home-tahoma-token" autocomplete="new-password" placeholder="Leave blank to keep the saved token" data-reveal="tahoma_token">
                                <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                            </span>
                        </label>
                        <button type="button" class="btn" id="home-tahoma-load">Load covers</button>
                    </div>
                    <p id="home-tahoma-status" class="hint hidden" role="status"></p>
                </section>
                <hr class="home-add-rule" aria-hidden="true">
                <section class="home-add-section" aria-label="Shelly">
                    <h3 class="home-add-section-title">Shelly</h3>
                    <p class="hint">Relays and plugs on this LAN. Same login as the Shelly web page, if you set one. Gen1 and newer Plus/Pro devices.</p>
                    <div class="home-add home-shelly-add">
                        <label class="settings-field">
                            <span class="label">Username</span>
                            <input type="text" id="home-shelly-username" spellcheck="false" autocomplete="off" placeholder="Optional">
                        </label>
                        <label class="settings-field">
                            <span class="label">Password</span>
                            <span class="settings-password-wrap">
                                <input type="password" id="home-shelly-password" autocomplete="new-password" placeholder="Leave blank to keep the saved password" data-reveal="shelly_password">
                                <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                            </span>
                        </label>
                        <label class="settings-field">
                            <span class="label">Add by IP</span>
                            <input type="text" id="home-shelly-host" spellcheck="false" autocomplete="off" placeholder="192.168.1.50">
                        </label>
                        <button type="button" class="btn" id="home-shelly-discover">Look for devices</button>
                        <button type="button" class="btn btn-secondary" id="home-shelly-add">Add IP</button>
                    </div>
                    <p id="home-shelly-status" class="hint hidden" role="status"></p>
                </section>
                <hr class="home-add-rule" aria-hidden="true">
                <section class="home-add-section" aria-label="HTTP switch">
                    <h3 class="home-add-section-title">HTTP switch</h3>
                    <p class="hint">Same idea as the Homebridge HTTP switch. Inveo relays use toggle, <code>stat.php?on=1</code> / <code>off=1</code>, and Basic login after the device asks for it.</p>
                    <div class="home-add home-http-add">
                        <input type="hidden" id="home-http-id" value="">
                        <label class="settings-field">
                            <span class="label">Name</span>
                            <input type="text" id="home-http-name" spellcheck="false" autocomplete="off" placeholder="Light" maxlength="48">
                        </label>
                        <label class="settings-field">
                            <span class="label">Type</span>
                            <select id="home-http-type">
                                <option value="stateful" selected>Stateful (read a status URL)</option>
                                <option value="toggle">Toggle (last command, like Inveo)</option>
                                <option value="stateless">Stateless (pulse on, then off)</option>
                            </select>
                        </label>
                        <label class="settings-field">
                            <span class="label">Inveo IP</span>
                            <input type="text" id="home-http-inveo" spellcheck="false" autocomplete="off" placeholder="192.168.1.199">
                        </label>
                        <button type="button" class="btn btn-secondary" id="home-http-inveo-fill">Fill Inveo URLs</button>
                        <label class="settings-field">
                            <span class="label">On URL</span>
                            <input type="url" id="home-http-on" spellcheck="false" autocomplete="off" placeholder="http://192.168.1.199/stat.php?on=1">
                        </label>
                        <label class="settings-field">
                            <span class="label">On method</span>
                            <select id="home-http-on-method">
                                <option value="GET" selected>GET</option>
                                <option value="POST">POST</option>
                            </select>
                        </label>
                        <label class="settings-field">
                            <span class="label">Off URL</span>
                            <input type="url" id="home-http-off" spellcheck="false" autocomplete="off" placeholder="http://192.168.1.199/stat.php?off=1">
                        </label>
                        <label class="settings-field">
                            <span class="label">Off method</span>
                            <select id="home-http-off-method">
                                <option value="GET" selected>GET</option>
                                <option value="POST">POST</option>
                            </select>
                        </label>
                        <label class="settings-field">
                            <span class="label">Status URL (stateful only)</span>
                            <input type="url" id="home-http-status-url" spellcheck="false" autocomplete="off" placeholder="http://192.168.1.199/status.xml">
                        </label>
                        <label class="settings-field">
                            <span class="label">Status method</span>
                            <select id="home-http-status-method">
                                <option value="GET" selected>GET</option>
                                <option value="POST">POST</option>
                            </select>
                        </label>
                        <label class="settings-field">
                            <span class="label">Status pattern</span>
                            <input type="text" id="home-http-pattern" spellcheck="false" autocomplete="off" placeholder="Optional regex, for example &lt;on&gt;1">
                        </label>
                        <label class="settings-field">
                            <span class="label">Username</span>
                            <input type="text" id="home-http-username" spellcheck="false" autocomplete="username" placeholder="admin">
                        </label>
                        <label class="settings-field">
                            <span class="label">Password</span>
                            <span class="settings-password-wrap">
                                <input type="password" id="home-http-password" autocomplete="new-password" placeholder="Leave blank to keep the saved password" data-reveal="">
                                <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                            </span>
                        </label>
                        <label class="settings-field settings-checkbox">
                            <input type="checkbox" id="home-http-send-immediately">
                            <span>Send login immediately (leave off for Inveo)</span>
                        </label>
                        <button type="button" class="btn" id="home-http-save">Save switch</button>
                    </div>
                    <div id="home-http-list" class="hint"></div>
                    <p id="home-http-status" class="hint hidden" role="status"></p>
                </section>
                <hr class="home-add-rule" aria-hidden="true">
                <p class="info-tip-inline">
                    <button type="button" class="info-tip-btn" data-info-tip="home-pair-tip" aria-expanded="false" aria-controls="home-pair-tip" title="Pairing help">i</button>
                    <span>Pairing help (Apple Home, Hue, TV, TaHoma)</span>
                </p>
                <div id="home-pair-tip" class="info-tip-panel" hidden role="region" aria-label="Pairing help">
                    <p><strong>Matter already in Apple Home</strong> (IKEA plug, motion, door/window, Bilresa, DUBBELKISEL, …): accessory → <strong>Turn On Pairing Mode</strong> → paste the fresh code → <strong>Add device</strong> (not the sticker QR, not Look for devices). Keep a HomePod or Apple TV online for Thread. DUBBELKISEL is dimmable only. Bilresa buttons show in Automations, not in a room.</p>
                    <p><strong>Hisense TV:</strong> type the IP and tap Add TV (saves even if the set is off). When it is reachable, tap Show code once. <strong>Somfy TaHoma:</strong> PIN + Developer Mode token → Load covers (saves even if the gateway is offline; tap again later to pull covers). <strong>Hue:</strong> Hue app → Settings → Smart Home → Matter code once. New bulbs: Look for devices (or ~15 min) — do not pair the Bridge again. Check Hidden first.</p>
                </div>
            </div>
            <div id="home-room-add" class="home-room-add">
                <input type="text" id="home-room-name" placeholder="Kitchen" maxlength="32" aria-label="New room name">
                <button type="button" class="btn btn-secondary btn-compact" id="home-room-save">Add room</button>
            </div>
            <div id="home-devices" class="home-device-grid"></div>
            <div id="home-hidden-wrap" class="home-hidden-wrap hidden">
                <h3 class="settings-subtitle">Hidden <button type="button" class="info-tip-btn" data-info-tip="home-hidden-tip" aria-expanded="false" aria-controls="home-hidden-tip" title="About hidden devices">i</button></h3>
                <div id="home-hidden-tip" class="info-tip-panel" hidden role="region" aria-label="About hidden devices">
                    <p>Hidden devices stay paired and still work in Automations. Unhide to show them on Home and PaperMono again.</p>
                </div>
                <div id="home-hidden-devices" class="home-device-grid"></div>
            </div>
            <div id="home-scenes-block" class="home-scenes-block" hidden>
                <h3 class="settings-subtitle">Scenes</h3>
                <div id="home-scenes" class="home-scene-list"></div>
            </div>
            <div class="home-manage-extras">
            <label class="settings-field settings-checkbox" id="home-doors-tile-row">
                <input type="checkbox" id="home-doors-tile" checked>
                <span>Show DOORS / WINDOWS under Vestaboard</span>
            </label>
            <label class="settings-field settings-checkbox" id="home-doors-tile-sensors-row">
                <input type="checkbox" id="home-doors-tile-sensors">
                <span>Also show UniFi door sensors (Open/Closed, no unlock)</span>
            </label>
            <h3 class="settings-subtitle">On the DOORS / WINDOWS list <button type="button" class="info-tip-btn" data-info-tip="home-doors-tip" aria-expanded="false" aria-controls="home-doors-tip" title="About doors list">i</button></h3>
            <div id="home-doors-tip" class="info-tip-panel" hidden role="region" aria-label="About doors list">
                <p>Each open/close sensor can be <strong>Door</strong> or <strong>Window</strong> on its row (🚪 / 🪟 on Home and PaperMono ACCESS). Lockable Access doors stay doors. IKEA and other Matter contacts are already in DOORS / WINDOWS.</p>
                <p>Untick a door or window to leave it off this list — it still shows in its room. Headings are Doors, Windows, and Controllable doors; arrows reorder them while Manage is open. A heading turns green when something in it is open.</p>
            </div>
            <div id="home-doors-overview-picks" class="home-doors-picks"></div>
            <div class="home-backup">
                <h3 class="settings-subtitle">Backup <button type="button" class="info-tip-btn" data-info-tip="home-backup-tip" aria-expanded="false" aria-controls="home-backup-tip" title="About backup">i</button></h3>
                <div id="home-backup-tip" class="info-tip-panel" hidden role="region" aria-label="About backup">
                    <p>Download names, rooms, groups, scenes, HOUSE buttons, automations, and saved Vestaboard date messages. Restore replaces those on the Pi — Matter pairing stays. Vestaboard keys are not in this file.</p>
                    <p>After a blank SD, use <strong>Restore stable IDs only</strong> so UniFi doors/sensors/cameras/relays come back without Hue/IKEA ghosts (Matter <code>13:…</code> / <code>86:…</code> ids change when you re-pair). Same JSON file either way.</p>
                </div>
                <div class="home-backup-actions">
                    <button type="button" class="btn" id="home-backup-download">Download backup</button>
                    <button type="button" class="btn btn-secondary" id="home-backup-restore">Restore from file</button>
                    <button type="button" class="btn btn-secondary" id="home-backup-restore-stable">Restore stable IDs only</button>
                    <input type="file" id="home-backup-file" class="home-backup-file" accept="application/json,.json" hidden>
                </div>
            </div>
            <h3 class="settings-subtitle">Scene editor <button type="button" class="info-tip-btn" data-info-tip="home-scene-tip" aria-expanded="false" aria-controls="home-scene-tip" title="About scenes">i</button></h3>
            <div id="home-scene-tip" class="info-tip-panel" hidden role="region" aria-label="About scenes">
                <p>Pick lights and UniFi relays for a scene (on/off, brightness, colour). Relays are on/off only. Colour/white lights can tick <strong>Time of day</strong>. PaperMono can run a scene and tap again to turn those devices off. These are not Apple or Hue scenes.</p>
            </div>
            <div id="home-scene-editor" class="home-scene-editor">
                <div class="home-scene-add">
                    <input type="text" id="home-scene-name" placeholder="Evening" maxlength="32" aria-label="Scene name">
                    <button type="button" class="btn btn-secondary" id="home-scene-from-on">Use devices that are on</button>
                    <button type="button" class="btn" id="home-scene-save">Save scene</button>
                    <button type="button" class="btn btn-secondary hidden" id="home-scene-cancel">Cancel edit</button>
                </div>
                <p class="hint" id="home-scene-editor-hint">Tick only the lights and relays this scene should change. Unticked devices are left alone.</p>
                <div class="home-scene-toolbar">
                    <input type="search" id="home-scene-filter" class="home-scene-filter" placeholder="Search lights and relays" autocomplete="off">
                    <div class="home-scene-tabs" role="tablist" aria-label="Scene devices">
                        <button type="button" class="btn btn-secondary btn-compact" id="home-scene-list-in" data-scene-list="in">In scene</button>
                        <button type="button" class="btn btn-secondary btn-compact is-active" id="home-scene-list-all" data-scene-list="all">All</button>
                    </div>
                </div>
                <div id="home-scene-members" class="home-scene-members"></div>
            </div>
            <h3 class="settings-subtitle">Companion HOUSE <button type="button" class="info-tip-btn" data-info-tip="home-paper-tip" aria-expanded="false" aria-controls="home-paper-tip" title="About HOUSE buttons">i</button></h3>
            <div id="home-paper-tip" class="info-tip-panel" hidden role="region" aria-label="About HOUSE buttons">
                <p>Each PaperMono or Round companion has its own 12 HOUSE buttons. Tap a companion, then tick lights, scenes, or a Hisense TV. On the Round, tap the TV for On/Off, volume, and mute. Drag or use ▲/▼ for order. Changes save as you go.</p>
            </div>
            <div id="home-paper-tablets" class="home-paper-tablets" role="tablist" aria-label="Companions"></div>
            <div id="home-paper-assign" class="home-paper-assign"></div>
            </div>
        </section>

        <section class="card panel-section module-pane-hidden" data-panel-id="unifi" data-module="unifi" id="unifi-card">
            <div class="section-header section-header--simple">
                <h2>UniFi</h2>
                <div class="section-header-actions">
                    <button type="button" class="section-drag-handle" draggable="true" aria-label="Drag to reorder" title="Drag to reorder">⋮⋮</button>
                </div>
            </div>
            <p class="info-tip-inline">
                <button type="button" class="info-tip-btn" data-info-tip="unifi-intro-tip" aria-expanded="false" aria-controls="unifi-intro-tip" title="About UniFi">i</button>
                <span>Cameras, lights, relays, doors · tick for Home</span>
            </p>
            <div id="unifi-intro-tip" class="info-tip-panel" hidden role="region" aria-label="About UniFi">
                <p>Protect cameras, floodlights, relays, and sensors, plus Access doors and door controllers. Tick a device below to put it on the Home grid. Credentials stay in Settings → UniFi. Radio Player (when enabled) is the header <strong>Radio</strong> button.</p>
            </div>
            <p id="unifi-status" class="updated">UniFi: —</p>
            <div id="unifi-home-picker" class="unifi-pick" aria-label="Show on Home"></div>
            <div id="unifi-cameras" class="unifi-camera-grid"></div>
            <div id="unifi-lights" class="home-device-grid unifi-device-grid"></div>
            <div id="unifi-relays" class="home-device-grid unifi-device-grid"></div>
            <div id="unifi-hubs" class="home-device-grid unifi-device-grid"></div>
            <div id="unifi-doors" class="home-device-grid unifi-device-grid"></div>
            <div id="unifi-sensors" class="home-device-grid unifi-device-grid"></div>
        </section>

        <section class="card panel-section module-pane-hidden" data-panel-id="cctv" data-module="cctv" id="cctv-page">
            <div class="cctv-bar">
                <h2>CCTV</h2>
                <p class="hint" id="cctv-hint">Drag a picture to move it. Click it to fill the screen.</p>
            </div>
            <div id="cctv-grid" class="cctv-grid" aria-label="Live cameras"></div>
        </section>

        </div>

        <div id="home-automations-page" class="mail-page auto-page hidden" role="region" aria-labelledby="home-automations-title">
            <div class="mail-page-toolbar">
                <div>
                    <h2 id="home-automations-title">Automations</h2>
                    <p class="hint settings-page-lead" id="home-automations-tz">Times use this panel’s timezone.</p>
                    <p class="hint" id="home-automations-runner" role="status">Checking the automations runner…</p>
                </div>
                <div class="auto-tz-controls">
                    <label class="settings-field auto-tz-field">
                        <span class="label">Timezone</span>
                        <select id="auto-timezone" aria-label="Automation timezone"></select>
                    </label>
                    <button type="button" class="btn btn-secondary" id="home-automations-close">Home</button>
                </div>
            </div>
            <div id="home-automations-list" class="auto-list"></div>
            <div id="home-automations-editor" class="auto-editor hidden">
                <label class="settings-field">
                    <span class="label">Name</span>
                    <input type="text" id="auto-name" maxlength="64" autocomplete="off" placeholder="Front door open 5 min → Porch on">
                    <span class="hint">Follows When and Then unless you type a name.</span>
                </label>
                <p class="hint" id="auto-coords-hint" hidden>Sunrise and sunset use the location in Settings → Home. HTTP pages cannot use this browser’s GPS.</p>
                <div class="auto-editor-layout">
                <div class="auto-builder">
                    <section class="auto-drop" id="auto-when" data-auto-zone="when" aria-label="When">
                        <h3 class="settings-subtitle">When</h3>
                        <p class="hint">Drag a sensor, door, Time, Sunset, Powerwall, or robot Error here. Drop more than one, then pick Any (or) or All (and). Tap a chip if you cannot drag.</p>
                        <div class="auto-drop-chips" id="auto-when-chips"></div>
                        <label class="settings-field auto-hold">
                            <span class="label">Trigger delay</span>
                            <select id="auto-hold-sec" aria-label="Trigger delay">
                                <option value="0">None</option>
                                <option value="60">1 min</option>
                                <option value="120">2 min</option>
                                <option value="180">3 min</option>
                                <option value="240">4 min</option>
                                <option value="300">5 min</option>
                            </select>
                            <span class="hint">When (and Only if) must stay true this long, then Then runs. If it drops, the wait starts over.</span>
                        </label>
                    </section>
                    <details class="auto-if auto-drop" id="auto-if" data-auto-zone="if">
                        <summary>Only if…</summary>
                        <p class="hint">Optional. All of these must be true when the When fires. Motion and camera detections can be <strong>now</strong> or <strong>within last</strong> N minutes/hours. No motion can be <strong>now</strong> or <strong>for</strong> N minutes/hours (quiet since last motion). Copy from When or Then to start from those devices, then edit here.</p>
                        <div id="auto-if-chips" class="auto-drop-chips"></div>
                        <div class="auto-if-add">
                            <button type="button" class="btn btn-secondary btn-compact" data-auto-if="copy-when">Copy from When</button>
                            <button type="button" class="btn btn-secondary btn-compact" data-auto-if="copy-then">Copy from Then</button>
                            <button type="button" class="btn btn-secondary btn-compact" data-auto-if="window">Time window</button>
                            <button type="button" class="btn btn-secondary btn-compact" data-auto-if="sun">Sunset / sunrise</button>
                            <button type="button" class="btn btn-secondary btn-compact" data-auto-if="powerwall">Powerwall</button>
                            <button type="button" class="btn btn-secondary btn-compact" data-auto-if="yarbo">Yarbo</button>
                            <button type="button" class="btn btn-secondary btn-compact" data-auto-if="lymow">Lymow</button>
                            <button type="button" class="btn btn-secondary btn-compact" data-auto-if="device">Device is…</button>
                        </div>
                    </details>
                    <section class="auto-drop" id="auto-then" data-auto-zone="then" aria-label="Then">
                        <h3 class="settings-subtitle">Then</h3>
                        <p class="hint">Drag lights, scenes, Unlock, or a Yarbo Start plan / Dock / Stop here. Pulse flashes a colour 1–10 times, then puts the light back to off, on, or its scene look. With many lights, use <strong>Set all lights</strong> so you do not edit each chip. On can set brightness, colour, or temperature when the device has those.</p>
                        <div id="auto-then-bulk" class="auto-then-bulk hidden" hidden></div>
                        <div class="auto-drop-chips" id="auto-then-chips"></div>
                        <label class="settings-field auto-off-after" id="auto-off-after">
                            <span class="label">After Then</span>
                            <span class="auto-off-after-row">
                                <select id="auto-off-after-enabled" aria-label="After Then">
                                    <option value="0">Stay on</option>
                                    <option value="false">Off when When stops</option>
                                    <option value="1">Off after a timer</option>
                                    <option value="sunset">Off at sunset</option>
                                    <option value="sunrise">Off at sunrise</option>
                                    <option value="resume">Resume previous state when When stops</option>
                                    <option value="resume-1">Resume previous state after a timer</option>
                                    <option value="resume-sunset">Resume previous state at sunset</option>
                                    <option value="resume-sunrise">Resume previous state at sunrise</option>
                                </select>
                                <span id="auto-off-after-fields" class="auto-off-after-fields hidden">
                                    <input type="number" min="1" id="auto-off-after-value" value="5" aria-label="Turn off after amount">
                                    <select id="auto-off-after-unit" aria-label="Turn off after unit">
                                        <option value="1">sec</option>
                                        <option value="60" selected>min</option>
                                        <option value="3600">hr</option>
                                    </select>
                                </span>
                            </span>
                            <span class="hint" id="auto-off-after-hint">Leave lights and scenes as Then set them.</span>
                        </label>
                    </section>
                </div>
                <div class="auto-tray-wrap">
                    <h3 class="settings-subtitle">Add</h3>
                    <p class="hint">Search or open When / Then to skip the long list. Grouped by type, then room. Each chip shows the product (Hue, UniFi Floodlight, USP Sensor). Drag onto When or Then, or tap a chip.</p>
                    <div class="auto-tray-toolbar">
                        <input type="search" id="auto-tray-filter" class="auto-tray-filter" placeholder="Search devices" autocomplete="off">
                        <div class="auto-tray-tabs" role="tablist" aria-label="Automation devices">
                            <button type="button" class="btn btn-secondary btn-compact" id="auto-tray-list-when" data-auto-tray-list="when">When</button>
                            <button type="button" class="btn btn-secondary btn-compact" id="auto-tray-list-then" data-auto-tray-list="then">Then</button>
                            <button type="button" class="btn btn-secondary btn-compact is-active" id="auto-tray-list-all" data-auto-tray-list="all">All</button>
                        </div>
                    </div>
                    <div id="auto-tray" class="auto-tray"></div>
                </div>
                </div>
                <div class="auto-editor-actions">
                    <button type="button" class="btn btn-secondary" id="auto-cancel">Cancel</button>
                    <button type="button" class="btn" id="auto-save">Save</button>
                </div>
            </div>
        </div>

        <div id="mail-page" class="mail-page hidden" role="region" aria-labelledby="mail-title">
            <div class="mail-page-toolbar">
                <div>
                    <h2 id="mail-title">Messages</h2>
                    <p class="hint settings-page-lead">This computer is a MAIL device. Tablets see it by the desktop name. Notes wait on the panel if a PaperMono is off, then arrive when it next polls. Messages older than 7 days are removed.</p>
                </div>
                <div class="settings-field mail-page-name">
                    <span class="label">Desktop name</span>
                    <div class="mail-name-controls">
                        <input type="text" id="paper-mail-name" maxlength="40" autocomplete="off" spellcheck="false" value="Desktop">
                        <button type="button" class="btn btn-secondary" id="paper-mail-name-save">Save</button>
                    </div>
                </div>
            </div>
            <div class="mail-page-layout">
                <div class="mail-inbox-col">
                    <h3 class="settings-subtitle">Inbox</h3>
                    <div id="paper-mail-inbox" class="paper-mail-inbox" aria-live="polite">
                        <p class="hint">No messages yet.</p>
                    </div>
                </div>
                <form id="paper-mail-compose" class="mail-compose">
                    <h3 class="settings-subtitle">Write</h3>
                    <label class="settings-field">
                        <span class="label">To</span>
                        <select id="paper-mail-to" aria-label="Send to">
                            <option value="*">ALL</option>
                        </select>
                    </label>
                    <label class="settings-field">
                        <span class="label">Message</span>
                        <textarea id="paper-mail-text" maxlength="180" rows="6" placeholder="Write a note"></textarea>
                    </label>
                    <div class="mail-compose-actions">
                        <span id="paper-mail-count" class="paper-mail-count">0/180</span>
                        <button type="submit" class="btn" id="paper-mail-send">Send</button>
                    </div>
                </form>
            </div>
        </div>

        <div id="settings-page" class="settings-page hidden" role="region" aria-labelledby="settings-title">
                <form id="settings-form" class="settings-form" method="post" action="/api/settings.php" novalidate>
                    <div class="settings-page-toolbar">
                        <div>
                            <h2 id="settings-title">Settings</h2>
                            <p class="hint settings-page-lead">Panel name, modules, Vestaboard, PaperMono / Paper Colour, and panel updates.</p>
                        </div>
                        <div class="settings-page-toolbar-actions">
                            <p id="settings-error" class="settings-error hidden" role="alert"></p>
                            <button type="submit" class="btn" id="settings-save">Save</button>
                        </div>
                    </div>
                    <div class="settings-page-layout">
                    <nav class="settings-nav" aria-label="Settings sections">
                        <button type="button" class="settings-nav-btn" data-settings-nav="modules">Modules</button>
                        <button type="button" class="settings-nav-btn hidden" data-settings-nav="yarbo">Yarbo</button>
                        <button type="button" class="settings-nav-btn hidden" data-settings-nav="lymow">Lymow</button>
                        <button type="button" class="settings-nav-btn hidden" data-settings-nav="powerwall">Powerwall</button>
                        <button type="button" class="settings-nav-btn hidden" data-settings-nav="home">Home</button>
                        <button type="button" class="settings-nav-btn hidden" data-settings-nav="unifi">UniFi</button>
                        <button type="button" class="settings-nav-btn" data-settings-nav="vestaboard">Vestaboard</button>
                        <button type="button" class="settings-nav-btn" data-settings-nav="papermono">Companions</button>
                        <button type="button" class="settings-nav-btn is-active" data-settings-nav="appearance">Appearance</button>
                        <button type="button" class="settings-nav-btn" data-settings-nav="recovery">Recovery</button>
                        <button type="button" class="settings-nav-btn" data-settings-nav="updates">Updates</button>
                    </nav>
                    <div class="settings-page-pane">
                        <section class="settings-section hidden" id="settings-yarbo-section" data-settings-pane="yarbo">
                            <h3 class="settings-subtitle">Yarbo</h3>
                            <p class="hint">Controls use <strong>Yarbo cloud MQTT</strong> with your app account (recent firmware closed LAN port 1883). Serial + account login are required. Maps and plans also use this account.</p>
                            <div id="settings-yarbo-connection-fields">
                            <label class="settings-field">
                                <span class="label">Serial number</span>
                                <input
                                    type="text"
                                    id="settings-serial"
                                    name="serial"
                                    placeholder="24460102..."
                                    autocomplete="off"
                                    spellcheck="false"
                                >
                            </label>
                            <label class="settings-field">
                                <span class="label">Yarbo account email</span>
                                <input type="email" id="settings-cloud-email" name="cloud_email" autocomplete="username">
                            </label>
                            <label class="settings-field">
                                <span class="label">Yarbo account password</span>
                                <span class="settings-password-wrap">
                                    <input type="password" id="settings-cloud-password" name="cloud_password" autocomplete="current-password" placeholder="Leave blank to keep saved password" data-reveal="cloud_password">
                                    <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                                </span>
                            </label>
                            <p class="hint">After you change the serial or account, Save restarts the cloud agent so Controller On talks to the right robot.</p>
                            <label class="settings-field">
                                <span class="label">Yarbo name</span>
                                <input
                                    type="text"
                                    id="settings-robot-name"
                                    name="robot_name"
                                    maxlength="48"
                                    placeholder="e.g. Lawnbot"
                                    autocomplete="off"
                                    spellcheck="true"
                                >
                            </label>
                            <p class="hint">Shown on the Yarbo page under the title, and on PaperMono / Paper Colour Yarbo pages. Leave blank to hide it. Do not use the serial number.</p>
                            <input type="hidden" id="settings-cloud-enabled" name="cloud_enabled" value="1">
                            <input type="hidden" id="settings-data-source" name="data_source" value="cloud">
                            <input type="hidden" id="settings-host" name="broker_host" value="">
                            <p id="settings-cloud-status" class="hint">Cloud bridge: checking…</p>
                            <p id="settings-connection-result" class="settings-cloud-result hidden" role="status"></p>
                            <p id="settings-cloud-result" class="settings-cloud-result hidden" role="status"></p>
                            <button type="button" class="btn btn-secondary" id="settings-cloud-test">Test cloud connection</button>
                            <button type="button" class="btn btn-secondary hidden" id="settings-connection-test">Test local connection</button>
                            </div>

                            <h3 class="settings-subtitle">Rain sensitivity</h3>
                            <p class="hint">Match the Yarbo app <strong>Detection &amp; Rain Sensitivity</strong> slider (20–1000). Status and the Vestaboard only show rain when the sensor reading is at or above this value. Readings below 20 always clear (the app never blocks mowing there). Leave blank to use 20. If the robot publishes its slider over MQTT, that value is used instead.</p>
                            <label class="settings-field">
                                <span class="label">App slider value</span>
                                <input type="number" id="settings-rain-sensitivity" name="rain_sensitivity" min="20" max="1000" step="1" placeholder="20" inputmode="numeric">
                            </label>

                            <h3 class="settings-subtitle">Dock lights</h3>
                            <p class="hint">When enabled, Yarbo lights turn <strong>on</strong> while the robot is off the charge pad between sunset and sunrise, and <strong>off</strong> when it is on the pad or in daylight. Uses the same sun location as Home Automations. A manual Lights tap is left alone until the next dock or sun change.</p>
                            <label class="settings-field settings-checkbox">
                                <input type="checkbox" id="settings-yarbo-dock-lights" name="yarbo_dock_lights">
                                <span class="label">Auto lights off dock (sunset → sunrise)</span>
                            </label>
                            <fieldset class="settings-panel-visibility" id="settings-panel-visibility">
                                <legend class="label">Yarbo dashboard sections</legend>
                                <p class="hint settings-panel-visibility-hint">Uncheck a section to hide it from the Yarbo dashboard. Saved in this browser only.</p>
                                <div class="settings-panel-visibility-grid">
                                    <label class="settings-checkbox"><input type="checkbox" data-panel-visible="status" checked><span>Status</span></label>
                                    <label class="settings-checkbox"><input type="checkbox" data-panel-visible="diagnostics" checked><span>Diagnostics</span></label>
                                    <label class="settings-checkbox"><input type="checkbox" data-panel-visible="map" checked><span>Location map</span></label>
                                    <label class="settings-checkbox"><input type="checkbox" data-panel-visible="cameras" checked><span>Cameras</span></label>
                                    <label class="settings-checkbox"><input type="checkbox" data-panel-visible="plans" checked><span>Work plans</span></label>
                                    <label class="settings-checkbox"><input type="checkbox" data-panel-visible="waypoints"><span>Waypoints</span></label>
                                    <label class="settings-checkbox"><input type="checkbox" data-panel-visible="head"><span>Head controls</span></label>
                                </div>
                            </fieldset>
                            <button type="button" class="btn btn-secondary" id="settings-reset-layout">Reset dashboard layout</button>
                        </section>

                        <section class="settings-section" id="settings-modules-section" data-settings-pane="modules">
                            <h3 class="settings-subtitle">Modules</h3>
                            <p class="hint">Turn dashboards on or off. Keep at least one. The header switcher jumps between enabled modules. Off modules leave the website, PaperMono, Paper Colour, and Vestaboard live / rotate lists. Quiet hours and Vestaboard-app hold still apply.</p>
                            <label class="settings-field settings-checkbox">
                                <input type="checkbox" id="settings-module-yarbo" name="module_yarbo" checked>
                                <span>Yarbo (mower / snow, cloud MQTT)</span>
                            </label>
                            <label class="settings-field settings-checkbox">
                                <input type="checkbox" id="settings-module-powerwall" name="module_powerwall">
                                <span>Tesla Powerwall (house draw, solar, battery)</span>
                            </label>
                            <label class="settings-field settings-checkbox">
                                <input type="checkbox" id="settings-module-lymow" name="module_lymow">
                                <span>Lymow (account, battery, camera)</span>
                            </label>
                            <label class="settings-field settings-checkbox">
                                <input type="checkbox" id="settings-module-home" name="module_home">
                                <span>Home (Matter lights, Hue Bridge, heaters, plugs)</span>
                            </label>
                            <label class="settings-field settings-checkbox">
                                <input type="checkbox" id="settings-module-unifi" name="module_unifi">
                                <span>UniFi (Protect cameras, lights, sensors, Access doors)</span>
                            </label>
                            <p class="hint">Tick a module, then open its section in the sidebar. Lymow uses the same email and password as the Lymow phone app. UniFi uses a local console API key (Protect) and optional Access token.</p>
                            <label class="settings-field">
                                <span class="label">Vestaboard live module</span>
                                <select id="settings-vestaboard-live" name="vestaboard_live">
                                    <option value="yarbo">Yarbo</option>
                                    <option value="powerwall">Powerwall</option>
                                    <option value="lymow">Lymow</option>
                                    <option value="batteries">ALL (enabled modules)</option>
                                    <option value="weather">Weather</option>
                                </select>
                            </label>
                        </section>

                        <section class="settings-section hidden" id="settings-lymow-section" data-settings-pane="lymow">
                            <h3 class="settings-subtitle">Lymow</h3>
                            <p class="hint">Unofficial Lymow app login (same account as the phone app) for battery, work status, and Start / Pause / Resume / Dock / Cancel. Camera is the LAN IP — stream path is always <code>rtsp://IP:10022/h264ESVideoTest</code>. Needs <code>ffmpeg</code> on this host. Protocol notes from <a href="https://github.com/8408323/ha-lymow" target="_blank" rel="noopener">ha-lymow</a> (MIT). See <code>docs/lymow.md</code>.</p>
                            <label class="settings-field">
                                <span class="label">Lymow email</span>
                                <input type="email" id="settings-lymow-email" name="lymow_email" autocomplete="username" spellcheck="false" placeholder="app login email">
                            </label>
                            <label class="settings-field">
                                <span class="label">Lymow password</span>
                                <span class="settings-password-wrap">
                                    <input type="password" id="settings-lymow-password" name="lymow_password" autocomplete="new-password" placeholder="Leave blank to keep the saved password" data-reveal="lymow_password">
                                    <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                                </span>
                            </label>
                            <label class="settings-field">
                                <span class="label">Region</span>
                                <select id="settings-lymow-region" name="lymow_region">
                                    <option value="auto">Auto (try EU, then others)</option>
                                    <option value="eu-west-1">Europe (eu-west-1)</option>
                                    <option value="us-east-2">North America (us-east-2)</option>
                                    <option value="ap-southeast-2">Australia (ap-southeast-2)</option>
                                    <option value="ap-east-1">Asia (ap-east-1)</option>
                                </select>
                            </label>
                            <p id="settings-lymow-health" class="hint hidden" role="status"></p>
                            <p id="settings-lymow-result" class="settings-cloud-result hidden" role="status"></p>
                            <div class="settings-update-actions">
                                <button type="button" class="btn btn-secondary" id="settings-lymow-login">Sign in / Test Lymow</button>
                            </div>
                            <label class="settings-field">
                                <span class="label">Lymow name</span>
                                <input type="text" id="settings-lymow-name" name="lymow_display_name" maxlength="48" placeholder="e.g. Front lawn" autocomplete="off" spellcheck="true">
                            </label>
                            <p class="hint">Shown under the title on the Lymow page, and on PaperMono / Paper Colour Lymow pages. Leave blank to use the name from the Lymow app when it is available.</p>
                            <label class="settings-field">
                                <span class="label">Lymow IP (camera)</span>
                                <input type="text" id="settings-lymow-host" name="lymow_host" autocomplete="off" spellcheck="false" inputmode="decimal" placeholder="192.168.40.154">
                            </label>
                            <details class="settings-details" id="settings-lymow-apple-details">
                                <summary>Optional: Sign in with Apple / Google</summary>
                                <p class="hint">Only needed if the Lymow app account has no email/password (Sign in with Apple or Google). Leave this closed if password login already works — it does not change the fields above.</p>
                                <p class="hint">Pick a concrete Region above (not Auto — Europe for most EU accounts) → Open sign-in → Continue with Apple → when the browser fails on <code>myapp://callback/…</code>, copy that URL (DevTools → Network, Preserve log) → paste → Complete. The code is single-use and expires in a few minutes.</p>
                                <div class="settings-update-actions">
                                    <button type="button" class="btn btn-secondary" id="settings-lymow-apple">Open Apple / Google sign-in</button>
                                </div>
                                <label class="settings-field">
                                    <span class="label">Callback URL</span>
                                    <textarea id="settings-lymow-oauth-code" rows="3" spellcheck="false" placeholder="Paste myapp://callback/?code=… here"></textarea>
                                </label>
                                <div class="settings-update-actions">
                                    <button type="button" class="btn btn-secondary" id="settings-lymow-oauth-login">Complete Apple / Google sign-in</button>
                                </div>
                            </details>
                            <fieldset class="settings-panel-visibility">
                                <legend class="label">Dashboard</legend>
                                <p class="hint settings-panel-visibility-hint">Uncheck to hide the Lymow card on the main dashboard. Saved in this browser only.</p>
                                <label class="settings-checkbox"><input type="checkbox" data-panel-visible="lymow" checked><span>Show Lymow section</span></label>
                            </fieldset>
                        </section>

                        <section class="settings-section hidden" id="settings-powerwall-section" data-settings-pane="powerwall">
                            <h3 class="settings-subtitle">Tesla Powerwall</h3>
                            <p class="hint">You do <strong>not</strong> need the Gateway LAN password. Cloud (Tesla Fleet API) is the default. Local Gateway is optional if you later find the sticker password. Full walkthrough: <code>docs/powerwall.md</code>.</p>
                            <div class="map-mode vestaboard-transport" role="radiogroup" aria-label="Powerwall connection">
                                <label class="settings-inline-radio">
                                    <input type="radio" name="powerwall-transport" value="cloud" checked>
                                    <span>Tesla cloud</span>
                                </label>
                                <label class="settings-inline-radio">
                                    <input type="radio" name="powerwall-transport" value="local">
                                    <span>Local Gateway</span>
                                </label>
                            </div>
                            <div id="settings-powerwall-cloud-fields">
                                <p class="hint">1. Create an app at <a href="https://developer.tesla.com/dashboard" target="_blank" rel="noopener">developer.tesla.com</a> (energy products are free). Enable <strong>energy_device_data</strong>.<br>
                                2. Set the app’s allowed origin / redirect to this panel on <strong>HTTPS</strong> (Cloudflare Tunnel, Tailscale Funnel, or a reverse proxy). Redirect URI: <code>https://YOUR-HOST/api/tesla.php?action=callback</code>.<br>
                                3. Generate the Fleet public key here, then put the same origin in Tesla’s dashboard so they can GET <code>/.well-known/appspecific/com.tesla.3p.public-key.pem</code>.<br>
                                4. Save, then <strong>Sign in with Tesla</strong>. Or paste a refresh token if you already have one.</p>
                                <label class="settings-field">
                                    <span class="label">Region</span>
                                    <select id="settings-powerwall-region" name="powerwall_region">
                                        <option value="eu">Europe / Middle East / Africa</option>
                                        <option value="na">North America / Australia / NZ</option>
                                        <option value="cn">China</option>
                                    </select>
                                </label>
                                <label class="settings-field">
                                    <span class="label">Public panel URL (HTTPS)</span>
                                    <input type="url" id="settings-powerwall-public-url" name="powerwall_public_url" placeholder="https://panel.example.com" autocomplete="off">
                                </label>
                                <label class="settings-field">
                                    <span class="label">Client ID</span>
                                    <input type="text" id="settings-powerwall-client-id" name="powerwall_client_id" autocomplete="off" spellcheck="false">
                                </label>
                                <label class="settings-field">
                                    <span class="label">Client secret</span>
                                    <span class="settings-password-wrap">
                                        <input type="password" id="settings-powerwall-client-secret" name="powerwall_client_secret" autocomplete="off" placeholder="Leave blank to keep the saved secret" data-reveal="powerwall_client_secret">
                                        <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                                    </span>
                                </label>
                                <label class="settings-field">
                                    <span class="label">Refresh token (optional)</span>
                                    <span class="settings-password-wrap">
                                        <input type="password" id="settings-powerwall-refresh" name="powerwall_refresh_token" autocomplete="off" placeholder="Leave blank to keep the saved token" data-reveal="powerwall_refresh_token">
                                        <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                                    </span>
                                </label>
                                <label class="settings-field">
                                    <span class="label">Energy site ID (optional)</span>
                                    <input type="text" id="settings-powerwall-site" name="powerwall_energy_site_id" autocomplete="off" placeholder="Filled automatically after sign-in">
                                </label>
                                <div class="settings-update-actions">
                                    <button type="button" class="btn btn-secondary" id="settings-powerwall-keys">Generate Tesla public key</button>
                                    <a class="btn btn-secondary" id="settings-powerwall-oauth" href="#">Sign in with Tesla</a>
                                </div>
                            </div>
                            <div id="settings-powerwall-local-fields" class="hidden">
                                <p class="hint">Tesla app → energy site, or your router’s DHCP list (Tesla / Powerwall / Tegra). Customer password is usually the <strong>last 5 characters</strong> of the sticker inside the Backup Gateway door — not your Tesla.com password.</p>
                                <label class="settings-field">
                                    <span class="label">Gateway IP</span>
                                    <input type="text" id="settings-powerwall-host" name="powerwall_gateway_host" placeholder="192.168.1.50" autocomplete="off">
                                </label>
                                <label class="settings-field">
                                    <span class="label">Email (any Tesla-account email)</span>
                                    <input type="email" id="settings-powerwall-email" name="powerwall_gateway_email" autocomplete="off">
                                </label>
                                <label class="settings-field">
                                    <span class="label">Customer password</span>
                                    <span class="settings-password-wrap">
                                        <input type="password" id="settings-powerwall-password" name="powerwall_gateway_password" autocomplete="new-password" placeholder="Leave blank to keep the saved password" data-reveal="powerwall_gateway_password">
                                        <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                                    </span>
                                </label>
                            </div>
                            <p id="settings-powerwall-health" class="hint hidden" role="status"></p>
                            <p id="settings-powerwall-result" class="settings-cloud-result hidden" role="status"></p>
                            <div class="settings-update-actions">
                                <button type="button" class="btn btn-secondary" id="settings-powerwall-test">Test Powerwall</button>
                            </div>
                            <fieldset class="settings-panel-visibility">
                                <legend class="label">Dashboard</legend>
                                <p class="hint settings-panel-visibility-hint">Uncheck to hide the Powerwall card on the main dashboard. Saved in this browser only.</p>
                                <label class="settings-checkbox"><input type="checkbox" data-panel-visible="powerwall" checked><span>Show Powerwall section</span></label>
                            </fieldset>
                        </section>

                        <section class="settings-section hidden" id="settings-home-section" data-settings-pane="home">
                            <h3 class="settings-subtitle">Home (Matter)</h3>
                            <p class="hint">This panel is a Matter controller. Add devices from the Home dashboard with a pairing code. It does not read Apple Home or Hue inventories.</p>
                            <p id="settings-home-setup-status" class="updated">Matter server: —</p>
                            <button type="button" class="btn" id="settings-home-setup">Set up Matter server</button>
                            <p class="hint">On a Raspberry Pi, Settings → Panel updates installs Docker and starts the Matter server. Tap the button if pairing is not ready yet. Pairing works on the Pi (IPv6 on). See <code>docs/home.md</code>.</p>
                            <p class="hint">Tap ⚙️ on Home for <strong>Download backup</strong> / <strong>Restore from file</strong> — names, rooms, scenes, HOUSE buttons, and automations as a JSON file on this computer.</p>
                            <h3 class="settings-subtitle">Homebridge <span class="settings-beta-badge">Optional</span></h3>
                            <p class="hint">Install Homebridge on this Pi if you still want its plugins or Config UI next to this panel. Status below uses local checks (service, port, package versions) — not the Config UI login. <strong>Update Homebridge</strong> upgrades the apt package when a newer candidate is available. <strong>Update Node.js</strong> runs Homebridge’s <code>hb-service update-node</code> when the Config UI cannot. Plugin updates stay in Open Homebridge. Tick <strong>Link Matter</strong> to pair Homebridge’s Matter bridge directly into this panel (cleaner than going via Apple Home). Only plugins that support Matter show devices here; classic HAP-only plugins stay in Homebridge / Apple Home.</p>
                            <p id="settings-homebridge-status" class="updated">Homebridge: —</p>
                            <p id="settings-homebridge-monitor-service" class="updated hidden">Service: —</p>
                            <p id="settings-homebridge-monitor-versions" class="updated hidden">Versions: —</p>
                            <p id="settings-homebridge-monitor-update" class="updated hidden">Package: —</p>
                            <p id="settings-homebridge-node-status" class="updated hidden">Node.js: —</p>
                            <p id="settings-homebridge-package-status" class="updated hidden">Package update: —</p>
                            <p id="settings-homebridge-matter-status" class="updated hidden">Matter link: —</p>
                            <label class="settings-field settings-checkbox" id="settings-homebridge-link-matter-wrap">
                                <input type="checkbox" id="settings-homebridge-link-matter">
                                <span>Link Matter to this panel on install</span>
                            </label>
                            <label class="settings-field" id="settings-homebridge-url-wrap">
                                <span class="label">Config UI address</span>
                                <input type="url" id="settings-homebridge-url" spellcheck="false" autocomplete="off" placeholder="http://this-host:8581/">
                            </label>
                            <p class="hint">Leave blank to open this same host on port 8581. Set a full URL if Homebridge is reached via another hostname or subdomain (for example <code>https://homebridge.example.com/</code>).</p>
                            <div class="settings-update-actions">
                                <button type="button" class="btn" id="settings-homebridge-setup">Install Homebridge</button>
                                <button type="button" class="btn btn-secondary hidden" id="settings-homebridge-link-matter-btn">Link Matter</button>
                                <button type="button" class="btn btn-secondary hidden" id="settings-homebridge-update-package">Update Homebridge</button>
                                <button type="button" class="btn btn-secondary hidden" id="settings-homebridge-update-node">Update Node.js</button>
                                <button type="button" class="btn btn-secondary" id="settings-homebridge-url-save">Save address</button>
                                <a id="settings-homebridge-open" class="settings-homebridge-link hidden" href="http://127.0.0.1:8581/" target="_blank" rel="noopener noreferrer">Open Homebridge</a>
                            </div>
                            <h3 class="settings-subtitle">Location</h3>
                            <p class="hint" id="settings-home-location-hint">Saved latitude and longitude drive Vestaboard Weather, sunrise/sunset automations, and adaptive lighting. HTTP pages cannot use this browser’s GPS.</p>
                            <div id="settings-home-location" class="auto-coords">
                                <label class="settings-field">
                                    <span class="label">Latitude</span>
                                    <input type="number" id="settings-home-lat" step="0.0001" min="-90" max="90" inputmode="decimal" autocomplete="off">
                                </label>
                                <label class="settings-field">
                                    <span class="label">Longitude</span>
                                    <input type="number" id="settings-home-lon" step="0.0001" min="-180" max="180" inputmode="decimal" autocomplete="off">
                                </label>
                                <div class="settings-field auto-geo-field">
                                    <span class="label">This panel</span>
                                    <button type="button" class="btn btn-secondary btn-compact" id="settings-home-geo">Use this panel</button>
                                </div>
                            </div>
                            <div class="settings-update-actions">
                                <button type="button" class="btn" id="settings-home-location-save">Save location</button>
                            </div>
                            <p id="settings-home-location-result" class="settings-cloud-result hint" role="status"></p>
                        </section>

                        <section class="settings-section hidden" id="settings-unifi-section" data-settings-pane="unifi">
                            <h3 class="settings-subtitle">UniFi Access &amp; Protect</h3>
                            <p class="hint">Talks to a <strong>local UniFi OS console</strong> (Dream Machine, Cloud Gateway, UNVR) — not unifi.ui.com. Create a Protect key at UniFi OS → Settings → Control Plane → Integrations (<code>X-API-KEY</code>). That Control Plane page is also labelled for Access, but the key it creates cannot list doors (it returns “you entered no-man zone”). Create an Access token <strong>inside the Access app</strong>: Access → Settings → General → Advanced → API Token, tick <code>view:space</code> (doors) and <code>view:device</code> (hubs); unlock needs <code>edit:space</code>. Paste that into Access API token, not the Control Plane key. Leave a secret blank on later saves to keep the stored value. See <code>docs/unifi.md</code>.</p>
                            <label class="settings-field">
                                <span class="label">Console host</span>
                                <input type="text" id="settings-unifi-host" name="unifi_host" placeholder="192.168.1.1" autocomplete="off" spellcheck="false">
                            </label>
                            <label class="settings-field settings-checkbox">
                                <input type="checkbox" id="settings-unifi-verify-tls" name="unifi_verify_tls">
                                <span>Verify TLS (off for the usual self-signed UniFi certificate)</span>
                            </label>
                            <label class="settings-field">
                                <span class="label">Protect API key</span>
                                <span class="settings-password-wrap">
                                    <input type="password" id="settings-unifi-protect-key" name="unifi_protect_api_key" autocomplete="new-password" placeholder="Leave blank to keep the saved key" data-reveal="unifi_protect_api_key">
                                    <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                                </span>
                            </label>
                            <label class="settings-field">
                                <span class="label">Protect local username (optional)</span>
                                <input type="text" id="settings-unifi-protect-user" name="unifi_protect_username" autocomplete="username" spellcheck="false" placeholder="Local UniFi OS admin">
                            </label>
                            <label class="settings-field">
                                <span class="label">Protect local password (optional)</span>
                                <span class="settings-password-wrap">
                                    <input type="password" id="settings-unifi-protect-password" name="unifi_protect_password" autocomplete="new-password" placeholder="Leave blank to keep the saved password" data-reveal="unifi_protect_password">
                                    <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                                </span>
                            </label>
                            <p class="hint">Local UniFi OS admin is also used for floodlight force-on when the API key alone is not enough, and for Speakers volume (the public Protect API cannot set camera speaker level).</p>
                            <label class="settings-field">
                                <span class="label">Access API token</span>
                                <span class="settings-password-wrap">
                                    <input type="password" id="settings-unifi-access-token" name="unifi_access_token" autocomplete="new-password" placeholder="Leave blank to keep the saved token" data-reveal="unifi_access_token">
                                    <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                                </span>
                            </label>
                            <label class="settings-field settings-checkbox">
                                <input type="checkbox" id="settings-unifi-access-standalone" name="unifi_access_standalone">
                                <span>Access is standalone (port 12445) instead of UniFi OS proxy</span>
                            </label>
                            <p id="settings-unifi-health" class="hint hidden" role="status"></p>
                            <p id="settings-unifi-result" class="settings-cloud-result hidden" role="status"></p>
                            <div class="settings-update-actions">
                                <button type="button" class="btn btn-secondary" id="settings-unifi-test">Test UniFi connection</button>
                            </div>
                            <h3 class="settings-subtitle">Show on Home</h3>
                            <p class="hint">Ticks save as you click — no need to wait on Settings → Save. Protect floodlights use On/Off to force the LED (not the motion schedule). Protect relays (USL-Relay) are switches, not Access doors — each relay can optionally <strong>auto-off</strong> after a timer whenever it is turned On (Home, UniFi, scenes, or automations). Door controllers (UA Hub / Gate Hub) unlock the bound Access door. If a wired door-position sensor shows <strong>Open</strong>, that button is labelled <strong>Lock</strong> but still sends unlock. With no DPS it stays Unlock. If Test shows 0 doors and “permission”, the Access token is missing <code>view:space</code> / <code>view:device</code> — recreate it in Access → Settings → General → Advanced → API Token.</p>
                            <label class="settings-field settings-checkbox">
                                <input type="checkbox" id="settings-unifi-doors-tile" name="unifi_doors_tile" checked>
                                <span>Show a DOORS / WINDOWS tile under Vestaboard on Home (Unlock/Lock and live Open/Closed)</span>
                            </label>
                            <label class="settings-field settings-checkbox">
                                <input type="checkbox" id="settings-unifi-doors-tile-sensors" name="unifi_doors_tile_sensors">
                                <span>Also list UniFi door sensors on that tile (Access position sensors and Protect contacts). IKEA and other Matter door and window sensors on Home are included with the doors.</span>
                            </label>
                            <h3 class="settings-subtitle">Radio Player</h3>
                            <p class="hint">Optional. Puts a <strong>Radio</strong> button in the header on every screen (only while the UniFi module is on). Streams UK national radio (and your own URLs) to Protect speakers such as a G3 Reader Pro via talkback. Needs ffmpeg and UDP 7004 from this panel to each device. Untick to hide the button and stop playback. BBC HLS URLs can change; edit or restore defaults below.</p>
                            <label class="settings-field settings-checkbox">
                                <input type="checkbox" id="settings-unifi-speakers-enabled" name="unifi_speakers_enabled" checked>
                                <span>Show Radio Player in the header</span>
                            </label>
                            <h3 class="settings-subtitle">AirPlay bridge</h3>
                            <p class="hint">Opt-in: the panel Pi appears as an AirPlay speaker on the LAN (shairport-sync), then ffmpeg forwards audio to the same Protect talkback speakers. Protect devices cannot receive AirPlay themselves. Saving the name restarts AirPlay when it is already started so iPhones pick up the new label. Other entries in the AirPlay list (for example a Homebridge box) are separate devices. Needs <code>shairport-sync</code> and <code>avahi-daemon</code> on the Pi; AirPlay 2 also needs <code>nqptp</code>. See <code>docs/unifi.md</code>.</p>
                            <label class="settings-field">
                                <span class="label">AirPlay name</span>
                                <input type="text" id="settings-unifi-airplay-name" maxlength="48" placeholder="Yarbo Speakers" autocomplete="off">
                            </label>
                            <div class="settings-update-actions">
                                <button type="button" class="btn btn-secondary" id="settings-unifi-airplay-save">Save AirPlay name</button>
                            </div>
                            <p id="settings-unifi-airplay-result" class="settings-cloud-result hint" role="status"></p>
                            <h3 class="settings-subtitle">HomePod speakers</h3>
                            <p class="hint">Optional outputs for Radio, Announcement, and the AirPlay bridge. The panel sends audio to HomePods with <code>pyatv</code> (AirPlay/RAOP) — separate from the AirPlay bridge above. Panel Updates install <code>pyatv</code> into the project venv (no SSH). In the Home app set Speakers &amp; TVs → <strong>Anyone on the Same Network</strong> (no password). Then Scan and Pair — with that access a HomePod often stays silent (no PIN); Pair adds it automatically. Only tighter access makes it speak a code.</p>
                            <div class="settings-update-actions">
                                <button type="button" class="btn btn-secondary" id="settings-unifi-homepod-scan">Scan for HomePods</button>
                            </div>
                            <div id="settings-unifi-homepod-list" class="unifi-homepod-list" role="list"></div>
                            <div id="settings-unifi-homepod-pair" class="unifi-homepod-pair hidden">
                                <label class="settings-field">
                                    <span class="label">Pairing PIN</span>
                                    <input type="text" id="settings-unifi-homepod-pin" inputmode="numeric" autocomplete="one-time-code" maxlength="8" placeholder="Code the HomePod speaks (if any)">
                                </label>
                                <div class="settings-update-actions">
                                    <button type="button" class="btn" id="settings-unifi-homepod-pair-finish">Submit PIN</button>
                                    <button type="button" class="btn btn-secondary" id="settings-unifi-homepod-pair-skip">No PIN — add anyway</button>
                                    <button type="button" class="btn btn-secondary" id="settings-unifi-homepod-pair-cancel">Cancel</button>
                                </div>
                            </div>
                            <p id="settings-unifi-homepod-result" class="settings-cloud-result hint" role="status"></p>
                            <div id="settings-unifi-stations" class="unifi-stations">
                                <div id="settings-unifi-stations-list" class="unifi-stations-list"></div>
                                <div class="settings-update-actions">
                                    <button type="button" class="btn btn-secondary" id="settings-unifi-station-add">Add station</button>
                                    <button type="button" class="btn btn-secondary" id="settings-unifi-stations-save">Save stations</button>
                                    <button type="button" class="btn btn-secondary" id="settings-unifi-stations-restore">Restore UK defaults</button>
                                </div>
                                <p id="settings-unifi-stations-result" class="settings-cloud-result hidden" role="status"></p>
                            </div>
                            <div id="settings-unifi-devices" class="unifi-pick"></div>
                        </section>

                        <section class="settings-section" id="settings-vestaboard-section" data-settings-pane="vestaboard">
                            <h3 class="settings-subtitle">Vestaboard Note <span class="settings-beta-badge">Optional</span></h3>
                            <p class="hint">Show live status on a <a href="https://docs.vestaboard.com/docs/read-write-api/introduction/" target="_blank" rel="noopener">Vestaboard Note</a> (3×15). Choose Local API on your LAN or Vestaboard’s Cloud API. Credentials stay hidden until enabled. When enabled, a matching 3×15 section appears on the main dashboard. The Note updates in the background while the panel (or MQTT agent) is running — the browser does not need to stay open. Writes happen when the message changes (at most every 15 seconds). A message from the Vestaboard app pauses live status for one hour (or until Quiet / Night hours end overnight). Optional <strong>Quiet hours</strong> hold a static overnight message; optional <strong>Night hours</strong> watch UniFi and Matter doors/windows (not both Quiet and Night at once). See <code>docs/vestaboard.md</code>.</p>
                            <label class="settings-field settings-checkbox">
                                <input type="checkbox" id="settings-vestaboard-enabled" name="vestaboard_enabled">
                                <span>Enable Vestaboard Note</span>
                            </label>
                            <div id="settings-vestaboard-fields" class="hidden">
                                <label class="settings-field settings-checkbox">
                                    <input type="checkbox" id="settings-vestaboard-smart" name="vestaboard_smart_display" checked>
                                    <span>Vestaboard Smart Display</span>
                                </label>
                                <p class="hint" id="settings-vestaboard-smart-hint">When on, the Note follows the robots that are out working (mowing, heading out, or docking) or in error. Off modules are skipped automatically. When they are idle again it returns to the page it left, including Weather.</p>
                                <label class="settings-field">
                                    <span class="label">Idle default</span>
                                    <select id="settings-vestaboard-idle" name="vestaboard_idle_default">
                                        <option value="powerwall">Powerwall</option>
                                        <option value="weather">Weather</option>
                                    </select>
                                </label>
                                <p class="hint">When nothing is running, and when Rotate’s 24 hours end, the Note shows this page. Powerwall is used only while that module is on.</p>
                                <label class="settings-field">
                                    <span class="label">Weather temperature</span>
                                    <select id="settings-vestaboard-unit" name="vestaboard_weather_unit">
                                        <option value="c">Celsius</option>
                                        <option value="f">Fahrenheit</option>
                                    </select>
                                </label>
                                <div class="map-mode vestaboard-transport" role="radiogroup" aria-label="Vestaboard API">
                                    <label>
                                        <input type="radio" name="vestaboard-transport" value="local" checked>
                                        Local API
                                    </label>
                                    <label>
                                        <input type="radio" name="vestaboard-transport" value="cloud">
                                        Cloud API
                                    </label>
                                </div>
                                <div id="settings-vestaboard-local-fields">
                                <label class="settings-field">
                                    <span class="label">Board IP or hostname</span>
                                    <input type="text" id="settings-vestaboard-host" name="vestaboard_host" autocomplete="off" spellcheck="false" placeholder="vestaboard.local">
                                </label>
                                <label class="settings-field">
                                    <span class="label">Local API key</span>
                                    <span class="settings-password-wrap">
                                        <input type="password" id="settings-vestaboard-key" name="vestaboard_api_key" autocomplete="off" placeholder="Leave blank to keep the saved key" data-reveal="vestaboard_api_key">
                                        <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                                    </span>
                                </label>
                                <p class="hint">The Local API key is not in the Vestaboard app. Request a one-time enablement token from Vestaboard’s <a href="https://www.vestaboard.com/local-api" target="_blank" rel="noopener">Local API request form</a> (the Note must be paired and online). Vestaboard emails that token; it is <strong>not</strong> the key. On the same LAN, exchange it once:</p>
                                <p class="hint"><code>curl -X POST -H "X-Vestaboard-Local-Api-Enablement-Token: YOUR_EMAIL_TOKEN" http://vestaboard.local:7000/local-api/enablement</code></p>
                                <p class="hint">Paste the JSON <code>apiKey</code> here. If <code>vestaboard.local</code> fails, use the Note’s IPv4 address. Official steps: <a href="https://docs.vestaboard.com/docs/local-api/authentication/" target="_blank" rel="noopener">Local API authentication</a>.</p>
                                </div>
                                <div id="settings-vestaboard-cloud-fields" class="hidden">
                                <label class="settings-field">
                                    <span class="label">Cloud API token</span>
                                    <span class="settings-password-wrap">
                                        <input type="password" id="settings-vestaboard-cloud-token" name="vestaboard_cloud_token" autocomplete="off" placeholder="Leave blank to keep the saved token" data-reveal="vestaboard_cloud_token">
                                        <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                                    </span>
                                </label>
                                <p class="hint">Create a token in the Vestaboard app (<strong>Settings → Advanced</strong>) or the <a href="https://web.vestaboard.com/" target="_blank" rel="noopener">web app</a> API tab. Enable <strong>Read</strong> and <strong>Write</strong>. The token is shown once. Official docs: <a href="https://docs.vestaboard.com/docs/read-write-api/introduction/" target="_blank" rel="noopener">Cloud API</a> and <a href="https://docs.vestaboard.com/docs/read-write-api/authentication/" target="_blank" rel="noopener">authentication</a>. Test uses Read; Send uses Write. Quiet hours in the Vestaboard app can drop Cloud writes.</p>
                                </div>
                                <label class="settings-field">
                                    <span class="label">Preview</span>
                                    <select id="settings-vestaboard-sample">
                                        <option value="live">Live robot status</option>
                                        <option value="mowing">Sample: mowing</option>
                                        <option value="charging">Sample: charging</option>
                                        <option value="idle">Sample: idle charged</option>
                                        <option value="paused">Sample: paused / plan hold</option>
                                        <option value="rain">Sample: rain</option>
                                        <option value="error">Sample: error</option>
                                        <option value="quiet">Quiet hours message</option>
                                        <option value="night-secure">Night hours: house secure</option>
                                        <option value="night-open">Night hours: something open</option>
                                    </select>
                                </label>
                                <div class="vestaboard-preview" id="settings-vestaboard-preview" aria-label="Vestaboard Note 3 by 15 preview"></div>
                                <p id="settings-vestaboard-preview-caption" class="hint">YARBO status on a 3×15 Note</p>
                                <label class="settings-field settings-checkbox">
                                    <input type="checkbox" id="settings-vestaboard-quiet" name="vestaboard_quiet_hours">
                                    <span>Quiet hours</span>
                                </label>
                                <p class="hint" id="settings-vestaboard-quiet-hint">Stops live status writes overnight so the flaps stay still. At the start of the window the Note shows your quiet message once; live status resumes at the end, with no browser open. Times use your local timezone (not UTC). A custom message from the Vestaboard app during this window stays until quiet hours end (Resume previous status on the dashboard takes the panel back). Separate from Quiet Hours in the Vestaboard app, which can still drop Cloud writes. Cannot be on at the same time as Night hours.</p>
                                <div id="settings-vestaboard-quiet-fields" class="hidden">
                                    <div class="vestaboard-quiet-times">
                                        <label class="settings-field">
                                            <span class="label">Start</span>
                                            <input type="time" id="settings-vestaboard-quiet-start" name="vestaboard_quiet_start" value="22:00">
                                        </label>
                                        <label class="settings-field">
                                            <span class="label">End</span>
                                            <input type="time" id="settings-vestaboard-quiet-end" name="vestaboard_quiet_end" value="07:00">
                                        </label>
                                    </div>
                                    <p class="hint">Tap a flap, then type a letter or pick a colour. Overnight wrap is allowed (for example 22:00–07:00).</p>
                                    <div class="vestaboard-preview vestaboard-preview--edit" id="settings-vestaboard-quiet-board" tabindex="0" role="grid" aria-label="Quiet hours 3 by 15 message"></div>
                                    <div class="vestaboard-palette" id="settings-vestaboard-quiet-palette" role="toolbar" aria-label="Quiet hours colours">
                                        <button type="button" class="vestaboard-palette-btn" data-quiet-code="0">Blank</button>
                                        <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--red" data-quiet-code="63" title="Red"></button>
                                        <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--orange" data-quiet-code="64" title="Orange"></button>
                                        <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--yellow" data-quiet-code="65" title="Yellow"></button>
                                        <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--green" data-quiet-code="66" title="Green"></button>
                                        <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--blue" data-quiet-code="67" title="Blue"></button>
                                        <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--violet" data-quiet-code="68" title="Violet"></button>
                                        <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--white" data-quiet-code="69" title="White"></button>
                                    </div>
                                </div>
                                <label class="settings-field settings-checkbox" id="settings-vestaboard-night-wrap">
                                    <input type="checkbox" id="settings-vestaboard-night" name="vestaboard_night_hours">
                                    <span>Night hours</span>
                                </label>
                                <p class="hint" id="settings-vestaboard-night-hint">Overnight house watch from UniFi Access doors/windows and Matter contacts on Home (IKEA MYGGBETT, PARASOLL, and the same). When everything is closed, your custom message fills the top two rows and the bottom row shows <strong>HOUSE SECURE</strong> with green tiles. If something opens, the Note uses all three rows with red tiles — a short alert plus up to two truncated contact names (more opens keep two names on display as others close). Automations can use <strong>Night door/window open</strong> as a When while Night hours is on. Only uses contacts that are present in this panel — it <strong>cannot guarantee the security of the building</strong>. Hidden when no door/window contacts are found. Cannot be on at the same time as Quiet hours.</p>
                                <p class="hint hidden" id="settings-vestaboard-night-unavailable">Night hours need at least one UniFi Access door/window contact or a Matter door/window contact on Home.</p>
                                <div id="settings-vestaboard-night-fields" class="hidden">
                                    <div class="vestaboard-quiet-times">
                                        <label class="settings-field">
                                            <span class="label">Start</span>
                                            <input type="time" id="settings-vestaboard-night-start" name="vestaboard_night_start" value="22:00">
                                        </label>
                                        <label class="settings-field">
                                            <span class="label">End</span>
                                            <input type="time" id="settings-vestaboard-night-end" name="vestaboard_night_end" value="07:00">
                                        </label>
                                    </div>
                                    <p class="hint" id="settings-vestaboard-night-edit-hint">Edit the top two rows only. The bottom row is <strong>HOUSE SECURE</strong> while closed. Overnight wrap is allowed (for example 22:00–07:00). Use <strong>Simulate open</strong> to preview the three-row open alert with your watched contact names.</p>
                                    <div class="vestaboard-preview vestaboard-preview--edit" id="settings-vestaboard-night-board" tabindex="0" role="grid" aria-label="Night hours top two lines"></div>
                                    <div class="vestaboard-palette" id="settings-vestaboard-night-palette" role="toolbar" aria-label="Night hours colours">
                                        <button type="button" class="vestaboard-palette-btn" data-night-code="0">Blank</button>
                                        <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--red" data-night-code="63" title="Red"></button>
                                        <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--orange" data-night-code="64" title="Orange"></button>
                                        <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--yellow" data-night-code="65" title="Yellow"></button>
                                        <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--green" data-night-code="66" title="Green"></button>
                                        <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--blue" data-night-code="67" title="Blue"></button>
                                        <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--violet" data-night-code="68" title="Violet"></button>
                                        <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--white" data-night-code="69" title="White"></button>
                                    </div>
                                    <div class="papermono-actions" style="margin-top:0.5rem">
                                        <button type="button" class="btn btn-secondary" id="settings-vestaboard-night-simulate">Simulate open</button>
                                    </div>
                                    <p class="hint" id="settings-vestaboard-night-watch-count"></p>
                                </div>
                                <p id="settings-vestaboard-health" class="hint hidden" role="status"></p>
                                <p id="settings-vestaboard-result" class="settings-cloud-result hidden" role="status"></p>
                                <div class="papermono-actions">
                                    <button type="button" class="btn btn-secondary" id="settings-vestaboard-test">Test connection</button>
                                    <button type="button" class="btn btn-secondary" id="settings-vestaboard-send">Send now</button>
                                </div>
                            </div>
                            <fieldset class="settings-panel-visibility">
                                <legend class="label">Dashboard</legend>
                                <p class="hint settings-panel-visibility-hint">Uncheck to hide the Vestaboard Note section on the main dashboard. Saved in this browser only.</p>
                                <label class="settings-checkbox"><input type="checkbox" data-panel-visible="vestaboard" checked><span>Show Vestaboard Note section</span></label>
                            </fieldset>
                            <h3 class="settings-subtitle">Date messages</h3>
                            <p class="hint">Pick a date and set the 3×15 message for that day. On that date the Note shows it by default. Smart Display still switches to a robot that is out, then returns to the date message. Night hours still shows a door or window open alert; while everything is closed, the date message replaces the house-secure screen. Quiet hours still owns the overnight board. A pill on the Vestaboard card can change the live page for the rest of that day. The day follows the Vestaboard timezone, and the next date starts at midnight.</p>
                            <label class="settings-field">
                                <span class="label">Date</span>
                                <input type="date" id="settings-vestaboard-date" name="vestaboard_date">
                            </label>
                            <label class="settings-checkbox"><input type="checkbox" id="settings-vestaboard-date-yearly" name="vestaboard_date_yearly"><span>Every year on this date</span></label>
                            <p class="hint hidden" id="settings-vestaboard-date-duplicate" role="status"></p>
                            <p class="hint">Tap a flap, then type a letter or pick a colour. <strong>Use current display</strong> copies what the Note is showing now into the editor. Pick a date and save. A new date is added and the dates already saved stay. <strong>Every year on this date</strong> shows the same message on that month and day in later years. A message saved for one exact date wins on that day. If that date is already saved, the panel says so before Save replaces it. <strong>Edit</strong> loads a saved date so you can change the message, the date, or every year, then save. <strong>Delete</strong> removes that saved date. Save the date message, then Save settings if you also changed other Vestaboard options.</p>
                            <div class="vestaboard-preview vestaboard-preview--edit" id="settings-vestaboard-date-board" tabindex="0" role="grid" aria-label="Date message 3 by 15"></div>
                            <div class="vestaboard-palette" id="settings-vestaboard-date-palette" role="toolbar" aria-label="Date message colours">
                                <button type="button" class="vestaboard-palette-btn" data-date-code="0">Blank</button>
                                <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--red" data-date-code="63" title="Red"></button>
                                <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--orange" data-date-code="64" title="Orange"></button>
                                <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--yellow" data-date-code="65" title="Yellow"></button>
                                <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--green" data-date-code="66" title="Green"></button>
                                <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--blue" data-date-code="67" title="Blue"></button>
                                <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--violet" data-date-code="68" title="Violet"></button>
                                <button type="button" class="vestaboard-palette-btn vestaboard-palette-btn--white" data-date-code="69" title="White"></button>
                            </div>
                            <div class="papermono-actions" style="margin-top:0.5rem">
                                <button type="button" class="btn btn-secondary" id="settings-vestaboard-date-from-display">Use current display</button>
                                <button type="button" class="btn btn-secondary" id="settings-vestaboard-date-save">Save date message</button>
                                <button type="button" class="btn btn-secondary" id="settings-vestaboard-date-remove">Delete</button>
                            </div>
                            <ul class="vestaboard-date-list" id="settings-vestaboard-date-list"></ul>
                        </section>

                        <section class="settings-section" id="settings-papermono-section" data-settings-pane="papermono">
                            <h3 class="settings-subtitle">Companions <span class="settings-beta-badge">Optional</span></h3>
                            <p class="hint" id="papermono-kind-hint">Choose the device you are setting up. That choice is what gets flashed. Round settings sit below the device choice. PaperMono and Paper Colour share the companion settings further down.</p>
                            <div class="papermono-kind-switch companion-kind-switch" role="radiogroup" aria-label="Companion hardware">
                                <label class="papermono-kind-card is-active">
                                    <input type="radio" name="papermono-kind" value="papermono" checked>
                                    <span class="papermono-kind-card-title">PaperMono</span>
                                    <span class="papermono-kind-card-meta">C153 · grayscale · touch · Stop / Dock / Pause</span>
                                </label>
                                <label class="papermono-kind-card">
                                    <input type="radio" name="papermono-kind" value="papercolor">
                                    <span class="papermono-kind-card-title">Paper Colour</span>
                                    <span class="papermono-kind-card-meta">Spectra 6 · no touch · buttons A / B / C</span>
                                </label>
                                <label class="papermono-kind-card">
                                    <input type="radio" name="papermono-kind" value="round">
                                    <span class="papermono-kind-card-title">Round</span>
                                    <span class="papermono-kind-card-meta">1.75″ AMOLED · touch · speaker and microphone · Wi-Fi Mail</span>
                                </label>
                            </div>
                            <p class="hint hidden" id="papermono-color-extra">Paper Colour firmware is <code>0.2.31-colour</code> in <code>firmware/papercolor/</code>. The top line follows the module: <strong>YARBO · COLOUR</strong>, <strong>POWERWALL</strong>, <strong>LYMOW</strong>, or <strong>VESTABOARD</strong>. A/B skip modules that are turned off. Tick <strong>Vestaboard viewer only</strong> (Note must be on) to boot a landscape board that fills the 600×400 panel, with the time above, larger flap letters, and the PaperMono-style battery badge (charging bolt when plugged in) at the bottom-left. If the tablet has an IMU it picks landscape left or right; otherwise A/B (or C) flips it. The two RGB LEDs go <strong>red</strong> when a device on the live Vestaboard is in error, and <strong>blue</strong> for Yarbo rain (red wins). Click <strong>Build firmware</strong> on this page before the first flash (or after a panel update).</p>
                            <p class="hint hidden" id="round-extra">Round firmware is <code>1.4.9-round</code> in <code>firmware/round/</code> for the Waveshare ESP32-S3-Touch-AMOLED-1.75 and 1.75C. It detects the board at boot. Click <strong>Build Round firmware</strong> before the first flash. After that it rebuilds automatically with panel updates.</p>
                            <div class="companion-firmware" id="companion-firmware">
                                <h4 class="companion-firmware-title">Firmware</h4>
                                <p class="hint">Shows which companion firmware is up to date and which still needs a build. Builds run one at a time.</p>
                                <div id="companion-firmware-list" class="papermono-device-list"><p class="hint">Checking firmware…</p></div>
                                <div class="papermono-actions">
                                    <button type="button" class="btn" id="companion-firmware-all">Update all</button>
                                </div>
                                <p id="companion-firmware-result" class="settings-cloud-result hidden" role="status"></p>
                            </div>
                            <p id="papermono-fw-status" class="hint">Firmware: checking…</p>
                            <label class="settings-field">
                                <span class="label">USB serial port</span>
                                <select id="papermono-port">
                                    <option value="">Refresh ports with the tablet plugged in</option>
                                </select>
                            </label>
                            <div class="papermono-actions">
                                <button type="button" class="btn btn-secondary" id="papermono-ports-refresh">Refresh USB ports</button>
                                <button type="button" class="btn btn-secondary" id="papermono-install-tools">Install USB tools</button>
                                <button type="button" class="btn" id="papermono-build">Build firmware</button>
                            </div>
                            <p id="papermono-result" class="settings-cloud-result hidden" role="status"></p>
                            <label class="settings-field">
                                <span class="label">Wi-Fi name (SSID)</span>
                                <input type="text" id="papermono-ssid" name="papermono_ssid" autocomplete="off" spellcheck="false" placeholder="Home network 2.4 GHz">
                            </label>
                            <label class="settings-field">
                                <span class="label">Wi-Fi password</span>
                                <span class="settings-password-wrap">
                                    <input type="password" id="papermono-wifi-password" name="papermono_wifi_password" autocomplete="new-password" placeholder="2.4 GHz only — these tablets have no 5 GHz">
                                    <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                                </span>
                            </label>
                            <label class="settings-field">
                                <span class="label">Panel URL (this Pi’s LAN address — not your public subdomain)</span>
                                <input type="url" id="papermono-panel-url" name="papermono_panel_url" autocomplete="off" spellcheck="false" placeholder="http://192.168.1.50:8080">
                            </label>
                            <p class="hint" id="papermono-panel-url-hint">Use the Pi’s home Wi‑Fi IP, for example <code>http://192.168.1.50:8080</code>. A public hostname (even on port 8080) is for browsers only and will not help tablets on travel Wi‑Fi — and if that hostname needs a client certificate, PaperMono cannot use it.</p>
                            <h4 class="settings-subtitle">Remote access</h4>
                            <p class="hint">Turn this on if you take a tablet to another Wi-Fi. Home Wi‑Fi still uses the Panel URL above first. Away, tablets use <strong>Tailscale Funnel</strong> (HTTPS <code>*.ts.net</code>) — not a browser subdomain that requires a client certificate. The tunnel only exposes the tablet API (<code>/api/device.php</code>), not Settings. Tablets show a small <strong>R</strong> when they are on Funnel. After changing Funnel, queue a Wi-Fi firmware update so existing tablets learn the URL.</p>
                            <label class="settings-checkbox"><input type="checkbox" id="papermono-remote-enabled"><span>Allow tablets to reach this panel from another network</span></label>
                            <div class="papermono-kind-switch paper-remote-provider" role="radiogroup" aria-label="Remote access method">
                                <label class="papermono-kind-card is-active">
                                    <input type="radio" name="papermono-remote-provider" value="tailscale" checked>
                                    <span class="papermono-kind-card-title">Tailscale Funnel</span>
                                    <span class="papermono-kind-card-meta">Free. Installs on this Pi. Log in, then add Funnel in Access controls → JSON editor (not General access rules).</span>
                                </label>
                                <label class="papermono-kind-card">
                                    <input type="radio" name="papermono-remote-provider" value="custom">
                                    <span class="papermono-kind-card-title">Existing HTTPS URL</span>
                                    <span class="papermono-kind-card-meta">Paste a Cloudflare / Tesla public URL you already have</span>
                                </label>
                            </div>
                            <label class="settings-field" id="papermono-remote-url-field">
                                <span class="label">HTTPS origin</span>
                                <input type="url" id="papermono-remote-url" name="papermono_remote_url" autocomplete="off" spellcheck="false" placeholder="https://your-host.ts.net">
                            </label>
                            <p class="hint" id="papermono-remote-status">Remote access is off.</p>
                            <p class="hint hidden paper-remote-link" id="papermono-remote-auth-wrap">Tailscale login — open this on your phone or computer (this Pi has no browser): <a id="papermono-remote-auth" href="#" target="_blank" rel="noopener">Open login</a></p>
                            <p class="hint hidden paper-remote-link" id="papermono-remote-funnel-url-wrap">Tailscale wants a browser click to turn Funnel on: <a id="papermono-remote-funnel-url" href="#" target="_blank" rel="noopener">Open Funnel approval</a></p>
                            <div class="papermono-actions" id="papermono-remote-actions">
                                <button type="button" class="btn" id="papermono-remote-save">Save remote access</button>
                                <button type="button" class="btn btn-secondary" id="papermono-remote-install">Install Tailscale</button>
                                <button type="button" class="btn btn-secondary" id="papermono-remote-login">Log in</button>
                                <button type="button" class="btn btn-secondary" id="papermono-remote-funnel">Start Funnel</button>
                            </div>
                            <p id="papermono-remote-result" class="settings-cloud-result hidden" role="status"></p>
                            <div id="papermono-remote-funnel-help" class="paper-remote-help">
                                <p class="hint"><strong>Funnel is not a General access rule.</strong> The Access controls link opens <strong>Policies</strong> (Sources / destinations / ports). Do not click Add rule. Funnel is a node attribute. Log in only joins this Pi to your tailnet. Then, on a phone or computer:</p>
                                <ol class="paper-remote-steps">
                                    <li><strong>Install Tailscale</strong>, then <strong>Log in</strong>. A login link should appear above. If nothing opens, the Pi is often already logged in — skip to Funnel.</li>
                                    <li>Open <a href="https://login.tailscale.com/admin/acls" target="_blank" rel="noopener">Access controls</a>. In the left sidebar, under Access controls, click <strong>JSON editor</strong> (not Policies, not Add rule).</li>
                                    <li>Add this block next to the other top-level keys such as <code>grants</code> or <code>acls</code> (comma after the previous block), then Save:
<pre class="paper-remote-acl">"nodeAttrs": [
  { "target": ["autogroup:member"], "attr": ["funnel"] }
]</pre>
                                    If the JSON editor has a Funnel shortcut in its own sidebar, use that instead. Or try <strong>Definitions</strong> → <strong>Node attributes</strong> and add attribute <code>funnel</code> for <code>autogroup:member</code>.</li>
                                    <li>Open <a href="https://login.tailscale.com/admin/dns" target="_blank" rel="noopener">DNS</a> and turn on <strong>MagicDNS</strong>, <strong>HTTPS Certificates</strong>, and <strong>Funnel</strong> if that page has a Funnel switch.</li>
                                    <li>Come back here and click <strong>Start Funnel</strong>. If Tailscale opens an approve link, use it. Then tick Allow tablets, Save remote access, and update the tablets. Do not port-forward 8080.</li>
                                </ol>
                            </div>
                            <label class="settings-field">
                                <span class="label">Device name</span>
                                <input type="text" id="papermono-name" name="papermono_name" value="PaperMono" autocomplete="off">
                            </label>
                            <label class="settings-field">
                                <span class="label">Header logo</span>
                                <input type="file" id="papermono-logo" name="papermono_logo" accept="image/png,image/jpeg,.png,.jpg,.jpeg">
                            </label>
                            <p class="hint">One PNG or JPEG for every companion. The panel measures the upload, trims empty margins, and scales the artwork to the lock screens. E-paper gets a 240×240 image. Round keeps transparency and gets a logo up to 200×108. Prefer a PNG with a transparent background. Max 2 MB. The tablet picks up a saved logo on the next poll.</p>
                            <div class="papermono-logo-row">
                                <img id="papermono-logo-thumb" class="papermono-logo-thumb hidden" alt="Header logo preview">
                                <button type="button" class="btn btn-secondary" id="papermono-logo-clear">Remove logo</button>
                            </div>
                            <p id="papermono-logo-result" class="settings-cloud-result hidden" role="status"></p>
                            <h4 class="settings-subtitle">Desktop MAIL client</h4>
                            <p class="hint">This computer shows up on tablets as another MAIL device. They can send to it by this name.</p>
                            <label class="settings-field">
                                <span class="label">Desktop name</span>
                                <input type="text" id="papermono-web-name" maxlength="40" autocomplete="off" spellcheck="false" value="Desktop">
                            </label>
                            <p class="hint">Saved with companion settings, or from Messages next to Settings.</p>
                            <h4 class="settings-subtitle" id="round-settings-heading">Round settings</h4>
                            <div id="round-settings" class="round-settings hidden">
                                <p class="hint">Pick a Round, change a group, then save. Each device keeps its own settings, and they reach it on the next poll.</p>
                                <div class="round-device-bar">
                                    <label class="settings-field">
                                        <span class="label">Device</span>
                                        <select id="round-device"></select>
                                    </label>
                                </div>
                                <p class="hint hidden" id="round-device-empty">No Round companion is paired yet. You can try the preview now. Flash or download a setup kit, then save settings for that device.</p>
                                <div class="round-layout">
                                    <div class="round-preview-wrap">
                                        <div class="round-preview-tabs" role="tablist" aria-label="Preview screen">
                                            <button type="button" class="btn btn-secondary btn-compact is-active" data-round-view="lock">Lock</button>
                                            <button type="button" class="btn btn-secondary btn-compact" data-round-view="menu">Menu</button>
                                            <button type="button" class="btn btn-secondary btn-compact" data-round-view="mail">Mail</button>
                                            <button type="button" class="btn btn-secondary btn-compact" data-round-view="alert">Alert</button>
                                        </div>
                                        <div class="round-preview-bezel"><div id="round-preview" class="round-preview" aria-label="Round companion preview"></div></div>
                                        <p class="hint" id="round-preview-caption"></p>
                                    </div>
                                    <div class="round-form" id="round-form">
                                        <div class="round-tabs" role="tablist" aria-label="Round setting groups">
                                            <button type="button" class="btn btn-secondary btn-compact is-active" data-round-tab="display">Display</button>
                                            <button type="button" class="btn btn-secondary btn-compact" data-round-tab="menu">Menu</button>
                                            <button type="button" class="btn btn-secondary btn-compact" data-round-tab="features">Features</button>
                                            <button type="button" class="btn btn-secondary btn-compact" data-round-tab="sound">Sound</button>
                                            <button type="button" class="btn btn-secondary btn-compact" data-round-tab="alerts">Alerts</button>
                                            <button type="button" class="btn btn-secondary btn-compact" data-round-tab="mail">Mail</button>
                                        </div>
                                        <fieldset class="settings-theme-fieldset" data-round-pane="display">
                                            <legend class="label">Display</legend>
                                            <div class="round-grid">
                                                <label class="settings-field"><span class="label">Brightness <output data-round-out="brightness"></output></span><input type="range" data-round-pref="brightness" min="5" max="100" step="5"></label>
                                                <label class="settings-field"><span class="label">Screen off after (seconds)</span><input type="number" data-round-pref="light_off_s" min="5" max="300" step="5"></label>
                                                <label class="settings-field"><span class="label">Lock after (seconds)</span><input type="number" data-round-pref="lock_after_s" min="10" max="600" step="5"></label>
                                                <label class="settings-field"><span class="label">Screen rotation</span>
                                                    <select data-round-pref="rotation"><option value="0">0°</option><option value="90">90°</option><option value="180">180°</option><option value="270">270°</option></select>
                                                </label>
                                                <label class="settings-field"><span class="label">Lock screen</span>
                                                    <select data-round-pref="lock_screen"><option value="logo">Logo</option><option value="vestaboard">Vestaboard</option><option value="both">Logo and Vestaboard</option></select>
                                                </label>
                                            </div>
                                            <div id="round-timezone-slot"></div>
                                            <label class="settings-checkbox"><input type="checkbox" data-round-pref="lift_to_wake"><span>Lift to wake</span></label>
                                            <div class="round-accents" role="radiogroup" aria-label="Accent colour">
                                                <span class="label">Accent colour</span>
                                                <?php foreach (['mint' => '#3ee0a8', 'blue' => '#4da3ff', 'purple' => '#b48cff', 'amber' => '#ffb84d', 'coral' => '#ff7a6b', 'white' => '#f2f2f2'] as $accentKey => $accentHex): ?>
                                                <label class="round-accent" title="<?= ucfirst($accentKey) ?>"><input type="radio" name="round-accent" value="<?= $accentKey ?>" aria-label="<?= ucfirst($accentKey) ?>"><span style="background:<?= $accentHex ?>"></span></label>
                                                <?php endforeach; ?>
                                                <label class="round-accent round-accent-custom" title="Any colour">
                                                    <input type="color" id="round-accent-custom" value="#3ee0a8" aria-label="Any accent colour">
                                                    <span></span>
                                                </label>
                                            </div>
                                        </fieldset>
                                        <fieldset class="settings-theme-fieldset hidden" data-round-pane="menu">
                                            <legend class="label">Menu</legend>
                                            <label class="settings-field"><span class="label">Open after unlocking</span><select data-round-pref="unlock_page" id="round-unlock-page"></select></label>
                                            <div id="round-menu-list" class="paper-menu-list"></div>
                                        </fieldset>
                                        <fieldset class="settings-theme-fieldset hidden" data-round-pane="features">
                                            <legend class="label">Features</legend>
                                            <p class="hint">Turn a feature on, then set how it behaves. House lights, covers, plugs and the TV still need to be assigned under Companion HOUSE.</p>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_light_level"><span>Light level</span></label>
                                                <p class="hint">Tap a light to switch it. Hold a dimmable light to set the level. Hold a colour light to pick a colour, or a colour-temperature light to slide warm to cool.</p>
                                            </div>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_tv_input"><span>TV input</span></label>
                                                <p class="hint">The TV screen lists the inputs the Hisense reports.</p>
                                            </div>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_radio"><span>Radio on this speaker</span></label>
                                                <p class="hint">Pick a station, set this speaker’s volume, and play. The Radio Player still owns the station list.</p>
                                            </div>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_lock_weather"><span>Weather on the lock screen</span></label>
                                                <label class="settings-field"><span class="label">Weather unit</span>
                                                    <select data-round-pref="weather_unit"><option value="c">Celsius</option><option value="f">Fahrenheit</option></select>
                                                </label>
                                            </div>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_lock_room"><span>Room temperature on the lock screen</span></label>
                                                <label class="settings-field"><span class="label">Room sensor</span><select data-round-pref="room_sensor_id" id="round-room-sensor"></select></label>
                                            </div>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_covers"><span>Blinds and covers</span></label>
                                                <p class="hint">Open, close, stop, or set a position. Hold to confirm open and close.</p>
                                            </div>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_camera"><span>Camera still on an alert</span></label>
                                                <label class="settings-field"><span class="label">Camera</span><select data-round-pref="camera_id" id="round-camera"></select></label>
                                                <label class="settings-field"><span class="label">Show a still when</span>
                                                    <select data-round-pref="camera_when"><option value="both">A person or motion</option><option value="person">A person</option><option value="motion">Motion</option></select>
                                                </label>
                                            </div>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_announce_speaker"><span>Announce to one speaker</span></label>
                                                <label class="settings-field"><span class="label">Speaker</span><select data-round-pref="announce_speaker" id="round-announce-speaker"></select></label>
                                                <p class="hint">Leave the speaker on Radio Player choice to use the speakers already picked there.</p>
                                            </div>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_timer"><span>Timer</span></label>
                                                <label class="settings-field"><span class="label">Default minutes</span><input type="number" data-round-pref="timer_minutes" min="1" max="180" step="1"></label>
                                                <p class="hint">The Round can change the minutes on the Timer screen. Saving a new default sets that Round back to it.</p>
                                                <label class="settings-field"><span class="label">When it finishes</span>
                                                    <select data-round-pref="timer_action"><option value="beep">Beep</option><option value="flash">Flash screen</option><option value="both">Both</option></select>
                                                </label>
                                            </div>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_night_clock"><span>Night clock</span></label>
                                                <p class="hint">The night clock runs only while the Round is plugged in. Press <strong>PWR</strong> to turn night mode off until those hours end.</p>
                                                <label class="settings-field"><span class="label">Night brightness <output data-round-out="night_clock_brightness"></output></span><input type="range" data-round-pref="night_clock_brightness" min="1" max="40" step="1"></label>
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="night_clock_follow"><span>Follow Vestaboard night hours</span></label>
                                                <div class="round-grid">
                                                    <label class="settings-field"><span class="label">Night clock from</span><input type="time" data-round-pref="night_clock_start"></label>
                                                    <label class="settings-field"><span class="label">Night clock until</span><input type="time" data-round-pref="night_clock_end"></label>
                                                </div>
                                            </div>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_gesture"><span>Shake or double-tap</span></label>
                                                <label class="settings-field"><span class="label">Gesture</span>
                                                    <select data-round-pref="gesture"><option value="shake">Shake</option><option value="double_tap">Double-tap</option></select>
                                                </label>
                                                <label class="settings-field"><span class="label">Gesture opens</span>
                                                    <select data-round-pref="gesture_action"><option value="house">House</option><option value="radio">Radio</option><option value="announce">Announce</option><option value="all_off">All off</option></select>
                                                </label>
                                            </div>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_vestaboard_note"><span>Write a Vestaboard note</span></label>
                                                <p class="hint">A short note, up to three lines. Night and quiet hours still own the board.</p>
                                            </div>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_plug_watts"><span>Plug watts</span></label>
                                                <p class="hint">A metering plug on House shows its live watts.</p>
                                            </div>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_automation"><span>Run a saved automation</span></label>
                                                <p class="hint">House lists saved automations. Hold to run one. Editing stays on the web panel.</p>
                                            </div>
                                            <div class="round-feature">
                                                <label class="settings-checkbox"><input type="checkbox" data-round-pref="feat_all_off"><span>All off</span></label>
                                                <p class="hint">Hold All off to switch off the lights and plugs assigned to this Round.</p>
                                            </div>
                                        </fieldset>
                                        <fieldset class="settings-theme-fieldset hidden" data-round-pane="sound">
                                            <legend class="label">Sound</legend>
                                            <p class="hint">These settings cover alerts and touch sounds. Radio and announcements follow the volume in the Radio Player.</p>
                                            <label class="settings-field"><span class="label">Volume <output data-round-out="volume"></output></span><input type="range" data-round-pref="volume" min="0" max="100" step="5"></label>
                                            <label class="settings-checkbox"><input type="checkbox" data-round-pref="touch_clicks"><span>Touch clicks</span></label>
                                            <label class="settings-checkbox"><input type="checkbox" data-round-pref="quiet_night"><span>Stay quiet during night and quiet hours</span></label>
                                        </fieldset>
                                        <fieldset class="settings-theme-fieldset hidden" data-round-pane="alerts">
                                            <legend class="label">Alerts</legend>
                                            <p class="hint">Flash pulses the coloured ring on the screen and turns the display on, because the ring cannot flash while the screen is off. There is no separate alert LED. Beep chooses whether the alert makes a sound. Alerts stay silent during night hours. The screen drop-down chooses which page a tap opens.</p>
                                            <div id="round-alerts"></div>
                                        </fieldset>
                                        <fieldset class="settings-theme-fieldset hidden" data-round-pane="mail">
                                            <legend class="label">Mail</legend>
                                            <label class="settings-field"><span class="label">Quick replies (one per line, up to 6)</span><textarea id="round-quick-replies" rows="6" spellcheck="false"></textarea></label>
                                        </fieldset>
                                        <div class="papermono-actions round-save-bar">
                                            <button type="button" class="btn" id="round-save">Save Round settings</button>
                                            <button type="button" class="btn btn-secondary" id="round-reset">Reset to defaults</button>
                                        </div>
                                        <p id="round-result" class="settings-cloud-result hidden" role="status"></p>
                                    </div>
                                </div>
                            </div>
                            <h4 class="settings-subtitle">Companion settings</h4>
                            <div id="paper-shared-settings">
                            <p class="hint">These apply to every paired PaperMono and Paper Colour tablet. PaperMono also uses them for pocket lock, frontlight, buzzer, and RGB. Paper Colour uses lock layout and the Vestaboard preview page. Sleep timers and alerts are not set on the glass. Brightness, timezone, and lock layout are written onto the tablet at USB flash, so they still work before it can reach the Pi.</p>
                            <label class="settings-field">
                                <span class="label">Lock screen</span>
                                <select id="papermono-lock-screen">
                                    <option value="logo">Logo</option>
                                    <option value="vestaboard">Vestaboard</option>
                                    <option value="both" selected>Logo and Vestaboard</option>
                                </select>
                            </label>
                            <label class="settings-field settings-checkbox is-disabled" id="papermono-vestaboard-viewer-row">
                                <input type="checkbox" id="papermono-vestaboard-viewer" name="vestaboard_viewer" disabled>
                                <span>Vestaboard viewer only (Paper Colour)</span>
                            </label>
                            <p class="hint" id="papermono-vestaboard-viewer-hint">Paper Colour only. Requires Vestaboard Note. The tablet boots the live board in landscape and skips every other page. Turn the Note off and this stays saved but inactive.</p>
                            <p class="hint">PaperMono Unlock always opens the page menu. One <strong>ROBOTS</strong> button opens Yarbo, Lymow, and Matter vacuums. <strong>HEAT</strong> lists heaters. <strong>ACCESS</strong> lists doors and windows. On a Yarbo screen, A/B still step Status, Health, and Plans. Home is still on A/B, not on the menu.</p>
                            <h3 class="settings-subtitle">Menu buttons</h3>
                            <p class="hint">Tick a page to show it on the unlock menu. Use ▲/▼ to change order. <strong>ROBOTS</strong> holds Yarbo, Lymow, and Matter vacuums — it stays off the menu when both robot modules are off and there are no vacuums. <strong>HEAT</strong> lists Home heaters by room (or a custom name): tap the name to Heat/Off, −/+ changes the set temperature. <strong>ACCESS</strong> lists lockable Access doors and open/close sensors that are on Home (not hidden); tap a lockable door to unlock. HEAT and ACCESS stay off the menu when Home is off or there are none. NOTE is the live Vestaboard plus the view buttons. The name on each button is also the title at the top of that page. Names wrap on the tablet and apply on the next poll — no reflash.</p>
                            <div id="paper-menu-list" class="paper-menu-list">
                                <div class="paper-menu-row" data-menu-id="robots">
                                    <span class="paper-menu-reorder">
                                        <button type="button" class="home-move-btn" data-menu-move="-1" title="Move up" aria-label="Move Robots up">▲</button>
                                        <button type="button" class="home-move-btn" data-menu-move="1" title="Move down" aria-label="Move Robots down">▼</button>
                                    </span>
                                    <input type="checkbox" data-menu-visible="robots" checked aria-label="Show Robots">
                                    <label class="settings-field"><span class="label">Robots</span><input type="text" data-menu-label="robots" maxlength="20" placeholder="ROBOTS" autocomplete="off"></label>
                                </div>
                                <div class="paper-menu-row" data-menu-id="note">
                                    <span class="paper-menu-reorder">
                                        <button type="button" class="home-move-btn" data-menu-move="-1" title="Move up" aria-label="Move Note up">▲</button>
                                        <button type="button" class="home-move-btn" data-menu-move="1" title="Move down" aria-label="Move Note down">▼</button>
                                    </span>
                                    <input type="checkbox" data-menu-visible="note" checked aria-label="Show Note">
                                    <label class="settings-field"><span class="label">Note</span><input type="text" data-menu-label="note" maxlength="20" placeholder="NOTE" autocomplete="off"></label>
                                </div>
                                <div class="paper-menu-row" data-menu-id="powerwall">
                                    <span class="paper-menu-reorder">
                                        <button type="button" class="home-move-btn" data-menu-move="-1" title="Move up" aria-label="Move Powerwall up">▲</button>
                                        <button type="button" class="home-move-btn" data-menu-move="1" title="Move down" aria-label="Move Powerwall down">▼</button>
                                    </span>
                                    <input type="checkbox" data-menu-visible="powerwall" checked aria-label="Show Powerwall">
                                    <label class="settings-field"><span class="label">Powerwall</span><input type="text" data-menu-label="powerwall" maxlength="20" placeholder="POWER" autocomplete="off"></label>
                                </div>
                                <div class="paper-menu-row" data-menu-id="radio">
                                    <span class="paper-menu-reorder">
                                        <button type="button" class="home-move-btn" data-menu-move="-1" title="Move up" aria-label="Move Mail up">▲</button>
                                        <button type="button" class="home-move-btn" data-menu-move="1" title="Move down" aria-label="Move Mail down">▼</button>
                                    </span>
                                    <input type="checkbox" data-menu-visible="radio" checked aria-label="Show Mail">
                                    <label class="settings-field"><span class="label">Mail</span><input type="text" data-menu-label="radio" maxlength="20" placeholder="MAIL" autocomplete="off"></label>
                                </div>
                                <div class="paper-menu-row" data-menu-id="device">
                                    <span class="paper-menu-reorder">
                                        <button type="button" class="home-move-btn" data-menu-move="-1" title="Move up" aria-label="Move Device up">▲</button>
                                        <button type="button" class="home-move-btn" data-menu-move="1" title="Move down" aria-label="Move Device down">▼</button>
                                    </span>
                                    <input type="checkbox" data-menu-visible="device" checked aria-label="Show Device">
                                    <label class="settings-field"><span class="label">Device</span><input type="text" data-menu-label="device" maxlength="20" placeholder="DEVICE" autocomplete="off"></label>
                                </div>
                                <div class="paper-menu-row" data-menu-id="house">
                                    <span class="paper-menu-reorder">
                                        <button type="button" class="home-move-btn" data-menu-move="-1" title="Move up" aria-label="Move House up">▲</button>
                                        <button type="button" class="home-move-btn" data-menu-move="1" title="Move down" aria-label="Move House down">▼</button>
                                    </span>
                                    <input type="checkbox" data-menu-visible="house" checked aria-label="Show House">
                                    <label class="settings-field"><span class="label">House</span><input type="text" data-menu-label="house" maxlength="20" placeholder="HOUSE" autocomplete="off"></label>
                                </div>
                                <div class="paper-menu-row" data-menu-id="heat">
                                    <span class="paper-menu-reorder">
                                        <button type="button" class="home-move-btn" data-menu-move="-1" title="Move up" aria-label="Move Heat up">▲</button>
                                        <button type="button" class="home-move-btn" data-menu-move="1" title="Move down" aria-label="Move Heat down">▼</button>
                                    </span>
                                    <input type="checkbox" data-menu-visible="heat" checked aria-label="Show Heat">
                                    <label class="settings-field"><span class="label">Heat</span><input type="text" data-menu-label="heat" maxlength="20" placeholder="HEAT" autocomplete="off"></label>
                                </div>
                                <div class="paper-menu-row" data-menu-id="access">
                                    <span class="paper-menu-reorder">
                                        <button type="button" class="home-move-btn" data-menu-move="-1" title="Move up" aria-label="Move Access up">▲</button>
                                        <button type="button" class="home-move-btn" data-menu-move="1" title="Move down" aria-label="Move Access down">▼</button>
                                    </span>
                                    <input type="checkbox" data-menu-visible="access" checked aria-label="Show Access">
                                    <label class="settings-field"><span class="label">Access</span><input type="text" data-menu-label="access" maxlength="20" placeholder="ACCESS" autocomplete="off"></label>
                                </div>
                            </div>
                            <label class="settings-field" id="papermono-timezone-field">
                                <span class="label">Timezone</span>
                                <select id="papermono-timezone">
                                    <option value="">Auto (this browser)</option>
                                    <optgroup label="Europe">
                                        <option value="Europe/Amsterdam">Amsterdam</option>
                                        <option value="Europe/Brussels">Brussels</option>
                                        <option value="Europe/Berlin">Berlin</option>
                                        <option value="Europe/Paris">Paris</option>
                                        <option value="Europe/London">London</option>
                                        <option value="Europe/Dublin">Dublin</option>
                                        <option value="Europe/Rome">Rome</option>
                                        <option value="Europe/Madrid">Madrid</option>
                                        <option value="Europe/Lisbon">Lisbon</option>
                                        <option value="Europe/Stockholm">Stockholm</option>
                                        <option value="Europe/Copenhagen">Copenhagen</option>
                                        <option value="Europe/Oslo">Oslo</option>
                                        <option value="Europe/Vienna">Vienna</option>
                                        <option value="Europe/Zurich">Zurich</option>
                                        <option value="Europe/Warsaw">Warsaw</option>
                                        <option value="Europe/Prague">Prague</option>
                                        <option value="Europe/Athens">Athens</option>
                                        <option value="Europe/Helsinki">Helsinki</option>
                                    </optgroup>
                                    <optgroup label="Americas">
                                        <option value="America/New_York">New York</option>
                                        <option value="America/Chicago">Chicago</option>
                                        <option value="America/Denver">Denver</option>
                                        <option value="America/Los_Angeles">Los Angeles</option>
                                        <option value="America/Toronto">Toronto</option>
                                        <option value="America/Vancouver">Vancouver</option>
                                    </optgroup>
                                    <optgroup label="Other">
                                        <option value="UTC">UTC</option>
                                        <option value="Pacific/Auckland">Auckland</option>
                                        <option value="Australia/Sydney">Sydney</option>
                                        <option value="Australia/Perth">Perth</option>
                                        <option value="Asia/Tokyo">Tokyo</option>
                                        <option value="Asia/Singapore">Singapore</option>
                                        <option value="Asia/Dubai">Dubai</option>
                                    </optgroup>
                                </select>
                            </label>
                            <p class="hint">Used for the clock on PaperMono. Until a zone is saved, the tablet uses Central European time (CET/CEST) so it is not two hours behind in summer. Auto uses this browser’s zone when you save. Pick Amsterdam, Brussels, or Berlin for UTC+2 / CEST. NTP can use any internet Wi-Fi; it does not need the Pi.</p>
                            <label class="settings-field">
                                <span class="label">Lock after (seconds)</span>
                                <input type="number" id="papermono-lock-after" min="10" max="600" step="5" value="60">
                            </label>
                            <label class="settings-field">
                                <span class="label">Frontlight off after (seconds)</span>
                                <input type="number" id="papermono-light-off" min="5" max="300" step="5" value="15">
                            </label>
                            <label class="settings-field">
                                <span class="label">Frontlight brightness (0–100)</span>
                                <input type="number" id="papermono-brightness" min="0" max="100" step="5" value="80">
                            </label>
                            <p class="hint">PaperMono frontlight. Needs firmware 0.1.28 (earlier builds ignored this because LoRa init reset the light PWM).</p>
                            <fieldset class="settings-theme-fieldset">
                                <legend class="label">Alerts</legend>
                                <p class="hint">Colour, flash, backlight, brightness, and screen need firmware 0.1.98. Night door/window lights only while Vestaboard Night hours is active. Backlight stays at the chosen % until the error clears or the message is read.</p>
                                <div class="papermono-alert-row" data-alert-row="message">
                                    <label class="settings-checkbox"><input type="checkbox" id="papermono-alert-message" checked><span>Message received (buzzer)</span></label>
                                    <div class="papermono-alert-opts">
                                        <label class="papermono-alert-color"><span class="label">Colour</span>
                                            <select id="papermono-alert-message-color">
                                                <option value="cyan" selected>Cyan</option>
                                                <option value="red">Red</option>
                                                <option value="green">Green</option>
                                                <option value="blue">Blue</option>
                                                <option value="yellow">Yellow</option>
                                                <option value="magenta">Magenta</option>
                                                <option value="white">White</option>
                                            </select>
                                        </label>
                                        <label class="settings-checkbox"><input type="checkbox" id="papermono-alert-message-flash"><span>Flash</span></label>
                                        <?= papermono_alert_goto_controls('message', 'mail') ?>
                                    </div>
                                </div>
                                <div class="papermono-alert-row" data-alert-row="yarbo">
                                    <label class="settings-checkbox"><input type="checkbox" id="papermono-alert-yarbo" checked><span>Yarbo error (buzzer)</span></label>
                                    <div class="papermono-alert-opts">
                                        <label class="papermono-alert-color"><span class="label">Colour</span>
                                            <select id="papermono-alert-yarbo-color">
                                                <option value="red" selected>Red</option>
                                                <option value="green">Green</option>
                                                <option value="blue">Blue</option>
                                                <option value="yellow">Yellow</option>
                                                <option value="cyan">Cyan</option>
                                                <option value="magenta">Magenta</option>
                                                <option value="white">White</option>
                                            </select>
                                        </label>
                                        <label class="settings-checkbox"><input type="checkbox" id="papermono-alert-yarbo-flash" checked><span>Flash</span></label>
                                        <?= papermono_alert_goto_controls('yarbo', 'yarbo') ?>
                                    </div>
                                </div>
                                <div class="papermono-alert-row" data-alert-row="lymow">
                                    <label class="settings-checkbox"><input type="checkbox" id="papermono-alert-lymow" checked><span>Lymow error (buzzer)</span></label>
                                    <div class="papermono-alert-opts">
                                        <label class="papermono-alert-color"><span class="label">Colour</span>
                                            <select id="papermono-alert-lymow-color">
                                                <option value="red" selected>Red</option>
                                                <option value="green">Green</option>
                                                <option value="blue">Blue</option>
                                                <option value="yellow">Yellow</option>
                                                <option value="cyan">Cyan</option>
                                                <option value="magenta">Magenta</option>
                                                <option value="white">White</option>
                                            </select>
                                        </label>
                                        <label class="settings-checkbox"><input type="checkbox" id="papermono-alert-lymow-flash" checked><span>Flash</span></label>
                                        <?= papermono_alert_goto_controls('lymow', 'lymow') ?>
                                    </div>
                                </div>
                                <div class="papermono-alert-row" data-alert-row="powerwall">
                                    <label class="settings-checkbox"><input type="checkbox" id="papermono-alert-powerwall" checked><span>Powerwall error (buzzer)</span></label>
                                    <div class="papermono-alert-opts">
                                        <label class="papermono-alert-color"><span class="label">Colour</span>
                                            <select id="papermono-alert-powerwall-color">
                                                <option value="red" selected>Red</option>
                                                <option value="green">Green</option>
                                                <option value="blue">Blue</option>
                                                <option value="yellow">Yellow</option>
                                                <option value="cyan">Cyan</option>
                                                <option value="magenta">Magenta</option>
                                                <option value="white">White</option>
                                            </select>
                                        </label>
                                        <label class="settings-checkbox"><input type="checkbox" id="papermono-alert-powerwall-flash" checked><span>Flash</span></label>
                                        <?= papermono_alert_goto_controls('powerwall', 'powerwall') ?>
                                    </div>
                                </div>
                                <div class="papermono-alert-row" data-alert-row="night-open">
                                    <label class="settings-checkbox"><input type="checkbox" id="papermono-alert-night-open" checked><span>Night door/window open</span></label>
                                    <div class="papermono-alert-opts">
                                        <label class="papermono-alert-color"><span class="label">Colour</span>
                                            <select id="papermono-alert-night-open-color">
                                                <option value="red" selected>Red</option>
                                                <option value="green">Green</option>
                                                <option value="blue">Blue</option>
                                                <option value="yellow">Yellow</option>
                                                <option value="cyan">Cyan</option>
                                                <option value="magenta">Magenta</option>
                                                <option value="white">White</option>
                                            </select>
                                        </label>
                                        <label class="settings-checkbox"><input type="checkbox" id="papermono-alert-night-open-flash" checked><span>Flash</span></label>
                                        <?= papermono_alert_goto_controls('night_open', 'note') ?>
                                    </div>
                                </div>
                            </fieldset>
                            <div class="papermono-actions">
                                <button type="button" class="btn" id="papermono-prefs-save">Save companion settings</button>
                            </div>
                            <p id="papermono-prefs-result" class="settings-cloud-result hidden" role="status"></p>
                            </div>
                            <div class="papermono-actions">
                                <button type="button" class="btn" id="papermono-flash">Flash PaperMono firmware &amp; send Wi-Fi</button>
                                <button type="button" class="btn btn-secondary" id="papermono-config">Send Wi-Fi only (already flashed)</button>
                                <button type="button" class="btn btn-secondary" id="papermono-setup-kit">Download USB setup kit</button>
                            </div>
                            <p class="hint" id="papermono-flash-hint">Leave this Settings page open. Missing or stale PaperMono / Paper Colour firmware builds automatically in the background after a panel update (and when this page loads). <strong>Build firmware</strong> still forces a rebuild now. If the port list fails, click <strong>Install USB tools</strong>. The first flash is USB. After esptool resets the tablet, USB serial drops and comes back — wait for the setup screen (the helper waits for <code>PAPER_READY</code> before sending Wi-Fi). If Wi-Fi is not acknowledged, keep USB in and click <strong>Send Wi-Fi only</strong> — do not hold the power button. A laptop kit that already flashed can skip a second download-mode pass with <code>python3 flash.py --wifi-only</code>. Later firmware can go over Wi-Fi from the paired list or Settings → Updates. Keep the tablet out of direct sun.</p>
                            <p class="hint" id="papermono-kit-hint">To prepare a tablet away from this host: enter the <strong>site</strong> 2.4 GHz Wi-Fi and the panel URL the tablet will use (not localhost), then <strong>Download USB setup kit</strong>. Unzip on a Mac or Windows PC, plug the tablet in, and run <code>python3 flash.py</code> (or <code>py flash.py</code>). If it flashes then loops <strong>No CFG_OK yet</strong>, leave USB in on the setup screen and run <code>python3 flash.py --wifi-only</code>. The script installs esptool in a local <code>.venv</code> — do not use Homebrew <code>pip install</code>. The zip contains the Wi-Fi password and pairing token — keep it private. Mac and Windows steps: <a href="https://github.com/martyndix/yarbo-control-panel/blob/main/docs/papermono.md#set-up-away-from-the-panel" target="_blank" rel="noopener">docs/papermono.md</a>.</p>
                            <details class="papermono-preview-fold" id="paper-preview-fold">
                                <summary>Screen previews</summary>
                                <p class="hint">Mocks of the current tablet pages. They follow the modules you have switched on.</p>
                            <div class="papermono-preview-grid" id="papermono-preview-grid">
                                <figure class="papermono-preview" data-preview-for="menu">
                                    <svg viewBox="0 0 480 800" role="img" aria-label="PaperMono unlock menu mock with page buttons and mail notification blob">
                                        <rect width="480" height="800" fill="#f4f1e8"/>
                                        <rect x="8" y="8" width="464" height="784" fill="none" stroke="#1a1a1a" stroke-width="2"/>
                                        <text x="24" y="52" font-family="ui-sans-serif, system-ui, sans-serif" font-size="28" font-weight="700" fill="#111">MENU</text>
                                        <rect x="378" y="16" width="82" height="82" rx="14" fill="none" stroke="#111" stroke-width="3"/>
                                        <rect x="400" y="50" width="38" height="32" rx="5" fill="#111"/>
                                        <path d="M409 50 v-10 a10 10 0 0 1 20 0 v10" fill="none" stroke="#111" stroke-width="6"/>
                                        <rect x="24" y="118" width="208" height="112" rx="12" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <text x="128" y="184" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">ROBOTS</text>
                                        <rect x="248" y="118" width="208" height="112" rx="12" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <text x="352" y="184" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">NOTE</text>
                                        <rect x="24" y="242" width="208" height="112" rx="12" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <text x="128" y="308" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">POWER</text>
                                        <rect x="248" y="242" width="208" height="112" rx="12" fill="#111"/>
                                        <text x="352" y="308" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#f4f1e8">MAIL</text>
                                        <circle cx="436" cy="262" r="12" fill="#f4f1e8"/>
                                        <rect x="24" y="366" width="208" height="112" rx="12" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <text x="128" y="432" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">DEVICE</text>
                                        <rect x="248" y="366" width="208" height="112" rx="12" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <text x="352" y="432" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">HOUSE</text>
                                        <rect x="24" y="490" width="208" height="112" rx="12" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <text x="128" y="556" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">ACCESS</text>
                                    </svg>
                                    <figcaption>Unlock menu — ROBOTS for robots, HEAT for heaters, ACCESS for doors and windows. Reorder in Settings. MAIL blob if unread</figcaption>
                                </figure>
                                <figure class="papermono-preview" data-preview-for="yarbo">
                                    <svg viewBox="0 0 480 800" role="img" aria-label="PaperMono home screen mock, portrait 480 by 800">
                                        <rect width="480" height="800" fill="#f4f1e8"/>
                                        <rect x="8" y="8" width="464" height="784" fill="none" stroke="#1a1a1a" stroke-width="2"/>
                                        <text x="24" y="52" font-family="ui-sans-serif, system-ui, sans-serif" font-size="28" font-weight="700" fill="#111">YARBO</text>
                                        <rect x="24" y="62" width="118" height="40" rx="10" fill="none" stroke="#111" stroke-width="2"/>
                                        <text x="83" y="90" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" font-weight="700" fill="#111">MENU</text>
                                        <rect x="252" y="18" width="100" height="40" rx="10" fill="none" stroke="#111" stroke-width="5"/>
                                        <rect x="262" y="28" width="62" height="20" fill="#111"/>
                                        <rect x="324" y="32" width="8" height="12" fill="#111"/>
                                        <path d="M370 58 a22 22 0 0 1 44 0" fill="none" stroke="#111" stroke-width="5"/>
                                        <path d="M382 58 a10 10 0 0 1 20 0" fill="none" stroke="#111" stroke-width="5"/>
                                        <rect x="392" y="62" width="8" height="8" fill="#111"/>
                                        <rect x="378" y="16" width="82" height="82" rx="14" fill="none" stroke="#111" stroke-width="3"/>
                                        <rect x="400" y="50" width="38" height="32" rx="5" fill="#111"/>
                                        <path d="M409 50 v-10 a10 10 0 0 1 20 0 v10" fill="none" stroke="#111" stroke-width="6"/>
                                        <text x="24" y="188" font-family="ui-sans-serif, system-ui, sans-serif" font-size="84" font-weight="700" fill="#111">87%</text>
                                        <text x="24" y="248" font-family="ui-monospace, monospace" font-size="22" fill="#111">Charging  No</text>
                                        <text x="24" y="288" font-family="ui-monospace, monospace" font-size="22" fill="#111">State     idle</text>
                                        <text x="24" y="328" font-family="ui-monospace, monospace" font-size="22" fill="#111">Head      Mower</text>
                                        <text x="24" y="368" font-family="ui-monospace, monospace" font-size="22" fill="#111">Error     0</text>
                                        <rect x="24" y="500" width="208" height="88" rx="12" fill="#111"/>
                                        <text x="128" y="554" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="24" font-weight="700" fill="#f4f1e8">STOP</text>
                                        <rect x="248" y="500" width="208" height="88" rx="12" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <text x="352" y="554" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="24" font-weight="700" fill="#111">DOCK</text>
                                        <rect x="24" y="600" width="208" height="88" rx="12" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <text x="128" y="654" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">PAUSE</text>
                                        <rect x="248" y="600" width="208" height="88" rx="12" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <text x="352" y="654" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">LIGHTS</text>
                                    </svg>
                                    <figcaption>Home — MENU (blob if mail is waiting), padlock, Stop / Dock / Pause / Lights (A/B still change pages)</figcaption>
                                </figure>
                                <figure class="papermono-preview" data-preview-for="yarbo">
                                    <svg viewBox="0 0 480 800" role="img" aria-label="PaperMono status screen mock">
                                        <rect width="480" height="800" fill="#f4f1e8"/>
                                        <rect x="8" y="8" width="464" height="784" fill="none" stroke="#1a1a1a" stroke-width="2"/>
                                        <text x="24" y="40" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">YARBO</text>
                                        <image class="paper-logo-preview" href="" x="284" y="16" width="180" height="180" preserveAspectRatio="xMaxYMin meet"/>
                                        <text x="24" y="64" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">STATUS</text>
                                        <text x="24" y="180" font-family="ui-sans-serif, system-ui, sans-serif" font-size="72" font-weight="700" fill="#111">100%</text>
                                        <text x="24" y="248" font-family="ui-monospace, monospace" font-size="22" fill="#111">State      idle</text>
                                        <text x="24" y="288" font-family="ui-monospace, monospace" font-size="22" fill="#111">Charging   Full</text>
                                        <text x="24" y="328" font-family="ui-monospace, monospace" font-size="22" fill="#111">Heading    219.6 deg</text>
                                        <text x="24" y="368" font-family="ui-monospace, monospace" font-size="22" fill="#111">Head       Lawn Mower Pro</text>
                                        <text x="24" y="408" font-family="ui-monospace, monospace" font-size="22" fill="#111">Error      0</text>
                                        <text x="24" y="448" font-family="ui-monospace, monospace" font-size="22" fill="#111">Rain       Dry 6</text>
                                        <text x="66" y="773" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#111">HOME</text>
                                        <rect x="130" y="760" width="100" height="18" fill="#111"/>
                                        <text x="180" y="773" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#f4f1e8">STATUS</text>
                                        <text x="300" y="773" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#111">HEALTH</text>
                                        <text x="414" y="773" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#111">PLANS</text>
                                        <text x="24" y="792" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#444">192.168.1.50</text>
                                        <text x="456" y="792" text-anchor="end" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#444">keys · pages</text>
                                    </svg>
                                    <figcaption>Status — same tiles as the web Status card</figcaption>
                                </figure>
                                <figure class="papermono-preview" data-preview-for="yarbo">
                                    <svg viewBox="0 0 480 800" role="img" aria-label="PaperMono connection and health screen mock">
                                        <rect width="480" height="800" fill="#f4f1e8"/>
                                        <rect x="8" y="8" width="464" height="784" fill="none" stroke="#1a1a1a" stroke-width="2"/>
                                        <text x="24" y="40" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">YARBO</text>
                                        <image class="paper-logo-preview" href="" x="284" y="16" width="180" height="180" preserveAspectRatio="xMaxYMin meet"/>
                                        <text x="24" y="64" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">HEALTH</text>
                                        <text x="24" y="140" font-family="ui-monospace, monospace" font-size="20" fill="#111">Conn type  HaLow</text>
                                        <text x="24" y="176" font-family="ui-monospace, monospace" font-size="20" fill="#111">Conn stat  Connected</text>
                                        <text x="24" y="212" font-family="ui-monospace, monospace" font-size="20" fill="#111">WiFi       BarnNet</text>
                                        <text x="24" y="248" font-family="ui-monospace, monospace" font-size="20" fill="#111">Signal     82% (Excellent)</text>
                                        <text x="24" y="284" font-family="ui-monospace, monospace" font-size="20" fill="#111">Security   WPA2</text>
                                        <text x="24" y="320" font-family="ui-monospace, monospace" font-size="20" fill="#111">Batt temp  21.4°C · 16 cells</text>
                                        <text x="24" y="356" font-family="ui-monospace, monospace" font-size="20" fill="#111">Pad        20.10V / 0.40A</text>
                                        <text x="24" y="392" font-family="ui-monospace, monospace" font-size="20" fill="#111">RTK        4 (fix 4)</text>
                                        <text x="24" y="428" font-family="ui-monospace, monospace" font-size="20" fill="#111">RTCM age   1</text>
                                        <text x="24" y="464" font-family="ui-monospace, monospace" font-size="20" fill="#111">Route      HaLow</text>
                                        <text x="24" y="500" font-family="ui-monospace, monospace" font-size="20" fill="#111">Rain sns   6</text>
                                        <text x="24" y="536" font-family="ui-monospace, monospace" font-size="20" fill="#111">Net mod    LTE connected</text>
                                        <text x="66" y="773" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#111">HOME</text>
                                        <text x="180" y="773" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#111">STATUS</text>
                                        <rect x="250" y="760" width="100" height="18" fill="#111"/>
                                        <text x="300" y="773" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#f4f1e8">HEALTH</text>
                                        <text x="414" y="773" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#111">PLANS</text>
                                        <text x="24" y="792" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#444">192.168.1.50</text>
                                        <text x="456" y="792" text-anchor="end" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#444">keys · pages</text>
                                    </svg>
                                    <figcaption>Health — Connection &amp; Health tiles</figcaption>
                                </figure>
                                <figure class="papermono-preview" data-preview-for="yarbo">
                                    <svg viewBox="0 0 480 800" role="img" aria-label="PaperMono work plans screen mock">
                                        <rect width="480" height="800" fill="#f4f1e8"/>
                                        <rect x="8" y="8" width="464" height="784" fill="none" stroke="#1a1a1a" stroke-width="2"/>
                                        <text x="24" y="40" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">YARBO</text>
                                        <image class="paper-logo-preview" href="" x="284" y="16" width="180" height="180" preserveAspectRatio="xMaxYMin meet"/>
                                        <text x="24" y="64" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">PLANS</text>
                                        <text x="24" y="124" font-family="ui-sans-serif, system-ui, sans-serif" font-size="14" fill="#333">idle</text>
                                        <rect x="24" y="150" width="432" height="44" rx="10" fill="#111"/>
                                        <text x="40" y="180" font-family="ui-sans-serif, system-ui, sans-serif" font-size="20" fill="#f4f1e8">Front lawn</text>
                                        <rect x="24" y="202" width="432" height="44" rx="10" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <text x="40" y="232" font-family="ui-sans-serif, system-ui, sans-serif" font-size="20" fill="#111">Back garden</text>
                                        <rect x="24" y="254" width="432" height="44" rx="10" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <text x="40" y="284" font-family="ui-sans-serif, system-ui, sans-serif" font-size="20" fill="#111">Orchard edge</text>
                                        <rect x="24" y="500" width="208" height="72" rx="12" fill="#111"/>
                                        <text x="128" y="544" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#f4f1e8">START</text>
                                        <text x="66" y="773" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#111">HOME</text>
                                        <text x="180" y="773" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#111">STATUS</text>
                                        <text x="300" y="773" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#111">HEALTH</text>
                                        <rect x="364" y="760" width="100" height="18" fill="#111"/>
                                        <text x="414" y="773" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#f4f1e8">PLANS</text>
                                        <text x="24" y="792" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#444">192.168.1.50</text>
                                        <text x="456" y="792" text-anchor="end" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#444">keys · pages</text>
                                    </svg>
                                    <figcaption>Plans — tap a row, then START</figcaption>
                                </figure>
                                <figure class="papermono-preview" data-preview-for="pages">
                                    <svg viewBox="0 0 480 800" role="img" aria-label="PaperMono HOUSE page mock with twelve buttons">
                                        <rect width="480" height="800" fill="#f4f1e8"/>
                                        <rect x="8" y="8" width="464" height="784" fill="none" stroke="#1a1a1a" stroke-width="2"/>
                                        <text x="24" y="52" font-family="ui-sans-serif, system-ui, sans-serif" font-size="28" font-weight="700" fill="#111">HOUSE</text>
                                        <rect x="378" y="16" width="82" height="82" rx="14" fill="none" stroke="#111" stroke-width="3"/>
                                        <rect x="400" y="50" width="38" height="32" rx="5" fill="#111"/>
                                        <path d="M409 50 v-10 a10 10 0 0 1 20 0 v10" fill="none" stroke="#111" stroke-width="6"/>
                                        <rect x="24" y="118" width="208" height="88" rx="14" fill="#111"/>
                                        <text x="128" y="172" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="20" font-weight="700" fill="#f4f1e8">*ALL OFF</text>
                                        <rect x="248" y="118" width="208" height="88" rx="14" fill="#f4f1e8" stroke="#111" stroke-width="3"/>
                                        <text x="352" y="172" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="18" font-weight="700" fill="#111">Fountain</text>
                                        <rect x="24" y="218" width="208" height="88" rx="14" fill="#f4f1e8" stroke="#111" stroke-width="3"/>
                                        <text x="128" y="272" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="18" font-weight="700" fill="#111">Kitchen</text>
                                        <rect x="248" y="218" width="208" height="88" rx="14" fill="#111"/>
                                        <text x="352" y="272" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="18" font-weight="700" fill="#f4f1e8">Evening</text>
                                        <rect x="24" y="318" width="208" height="88" rx="14" fill="#f4f1e8" stroke="#111" stroke-width="3"/>
                                        <text x="128" y="372" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" font-weight="700" fill="#111">Hall lamp</text>
                                        <rect x="248" y="318" width="208" height="88" rx="14" fill="#f4f1e8" stroke="#111" stroke-width="3"/>
                                        <text x="352" y="372" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" font-weight="700" fill="#111">Porch</text>
                                        <rect x="24" y="418" width="208" height="88" rx="14" fill="#f4f1e8" stroke="#111" stroke-width="3"/>
                                        <text x="128" y="472" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" font-weight="700" fill="#111">Study</text>
                                        <rect x="248" y="418" width="208" height="88" rx="14" fill="#f4f1e8" stroke="#111" stroke-width="3"/>
                                        <text x="352" y="472" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" font-weight="700" fill="#111">Landing</text>
                                        <rect x="24" y="518" width="208" height="88" rx="14" fill="#f4f1e8" stroke="#111" stroke-width="3"/>
                                        <text x="128" y="572" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" font-weight="700" fill="#111">Bedroom</text>
                                        <rect x="248" y="518" width="208" height="88" rx="14" fill="#f4f1e8" stroke="#111" stroke-width="3"/>
                                        <text x="352" y="572" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" font-weight="700" fill="#111">Garage</text>
                                        <rect x="24" y="618" width="208" height="88" rx="14" fill="#f4f1e8" stroke="#111" stroke-width="3"/>
                                        <text x="128" y="672" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" font-weight="700" fill="#111">Drive</text>
                                        <rect x="248" y="618" width="208" height="88" rx="14" fill="#f4f1e8" stroke="#111" stroke-width="3"/>
                                        <text x="352" y="672" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" font-weight="700" fill="#111">Utility</text>
                                    </svg>
                                    <figcaption>HOUSE — same tile shape as the unlock menu; long names wrap</figcaption>
                                </figure>
                                <figure class="papermono-preview" data-preview-for="pages">
                                    <svg viewBox="0 0 480 800" role="img" aria-label="PaperMono ACCESS page mock with a dense grid and thick lockable-door borders">
                                        <rect width="480" height="800" fill="#f4f1e8"/>
                                        <rect x="8" y="8" width="464" height="784" fill="none" stroke="#1a1a1a" stroke-width="2"/>
                                        <text x="24" y="52" font-family="ui-sans-serif, system-ui, sans-serif" font-size="28" font-weight="700" fill="#111">ACCESS</text>
                                        <rect x="378" y="16" width="82" height="82" rx="14" fill="none" stroke="#111" stroke-width="3"/>
                                        <rect x="400" y="50" width="38" height="32" rx="5" fill="#111"/>
                                        <path d="M409 50 v-10 a10 10 0 0 1 20 0 v10" fill="none" stroke="#111" stroke-width="6"/>
                                        <rect x="12" y="108" width="222" height="78" rx="10" fill="#f4f1e8"/>
                                        <rect x="16" y="112" width="214" height="70" rx="6" fill="#111"/>
                                        <rect x="24" y="124" width="16" height="46" fill="none" stroke="#f4f1e8" stroke-width="2"/>
                                        <circle cx="35" cy="147" r="2" fill="#f4f1e8"/>
                                        <rect x="44" y="140" width="12" height="14" rx="2" fill="#f4f1e8"/>
                                        <text x="140" y="154" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" font-weight="700" fill="#f4f1e8">Front</text>
                                        <rect x="246" y="108" width="222" height="78" rx="10" fill="#111"/>
                                        <rect x="250" y="112" width="214" height="70" rx="6" fill="#f4f1e8"/>
                                        <rect x="258" y="124" width="16" height="46" fill="none" stroke="#111" stroke-width="2"/>
                                        <circle cx="269" cy="147" r="2" fill="#111"/>
                                        <rect x="278" y="140" width="12" height="14" rx="2" fill="#111"/>
                                        <text x="374" y="154" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" font-weight="700" fill="#111">Garage</text>
                                        <rect x="12" y="192" width="222" height="78" rx="10" fill="#111"/>
                                        <rect x="24" y="208" width="22" height="46" fill="none" stroke="#f4f1e8" stroke-width="2"/>
                                        <line x1="24" y1="231" x2="46" y2="231" stroke="#f4f1e8" stroke-width="2"/>
                                        <line x1="35" y1="208" x2="35" y2="254" stroke="#f4f1e8" stroke-width="2"/>
                                        <text x="140" y="238" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" font-weight="700" fill="#f4f1e8">Kitchen</text>
                                        <rect x="246" y="192" width="222" height="78" rx="10" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <rect x="258" y="208" width="22" height="46" fill="none" stroke="#111" stroke-width="2"/>
                                        <line x1="258" y1="231" x2="280" y2="231" stroke="#111" stroke-width="2"/>
                                        <line x1="269" y1="208" x2="269" y2="254" stroke="#111" stroke-width="2"/>
                                        <text x="374" y="238" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" font-weight="700" fill="#111">Study</text>
                                        <rect x="12" y="276" width="222" height="78" rx="10" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <rect x="24" y="292" width="16" height="46" fill="none" stroke="#111" stroke-width="2"/>
                                        <circle cx="35" cy="315" r="2" fill="#111"/>
                                        <text x="140" y="322" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" font-weight="700" fill="#111">Side door</text>
                                        <rect x="246" y="276" width="222" height="78" rx="10" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <rect x="258" y="292" width="22" height="46" fill="none" stroke="#111" stroke-width="2"/>
                                        <line x1="258" y1="315" x2="280" y2="315" stroke="#111" stroke-width="2"/>
                                        <line x1="269" y1="292" x2="269" y2="338" stroke="#111" stroke-width="2"/>
                                        <text x="374" y="322" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" font-weight="700" fill="#111">Landing</text>
                                        <rect x="12" y="360" width="222" height="78" rx="10" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <rect x="24" y="376" width="16" height="46" fill="none" stroke="#111" stroke-width="2"/>
                                        <circle cx="35" cy="399" r="2" fill="#111"/>
                                        <text x="140" y="406" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" font-weight="700" fill="#111">Hall</text>
                                        <rect x="246" y="360" width="222" height="78" rx="10" fill="#111"/>
                                        <rect x="250" y="364" width="214" height="70" rx="6" fill="#f4f1e8"/>
                                        <rect x="258" y="376" width="16" height="46" fill="none" stroke="#111" stroke-width="2"/>
                                        <circle cx="269" cy="399" r="2" fill="#111"/>
                                        <rect x="278" y="392" width="12" height="14" rx="2" fill="#111"/>
                                        <text x="374" y="406" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" font-weight="700" fill="#111">Back</text>
                                        <rect x="12" y="444" width="222" height="78" rx="10" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <rect x="24" y="460" width="22" height="46" fill="none" stroke="#111" stroke-width="2"/>
                                        <line x1="24" y1="483" x2="46" y2="483" stroke="#111" stroke-width="2"/>
                                        <line x1="35" y1="460" x2="35" y2="506" stroke="#111" stroke-width="2"/>
                                        <text x="140" y="490" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" font-weight="700" fill="#111">Utility</text>
                                        <rect x="246" y="444" width="222" height="78" rx="10" fill="#111"/>
                                        <rect x="250" y="448" width="214" height="70" rx="6" fill="#f4f1e8"/>
                                        <rect x="258" y="460" width="16" height="46" fill="none" stroke="#111" stroke-width="2"/>
                                        <circle cx="269" cy="483" r="2" fill="#111"/>
                                        <rect x="278" y="476" width="12" height="14" rx="2" fill="#111"/>
                                        <text x="374" y="490" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" font-weight="700" fill="#111">Shed</text>
                                        <rect x="12" y="528" width="222" height="78" rx="10" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <rect x="24" y="544" width="22" height="46" fill="none" stroke="#111" stroke-width="2"/>
                                        <line x1="24" y1="567" x2="46" y2="567" stroke="#111" stroke-width="2"/>
                                        <line x1="35" y1="544" x2="35" y2="590" stroke="#111" stroke-width="2"/>
                                        <text x="140" y="574" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" font-weight="700" fill="#111">Porch</text>
                                        <rect x="246" y="528" width="222" height="78" rx="10" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <rect x="258" y="544" width="22" height="46" fill="none" stroke="#111" stroke-width="2"/>
                                        <line x1="258" y1="567" x2="280" y2="567" stroke="#111" stroke-width="2"/>
                                        <line x1="269" y1="544" x2="269" y2="590" stroke="#111" stroke-width="2"/>
                                        <text x="374" y="574" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" font-weight="700" fill="#111">Loft</text>
                                    </svg>
                                    <figcaption>ACCESS — the grid shrinks so every door and window fits on one screen. Lockable doors have a lock mark and a thick border; sensors use a door or window glyph. Open is filled. Tap a lockable door to unlock.</figcaption>
                                </figure>
                                <figure class="papermono-preview" data-preview-for="pages">
                                    <svg viewBox="0 0 480 800" role="img" aria-label="PaperMono HEAT page mock with current and set temperatures">
                                        <rect width="480" height="800" fill="#f4f1e8"/>
                                        <rect x="8" y="8" width="464" height="784" fill="none" stroke="#1a1a1a" stroke-width="2"/>
                                        <text x="24" y="52" font-family="ui-sans-serif, system-ui, sans-serif" font-size="28" font-weight="700" fill="#111">HEAT</text>
                                        <rect x="378" y="16" width="82" height="82" rx="14" fill="none" stroke="#111" stroke-width="3"/>
                                        <rect x="400" y="50" width="38" height="32" rx="5" fill="#111"/>
                                        <path d="M409 50 v-10 a10 10 0 0 1 20 0 v10" fill="none" stroke="#111" stroke-width="6"/>
                                        <rect x="12" y="108" width="456" height="88" rx="12" fill="#111"/>
                                        <text x="28" y="144" font-family="ui-sans-serif, system-ui, sans-serif" font-size="20" font-weight="700" fill="#f4f1e8">Kitchen</text>
                                        <text x="28" y="176" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" fill="#f4f1e8">now 19  set 21</text>
                                        <rect x="292" y="124" width="72" height="56" rx="10" fill="none" stroke="#f4f1e8" stroke-width="3"/>
                                        <rect x="310" y="149" width="36" height="6" fill="#f4f1e8"/>
                                        <rect x="380" y="124" width="72" height="56" rx="10" fill="none" stroke="#f4f1e8" stroke-width="3"/>
                                        <rect x="398" y="149" width="36" height="6" fill="#f4f1e8"/>
                                        <rect x="414" y="131" width="6" height="42" fill="#f4f1e8"/>
                                        <rect x="12" y="208" width="456" height="88" rx="12" fill="#f4f1e8" stroke="#111" stroke-width="3"/>
                                        <text x="28" y="244" font-family="ui-sans-serif, system-ui, sans-serif" font-size="20" font-weight="700" fill="#111">Living room</text>
                                        <text x="28" y="276" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" fill="#111">now 20  set 20</text>
                                        <rect x="292" y="224" width="72" height="56" rx="10" fill="none" stroke="#111" stroke-width="3"/>
                                        <rect x="310" y="249" width="36" height="6" fill="#111"/>
                                        <rect x="380" y="224" width="72" height="56" rx="10" fill="none" stroke="#111" stroke-width="3"/>
                                        <rect x="398" y="249" width="36" height="6" fill="#111"/>
                                        <rect x="414" y="231" width="6" height="42" fill="#111"/>
                                        <rect x="12" y="308" width="456" height="88" rx="12" fill="#f4f1e8" stroke="#111" stroke-width="3"/>
                                        <text x="28" y="344" font-family="ui-sans-serif, system-ui, sans-serif" font-size="20" font-weight="700" fill="#111">Study</text>
                                        <text x="28" y="376" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" fill="#111">now 18  set 19</text>
                                        <rect x="292" y="324" width="72" height="56" rx="10" fill="none" stroke="#111" stroke-width="3"/>
                                        <rect x="310" y="349" width="36" height="6" fill="#111"/>
                                        <rect x="380" y="324" width="72" height="56" rx="10" fill="none" stroke="#111" stroke-width="3"/>
                                        <rect x="398" y="349" width="36" height="6" fill="#111"/>
                                        <rect x="414" y="331" width="6" height="42" fill="#111"/>
                                        <rect x="12" y="408" width="456" height="88" rx="12" fill="#111"/>
                                        <text x="28" y="444" font-family="ui-sans-serif, system-ui, sans-serif" font-size="20" font-weight="700" fill="#f4f1e8">Utility</text>
                                        <text x="28" y="476" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" fill="#f4f1e8">now 16  set 18</text>
                                        <rect x="292" y="424" width="72" height="56" rx="10" fill="none" stroke="#f4f1e8" stroke-width="3"/>
                                        <rect x="310" y="449" width="36" height="6" fill="#f4f1e8"/>
                                        <rect x="380" y="424" width="72" height="56" rx="10" fill="none" stroke="#f4f1e8" stroke-width="3"/>
                                        <rect x="398" y="449" width="36" height="6" fill="#f4f1e8"/>
                                        <rect x="414" y="431" width="6" height="42" fill="#f4f1e8"/>
                                    </svg>
                                    <figcaption>HEAT — room names when heaters are still called Heater. Tap the name to Heat or Off. Now is the heater thermometer; −/+ steps the set temperature by 1°. Firmware 0.1.98.</figcaption>
                                </figure>
                                <figure class="papermono-preview" data-preview-for="pages">
                                    <svg viewBox="0 0 480 800" role="img" aria-label="PaperMono MAIL inbox mock">
                                        <rect width="480" height="800" fill="#f4f1e8"/>
                                        <rect x="8" y="8" width="464" height="784" fill="none" stroke="#1a1a1a" stroke-width="2"/>
                                        <text x="24" y="52" font-family="ui-sans-serif, system-ui, sans-serif" font-size="28" font-weight="700" fill="#111">MAIL</text>
                                        <rect x="378" y="16" width="82" height="82" rx="14" fill="none" stroke="#111" stroke-width="3"/>
                                        <rect x="400" y="50" width="38" height="32" rx="5" fill="#111"/>
                                        <path d="M409 50 v-10 a10 10 0 0 1 20 0 v10" fill="none" stroke="#111" stroke-width="6"/>
                                        <text x="24" y="108" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" fill="#111">Inbox</text>
                                        <rect x="24" y="126" width="432" height="84" rx="12" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <text x="40" y="154" font-family="ui-sans-serif, system-ui, sans-serif" font-size="20" font-weight="700" fill="#111">Kitchen</text>
                                        <text x="40" y="176" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" fill="#333">Can you pick up milk</text>
                                        <text x="40" y="198" font-family="ui-sans-serif, system-ui, sans-serif" font-size="13" fill="#555">20:14 · Tue 29 Sep</text>
                                        <rect x="24" y="222" width="432" height="84" rx="12" fill="#f4f1e8" stroke="#111" stroke-width="2"/>
                                        <text x="40" y="250" font-family="ui-sans-serif, system-ui, sans-serif" font-size="20" font-weight="700" fill="#111">To Study</text>
                                        <text x="40" y="272" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" fill="#333">On my way</text>
                                        <text x="40" y="294" font-family="ui-sans-serif, system-ui, sans-serif" font-size="13" fill="#555">Sent · 20:11</text>
                                        <rect x="248" y="680" width="208" height="72" rx="12" fill="#111"/>
                                        <text x="352" y="724" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#f4f1e8">WRITE</text>
                                    </svg>
                                    <figcaption>MAIL — inbox with time stamps, read receipts, and WRITE</figcaption>
                                </figure>
                                <figure class="papermono-preview" data-preview-for="lock">
                                    <div class="paper-lock-mock paper-lock-mock--mono" aria-label="PaperMono lock screen from current settings">
                                        <div class="paper-lock-top">
                                            <span class="paper-lock-envelope" title="Unread mail"></span>
                                            <span class="paper-lock-batt" title="Battery"></span>
                                        </div>
                                        <p class="paper-lock-name" data-lock-name>PaperMono</p>
                                        <p class="paper-lock-clock">14:32</p>
                                        <p class="paper-lock-date">Tue 29 Sep</p>
                                        <img class="paper-logo-preview paper-lock-logo" alt="">
                                        <div class="paper-lock-board vestaboard-preview" data-lock-board></div>
                                        <div class="paper-lock-actions">
                                            <span class="paper-lock-unlock">Unlock</span>
                                            <span class="paper-lock-off">OFF</span>
                                        </div>
                                    </div>
                                    <figcaption>Lock screen — envelope when mail is waiting, Unlock, and OFF</figcaption>
                                </figure>
                                <figure class="papermono-preview" data-preview-for="lymow">
                                    <svg viewBox="0 0 480 800" role="img" aria-label="PaperMono Lymow page mock">
                                        <rect width="480" height="800" fill="#f4f1e8"/>
                                        <rect x="8" y="8" width="464" height="784" fill="none" stroke="#1a1a1a" stroke-width="2"/>
                                        <text x="24" y="40" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">LYMOW</text>
                                        <image class="paper-logo-preview" href="" x="284" y="16" width="180" height="180" preserveAspectRatio="xMaxYMin meet"/>
                                        <text x="24" y="180" font-family="ui-sans-serif, system-ui, sans-serif" font-size="72" font-weight="700" fill="#111">64%</text>
                                        <text x="24" y="248" font-family="ui-monospace, monospace" font-size="22" fill="#111">State      Mowing</text>
                                        <text x="24" y="288" font-family="ui-monospace, monospace" font-size="22" fill="#111">Charging   No</text>
                                        <text x="24" y="792" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#444">LYMOW page when the module is on</text>
                                    </svg>
                                    <figcaption>Lymow — battery and work state</figcaption>
                                </figure>
                                <figure class="papermono-preview" data-preview-for="powerwall">
                                    <svg viewBox="0 0 480 800" role="img" aria-label="PaperMono Powerwall page mock">
                                        <rect width="480" height="800" fill="#f4f1e8"/>
                                        <rect x="8" y="8" width="464" height="784" fill="none" stroke="#1a1a1a" stroke-width="2"/>
                                        <text x="24" y="40" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" font-weight="700" fill="#111">POWERWALL</text>
                                        <image class="paper-logo-preview" href="" x="284" y="16" width="180" height="180" preserveAspectRatio="xMaxYMin meet"/>
                                        <text x="24" y="180" font-family="ui-sans-serif, system-ui, sans-serif" font-size="72" font-weight="700" fill="#111">81%</text>
                                        <text x="24" y="248" font-family="ui-monospace, monospace" font-size="22" fill="#111">Solar      1.2 kW</text>
                                        <text x="24" y="288" font-family="ui-monospace, monospace" font-size="22" fill="#111">Draw       0.4 kW</text>
                                        <text x="24" y="328" font-family="ui-monospace, monospace" font-size="22" fill="#111">Grid       Export 0.8 kW</text>
                                        <text x="24" y="368" font-family="ui-monospace, monospace" font-size="22" fill="#111">Battery    Charge 0.4 kW</text>
                                        <text x="24" y="792" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#444">WALL page when Powerwall is on</text>
                                    </svg>
                                    <figcaption>Powerwall — charge, solar, draw, grid, and battery flow</figcaption>
                                </figure>
                                <figure class="papermono-preview" data-preview-for="setup">
                                    <svg viewBox="0 0 480 800" role="img" aria-label="PaperMono setup screen mock, portrait">
                                        <rect width="480" height="800" fill="#f4f1e8"/>
                                        <rect x="8" y="8" width="464" height="784" fill="none" stroke="#1a1a1a" stroke-width="2"/>
                                        <text x="24" y="72" font-family="ui-sans-serif, system-ui, sans-serif" font-size="36" font-weight="700" fill="#111">PaperMono</text>
                                        <text x="24" y="116" font-family="ui-sans-serif, system-ui, sans-serif" font-size="22" fill="#111">setup</text>
                                        <text x="24" y="190" font-family="ui-sans-serif, system-ui, sans-serif" font-size="18" fill="#222">1. Plug USB into the computer</text>
                                        <text x="24" y="216" font-family="ui-sans-serif, system-ui, sans-serif" font-size="18" fill="#222">running this Yarbo panel.</text>
                                        <text x="24" y="264" font-family="ui-sans-serif, system-ui, sans-serif" font-size="18" fill="#222">2. Open Settings, then</text>
                                        <text x="24" y="290" font-family="ui-sans-serif, system-ui, sans-serif" font-size="18" fill="#222">PaperMono companion.</text>
                                        <text x="24" y="338" font-family="ui-sans-serif, system-ui, sans-serif" font-size="18" fill="#222">3. Flash firmware and send</text>
                                        <text x="24" y="364" font-family="ui-sans-serif, system-ui, sans-serif" font-size="18" fill="#222">2.4 GHz Wi-Fi from that page.</text>
                                        <text x="24" y="430" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" fill="#444">Keep this cable connected</text>
                                        <text x="24" y="454" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" fill="#444">until CFG_OK.</text>
                                    </svg>
                                    <figcaption>First boot — until Wi-Fi is sent over USB</figcaption>
                                </figure>
                            </div>
                            <div class="papermono-preview-grid hidden" id="papercolor-preview-grid">
                                <figure class="papermono-preview papercolor-preview" data-preview-for="yarbo">
                                    <svg viewBox="0 0 400 600" role="img" aria-label="Paper Colour home screen mock, 400 by 600 Spectra 6">
                                        <rect width="400" height="600" fill="#fffef6"/>
                                        <rect x="6" y="6" width="388" height="588" fill="none" stroke="#111" stroke-width="2"/>
                                        <text x="20" y="36" font-family="ui-sans-serif, system-ui, sans-serif" font-size="18" font-weight="700" fill="#111">YARBO  ·  COLOUR</text>
                                        <image class="paper-logo-preview" href="" x="244" y="12" width="140" height="140" preserveAspectRatio="xMaxYMin meet"/>
                                        <text x="20" y="58" font-family="ui-sans-serif, system-ui, sans-serif" font-size="20" font-weight="700" fill="#0b6b3a">HOME</text>
                                        <text x="20" y="160" font-family="ui-sans-serif, system-ui, sans-serif" font-size="64" font-weight="700" fill="#111">87%</text>
                                        <text x="20" y="210" font-family="ui-monospace, monospace" font-size="16" fill="#111">Charging  No</text>
                                        <text x="20" y="238" font-family="ui-monospace, monospace" font-size="16" fill="#111">State     idle</text>
                                        <text x="20" y="266" font-family="ui-monospace, monospace" font-size="16" fill="#111">Head      Mower</text>
                                        <text x="20" y="348" font-family="ui-sans-serif, system-ui, sans-serif" font-size="13" fill="#444">No touch · A/B pages · C lock</text>
                                        <rect x="16" y="548" width="70" height="16" fill="#111"/>
                                        <text x="51" y="560" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="10" fill="#fffef6">HOME</text>
                                        <text x="140" y="560" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="10" fill="#111">STATUS</text>
                                        <text x="230" y="560" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="10" fill="#111">HEALTH</text>
                                        <text x="325" y="560" text-anchor="middle" font-family="ui-sans-serif, system-ui, sans-serif" font-size="10" fill="#111">PLANS</text>
                                        <text x="20" y="586" font-family="ui-sans-serif, system-ui, sans-serif" font-size="11" fill="#444">A prev · B next · C lock</text>
                                    </svg>
                                    <figcaption>Paper Colour Home — 400×600, no Stop/Dock tiles</figcaption>
                                </figure>
                                <figure class="papermono-preview papercolor-preview" data-preview-for="lock">
                                    <div class="paper-lock-mock paper-lock-mock--color" aria-label="Paper Colour lock screen from current settings">
                                        <p class="paper-lock-name" data-lock-name>Paper Colour</p>
                                        <p class="paper-lock-clock">14:32</p>
                                        <p class="paper-lock-date">Tue 29 Sep</p>
                                        <img class="paper-logo-preview paper-lock-logo" alt="">
                                        <div class="paper-lock-board vestaboard-preview" data-lock-board></div>
                                        <p class="paper-lock-hint">C unlocks · hold C for OFF</p>
                                    </div>
                                    <figcaption>Lock screen — logo, Vestaboard, or both from companion settings</figcaption>
                                </figure>
                                <figure class="papermono-preview papercolor-preview" data-preview-for="lymow">
                                    <svg viewBox="0 0 400 600" role="img" aria-label="Paper Colour Lymow page mock">
                                        <rect width="400" height="600" fill="#fffef6"/>
                                        <rect x="6" y="6" width="388" height="588" fill="none" stroke="#111" stroke-width="2"/>
                                        <text x="20" y="36" font-family="ui-sans-serif, system-ui, sans-serif" font-size="18" font-weight="700" fill="#111">LYMOW</text>
                                        <text x="20" y="58" font-family="ui-sans-serif, system-ui, sans-serif" font-size="12" fill="#333">Lymow  0.2.11-colour</text>
                                        <text x="20" y="160" font-family="ui-sans-serif, system-ui, sans-serif" font-size="64" font-weight="700" fill="#111">64%</text>
                                        <text x="20" y="210" font-family="ui-monospace, monospace" font-size="16" fill="#111">State     Mowing</text>
                                        <text x="20" y="238" font-family="ui-monospace, monospace" font-size="16" fill="#111">Charging  No</text>
                                    </svg>
                                    <figcaption>Lymow — shown when the Lymow module is on</figcaption>
                                </figure>
                                <figure class="papermono-preview papercolor-preview" data-preview-for="powerwall">
                                    <svg viewBox="0 0 400 600" role="img" aria-label="Paper Colour Powerwall page mock">
                                        <rect width="400" height="600" fill="#fffef6"/>
                                        <rect x="6" y="6" width="388" height="588" fill="none" stroke="#111" stroke-width="2"/>
                                        <text x="20" y="36" font-family="ui-sans-serif, system-ui, sans-serif" font-size="18" font-weight="700" fill="#111">POWERWALL</text>
                                        <text x="20" y="58" font-family="ui-sans-serif, system-ui, sans-serif" font-size="12" fill="#333">Paper Colour  0.2.11-colour</text>
                                        <text x="20" y="160" font-family="ui-sans-serif, system-ui, sans-serif" font-size="64" font-weight="700" fill="#111">81%</text>
                                        <text x="20" y="210" font-family="ui-monospace, monospace" font-size="16" fill="#111">Solar     1.2 kW</text>
                                        <text x="20" y="238" font-family="ui-monospace, monospace" font-size="16" fill="#111">Draw      0.4 kW</text>
                                        <text x="20" y="266" font-family="ui-monospace, monospace" font-size="16" fill="#111">Grid      Export 0.8 kW</text>
                                        <text x="20" y="294" font-family="ui-monospace, monospace" font-size="16" fill="#111">Battery   Charge 0.4 kW</text>
                                    </svg>
                                    <figcaption>Powerwall — charge, solar, draw, grid, and battery flow</figcaption>
                                </figure>
                                <figure class="papermono-preview papercolor-preview" data-preview-for="setup">
                                    <svg viewBox="0 0 400 600" role="img" aria-label="Paper Colour first-boot setup mock">
                                        <rect width="400" height="600" fill="#fffef6"/>
                                        <rect x="6" y="6" width="388" height="588" fill="none" stroke="#111" stroke-width="2"/>
                                        <text x="20" y="56" font-family="ui-sans-serif, system-ui, sans-serif" font-size="28" font-weight="700" fill="#0b6b3a">Paper Colour</text>
                                        <text x="20" y="88" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" fill="#111">setup  ·  BETA</text>
                                        <text x="20" y="150" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" fill="#222">1. Plug USB into the computer</text>
                                        <text x="20" y="174" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" fill="#222">running this Yarbo panel.</text>
                                        <text x="20" y="214" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" fill="#222">2. Settings → Companions</text>
                                        <text x="20" y="238" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" fill="#222">→ choose Paper Colour.</text>
                                        <text x="20" y="278" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" fill="#222">3. Flash Paper Colour firmware</text>
                                        <text x="20" y="302" font-family="ui-sans-serif, system-ui, sans-serif" font-size="15" fill="#222">and send 2.4 GHz Wi-Fi.</text>
                                        <text x="20" y="360" font-family="ui-sans-serif, system-ui, sans-serif" font-size="13" fill="#444">Keep this cable connected</text>
                                        <text x="20" y="382" font-family="ui-sans-serif, system-ui, sans-serif" font-size="13" fill="#444">until CFG_OK.</text>
                                    </svg>
                                    <figcaption>First boot — pick Paper Colour in Settings before flashing</figcaption>
                                </figure>
                            </div>
                            </details>
                            <h4 class="settings-subtitle">Paired devices</h4>
                            <p class="hint">Battery percent and charging update when a tablet polls the panel (about every 15 seconds on PaperMono, 60 on Paper Colour, 5 on Round). USB power shows as Charging even at 100%. Tablets need firmware 0.1.98 / 0.2.31-colour. Missing or stale firmware builds automatically in the background after a panel update — wait until the Companions status says built, then press <strong>Update</strong>. Update stays off below 50% unless the tablet is charging. The tablet only tries an update once per boot; if Updating stops on the same firmware, reboot it. <strong>Online — remote</strong> means the tablet is on travel Wi-Fi (not the flashed home SSID) — even if home polls sometimes use Funnel or a public subdomain. Tap ⚙️ to rename or revoke — revoke asks twice, then for the tablet name.</p>
                            <div id="papermono-devices" class="papermono-device-list"><p class="hint">None yet.</p></div>
                        </section>

                        <section class="settings-section is-active" id="settings-appearance-section" data-settings-pane="appearance">
                            <h3 class="settings-subtitle">Appearance</h3>
                            <p class="hint">Colour scheme is saved in this browser only. Panel name is saved on the Pi.</p>
                            <fieldset class="settings-theme-fieldset">
                                <legend class="label">Colour scheme</legend>
                                <label class="settings-inline-radio">
                                    <input type="radio" name="panel_theme" value="light">
                                    <span>Light</span>
                                </label>
                                <label class="settings-inline-radio">
                                    <input type="radio" name="panel_theme" value="dark">
                                    <span>Dark</span>
                                </label>
                                <label class="settings-inline-radio">
                                    <input type="radio" name="panel_theme" value="auto" checked>
                                    <span>Auto (system)</span>
                                </label>
                            </fieldset>
                            <label class="settings-field">
                                <span class="label">Panel name</span>
                                <input
                                    type="text"
                                    id="settings-house-name"
                                    name="house_name"
                                    maxlength="48"
                                    placeholder="e.g. 28LPC"
                                    autocomplete="off"
                                    spellcheck="true"
                                >
                            </label>
                            <p class="hint">Shown as the title. <strong>28LPC</strong> becomes <strong>28LPC Control Panel</strong>. Leave blank for <strong>Control Panel</strong>.</p>
                        </section>

                        <section class="settings-section" id="settings-recovery-section" data-settings-pane="recovery">
                            <h3 class="settings-subtitle">SD card rescue</h3>
                            <p class="hint">After <code>pi_sd_rescue_mac.sh</code> on your Mac, zip the Desktop rescue folder (or use the zip it writes) and upload it here. This restores Home rooms/scenes, UniFi / TaHoma / Hisense / Powerwall / Vestaboard / Paper / hub / cloud logins from <code>data/</code>, and optionally the Matter fabric — without scp. Prefer <strong>stable IDs only</strong> for Home after a blank SD.</p>
                            <label class="settings-field">
                                <span class="label">Rescue zip or Home backup JSON</span>
                                <input type="file" id="settings-sd-rescue-file" accept=".zip,application/zip,.json,application/json">
                            </label>
                            <div class="settings-update-actions">
                                <button type="button" class="btn" id="settings-sd-rescue-upload">Upload</button>
                                <button type="button" class="btn btn-secondary" id="settings-sd-rescue-clear" disabled>Clear upload</button>
                            </div>
                            <p id="settings-sd-rescue-upload-status" class="hint" role="status"></p>
                            <div id="settings-sd-rescue-options" class="settings-sd-rescue-options hidden">
                                <h3 class="settings-subtitle">Found in upload</h3>
                                <p id="settings-sd-rescue-inventory" class="hint"></p>
                                <label class="settings-field settings-checkbox">
                                    <input type="checkbox" id="settings-sd-rescue-home" checked>
                                    <span>Home rooms, scenes, HOUSE buttons, automations</span>
                                </label>
                                <label class="settings-field settings-checkbox">
                                    <input type="checkbox" id="settings-sd-rescue-stable" checked>
                                    <span>Stable IDs only (recommended after a new Matter fabric — keeps UniFi / TaHoma, skips old Hue/IKEA node ids)</span>
                                </label>
                                <label class="settings-field settings-checkbox">
                                    <input type="checkbox" id="settings-sd-rescue-modules" checked>
                                    <span>Module configs (UniFi, TaHoma, Hisense, Powerwall, Vestaboard, Paper, hub, cloud, radio, HomePod…)</span>
                                </label>
                                <label class="settings-field settings-checkbox">
                                    <input type="checkbox" id="settings-sd-rescue-login" checked>
                                    <span>Yarbo serial / broker / cloud email+password</span>
                                </label>
                                <label class="settings-field settings-checkbox">
                                    <input type="checkbox" id="settings-sd-rescue-matter">
                                    <span>Matter fabric (<code>data/matter-server</code>) — try only if you want to keep Hue pairings; then Restart panel</span>
                                </label>
                                <div class="settings-update-actions">
                                    <button type="button" class="btn" id="settings-sd-rescue-apply">Apply restore</button>
                                </div>
                            </div>
                            <p id="settings-sd-rescue-result" class="settings-cloud-result hidden" role="status"></p>
                            <h3 class="settings-subtitle">Move this SD card</h3>
                            <p class="hint">Use this on the current Pi before moving the card to another board, such as an 8 GB Pi 5. The card keeps the OS, apps, and settings. Do these in order. You do not need to reinstall.</p>
                            <p id="settings-pi-move-memory" class="hint" role="status">Checking memory…</p>
                            <p id="settings-pi-move-host" class="hint" role="status"></p>
                            <p class="hint"><strong>1. Update the OS</strong> so a newer Pi 5 can boot this card.</p>
                            <div class="settings-update-actions">
                                <button type="button" class="btn" id="settings-pi-move-upgrade" disabled>Update OS</button>
                            </div>
                            <p id="settings-pi-move-upgrade-status" class="hint" role="status"></p>
                            <p id="settings-pi-move-reboot-hint" class="hint hidden">The OS update needs a reboot before shutdown. Reboot, wait for this page to come back, then continue.</p>
                            <div class="settings-update-actions">
                                <button type="button" class="btn btn-secondary hidden" id="settings-pi-move-reboot">Reboot Pi</button>
                            </div>
                            <p class="hint"><strong>2. Back up</strong> anything you would hate to lose. The zip has the panel settings and saved data.</p>
                            <div class="settings-update-actions">
                                <a class="btn btn-secondary" id="settings-pi-move-backup" href="/api/pi_move.php?action=backup">Download backup</a>
                            </div>
                            <p class="hint"><strong>3. Shut down</strong>, then unplug the power before moving the card.</p>
                            <div class="settings-update-actions">
                                <button type="button" class="btn btn-secondary" id="settings-pi-move-shutdown" disabled>Shut down Pi</button>
                            </div>
                            <p id="settings-pi-move-result" class="settings-cloud-result hidden" role="status"></p>
                            <p class="hint"><strong>4. After the new Pi boots</strong>, open this page again. The memory line should show the new board, about 8 GB on an 8 GB Pi 5.</p>
                        </section>

                        <section class="settings-section" id="settings-update-section" data-settings-pane="updates">
                            <div id="settings-update-callout" class="settings-update-callout hidden" role="status">
                                <strong>Panel update available</strong>
                                <span id="settings-update-callout-text"></span>
                            </div>
                            <h3 class="settings-subtitle">Host resources</h3>
                            <p class="hint">CPU and RAM on this Pi (or Mac). Shows whether there is enough spare capacity for Matter, cameras, Homebridge, and updates. A Raspberry Pi also shows its temperature, and a fan speed slider when a fan is fitted.</p>
                            <div class="diagnostics-grid" id="settings-host-resources" aria-live="polite">
                                <div class="stat">
                                    <span class="label">CPU</span>
                                    <span id="host-resources-cpu" class="value">—</span>
                                </div>
                                <div class="stat">
                                    <span class="label">RAM</span>
                                    <span id="host-resources-ram" class="value">—</span>
                                </div>
                                <div class="stat hidden" id="host-resources-temp-stat">
                                    <span class="label">Pi temperature</span>
                                    <span id="host-resources-temp" class="value">—</span>
                                </div>
                                <div class="stat host-resources-spare">
                                    <span class="label">Spare capacity</span>
                                    <span id="host-resources-spare" class="value">—</span>
                                </div>
                            </div>
                            <div id="host-resources-fan" class="hidden">
                                <p id="host-resources-fan-status" class="hint" role="status"></p>
                                <label class="settings-field host-fan-speed">
                                    <span class="label">Fan speed <output id="host-resources-fan-speed-label">Auto</output></span>
                                    <input type="range" id="host-resources-fan-speed" min="0" max="100" step="1" value="0" aria-label="Fan speed">
                                </label>
                                <p class="hint">0 is automatic. 100 is the fan’s normal full speed. If the chosen speed is too slow to keep the Pi cool, the fan returns to automatic.</p>
                                <p id="host-resources-fan-result" class="hint hidden" role="status"></p>
                            </div>
                            <p id="host-resources-detail" class="hint" role="status">Checking host resources…</p>
                            <p id="host-resources-headroom" class="hint" role="status">Updates and firmware builds use at most half of the CPU cores at low priority and slow down while the house is busy.</p>
                            <h3 class="settings-subtitle hidden" id="settings-host-wifi-title">Pi network</h3>
                            <p class="hint hidden" id="settings-host-wifi-intro">Shown only on a Raspberry Pi with Wi-Fi. Ethernet is used first. While a cable is connected, Wi-Fi stays off so the Pi does not take two addresses.</p>
                            <p id="settings-host-wifi-status" class="hint hidden" role="status">Checking the Pi network…</p>
                            <p id="settings-host-wifi-helper" class="hint hidden" role="status"></p>
                            <div id="settings-host-wifi-fields" class="hidden">
                                <label class="settings-field">
                                    <span class="label">Wi-Fi name (SSID)</span>
                                    <input type="text" id="settings-host-wifi-ssid" autocomplete="off" spellcheck="false" maxlength="32" placeholder="Network name">
                                </label>
                                <label class="settings-field">
                                    <span class="label">Wi-Fi password</span>
                                    <span class="settings-password-wrap">
                                        <input type="password" id="settings-host-wifi-password" autocomplete="new-password" placeholder="Leave blank to keep the saved password">
                                        <button type="button" class="btn btn-secondary settings-password-toggle" data-password-toggle aria-pressed="false">Show</button>
                                    </span>
                                </label>
                                <label class="settings-field settings-checkbox">
                                    <input type="checkbox" id="settings-host-wifi-open">
                                    <span>This network has no password</span>
                                </label>
                                <div class="settings-update-actions">
                                    <button type="button" class="btn btn-secondary" id="settings-host-wifi-scan">Scan networks</button>
                                    <button type="button" class="btn" id="settings-host-wifi-save">Save network</button>
                                </div>
                                <div id="settings-host-wifi-scan-list" class="settings-host-wifi-scan-list" hidden></div>
                                <p id="settings-host-wifi-result" class="settings-cloud-result hidden" role="status"></p>
                                <p class="hint">Saving a new Wi-Fi network can disconnect this page. Reopen the panel at the Pi’s address on that network. The password is stored on the Pi and is not shown again.</p>
                            </div>
                            <h3 class="settings-subtitle">Panel health</h3>
                            <p class="hint">Live timings from the last dashboard status poll. Use this when the page feels sluggish — offline Yarbo should fail fast; companions stay cache-only.</p>
                            <div class="diagnostics-grid" id="settings-panel-health" aria-live="polite">
                                <div class="stat">
                                    <span class="label">Status total</span>
                                    <span id="panel-health-total" class="value">—</span>
                                </div>
                                <div class="stat">
                                    <span class="label">Client RTT</span>
                                    <span id="panel-health-rtt" class="value">—</span>
                                </div>
                                <div class="stat">
                                    <span class="label">Agent ping</span>
                                    <span id="panel-health-ping" class="value">—</span>
                                </div>
                                <div class="stat">
                                    <span class="label">Telemetry</span>
                                    <span id="panel-health-telemetry" class="value">—</span>
                                </div>
                                <div class="stat">
                                    <span class="label">Companions</span>
                                    <span id="panel-health-extras" class="value">—</span>
                                </div>
                                <div class="stat">
                                    <span class="label">Telemetry cache</span>
                                    <span id="panel-health-cache" class="value">—</span>
                                </div>
                                <div class="stat">
                                    <span class="label">Vestaboard watcher</span>
                                    <span id="panel-health-watcher" class="value">—</span>
                                </div>
                                <div class="stat">
                                    <span class="label">Last stage</span>
                                    <span id="panel-health-stage" class="value">—</span>
                                </div>
                            </div>
                            <h3 class="settings-subtitle">Hue Matter diag</h3>
                            <p class="hint">When Hue stays Unavailable, run this. It prints agent/runtime status, the Pi LAN subnets, Hue Bridge node IPs (if CHIP published any), mDNS/Thread hints, and a short next step. If diag shows two Hue Bridge nodes (one live, one dead), tap <strong>Use live Hue Bridge</strong> — that remaps dead Bridge node ids onto the live node only (no name rematch). If Home already looks wrong (missing plugs, duplicate robots), restore a Home backup first. Do not pair the Bridge again.</p>
                            <div class="settings-update-actions">
                                <button type="button" class="btn btn-secondary" id="settings-hue-diag">Run Hue Matter diag</button>
                                <button type="button" class="btn" id="settings-hue-adopt">Use live Hue Bridge</button>
                            </div>
                            <p id="settings-hue-diag-status" class="hint" role="status"></p>
                            <pre id="settings-hue-diag-log" class="settings-https-log settings-hue-diag-log hidden" aria-live="polite"></pre>
                            <h3 class="settings-subtitle">Panel updates</h3>
                            <p class="hint">Pull the latest code from GitHub. <code>config.php</code> and logins in <code>data/</code> (Powerwall, Lymow, UniFi, Vestaboard) are copied aside and restored after the pull.</p>
                            <p id="settings-update-status" class="hint">Checking for updates…</p>
                            <div id="settings-service-notice" class="settings-cloud-result error hidden" role="status"></div>
                            <div id="settings-update-notes" class="settings-update-notes hidden" aria-live="polite"></div>
                            <p id="settings-update-result" class="settings-cloud-result hidden" role="status"></p>
                            <div class="settings-update-actions">
                                <button type="button" class="btn btn-secondary" id="settings-update-check">Check for updates</button>
                                <button type="button" class="btn btn-secondary" id="settings-update-view-notes">View release notes</button>
                                <button type="button" class="btn" id="settings-update-run" disabled>Update to latest</button>
                                <button type="button" class="btn btn-secondary" id="settings-update-rollback">Restore previous version</button>
                                <button type="button" class="btn btn-secondary" id="settings-panel-restart">Restart panel</button>
                                <button type="button" class="btn btn-secondary" id="settings-pi-reboot">Reboot Pi</button>
                                <button type="button" class="btn" id="settings-https-ensure">Start HTTPS</button>
                            </div>
                            <p class="hint">Restart panel reloads the Pi service (MQTT agent, Matter). It does not reboot the whole Pi. <strong>Reboot Pi</strong> power-cycles the Raspberry Pi (full OS reboot) — wait about a minute, then reload. HTTPS on port <strong>8443</strong> (mic / Announcement Record) starts with the panel and is watched so it comes back if the proxy dies — <strong>Start HTTPS</strong> forces a refresh. Self-signed: accept the Safari warning once. Paper tablets keep using HTTP :8080.</p>
                            <p id="settings-https-status" class="hint" role="status">Checking HTTPS…</p>
                            <pre id="settings-https-log" class="settings-https-log hidden" aria-live="polite"></pre>
                            <h3 class="settings-subtitle">Companion firmware</h3>
                            <p class="hint">First flash is USB. After that, queue a Wi-Fi update for an online tablet. Firmware builds automatically a few minutes after the panel updates, at low priority so the house keeps running — Update will not compile during the download, so wait until the binary is ready. The tablet shows <strong>UPDATING</strong>, stays on Wi-Fi, then reboots. It only tries once per boot; reboot if it stays on the old version. PaperMono beeps and lights green. Update is disabled below 50% unless the tablet is charging.</p>
                            <div id="settings-paper-ota-list" class="papermono-device-list"></div>
                            <p id="settings-paper-ota-result" class="settings-cloud-result hidden" role="status"></p>
                            <div class="settings-update-actions">
                                <button type="button" class="btn" id="settings-paper-ota-all" disabled>Update all online tablets</button>
                            </div>
                            <h3 class="settings-subtitle">Anonymous usage ping</h3>
                            <p class="hint">While this panel is running it sends an anonymous ping: a random install id, panel version, which modules are on, how many PaperMono / Paper Colour tablets are paired, and Linux or Mac. It pings after a version change and about once a day. It does not include your serial, location, names, or secrets. Set <code>YARBO_METRICS=0</code> to turn it off.</p>
                        </section>

                        <p class="hint settings-trusted-note">Use only on a trusted home network.</p>
                    </div>
                    </div>
                </form>
        </div>

        <div id="radio-player-modal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="radio-player-title">
            <button type="button" class="modal-backdrop" data-radio-player-close aria-label="Close Radio Player"></button>
            <div class="modal-panel card radio-player-panel">
                <h2 id="radio-player-title">Radio Player</h2>
                <div id="unifi-speakers" class="unifi-speakers" aria-label="Radio Player controls">
                    <div class="unifi-radio-announce" aria-label="Announcement">
                        <h3 class="settings-subtitle">Announcement</h3>
                        <p class="hint">Hold Record to speak, check the level meter, listen back, then Send to the speakers ticked below. Or choose an audio file.</p>
                        <div class="unifi-radio-rec-meter" aria-hidden="true" title="Microphone level">
                            <div id="unifi-radio-rec-meter-fill" class="unifi-radio-rec-meter-fill"></div>
                        </div>
                        <div class="settings-update-actions unifi-radio-announce-actions">
                            <button type="button" class="btn" id="unifi-radio-rec" aria-pressed="false">Hold to record</button>
                            <button type="button" class="btn btn-secondary" id="unifi-radio-rec-listen" disabled>Listen</button>
                            <button type="button" class="btn btn-secondary" id="unifi-radio-rec-file">Choose file</button>
                            <button type="button" class="btn" id="unifi-radio-rec-send" disabled>Send</button>
                        </div>
                        <input type="file" id="unifi-radio-rec-input" class="hidden" accept="audio/*,.webm,.ogg,.mp3,.m4a,.wav,.aac" aria-label="Choose audio file for announce">
                        <input type="file" id="unifi-radio-rec-capture" class="hidden" accept="audio/*" capture aria-hidden="true" tabindex="-1">
                        <audio id="unifi-radio-rec-audio" class="unifi-radio-rec-audio hidden" controls preload="metadata"></audio>
                        <p id="unifi-radio-rec-status" class="hint" role="status"></p>
                    </div>
                    <div class="unifi-radio-stream">
                        <h3 class="settings-subtitle">Radio</h3>
                        <label class="settings-field">
                            <span class="label">Station</span>
                            <select id="unifi-radio-station" aria-label="Radio station"></select>
                        </label>
                        <div id="unifi-radio-speakers" class="unifi-radio-speakers" role="group" aria-label="Play on"></div>
                        <label class="settings-field unifi-radio-volume-field">
                            <span class="label">Volume <span id="unifi-radio-volume-label">60%</span></span>
                            <input type="range" id="unifi-radio-volume" min="0" max="100" value="60" aria-label="Speaker volume">
                        </label>
                        <div class="settings-update-actions unifi-radio-actions">
                            <button type="button" class="btn" id="unifi-radio-play">Play</button>
                            <button type="button" class="btn btn-secondary" id="unifi-radio-stop">Stop</button>
                        </div>
                        <p id="unifi-radio-status" class="hint" role="status">Idle</p>
                    </div>
                    <div class="unifi-radio-airplay" aria-label="AirPlay">
                        <h3 class="settings-subtitle">AirPlay</h3>
                        <p class="hint">Start to advertise this panel on the LAN. Pick speakers above (Protect readers, HomePods or Round devices), then choose this name. <strong>Music app → AirPlay</strong> works with classic shairport-sync. <strong>Control Center</strong> needs AirPlay 2 (<code>nqptp</code> on the Pi). This panel bridges the audio to the ticked speakers.</p>
                        <div class="settings-update-actions unifi-radio-airplay-actions">
                            <button type="button" class="btn" id="unifi-airplay-start">Start AirPlay</button>
                            <button type="button" class="btn btn-secondary" id="unifi-airplay-stop">Stop AirPlay</button>
                        </div>
                        <p id="unifi-airplay-status" class="hint" role="status">AirPlay off</p>
                    </div>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" data-radio-player-close>Close</button>
                </div>
            </div>
        </div>

        <div id="vestaboard-rotate-modal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="vestaboard-rotate-title">
            <button type="button" class="modal-backdrop" data-vestaboard-rotate-close aria-label="Close rotate settings"></button>
            <div class="modal-panel card vestaboard-rotate-panel">
                <h2 id="vestaboard-rotate-title">Rotate views</h2>
                <p class="hint">Cycle the Note through the ticked views (needs two or more). Pauses while Yarbo or Lymow is out (mowing, heading out, docking) or in error, and stops after 24 hours (back to the idle default).</p>
                <label class="vestaboard-rotate-option">
                    <input type="checkbox" id="vestaboard-rotate-enabled">
                    <span>Rotate views</span>
                </label>
                <fieldset class="vestaboard-rotate-views">
                    <legend class="label">Views</legend>
                    <div class="vestaboard-rotate-views-list">
                        <label class="vestaboard-rotate-option" data-rotate-choice="yarbo">
                            <input type="checkbox" data-rotate-view="yarbo">
                            <span>Yarbo</span>
                        </label>
                        <label class="vestaboard-rotate-option" data-rotate-choice="powerwall">
                            <input type="checkbox" data-rotate-view="powerwall">
                            <span>Powerwall</span>
                        </label>
                        <label class="vestaboard-rotate-option" data-rotate-choice="lymow">
                            <input type="checkbox" data-rotate-view="lymow">
                            <span>Lymow</span>
                        </label>
                        <label class="vestaboard-rotate-option" data-rotate-choice="batteries">
                            <input type="checkbox" data-rotate-view="batteries">
                            <span>ALL</span>
                        </label>
                        <label class="vestaboard-rotate-option" data-rotate-choice="weather">
                            <input type="checkbox" data-rotate-view="weather">
                            <span>Weather</span>
                        </label>
                    </div>
                </fieldset>
                <label class="settings-field">
                    <span class="label">Minutes per view</span>
                    <input type="number" id="vestaboard-rotate-minutes" min="1" max="60" step="1" value="5">
                </label>
                <p id="vestaboard-rotate-hint" class="hint hidden">Tick at least two views to rotate.</p>
                <div class="modal-actions">
                    <button type="button" class="btn" id="vestaboard-rotate-save">Save</button>
                    <button type="button" class="btn btn-secondary" data-vestaboard-rotate-close>Cancel</button>
                </div>
            </div>
        </div>

        <div id="battery-cells-modal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="battery-cells-title">
            <button type="button" class="modal-backdrop" data-battery-cells-close aria-label="Close cell temperatures"></button>
            <div class="modal-panel card battery-cells-panel">
                <h2 id="battery-cells-title">Battery cells</h2>
                <p class="hint" id="battery-cells-summary">Average of the last cell-temperature reading.</p>
                <div id="battery-cells-list" class="battery-cells-list"></div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" data-battery-cells-close>Close</button>
                </div>
            </div>
        </div>

        <div id="unifi-live-modal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="unifi-live-title">
            <button type="button" class="modal-backdrop" data-unifi-live-close aria-label="Close live camera"></button>
            <div class="modal-panel card unifi-live-panel">
                <h2 id="unifi-live-title">Camera</h2>
                <div class="unifi-live-viewport">
                    <img id="unifi-live-img" alt="Live camera">
                </div>
                <p id="unifi-live-error" class="hint hidden"></p>
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" data-unifi-live-close>Close</button>
                </div>
            </div>
        </div>

        <div id="update-confirm-modal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="update-confirm-title">
            <button type="button" class="modal-backdrop" data-update-confirm-close aria-label="Cancel update"></button>
            <div class="modal-panel card update-confirm-panel">
                <h2 id="update-confirm-title">Install panel update?</h2>
                <p id="update-confirm-summary" class="hint"></p>
                <div id="update-confirm-notes" class="update-confirm-notes"></div>
                <p class="hint update-confirm-footnote" id="update-confirm-footnote">The page will reload after the service restarts.</p>
                <div class="modal-actions" id="update-confirm-actions">
                    <button type="button" class="btn" id="update-confirm-run">Update now</button>
                    <button type="button" class="btn btn-secondary" data-update-confirm-close>Cancel</button>
                </div>
            </div>
        </div>

        <div id="sensor-history-modal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="sensor-history-title">
            <button type="button" class="modal-backdrop" data-sensor-history-close aria-label="Close climate history"></button>
            <div class="modal-panel card sensor-history-panel">
                <h2 id="sensor-history-title">Climate history</h2>
                <p class="hint" id="sensor-history-summary">Temperature and humidity sampled every 30 minutes.</p>
                <div class="sensor-history-toolbar">
                    <div class="sensor-history-presets" role="group" aria-label="Date range">
                        <button type="button" class="btn btn-secondary btn-compact" data-sensor-range="1d">24h</button>
                        <button type="button" class="btn btn-secondary btn-compact" data-sensor-range="7d">7d</button>
                        <button type="button" class="btn btn-secondary btn-compact is-active" data-sensor-range="30d">30d</button>
                        <button type="button" class="btn btn-secondary btn-compact" data-sensor-range="90d">90d</button>
                        <button type="button" class="btn btn-secondary btn-compact" data-sensor-range="365d">1y</button>
                    </div>
                    <div class="sensor-history-bucket" role="group" aria-label="Resolution">
                        <button type="button" class="btn btn-secondary btn-compact is-active" data-sensor-bucket="30m">30 min</button>
                        <button type="button" class="btn btn-secondary btn-compact" data-sensor-bucket="1d">Daily</button>
                    </div>
                </div>
                <div class="sensor-history-custom">
                    <label>From <input type="date" id="sensor-history-from"></label>
                    <label>To <input type="date" id="sensor-history-to"></label>
                    <button type="button" class="btn btn-secondary btn-compact" id="sensor-history-apply">Apply</button>
                </div>
                <div class="sensor-history-chart-wrap">
                    <canvas id="sensor-history-chart" aria-label="Climate chart"></canvas>
                </div>
                <p class="hint" id="sensor-history-trends"></p>
                <p class="hint hidden" id="sensor-history-error"></p>
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" data-sensor-history-close>Close</button>
                </div>
            </div>
        </div>

        <section id="toast" class="toast hidden" role="status" title=""></section>
    </main>
    <script
        src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo="
        crossorigin=""
    ></script>
    <script src="/vendor/chart.umd.min.js"></script>
    <script src="/assets/app.js?v=<?= htmlspecialchars($assetVersion, ENT_QUOTES, 'UTF-8') ?>"></script>
</body>
</html>

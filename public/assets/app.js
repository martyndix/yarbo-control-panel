const POLL_INTERVAL_MS = 5000;
const SNAPSHOT_INTERVAL_MS = 2000;
// Keepalives only. One press starts motion on the agent; repeats refresh it when
// a browser connection is free. Live cameras often block HTTP, so repeats are
// best-effort over the picture socket.
const DRIVE_REPEAT_MS = 400;
const LINEAR_SPEED = 0.35;
const ANGULAR_SPEED = 0.55;
const COMMAND_QUIET_MS = 4000;
const HOME_PAPER_MAX = 12;

function isCommandAckError(msg) {
    if (!msg || typeof msg !== 'string') return false;
    return /fail|error|denied|reject|busy|invalid|unable|not allowed/i.test(msg);
}

const els = {
    battery: document.getElementById('battery'),
    robotName: document.getElementById('device-name'),
    vestaboardLiveSwitch: document.getElementById('vestaboard-live-switch'),
    vestaboardOvernightHint: document.getElementById('vestaboard-overnight-hint'),
    state: document.getElementById('state'),
    charging: document.getElementById('charging'),
    heading: document.getElementById('heading'),
    headType: document.getElementById('head-type'),
    errorCode: document.getElementById('error-code'),
    rain: document.getElementById('rain'),
    rainSensor: document.getElementById('rain-sensor'),
    updatedAt: document.getElementById('updated-at'),
    errorBanner: document.getElementById('error-banner'),
    credentialBanner: document.getElementById('credential-banner'),
    toast: document.getElementById('toast'),
    cameraGrid: document.getElementById('camera-grid'),
    cameraNote: document.getElementById('camera-note'),
    cameraAlert: document.getElementById('camera-alert'),
    driveStatus: document.getElementById('drive-status'),
    map: document.getElementById('map'),
    mapStatus: document.getElementById('map-status'),
    mapAreasStatus: document.getElementById('map-areas-status'),
    connectionType: document.getElementById('connection-type'),
    connectionStatus: document.getElementById('connection-status'),
    wifiNetwork: document.getElementById('wifi-network'),
    wifiSignal: document.getElementById('wifi-signal'),
    wifiSecurity: document.getElementById('wifi-security'),
    batteryTemp: document.getElementById('battery-temp'),
    batteryTempStat: document.getElementById('battery-temp-stat'),
    batteryCellsModal: document.getElementById('battery-cells-modal'),
    batteryCellsList: document.getElementById('battery-cells-list'),
    batteryCellsSummary: document.getElementById('battery-cells-summary'),
    sensorHistoryModal: document.getElementById('sensor-history-modal'),
    sensorHistoryTitle: document.getElementById('sensor-history-title'),
    sensorHistorySummary: document.getElementById('sensor-history-summary'),
    sensorHistoryTrends: document.getElementById('sensor-history-trends'),
    sensorHistoryError: document.getElementById('sensor-history-error'),
    sensorHistoryChart: document.getElementById('sensor-history-chart'),
    sensorHistoryFrom: document.getElementById('sensor-history-from'),
    sensorHistoryTo: document.getElementById('sensor-history-to'),
    sensorHistoryApply: document.getElementById('sensor-history-apply'),
    wirelessCharge: document.getElementById('wireless-charge'),
    rtkStatus: document.getElementById('rtk-status'),
    rtcmAge: document.getElementById('rtcm-age'),
    routePriority: document.getElementById('route-priority'),
    netModuleStatus: document.getElementById('net-module-status'),
    planStartPercent: document.getElementById('plan-start-percent'),
    planStartPercentLabel: document.getElementById('plan-start-percent-label'),
    plansLoad: document.getElementById('plans-load'),
    plansStatus: document.getElementById('plans-status'),
    plansActivityBadge: document.getElementById('plans-activity-badge'),
    plansActivityTitle: document.getElementById('plans-activity-title'),
    plansActivityProgress: document.getElementById('plans-activity-progress'),
    plansActivityPct: document.getElementById('plans-activity-pct'),
    plansActivityBarWrap: document.getElementById('plans-activity-bar-wrap'),
    plansActivityBar: document.getElementById('plans-activity-bar'),
    plansActivityDetail: document.getElementById('plans-activity-detail'),
    plansNote: document.getElementById('plans-note'),
    plansList: document.getElementById('plans-list'),
    waypointIndex: document.getElementById('waypoint-index'),
    waypointName: document.getElementById('waypoint-name'),
    waypointSaveForm: document.getElementById('waypoint-save-form'),
    waypointSave: document.getElementById('waypoint-save'),
    waypointsList: document.getElementById('waypoints-list'),
    waypointsNote: document.getElementById('waypoints-note'),
    settingsOpen: document.getElementById('settings-open'),
    settingsUpdateBadge: document.getElementById('settings-update-badge'),
    mailOpen: document.getElementById('mail-open'),
    mailOpenWrap: document.getElementById('mail-open-wrap'),
    mailUnreadBadge: document.getElementById('mail-unread-badge'),
    radioOpen: document.getElementById('radio-open'),
    radioOpenWrap: document.getElementById('radio-open-wrap'),
    radioPlayingBadge: document.getElementById('radio-playing-badge'),
    radioPlayerModal: document.getElementById('radio-player-modal'),
    mailPage: document.getElementById('mail-page'),
    homeAutomationsPage: document.getElementById('home-automations-page'),
    homeAutomationsOpen: document.getElementById('home-automations-open'),
    settingsModal: document.getElementById('settings-page'),
    settingsForm: document.getElementById('settings-form'),
    settingsHost: document.getElementById('settings-host'),
    settingsSerial: document.getElementById('settings-serial'),
    settingsRobotName: document.getElementById('settings-robot-name'),
    settingsHouseName: document.getElementById('settings-house-name'),
    settingsConnectionResult: document.getElementById('settings-connection-result'),
    settingsConnectionTest: document.getElementById('settings-connection-test'),
    settingsCloudEnabled: document.getElementById('settings-cloud-enabled'),
    settingsCloudEmail: document.getElementById('settings-cloud-email'),
    settingsCloudPassword: document.getElementById('settings-cloud-password'),
    settingsDataSource: document.getElementById('settings-data-source'),
    settingsCloudStatus: document.getElementById('settings-cloud-status'),
    settingsCloudResult: document.getElementById('settings-cloud-result'),
    settingsCloudTest: document.getElementById('settings-cloud-test'),
    settingsVestaboardEnabled: document.getElementById('settings-vestaboard-enabled'),
    settingsVestaboardFields: document.getElementById('settings-vestaboard-fields'),
    settingsVestaboardLocalFields: document.getElementById('settings-vestaboard-local-fields'),
    settingsVestaboardCloudFields: document.getElementById('settings-vestaboard-cloud-fields'),
    settingsVestaboardHost: document.getElementById('settings-vestaboard-host'),
    settingsVestaboardKey: document.getElementById('settings-vestaboard-key'),
    settingsVestaboardCloudToken: document.getElementById('settings-vestaboard-cloud-token'),
    settingsVestaboardSample: document.getElementById('settings-vestaboard-sample'),
    settingsVestaboardPreview: document.getElementById('settings-vestaboard-preview'),
    settingsVestaboardPreviewCaption: document.getElementById('settings-vestaboard-preview-caption'),
    settingsVestaboardResult: document.getElementById('settings-vestaboard-result'),
    settingsVestaboardTest: document.getElementById('settings-vestaboard-test'),
    settingsVestaboardSend: document.getElementById('settings-vestaboard-send'),
    settingsVestaboardQuiet: document.getElementById('settings-vestaboard-quiet'),
    settingsVestaboardQuietFields: document.getElementById('settings-vestaboard-quiet-fields'),
    settingsVestaboardQuietStart: document.getElementById('settings-vestaboard-quiet-start'),
    settingsVestaboardQuietEnd: document.getElementById('settings-vestaboard-quiet-end'),
    settingsVestaboardQuietBoard: document.getElementById('settings-vestaboard-quiet-board'),
    settingsVestaboardQuietPalette: document.getElementById('settings-vestaboard-quiet-palette'),
    settingsVestaboardNight: document.getElementById('settings-vestaboard-night'),
    settingsVestaboardNightWrap: document.getElementById('settings-vestaboard-night-wrap'),
    settingsVestaboardNightFields: document.getElementById('settings-vestaboard-night-fields'),
    settingsVestaboardNightStart: document.getElementById('settings-vestaboard-night-start'),
    settingsVestaboardNightEnd: document.getElementById('settings-vestaboard-night-end'),
    settingsVestaboardNightBoard: document.getElementById('settings-vestaboard-night-board'),
    settingsVestaboardNightPalette: document.getElementById('settings-vestaboard-night-palette'),
    settingsVestaboardNightUnavailable: document.getElementById('settings-vestaboard-night-unavailable'),
    settingsVestaboardNightWatchCount: document.getElementById('settings-vestaboard-night-watch-count'),
    settingsVestaboardNightSimulate: document.getElementById('settings-vestaboard-night-simulate'),
    settingsVestaboardNightEditHint: document.getElementById('settings-vestaboard-night-edit-hint'),
    settingsVestaboardSmart: document.getElementById('settings-vestaboard-smart'),
    settingsVestaboardSmartHint: document.getElementById('settings-vestaboard-smart-hint'),
    settingsVestaboardIdle: document.getElementById('settings-vestaboard-idle'),
    settingsVestaboardUnit: document.getElementById('settings-vestaboard-unit'),
    settingsRainSensitivity: document.getElementById('settings-rain-sensitivity'),
    settingsYarboDockLights: document.getElementById('settings-yarbo-dock-lights'),
    vestaboardCard: document.getElementById('vestaboard-card'),
    homeDoorsCard: document.getElementById('home-doors-card'),
    vestaboardBoard: document.getElementById('vestaboard-board'),
    vestaboardUpdatedAt: document.getElementById('vestaboard-updated-at'),
    vestaboardUpdatedDetail: document.getElementById('vestaboard-updated-detail'),
    vestaboardResume: document.getElementById('vestaboard-resume'),
    vestaboardRotateOpen: document.getElementById('vestaboard-rotate-open'),
    vestaboardRotateModal: document.getElementById('vestaboard-rotate-modal'),
    vestaboardRotateEnabled: document.getElementById('vestaboard-rotate-enabled'),
    vestaboardRotateMinutes: document.getElementById('vestaboard-rotate-minutes'),
    vestaboardRotateHint: document.getElementById('vestaboard-rotate-hint'),
    vestaboardRotateSave: document.getElementById('vestaboard-rotate-save'),
    moduleSwitcher: document.getElementById('module-switcher'),
    settingsModuleYarbo: document.getElementById('settings-module-yarbo'),
    settingsModulePowerwall: document.getElementById('settings-module-powerwall'),
    settingsModuleLymow: document.getElementById('settings-module-lymow'),
    settingsModuleHome: document.getElementById('settings-module-home'),
    settingsModuleUnifi: document.getElementById('settings-module-unifi'),
    settingsUnifiHost: document.getElementById('settings-unifi-host'),
    settingsUnifiVerifyTls: document.getElementById('settings-unifi-verify-tls'),
    settingsUnifiProtectKey: document.getElementById('settings-unifi-protect-key'),
    settingsUnifiProtectUser: document.getElementById('settings-unifi-protect-user'),
    settingsUnifiProtectPassword: document.getElementById('settings-unifi-protect-password'),
    settingsUnifiAccessToken: document.getElementById('settings-unifi-access-token'),
    settingsUnifiAccessStandalone: document.getElementById('settings-unifi-access-standalone'),
    settingsUnifiResult: document.getElementById('settings-unifi-result'),
    settingsUnifiTest: document.getElementById('settings-unifi-test'),
    settingsUnifiDevices: document.getElementById('settings-unifi-devices'),
    settingsUnifiDoorsTile: document.getElementById('settings-unifi-doors-tile'),
    settingsUnifiDoorsTileSensors: document.getElementById('settings-unifi-doors-tile-sensors'),
    settingsUnifiSpeakersEnabled: document.getElementById('settings-unifi-speakers-enabled'),
    settingsUnifiAirplayName: document.getElementById('settings-unifi-airplay-name'),
    settingsUnifiAirplaySave: document.getElementById('settings-unifi-airplay-save'),
    settingsUnifiAirplayResult: document.getElementById('settings-unifi-airplay-result'),
    settingsUnifiHomepodScan: document.getElementById('settings-unifi-homepod-scan'),
    settingsUnifiHomepodList: document.getElementById('settings-unifi-homepod-list'),
    settingsUnifiHomepodPair: document.getElementById('settings-unifi-homepod-pair'),
    settingsUnifiHomepodPin: document.getElementById('settings-unifi-homepod-pin'),
    settingsUnifiHomepodPairFinish: document.getElementById('settings-unifi-homepod-pair-finish'),
    settingsUnifiHomepodPairSkip: document.getElementById('settings-unifi-homepod-pair-skip'),
    settingsUnifiHomepodPairCancel: document.getElementById('settings-unifi-homepod-pair-cancel'),
    settingsUnifiHomepodResult: document.getElementById('settings-unifi-homepod-result'),
    settingsUnifiStationsList: document.getElementById('settings-unifi-stations-list'),
    settingsUnifiStationAdd: document.getElementById('settings-unifi-station-add'),
    settingsUnifiStationsSave: document.getElementById('settings-unifi-stations-save'),
    settingsUnifiStationsRestore: document.getElementById('settings-unifi-stations-restore'),
    settingsUnifiStationsResult: document.getElementById('settings-unifi-stations-result'),
    unifiSpeakers: document.getElementById('unifi-speakers'),
    unifiRadioStation: document.getElementById('unifi-radio-station'),
    unifiRadioSpeakers: document.getElementById('unifi-radio-speakers'),
    unifiRadioVolume: document.getElementById('unifi-radio-volume'),
    unifiRadioVolumeLabel: document.getElementById('unifi-radio-volume-label'),
    unifiRadioPlay: document.getElementById('unifi-radio-play'),
    unifiRadioStop: document.getElementById('unifi-radio-stop'),
    unifiRadioStatus: document.getElementById('unifi-radio-status'),
    unifiAirplayStart: document.getElementById('unifi-airplay-start'),
    unifiAirplayStop: document.getElementById('unifi-airplay-stop'),
    unifiAirplayStatus: document.getElementById('unifi-airplay-status'),
    unifiRadioRec: document.getElementById('unifi-radio-rec'),
    unifiRadioRecMeterFill: document.getElementById('unifi-radio-rec-meter-fill'),
    unifiRadioRecFile: document.getElementById('unifi-radio-rec-file'),
    unifiRadioRecInput: document.getElementById('unifi-radio-rec-input'),
    unifiRadioRecCapture: document.getElementById('unifi-radio-rec-capture'),
    unifiRadioRecListen: document.getElementById('unifi-radio-rec-listen'),
    unifiRadioRecSend: document.getElementById('unifi-radio-rec-send'),
    unifiRadioRecAudio: document.getElementById('unifi-radio-rec-audio'),
    unifiRadioRecStatus: document.getElementById('unifi-radio-rec-status'),
    unifiLiveModal: document.getElementById('unifi-live-modal'),
    unifiLiveTitle: document.getElementById('unifi-live-title'),
    unifiLiveImg: document.getElementById('unifi-live-img'),
    unifiLiveError: document.getElementById('unifi-live-error'),
    settingsVestaboardLive: document.getElementById('settings-vestaboard-live'),
    settingsPowerwallRegion: document.getElementById('settings-powerwall-region'),
    settingsPowerwallPublicUrl: document.getElementById('settings-powerwall-public-url'),
    settingsPowerwallClientId: document.getElementById('settings-powerwall-client-id'),
    settingsPowerwallClientSecret: document.getElementById('settings-powerwall-client-secret'),
    settingsPowerwallRefresh: document.getElementById('settings-powerwall-refresh'),
    settingsPowerwallSite: document.getElementById('settings-powerwall-site'),
    settingsPowerwallHost: document.getElementById('settings-powerwall-host'),
    settingsPowerwallEmail: document.getElementById('settings-powerwall-email'),
    settingsPowerwallPassword: document.getElementById('settings-powerwall-password'),
    settingsPowerwallResult: document.getElementById('settings-powerwall-result'),
    settingsPowerwallKeys: document.getElementById('settings-powerwall-keys'),
    settingsPowerwallOauth: document.getElementById('settings-powerwall-oauth'),
    settingsPowerwallTest: document.getElementById('settings-powerwall-test'),
    settingsLymowHost: document.getElementById('settings-lymow-host'),
    settingsLymowName: document.getElementById('settings-lymow-name'),
    settingsLymowEmail: document.getElementById('settings-lymow-email'),
    settingsLymowPassword: document.getElementById('settings-lymow-password'),
    settingsLymowRegion: document.getElementById('settings-lymow-region'),
    settingsLymowLogin: document.getElementById('settings-lymow-login'),
    settingsLymowApple: document.getElementById('settings-lymow-apple'),
    settingsLymowOauthCode: document.getElementById('settings-lymow-oauth-code'),
    settingsLymowOauthLogin: document.getElementById('settings-lymow-oauth-login'),
    settingsLymowResult: document.getElementById('settings-lymow-result'),
    powerwallLoad: document.getElementById('powerwall-load'),
    powerwallSolar: document.getElementById('powerwall-solar'),
    powerwallBattery: document.getElementById('powerwall-battery'),
    powerwallGrid: document.getElementById('powerwall-grid'),
    powerwallSource: document.getElementById('powerwall-source'),
    powerwallUpdated: document.getElementById('powerwall-updated'),
    powerwallError: document.getElementById('powerwall-error'),
    lymowBattery: document.getElementById('lymow-battery'),
    lymowDeviceName: document.getElementById('lymow-device-name'),
    lymowState: document.getElementById('lymow-state'),
    lymowProgress: document.getElementById('lymow-progress'),
    lymowCharging: document.getElementById('lymow-charging'),
    lymowCam: document.getElementById('lymow-cam'),
    lymowStream: document.getElementById('lymow-stream'),
    lymowStreamError: document.getElementById('lymow-stream-error'),
    lymowZonesList: document.getElementById('lymow-zones-list'),
    lymowZonesHint: document.getElementById('lymow-zones-hint'),
    lymowZonesAll: document.getElementById('lymow-zones-all'),
    lymowZonesNone: document.getElementById('lymow-zones-none'),
    lymowZonesRefresh: document.getElementById('lymow-zones-refresh'),
    lymowCmdStart: document.getElementById('lymow-cmd-start'),
    lymowCmdStatus: document.getElementById('lymow-cmd-status'),
    settingsError: document.getElementById('settings-error'),
    settingsSave: document.getElementById('settings-save'),
    settingsUpdateStatus: document.getElementById('settings-update-status'),
    settingsServiceNotice: document.getElementById('settings-service-notice'),
    settingsUpdateNotes: document.getElementById('settings-update-notes'),
    settingsUpdateResult: document.getElementById('settings-update-result'),
    settingsUpdateCheck: document.getElementById('settings-update-check'),
    settingsUpdateViewNotes: document.getElementById('settings-update-view-notes'),
    settingsUpdateRun: document.getElementById('settings-update-run'),
    settingsUpdateRollback: document.getElementById('settings-update-rollback'),
    settingsPanelRestart: document.getElementById('settings-panel-restart'),
    settingsPiReboot: document.getElementById('settings-pi-reboot'),
    panelHealthTotal: document.getElementById('panel-health-total'),
    panelHealthRtt: document.getElementById('panel-health-rtt'),
    panelHealthPing: document.getElementById('panel-health-ping'),
    panelHealthTelemetry: document.getElementById('panel-health-telemetry'),
    panelHealthExtras: document.getElementById('panel-health-extras'),
    panelHealthCache: document.getElementById('panel-health-cache'),
    panelHealthWatcher: document.getElementById('panel-health-watcher'),
    panelHealthStage: document.getElementById('panel-health-stage'),
    hostResourcesCpu: document.getElementById('host-resources-cpu'),
    hostResourcesRam: document.getElementById('host-resources-ram'),
    hostResourcesSpare: document.getElementById('host-resources-spare'),
    hostResourcesDetail: document.getElementById('host-resources-detail'),
    settingsHostResources: document.getElementById('settings-host-resources'),
    settingsHttpsEnsure: document.getElementById('settings-https-ensure'),
    settingsHttpsStatus: document.getElementById('settings-https-status'),
    settingsHttpsLog: document.getElementById('settings-https-log'),
    settingsUpdateSection: document.getElementById('settings-update-section'),
    settingsUpdateCallout: document.getElementById('settings-update-callout'),
    settingsUpdateCalloutText: document.getElementById('settings-update-callout-text'),
    settingsPanelVisibility: document.getElementById('settings-panel-visibility'),
    updateConfirmModal: document.getElementById('update-confirm-modal'),
    updateConfirmTitle: document.getElementById('update-confirm-title'),
    updateConfirmSummary: document.getElementById('update-confirm-summary'),
    updateConfirmNotes: document.getElementById('update-confirm-notes'),
    updateConfirmFootnote: document.getElementById('update-confirm-footnote'),
    updateConfirmActions: document.getElementById('update-confirm-actions'),
    updateConfirmRun: document.getElementById('update-confirm-run'),
    mapInspector: document.getElementById('map-inspector'),
    mapZoneList: document.getElementById('map-zone-list'),
    mapEditToggle: document.getElementById('map-edit-toggle'),
    mapExport: document.getElementById('map-export'),
    mapExportDraft: document.getElementById('map-export-draft'),
    mapSaveRobot: document.getElementById('map-save-robot'),
    mapLoadAreas: document.getElementById('map-load-areas'),
    mapListenStatus: document.getElementById('map-listen-status'),
    mapLoadBackups: document.getElementById('map-load-backups'),
    mapLoading: document.getElementById('map-loading'),
    mapLoadingText: document.getElementById('map-loading-text'),
    mapEditTip: document.getElementById('map-edit-tip'),
    mapFullscreen: document.getElementById('map-fullscreen'),
    mapCard: document.querySelector('.map-card'),
    panelSections: document.getElementById('panel-sections'),
    controlController: document.getElementById('control-controller'),
    controlLights: document.getElementById('control-lights'),
    controlLightsIcon: document.getElementById('control-lights-icon'),
    controlLightsLabel: document.getElementById('control-lights-label'),
    controlPauseResume: document.getElementById('control-pause-resume'),
    controlPauseResumeIcon: document.getElementById('control-pause-resume-icon'),
    controlPauseResumeLabel: document.getElementById('control-pause-resume-label'),
    driveControllerNote: document.getElementById('drive-controller-note'),
    driveBlockBanner: document.getElementById('drive-block-banner'),
    settingsResetLayout: document.getElementById('settings-reset-layout'),
    papermonoPort: document.getElementById('papermono-port'),
    papermonoSsid: document.getElementById('papermono-ssid'),
    papermonoWifiPassword: document.getElementById('papermono-wifi-password'),
    papermonoPanelUrl: document.getElementById('papermono-panel-url'),
    papermonoRemoteEnabled: document.getElementById('papermono-remote-enabled'),
    papermonoRemoteUrl: document.getElementById('papermono-remote-url'),
    papermonoRemoteStatus: document.getElementById('papermono-remote-status'),
    papermonoRemoteAuthWrap: document.getElementById('papermono-remote-auth-wrap'),
    papermonoRemoteAuth: document.getElementById('papermono-remote-auth'),
    papermonoRemoteFunnelUrlWrap: document.getElementById('papermono-remote-funnel-url-wrap'),
    papermonoRemoteFunnelUrl: document.getElementById('papermono-remote-funnel-url'),
    papermonoRemoteFunnelHelp: document.getElementById('papermono-remote-funnel-help'),
    papermonoRemoteResult: document.getElementById('papermono-remote-result'),
    papermonoRemoteSave: document.getElementById('papermono-remote-save'),
    papermonoRemoteInstall: document.getElementById('papermono-remote-install'),
    papermonoRemoteLogin: document.getElementById('papermono-remote-login'),
    papermonoRemoteFunnel: document.getElementById('papermono-remote-funnel'),
    papermonoName: document.getElementById('papermono-name'),
    papermonoLogo: document.getElementById('papermono-logo'),
    papermonoLogoThumb: document.getElementById('papermono-logo-thumb'),
    papermonoLogoClear: document.getElementById('papermono-logo-clear'),
    papermonoLogoResult: document.getElementById('papermono-logo-result'),
    papermonoLockScreen: document.getElementById('papermono-lock-screen'),
    papermonoVestaboardViewer: document.getElementById('papermono-vestaboard-viewer'),
    papermonoTimezone: document.getElementById('papermono-timezone'),
    papermonoLockAfter: document.getElementById('papermono-lock-after'),
    papermonoLightOff: document.getElementById('papermono-light-off'),
    papermonoBrightness: document.getElementById('papermono-brightness'),
    papermonoAlertMessage: document.getElementById('papermono-alert-message'),
    papermonoAlertMessageColor: document.getElementById('papermono-alert-message-color'),
    papermonoAlertMessageFlash: document.getElementById('papermono-alert-message-flash'),
    papermonoAlertYarbo: document.getElementById('papermono-alert-yarbo'),
    papermonoAlertYarboColor: document.getElementById('papermono-alert-yarbo-color'),
    papermonoAlertYarboFlash: document.getElementById('papermono-alert-yarbo-flash'),
    papermonoAlertLymow: document.getElementById('papermono-alert-lymow'),
    papermonoAlertLymowColor: document.getElementById('papermono-alert-lymow-color'),
    papermonoAlertLymowFlash: document.getElementById('papermono-alert-lymow-flash'),
    papermonoAlertPowerwall: document.getElementById('papermono-alert-powerwall'),
    papermonoAlertPowerwallColor: document.getElementById('papermono-alert-powerwall-color'),
    papermonoAlertPowerwallFlash: document.getElementById('papermono-alert-powerwall-flash'),
    papermonoAlertNightOpen: document.getElementById('papermono-alert-night-open'),
    papermonoAlertNightOpenColor: document.getElementById('papermono-alert-night-open-color'),
    papermonoAlertNightOpenFlash: document.getElementById('papermono-alert-night-open-flash'),
    papermonoPrefsSave: document.getElementById('papermono-prefs-save'),
    papermonoPrefsResult: document.getElementById('papermono-prefs-result'),
    papermonoResult: document.getElementById('papermono-result'),
    papermonoFwStatus: document.getElementById('papermono-fw-status'),
    papermonoDevices: document.getElementById('papermono-devices'),
    settingsPaperOtaList: document.getElementById('settings-paper-ota-list'),
    settingsPaperOtaAll: document.getElementById('settings-paper-ota-all'),
    settingsPaperOtaResult: document.getElementById('settings-paper-ota-result'),
    papermonoPortsRefresh: document.getElementById('papermono-ports-refresh'),
    papermonoInstallTools: document.getElementById('papermono-install-tools'),
    papermonoBuild: document.getElementById('papermono-build'),
    papermonoFlash: document.getElementById('papermono-flash'),
    papermonoConfig: document.getElementById('papermono-config'),
    papermonoSetupKit: document.getElementById('papermono-setup-kit'),
    headControlsCard: document.getElementById('head-controls-card'),
    headMowerControls: document.getElementById('head-mower-controls'),
    headSnowControls: document.getElementById('head-snow-controls'),
    mowerBladeHeight: document.getElementById('mower-blade-height'),
    mowerBladeHeightLabel: document.getElementById('mower-blade-height-label'),
    mowerBladeSpeed: document.getElementById('mower-blade-speed'),
    mowerBladeSpeedLabel: document.getElementById('mower-blade-speed-label'),
    snowChuteAngle: document.getElementById('snow-chute-angle'),
    snowChuteAngleLabel: document.getElementById('snow-chute-angle-label'),
};

const DRIVE_VECTORS = {
    forward: { linear: LINEAR_SPEED, angular: 0 },
    backward: { linear: -LINEAR_SPEED, angular: 0 },
    left: { linear: 0, angular: -ANGULAR_SPEED },
    right: { linear: 0, angular: ANGULAR_SPEED },
    stop: { linear: 0, angular: 0 },
};

const MAP_CACHE_KEY = 'yarbo_map_cache';
const MAP_VIEW_KEY = 'yarbo_map_view';
const MAP_CENTER_ZOOM = 20;
const PLAN_CACHE_KEY = 'yarbo_plans_cache';
const PLAN_CACHE_TTL_MS = 24 * 60 * 60 * 1000;
const PANEL_ORDER_KEY = 'yarbo_panel_order';
const PANEL_HIDDEN_KEY = 'yarbo_panel_hidden';
const THEME_KEY = 'yarbo_theme';
const ACTIVE_MODULE_KEY = 'yarbo_active_module';
let activeModuleId = 'yarbo';
let yarboDeviceName = '';
let lymowPageName = '';
/** @type {Array<{hash_id: string, name: string, enabled?: boolean, area_m2?: number}>} */
let lymowZones = [];
/** @type {Set<string>} */
let lymowZonesSelected = new Set();
let lymowZonesBusy = false;
const LIGHTS_ON_KEY = 'yarbo_lights_on';
const CONTROLLER_HOLD_KEY = 'yarbo_hold_controller';
const DEFAULT_PANEL_ORDER = ['status', 'vestaboard', 'diagnostics', 'map', 'cameras', 'drive', 'plans', 'waypoints', 'head', 'powerwall', 'lymow'];
const PANEL_LABELS = {
    status: 'Status',
    vestaboard: 'Vestaboard Note',
    diagnostics: 'Diagnostics',
    map: 'Location map',
    cameras: 'Cameras',
    drive: 'Manual drive',
    plans: 'Work plans',
    waypoints: 'Waypoints',
    head: 'Head controls',
    powerwall: 'Powerwall',
    lymow: 'Lymow',
};

const ZONE_COLORS = {
    clean: { color: '#67b3ff', fill: '#67b3ff' },
    path: { color: '#9b7dff', fill: '#9b7dff' },
    forbidden: { color: '#ff6b6b', fill: '#ff6b6b' },
    no_vision: { color: '#ffb347', fill: '#ffb347' },
    sidewalk: { color: '#c9a86c', fill: '#c9a86c' },
    obstacle: { color: '#ff8c69', fill: '#ff8c69' },
    recharge: { color: '#7ddea0', fill: '#7ddea0' },
    charging: { color: '#7ddea0', fill: '#7ddea0' },
    default: { color: '#67b3ff', fill: '#67b3ff' },
};

const ZONE_TYPE_LABELS = {
    clean: 'area',
    path: 'path',
    forbidden: 'no-go',
    no_vision: 'no-vision',
    sidewalk: 'sidewalk',
    obstacle: 'obstacle',
    recharge: 'dock',
    charging: 'dock',
};

let driveInterval = null;
let driveActive = false;
let drivePointerId = null;
let drivePointerType = '';
let driveDirection = '';
let driveBlindSince = 0;
let driveInFlight = false;
let driveReleaseGen = 0;
let driveMouseButtons = 0;
let driveReleaseTimer = null;
let drivePressAt = 0;
/** @type {{ linear: number, angular: number, enterManual: boolean, meta?: object }|null} */
let pendingDrive = null;
let manualModeEntered = false;

let toastTimer = null;
let polling = false;
let hasStatusSnapshot = false;
let lastStatusClientRttMs = null;
let commandQuietUntil = 0;
let settingsModalOpen = false;
let mailPageOpen = false;
let statusAbort = null;
let cameras = [];
let cameraMode = 'stream';
let snapshotTimer = null;
let streamsAvailable = false;
let map = null;
let mapLayers = { street: null, satellite: null };
let currentMapLayer = 'street';
let robotMarker = null;
let headingLine = null;
let mowTrailLine = null;
let mapHasCentered = false;
let mapFullscreen = false;
let vestaboardSyncAt = 0;
let vestaboardSyncInFlight = false;
let lastVestaboardRotate = { rotate_enabled: false, rotate_views: ['yarbo'], rotate_minutes: 5, rotating: false };
let currentHeadType = null;
let defaultDataSource = 'cloud';
let areasLayer = null;
let loadedPlans = [];
let lastStatusData = null;
let lastHub = null;
let powerwallPasswordSet = false;
let lastRobotFix = null;
let mapZoneLayers = [];
let loadedMapFeatures = [];
let loadedMapMeta = null;
let draftLayer = null;
let drawControl = null;
let mapEditMode = false;
let mapViewSaveTimer = null;
let mapLoadingTimer = null;
let mapLoadingStartedAt = 0;
let mapBackupCompatible = false;
let lightsOn = false;
let lightsRequest = 0;
let controllerRequest = 0;
let holdController = false;
let controllerOffUntil = 0;
let controlAwake = false;
let onChargePad = false;
let driveBlockedReason = null;
let draggedPanelId = null;
let themeMediaQuery = null;
let lastUpdateStatus = null;
let updateConfirmResolver = null;

const SETTINGS_PANES = ['connection', 'modules', 'yarbo', 'lymow', 'powerwall', 'home', 'unifi', 'vestaboard', 'papermono', 'appearance', 'updates'];

function syncBodyModalClass() {
    const open = [
        els.batteryCellsModal,
        els.sensorHistoryModal,
        els.updateConfirmModal,
        els.vestaboardRotateModal,
        els.unifiLiveModal,
        els.radioPlayerModal,
    ].some((modal) => modal && !modal.classList.contains('hidden'));
    document.body.classList.toggle('modal-open', open);
}

function resolveTheme(mode) {
    if (mode === 'light' || mode === 'dark') return mode;
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

function applyTheme(mode) {
    document.documentElement.setAttribute('data-theme', resolveTheme(mode));
}

function loadThemePreference() {
    try {
        return localStorage.getItem(THEME_KEY) || 'auto';
    } catch {
        return 'auto';
    }
}

function saveThemePreference(mode) {
    try {
        localStorage.setItem(THEME_KEY, mode);
    } catch {
        // ignore
    }
    applyTheme(mode);
}

function initTheme() {
    const mode = loadThemePreference();
    applyTheme(mode);
    document.querySelectorAll('input[name="panel_theme"]').forEach((radio) => {
        radio.checked = radio.value === mode;
        radio.addEventListener('change', () => {
            if (radio.checked) saveThemePreference(radio.value);
        });
    });
    themeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
    if (themeMediaQuery.addEventListener) {
        themeMediaQuery.addEventListener('change', () => {
            if (loadThemePreference() === 'auto') applyTheme('auto');
        });
    }
}

function getPanelSections() {
    return Array.from(document.querySelectorAll('#panel-sections .panel-section'));
}

function loadPanelOrder() {
    try {
        const raw = localStorage.getItem(PANEL_ORDER_KEY);
        if (!raw) return null;
        const order = JSON.parse(raw);
        return Array.isArray(order) ? order : null;
    } catch {
        return null;
    }
}

function savePanelOrder() {
    const order = getPanelSections().map((section) => section.dataset.panelId).filter(Boolean);
    try {
        localStorage.setItem(PANEL_ORDER_KEY, JSON.stringify(order));
    } catch {
        // ignore
    }
}

function applyPanelOrder(order) {
    const container = els.panelSections;
    if (!container || !Array.isArray(order)) return;

    const sections = new Map(
        getPanelSections().map((section) => [section.dataset.panelId, section]),
    );

    order.forEach((id) => {
        const section = sections.get(id);
        if (section) container.appendChild(section);
    });

    getPanelSections().forEach((section) => {
        const id = section.dataset.panelId;
        if (id && !order.includes(id) && id !== 'home-doors') {
            container.appendChild(section);
        }
    });
    pinHomeDoorsAfterVestaboard();
}

function pinHomeDoorsAfterVestaboard() {
    const vb = els.vestaboardCard || document.getElementById('vestaboard-card');
    const doors = els.homeDoorsCard || document.getElementById('home-doors-card');
    if (!doors) return;
    if (vb) vb.after(doors);
    else if (doors.parentElement) doors.parentElement.insertBefore(doors, doors.parentElement.firstChild);
}

function resetPanelOrder() {
    try {
        localStorage.removeItem(PANEL_ORDER_KEY);
        localStorage.removeItem(PANEL_HIDDEN_KEY);
    } catch {
        // ignore
    }
    const order = DEFAULT_PANEL_ORDER.filter((id) => document.querySelector(`[data-panel-id="${id}"]`));
    applyPanelOrder(order);
    savePanelOrder();
    applyPanelVisibility([]);
    syncPanelVisibilityCheckboxes([]);
}

function loadHiddenPanels() {
    try {
        const raw = localStorage.getItem(PANEL_HIDDEN_KEY);
        if (!raw) return [];
        const hidden = JSON.parse(raw);
        return Array.isArray(hidden) ? hidden.filter((id) => typeof id === 'string') : [];
    } catch {
        return [];
    }
}

function saveHiddenPanels(hidden) {
    try {
        localStorage.setItem(PANEL_HIDDEN_KEY, JSON.stringify(hidden));
    } catch {
        // ignore
    }
}

function applyPanelVisibility(hidden) {
    const hiddenSet = new Set(hidden);
    getPanelSections().forEach((section) => {
        const id = section.dataset.panelId;
        if (!id) return;
        section.classList.toggle('panel-section--user-hidden', hiddenSet.has(id));
    });
}

function syncPanelVisibilityCheckboxes(hidden) {
    const hiddenSet = new Set(hidden);
    els.settingsPanelVisibility?.querySelectorAll('input[data-panel-visible]').forEach((input) => {
        const id = input.dataset.panelVisible;
        if (!id) return;
        input.checked = !hiddenSet.has(id);
    });
}

function initPanelVisibility() {
    const hidden = loadHiddenPanels();
    applyPanelVisibility(hidden);
    syncPanelVisibilityCheckboxes(hidden);

    els.settingsPanelVisibility?.querySelectorAll('input[data-panel-visible]').forEach((input) => {
        input.addEventListener('change', () => {
            const id = input.dataset.panelVisible;
            if (!id) return;
            const nextHidden = loadHiddenPanels().filter((panelId) => panelId !== id);
            if (!input.checked) {
                nextHidden.push(id);
            }
            saveHiddenPanels(nextHidden);
            applyPanelVisibility(nextHidden);
        });
    });
}

function initPanelDragDrop() {
    const container = els.panelSections;
    if (!container) return;

    const saved = loadPanelOrder();
    if (saved) {
        const order = saved.filter((id) => document.querySelector(`[data-panel-id="${id}"]`));
        if (!order.includes('vestaboard') && document.querySelector('[data-panel-id="vestaboard"]')) {
            const afterStatus = order.indexOf('status');
            order.splice(afterStatus >= 0 ? afterStatus + 1 : 0, 0, 'vestaboard');
        }
        applyPanelOrder(order);
    }

    container.querySelectorAll('.section-drag-handle').forEach((handle) => {
        handle.addEventListener('dragstart', (event) => {
            const section = handle.closest('.panel-section');
            if (!section) return;
            draggedPanelId = section.dataset.panelId || null;
            section.classList.add('panel-section--dragging');
            event.dataTransfer?.setData('text/plain', draggedPanelId || '');
            if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
        });

        handle.addEventListener('dragend', () => {
            getPanelSections().forEach((section) => {
                section.classList.remove('panel-section--dragging', 'panel-section--drop-target');
            });
            draggedPanelId = null;
            savePanelOrder();
        });
    });

    getPanelSections().forEach((section) => {
        section.addEventListener('dragover', (event) => {
            event.preventDefault();
            if (!draggedPanelId || section.dataset.panelId === draggedPanelId) return;
            section.classList.add('panel-section--drop-target');
        });

        section.addEventListener('dragleave', () => {
            section.classList.remove('panel-section--drop-target');
        });

        section.addEventListener('drop', (event) => {
            event.preventDefault();
            section.classList.remove('panel-section--drop-target');
            const source = document.querySelector(`[data-panel-id="${draggedPanelId}"]`);
            if (!source || source === section) return;

            const rect = section.getBoundingClientRect();
            const before = event.clientY < rect.top + rect.height / 2;
            if (before) {
                container.insertBefore(source, section);
            } else {
                container.insertBefore(source, section.nextSibling);
            }
            pinHomeDoorsAfterVestaboard();
            savePanelOrder();
        });
    });
}

function applyLightsStateFromStatus(data) {
    // Agent reports desired lights state (LedInfoMSG is unreliable). Sync both on/off.
    if (typeof data?.lights_on === 'boolean') {
        lightsOn = data.lights_on;
        try {
            localStorage.setItem(LIGHTS_ON_KEY, lightsOn ? '1' : '0');
        } catch {
            // ignore
        }
    }
}

function applyControllerStateFromStatus(data) {
    if (typeof data?.hold_controller === 'boolean') {
        // Turning the controller off used to bounce straight back to
        // Connected when a direction or a status poll arrived late.
        if (data.hold_controller && Date.now() < controllerOffUntil) {
            holdController = false;
        } else {
            holdController = data.hold_controller;
        }
        try {
            localStorage.setItem(CONTROLLER_HOLD_KEY, holdController ? '1' : '0');
        } catch {
            // ignore
        }
    }
    if (typeof data?.control_awake === 'boolean') {
        controlAwake = data.control_awake;
    } else if (typeof data?.working_state === 'number') {
        controlAwake = data.working_state === 1;
    }
    // Only StateMSG.charging_status means charging — ignore unreliable recharge_state.
    onChargePad = Boolean(data?.charging) || Boolean(data?.on_charge_pad);
    driveBlockedReason =
        typeof data?.drive_blocked_reason === 'string' && data.drive_blocked_reason
            ? data.drive_blocked_reason
            : null;
}

function isControllerLive() {
    // Agent hold is authoritative; working_state can lag or stay 0 during manual drive.
    return holdController;
}

function canDrive() {
    // Only the Connect button takes the controller. The pad needs it and a picture.
    return cameraStreamLive() && isControllerLive();
}

function updateControllerTile() {
    const live = isControllerLive();
    const pending = false;
    const title = live
        ? 'Controller active — click to release'
        : pending
          ? 'Handshake sent; waiting for robot to leave idle'
          : 'Connect controller (required for lights/drive)';
    const label = live ? 'Connected' : pending ? 'Pending' : 'Connect';
    const icon = '📡';

    document.querySelectorAll('[data-control="controller"]').forEach((btn) => {
        btn.classList.toggle('is-active', live);
        btn.classList.remove('is-blocked');
        btn.classList.toggle('is-pending', pending);
        btn.setAttribute('aria-pressed', holdController ? 'true' : 'false');
        btn.title = title;
        const iconEl = btn.querySelector('[data-controller-icon]');
        const labelEl = btn.querySelector('[data-controller-label]');
        if (iconEl) iconEl.textContent = icon;
        if (labelEl) labelEl.textContent = label;
    });

    if (els.driveBlockBanner) {
        if (driveBlockedReason) {
            els.driveBlockBanner.textContent = driveBlockedReason;
            els.driveBlockBanner.classList.remove('hidden');
        } else {
            els.driveBlockBanner.textContent = '';
            els.driveBlockBanner.classList.add('hidden');
        }
    }

    if (els.driveControllerNote) {
        if (!cameraStreamLive()) {
            els.driveControllerNote.textContent = 'Drive stays off until a live picture is showing.';
        } else if (!isControllerLive()) {
            els.driveControllerNote.textContent = 'Press Connect, then click a direction to drive.';
        } else if (driveActive) {
            els.driveControllerNote.textContent = 'Driving — click the same direction or Stop to halt.';
        } else {
            els.driveControllerNote.textContent = 'Click a direction to drive. Click again or Stop to halt.';
        }
        els.driveControllerNote.classList.toggle('is-ready', canDrive());
    }

    updateControllerGatedControls();
}

function cameraStreamLive() {
    return cameraLiveRunning && cameraLiveSeen.size > 0;
}

function releaseDriveIfBlind() {
    if (typeof driveActive === 'undefined' || !driveActive) return;
    drivePointerId = null;
    stopDriveLoop();
    sendDrive(0, 0, false);
    if (els.driveStatus) els.driveStatus.textContent = 'Stopped — live view ended';
}

function setControlDisabled(el, disabled) {
    // Rewriting disabled on every camera frame drops the finger hold.
    if (el.disabled !== disabled) el.disabled = disabled;
}

function updateControllerGatedControls() {
    const live = isControllerLive();
    const driveOk = canDrive();
    document.querySelectorAll('[data-needs-controller]').forEach((el) => {
        setControlDisabled(el, !live);
        if (!live) {
            if (el.title !== 'Connect controller first') {
                el.dataset.titleUnlocked = el.title || '';
                el.title = 'Connect controller first';
            }
        } else if (el.title === 'Connect controller first' && el.dataset.titleUnlocked) {
            el.title = el.dataset.titleUnlocked;
            delete el.dataset.titleUnlocked;
        }
    });
    document.querySelectorAll('#drive-pad [data-drive]').forEach((btn) => {
        if (btn.dataset.drive === 'stop') {
            setControlDisabled(btn, false);
            return;
        }
        // Keep the held direction alive. Disabling it releases the press.
        setControlDisabled(btn, !driveOk && !driveActive);
        if (!cameraStreamLive()) btn.title = 'Start live view and wait for a picture';
        else if (!live) btn.title = 'Press Connect first';
        else if (driveActive && driveDirection === btn.dataset.drive) btn.title = 'Click to stop';
        else btn.title = 'Click to drive';
    });
    // Head controls (attached module) also need a controller session.
    [
        'mower-blade-height-send',
        'mower-blade-speed-send',
        'snow-chute-angle-send',
    ].forEach((id) => {
        const btn = document.getElementById(id);
        if (btn) btn.disabled = !live;
    });
}

function updateLightsTile() {
    const title = lightsOn ? 'Turn lights off' : 'Turn lights on';
    const icon = lightsOn ? '💡' : '🔅';
    const label = lightsOn ? 'On' : 'Off';
    document.querySelectorAll('[data-control="lights"]').forEach((btn) => {
        btn.classList.toggle('is-active', lightsOn);
        btn.setAttribute('aria-pressed', lightsOn ? 'true' : 'false');
        if (isControllerLive()) btn.title = title;
        const iconEl = btn.querySelector('[data-lights-icon]');
        const labelEl = btn.querySelector('[data-lights-label]');
        if (iconEl) iconEl.textContent = icon;
        if (labelEl) labelEl.textContent = label;
    });
}

function updateControlTiles(data) {
    applyControllerStateFromStatus(data);
    applyLightsStateFromStatus(data);
    updateControllerTile();
    updateLightsTile();
    const paused = Boolean(data?.planning_paused);
    if (els.controlPauseResumeIcon) {
        els.controlPauseResumeIcon.textContent = paused ? '▶' : '⏸';
    }
    if (els.controlPauseResumeLabel) {
        els.controlPauseResumeLabel.textContent = paused ? 'Resume' : 'Pause';
    }
    if (els.controlPauseResume) {
        els.controlPauseResume.title = paused ? 'Resume plan' : 'Pause plan';
    }
}

async function toggleController(button) {
    if (button.disabled) return;
    // Drop any held direction before Connect/Disconnect so a leftover pulse
    // cannot move the robot after the controller is released.
    drivePointerId = null;
    drivePointerType = '';
    await stopDriveIfHeld();
    const viaSocket = cameraControlsOpen();
    if (!viaSocket) await suspendPictures();
    try {
    const nextOn = !holdController;
    const action = nextOn ? 'controller_on' : 'controller_off';
    controllerOffUntil = nextOn ? 0 : Date.now() + 8000;
    const requestId = ++controllerRequest;
    // Do not enable the D-pad until Connect has finished on the robot. An
    // optimistic Connected state let a direction leave before the agent had
    // the controller, so the press was refused and nothing moved.
    if (!nextOn) {
        holdController = false;
        try {
            localStorage.setItem(CONTROLLER_HOLD_KEY, '0');
        } catch {
            // ignore
        }
        updateControllerTile();
        updateLightsTile();
    } else if (els.driveStatus) {
        els.driveStatus.textContent = 'Connecting…';
    }
    try {
        const data = await postPanelJson('/api/command.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=${encodeURIComponent(action)}`,
        });
        if (requestId !== controllerRequest) return;
        if (data.ok) {
            if (nextOn) holdController = true;
            try {
                localStorage.setItem(CONTROLLER_HOLD_KEY, holdController ? '1' : '0');
            } catch {
                // ignore
            }
            applyControllerStateFromStatus(data);
            applyLightsStateFromStatus(data);
            updateControllerTile();
            updateLightsTile();
            if (els.driveStatus && !driveActive) {
                els.driveStatus.textContent = holdController ? 'Ready' : 'Connect first';
            }
            if (data.warning) {
                showToast(data.warning, 'error');
            } else if (holdController) {
                showToast('Controller connected', 'success');
            } else {
                showToast('Controller hold released', 'success');
            }
        } else {
            // Revert: Connect failed → stay disconnected; Disconnect failed → stay connected.
            holdController = !nextOn;
            try {
                localStorage.setItem(CONTROLLER_HOLD_KEY, holdController ? '1' : '0');
            } catch {
                // ignore
            }
            updateControllerTile();
            updateLightsTile();
            showToast(data.error || 'Controller command failed', 'error');
        }
    } catch (err) {
        if (requestId !== controllerRequest) return;
        holdController = !nextOn;
        try {
            localStorage.setItem(CONTROLLER_HOLD_KEY, holdController ? '1' : '0');
        } catch {
            // ignore
        }
        updateControllerTile();
        updateLightsTile();
        showToast(err.message || 'Network error', 'error');
    }
    } finally {
        if (!viaSocket) resumePictures();
    }
}

async function toggleLights(button) {
    if (button.disabled) return;
    if (!isControllerLive()) {
        showToast('Connect the controller first', 'error');
        return;
    }
    const viaSocket = cameraControlsOpen();
    if (!viaSocket) await suspendPictures();
    try {
    const nextOn = !lightsOn;
    const action = nextOn ? 'lights_on' : 'lights_off';
    const requestId = ++lightsRequest;
    lightsOn = nextOn;
    if (nextOn) holdController = true;
    try {
        localStorage.setItem(LIGHTS_ON_KEY, lightsOn ? '1' : '0');
        if (nextOn) localStorage.setItem(CONTROLLER_HOLD_KEY, '1');
    } catch {
        // ignore
    }
    updateLightsTile();
    updateControllerTile();
    try {
        const data = await postPanelJson('/api/command.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=${encodeURIComponent(action)}`,
        });
        if (requestId !== lightsRequest) return;
        if (data.ok) {
            applyControllerStateFromStatus(data);
            applyLightsStateFromStatus(data);
            updateControllerTile();
            updateLightsTile();
            if (lightsOn && data.charging) {
                showToast(
                    'Light command sent, but the robot is charging — firmware often only flashes lights briefly while charging. Drive it off the charger, then turn the lights on again.',
                    'error'
                );
            } else {
                showToast(lightsOn ? 'Lights on' : 'Lights off', 'success');
            }
        } else {
            lightsOn = !nextOn;
            try {
                localStorage.setItem(LIGHTS_ON_KEY, lightsOn ? '1' : '0');
            } catch {
                // ignore
            }
            updateLightsTile();
            showToast(data.error || 'Command failed', 'error');
        }
    } catch (err) {
        if (requestId !== lightsRequest) return;
        lightsOn = !nextOn;
        try {
            localStorage.setItem(LIGHTS_ON_KEY, lightsOn ? '1' : '0');
        } catch {
            // ignore
        }
        updateLightsTile();
        showToast(err.message || 'Network error', 'error');
    }
    } finally {
        if (!viaSocket) resumePictures();
    }
}

function initAppearance() {
    initTheme();
    initPanelDragDrop();
    initPanelVisibility();
    // Always start Off until status/agent confirms — stale localStorage was showing On wrongly.
    lightsOn = false;
    holdController = false;
    try {
        localStorage.setItem(LIGHTS_ON_KEY, '0');
        localStorage.setItem(CONTROLLER_HOLD_KEY, '0');
    } catch {
        // ignore
    }
    updateControllerTile();
    updateLightsTile();

    els.settingsResetLayout?.addEventListener('click', () => {
        resetPanelOrder();
        showToast('Dashboard layout reset', 'success');
    });

    document.querySelectorAll('[data-control="controller"]').forEach((btn) => {
        btn.addEventListener('click', (event) => {
            toggleController(event.currentTarget);
        });
    });

    document.querySelectorAll('[data-control="lights"]').forEach((btn) => {
        btn.addEventListener('click', (event) => {
            toggleLights(event.currentTarget);
        });
    });

    els.controlPauseResume?.addEventListener('click', (event) => {
        if (!isControllerLive()) {
            showToast('Connect the controller first', 'error');
            return;
        }
        const paused = els.controlPauseResumeLabel?.textContent === 'Resume';
        sendCommand(paused ? 'resume' : 'pause', event.currentTarget);
    });

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            // Volume restore still needs ignore. Speaker ticks while Radio Player is
            // open must stay clickable — re-arming speakers here made every toggle
            // revert on the next status poll.
            armRadioFormIgnore(60000, { speakers: !radioPlayerOpen });
            refreshUpdateBadge();
        }
    });
    window.addEventListener('pageshow', () => {
        armRadioFormIgnore(60000, { speakers: !radioPlayerOpen });
    });
}

function zoneStyle(feature) {
    const zoneType = feature?.properties?.zone_type || 'default';
    const palette = ZONE_COLORS[zoneType] || ZONE_COLORS.default;
    const isLine = feature?.geometry?.type === 'LineString';
    return {
        color: palette.color,
        weight: isLine ? 3 : 2,
        fillColor: palette.fill,
        fillOpacity: isLine ? 0 : 0.2,
    };
}

function countFeaturePoints(feature) {
    const geom = feature?.geometry;
    if (!geom) return 0;
    if (geom.type === 'Polygon' && Array.isArray(geom.coordinates?.[0])) {
        return geom.coordinates[0].length;
    }
    if (geom.type === 'LineString' && Array.isArray(geom.coordinates)) {
        return geom.coordinates.length;
    }
    if (geom.type === 'Point') return 1;
    return 0;
}

function initMap() {
    if (!els.map || typeof L === 'undefined') return;

    map = L.map(els.map, {
        zoomControl: true,
        attributionControl: true,
    }).setView([51.505, -0.09], 18);

    mapLayers.street = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 22,
        attribution: '&copy; OpenStreetMap contributors',
    });
    mapLayers.satellite = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        {
            maxZoom: 22,
            attribution: 'Tiles &copy; Esri',
        }
    );

    mapLayers.street.addTo(map);
    areasLayer = L.geoJSON([], {
        style: zoneStyle,
        pointToLayer(_feature, latlng) {
            return L.circleMarker(latlng, {
                radius: 5,
                color: '#67b3ff',
                weight: 2,
                fillColor: '#67b3ff',
                fillOpacity: 0.75,
            });
        },
        onEachFeature(feature, layer) {
            const index = mapZoneLayers.length;
            layer._yarboZoneIndex = index;
            mapZoneLayers.push({ feature, layer, visible: true });
        },
    }).addTo(map);

    draftLayer = L.featureGroup();

    const centerControl = L.control({ position: 'bottomright' });
    centerControl.onAdd = function () {
        const button = L.DomUtil.create('button', 'map-center-robot');
        button.type = 'button';
        button.title = 'Center on Yarbo';
        button.setAttribute('aria-label', 'Center on Yarbo');
        button.innerHTML = '&#8857;';
        L.DomEvent.disableClickPropagation(button);
        L.DomEvent.on(button, 'click', (event) => {
            L.DomEvent.preventDefault(event);
            centerOnRobot();
        });
        return button;
    };
    centerControl.addTo(map);

    map.on('moveend zoomend', () => {
        clearTimeout(mapViewSaveTimer);
        mapViewSaveTimer = setTimeout(saveMapView, 250);
    });

    restoreMapCache();
    restoreMapView();
}

function fullscreenElement() {
    return document.fullscreenElement || document.webkitFullscreenElement || null;
}

function requestElementFullscreen(el) {
    const fn = el.requestFullscreen || el.webkitRequestFullscreen;
    if (!fn) return Promise.resolve();
    try {
        return Promise.resolve(fn.call(el));
    } catch (err) {
        return Promise.reject(err);
    }
}

function exitDocumentFullscreen() {
    const fn = document.exitFullscreen || document.webkitExitFullscreen;
    if (!fn) return Promise.resolve();
    try {
        return Promise.resolve(fn.call(document));
    } catch (err) {
        return Promise.reject(err);
    }
}

function resizeMapSoon() {
    const run = () => map?.invalidateSize();
    requestAnimationFrame(() => {
        run();
        setTimeout(run, 200);
    });
}

function applyMapFullscreenUi(active) {
    if (els.mapCard) {
        els.mapCard.classList.toggle('map-card--fullscreen', active);
    }
    document.body.classList.toggle('map-is-fullscreen', active);
    if (els.mapFullscreen) {
        els.mapFullscreen.setAttribute('aria-pressed', active ? 'true' : 'false');
        els.mapFullscreen.setAttribute('aria-label', active ? 'Exit full screen' : 'Full screen map');
        els.mapFullscreen.title = active ? 'Exit full screen' : 'Full screen';
        els.mapFullscreen.querySelector('.map-fullscreen-btn__enter')?.classList.toggle('hidden', active);
        els.mapFullscreen.querySelector('.map-fullscreen-btn__exit')?.classList.toggle('hidden', !active);
    }
    resizeMapSoon();
}

function setMapFullscreen(active) {
    if (mapFullscreen === active) {
        resizeMapSoon();
        return;
    }
    mapFullscreen = active;
    applyMapFullscreenUi(active);
    if (active) {
        if (els.mapCard && fullscreenElement() !== els.mapCard) {
            requestElementFullscreen(els.mapCard).catch(() => {});
        }
    } else if (fullscreenElement()) {
        exitDocumentFullscreen().catch(() => {});
    }
}

function setMapLoading(active, message = 'Loading saved map areas') {
    if (!els.mapLoading) return;

    if (active) {
        els.mapLoading.classList.remove('hidden');
        els.mapLoading.setAttribute('aria-busy', 'true');
        mapLoadingStartedAt = Date.now();
        if (els.mapLoadingText) {
            els.mapLoadingText.textContent = `${message}…`;
        }
        clearInterval(mapLoadingTimer);
        mapLoadingTimer = setInterval(() => {
            const secs = Math.floor((Date.now() - mapLoadingStartedAt) / 1000);
            if (els.mapLoadingText) {
                els.mapLoadingText.textContent = `${message}… ${secs}s`;
            }
        }, 1000);
        if (els.mapLoadAreas) els.mapLoadAreas.disabled = true;
        if (els.mapLoadBackups) els.mapLoadBackups.disabled = true;
        return;
    }

    els.mapLoading.classList.add('hidden');
    els.mapLoading.setAttribute('aria-busy', 'false');
    clearInterval(mapLoadingTimer);
    mapLoadingTimer = null;
    if (els.mapLoadAreas) els.mapLoadAreas.disabled = false;
    if (els.mapLoadBackups) els.mapLoadBackups.disabled = false;
}

function setAreasLayerVisible(visible) {
    if (!map || !areasLayer) return;
    const onMap = map.hasLayer(areasLayer);
    if (visible && !onMap) {
        areasLayer.addTo(map);
    } else if (!visible && onMap) {
        map.removeLayer(areasLayer);
    }
}

function hideOriginalMapLayers() {
    setAreasLayerVisible(false);
    mapZoneLayers.forEach((entry) => {
        if (entry?.layer && map.hasLayer(entry.layer)) {
            map.removeLayer(entry.layer);
        }
    });
    if (draftLayer && map.hasLayer(draftLayer)) {
        draftLayer.bringToFront();
    }
}

function enableDraftVertexEditing(onlyLayer) {
    const editOptions = {
        selectedPathOptions: {
            maintainColor: true,
            dashArray: null,
            fillOpacity: 0.3,
            weight: 3,
        },
    };
    draftLayer?.eachLayer((layer) => {
        const shouldEdit = onlyLayer != null && layer === onlyLayer;
        if (layer.editing) {
            if (shouldEdit) {
                layer.editing.enable();
            } else {
                layer.editing.disable();
            }
            return;
        }
        if (!shouldEdit) {
            return;
        }
        if (typeof L.Edit?.Poly === 'function' && typeof layer.getLatLngs === 'function') {
            layer._yarboEditHandler = new L.Edit.Poly(layer, editOptions);
            layer._yarboEditHandler.enable();
        }
    });
}

function disableDraftVertexEditing() {
    draftLayer?.eachLayer((layer) => {
        if (layer.editing) {
            layer.editing.disable();
        }
        if (layer._yarboEditHandler) {
            layer._yarboEditHandler.disable();
            delete layer._yarboEditHandler;
        }
    });
}

function clearDraftHighlights() {
    draftLayer?.eachLayer((layer) => {
        if (layer.feature) {
            layer.setStyle(zoneStyle(layer.feature));
        }
    });
}

function applyDraftToView() {
    const geojson = draftLayerToGeoJson();
    if (!geojson.features.length) return;
    applyLoadedMapFeatures(geojson.features, {
        skipFit: true,
        meta: loadedMapMeta || {},
    });
    saveMapCache(
        {
            data_via: loadedMapMeta?.data_via ?? null,
            gps_ref: loadedMapMeta?.gps_ref ?? null,
        },
        geojson.features,
    );
}

function focusZoneForEditing(index) {
    if (!loadedMapFeatures.length) {
        showToast('Load map zones first', 'error');
        return;
    }

    if (!mapEditMode) {
        setMapEditMode(true);
    } else if (draftLayer.getLayers().length === 0) {
        copyFeaturesToDraft();
    }

    hideOriginalMapLayers();

    let target = null;
    draftLayer.eachLayer((layer) => {
        const feature = layer.feature || {};
        const style = zoneStyle(feature);
        if (layer._yarboZoneIndex === index) {
            layer.setStyle({ ...style, weight: 4, fillOpacity: 0.35 });
            target = layer;
        } else {
            layer.setStyle(style);
        }
    });

    enableDraftVertexEditing(target);

    if (target) {
        const bounds = target.getBounds?.();
        if (bounds?.isValid?.()) {
            map.fitBounds(bounds.pad(0.2));
        }
    }
}

function centerOnRobot() {
    if (!map) return;
    if (!lastRobotFix?.gps_valid) {
        showToast('No GPS fix yet — move outdoors and wait for RTK/GNSS lock', 'error');
        return;
    }
    map.setView([lastRobotFix.lat, lastRobotFix.lon], MAP_CENTER_ZOOM);
}

function saveMapView() {
    if (!map) return;
    const center = map.getCenter();
    try {
        localStorage.setItem(MAP_VIEW_KEY, JSON.stringify({
            center: [center.lat, center.lng],
            zoom: map.getZoom(),
            layer: currentMapLayer,
        }));
    } catch {
        // ignore quota errors
    }
}

function restoreMapView() {
    if (!map) return;
    try {
        const raw = localStorage.getItem(MAP_VIEW_KEY);
        if (!raw) return;
        const view = JSON.parse(raw);
        if (!Array.isArray(view.center) || view.center.length < 2) return;
        const zoom = Number(view.zoom);
        map.setView([Number(view.center[0]), Number(view.center[1])], Number.isFinite(zoom) ? zoom : 18);
        if (view.layer === 'satellite' || view.layer === 'street') {
            setMapLayer(view.layer);
            const radio = document.querySelector(`input[name="map-layer"][value="${view.layer}"]`);
            if (radio) radio.checked = true;
        }
    } catch {
        localStorage.removeItem(MAP_VIEW_KEY);
    }
}

function saveMapCache(apiData, features) {
    if (!features.length) return;
    try {
        localStorage.setItem(MAP_CACHE_KEY, JSON.stringify({
            geojson: { type: 'FeatureCollection', features },
            source: 'cloud',
            loaded_at: new Date().toISOString(),
            meta: {
                feature_count: features.length,
                data_via: apiData.data_via || null,
                gps_ref: apiData.gps_ref || null,
            },
        }));
    } catch {
        // ignore quota errors
    }
}

function restoreMapCache() {
    try {
        const raw = localStorage.getItem(MAP_CACHE_KEY);
        if (!raw) return;
        const cache = JSON.parse(raw);
        const features = cache?.geojson?.features;
        if (!Array.isArray(features) || features.length === 0) {
            localStorage.removeItem(MAP_CACHE_KEY);
            return;
        }
        applyLoadedMapFeatures(features, {
            restored: true,
            source: cache.source,
            loaded_at: cache.loaded_at,
            meta: cache.meta || {},
        });
        setMapSaveEnabled(true);
    } catch {
        localStorage.removeItem(MAP_CACHE_KEY);
    }
}

function clearMapZones() {
    mapZoneLayers = [];
    loadedMapFeatures = [];
    loadedMapMeta = null;
    areasLayer?.clearLayers();
    disableDraftVertexEditing();
    draftLayer?.clearLayers();
    if (els.mapInspector) els.mapInspector.classList.add('hidden');
    if (els.mapZoneList) els.mapZoneList.innerHTML = '';
}

function zoneTypeLabel(type) {
    return ZONE_TYPE_LABELS[type] || type || 'zone';
}

function mapNameCollisionWarning(features) {
    const byName = {};
    (Array.isArray(features) ? features : []).forEach((feature) => {
        const name = String(feature?.properties?.name || '').trim();
        const type = String(feature?.properties?.zone_type || '').trim();
        if (!name || !type) return;
        if (!byName[name]) byName[name] = new Set();
        byName[name].add(type);
    });
    const hits = Object.entries(byName).filter(([, types]) => types.size > 1);
    if (!hits.length) return '';
    const parts = hits.map(([name, types]) => {
        const labels = [...types].map(zoneTypeLabel);
        return `${name} is both ${labels[0]} and ${labels[1]}`;
    });
    return `${parts.join('. ')}. Delete the extra area in the Yarbo app.`;
}

function dedupeMapFeatures(features) {
    const seen = new Set();
    const out = [];
    (Array.isArray(features) ? features : []).forEach((feature) => {
        if (!feature || feature.type !== 'Feature') return;
        const props = feature.properties || {};
        const geom = feature.geometry || {};
        const id = [
            props.zone_type || '',
            props.name || '',
            geom.type || '',
            JSON.stringify(geom.coordinates ?? null),
        ].join('|');
        if (seen.has(id)) return;
        seen.add(id);
        out.push(feature);
    });
    return out;
}

function applyLoadedMapFeatures(features, context = {}) {
    if (!map || !areasLayer) return;
    const unique = dedupeMapFeatures(features);
    clearMapZones();
    // Edit mode (or a prior hide) may have removed the GeoJSON group — inspector
    // checkboxes would still populate via onEachFeature while nothing paints.
    setAreasLayerVisible(true);
    const featureCollection = { type: 'FeatureCollection', features: unique };
    areasLayer.addData(featureCollection);
    loadedMapFeatures = unique;
    loadedMapMeta = context.meta || null;

    if (context.restored) {
        const via = context.meta?.data_via ? ` via ${context.meta.data_via}` : '';
        const when = context.loaded_at ? ` from ${new Date(context.loaded_at).toLocaleString()}` : '';
        updateMapAreasStatus(`Restored from last session (${unique.length} feature${unique.length === 1 ? '' : 's'})${via}${when}.`);
    }

    renderMapInspector();
    setMapSaveEnabled(unique.length > 0);
    const collisionText = mapNameCollisionWarning(unique);
    if (collisionText) {
        updateMapAreasStatus(collisionText);
        if (els.mapListenStatus) els.mapListenStatus.textContent = collisionText;
        showToast(collisionText, 'error');
    }
    // GPS lock often sets mapHasCentered before zones arrive. Always fit to the
    // loaded yard unless the caller opts out (draft apply), so overlays are not
    // left off-screen when coordinates were corrected or the robot marker won.
    if (!context.skipFit) {
        const bounds = areasLayer.getBounds?.();
        if (bounds?.isValid?.()) {
            map.fitBounds(bounds.pad(0.15));
            mapHasCentered = true;
            try {
                areasLayer.bringToFront();
            } catch {
                // ignore
            }
        }
    }
}

function renderMapInspector() {
    if (!els.mapInspector || !els.mapZoneList) return;
    if (mapZoneLayers.length === 0) {
        els.mapInspector.classList.add('hidden');
        els.mapZoneList.innerHTML = '';
        return;
    }

    els.mapInspector.classList.remove('hidden');
    els.mapZoneList.innerHTML = mapZoneLayers.map((entry, index) => {
        const props = entry.feature?.properties || {};
        const zoneType = props.zone_type || 'zone';
        const typeLabel = ZONE_TYPE_LABELS[zoneType] || zoneType;
        const name = props.name || props.zone_id || `Zone ${index + 1}`;
        const points = countFeaturePoints(entry.feature);
        const palette = ZONE_COLORS[zoneType] || ZONE_COLORS.default;
        return `<li class="map-zone-item">
            <input type="checkbox" id="map-zone-vis-${index}" data-zone-index="${index}" ${entry.visible ? 'checked' : ''}>
            <span class="map-zone-swatch" style="background:${palette.color}"></span>
            <label class="map-zone-meta" for="map-zone-vis-${index}">${name} · ${typeLabel} · ${points} pts</label>
        </li>`;
    }).join('');

    els.mapZoneList.querySelectorAll('input[type="checkbox"]').forEach((input) => {
        input.addEventListener('change', () => {
            const index = Number(input.dataset.zoneIndex);
            setMapZoneVisible(index, input.checked);
        });
    });
}

function setMapZoneVisible(index, visible) {
    const entry = mapZoneLayers[index];
    if (!entry || !map) return;
    entry.visible = visible;
    if (visible) {
        if (!areasLayer.hasLayer(entry.layer)) {
            areasLayer.addLayer(entry.layer);
        }
    } else if (areasLayer.hasLayer(entry.layer)) {
        areasLayer.removeLayer(entry.layer);
    }
}

function downloadGeoJson(geojson, filename) {
    const blob = new Blob([JSON.stringify(geojson, null, 2)], { type: 'application/json' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    URL.revokeObjectURL(url);
}

function exportLoadedMapGeoJson() {
    if (!loadedMapFeatures.length) {
        showToast('No map zones loaded to export', 'error');
        return;
    }
    const stamp = new Date().toISOString().slice(0, 10).replace(/-/g, '');
    downloadGeoJson({ type: 'FeatureCollection', features: loadedMapFeatures }, `yarbo-map-${stamp}.geojson`);
    showToast('Map GeoJSON exported', 'success');
}

function featureMapPath(feature) {
    return String(feature?.properties?.path || '');
}

function featureCoordinatePairs(feature) {
    const geom = feature?.geometry;
    if (!geom) return [];
    if (geom.type === 'Polygon' && Array.isArray(geom.coordinates?.[0])) {
        return geom.coordinates[0];
    }
    if (geom.type === 'LineString' && Array.isArray(geom.coordinates)) {
        return geom.coordinates;
    }
    if (geom.type === 'Point' && Array.isArray(geom.coordinates)) {
        return [geom.coordinates];
    }
    return [];
}

function featureMoveScore(a, b) {
    const left = featureCoordinatePairs(a);
    const right = featureCoordinatePairs(b);
    const n = Math.min(left.length, right.length);
    let max = left.length === right.length ? 0 : 1;
    for (let i = 0; i < n; i++) {
        const lon = Number(left[i]?.[0]) - Number(right[i]?.[0]);
        const lat = Number(left[i]?.[1]) - Number(right[i]?.[1]);
        const metres = Math.hypot(
            lon * 111320 * Math.cos((Number(left[i]?.[1]) * Math.PI) / 180),
            lat * 111320,
        );
        max = Math.max(max, metres);
    }
    return max;
}

function splitDraftFeatures(features) {
    const originalByPath = new Map();
    loadedMapFeatures.forEach((feature) => {
        const path = featureMapPath(feature);
        if (path) originalByPath.set(path, feature);
    });
    const best = new Map();
    let skippedNew = 0;
    features.forEach((feature) => {
        if (!feature || feature.type !== 'Feature') return;
        const path = featureMapPath(feature);
        if (!path) {
            skippedNew += 1;
            return;
        }
        const original = originalByPath.get(path);
        const score = original ? featureMoveScore(feature, original) : 1;
        const prev = best.get(path);
        if (!prev || score >= prev.score) {
            best.set(path, { feature, score });
        }
    });
    return {
        kept: [...best.values()].map((entry) => entry.feature),
        skippedNew,
    };
}

function latLngsToCoords(latlngs, closeRing) {
    const ring = Array.isArray(latlngs?.[0]) ? latlngs[0] : latlngs;
    const coords = [];
    (Array.isArray(ring) ? ring : []).forEach((ll) => {
        if (ll && Number.isFinite(ll.lng) && Number.isFinite(ll.lat)) {
            coords.push([ll.lng, ll.lat]);
        }
    });
    if (closeRing && coords.length >= 3) {
        const first = coords[0];
        const last = coords[coords.length - 1];
        if (first[0] !== last[0] || first[1] !== last[1]) {
            coords.push([first[0], first[1]]);
        }
    }
    return coords;
}

function layerToDraftFeature(layer) {
    const props = { ...(layer.feature?.properties || {}) };
    if (typeof L !== 'undefined' && layer instanceof L.Polygon && typeof layer.getLatLngs === 'function') {
        const coords = latLngsToCoords(layer.getLatLngs(), true);
        if (coords.length >= 4) {
            return {
                type: 'Feature',
                properties: props,
                geometry: { type: 'Polygon', coordinates: [coords] },
            };
        }
    }
    if (typeof L !== 'undefined' && layer instanceof L.Polyline && typeof layer.getLatLngs === 'function') {
        const coords = latLngsToCoords(layer.getLatLngs(), false);
        if (coords.length >= 2) {
            return {
                type: 'Feature',
                properties: props,
                geometry: { type: 'LineString', coordinates: coords },
            };
        }
    }
    if (typeof layer.getLatLng === 'function' && typeof L !== 'undefined' && layer instanceof L.CircleMarker) {
        const ll = layer.getLatLng();
        return {
            type: 'Feature',
            properties: props,
            geometry: { type: 'Point', coordinates: [ll.lng, ll.lat] },
        };
    }
    if (typeof layer.toGeoJSON !== 'function') return null;
    const geo = layer.toGeoJSON();
    const feature = geo?.type === 'FeatureCollection' ? geo.features?.[0] : geo;
    if (!feature || feature.type !== 'Feature') return null;
    feature.properties = { ...props, ...(feature.properties || {}) };
    return feature;
}

function rawDraftFeatures() {
    const features = [];
    draftLayer?.eachLayer((layer) => {
        const feature = layerToDraftFeature(layer);
        if (feature) {
            features.push(feature);
        }
    });
    return features;
}

function draftLayerToGeoJson() {
    const { kept } = splitDraftFeatures(rawDraftFeatures());
    return { type: 'FeatureCollection', features: kept };
}

function exportDraftGeoJson() {
    const geojson = draftLayerToGeoJson();
    if (!geojson.features.length) {
        showToast('Draft layer is empty', 'error');
        return;
    }
    const stamp = new Date().toISOString().slice(0, 10).replace(/-/g, '');
    downloadGeoJson(geojson, `yarbo-map-draft-${stamp}.geojson`);
    showToast('Draft GeoJSON exported', 'success');
}

function copyFeaturesToDraft() {
    if (!draftLayer || !loadedMapFeatures.length) return;
    disableDraftVertexEditing();
    draftLayer.clearLayers();
    let zoneIndex = 0;
    L.geoJSON({ type: 'FeatureCollection', features: loadedMapFeatures }, {
        style: zoneStyle,
        onEachFeature(feature, layer) {
            layer.feature = feature;
            layer._yarboZoneIndex = zoneIndex;
            zoneIndex += 1;
        },
    }).eachLayer((layer) => {
        draftLayer.addLayer(layer);
        layer.on('click', (event) => {
            L.DomEvent.stopPropagation(event);
            focusZoneForEditing(layer._yarboZoneIndex);
        });
    });
}

function updateMapEditToggleStyle(editing) {
    const btn = els.mapEditToggle;
    if (!btn) return;
    btn.textContent = editing ? 'Stop editing (draft)' : 'Edit map (draft)';
    btn.classList.add('btn');
    btn.classList.toggle('btn-secondary', !editing);
}

function setMapEditMode(enabled) {
    if (enabled) {
        showToast('Map editing is disabled. Change zones in the Yarbo app.', 'error');
        return;
    }
    if (!map) {
        return;
    }

    if (!enabled && mapEditMode) {
        disableDraftVertexEditing();
        clearDraftHighlights();
        applyDraftToView();
        draftLayer?.clearLayers();
        if (draftLayer && map.hasLayer(draftLayer)) {
            map.removeLayer(draftLayer);
        }
        setAreasLayerVisible(true);
        if (drawControl) {
            map.removeControl(drawControl);
        }
        if (els.mapEditTip) els.mapEditTip.classList.add('hidden');
    }

    mapEditMode = enabled;
    updateMapEditToggleStyle(enabled);
    if (els.mapExportDraft) els.mapExportDraft.disabled = !enabled;
    if (els.mapEditTip) {
        els.mapEditTip.classList.toggle('hidden', !enabled);
    }

    if (!enabled) {
        return;
    }

    if (!loadedMapFeatures.length) {
        showToast('Load map zones before editing', 'error');
        mapEditMode = false;
        updateMapEditToggleStyle(false);
        if (els.mapExportDraft) els.mapExportDraft.disabled = true;
        if (els.mapEditTip) els.mapEditTip.classList.add('hidden');
        return;
    }

    if (draftLayer.getLayers().length === 0) {
        copyFeaturesToDraft();
    }

    hideOriginalMapLayers();
    if (draftLayer && !map.hasLayer(draftLayer)) {
        draftLayer.addTo(map);
    }

    if (drawControl) {
        map.removeControl(drawControl);
        drawControl = null;
    }
}

function saveMapDraft() {
    showToast('Map writes are disabled. This panel only reads Yarbo maps.', 'error');
}

function currentMapDraftCollection() {
    const source = mapEditMode ? rawDraftFeatures() : loadedMapFeatures;
    const { kept, skippedNew } = splitDraftFeatures(Array.isArray(source) ? source : []);
    if (skippedNew > 0) {
        showToast('Ignored a newly drawn shape. Drag vertices of the existing zone — do not draw a new polygon on top.', 'error');
    }
    if (kept.length) {
        return { type: 'FeatureCollection', features: kept };
    }
    return { type: 'FeatureCollection', features: loadedMapFeatures };
}

function setMapSaveEnabled(enabled) {
    mapBackupCompatible = Boolean(enabled);
    // Save to robot removed — keep compatibility flag for load status only.
    if (els.mapSaveRobot) {
        els.mapSaveRobot.disabled = true;
        els.mapSaveRobot.title = 'Map writes are disabled';
    }
}

function formatBackupCounts(summary) {
    const counts = summary?.counts || {};
    return Object.entries(counts)
        .filter(([, n]) => n > 0)
        .map(([key, n]) => `${key} ${n}`)
        .join(', ') || 'no zones';
}

async function loadMapBackups() {
    setMapLoading(true, 'Loading map backups');
    try {
        const res = await fetch('/api/map_backup.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'list' }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) {
            setMapSaveEnabled(false);
            showToast(data.error || 'Could not load map backups', 'error');
            updateMapAreasStatus(data.error || 'Could not load map backups');
            return;
        }
        const featureCollection = data.geojson || { type: 'FeatureCollection', features: [] };
        const features = Array.isArray(featureCollection.features) ? featureCollection.features : [];
        if (features.length > 0 && map && areasLayer) {
            applyLoadedMapFeatures(features, {
                meta: {
                    feature_count: features.length,
                    data_via: data.via || null,
                },
            });
            saveMapCache({ data_via: data.via || 'backup' }, features);
            if (mapEditMode) {
                copyFeaturesToDraft();
                hideOriginalMapLayers();
            }
            const collisionText = mapNameCollisionWarning(features);
            updateMapAreasStatus(
                collisionText || `Backup loaded (${features.length} zone${features.length === 1 ? '' : 's'}).`
            );
        }
        showToast(data.compatible ? 'Backup loaded' : (data.message || 'Could not extract a backup'), data.compatible ? 'success' : 'error');
    } catch (err) {
        setMapSaveEnabled(false);
        showToast(err.message || 'Could not load map backups', 'error');
    } finally {
        setMapLoading(false);
    }
}

async function restoreMapBackupDraft() {
    showToast('Map writes are disabled. This panel only reads Yarbo maps.', 'error');
}

function setMapLayer(layer) {
    if (!map || !mapLayers[layer]) return;
    if (currentMapLayer === layer) return;
    map.removeLayer(mapLayers[currentMapLayer]);
    mapLayers[layer].addTo(map);
    currentMapLayer = layer;
}

function headingEndpoint(lat, lon, headingDegrees, meters = 3) {
    const headingRad = (headingDegrees * Math.PI) / 180;
    const dLat = (meters * Math.cos(headingRad)) / 111320;
    const dLon = (meters * Math.sin(headingRad)) / (111320 * Math.cos((lat * Math.PI) / 180));
    return [lat + dLat, lon + dLon];
}

function updateMapStatus(message) {
    if (els.mapStatus) els.mapStatus.textContent = message;
}

function updateMapAreasStatus(message) {
    if (els.mapAreasStatus) els.mapAreasStatus.textContent = message;
}

function fmtOrDash(value) {
    return value == null || value === '' ? '—' : String(value);
}

function formatStructured(value) {
    if (value == null || value === '') return '—';
    if (Array.isArray(value)) {
        if (value.length === 0) return '—';
        return value.map((item) => formatStructured(item)).join(', ');
    }
    if (typeof value === 'object') {
        const entries = Object.entries(value);
        if (entries.length === 0) return '—';
        return entries
            .map(([k, v]) => `${k}: ${formatStructured(v)}`)
            .join(', ');
    }
    return String(value);
}

function toNumberOrNull(value) {
    return value == null || value === '' || Number.isNaN(Number(value)) ? null : Number(value);
}

function formatRoutePriority(value) {
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
        return formatStructured(value);
    }

    const ifaceNames = {
        hg0: 'HaLow',
        wlan0: 'WiFi',
        wwan0: '4G',
    };

    const ranked = Object.entries(value)
        .map(([iface, priority]) => ({
            iface,
            label: ifaceNames[iface] || iface,
            priority: toNumberOrNull(priority),
        }))
        .filter((row) => row.priority != null);

    const up = ranked.filter((row) => row.priority >= 0).sort((a, b) => a.priority - b.priority);
    const down = ranked.filter((row) => row.priority < 0);

    if (up.length === 0 && down.length === 0) {
        return 'No route data';
    }

    const parts = [];
    if (up.length) {
        const primary = up[0];
        const backups = up.slice(1).map((r) => `${r.label} (${r.priority})`).join(', ');
        parts.push(backups
            ? `Primary: ${primary.label} (${primary.priority}) | Backup: ${backups}`
            : `Primary: ${primary.label} (${primary.priority})`);
    }
    if (down.length) {
        parts.push(`Down: ${down.map((r) => r.label).join(', ')}`);
    }
    return parts.join(' | ');
}

function formatNetModuleStatus(value) {
    if (!value || typeof value !== 'object' || Array.isArray(value)) {
        return formatStructured(value);
    }

    const statusRaw = toNumberOrNull(value.lte_status);
    const statusLabel = statusRaw === 1 ? 'Connected' : statusRaw === 0 ? 'Disconnected' : 'Unknown';

    const csq = toNumberOrNull(value.lte_csq);
    const signalLabel = csq == null || csq === 99
        ? 'Unknown'
        : `${Math.round((Math.max(0, Math.min(31, csq)) / 31) * 100)}%`;

    const rsrp = toNumberOrNull(value.lte_rsrp);
    const rssi = toNumberOrNull(value.lte_rssi);
    const radioLabel = rsrp && rsrp < 0
        ? `RSRP ${rsrp} dBm`
        : rssi && rssi < 0
            ? `RSSI ${rssi} dBm`
            : 'Radio n/a';

    const iccid = String(value.lte_iccid ?? '');
    const simLabel = iccid.length >= 4 ? `SIM ****${iccid.slice(-4)}` : 'SIM n/a';

    return `LTE: ${statusLabel} | Signal: ${signalLabel} | ${radioLabel} | ${simLabel}`;
}

function formatTemp(value) {
    if (value == null || Number.isNaN(Number(value))) return '—';
    return `${Number(value).toFixed(1)}°C`;
}

let lastBatteryTempC = null;
/** @type {Array<{index: number, label: string, temperature_c: number}>} */
let lastBatteryCells = [];

function formatBatteryTemp(diag) {
    const incoming = diag?.temperature_c;
    if (incoming != null && !Number.isNaN(Number(incoming))) {
        lastBatteryTempC = Number(incoming);
    }
    const cells = Array.isArray(diag?.cells) ? diag.cells.filter((cell) => cell && Number.isFinite(Number(cell.temperature_c))) : [];
    if (cells.length) {
        lastBatteryCells = cells;
    }
    const temp = formatTemp(lastBatteryTempC ?? incoming);
    if (temp === '—') return temp;
    if ((diag?.temperature_source === 'avg_cells' || lastBatteryCells.length) && lastBatteryCells.length) {
        return `${temp} · ${lastBatteryCells.length} cells`;
    }
    if (diag?.temperature_source === 'avg_cells') return `${temp} (avg cells)`;
    return temp;
}

function openBatteryCellsModal() {
    if (!els.batteryCellsModal) return;
    const cells = lastBatteryCells;
    if (!cells.length) {
        showToast('No cell temperatures yet — wait for the next reading', 'error');
        return;
    }
    if (els.batteryCellsSummary) {
        const avg = lastBatteryTempC != null ? formatTemp(lastBatteryTempC) : '—';
        els.batteryCellsSummary.textContent = `Average ${avg} from the last ${cells.length} cell reading${cells.length === 1 ? '' : 's'}.`;
    }
    if (els.batteryCellsList) {
        els.batteryCellsList.innerHTML = cells.map((cell) => {
            const label = escapeHtml(cell.label || `Cell ${cell.index}`);
            const value = escapeHtml(formatTemp(cell.temperature_c));
            return `<div class="battery-cell-row"><span>${label}</span><strong>${value}</strong></div>`;
        }).join('');
    }
    els.batteryCellsModal.classList.remove('hidden');
    document.body.classList.add('modal-open');
}

function closeBatteryCellsModal() {
    if (!els.batteryCellsModal) return;
    els.batteryCellsModal.classList.add('hidden');
    syncBodyModalClass();
}

let sensorHistoryId = '';
let sensorHistoryName = '';
let sensorHistoryRange = '30d';
let sensorHistoryBucket = '30m';
let sensorHistoryChart = null;
let sensorHistoryLoading = false;

function homeDeviceHasClimate(d) {
    if (!d || typeof d !== 'object') return false;
    const temp = d.temperature ?? d.local_temperature;
    const hum = d.humidity;
    return (temp != null && temp !== '' && Number.isFinite(Number(temp)))
        || (hum != null && hum !== '' && Number.isFinite(Number(hum)));
}

function homeClimateStatus(d) {
    const status = String(d?.status || '').trim();
    const hum = d?.humidity;
    if (hum == null || hum === '' || !Number.isFinite(Number(hum))) return status;
    if (/%\s*RH/i.test(status)) return status;
    const pct = `${Math.round(Number(hum))}% RH`;
    return status ? `${status} · ${pct}` : pct;
}

function sensorHistoryRangeSeconds(key) {
    if (key === '1d') return 86400;
    if (key === '7d') return 7 * 86400;
    if (key === '90d') return 90 * 86400;
    if (key === '365d') return 365 * 86400;
    return 30 * 86400;
}

function sensorHistoryDateInputValue(ts) {
    const d = new Date(ts * 1000);
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
}

function sensorHistoryParseDateInput(value, endOfDay) {
    const raw = String(value || '').trim();
    if (!/^\d{4}-\d{2}-\d{2}$/.test(raw)) return 0;
    const d = new Date(`${raw}T${endOfDay ? '23:59:59' : '00:00:00'}`);
    const ts = Math.floor(d.getTime() / 1000);
    return Number.isFinite(ts) ? ts : 0;
}

function sensorHistoryTooltipUnit(axis) {
    if (axis === 'yHum') return '%';
    if (axis === 'yW') return ' W';
    if (axis === 'yV') return ' V';
    if (axis === 'yA') return ' A';
    return '°';
}

function formatSensorTrendMetric(label, unit, trend) {
    if (!trend) return '';
    const slope = trend.slope === 'up' ? '↑' : (trend.slope === 'down' ? '↓' : '→');
    const delta = trend.delta == null ? '—' : `${trend.delta > 0 ? '+' : ''}${trend.delta}${unit}`;
    return `${label} ${slope} ${trend.latest ?? '—'}${unit} (avg ${trend.avg ?? '—'}${unit}, ${delta} over range)`;
}

async function openSensorHistoryModal(id, name) {
    if (!els.sensorHistoryModal || !id) return;
    sensorHistoryId = id;
    sensorHistoryName = name || id;
    if (els.sensorHistoryTitle) {
        els.sensorHistoryTitle.textContent = sensorHistoryName;
    }
    if (els.sensorHistoryError) {
        els.sensorHistoryError.textContent = '';
        els.sensorHistoryError.classList.add('hidden');
    }
    const to = Math.floor(Date.now() / 1000);
    const from = to - sensorHistoryRangeSeconds(sensorHistoryRange);
    if (els.sensorHistoryFrom) els.sensorHistoryFrom.value = sensorHistoryDateInputValue(from);
    if (els.sensorHistoryTo) els.sensorHistoryTo.value = sensorHistoryDateInputValue(to);
    document.querySelectorAll('[data-sensor-range]').forEach((btn) => {
        btn.classList.toggle('is-active', btn.getAttribute('data-sensor-range') === sensorHistoryRange);
    });
    document.querySelectorAll('[data-sensor-bucket]').forEach((btn) => {
        btn.classList.toggle('is-active', btn.getAttribute('data-sensor-bucket') === sensorHistoryBucket);
    });
    els.sensorHistoryModal.classList.remove('hidden');
    document.body.classList.add('modal-open');
    try {
        await homeApi({ action: 'sensor_history_sample' }, 12000);
    } catch {
        // Chart can still show whatever is already stored.
    }
    await loadSensorHistoryChart();
}

function closeSensorHistoryModal() {
    if (!els.sensorHistoryModal) return;
    els.sensorHistoryModal.classList.add('hidden');
    syncBodyModalClass();
}

function destroySensorHistoryChart() {
    if (sensorHistoryChart) {
        try {
            sensorHistoryChart.destroy();
        } catch {
            // ignore
        }
        sensorHistoryChart = null;
    }
}

async function loadSensorHistoryChart() {
    if (!sensorHistoryId || sensorHistoryLoading) return;
    sensorHistoryLoading = true;
    if (els.sensorHistorySummary) {
        els.sensorHistorySummary.textContent = 'Loading…';
    }
    if (els.sensorHistoryTrends) {
        els.sensorHistoryTrends.textContent = '';
    }
    try {
        const from = sensorHistoryParseDateInput(els.sensorHistoryFrom?.value, false)
            || (Math.floor(Date.now() / 1000) - sensorHistoryRangeSeconds(sensorHistoryRange));
        const to = sensorHistoryParseDateInput(els.sensorHistoryTo?.value, true)
            || Math.floor(Date.now() / 1000);
        const params = new URLSearchParams({
            action: 'sensor_history',
            id: sensorHistoryId,
            from: String(from),
            to: String(to),
            bucket: sensorHistoryBucket,
        });
        const res = await fetch(`/api/home.php?${params.toString()}`, { credentials: 'same-origin' });
        const data = await res.json();
        if (!data?.ok) throw new Error(data?.error || 'Could not load history');
        renderSensorHistoryChart(data);
        if (els.sensorHistoryError) els.sensorHistoryError.classList.add('hidden');
    } catch (err) {
        destroySensorHistoryChart();
        if (els.sensorHistorySummary) {
            els.sensorHistorySummary.textContent = 'No history yet — samples are taken every 30 minutes.';
        }
        if (els.sensorHistoryError) {
            els.sensorHistoryError.textContent = err.message || 'Could not load history';
            els.sensorHistoryError.classList.remove('hidden');
        }
    } finally {
        sensorHistoryLoading = false;
    }
}

function sensorHistorySamplerText(sampler) {
    if (!sampler || typeof sampler !== 'object') return '';
    const fmt = (sec) => new Date(Number(sec) * 1000).toLocaleString(undefined, {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });
    const who = {
        background: 'background',
        automations: 'automations runner',
        page: 'this page',
        update: 'update',
    }[sampler.last_by] || sampler.last_by || '';
    const parts = [];
    if (Number(sampler.last_run_at) > 0) {
        parts.push(`Last saved ${fmt(sampler.last_run_at)}${who ? ` by ${who}` : ''}`);
    }
    if (sampler.background_running) {
        parts.push('background sampler running');
    } else if (Number(sampler.background_seen_at) > 0) {
        parts.push(`background sampler not seen since ${fmt(sampler.background_seen_at)}`);
    } else {
        parts.push('background sampler not seen');
    }
    if (sampler.last_error) parts.push(`last pass: ${sampler.last_error}`);
    return parts.join(' · ');
}

function renderSensorHistoryChart(data) {
    const points = Array.isArray(data.points) ? data.points : [];
    const hasHumidity = Boolean(data.has_humidity);
    const hasPower = Boolean(data.has_power);
    const hasVoltage = Boolean(data.has_voltage);
    const hasCurrent = Boolean(data.has_current);
    const labels = points.map((p) => {
        const d = new Date(Number(p.t) * 1000);
        if (data.bucket === '1d') {
            return d.toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
        }
        return d.toLocaleString(undefined, {
            day: 'numeric',
            month: 'short',
            hour: '2-digit',
            minute: '2-digit',
        });
    });
    const temps = points.map((p) => (p.temperature == null ? null : Number(p.temperature)));
    const outs = points.map((p) => (p.outside == null ? null : Number(p.outside)));
    const hums = points.map((p) => (p.humidity == null ? null : Number(p.humidity)));
    const watts = points.map((p) => (p.power_w == null ? null : Number(p.power_w)));
    const volts = points.map((p) => (p.voltage_v == null ? null : Number(p.voltage_v)));
    const amps = points.map((p) => (p.current_a == null ? null : Number(p.current_a)));
    const tempMins = points.map((p) => (p.temp_min == null ? null : Number(p.temp_min)));
    const tempMaxs = points.map((p) => (p.temp_max == null ? null : Number(p.temp_max)));
    const powerMins = points.map((p) => (p.power_min == null ? null : Number(p.power_min)));
    const powerMaxs = points.map((p) => (p.power_max == null ? null : Number(p.power_max)));
    const climate = temps.some((v) => v != null) || hums.some((v) => v != null);
    const electrical = (hasPower || hasVoltage || hasCurrent) && !climate;

    if (els.sensorHistorySummary) {
        const n = points.length;
        const res = data.bucket === '1d' ? 'daily averages' : '30-minute samples';
        const base = n
            ? `${n} ${res} · kept for up to 1 year`
            : 'No samples in this range yet — history builds every 30 minutes.';
        const sampler = sensorHistorySamplerText(data.sampler);
        els.sensorHistorySummary.textContent = sampler ? `${base}\n${sampler}` : base;
        els.sensorHistorySummary.style.whiteSpace = 'pre-line';
    }
    const trendBits = [];
    if (electrical) {
        const wTrend = formatSensorTrendMetric('Power', ' W', data.trends?.power_w);
        if (wTrend) trendBits.push(wTrend);
        const vTrend = formatSensorTrendMetric('Voltage', ' V', data.trends?.voltage_v);
        if (vTrend) trendBits.push(vTrend);
        const aTrend = formatSensorTrendMetric('Current', ' A', data.trends?.current_a);
        if (aTrend) trendBits.push(aTrend);
    } else {
        const tTrend = formatSensorTrendMetric('Temp', '°', data.trends?.temperature);
        if (tTrend) trendBits.push(tTrend);
        const oTrend = formatSensorTrendMetric('Outside', '°', data.trends?.outside);
        if (oTrend) trendBits.push(oTrend);
        if (hasHumidity) {
            const hTrend = formatSensorTrendMetric('Humidity', '%', data.trends?.humidity);
            if (hTrend) trendBits.push(hTrend);
        }
    }
    if (els.sensorHistoryTrends) {
        els.sensorHistoryTrends.textContent = trendBits.join(' · ');
    }

    if (typeof Chart === 'undefined' || !els.sensorHistoryChart) {
        if (els.sensorHistoryError) {
            els.sensorHistoryError.textContent = 'Chart.js is missing — run a panel update to install it.';
            els.sensorHistoryError.classList.remove('hidden');
        }
        return;
    }

    destroySensorHistoryChart();
    const datasets = electrical ? [] : [
        {
            label: 'Temperature °C',
            data: temps,
            borderColor: '#c45c26',
            backgroundColor: 'rgba(196, 92, 38, 0.16)',
            borderWidth: 2,
            pointRadius: points.length > 80 ? 0 : 2,
            tension: 0.25,
            fill: true,
            yAxisID: 'yTemp',
            spanGaps: true,
        },
    ];
    if (!electrical && outs.some((v) => v != null)) {
        datasets.push({
            label: 'Outside °C',
            data: outs,
            borderColor: '#8ecae6',
            backgroundColor: 'transparent',
            borderWidth: 2,
            borderDash: [6, 4],
            pointRadius: points.length > 80 ? 0 : 2,
            tension: 0.25,
            fill: false,
            yAxisID: 'yTemp',
            spanGaps: false,
        });
    }
    if (!electrical && data.bucket === '1d' && tempMins.some((v) => v != null) && tempMaxs.some((v) => v != null)) {
        datasets.push({
            label: 'Temp max',
            data: tempMaxs,
            borderColor: 'rgba(196, 92, 38, 0.35)',
            borderWidth: 1,
            borderDash: [4, 4],
            pointRadius: 0,
            tension: 0.2,
            fill: false,
            yAxisID: 'yTemp',
            spanGaps: true,
        });
        datasets.push({
            label: 'Temp min',
            data: tempMins,
            borderColor: 'rgba(196, 92, 38, 0.35)',
            borderWidth: 1,
            borderDash: [4, 4],
            pointRadius: 0,
            tension: 0.2,
            fill: false,
            yAxisID: 'yTemp',
            spanGaps: true,
        });
    }
    if (!electrical && hasHumidity) {
        datasets.push({
            label: 'Humidity %',
            data: hums,
            borderColor: '#1f7a8c',
            backgroundColor: 'rgba(31, 122, 140, 0.12)',
            borderWidth: 2,
            pointRadius: points.length > 80 ? 0 : 2,
            tension: 0.25,
            fill: false,
            yAxisID: 'yHum',
            spanGaps: true,
        });
    }
    if (electrical && hasPower) {
        datasets.push({
            label: 'Power W',
            data: watts,
            borderColor: '#c45c26',
            backgroundColor: 'rgba(196, 92, 38, 0.16)',
            borderWidth: 2,
            pointRadius: points.length > 80 ? 0 : 2,
            tension: 0.25,
            fill: true,
            yAxisID: 'yW',
            spanGaps: true,
        });
        if (data.bucket === '1d' && powerMins.some((v) => v != null) && powerMaxs.some((v) => v != null)) {
            datasets.push({
                label: 'Power max',
                data: powerMaxs,
                borderColor: 'rgba(196, 92, 38, 0.35)',
                borderWidth: 1,
                borderDash: [4, 4],
                pointRadius: 0,
                tension: 0.2,
                fill: false,
                yAxisID: 'yW',
                spanGaps: true,
            });
            datasets.push({
                label: 'Power min',
                data: powerMins,
                borderColor: 'rgba(196, 92, 38, 0.35)',
                borderWidth: 1,
                borderDash: [4, 4],
                pointRadius: 0,
                tension: 0.2,
                fill: false,
                yAxisID: 'yW',
                spanGaps: true,
            });
        }
    }
    if (electrical && hasCurrent) {
        datasets.push({
            label: 'Current A',
            data: amps,
            borderColor: '#1f7a8c',
            backgroundColor: 'rgba(31, 122, 140, 0.12)',
            borderWidth: 2,
            pointRadius: points.length > 80 ? 0 : 2,
            tension: 0.25,
            fill: false,
            yAxisID: 'yA',
            spanGaps: true,
        });
    }
    if (electrical && hasVoltage) {
        datasets.push({
            label: 'Voltage V',
            data: volts,
            borderColor: '#6b5b95',
            backgroundColor: 'rgba(107, 91, 149, 0.12)',
            borderWidth: 2,
            pointRadius: points.length > 80 ? 0 : 2,
            tension: 0.25,
            fill: false,
            yAxisID: 'yV',
            spanGaps: true,
        });
    }

    const scales = electrical
        ? {
            x: {
                ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 8 },
                grid: { color: 'rgba(127,127,127,0.12)' },
            },
        }
        : {
        x: {
            ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 8 },
            grid: { color: 'rgba(127,127,127,0.12)' },
        },
        yTemp: {
            type: 'linear',
            position: 'left',
            title: { display: true, text: '°C', color: '#c45c26' },
            ticks: { color: '#c45c26' },
            grid: { color: 'rgba(127,127,127,0.12)' },
        },
    };
    if (!electrical && hasHumidity) {
        scales.yHum = {
            type: 'linear',
            position: 'right',
            min: 0,
            max: 100,
            title: { display: true, text: '% RH', color: '#1f7a8c' },
            ticks: { color: '#1f7a8c' },
            grid: { drawOnChartArea: false },
        };
    }
    if (electrical && hasPower) {
        scales.yW = {
            type: 'linear',
            position: 'left',
            title: { display: true, text: 'W', color: '#c45c26' },
            ticks: { color: '#c45c26' },
            grid: { color: 'rgba(127,127,127,0.12)' },
        };
    }
    if (electrical && hasCurrent) {
        scales.yA = {
            type: 'linear',
            position: 'right',
            title: { display: true, text: 'A', color: '#1f7a8c' },
            ticks: { color: '#1f7a8c' },
            grid: { drawOnChartArea: false },
        };
    }
    if (electrical && hasVoltage) {
        scales.yV = {
            type: 'linear',
            position: 'right',
            offset: true,
            title: { display: true, text: 'V', color: '#6b5b95' },
            ticks: { color: '#6b5b95' },
            grid: { drawOnChartArea: false },
        };
    }

    sensorHistoryChart = new Chart(els.sensorHistoryChart.getContext('2d'), {
        type: 'line',
        data: { labels, datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { boxWidth: 12, usePointStyle: true },
                },
                tooltip: {
                    callbacks: {
                        label(ctx) {
                            const v = ctx.parsed.y;
                            if (v == null || Number.isNaN(v)) return `${ctx.dataset.label}: —`;
                            const unit = sensorHistoryTooltipUnit(ctx.dataset.yAxisID);
                            return `${ctx.dataset.label}: ${v}${unit}`;
                        },
                    },
                },
            },
            scales,
        },
    });
}

function setupSensorHistoryUi() {
    document.querySelectorAll('[data-sensor-history-close]').forEach((el) => {
        el.addEventListener('click', closeSensorHistoryModal);
    });
    document.querySelectorAll('[data-sensor-range]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            sensorHistoryRange = btn.getAttribute('data-sensor-range') || '30d';
            const to = Math.floor(Date.now() / 1000);
            const from = to - sensorHistoryRangeSeconds(sensorHistoryRange);
            if (els.sensorHistoryFrom) els.sensorHistoryFrom.value = sensorHistoryDateInputValue(from);
            if (els.sensorHistoryTo) els.sensorHistoryTo.value = sensorHistoryDateInputValue(to);
            document.querySelectorAll('[data-sensor-range]').forEach((b) => {
                b.classList.toggle('is-active', b.getAttribute('data-sensor-range') === sensorHistoryRange);
            });
            await loadSensorHistoryChart();
        });
    });
    document.querySelectorAll('[data-sensor-bucket]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            sensorHistoryBucket = btn.getAttribute('data-sensor-bucket') || '30m';
            document.querySelectorAll('[data-sensor-bucket]').forEach((b) => {
                b.classList.toggle('is-active', b.getAttribute('data-sensor-bucket') === sensorHistoryBucket);
            });
            await loadSensorHistoryChart();
        });
    });
    els.sensorHistoryApply?.addEventListener('click', async () => {
        document.querySelectorAll('[data-sensor-range]').forEach((b) => b.classList.remove('is-active'));
        await loadSensorHistoryChart();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && els.sensorHistoryModal && !els.sensorHistoryModal.classList.contains('hidden')) {
            closeSensorHistoryModal();
        }
    });
}

function setupBatteryTempClick() {
    const open = () => {
        if (!lastBatteryCells.length && lastBatteryTempC == null) return;
        openBatteryCellsModal();
    };
    els.batteryTemp?.addEventListener('click', open);
    document.querySelectorAll('[data-battery-cells-close]').forEach((el) => {
        el.addEventListener('click', closeBatteryCellsModal);
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && els.batteryCellsModal && !els.batteryCellsModal.classList.contains('hidden')) {
            closeBatteryCellsModal();
        }
    });
}

function formatWifiNetwork(wifi) {
    if (!wifi?.available) return '—';
    const name = wifi.network_name || 'Unknown network';
    if (wifi.ip) return `${name} (${wifi.ip})`;
    return name;
}

function formatWifiSignal(wifi) {
    if (!wifi?.available || wifi.signal_percent == null) return '—';
    const label = wifi.signal_label ? ` (${wifi.signal_label})` : '';
    return `${wifi.signal_percent}%${label}`;
}

function formatWifiSecurity(wifi) {
    if (!wifi?.available) return '—';
    const parts = [];
    if (wifi.security) parts.push(wifi.security);
    if (wifi.saved === true) parts.push('saved');
    if (wifi.saved === false) parts.push('unsaved');
    return parts.length ? parts.join(' · ') : '—';
}

function formatWirelessCharge(diag) {
    const volts = diag?.wireless_charge_voltage;
    const amps = diag?.wireless_charge_current;
    if (volts == null && amps == null) return '—';
    if (volts != null && amps != null) {
        return `${Number(volts).toFixed(2)}V / ${Number(amps).toFixed(2)}A`;
    }
    if (volts != null) return `${Number(volts).toFixed(2)}V`;
    return `${Number(amps).toFixed(2)}A`;
}

function mowTrailLatLngs(data) {
    const raw = Array.isArray(data?.mow_trail) ? data.mow_trail : [];
    const out = [];
    for (const pt of raw) {
        if (!Array.isArray(pt) || pt.length < 2) continue;
        const lat = Number(pt[0]);
        const lon = Number(pt[1]);
        if (!Number.isFinite(lat) || !Number.isFinite(lon)) continue;
        out.push([lat, lon]);
    }
    return out;
}

function updateMowTrailOnMap(data) {
    if (!map) return;
    const latlngs = mowTrailLatLngs(data);
    if (latlngs.length < 2) {
        if (mowTrailLine) {
            map.removeLayer(mowTrailLine);
            mowTrailLine = null;
        }
        return;
    }
    if (!mowTrailLine) {
        // Above zone fills (blue wash hid the old pale trail); robot marker stays on top.
        mowTrailLine = L.polyline(latlngs, {
            color: '#e8912d',
            weight: 14,
            opacity: 0.9,
            lineCap: 'round',
            lineJoin: 'round',
            interactive: false,
        }).addTo(map);
    } else {
        mowTrailLine.setLatLngs(latlngs);
    }
    if (typeof mowTrailLine.bringToFront === 'function') {
        mowTrailLine.bringToFront();
    }
}

function updateRobotOnMap(data) {
    if (!map || !els.mapStatus) return;

    const lat = Number(data.latitude);
    const lon = Number(data.longitude);
    const fixQuality = Number(data.fix_quality ?? 0);
    const heading = Number(data.heading);
    const hasHeading = Number.isFinite(heading);
    const hasFix = Boolean(data.gps_valid) && Number.isFinite(lat) && Number.isFinite(lon);

    lastRobotFix = { lat, lon, gps_valid: hasFix };
    updateMowTrailOnMap(data);

    if (!hasFix) {
        updateMapStatus(`No GPS fix yet (fix_quality=${fixQuality}). Move outdoors and wait for RTK/GNSS lock.`);
        return;
    }

    if (!robotMarker) {
        robotMarker = L.circleMarker([lat, lon], {
            radius: 8,
            color: '#7ddea0',
            weight: 2,
            fillColor: '#3d9a5f',
            fillOpacity: 0.9,
        }).addTo(map);
    } else {
        robotMarker.setLatLng([lat, lon]);
    }

    if (hasHeading) {
        const tip = headingEndpoint(lat, lon, heading);
        if (!headingLine) {
            headingLine = L.polyline([[lat, lon], tip], {
                color: '#7ddea0',
                weight: 3,
                opacity: 0.9,
            }).addTo(map);
        } else {
            headingLine.setLatLngs([[lat, lon], tip]);
        }
    } else if (headingLine) {
        map.removeLayer(headingLine);
        headingLine = null;
    }

    if (robotMarker && typeof robotMarker.bringToFront === 'function') {
        robotMarker.bringToFront();
    }
    if (headingLine && typeof headingLine.bringToFront === 'function') {
        headingLine.bringToFront();
    }

    if (!mapHasCentered) {
        map.setView([lat, lon], 20);
        mapHasCentered = true;
    }

    const altitudeLabel = data.altitude != null ? `${Number(data.altitude).toFixed(1)}m` : 'n/a';
    const headingLabel = hasHeading ? ` | heading ${heading.toFixed(0)}°` : '';
    const trailPts = mowTrailLatLngs(data).length;
    const trailLabel = trailPts >= 2 ? ` | mow trail ${trailPts} pts` : '';
    updateMapStatus(
        `GPS locked (fix_quality=${fixQuality}) at ${lat.toFixed(6)}, ${lon.toFixed(6)} | altitude ${altitudeLabel}${headingLabel}${trailLabel}`
    );
}

async function loadSavedAreas(button = null) {
    if (!map || !areasLayer) return;
    setMapLoading(true);
    updateMapAreasStatus('Loading saved map areas...');

    try {
        const source = 'cloud';
        // Server may wait ~40s + one 25s retry for cloud get_map; keep the browser above that.
        const res = await fetchWithTimeout(`/api/map.php?source=${encodeURIComponent(source)}`, { cache: 'no-store' }, 110000);
        const data = await parseJsonResponse(res);
        if (!data.ok) {
            updateMapAreasStatus(`Saved areas unavailable: ${data.error || 'request failed'}`);
            showToast(data.error || 'Failed to load saved map areas', 'error');
            return;
        }

        const featureCollection = data.geojson || { type: 'FeatureCollection', features: [] };
        const features = Array.isArray(featureCollection.features) ? featureCollection.features : [];

        if (features.length > 0) {
            try {
                applyLoadedMapFeatures(features, {
                    meta: {
                        feature_count: features.length,
                        data_via: data.data_via || null,
                        gps_ref: data.gps_ref || null,
                    },
                });
            } catch (geoErr) {
                throw new Error(`Could not render map geometry: ${geoErr.message || 'invalid GeoJSON'}`);
            }
            saveMapCache(data, features);
            const via = data.data_via ? ` via ${data.data_via}` : '';
            const collisionText = mapNameCollisionWarning(features);
            if (collisionText) {
                updateMapAreasStatus(collisionText);
            } else {
                updateMapAreasStatus(`Live map loaded (${features.length} zone${features.length === 1 ? '' : 's'})${via}.`);
                showToast(data.note || 'Live map loaded', 'success');
            }
            if (mapEditMode) {
                copyFeaturesToDraft();
                hideOriginalMapLayers();
            }
            return;
        }

        const warning = (data.warnings && data.warnings[0]) || data.note || null;
        const probeHint = data.probes
            ? ` Probes: ${Object.entries(data.probes).map(([k, v]) => `${k}=${v.has_data ? 'data' : 'empty'}`).join(', ')}.`
            : '';
        if (data.status === 'empty') {
            const emptyMsg = probeHint.includes('get_map=data')
                ? 'Map data arrived but could not be drawn yet.'
                : 'No saved map areas returned yet.';
            updateMapAreasStatus(`${emptyMsg}${probeHint} Try cloud fallback in Settings, or create/save a map in the Yarbo app.`);
            showToast(data.note || (probeHint.includes('get_map=data') ? 'Could not draw map areas' : 'No saved map data yet'), 'error');
        } else if (data.status === 'structured_no_geometry') {
            updateMapAreasStatus(`Map data returned but no drawable geometry detected yet.${probeHint}`);
            showToast(warning || 'Map data found but not drawable yet', 'error');
        } else {
            updateMapAreasStatus((warning || 'Saved areas not available on this mower/firmware.') + probeHint);
            showToast(warning || 'Saved area extraction not supported yet', 'error');
        }
    } catch (err) {
        const aborted = isAbortError(err);
        const text = aborted
            ? 'Map load timed out. Wait until the robot is idle after an app edit, then try again.'
            : `Saved areas request failed: ${err.message || 'network error'}`;
        updateMapAreasStatus(text);
        showToast(text, 'error');
    } finally {
        setMapLoading(false);
    }
}

function hideToast() {
    clearTimeout(toastTimer);
    toastTimer = null;
    if (els.toast) {
        els.toast.classList.add('hidden');
        els.toast.removeAttribute('title');
        els.toast.setAttribute('role', 'status');
    }
}

function showToast(message, type = 'success') {
    if (!els.toast) return;
    const sticky = type === 'error';
    els.toast.textContent = message;
    els.toast.className = sticky ? `toast ${type} toast-sticky` : `toast ${type}`;
    els.toast.classList.remove('hidden');
    els.toast.setAttribute('role', sticky ? 'alert' : 'status');
    els.toast.title = sticky ? 'Click to dismiss' : '';
    clearTimeout(toastTimer);
    toastTimer = null;
    // Errors stay until clicked so long Matter/diag messages can be read or copied.
    if (!sticky) {
        toastTimer = setTimeout(hideToast, 3000);
    }
}

els.toast?.addEventListener('click', () => {
    hideToast();
});

function gatewayHtmlError(status, text) {
    const body = String(text || '');
    const lower = body.toLowerCase();
    const looksHtml = body.trimStart().startsWith('<')
        || lower.includes('<!doctype')
        || lower.includes('no-js ie6 oldie')
        || lower.includes('cloudflare');
    if (!looksHtml && status < 500) {
        return null;
    }
    if (status === 524 || lower.includes('524') || lower.includes('a timeout occurred')) {
        return 'Panel gateway timed out (524). Retrying…';
    }
    if (status === 504 || lower.includes('504') || lower.includes('gateway time-out')
        || lower.includes('gateway timeout')) {
        return 'Panel gateway timed out (504). Retrying…';
    }
    if (status === 502 || lower.includes('bad gateway')) {
        return 'Panel gateway error (502). Retrying…';
    }
    if (status === 503 || lower.includes('service unavailable')) {
        return 'Panel temporarily unavailable (503). Retrying…';
    }
    if (looksHtml && status >= 500) {
        return `Panel gateway error (${status}). Retrying…`;
    }
    return null;
}

function isGatewayTimeoutError(message) {
    const lower = String(message || '').toLowerCase();
    return lower.includes('panel gateway timed out')
        || lower.includes('gateway time-out')
        || lower.includes('gateway timeout')
        || (lower.includes('524') && (lower.includes('gateway') || lower.includes('timeout') || lower.includes('non-json') || lower.includes('<!doctype')))
        || (lower.includes('504') && (lower.includes('gateway') || lower.includes('non-json') || lower.includes('<!doctype')))
        || (lower.includes('502') && lower.includes('gateway'))
        || (lower.includes('503') && lower.includes('unavailable'));
}

const VESTABOARD_CACHE_KEY = 'yarbo_vestaboard_preview_v1';

function cacheVestaboardPreview(board) {
    if (!board || board.enabled === false) return;
    if (!Array.isArray(board.lines) && !Array.isArray(board.codes)) return;
    try {
        sessionStorage.setItem(VESTABOARD_CACHE_KEY, JSON.stringify({
            lines: board.lines || [],
            codes: board.codes || [],
            last_sent_at: board.last_sent_at || null,
            at: Date.now(),
        }));
    } catch {
        // ignore quota / private mode
    }
}

function restoreVestaboardPreviewCache() {
    if (!els.vestaboardBoard) return false;
    try {
        const raw = sessionStorage.getItem(VESTABOARD_CACHE_KEY);
        if (!raw) return false;
        const cached = JSON.parse(raw);
        if (!cached || (!Array.isArray(cached.lines) && !Array.isArray(cached.codes))) return false;
        const hasContent = (cached.lines || []).some((line) => String(line || '').trim() !== '')
            || (cached.codes || []).some((row) => Array.isArray(row) && row.some((c) => Number(c) > 0));
        if (!hasContent) return false;
        renderVestaboardPreview(cached.lines, els.vestaboardBoard, cached.codes);
        if (els.vestaboardUpdatedAt && cached.last_sent_at) {
            const rel = formatTimeAgo(cached.last_sent_at);
            els.vestaboardUpdatedAt.textContent = rel.text;
            els.vestaboardUpdatedAt.title = rel.title;
        }
        return true;
    } catch {
        return false;
    }
}

async function parseJsonResponse(res) {
    const text = await res.text();
    if (!text) {
        throw new Error(`Empty response from server (${res.status})`);
    }
    try {
        return JSON.parse(text);
    } catch {
        const gateway = gatewayHtmlError(res.status, text);
        if (gateway) {
            throw new Error(gateway);
        }
        const snippet = text.replace(/\s+/g, ' ').trim().slice(0, 140);
        throw new Error(`Server returned non-JSON (${res.status}): ${snippet || 'no body'}`);
    }
}

function setCloudTestResult(message, type = null) {
    if (!els.settingsCloudResult) return;
    if (!message) {
        els.settingsCloudResult.textContent = '';
        els.settingsCloudResult.className = 'settings-cloud-result hidden';
        return;
    }
    els.settingsCloudResult.textContent = message;
    els.settingsCloudResult.className = `settings-cloud-result ${type || ''}`.trim();
    els.settingsCloudResult.classList.remove('hidden');
    els.settingsCloudResult.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
}

function setConnectionTestResult(message, type = null) {
    if (!els.settingsConnectionResult) return;
    if (!message) {
        els.settingsConnectionResult.textContent = '';
        els.settingsConnectionResult.className = 'settings-cloud-result hidden';
        return;
    }
    els.settingsConnectionResult.textContent = message;
    els.settingsConnectionResult.className = `settings-cloud-result ${type || ''}`.trim();
    els.settingsConnectionResult.classList.remove('hidden');
    els.settingsConnectionResult.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
}

function formatDiagnosticsSteps(steps) {
    if (!steps || typeof steps !== 'object') return '';
    const order = ['tcp', 'mqtt_connect', 'telemetry', 'cloud_sdk'];
    return order
        .filter((key) => steps[key])
        .map((key) => {
            const step = steps[key];
            const icon = step.ok ? '✓' : '✗';
            return `${icon} ${step.label}: ${step.message}`;
        })
        .join('\n');
}

function formatConnectionError(message) {
    if (!message) return message;
    const lower = message.toLowerCase();
    // Only rewrite real gateway/proxy failures — do not treat every "Retrying…"
    // client timeout as a Funnel 504 (that made offline Yarbo look like a gateway outage).
    if (
        lower.includes('panel gateway timed out')
        || lower.includes('non-json (504)')
        || lower.includes('gateway time-out')
        || lower.includes('gateway timeout')
        || (lower.includes('504') && (lower.includes('gateway') || lower.includes('<!doctype') || lower.includes('ie6 oldie')))
    ) {
        return 'Panel gateway timed out (504). Retrying…';
    }
    if (lower.includes('connection refused') || message.includes('[111]')) {
        return 'Cannot reach Yarbo cloud MQTT. Check internet on this panel and the account email/password under Settings → Yarbo.';
    }
    if (lower.includes('no route to host') || message.includes('[113]')) {
        return 'Cannot reach Yarbo cloud hosts. Check internet/DNS on this panel, then confirm Settings → Yarbo email and password.';
    }
    if (lower.includes('network is unreachable') || message.includes('[101]')) {
        return 'No network route to Yarbo cloud. Check internet on this panel.';
    }
    if (
        lower.includes('telemetry_timeout')
        || lower.includes('no telemetry received')
        || lower.includes('no data_feedback response')
        || lower.includes('get_device_msg')
        || lower.includes('cloud mqtt connected but the robot did not reply')
        || lower.includes('connected to the yarbo mqtt broker but the robot did not respond')
    ) {
        return 'Cloud MQTT connected but the robot did not reply. Check the serial in Settings → Yarbo and that the robot is online in the Yarbo app.';
    }
    // Client abort of /api/status.php — not a bad Yarbo password (Test cloud can still pass).
    if (
        lower.includes('yarbo status timed out')
        || lower.includes('status timed out')
        || lower.includes('panel is busy')
    ) {
        return 'Panel status is slow right now. Retrying…';
    }
    if (
        (lower.includes('timed out') || lower.includes('timeout'))
        && (
            lower.includes('login')
            || lower.includes('cognito')
            || lower.includes('password')
            || lower.includes('mqtt broker')
            || lower.includes('cloud mqtt')
            || lower.includes('cloud login')
        )
    ) {
        return 'Yarbo cloud login or MQTT timed out. Check internet access and the email/password under Settings → Yarbo.';
    }
    if (lower.includes('establishing a connection to the mqtt broker failed') || lower.includes('cloud mqtt')) {
        return 'Cannot connect to Yarbo cloud MQTT. Check Settings → Yarbo account login and serial.';
    }
    return message;
}

function yarboModuleEnabled() {
    if (lastHub?.modules && typeof lastHub.modules === 'object') {
        return Boolean(lastHub.modules.yarbo);
    }
    const ids = Array.isArray(lastHub?.enabled) ? lastHub.enabled.map((m) => m.id) : [];
    if (ids.length) {
        return ids.includes('yarbo');
    }
    return document.documentElement.getAttribute('data-yarbo-module') !== '0';
}

function setError(message) {
    if (message && !yarboModuleEnabled()) {
        message = null;
    }
    if (message) {
        els.errorBanner.textContent = formatConnectionError(message);
        els.errorBanner.classList.remove('hidden');
    } else {
        els.errorBanner.classList.add('hidden');
    }
}

function applyConnectionWarnings(data) {
    const hasHub = data?.hub != null;
    const rows = Array.isArray(data?.hub?.connection_warnings)
        ? data.hub.connection_warnings
        : [];
    const messages = rows
        .map((row) => String(row?.message || '').trim())
        .filter(Boolean);
    if (els.credentialBanner) {
        if (messages.length) {
            els.credentialBanner.textContent = messages.join('\n');
            els.credentialBanner.classList.remove('hidden');
        } else if (hasHub) {
            els.credentialBanner.textContent = '';
            els.credentialBanner.classList.add('hidden');
        }
    }
    const byId = {};
    rows.forEach((row) => {
        if (row?.id) byId[row.id] = String(row.message || '').trim();
    });
    applySettingsHealthHint('settings-powerwall-health', byId.powerwall || data?.powerwall?.connection_warning);
    applySettingsHealthHint('settings-lymow-health', byId.lymow || data?.lymow?.connection_warning);
    applySettingsHealthHint('settings-unifi-health', byId.unifi || data?.unifi?.connection_warning);
    applySettingsHealthHint('settings-vestaboard-health', byId.vestaboard || data?.vestaboard?.connection_warning);
}

function applySettingsHealthHint(id, message) {
    const el = document.getElementById(id);
    if (!el) return;
    const text = String(message || '').trim();
    el.textContent = text;
    el.classList.toggle('hidden', text === '');
    el.classList.toggle('settings-health-warn', text !== '');
}

function noteCommandQuiet(ms = COMMAND_QUIET_MS) {
    commandQuietUntil = Date.now() + ms;
}

function formatUpdatedAt(iso) {
    if (!iso) return 'never';
    try {
        return new Date(iso).toLocaleString();
    } catch {
        return iso;
    }
}

function formatTimeAgo(iso) {
    if (!iso) return { text: 'never', title: '' };
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return { text: 'never', title: String(iso) };
    const secs = Math.max(0, Math.round((Date.now() - date.getTime()) / 1000));
    let text = 'just now';
    if (secs >= 30 && secs < 90) text = '1 minute ago';
    else if (secs >= 90 && secs < 3600) text = `${Math.round(secs / 60)} minutes ago`;
    else if (secs >= 3600 && secs < 5400) text = '1 hour ago';
    else if (secs >= 5400 && secs < 86400) text = `${Math.round(secs / 3600)} hours ago`;
    else if (secs >= 86400 && secs < 172800) text = '1 day ago';
    else if (secs >= 172800) text = `${Math.round(secs / 86400)} days ago`;
    return { text, title: date.toLocaleString() };
}

function batteryLevelName(percent, chargingLabel) {
    if (chargingLabel === 'Full') return 'green';
    if (percent == null || percent === '') return '';
    const n = Number(percent);
    if (!Number.isFinite(n)) return '';
    if (n >= 60) return 'green';
    if (n >= 40) return 'yellow';
    if (n >= 20) return 'orange';
    return 'red';
}

function applyBatteryLevel(el, percent, chargingLabel) {
    if (!el) return;
    const level = batteryLevelName(percent, chargingLabel);
    el.className = level ? `value battery-level battery-level--${level}` : 'value';
}

function looksLikeRobotSerial(name, serial) {
    const value = typeof name === 'string' ? name.trim() : '';
    if (!value) return false;
    const sn = typeof serial === 'string' ? serial.trim() : '';
    if (sn && value.toLowerCase() === sn.toLowerCase()) return true;
    return /^[0-9]{8}[0-9A-Za-z]{8}$/.test(value) || /^[0-9A-Fa-f]{8,}$/.test(value);
}

function applyPanelTitle(hub) {
    const title = String(hub?.panel_title || '').trim() || 'Control Panel';
    const h1 = document.getElementById('panel-title');
    if (h1) h1.textContent = title;
    document.title = title;
}

function applyDeviceNameSubtitle() {
    if (!els.robotName) return;
    const serial = els.settingsSerial?.value.trim() || '';
    let show = '';
    if (activeModuleId === 'yarbo') {
        show = yarboDeviceName;
        if (looksLikeRobotSerial(show, serial)) show = '';
    } else if (activeModuleId === 'lymow') {
        show = lymowPageName;
    }
    const visible = Boolean(show);
    els.robotName.textContent = visible ? show : '';
    els.robotName.classList.toggle('hidden', !visible);
}

function applyLymowDeviceName() {
    if (!els.lymowDeviceName) return;
    const show = lymowPageName;
    els.lymowDeviceName.textContent = show;
    els.lymowDeviceName.classList.toggle('hidden', !show);
}

function applyRobotNameSubtitle(name) {
    yarboDeviceName = typeof name === 'string' ? name.trim() : '';
    applyDeviceNameSubtitle();
}

function rememberHub(hub) {
    if (hub && hub.modules && typeof hub.modules === 'object') {
        lastHub = hub;
    }
}

function moduleListWithCctv(enabled) {
    const list = Array.isArray(enabled) ? enabled.slice() : [];
    if (list.some((m) => m && m.id === 'unifi') && !list.some((m) => m && m.id === 'cctv')) {
        const at = list.findIndex((m) => m && m.id === 'unifi');
        list.splice(at + 1, 0, { id: 'cctv', label: 'CCTV' });
    }
    return list;
}

function applyModuleSwitcher(hub) {
    if (!hub) return [];
    rememberHub(hub);
    const enabled = moduleListWithCctv(hub.enabled);
    const ids = enabled.map((m) => m.id);
    if (els.moduleSwitcher) {
        els.moduleSwitcher.classList.toggle('hidden', ids.length < 2);
        els.moduleSwitcher.innerHTML = enabled.map((m) => (
            `<button type="button" class="module-switcher-btn" data-module-id="${m.id}">${m.label}</button>`
        )).join('');
    }
    applyPanelTitle(hub);
    let active = localStorage.getItem(ACTIVE_MODULE_KEY) || hub.active_module || ids[0] || 'yarbo';
    if (!ids.includes(active)) active = ids[0] || 'yarbo';
    setActiveModule(active, false);
    if (!ids.includes('yarbo')) {
        setError(null);
    }
    return ids;
}

function formatHealthMs(value) {
    if (value == null || Number.isNaN(Number(value))) return '—';
    return `${Math.max(0, Math.round(Number(value)))} ms`;
}

let hostResourcesTimer = null;
let hostResourcesBusy = false;

function formatHostCpu(host) {
    if (!host) return '—';
    if (host.cpu_pct != null && !Number.isNaN(Number(host.cpu_pct))) {
        const pct = Math.max(0, Math.min(100, Number(host.cpu_pct)));
        const cores = Math.max(1, Number(host.cores) || 1);
        return `${pct.toFixed(pct >= 10 ? 0 : 1)}% · ${cores} core${cores === 1 ? '' : 's'}`;
    }
    if (host.load_1 != null && !Number.isNaN(Number(host.load_1))) {
        const cores = Math.max(1, Number(host.cores) || 1);
        return `load ${Number(host.load_1).toFixed(2)} / ${cores}`;
    }
    return '—';
}

function formatHostRam(host) {
    if (!host || host.mem_used_mb == null || host.mem_total_mb == null) return '—';
    const used = Math.max(0, Math.round(Number(host.mem_used_mb)));
    const total = Math.max(0, Math.round(Number(host.mem_total_mb)));
    const pct = host.mem_used_pct != null ? Math.round(Number(host.mem_used_pct)) : null;
    return pct == null ? `${used} / ${total} MB` : `${used} / ${total} MB · ${pct}%`;
}

function applyHostResources(host) {
    if (!els.hostResourcesCpu && !els.hostResourcesRam && !els.hostResourcesSpare) return;
    if (els.hostResourcesCpu) els.hostResourcesCpu.textContent = formatHostCpu(host);
    if (els.hostResourcesRam) els.hostResourcesRam.textContent = formatHostRam(host);
    const level = String(host?.level || 'unknown');
    if (els.hostResourcesSpare) {
        els.hostResourcesSpare.textContent = host?.label || '—';
        els.hostResourcesSpare.dataset.level = level;
    }
    if (els.settingsHostResources) {
        els.settingsHostResources.dataset.level = level;
    }
    if (els.hostResourcesDetail) {
        els.hostResourcesDetail.textContent = host?.detail || 'Could not read CPU/RAM on this host.';
        els.hostResourcesDetail.dataset.level = level;
    }
}

async function loadHostResources({ silent = false } = {}) {
    if (hostResourcesBusy) return;
    hostResourcesBusy = true;
    try {
        const res = await fetchWithTimeout('/api/update.php?action=host', { cache: 'no-store' }, 6000);
        const data = await parseJsonResponse(res);
        if (data?.ok !== false) {
            applyHostResources(data);
        } else if (!silent && els.hostResourcesDetail) {
            els.hostResourcesDetail.textContent = data?.error || 'Could not read host resources.';
        }
    } catch (err) {
        if (!silent && els.hostResourcesDetail) {
            els.hostResourcesDetail.textContent = err.message || 'Could not read host resources.';
        }
    } finally {
        hostResourcesBusy = false;
    }
}

function stopHostResourcesPolling() {
    if (hostResourcesTimer) {
        clearInterval(hostResourcesTimer);
        hostResourcesTimer = null;
    }
}

function startHostResourcesPolling() {
    stopHostResourcesPolling();
    loadHostResources({ silent: true });
    hostResourcesTimer = setInterval(() => {
        if (!settingsModalOpen) {
            stopHostResourcesPolling();
            return;
        }
        const active = document.querySelector('[data-settings-pane="updates"].is-active');
        if (!active) {
            stopHostResourcesPolling();
            return;
        }
        loadHostResources({ silent: true });
    }, 10000);
}

function applyPanelHealth(data, clientRttMs = null) {
    if (clientRttMs != null) {
        lastStatusClientRttMs = clientRttMs;
    }
    const timing = data?.timing || {};
    const health = data?.panel_health || {};
    if (els.panelHealthTotal) {
        els.panelHealthTotal.textContent = formatHealthMs(timing.total_ms);
    }
    if (els.panelHealthRtt) {
        els.panelHealthRtt.textContent = formatHealthMs(lastStatusClientRttMs);
    }
    if (els.panelHealthPing) {
        els.panelHealthPing.textContent = formatHealthMs(timing.ping_ms);
    }
    if (els.panelHealthTelemetry) {
        els.panelHealthTelemetry.textContent = formatHealthMs(timing.telemetry_ms);
    }
    if (els.panelHealthExtras) {
        els.panelHealthExtras.textContent = formatHealthMs(timing.extras_ms);
    }
    if (els.panelHealthCache) {
        if (data?.ok && data?.cached) {
            const age = data.cache_age_s;
            els.panelHealthCache.textContent = age == null ? 'cached' : `cached · ${age}s`;
        } else if (data?.cooldown) {
            els.panelHealthCache.textContent = 'miss cooldown';
        } else if (data?.ok === false && (data?.stage === 'telemetry' || data?.stage === 'mqtt' || data?.stage === 'agent')) {
            els.panelHealthCache.textContent = 'empty / offline';
        } else if (data?.ok) {
            els.panelHealthCache.textContent = 'live';
        } else {
            els.panelHealthCache.textContent = '—';
        }
    }
    if (els.panelHealthWatcher) {
        if (health.watcher_ok === true) {
            const age = health.watcher_age_s;
            els.panelHealthWatcher.textContent = age == null ? 'ok' : `ok · ${age}s`;
        } else if (health.watcher_ok === false) {
            const age = health.watcher_age_s;
            els.panelHealthWatcher.textContent = age == null ? 'idle' : `idle · ${age}s`;
        } else if (data?.vestaboard?.watcher_ok === true) {
            els.panelHealthWatcher.textContent = 'ok';
        } else if (data?.vestaboard?.watcher_ok === false) {
            els.panelHealthWatcher.textContent = 'idle';
        } else {
            els.panelHealthWatcher.textContent = '—';
        }
    }
    if (els.panelHealthStage) {
        if (data?.ok) {
            els.panelHealthStage.textContent = data.cached ? 'ok · cache' : 'ok';
        } else {
            els.panelHealthStage.textContent = data?.stage || '—';
        }
    }
}

function applyYarboOfflineHint(data) {
    if (hasStatusSnapshot || data?.ok || !els.state) return;
    const stage = String(data?.stage || '');
    if (stage === 'telemetry' || stage === 'mqtt' || stage === 'agent') {
        els.state.textContent = 'Offline';
        els.state.className = 'value badge';
        if (els.updatedAt) {
            const err = String(data?.error || '').trim();
            els.updatedAt.textContent = err || 'waiting for Yarbo…';
        }
    }
}

function applyHubFromStatus(data) {
    applyPanelHealth(data);
    if (data?.weather) renderPanelWeather(data.weather);
    const hub = data?.hub;
    if (!hub) {
        applyConnectionWarnings(data);
        return;
    }
    applyConnectionWarnings(data);
    const ids = applyModuleSwitcher(hub);
    updatePowerwallDashboard(data.powerwall);
    updateLymowDashboard(data.lymow);
    if (ids.includes('home') && !homeStateTimer && !homeLoadBusy && !homePollBlocked() && !homeManageOpen) {
        loadHomeDashboard();
    }
    if (ids.includes('unifi') && activeModuleId === 'unifi' && !settingsModalOpen) {
        loadUnifiDashboard({ silent: true });
    }
    // Prefer fresh status radio over a stale local Idle snapshot — other phones/tablets
    // only learn about Play/Stop through this path once their local poll has gone Idle.
    const remoteRadio = data?.unifi && Object.prototype.hasOwnProperty.call(data.unifi, 'radio')
        ? data.unifi.radio
        : null;
    if (remoteRadio && Date.now() >= radioLocalCommandUntil) {
        if (!unifiDash) unifiDash = {};
        unifiDash.radio = remoteRadio;
        if (Object.prototype.hasOwnProperty.call(data.unifi, 'speakers_enabled')) {
            unifiDash.speakers_enabled = data.unifi.speakers_enabled;
        }
    }
    syncRadioPlayerChrome({
        unifiModuleOn: ids.includes('unifi'),
        speakersEnabled: unifiSpeakersEnabled(unifiDash || data?.unifi || {}),
        radio: pickRadioState(remoteRadio),
    });
    if (data.vestaboard) {
        applyVestaboardLiveSwitch(data);
    }
}

function setActiveModule(id, persist = true) {
    const enabledIds = Array.isArray(lastHub?.enabled)
        ? moduleListWithCctv(lastHub.enabled).map((m) => m.id)
        : null;
    let moduleId = id || 'yarbo';
    if (enabledIds && enabledIds.length && !enabledIds.includes(moduleId)) {
        moduleId = enabledIds[0];
    }
    const prevModuleId = activeModuleId;
    activeModuleId = moduleId;
    if (persist) {
        try { localStorage.setItem(ACTIVE_MODULE_KEY, moduleId); } catch { /* ignore */ }
    }
    document.body.classList.toggle('cctv-open', moduleId === 'cctv');
    document.querySelectorAll('#panel-sections .panel-section[data-module]').forEach((section) => {
        const owner = section.getAttribute('data-module');
        const ownerOn = !enabledIds || owner === 'shared' || enabledIds.includes(owner);
        const show = (owner === 'shared' && moduleId !== 'cctv') || (owner === moduleId && ownerOn);
        section.classList.toggle('module-pane-hidden', !show);
    });
    els.moduleSwitcher?.querySelectorAll('[data-module-id]').forEach((btn) => {
        btn.classList.toggle('is-active', btn.getAttribute('data-module-id') === moduleId);
    });
    applyDeviceNameSubtitle();
    if (moduleId === 'lymow') {
        if (prevModuleId !== 'lymow') {
            startLymowCamera();
            startLymowCloudPoll();
            if (!lymowZones.length) refreshLymowZones(false);
        }
    } else {
        stopLymowCamera();
        stopLymowCloudPoll();
    }
    if (moduleId === 'unifi') {
        // Hub status re-applies the module every few seconds — do not rebuild the UniFi
        // dashboard (and Speakers ticks) on each poll when we are already here.
        if (prevModuleId !== 'unifi' || !unifiPollTimer) {
            startUnifiPoll();
        }
    } else {
        stopUnifiPoll();
    }
    if (moduleId === 'cctv') {
        if (prevModuleId !== 'cctv') startCctvWall();
    } else if (prevModuleId === 'cctv') {
        stopCctvWall();
    }
}

let cctvOrder = [];
let cctvBigId = '';
let cctvRefreshSeq = 0;
let cctvSnapTimer = 0;
let cctvSnapBusy = 0;
let cctvSnapCursor = 0;
const CCTV_SNAP_PARALLEL = 1;
const CCTV_SNAP_EVERY_MS = 5000;
const CCTV_BIG_EVERY_MS = 1000;

function cctvSnapSrc(id, fresh) {
    const extra = fresh ? '&fresh=1' : '';
    return `/api/unifi.php?action=snapshot&id=${encodeURIComponent(id)}${extra}&r=${Date.now()}`;
}

function stopServerPictures() {
    fetch('/api/unifi.php?action=stop_pictures', { cache: 'no-store', keepalive: true }).catch(() => {});
}

function cctvOrdered(cameras, order) {
    const list = Array.isArray(cameras) ? cameras.filter((cam) => cam && cam.id) : [];
    const byId = new Map(list.map((cam) => [cam.id, cam]));
    const out = [];
    (Array.isArray(order) ? order : []).forEach((id) => {
        const cam = byId.get(id);
        if (!cam) return;
        out.push(cam);
        byId.delete(id);
    });
    byId.forEach((cam) => out.push(cam));
    return out;
}

function stopCctvSnapshots() {
    if (cctvSnapTimer) {
        window.clearInterval(cctvSnapTimer);
        cctvSnapTimer = 0;
    }
    cctvSnapBusy = 0;
    cctvSnapCursor = 0;
}

function releaseCctvBlobs() {
    document.querySelectorAll('#cctv-grid [data-cctv-id]').forEach((tile) => {
        const prev = tile.dataset.cctvBlob || '';
        if (prev) URL.revokeObjectURL(prev);
        delete tile.dataset.cctvBlob;
    });
}

function cctvQueueSnapshot(tile, allowBig = false) {
    if (!tile || tile.dataset.cctvBusy === '1' || activeModuleId !== 'cctv') return false;
    if (tile.classList.contains('is-big') && !allowBig) return false;
    const id = tile.getAttribute('data-cctv-id') || '';
    const img = tile.querySelector('img');
    if (!id || !img) return false;
    const big = tile.classList.contains('is-big');
    tile.dataset.cctvBusy = '1';
    cctvSnapBusy += 1;
    const req = String(Date.now()) + ':' + id;
    tile.dataset.cctvReq = req;
    const finish = () => {
        tile.dataset.cctvSnapAt = String(Date.now());
        tile.dataset.cctvBusy = '';
        cctvSnapBusy = Math.max(0, cctvSnapBusy - 1);
    };
    fetch(cctvSnapSrc(id, big), { cache: 'no-store' })
        .then((res) => {
            if (!res.ok) throw new Error('snapshot');
            return res.blob();
        })
        .then((blob) => {
            if (tile.dataset.cctvReq !== req || !tile.isConnected || activeModuleId !== 'cctv') return;
            if (!allowBig && tile.classList.contains('is-big')) return;
            const url = URL.createObjectURL(blob);
            const probe = new Image();
            probe.onload = () => {
                if (tile.dataset.cctvReq !== req || !tile.isConnected || activeModuleId !== 'cctv') {
                    URL.revokeObjectURL(url);
                    return;
                }
                if (!allowBig && tile.classList.contains('is-big')) {
                    URL.revokeObjectURL(url);
                    return;
                }
                const dataUrl = jpegDataUrlFromImage(probe);
                URL.revokeObjectURL(url);
                if (!dataUrl) return;
                tile.style.backgroundImage = `url("${dataUrl}")`;
                tile.style.backgroundSize = 'cover';
                tile.style.backgroundPosition = 'center';
                tile.style.backgroundRepeat = 'no-repeat';
                img.classList.remove('is-still-shown');
                img.onload = () => showDecodedStill(img);
                img.src = dataUrl;
                const prev = tile.dataset.cctvBlob || '';
                if (prev.startsWith('blob:')) URL.revokeObjectURL(prev);
                delete tile.dataset.cctvBlob;
            };
            probe.onerror = () => URL.revokeObjectURL(url);
            probe.src = url;
        })
        .catch(() => { /* Keep the picture already on the tile. */ })
        .finally(finish);
    return true;
}

function cctvSnapDue(tile, everyMs, now) {
    if (tile.dataset.cctvBusy === '1') return false;
    const last = Number(tile.dataset.cctvSnapAt || 0);
    return now - last >= everyMs;
}

function cctvSnapTick() {
    if (activeModuleId !== 'cctv' || cctvSnapBusy >= CCTV_SNAP_PARALLEL) return;
    const tiles = [...document.querySelectorAll('#cctv-grid [data-cctv-id]')];
    if (!tiles.length) return;
    const now = Date.now();
    const big = tiles.find((tile) => tile.classList.contains('is-big'));
    if (big && cctvSnapDue(big, CCTV_BIG_EVERY_MS, now)) {
        cctvQueueSnapshot(big, true);
        return;
    }
    for (let i = 0; i < tiles.length; i += 1) {
        const tile = tiles[cctvSnapCursor % tiles.length];
        cctvSnapCursor = (cctvSnapCursor + 1) % tiles.length;
        if (tile.classList.contains('is-big') || !cctvSnapDue(tile, CCTV_SNAP_EVERY_MS, now)) continue;
        cctvQueueSnapshot(tile);
        return;
    }
}

function startCctvSnapshots() {
    cctvSnapTick();
    if (cctvSnapTimer) return;
    cctvSnapTimer = window.setInterval(cctvSnapTick, 250);
}

function cctvPlayStream(tile) {
    if (!tile) return;
    tile.dataset.cctvSnapAt = '';
    cctvQueueSnapshot(tile, true);
}

function renderCctvGrid(cameras, order) {
    const grid = document.getElementById('cctv-grid');
    const hint = document.getElementById('cctv-hint');
    if (!grid || activeModuleId !== 'cctv') return;
    const list = cctvOrdered(cameras, order);
    if (hint) {
        hint.textContent = list.length
            ? 'Drag a picture to move it. Click it to fill the screen.'
            : 'No Protect cameras yet.';
    }
    const want = list.map((cam) => cam.id).join('\n');
    const have = [...grid.querySelectorAll('[data-cctv-id]')].map((el) => el.getAttribute('data-cctv-id')).join('\n');
    if (want === have) {
        grid.querySelectorAll('[data-cctv-id]').forEach((tile) => {
            const id = tile.getAttribute('data-cctv-id') || '';
            tile.classList.toggle('is-big', cctvBigId !== '' && id === cctvBigId);
        });
        document.body.classList.toggle('cctv-big', cctvBigId !== '');
        startCctvSnapshots();
        return;
    }
    grid.innerHTML = list.map((cam) => {
        const name = String(cam.name || 'Camera');
        const id = String(cam.id);
        const big = id === cctvBigId ? ' is-big' : '';
        return `<article class="cctv-tile${big}" data-cctv-id="${escapeHtml(id)}">
            <img alt="" draggable="false">
            <span class="cctv-name">${escapeHtml(name)}</span>
            <button type="button" class="btn btn-secondary cctv-close">Close</button>
        </article>`;
    }).join('');
    document.body.classList.toggle('cctv-big', cctvBigId !== '');
    const bigTile = cctvBigId ? grid.querySelector('.is-big') : null;
    if (bigTile) cctvPlayStream(bigTile);
    startCctvSnapshots();
}

function setCctvBig(id) {
    const next = id || '';
    cctvBigId = next;
    document.body.classList.toggle('cctv-big', next !== '');
    document.querySelectorAll('#cctv-grid [data-cctv-id]').forEach((tile) => {
        const mine = tile.getAttribute('data-cctv-id') || '';
        const big = next !== '' && mine === next;
        const was = tile.classList.contains('is-big');
        tile.classList.toggle('is-big', big);
        const img = tile.querySelector('img');
        if (!img) return;
        if (big) {
            cctvPlayStream(tile);
        } else if (was) {
            img.onerror = null;
            img.removeAttribute('src');
            tile.dataset.cctvBusy = '';
            cctvQueueSnapshot(tile);
        }
    });
}

async function saveCctvOrder() {
    const ids = [...document.querySelectorAll('#cctv-grid [data-cctv-id]')]
        .map((el) => el.getAttribute('data-cctv-id') || '')
        .filter(Boolean);
    cctvOrder = ids;
    if (unifiDash) {
        unifiDash.config = { ...(unifiDash.config || {}), cctv_order: ids.slice() };
    }
    try {
        const data = await unifiApi({ action: 'cctv_order', ids });
        if (!data?.ok || !Array.isArray(data.cctv_order)) return;
        cctvOrder = data.cctv_order;
        if (unifiDash?.config) unifiDash.config.cctv_order = data.cctv_order;
    } catch {
        /* The pictures stay where they were dropped. */
    }
}

function stopCctvWall() {
    cctvRefreshSeq += 1;
    cctvBigId = '';
    document.body.classList.remove('cctv-big');
    stopCctvSnapshots();
    stopServerPictures();
    document.querySelectorAll('#cctv-grid .is-big').forEach((tile) => tile.classList.remove('is-big'));
    document.querySelectorAll('#cctv-grid [data-cctv-id]').forEach((tile) => {
        tile.dataset.cctvBusy = '';
    });
    releaseCctvBlobs();
    document.querySelectorAll('#cctv-grid img').forEach((img) => {
        img.onerror = null;
        img.removeAttribute('src');
    });
}

async function startCctvWall() {
    const seq = ++cctvRefreshSeq;
    let cameras = Array.isArray(unifiDash?.cameras) ? unifiDash.cameras : [];
    let order = Array.isArray(unifiDash?.config?.cctv_order) ? unifiDash.config.cctv_order : cctvOrder;
    try {
        const res = await fetch('/api/unifi.php?action=status', { cache: 'no-store' });
        const data = await res.json();
        if (seq !== cctvRefreshSeq || activeModuleId !== 'cctv') return;
        if (data && Array.isArray(data.cameras)) {
            unifiDash = { ...(unifiDash || {}), ...data };
            cameras = data.cameras;
            if (Array.isArray(data.config?.cctv_order)) order = data.config.cctv_order;
        }
    } catch {
        /* Keep the camera list already on the page. */
    }
    if (seq !== cctvRefreshSeq || activeModuleId !== 'cctv') return;
    cctvOrder = Array.isArray(order) ? order.slice() : [];
    renderCctvGrid(cameras, cctvOrder);
}

function bindCctvWall() {
    const grid = document.getElementById('cctv-grid');
    if (!grid || grid.dataset.bound === '1') return;
    grid.dataset.bound = '1';
    let drag = null;
    grid.addEventListener('pointerdown', (event) => {
        if (event.button !== 0) return;
        const tile = event.target.closest('[data-cctv-id]');
        if (!tile) return;
        const closing = Boolean(event.target.closest('.cctv-close')) || tile.classList.contains('is-big');
        drag = { tile, x: event.clientX, y: event.clientY, moved: false, close: closing };
        if (!closing) {
            try { tile.setPointerCapture(event.pointerId); } catch { /* pointer already released */ }
        }
    });
    grid.addEventListener('pointermove', (event) => {
        if (!drag || drag.close) return;
        if (Math.hypot(event.clientX - drag.x, event.clientY - drag.y) < 8) return;
        drag.moved = true;
        drag.tile.classList.add('is-dragging');
        drag.tile.style.pointerEvents = 'none';
        const under = document.elementFromPoint(event.clientX, event.clientY);
        drag.tile.style.pointerEvents = '';
        const over = under?.closest?.('[data-cctv-id]');
        if (!over || over === drag.tile || over.parentElement !== grid) return;
        const rect = over.getBoundingClientRect();
        let after = false;
        if (event.clientY > rect.bottom) after = true;
        else if (event.clientY < rect.top) after = false;
        else after = event.clientX > rect.left + rect.width / 2;
        const next = after ? over.nextSibling : over;
        if (next !== drag.tile) grid.insertBefore(drag.tile, next);
    });
    const finish = () => {
        if (!drag) return;
        const { tile, moved, close } = drag;
        drag = null;
        tile.classList.remove('is-dragging');
        tile.style.pointerEvents = '';
        if (moved) {
            void saveCctvOrder();
            return;
        }
        if (close) {
            setCctvBig('');
            return;
        }
        setCctvBig(tile.getAttribute('data-cctv-id') || '');
    };
    grid.addEventListener('pointerup', finish);
    grid.addEventListener('pointercancel', () => {
        if (!drag) return;
        drag.tile.classList.remove('is-dragging');
        drag.tile.style.pointerEvents = '';
        drag = null;
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && cctvBigId) setCctvBig('');
    });
}

function updatePowerwallDashboard(pw) {
    if (!els.powerwallLoad) return;
    if (!pw) {
        els.powerwallLoad.textContent = '—';
        if (els.powerwallBattery) {
            els.powerwallBattery.textContent = '—';
            applyBatteryLevel(els.powerwallBattery, null);
        }
        return;
    }
    els.powerwallLoad.textContent = pw.load_label || '—';
    els.powerwallSolar.textContent = pw.solar_label || '—';
    els.powerwallBattery.textContent = pw.battery_label || '—';
    applyBatteryLevel(els.powerwallBattery, pw.battery_percent);
    els.powerwallGrid.textContent = pw.grid_label || '—';
    if (els.powerwallSource) els.powerwallSource.textContent = pw.source || '—';
    if (els.powerwallUpdated) els.powerwallUpdated.textContent = pw.fetched_at ? formatUpdatedAt(pw.fetched_at) : 'never';
    if (els.powerwallError) els.powerwallError.textContent = pw.error ? ` · ${pw.error}` : '';
}

function updateLymowDashboard(ly) {
    if (!els.lymowBattery && !els.lymowState && !els.lymowCharging && !els.lymowCam) return;
    if (!ly) {
        if (els.lymowBattery) {
            els.lymowBattery.textContent = '—';
            applyBatteryLevel(els.lymowBattery, null);
        }
        if (els.lymowState) els.lymowState.textContent = '—';
        if (els.lymowProgress) els.lymowProgress.textContent = '—';
        if (els.lymowCharging) els.lymowCharging.textContent = '—';
        if (els.lymowCam) els.lymowCam.textContent = '—';
        lymowPageName = '';
        lymowTaskZones = new Set();
        lymowTaskZonesLabel = '';
        applyLymowDeviceName();
        renderLymowZones([]);
        return;
    }
    const camOk = Boolean(ly.camera_ok);
    if (els.lymowBattery) {
        els.lymowBattery.textContent = ly.battery_label || '—';
        applyBatteryLevel(els.lymowBattery, ly.battery, ly.charging_label);
    }
    if (els.lymowState) {
        els.lymowState.textContent = ly.work_label || '—';
        els.lymowState.title = ly.task_zones_label
            ? `${ly.work_label_base || ly.work_label || 'State'}: ${ly.task_zones_label}`
            : '';
    }
    if (els.lymowProgress) els.lymowProgress.textContent = ly.mow_progress_label || '—';
    if (els.lymowCharging) els.lymowCharging.textContent = ly.charging_label || '—';
    if (els.lymowCam) els.lymowCam.textContent = camOk ? 'Up' : 'Down';
    lymowPageName = String(ly.page_name || ly.display_name || ly.device_name || '').trim();
    lymowTaskZones = new Set(
        (Array.isArray(ly.task_zones) ? ly.task_zones : [])
            .map((z) => String(z.hash_id || z.hashId || z || '').trim())
            .filter(Boolean),
    );
    lymowTaskZonesLabel = String(ly.task_zones_label || '').trim();
    applyLymowDeviceName();
    applyDeviceNameSubtitle();
    if (Array.isArray(ly.zones)) {
        renderLymowZones(ly.zones);
    } else {
        renderLymowZones(lymowZones);
    }
    syncLymowStartEnabled();
}

const UNIFI_SNAP_INTERVAL_MS = 5000;
const UNIFI_LIVE_FALLBACK_MS = 400;
let unifiPollTimer = 0;
let unifiDash = { cameras: [], lights: [], sensors: [], relays: [], doors: [], hubs: [], devices: [] };
let unifiPickerDirty = false;
let unifiSnapGen = 0;
let unifiSnapTimer = 0;
let unifiLiveId = '';
let unifiLiveFallbackTimer = 0;
let unifiLiveFallbackBusy = false;
let unifiLiveObjectUrl = '';

function unifiShowOnHomeSnapshot() {
    const ids = [...document.querySelectorAll('input[data-unifi-home]:checked')]
        .map((el) => el.getAttribute('data-unifi-home') || '')
        .filter(Boolean);
    return [...new Set(ids)];
}

function unifiKindGroup(d) {
    const kind = String(d?.kind || '');
    if (kind === 'camera') return 'cameras';
    if (kind === 'light') return 'lights';
    if (kind === 'relay') return 'relays';
    if (kind === 'hub') return 'hubs';
    if (kind === 'door') return 'doors';
    if (kind === 'sensor' && (d.product === 'Door position sensor' || String(d.native_id || '').startsWith('dps-'))) {
        return 'dps';
    }
    if (kind === 'sensor') return 'sensors';
    return 'other';
}

function unifiKindLabel(d) {
    switch (unifiKindGroup(d)) {
        case 'cameras': return 'Camera';
        case 'lights': return 'Light';
        case 'relays': return 'Relay';
        case 'hubs': return 'Controller';
        case 'doors': return 'Door';
        case 'dps': return 'Door sensor';
        case 'sensors': return 'Sensor';
        default: return homeKindLabel(d) || 'UniFi';
    }
}

function unifiPickerMissingAutoOff(devices) {
    return (Array.isArray(devices) ? devices : []).some((d) => {
        if (String(d?.kind || '') !== 'relay') return false;
        const id = String(d.id || '');
        return id !== '' && !document.querySelector(`[data-unifi-auto-off-wrap="${CSS.escape(id)}"]`);
    });
}

function renderUnifiHomePicker(data, { replace = false } = {}) {
    const wraps = [els.settingsUnifiDevices, document.getElementById('unifi-home-picker')].filter(Boolean);
    if (!wraps.length) return;
    const devices = Array.isArray(data?.devices) ? data.devices : [];
    const existing = document.querySelectorAll('input[data-unifi-home]');
    if (!replace && existing.length && unifiPickerMissingAutoOff(devices)) {
        replace = true;
    }
    if (!replace && existing.length && unifiPickerDirty) {
        return;
    }
    if (!replace && existing.length) {
        wraps.forEach((wrap) => {
            wrap.querySelectorAll('input[data-unifi-home]').forEach((input) => {
                const id = input.getAttribute('data-unifi-home') || '';
                const meta = wrap.querySelector(`[data-unifi-pick="${CSS.escape(id)}"] .unifi-pick-meta`);
                const row = devices.find((d) => String(d.id) === id);
                if (meta && row) meta.textContent = String(row.status || unifiKindLabel(row));
            });
        });
        return;
    }
    const html = unifiPickerHtml(devices);
    wraps.forEach((wrap) => {
        wrap.innerHTML = html;
    });
}

function unifiAutoOffParts(sec) {
    const n = Math.max(0, Math.round(Number(sec) || 0));
    if (n <= 0) return { enabled: false, value: 5, unit: 60 };
    if (n % 3600 === 0) return { enabled: true, value: n / 3600, unit: 3600 };
    if (n % 60 === 0) return { enabled: true, value: n / 60, unit: 60 };
    return { enabled: true, value: n, unit: 1 };
}

function unifiAutoOffHtml(d) {
    const id = String(d?.id || '');
    if (!id || String(d?.kind || '') !== 'relay') return '';
    const parts = unifiAutoOffParts(d.auto_off_sec);
    return `<div class="unifi-pick-auto-off" data-unifi-auto-off-wrap="${escapeHtml(id)}">
        <label class="unifi-pick-auto-off-toggle">
            <input type="checkbox" data-unifi-auto-off-enabled="${escapeHtml(id)}" ${parts.enabled ? 'checked' : ''}>
            <span>Auto-off</span>
        </label>
        <span class="unifi-pick-auto-off-fields${parts.enabled ? '' : ' hidden'}">
            <input type="number" min="1" max="1440" step="1" value="${escapeHtml(String(parts.value))}" data-unifi-auto-off-value="${escapeHtml(id)}" aria-label="Auto-off after amount">
            <select data-unifi-auto-off-unit="${escapeHtml(id)}" aria-label="Auto-off unit">
                <option value="1"${parts.unit === 1 ? ' selected' : ''}>sec</option>
                <option value="60"${parts.unit === 60 ? ' selected' : ''}>min</option>
                <option value="3600"${parts.unit === 3600 ? ' selected' : ''}>hr</option>
            </select>
        </span>
    </div>`;
}

function unifiReadAutoOffSec(id) {
    const wrap = document.querySelector(`[data-unifi-auto-off-wrap="${CSS.escape(id)}"]`);
    if (!wrap) return 0;
    const enabled = wrap.querySelector(`[data-unifi-auto-off-enabled="${CSS.escape(id)}"]`);
    if (!enabled?.checked) return 0;
    const value = Math.max(1, Math.round(Number(wrap.querySelector(`[data-unifi-auto-off-value="${CSS.escape(id)}"]`)?.value || 5)));
    const unit = Number(wrap.querySelector(`[data-unifi-auto-off-unit="${CSS.escape(id)}"]`)?.value || 60) || 60;
    return Math.min(86400, value * unit);
}

function unifiSyncAutoOffFields(id) {
    document.querySelectorAll(`[data-unifi-auto-off-wrap="${CSS.escape(id)}"]`).forEach((wrap) => {
        const enabled = wrap.querySelector(`[data-unifi-auto-off-enabled="${CSS.escape(id)}"]`);
        const fields = wrap.querySelector('.unifi-pick-auto-off-fields');
        if (fields) fields.classList.toggle('hidden', !enabled?.checked);
    });
}

async function saveUnifiAutoOff(id) {
    const sec = unifiReadAutoOffSec(id);
    unifiSyncAutoOffFields(id);
    document.querySelectorAll(`[data-unifi-auto-off-wrap="${CSS.escape(id)}"]`).forEach((wrap) => {
        const srcEnabled = document.querySelector(`[data-unifi-auto-off-enabled="${CSS.escape(id)}"]`);
        const srcValue = document.querySelector(`[data-unifi-auto-off-value="${CSS.escape(id)}"]`);
        const srcUnit = document.querySelector(`[data-unifi-auto-off-unit="${CSS.escape(id)}"]`);
        wrap.querySelectorAll(`[data-unifi-auto-off-enabled="${CSS.escape(id)}"]`).forEach((el) => {
            if (srcEnabled && el !== srcEnabled) el.checked = srcEnabled.checked;
        });
        wrap.querySelectorAll(`[data-unifi-auto-off-value="${CSS.escape(id)}"]`).forEach((el) => {
            if (srcValue && el !== srcValue) el.value = srcValue.value;
        });
        wrap.querySelectorAll(`[data-unifi-auto-off-unit="${CSS.escape(id)}"]`).forEach((el) => {
            if (srcUnit && el !== srcUnit) el.value = srcUnit.value;
        });
        unifiSyncAutoOffFields(id);
    });
    try {
        const data = await unifiApi({ action: 'auto_off', id, sec }, 8000);
        if (!data?.ok) throw new Error(data?.error || 'Could not update auto-off');
        if (unifiDash?.devices) {
            const row = unifiDash.devices.find((d) => String(d.id) === id);
            if (row) row.auto_off_sec = Number(data.auto_off_sec || 0);
        }
        if (unifiDash?.config) unifiDash.config.auto_off_sec = data.auto_off_map || unifiDash.config.auto_off_sec;
    } catch (err) {
        showToast(err.message || 'Could not update auto-off', 'error');
    }
}

function unifiPickerHtml(devices) {
    if (!devices.length) {
        return '<p class="hint">Test the connection to list cameras, lights, relays, sensors, doors, and controllers.</p>';
    }
    const groups = [
        { id: 'cameras', title: 'Cameras' },
        { id: 'lights', title: 'Lights' },
        { id: 'relays', title: 'Relays' },
        { id: 'hubs', title: 'Door controllers' },
        { id: 'doors', title: 'Doors' },
        { id: 'dps', title: 'Door position sensors' },
        { id: 'sensors', title: 'Sensors' },
        { id: 'other', title: 'Other' },
    ];
    const byGroup = new Map();
    devices.forEach((d) => {
        const g = unifiKindGroup(d);
        if (!byGroup.has(g)) byGroup.set(g, []);
        byGroup.get(g).push(d);
    });
    const preserved = unifiPickerDirty ? new Set(unifiShowOnHomeSnapshot()) : null;
    let out = '<p class="unifi-pick-lead">Show on Home</p>';
    groups.forEach((group) => {
        const rows = byGroup.get(group.id) || [];
        if (!rows.length) return;
        out += `<section class="unifi-pick-group"><h4 class="unifi-pick-title">${escapeHtml(group.title)} <span class="unifi-pick-count">${rows.length}</span></h4>`;
        if (group.id === 'relays') {
            out += '<p class="hint unifi-pick-auto-off-hint">Optional auto-off: when enabled, that relay turns Off after the timer every time it is turned On.</p>';
        }
        out += '<div class="unifi-pick-rows">';
        rows.forEach((d) => {
            const id = String(d.id || '');
            const checked = preserved ? preserved.has(id) : Boolean(d.show_on_home);
            const meta = d.status || unifiKindLabel(d);
            const autoOff = unifiAutoOffHtml(d);
            if (autoOff) {
                out += `<div class="unifi-pick-row unifi-pick-row--relay" data-unifi-pick="${escapeHtml(id)}">
                    <label class="unifi-pick-home">
                        <input type="checkbox" data-unifi-home="${escapeHtml(id)}" ${checked ? 'checked' : ''}>
                        <span class="unifi-pick-name">${escapeHtml(d.name || id)}</span>
                        <span class="unifi-pick-meta">${escapeHtml(meta)}</span>
                    </label>
                    ${autoOff}
                </div>`;
            } else {
                out += `<label class="unifi-pick-row" data-unifi-pick="${escapeHtml(id)}">
                    <input type="checkbox" data-unifi-home="${escapeHtml(id)}" ${checked ? 'checked' : ''}>
                    <span class="unifi-pick-name">${escapeHtml(d.name || id)}</span>
                    <span class="unifi-pick-meta">${escapeHtml(meta)}</span>
                </label>`;
            }
        });
        out += '</div></section>';
    });
    return out;
}

async function saveUnifiShowOnHome(id, show) {
    unifiPickerDirty = true;
    document.querySelectorAll(`input[data-unifi-home="${CSS.escape(id)}"]`).forEach((el) => {
        el.checked = show;
    });
    try {
        const data = await unifiApi({ action: 'show_on_home', id, show }, 8000);
        if (!data?.ok) throw new Error(data?.error || 'Could not update Home list');
        unifiPickerDirty = false;
    } catch (err) {
        showToast(err.message || 'Could not update Home list', 'error');
    }
}

/** Set only from Play / Stop / volume / speaker / Speakers-enabled user handlers. */
let radioUserGesture = false;
const RADIO_MUTATION_ACTIONS = new Set([
    'radio_stop',
    'radio_volume',
    'radio_targets',
    'radio_play',
    'radio_announce',
    'speakers_enabled',
    'airplay_stop',
    'airplay_start',
]);

async function unifiApi(body, timeoutMs = 20000) {
    const action = body && typeof body === 'object' ? String(body.action || '') : '';
    // Safari reload / form restore must not mutate radio. Only handlers that set
    // radioUserGesture (real taps) may Play/Stop/volume/speakers.
    if (action && RADIO_MUTATION_ACTIONS.has(action) && !radioUserGesture) {
        return { ok: false, error: 'radio mutation blocked without user gesture', blocked: true };
    }
    const isCommand = Boolean(body && (body.action === 'command' || body.action === 'unlock' || body.action === 'light'));
    if (isCommand) beginHomeControl();
    try {
        const res = await fetchWithTimeout('/api/unifi.php', {
            method: body ? 'POST' : 'GET',
            headers: body ? { 'Content-Type': 'application/json' } : undefined,
            body: body ? JSON.stringify(body) : undefined,
        }, timeoutMs);
        return parseJsonResponse(res);
    } finally {
        if (isCommand) endHomeControl();
    }
}

function withRadioUserGesture(fn) {
    return async (...args) => {
        radioUserGesture = true;
        try {
            return await fn(...args);
        } finally {
            radioUserGesture = false;
        }
    };
}

const unifiStillRemembered = new Map();

function unifiStillKey(d) {
    return String(d?.id || d?.native_id || '').trim();
}

function rememberUnifiStill(key, src) {
    const id = String(key || '').trim();
    const url = String(src || '').trim();
    // Only a decoded data URL stays painted. The snapshot HTTP URL is no-store,
    // so using it as a background clears to black on every refresh.
    if (!id || !url.startsWith('data:image/')) return;
    unifiStillRemembered.set(id, url);
}

function jpegDataUrlFromImage(image) {
    if (!image || !image.naturalWidth || !image.naturalHeight) return '';
    try {
        const canvas = document.createElement('canvas');
        canvas.width = image.naturalWidth;
        canvas.height = image.naturalHeight;
        const ctx = canvas.getContext('2d');
        if (!ctx) return '';
        ctx.drawImage(image, 0, 0);
        return canvas.toDataURL('image/jpeg', 0.82);
    } catch {
        return '';
    }
}

function rememberedUnifiStill(d) {
    const id = unifiStillKey(d);
    if (!id) return '';
    return unifiStillRemembered.get(id) || '';
}

function paintUnifiStillFrame(frame, src) {
    if (!frame || !src || !String(src).startsWith('data:image/')) return;
    const id = frame.getAttribute('data-unifi-live') || '';
    if (id) rememberUnifiStill(id, src);
    try {
        frame.style.backgroundImage = `url("${src}")`;
        frame.style.backgroundSize = 'cover';
        frame.style.backgroundPosition = 'center';
        frame.style.backgroundRepeat = 'no-repeat';
    } catch {
        /* keep prior background */
    }
}

function showDecodedStill(img) {
    if (!img) return;
    img.classList.add('is-still-shown');
    img.classList.remove('is-still-pending');
}

function unifiExistingThumbSrc(d) {
    const homeId = d?.id || '';
    if (!homeId) return rememberedUnifiStill(d);
    try {
        const img = document.querySelector(`[data-home-id="${CSS.escape(homeId)}"] img.unifi-thumb, [data-home-id="${CSS.escape(homeId)}"] img.unifi-camera-still`);
        const live = img?.currentSrc || img?.getAttribute('src') || '';
        if (live) {
            rememberUnifiStill(homeId, live);
            return live;
        }
    } catch {
        /* fall through */
    }
    return rememberedUnifiStill(d);
}

function unifiSnapSrc(d, bust) {
    const id = d.native_id || d.id || '';
    const base = `/api/unifi.php?action=snapshot&id=${encodeURIComponent(id)}`;
    // A held JPEG is applied after render (bindUnifiStillMemory). Inlining the
    // data URL into innerHTML makes every Home refresh huge and can blank the tile.
    if (rememberedUnifiStill(d).startsWith('data:image/')) return '';
    const existing = unifiExistingThumbSrc(d);
    if (existing.startsWith('data:image/') || existing.startsWith('blob:')) return '';
    if (homeManageOpen) return '';
    const token = bust ? (unifiSnapGen || Date.now()) : Date.now();
    return `${base}&r=${token}`;
}

function unifiLiveOpenHtml(d, imgClass) {
    const id = d.id || d.native_id || '';
    const name = d.name || 'Camera';
    const src = unifiSnapSrc(d, true);
    const srcAttr = src ? ` src="${escapeHtml(src)}"` : '';
    const bg = src
        ? ` style="background-image:url('${escapeHtml(src)}');background-size:cover;background-position:center"`
        : '';
    // Empty <span> keeps the aspect-ratio box painted before the first JPEG arrives.
    return `<button type="button" class="unifi-live-open" data-unifi-live="${escapeHtml(id)}" data-unifi-name="${escapeHtml(name)}"${bg}>
            <span class="unifi-still-slot" aria-hidden="true"></span>
            <img class="${escapeHtml(imgClass)}"${srcAttr} alt="${escapeHtml(name)}" loading="lazy" decoding="async">
        </button>`;
}

function unifiStillsVisible() {
    const home = document.getElementById('home-card');
    const unifi = document.getElementById('unifi-card');
    const homeShow = home && !home.classList.contains('module-pane-hidden');
    const unifiShow = unifi && !unifi.classList.contains('module-pane-hidden');
    return Boolean((homeShow && home.querySelector('.unifi-thumb'))
        || (unifiShow && unifi.querySelector('.unifi-camera-still')));
}

function applyDecodedStill(frame, img, image) {
    const dataUrl = jpegDataUrlFromImage(image);
    if (!dataUrl || !frame || !img?.isConnected) return;
    paintUnifiStillFrame(frame, dataUrl);
    if ((img.currentSrc || img.src) === dataUrl && img.classList.contains('is-still-shown')) return;
    const stillClass = img.classList.contains('unifi-camera-still') ? 'unifi-camera-still' : 'unifi-thumb';
    const next = document.createElement('img');
    next.className = `${stillClass} is-still-pending`;
    next.alt = img.alt || '';
    next.decoding = 'sync';
    next.loading = 'eager';
    next.onload = () => {
        if (!next.isConnected) return;
        showDecodedStill(next);
        frame.querySelectorAll(`img.${stillClass}`).forEach((old) => {
            if (old !== next) old.remove();
        });
    };
    next.onerror = () => next.remove();
    frame.appendChild(next);
    next.src = dataUrl;
}

function refreshUnifiStillImg(img, nextSrc) {
    if (!img?.isConnected || !nextSrc) return;
    const frame = img.closest('.unifi-live-open');
    if (!frame) return;
    if (frame.querySelector('img.is-still-pending')) return;
    if (img.complete && img.naturalWidth > 0 && !(img.currentSrc || img.src || '').startsWith('data:image/')) {
        const held = jpegDataUrlFromImage(img);
        if (held) paintUnifiStillFrame(frame, held);
    }
    fetch(nextSrc, { cache: 'no-store' })
        .then((res) => {
            const type = (res.headers.get('content-type') || '').toLowerCase();
            if (!res.ok || !type.includes('jpeg')) throw new Error('snapshot');
            return res.blob();
        })
        .then((blob) => {
            if (!img.isConnected || !blob || blob.size < 32) return;
            const blobUrl = URL.createObjectURL(blob);
            const probe = new Image();
            probe.onload = () => {
                URL.revokeObjectURL(blobUrl);
                if (!img.isConnected) return;
                applyDecodedStill(frame, frame.querySelector('img.unifi-thumb:not(.is-still-pending), img.unifi-camera-still:not(.is-still-pending)') || img, probe);
            };
            probe.onerror = () => URL.revokeObjectURL(blobUrl);
            probe.src = blobUrl;
        })
        .catch(() => { /* keep the picture already on the tile */ });
}

let unifiStillCursor = 0;

function refreshUnifiStills() {
    if (document.hidden || !unifiStillsVisible()) return;
    if (homeManageOpen || homePollBlocked()) return;
    // Live modal owns Protect — do not stampede the same slot from every tile.
    if (unifiLiveId && els.unifiLiveModal && !els.unifiLiveModal.classList.contains('hidden')) return;
    const frames = [...document.querySelectorAll('.unifi-live-open')];
    if (!frames.length) return;
    unifiSnapGen = Date.now();
    // One camera per tick so Small / Workshop are not starved by a wall of fetches.
    for (let n = 0; n < frames.length; n++) {
        const frame = frames[unifiStillCursor % frames.length];
        unifiStillCursor += 1;
        const img = frame.querySelector('img.unifi-thumb:not(.is-still-pending), img.unifi-camera-still:not(.is-still-pending)');
        if (!img || img.id === 'unifi-live-img') continue;
        const id = frame.getAttribute('data-unifi-live') || '';
        if (!id) continue;
        refreshUnifiStillImg(img, `/api/unifi.php?action=snapshot&id=${encodeURIComponent(id)}&r=${unifiSnapGen}`);
        break;
    }
}

function bindUnifiStillMemory(root = document) {
    root.querySelectorAll('.unifi-live-open').forEach((frame) => {
        const id = frame.getAttribute('data-unifi-live') || '';
        const held = id ? (unifiStillRemembered.get(id) || '') : '';
        const img = frame.querySelector('img.unifi-thumb, img.unifi-camera-still');
        if (held.startsWith('data:image/')) {
            paintUnifiStillFrame(frame, held);
            if (img && (img.getAttribute('src') || '') !== held) {
                img.classList.remove('is-still-shown');
                img.src = held;
            }
        }
        if (!img) return;
        const mark = () => {
            if (!(img.complete && img.naturalWidth > 0)) return;
            const src = img.currentSrc || img.src || '';
            if (src.startsWith('data:image/')) {
                paintUnifiStillFrame(frame, src);
                showDecodedStill(img);
                return;
            }
            const captured = jpegDataUrlFromImage(img);
            if (captured) paintUnifiStillFrame(frame, captured);
            showDecodedStill(img);
        };
        if (img.dataset.stillBound === '1') {
            mark();
            return;
        }
        img.dataset.stillBound = '1';
        img.addEventListener('load', mark);
        mark();
    });
}

function ensureUnifiStillRefresh() {
    bindUnifiStillMemory();
    if (unifiSnapTimer) return;
    unifiSnapTimer = window.setInterval(refreshUnifiStills, UNIFI_SNAP_INTERVAL_MS);
}

function stopUnifiLiveFallback() {
    if (unifiLiveFallbackTimer) {
        clearInterval(unifiLiveFallbackTimer);
        unifiLiveFallbackTimer = 0;
    }
    unifiLiveFallbackBusy = false;
}

function showUnifiLiveError(message) {
    if (!els.unifiLiveError) return;
    const text = String(message || '').trim();
    els.unifiLiveError.textContent = text;
    els.unifiLiveError.classList.toggle('hidden', text === '');
}

function paintUnifiLiveViewport(dataUrl) {
    const viewport = els.unifiLiveImg?.closest('.unifi-live-viewport');
    if (!viewport || !dataUrl) return;
    viewport.style.backgroundImage = `url("${dataUrl}")`;
    viewport.style.backgroundSize = 'contain';
    viewport.style.backgroundPosition = 'center';
    viewport.style.backgroundRepeat = 'no-repeat';
}

async function grabUnifiLiveSnapshot() {
    const idAtStart = unifiLiveId;
    if (!idAtStart || !els.unifiLiveImg || unifiLiveFallbackBusy || document.hidden) return;
    unifiLiveFallbackBusy = true;
    let lastError = '';
    try {
        for (let attempt = 0; attempt < 4; attempt++) {
            if (unifiLiveId !== idAtStart) return;
            try {
                // First try may use cache (no fresh) so the modal is not blank
                // while Protect is still serving another camera still.
                const fresh = attempt > 0 ? 1 : 0;
                const res = await fetch(
                    `/api/unifi.php?action=snapshot&id=${encodeURIComponent(idAtStart)}&fresh=${fresh}&r=${Date.now()}`,
                    { cache: 'no-store' },
                );
                const type = (res.headers.get('content-type') || '').toLowerCase();
                if (!res.ok || !type.includes('jpeg')) {
                    let message = `Live view failed (${res.status})`;
                    if (type.includes('json')) {
                        try {
                            const data = await res.json();
                            if (data.error) message = String(data.error);
                        } catch { /* keep message */ }
                    }
                    throw new Error(message);
                }
                const blob = await res.blob();
                if (!blob || blob.size < 32) throw new Error('Live view failed');
                const url = URL.createObjectURL(blob);
                const probe = new Image();
                const shown = await new Promise((resolve) => {
                    probe.onload = () => resolve(true);
                    probe.onerror = () => resolve(false);
                    probe.src = url;
                });
                if (!shown || unifiLiveId !== idAtStart) {
                    URL.revokeObjectURL(url);
                    return;
                }
                const dataUrl = jpegDataUrlFromImage(probe);
                paintUnifiLiveViewport(dataUrl);
                els.unifiLiveImg.classList.remove('is-still-shown');
                els.unifiLiveImg.onload = () => {
                    showDecodedStill(els.unifiLiveImg);
                    showUnifiLiveError('');
                };
                els.unifiLiveImg.src = dataUrl || url;
                if (unifiLiveObjectUrl) URL.revokeObjectURL(unifiLiveObjectUrl);
                unifiLiveObjectUrl = dataUrl ? '' : url;
                if (dataUrl) URL.revokeObjectURL(url);
                showUnifiLiveError('');
                // Got a picture. Later ticks keep asking for a fresh one.
                if (fresh || attempt === 3) return;
                await new Promise((r) => setTimeout(r, 250));
                continue;
            } catch (err) {
                lastError = err?.message || 'Could not load live view.';
                const busy = /busy/i.test(lastError);
                await new Promise((r) => setTimeout(r, busy ? 500 : 350));
            }
        }
        const haveFrame = Boolean(unifiLiveObjectUrl)
            || els.unifiLiveImg.classList.contains('is-still-shown')
            || Boolean(els.unifiLiveImg.closest('.unifi-live-viewport')?.style.backgroundImage);
        if (!haveFrame) {
            showUnifiLiveError(lastError || 'Could not load live view.');
        }
    } finally {
        unifiLiveFallbackBusy = false;
    }
}

function startUnifiLiveFallback() {
    if (!unifiLiveId) return;
    stopUnifiLiveFallback();
    grabUnifiLiveSnapshot();
    unifiLiveFallbackTimer = window.setInterval(grabUnifiLiveSnapshot, UNIFI_LIVE_FALLBACK_MS);
}

function closeUnifiLive() {
    unifiLiveId = '';
    stopUnifiLiveFallback();
    if (els.unifiLiveImg) {
        els.unifiLiveImg.removeAttribute('src');
        els.unifiLiveImg.onload = null;
        els.unifiLiveImg.onerror = null;
    }
    if (unifiLiveObjectUrl) {
        URL.revokeObjectURL(unifiLiveObjectUrl);
        unifiLiveObjectUrl = '';
    }
    showUnifiLiveError('');
    els.unifiLiveModal?.classList.add('hidden');
    syncBodyModalClass();
    stopServerPictures();
}

function openUnifiLive(id, name) {
    id = String(id || '').trim();
    if (!id || !els.unifiLiveModal || !els.unifiLiveImg) return;
    unifiLiveId = id;
    stopUnifiLiveFallback();
    if (els.unifiLiveTitle) els.unifiLiveTitle.textContent = name || 'Camera';
    showUnifiLiveError('');
    els.unifiLiveModal.classList.remove('hidden');
    document.body.classList.add('modal-open');
    const img = els.unifiLiveImg;
    img.onload = () => showUnifiLiveError('');
    img.onerror = () => {
        // Protect can be briefly busy — keep polling; do not leave a frozen stamp.
        if (!unifiLiveObjectUrl && !img.classList.contains('is-still-shown')) {
            showUnifiLiveError('Refreshing camera…');
        }
    };
    // Seed from the Home tile so the modal is not black while Protect is busy.
    const held = unifiStillRemembered.get(id) || '';
    if (held.startsWith('data:image/')) {
        paintUnifiLiveViewport(held);
        img.classList.remove('is-still-shown');
        img.onload = () => {
            showDecodedStill(img);
            showUnifiLiveError('');
        };
        img.src = held;
    }
    // Refresh Protect snapshots while the modal is open. The MJPEG stream path
    // ends after ~45s of RTSP (or one still when RTSP is unavailable), which left
    // a frozen Protect timestamp on screen looking like a recording — not live.
    startUnifiLiveFallback();
}

function setupUnifiLive() {
    document.addEventListener('click', (event) => {
        const close = event.target.closest('[data-unifi-live-close]');
        if (close) {
            closeUnifiLive();
            return;
        }
        const open = event.target.closest('[data-unifi-live]');
        if (!open || open.closest('.home-device-manage, .home-drag-handle, .home-reorder-controls')) return;
        event.preventDefault();
        openUnifiLive(open.getAttribute('data-unifi-live') || '', open.getAttribute('data-unifi-name') || 'Camera');
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && els.unifiLiveModal && !els.unifiLiveModal.classList.contains('hidden')) {
            closeUnifiLive();
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) refreshUnifiStills();
    });
    ensureUnifiStillRefresh();
}

function unifiDoorHasPosition(d) {
    if (!d || typeof d !== 'object') return false;
    if (d.has_dps) return true;
    const label = String(d.dps_label || '').trim();
    if (/^(Open|Closed)$/i.test(label)) return true;
    const dps = String(d.dps || '').toLowerCase();
    return dps === 'open' || dps === 'opened' || dps === 'close' || dps === 'closed';
}

function unifiDoorIsOpen(d) {
    if (!unifiDoorHasPosition(d)) return false;
    if (d.open === true) return true;
    if (d.open === false) return false;
    const label = String(d.dps_label || '').trim();
    if (/^Open$/i.test(label)) return true;
    if (/^Closed$/i.test(label)) return false;
    const dps = String(d.dps || '').toLowerCase();
    return dps === 'open' || dps === 'opened';
}

function unifiDoorLockLabel(d) {
    return unifiDoorIsOpen(d) ? 'Lock' : 'Unlock';
}

function unifiDoorLockButtonHtml(d, { home = false } = {}) {
    const label = unifiDoorLockLabel(d);
    if (home) {
        return `<button type="button" class="btn btn-secondary btn-compact" data-home-unifi-unlock>${escapeHtml(label)}</button>`;
    }
    return `<button type="button" class="btn btn-secondary btn-compact" data-unifi-door="${escapeHtml(d.id)}" data-unifi-cmd="unlock">${escapeHtml(label)}</button>`;
}

function homeDoorOpenChangedHtml(d) {
    const text = String(d?.open_changed_text || '').trim();
    if (!text) return '';
    const at = Number(d?.open_changed_at || 0);
    const title = at > 0 ? (() => {
        try { return new Date(at * 1000).toLocaleString(); } catch { return text; }
    })() : text;
    return `<p class="home-device-changed" data-home-open-changed title="${escapeHtml(title)}">${escapeHtml(text)}</p>`;
}

function homeMotionChangedHtml(d) {
    const text = String(d?.motion_changed_text || '').trim();
    if (!text) return '';
    const at = Number(d?.motion_changed_at || d?.motion_at || 0);
    const title = at > 0 ? (() => {
        try { return new Date(at * 1000).toLocaleString(); } catch { return text; }
    })() : text;
    return `<p class="home-device-changed" data-home-motion-changed title="${escapeHtml(title)}">${escapeHtml(text)}</p>`;
}

function patchHomeMotionChanged(card, d) {
    if (!card) return;
    let titleWrap = card.querySelector('.home-device-title');
    const name = card.querySelector('.home-device-name, .home-device-name-input');
    if (!titleWrap && name?.parentElement) {
        titleWrap = document.createElement('div');
        titleWrap.className = 'home-device-title';
        name.parentElement.insertBefore(titleWrap, name);
        titleWrap.appendChild(name);
    }
    let changed = card.querySelector('[data-home-motion-changed]');
    const changedText = String(d?.motion_changed_text || '').trim();
    if (changedText) {
        if (!changed && titleWrap) {
            changed = document.createElement('p');
            changed.className = 'home-device-changed';
            changed.setAttribute('data-home-motion-changed', '');
            titleWrap.appendChild(changed);
        }
        if (changed) {
            changed.textContent = changedText;
            const at = Number(d?.motion_changed_at || d?.motion_at || 0);
            try {
                changed.title = at > 0 ? new Date(at * 1000).toLocaleString() : changedText;
            } catch {
                changed.title = changedText;
            }
        }
    } else if (changed) {
        changed.remove();
    }
}

function patchHomeOpenChanged(card, d) {
    if (!card) return;
    let titleWrap = card.querySelector('.home-device-title');
    const name = card.querySelector('.home-device-name, .home-device-name-input');
    if (!titleWrap && name?.parentElement) {
        titleWrap = document.createElement('div');
        titleWrap.className = 'home-device-title';
        name.parentElement.insertBefore(titleWrap, name);
        titleWrap.appendChild(name);
    }
    let changed = card.querySelector('[data-home-open-changed]');
    const changedText = String(d?.open_changed_text || '').trim();
    if (changedText) {
        if (!changed && titleWrap) {
            changed = document.createElement('p');
            changed.className = 'home-device-changed';
            changed.setAttribute('data-home-open-changed', '');
            // Keep Last motion after Last change when both exist on one card.
            const motion = titleWrap.querySelector('[data-home-motion-changed]');
            if (motion) titleWrap.insertBefore(changed, motion);
            else titleWrap.appendChild(changed);
        }
        if (changed) {
            changed.textContent = changedText;
            const at = Number(d?.open_changed_at || 0);
            try {
                changed.title = at > 0 ? new Date(at * 1000).toLocaleString() : changedText;
            } catch {
                changed.title = changedText;
            }
        }
    } else if (changed) {
        changed.remove();
    }
}

/** Doors/Windows lists already show type via icon — prefer the assigned room name. */
function homeDoorOverviewDisplayName(d) {
    const section = homeDoorSectionOf(d);
    if (section === 'doors' || section === 'windows') {
        const room = String(d?.room || '').trim();
        if (room) return room;
    }
    const fallback = String(d?.kind || '') === 'sensor'
        ? (homeContactRole(d) === 'window' ? 'Window' : 'Door sensor')
        : 'Door';
    return String(d?.name || '').trim() || fallback;
}

function homeDoorsTileCardHtml(d) {
    const sensor = String(d.kind || '') === 'sensor';
    const gate = !sensor && d.gate
        ? `<button type="button" class="btn btn-secondary btn-compact" data-home-unifi-cmd="open">Open</button>
           <button type="button" class="btn btn-secondary btn-compact" data-home-unifi-cmd="close">Close</button>
           <button type="button" class="btn btn-secondary btn-compact" data-home-unifi-cmd="stop">Stop</button>`
        : '';
    const unlock = sensor ? '' : unifiDoorLockButtonHtml(d, { home: true });
    const emoji = homeContactEmoji(d) || (sensor && homeContactRole(d) === 'window' ? '🪟' : '🚪');
    const label = `${emoji} ${homeDoorOverviewDisplayName(d)}`;
    const changed = homeDoorOpenChangedHtml(d);
    return `<article class="home-device home-device--door home-device--unifi${sensor ? ' home-device--sensor' : ''}" data-home-id="${escapeHtml(d.id)}">
        <div class="home-device-label">
            <span class="home-device-dot" aria-hidden="true"></span>
            <div class="home-device-title">
                <p class="home-device-name">${escapeHtml(label)}</p>
                ${changed}
            </div>
        </div>
        <div class="home-device-actions">
            ${unifiDpsMetaHtml(d, 'data-home-dps')}
            ${unlock}
            ${gate}
        </div>
    </article>`;
}

function homeDoorsTileEnabled(data) {
    const src = data || homeDash;
    if (src && Object.prototype.hasOwnProperty.call(src, 'doors_tile')) {
        return src.doors_tile !== false;
    }
    return true;
}

function homeDoorsTileSensorsEnabled(data) {
    const src = data || homeDash;
    if (src && Object.prototype.hasOwnProperty.call(src, 'doors_tile_sensors')) {
        return Boolean(src.doors_tile_sensors);
    }
    return false;
}

const HOME_DOOR_SECTION_DEFS = {
    doors: 'Doors',
    windows: 'Windows',
    control: 'Controllable doors',
};

function homeDoorSectionOrder(data) {
    const known = Object.keys(HOME_DOOR_SECTION_DEFS);
    const raw = Array.isArray(data?.doors_section_order) ? data.doors_section_order : [];
    const out = [];
    raw.forEach((id) => {
        const key = String(id || '');
        if (HOME_DOOR_SECTION_DEFS[key] && !out.includes(key)) out.push(key);
    });
    known.forEach((id) => {
        if (!out.includes(id)) out.push(id);
    });
    return out;
}

function homeDoorSectionOf(d) {
    const given = String(d?.section || '');
    if (HOME_DOOR_SECTION_DEFS[given]) return given;
    const kind = String(d?.kind || '');
    if (kind === 'door' || kind === 'hub' || d?.gate) return 'control';
    return homeContactRole(d) === 'window' ? 'windows' : 'doors';
}

function homeDoorSectionsOpenSet() {
    if (homeDoorSectionsOpen) return homeDoorSectionsOpen;
    homeDoorSectionsOpen = new Set(Object.keys(HOME_DOOR_SECTION_DEFS));
    try {
        const raw = JSON.parse(localStorage.getItem('yarbo-door-sections-open') || 'null');
        if (Array.isArray(raw)) {
            homeDoorSectionsOpen = new Set(raw.filter((id) => HOME_DOOR_SECTION_DEFS[id]));
        }
    } catch {
        /* keep every section open until the user collapses one */
    }
    return homeDoorSectionsOpen;
}

function saveDoorSectionsOpen() {
    try {
        localStorage.setItem('yarbo-door-sections-open', JSON.stringify([...homeDoorSectionsOpenSet()]));
    } catch {
        /* this browser may block storage */
    }
}

function homeDoorTileSignature(data, doors) {
    const open = homeDoorSectionsOpenSet();
    return homeDoorSectionOrder(data).map((section) => {
        const ids = doors
            .filter((d) => d.overview !== false && homeDoorSectionOf(d) === section)
            .map((d) => String(d.id || ''))
            .filter(Boolean)
            .join(',');
        return `${section}:${ids}:${open.has(section) ? 1 : 0}:${homeManageOpen ? 'm' : ''}`;
    }).join('|');
}

function homeDoorSectionHtml(section, rows) {
    const title = HOME_DOOR_SECTION_DEFS[section] || section;
    const open = homeDoorSectionsOpenSet().has(section);
    const anyOpen = rows.some(homeMemberIsOpen);
    return `<section class="home-door-section" data-home-door-section="${escapeHtml(section)}">
        <div class="home-room${anyOpen ? ' is-on' : ''}">
            ${homeDoorSectionReorderHtml()}
            <button type="button" class="home-room-expand" data-home-door-expand="${escapeHtml(section)}" aria-expanded="${open ? 'true' : 'false'}" title="${open ? `Hide ${title}` : `Show ${title}`}" aria-label="${open ? `Hide ${title}` : `Show ${title}`}">${open ? '−' : '+'}</button>
            <div class="home-device-label">
                <span class="home-device-dot" aria-hidden="true"></span>
                <h3 class="home-room-title">${escapeHtml(title)}</h3>
                <span class="home-room-count">${rows.length}</span>
            </div>
        </div>
        <div class="home-door-section-devices"${open ? '' : ' hidden'}>${rows.map((d) => homeDoorsTileCardHtml(d)).join('')}</div>
    </section>`;
}

function renderHomeDoorOverviewPicks(data, doors) {
    const box = document.getElementById('home-doors-overview-picks');
    if (!box) return;
    const rows = Array.isArray(doors) ? doors : [];
    const parts = [];
    homeDoorSectionOrder(data).forEach((section) => {
        const group = rows.filter((d) => homeDoorSectionOf(d) === section);
        if (!group.length) return;
        parts.push(`<h4 class="home-doors-picks-title">${escapeHtml(HOME_DOOR_SECTION_DEFS[section])}</h4>`);
        group.forEach((d) => {
            const id = String(d.id || '');
            if (!id) return;
            parts.push(`<label class="settings-field settings-checkbox home-doors-pick">
                <input type="checkbox" data-door-overview="${escapeHtml(id)}"${d.overview !== false ? ' checked' : ''}>
                <span>${escapeHtml(homeDoorOverviewDisplayName(d) || id)}</span>
            </label>`);
        });
    });
    const html = parts.join('') || '<p class="hint">No doors or windows yet.</p>';
    if (box.dataset.sig === html) return;
    box.dataset.sig = html;
    box.innerHTML = html;
}

function toggleHomeDoorSection(id) {
    const set = homeDoorSectionsOpenSet();
    if (set.has(id)) set.delete(id);
    else set.add(id);
    saveDoorSectionsOpen();
    const section = document.querySelector(`#home-doors-grid [data-home-door-section="${CSS.escape(id)}"]`);
    const open = set.has(id);
    const devices = section?.querySelector(':scope > .home-door-section-devices');
    if (devices) devices.hidden = !open;
    const btn = section?.querySelector('[data-home-door-expand]');
    const title = HOME_DOOR_SECTION_DEFS[id] || 'this list';
    if (btn) {
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.textContent = open ? '−' : '+';
        btn.title = open ? `Hide ${title}` : `Show ${title}`;
        btn.setAttribute('aria-label', btn.title);
    }
    const grid = document.getElementById('home-doors-grid');
    if (grid && homeDash) {
        const doors = Array.isArray(homeDash.unifi_doors) ? homeDash.unifi_doors : [];
        grid.dataset.sig = homeDoorTileSignature(homeDash, doors);
    }
}

async function saveDoorOverview(id, show) {
    const door = (homeDash?.unifi_doors || []).find((d) => String(d.id || '') === id);
    const previous = door ? door.overview !== false : true;
    if (door) door.overview = Boolean(show);
    const off = new Set(homeDash?.doors_overview_off || []);
    if (show) off.delete(id);
    else off.add(id);
    if (homeDash) homeDash.doors_overview_off = [...off];
    renderHomeDoorsTile(homeDash);
    try {
        const data = await homeApi({ action: 'doors_overview', id, show: Boolean(show) });
        if (!data?.ok) throw new Error(data?.error || 'Could not update the list');
        if (Array.isArray(data.doors_overview_off) && homeDash) homeDash.doors_overview_off = data.doors_overview_off;
    } catch (err) {
        showToast(err.message || 'Could not update the list', 'error');
        if (door) door.overview = previous;
        if (homeDash) {
            const back = new Set(homeDash.doors_overview_off || []);
            if (previous) back.delete(id);
            else back.add(id);
            homeDash.doors_overview_off = [...back];
        }
        renderHomeDoorsTile(homeDash);
    }
}

function renderHomeDoorsTile(data) {
    const card = els.homeDoorsCard || document.getElementById('home-doors-card');
    const grid = document.getElementById('home-doors-grid');
    if (!card || !grid) return;
    pinHomeDoorsAfterVestaboard();
    const enabled = homeDoorsTileEnabled(data);
    const doors = Array.isArray(data?.unifi_doors) ? data.unifi_doors : [];
    renderHomeDoorOverviewPicks(data, doors);
    const visible = enabled ? doors.filter((d) => d.overview !== false) : [];
    const show = visible.length > 0;
    card.classList.toggle('hidden', !show);
    card.classList.toggle('home-doors-card--manage', homeManageOpen);
    syncHomeDoorsTileChecks(enabled, homeDoorsTileSensorsEnabled(data));
    if (!show) {
        if (grid.children.length) grid.innerHTML = '';
        grid.dataset.sig = '';
        return;
    }
    const groups = homeDoorSectionOrder(data)
        .map((section) => ({ section, rows: visible.filter((d) => homeDoorSectionOf(d) === section) }))
        .filter((group) => group.rows.length);
    const sig = homeDoorTileSignature(data, doors);
    if (grid.dataset.sig !== sig) {
        grid.dataset.sig = sig;
        grid.innerHTML = groups.map((group) => homeDoorSectionHtml(group.section, group.rows)).join('');
        return;
    }
    groups.forEach((group) => {
        const heading = grid.querySelector(`[data-home-door-section="${CSS.escape(group.section)}"] .home-room`);
        heading?.classList.toggle('is-on', group.rows.some(homeMemberIsOpen));
    });
    visible.forEach((d) => {
        const id = String(d.id || '');
        if (id === '') return;
        const el = grid.querySelector(`[data-home-id="${CSS.escape(id)}"]`);
        if (!el) return;
        const name = el.querySelector('.home-device-name');
        if (name) {
            const emoji = homeContactEmoji(d) || (String(d.kind || '') === 'sensor' && homeContactRole(d) === 'window' ? '🪟' : '🚪');
            name.textContent = `${emoji} ${homeDoorOverviewDisplayName(d)}`;
        }
        let titleWrap = el.querySelector('.home-device-title');
        if (!titleWrap && name?.parentElement) {
            titleWrap = document.createElement('div');
            titleWrap.className = 'home-device-title';
            name.parentElement.insertBefore(titleWrap, name);
            titleWrap.appendChild(name);
        }
        let changed = el.querySelector('[data-home-open-changed]');
        const changedText = String(d.open_changed_text || '').trim();
        if (changedText) {
            if (!changed && titleWrap) {
                changed = document.createElement('p');
                changed.className = 'home-device-changed';
                changed.setAttribute('data-home-open-changed', '');
                titleWrap.appendChild(changed);
            }
            if (changed) {
                changed.textContent = changedText;
                const at = Number(d.open_changed_at || 0);
                try {
                    changed.title = at > 0 ? new Date(at * 1000).toLocaleString() : changedText;
                } catch {
                    changed.title = changedText;
                }
            }
        } else if (changed) {
            changed.remove();
        }
        const actions = el.querySelector('.home-device-actions');
        const status = el.querySelector('[data-home-dps]');
        if (actions) {
            let label = String(d.dps_label || '').trim();
            if (!label && d.has_open) {
                const st = String(d.status || '').trim();
                if (/(^|[·\s])(Open|Closed)(\s|$|[·])/i.test(st)) label = st;
            }
            if (!label) {
                label = d.open === true ? 'Open' : (d.open === false && (d.has_dps || d.dps || d.has_open) ? 'Closed' : (status?.textContent || ''));
            }
            const climate = homeDeviceHasClimate(d) || unifiStatusLooksClimate(label) || unifiStatusLooksClimate(d.status);
            const wantHistory = climate && d.id;
            const isHistoryBtn = status?.hasAttribute('data-sensor-history');
            if (wantHistory !== isHistoryBtn || !status) {
                const html = unifiDpsMetaHtml(d, 'data-home-dps');
                if (status) {
                    status.outerHTML = html || '';
                } else if (html) {
                    actions.insertAdjacentHTML('afterbegin', html);
                }
            } else if (status) {
                if (label) status.textContent = label;
                status.classList.toggle('is-open', d.open === true || d.dps === 'open' || d.dps === 'opened' || /^Open\b/i.test(String(label || '')));
                if (wantHistory) {
                    status.setAttribute('data-sensor-history', String(d.id || ''));
                    status.setAttribute('data-sensor-history-name', homeDoorOverviewDisplayName(d));
                    status.setAttribute('title', 'Climate history');
                    status.classList.add('home-device-meta--history');
                }
            }
        }
        patchUnifiDoorLockButton(el, d);
    });
}

function syncHomeDoorsTileChecks(enabled, sensors) {
    const on = enabled !== false;
    const sensorsOn = Boolean(sensors);
    const homeBox = document.getElementById('home-doors-tile');
    if (homeBox) homeBox.checked = on;
    if (els.settingsUnifiDoorsTile) els.settingsUnifiDoorsTile.checked = on;
    const homeSensors = document.getElementById('home-doors-tile-sensors');
    if (homeSensors) homeSensors.checked = sensorsOn;
    if (els.settingsUnifiDoorsTileSensors) els.settingsUnifiDoorsTileSensors.checked = sensorsOn;
}

async function saveHomeDoorsTile(show) {
    const sensors = homeDoorsTileSensorsEnabled(homeDash);
    syncHomeDoorsTileChecks(show, sensors);
    if (homeDash) homeDash.doors_tile = Boolean(show);
    if (!show && homeDash) homeDash.unifi_doors = [];
    renderHomeDoorsTile(homeDash);
    try {
        const data = await unifiApi({ action: 'doors_tile', show: Boolean(show) }, 8000);
        if (!data?.ok) throw new Error(data?.error || 'Could not update doors tile');
        loadHomeDashboard({ patch: true, force: true });
    } catch (err) {
        showToast(err.message || 'Could not update doors tile', 'error');
        if (homeDash) homeDash.doors_tile = !show;
        syncHomeDoorsTileChecks(!show, sensors);
        renderHomeDoorsTile(homeDash);
    }
}

async function saveHomeDoorsTileSensors(show) {
    const enabled = homeDoorsTileEnabled(homeDash);
    syncHomeDoorsTileChecks(enabled, show);
    if (homeDash) homeDash.doors_tile_sensors = Boolean(show);
    renderHomeDoorsTile(homeDash);
    try {
        const data = await unifiApi({ action: 'doors_tile_sensors', show: Boolean(show) }, 8000);
        if (!data?.ok) throw new Error(data?.error || 'Could not update door sensors');
        loadHomeDashboard({ patch: true, force: true });
    } catch (err) {
        showToast(err.message || 'Could not update door sensors', 'error');
        if (homeDash) homeDash.doors_tile_sensors = !show;
        syncHomeDoorsTileChecks(enabled, !show);
        renderHomeDoorsTile(homeDash);
    }
}

function patchUnifiDoorLockButton(root, d) {
    if (!root) return;
    const btn = root.querySelector('[data-unifi-cmd="unlock"], [data-unifi-cmd="lock"], [data-home-unifi-cmd="unlock"], [data-home-unifi-cmd="lock"], [data-home-unifi-unlock]');
    if (!btn) return;
    btn.textContent = unifiDoorLockLabel(d);
    if (btn.hasAttribute('data-unifi-cmd')) btn.setAttribute('data-unifi-cmd', 'unlock');
    if (btn.hasAttribute('data-home-unifi-cmd') && !['open', 'close', 'stop'].includes(String(btn.getAttribute('data-home-unifi-cmd') || ''))) {
        btn.setAttribute('data-home-unifi-cmd', 'unlock');
    }
}

function unifiDoorCommandToast(cmd) {
    if (cmd === 'unlock' || cmd === 'lock') return 'Unlock sent';
    return `${cmd} sent`;
}

function unifiStatusLooksClimate(labelOrStatus) {
    const s = String(labelOrStatus || '');
    return /°/.test(s) || /%\s*RH/i.test(s);
}

function unifiDpsMetaHtml(d, attr) {
    let label = String(d?.dps_label || '').trim()
        || (d?.dps === 'open' || d?.dps === 'opened' ? 'Open' : (d?.dps === 'close' || d?.dps === 'closed' ? 'Closed' : ''));
    // Protect contact sensors pack Open/Closed · temp · RH into status.
    if ((!label || /^(Open|Closed)$/i.test(label)) && d?.has_open) {
        const status = String(d?.status || '').trim();
        if (/(^|[·\s])(Open|Closed)(\s|$|[·])/i.test(status) && /[·°%]/.test(status)) {
            label = status;
        }
    }
    if (!label && d?.open === true) label = 'Open';
    if (!label && d?.open === false && (d?.has_dps || d?.has_open)) label = 'Closed';
    if (!label) {
        const status = String(d?.status || '');
        if (/(^|[·\s])Open(\s|$|[·])/i.test(status)) label = status.includes('·') ? status : 'Open';
        else if (/(^|[·\s])Closed(\s|$|[·])/i.test(status)) label = status.includes('·') ? status : 'Closed';
    }
    if (!label && !d?.has_dps && !d?.has_open) return '';
    const open = /^Open\b/i.test(label) || d?.open === true;
    const climate = homeDeviceHasClimate(d) || unifiStatusLooksClimate(label) || unifiStatusLooksClimate(d?.status);
    const cls = `home-device-meta${open ? ' is-open' : ''}${climate ? ' home-device-meta--history' : ''}`;
    if (climate && d?.id) {
        return `<button type="button" class="${cls}" ${attr} data-sensor-history="${escapeHtml(d.id)}" data-sensor-history-name="${escapeHtml(d.name || '')}" title="Climate history">${escapeHtml(label || '—')}</button>`;
    }
    return `<span class="${cls}" ${attr}>${escapeHtml(label || '—')}</span>`;
}

function unifiDeviceCardHtml(d) {
    const kind = String(d.kind || '');
    const on = Boolean(d.on);
    if (kind === 'camera') {
        return `<article class="unifi-camera-card" data-unifi-id="${escapeHtml(d.id)}">
            ${unifiLiveOpenHtml(d, 'unifi-camera-still')}
            <p class="unifi-camera-name">${escapeHtml(d.name || 'Camera')}</p>
            <p class="hint unifi-card-status">${escapeHtml(d.status || '')}</p>
        </article>`;
    }
    if (kind === 'light' || kind === 'relay') {
        const label = kind === 'relay' ? 'Relay' : 'Light';
        const attr = kind === 'relay' ? 'data-unifi-relay' : 'data-unifi-light';
        return `<article class="home-device${on ? ' is-on' : ''}" data-unifi-id="${escapeHtml(d.id)}">
            <div class="home-device-label">
                <span class="home-device-dot" aria-hidden="true"></span>
                <p class="home-device-name">${escapeHtml(d.name || label)}</p>
                <span class="home-device-kind">${label}</span>
            </div>
            <div class="home-device-actions">
                <button type="button" class="btn btn-secondary btn-compact" ${attr}="${escapeHtml(d.id)}">${on ? 'Off' : 'On'}</button>
                ${kind === 'relay' ? autoOffCountdownHtml(d) : ''}
            </div>
        </article>`;
    }
    if (kind === 'door' || kind === 'hub') {
        const bound = kind !== 'hub' || Boolean(d.door_id);
        const gate = d.gate
            ? `<button type="button" class="btn btn-secondary btn-compact" data-unifi-door="${escapeHtml(d.id)}" data-unifi-cmd="open">Open</button>
               <button type="button" class="btn btn-secondary btn-compact" data-unifi-door="${escapeHtml(d.id)}" data-unifi-cmd="close">Close</button>
               <button type="button" class="btn btn-secondary btn-compact" data-unifi-door="${escapeHtml(d.id)}" data-unifi-cmd="stop">Stop</button>`
            : '';
        const unlock = bound
            ? unifiDoorLockButtonHtml(d)
            : '';
        const kindLabel = kind === 'hub' ? 'Controller' : 'Door';
        const dps = unifiDpsMetaHtml(d, 'data-unifi-dps');
        return `<article class="home-device${on ? ' is-on' : ''}" data-unifi-id="${escapeHtml(d.id)}">
            <div class="home-device-label">
                <span class="home-device-dot" aria-hidden="true"></span>
                <p class="home-device-name">${escapeHtml(d.name || kindLabel)}</p>
                <span class="home-device-kind">${kindLabel}</span>
            </div>
            <div class="home-device-actions">${dps}${unlock}${gate}</div>
        </article>`;
    }
    const climate = homeDeviceHasClimate(d);
    const meta = climate
        ? `<button type="button" class="home-device-meta home-device-meta--history" data-unifi-dps data-sensor-history="${escapeHtml(d.id)}" data-sensor-history-name="${escapeHtml(d.name || '')}" title="Climate history">${escapeHtml(d.status || '—')}</button>`
        : `<span class="home-device-meta" data-unifi-dps>${escapeHtml(d.status || '—')}</span>`;
    return `<article class="home-device${on ? ' is-on' : ''}" data-unifi-id="${escapeHtml(d.id)}">
        <div class="home-device-label">
            <span class="home-device-dot" aria-hidden="true"></span>
            <p class="home-device-name">${escapeHtml(d.name || 'Sensor')}</p>
            <span class="home-device-kind">${escapeHtml(unifiKindLabel(d))}</span>
        </div>
        <div class="home-device-actions">${meta}</div>
    </article>`;
}

function patchUnifiWrap(wrap, items, htmlFn) {
    if (!wrap) return;
    if (!items.length) {
        if (wrap.children.length) wrap.innerHTML = '';
        return;
    }
    const seen = new Set();
    items.forEach((d) => {
        const id = String(d.id || '');
        if (id === '') return;
        seen.add(id);
        let el = wrap.querySelector(`[data-unifi-id="${CSS.escape(id)}"]`);
        if (!el) {
            wrap.insertAdjacentHTML('beforeend', htmlFn(d));
            return;
        }
        el.classList.toggle('is-on', Boolean(d.on));
        const name = el.querySelector('.unifi-camera-name, .home-device-name');
        if (name && d.name) name.textContent = d.name;
        const status = el.querySelector('[data-unifi-dps], .unifi-card-status, .home-device-meta');
        if (status) {
            const label = String(d.dps_label || d.status || '').trim();
            if (label) status.textContent = label;
            status.classList.toggle('is-open', d.open === true || d.dps === 'open' || d.dps === 'opened' || /^Open\b/i.test(label));
        }
        const toggleBtn = el.querySelector('[data-unifi-light], [data-unifi-relay]');
        if (toggleBtn) toggleBtn.textContent = d.on ? 'Off' : 'On';
        patchUnifiDoorLockButton(el, d);
    });
    [...wrap.querySelectorAll('[data-unifi-id]')].forEach((el) => {
        const id = el.getAttribute('data-unifi-id') || '';
        if (id && !seen.has(id)) el.remove();
    });
}

function renderUnifiDashboard(data, { replace = false } = {}) {
    unifiDash = data || unifiDash;
    const status = document.getElementById('unifi-status');
    if (status) {
        const err = data?.error || data?.config?.last_error;
        const n = (data?.devices || []).length;
        const pe = data?.protect_events || {};
        let peBit = '';
        if (data?.config?.protect_api_key_set) {
            if (pe.ok || pe.subscriber_ok) {
                const hits = Number(pe.event_hits || 0);
                peBit = hits > 0
                    ? ` · detections live (${hits})`
                    : ' · detections listening';
            } else {
                const peErr = String(pe.last_error || '').trim();
                peBit = peErr
                    ? ` · detections offline (${peErr})`
                    : ' · detections offline';
            }
        }
        status.textContent = data?.ok
            ? `UniFi: connected · ${n} device${n === 1 ? '' : 's'}${peBit}`
            : `UniFi: ${err || 'not configured'}`;
    }
    const cameras = data?.cameras || [];
    const camWrap = document.getElementById('unifi-cameras');
    if (camWrap) {
        if (!replace && camWrap.querySelector('[data-unifi-id]')) {
            patchUnifiWrap(camWrap, cameras, unifiDeviceCardHtml);
        } else {
            camWrap.innerHTML = cameras.length
                ? cameras.map((d) => unifiDeviceCardHtml(d)).join('')
                : '<p class="hint">No Protect cameras yet. Add an API key in Settings → UniFi and tap Test.</p>';
        }
    }
    patchUnifiWrap(document.getElementById('unifi-lights'), data?.lights || [], unifiDeviceCardHtml);
    patchUnifiWrap(document.getElementById('unifi-relays'), data?.relays || [], unifiDeviceCardHtml);
    patchUnifiWrap(document.getElementById('unifi-hubs'), data?.hubs || [], unifiDeviceCardHtml);
    patchUnifiWrap(document.getElementById('unifi-doors'), data?.doors || [], unifiDeviceCardHtml);
    patchUnifiWrap(document.getElementById('unifi-sensors'), data?.sensors || [], unifiDeviceCardHtml);
    renderUnifiSpeakers(data, { replace });
    syncRadioPlayerChrome({
        unifiModuleOn: Array.isArray(lastHub?.enabled) && lastHub.enabled.some((m) => m.id === 'unifi'),
        speakersEnabled: unifiSpeakersEnabled(data),
        radio: data?.radio || null,
    });
    renderUnifiHomePicker(data, { replace });
    ensureUnifiStillRefresh();
}

function unifiSpeakersEnabled(data) {
    const src = data?.config || data;
    if (src && Object.prototype.hasOwnProperty.call(src, 'speakers_enabled')) {
        return src.speakers_enabled !== false;
    }
    if (data && Object.prototype.hasOwnProperty.call(data, 'speakers_enabled')) {
        return data.speakers_enabled !== false;
    }
    return true;
}

const UNIFI_SPEAKER_PICK_KEY = 'yarbo.unifi.speakerTargets';

function readUnifiSpeakerPick() {
    try {
        const raw = localStorage.getItem(UNIFI_SPEAKER_PICK_KEY);
        if (!raw) return null;
        const parsed = JSON.parse(raw);
        if (!Array.isArray(parsed)) return null;
        return parsed.map((id) => String(id)).filter(Boolean);
    } catch {
        return null;
    }
}

function writeUnifiSpeakerPick(ids) {
    try {
        localStorage.setItem(UNIFI_SPEAKER_PICK_KEY, JSON.stringify([...new Set(ids.map(String).filter(Boolean))]));
    } catch { /* ignore */ }
}

let radioPlayerOpen = false;
let radioSpeakersEnabled = true;
let radioStatusPollTimer = 0;
let radioStatusPollGen = 0;
/** Ignore remote Idle/Playing for a moment after this tab's own Play/Stop/Announcement. */
let radioLocalCommandUntil = 0;
/** Ignore speaker/volume/settings restores (Safari iPhone page restore fires change). */
let radioIgnoreSpeakerChangesUntil = 0;
let radioIgnoreVolumeChangesUntil = 0;
let radioIgnoreSpeakersEnabledUntil = 0;

function armRadioFormIgnore(ms = 60000, { speakers = true, volume = true, enabled = true } = {}) {
    // Stay armed until a real radio tap clears it — Safari can restore forms late.
    const until = Date.now() + Math.max(0, ms);
    if (speakers) {
        radioIgnoreSpeakerChangesUntil = Math.max(radioIgnoreSpeakerChangesUntil, until);
    }
    if (volume) {
        radioIgnoreVolumeChangesUntil = Math.max(radioIgnoreVolumeChangesUntil, until);
    }
    if (enabled) {
        radioIgnoreSpeakersEnabledUntil = Math.max(radioIgnoreSpeakersEnabledUntil, until);
    }
}
armRadioFormIgnore(60000);

function radioIsAnnouncement(radio = {}) {
    const id = String(radio?.station_id || '');
    const name = String(radio?.station_name || '');
    return id === 'announce' || /announc/i.test(name);
}

function setRadioPlayingBadge(playing, stationName = '', stationId = '') {
    const on = Boolean(playing);
    const announce = stationId === 'announce' || /announc/i.test(String(stationName || ''));
    els.radioOpen?.classList.toggle('is-playing', on);
    els.radioOpen?.classList.toggle('is-announcing', on && announce);
    if (!els.radioPlayingBadge) return;
    els.radioPlayingBadge.classList.toggle('hidden', !on);
    els.radioPlayingBadge.classList.toggle('is-announce', on && announce);
    els.radioPlayingBadge.setAttribute('aria-hidden', on ? 'false' : 'true');
    const label = stationName
        ? `Playing ${stationName}`
        : (announce ? 'Playing announcement' : 'Radio playing');
    els.radioPlayingBadge.title = label;
    els.radioPlayingBadge.textContent = on ? (announce ? '📣' : '🔊') : '';
    if (els.radioOpen) {
        els.radioOpen.setAttribute('aria-label', on ? `Radio Player, ${label}` : 'Radio Player');
    }
}

function stopRadioStatusPoll() {
    // Bump generation so any in-flight radio_status response is ignored — otherwise a
    // late Idle reply after Stop (or after an announcement ends) wipes the next Play badge.
    radioStatusPollGen += 1;
    if (radioStatusPollTimer) {
        clearInterval(radioStatusPollTimer);
        radioStatusPollTimer = 0;
    }
}

function pickRadioState(remoteRadio) {
    const local = unifiDash?.radio || null;
    if (Date.now() < radioLocalCommandUntil && local) {
        return local;
    }
    return remoteRadio ?? local ?? null;
}

function syncRadioStatusPoll(radio, { restart = false } = {}) {
    // Keep watching while the Radio button is shown (even when Idle) so other devices
    // see the next Play after this tab watched an announcement/station end.
    if (restart) stopRadioStatusPoll();
    if (radioSpeakersEnabled !== false) startRadioStatusPoll();
    else stopRadioStatusPoll();
}

/** Call after Play / Stop / Announcement so stale polls cannot clobber the new state. */
function applyRadioCommandResult(radio, { holdMs = 5000 } = {}) {
    radioLocalCommandUntil = Math.max(radioLocalCommandUntil, Date.now() + Math.max(0, holdMs));
    stopRadioStatusPoll();
    if (radio && typeof radio === 'object') {
        if (!unifiDash) unifiDash = {};
        unifiDash.radio = radio;
    }
    startRadioStatusPoll();
}

function startRadioStatusPoll() {
    if (radioStatusPollTimer) return;
    const gen = radioStatusPollGen;
    radioStatusPollTimer = window.setInterval(async () => {
        if (gen !== radioStatusPollGen) return;
        try {
            const data = await unifiApi({ action: 'radio_status' }, 8000);
            if (gen !== radioStatusPollGen) return;
            if (!data || data.ok === false) return;
            const remote = data.radio || null;
            if (remote && Date.now() >= radioLocalCommandUntil) {
                if (!unifiDash) unifiDash = {};
                unifiDash.radio = remote;
                if (Array.isArray(data.speakers)) unifiDash.speakers = data.speakers;
                if (Array.isArray(data.stations)) unifiDash.stations = data.stations;
                if (Object.prototype.hasOwnProperty.call(data, 'speakers_enabled')) {
                    unifiDash.speakers_enabled = data.speakers_enabled;
                }
                if (data.airplay) unifiDash.airplay = data.airplay;
            }
            const live = pickRadioState(remote);
            renderUnifiSpeakers(
                unifiDash
                    ? { ...unifiDash, radio: live || unifiDash.radio, airplay: data.airplay || unifiDash.airplay }
                    : data,
                { replace: false },
            );
            syncRadioPlayerChrome({
                unifiModuleOn: Array.isArray(lastHub?.enabled) && lastHub.enabled.some((m) => m.id === 'unifi'),
                speakersEnabled: unifiSpeakersEnabled(unifiDash || data),
                radio: live,
            });
            // Stay subscribed while Idle so a Play from another phone still updates this tab.
        } catch {
            /* keep watching */
        }
    }, 2000);
}

function syncRadioPlayerChrome({ unifiModuleOn, speakersEnabled, radio } = {}) {
    if (typeof speakersEnabled === 'boolean') radioSpeakersEnabled = speakersEnabled;
    const show = Boolean(unifiModuleOn) && radioSpeakersEnabled !== false;
    els.radioOpenWrap?.classList.toggle('hidden', !show);
    if (!show) {
        if (radioPlayerOpen) closeRadioPlayerModal({ stopIfNeeded: false });
        setRadioPlayingBadge(false);
        stopRadioStatusPoll();
        // Playback is server-owned (Protect / HomePod). Never radio_stop from chrome
        // sync — a phone putting the tab away and coming back used to cut music when
        // UniFi looked briefly "off" before hub status landed. Only Stop / Speakers off.
        return;
    }
    const live = radio || unifiDash?.radio || null;
    if (live) {
        setRadioPlayingBadge(Boolean(live.playing), live.station_name || '', live.station_id || '');
    } else {
        setRadioPlayingBadge(false);
    }
    // Always watch once the Radio control is visible (Idle or Playing).
    startRadioStatusPoll();
}

async function ensureRadioPlayerData({ force = false } = {}) {
    const need = force
        || !unifiDash
        || !Array.isArray(unifiDash.stations)
        || !Array.isArray(unifiDash.speakers);
    if (!need) {
        renderUnifiSpeakers(unifiDash, { replace: false });
        return unifiDash;
    }
    try {
        const data = await unifiApi(null, 12000);
        if (data && data.ok !== false) {
            unifiDash = { ...unifiDash, ...data };
            renderUnifiSpeakers(unifiDash, { replace: true });
            syncRadioPlayerChrome({
                unifiModuleOn: Array.isArray(lastHub?.enabled) && lastHub.enabled.some((m) => m.id === 'unifi'),
                speakersEnabled: unifiSpeakersEnabled(unifiDash),
                radio: unifiDash.radio || null,
            });
        }
        return data;
    } catch {
        return null;
    }
}

async function openRadioPlayerModal() {
    if (!els.radioPlayerModal || els.radioOpenWrap?.classList.contains('hidden')) return;
    if (settingsModalOpen) closeSettingsModal();
    radioPlayerOpen = true;
    // Opening the player is an intentional act — allow speaker ticks immediately
    // even if pageshow/visibility still has the Safari restore ignore armed.
    radioIgnoreSpeakerChangesUntil = 0;
    els.radioPlayerModal.classList.remove('hidden');
    els.radioOpen?.classList.add('is-active');
    els.radioOpen?.setAttribute('aria-expanded', 'true');
    document.body.classList.add('modal-open');
    syncRadioAnnounceChrome();
    await ensureRadioPlayerData({ force: !unifiDash?.stations?.length });
}

function closeRadioPlayerModal({ stopIfNeeded = false } = {}) {
    if (!els.radioPlayerModal) return;
    radioPlayerOpen = false;
    els.radioPlayerModal.classList.add('hidden');
    els.radioOpen?.classList.remove('is-active');
    els.radioOpen?.setAttribute('aria-expanded', 'false');
    syncBodyModalClass();
    // stopIfNeeded is ignored — closing the modal must never stop server playback.
    void stopIfNeeded;
}

function renderUnifiSpeakers(data, { replace = false } = {}) {
    const wrap = els.unifiSpeakers;
    if (!wrap) return;
    // Header chrome owns show/hide; modal controls stay mounted.

    const stations = Array.isArray(data?.stations) ? data.stations : [];
    const speakers = Array.isArray(data?.speakers) ? data.speakers : [];
    const radio = data?.radio || {};
    const stationSel = els.unifiRadioStation;
    if (stationSel && (replace || !stationSel.options.length || stationSel.dataset.count !== String(stations.length))) {
        const prev = stationSel.value || radio.station_id || '';
        stationSel.innerHTML = stations.length
            ? stations.map((s) => `<option value="${escapeHtml(s.id)}">${escapeHtml(s.name)}</option>`).join('')
            : '<option value="">No stations — add some in Settings</option>';
        stationSel.dataset.count = String(stations.length);
        if (prev && [...stationSel.options].some((o) => o.value === prev)) stationSel.value = prev;
        else if (radio.station_id) stationSel.value = radio.station_id;
    }

    const list = els.unifiRadioSpeakers;
    const fromRadio = Array.isArray(radio.targets) ? radio.targets.map(String).filter(Boolean) : [];
    const acceptRemote = Date.now() >= radioLocalCommandUntil;
    if (list && (replace || !list.querySelector('[data-unifi-speaker]'))) {
        if (!speakers.length) {
            list.innerHTML = '<p class="hint">No speaker-capable Protect cameras yet (look for G3 Reader Pro / doorbells with a speaker).</p>';
        } else {
            // Prefer server targets (shared across browsers), then DOM / localStorage.
            const fromDom = [...list.querySelectorAll('input[data-unifi-speaker]:checked')]
                .map((el) => el.value)
                .filter(Boolean);
            const fromStore = readUnifiSpeakerPick();
            let selectedIds;
            if (acceptRemote && fromRadio.length) {
                selectedIds = fromRadio;
            } else if (fromDom.length || list.querySelector('input[data-unifi-speaker]')) {
                selectedIds = fromDom;
            } else if (fromStore) {
                selectedIds = fromStore;
            } else if (fromRadio.length) {
                selectedIds = fromRadio;
            } else {
                selectedIds = null; // first paint: tick all
            }
            const selected = selectedIds === null ? null : new Set(selectedIds);
            // Safari iPhone can fire change on restored checkboxes after a reload;
            // ignore those so we do not radio_targets (rebuild/stop) while Playing.
            // Short window only — the open-modal path clears speaker ignore so taps work.
            armRadioFormIgnore(1500, { volume: false, enabled: false });
            list.innerHTML = speakers.map((s) => {
                const id = s.native_id || String(s.id || '').replace(/^unifi:camera:/, '');
                const checked = selected === null ? true : selected.has(id);
                const kind = s.kind === 'homepod' ? ' · HomePod' : '';
                return `<label class="unifi-radio-speaker"><input type="checkbox" data-unifi-speaker value="${escapeHtml(id)}" ${checked ? 'checked' : ''}><span>${escapeHtml(s.name || id)}${kind}</span></label>`;
            }).join('');
            writeUnifiSpeakerPick(unifiSelectedSpeakerIds());
        }
    } else if (list && acceptRemote && fromRadio.length) {
        // Keep open tabs in sync without rebuilding the whole list.
        // Programmatic .checked does not fire change — do not arm speaker ignore
        // here (that used to block every real tap for 2.5s on a 2s poll).
        syncSpeakerChecksFromIds(fromRadio);
    }

    if (
        stationSel
        && acceptRemote
        && radio.station_id
        && radio.station_id !== 'announce'
        && radio.station_id !== 'airplay'
        && document.activeElement !== stationSel
        && [...stationSel.options].some((o) => o.value === radio.station_id)
    ) {
        stationSel.value = radio.station_id;
    }

    const vol = Number.isFinite(Number(radio.volume)) ? Number(radio.volume) : 60;
    if (els.unifiRadioVolume && (replace || document.activeElement !== els.unifiRadioVolume)) {
        if (acceptRemote || replace) els.unifiRadioVolume.value = String(vol);
    }
    if (els.unifiRadioVolumeLabel) els.unifiRadioVolumeLabel.textContent = `${els.unifiRadioVolume?.value || vol}%`;

    if (els.unifiRadioStatus) {
        if (radio.playing) {
            const name = radio.station_name
                || (radioIsAnnouncement(radio) ? 'Announcement' : 'station');
            els.unifiRadioStatus.textContent = `Playing · ${name}${radio.error ? ' · ' + radio.error : ''}`;
        } else if (radio.error) {
            els.unifiRadioStatus.textContent = radio.error;
        } else {
            els.unifiRadioStatus.textContent = 'Idle';
        }
    }
    setRadioPlayingBadge(Boolean(radio.playing), radio.station_name || '', radio.station_id || '');
    syncRadioStatusPoll(radio);
    renderUnifiAirplayStatus(data?.airplay || unifiDash?.airplay || null, radio);
}

function syncSpeakerChecksFromIds(ids) {
    const set = new Set((ids || []).map(String).filter(Boolean));
    let changed = false;
    document.querySelectorAll('#unifi-radio-speakers input[data-unifi-speaker]').forEach((el) => {
        const next = set.has(el.value);
        if (el.checked !== next) {
            el.checked = next;
            changed = true;
        }
    });
    if (changed || set.size) writeUnifiSpeakerPick([...set]);
}

function renderUnifiAirplayStatus(airplay, radio = null) {
    if (!els.unifiAirplayStatus) return;
    const ap = airplay && typeof airplay === 'object' ? airplay : {};
    const name = ap.name || 'Yarbo Speakers';
    const missing = ap.installed === false;
    const client = String(ap.client_name || '').trim();
    const airplayPlaying = Boolean(radio?.playing && radio?.station_id === 'airplay');
    // Only trust radio.playing for AirPlay — never show Playing from session flags alone.
    if (airplayPlaying) {
        const who = client
            || (radio?.station_name && String(radio.station_name).toLowerCase() !== 'airplay'
                ? String(radio.station_name)
                : 'AirPlay device');
        els.unifiAirplayStatus.textContent = `Playing from ${who}`;
    } else if (ap.armed || ap.running) {
        let msg = `Available as ${name} — waiting for a device`;
        // Control Center / multi-room needs AirPlay 2 (nqptp). Classic AirPlay
        // still works from the Music app without it.
        if (ap.nqptp === false) {
            msg += ' · Control Center needs nqptp (AirPlay 2) — try Music → AirPlay, or install nqptp on the Pi';
        }
        if (ap.avahi === false) {
            msg += ' · avahi-daemon is off (iPhones will not see this name)';
        }
        els.unifiAirplayStatus.textContent = msg;
    } else if (missing) {
        els.unifiAirplayStatus.textContent = ap.error
            || 'shairport-sync not installed — tap Start AirPlay to install it';
    } else {
        els.unifiAirplayStatus.textContent = 'AirPlay off';
    }
    if (els.unifiAirplayStart) {
        // Keep enabled so a tap can retry apt install via the ensure script.
        els.unifiAirplayStart.disabled = false;
        els.unifiAirplayStart.textContent = missing ? 'Install & start AirPlay' : 'Start AirPlay';
    }
}

function unifiSelectedSpeakerIds() {
    return [...document.querySelectorAll('#unifi-radio-speakers input[data-unifi-speaker]:checked')]
        .map((el) => el.value)
        .filter(Boolean);
}

function renderUnifiStationsEditor(stations) {
    const list = els.settingsUnifiStationsList;
    if (!list) return;
    const rows = Array.isArray(stations) && stations.length
        ? stations
        : [{ id: '', name: '', url: '' }];
    list.innerHTML = rows.map((s, i) => `
        <div class="unifi-station-row" data-station-row>
            <input type="text" data-station-name placeholder="Name" value="${escapeHtml(s.name || '')}" aria-label="Station name ${i + 1}">
            <input type="url" data-station-url placeholder="https://… stream URL" value="${escapeHtml(s.url || '')}" aria-label="Station URL ${i + 1}">
            <button type="button" class="btn btn-secondary" data-station-remove aria-label="Remove station">✕</button>
        </div>
    `).join('');
}

function collectUnifiStationsFromEditor() {
    return [...document.querySelectorAll('#settings-unifi-stations-list [data-station-row]')].map((row) => ({
        name: row.querySelector('[data-station-name]')?.value.trim() || '',
        url: row.querySelector('[data-station-url]')?.value.trim() || '',
    })).filter((s) => s.name && s.url);
}

async function loadUnifiDashboard(opts = {}) {
    try {
        const data = await unifiApi(null, 20000);
        if (data && data.ok !== false) renderUnifiDashboard(data, { replace: Boolean(opts.replace) });
        else if (data?.error && !opts.silent) {
            const status = document.getElementById('unifi-status');
            if (status) status.textContent = `UniFi: ${data.error}`;
        }
    } catch (err) {
        if (opts.silent) return;
        const status = document.getElementById('unifi-status');
        if (!status) return;
        if (isAbortError(err)) {
            const n = (unifiDash?.devices || []).length;
            status.textContent = n > 0
                ? `UniFi: refreshing… · ${n} device${n === 1 ? '' : 's'} cached`
                : 'UniFi: still loading devices…';
            window.setTimeout(() => {
                if (activeModuleId === 'unifi' && !settingsModalOpen) {
                    loadUnifiDashboard({ silent: true, replace: false });
                }
            }, 2500);
            return;
        }
        status.textContent = `UniFi: ${err.message || 'unavailable'}`;
    }
}

function startUnifiPoll() {
    stopUnifiPoll();
    ensureAutoOffTick();
    loadUnifiDashboard({ replace: true });
    unifiPollTimer = window.setInterval(() => {
        if (activeModuleId !== 'unifi' || settingsModalOpen) return;
        loadUnifiDashboard({ silent: true });
    }, 15000);
}

function stopUnifiPoll() {
    if (unifiPollTimer) {
        clearInterval(unifiPollTimer);
        unifiPollTimer = 0;
    }
}

let homeDash = { devices: [], scenes: [], paper_devices: [], setup: {} };
let homePaperTabletId = '';
let homePaperFilter = '';
let homePaperSavingId = '';
let homeLoadBusy = false;
let homeLoadAborts = 0;
let homeStateTimer = 0;
let homeSetupPollTimer = 0;
let homebridgePollTimer = 0;
let homebridgeStatus = null;
let homebridgeMatterLinkKick = false;
let homeManageOpen = false;
let homeDoorSectionsOpen = null;
let homeDrag = null;
const homeExpandedRooms = new Set();
const homeExpandedGroups = new Set();
let homeSceneDraft = { id: '', name: '', included: {}, states: {} };
let homeSceneFilter = '';
let homeSceneListMode = 'all';
const homeSceneCollapsedRooms = new Set();
const homeSceneOpenRooms = new Set();
let autoPageOpen = false;
let autoDraft = null;
const HOME_AUTO_POWERWALL_ID = 'powerwall';
const HOME_AUTO_YARBO_ID = 'yarbo';
const HOME_AUTO_VESTABOARD_NIGHT_ID = 'vestaboard_night';
const HOME_AUTO_LYMOW_ID = 'lymow';
const HOME_AUTO_PW_METRICS = {
    battery: { label: 'Battery', unit: '%', step: 1, value: 50 },
    export: { label: 'Export', unit: 'W', step: 50, value: 500 },
    solar: { label: 'Solar', unit: 'W', step: 50, value: 200 },
    load: { label: 'Load', unit: 'W', step: 50, value: 1000 },
};
let homeAutoPlans = [];
let autoNameLocked = false;
let autoDrag = null;
let homeAutoTrayFilter = '';
let homeAutoTrayMode = 'all';
const homeAutoTrayCollapsed = new Set();
const homeAutoTrayOpen = new Set();
const homeAutoIfDeviceQuery = new Map();
const HOME_AUTO_TRAY_FOLD = new Set([
    'lights', 'heaters', 'plugs', 'switches', 'relays', 'sensors',
    'cameras', 'doors', 'controllers', 'vacuums', 'other',
]);

function homeResetSceneDraft() {
    homeSceneDraft = { id: '', name: '', included: {}, states: {} };
    homeSceneListMode = 'all';
}

function homeSceneEligible(d) {
    if (!d) return false;
    const kind = String(d.kind || '');
    if (homeIsUnifi(d)) {
        return kind === 'light' || kind === 'relay';
    }
    return kind !== 'vacuum' && kind !== 'camera' && kind !== 'sensor' && kind !== 'door' && kind !== 'hub';
}

function homeSceneStateForDevice(d, fallback) {
    const current = homeSceneDraft.states[d.id] || fallback || {};
    return {
        on: current.on !== undefined ? Boolean(current.on) : Boolean(d.on),
        brightness: current.brightness !== undefined && current.brightness !== null
            ? Number(current.brightness)
            : Number(d.brightness ?? (d.on ? 100 : 0)),
        hex: current.hex || d.color_hex || '#ffd27a',
        kelvin: current.kelvin || d.color_temp || 2700,
        adaptive: Boolean(current.adaptive),
        setpoint: current.setpoint !== undefined && current.setpoint !== null
            ? Number(current.setpoint)
            : (d.heating_setpoint != null ? Number(d.heating_setpoint) : 21),
    };
}

function homeFillSceneDraftFromOn() {
    const included = {};
    const states = {};
    (homeDash.devices || []).forEach((d) => {
        if (!homeSceneEligible(d) || !d.on) return;
        included[d.id] = true;
        states[d.id] = {
            on: true,
            brightness: d.dimmable ? Number(d.brightness ?? 100) : null,
            hex: d.colorable ? (d.color_hex || '#ffd27a') : null,
            kelvin: d.color_ct && !d.colorable ? Number(d.color_temp || 2700) : null,
            adaptive: false,
            setpoint: d.kind === 'heater' ? Number(d.heating_setpoint ?? 21) : null,
        };
    });
    homeSceneDraft.included = included;
    homeSceneDraft.states = states;
}

function homeLoadSceneDraft(scene) {
    const included = {};
    const states = {};
    (scene.actions || []).forEach((action) => {
        if (!action?.id) return;
        included[action.id] = true;
        states[action.id] = {
            on: Boolean(action.on),
            brightness: action.brightness,
            hex: action.color_hex || null,
            kelvin: action.color_temp || null,
            adaptive: Boolean(action.adaptive),
            setpoint: action.heating_setpoint != null ? Number(action.heating_setpoint) : null,
        };
    });
    homeSceneDraft = {
        id: scene.id || '',
        name: scene.name || '',
        included,
        states,
    };
    homeSceneListMode = 'in';
    homeSceneCollapsedRooms.clear();
    homeSceneOpenRooms.clear();
}

function readHomeSceneDraftFromDom() {
    const nameEl = document.getElementById('home-scene-name');
    if (nameEl) homeSceneDraft.name = String(nameEl.value || '');
    document.querySelectorAll('#home-scene-members [data-scene-member]').forEach((row) => {
        const id = row.getAttribute('data-scene-member');
        if (!id) return;
        const included = Boolean(row.querySelector('[data-scene-include]')?.checked);
        homeSceneDraft.included[id] = included;
        const prev = homeSceneDraft.states[id] || {};
        const onEl = row.querySelector('[data-scene-on]');
        const brightEl = row.querySelector('[data-scene-bright]');
        const colorEl = row.querySelector('[data-scene-color]');
        const kelvinEl = row.querySelector('[data-scene-kelvin]');
        const adaptiveEl = row.querySelector('[data-scene-adaptive]');
        const setEl = row.querySelector('[data-scene-setpoint]');
        homeSceneDraft.states[id] = {
            on: onEl ? Boolean(onEl.checked) : prev.on,
            brightness: brightEl ? Number(brightEl.value ?? 100) : prev.brightness,
            hex: colorEl ? (colorEl.value || null) : prev.hex,
            kelvin: kelvinEl ? (Number(kelvinEl.value || 0) || null) : prev.kelvin,
            adaptive: adaptiveEl ? Boolean(adaptiveEl.checked) : Boolean(prev.adaptive),
            setpoint: setEl ? (Number(setEl.value || 0) || null) : prev.setpoint,
        };
    });
}

function collectHomeSceneActions() {
    readHomeSceneDraftFromDom();
    const actions = [];
    (homeDash.devices || []).forEach((d) => {
        if (!homeSceneEligible(d) || !homeSceneDraft.included[d.id]) return;
        const st = homeSceneStateForDevice(d);
        const on = Boolean(st.on);
        const heater = String(d.kind || '') === 'heater';
        const adaptive = on && !heater && homeSceneCanAdaptive(d) && Boolean(st.adaptive);
        actions.push({
            id: d.id,
            on,
            brightness: on && d.dimmable && !heater ? Number(st.brightness ?? 100) : null,
            color_hex: on && !adaptive && d.colorable && !heater ? (st.hex || null) : null,
            color_temp: on && !adaptive && d.color_ct && !d.colorable && !heater ? Number(st.kelvin || 0) || null : null,
            adaptive,
            heating_setpoint: on && heater ? Number(st.setpoint || d.heating_setpoint || 21) : null,
        });
    });
    return actions;
}

function homeIsUnifi(d) {
    return d?.source === 'unifi' || String(d?.id || '').startsWith('unifi:');
}

function homeIsTahoma(d) {
    return d?.source === 'TaHoma' || String(d?.id || '').startsWith('tahoma:') || String(d?.kind || '') === 'cover';
}

function homeCanAdaptive(d) {
    if (!d || homeIsUnifi(d) || homeIsTahoma(d)) return false;
    const kind = String(d.kind || 'light');
    if (kind === 'heater' || kind === 'vacuum' || kind === 'switch' || kind === 'plug' || kind === 'button' || kind === 'tv' || kind === 'cover') return false;
    return Boolean(d.color_ct || d.colorable || d.color_hs || d.color_xy);
}

function homeSceneCanAdaptive(d) {
    return homeCanAdaptive(d);
}

function homeDeviceCanToggle(d) {
    if (!d) return false;
    if (d.unready) return false;
    if (d.available === false) return false;
    if (homeIsUnifi(d)) {
        const kind = String(d.kind || '');
        return kind === 'light' || kind === 'relay';
    }
    const kind = String(d.kind || 'light');
    if (kind === 'cover' || homeIsTahoma(d)) return false;
    // Controllable On/Off actuators named "switch" (Hue wall switch relay) get a toggle.
    if (kind === 'switch' && d.has_on_off) return true;
    return kind !== 'camera' && kind !== 'sensor' && kind !== 'door' && kind !== 'hub' && kind !== 'vacuum' && kind !== 'switch' && kind !== 'button' && kind !== 'tv';
}

function homeSwitchIsLoadRelay(d) {
    if (!d || !d.has_on_off) return false;
    const kind = String(d.kind || '');
    if (kind !== 'switch' && kind !== 'light') return false;
    const text = `${d.name || ''} ${d.product || ''} ${d.source || ''} ${d.vendor || ''}`.toLowerCase();
    // Dimmer / tap dial / button remotes — not a load. Hue wall modules ARE relays.
    if (/\b(dimmer\s*switch|tap\s*dial|smart\s*button|hue\s*button)\b/.test(text)) return false;
    if (/\b(button|remote)\b/.test(text) && text.includes('hue')) return false;
    // Custom names like Workbench: kind already switch + On/Off → load relay.
    if (kind === 'switch') return true;
    if (/\bwall\s*(module|switch)\b/.test(text)) return true;
    return /\bswitch\b/.test(text) && !/\b(light|lamp|bulb|spot|downlight)\b/.test(text);
}

function homeIsLight(d) {
    if (homeIsUnifi(d)) return d.kind === 'light';
    if (homeIsTahoma(d) || String(d?.kind || '') === 'cover') return false;
    if (!d?.kind || d.kind === 'light') return true;
    // Hue wall-switch relays with On/Off paint like lights (green name when on).
    return d.kind === 'switch' && homeSwitchIsLoadRelay(d);
}

function homeIsOutlet(d) {
    if (!d) return false;
    if (homeIsUnifi(d)) return String(d.kind || '') === 'relay';
    const kind = String(d.kind || '').toLowerCase();
    return kind === 'plug' || kind === 'relay';
}

function homeMembersHaveOutletOn(members) {
    return (members || []).some((d) => Boolean(d?.on) && homeIsOutlet(d));
}

function homeIsVacuum(d) {
    return String(d?.kind || '').toLowerCase() === 'vacuum';
}

function homeMembersHaveVacuumOn(members) {
    return (members || []).some((d) => Boolean(d?.on) && homeIsVacuum(d));
}

function homeMembersHaveLightOn(members) {
    return (members || []).some((d) => Boolean(d?.on) && homeIsLight(d));
}

function homeHeadingHasActive(members, lightOn) {
    if (lightOn === true || homeMembersHaveLightOn(members)) return true;
    if (homeMembersHaveOutletOn(members)) return true;
    // Working vacuum: green name-dot only (not the full is-on room tile).
    return homeMembersHaveVacuumOn(members);
}

function syncHomeHeadingActive(heading, members, lightOn) {
    if (!heading) return;
    const lights = lightOn == null ? homeMembersHaveLightOn(members) : Boolean(lightOn);
    heading.classList.toggle('is-on', lights);
    heading.classList.toggle('has-active', homeHeadingHasActive(members, lights));
}

function homeDeviceHoverTitle(d) {
    const bits = [d?.kind, d?.room, d?.product && d.product !== d.name ? d.product : '']
        .filter(Boolean);
    const extra = String(d?.last_trigger?.text || '').trim();
    if (!extra) return bits.join(' · ');
    return bits.length ? `${bits.join(' · ')}\n${extra}` : extra;
}

function homeIsSensorKind(d) {
    return String(d?.kind || '') === 'sensor';
}

function homeIsDoorKind(d) {
    const kind = String(d?.kind || '');
    return kind === 'door' || kind === 'hub';
}

function homeTileLightsUp(d) {
    if (homeIsTahoma(d) || String(d?.kind || '') === 'cover') {
        return homeCoverOpenPct(d) == null ? true : homeCoverOpenPct(d) > 0;
    }
    return !homeIsSensorKind(d) && !homeIsDoorKind(d) && String(d?.kind || '') !== 'camera';
}

function homeMemberIsOpen(d) {
    if (!d) return false;
    if (d.open === true) return true;
    const dps = String(d.dps || '').toLowerCase();
    if (dps === 'open' || dps === 'opened') return true;
    const label = String(d.dps_label || d.status || '');
    return /^Open\b/i.test(label);
}

function homeMemberHasMotion(d) {
    if (!d) return false;
    if (d.motion === true) return true;
    if (/\bMotion\b/i.test(String(d.status || ''))) return true;
    if (d.has_motion && d.on && !homeMemberIsOpen(d)) return true;
    return false;
}

function homeContactRole(d) {
    if (homeIsDoorKind(d)) return 'door';
    const assigned = String(d?.contact_kind || '').toLowerCase();
    if (assigned === 'window' || assigned === 'door') return assigned;
    if (/window/i.test(`${d?.name || ''} ${d?.product || ''}`)) return 'window';
    return 'door';
}

function homeCanAssignContact(d) {
    if (!d || homeIsDoorKind(d)) return false;
    if (d.can_assign_contact === true) return true;
    return homeAutoCanOpen(d) && (homeIsSensorKind(d) || d.has_open || d.has_dps);
}

function homeContactEmoji(d) {
    if (!d) return '';
    if (homeIsDoorKind(d) || homeCanAssignContact(d) || d.has_open || d.has_dps) {
        return homeContactRole(d) === 'window' ? '🪟' : '🚪';
    }
    return '';
}

function homeAlertIconsHtml(members) {
    const motion = (members || []).some((d) => homeMemberHasMotion(d));
    const door = (members || []).some((d) => homeMemberIsOpen(d) && homeContactRole(d) !== 'window');
    const windowOpen = (members || []).some((d) => homeMemberIsOpen(d) && homeContactRole(d) === 'window');
    if (!motion && !door && !windowOpen) return '';
    return `<span class="home-room-alerts">${
        (motion ? '<span class="home-room-alert" title="Motion" aria-label="Motion">👤</span>' : '')
        + (door ? '<span class="home-room-alert" title="Door open" aria-label="Door open">🚪</span>' : '')
        + (windowOpen ? '<span class="home-room-alert" title="Window open" aria-label="Window open">🪟</span>' : '')
    }</span>`;
}

function syncHomeHeadingAlerts(heading, members) {
    const label = heading?.querySelector('.home-device-label');
    if (!label) return;
    const html = homeAlertIconsHtml(members);
    const prev = label.querySelector('.home-room-alerts');
    if (!html) {
        prev?.remove();
        return;
    }
    const wrap = document.createElement('div');
    wrap.innerHTML = html;
    const node = wrap.firstElementChild;
    if (!node) return;
    if (prev) prev.replaceWith(node);
    else {
        const count = label.querySelector('.home-room-count');
        if (count) count.after(node);
        else label.append(node);
    }
}

function syncHomeAlertsForDevice(id) {
    const device = homeDeviceRecord(id);
    if (!device?.room_id) return;
    const devices = [...(homeDash.devices || []), ...(homeDash.hidden_devices || [])];
    const roomMembers = devices.filter((d) => d.room_id === device.room_id);
    const roomHeading = document.querySelector(`[data-home-room="${CSS.escape(device.room_id)}"]`);
    syncHomeHeadingAlerts(roomHeading, roomMembers);
    syncHomeHeadingActive(roomHeading, roomMembers);
    if (!device.group_id) return;
    const wrap = document.querySelector(`[data-home-group="${CSS.escape(device.group_id)}"]`);
    const groupMembers = roomMembers.filter((d) => d.group_id === device.group_id);
    const groupHeading = wrap?.querySelector('.home-group-heading') || wrap;
    syncHomeHeadingAlerts(groupHeading, groupMembers);
    syncHomeHeadingActive(groupHeading, groupMembers);
}

function homeMembersAllUnavailable(members) {
    const lights = (members || []).filter((d) => homeIsLight(d));
    return lights.length > 0 && lights.every((d) => d && d.available === false);
}

function homeMembersHaveLight(members) {
    return (members || []).some((d) => homeIsLight(d));
}

function homeMembersDimmable(members) {
    return (members || []).some((d) => homeIsLight(d) && (d.dimmable || (d.brightness != null && d.brightness !== '')));
}

function homeMembersAdaptive(members) {
    return (members || []).filter((d) => homeCanAdaptive(d));
}

function homeBrightPct(value) {
    const n = Number(value);
    if (!Number.isFinite(n)) return 0;
    return Math.max(0, Math.min(100, Math.round(n)));
}

function syncHomeBrightPct(input) {
    if (!input) return;
    const label = input.closest('.home-bright-wrap')?.querySelector('.home-bright-pct');
    if (label) label.textContent = `${homeBrightPct(input.value)}%`;
}

function homeBrightControlHtml(attr, value) {
    const pct = homeBrightPct(value);
    return `<span class="home-bright-wrap"><input type="range" min="0" max="100" value="${pct}" ${attr} class="home-bright" title="Brightness" aria-label="Brightness"><span class="home-bright-pct" aria-hidden="true">${pct}%</span></span>`;
}

function homeClusterAdaptiveHtml(attr, members) {
    const list = homeMembersAdaptive(members);
    if (!list.length) return '';
    const checked = list.every((d) => d.adaptive);
    return `<label class="home-adaptive" title="Warm at night, cooler in the day"><input type="checkbox" ${attr} ${checked ? 'checked' : ''}> Time of day</label>`;
}

function applyHomeClusterAdaptive(kind, id, on) {
    const devices = [...(homeDash.devices || []), ...(homeDash.hidden_devices || [])];
    devices
        .filter((d) => (kind === 'group' ? d.group_id === id : d.room_id === id))
        .filter((d) => homeCanAdaptive(d))
        .forEach((d) => {
            d.adaptive = on;
            const box = document.querySelector(`[data-home-id="${CSS.escape(d.id)}"] [data-home-adaptive]`);
            if (box) box.checked = on;
        });
}

function patchHomeBrightInput(input, value) {
    if (!input || value == null || value === '') return;
    if (document.activeElement !== input) input.value = String(homeBrightPct(value));
    syncHomeBrightPct(input);
}

function patchHomeClusterAdaptive(el, members) {
    const box = el?.querySelector('[data-home-group-adaptive], [data-home-room-adaptive]');
    if (!box) return;
    const list = homeMembersAdaptive(members);
    if (!list.length) return;
    box.checked = list.every((d) => d.adaptive);
}

function homeRoomSwitchable(room) {
    if (!room) return false;
    if (typeof room.switchable === 'boolean') return room.switchable;
    const devices = [...(homeDash?.devices || []), ...(homeDash?.hidden_devices || [])];
    return homeMembersHaveLight(devices.filter((d) => d.room_id === room.id));
}

function homeGroupSwitchable(group) {
    if (!group) return false;
    if (typeof group.switchable === 'boolean') return group.switchable;
    const devices = [...(homeDash?.devices || []), ...(homeDash?.hidden_devices || [])];
    return homeMembersHaveLight(devices.filter((d) => d.group_id === group.id));
}

function homeKindLabel(d) {
    if (homeIsUnifi(d)) {
        switch (String(d?.kind || '')) {
            case 'camera':
                return 'Camera';
            case 'door':
                return '🚪 Door';
            case 'hub':
                return '🚪 Controller';
            case 'sensor':
                if (homeCanAssignContact(d) || d.has_open || d.has_dps
                    || d.product === 'Door position sensor' || String(d.native_id || '').startsWith('dps-')) {
                    return homeContactRole(d) === 'window' ? '🪟 Window' : '🚪 Door';
                }
                return 'Sensor';
            case 'relay':
                return 'Relay';
            case 'light':
                return 'Light';
            default:
                return 'UniFi';
        }
    }
    switch (String(d?.kind || '')) {
        case 'heater':
            return 'Heater';
        case 'vacuum':
            return 'Vacuum';
        case 'plug':
            return 'Plug';
        case 'switch':
            return homeSwitchIsLoadRelay(d) ? 'Light' : 'Switch';
        case 'button':
            return 'Button';
        case 'tv':
            return 'TV';
        case 'cover':
            return 'Cover';
        case 'sensor':
            if (homeCanAssignContact(d) || d.has_open || d.has_dps) {
                return homeContactRole(d) === 'window' ? '🪟 Window' : '🚪 Door';
            }
            return 'Sensor';
        default:
            return '';
    }
}

function homeColorInputsHtml(d, on, hex, kelvin, colorAttr, kelvinAttr) {
    if (!homeIsLight(d) || homeIsUnifi(d)) {
        return '';
    }
    if (d.colorable || d.color_hs || d.color_xy) {
        return `<input type="color" value="${escapeHtml(hex || d.color_hex || '#ffd27a')}" ${colorAttr} title="Colour" aria-label="Colour">`;
    }
    if (d.color_ct) {
        const min = Number(d.color_temp_min || 2000);
        const max = Number(d.color_temp_max || 6500);
        const value = Number(kelvin || d.color_temp || 2700);
        return `<input type="range" min="${min}" max="${max}" step="50" value="${value}" ${kelvinAttr} class="home-kelvin" ${on ? '' : 'disabled'} title="Colour temperature (warm to cool)" aria-label="Colour temperature">`;
    }
    return '';
}

const HOME_CONTROL_ACTIONS = new Set(['command', 'room_command', 'group_command', 'scene_run', 'scene_off']);
const HOME_WRITE_ACTIONS = new Set(['automation_enable', 'automation_save', 'automation_delete']);
const HOME_ASSIGN_ACTIONS = new Set(['room', 'group', 'rename', 'room_save', 'group_save']);
let homeMetaSaveChain = Promise.resolve();

function enqueueHomeMetaSave(task) {
    const run = homeMetaSaveChain.then(() => task(), () => task());
    homeMetaSaveChain = run.catch(() => {});
    return run;
}
let homeDashEpoch = 0;
let homeAbort = null;
let homeControlBusy = 0;
const homeSticky = new Map();
// Rapid Hue taps used to fire parallel Matter commands at one Bridge and toast
// Matter server timed out (13:152 Off). Chain single-device commands so each
// gets a full agent budget; the agent also serializes per Hue Bridge.
let homeMatterCommandChain = Promise.resolve();

function enqueueHomeMatterCommand(task) {
    const run = homeMatterCommandChain.then(() => task(), () => task());
    homeMatterCommandChain = run.catch(() => {});
    return run;
}
const homeHeaterSetpointTimers = new Map();
const homeHeaterPending = new Map();
const homeHeaterBusy = new Set();
const HOME_HEATER_TIMEOUT_MS = 90000;
const HOME_HEATER_DEBOUNCE_MS = 450;

function abortPanelGets() {
    if (statusAbort) {
        statusAbort.abort();
        statusAbort = null;
        polling = false;
    }
    if (homeAbort) {
        homeAbort.abort();
        homeAbort = null;
        homeLoadBusy = false;
    }
}

function beginHomeControl() {
    homeControlBusy += 1;
    noteCommandQuiet();
    // Do not abort the Home or status GET. The PHP worker keeps running
    // after the browser abort, and the retry starts another, until every
    // worker is busy and the page will not load.
}

function endHomeControl() {
    homeControlBusy = Math.max(0, homeControlBusy - 1);
    noteCommandQuiet();
}

function homePollBlocked() {
    return homeControlBusy > 0 || Date.now() < commandQuietUntil;
}

function rememberHomeSticky(id, on) {
    if (!id) return;
    const ms = String(id).startsWith('unifi:') ? 8000 : COMMAND_QUIET_MS;
    homeSticky.set(id, { on: Boolean(on), until: Date.now() + ms });
}

function homeStickyOn(id) {
    const row = homeSticky.get(id);
    if (!row) return null;
    if (Date.now() > row.until) {
        homeSticky.delete(id);
        return null;
    }
    return row.on;
}

async function homeApi(body, timeoutMs = 20000) {
    const isCommand = Boolean(body && HOME_CONTROL_ACTIONS.has(body.action));
    const isWrite = Boolean(body && HOME_WRITE_ACTIONS.has(body.action));
    const isAssign = Boolean(body && HOME_ASSIGN_ACTIONS.has(body.action));
    if (isCommand || isAssign || isWrite) beginHomeControl();
    try {
        const extra = {};
        if (!body) {
            if (homeAbort) homeAbort.abort();
            homeAbort = new AbortController();
            extra.signal = homeAbort.signal;
        }
        const waitMs = isWrite ? Math.max(timeoutMs, 45000) : timeoutMs;
        const res = await fetchWithTimeout('/api/home.php', {
            method: body ? 'POST' : 'GET',
            headers: {
                ...(body ? { 'Content-Type': 'application/json' } : {}),
                ...clientTimezoneHeaders(),
            },
            body: body ? JSON.stringify(body) : undefined,
            ...extra,
        }, waitMs);
        return parseJsonResponse(res);
    } catch (err) {
        if (body && isTimeoutError(err)) {
            throw err;
        }
        if (body && isAbortError(err)) {
            throw new Error('The panel is busy — try again');
        }
        throw err;
    } finally {
        if (isCommand || isAssign || isWrite) endHomeControl();
    }
}

function applyHomeSetupUi(data) {
    const setup = data?.setup || {};
    const ready = Boolean(setup.ready || data?.server?.ok);
    const running = setup.state === 'running' && !ready;
    const err = setup.error || (!ready && !running ? (data?.server?.error || '') : '');
    const message = ready
        ? (setup.message || 'Matter server is running')
        : (running ? (setup.message || 'Setting up the Matter server…') : (err || 'Matter server is not running yet'));
    const dashStatus = document.getElementById('home-setup-status');
    const dashBtn = document.getElementById('home-setup');
    if (dashStatus) {
        dashStatus.textContent = ready ? '' : message;
        dashStatus.classList.toggle('hidden', ready && !running);
    }
    if (dashBtn) {
        dashBtn.classList.toggle('hidden', ready);
        dashBtn.disabled = running;
        dashBtn.textContent = running ? 'Setting up…' : 'Set up Matter server';
    }
    const settingsStatus = document.getElementById('settings-home-setup-status');
    const settingsBtn = document.getElementById('settings-home-setup');
    if (settingsStatus) settingsStatus.textContent = `Matter server: ${message}`;
    if (settingsBtn) {
        settingsBtn.disabled = running;
        settingsBtn.textContent = running ? 'Setting up…' : (ready ? 'Matter server is ready' : 'Set up Matter server');
    }
    if (running) {
        if (!homeSetupPollTimer) {
            homeSetupPollTimer = window.setTimeout(() => {
                homeSetupPollTimer = 0;
                loadHomeDashboard();
            }, 3000);
        }
    } else if (homeSetupPollTimer) {
        window.clearTimeout(homeSetupPollTimer);
        homeSetupPollTimer = 0;
    }
}

async function startHomeSetup(button) {
    if (button) button.disabled = true;
    const running = {
        state: 'running',
        ready: false,
        message: 'Setting up the Matter server. First time can take a few minutes.',
        error: null,
    };
    homeDash = { ...homeDash, setup: running, server: { ok: false, error: running.message } };
    applyHomeSetupUi(homeDash);
    try {
        const data = await homeApi({ action: 'setup' }, 12000);
        if (!data.ok) throw new Error(data.error || 'Could not start Matter setup');
        showToast(data.message || 'Setting up Matter server', 'success');
        homeDash = { ...homeDash, setup: data.setup || running };
        applyHomeSetupUi(homeDash);
    } catch (err) {
        if (isAbortError(err)) {
            showToast('Setup is running in the background. First time can take a few minutes.', 'success');
            applyHomeSetupUi(homeDash);
            return;
        }
        showToast(err.message || 'Matter setup failed', 'error');
        if (button) button.disabled = false;
    }
}

function homebridgeDefaultUiUrl(port = 8581) {
    const host = window.location.hostname || '127.0.0.1';
    const p = Number(port) > 0 ? Number(port) : 8581;
    return `http://${host}:${p}/`;
}

function homebridgeUiUrl(statusOrPort = 8581) {
    if (statusOrPort && typeof statusOrPort === 'object') {
        const custom = String(statusOrPort.ui_url || '').trim();
        if (custom) return custom;
        const port = Number(statusOrPort.port) > 0 ? Number(statusOrPort.port) : 8581;
        return homebridgeDefaultUiUrl(port);
    }
    return homebridgeDefaultUiUrl(statusOrPort);
}

function applyHomebridgeUi(status) {
    homebridgeStatus = status && typeof status === 'object' ? status : null;
    const ready = Boolean(homebridgeStatus?.ready);
    const installed = Boolean(homebridgeStatus?.installed || ready);
    const running = homebridgeStatus?.state === 'running' && !ready;
    const node = homebridgeStatus?.node && typeof homebridgeStatus.node === 'object'
        ? homebridgeStatus.node
        : {};
    const pkg = homebridgeStatus?.package && typeof homebridgeStatus.package === 'object'
        ? homebridgeStatus.package
        : {};
    const monitor = homebridgeStatus?.monitor && typeof homebridgeStatus.monitor === 'object'
        ? homebridgeStatus.monitor
        : {};
    const matterLink = homebridgeStatus?.matter_link && typeof homebridgeStatus.matter_link === 'object'
        ? homebridgeStatus.matter_link
        : {};
    const nodeUpdating = Boolean(node.updating || node.state === 'running');
    const packageUpdating = Boolean(pkg.updating || pkg.state === 'running');
    const matterLinking = Boolean(matterLink.linking || matterLink.state === 'running' || matterLink.state === 'code_ready');
    const matterLinked = Boolean(matterLink.linked || matterLink.state === 'done');
    const matterPending = Boolean(homebridgeStatus?.link_matter || matterLink.pending) && !matterLinked && !matterLinking;
    const busy = running || nodeUpdating || packageUpdating || matterLinking;
    const port = Number(homebridgeStatus?.port) > 0 ? Number(homebridgeStatus.port) : 8581;
    const url = homebridgeUiUrl(homebridgeStatus || { port });
    const err = homebridgeStatus?.error || '';
    const message = ready
        ? (homebridgeStatus?.message || 'Homebridge is running')
        : (running
            ? (homebridgeStatus?.message || 'Installing Homebridge…')
            : (err || (installed ? 'Homebridge is installed' : 'Not installed')));
    const settingsStatus = document.getElementById('settings-homebridge-status');
    const settingsMonitorService = document.getElementById('settings-homebridge-monitor-service');
    const settingsMonitorVersions = document.getElementById('settings-homebridge-monitor-versions');
    const settingsMonitorUpdate = document.getElementById('settings-homebridge-monitor-update');
    const settingsNodeStatus = document.getElementById('settings-homebridge-node-status');
    const settingsPackageStatus = document.getElementById('settings-homebridge-package-status');
    const settingsMatterStatus = document.getElementById('settings-homebridge-matter-status');
    const settingsBtn = document.getElementById('settings-homebridge-setup');
    const settingsNodeBtn = document.getElementById('settings-homebridge-update-node');
    const settingsPackageBtn = document.getElementById('settings-homebridge-update-package');
    const settingsLinkBtn = document.getElementById('settings-homebridge-link-matter-btn');
    const settingsLink = document.getElementById('settings-homebridge-open');
    const settingsUrlInput = document.getElementById('settings-homebridge-url');
    const linkWrap = document.getElementById('settings-homebridge-link-matter-wrap');
    const linkCheck = document.getElementById('settings-homebridge-link-matter');
    if (settingsStatus) settingsStatus.textContent = `Homebridge: ${message}`;
    if (settingsUrlInput) {
        const defaultUrl = homebridgeDefaultUiUrl(port);
        settingsUrlInput.placeholder = defaultUrl;
        if (document.activeElement !== settingsUrlInput) {
            settingsUrlInput.value = String(homebridgeStatus?.ui_url || '');
        }
    }
    const showMonitor = installed || ready;
    if (settingsMonitorService) {
        const service = String(monitor.service || 'unknown');
        const uiUp = Boolean(monitor.ui_up);
        let serviceMsg = service;
        if (service === 'active' && !uiUp) {
            serviceMsg = 'active (UI port down)';
        } else if (service === 'inactive' && uiUp) {
            serviceMsg = 'inactive (UI port up)';
        }
        settingsMonitorService.textContent = `Service: ${serviceMsg}`;
        settingsMonitorService.classList.toggle('hidden', !showMonitor);
    }
    if (settingsMonitorVersions) {
        const versions = monitor.versions && typeof monitor.versions === 'object' ? monitor.versions : {};
        const hbVer = versions.homebridge ? String(versions.homebridge) : '—';
        const uiVer = versions.ui ? String(versions.ui) : '—';
        const nodeVer = versions.node ? String(versions.node) : (node.version ? String(node.version) : '—');
        settingsMonitorVersions.textContent = `Homebridge: ${hbVer} · UI: ${uiVer} · Node: ${nodeVer}`;
        settingsMonitorVersions.classList.toggle('hidden', !showMonitor);
    }
    const updates = monitor.updates && typeof monitor.updates === 'object' ? monitor.updates : {};
    const packageUpdateAvailable = Boolean(updates.homebridge);
    if (settingsMonitorUpdate) {
        let updateMsg = 'Up to date';
        if (packageUpdateAvailable && updates.candidate) {
            updateMsg = `Update available (${updates.candidate})`;
        } else if (packageUpdateAvailable) {
            updateMsg = 'Update available';
        } else if (updates.known === false) {
            updateMsg = '—';
        }
        settingsMonitorUpdate.textContent = `Package: ${updateMsg}`;
        settingsMonitorUpdate.classList.toggle('hidden', !showMonitor);
    }
    if (settingsNodeStatus) {
        const nodeVer = node.version ? String(node.version) : '';
        let nodeMsg = nodeVer ? nodeVer : '—';
        if (nodeUpdating) nodeMsg = node.message || 'Updating…';
        else if (node.state === 'failed' && node.error) nodeMsg = node.error;
        else if (node.state === 'done' && node.message) nodeMsg = node.message;
        else if (nodeVer) nodeMsg = nodeVer;
        settingsNodeStatus.textContent = `Node.js: ${nodeMsg}`;
        settingsNodeStatus.classList.toggle('hidden', !installed && !nodeUpdating && !nodeVer);
    }
    if (settingsPackageStatus) {
        let packageMsg = '—';
        if (packageUpdating) packageMsg = pkg.message || 'Updating…';
        else if (pkg.state === 'failed' && pkg.error) packageMsg = pkg.error;
        else if (pkg.state === 'done' && pkg.message) packageMsg = pkg.message;
        settingsPackageStatus.textContent = `Package update: ${packageMsg}`;
        settingsPackageStatus.classList.toggle(
            'hidden',
            !packageUpdating && pkg.state !== 'failed' && pkg.state !== 'done'
        );
    }
    if (settingsMatterStatus) {
        let matterMsg = '—';
        if (matterLinking) matterMsg = matterLink.message || 'Linking…';
        else if (matterLink.state === 'failed' && matterLink.error) matterMsg = matterLink.error;
        else if (matterLinked) matterMsg = matterLink.message || 'Linked to this panel';
        else if (matterPending) matterMsg = 'Will link after Homebridge is ready';
        else matterMsg = 'Not linked';
        settingsMatterStatus.textContent = `Matter link: ${matterMsg}`;
        settingsMatterStatus.classList.toggle(
            'hidden',
            !installed && !matterLinking && !matterLinked && !matterPending && matterLink.state !== 'failed'
        );
    }
    if (settingsBtn) {
        settingsBtn.disabled = busy;
        settingsBtn.classList.toggle('hidden', ready);
        settingsBtn.textContent = running
            ? 'Installing…'
            : (installed ? 'Start Homebridge' : 'Install Homebridge');
    }
    if (settingsPackageBtn) {
        const showPackageBtn = installed && (packageUpdateAvailable || packageUpdating || pkg.state === 'failed');
        settingsPackageBtn.classList.toggle('hidden', !showPackageBtn);
        settingsPackageBtn.disabled = busy;
        settingsPackageBtn.textContent = packageUpdating ? 'Updating Homebridge…' : 'Update Homebridge';
    }
    if (settingsNodeBtn) {
        settingsNodeBtn.classList.toggle('hidden', !installed);
        settingsNodeBtn.disabled = busy;
        settingsNodeBtn.textContent = nodeUpdating ? 'Updating Node.js…' : 'Update Node.js';
    }
    if (settingsLinkBtn) {
        settingsLinkBtn.classList.toggle('hidden', !installed || matterLinked);
        settingsLinkBtn.disabled = busy;
        settingsLinkBtn.textContent = matterLinking ? 'Linking Matter…' : 'Link Matter';
    }
    if (linkWrap) {
        linkWrap.classList.toggle('hidden', matterLinked || (installed && !matterPending && ready));
    }
    if (linkCheck) {
        linkCheck.disabled = busy || matterLinked;
        if (matterPending || matterLinked) linkCheck.checked = true;
    }
    if (settingsLink) {
        settingsLink.href = url;
        settingsLink.classList.toggle('hidden', !(ready || installed));
    }
    // After install finishes with link intent, kick Matter link once.
    if (ready && matterPending && !matterLinking && !homebridgeMatterLinkKick) {
        homebridgeMatterLinkKick = true;
        startHomebridgeMatterLink(null, { quiet: true });
    }
    if (busy || matterPending) {
        if (!homebridgePollTimer) {
            homebridgePollTimer = window.setTimeout(() => {
                homebridgePollTimer = 0;
                loadHomebridgeStatus({ silent: true });
            }, 3000);
        }
    } else if (homebridgePollTimer) {
        window.clearTimeout(homebridgePollTimer);
        homebridgePollTimer = 0;
    }
}

async function homebridgeApi(body = null, timeoutMs = 12000) {
    const res = await fetchWithTimeout('/api/homebridge.php', {
        method: body ? 'POST' : 'GET',
        headers: body ? { 'Content-Type': 'application/json' } : undefined,
        body: body ? JSON.stringify(body) : undefined,
        cache: 'no-store',
    }, timeoutMs);
    return parseJsonResponse(res);
}

async function loadHomebridgeStatus({ silent = false } = {}) {
    try {
        const data = await homebridgeApi({ action: 'status' }, 10000);
        applyHomebridgeUi(data.homebridge || data);
        return data;
    } catch (err) {
        if (!silent) {
            applyHomebridgeUi({
                state: 'idle',
                ready: false,
                installed: false,
                message: null,
                error: err.message || 'Could not load Homebridge status',
                port: 8581,
            });
        }
        return null;
    }
}

async function startHomebridgeSetup(button) {
    if (button) button.disabled = true;
    const linkMatter = Boolean(document.getElementById('settings-homebridge-link-matter')?.checked);
    homebridgeMatterLinkKick = false;
    applyHomebridgeUi({
        state: 'running',
        ready: false,
        installed: Boolean(homebridgeStatus?.installed),
        message: 'Setting up Homebridge. First time can take a few minutes.',
        error: null,
        port: homebridgeStatus?.port || 8581,
        node: homebridgeStatus?.node || null,
        matter_link: homebridgeStatus?.matter_link || null,
        link_matter: linkMatter,
    });
    try {
        const data = await homebridgeApi({ action: 'setup', link_matter: linkMatter }, 15000);
        if (!data.ok) throw new Error(data.error || 'Could not start Homebridge setup');
        showToast(data.message || 'Setting up Homebridge', 'success');
        if (data.start_link) {
            await startHomebridgeMatterLink(null, { quiet: true });
            return;
        }
        applyHomebridgeUi(data.homebridge || {
            state: 'running',
            ready: false,
            message: data.message || 'Setting up Homebridge…',
            port: 8581,
            link_matter: linkMatter,
        });
        loadHomebridgeStatus({ silent: true });
    } catch (err) {
        if (isAbortError(err)) {
            showToast('Homebridge setup is running in the background.', 'success');
            loadHomebridgeStatus({ silent: true });
            return;
        }
        showToast(err.message || 'Homebridge setup failed', 'error');
        if (button) button.disabled = false;
        loadHomebridgeStatus({ silent: true });
    }
}

async function startHomebridgeUpdateNode(button) {
    if (button) button.disabled = true;
    const prev = homebridgeStatus || {};
    applyHomebridgeUi({
        ...prev,
        installed: true,
        node: {
            ...(prev.node || {}),
            state: 'running',
            updating: true,
            message: 'Updating Node.js for Homebridge. This can take a few minutes.',
            error: null,
        },
    });
    try {
        const data = await homebridgeApi({ action: 'update_node' }, 15000);
        if (!data.ok) throw new Error(data.error || 'Could not start Node.js update');
        showToast(data.message || 'Updating Node.js', 'success');
        applyHomebridgeUi(data.homebridge || homebridgeStatus);
        loadHomebridgeStatus({ silent: true });
    } catch (err) {
        if (isAbortError(err)) {
            showToast('Node.js update is running in the background.', 'success');
            loadHomebridgeStatus({ silent: true });
            return;
        }
        showToast(err.message || 'Node.js update failed', 'error');
        if (button) button.disabled = false;
        loadHomebridgeStatus({ silent: true });
    }
}

async function saveHomebridgeUiUrl(button) {
    if (button) button.disabled = true;
    const input = document.getElementById('settings-homebridge-url');
    const uiUrl = input ? String(input.value || '').trim() : '';
    try {
        const data = await homebridgeApi({ action: 'save_ui_url', ui_url: uiUrl }, 10000);
        if (!data.ok) throw new Error(data.error || 'Could not save Homebridge address');
        showToast(uiUrl ? 'Homebridge address saved' : 'Using default Homebridge address', 'success');
        applyHomebridgeUi(data.homebridge || {
            ...(homebridgeStatus || {}),
            ui_url: data.ui_url || '',
        });
    } catch (err) {
        showToast(err.message || 'Could not save Homebridge address', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

async function startHomebridgeUpdatePackage(button) {
    if (button) button.disabled = true;
    const prev = homebridgeStatus || {};
    applyHomebridgeUi({
        ...prev,
        installed: true,
        package: {
            ...(prev.package || {}),
            state: 'running',
            updating: true,
            message: 'Updating the Homebridge package. This can take a few minutes.',
            error: null,
        },
    });
    try {
        const data = await homebridgeApi({ action: 'update_package' }, 15000);
        if (!data.ok) throw new Error(data.error || 'Could not start Homebridge package update');
        showToast(data.message || 'Updating Homebridge', 'success');
        applyHomebridgeUi(data.homebridge || homebridgeStatus);
        loadHomebridgeStatus({ silent: true });
    } catch (err) {
        if (isAbortError(err)) {
            showToast('Homebridge package update is running in the background.', 'success');
            loadHomebridgeStatus({ silent: true });
            return;
        }
        showToast(err.message || 'Homebridge package update failed', 'error');
        if (button) button.disabled = false;
        loadHomebridgeStatus({ silent: true });
    }
}

async function startHomebridgeMatterLink(button, opts = {}) {
    if (button) button.disabled = true;
    const quiet = Boolean(opts.quiet);
    const prev = homebridgeStatus || {};
    applyHomebridgeUi({
        ...prev,
        installed: true,
        ready: Boolean(prev.ready),
        link_matter: true,
        matter_link: {
            ...(prev.matter_link || {}),
            state: 'running',
            linking: true,
            linked: false,
            pending: false,
            message: 'Linking Homebridge Matter to this panel…',
            error: null,
        },
    });
    try {
        const data = await homebridgeApi({ action: 'link_matter' }, 15000);
        if (!data.ok) throw new Error(data.error || 'Could not start Matter link');
        if (!quiet) showToast(data.message || 'Linking Homebridge Matter', 'success');
        applyHomebridgeUi(data.homebridge || homebridgeStatus);
        loadHomebridgeStatus({ silent: true });
    } catch (err) {
        if (isAbortError(err)) {
            if (!quiet) showToast('Matter link is running in the background.', 'success');
            loadHomebridgeStatus({ silent: true });
            return;
        }
        showToast(err.message || 'Matter link failed', 'error');
        homebridgeMatterLinkKick = false;
        if (button) button.disabled = false;
        loadHomebridgeStatus({ silent: true });
    }
}

async function loadHomeDashboard(opts = {}) {
    if (homeDrag) return;
    if (homeManageOpen && !opts.force) return;
    // force:true must still refresh after a soft command failure (quiet window).
    if (opts.patch && !opts.force && homePollBlocked()) return;
    if (homeLoadBusy && !opts.force) return;
    const card = document.getElementById('home-card');
    const homeEnabled = Boolean(document.querySelector('[data-module-id="home"]'));
    const settingsHomeOpen = document.getElementById('settings-home-section')?.classList.contains('is-active');
    if (!homeEnabled && !settingsHomeOpen) {
        if (!card || card.classList.contains('module-pane-hidden')) return;
    }
    homeLoadBusy = true;
    const epoch = homeDashEpoch;
    let aborted = false;
    try {
        const data = await homeApi(null, 12000);
        if (epoch !== homeDashEpoch) return;
        const savingId = homePaperSavingId;
        const localAssigned = savingId
            ? [...(((homeDash.paper_devices || []).find((p) => p.id === savingId) || {}).assigned || [])]
            : null;
        homeDash = data;
        applyCompanionSettingsVisibility();
        if (savingId && localAssigned) {
            const paper = (homeDash.paper_devices || []).find((p) => p.id === savingId);
            if (paper) paper.assigned = localAssigned;
        }
        if (opts.patch && !homeDrag && document.querySelector('#home-devices [data-home-id]')) {
            patchHomeDashboard(data);
        } else {
            renderHomeDashboard(data, { replace: Boolean(opts.replace || opts.force) });
        }
        if (settingsHomeOpen) fillHomeLocationSettings();
        if (!opts.patch) loadHomebridgeStatus({ silent: true });
        if (autoPageOpen) {
            if (autoDraft) renderHomeAutoTray();
            else renderHomeAutomations();
        }
        homeTvOfferCode(homeDash?.devices);
        if (!opts.patch && !opts.skipTv) {
            homeRefreshTvsIfNeeded();
        }
        homeLoadAborts = 0;
        ensureHomeStatePoll();
        if (!opts.patch) {
            homeAutoEnsureTimezone().then(() => {
                if (autoPageOpen) renderHomeAutomations();
            }).catch(() => {});
        }
    } catch (err) {
        if (isAbortError(err)) {
            aborted = true;
            // Forced refreshes (add room / pair / delete) must not die silently while
            // Manage is open — that left empty rooms invisible until a full page reload.
            if (opts.force && !opts._retried) {
                homeLoadBusy = false;
                window.setTimeout(() => {
                    loadHomeDashboard({ ...opts, force: true, _retried: true });
                }, 400);
                return;
            }
            if (homePollBlocked() || homeManageOpen) {
                homeLoadBusy = false;
                return;
            }
            const status = document.getElementById('home-server-status');
            homeLoadAborts += 1;
            if (status) {
                status.textContent = homeLoadAborts < 3
                    ? 'Loading Home…'
                    : 'Home is taking longer than usual — still trying…';
            }
            const delay = Math.min(12000, 2000 + homeLoadAborts * 1500);
            window.setTimeout(() => {
                homeLoadBusy = false;
                loadHomeDashboard();
            }, delay);
            return;
        }
        const status = document.getElementById('home-server-status');
        const msg = err.message || 'Could not load Home';
        if (status) status.textContent = msg;
        // Do not treat a dashboard fetch failure as Matter setup failure — that
        // duplicated the error under Set up Matter server and showed add forms.
        const setupHint = document.getElementById('home-setup-status');
        if (setupHint && !homeManageOpen) {
            setupHint.textContent = '';
            setupHint.classList.add('hidden');
        }
        const setupBtn = document.getElementById('home-setup');
        if (setupBtn && !homeManageOpen) {
            setupBtn.classList.add('hidden');
        }
    } finally {
        if (!aborted) {
            homeLoadBusy = false;
        }
    }
}

async function reloadHomeList() {
    await loadHomeDashboard({ force: true, replace: true });
}

function applyHomeHiddenLocal(id, hidden) {
    if (!homeDash || !id) return;
    const vis = [...(homeDash.devices || [])];
    const hidList = [...(homeDash.hidden_devices || [])];
    if (hidden) {
        const idx = vis.findIndex((d) => d.id === id);
        if (idx < 0) return;
        const row = { ...vis[idx], hidden: true };
        vis.splice(idx, 1);
        homeDash.devices = vis;
        homeDash.hidden_devices = [...hidList.filter((d) => d.id !== id), row];
    } else {
        const idx = hidList.findIndex((d) => d.id === id);
        if (idx < 0) return;
        const row = { ...hidList[idx], hidden: false };
        hidList.splice(idx, 1);
        homeDash.hidden_devices = hidList;
        homeDash.devices = [...vis.filter((d) => d.id !== id), row];
    }
    renderHomeDashboard(homeDash, { replace: true });
}

function homeCardIsWatching() {
    const card = document.getElementById('home-card');
    if (!card || card.classList.contains('module-pane-hidden')) return false;
    if (homeManageOpen || homeDrag) return false;
    const active = document.activeElement;
    if (active && card.contains(active) && ['INPUT', 'SELECT', 'TEXTAREA'].includes(active.tagName)) {
        return false;
    }
    return true;
}

function ensureHomeStatePoll() {
    ensureAutoOffTick();
    if (homeStateTimer) return;
    homeStateTimer = window.setInterval(() => {
        if (homePollBlocked() || homeManageOpen) return;
        if (homeCardIsWatching() || autoPageOpen) loadHomeDashboard({ patch: true });
    }, 3000);
}

function homeDeviceRecord(id) {
    return [...(homeDash.devices || []), ...(homeDash.hidden_devices || []), ...(homeDash.unifi_doors || [])]
        .find((d) => d.id === id);
}

function patchHomeTvCard(d) {
    const rec = homeDeviceRecord(d.id);
    if (rec) {
        rec.on = d.on === true ? true : (d.on === false ? false : null);
        rec.power_known = d.power_known === true;
        rec.status = d.status || '';
        rec.input = d.input || '';
        rec.input_name = d.input_name || '';
        rec.inputs = Array.isArray(d.inputs) ? d.inputs : [];
        rec.needs_pin = Boolean(d.needs_pin);
        rec.paired = d.paired === true;
    }
    document.querySelectorAll(`[data-home-id="${CSS.escape(d.id)}"]`).forEach((card) => {
        card.classList.toggle('is-on', d.on === true);
        const actions = card.querySelector('.home-device-actions');
        if (!actions) return;
        const focus = document.activeElement;
        if (focus && actions.contains(focus) && (focus.matches('select') || focus.matches('input'))) return;
        const wrap = document.createElement('div');
        wrap.innerHTML = homeTvActionsHtml(d);
        const next = wrap.firstElementChild;
        if (next) actions.replaceWith(next);
    });
}

function patchHomeDeviceVisual(id, on, extras = {}) {
    const cards = document.querySelectorAll(`[data-home-id="${CSS.escape(id)}"]`);
    if (!cards.length) return;
    cards.forEach((card) => patchOneHomeDeviceVisual(card, id, on, extras));
}

function patchOneHomeDeviceVisual(card, id, on, extras = {}) {
    const lit = Boolean(on)
        && !card.classList.contains('home-device--camera')
        && !card.classList.contains('home-device--sensor')
        && !card.classList.contains('home-device--door');
    card.classList.toggle('is-on', lit);
    const device = homeDeviceRecord(id);
    if (typeof extras.motor_pending_off === 'boolean' && device) {
        device.motor_pending_off = extras.motor_pending_off;
    }
    const pendingOff = Boolean(on) && (Boolean(extras.motor_pending_off) || Boolean(device?.motor_pending_off));
    card.classList.toggle('is-pending-off', pendingOff);
    const btn = card.querySelector('[data-home-toggle]');
    if (btn) {
        btn.textContent = pendingOff ? 'Cancel off' : (on ? 'Off' : 'On');
        btn.classList.toggle('is-pending-off', pendingOff);
        btn.title = pendingOff ? 'Off queued until load drops — tap to cancel' : '';
    }
    let chip = card.querySelector('[data-home-pending-off]');
    if (pendingOff) {
        if (!chip && btn) {
            chip = document.createElement('span');
            chip.className = 'home-pending-off';
            chip.setAttribute('data-home-pending-off', '');
            chip.title = 'Still on. Turns off when the draw drops below the motor-mode limit.';
            chip.textContent = 'Off queued';
            btn.insertAdjacentElement('afterend', chip);
        }
    } else if (chip) {
        chip.remove();
    }
    const hasMeter = extras.power_w != null || extras.voltage_v != null || extras.current_a != null;
    if (hasMeter && device && String(device.kind || extras.kind || '') === 'plug') {
        if (extras.power_w != null) device.power_w = extras.power_w;
        if (extras.voltage_v != null) device.voltage_v = extras.voltage_v;
        if (extras.current_a != null) device.current_a = extras.current_a;
        patchHomePlugMeter(card, device);
    }
    card.querySelectorAll('[data-home-power]').forEach((el) => {
        const want = el.getAttribute('data-home-power') === 'on';
        el.classList.toggle('is-active', Boolean(on) === want);
    });
    card.querySelectorAll('[data-home-color], [data-home-kelvin]').forEach((el) => {
        el.disabled = !on;
    });
    if (extras.brightness != null) {
        const device = homeDeviceRecord(id);
        if (device) device.brightness = extras.brightness;
        const bright = card.querySelector('[data-home-bright]');
        if (bright) {
            if (document.activeElement !== bright) bright.value = String(homeBrightPct(extras.brightness));
            syncHomeBrightPct(bright);
        }
    }
    if (extras.color_hex) {
        const device = homeDeviceRecord(id);
        if (device) device.color_hex = extras.color_hex;
        const picker = card.querySelector('[data-home-color]');
        if (picker && document.activeElement !== picker) picker.value = extras.color_hex;
        const dot = card.querySelector('.home-device-dot');
        if (dot && on) {
            dot.style.background = extras.color_hex;
            dot.style.boxShadow = `0 0 0.35rem ${extras.color_hex}`;
        }
    }
    if (extras.color_temp != null) {
        const device = homeDeviceRecord(id);
        if (device) device.color_temp = extras.color_temp;
        const kelvin = card.querySelector('[data-home-kelvin]');
        if (kelvin && document.activeElement !== kelvin) kelvin.value = String(extras.color_temp);
    }
    if (extras.local_temperature != null && extras.local_temperature !== '') {
        const device = homeDeviceRecord(id);
        if (device) device.local_temperature = extras.local_temperature;
        const room = card.querySelector('[data-home-room-temp]');
        if (room) {
            room.textContent = `${Number(extras.local_temperature).toFixed(1)}°`;
            room.classList.remove('is-empty');
        }
    }
    if (extras.heating_setpoint != null && extras.heating_setpoint !== '') {
        const device = homeDeviceRecord(id);
        if (device) device.heating_setpoint = extras.heating_setpoint;
        const set = card.querySelector('[data-home-setpoint]');
        if (set && document.activeElement !== set) set.value = String(extras.heating_setpoint);
    }
    const dpsLabel = String(extras.dps_label || '').trim();
    if (dpsLabel || extras.dps != null || extras.open != null || extras.status || extras.motion != null) {
        const device = homeDeviceRecord(id);
        if (device) {
            if (dpsLabel) device.dps_label = dpsLabel;
            if (extras.dps != null) device.dps = extras.dps;
            if (extras.open != null) device.open = extras.open;
            if (typeof extras.motion === 'boolean') device.motion = extras.motion;
            if (typeof extras.has_motion === 'boolean') device.has_motion = extras.has_motion;
            if (extras.motion_at != null && Number(extras.motion_at) > 0) device.motion_at = Number(extras.motion_at);
            if (extras.motion_changed_text) device.motion_changed_text = extras.motion_changed_text;
            if (extras.motion_changed_at != null && Number(extras.motion_changed_at) > 0) {
                device.motion_changed_at = Number(extras.motion_changed_at);
            }
            if (extras.open_changed_text) device.open_changed_text = extras.open_changed_text;
            if (extras.open_changed_at != null && Number(extras.open_changed_at) > 0) {
                device.open_changed_at = Number(extras.open_changed_at);
            }
            if (extras.status) device.status = extras.status;
            if (extras.humidity != null && extras.humidity !== '') device.humidity = extras.humidity;
            if (extras.temperature != null && extras.temperature !== '') device.temperature = extras.temperature;
        }
        const meta = card.querySelector('[data-home-dps], [data-home-status]');
        if (meta) {
            const isDps = meta.hasAttribute('data-home-dps');
            const climate = !isDps && device ? homeClimateStatus(device) : '';
            const label = isDps
                ? (dpsLabel
                    || (extras.open === true ? 'Open' : (extras.open === false && (extras.has_dps || extras.dps) ? 'Closed' : ''))
                    || extras.status
                    || (extras.dps === 'open' || extras.dps === 'opened' ? 'Open' : (extras.dps === 'close' || extras.dps === 'closed' ? 'Closed' : meta.textContent)))
                : (climate || extras.status || dpsLabel || meta.textContent);
            meta.textContent = label;
            meta.classList.toggle(
                'is-open',
                extras.open === true
                    || extras.dps === 'open'
                    || extras.dps === 'opened'
                    || /^Open\b/i.test(String(label || ''))
            );
        }
        patchUnifiDoorLockButton(card, device || extras);
        syncHomeAlertsForDevice(id);
    }
    if (extras.open_changed_text != null
        || extras.open_changed_at != null
        || extras.open != null) {
        const device = homeDeviceRecord(id);
        if (device) {
            if (extras.open_changed_text) device.open_changed_text = extras.open_changed_text;
            if (extras.open_changed_at != null && Number(extras.open_changed_at) > 0) {
                device.open_changed_at = Number(extras.open_changed_at);
            }
            if (extras.open != null) device.open = extras.open;
        }
        patchHomeOpenChanged(card, device || extras);
    }
    if (extras.motion_changed_text != null
        || extras.motion_changed_at != null
        || extras.motion_at != null
        || typeof extras.has_motion === 'boolean'
        || typeof extras.motion === 'boolean') {
        const device = homeDeviceRecord(id);
        if (device) {
            if (extras.motion_changed_text) device.motion_changed_text = extras.motion_changed_text;
            if (extras.motion_changed_at != null && Number(extras.motion_changed_at) > 0) {
                device.motion_changed_at = Number(extras.motion_changed_at);
            }
            if (extras.motion_at != null && Number(extras.motion_at) > 0) device.motion_at = Number(extras.motion_at);
            if (typeof extras.has_motion === 'boolean') device.has_motion = extras.has_motion;
            if (typeof extras.motion === 'boolean') device.motion = extras.motion;
        }
        patchHomeMotionChanged(card, device || extras);
    }
    if (card.classList.contains('home-device--vacuum')) {
        const device = homeDeviceRecord(id);
        if (device) {
            if (extras.vacuum_status) device.vacuum_status = extras.vacuum_status;
            if (extras.vacuum_battery != null && extras.vacuum_battery !== '') {
                device.vacuum_battery = extras.vacuum_battery;
            }
            if (extras.vacuum_clean) device.vacuum_clean = extras.vacuum_clean;
            if (typeof extras.on === 'boolean') device.on = extras.on;
        }
        const actions = card.querySelector('.home-device-actions--vacuum');
        if (actions) {
            const wrap = document.createElement('div');
            wrap.innerHTML = homeVacuumActionsHtml(device || extras);
            const next = wrap.firstElementChild;
            if (next) actions.replaceWith(next);
        }
        // Keep the room name-dot in sync when a vacuum starts/stops (has-active only).
        syncHomeAlertsForDevice(id);
    }
}

function setHomeDeviceOn(id, on) {
    rememberHomeSticky(id, on);
    const device = homeDeviceRecord(id);
    if (device) device.on = Boolean(on);
    patchHomeDeviceVisual(id, on);
    syncHomeAlertsForDevice(id);
}

function homeDomIds(sel) {
    return [...document.querySelectorAll(sel)]
        .map((el) => el.getAttribute('data-home-id') || '')
        .filter(Boolean);
}

function homeSameIds(a, b) {
    return a.length === b.length && a.every((id) => b.includes(id));
}

function patchHomeDashboard(data) {
    applyHomeSetupUi(data);
    applyHomeManageUi();
    const shownVisible = homeDomIds('#home-devices [data-home-id]');
    const shownHidden = homeDomIds('#home-hidden-devices [data-home-id]');
    const nextVisible = (data.devices || []).map((d) => String(d.id || '')).filter(Boolean);
    const nextHidden = (data.hidden_devices || []).map((d) => String(d.id || '')).filter(Boolean);
    if (!homeSameIds(shownVisible, nextVisible) || !homeSameIds(shownHidden, nextHidden)) {
        renderHomeDashboard(data, { replace: true });
        return;
    }
    const next = [...(data.devices || []), ...(data.hidden_devices || [])];
    next.forEach((d) => {
        if (String(d.kind || '') === 'tv') {
            patchHomeTvCard(d);
            return;
        }
        if (d.motor_pending_off) {
            d.on = true;
        } else {
            const sticky = homeStickyOn(d.id);
            if (sticky !== null) d.on = sticky;
        }
        const rec = homeDeviceRecord(d.id);
        if (rec) {
            if (typeof d.on === 'boolean') rec.on = Boolean(d.on);
            if (typeof d.motor_pending_off === 'boolean') rec.motor_pending_off = d.motor_pending_off;
            if (d.power_w != null) rec.power_w = d.power_w;
            if (d.voltage_v != null) rec.voltage_v = d.voltage_v;
            if (d.current_a != null) rec.current_a = d.current_a;
            if (d.brightness != null) rec.brightness = d.brightness;
            if (d.color_hex) rec.color_hex = d.color_hex;
            if (d.color_temp != null) rec.color_temp = d.color_temp;
            if (d.local_temperature != null) rec.local_temperature = d.local_temperature;
            if (d.heating_setpoint != null) rec.heating_setpoint = d.heating_setpoint;
            if (d.dps_label) rec.dps_label = d.dps_label;
            if (d.dps != null) rec.dps = d.dps;
            if (d.open != null) rec.open = d.open;
            if (typeof d.motion === 'boolean') rec.motion = d.motion;
            if (typeof d.has_motion === 'boolean') rec.has_motion = d.has_motion;
            if (d.motion_at != null) rec.motion_at = d.motion_at;
            if (d.motion_changed_text) rec.motion_changed_text = d.motion_changed_text;
            if (d.motion_changed_at != null) rec.motion_changed_at = d.motion_changed_at;
            if (d.open_changed_text) rec.open_changed_text = d.open_changed_text;
            if (d.open_changed_at != null) rec.open_changed_at = d.open_changed_at;
            if (d.status) rec.status = d.status;
            if (d.vacuum_status) rec.vacuum_status = d.vacuum_status;
            if (d.vacuum_battery != null) rec.vacuum_battery = d.vacuum_battery;
            if (d.vacuum_clean) rec.vacuum_clean = d.vacuum_clean;
            if (typeof d.adaptive === 'boolean') rec.adaptive = d.adaptive;
            if (d.last_trigger) rec.last_trigger = d.last_trigger;
        }
        patchHomeDeviceVisual(d.id, d.on, d);
        document.querySelectorAll(`[data-home-id="${CSS.escape(d.id)}"]`).forEach((card) => {
            const box = card.querySelector('[data-home-adaptive]');
            if (box && typeof d.adaptive === 'boolean') box.checked = d.adaptive;
            card.title = homeDeviceHoverTitle(rec || d);
        });
    });
    renderHomeDoorsTile(data);
    (data.rooms || []).forEach((room) => {
        const el = document.querySelector(`[data-home-room="${CSS.escape(room.id)}"]`);
        if (!el) return;
        const btn = el.querySelector('[data-home-room-toggle]');
        if (btn) btn.textContent = room.on ? 'Off' : 'On';
        const roomMembers = next.filter((d) => d.room_id === room.id);
        patchHomeBrightInput(el.querySelector('[data-home-room-bright]'), room.brightness);
        patchHomeClusterAdaptive(el, roomMembers);
        syncHomeHeadingAlerts(el, roomMembers);
        // Full green tile only for lights; has-active greens the name-dot for plugs/vacuums too.
        el.classList.toggle('is-on', Boolean(room.on));
        el.classList.toggle(
            'has-active',
            room.has_active != null ? Boolean(room.has_active) : homeHeadingHasActive(roomMembers, room.on)
        );
        (room.groups || []).forEach((group) => {
            const wrap = document.querySelector(`[data-home-group="${CSS.escape(group.id)}"]`);
            if (!wrap) return;
            const heading = wrap.querySelector('.home-group-heading') || wrap;
            const gbtn = wrap.querySelector('[data-home-group-toggle]');
            if (gbtn) gbtn.textContent = group.on ? 'Off' : 'On';
            const groupMembers = roomMembers.filter((d) => d.group_id === group.id);
            patchHomeBrightInput(wrap.querySelector('[data-home-group-bright]'), group.brightness);
            patchHomeClusterAdaptive(wrap, groupMembers);
            syncHomeHeadingAlerts(heading, groupMembers);
            heading.classList.toggle('is-on', Boolean(group.on));
            heading.classList.toggle(
                'has-active',
                group.has_active != null ? Boolean(group.has_active) : homeHeadingHasActive(groupMembers, group.on)
            );
        });
    });
    if (!homeManageOpen) {
        (data.scenes || []).forEach((scene) => {
            const btn = document.querySelector(`#home-scenes [data-home-scene="${CSS.escape(scene.id)}"]`);
            if (!btn) return;
            btn.classList.toggle('btn-secondary', !scene.on);
        });
    }
}

function applyHomeManageUi() {
    const card = document.getElementById('home-card');
    const btn = document.getElementById('home-manage-toggle');
    card?.classList.toggle('home-card--manage', homeManageOpen);
    syncHomeDoorsTileChecks(homeDoorsTileEnabled(homeDash), homeDoorsTileSensorsEnabled(homeDash));
    if (btn) {
        btn.setAttribute('aria-pressed', homeManageOpen ? 'true' : 'false');
        btn.setAttribute('aria-label', homeManageOpen ? 'Hide Home settings' : 'Show Home settings');
        btn.title = homeManageOpen
            ? 'Done with names, rooms, order, scenes, backup, and PaperMono assignment'
            : 'Rename, reorder, rooms, scenes, backup, PaperMono assignment, hide, and add devices';
    }
}

function homeReorderHandleHtml() {
    if (!homeManageOpen) return '';
    return homeReorderControlsHtml();
}

function homeDoorSectionReorderHtml() {
    if (!homeManageOpen) return '';
    return homeReorderControlsHtml();
}

function homeReorderControlsHtml() {
    return `<span class="home-reorder-controls">
        <button type="button" class="home-drag-handle" title="Drag to reorder" aria-label="Drag to reorder">⋮⋮</button>
        <button type="button" class="home-move-btn" data-home-move="-1" title="Move up" aria-label="Move up">▲</button>
        <button type="button" class="home-move-btn" data-home-move="1" title="Move down" aria-label="Move down">▼</button>
    </span>`;
}

function homeReorderItemFromHandle(handle) {
    return handle.closest('[data-home-door-section], [data-paper-item], [data-home-scene-card], [data-home-id], [data-home-group], [data-home-room-group]');
}

function homeReorderSiblings(item) {
    const parent = item.parentElement;
    if (!parent) return [];
    if (item.hasAttribute('data-home-door-section')) {
        return [...parent.querySelectorAll(':scope > [data-home-door-section]')];
    }
    if (item.hasAttribute('data-home-room-group')) {
        return [...parent.querySelectorAll(':scope > [data-home-room-group]')];
    }
    if (item.hasAttribute('data-home-group')) {
        return [...parent.querySelectorAll(':scope > [data-home-group]')];
    }
    if (item.hasAttribute('data-home-id')) {
        return [...parent.querySelectorAll(':scope > [data-home-id]')];
    }
    if (item.hasAttribute('data-home-scene-card')) {
        return [...parent.querySelectorAll(':scope > [data-home-scene-card]')];
    }
    if (item.hasAttribute('data-paper-item')) {
        return [...parent.querySelectorAll(':scope > [data-paper-item]')];
    }
    return [];
}

function homeReorderKind(item) {
    if (item.hasAttribute('data-home-door-section')) return 'door_sections';
    if (item.hasAttribute('data-paper-item')) return 'paper';
    if (item.hasAttribute('data-home-scene-card')) return 'scenes';
    if (item.hasAttribute('data-home-id')) return 'devices';
    if (item.hasAttribute('data-home-group')) return 'groups';
    if (item.hasAttribute('data-home-room-group')) return 'rooms';
    return '';
}

function homePaperCatalog(data) {
    const items = [
        ...(data.devices || []).map((d) => ({ id: d.id, name: d.name, kind: d.kind || 'light' })),
        ...(data.scenes || []).map((s) => ({ id: `scene:${s.id}`, name: s.name, kind: 'scene' })),
    ];
    return new Map(items.filter((c) => c.id).map((c) => [c.id, c]));
}

function homePaperAssignedChoices(paper, catalog) {
    return [...(paper?.assigned || [])].map((id) => catalog.get(id)).filter(Boolean);
}

function homeSelectedPaper(data) {
    const papers = data.paper_devices || [];
    if (!papers.length) return null;
    return papers.find((p) => p.id === homePaperTabletId) || papers[0];
}

function homePaperRowHtml(c, index, on) {
    return `<div class="home-paper-item" data-paper-item="${escapeHtml(c.id)}">
        ${on ? homeReorderHandleHtml() : ''}
        ${on ? `<span class="home-paper-index">${index + 1}</span>` : ''}
        <label class="home-paper-item-pick">
            <input type="checkbox" value="${escapeHtml(c.id)}" ${on ? 'checked' : ''}>
            <span class="home-paper-item-name">${escapeHtml(c.name)}</span>
            <span class="hint">(${escapeHtml(c.kind)})</span>
        </label>
    </div>`;
}

function renderHomePaperAssign(data) {
    const tabs = document.getElementById('home-paper-tablets');
    const assign = document.getElementById('home-paper-assign');
    const papers = data.paper_devices || [];
    const catalog = homePaperCatalog(data);
    if (papers.length && !papers.some((p) => p.id === homePaperTabletId)) {
        homePaperTabletId = papers[0].id;
    }
    if (!homePaperTabletId && papers[0]) {
        homePaperTabletId = papers[0].id;
    }
    if (tabs) {
        tabs.innerHTML = papers.length
            ? papers.map((p) => {
                const assigned = homePaperAssignedChoices(p, catalog);
                const preview = assigned.map((c) => c.name).join(', ') || 'No HOUSE buttons yet';
                const active = p.id === homePaperTabletId;
                return `<button type="button" class="home-paper-tab${active ? ' is-active' : ''}" data-paper-tablet="${escapeHtml(p.id)}" role="tab" aria-selected="${active ? 'true' : 'false'}">
                    <span class="home-paper-tab-top">
                        <span class="home-paper-tab-name">${escapeHtml(p.name)}</span>
                        <span class="home-paper-tab-count">${assigned.length}/${HOME_PAPER_MAX}</span>
                    </span>
                    <span class="home-paper-tab-preview">${escapeHtml(preview)}</span>
                </button>`;
            }).join('')
            : '<p class="hint">No PaperMono paired yet. Flash one in Settings, then assign HOUSE buttons here.</p>';
    }
    if (!assign) return;

    const filterFocused = document.activeElement?.id === 'home-paper-filter';
    const filterPos = filterFocused ? document.activeElement.selectionStart : null;
    if (!papers.length) {
        assign.innerHTML = '';
        return;
    }
    const selected = homeSelectedPaper(data);
    if (selected && selected.id !== homePaperTabletId) {
        homePaperTabletId = selected.id;
    }
    const assigned = homePaperAssignedChoices(selected, catalog);
    const assignedIds = assigned.map((c) => c.id);
    const filter = homePaperFilter.trim().toLowerCase();
    const available = [...catalog.values()].filter((c) => {
        if (assignedIds.includes(c.id)) return false;
        if (!filter) return true;
        return `${c.name} ${c.kind}`.toLowerCase().includes(filter);
    });
    const scenes = available.filter((c) => c.kind === 'scene');
    const others = available.filter((c) => c.kind !== 'scene');
    const othersLabel = (c) => homePaperRowHtml(c, 0, false);
    const copyOptions = papers.filter((p) => p.id !== selected?.id);
    const copyHtml = copyOptions.length
        ? `<label class="home-paper-copy">Copy from
            <select id="home-paper-copy-from" aria-label="Copy HOUSE buttons from another tablet">
                ${copyOptions.map((p) => `<option value="${escapeHtml(p.id)}">${escapeHtml(p.name)}</option>`).join('')}
            </select>
            <button type="button" class="btn btn-secondary btn-compact" id="home-paper-copy">Copy</button>
        </label>`
        : '';
    const availableHtml = (!scenes.length && !others.length)
        ? `<p class="hint">${filter ? 'No matches.' : 'Everything is assigned.'}</p>`
        : `${scenes.length ? `<p class="home-paper-group-label">Scenes</p>${scenes.map(othersLabel).join('')}` : ''}
           ${others.length ? `<p class="home-paper-group-label">Lights and plugs</p>${others.map(othersLabel).join('')}` : ''}`;
    assign.innerHTML = `
        <div class="home-paper-selected-head">
            <p class="home-paper-selected-title"><strong>${escapeHtml(selected?.name || 'PaperMono')}</strong> · ${assigned.length} of ${HOME_PAPER_MAX} HOUSE buttons</p>
            ${copyHtml}
        </div>
        <div id="home-paper-assigned" class="home-paper-list">${assigned.map((c, i) => homePaperRowHtml(c, i, true)).join('') || '<p class="hint">Tick lights or scenes below. Top of this list is the first HOUSE button.</p>'}</div>
        <p class="home-paper-available-label">Add to this tablet</p>
        <input type="search" id="home-paper-filter" class="home-paper-filter" placeholder="Filter lights and scenes" value="${escapeHtml(homePaperFilter)}" autocomplete="off">
        <div id="home-paper-available" class="home-paper-list home-paper-available">${availableHtml}</div>
    `;
    const filterEl = document.getElementById('home-paper-filter');
    if (filterEl) {
        filterEl.value = homePaperFilter;
        if (filterFocused) {
            filterEl.focus();
            if (typeof filterPos === 'number') {
                try {
                    filterEl.setSelectionRange(filterPos, filterPos);
                } catch (err) {
                    /* ignore */
                }
            }
        }
    }
}

function homePaperAssignedIds() {
    return [...document.querySelectorAll('#home-paper-assigned [data-paper-item]')]
        .map((row) => row.getAttribute('data-paper-item') || '')
        .filter(Boolean)
        .slice(0, HOME_PAPER_MAX);
}

async function homeSavePaperAssignment(ids, tabletId = homePaperTabletId) {
    const paper = (homeDash.paper_devices || []).find((p) => p.id === tabletId);
    if (paper) paper.assigned = ids;
    renderHomePaperAssign(homeDash);
    homePaperSavingId = tabletId;
    try {
        await homeCommitReorder('paper', ids, { tablet_id: tabletId });
        showToast('PaperMono assignment saved', 'success');
    } catch (err) {
        showToast(err.message || 'Could not save assignment', 'error');
    } finally {
        if (homePaperSavingId === tabletId) homePaperSavingId = '';
    }
}

async function homeCommitReorder(kind, ids, extra = {}) {
    if (!kind || (kind !== 'paper' && !ids.length)) return;
    const data = await homeApi({ action: 'reorder', kind, ids, ...extra });
    if (!data.ok) throw new Error(data.error || 'Could not save order');
    if (kind === 'rooms' && Array.isArray(homeDash.rooms)) {
        const map = new Map(homeDash.rooms.map((r) => [r.id, r]));
        homeDash.rooms = ids.map((id) => map.get(id)).filter(Boolean)
            .concat(homeDash.rooms.filter((r) => !ids.includes(r.id)));
    } else if (kind === 'scenes' && Array.isArray(homeDash.scenes)) {
        const map = new Map(homeDash.scenes.map((s) => [s.id, s]));
        homeDash.scenes = ids.map((id) => map.get(id)).filter(Boolean)
            .concat(homeDash.scenes.filter((s) => !ids.includes(s.id)));
    } else if (kind === 'devices' && Array.isArray(homeDash.devices)) {
        const map = new Map(homeDash.devices.map((d) => [d.id, d]));
        homeDash.devices = ids.map((id) => map.get(id)).filter(Boolean)
            .concat(homeDash.devices.filter((d) => !ids.includes(d.id)));
    } else if (kind === 'paper') {
        const tabletId = extra.tablet_id || homePaperTabletId;
        const paper = (homeDash.paper_devices || []).find((p) => p.id === tabletId);
        if (paper) paper.assigned = ids;
    } else if (kind === 'door_sections') {
        const order = Array.isArray(data.doors_section_order) && data.doors_section_order.length
            ? data.doors_section_order
            : ids;
        if (homeDash) homeDash.doors_section_order = order;
        const grid = document.getElementById('home-doors-grid');
        if (grid && homeDash) {
            const doors = Array.isArray(homeDash.unifi_doors) ? homeDash.unifi_doors : [];
            grid.dataset.sig = homeDoorTileSignature(homeDash, doors);
        }
    }
}

async function homeCommitItemOrder(item) {
    const kind = homeReorderKind(item);
    if (kind === 'door_sections') {
        const ids = [...document.querySelectorAll('#home-doors-grid [data-home-door-section]')]
            .map((el) => el.getAttribute('data-home-door-section')).filter(Boolean);
        await homeCommitReorder('door_sections', ids);
        return;
    }
    if (kind === 'rooms') {
        const ids = [...document.querySelectorAll('#home-devices [data-home-room-group]')]
            .map((el) => el.getAttribute('data-home-room-group')).filter(Boolean);
        await homeCommitReorder('rooms', ids);
        return;
    }
    if (kind === 'groups') {
        const room = item.closest('[data-home-room-group]');
        const roomId = room?.getAttribute('data-home-room-group') || '';
        const ids = homeReorderSiblings(item).map((el) => el.getAttribute('data-home-group')).filter(Boolean);
        await homeCommitReorder('groups', ids, { room_id: roomId });
        return;
    }
    if (kind === 'devices') {
        const ids = [...document.querySelectorAll('#home-devices [data-home-id]')]
            .map((el) => el.getAttribute('data-home-id')).filter(Boolean);
        await homeCommitReorder('devices', ids);
        return;
    }
    if (kind === 'scenes') {
        const ids = [...document.querySelectorAll('#home-scenes [data-home-scene-card]')]
            .map((el) => el.getAttribute('data-home-scene-card')).filter(Boolean);
        await homeCommitReorder('scenes', ids);
        return;
    }
    if (kind === 'paper') {
        const tabletId = homePaperTabletId || '';
        await homeCommitReorder('paper', homePaperAssignedIds(), { tablet_id: tabletId });
    }
}

function bindHomeReorder() {
    const cards = ['home-card', 'home-doors-card']
        .map((id) => document.getElementById(id))
        .filter(Boolean);
    if (!cards.length || cards.every((card) => card.dataset.homeReorderBound === '1')) return;

    const onMove = (event) => {
        if (!homeDrag) return;
        const y = event.clientY;
        const siblings = homeReorderSiblings(homeDrag.item);
        for (const sib of siblings) {
            if (sib === homeDrag.item) continue;
            const rect = sib.getBoundingClientRect();
            const mid = rect.top + rect.height / 2;
            if (y < mid && (homeDrag.item.compareDocumentPosition(sib) & Node.DOCUMENT_POSITION_FOLLOWING)) {
                sib.parentElement?.insertBefore(homeDrag.item, sib);
                homeDrag.moved = true;
                break;
            }
            if (y > mid && (homeDrag.item.compareDocumentPosition(sib) & Node.DOCUMENT_POSITION_PRECEDING)) {
                sib.parentElement?.insertBefore(homeDrag.item, sib.nextSibling);
                homeDrag.moved = true;
                break;
            }
        }
    };

    const onUp = async () => {
        window.removeEventListener('pointermove', onMove);
        window.removeEventListener('pointerup', onUp);
        window.removeEventListener('pointercancel', onUp);
        if (!homeDrag) return;
        const item = homeDrag.item;
        const moved = homeDrag.moved;
        item.classList.remove('home-item--dragging');
        document.body.classList.remove('home-is-reordering');
        homeDrag = null;
        if (!moved) return;
        try {
            await homeCommitItemOrder(item);
            showToast('Order saved', 'success');
        } catch (err) {
            showToast(err.message || 'Could not save order', 'error');
            await loadHomeDashboard();
        }
    };

    cards.forEach((card) => {
        if (card.dataset.homeReorderBound === '1') return;
        card.dataset.homeReorderBound = '1';
        card.addEventListener('pointerdown', (event) => {
            if (!homeManageOpen) return;
            const handle = event.target.closest?.('.home-drag-handle');
            if (!handle || event.button) return;
            const item = homeReorderItemFromHandle(handle);
            if (!item) return;
            event.preventDefault();
            homeDrag = { item, moved: false };
            item.classList.add('home-item--dragging');
            document.body.classList.add('home-is-reordering');
            handle.setPointerCapture?.(event.pointerId);
            window.addEventListener('pointermove', onMove);
            window.addEventListener('pointerup', onUp);
            window.addEventListener('pointercancel', onUp);
        });
    });
}

function homeRoomSelectHtml(d, rooms) {
    if (!homeManageOpen) return '';
    const current = d.room_id || '';
    const opts = ['<option value="">No room</option>'].concat(
        (rooms || []).map((r) => (
            `<option value="${escapeHtml(r.id)}"${r.id === current ? ' selected' : ''}>${escapeHtml(r.name)}</option>`
        ))
    );
    return `<select class="home-device-room-select" data-home-room-assign="${escapeHtml(d.id)}" aria-label="Room">${opts.join('')}</select>`;
}

function homeContactSelectHtml(d) {
    if (!homeManageOpen || !homeCanAssignContact(d)) return '';
    const current = homeContactRole(d);
    return `<select class="home-device-contact-select" data-home-contact-assign="${escapeHtml(d.id)}" aria-label="Door or window">
        <option value="door"${current === 'door' ? ' selected' : ''}>🚪 Door</option>
        <option value="window"${current === 'window' ? ' selected' : ''}>🪟 Window</option>
    </select>`;
}

function homeGroupSelectHtml(d, rooms) {
    if (!homeManageOpen || !d.room_id) return '';
    const room = (rooms || []).find((r) => r.id === d.room_id);
    const groups = room?.groups || [];
    const current = d.group_id || '';
    const opts = ['<option value="">No group</option>'].concat(
        groups.map((g) => (
            `<option value="${escapeHtml(g.id)}"${g.id === current ? ' selected' : ''}>${escapeHtml(g.name)}</option>`
        ))
    );
    return `<select class="home-device-group-select" data-home-group-assign="${escapeHtml(d.id)}" aria-label="Group">${opts.join('')}</select>`;
}

function homeRoomHeadingHtml(room, members) {
    const on = Boolean(room.on);
    const active = room.has_active != null ? Boolean(room.has_active) : homeHeadingHasActive(members, on);
    const allUnavailable = homeMembersAllUnavailable(members);
    const switchable = !allUnavailable && (homeMembersHaveLight(members) || homeRoomSwitchable(room));
    const dimmable = homeMembersDimmable(members) || Boolean(room.dimmable);
    const expanded = homeExpandedRooms.has(room.id);
    const bright = switchable && dimmable
        ? homeBrightControlHtml(`data-home-room-bright="${escapeHtml(room.id)}"`, room.brightness ?? (on ? 100 : 0))
        : '';
    const tod = allUnavailable ? '' : homeClusterAdaptiveHtml(`data-home-room-adaptive="${escapeHtml(room.id)}"`, members);
    const toggle = allUnavailable
        ? `<span class="home-device-meta">Unavailable</span>`
        : (switchable
            ? `<button type="button" class="btn btn-secondary btn-compact" data-home-room-toggle="${escapeHtml(room.id)}">${on ? 'Off' : 'On'}</button>`
            : '');
    const name = homeManageOpen
        ? `<input type="text" class="home-device-name-input" data-home-room-name="${escapeHtml(room.id)}" value="${escapeHtml(room.name)}" maxlength="32" aria-label="Room name">`
        : `<h3 class="home-room-title">${escapeHtml(room.name)}</h3>`;
    const count = Number(room.count || 0);
    return `<div class="home-room-group${expanded ? ' is-open' : ''}" data-home-room-group="${escapeHtml(room.id)}">
        <div class="home-room${on && !allUnavailable ? ' is-on' : ''}${active && !allUnavailable ? ' has-active' : ''}${allUnavailable ? ' home-device--unavailable' : ''}" data-home-room="${escapeHtml(room.id)}">
        ${homeReorderHandleHtml()}
        <button type="button" class="home-room-expand" data-home-room-expand="${escapeHtml(room.id)}" aria-expanded="${expanded ? 'true' : 'false'}" title="${expanded ? 'Hide lights in this room' : 'Show lights in this room'}" aria-label="${expanded ? 'Hide lights in this room' : 'Show lights in this room'}">${expanded ? '−' : '+'}</button>
        <div class="home-device-label">
            <span class="home-device-dot" aria-hidden="true"></span>
            ${name}
            ${count ? `<span class="home-room-count">${count}</span>` : ''}
            ${homeAlertIconsHtml(members)}
        </div>
        <div class="home-device-actions">
            ${toggle}
            ${bright}
            ${tod}
        </div>
        <div class="home-device-manage">
            <button type="button" class="btn btn-secondary btn-compact" data-home-room-del="${escapeHtml(room.id)}">Delete room</button>
        </div>
    </div>`;
}

function homeGroupHeadingHtml(group, members) {
    const on = Boolean(group.on);
    const active = group.has_active != null ? Boolean(group.has_active) : homeHeadingHasActive(members, on);
    const allUnavailable = homeMembersAllUnavailable(members);
    const switchable = !allUnavailable && (homeMembersHaveLight(members) || homeGroupSwitchable(group));
    const dimmable = homeMembersDimmable(members) || Boolean(group.dimmable);
    const expanded = homeExpandedGroups.has(group.id);
    const bright = switchable && dimmable
        ? homeBrightControlHtml(`data-home-group-bright="${escapeHtml(group.id)}"`, group.brightness ?? (on ? 100 : 0))
        : '';
    const tod = allUnavailable ? '' : homeClusterAdaptiveHtml(`data-home-group-adaptive="${escapeHtml(group.id)}"`, members);
    const toggle = allUnavailable
        ? `<span class="home-device-meta">Unavailable</span>`
        : (switchable
            ? `<button type="button" class="btn btn-secondary btn-compact" data-home-group-toggle="${escapeHtml(group.id)}">${on ? 'Off' : 'On'}</button>`
            : '');
    const name = homeManageOpen
        ? `<input type="text" class="home-device-name-input" data-home-group-name="${escapeHtml(group.id)}" value="${escapeHtml(group.name)}" maxlength="32" aria-label="Group name">`
        : `<h3 class="home-room-title">${escapeHtml(group.name)}</h3>`;
    const count = Number(group.count || 0);
    return `<div class="home-group${expanded ? ' is-open' : ''}" data-home-group="${escapeHtml(group.id)}">
        <div class="home-room home-group-heading${on && !allUnavailable ? ' is-on' : ''}${active && !allUnavailable ? ' has-active' : ''}${allUnavailable ? ' home-device--unavailable' : ''}">
        ${homeReorderHandleHtml()}
        <button type="button" class="home-room-expand" data-home-group-expand="${escapeHtml(group.id)}" aria-expanded="${expanded ? 'true' : 'false'}" title="${expanded ? 'Hide lights in this group' : 'Show lights in this group'}" aria-label="${expanded ? 'Hide lights in this group' : 'Show lights in this group'}">${expanded ? '−' : '+'}</button>
        <div class="home-device-label">
            <span class="home-device-dot" aria-hidden="true"></span>
            ${name}
            ${count ? `<span class="home-room-count">${count}</span>` : ''}
            ${homeAlertIconsHtml(members)}
        </div>
        <div class="home-device-actions">
            ${toggle}
            ${bright}
            ${tod}
        </div>
        <div class="home-device-manage">
            <button type="button" class="btn btn-secondary btn-compact" data-home-group-del="${escapeHtml(group.id)}">Delete group</button>
        </div>
    </div>`;
}

function homeGroupAddHtml(roomId) {
    if (!homeManageOpen) return '';
    return `<div class="home-group-add">
        <input type="text" maxlength="32" placeholder="Spots" data-home-group-new="${escapeHtml(roomId)}" aria-label="New group name">
        <button type="button" class="btn btn-secondary btn-compact" data-home-group-add="${escapeHtml(roomId)}">Add group</button>
    </div>`;
}

function homeIsRemoteSwitch(d) {
    if (!d) return false;
    if (d.remote_switch || d.kind === 'button') return true;
    if (d.kind !== 'switch') return false;
    const text = `${d.name || ''} ${d.product || ''} ${d.vendor || ''}`.toLowerCase();
    return /\b(dimmer\s*switch|tap\s*dial|smart\s*button|hue\s*button|rdm00[12]|rwl02[12])\b/.test(text)
        || (/\b(button|remote)\b/.test(text) && text.includes('hue'));
}

function homeNodeGroupsHtml(devices) {
    const groups = [];
    const byNode = new Map();
    devices.forEach((d) => {
        const key = String(d.node_id || d.id);
        if (!byNode.has(key)) {
            byNode.set(key, []);
            groups.push(key);
        }
        byNode.get(key).push(d);
    });
    const rooms = homeDash.rooms || [];
    return groups.map((key) => {
        const list = byNode.get(key) || [];
        const first = list[0] || {};
        const source = first.source || first.vendor || first.product || 'Matter device';
        const many = list.length > 1 || (homeManageOpen && Boolean(first.bridge));
        const hideAll = homeManageOpen && list.length > 1
            ? `<button type="button" class="btn btn-secondary btn-compact" data-home-hide-node="${escapeHtml(String(first.node_id || ''))}" title="Hide every device on this Matter node">Hide all</button>`
            : '';
        const heading = many
            ? `<div class="home-node-heading">
                    <h3 class="home-node-title">${escapeHtml(source)} · ${list.length} ${list.length === 1 ? 'item' : 'items'}</h3>
                    ${hideAll}
                    <button type="button" class="btn btn-secondary btn-compact" data-home-forget="${escapeHtml(String(first.node_id || ''))}" title="Unpair this whole Matter node (all lights on a Hue Bridge)">Remove all</button>
                </div>`
            : '';
        const cards = list.map((d) => homeDeviceCardHtml(d, false, rooms)).join('');
        return heading + cards;
    }).join('');
}

function homeDeviceCardHtml(d, hidden, rooms) {
    const on = Boolean(d.on);
    const unifi = homeIsUnifi(d);
    const cover = homeIsTahoma(d) || String(d.kind || '') === 'cover';
    const bright = !hidden && !unifi && !cover && homeIsLight(d) && d.dimmable
        ? homeBrightControlHtml(`data-home-bright="${escapeHtml(d.id)}"`, d.brightness ?? (on ? 100 : 0))
        : '';
    const adaptive = Boolean(d.adaptive);
    const color = hidden || unifi || cover || adaptive ? '' : homeColorInputsHtml(
        d,
        on,
        d.color_hex,
        d.color_temp,
        `data-home-color="${escapeHtml(d.id)}"`,
        `data-home-kelvin="${escapeHtml(d.id)}"`
    );
    const meta = homeDeviceHoverTitle(d);
    const defaultName = d.default_name || d.name || '';
    const kindName = homeKindLabel(d);
    const contactSelect = hidden ? '' : homeContactSelectHtml(d);
    const kindChip = kindName && !contactSelect ? `<span class="home-device-kind">${escapeHtml(kindName)}</span>` : '';
    const heater = String(d.kind || '') === 'heater';
    const vacuum = String(d.kind || '') === 'vacuum';
    const camera = String(d.kind || '') === 'camera';
    const sensor = homeIsSensorKind(d);
    const doorLike = homeIsDoorKind(d);
    const canToggle = !hidden && homeDeviceCanToggle(d) && !heater && !vacuum && !camera && !cover;
    const toggleClass = canToggle ? ' home-device--toggle' : '';
    const unavailableClass = d.available === false ? ' home-device--unavailable' : '';
    const lit = on && homeTileLightsUp(d);
    const pendingOff = !hidden && String(d.kind || '') === 'plug' && Boolean(d.motor_pending_off) && on;
    const manage = hidden
        ? `<button type="button" class="btn btn-secondary btn-compact" data-home-unhide="${escapeHtml(d.id)}">Unhide</button>
           <button type="button" class="btn btn-secondary btn-compact" data-home-remove="${escapeHtml(d.id)}">Remove</button>`
        : `<button type="button" class="btn btn-secondary btn-compact" data-home-hide="${escapeHtml(d.id)}">Hide</button>
           <button type="button" class="btn btn-secondary btn-compact" data-home-remove="${escapeHtml(d.id)}">Remove</button>`;
    const plugExtras = (!hidden && !unifi && String(d.kind || '') === 'plug')
        ? `${homePlugAutoOffHtml(d)}${homePlugMotorModeHtml(d)}`
        : '';
    const openChanged = homeDoorOpenChangedHtml(d);
    const motionChanged = homeMotionChangedHtml(d);
    const label = homeManageOpen
        ? `<input type="text" class="home-device-name-input" data-home-name="${escapeHtml(d.id)}" value="${escapeHtml(d.name)}" placeholder="${escapeHtml(defaultName)}" maxlength="48" aria-label="Device name">`
        : `<p class="home-device-name">${escapeHtml(d.name)}</p>`;
    const titleChanged = `${openChanged}${motionChanged}`;
    const titleBlock = titleChanged
        ? `<div class="home-device-title">${label}${titleChanged}</div>`
        : label;
    const isTv = String(d.kind || '') === 'tv';
    const roomSelect = hidden || isTv ? '' : homeRoomSelectHtml(d, rooms || homeDash.rooms || []);
    const groupSelect = hidden || isTv ? '' : homeGroupSelectHtml(d, rooms || homeDash.rooms || []);
    const dotStyle = on && d.color_hex
        ? ` style="background:${escapeHtml(d.color_hex)};box-shadow:0 0 0.35rem ${escapeHtml(d.color_hex)}"`
        : '';
    const actions = hidden ? '' : homeDeviceActionsHtml(d, bright, color);
    return `<article class="home-device${lit ? ' is-on' : ''}${pendingOff ? ' is-pending-off' : ''}${hidden ? ' home-device--hidden' : ''}${unifi ? ' home-device--unifi' : ''}${cover ? ' home-device--cover' : ''}${heater ? ' home-device--heater' : ''}${vacuum ? ' home-device--vacuum' : ''}${camera ? ' home-device--camera' : ''}${sensor ? ' home-device--sensor' : ''}${doorLike ? ' home-device--door' : ''}${toggleClass}${unavailableClass}" data-home-id="${escapeHtml(d.id)}" title="${escapeHtml(meta)}">
        ${hidden ? '' : homeReorderHandleHtml()}
        <div class="home-device-label">
            <span class="home-device-dot" aria-hidden="true"${dotStyle}></span>
            ${titleBlock}
            ${kindChip}
            ${contactSelect}
        </div>
        ${roomSelect}
        ${groupSelect}
        ${actions}
        <div class="home-device-manage">${manage}${plugExtras}</div>
    </article>`;
}

function homePlugAutoOffParts(sec) {
    const seconds = Math.max(0, Math.round(Number(sec) || 0));
    if (seconds <= 0) {
        return { enabled: false, value: 5, unit: 60 };
    }
    if (seconds % 3600 === 0) {
        return { enabled: true, value: Math.max(1, seconds / 3600), unit: 3600 };
    }
    if (seconds % 60 === 0) {
        return { enabled: true, value: Math.max(1, seconds / 60), unit: 60 };
    }
    return { enabled: true, value: seconds, unit: 1 };
}

function homePlugAutoOffHtml(d) {
    if (!homeManageOpen) return '';
    const id = String(d.id || '');
    if (!id) return '';
    const parts = homePlugAutoOffParts(d.auto_off_sec);
    return `<div class="home-plug-auto-off" data-home-auto-off-wrap="${escapeHtml(id)}">
        <label class="home-plug-auto-off-toggle">
            <input type="checkbox" data-home-auto-off-enabled="${escapeHtml(id)}" ${parts.enabled ? 'checked' : ''}>
            <span>Auto-off after</span>
        </label>
        <span class="home-plug-auto-off-fields${parts.enabled ? '' : ' hidden'}">
            <input type="number" min="1" max="1440" step="1" value="${escapeHtml(String(parts.value))}" data-home-auto-off-value="${escapeHtml(id)}" aria-label="Auto-off after amount">
            <select data-home-auto-off-unit="${escapeHtml(id)}" aria-label="Auto-off unit">
                <option value="1"${parts.unit === 1 ? ' selected' : ''}>sec</option>
                <option value="60"${parts.unit === 60 ? ' selected' : ''}>min</option>
                <option value="3600"${parts.unit === 3600 ? ' selected' : ''}>hr</option>
            </select>
        </span>
    </div>`;
}

async function homeSavePlugAutoOff(id) {
    const wrap = document.querySelector(`[data-home-auto-off-wrap="${CSS.escape(id)}"]`);
    if (!wrap) return;
    const enabled = wrap.querySelector(`[data-home-auto-off-enabled="${CSS.escape(id)}"]`);
    const on = Boolean(enabled?.checked);
    const value = Math.max(1, Math.round(Number(wrap.querySelector(`[data-home-auto-off-value="${CSS.escape(id)}"]`)?.value || 5)));
    const unit = Number(wrap.querySelector(`[data-home-auto-off-unit="${CSS.escape(id)}"]`)?.value || 60) || 60;
    const sec = on ? value * unit : 0;
    wrap.querySelector('.home-plug-auto-off-fields')?.classList.toggle('hidden', !on);
    try {
        const data = await homeApi({ action: 'auto_off', id, sec }, 8000);
        if (!data?.ok) throw new Error(data?.error || 'Could not update auto-off');
        const row = (homeDash.devices || []).find((d) => d.id === id);
        if (row) row.auto_off_sec = Number(data.auto_off_sec || 0);
    } catch (err) {
        showToast(err.message || 'Could not update auto-off', 'error');
    }
}

function homePlugHasPowerMetrics(d) {
    return d?.power_w != null && d.power_w !== '' && Number.isFinite(Number(d.power_w));
}

function homePlugMotorModeHtml(d) {
    if (!homeManageOpen) return '';
    const id = String(d.id || '');
    if (!id) return '';
    const watts = Math.max(0, Math.round(Number(d.motor_mode_w) || 0));
    const enabled = watts > 0;
    // Motor mode needs live watts — hide unless the plug reports power (or mode is already on so it can be cleared).
    if (!enabled && !homePlugHasPowerMetrics(d)) return '';
    const value = enabled ? watts : 100;
    return `<div class="home-plug-auto-off home-plug-motor-mode" data-home-motor-mode-wrap="${escapeHtml(id)}">
        <label class="home-plug-auto-off-toggle" title="Off waits until draw drops below this many watts (website, automations, auto-off). If Apple Home turns it off while loaded, it is turned back on until load is low enough for a queued Off.">
            <input type="checkbox" data-home-motor-mode-enabled="${escapeHtml(id)}" ${enabled ? 'checked' : ''}>
            <span>Motor mode above</span>
        </label>
        <span class="home-plug-auto-off-fields${enabled ? '' : ' hidden'}">
            <input type="number" min="1" max="100000" step="1" value="${escapeHtml(String(value))}" data-home-motor-mode-watts="${escapeHtml(id)}" aria-label="Motor mode watts">
            <span>W</span>
        </span>
    </div>`;
}

async function homeSavePlugMotorMode(id) {
    const wrap = document.querySelector(`[data-home-motor-mode-wrap="${CSS.escape(id)}"]`);
    if (!wrap) return;
    const enabled = wrap.querySelector(`[data-home-motor-mode-enabled="${CSS.escape(id)}"]`);
    const on = Boolean(enabled?.checked);
    const value = Math.max(1, Math.round(Number(wrap.querySelector(`[data-home-motor-mode-watts="${CSS.escape(id)}"]`)?.value || 100)));
    const watts = on ? value : 0;
    wrap.querySelector('.home-plug-auto-off-fields')?.classList.toggle('hidden', !on);
    try {
        const data = await homeApi({ action: 'motor_mode', id, watts }, 8000);
        if (!data?.ok) throw new Error(data?.error || 'Could not update motor mode');
        const row = (homeDash.devices || []).find((d) => d.id === id);
        if (row) row.motor_mode_w = Number(data.motor_mode_w || 0);
    } catch (err) {
        showToast(err.message || 'Could not update motor mode', 'error');
    }
}

function autoOffCountdownText(at) {
    const left = Math.max(0, Math.round(Number(at) - Date.now() / 1000));
    if (left <= 0) return '';
    const minutes = Math.floor(left / 60);
    const seconds = left % 60;
    return minutes > 0 ? `${minutes}:${String(seconds).padStart(2, '0')}` : `${seconds}s`;
}

function autoOffCountdownHtml(d) {
    const at = Number(d?.auto_off_at) || 0;
    if (!d?.on || at * 1000 <= Date.now()) return '';
    const text = autoOffCountdownText(at);
    if (!text) return '';
    return `<span class="home-auto-off-count" data-auto-off-at="${at}">Off in ${escapeHtml(text)}</span>`;
}

let autoOffTickTimer = 0;

function tickAutoOffCountdowns() {
    document.querySelectorAll('[data-auto-off-at]').forEach((el) => {
        const text = autoOffCountdownText(el.getAttribute('data-auto-off-at'));
        if (!text) {
            el.remove();
            return;
        }
        const next = `Off in ${text}`;
        if (el.textContent !== next) el.textContent = next;
    });
}

function ensureAutoOffTick() {
    if (autoOffTickTimer) return;
    autoOffTickTimer = window.setInterval(tickAutoOffCountdowns, 1000);
}

let homeTvRefreshAt = 0;

async function homeRefreshTvsIfNeeded() {
    const tvs = (homeDash?.devices || []).filter((d) => d.kind === 'tv');
    if (!tvs.length) return;
    if (tvs.some((d) => d.needs_pin || d.paired !== true)) return;
    const stale = tvs.some((d) => d.power_known !== true || !(Array.isArray(d.inputs) && d.inputs.length));
    if (!stale || Date.now() - homeTvRefreshAt < 20000) return;
    homeTvRefreshAt = Date.now();
    try {
        const data = await homeApi({ action: 'tv_refresh' }, 20000);
        if (data?.ok) await loadHomeDashboard({ force: true, replace: true, skipTv: true });
    } catch (err) {
        // The tile keeps the last saved picture. The next Home open tries again.
    }
}

function homeTvActionsHtml(d) {
    const on = d.on === true;
    const inputs = Array.isArray(d.inputs) ? d.inputs : [];
    const current = String(d.input || '');
    const options = inputs.map((source) => {
        const id = String(source.id ?? '');
        const name = String(source.name || id);
        return `<option value="${escapeHtml(id)}" ${id === current ? 'selected' : ''}>${escapeHtml(name)}</option>`;
    }).join('');
    const select = options
        ? `<select data-home-tv-input="${escapeHtml(d.id)}" aria-label="TV input">${options}</select>`
        : '';
    const statusText = d.needs_pin ? 'Code on the TV' : (d.status || '');
    const status = statusText
        ? `<span class="home-device-meta" title="${escapeHtml(d.detail || statusText)}">${escapeHtml(statusText)}</span>`
        : '';
    return `<div class="home-device-actions">
        <button type="button" class="btn btn-secondary btn-compact" data-home-tv-power="${escapeHtml(d.id)}" data-home-tv-on="${on ? '0' : '1'}">${on ? 'Off' : 'On'}</button>
        ${select}
        ${status}
    </div>`;
}

function homeCoverOpenPct(d) {
    if (d?.open_pct != null && d.open_pct !== '' && Number.isFinite(Number(d.open_pct))) {
        return Math.max(0, Math.min(100, Math.round(Number(d.open_pct))));
    }
    if (d?.brightness != null && d.brightness !== '' && Number.isFinite(Number(d.brightness))) {
        return Math.max(0, Math.min(100, Math.round(Number(d.brightness))));
    }
    return null;
}

function homeCoverActionsHtml(d) {
    const openPct = homeCoverOpenPct(d);
    const positionable = Boolean(d.positionable || d.dimmable);
    const slider = positionable
        ? `<span class="home-bright-wrap home-cover-pct-wrap"><input type="range" min="0" max="100" value="${openPct ?? 0}" data-home-cover-pct="${escapeHtml(d.id)}" class="home-bright" title="Open percent" aria-label="Open percent"><span class="home-bright-pct" aria-hidden="true">${openPct == null ? '—' : `${openPct}%`}</span></span>`
        : '';
    const status = openPct == null && !positionable
        ? `<span class="home-device-meta" data-home-status>${escapeHtml(d.status || 'Cover')}</span>`
        : (openPct == null
            ? `<span class="home-device-meta" data-home-status>${escapeHtml(d.status || '')}</span>`
            : '');
    return `<div class="home-device-actions home-device-actions--cover">
        <button type="button" class="btn btn-secondary btn-compact" data-home-cover-cmd="open">Open</button>
        <button type="button" class="btn btn-secondary btn-compact" data-home-cover-cmd="close">Close</button>
        <button type="button" class="btn btn-secondary btn-compact" data-home-cover-cmd="stop">Stop</button>
        ${slider}
        ${status}
    </div>`;
}

function homeDeviceActionsHtml(d, bright, color) {
    if (homeIsTahoma(d) || String(d.kind || '') === 'cover') {
        return homeCoverActionsHtml(d);
    }
    if (homeIsUnifi(d)) {
        const kind = String(d.kind || '');
        if (kind === 'camera') {
            return `<div class="home-device-actions home-device-actions--camera">
                ${unifiLiveOpenHtml(d, 'unifi-thumb')}
            </div>`;
        }
        if (kind === 'sensor') {
            const status = String(d.status || '');
            const open = d.open === true || /^Open\b/i.test(status);
            if (homeDeviceHasClimate(d)) {
                return `<div class="home-device-actions"><button type="button" class="home-device-meta home-device-meta--history${open ? ' is-open' : ''}" data-home-status data-sensor-history="${escapeHtml(d.id)}" data-sensor-history-name="${escapeHtml(d.name || '')}" title="Climate history">${escapeHtml(homeClimateStatus(d) || '—')}</button></div>`;
            }
            return `<div class="home-device-actions"><span class="home-device-meta${open ? ' is-open' : ''}" data-home-status>${escapeHtml(d.status || '—')}</span></div>`;
        }
        if (kind === 'door' || kind === 'hub') {
            const gate = d.gate
                ? `<button type="button" class="btn btn-secondary btn-compact" data-home-unifi-cmd="open">Open</button>
                   <button type="button" class="btn btn-secondary btn-compact" data-home-unifi-cmd="close">Close</button>
                   <button type="button" class="btn btn-secondary btn-compact" data-home-unifi-cmd="stop">Stop</button>`
                : '';
            return `<div class="home-device-actions">
                ${unifiDpsMetaHtml(d, 'data-home-dps')}
                ${unifiDoorLockButtonHtml(d, { home: true })}
                ${gate}
            </div>`;
        }
        const on = Boolean(d.on);
        return `<div class="home-device-actions">
            <button type="button" class="btn btn-secondary btn-compact" data-home-toggle="${escapeHtml(d.id)}">${on ? 'Off' : 'On'}</button>
            ${kind === 'relay' ? autoOffCountdownHtml(d) : ''}
        </div>`;
    }
    if (String(d.kind || '') === 'heater') {
        return homeHeaterActionsHtml(d);
    }
    if (String(d.kind || '') === 'vacuum') {
        return homeVacuumActionsHtml(d);
    }
    if (String(d.kind || '') === 'switch') {
        // Load relays are treated as lights elsewhere; remotes stay a non-toggle Switch chip.
        if (homeSwitchIsLoadRelay(d) || d.has_on_off) {
            const on = Boolean(d.on);
            return `<div class="home-device-actions">
                <button type="button" class="btn btn-secondary btn-compact" data-home-toggle="${escapeHtml(d.id)}">${on ? 'Off' : 'On'}</button>
            </div>`;
        }
        return `<div class="home-device-actions"><span class="home-device-meta">Switch</span></div>`;
    }
    if (String(d.kind || '') === 'tv') {
        return homeTvActionsHtml(d);
    }
    if (homeIsSensorKind(d)) {
        const status = String(d.status || '');
        const open = d.open === true || /^Open\b/i.test(status);
        if (homeDeviceHasClimate(d)) {
            return `<div class="home-device-actions"><button type="button" class="home-device-meta home-device-meta--history${open ? ' is-open' : ''}" data-home-status data-sensor-history="${escapeHtml(d.id)}" data-sensor-history-name="${escapeHtml(d.name || '')}" title="Climate history">${escapeHtml(homeClimateStatus(d) || '—')}</button></div>`;
        }
        return `<div class="home-device-actions"><span class="home-device-meta${open ? ' is-open' : ''}" data-home-status>${escapeHtml(homeClimateStatus(d) || status || '—')}</span></div>`;
    }
    if (d.available === false) {
        return `<div class="home-device-actions"><span class="home-device-meta">Unavailable</span></div>`;
    }
    if (d.unready) {
        return `<div class="home-device-actions"><span class="home-device-meta">Reading…</span></div>`;
    }
    const on = Boolean(d.on);
    const adaptive = Boolean(d.adaptive);
    const tod = homeCanAdaptive(d)
        ? `<label class="home-adaptive" title="Warm at night, cooler in the day"><input type="checkbox" data-home-adaptive="${escapeHtml(d.id)}" ${adaptive ? 'checked' : ''}> Time of day</label>`
        : '';
    const electrical = String(d.kind || '') === 'plug' ? homePlugElectricalMetaHtml(d) : '';
    const pendingOff = String(d.kind || '') === 'plug' && Boolean(d.motor_pending_off) && on;
    const toggleLabel = pendingOff ? 'Cancel off' : (on ? 'Off' : 'On');
    const pendingChip = pendingOff
        ? `<span class="home-pending-off" data-home-pending-off title="Still on. Turns off when the draw drops below the motor-mode limit.">Off queued</span>`
        : '';
    const countdown = String(d.kind || '') === 'plug' ? autoOffCountdownHtml(d) : '';
    return `<div class="home-device-actions">
            <button type="button" class="btn btn-secondary btn-compact${pendingOff ? ' is-pending-off' : ''}" data-home-toggle="${escapeHtml(d.id)}" title="${pendingOff ? 'Off queued until load drops — tap to cancel' : ''}">${toggleLabel}</button>
            ${pendingChip}
            ${countdown}
            ${electrical}
            ${bright}
            ${color}
            ${tod}
        </div>`;
}

function homePlugElectricalText(d) {
    const parts = [];
    if (d?.power_w != null && d.power_w !== '' && Number.isFinite(Number(d.power_w))) {
        parts.push(`${Number(d.power_w)} W`);
    }
    if (d?.voltage_v != null && d.voltage_v !== '' && Number.isFinite(Number(d.voltage_v))) {
        parts.push(`${Number(d.voltage_v)} V`);
    }
    if (d?.current_a != null && d.current_a !== '' && Number.isFinite(Number(d.current_a))) {
        const amps = Number(d.current_a);
        parts.push(`${amps < 1 ? amps.toFixed(3) : amps.toFixed(2)} A`);
    }
    return parts.join(' · ');
}

function homePlugElectricalMetaHtml(d) {
    const text = homePlugElectricalText(d);
    if (!text) return '';
    return `<button type="button" class="home-device-meta home-device-power home-device-meta--history" data-home-power-w data-sensor-history="${escapeHtml(d.id)}" data-sensor-history-name="${escapeHtml(d.name || '')}" title="Power history">${escapeHtml(text)}</button>`;
}

function patchHomePlugMeter(card, device) {
    if (!card || String(device?.kind || '') !== 'plug') return;
    const text = homePlugElectricalText(device);
    let el = card.querySelector('[data-home-power-w]');
    if (!text) {
        if (el) el.remove();
        return;
    }
    if (!el) {
        el = document.createElement('button');
        el.type = 'button';
        el.className = 'home-device-meta home-device-power home-device-meta--history';
        el.setAttribute('data-home-power-w', '');
        el.title = 'Power history';
        const anchor = card.querySelector('[data-home-pending-off]') || card.querySelector('[data-home-toggle]');
        if (anchor) anchor.insertAdjacentElement('afterend', el);
        else card.querySelector('.home-device-actions')?.prepend(el);
    }
    if (!el) return;
    el.title = 'Power history';
    el.setAttribute('data-sensor-history', String(device.id || ''));
    el.setAttribute('data-sensor-history-name', String(device.name || ''));
    if (el.textContent !== text) el.textContent = text;
}

function homeVacuumStatusName(d) {
    let status = String(d.vacuum_status || (d.on ? 'Cleaning' : 'Idle'));
    if (status === 'Charging') {
        status = d.on ? 'Cleaning' : 'Docked';
    }
    return status;
}

function homeVacuumStatusText(d) {
    const status = homeVacuumStatusName(d);
    if (d.vacuum_battery == null || d.vacuum_battery === '') {
        return status;
    }
    const bat = Number(d.vacuum_battery);
    if (!Number.isFinite(bat) || bat <= 0) {
        return status;
    }
    return `${status} · ${Math.round(bat)}%`;
}

function homeVacuumActionsHtml(d) {
    const status = homeVacuumStatusName(d);
    const clean = String(d.vacuum_clean || 'vacuum');
    const paused = status === 'Paused';
    const running = status === 'Cleaning' || paused
        || status === 'Emptying' || status === 'Washing' || status === 'Refilling';
    const canMop = Boolean(d.can_mop);
    const areas = Array.isArray(d.areas) ? d.areas : [];
    const selected = new Set((d.selected_areas || []).map((id) => Number(id)));
    const allOn = areas.length === 0 || (selected.size === 0 || areas.every((area) => selected.has(Number(area.id))));
    const modeHtml = canMop
        ? `<button type="button" class="btn btn-secondary btn-compact${clean === 'vacuum' || clean === '' ? ' is-active' : ''}" data-home-vac-mode="vacuum">Vacuum</button>
            <button type="button" class="btn btn-secondary btn-compact${clean === 'mop' ? ' is-active' : ''}" data-home-vac-mode="mop">Mop</button>
            <button type="button" class="btn btn-secondary btn-compact${clean === 'vacuum_mop' ? ' is-active' : ''}" data-home-vac-mode="vacuum_mop">Vac + mop</button>`
        : '';
    const rooms = areas.length
        ? `<div class="home-vac-rooms" role="group" aria-label="Rooms">
            <button type="button" class="home-vac-room${allOn ? ' is-on' : ''}" data-home-vac-area="all">All rooms</button>
            ${areas.map((area) => {
                const id = Number(area.id);
                const on = allOn || selected.has(id);
                return `<button type="button" class="home-vac-room${on ? ' is-on' : ''}" data-home-vac-area="${id}">${escapeHtml(area.name || `Room ${id}`)}</button>`;
            }).join('')}
        </div>`
        : '';
    return `<div class="home-device-actions home-device-actions--vacuum">
            <span class="home-vac-status" data-home-vac-status>${escapeHtml(homeVacuumStatusText(d))}</span>
            ${modeHtml}
            <button type="button" class="btn btn-secondary btn-compact" data-home-vac-cmd="${paused ? 'resume' : 'start'}">${paused ? 'Resume' : 'Start'}</button>
            ${running && d.can_pause !== false ? `<button type="button" class="btn btn-secondary btn-compact" data-home-vac-cmd="pause">Pause</button>` : ''}
            <button type="button" class="btn btn-secondary btn-compact" data-home-vac-cmd="dock">Dock</button>
            ${rooms}
        </div>`;
}

function homeFormatTemp(value) {
    const n = Number(value);
    if (!Number.isFinite(n)) return '';
    return n.toFixed(1);
}

function homeHeaterActionsHtml(d) {
    const on = Boolean(d.on);
    const min = Number(d.heating_min ?? 5);
    const max = Number(d.heating_max ?? 35);
    const set = d.heating_setpoint != null && d.heating_setpoint !== ''
        ? Number(d.heating_setpoint)
        : 21;
    const room = d.local_temperature != null && d.local_temperature !== ''
        ? homeFormatTemp(d.local_temperature)
        : '';
    const roomHtml = room
        ? `<button type="button" class="home-heater-room" data-home-room-temp data-sensor-history="${escapeHtml(d.id)}" data-sensor-history-name="${escapeHtml(d.name || '')}" title="Climate history">${escapeHtml(room)}°</button>`
        : `<span class="home-heater-room is-empty" data-home-room-temp title="Room temperature">—°</span>`;
    return `<div class="home-device-actions home-device-actions--heater">
            <button type="button" class="btn btn-secondary btn-compact${on ? ' is-active' : ''}" data-home-power="on">On</button>
            <button type="button" class="btn btn-secondary btn-compact${on ? '' : ' is-active'}" data-home-power="off">Off</button>
            ${roomHtml}
            <label class="home-heater-set">Set <input type="number" class="home-heater-setpoint" min="${min}" max="${max}" step="0.5" value="${escapeHtml(String(set))}" data-home-setpoint="${escapeHtml(d.id)}" inputmode="decimal" aria-label="Heating setpoint">°</label>
        </div>`;
}

function homeSceneQuery() {
    return homeSceneFilter.trim().toLowerCase();
}

function homeSceneDeviceMatches(d, query) {
    if (!query) return true;
    const hay = `${d.name || ''} ${d.kind || ''} ${d.product || ''} ${d.vendor || ''}`.toLowerCase();
    return hay.includes(query);
}

function homeSceneRoomCollapsed(roomId, selectedCount) {
    if (homeSceneOpenRooms.has(roomId)) return false;
    if (homeSceneCollapsedRooms.has(roomId)) return true;
    if (homeSceneQuery() || homeSceneListMode === 'in') return false;
    return selectedCount === 0;
}

function homeSceneRoomHeadingHtml(roomId, name, selectedCount, totalCount, collapsed) {
    const extra = selectedCount
        ? `${selectedCount} in scene · ${totalCount}`
        : String(totalCount);
    return `<button type="button" class="home-scene-room" data-scene-room="${escapeHtml(roomId)}" aria-expanded="${collapsed ? 'false' : 'true'}">
        <span>${collapsed ? '▸' : '▾'} ${escapeHtml(name)}</span>
        <span class="home-scene-room-count">${escapeHtml(extra)}</span>
    </button>`;
}

function renderHomeSceneEditor() {
    const wrap = document.getElementById('home-scene-members');
    if (!wrap) return;
    const nameEl = document.getElementById('home-scene-name');
    if (nameEl && document.activeElement !== nameEl) {
        nameEl.value = homeSceneDraft.name || '';
    }
    const cancel = document.getElementById('home-scene-cancel');
    cancel?.classList.toggle('hidden', !homeSceneDraft.id);
    const save = document.getElementById('home-scene-save');
    if (save) save.textContent = homeSceneDraft.id ? 'Save changes' : 'Save scene';
    const hint = document.getElementById('home-scene-editor-hint');
    const selected = Object.values(homeSceneDraft.included).filter(Boolean).length;
    if (hint) {
        hint.textContent = homeSceneDraft.id
            ? `Editing “${homeSceneDraft.name || 'scene'}”. Tick lights and relays this scene should change.`
            : (selected
                ? `${selected} device${selected === 1 ? '' : 's'} in this scene. Unticked devices are left alone.`
                : 'Tick only the lights and relays this scene should change, or use devices that are on.');
    }
    const inBtn = document.getElementById('home-scene-list-in');
    const allBtn = document.getElementById('home-scene-list-all');
    inBtn?.classList.toggle('is-active', homeSceneListMode === 'in');
    allBtn?.classList.toggle('is-active', homeSceneListMode === 'all');
    if (inBtn) inBtn.textContent = selected ? `In scene (${selected})` : 'In scene';
    const devices = (homeDash.devices || []).filter((d) => homeSceneEligible(d));
    const query = homeSceneQuery();
    const visible = devices.filter((d) => {
        if (homeSceneListMode === 'in' && !homeSceneDraft.included[d.id]) return false;
        return homeSceneDeviceMatches(d, query);
    });
    if (allBtn) allBtn.textContent = `All (${devices.length})`;
    if (!devices.length) {
        wrap.innerHTML = '<p class="hint">Add Matter lights or UniFi relays first, then pick which ones belong to the scene.</p>';
        return;
    }
    if (!visible.length) {
        wrap.innerHTML = `<p class="hint">${homeSceneListMode === 'in' && !query
            ? 'Nothing in this scene yet. Open All, or use lights that are on.'
            : 'No matching lights or relays.'}</p>`;
        return;
    }
    const rooms = homeDash.rooms || [];
    const byRoom = new Map(rooms.map((r) => [r.id, []]));
    const ungrouped = [];
    visible.forEach((d) => {
        if (d.room_id && byRoom.has(d.room_id)) byRoom.get(d.room_id).push(d);
        else ungrouped.push(d);
    });
    let html = '';
    rooms.forEach((room) => {
        const list = byRoom.get(room.id) || [];
        if (!list.length) return;
        const selectedCount = list.filter((d) => homeSceneDraft.included[d.id]).length;
        const collapsed = homeSceneRoomCollapsed(room.id, selectedCount);
        html += homeSceneRoomHeadingHtml(room.id, room.name, selectedCount, list.length, collapsed);
        if (!collapsed) html += list.map((d) => homeSceneMemberRowHtml(d)).join('');
    });
    if (ungrouped.length) {
        const selectedCount = ungrouped.filter((d) => homeSceneDraft.included[d.id]).length;
        const collapsed = homeSceneRoomCollapsed('_ungrouped', selectedCount);
        html += homeSceneRoomHeadingHtml('_ungrouped', 'Ungrouped', selectedCount, ungrouped.length, collapsed);
        if (!collapsed) html += ungrouped.map((d) => homeSceneMemberRowHtml(d)).join('');
    }
    wrap.innerHTML = html;
}

function homeSceneMemberRowHtml(d) {
    const included = Boolean(homeSceneDraft.included[d.id]);
    const st = homeSceneStateForDevice(d);
    const on = Boolean(st.on);
    const pick = `<label class="home-scene-member-pick"><input type="checkbox" data-scene-include ${included ? 'checked' : ''}> <span class="home-scene-member-name">${escapeHtml(d.name)}</span></label>`;
    if (!included) {
        return `<div class="home-scene-member" data-scene-member="${escapeHtml(d.id)}">${pick}</div>`;
    }
    if (String(d.kind || '') === 'heater') {
        const min = Number(d.heating_min ?? 5);
        const max = Number(d.heating_max ?? 35);
        const set = st.setpoint != null ? Number(st.setpoint) : Number(d.heating_setpoint ?? 21);
        return `<div class="home-scene-member is-in${on ? ' is-on' : ''}" data-scene-member="${escapeHtml(d.id)}">
        ${pick}
        <label class="home-scene-on"><input type="checkbox" data-scene-on ${on ? 'checked' : ''}> On</label>
        <label class="home-heater-set">Set <input type="number" min="${min}" max="${max}" step="0.5" value="${escapeHtml(String(set))}" data-scene-setpoint ${on ? '' : 'disabled'} aria-label="Heating setpoint">°</label>
    </div>`;
    }
    const adaptive = on && homeSceneCanAdaptive(d) && Boolean(st.adaptive);
    const bright = d.dimmable
        ? `<input type="range" min="0" max="100" value="${Number(st.brightness ?? 100)}" data-scene-bright ${on ? '' : 'disabled'}>`
        : '';
    const color = adaptive
        ? ''
        : homeColorInputsHtml(
            d,
            on,
            st.hex,
            st.kelvin,
            'data-scene-color',
            'data-scene-kelvin'
        );
    const timeOfDay = homeSceneCanAdaptive(d)
        ? `<label class="home-scene-on" title="Warm at night, cooler in the day"><input type="checkbox" data-scene-adaptive ${adaptive ? 'checked' : ''} ${on ? '' : 'disabled'}> Time of day</label>`
        : '';
    return `<div class="home-scene-member is-in${on ? ' is-on' : ''}${adaptive ? ' is-adaptive' : ''}" data-scene-member="${escapeHtml(d.id)}">
        ${pick}
        <label class="home-scene-on"><input type="checkbox" data-scene-on ${on ? 'checked' : ''}> On</label>
        ${bright}
        ${color}
        ${timeOfDay}
    </div>`;
}

function homeWeatherSvg(icon) {
    const stroke = 'currentColor';
    const common = `fill="none" stroke="${stroke}" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"`;
    switch (icon) {
        case 'clear':
            return `<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4" ${common}/><path d="M12 2v2.2M12 19.8V22M4.2 12H2M22 12h-2.2M5.6 5.6l1.6 1.6M16.8 16.8l1.6 1.6M5.6 18.4l1.6-1.6M16.8 7.2l1.6-1.6" ${common}/></svg>`;
        case 'clear_night':
            return `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 14.5A7.5 7.5 0 0 1 9.5 6 6.5 6.5 0 1 0 18 14.5z" ${common}/></svg>`;
        case 'mainly_clear':
            return `<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10" cy="10" r="3.2" ${common}/><path d="M10 3.5v1.6M10 15v1.5M4.8 10H3.2M16.8 10h-1.6M5.9 5.9l1.1 1.1M13 13l1.1 1.1M5.9 14.1l1.1-1.1M13 7l1.1-1.1" ${common}/><path d="M9 17.5a4 4 0 0 0 .2 8h8.3a3.2 3.2 0 0 0 .3-6.4 4.6 4.6 0 0 0-7.3-1.8" ${common}/></svg>`;
        case 'partly_cloudy':
            return `<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9.5" cy="9" r="3" ${common}/><path d="M9.5 3.8v1.4M9.5 13v1.3M4.8 9H3.4M15.6 9h-1.4M5.9 5.4l1 1M12.1 11.6l1 1M5.9 12.6l1-1M12.1 6.4l1-1" ${common}/><path d="M8.5 17a3.8 3.8 0 0 0 .2 7.5h8a3 3 0 0 0 .3-6 4.3 4.3 0 0 0-6.8-1.7" ${common}/></svg>`;
        case 'cloudy':
            return `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7.5 17.5a4 4 0 0 1 .3-8 5.2 5.2 0 0 1 9.8 1.6 3.5 3.5 0 0 1 .4 6.9H7.8" ${common}/></svg>`;
        case 'fog':
            return `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 9h14M4 12.5h16M6 16h12" ${common}/></svg>`;
        case 'drizzle':
            return `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7.5 14a4 4 0 0 1 .3-8 5.2 5.2 0 0 1 9.8 1.6 3.5 3.5 0 0 1 .4 6.4H7.8" ${common}/><path d="M9 17.5v2M12 18v2.5M15 17.5v2" ${common}/></svg>`;
        case 'rain':
            return `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7.5 13.5a4 4 0 0 1 .3-8 5.2 5.2 0 0 1 9.8 1.6 3.5 3.5 0 0 1 .4 6.4H7.8" ${common}/><path d="M8.5 17l-1 3M12 16.5l-1 3.5M15.5 17l-1 3" ${common}/></svg>`;
        case 'snow':
            return `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7.5 13.5a4 4 0 0 1 .3-8 5.2 5.2 0 0 1 9.8 1.6 3.5 3.5 0 0 1 .4 6.4H7.8" ${common}/><path d="M9 17.2l.8.8-.8.8M12 16.5l.9.9-.9.9M15 17.2l.8.8-.8.8" ${common}/></svg>`;
        case 'thunder':
            return `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7.5 13a4 4 0 0 1 .3-8 5.2 5.2 0 0 1 9.8 1.6 3.5 3.5 0 0 1 .4 6.4H7.8" ${common}/><path d="M12.2 14.2l-2.2 4.2h2.4L11 21.5" ${common}/></svg>`;
        default:
            return `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7.5 17.5a4 4 0 0 1 .3-8 5.2 5.2 0 0 1 9.8 1.6 3.5 3.5 0 0 1 .4 6.9H7.8" ${common}/></svg>`;
    }
}

function renderPanelWeather(weather) {
    const el = document.getElementById('panel-weather');
    if (!el) return;
    const w = weather;
    if (!w || !w.ok || !w.icon) {
        el.classList.add('hidden');
        el.hidden = true;
        el.innerHTML = '';
        el.removeAttribute('title');
        el.removeAttribute('aria-label');
        return;
    }
    const temp = (typeof w.temp_c === 'number' && Number.isFinite(w.temp_c))
        ? `${Math.round(w.temp_c)}°`
        : '';
    const label = String(w.label || '').trim();
    el.innerHTML = `${homeWeatherSvg(w.icon)}${temp ? `<span class="home-weather-temp">${escapeHtml(temp)}</span>` : ''}`;
    el.classList.remove('hidden');
    el.hidden = false;
    if (label) {
        el.title = temp ? `${label} · ${temp}C` : label;
        el.setAttribute('aria-label', temp ? `${label}, ${temp}C` : label);
    } else {
        el.removeAttribute('title');
        el.removeAttribute('aria-label');
    }
}

function renderHomeDashboard(data, opts = {}) {
    applyHomeSetupUi(data);
    applyHomeManageUi();
    if (data?.weather) renderPanelWeather(data.weather);
    if (data.restored_home && !renderHomeDashboard._restoredToast) {
        renderHomeDashboard._restoredToast = true;
        showToast('Restored rooms and scenes from a backup on this Pi', 'success');
    }
    const naming = opts.replace
        ? null
        : document.activeElement?.closest?.('[data-home-name], [data-home-room-name], [data-home-group-name], [data-home-room-assign], [data-home-group-assign], [data-home-group-new], [data-home-color], [data-home-kelvin], [data-home-setpoint]');
    if (homeDrag) return;
    const card = document.getElementById('home-card');
    const devices = data.devices || [];
    card?.classList.toggle('home-card--empty', devices.length === 0 && !(data.fabric?.unreadable_files || []).length);
    const status = document.getElementById('home-server-status');
    if (status) {
        const err = data.server?.error;
        const fabric = data.fabric || {};
        const agentVer = Number(data.server?.agent_version || 0);
        const hue = data.server?.hue_bridge;
        const hiddenN = (data.hidden_devices || []).length;
        let line = data.server?.ok
            ? `Matter server: connected · ${devices.length} device${devices.length === 1 ? '' : 's'}`
            : `Matter server: ${err || 'not running'}`;
        if (data.server?.ok && hiddenN > 0) {
            line += ` · ${hiddenN} hidden`;
        }
        if (agentVer > 0) {
            line += ` · agent v${agentVer}`;
        }
        if (hue && hue.present) {
            if (hue.available) {
                line += ' · Hue Bridge ok';
            } else {
                const n = Number(hue.unavailable_count || 0);
                line += n > 0
                    ? ` · Hue Bridge unavailable (${n})`
                    : ' · Hue Bridge unavailable';
                const restartErr = String(hue.last_restart_error || '').trim();
                if (restartErr) {
                    line += ` · ${restartErr.slice(0, 80)}`;
                }
                const watchS = Number(hue.subscribe_watch_s || 0);
                if (watchS > 0) {
                    line += ` · waiting for Hue subscribe (~${Math.max(1, Math.ceil(watchS / 60))}m)`;
                } else if (Number(hue.reload_cooldown_s || 0) > 0 && !restartErr) {
                    const mins = Math.max(1, Math.ceil(Number(hue.reload_cooldown_s) / 60));
                    line += ` · Matter reconnect cooldown ${mins}m`;
                }
            }
        }
        if (devices.length === 0) {
            const files = fabric.storage_files || [];
            const unread = fabric.unreadable_files || [];
            line += ` · disk ${files.length} file${files.length === 1 ? '' : 's'}`;
            if (unread.length) line += `, ${unread.length} unreadable`;
            if (fabric.storage_nodes) line += `, ${fabric.storage_nodes} node${fabric.storage_nodes === 1 ? '' : 's'}`;
            if (fabric.source) line += ` (${fabric.source})`;
        }
        status.textContent = line;
    }
    const hint = document.getElementById('home-setup-status');
    if (hint && data.fabric?.hint && devices.length === 0) {
        hint.textContent = data.fabric.hint;
        hint.classList.remove('hidden');
    }
    const grid = document.getElementById('home-devices');
    if (grid && !naming) {
        const devices = data.devices || [];
        if (!devices.length && !(data.rooms || []).length) {
            grid.innerHTML = homeManageOpen
                ? '<p class="hint">No Matter devices yet. Add the Hue Bridge or another pairing code above. UniFi devices appear after you tick Show on Home in Settings → UniFi.</p>'
                : '<p class="hint">No devices yet. Tap ⚙️ to pair, restore a backup, or set up the Matter server. UniFi devices appear after you tick Show on Home in Settings → UniFi.</p>';
        } else {
            const rooms = data.rooms || [];
            const byRoom = new Map(rooms.map((r) => [r.id, []]));
            const ungrouped = [];
            const tvs = [];
            devices.forEach((d) => {
                // Buttons stay off Home. Remotes the user Unhid are in devices — show them.
                if (d.kind === 'button') return;
                if (d.kind === 'tv') {
                    tvs.push(d);
                    return;
                }
                if (d.room_id && byRoom.has(d.room_id)) byRoom.get(d.room_id).push(d);
                else ungrouped.push(d);
            });
            let html = '';
            rooms.forEach((room) => {
                const list = byRoom.get(room.id) || [];
                if (!list.length && !homeManageOpen) return;
                const expanded = homeExpandedRooms.has(room.id);
                const groups = room.groups || [];
                html += homeRoomHeadingHtml(room, list);
                html += `<div class="home-room-devices"${expanded ? '' : ' hidden'}>`;
                groups.forEach((group) => {
                    const members = list.filter((d) => d.group_id === group.id);
                    if (!members.length && !homeManageOpen) return;
                    const groupOpen = homeExpandedGroups.has(group.id);
                    html += homeGroupHeadingHtml(group, members);
                    html += `<div class="home-group-devices"${groupOpen ? '' : ' hidden'}>`;
                    html += members.length
                        ? members.map((d) => homeDeviceCardHtml(d, false, rooms)).join('')
                        : (homeManageOpen ? '<p class="hint home-room-empty">No devices in this group yet. Pick it from a light’s group menu.</p>' : '');
                    html += '</div></div>';
                });
                const loose = list.filter((d) => !d.group_id || !groups.some((g) => g.id === d.group_id));
                html += loose.length
                    ? loose.map((d) => homeDeviceCardHtml(d, false, rooms)).join('')
                    : ((!groups.length && homeManageOpen) ? '<p class="hint home-room-empty">No devices in this room yet. Pick it from a light’s room menu.</p>' : '');
                html += homeGroupAddHtml(room.id);
                html += '</div></div>';
            });
            if (tvs.length) {
                html += '<div class="home-node-heading"><h3 class="home-node-title">TV</h3></div>';
                html += tvs.map((d) => homeDeviceCardHtml(d, false, rooms)).join('');
            }
            if (ungrouped.length) {
                if (html || homeManageOpen) {
                    const hideAll = homeManageOpen
                        ? `<button type="button" class="btn btn-secondary btn-compact" data-home-hide-ungrouped title="Hide every device that is not in a room">Hide all</button>`
                        : '';
                    html += `<div class="home-node-heading"><h3 class="home-node-title">Ungrouped</h3>${hideAll}</div>`;
                }
                html += homeNodeGroupsHtml(ungrouped);
            }
            grid.innerHTML = html || '<p class="hint">No Matter devices yet. Add the Hue Bridge or another pairing code above.</p>';
        }
    }
    const hiddenWrap = document.getElementById('home-hidden-wrap');
    const hiddenGrid = document.getElementById('home-hidden-devices');
    const hiddenDevices = data.hidden_devices || [];
    if (hiddenWrap && hiddenGrid && !naming) {
        hiddenWrap.classList.toggle('hidden', hiddenDevices.length === 0);
        hiddenGrid.innerHTML = hiddenDevices.map((d) => homeDeviceCardHtml(d, true)).join('');
    }
    const scenesEl = document.getElementById('home-scenes');
    const scenesBlock = document.getElementById('home-scenes-block');
    const scenes = data.scenes || [];
    if (scenesBlock) {
        scenesBlock.hidden = !homeManageOpen && scenes.length === 0;
    }
    if (scenesEl) {
        if (!homeManageOpen) {
            scenesEl.innerHTML = scenes.map((s) => (
                `<button type="button" class="btn${s.on ? '' : ' btn-secondary'}" data-home-scene="${escapeHtml(s.id)}">${escapeHtml(s.name)}</button>`
            )).join('');
        } else {
            scenesEl.innerHTML = scenes.map((s) => (
                `<article class="home-scene-card${s.on ? ' is-on' : ''}" data-home-scene-card="${escapeHtml(s.id)}">
                    ${homeReorderHandleHtml()}
                    <button type="button" class="home-scene-edit" data-home-scene-edit="${escapeHtml(s.id)}" title="Edit scene">
                        <strong>${escapeHtml(s.name)}</strong>
                        <span class="hint">${Number(s.count || (s.actions || []).length)} light${Number(s.count || (s.actions || []).length) === 1 ? '' : 's'}${s.on ? ' · on' : ''}</span>
                    </button>
                    <button type="button" class="btn btn-compact" data-home-scene="${escapeHtml(s.id)}">${s.on ? 'Off' : 'Run'}</button>
                    <button type="button" class="btn btn-secondary btn-compact" data-home-scene-del="${escapeHtml(s.id)}" title="Delete">×</button>
                </article>`
            )).join('') || '<p class="hint">No panel scenes yet. Tick lights below or use lights that are on, then save.</p>';
        }
    }
    const sceneEditorBusy = Boolean(document.activeElement?.closest?.('#home-scene-editor'));
    if (homeManageOpen && !sceneEditorBusy) {
        renderHomeSceneEditor();
    }
    renderHomePaperAssign(data);
    renderHomeDoorsTile(data);
    bindUnifiStillMemory();
    ensureUnifiStillRefresh();
}

async function saveHomeDeviceName(input) {
    const id = input.getAttribute('data-home-name') || '';
    if (!id || input.dataset.homeNameSaving === '1') return;
    const name = String(input.value || '').trim();
    const current = [...(homeDash.devices || []), ...(homeDash.hidden_devices || [])]
        .find((d) => d.id === id);
    if (current && String(current.name || '') === name) return;
    input.dataset.homeNameSaving = '1';
    return enqueueHomeMetaSave(async () => {
        try {
            const data = await homeApi({ action: 'rename', id, name });
            if (!data.ok) throw new Error(data.error || 'Could not rename');
            const next = name || String(current?.default_name || name);
            if (current) current.name = next;
            if (!name && current?.default_name) input.value = current.default_name;
            showToast('Name saved', 'success');
        } catch (err) {
            showToast(err.message || 'Could not rename', 'error');
            if (current) input.value = current.name || '';
        } finally {
            delete input.dataset.homeNameSaving;
        }
    });
}

async function saveHomeRoomName(input) {
    const id = input.getAttribute('data-home-room-name') || '';
    if (!id || input.dataset.homeNameSaving === '1') return;
    const name = String(input.value || '').trim();
    const current = (homeDash.rooms || []).find((r) => r.id === id);
    if (current && String(current.name || '') === name) return;
    input.dataset.homeNameSaving = '1';
    return enqueueHomeMetaSave(async () => {
        try {
            const data = await homeApi({ action: 'room_save', id, name });
            if (!data.ok) throw new Error(data.error || 'Could not rename room');
            if (current && data.room?.name) current.name = data.room.name;
            showToast('Room name saved', 'success');
        } catch (err) {
            showToast(err.message || 'Could not rename room', 'error');
            if (current) input.value = current.name || '';
        } finally {
            delete input.dataset.homeNameSaving;
        }
    });
}

async function saveHomeGroupName(input) {
    const id = input.getAttribute('data-home-group-name') || '';
    if (!id || input.dataset.homeNameSaving === '1') return;
    const name = String(input.value || '').trim();
    const current = (homeDash.rooms || []).flatMap((r) => r.groups || []).find((g) => g.id === id);
    if (current && String(current.name || '') === name) return;
    input.dataset.homeNameSaving = '1';
    return enqueueHomeMetaSave(async () => {
        try {
            const data = await homeApi({ action: 'group_save', id, name });
            if (!data.ok) throw new Error(data.error || 'Could not rename group');
            if (current && data.group?.name) current.name = data.group.name;
            showToast('Group name saved', 'success');
        } catch (err) {
            showToast(err.message || 'Could not rename group', 'error');
            if (current) input.value = current.name || '';
        } finally {
            delete input.dataset.homeNameSaving;
        }
    });
}

function homeCommandErrorMessage(err, fallback, heater = false) {
    const msg = String(err?.message || '');
    if (isTimeoutError(err) || (heater && /not running/i.test(msg))) {
        return heater
            ? 'Heater is still changing — try again in a moment'
            : 'That command timed out. Try again.';
    }
    if (isAbortError(err)) {
        return heater
            ? 'Heater is still changing — try again in a moment'
            : 'The panel is busy — try again';
    }
    return err?.message || fallback;
}

/**
 * After a soft command failure, prefer live On/Off over blind revert — the
 * device often already moved while the HTTP wait timed out.
 */
async function reconcileHomeDeviceOn(id, expectedOn) {
    rememberHomeSticky(id, expectedOn);
    try {
        await loadHomeDashboard({ patch: true, force: true });
    } catch (_) {
        /* keep expected */
    }
    const live = homeDeviceRecord(id);
    if (live && typeof live.on === 'boolean') {
        setHomeDeviceOn(id, live.on);
        return Boolean(live.on);
    }
    setHomeDeviceOn(id, expectedOn);
    return Boolean(expectedOn);
}

function homeMetaErrorMessage(err, fallback) {
    if (isAbortError(err)) return 'Home was busy — try that again';
    return err?.message || fallback;
}

function patchHomeDashDevice(id, fields) {
    const apply = (list) => {
        if (!Array.isArray(list)) return;
        list.forEach((row) => {
            if (row && row.id === id) Object.assign(row, fields);
        });
    };
    apply(homeDash?.devices);
    apply(homeDash?.hidden_devices);
}

function applyHomeDeviceRoom(id, roomId) {
    const room = (homeDash?.rooms || []).find((r) => r.id === roomId);
    patchHomeDashDevice(id, {
        room_id: roomId || '',
        room: room?.name || '',
        group_id: '',
    });
    refreshHomeRoomCounts();
}

function refreshHomeRoomCounts() {
    const rooms = homeDash?.rooms || [];
    const devices = [...(homeDash.devices || []), ...(homeDash.hidden_devices || [])];
    rooms.forEach((room) => {
        const members = devices.filter((d) => d.room_id === room.id);
        room.count = members.length;
        room.switchable = homeMembersHaveLight(members);
        room.dimmable = homeMembersDimmable(members);
        room.on = members.some((d) => d.on && homeIsLight(d));
        room.has_active = homeHeadingHasActive(members, room.on);
        (room.groups || []).forEach((group) => {
            const gm = members.filter((d) => d.group_id === group.id);
            group.count = gm.length;
            group.switchable = homeMembersHaveLight(gm);
            group.dimmable = homeMembersDimmable(gm);
            group.on = gm.some((d) => d.on && homeIsLight(d));
            group.has_active = homeHeadingHasActive(gm, group.on);
        });
    });
}

async function saveHomeAssignment(payload, id, prevRoom, prevGroup, fallback) {
    return enqueueHomeMetaSave(async () => {
        try {
            const data = await homeApi(payload);
            if (!data.ok) throw new Error(data.error || fallback);
            return true;
        } catch (err) {
            let failed = err;
            if (isAbortError(err)) {
                try {
                    const data = await homeApi(payload);
                    if (!data.ok) throw new Error(data.error || fallback);
                    return true;
                } catch (retryErr) {
                    failed = retryErr;
                }
            }
            applyHomeDeviceRoom(id, prevRoom);
            applyHomeDeviceGroup(id, prevGroup);
            renderHomeDashboard(homeDash, { replace: true });
            showToast(homeMetaErrorMessage(failed, fallback), 'error');
            return false;
        }
    });
}

function applyHomeDeviceGroup(id, groupId) {
    let roomId = '';
    let roomName = '';
    (homeDash?.rooms || []).forEach((room) => {
        (room.groups || []).forEach((group) => {
            if (group.id === groupId) {
                roomId = room.id;
                roomName = room.name;
            }
        });
    });
    const fields = { group_id: groupId || '' };
    if (groupId) {
        fields.room_id = roomId;
        fields.room = roomName;
    }
    patchHomeDashDevice(id, fields);
    refreshHomeRoomCounts();
}

async function homeVacuumToggleArea(id, which) {
    const device = homeDeviceRecord(id);
    if (!device) return;
    const areas = Array.isArray(device.areas) ? device.areas : [];
    const allIds = areas.map((area) => Number(area.id)).filter((n) => Number.isFinite(n));
    let selected = (device.selected_areas || []).map((n) => Number(n)).filter((n) => allIds.includes(n));
    if (which === 'all') {
        selected = allIds.slice();
    } else {
        const room = Number(which);
        const allOn = selected.length === 0 || allIds.every((aid) => selected.includes(aid));
        if (allOn) {
            selected = [room];
        } else if (selected.includes(room)) {
            selected = selected.filter((aid) => aid !== room);
            if (!selected.length) selected = allIds.slice();
        } else {
            selected = [...selected, room];
        }
    }
    device.selected_areas = selected;
    const card = document.querySelector(`[data-home-id="${CSS.escape(id)}"]`);
    if (!card) return;
    const allOn = selected.length === 0 || allIds.every((aid) => selected.includes(aid));
    card.querySelectorAll('[data-home-vac-area]').forEach((el) => {
        const key = el.getAttribute('data-home-vac-area');
        const on = key === 'all' ? allOn : selected.includes(Number(key));
        el.classList.toggle('is-on', on);
    });
    // Preference only — Matter SelectAreas runs on Start (empty / ids cascade).
    // Sending SelectAreas on every chip tap left K11+ Idle after "All rooms".
}

async function sendHomeVacuumCommand(id, command, button) {
    const device = homeDeviceRecord(id);
    if (!device) return;
    const cmd = command === 'resume' ? 'resume' : command;
    const payload = {
        action: 'command',
        id,
        command: cmd,
        kind: 'vacuum',
    };
    const areas = Array.isArray(device.areas) ? device.areas : [];
    const selected = (device.selected_areas || []).map((n) => Number(n));
    const allIds = areas.map((area) => Number(area.id));
    const allOn = !selected.length || allIds.every((aid) => selected.includes(aid));
    if (cmd === 'select_areas' || cmd === 'rooms' || cmd === 'start' || cmd === 'on') {
        payload.areas = (!areas.length || allOn) ? 'all' : selected;
    }
    if (cmd === 'mop' || cmd === 'vacuum' || cmd === 'vacuum_mop') {
        payload.clean_mode = cmd === 'vacuum_mop' ? 'vacuum_mop' : cmd;
    }
    if ((cmd === 'start' || cmd === 'on') && device.vacuum_clean) {
        payload.clean_mode = device.vacuum_clean;
    }
    if (button) button.disabled = true;
    try {
        const data = await homeApi(payload, 60000);
        if (!data.ok) throw new Error(data.error || 'Failed');
        if (typeof data.on === 'boolean') setHomeDeviceOn(id, data.on);
        if (data.vacuum_status && device) device.vacuum_status = data.vacuum_status;
        if (data.vacuum_clean && device) device.vacuum_clean = data.vacuum_clean;
        if (data.vacuum_battery != null && device) device.vacuum_battery = data.vacuum_battery;
        const statusEl = document.querySelector(`[data-home-id="${CSS.escape(id)}"] [data-home-vac-status]`);
        if (statusEl && device) statusEl.textContent = homeVacuumStatusText(device);
        const toast = cmd === 'dock'
            ? 'Returning to dock'
            : (cmd === 'pause' ? 'Paused' : (cmd === 'select_areas' || cmd === 'rooms' || cmd === 'mop' || cmd === 'vacuum' || cmd === 'vacuum_mop' ? '' : 'Vacuum started'));
        if (toast) showToast(toast, 'success');
        await loadHomeDashboard({ patch: true });
    } catch (err) {
        if (cmd !== 'select_areas' && cmd !== 'rooms') {
            showToast(homeCommandErrorMessage(err, 'Vacuum command failed'), 'error');
        }
    } finally {
        if (button) button.disabled = false;
    }
}

async function sendHomeTvPower(id, button) {
    if (!id) return;
    const turnOn = button?.getAttribute('data-home-tv-on') !== '0';
    const card = document.querySelector(`[data-home-id="${CSS.escape(id)}"]`);
    const input = card?.querySelector('[data-home-tv-input]')?.value || '';
    if (button) button.disabled = true;
    try {
        const data = await homeApi({
            action: 'command',
            id,
            command: turnOn ? 'on' : 'off',
            kind: 'tv',
            input: turnOn ? input : '',
        }, 20000);
        if (!data.ok) {
            await loadHomeDashboard({ force: true, replace: true, skipTv: true });
            throw new Error(data.error || 'TV command failed');
        }
        showToast(turnOn ? 'TV on' : 'TV off', 'success');
        await loadHomeDashboard({ force: true, replace: true, skipTv: true });
    } catch (err) {
        showToast(err.message || 'TV command failed', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

async function sendHomeTvPin(id, button) {
    if (!id) return;
    const card = document.querySelector(`[data-home-id="${CSS.escape(id)}"]`);
    const pin = card?.querySelector('[data-home-tv-pin]')?.value.trim() || '';
    if (!pin) {
        showToast('Enter the code shown on the TV', 'error');
        return;
    }
    if (button) button.disabled = true;
    try {
        const data = await homeApi({ action: 'tv_pin', id, pin }, 30000);
        if (!data.ok) throw new Error(data.error || 'The TV did not accept the code');
        showToast('TV code accepted', 'success');
        await loadHomeDashboard({ force: true, replace: true, skipTv: true });
    } catch (err) {
        showToast(err.message || 'The TV did not accept the code', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

async function sendHomeTvInput(id, input, select) {
    if (!id || !input) return;
    if (select) select.disabled = true;
    try {
        const data = await homeApi({
            action: 'command',
            id,
            command: 'on',
            kind: 'tv',
            input,
        }, 20000);
        if (!data.ok) {
            await loadHomeDashboard({ force: true, replace: true, skipTv: true });
            throw new Error(data.error || 'Could not change input');
        }
        showToast('TV input', 'success');
        await loadHomeDashboard({ force: true, replace: true, skipTv: true });
    } catch (err) {
        showToast(err.message || 'Could not change input', 'error');
    } finally {
        if (select) select.disabled = false;
    }
}

async function sendHomeDeviceToggle(id, button, forceOn) {
    const card = document.querySelector(`[data-home-id="${CSS.escape(id)}"]`);
    const device = homeDeviceRecord(id);
    if (device?.available === false) {
        showToast('That light is not available yet', 'error');
        return;
    }
    if (!homeDeviceCanToggle(device || { id })) return;
    const currentlyOn = card?.classList.contains('is-on') || Boolean(device?.on);
    // Queued motor-mode Off: tap cancels (keeps On) instead of toggling Off again.
    if (device?.motor_pending_off && typeof forceOn !== 'boolean') {
        forceOn = true;
    }
    const nextOn = typeof forceOn === 'boolean' ? forceOn : !currentlyOn;
    const heater = device?.kind === 'heater';
    if (!heater) {
        setHomeDeviceOn(id, nextOn);
    }
    if (button) button.disabled = true;
    return enqueueHomeMatterCommand(async () => {
        try {
            const data = await homeApi({
                action: 'command',
                id,
                command: nextOn ? 'on' : 'off',
                kind: device?.kind || '',
                ...(heater && nextOn
                    ? {
                        mode: 'heat',
                        ...(device?.heating_setpoint != null
                            ? { celsius: Number(device.heating_setpoint) }
                            : {}),
                    }
                    : {}),
            }, heater ? HOME_HEATER_TIMEOUT_MS : 25000);
            if (!data.ok) throw new Error(data.error || 'Failed');
            if (device) device.motor_pending_off = Boolean(data.motor_pending_off);
            if (typeof data.on === 'boolean') setHomeDeviceOn(id, data.on);
            else if (!heater) setHomeDeviceOn(id, nextOn);
            const onNow = typeof data.on === 'boolean' ? data.on : nextOn;
            if (device && (device.kind === 'plug' || device.kind === 'relay')) {
                const sec = Number(device.auto_off_sec) || 0;
                device.auto_off_at = onNow && sec > 0 ? Math.floor(Date.now() / 1000) + sec : 0;
                device.on = onNow;
            }
            if (data.motor_pending_off) {
                showToast('Off queued until load drops', 'success');
                renderHomeDashboard(homeDash);
            } else if (device?.kind === 'plug' || device?.kind === 'relay') {
                renderHomeDashboard(homeDash);
            }
        } catch (err) {
            if (!heater && isHomeCommandSoftFailure(err)) {
                const onNow = await reconcileHomeDeviceOn(id, nextOn);
                if (onNow !== nextOn) {
                    showToast(homeCommandErrorMessage(err, 'Home command failed', heater), 'error');
                }
                // Live matches the tap — device got it; skip the false failure toast.
            } else {
                if (!heater) setHomeDeviceOn(id, currentlyOn);
                showToast(homeCommandErrorMessage(err, 'Home command failed', heater), 'error');
            }
        } finally {
            if (button) button.disabled = false;
        }
    });
}

function queueHomeHeaterSetpoint(id, celsius, input) {
    const prev = homeHeaterSetpointTimers.get(id);
    if (prev) clearTimeout(prev);
    homeHeaterSetpointTimers.set(id, setTimeout(() => {
        homeHeaterSetpointTimers.delete(id);
        sendHomeHeaterSetpoint(id, celsius, input);
    }, HOME_HEATER_DEBOUNCE_MS));
}

async function sendHomeHeaterSetpoint(id, celsius, input) {
    if (homeHeaterBusy.has(id)) {
        homeHeaterPending.set(id, { celsius, input });
        return;
    }
    const device = homeDeviceRecord(id);
    const previous = device?.heating_setpoint;
    const currentlyOn = Boolean(device?.on);
    if (device) device.heating_setpoint = celsius;
    homeHeaterBusy.add(id);
    if (input) input.disabled = true;
    try {
        const data = await homeApi({
            action: 'command',
            id,
            command: 'setpoint',
            celsius,
            kind: device?.kind || 'heater',
            mode: 'heat',
        }, HOME_HEATER_TIMEOUT_MS);
        if (!data.ok) throw new Error(data.error || 'Failed');
        if (data.heating_setpoint != null && device) device.heating_setpoint = data.heating_setpoint;
        if (typeof data.on === 'boolean') setHomeDeviceOn(id, data.on);
        if (input && data.heating_setpoint != null) input.value = String(data.heating_setpoint);
    } catch (err) {
        if (device) device.heating_setpoint = previous;
        if (input && previous != null) input.value = String(previous);
        setHomeDeviceOn(id, currentlyOn);
        showToast(homeCommandErrorMessage(err, 'Could not set temperature', true), 'error');
    } finally {
        homeHeaterBusy.delete(id);
        if (input) input.disabled = false;
        const pending = homeHeaterPending.get(id);
        if (pending) {
            homeHeaterPending.delete(id);
            sendHomeHeaterSetpoint(id, pending.celsius, pending.input);
        }
    }
}

function homeBackupStamp() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}${m}${d}`;
}

function homeBackupCountsLabel(summary) {
    const rooms = Number(summary?.rooms || 0);
    const scenes = Number(summary?.scenes || 0);
    const automations = Number(summary?.automations || 0);
    const roomsLabel = rooms === 1 ? '1 room' : `${rooms} rooms`;
    const scenesLabel = scenes === 1 ? '1 scene' : `${scenes} scenes`;
    const autoLabel = automations === 1 ? '1 automation' : `${automations} automations`;
    return `${roomsLabel}, ${scenesLabel}, ${autoLabel}`;
}

function peekHomeBackup(parsed) {
    if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return null;
    let data = parsed;
    for (let i = 0; i < 3; i += 1) {
        if (data.kind === 'yarbo-home-backup') break;
        if (data.backup && typeof data.backup === 'object' && !Array.isArray(data.backup)) {
            data = data.backup;
            continue;
        }
        break;
    }
    const nestedHome = data.home && typeof data.home === 'object' && !Array.isArray(data.home) ? data.home : null;
    const looksHome = Boolean(nestedHome || data.room_defs || data.scenes || data.names || data.rooms);
    const looksAuto = data.automations !== undefined;
    if (data.kind !== 'yarbo-home-backup' && !looksHome && !looksAuto) return null;
    const home = nestedHome || (looksHome ? data : {});
    const autoBlock = data.automations;
    const rules = Array.isArray(autoBlock)
        ? autoBlock
        : (autoBlock && typeof autoBlock === 'object' && Array.isArray(autoBlock.automations) ? autoBlock.automations : []);
    return {
        rooms: Array.isArray(home.room_defs) ? home.room_defs.length : 0,
        scenes: Array.isArray(home.scenes) ? home.scenes.length : 0,
        automations: rules.length,
    };
}

async function downloadHomeBackup() {
    const btn = document.getElementById('home-backup-download');
    if (btn) btn.disabled = true;
    try {
        const data = await homeApi({ action: 'backup_export' });
        if (!data.ok || !data.backup) throw new Error(data.error || 'Could not make a backup');
        const blob = new Blob([JSON.stringify(data.backup, null, 2)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `yarbo-home-${homeBackupStamp()}.json`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
        showToast(`Saved backup (${homeBackupCountsLabel(data.summary)})`, 'success');
    } catch (err) {
        showToast(err.message || 'Could not download backup', 'error');
    } finally {
        if (btn) btn.disabled = false;
    }
}

let homeBackupRestoreStableOnly = false;

async function restoreHomeBackupFromInput(event) {
    const input = event.currentTarget;
    const file = input?.files?.[0];
    const stableOnly = homeBackupRestoreStableOnly;
    homeBackupRestoreStableOnly = false;
    if (input) input.value = '';
    if (!file) return;
    let parsed;
    try {
        parsed = JSON.parse(await file.text());
    } catch {
        showToast('That file is not valid JSON', 'error');
        return;
    }
    const peek = peekHomeBackup(parsed);
    if (!peek) {
        showToast('That file is not a Home backup', 'error');
        return;
    }
    const modeLine = stableOnly
        ? 'Stable IDs only: UniFi doors/sensors/cameras/relays (and non-Matter ids). Skips Hue/IKEA Matter node:endpoint rows so they do not become Unavailable ghosts. Rooms stay; Matter scenes/automations that only drove lights are dropped.'
        : 'Everything in the file (including Matter device ids). After a blank SD those Matter ids usually will not match re-paired devices.';
    if (!window.confirm(`Replace names, rooms, scenes, HOUSE buttons, and automations on this Pi with this file?\n\n${homeBackupCountsLabel(peek)}.\n\n${modeLine}\n\nMatter pairing is not changed.`)) {
        return;
    }
    const btn = document.getElementById(stableOnly ? 'home-backup-restore-stable' : 'home-backup-restore');
    const other = document.getElementById(stableOnly ? 'home-backup-restore' : 'home-backup-restore-stable');
    if (btn) btn.disabled = true;
    if (other) other.disabled = true;
    try {
        const data = await homeApi({
            action: 'backup_import',
            backup: parsed,
            stable_ids_only: stableOnly,
        }, 60000);
        if (!data.ok) throw new Error(data.error || 'Could not restore');
        homeManageOpen = true;
        const prefix = data.stable_ids_only ? 'Restored stable IDs' : 'Restored';
        showToast(`${prefix} (${homeBackupCountsLabel(data.summary)})`, 'success');
        await loadHomeDashboard({ replace: true, force: true });
    } catch (err) {
        showToast(err.message || 'Could not restore backup', 'error');
    } finally {
        if (btn) btn.disabled = false;
        if (other) other.disabled = false;
    }
}

async function homeUnifiDoorClick(event) {
    const unifiBtn = event.target.closest('[data-home-unifi-unlock], [data-home-unifi-cmd]');
    if (!unifiBtn) return false;
    const card = unifiBtn.closest('[data-home-id]');
    const id = card?.getAttribute('data-home-id') || '';
    const cmd = unifiBtn.getAttribute('data-home-unifi-cmd') || 'unlock';
    unifiBtn.disabled = true;
    try {
        const data = await homeApi({
            action: 'command',
            id,
            command: (cmd === 'lock' ? 'unlock' : cmd),
            control_cmd: (cmd === 'unlock' || cmd === 'lock') ? '' : cmd,
        });
        if (!data.ok) throw new Error(data.error || 'Failed');
        showToast(unifiDoorCommandToast(cmd), 'success');
        await loadHomeDashboard();
    } catch (err) {
        showToast(err.message || 'UniFi command failed', 'error');
    } finally {
        unifiBtn.disabled = false;
    }
    return true;
}

function bindHomeDashboard() {
    bindHomeReorder();
    document.getElementById('home-doors-card')?.addEventListener('click', async (event) => {
        if (event.target.closest('.home-drag-handle')) return;
        const moveBtn = event.target.closest('[data-home-move]');
        if (moveBtn) {
            const item = homeReorderItemFromHandle(moveBtn);
            if (!item) return;
            const dir = Number(moveBtn.getAttribute('data-home-move') || 0);
            const siblings = homeReorderSiblings(item);
            const index = siblings.indexOf(item);
            const next = index + dir;
            if (index < 0 || next < 0 || next >= siblings.length) return;
            if (dir < 0) siblings[next].before(item);
            else siblings[next].after(item);
            try {
                await homeCommitItemOrder(item);
                showToast('Order saved', 'success');
            } catch (err) {
                showToast(err.message || 'Could not save order', 'error');
                await loadHomeDashboard();
            }
            return;
        }
        const sectionExpand = event.target.closest('[data-home-door-expand]');
        if (sectionExpand) {
            toggleHomeDoorSection(sectionExpand.getAttribute('data-home-door-expand') || '');
            return;
        }
        const historyBtn = event.target.closest('[data-sensor-history]');
        if (historyBtn) {
            event.preventDefault();
            await openSensorHistoryModal(
                historyBtn.getAttribute('data-sensor-history') || '',
                historyBtn.getAttribute('data-sensor-history-name') || ''
            );
            return;
        }
        await homeUnifiDoorClick(event);
    });
    document.getElementById('home-doors-tile')?.addEventListener('change', (event) => {
        saveHomeDoorsTile(Boolean(event.currentTarget?.checked));
    });
    document.getElementById('home-doors-tile-sensors')?.addEventListener('change', (event) => {
        saveHomeDoorsTileSensors(Boolean(event.currentTarget?.checked));
    });
    document.getElementById('home-doors-overview-picks')?.addEventListener('change', (event) => {
        const box = event.target.closest?.('[data-door-overview]');
        if (!box) return;
        saveDoorOverview(box.getAttribute('data-door-overview') || '', box.checked);
    });
    els.settingsUnifiDoorsTile?.addEventListener('change', (event) => {
        saveHomeDoorsTile(Boolean(event.currentTarget?.checked));
    });
    els.settingsUnifiDoorsTileSensors?.addEventListener('change', (event) => {
        saveHomeDoorsTileSensors(Boolean(event.currentTarget?.checked));
    });
    document.getElementById('home-manage-toggle')?.addEventListener('click', async () => {
        homeManageOpen = !homeManageOpen;
        if (homeManageOpen) abortPanelGets();
        applyHomeManageUi();
        if (homeDash) renderHomeDashboard(homeDash);
        if (homeManageOpen) {
            void loadHomeTahomaSettings();
        } else {
            // Wait for in-flight rename/room saves before refreshing from disk.
            await homeMetaSaveChain.catch(() => {});
            loadHomeDashboard({ patch: true });
        }
    });
    document.getElementById('home-card')?.addEventListener('focusout', (event) => {
        const deviceName = event.target.closest?.('[data-home-name]');
        if (deviceName) void saveHomeDeviceName(deviceName);
        const roomName = event.target.closest?.('[data-home-room-name]');
        if (roomName) void saveHomeRoomName(roomName);
        const groupName = event.target.closest?.('[data-home-group-name]');
        if (groupName) void saveHomeGroupName(groupName);
    });
    document.getElementById('home-card')?.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') return;
        const groupNew = event.target.closest?.('[data-home-group-new]');
        if (groupNew) {
            event.preventDefault();
            groupNew.closest('.home-group-add')?.querySelector('[data-home-group-add]')?.click();
            return;
        }
        const input = event.target.closest?.('[data-home-name], [data-home-room-name], [data-home-group-name]');
        if (!input) return;
        event.preventDefault();
        input.blur();
    });
    document.getElementById('home-backup-download')?.addEventListener('click', downloadHomeBackup);
    document.getElementById('home-backup-restore')?.addEventListener('click', () => {
        homeBackupRestoreStableOnly = false;
        document.getElementById('home-backup-file')?.click();
    });
    document.getElementById('home-backup-restore-stable')?.addEventListener('click', () => {
        homeBackupRestoreStableOnly = true;
        document.getElementById('home-backup-file')?.click();
    });
    document.getElementById('home-backup-file')?.addEventListener('change', restoreHomeBackupFromInput);
    document.getElementById('home-room-save')?.addEventListener('click', async () => {
        const input = document.getElementById('home-room-name');
        const name = input?.value.trim() || '';
        const btn = document.getElementById('home-room-save');
        if (btn) btn.disabled = true;
        try {
            const data = await homeApi({ action: 'room_save', name });
            if (!data.ok) throw new Error(data.error || 'Could not add room');
            if (input) input.value = '';
            homeManageOpen = true;
            applyHomeManageUi();
            const room = data.room && data.room.id
                ? { id: String(data.room.id), name: String(data.room.name || name), groups: [] }
                : null;
            if (room) {
                homeExpandedRooms.add(room.id);
                if (!homeDash) homeDash = { devices: [], rooms: [], hidden_devices: [], scenes: [] };
                const rooms = [...(homeDash.rooms || [])];
                if (!rooms.some((r) => r.id === room.id)) {
                    rooms.push(room);
                    homeDash.rooms = rooms;
                }
                renderHomeDashboard(homeDash, { replace: true });
            }
            showToast('Room added', 'success');
            await reloadHomeList();
        } catch (err) {
            showToast(err.message || 'Could not add room', 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    });
    document.getElementById('home-room-name')?.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        document.getElementById('home-room-save')?.click();
    });
    document.getElementById('home-card')?.addEventListener('click', async (event) => {
        if (event.target.closest('.home-drag-handle')) return;
        const moveBtn = event.target.closest('[data-home-move]');
        if (moveBtn) {
            const item = homeReorderItemFromHandle(moveBtn);
            if (!item) return;
            const dir = Number(moveBtn.getAttribute('data-home-move') || 0);
            const siblings = homeReorderSiblings(item);
            const index = siblings.indexOf(item);
            const next = index + dir;
            if (index < 0 || next < 0 || next >= siblings.length) return;
            if (dir < 0) siblings[next].before(item);
            else siblings[next].after(item);
            try {
                await homeCommitItemOrder(item);
                showToast('Order saved', 'success');
            } catch (err) {
                showToast(err.message || 'Could not save order', 'error');
                await loadHomeDashboard();
            }
            return;
        }
        const groupExpand = event.target.closest('[data-home-group-expand]');
        if (groupExpand) {
            const id = groupExpand.getAttribute('data-home-group-expand') || '';
            if (!id) return;
            if (homeExpandedGroups.has(id)) homeExpandedGroups.delete(id);
            else homeExpandedGroups.add(id);
            const wrap = groupExpand.closest('[data-home-group]');
            const open = homeExpandedGroups.has(id);
            wrap?.classList.toggle('is-open', open);
            const devices = wrap?.querySelector(':scope > .home-group-devices');
            if (devices) devices.hidden = !open;
            groupExpand.setAttribute('aria-expanded', open ? 'true' : 'false');
            groupExpand.textContent = open ? '−' : '+';
            groupExpand.title = open ? 'Hide lights in this group' : 'Show lights in this group';
            groupExpand.setAttribute('aria-label', groupExpand.title);
            return;
        }
        const expand = event.target.closest('[data-home-room-expand]');
        if (expand) {
            const id = expand.getAttribute('data-home-room-expand') || '';
            if (!id) return;
            if (homeExpandedRooms.has(id)) homeExpandedRooms.delete(id);
            else homeExpandedRooms.add(id);
            const group = expand.closest('[data-home-room-group]');
            const open = homeExpandedRooms.has(id);
            group?.classList.toggle('is-open', open);
            const devices = group?.querySelector(':scope > .home-room-devices');
            if (devices) devices.hidden = !open;
            expand.setAttribute('aria-expanded', open ? 'true' : 'false');
            expand.textContent = open ? '−' : '+';
            expand.title = open ? 'Hide lights in this room' : 'Show lights in this room';
            expand.setAttribute('aria-label', expand.title);
            return;
        }
        const forget = event.target.closest('[data-home-forget]');
        if (forget) {
            const nodeId = forget.getAttribute('data-home-forget') || '';
            if (!nodeId) return;
            if (!window.confirm('Remove this Matter device from the panel? Lights on a Hue Bridge are all removed together.')) {
                return;
            }
            forget.disabled = true;
            try {
                const data = await homeApi({ action: 'forget', node_id: Number(nodeId) }, 30000);
                if (!data.ok) throw new Error(data.error || 'Could not remove');
                showToast(data.message || 'Removed', 'success');
                await reloadHomeList();
            } catch (err) {
                showToast(err.message || 'Could not remove', 'error');
                forget.disabled = false;
            }
            return;
        }
        const hideUngrouped = event.target.closest('[data-home-hide-ungrouped]');
        if (hideUngrouped) {
            const devices = (homeDash.devices || []).filter((d) => {
                if (!d || d.kind === 'button' || d.kind === 'tv' || homeIsRemoteSwitch(d)) return false;
                const roomId = String(d.room_id || '');
                return !roomId;
            });
            const ids = devices.map((d) => String(d.id || '')).filter(Boolean);
            if (!ids.length) return;
            if (!window.confirm(`Hide ${ids.length} ungrouped device${ids.length === 1 ? '' : 's'}? They stay paired — open Manage → Hidden to show them again.`)) {
                return;
            }
            hideUngrouped.disabled = true;
            try {
                const data = await homeApi({ action: 'hide_many', ids });
                if (!data.ok) throw new Error(data.error || 'Could not hide');
                showToast(data.message || 'Hidden', 'success');
                ids.forEach((id) => applyHomeHiddenLocal(id, true));
                await reloadHomeList();
            } catch (err) {
                showToast(err.message || 'Could not hide', 'error');
                hideUngrouped.disabled = false;
            }
            return;
        }
        const hideNode = event.target.closest('[data-home-hide-node]');
        if (hideNode) {
            const nodeId = String(hideNode.getAttribute('data-home-hide-node') || '');
            if (!nodeId) return;
            const devices = (homeDash.devices || []).filter((d) => {
                if (!d || d.kind === 'button' || d.kind === 'tv' || homeIsRemoteSwitch(d)) return false;
                return String(d.node_id || '') === nodeId;
            });
            const ids = devices.map((d) => String(d.id || '')).filter(Boolean);
            if (!ids.length) return;
            if (!window.confirm(`Hide ${ids.length} device${ids.length === 1 ? '' : 's'} on this node? They stay paired — open Manage → Hidden to show them again.`)) {
                return;
            }
            hideNode.disabled = true;
            try {
                const data = await homeApi({ action: 'hide_many', ids });
                if (!data.ok) throw new Error(data.error || 'Could not hide');
                showToast(data.message || 'Hidden', 'success');
                ids.forEach((id) => applyHomeHiddenLocal(id, true));
                await reloadHomeList();
            } catch (err) {
                showToast(err.message || 'Could not hide', 'error');
                hideNode.disabled = false;
            }
            return;
        }
        const hide = event.target.closest('[data-home-hide]');
        if (hide) {
            const id = hide.getAttribute('data-home-hide') || '';
            hide.disabled = true;
            try {
                const data = await homeApi({ action: 'hide', id });
                if (!data.ok) throw new Error(data.error || 'Could not hide');
                showToast(data.message || 'Hidden', 'success');
                applyHomeHiddenLocal(id, true);
                await reloadHomeList();
            } catch (err) {
                showToast(err.message || 'Could not hide', 'error');
                hide.disabled = false;
            }
            return;
        }
        const unhide = event.target.closest('[data-home-unhide]');
        if (unhide) {
            const id = unhide.getAttribute('data-home-unhide') || '';
            unhide.disabled = true;
            try {
                const data = await homeApi({ action: 'unhide', id });
                if (!data.ok) throw new Error(data.error || 'Could not unhide');
                showToast(data.message || 'Shown again', 'success');
                applyHomeHiddenLocal(id, false);
                await reloadHomeList();
            } catch (err) {
                showToast(err.message || 'Could not unhide', 'error');
                unhide.disabled = false;
            }
            return;
        }
        const removeBtn = event.target.closest('[data-home-remove]');
        if (removeBtn) {
            const id = removeBtn.getAttribute('data-home-remove') || '';
            if (!id) return;
            if (!window.confirm('Remove this from the panel? A Hue Bridge light cannot be unpaired on its own — that hides it. Removing a whole bridge unpairs every light on it.')) {
                return;
            }
            removeBtn.disabled = true;
            try {
                let data = await homeApi({ action: 'remove', id }, 30000);
                if (!data.ok && data.needs_hide) {
                    data = await homeApi({ action: 'hide', id });
                }
                if (!data.ok) throw new Error(data.error || 'Could not remove');
                showToast(data.message || 'Removed', 'success');
                if (data.hidden || data.needs_hide) applyHomeHiddenLocal(id, true);
                await reloadHomeList();
            } catch (err) {
                showToast(err.message || 'Could not remove', 'error');
                removeBtn.disabled = false;
            }
            return;
        }
        const roomDel = event.target.closest('[data-home-room-del]');
        if (roomDel) {
            const id = roomDel.getAttribute('data-home-room-del') || '';
            if (!id) return;
            if (!window.confirm('Delete this room? Lights stay paired; they just become ungrouped.')) {
                return;
            }
            roomDel.disabled = true;
            try {
                const data = await homeApi({ action: 'room_delete', id });
                if (!data.ok) throw new Error(data.error || 'Could not delete room');
                showToast('Room deleted', 'success');
                await reloadHomeList();
            } catch (err) {
                showToast(err.message || 'Could not delete room', 'error');
                roomDel.disabled = false;
            }
            return;
        }
        const groupDel = event.target.closest('[data-home-group-del]');
        if (groupDel) {
            const id = groupDel.getAttribute('data-home-group-del') || '';
            if (!id) return;
            if (!window.confirm('Delete this group? Lights stay in the room.')) {
                return;
            }
            groupDel.disabled = true;
            try {
                const data = await homeApi({ action: 'group_delete', id });
                if (!data.ok) throw new Error(data.error || 'Could not delete group');
                showToast('Group deleted', 'success');
                await reloadHomeList();
            } catch (err) {
                showToast(err.message || 'Could not delete group', 'error');
                groupDel.disabled = false;
            }
            return;
        }
        const groupAdd = event.target.closest('[data-home-group-add]');
        if (groupAdd) {
            const roomId = groupAdd.getAttribute('data-home-group-add') || '';
            const input = groupAdd.closest('.home-group-add')?.querySelector('[data-home-group-new]');
            const name = input?.value.trim() || '';
            groupAdd.disabled = true;
            try {
                const data = await homeApi({ action: 'group_save', room_id: roomId, name });
                if (!data.ok) throw new Error(data.error || 'Could not add group');
                if (input) input.value = '';
                if (data.group?.id) homeExpandedGroups.add(data.group.id);
                homeExpandedRooms.add(roomId);
                showToast('Group added', 'success');
                await reloadHomeList();
            } catch (err) {
                showToast(err.message || 'Could not add group', 'error');
            } finally {
                groupAdd.disabled = false;
            }
            return;
        }
        const groupToggle = event.target.closest('[data-home-group-toggle]');
        if (groupToggle) {
            const id = groupToggle.getAttribute('data-home-group-toggle') || '';
            const group = (homeDash.rooms || []).flatMap((r) => r.groups || []).find((g) => g.id === id);
            if (!homeGroupSwitchable(group)) return;
            const currentlyOn = Boolean(group?.on);
            const nextOn = !currentlyOn;
            if (group) group.on = nextOn;
            groupToggle.textContent = nextOn ? 'Off' : 'On';
            groupToggle.closest('.home-group-heading')?.classList.toggle('is-on', nextOn);
            (homeDash.devices || []).filter((d) => d.group_id === id && homeIsLight(d)).forEach((d) => setHomeDeviceOn(d.id, nextOn));
            groupToggle.disabled = true;
            try {
                const data = await homeApi({
                    action: 'group_command',
                    group_id: id,
                    command: nextOn ? 'on' : 'off',
                }, 120000);
                if (!data.ok) throw new Error(data.error || 'Failed');
            } catch (err) {
                if (isHomeCommandSoftFailure(err)) {
                    try {
                        await loadHomeDashboard({ patch: true, force: true });
                    } catch (_) {
                        /* keep optimistic group state */
                    }
                } else {
                    if (group) group.on = currentlyOn;
                    (homeDash.devices || []).filter((d) => d.group_id === id && homeIsLight(d)).forEach((d) => setHomeDeviceOn(d.id, currentlyOn));
                    showToast(err.message || 'Group command failed', 'error');
                }
            } finally {
                groupToggle.disabled = false;
            }
            return;
        }
        const roomToggle = event.target.closest('[data-home-room-toggle]');
        if (roomToggle) {
            const id = roomToggle.getAttribute('data-home-room-toggle') || '';
            const room = (homeDash.rooms || []).find((r) => r.id === id);
            if (!homeRoomSwitchable(room)) return;
            const currentlyOn = Boolean(room?.on);
            const nextOn = !currentlyOn;
            if (room) room.on = nextOn;
            roomToggle.textContent = nextOn ? 'Off' : 'On';
            roomToggle.closest('[data-home-room]')?.classList.toggle('is-on', nextOn);
            (homeDash.devices || []).filter((d) => d.room_id === id && homeIsLight(d)).forEach((d) => setHomeDeviceOn(d.id, nextOn));
            roomToggle.disabled = true;
            try {
                const data = await homeApi({
                    action: 'room_command',
                    room_id: id,
                    command: nextOn ? 'on' : 'off',
                }, 120000);
                if (!data.ok) throw new Error(data.error || 'Failed');
            } catch (err) {
                if (isHomeCommandSoftFailure(err)) {
                    try {
                        await loadHomeDashboard({ patch: true, force: true });
                    } catch (_) {
                        /* keep optimistic room state */
                    }
                } else {
                    if (room) room.on = currentlyOn;
                    (homeDash.devices || []).filter((d) => d.room_id === id && homeIsLight(d)).forEach((d) => setHomeDeviceOn(d.id, currentlyOn));
                    showToast(err.message || 'Room command failed', 'error');
                }
            } finally {
                roomToggle.disabled = false;
            }
            return;
        }
        if (await homeUnifiDoorClick(event)) return;
        const historyBtn = event.target.closest('[data-sensor-history]');
        if (historyBtn) {
            event.preventDefault();
            await openSensorHistoryModal(
                historyBtn.getAttribute('data-sensor-history') || '',
                historyBtn.getAttribute('data-sensor-history-name') || ''
            );
            return;
        }
        const tvPower = event.target.closest('[data-home-tv-power]');
        if (tvPower) {
            await sendHomeTvPower(tvPower.getAttribute('data-home-tv-power') || '', tvPower);
            return;
        }
        const tvPin = event.target.closest('[data-home-tv-pin-send]');
        if (tvPin) {
            await sendHomeTvPin(tvPin.getAttribute('data-home-tv-pin-send') || '', tvPin);
            return;
        }
        const coverCmd = event.target.closest('[data-home-cover-cmd]');
        if (coverCmd) {
            const card = coverCmd.closest('[data-home-id]');
            const id = card?.getAttribute('data-home-id') || '';
            await sendHomeCoverCommand(id, coverCmd.getAttribute('data-home-cover-cmd') || '', coverCmd);
            return;
        }
        const btn = event.target.closest('[data-home-toggle]');
        if (btn) {
            await sendHomeDeviceToggle(btn.getAttribute('data-home-toggle') || '', btn);
            return;
        }
        const power = event.target.closest('[data-home-power]');
        if (power) {
            const card = power.closest('[data-home-id]');
            const id = card?.getAttribute('data-home-id') || '';
            await sendHomeDeviceToggle(id, power, power.getAttribute('data-home-power') === 'on');
            return;
        }
        const vacCmd = event.target.closest('[data-home-vac-cmd]');
        if (vacCmd) {
            const card = vacCmd.closest('[data-home-id]');
            await sendHomeVacuumCommand(card?.getAttribute('data-home-id') || '', vacCmd.getAttribute('data-home-vac-cmd') || 'start', vacCmd);
            return;
        }
        const vacMode = event.target.closest('[data-home-vac-mode]');
        if (vacMode) {
            const card = vacMode.closest('[data-home-id]');
            const id = card?.getAttribute('data-home-id') || '';
            const device = homeDeviceRecord(id);
            const mode = vacMode.getAttribute('data-home-vac-mode') || 'vacuum';
            if (device) device.vacuum_clean = mode;
            card?.querySelectorAll('[data-home-vac-mode]').forEach((el) => {
                el.classList.toggle('is-active', el.getAttribute('data-home-vac-mode') === device?.vacuum_clean);
            });
            await sendHomeVacuumCommand(id, mode, vacMode);
            return;
        }
        const vacArea = event.target.closest('[data-home-vac-area]');
        if (vacArea) {
            const card = vacArea.closest('[data-home-id]');
            const id = card?.getAttribute('data-home-id') || '';
            await homeVacuumToggleArea(id, vacArea.getAttribute('data-home-vac-area') || 'all');
            return;
        }
        const row = event.target.closest('[data-home-id].home-device--toggle');
        if (!row || event.target.closest('button, input, select, a, .home-drag-handle, .home-reorder-controls, .home-device-manage')) {
            return;
        }
        await sendHomeDeviceToggle(row.getAttribute('data-home-id') || '');
    });
    document.getElementById('home-devices')?.addEventListener('input', (event) => {
        const bright = event.target.closest('.home-bright');
        if (bright) syncHomeBrightPct(bright);
    });
    document.getElementById('home-devices')?.addEventListener('change', async (event) => {
        const coverPct = event.target.closest('[data-home-cover-pct]');
        if (coverPct) {
            const id = coverPct.getAttribute('data-home-cover-pct') || '';
            const openPct = Number(coverPct.value);
            await enqueueHomeMatterCommand(async () => {
                try {
                    const data = await homeApi({
                        action: 'command',
                        id,
                        command: 'open_pct',
                        open_pct: openPct,
                        brightness: openPct,
                    });
                    if (!data.ok) throw new Error(data.error || 'Failed');
                    patchHomeDashDevice(id, {
                        open_pct: openPct,
                        brightness: openPct,
                        on: openPct > 0,
                        status: `${openPct}% open`,
                    });
                    const card = document.querySelector(`[data-home-id="${CSS.escape(id)}"]`);
                    card?.classList.toggle('is-on', openPct > 0);
                } catch (err) {
                    showToast(err.message || 'Cover position failed', 'error');
                }
            });
            return;
        }
        const tvInput = event.target.closest('[data-home-tv-input]');
        if (tvInput) {
            await sendHomeTvInput(tvInput.getAttribute('data-home-tv-input') || '', tvInput.value, tvInput);
            return;
        }
        const plugAutoOff = event.target.closest('[data-home-auto-off-enabled], [data-home-auto-off-value], [data-home-auto-off-unit]');
        if (plugAutoOff) {
            const id = plugAutoOff.getAttribute('data-home-auto-off-enabled')
                || plugAutoOff.getAttribute('data-home-auto-off-value')
                || plugAutoOff.getAttribute('data-home-auto-off-unit')
                || '';
            if (id) await homeSavePlugAutoOff(id);
            return;
        }
        const plugMotor = event.target.closest('[data-home-motor-mode-enabled], [data-home-motor-mode-watts]');
        if (plugMotor) {
            const id = plugMotor.getAttribute('data-home-motor-mode-enabled')
                || plugMotor.getAttribute('data-home-motor-mode-watts')
                || '';
            if (id) await homeSavePlugMotorMode(id);
            return;
        }
        const assign = event.target.closest('[data-home-room-assign]');
        if (assign) {
            const id = assign.getAttribute('data-home-room-assign') || '';
            const roomId = assign.value || '';
            const previous = homeDeviceRecord(id);
            const prevRoom = previous?.room_id || '';
            const prevGroup = previous?.group_id || '';
            applyHomeDeviceRoom(id, roomId);
            if (await saveHomeAssignment({ action: 'room', id, room_id: roomId }, id, prevRoom, prevGroup, 'Could not assign room')) {
                renderHomeDashboard(homeDash, { replace: true });
            }
            return;
        }
        const groupAssign = event.target.closest('[data-home-group-assign]');
        if (groupAssign) {
            const id = groupAssign.getAttribute('data-home-group-assign') || '';
            const groupId = groupAssign.value || '';
            const previous = homeDeviceRecord(id);
            const prevRoom = previous?.room_id || '';
            const prevGroup = previous?.group_id || '';
            applyHomeDeviceGroup(id, groupId);
            if (await saveHomeAssignment({ action: 'group', id, group_id: groupId }, id, prevRoom, prevGroup, 'Could not assign group')) {
                renderHomeDashboard(homeDash, { replace: true });
            }
            return;
        }
        const contactAssign = event.target.closest('[data-home-contact-assign]');
        if (contactAssign) {
            const id = contactAssign.getAttribute('data-home-contact-assign') || '';
            const role = contactAssign.value === 'window' ? 'window' : 'door';
            patchHomeDashDevice(id, { contact_kind: role });
            try {
                const data = await homeApi({ action: 'contact_kind', id, contact_kind: role });
                if (!data?.ok) throw new Error(data?.error || 'Could not save door or window');
                renderHomeDashboard(homeDash, { replace: true });
            } catch (err) {
                showToast(err.message || 'Could not save door or window', 'error');
            }
            return;
        }
        const groupBright = event.target.closest('[data-home-group-bright]');
        if (groupBright) {
            try {
                const data = await homeApi({
                    action: 'group_command',
                    group_id: groupBright.getAttribute('data-home-group-bright'),
                    command: 'brightness',
                    brightness: Number(groupBright.value),
                }, 120000);
                if (!data.ok) throw new Error(data.error || 'Failed');
            } catch (err) {
                showToast(err.message || 'Group brightness failed', 'error');
            }
            return;
        }
        const roomBright = event.target.closest('[data-home-room-bright]');
        if (roomBright) {
            try {
                const data = await homeApi({
                    action: 'room_command',
                    room_id: roomBright.getAttribute('data-home-room-bright'),
                    command: 'brightness',
                    brightness: Number(roomBright.value),
                }, 120000);
                if (!data.ok) throw new Error(data.error || 'Failed');
            } catch (err) {
                showToast(err.message || 'Room brightness failed', 'error');
            }
            return;
        }
        const input = event.target.closest('[data-home-bright]');
        if (input) {
            const brightId = input.getAttribute('data-home-bright') || '';
            const brightVal = Number(input.value);
            await enqueueHomeMatterCommand(async () => {
                try {
                    const data = await homeApi({
                        action: 'command',
                        id: brightId,
                        command: 'brightness',
                        brightness: brightVal,
                    });
                    if (!data.ok) throw new Error(data.error || 'Failed');
                } catch (err) {
                    showToast(err.message || 'Brightness failed', 'error');
                }
            });
            return;
        }
        const setpoint = event.target.closest('[data-home-setpoint]');
        if (setpoint) {
            const celsius = Number(setpoint.value);
            if (!Number.isFinite(celsius) || celsius <= 0) {
                showToast('Set a heating temperature', 'error');
                return;
            }
            queueHomeHeaterSetpoint(setpoint.getAttribute('data-home-setpoint') || '', celsius, setpoint);
            return;
        }
        const groupAdaptive = event.target.closest('[data-home-group-adaptive]');
        if (groupAdaptive) {
            const id = groupAdaptive.getAttribute('data-home-group-adaptive') || '';
            const on = Boolean(groupAdaptive.checked);
            applyHomeClusterAdaptive('group', id, on);
            try {
                const data = await homeApi({
                    action: 'group_command',
                    group_id: id,
                    command: 'adaptive',
                    adaptive: on,
                }, 120000);
                if (!data.ok) throw new Error(data.error || 'Failed');
                await loadHomeDashboard();
            } catch (err) {
                groupAdaptive.checked = !on;
                applyHomeClusterAdaptive('group', id, !on);
                showToast(err.message || 'Time of day failed', 'error');
            }
            return;
        }
        const roomAdaptive = event.target.closest('[data-home-room-adaptive]');
        if (roomAdaptive) {
            const id = roomAdaptive.getAttribute('data-home-room-adaptive') || '';
            const on = Boolean(roomAdaptive.checked);
            applyHomeClusterAdaptive('room', id, on);
            try {
                const data = await homeApi({
                    action: 'room_command',
                    room_id: id,
                    command: 'adaptive',
                    adaptive: on,
                }, 120000);
                if (!data.ok) throw new Error(data.error || 'Failed');
                await loadHomeDashboard();
            } catch (err) {
                roomAdaptive.checked = !on;
                applyHomeClusterAdaptive('room', id, !on);
                showToast(err.message || 'Time of day failed', 'error');
            }
            return;
        }
        const adaptive = event.target.closest('[data-home-adaptive]');
        if (adaptive) {
            const id = adaptive.getAttribute('data-home-adaptive') || '';
            const on = Boolean(adaptive.checked);
            const device = homeDeviceRecord(id);
            if (device) device.adaptive = on;
            try {
                const data = await homeApi({
                    action: 'command',
                    id,
                    command: 'adaptive',
                    adaptive: on,
                });
                if (!data.ok) throw new Error(data.error || 'Failed');
                await loadHomeDashboard();
            } catch (err) {
                adaptive.checked = !on;
                if (device) device.adaptive = !on;
                showToast(err.message || 'Time of day failed', 'error');
            }
            return;
        }
        const color = event.target.closest('[data-home-color]');
        if (color) {
            const id = color.getAttribute('data-home-color');
            const hex = color.value;
            try {
                setHomeDeviceOn(id, true);
                patchHomeDeviceVisual(id, true, { color_hex: hex });
                const rec = homeDeviceRecord(id);
                if (rec) rec.adaptive = false;
                const data = await homeApi({
                    action: 'command',
                    id,
                    command: 'color',
                    hex,
                });
                if (!data.ok) throw new Error(data.error || 'Failed');
            } catch (err) {
                showToast(err.message || 'Colour failed', 'error');
            }
            return;
        }
        const kelvin = event.target.closest('[data-home-kelvin]');
        if (kelvin) {
            try {
                const data = await homeApi({
                    action: 'command',
                    id: kelvin.getAttribute('data-home-kelvin'),
                    command: 'color_temp',
                    kelvin: Number(kelvin.value),
                });
                if (!data.ok) throw new Error(data.error || 'Failed');
            } catch (err) {
                showToast(err.message || 'Colour temperature failed', 'error');
            }
        }
    });
    bindHomeAutomations();
}

function homeAutoHashOpen() {
    return (location.hash || '').replace(/^#/, '') === 'automations';
}

function homeAutoNames() {
    const names = {};
    [...(homeDash.devices || []), ...(homeDash.hidden_devices || [])].forEach((d) => {
        if (d?.id) names[d.id] = d.name || d.id;
    });
    (homeDash.scenes || []).forEach((s) => {
        if (s?.id) names[`scene:${s.id}`] = s.name || 'Scene';
    });
    names[HOME_AUTO_POWERWALL_ID] = 'Powerwall';
    names[HOME_AUTO_YARBO_ID] = 'Yarbo';
    names[HOME_AUTO_LYMOW_ID] = 'Lymow';
    return names;
}

function homeAutoThenOk(d) {
    if (!d) return false;
    if (homeIsUnifi(d)) {
        const kind = String(d.kind || '');
        return kind === 'light' || kind === 'relay' || kind === 'door' || kind === 'hub';
    }
    const kind = String(d.kind || 'light');
    return kind !== 'camera' && kind !== 'sensor' && kind !== 'door' && kind !== 'hub' && kind !== 'button';
}

function homeAutoDurationEvent(event) {
    return ['stays_on', 'stays_off', 'stays_open', 'stays_closed', 'no_motion'].includes(event);
}

function homeAutoKind(d) {
    return String(d?.kind || '');
}

function homeAutoLooksLikeMotionName(d) {
    return /motion|occupancy|presence|pir/i.test(`${d?.product || ''} ${d?.name || ''}`);
}

function homeAutoLooksLikeContactName(d) {
    return /contact|door|window|magnet|leak/i.test(`${d?.product || ''} ${d?.name || ''}`);
}

function homeAutoCanOpen(d) {
    if (!d) return false;
    const kind = homeAutoKind(d);
    if (kind === 'door' || kind === 'hub') return true;
    if (['light', 'plug', 'switch', 'heater', 'relay', 'vacuum', 'scene', 'camera', 'button', 'tv'].includes(kind)) return false;
    if (homeAutoLooksLikeMotionName(d) && !homeAutoLooksLikeContactName(d)) return false;
    if (d.has_open === true || d.has_dps === true) return true;
    return kind === 'sensor' && homeAutoLooksLikeContactName(d);
}

function homeAutoCanMotion(d) {
    if (!d) return false;
    const kind = homeAutoKind(d);
    if (kind === 'camera') return true;
    if (['light', 'plug', 'switch', 'heater', 'relay', 'vacuum', 'door', 'hub', 'scene', 'button', 'tv'].includes(kind)) return false;
    if (d.has_motion === true) return true;
    if (homeAutoLooksLikeMotionName(d)) return true;
    // Climate-only sensors are not motion sources (Matter Occupancy / UniFi PIR set has_motion).
    return false;
}

function homeAutoIsCamera(d) {
    return homeAutoKind(d) === 'camera';
}

function homeAutoCanSmartDetect(d) {
    return homeAutoIsCamera(d);
}

function homeAutoDetectEvents() {
    return [
        ['person', 'person detected'],
        ['vehicle', 'vehicle detected'],
        ['animal', 'animal detected'],
        ['package', 'package detected'],
        ['line_crossing', 'line crossing'],
    ];
}

function homeAutoIsDetectEvent(event) {
    return ['person', 'vehicle', 'animal', 'package', 'line_crossing'].includes(String(event || ''));
}

function homeAutoCanOnOff(d) {
    return ['light', 'plug', 'switch', 'heater', 'relay', 'vacuum', 'tv'].includes(homeAutoKind(d));
}

function homeAutoHasPower(d) {
    if (!d) return false;
    const power = d.power ?? d.power_w;
    return power != null && power !== '' && Number.isFinite(Number(power));
}

function homeAutoHasVoltage(d) {
    if (!d) return false;
    const v = d.voltage ?? d.voltage_v;
    return v != null && v !== '' && Number.isFinite(Number(v));
}

function homeAutoHasCurrent(d) {
    if (!d) return false;
    const a = d.current ?? d.current_a;
    return a != null && a !== '' && Number.isFinite(Number(a));
}

function homeAutoIsElectricalPlug(d) {
    return String(d?.kind || '') === 'plug'
        || homeAutoHasPower(d)
        || homeAutoHasVoltage(d)
        || homeAutoHasCurrent(d);
}

function homeAutoWhenEvents(d) {
    if (!d) return [];
    if (d.kind === 'button') {
        return [['press', 'pressed'], ['double', 'double pressed'], ['hold', 'held']];
    }
    const events = [];
    if (homeAutoCanSmartDetect(d)) {
        events.push(...homeAutoDetectEvents());
    }
    if (homeAutoCanMotion(d)) {
        events.push(['motion', 'motion'], ['no_motion', 'no motion for']);
    }
    if (homeAutoCanOpen(d)) {
        events.push(['opens', 'opens'], ['closes', 'closes'], ['stays_open', 'is open for'], ['stays_closed', 'is closed for']);
    }
    if (d.kind === 'sensor' || d.kind === 'camera') {
        if (d.temperature != null) {
            events.push(['temp_above', 'temperature above'], ['temp_below', 'temperature below']);
        }
        if (d.humidity != null) {
            events.push(['hum_above', 'humidity above'], ['hum_below', 'humidity below']);
        }
    }
    if (homeAutoIsElectricalPlug(d)) {
        events.push(['power_above', 'watts above'], ['power_below', 'watts below']);
        events.push(['voltage_above', 'volts above'], ['voltage_below', 'volts below']);
        events.push(['current_above', 'amps above'], ['current_below', 'amps below']);
    }
    if (homeAutoCanOnOff(d) || events.length === 0) {
        events.push(['turns_on', 'turns on'], ['turns_off', 'turns off'], ['stays_on', 'is on for'], ['stays_off', 'is off for']);
    }
    return events;
}

function homeAutoThenCanOffAfter(action) {
    if (action?.kind === 'yarbo') return false;
    if (action?.kind === 'lymow') return false;
    const cmd = String(action?.command || (action?.kind === 'scene' ? 'run' : 'on'));
    return !['off', 'stop', 'unlock', 'lock', 'open', 'close', 'pulse'].includes(cmd);
}

function homeAutoThenHasOffAfter() {
    return (autoDraft?.actions || []).some(homeAutoThenCanOffAfter);
}

function homeAutoApplyOffAfterToActions(sec) {
    if (!autoDraft || !Array.isArray(autoDraft.actions)) return;
    const n = Math.max(0, Number(sec) || 0);
    autoDraft.actions = autoDraft.actions.map((action) => {
        if (!homeAutoThenCanOffAfter(action)) return action;
        return { ...action, off_after_sec: n };
    });
}

function homeAutoThenCanPulse(d) {
    if (!d || homeIsUnifi(d)) return false;
    const kind = String(d.kind || 'light');
    return kind === 'light';
}

function homeAutoThenCommands(d) {
    if (!d) return [['on', 'On']];
    if (d.kind === 'tv') {
        return [['on', 'On'], ['off', 'Off']];
    }
    if (d.kind === 'scene' || String(d.id || '').startsWith('scene:')) {
        return [['run', 'Run'], ['stop', 'Off']];
    }
    if (homeIsUnifi(d) && (d.kind === 'door' || d.kind === 'hub')) {
        if (d.gate) return [['open', 'Open'], ['close', 'Close'], ['stop', 'Stop']];
        return [['unlock', 'Unlock']];
    }
    if (d.kind === 'vacuum') {
        return [['start', 'Start'], ['mop', 'Mop'], ['dock', 'Dock'], ['pause', 'Pause']];
    }
    const cmds = [['on', 'On'], ['off', 'Off']];
    if (homeAutoThenCanPulse(d)) cmds.push(['pulse', 'Pulse']);
    return cmds;
}

function homeAutoThenCanBright(d) {
    return Boolean(d && !homeIsUnifi(d) && d.kind !== 'heater' && d.kind !== 'vacuum' && d.dimmable);
}

function homeAutoThenCanColor(d) {
    return Boolean(d && !homeIsUnifi(d) && d.kind !== 'heater' && (d.colorable || d.color_hs || d.color_xy));
}

function homeAutoThenCanKelvin(d) {
    return Boolean(d && !homeIsUnifi(d) && d.kind !== 'heater' && d.color_ct && !homeAutoThenCanColor(d));
}

function homeAutoThenCanAdaptive(d) {
    return homeCanAdaptive(d);
}

function homeAutoSanitizeThenLooks() {
    if (!autoDraft || !Array.isArray(autoDraft.actions)) return;
    autoDraft.actions = autoDraft.actions.map((action) => {
        if (!action || action.kind === 'scene') return action;
        const d = homeAutoDeviceById(action.id);
        if (!d) return action;
        const next = { ...action };
        if (next.command === 'pulse') {
            delete next.brightness;
            delete next.kelvin;
            delete next.color_temp;
            delete next.adaptive;
            delete next.celsius;
            delete next.heating_setpoint;
            delete next.off_after_sec;
            if (!next.hex && !next.color_hex) next.hex = '#ff3b30';
            const n = Number(next.pulse_count || 3);
            next.pulse_count = Number.isFinite(n) ? Math.max(1, Math.min(10, Math.round(n))) : 3;
            return next;
        }
        if (!homeAutoThenCanBright(d)) delete next.brightness;
        if (!homeAutoThenCanColor(d)) {
            delete next.hex;
            delete next.color_hex;
        }
        if (!homeAutoThenCanKelvin(d) && !next.adaptive) {
            delete next.kelvin;
            delete next.color_temp;
        }
        if (!homeAutoThenCanAdaptive(d)) delete next.adaptive;
        if (next.adaptive) {
            delete next.hex;
            delete next.color_hex;
            delete next.kelvin;
            delete next.color_temp;
        }
        if (!homeAutoThenCanSetpoint(d)) {
            delete next.celsius;
            delete next.heating_setpoint;
        }
        return next;
    });
}

function homeAutoThenCanSetpoint(d) {
    return Boolean(d && d.kind === 'heater');
}

function homeAutoThenShowsLook(cmd) {
    return !['off', 'stop', 'unlock', 'lock', 'open', 'close', 'pulse'].includes(String(cmd || 'on'));
}

function homeAutoThenBulkTargets() {
    return (autoDraft?.actions || []).filter((action) => action
        && action.kind !== 'scene'
        && action.kind !== 'yarbo'
        && action.kind !== 'lymow'
        && String(action.id || '').trim() !== '');
}

function homeAutoThenBulkSample() {
    const lights = homeAutoThenBulkTargets();
    if (!lights.length) return null;
    const pulse = lights.find((a) => a.command === 'pulse');
    return pulse || lights[0];
}

function homeAutoThenBulkParamsHtml(cmd, sample) {
    const action = sample || {};
    if (cmd === 'pulse') {
        const hex = action.hex || action.color_hex || '#ff3b30';
        const n = Math.max(1, Math.min(10, Number(action.pulse_count || 3) || 3));
        const times = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10].map((i) =>
            `<option value="${i}" ${i === n ? 'selected' : ''}>${i}×</option>`
        ).join('');
        return `<input type="color" data-auto-bulk-hex value="${escapeHtml(hex)}" aria-label="Pulse colour for all" title="Pulse colour">
            <select data-auto-bulk-pulse-count aria-label="Pulse times for all">${times}</select>`;
    }
    if (cmd === 'off' || cmd === 'unlock' || cmd === 'lock' || cmd === 'open' || cmd === 'close' || cmd === 'stop') {
        return '';
    }
    let html = '';
    const bright = Number(action.brightness);
    html += `<label class="auto-then-set"><input type="number" min="1" max="100" data-auto-bulk-bright value="${Number.isFinite(bright) && bright > 0 ? bright : 100}" aria-label="Brightness for all" title="Brightness">%</label>`;
    const adaptive = Boolean(action.adaptive);
    html += `<label class="auto-then-set" title="Warm at night, cooler in the day"><input type="checkbox" data-auto-bulk-adaptive ${adaptive ? 'checked' : ''}> Time of day</label>`;
    if (!adaptive) {
        const hex = action.hex || action.color_hex || '#ffd27a';
        html += `<input type="color" data-auto-bulk-hex value="${escapeHtml(hex)}" aria-label="Colour for all" title="Colour">`;
        const kelvin = Number(action.kelvin ?? action.color_temp ?? 2700);
        html += `<label class="auto-then-set"><input type="number" min="1500" max="8000" step="50" data-auto-bulk-kelvin value="${Number.isFinite(kelvin) ? kelvin : 2700}" aria-label="Colour temperature for all" title="Colour temperature (K)">K</label>`;
    }
    return html;
}

function homeAutoThenBulkHtml() {
    const lights = homeAutoThenBulkTargets();
    if (lights.length < 2) return '';
    const sample = homeAutoThenBulkSample() || {};
    const cmd = ['on', 'off', 'pulse', 'brightness'].includes(sample.command) ? sample.command : 'on';
    const opts = [
        ['on', 'On'],
        ['off', 'Off'],
        ['pulse', 'Pulse'],
        ['brightness', 'Brightness'],
    ].map(([v, label]) => `<option value="${v}" ${v === cmd ? 'selected' : ''}>${label}</option>`).join('');
    return `<span class="auto-then-bulk-label">Set all ${lights.length} lights</span>
        <select data-auto-bulk-cmd aria-label="Command for all lights">${opts}</select>
        <span class="auto-then-bulk-params" data-auto-bulk-params>${homeAutoThenBulkParamsHtml(cmd, sample)}</span>
        <button type="button" class="btn btn-secondary btn-compact" data-auto-bulk-apply>Apply to all</button>`;
}

function homeAutoRefreshThenBulkParams() {
    const bulk = document.getElementById('auto-then-bulk');
    if (!bulk || bulk.hidden) return;
    const cmd = bulk.querySelector('[data-auto-bulk-cmd]')?.value || 'on';
    const params = bulk.querySelector('[data-auto-bulk-params]');
    if (params) params.innerHTML = homeAutoThenBulkParamsHtml(cmd, homeAutoThenBulkSample() || {});
}

function homeAutoApplyThenBulk() {
    if (!autoDraft) return;
    const bulk = document.getElementById('auto-then-bulk');
    if (!bulk || bulk.hidden) return;
    const cmd = bulk.querySelector('[data-auto-bulk-cmd]')?.value || 'on';
    const hexEl = bulk.querySelector('[data-auto-bulk-hex]');
    const hex = hexEl ? String(hexEl.value || '').trim() : '';
    const pulseCount = Number(bulk.querySelector('[data-auto-bulk-pulse-count]')?.value);
    const bright = Number(bulk.querySelector('[data-auto-bulk-bright]')?.value);
    const kelvin = Number(bulk.querySelector('[data-auto-bulk-kelvin]')?.value);
    const adaptive = Boolean(bulk.querySelector('[data-auto-bulk-adaptive]')?.checked);
    let changed = 0;
    autoDraft.actions = (autoDraft.actions || []).map((action) => {
        if (!action || action.kind === 'scene' || action.kind === 'yarbo' || action.kind === 'lymow') {
            return action;
        }
        const d = homeAutoDeviceById(action.id) || { id: action.id, kind: action.device_kind || 'light' };
        const allowed = homeAutoThenCommands(d).map(([v]) => v);
        if (cmd === 'pulse' && !allowed.includes('pulse') && !homeAutoThenCanPulse(d)) {
            return action;
        }
        if (cmd !== 'pulse' && !allowed.includes(cmd) && !(cmd === 'brightness' && homeAutoThenCanBright(d))) {
            return action;
        }
        const next = { ...action, command: cmd, device_kind: d.kind || action.device_kind || 'light' };
        delete next.brightness;
        delete next.hex;
        delete next.color_hex;
        delete next.kelvin;
        delete next.color_temp;
        delete next.adaptive;
        delete next.pulse_count;
        delete next.celsius;
        delete next.heating_setpoint;
        if (cmd === 'pulse') {
            next.hex = hex || '#ff3b30';
            next.pulse_count = Number.isFinite(pulseCount)
                ? Math.max(1, Math.min(10, Math.round(pulseCount)))
                : 3;
        } else if (cmd === 'off') {
            // look cleared above
        } else {
            if (homeAutoThenCanBright(d) || cmd === 'brightness') {
                next.brightness = Number.isFinite(bright) && bright > 0
                    ? Math.max(1, Math.min(100, Math.round(bright)))
                    : 100;
            }
            if (adaptive && homeAutoThenCanAdaptive(d)) {
                next.adaptive = true;
            } else if (homeAutoThenCanColor(d) && hex) {
                next.hex = hex;
            } else if (homeAutoThenCanKelvin(d) && Number.isFinite(kelvin)) {
                next.kelvin = Math.max(1500, Math.min(8000, Math.round(kelvin)));
            }
        }
        if (!homeAutoThenCanOffAfter(next)) {
            delete next.off_after_sec;
        } else if (!autoDraft.off_when_false && Number(autoDraft.off_after_sec || 0) > 0) {
            next.off_after_sec = Number(autoDraft.off_after_sec);
        }
        changed += 1;
        return next;
    });
    homeAutoSanitizeThenLooks();
    homeAutoFollowName();
    renderHomeAutoEditor();
    if (changed) {
        showToast(changed === 1 ? 'Updated 1 light' : `Updated ${changed} lights`);
    }
}

function homeAutoTvInputHtml(d, action) {
    const inputs = Array.isArray(d?.inputs) ? d.inputs : [];
    const current = String(action?.input || d?.input || (inputs[0] && inputs[0].id) || '');
    if (!inputs.length) return '';
    return `<select data-auto-input aria-label="TV input">${inputs.map((source) => {
        const id = String(source.id ?? '');
        const name = String(source.name || id);
        return `<option value="${escapeHtml(id)}" ${id === current ? 'selected' : ''}>${escapeHtml(name)}</option>`;
    }).join('')}</select>`;
}

function homeAutoThenParamsHtml(d, action, cmd) {
    if (String(d?.kind || '') === 'tv') {
        return cmd === 'on' || cmd === 'input' ? homeAutoTvInputHtml(d, action) : '';
    }
    if (cmd === 'pulse') {
        const hex = action.hex || action.color_hex || '#ff3b30';
        const n = Math.max(1, Math.min(10, Number(action.pulse_count || 3) || 3));
        const times = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10].map((i) =>
            `<option value="${i}" ${i === n ? 'selected' : ''}>${i}×</option>`
        ).join('');
        return `<input type="color" data-auto-hex value="${escapeHtml(hex)}" aria-label="Pulse colour" title="Pulse colour">
            <select data-auto-pulse-count aria-label="Pulse times">${times}</select>`;
    }
    if (!homeAutoThenShowsLook(cmd)) return '';
    let html = '';
    if (homeAutoThenCanBright(d)) {
        const n = Number(action.brightness ?? d.brightness ?? 100);
        const bright = Number.isFinite(n) && n > 0 ? n : 100;
        html += `<label class="auto-then-set"><input type="number" min="1" max="100" data-auto-bright value="${bright}" aria-label="Brightness" title="Brightness">%</label>`;
    }
    const adaptive = homeAutoThenCanAdaptive(d) && Boolean(action.adaptive);
    if (homeAutoThenCanAdaptive(d)) {
        html += `<label class="auto-then-set" title="Warm at night, cooler in the day"><input type="checkbox" data-auto-adaptive ${adaptive ? 'checked' : ''}> Time of day</label>`;
    }
    if (!adaptive && homeAutoThenCanColor(d)) {
        const hex = action.hex || action.color_hex || d.color_hex || '#ffd27a';
        html += `<input type="color" data-auto-hex value="${escapeHtml(hex)}" aria-label="Colour" title="Colour">`;
    } else if (!adaptive && homeAutoThenCanKelvin(d)) {
        const min = Number(d.color_temp_min || 2000);
        const max = Number(d.color_temp_max || 6500);
        const kelvinRaw = Number(action.kelvin ?? action.color_temp ?? d.color_temp ?? 2700);
        const kelvin = Number.isFinite(kelvinRaw) ? kelvinRaw : 2700;
        html += `<label class="auto-then-set"><input type="number" min="${min}" max="${max}" step="50" data-auto-kelvin value="${kelvin}" aria-label="Colour temperature" title="Colour temperature (K)">K</label>`;
    }
    if (homeAutoThenCanSetpoint(d)) {
        const min = Number(d.heating_min ?? 5);
        const max = Number(d.heating_max ?? 35);
        const setRaw = Number(action.celsius ?? action.heating_setpoint ?? d.heating_setpoint ?? 21);
        const set = Number.isFinite(setRaw) ? setRaw : 21;
        html += `<label class="auto-then-set"><input type="number" min="${min}" max="${max}" step="0.5" data-auto-celsius value="${escapeHtml(String(set))}" aria-label="Heating setpoint">°</label>`;
    }
    return html;
}

function homeAutoDefaultWhen(d) {
    if (!d) return null;
    if (d.kind === 'button') {
        return { type: 'device', id: d.id, event: 'press' };
    }
    if (homeAutoCanSmartDetect(d)) {
        return { type: 'device', id: d.id, event: 'person' };
    }
    if (homeAutoCanMotion(d)) {
        return { type: 'device', id: d.id, event: 'motion' };
    }
    if (homeAutoCanOpen(d)) {
        return { type: 'device', id: d.id, event: 'opens' };
    }
    return { type: 'device', id: d.id, event: 'turns_on' };
}

function homeAutoLooksLikeMotion(d) {
    return homeAutoCanMotion(d);
}

function homeAutoDefaultThen(d) {
    if (!d) return null;
    if (d.kind === 'scene' || String(d.id || '').startsWith('scene:')) {
        return { kind: 'scene', id: String(d.id).replace(/^scene:/, ''), command: 'run' };
    }
    if (homeIsUnifi(d) && (d.kind === 'door' || d.kind === 'hub')) {
        return { kind: 'device', id: d.id, command: d.gate ? 'open' : 'unlock' };
    }
    if (d.kind === 'vacuum') {
        return { kind: 'device', id: d.id, command: 'start', device_kind: 'vacuum' };
    }
    if (d.kind === 'tv') {
        const inputs = Array.isArray(d.inputs) ? d.inputs : [];
        const first = inputs[0] || {};
        const action = { kind: 'device', id: d.id, command: 'on', device_kind: 'tv' };
        if (first.id != null && String(first.id) !== '') {
            action.input = String(first.id);
            action.input_name = String(first.name || first.id);
        }
        return action;
    }
    if (!homeAutoThenOk(d)) return null;
    const action = { kind: 'device', id: d.id, command: 'on', device_kind: d.kind || 'light' };
    // Automations should turn dimmable lights fully on unless the chip sets another %.
    // Copying the live (often low) brightness left IKEA lights dim after Then → On.
    if (homeAutoThenCanBright(d)) {
        action.brightness = 100;
    }
    if (homeAutoThenCanColor(d)) action.hex = d.color_hex || '#ffd27a';
    if (homeAutoThenCanKelvin(d)) action.kelvin = Number(d.color_temp || 2700);
    if (homeAutoThenCanSetpoint(d)) action.celsius = Number(d.heating_setpoint ?? 21);
    return action;
}

function homeAutoAllDevices() {
    const seen = {};
    const out = [];
    const lists = [
        homeDash.automation_devices || [],
        homeDash.devices || [],
        homeDash.hidden_devices || [],
    ];
    const overlay = ['dimmable', 'colorable', 'color_hs', 'color_xy', 'color_ct', 'color_hex', 'color_temp',
        'color_temp_min', 'color_temp_max', 'brightness', 'kind', 'heating_setpoint', 'heating_min', 'heating_max',
        'has_thermostat', 'product', 'vendor', 'source', 'name', 'room', 'room_id', 'type_label',
        'inputs', 'input', 'input_name', 'needs_pin', 'press_at', 'press_gesture'];
    lists.forEach((list) => {
        list.forEach((d) => {
            if (!d || !d.id) return;
            if (seen[d.id]) {
                overlay.forEach((key) => {
                    if (d[key] != null && d[key] !== '') seen[d.id][key] = d[key];
                });
                return;
            }
            const row = { ...d };
            seen[d.id] = row;
            out.push(row);
        });
    });
    return out;
}

function homeAutoDeviceById(id) {
    return homeAutoAllDevices().find((row) => row.id === id) || null;
}

function homeAutoSceneById(id) {
    return (homeDash.scenes || []).find((row) => row.id === id) || null;
}

function homeAutoFormatDuration(sec) {
    const n = Number(sec) || 0;
    if (n % 3600 === 0 && n >= 3600) return `${n / 3600} hr`;
    if (n % 60 === 0 && n >= 60) return `${n / 60} min`;
    return `${n} sec`;
}

function homeAutoWhenPhrase(trigger, names) {
    if (!trigger) return 'When';
    if (trigger.type === 'time') return trigger.at ? `At ${trigger.at}` : 'At a time';
    if (trigger.type === 'sun') {
        const label = trigger.event === 'sunrise' ? 'Sunrise' : 'Sunset';
        const off = Number(trigger.offset_min || 0);
        if (!off) return label;
        return `${label} ${off < 0 ? '' : '+'}${off} min`;
    }
    if (trigger.type === 'threshold') {
        const pw = trigger.id === HOME_AUTO_POWERWALL_ID;
        const name = pw ? 'Powerwall' : (names[trigger.id] || 'Sensor');
        const metric = homeAutoThresholdMetricLabel(trigger.metric);
        const unit = homeAutoThresholdUnit(trigger.metric);
        return `${name} ${metric} ${trigger.op} ${trigger.value}${unit}`;
    }
    if (trigger.type === 'robot') {
        const name = names[trigger.id] || (trigger.id === HOME_AUTO_LYMOW_ID ? 'Lymow' : 'Yarbo');
        const labels = { ok: 'OK', rain: 'Rain', dry: 'Dry', error: 'Error' };
        return `${name} ${labels[trigger.event] || 'Error'}`;
    }
    if (trigger.type === 'vestaboard_night') {
        return 'Night door/window open';
    }
    const name = names[trigger.id] || 'Device';
    const event = trigger.event || 'turns_on';
    const labels = {
        turns_on: 'turns on',
        turns_off: 'turns off',
        opens: 'opens',
        closes: 'closes',
        motion: 'motion',
        press: 'pressed',
        double: 'double pressed',
        hold: 'held',
        person: 'person detected',
        vehicle: 'vehicle detected',
        animal: 'animal detected',
        package: 'package detected',
        line_crossing: 'line crossing',
        stays_on: 'on',
        stays_off: 'off',
        stays_open: 'open',
        stays_closed: 'closed',
        no_motion: 'no motion',
    };
    if (homeAutoDurationEvent(event) && trigger.for_sec) {
        return `${name} ${labels[event] || event} ${homeAutoFormatDuration(trigger.for_sec)}`;
    }
    if (event === 'motion' && /motion$/i.test(String(name).trim())) return name;
    let text = `${name} ${labels[event] || event}`;
    if (['press', 'double', 'hold'].includes(event)) {
        const stop = String(trigger.stop_event || '');
        if (['press', 'double', 'hold'].includes(stop) && stop !== event) {
            text += `, ${labels[stop]} turns it off`;
        }
    }
    return text;
}

function homeAutoThenLookIndex(el) {
    return Number(el.closest('[data-auto-then]')?.getAttribute('data-auto-then') || 0);
}

function homeAutoApplyThenLook(el) {
    if (!autoDraft || !el) return;
    const action = autoDraft.actions?.[homeAutoThenLookIndex(el)];
    if (!action) return;
    if (el.matches('[data-auto-bright]')) {
        const n = Number(el.value);
        if (Number.isFinite(n)) action.brightness = Math.max(1, Math.min(100, Math.round(n)));
    }
    if (el.matches('[data-auto-hex]')) action.hex = el.value;
    if (el.matches('[data-auto-kelvin]')) {
        const n = Number(el.value);
        if (Number.isFinite(n)) action.kelvin = Math.round(n);
    }
    if (el.matches('[data-auto-adaptive]')) {
        action.adaptive = Boolean(el.checked);
        if (action.adaptive) {
            delete action.kelvin;
            delete action.color_temp;
            delete action.hex;
            delete action.color_hex;
        }
    }
    if (el.matches('[data-auto-celsius]')) {
        const n = Number(el.value);
        if (Number.isFinite(n)) action.celsius = n;
    }
    if (el.matches('[data-auto-pulse-count]')) {
        const n = Number(el.value);
        if (Number.isFinite(n)) action.pulse_count = Math.max(1, Math.min(10, Math.round(n)));
    }
    if (el.matches('[data-auto-input]')) {
        action.input = el.value;
        const label = el.selectedOptions?.[0]?.textContent || el.value;
        action.input_name = String(label || '').trim();
        action.device_kind = 'tv';
        if (!action.command || action.command === 'input') action.command = 'on';
    }
}

function homeAutoReadThenLooks() {
    if (!autoDraft) return;
    document.querySelectorAll('#auto-then-chips [data-auto-bright], #auto-then-chips [data-auto-hex], #auto-then-chips [data-auto-kelvin], #auto-then-chips [data-auto-celsius], #auto-then-chips [data-auto-pulse-count], #auto-then-chips [data-auto-adaptive], #auto-then-chips [data-auto-input]').forEach((el) => {
        homeAutoApplyThenLook(el);
    });
}

function homeAutoThenPhrase(action, names) {
    if (action.kind === 'yarbo') {
        if (action.command === 'start_plan') return `Start ${action.plan_name || 'plan'}`;
        if (action.command === 'return_to_dock') return 'Dock';
        if (action.command === 'stop') return 'Stop';
        return 'Yarbo';
    }
    if (action.kind === 'lymow') {
        if (action.command === 'start') {
            const names = Array.isArray(action.zone_names) && action.zone_names.length
                ? action.zone_names
                : (Array.isArray(action.zones) ? action.zones : []);
            if (!names.length) return 'Lymow Start';
            const shown = names.slice(0, 3).join(', ');
            return `Lymow Start ${shown}${names.length > 3 ? '…' : ''}`;
        }
        if (action.command === 'pause') return 'Lymow Pause';
        if (action.command === 'resume') return 'Lymow Resume';
        if (action.command === 'dock') return 'Lymow Dock';
        if (action.command === 'cancel') return 'Lymow Cancel';
        return 'Lymow';
    }
    if (action.kind === 'scene') {
        const name = names[`scene:${action.id}`] || names[action.id] || 'Scene';
        let text = action.command === 'stop' ? `${name} off` : name;
        const off = Number(action.off_after_sec || 0);
        if (off > 0) text += `, off after ${homeAutoFormatDuration(off)}`;
        return text;
    }
    const name = names[action.id] || 'Device';
    if (action.command === 'off') return `${name} off`;
    if (action.device_kind === 'tv' || String(action.id || '').startsWith('hisense:')) {
        const input = String(action.input_name || action.input || '').trim();
        let text = input ? `${name} on ${input}` : `${name} on`;
        const off = Number(action.off_after_sec || 0);
        if (off > 0) text += `, off after ${homeAutoFormatDuration(off)}`;
        return text;
    }
    if (action.command === 'start') return `${name} start`;
    if (action.command === 'dock') return `${name} dock`;
    if (action.command === 'pause') return `${name} pause`;
    if (action.command === 'mop') return `${name} mop`;
    if (action.command === 'pulse') {
        const n = Math.max(1, Math.min(10, Number(action.pulse_count || 3) || 3));
        return `${name} pulse ×${n}`;
    }
    if (action.command === 'unlock') return `${name} unlock`;
    if (action.celsius != null || action.heating_setpoint != null) {
        let text = `${name} ${action.celsius ?? action.heating_setpoint}°`;
        const off = Number(action.off_after_sec || 0);
        if (off > 0) text += `, off after ${homeAutoFormatDuration(off)}`;
        return text;
    }
    if (action.brightness != null || action.command === 'brightness') {
        let text = `${name} ${action.brightness || 100}%`;
        if (action.adaptive) text += ', time of day';
        const off = Number(action.off_after_sec || 0);
        if (off > 0) text += `, off after ${homeAutoFormatDuration(off)}`;
        return text;
    }
    if (action.adaptive) {
        let text = `${name} time of day`;
        const off = Number(action.off_after_sec || 0);
        if (off > 0) text += `, off after ${homeAutoFormatDuration(off)}`;
        return text;
    }
    let text = `${name} on`;
    const off = Number(action.off_after_sec || 0);
    if (off > 0) text += `, off after ${homeAutoFormatDuration(off)}`;
    return text;
}

function homeAutoThresholdUnit(metric) {
    if (metric === 'humidity' || metric === 'battery') return '%';
    if (metric === 'export' || metric === 'solar' || metric === 'load' || metric === 'power') return 'W';
    if (metric === 'voltage') return 'V';
    if (metric === 'current') return 'A';
    return '°';
}

function homeAutoThresholdMetricLabel(metric) {
    if (metric === 'power') return 'watts';
    if (metric === 'voltage') return 'volts';
    if (metric === 'current') return 'amps';
    return metric;
}

function homeAutoThresholdFallback(metric) {
    if (metric === 'power') return 100;
    if (metric === 'voltage') return 230;
    if (metric === 'current') return 1;
    return 22;
}

function homeAutoThresholdStep(metric) {
    if (metric === 'current') return '0.01';
    if (metric === 'power' || metric === 'voltage') return '1';
    return '0.5';
}

function homeAutoThresholdEventSelected(trigger) {
    const metric = trigger.metric || 'temperature';
    const op = trigger.op === 'below' ? 'below' : 'above';
    if (metric === 'power') return op === 'below' ? 'power_below' : 'power_above';
    if (metric === 'voltage') return op === 'below' ? 'voltage_below' : 'voltage_above';
    if (metric === 'current') return op === 'below' ? 'current_below' : 'current_above';
    if (metric === 'humidity') return op === 'below' ? 'hum_below' : 'hum_above';
    return op === 'below' ? 'temp_below' : 'temp_above';
}

function homeAutoParseThresholdEvent(raw) {
    if (raw === 'power_above' || raw === 'power_below') {
        return { metric: 'power', op: raw.endsWith('below') ? 'below' : 'above' };
    }
    if (raw === 'voltage_above' || raw === 'voltage_below') {
        return { metric: 'voltage', op: raw.endsWith('below') ? 'below' : 'above' };
    }
    if (raw === 'current_above' || raw === 'current_below') {
        return { metric: 'current', op: raw.endsWith('below') ? 'below' : 'above' };
    }
    if (raw === 'hum_above' || raw === 'hum_below') {
        return { metric: 'humidity', op: raw.endsWith('below') ? 'below' : 'above' };
    }
    if (raw === 'temp_above' || raw === 'temp_below') {
        return { metric: 'temperature', op: raw.endsWith('below') ? 'below' : 'above' };
    }
    return null;
}

function homeAutoPowerwallOn() {
    if (!lastHub?.modules) return true;
    return Boolean(lastHub.modules.powerwall);
}

function homeAutoNightHoursOn() {
    return Boolean(lastVestaboardNightHoursEnabled);
}

function homeAutoVestaboardNightTrigger() {
    return { type: 'vestaboard_night', event: 'open' };
}

function homeAutoIsVestaboardNight(row) {
    return row?.type === 'vestaboard_night';
}

function homeAutoYarboOn() {
    if (!lastHub?.modules) return true;
    return Boolean(lastHub.modules.yarbo);
}

function homeAutoLymowOn() {
    if (!lastHub?.modules) return true;
    return Boolean(lastHub.modules.lymow);
}

function homeAutoRobotName(id) {
    return id === HOME_AUTO_LYMOW_ID ? 'Lymow' : 'Yarbo';
}

function homeAutoRobotTrigger(id, event = 'error') {
    const robot = id === HOME_AUTO_LYMOW_ID ? HOME_AUTO_LYMOW_ID : HOME_AUTO_YARBO_ID;
    let ev = String(event || 'error');
    if (robot === HOME_AUTO_YARBO_ID && (ev === 'rain' || ev === 'dry')) {
        // keep
    } else if (ev === 'plan_hold' || ev === 'plan_resume' || ev === 'heading_home') {
        // keep — shared Yarbo + Lymow
    } else if (ev === 'ok') {
        ev = 'ok';
    } else {
        ev = 'error';
    }
    return { type: 'robot', id: robot, event: ev };
}

function homeAutoRobotEventOptions(id, selected) {
    const opts = [
        ['error', 'Error'],
        ['ok', 'OK'],
    ];
    if (id === HOME_AUTO_YARBO_ID) {
        opts.push(['rain', 'Rain'], ['dry', 'Dry']);
    }
    opts.push(
        ['plan_hold', 'Plan hold'],
        ['plan_resume', 'Plan resume'],
        ['heading_home', 'Heading home'],
    );
    return opts.map(([value, label]) =>
        `<option value="${value}" ${selected === value ? 'selected' : ''}>${label}</option>`
    ).join('');
}

function homeAutoIsRobot(row) {
    return row?.type === 'robot' && (row.id === HOME_AUTO_YARBO_ID || row.id === HOME_AUTO_LYMOW_ID);
}

function homeAutoYarboAction(command, planId, planName) {
    const cmd = ['start_plan', 'return_to_dock', 'stop'].includes(command) ? command : 'stop';
    const action = { kind: 'yarbo', command: cmd };
    if (cmd === 'start_plan') {
        if (planId != null && planId !== '') action.plan_id = planId;
        if (planName) action.plan_name = planName;
    }
    return action;
}

/** @type {Array<{hash_id: string, name: string, enabled?: boolean}>} */
let homeAutoLymowZones = [];

function homeAutoLymowAction(command, zoneIds, zoneNames) {
    const cmd = ['start', 'pause', 'resume', 'dock', 'cancel'].includes(command) ? command : 'dock';
    const action = { kind: 'lymow', command: cmd };
    if (cmd === 'start') {
        const zones = Array.isArray(zoneIds)
            ? zoneIds.map((z) => String(z || '').trim()).filter(Boolean)
            : [];
        action.zones = zones;
        if (Array.isArray(zoneNames) && zoneNames.length) {
            action.zone_names = zoneNames.map((n) => String(n || '').trim()).filter(Boolean);
        }
    }
    return action;
}

async function homeAutoLoadLymowZones() {
    if (!homeAutoLymowOn()) return;
    try {
        const res = await fetch('/api/lymow.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'maps' }),
        });
        const data = await parseJsonResponse(res);
        const zones = Array.isArray(data.zones) ? data.zones : [];
        homeAutoLymowZones = zones.map((z) => ({
            hash_id: String(z.hash_id || z.hashId || '').trim(),
            name: String(z.name || z.hash_id || z.hashId || '').trim(),
            enabled: z.enabled !== false && z.isEnabled !== false,
        })).filter((z) => z.hash_id);
        if (Array.isArray(data.zones)) renderLymowZones(data.zones);
        if (autoPageOpen && autoDraft) renderHomeAutoEditor();
    } catch {
        homeAutoLymowZones = Array.isArray(homeAutoLymowZones) ? homeAutoLymowZones : [];
    }
}

async function homeAutoLoadPlans() {
    if (!homeAutoYarboOn()) return;
    try {
        const res = await fetch('/api/plans.php');
        const data = await res.json();
        homeAutoPlans = Array.isArray(data.plans) ? data.plans : [];
        if (autoDraft && homeAutoPlans[0]) {
            autoDraft.actions.forEach((action) => {
                if (action?.kind === 'yarbo' && action.command === 'start_plan' && (action.plan_id == null || action.plan_id === '')) {
                    action.plan_id = homeAutoPlans[0].id;
                    action.plan_name = homeAutoPlans[0].name || '';
                }
            });
        }
        if (autoPageOpen && autoDraft) renderHomeAutoEditor();
    } catch {
        homeAutoPlans = Array.isArray(homeAutoPlans) ? homeAutoPlans : [];
    }
}

function homeAutoPowerwallTrigger(metric, op = 'above', value) {
    const key = HOME_AUTO_PW_METRICS[metric] ? metric : 'battery';
    const spec = HOME_AUTO_PW_METRICS[key];
    const n = Number(value);
    return {
        type: 'threshold',
        id: HOME_AUTO_POWERWALL_ID,
        metric: key,
        op: op === 'below' ? 'below' : 'above',
        value: Number.isFinite(n) ? n : spec.value,
    };
}

function homeAutoIsPowerwallThreshold(row) {
    return row?.type === 'threshold' && row.id === HOME_AUTO_POWERWALL_ID;
}

function homeAutoSentence(rule, names) {
    const then = (rule.actions || []).map((action) => homeAutoThenPhrase(action, names)).join(', ') || '…';
    const hold = Number(rule.hold_sec || 0);
    let text = hold > 0
        ? `${homeAutoWhenJoinPhrase(rule, names)} (wait ${homeAutoFormatDuration(hold)}) → ${then}`
        : `${homeAutoWhenJoinPhrase(rule, names)} → ${then}`;
    const actionOff = (rule.actions || []).some((action) => Number(action.off_after_sec || 0) > 0);
    const off = Number(rule.off_after_sec || 0);
    const sunOff = homeAutoOffAtSunEvent(rule);
    const resume = Boolean(rule.resume_previous);
    if (resume && rule.off_when_false) text += ', then resume previous state when no longer true';
    else if (resume && sunOff) text += `, resume previous state at ${sunOff}`;
    else if (resume && !actionOff && off > 0) text += `, resume previous state after ${homeAutoFormatDuration(off)}`;
    else if (rule.off_when_false) text += ', then off when no longer true';
    else if (sunOff) text += `, off at ${sunOff}`;
    else if (!actionOff && off > 0) text += `, off after ${homeAutoFormatDuration(off)}`;
    return text;
}

function homeAutoNameLooksAuto(name, rule) {
    const n = String(name || '').trim();
    if (!n || n === 'Automation') return true;
    const sentence = homeAutoSentence(rule, homeAutoNames());
    if (n === sentence) return true;
    return n.length >= 64 && sentence.startsWith(n);
}

function homeAutoCloneValue(value) {
    return value == null ? value : JSON.parse(JSON.stringify(value));
}

function homeAutoDraftFromRule(rule, asCopy = false) {
    const triggers = homeAutoTriggers(rule).map((row) => homeAutoCloneValue(row));
    return {
        ...homeAutoBlankDraft(),
        id: asCopy ? '' : (rule.id || ''),
        name: asCopy ? '' : (rule.name || ''),
        enabled: rule.enabled !== false,
        trigger: triggers[0] || null,
        triggers,
        when_match: homeAutoWhenMatch(rule),
        conditions: (rule.conditions || []).map((row) => homeAutoCloneValue(row)),
        actions: (rule.actions || []).map((row) => homeAutoCloneValue(row)),
        off_after_sec: Number(rule.off_after_sec || 0),
        off_when_false: Boolean(rule.off_when_false),
        off_at_sun: homeAutoNormalizeOffAtSun(rule.off_at_sun),
        resume_previous: Boolean(rule.resume_previous),
        cooldown_sec: Number(rule.cooldown_sec || 30),
        hold_sec: Number(rule.hold_sec || 0),
    };
}

function homeAutoTriggers(rule = autoDraft) {
    if (!rule) return [];
    if (Array.isArray(rule.triggers) && rule.triggers.length) return rule.triggers.filter(Boolean);
    return rule.trigger ? [rule.trigger] : [];
}

function homeAutoWhenMatch(rule = autoDraft) {
    return String(rule?.when_match || 'any') === 'all' ? 'all' : 'any';
}

function homeAutoSetTriggers(list) {
    if (!autoDraft) return;
    autoDraft.triggers = (list || []).filter(Boolean);
    autoDraft.trigger = autoDraft.triggers[0] || null;
    if (autoDraft.triggers.length < 2) autoDraft.when_match = autoDraft.when_match === 'all' ? 'all' : 'any';
}

function homeAutoWhenJoinPhrase(rule, names) {
    const parts = homeAutoTriggers(rule).map((trigger) => homeAutoWhenPhrase(trigger, names));
    if (!parts.length) return 'When';
    return parts.join(homeAutoWhenMatch(rule) === 'all' ? ' and ' : ' or ');
}

function homeAutoBlankDraft() {
    return {
        id: '',
        name: '',
        enabled: true,
        trigger: null,
        triggers: [],
        when_match: 'any',
        conditions: [],
        actions: [],
        off_after_sec: 0,
        off_when_false: false,
        off_at_sun: null,
        resume_previous: false,
        cooldown_sec: 30,
        hold_sec: 0,
    };
}

function homeAutoNormalizeOffAtSun(raw) {
    if (!raw || typeof raw !== 'object') return null;
    const event = String(raw.event || '').toLowerCase();
    if (event !== 'sunset' && event !== 'sunrise') return null;
    let offset = Number(raw.offset_min || 0);
    if (!Number.isFinite(offset)) offset = 0;
    offset = Math.max(-180, Math.min(180, Math.round(offset)));
    return { event, offset_min: offset };
}

function homeAutoOffAtSunEvent(rule = autoDraft) {
    return homeAutoNormalizeOffAtSun(rule?.off_at_sun)?.event || '';
}

function homeAutoSyncName() {
    if (!autoDraft || autoNameLocked) return;
    autoDraft.name = homeAutoSentence(autoDraft, homeAutoNames());
    const input = document.getElementById('auto-name');
    if (input) input.value = autoDraft.name;
}

function homeAutoFollowName() {
    autoNameLocked = false;
    homeAutoSyncName();
}

function homeAutoUsesSun() {
    if (homeAutoTriggers().some((trigger) => trigger?.type === 'sun')) return true;
    if ((autoDraft?.conditions || []).some((cond) => cond?.type === 'sun_window')) return true;
    return Boolean(homeAutoOffAtSunEvent());
}

function homeAutoSunNeedsCoords() {
    return homeAutoUsesSun() && Boolean((homeDash.sun_coords || {}).needs_coords);
}

function homeLocationCoordsHintText(coords) {
    const c = coords || homeDash.sun_coords || {};
    if (c.needs_coords) {
        return 'Enter latitude and longitude, or tap Use this panel (timezone, the Pi’s public IP, or last Yarbo GPS). HTTP pages cannot use this browser’s GPS.';
    }
    if (c.saved || c.source === 'saved') {
        return 'Using the saved coordinates for Vestaboard Weather, sunrise/sunset, and adaptive lighting. HTTP pages cannot use this browser’s GPS.';
    }
    const src = c.source === 'gps'
        ? 'the last Yarbo GPS'
        : (c.source === 'ip'
            ? 'this panel’s public IP'
            : (c.source === 'timezone' ? 'this timezone (not saved yet — tap Save location to keep it)' : 'a guessed location'));
    return `Currently using ${src}. Edit the numbers and tap Save location, or Use this panel. HTTP pages cannot use this browser’s GPS.`;
}

function homeAutoCoordsHintText() {
    const coords = homeDash.sun_coords || {};
    if (coords.needs_coords) {
        return 'Sunrise and sunset need a location. Set it under Settings → Home (Use this panel, or enter latitude and longitude), then come back.';
    }
    const src = coords.source === 'gps'
        ? 'the last Yarbo GPS'
        : (coords.source === 'ip'
            ? 'this panel’s public IP'
            : (coords.source === 'timezone' ? 'this timezone' : 'the saved coordinates'));
    return `Sunrise and sunset use ${src}. Change it under Settings → Home. HTTP pages cannot use this browser’s GPS.`;
}

function fillHomeLocationSettings() {
    const coords = homeDash.sun_coords || {};
    const lat = document.getElementById('settings-home-lat');
    const lon = document.getElementById('settings-home-lon');
    if (lat && document.activeElement !== lat) {
        lat.value = Number.isFinite(Number(coords.latitude)) ? Number(coords.latitude) : '';
    }
    if (lon && document.activeElement !== lon) {
        lon.value = Number.isFinite(Number(coords.longitude)) ? Number(coords.longitude) : '';
    }
    const hint = document.getElementById('settings-home-location-hint');
    if (hint) hint.textContent = homeLocationCoordsHintText(coords);
}

async function ensureHomeLocationCoords() {
    if (homeDash?.sun_coords) return homeDash.sun_coords;
    try {
        const data = await homeApi();
        if (data?.sun_coords) homeDash.sun_coords = data.sun_coords;
    } catch {
        // Settings can still accept manual entry.
    }
    return homeDash.sun_coords || {};
}

async function homeAutoLocatePanel({ toast = true } = {}) {
    const btn = document.getElementById('settings-home-geo');
    if (btn) btn.disabled = true;
    const hint = document.getElementById('settings-home-location-hint');
    const result = document.getElementById('settings-home-location-result');
    try {
        const data = await homeApi({ action: 'automation_save', locate: true }, 30000);
        if (!data.ok) throw new Error(data.error || 'Could not find this panel’s location');
        if (data.sun_coords) homeDash.sun_coords = data.sun_coords;
        fillHomeLocationSettings();
        if (hint) hint.textContent = homeLocationCoordsHintText(data.sun_coords);
        const weatherMsg = homeLocationWeatherMessage(data.weather);
        if (result) {
            result.textContent = weatherMsg
                ? `Location saved from this panel. ${weatherMsg}`
                : 'Location saved from this panel.';
            result.className = data.weather && !data.weather.ok
                ? 'settings-cloud-result error'
                : 'settings-cloud-result success';
        }
        if (toast) {
            if (data.weather?.ok) showToast('Location saved — forecast OK', 'success');
            else if (data.weather?.error === 'fetch_failed') showToast('Location saved, but forecast fetch failed', 'error');
            else showToast('Location saved', 'success');
        }
        if (autoDraft) renderHomeAutoEditor();
        return data.sun_coords;
    } catch (err) {
        if (hint) {
            hint.textContent = err.message || 'Could not find this panel’s location. Enter latitude and longitude.';
        }
        if (result) {
            result.textContent = err.message || 'Could not find location';
            result.className = 'settings-cloud-result error';
        }
        if (toast) showToast(err.message || 'Could not find location', 'error');
        throw err;
    } finally {
        if (btn) btn.disabled = false;
    }
}

function homeLocationWeatherMessage(weather) {
    if (!weather || typeof weather !== 'object') return '';
    if (weather.pending) {
        return 'Forecast refresh started in the background — open Weather in a few seconds.';
    }
    if (weather.ok && Number.isFinite(Number(weather.temp_c))) {
        const label = weather.label ? ` · ${weather.label}` : '';
        return `Forecast OK: ${Number(weather.temp_c).toFixed(1)}°C${label}`;
    }
    if (weather.error === 'fetch_failed') {
        return 'Location saved, but this Pi could not reach a forecast service. Check internet/DNS on the Pi.';
    }
    if (weather.error === 'no_coords' || weather.error === 'bad_coords') {
        return 'Location did not stick — enter latitude and longitude again.';
    }
    return weather.error ? `Location saved, but forecast failed (${weather.error}).` : '';
}

async function saveHomeLocationSettings() {
    const lat = Number(document.getElementById('settings-home-lat')?.value);
    const lon = Number(document.getElementById('settings-home-lon')?.value);
    const btn = document.getElementById('settings-home-location-save');
    const result = document.getElementById('settings-home-location-result');
    if (!Number.isFinite(lat) || !Number.isFinite(lon)) {
        const msg = 'Enter latitude and longitude, or tap Use this panel';
        if (result) {
            result.textContent = msg;
            result.className = 'settings-cloud-result error';
        }
        throw new Error(msg);
    }
    if (lat < -90 || lat > 90 || lon < -180 || lon > 180) {
        const msg = 'Latitude must be −90…90 and longitude −180…180';
        if (result) {
            result.textContent = msg;
            result.className = 'settings-cloud-result error';
        }
        throw new Error(msg);
    }
    if (btn) btn.disabled = true;
    if (result) {
        result.textContent = 'Saving location…';
        result.className = 'settings-cloud-result hint';
    }
    try {
        // Keep this short — forecast refresh runs in the background on the Pi.
        const data = await homeApi({ action: 'automation_save', latitude: lat, longitude: lon }, 15000);
        if (!data.ok) throw new Error(data.error || 'Could not save location');
        if (data.sun_coords) homeDash.sun_coords = data.sun_coords;
        fillHomeLocationSettings();
        const weatherMsg = homeLocationWeatherMessage(data.weather);
        if (result) {
            result.textContent = weatherMsg
                ? `Saved ${lat.toFixed(4)}, ${lon.toFixed(4)}. ${weatherMsg}`
                : `Saved ${lat.toFixed(4)}, ${lon.toFixed(4)}.`;
            result.className = 'settings-cloud-result success';
        }
        showToast('Location saved', 'success');
        if (autoDraft) renderHomeAutoEditor();
        return data.sun_coords;
    } catch (err) {
        const msg = String(err?.message || 'Could not save location');
        // Safari Funnel blips often say Load failed after the Pi already wrote coords.
        if (/load failed|failed to fetch|networkerror|timed out/i.test(msg)) {
            try {
                await ensureHomeLocationCoords();
                fillHomeLocationSettings();
                if (homeDash.sun_coords?.saved) {
                    if (result) {
                        result.textContent = `Saved ${lat.toFixed(4)}, ${lon.toFixed(4)} (connection dropped — location is on the Pi).`;
                        result.className = 'settings-cloud-result success';
                    }
                    showToast('Location saved', 'success');
                    return homeDash.sun_coords;
                }
            } catch {
                // Fall through to the real error.
            }
        }
        if (result) {
            result.textContent = msg;
            result.className = 'settings-cloud-result error';
        }
        showToast(msg, 'error');
        throw err;
    } finally {
        if (btn) btn.disabled = false;
    }
}

function homeAutoTimezoneList() {
    let zones = [];
    try {
        if (typeof Intl !== 'undefined' && typeof Intl.supportedValuesOf === 'function') {
            zones = Intl.supportedValuesOf('timeZone');
        }
    } catch {
        zones = [];
    }
    if (!zones.length) {
        zones = ['UTC', 'Europe/London', 'Europe/Dublin', 'Europe/Paris', 'America/New_York', 'America/Chicago', 'America/Los_Angeles', 'Australia/Sydney'];
    }
    const extra = [homeDash.timezone?.name, homeDash.server_timezone, clientTimezone()].filter(Boolean);
    extra.forEach((z) => {
        if (!zones.includes(z)) zones = [z, ...zones];
    });
    return zones;
}

function homeAutoFillTimezoneSelect(selected) {
    const el = document.getElementById('auto-timezone');
    if (!el) return;
    const current = selected || homeDash.timezone?.name || homeDash.server_timezone || clientTimezone() || 'UTC';
    if (el.dataset.filled !== '1') {
        el.innerHTML = homeAutoTimezoneList().map((z) =>
            `<option value="${escapeHtml(z)}">${escapeHtml(z)}</option>`
        ).join('');
        el.dataset.filled = '1';
    }
    if (![...el.options].some((o) => o.value === current)) {
        const opt = document.createElement('option');
        opt.value = current;
        opt.textContent = current;
        el.appendChild(opt);
    }
    if (document.activeElement !== el) el.value = current;
}

async function homeAutoSaveTimezone(zone) {
    const next = String(zone || '').trim();
    if (!next) return;
    try {
        const data = await homeApi({ action: 'automation_save', timezone: next });
        if (!data.ok) throw new Error(data.error || 'Could not save timezone');
        if (data.timezone) homeDash.timezone = data.timezone;
        if (data.server_timezone) homeDash.server_timezone = data.server_timezone;
        if (data.runner) homeDash.runner = data.runner;
        const name = String(homeDash.timezone?.name || next);
        homeAutoTzTried = name !== 'UTC' && name !== 'Etc/UTC';
        renderHomeAutomations();
        showToast(`Times now use ${homeDash.timezone?.name || next}`, 'success');
    } catch (err) {
        showToast(err.message || 'Could not save timezone', 'error');
    }
}

let homeAutoTzTried = false;

async function homeAutoEnsureTimezone() {
    if (homeAutoTzTried) return;
    const client = clientTimezone();
    const info = homeDash.timezone || {};
    if (!client) return;
    const zone = String(info.name || homeDash.server_timezone || '');
    const savedUtc = zone === 'UTC' || zone === 'Etc/UTC';
    if (info.saved && !savedUtc) {
        homeAutoTzTried = true;
        return;
    }
    if (zone && !savedUtc) {
        homeAutoTzTried = true;
        return;
    }
    try {
        const data = await homeApi({ action: 'automation_save', timezone: client });
        if (data.ok) {
            homeAutoTzTried = true;
            if (data.timezone) homeDash.timezone = data.timezone;
            if (data.server_timezone) homeDash.server_timezone = data.server_timezone;
            if (data.runner) homeDash.runner = data.runner;
        }
    } catch {
        // Keep the OS clock; the picker still works.
    }
}

function openHomeAutomations({ updateHash = true } = {}) {
    const page = els.homeAutomationsPage;
    if (!page) return;
    if (settingsModalOpen) closeSettingsModal();
    if (mailPageOpen) closeMailPage({ updateHash: false });
    autoPageOpen = true;
    page.classList.remove('hidden');
    document.body.classList.add('home-automations-open');
    els.homeAutomationsOpen?.setAttribute('aria-expanded', 'true');
    if (updateHash && location.hash !== '#automations') {
        history.replaceState(null, '', `${location.pathname}${location.search}#automations`);
    }
    autoDraft = null;
    autoNameLocked = false;
    if (homeAutoYarboOn()) homeAutoLoadPlans();
    if (homeAutoLymowOn()) homeAutoLoadLymowZones();
    loadHomeDashboard({ force: true }).then(async () => {
        await homeAutoEnsureTimezone();
        if (homeAutoYarboOn()) await homeAutoLoadPlans();
        if (homeAutoLymowOn()) await homeAutoLoadLymowZones();
        if (autoPageOpen) renderHomeAutomations();
    }).catch(() => {});
    renderHomeAutomations();
}

function closeHomeAutomations({ updateHash = true } = {}) {
    const page = els.homeAutomationsPage;
    if (!page) return;
    page.classList.add('hidden');
    document.body.classList.remove('home-automations-open');
    autoPageOpen = false;
    autoDraft = null;
    els.homeAutomationsOpen?.setAttribute('aria-expanded', 'false');
    if (updateHash && homeAutoHashOpen()) {
        history.replaceState(null, '', `${location.pathname}${location.search}`);
    }
}

function renderHomeAutomations() {
    const tz = document.getElementById('home-automations-tz');
    const info = homeDash.timezone || {};
    const zone = info.name || homeDash.server_timezone || '';
    const clock = info.clock || '';
    if (tz) {
        const utc = zone === 'UTC' || zone === 'Etc/UTC';
        if (utc && clock) {
            tz.textContent = `Times use UTC (now ${clock}). Pick your local timezone — 21:00 means 21:00 UTC, not your wall clock.`;
        } else if (utc) {
            tz.textContent = 'Times use UTC. Pick your local timezone or 21:00 means 21:00 UTC.';
        } else if (zone && clock) tz.textContent = `Times use ${zone} (now ${clock}).`;
        else if (zone) tz.textContent = `Times use ${zone}.`;
        else tz.textContent = 'Times use this panel’s timezone.';
    }
    homeAutoFillTimezoneSelect(zone);
    const runnerEl = document.getElementById('home-automations-runner');
    const runner = homeDash.runner || {};
    const panelVer = document.documentElement.getAttribute('data-panel-version') || '';
    if (runnerEl) {
        const stale = !runner.running;
        const err = String(runner.last_error || '').trim();
        const tick = runner.clock_hm || clock || '';
        runnerEl.classList.remove('hidden');
        if (stale) {
            runnerEl.textContent = `Runner is not active${panelVer ? ` (${panelVer})` : ''}, so times cannot fire and Last ran stays empty. Opening this page starts it — wait a few seconds. If this remains, restart the panel (Settings → Panel updates).`;
        } else if (err) {
            runnerEl.textContent = `Runner is active${panelVer ? ` (${panelVer})` : ''}. Last tick ${tick || '—'}. ${err}`;
        } else {
            runnerEl.textContent = `Runner is active${panelVer ? ` (${panelVer})` : ''}. Last tick ${tick || '—'}.`;
        }
    }
    const list = document.getElementById('home-automations-list');
    const editor = document.getElementById('home-automations-editor');
    if (!list || !editor) return;
    if (autoDraft) {
        list.classList.add('hidden');
        editor.classList.remove('hidden');
        renderHomeAutoEditor();
        return;
    }
    editor.classList.add('hidden');
    list.classList.remove('hidden');
    const rules = homeDash.automations || [];
    const names = homeAutoNames();
    let html = `<div class="auto-row-actions" style="justify-content:flex-start;margin-bottom:0.35rem">
        <button type="button" class="btn" data-auto-new>New automation</button>
    </div>`;
    if (!rules.length) {
        html += `<p class="hint">Drag a When and a Then. Or start from one of these.</p>
        <div class="auto-starters">
            <button type="button" class="auto-starter" data-auto-starter="sunset"><strong>Lights at sunset</strong><span class="hint">Turn a light on when the sun goes down.</span></button>
            <button type="button" class="auto-starter" data-auto-starter="motion"><strong>Motion → scene</strong><span class="hint">A sensor runs a scene, then turns off after 5 minutes.</span></button>
            <button type="button" class="auto-starter" data-auto-starter="timeout"><strong>Off after 30 minutes</strong><span class="hint">If a light stays on, turn it off.</span></button>
            <button type="button" class="auto-starter" data-auto-starter="door"><strong>Door open 5 minutes</strong><span class="hint">If a door stays open, turn a light on.</span></button>
        </div>`;
        list.innerHTML = html;
        return;
    }
    html += rules.map((rule) => {
        const sentence = homeAutoSentence(rule, names);
        const lastAt = runner.last_fire_at && runner.last_fire_at[rule.id];
        const lastHm = runner.last_fire_hm && runner.last_fire_hm[rule.id];
        const thenErr = String((runner.then_error && runner.then_error[rule.id]) || '').trim();
        const ago = lastAt ? formatTimeAgo(lastAt) : (lastHm ? { text: lastHm, title: lastHm } : null);
        let lastHint = 'Not run yet.';
        if (ago && thenErr) lastHint = `Tried ${ago.text}. Then failed: ${thenErr}`;
        else if (ago) lastHint = `Last ran ${ago.text}.`;
        else if (thenErr) lastHint = `Then failed: ${thenErr}`;
        const lastTitle = ago && ago.title ? ` title="${escapeHtml(ago.title)}"` : '';
        return `<article class="auto-row" data-auto-id="${escapeHtml(rule.id)}">
            <div class="auto-row-main">
                <div class="auto-row-name">${escapeHtml(rule.name || sentence)}</div>
                <p class="hint">${escapeHtml(sentence)}</p>
                <p class="hint auto-row-last"${lastTitle}>${escapeHtml(lastHint)}</p>
            </div>
            <div class="auto-row-actions">
                <label class="hint" style="display:flex;gap:0.35rem;align-items:center">
                    <input type="checkbox" data-auto-enable ${rule.enabled ? 'checked' : ''}> On
                </label>
                <button type="button" class="btn btn-secondary btn-compact" data-auto-edit>Edit</button>
                <button type="button" class="btn btn-secondary btn-compact" data-auto-copy>Copy</button>
                <button type="button" class="btn btn-secondary btn-compact" data-auto-del>Delete</button>
            </div>
        </article>`;
    }).join('');
    html += '<p class="hint">New automations run in the background. You can close this page.</p>';
    list.innerHTML = html;
}

function homeAutoDurationParts(sec) {
    const n = Number(sec) || 300;
    if (n % 3600 === 0 && n >= 3600) return { value: n / 3600, unit: 3600 };
    if (n % 60 === 0 && n >= 60) return { value: n / 60, unit: 60 };
    return { value: n, unit: 1 };
}

function homeAutoDayButtons(days) {
    const selected = Array.isArray(days) ? days.map(Number) : [];
    const all = selected.length === 0;
    const labels = ['S', 'M', 'T', 'W', 'T', 'F', 'S'];
    return `<span class="auto-days" data-auto-days>${labels.map((label, i) =>
        `<button type="button" data-day="${i}" class="${all || selected.includes(i) ? 'is-on' : ''}">${label}</button>`
    ).join('')}</span>`;
}

function renderHomeAutoEditor() {
    if (!autoDraft) return;
    homeAutoClampDraft();
    const nameEl = document.getElementById('auto-name');
    if (nameEl && document.activeElement !== nameEl) nameEl.value = autoDraft.name || '';
    const sun = homeAutoUsesSun();
    const hint = document.getElementById('auto-coords-hint');
    if (hint) {
        hint.hidden = !sun;
        if (sun) hint.textContent = homeAutoCoordsHintText();
    }
    document.getElementById('auto-when-chips').innerHTML = homeAutoWhenChipsHtml();
    const thenBulk = document.getElementById('auto-then-bulk');
    if (thenBulk) {
        const bulkHtml = homeAutoThenBulkHtml();
        thenBulk.innerHTML = bulkHtml;
        thenBulk.hidden = !bulkHtml;
        thenBulk.classList.toggle('hidden', !bulkHtml);
    }
    document.getElementById('auto-then-chips').innerHTML = (autoDraft.actions || []).map((action, i) => homeAutoThenChipHtml(action, i)).join('')
        || '<p class="hint">Drop a light or scene here.</p>';
    document.getElementById('auto-if-chips').innerHTML = (autoDraft.conditions || []).map((cond, i) => homeAutoIfChipHtml(cond, i)).join('');
    if ((autoDraft.conditions || []).length) document.getElementById('auto-if')?.setAttribute('open', '');
    const pwIf = document.querySelector('#home-automations-editor [data-auto-if="powerwall"]');
    if (pwIf) pwIf.classList.toggle('hidden', !homeAutoPowerwallOn());
    const yarboIf = document.querySelector('#home-automations-editor [data-auto-if="yarbo"]');
    if (yarboIf) yarboIf.classList.toggle('hidden', !homeAutoYarboOn());
    const lymowIf = document.querySelector('#home-automations-editor [data-auto-if="lymow"]');
    if (lymowIf) lymowIf.classList.toggle('hidden', !homeAutoLymowOn());
    homeAutoSyncHoldField();
    homeAutoSyncOffAfterFields();
    renderHomeAutoTray();
}

function homeAutoClampDraft() {
    if (!autoDraft) return;
    homeAutoSanitizeThenLooks();
    homeAutoSetTriggers(homeAutoTriggers());
    homeAutoTriggers().forEach((trigger) => {
        if (trigger?.type !== 'device') return;
        const d = homeAutoDeviceById(trigger.id);
        const events = homeAutoWhenEvents(d || { id: trigger.id, kind: 'light' });
        const allowed = events.map(([v]) => v);
        if (allowed.length && !allowed.includes(trigger.event)) {
            trigger.event = allowed[0];
            if (homeAutoDurationEvent(trigger.event)) {
                trigger.for_sec = trigger.for_sec || 300;
            } else {
                delete trigger.for_sec;
            }
        }
    });
    (autoDraft.conditions || []).forEach((cond) => {
        if (!cond || cond.type !== 'device') return;
        const states = homeAutoIfStateOptions(homeAutoDeviceById(cond.id));
        if (states.length && !states.some(([v]) => v === cond.state)) {
            cond.state = states[0][0];
        }
        if (cond.state !== 'motion') {
            delete cond.within_sec;
        }
        if (cond.state !== 'no_motion') {
            delete cond.for_sec;
        }
    });
}

function homeAutoSyncHoldField() {
    if (!autoDraft) return;
    const el = document.getElementById('auto-hold-sec');
    if (el && document.activeElement !== el) el.value = String(Number(autoDraft.hold_sec || 0));
}

function homeAutoOffAfterParts(sec) {
    const n = Math.max(0, Number(sec) || 0);
    if (n >= 3600 && n % 3600 === 0) return { value: n / 3600, unit: 3600 };
    if (n >= 60 && n % 60 === 0) return { value: n / 60, unit: 60 };
    if (n > 0) return { value: n, unit: 1 };
    return { value: 5, unit: 60 };
}

function homeAutoReadOffAfterMode() {
    return document.getElementById('auto-off-after-enabled')?.value || '0';
}

function homeAutoReadOffAfter() {
    const mode = homeAutoReadOffAfterMode();
    if (mode !== '1' && mode !== 'resume-1') return 0;
    const value = Number(document.getElementById('auto-off-after-value')?.value || 5);
    const unit = Number(document.getElementById('auto-off-after-unit')?.value || 60);
    return Math.max(1, Math.round(value * unit));
}

function homeAutoReadOffWhenFalse() {
    const mode = homeAutoReadOffAfterMode();
    return mode === 'false' || mode === 'resume';
}

function homeAutoReadOffAtSun() {
    const mode = homeAutoReadOffAfterMode();
    if (mode === 'sunset' || mode === 'sunrise') return { event: mode, offset_min: 0 };
    if (mode === 'resume-sunset') return { event: 'sunset', offset_min: 0 };
    if (mode === 'resume-sunrise') return { event: 'sunrise', offset_min: 0 };
    return null;
}

function homeAutoReadResumePrevious() {
    const mode = homeAutoReadOffAfterMode();
    return mode === 'resume' || mode === 'resume-1' || mode === 'resume-sunset' || mode === 'resume-sunrise';
}

function homeAutoApplyOffAfterMode() {
    if (!autoDraft) return;
    autoDraft.resume_previous = homeAutoReadResumePrevious();
    autoDraft.off_when_false = homeAutoReadOffWhenFalse();
    autoDraft.off_at_sun = homeAutoReadOffAtSun();
    if (autoDraft.off_when_false || autoDraft.off_at_sun) {
        autoDraft.off_after_sec = 0;
        homeAutoApplyOffAfterToActions(0);
        return;
    }
    autoDraft.off_after_sec = homeAutoReadOffAfter();
    homeAutoApplyOffAfterToActions(autoDraft.off_after_sec);
}

function homeAutoSyncOffAfterFields() {
    if (!autoDraft) return;
    const row = document.getElementById('auto-off-after');
    const enabled = document.getElementById('auto-off-after-enabled');
    const valueEl = document.getElementById('auto-off-after-value');
    const unitEl = document.getElementById('auto-off-after-unit');
    const fields = document.getElementById('auto-off-after-fields');
    const hint = document.getElementById('auto-off-after-hint');
    const show = homeAutoThenHasOffAfter();
    row?.classList.toggle('hidden', !show);
    if (!show) return;
    const resume = Boolean(autoDraft.resume_previous);
    const whenFalse = Boolean(autoDraft.off_when_false);
    const sunOff = homeAutoOffAtSunEvent(autoDraft);
    const sec = Number(autoDraft.off_after_sec || 0);
    const timerOn = !whenFalse && !sunOff && sec > 0;
    if (enabled && document.activeElement !== enabled) {
        if (resume && whenFalse) enabled.value = 'resume';
        else if (resume && sunOff) enabled.value = `resume-${sunOff}`;
        else if (resume && timerOn) enabled.value = 'resume-1';
        else if (whenFalse) enabled.value = 'false';
        else if (sunOff) enabled.value = sunOff;
        else enabled.value = timerOn ? '1' : '0';
    }
    fields?.classList.toggle('hidden', !timerOn);
    if (hint) {
        if (resume && whenFalse) {
            hint.textContent = 'Saves on/off, brightness, and colour before Then runs, then puts each light back once When (and Only if) is no longer true. Trigger delay applies both ways.';
        } else if (resume && sunOff) {
            hint.textContent = `Saves each light’s look before Then, then restores it at the next ${sunOff}. Needs a location below.`;
        } else if (resume && timerOn) {
            hint.textContent = 'Saves each light’s look before Then, then restores it after the timer. If this fires again, the timer restarts.';
        } else if (whenFalse) {
            hint.textContent = 'Turns off what Then turned on once When (and Only if) is no longer true. Trigger delay applies both ways, so a brief dip does not chatter.';
        } else if (sunOff) {
            hint.textContent = `After Then runs, turn those lights or the scene off at the next ${sunOff}. Needs a location below. If this fires again, it reschedules to the next ${sunOff}.`;
        } else if (timerOn) {
            hint.textContent = 'After Then runs, turn those lights or the scene off. If this fires again, the timer restarts.';
        } else {
            hint.textContent = 'Leave lights and scenes as Then set them.';
        }
    }
    if (timerOn) {
        const parts = homeAutoOffAfterParts(sec);
        if (valueEl && document.activeElement !== valueEl) valueEl.value = String(parts.value);
        if (unitEl && document.activeElement !== unitEl) unitEl.value = String(parts.unit);
    }
}

function homeAutoWhenChipsHtml() {
    const triggers = homeAutoTriggers();
    if (!triggers.length) return '<p class="hint">Drop Time, Sunset, a door, a sensor, Powerwall, or robot Error here. You can add more than one.</p>';
    const match = homeAutoWhenMatch();
    const join = match === 'all' ? 'and' : 'or';
    let html = '';
    if (triggers.length > 1) {
        html += `<div class="auto-when-join">
            <button type="button" data-auto-when-match="any" class="${match === 'any' ? 'is-on' : ''}">Any (or)</button>
            <button type="button" data-auto-when-match="all" class="${match === 'all' ? 'is-on' : ''}">All (and)</button>
        </div>`;
    }
    html += triggers.map((trigger, i) => {
        const chip = homeAutoWhenChipHtml(trigger, i);
        if (i === 0) return chip;
        return `<span class="auto-when-op">${join}</span>${chip}`;
    }).join('');
    return html;
}

function homeAutoWhenChipHtml(trigger, index = 0) {
    if (!trigger) return '';
    const iAttr = `data-auto-when-i="${index}"`;
    if (trigger.type === 'time') {
        return `<div class="auto-chip auto-chip--clock" data-auto-when ${iAttr}>
            At <input type="time" data-auto-at value="${escapeHtml(trigger.at || '21:00')}" step="60">
            ${homeAutoDayButtons(trigger.days)}
            <button type="button" class="auto-chip-x" data-auto-clear-when="${index}" aria-label="Remove">✕</button>
        </div>`;
    }
    if (trigger.type === 'sun') {
        return `<div class="auto-chip auto-chip--clock" data-auto-when ${iAttr}>
            <select data-auto-sun>
                <option value="sunset" ${trigger.event === 'sunset' ? 'selected' : ''}>Sunset</option>
                <option value="sunrise" ${trigger.event === 'sunrise' ? 'selected' : ''}>Sunrise</option>
            </select>
            <input type="number" data-auto-offset value="${Number(trigger.offset_min || 0)}" step="5"> min
            <button type="button" class="auto-chip-x" data-auto-clear-when="${index}" aria-label="Remove">✕</button>
        </div>`;
    }
    if (homeAutoIsRobot(trigger)) {
        const name = homeAutoRobotName(trigger.id);
        const event = ['ok', 'rain', 'dry', 'plan_hold', 'plan_resume', 'heading_home'].includes(trigger.event) ? trigger.event : 'error';
        return `<div class="auto-chip auto-chip--robot" data-auto-when ${iAttr}>
            ${escapeHtml(name)}
            <select data-auto-robot-event aria-label="${escapeHtml(name)} when">
                ${homeAutoRobotEventOptions(trigger.id, event)}
            </select>
            <button type="button" class="auto-chip-x" data-auto-clear-when="${index}" aria-label="Remove">✕</button>
        </div>`;
    }
    if (homeAutoIsVestaboardNight(trigger)) {
        return `<div class="auto-chip auto-chip--note" data-auto-when ${iAttr}>
            Night door/window open
            <button type="button" class="auto-chip-x" data-auto-clear-when="${index}" aria-label="Remove">✕</button>
        </div>`;
    }
    if (trigger.type === 'threshold') {
        if (homeAutoIsPowerwallThreshold(trigger)) {
            const metric = HOME_AUTO_PW_METRICS[trigger.metric] ? trigger.metric : 'battery';
            const spec = HOME_AUTO_PW_METRICS[metric];
            const op = trigger.op === 'below' ? 'below' : 'above';
            return `<div class="auto-chip auto-chip--powerwall" data-auto-when ${iAttr}>
                Powerwall
                <select data-auto-pw-metric aria-label="Powerwall value">
                    ${Object.entries(HOME_AUTO_PW_METRICS).map(([id, row]) =>
                        `<option value="${id}" ${id === metric ? 'selected' : ''}>${row.label}</option>`
                    ).join('')}
                </select>
                <select data-auto-pw-op aria-label="Above or below">
                    <option value="above" ${op === 'above' ? 'selected' : ''}>above</option>
                    <option value="below" ${op === 'below' ? 'selected' : ''}>below</option>
                </select>
                <input type="number" data-auto-thresh value="${escapeHtml(String(trigger.value ?? spec.value))}" step="${spec.step}">
                ${escapeHtml(spec.unit)}
                <button type="button" class="auto-chip-x" data-auto-clear-when="${index}" aria-label="Remove">✕</button>
            </div>`;
        }
        const d = homeAutoDeviceById(trigger.id);
        const metric = trigger.metric || 'temperature';
        const events = homeAutoWhenEvents(d || {
            id: trigger.id,
            kind: ['power', 'voltage', 'current'].includes(metric) ? 'plug' : 'sensor',
        });
        const selected = homeAutoThresholdEventSelected(trigger);
        const threshOpts = events.filter(([v]) => homeAutoParseThresholdEvent(v));
        const options = (threshOpts.length ? threshOpts : [
            ['temp_above', 'temperature above'],
            ['temp_below', 'temperature below'],
            ['hum_above', 'humidity above'],
            ['hum_below', 'humidity below'],
            ['power_above', 'watts above'],
            ['power_below', 'watts below'],
            ['voltage_above', 'volts above'],
            ['voltage_below', 'volts below'],
            ['current_above', 'amps above'],
            ['current_below', 'amps below'],
        ]).map(([v, label]) =>
            `<option value="${v}" ${v === selected ? 'selected' : ''}>${label}</option>`
        ).join('');
        const unit = homeAutoThresholdUnit(metric);
        return `<div class="auto-chip" data-auto-when ${iAttr}>
            ${homeAutoChipNameHtml(d || { name: trigger.id })}
            <select data-auto-event>${options}</select>
            <input type="number" data-auto-thresh value="${escapeHtml(String(trigger.value ?? homeAutoThresholdFallback(metric)))}" step="${homeAutoThresholdStep(metric)}">
            ${unit && unit !== '°' ? escapeHtml(unit) : ''}
            <button type="button" class="auto-chip-x" data-auto-clear-when="${index}" aria-label="Remove">✕</button>
            ${homeAutoChipMetaHtml(d)}
        </div>`;
    }
    const d = homeAutoDeviceById(trigger.id);
    const events = homeAutoWhenEvents(d || { id: trigger.id, kind: 'light' });
    const eventName = trigger.event || 'turns_on';
    const dur = homeAutoDurationEvent(eventName) ? homeAutoDurationParts(trigger.for_sec || 300) : null;
    if (events.some(([value]) => value === 'press')) {
        const start = ['press', 'double', 'hold'].includes(eventName) ? eventName : 'press';
        const stop = ['press', 'double', 'hold'].includes(trigger.stop_event) && trigger.stop_event !== start
            ? trigger.stop_event
            : '';
        const startOpts = events.map(([value, label]) =>
            `<option value="${value}" ${value === start ? 'selected' : ''}>${label}</option>`
        ).join('');
        const stopOpts = `<option value="" ${stop === '' ? 'selected' : ''}>never</option>${events.filter(([value]) => value !== start).map(([value, label]) =>
            `<option value="${value}" ${value === stop ? 'selected' : ''}>${label}</option>`
        ).join('')}`;
        return `<div class="auto-chip auto-chip--button" data-auto-when ${iAttr}>
            ${homeAutoChipNameHtml(d || { name: trigger.id })}
            <select data-auto-event aria-label="Starts the automation when">${startOpts}</select>
            <span class="auto-chip-join">starts it</span>
            <select data-auto-stop aria-label="Turns it off when">${stopOpts}</select>
            <span class="auto-chip-join">turns it off</span>
            <button type="button" class="auto-chip-x" data-auto-clear-when="${index}" aria-label="Remove">✕</button>
            <span class="auto-chip-meta">The first choice runs Then. The second turns off what Then turned on. Never means this button will not turn it off.</span>
            ${homeAutoChipMetaHtml(d)}
        </div>`;
    }
    return `<div class="auto-chip" data-auto-when ${iAttr}>
        ${homeAutoChipNameHtml(d || { name: trigger.id })}
        <select data-auto-event>${events.map(([v, label]) =>
            `<option value="${v}" ${v === eventName ? 'selected' : ''}>${label}</option>`
        ).join('')}</select>
        ${dur ? `<input type="number" min="1" data-auto-for value="${dur.value}">
            <select data-auto-for-unit>
                <option value="1" ${dur.unit === 1 ? 'selected' : ''}>sec</option>
                <option value="60" ${dur.unit === 60 ? 'selected' : ''}>min</option>
                <option value="3600" ${dur.unit === 3600 ? 'selected' : ''}>hr</option>
            </select>` : ''}
        <button type="button" class="auto-chip-x" data-auto-clear-when="${index}" aria-label="Remove">✕</button>
        ${homeAutoChipMetaHtml(d)}
    </div>`;
}

function homeAutoThenChipHtml(action, index) {
    if (action.kind === 'yarbo') {
        const cmd = action.command || 'stop';
        let body = 'Stop';
        if (cmd === 'return_to_dock') body = 'Dock';
        if (cmd === 'start_plan') {
            const selected = action.plan_id != null ? String(action.plan_id) : '';
            const opts = homeAutoPlans.map((plan) => {
                const id = String(plan.id ?? '');
                return `<option value="${escapeHtml(id)}" ${id === selected ? 'selected' : ''}>${escapeHtml(plan.name || id)}</option>`;
            });
            if (!opts.length) {
                opts.push(`<option value="">No plans yet</option>`);
            }
            body = `Start <select data-auto-yarbo-plan aria-label="Work plan">${opts.join('')}</select>`;
        }
        return `<div class="auto-chip auto-chip--robot" data-auto-then="${index}">
            ${body}
            <button type="button" class="auto-chip-x" data-auto-then-x="${index}" aria-label="Remove">✕</button>
        </div>`;
    }
    if (action.kind === 'lymow') {
        const labels = { start: 'Start', pause: 'Pause', resume: 'Resume', dock: 'Dock', cancel: 'Cancel' };
        const body = labels[action.command] || 'Lymow';
        let extra = '';
        if (action.command === 'start') {
            const selected = new Set((action.zones || []).map(String));
            const opts = (homeAutoLymowZones.length ? homeAutoLymowZones : (action.zones || []).map((id) => ({
                hash_id: id,
                name: (action.zone_names || [])[(action.zones || []).indexOf(id)] || id,
            }))).map((z) => {
                const id = String(z.hash_id || z);
                const name = String(z.name || id);
                return `<option value="${escapeHtml(id)}" ${selected.has(id) ? 'selected' : ''}>${escapeHtml(name)}</option>`;
            });
            if (!opts.length) {
                opts.push('<option value="">Refresh Lymow zones first</option>');
            }
            extra = ` <select multiple data-auto-lymow-zones aria-label="Lymow zones" size="${Math.min(4, Math.max(2, opts.length))}">${opts.join('')}</select>`;
        }
        return `<div class="auto-chip auto-chip--robot" data-auto-then="${index}">
            Lymow ${body}${extra}
            <button type="button" class="auto-chip-x" data-auto-then-x="${index}" aria-label="Remove">✕</button>
        </div>`;
    }
    const isScene = action.kind === 'scene';
    const d = isScene
        ? { id: `scene:${action.id}`, kind: 'scene', name: homeAutoSceneById(action.id)?.name || 'Scene' }
        : homeAutoDeviceById(action.id) || { id: action.id, kind: 'light', name: action.id };
    const cmds = homeAutoThenCommands(d);
    const cmd = action.command || (isScene ? 'run' : 'on');
    if (cmd === 'brightness' && !cmds.some(([v]) => v === 'brightness')) cmds.push(['brightness', 'Brightness']);
    return `<div class="auto-chip${isScene ? ' auto-chip--scene' : ''}" draggable="true" data-auto-then="${index}">
        ${homeAutoChipNameHtml(d)}
        <select data-auto-cmd>${cmds.map(([v, label]) =>
            `<option value="${v}" ${v === cmd ? 'selected' : ''}>${label}</option>`
        ).join('')}</select>
        ${homeAutoThenParamsHtml(d, action, cmd)}
        <button type="button" class="auto-chip-x" data-auto-then-x="${index}" aria-label="Remove">✕</button>
        ${isScene ? '' : homeAutoChipMetaHtml(d)}
    </div>`;
}

function homeAutoIfChipHtml(cond, index) {
    if (homeAutoIsRobot(cond)) {
        const name = homeAutoRobotName(cond.id);
        const event = ['ok', 'rain', 'dry', 'plan_hold', 'plan_resume', 'heading_home'].includes(cond.event) ? cond.event : 'error';
        return `<div class="auto-chip auto-chip--robot" data-auto-if-i="${index}">
            ${escapeHtml(name)}
            <select data-auto-if-robot-event aria-label="${escapeHtml(name)} only if">
                ${homeAutoRobotEventOptions(cond.id, event)}
            </select>
            <button type="button" class="auto-chip-x" data-auto-if-x="${index}" aria-label="Remove">✕</button>
        </div>`;
    }
    if (homeAutoIsVestaboardNight(cond)) {
        return `<div class="auto-chip auto-chip--note" data-auto-if-i="${index}">
            Night door/window open
            <button type="button" class="auto-chip-x" data-auto-if-x="${index}" aria-label="Remove">✕</button>
        </div>`;
    }
    if (cond.type === 'time_window') {
        return `<div class="auto-chip auto-chip--clock" data-auto-if-i="${index}">
            Between <input type="time" data-auto-if-start value="${escapeHtml(cond.start || '08:00')}">
            and <input type="time" data-auto-if-end value="${escapeHtml(cond.end || '22:00')}">
            <button type="button" class="auto-chip-x" data-auto-if-x="${index}" aria-label="Remove">✕</button>
        </div>`;
    }
    if (homeAutoIsPowerwallThreshold(cond)) {
        const metric = HOME_AUTO_PW_METRICS[cond.metric] ? cond.metric : 'battery';
        const spec = HOME_AUTO_PW_METRICS[metric];
        const op = cond.op === 'below' ? 'below' : 'above';
        return `<div class="auto-chip auto-chip--powerwall" data-auto-if-i="${index}">
            Powerwall
            <select data-auto-if-pw-metric aria-label="Powerwall value">
                ${Object.entries(HOME_AUTO_PW_METRICS).map(([id, row]) =>
                    `<option value="${id}" ${id === metric ? 'selected' : ''}>${row.label}</option>`
                ).join('')}
            </select>
            <select data-auto-if-pw-op aria-label="Above or below">
                <option value="above" ${op === 'above' ? 'selected' : ''}>above</option>
                <option value="below" ${op === 'below' ? 'selected' : ''}>below</option>
            </select>
            <input type="number" data-auto-if-thresh value="${escapeHtml(String(cond.value ?? spec.value))}" step="${spec.step}">
            ${escapeHtml(spec.unit)}
            <button type="button" class="auto-chip-x" data-auto-if-x="${index}" aria-label="Remove">✕</button>
        </div>`;
    }
    if (cond.type === 'threshold' && cond.id && cond.id !== HOME_AUTO_POWERWALL_ID) {
        const d = homeAutoDeviceById(cond.id) || { id: cond.id, kind: 'plug', name: cond.id };
        const states = homeAutoIfStateOptions(d);
        const selected = homeAutoThresholdEventSelected(cond);
        const metric = cond.metric || 'power';
        const unit = homeAutoThresholdUnit(metric);
        return `<div class="auto-chip auto-chip--if-device" data-auto-if-i="${index}">
            ${homeAutoChipNameHtml(d)}
            is
            <select data-auto-if-state>
                ${states.map(([v, label]) =>
                    `<option value="${v}" ${v === selected ? 'selected' : ''}>${escapeHtml(label)}</option>`
                ).join('')}
            </select>
            <input type="number" data-auto-if-thresh value="${escapeHtml(String(cond.value ?? homeAutoThresholdFallback(metric)))}" step="${homeAutoThresholdStep(metric)}">
            ${unit && unit !== '°' ? escapeHtml(unit) : ''}
            <button type="button" class="auto-chip-x" data-auto-if-x="${index}" aria-label="Remove">✕</button>
        </div>`;
    }
    if (cond.type === 'sun_window') {
        const start = cond.start === 'sunrise' ? 'sunrise' : 'sunset';
        const end = cond.end === 'sunset' ? 'sunset' : 'sunrise';
        const opt = (value, selected) =>
            `<option value="${value}" ${value === selected ? 'selected' : ''}>${value === 'sunrise' ? 'Sunrise' : 'Sunset'}</option>`;
        return `<div class="auto-chip auto-chip--clock" data-auto-if-i="${index}">
            Between <select data-auto-if-sun-start aria-label="Only if from">${opt('sunset', start)}${opt('sunrise', start)}</select>
            and <select data-auto-if-sun-end aria-label="Only if until">${opt('sunrise', end)}${opt('sunset', end)}</select>
            <button type="button" class="auto-chip-x" data-auto-if-x="${index}" aria-label="Remove">✕</button>
        </div>`;
    }
    const devices = homeAutoAllDevices().filter((d) => d.id !== autoDraft?.trigger?.id);
    const query = homeAutoIfDeviceQuery.get(index) || '';
    const groups = homeAutoIfDeviceSelectGroupsFiltered(devices, cond.id, query);
    const opts = groups.map((group) =>
        `<optgroup label="${escapeHtml(group.label)}">${group.items.map((d) =>
            `<option value="${escapeHtml(d.id)}" ${d.id === cond.id ? 'selected' : ''}>${escapeHtml(homeAutoDeviceOptionLabel(d))}</option>`
        ).join('')}</optgroup>`
    ).join('');
    const selected = homeAutoDeviceById(cond.id) || devices[0];
    const states = homeAutoIfStateOptions(selected);
    const state = states.some(([v]) => v === cond.state) ? cond.state : (states[0] ? states[0][0] : 'on');
    const threshParsed = homeAutoParseThresholdEvent(state);
    const threshMetric = threshParsed?.metric || 'power';
    const threshUnit = homeAutoThresholdUnit(threshMetric);
    const powerThresh = threshParsed
        ? `<input type="number" data-auto-if-thresh value="${escapeHtml(String(cond.value ?? homeAutoThresholdFallback(threshMetric)))}" step="${homeAutoThresholdStep(threshMetric)}" aria-label="Threshold"> ${escapeHtml(threshUnit)}`
        : '';
    const withinSec = Number(cond.within_sec || 0);
    const canWithin = state === 'motion' || homeAutoIsDetectEvent(state);
    const useWithin = canWithin && withinSec > 0;
    const withinMode = canWithin
        ? `<select data-auto-if-within-mode aria-label="Detection when">
            <option value="now" ${!useWithin ? 'selected' : ''}>now</option>
            <option value="within" ${useWithin ? 'selected' : ''}>within last</option>
        </select>`
        : '';
    const withinParts = homeAutoDurationParts(useWithin ? withinSec : 3600);
    const withinDur = canWithin
        ? `<span class="auto-if-within" ${useWithin ? '' : 'hidden'}>
            <input type="number" min="1" data-auto-if-within value="${withinParts.value}" aria-label="Within amount">
            <select data-auto-if-within-unit aria-label="Within unit">
                <option value="60" ${withinParts.unit === 60 ? 'selected' : ''}>min</option>
                <option value="3600" ${withinParts.unit === 3600 || withinParts.unit === 1 ? 'selected' : ''}>hr</option>
            </select>
        </span>`
        : '';
    const forSec = Number(cond.for_sec || 0);
    const useFor = state === 'no_motion' && forSec > 0;
    const forMode = state === 'no_motion'
        ? `<select data-auto-if-for-mode aria-label="No motion when">
            <option value="now" ${!useFor ? 'selected' : ''}>now</option>
            <option value="for" ${useFor ? 'selected' : ''}>for</option>
        </select>`
        : '';
    const forParts = homeAutoDurationParts(useFor ? forSec : 3600);
    const forDur = state === 'no_motion'
        ? `<span class="auto-if-for" ${useFor ? '' : 'hidden'}>
            <input type="number" min="1" data-auto-if-for value="${forParts.value}" aria-label="No motion for amount">
            <select data-auto-if-for-unit aria-label="No motion for unit">
                <option value="60" ${forParts.unit === 60 ? 'selected' : ''}>min</option>
                <option value="3600" ${forParts.unit === 3600 || forParts.unit === 1 ? 'selected' : ''}>hr</option>
            </select>
        </span>`
        : '';
    return `<div class="auto-chip auto-chip--if-device" data-auto-if-i="${index}">
        <input type="search" class="auto-if-device-filter" data-auto-if-filter="${index}" placeholder="Search devices" value="${escapeHtml(query)}" autocomplete="off" aria-label="Search devices">
        <select data-auto-if-id>${opts}</select>
        is
        <select data-auto-if-state>
            ${states.map(([v, label]) =>
                `<option value="${v}" ${v === state ? 'selected' : ''}>${escapeHtml(label)}</option>`
            ).join('')}
        </select>
        ${threshParsed ? powerThresh : ''}
        ${withinMode}
        ${withinDur}
        ${forMode}
        ${forDur}
        <button type="button" class="auto-chip-x" data-auto-if-x="${index}" aria-label="Remove">✕</button>
    </div>`;
}

function homeAutoReadIfWithin(chip) {
    const mode = chip?.querySelector('[data-auto-if-within-mode]')?.value || 'now';
    if (mode !== 'within') return 0;
    const value = Number(chip?.querySelector('[data-auto-if-within]')?.value || 1);
    const unit = Number(chip?.querySelector('[data-auto-if-within-unit]')?.value || 3600);
    return Math.max(1, Math.min(604800, Math.round(value * unit)));
}

function homeAutoApplyIfWithin(cond, chip) {
    if (!cond || cond.type !== 'device') return;
    if (cond.state !== 'motion' && !homeAutoIsDetectEvent(cond.state)) {
        delete cond.within_sec;
        return;
    }
    const within = homeAutoReadIfWithin(chip);
    if (within > 0) cond.within_sec = within;
    else delete cond.within_sec;
}

function homeAutoReadIfFor(chip) {
    const mode = chip?.querySelector('[data-auto-if-for-mode]')?.value || 'now';
    if (mode !== 'for') return 0;
    const value = Number(chip?.querySelector('[data-auto-if-for]')?.value || 1);
    const unit = Number(chip?.querySelector('[data-auto-if-for-unit]')?.value || 3600);
    return Math.max(1, Math.min(604800, Math.round(value * unit)));
}

function homeAutoApplyIfFor(cond, chip) {
    if (!cond || cond.type !== 'device') return;
    if (cond.state !== 'no_motion') {
        delete cond.for_sec;
        return;
    }
    const forSec = homeAutoReadIfFor(chip);
    if (forSec > 0) cond.for_sec = forSec;
    else delete cond.for_sec;
}

function homeAutoWhenEventToIfState(event) {
    const map = {
        turns_on: 'on',
        stays_on: 'on',
        turns_off: 'off',
        stays_off: 'off',
        opens: 'open',
        stays_open: 'open',
        closes: 'closed',
        stays_closed: 'closed',
        motion: 'motion',
        no_motion: 'no_motion',
        person: 'person',
        vehicle: 'vehicle',
        animal: 'animal',
        package: 'package',
        line_crossing: 'line_crossing',
    };
    return map[String(event || '')] || '';
}

function homeAutoThenCommandToIfState(command) {
    const cmd = String(command || '').toLowerCase();
    if (cmd === 'on' || cmd === 'start' || cmd === 'resume' || cmd === 'mop' || cmd === 'vacuum') return 'on';
    if (cmd === 'off' || cmd === 'stop' || cmd === 'pause' || cmd === 'dock') return 'off';
    if (cmd === 'open') return 'open';
    if (cmd === 'close') return 'closed';
    return '';
}

function homeAutoConditionKey(cond) {
    if (!cond || typeof cond !== 'object') return '';
    if (cond.type === 'device') return `device:${cond.id}:${cond.state || ''}`;
    if (cond.type === 'threshold') return `threshold:${cond.id}:${cond.metric}:${cond.op}:${cond.value}`;
    if (cond.type === 'robot') return `robot:${cond.id}:${cond.event || 'error'}`;
    if (cond.type === 'time_window') return `time_window:${cond.start}:${cond.end}`;
    if (cond.type === 'sun_window') return `sun_window:${cond.start}:${cond.end}`;
    return JSON.stringify(cond);
}

function homeAutoPushIfUnique(list, cond) {
    if (!cond) return false;
    const key = homeAutoConditionKey(cond);
    if (!key) return false;
    if (list.some((row) => homeAutoConditionKey(row) === key)) return false;
    list.push(cond);
    return true;
}

function homeAutoCopyWhenToIf() {
    if (!autoDraft) return 0;
    if (!Array.isArray(autoDraft.conditions)) autoDraft.conditions = [];
    let added = 0;
    homeAutoTriggers().forEach((trigger) => {
        if (!trigger) return;
        if (trigger.type === 'device' && trigger.id) {
            const state = homeAutoWhenEventToIfState(trigger.event);
            if (!state) return;
            const cond = { type: 'device', id: trigger.id, state };
            if (state === 'no_motion' && Number(trigger.for_sec || 0) > 0) {
                cond.for_sec = Number(trigger.for_sec);
            }
            if (homeAutoPushIfUnique(autoDraft.conditions, cond)) added += 1;
            return;
        }
        if (trigger.type === 'threshold') {
            const cond = {
                type: 'threshold',
                id: trigger.id,
                metric: trigger.metric,
                op: trigger.op === 'below' ? 'below' : 'above',
                value: trigger.value,
            };
            if (homeAutoPushIfUnique(autoDraft.conditions, cond)) added += 1;
            return;
        }
        if (trigger.type === 'robot') {
            const cond = homeAutoRobotTrigger(trigger.id, trigger.event);
            if (homeAutoPushIfUnique(autoDraft.conditions, cond)) added += 1;
            return;
        }
        if (trigger.type === 'vestaboard_night') {
            if (homeAutoPushIfUnique(autoDraft.conditions, homeAutoVestaboardNightTrigger())) added += 1;
            return;
        }
        if (trigger.type === 'sun') {
            const start = trigger.event === 'sunrise' ? 'sunrise' : 'sunset';
            const end = start === 'sunrise' ? 'sunset' : 'sunrise';
            if (homeAutoPushIfUnique(autoDraft.conditions, { type: 'sun_window', start, end })) added += 1;
        }
    });
    return added;
}

function homeAutoCopyThenToIf() {
    if (!autoDraft) return 0;
    if (!Array.isArray(autoDraft.conditions)) autoDraft.conditions = [];
    let added = 0;
    (autoDraft.actions || []).forEach((action) => {
        if (!action || action.kind !== 'device' || !action.id) return;
        const state = homeAutoThenCommandToIfState(action.command);
        if (!state) return;
        const d = homeAutoDeviceById(action.id);
        const states = homeAutoIfStateOptions(d || { id: action.id, kind: action.device_kind || 'light' });
        const ok = states.some(([v]) => v === state);
        if (!ok) return;
        if (homeAutoPushIfUnique(autoDraft.conditions, { type: 'device', id: action.id, state })) added += 1;
    });
    return added;
}

function homeAutoIfDeviceSelectGroupsFiltered(devices, selectedId, query) {
    const groups = homeAutoDeviceSelectGroups(devices);
    const q = String(query || '').trim().toLowerCase();
    if (!q) return groups;
    return groups
        .map((group) => ({
            ...group,
            items: group.items.filter((d) => {
                if (d.id === selectedId) return true;
                const hay = `${homeAutoDeviceOptionLabel(d)} ${d.kind || ''} ${d.product || ''} ${d.vendor || ''}`.toLowerCase();
                return hay.includes(q);
            }),
        }))
        .filter((group) => group.items.length);
}

function homeAutoFillIfDeviceSelect(select, selectedId, query) {
    if (!select) return;
    const devices = homeAutoAllDevices().filter((d) => d.id !== autoDraft?.trigger?.id);
    const groups = homeAutoIfDeviceSelectGroupsFiltered(devices, selectedId, query);
    select.innerHTML = groups.map((group) =>
        `<optgroup label="${escapeHtml(group.label)}">${group.items.map((d) =>
            `<option value="${escapeHtml(d.id)}" ${d.id === selectedId ? 'selected' : ''}>${escapeHtml(homeAutoDeviceOptionLabel(d))}</option>`
        ).join('')}</optgroup>`
    ).join('');
    if (selectedId) select.value = selectedId;
}

function homeAutoIfStateOptions(d) {
    if (!d) return [['on', 'on'], ['off', 'off']];
    if (d.kind === 'button') return [];
    const states = [];
    if (homeAutoCanOnOff(d)) {
        states.push(['on', 'on'], ['off', 'off']);
    }
    if (homeAutoCanOpen(d)) {
        states.push(['open', 'open'], ['closed', 'closed']);
    }
    if (homeAutoCanSmartDetect(d)) {
        states.push(...homeAutoDetectEvents());
    }
    if (homeAutoCanMotion(d)) {
        states.push(['motion', 'motion'], ['no_motion', 'no motion']);
    }
    if (homeAutoIsElectricalPlug(d)) {
        states.push(['power_above', 'watts above'], ['power_below', 'watts below']);
        states.push(['voltage_above', 'volts above'], ['voltage_below', 'volts below']);
        states.push(['current_above', 'amps above'], ['current_below', 'amps below']);
    }
    return states.length ? states : [['on', 'on'], ['off', 'off']];
}

function homeAutoDeviceSelectGroups(devices) {
    const order = [
        ['lights', 'Lights'],
        ['heaters', 'Heaters'],
        ['plugs', 'Plugs'],
        ['switches', 'Switches'],
        ['relays', 'Relays'],
        ['sensors', 'Sensors'],
        ['cameras', 'Cameras'],
        ['doors', 'Doors'],
        ['controllers', 'Controllers'],
        ['vacuums', 'Vacuums'],
        ['buttons', 'Buttons'],
        ['tvs', 'TVs'],
        ['other', 'Other'],
    ];
    const buckets = {};
    order.forEach(([id]) => {
        buckets[id] = [];
    });
    homeAutoSortDevices(devices).forEach((d) => {
        const gid = homeAutoDeviceGroupId(d);
        (buckets[gid] || buckets.other).push(d);
    });
    return order
        .filter(([id]) => (buckets[id] || []).length)
        .map(([id, label]) => ({ id, label, items: buckets[id] }));
}

function homeAutoTrayQuery() {
    return homeAutoTrayFilter.trim().toLowerCase();
}

function homeAutoResetTrayUi() {
    homeAutoTrayFilter = '';
    homeAutoTrayMode = 'all';
    homeAutoTrayCollapsed.clear();
    homeAutoTrayOpen.clear();
    homeAutoIfDeviceQuery.clear();
    const filterEl = document.getElementById('auto-tray-filter');
    if (filterEl) filterEl.value = '';
}

function homeAutoTrayUsedKeys() {
    const keys = new Set();
    if (!autoDraft) return keys;
    homeAutoTriggers().forEach((trigger) => {
        if (!trigger) return;
        if (trigger.type === 'time') keys.add('time:');
        else if (trigger.type === 'sun') keys.add(`${trigger.event === 'sunrise' ? 'sunrise' : 'sunset'}:`);
        else if (trigger.type === 'threshold' && trigger.id === HOME_AUTO_POWERWALL_ID) {
            keys.add(`powerwall:${trigger.metric || 'battery'}`);
        } else if (trigger.type === 'robot') {
            keys.add(`robot:${trigger.id}:${trigger.event || 'error'}`);
        } else if (trigger.type === 'vestaboard_night') {
            keys.add('vestaboard_night:open');
        } else if (trigger.id) keys.add(`device:${trigger.id}`);
    });
    (autoDraft.actions || []).forEach((action) => {
        if (!action) return;
        if (action.kind === 'scene') keys.add(`scene:${String(action.id || '').replace(/^scene:/, '')}`);
        else if (action.kind === 'yarbo') keys.add(`yarbo:${action.command || ''}`);
        else if (action.kind === 'lymow') keys.add(`lymow:${action.command || ''}`);
        else if (action.id) keys.add(`device:${action.id}`);
    });
    (autoDraft.conditions || []).forEach((cond) => {
        if (!cond) return;
        if (cond.type === 'time_window') keys.add('time:');
        else if (cond.type === 'sun_window') {
            keys.add('sunset:');
            keys.add('sunrise:');
        } else if (cond.type === 'threshold' && cond.id === HOME_AUTO_POWERWALL_ID) {
            keys.add(`powerwall:${cond.metric || 'battery'}`);
        } else if (cond.type === 'robot') {
            keys.add(`robot:${cond.id}:${cond.event || 'error'}`);
        } else if (cond.type === 'vestaboard_night') {
            keys.add('vestaboard_night:open');
        } else if (cond.id) keys.add(`device:${cond.id}`);
    });
    return keys;
}

function homeAutoTrayFolded(key, defaultFold) {
    if (homeAutoTrayOpen.has(key)) return false;
    if (homeAutoTrayCollapsed.has(key)) return true;
    return Boolean(defaultFold);
}

function homeAutoTrayFoldHeading(key, name, usedCount, totalCount, collapsed, isRoom) {
    const extra = usedCount ? `${usedCount} in this rule · ${totalCount}` : String(totalCount);
    const cls = isRoom ? 'auto-tray-room' : 'auto-tray-label';
    return `<button type="button" class="${cls}" data-auto-tray-fold="${escapeHtml(key)}" aria-expanded="${collapsed ? 'false' : 'true'}">
        ${collapsed ? '▸' : '▾'} ${escapeHtml(name)}
        <span class="auto-tray-count">${escapeHtml(extra)}</span>
    </button>`;
}

function homeAutoTrayChipSpec(kind, id, name, extraClass, meta, zone) {
    return {
        kind,
        id: id || '',
        name,
        extraClass: extraClass || '',
        meta: meta || '',
        zone: zone || 'both',
    };
}

function homeAutoTrayChipHtml(chip) {
    const extra = [chip.extraClass, chip.used ? 'is-in' : ''].filter(Boolean).join(' ');
    return homeAutoTrayChip(chip.kind, chip.id, chip.name, extra, chip.meta);
}

function homeAutoTrayChipMatches(chip, groupLabel, roomLabel, query, mode) {
    if (mode === 'when' && chip.zone === 'then') return false;
    if (mode === 'then' && chip.zone === 'when') return false;
    if (!query) return true;
    const hay = `${chip.name} ${chip.meta || ''} ${groupLabel} ${roomLabel} ${chip.kind}`.toLowerCase();
    return hay.includes(query);
}

function homeAutoTrayFilterGroups(groups, query, mode, used) {
    return groups.map((group) => {
        const sourceRooms = Array.isArray(group.rooms) && group.rooms.length
            ? group.rooms
            : [{ label: '', chips: group.chips || [] }];
        const rooms = sourceRooms.map((room) => {
            const chips = (room.chips || [])
                .filter((chip) => homeAutoTrayChipMatches(chip, group.label, room.label || '', query, mode))
                .map((chip) => ({ ...chip, used: used.has(`${chip.kind}:${chip.id || ''}`) }));
            return {
                label: room.label,
                chips,
                usedCount: chips.filter((chip) => chip.used).length,
            };
        }).filter((room) => room.chips.length);
        const chips = rooms.flatMap((room) => room.chips);
        return {
            ...group,
            rooms: Array.isArray(group.rooms) && group.rooms.length ? rooms : null,
            chips,
            usedCount: chips.filter((chip) => chip.used).length,
        };
    }).filter((group) => group.chips.length);
}

function renderHomeAutoTray() {
    const tray = document.getElementById('auto-tray');
    if (!tray) return;
    const query = homeAutoTrayQuery();
    const mode = homeAutoTrayMode === 'when' || homeAutoTrayMode === 'then' ? homeAutoTrayMode : 'all';
    homeAutoTrayMode = mode;
    document.getElementById('auto-tray-list-when')?.classList.toggle('is-active', mode === 'when');
    document.getElementById('auto-tray-list-then')?.classList.toggle('is-active', mode === 'then');
    document.getElementById('auto-tray-list-all')?.classList.toggle('is-active', mode === 'all');
    const groups = homeAutoTrayFilterGroups(
        homeAutoTrayGroups(homeAutoAllDevices(), homeDash.scenes || []),
        query,
        mode,
        homeAutoTrayUsedKeys()
    );
    if (!groups.length) {
        tray.innerHTML = `<p class="hint">${query
            ? 'No matching devices.'
            : (mode === 'when'
                ? 'Nothing for When. Open All or Then.'
                : (mode === 'then'
                    ? 'Nothing for Then. Open All or When.'
                    : 'Add devices first.'))}</p>`;
        return;
    }
    tray.innerHTML = groups.map((group) => {
        const groupKey = `g:${group.id}`;
        const collapsed = homeAutoTrayFolded(groupKey, HOME_AUTO_TRAY_FOLD.has(group.id) && !query);
        const heading = homeAutoTrayFoldHeading(groupKey, group.label, group.usedCount, group.chips.length, collapsed);
        if (collapsed) {
            return `<div class="auto-tray-group" data-auto-group="${escapeHtml(group.id)}">${heading}</div>`;
        }
        const rooms = Array.isArray(group.rooms) ? group.rooms : [];
        const body = rooms.length
            ? rooms.map((room) => {
                const roomKey = `${groupKey}:${room.label || '_'}`;
                const roomCollapsed = room.label
                    ? homeAutoTrayFolded(roomKey, room.usedCount === 0 && !query)
                    : false;
                const roomHeading = room.label
                    ? homeAutoTrayFoldHeading(roomKey, room.label, room.usedCount, room.chips.length, roomCollapsed, true)
                    : '';
                if (roomCollapsed) return roomHeading;
                return `${roomHeading}<div class="auto-tray-chips">${room.chips.map(homeAutoTrayChipHtml).join('')}</div>`;
            }).join('')
            : `<div class="auto-tray-chips">${group.chips.map(homeAutoTrayChipHtml).join('')}</div>`;
        return `<div class="auto-tray-group" data-auto-group="${escapeHtml(group.id)}">${heading}${body}</div>`;
    }).join('');
}

function homeAutoDeviceGroupId(d) {
    if (homeIsUnifi(d)) {
        switch (String(d.kind || '')) {
            case 'light':
                return 'lights';
            case 'relay':
                return 'relays';
            case 'sensor':
                return 'sensors';
            case 'camera':
                return 'cameras';
            case 'door':
                return 'doors';
            case 'hub':
                return 'controllers';
            default:
                return 'other';
        }
    }
    switch (String(d.kind || 'light')) {
        case 'heater':
            return 'heaters';
        case 'vacuum':
            return 'vacuums';
        case 'plug':
            return 'plugs';
        case 'switch':
            return 'switches';
        case 'button':
            return 'buttons';
        case 'tv':
            return 'tvs';
        case 'sensor':
            return 'sensors';
        case 'camera':
            return 'cameras';
        default:
            return 'lights';
    }
}

function homeAutoTrayChip(kind, id, name, extraClass, meta) {
    const cls = extraClass ? `auto-chip ${extraClass}` : 'auto-chip';
    const idAttr = id ? ` data-id="${escapeHtml(id)}"` : '';
    const label = meta ? `${name}, ${meta}` : name;
    const metaHtml = meta ? `<span class="auto-chip-meta">${escapeHtml(meta)}</span>` : '';
    return `<button type="button" class="${cls}" draggable="true" data-auto-tray="${escapeHtml(kind)}"${idAttr} aria-label="${escapeHtml(label)}"><span class="auto-chip-name">${escapeHtml(name)}</span>${metaHtml}</button>`;
}

function homeAutoChipNameHtml(d) {
    return `<span class="auto-chip-name">${escapeHtml(d?.name || d?.id || 'Device')}</span>`;
}

function homeAutoChipMetaHtml(d, includeRoom = true) {
    const meta = homeAutoDeviceMeta(d, includeRoom);
    return meta ? `<span class="auto-chip-meta">${escapeHtml(meta)}</span>` : '';
}

function homeAutoDeviceOptionLabel(d) {
    const name = d?.name || d?.id || 'Device';
    const meta = homeAutoDeviceMeta(d, true);
    return meta ? `${name} · ${meta}` : name;
}

function homeAutoDeviceMeta(d, includeRoom = true) {
    const parts = [];
    if (includeRoom) {
        const room = String(d?.room || '').trim();
        if (room) parts.push(room);
    }
    const type = homeAutoTypeLabel(d);
    if (type) parts.push(type);
    return parts.join(' · ');
}

function homeAutoTypeLabel(d) {
    if (!d) return '';
    const preset = String(d.type_label || '').trim();
    if (preset) return preset;
    const id = String(d.id || '');
    const source = String(d.source || '').toLowerCase();
    const product = String(d.product || '').trim();
    const vendor = String(d.vendor || '').trim();
    const kind = String(d.kind || '').toLowerCase();
    const name = String(d.name || '').trim();
    const unifi = homeIsUnifi(d) || source === 'unifi' || id.startsWith('unifi:');
    if (unifi) {
        const blob = `${product} ${id}`.toLowerCase();
        if (blob.includes('floodlight motion') || blob.includes(':pir-') || id.includes('pir-')) return 'Floodlight motion';
        if (id.includes('rin-') || blob.includes('relay input')) return 'UniFi Relay input';
        if (product === 'Door position sensor' || blob.includes(':dps-') || id.includes('dps-')) return 'Door sensor';
        if (/\b(usp|ufp-?sense|up\s*sense|up-sense)\b/i.test(product)) return 'USP Sensor';
        if (kind === 'light' || /flood|ufl/i.test(product)) return 'UniFi Floodlight';
        if (kind === 'relay' || /\b(usl|ul)[-_ ]?relay\b/i.test(product)) return 'UniFi Relay';
        if (kind === 'hub' || /ua-?hub|gate.?hub/i.test(product)) return 'UniFi Hub';
        if (kind === 'door') return 'UniFi Door';
        if (kind === 'camera') {
            if (product && !/protect camera/i.test(product)) return `UniFi ${product}`;
            return 'UniFi Camera';
        }
        if (kind === 'sensor') {
            if (product && !/protect sensor/i.test(product)) return product;
            return 'UniFi Sensor';
        }
        return product || 'UniFi';
    }
    if (product && product.toLowerCase() !== name.toLowerCase()) return product;
    if (vendor && vendor.toLowerCase() !== name.toLowerCase()) return vendor;
    if (kind === 'heater') return 'Heater';
    if (kind === 'vacuum') return 'Vacuum';
    if (kind === 'plug') return 'Plug';
    if (kind === 'switch') return homeSwitchIsLoadRelay(d) ? 'Light' : 'Switch';
    if (kind === 'button') return 'Button';
    if (kind === 'tv') return 'TV';
    return '';
}

function homeAutoRoomRank(d) {
    const rooms = homeDash.rooms || [];
    const id = String(d?.room_id || '');
    if (id) {
        const idx = rooms.findIndex((row) => row && row.id === id);
        if (idx >= 0) return idx;
    }
    const name = String(d?.room || '').trim();
    if (name) {
        const idx = rooms.findIndex((row) => row && String(row.name || '') === name);
        if (idx >= 0) return idx;
        return 1000;
    }
    return 2000;
}

function homeAutoSortDevices(devices) {
    const byName = (a, b) => String(a.name || '').localeCompare(String(b.name || ''), undefined, { sensitivity: 'base' });
    return [...devices].sort((a, b) => {
        const rank = homeAutoRoomRank(a) - homeAutoRoomRank(b);
        if (rank) return rank;
        const rooms = String(a.room || '').localeCompare(String(b.room || ''), undefined, { sensitivity: 'base' });
        if (rooms) return rooms;
        return byName(a, b);
    });
}

function homeAutoTrayDeviceRooms(devices) {
    const hasNamedRoom = devices.some((d) => String(d?.room || '').trim());
    const rooms = [];
    homeAutoSortDevices(devices).forEach((d) => {
        const named = String(d?.room || '').trim();
        const label = named || (hasNamedRoom ? 'No room' : '');
        if (!rooms.length || rooms[rooms.length - 1].label !== label) {
            rooms.push({ label, chips: [] });
        }
        rooms[rooms.length - 1].chips.push(
            homeAutoTrayChipSpec(
                'device',
                d.id,
                d.name || d.id,
                'auto-chip--device',
                homeAutoTypeLabel(d),
                homeAutoThenOk(d) ? 'both' : 'when'
            )
        );
    });
    return rooms;
}

function homeAutoTrayGroups(devices, scenes) {
    const order = [
        ['time', 'Time'],
        ['note', 'Note'],
        ['powerwall', 'Powerwall'],
        ['yarbo', 'Yarbo'],
        ['lymow', 'Lymow'],
        ['lights', 'Lights'],
        ['heaters', 'Heaters'],
        ['plugs', 'Plugs'],
        ['switches', 'Switches'],
        ['relays', 'Relays'],
        ['sensors', 'Sensors'],
        ['cameras', 'Cameras'],
        ['doors', 'Doors'],
        ['controllers', 'Controllers'],
        ['vacuums', 'Vacuums'],
        ['buttons', 'Buttons'],
        ['tvs', 'TVs'],
        ['scenes', 'Scenes'],
        ['other', 'Other'],
    ];
    const buckets = {};
    order.forEach(([id]) => {
        buckets[id] = [];
    });
    buckets.time.push(
        homeAutoTrayChipSpec('time', '', 'Time', 'auto-chip--clock', '', 'when'),
        homeAutoTrayChipSpec('sunset', '', 'Sunset', 'auto-chip--clock', '', 'when'),
        homeAutoTrayChipSpec('sunrise', '', 'Sunrise', 'auto-chip--clock', '', 'when')
    );
    if (homeAutoNightHoursOn()) {
        buckets.note.push(
            homeAutoTrayChipSpec('vestaboard_night', 'open', 'Night door/window open', 'auto-chip--note', '', 'when')
        );
    }
    if (homeAutoPowerwallOn()) {
        Object.entries(HOME_AUTO_PW_METRICS).forEach(([id, row]) => {
            buckets.powerwall.push(homeAutoTrayChipSpec('powerwall', id, row.label, 'auto-chip--powerwall', '', 'when'));
        });
    }
    if (homeAutoYarboOn()) {
        buckets.yarbo.push(
            homeAutoTrayChipSpec('robot', `${HOME_AUTO_YARBO_ID}:error`, 'Error', 'auto-chip--robot', '', 'when'),
            homeAutoTrayChipSpec('robot', `${HOME_AUTO_YARBO_ID}:ok`, 'OK', 'auto-chip--robot', '', 'when'),
            homeAutoTrayChipSpec('robot', `${HOME_AUTO_YARBO_ID}:rain`, 'Rain', 'auto-chip--robot', '', 'when'),
            homeAutoTrayChipSpec('robot', `${HOME_AUTO_YARBO_ID}:dry`, 'Dry', 'auto-chip--robot', '', 'when'),
            homeAutoTrayChipSpec('robot', `${HOME_AUTO_YARBO_ID}:plan_hold`, 'Plan hold', 'auto-chip--robot', '', 'when'),
            homeAutoTrayChipSpec('robot', `${HOME_AUTO_YARBO_ID}:plan_resume`, 'Plan resume', 'auto-chip--robot', '', 'when'),
            homeAutoTrayChipSpec('robot', `${HOME_AUTO_YARBO_ID}:heading_home`, 'Heading home', 'auto-chip--robot', '', 'when'),
            homeAutoTrayChipSpec('yarbo', 'start_plan', 'Start plan', 'auto-chip--robot', '', 'then'),
            homeAutoTrayChipSpec('yarbo', 'return_to_dock', 'Dock', 'auto-chip--robot', '', 'then'),
            homeAutoTrayChipSpec('yarbo', 'stop', 'Stop', 'auto-chip--robot', '', 'then'),
        );
    }
    if (homeAutoLymowOn()) {
        buckets.lymow.push(
            homeAutoTrayChipSpec('robot', `${HOME_AUTO_LYMOW_ID}:error`, 'Error', 'auto-chip--robot', '', 'when'),
            homeAutoTrayChipSpec('robot', `${HOME_AUTO_LYMOW_ID}:ok`, 'OK', 'auto-chip--robot', '', 'when'),
            homeAutoTrayChipSpec('robot', `${HOME_AUTO_LYMOW_ID}:plan_hold`, 'Plan hold', 'auto-chip--robot', '', 'when'),
            homeAutoTrayChipSpec('robot', `${HOME_AUTO_LYMOW_ID}:plan_resume`, 'Plan resume', 'auto-chip--robot', '', 'when'),
            homeAutoTrayChipSpec('robot', `${HOME_AUTO_LYMOW_ID}:heading_home`, 'Heading home', 'auto-chip--robot', '', 'when'),
            homeAutoTrayChipSpec('lymow', 'start', 'Start', 'auto-chip--robot', '', 'then'),
            homeAutoTrayChipSpec('lymow', 'pause', 'Pause', 'auto-chip--robot', '', 'then'),
            homeAutoTrayChipSpec('lymow', 'resume', 'Resume', 'auto-chip--robot', '', 'then'),
            homeAutoTrayChipSpec('lymow', 'dock', 'Dock', 'auto-chip--robot', '', 'then'),
            homeAutoTrayChipSpec('lymow', 'cancel', 'Cancel', 'auto-chip--robot', '', 'then'),
        );
    }
    const byName = (a, b) => String(a.name || '').localeCompare(String(b.name || ''), undefined, { sensitivity: 'base' });
    const deviceBuckets = {};
    order.forEach(([id]) => {
        deviceBuckets[id] = [];
    });
    homeAutoSortDevices(devices).forEach((d) => {
        const gid = homeAutoDeviceGroupId(d);
        (deviceBuckets[gid] || deviceBuckets.other).push(d);
    });
    Object.entries(deviceBuckets).forEach(([gid, list]) => {
        if (!list.length) return;
        const rooms = homeAutoTrayDeviceRooms(list);
        buckets[gid] = rooms.flatMap((room) => room.chips);
        buckets[`${gid}__rooms`] = rooms;
    });
    [...scenes].sort(byName).forEach((s) => {
        buckets.scenes.push(homeAutoTrayChipSpec('scene', s.id, s.name || 'Scene', '', '', 'then'));
    });
    return order
        .filter(([id]) => (buckets[id] || []).length)
        .map(([id, label]) => ({
            id,
            label,
            chips: buckets[id],
            rooms: buckets[`${id}__rooms`] || null,
        }));
}

function homeAutoApplyWhen(trigger) {
    if (!autoDraft || !trigger) return;
    const list = homeAutoTriggers();
    list.push(trigger);
    homeAutoSetTriggers(list);
}

function homeAutoApplyTray(kind, id, zone) {
    if (!autoDraft) return;
    if (kind === 'time' || kind === 'sunset' || kind === 'sunrise') {
        if (zone === 'then') return;
        if (zone === 'if') {
            if (kind === 'time') autoDraft.conditions.push({ type: 'time_window', start: '08:00', end: '22:00' });
            else autoDraft.conditions.push({
                type: 'sun_window',
                start: kind === 'sunrise' ? 'sunrise' : 'sunset',
                end: kind === 'sunrise' ? 'sunset' : 'sunrise',
            });
            renderHomeAutoEditor();
            return;
        }
        homeAutoApplyWhen(kind === 'time'
            ? { type: 'time', at: '21:00' }
            : { type: 'sun', event: kind, offset_min: 0 });
        homeAutoFollowName();
        renderHomeAutoEditor();
        return;
    }
    if (kind === 'powerwall') {
        if (zone === 'then') {
            showToast('Powerwall goes in When or Only if', 'error');
            return;
        }
        const trigger = homeAutoPowerwallTrigger(id || 'battery');
        if (zone === 'if') autoDraft.conditions.push(trigger);
        else homeAutoApplyWhen(trigger);
        homeAutoFollowName();
        renderHomeAutoEditor();
        return;
    }
    if (kind === 'vestaboard_night') {
        if (zone === 'then') {
            showToast('Night door/window open goes in When or Only if', 'error');
            return;
        }
        if (!homeAutoNightHoursOn()) {
            showToast('Turn on Vestaboard Night hours first', 'error');
            return;
        }
        const trigger = homeAutoVestaboardNightTrigger();
        if (zone === 'if') autoDraft.conditions.push(trigger);
        else homeAutoApplyWhen(trigger);
        homeAutoFollowName();
        renderHomeAutoEditor();
        return;
    }
    if (kind === 'robot') {
        const [robot, event] = String(id || '').split(':');
        if (robot === HOME_AUTO_LYMOW_ID && !homeAutoLymowOn()) {
            showToast('Turn on the Lymow module first', 'error');
            return;
        }
        if (robot !== HOME_AUTO_LYMOW_ID && !homeAutoYarboOn()) {
            showToast('Turn on the Yarbo module first', 'error');
            return;
        }
        if (zone === 'then') {
            showToast(
                robot === HOME_AUTO_LYMOW_ID
                    ? 'Lymow Error and OK go in When or Only if. Use Start, Pause, Resume, Dock, or Cancel in Then'
                    : 'Yarbo Error, OK, Rain, and Dry go in When or Only if',
                'error',
            );
            return;
        }
        const trigger = homeAutoRobotTrigger(robot, event);
        if (zone === 'if') autoDraft.conditions.push(trigger);
        else homeAutoApplyWhen(trigger);
        homeAutoFollowName();
        renderHomeAutoEditor();
        return;
    }
    if (kind === 'lymow') {
        if (!homeAutoLymowOn()) {
            showToast('Turn on the Lymow module first', 'error');
            return;
        }
        if (zone === 'when' || zone === 'if') {
            showToast('Start, Pause, Resume, Dock, and Cancel go in Then', 'error');
            return;
        }
        const cmd = id || 'dock';
        if (cmd === 'start') {
            const fromCard = [...lymowZonesSelected];
            const pool = homeAutoLymowZones.length ? homeAutoLymowZones : lymowZones;
            let zones = fromCard.length
                ? fromCard
                : pool.filter((z) => z.enabled !== false).map((z) => z.hash_id);
            if (!zones.length) {
                showToast('Refresh Lymow zones and select which ones to Start', 'error');
                refreshLymowZones(true);
                homeAutoLoadLymowZones();
                return;
            }
            const names = zones.map((zid) => {
                const row = pool.find((z) => z.hash_id === zid);
                return row?.name || zid;
            });
            autoDraft.actions.push(homeAutoLymowAction('start', zones, names));
        } else {
            autoDraft.actions.push(homeAutoLymowAction(cmd));
        }
        homeAutoFollowName();
        renderHomeAutoEditor();
        return;
    }
    if (kind === 'yarbo') {
        if (!homeAutoYarboOn()) {
            showToast('Turn on the Yarbo module first', 'error');
            return;
        }
        if (zone === 'when' || zone === 'if') {
            showToast('Start plan, Dock, and Stop go in Then', 'error');
            return;
        }
        const first = homeAutoPlans[0];
        const action = homeAutoYarboAction(id || 'stop', first?.id, first?.name);
        autoDraft.actions.push(action);
        homeAutoFollowName();
        renderHomeAutoEditor();
        return;
    }
    if (kind === 'scene') {
        if (zone === 'when' || zone === 'if') {
            showToast('Scenes go in Then', 'error');
            return;
        }
        const action = homeAutoDefaultThen({ id: `scene:${id}`, kind: 'scene', name: homeAutoSceneById(id)?.name });
        if (action) {
            if (homeAutoThenCanOffAfter(action) && Number(autoDraft.off_after_sec || 0) > 0) {
                action.off_after_sec = Number(autoDraft.off_after_sec);
            }
            autoDraft.actions.push(action);
        }
        homeAutoFollowName();
        renderHomeAutoEditor();
        return;
    }
    const d = homeAutoDeviceById(id);
    if (!d) return;
    if (d.kind === 'button') {
        if (zone === 'then') {
            showToast('Buttons stay in When', 'error');
            return;
        }
        if (zone === 'if') {
            showToast('Buttons stay in When', 'error');
            return;
        }
        homeAutoApplyWhen(homeAutoDefaultWhen(d));
        homeAutoFollowName();
        renderHomeAutoEditor();
        return;
    }
    if (zone === 'if') {
        const states = homeAutoIfStateOptions(d);
        if (!states.length) {
            showToast('That device cannot go in Only if', 'error');
            return;
        }
        autoDraft.conditions.push({ type: 'device', id: d.id, state: states[0][0] });
        renderHomeAutoEditor();
        return;
    }
    if (zone === 'when' || (zone !== 'then' && !homeAutoTriggers().length && (d.kind === 'sensor' || d.kind === 'door' || d.kind === 'hub'))) {
        homeAutoApplyWhen(homeAutoDefaultWhen(d));
        homeAutoFollowName();
        renderHomeAutoEditor();
        return;
    }
    const action = homeAutoDefaultThen(d);
    if (!action) {
        if (zone === 'then') showToast('Sensors stay in When', 'error');
        else {
            homeAutoApplyWhen(homeAutoDefaultWhen(d));
            homeAutoFollowName();
            renderHomeAutoEditor();
        }
        return;
    }
    if (homeAutoThenCanOffAfter(action) && Number(autoDraft.off_after_sec || 0) > 0) {
        action.off_after_sec = Number(autoDraft.off_after_sec);
    }
    autoDraft.actions.push(action);
    homeAutoFollowName();
    renderHomeAutoEditor();
}

function homeAutoClickTray(kind, id) {
    if (!autoDraft) return;
    const d = kind === 'device' ? homeAutoDeviceById(id) : null;
    if (kind === 'time' || kind === 'sunset' || kind === 'sunrise' || kind === 'powerwall' || kind === 'robot' || (d && !homeAutoThenOk(d))) {
        homeAutoApplyTray(kind, id, 'when');
        return;
    }
    if (kind === 'scene' || kind === 'yarbo') {
        homeAutoApplyTray(kind, id, 'then');
        return;
    }
    if (!homeAutoTriggers().length) homeAutoApplyTray(kind, id, 'when');
    else homeAutoApplyTray(kind, id, 'then');
}

function homeAutoStartEditor(partial, options = {}) {
    const asCopy = Boolean(options.asCopy);
    homeAutoResetTrayUi();
    autoDraft = { ...homeAutoBlankDraft(), ...partial };
    if (asCopy) {
        autoDraft.id = '';
        autoDraft.name = '';
    }
    if (!Array.isArray(autoDraft.actions)) autoDraft.actions = [];
    if (!Array.isArray(autoDraft.conditions)) autoDraft.conditions = [];
    homeAutoSetTriggers(homeAutoTriggers(autoDraft));
    autoDraft.when_match = homeAutoWhenMatch(autoDraft);
    const ruleOff = Number(autoDraft.off_after_sec || 0);
    autoDraft.actions = autoDraft.actions.map((action) => {
        const next = { ...action };
        if (ruleOff > 0 && !(Number(next.off_after_sec || 0) > 0) && homeAutoThenCanOffAfter(next)) {
            next.off_after_sec = ruleOff;
        }
        return next;
    });
    autoNameLocked = !asCopy && Boolean(partial?.name) && !homeAutoNameLooksAuto(partial.name, autoDraft);
    homeAutoSyncName();
    renderHomeAutomations();
}

function homeAutoStarter(kind) {
    const lights = (homeDash.devices || []).filter((d) => homeAutoThenOk(d) && d.kind !== 'door' && d.kind !== 'hub');
    const light = lights[0];
    const door = (homeDash.devices || []).find((d) => d.kind === 'door' || d.kind === 'hub');
    const sensor = (homeDash.devices || []).find((d) => d.kind === 'sensor')
        || (homeDash.devices || []).find((d) => homeAutoLooksLikeMotion(d));
    const scene = (homeDash.scenes || [])[0];
    if (kind === 'sunset') {
        homeAutoStartEditor({
            trigger: { type: 'sun', event: 'sunset', offset_min: 0 },
            actions: light ? [homeAutoDefaultThen(light)] : [],
        });
        return;
    }
    if (kind === 'timeout') {
        homeAutoStartEditor({
            trigger: light ? { type: 'device', id: light.id, event: 'stays_on', for_sec: 1800 } : null,
            actions: light ? [{ kind: 'device', id: light.id, command: 'off' }] : [],
        });
        return;
    }
    if (kind === 'motion') {
        const then = scene
            ? { kind: 'scene', id: scene.id, command: 'run', off_after_sec: 300 }
            : (light ? { ...homeAutoDefaultThen(light), off_after_sec: 300 } : null);
        homeAutoStartEditor({
            trigger: sensor ? { type: 'device', id: sensor.id, event: 'motion' } : null,
            actions: then ? [then] : [],
            off_after_sec: 300,
        });
        return;
    }
    homeAutoStartEditor({
        trigger: door ? { type: 'device', id: door.id, event: 'stays_open', for_sec: 300 } : null,
        actions: light ? [homeAutoDefaultThen(light)] : [],
    });
}

function homeAutoReadDuration(root = document) {
    const value = Number(root.querySelector('[data-auto-for]')?.value || 5);
    const unit = Number(root.querySelector('[data-auto-for-unit]')?.value || 60);
    return Math.max(1, Math.round(value * unit));
}

function homeAutoTriggerIndex(el) {
    const chip = el?.closest?.('[data-auto-when-i]');
    const i = Number(chip?.getAttribute('data-auto-when-i') ?? 0);
    return Number.isFinite(i) ? i : 0;
}

function homeAutoApplyEvent(raw, index = 0) {
    const list = homeAutoTriggers();
    const trigger = list[index];
    if (!trigger) return;
    const parsed = homeAutoParseThresholdEvent(raw);
    if (parsed) {
        const fallback = homeAutoThresholdFallback(parsed.metric);
        list[index] = {
            type: 'threshold',
            id: trigger.id,
            metric: parsed.metric,
            op: parsed.op,
            value: Number(document.querySelector(`[data-auto-when-i="${index}"] [data-auto-thresh]`)?.value || fallback),
        };
        homeAutoSetTriggers(list);
        return;
    }
    const id = trigger.id;
    list[index] = { type: 'device', id, event: raw };
    if (['press', 'double', 'hold'].includes(raw) && ['press', 'double', 'hold'].includes(trigger.stop_event) && trigger.stop_event !== raw) {
        list[index].stop_event = trigger.stop_event;
    }
    if (homeAutoDurationEvent(raw)) {
        const chip = document.querySelector(`[data-auto-when-i="${index}"]`);
        list[index].for_sec = homeAutoReadDuration(chip || document);
    }
    homeAutoSetTriggers(list);
}

async function homeAutoSave() {
    if (!autoDraft) return;
    const nameEl = document.getElementById('auto-name');
    if (nameEl) autoDraft.name = nameEl.value.trim();
    if (!autoNameLocked) homeAutoSyncName();
    homeAutoTriggers().forEach((trigger, i) => {
        const chip = document.querySelector(`#home-automations-editor [data-auto-when-i="${i}"]`);
        if (trigger.type === 'device' && homeAutoDurationEvent(trigger.event)) {
            trigger.for_sec = homeAutoReadDuration(chip || document);
        }
        if (trigger.type === 'time') {
            const atEl = chip?.querySelector('[data-auto-at]');
            if (atEl && atEl.value) trigger.at = atEl.value;
        }
        const stop = chip?.querySelector('[data-auto-stop]')?.value || '';
        if (['press', 'double', 'hold'].includes(trigger.event) && ['press', 'double', 'hold'].includes(stop) && stop !== trigger.event) {
            trigger.stop_event = stop;
        } else {
            delete trigger.stop_event;
        }
        if (homeAutoIsPowerwallThreshold(trigger)) {
            const metric = chip?.querySelector('[data-auto-pw-metric]')?.value || trigger.metric;
            const op = chip?.querySelector('[data-auto-pw-op]')?.value || trigger.op;
            const value = Number(chip?.querySelector('[data-auto-thresh]')?.value);
            Object.assign(trigger, homeAutoPowerwallTrigger(metric, op, Number.isFinite(value) ? value : trigger.value));
        } else if (homeAutoIsRobot(trigger)) {
            const event = chip?.querySelector('[data-auto-robot-event]')?.value || trigger.event;
            Object.assign(trigger, homeAutoRobotTrigger(trigger.id, event));
        } else if (trigger.type === 'threshold') {
            const value = Number(chip?.querySelector('[data-auto-thresh]')?.value);
            if (Number.isFinite(value)) trigger.value = value;
        }
    });
    homeAutoSetTriggers(homeAutoTriggers());
    homeAutoReadThenLooks();
    homeAutoSanitizeThenLooks();
    if (!homeAutoThenHasOffAfter()) {
        autoDraft.off_when_false = false;
        autoDraft.off_at_sun = null;
        autoDraft.off_after_sec = 0;
        homeAutoApplyOffAfterToActions(0);
    } else {
        homeAutoApplyOffAfterMode();
    }
    (autoDraft.conditions || []).forEach((cond, i) => {
        const chip = document.querySelector(`#home-automations-editor [data-auto-if-i="${i}"]`);
        homeAutoApplyIfWithin(cond, chip);
        homeAutoApplyIfFor(cond, chip);
        if (cond?.type === 'threshold' && cond.id !== HOME_AUTO_POWERWALL_ID) {
            const value = Number(chip?.querySelector('[data-auto-if-thresh]')?.value);
            if (Number.isFinite(value)) cond.value = value;
        }
        if (cond?.type === 'device') {
            const parsed = homeAutoParseThresholdEvent(cond.state);
            if (parsed) {
                const value = Number(chip?.querySelector('[data-auto-if-thresh]')?.value);
                autoDraft.conditions[i] = {
                    type: 'threshold',
                    id: cond.id,
                    metric: parsed.metric,
                    op: parsed.op,
                    value: Number.isFinite(value) ? value : homeAutoThresholdFallback(parsed.metric),
                };
            }
        }
    });
    autoDraft.hold_sec = Math.max(0, Number(document.getElementById('auto-hold-sec')?.value || autoDraft.hold_sec || 0));
    if (homeAutoUsesSun() && homeAutoSunNeedsCoords()) {
        try {
            await homeAutoLocatePanel({ toast: false });
        } catch {
            // Fall through to the Settings hint below.
        }
        if (homeAutoSunNeedsCoords()) {
            throw new Error('Set a location under Settings → Home (Save location), then save this automation');
        }
    }
    const data = await homeApi({
        action: 'automation_save',
        id: autoDraft.id,
        name: autoDraft.name,
        enabled: autoDraft.enabled !== false,
        trigger: autoDraft.trigger,
        triggers: autoDraft.triggers,
        when_match: autoDraft.when_match,
        conditions: autoDraft.conditions,
        actions: autoDraft.actions,
        off_after_sec: autoDraft.off_after_sec || 0,
        off_when_false: Boolean(autoDraft.off_when_false),
        off_at_sun: autoDraft.off_at_sun || null,
        resume_previous: Boolean(autoDraft.resume_previous),
        cooldown_sec: autoDraft.cooldown_sec || 30,
        hold_sec: Number(autoDraft.hold_sec || 0),
        names: homeAutoNames(),
    });
    if (!data.ok) throw new Error(data.error || 'Could not save');
    homeDash.automations = data.automations || homeDash.automations;
    if (data.sun_coords) homeDash.sun_coords = data.sun_coords;
    autoDraft = null;
    showToast('Automation saved', 'success');
    renderHomeAutomations();
}

function bindHomeAutomations() {
    document.getElementById('home-automations-open')?.addEventListener('click', () => {
        if (autoPageOpen) closeHomeAutomations();
        else openHomeAutomations();
    });
    document.getElementById('home-automations-close')?.addEventListener('click', () => closeHomeAutomations());
    document.getElementById('auto-cancel')?.addEventListener('click', () => {
        autoDraft = null;
        renderHomeAutomations();
    });
    document.getElementById('auto-save')?.addEventListener('click', async () => {
        const btn = document.getElementById('auto-save');
        if (btn) btn.disabled = true;
        try {
            await homeAutoSave();
        } catch (err) {
            showToast(err.message || 'Could not save', 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    });
    document.getElementById('auto-name')?.addEventListener('input', () => {
        autoNameLocked = true;
        if (autoDraft) autoDraft.name = document.getElementById('auto-name').value;
    });
    const page = els.homeAutomationsPage;
    if (!page || page.dataset.autoBound) return;
    page.dataset.autoBound = '1';
    page.addEventListener('click', async (event) => {
        const starter = event.target.closest('[data-auto-starter]');
        if (starter) {
            homeAutoStarter(starter.getAttribute('data-auto-starter'));
            return;
        }
        if (event.target.closest('[data-auto-new]')) {
            homeAutoStartEditor({});
            return;
        }
        const enable = event.target.closest('[data-auto-enable]');
        if (enable) {
            const id = enable.closest('[data-auto-id]')?.getAttribute('data-auto-id');
            const want = enable.checked;
            homeDashEpoch += 1;
            const rule = (homeDash.automations || []).find((row) => row.id === id);
            const previous = Boolean(rule?.enabled);
            if (rule) rule.enabled = want;
            const send = () => homeApi({ action: 'automation_enable', id, enabled: want });
            try {
                let data;
                try {
                    data = await send();
                } catch (err) {
                    if (!String(err?.message || '').includes('panel is busy')) throw err;
                    data = await send();
                }
                if (!data.ok) throw new Error(data.error || 'Could not update');
                homeDash.automations = data.automations || homeDash.automations;
                const saved = (homeDash.automations || []).find((row) => row.id === id);
                if (saved) saved.enabled = want;
                renderHomeAutomations();
            } catch (err) {
                if (rule) rule.enabled = previous;
                renderHomeAutomations();
                showToast(err.message || 'Could not update', 'error');
            }
            return;
        }
        const edit = event.target.closest('[data-auto-edit]');
        if (edit) {
            const id = edit.closest('[data-auto-id]')?.getAttribute('data-auto-id');
            const rule = (homeDash.automations || []).find((row) => row.id === id);
            if (rule) homeAutoStartEditor(homeAutoDraftFromRule(rule));
            return;
        }
        const copy = event.target.closest('[data-auto-copy]');
        if (copy) {
            const id = copy.closest('[data-auto-id]')?.getAttribute('data-auto-id');
            const rule = (homeDash.automations || []).find((row) => row.id === id);
            if (rule) homeAutoStartEditor(homeAutoDraftFromRule(rule, true), { asCopy: true });
            return;
        }
        const del = event.target.closest('[data-auto-del]');
        if (del) {
            const id = del.closest('[data-auto-id]')?.getAttribute('data-auto-id');
            const rule = (homeDash.automations || []).find((row) => row.id === id);
            const label = String(rule?.name || 'this automation').trim() || 'this automation';
            if (!window.confirm(`Delete “${label}”? This cannot be undone.`)) return;
            try {
                const data = await homeApi({ action: 'automation_delete', id });
                if (!data.ok) throw new Error(data.error || 'Could not delete');
                homeDash.automations = data.automations || [];
                renderHomeAutomations();
            } catch (err) {
                showToast(err.message || 'Could not delete', 'error');
            }
            return;
        }
        if (event.target.closest('[data-auto-clear-when]') || event.target.hasAttribute?.('data-auto-clear-when')) {
            const x = event.target.closest('[data-auto-clear-when]');
            if (autoDraft && x) {
                const list = homeAutoTriggers();
                const i = Number(x.getAttribute('data-auto-clear-when'));
                if (Number.isFinite(i)) list.splice(i, 1);
                else list.splice(0, 1);
                homeAutoSetTriggers(list);
            }
            homeAutoFollowName();
            renderHomeAutoEditor();
            return;
        }
        const whenMatch = event.target.closest('[data-auto-when-match]');
        if (whenMatch && autoDraft) {
            autoDraft.when_match = whenMatch.getAttribute('data-auto-when-match') === 'all' ? 'all' : 'any';
            homeAutoFollowName();
            renderHomeAutoEditor();
            return;
        }
        const thenBulkApply = event.target.closest('[data-auto-bulk-apply]');
        if (thenBulkApply && autoDraft) {
            homeAutoApplyThenBulk();
            return;
        }
        const thenX = event.target.closest('[data-auto-then-x]');
        if (thenX && autoDraft) {
            autoDraft.actions.splice(Number(thenX.getAttribute('data-auto-then-x')), 1);
            homeAutoFollowName();
            renderHomeAutoEditor();
            return;
        }
        const ifX = event.target.closest('[data-auto-if-x]');
        if (ifX && autoDraft) {
            autoDraft.conditions.splice(Number(ifX.getAttribute('data-auto-if-x')), 1);
            renderHomeAutoEditor();
            return;
        }
        const ifAdd = event.target.closest('[data-auto-if]');
        if (ifAdd && autoDraft) {
            const which = ifAdd.getAttribute('data-auto-if');
            if (which === 'copy-when') {
                const n = homeAutoCopyWhenToIf();
                if (!n) {
                    showToast('Nothing new to copy from When', 'error');
                    return;
                }
                renderHomeAutoEditor();
                showToast(n === 1 ? 'Copied 1 item from When' : `Copied ${n} items from When`);
                return;
            }
            if (which === 'copy-then') {
                const n = homeAutoCopyThenToIf();
                if (!n) {
                    showToast('Nothing new to copy from Then', 'error');
                    return;
                }
                renderHomeAutoEditor();
                showToast(n === 1 ? 'Copied 1 item from Then' : `Copied ${n} items from Then`);
                return;
            }
            if (which === 'window') autoDraft.conditions.push({ type: 'time_window', start: '08:00', end: '22:00' });
            else if (which === 'sun') autoDraft.conditions.push({ type: 'sun_window', start: 'sunset', end: 'sunrise' });
            else if (which === 'powerwall') {
                if (!homeAutoPowerwallOn()) {
                    showToast('Turn on the Powerwall module first', 'error');
                    return;
                }
                autoDraft.conditions.push(homeAutoPowerwallTrigger('battery'));
            }
            else if (which === 'yarbo' || which === 'lymow') {
                if (which === 'yarbo' && !homeAutoYarboOn()) {
                    showToast('Turn on the Yarbo module first', 'error');
                    return;
                }
                if (which === 'lymow' && !homeAutoLymowOn()) {
                    showToast('Turn on the Lymow module first', 'error');
                    return;
                }
                autoDraft.conditions.push(homeAutoRobotTrigger(which, 'error'));
            }
            else {
                const used = new Set(homeAutoTriggers().map((t) => t.id).filter(Boolean));
                const other = homeAutoAllDevices().find((d) => !used.has(d.id));
                if (!other) {
                    showToast('Add another device first', 'error');
                    return;
                }
                const states = homeAutoIfStateOptions(other);
                autoDraft.conditions.push({ type: 'device', id: other.id, state: states[0] ? states[0][0] : 'on' });
            }
            renderHomeAutoEditor();
            return;
        }
        const dayBtn = event.target.closest('[data-day]');
        if (dayBtn && autoDraft) {
            const i = homeAutoTriggerIndex(dayBtn);
            const list = homeAutoTriggers();
            if (list[i]?.type === 'time') {
                const day = Number(dayBtn.getAttribute('data-day'));
                let current = Array.isArray(list[i].days) ? [...list[i].days] : [0, 1, 2, 3, 4, 5, 6];
                const idx = current.indexOf(day);
                if (idx >= 0) current.splice(idx, 1);
                else current.push(day);
                list[i].days = current.length === 7 ? undefined : current.sort((a, b) => a - b);
                homeAutoSetTriggers(list);
                renderHomeAutoEditor();
            }
            return;
        }
        const trayTab = event.target.closest('[data-auto-tray-list]');
        if (trayTab && autoDraft) {
            const next = trayTab.getAttribute('data-auto-tray-list') || 'all';
            homeAutoTrayMode = next === 'when' || next === 'then' ? next : 'all';
            renderHomeAutoTray();
            return;
        }
        const fold = event.target.closest('[data-auto-tray-fold]');
        if (fold && autoDraft) {
            event.preventDefault();
            const key = fold.getAttribute('data-auto-tray-fold') || '';
            if (!key) return;
            const collapsed = fold.getAttribute('aria-expanded') !== 'true';
            if (collapsed) {
                homeAutoTrayOpen.add(key);
                homeAutoTrayCollapsed.delete(key);
            } else {
                homeAutoTrayCollapsed.add(key);
                homeAutoTrayOpen.delete(key);
            }
            renderHomeAutoTray();
            return;
        }
        const tray = event.target.closest('[data-auto-tray]');
        if (tray && autoDraft) {
            homeAutoClickTray(tray.getAttribute('data-auto-tray'), tray.getAttribute('data-id') || '');
        }
    });
    page.addEventListener('input', (event) => {
        if (!autoDraft) return;
        if (event.target.matches('#auto-tray-filter')) {
            homeAutoTrayFilter = String(event.target.value || '');
            renderHomeAutoTray();
            return;
        }
        if (event.target.matches('[data-auto-if-filter]')) {
            const i = Number(event.target.getAttribute('data-auto-if-filter'));
            const query = String(event.target.value || '');
            if (Number.isFinite(i)) homeAutoIfDeviceQuery.set(i, query);
            const chip = event.target.closest('[data-auto-if-i]');
            const select = chip?.querySelector('[data-auto-if-id]');
            homeAutoFillIfDeviceSelect(select, select?.value || '', query);
            return;
        }
        if (event.target.matches('[data-auto-bright], [data-auto-hex], [data-auto-kelvin], [data-auto-celsius], [data-auto-adaptive]')) {
            homeAutoApplyThenLook(event.target);
            homeAutoFollowName();
        }
    });
    page.addEventListener('change', (event) => {
        if (event.target.matches('#auto-timezone')) {
            homeAutoSaveTimezone(event.target.value);
            return;
        }
        if (!autoDraft) return;
        if (event.target.matches('[data-auto-at]')) {
            const i = homeAutoTriggerIndex(event.target);
            const list = homeAutoTriggers();
            if (list[i]) list[i].at = event.target.value;
            homeAutoSetTriggers(list);
        }
        if (event.target.matches('[data-auto-sun]')) {
            const i = homeAutoTriggerIndex(event.target);
            const list = homeAutoTriggers();
            if (list[i]) list[i].event = event.target.value;
            homeAutoSetTriggers(list);
        }
        if (event.target.matches('[data-auto-offset]')) {
            const i = homeAutoTriggerIndex(event.target);
            const list = homeAutoTriggers();
            if (list[i]) list[i].offset_min = Number(event.target.value || 0);
            homeAutoSetTriggers(list);
        }
        if (event.target.matches('[data-auto-event]')) homeAutoApplyEvent(event.target.value, homeAutoTriggerIndex(event.target));
        if (event.target.matches('[data-auto-stop]')) {
            const i = homeAutoTriggerIndex(event.target);
            const list = homeAutoTriggers();
            const stop = event.target.value;
            if (list[i]) {
                if (['press', 'double', 'hold'].includes(stop) && stop !== list[i].event) list[i].stop_event = stop;
                else delete list[i].stop_event;
                homeAutoSetTriggers(list);
            }
        }
        if (event.target.matches('[data-auto-input]')) homeAutoApplyThenLook(event.target);
        if (event.target.matches('[data-auto-for], [data-auto-for-unit]')) {
            const i = homeAutoTriggerIndex(event.target);
            const list = homeAutoTriggers();
            if (list[i]) list[i].for_sec = homeAutoReadDuration(event.target.closest('[data-auto-when]') || document);
            homeAutoSetTriggers(list);
        }
        if (event.target.matches('#auto-off-after-enabled, #auto-off-after-value, #auto-off-after-unit')) {
            homeAutoApplyOffAfterMode();
            homeAutoSyncOffAfterFields();
        }
        if (event.target.matches('#auto-hold-sec')) {
            autoDraft.hold_sec = Math.max(0, Number(event.target.value || 0));
        }
        if (event.target.matches('[data-auto-pw-metric], [data-auto-pw-op]')) {
            const i = homeAutoTriggerIndex(event.target);
            const list = homeAutoTriggers();
            if (list[i]?.type === 'threshold') {
                const chip = event.target.closest('[data-auto-when-i]');
                const metric = chip?.querySelector('[data-auto-pw-metric]')?.value || list[i].metric || 'battery';
                const op = chip?.querySelector('[data-auto-pw-op]')?.value || list[i].op || 'above';
                const value = Number(chip?.querySelector('[data-auto-thresh]')?.value);
                list[i] = homeAutoPowerwallTrigger(metric, op, Number.isFinite(value) ? value : undefined);
                homeAutoSetTriggers(list);
            }
        }
        if (event.target.matches('[data-auto-robot-event]')) {
            const i = homeAutoTriggerIndex(event.target);
            const list = homeAutoTriggers();
            if (homeAutoIsRobot(list[i])) {
                list[i] = homeAutoRobotTrigger(list[i].id, event.target.value);
                homeAutoSetTriggers(list);
            }
        }
        if (event.target.matches('[data-auto-yarbo-plan]')) {
            const i = homeAutoThenLookIndex(event.target);
            const action = autoDraft.actions?.[i];
            if (action?.kind === 'yarbo' && action.command === 'start_plan') {
                const planId = event.target.value;
                const plan = homeAutoPlans.find((row) => String(row.id) === String(planId));
                action.plan_id = planId;
                action.plan_name = plan?.name || '';
            }
        }
        if (event.target.matches('[data-auto-lymow-zones]')) {
            const i = homeAutoThenLookIndex(event.target);
            const action = autoDraft.actions?.[i];
            if (action?.kind === 'lymow' && action.command === 'start') {
                const selected = [...event.target.selectedOptions].map((opt) => opt.value).filter(Boolean);
                action.zones = selected;
                action.zone_names = selected.map((id) => {
                    const row = homeAutoLymowZones.find((z) => z.hash_id === id);
                    return row?.name || id;
                });
            }
        }
        if (event.target.matches('[data-auto-thresh]')) {
            const i = homeAutoTriggerIndex(event.target);
            const list = homeAutoTriggers();
            if (list[i]?.type === 'threshold') list[i].value = Number(event.target.value);
            homeAutoSetTriggers(list);
        }
        if (event.target.matches('[data-auto-if-pw-metric], [data-auto-if-pw-op], [data-auto-if-thresh]')) {
            const i = Number(event.target.closest('[data-auto-if-i]')?.getAttribute('data-auto-if-i') || 0);
            const cond = autoDraft.conditions[i];
            if (homeAutoIsPowerwallThreshold(cond)) {
                const chip = event.target.closest('[data-auto-if-i]');
                const metric = chip?.querySelector('[data-auto-if-pw-metric]')?.value || cond.metric || 'battery';
                const op = chip?.querySelector('[data-auto-if-pw-op]')?.value || cond.op || 'above';
                const value = Number(chip?.querySelector('[data-auto-if-thresh]')?.value);
                autoDraft.conditions[i] = homeAutoPowerwallTrigger(metric, op, Number.isFinite(value) ? value : undefined);
            }
        }
        if (event.target.matches('[data-auto-if-robot-event]')) {
            const i = Number(event.target.closest('[data-auto-if-i]')?.getAttribute('data-auto-if-i') || 0);
            const cond = autoDraft.conditions[i];
            if (homeAutoIsRobot(cond)) {
                autoDraft.conditions[i] = homeAutoRobotTrigger(cond.id, event.target.value);
            }
        }
        if (event.target.matches('[data-auto-bulk-cmd]')) {
            homeAutoRefreshThenBulkParams();
        }
        if (event.target.matches('[data-auto-bulk-adaptive]')) {
            const bulk = document.getElementById('auto-then-bulk');
            const params = bulk?.querySelector('[data-auto-bulk-params]');
            const cmd = bulk?.querySelector('[data-auto-bulk-cmd]')?.value || 'on';
            if (params) {
                params.innerHTML = homeAutoThenBulkParamsHtml(cmd, {
                    ...(homeAutoThenBulkSample() || {}),
                    adaptive: event.target.checked,
                    hex: bulk.querySelector('[data-auto-bulk-hex]')?.value,
                    brightness: Number(bulk.querySelector('[data-auto-bulk-bright]')?.value),
                    kelvin: Number(bulk.querySelector('[data-auto-bulk-kelvin]')?.value),
                    pulse_count: Number(bulk.querySelector('[data-auto-bulk-pulse-count]')?.value),
                });
            }
        }
        if (event.target.matches('[data-auto-cmd]')) {
            const i = Number(event.target.closest('[data-auto-then]')?.getAttribute('data-auto-then') || 0);
            if (autoDraft.actions[i]) {
                autoDraft.actions[i].command = event.target.value;
                if (event.target.value === 'off') {
                    delete autoDraft.actions[i].input;
                    delete autoDraft.actions[i].input_name;
                }
                if (event.target.value === 'brightness' && autoDraft.actions[i].brightness == null) {
                    autoDraft.actions[i].brightness = 100;
                }
                if (event.target.value === 'pulse') {
                    if (!autoDraft.actions[i].hex) autoDraft.actions[i].hex = '#ff3b30';
                    if (!autoDraft.actions[i].pulse_count) autoDraft.actions[i].pulse_count = 3;
                    delete autoDraft.actions[i].brightness;
                    delete autoDraft.actions[i].kelvin;
                    delete autoDraft.actions[i].celsius;
                }
                if (!homeAutoThenCanOffAfter(autoDraft.actions[i])) {
                    delete autoDraft.actions[i].off_after_sec;
                } else if (!autoDraft.off_when_false && Number(autoDraft.off_after_sec || 0) > 0) {
                    autoDraft.actions[i].off_after_sec = Number(autoDraft.off_after_sec);
                }
            }
        }
        if (event.target.matches('[data-auto-pulse-count]')) {
            homeAutoApplyThenLook(event.target);
        }
        if (event.target.matches('[data-auto-bright], [data-auto-hex], [data-auto-kelvin], [data-auto-celsius], [data-auto-adaptive]')) {
            homeAutoApplyThenLook(event.target);
        }
        if (event.target.matches('[data-auto-if-start]')) {
            const i = Number(event.target.closest('[data-auto-if-i]')?.getAttribute('data-auto-if-i') || 0);
            if (autoDraft.conditions[i]) autoDraft.conditions[i].start = event.target.value;
        }
        if (event.target.matches('[data-auto-if-end]')) {
            const i = Number(event.target.closest('[data-auto-if-i]')?.getAttribute('data-auto-if-i') || 0);
            if (autoDraft.conditions[i]) autoDraft.conditions[i].end = event.target.value;
        }
        if (event.target.matches('[data-auto-if-sun-start], [data-auto-if-sun-end]')) {
            const i = Number(event.target.closest('[data-auto-if-i]')?.getAttribute('data-auto-if-i') || 0);
            const cond = autoDraft.conditions[i];
            if (cond && cond.type === 'sun_window') {
                if (event.target.matches('[data-auto-if-sun-start]')) cond.start = event.target.value === 'sunrise' ? 'sunrise' : 'sunset';
                if (event.target.matches('[data-auto-if-sun-end]')) cond.end = event.target.value === 'sunset' ? 'sunset' : 'sunrise';
                if (cond.start === cond.end) cond.end = cond.start === 'sunset' ? 'sunrise' : 'sunset';
            }
        }
        if (event.target.matches('[data-auto-if-id]')) {
            const i = Number(event.target.closest('[data-auto-if-i]')?.getAttribute('data-auto-if-i') || 0);
            if (autoDraft.conditions[i]) {
                autoDraft.conditions[i].id = event.target.value;
                const states = homeAutoIfStateOptions(homeAutoDeviceById(event.target.value));
                if (!states.some(([v]) => v === autoDraft.conditions[i].state)) {
                    autoDraft.conditions[i].state = states[0] ? states[0][0] : 'on';
                }
                if (autoDraft.conditions[i].state !== 'motion') {
                    delete autoDraft.conditions[i].within_sec;
                }
                if (autoDraft.conditions[i].state !== 'no_motion') {
                    delete autoDraft.conditions[i].for_sec;
                }
            }
        }
        if (event.target.matches('[data-auto-if-state]')) {
            const i = Number(event.target.closest('[data-auto-if-i]')?.getAttribute('data-auto-if-i') || 0);
            if (autoDraft.conditions[i]) {
                const raw = event.target.value;
                const chip = event.target.closest('[data-auto-if-i]');
                const parsed = homeAutoParseThresholdEvent(raw);
                if (parsed) {
                    const fallback = homeAutoThresholdFallback(parsed.metric);
                    const value = Number(chip?.querySelector('[data-auto-if-thresh]')?.value);
                    autoDraft.conditions[i] = {
                        type: 'threshold',
                        id: autoDraft.conditions[i].id || '',
                        metric: parsed.metric,
                        op: parsed.op,
                        value: Number.isFinite(value) ? value : fallback,
                    };
                } else {
                    autoDraft.conditions[i] = {
                        type: 'device',
                        id: autoDraft.conditions[i].id || '',
                        state: raw,
                    };
                    if (raw !== 'motion') {
                        delete autoDraft.conditions[i].within_sec;
                    }
                    if (raw !== 'no_motion') {
                        delete autoDraft.conditions[i].for_sec;
                    }
                }
            }
        }
        if (event.target.matches('[data-auto-if-within-mode]')) {
            const chip = event.target.closest('[data-auto-if-i]');
            const i = Number(chip?.getAttribute('data-auto-if-i') || 0);
            const cond = autoDraft.conditions[i];
            if (cond) {
                if (event.target.value === 'within') {
                    cond.within_sec = homeAutoReadIfWithin(chip) || 3600;
                } else {
                    delete cond.within_sec;
                }
            }
        }
        if (event.target.matches('[data-auto-if-within], [data-auto-if-within-unit]')) {
            const chip = event.target.closest('[data-auto-if-i]');
            const i = Number(chip?.getAttribute('data-auto-if-i') || 0);
            if (autoDraft.conditions[i]) homeAutoApplyIfWithin(autoDraft.conditions[i], chip);
        }
        if (event.target.matches('[data-auto-if-for-mode]')) {
            const chip = event.target.closest('[data-auto-if-i]');
            const i = Number(chip?.getAttribute('data-auto-if-i') || 0);
            const cond = autoDraft.conditions[i];
            if (cond) {
                if (event.target.value === 'for') {
                    cond.for_sec = homeAutoReadIfFor(chip) || 3600;
                } else {
                    delete cond.for_sec;
                }
            }
        }
        if (event.target.matches('[data-auto-if-for], [data-auto-if-for-unit]')) {
            const chip = event.target.closest('[data-auto-if-i]');
            const i = Number(chip?.getAttribute('data-auto-if-i') || 0);
            if (autoDraft.conditions[i]) homeAutoApplyIfFor(autoDraft.conditions[i], chip);
        }
        if (event.target.matches('[data-auto-at], [data-auto-sun], [data-auto-offset], [data-auto-event], [data-auto-stop], [data-auto-for], [data-auto-for-unit], #auto-off-after-enabled, #auto-off-after-value, #auto-off-after-unit, #auto-hold-sec, [data-auto-thresh], [data-auto-pw-metric], [data-auto-pw-op], [data-auto-cmd], [data-auto-bright], [data-auto-hex], [data-auto-kelvin], [data-auto-celsius], [data-auto-input], [data-auto-robot-event], [data-auto-yarbo-plan], [data-auto-pulse-count], [data-auto-adaptive], [data-auto-if-within-mode], [data-auto-if-within], [data-auto-if-within-unit], [data-auto-if-for-mode], [data-auto-if-for], [data-auto-if-for-unit]')) {
            homeAutoFollowName();
        } else {
            homeAutoSyncName();
        }
        if (event.target.matches('[data-auto-event], [data-auto-stop], [data-auto-cmd], [data-auto-sun], #auto-off-after-enabled, #auto-hold-sec, [data-auto-if-id], [data-auto-if-state], [data-auto-if-within-mode], [data-auto-if-for-mode], [data-auto-if-sun-start], [data-auto-if-sun-end], [data-auto-pw-metric], [data-auto-pw-op], [data-auto-if-pw-metric], [data-auto-if-pw-op], [data-auto-robot-event], [data-auto-if-robot-event], [data-auto-yarbo-plan], [data-auto-pulse-count], [data-auto-adaptive]')) renderHomeAutoEditor();
    });
    page.addEventListener('dragstart', (event) => {
        const tray = event.target.closest('[data-auto-tray]');
        const thenChip = event.target.closest('[data-auto-then]');
        if (tray) {
            autoDrag = { kind: tray.getAttribute('data-auto-tray'), id: tray.getAttribute('data-id') || '' };
            event.dataTransfer?.setData('text/plain', 'auto');
            return;
        }
        if (thenChip) {
            if (event.target.closest('input, select, button, label')) {
                event.preventDefault();
                return;
            }
            autoDrag = { kind: 'reorder', index: Number(thenChip.getAttribute('data-auto-then')) };
            event.dataTransfer?.setData('text/plain', 'auto');
        }
    });
    page.addEventListener('dragend', () => {
        autoDrag = null;
        page.querySelectorAll('.auto-drop.is-over').forEach((el) => el.classList.remove('is-over'));
    });
    page.addEventListener('dragover', (event) => {
        const zone = event.target.closest('[data-auto-zone]');
        if (!zone) return;
        event.preventDefault();
        zone.classList.add('is-over');
    });
    page.addEventListener('dragleave', (event) => {
        const zone = event.target.closest('[data-auto-zone]');
        if (zone && !zone.contains(event.relatedTarget)) zone.classList.remove('is-over');
    });
    page.addEventListener('drop', (event) => {
        const zone = event.target.closest('[data-auto-zone]');
        if (!zone || !autoDrag) return;
        event.preventDefault();
        zone.classList.remove('is-over');
        const which = zone.getAttribute('data-auto-zone');
        if (autoDrag.kind === 'reorder' && which === 'then' && autoDraft) {
            const from = autoDrag.index;
            const target = event.target.closest('[data-auto-then]');
            const to = target ? Number(target.getAttribute('data-auto-then')) : autoDraft.actions.length - 1;
            if (from !== to && autoDraft.actions[from]) {
                const [item] = autoDraft.actions.splice(from, 1);
                autoDraft.actions.splice(Math.max(0, to), 0, item);
                renderHomeAutoEditor();
            }
            autoDrag = null;
            return;
        }
        homeAutoApplyTray(autoDrag.kind, autoDrag.id, which);
        autoDrag = null;
    });
}

function lymowCamMode() {
    const checked = document.querySelector('input[name="lymow-cam-mode"]:checked');
    return checked?.value === 'stream' ? 'stream' : 'stills';
}

let lymowSnapTimer = null;
let lymowSnapBusy = false;
let lymowSnapObjectUrl = '';
let lymowCloudTimer = null;
let lymowCameraModeStarted = '';

function stopLymowSnapshots() {
    if (lymowSnapTimer) {
        clearInterval(lymowSnapTimer);
        lymowSnapTimer = null;
    }
}

function stopLymowCloudPoll() {
    if (lymowCloudTimer) {
        clearInterval(lymowCloudTimer);
        lymowCloudTimer = null;
    }
}

function stopLymowCamera() {
    lymowCameraModeStarted = '';
    stopLymowSnapshots();
    fetch('/api/lymow.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'stop_live' }),
    }).catch(() => {});
}

async function grabLymowSnapshot() {
    if (!els.lymowStream || lymowSnapBusy || document.hidden) return;
    if (els.lymowStream.closest('.module-pane-hidden')) return;
    lymowSnapBusy = true;
    const stream = lymowCamMode() === 'stream';
    const action = stream ? 'live' : 'snapshot';
    try {
        const res = await fetch(`/api/lymow.php?action=${action}&t=${Date.now()}`, { cache: 'no-store' });
        const type = (res.headers.get('content-type') || '').toLowerCase();
        if (!res.ok || !type.includes('jpeg')) {
            let message = `Camera ${stream ? 'stream' : 'snapshot'} failed (${res.status})`;
            if (type.includes('json')) {
                try {
                    const data = await res.json();
                    if (data.error) message = String(data.error);
                } catch { /* keep message */ }
            }
            throw new Error(message);
        }
        const blob = await res.blob();
        const url = URL.createObjectURL(blob);
        els.lymowStream.src = url;
        if (lymowSnapObjectUrl) URL.revokeObjectURL(lymowSnapObjectUrl);
        lymowSnapObjectUrl = url;
        if (els.lymowStreamError) {
            els.lymowStreamError.textContent = '';
            els.lymowStreamError.classList.add('hidden');
        }
        if (els.lymowCam) els.lymowCam.textContent = 'Up';
    } catch (err) {
        if (els.lymowStreamError) {
            els.lymowStreamError.textContent = err.message || 'Could not load Lymow camera.';
            els.lymowStreamError.classList.remove('hidden');
        }
        if (els.lymowCam) els.lymowCam.textContent = 'Down';
    } finally {
        lymowSnapBusy = false;
    }
}

async function startLymowCamera() {
    if (!els.lymowStream || document.hidden) return;
    if (els.lymowStream.closest('.module-pane-hidden')) return;
    const stream = lymowCamMode() === 'stream';
    const key = stream ? 'stream' : 'stills';
    if (lymowSnapTimer && lymowCameraModeStarted === key) return;
    lymowCameraModeStarted = key;
    if (stream) {
        try {
            await fetch('/api/lymow.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'start_live' }),
            });
        } catch { /* grab will surface the error */ }
    } else {
        fetch('/api/lymow.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'stop_live' }),
        }).catch(() => {});
    }
    const interval = stream ? 280 : 2500;
    if (lymowSnapTimer) {
        clearInterval(lymowSnapTimer);
        lymowSnapTimer = null;
    }
    grabLymowSnapshot();
    lymowSnapTimer = setInterval(grabLymowSnapshot, interval);
}

function startLymowCloudPoll() {
    if (lymowCloudTimer || document.hidden) return;
    if (!document.querySelector('#lymow-card:not(.module-pane-hidden)')) return;
    const tick = async () => {
        try {
            const res = await fetch('/api/lymow.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'refresh_cloud' }),
            });
            const data = await parseJsonResponse(res);
            updateLymowDashboard(data);
        } catch { /* keep last reading */ }
    };
    tick();
    lymowCloudTimer = setInterval(tick, 4000);
}

let lymowCmdBusy = false;
/** @type {Set<string>} */
let lymowTaskZones = new Set();
let lymowTaskZonesLabel = '';

function renderLymowZones(zones) {
    const list = Array.isArray(zones) ? zones : [];
    const prevSelected = new Set(lymowZonesSelected);
    lymowZones = list.map((z) => ({
        hash_id: String(z.hash_id || z.hashId || '').trim(),
        name: String(z.name || z.hash_id || z.hashId || '').trim(),
        enabled: z.enabled !== false && z.isEnabled !== false,
        area_m2: z.area_m2 != null ? Number(z.area_m2) : (z.area != null ? Number(z.area) : null),
    })).filter((z) => z.hash_id);
    const known = new Set(lymowZones.map((z) => z.hash_id));
    lymowZonesSelected = new Set([...prevSelected].filter((id) => known.has(id)));
    if (!els.lymowZonesList) {
        syncLymowStartEnabled();
        return;
    }
    if (!lymowZones.length) {
        els.lymowZonesList.innerHTML = '';
        if (els.lymowZonesHint) {
            els.lymowZonesHint.textContent = 'No zones yet. Tap Refresh to load names from the Lymow map.';
            els.lymowZonesHint.classList.remove('hidden');
        }
        syncLymowStartEnabled();
        return;
    }
    els.lymowZonesList.innerHTML = lymowZones.map((z) => {
        const on = lymowZonesSelected.has(z.hash_id);
        const mowing = lymowTaskZones.has(z.hash_id);
        const area = Number.isFinite(z.area_m2) && z.area_m2 > 0
            ? ` · ${Math.round(z.area_m2)} m²`
            : '';
        const disabled = z.enabled === false ? ' disabled' : '';
        const cls = `lymow-zone-chip${on ? ' is-on' : ''}${mowing ? ' is-mowing' : ''}`;
        return `<button type="button" class="${cls}" data-lymow-zone="${escapeHtml(z.hash_id)}"${disabled} aria-pressed="${on ? 'true' : 'false'}"${mowing ? ' title="Currently in the active mow task"' : ''}>${escapeHtml(z.name || z.hash_id)}${escapeHtml(area)}</button>`;
    }).join('');
    if (els.lymowZonesHint) {
        if (lymowTaskZonesLabel) {
            els.lymowZonesHint.textContent = `Mowing ${lymowTaskZonesLabel}. Select zones for the next Start.`;
        } else {
            const n = lymowZonesSelected.size;
            els.lymowZonesHint.textContent = n
                ? `${n} zone${n === 1 ? '' : 's'} selected for Start.`
                : 'Select one or more zones, then Start.';
        }
        els.lymowZonesHint.classList.remove('hidden');
    }
    syncLymowStartEnabled();
}

function syncLymowStartEnabled() {
    if (!els.lymowCmdStart) return;
    els.lymowCmdStart.disabled = lymowCmdBusy || lymowZonesSelected.size < 1;
    els.lymowCmdStart.title = lymowZonesSelected.size
        ? `Start ${lymowZonesSelected.size} selected zone${lymowZonesSelected.size === 1 ? '' : 's'}`
        : 'Select one or more zones';
}

function toggleLymowZone(hashId) {
    const id = String(hashId || '').trim();
    if (!id) return;
    if (lymowZonesSelected.has(id)) lymowZonesSelected.delete(id);
    else lymowZonesSelected.add(id);
    renderLymowZones(lymowZones);
}

function selectAllLymowZones() {
    lymowZones.forEach((z) => {
        if (z.enabled !== false) lymowZonesSelected.add(z.hash_id);
    });
    renderLymowZones(lymowZones);
}

function clearLymowZonesSelection() {
    lymowZonesSelected.clear();
    renderLymowZones(lymowZones);
}

async function refreshLymowZones(force = true) {
    if (lymowZonesBusy) return;
    lymowZonesBusy = true;
    if (els.lymowZonesRefresh) els.lymowZonesRefresh.disabled = true;
    if (els.lymowZonesHint) els.lymowZonesHint.textContent = 'Loading zones from Lymow…';
    try {
        const res = await fetch('/api/lymow.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'maps' }),
        });
        const data = await parseJsonResponse(res);
        updateLymowDashboard(data);
        const msg = data.message || data.error || (data.ok ? 'Zones updated.' : 'Could not load zones.');
        if (els.lymowCmdStatus && force) els.lymowCmdStatus.textContent = msg;
        if (force && !data.ok && !data.cached) showToast(msg, 'error');
        else if (force && data.ok) showToast(msg, 'success');
    } catch (err) {
        const msg = err.message || 'Could not load Lymow zones.';
        if (els.lymowZonesHint) els.lymowZonesHint.textContent = msg;
        if (force) showToast(msg, 'error');
    } finally {
        lymowZonesBusy = false;
        if (els.lymowZonesRefresh) els.lymowZonesRefresh.disabled = false;
    }
}

async function sendLymowCommand(action, button) {
    const cmd = String(action || '').toLowerCase();
    if (!['start', 'pause', 'resume', 'dock', 'cancel'].includes(cmd) || lymowCmdBusy) return;
    if (cmd === 'cancel' && !confirm('Cancel the current Lymow task? This clears mow progress and leaves the mower where it is (it does not return to dock).')) {
        return;
    }
    const zones = [...lymowZonesSelected];
    if (cmd === 'start' && !zones.length) {
        showToast('Select one or more Lymow zones first', 'error');
        return;
    }
    lymowCmdBusy = true;
    const buttons = document.querySelectorAll('[data-lymow-cmd]');
    buttons.forEach((btn) => { btn.disabled = true; });
    if (els.lymowCmdStatus) els.lymowCmdStatus.textContent = 'Sending…';
    try {
        const body = { action: cmd };
        if (cmd === 'start') body.zones = zones;
        const res = await fetch('/api/lymow.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
        });
        const data = await parseJsonResponse(res);
        updateLymowDashboard(data);
        const msg = data.message || data.error || (data.ok ? 'Sent.' : 'Failed.');
        if (els.lymowCmdStatus) els.lymowCmdStatus.textContent = msg;
        showToast(msg, data.ok ? 'success' : 'error');
    } catch (err) {
        const msg = err.message || 'Could not reach Lymow.';
        if (els.lymowCmdStatus) els.lymowCmdStatus.textContent = msg;
        showToast(msg, 'error');
    } finally {
        lymowCmdBusy = false;
        buttons.forEach((btn) => {
            if (btn.getAttribute('data-lymow-cmd') === 'start') return;
            btn.disabled = false;
        });
        syncLymowStartEnabled();
        if (button) button.blur();
    }
}

document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
        stopLymowCamera();
        stopLymowCloudPoll();
    } else if (document.querySelector('#lymow-card:not(.module-pane-hidden)')) {
        startLymowCamera();
        startLymowCloudPoll();
    }
});

function powerwallTransport() {
    const checked = document.querySelector('input[name="powerwall-transport"]:checked');
    return checked?.value === 'local' ? 'local' : 'cloud';
}

function settingsNamedValue(name) {
    const form = els.settingsForm;
    if (!form) return '';
    try {
        const fromForm = new FormData(form).get(name);
        if (typeof fromForm === 'string' && fromForm !== '') return fromForm;
    } catch {
        /* ignore */
    }
    const el = form.elements?.namedItem(name);
    if (!el || typeof el === 'string') return '';
    if ('value' in el) return String(el.value || '');
    return '';
}

function powerwallFormFields() {
    const host = (els.settingsPowerwallHost?.value || settingsNamedValue('powerwall_gateway_host') || '').trim();
    const email = (els.settingsPowerwallEmail?.value || settingsNamedValue('powerwall_gateway_email') || '').trim();
    const password = els.settingsPowerwallPassword?.value || settingsNamedValue('powerwall_gateway_password') || '';
    const secret = els.settingsPowerwallClientSecret?.value || settingsNamedValue('powerwall_client_secret') || '';
    const refresh = els.settingsPowerwallRefresh?.value || settingsNamedValue('powerwall_refresh_token') || '';
    return {
        powerwall_transport: powerwallTransport(),
        powerwall_region: els.settingsPowerwallRegion?.value || 'eu',
        powerwall_public_url: (els.settingsPowerwallPublicUrl?.value || '').trim(),
        powerwall_client_id: (els.settingsPowerwallClientId?.value || '').trim(),
        powerwall_energy_site_id: (els.settingsPowerwallSite?.value || '').trim(),
        powerwall_gateway_host: host,
        powerwall_gateway_email: email,
        powerwall_gateway_password: password,
        powerwall_client_secret: secret,
        powerwall_refresh_token: refresh,
    };
}

function withPowerwallSecrets(payload, fields) {
    const next = { ...payload };
    if (fields.powerwall_gateway_password !== '') {
        next.powerwall_gateway_password = fields.powerwall_gateway_password;
    }
    if (fields.powerwall_client_secret !== '') {
        next.powerwall_client_secret = fields.powerwall_client_secret;
    }
    if (fields.powerwall_refresh_token !== '') {
        next.powerwall_refresh_token = fields.powerwall_refresh_token;
    }
    return next;
}

function applyPowerwallTransport() {
    const local = powerwallTransport() === 'local';
    document.getElementById('settings-powerwall-local-fields')?.classList.toggle('hidden', !local);
    document.getElementById('settings-powerwall-cloud-fields')?.classList.toggle('hidden', local);
}

function applyCompanionSettingsVisibility() {
    const yarboOn = Boolean(els.settingsModuleYarbo?.checked);
    const powerwallOn = Boolean(els.settingsModulePowerwall?.checked);
    const lymowOn = Boolean(els.settingsModuleLymow?.checked);
    const homeOn = Boolean(els.settingsModuleHome?.checked);
    const unifiOn = Boolean(els.settingsModuleUnifi?.checked);
    document.getElementById('settings-yarbo-section')?.classList.toggle('hidden', !yarboOn);
    document.querySelector('[data-settings-nav="yarbo"]')?.classList.toggle('hidden', !yarboOn);
    // Never set native required on these: they live on the Yarbo pane, which is
    // display:none while Settings → Modules is open. HTML5 then blocks Save with
    // no visible bubble, so ticks look saved until refresh. JS/PHP still check.
    document.getElementById('settings-powerwall-section')?.classList.toggle(
        'hidden',
        !powerwallOn,
    );
    document.getElementById('settings-lymow-section')?.classList.toggle(
        'hidden',
        !lymowOn,
    );
    document.getElementById('settings-home-section')?.classList.toggle(
        'hidden',
        !homeOn,
    );
    document.getElementById('settings-unifi-section')?.classList.toggle(
        'hidden',
        !unifiOn,
    );
    document.querySelector('[data-settings-nav="powerwall"]')?.classList.toggle('hidden', !powerwallOn);
    document.querySelector('[data-settings-nav="lymow"]')?.classList.toggle('hidden', !lymowOn);
    document.querySelector('[data-settings-nav="home"]')?.classList.toggle('hidden', !homeOn);
    document.querySelector('[data-settings-nav="unifi"]')?.classList.toggle('hidden', !unifiOn);
    document.querySelector('[data-alert-row="yarbo"]')?.classList.toggle('hidden', !yarboOn);
    document.querySelector('[data-alert-row="powerwall"]')?.classList.toggle('hidden', !powerwallOn);
    document.querySelector('[data-alert-row="lymow"]')?.classList.toggle('hidden', !lymowOn);
    document.querySelectorAll('#paper-menu-list [data-menu-id]').forEach((row) => {
        const id = row.getAttribute('data-menu-id') || '';
        let show = true;
        if (id === 'robots') {
            const hasVac = (homeDash.devices || []).some((d) => String(d.kind || '') === 'vacuum');
            show = yarboOn || lymowOn || hasVac;
        }         else if (id === 'powerwall') show = powerwallOn;
        else if (id === 'house' || id === 'heat' || id === 'access') show = homeOn;
        row.classList.toggle('hidden', !show);
    });
    const active = document.querySelector('.settings-section.is-active');
    if (active?.classList.contains('hidden')) {
        showSettingsPane('modules');
    }
    applyVestaboardLiveChoices({
        yarbo: yarboOn,
        powerwall: powerwallOn,
        lymow: lymowOn,
    }, els.settingsVestaboardLive?.value || '');
    applyPaperPreviewModules();
}

function onModuleCheckboxChange(event) {
    const yarboOn = Boolean(els.settingsModuleYarbo?.checked);
    const powerwallOn = Boolean(els.settingsModulePowerwall?.checked);
    const lymowOn = Boolean(els.settingsModuleLymow?.checked);
    const homeOn = Boolean(els.settingsModuleHome?.checked);
    const unifiOn = Boolean(els.settingsModuleUnifi?.checked);
    if (!yarboOn && !powerwallOn && !lymowOn && !homeOn && !unifiOn) {
        if (event?.currentTarget) event.currentTarget.checked = true;
        showToast('Keep at least one module on', 'error');
        return;
    }
    applyCompanionSettingsVisibility();
    updateVestaboardSmartHint({
        yarbo: yarboOn,
        powerwall: powerwallOn,
        lymow: lymowOn,
    });
}

function applyRobotCard(data) {
    if (!els.battery || !els.state || !els.charging || !els.heading || !els.headType || !els.errorCode) return;
    els.battery.textContent = data.battery != null ? `${data.battery}%` : '—';
    applyBatteryLevel(els.battery, data.battery, data.charging_label);
    {
        const state = data.state ?? '';
        els.state.textContent = state.toLowerCase() === 'rain' ? 'Rain' : (state || '—');
        let stateClass = 'value badge';
        if (state === 'active') stateClass += ' active';
        else if (state.toLowerCase() === 'rain') stateClass += ' rain';
        els.state.className = stateClass;
    }
    {
        const chargeLabel = data.charging_label || (data.charging ? 'Yes' : 'No');
        els.charging.textContent = chargeLabel;
        els.charging.className = `value${chargeLabel === 'Full' ? ' badge active' : ''}`;
    }
    els.heading.textContent = data.heading != null ? `${data.heading}°` : '—';
    els.headType.textContent = data.head_type_name ?? '—';
    {
        const err = data.error_code ?? '—';
        const pf = typeof data.power_fault === 'number' ? data.power_fault : null;
        els.errorCode.textContent = pf > 0 ? `${err} (power ${pf})` : String(err);
        const hasError = Number(data.error_code) > 0 || pf > 0;
        els.errorCode.className = hasError ? 'value is-error' : 'value';
    }
    updateRainStatus(data);
    if (els.updatedAt) els.updatedAt.textContent = formatUpdatedAt(data.updated_at);
    if (typeof updateControllerTile === 'function') updateControllerTile();
}

function updateStatus(data) {
    applyRobotNameSubtitle(typeof data.robot_name === 'string' ? data.robot_name : '');
    applyHubFromStatus(data);
    applyRobotCard(data);
    updateRobotOnMap(data);
    renderDiagnostics(data);
    updatePlanActivity(data);
    updateHeadControls(data);
    updateVestaboardDashboard(data);
    updateControlTiles(data);
}

function renderDiagnostics(data) {
    const network = data.network || {};
    const batteryDiag = data.battery_diagnostics || {};
    const rtkDiag = data.rtk_diagnostics || {};

    if (els.connectionType) {
        els.connectionType.textContent = fmtOrDash(data.connection_type);
    }
    if (els.connectionStatus) {
        const status = String(data.connection_status || 'Unknown');
        els.connectionStatus.textContent = status;
        const badgeClass = status.toLowerCase();
        els.connectionStatus.className = `value badge ${badgeClass}`;
    }
    if (els.wifiNetwork) {
        els.wifiNetwork.textContent = formatWifiNetwork(data.wifi);
    }
    if (els.wifiSignal) {
        els.wifiSignal.textContent = formatWifiSignal(data.wifi);
    }
    if (els.wifiSecurity) {
        els.wifiSecurity.textContent = formatWifiSecurity(data.wifi);
    }
    if (els.batteryTemp) {
        els.batteryTemp.textContent = formatBatteryTemp(batteryDiag);
        const hasCells = lastBatteryCells.length > 0;
        els.batteryTemp.disabled = !hasCells;
        els.batteryTemp.classList.toggle('is-clickable', hasCells);
        els.batteryTemp.title = hasCells ? 'Show individual cell temperatures' : 'Cell temperatures';
        els.batteryTempStat?.classList.toggle('is-clickable', hasCells);
    }
    if (els.wirelessCharge) {
        els.wirelessCharge.textContent = formatWirelessCharge(batteryDiag);
    }
    if (els.rtkStatus) {
        const rtk = rtkDiag.rtk_status;
        const fix = rtkDiag.fix_quality;
        const suffix = fix != null ? ` (fix ${fix})` : '';
        els.rtkStatus.textContent = rtk != null ? `${rtk}${suffix}` : '—';
    }
    if (els.rtcmAge) {
        const age = network.rtcm_age;
        els.rtcmAge.textContent = age != null ? `${age}` : '—';
    }
    if (els.routePriority) {
        els.routePriority.textContent = formatRoutePriority(network.route_priority);
        els.routePriority.classList.add('compact');
    }
    if (els.netModuleStatus) {
        els.netModuleStatus.textContent = formatNetModuleStatus(network.net_module_status);
        els.netModuleStatus.classList.add('compact');
    }
}

function formatRainLabel(data) {
    const fields = data?.rain_fields && typeof data.rain_fields === 'object' ? data.rain_fields : {};
    const hasFields = Object.keys(fields).length > 0;
    const reading = data?.rain_sensor_data;
    const detected = Boolean(data?.rain_detected);
    const num = reading != null && Number.isFinite(Number(reading)) ? String(Number(reading)) : null;
    if (!hasFields && num == null && !detected) {
        return { text: '—', className: 'value' };
    }
    if (detected) {
        return { text: num ? `Wet ${num}` : 'Wet', className: 'value badge rain' };
    }
    return { text: num ? `Dry ${num}` : 'Dry', className: 'value' };
}

function updateRainStatus(data) {
    const label = formatRainLabel(data);
    if (els.rain) {
        els.rain.textContent = label.text;
        els.rain.className = label.className;
    }
    if (els.rainSensor) {
        const fields = data?.rain_fields && typeof data.rain_fields === 'object' ? data.rain_fields : {};
        const paths = Object.entries(fields).map(([k, v]) => `${k}=${v}`).join(', ');
        if (paths) {
            els.rainSensor.textContent = paths;
            els.rainSensor.classList.add('compact');
            els.rainSensor.title = paths;
        } else if (data?.rain_sensor_data != null) {
            els.rainSensor.textContent = String(data.rain_sensor_data);
        } else {
            els.rainSensor.textContent = '—';
            els.rainSensor.removeAttribute('title');
        }
    }
}

function planActivityName(planStatus) {
    const named = String(planStatus.plan_name || '').trim();
    const id = planStatus.plan_id;
    const loaded = id != null
        ? loadedPlans.find((item) => String(item.id) === String(id))
        : null;
    if (named && named !== String(id ?? '')) {
        return named;
    }
    if (loaded) {
        return planDisplayName(loaded);
    }
    if (id != null && String(id) !== '') {
        return `Work plan ${id}`;
    }
    return '';
}

function formatPlanPercent(value) {
    const n = Number(value);
    if (!Number.isFinite(n)) {
        return '';
    }
    return `${n.toFixed(1)}%`;
}

function updatePlanActivity(data) {
    lastStatusData = data;
    if (!els.plansStatus || !els.plansActivityBadge || !els.plansActivityTitle) return;

    const planStatus = data.plan_status || {};
    const name = planActivityName(planStatus);
    const pctLabel = formatPlanPercent(planStatus.plan_percent);
    const remaining = Number(planStatus.remaining_m2);
    const hasRemaining = Number.isFinite(remaining);
    const details = [];

    let badge = 'Idle';
    let badgeClass = 'badge';
    let title = 'No plan running';
    let mode = 'idle';

    if (data.planning_paused) {
        badge = 'Paused';
        badgeClass = 'badge degraded';
        title = name || 'Work plan paused';
        mode = 'paused';
        if (planStatus.pause_reason) {
            details.push(String(planStatus.pause_reason));
        }
    } else if (data.plan_running) {
        badge = 'Running';
        badgeClass = 'badge active';
        title = name || 'Work plan in progress';
        mode = 'running';
    } else if (data.returning_to_dock) {
        badge = 'Docking';
        badgeClass = 'badge';
        title = 'Returning to dock';
        mode = 'docking';
    }

    if (data.rain_detected) {
        details.push('Rain detected');
    }
    if (planStatus.error_message) {
        details.push(String(planStatus.error_message));
    }
    if (hasRemaining && (mode === 'running' || mode === 'paused')) {
        details.unshift(`${remaining.toFixed(1)} m² left`);
    }

    els.plansStatus.className = `plan-activity is-${mode}`;
    els.plansActivityBadge.className = badgeClass;
    els.plansActivityBadge.textContent = badge;
    els.plansActivityTitle.textContent = title;

    if (els.plansActivityPct) {
        els.plansActivityPct.textContent = pctLabel;
    }
    if (els.plansActivityProgress && els.plansActivityBarWrap && els.plansActivityBar) {
        const n = Number(planStatus.plan_percent);
        const showBar = Number.isFinite(n) && (mode === 'running' || mode === 'paused');
        els.plansActivityProgress.classList.toggle('hidden', !showBar);
        if (showBar) {
            const width = Math.max(0, Math.min(100, n));
            els.plansActivityBar.style.width = `${width}%`;
            els.plansActivityBarWrap.setAttribute('aria-valuenow', String(Math.round(width)));
            els.plansActivityBarWrap.setAttribute('aria-valuetext', pctLabel);
        }
    }
    if (els.plansActivityDetail) {
        els.plansActivityDetail.textContent = details.join(' · ');
        els.plansActivityDetail.classList.toggle('hidden', details.length === 0);
    }
}

function updateHeadControls(data) {
    const headType = data.head_type != null ? Number(data.head_type) : null;
    currentHeadType = headType;

    if (!els.headControlsCard) return;

    const isMower = headType === 3 || headType === 5;
    const isSnow = headType === 1;
    const show = isMower || isSnow;

    els.headControlsCard.classList.toggle('hidden', !show);
    els.headMowerControls?.classList.toggle('hidden', !isMower);
    els.headSnowControls?.classList.toggle('hidden', !isSnow);
}

function updateVestaboardDashboard(data) {
    if (!els.vestaboardCard) return;
    const board = data.vestaboard;
    const enabled = Boolean(board?.enabled);
    els.vestaboardCard.classList.toggle('hidden', !enabled);
    if (board && 'night_hours_enabled' in board) {
        lastVestaboardNightHoursEnabled = Boolean(board.night_hours_enabled);
    }
    applyVestaboardLiveSwitch(data);
    applyVestaboardRotateState(board);
    if (!enabled) return;
    const hasLines = Array.isArray(board.lines) && board.lines.some((line) => String(line || '').trim() !== '');
    const hasCodes = Array.isArray(board.codes) && board.codes.some((row) => Array.isArray(row) && row.some((c) => Number(c) > 0));
    if (hasLines || hasCodes) {
        renderVestaboardPreview(board.lines, els.vestaboardBoard, board.codes);
        cacheVestaboardPreview(board);
    } else if (!restoreVestaboardPreviewCache()) {
        renderVestaboardPreview(board.lines, els.vestaboardBoard, board.codes);
    }
    if (els.vestaboardUpdatedAt) {
        const rel = formatTimeAgo(board.last_sent_at);
        els.vestaboardUpdatedAt.textContent = rel.text;
        els.vestaboardUpdatedAt.title = rel.title;
    }
    if (els.vestaboardResume) {
        els.vestaboardResume.classList.toggle('hidden', !board.external_hold);
    }
    if (els.vestaboardUpdatedDetail) {
        const liveWeather = (data.hub?.vestaboard_live || data.vestaboard_live) === 'weather'
            || String(board.verb || '').toUpperCase() === 'WEATHER';
        const weather = data.weather;
        if (liveWeather && weather && weather.ok === false) {
            const why = weather.error === 'no_coords'
                ? 'set location under Settings → Home'
                : (weather.error === 'fetch_failed'
                    ? 'Pi cannot reach the forecast service — check internet, then Save location again'
                    : (weather.error || 'no forecast'));
            els.vestaboardUpdatedDetail.textContent = ` · Weather offline (${why})`;
        } else if (board.last_error) {
            els.vestaboardUpdatedDetail.textContent = ` · ${board.last_error}`;
        } else if (board.external_hold) {
            if (board.external_hold_quiet) {
                const until = board.external_hold_until_hm || board.quiet_until || '';
                els.vestaboardUpdatedDetail.textContent = until
                    ? ` · Vestaboard app until quiet hours end (${until})`
                    : ' · Vestaboard app until quiet hours end';
            } else {
                const until = board.external_hold_until_hm || '';
                els.vestaboardUpdatedDetail.textContent = until
                    ? ` · Vestaboard app until ${until}`
                    : ' · Vestaboard app (paused)';
            }
        } else if (board.pending) {
            els.vestaboardUpdatedDetail.textContent = ' · sending…';
        } else if (board.watcher_ok === false) {
            // Do not nag "restart the panel" — status already nudges the watcher.
            els.vestaboardUpdatedDetail.textContent = ' · background updater catching up…';
        } else if (board.night_hours) {
            const until = board.night_until || '';
            els.vestaboardUpdatedDetail.textContent = board.night_open
                ? (until ? ` · night hours — door/window open until ${until}` : ' · night hours — door/window open')
                : (until ? ` · night hours until ${until}` : ' · night hours');
        } else if (board.quiet_hours) {
            els.vestaboardUpdatedDetail.textContent = ` · quiet hours until ${board.quiet_until || ''}`;
        } else if (board.rotating) {
            els.vestaboardUpdatedDetail.textContent = ' · rotating';
        } else {
            els.vestaboardUpdatedDetail.textContent = '';
        }
    }
    if (board.pending && !board.external_hold) {
        syncVestaboardIfPending();
    }
}

function vestaboardOvernightLocked(board) {
    return Boolean(board?.night_hours || board?.quiet_hours);
}

function applyVestaboardOvernightLock(board) {
    const locked = vestaboardOvernightLocked(board);
    els.vestaboardLiveSwitch?.classList.toggle('is-overnight-locked', locked);
    els.vestaboardOvernightHint?.classList.toggle('hidden', !locked || !Boolean(board?.enabled));
    els.vestaboardLiveSwitch?.querySelectorAll('button').forEach((btn) => {
        btn.disabled = locked;
        btn.setAttribute('aria-disabled', locked ? 'true' : 'false');
        if (locked) {
            btn.title = 'Locked during night or quiet hours';
        } else {
            btn.removeAttribute('title');
        }
    });
}

function applyVestaboardLiveSwitch(data) {
    if (!els.vestaboardLiveSwitch) return;
    const enabled = Boolean(data?.vestaboard?.enabled);
    els.vestaboardLiveSwitch.classList.toggle('hidden', !enabled);
    const extras = vestaboardExtraModules(data?.hub);
    applyVestaboardLiveChoices(extras, data?.hub?.vestaboard_live || data?.vestaboard_live || '');
    applyVestaboardOvernightLock(enabled ? (data?.vestaboard || null) : null);
}

function applyVestaboardRotateState(board) {
    lastVestaboardRotate = {
        rotate_enabled: Boolean(board?.rotate_enabled),
        rotate_views: Array.isArray(board?.rotate_views) ? board.rotate_views : lastVestaboardRotate.rotate_views,
        rotate_minutes: Number(board?.rotate_minutes) > 0 ? Number(board.rotate_minutes) : lastVestaboardRotate.rotate_minutes,
        rotating: Boolean(board?.rotating),
    };
    els.vestaboardRotateOpen?.classList.toggle('is-active', lastVestaboardRotate.rotating);
}

function rotateViewCheckboxes() {
    return [...document.querySelectorAll('[data-rotate-view]')];
}

function applyRotateViewChoices(extras) {
    const e = extras && typeof extras === 'object' ? extras : vestaboardExtraModules(lastHub);
    const count = (e.yarbo !== false ? 1 : 0) + (e.powerwall ? 1 : 0) + (e.lymow ? 1 : 0);
    document.querySelectorAll('[data-rotate-choice]').forEach((label) => {
        const id = label.getAttribute('data-rotate-choice') || '';
        let show = true;
        if (id === 'yarbo') show = e.yarbo !== false;
        else if (id === 'powerwall') show = Boolean(e.powerwall);
        else if (id === 'lymow') show = Boolean(e.lymow);
        else if (id === 'batteries') show = count >= 2;
        label.classList.toggle('hidden', !show);
    });
}

function fillVestaboardRotateForm() {
    applyRotateViewChoices(vestaboardExtraModules(lastHub));
    if (els.vestaboardRotateEnabled) {
        els.vestaboardRotateEnabled.checked = lastVestaboardRotate.rotate_enabled;
    }
    if (els.vestaboardRotateMinutes) {
        els.vestaboardRotateMinutes.value = String(lastVestaboardRotate.rotate_minutes || 5);
    }
    const selected = new Set(lastVestaboardRotate.rotate_views || []);
    rotateViewCheckboxes().forEach((box) => {
        const id = box.getAttribute('data-rotate-view') || '';
        const label = box.closest('[data-rotate-choice]');
        const visible = !label?.classList.contains('hidden');
        box.checked = visible && selected.has(id);
    });
    updateVestaboardRotateHint();
}

function selectedRotateViews() {
    return rotateViewCheckboxes()
        .filter((box) => box.checked && !box.closest('[data-rotate-choice]')?.classList.contains('hidden'))
        .map((box) => box.getAttribute('data-rotate-view') || '')
        .filter(Boolean);
}

function updateVestaboardRotateHint() {
    const views = selectedRotateViews();
    const needTwo = Boolean(els.vestaboardRotateEnabled?.checked) && views.length < 2;
    els.vestaboardRotateHint?.classList.toggle('hidden', !needTwo);
}

function openVestaboardRotateModal() {
    if (!els.vestaboardRotateModal) return;
    if (els.vestaboardLiveSwitch?.classList.contains('is-overnight-locked')) {
        showToast('Rotation is locked during night or quiet hours', 'error');
        return;
    }
    fillVestaboardRotateForm();
    els.vestaboardRotateModal.classList.remove('hidden');
    document.body.classList.add('modal-open');
}

function closeVestaboardRotateModal() {
    if (!els.vestaboardRotateModal) return;
    els.vestaboardRotateModal.classList.add('hidden');
    syncBodyModalClass();
}

async function saveVestaboardRotate(button) {
    const views = selectedRotateViews();
    const enabled = Boolean(els.vestaboardRotateEnabled?.checked);
    if (enabled && views.length < 2) {
        updateVestaboardRotateHint();
        showToast('Tick at least two views to rotate', 'error');
        return;
    }
    const minutes = Math.max(1, Math.min(60, parseInt(els.vestaboardRotateMinutes?.value || '5', 10) || 5));
    if (button) button.disabled = true;
    try {
        const res = await fetch('/api/vestaboard.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'rotate',
                rotate_enabled: enabled,
                rotate_views: views,
                rotate_minutes: minutes,
            }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not save rotation');
        applyVestaboardRotateState(data);
        if (data.hub || data.vestaboard_live) {
            applyVestaboardLiveSwitch({
                hub: data.hub || { vestaboard_live: data.vestaboard_live },
                vestaboard: { enabled: true, rotating: data.rotating },
                vestaboard_live: data.vestaboard_live,
            });
        }
        if (data.lines) {
            renderVestaboardPreview(data.lines, els.vestaboardBoard, data.codes);
        }
        closeVestaboardRotateModal();
        showToast(data.rotating ? 'Vestaboard rotation on' : 'Vestaboard rotation off', 'success');
        fetchStatus().catch(() => {});
    } catch (err) {
        showToast(err.message || 'Could not save rotation', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

function vestaboardExtraModules(hub) {
    const h = (hub && hub.modules) ? hub : lastHub;
    return {
        yarbo: h?.modules?.yarbo !== false,
        powerwall: Boolean(h?.modules?.powerwall),
        lymow: Boolean(h?.modules?.lymow),
    };
}

function applyVestaboardLiveChoices(extras, live) {
    const e = extras && typeof extras === 'object' ? extras : vestaboardExtraModules(lastHub);
    const enabled = {
        yarbo: e.yarbo !== false,
        powerwall: Boolean(e.powerwall),
        lymow: Boolean(e.lymow),
    };
    const allowAll = (enabled.yarbo ? 1 : 0) + (enabled.powerwall ? 1 : 0) + (enabled.lymow ? 1 : 0) >= 2;
    const visibleIds = [];
    els.vestaboardLiveSwitch?.querySelectorAll('[data-vestaboard-live]').forEach((btn) => {
        const id = btn.getAttribute('data-vestaboard-live') || '';
        let show = true;
        if (id === 'yarbo') show = enabled.yarbo;
        else if (id === 'powerwall') show = enabled.powerwall;
        else if (id === 'lymow') show = enabled.lymow;
        else if (id === 'batteries') show = allowAll;
        btn.classList.toggle('hidden', !show);
        if (show) visibleIds.push(id);
    });
    let chosen = live || 'yarbo';
    if (!visibleIds.includes(chosen)) {
        chosen = visibleIds[0] || 'yarbo';
    }
    els.vestaboardLiveSwitch?.querySelectorAll('[data-vestaboard-live]').forEach((btn) => {
        const id = btn.getAttribute('data-vestaboard-live') || '';
        btn.classList.toggle('is-active', id === chosen);
    });
    if (els.settingsVestaboardLive) {
        [...els.settingsVestaboardLive.options].forEach((opt) => {
            const id = opt.value;
            let show = true;
            if (id === 'yarbo') show = enabled.yarbo;
            else if (id === 'powerwall') show = enabled.powerwall;
            else if (id === 'lymow') show = enabled.lymow;
            else if (id === 'batteries') show = allowAll;
            opt.hidden = !show;
            opt.disabled = !show;
        });
        const values = [...els.settingsVestaboardLive.options]
            .filter((o) => !o.hidden && !o.disabled)
            .map((o) => o.value);
        els.settingsVestaboardLive.value = values.includes(chosen) ? chosen : (values[0] || 'yarbo');
    }
    applyRotateViewChoices(e);
}

async function setVestaboardLiveView(id, button) {
    if (els.vestaboardLiveSwitch?.classList.contains('is-overnight-locked')) {
        showToast('Live views are locked during night or quiet hours', 'error');
        return;
    }
    if (button) button.disabled = true;
    els.vestaboardLiveSwitch?.querySelectorAll('[data-vestaboard-live]').forEach((btn) => {
        btn.classList.toggle('is-active', btn.getAttribute('data-vestaboard-live') === id);
    });
    try {
        const res = await fetch('/api/vestaboard.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'live', vestaboard_live: id }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not change Vestaboard view');
        applyVestaboardLiveSwitch({
            hub: data.hub || { vestaboard_live: data.vestaboard_live || id },
            vestaboard: { enabled: true },
            vestaboard_live: data.vestaboard_live || id,
        });
        if (data.lines) {
            renderVestaboardPreview(data.lines, els.vestaboardBoard, data.codes);
        }
        const label = { yarbo: 'Yarbo', powerwall: 'Powerwall', lymow: 'Lymow', batteries: 'ALL' }[id] || id;
        showToast(`Vestaboard: ${label}`, 'success');
        fetchStatus().catch(() => {});
    } catch (err) {
        showToast(err.message || 'Could not change Vestaboard view', 'error');
        fetchStatus().catch(() => {});
    } finally {
        if (button && !els.vestaboardLiveSwitch?.classList.contains('is-overnight-locked')) {
            button.disabled = false;
        }
    }
}

async function syncVestaboardIfPending() {
    if (vestaboardSyncInFlight) return;
    const now = Date.now();
    if (now - vestaboardSyncAt < 15000) return;
    vestaboardSyncAt = now;
    vestaboardSyncInFlight = true;
    try {
        const res = await fetch('/api/vestaboard.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'send' }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) {
            vestaboardSyncAt = 0;
        }
    } catch {
        vestaboardSyncAt = 0;
    } finally {
        vestaboardSyncInFlight = false;
    }
}

function formatCloudStatus(cloudStatus) {
    if (!cloudStatus) return 'Cloud bridge: unknown';
    const parts = [];
    if (cloudStatus.sdk_installed) {
        const py = cloudStatus.python_executable || cloudStatus.python;
        parts.push(py ? `SDK installed (${py})` : 'SDK installed');
    } else {
        parts.push(cloudStatus.sdk_path_hint || 'SDK not installed (run ./scripts/install.sh)');
    }
    if (cloudStatus.configured) parts.push('credentials saved');
    if (cloudStatus.error) parts.push(cloudStatus.error);
    return `Cloud bridge: ${parts.join(' · ')}`;
}

async function sendHeadControl(action, value, button) {
    if (button) button.disabled = true;
    try {
        const res = await fetch('/api/head.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action,
                value,
                head_type: currentHeadType,
            }),
        });
        const data = await res.json();
        if (!data.ok) throw new Error(data.error || 'Head command failed');
        showToast(`${action.replace(/_/g, ' ')} sent`, 'success');
    } catch (err) {
        showToast(err.message || 'Head command failed', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

function renderPlansList(plans, note) {
    if (!els.plansList || !els.plansNote) return;

    loadedPlans = plans;
    els.plansNote.textContent = note || (plans.length ? `${plans.length} plan(s) loaded.` : 'No saved plans returned.');
    if (lastStatusData) {
        updatePlanActivity(lastStatusData);
    }

    if (!plans.length) {
        els.plansList.innerHTML = '';
        return;
    }

    els.plansList.innerHTML = plans.map((plan) => {
        const areas = Array.isArray(plan.area_ids) && plan.area_ids.length
            ? `Areas: ${plan.area_ids.join(', ')}`
            : 'No area IDs';
        return `
            <article class="plan-item">
                <div>
                    <strong>${escapeHtml(plan.name)}</strong>
                    <p class="hint">ID ${escapeHtml(String(plan.id))} · ${escapeHtml(areas)}</p>
                </div>
                <div class="plan-actions">
                    <button type="button" class="btn" data-plan-start="${escapeHtml(String(plan.id))}">Start</button>
                </div>
            </article>
        `;
    }).join('');

    els.plansList.querySelectorAll('[data-plan-start]').forEach((button) => {
        button.addEventListener('click', () => startPlan(button.dataset.planStart, button));
    });
}

function planDisplayName(plan) {
    const name = plan?.name ? String(plan.name) : '';
    const id = plan?.id != null ? String(plan.id) : '';
    if (name && name !== id) return name;
    return id ? `Plan ${id}` : 'this plan';
}

function escapeHtml(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function planStartPercent() {
    return Number(els.planStartPercent?.value ?? 0);
}

function savePlansCache(plans, meta = {}) {
    try {
        if (!Array.isArray(plans) || plans.length === 0) {
            localStorage.removeItem(PLAN_CACHE_KEY);
            return;
        }
        localStorage.setItem(PLAN_CACHE_KEY, JSON.stringify({
            plans,
            source: meta.source || 'cloud',
            loaded_at: meta.loaded_at || new Date().toISOString(),
            note: meta.note || null,
        }));
    } catch {
        // ignore quota errors
    }
}

function plansCacheAgeMs(cache) {
    const stamp = Date.parse(cache?.loaded_at || '');
    if (!Number.isFinite(stamp)) {
        return Number.POSITIVE_INFINITY;
    }
    return Math.max(0, Date.now() - stamp);
}

function formatPlansCacheAge(loadedAt) {
    const age = plansCacheAgeMs({ loaded_at: loadedAt });
    if (!Number.isFinite(age)) {
        return '';
    }
    const minutes = Math.floor(age / 60000);
    if (minutes < 1) return 'just now';
    if (minutes < 60) return `${minutes}m ago`;
    const hours = Math.floor(minutes / 60);
    if (hours < 48) return `${hours}h ago`;
    return `${Math.floor(hours / 24)}d ago`;
}

function restorePlansCache() {
    if (!els.plansList) return false;
    try {
        const raw = localStorage.getItem(PLAN_CACHE_KEY);
        if (!raw) return false;
        const cache = JSON.parse(raw);
        const plans = Array.isArray(cache?.plans) ? cache.plans : [];
        if (!plans.length) {
            localStorage.removeItem(PLAN_CACHE_KEY);
            return false;
        }
        const ageLabel = formatPlansCacheAge(cache.loaded_at);
        const note = `${plans.length} plan(s) from cache${ageLabel ? ` (${ageLabel})` : ''}. Auto-refreshes about once a day.`;
        renderPlansList(plans, note);
        return true;
    } catch {
        try {
            localStorage.removeItem(PLAN_CACHE_KEY);
        } catch {
            // ignore
        }
        return false;
    }
}

function plansCacheIsStale() {
    try {
        const raw = localStorage.getItem(PLAN_CACHE_KEY);
        if (!raw) return true;
        const cache = JSON.parse(raw);
        if (!Array.isArray(cache?.plans) || cache.plans.length === 0) {
            return true;
        }
        return plansCacheAgeMs(cache) >= PLAN_CACHE_TTL_MS;
    } catch {
        return true;
    }
}

function maybeRefreshPlansCache({ force = false } = {}) {
    if (!els.plansLoad && !els.plansList) return;
    if (!force && !plansCacheIsStale()) return;
    loadPlans(null, { quiet: true });
}

async function loadPlans(button, options = {}) {
    const quiet = Boolean(options.quiet);
    if (button) button.disabled = true;
    if (!quiet && els.plansNote && loadedPlans.length === 0) {
        els.plansNote.textContent = 'Loading plans from robot...';
    }

    try {
        const source = 'cloud';
        const res = await fetch(`/api/plans.php?source=${encodeURIComponent(source)}`);
        const data = await res.json();
        if (!data.ok) {
            throw new Error(data.error || 'Failed to load plans');
        }
        const plans = Array.isArray(data.plans) ? data.plans : [];
        const note = data.note
            ? (data.source ? `${data.note} (${data.source})` : data.note)
            : null;
        renderPlansList(plans, note);
        savePlansCache(plans, {
            source: data.source || source,
            note,
            loaded_at: new Date().toISOString(),
        });
        if (!quiet) {
            if (plans.length) {
                showToast(`Loaded ${plans.length} plan(s)`, 'success');
            } else if (!data.responded) {
                showToast('No response — try again while the robot is active', 'error');
            }
        }
    } catch (err) {
        if (quiet && loadedPlans.length) {
            // Keep the cached list visible; note already explains age.
            return;
        }
        if (els.plansNote) els.plansNote.textContent = err.message || 'Could not load plans';
        if (!quiet) {
            showToast(err.message || 'Could not load plans', 'error');
        }
    } finally {
        if (button) button.disabled = false;
    }
}

async function startPlan(planId, button) {
    if (!planId) return;
    if (lastStatusData?.rain_detected) {
        showToast('Yarbo rain detected — start plan blocked', 'error');
        return;
    }
    const plan = loadedPlans.find((item) => String(item.id) === String(planId));
    const label = planDisplayName(plan || { id: planId });
    if (!confirm(`Start ${label} at ${planStartPercent()}%?`)) return;

    button.disabled = true;
    try {
        const res = await fetch('/api/plans.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'start',
                plan_id: planId,
                percent: planStartPercent(),
            }),
        });
        const data = await res.json();
        if (!data.ok) throw new Error(data.error || 'Start failed');
        if (isCommandAckError(data.ack_msg)) throw new Error(data.ack_msg);
        if (typeof data.hold_controller === 'boolean') {
            applyControllerStateFromStatus(data);
            updateControllerTile();
        }
        if (data.ack_msg) {
            showToast(`${label} started (${data.ack_msg})`, 'success');
        } else if (data.via === 'official_payload') {
            showToast(`${label} start sent (no robot ack)`, 'success');
        } else {
            showToast(`${label} started`, 'success');
        }
        noteCommandQuiet();
    } catch (err) {
        showToast(err.message || 'Start failed', 'error');
    } finally {
        button.disabled = false;
    }
}

async function goToWaypointIndex(index, label, button) {
    if (!Number.isInteger(index) || index < 0 || index > 9999) {
        showToast('Waypoint index must be between 0 and 9999', 'error');
        return;
    }

    const targetLabel = label || `waypoint ${index}`;
    if (!confirm(`Send Yarbo to ${targetLabel}?`)) return;

    if (button) button.disabled = true;
    try {
        const res = await fetch('/api/waypoints.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'go', index }),
        });
        const data = await res.json();
        if (!data.ok) throw new Error(data.error || 'Waypoint command failed');
        if (typeof data.hold_controller === 'boolean') {
            applyControllerStateFromStatus(data);
            updateControllerTile();
        }
        showToast(`Sent to ${targetLabel}`, 'success');
        noteCommandQuiet();
    } catch (err) {
        showToast(err.message || 'Waypoint command failed', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

function closeWaypointMenus() {
    document.querySelectorAll('.item-menu-dropdown').forEach((menu) => {
        menu.classList.add('hidden');
    });
    document.querySelectorAll('[data-waypoint-menu][aria-expanded="true"]').forEach((button) => {
        button.setAttribute('aria-expanded', 'false');
    });
}

function closeWaypointEdits() {
    document.querySelectorAll('.waypoint-item.is-editing').forEach((item) => {
        item.classList.remove('is-editing');
        item.querySelector('.waypoint-view')?.classList.remove('hidden');
        item.querySelector('.waypoint-edit')?.classList.add('hidden');
    });
}

function bindWaypointItemEvents() {
    if (!els.waypointsList) return;

    els.waypointsList.querySelectorAll('[data-waypoint-go]').forEach((button) => {
        button.addEventListener('click', () => {
            closeWaypointMenus();
            goToWaypointIndex(
                Number(button.dataset.waypointGo),
                button.dataset.waypointLabel,
                button
            );
        });
    });

    els.waypointsList.querySelectorAll('[data-waypoint-menu]').forEach((button) => {
        button.addEventListener('click', (event) => {
            event.stopPropagation();
            const menu = button.parentElement?.querySelector('.item-menu-dropdown');
            const isOpen = button.getAttribute('aria-expanded') === 'true';
            closeWaypointMenus();
            if (!isOpen && menu) {
                menu.classList.remove('hidden');
                button.setAttribute('aria-expanded', 'true');
            }
        });
    });

    els.waypointsList.querySelectorAll('[data-waypoint-edit]').forEach((button) => {
        button.addEventListener('click', () => {
            const item = button.closest('.waypoint-item');
            if (!item) return;
            closeWaypointMenus();
            closeWaypointEdits();
            item.classList.add('is-editing');
            item.querySelector('.waypoint-view')?.classList.add('hidden');
            item.querySelector('.waypoint-edit')?.classList.remove('hidden');
            item.querySelector('.waypoint-edit-name')?.focus();
        });
    });

    els.waypointsList.querySelectorAll('[data-waypoint-delete]').forEach((button) => {
        button.addEventListener('click', () => {
            closeWaypointMenus();
            deleteWaypointBookmark(button.dataset.waypointDelete, button);
        });
    });

    els.waypointsList.querySelectorAll('.waypoint-edit-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            const item = form.closest('.waypoint-item');
            const id = item?.dataset.waypointId;
            const name = form.querySelector('.waypoint-edit-name')?.value.trim() ?? '';
            const index = Number(form.querySelector('.waypoint-edit-index')?.value ?? NaN);
            if (!id) return;
            updateWaypointBookmark(id, name, index, form.querySelector('button[type="submit"]'));
        });
    });

    els.waypointsList.querySelectorAll('[data-waypoint-edit-cancel]').forEach((button) => {
        button.addEventListener('click', () => {
            const item = button.closest('.waypoint-item');
            if (!item) return;
            item.classList.remove('is-editing');
            item.querySelector('.waypoint-view')?.classList.remove('hidden');
            item.querySelector('.waypoint-edit')?.classList.add('hidden');
        });
    });
}

function renderWaypointsList(waypoints, note) {
    if (!els.waypointsList || !els.waypointsNote) return;

    els.waypointsNote.textContent = note
        || (waypoints.length ? `${waypoints.length} saved waypoint(s).` : 'No saved waypoints yet.');

    if (!waypoints.length) {
        els.waypointsList.innerHTML = '';
        return;
    }

    els.waypointsList.innerHTML = waypoints.map((waypoint) => `
        <article class="waypoint-item" data-waypoint-id="${escapeHtml(waypoint.id)}">
            <div class="waypoint-view">
                <div class="waypoint-summary">
                    <strong>${escapeHtml(waypoint.name)}</strong>
                    <p class="hint">Index ${escapeHtml(String(waypoint.index))}</p>
                </div>
                <div class="waypoint-actions">
                    <button type="button" class="btn" data-waypoint-go="${escapeHtml(String(waypoint.index))}" data-waypoint-label="${escapeHtml(waypoint.name)}">Go</button>
                    <div class="item-menu">
                        <button
                            type="button"
                            class="btn-menu"
                            data-waypoint-menu
                            aria-label="Waypoint options for ${escapeHtml(waypoint.name)}"
                            aria-expanded="false"
                            aria-haspopup="menu"
                        >⋯</button>
                        <div class="item-menu-dropdown hidden" role="menu">
                            <button type="button" role="menuitem" data-waypoint-edit="${escapeHtml(waypoint.id)}">Edit</button>
                            <button type="button" role="menuitem" class="menu-danger" data-waypoint-delete="${escapeHtml(waypoint.id)}">Delete</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="waypoint-edit hidden">
                <form class="waypoint-edit-form">
                    <label class="settings-field">
                        <span class="label">Name</span>
                        <input type="text" class="waypoint-edit-name" maxlength="80" value="${escapeHtml(waypoint.name)}" required>
                    </label>
                    <label class="settings-field">
                        <span class="label">Robot index</span>
                        <input type="number" class="waypoint-edit-index" min="0" max="9999" value="${escapeHtml(String(waypoint.index))}" required>
                    </label>
                    <div class="waypoint-edit-actions">
                        <button type="submit" class="btn btn-secondary">Save</button>
                        <button type="button" class="btn btn-secondary" data-waypoint-edit-cancel>Cancel</button>
                    </div>
                </form>
            </div>
        </article>
    `).join('');

    bindWaypointItemEvents();
}

async function loadWaypoints() {
    try {
        const res = await fetch('/api/waypoints.php');
        const data = await res.json();
        if (!data.ok) throw new Error(data.error || 'Could not load waypoints');
        renderWaypointsList(data.waypoints || [], data.note || null);
    } catch (err) {
        if (els.waypointsNote) els.waypointsNote.textContent = err.message || 'Could not load waypoints';
    }
}

async function saveWaypointBookmark(event) {
    event.preventDefault();

    const name = els.waypointName?.value.trim() ?? '';
    const index = Number(els.waypointIndex?.value ?? NaN);
    if (!name) {
        showToast('Enter a waypoint name', 'error');
        return;
    }
    if (!Number.isInteger(index) || index < 0 || index > 9999) {
        showToast('Enter a valid robot index (0-9999)', 'error');
        return;
    }

    if (els.waypointSave) els.waypointSave.disabled = true;
    try {
        const res = await fetch('/api/waypoints.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'save', name, index }),
        });
        const data = await res.json();
        if (!data.ok) throw new Error(data.error || 'Save failed');
        renderWaypointsList(data.waypoints || [], null);
        if (els.waypointName) els.waypointName.value = '';
        showToast(`Saved "${name}"`, 'success');
    } catch (err) {
        showToast(err.message || 'Save failed', 'error');
    } finally {
        if (els.waypointSave) els.waypointSave.disabled = false;
    }
}

async function updateWaypointBookmark(id, name, index, button) {
    if (!id) return;
    if (!name) {
        showToast('Enter a waypoint name', 'error');
        return;
    }
    if (!Number.isInteger(index) || index < 0 || index > 9999) {
        showToast('Enter a valid robot index (0-9999)', 'error');
        return;
    }

    if (button) button.disabled = true;
    try {
        const res = await fetch('/api/waypoints.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'update', id, name, index }),
        });
        const data = await res.json();
        if (!data.ok) throw new Error(data.error || 'Update failed');
        renderWaypointsList(data.waypoints || [], null);
        showToast(`Updated "${name}"`, 'success');
    } catch (err) {
        showToast(err.message || 'Update failed', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

async function deleteWaypointBookmark(id, button) {
    if (!id) return;
    if (!confirm('Delete this saved waypoint?')) return;

    button.disabled = true;
    try {
        const res = await fetch('/api/waypoints.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete', id }),
        });
        const data = await res.json();
        if (!data.ok) throw new Error(data.error || 'Delete failed');
        renderWaypointsList(data.waypoints || [], null);
        showToast('Waypoint deleted', 'success');
    } catch (err) {
        showToast(err.message || 'Delete failed', 'error');
    } finally {
        button.disabled = false;
    }
}

function setSettingsError(message) {
    if (!els.settingsError) return;
    if (!message) {
        els.settingsError.textContent = '';
        els.settingsError.classList.add('hidden');
        return;
    }
    els.settingsError.textContent = message;
    els.settingsError.classList.remove('hidden');
}

function settingsHashPane() {
    const hash = (location.hash || '').replace(/^#/, '');
    if (hash === 'settings') return 'connection';
    if (hash.startsWith('settings/')) {
        const pane = hash.slice('settings/'.length);
        if (pane === 'cloud' || pane === 'rain') return 'yarbo';
        return SETTINGS_PANES.includes(pane) ? pane : 'connection';
    }
    return null;
}

function showSettingsPane(pane, { updateHash = true } = {}) {
    if (pane === 'cloud' || pane === 'rain') pane = 'yarbo';
    let id = SETTINGS_PANES.includes(pane) ? pane : 'connection';
    const section = document.querySelector(`[data-settings-pane="${id}"]`);
    if (section?.classList.contains('hidden')) {
        id = 'modules';
    }
    document.querySelectorAll('[data-settings-pane]').forEach((el) => {
        el.classList.toggle('is-active', el.getAttribute('data-settings-pane') === id);
    });
    document.querySelectorAll('[data-settings-nav]').forEach((el) => {
        el.classList.toggle('is-active', el.getAttribute('data-settings-nav') === id);
    });
    if (updateHash && settingsModalOpen) {
        const next = id === 'connection' ? '#settings' : `#settings/${id}`;
        if (location.hash !== next) {
            history.replaceState(null, '', `${location.pathname}${location.search}${next}`);
        }
    }
    if (id === 'home') {
        loadHomeDashboard().finally(() => {
            fillHomeLocationSettings();
        });
        ensureHomeLocationCoords().then(() => fillHomeLocationSettings()).catch(() => fillHomeLocationSettings());
        loadHomebridgeStatus({ silent: true });
    }
    if (id === 'unifi') {
        loadUnifiDashboard({ silent: true });
    }
    if (id === 'updates') {
        startHostResourcesPolling();
    } else {
        stopHostResourcesPolling();
    }
}

function openSettingsModal(pane) {
    if (!els.settingsModal) return;
    if (mailPageOpen) closeMailPage({ updateHash: false });
    if (autoPageOpen) closeHomeAutomations({ updateHash: false });
    const alreadyOpen = settingsModalOpen;
    settingsModalOpen = true;
    // Do not abort status here — Panel health needs live polls, and aborting left
    // a gateway 504 banner stuck until Settings closed.
    els.settingsModal.classList.remove('hidden');
    document.body.classList.add('settings-page-open');
    if (els.settingsOpen) {
        els.settingsOpen.textContent = 'Dashboard';
        els.settingsOpen.setAttribute('aria-expanded', 'true');
        els.settingsOpen.classList.add('is-active');
    }
    if (!alreadyOpen) {
        setCloudTestResult(null);
        setConnectionTestResult(null);
        setUpdateResult(null);
        loadSettings();
        loadPaperMonoDashboard();
        loadVestaboardPreview();
        if (lastUpdateStatus) {
            applyUpdateAvailability(lastUpdateStatus);
        }
        loadUpdateStatus();
        loadHttpsStatus();
    }
    const hashPane = typeof pane === 'string' ? pane : settingsHashPane();
    const start = hashPane
        || (isUpdateAvailable(lastUpdateStatus) ? 'updates' : 'connection');
    showSettingsPane(start);
    if (!alreadyOpen) {
        els.settingsHost?.focus();
    }
}

function closeSettingsModal() {
    if (!els.settingsModal) return;
    stopHostResourcesPolling();
    els.settingsModal.classList.add('hidden');
    document.body.classList.remove('settings-page-open');
    settingsModalOpen = false;
    if (els.settingsOpen) {
        els.settingsOpen.textContent = 'Settings';
        els.settingsOpen.setAttribute('aria-expanded', 'false');
        els.settingsOpen.classList.remove('is-active');
    }
    setSettingsError(null);
    setCloudTestResult(null);
    setConnectionTestResult(null);
    setUpdateResult(null);
    if ((location.hash || '').startsWith('#settings')) {
        history.replaceState(null, '', `${location.pathname}${location.search}`);
    }
    fetchStatus().catch(() => {});
}

function mailHashOpen() {
    return (location.hash || '').replace(/^#/, '') === 'mail';
}

function setMailCompanionVisible(visible) {
    const show = Boolean(visible);
    els.mailOpenWrap?.classList.toggle('hidden', !show);
    if (!show && mailPageOpen) {
        closeMailPage();
    }
}

function setMailUnreadBadge(count) {
    const n = Number(count || 0);
    if (!els.mailUnreadBadge) return;
    const has = n > 0;
    els.mailUnreadBadge.classList.toggle('hidden', !has);
    els.mailUnreadBadge.setAttribute('aria-hidden', has ? 'false' : 'true');
    els.mailUnreadBadge.title = n === 1 ? '1 unread message' : `${Math.max(0, n)} unread messages`;
    if (els.mailOpen) {
        els.mailOpen.setAttribute('aria-label', has
            ? `Messages, ${n === 1 ? '1 unread' : `${n} unread`}`
            : 'Messages');
    }
}

function openMailPage({ updateHash = true } = {}) {
    if (!els.mailPage || els.mailOpenWrap?.classList.contains('hidden')) return;
    if (settingsModalOpen) closeSettingsModal();
    if (autoPageOpen) closeHomeAutomations({ updateHash: false });
    const alreadyOpen = mailPageOpen;
    mailPageOpen = true;
    if (statusAbort) {
        statusAbort.abort();
        statusAbort = null;
        polling = false;
    }
    els.mailPage.classList.remove('hidden');
    document.body.classList.add('mail-page-open');
    if (els.mailOpen) {
        els.mailOpen.textContent = 'Dashboard';
        els.mailOpen.setAttribute('aria-expanded', 'true');
        els.mailOpen.classList.add('is-active');
    }
    if (updateHash && location.hash !== '#mail') {
        history.replaceState(null, '', `${location.pathname}${location.search}#mail`);
    }
    if (!alreadyOpen) {
        fetchPaperMail();
        document.getElementById('paper-mail-text')?.focus();
    }
}

function closeMailPage({ updateHash = true } = {}) {
    if (!els.mailPage) return;
    els.mailPage.classList.add('hidden');
    document.body.classList.remove('mail-page-open');
    mailPageOpen = false;
    if (els.mailOpen) {
        els.mailOpen.textContent = 'Messages';
        els.mailOpen.setAttribute('aria-expanded', 'false');
        els.mailOpen.classList.remove('is-active');
    }
    if (updateHash && mailHashOpen()) {
        history.replaceState(null, '', `${location.pathname}${location.search}`);
    }
}

async function loadCloudStatusHint() {
    if (!els.settingsCloudStatus) return;
    try {
        const res = await fetch('/api/cloud.php');
        const data = await parseJsonResponse(res);
        if (data.status) {
            els.settingsCloudStatus.textContent = formatCloudStatus(data.status);
        }
    } catch {
        // Keep previous hint; cloud status is optional
    }
}

async function loadSettings() {
    setSettingsError(null);
    try {
        const res = await fetch('/api/settings.php');
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not load settings');
        if (els.settingsHost) els.settingsHost.value = data.broker_host || '';
        if (els.settingsSerial) els.settingsSerial.value = data.serial || '';
        if (els.settingsHouseName) els.settingsHouseName.value = data.hub?.house_name || '';
        if (data.hub) {
            applyModuleSwitcher(data.hub);
            if (data.hub.modules?.home) {
                loadHomeDashboard();
            }
        }
        if (data.vestaboard) {
            updateVestaboardDashboard({ vestaboard: data.vestaboard, hub: data.hub });
        }
        if (els.settingsRobotName) els.settingsRobotName.value = data.robot_name || '';
        if (els.settingsCloudEnabled) {
            if (els.settingsCloudEnabled.type === 'checkbox') {
                els.settingsCloudEnabled.checked = true;
            } else {
                els.settingsCloudEnabled.value = '1';
            }
        }
        if (els.settingsCloudEmail) els.settingsCloudEmail.value = data.cloud?.cloud_email || '';
        if (els.settingsCloudPassword) els.settingsCloudPassword.value = '';
        if (els.settingsDataSource) {
            defaultDataSource = 'cloud';
            els.settingsDataSource.value = 'cloud';
        }
        if (els.settingsVestaboardEnabled) {
            els.settingsVestaboardEnabled.checked = Boolean(data.vestaboard?.enabled);
        }
        setVestaboardTransport(data.vestaboard?.transport === 'cloud' ? 'cloud' : 'local');
        if (els.settingsVestaboardHost) {
            els.settingsVestaboardHost.value = data.vestaboard?.host || 'vestaboard.local';
        }
        if (els.settingsVestaboardKey) els.settingsVestaboardKey.value = '';
        if (els.settingsVestaboardCloudToken) els.settingsVestaboardCloudToken.value = '';
        if (els.settingsVestaboardQuiet) {
            els.settingsVestaboardQuiet.checked = Boolean(data.vestaboard?.quiet_hours_enabled);
        }
        if (els.settingsVestaboardQuietStart) {
            els.settingsVestaboardQuietStart.value = data.vestaboard?.quiet_start || '22:00';
        }
        if (els.settingsVestaboardQuietEnd) {
            els.settingsVestaboardQuietEnd.value = data.vestaboard?.quiet_end || '07:00';
        }
        if (els.settingsVestaboardNight) {
            els.settingsVestaboardNight.checked = Boolean(data.vestaboard?.night_hours_enabled);
        }
        if (els.settingsVestaboardNightStart) {
            els.settingsVestaboardNightStart.value = data.vestaboard?.night_start || '22:00';
        }
        if (els.settingsVestaboardNightEnd) {
            els.settingsVestaboardNightEnd.value = data.vestaboard?.night_end || '07:00';
        }
        if (els.settingsVestaboardSmart) {
            els.settingsVestaboardSmart.checked = data.vestaboard?.smart_display !== false;
        }
        if (els.settingsVestaboardIdle) {
            els.settingsVestaboardIdle.value = data.vestaboard?.idle_default === 'weather' ? 'weather' : 'powerwall';
        }
        if (els.settingsVestaboardUnit) {
            els.settingsVestaboardUnit.value = data.vestaboard?.weather_unit === 'f' ? 'f' : 'c';
        }
        setQuietCodes(data.vestaboard?.quiet_codes);
        setNightCodes(data.vestaboard?.night_codes);
        updateQuietHoursClockHint(data.vestaboard);
        applyVestaboardQuietHours();
        applyVestaboardNightHours(data.vestaboard);
        updateVestaboardSmartHint(data.hub?.modules || {});
        if (els.settingsRainSensitivity) {
            const n = data.rain?.sensitivity;
            els.settingsRainSensitivity.value = n != null ? String(n) : '';
        }
        if (els.settingsYarboDockLights) {
            els.settingsYarboDockLights.checked = Boolean(data.dock_lights?.enabled);
        }
        if (els.settingsModuleYarbo) {
            els.settingsModuleYarbo.checked = data.hub?.modules?.yarbo !== false;
        }
        if (els.settingsModulePowerwall) {
            els.settingsModulePowerwall.checked = Boolean(data.hub?.modules?.powerwall);
        }
        if (els.settingsModuleLymow) {
            els.settingsModuleLymow.checked = Boolean(data.hub?.modules?.lymow);
        }
        if (els.settingsModuleHome) {
            els.settingsModuleHome.checked = Boolean(data.hub?.modules?.home);
        }
        if (els.settingsModuleUnifi) {
            els.settingsModuleUnifi.checked = Boolean(data.hub?.modules?.unifi);
        }
        if (els.settingsUnifiHost) els.settingsUnifiHost.value = data.unifi?.host || '';
        if (els.settingsUnifiVerifyTls) els.settingsUnifiVerifyTls.checked = Boolean(data.unifi?.verify_tls);
        if (els.settingsUnifiProtectKey) els.settingsUnifiProtectKey.value = '';
        if (els.settingsUnifiProtectUser) els.settingsUnifiProtectUser.value = data.unifi?.protect_username || '';
        if (els.settingsUnifiProtectPassword) els.settingsUnifiProtectPassword.value = '';
        if (els.settingsUnifiAccessToken) els.settingsUnifiAccessToken.value = '';
        if (els.settingsUnifiAccessStandalone) {
            els.settingsUnifiAccessStandalone.checked = Boolean(data.unifi?.access_standalone);
        }
        if (els.settingsUnifiDoorsTile) {
            els.settingsUnifiDoorsTile.checked = data.unifi?.doors_tile !== false;
        }
        if (els.settingsUnifiDoorsTileSensors) {
            els.settingsUnifiDoorsTileSensors.checked = Boolean(data.unifi?.doors_tile_sensors);
        }
        if (els.settingsUnifiSpeakersEnabled) {
            els.settingsUnifiSpeakersEnabled.checked = data.unifi?.speakers_enabled !== false;
        }
        if (els.settingsUnifiAirplayName) {
            els.settingsUnifiAirplayName.value = data.unifi?.airplay?.name
                || data.unifi?.airplay?.config?.name
                || 'Yarbo Speakers';
        }
        if (els.settingsUnifiAirplayResult && data.unifi?.airplay?.message) {
            els.settingsUnifiAirplayResult.textContent = data.unifi.airplay.message;
        }
        if (data.unifi?.homepod) {
            if (unifiDash) unifiDash.homepod = data.unifi.homepod;
            renderHomepodSettingsList(data.unifi.homepod);
            if (els.settingsUnifiHomepodResult && data.unifi.homepod.message) {
                setHomepodResult(data.unifi.homepod.message, true);
            }
        }
        if (data.unifi) {
            unifiDash = { ...unifiDash, ...data.unifi };
            syncRadioPlayerChrome({
                unifiModuleOn: Array.isArray(data.hub?.enabled) && data.hub.enabled.some((m) => m.id === 'unifi')
                    || (Array.isArray(lastHub?.enabled) && lastHub.enabled.some((m) => m.id === 'unifi')),
                speakersEnabled: data.unifi.speakers_enabled !== false,
                radio: data.unifi.radio || null,
            });
            renderUnifiAirplayStatus(data.unifi.airplay || null, data.unifi.radio || null);
        }
        if (Array.isArray(data.unifi?.devices) && data.unifi.devices.length) {
            renderUnifiHomePicker(data.unifi, { replace: !unifiPickerDirty });
        }
        if (Array.isArray(data.unifi?.stations) || data.unifi?.speakers_enabled !== false) {
            // Stations load with UniFi status; fall back to a silent refresh if missing.
            if (Array.isArray(data.unifi?.stations)) {
                renderUnifiStationsEditor(data.unifi.stations);
            } else {
                unifiApi(null, 12000).then((u) => {
                    if (Array.isArray(u?.stations)) renderUnifiStationsEditor(u.stations);
                }).catch(() => {});
            }
        }
        if (els.settingsVestaboardLive) {
            els.settingsVestaboardLive.value = data.hub?.vestaboard_live || 'yarbo';
        }
        applyCompanionSettingsVisibility();
        const pw = data.powerwall || {};
        document.querySelectorAll('input[name="powerwall-transport"]').forEach((radio) => {
            radio.checked = radio.value === (pw.transport || 'cloud');
        });
        applyPowerwallTransport();
        if (els.settingsPowerwallRegion) els.settingsPowerwallRegion.value = pw.region || 'eu';
        if (els.settingsPowerwallPublicUrl) els.settingsPowerwallPublicUrl.value = pw.public_panel_url || '';
        if (els.settingsPowerwallClientId) els.settingsPowerwallClientId.value = pw.client_id || '';
        if (els.settingsPowerwallClientSecret) els.settingsPowerwallClientSecret.value = '';
        if (els.settingsPowerwallRefresh) els.settingsPowerwallRefresh.value = '';
        if (els.settingsPowerwallSite) els.settingsPowerwallSite.value = pw.energy_site_id || '';
        if (els.settingsPowerwallHost) els.settingsPowerwallHost.value = pw.gateway_host || '';
        if (els.settingsPowerwallEmail) els.settingsPowerwallEmail.value = pw.gateway_email || '';
        if (els.settingsPowerwallPassword) els.settingsPowerwallPassword.value = '';
        powerwallPasswordSet = Boolean(pw.gateway_password_set);
        if (els.settingsPowerwallOauth) {
            if (pw.oauth_url) {
                els.settingsPowerwallOauth.href = pw.oauth_url;
                els.settingsPowerwallOauth.classList.remove('is-disabled');
            } else {
                els.settingsPowerwallOauth.href = '#';
            }
        }
        if (els.settingsLymowHost) els.settingsLymowHost.value = data.lymow?.host || '192.168.40.154';
        if (els.settingsLymowName) {
            const saved = data.lymow?.display_name || '';
            const discovered = data.lymow?.page_name || data.lymow?.device_name || '';
            els.settingsLymowName.value = saved || discovered;
            els.settingsLymowName.placeholder = discovered || 'e.g. Front lawn';
        }
        if (els.settingsLymowEmail) els.settingsLymowEmail.value = data.lymow?.email || '';
        if (els.settingsLymowPassword) els.settingsLymowPassword.value = '';
        if (els.settingsLymowRegion) els.settingsLymowRegion.value = data.lymow?.region || 'auto';
        applyVestaboardEnabled();
        if (els.settingsCloudStatus) {
            if (data.cloud_status) {
                els.settingsCloudStatus.textContent = formatCloudStatus(data.cloud_status);
            } else {
                els.settingsCloudStatus.textContent = 'Cloud bridge: checking…';
                loadCloudStatusHint();
            }
        }
        applyConnectionWarnings(data);
        if (!data.writable) {
            setSettingsError('config.php is not writable on the server.');
        }
    } catch (err) {
        setSettingsError(err.message || 'Could not load settings');
    }
}

function setPaperMonoResult(message, type) {
    if (!els.papermonoResult) return;
    if (!message) {
        els.papermonoResult.textContent = '';
        els.papermonoResult.className = 'settings-cloud-result hidden';
        return;
    }
    els.papermonoResult.textContent = message;
    els.papermonoResult.className = `settings-cloud-result ${type || ''}`.trim();
    els.papermonoResult.classList.remove('hidden');
    els.papermonoResult.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
}

function paperMonoSelectedKind() {
    const checked = document.querySelector('input[name="papermono-kind"]:checked');
    return checked?.value === 'papercolor' ? 'papercolor' : 'papermono';
}

function paperMonoLabel(kind = paperMonoSelectedKind()) {
    return kind === 'papercolor' ? 'Paper Colour' : 'PaperMono';
}

function paperMonoDefaultName(kind = paperMonoSelectedKind()) {
    return paperMonoLabel(kind);
}

function applyPaperMonoKindUi(dashboard) {
    const kind = paperMonoSelectedKind();
    const label = paperMonoLabel(kind);
    const fw = dashboard?.firmware?.[kind];
    const nameEl = els.papermonoName;
    if (nameEl) {
        const current = nameEl.value.trim();
        if (current === '' || current === 'PaperMono' || current === 'Paper Colour') {
            nameEl.value = paperMonoDefaultName(kind);
        }
    }
    document.getElementById('papermono-preview-grid')?.classList.toggle('hidden', kind === 'papercolor');
    document.getElementById('papercolor-preview-grid')?.classList.toggle('hidden', kind !== 'papercolor');
    document.getElementById('papermono-color-extra')?.classList.toggle('hidden', kind !== 'papercolor');
    document.querySelectorAll('.papermono-kind-card').forEach((card) => {
        const input = card.querySelector('input[name="papermono-kind"]');
        card.classList.toggle('is-active', input?.value === kind);
    });
    if (els.papermonoFlash) {
        els.papermonoFlash.textContent = kind === 'papercolor'
            ? 'Flash Paper Colour firmware & send Wi-Fi'
            : 'Flash PaperMono firmware & send Wi-Fi';
    }
    if (els.papermonoSetupKit) {
        els.papermonoSetupKit.textContent = kind === 'papercolor'
            ? 'Download Paper Colour USB setup kit'
            : 'Download PaperMono USB setup kit';
    }
    const kitHint = document.getElementById('papermono-kit-hint');
    if (kitHint) {
        const hold = kind === 'papercolor' ? 'about 3 seconds' : 'about 2 seconds';
        const docs = kind === 'papercolor'
            ? 'https://github.com/martyndix/yarbo-control-panel/blob/main/docs/papercolor.md#set-up-away-from-the-panel'
            : 'https://github.com/martyndix/yarbo-control-panel/blob/main/docs/papermono.md#set-up-away-from-the-panel';
        kitHint.innerHTML = `To prepare a ${label} away from this host: enter the <strong>site</strong> 2.4 GHz Wi-Fi and the panel URL the tablet will use (not localhost), then download the USB setup kit. Unzip on a Mac or Windows PC, plug the tablet in (hold power ${hold} for download mode), and run <code>python3 flash.py</code> (or <code>py flash.py</code>). If it flashes then loops <strong>No CFG_OK yet</strong>, leave USB in on the setup screen and run <code>python3 flash.py --wifi-only</code>. The script installs esptool in a local <code>.venv</code> — Homebrew <code>pip install</code> is blocked. The zip contains the Wi-Fi password and pairing token — keep it private. Mac and Windows steps: <a href="${docs}" target="_blank" rel="noopener">docs</a>.`;
    }
    if (els.papermonoBuild) {
        els.papermonoBuild.textContent = `Build ${label} firmware`;
    }
    if (els.papermonoFwStatus) {
        if (fw) {
            const auto = dashboard?.auto_build || {};
            let built = 'not built yet — building automatically';
            if (auto.running || auto.state === 'queued' || auto.state === 'running') {
                built = auto.message || 'building automatically in the background';
            } else if (fw.built && fw.needs_build) {
                built = 'built, but source is newer — building automatically';
            } else if (fw.built) {
                built = 'built on this host';
            } else if (auto.state === 'failed' && auto.error) {
                built = `build failed — ${auto.error}`;
            }
            els.papermonoFwStatus.textContent = `${label} firmware ${fw.version} (${built}).`;
        } else if (dashboard) {
            els.papermonoFwStatus.textContent = `Could not read ${label} firmware status.`;
        }
    }
    const hint = document.getElementById('papermono-flash-hint');
    if (hint) {
        const extra = kind === 'papercolor'
            ? ' Paper Colour is Spectra 6: A/B change pages, C locks. It is slow — do not expect 15-second redraws.'
            : ' The firmware keeps the SSD1677 healthy: full refresh every 10 partials, no redraw when nothing changed, 15s poll.';
        hint.innerHTML = `Leave this Settings page open. Missing or stale PaperMono / Paper Colour firmware builds automatically in the background after a panel update (or when this page loads). <strong>Build firmware</strong> still forces a rebuild now. <strong>Flash</strong> also builds first if needed, then sends Wi-Fi over USB. If the port list fails, click <strong>Install USB tools</strong>.${extra} Keep the tablet out of direct sun.`;
    }
    applyPaperPreviewModules();
}

function applyPaperPreviewModules() {
    const yarbo = Boolean(els.settingsModuleYarbo?.checked);
    const pw = Boolean(els.settingsModulePowerwall?.checked);
    const ly = Boolean(els.settingsModuleLymow?.checked);
    document.querySelectorAll('[data-preview-for]').forEach((fig) => {
        const kind = fig.getAttribute('data-preview-for');
        let show = true;
        if (kind === 'yarbo') show = yarbo;
        else if (kind === 'lymow') show = ly;
        else if (kind === 'powerwall') show = pw;
        fig.classList.toggle('hidden', !show);
    });
    refreshPaperLockPreview();
}

function fillPaperLockBoards() {
    const source = els.settingsVestaboardPreview?.innerHTML || '';
    document.querySelectorAll('[data-lock-board]').forEach((el) => {
        el.innerHTML = source;
    });
}

function lockPreviewName(kind) {
    const generic = paperMonoDefaultName(kind);
    const row = [...document.querySelectorAll('#papermono-devices .papermono-device-row')]
        .find((el) => (el.querySelector('[data-papermono-kind]')?.getAttribute('data-papermono-kind') || 'papermono') === kind);
    const paired = row?.querySelector('[data-papermono-name]')?.value.trim();
    if (paired) return paired;
    if (paperMonoSelectedKind() === kind) {
        const typed = els.papermonoName?.value.trim() || '';
        if (typed !== '' && typed !== 'PaperMono' && typed !== 'Paper Colour') {
            return typed;
        }
        if (typed) return typed;
    }
    return generic;
}

function refreshPaperLockPreview() {
    document.querySelectorAll('.paper-lock-mock--mono [data-lock-name]').forEach((el) => {
        el.textContent = lockPreviewName('papermono');
    });
    document.querySelectorAll('.paper-lock-mock--color [data-lock-name]').forEach((el) => {
        el.textContent = lockPreviewName('papercolor');
    });
    const lock = els.papermonoLockScreen?.value || 'logo';
    const vestaboardOn = Boolean(els.settingsVestaboardEnabled?.checked);
    const showLogo = lock === 'logo' || lock === 'both';
    const showBoard = vestaboardOn && (lock === 'vestaboard' || lock === 'both');
    document.querySelectorAll('.paper-lock-logo').forEach((el) => {
        el.classList.toggle('hidden', !showLogo);
    });
    document.querySelectorAll('[data-lock-board]').forEach((el) => {
        el.classList.toggle('hidden', !showBoard);
    });
    fillPaperLockBoards();
    const clock = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    document.querySelectorAll('.paper-lock-clock').forEach((el) => {
        el.textContent = clock;
    });
}

function setPaperLogoResult(message, type) {
    if (!els.papermonoLogoResult) return;
    if (!message) {
        els.papermonoLogoResult.textContent = '';
        els.papermonoLogoResult.className = 'settings-cloud-result hidden';
        return;
    }
    els.papermonoLogoResult.textContent = message;
    els.papermonoLogoResult.className = `settings-cloud-result ${type || ''}`.trim();
    els.papermonoLogoResult.classList.remove('hidden');
}

function applyPaperLogoPreview(url) {
    const href = url || '';
    document.querySelectorAll('.paper-logo-preview').forEach((el) => {
        if (el.tagName === 'IMG') {
            if (href) el.src = href;
            else el.removeAttribute('src');
            el.classList.toggle('is-empty', !href);
            return;
        }
        if (href) {
            el.setAttribute('href', href);
            el.setAttributeNS('http://www.w3.org/1999/xlink', 'href', href);
        } else {
            el.removeAttribute('href');
            el.removeAttributeNS('http://www.w3.org/1999/xlink', 'href');
        }
    });
    if (els.papermonoLogoThumb) {
        if (href) {
            els.papermonoLogoThumb.src = href;
            els.papermonoLogoThumb.classList.remove('hidden');
        } else {
            els.papermonoLogoThumb.removeAttribute('src');
            els.papermonoLogoThumb.classList.add('hidden');
        }
    }
}

async function uploadPaperLogo(file) {
    if (!file) return;
    setPaperLogoResult('Saving logo…');
    const body = new FormData();
    body.append('action', 'logo_upload');
    body.append('logo', file);
    try {
        const res = await fetch('/api/device.php', { method: 'POST', body });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not save the logo');
        applyPaperLogoPreview(data.logo_url || null);
        setPaperLogoResult(data.message || 'Logo saved.', 'success');
        showToast('Logo saved', 'success');
        if (els.papermonoLogo) els.papermonoLogo.value = '';
    } catch (err) {
        setPaperLogoResult(err.message || 'Could not save the logo', 'error');
    }
}

async function clearPaperLogo() {
    setPaperLogoResult('Removing logo…');
    try {
        const res = await fetch('/api/device.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'logo_clear' }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not remove the logo');
        applyPaperLogoPreview(null);
        setPaperLogoResult(data.message || 'Logo removed.', 'success');
        if (els.papermonoLogo) els.papermonoLogo.value = '';
    } catch (err) {
        setPaperLogoResult(err.message || 'Could not remove the logo', 'error');
    }
}

function paperRemoteProvider() {
    const checked = document.querySelector('input[name="papermono-remote-provider"]:checked');
    return checked?.value === 'custom' ? 'custom' : 'tailscale';
}

function setPaperRemoteResult(message, type) {
    if (!els.papermonoRemoteResult) return;
    if (!message) {
        els.papermonoRemoteResult.textContent = '';
        els.papermonoRemoteResult.className = 'settings-cloud-result hidden';
        return;
    }
    els.papermonoRemoteResult.textContent = message;
    els.papermonoRemoteResult.className = `settings-cloud-result ${type || ''}`.trim();
    els.papermonoRemoteResult.classList.remove('hidden');
}

function paperRemoteHttpUrl(value) {
    const url = String(value || '').trim();
    return /^https?:\/\//i.test(url) ? url : '';
}

function showPaperRemoteLink(wrapEl, linkEl, url) {
    if (!wrapEl || !linkEl) return;
    if (url) {
        linkEl.href = url;
        linkEl.textContent = url;
        wrapEl.classList.remove('hidden');
        return;
    }
    wrapEl.classList.add('hidden');
}

function openPaperRemoteUrl(url) {
    if (!url) return;
    try {
        window.open(url, '_blank', 'noopener');
    } catch (err) {
        // Popup blocked — the visible link stays on the page.
    }
}

function applyPaperRemoteUi(remote, opts = {}) {
    if (!remote || typeof remote !== 'object') return;
    const applyForm = opts.form !== false && !els.papermonoRemoteEnabled?.dataset.dirty;
    if (applyForm) {
        if (els.papermonoRemoteEnabled) {
            els.papermonoRemoteEnabled.checked = Boolean(remote.enabled);
        }
        const provider = remote.provider === 'custom' ? 'custom' : 'tailscale';
        document.querySelectorAll('input[name="papermono-remote-provider"]').forEach((input) => {
            input.checked = input.value === provider;
            input.closest('.papermono-kind-card')?.classList.toggle('is-active', input.checked);
        });
        if (els.papermonoRemoteUrl && remote.origin && !els.papermonoRemoteUrl.dataset.dirty) {
            els.papermonoRemoteUrl.value = remote.origin;
        } else if (els.papermonoRemoteUrl && !els.papermonoRemoteUrl.value && remote.origin) {
            els.papermonoRemoteUrl.value = remote.origin;
        }
    }
    const provider = paperRemoteProvider();
    const enabled = Boolean(els.papermonoRemoteEnabled?.checked);
    const origin = els.papermonoRemoteUrl?.value.trim() || remote.origin || '';
    const ts = remote.tailscale || {};
    const bits = [];
    if (!enabled) {
        bits.push('Remote access is off. Tablets only use the LAN Panel URL.');
    } else if (remote.tablet_url || remote.funnel_origin) {
        bits.push(`Tablets use Funnel ${remote.tablet_url || remote.funnel_origin} after the LAN URL (not a browser client-certificate subdomain).`);
    } else if (origin) {
        bits.push(`Tablets will try ${origin} after the LAN URL.`);
    } else {
        bits.push('Remote is on, but there is no Funnel HTTPS origin yet — Start Funnel.');
    }
    if (provider === 'tailscale') {
        if (!ts.installed) bits.push('Tailscale is not installed on this host.');
        else if (!ts.logged_in) bits.push('Tailscale is installed. Click Log in. A login link must appear above — if nothing opens, the Pi may already be logged in; skip to Funnel.');
        else if (ts.needs_funnel_acl) bits.push('Funnel is not a General access rule. Open Access controls → JSON editor (left sidebar), add nodeAttrs funnel, then Start Funnel.');
        else if (!ts.funnel_on) bits.push('Logged in. Funnel is still off. Open Access controls → JSON editor and add nodeAttrs funnel, then Start Funnel.');
        else bits.push('Funnel is on.');
        if (remote.gate_listening) bits.push('The tablet-only gate is listening.');
        else if (enabled) bits.push('The tablet-only gate is not listening yet — Save remote access, or restart the panel.');
    }
    if (ts.error) bits.push(ts.error);
    if (els.papermonoRemoteStatus) {
        els.papermonoRemoteStatus.textContent = bits.join(' ');
    }
    showPaperRemoteLink(els.papermonoRemoteAuthWrap, els.papermonoRemoteAuth, paperRemoteHttpUrl(ts.auth_url));
    showPaperRemoteLink(els.papermonoRemoteFunnelUrlWrap, els.papermonoRemoteFunnelUrl, paperRemoteHttpUrl(ts.funnel_enable_url));
    if (els.papermonoRemoteFunnelHelp) {
        const needFunnel = provider === 'tailscale' && Boolean(ts.installed)
            && (Boolean(ts.needs_funnel_acl) || (Boolean(ts.logged_in) && !ts.funnel_on));
        els.papermonoRemoteFunnelHelp.classList.toggle('is-needed', needFunnel);
    }
    const tailscaleOn = provider === 'tailscale';
    if (els.papermonoRemoteInstall) els.papermonoRemoteInstall.classList.toggle('hidden', !tailscaleOn);
    if (els.papermonoRemoteLogin) els.papermonoRemoteLogin.classList.toggle('hidden', !tailscaleOn);
    if (els.papermonoRemoteFunnel) els.papermonoRemoteFunnel.classList.toggle('hidden', !tailscaleOn);
}

async function savePaperRemote() {
    const enabled = Boolean(els.papermonoRemoteEnabled?.checked);
    const provider = paperRemoteProvider();
    const origin = els.papermonoRemoteUrl?.value.trim() ?? '';
    setPaperRemoteResult('Saving remote access…');
    try {
        const res = await fetch('/api/device.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'paper_remote', enabled, provider, origin }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not save remote access');
        if (els.papermonoRemoteUrl) delete els.papermonoRemoteUrl.dataset.dirty;
        if (els.papermonoRemoteEnabled) delete els.papermonoRemoteEnabled.dataset.dirty;
        applyPaperRemoteUi(data, { form: true });
        setPaperRemoteResult(data.message || (enabled
            ? 'Remote access saved. Update tablets over Wi-Fi so they learn the URL.'
            : 'Remote access is off. Tablets keep using the LAN URL.'), 'success');
        showToast('Remote access saved', 'success');
    } catch (err) {
        setPaperRemoteResult(err.message || 'Could not save remote access', 'error');
    }
}

async function runPaperRemoteStep(step, button) {
    if (button) button.disabled = true;
    const labels = {
        install: 'Installing Tailscale…',
        up: 'Starting Tailscale login…',
        'funnel-on': 'Starting Funnel…',
        status: 'Refreshing…',
    };
    setPaperRemoteResult(labels[step] || 'Working…');
    try {
        const res = await fetch('/api/device.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'paper_remote_step', step }),
        });
        const data = await parseJsonResponse(res);
        const stepOut = data.step && typeof data.step === 'object' ? data.step : {};
        const ts = Object.assign({}, data.tailscale || {}, {
            auth_url: paperRemoteHttpUrl((data.tailscale || {}).auth_url) || paperRemoteHttpUrl(stepOut.auth_url),
            funnel_enable_url: paperRemoteHttpUrl((data.tailscale || {}).funnel_enable_url)
                || paperRemoteHttpUrl(stepOut.funnel_enable_url),
            logged_in: Boolean((data.tailscale || {}).logged_in || stepOut.logged_in),
            funnel_on: Boolean((data.tailscale || {}).funnel_on || stepOut.funnel_on),
            needs_funnel_acl: Boolean((data.tailscale || {}).needs_funnel_acl || stepOut.needs_funnel_acl),
            installed: Boolean((data.tailscale || {}).installed || stepOut.installed),
            error: String((data.tailscale || {}).error || stepOut.error || data.error || ''),
        });
        data.tailscale = ts;
        applyPaperRemoteUi(data);
        const authUrl = paperRemoteHttpUrl(ts.auth_url);
        const funnelUrl = paperRemoteHttpUrl(ts.funnel_enable_url);
        if (step === 'up' && authUrl) openPaperRemoteUrl(authUrl);
        if (step === 'funnel-on' && funnelUrl && !ts.funnel_on) openPaperRemoteUrl(funnelUrl);
        const err = String(data.error || stepOut.error || ts.error || '').trim();
        const funnelHelp = 'Funnel did not start. On the Pi run: sudo ./scripts/paper_remote.sh funnel-on — that prints the real Tailscale error (often needs sudo). DNS MagicDNS, HTTPS Certificates, and Funnel if shown, must be on.';
        if (step === 'install') {
            setPaperRemoteResult(data.message || stepOut.message || 'Tailscale installed. Click Log in next. A login link must appear — if nothing opens, the Pi may already be logged in.', data.ok === false ? 'error' : 'success');
        } else if (step === 'up') {
            if (authUrl) {
                setPaperRemoteResult('A Tailscale login page should have opened. If nothing appeared, tap the login link above on your phone or computer, then click Log in again.', 'success');
            } else if (ts.logged_in) {
                setPaperRemoteResult(data.message || 'This Pi is already logged in. Funnel is a second switch. On Access controls, ignore General access rules — click JSON editor in the left sidebar and add nodeAttrs funnel, then click Start Funnel.', 'success');
            } else {
                setPaperRemoteResult(err || 'No login page appeared. On the Pi run sudo ./scripts/paper_remote.sh up, or skip to Funnel if this machine is already in the Tailscale admin console.', 'error');
            }
        } else if (step === 'funnel-on') {
            if (data.tablet_url || ts.funnel_on) {
                setPaperRemoteResult(`Funnel is on${data.tablet_url ? ` (${data.tablet_url})` : ''}. Save remote access, then update the tablets.`, 'success');
            } else {
                const hint = String(ts.sudo_hint || stepOut.sudo_hint || '').trim();
                setPaperRemoteResult((err || funnelHelp) + (hint && !(err || '').includes(hint) ? `\n${hint}` : ''), 'error');
            }
        } else if (!data.ok) {
            setPaperRemoteResult(err || funnelHelp, 'error');
        } else {
            setPaperRemoteResult(data.message || err || 'Continue the numbered Funnel steps below.', err ? 'error' : 'success');
        }
        if (els.papermonoRemoteUrl && data.origin) {
            els.papermonoRemoteUrl.value = data.origin;
            delete els.papermonoRemoteUrl.dataset.dirty;
        }
    } catch (err) {
        setPaperRemoteResult(err.message || 'Tailscale step failed. See the Funnel steps below — Funnel is not a General access rule. Use JSON editor → nodeAttrs.', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

function paperMonoFormPayload() {
    const kind = paperMonoSelectedKind();
    return {
        kind,
        port: els.papermonoPort?.value.trim() ?? '',
        wifi_ssid: els.papermonoSsid?.value.trim() ?? '',
        wifi_password: els.papermonoWifiPassword?.value ?? '',
        panel_url: els.papermonoPanelUrl?.value.trim() ?? '',
        name: els.papermonoName?.value.trim() || paperMonoDefaultName(kind),
    };
}

function paperLastSeenText(device) {
    const stamp = device.last_seen_label || device.last_seen_at;
    if (!stamp || stamp === 'Never seen') return 'Never seen';
    return `Last seen ${String(stamp)}`;
}

function paperPresenceHtml(device) {
    const label = device.presence_label
        || (device.online ? 'Online — home network' : 'Offline — not seen recently');
    const cls = [
        'papermono-presence',
        device.online ? 'is-online' : 'is-offline',
        device.remote ? 'is-remote' : '',
    ].filter(Boolean).join(' ');
    return `<span class="${cls}">${escapeHtml(label)}</span>`;
}

function paperOtaUpdateButton(device) {
    const id = escapeHtml(device.id || '');
    if (device.ota_pending) {
        return `<button type="button" class="btn btn-compact" disabled title="Keep the tablet on Wi-Fi. It only tries once per boot — reboot it if this sits here.">Updating…</button>`
            + `<button type="button" class="btn btn-secondary btn-compact" data-papermono-ota-cancel="${id}" title="Stop waiting and restore HOUSE / Vestaboard on the next poll">Cancel</button>`;
    }
    const latest = String(device.firmware_latest || '');
    const reported = String(device.fw_reported || '');
    const outdated = latest !== '' && reported !== latest;
    if (!outdated) {
        return '';
    }
    if (!device.online) {
        return `<button type="button" class="btn btn-secondary btn-compact" disabled title="Tablet not seen recently">Update</button>`;
    }
    if (device.ota_charge_ok === false) {
        const pct = device.battery_level != null ? `${Number(device.battery_level)}%` : 'low';
        return `<button type="button" class="btn btn-secondary btn-compact" disabled title="At ${escapeHtml(pct)}. Charge to 50% or plug in USB">Update</button>`;
    }
    const title = device.ota_available
        ? 'Push firmware over Wi-Fi'
        : 'Build firmware on the E-paper page first, then press Update';
    return `<button type="button" class="btn btn-compact" data-papermono-ota="${id}" title="${escapeHtml(title)}">Update</button>`;
}

function bindPaperOtaButtons(root) {
    if (!root) return;
    root.querySelectorAll('[data-papermono-ota]').forEach((button) => {
        button.addEventListener('click', () => queuePaperOta(button.dataset.papermonoOta, button));
    });
    root.querySelectorAll('[data-papermono-ota-cancel]').forEach((button) => {
        button.addEventListener('click', () => cancelPaperOta(button.dataset.papermonoOtaCancel, button));
    });
}

function renderPaperOtaPanel(devices) {
    if (!els.settingsPaperOtaList) return;
    if (!Array.isArray(devices) || devices.length === 0) {
        els.settingsPaperOtaList.innerHTML = '<p class="hint">No paired tablets yet. Flash over USB once, then updates can go over Wi-Fi.</p>';
        if (els.settingsPaperOtaAll) els.settingsPaperOtaAll.disabled = true;
        return;
    }
    const ready = devices.filter((d) => d.ota_available && d.online && !d.ota_pending && d.ota_charge_ok !== false);
    els.settingsPaperOtaList.innerHTML = devices.map((device) => {
        const last = paperLastSeenText(device);
        const reported = device.fw_reported ? escapeHtml(String(device.fw_reported)) : 'unknown';
        const latest = escapeHtml(String(device.firmware_latest || ''));
        return `<div class="papermono-device-row">
            <div class="papermono-device-meta">
                <p class="papermono-device-ota-name">${escapeHtml(device.name || device.kind_label || 'Tablet')}</p>
                <p class="hint">${escapeHtml(device.kind_label || '')} · ${paperPresenceHtml(device)} · fw ${reported} → ${latest} · ${escapeHtml(last)}</p>
            </div>
            <div class="papermono-device-actions">${paperOtaUpdateButton(device)}</div>
        </div>`;
    }).join('');
    bindPaperOtaButtons(els.settingsPaperOtaList);
    if (els.settingsPaperOtaAll) {
        els.settingsPaperOtaAll.disabled = ready.length === 0;
    }
}

function paperBatteryHtml(device) {
    const has = device.battery_level != null || device.battery_updated_at;
    if (!has) {
        return '<span class="papermono-battery papermono-battery--unknown">Battery —</span>';
    }
    const pct = device.battery_level != null ? `${Number(device.battery_level)}%` : '—';
    const charging = Boolean(device.is_charging);
    const cls = charging ? 'papermono-battery is-charging' : 'papermono-battery';
    const charge = charging ? ' · Charging' : '';
    return `<span class="${cls}" title="Tablet battery">${charging ? '⚡ ' : ''}${escapeHtml(pct)}${charge}</span>`;
}

function renderPaperMonoDevices(devices) {
    if (!els.papermonoDevices) return;
    if (!Array.isArray(devices) || devices.length === 0) {
        els.papermonoDevices.innerHTML = '<p class="hint">None yet. Flash a tablet over USB, or download a USB setup kit.</p>';
        renderPaperOtaPanel(devices);
        return;
    }
    els.papermonoDevices.innerHTML = devices.map((device) => {
        const last = paperLastSeenText(device);
        const kindLabel = device.kind_label ? `${escapeHtml(String(device.kind_label))} · ` : '';
        const fw = device.fw_reported ? ` · fw ${escapeHtml(String(device.fw_reported))}` : '';
        const otaWait = device.ota_pending && device.fw_reported && device.firmware_latest
            && String(device.fw_reported) !== String(device.firmware_latest)
            ? `<p class="hint">Waiting for ${escapeHtml(String(device.name || 'the tablet'))} to install ${escapeHtml(String(device.firmware_latest))}. If it keeps polling on ${escapeHtml(String(device.fw_reported))}, reboot once and try again — or tap <strong>Cancel</strong> to restore HOUSE / Vestaboard (that build only tries an update once per boot).</p>`
            : '';
        const revokeLabel = device.name || device.kind_label || 'companion';
        const id = escapeHtml(device.id);
        const name = escapeHtml(device.name || 'PaperMono');
        return `<div class="papermono-device-row" data-papermono-row="${id}">
            <div class="papermono-device-meta">
                <p class="papermono-device-ota-name">${name}</p>
                <p class="hint">${kindLabel}${paperPresenceHtml(device)} · ${paperBatteryHtml(device)} · ${escapeHtml(last)}${fw}</p>
                ${otaWait}
                <div class="papermono-device-tools hidden">
                    <label class="settings-field papermono-device-name-field">
                        <span class="label">Tablet name</span>
                        <input type="text" maxlength="40" value="${name}" data-papermono-name="${id}" data-papermono-kind="${escapeHtml(device.kind || 'papermono')}">
                    </label>
                    <div class="papermono-device-tool-actions">
                        <button type="button" class="btn btn-secondary btn-compact" data-papermono-rename="${id}">Save name</button>
                        <button type="button" class="btn btn-secondary btn-compact" data-papermono-revoke="${id}" data-papermono-revoke-label="${escapeHtml(String(revokeLabel))}">Revoke</button>
                    </div>
                </div>
            </div>
            <div class="papermono-device-actions">
                ${paperOtaUpdateButton(device)}
                <button type="button" class="home-manage-toggle" data-papermono-gear="${id}" aria-pressed="false" aria-label="Rename or revoke ${name}" title="Rename or revoke">⚙️</button>
            </div>
        </div>`;
    }).join('');
    els.papermonoDevices.querySelectorAll('[data-papermono-gear]').forEach((button) => {
        button.addEventListener('click', () => {
            const row = button.closest('[data-papermono-row]');
            const tools = row?.querySelector('.papermono-device-tools');
            if (!tools) return;
            const open = tools.classList.toggle('hidden') === false;
            button.setAttribute('aria-pressed', open ? 'true' : 'false');
            if (open) {
                row?.querySelector('[data-papermono-name]')?.focus();
            }
        });
    });
    els.papermonoDevices.querySelectorAll('[data-papermono-revoke]').forEach((button) => {
        button.addEventListener('click', () => revokePaperMono(button.dataset.papermonoRevoke, button));
    });
    els.papermonoDevices.querySelectorAll('[data-papermono-rename]').forEach((button) => {
        button.addEventListener('click', () => renamePaperMono(button.dataset.papermonoRename, button));
    });
    els.papermonoDevices.querySelectorAll('[data-papermono-name]').forEach((input) => {
        input.addEventListener('input', () => refreshPaperLockPreview());
    });
    bindPaperOtaButtons(els.papermonoDevices);
    refreshPaperLockPreview();
    renderPaperOtaPanel(devices);
}

async function cancelPaperOta(id, button) {
    if (!id) return;
    if (!window.confirm('Cancel this update? The tablet keeps its current firmware. HOUSE and Vestaboard come back on the next poll.')) {
        return;
    }
    if (button) button.disabled = true;
    try {
        const res = await fetch('/api/device.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'ota_cancel', id }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not cancel the update');
        showToast(data.message || 'Update cancelled', 'success');
        loadPaperMonoDashboard();
    } catch (err) {
        showToast(err.message || 'Could not cancel the update', 'error');
        if (button) button.disabled = false;
    }
}

async function queuePaperOta(id, button) {
    const all = id === '*';
    const label = all ? 'all online tablets' : 'this tablet';
    if (!window.confirm(`Push firmware to ${label}? The tablet stays on Wi-Fi, shows UPDATING, then reboots. PaperMono beeps and lights green.`)) {
        return;
    }
    if (button) button.disabled = true;
    if (els.settingsPaperOtaResult) {
        els.settingsPaperOtaResult.textContent = 'Queuing update…';
        els.settingsPaperOtaResult.className = 'settings-cloud-result';
        els.settingsPaperOtaResult.classList.remove('hidden');
    }
    try {
        const res = await fetch('/api/device.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'ota', id: id || '*' }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not queue the update');
        showToast(data.message || 'Update queued', 'success');
        if (els.settingsPaperOtaResult) {
            els.settingsPaperOtaResult.textContent = data.message || 'Update queued.';
            els.settingsPaperOtaResult.className = 'settings-cloud-result success';
        }
        loadPaperMonoDashboard();
    } catch (err) {
        showToast(err.message || 'Could not queue the update', 'error');
        if (els.settingsPaperOtaResult) {
            els.settingsPaperOtaResult.textContent = err.message || 'Could not queue the update';
            els.settingsPaperOtaResult.className = 'settings-cloud-result error';
        }
        if (button) button.disabled = false;
    }
}

let paperMailState = {
    webId: 'web',
    name: 'Desktop',
    peers: [],
    messages: [],
    unread: 0,
    selectedId: '',
    chars: 180,
};

function applyPaperWebClientName(client) {
    const name = String(client?.name || 'Desktop');
    paperMailState.name = name;
    paperMailState.webId = String(client?.id || 'web');
    const dash = document.getElementById('paper-mail-name');
    const settings = document.getElementById('papermono-web-name');
    if (dash && document.activeElement !== dash) dash.value = name;
    if (settings && document.activeElement !== settings) settings.value = name;
}

async function savePaperWebClientName(raw) {
    const name = String(raw || '').trim();
    if (name === '') {
        throw new Error('Give the desktop client a name');
    }
    const id = paperMailState.webId || 'web';
    const res = await fetch('/api/device.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'rename', id, name }),
    });
    const data = await parseJsonResponse(res);
    if (!data.ok) throw new Error(data.error || 'Could not save the desktop name');
    applyPaperWebClientName(data.device);
    return data.device;
}

function paperMailPeerOptions(peers, selected) {
    const rows = Array.isArray(peers) ? peers : [];
    const opts = ['<option value="*">ALL</option>'];
    rows.forEach((peer) => {
        const id = String(peer.id || '');
        if (!id) return;
        const name = escapeHtml(peer.name || peer.kind_label || 'Tablet');
        const sel = selected === id ? ' selected' : '';
        opts.push(`<option value="${escapeHtml(id)}"${sel}>${name}</option>`);
    });
    return opts.join('');
}

function renderPaperMailInbox(messages) {
    const box = document.getElementById('paper-mail-inbox');
    if (!box) return;
    const rows = Array.isArray(messages) ? messages : [];
    if (rows.length === 0) {
        box.innerHTML = '<p class="hint">No messages yet.</p>';
        return;
    }
    box.innerHTML = rows.map((msg) => {
        const id = String(msg.id || '');
        const mine = Boolean(msg.mine);
        const unread = Boolean(msg.unread);
        const open = paperMailState.selectedId === id;
        const who = mine
            ? (msg.to === '*' ? 'To ALL' : `To ${msg.to_name || 'tablet'}`)
            : (msg.from_name || 'tablet');
        const preview = String(msg.text || '');
        const meta = mine ? (msg.read_label || 'Sent') : String(msg.at_local || '');
        return `<button type="button" class="paper-mail-row${unread ? ' is-unread' : ''}${open ? ' is-open' : ''}${mine ? ' is-mine' : ''}" data-mail-id="${escapeHtml(id)}">
            <span class="paper-mail-row-top">
                <strong>${escapeHtml(who)}</strong>
                <span class="paper-mail-row-meta">${escapeHtml(meta)}</span>
            </span>
            <span class="paper-mail-row-text">${escapeHtml(preview)}</span>
        </button>`;
    }).join('');
}

function renderPaperMail(data) {
    if (!data || typeof data !== 'object') return;
    applyPaperWebClientName(data.web_client);
    paperMailState.peers = Array.isArray(data.peers) ? data.peers : [];
    paperMailState.messages = Array.isArray(data.messages) ? data.messages : [];
    paperMailState.unread = Number(data.unread || 0);
    paperMailState.chars = Number(data.message_chars || 180);
    const hasTablets = data.has_tablets !== undefined
        ? Boolean(data.has_tablets)
        : paperMailState.peers.length > 0;
    setMailCompanionVisible(hasTablets);
    setMailUnreadBadge(paperMailState.unread);
    if (hasTablets && mailHashOpen() && !mailPageOpen) {
        openMailPage({ updateHash: false });
    }
    const toEl = document.getElementById('paper-mail-to');
    if (toEl && document.activeElement !== toEl) {
        const current = toEl.value || '*';
        toEl.innerHTML = paperMailPeerOptions(paperMailState.peers, current);
        if (![...toEl.options].some((opt) => opt.value === current)) {
            toEl.value = '*';
        }
    }
    const textEl = document.getElementById('paper-mail-text');
    if (textEl) {
        textEl.maxLength = paperMailState.chars;
        updatePaperMailCount();
    }
    renderPaperMailInbox(paperMailState.messages);
}

function updatePaperMailCount() {
    const textEl = document.getElementById('paper-mail-text');
    const countEl = document.getElementById('paper-mail-count');
    if (!textEl || !countEl) return;
    countEl.textContent = `${textEl.value.length}/${paperMailState.chars}`;
}

async function fetchPaperMail() {
    try {
        const res = await fetch('/api/device.php?action=mail', { cache: 'no-store' });
        const data = await parseJsonResponse(res);
        if (!data.ok) return;
        renderPaperMail(data);
    } catch {
        // Mail is optional; keep the last inbox on a poll miss.
    }
}

async function sendPaperMail(event) {
    event.preventDefault();
    const textEl = document.getElementById('paper-mail-text');
    const toEl = document.getElementById('paper-mail-to');
    const sendBtn = document.getElementById('paper-mail-send');
    const text = textEl?.value.trim() || '';
    if (text === '') {
        showToast('Write a note first', 'error');
        return;
    }
    if (sendBtn) sendBtn.disabled = true;
    try {
        const res = await fetch('/api/device.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'paper_message',
                to: toEl?.value || '*',
                text,
            }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not send');
        if (textEl) textEl.value = '';
        updatePaperMailCount();
        showToast('Sent', 'success');
        await fetchPaperMail();
    } catch (err) {
        showToast(err.message || 'Could not send', 'error');
    } finally {
        if (sendBtn) sendBtn.disabled = false;
    }
}

async function openPaperMailRow(id) {
    const msg = paperMailState.messages.find((row) => row.id === id);
    if (!msg) return;
    paperMailState.selectedId = paperMailState.selectedId === id ? '' : id;
    renderPaperMailInbox(paperMailState.messages);
    if (msg.unread) {
        try {
            await fetch('/api/device.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'paper_read', id }),
            });
            await fetchPaperMail();
        } catch {
            // keep local open state
        }
    }
    if (!msg.mine) {
        const toEl = document.getElementById('paper-mail-to');
        if (toEl && msg.from && [...toEl.options].some((opt) => opt.value === msg.from)) {
            toEl.value = msg.from;
        }
    }
}

function initPaperMail() {
    document.getElementById('paper-mail-compose')?.addEventListener('submit', sendPaperMail);
    document.getElementById('paper-mail-text')?.addEventListener('input', updatePaperMailCount);
    document.getElementById('paper-mail-inbox')?.addEventListener('click', (event) => {
        const row = event.target.closest?.('[data-mail-id]');
        if (!row) return;
        openPaperMailRow(row.getAttribute('data-mail-id') || '');
    });
    document.getElementById('paper-mail-name-save')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        button.disabled = true;
        try {
            await savePaperWebClientName(document.getElementById('paper-mail-name')?.value);
            showToast('Desktop name saved', 'success');
            await fetchPaperMail();
        } catch (err) {
            showToast(err.message || 'Could not save the name', 'error');
        } finally {
            button.disabled = false;
        }
    });
    fetchPaperMail();
    setInterval(fetchPaperMail, POLL_INTERVAL_MS);
}

let paperMonoDashboardCache = null;
let paperPowerTimer = 0;

function ensurePaperPowerPoll() {
    if (paperPowerTimer) return;
    paperPowerTimer = window.setInterval(() => {
        if (!settingsModalOpen) return;
        const pane = document.querySelector('[data-settings-pane="papermono"]');
        if (pane?.classList.contains('is-active')) {
            loadPaperMonoDashboard({ applyRemoteForm: false });
        }
    }, 15000);
}

function paperIpv4IsPrivate(host) {
    const m = String(host || '').match(/^(\d+)\.(\d+)\.(\d+)\.(\d+)$/);
    if (!m) return false;
    const a = Number(m[1]);
    const b = Number(m[2]);
    if (a === 10) return true;
    if (a === 192 && b === 168) return true;
    if (a === 172 && b >= 16 && b <= 31) return true;
    return false;
}

function paperPanelUrlLooksLan(url) {
    try {
        const hostname = new URL(url).hostname.toLowerCase();
        if (!hostname || hostname === 'localhost' || hostname === '127.0.0.1' || hostname === '::1') {
            return false;
        }
        if (paperIpv4IsPrivate(hostname)) return true;
        return hostname.endsWith('.local')
            || hostname.endsWith('.lan')
            || hostname.endsWith('.home.arpa')
            || hostname.endsWith('.internal');
    } catch {
        return false;
    }
}

function paperCompanionPanelUrlDefault(suggested) {
    // Prefer the Pi LAN IP from the server. Never copy a public browser hostname
    // (cert-gated subdomain) into the tablet Panel URL field.
    const fromServer = String(suggested || '').trim();
    if (fromServer && paperPanelUrlLooksLan(fromServer)) {
        return fromServer;
    }
    const host = location.hostname;
    if (paperIpv4IsPrivate(host)) {
        const port = (location.protocol === 'https:' || location.port === '8443') ? '8080' : (location.port || '8080');
        return `http://${host}:${port}`;
    }
    return fromServer || 'http://192.168.1.50:8080';
}

async function ensurePaperFirmwareAutoBuild(dashboard) {
    const needed = Boolean(
        dashboard?.auto_build?.needed
        || dashboard?.firmware?.papermono?.needs_build
        || dashboard?.firmware?.papercolor?.needs_build
    );
    if (!needed || dashboard?.auto_build?.running) {
        return dashboard;
    }
    try {
        const res = await fetch('/api/device.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'ensure_firmware_build' }),
        });
        const data = await parseJsonResponse(res);
        return data?.ok ? data : dashboard;
    } catch (_err) {
        return dashboard;
    }
}

async function loadPaperMonoDashboard(opts = {}) {
    try {
        const res = await fetch('/api/device.php?action=dashboard');
        let data = await parseJsonResponse(res);
        data = await ensurePaperFirmwareAutoBuild(data) || data;
        paperMonoDashboardCache = data;
        const suggested = data.suggested_panel_url
            || data.paper_remote?.suggested_panel_url
            || '';
        if (els.papermonoPanelUrl) {
            const current = els.papermonoPanelUrl.value.trim();
            if (!current || !paperPanelUrlLooksLan(current)) {
                els.papermonoPanelUrl.value = paperCompanionPanelUrlDefault(suggested);
            }
            updatePaperPanelUrlHint(suggested || els.papermonoPanelUrl.value);
        }
        applyPaperMonoKindUi(data);
        applyPaperLogoPreview(data.logo_url || null);
        applyPaperMonoPrefs(data.prefs);
        applyPaperWebClientName(data.web_client);
        applyPaperRemoteUi(data.paper_remote, { form: opts.applyRemoteForm !== false });
        renderPaperMonoDevices(data.devices);
        setMailCompanionVisible(Array.isArray(data.devices) && data.devices.length > 0);
        ensurePaperPowerPoll();
    } catch (err) {
        if (els.papermonoFwStatus) {
            els.papermonoFwStatus.textContent = err.message || 'Could not load e-paper companion status.';
        }
    }
    refreshPaperMonoPorts();
}

async function refreshPaperMonoPorts() {
    if (!els.papermonoPort) return { ok: false, count: 0 };
    const previous = els.papermonoPort.value;
    const label = paperMonoLabel();
    try {
        const res = await fetch('/api/device.php?action=ports');
        const data = await parseJsonResponse(res);
        const ports = Array.isArray(data.ports) ? data.ports : [];
        if (!data.ok) {
            els.papermonoPort.innerHTML = '<option value="">Could not list USB ports</option>';
            const missing = data.needs_usb_tools
                ? `${data.error || 'USB serial tools are missing.'} Click Install USB tools.`
                : (data.error || 'Could not list USB ports');
            setPaperMonoResult(missing, 'error');
            return { ok: false, count: 0 };
        }
        if (els.papermonoResult?.classList.contains('error')) {
            setPaperMonoResult('');
        }
        if (ports.length === 0) {
            els.papermonoPort.innerHTML = `<option value="">No USB serial ports found — plug in the ${label} and refresh</option>`;
            return { ok: true, count: 0 };
        }
        els.papermonoPort.innerHTML = ports.map((port) => {
            const device = port.device || '';
            const portLabel = port.label || device;
            return `<option value="${escapeHtml(device)}">${escapeHtml(portLabel)}</option>`;
        }).join('');
        if (previous && ports.some((port) => port.device === previous)) {
            els.papermonoPort.value = previous;
        }
        return { ok: true, count: ports.length };
    } catch (err) {
        els.papermonoPort.innerHTML = '<option value="">Could not list USB ports</option>';
        setPaperMonoResult(err.message || 'Could not list USB ports', 'error');
        return { ok: false, count: 0 };
    }
}

async function installPaperMonoUsbTools(button) {
    if (button) button.disabled = true;
    if (els.papermonoPortsRefresh) els.papermonoPortsRefresh.disabled = true;
    const label = paperMonoLabel();
    setPaperMonoResult('Installing pyserial and esptool into this panel’s Python environment. This can take a minute…');
    try {
        const res = await fetch('/api/device.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'install_usb_tools' }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) {
            const extra = typeof data.log === 'string' && data.log.trim() !== ''
                ? `\n${data.log.trim().slice(-400)}`
                : '';
            throw new Error((data.error || 'Could not install USB tools') + extra);
        }
        setPaperMonoResult('Installed pyserial and esptool. Refreshing USB ports…', 'success');
        showToast('USB tools installed', 'success');
        const listed = await refreshPaperMonoPorts();
        if (els.papermonoResult && !els.papermonoResult.classList.contains('error')) {
            setPaperMonoResult(
                listed?.count
                    ? 'Installed pyserial and esptool. USB ports are ready.'
                    : `Installed pyserial and esptool. Plug the ${label} in over USB, then click Refresh USB ports.`,
                'success',
            );
        }
    } catch (err) {
        setPaperMonoResult(err.message || 'Could not install USB tools', 'error');
    } finally {
        if (button) button.disabled = false;
        if (els.papermonoPortsRefresh) els.papermonoPortsRefresh.disabled = false;
    }
}

async function buildPaperMonoFirmware(button) {
    const kind = paperMonoSelectedKind();
    const label = paperMonoLabel(kind);
    setPaperMonoUsbBusy(true);
    setPaperMonoResult(`Building ${label} firmware on this host. First time can take several minutes (PlatformIO and the ESP32 toolchain)…`);
    try {
        const res = await fetch('/api/device.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'build_firmware', kind }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) {
            const extra = typeof data.log === 'string' && data.log.trim() !== ''
                ? `\n${data.log.trim().slice(-600)}`
                : '';
            throw new Error((data.error || 'Could not build firmware') + extra);
        }
        paperMonoDashboardCache = data;
        applyPaperMonoKindUi(data);
        setPaperMonoResult(data.message || `${label} firmware is built.`, 'success');
        showToast(`${label} firmware built`, 'success');
    } catch (err) {
        setPaperMonoResult(err.message || 'Could not build firmware', 'error');
    } finally {
        setPaperMonoUsbBusy(false);
    }
}

async function runPaperMonoUsb(action, button) {
    const payload = paperMonoFormPayload();
    const label = paperMonoLabel(payload.kind);
    if (!payload.port) {
        setPaperMonoResult(`Select the USB serial port for the ${label}.`, 'error');
        return;
    }
    if (!payload.wifi_ssid) {
        setPaperMonoResult(`Wi-Fi name (SSID) is required. ${label} is 2.4 GHz only.`, 'error');
        return;
    }
    if (!payload.panel_url) {
        setPaperMonoResult(`Panel URL is required so the ${label} can reach this server.`, 'error');
        return;
    }
    setPaperMonoUsbBusy(true);
    setPaperMonoResult(
        action === 'flash'
            ? `Building if needed, then flashing ${label} over USB and sending Wi-Fi. Leave this page open…`
            : 'Sending Wi-Fi and panel URL over USB…',
    );
    try {
        const res = await fetch('/api/device.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action, ...payload }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) {
            const extra = typeof data.log === 'string' && data.log.trim() !== ''
                ? `\n${data.log.trim().slice(-600)}`
                : '';
            throw new Error((data.error || 'USB step failed') + extra);
        }
        const tokenHint = data.device?.token
            ? `\nPaired as ${data.device.name || label}. Keep that cable in until the setup screen clears.`
            : '';
        const builtHint = action === 'flash' && data.built
            ? ' Firmware was built first, then flashed.'
            : '';
        setPaperMonoResult(
            action === 'flash'
                ? `${label} firmware flashed and Wi-Fi sent.${builtHint}${tokenHint}`
                : `Wi-Fi sent.${tokenHint}`,
            'success',
        );
        showToast(action === 'flash' ? `${label} flashed` : `${label} Wi-Fi sent`, 'success');
        loadPaperMonoDashboard();
    } catch (err) {
        setPaperMonoResult(err.message || 'USB step failed', 'error');
    } finally {
        setPaperMonoUsbBusy(false);
    }
}

function setPaperMonoUsbBusy(busy) {
    [els.papermonoFlash, els.papermonoConfig, els.papermonoSetupKit, els.papermonoBuild].forEach((el) => {
        if (el) el.disabled = busy;
    });
}

function paperPanelUrlLooksLocal(url) {
    try {
        const hostname = new URL(url).hostname.toLowerCase();
        return hostname === 'localhost' || hostname === '127.0.0.1' || hostname === '::1';
    } catch {
        return /^(https?:\/\/)?(localhost|127\.0\.0\.1)\b/i.test(String(url || ''));
    }
}

function updatePaperPanelUrlHint(suggested) {
    const hint = document.getElementById('papermono-panel-url-hint');
    const value = (els.papermonoPanelUrl?.value || '').trim();
    const lan = suggested || paperCompanionPanelUrlDefault() || 'http://192.168.1.50:8080';
    if (!hint) return;
    if (value && !paperPanelUrlLooksLocal(value) && !paperPanelUrlLooksLan(value)) {
        hint.innerHTML = `This looks like a public hostname — it will not help tablets on travel Wi‑Fi, and PaperMono cannot use a client-certificate site. Change it to the Pi LAN address (for example <code>${escapeHtml(lan)}</code>). Remote access is Tailscale Funnel below.`;
        hint.classList.add('is-warning');
        return;
    }
    hint.innerHTML = `Use the Pi’s home Wi‑Fi IP, for example <code>${escapeHtml(lan)}</code>. A public hostname (even on port 8080) is for browsers only and will not help tablets on travel Wi‑Fi — and if that hostname needs a client certificate, PaperMono cannot use it.`;
    hint.classList.remove('is-warning');
}

async function downloadPaperSetupKit() {
    const payload = paperMonoFormPayload();
    const label = paperMonoLabel(payload.kind);
    if (!payload.wifi_ssid) {
        setPaperMonoResult(`Wi-Fi name (SSID) is required. ${label} is 2.4 GHz only.`, 'error');
        return;
    }
    if (!payload.panel_url) {
        setPaperMonoResult(`Panel URL is required so the ${label} can reach this server at the site.`, 'error');
        return;
    }
    if (paperPanelUrlLooksLocal(payload.panel_url)) {
        setPaperMonoResult('Use the URL the tablet will use at the site (not localhost).', 'error');
        return;
    }
    if (!paperPanelUrlLooksLan(payload.panel_url)) {
        setPaperMonoResult(
            `Panel URL must be this Pi on the home LAN (for example ${paperCompanionPanelUrlDefault()}), not a public subdomain. Travel Wi‑Fi uses Tailscale Funnel under Remote access.`,
            'error'
        );
        return;
    }
    setPaperMonoUsbBusy(true);
    setPaperMonoResult(`Building if needed, then packing a ${label} USB setup kit. Leave this page open…`);
    try {
        const res = await fetch('/api/device.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'setup_kit', ...payload }),
        });
        const type = (res.headers.get('content-type') || '').toLowerCase();
        const isZip = type.includes('application/zip')
            || type.includes('application/x-zip')
            || res.headers.get('x-papermono-kit') === '1';
        if (!isZip) {
            const data = await parseJsonResponse(res);
            const extra = typeof data.log === 'string' && data.log.trim() !== ''
                ? `\n${data.log.trim().slice(-600)}`
                : '';
            throw new Error((data.error || 'Could not download the setup kit') + extra);
        }
        const blob = await res.blob();
        if (!blob || blob.size < 1024) {
            throw new Error('Setup kit download was empty.');
        }
        const disposition = res.headers.get('content-disposition') || '';
        const match = disposition.match(/filename="?([^";]+)"?/i);
        const filename = (match?.[1] || `${payload.kind}-setup.zip`).trim();
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
        setPaperMonoResult(
            `${label} USB setup kit downloaded (${filename}). It is already listed as paired; it comes online after you flash it on a laptop and it joins the site Wi-Fi. If you never flash it, revoke it from the list.`,
            'success',
        );
        showToast(`${label} setup kit downloaded`, 'success');
        loadPaperMonoDashboard();
    } catch (err) {
        setPaperMonoResult(err.message || 'Could not download the setup kit', 'error');
    } finally {
        setPaperMonoUsbBusy(false);
    }
}

function applyVestaboardViewerGate() {
    const on = Boolean(els.settingsVestaboardEnabled?.checked);
    const box = els.papermonoVestaboardViewer;
    if (box) {
        box.disabled = !on;
        if (!on) {
            box.title = 'Enable Vestaboard Note to use viewer only';
        } else {
            box.removeAttribute('title');
        }
    }
    document.getElementById('papermono-vestaboard-viewer-row')?.classList.toggle('is-disabled', !on);
}

function applyPaperMonoPrefs(prefs) {
    if (!prefs || typeof prefs !== 'object') return;
    if (els.papermonoLockScreen) els.papermonoLockScreen.value = prefs.lock_screen || 'both';
    if (els.papermonoVestaboardViewer) {
        els.papermonoVestaboardViewer.checked = prefs.vestaboard_viewer === true;
    }
    applyVestaboardViewerGate();
    applyPaperMenuLabels(prefs.menu_labels);
    applyPaperMenuVisible(prefs.menu_visible);
    applyPaperMenuOrder(prefs.menu_order);
    applyPaperMonoTimezone(prefs.timezone || '');
    if (els.papermonoLockAfter) els.papermonoLockAfter.value = String(prefs.lock_after_s ?? 60);
    if (els.papermonoLightOff) els.papermonoLightOff.value = String(prefs.light_off_s ?? 15);
    if (els.papermonoBrightness) els.papermonoBrightness.value = String(prefs.brightness ?? 80);
    if (els.papermonoAlertMessage) els.papermonoAlertMessage.checked = prefs.alert_message !== false;
    if (els.papermonoAlertMessageColor) {
        els.papermonoAlertMessageColor.value = prefs.alert_message_color || 'cyan';
    }
    if (els.papermonoAlertMessageFlash) {
        els.papermonoAlertMessageFlash.checked = prefs.alert_message_flash === true;
    }
    if (els.papermonoAlertYarbo) els.papermonoAlertYarbo.checked = prefs.alert_yarbo !== false;
    if (els.papermonoAlertYarboColor) {
        els.papermonoAlertYarboColor.value = prefs.alert_yarbo_color || 'red';
    }
    if (els.papermonoAlertYarboFlash) {
        els.papermonoAlertYarboFlash.checked = prefs.alert_yarbo_flash !== false;
    }
    if (els.papermonoAlertLymow) els.papermonoAlertLymow.checked = prefs.alert_lymow !== false;
    if (els.papermonoAlertLymowColor) {
        els.papermonoAlertLymowColor.value = prefs.alert_lymow_color || 'red';
    }
    if (els.papermonoAlertLymowFlash) {
        els.papermonoAlertLymowFlash.checked = prefs.alert_lymow_flash !== false;
    }
    if (els.papermonoAlertPowerwall) els.papermonoAlertPowerwall.checked = prefs.alert_powerwall !== false;
    if (els.papermonoAlertPowerwallColor) {
        els.papermonoAlertPowerwallColor.value = prefs.alert_powerwall_color || 'red';
    }
    if (els.papermonoAlertPowerwallFlash) {
        els.papermonoAlertPowerwallFlash.checked = prefs.alert_powerwall_flash !== false;
    }
    if (els.papermonoAlertNightOpen) els.papermonoAlertNightOpen.checked = prefs.alert_night_open !== false;
    if (els.papermonoAlertNightOpenColor) {
        els.papermonoAlertNightOpenColor.value = prefs.alert_night_open_color || 'red';
    }
    if (els.papermonoAlertNightOpenFlash) {
        els.papermonoAlertNightOpenFlash.checked = prefs.alert_night_open_flash !== false;
    }
    applyPaperAlertGotoPrefs(prefs);
    applyPaperPreviewModules();
}

const PAPER_ALERT_GOTO_KEYS = ['message', 'yarbo', 'lymow', 'powerwall', 'night_open'];
const PAPER_ALERT_GOTO_DEFAULTS = {
    message: { light: true, brightness: 100, page: 'mail' },
    yarbo: { light: true, brightness: 100, page: 'yarbo' },
    lymow: { light: true, brightness: 100, page: 'lymow' },
    powerwall: { light: true, brightness: 100, page: 'powerwall' },
    night_open: { light: true, brightness: 100, page: 'note' },
};

function applyPaperAlertGotoPrefs(prefs) {
    PAPER_ALERT_GOTO_KEYS.forEach((key) => {
        const defaults = PAPER_ALERT_GOTO_DEFAULTS[key] || { light: true, brightness: 100, page: 'none' };
        const lightEl = document.querySelector(`[data-alert-light="${key}"]`);
        const brightEl = document.querySelector(`[data-alert-brightness="${key}"]`);
        const pageEl = document.querySelector(`[data-alert-page="${key}"]`);
        if (lightEl) {
            lightEl.checked = prefs[`alert_${key}_light`] !== false;
        }
        if (brightEl) {
            const n = Number(prefs[`alert_${key}_brightness`]);
            brightEl.value = String(Number.isFinite(n) ? n : defaults.brightness);
        }
        if (pageEl) {
            pageEl.value = prefs[`alert_${key}_page`] || defaults.page;
        }
    });
}

function paperAlertGotoPayload() {
    const out = {};
    PAPER_ALERT_GOTO_KEYS.forEach((key) => {
        const defaults = PAPER_ALERT_GOTO_DEFAULTS[key] || { light: true, brightness: 100, page: 'none' };
        const lightEl = document.querySelector(`[data-alert-light="${key}"]`);
        const brightEl = document.querySelector(`[data-alert-brightness="${key}"]`);
        const pageEl = document.querySelector(`[data-alert-page="${key}"]`);
        out[`alert_${key}_light`] = lightEl ? !!lightEl.checked : defaults.light;
        const bright = Number(brightEl?.value ?? defaults.brightness);
        out[`alert_${key}_brightness`] = Number.isFinite(bright)
            ? Math.max(0, Math.min(100, bright))
            : defaults.brightness;
        out[`alert_${key}_page`] = pageEl?.value || defaults.page;
    });
    return out;
}

function applyPaperMenuLabels(labels) {
    const map = labels && typeof labels === 'object' ? labels : {};
    document.querySelectorAll('[data-menu-label]').forEach((el) => {
        const id = el.getAttribute('data-menu-label') || '';
        el.value = String(map[id] || el.getAttribute('placeholder') || '');
    });
    applyPaperAlertPageOptionLabels(map);
}

function applyPaperAlertPageOptionLabels(labels) {
    const map = labels && typeof labels === 'object' ? labels : paperMenuLabelsPayload();
    document.querySelectorAll('select[data-alert-page] option[data-menu-label-for]').forEach((opt) => {
        const menuKey = opt.getAttribute('data-menu-label-for') || '';
        if (!menuKey) return;
        const input = document.querySelector(`[data-menu-label="${menuKey}"]`);
        const fromInput = input ? String(input.value || '').trim() : '';
        const fromMap = String(map[menuKey] || '').trim();
        const fallback = opt.getAttribute('data-default-label') || opt.textContent || menuKey;
        opt.textContent = fromInput || fromMap || fallback;
    });
}

function paperMenuLabelsPayload() {
    const out = {};
    document.querySelectorAll('[data-menu-label]').forEach((el) => {
        const id = el.getAttribute('data-menu-label');
        if (!id) return;
        out[id] = String(el.value || '').trim();
    });
    return out;
}

function applyPaperMenuVisible(vis) {
    const map = vis && typeof vis === 'object' ? vis : {};
    document.querySelectorAll('[data-menu-visible]').forEach((el) => {
        const id = el.getAttribute('data-menu-visible') || '';
        el.checked = map[id] !== false;
    });
}

function paperMenuVisiblePayload() {
    const out = {};
    document.querySelectorAll('[data-menu-visible]').forEach((el) => {
        const id = el.getAttribute('data-menu-visible');
        if (!id) return;
        if (el.closest('[data-menu-id]')?.classList.contains('hidden')) return;
        out[id] = !!el.checked;
    });
    return out;
}

function paperMenuOrderPayload() {
    return [...document.querySelectorAll('#paper-menu-list [data-menu-id]')]
        .map((el) => el.getAttribute('data-menu-id') || '')
        .filter(Boolean);
}

function applyPaperMenuOrder(order) {
    const list = document.getElementById('paper-menu-list');
    if (!list) return;
    const rows = new Map();
    list.querySelectorAll('[data-menu-id]').forEach((el) => {
        rows.set(el.getAttribute('data-menu-id'), el);
    });
    const ids = Array.isArray(order) && order.length
        ? order.map((id) => String(id || ''))
        : paperMenuOrderPayload();
    const seen = new Set();
    ids.forEach((id) => {
        const row = rows.get(id);
        if (!row || seen.has(id)) return;
        seen.add(id);
        list.appendChild(row);
    });
    rows.forEach((row, id) => {
        if (!seen.has(id)) list.appendChild(row);
    });
}

function movePaperMenuRow(row, dir) {
    const list = document.getElementById('paper-menu-list');
    if (!list || !row) return;
    const rows = [...list.querySelectorAll(':scope > [data-menu-id]')];
    const idx = rows.indexOf(row);
    const next = idx + Number(dir);
    if (idx < 0 || next < 0 || next >= rows.length) return;
    if (dir < 0) {
        list.insertBefore(row, rows[next]);
    } else {
        list.insertBefore(row, rows[next].nextSibling);
    }
}

function applyPaperMonoTimezone(zone) {
    const sel = els.papermonoTimezone;
    if (!sel) return;
    const value = String(zone || '');
    if (value && ![...sel.options].some((opt) => opt.value === value)) {
        const opt = document.createElement('option');
        opt.value = value;
        opt.textContent = value.replace(/_/g, ' ');
        sel.appendChild(opt);
    }
    sel.value = value;
}

function paperMonoPrefsPayload() {
    return {
        action: 'prefs',
        lock_screen: els.papermonoLockScreen?.value || 'both',
        vestaboard_viewer: !!els.papermonoVestaboardViewer?.checked,
        menu_labels: paperMenuLabelsPayload(),
        menu_visible: paperMenuVisiblePayload(),
        menu_order: paperMenuOrderPayload(),
        timezone: els.papermonoTimezone?.value || clientTimezone() || '',
        lock_after_s: Number(els.papermonoLockAfter?.value || 60),
        light_off_s: Number(els.papermonoLightOff?.value || 15),
        brightness: Number(els.papermonoBrightness?.value || 80),
        ...paperAlertGotoPayload(),
        alert_message: !!els.papermonoAlertMessage?.checked,
        alert_message_color: els.papermonoAlertMessageColor?.value || 'cyan',
        alert_message_flash: !!els.papermonoAlertMessageFlash?.checked,
        alert_yarbo: !!els.papermonoAlertYarbo?.checked,
        alert_yarbo_color: els.papermonoAlertYarboColor?.value || 'red',
        alert_yarbo_flash: !!els.papermonoAlertYarboFlash?.checked,
        alert_lymow: !!els.papermonoAlertLymow?.checked,
        alert_lymow_color: els.papermonoAlertLymowColor?.value || 'red',
        alert_lymow_flash: !!els.papermonoAlertLymowFlash?.checked,
        alert_powerwall: !!els.papermonoAlertPowerwall?.checked,
        alert_powerwall_color: els.papermonoAlertPowerwallColor?.value || 'red',
        alert_powerwall_flash: !!els.papermonoAlertPowerwallFlash?.checked,
        alert_night_open: !!els.papermonoAlertNightOpen?.checked,
        alert_night_open_color: els.papermonoAlertNightOpenColor?.value || 'red',
        alert_night_open_flash: !!els.papermonoAlertNightOpenFlash?.checked,
    };
}

function setPaperMonoPrefsResult(message, type) {
    if (!els.papermonoPrefsResult) return;
    if (!message) {
        els.papermonoPrefsResult.textContent = '';
        els.papermonoPrefsResult.className = 'settings-cloud-result hidden';
        return;
    }
    els.papermonoPrefsResult.textContent = message;
    els.papermonoPrefsResult.className = `settings-cloud-result ${type || ''}`.trim();
    els.papermonoPrefsResult.classList.remove('hidden');
}

async function savePaperMonoPrefs(button) {
    if (button) button.disabled = true;
    setPaperMonoPrefsResult('');
    try {
        const res = await fetch('/api/device.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(paperMonoPrefsPayload()),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not save companion settings');
        applyPaperMonoPrefs(data.prefs);
        await savePaperWebClientName(document.getElementById('papermono-web-name')?.value);
        setPaperMonoPrefsResult('Companion settings saved. Tablets pick them up on the next poll.', 'success');
        showToast('Companion settings saved', 'success');
    } catch (err) {
        setPaperMonoPrefsResult(err.message || 'Could not save companion settings', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

async function renamePaperMono(id, button) {
    if (!id || !els.papermonoDevices) return;
    const input = els.papermonoDevices.querySelector(`[data-papermono-name="${id}"]`);
    const name = input?.value.trim() || '';
    if (name === '') {
        setPaperMonoResult('Give the tablet a name', 'error');
        return;
    }
    if (button) button.disabled = true;
    try {
        const res = await fetch('/api/device.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'rename', id, name }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not rename');
        showToast(`Renamed to ${data.device?.name || name}`, 'success');
        loadPaperMonoDashboard();
    } catch (err) {
        setPaperMonoResult(err.message || 'Could not rename', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

async function revokePaperMono(id, button) {
    if (!id) return;
    const row = button?.closest('[data-papermono-row]');
    const typedName = row?.querySelector('[data-papermono-name]')?.value.trim()
        || button?.dataset?.papermonoRevokeLabel
        || 'companion';
    if (!window.confirm(`Revoke ${typedName}? It will stop receiving status until you flash or pair it again.`)) {
        return;
    }
    if (!window.confirm(`This cannot be undone from Settings. Continue revoking ${typedName}?`)) {
        return;
    }
    const typed = window.prompt(`Type the tablet name “${typedName}” to revoke it:`);
    if (typed === null) {
        return;
    }
    if (typed.trim() !== typedName) {
        showToast('Name did not match. The tablet was not revoked.', 'error');
        return;
    }
    if (button) button.disabled = true;
    try {
        const res = await fetch('/api/device.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'revoke', id }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Revoke failed');
        showToast(`${typedName} revoked`, 'success');
        loadPaperMonoDashboard();
        fetchPaperMail();
    } catch (err) {
        setPaperMonoResult(err.message || 'Revoke failed', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

function applyVestaboardEnabled() {
    const on = Boolean(els.settingsVestaboardEnabled?.checked);
    els.settingsVestaboardFields?.classList.toggle('hidden', !on);
    applyVestaboardViewerGate();
    if (on) {
        applyVestaboardTransport();
        applyVestaboardQuietHours();
        renderQuietBoard();
    }
}

function applyVestaboardQuietHours() {
    const on = Boolean(els.settingsVestaboardQuiet?.checked);
    if (on && els.settingsVestaboardNight?.checked) {
        els.settingsVestaboardNight.checked = false;
        applyVestaboardNightHours();
    }
    els.settingsVestaboardQuietFields?.classList.toggle('hidden', !on);
    if (on) renderQuietBoard();
}

function applyVestaboardNightHours(board) {
    const available = board ? Boolean(board.night_hours_available) : Boolean(lastVestaboardNightAvailable);
    if (board && 'night_hours_available' in board) {
        lastVestaboardNightAvailable = available;
    }
    if (board && 'night_hours_enabled' in board) {
        lastVestaboardNightHoursEnabled = Boolean(board.night_hours_enabled);
    } else if (els.settingsVestaboardNight) {
        lastVestaboardNightHoursEnabled = Boolean(els.settingsVestaboardNight.checked);
    }
    const watch = board?.night_watch || lastVestaboardNightWatch;
    if (board?.night_watch) lastVestaboardNightWatch = board.night_watch;
    els.settingsVestaboardNightWrap?.classList.toggle('hidden', !available);
    els.settingsVestaboardNightUnavailable?.classList.toggle('hidden', available);
    // Do not uncheck Night hours when UniFi contacts are briefly missing (common
    // right after Updates). Clearing the box would save the preference off.
    const on = available && Boolean(els.settingsVestaboardNight?.checked);
    if (on && els.settingsVestaboardQuiet?.checked) {
        els.settingsVestaboardQuiet.checked = false;
        applyVestaboardQuietHours();
    }
    els.settingsVestaboardNightFields?.classList.toggle('hidden', !on);
    if (!on && nightSimulateOpen) {
        nightSimulateOpen = false;
        nightSimulateCodes = null;
        syncNightSimulateUi();
    }
    if (els.settingsVestaboardNightWatchCount) {
        if (!available) {
            els.settingsVestaboardNightWatchCount.textContent = '';
        } else {
            const n = Number(watch?.count) || 0;
            const open = Number(watch?.open) || 0;
            const names = Array.isArray(watch?.open_names)
                ? watch.open_names.filter(Boolean)
                : [];
            if (open > 0 && names.length) {
                els.settingsVestaboardNightWatchCount.textContent =
                    `Watching ${n} door/window contact${n === 1 ? '' : 's'} — open now: ${names.join(', ')}.`;
            } else if (open > 0) {
                els.settingsVestaboardNightWatchCount.textContent =
                    `Watching ${n} door/window contact${n === 1 ? '' : 's'} — ${open} open now.`;
            } else {
                els.settingsVestaboardNightWatchCount.textContent =
                    `Watching ${n} door/window contact${n === 1 ? '' : 's'} — all closed.`;
            }
        }
    }
    if (on) {
        syncNightSimulateUi();
        renderNightBoard();
    }
}

let lastVestaboardNightAvailable = false;
let lastVestaboardNightHoursEnabled = false;
let lastVestaboardNightWatch = { count: 0, open: 0 };

const DEFAULT_QUIET_CODES = [
    [7, 15, 15, 4, 0, 14, 9, 7, 8, 20, 0, 0, 0, 0, 0],
    [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
];
const VESTABOARD_COLOR_CLASS = {
    63: 'red',
    64: 'orange',
    65: 'yellow',
    66: 'green',
    67: 'blue',
    68: 'violet',
    69: 'white',
};
let quietCodes = DEFAULT_QUIET_CODES.map((row) => row.slice());
let quietCell = { r: 0, c: 0 };
let nightCodes = DEFAULT_QUIET_CODES.map((row) => row.slice());
let nightCell = { r: 0, c: 0 };
// Bottom row preview for the night editor (HOUSE SECURE with green pads).
const NIGHT_SECURE_ROW = [66, 8, 15, 21, 19, 5, 0, 19, 5, 3, 21, 18, 5, 66, 66]; // HOUSE SECURE
let nightSimulateOpen = false;
let nightSimulateCodes = null;

function cloneQuietCodes(raw) {
    const fallback = DEFAULT_QUIET_CODES.map((row) => row.slice());
    if (!Array.isArray(raw) || raw.length < 3) return fallback;
    return [0, 1, 2].map((r) => {
        const row = Array.isArray(raw[r]) ? raw[r] : [];
        return Array.from({ length: 15 }, (_, c) => {
            const n = Number(row[c]);
            return Number.isInteger(n) && n >= 0 && n <= 69 ? n : 0;
        });
    });
}

function setQuietCodes(raw) {
    quietCodes = cloneQuietCodes(raw);
    renderQuietBoard();
}

function quietCodesSnapshot() {
    return quietCodes.map((row) => row.slice());
}

function setNightCodes(raw) {
    nightCodes = cloneQuietCodes(raw);
    // Keep bottom row as live status preview in the editor.
    nightCodes[2] = NIGHT_SECURE_ROW.slice();
    if (nightSimulateOpen) {
        nightSimulateOpen = false;
        nightSimulateCodes = null;
        syncNightSimulateUi();
    }
    renderNightBoard();
}

function nightCodesSnapshot() {
    const snap = nightCodes.map((row) => row.slice());
    // Bottom row is composed by the panel from UniFi — store blanks.
    snap[2] = Array.from({ length: 15 }, () => 0);
    return snap;
}

function advanceNightCell() {
    nightCell.c += 1;
    if (nightCell.c >= 15) {
        nightCell.c = 0;
        nightCell.r = nightCell.r >= 1 ? 0 : 1;
    }
}

function setNightCellCode(code, advance) {
    if (nightSimulateOpen) return;
    if (nightCell.r > 1) nightCell.r = 1;
    nightCodes[nightCell.r][nightCell.c] = code;
    if (advance) advanceNightCell();
    renderNightBoard();
}

function syncNightSimulateUi() {
    const btn = els.settingsVestaboardNightSimulate;
    if (btn) {
        btn.textContent = nightSimulateOpen ? 'Back to editor' : 'Simulate open';
        btn.setAttribute('aria-pressed', nightSimulateOpen ? 'true' : 'false');
    }
    els.settingsVestaboardNightPalette?.classList.toggle('hidden', nightSimulateOpen);
    if (els.settingsVestaboardNightEditHint) {
        els.settingsVestaboardNightEditHint.textContent = nightSimulateOpen
            ? 'Simulated open alert (not sent to the Note). Red tiles and truncated UniFi contact names use all three rows. Press Back to editor to keep editing your secure message.'
            : 'Edit the top two rows only. The bottom row is HOUSE SECURE while closed. Overnight wrap is allowed (for example 22:00–07:00). Use Simulate open to preview the three-row open alert with your watched contact names.';
    }
    if (els.settingsVestaboardNightBoard) {
        els.settingsVestaboardNightBoard.setAttribute(
            'aria-label',
            nightSimulateOpen ? 'Night hours open alert preview' : 'Night hours top two lines'
        );
        els.settingsVestaboardNightBoard.classList.toggle('vestaboard-preview--edit', !nightSimulateOpen);
    }
}

async function toggleNightOpenSimulate() {
    if (nightSimulateOpen) {
        nightSimulateOpen = false;
        nightSimulateCodes = null;
        syncNightSimulateUi();
        renderNightBoard();
        return;
    }
    const btn = els.settingsVestaboardNightSimulate;
    if (btn) btn.disabled = true;
    try {
        const res = await fetch('/api/vestaboard.php?action=preview&sample=night-open');
        const data = await res.json();
        if (!res.ok || !data.ok || !Array.isArray(data.codes)) {
            throw new Error(data.error || 'Could not preview open alert');
        }
        nightSimulateCodes = cloneQuietCodes(data.codes);
        nightSimulateOpen = true;
        syncNightSimulateUi();
        renderNightBoard();
        if (els.settingsVestaboardSample) {
            els.settingsVestaboardSample.value = 'night-open';
        }
        renderVestaboardPreview(data.lines, els.settingsVestaboardPreview, data.codes);
        if (els.settingsVestaboardPreviewCaption) {
            const names = Array.isArray(data.open_names) ? data.open_names.filter(Boolean) : [];
            const who = names.length ? names.join(', ') : 'sample contacts';
            els.settingsVestaboardPreviewCaption.textContent = `Night open preview · ${who} · 3×15 Note`;
        }
    } catch (err) {
        nightSimulateOpen = false;
        nightSimulateCodes = null;
        syncNightSimulateUi();
        if (els.settingsVestaboardNightWatchCount) {
            els.settingsVestaboardNightWatchCount.textContent = err.message || 'Could not simulate open alert';
        }
    } finally {
        if (btn) btn.disabled = false;
    }
}

function renderNightBoard() {
    const root = els.settingsVestaboardNightBoard;
    if (!root) return;
    const display = nightSimulateOpen && Array.isArray(nightSimulateCodes)
        ? nightSimulateCodes
        : (() => {
            nightCodes[2] = NIGHT_SECURE_ROW.slice();
            return nightCodes;
        })();
    const colorClass = VESTABOARD_COLOR_CLASS;
    const cells = [];
    for (let r = 0; r < 3; r += 1) {
        for (let c = 0; c < 15; c += 1) {
            const code = display[r][c];
            const color = colorClass[code];
            const editable = !nightSimulateOpen && r < 2;
            const sel = editable && r === nightCell.r && c === nightCell.c ? ' is-selected' : '';
            const locked = editable ? '' : ' vestaboard-cell--locked';
            if (color) {
                cells.push(`<span class="vestaboard-cell vestaboard-cell--${color}${sel}${locked}" data-night-r="${r}" data-night-c="${c}"></span>`);
            } else {
                cells.push(`<span class="vestaboard-cell${sel}${locked}" data-night-r="${r}" data-night-c="${c}">${escapeHtml(vestaboardCodeToChar(code))}</span>`);
            }
        }
    }
    root.innerHTML = cells.join('');
}

function vestaboardCharToCode(ch) {
    if (!ch) return 0;
    const up = ch.toUpperCase();
    if (up === ' ') return 0;
    const ord = up.charCodeAt(0);
    if (ord >= 65 && ord <= 90) return ord - 64;
    if (up === '0') return 36;
    if (ord >= 49 && ord <= 57) return ord - 22;
    const extra = {
        '!': 37, '@': 38, '#': 39, '$': 40, '(': 41, ')': 42, '-': 44, '+': 46,
        '&': 47, '=': 48, ';': 49, ':': 50, "'": 52, '"': 53, '%': 54, ',': 55,
        '.': 56, '/': 59, '?': 60,
    };
    return extra[up] ?? extra[ch] ?? null;
}

function vestaboardCodeToChar(code) {
    if (code >= 1 && code <= 26) return String.fromCharCode(64 + code);
    if (code >= 27 && code <= 35) return String.fromCharCode(code + 22);
    if (code === 36) return '0';
    const extra = {
        37: '!', 38: '@', 39: '#', 40: '$', 41: '(', 42: ')', 44: '-', 46: '+',
        47: '&', 48: '=', 49: ';', 50: ':', 52: "'", 53: '"', 54: '%', 55: ',',
        56: '.', 59: '/', 60: '?',
    };
    return extra[code] || '';
}

function advanceQuietCell() {
    quietCell.c += 1;
    if (quietCell.c >= 15) {
        quietCell.c = 0;
        quietCell.r = (quietCell.r + 1) % 3;
    }
}

function setQuietCellCode(code, advance) {
    quietCodes[quietCell.r][quietCell.c] = code;
    if (advance) advanceQuietCell();
    renderQuietBoard();
}

function renderQuietBoard() {
    const root = els.settingsVestaboardQuietBoard;
    if (!root) return;
    const colorClass = VESTABOARD_COLOR_CLASS;
    const cells = [];
    for (let r = 0; r < 3; r += 1) {
        for (let c = 0; c < 15; c += 1) {
            const code = quietCodes[r][c];
            const color = colorClass[code];
            const sel = r === quietCell.r && c === quietCell.c ? ' is-selected' : '';
            if (color) {
                cells.push(`<span class="vestaboard-cell vestaboard-cell--${color}${sel}" data-quiet-r="${r}" data-quiet-c="${c}"></span>`);
            } else {
                cells.push(`<span class="vestaboard-cell${sel}" data-quiet-r="${r}" data-quiet-c="${c}">${escapeHtml(vestaboardCodeToChar(code))}</span>`);
            }
        }
    }
    root.innerHTML = cells.join('');
}

function clientTimezone() {
    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone || '';
    } catch {
        return '';
    }
}

function clientTimezoneHeaders() {
    const tz = clientTimezone();
    return tz ? { 'X-Client-Timezone': tz } : {};
}

function updateQuietHoursClockHint(board) {
    const hint = document.getElementById('settings-vestaboard-quiet-hint');
    if (!hint) return;
    const tz = board?.quiet_timezone || clientTimezone();
    const now = board?.quiet_clock_now;
    const clock = tz && now ? ` Times use ${tz} (now ${now}), not UTC.` : ' Times use your local timezone (not UTC).';
    hint.textContent = 'Stops live status writes overnight so the flaps stay still. At the start of the window the Note shows your quiet message once; live status resumes at the end, with no browser open.'
        + clock
        + ' A custom message from the Vestaboard app during this window stays until quiet hours end (Resume previous status on the dashboard takes the panel back). Separate from Quiet Hours in the Vestaboard app, which can still drop Cloud writes. Cannot be on at the same time as Night hours.';
}

function updateVestaboardSmartHint(modules) {
    const hint = els.settingsVestaboardSmartHint;
    if (!hint) return;
    const yarboOn = modules?.yarbo !== false;
    const powerwallOn = Boolean(modules?.powerwall);
    const lymowOn = Boolean(modules?.lymow);
    const robots = [];
    if (yarboOn) robots.push('Yarbo');
    if (lymowOn) robots.push('Lymow');
    const idle = powerwallOn ? 'Powerwall' : (robots[0] || 'the first enabled module');
    let body;
    if (robots.length === 0) {
        body = `No robot modules are on, so Smart Display has nothing to follow — the Note stays on your chosen view (idle default ${idle}). Turn on Yarbo and/or Lymow under Modules to use it.`;
    } else if (robots.length === 1) {
        body = `While ${robots[0]} is out (mowing, heading out, or docking) or in error, the Note switches to that robot. ALL and Rotate yield until the job ends. Idle default is ${idle}. Off modules are skipped.`;
    } else {
        body = `While Yarbo or Lymow is out (mowing, heading out, or docking) or in error, the Note switches to that robot. Both active swaps every 5 minutes; an error sticks until cleared. ALL and Rotate yield during a job. Idle default is ${idle}. Rotate stops after 24 hours and returns to ${idle}. Off modules are skipped.`;
    }
    hint.textContent = body;
}

function vestaboardTransport() {
    const checked = document.querySelector('input[name="vestaboard-transport"]:checked');
    return checked?.value === 'cloud' ? 'cloud' : 'local';
}

function setVestaboardTransport(value) {
    const next = value === 'cloud' ? 'cloud' : 'local';
    document.querySelectorAll('input[name="vestaboard-transport"]').forEach((radio) => {
        radio.checked = radio.value === next;
    });
    applyVestaboardTransport();
}

function applyVestaboardTransport() {
    const cloud = vestaboardTransport() === 'cloud';
    els.settingsVestaboardLocalFields?.classList.toggle('hidden', cloud);
    els.settingsVestaboardCloudFields?.classList.toggle('hidden', !cloud);
}

function setVestaboardResult(message, type = null) {
    if (!els.settingsVestaboardResult) return;
    if (!message) {
        els.settingsVestaboardResult.textContent = '';
        els.settingsVestaboardResult.className = 'settings-cloud-result hidden';
        return;
    }
    els.settingsVestaboardResult.textContent = message;
    els.settingsVestaboardResult.className = `settings-cloud-result ${type || ''}`.trim();
    els.settingsVestaboardResult.classList.remove('hidden');
}

function renderVestaboardPreview(lines, target, codes) {
    const root = target || els.settingsVestaboardPreview;
    if (!root) return;
    const rows = Array.isArray(lines) ? lines : [];
    const grid = Array.isArray(codes) ? codes : [];
    const colorClass = VESTABOARD_COLOR_CLASS;
    const cells = [];
    for (let r = 0; r < 3; r++) {
        const line = String(rows[r] || '').padEnd(15).slice(0, 15);
        for (let c = 0; c < 15; c++) {
            const code = grid[r] && grid[r][c] != null ? Number(grid[r][c]) : null;
            const color = colorClass[code];
            if (color) {
                cells.push(`<span class="vestaboard-cell vestaboard-cell--${color}" title="${color}"></span>`);
                continue;
            }
            const ch = line[c] === ' ' ? '' : line[c];
            cells.push(`<span class="vestaboard-cell">${escapeHtml(ch)}</span>`);
        }
    }
    root.innerHTML = cells.join('');
}

function vestaboardOverride() {
    const payload = {
        transport: vestaboardTransport(),
        host: els.settingsVestaboardHost?.value.trim() || 'vestaboard.local',
    };
    const key = els.settingsVestaboardKey?.value ?? '';
    if (key !== '') payload.api_key = key;
    const token = els.settingsVestaboardCloudToken?.value ?? '';
    if (token !== '') payload.cloud_token = token;
    return payload;
}

async function loadVestaboardPreview() {
    if (!els.settingsVestaboardPreview) return;
    const sample = els.settingsVestaboardSample?.value || 'live';
    try {
        const res = await fetch(`/api/vestaboard.php?action=preview&sample=${encodeURIComponent(sample)}`);
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not preview Vestaboard');
        renderVestaboardPreview(data.lines, els.settingsVestaboardPreview, data.codes);
        fillPaperLockBoards();
        if (els.settingsVestaboardPreviewCaption) {
            const verb = data.verb ? ` ${data.verb}` : '';
            const source = sample === 'live' ? (data.online ? 'live' : 'offline') : 'sample';
            els.settingsVestaboardPreviewCaption.textContent = `YARBO${verb} · ${source} · 3×15 Note`;
        }
    } catch (err) {
        renderVestaboardPreview(['YARBO   OFFLINE', 'BATTERY      --', 'NO TELEMETRY  ']);
        if (els.settingsVestaboardPreviewCaption) {
            els.settingsVestaboardPreviewCaption.textContent = err.message || 'Could not preview Vestaboard';
        }
    }
}

async function testVestaboardConnection(button) {
    if (button) button.disabled = true;
    setVestaboardResult(vestaboardTransport() === 'cloud'
        ? 'Testing Vestaboard Cloud API…'
        : 'Testing Vestaboard Local API…');
    try {
        const res = await fetch('/api/vestaboard.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'test', ...vestaboardOverride() }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Vestaboard test failed');
        setVestaboardResult(data.message || 'Reached the Vestaboard Local API.', 'success');
    } catch (err) {
        setVestaboardResult(err.message || 'Vestaboard test failed', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

async function sendVestaboardNow(button) {
    if (button) button.disabled = true;
    setVestaboardResult('Sending current status to the Note…');
    try {
        const res = await fetch('/api/vestaboard.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'send', ...vestaboardOverride() }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Send failed');
        const lines = Array.isArray(data.lines) ? data.lines.join('\n') : '';
        setVestaboardResult(lines ? `Sent:\n${lines}` : 'Sent to Vestaboard.', 'success');
        showToast('Vestaboard updated', 'success');
        if (els.settingsVestaboardSample) els.settingsVestaboardSample.value = 'live';
        await loadVestaboardPreview();
    } catch (err) {
        setVestaboardResult(err.message || 'Send failed', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

async function resumeVestaboardStatus(button) {
    if (button) button.disabled = true;
    try {
        const res = await fetch('/api/vestaboard.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'resume' }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not resume previous status');
        showToast('Previous status resumed on Vestaboard', 'success');
        els.vestaboardResume?.classList.add('hidden');
    } catch (err) {
        showToast(err.message || 'Could not resume previous status', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

async function saveSettings(event) {
    event.preventDefault();
    setSettingsError(null);

    const brokerHost = els.settingsHost?.value.trim() ?? '';
    const serial = els.settingsSerial?.value.trim() ?? '';
    const robotName = els.settingsRobotName?.value.trim() ?? '';
    const cloudEnabled = els.settingsCloudEnabled
        ? (els.settingsCloudEnabled.type === 'checkbox'
            ? Boolean(els.settingsCloudEnabled.checked)
            : String(els.settingsCloudEnabled.value || '1') !== '0')
        : true;
    const cloudEmail = els.settingsCloudEmail?.value.trim() ?? '';
    const cloudPassword = els.settingsCloudPassword?.value ?? '';
    const dataSource = els.settingsDataSource?.value || 'cloud';
    const yarboOn = Boolean(els.settingsModuleYarbo?.checked);
    if (yarboOn && !serial) {
        showSettingsPane('yarbo');
        setSettingsError('Serial number is required.');
        return;
    }
    if (yarboOn && !cloudEmail) {
        showSettingsPane('yarbo');
        setSettingsError('Yarbo account email is required for cloud MQTT.');
        return;
    }
    if (yarboOn && robotName && looksLikeRobotSerial(robotName, serial)) {
        setSettingsError('Robot name cannot be the serial number.');
        return;
    }

    const pwFields = powerwallFormFields();
    if (Boolean(els.settingsModulePowerwall?.checked) && pwFields.powerwall_transport === 'local') {
        if (pwFields.powerwall_gateway_host === '') {
            showSettingsPane('powerwall');
            setSettingsError('Gateway IP is required for Local Gateway.');
            return;
        }
        if (pwFields.powerwall_gateway_password === '' && !powerwallPasswordSet) {
            showSettingsPane('powerwall');
            setSettingsError('Enter the Gateway sticker password. It is not shown after save.');
            return;
        }
    }

    if (els.settingsSave) els.settingsSave.disabled = true;
    try {
        const payload = {
            broker_host: brokerHost,
            serial,
            robot_name: robotName,
            house_name: els.settingsHouseName?.value.trim() || '',
            cloud_enabled: cloudEnabled,
            cloud_email: cloudEmail,
            data_source: dataSource,
            vestaboard_enabled: Boolean(els.settingsVestaboardEnabled?.checked),
            vestaboard_transport: vestaboardTransport(),
            vestaboard_host: els.settingsVestaboardHost?.value.trim() || 'vestaboard.local',
            vestaboard_quiet_hours: Boolean(els.settingsVestaboardQuiet?.checked),
            vestaboard_quiet_start: els.settingsVestaboardQuietStart?.value || '22:00',
            vestaboard_quiet_end: els.settingsVestaboardQuietEnd?.value || '07:00',
            vestaboard_quiet_codes: quietCodesSnapshot(),
            vestaboard_quiet_timezone: clientTimezone(),
            vestaboard_night_hours: Boolean(els.settingsVestaboardNight?.checked),
            vestaboard_night_start: els.settingsVestaboardNightStart?.value || '22:00',
            vestaboard_night_end: els.settingsVestaboardNightEnd?.value || '07:00',
            vestaboard_night_codes: nightCodesSnapshot(),
            vestaboard_smart_display: Boolean(els.settingsVestaboardSmart?.checked),
            vestaboard_idle_default: els.settingsVestaboardIdle?.value === 'weather' ? 'weather' : 'powerwall',
            vestaboard_weather_unit: els.settingsVestaboardUnit?.value === 'f' ? 'f' : 'c',
            module_yarbo: Boolean(els.settingsModuleYarbo?.checked),
            module_powerwall: Boolean(els.settingsModulePowerwall?.checked),
            module_lymow: Boolean(els.settingsModuleLymow?.checked),
            module_home: Boolean(els.settingsModuleHome?.checked),
            module_unifi: Boolean(els.settingsModuleUnifi?.checked),
            modules: {
                yarbo: Boolean(els.settingsModuleYarbo?.checked),
                powerwall: Boolean(els.settingsModulePowerwall?.checked),
                lymow: Boolean(els.settingsModuleLymow?.checked),
                home: Boolean(els.settingsModuleHome?.checked),
                unifi: Boolean(els.settingsModuleUnifi?.checked),
            },
            vestaboard_live: els.settingsVestaboardLive?.value || 'yarbo',
            powerwall_transport: pwFields.powerwall_transport,
            powerwall_region: pwFields.powerwall_region,
            powerwall_public_url: pwFields.powerwall_public_url,
            powerwall_client_id: pwFields.powerwall_client_id,
            powerwall_energy_site_id: pwFields.powerwall_energy_site_id,
            powerwall_gateway_host: pwFields.powerwall_gateway_host,
            powerwall_gateway_email: pwFields.powerwall_gateway_email,
            lymow_host: els.settingsLymowHost?.value.trim() || '',
            lymow_display_name: els.settingsLymowName?.value.trim() || '',
            lymow_email: els.settingsLymowEmail?.value.trim() || '',
            lymow_region: els.settingsLymowRegion?.value || 'auto',
            unifi_host: els.settingsUnifiHost?.value.trim() || '',
            unifi_verify_tls: Boolean(els.settingsUnifiVerifyTls?.checked),
            unifi_protect_username: els.settingsUnifiProtectUser?.value.trim() || '',
            unifi_access_standalone: Boolean(els.settingsUnifiAccessStandalone?.checked),
            unifi_doors_tile: Boolean(els.settingsUnifiDoorsTile?.checked ?? true),
            unifi_doors_tile_sensors: Boolean(els.settingsUnifiDoorsTileSensors?.checked),
            unifi_speakers_enabled: Boolean(els.settingsUnifiSpeakersEnabled?.checked ?? true),
        };
        const rainRaw = els.settingsRainSensitivity?.value.trim() ?? '';
        payload.rain_sensitivity = rainRaw === '' ? '' : rainRaw;
        payload.yarbo_dock_lights = Boolean(els.settingsYarboDockLights?.checked);
        if (document.querySelectorAll('input[data-unifi-home]').length) {
            payload.unifi_show_on_home = unifiShowOnHomeSnapshot();
        }
        if (cloudPassword !== '') {
            payload.cloud_password = cloudPassword;
        }
        const vestaboardKey = els.settingsVestaboardKey?.value ?? '';
        if (vestaboardKey !== '') {
            payload.vestaboard_api_key = vestaboardKey;
        }
        const vestaboardCloudToken = els.settingsVestaboardCloudToken?.value ?? '';
        if (vestaboardCloudToken !== '') {
            payload.vestaboard_cloud_token = vestaboardCloudToken;
        }
        Object.assign(payload, withPowerwallSecrets({}, pwFields));
        const lymowPass = els.settingsLymowPassword?.value ?? '';
        if (lymowPass !== '') payload.lymow_password = lymowPass;
        const unifiKey = els.settingsUnifiProtectKey?.value ?? '';
        if (unifiKey !== '') payload.unifi_protect_api_key = unifiKey;
        const unifiPass = els.settingsUnifiProtectPassword?.value ?? '';
        if (unifiPass !== '') payload.unifi_protect_password = unifiPass;
        const unifiToken = els.settingsUnifiAccessToken?.value ?? '';
        if (unifiToken !== '') payload.unifi_access_token = unifiToken;
        const res = await fetch('/api/settings.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Save failed');
        defaultDataSource = 'cloud';
        if (els.settingsDataSource) els.settingsDataSource.value = 'cloud';
        if (els.settingsCloudStatus && data.cloud_status) {
            els.settingsCloudStatus.textContent = formatCloudStatus(data.cloud_status);
        }
        applyRobotNameSubtitle(data.robot_name || robotName);
        lymowPageName = els.settingsLymowName?.value.trim()
            || data.lymow?.page_name
            || lymowPageName;
        applyLymowDeviceName();
        applyDeviceNameSubtitle();
        applyPanelTitle(data.hub);
        unifiPickerDirty = false;
        if (data.hub) {
            applyModuleSwitcher(data.hub);
            applyCompanionSettingsVisibility();
            if (data.vestaboard) {
                applyVestaboardLiveSwitch({ hub: data.hub, vestaboard: data.vestaboard });
            } else {
                applyVestaboardLiveChoices(vestaboardExtraModules(data.hub), data.hub.vestaboard_live || '');
            }
        }
        applyConnectionWarnings(data);
        powerwallPasswordSet = Boolean(data.powerwall?.gateway_password_set);
        if (els.settingsPowerwallHost && data.powerwall?.gateway_host) {
            els.settingsPowerwallHost.value = data.powerwall.gateway_host;
        }
        if (els.settingsPowerwallEmail && data.powerwall?.gateway_email != null) {
            els.settingsPowerwallEmail.value = data.powerwall.gateway_email;
        }
        if (els.settingsPowerwallPassword) els.settingsPowerwallPassword.value = '';
        if (data.mqtt_agent_restarted) {
            showToast('Settings saved — cloud agent restarted for the new serial/account', 'success');
        } else {
            showToast('Settings saved', 'success');
        }
        // Stay on Settings so Build firmware and other actions still work.
        fetchStatus().catch(() => {});
    } catch (err) {
        setSettingsError(err.message || 'Save failed');
    } finally {
        if (els.settingsSave) els.settingsSave.disabled = false;
    }
}

async function testLocalConnection(button) {
    if (button) button.disabled = true;
    const brokerHost = els.settingsHost?.value.trim() ?? '';
    const serial = els.settingsSerial?.value.trim() ?? '';
    if (!brokerHost || !serial) {
        setConnectionTestResult('Broker IP and serial number are required.', 'error');
        if (button) button.disabled = false;
        return;
    }

    setConnectionTestResult('Testing local MQTT connection…');
    try {
        const res = await fetch('/api/diagnostics.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                broker_host: brokerHost,
                serial,
            }),
        });
        const data = await parseJsonResponse(res);
        const stepsText = formatDiagnosticsSteps(data.steps);
        const summary = data.message || data.error || (data.ok ? 'Local MQTT connection successful.' : 'Connection test failed');
        const message = stepsText ? `${summary}\n\n${stepsText}` : summary;
        if (!data.ok) {
            setConnectionTestResult(message, 'error');
            return;
        }
        setConnectionTestResult(message, 'success');
        showToast('Local MQTT connection successful', 'success');
    } catch (err) {
        const message = err.message || 'Connection test failed';
        setConnectionTestResult(message, 'error');
        showToast(message, 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

async function testCloudConnection(button) {
    if (button) button.disabled = true;
    setCloudTestResult('Testing cloud connection…');
    try {
        const res = await fetch('/api/cloud.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'test',
                cloud_enabled: true,
                cloud_email: els.settingsCloudEmail?.value.trim() ?? '',
                cloud_password: els.settingsCloudPassword?.value ?? '',
                data_source: 'cloud',
            }),
        });
        const data = await parseJsonResponse(res);
        if (els.settingsCloudStatus) {
            els.settingsCloudStatus.textContent = formatCloudStatus(data.status);
        }
        const message = data.message || data.error || (data.ok ? 'Cloud bridge ready' : 'Cloud test failed');
        if (!data.ok) {
            setCloudTestResult(message, 'error');
            return;
        }
        setCloudTestResult(message, 'success');
        showToast(message, 'success');
    } catch (err) {
        const message = err.message || 'Cloud test failed';
        setCloudTestResult(message, 'error');
        showToast(message, 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

function isUpdateAvailable(data) {
    return Boolean(data?.git_install && data?.ok && data?.update_available);
}

function setUpdateBadge(visible) {
    if (els.settingsUpdateBadge) {
        els.settingsUpdateBadge.classList.toggle('hidden', !visible);
    }
    if (els.settingsOpen) {
        els.settingsOpen.setAttribute('aria-label', visible ? 'Settings (update available)' : 'Settings');
    }
}

function applyUpdateAvailability(data, { enableUpdateButton = true } = {}) {
    const available = isUpdateAvailable(data);
    const version = data?.pending_version || data?.changelog_version;
    const versionLabel = version ? `v${version}` : 'a new version';
    // Keep Update enabled on a git install even when Check fails (e.g. git fetch
    // failed) so a Funnel/DNS blip does not strand the Pi on an old commit.
    const canTryUpdate = available || Boolean(data?.git_install);

    setUpdateBadge(available);
    moveUpdateSectionToTop(available);
    showSettingsReleaseNotes(data, false);

    if (els.settingsUpdateCallout) {
        els.settingsUpdateCallout.classList.toggle('hidden', !available);
    }
    if (els.settingsUpdateCalloutText) {
        els.settingsUpdateCalloutText.textContent = available
            ? ` — ${versionLabel} is ready to install.`
            : '';
    }
    if (els.settingsUpdateSection) {
        els.settingsUpdateSection.classList.toggle('settings-section--update-available', available);
    }
    if (els.settingsUpdateRun) {
        els.settingsUpdateRun.classList.toggle('btn-update-ready', available);
        if (enableUpdateButton) {
            els.settingsUpdateRun.disabled = !canTryUpdate;
        }
    }
}

function moveUpdateSectionToTop(available) {
    document.querySelector('[data-settings-nav="updates"]')?.classList.toggle('has-update', Boolean(available));
}

function showSettingsReleaseNotes(data, showPanel = true) {
    if (!els.settingsUpdateNotes) return;
    const available = Boolean(data?.git_install && data?.ok && data?.update_available);
    if (!available) {
        els.settingsUpdateNotes.innerHTML = '';
        els.settingsUpdateNotes.classList.add('hidden');
        return;
    }

    const version = data?.pending_version || data?.changelog_version;
    const heading = version ? `What’s new in v${version}` : 'What’s new in this update';
    els.settingsUpdateNotes.innerHTML = `<h4 class="settings-update-notes-title">${escapeHtml(heading)}</h4>${renderReleaseNotesHtml(data?.release_notes)}`;
    els.settingsUpdateNotes.classList.toggle('hidden', !showPanel);
    if (showPanel) {
        els.settingsUpdateNotes.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
}

function setUpdateModalViewOnly(viewOnly) {
    els.updateConfirmModal?.classList.toggle('update-confirm-panel--view-only', viewOnly);
    els.updateConfirmRun?.classList.toggle('hidden', viewOnly);
    els.updateConfirmFootnote?.classList.toggle('hidden', viewOnly);
    const closeButton = els.updateConfirmActions?.querySelector('[data-update-confirm-close]');
    if (closeButton) {
        closeButton.textContent = viewOnly ? 'Close' : 'Cancel';
    }
}

async function viewReleaseNotes(button) {
    if (button) button.disabled = true;
    try {
        const res = await fetch('/api/update.php?action=release-notes', { cache: 'no-store' });
        const data = await parseJsonResponse(res);
        if (!data?.ok) throw new Error(data?.error || 'Could not load release notes');
        showReleaseNotesModal(data);
    } catch (err) {
        showToast(err.message || 'Could not load release notes', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

function showReleaseNotesModal(data) {
    if (!els.updateConfirmModal) return;

    const version = data?.version || data?.pending_version || data?.changelog_version;
    const versionLabel = version ? `v${version}` : 'this version';
    const isPending = data?.mode === 'pending' || Boolean(data?.update_available);

    if (els.updateConfirmTitle) {
        els.updateConfirmTitle.textContent = isPending
            ? `Release notes for ${versionLabel}`
            : `Installed release notes (${versionLabel})`;
    }
    if (els.updateConfirmSummary) {
        if (isPending) {
            const from = data?.current_commit_short || 'current';
            const to = data?.remote_commit_short || 'latest';
            els.updateConfirmSummary.textContent = `Update available: ${from} → ${to}`;
            els.updateConfirmSummary.classList.remove('hidden');
        } else {
            els.updateConfirmSummary.textContent = 'You are on the latest installed version.';
            els.updateConfirmSummary.classList.remove('hidden');
        }
    }
    if (els.updateConfirmNotes) {
        els.updateConfirmNotes.innerHTML = renderReleaseNotesHtml(data?.release_notes);
    }

    setUpdateModalViewOnly(true);
    els.updateConfirmModal.classList.remove('hidden');
    document.body.classList.add('modal-open');
}

function renderReleaseNotesHtml(releaseNotes) {
    if (!Array.isArray(releaseNotes) || releaseNotes.length === 0) {
        return '<p class="hint">Release notes are not available for this update.</p>';
    }

    return releaseNotes.map((release) => {
        const heading = release.date
            ? `Version ${release.version} (${release.date})`
            : `Version ${release.version}`;
        const sections = release.sections || {};
        const sectionHtml = ['Added', 'Changed', 'Fixed', 'Deprecated', 'Removed', 'Security']
            .filter((name) => Array.isArray(sections[name]) && sections[name].length > 0)
            .map((name) => {
                const items = sections[name].map((item) => `<li>${escapeHtml(item)}</li>`).join('');
                return `<div class="update-release-section"><h4>${name}</h4><ul>${items}</ul></div>`;
            })
            .join('');

        return `<article class="update-release-block"><h3>${escapeHtml(heading)}</h3>${sectionHtml || '<p class="hint">No detailed notes for this version.</p>'}</article>`;
    }).join('');
}

function closeUpdateConfirmModal(confirmed = false) {
    if (!els.updateConfirmModal) return;
    els.updateConfirmModal.classList.add('hidden');
    setUpdateModalViewOnly(false);
    syncBodyModalClass();
    if (updateConfirmResolver) {
        updateConfirmResolver(confirmed);
        updateConfirmResolver = null;
    }
}

function showUpdateConfirmModal(data) {
    return new Promise((resolve) => {
        if (!els.updateConfirmModal) {
            resolve(window.confirm('Update the panel to the latest version from GitHub? The page will reload after the service restarts.'));
            return;
        }

        updateConfirmResolver = resolve;
        setUpdateModalViewOnly(false);
        const version = data?.pending_version || data?.changelog_version;
        const from = data?.current_commit_short || 'current';
        const to = data?.remote_commit_short || 'latest';
        const versionLabel = version ? `v${version}` : 'latest version';

        if (els.updateConfirmTitle) {
            els.updateConfirmTitle.textContent = `Install ${versionLabel}?`;
        }
        if (els.updateConfirmSummary) {
            els.updateConfirmSummary.textContent = `This will update the panel from ${from} to ${to}.`;
        }
        if (els.updateConfirmNotes) {
            els.updateConfirmNotes.innerHTML = renderReleaseNotesHtml(data?.release_notes);
        }

        els.updateConfirmModal.classList.remove('hidden');
        document.body.classList.add('modal-open');
        els.updateConfirmRun?.focus();
    });
}

function initUpdateConfirmModal() {
    els.updateConfirmRun?.addEventListener('click', () => closeUpdateConfirmModal(true));
    document.querySelectorAll('[data-update-confirm-close]').forEach((button) => {
        button.addEventListener('click', () => closeUpdateConfirmModal(false));
    });
}

async function refreshUpdateBadge() {
    try {
        const res = await fetch('/api/update.php', { cache: 'no-store' });
        const data = await parseJsonResponse(res);
        if (data?.ok) {
            lastUpdateStatus = data;
        }
        renderServiceNotice(data?.service);
        applyUpdateAvailability(lastUpdateStatus);
        return lastUpdateStatus;
    } catch {
        if (isUpdateAvailable(lastUpdateStatus)) {
            applyUpdateAvailability(lastUpdateStatus);
        } else {
            applyUpdateAvailability(null);
        }
        return lastUpdateStatus;
    }
}

function renderServiceNotice(service) {
    const box = els.settingsServiceNotice;
    if (!box) return;
    if (!service?.needs_install) {
        box.replaceChildren();
        box.classList.add('hidden');
        return;
    }
    const text = document.createElement('div');
    text.textContent = service.message || 'Run this once on the Pi:';
    const cmd = document.createElement('code');
    cmd.textContent = service.command || 'sudo ./scripts/install.sh';
    cmd.style.display = 'block';
    cmd.style.marginTop = '6px';
    cmd.style.userSelect = 'all';
    box.replaceChildren(text, cmd);
    box.classList.remove('hidden');
}

function formatUpdateStatus(data) {
    if (!data?.git_install) {
        const cmd = data?.convert_command
            || 'curl -fsSL https://raw.githubusercontent.com/martyndix/yarbo-control-panel/main/scripts/pi_enable_git_updates.sh | sudo bash -s -- ~/yarbo';
        return `Not a git clone — SSH to the Pi and run once:\n${cmd}`;
    }
    if (!data.ok) {
        return data.error || 'Could not check for updates';
    }
    const version = data.changelog_version ? ` (v${data.changelog_version})` : '';
    const current = data.current_commit_short || data.current_commit || 'unknown';
    if (data.update_available) {
        const remote = data.remote_commit_short || data.remote_commit || 'latest';
        const pending = data.pending_version ? ` → v${data.pending_version}` : '';
        return `Update available: ${current} → ${remote}${pending || version}`;
    }
    return `Up to date at ${current}${version}`;
}

function setUpdateResult(message, type) {
    if (!els.settingsUpdateResult) return;
    if (!message) {
        els.settingsUpdateResult.textContent = '';
        els.settingsUpdateResult.className = 'settings-cloud-result hidden';
        return;
    }
    els.settingsUpdateResult.textContent = message;
    els.settingsUpdateResult.className = `settings-cloud-result ${type || ''}`.trim();
    els.settingsUpdateResult.classList.remove('hidden');
    els.settingsUpdateResult.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
}

function setUpdateButtonState(data) {
    applyUpdateAvailability(data);
}

function releaseLivePictures() {
    try {
        closeUnifiLive();
    } catch {
        /* The live window is already gone. */
    }
    if (cctvBigId) setCctvBig('');
    stopCctvSnapshots();
    stopServerPictures();
    releaseCctvBlobs();
    document.querySelectorAll('#cctv-grid img').forEach((img) => {
        img.onerror = null;
        img.removeAttribute('src');
    });
}

async function loadUpdateStatus() {
    if (!els.settingsUpdateStatus) return;
    releaseLivePictures();
    els.settingsUpdateStatus.textContent = 'Checking for updates…';
    setUpdateResult(null);
    if (els.settingsUpdateCheck) els.settingsUpdateCheck.disabled = true;
    applyUpdateAvailability(lastUpdateStatus, { enableUpdateButton: false });
    try {
        const res = await fetch('/api/update.php');
        const data = await parseJsonResponse(res);
        lastUpdateStatus = data;
        els.settingsUpdateStatus.textContent = formatUpdateStatus(data);
        renderServiceNotice(data?.service);
        applyUpdateAvailability(data);
        if (data?.host) applyHostResources(data.host);
        if (document.querySelector('[data-settings-pane="updates"].is-active')) {
            startHostResourcesPolling();
        }
        if (isUpdateAvailable(data)) {
            els.settingsUpdateSection?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }
    } catch (err) {
        els.settingsUpdateStatus.textContent = err.message || 'Could not check for updates';
        if (isUpdateAvailable(lastUpdateStatus)) {
            applyUpdateAvailability(lastUpdateStatus);
        } else {
            applyUpdateAvailability(null);
        }
    } finally {
        if (els.settingsUpdateCheck) els.settingsUpdateCheck.disabled = false;
        loadHttpsStatus();
        if (activeModuleId === 'cctv') startCctvSnapshots();
    }
}

async function checkPanelUpdates(button) {
    if (button) button.disabled = true;
    releaseLivePictures();
    setUpdateResult('Checking for updates…');
    try {
        const res = await fetch('/api/update.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'check' }),
        });
        const data = await parseJsonResponse(res);
        lastUpdateStatus = data;
        if (!data.ok) throw new Error(data.error || 'Update check failed');
        if (els.settingsUpdateStatus) {
            els.settingsUpdateStatus.textContent = formatUpdateStatus(data);
        }
        setUpdateButtonState(data);
        if (data.update_available) {
            showSettingsReleaseNotes(data, true);
            setUpdateResult('A newer version is available. Review the notes below, then click Update to latest.', 'success');
        } else {
            setUpdateResult('You are on the latest version.', 'success');
        }
    } catch (err) {
        const msg = err.message || 'Update check failed';
        setUpdateResult(msg, 'error');
        if (els.settingsUpdateStatus && /git fetch failed/i.test(msg)) {
            els.settingsUpdateStatus.textContent = `${formatUpdateStatus(lastUpdateStatus)}\n${msg}`;
        }
        // Still allow Update to latest — background update.sh will retry the fetch.
        applyUpdateAvailability({
            ...(lastUpdateStatus || {}),
            git_install: lastUpdateStatus?.git_install !== false,
            ok: false,
            update_available: false,
        });
    } finally {
        if (activeModuleId === 'cctv') startCctvSnapshots();
        if (button) button.disabled = false;
    }
}

function isUpdateNetworkError(err) {
    const message = String(err?.message || '');
    return message === 'Load failed'
        || message === 'Failed to fetch'
        || message.includes('NetworkError')
        || message.includes('network error')
        || isTimeoutError(err)
        || isGatewayTimeoutError(message)
        || /panel gateway timed out|gateway timed out|524|504/i.test(message);
}

function sleep(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}

async function fetchWithTimeout(url, options = {}, timeoutMs = 8000) {
    const controller = new AbortController();
    let timedOut = false;
    const timer = setTimeout(() => {
        timedOut = true;
        controller.abort();
    }, timeoutMs);
    const extra = options.signal;
    const onExtraAbort = () => controller.abort();
    if (extra) {
        if (extra.aborted) controller.abort();
        else extra.addEventListener('abort', onExtraAbort, { once: true });
    }
    try {
        const { signal: _ignored, ...rest } = options;
        return await fetch(url, { ...rest, signal: controller.signal });
    } catch (err) {
        // Timeout aborts used to look like "panel is busy" and made successful
        // Matter taps toast failure while the light already moved.
        if (timedOut) {
            const timeoutErr = new Error('That command timed out. Try again.');
            timeoutErr.name = 'TimeoutError';
            timeoutErr.timeout = true;
            throw timeoutErr;
        }
        throw err;
    } finally {
        clearTimeout(timer);
        extra?.removeEventListener?.('abort', onExtraAbort);
    }
}

function isAbortError(err) {
    return err?.name === 'AbortError' || String(err?.message || '').includes('aborted');
}

function isTimeoutError(err) {
    return Boolean(err?.timeout) || err?.name === 'TimeoutError'
        || /timed out|timeout/i.test(String(err?.message || ''));
}

/** Soft failures: command may have reached the device; do not blind-revert UI. */
function isHomeCommandSoftFailure(err) {
    const msg = String(err?.message || err || '');
    return isTimeoutError(err)
        || isAbortError(err)
        || /panel is busy|busy — try|matter (server|command) timed out|try again/i.test(msg);
}

async function fetchUpdateProgress() {
    try {
        const res = await fetchWithTimeout('/api/update.php?action=progress', { cache: 'no-store' }, 8000);
        return await parseJsonResponse(res);
    } catch {
        return null;
    }
}

async function fetchUpdateCheck() {
    try {
        const res = await fetchWithTimeout('/api/update.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'check' }),
            cache: 'no-store',
        }, 20000);
        return await parseJsonResponse(res);
    } catch {
        return null;
    }
}

async function waitForPanelRestart(maxWaitMs = 120000, targetCommitShort = null) {
    const deadline = Date.now() + maxWaitMs;
    let sawDisconnect = false;
    let lastProgressState = null;
    let polls = 0;
    let lastCommitCheck = 0;

    while (Date.now() < deadline) {
        await sleep(polls === 0 ? 1000 : 2500);
        polls += 1;

        let progress = null;
        try {
            progress = await fetchUpdateProgress();
            if (progress?.state) {
                lastProgressState = progress.state;
            }
            if (progress?.message && els.settingsUpdateResult) {
                const suffix = targetCommitShort ? ` → ${targetCommitShort}` : '';
                setUpdateResult(`${progress.message}${suffix}. Waiting for panel to restart…`, 'success');
            }
            if (progress?.state === 'failed') {
                throw new Error(progress.error || progress.message || 'Update failed');
            }
            if (progress?.state === 'done') {
                window.location.reload();
                return;
            }
        } catch (err) {
            if (!isUpdateNetworkError(err) && !isAbortError(err) && !isTimeoutError(err)) {
                throw err;
            }
            sawDisconnect = true;
        }

        if (targetCommitShort && Date.now() - lastCommitCheck >= 10000) {
            lastCommitCheck = Date.now();
            const check = await fetchUpdateCheck();
            if (check?.ok && check.current_commit_short === targetCommitShort && !check.update_available) {
                window.location.reload();
                return;
            }
        }

        try {
            // Busy pulls/composer often need longer than the usual 8s command timeout.
            const res = await fetchWithTimeout('/api/status.php', { cache: 'no-store' }, 20000);
            if (!res.ok) {
                sawDisconnect = true;
                continue;
            }
            const data = await res.json();
            if (!data.ok) {
                sawDisconnect = true;
                continue;
            }

            const restartPhase = progress?.state === 'restarting'
                || lastProgressState === 'restarting'
                || progress?.state === 'done'
                || lastProgressState === 'done';

            if (sawDisconnect || restartPhase) {
                window.location.reload();
                return;
            }
        } catch (err) {
            if (isUpdateNetworkError(err) || isAbortError(err) || isTimeoutError(err)) {
                sawDisconnect = true;
                continue;
            }
            throw err;
        }
    }

    throw new Error('Panel did not come back in time. Check: sudo systemctl status yarbo-panel and ~/yarbo/data/update.log');
}

async function runPanelRollback(button) {
    const confirmed = window.confirm('Restore the previous panel version? Logins, Home rooms, and settings stay. You can use Update to latest again afterwards.');
    if (!confirmed) return;
    if (button) button.disabled = true;
    setUpdateResult('Restoring the previous version…');
    try {
        const res = await fetch('/api/update.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'rollback', confirm: true }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not restore the previous version');
        setUpdateResult('Restore started. Waiting for the panel to restart…', 'success');
        showToast('Restoring the previous version', 'success');
        await waitForPanelRestart(120000, null);
    } catch (err) {
        if (isUpdateNetworkError(err)) {
            try {
                await waitForPanelRestart(120000, null);
                return;
            } catch (waitErr) {
                setUpdateResult(waitErr.message || 'Restore status unknown', 'error');
                return;
            }
        }
        setUpdateResult(err.message || 'Could not restore the previous version', 'error');
        showToast(err.message || 'Could not restore the previous version', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

async function runPanelUpdate(button) {
    const statusData = lastUpdateStatus || await refreshUpdateBadge();
    const confirmed = await showUpdateConfirmModal(statusData || {});
    if (!confirmed) {
        return;
    }
    if (button) button.disabled = true;
    if (els.settingsUpdateCheck) els.settingsUpdateCheck.disabled = true;
    if (els.settingsUpdateRun) els.settingsUpdateRun.disabled = true;
    if (els.settingsPanelRestart) els.settingsPanelRestart.disabled = true;
    if (els.settingsPiReboot) els.settingsPiReboot.disabled = true;
    releaseLivePictures();
    setUpdateResult('Starting update…');
    const targetCommit = lastUpdateStatus?.remote_commit_short || null;
    try {
        // Keep this short: the API only spawns update.sh. A Funnel/524 wait
        // used to look like failure even when the background job had started.
        const res = await fetchWithTimeout('/api/update.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'update', confirm: true }),
        }, 45000);
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Update failed');

        if (data.started) {
            const from = data.current_commit_short || 'current';
            const to = data.remote_commit_short || targetCommit || 'latest';
            setUpdateResult(`Update started (${from} → ${to}). Waiting for panel to restart…`, 'success');
            showToast('Update started', 'success');
            await waitForPanelRestart(180000, data.remote_commit_short || targetCommit || null);
            return;
        }

        if (data.updated) {
            const steps = Array.isArray(data.steps) ? data.steps.join('\n') : '';
            setUpdateResult(`${data.message || 'Updated'}${steps ? `\n${steps}` : ''}`, 'success');
            showToast(data.message || 'Panel updated', 'success');
            await loadUpdateStatus();
            return;
        }

        setUpdateResult(data.message || 'Already on latest version.', 'success');
        if (els.settingsUpdateStatus) {
            els.settingsUpdateStatus.textContent = formatUpdateStatus(data);
        }
        setUpdateButtonState(data);
    } catch (err) {
        if (isUpdateNetworkError(err) || isTimeoutError(err)) {
            setUpdateResult('Update may be in progress — waiting for panel to restart…', 'success');
            try {
                await waitForPanelRestart(180000, targetCommit);
                return;
            } catch (waitErr) {
                setUpdateResult(waitErr.message || 'Update status unknown', 'error');
                showToast(waitErr.message || 'Update status unknown', 'error');
                return;
            }
        }
        setUpdateResult(err.message || 'Update failed', 'error');
        showToast(err.message || 'Update failed', 'error');
    } finally {
        if (els.settingsUpdateCheck) els.settingsUpdateCheck.disabled = false;
        if (els.settingsUpdateRun) els.settingsUpdateRun.disabled = false;
        if (els.settingsPanelRestart) els.settingsPanelRestart.disabled = false;
        if (els.settingsPiReboot) els.settingsPiReboot.disabled = false;
    }
}

function setHttpsStatusUi(data) {
    const listening = Boolean(data?.listening);
    const url = data?.https_url || `https://${location.hostname}:8443`;
    if (els.settingsHttpsStatus) {
        if (!data?.enabled) {
            els.settingsHttpsStatus.textContent = 'HTTPS is disabled (YARBO_PANEL_HTTPS=0).';
        } else if (listening) {
            els.settingsHttpsStatus.innerHTML = `HTTPS is up — open <a href="${escapeHtml(url)}" target="_blank" rel="noopener">${escapeHtml(url)}</a> (accept the certificate warning once).`;
        } else {
            els.settingsHttpsStatus.textContent = data?.error
                || data?.message
                || 'HTTPS is not listening on port 8443. Tap Start HTTPS.';
        }
    }
    if (els.settingsHttpsLog) {
        const tail = (data?.log_tail || '').trim();
        if (tail) {
            els.settingsHttpsLog.textContent = tail;
            els.settingsHttpsLog.classList.remove('hidden');
        } else {
            els.settingsHttpsLog.textContent = '';
            els.settingsHttpsLog.classList.add('hidden');
        }
    }
    if (els.settingsHttpsEnsure) {
        els.settingsHttpsEnsure.textContent = listening ? 'Refresh HTTPS' : 'Start HTTPS';
    }
}

/** Avoid hammering ensure if :8443 stays down (firewall / openssl). */
let httpsAutoEnsureTriedAt = 0;

async function loadHttpsStatus(opts = {}) {
    if (!els.settingsHttpsStatus) return null;
    const autoEnsure = opts.autoEnsure !== false;
    try {
        const res = await fetch('/api/update.php?action=https-status', { cache: 'no-store' });
        const data = await parseJsonResponse(res);
        setHttpsStatusUi(data);
        // If the TLS proxy died while HTTP is still up, bring it back without a manual tap.
        const now = Date.now();
        if (
            autoEnsure
            && data?.enabled
            && !data?.listening
            && now - httpsAutoEnsureTriedAt > 60000
        ) {
            httpsAutoEnsureTriedAt = now;
            if (els.settingsHttpsStatus) {
                els.settingsHttpsStatus.textContent = 'HTTPS was down — starting automatically…';
            }
            return runHttpsEnsure(null, { quietFail: true, auto: true });
        }
        return data;
    } catch (err) {
        if (els.settingsHttpsStatus) {
            els.settingsHttpsStatus.textContent = err.message || 'Could not check HTTPS';
        }
        return null;
    }
}

async function runHttpsEnsure(button, opts = {}) {
    if (button) button.disabled = true;
    if (els.settingsHttpsStatus) els.settingsHttpsStatus.textContent = 'Starting HTTPS on port 8443…';
    try {
        const res = await fetch('/api/update.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'https_ensure' }),
        });
        const data = await parseJsonResponse(res);
        setHttpsStatusUi(data);
        if (data?.listening) {
            showToast(opts.auto ? 'HTTPS came back on port 8443' : 'HTTPS is up on port 8443', 'success');
            const url = data.https_url || `https://${location.hostname}:8443`;
            setUpdateResult(`HTTPS ready: ${url} — accept the certificate warning once`, 'success');
        } else {
            const err = data?.error || data?.message || 'HTTPS did not start';
            if (!opts.quietFail) {
                showToast(err, 'error');
                setUpdateResult(err, 'error');
            } else if (els.settingsHttpsStatus) {
                els.settingsHttpsStatus.textContent = err;
            }
        }
        return data;
    } catch (err) {
        if (!opts.quietFail) {
            showToast(err.message || 'HTTPS start failed', 'error');
            setUpdateResult(err.message || 'HTTPS start failed', 'error');
        } else if (els.settingsHttpsStatus) {
            els.settingsHttpsStatus.textContent = err.message || 'HTTPS start failed';
        }
        return null;
    } finally {
        if (button) button.disabled = false;
    }
}

async function runPanelRestart(button) {
    const confirmed = window.confirm(
        'Restart the panel service on this Pi?\n\n'
        + 'The page will disconnect briefly, then reload. '
        + 'This starts HTTPS :8443 and background agents again. '
        + 'It does not reboot the whole Raspberry Pi.',
    );
    if (!confirmed) return;
    if (button) button.disabled = true;
    if (els.settingsUpdateCheck) els.settingsUpdateCheck.disabled = true;
    if (els.settingsUpdateRun) els.settingsUpdateRun.disabled = true;
    if (els.settingsPiReboot) els.settingsPiReboot.disabled = true;
    setUpdateResult('Restarting panel…');
    showToast('Restarting panel', 'success');
    try {
        const res = await fetch('/api/update.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'restart', confirm: true }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Restart failed');
        setUpdateResult(data.message || 'Restart started. Waiting for the panel…', 'success');
        await waitForPanelRestart(90000, null);
    } catch (err) {
        if (isUpdateNetworkError(err)) {
            setUpdateResult('Panel is restarting… waiting for it to come back', 'success');
            try {
                await waitForPanelRestart(90000, null);
                return;
            } catch (waitErr) {
                setUpdateResult(waitErr.message || 'Panel did not come back', 'error');
                showToast(waitErr.message || 'Panel did not come back', 'error');
                return;
            }
        }
        setUpdateResult(err.message || 'Restart failed', 'error');
        showToast(err.message || 'Restart failed', 'error');
    } finally {
        if (els.settingsUpdateCheck) els.settingsUpdateCheck.disabled = false;
        if (els.settingsUpdateRun) els.settingsUpdateRun.disabled = false;
        if (els.settingsPanelRestart) els.settingsPanelRestart.disabled = false;
        if (els.settingsPiReboot) els.settingsPiReboot.disabled = false;
    }
}

async function runPiReboot(button) {
    const confirmed = window.confirm(
        'Reboot the whole Raspberry Pi?\n\n'
        + 'This is a full OS reboot (not Restart panel). '
        + 'The page will go offline for about a minute. '
        + 'Matter, Funnel, and all services come back after boot.',
    );
    if (!confirmed) return;
    const confirmedAgain = window.confirm('Really reboot the Pi now?');
    if (!confirmedAgain) return;
    if (button) button.disabled = true;
    if (els.settingsUpdateCheck) els.settingsUpdateCheck.disabled = true;
    if (els.settingsUpdateRun) els.settingsUpdateRun.disabled = true;
    if (els.settingsPanelRestart) els.settingsPanelRestart.disabled = true;
    setUpdateResult('Rebooting Pi…');
    showToast('Rebooting Pi', 'success');
    try {
        const res = await fetch('/api/update.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'reboot', confirm: true }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Reboot failed');
        setUpdateResult(data.message || 'Pi reboot started. Wait about a minute, then reload.', 'success');
        // Full reboot takes longer than a service restart.
        await waitForPanelRestart(180000, null);
    } catch (err) {
        if (isUpdateNetworkError(err)) {
            setUpdateResult('Pi is rebooting… waiting for it to come back', 'success');
            try {
                await waitForPanelRestart(180000, null);
                return;
            } catch (waitErr) {
                setUpdateResult(
                    (waitErr.message || 'Panel did not come back')
                    + ' — wait another minute and reload, or open the Pi on LAN :8080.',
                    'error',
                );
                showToast(waitErr.message || 'Panel did not come back', 'error');
                return;
            }
        }
        setUpdateResult(err.message || 'Reboot failed', 'error');
        showToast(err.message || 'Reboot failed', 'error');
    } finally {
        if (els.settingsUpdateCheck) els.settingsUpdateCheck.disabled = false;
        if (els.settingsUpdateRun) els.settingsUpdateRun.disabled = false;
        if (els.settingsPanelRestart) els.settingsPanelRestart.disabled = false;
        if (els.settingsPiReboot) els.settingsPiReboot.disabled = false;
    }
}

function cameraPicturesOpen() {
    const source = cameraLiveSource;
    return !!source && typeof source.send === 'function' && source.readyState === 1;
}

function applyLiveStatus(body) {
    let data = null;
    try {
        data = JSON.parse(body || '');
    } catch {
        return;
    }
    if (!data || !data.ok) return;
    hasStatusSnapshot = true;
    setError(null);
    if (data.card) {
        applyRobotCard(data);
        return;
    }
    updateStatus(data);
    applyPanelHealth(data, 0);
    updateCameraStatus(data.camera_state);
}

async function fetchStatus() {
    // Keep polling while Settings is open so Panel health updates and a stale
    // gateway banner can clear. Keep polling while a direction is held so the
    // map follows the robot; the agent answers this from its cache.
    // The pictures are on their own port, so this poll can finish while they are open.
    if (polling || mailPageOpen) return;
    if (Date.now() < commandQuietUntil) return;
    polling = true;
    if (statusAbort) {
        statusAbort.abort();
    }
    statusAbort = new AbortController();
    const { signal } = statusAbort;
    let timedOut = false;
    const timer = setTimeout(() => {
        timedOut = true;
        statusAbort.abort();
    }, 15000);
    const started = performance.now();
    try {
        const res = await fetch(`/api/status.php?st=${Date.now()}`, { signal, headers: clientTimezoneHeaders() });
        const data = await parseJsonResponse(res);
        const clientRttMs = Math.round(performance.now() - started);
        if (mailPageOpen) return;
        if (data.ok) {
            hasStatusSnapshot = true;
            setError(null);
            updateStatus(data);
            applyPanelHealth(data, clientRttMs);
            updateCameraStatus(data.camera_state);
        } else {
            applyHubFromStatus(data);
            applyPanelHealth(data, clientRttMs);
            applyYarboOfflineHint(data);
            updateVestaboardDashboard(data);
            // Valid JSON from the panel — clear sticky Funnel 504 banners.
            // Transient robot offline / miss cooldown is expected; do not nag forever.
            if (data.transient) {
                setError(null);
            } else {
                setError(data.error || 'Failed to fetch status');
            }
        }
    } catch (err) {
        if (mailPageOpen) return;
        if (err?.name === 'AbortError') {
            if (timedOut) {
                if (hasStatusSnapshot) {
                    setError(null);
                } else {
                    setError('Yarbo status timed out. Retrying…');
                    restoreVestaboardPreviewCache();
                }
            }
            return;
        }
        // Keep the last Vestaboard/grid snapshot — a gateway HTML 504 has no board payload.
        const msg = err.message || 'Network error';
        restoreVestaboardPreviewCache();
        if (isGatewayTimeoutError(msg) && hasStatusSnapshot) {
            setError(null);
            return;
        }
        setError(msg);
    } finally {
        clearTimeout(timer);
        polling = false;
    }
}

function cameraModeUrl(cameraId) {
    if (cameraMode === 'snapshot') {
        return `/api/camera_snapshot.php?camera=${encodeURIComponent(cameraId)}&t=${Date.now()}`;
    }
    return `/api/camera_stream.php?camera=${encodeURIComponent(cameraId)}`;
}

const CAMERA_VIEWS = { front: 'middle', left: 'left', right: 'right', rear: 'back' };
const CAMERA_ORDER_KEY = 'yarbo-camera-order';
const DEFAULT_CAMERA_ORDER = ['front', 'left', 'right', 'rear'];
const DEFAULT_CAMERAS = [
    { id: 'front', name: 'Front', view: 'middle' },
    { id: 'left', name: 'Left', view: 'left' },
    { id: 'right', name: 'Right', view: 'right' },
    { id: 'rear', name: 'Rear', view: 'back' },
];

function cameraOrder() {
    let saved = [];
    try {
        const raw = JSON.parse(localStorage.getItem(CAMERA_ORDER_KEY) || '[]');
        if (Array.isArray(raw)) {
            saved = raw.map(String).filter((id) => DEFAULT_CAMERA_ORDER.includes(id));
        }
    } catch {
        saved = [];
    }
    DEFAULT_CAMERA_ORDER.forEach((id) => {
        if (!saved.includes(id)) saved.push(id);
    });
    return saved;
}

function saveCameraOrder(order) {
    localStorage.setItem(CAMERA_ORDER_KEY, JSON.stringify(order));
}

function orderCameras(list) {
    const rank = new Map(cameraOrder().map((id, index) => [id, index]));
    return [...list].sort((a, b) => (rank.get(a.id) ?? 99) - (rank.get(b.id) ?? 99));
}

function placeCameraTiles() {
    cameraOrder().forEach((id, index) => {
        const tile = els.cameraGrid?.querySelector(`.camera-tile[data-camera="${id}"]`);
        if (tile) tile.dataset.slot = String(index);
    });
}

function bindCameraReorder() {
    const stage = document.getElementById('camera-stage');
    if (!stage || stage.dataset.reorderBound) return;
    stage.dataset.reorderBound = '1';
    let dragging = '';
    stage.addEventListener('dragstart', (event) => {
        const tile = event.target.closest?.('.camera-tile');
        if (!tile) return;
        dragging = tile.dataset.camera || '';
        event.dataTransfer?.setData('text/plain', dragging);
        if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
    });
    stage.addEventListener('dragover', (event) => {
        const tile = event.target.closest?.('.camera-tile');
        if (!tile || !dragging) return;
        event.preventDefault();
        stage.querySelectorAll('.camera-drop').forEach((el) => el.classList.remove('camera-drop'));
        if (tile.dataset.camera !== dragging) tile.classList.add('camera-drop');
    });
    stage.addEventListener('dragleave', (event) => {
        event.target.closest?.('.camera-tile')?.classList.remove('camera-drop');
    });
    stage.addEventListener('drop', (event) => {
        const tile = event.target.closest?.('.camera-tile');
        stage.querySelectorAll('.camera-drop').forEach((el) => el.classList.remove('camera-drop'));
        if (!tile || !dragging) return;
        event.preventDefault();
        const target = tile.dataset.camera || '';
        const fromId = dragging;
        dragging = '';
        if (!target || target === fromId) return;
        const order = cameraOrder();
        const from = order.indexOf(fromId);
        const to = order.indexOf(target);
        if (from < 0 || to < 0) return;
        order.splice(from, 1);
        order.splice(to, 0, fromId);
        saveCameraOrder(order);
        cameras = orderCameras(cameras);
        placeCameraTiles();
    });
    stage.addEventListener('dragend', () => {
        dragging = '';
        stage.querySelectorAll('.camera-drop').forEach((el) => el.classList.remove('camera-drop'));
    });
}
let cameraLiveSource = null;
let cameraFramesOpen = false;
let picturePauseDepth = 0;
let picturesSteppedAside = false;
let cameraLiveDecoders = {};
let cameraLiveCodec = {};
let cameraLiveRunning = false;
let cameraLiveSeen = new Set();
let cameraLivePoll = null;
let cameraLiveClock = 0;

function cameraAgoraView(camera) {
    return camera.view || CAMERA_VIEWS[camera.id] || camera.id;
}

function annexBNals(data) {
    const starts = [];
    for (let i = 0; i + 3 < data.length; i += 1) {
        if (data[i] === 0 && data[i + 1] === 0 && data[i + 2] === 1) {
            starts.push({ at: i + 3, mark: i });
            i += 2;
        } else if (i + 4 < data.length && data[i] === 0 && data[i + 1] === 0 && data[i + 2] === 0 && data[i + 3] === 1) {
            starts.push({ at: i + 4, mark: i });
            i += 3;
        }
    }
    return starts.map((start, index) => {
        const end = index + 1 < starts.length ? starts[index + 1].mark : data.length;
        return data.subarray(start.at, end);
    }).filter((nal) => nal.length > 0);
}

function nalsToAvcc(nals) {
    let size = 0;
    nals.forEach((nal) => {
        size += 4 + nal.length;
    });
    const out = new Uint8Array(size);
    let offset = 0;
    nals.forEach((nal) => {
        out[offset] = (nal.length >>> 24) & 255;
        out[offset + 1] = (nal.length >>> 16) & 255;
        out[offset + 2] = (nal.length >>> 8) & 255;
        out[offset + 3] = nal.length & 255;
        out.set(nal, offset + 4);
        offset += 4 + nal.length;
    });
    return out;
}

function avcCDescription(sps, pps) {
    const description = new Uint8Array(11 + sps.length + pps.length);
    description[0] = 1;
    description[1] = sps[1];
    description[2] = sps[2];
    description[3] = sps[3];
    description[4] = 0xff;
    description[5] = 0xe1;
    description[6] = (sps.length >> 8) & 255;
    description[7] = sps.length & 255;
    description.set(sps, 8);
    let offset = 8 + sps.length;
    description[offset] = 1;
    description[offset + 1] = (pps.length >> 8) & 255;
    description[offset + 2] = pps.length & 255;
    description.set(pps, offset + 3);
    return description;
}

function cameraPictureUrl() {
    if (location.protocol === 'https:' && location.port) {
        // LAN/panel HTTPS (usually :8443): pictures are on the next port so
        // drive and status keep their own connections on the panel port.
        const port = Number(location.port) + 1;
        if (port > 0) {
            return `https://${location.hostname}:${port}/api/camera_live.php?action=frames`;
        }
    }
    // Funnel / https without a port: same origin. The panel HTTPS proxy
    // bridges this to the local picture process.
    return '/api/camera_live.php?action=frames';
}

function closeCameraFrames() {
    cameraFramesOpen = false;
    if (cameraCommandSocket) {
        const socket = cameraCommandSocket;
        cameraCommandSocket = null;
        try {
            socket.close();
        } catch {
            /* the quiet connection was already closing */
        }
    }
    if (cameraLiveSource) {
        cameraLiveSource.close();
        cameraLiveSource = null;
    }
    Object.values(cameraLiveDecoders).forEach((decoder) => {
        try {
            decoder.close();
        } catch {
            /* already closed */
        }
    });
    cameraLiveDecoders = {};
    cameraLiveCodec = {};
    cameraLiveSeen = new Set();
}

function stopCameraLivePoll() {
    if (cameraLivePoll) {
        clearInterval(cameraLivePoll);
        cameraLivePoll = null;
    }
}

function paintCameraFrame(view, frame) {
    const canvas = document.querySelector(`canvas[data-camera-view="${view}"]`);
    if (!canvas) {
        frame.close();
        return;
    }
    const ctx = canvas.getContext('2d');
    if (canvas.width !== frame.displayWidth || canvas.height !== frame.displayHeight) {
        canvas.width = frame.displayWidth;
        canvas.height = frame.displayHeight;
    }
    ctx.drawImage(frame, 0, 0);
    frame.close();
    markCameraTileOnline(view);
}

function markCameraTileOnline(view) {
    const firstPicture = !cameraLiveSeen.has(view);
    cameraLiveSeen.add(view);
    const tile = document.querySelector(`.camera-tile[data-camera-view="${view}"]`);
    const badge = tile?.querySelector('.camera-status');
    if (badge && badge.textContent !== 'Online') {
        badge.textContent = 'Online';
        badge.className = 'camera-status online';
    }
    if (els.cameraAlert) els.cameraAlert.classList.add('hidden');
    if (firstPicture && typeof updateControllerTile === 'function') updateControllerTile();
}

function ensureCameraDecoder(view, sps, pps) {
    if (cameraLiveDecoders[view]) return cameraLiveDecoders[view];
    const codec = `avc1.${[sps[1], sps[2], sps[3]].map((byte) => byte.toString(16).padStart(2, '0')).join('')}`;
    const decoder = new VideoDecoder({
        output: (frame) => paintCameraFrame(view, frame),
        error: () => {
            delete cameraLiveDecoders[view];
        },
    });
    decoder.configure({
        codec,
        description: avcCDescription(sps, pps),
        optimizeForLatency: true,
    });
    cameraLiveDecoders[view] = decoder;
    return decoder;
}

const cameraFrameQueue = [];
let cameraFrameDrain = false;

function enqueueCameraFrame(event) {
    if (!event || !event.view) return;
    cameraFrameQueue.push(event);
    // Decoding every picture inside the socket callback blocked presses.
    // Keep a short queue and decode between turns so a direction can be sent.
    if (cameraFrameQueue.length > 16) {
        cameraFrameQueue.splice(0, cameraFrameQueue.length - 8);
    }
    if (!cameraFrameDrain) drainCameraFrames();
}

function drainCameraFrames() {
    const event = cameraFrameQueue.shift();
    if (!event) {
        cameraFrameDrain = false;
        return;
    }
    cameraFrameDrain = true;
    try {
        decodeCameraFrame(event);
    } catch {
        /* one bad picture must not swallow the next press */
    }
    setTimeout(drainCameraFrames, 0);
}

function decodeCameraFrame(event) {
    if (!event || !event.view || !event.d) return;
    const binary = Uint8Array.from(atob(event.d), (char) => char.charCodeAt(0));
    const nals = annexBNals(binary);
    const sps = nals.find((nal) => (nal[0] & 0x1f) === 7);
    const pps = nals.find((nal) => (nal[0] & 0x1f) === 8);
    if (sps && pps) {
        const sig = `${sps[1] || 0}.${sps[2] || 0}.${sps[3] || 0}.${sps.length}.${pps.length}`;
        const previous = cameraLiveCodec[event.view];
        if (!previous || previous.sig !== sig) {
            if (cameraLiveDecoders[event.view]) {
                try {
                    cameraLiveDecoders[event.view].close();
                } catch {
                    /* already closed */
                }
                delete cameraLiveDecoders[event.view];
            }
            cameraLiveCodec[event.view] = { sps, pps, sig };
        }
    }
    const known = cameraLiveCodec[event.view];
    if (!known) return;
    const picture = nals.filter((nal) => ![7, 8, 9].includes(nal[0] & 0x1f));
    if (!picture.length) return;
    const key = Boolean(event.k) || picture.some((nal) => (nal[0] & 0x1f) === 5);
    if (!cameraLiveDecoders[event.view] && !key) return;
    const decoder = ensureCameraDecoder(event.view, known.sps, known.pps);
    if (!decoder || decoder.state === 'closed') return;
    cameraLiveClock += 33333;
    decoder.decode(new EncodedVideoChunk({
        type: key ? 'key' : 'delta',
        timestamp: cameraLiveClock,
        data: nalsToAvcc(picture),
    }));
}

let cameraCommandSeq = 0;
let driveClickAt = 0;
let driveHttpPulseBusy = false;

function eventEpochMs(event) {
    const stamp = Number(event && event.timeStamp);
    if (!Number.isFinite(stamp) || stamp <= 0) return Date.now();
    const origin = performance.timeOrigin || (Date.now() - performance.now());
    return Math.round(stamp > 1e12 ? stamp : origin + stamp);
}
const cameraCommandWaiters = new Map();
let cameraCommandSocket = null;
let commandSocketMisses = 0;

function cameraControlsOpen() {
    const source = cameraCommandSocket;
    return !!source && typeof source.send === 'function' && source.readyState === 1;
}

// The picture connection is on its own port and that proxy throws away
// anything the page sends, so a press there never reached the robot.
function commandTransport() {
    if (cameraControlsOpen()) return cameraCommandSocket;
    return null;
}

function driveTransport() {
    if (cameraControlsOpen()) return cameraCommandSocket;
    return null;
}

function failCameraCommands(err) {
    cameraCommandWaiters.forEach((waiter) => waiter.reject(err));
    cameraCommandWaiters.clear();
}

function driveSocketSend(payload) {
    const socket = driveTransport();
    if (!socket || socket.readyState !== 1) return false;
    try {
        const body = { ...(payload || {}), via: 'socket' };
        socket.send(JSON.stringify({
            op: 'drive',
            id: ++cameraCommandSeq,
            json: body,
        }));
        return true;
    } catch {
        return false;
    }
}

function ensureControlsSocket(waitMs = 800) {
    return new Promise((resolve) => {
        if (cameraControlsOpen()) {
            resolve(true);
            return;
        }
        // Funnel never keeps the controls socket. Do not wait a second for it —
        // go straight to HTTP with pictures stepped aside.
        if (isFunnelOrigin() || location.protocol !== 'https:' || typeof WebSocket !== 'function') {
            resolve(false);
            return;
        }
        attachCommandSocket(() => resolve(cameraControlsOpen()));
        const started = Date.now();
        const poll = setInterval(() => {
            if (cameraControlsOpen()) {
                clearInterval(poll);
                resolve(true);
                return;
            }
            if (Date.now() - started >= waitMs) {
                clearInterval(poll);
                resolve(cameraControlsOpen());
            }
        }, 50);
    });
}

function driveHttpSend(payload, { keepalive = true, timeoutMs = 2500 } = {}) {
    const body = { ...(payload || {}), via: 'http' };
    const controller = typeof AbortController === 'function' && !keepalive ? new AbortController() : null;
    const timer = controller ? setTimeout(() => controller.abort(), timeoutMs) : null;
    return fetch('/api/drive.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
        keepalive: !!keepalive,
        signal: controller ? controller.signal : undefined,
    }).then((res) => {
        if (timer) clearTimeout(timer);
        return parseJsonResponse(res);
    }).catch((err) => {
        if (timer) clearTimeout(timer);
        throw err;
    });
}

function cameraSocketRequest(path, body, timeoutMs = 12000) {
    return new Promise((resolve, reject) => {
        const preferDrive = path.endsWith('drive.php');
        const socket = preferDrive ? (driveTransport() || commandTransport()) : commandTransport();
        if (!socket) {
            reject(new Error('The robot did not answer. Press it again.'));
            return;
        }
        const id = ++cameraCommandSeq;
        const timedOut = new Error(path.endsWith('drive.php')
            ? 'Drive did not answer. Hold the direction again.'
            : 'The robot did not answer. Press it again.');
        timedOut.name = 'TimeoutError';
        const timer = setTimeout(() => {
            cameraCommandWaiters.delete(id);
            reject(timedOut);
        }, timeoutMs);
        cameraCommandWaiters.set(id, {
            resolve: (event) => {
                clearTimeout(timer);
                resolve(event);
            },
            reject: (err) => {
                clearTimeout(timer);
                reject(err);
            },
        });
        const message = { op: path.endsWith('drive.php') ? 'drive' : 'command', id };
        try {
            if (message.op === 'drive') message.json = JSON.parse(body || '{}');
            else message.body = body || '';
            socket.send(JSON.stringify(message));
        } catch (err) {
            cameraCommandWaiters.delete(id);
            clearTimeout(timer);
            reject(err);
        }
    });
}

async function postPanelJson(path, init) {
    // Connect, Dock and the lights are ordinary requests on the panel port.
    // The pictures are on their own port, so this does not close them.
    const res = await fetch(path, init);
    return parseJsonResponse(res);
}

function pictureSocketUrl() {
    const page = cameraPictureUrl();
    if (page.startsWith('https://')) return `wss://${page.slice('https://'.length)}`;
    if (page.startsWith('http://')) return `ws://${page.slice('http://'.length)}`;
    const scheme = location.protocol === 'https:' ? 'wss:' : 'ws:';
    return `${scheme}//${location.host}${page}`;
}

function attachCameraSocket() {
    // Pictures use the next port, so Connect and a direction can finish on this one.
    const url = pictureSocketUrl();
    const socket = new WebSocket(url);
    cameraLiveSource = socket;
    socket.onmessage = (message) => {
        let event;
        try {
            event = JSON.parse(message.data);
        } catch {
            return;
        }
        if (event && event.op === 'reply') {
            const waiter = cameraCommandWaiters.get(event.id);
            if (!waiter) return;
            cameraCommandWaiters.delete(event.id);
            waiter.resolve(event);
            return;
        }
        if (event && event.op === 'status') {
            applyLiveStatus(event.body);
            return;
        }
        enqueueCameraFrame(event);
    };
    socket.onclose = () => {
        if (cameraLiveSource !== socket) return;
        cameraLiveSource = null;
        if (!cameraFramesOpen || picturePauseDepth > 0) return;
        if (cameraLiveSeen.size === 0 && url.startsWith('wss://') && !url.includes(`//${location.host}/`)) {
            if (els.cameraAlert) {
                const origin = url.slice(0, url.indexOf('/api')).replace(/^wss:/, 'https:');
                els.cameraAlert.textContent = `Open ${origin} once, allow the certificate, then press Start live view again.`;
                els.cameraAlert.classList.remove('hidden');
            }
        }
        setTimeout(() => attachCameraStream(), 300);
    };
}

function isFunnelOrigin() {
    // Tailscale Funnel / https://host with no :8443 — WebSockets for controls
    // do not stay open, and each retry was queuing HTTP that blocked drive.
    return location.protocol === 'https:' && !location.port;
}

function commandSocketUrl() {
    const scheme = location.protocol === 'https:' ? 'wss:' : 'ws:';
    return `${scheme}//${location.host}/api/camera_live.php?action=controls`;
}

function reportControlsSocket(event, detail) {
    // Do not POST to the panel. On Funnel those probes sat in Chrome's queue
    // for minutes and delayed every real direction.
    try {
        console.warn('[yarbo] controls socket', event, detail || '');
    } catch {
        /* ignore */
    }
}

function attachCommandSocket(onReady) {
    // This connection carries a direction. The pictures open on their own.
    // Waiting for this socket left the tiles on "waiting" when it did not finish.
    if (isFunnelOrigin()) {
        // Funnel closes this socket immediately. Do not open or retry it.
        if (typeof onReady === 'function') onReady();
        return null;
    }
    if (cameraCommandSocket && (cameraCommandSocket.readyState === 0 || cameraCommandSocket.readyState === 1)) {
        if (typeof onReady === 'function' && cameraCommandSocket.readyState === 1) onReady();
        return cameraCommandSocket;
    }
    if (commandSocketMisses >= 5) {
        if (typeof onReady === 'function') onReady();
        return null;
    }
    const url = commandSocketUrl();
    let socket;
    try {
        socket = new WebSocket(url);
    } catch (err) {
        reportControlsSocket('error', err && err.message);
        commandSocketMisses += 1;
        if (typeof onReady === 'function') onReady();
        return null;
    }
    cameraCommandSocket = socket;
    let opened = false;
    socket.onopen = () => {
        opened = true;
        commandSocketMisses = 0;
        if (typeof onReady === 'function') onReady();
    };
    socket.onmessage = (message) => {
        let event;
        try {
            event = JSON.parse(message.data);
        } catch {
            return;
        }
        if (event && event.op === 'status') {
            applyLiveStatus(event.body);
            return;
        }
        if (!event || event.op !== 'reply') return;
        const waiter = cameraCommandWaiters.get(event.id);
        if (!waiter) return;
        cameraCommandWaiters.delete(event.id);
        waiter.resolve(event);
    };
    socket.onclose = () => {
        failCameraCommands(new Error('Picture connection closed'));
        if (cameraCommandSocket !== socket) return;
        cameraCommandSocket = null;
        if (!opened) {
            commandSocketMisses += 1;
            if (commandSocketMisses <= 3) {
                reportControlsSocket('close', url);
            }
            if (commandSocketMisses >= 3 && typeof onReady === 'function' && !cameraLiveSource) onReady();
        }
        if (!cameraFramesOpen) return;
        const again = cameraLiveSource ? undefined : onReady;
        setTimeout(() => {
            if (!cameraFramesOpen || cameraCommandSocket) return;
            attachCommandSocket(again);
        }, 400);
    };
    return socket;
}

function attachCameraStream() {
    if (!cameraFramesOpen || cameraLiveSource || picturePauseDepth > 0) return;
    // A held direction used to keep the pictures closed. The direction goes
    // out on the quiet connection, so the view stays up.
    if (driveActive && picturesSteppedAside) return;
    if (location.protocol === 'https:' && location.port && typeof WebSocket === 'function') {
        attachCameraSocket();
        return;
    }
    const url = cameraPictureUrl();
    const source = new EventSource(url);
    cameraLiveSource = source;
    source.onmessage = (message) => {
        try {
            enqueueCameraFrame(JSON.parse(message.data));
        } catch {
            /* ignore a bad picture packet */
        }
    };
    source.onerror = () => {
        if (cameraLiveSource !== source || source.readyState !== EventSource.CLOSED) return;
        cameraLiveSource = null;
        if (cameraLiveSeen.size > 0) {
            attachCameraStream();
            return;
        }
        if (!url.startsWith('https://')) return;
        cameraFramesOpen = false;
        if (!els.cameraAlert) return;
        const origin = url.slice(0, url.indexOf('/api'));
        els.cameraAlert.textContent = `Open ${origin} once, allow the certificate, then press Start live view again.`;
        els.cameraAlert.classList.remove('hidden');
    };
}

async function suspendPictures() {
    picturePauseDepth += 1;
    const source = cameraLiveSource;
    if (picturePauseDepth !== 1 || !source) return;
    // Close the picture stream so an HTTP press can use a Chrome connection.
    // The controls socket (when open) keeps drive off that limit; this path
    // is for when that socket did not connect.
    cameraLiveSource = null;
    try {
        source.close();
    } catch {
        /* already closed */
    }
    await new Promise((resolve) => setTimeout(resolve, 100));
}

function resumePictures() {
    picturePauseDepth = Math.max(0, picturePauseDepth - 1);
    if (picturePauseDepth > 0) return;
    if (driveActive && picturesSteppedAside) return;
    attachCameraStream();
}

async function stepPicturesAside() {
    // Safari will not finish a direction beside an open picture stream when
    // neither socket can take it. Step the pictures aside, send, then open
    // them again when the finger lifts.
    if (picturesSteppedAside) return;
    picturesSteppedAside = true;
    const source = cameraLiveSource;
    cameraLiveSource = null;
    if (source) {
        try {
            source.close();
        } catch {
            /* already closed */
        }
    }
    await new Promise((resolve) => setTimeout(resolve, 80));
}

function restorePicturesAfterDrive() {
    if (!picturesSteppedAside) return;
    picturesSteppedAside = false;
    if (cameraFramesOpen && !cameraLiveSource && picturePauseDepth === 0) attachCameraStream();
}

function openCameraFrames() {
    closeCameraFrames();
    cameraFramesOpen = true;
    commandSocketMisses = 0;
    // LAN HTTPS: quiet controls socket. Funnel cannot keep it open.
    if (!isFunnelOrigin()) attachCommandSocket();
    attachCameraStream();
}

function setCameraLiveButtons(running) {
    const start = document.getElementById('camera-live-start');
    const stop = document.getElementById('camera-live-stop');
    if (start) start.disabled = running;
    if (stop) stop.disabled = !running;
}

function applyCameraLiveStatus(data) {
    const message = data?.message || '';
    const views = data?.views || {};
    let anyLive = cameraLiveSeen.size > 0;
    document.querySelectorAll('.camera-tile').forEach((tile) => {
        const view = tile.dataset.cameraView;
        const slot = views[view];
        if (!slot && !cameraLiveSeen.has(view)) return;
        const badge = tile.querySelector('.camera-status');
        if (!badge) return;
        const live = cameraLiveSeen.has(view);
        if (live) {
            anyLive = true;
            badge.textContent = 'Online';
            badge.className = 'camera-status online';
            return;
        }
        badge.textContent = data.state === 'live' ? 'waiting' : 'off';
        badge.className = 'camera-status';
    });
    if (els.cameraAlert) {
        if (anyLive || !message || data?.state === 'stopped') {
            els.cameraAlert.classList.add('hidden');
        } else if (data?.state && data.state !== 'stopped') {
            els.cameraAlert.textContent = message;
            els.cameraAlert.classList.remove('hidden');
        }
    }
    if (data?.state === 'stopped' || data?.state === 'error') {
        cameraLiveRunning = false;
        closeCameraFrames();
        stopCameraLivePoll();
        setCameraLiveButtons(false);
        releaseDriveIfBlind();
        updateControllerGatedControls();
        if (message) showToast(message, data.state === 'error' ? 'error' : 'success');
    } else if (typeof updateControllerGatedControls === 'function') {
        updateControllerGatedControls();
    }
}

async function pollCameraLive() {
    if (cameraPicturesOpen()) return;
    try {
        const res = await fetch('/api/camera_live.php?action=status', { cache: 'no-store' });
        const data = await res.json();
        if (data.state === 'live' && cameraLiveRunning && !cameraFramesOpen) {
            openCameraFrames();
        }
        applyCameraLiveStatus(data);
    } catch {
        /* the next poll retries */
    }
}

async function startCameraLive(button) {
    if (!window.isSecureContext) {
        showToast(`Open https://${location.hostname}:8443 to watch live video`, 'error');
        return;
    }
    if (typeof VideoDecoder === 'undefined') {
        showToast('This browser cannot show the cameras. Use Chrome or Edge.', 'error');
        return;
    }
    if (button) button.disabled = true;
    try {
        const res = await fetch('/api/camera_live.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'start' }),
        });
        const data = await res.json();
        if (!data.ok) throw new Error(data.error || 'Could not start live view');
        cameraLiveRunning = true;
        setCameraLiveButtons(true);
        if (cameraMode !== 'stream') {
            const liveRadio = document.querySelector('input[name="camera-mode"][value="stream"]');
            if (liveRadio) liveRadio.checked = true;
            cameraMode = 'stream';
        }
        renderCameras();
        stopCameraLivePoll();
        await pollCameraLive();
        cameraLivePoll = setInterval(pollCameraLive, 2000);
        showToast(data.message || 'Starting live view', 'success');
    } catch (err) {
        setCameraLiveButtons(false);
        showToast(err.message || 'Could not start live view', 'error');
    }
}

async function stopCameraLive(button) {
    if (button) button.disabled = true;
    cameraLiveRunning = false;
    releaseDriveIfBlind();
    updateControllerGatedControls();
    closeCameraFrames();
    stopCameraLivePoll();
    try {
        await fetch('/api/camera_live.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'stop' }),
        });
        showToast('Stopping live view. This also stops Smart Vision in the phone app.', 'success');
    } catch (err) {
        showToast(err.message || 'Could not stop live view', 'error');
    } finally {
        setCameraLiveButtons(false);
    }
}

function cameraTileHead(camera) {
    return `<span class="camera-drag" draggable="true" title="Drag onto another camera to move it">⋮⋮ ${camera.name}</span>`;
}

function renderCameras() {
    if (!els.cameraGrid) return;
    if (!cameras.length) {
        cameras = DEFAULT_CAMERAS.map((camera) => ({ ...camera }));
    }
    cameras = orderCameras(cameras);
    bindCameraReorder();

    if (cameraMode === 'stream') {
        if (cameraLiveRunning && els.cameraGrid.querySelector('canvas')) {
            placeCameraTiles();
            return;
        }
        els.cameraGrid.innerHTML = cameras.map((camera) => {
            const view = cameraAgoraView(camera);
            return `
                <article class="camera-tile" data-camera="${camera.id}" data-camera-view="${view}">
                    <div class="camera-head">
                        ${cameraTileHead(camera)}
                        <span class="camera-status">off</span>
                    </div>
                    <div class="camera-viewport">
                        <canvas data-camera="${camera.id}" data-camera-view="${view}"></canvas>
                    </div>
                </article>
            `;
        }).join('');
        placeCameraTiles();
        return;
    }

    if (!streamsAvailable) {
        els.cameraGrid.innerHTML = cameras.map((camera) => {
            const statusClass = camera.online === true ? 'online' : camera.online === false ? 'offline' : '';
            const statusText = camera.online === true ? 'online' : camera.online === false ? 'offline' : 'unknown';
            return `
                <article class="camera-tile" data-camera="${camera.id}">
                    <div class="camera-head">
                        ${cameraTileHead(camera)}
                        <span class="camera-status ${statusClass}">${statusText}</span>
                    </div>
                    <div class="camera-viewport has-error">
                        <div class="camera-error">Stream unavailable.<br>RTSP not reachable on this host.</div>
                    </div>
            </article>
        `;
        }).join('');
        placeCameraTiles();
        return;
    }

    els.cameraGrid.innerHTML = cameras.map((camera) => {
        const statusClass = camera.online === true ? 'online' : camera.online === false ? 'offline' : '';
        const statusText = camera.online === true ? 'online' : camera.online === false ? 'offline' : 'unknown';
        return `
            <article class="camera-tile" data-camera="${camera.id}">
                <div class="camera-head">
                    ${cameraTileHead(camera)}
                    <span class="camera-status ${statusClass}">${statusText}</span>
                </div>
                <div class="camera-viewport">
                    <img src="${cameraModeUrl(camera.id)}" alt="${camera.name} camera" loading="lazy"
                         onerror="this.closest('.camera-viewport').classList.add('has-error'); this.insertAdjacentHTML('afterend','<div class=\\'camera-error\\'>Could not load stream</div>'); this.remove();">
                </div>
            </article>
        `;
    }).join('');
    placeCameraTiles();
}

function updateCameraStatus(cameraState) {
    if (!cameraState || !cameras.length) return;

    const stateKeys = {
        front: 'cam_m_state',
        left: 'cam_l_state',
        right: 'cam_r_state',
        rear: 'cam_b_state',
    };

    cameras = cameras.map((camera) => ({
        ...camera,
        online: stateKeys[camera.id]
            ? Number(cameraState[stateKeys[camera.id]] ?? 0) === 1
            : camera.online,
    }));

    // cam_*_state is the obstacle camera, not the live picture. While live
    // view is running, the badges come from encoded frame counts.
    if (cameraLiveRunning) return;

    document.querySelectorAll('.camera-tile').forEach((tile) => {
        const id = tile.dataset.camera;
        const stateKey = stateKeys[id];
        if (!stateKey) return;
        const online = Number(cameraState[stateKey] ?? 0) === 1;
        const badge = tile.querySelector('.camera-status');
        badge.textContent = online ? 'online' : 'offline';
        badge.className = `camera-status ${online ? 'online' : 'offline'}`;
    });
}

function refreshSnapshotImages() {
    if (cameraMode !== 'snapshot') return;
    document.querySelectorAll('.camera-tile img').forEach((img) => {
        const url = new URL(img.src, window.location.origin);
        url.searchParams.set('t', String(Date.now()));
        img.src = url.toString();
    });
}

function setCameraMode(mode) {
    cameraMode = mode;
    if (mode !== 'stream') {
        closeCameraFrames();
    }
    renderCameras();
    if (mode === 'stream' && cameraLiveRunning) {
        openCameraFrames();
    }
    clearInterval(snapshotTimer);
    if (mode === 'snapshot') {
        snapshotTimer = setInterval(refreshSnapshotImages, SNAPSHOT_INTERVAL_MS);
    }
}

async function loadCameras() {
    try {
        const res = await fetch('/api/cameras.php');
        const data = await res.json();
        if (!data.ok) {
            renderCameras();
            return;
        }
        cameras = Array.isArray(data.cameras) && data.cameras.length ? data.cameras : DEFAULT_CAMERAS.map((camera) => ({ ...camera }));
        streamsAvailable = Boolean(data.ports_open);
        if (!cameraLiveRunning) {
            if (data.message) {
                els.cameraAlert.textContent = data.message;
                els.cameraAlert.classList.remove('hidden');
            } else {
                els.cameraAlert.classList.add('hidden');
            }
        }
        const setup = document.getElementById('camera-setup');
        if (data.setup && !streamsAvailable) {
            setup.innerHTML = Object.values(data.setup)
                .map((step) => `<li>${step}</li>`)
                .join('');
            setup.classList.remove('hidden');
        } else {
            setup.classList.add('hidden');
        }
        renderCameras();
        if (streamsAvailable && cameraMode === 'snapshot') {
            snapshotTimer = setInterval(refreshSnapshotImages, SNAPSHOT_INTERVAL_MS);
        }
    } catch {
        els.cameraGrid.innerHTML = '<p class="camera-placeholder">Could not load camera config.</p>';
    }
}

function noteDriveReply(event, enterManual) {
    let data = null;
    try {
        data = JSON.parse(event.body || '');
    } catch {
        data = null;
    }
    if (!data) return;
    if (!data.ok) {
        showToast(data.error || 'Drive command failed', 'error');
        if (els.driveStatus) els.driveStatus.textContent = 'Error';
        return;
    }
    if (data.warning && !sessionStorage.getItem('yarbo_drive_dock_warn')) {
        sessionStorage.setItem('yarbo_drive_dock_warn', '1');
        showToast(data.warning, 'error');
    }
    if (enterManual) manualModeEntered = true;
}

async function fetchDrive(linear, angular, enterManual, meta = null) {
    const body = { linear, angular, enter_manual: enterManual };
    if (meta && typeof meta === 'object') {
        if (meta.why) body.why = String(meta.why).slice(0, 40);
        if (meta.pointer) body.pointer = String(meta.pointer).slice(0, 16);
        if (meta.st) body.st = meta.st;
    }
    body.ft = Date.now();
    // Prefer the picture/control socket so drive is not queued behind HTTP
    // picture and status requests (browser connection limit with live view).
    if (driveTransport()) {
        try {
            const event = await cameraSocketRequest(
                '/api/drive.php',
                JSON.stringify(body),
                Math.abs(linear) > 1e-6 || Math.abs(angular) > 1e-6 ? 4000 : 6000,
            );
            if (event && typeof event.body === 'string') {
                try {
                    return JSON.parse(event.body);
                } catch {
                    /* fall through */
                }
            }
            if (event && event.json && typeof event.json === 'object') return event.json;
            if (event && event.status >= 200 && event.status < 300) {
                return { ok: true, linear, angular, hold_controller: holdController };
            }
        } catch {
            /* fall through to HTTP */
        }
    }
    const res = await fetch('/api/drive.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
    });
    return parseJsonResponse(res);
}

async function sendDrive(linear, angular, enterManual = false, meta = null) {
    // A held direction is an ordinary request and leaves the pictures open.
    // The agent streams the speed to the robot until the finger comes up.
    const done = linear === 0 && angular === 0;
    try {
        const data = await fetchDrive(linear, angular, enterManual, meta);
        if (done) restorePicturesAfterDrive();
        if (!data.ok) {
            if (data.needs_controller) {
                stopDriveLoop();
                applyControllerStateFromStatus(data);
                updateControllerTile();
            }
            showToast(data.error || 'Drive command failed', 'error');
            if (els.driveStatus) els.driveStatus.textContent = 'Error';
            return false;
        }
        if (data.warning && !sessionStorage.getItem('yarbo_drive_dock_warn')) {
            sessionStorage.setItem('yarbo_drive_dock_warn', '1');
            showToast(data.warning, 'error');
        }
        if (enterManual) manualModeEntered = true;
        return true;
    } catch (err) {
        if (done) restorePicturesAfterDrive();
        showToast((err && err.message) || 'Network error', 'error');
        if (els.driveStatus) els.driveStatus.textContent = 'Error';
        return false;
    }
}

async function flushDriveQueue() {
    if (driveInFlight) return;
    driveInFlight = true;
    const gen = driveReleaseGen;
    try {
        while (pendingDrive) {
            // A release must cancel holds that were queued before the finger came up.
            // Those leftovers were restarting motion after stop, so the robot only
            // twitched when Disconnect ran.
            if (gen !== driveReleaseGen) {
                pendingDrive = null;
                break;
            }
            const next = pendingDrive;
            pendingDrive = null;
            const moving = Math.abs(next.linear) > 1e-6 || Math.abs(next.angular) > 1e-6;
            if (moving && !driveActive) continue;
            await sendDrive(next.linear, next.angular, next.enterManual, next.meta || null);
        }
    } finally {
        driveInFlight = false;
        if (pendingDrive && gen === driveReleaseGen) {
            flushDriveQueue();
        }
    }
}

function sendDrivePulse(linear, angular, meta = null) {
    if (!driveActive) return;
    const payload = {
        linear,
        angular,
        enter_manual: !manualModeEntered,
    };
    if (meta && typeof meta === 'object') {
        if (meta.why) payload.why = String(meta.why).slice(0, 40);
        if (meta.pointer) payload.pointer = String(meta.pointer).slice(0, 16);
    }
    payload.st = Date.now();
    if (driveSocketSend(payload)) return;
    // One HTTP pulse at a time. Firing every 400ms while Funnel was busy
    // filled Chrome's queue; they all arrived together on Disconnect.
    if (driveHttpPulseBusy) return;
    driveHttpPulseBusy = true;
    driveHttpSend(payload, { keepalive: false, timeoutMs: 5000 })
        .catch(() => {})
        .finally(() => { driveHttpPulseBusy = false; });
}

function driveLabel(direction) {
    return {
        forward: 'Forward',
        backward: 'Backward',
        left: 'Turning left',
        right: 'Turning right',
        stop: 'Stopped',
    }[direction] || 'Driving';
}

function stopDriveLoop() {
    clearInterval(driveInterval);
    driveInterval = null;
    driveActive = false;
    driveBlindSince = 0;
    document.querySelectorAll('.btn-drive.active').forEach((btn) => btn.classList.remove('active'));
}

async function stopDriveIfHeld() {
    pendingDrive = null;
    driveReleaseGen += 1;
    if (driveReleaseTimer) {
        clearTimeout(driveReleaseTimer);
        driveReleaseTimer = null;
    }
    drivePointerId = null;
    drivePointerType = '';
    driveMouseButtons = 0;
    if (!driveActive) return;
    stopDriveLoop();
    if (els.driveStatus) els.driveStatus.textContent = 'Ready';
    await sendDrive(0, 0, false, { why: 'force-stop', pointer: 'none' });
}

async function startDrive(direction, button) {
    const vector = DRIVE_VECTORS[direction];
    if (!vector) return;

    if (!cameraStreamLive()) {
        showToast('Start live view and wait for a picture before driving', 'error');
        if (els.driveStatus) els.driveStatus.textContent = 'Live view required';
        return;
    }
    if (!isControllerLive()) {
        showToast('Press Connect first, then click a direction', 'error');
        if (els.driveStatus) els.driveStatus.textContent = 'Connect first';
        return;
    }
    if (!sessionStorage.getItem('yarbo_drive_ack')) {
        sessionStorage.setItem('yarbo_drive_ack', '1');
        setTimeout(() => {
            showToast('Manual drive can move the robot immediately — click Stop or the same direction to halt.', 'error');
        }, 400);
    }

    if (driveReleaseTimer) {
        clearTimeout(driveReleaseTimer);
        driveReleaseTimer = null;
    }
    pendingDrive = null;
    driveReleaseGen += 1;
    drivePressAt = Date.now();
    driveDirection = direction;
    stopDriveLoop();
    driveActive = true;
    driveBlindSince = 0;
    button.classList.add('active');
    if (els.driveStatus) {
        els.driveStatus.textContent = `${driveLabel(direction)} — click again or Stop`;
    }
    if (typeof updateControllerTile === 'function') updateControllerTile();

    // Prefer the quiet controls socket. A parallel HTTP press used to sit in
    // Chrome for ~15s and then arrive with the stop on Disconnect.
    const pressPayload = {
        linear: vector.linear,
        angular: vector.angular,
        enter_manual: !manualModeEntered,
        why: 'press',
        pointer: drivePointerType || 'click',
        ct: driveClickAt,
        st: Date.now(),
    };
    const socketReady = await ensureControlsSocket(cameraStreamLive() ? 1000 : 0);
    if (socketReady && driveSocketSend(pressPayload)) {
        if (els.driveStatus) {
            els.driveStatus.textContent = `${driveLabel(direction)} — controls socket`;
        }
    } else {
        if (els.driveStatus) {
            els.driveStatus.textContent = `${driveLabel(direction)} — HTTP`;
        }
        // Controls socket did not connect. Close the picture stream so Chrome
        // has a free slot to the panel — otherwise the press sits ~15s and
        // arrives with Disconnect.
        await stepPicturesAside();
        noteCommandQuiet(30000);
        if (statusAbort) {
            try { statusAbort.abort(); } catch { /* ignore */ }
        }
        polling = false;
        // Let Chrome and Funnel drop the picture connection before the press.
        await new Promise((resolve) => setTimeout(resolve, 350));
        driveHttpSend(pressPayload, { keepalive: false, timeoutMs: 8000 }).then((data) => {
            if (!driveActive) return;
            if (data && data.needs_controller) {
                finishDriveHold('needs-controller');
                applyControllerStateFromStatus(data);
                updateControllerTile();
                showToast(data.error || 'Press Connect first', 'error');
            } else if (data && data.warning && !sessionStorage.getItem('yarbo_drive_dock_warn')) {
                sessionStorage.setItem('yarbo_drive_dock_warn', '1');
                showToast(data.warning, 'error');
            } else if (data && data.ok === false) {
                showToast(data.error || 'Drive command failed', 'error');
            }
        }).catch(() => {});
    }
    driveInterval = setInterval(() => {
        if (!driveActive) return;
        if (!cameraStreamLive()) {
            if (!driveBlindSince) driveBlindSince = Date.now();
            if (Date.now() - driveBlindSince >= 8000) {
                finishDriveHold('blind');
                if (els.driveStatus) els.driveStatus.textContent = 'Stopped — live view ended';
                updateControllerGatedControls();
                return;
            }
            sendDrivePulse(vector.linear, vector.angular, { why: 'hold-blind', pointer: drivePointerType || 'click' });
            return;
        }
        driveBlindSince = 0;
        sendDrivePulse(vector.linear, vector.angular, { why: 'hold', pointer: drivePointerType || 'click' });
    }, DRIVE_REPEAT_MS);
}

function finishDriveHold(why = 'release') {
    const pointer = drivePointerType || 'none';
    if (driveReleaseTimer) {
        clearTimeout(driveReleaseTimer);
        driveReleaseTimer = null;
    }
    pendingDrive = null;
    driveReleaseGen += 1;
    drivePointerId = null;
    drivePointerType = '';
    driveMouseButtons = 0;
    driveDirection = '';
    const wasActive = driveActive;
    if (wasActive) stopDriveLoop();
    const payload = {
        linear: 0,
        angular: 0,
        enter_manual: false,
        why,
        pointer,
        ct: why === 'toggle-off' || why === 'stop' ? driveClickAt : 0,
        st: Date.now(),
    };
    if (!driveSocketSend(payload)) {
        // Socket down — short HTTP stop. Keepalive so the tab can close.
        try {
            driveHttpSend(payload, { keepalive: true }).catch(() => {});
        } catch {
            sendDrive(0, 0, false, { why, pointer });
        }
    }
    if (wasActive && els.driveStatus) els.driveStatus.textContent = 'Ready';
    if (typeof updateControllerTile === 'function') updateControllerTile();
    restorePicturesAfterDrive();
}

function setupDrivePad() {
    const pad = document.getElementById('drive-pad');
    if (!pad || pad.dataset.driveBound) return;
    pad.dataset.driveBound = '1';
    // Open the quiet controls socket early on LAN HTTPS. Funnel cannot keep
    // that socket open, so skip it there.
    if (location.protocol === 'https:' && location.port && typeof WebSocket === 'function') {
        attachCommandSocket();
    }
    let lastActivateAt = 0;

    const activate = (direction, button, pointerType, clickAt) => {
        const now = Date.now();
        // One physical click can deliver two click events. The second used to
        // toggle off immediately and cancel the move.
        if (now - lastActivateAt < 400) return;
        lastActivateAt = now;
        driveClickAt = clickAt || now;
        drivePointerType = pointerType || 'click';
        if (direction === 'stop') {
            finishDriveHold('stop');
            if (els.driveStatus) els.driveStatus.textContent = 'Stopped';
            return;
        }
        // Same direction again toggles off. A different direction switches.
        if (driveActive && driveDirection === direction) {
            finishDriveHold('toggle-off');
            return;
        }
        startDrive(direction, button);
    };

    pad.querySelectorAll('[data-drive]').forEach((button) => {
        const direction = button.dataset.drive;
        // Click only. Ending on mouse-up cancelled the move in the same second
        // as the press, so the robot never got a lasting direction.
        button.addEventListener('click', (e) => {
            e.preventDefault();
            activate(direction, button, 'click', eventEpochMs(e));
        });
    });
}

async function sendCommand(action, button) {
    const viaSocket = cameraControlsOpen();
    if (!viaSocket) await suspendPictures();
    try {
    // Buzzer/lights must not cancel a held direction. Only Stop and Dock do.
    if (action === 'return_to_dock' || action === 'stop') {
        await stopDriveIfHeld();
    }
    try {
        const data = await postPanelJson('/api/command.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=${encodeURIComponent(action)}`,
        });
        if (data.ok) {
            if (isCommandAckError(data.ack_msg)) {
                showToast(data.ack_msg, 'error');
            } else if (action === 'buzzer' && data.note) {
                showToast(data.note, 'error');
            } else if (data.ack_msg) {
                showToast(data.ack_msg, 'success');
            } else if (action === 'return_to_dock' && data.via === 'official_payload') {
                showToast('return to dock sent (no robot ack)', 'success');
            } else {
                showToast(`${action.replace(/_/g, ' ')} sent`, 'success');
            }
            if (data.agent_warning) {
                showToast('Start MQTT agent for reliable controls: ./scripts/dev.sh', 'error');
            }
            if (typeof data.hold_controller === 'boolean') {
                applyControllerStateFromStatus(data);
                updateControllerTile();
            }
            if (['return_to_dock', 'pause', 'resume', 'stop'].includes(action)) {
                noteCommandQuiet();
            } else {
                fetchStatus().catch(() => {});
            }
        } else {
            showToast(data.error || 'Command failed', 'error');
        }
    } catch (err) {
        showToast(err.message || 'Network error', 'error');
    } finally {
        updateControllerGatedControls();
    }
    } finally {
        if (!viaSocket) resumePictures();
    }
}

document.querySelectorAll('[data-action]').forEach((button) => {
    button.addEventListener('click', () => {
        const action = button.dataset.action;
        if (action !== 'stop' && !isControllerLive()) {
            showToast('Connect the controller first', 'error');
            return;
        }
        if (action === 'return_to_dock' && !confirm('Send Yarbo back to the dock?')) return;
        if (action === 'stop') {
            stopDriveLoop();
            if (els.driveStatus) els.driveStatus.textContent = 'Stopped';
        }
        sendCommand(action, button);
        if (action === 'buzzer') {
            button.classList.add('is-pulse');
            setTimeout(() => button.classList.remove('is-pulse'), 350);
        }
    });
});

document.querySelectorAll('input[name="camera-mode"]').forEach((input) => {
    input.addEventListener('change', () => {
        if (input.checked) setCameraMode(input.value);
    });
});

document.querySelectorAll('input[name="map-layer"]').forEach((input) => {
    input.addEventListener('change', () => {
        if (input.checked) setMapLayer(input.value);
    });
});

document.getElementById('camera-live-start')?.addEventListener('click', (e) => {
    startCameraLive(e.currentTarget);
});

document.getElementById('camera-live-stop')?.addEventListener('click', (e) => {
    stopCameraLive(e.currentTarget);
});

document.getElementById('map-load-areas')?.addEventListener('click', (e) => {
    loadSavedAreas(e.currentTarget);
});
document.getElementById('map-load-backups')?.addEventListener('click', () => {
    loadMapBackups();
});
if (document.getElementById('map-load-backups')) {
    fetch('/api/map_backup.php', { cache: 'no-store' })
        .then((res) => parseJsonResponse(res))
        .then((data) => {
            if (data.compatible) {
                setMapSaveEnabled(true);
            }
        })
        .catch(() => {});
}

els.mapFullscreen?.addEventListener('click', () => {
    setMapFullscreen(!mapFullscreen);
});

document.addEventListener('fullscreenchange', () => {
    const native = fullscreenElement() === els.mapCard;
    if (!native && mapFullscreen) {
        mapFullscreen = false;
        applyMapFullscreenUi(false);
    }
});
document.addEventListener('webkitfullscreenchange', () => {
    const native = fullscreenElement() === els.mapCard;
    if (!native && mapFullscreen) {
        mapFullscreen = false;
        applyMapFullscreenUi(false);
    }
});

document.getElementById('map-export')?.addEventListener('click', exportLoadedMapGeoJson);

els.planStartPercent?.addEventListener('input', () => {
    if (els.planStartPercentLabel) {
        els.planStartPercentLabel.textContent = `${els.planStartPercent.value}%`;
    }
});

els.plansLoad?.addEventListener('click', (e) => {
    loadPlans(e.currentTarget);
});

els.waypointSaveForm?.addEventListener('submit', saveWaypointBookmark);

if (document.getElementById('waypoints-list')) {
    loadWaypoints();
    document.addEventListener('click', (event) => {
        if (!event.target.closest('.item-menu')) {
            closeWaypointMenus();
        }
    });
}

els.settingsOpen?.addEventListener('click', () => {
    if (settingsModalOpen) closeSettingsModal();
    else openSettingsModal();
});
els.mailOpen?.addEventListener('click', () => {
    if (mailPageOpen) closeMailPage();
    else openMailPage();
});
document.querySelector('.settings-nav')?.addEventListener('click', (event) => {
    const btn = event.target.closest('[data-settings-nav]');
    if (!btn) return;
    showSettingsPane(btn.getAttribute('data-settings-nav') || 'connection');
    if (btn.getAttribute('data-settings-nav') === 'recovery') {
        void refreshSdRescueStatus();
    }
});

function sdRescueSetUploadStatus(text, kind) {
    const el = document.getElementById('settings-sd-rescue-upload-status');
    if (!el) return;
    el.textContent = text || '';
    el.classList.toggle('error', kind === 'error');
}

function sdRescueSetResult(text, kind) {
    const el = document.getElementById('settings-sd-rescue-result');
    if (!el) return;
    const msg = String(text || '').trim();
    el.textContent = msg;
    el.classList.toggle('hidden', !msg);
    el.classList.toggle('error', kind === 'error');
    el.classList.toggle('success', kind === 'success');
}

function sdRescueInventoryHtml(inv) {
    if (!inv || typeof inv !== 'object') return 'Nothing detected.';
    const bits = [];
    if (inv.home_backup) bits.push('yarbo-home-backup.json');
    else if (inv.home_json) bits.push('data/home.json');
    if (inv.home_automations) bits.push('automations');
    if (inv.config_php) bits.push('config.php');
    if (inv.cloud_config) bits.push('cloud login');
    if (inv.matter_server) bits.push('Matter fabric');
    const modules = Array.isArray(inv.modules) ? inv.modules : [];
    const dirs = Array.isArray(inv.dirs) ? inv.dirs : [];
    if (modules.length) bits.push(`${modules.length} config file${modules.length === 1 ? '' : 's'}`);
    if (dirs.length) bits.push(dirs.map((d) => `data/${d}/`).join(', '));
    return bits.length ? bits.join(' · ') : 'Rescue uploaded, but no known files matched.';
}

function showSdRescueOptions(data) {
    const wrap = document.getElementById('settings-sd-rescue-options');
    const invEl = document.getElementById('settings-sd-rescue-inventory');
    const clearBtn = document.getElementById('settings-sd-rescue-clear');
    if (!wrap) return;
    const inv = data?.inventory || {};
    const defaults = data?.defaults || {};
    if (invEl) invEl.textContent = sdRescueInventoryHtml(inv);
    const set = (id, on) => {
        const el = document.getElementById(id);
        if (el) el.checked = Boolean(on);
    };
    set('settings-sd-rescue-home', defaults.home !== false);
    set('settings-sd-rescue-stable', defaults.home_stable_only !== false);
    set('settings-sd-rescue-modules', defaults.modules !== false);
    set('settings-sd-rescue-login', defaults.yarbo_login !== false);
    set('settings-sd-rescue-matter', Boolean(defaults.matter));
    wrap.classList.remove('hidden');
    if (clearBtn) clearBtn.disabled = false;
}

function hideSdRescueOptions() {
    document.getElementById('settings-sd-rescue-options')?.classList.add('hidden');
    const clearBtn = document.getElementById('settings-sd-rescue-clear');
    if (clearBtn) clearBtn.disabled = true;
    const file = document.getElementById('settings-sd-rescue-file');
    if (file) file.value = '';
}

async function refreshSdRescueStatus() {
    try {
        const res = await fetch('/api/sd_rescue.php');
        const data = await parseJsonResponse(res);
        if (data?.staged) {
            showSdRescueOptions(data);
            sdRescueSetUploadStatus('Previous upload still staged — apply or clear it.');
        }
    } catch (_) {
        /* optional */
    }
}

async function uploadSdRescue() {
    const fileInput = document.getElementById('settings-sd-rescue-file');
    const file = fileInput?.files?.[0];
    const btn = document.getElementById('settings-sd-rescue-upload');
    if (!file) {
        sdRescueSetUploadStatus('Choose a .zip or yarbo-home-backup.json first', 'error');
        return;
    }
    if (btn) btn.disabled = true;
    sdRescueSetUploadStatus('Uploading…');
    sdRescueSetResult('');
    try {
        const body = new FormData();
        body.append('action', 'upload');
        body.append('rescue', file);
        const res = await fetch('/api/sd_rescue.php', { method: 'POST', body });
        const data = await parseJsonResponse(res);
        if (!data?.ok) throw new Error(data?.error || 'Upload failed');
        showSdRescueOptions(data);
        sdRescueSetUploadStatus(data.message || 'Ready to apply');
        showToast('Rescue uploaded', 'success');
    } catch (err) {
        hideSdRescueOptions();
        sdRescueSetUploadStatus(err.message || 'Upload failed', 'error');
        showToast(err.message || 'Upload failed', 'error');
    } finally {
        if (btn) btn.disabled = false;
    }
}

async function applySdRescue() {
    const btn = document.getElementById('settings-sd-rescue-apply');
    if (btn) btn.disabled = true;
    sdRescueSetResult('Restoring…');
    try {
        const checked = (id) => Boolean(document.getElementById(id)?.checked);
        const res = await fetch('/api/sd_rescue.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'apply',
                home: checked('settings-sd-rescue-home'),
                home_stable_only: checked('settings-sd-rescue-stable'),
                modules: checked('settings-sd-rescue-modules'),
                yarbo_login: checked('settings-sd-rescue-login'),
                matter: checked('settings-sd-rescue-matter'),
            }),
        });
        const data = await parseJsonResponse(res);
        if (!data?.ok && !(Array.isArray(data?.applied) && data.applied.length)) {
            throw new Error(data?.error || 'Restore failed');
        }
        const lines = [];
        if (Array.isArray(data.applied) && data.applied.length) {
            lines.push('Applied:\n- ' + data.applied.join('\n- '));
        }
        if (Array.isArray(data.skipped) && data.skipped.length) {
            lines.push('Skipped:\n- ' + data.skipped.join('\n- '));
        }
        if (Array.isArray(data.errors) && data.errors.length) {
            lines.push('Issues:\n- ' + data.errors.join('\n- '));
        }
        if (data.restart_hint) {
            lines.push('Tip: Settings → Updates → Restart panel so Matter / UniFi / logins reload.');
        }
        sdRescueSetResult(lines.join('\n\n') || (data.message || 'Done'), data.errors?.length ? 'error' : 'success');
        showToast(data.message || 'Restore finished', data.errors?.length ? 'error' : 'success');
        try {
            await loadSettings();
        } catch (_) {
            /* settings refresh optional */
        }
        try {
            await loadHomeDashboard({ force: true, replace: true });
        } catch (_) {
            /* home may be off */
        }
    } catch (err) {
        sdRescueSetResult(err.message || 'Restore failed', 'error');
        showToast(err.message || 'Restore failed', 'error');
    } finally {
        if (btn) btn.disabled = false;
    }
}

document.getElementById('settings-sd-rescue-upload')?.addEventListener('click', () => {
    void uploadSdRescue();
});
document.getElementById('settings-sd-rescue-apply')?.addEventListener('click', () => {
    void applySdRescue();
});
document.getElementById('settings-sd-rescue-clear')?.addEventListener('click', async () => {
    try {
        await fetch('/api/sd_rescue.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'clear' }),
        });
    } catch (_) {
        /* ignore */
    }
    hideSdRescueOptions();
    sdRescueSetUploadStatus('Cleared');
    sdRescueSetResult('');
});
window.addEventListener('hashchange', () => {
    const pane = settingsHashPane();
    if (pane) openSettingsModal(pane);
    else if (mailHashOpen()) openMailPage({ updateHash: false });
    else if (homeAutoHashOpen()) openHomeAutomations({ updateHash: false });
    else {
        if (settingsModalOpen) closeSettingsModal();
        if (mailPageOpen) closeMailPage({ updateHash: false });
        if (autoPageOpen) closeHomeAutomations({ updateHash: false });
    }
});
if (els.settingsForm) {
    els.settingsForm.noValidate = true;
    els.settingsForm.addEventListener('submit', saveSettings);
}
els.settingsConnectionTest?.addEventListener('click', (e) => testLocalConnection(e.currentTarget));
els.settingsCloudTest?.addEventListener('click', (e) => testCloudConnection(e.currentTarget));
els.settingsVestaboardEnabled?.addEventListener('change', () => {
    applyVestaboardEnabled();
    applyPaperPreviewModules();
    if (els.settingsVestaboardEnabled.checked) loadVestaboardPreview();
});
document.querySelectorAll('input[name="vestaboard-transport"]').forEach((radio) => {
    radio.addEventListener('change', () => applyVestaboardTransport());
});
els.settingsVestaboardSample?.addEventListener('change', () => loadVestaboardPreview());
els.settingsVestaboardTest?.addEventListener('click', (e) => testVestaboardConnection(e.currentTarget));
els.settingsVestaboardSend?.addEventListener('click', (e) => sendVestaboardNow(e.currentTarget));
els.vestaboardResume?.addEventListener('click', (e) => resumeVestaboardStatus(e.currentTarget));
els.radioOpen?.addEventListener('click', () => {
    openRadioPlayerModal();
});
document.querySelectorAll('[data-radio-player-close]').forEach((btn) => {
    btn.addEventListener('click', () => closeRadioPlayerModal());
});
els.vestaboardRotateOpen?.addEventListener('click', openVestaboardRotateModal);
els.vestaboardRotateSave?.addEventListener('click', (e) => saveVestaboardRotate(e.currentTarget));
els.vestaboardRotateEnabled?.addEventListener('change', updateVestaboardRotateHint);
document.querySelectorAll('[data-rotate-view]').forEach((box) => {
    box.addEventListener('change', updateVestaboardRotateHint);
});
document.querySelectorAll('[data-vestaboard-rotate-close]').forEach((btn) => {
    btn.addEventListener('click', closeVestaboardRotateModal);
});
els.moduleSwitcher?.addEventListener('click', (event) => {
    const btn = event.target.closest('[data-module-id]');
    if (!btn) return;
    setActiveModule(btn.getAttribute('data-module-id') || 'yarbo');
});
els.vestaboardLiveSwitch?.addEventListener('click', (event) => {
    const btn = event.target.closest('[data-vestaboard-live]');
    if (!btn) return;
    const id = btn.getAttribute('data-vestaboard-live') || 'yarbo';
    setVestaboardLiveView(id, btn);
});
document.querySelectorAll('input[name="powerwall-transport"]').forEach((radio) => {
    radio.addEventListener('change', () => applyPowerwallTransport());
});
els.settingsPowerwallKeys?.addEventListener('click', async (e) => {
    const button = e.currentTarget;
    button.disabled = true;
    try {
        const res = await fetch('/api/powerwall.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'generate_keys' }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Could not generate keys');
        if (els.settingsPowerwallResult) {
            els.settingsPowerwallResult.textContent = data.message || 'Keys created.';
            els.settingsPowerwallResult.classList.remove('hidden');
        }
        showToast('Tesla public key created', 'success');
    } catch (err) {
        showToast(err.message || 'Key generation failed', 'error');
    } finally {
        button.disabled = false;
    }
});
els.settingsPowerwallTest?.addEventListener('click', async (e) => {
    const button = e.currentTarget;
    button.disabled = true;
    const fields = powerwallFormFields();
    if (fields.powerwall_transport === 'local') {
        if (fields.powerwall_gateway_host === '') {
            showToast('Enter the Gateway IP first.', 'error');
            button.disabled = false;
            return;
        }
        if (fields.powerwall_gateway_password === '' && !powerwallPasswordSet) {
            showToast('Enter the Gateway sticker password first.', 'error');
            button.disabled = false;
            return;
        }
    }
    try {
        const saveRes = await fetch('/api/powerwall.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(withPowerwallSecrets({
                action: 'save',
                powerwall_transport: fields.powerwall_transport,
                powerwall_region: fields.powerwall_region,
                powerwall_public_url: fields.powerwall_public_url,
                powerwall_client_id: fields.powerwall_client_id,
                powerwall_energy_site_id: fields.powerwall_energy_site_id,
                powerwall_gateway_host: fields.powerwall_gateway_host,
                powerwall_gateway_email: fields.powerwall_gateway_email,
            }, fields)),
        });
        const saved = await parseJsonResponse(saveRes);
        if (!saved.ok) throw new Error(saved.error || 'Could not save Powerwall settings');
        powerwallPasswordSet = Boolean(saved.config?.gateway_password_set);
        if (els.settingsPowerwallPassword) els.settingsPowerwallPassword.value = '';
        const res = await fetch('/api/powerwall.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'test' }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Powerwall test failed');
        if (els.settingsPowerwallResult) {
            els.settingsPowerwallResult.textContent = data.message || 'Powerwall OK';
            els.settingsPowerwallResult.className = 'settings-cloud-result success';
            els.settingsPowerwallResult.classList.remove('hidden');
        }
        showToast(data.message || 'Powerwall OK', 'success');
        applySettingsHealthHint(
            'settings-powerwall-health',
            (data.config || saved.config)?.connection_warning,
        );
    } catch (err) {
        if (els.settingsPowerwallResult) {
            els.settingsPowerwallResult.textContent = err.message || 'Powerwall test failed';
            els.settingsPowerwallResult.className = 'settings-cloud-result';
            els.settingsPowerwallResult.classList.remove('hidden');
        }
        showToast(err.message || 'Powerwall test failed', 'error');
    } finally {
        button.disabled = false;
    }
});
els.settingsPowerwallOauth?.addEventListener('click', (event) => {
    if ((els.settingsPowerwallOauth.getAttribute('href') || '#') === '#') {
        event.preventDefault();
        showToast('Save a Client ID and HTTPS public panel URL first.', 'error');
    }
});
els.settingsModuleYarbo?.addEventListener('change', onModuleCheckboxChange);
els.settingsModulePowerwall?.addEventListener('change', onModuleCheckboxChange);
els.settingsModuleLymow?.addEventListener('change', onModuleCheckboxChange);
els.settingsModuleHome?.addEventListener('change', onModuleCheckboxChange);
els.settingsModuleUnifi?.addEventListener('change', onModuleCheckboxChange);
function applyLymowLoginSuccess(data) {
    const msg = data.message || 'Signed in to Lymow.';
    if (els.settingsLymowResult) {
        els.settingsLymowResult.textContent = msg;
        els.settingsLymowResult.className = 'settings-cloud-result success';
    }
    if (els.settingsLymowHost && data.host) els.settingsLymowHost.value = data.host;
    if (els.settingsLymowRegion && data.region) els.settingsLymowRegion.value = data.region;
    if (els.settingsLymowName) {
        const found = data.page_name || data.display_name || data.device_name || '';
        if (found && !els.settingsLymowName.value.trim()) {
            els.settingsLymowName.value = found;
        }
    }
    if (els.settingsLymowPassword) els.settingsLymowPassword.value = '';
    if (els.settingsLymowOauthCode) els.settingsLymowOauthCode.value = '';
    showToast(msg, 'success');
    updateLymowDashboard(data);
}

els.settingsLymowLogin?.addEventListener('click', async (e) => {
    const button = e.currentTarget;
    button.disabled = true;
    if (els.settingsLymowResult) {
        els.settingsLymowResult.textContent = 'Installing MQTT libraries if needed, then signing in to Lymow…';
        els.settingsLymowResult.className = 'settings-cloud-result';
        els.settingsLymowResult.classList.remove('hidden');
    }
    try {
        const payload = {
            action: 'save',
            lymow_host: els.settingsLymowHost?.value.trim() || '',
            lymow_display_name: els.settingsLymowName?.value.trim() || '',
            lymow_email: els.settingsLymowEmail?.value.trim() || '',
            lymow_region: els.settingsLymowRegion?.value || 'auto',
        };
        const password = els.settingsLymowPassword?.value ?? '';
        if (password !== '') payload.lymow_password = password;
        await fetch('/api/lymow.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        const res = await fetch('/api/lymow.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'login' }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Lymow login failed');
        applyLymowLoginSuccess(data);
    } catch (err) {
        const message = err.message || 'Lymow login failed';
        if (els.settingsLymowResult) {
            els.settingsLymowResult.textContent = message;
            els.settingsLymowResult.className = 'settings-cloud-result error';
        }
        showToast(message, 'error');
    } finally {
        button.disabled = false;
    }
});

els.settingsLymowApple?.addEventListener('click', async (e) => {
    const button = e.currentTarget;
    button.disabled = true;
    try {
        let region = els.settingsLymowRegion?.value || 'auto';
        if (!region || region === 'auto') {
            region = 'eu-west-1';
            if (els.settingsLymowRegion) els.settingsLymowRegion.value = region;
            showToast('Region set to Europe for Apple sign-in — change it if your account is elsewhere.', 'success');
        }
        await fetch('/api/lymow.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'save',
                lymow_region: region,
                lymow_host: els.settingsLymowHost?.value.trim() || '',
                lymow_display_name: els.settingsLymowName?.value.trim() || '',
                lymow_email: els.settingsLymowEmail?.value.trim() || '',
            }),
        });
        const res = await fetch('/api/lymow.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'oauth_url', region, provider: 'SignInWithApple' }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok || !data.oauth_url) throw new Error(data.error || 'Could not build Apple sign-in link');
        if (els.settingsLymowResult) {
            els.settingsLymowResult.textContent = data.message
                || 'Sign in with Apple in the new tab, then paste the myapp://callback URL below.';
            els.settingsLymowResult.className = 'settings-cloud-result';
            els.settingsLymowResult.classList.remove('hidden');
        }
        window.open(data.oauth_url, '_blank', 'noopener');
        els.settingsLymowOauthCode?.focus();
    } catch (err) {
        const message = err.message || 'Could not open Apple sign-in';
        if (els.settingsLymowResult) {
            els.settingsLymowResult.textContent = message;
            els.settingsLymowResult.className = 'settings-cloud-result error';
            els.settingsLymowResult.classList.remove('hidden');
        }
        showToast(message, 'error');
    } finally {
        button.disabled = false;
    }
});

els.settingsLymowOauthLogin?.addEventListener('click', async (e) => {
    const button = e.currentTarget;
    button.disabled = true;
    if (els.settingsLymowResult) {
        els.settingsLymowResult.textContent = 'Exchanging Apple / Google code…';
        els.settingsLymowResult.className = 'settings-cloud-result';
        els.settingsLymowResult.classList.remove('hidden');
    }
    try {
        const region = els.settingsLymowRegion?.value || '';
        if (!region || region === 'auto') {
            throw new Error('Pick Europe / North America / Australia / Asia before completing Apple sign-in.');
        }
        const code = els.settingsLymowOauthCode?.value.trim() || '';
        if (!code) throw new Error('Paste the myapp://callback/?code=… URL first.');
        const res = await fetch('/api/lymow.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'oauth_login', region, code }),
        });
        const data = await parseJsonResponse(res);
        if (!data.ok) throw new Error(data.error || 'Apple / Google sign-in failed');
        applyLymowLoginSuccess(data);
    } catch (err) {
        const message = err.message || 'Apple / Google sign-in failed';
        if (els.settingsLymowResult) {
            els.settingsLymowResult.textContent = message;
            els.settingsLymowResult.className = 'settings-cloud-result error';
        }
        showToast(message, 'error');
    } finally {
        button.disabled = false;
    }
});
document.querySelectorAll('input[name="lymow-cam-mode"]').forEach((input) => {
    input.addEventListener('change', () => {
        lymowCameraModeStarted = '';
        startLymowCamera();
    });
});
document.querySelectorAll('[data-lymow-cmd]').forEach((button) => {
    button.addEventListener('click', () => {
        sendLymowCommand(button.getAttribute('data-lymow-cmd'), button);
    });
});
els.lymowZonesList?.addEventListener('click', (event) => {
    const chip = event.target.closest('[data-lymow-zone]');
    if (!chip || chip.disabled) return;
    toggleLymowZone(chip.getAttribute('data-lymow-zone'));
});
els.lymowZonesAll?.addEventListener('click', () => selectAllLymowZones());
els.lymowZonesNone?.addEventListener('click', () => clearLymowZonesSelection());
els.lymowZonesRefresh?.addEventListener('click', () => refreshLymowZones(true));
els.settingsUnifiTest?.addEventListener('click', async (e) => {
    const button = e.currentTarget;
    button.disabled = true;
    if (els.settingsUnifiResult) {
        els.settingsUnifiResult.textContent = 'Talking to the UniFi console…';
        els.settingsUnifiResult.className = 'settings-cloud-result';
        els.settingsUnifiResult.classList.remove('hidden');
    }
    try {
        const payload = {
            action: 'probe',
            unifi_host: els.settingsUnifiHost?.value.trim() || '',
            unifi_verify_tls: Boolean(els.settingsUnifiVerifyTls?.checked),
            unifi_protect_username: els.settingsUnifiProtectUser?.value.trim() || '',
            unifi_access_standalone: Boolean(els.settingsUnifiAccessStandalone?.checked),
        };
        if (document.querySelectorAll('input[data-unifi-home]').length) {
            payload.unifi_show_on_home = unifiShowOnHomeSnapshot();
        }
        const key = els.settingsUnifiProtectKey?.value ?? '';
        if (key !== '') payload.unifi_protect_api_key = key;
        const pass = els.settingsUnifiProtectPassword?.value ?? '';
        if (pass !== '') payload.unifi_protect_password = pass;
        const token = els.settingsUnifiAccessToken?.value ?? '';
        if (token !== '') payload.unifi_access_token = token;
        const data = await unifiApi(payload, 25000);
        if (!data.ok) throw new Error(data.error || data.message || 'UniFi test failed');
        const msg = data.message || 'UniFi connected.';
        if (els.settingsUnifiResult) {
            els.settingsUnifiResult.textContent = msg;
            els.settingsUnifiResult.className = 'settings-cloud-result success';
        }
        if (els.settingsUnifiProtectKey) els.settingsUnifiProtectKey.value = '';
        if (els.settingsUnifiProtectPassword) els.settingsUnifiProtectPassword.value = '';
        if (els.settingsUnifiAccessToken) els.settingsUnifiAccessToken.value = '';
        renderUnifiDashboard(data, { replace: true });
        showToast(msg, 'success');
        if (lastHub?.modules?.home) loadHomeDashboard();
    } catch (err) {
        const message = err.message || 'UniFi test failed';
        if (els.settingsUnifiResult) {
            els.settingsUnifiResult.textContent = message;
            els.settingsUnifiResult.className = 'settings-cloud-result error';
        }
        showToast(message, 'error');
    } finally {
        button.disabled = false;
    }
});
els.settingsUnifiSpeakersEnabled?.addEventListener('change', async (event) => {
    // Safari form restore must not toggle Speakers off (that stops playback).
    if (event && event.isTrusted === false) return;
    if (Date.now() < radioIgnoreSpeakersEnabledUntil) return;
    if (!settingsModalOpen) return;
    const show = Boolean(els.settingsUnifiSpeakersEnabled.checked);
    radioUserGesture = true;
    try {
        const data = await unifiApi({ action: 'speakers_enabled', show }, 8000);
        if (!data?.ok) throw new Error(data?.error || 'Could not update Radio Player');
        if (unifiDash) {
            unifiDash.speakers_enabled = show;
            if (data.config) unifiDash.config = { ...(unifiDash.config || {}), ...data.config };
            if (Array.isArray(data.stations)) unifiDash.stations = data.stations;
            if (Array.isArray(data.speakers)) unifiDash.speakers = data.speakers;
            if (data.radio) unifiDash.radio = data.radio;
        }
        renderUnifiSpeakers(unifiDash || data, { replace: true });
        syncRadioPlayerChrome({
            unifiModuleOn: Array.isArray(lastHub?.enabled) && lastHub.enabled.some((m) => m.id === 'unifi'),
            speakersEnabled: show,
            radio: (unifiDash || data)?.radio || null,
        });
        if (!show) closeRadioPlayerModal({ stopIfNeeded: false });
        showToast(show ? 'Radio Player shown in header' : 'Radio Player hidden — playback stopped', 'success');
    } catch (err) {
        els.settingsUnifiSpeakersEnabled.checked = !show;
        showToast(err.message || 'Could not update Radio Player', 'error');
    } finally {
        radioUserGesture = false;
    }
});
els.settingsUnifiStationAdd?.addEventListener('click', () => {
    const list = els.settingsUnifiStationsList;
    if (!list) return;
    const row = document.createElement('div');
    row.className = 'unifi-station-row';
    row.dataset.stationRow = '';
    row.innerHTML = `
        <input type="text" data-station-name placeholder="Name" aria-label="Station name">
        <input type="url" data-station-url placeholder="https://… stream URL" aria-label="Station URL">
        <button type="button" class="btn btn-secondary" data-station-remove aria-label="Remove station">✕</button>
    `;
    list.appendChild(row);
});
els.settingsUnifiStationsList?.addEventListener('click', (event) => {
    const btn = event.target.closest('[data-station-remove]');
    if (!btn) return;
    btn.closest('[data-station-row]')?.remove();
    if (!els.settingsUnifiStationsList.querySelector('[data-station-row]')) {
        renderUnifiStationsEditor([]);
    }
});
els.settingsUnifiStationsSave?.addEventListener('click', async () => {
    const stations = collectUnifiStationsFromEditor();
    const result = els.settingsUnifiStationsResult;
    try {
        const data = await unifiApi({ action: 'radio_stations', stations }, 10000);
        if (!data?.ok) throw new Error(data?.error || 'Could not save stations');
        renderUnifiStationsEditor(data.stations || stations);
        if (unifiDash) unifiDash.stations = data.stations || stations;
        renderUnifiSpeakers(unifiDash || { stations: data.stations }, { replace: true });
        if (result) {
            result.textContent = 'Stations saved.';
            result.className = 'settings-cloud-result success';
        }
        showToast('Stations saved', 'success');
    } catch (err) {
        if (result) {
            result.textContent = err.message || 'Save failed';
            result.className = 'settings-cloud-result error';
        }
        showToast(err.message || 'Could not save stations', 'error');
    }
});
els.settingsUnifiStationsRestore?.addEventListener('click', async () => {
    if (!window.confirm('Replace your station list with the built-in UK nationals?')) return;
    try {
        const data = await unifiApi({ action: 'radio_stations_restore' }, 10000);
        if (!data?.ok) throw new Error(data?.error || 'Restore failed');
        renderUnifiStationsEditor(data.stations || []);
        if (unifiDash) unifiDash.stations = data.stations || [];
        renderUnifiSpeakers(unifiDash || { stations: data.stations }, { replace: true });
        showToast('UK defaults restored', 'success');
    } catch (err) {
        showToast(err.message || 'Could not restore stations', 'error');
    }
});
els.unifiRadioVolume?.addEventListener('input', () => {
    if (els.unifiRadioVolumeLabel) els.unifiRadioVolumeLabel.textContent = `${els.unifiRadioVolume.value}%`;
});
els.unifiRadioVolume?.addEventListener('change', async (event) => {
    // Safari restores the range input when reopening a minimised tab and fires change —
    // that used to call radio_volume → stop+restart and cut the music.
    if (event && event.isTrusted === false) return;
    if (Date.now() < radioIgnoreVolumeChangesUntil) return;
    if (!radioPlayerOpen) return;
    const volume = Number(els.unifiRadioVolume.value);
    const current = Number(unifiDash?.radio?.volume);
    if (Number.isFinite(current) && current === volume) return;
    const targets = unifiSelectedSpeakerIds();
    radioUserGesture = true;
    try {
        const data = await unifiApi({ action: 'radio_volume', volume, targets }, 45000);
        if (!data?.ok && data?.error) throw new Error(data.error);
        if (data.radio) applyRadioCommandResult(data.radio);
        if (unifiDash && data.radio) unifiDash.radio = data.radio;
        renderUnifiSpeakers(unifiDash || data, { replace: false });
    } catch (err) {
        showToast(err.message || 'Could not set volume', 'error');
    } finally {
        radioUserGesture = false;
    }
});
els.unifiRadioPlay?.addEventListener('click', async () => {
    const station_id = els.unifiRadioStation?.value || '';
    const targets = unifiSelectedSpeakerIds();
    const volume = Number(els.unifiRadioVolume?.value || 60);
    if (!station_id) {
        showToast('Pick a station', 'error');
        return;
    }
    if (!targets.length) {
        showToast('Tick at least one speaker', 'error');
        return;
    }
    els.unifiRadioPlay.disabled = true;
    if (els.unifiRadioStatus) els.unifiRadioStatus.textContent = 'Starting…';
    radioUserGesture = true;
    try {
        const data = await unifiApi({ action: 'radio_play', station_id, targets, volume }, 45000);
        if (!data?.ok) throw new Error(data?.error || 'Play failed');
        // Drop in-flight Idle polls before painting the new playing state.
        applyRadioCommandResult(data.radio || null);
        if (unifiDash) {
            if (data.radio) unifiDash.radio = data.radio;
            if (Array.isArray(data.speakers)) unifiDash.speakers = data.speakers;
        }
        renderUnifiSpeakers(unifiDash || data, { replace: true });
        syncRadioPlayerChrome({
            unifiModuleOn: Array.isArray(lastHub?.enabled) && lastHub.enabled.some((m) => m.id === 'unifi'),
            speakersEnabled: unifiSpeakersEnabled(unifiDash || data),
            radio: (unifiDash || data)?.radio || null,
        });
        if (data.warning) showToast(data.warning, 'error');
        else showToast('Playing', 'success');
    } catch (err) {
        if (els.unifiRadioStatus) els.unifiRadioStatus.textContent = err.message || 'Play failed';
        showToast(err.message || 'Play failed', 'error');
    } finally {
        radioUserGesture = false;
        els.unifiRadioPlay.disabled = false;
    }
});
els.unifiRadioStop?.addEventListener('click', async () => {
    els.unifiRadioStop.disabled = true;
    radioUserGesture = true;
    try {
        const data = await unifiApi({ action: 'radio_stop' }, 10000);
        if (!data?.ok) throw new Error(data?.error || 'Stop failed');
        applyRadioCommandResult(data.radio || { playing: false });
        if (unifiDash && data.radio) unifiDash.radio = data.radio;
        renderUnifiSpeakers(unifiDash || data, { replace: true });
        syncRadioPlayerChrome({
            unifiModuleOn: Array.isArray(lastHub?.enabled) && lastHub.enabled.some((m) => m.id === 'unifi'),
            speakersEnabled: unifiSpeakersEnabled(unifiDash || data),
            radio: (unifiDash || data)?.radio || null,
        });
        showToast('Stopped', 'success');
    } catch (err) {
        showToast(err.message || 'Stop failed', 'error');
    } finally {
        radioUserGesture = false;
        els.unifiRadioStop.disabled = false;
    }
});
els.settingsUnifiAirplaySave?.addEventListener('click', async () => {
    const name = els.settingsUnifiAirplayName?.value.trim() || 'Yarbo Speakers';
    const result = els.settingsUnifiAirplayResult;
    if (result) {
        result.textContent = 'Saving AirPlay name…';
        result.className = 'settings-cloud-result hint';
    }
    try {
        // May restart shairport-sync so iPhones pick up the new mDNS name.
        const data = await unifiApi({ action: 'airplay_config', name, apply: true }, 120000);
        if (!data?.ok) throw new Error(data?.error || 'Could not save AirPlay name');
        if (unifiDash) unifiDash.airplay = data.airplay || unifiDash.airplay;
        if (els.settingsUnifiAirplayName && data.airplay?.name) {
            els.settingsUnifiAirplayName.value = data.airplay.name;
        }
        renderUnifiAirplayStatus(data.airplay || null, unifiDash?.radio || null);
        const msg = data.airplay?.message
            || (data.airplay?.applied
                ? `AirPlay name is now “${data.airplay.name || name}” on the LAN`
                : `Name saved as “${data.airplay?.name || name}”. Start AirPlay to advertise it.`);
        if (result) {
            result.textContent = msg;
            result.className = 'settings-cloud-result success';
        }
        showToast('AirPlay name saved', 'success');
    } catch (err) {
        if (result) {
            result.textContent = err.message || 'Save failed';
            result.className = 'settings-cloud-result error';
        }
        showToast(err.message || 'Could not save AirPlay name', 'error');
    }
});

let homepodScanDevices = [];
let homepodPairingId = '';

function setHomepodResult(message, ok = true) {
    if (!els.settingsUnifiHomepodResult) return;
    els.settingsUnifiHomepodResult.textContent = message || '';
    els.settingsUnifiHomepodResult.className = 'settings-cloud-result hint'
        + (message ? (ok ? ' success' : ' error') : '');
}

function renderHomepodSettingsList(homepod) {
    const list = els.settingsUnifiHomepodList;
    if (!list) return;
    const paired = Array.isArray(homepod?.devices) ? homepod.devices : [];
    const scanned = Array.isArray(homepodScanDevices) ? homepodScanDevices : [];
    const byId = new Map();
    for (const row of scanned) {
        if (row?.id) byId.set(String(row.id), { ...row, source: 'scan' });
    }
    for (const row of paired) {
        if (!row?.id) continue;
        const id = String(row.id);
        byId.set(id, { ...(byId.get(id) || {}), ...row, paired: true, source: 'paired' });
    }
    const rows = [...byId.values()].sort((a, b) => String(a.name || '').localeCompare(String(b.name || '')));
    if (!rows.length) {
        list.innerHTML = '<p class="hint">No HomePods yet — tap Scan for HomePods.</p>';
        return;
    }
    list.innerHTML = rows.map((row) => {
        const id = escapeHtml(String(row.id || ''));
        const name = escapeHtml(String(row.name || row.id || 'HomePod'));
        const model = escapeHtml(String(row.model || row.kind || ''));
        const pairedOn = Boolean(row.paired || row.credentials);
        const enabled = row.enabled !== false;
        const actions = pairedOn
            ? `<label class="settings-checkbox"><input type="checkbox" data-homepod-enable value="${id}" ${enabled ? 'checked' : ''}><span>Show in Radio Player</span></label>
               <button type="button" class="btn btn-secondary" data-homepod-remove value="${id}">Remove</button>`
            : `<button type="button" class="btn" data-homepod-pair value="${id}">Pair</button>`;
        return `<div class="unifi-homepod-row" role="listitem" data-homepod-id="${id}">
            <div class="unifi-homepod-row-main"><strong>${name}</strong>${model ? ` <span class="hint">${model}</span>` : ''}
            <span class="hint">${pairedOn ? 'Paired' : 'Found on LAN'}</span></div>
            <div class="settings-update-actions">${actions}</div>
        </div>`;
    }).join('');
}

async function refreshHomepodSettings(homepod = null) {
    if (!homepod) {
        try {
            const data = await unifiApi({ action: 'homepod_status' }, 8000);
            homepod = data?.homepod || null;
            if (unifiDash && data) {
                if (data.homepod) unifiDash.homepod = data.homepod;
                if (Array.isArray(data.speakers)) unifiDash.speakers = data.speakers;
            }
        } catch {
            homepod = unifiDash?.homepod || null;
        }
    }
    renderHomepodSettingsList(homepod);
    if (homepod?.message) setHomepodResult(homepod.message, Boolean(homepod.agent_running !== false));
}

els.settingsUnifiHomepodScan?.addEventListener('click', async () => {
    const btn = els.settingsUnifiHomepodScan;
    if (btn) btn.disabled = true;
    setHomepodResult('Scanning the LAN for HomePods… (installs pyatv on first use if needed)');
    try {
        // First scan may pip-install pyatv into .venv (no SSH) — allow a few minutes.
        const data = await unifiApi({ action: 'homepod_scan' }, 180000);
        if (!data?.ok) throw new Error(data?.error || 'Scan failed');
        homepodScanDevices = Array.isArray(data.devices) ? data.devices : [];
        if (unifiDash) {
            if (data.homepod) unifiDash.homepod = data.homepod;
            if (Array.isArray(data.speakers)) unifiDash.speakers = data.speakers;
            renderUnifiSpeakers(unifiDash, { replace: true });
        }
        renderHomepodSettingsList(data.homepod || { devices: data.devices || [] });
        setHomepodResult(
            homepodScanDevices.length
                ? `Found ${homepodScanDevices.length} AirPlay speaker(s). Pair a HomePod to use it.`
                : 'No AirPlay speakers found. Check Wi‑Fi / “Anyone on the Same Network” in the Home app.',
            true,
        );
    } catch (err) {
        setHomepodResult(err.message || 'Scan failed', false);
        showToast(err.message || 'HomePod scan failed', 'error');
    } finally {
        if (btn) btn.disabled = false;
    }
});

els.settingsUnifiHomepodList?.addEventListener('click', async (ev) => {
    const pairBtn = ev.target?.closest?.('[data-homepod-pair]');
    const removeBtn = ev.target?.closest?.('[data-homepod-remove]');
    if (pairBtn) {
        const id = pairBtn.getAttribute('value') || '';
        setHomepodResult('Starting pairing…');
        try {
            const data = await unifiApi({ action: 'homepod_pair_start', id }, 60000);
            if (!data?.ok) throw new Error(data?.error || 'Pair start failed');
            // Open LAN access: no PIN spoken — already saved.
            if (data.pin_required === false || data.paired === true) {
                homepodPairingId = '';
                els.settingsUnifiHomepodPair?.classList.add('hidden');
                if (unifiDash) {
                    unifiDash.homepod = data.homepod || unifiDash.homepod;
                    if (Array.isArray(data.speakers)) unifiDash.speakers = data.speakers;
                    renderUnifiSpeakers(unifiDash, { replace: true });
                }
                await refreshHomepodSettings(data.homepod || null);
                setHomepodResult(data.message || 'HomePod added (no PIN needed).');
                showToast('HomePod added', 'success');
                return;
            }
            homepodPairingId = id;
            els.settingsUnifiHomepodPair?.classList.remove('hidden');
            if (els.settingsUnifiHomepodPin) {
                els.settingsUnifiHomepodPin.value = '';
                els.settingsUnifiHomepodPin.focus();
            }
            setHomepodResult(data.message || 'If the HomePod speaks a code, enter it — otherwise tap No PIN — add anyway.');
        } catch (err) {
            setHomepodResult(err.message || 'Pair failed', false);
            showToast(err.message || 'HomePod pair failed', 'error');
        }
        return;
    }
    if (removeBtn) {
        const id = removeBtn.getAttribute('value') || '';
        try {
            const data = await unifiApi({ action: 'homepod_remove', id }, 15000);
            if (!data?.ok) throw new Error(data?.error || 'Remove failed');
            if (unifiDash) {
                unifiDash.homepod = data.homepod || unifiDash.homepod;
                if (Array.isArray(data.speakers)) unifiDash.speakers = data.speakers;
                renderUnifiSpeakers(unifiDash, { replace: true });
            }
            await refreshHomepodSettings(data.homepod || null);
            showToast('HomePod removed', 'success');
        } catch (err) {
            setHomepodResult(err.message || 'Remove failed', false);
        }
    }
});

els.settingsUnifiHomepodList?.addEventListener('change', async (ev) => {
    const box = ev.target?.closest?.('[data-homepod-enable]');
    if (!box) return;
    const id = box.getAttribute('value') || '';
    try {
        const data = await unifiApi({
            action: 'homepod_enable',
            id,
            enabled: box.checked,
        }, 10000);
        if (!data?.ok) throw new Error(data?.error || 'Could not update');
        if (unifiDash) {
            unifiDash.homepod = data.homepod || unifiDash.homepod;
            if (Array.isArray(data.speakers)) unifiDash.speakers = data.speakers;
            renderUnifiSpeakers(unifiDash, { replace: true });
        }
        await refreshHomepodSettings(data.homepod || null);
    } catch (err) {
        box.checked = !box.checked;
        setHomepodResult(err.message || 'Update failed', false);
    }
});

els.settingsUnifiHomepodPairFinish?.addEventListener('click', async () => {
    const pin = els.settingsUnifiHomepodPin?.value.trim() || '';
    if (!homepodPairingId || !pin) {
        setHomepodResult('Enter the PIN first', false);
        return;
    }
    els.settingsUnifiHomepodPairFinish.disabled = true;
    try {
        const data = await unifiApi({
            action: 'homepod_pair_finish',
            id: homepodPairingId,
            pin,
        }, 60000);
        if (!data?.ok) throw new Error(data?.error || 'Pairing failed');
        homepodPairingId = '';
        els.settingsUnifiHomepodPair?.classList.add('hidden');
        if (unifiDash) {
            unifiDash.homepod = data.homepod || unifiDash.homepod;
            if (Array.isArray(data.speakers)) unifiDash.speakers = data.speakers;
            renderUnifiSpeakers(unifiDash, { replace: true });
        }
        await refreshHomepodSettings(data.homepod || null);
        setHomepodResult(data.message || 'Paired.');
        showToast('HomePod paired', 'success');
    } catch (err) {
        setHomepodResult(err.message || 'Pairing failed', false);
        showToast(err.message || 'HomePod pairing failed', 'error');
    } finally {
        els.settingsUnifiHomepodPairFinish.disabled = false;
    }
});

els.settingsUnifiHomepodPairSkip?.addEventListener('click', async () => {
    if (!homepodPairingId) {
        setHomepodResult('Tap Pair on a HomePod first', false);
        return;
    }
    const id = homepodPairingId;
    els.settingsUnifiHomepodPairSkip.disabled = true;
    try {
        const data = await unifiApi({ action: 'homepod_add', id }, 60000);
        if (!data?.ok) throw new Error(data?.error || 'Could not add HomePod');
        homepodPairingId = '';
        els.settingsUnifiHomepodPair?.classList.add('hidden');
        if (unifiDash) {
            unifiDash.homepod = data.homepod || unifiDash.homepod;
            if (Array.isArray(data.speakers)) unifiDash.speakers = data.speakers;
            renderUnifiSpeakers(unifiDash, { replace: true });
        }
        await refreshHomepodSettings(data.homepod || null);
        setHomepodResult(data.message || 'HomePod added without a PIN.');
        showToast('HomePod added', 'success');
    } catch (err) {
        setHomepodResult(err.message || 'Add failed', false);
        showToast(err.message || 'Could not add HomePod', 'error');
    } finally {
        els.settingsUnifiHomepodPairSkip.disabled = false;
    }
});

els.settingsUnifiHomepodPairCancel?.addEventListener('click', () => {
    homepodPairingId = '';
    els.settingsUnifiHomepodPair?.classList.add('hidden');
    setHomepodResult('');
});

els.unifiAirplayStart?.addEventListener('click', async () => {
    const targets = unifiSelectedSpeakerIds();
    const volume = Number(els.unifiRadioVolume?.value || 60);
    if (!targets.length) {
        showToast('Tick at least one speaker', 'error');
        return;
    }
    els.unifiAirplayStart.disabled = true;
    const installing = /install/i.test(els.unifiAirplayStart.textContent || '');
    if (els.unifiAirplayStatus) {
        els.unifiAirplayStatus.textContent = installing
            ? 'Installing shairport-sync…'
            : 'Starting AirPlay…';
    }
    radioUserGesture = true;
    try {
        // Longer timeout: first tap may apt-get install packages on the Pi.
        const data = await unifiApi({ action: 'airplay_start', targets, volume }, 180000);
        if (!data?.ok) throw new Error(data?.error || 'AirPlay start failed');
        applyRadioCommandResult(data.radio || null);
        if (unifiDash) {
            if (data.radio) unifiDash.radio = data.radio;
            if (data.airplay) unifiDash.airplay = data.airplay;
            if (Array.isArray(data.speakers)) unifiDash.speakers = data.speakers;
        }
        renderUnifiSpeakers(unifiDash || data, { replace: true });
        syncRadioPlayerChrome({
            unifiModuleOn: Array.isArray(lastHub?.enabled) && lastHub.enabled.some((m) => m.id === 'unifi'),
            speakersEnabled: unifiSpeakersEnabled(unifiDash || data),
            radio: (unifiDash || data)?.radio || null,
        });
        if (data.warning) showToast(data.warning, 'error');
        else if (data.radio?.playing && data.radio?.station_id === 'airplay') {
            showToast('AirPlay bridging to speakers', 'success');
        } else {
            showToast('AirPlay available — pick this name in Control Center', 'success');
        }
    } catch (err) {
        if (els.unifiAirplayStatus) els.unifiAirplayStatus.textContent = err.message || 'AirPlay start failed';
        showToast(err.message || 'AirPlay start failed', 'error');
        // Refresh installed flag / button label after a failed install attempt.
        try {
            const st = await unifiApi({ action: 'airplay_status' }, 8000);
            if (st?.airplay) {
                if (unifiDash) unifiDash.airplay = st.airplay;
                renderUnifiAirplayStatus(st.airplay, unifiDash?.radio || st.radio || null);
            }
        } catch { /* ignore */ }
    } finally {
        radioUserGesture = false;
        els.unifiAirplayStart.disabled = false;
    }
});
els.unifiAirplayStop?.addEventListener('click', async () => {
    els.unifiAirplayStop.disabled = true;
    radioUserGesture = true;
    try {
        const data = await unifiApi({ action: 'airplay_stop', stop_receiver: true }, 15000);
        if (!data?.ok) throw new Error(data?.error || 'AirPlay stop failed');
        applyRadioCommandResult(data.radio || { playing: false });
        if (unifiDash) {
            if (data.radio) unifiDash.radio = data.radio;
            if (data.airplay) unifiDash.airplay = data.airplay;
        }
        renderUnifiSpeakers(unifiDash || data, { replace: true });
        syncRadioPlayerChrome({
            unifiModuleOn: Array.isArray(lastHub?.enabled) && lastHub.enabled.some((m) => m.id === 'unifi'),
            speakersEnabled: unifiSpeakersEnabled(unifiDash || data),
            radio: (unifiDash || data)?.radio || null,
        });
        showToast('AirPlay stopped', 'success');
    } catch (err) {
        showToast(err.message || 'AirPlay stop failed', 'error');
    } finally {
        radioUserGesture = false;
        els.unifiAirplayStop.disabled = false;
    }
});

const RADIO_ANNOUNCE_MAX_MS = 30000;
const RADIO_ANNOUNCE_MAX_BYTES = 3_000_000;
let radioRecRecorder = null;
let radioRecStream = null;
let radioRecChunks = [];
let radioRecBlob = null;
let radioRecUrl = '';
let radioRecTimer = null;
let radioRecStartedAt = 0;
let radioRecHolding = false;
let radioRecPointerId = null;
let radioRecAudioCtx = null;
let radioRecAnalyser = null;
let radioRecMeterRaf = 0;
let radioRecMeterSmooth = 0;

function setRadioRecStatus(text) {
    if (els.unifiRadioRecStatus) els.unifiRadioRecStatus.textContent = text || '';
}

function radioAnnounceGetUserMedia() {
    const md = navigator.mediaDevices;
    if (md && typeof md.getUserMedia === 'function') {
        return (constraints) => md.getUserMedia(constraints);
    }
    const legacy = navigator.getUserMedia
        || navigator.webkitGetUserMedia
        || navigator.mozGetUserMedia;
    if (typeof legacy === 'function') {
        return (constraints) => new Promise((resolve, reject) => {
            legacy.call(navigator, constraints, resolve, reject);
        });
    }
    return null;
}

function radioAnnounceCanRecord() {
    try {
        return typeof MediaRecorder !== 'undefined' && radioAnnounceGetUserMedia() !== null
            && (typeof window.isSecureContext !== 'boolean' || window.isSecureContext);
    } catch {
        return false;
    }
}

function radioAnnounceRecordBlockReason() {
    if (typeof window.isSecureContext === 'boolean' && !window.isSecureContext) {
        return 'Mic needs a secure page — use Choose file, or open the HTTPS panel URL.';
    }
    if (typeof MediaRecorder === 'undefined') {
        return 'This browser cannot hold-to-record — use Choose file.';
    }
    if (!radioAnnounceGetUserMedia()) {
        return 'Microphone unavailable — use Choose file.';
    }
    return '';
}

function setRadioRecMeterLevel(level01) {
    const fill = els.unifiRadioRecMeterFill;
    if (!fill) return;
    const pct = Math.max(0, Math.min(100, Math.round(level01 * 100)));
    fill.style.width = `${pct}%`;
    fill.parentElement?.classList.toggle('is-hot', pct >= 85);
}

function stopRadioRecMeter() {
    if (radioRecMeterRaf) {
        cancelAnimationFrame(radioRecMeterRaf);
        radioRecMeterRaf = 0;
    }
    radioRecMeterSmooth = 0;
    setRadioRecMeterLevel(0);
    try { radioRecAnalyser?.disconnect(); } catch { /* ignore */ }
    radioRecAnalyser = null;
    if (radioRecAudioCtx) {
        try { radioRecAudioCtx.close(); } catch { /* ignore */ }
    }
    radioRecAudioCtx = null;
}

function startRadioRecMeter(stream) {
    stopRadioRecMeter();
    const AC = window.AudioContext || window.webkitAudioContext;
    if (!AC || !stream) return;
    try {
        radioRecAudioCtx = new AC();
        const source = radioRecAudioCtx.createMediaStreamSource(stream);
        radioRecAnalyser = radioRecAudioCtx.createAnalyser();
        radioRecAnalyser.fftSize = 512;
        radioRecAnalyser.smoothingTimeConstant = 0.8;
        source.connect(radioRecAnalyser);
        const data = new Uint8Array(radioRecAnalyser.fftSize);
        const tick = () => {
            if (!radioRecAnalyser) return;
            radioRecAnalyser.getByteTimeDomainData(data);
            let sum = 0;
            for (let i = 0; i < data.length; i++) {
                const v = (data[i] - 128) / 128;
                sum += v * v;
            }
            const rms = Math.sqrt(sum / data.length);
            // Boost quiet mics a bit so the bar is readable while speaking.
            const level = Math.min(1, rms * 3.2);
            radioRecMeterSmooth = (radioRecMeterSmooth * 0.55) + (level * 0.45);
            setRadioRecMeterLevel(radioRecMeterSmooth);
            radioRecMeterRaf = requestAnimationFrame(tick);
        };
        if (radioRecAudioCtx.state === 'suspended') {
            radioRecAudioCtx.resume().catch(() => {});
        }
        radioRecMeterRaf = requestAnimationFrame(tick);
    } catch {
        stopRadioRecMeter();
    }
}

function syncRadioAnnounceChrome() {
    const can = radioAnnounceCanRecord();
    if (els.unifiRadioRec) {
        els.unifiRadioRec.disabled = false;
        els.unifiRadioRec.title = can
            ? 'Hold to record a short announce'
            : 'Hold-to-record needs mic access — use Choose file if unavailable';
        if (!radioRecHolding) {
            els.unifiRadioRec.textContent = 'Hold to record';
            els.unifiRadioRec.setAttribute('aria-pressed', 'false');
        }
    }
}

function setRadioRecPreview(blob, statusText) {
    if (!(blob instanceof Blob) || blob.size <= 0) {
        setRadioRecStatus('No audio captured');
        return;
    }
    if (blob.size > RADIO_ANNOUNCE_MAX_BYTES) {
        setRadioRecStatus('Audio must be under 3 MB (keep it short)');
        showToast('Audio must be under 3 MB', 'error');
        return;
    }
    radioRecBlob = blob;
    if (radioRecUrl) {
        try { URL.revokeObjectURL(radioRecUrl); } catch { /* ignore */ }
    }
    radioRecUrl = URL.createObjectURL(blob);
    if (els.unifiRadioRecAudio) {
        els.unifiRadioRecAudio.src = radioRecUrl;
        els.unifiRadioRecAudio.classList.remove('hidden');
    }
    if (els.unifiRadioRecListen) els.unifiRadioRecListen.disabled = false;
    if (els.unifiRadioRecSend) els.unifiRadioRecSend.disabled = false;
    setRadioRecStatus(statusText || 'Ready — Listen, then Send to the speakers below');
}

function clearRadioRecPreview() {
    if (radioRecUrl) {
        try { URL.revokeObjectURL(radioRecUrl); } catch { /* ignore */ }
    }
    radioRecUrl = '';
    radioRecBlob = null;
    radioRecChunks = [];
    if (els.unifiRadioRecAudio) {
        els.unifiRadioRecAudio.pause();
        els.unifiRadioRecAudio.removeAttribute('src');
        els.unifiRadioRecAudio.load();
        els.unifiRadioRecAudio.classList.add('hidden');
    }
    if (els.unifiRadioRecListen) els.unifiRadioRecListen.disabled = true;
    if (els.unifiRadioRecSend) els.unifiRadioRecSend.disabled = true;
    if (els.unifiRadioRecInput) els.unifiRadioRecInput.value = '';
    if (els.unifiRadioRecCapture) els.unifiRadioRecCapture.value = '';
}

function stopRadioMicTracks() {
    if (radioRecStream) {
        radioRecStream.getTracks().forEach((t) => {
            try { t.stop(); } catch { /* ignore */ }
        });
    }
    radioRecStream = null;
}

function pickRadioRecMime() {
    if (typeof MediaRecorder === 'undefined') return '';
    const candidates = [
        'audio/webm;codecs=opus',
        'audio/webm',
        'audio/mp4',
        'audio/ogg;codecs=opus',
        'audio/ogg',
    ];
    for (const type of candidates) {
        if (MediaRecorder.isTypeSupported?.(type)) return type;
    }
    return '';
}

function finishRadioRecording() {
    if (radioRecTimer) {
        clearTimeout(radioRecTimer);
        radioRecTimer = null;
    }
    stopRadioRecMeter();
    els.unifiRadioRec?.classList.remove('is-recording');
    if (els.unifiRadioRec) {
        els.unifiRadioRec.textContent = 'Hold to record';
        els.unifiRadioRec.setAttribute('aria-pressed', 'false');
    }
    stopRadioMicTracks();
    radioRecRecorder = null;
    radioRecHolding = false;
    radioRecPointerId = null;
    syncRadioAnnounceChrome();
    if (!radioRecChunks.length) {
        setRadioRecStatus('No audio captured — hold the button while speaking');
        return;
    }
    const type = radioRecChunks[0]?.type || 'audio/webm';
    const blob = new Blob(radioRecChunks, { type });
    radioRecChunks = [];
    const secs = Math.max(1, Math.round((Date.now() - radioRecStartedAt) / 1000));
    setRadioRecPreview(blob, `Recorded ${secs}s — Listen, then Send to the speakers below`);
}

async function startRadioRecording() {
    const block = radioAnnounceRecordBlockReason();
    if (block) throw new Error(block);
    const getUserMedia = radioAnnounceGetUserMedia();
    if (typeof MediaRecorder === 'undefined' || !getUserMedia) {
        throw new Error('Microphone unavailable — use Choose file.');
    }
    clearRadioRecPreview();
    const stream = await getUserMedia({ audio: true, video: false });
    radioRecStream = stream;
    startRadioRecMeter(stream);
    const mime = pickRadioRecMime();
    radioRecChunks = [];
    try {
        radioRecRecorder = mime
            ? new MediaRecorder(stream, { mimeType: mime })
            : new MediaRecorder(stream);
    } catch (err) {
        stopRadioRecMeter();
        stopRadioMicTracks();
        throw new Error(err.message || 'Could not start recorder — use Choose file.');
    }
    radioRecRecorder.addEventListener('dataavailable', (event) => {
        if (event.data && event.data.size > 0) radioRecChunks.push(event.data);
    });
    radioRecRecorder.addEventListener('stop', () => finishRadioRecording());
    radioRecStartedAt = Date.now();
    radioRecRecorder.start(250);
    els.unifiRadioRec?.classList.add('is-recording');
    if (els.unifiRadioRec) {
        els.unifiRadioRec.textContent = 'Recording…';
        els.unifiRadioRec.setAttribute('aria-pressed', 'true');
    }
    setRadioRecStatus('Recording… release to stop (max 30s)');
    radioRecTimer = setTimeout(() => {
        stopRadioRecording();
    }, RADIO_ANNOUNCE_MAX_MS);
}

function stopRadioRecording() {
    if (radioRecTimer) {
        clearTimeout(radioRecTimer);
        radioRecTimer = null;
    }
    if (radioRecRecorder && radioRecRecorder.state !== 'inactive') {
        try { radioRecRecorder.stop(); } catch { /* ignore */ }
    } else {
        stopRadioRecMeter();
        stopRadioMicTracks();
        els.unifiRadioRec?.classList.remove('is-recording');
        if (els.unifiRadioRec) {
            els.unifiRadioRec.textContent = 'Hold to record';
            els.unifiRadioRec.setAttribute('aria-pressed', 'false');
        }
        radioRecHolding = false;
        radioRecPointerId = null;
        syncRadioAnnounceChrome();
    }
}

function announceFilenameForBlob(blob) {
    const type = (blob?.type || '').toLowerCase();
    if (type.includes('mp4') || type.includes('m4a')) return 'announce.m4a';
    if (type.includes('ogg') || type.includes('opus')) return 'announce.ogg';
    if (type.includes('wav')) return 'announce.wav';
    if (type.includes('mpeg') || type.includes('mp3')) return 'announce.mp3';
    if (type.includes('aac')) return 'announce.aac';
    return 'announce.webm';
}

function loadRadioAnnounceFile(file, label) {
    if (!file) return;
    if (radioRecRecorder) stopRadioRecording();
    clearRadioRecPreview();
    setRadioRecPreview(file, label || `Loaded ${file.name} — Listen, then Send to the speakers below`);
}

async function beginRadioRecHold(event) {
    if (radioRecHolding || radioRecRecorder) return;
    if (event.pointerType === 'mouse' && event.button !== 0) return;
    const block = radioAnnounceRecordBlockReason();
    if (block) {
        setRadioRecStatus(block);
        if (els.unifiRadioRecCapture) els.unifiRadioRecCapture.click();
        else els.unifiRadioRecInput?.click();
        return;
    }
    radioRecHolding = true;
    radioRecPointerId = event.pointerId;
    try {
        els.unifiRadioRec?.setPointerCapture?.(event.pointerId);
    } catch { /* ignore */ }
    event.preventDefault();
    try {
        await startRadioRecording();
        if (!radioRecHolding) {
            // Released before getUserMedia finished.
            stopRadioRecording();
        }
    } catch (err) {
        radioRecHolding = false;
        radioRecPointerId = null;
        stopRadioRecMeter();
        stopRadioMicTracks();
        els.unifiRadioRec?.classList.remove('is-recording');
        syncRadioAnnounceChrome();
        let msg = err.message || 'Could not start recording';
        if (err?.name === 'NotAllowedError') msg = 'Microphone permission denied — use Choose file.';
        else if (err?.name === 'NotFoundError') msg = 'No microphone found — use Choose file.';
        setRadioRecStatus(msg);
        showToast(msg, 'error');
    }
}

function endRadioRecHold(event) {
    if (!radioRecHolding) return;
    if (radioRecPointerId != null && event.pointerId != null && event.pointerId !== radioRecPointerId) {
        return;
    }
    radioRecHolding = false;
    try {
        if (radioRecPointerId != null) els.unifiRadioRec?.releasePointerCapture?.(radioRecPointerId);
    } catch { /* ignore */ }
    radioRecPointerId = null;
    stopRadioRecording();
}

els.unifiRadioRec?.addEventListener('pointerdown', (event) => {
    beginRadioRecHold(event);
});
els.unifiRadioRec?.addEventListener('pointerup', (event) => {
    endRadioRecHold(event);
});
els.unifiRadioRec?.addEventListener('pointercancel', (event) => {
    endRadioRecHold(event);
});
els.unifiRadioRec?.addEventListener('lostpointercapture', () => {
    if (radioRecHolding) {
        radioRecHolding = false;
        radioRecPointerId = null;
        stopRadioRecording();
    }
});
els.unifiRadioRec?.addEventListener('contextmenu', (event) => {
    event.preventDefault();
});
els.unifiRadioRec?.addEventListener('click', (event) => {
    // Hold-to-record only — ignore leftover click after pointerup.
    event.preventDefault();
});
els.unifiRadioRecFile?.addEventListener('click', () => {
    els.unifiRadioRecInput?.click();
});
els.unifiRadioRecInput?.addEventListener('change', () => {
    loadRadioAnnounceFile(els.unifiRadioRecInput?.files?.[0]);
});
els.unifiRadioRecCapture?.addEventListener('change', () => {
    loadRadioAnnounceFile(
        els.unifiRadioRecCapture?.files?.[0],
        'Captured recording — Listen, then Send to the speakers below',
    );
});
els.unifiRadioRecListen?.addEventListener('click', async () => {
    if (!els.unifiRadioRecAudio?.src) {
        showToast('Record or choose a file first', 'error');
        return;
    }
    try {
        els.unifiRadioRecAudio.currentTime = 0;
        await els.unifiRadioRecAudio.play();
        setRadioRecStatus('Playing recording…');
    } catch (err) {
        showToast(err.message || 'Could not play recording', 'error');
    }
});
els.unifiRadioRecAudio?.addEventListener('ended', () => {
    if (radioRecBlob) setRadioRecStatus('Ready to Send to the speakers below');
});
els.unifiRadioRecSend?.addEventListener('click', async () => {
    const targets = unifiSelectedSpeakerIds();
    const volume = Number(els.unifiRadioVolume?.value || 60);
    if (!radioRecBlob) {
        showToast('Record or choose a file first', 'error');
        return;
    }
    if (!targets.length) {
        showToast('Tick at least one speaker', 'error');
        return;
    }
    els.unifiRadioRecSend.disabled = true;
    if (els.unifiRadioRecFile) els.unifiRadioRecFile.disabled = true;
    setRadioRecStatus('Sending…');
    if (els.unifiRadioStatus) els.unifiRadioStatus.textContent = 'Announcing…';
    try {
        const body = new FormData();
        body.append('action', 'radio_announce');
        body.append('volume', String(volume));
        body.append('targets', JSON.stringify(targets));
        const filename = (radioRecBlob instanceof File && radioRecBlob.name)
            ? radioRecBlob.name
            : announceFilenameForBlob(radioRecBlob);
        body.append('audio', radioRecBlob, filename);
        const res = await fetchWithTimeout('/api/unifi.php', { method: 'POST', body }, 45000);
        const data = await parseJsonResponse(res);
        if (!data?.ok) throw new Error(data?.error || 'Announcement failed');
        applyRadioCommandResult(data.radio || null);
        if (unifiDash) {
            if (data.radio) unifiDash.radio = data.radio;
            if (Array.isArray(data.speakers)) unifiDash.speakers = data.speakers;
        }
        renderUnifiSpeakers(unifiDash || data, { replace: true });
        syncRadioPlayerChrome({
            unifiModuleOn: Array.isArray(lastHub?.enabled) && lastHub.enabled.some((m) => m.id === 'unifi'),
            speakersEnabled: unifiSpeakersEnabled(unifiDash || data),
            radio: (unifiDash || data)?.radio || null,
        });
        setRadioRecStatus('Sent');
        if (data.warning) showToast(data.warning, 'error');
        else showToast('Announcement sent', 'success');
    } catch (err) {
        setRadioRecStatus(err.message || 'Announcement failed');
        if (els.unifiRadioStatus) els.unifiRadioStatus.textContent = err.message || 'Announcement failed';
        showToast(err.message || 'Announcement failed', 'error');
    } finally {
        if (els.unifiRadioRecFile) els.unifiRadioRecFile.disabled = false;
        syncRadioAnnounceChrome();
        if (els.unifiRadioRecSend) els.unifiRadioRecSend.disabled = !radioRecBlob;
    }
});
syncRadioAnnounceChrome();

els.radioPlayerModal?.addEventListener('change', async (event) => {
    const speaker = event.target.closest('input[data-unifi-speaker]');
    if (!speaker) return;
    if (event.isTrusted === false) return;
    if (!radioPlayerOpen) return;
    // Trusted tap in an open Radio Player always wins over Safari restore ignore.
    // Ignore only applies when the modal is closed (pageshow / visibility).
    if (Date.now() < radioIgnoreSpeakerChangesUntil) {
        radioIgnoreSpeakerChangesUntil = 0;
    }
    const targets = unifiSelectedSpeakerIds();
    writeUnifiSpeakerPick(targets);
    // Apply live while Playing / AirPlay, and always persist so other browsers sync.
    // Hold longer than the 2s status poll so remote ticks cannot snap the boxes back
    // before radio_targets returns.
    radioLocalCommandUntil = Date.now() + 8000;
    radioUserGesture = true;
    try {
        const data = await unifiApi({ action: 'radio_targets', targets }, 45000);
        if (!data?.ok) throw new Error(data?.error || 'Could not update speakers');
        applyRadioCommandResult(data.radio || null, { holdMs: 8000 });
        if (unifiDash) {
            if (data.radio) unifiDash.radio = data.radio;
            if (data.airplay) unifiDash.airplay = data.airplay;
            // Prefer the ticks we just posted so a lagging status cannot undo the UI.
            if (!unifiDash.radio) unifiDash.radio = {};
            unifiDash.radio = { ...unifiDash.radio, targets };
        }
        renderUnifiSpeakers(unifiDash || data, { replace: false });
        syncRadioPlayerChrome({
            unifiModuleOn: Array.isArray(lastHub?.enabled) && lastHub.enabled.some((m) => m.id === 'unifi'),
            speakersEnabled: unifiSpeakersEnabled(unifiDash || data),
            radio: (unifiDash || data)?.radio || null,
        });
        if (data.warning) showToast(data.warning, 'error');
    } catch (err) {
        showToast(err.message || 'Could not update speakers', 'error');
    } finally {
        radioUserGesture = false;
    }
});
function handleUnifiPickerChange(event) {
    const home = event.target.closest('input[data-unifi-home]');
    if (home) {
        saveUnifiShowOnHome(home.getAttribute('data-unifi-home') || '', home.checked);
        return;
    }
    const autoOff = event.target.closest('[data-unifi-auto-off-enabled], [data-unifi-auto-off-value], [data-unifi-auto-off-unit]');
    if (!autoOff) return;
    const id = autoOff.getAttribute('data-unifi-auto-off-enabled')
        || autoOff.getAttribute('data-unifi-auto-off-value')
        || autoOff.getAttribute('data-unifi-auto-off-unit')
        || '';
    if (!id) return;
    saveUnifiAutoOff(id);
}
document.getElementById('unifi-card')?.addEventListener('change', handleUnifiPickerChange);
els.settingsUnifiDevices?.addEventListener('change', handleUnifiPickerChange);
document.getElementById('unifi-card')?.addEventListener('click', async (event) => {
    const toggleBtn = event.target.closest('[data-unifi-light], [data-unifi-relay]');
    if (toggleBtn) {
        const id = toggleBtn.getAttribute('data-unifi-light') || toggleBtn.getAttribute('data-unifi-relay') || '';
        const card = toggleBtn.closest('[data-unifi-id]');
        const on = card?.classList.contains('is-on');
        const nextOn = !on;
        card?.classList.toggle('is-on', nextOn);
        if (toggleBtn) toggleBtn.textContent = nextOn ? 'Off' : 'On';
        toggleBtn.disabled = true;
        try {
            const data = await unifiApi({ action: 'command', id, command: nextOn ? 'on' : 'off' });
            if (!data.ok) throw new Error(data.error || 'Failed');
            if (typeof data.on === 'boolean') {
                card?.classList.toggle('is-on', data.on);
                toggleBtn.textContent = data.on ? 'Off' : 'On';
            }
            const row = (unifiDash?.devices || []).find((d) => d.id === id);
            const onNow = typeof data.on === 'boolean' ? data.on : nextOn;
            if (row && String(row.kind || '') === 'relay') {
                const sec = Number(row.auto_off_sec) || 0;
                row.on = onNow;
                row.auto_off_at = onNow && sec > 0 ? Math.floor(Date.now() / 1000) + sec : 0;
                card?.querySelector('[data-auto-off-at]')?.remove();
                if (row.auto_off_at) {
                    card?.querySelector('.home-device-actions')?.insertAdjacentHTML('beforeend', autoOffCountdownHtml(row));
                }
            }
            if (lastHub?.modules?.home) loadHomeDashboard({ patch: true });
        } catch (err) {
            card?.classList.toggle('is-on', Boolean(on));
            toggleBtn.textContent = on ? 'Off' : 'On';
            showToast(err.message || 'UniFi command failed', 'error');
        } finally {
            toggleBtn.disabled = false;
        }
        return;
    }
    const doorBtn = event.target.closest('[data-unifi-door]');
    if (doorBtn) {
        const id = doorBtn.getAttribute('data-unifi-door') || '';
        const cmd = doorBtn.getAttribute('data-unifi-cmd') || 'unlock';
        doorBtn.disabled = true;
        try {
            const data = await unifiApi({ action: 'command', id, command: (cmd === 'lock' ? 'unlock' : cmd), control_cmd: (cmd === 'unlock' || cmd === 'lock') ? '' : cmd });
            if (!data.ok) throw new Error(data.error || 'Failed');
            showToast(unifiDoorCommandToast(cmd), 'success');
            await loadUnifiDashboard({ silent: true });
        } catch (err) {
            showToast(err.message || 'UniFi door failed', 'error');
        } finally {
            doorBtn.disabled = false;
        }
    }
});
els.settingsVestaboardQuiet?.addEventListener('change', () => applyVestaboardQuietHours());
els.settingsVestaboardNight?.addEventListener('change', () => applyVestaboardNightHours());
els.settingsVestaboardNightSimulate?.addEventListener('click', () => toggleNightOpenSimulate());
els.settingsVestaboardQuietBoard?.addEventListener('click', (event) => {
    const cell = event.target.closest('[data-quiet-r]');
    if (!cell) return;
    quietCell = { r: Number(cell.dataset.quietR), c: Number(cell.dataset.quietC) };
    els.settingsVestaboardQuietBoard.focus();
    renderQuietBoard();
});
els.settingsVestaboardQuietBoard?.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') return;
    if (event.key === 'Backspace' || event.key === 'Delete') {
        event.preventDefault();
        setQuietCellCode(0, event.key === 'Backspace');
        return;
    }
    if (event.key === 'ArrowRight') {
        event.preventDefault();
        advanceQuietCell();
        renderQuietBoard();
        return;
    }
    if (event.key === 'ArrowLeft') {
        event.preventDefault();
        quietCell.c = quietCell.c > 0 ? quietCell.c - 1 : 14;
        if (quietCell.c === 14) quietCell.r = quietCell.r > 0 ? quietCell.r - 1 : 2;
        renderQuietBoard();
        return;
    }
    if (event.key.length === 1) {
        const code = vestaboardCharToCode(event.key);
        if (code === null) return;
        event.preventDefault();
        setQuietCellCode(code, true);
    }
});
els.settingsVestaboardQuietPalette?.addEventListener('click', (event) => {
    const btn = event.target.closest('[data-quiet-code]');
    if (!btn) return;
    setQuietCellCode(Number(btn.dataset.quietCode), true);
    els.settingsVestaboardQuietBoard?.focus();
});
els.settingsVestaboardNightBoard?.addEventListener('click', (event) => {
    if (nightSimulateOpen) return;
    const cell = event.target.closest('[data-night-r]');
    if (!cell) return;
    const r = Number(cell.dataset.nightR);
    if (r > 1) return;
    nightCell = { r, c: Number(cell.dataset.nightC) };
    els.settingsVestaboardNightBoard.focus();
    renderNightBoard();
});
els.settingsVestaboardNightBoard?.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') return;
    if (nightSimulateOpen) return;
    if (nightCell.r > 1) nightCell.r = 1;
    if (event.key === 'Backspace' || event.key === 'Delete') {
        event.preventDefault();
        setNightCellCode(0, event.key === 'Backspace');
        return;
    }
    if (event.key === 'ArrowRight') {
        event.preventDefault();
        advanceNightCell();
        renderNightBoard();
        return;
    }
    if (event.key === 'ArrowLeft') {
        event.preventDefault();
        nightCell.c = nightCell.c > 0 ? nightCell.c - 1 : 14;
        if (nightCell.c === 14) nightCell.r = nightCell.r > 0 ? nightCell.r - 1 : 1;
        renderNightBoard();
        return;
    }
    if (event.key.length === 1) {
        const code = vestaboardCharToCode(event.key);
        if (code === null) return;
        event.preventDefault();
        setNightCellCode(code, true);
    }
});
els.settingsVestaboardNightPalette?.addEventListener('click', (event) => {
    const btn = event.target.closest('[data-night-code]');
    if (!btn) return;
    setNightCellCode(Number(btn.dataset.nightCode), true);
    els.settingsVestaboardNightBoard?.focus();
});
els.papermonoPortsRefresh?.addEventListener('click', () => refreshPaperMonoPorts());
els.papermonoInstallTools?.addEventListener('click', (e) => installPaperMonoUsbTools(e.currentTarget));
els.papermonoBuild?.addEventListener('click', (e) => buildPaperMonoFirmware(e.currentTarget));
els.papermonoFlash?.addEventListener('click', (e) => runPaperMonoUsb('flash', e.currentTarget));
els.papermonoConfig?.addEventListener('click', (e) => runPaperMonoUsb('configure_usb', e.currentTarget));
els.papermonoPanelUrl?.addEventListener('input', () => {
    updatePaperPanelUrlHint(paperMonoDashboardCache?.suggested_panel_url
        || paperMonoDashboardCache?.paper_remote?.suggested_panel_url
        || '');
});
els.papermonoRemoteSave?.addEventListener('click', () => savePaperRemote());
els.papermonoRemoteInstall?.addEventListener('click', (e) => runPaperRemoteStep('install', e.currentTarget));
els.papermonoRemoteLogin?.addEventListener('click', (e) => runPaperRemoteStep('up', e.currentTarget));
els.papermonoRemoteFunnel?.addEventListener('click', (e) => runPaperRemoteStep('funnel-on', e.currentTarget));
els.papermonoRemoteUrl?.addEventListener('input', () => {
    if (els.papermonoRemoteUrl) els.papermonoRemoteUrl.dataset.dirty = '1';
});
els.papermonoRemoteEnabled?.addEventListener('change', () => {
    if (els.papermonoRemoteEnabled) els.papermonoRemoteEnabled.dataset.dirty = '1';
});
document.querySelectorAll('input[name="papermono-remote-provider"]').forEach((input) => {
    input.addEventListener('change', () => {
        document.querySelectorAll('input[name="papermono-remote-provider"]').forEach((el) => {
            el.closest('.papermono-kind-card')?.classList.toggle('is-active', el.checked);
        });
        applyPaperRemoteUi({
            enabled: Boolean(els.papermonoRemoteEnabled?.checked),
            provider: paperRemoteProvider(),
            origin: els.papermonoRemoteUrl?.value.trim() || '',
            tablet_url: '',
            gate_listening: false,
            tailscale: {},
        });
    });
});
els.papermonoSetupKit?.addEventListener('click', () => downloadPaperSetupKit());
els.papermonoLogo?.addEventListener('change', (e) => {
    const file = e.currentTarget?.files?.[0];
    if (!file) return;
    const localUrl = URL.createObjectURL(file);
    applyPaperLogoPreview(localUrl);
    uploadPaperLogo(file);
});
els.papermonoLogoClear?.addEventListener('click', () => clearPaperLogo());
els.papermonoLockScreen?.addEventListener('change', () => applyPaperPreviewModules());
els.papermonoName?.addEventListener('input', () => refreshPaperLockPreview());
els.papermonoPrefsSave?.addEventListener('click', (e) => savePaperMonoPrefs(e.currentTarget));
document.getElementById('paper-menu-list')?.addEventListener('click', (event) => {
    const btn = event.target.closest?.('[data-menu-move]');
    if (!btn) return;
    const row = btn.closest('[data-menu-id]');
    movePaperMenuRow(row, btn.getAttribute('data-menu-move') || '0');
});
document.getElementById('paper-menu-list')?.addEventListener('input', (event) => {
    if (!event.target?.closest?.('[data-menu-label]')) return;
    applyPaperAlertPageOptionLabels();
});
document.querySelectorAll('input[name="papermono-kind"]').forEach((input) => {
    input.addEventListener('change', () => {
        applyPaperMonoKindUi(paperMonoDashboardCache);
        refreshPaperMonoPorts();
    });
});
els.settingsUpdateCheck?.addEventListener('click', (e) => checkPanelUpdates(e.currentTarget));
els.settingsUpdateViewNotes?.addEventListener('click', (e) => viewReleaseNotes(e.currentTarget));
els.settingsUpdateRun?.addEventListener('click', (e) => runPanelUpdate(e.currentTarget));
els.settingsUpdateRollback?.addEventListener('click', (e) => runPanelRollback(e.currentTarget));
els.settingsPanelRestart?.addEventListener('click', (e) => runPanelRestart(e.currentTarget));
els.settingsPiReboot?.addEventListener('click', (e) => runPiReboot(e.currentTarget));
els.settingsHttpsEnsure?.addEventListener('click', (e) => runHttpsEnsure(e.currentTarget));
document.getElementById('settings-hue-diag')?.addEventListener('click', async (event) => {
    const btn = event.currentTarget;
    const status = document.getElementById('settings-hue-diag-status');
    const log = document.getElementById('settings-hue-diag-log');
    const adoptBtn = document.getElementById('settings-hue-adopt');
    if (btn) btn.disabled = true;
    if (status) status.textContent = 'Running Hue Matter diag…';
    if (log) {
        log.textContent = '';
        log.classList.add('hidden');
    }
    try {
        const data = await homeApi({ action: 'hue_diag' }, 25000);
        if (!data?.ok) throw new Error(data?.error || 'Hue Matter diag failed');
        const text = String(data.text || data.hint || 'No diag text');
        if (log) {
            log.textContent = text;
            log.classList.remove('hidden');
        }
        if (status) {
            status.textContent = data.hint
                ? String(data.hint)
                : `Diag ok (agent v${Number(data.version || 0) || '?'})`;
        }
        if (adoptBtn) {
            adoptBtn.disabled = false;
            if (data.can_adopt) {
                adoptBtn.classList.add('btn-update-ready');
            } else {
                adoptBtn.classList.remove('btn-update-ready');
            }
        }
    } catch (err) {
        const message = err?.message || 'Hue Matter diag failed';
        if (status) status.textContent = message;
        if (log) {
            log.textContent = message;
            log.classList.remove('hidden');
        }
        showToast(message, 'error');
    } finally {
        if (btn) btn.disabled = false;
    }
});
document.getElementById('settings-hue-adopt')?.addEventListener('click', async (event) => {
    const btn = event.currentTarget;
    const status = document.getElementById('settings-hue-diag-status');
    const log = document.getElementById('settings-hue-diag-log');
    if (btn) btn.disabled = true;
    if (status) status.textContent = 'Remapping Home onto the live Hue Bridge…';
    try {
        const data = await homeApi({ action: 'adopt_hue_bridge' }, 60000);
        if (!data?.ok) throw new Error(data?.error || 'Could not adopt live Hue Bridge');
        const message = String(data.message || 'Adopted live Hue Bridge');
        if (status) status.textContent = message;
        if (log) {
            const extra = Array.isArray(data.adopted) && data.adopted.length
                ? `\nadopted: ${data.adopted.map((row) => `${row.from}→${row.to} (${row.changed})`).join(', ')}`
                : '';
            log.textContent = `${message}${extra}`;
            log.classList.remove('hidden');
        }
        showToast(message, 'success');
        await loadHomeDashboard({ force: true, replace: true });
    } catch (err) {
        const message = err?.message || 'Could not adopt live Hue Bridge';
        if (status) status.textContent = message;
        showToast(message, 'error');
    } finally {
        if (btn) btn.disabled = false;
    }
});
els.settingsPaperOtaAll?.addEventListener('click', (e) => queuePaperOta('*', e.currentTarget));
document.querySelectorAll('[data-settings-close]').forEach((el) => {
    el.addEventListener('click', closeSettingsModal);
});

els.mowerBladeHeight?.addEventListener('input', () => {
    if (els.mowerBladeHeightLabel) els.mowerBladeHeightLabel.textContent = els.mowerBladeHeight.value;
});
els.mowerBladeSpeed?.addEventListener('input', () => {
    if (els.mowerBladeSpeedLabel) els.mowerBladeSpeedLabel.textContent = els.mowerBladeSpeed.value;
});
els.snowChuteAngle?.addEventListener('input', () => {
    if (els.snowChuteAngleLabel) els.snowChuteAngleLabel.textContent = `${els.snowChuteAngle.value}°`;
});
document.getElementById('mower-blade-height-send')?.addEventListener('click', (e) => {
    sendHeadControl('mower_blade_height', Number(els.mowerBladeHeight?.value ?? 0), e.currentTarget);
});
document.getElementById('mower-blade-speed-send')?.addEventListener('click', (e) => {
    sendHeadControl('mower_blade_speed', Number(els.mowerBladeSpeed?.value ?? 0), e.currentTarget);
});
document.getElementById('snow-chute-angle-send')?.addEventListener('click', (e) => {
    sendHeadControl('snow_chute_angle', Number(els.snowChuteAngle?.value ?? 0), e.currentTarget);
});
document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    if (els.updateConfirmModal && !els.updateConfirmModal.classList.contains('hidden')) {
        closeUpdateConfirmModal(false);
        return;
    }
    if (els.settingsModal && !els.settingsModal.classList.contains('hidden')) {
        closeSettingsModal();
        return;
    }
    if (els.mailPage && !els.mailPage.classList.contains('hidden')) {
        closeMailPage();
        return;
    }
    if (els.homeAutomationsPage && !els.homeAutomationsPage.classList.contains('hidden')) {
        closeHomeAutomations();
        return;
    }
    if (mapFullscreen) {
        setMapFullscreen(false);
    }
});

if (document.getElementById('camera-grid')) {
    renderCameras();
    loadCameras();
}
if (document.getElementById('map')) {
    initMap();
}
if (els.plansList || els.plansLoad) {
    const restoredPlans = restorePlansCache();
    maybeRefreshPlansCache({ force: !restoredPlans });
}
setupDrivePad();
setupBatteryTempClick();
setupSensorHistoryUi();
document.body.addEventListener('click', async (event) => {
    const historyBtn = event.target.closest('[data-sensor-history]');
    if (!historyBtn) return;
    // Home grid / doors tile handle their own listeners; this covers UniFi cards.
    if (historyBtn.closest('#home-devices, #home-hidden-devices, #home-doors-card')) return;
    event.preventDefault();
    await openSensorHistoryModal(
        historyBtn.getAttribute('data-sensor-history') || '',
        historyBtn.getAttribute('data-sensor-history-name') || ''
    );
});
initAppearance();
initPaperMail();
initUpdateConfirmModal();
// Do not wait on settings before the first status poll — that left the dashboard
// on dashes while /api/settings.php finished, even when companions were ready.
restoreVestaboardPreviewCache();
fetchStatus().catch(() => {});
setInterval(fetchStatus, POLL_INTERVAL_MS);
loadSettings().catch(() => {});
bindHomeDashboard();
document.getElementById('home-setup')?.addEventListener('click', (event) => {
    startHomeSetup(event.currentTarget);
});
document.getElementById('settings-home-setup')?.addEventListener('click', (event) => {
    startHomeSetup(event.currentTarget);
});
document.getElementById('settings-homebridge-setup')?.addEventListener('click', (event) => {
    startHomebridgeSetup(event.currentTarget);
});
document.getElementById('settings-homebridge-update-node')?.addEventListener('click', (event) => {
    startHomebridgeUpdateNode(event.currentTarget);
});
document.getElementById('settings-homebridge-update-package')?.addEventListener('click', (event) => {
    startHomebridgeUpdatePackage(event.currentTarget);
});
document.getElementById('settings-homebridge-url-save')?.addEventListener('click', (event) => {
    saveHomebridgeUiUrl(event.currentTarget);
});
document.getElementById('settings-homebridge-link-matter-btn')?.addEventListener('click', (event) => {
    homebridgeMatterLinkKick = false;
    startHomebridgeMatterLink(event.currentTarget);
});
document.getElementById('settings-home-geo')?.addEventListener('click', async () => {
    try {
        await homeAutoLocatePanel();
    } catch {
        // Toast already shown.
    }
});
document.getElementById('settings-home-location-save')?.addEventListener('click', async () => {
    try {
        await saveHomeLocationSettings();
    } catch {
        // Toast already shown.
    }
});
document.getElementById('home-pair')?.addEventListener('click', async () => {
    const input = document.getElementById('home-pair-code');
    const code = input?.value.trim() || '';
    const btn = document.getElementById('home-pair');
    const status = document.getElementById('home-pair-status');
    if (!code) {
        showToast('Paste a Matter pairing code or QR text', 'error');
        if (status) {
            status.textContent = 'Paste a Matter pairing code or QR text';
            status.classList.remove('hidden');
        }
        return;
    }
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Adding…';
    }
    if (input) input.disabled = true;
    if (status) {
        status.textContent = 'Pairing the device. This can take up to 3 minutes.';
        status.classList.remove('hidden');
    }
    const sleep = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms));
    const startGaveUp = 'Pairing did not start. Tap Add device again with the same code.';
    try {
        // The Pi answers on its own. A 10s abort became "Fetch is aborted" while the
        // Matter agent restarted or the single PHP worker was still on the Home list.
        let started = null;
        let startErr = null;
        for (let attempt = 0; attempt < 3; attempt += 1) {
            try {
                const data = await homeApi({ action: 'commission_start', code }, 30000);
                const jobStatus = String(data.status || '');
                if (data.job_id && (data.ok || jobStatus === 'pending' || jobStatus === 'running' || jobStatus === 'ok')) {
                    started = data;
                    break;
                }
                if (!data.ok) throw new Error(data.error || 'Could not start pairing');
                throw new Error('Pairing did not return a job id');
            } catch (err) {
                startErr = err;
                const text = String(err?.message || '');
                const retryable = isAbortError(err)
                    || /timed out|not running|failed to fetch|load failed|network/i.test(text);
                if (!retryable) throw err;
                if (status) status.textContent = 'Still starting pairing…';
                if (attempt < 2) await sleep(1500);
            }
        }
        if (!started && startErr && isAbortError(startErr)) {
            try {
                const snap = await homeApi({ action: 'commission_status', job_id: '' }, 15000);
                const snapStatus = String(snap.status || '');
                if (snap.job_id && (snapStatus === 'pending' || snapStatus === 'running' || snapStatus === 'ok')) {
                    started = snap;
                }
            } catch {
                started = null;
            }
        }
        if (!started) {
            throw new Error(startErr && isAbortError(startErr) ? startGaveUp : (startErr?.message || startGaveUp));
        }
        const jobId = String(started.job_id || '');
        const startedAt = Date.now();
        const deadline = startedAt + 420000;
        let lastErr = '';
        let pollFails = 0;
        while (Date.now() < deadline) {
            await sleep(2000);
            let data;
            try {
                data = await homeApi({ action: 'commission_status', job_id: jobId }, 15000);
                pollFails = 0;
            } catch (pollErr) {
                pollFails += 1;
                lastErr = isAbortError(pollErr)
                    ? 'Still pairing… the status check was interrupted'
                    : (pollErr.message || 'Pairing status check failed');
                if (status) {
                    status.textContent = pollFails < 3
                        ? 'Still pairing… (connection blip, retrying)'
                        : lastErr;
                }
                if (pollFails >= 8) throw new Error(lastErr);
                continue;
            }
            const jobStatus = String(data.status || '');
            if (jobStatus === 'ok') {
                if (input) input.value = '';
                const message = data.message || 'Device added';
                if (status) status.textContent = message;
                showToast(message, 'success');
                homeManageOpen = true;
                applyHomeManageUi();
                await reloadHomeList();
                window.setTimeout(() => reloadHomeList(), 3000);
                return;
            }
            if (jobStatus === 'error' || data.ok === false) {
                throw new Error(data.error || 'Pairing failed');
            }
            if (status) {
                const elapsed = Math.round((Date.now() - startedAt) / 1000);
                status.textContent = elapsed > 90
                    ? 'Still pairing (the Matter server can take about 3 minutes)…'
                    : (elapsed > 25
                        ? 'Still pairing (Matter discovery can take a minute)…'
                        : 'Pairing the device…');
            }
        }
        throw new Error('Pairing timed out. Turn On Pairing Mode again in Apple Home and try Add device with a fresh code.');
    } catch (err) {
        showToast(err.message || 'Pairing failed', 'error');
        if (status) {
            status.textContent = err.message || 'Pairing failed';
            status.classList.remove('hidden');
        }
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Add device';
        }
        if (input) input.disabled = false;
    }
});
function homeTvStatus(text, show = true) {
    const status = document.getElementById('home-tv-status');
    if (!status) return;
    status.textContent = text || '';
    status.classList.toggle('hidden', !show || !text);
}

function homeTvShowPin(id) {
    const box = document.getElementById('home-tv-pin');
    if (!box) return;
    box.dataset.tvId = id || '';
    box.classList.toggle('hidden', !id);
}

function homeTvOfferCode(devices) {
    const tv = (devices || []).find((d) => d && d.kind === 'tv' && (d.needs_pin || d.paired !== true));
    homeTvShowPin(tv ? tv.id : '');
}

function homeTvFoundHtml(found) {
    const box = document.getElementById('home-tv-found');
    if (!box) return;
    const rows = (found || []).filter((row) => row && (row.host || row.port_open || row.connected));
    if (!rows.length) {
        box.innerHTML = '';
        return;
    }
    box.innerHTML = rows.map((row) => {
        const host = String(row.host || '');
        const note = row.needs_pin ? 'code on the TV' : (row.error || row.status || (row.connected ? 'ready' : 'port open'));
        return `<button type="button" class="btn btn-secondary btn-compact" data-home-tv-found="${escapeHtml(host)}">Add ${escapeHtml(host)}</button> <span class="hint">${escapeHtml(String(note))}</span>`;
    }).join('<br>');
}

function homeTvMergeLocal(tv) {
    if (!tv || !tv.id) return;
    const base = homeDash && typeof homeDash === 'object' ? homeDash : { devices: [], rooms: [] };
    const devices = Array.isArray(base.devices) ? [...base.devices] : [];
    const idx = devices.findIndex((d) => d && d.id === tv.id);
    if (idx >= 0) devices[idx] = { ...devices[idx], ...tv };
    else devices.push(tv);
    homeDash = { ...base, devices, ok: true };
    homeManageOpen = true;
    applyHomeManageUi();
    renderHomeDashboard(homeDash, { replace: true });
}

async function homeTvAdd(host) {
    const data = await homeApi({ action: 'tv_add', host }, 90000);
    if (!data.ok) throw new Error(data.error || 'Could not add the TV');
    const tv = data.tv || {};
    const unreachable = data.reachable === false;
    // Show the tile immediately — a following Home reload can 500 while Matter
    // is down, which used to make a saved IP look like it never stuck.
    homeTvMergeLocal(tv);
    if (tv.needs_pin) {
        homeTvShowPin(tv.id || '');
        homeTvStatus('The TV is showing a code. Enter it here.');
        showToast('Enter the code on the TV', 'info');
    } else if (unreachable) {
        homeTvShowPin('');
        homeTvStatus(data.note || 'TV IP saved (not reachable yet)');
        showToast(data.note || 'TV IP saved', 'success');
    } else {
        homeTvShowPin('');
        homeTvStatus(tv.status || 'TV added');
        showToast('TV added', 'success');
    }
    try {
        await reloadHomeList();
    } catch (err) {
        homeTvStatus(tv.status || data.note || 'TV IP saved (Home refresh failed — tile kept)');
        if (!document.querySelector(`#home-devices [data-home-id="${CSS.escape(tv.id || '')}"]`)) {
            homeTvMergeLocal(tv);
        }
    }
}

function homeTahomaStatus(text) {
    const el = document.getElementById('home-tahoma-status');
    if (!el) return;
    const msg = String(text || '').trim();
    el.textContent = msg;
    el.classList.toggle('hidden', !msg);
}

function applyHomeTahomaSettings(settings) {
    if (!settings || typeof settings !== 'object') return;
    const pin = document.getElementById('home-tahoma-pin');
    const host = document.getElementById('home-tahoma-host');
    const token = document.getElementById('home-tahoma-token');
    if (pin && !pin.value) pin.value = String(settings.pin || '');
    if (host && !host.value) host.value = String(settings.host || '');
    if (token) {
        token.placeholder = settings.has_token
            ? 'Token saved — leave blank to keep it'
            : 'Paste the Developer Mode token';
    }
    if (settings.last_error) {
        homeTahomaStatus(settings.last_error);
    } else if (settings.enabled && settings.device_count != null) {
        homeTahomaStatus(`${settings.device_count} cover${settings.device_count === 1 ? '' : 's'} on TaHoma`);
    }
}

async function loadHomeTahomaSettings() {
    try {
        const data = await homeApi({ action: 'tahoma_settings' }, 8000);
        if (data?.ok === false && data?.error) return;
        applyHomeTahomaSettings(data?.settings || data);
    } catch (_) {
        /* optional while manage is closed */
    }
}

async function sendHomeCoverCommand(id, command, button) {
    const cmd = String(command || '').toLowerCase();
    if (!id || !cmd) return;
    if (button) button.disabled = true;
    try {
        const data = await homeApi({ action: 'command', id, command: cmd }, 30000);
        if (!data.ok) throw new Error(data.error || 'Cover command failed');
        const device = data.device || {};
        if (device.id) {
            patchHomeDashDevice(id, {
                open_pct: device.open_pct,
                brightness: device.brightness ?? device.open_pct,
                on: device.on,
                status: device.status,
                available: device.available,
            });
            const card = document.querySelector(`[data-home-id="${CSS.escape(id)}"]`);
            if (card) {
                card.classList.toggle('is-on', Boolean(device.on));
                const pct = card.querySelector('[data-home-cover-pct]');
                if (pct && device.open_pct != null) {
                    pct.value = String(device.open_pct);
                    syncHomeBrightPct(pct);
                }
                const status = card.querySelector('[data-home-status]');
                if (status && device.status) status.textContent = device.status;
            }
        }
    } catch (err) {
        showToast(err.message || 'Cover command failed', 'error');
    } finally {
        if (button) button.disabled = false;
    }
}

document.getElementById('home-tahoma-load')?.addEventListener('click', async () => {
    const btn = document.getElementById('home-tahoma-load');
    const pin = document.getElementById('home-tahoma-pin')?.value.trim() || '';
    const host = document.getElementById('home-tahoma-host')?.value.trim() || '';
    const token = document.getElementById('home-tahoma-token')?.value.trim() || '';
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Saving…';
    }
    homeTahomaStatus('Saving TaHoma details…');
    try {
        const data = await homeApi({
            action: 'tahoma_refresh',
            pin,
            host,
            token,
            enabled: true,
        }, 60000);
        if (!data.ok) throw new Error(data.error || 'Could not load TaHoma covers');
        applyHomeTahomaSettings(data.settings || {});
        const tokenField = document.getElementById('home-tahoma-token');
        if (tokenField) tokenField.value = '';
        const unreachable = data.reachable === false;
        const count = Number(data.count ?? data.settings?.device_count ?? 0);
        if (unreachable) {
            homeTahomaStatus(data.note || 'TaHoma details saved (gateway not reachable yet)');
            showToast(data.note || 'TaHoma details saved', 'success');
        } else {
            homeTahomaStatus(count ? `Loaded ${count} cover${count === 1 ? '' : 's'}` : 'No covers found on that gateway');
            showToast(count ? `Loaded ${count} TaHoma cover${count === 1 ? '' : 's'}` : 'No covers found', count ? 'success' : 'info');
        }
        homeManageOpen = true;
        applyHomeManageUi();
        await reloadHomeList();
    } catch (err) {
        homeTahomaStatus(err.message || 'Could not load TaHoma covers');
        showToast(err.message || 'Could not load TaHoma covers', 'error');
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Load covers';
        }
    }
});

document.getElementById('home-tv-look')?.addEventListener('click', async () => {
    const btn = document.getElementById('home-tv-look');
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Looking…';
    }
    homeTvStatus('Looking for a Hisense TV on this network…');
    try {
        const data = await homeApi({ action: 'tv_discover' }, 90000);
        if (!data.ok) throw new Error(data.error || 'Look for TV failed');
        const found = Array.isArray(data.found) ? data.found : [];
        homeTvFoundHtml(found);
        homeTvStatus(found.length ? `Found ${found.length}. Tap Add.` : 'No TV answered. Type its IP and tap Add TV.');
    } catch (err) {
        homeTvStatus(err.message || 'Look for TV failed');
        showToast(err.message || 'Look for TV failed', 'error');
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Look for TV';
        }
    }
});
document.getElementById('home-tv-add')?.addEventListener('click', async () => {
    const host = document.getElementById('home-tv-host')?.value.trim() || '';
    const btn = document.getElementById('home-tv-add');
    if (!host) {
        homeTvStatus('Enter the TV IP address');
        showToast('Enter the TV IP address', 'error');
        return;
    }
    if (btn) btn.disabled = true;
    homeTvStatus('Saving TV IP…');
    try {
        await homeTvAdd(host);
    } catch (err) {
        homeTvStatus(err.message || 'Could not add the TV');
        showToast(err.message || 'Could not add the TV', 'error');
    } finally {
        if (btn) btn.disabled = false;
    }
});
document.getElementById('home-tv-found')?.addEventListener('click', async (event) => {
    const btn = event.target.closest('[data-home-tv-found]');
    if (!btn) return;
    const host = btn.getAttribute('data-home-tv-found') || '';
    const field = document.getElementById('home-tv-host');
    if (field) field.value = host;
    btn.disabled = true;
    try {
        await homeTvAdd(host);
    } catch (err) {
        homeTvStatus(err.message || 'Could not add the TV');
        showToast(err.message || 'Could not add the TV', 'error');
    } finally {
        btn.disabled = false;
    }
});
document.getElementById('home-tv-pin-show')?.addEventListener('click', async () => {
    const box = document.getElementById('home-tv-pin');
    const id = box?.dataset.tvId || (homeDash?.devices || []).find((d) => d.kind === 'tv')?.id || '';
    const btn = document.getElementById('home-tv-pin-show');
    if (!id) {
        homeTvStatus('Add the TV first');
        return;
    }
    if (btn) btn.disabled = true;
    try {
        const data = await homeApi({ action: 'tv_code', id }, 20000);
        if (!data.ok) throw new Error(data.error || 'The TV did not show a code');
        homeTvShowPin(id);
        homeTvStatus(data.tv?.paired ? 'This TV is already logged in' : 'Type the code now on the TV, then press Send code.');
        await loadHomeDashboard({ force: true, skipTv: true });
    } catch (err) {
        homeTvStatus(err.message || 'The TV did not show a code');
        showToast(err.message || 'The TV did not show a code', 'error');
    } finally {
        if (btn) btn.disabled = false;
    }
});
document.getElementById('home-tv-pin-send')?.addEventListener('click', async () => {
    const box = document.getElementById('home-tv-pin');
    const pin = document.getElementById('home-tv-pin-code')?.value.trim() || '';
    const id = box?.dataset.tvId || '';
    const btn = document.getElementById('home-tv-pin-send');
    if (!id || pin.length < 4) {
        homeTvStatus('Enter the code shown on the TV');
        return;
    }
    if (btn) btn.disabled = true;
    try {
        const data = await homeApi({ action: 'tv_pin', id, pin }, 30000);
        if (!data.ok) throw new Error(data.error || 'The TV did not accept the code');
        homeTvShowPin('');
        const code = document.getElementById('home-tv-pin-code');
        if (code) code.value = '';
        homeTvStatus('TV added');
        showToast('TV added', 'success');
        await loadHomeDashboard({ force: true });
    } catch (err) {
        homeTvStatus(err.message || 'The TV did not accept the code');
        showToast(err.message || 'The TV did not accept the code', 'error');
    } finally {
        if (btn) btn.disabled = false;
    }
});
document.getElementById('home-scan')?.addEventListener('click', async () => {
    const btn = document.getElementById('home-scan');
    const status = document.getElementById('home-pair-status');
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Looking…';
    }
    if (status) {
        status.textContent = 'Looking for new Hue lights on the paired Bridge (not IKEA/Matter plugs — those need Add device). This can take a couple of minutes.';
        status.classList.remove('hidden');
    }
    const sleep = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms));
    try {
        // scan_start may restart Matter inside the job when Hue is stuck.
        // Background job + short polls — a sync wait trips Cloudflare Funnel 524.
        let started = await homeApi({ action: 'scan_start' }, 20000);
        if (!started.ok) throw new Error(started.error || 'Look for devices failed');
        if (started.recover_message && status) {
            status.textContent = String(started.recover_message);
        }
        // Older agent falls back to a finished sync scan inside scan_start.
        if (String(started.status || '') === 'ok' || Number.isFinite(Number(started.added))) {
            const message = started.message || 'Looked for devices';
            if (status) status.textContent = message;
            showToast(message, 'success');
            try {
                await loadHomeDashboard({ force: true });
            } catch {
                // Reconnect can drop Home briefly — do not toast "Load failed".
            }
            window.setTimeout(() => loadHomeDashboard({ force: true }), 3000);
            return;
        }
        const jobId = String(started.job_id || '');
        const startedAt = Date.now();
        // Matter docker restart + Hue subscribe can run past 3 minutes.
        const deadline = startedAt + 420000;
        let pollFails = 0;
        let lastErr = '';
        while (Date.now() < deadline) {
            await sleep(2500);
            let data;
            try {
                data = await homeApi({ action: 'scan_status', job_id: jobId }, 12000);
                pollFails = 0;
            } catch (pollErr) {
                pollFails += 1;
                const raw = String(pollErr?.message || '');
                const soft = isAbortError(pollErr)
                    || raw === 'Load failed'
                    || /failed to fetch|network|524|timed out|timeout/i.test(raw);
                lastErr = soft
                    ? 'Still reconnecting Hue… (connection blip, retrying)'
                    : (raw || 'Look for devices status check failed');
                if (status) status.textContent = lastErr;
                // Soft network blips are common while Matter restarts — keep going.
                if (!soft && pollFails >= 8) throw new Error(lastErr);
                if (soft && pollFails >= 40) throw new Error(lastErr);
                continue;
            }
            const jobStatus = String(data.status || '');
            if (jobStatus === 'ok') {
                const message = data.message || 'Looked for devices';
                if (status) status.textContent = message;
                showToast(message, 'success');
                try {
                    await loadHomeDashboard({ force: true });
                } catch {
                    // Matter may still be warming up after restart.
                }
                window.setTimeout(() => loadHomeDashboard({ force: true }), 4000);
                window.setTimeout(() => loadHomeDashboard({ force: true }), 15000);
                return;
            }
            if (jobStatus === 'error' || data.ok === false) {
                throw new Error(data.error || 'Look for devices failed');
            }
            if (status) {
                const elapsed = Math.round((Date.now() - startedAt) / 1000);
                const liveMsg = String(data.message || '').trim();
                if (liveMsg && liveMsg !== 'Looking for devices…') {
                    status.textContent = liveMsg;
                } else if (elapsed > 90) {
                    status.textContent = 'Still reconnecting Hue (Matter restart can take a few minutes)…';
                } else {
                    status.textContent = 'Looking for new Hue lights on the paired Bridge…';
                }
            }
        }
        throw new Error(lastErr || 'Look for devices timed out. Try again.');
    } catch (err) {
        const raw = String(err?.message || '');
        const soft = raw === 'Load failed' || /failed to fetch|network|524/i.test(raw);
        const message = soft
            ? 'Connection dropped while reconnecting Hue — leave Home open and try Look for devices again in a minute'
            : (raw || 'Look for devices failed');
        showToast(message, 'error');
        if (status) {
            status.textContent = message;
            status.classList.remove('hidden');
        }
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Look for devices';
        }
    }
});
document.getElementById('home-scene-filter')?.addEventListener('input', (event) => {
    homeSceneFilter = String(event.target.value || '');
    renderHomeSceneEditor();
});
document.querySelectorAll('[data-scene-list]').forEach((btn) => {
    btn.addEventListener('click', () => {
        homeSceneListMode = btn.getAttribute('data-scene-list') === 'in' ? 'in' : 'all';
        renderHomeSceneEditor();
    });
});
document.getElementById('home-scene-from-on')?.addEventListener('click', () => {
    const nameEl = document.getElementById('home-scene-name');
    homeSceneDraft.name = nameEl?.value.trim() || homeSceneDraft.name || '';
    homeFillSceneDraftFromOn();
    homeSceneListMode = 'in';
    const count = Object.values(homeSceneDraft.included).filter(Boolean).length;
    if (!count) {
        showToast('No lights are on. Turn some on, then try again.', 'error');
        return;
    }
    renderHomeSceneEditor();
    showToast(`Using ${count} light${count === 1 ? '' : 's'} that ${count === 1 ? 'is' : 'are'} on`, 'success');
});
document.getElementById('home-scene-cancel')?.addEventListener('click', () => {
    homeResetSceneDraft();
    const nameEl = document.getElementById('home-scene-name');
    if (nameEl) nameEl.value = '';
    renderHomeSceneEditor();
});
document.getElementById('home-scene-save')?.addEventListener('click', async () => {
    const actions = collectHomeSceneActions();
    const name = (document.getElementById('home-scene-name')?.value.trim() || homeSceneDraft.name || '').trim();
    if (!name) {
        showToast('Name the scene first', 'error');
        return;
    }
    if (!actions.length) {
        showToast('Tick at least one light, or use lights that are on', 'error');
        return;
    }
    try {
        const payload = { action: 'scene_save', name, actions };
        if (homeSceneDraft.id) payload.id = homeSceneDraft.id;
        const data = await homeApi(payload);
        if (!data.ok) throw new Error(data.error || 'Could not save scene');
        homeResetSceneDraft();
        const nameEl = document.getElementById('home-scene-name');
        if (nameEl) nameEl.value = '';
        showToast('Scene saved', 'success');
        await reloadHomeList();
    } catch (err) {
        showToast(err.message || 'Could not save scene', 'error');
    }
});
document.getElementById('home-scene-members')?.addEventListener('change', (event) => {
    const row = event.target.closest('[data-scene-member]');
    if (!row) return;
    readHomeSceneDraftFromDom();
    renderHomeSceneEditor();
});
document.getElementById('home-scene-members')?.addEventListener('click', (event) => {
    const heading = event.target.closest('[data-scene-room]');
    if (!heading) return;
    event.preventDefault();
    readHomeSceneDraftFromDom();
    const roomId = heading.getAttribute('data-scene-room') || '';
    if (!roomId) return;
    const collapsed = heading.getAttribute('aria-expanded') !== 'true';
    if (collapsed) {
        homeSceneOpenRooms.add(roomId);
        homeSceneCollapsedRooms.delete(roomId);
    } else {
        homeSceneCollapsedRooms.add(roomId);
        homeSceneOpenRooms.delete(roomId);
    }
    renderHomeSceneEditor();
});
document.getElementById('home-scenes')?.addEventListener('click', async (event) => {
    const edit = event.target.closest('[data-home-scene-edit]');
    const run = event.target.closest('[data-home-scene]');
    const del = event.target.closest('[data-home-scene-del]');
    try {
        if (edit) {
            const scene = (homeDash.scenes || []).find((s) => s.id === edit.getAttribute('data-home-scene-edit'));
            if (!scene) return;
            homeLoadSceneDraft(scene);
            renderHomeSceneEditor();
            document.getElementById('home-scene-editor')?.scrollIntoView({ block: 'nearest' });
        } else if (run) {
            const sceneId = run.getAttribute('data-home-scene') || '';
            const turningOff = (run.textContent || '').trim() === 'Off';
            // 20 Hue lights often need 30–60s under the Bridge gate. The old 20s
            // homeApi budget aborted with "panel is busy" while PHP kept going.
            showToast(turningOff ? 'Turning scene off…' : 'Running scene…', 'success');
            let data;
            try {
                data = await homeApi({ action: 'scene_run', id: sceneId }, 120000);
            } catch (err) {
                if (isAbortError(err) || /panel is busy/i.test(String(err?.message || ''))) {
                    showToast('Scene is still running on the panel — wait a moment', 'error');
                    await loadHomeDashboard();
                    return;
                }
                throw err;
            }
            if (!data.ok) throw new Error(data.error || 'Scene failed');
            if (data.warning) {
                showToast(data.warning, 'error');
            } else {
                showToast(data.message || (turningOff ? 'Scene off' : 'Scene ran'), 'success');
            }
            await loadHomeDashboard();
        } else if (del) {
            const data = await homeApi({ action: 'scene_delete', id: del.getAttribute('data-home-scene-del') });
            if (!data.ok) throw new Error(data.error || 'Could not delete');
            if (homeSceneDraft.id === del.getAttribute('data-home-scene-del')) {
                homeResetSceneDraft();
            }
            await reloadHomeList();
        }
    } catch (err) {
        showToast(err.message || 'Scene failed', 'error');
    }
});
document.getElementById('home-paper-tablets')?.addEventListener('click', (event) => {
    const btn = event.target.closest?.('[data-paper-tablet]');
    if (!btn) return;
    const id = btn.getAttribute('data-paper-tablet') || '';
    if (!id || id === homePaperTabletId) return;
    homePaperTabletId = id;
    homePaperFilter = '';
    renderHomePaperAssign(homeDash);
});
document.getElementById('home-paper-assign')?.addEventListener('input', (event) => {
    if (event.target?.id !== 'home-paper-filter') return;
    homePaperFilter = String(event.target.value || '');
    renderHomePaperAssign(homeDash);
});
document.getElementById('home-paper-assign')?.addEventListener('click', async (event) => {
    if (event.target?.id !== 'home-paper-copy') return;
    const fromId = document.getElementById('home-paper-copy-from')?.value || '';
    const from = (homeDash.paper_devices || []).find((p) => p.id === fromId);
    if (!from || !homePaperTabletId) return;
    await homeSavePaperAssignment([...(from.assigned || [])].slice(0, HOME_PAPER_MAX));
});
document.getElementById('home-paper-assign')?.addEventListener('change', async (event) => {
    const input = event.target.closest?.('input[type="checkbox"]');
    const row = event.target.closest?.('[data-paper-item]');
    if (!input || !row) return;
    const id = row.getAttribute('data-paper-item') || '';
    let ids = homePaperAssignedIds();
    if (input.checked) {
        if (!ids.includes(id) && ids.length >= HOME_PAPER_MAX) {
            input.checked = false;
            showToast(`PaperMono HOUSE holds ${HOME_PAPER_MAX} buttons`, 'error');
            return;
        }
        if (!ids.includes(id)) ids.push(id);
    } else {
        ids = ids.filter((item) => item !== id);
    }
    await homeSavePaperAssignment(ids);
});
function closeInfoTips(exceptId = '') {
    document.querySelectorAll('.info-tip-panel').forEach((panel) => {
        if (exceptId && panel.id === exceptId) return;
        panel.hidden = true;
    });
    document.querySelectorAll('.info-tip-btn[aria-expanded="true"]').forEach((btn) => {
        if (exceptId && btn.getAttribute('aria-controls') === exceptId) return;
        btn.setAttribute('aria-expanded', 'false');
    });
}

function bindInfoTips() {
    document.addEventListener('click', (event) => {
        const btn = event.target.closest?.('.info-tip-btn');
        if (btn) {
            const id = btn.getAttribute('data-info-tip') || btn.getAttribute('aria-controls') || '';
            const panel = id ? document.getElementById(id) : null;
            if (!panel) return;
            const open = panel.hidden;
            closeInfoTips(open ? id : '');
            panel.hidden = !open;
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            event.preventDefault();
            return;
        }
        if (!event.target.closest?.('.info-tip-panel')) {
            closeInfoTips();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeInfoTips();
    });
}

bindInfoTips();
setupUnifiLive();
bindCctvWall();
// Do not call stop_pictures on pagehide — Safari reload used that path and could
// kill radio talkback. Live-view / CCTV release still runs from update / close handlers.
window.addEventListener('pagehide', () => {
    try {
        closeUnifiLive();
    } catch { /* already gone */ }
    if (cctvBigId) setCctvBig('');
    stopCctvSnapshots();
    releaseCctvBlobs();
});
refreshUpdateBadge();
if (settingsHashPane()) {
    openSettingsModal();
} else if (mailHashOpen()) {
    fetchPaperMail();
} else if (homeAutoHashOpen()) {
    openHomeAutomations({ updateHash: false });
}

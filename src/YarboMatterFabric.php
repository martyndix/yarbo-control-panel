<?php

declare(strict_types=1);

namespace Yarbo;

/**
 * Read a python-matter-server storage folder without talking to Docker or the agent.
 */
final class YarboMatterFabric
{
    private const ON_OFF = 6;
    private const LEVEL_CONTROL = 8;
    private const COLOR_CONTROL = 0x0300;
    private const THERMOSTAT = 0x0201;
    private const TEMP_MEASUREMENT = 0x0402;
    private const HUMIDITY_MEASUREMENT = 0x0405;
    private const OCCUPANCY_SENSING = 0x0406;
    private const BOOLEAN_STATE = 0x0045;
    private const ELECTRICAL_POWER = 0x0090;
    private const ELECTRICAL_MEASUREMENT = 0x0B04;
    private const RVC_RUN = 0x0054;
    private const RVC_CLEAN = 0x0055;
    private const RVC_OPERATIONAL = 0x0061;
    private const SERVICE_AREA = 0x0150;
    private const POWER_SOURCE = 0x002F;
    private const ATTR_SUPPORTED_MODES = 0;
    private const ATTR_CURRENT_MODE = 1;
    /** Operational State cluster: PhaseList=0 … OperationalState=4, OperationalError=5. */
    private const ATTR_OPERATIONAL_STATE = 4;
    private const ATTR_OPERATIONAL_ERROR = 5;
    private const ATTR_SUPPORTED_AREAS = 0;
    private const ATTR_SELECTED_AREAS = 2;
    private const ATTR_BAT_PERCENT_REMAINING = 12;
    private const ATTR_BAT_CHARGE_STATE = 14;
    private const BAT_CHARGE_IS_AT_FULL_CHARGE = 2;
    private const BAT_CHARGE_IS_NOT_CHARGING = 3;
    private const RUN_IDLE = 0x4000;
    private const RUN_CLEANING = 0x4001;
    private const RUN_MAPPING = 0x4002;
    // RvcCleanMode ModeTag (Matter / CHIP XML) — not the same as RvcRunMode tags.
    private const CLEAN_DEEP = 0x4000;
    private const CLEAN_VACUUM = 0x4001;
    private const CLEAN_MOP = 0x4002;
    private const CLEAN_VACUUM_THEN_MOP = 0x4003;
    private const OP_STOPPED = 0;
    private const OP_RUNNING = 1;
    private const OP_PAUSED = 2;
    private const OP_ERROR = 3;
    private const OP_SEEKING = 0x40;
    private const OP_CHARGING = 0x41;
    private const OP_DOCKED = 0x42;
    private const OP_EMPTYING = 0x43;
    private const OP_WASHING = 0x44;
    private const OP_FILLING = 0x45;
    private const OP_UPDATING_MAPS = 0x46;
    private const DESCRIPTOR = 29;
    private const BASIC_INFO = 40;
    private const BRIDGED_BASIC = 57;
    private const FIXED_LABEL = 64;
    private const USER_LABEL = 65;
    private const ATTR_ON_OFF = 0;
    private const ATTR_CURRENT_LEVEL = 0;
    private const ATTR_CURRENT_HUE = 0;
    private const ATTR_CURRENT_SATURATION = 1;
    private const ATTR_CURRENT_X = 3;
    private const ATTR_CURRENT_Y = 4;
    private const ATTR_COLOR_TEMP_MIREDS = 7;
    private const ATTR_COLOR_CAPABILITIES = 0x400A;
    private const ATTR_CT_PHYSICAL_MIN = 0x400B;
    private const ATTR_CT_PHYSICAL_MAX = 0x400C;
    private const ATTR_FEATURE_MAP = 0xFFFC;
    private const COLOR_CAP_HS = 1;
    private const COLOR_CAP_EHUE = 2;
    private const COLOR_CAP_XY = 8;
    private const COLOR_CAP_CT = 16;
    private const ATTR_DEVICE_TYPES = 0;
    private const ATTR_SERVER_LIST = 1;
    private const ATTR_PARTS_LIST = 3;
    private const ATTR_VENDOR_NAME = 1;
    private const ATTR_PRODUCT_NAME = 3;
    private const ATTR_NODE_LABEL = 5;
    private const ATTR_LOCAL_TEMPERATURE = 0;
    private const ATTR_ABS_MIN_HEAT_SETPOINT = 3;
    private const ATTR_ABS_MAX_HEAT_SETPOINT = 4;
    private const ATTR_OCCUPIED_HEATING_SETPOINT = 0x0012;
    private const ATTR_MIN_HEAT_SETPOINT = 0x0015;
    private const ATTR_MAX_HEAT_SETPOINT = 0x0016;
    private const ATTR_SYSTEM_MODE = 0x001C;
    private const ATTR_MEASURED_TEMP = 0;
    private const ATTR_MEASURED_HUMIDITY = 0;
    private const ATTR_OCCUPANCY = 0;
    private const ATTR_BOOL_STATE_VALUE = 0;
    private const ATTR_VOLTAGE = 4;
    private const ATTR_ACTIVE_CURRENT = 5;
    private const ATTR_ACTIVE_POWER = 8;
    private const ATTR_RMS_VOLTAGE = 11;
    private const ATTR_RMS_CURRENT = 12;
    private const ATTR_LEGACY_ACTIVE_POWER = 0x050B;
    private const SYSTEM_MODE_OFF = 0;
    private const SYSTEM_MODE_FAN = 7;
    private const DEVTYPE_AGGREGATOR = 0x000E;
    private const DEVTYPE_BRIDGED_NODE = 0x0013;
    private const DEVTYPE_ONOFF_LIGHT = 0x0100;
    private const DEVTYPE_DIMMABLE_LIGHT = 0x0101;
    private const DEVTYPE_COLOR_LIGHT = 0x0102;
    private const DEVTYPE_CT_LIGHT = 0x010C;
    private const DEVTYPE_EXTENDED_COLOR_LIGHT = 0x010D;
    private const DEVTYPE_THERMOSTAT = 0x0300;
    private const DEVTYPE_HEATING_COOLING = 0x0301;
    private const DEVTYPE_TEMP_SENSOR = 0x0302;
    private const DEVTYPE_HUMIDITY_SENSOR = 0x0303;
    private const DEVTYPE_RELATIVE_HUMIDITY_SENSOR = 0x0307;
    private const DEVTYPE_CONTACT_SENSOR = 0x0015;
    private const DEVTYPE_OCCUPANCY_SENSOR = 0x0107;
    private const DEVTYPE_RVC = 0x0074;

    /**
     * @return list<array<string, mixed>>
     */
    public static function devicesFromDirectory(string $dir): array
    {
        return self::flatten(self::nodesFromDisk($dir));
    }

    /**
     * @return list<string>
     */
    public static function storageFileNames(string $dir): array
    {
        return array_map(static fn (string $path): string => basename($path), self::storageFiles($dir));
    }

    /**
     * Newest mtime of Matter storage files. Used so Home polls can skip re-parsing a huge Hue fabric.
     */
    public static function storageMtime(string $dir): int
    {
        $max = 0;
        foreach (self::storageFiles($dir) as $path) {
            $mtime = @filemtime($path);
            if (is_int($mtime) && $mtime > $max) {
                $max = $mtime;
            }
        }

        return $max;
    }

    /**
     * @return list<string>
     */
    public static function unreadableStorageFiles(string $dir): array
    {
        $out = [];
        foreach (self::storageFiles($dir) as $path) {
            if (!is_readable($path)) {
                $out[] = basename($path);
            }
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function nodesFromDisk(string $dir): array
    {
        $found = [];
        foreach (self::storageFiles($dir) as $path) {
            $name = strtolower(basename($path));
            if ($name === 'chip.json' || $name === 'chip.json.backup') {
                continue;
            }
            $raw = @file_get_contents($path);
            if (!is_string($raw) || $raw === '') {
                continue;
            }
            $flags = defined('JSON_BIGINT_AS_STRING') ? JSON_BIGINT_AS_STRING : 0;
            $data = json_decode($raw, true, 512, $flags);
            foreach (self::nodesFromResult($data) as $row) {
                $nodeId = (int) ($row['node_id'] ?? $row['nodeId'] ?? 0);
                if ($nodeId <= 0) {
                    continue;
                }
                $prev = $found[$nodeId] ?? null;
                $prevAttrs = is_array($prev) && is_array($prev['attributes'] ?? null) ? $prev['attributes'] : [];
                $newAttrs = is_array($row['attributes'] ?? null) ? $row['attributes'] : [];
                if ($prev === null || count($newAttrs) > count($prevAttrs)) {
                    $found[$nodeId] = $row;
                }
            }
        }
        ksort($found, SORT_NUMERIC);

        return array_values($found);
    }

    /**
     * @param mixed $raw
     * @return list<array<string, mixed>>
     */
    public static function nodesFromResult(mixed $raw): array
    {
        return self::collectNodeDicts($raw);
    }

    /**
     * @param mixed $raw
     * @return list<array<string, mixed>>
     */
    private static function collectNodeDicts(mixed $raw, int $depth = 0): array
    {
        if ($depth > 6) {
            return [];
        }
        if (is_array($raw) && array_is_list($raw)) {
            $out = [];
            foreach ($raw as $item) {
                $out = array_merge($out, self::collectNodeDicts($item, $depth + 1));
            }

            return $out;
        }
        if (!is_array($raw)) {
            return [];
        }
        if (self::looksLikeNode($raw)) {
            return [$raw];
        }
        foreach (['nodes', 'result', 'data'] as $key) {
            if (array_key_exists($key, $raw)) {
                $found = self::collectNodeDicts($raw[$key], $depth + 1);
                if ($found !== []) {
                    return $found;
                }
            }
        }
        $nodeish = [];
        foreach ($raw as $val) {
            if (is_array($val) && self::looksLikeNode($val)) {
                $nodeish[] = $val;
            }
        }
        if ($nodeish !== []) {
            return $nodeish;
        }
        $out = [];
        foreach ($raw as $val) {
            if (is_array($val)) {
                $out = array_merge($out, self::collectNodeDicts($val, $depth + 1));
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function looksLikeNode(array $row): bool
    {
        if (isset($row['node_id']) || isset($row['nodeId'])) {
            return true;
        }

        return isset($row['attributes']) && is_array($row['attributes']);
    }

    /**
     * Drop a trailing Temperature / Humidity label so both halves share one title.
     */
    public static function climateNameStem(string $name): string
    {
        $text = trim($name);
        $prev = null;
        while ($text !== '' && $text !== $prev) {
            $prev = $text;
            $stripped = preg_replace('/(?:\s*[-–—:\/|]\s*|\s+)(temperature|temp|humidity|humid|rh)\.?$/iu', '', $text);
            $text = trim(is_string($stripped) ? $stripped : $text, " \t\n\r\0\x0B-–—:/|");
        }

        return $text;
    }

    /**
     * @param list<string> $labels
     */
    public static function combinedClimateName(array $labels, string $product = ''): string
    {
        $stems = [];
        $seen = [];
        foreach ($labels as $label) {
            $stem = self::climateNameStem($label);
            $key = strtolower($stem);
            if ($stem !== '' && !isset($seen[$key])) {
                $seen[$key] = true;
                $stems[] = $stem;
            }
        }
        if (count($stems) === 1) {
            return $stems[0];
        }
        if (count($stems) >= 2) {
            $first = $stems[0];
            $second = $stems[1];
            $count = 0;
            $limit = min(strlen($first), strlen($second));
            while ($count < $limit && strtolower($first[$count]) === strtolower($second[$count])) {
                $count++;
            }
            $prefix = trim(substr($first, 0, $count), " \t\n\r\0\x0B-–—:/|");
            if (strlen($prefix) >= 3) {
                return $prefix;
            }
        }
        $product = trim($product);
        if ($product !== '' && !in_array(strtolower($product), ['sensor', 'matter'], true)) {
            return $product;
        }

        return $stems[0] ?? ($labels[0] ?? 'Sensor');
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function climateNodeId(array $row): int
    {
        $nodeId = (int) ($row['node_id'] ?? 0);
        if ($nodeId > 0) {
            return $nodeId;
        }
        $id = (string) ($row['id'] ?? '');
        $head = explode(':', $id, 2)[0];

        return ctype_digit($head) ? (int) $head : 0;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function climateEndpoint(array $row): int
    {
        $endpoint = (int) ($row['endpoint'] ?? 0);
        if ($endpoint > 0) {
            return $endpoint;
        }
        $id = (string) ($row['id'] ?? '');
        if (!str_contains($id, ':')) {
            return 0;
        }
        $tail = explode(':', $id, 2)[1];

        return ctype_digit($tail) ? (int) $tail : 0;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function isSplitClimateRow(array $row): bool
    {
        $kind = strtolower(trim((string) ($row['kind'] ?? '')));
        if ($kind !== 'sensor' && $kind !== '') {
            return false;
        }
        if (!empty($row['has_open']) || !empty($row['has_motion']) || !empty($row['has_on_off'])) {
            return false;
        }
        if (array_key_exists('open', $row) && $row['open'] !== null) {
            return false;
        }
        if (array_key_exists('motion', $row) && $row['motion'] !== null) {
            return false;
        }

        return array_key_exists('temperature', $row) && $row['temperature'] !== null
            || array_key_exists('humidity', $row) && $row['humidity'] !== null;
    }

    /**
     * One row when one Matter node exposes temperature and humidity on separate endpoints.
     *
     * @param list<array<string, mixed>> $devices
     * @return list<array<string, mixed>>
     */
    public static function mergeSplitClimateSensors(array $devices): array
    {
        $groups = [];
        foreach ($devices as $row) {
            if (!is_array($row) || !self::isSplitClimateRow($row)) {
                continue;
            }
            $nodeId = self::climateNodeId($row);
            if ($nodeId <= 0) {
                continue;
            }
            $groups[$nodeId][] = $row;
        }
        $drop = [];
        $mergedById = [];
        foreach ($groups as $nodeId => $rows) {
            if (count($rows) < 2) {
                continue;
            }
            $hasTemp = false;
            $hasHum = false;
            $both = true;
            foreach ($rows as $row) {
                $temp = array_key_exists('temperature', $row) && $row['temperature'] !== null;
                $hum = array_key_exists('humidity', $row) && $row['humidity'] !== null;
                $hasTemp = $hasTemp || $temp;
                $hasHum = $hasHum || $hum;
                $both = $both && $temp && $hum;
            }
            if (!$hasTemp || !$hasHum || $both) {
                continue;
            }
            usort($rows, static function (array $a, array $b): int {
                return self::climateEndpoint($a) <=> self::climateEndpoint($b);
            });
            $base = $rows[0];
            $endpoints = [];
            $available = false;
            foreach ($rows as $row) {
                $endpoint = self::climateEndpoint($row);
                if ($endpoint > 0 && !in_array($endpoint, $endpoints, true)) {
                    $endpoints[] = $endpoint;
                }
                if (($base['temperature'] ?? null) === null && ($row['temperature'] ?? null) !== null) {
                    $base['temperature'] = $row['temperature'];
                }
                if (($base['humidity'] ?? null) === null && ($row['humidity'] ?? null) !== null) {
                    $base['humidity'] = $row['humidity'];
                }
                if (($row['available'] ?? true) !== false) {
                    $available = true;
                }
            }
            $labels = [];
            foreach ($rows as $row) {
                $labels[] = (string) ($row['name'] ?? '');
            }
            $base['available'] = $available;
            $base['name'] = self::combinedClimateName($labels, (string) ($base['product'] ?? ''));
            $parts = [];
            if (($base['temperature'] ?? null) !== null) {
                $parts[] = $base['temperature'] . '°';
            }
            if (isset($base['humidity']) && is_numeric($base['humidity'])) {
                $parts[] = (string) (int) round((float) $base['humidity']) . '% RH';
            }
            $base['status'] = implode(' · ', $parts);
            $base['kind'] = 'sensor';
            $base['on'] = false;
            $base['climate_endpoints'] = $endpoints;
            $base['node_id'] = $nodeId;
            if ($endpoints !== []) {
                $base['endpoint'] = $endpoints[0];
            }
            $canon = (string) ($base['id'] ?? ($nodeId . ':' . ($endpoints[0] ?? 1)));
            $base['id'] = $canon;
            $mergedById[$canon] = $base;
            foreach ($endpoints as $endpoint) {
                $key = $nodeId . ':' . $endpoint;
                if ($key !== $canon) {
                    $drop[$key] = true;
                }
            }
        }
        $out = [];
        $emitted = [];
        foreach ($devices as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (string) ($row['id'] ?? '');
            if (isset($drop[$id])) {
                continue;
            }
            if (isset($mergedById[$id])) {
                if (isset($emitted[$id])) {
                    continue;
                }
                $emitted[$id] = true;
                $out[] = $mergedById[$id];
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @return list<array<string, mixed>>
     */
    public static function flatten(array $nodes): array
    {
        $devices = [];
        foreach ($nodes as $node) {
            $nodeId = (int) ($node['node_id'] ?? $node['nodeId'] ?? 0);
            $available = (bool) ($node['available'] ?? true);
            $isBridge = (bool) ($node['is_bridge'] ?? $node['isBridge'] ?? false);
            $attributes = is_array($node['attributes'] ?? null) ? $node['attributes'] : [];
            $vendor = self::attrStr($attributes, 0, self::BASIC_INFO, self::ATTR_VENDOR_NAME);
            $product = self::attrStr($attributes, 0, self::BASIC_INFO, self::ATTR_PRODUCT_NAME);
            $nodeName = self::attrStr($attributes, 0, self::BASIC_INFO, self::ATTR_NODE_LABEL);
            $source = $nodeName !== '' ? $nodeName : ($product !== '' ? $product : ($vendor !== '' ? $vendor : ('Matter node ' . $nodeId)));
            $epIds = self::endpointIds($attributes);
            $before = count($devices);
            $sorted = $epIds;
            sort($sorted, SORT_NUMERIC);
            $nodeHasThermo = false;
            foreach ($sorted as $ep) {
                if ($ep !== 0 && self::endpointLooksHeater($attributes, $ep)) {
                    $nodeHasThermo = true;
                    break;
                }
            }
            $nodeElectrical = self::nodeElectricalMetrics($attributes);
            $parentNames = self::bridgedParentNames($attributes, $vendor, $product, $source);
            foreach ($sorted as $endpoint) {
                if ($endpoint === 0) {
                    continue;
                }
                $onVal = self::attrRaw($attributes, $endpoint, self::ON_OFF, self::ATTR_ON_OFF);
                $types = self::attrRaw($attributes, $endpoint, self::DESCRIPTOR, self::ATTR_DEVICE_TYPES);
                $typeIds = self::deviceTypeIds($types);
                $kind = self::deviceKind($types);
                $parts = self::partsList($attributes, $endpoint);
                if (self::isComposedParent($typeIds, $parts)) {
                    continue;
                }
                $epName = self::endpointName($attributes, $endpoint, $vendor, $product);
                $inherited = $parentNames[$endpoint] ?? '';
                if ($inherited !== '' && ($epName === '' || self::looksLikeLeftoverHueName($epName, $product, $source, $endpoint))) {
                    $epName = $inherited;
                }
                if (self::looksLikeLeftoverHueName($epName, $product, $source, $endpoint)) {
                    continue;
                }
                if (self::looksLikeMatterBridgeShell([
                    'name' => $epName,
                    'product' => $product,
                    'source' => $source,
                    'vendor' => $vendor,
                ])) {
                    // Homebridge / HA Matter bridge host is not a controllable light.
                    continue;
                }
                $kind = self::classifyByName($kind, $epName, $vendor, $product, $source);
                if (self::endpointLooksHeater($attributes, $endpoint)) {
                    $kind = 'heater';
                } elseif (self::endpointLooksVacuum($attributes, $endpoint)) {
                    $kind = 'vacuum';
                } elseif (self::endpointLooksSensor($attributes, $endpoint) && ($kind === 'other' || $kind === 'sensor')) {
                    $kind = 'sensor';
                } elseif ($kind === 'other') {
                    if (in_array(self::DEVTYPE_AGGREGATOR, $typeIds, true)
                        && !self::endpointHasCluster($attributes, $endpoint, self::ON_OFF)
                        && !self::endpointLooksAccessory($attributes, $endpoint)) {
                        continue;
                    }
                    $kind = self::fallbackKind($attributes, $endpoint);
                }
                if ($kind === 'heater' && $nodeHasThermo && !self::endpointLooksHeater($attributes, $endpoint)) {
                    continue;
                }
                $hasOnOff = $onVal !== null || self::endpointHasCluster($attributes, $endpoint, self::ON_OFF);
                if (!$hasOnOff && ($kind === 'button' || self::endpointHasCluster($attributes, $endpoint, 59))) {
                    $kind = 'button';
                }
                if (!$hasOnOff && $kind !== 'heater' && $kind !== 'vacuum' && $kind !== 'sensor' && $kind !== 'button') {
                    continue;
                }
                $isLight = $kind === 'light';
                $level = $isLight ? self::attrNum($attributes, $endpoint, self::LEVEL_CONTROL, self::ATTR_CURRENT_LEVEL) : null;
                $brightness = null;
                if ($level !== null && $level >= 0) {
                    $brightness = (int) round($level * 100 / 254);
                }
                $thermo = $kind === 'heater' ? self::thermostatPayload($attributes, $endpoint) : [];
                $vacuum = $kind === 'vacuum' ? self::vacuumPayload($attributes, $endpoint) : [];
                $sensor = $kind === 'sensor' ? self::sensorPayload($attributes, $endpoint) : [];
                $electrical = ($kind === 'plug' && $nodeElectrical !== []) ? $nodeElectrical : [];
                if ($kind === 'plug') {
                    $electrical = array_merge($electrical, self::electricalPayload($attributes, $endpoint));
                }
                $on = self::attrBool($onVal);
                if (array_key_exists('thermostat_on', $thermo) && $thermo['thermostat_on'] !== null) {
                    $on = (bool) $thermo['thermostat_on'];
                } elseif ($vacuum !== [] && array_key_exists('on', $vacuum)) {
                    $on = (bool) $vacuum['on'];
                } elseif ($sensor !== [] && (
                    (array_key_exists('open', $sensor) && $sensor['open'] !== null)
                    || (array_key_exists('motion', $sensor) && $sensor['motion'] !== null)
                )) {
                    $on = (bool) ($sensor['on'] ?? false);
                }
                unset($thermo['thermostat_on']);
                unset($vacuum['on']);
                unset($sensor['on']);
                $row = [
                    'id' => $nodeId . ':' . $endpoint,
                    'node_id' => $nodeId,
                    'endpoint' => $endpoint,
                    'name' => $epName,
                    'kind' => $kind,
                    'vendor' => $vendor,
                    'product' => $product,
                    'source' => $source,
                    'bridge' => $isBridge || count($epIds) > 3,
                    'on' => $on,
                    'brightness' => $brightness,
                    'dimmable' => $isLight && (
                        self::attrRaw($attributes, $endpoint, self::LEVEL_CONTROL, self::ATTR_CURRENT_LEVEL) !== null
                        || self::endpointHasCluster($attributes, $endpoint, self::LEVEL_CONTROL)
                    ),
                    'has_on_off' => $hasOnOff,
                    'available' => $available,
                ] + ($isLight
                    ? self::colorPayload($attributes, $endpoint, $typeIds, $kind)
                    : [
                        'colorable' => false,
                        'color_hs' => false,
                        'color_xy' => false,
                        'color_ct' => false,
                        'color_hex' => '',
                    ]) + $thermo + $vacuum + $sensor;
                if ($kind === 'plug' && $electrical !== []) {
                    foreach (['power_w', 'voltage_v', 'current_a'] as $key) {
                        if (isset($electrical[$key]) && $electrical[$key] !== null) {
                            $row[$key] = $electrical[$key];
                        }
                    }
                }
                $devices[] = $row;
            }
            if (count($devices) === $before && $nodeId > 0 && $attributes !== []) {
                // Empty Homebridge Matter link used to invent a fake "Homebridge" light.
                if (self::looksLikeMatterBridgeShell([
                    'name' => $source,
                    'product' => $product,
                    'source' => $source,
                    'vendor' => $vendor,
                ])) {
                    continue;
                }
                $stubKind = self::classifyByName('light', $source, $vendor, $product);
                $devices[] = [
                    'id' => $nodeId . ':1',
                    'node_id' => $nodeId,
                    'endpoint' => 1,
                    'name' => $source,
                    'kind' => $stubKind,
                    'vendor' => $vendor,
                    'product' => $product,
                    'source' => $source,
                    'bridge' => true,
                    'on' => false,
                    'brightness' => null,
                    'dimmable' => false,
                    'available' => $available,
                    'colorable' => false,
                    'color_hs' => false,
                    'color_xy' => false,
                    'color_ct' => false,
                    'color_hex' => '',
                ];
            }
        }
        $devices = self::mergeSplitClimateSensors($devices);
        usort(
            $devices,
            static function (array $a, array $b): int {
                $source = strcasecmp((string) ($a['source'] ?? ''), (string) ($b['source'] ?? ''));
                if ($source !== 0) {
                    return $source;
                }
                $name = strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
                if ($name !== 0) {
                    return $name;
                }

                return strcmp((string) ($a['id'] ?? ''), (string) ($b['id'] ?? ''));
            }
        );

        return $devices;
    }

    /**
     * @return list<string>
     */
    private static function storageFiles(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $files = [];
        $handle = opendir($dir);
        if ($handle === false) {
            return [];
        }
        while (($name = readdir($handle)) !== false) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $dir . '/' . $name;
            if (!is_file($path)) {
                continue;
            }
            $lower = strtolower($name);
            if (str_ends_with($lower, '.json') || str_ends_with($lower, '.json.backup')) {
                $files[] = $path;
            }
        }
        closedir($handle);
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * @param array<string, mixed> $attributes
     * @return list<int>
     */
    private static function endpointIds(array $attributes): array
    {
        $out = [];
        foreach ($attributes as $key => $_) {
            $parsed = self::parseAttrPath($key);
            if ($parsed !== null) {
                $out[$parsed[0]] = true;
                continue;
            }
            $first = explode('/', (string) $key, 2)[0];
            if (is_numeric($first)) {
                $out[(int) $first] = true;
            }
        }

        return array_map('intval', array_keys($out));
    }

    /**
     * @param mixed $types
     * @return list<int>
     */
    private static function deviceTypeIds(mixed $types): array
    {
        if (is_array($types) && !array_is_list($types)) {
            $types = $types['value'] ?? $types['0'] ?? [$types];
        }
        if (is_int($types) || is_float($types)) {
            $types = [(int) $types];
        }
        if (!is_array($types)) {
            return [];
        }
        $ids = [];
        foreach ($types as $item) {
            $raw = null;
            if (is_int($item) || is_float($item)) {
                $raw = $item;
            } elseif (is_array($item)) {
                $raw = $item['0'] ?? $item[0] ?? $item['deviceType'] ?? $item['device_type'] ?? $item['DeviceType'] ?? $item['type'] ?? null;
            }
            if ($raw !== null && is_numeric($raw)) {
                $ids[] = (int) $raw;
            }
        }

        return $ids;
    }

    /**
     * @param mixed $types
     */
    private static function deviceKind(mixed $types): string
    {
        $ids = self::deviceTypeIds($types);
        foreach ($ids as $id) {
            if ($id === self::DEVTYPE_RVC) {
                return 'vacuum';
            }
        }
        foreach ($ids as $id) {
            if ($id === self::DEVTYPE_THERMOSTAT || $id === self::DEVTYPE_HEATING_COOLING) {
                return 'heater';
            }
        }
        foreach ($ids as $id) {
            if ($id === self::DEVTYPE_TEMP_SENSOR
                || $id === self::DEVTYPE_HUMIDITY_SENSOR
                || $id === self::DEVTYPE_RELATIVE_HUMIDITY_SENSOR
                || $id === self::DEVTYPE_CONTACT_SENSOR
                || $id === self::DEVTYPE_OCCUPANCY_SENSOR) {
                return 'sensor';
            }
        }
        foreach ($ids as $id) {
            if ($id === 0x010A || $id === 0x010B) {
                return 'plug';
            }
        }
        foreach ($ids as $id) {
            if ($id === 0x000F) {
                return 'button';
            }
        }
        foreach ($ids as $id) {
            if (in_array($id, [0x0103, 0x0104, 0x0105, 0x010F], true)) {
                return 'switch';
            }
        }
        foreach ($ids as $id) {
            if (in_array($id, [
                self::DEVTYPE_ONOFF_LIGHT,
                self::DEVTYPE_DIMMABLE_LIGHT,
                self::DEVTYPE_COLOR_LIGHT,
                self::DEVTYPE_CT_LIGHT,
                self::DEVTYPE_EXTENDED_COLOR_LIGHT,
            ], true)) {
                return 'light';
            }
        }

        return 'other';
    }

    /**
     * Mill panel heaters (and similar) often advertise as On/Off lights. Prefer the Thermostat cluster when it is present.
     */
    public static function nameLooksHeater(string $text): bool
    {
        $text = strtolower($text);
        if ($text === '') {
            return false;
        }
        if (preg_match('/\b(heater|radiator|thermostat|towel\s*rail)\b/', $text) === 1) {
            return true;
        }

        return preg_match('/\bmill\b/', $text) === 1
            && preg_match('/\b(panel|wifi|wi-?fi|gen\s*\d)\b/', $text) === 1;
    }

    public static function nameLooksVacuum(string $text): bool
    {
        $text = strtolower($text);
        if ($text === '') {
            return false;
        }

        return (bool) preg_match('/\b(vacuum|robot\s*vac|roborock|roomba|deebot|ecovacs|dreame|narwal|k11)\b/', $text);
    }

    /** Dimmer / tap dial / button remotes — not a switched load. */
    public static function nameLooksSwitchRemote(string $text): bool
    {
        $text = strtolower($text);
        if ($text === '') {
            return false;
        }
        // Hue wall modules / wall switches are load relays when they expose On/Off — not remotes.
        if (preg_match('/\b(dimmer\s*switch|tap\s*dial|smart\s*button|hue\s*button)\b/', $text) === 1) {
            return true;
        }
        // Product codes for remotes (not the Hue Bridge BSB00x parent).
        if (preg_match('/\b(rdm00[12]|rwl02[12]|rom00[12]|rso001)\b/', $text) === 1) {
            return true;
        }

        return preg_match('/\b(button|remote)\b/', $text) === 1 && str_contains($text, 'hue');
    }

    public static function nameLooksSwitch(string $text): bool
    {
        $text = strtolower($text);
        if ($text === '') {
            return false;
        }
        if (self::nameLooksSwitchRemote($text)) {
            return true;
        }
        if (preg_match('/\bwall\s*(module|switch)\b/', $text) === 1) {
            return true;
        }

        return preg_match('/\bswitch\b/', $text) === 1
            && preg_match('/\b(light|lamp|bulb|spot|downlight)\b/', $text) !== 1;
    }

    /**
     * Smart plugs often advertise as On/Off lights (Hue Bridge) or omit Plug in the Matter product.
     * GRILLPLATS / INSPELNING are IKEA metering plugs; "Plug" in the Home/Hue label is enough.
     */
    public static function nameLooksPlug(string $text): bool
    {
        $text = strtolower($text);
        if ($text === '') {
            return false;
        }
        if (preg_match('/\b(smart\s*)?plugs?\b/', $text) === 1) {
            return true;
        }
        if (preg_match('/\b(outlet|socket)\b/', $text) === 1) {
            return true;
        }

        // Fly Killer / Fountain omit "plug" in the Hue/Home label; GRILLPLATS/INSPELNING too.
        return preg_match('/\b(grillplats|inspelning|fly\s*killer|fountain)\b/', $text) === 1;
    }

    /**
     * On/Off switch actuators (Hue wall module / wall switch) are plain lights.
     * Dimmer / tap dial / button remotes stay switches. Custom names like
     * "Workbench" still qualify when kind is already switch and has_on_off.
     *
     * @param array<string, mixed> $row
     */
    public static function switchRowIsLoadRelay(array $row): bool
    {
        if (empty($row['has_on_off'])) {
            return false;
        }
        $text = strtolower(trim(implode(' ', [
            (string) ($row['name'] ?? ''),
            (string) ($row['product'] ?? ''),
            (string) ($row['vendor'] ?? ''),
            (string) ($row['source'] ?? ''),
        ])));
        if (self::nameLooksSwitchRemote($text)) {
            return false;
        }
        $kind = strtolower(trim((string) ($row['kind'] ?? '')));
        if ($kind === 'switch') {
            return true;
        }

        return self::nameLooksSwitch($text);
    }

    public static function classifyByName(string $kind, string ...$labels): string
    {
        $text = strtolower(trim(implode(' ', $labels)));
        if (self::nameLooksVacuum($text)) {
            return 'vacuum';
        }
        if (self::nameLooksHeater($text)) {
            return 'heater';
        }
        if (self::nameLooksPlug($text)) {
            return 'plug';
        }
        if (self::nameLooksSwitch($text)) {
            return 'switch';
        }

        return $kind === '' ? 'light' : $kind;
    }

    /**
     * Homebridge / Home Assistant Matter bridge host — not an accessory light.
     * Exact label match so a bulb named "Homebridge Lamp" still shows.
     *
     * @param array<string, mixed> $row
     */
    public static function looksLikeMatterBridgeShell(array $row): bool
    {
        $name = trim((string) ($row['name'] ?? ''));
        $defaultName = trim((string) ($row['default_name'] ?? ''));
        $source = trim((string) ($row['source'] ?? ''));
        $product = trim((string) ($row['product'] ?? ''));
        // Display name or Matter default exactly Homebridge/HA → hide the host tile.
        // Link Matter used to force home.json names["N:1"] = "Homebridge".
        foreach ([$name, $defaultName] as $label) {
            if ($label !== '' && self::labelIsMatterBridgeShell($label)) {
                return true;
            }
        }
        if ($name === '' && $defaultName === '') {
            return self::labelIsMatterBridgeShell($source) || self::labelIsMatterBridgeShell($product);
        }

        return false;
    }

    public static function labelIsMatterBridgeShell(string $label): bool
    {
        $low = strtolower(trim(preg_replace('/\s+/u', ' ', $label) ?? $label));
        // Strip common truncation / fancy punctuation so "Homebridge 28…" still matches.
        $low = str_replace(["…", '...', '·', '•'], ' ', $low);
        $low = strtolower(trim(preg_replace('/\s+/u', ' ', $low) ?? $low));
        if ($low === '') {
            return false;
        }
        // Host token at the start. Anything after that is the bridge shell unless it
        // clearly names an accessory (Homebridge Lamp / Living Room Light).
        if (preg_match(
            '/^(homebridge|home\s*bridge|home\s*assistan(?:t)?|homeassistant|ha\s*bridge|matter\s*bridge)\b(.*)$/',
            $low,
            $m
        ) !== 1) {
            return false;
        }
        $rest = trim((string) ($m[2] ?? ''));
        if (str_starts_with($rest, 'server')) {
            $rest = trim(substr($rest, strlen('server')));
        }
        if ($rest === '') {
            return true;
        }
        if (preg_match(
            '/\b(lamp|lamps|light|lights|bulb|bulbs|plug|plugs|outlet|outlets|switch|switches|dimmer|dimmers|sensor|sensors|motion|contact|heater|heaters|fan|fans|lock|locks|valve|cover|blind|blinds|curtain|speaker|camera|doorbell)\b/',
            $rest
        ) === 1) {
            return false;
        }

        // Ids, versions, "matter", hyphens, punctuation — still the bridge host.
        return true;
    }

    public static function isUnsupportedCluster(string $error): bool
    {
        $norm = strtolower(str_replace([' ', '_'], '', $error));

        return str_contains($norm, 'unsupportedcluster') || str_contains($norm, '0xc3');
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function reclassifyRow(array $row): array
    {
        $kind = self::classifyByName(
            (string) ($row['kind'] ?? 'light'),
            (string) ($row['name'] ?? ''),
            (string) ($row['product'] ?? ''),
            (string) ($row['vendor'] ?? ''),
            (string) ($row['source'] ?? '')
        );
        $existing = strtolower(trim((string) ($row['kind'] ?? '')));
        if ($existing === 'tv') {
            $row['kind'] = 'tv';
            $row['colorable'] = false;
            $row['dimmable'] = false;

            return $row;
        }
        if ($existing === 'button' || $kind === 'button') {
            $row['kind'] = 'button';
            $row['colorable'] = false;
            $row['dimmable'] = false;
            $row['color_hs'] = false;
            $row['color_xy'] = false;
            $row['color_ct'] = false;
            $row['brightness'] = null;
            $row['color_hex'] = '';

            return $row;
        }
        if ($existing === 'sensor'
            || !empty($row['has_open'])
            || !empty($row['has_motion'])
            || isset($row['temperature'])
            || isset($row['humidity'])) {
            $kind = 'sensor';
        }
        // Hue wall-switch modules that expose On/Off control a load → plain light.
        if ($kind === 'switch' && self::switchRowIsLoadRelay($row + ['kind' => $kind])) {
            $kind = 'light';
        }
        $row['kind'] = $kind;
        if ($kind === 'heater' || $kind === 'vacuum' || $kind === 'switch' || $kind === 'sensor'
            || $kind === 'plug' || $kind === 'relay') {
            // Plugs (Fly Killer) must never keep brightness/colour from a bad light rematch.
            $row['colorable'] = false;
            $row['dimmable'] = false;
            $row['color_hs'] = false;
            $row['color_xy'] = false;
            $row['color_ct'] = false;
            $row['brightness'] = null;
            $row['color_hex'] = '';
        } elseif ($kind === 'light' && (
            self::switchRowIsLoadRelay($row + ['kind' => 'switch', 'has_on_off' => $row['has_on_off'] ?? true])
            || self::nameLooksSwitch((string) ($row['name'] ?? '') . ' ' . (string) ($row['product'] ?? ''))
        )) {
            // Promoted wall-switch / wall-module relays: On/Off only, never a slider.
            $row['colorable'] = false;
            $row['dimmable'] = false;
            $row['color_hs'] = false;
            $row['color_xy'] = false;
            $row['color_ct'] = false;
            $row['brightness'] = null;
            $row['color_hex'] = '';
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function fallbackKind(array $attributes, int $endpoint): string
    {
        if (self::endpointLooksHeater($attributes, $endpoint)) {
            return 'heater';
        }
        if (self::endpointLooksVacuum($attributes, $endpoint)) {
            return 'vacuum';
        }
        if (self::endpointLooksSensor($attributes, $endpoint)) {
            return 'sensor';
        }
        if (self::endpointHasCluster($attributes, $endpoint, self::COLOR_CONTROL)
            || self::endpointHasCluster($attributes, $endpoint, self::LEVEL_CONTROL)) {
            return 'light';
        }

        return 'switch';
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private static function thermostatPayload(array $attributes, int $endpoint): array
    {
        $hasThermo = self::endpointHasCluster($attributes, $endpoint, self::THERMOSTAT);
        $local = self::matterCelsius(self::attrRaw($attributes, $endpoint, self::THERMOSTAT, self::ATTR_LOCAL_TEMPERATURE));
        if ($local === null) {
            $local = self::matterCelsius(self::attrRaw($attributes, $endpoint, self::TEMP_MEASUREMENT, self::ATTR_MEASURED_TEMP));
        }
        $setpoint = self::matterCelsius(self::attrRaw($attributes, $endpoint, self::THERMOSTAT, self::ATTR_OCCUPIED_HEATING_SETPOINT));
        $heatMin = self::matterCelsius(self::attrRaw($attributes, $endpoint, self::THERMOSTAT, self::ATTR_MIN_HEAT_SETPOINT));
        if ($heatMin === null) {
            $heatMin = self::matterCelsius(self::attrRaw($attributes, $endpoint, self::THERMOSTAT, self::ATTR_ABS_MIN_HEAT_SETPOINT));
        }
        $heatMax = self::matterCelsius(self::attrRaw($attributes, $endpoint, self::THERMOSTAT, self::ATTR_MAX_HEAT_SETPOINT));
        if ($heatMax === null) {
            $heatMax = self::matterCelsius(self::attrRaw($attributes, $endpoint, self::THERMOSTAT, self::ATTR_ABS_MAX_HEAT_SETPOINT));
        }
        $mode = self::attrRaw($attributes, $endpoint, self::THERMOSTAT, self::ATTR_SYSTEM_MODE);
        $onFromMode = $mode !== null ? self::systemModeIsOn($mode) : null;
        $showLimits = $hasThermo || $setpoint !== null;

        return [
            'has_thermostat' => $hasThermo || $local !== null || $setpoint !== null,
            'local_temperature' => $local,
            'heating_setpoint' => $setpoint,
            'heating_min' => $heatMin ?? ($showLimits ? 5.0 : null),
            'heating_max' => $heatMax ?? ($showLimits ? 35.0 : null),
            'system_mode' => is_int($mode) || is_float($mode) ? (int) $mode : null,
            'thermostat_on' => $onFromMode,
        ];
    }

    private static function matterCelsius(mixed $raw): ?float
    {
        $number = null;
        if (is_int($raw) || is_float($raw)) {
            $number = (float) $raw;
        } elseif (is_string($raw) && is_numeric($raw)) {
            $number = (float) $raw;
        } elseif (is_array($raw)) {
            $inner = $raw['value'] ?? $raw['0'] ?? $raw[0] ?? null;
            if (is_int($inner) || is_float($inner)) {
                $number = (float) $inner;
            } elseif (is_string($inner) && is_numeric($inner)) {
                $number = (float) $inner;
            }
        }
        if ($number === null) {
            return null;
        }
        $n = (int) round($number);
        if ($n === 0x8000 || $n === -32768) {
            return null;
        }
        if ($n < -27315 || $n > 32767) {
            return null;
        }

        return round($n / 100.0, 1);
    }

    private static function systemModeIsOn(mixed $raw): ?bool
    {
        $number = null;
        if (is_int($raw) || is_float($raw)) {
            $number = (int) $raw;
        } elseif (is_string($raw) && is_numeric($raw)) {
            $number = (int) $raw;
        } elseif (is_array($raw)) {
            $inner = $raw['value'] ?? $raw['0'] ?? $raw[0] ?? null;
            if (is_int($inner) || is_float($inner) || (is_string($inner) && is_numeric($inner))) {
                $number = (int) $inner;
            }
        }
        if ($number === null) {
            return null;
        }

        return $number !== self::SYSTEM_MODE_OFF && $number !== self::SYSTEM_MODE_FAN;
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private static function vacuumPayload(array $attributes, int $endpoint): array
    {
        $runModes = self::parseModeOptions(self::attrRaw($attributes, $endpoint, self::RVC_RUN, self::ATTR_SUPPORTED_MODES));
        $cleanModes = self::parseModeOptions(self::attrRaw($attributes, $endpoint, self::RVC_CLEAN, self::ATTR_SUPPORTED_MODES));
        $runCurrent = self::attrNum($attributes, $endpoint, self::RVC_RUN, self::ATTR_CURRENT_MODE);
        $cleanCurrent = self::attrNum($attributes, $endpoint, self::RVC_CLEAN, self::ATTR_CURRENT_MODE);
        $opRaw = self::attrNum($attributes, $endpoint, self::RVC_OPERATIONAL, self::ATTR_OPERATIONAL_STATE);
        $op = $opRaw !== null ? (int) $opRaw : null;
        $runOption = null;
        foreach ($runModes as $option) {
            if ((int) ($option['mode'] ?? -1) === (int) ($runCurrent ?? -2)) {
                $runOption = $option;
                break;
            }
        }
        $cleanOption = null;
        foreach ($cleanModes as $option) {
            if ((int) ($option['mode'] ?? -1) === (int) ($cleanCurrent ?? -2)) {
                $cleanOption = $option;
                break;
            }
        }
        $runTags = [];
        foreach (is_array($runOption['tags'] ?? null) ? $runOption['tags'] : [] as $tag) {
            if (is_numeric($tag)) {
                $runTags[] = (int) $tag;
            }
        }
        $battery = self::batteryFromNode($attributes, $endpoint);
        $errorText = self::parseOperationalError(self::attrRaw($attributes, $endpoint, self::RVC_OPERATIONAL, self::ATTR_OPERATIONAL_ERROR));
        $status = self::vacuumStatusLabel($op, $runTags, $battery['complete'], $errorText);
        $areas = [];
        $selectedRaw = self::attrRaw($attributes, $endpoint, self::SERVICE_AREA, self::ATTR_SELECTED_AREAS);
        foreach (self::endpointIds($attributes) as $areaEp) {
            if ($areaEp === 0) {
                continue;
            }
            $found = self::parseAreas(self::attrRaw($attributes, $areaEp, self::SERVICE_AREA, self::ATTR_SUPPORTED_AREAS));
            if ($found === []) {
                continue;
            }
            $areas = $found;
            $selectedRaw = self::attrRaw($attributes, $areaEp, self::SERVICE_AREA, self::ATTR_SELECTED_AREAS);
            break;
        }
        if ($areas === []) {
            $areas = self::parseAreas(self::attrRaw($attributes, $endpoint, self::SERVICE_AREA, self::ATTR_SUPPORTED_AREAS));
        }
        $kind = self::vacuumCleanKind($cleanOption);
        $canMop = false;
        $canVacuumMop = false;
        $canVacuum = $cleanModes === [];
        foreach ($cleanModes as $option) {
            $optionKind = self::vacuumCleanKind($option);
            if ($optionKind === 'vacuum' || $optionKind === '') {
                $canVacuum = true;
            }
            if ($optionKind === 'mop' || $optionKind === 'vacuum_mop') {
                $canMop = true;
            }
            if ($optionKind === 'vacuum_mop') {
                $canVacuumMop = true;
            }
        }
        if ($canVacuum && $canMop) {
            $canVacuumMop = true;
        }
        if (in_array($status, ['Emptying', 'Refilling', 'Washing'], true) && $canMop && in_array($kind, ['', 'vacuum'], true)) {
            $kind = 'vacuum_mop';
            $canVacuumMop = true;
        }
        $on = in_array($status, ['Cleaning', 'Paused', 'Emptying', 'Washing', 'Refilling'], true);

        return [
            'vacuum_status' => $status,
            'vacuum_clean' => $kind !== '' ? $kind : ($canVacuum ? 'vacuum' : ''),
            'vacuum_op' => $op,
            'vacuum_battery' => $battery['percent'],
            'vacuum_charge_complete' => $battery['complete'],
            'can_vacuum' => true,
            'can_mop' => $canMop,
            'can_vacuum_mop' => $canVacuumMop,
            'can_pause' => self::endpointHasCluster($attributes, $endpoint, self::RVC_OPERATIONAL),
            'areas' => $areas,
            'selected_areas' => self::parseSelectedAreas($selectedRaw),
            'rvc_endpoint' => $endpoint,
            'on' => $on,
        ];
    }

    private static function vacuumErrorIsService(mixed $text): bool
    {
        $s = strtolower(str_replace(['_', '-'], ' ', trim((string) ($text ?? ''))));
        if ($s === '') {
            return false;
        }
        foreach ([
            'dust bin full', 'dustbin full', 'water tank empty', 'watertank empty',
            'dirty water tank full', 'emptying', 'filling', 'refill',
            'washing', 'wash mop', 'cleaning mop',
        ] as $needle) {
            if (str_contains($s, $needle)) {
                return true;
            }
        }

        return false;
    }

    private static function vacuumErrorIsReal(mixed $text): bool
    {
        $s = strtolower(trim((string) ($text ?? '')));
        if (in_array($s, ['', '0', 'error 0', 'error (0)', 'noerror', 'no error', 'none'], true)) {
            return false;
        }

        return !self::vacuumErrorIsService($text);
    }

    private static function vacuumServiceStatus(?int $op, string $errorText = ''): string
    {
        if ($op === self::OP_EMPTYING) {
            return 'Emptying';
        }
        if ($op === self::OP_WASHING) {
            return 'Washing';
        }
        if ($op === self::OP_FILLING) {
            return 'Refilling';
        }
        $s = strtolower(str_replace(['_', '-'], ' ', $errorText));
        foreach (['dust bin full', 'dustbin full', 'dirty water', 'emptying'] as $needle) {
            if (str_contains($s, $needle)) {
                return 'Emptying';
            }
        }
        foreach (['water tank empty', 'watertank empty', 'filling', 'refill'] as $needle) {
            if (str_contains($s, $needle)) {
                return 'Refilling';
            }
        }
        foreach (['washing', 'wash mop', 'cleaning mop'] as $needle) {
            if (str_contains($s, $needle)) {
                return 'Washing';
            }
        }

        return '';
    }

    private static function parseOperationalError(mixed $raw): string
    {
        $current = $raw;
        if (is_array($current) && array_key_exists('value', $current)) {
            $current = $current['value'];
        }
        if ($current === null || $current === 0 || $current === 0.0 || $current === '0' || $current === '') {
            return '';
        }
        $code = 0;
        if (is_int($current) || is_float($current)) {
            $code = (int) $current;
        } elseif (is_array($current)) {
            $val = $current['errorStateID'] ?? $current['error_state_id'] ?? $current['ErrorStateID'] ?? $current['0'] ?? $current[0] ?? null;
            if (is_numeric($val)) {
                $code = (int) $val;
            }
            $label = trim((string) ($current['errorStateLabel'] ?? $current['error_state_label'] ?? $current['ErrorStateLabel'] ?? $current['1'] ?? $current[1] ?? ''));
            if ($label !== '') {
                return $label;
            }
        } else {
            return trim((string) $current);
        }
        if ($code <= 0) {
            return '';
        }
        $names = [
            1 => 'Unable to start',
            2 => 'Unable to complete',
            3 => 'Command invalid in this state',
            0x40 => 'Failed to find dock',
            0x41 => 'Stuck',
            0x42 => 'Dust bin missing',
            0x43 => 'Dust bin full',
            0x44 => 'Water tank empty',
            0x45 => 'Water tank missing',
            0x46 => 'Water tank lid open',
            0x47 => 'Mop pad missing',
            0x48 => 'Low battery',
            0x4A => 'Dirty water tank full',
        ];

        return $names[$code] ?? ('Error ' . $code);
    }

    /**
     * @param list<int> $runTags
     */
    private static function vacuumStatusLabel(?int $op, array $runTags, bool $chargeComplete = false, string $errorText = ''): string
    {
        if ($op === self::OP_ERROR && self::vacuumErrorIsReal($errorText)) {
            return 'Error';
        }
        $service = self::vacuumServiceStatus($op, $errorText);
        if ($service !== '') {
            return $service;
        }
        if ($op === self::OP_UPDATING_MAPS) {
            return 'Mapping';
        }
        if ($op === self::OP_PAUSED) {
            return 'Paused';
        }
        if ($op === self::OP_SEEKING) {
            return 'Returning';
        }
        if ($op === self::OP_DOCKED || $op === self::OP_CHARGING) {
            return 'Docked';
        }
        if (in_array(self::RUN_MAPPING, $runTags, true)) {
            return 'Mapping';
        }
        if ($op === self::OP_RUNNING || in_array(self::RUN_CLEANING, $runTags, true)) {
            return 'Cleaning';
        }

        return 'Idle';
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array{percent: ?int, complete: bool}
     */
    private static function batteryFromNode(array $attributes, int $preferred): array
    {
        $percent = null;
        $chargeState = null;
        $endpoints = [];
        foreach (array_merge([$preferred, 0, 1, 2, 3], self::endpointIds($attributes)) as $ep) {
            if (!in_array($ep, $endpoints, true)) {
                $endpoints[] = $ep;
            }
        }
        foreach ($endpoints as $ep) {
            $rawState = self::attrNum($attributes, $ep, self::POWER_SOURCE, self::ATTR_BAT_CHARGE_STATE);
            $found = self::decodeBatPercent(self::attrRaw($attributes, $ep, self::POWER_SOURCE, self::ATTR_BAT_PERCENT_REMAINING));
            if ($rawState !== null && $chargeState === null) {
                $chargeState = (int) $rawState;
            }
            if ($found !== null && $percent === null) {
                $percent = $found;
            }
        }
        $complete = $chargeState === self::BAT_CHARGE_IS_AT_FULL_CHARGE
            || $chargeState === self::BAT_CHARGE_IS_NOT_CHARGING
            || ($percent !== null && $percent >= 100);

        return ['percent' => $percent, 'complete' => $complete];
    }

    /**
     * @param array<string, mixed>|null $option
     */
    private static function vacuumCleanKind(?array $option): string
    {
        if ($option === null) {
            return 'vacuum';
        }
        $tags = [];
        foreach (is_array($option['tags'] ?? null) ? $option['tags'] : [] as $tag) {
            if (is_numeric($tag)) {
                $tags[] = (int) $tag;
            }
        }
        $label = strtolower(str_replace(['&', '+'], ' ', (string) ($option['label'] ?? '')));
        $hasVacTag = in_array(self::CLEAN_VACUUM, $tags, true);
        $hasMopTag = in_array(self::CLEAN_MOP, $tags, true);
        $hasComboTag = in_array(self::CLEAN_VACUUM_THEN_MOP, $tags, true);
        $hasDeepTag = in_array(self::CLEAN_DEEP, $tags, true);
        $hasVacWord = str_contains($label, 'vac') || str_contains($label, 'sweep');
        $hasMopWord = str_contains($label, 'mop');
        if ($hasComboTag || ($hasVacTag && $hasMopTag) || ($hasVacWord && $hasMopWord)) {
            return 'vacuum_mop';
        }
        if (($hasMopTag && !$hasVacTag) || ($hasMopWord && !$hasVacWord)) {
            return 'mop';
        }
        if ($hasVacTag || $hasVacWord || $hasDeepTag) {
            return 'vacuum';
        }

        return 'vacuum';
    }

    /**
     * @param list<array{mode: int, label: string, tags: list<int>}> $options
     * @param list<int> $tags
     */
    private static function modeHasTagOrWord(array $options, array $tags, string $word): bool
    {
        foreach ($options as $option) {
            foreach (is_array($option['tags'] ?? null) ? $option['tags'] : [] as $tag) {
                if (in_array((int) $tag, $tags, true)) {
                    return true;
                }
            }
            if (str_contains(strtolower((string) ($option['label'] ?? '')), $word)) {
                return true;
            }
        }

        return false;
    }

    /**
     * python-matter-server sometimes wraps arrays in {value: ...}.
     *
     * @return list<mixed>
     */
    private static function unwrapList(mixed $raw): array
    {
        $current = $raw;
        for ($i = 0; $i < 4; $i++) {
            if (!is_array($current)) {
                return [];
            }
            if (array_key_exists('areaID', $current) || array_key_exists('mode', $current) || array_key_exists('label', $current)) {
                return [$current];
            }
            if (array_key_exists('value', $current) && !array_key_exists('areaID', $current) && !array_key_exists('mode', $current)) {
                $current = $current['value'];
                continue;
            }
            if (array_key_exists('Value', $current) && count($current) === 1) {
                $current = $current['Value'];
                continue;
            }
            break;
        }
        if (!is_array($current)) {
            return [];
        }
        if ($current !== [] && !array_is_list($current)) {
            $keys = array_keys($current);
            $numeric = true;
            foreach ($keys as $key) {
                if (!is_int($key) && !(is_string($key) && ctype_digit($key))) {
                    $numeric = false;
                    break;
                }
            }
            if ($numeric) {
                ksort($current, SORT_NUMERIC);

                return array_values($current);
            }
        }

        return array_is_list($current) ? $current : [];
    }

    /**
     * @return list<array{mode: int, label: string, tags: list<int>}>
     */
    private static function parseModeOptions(mixed $raw): array
    {
        $out = [];
        foreach (self::unwrapList($raw) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $mode = $item['mode'] ?? $item['Mode'] ?? $item['1'] ?? $item[1] ?? null;
            if (!is_numeric($mode)) {
                continue;
            }
            $label = $item['label'] ?? $item['Label'] ?? $item['0'] ?? $item[0] ?? '';
            $tagsRaw = $item['modeTags'] ?? $item['mode_tags'] ?? $item['ModeTags'] ?? $item['2'] ?? $item[2] ?? [];
            $tags = [];
            foreach (self::unwrapList($tagsRaw) as $tag) {
                $val = is_array($tag) ? ($tag['value'] ?? $tag['1'] ?? $tag[1] ?? null) : $tag;
                if (is_numeric($val)) {
                    $tags[] = (int) $val;
                }
            }
            $out[] = ['mode' => (int) $mode, 'label' => is_string($label) ? $label : '', 'tags' => $tags];
        }

        return $out;
    }

    /** @var list<string> */
    private const AREA_TYPE_LABELS = [
        'Aisle',
        'Attic',
        'Back door',
        'Back yard',
        'Balcony',
        'Bathroom',
        'Bedroom',
        'Border',
        'Boxroom',
        'Breakfast room',
        'Carport',
        'Cellar',
        'Cloakroom',
        'Closet',
        'Conservatory',
        'Corridor',
        'Craft room',
        'Cupboard',
        'Deck',
        'Den',
        'Dining',
        'Drawing room',
        'Dressing room',
        'Driveway',
        'Elevator',
        'Ensuite',
        'Entrance',
        'Entryway',
        'Family room',
        'Foyer',
        'Game room',
        'Garage',
        'Garage door',
        'Garden',
        'Garden door',
        'Guest bathroom',
        'Guest bedroom',
        'Guest room',
        'Gym',
        'Hallway',
        'Home office',
        'Kids room',
        'Kitchen',
        'Laundry room',
        'Lawn',
        'Library',
        'Living room',
        'Lounge',
        'Media room',
        'Mud room',
        'Music room',
        'Nursery',
        'Office',
        'Outdoor kitchen',
        'Outside',
        'Pantry',
        'Parking lot',
        'Parlor',
        'Patio',
        'Play room',
        'Pool room',
        'Porch',
        'Primary bathroom',
        'Primary bedroom',
        'Ramp',
        'Reception room',
        'Recreation room',
        'Roof',
        'Sauna',
        'Scullery',
        'Sewing room',
        'Shed',
        'Side door',
        'Side yard',
        'Sitting room',
        'Snug',
        'Spa',
        'Staircase',
        'Steam room',
        'Storage room',
        'Studio',
        'Study',
        'Sun room',
        'Swimming pool',
        'Terrace',
        'Toilet',
        'Utility room',
        'Ward',
        'Workshop',
    ];

    /**
     * @return list<array{id: int, name: string}>
     */
    private static function parseAreas(mixed $raw): array
    {
        $out = [];
        foreach (self::unwrapList($raw) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $id = $item['areaID'] ?? $item['area_id'] ?? $item['AreaID'] ?? $item['0'] ?? $item[0] ?? null;
            if (!is_numeric($id)) {
                continue;
            }
            $name = self::parseAreaName($item);
            if ($name === '') {
                $name = 'Room ' . (int) $id;
            }
            $out[] = ['id' => (int) $id, 'name' => substr($name, 0, 40)];
        }

        return $out;
    }

    /**
     * @param array<string|int, mixed> $item
     */
    private static function parseAreaName(array $item): string
    {
        $areaInfo = $item['areaInfo'] ?? $item['area_info'] ?? $item['AreaInfo'] ?? $item['2'] ?? $item[2] ?? null;
        $loc = null;
        if (is_array($areaInfo)) {
            $loc = $areaInfo['locationInfo'] ?? $areaInfo['location_info'] ?? $areaInfo['LocationInfo'] ?? $areaInfo['0'] ?? $areaInfo[0] ?? null;
        }
        $name = self::locationDescriptorName($loc);
        if ($name === '') {
            $name = self::locationDescriptorName($areaInfo);
        }
        if ($name === '') {
            $name = self::locationDescriptorName($item['locationInfo'] ?? $item['location_info'] ?? $item['LocationInfo'] ?? null);
        }
        if ($name === '') {
            $name = self::cleanAreaName($item['name'] ?? $item['label'] ?? $item['Name'] ?? '');
        }
        if ($name === '') {
            $name = self::locationDescriptorType($loc);
            if ($name === '') {
                $name = self::locationDescriptorType($areaInfo);
            }
            if ($name === '') {
                $name = self::locationDescriptorType($item['locationInfo'] ?? $item['location_info'] ?? $item['LocationInfo'] ?? null);
            }
        }

        return $name;
    }

    private static function cleanAreaName(mixed $name): string
    {
        if (!is_string($name)) {
            return '';
        }
        $text = trim($name);
        if ($text === '') {
            return '';
        }
        $key = strtolower(trim($text, ' .'));
        if (in_array($key, ['unnamed', 'unknown', 'unknown area', 'n/a', 'na', 'none', 'null', 'room'], true)) {
            return '';
        }

        return $text;
    }

    private static function locationDescriptorName(mixed $info, int $depth = 0): string
    {
        if ($depth > 4 || $info === null) {
            return '';
        }
        if (is_string($info)) {
            return self::cleanAreaName($info);
        }
        if (is_array($info) && array_is_list($info) && $info !== []) {
            return self::locationDescriptorName($info[0], $depth + 1);
        }
        if (!is_array($info)) {
            return '';
        }
        $name = $info['locationName'] ?? $info['location_name'] ?? $info['LocationName'] ?? $info['0'] ?? $info[0] ?? null;
        if (is_array($name)) {
            $found = self::locationDescriptorName($name, $depth + 1);
            if ($found !== '') {
                return $found;
            }
        } else {
            $found = self::cleanAreaName(is_string($name) ? $name : '');
            if ($found !== '') {
                return $found;
            }
        }
        $loc = $info['locationInfo'] ?? $info['location_info'] ?? $info['LocationInfo'] ?? null;
        if ($loc !== null && $loc !== $info) {
            return self::locationDescriptorName($loc, $depth + 1);
        }

        return '';
    }

    private static function locationDescriptorType(mixed $info, int $depth = 0): string
    {
        if ($depth > 4 || !is_array($info)) {
            return '';
        }
        $tag = $info['areaType'] ?? $info['area_type'] ?? $info['AreaType'] ?? $info['2'] ?? $info[2] ?? null;
        if (is_array($tag)) {
            $tag = $tag['value'] ?? $tag['Value'] ?? $tag['0'] ?? $tag[0] ?? null;
        }
        if (is_numeric($tag)) {
            $n = (int) $tag;
            if ($n >= 0 && $n < count(self::AREA_TYPE_LABELS)) {
                return self::AREA_TYPE_LABELS[$n];
            }
        }
        $loc = $info['locationInfo'] ?? $info['location_info'] ?? $info['LocationInfo'] ?? $info['0'] ?? $info[0] ?? null;
        if (is_array($loc) && $loc !== $info) {
            return self::locationDescriptorType($loc, $depth + 1);
        }

        return '';
    }

    /**
     * @return list<int>
     */
    private static function parseSelectedAreas(mixed $raw): array
    {
        $out = [];
        foreach (self::unwrapList($raw) as $item) {
            $val = is_array($item) ? ($item['0'] ?? $item[0] ?? $item['value'] ?? $item['areaID'] ?? $item['AreaID'] ?? null) : $item;
            if (is_numeric($val)) {
                $out[] = (int) $val;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function endpointLooksHeater(array $attributes, int $endpoint): bool
    {
        return self::endpointHasCluster($attributes, $endpoint, self::THERMOSTAT);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function endpointLooksVacuum(array $attributes, int $endpoint): bool
    {
        return self::endpointHasCluster($attributes, $endpoint, self::RVC_RUN)
            || self::endpointHasCluster($attributes, $endpoint, self::RVC_CLEAN)
            || self::endpointHasCluster($attributes, $endpoint, self::RVC_OPERATIONAL);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function endpointLooksAccessory(array $attributes, int $endpoint): bool
    {
        return self::endpointLooksHeater($attributes, $endpoint)
            || self::endpointLooksVacuum($attributes, $endpoint)
            || self::endpointLooksSensor($attributes, $endpoint);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function endpointLooksClimateSensor(array $attributes, int $endpoint): bool
    {
        return self::endpointHasCluster($attributes, $endpoint, self::TEMP_MEASUREMENT)
            || self::endpointHasCluster($attributes, $endpoint, self::HUMIDITY_MEASUREMENT);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function endpointLooksContactSensor(array $attributes, int $endpoint): bool
    {
        return self::endpointHasCluster($attributes, $endpoint, self::BOOLEAN_STATE);
    }

    /**
     * Contact Sensor StateValue is the contact: TRUE is closed, FALSE is open.
     * MYGGBETT and PARASOLL follow that, and so does Apple Home.
     */
    private static function contactStateIsOpen(mixed $raw): ?bool
    {
        if ($raw === null) {
            return null;
        }

        return !self::attrBool($raw);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function endpointLooksOccupancySensor(array $attributes, int $endpoint): bool
    {
        return self::endpointHasCluster($attributes, $endpoint, self::OCCUPANCY_SENSING);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function endpointLooksSensor(array $attributes, int $endpoint): bool
    {
        return self::endpointLooksClimateSensor($attributes, $endpoint)
            || self::endpointLooksContactSensor($attributes, $endpoint)
            || self::endpointLooksOccupancySensor($attributes, $endpoint);
    }

    private static function matterOccupancyOccupied(mixed $raw): ?bool
    {
        if (is_bool($raw)) {
            return $raw;
        }
        if (!is_numeric($raw)) {
            return null;
        }

        return (((int) $raw) & 0x01) !== 0;
    }

    private static function matterHumidityPercent(mixed $raw): ?float
    {
        if (!is_numeric($raw)) {
            return null;
        }
        $n = (int) round((float) $raw);
        if ($n < 0 || $n > 10000) {
            return null;
        }

        return round($n / 100.0, 1);
    }

    private static function matterPowerWatts(mixed $raw): ?float
    {
        if (!is_numeric($raw)) {
            return null;
        }
        $number = (float) $raw;
        if ($number < 0 || $number > 1_000_000_000) {
            return null;
        }

        return round($number / 1000.0, 1);
    }

    private static function matterMillivoltsToVolts(mixed $raw): ?float
    {
        if (!is_numeric($raw)) {
            return null;
        }
        $number = (float) $raw;
        if ($number < 0 || $number > 1_000_000_000) {
            return null;
        }

        return round($number / 1000.0, 1);
    }

    private static function matterMilliampsToAmps(mixed $raw): ?float
    {
        if (!is_numeric($raw)) {
            return null;
        }
        $number = (float) $raw;
        if ($number < 0 || $number > 1_000_000_000) {
            return null;
        }

        return round($number / 1000.0, 3);
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private static function electricalPayload(array $attributes, int $endpoint): array
    {
        if (!self::endpointHasCluster($attributes, $endpoint, self::ELECTRICAL_POWER)) {
            return [];
        }
        $out = [];
        $power = self::matterPowerWatts(self::attrRaw($attributes, $endpoint, self::ELECTRICAL_POWER, self::ATTR_ACTIVE_POWER));
        if ($power !== null) {
            $out['power_w'] = $power;
        }
        $voltage = self::matterMillivoltsToVolts(
            self::attrRaw($attributes, $endpoint, self::ELECTRICAL_POWER, self::ATTR_RMS_VOLTAGE)
        );
        if ($voltage === null) {
            $voltage = self::matterMillivoltsToVolts(
                self::attrRaw($attributes, $endpoint, self::ELECTRICAL_POWER, self::ATTR_VOLTAGE)
            );
        }
        if ($voltage !== null) {
            $out['voltage_v'] = $voltage;
        }
        $current = self::matterMilliampsToAmps(
            self::attrRaw($attributes, $endpoint, self::ELECTRICAL_POWER, self::ATTR_RMS_CURRENT)
        );
        if ($current === null) {
            $current = self::matterMilliampsToAmps(
                self::attrRaw($attributes, $endpoint, self::ELECTRICAL_POWER, self::ATTR_ACTIVE_CURRENT)
            );
        }
        if ($current !== null) {
            $out['current_a'] = $current;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private static function nodeElectricalMetrics(array $attributes): array
    {
        $merged = [];
        foreach (self::endpointIds($attributes) as $endpoint) {
            foreach (self::electricalPayload($attributes, $endpoint) as $key => $value) {
                if ($value !== null) {
                    $merged[$key] = $value;
                }
            }
        }
        if (!isset($merged['power_w'])) {
            foreach (self::endpointIds($attributes) as $endpoint) {
                if (!self::endpointHasCluster($attributes, $endpoint, self::ELECTRICAL_MEASUREMENT)) {
                    continue;
                }
                $raw = self::attrRaw($attributes, $endpoint, self::ELECTRICAL_MEASUREMENT, self::ATTR_LEGACY_ACTIVE_POWER);
                if (!is_numeric($raw)) {
                    continue;
                }
                $merged['power_w'] = round(((float) $raw) / 10.0, 1);
                break;
            }
        }

        return $merged;
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private static function sensorPayload(array $attributes, int $endpoint): array
    {
        $temp = self::matterCelsius(self::attrRaw($attributes, $endpoint, self::TEMP_MEASUREMENT, self::ATTR_MEASURED_TEMP));
        $humidity = self::matterHumidityPercent(
            self::attrRaw($attributes, $endpoint, self::HUMIDITY_MEASUREMENT, self::ATTR_MEASURED_HUMIDITY)
        );
        $borrowed = 0;
        if ($humidity === null && $temp !== null) {
            [$humidity, $borrowed] = self::siblingHumidity($attributes, $endpoint);
        }
        $hasOpen = self::endpointLooksContactSensor($attributes, $endpoint);
        $open = null;
        if ($hasOpen) {
            $raw = self::attrRaw($attributes, $endpoint, self::BOOLEAN_STATE, self::ATTR_BOOL_STATE_VALUE);
            if ($raw !== null) {
                $open = self::contactStateIsOpen($raw);
            }
        }
        $hasMotion = self::endpointLooksOccupancySensor($attributes, $endpoint);
        $motion = null;
        if ($hasMotion) {
            $rawOcc = self::attrRaw($attributes, $endpoint, self::OCCUPANCY_SENSING, self::ATTR_OCCUPANCY);
            if ($rawOcc !== null) {
                $motion = self::matterOccupancyOccupied($rawOcc);
            }
        }
        $parts = [];
        if ($open === true) {
            $parts[] = 'Open';
        } elseif ($open === false) {
            $parts[] = 'Closed';
        }
        if ($motion === true) {
            $parts[] = 'Motion';
        }
        if ($temp !== null) {
            $parts[] = $temp . '°';
        }
        if ($humidity !== null) {
            $parts[] = (string) (int) round($humidity) . '% RH';
        }
        if ($parts === [] && $hasMotion && $motion === false) {
            $parts[] = 'OK';
        }
        if ($open !== null) {
            $on = (bool) $open;
        } elseif ($motion !== null) {
            $on = (bool) $motion;
        } else {
            $on = false;
        }

        $payload = [
            'temperature' => $temp,
            'humidity' => $humidity,
            'has_open' => $hasOpen,
            'open' => $open,
            'has_motion' => $hasMotion,
            'motion' => $motion,
            // Stamp only while occupied; Home remembers the last rising edge after clear.
            'motion_at' => $motion === true ? time() : 0,
            'status' => $parts !== [] ? implode(' · ', $parts) : '',
            'on' => $on,
        ];
        if ($borrowed > 0) {
            $payload['climate_endpoints'] = [$endpoint, $borrowed];
        }

        return $payload;
    }

    /**
     * Humidity measured on another endpoint of the same TIMMERFLOTTE node.
     *
     * @param array<string, mixed> $attributes
     * @return array{0: ?float, 1: int}
     */
    private static function siblingHumidity(array $attributes, int $endpoint): array
    {
        $ids = self::endpointIds($attributes);
        sort($ids, SORT_NUMERIC);
        foreach ($ids as $other) {
            $other = (int) $other;
            if ($other <= 0 || $other === $endpoint) {
                continue;
            }
            $value = self::matterHumidityPercent(
                self::attrRaw($attributes, $other, self::HUMIDITY_MEASUREMENT, self::ATTR_MEASURED_HUMIDITY)
            );
            if ($value !== null) {
                return [$value, $other];
            }
        }

        return [null, 0];
    }

    /**
     * @param array<string, mixed> $attributes
     */

    /**
     * @param array<string, mixed> $attributes
     */
    private static function attrStr(array $attributes, int $endpoint, int $cluster, int $attr): string
    {
        $val = $attributes[self::attrKey($endpoint, $cluster, $attr)] ?? null;
        if (is_string($val) && trim($val) !== '') {
            return trim($val);
        }

        return '';
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function attrRaw(array $attributes, int $endpoint, int $cluster, int $attr): mixed
    {
        $key = self::attrKey($endpoint, $cluster, $attr);
        if (array_key_exists($key, $attributes)) {
            return $attributes[$key];
        }
        foreach ($attributes as $stored => $val) {
            if (self::parseAttrPath($stored) === [$endpoint, $cluster, $attr]) {
                return $val;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function eventNumber(mixed $value): ?float
    {
        if ($value === null || is_bool($value)) {
            return null;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (is_string($value) && is_numeric(trim($value))) {
            return (float) $value;
        }
        if (is_array($value)) {
            foreach (['value', 'Value', 0, '0'] as $key) {
                if (array_key_exists($key, $value)) {
                    $found = self::eventNumber($value[$key]);
                    if ($found !== null) {
                        return $found;
                    }
                }
            }
        }

        return null;
    }

    private static function decodeBatPercent(mixed $raw): ?int
    {
        $n = self::eventNumber($raw);
        if ($n === null) {
            return null;
        }
        $value = (int) round($n);
        if ($value <= 0 || $value === 255 || $value > 200) {
            return null;
        }
        $percent = (int) round($value / 2.0);
        if ($percent < 1) {
            return null;
        }

        return min(100, $percent);
    }

    private static function attrNum(array $attributes, int $endpoint, int $cluster, int $attr): ?float
    {
        return self::eventNumber(self::attrRaw($attributes, $endpoint, $cluster, $attr));
    }

    /**
     * Matter On/Off may be a bool, 0/1, or a wrapped object like {"value": false}.
     * A non-empty array must not count as on.
     */
    public static function attrBool(mixed $val): bool
    {
        if ($val === null || $val === false || $val === 0 || $val === 0.0 || $val === '0') {
            return false;
        }
        if ($val === true || $val === 1 || $val === 1.0 || $val === '1') {
            return true;
        }
        if (is_string($val)) {
            $s = strtolower(trim($val));
            if (in_array($s, ['', '0', 'false', 'off', 'no', 'null', 'none'], true)) {
                return false;
            }

            return in_array($s, ['1', 'true', 'on', 'yes'], true);
        }
        if (is_array($val)) {
            foreach (['value', 'Value', 'OnOff', 'on', 0, '0'] as $key) {
                if (array_key_exists($key, $val)) {
                    return self::attrBool($val[$key]);
                }
            }

            return false;
        }

        return false;
    }

    /**
     * @param array<string, mixed> $attributes
     * @return list<int>
     */
    private static function partsList(array $attributes, int $endpoint): array
    {
        $out = [];
        foreach (self::listInts(self::attrRaw($attributes, $endpoint, self::DESCRIPTOR, self::ATTR_PARTS_LIST)) as $ep) {
            if ($ep > 0 && $ep !== $endpoint && !in_array($ep, $out, true)) {
                $out[] = $ep;
            }
        }

        return $out;
    }

    /**
     * @param list<int> $typeIds
     * @param list<int> $parts
     */
    private static function isComposedParent(array $typeIds, array $parts): bool
    {
        if ($parts === []) {
            return false;
        }

        return in_array(self::DEVTYPE_BRIDGED_NODE, $typeIds, true)
            || in_array(self::DEVTYPE_AGGREGATOR, $typeIds, true);
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<int, string>
     */
    private static function bridgedParentNames(array $attributes, string $vendor, string $product, string $source): array
    {
        $names = [];
        foreach (self::endpointIds($attributes) as $endpoint) {
            if ($endpoint === 0) {
                continue;
            }
            $typeIds = self::deviceTypeIds(self::attrRaw($attributes, $endpoint, self::DESCRIPTOR, self::ATTR_DEVICE_TYPES));
            $parts = self::partsList($attributes, $endpoint);
            if (!in_array(self::DEVTYPE_BRIDGED_NODE, $typeIds, true) || $parts === []) {
                continue;
            }
            $label = self::endpointName($attributes, $endpoint, $vendor, $product);
            if ($label === '' || self::looksLikeLeftoverHueName($label, $product, $source, $endpoint)) {
                continue;
            }
            foreach ($parts as $child) {
                if (!isset($names[$child])) {
                    $names[$child] = $label;
                }
            }
        }

        return $names;
    }

    private static function looksLikeLeftoverHueName(string $name, string $product, string $source, int $endpoint): bool
    {
        $name = trim($name);
        if ($name === '' || $endpoint <= 0) {
            return false;
        }
        if (preg_match('/^[A-Z]{2,}[A-Z0-9]*[0-9][A-Z0-9]*\s+' . preg_quote((string) $endpoint, '/') . '$/i', $name) === 1) {
            return true;
        }
        $suffix = ' ' . $endpoint;
        foreach ([$product, $source] as $base) {
            $base = trim($base);
            if ($base === '' || strcasecmp($name, $base . $suffix) !== 0) {
                continue;
            }
            $low = strtolower($base);
            if (str_contains($low, 'bridge') || preg_match('/^[a-z]{2,}[a-z0-9]*[0-9][a-z0-9]*$/', $low) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function endpointHasCluster(array $attributes, int $endpoint, int $cluster): bool
    {
        foreach ($attributes as $key => $_) {
            $parsed = self::parseAttrPath($key);
            if ($parsed !== null && $parsed[0] === $endpoint && $parsed[1] === $cluster) {
                return true;
            }
        }

        return in_array($cluster, self::listInts(self::attrRaw($attributes, $endpoint, self::DESCRIPTOR, self::ATTR_SERVER_LIST)), true);
    }

    /**
     * @param mixed $val
     * @return list<int>
     */
    private static function listInts(mixed $val): array
    {
        if (!is_array($val)) {
            return [];
        }
        $out = [];
        foreach ($val as $item) {
            $raw = null;
            if (is_int($item) || is_float($item)) {
                $raw = $item;
            } elseif (is_array($item)) {
                $raw = $item['0'] ?? $item[0] ?? $item['value'] ?? $item['clusterId'] ?? null;
            }
            if ($raw !== null && is_numeric($raw)) {
                $out[] = (int) $raw;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function endpointName(array $attributes, int $endpoint, string $vendor, string $product): string
    {
        foreach ([self::BRIDGED_BASIC, self::BASIC_INFO] as $cluster) {
            $label = self::attrStr($attributes, $endpoint, $cluster, self::ATTR_NODE_LABEL);
            if ($label !== '') {
                return substr($label, 0, 48);
            }
            $productEp = self::attrStr($attributes, $endpoint, $cluster, self::ATTR_PRODUCT_NAME);
            if ($productEp !== '') {
                return substr($productEp, 0, 48);
            }
        }
        foreach ([self::FIXED_LABEL, self::USER_LABEL] as $cluster) {
            $listed = self::labelListText(self::attrRaw($attributes, $endpoint, $cluster, 0));
            if ($listed !== '') {
                return substr($listed, 0, 48);
            }
        }
        $base = $product !== '' ? $product : ($vendor !== '' ? $vendor : 'Device');

        return substr($base . ' ' . $endpoint, 0, 48);
    }

    /**
     * @param mixed $val
     */
    private static function labelListText(mixed $val): string
    {
        if (!is_array($val)) {
            return '';
        }
        $parts = [];
        foreach ($val as $item) {
            if (!is_array($item)) {
                continue;
            }
            $text = $item['1'] ?? $item['value'] ?? $item['0'] ?? $item['label'] ?? null;
            if (is_string($text) && trim($text) !== '') {
                $parts[] = trim($text);
            }
        }

        return implode(' · ', $parts);
    }

    /**
     * @param array<string, mixed> $attributes
     * @param list<int> $typeIds
     * @return array<string, mixed>
     */
    private static function colorPayload(array $attributes, int $endpoint, array $typeIds, string $kind): array
    {
        $hasCc = self::endpointHasCluster($attributes, $endpoint, self::COLOR_CONTROL);
        $extended = in_array(self::DEVTYPE_COLOR_LIGHT, $typeIds, true)
            || in_array(self::DEVTYPE_EXTENDED_COLOR_LIGHT, $typeIds, true);
        $ctType = in_array(self::DEVTYPE_CT_LIGHT, $typeIds, true);
        $colorType = in_array(self::DEVTYPE_COLOR_LIGHT, $typeIds, true);
        $caps = self::attrNum($attributes, $endpoint, self::COLOR_CONTROL, self::ATTR_COLOR_CAPABILITIES);
        if ($caps === null) {
            $caps = self::attrNum($attributes, $endpoint, self::COLOR_CONTROL, self::ATTR_FEATURE_MAP);
        }
        $capBits = $caps !== null ? (int) $caps : 0;
        $hue = self::attrNum($attributes, $endpoint, self::COLOR_CONTROL, self::ATTR_CURRENT_HUE);
        $x = self::attrNum($attributes, $endpoint, self::COLOR_CONTROL, self::ATTR_CURRENT_X);
        $ctMin = self::attrNum($attributes, $endpoint, self::COLOR_CONTROL, self::ATTR_CT_PHYSICAL_MIN);
        $ctMax = self::attrNum($attributes, $endpoint, self::COLOR_CONTROL, self::ATTR_CT_PHYSICAL_MAX);
        $colorHs = ($capBits & (self::COLOR_CAP_HS | self::COLOR_CAP_EHUE)) !== 0;
        $colorXy = ($capBits & self::COLOR_CAP_XY) !== 0;
        $colorCt = ($capBits & self::COLOR_CAP_CT) !== 0;
        if (!$colorHs && !$colorXy && !$colorCt) {
            if ($extended) {
                $colorHs = true;
                $colorXy = true;
                $colorCt = true;
            } elseif ($colorType) {
                $colorHs = true;
                $colorXy = true;
            } elseif ($ctType) {
                $colorCt = true;
            } elseif ($hasCc && ($ctMin !== null || $ctMax !== null) && $hue === null && $x === null) {
                $colorCt = true;
            }
        }

        return [
            'colorable' => $colorHs || $colorXy,
            'color_hs' => $colorHs,
            'color_xy' => $colorXy,
            'color_ct' => $colorCt,
            'color_hex' => '',
        ];
    }

    private static function attrKey(int $endpoint, int $cluster, int $attr): string
    {
        return $endpoint . '/' . $cluster . '/' . $attr;
    }

    /**
     * @return array{0: int, 1: int, 2: int}|null
     */
    private static function parseAttrPath(mixed $key): ?array
    {
        $parts = explode('/', str_replace(' ', '', (string) $key));
        if (count($parts) < 3) {
            return null;
        }
        if (!is_numeric($parts[0]) || !is_numeric($parts[1]) || !is_numeric($parts[2])) {
            return null;
        }

        return [(int) $parts[0], (int) $parts[1], (int) $parts[2]];
    }
}

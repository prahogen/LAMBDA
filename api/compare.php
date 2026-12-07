<?php
/**
 * LAMBDA – API porovnání zdrojů (GET ?lat=..&lon=..).
 * Volá Open-Meteo i MET Norway; každý zdroj má vlastní cache (10 / 30 min).
 * Selhání jednoho zdroje nezpůsobí pád celého endpointu – vrátí se data z druhého
 * a pole errors s popisem.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';
require_once dirname(__DIR__) . '/src/Cache.php';
require_once dirname(__DIR__) . '/src/Weather/OpenMeteo.php';
require_once dirname(__DIR__) . '/src/Weather/MetNo.php';

load_app_config();

const CACHE_TTL_OPEN_METEO = 600;   // 10 minut
const CACHE_TTL_MET_NO = 1800;      // 30 minut
const COMPARE_MAX_HOURS = 48;       // kolik hodin vracet v porovnání

$latValue = query_param('lat');
$lonValue = query_param('lon');

if ($latValue === null || $lonValue === null) {
    json_response(['error' => 'Parametry lat a lon jsou povinné.'], 400);
}

$lat = parse_coordinate($latValue, -90.0, 90.0);
$lon = parse_coordinate($lonValue, -180.0, 180.0);

if ($lat === null || $lon === null) {
    json_response(['error' => 'Souřadnice jsou neplatné nebo mimo povolený rozsah (lat -90..90, lon -180..180).'], 400);
}

$coordinateKey = number_format($lat, 4, '.', '') . ':' . number_format($lon, 4, '.', '');
$openMeteoCacheKey = 'compare:open-meteo:' . $coordinateKey;
$metNoCacheKey = 'compare:met-no:' . $coordinateKey;

$cache = new Cache();

$openMeteoCached = $cache->get($openMeteoCacheKey);
$metNoCached = $cache->get($metNoCacheKey);

$fetchOpenMeteo = $openMeteoCached === null;
$fetchMetNo = $metNoCached === null;

$openMeteo = $openMeteoCached;
$metNo = $metNoCached;
$openMeteoFromCache = !$fetchOpenMeteo;
$metNoFromCache = !$fetchMetNo;
$openMeteoError = null;
$metNoError = null;

if ($fetchOpenMeteo) {
    try {
        $openMeteo = (new OpenMeteo())->forecast($lat, $lon);
        $openMeteo['source'] = 'open-meteo';
        $cache->set($openMeteoCacheKey, $openMeteo, CACHE_TTL_OPEN_METEO);
    } catch (Throwable $exception) {
        $openMeteoError = $exception->getMessage();
        error_log('LAMBDA – compare Open-Meteo selhalo: ' . $openMeteoError);
    }
}

if ($fetchMetNo) {
    try {
        $metNo = (new MetNo())->forecast($lat, $lon);
        $metNo['source'] = 'met-no';
        $cache->set($metNoCacheKey, $metNo, CACHE_TTL_MET_NO);
    } catch (Throwable $exception) {
        $metNoError = $exception->getMessage();
        error_log('LAMBDA – compare MET Norway selhalo: ' . $metNoError);
    }
}

$openMeteoHourly = is_array($openMeteo) && is_array($openMeteo['hourly'] ?? null)
    ? $openMeteo['hourly']
    : [];
$metNoHourly = is_array($metNo) && is_array($metNo['hourly'] ?? null)
    ? $metNo['hourly']
    : [];

$hours = alignHourly(
    $openMeteoHourly,
    $openMeteo['utc_offset_seconds'] ?? null,
    $metNoHourly
);

json_response([
    'lat' => $lat,
    'lon' => $lon,
    'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
    'sources' => [
        'open-meteo' => [
            'ok' => $openMeteoError === null && is_array($openMeteo),
            'data' => is_array($openMeteo) ? $openMeteo : null,
            'error' => $openMeteoError,
            'cached' => $openMeteoFromCache,
        ],
        'met-no' => [
            'ok' => $metNoError === null && is_array($metNo),
            'data' => is_array($metNo) ? $metNo : null,
            'error' => $metNoError,
            'cached' => $metNoFromCache,
        ],
    ],
    'errors' => array_filter([
        $openMeteoError !== null ? ['source' => 'open-meteo', 'message' => $openMeteoError] : null,
        $metNoError !== null ? ['source' => 'met-no', 'message' => $metNoError] : null,
    ]),
    'hours' => $hours,
]);

/**
 * Sloupí hodinové řady obou zdrojů do společných utc hodinových klíčů (Y-m-d H:00).
 * Open-Meteo vrací místní čas (posun se opraví přes utc_offset_seconds),
 * MET Norway vrací čas v UTC.
 *
 * @param array<int, array<string, mixed>> $openMeteoHourly
 * @param array<int, array<string, mixed>> $metNoHourly
 * @return array<int, array<string, mixed>>
 */
function alignHourly(array $openMeteoHourly, mixed $utcOffsetSeconds, array $metNoHourly): array
{
    $omMap = [];
    foreach ($openMeteoHourly as $row) {
        $key = toUtcHourKey($row['time'] ?? null, $utcOffsetSeconds);
        if ($key !== null) {
            $omMap[$key] = $row;
        }
    }

    $mnMap = [];
    foreach ($metNoHourly as $row) {
        $key = toUtcHourKey($row['time'] ?? null, null);
        if ($key !== null) {
            $mnMap[$key] = $row;
        }
    }

    $keys = array_unique(array_merge(array_keys($omMap), array_keys($mnMap)), SORT_REGULAR);
    sort($keys, SORT_STRING);

    $startKey = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-1 hour')->format('Y-m-d H:00');

    $hours = [];
    foreach ($keys as $key) {
        if ($key < $startKey || count($hours) >= COMPARE_MAX_HOURS) {
            continue;
        }

        $omRow = $omMap[$key] ?? null;
        $mnRow = $mnMap[$key] ?? null;

        $omTemp = is_numeric($omRow['temperature'] ?? null) ? (float) $omRow['temperature'] : null;
        $mnTemp = is_numeric($mnRow['temperature'] ?? null) ? (float) $mnRow['temperature'] : null;

        $diffC = ($omTemp !== null && $mnTemp !== null)
            ? round($omTemp - $mnTemp, 1)
            : null;

        $hours[] = [
            'time' => $key,
            'openMeteo' => [
                'temperature' => $omTemp,
                'precipitation' => is_numeric($omRow['precipitation'] ?? null) ? (float) $omRow['precipitation'] : null,
                'weather_code' => $omRow['weather_code'] ?? null,
            ],
            'metNo' => [
                'temperature' => $mnTemp,
                'precipitation' => is_numeric($mnRow['precipitation'] ?? null) ? (float) $mnRow['precipitation'] : null,
                'weather_code' => $mnRow['weather_code'] ?? null,
            ],
            'diffC' => $diffC,
        ];
    }

    return $hours;
}

/**
 * Převeď časové razítko na utc klíč hodiny (Y-m-d H:00).
 * Místní čas (Open-Meteo) se posune o utc_offset_seconds do utc.
 */
function toUtcHourKey(?string $time, mixed $utcOffsetSeconds): ?string
{
    if ($time === null || $time === '') {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s\Z', $time);
    if ($date === false) {
        $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', $time);
    }
    if ($date === false) {
        $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $time);
    }

    if ($date === false) {
        return null;
    }

    if (is_numeric($utcOffsetSeconds)) {
        $date = $date->modify((string) ((float) $utcOffsetSeconds * -1) . ' seconds');
    }

    return $date->format('Y-m-d H:00');
}

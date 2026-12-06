<?php
/**
 * LAMBDA – API proxy pro předpověď (GET ?lat=..&lon=..).
 * Funguje i při přímém přístupu na soubor i jako cíl routeru v index.php.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';
require_once dirname(__DIR__) . '/src/Db.php';
require_once dirname(__DIR__) . '/src/Http.php';
require_once dirname(__DIR__) . '/src/Cache.php';
require_once dirname(__DIR__) . '/src/Weather/OpenMeteo.php';

load_app_config();

$latValue = query_param('lat');
$lonValue = query_param('lon');

if ($latValue === null || $lonValue === null || !is_numeric($latValue) || !is_numeric($lonValue)) {
    json_response(['error' => 'Parametry lat a lon musí být čísla.'], 400);
}

$lat = (float) $latValue;
$lon = (float) $lonValue;

if (!is_finite($lat) || !is_finite($lon) || $lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
    json_response(['error' => 'Souřadnice jsou mimo povolený rozsah (lat -90..90, lon -180..180).'], 400);
}

try {
    $cache = new Cache();
    $cacheKey = 'forecast:open-meteo:' . number_format($lat, 4, '.', '') . ':' . number_format($lon, 4, '.', '');
    $forecast = $cache->remember(
        $cacheKey,
        600,
        static fn (): array => (new OpenMeteo())->forecast($lat, $lon)
    );

    json_response($forecast);
} catch (Throwable $exception) {
    error_log('LAMBDA – forecast API selhalo: ' . $exception->getMessage());
    json_response(['error' => 'Předpověď se momentálně nepodařilo načíst. Zkuste to prosím později.'], 502);
}

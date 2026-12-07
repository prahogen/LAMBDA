<?php
/**
 * LAMBDA – API proxy pro reverzní geokódování (GET ?lat=..&lon=..).
 *
 * Vrací název místa pro souřadnice zjištěné v prohlížeči. Výsledek se cacheuje
 * na 30 dní, aby se zbytečně nevolalo externí API.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';
require_once dirname(__DIR__) . '/src/Db.php';
require_once dirname(__DIR__) . '/src/Http.php';
require_once dirname(__DIR__) . '/src/Cache.php';
require_once dirname(__DIR__) . '/src/Weather/ReverseGeocoder.php';

load_app_config();

$lat = parse_coordinate(query_param('lat'), -90.0, 90.0);
$lon = parse_coordinate(query_param('lon'), -180.0, 180.0);

if ($lat === null || $lon === null) {
    json_response(['error' => 'Chybí nebo je neplatná souřadnice lat/lon.'], 400);
}

// Zaokrouhlení na ~100 m – stejné místo sdílí cache.
$cacheLat = round($lat, 3);
$cacheLon = round($lon, 3);

try {
    $cache = new Cache();
    $location = $cache->remember(
        'reverse:' . $cacheLat . ':' . $cacheLon,
        2592000,
        static fn (): array => (new ReverseGeocoder())->locate($cacheLat, $cacheLon)
    );

    json_response(['location' => $location]);
} catch (Throwable $exception) {
    error_log('LAMBDA – reverzní geokódování selhalo: ' . $exception->getMessage());
    json_response(['error' => 'Název místa se nepodařilo zjistit.'], 502);
}

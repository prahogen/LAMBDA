<?php
/**
 * LAMBDA – API proxy pro geocoding (GET ?q=Praha).
 * Výsledky se cacheují na 24 hodin, aby se neplnily limity Open-Meteo.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';
require_once dirname(__DIR__) . '/src/Db.php';
require_once dirname(__DIR__) . '/src/Http.php';
require_once dirname(__DIR__) . '/src/Cache.php';
require_once dirname(__DIR__) . '/src/Weather/OpenMeteo.php';

load_app_config();

$query = query_param('q');
if ($query === null || $query === '') {
    json_response(['error' => 'Chybí parametr q (název lokality).'], 400);
}

$length = function_exists('mb_strlen') ? mb_strlen($query, 'UTF-8') : strlen($query);
if ($length < 2 || $length > 100) {
    json_response(['error' => 'Parametr q musí mít 2 až 100 znaků.'], 400);
}

try {
    $normalizedQuery = function_exists('mb_strtolower') ? mb_strtolower($query, 'UTF-8') : strtolower($query);
    $cache = new Cache();
    $results = $cache->remember(
        'geocode:cs:' . $normalizedQuery,
        86400,
        static fn (): array => (new OpenMeteo())->geocode($query, 10)
    );

    json_response(['results' => $results]);
} catch (Throwable $exception) {
    error_log('LAMBDA – geocoding API selhalo: ' . $exception->getMessage());
    json_response(['error' => 'Vyhledávání lokalit je momentálně nedostupné.'], 502);
}

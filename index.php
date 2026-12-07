<?php
/**
 * LAMBDA – front controller.
 * Načte konfiguraci, zaregistruje routy a vykreslí view.
 */
declare(strict_types=1);

// Vlastní "autoloader" bez Composeru – třídy načítáme explicitně, připojení k DB je líné.
require_once __DIR__ . '/src/helpers.php';
require_once __DIR__ . '/src/Router.php';
require_once __DIR__ . '/src/Db.php';
require_once __DIR__ . '/src/Http.php';
require_once __DIR__ . '/src/Cache.php';
require_once __DIR__ . '/src/Weather/OpenMeteo.php';

// config.php je v .gitignore. Dokud neexistuje, použije se vzor, aby stránka nepadala.
load_app_config();

$router = new Router();

$router->get('/', static function (array $params): void {
    render_view('dashboard', [
        'params' => $params,
        'configLoaded' => APP_CONFIG_LOADED,
        'location' => null,
        'isLocation' => false,
    ], 'LAMBDA – Přehled počasí');
});

// Stránka konkrétní lokality (M3) – stejné view jako dashboard, jen s předvyplněnými daty.
$router->get('/location', static function (array $params): void {
    $lat = parse_coordinate($params['lat'] ?? null, -90.0, 90.0);
    $lon = parse_coordinate($params['lon'] ?? null, -180.0, 180.0);

    if ($lat === null || $lon === null) {
        header('Location: ' . url('/'), true, 302);
        exit;
    }

    $name = clean_text_param($params['name'] ?? null, 100);
    $country = clean_text_param($params['country'] ?? null, 100);
    $admin1 = clean_text_param($params['admin1'] ?? null, 100);

    if ($name === '') {
        $name = 'Vybraná lokalita';
    }

    render_view('dashboard', [
        'params' => $params,
        'configLoaded' => APP_CONFIG_LOADED,
        'location' => [
            'lat' => $lat,
            'lon' => $lon,
            'name' => $name,
            'country' => $country,
            'admin1' => $admin1,
        ],
        'isLocation' => true,
    ], 'LAMBDA – ' . $name);
});

// API proxy (M2) – data z Open-Meteo jdou vždy přes server, cache je v api/*.php.
foreach (['/api/forecast', '/api/forecast.php'] as $apiPath) {
    $router->get($apiPath, static function (): void {
        require __DIR__ . '/api/forecast.php';
    });
}
foreach (['/api/geocode', '/api/geocode.php'] as $apiPath) {
    $router->get($apiPath, static function (): void {
        require __DIR__ . '/api/geocode.php';
    });
}

// Stránka historie (M4).
$router->get('/history', static function (array $params): void {
    render_view('history', [
        'configLoaded' => APP_CONFIG_LOADED,
    ], 'LAMBDA – Historie');
});

// Routy budoucích stránek jsou zaregistrované už teď, aby navigace nevedla na chybu.
// Obsah se doplní v milnících M5–M6, zatím jde o informační placeholder.
$placeholderPages = [
    '/compare' => 'Porovnání',
    '/map' => 'Mapy',
    '/alerts' => 'Výstrahy',
];
foreach ($placeholderPages as $path => $label) {
    $router->get($path, static function (array $params) use ($label): void {
        render_view('404', [
            'message' => 'Stránka „' . $label . '“ je připravená k implementaci v pozdějším milníku.',
            'placeholder' => true,
        ], 'LAMBDA – ' . $label);
    });
}

// API proxy (M4) – historie a ukládání pozorování.
foreach (['/api/history', '/api/history.php'] as $apiPath) {
    $router->get($apiPath, static function (): void {
        require __DIR__ . '/api/history.php';
    });
}
foreach (['/api/observation', '/api/observation.php'] as $apiPath) {
    $router->get($apiPath, static function (): void {
        require __DIR__ . '/api/observation.php';
    });
    $router->post($apiPath, static function (): void {
        require __DIR__ . '/api/observation.php';
    });
}

try {
    $router->dispatch(
        (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
        (string) ($_SERVER['REQUEST_URI'] ?? '/'),
        url('')
    );
} catch (Throwable $exception) {
    // Chyby pouze do logu, ne do výstupu – uživatel nesmí vidět bílou stránku.
    error_log('LAMBDA: ' . $exception->getMessage());
    http_response_code(500);
    render_view('404', ['message' => 'Došlo k chybě. Zkuste to prosím později.'], 'LAMBDA – Chyba');
}

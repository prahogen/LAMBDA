<?php
/**
 * ATMOS – front controller (milník M1).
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
    ], 'ATMOS – Přehled počasí');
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

// Routy budoucích stránek jsou zaregistrované už teď, aby navigace nevedla na chybu.
// Obsah se doplní v milnících M2–M6, zatím jde o informační placeholder.
$placeholderPages = [
    '/location' => 'Lokalita',
    '/compare' => 'Porovnání',
    '/map' => 'Mapy',
    '/history' => 'Historie',
    '/alerts' => 'Výstrahy',
];
foreach ($placeholderPages as $path => $label) {
    $router->get($path, static function (array $params) use ($label): void {
        render_view('404', [
            'message' => 'Stránka „' . $label . '“ je připravená k implementaci v pozdějším milníku.',
            'placeholder' => true,
        ], 'ATMOS – ' . $label);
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
    error_log('ATMOS: ' . $exception->getMessage());
    http_response_code(500);
    render_view('404', ['message' => 'Došlo k chybě. Zkuste to prosím později.'], 'ATMOS – Chyba');
}

<?php
/**
 * ATMOS – front controller (milník M1).
 * Načte konfiguraci, zaregistruje routy a vykreslí view.
 */
declare(strict_types=1);

require_once __DIR__ . '/src/helpers.php';
require_once __DIR__ . '/src/Router.php';
require_once __DIR__ . '/src/Db.php'; // Třída je připravená, připojení se otevírá až při prvním použití.

// config.php je v .gitignore. Dokud neexistuje, použije se vzor, aby stránka nepadala.
$configFile = __DIR__ . '/config.php';
$configLoaded = is_file($configFile);
if ($configLoaded) {
    require $configFile;
} else {
    require __DIR__ . '/config.example.php';
}
if (!defined('APP_CONFIG_LOADED')) {
    define('APP_CONFIG_LOADED', $configLoaded);
}

$timezone = defined('APP_TIMEZONE') ? (string) APP_TIMEZONE : 'Europe/Prague';
date_default_timezone_set($timezone);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$router = new Router();

$router->get('/', static function (array $params): void {
    render_view('dashboard', [
        'params' => $params,
        'configLoaded' => APP_CONFIG_LOADED,
    ], 'ATMOS – Přehled počasí');
});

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

<?php
/**
 * LAMBDA – vzor konfigurace.
 * Zkopíruj do config.php a uprav hodnoty pro své prostředí.
 * config.php je v .gitignore – nikdy do repositáře nedávej reálné údaje.
 */
declare(strict_types=1);

// Veřejná URL aplikace bez koncového lomítka (pouze pro canonical odkaz).
define('APP_URL', 'https://example.com/lambda');

// Časové pásmo pro zobrazení a ukládání časů.
define('APP_TIMEZONE', 'Europe/Prague');

// Ladění: na produkci ponech false.
define('APP_DEBUG', false);

// MySQL – připojení přes PDO.
define('DB_HOST', 'localhost');
define('DB_NAME', 'lambda');
define('DB_USER', 'lambda_user');
define('DB_PASS', 'change-me');
define('DB_CHARSET', 'utf8mb4');
// Volitelné, pokud hosting používá nestandardní port:
// define('DB_PORT', 3306);

// CARTO Basemaps – API klíč (https://carto.com/basemaps/apikey/).
// Nepovinné: bez klíče CARTO vrací dlaždice s vodoznakem "API key required".
// Klíč je veřejný (posílá se z prohlížeče), ale patří jen do config.php,
// nikdy ho necommituj do gitu.
define('CARTO_API_KEY', '');

// User-Agent pro všechna serverová volání API (Open-Meteo, MET Norway, ...).
// Formát: název/verze (URL aplikace; kontaktní e-mail).
define('USER_AGENT', 'LAMBDA/0.1 (https://example.com/lambda; kontakt@example.com)');

// MET Norway vyžaduje User-Agent s názvem aplikace a kontaktem (až pro M6).
// Ponecháno pro zpětnou kompatibilitu; Http.php použije USER_AGENT.
define('MET_USER_AGENT', 'LAMBDA/0.1 (https://example.com/lambda; contact@example.com)');

// Adresář pro souborovou cache, když není dostupná databáze.
define('CACHE_DIR', __DIR__ . '/runtime/cache');

// Volitelné: vlastní CA bundle, pokud ho PHP na serveru nemá nastavený.
// define('CA_BUNDLE', 'C:\\path\\to\\ca-bundle.crt');

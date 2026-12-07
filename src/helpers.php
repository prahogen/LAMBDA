<?php
/**
 * LAMBDA – obecné pomocné funkce.
 */
declare(strict_types=1);

/**
 * Escapuje hodnotu pro výpis do HTML (ochrana proti XSS).
 */
function e(mixed $value): string
{
    if ($value === null) {
        return '';
    }
    if (is_bool($value)) {
        return $value ? '1' : '0';
    }
    if (is_array($value) || is_object($value)) {
        return '';
    }

    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Vytvoří URL v rámci aplikace. Respektuje umístění v podadresáři na hostingu.
 */
function url(string $path = '/'): string
{
    static $base = null;

    if ($base === null) {
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        $directory = str_replace('\\', '/', dirname($script));
        $base = ($directory === '.' || $directory === '/') ? '' : rtrim($directory, '/');
    }

    if ($path === '') {
        $path = '/';
    }
    if ($path[0] !== '/') {
        $path = '/' . $path;
    }

    return $base . $path;
}

/**
 * Formátuje číslo pro české prostředí. Chybí-li hodnota, vrátí pomlčku.
 */
function format_number(?float $value, int $decimals = 1): string
{
    if ($value === null || !is_finite($value)) {
        return '—';
    }

    return number_format($value, $decimals, ',', ' ');
}

/**
 * Formátuje teplotu včetně jednotky.
 */
function format_temperature(?float $value): string
{
    return $value === null ? '—' : format_number($value, 1) . ' °C';
}

/**
 * Formátuje procento včetně jednotky.
 */
function format_percent(?float $value): string
{
    return $value === null ? '—' : format_number($value, 0) . ' %';
}

/**
 * Formátuje rychlost větru včetně jednotky.
 */
function format_speed(?float $value): string
{
    return $value === null ? '—' : format_number($value, 1) . ' m/s';
}

/**
 * Načte konfiguraci aplikace (lokální config.php, jinak vzor).
 * Vrací true, když byl použit lokální config.php.
 */
function load_app_config(): bool
{
    if (defined('APP_CONFIG_LOADED')) {
        return (bool) APP_CONFIG_LOADED;
    }

    $root = dirname(__DIR__);
    $configFile = $root . '/config.php';
    $localConfig = is_file($configFile);
    require $localConfig ? $configFile : $root . '/config.example.php';

    define('APP_CONFIG_LOADED', $localConfig);
    date_default_timezone_set(defined('APP_TIMEZONE') ? (string) APP_TIMEZONE : 'Europe/Prague');
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');

    return $localConfig;
}

/**
 * Odešle JSON odpověď API a ukončí požadavek.
 */
function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');

    $json = json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );

    echo $json === false ? '{"error":"Chyba serializace odpovědi."}' : $json;
    exit;
}

/**
 * Vrátí ořezaný query parametr, nebo null když chybí / není skalární.
 */
function query_param(string $name): ?string
{
    $value = $_GET[$name] ?? null;
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        return null;
    }

    return trim((string) $value);
}

/**
 * Zvaliduje souřadnici z URL parametru. Vrací null pro nečíselnou hodnotu
 * nebo hodnotu mimo povolený rozsah.
 */
function parse_coordinate(mixed $value, float $min, float $max): ?float
{
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        return null;
    }

    $text = trim((string) $value);
    if ($text === '' || !is_numeric($text)) {
        return null;
    }

    $number = (float) $text;
    if (!is_finite($number) || $number < $min || $number > $max) {
        return null;
    }

    return $number;
}

/**
 * Vyčistí uživatelský text z URL: odstraní řídicí znaky, sjednotí mezery
 * a zkrátí na maximální délku. Výstup se vždy escapuje až při výpisu.
 */
function clean_text_param(mixed $value, int $maxLength = 100): string
{
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        return '';
    }

    $text = (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $value);
    $text = trim((string) preg_replace('/\s+/', ' ', $text));

    if ($maxLength > 0) {
        $text = function_exists('mb_substr')
            ? mb_substr($text, 0, $maxLength, 'UTF-8')
            : substr($text, 0, $maxLength);
    }

    return trim($text);
}

/**
 * Normalizuje datumový čas z vstupu na 'Y-m-d H:i:s'. Akceptuje ISO datum i časové razítko.
 * Vrací null pro neplatný nebo chybějící vstup.
 */
function parse_iso_datetime(?string $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }

    $formats = [
        'Y-m-d\TH:i:s',
        'Y-m-d\TH:i',
        'Y-m-d H:i:s',
        'Y-m-d H:i',
        'Y-m-d',
    ];

    foreach ($formats as $format) {
        $date = DateTimeImmutable::createFromFormat($format, $value);
        if ($date !== false && $date->format($format) === $value) {
            return $date->format('Y-m-d H:i:s');
        }
    }

    return null;
}

/**
 * Najde lokalitu podle souřadnic, nebo ji vytvoří. Vrací id lokality.
 */
function find_or_create_location(PDO $pdo, float $latitude, float $longitude): int
{
    $statement = $pdo->prepare(
        'SELECT id FROM locations WHERE latitude = :latitude AND longitude = :longitude LIMIT 1'
    );
    $statement->execute([':latitude' => $latitude, ':longitude' => $longitude]);
    $row = $statement->fetch();

    if (is_array($row)) {
        return (int) $row['id'];
    }

    $insert = $pdo->prepare(
        'INSERT INTO locations (name, latitude, longitude) VALUES (:name, :latitude, :longitude)'
    );
    $insert->execute([
        ':name' => '',
        ':latitude' => $latitude,
        ':longitude' => $longitude,
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Vyrendruje view uvnitř layoutu. Data jsou uvnitř view dostupná jako proměnné.
 * Výstup view je HTML od důvěryhodného kódu; všechny hodnoty se v view escapují přes e().
 */
function render_view(string $name, array $data = [], string $title = 'LAMBDA'): void
{
    if (preg_match('/^[a-z0-9_-]+$/', $name) !== 1) {
        throw new InvalidArgumentException('Neplatný název view.');
    }

    $viewFile = dirname(__DIR__) . '/views/' . $name . '.php';
    $layoutFile = dirname(__DIR__) . '/views/layout.php';
    if (!is_file($viewFile) || !is_file($layoutFile)) {
        throw new RuntimeException('Požadované view nebylo nalezeno.');
    }

    extract($data, EXTR_SKIP);

    ob_start();
    require $viewFile;
    $content = (string) ob_get_clean();

    $pageTitle = $title;
    require $layoutFile;
}

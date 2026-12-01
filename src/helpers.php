<?php
/**
 * ATMOS – obecné pomocné funkce.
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
 * Vyrendruje view uvnitř layoutu. Data jsou uvnitř view dostupná jako proměnné.
 * Výstup view je HTML od důvěryhodného kódu; všechny hodnoty se v view escapují přes e().
 */
function render_view(string $name, array $data = [], string $title = 'ATMOS'): void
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

<?php
/**
 * LAMBDA – sdílená logika pro aktivní meteorologické výstrahy.
 * Používá se jak z API endpointu (/api/alerts), tak přímo z view (/alerts),
 * aby stránka nemusela volat sama sebe přes HTTP (což u vestavěného serveru
 * uvázne, protože obsluhuje jen jeden požadavek najednou).
 */
declare(strict_types=1);

require_once __DIR__ . '/MeteoAlarm.php';
require_once dirname(__DIR__, 2) . '/src/Db.php';
require_once dirname(__DIR__, 2) . '/src/Cache.php';

/**
 * Načte aktuální výstrahy z MeteoAlarm feedu, uloží nové do tabulky `alerts`
 * a vrátí aktivní záznamy volitelně filtrované podle oblasti.
 *
 * @return array{alerts: list<array>, error: string|null}
 */
function lambda_load_alerts(?string $area): array
{
    $now = gmdate('Y-m-d H:i:s');
    $fresh = [];
    $feedError = null;
    $cache = new Cache();
    $cached = $cache->get('alerts:feed:cz');

    if (is_array($cached)) {
        // Feed se nemění každou sekundu – 10 minut šetří MeteoAlarm i dashboard.
        $fresh = $cached;
    } else {
        try {
            $fresh = (new MeteoAlarm())->fetch();
            $cache->set('alerts:feed:cz', $fresh, 600);
        } catch (Throwable $exception) {
            $feedError = $exception->getMessage();
            error_log('LAMBDA – MeteoAlarm feed selhal: ' . $feedError);
        }
    }

    $alerts = [];
    $pdo = null;
    $dbFailed = false;

    try {
        $pdo = Db::connection();

        foreach ($fresh as $alert) {
            $statement = $pdo->prepare(
                'INSERT INTO alerts (source, external_id, area, severity, title, description, valid_from, valid_to, url, hash)
                 VALUES (:source, :external_id, :area, :severity, :title, :description, :valid_from, :valid_to, :url, :hash)
                 ON DUPLICATE KEY UPDATE source = VALUES(source)'
            );
            $statement->execute($alert);
        }

        $sql = 'SELECT id, source, external_id, area, severity, title, description, valid_from, valid_to, url, hash
                FROM alerts
                WHERE valid_from <= :now AND (valid_to IS NULL OR valid_to > :now)';
        $parameters = [':now' => $now];

        if ($area !== null && $area !== '') {
            $sql .= ' AND area = :area';
            $parameters[':area'] = $area;
        }

        $sql .= ' ORDER BY valid_from DESC, id DESC';

        $statement = $pdo->prepare($sql);
        $statement->execute($parameters);
        $rows = $statement->fetchAll();
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $alerts[] = lambda_alert_row($row);
            }
        }
    } catch (Throwable $exception) {
        $dbFailed = true;
        error_log('LAMBDA – alerts DB selhalo: ' . $exception->getMessage());
    }

    if ($dbFailed || $pdo === null) {
        // Databáze nedostupná nebo neúplné schéma (chybí tabulka alerts):
        // výstrahy se musí zobrazit i tak, přímo z čerstvého feedu.
        $alerts = [];
        foreach ($fresh as $alert) {
            if ($area !== null && $area !== '' && $alert['area'] !== $area) {
                continue;
            }
            $alerts[] = [
                'id' => null,
                'source' => $alert['source'],
                'external_id' => $alert['external_id'],
                'area' => $alert['area'],
                'severity' => $alert['severity'],
                'title' => $alert['title'],
                'description' => $alert['description'],
                'valid_from' => $alert['valid_from'],
                'valid_to' => $alert['valid_to'],
                'url' => $alert['url'],
                'color' => $alert['color'],
            ];
        }
    }

    usort($alerts, static fn (array $a, array $b): int => strcmp($b['valid_from'] ?? '', $a['valid_from'] ?? ''));

    return ['alerts' => $alerts, 'error' => $feedError];
}

/**
 * Přemapuje řádek z tabulky alerts na kontrakt API.
 *
 * @return array{id: int, source: string, external_id: string, area: string, severity: string, title: string, description: string, valid_from: string, valid_to: string, url: string, color: string}
 */
function lambda_alert_row(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'source' => (string) $row['source'],
        'external_id' => (string) $row['external_id'],
        'area' => (string) $row['area'],
        'severity' => (string) $row['severity'],
        'title' => (string) $row['title'],
        'description' => (string) $row['description'],
        'valid_from' => (string) $row['valid_from'],
        'valid_to' => (string) $row['valid_to'],
        'url' => (string) $row['url'],
        'color' => lambda_severity_color((string) $row['severity']),
    ];
}

function lambda_severity_color(string $severity): string
{
    return match ($severity) {
        'Minor' => '#f0a878',
        'Moderate' => '#e09a4d',
        'Severe' => '#e8798a',
        'Extreme' => '#a83a4a',
        default => '#f0a878',
    };
}

/**
 * Normalizuje text pro hledání – malá písmena, bez diakritiky a přebytečných mezer.
 */
function lambda_search_normalize(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }

    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if (is_string($converted) && $converted !== '') {
            $text = $converted;
        }
    }

    $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    $text = (string) preg_replace('/\s+/', ' ', $text);

    return trim($text);
}

/**
 * Vrátí české ekvivalenty anglických jevů z feedu, aby šlo hledat česky.
 * Hledaný text i výstup jsou normalizované (bez diakritiky, malá písmena).
 */
function lambda_alert_czech_keywords(string $text): string
{
    $normalized = lambda_search_normalize($text);
    if ($normalized === '') {
        return '';
    }

    $map = [
        'snow' => 'snih snezeni snihovy snihova',
        'ice' => 'led naledi ledovka namraza',
        'wind' => 'vitr vetrny vetrna',
        'rain' => 'dest destovy destova srazky',
        'thunderstorm' => 'bourka bourky bourka',
        'fog' => 'mlha mlhy',
        'high temperature' => 'horko vedro vysoke teploty',
        'low temperature' => 'mraz nizke teploty zima',
        'extreme high temperature' => 'horko vedro extremni teploty',
        'extreme low temperature' => 'mraz extremni zima',
        'avalanche' => 'lavina laviny lavinovy',
        'forest fire' => 'pozar pozary',
        'drought' => 'sucho',
        'flood' => 'povoden povodne zaplava',
        'blizzard' => 'vanice',
        'hail' => 'kroupy',
        'tornado' => 'tornado',
        'coastal event' => 'pobrezi',
        'warning' => 'vystraha vystrahy',
        'yellow' => 'zluta',
        'orange' => 'oranzova',
        'red' => 'cervena',
        'czechia' => 'cesko ceska',
    ];

    $keywords = [];
    foreach ($map as $needle => $czech) {
        if (str_contains($normalized, $needle)) {
            $keywords[] = $czech;
        }
    }

    return implode(' ', $keywords);
}

/**
 * Vrátí normalizovaný text výstrahy, ve kterém se hledá.
 */
function lambda_alert_search_haystack(array $alert): string
{
    $base = lambda_search_normalize(implode(' ', [
        (string) ($alert['title'] ?? ''),
        (string) ($alert['area'] ?? ''),
        (string) ($alert['description'] ?? ''),
        (string) ($alert['severity'] ?? ''),
        (string) ($alert['source'] ?? ''),
    ]));

    return trim($base . ' ' . lambda_alert_czech_keywords($base));
}

/**
 * Zjistí, zda výstraha odpovídá hledanému výrazu. Všechny slova musí být obsažena.
 */
function lambda_alert_matches(array $alert, string $query): bool
{
    $normalized = lambda_search_normalize($query);
    if ($normalized === '') {
        return true;
    }

    $haystack = lambda_alert_search_haystack($alert);
    foreach (preg_split('/\s+/', $normalized) ?: [] as $term) {
        if ($term !== '' && !str_contains($haystack, $term)) {
            return false;
        }
    }

    return true;
}

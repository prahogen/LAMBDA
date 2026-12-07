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

    try {
        $fresh = (new MeteoAlarm())->fetch();
    } catch (Throwable $exception) {
        $feedError = $exception->getMessage();
        error_log('LAMBDA – MeteoAlarm feed selhal: ' . $feedError);
    }

    $alerts = [];
    $pdo = null;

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
        error_log('LAMBDA – alerts DB selhalo: ' . $exception->getMessage());
    }

    if ($pdo === null) {
        // Databáze nedostupná – vrátíme čerstvá data z feedu (bez id z DB),
        // volitelná filtrace podle oblasti se uplatní přímo zde.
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

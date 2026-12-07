<?php
/**
 * LAMBDA – historie uložených předpovědí (GET ?lat=..&lon=..&from=..&to=..&limit=..&source=..).
 *
 * Vrací pole záznamů z forecast_points seřazených časově. Při nedostupné databázi
 * vrací prázdné pole (HTTP 200), aby klientská aplikace nespadla.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';
require_once dirname(__DIR__) . '/src/Db.php';

load_app_config();

$lat = parse_coordinate(query_param('lat'), -90.0, 90.0);
$lon = parse_coordinate(query_param('lon'), -180.0, 180.0);
if ($lat === null || $lon === null) {
    json_response([
        'error' => 'Parametry lat a lon musí být čísla v rozsahu lat -90..90, lon -180..180.',
    ], 400);
}

$source = query_param('source');
if ($source !== null && !in_array($source, ['open-meteo', 'met-no'], true)) {
    json_response(['error' => 'Neplatný parametr source (povoleno: open-meteo, met-no).'], 400);
}

$from = parse_iso_datetime(query_param('from'));
if (query_param('from') !== null && $from === null) {
    json_response(['error' => 'Parametr from musí být platné datum ve formátu ISO (YYYY-MM-DD).'], 400);
}

$to = parse_iso_datetime(query_param('to'));
if (query_param('to') !== null && $to === null) {
    json_response(['error' => 'Parametr to musí být platné datum ve formátu ISO (YYYY-MM-DD).'], 400);
}

$limitRaw = query_param('limit');
$limit = null;
if ($limitRaw !== null) {
    $limit = (int) $limitRaw;
    if ($limit < 1 || $limit > 1000) {
        json_response(['error' => 'Parametr limit musí být v rozsahu 1..1000.'], 400);
    }
}
$limit ??= 168;

try {
    $pdo = Db::connection();
} catch (Throwable $exception) {
    // Databáze není dostupná – vrátíme prázdné pole, aplikace nesmí spadnout.
    error_log('LAMBDA – history: databáze není dostupná: ' . $exception->getMessage());
    json_response([], 200);
}

// Najde existující lokalitu, nebo ji vytvoří podle souřadnic.
$locationId = find_or_create_location($pdo, $lat, $lon);

$joins = [];
$wheres = ['fp.location_id = :location_id'];
$params = [':location_id' => $locationId];

if ($from !== null) {
    $wheres[] = 'fp.target_time >= :from';
    $params[':from'] = $from;
}
if ($to !== null) {
    $wheres[] = 'fp.target_time <= :to';
    $params[':to'] = $to;
}
if ($source !== null) {
    $joins[] = 'JOIN forecast_runs fr ON fr.id = fp.run_id AND fr.source = :source';
    $params[':source'] = $source;
}

$sql = 'SELECT fp.target_time, fp.temperature, fp.precipitation, fp.wind_speed, fp.wind_direction, fp.weather_code '
    . 'FROM forecast_points fp '
    . (implode(' ', $joins) !== '' ? implode(' ', $joins) . ' ' : '')
    . 'WHERE ' . implode(' AND ', $wheres)
    . ' ORDER BY fp.target_time ASC';
if ($limit !== null) {
    $sql .= ' LIMIT :limit';
    $params[':limit'] = $limit;
}

try {
    $statement = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $statement->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $statement->execute();

    $records = [];
    foreach ($statement->fetchAll() as $row) {
        $records[] = [
            'target_time' => $row['target_time'] === null ? null : (string) $row['target_time'],
            'temperature' => $row['temperature'] === null ? null : (float) $row['temperature'],
            'precipitation' => $row['precipitation'] === null ? null : (float) $row['precipitation'],
            'wind_speed' => $row['wind_speed'] === null ? null : (float) $row['wind_speed'],
            'wind_direction' => $row['wind_direction'] === null ? null : (int) $row['wind_direction'],
            'weather_code' => $row['weather_code'] === null ? null : (int) $row['weather_code'],
        ];
    }

    json_response($records);
} catch (Throwable $exception) {
    error_log('LAMBDA – history: dotaz selhal: ' . $exception->getMessage());
    json_response([], 200);
}

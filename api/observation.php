<?php
/**
 * LAMBDA – uložení aktuálního pozorování (GET nebo POST).
 * Parametry: lat, lon, temperature, precipitation, wind_speed, measured_at (volitelné, default now).
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';
require_once dirname(__DIR__) . '/src/Db.php';

load_app_config();

function request_param(string $name): ?string
{
    $value = $_GET[$name] ?? $_POST[$name] ?? null;
    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        return null;
    }
    return trim((string) $value);
}

$lat = parse_coordinate(request_param('lat'), -90.0, 90.0);
$lon = parse_coordinate(request_param('lon'), -180.0, 180.0);
if ($lat === null || $lon === null) {
    json_response(['error' => 'Parametry lat a lon jsou povinné a musí být čísla v rozsahu lat -90..90, lon -180..180.'], 400);
}

$temperature = request_param('temperature');
if ($temperature !== null && !is_numeric($temperature)) {
    json_response(['error' => 'Parametr temperature musí být číslo.'], 400);
}
$precipitation = request_param('precipitation');
if ($precipitation !== null && !is_numeric($precipitation)) {
    json_response(['error' => 'Parametr precipitation musí být číslo.'], 400);
}
$windSpeed = request_param('wind_speed');
if ($windSpeed !== null && !is_numeric($windSpeed)) {
    json_response(['error' => 'Parametr wind_speed musí být číslo.'], 400);
}

$measuredAt = parse_iso_datetime(request_param('measured_at')) ?? date('Y-m-d H:i:s');

try {
    $pdo = Db::connection();
} catch (Throwable $exception) {
    error_log('LAMBDA – observation: databáze není dostupná: ' . $exception->getMessage());
    json_response(['ok' => false, 'error' => 'Databáze není dostupná.'], 200);
}

$locationId = find_or_create_location($pdo, $lat, $lon);

try {
    $statement = $pdo->prepare(
        'INSERT INTO observations (location_id, measured_at, temperature, precipitation, wind_speed, source) '
        . 'VALUES (:location_id, :measured_at, :temperature, :precipitation, :wind_speed, :source)'
    );
    $statement->execute([
        ':location_id' => $locationId,
        ':measured_at' => $measuredAt,
        ':temperature' => $temperature === null ? null : (float) $temperature,
        ':precipitation' => $precipitation === null ? null : (float) $precipitation,
        ':wind_speed' => $windSpeed === null ? null : (float) $windSpeed,
        ':source' => 'api',
    ]);

    json_response([
        'ok' => true,
        'id' => (int) $pdo->lastInsertId(),
        'location_id' => $locationId,
        'measured_at' => $measuredAt,
    ]);
} catch (Throwable $exception) {
    error_log('LAMBDA – observation: vložení selhalo: ' . $exception->getMessage());
    json_response(['ok' => false, 'error' => 'Pozorování se nepodařilo uložit.'], 200);
}

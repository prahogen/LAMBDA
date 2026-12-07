<?php
/**
 * LAMBDA – API aktivní meteorologické výstrahy (GET ?area=..).
 *
 * Načte MeteoAlarm Atom feed pro ČR, uloží výstrahy do tabulky `alerts`
 * (prepared statements, deduplikace podle hash) a vrátí aktivní záznamy jako JSON.
 * Při nedostupném feedu vrací prázdné pole s chybovou zprávou – aplikace nespadne.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';
require_once dirname(__DIR__) . '/src/Alerts/Loader.php';

load_app_config();

$area = query_param('area'); // volitelný filtr podle názvu oblasti
if ($area !== null && mb_strlen($area, 'UTF-8') > 191) {
    json_response(['alerts' => [], 'error' => 'Parametr area je příliš dlouhý.'], 400);
}

$result = lambda_load_alerts($area);

json_response([
    'alerts' => $result['alerts'],
    'error' => $result['error'],
    'count' => count($result['alerts']),
    'source' => 'meteoalarm',
]);

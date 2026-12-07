<?php
/**
 * LAMBDA – API RainViewer radarové mapy (GET).
 *
 * Načte seznam radarových snímků z /public/weather-maps.json (serverově,
 * cache 15 minut) a vrátí tile URL šablonu pro Leaflet spolu se seznamem
 * snímků pro časovou osu.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';
require_once dirname(__DIR__) . '/src/Db.php';
require_once dirname(__DIR__) . '/src/Http.php';
require_once dirname(__DIR__) . '/src/Cache.php';

load_app_config();

try {
    $cache = new Cache();
    $payload = $cache->remember('tiles:rainviewer:v2', 900, static function (): array {
        $data = (new Http())->get('https://api.rainviewer.com/public/weather-maps.json');

        $radar = is_array($data['radar'] ?? null) ? $data['radar'] : [];
        $past = is_array($radar['past'] ?? null) ? $radar['past'] : [];

        usort($past, static function (array $a, array $b): int {
            return (int) ($b['time'] ?? 0) - (int) ($a['time'] ?? 0);
        });

        $host = is_string($data['host'] ?? null) ? (string) $data['host'] : 'https://tilecache.rainviewer.com';
        $frames = array_slice($past, 0, 6); // posledních ~6 snímků (nejnovější první)

        $latest = null;
        $template = null;
        if ($frames !== []) {
            $latest = [
                'time' => (int) ($frames[0]['time'] ?? 0),
                'path' => (string) ($frames[0]['path'] ?? ''),
            ];
            $path = rtrim($latest['path'], '/');
            // Dlaždice pro konkrétní čas: {z}, {x}, {y} doplní Leaflet, {time} klient.
            $template = $host . $path . '/{z}/{x}/{y}/{time}/256/1/0-0/0.png';
        }

        return [
            'latest' => $latest,
            'tiles' => $template,
            'frames' => array_values($frames),
        ];
    });

    json_response([
        'tiles' => $payload,
        'error' => null,
    ]);
} catch (Throwable $exception) {
    error_log('LAMBDA – tiles API selhalo: ' . $exception->getMessage());
    json_response([
        'tiles' => null,
        'error' => 'Radarová data se momentálně nepodařila načíst.',
    ], 502);
}

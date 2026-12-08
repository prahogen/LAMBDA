<?php
/**
 * LAMBDA – API RainViewer radarové mapy (GET).
 *
 * Načte seznam radarových snímků z /public/weather-maps.json (serverově,
 * cache 5 minut) a vrátí hostitele dlaždic + seznam snímků pro časovou osu.
 * Klient si pro každý snímek skládá URL:
 *   {host}{path}/256/{z}/{x}/{y}/{barva}/{volby}.png
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';
require_once dirname(__DIR__) . '/src/Db.php';
require_once dirname(__DIR__) . '/src/Http.php';
require_once dirname(__DIR__) . '/src/Cache.php';

load_app_config();

/**
 * @param mixed $frames
 * @return array<int, array{time: int, path: string, type: string}>
 */
function normalize_radar_frames(mixed $frames, string $type): array
{
    if (!is_array($frames)) {
        return [];
    }

    $normalized = [];
    foreach ($frames as $frame) {
        if (!is_array($frame)) {
            continue;
        }

        $time = (int) ($frame['time'] ?? 0);
        $path = is_string($frame['path'] ?? null) ? trim((string) $frame['path']) : '';
        if ($time <= 0 || $path === '') {
            continue;
        }

        $normalized[] = [
            'time' => $time,
            'path' => $path,
            'type' => $type,
        ];
    }

    usort($normalized, static fn (array $a, array $b): int => $a['time'] <=> $b['time']);

    return $normalized;
}

try {
    $cache = new Cache();
    $payload = $cache->remember('tiles:rainviewer:v3', 300, static function (): array {
        $data = (new Http())->get('https://api.rainviewer.com/public/weather-maps.json');

        $radar = is_array($data['radar'] ?? null) ? $data['radar'] : [];
        $past = normalize_radar_frames($radar['past'] ?? null, 'past');
        $nowcast = normalize_radar_frames($radar['nowcast'] ?? null, 'forecast');

        // Posledních 8 skutečných snímků + předpověď na dalších ~30 minut.
        $past = array_slice($past, -8);
        $frames = array_values(array_merge($past, $nowcast));

        $host = is_string($data['host'] ?? null) ? rtrim((string) $data['host'], '/') : 'https://tilecache.rainviewer.com';
        $latestPast = $past !== [] ? $past[count($past) - 1] : null;

        // Zpětná kompatibilita: šablona pro nejnovější skutečný snímek.
        $template = null;
        if ($latestPast !== null) {
            $template = $host . rtrim($latestPast['path'], '/') . '/256/{z}/{x}/{y}/2/1_1.png';
        }

        return [
            'host' => $host,
            'latest' => $latestPast,
            'tiles' => $template,
            'frames' => $frames,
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

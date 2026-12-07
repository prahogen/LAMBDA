<?php
/**
 * LAMBDA – stránka mapy (M5).
 *
 * Leaflet mapa s tmavými dlaždicemi (CartoDB Dark Matter, bez API klíče),
 * RainViewer radarová vrstva s časovou osou a markery oblíbených lokalit
 * z tabulky `favorites` (pokud je databáze dostupná).
 */
declare(strict_types=1);

$pageId = 'map';
$configLoaded = $configLoaded ?? false;

// Vlastní styly a skripty stránky se vloží do layoutu (head / konec body).
$pageHeadAssets = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />';
$pageBodyAssets = '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>';

// Oblíbené lokality z tabulky favorites (anonymní cookie token).
$favorites = [];
$token = '';
try {
    $pdo = Db::connection();

    $token = (string) ($_COOKIE['lambda_token'] ?? '');
    if ($token === '') {
        $token = bin2hex(random_bytes(32));
        setcookie('lambda_token', $token, time() + 31536000, '/', '', false, true);
    }

    $statement = $pdo->prepare(
        'SELECT l.latitude AS latitude, l.longitude AS longitude, l.name AS name, l.country AS country
         FROM favorites f
         JOIN locations l ON l.id = f.location_id
         WHERE f.user_token = :token'
    );
    $statement->execute([':token' => $token]);

    while (is_array($row = $statement->fetch())) {
        $favorites[] = [
            'lat' => (float) $row['latitude'],
            'lon' => (float) $row['longitude'],
            'name' => (string) $row['name'],
            'country' => (string) $row['country'],
        ];
    }
} catch (Throwable $exception) {
    // Databáze nedostupná – mapa funguje bez markerů oblíbených lokalit.
    error_log('LAMBDA – map favorites selhalo: ' . $exception->getMessage());
}

$favoritesJson = htmlspecialchars(
    json_encode($favorites, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
?>
<section class="page-head" aria-labelledby="page-title">
    <p class="eyebrow">04 / Mapy</p>
    <h1 id="page-title">Meteorologické mapy</h1>
    <p class="subtitle">Radar srážek RainViewer s časovou osou nad tmavou mapou. Žádný API klíč není potřeba.</p>
</section>

<?php if (!$configLoaded): ?>
    <p class="notice" role="status">Chybí <code>config.php</code>. Zkopírujte <code>config.example.php</code> a vyplňte údaje o databázi.</p>
<?php endif; ?>

<div class="map-page" data-map data-favorites="<?= e($favoritesJson) ?>">
    <aside class="map-controls" aria-label="Ovládání radarové vrstvy">
        <p class="eyebrow">Radar srážek</p>
        <div class="radar-controls">
            <button type="button" class="button" data-radar-play>▶ Přehrávat</button>
            <button type="button" class="button" data-radar-speed>Rychlost: 1×</button>
        </div>
        <div class="radar-timeline-wrap">
            <div class="radar-timeline" data-radar-timeline role="list" aria-label="Snímky radaru"></div>
        </div>
        <p class="hint" data-radar-status>Načítám radarová data…</p>
    </aside>
    <div class="map-wrap">
        <div id="map" aria-label="Mapa s vrstvou radaru srážek"></div>
    </div>
</div>

<script type="module" src="<?= e(url('public/js/map.js')) ?>"></script>

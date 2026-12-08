<?php
/**
 * LAMBDA – interaktivní mapa (M5).
 *
 * Leaflet s tmavými dlaždicemi (CartoDB Dark Matter, API klíč z config.php),
 * přepínač Svět / Evropa / Česko, kliknutí do mapy pro předpověď,
 * RainViewer radar s časovou osou a markery oblíbených lokalit
 * z tabulky `favorites` (pokud je databáze dostupná).
 */
declare(strict_types=1);

$pageId = 'map';
$configLoaded = $configLoaded ?? false;

// CARTO Basemaps klíč – nepovinný, ale bez něj CARTO přidá do dlaždic vodoznak.
$cartoKey = defined('CARTO_API_KEY') ? trim((string) CARTO_API_KEY) : '';

// Leaflet je uložený lokálně – mapa nezávisí na dostupnosti CDN.
$pageHeadAssets = '<link rel="stylesheet" href="' . e(url('public/vendor/leaflet/leaflet.css')) . '">';
$pageBodyAssets = '<script src="' . e(url('public/vendor/leaflet/leaflet.js')) . '"></script>';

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
    <p class="eyebrow">04 / Interaktivní mapa</p>
    <h1 id="page-title">Mapa světa</h1>
    <p class="subtitle">
        Svět, Evropa i Česko v jednom přehledu. Klikněte kamkoli do mapy pro aktuální počasí,
        zapněte radar srážek a procházejte snímky v čase.
    </p>
</section>

<?php if (!$configLoaded): ?>
    <p class="notice" role="status">Chybí <code>config.php</code>. Zkopírujte <code>config.example.php</code> a vyplňte údaje o databázi.</p>
<?php endif; ?>

<div class="map-page" data-map data-favorites="<?= e($favoritesJson) ?>" data-carto-key="<?= e($cartoKey) ?>">
    <aside class="map-controls" aria-label="Ovládání mapy a radaru">
        <div class="map-panel-section">
            <p class="eyebrow">Pohled</p>
            <div class="map-regions" role="group" aria-label="Přiblížení mapy">
                <button type="button" class="map-region" data-region="world">Svět</button>
                <button type="button" class="map-region" data-region="europe">Evropa</button>
                <button type="button" class="map-region is-active" data-region="czechia">Česko</button>
            </div>
        </div>

        <div class="map-panel-section">
            <p class="eyebrow">Radar srážek</p>
            <div class="radar-controls">
                <button type="button" class="button" data-radar-play>▶ Přehrávat</button>
                <button type="button" class="button" data-radar-speed>Rychlost: 1×</button>
            </div>
            <div class="radar-timeline-wrap">
                <div class="radar-timeline" data-radar-timeline role="list" aria-label="Snímky radaru"></div>
            </div>
            <p class="hint" data-radar-status>Načítám radarová data…</p>
        </div>

        <p class="map-help">Kliknutím do mapy zobrazíte předpověď pro dané místo.</p>
    </aside>

    <div class="map-wrap">
        <div id="map" aria-label="Interaktivní mapa světa s vrstvou radaru srážek"></div>
        <div class="map-legend" aria-hidden="true">
            <span><i class="map-legend-dot map-legend-dot--probe"></i>vybrané místo</span>
            <span><i class="map-legend-dot map-legend-dot--fav"></i>oblíbené</span>
        </div>
    </div>
</div>

<script type="module" src="<?= e(url('public/js/map.js')) ?>"></script>

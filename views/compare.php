<?php
/**
 * LAMBDA – stránka Porovnání (M6).
 * Server vykreslí kostru; public/js/compare.js načítá /api/compare
 * a vykresluje hodinové porovnání Open-Meteo versus MET Norway.
 */
declare(strict_types=1);

$configLoaded = $configLoaded ?? false;
$pageId = 'compare';

$defaultLocation = [
    'lat' => 50.088,
    'lon' => 14.421,
    'name' => 'Praha',
    'country' => 'Česko',
    'admin1' => '',
];

$location = isset($location) && is_array($location)
    ? array_merge($defaultLocation, $location)
    : $defaultLocation;

$locationName = trim((string) ($location['name'] ?? ''));
if ($locationName === '') {
    $locationName = 'Vybraná lokalita';
}
$country = trim((string) ($location['country'] ?? ''));
$admin1 = trim((string) ($location['admin1'] ?? ''));

$latitude = (float) ($location['lat'] ?? $defaultLocation['lat']);
$longitude = (float) ($location['lon'] ?? $defaultLocation['lon']);
?>
<section class="page-head" aria-labelledby="page-title">
    <p class="eyebrow">Porovnání zdrojů</p>
    <h1 id="page-title"><span class="section-num" aria-hidden="true">05</span> Porovnání</h1>
    <p class="subtitle">Teplota a srážky po hodinách – Open-Meteo versus MET Norway</p>
</section>

<section class="search-section" aria-labelledby="compare-search-title">
    <h2 class="sr-only" id="compare-search-title">Vyhledání lokality</h2>
    <form class="search" role="search" action="<?= e(url('/')) ?>" method="get" data-search-form>
        <label class="sr-only" for="compare-location-search">Název lokality</label>
        <input
            id="compare-location-search"
            name="q"
            type="search"
            placeholder="Hledat město…"
            autocomplete="off"
            spellcheck="false"
            role="combobox"
            aria-autocomplete="list"
            aria-expanded="false"
            aria-controls="compare-search-results"
            aria-haspopup="listbox"
            aria-describedby="compare-search-hint"
            data-search-input
        >
        <button type="submit" data-search-button>Hledat</button>
        <ul
            class="search-results"
            id="compare-search-results"
            role="listbox"
            aria-label="Nalezené lokality"
            hidden
            data-search-results
        ></ul>
    </form>
    <p class="hint" id="compare-search-hint">Napište alespoň 2 znaky. V našeptávači se pohybujte šipkami a vyberte Enterem.</p>
    <p class="search-status" role="status" aria-live="polite" data-search-status></p>
</section>

<div class="compare" data-compare
    data-lat="<?= e(number_format($latitude, 6, '.', '')) ?>"
    data-lon="<?= e(number_format($longitude, 6, '.', '')) ?>"
    data-name="<?= e($locationName) ?>"
    data-country="<?= e($country) ?>"
    data-admin1="<?= e($admin1) ?>"
    data-state="loading">
    <p class="weather-status" role="status" aria-live="polite" data-compare-status>Načítám porovnání…</p>

    <section class="card error-card compare-error" data-compare-error hidden>
        <p class="eyebrow">Chyba</p>
        <h2>Porovnání se nepodařilo načíst</h2>
        <p data-compare-error-message>Zkuste to prosím znovu.</p>
        <button class="button" type="button" data-compare-retry>Zkusit znovu</button>
    </section>

    <div class="compare-empty" data-compare-empty hidden>
        <p class="eyebrow">Žádná data</p>
        <h2>Pro tuto lokalitu nejsou k dispozici hodinová data.</h2>
        <p>Zkuste vyhledat jiné město nebo souřadnice.</p>
    </div>

    <section class="card">
        <div class="card-head">
            <h2 id="compare-title">Hodinové porovnání</h2>
            <span class="cache-badge" data-compare-cache hidden>Z cache</span>
        </div>
        <div class="compare-notice" data-compare-source-error hidden>
            <p class="eyebrow">Zdroj dat nedostupný</p>
            <p data-compare-source-error-message></p>
        </div>
        <div class="compare-wrap">
            <table class="compare-table">
                <caption class="sr-only">Porovnání teploty a srážek po hodinách (Open-Meteo vs. MET Norway)</caption>
                <thead>
                    <tr>
                        <th scope="col" class="compare-col-time">Čas</th>
                        <th scope="col">Open-Meteo <span class="muted" aria-hidden="true">°C</span></th>
                        <th scope="col">MET Norway <span class="muted" aria-hidden="true">°C</span></th>
                        <th scope="col" class="compare-col-diff">Rozdíl <span class="muted" aria-hidden="true">°C</span></th>
                        <th scope="col">Srážky Open-Meteo <span class="muted" aria-hidden="true">mm</span></th>
                        <th scope="col">Srážky MET Norway <span class="muted" aria-hidden="true">mm</span></th>
                    </tr>
                </thead>
                <tbody data-compare-rows>
                    <tr class="compare-skeleton-row" aria-hidden="true">
                        <td><span class="skeleton skeleton--short" style="width: 35%"></span></td>
                        <td><span class="skeleton skeleton--short" style="width: 35%"></span></td>
                        <td><span class="skeleton skeleton--short" style="width: 35%"></span></td>
                        <td><span class="skeleton skeleton--short" style="width: 35%"></span></td>
                        <td><span class="skeleton skeleton--short" style="width: 35%"></span></td>
                        <td><span class="skeleton skeleton--short" style="width: 35%"></span></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php if (!$configLoaded): ?>
    <p class="notice" role="status">Chybí <code>config.php</code>. Zkopírujte <code>config.example.php</code> a vyplňte údaje o databázi.</p>
<?php endif; ?>

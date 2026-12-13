<?php
/**
 * LAMBDA – dashboard a stránka lokality (M3).
 *
 * Server vykreslí kostru s výchozí lokalitou, data dotahuje public/js/dashboard.js
 * z /api/forecast. Veškeré hodnoty z API se do DOM vkládají přes textContent.
 */
declare(strict_types=1);

$configLoaded = $configLoaded ?? false;
$isLocation = $isLocation ?? false;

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

$latitude = (float) $location['lat'];
$longitude = (float) $location['lon'];
$locationName = trim((string) ($location['name'] ?? ''));
if ($locationName === '') {
    $locationName = 'Vybraná lokalita';
}
$country = trim((string) ($location['country'] ?? ''));
$admin1 = trim((string) ($location['admin1'] ?? ''));

$metaParts = [];
if ($country !== '') {
    $metaParts[] = $country;
}
if ($admin1 !== '') {
    $metaParts[] = $admin1;
}
$locationMeta = $metaParts !== []
    ? implode(' · ', $metaParts)
    : 'Aktuální podmínky a předpověď na 7 dní.';

// Layout podle této hodnoty inicializuje JS.
$pageId = 'dashboard';
?>
<section class="page-head" aria-labelledby="page-title">
    <p class="eyebrow"><?= e($isLocation ? 'Vybraná lokalita' : 'Aktuální počasí') ?></p>
    <h1 id="page-title" data-location-title><?= e($locationName) ?></h1>
    <p class="subtitle" data-location-subtitle><?= e($locationMeta) ?></p>
</section>

<div data-alerts-banner hidden></div>

<?php if (!$configLoaded): ?>
    <p class="notice" role="status">Chybí <code>config.php</code>. Zkopírujte <code>config.example.php</code> a vyplňte údaje o databázi.</p>
<?php endif; ?>

<section class="search-section" aria-labelledby="search-title">
    <h2 class="sr-only" id="search-title">Vyhledání lokality</h2>
    <form
        class="search"
        role="search"
        action="<?= e(url('/')) ?>"
        method="get"
        data-search-form
    >
        <label class="sr-only" for="location-search">Název lokality</label>
        <input
            id="location-search"
            name="q"
            type="search"
            placeholder="Hledat město…"
            autocomplete="off"
            spellcheck="false"
            role="combobox"
            aria-autocomplete="list"
            aria-expanded="false"
            aria-controls="search-results"
            aria-haspopup="listbox"
            aria-describedby="search-hint"
            data-search-input
        >
        <button type="submit" data-search-button>Hledat</button>
        <ul
            class="search-results"
            id="search-results"
            role="listbox"
            aria-label="Nalezené lokality"
            hidden
            data-search-results
        ></ul>
    </form>
    <p class="hint" id="search-hint">Napište alespoň 2 znaky. V našeptávači se pohybujte šipkami a vyberte Enterem.</p>
    <p class="search-status" role="status" aria-live="polite" data-search-status></p>
    <?php if (!$isLocation): ?>
        <div class="search-geolocate">
            <button type="button" class="button geolocate-button" data-geolocate>Použít moji polohu</button>
            <span class="search-geolocate-note">Výchozí přehled se řídí polohou vašeho zařízení.</span>
        </div>
    <?php endif; ?>
</section>

<noscript>
    <p class="notice">Pro zobrazení aktuálního počasí a předpovědi zapněte JavaScript.</p>
</noscript>

<div
    class="dashboard"
    data-dashboard
    data-mode="<?= e($isLocation ? 'location' : 'home') ?>"
    data-lat="<?= e(number_format($latitude, 6, '.', '')) ?>"
    data-lon="<?= e(number_format($longitude, 6, '.', '')) ?>"
    data-name="<?= e($locationName) ?>"
    data-country="<?= e($country) ?>"
    data-admin1="<?= e($admin1) ?>"
    data-default-lat="50.088"
    data-default-lon="14.421"
    data-default-name="Praha"
    data-state="loading"
>
    <p class="weather-status" role="status" aria-live="polite" data-weather-status>Načítám předpověď…</p>

    <section class="card error-card weather-error" data-error hidden>
        <p class="eyebrow">Chyba</p>
        <h2>Předpověď se nepodařilo načíst</h2>
        <p data-error-message>Zkuste to prosím znovu.</p>
        <button class="button" type="button" data-retry>Zkusit znovu</button>
        <figure class="mascot">
            <img
                class="mascot-img"
                src="<?= e(url('public/img/mascot/bourka.png')) ?>"
                alt="Patch, maskot LAMBDA – bouřka"
                width="112"
                height="112"
                decoding="async"
                data-pose="bourka"
            >
        </figure>
    </section>

    <div class="dashboard-grid" data-weather-grid aria-busy="true">
        <section class="card card--current" aria-labelledby="current-title" data-current>
            <div class="card-head">
                <h2 id="current-title"><span class="section-num" aria-hidden="true">01</span> Aktuální počasí</h2>
                <div class="card-badges">
                    <span class="day-badge" data-day-badge>—</span>
                    <span class="cache-badge" data-cache-badge hidden>Z cache</span>
                </div>
            </div>

            <div class="current-main">
                <div class="current-icon" data-current-icon aria-hidden="true">
                    <span class="skeleton skeleton--icon"></span>
                </div>
                <div class="current-reading">
                    <p class="temperature"><span data-current-temp>—</span><span class="temperature-unit">°C</span></p>
                    <p class="current-desc" data-current-desc>Načítám…</p>
                </div>
            </div>

            <p class="current-meta">
                <span data-current-feels>Pocitově —</span>
                <span class="current-dot" aria-hidden="true">·</span>
                <span data-current-updated>Aktualizováno —</span>
            </p>

            <dl class="metric-list">
                <div class="metric">
                    <dt>Vlhkost</dt>
                    <dd data-metric="humidity">—</dd>
                </div>
                <div class="metric">
                    <dt>Vítr</dt>
                    <dd data-metric="wind">—</dd>
                </div>
                <div class="metric">
                    <dt>Srážky</dt>
                    <dd data-metric="precipitation">—</dd>
                </div>
                <div class="metric">
                    <dt>Tlak</dt>
                    <dd data-metric="pressure">—</dd>
                </div>
                <div class="metric">
                    <dt>Východ slunce</dt>
                    <dd data-metric="sunrise">—</dd>
                </div>
                <div class="metric">
                    <dt>Západ slunce</dt>
                    <dd data-metric="sunset">—</dd>
                </div>
            </dl>

            <figure class="mascot">
                <img
                    class="mascot-img"
                    src="<?= e(url('public/img/mascot/mraky.png')) ?>"
                    alt="Patch, maskot LAMBDA – mraky"
                    width="112"
                    height="112"
                    decoding="async"
                    data-mascot
                    data-pose="mraky"
                >
            </figure>
        </section>

        <section class="card card--hourly" aria-labelledby="hourly-title">
            <div class="card-head">
                <h2 id="hourly-title"><span class="section-num" aria-hidden="true">02</span> Hodinová předpověď</h2>
                <span class="card-note">příštích 24 h</span>
            </div>
            <div class="hourly-strip" data-hourly role="list" aria-label="Hodinová předpověď na 24 hodin">
                <?php for ($i = 0; $i < 8; $i++): ?>
                    <article class="hour-skeleton" aria-hidden="true">
                        <p class="muted placeholder">—</p>
                        <span class="skeleton skeleton--icon-small"></span>
                        <p class="placeholder">— °C</p>
                        <span class="skeleton skeleton--line skeleton--short"></span>
                    </article>
                <?php endfor; ?>
            </div>
        </section>

        <section class="card card--daily" aria-labelledby="daily-title">
            <div class="card-head">
                <h2 id="daily-title"><span class="section-num" aria-hidden="true">03</span> Denní předpověď</h2>
                <span class="card-note">7 dní</span>
            </div>
            <div class="daily-grid" data-daily role="list" aria-label="Denní předpověď na 7 dní">
                <?php for ($i = 0; $i < 7; $i++): ?>
                    <article class="day-skeleton" aria-hidden="true">
                        <p class="muted placeholder">—</p>
                        <span class="skeleton skeleton--icon-small"></span>
                        <p class="placeholder">— °</p>
                        <span class="skeleton skeleton--line skeleton--short"></span>
                    </article>
                <?php endfor; ?>
            </div>
        </section>

        <section class="card card--chart" aria-labelledby="chart-title">
            <div class="card-head">
                <h2 id="chart-title"><span class="section-num" aria-hidden="true">04</span> Graf vývoje počasí</h2>
                <div class="chart-range" role="group" aria-label="Rozsah grafu">
                    <button type="button" class="chart-range-button is-active" data-range="24h">24 h</button>
                    <button type="button" class="chart-range-button" data-range="7d">7 d</button>
                    <button type="button" class="chart-range-button" data-range="14d">14 d</button>
                </div>
            </div>
            <div class="chart-wrap">
                <canvas
                    id="weather-chart"
                    width="720"
                    height="260"
                    role="img"
                    aria-label="Graf teploty a srážek z hodinové předpovědi"
                ></canvas>
            </div>
        </section>
    </div>
</div>

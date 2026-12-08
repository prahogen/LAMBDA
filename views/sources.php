<?php
/**
 * LAMBDA – stránka Zdroje a API.
 *
 * Přehled všech externích služeb, ze kterých aplikace čerpá data nebo dlaždice,
 * včetně použitých endpointů, licencí a způsobu cache. Dole jsou i vlastní
 * stránky a API endpointy LAMBDA, aby bylo dohledatelné, odkud která data jdou.
 */
declare(strict_types=1);

$pageId = 'sources';
$configLoaded = $configLoaded ?? false;

$stickerPoses = [
    'jasno' => 'Jasno',
    'mraky' => 'Mraky',
    'dest' => 'Déšť',
    'snih' => 'Sníh',
    'bourka' => 'Bouřka',
    'noc' => 'Noc',
];

$sourceGroups = [
    [
        'id' => 'weather',
        'title' => 'Meteorologická data',
        'note' => 'Předpovědi, výstrahy a radarové snímky.',
        'sticker' => 'bourka',
        'sources' => [
            [
                'name' => 'Open-Meteo',
                'kind' => 'API · předpověď a geocoding',
                'what' => 'Aktuální podmínky, hodinová předpověď, 14denní výhled a vyhledávání lokalit. Hlavní datový zdroj dashboardu, historie a porovnání.',
                'site' => 'https://open-meteo.com/',
                'endpoints' => [
                    'https://api.open-meteo.com/v1/forecast',
                    'https://geocoding-api.open-meteo.com/v1/search',
                ],
                'license' => 'CC BY 4.0 – uveďte Open-Meteo',
                'cache' => 'předpověď 10 min · geocoding 24 h',
            ],
            [
                'name' => 'MET Norway',
                'kind' => 'API · předpověď',
                'what' => 'Norský meteorologický institut. Druhý nezávislý model pro stránku Porovnání, aby bylo vidět, jak moc se zdroje rozcházejí.',
                'site' => 'https://www.met.no/en',
                'endpoints' => [
                    'https://api.met.no/weatherapi/locationforecast/2.0/compact',
                ],
                'license' => 'CC BY 4.0 / NLOD – uveďte MET Norway',
                'cache' => '30 min',
            ],
            [
                'name' => 'MeteoAlarm',
                'kind' => 'API · výstrahy',
                'what' => 'Celoevropský agregátor výstrah provozovaný EUMETNET. Pro Česko dodává výstrahy ČHMÚ; aplikace je ukládá do databáze a zobrazuje na dashboardu, mapě i stránce Výstrahy.',
                'site' => 'https://www.meteoalarm.org/',
                'endpoints' => [
                    'https://feeds.meteoalarm.org/feeds/meteoalarm-legacy-atom-czechia',
                ],
                'license' => '© EUMETNET a národní meteorologické služby',
                'cache' => 'živý feed · aktivní záznamy v DB',
            ],
            [
                'name' => 'ČHMÚ',
                'kind' => 'Data · národní zdroj',
                'what' => 'Český hydrometeorologický ústav. Autor českých výstrah a pozorování, která se do LAMBDA dostávají přes MeteoAlarm.',
                'site' => 'https://www.chmi.cz/',
                'endpoints' => [],
                'license' => 'Veřejná data ČHMÚ',
                'cache' => '',
            ],
            [
                'name' => 'RainViewer',
                'kind' => 'API · radar',
                'what' => 'Snímky srážkového radaru pro časovou osu a přehrávání na mapě. LAMBDA používá veřejné API a dlaždice omezuje na nativní zoom 7.',
                'site' => 'https://www.rainviewer.com/api.html',
                'endpoints' => [
                    'https://api.rainviewer.com/public/weather-maps.json',
                    'https://tilecache.rainviewer.com/',
                ],
                'license' => 'Free public API – uveďte RainViewer',
                'cache' => 'seznam snímků 5 min',
            ],
        ],
    ],
    [
        'id' => 'maps',
        'title' => 'Mapy a poloha',
        'note' => 'Podkladové mapy, dlaždice a zjištění polohy zařízení.',
        'sticker' => 'mraky',
        'sources' => [
            [
                'name' => 'OpenStreetMap',
                'kind' => 'Data · mapové podklady',
                'what' => 'Otevřená mapa světa. LAMBDA z ní bere data i záložní dlaždice, když není dostupný hlavní tmavý podklad.',
                'site' => 'https://www.openstreetmap.org/',
                'endpoints' => [
                    'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
                ],
                'license' => 'ODbL – © přispěvatelé OpenStreetMap',
                'cache' => 'dlaždice přímo z CDN',
            ],
            [
                'name' => 'CARTO',
                'kind' => 'API · mapové dlaždice',
                'what' => 'Tmavý podklad Dark Matter pro mapu. Klíč je uložený v konfiguraci serveru a v produkci se omezuje na doménu LAMBDA.',
                'site' => 'https://carto.com/basemaps/',
                'endpoints' => [
                    'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png',
                ],
                'license' => '© CARTO · mapová data © OpenStreetMap',
                'cache' => 'dlaždice přímo z CDN',
            ],
            [
                'name' => 'Esri ArcGIS',
                'kind' => 'API · záložní dlaždice',
                'what' => 'World Dark Gray Canvas jako první fallback, když CARTO dlaždice selžou. Díky tomu mapa zůstane tmavá i při výpadku jednoho poskytovatele.',
                'site' => 'https://www.esri.com/',
                'endpoints' => [
                    'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}',
                ],
                'license' => '© Esri a partneři',
                'cache' => 'dlaždice přímo z CDN',
            ],
            [
                'name' => 'BigDataCloud',
                'kind' => 'API · reverzní geokódování',
                'what' => 'Z těchto souřadnic udělá název místa, aby dashboard po zjištění polohy zařízení ukázal skutečné město, ne jen „Vaše poloha“.',
                'site' => 'https://www.bigdatacloud.net/',
                'endpoints' => [
                    'https://api.bigdatacloud.net/data/reverse-geocode-client',
                ],
                'license' => 'Free client API – uveďte BigDataCloud',
                'cache' => '30 dní',
            ],
            [
                'name' => 'Leaflet',
                'kind' => 'Knihovna · mapa',
                'what' => 'Open-source JavaScriptová knihovna pro interaktivní mapu. V projektu je uložená lokálně, takže mapa nezávisí na cizím CDN.',
                'site' => 'https://leafletjs.com/',
                'endpoints' => [],
                'license' => 'BSD-2-Clause',
                'cache' => 'lokální soubory',
            ],
        ],
    ],
    [
        'id' => 'assets',
        'title' => 'Ilustrace, písmo a nástroje',
        'note' => 'Ručně kreslený maskot, typografie a knihovny, které drží vzhled a chod aplikace.',
        'sticker' => 'jasno',
        'sources' => [
            [
                'name' => 'Patch · ručně kreslené samolepky',
                'kind' => 'Ilustrace · autorská tvorba',
                'what' => 'Šest póz maskota Patch pro šest typů počasí. Samolepky ručně nakreslil Patch (aka Prahogen) – nejsou generované AI. Používají se na dashboardu, u prázdných stavů, na 404 a v chybových hlášeních.',
                'site' => 'https://github.com/prahogen',
                'endpoints' => [],
                'license' => 'Autorské dílo Prahogen',
                'cache' => '',
            ],
            [
                'name' => 'Google Fonts',
                'kind' => 'API · typografie',
                'what' => 'Písma Manrope, DM Sans a DM Mono. Načítají se z Google Fonts CDN, s preconnectem kvůli rychlosti.',
                'site' => 'https://fonts.google.com/',
                'endpoints' => [
                    'https://fonts.googleapis.com/css2?family=DM+Mono&family=DM+Sans&family=Manrope',
                ],
                'license' => 'SIL Open Font License',
                'cache' => 'cache prohlížeče',
            ],
            [
                'name' => 'PHP a MySQL',
                'kind' => 'Platforma',
                'what' => 'Serverový běh aplikace bez frameworku a Composeru. MySQL drží cache API, historii předpovědí, oblíbená místa a výstrahy.',
                'site' => 'https://www.php.net/',
                'endpoints' => [],
                'license' => 'PHP License · GPLv2 (MySQL)',
                'cache' => 'PDO prepared statements',
            ],
            [
                'name' => 'GitHub · prahogen/LAMBDA',
                'kind' => 'Repozitář',
                'what' => 'Zdrojový kód aplikace, historie změn a zadání projektu. Repozitář je privátní, produkce se nasazuje ze stejné branch `main`.',
                'site' => 'https://github.com/prahogen/LAMBDA',
                'endpoints' => [],
                'license' => 'Privátní projekt',
                'cache' => '',
            ],
        ],
    ],
];

$internalPages = [
    ['path' => '/', 'label' => 'Dashboard', 'what' => 'Aktuální počasí, vyhledávač lokalit, hodinová a denní předpověď.'],
    ['path' => '/location', 'label' => 'Lokalita', 'what' => 'Stejný dashboard pro souřadnice z odkazu nebo vyhledávače.'],
    ['path' => '/map', 'label' => 'Mapy', 'what' => 'Interaktivní mapa světa, Evropy a Česka, radar, výstrahy a oblíbená místa.'],
    ['path' => '/compare', 'label' => 'Porovnání', 'what' => 'Hodinové srovnání Open-Meteo a MET Norway.'],
    ['path' => '/history', 'label' => 'Historie', 'what' => 'Uložené předpovědi a pozorování z databáze.'],
    ['path' => '/alerts', 'label' => 'Výstrahy', 'what' => 'Aktivní výstrahy MeteoAlarm s hledáním podle jevu, oblasti a popisu.'],
    ['path' => '/sources', 'label' => 'Zdroje a API', 'what' => 'Tato stránka s přehledem všech zdrojů.'],
];

$internalApi = [
    ['endpoint' => '/api/forecast?lat=…&lon=…', 'what' => 'Předpověď Open-Meteo, cache 10 min.'],
    ['endpoint' => '/api/geocode?q=…', 'what' => 'Vyhledání lokalit, cache 24 h.'],
    ['endpoint' => '/api/reverse?lat=…&lon=…', 'what' => 'Reverzní geokódování polohy, cache 30 dní.'],
    ['endpoint' => '/api/compare?lat=…&lon=…', 'what' => 'Porovnání Open-Meteo a MET Norway, cache 10 / 30 min.'],
    ['endpoint' => '/api/alerts?area=…', 'what' => 'Aktivní výstrahy MeteoAlarm z databáze.'],
    ['endpoint' => '/api/history?lat=…&lon=…', 'what' => 'Historie uložených předpovědí.'],
    ['endpoint' => '/api/observation', 'what' => 'Uložení pozorování (GET nebo POST).'],
    ['endpoint' => '/api/tiles', 'what' => 'Seznam radarových snímků RainViewer, cache 5 min.'],
];
?>
<section class="page-head" aria-labelledby="page-title">
    <p class="eyebrow">06 / Zdroje</p>
    <h1 id="page-title">Zdroje a API</h1>
    <p class="subtitle">Všechna data, API, mapové podklady a knihovny, ze kterých LAMBDA čerpá.</p>
</section>

<?php if (!$configLoaded): ?>
    <p class="notice" role="status">Chybí <code>config.php</code>. Zkopírujte <code>config.example.php</code> a vyplňte údaje o databázi.</p>
<?php endif; ?>

<p class="sources-intro">
    LAMBDA nestaví na jednom zdroji. Předpověď, výstrahy i mapa mají vlastní poskytovatele
    a každé volání jde přes serverovou cache. Níž je dohledatelné, odkud která data pocházejí,
    pod jakou licencí a jak často se obnovují.
</p>

<section class="sticker-sheet" aria-labelledby="sticker-title">
    <div class="sticker-sheet-copy">
        <p class="eyebrow">Sticker pack</p>
        <h2 id="sticker-title">Patch a celá parta</h2>
        <p class="hint">
            Šest ručně kreslených póz maskota Patch (aka Prahogen) pro šest typů počasí.
            Samolepky se objevují u prázdných stavů, chybových hlášení a podle aktuálního
            počasí na dashboardu.
        </p>
        <p class="sticker-credit">
            Ruční kresba:
            <a href="https://github.com/prahogen" target="_blank" rel="noopener">Patch / Prahogen</a>
        </p>
    </div>
    <ul class="sticker-strip" aria-label="Samolepky maskota Patch">
        <?php foreach ($stickerPoses as $pose => $label): ?>
            <li class="sticker-item">
                <img
                    class="sticker"
                    src="<?= e(url('public/img/mascot/' . $pose . '.png')) ?>"
                    alt="Patch – <?= e($label) ?>"
                    width="96"
                    height="96"
                    loading="lazy"
                    decoding="async"
                >
                <span><?= e($label) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
</section>

<?php foreach ($sourceGroups as $index => $group): ?>
    <section class="sources-group" aria-labelledby="sources-<?= e($group['id']) ?>">
        <div class="sources-group-head">
            <img
                class="sticker sticker--group"
                src="<?= e(url('public/img/mascot/' . $group['sticker'] . '.png')) ?>"
                alt=""
                width="72"
                height="72"
                loading="lazy"
                decoding="async"
            >
            <div>
                <p class="eyebrow"><?= e(sprintf('%02d', $index + 1)) ?> / <?= e($group['title']) ?></p>
                <h2 id="sources-<?= e($group['id']) ?>"><?= e($group['title']) ?></h2>
                <p class="hint"><?= e($group['note']) ?></p>
            </div>
        </div>

        <div class="sources-grid">
            <?php foreach ($group['sources'] as $source): ?>
                <article class="card source-card">
                    <div class="source-card-head">
                        <span class="source-kind"><?= e($source['kind']) ?></span>
                        <h3><?= e($source['name']) ?></h3>
                    </div>
                    <p class="source-what"><?= e($source['what']) ?></p>

                    <?php if ($source['endpoints'] !== []): ?>
                        <ul class="source-endpoints" aria-label="Použité endpointy">
                            <?php foreach ($source['endpoints'] as $endpoint): ?>
                                <li><code><?= e($endpoint) ?></code></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <dl class="source-meta">
                        <div>
                            <dt>Licence</dt>
                            <dd><?= e($source['license']) ?></dd>
                        </div>
                        <?php if ($source['cache'] !== ''): ?>
                            <div>
                                <dt>Obnovování</dt>
                                <dd><?= e($source['cache']) ?></dd>
                            </div>
                        <?php endif; ?>
                    </dl>

                    <a class="source-link" href="<?= e($source['site']) ?>" target="_blank" rel="noopener">
                        <?= e(parse_url($source['site'], PHP_URL_HOST) ?: $source['site']) ?> ↗
                    </a>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>

<section class="sources-group" aria-labelledby="sources-internal">
    <div class="sources-group-head">
        <img
            class="sticker sticker--group"
            src="<?= e(url('public/img/mascot/noc.png')) ?>"
            alt=""
            width="72"
            height="72"
            loading="lazy"
            decoding="async"
        >
        <div>
            <p class="eyebrow">04 / Vlastní zdroje</p>
            <h2 id="sources-internal">Stránky a API LAMBDA</h2>
            <p class="hint">Co si aplikace počítá sama a co nabízí ostatním.</p>
        </div>
    </div>

    <div class="internal-grid">
        <article class="card">
            <h3>Stránky</h3>
            <ul class="link-list">
                <?php foreach ($internalPages as $page): ?>
                    <li>
                        <a href="<?= e(url($page['path'])) ?>"><code><?= e($page['path']) ?></code></a>
                        <span><strong><?= e($page['label']) ?></strong> – <?= e($page['what']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </article>

        <article class="card">
            <h3>API endpointy</h3>
            <ul class="link-list link-list--api">
                <?php foreach ($internalApi as $item): ?>
                    <li>
                        <code><?= e($item['endpoint']) ?></code>
                        <span><?= e($item['what']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </article>
    </div>
</section>

<p class="sources-footnote">
    Chybí zdroj, který by tu měl být? Napiš ho do issue v
    <a href="https://github.com/prahogen/LAMBDA/issues" target="_blank" rel="noopener">repozitáři LAMBDA</a>.
</p>

<?php
/**
 * ATMOS – prázdný dashboard (pouze markup a placeholdery, žádná data).
 */
declare(strict_types=1);

$configLoaded = $configLoaded ?? false;
$metricLabels = ['Pocitová teplota', 'Vlhkost', 'Vítr', 'Srážky', 'Tlak', 'Východ slunce', 'Západ slunce'];
?>
<section class="page-head" aria-labelledby="page-title">
    <h1 id="page-title">Přehled počasí</h1>
    <p class="subtitle">Vyberte lokalitu a uvidíte aktuální stav i předpověď.</p>
</section>

<?php if (!$configLoaded): ?>
    <p class="notice" role="status">Chybí <code>config.php</code>. Zkopírujte <code>config.example.php</code> a vyplňte údaje o databázi.</p>
<?php endif; ?>

<section class="search-section" aria-label="Vyhledávání lokality">
    <form class="search" action="<?= e(url('/')) ?>" method="get">
        <label class="sr-only" for="location-search">Název lokality</label>
        <input id="location-search" name="q" type="search" placeholder="Hledat město…" autocomplete="off" aria-describedby="search-hint">
        <button type="button" disabled>Vyhledat</button>
    </form>
    <p class="hint" id="search-hint">Vyhledávání s našeptávačem se doplní v milníku M2.</p>
</section>

<div class="dashboard-grid">
    <section class="card card--current" aria-labelledby="current-title" aria-busy="true">
        <h2 id="current-title">Aktuální počasí</h2>
        <p class="sr-only">Hodnoty počasí se doplní v milníku M2 a M3.</p>
        <div class="current-main">
            <span class="skeleton skeleton--icon" aria-hidden="true"></span>
            <div>
                <p class="temperature placeholder">— °C</p>
                <p class="muted">Stav počasí a ikona</p>
            </div>
        </div>
        <dl class="metric-list">
            <?php foreach ($metricLabels as $label): ?>
                <div class="metric">
                    <dt><?= e($label) ?></dt>
                    <dd class="placeholder">—</dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </section>

    <section class="card card--hourly" aria-labelledby="hourly-title" aria-busy="true">
        <h2 id="hourly-title">Hodinová předpověď</h2>
        <p class="sr-only">Pás hodinové předpovědi se doplní v milníku M3.</p>
        <div class="hourly-strip">
            <?php for ($i = 0; $i < 8; $i++): ?>
                <article class="hour-skeleton">
                    <p class="muted placeholder">—</p>
                    <span class="skeleton skeleton--icon-small" aria-hidden="true"></span>
                    <p class="placeholder">— °C</p>
                    <span class="skeleton skeleton--line skeleton--short" aria-hidden="true"></span>
                </article>
            <?php endfor; ?>
        </div>
    </section>

    <section class="card card--daily" aria-labelledby="daily-title" aria-busy="true">
        <h2 id="daily-title">Denní předpověď</h2>
        <p class="sr-only">Denní karty se doplní v milníku M3.</p>
        <div class="daily-grid">
            <?php for ($i = 0; $i < 7; $i++): ?>
                <article class="day-skeleton">
                    <p class="muted placeholder">—</p>
                    <span class="skeleton skeleton--icon-small" aria-hidden="true"></span>
                    <p class="placeholder">— °</p>
                    <span class="skeleton skeleton--line skeleton--short" aria-hidden="true"></span>
                </article>
            <?php endfor; ?>
        </div>
    </section>

    <section class="card card--chart" aria-labelledby="chart-title" aria-busy="true">
        <h2 id="chart-title">Graf vývoje počasí</h2>
        <div class="chart-skeleton" role="img" aria-label="Místo pro graf teploty a srážek. Graf se doplní v milníku M4.">
            <span>Graf se doplní v milníku M4</span>
        </div>
    </section>
</div>

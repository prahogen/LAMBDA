<?php
/**
 * LAMBDA – stránka aktivních výstrah (M5).
 *
 * Seznam aktivních meteorologických výstrah z /api/alerts (serverově vykresleno,
 * takže stránka funguje i bez JavaScriptu). Karty výstrah jsou barevně odlišené
 * podle závažnosti, nechybí platnost, popis a odkaz na zdroj.
 *
 * Hledání funguje dvakrát: server podle parametru ?q= skryje nevyhovující karty
 * (bez JavaScriptu) a public/js/alerts.js filtruje okamžitě při psaní.
 */
declare(strict_types=1);

$pageId = 'alerts';
$configLoaded = $configLoaded ?? false;
$alerts = is_array($alerts ?? null) ? $alerts : [];
$alertError = $alertError ?? null;
$alertQuery = clean_text_param($alertQuery ?? '', 100);
$area = clean_text_param($area ?? '', 191);

$totalAlerts = count($alerts);
$matchCount = 0;
foreach ($alerts as $alert) {
    if (lambda_alert_matches($alert, $alertQuery)) {
        $matchCount++;
    }
}

$hasQuery = $alertQuery !== '';
$showEmpty = $totalAlerts === 0 || ($hasQuery && $matchCount === 0);
$emptyText = $totalAlerts === 0
    ? 'Žádné aktivní výstrahy.'
    : 'Pro „' . $alertQuery . '“ nebyla nalezena žádná výstraha.';
$emptySticker = $totalAlerts === 0 ? 'jasno' : 'mraky';
$statusText = $totalAlerts === 0
    ? 'Zatím žádné aktivní výstrahy.'
    : ($hasQuery
        ? sprintf('Nalezeno %d z %d výstrah pro „%s“.', $matchCount, $totalAlerts, $alertQuery)
        : sprintf('Zobrazeny všechny výstrahy (%d).', $totalAlerts));

$alertWord = $totalAlerts === 1 ? 'výstraha' : ($totalAlerts <= 4 ? 'výstrahy' : 'výstrah');
$alertAdjective = $totalAlerts <= 4 ? 'aktivní' : 'aktivních';
?>
<section class="page-head" aria-labelledby="page-title">
    <p class="eyebrow">05 / Výstrahy</p>
    <h1 id="page-title">Meteorologické výstrahy</h1>
    <p class="subtitle">Aktivní výstrahy pro Českou republiku (zdroj: MeteoAlarm).</p>
</section>

<?php if (!$configLoaded): ?>
    <p class="notice" role="status">Chybí <code>config.php</code>. Zkopírujte <code>config.example.php</code> a vyplňte údaje o databázi.</p>
<?php endif; ?>

<?php if ($alertError !== null): ?>
    <p class="notice" role="status"><?= e($alertError) ?></p>
<?php endif; ?>

<?php if ($totalAlerts > 0): ?>
    <section class="alert-banner" role="region" aria-label="Banner aktivních výstrah">
        <span class="banner-dot" aria-hidden="true"></span>
        <span>Platí <?= e((string) $totalAlerts) ?> <?= e($alertAdjective) ?> <?= e($alertWord) ?>. Sledujte vývoj a řiďte se pokyny ČHMÚ.</span>
        <a class="button" href="<?= e(url('/alerts')) ?>">Všechny výstrahy</a>
    </section>
<?php endif; ?>

<section class="alerts-search" aria-labelledby="alerts-search-title">
    <h2 class="sr-only" id="alerts-search-title">Hledat ve výstrahách</h2>
    <form
        class="search"
        role="search"
        action="<?= e(url('/alerts')) ?>"
        method="get"
        data-alerts-search-form
    >
        <?php if ($area !== ''): ?>
            <input type="hidden" name="area" value="<?= e($area) ?>">
        <?php endif; ?>
        <label class="sr-only" for="alerts-search">Hledat ve výstrahách</label>
        <input
            id="alerts-search"
            name="q"
            type="search"
            value="<?= e($alertQuery) ?>"
            placeholder="Hledat jev, oblast nebo popis…"
            autocomplete="off"
            spellcheck="false"
            data-alerts-search-input
        >
        <button type="submit">Hledat</button>
    </form>
    <p class="hint">Hledá v názvu, oblasti, popisu a závažnosti. Diakritika není nutná.</p>
    <p class="search-status" role="status" aria-live="polite" data-alerts-status><?= e($statusText) ?></p>
</section>

<div class="alerts-page" data-alerts data-alerts-total="<?= e((string) $totalAlerts) ?>" role="region" aria-label="Seznam aktivních výstrah">
    <div class="alerts-list" data-alerts-list role="list" aria-label="Aktivní výstrahy">
        <?php foreach ($alerts as $alert): ?>
            <?php $isMatch = lambda_alert_matches($alert, $alertQuery); ?>
            <article
                class="alert-card"
                data-alert-card
                data-search="<?= e(lambda_alert_search_haystack($alert)) ?>"
                data-severity="<?= e(strtolower((string) ($alert['severity'] ?? 'minor'))) ?>"
                <?= $isMatch ? '' : 'hidden' ?>
            >
                <div class="alert-head">
                    <span class="alert-chip alert-chip--<?= e(strtolower((string) ($alert['severity'] ?? 'minor'))) ?>">
                        <?= e($alert['severity']) ?>
                    </span>
                    <time class="alert-valid" aria-label="Platí od <?= e($alert['valid_from']) ?> do <?= e($alert['valid_to']) ?>">
                        <?= e($alert['valid_from']) ?> – <?= e($alert['valid_to']) ?>
                    </time>
                </div>
                <h3><?= e($alert['title']) ?></h3>
                <p class="alert-area"><?= e($alert['area']) ?></p>
                <?php if ($alert['description'] !== ''): ?>
                    <p class="alert-description"><?= e($alert['description']) ?></p>
                <?php endif; ?>
                <?php if ($alert['url'] !== ''): ?>
                    <a class="button" href="<?= e($alert['url']) ?>" target="_blank" rel="noopener">Zdroj: MeteoAlarm →</a>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>

    <div
        class="alerts-empty"
        data-alerts-empty
        data-sticker-empty="<?= e(url('public/img/mascot/jasno.png')) ?>"
        data-sticker-search="<?= e(url('public/img/mascot/mraky.png')) ?>"
        <?= $showEmpty ? '' : 'hidden' ?>
    >
        <img
            class="alerts-empty-sticker"
            src="<?= e(url('public/img/mascot/' . $emptySticker . '.png')) ?>"
            alt=""
            width="104"
            height="104"
            loading="lazy"
            decoding="async"
            data-alerts-empty-sticker
        >
        <p class="empty-state" data-alerts-empty-text><?= e($emptyText) ?></p>
    </div>
</div>

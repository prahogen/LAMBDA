<?php
/**
 * LAMBDA – stránka aktivních výstrah (M5).
 *
 * Seznam aktivních meteorologických výstrah z /api/alerts (serverově vykresleno,
 * takže stránka funguje i bez JavaScriptu). Karty výstrah jsou barevně odlišené
 * podle závažnosti, nechybí platnost, popis a odkaz na zdroj.
 */
declare(strict_types=1);

$pageId = 'alerts';
$configLoaded = $configLoaded ?? false;
$alerts = $alerts ?? [];
$alertError = $alertError ?? null;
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

<?php if ($alerts !== []): ?>
    <section class="alert-banner" role="region" aria-label="Banner aktivních výstrah">
        <span class="banner-dot" aria-hidden="true"></span>
        <span>Platí <?= e(count($alerts)) ?> aktivní<?= count($alerts) === 1 ? 'á' : 'é' ?> výstraha<?= count($alerts) === 1 ? '' : 'ř' ?>. Sledujte vývoj a řiďte se pokyny ČHMÚ.</span>
        <a class="button" href="<?= e(url('/alerts')) ?>">Všechny výstrahy</a>
    </section>
<?php endif; ?>

<div class="alerts-page" role="region" aria-label="Seznam aktivních výstrah">
    <div class="alerts-list" data-alerts-list role="list" aria-label="Aktivní výstrahy">
        <?php foreach ($alerts as $alert): ?>
            <article class="alert-card" data-alert-card data-severity="<?= e(strtolower((string) ($alert['severity'] ?? 'minor'))) ?>">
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
    <p class="empty-state" data-alerts-empty><?= $alerts !== [] ? 'hidden' : '' ?>>Žádné aktivní výstrahy</p>
</div>

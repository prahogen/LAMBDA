<?php
/**
 * LAMBDA – společná HTML kostra (tmavé téma, mobilní spodní navigace).
 *
 * @var string $pageTitle
 * @var string $content Hotové HTML z view – obsah už je escapovaný na úrovni jednotlivých hodnot.
 * @var string|null $pageId Identifikátor stránky pro inicializaci JS (data-page).
 */
declare(strict_types=1);

$pageId = $pageId ?? '';
?>
<!doctype html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="theme-color" content="#0b0e14">
    <meta name="description" content="LAMBDA – přehled počasí z více zdrojů">
    <title><?= e($pageTitle) ?></title>
    <?php if (defined('APP_URL')): ?>
        <link rel="canonical" href="<?= e(rtrim(APP_URL, '/') . '/') ?>">
    <?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=DM+Sans:wght@400;500;600&family=Manrope:wght@600;700;800&display=swap"
    >
    <link rel="stylesheet" href="<?= e(url('public/css/app.css')) ?>">
    <script type="module" src="<?= e(url('public/js/app.js')) ?>"></script>
    <script type="module">
        import { mountLambdas } from '<?= e(url('public/js/lambdas.js')) ?>';
        mountLambdas();
    </script>
    <?= $pageHeadAssets ?? '' ?>
</head>
<body data-page="<?= e($pageId) ?>" data-base="<?= e(url('/')) ?>">
<a class="skip-link" href="#main">Přeskočit na obsah</a>

<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(url('/')) ?>" aria-label="lambda – zpět na přehled">
            <span class="brand-mark brand-mark--text" aria-hidden="true">λ</span>
            <span class="brand-word">lambda</span>
        </a>

        <nav class="desktop-nav" aria-label="Hlavní navigace">
            <ul>
                <li><a href="<?= e(url('/')) ?>">Dashboard</a></li>
                <li><a href="<?= e(url('/map')) ?>">Mapy</a></li>
                <li><a href="<?= e(url('/compare')) ?>">Porovnání</a></li>
                <li><a href="<?= e(url('/history')) ?>">Historie</a></li>
                <li><a href="<?= e(url('/alerts')) ?>">Výstrahy</a></li>
                <li><a href="<?= e(url('/sources')) ?>">Zdroje</a></li>
            </ul>
        </nav>
    </div>
</header>

<main id="main" class="container">
    <?= $content ?>
</main>

<footer class="site-footer">
    <div class="container">
        <p>LAMBDA · přehled počasí z více meteorologických zdrojů</p>
        <p>Data Open-Meteo · MET Norway · MeteoAlarm · RainViewer · časy v pásmu lokality</p>
        <p class="footer-links">
            <a href="<?= e(url('/sources')) ?>">Zdroje a API</a>
            <a href="https://github.com/prahogen/LAMBDA" target="_blank" rel="noopener">GitHub</a>
        </p>
        <p class="footer-credit">
            <span class="footer-credit-mark" aria-hidden="true">λ</span>
            <a href="https://github.com/prahogen" target="_blank" rel="noopener">Prahogen</a>
            <span>with the use of AI</span>
        </p>
        <p class="footer-sticker-credit">Samolepky ručně nakreslil Patch (aka Prahogen).</p>
    </div>
</footer>

<nav class="bottom-nav" aria-label="Spodní navigace">
    <ul>
        <li>
            <a href="<?= e(url('/')) ?>">
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 11 12 4l9 7v9H3z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
                <span>Dashboard</span>
            </a>
        </li>
        <li>
            <a href="<?= e(url('/map')) ?>">
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m3 6 6-2 6 2 6-2v14l-6 2-6-2-6 2z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
                <span>Mapy</span>
            </a>
        </li>
        <li>
            <a href="<?= e(url('/compare')) ?>">
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 20V9m6 11V4m4 16v-7m6 7V7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                <span>Porovnání</span>
            </a>
        </li>
        <li>
            <a href="<?= e(url('/history')) ?>">
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5m4-1v4l3 2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>Historie</span>
            </a>
        </li>
        <li>
            <a href="<?= e(url('/alerts')) ?>">
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 3 2 20h20L12 3zm0 6v5m0 3h.01" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>Výstrahy</span>
            </a>
        </li>
    </ul>
</nav>
    <?= $pageBodyAssets ?? '' ?>
</body>
</html>

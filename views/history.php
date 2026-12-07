<?php
/**
 * LAMBDA – stránka historie (M4).
 *
 * Vyhledávač lokalit, graf uložených předpovědí z databáze a tabulka záznamů.
 */
declare(strict_types=1);

$pageId = 'history';
$configLoaded = $configLoaded ?? false;
?>
<section class="page-head" aria-labelledby="page-title">
    <p class="eyebrow">05 / Historie</p>
    <h1 id="page-title">Historie předpovědí</h1>
    <p class="subtitle">Uložené předpovědi a počasí pro vybranou lokalitu.</p>
</section>

<?php if (!$configLoaded): ?>
    <p class="notice" role="status">Chybí <code>config.php</code>. Zkopírujte <code>config.example.php</code> a vyplňte údaje o databázi.</p>
<?php endif; ?>

<section class="search-section" aria-labelledby="history-search-title">
    <h2 class="sr-only" id="history-search-title">Vyhledání lokality</h2>
    <form
        class="search"
        role="search"
        action="#"
        data-search-form
    >
        <label class="sr-only" for="history-location-search">Název lokality</label>
        <input
            id="history-location-search"
            type="search"
            placeholder="Hledat město…"
            autocomplete="off"
            spellcheck="false"
            role="combobox"
            aria-autocomplete="list"
            aria-expanded="false"
            aria-controls="history-search-results"
            aria-haspopup="listbox"
            aria-describedby="history-search-hint"
            data-search-input
        >
        <button type="submit" data-search-button>Hledat</button>
        <ul
            class="search-results"
            id="history-search-results"
            role="listbox"
            aria-label="Nalezené lokality"
            hidden
            data-search-results
        ></ul>
    </form>
    <p class="hint" id="history-search-hint">Napište alespoň 2 znaky. V našeptávači se pohybujte šipkami a vyberte Enterem.</p>
    <p class="search-status" role="status" aria-live="polite" data-search-status></p>
</section>

<div class="history" data-history>
    <p class="notice" role="status" data-history-prompt>Vyberte lokalitu pro zobrazení historie předpovědí.</p>

    <section
        class="card card--chart history-card"
        aria-labelledby="history-chart-title"
        hidden
        data-history-card
    >
        <div class="card-head">
            <h2 id="history-chart-title"><span class="section-num" aria-hidden="true">05</span> Graf uložené předpovědi</h2>
            <div class="chart-range" role="group" aria-label="Rozsah grafu">
                <button type="button" class="chart-range-button is-active" data-range="24h">24 h</button>
                <button type="button" class="chart-range-button" data-range="7d">7 d</button>
                <button type="button" class="chart-range-button" data-range="14d">14 d</button>
            </div>
        </div>
        <div class="chart-wrap">
            <canvas
                id="history-chart"
                width="720"
                height="260"
                role="img"
                aria-label="Graf teploty a srážek z databáze"
            ></canvas>
        </div>
    </section>

    <section class="card" hidden data-history-table-card>
        <div class="card-head">
            <h2>Záznamy v databázi</h2>
        </div>
        <div class="table-wrap" data-history-table>
            <table role="grid" aria-label="Záznamy předpovědi">
                <thead>
                    <tr>
                        <th scope="col">Čas</th>
                        <th scope="col">Teplota</th>
                        <th scope="col">Srážky</th>
                        <th scope="col">Vítr</th>
                        <th scope="col">Zdroj</th>
                    </tr>
                </thead>
                <tbody data-history-rows></tbody>
            </table>
        </div>
        <p class="empty-state" data-history-empty hidden>
            Pro vybranou lokalitu nejsou k dispozici žádné záznamy. Po uložení první předpovědi se data objeví zde.
        </p>
    </section>
</div>

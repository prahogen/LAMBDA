# ATMOS

ATMOS je webová aplikace pro přehled počasí z více meteorologických zdrojů. Tato složka obsahuje **milník M1 – Kostru**: funkční front controller, router, PDO připojení, tmavé responzivní rozhraní a kompletní databázové schéma. Stránky zatím zobrazují pouze placeholdery – žádná data z API se nenačítají.

## Požadavky

- PHP 8.1 nebo novější
- MySQL 8 (InnoDB, utf8mb4)
- Apache s modulem `mod_rewrite` (Hostify shared hosting)
- Žádný Composer, Node.js ani build step

## Instalace

1. Nahrajte obsah složky `ATMOS` na hosting (např. do adresáře `atmos/` nebo do kořene domény). Soubory `PLAN.md` a `PROMPT.md` nejsou součástí aplikace.
2. Zkopírujte `config.example.php` na `config.php` (`cp config.example.php config.php`).
3. V `config.php` upravte `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_URL`, `APP_TIMEZONE` a `MET_USER_AGENT`. Soubor `config.php` je v `.gitignore` – nikdy do něj nedávejte hodnoty z repozitáře ani ho nepublikujte.
4. V phpMyAdmin vytvořte databázi se stejným názvem jako `DB_NAME` (kolace `utf8mb4_unicode_ci`) a importujte `sql/schema.sql`.
5. Nastavte práva: soubory `0644`, složky `0755`, `config.php` ideálně `0600`. Vlastník musí být uživatel hostingu, aby PHP mohl soubor číst.
6. Ověřte, že `.htaccess` funguje: otevřete `https://vase-domena/`, měli byste vidět prázdný dashboard bez chyb. Neznámá adresa zobrazí stránku 404.
7. Dokud není `config.php`, zobrazí se v dashboardu upozornění a aplikace použije vzorové hodnoty – stránka nepadá.

## Struktura

```
ATMOS/
├─ index.php              # front controller, registrace rout, vykreslení view
├─ config.example.php     # vzor konfigurace (bez reálných údajů)
├─ config.php             # lokální konfigurace (gitignore, nevytváří se v repo)
├─ .htaccess              # pretty URL, HTTPS redirect, blokace citlivých složek
├─ src/
│  ├─ Router.php          # minimální GET router, query parametry, 404
│  ├─ Db.php              # PDO singleton (líné připojení)
│  └─ helpers.php         # e(), url(), formátování čísel, vykreslení view
├─ views/
│  ├─ layout.php          # HTML5 kostra, navigace, tmavé téma
│  ├─ dashboard.php       # prázdný dashboard se skeleton stavy
│  └─ 404.php             # 404 a placeholder pro připravované stránky
├─ public/
│  ├─ css/app.css         # design tokens, layout, skeleton, responzivita
│  └─ js/app.js           # prázdný modul s TODO pro další milníky
├─ sql/schema.sql         # kompletní schéma (7 tabulek, indexy, FK)
└─ README.md
```

## Stav milníků

- **M1 – Kostra: hotovo.** Aplikace běží, routy a databázové schéma jsou připravené, stránky obsahují pouze placeholdery.
- **M2 – Data: čeká.** HTTP wrapper, cache, Open-Meteo forecast a geocoding, API proxy.
- **M3 – UI jádro: čeká.** Reálná data v kartách, vyhledávač, stránka lokality.
- **M4 – Grafy a historie: čeká.**
- **M5 – Mapy a výstrahy: čeká.**
- **M6 – Porovnání a doladění: čeká.**

Routy `/location`, `/compare`, `/map`, `/history` a `/alerts` jsou registrované, ale zatím zobrazují informační placeholder.

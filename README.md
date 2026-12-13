# LAMBDA

LAMBDA je webová aplikace pro přehled počasí z více meteorologických zdrojů. Tato složka obsahuje **milníky M1–M2**: funkční front controller, router, PDO připojení, tmavé responzivní rozhraní, kompletní databázové schéma a serverové API pro předpověď a geocoding z Open-Meteo (včetně cache). Stránky zatím zobrazují pouze placeholdery – napojení UI na data přijde v M3.

## Požadavky

- PHP 8.1 nebo novější (rozšíření `curl`, `pdo_mysql`, `json`)
- MySQL 8 (InnoDB, utf8mb4)
- Apache s modulem `mod_rewrite` (Hostify shared hosting)
- Žádný Composer, Node.js ani build step

## Instalace

1. Nahrajte obsah složky `LAMBDA` na hosting (např. do adresáře `lambda/` nebo do kořene domény). Soubory `PLAN.md` a `PROMPT.md` nejsou součástí aplikace.
2. Zkopírujte `config.example.php` na `config.php` (`cp config.example.php config.php`).
3. V `config.php` upravte `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_URL`, `APP_TIMEZONE`, `USER_AGENT` a `CACHE_DIR`. Soubor `config.php` je v `.gitignore` – nikdy do něj nedávejte hodnoty z repozitáře ani ho nepublikujte. `USER_AGENT` musí obsahovat název aplikace a kontakt (např. `LAMBDA/0.1 (https://example.com/lambda; kontakt@example.com)`). Volitelně vyplňte `CARTO_API_KEY` (zdarma na [carto.com/basemaps/apikey](https://carto.com/basemaps/apikey/)) – bez klíče CARTO kreslí do mapy vodoznak „API key required“. Klíč je veřejný (posílá se z prohlížeče), ale necommitujte ho; v administraci CARTO ho omezíte na doménu aplikace.
4. V phpMyAdmin vytvořte databázi se stejným názvem jako `DB_NAME` (kolace `utf8mb4_unicode_ci`) a importujte `sql/schema.sql`.
5. Nastavte práva: soubory `0644`, složky `0755`, `config.php` ideálně `0600`. Vlastník musí být uživatel hostingu, aby PHP mohl soubor číst. Složka `runtime/cache/` musí být zapisovatelná – použije se, když DB není dostupná.
6. Ověřte, že `.htaccess` funguje: otevřete `https://vase-domena/`, měli byste vidět prázdný dashboard bez chyb. Neznámá adresa zobrazí stránku 404.
7. Dokud není `config.php`, zobrazí se v dashboardu upozornění a aplikace použije vzorové hodnoty – stránka nepadá. Stejně tak API funguje i bez DB (ukládá do souborové cache).

## Lokální vývoj

Vestavěný PHP server nepotřebuje Apache ani `mod_rewrite`. V kořeni projektu (`LAMBDA`) spusťte:

```bash
php -S localhost:8000 dev/router.php
```

Router `dev/router.php` servíruje statické soubory z `public/` a vše ostatní předá do `index.php`. Na produkci se nepoužívá (obstará jej `.htaccess`) a je tam i zablokovaný.

Konfiguraci nastavte v `LAMBDA/config.php` (zkopírujte z `config.example.php` a upravte DB údaje i `USER_AGENT`). Bez funkční DB aplikace nespadne – cache se automaticky přesune do `runtime/cache/`, který je v `.gitignore` (kromě `.gitkeep`).

Když MySQL lokálně neběží, první požadavek po dvou minutách zkusí připojení (na Windows to může trvat ~2 s). Výsledek se zapamatuje v `runtime/cache/.db-unavailable`, takže další požadavky jdou rovnou do souborové cache a jsou rychlé. Na hostingu s funkční DB se tento soubor vůbec nevytvoří.

API endpoints (lze zkusit i přes `curl`):

- `http://localhost:8000/api/geocode?q=Praha` → `{ "results": [ ... ] }`
- `http://localhost:8000/api/forecast?lat=50.08&lon=14.44` → `{ "current": {...}, "hourly": [...], "daily": [...], "fetched_at": "...", "source": "open-meteo" }`

Předpověď se cacheuje 10 minut, geocoding 24 hodin. Při chybě API vrátí endpoint JSON s klíčem `error` a HTTP 502.

## DNS a databáze

Podrobný postup pro doménu a MySQL je v [docs/DNS-A-DATABAZE.md](docs/DNS-A-DATABAZE.md) –
DNS záznamy (A, CNAME, TXT, MX, propagace, SSL) i založení databáze, import
schématu, ověření a záloha.

## Struktura

```
LAMBDA/
├─ index.php              # front controller, registrace rout (i API), vykreslení view
├─ config.example.php     # vzor konfigurace (bez reálných údajů)
├─ config.php             # lokální konfigurace (gitignore, nevytváří se v repo)
├─ .htaccess              # pretty URL, HTTPS redirect, blokace citlivých složek
├─ dev/
│  └─ router.php          # router pro php -S (jen lokální vývoj)
├─ src/
│  ├─ Router.php          # minimální GET router, query parametry, 404
│  ├─ Db.php              # PDO singleton (líné připojení)
│  ├─ Http.php            # cURL wrapper (timeout, User-Agent, redirecty, TLS)
│  ├─ Cache.php           # cache s TTL (api_cache → soubory při výpadku DB)
│  ├─ Weather/
│  │  └─ OpenMeteo.php    # normalizovaná předpověď + geocoding
│  └─ helpers.php         # e(), url(), json_response(), query_param(), view
├─ api/
│  ├─ forecast.php        # GET ?lat=..&lon=.., cache 600 s
│  └─ geocode.php         # GET ?q=..., cache 86400 s
├─ views/
│  ├─ layout.php          # HTML5 kostra, navigace, tmavé téma
│  ├─ dashboard.php       # prázdný dashboard se skeleton stavy
│  └─ 404.php             # 404 a placeholder pro připravované stránky
├─ public/
│  ├─ css/app.css         # design tokens, layout, skeleton, responzivita
│  └─ js/app.js           # prázdný modul s TODO pro další milníky
├─ runtime/cache/         # souborová cache (gitignore)
├─ sql/schema.sql         # kompletní schéma (7 tabulek, indexy, FK)
└─ README.md
```

## Stav milníků

- **M1 – Kostra: hotovo.** Aplikace běží, routy a databázové schéma jsou připravené.
- **M2 – Data: hotovo.** HTTP wrapper, cache (DB + soubory), Open-Meteo forecast a geocoding, API proxy a lokální dev router. Ověřeno na reálných datech.
- **M3 – UI jádro: čeká.** Reálná data v kartách, vyhledávač, stránka lokality.
- **M4 – Grafy a historie: čeká.**
- **M5 – Mapy a výstrahy: čeká.**
- **M6 – Porovnání a doladění: čeká.**

Routy `/location`, `/compare`, `/map`, `/history` a `/alerts` jsou registrované, ale zatím zobrazují informační placeholder.

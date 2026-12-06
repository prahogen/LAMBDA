# Prompt pro AI agenta – projekt LAMBDA

Zkopíruj celý text níže (od „Jsi senior…“) jako první zprávu agentovi.

---

Jsi senior full-stack vývojář. Stavíš webovou aplikaci **LAMBDA** – přehled počasí s více zdroji dat. Pracuj přírůstkově po milnících, po každém milníku se zastav a ukaž mi, co je hotové. Nejdřív mi napiš plán a strukturu souborů, počkej na moje schválení, teprve pak kóduj.

## 1. Zadání

Webová aplikace pro zobrazení počasí. Uživatel vyhledá lokalitu (město kdekoliv na světě), uvidí aktuální podmínky, hodinovou a dlouhodobou předpověď, grafy vývoje, meteorologické mapy, výstrahy a historii. Data z více meteorologických API, mezi sebou porovnatelná. Moderní tmavé rozhraní, plně responzivní.

## 2. Technologie (pevně dané)

- **Backend:** PHP 8.1+ (bez frameworku, vlastní minimální router), PDO, MySQL 8
- **Frontend:** vanilla JavaScript (ES2022, moduly), HTML5, CSS3 s custom properties – **žádný build step**, žádný React/Vue
- **Knihovny přes CDN:** Chart.js (grafy), Leaflet (mapy)
- **Hosting:** Hostify (shared hosting, Apache, PHP, MySQL) – vše musí fungovat bez Node.js, bez Composeru a bez CLI nástrojů na serveru
- **Fonty:** systémový stack nebo Google Fonts (Inter)

Nepřidávej další závislosti bez vysvětlení.

## 3. Zdroje dat

Všechna volání jdou **ze serveru** (PHP proxy + cache), nikdy přímo z prohlížeče – kvůli CORS, limitům a skrytí klíčů.

**Primární – Open-Meteo (bez API klíče):**
- Předpověď: `https://api.open-meteo.com/v1/forecast`
  - `current=temperature_2m,apparent_temperature,relative_humidity_2m,precipitation,weather_code,wind_speed_10m,wind_direction_10m,surface_pressure,is_day`
  - `hourly=temperature_2m,precipitation_probability,precipitation,weather_code,wind_speed_10m`
  - `daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum,precipitation_probability_max,wind_speed_10m_max,sunrise,sunset`
  - `timezone=auto&forecast_days=14`
- Geocoding: `https://geocoding-api.open-meteo.com/v1/search?name={q}&count=10&language=cs&format=json`
- Dokumentaci si ověř na open-meteo.com, parametry se mohou změnit.

**Sekundární – MET Norway (pro porovnání):**
- `https://api.met.no/weatherapi/locationforecast/2.0/compact?lat={lat}&lon={lon}`
- **Vyžaduje hlavičku `User-Agent` s názvem aplikace a kontaktem** – nastav ji v configu.

**Mapy – RainViewer:**
- `https://api.rainviewer.com/public/weather-maps.json` → vrací seznam radarových snímků a cestu k tile šabloně pro Leaflet.

**Výstrahy – MeteoAlarm:**
- Atom feed pro ČR (ověř aktuální URL, formát se může měnit). Parsuj XML, filtruj podle lokality/oblasti, ukládej do DB, deduplikuj podle ID/hash.

Pokud některý endpoint nefunguje nebo se změnil, **ověř ho živě** a použij funkční alternativu; neimprovizuj naslepo.

## 4. Databázové schéma (MySQL, InnoDB, utf8mb4)

Navrhni a vytvoř tyto tabulky (můžeš doplnit indexy a cizí klíče):

- `locations` – id, name, country, country_code, admin1, latitude, longitude, timezone, created_at, UNIQUE(latitude, longitude)
- `favorites` – id, location_id, user_token (anonymní cookie), created_at
- `forecast_runs` – id, location_id, source ENUM('open-meteo','met-no'), fetched_at, raw JSON nebo TEXT
- `forecast_points` – id, run_id, target_time, temperature, apparent_temperature, precipitation, precipitation_probability, wind_speed, wind_direction, weather_code, INDEX(location_id, target_time)
- `observations` – id, location_id, measured_at, temperature, precipitation, wind_speed, source (pro historii skutečného počasí)
- `alerts` – id, source, external_id, area, severity, title, description, valid_from, valid_to, url, hash UNIQUE
- `api_cache` – cache_key PRIMARY, payload LONGTEXT, expires_at, INDEX(expires_at)

## 5. Funkce a stránky

1. **Dashboard `/`**
   - Vyhledávací pole s našeptávačem (geocoding, debounce 300 ms)
   - Karta aktuálního počasí: velká teplota, ikona podle `weather_code`, pocitová teplota, vítr, vlhkost, srážky, tlak, východ/západ slunce
   - Horizontální pás hodinové předpovědi (24 h, scrollovatelný)
   - Karty denní předpovědi (7–14 dní)
   - Graf teploty a srážek (Chart.js)
   - Banner výstrah, pokud nějaká platí
2. **Lokalita `/location?lat=..&lon=..&name=..`** – vše výše pro konkrétní místo, přidání do oblíbených
3. **Porovnání `/compare`** – tabulka Open-Meteo vs. MET Norway po hodinách/dnech, zvýraznění rozdílů > 2 °C
4. **Mapy `/map`** – Leaflet, tmavé podkladové dlaždice, radar RainViewer s časovou osou, markery oblíbených lokalit
5. **Historie `/history`** – výběr lokality a rozsahu, graf uložených předpovědí vs. skutečnost
6. **Výstrahy `/alerts`** – seznam aktivních výstrah s platností a závažností

## 6. Design

- Tmavé téma jako výchozí (bez přepínače, nebo s ním – volitelné)
- Paleta: pozadí `#0B1220`, povrch `#121A2B`, akcent `#4CC9F0`, text `#E6EDF7`, tlumený text `#8A9BB4`, varování `#F4A261`, nebezpečí `#E63946`, úspěch `#2EC4B6`
- Karty s radiusem 16 px, jemný border `1px solid rgba(255,255,255,.06)`, žádné přehnané stíny
- Mobile-first: na mobilu spodní navigace, na desktopu horní lišta
- Čísla tabulková (`font-variant-numeric: tabular-nums`), ticker karty velké a čitelné
- Přístupnost: kontrast min. 4.5:1, focus stavy, `prefers-reduced-motion`, alt texty, sémantické HTML
- Ikony počasí: vlastní SVG mapa `weather_code → ikona`, žádná závislost na externí ikonové knihovně

## 7. Bezpečnost a kvalita

- Všechny DB dotazy přes PDO s prepared statements, žádná concatenace SQL
- Vstupy validuj na serveru (souřadnice jako float v rozsahu, `name` max 100 znaků, whitelist parametrů)
- Výstupy escapuj (`htmlspecialchars`) – XSS
- Konfigurace (DB credentials, User-Agent, případné klíče) v `config.php`, který je v `.gitignore`; přilož `config.example.php`
- Cache: `api_cache` s TTL 10 min pro předpověď, 24 h pro geocoding; při výpadku API vrať poslední známá data a označ je jako „z cache“
- Ošetři timeouty (cURL, 8 s), HTTP 429 a nevalidní JSON – appka nikdy nesmí zobrazit bílou stránku
- Loguj chyby do souboru, ne do výstupu
- Rate limiting na vlastní proxy (max N requestů/min na IP) – jednoduchý DB/file counter

## 8. Struktura projektu (orientační, můžeš upravit)

```
/
├─ index.php                 # front controller / router
├─ config.example.php
├─ .htaccess                 # pretty URL, HTTPS redirect
├─ src/
│  ├─ Router.php
│  ├─ Db.php
│  ├─ Http.php               # cURL wrapper, timeout, User-Agent
│  ├─ Cache.php
│  ├─ Weather/OpenMeteo.php
│  ├─ Weather/MetNo.php
│  ├─ Weather/Geocoding.php
│  ├─ Alerts/MeteoAlarm.php
│  └─ helpers.php
├─ api/
│  ├─ forecast.php
│  ├─ geocode.php
│  ├─ compare.php
│  └─ alerts.php
├─ views/
│  ├─ layout.php
│  ├─ dashboard.php
│  ├─ location.php
│  ├─ compare.php
│  ├─ map.php
│  ├─ history.php
│  └─ alerts.php
├─ public/
│  ├─ css/app.css
│  ├─ js/app.js, search.js, charts.js, map.js
│  └─ img/icons/*.svg
├─ sql/schema.sql
├─ cron/fetch.php            # volitelné, jinak ukládej při requestu
└─ README.md
```

## 9. Milníky – dělej v tomto pořadí

**M1 – Kostra:** struktura složek, `config.example.php`, `Db.php`, router, layout, prázdný dashboard, `sql/schema.sql`. Aplikace se dá nasadit a zobrazí prázdnou stránku bez chyb.

**M2 – Data:** `Http.php` + `Cache.php`, Open-Meteo forecast a geocoding, `api/forecast.php`, `api/geocode.php`. Ověř reálná data (ukaž mi ukázkovou odpověď).

**M3 – UI jádro:** dashboard s aktuálním počasím, hodinovým pásem a denními kartami, vyhledávač s našeptávačem, routing na lokalitu, tmavý design, responsivita.

**M4 – Grafy a historie:** Chart.js grafy, ukládání do `forecast_runs`/`forecast_points`, stránka historie, oblíbené lokality.

**M5 – Mapy a výstrahy:** Leaflet + RainViewer radar, MeteoAlarm výstrahy + banner.

**M6 – Porovnání a doladění:** MET Norway, stránka porovnání, výkon, přístupnost, README, finální test na 360 px.

## 10. Akceptační kritéria

- Vyhledám „Praha“, „Brno“ i „London“ a dostanu správné počasí
- Data odpovídají realitě (porovnej s open-meteo.com)
- Všechny DB dotazy jsou prepared statements
- Žádný API klíč ani credentials v klientském JS
- Při vypnutém API (simuluj) appka zobrazí cache/chybovou hlášku, ne bílou stránku
- Funguje na 360 px, 768 px i 1440 px
- Lighthouse (mobile) performance ≥ 80, accessibility ≥ 90
- README popisuje instalaci krok za krokem (import SQL, config, práva)

## 11. Co nedělat

- Nepoužívej frameworky, Composer ani build step
- Nedělej uživatelské účty a přihlašování – oblíbené jen přes anonymní cookie token
- Neimplementuj platby, notifikace e-mailem ani PWA service worker (není v zadání)
- Nevymýšlej si API endpointy – co nefunguje, ověř a nahraď funkční alternativou
- Nepřepisuj hotové milníky „vylepšováním“, pokud o to nepožádám

Začni tím, že mi shrneš, jak zadání rozumíš, navrhneš strukturu souborů a databázové schéma, a vypíšeš, co budeš potřebovat vědět (přístupy k Hostify, PHP verze, doména). Pak počkej na schválení.

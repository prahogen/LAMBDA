# Stav projektu – handoff

Aktualizováno: 1. 12. 2026

## Kde jsme

| Milník | Stav |
|--------|------|
| M1 – kostra (router, PDO, layout, SQL schema) | hotovo, commit `cc5a137` |
| M2 – data (Open-Meteo, cache, JSON API) | hotovo, ověřeno proti živému API |
| M3 – UI jádro (dashboard, vyhledávač, lokalita) | **další na řadě** |
| M4 – grafy + historie | čeká |
| M5 – mapy + výstrahy | čeká |
| M6 – porovnání + doladění | čeká |

Repo: https://github.com/prahogen/LAMBDA (privátní, branch `main`)

## Co už funguje

- `GET /api/geocode?q=Brno` → `{results:[...]}`, cache 24 h
- `GET /api/forecast?lat=49.195&lon=16.607` → current + 336 hodin + 14 dní, cache 10 min
- Validace vstupů (400 u nesmyslů), 502 při výpadku API
- Cache: MySQL `api_cache`, při nedostupné DB fallback na `runtime/cache/`
- Statické soubory + pretty URL přes `.htaccess`

## Lokální spuštění (Windows)

PHP 8.3 (winget) s curl/mbstring/openssl/pdo_mysql:

```powershell
cd "C:\Users\lodin\Documents\Default Project\LAMBDA"
& "C:\Users\lodin\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe" -S 127.0.0.1:8000 dev/router.php
```

`config.php` už lokálně existuje (ignorovaný gitem, dummy DB). Otevřít http://127.0.0.1:8000

## Otevřené otázky / blokace

1. **Hostify:** chybí přístupy (FTP/SSH, phpMyAdmin) a údaje do `config.php` → bez toho nejde nasadit P0 bod „běží na produkci“.
2. **MySQL lokálně není** – testuje se se souborovou cache. Před nasazením importovat `sql/schema.sql`.
3. `LAMBDA/` je samostatný git repo uvnitř `Default Project` (Protodex). Doporučeno přidat `/LAMBDA/` do `.gitignore` rodičovského repa, aby se necommitl jako submodul.
4. Diakritika v konzoli PowerShellu se zobrazuje rozbitě („Cesko“) – jde o kódování terminálu, v prohlížeči je UTF-8 správně.

## Zadání M3 (až se bude pokračovat)

Podle `PROMPT.md` sekce 9: napojit API na dashboard – karta aktuálního počasí (teplota, pocitová, vítr, vlhkost, srážky, tlak, východ/západ slunce), hodinový pás 24 h, denní karty 7–14 dní, vyhledávač s našeptávačem (debounce 300 ms), routing `/location?lat&lon&name`, tmavý design a responzivita.

## Pravidla pro další běh

- Jeden milník = jeden subagent, pak kontrola a commit.
- Vždy `php -l` na změněné soubory a reálný test endpointu.
- Necommituj `config.php`, `runtime/cache/*`.
- Termín: 12. 1. 2027. Freeze 11. 1.

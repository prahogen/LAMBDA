# LAMBDA – DNS záznamy a MySQL databáze

Praktický postup pro nasazení na Hostify. Slouží jako podklad pro report
i jako kontrolní seznam při prvním spuštění.

## 1. DNS záznamy

Doména se nastavuje u registrátora (nebo přímo v DNS zóně hostingu).
Cílem je dostat doménu na server Hostify a ověřit ji pro SSL.

| Typ | Název | Hodnota | TTL | Význam |
| --- | --- | --- | --- | --- |
| NS | `@` | nameservery z administrace Hostify | 3600 | předá správu zóny hostingu |
| A | `@` | IP adresa serveru z Hostify | 3600 | doména → server |
| CNAME | `www` | `vase-domena.cz` | 3600 | www verze na stejný server |
| TXT | `@` | ověřovací řetězec pro SSL | 300 | vydání Let's Encrypt certifikátu |
| TXT | `@` | `v=spf1 include:... ~all` | 3600 | SPF pro odchozí e-maily |
| TXT | `_dmarc` | `v=DMARC1; p=none` | 3600 | DMARC politika |
| TXT | `<selector>._domainkey` | DKIM klíč z e-mailové administrace | 3600 | podpis odchozích e-mailů |
| MX | `@` | `10 mail.vase-domena.cz` | 3600 | příjem e-mailů (jen pokud má doména schránky) |

Postup:

1. U registrátora změnit nameservery na hodnoty uvedené v Hostify.
   Pokud nameservery měnit nelze, zapisují se A/CNAME přímo u registrátora.
2. Počkat na propagaci (obvykle minuty, max. 24–48 h) a ověřit:

   ```bash
   nslookup vase-domena.cz
   nslookup www.vase-domena.cz
   nslookup -type=TXT vase-domena.cz
   ```

   nebo online přes whatsmydns.net.
3. V Hostify zapnout SSL (Let's Encrypt) a vynutit HTTPS.
   Aplikace má v `.htaccess` přesměrování i pravidla pro `mod_rewrite`.
4. Zkontrolovat, že doména i `www` otevírají aplikaci bez chyby certifikátu.

Bez správného A záznamu aplikace naběhne, ale SSL se nevydá a prohlížeč
zobrazí varování – proto se DNS řeší jako první krok nasazení.

## 2. MySQL databáze

Hostify poskytuje MySQL 8, připojení přes PDO. Databáze se zakládá
v phpMyAdmin.

1. Vytvořit databázi `lambda` s kolací `utf8mb4_unicode_ci`.
2. Vytvořit uživatele (silné heslo) a přiřadit mu práva jen k této databázi:

   ```sql
   CREATE DATABASE lambda CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'lambda_user'@'localhost' IDENTIFIED BY 'silne-heslo';
   GRANT ALL PRIVILEGES ON lambda.* TO 'lambda_user'@'localhost';
   FLUSH PRIVILEGES;
   ```

3. Importovat `sql/schema.sql` (phpMyAdmin → Import). Skript používá
   `CREATE TABLE IF NOT EXISTS`, takže opakovaný import nic nesmaže.
4. Do `config.php` doplnit údaje z Hostify:

   ```php
   define('DB_HOST', 'mysql.hostify.cz');
   define('DB_NAME', 'lambda');
   define('DB_USER', 'lambda_user');
   define('DB_PASS', 'silne-heslo');
   define('DB_CHARSET', 'utf8mb4');
   ```

   `config.php` je v `.gitignore` – reálné údaje se nikdy necommitují.

### Tabulky

| Tabulka | Účel |
| --- | --- |
| `locations` | unikátní lokality (souřadnice jako unikátní klíč) |
| `favorites` | oblíbené lokality přes anonymní cookie token |
| `forecast_runs` | jedno stažení předpovědi + surová odpověď API |
| `forecast_points` | časové body předpovědi (teplota, srážky, vítr) |
| `observations` | naměřená data pro historii a porovnání |
| `alerts` | výstrahy z externích feedů, deduplikace přes `hash` |
| `api_cache` | serverová cache odpovědí s `expires_at` |

Schéma používá InnoDB, cizí klíče s `ON DELETE CASCADE` a indexy pro
typické dotazy (`location_id, target_time`, `valid_from, valid_to`).

### Ověření po importu

```sql
SHOW TABLES;
SELECT COUNT(*) FROM api_cache;
SELECT name, latitude, longitude FROM locations LIMIT 5;
```

Pokud databáze neodpovídá, aplikace nespadne: přepne se na souborovou
cache v `runtime/cache/` a v dashboardu zobrazí upozornění. Po opravě
připojení stačí smazat `runtime/cache/.db-unavailable`.

### Záloha

V phpMyAdmin → Export → SQL, nebo na příkazové řádce:

```bash
mysqldump -u lambda_user -p lambda > lambda-backup.sql
```

Zálohu nikdy nedávat do veřejného adresáře ani do gitu.

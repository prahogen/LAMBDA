# LAMBDA – plán práce (1. 12. 2026 → 12. 1. 2027)

**Cíl:** funkční webová aplikace LAMBDA (JavaScript, PHP, MySQL) nasazená na Hostify, hotová do 12. 1.
**Realita:** 6 kalendářních týdnů, ale 2 z nich jsou Vánoce a Silvestr → reálně ~5 týdnů práce.
**Kapacita:** ~2 h ve všední den + ~4 h o víkendu ≈ 18 h/týden, celkem ~85 h.
V týdnech 4–5 počítej s polovinou kapacity.

---

## 1. Rozsah a prioritizace

Zadání má 12 oblastí. Ne všechny jsou stejně důležité – když se něco nestíhá, škrtá se odspodu.

### P0 – must have (bez toho projekt není hotový)
| # | Funkce | Poznámka |
|---|--------|----------|
| 1 | Aktuální počasí pro lokalitu | teplota, pocitová teplota, vlhkost, vítr, srážky, tlak |
| 2 | Předpověď | hodinová 48 h + denní 7–14 dní |
| 3 | Vyhledávání lokalit | geocoding, CZ + svět, našeptávač |
| 4 | Responzivní tmavé UI | mobile-first, tmavý režim jako default |
| 5 | Reálná data z API | Open-Meteo (bez API klíče) + serverová cache |
| 6 | Nasažení na Hostify + MySQL | appka běží na produkční URL, DB připojená |

### P1 – důležité (dělat po P0)
| # | Funkce | Poznámka |
|---|--------|----------|
| 7 | Grafy vývoje počasí | Chart.js – teplota, srážky, vítr |
| 8 | Historie | ukládání předpovědí/pozorování do MySQL + graf |
| 9 | Výstrahy | MeteoAlarm / ČHMÚ feed, banner + seznam |
| 10 | Více zdrojů + porovnání | Open-Meteo vs. MET Norway, tabulka rozdílů |

### P2 – nice to have (jen když zbývá čas)
| # | Funkce | Poznámka |
|---|--------|----------|
| 11 | Mapy | Leaflet + RainViewer radar, vrstvy teplot/vítr |
| 12 | Oblíbené lokality, jednotky, export | localStorage + DB |

> **Pravidlo:** P2 se nezačíná dřív, než je P0 nasazené na produkci. Jinak skončíš s rozbitou appkou a 10 rozdělanými funkcemi.

---

## 2. Týdenní plán

| Týden | Data | Cíl týdne | Konkrétní úkoly | Hotovo, když… |
|-------|------|-----------|-----------------|----------------|
| **W1** | út 1. – ne 6. 12. | Postavit kostru a nasadit ji | Výběr a otestování API (Open-Meteo, geocoding), ER diagram, založení DB, PHP skeleton (router, config, PDO), prázdná appka na Hostify | Na produkční URL běží stránka, DB připojení funguje, API vrací data přes PHP proxy |
| **W2** | po 7. – ne 13. 12. | Jádro aplikace | Geocoding + vyhledávač, stránka lokality, aktuální počasí, hodinová předpověď 48 h, denní 7 dní, základní tmavé UI | Zadám „Brno“ → vidím aktuální počasí i předpověď, funguje to na mobilu |
| **W3** | po 14. – ne 20. 12. | Data, grafy, historie | Chart.js grafy, oblíbené lokality, tabulky `forecast_runs`/`forecast_points`, cron/uložení při každém requestu, historie v DB | Grafy se renderují z reálných dat, v DB přibývají záznamy, historie jde zobrazit |
| **W4** | po 21. – ne 27. 12. | Vánoce – ~50 % kapacity | Mapy: Leaflet + RainViewer radar, vrstva srážek; rozpracovat design detaily | Radar na mapě jde zapnout/vypnout a je vidět nad CZ |
| **W5** | po 28. 12. – ne 3. 1. | Silvestr – ~50 % kapacity | Výstrahy (MeteoAlarm feed + banner), druhý zdroj (MET Norway), porovnání předpovědí | Výstraha se zobrazí, porovnání dvou API drží pohromadě |
| **W6** | po 4. – ne 10. 1. | Doladění a testování | Bugfix, responsivita, výkon (cache, lazy load), bezpečnost (PDO, validace, HTTPS), testování na telefonu, README + dokumentace | Projdu celý checklist níže bez chyby |
| **W7** | po 11. – út 12. 1. | Freeze a odevzdání | Už nic nového! Záloha DB i kódu, kontrola produkce, příprava prezentace/obhajoby | Appka běží, záloha existuje, umím ji předvést |

### Doporučený rozpad W1 (prvních 6 dní)
- **út 1. 12.** – projít zadání, vybrat API, založit repo, zapsat si rozhodnutí
- **st 2. 12.** – testovací PHP skripty: Open-Meteo forecast + geocoding, uložit ukázkové JSONy
- **čt 3. 12.** – ER diagram + SQL schema, založit MySQL na Hostify
- **pá 4. 12.** – PHP skeleton: `config`, `db.php`, `api/proxy.php`, router
- **so 5. 12.** – první verze UI (layout, hlavička, search bar, prázdné karty)
- **ne 6. 12.** – deploy na Hostify, ověřit HTTPS, commit + tag `v0.1`

---

## 3. Definition of done (checklist před odevzdáním)

**Funkčnost**
- [ ] Vyhledám lokalitu v CZ i ve světě a dostanu její počasí
- [ ] Aktuální počasí obsahuje teplotu, pocitovou teplotu, vítr, vlhkost, srážky
- [ ] Hodinová předpověď min. 48 h, denní min. 7 dní
- [ ] Grafy zobrazují reálná data (ne natvrdo)
- [ ] Historie: v DB jsou záznamy a jde je zobrazit
- [ ] Výstrahy se zobrazí, když nějaká je (a nezobrazí, když není)
- [ ] Porovnání dvou zdrojů funguje

**Technika**
- [ ] Všechny DB dotazy přes PDO + prepared statements
- [ ] API klíče (pokud nějaké) jen na serveru, nikdy v JS
- [ ] Serverová cache (DB nebo soubor) – neposílat dotaz na API při každém refreshi
- [ ] Ošetřené chyby API (timeout, 429, prázdná odpověď) – appka nespadne
- [ ] Responzivita: 360 px telefon, tablet, desktop
- [ ] Načtení < 3 s na mobilních datech, Lighthouse performance > 80
- [ ] HTTPS, žádné mixed content

**Odevzdání**
- [ ] Běží na produkční URL na Hostify
- [ ] README: instalace, konfigurace, struktura, zdroje dat
- [ ] Záloha DB (`.sql`) + ZIP kódu mimo hosting
- [ ] Umím appku předvést a vysvětlit každou část

---

## 4. Rizika a co dělat

| Riziko | Dopad | Řešení |
|--------|-------|---------|
| Vánoce sežerou víc času, než čekáš | vysoký | W4/W5 jsou záměrně lehké; když se zpozdíš, škrtni mapy (P2) |
| Rozsah 12 funkcí na 6 týdnů | vysoký | striktně P0 → P1 → P2, žádné přeskakování |
| ČHMÚ nemá oficiální API | střední | použij MeteoAlarm Atom feed, při problémech fallback na vlastní banner z Open-Meteo dat |
| Free API limity (429) | střední | cache + vlastní proxy, requesty jen ze serveru |
| Hostify: starší PHP / omezený cron | střední | ověř verzi PHP hned W1, cron nahraď ukládáním při requestu |
| CORS u volání API z frontendu | nízký | všechna volání přes PHP proxy, ne z JS |
| Poslední týden „ještě něco dodělám“ | vysoký | 11. 1. freeze, jen bugfixy |

---

## 5. Jak pracovat s AI (prompt)

1. Otevři `PROMPT.md`, zkopíruj celý obsah jako první zprávu agentovi.
2. Nech ho **nejdřív vypsat plán a strukturu souborů**, schval, pak ať kóduje.
3. Pracuj po milnících (M1–M6 v promptu) – po každém zkontroluj a commitni.
4. Po každém milníku si appku otevři na mobilu, ne jen v prohlížeči na PC.
5. Nikdy nenech agenta „vylepšovat“ víc než jeden milník najednou.

# TASKS

Legendă: [x] făcut · [ ] de făcut · [!] blocat (motivul în paranteză)

## Faza 1 – Audit și salvare WordPress
- [x] Export REST public (pages, media, CPT-uri, taxonomii) → `migration/raw/rest/`
- [x] Sitemap-uri + crawl recursiv toate limbile (713 URL-uri) → `migration/raw/html/`
- [x] Descărcare media la rezoluție originală, fără hotlink (737 fișiere, 398,7 MB) + sha256 + dimensiuni
- [x] Extragere meniu, footer, date firmă, social, logo
- [x] Identificare demo-ul temei vs. conținut real
- [!] Backup cPanel + export SQL + lead-uri existente (lipsă acces)
- [!] Logo vectorial (de la client)

## Faza 2 – Inventar și URL mapping
- [x] Conținut curat per pagină/limbă (`migration/content/`)
- [x] content-inventory.csv, media-inventory.csv (cu utilizare real/demo/nefolosit)
- [x] url-map.csv + redirect-map.csv (324 × 301, 128 × 410, 0 către homepage)
- [x] seo-baseline.csv + broken-links.csv
- [x] MIGRATION_REPORT.md
- [ ] Comparare cu paginile indexate din Search Console (necesită acces GSC)

## Faza 3 – Arhitectură
- [x] Decizii principale (ARCHITECTURE.md v0.1)
- [ ] Model de date complet (ERD): conținut, catalog, traduceri, media, CRM, configurator, SEO, marketing, AI, BI
- [ ] Harta modulelor + roluri/permisiuni
- [ ] Verificare compatibilitate hosting (PHP/extensii)

## Faza 4 – Design system
- [ ] Direcție creativă (2–3 variante) + validare
- [ ] Tokens (culoare, tipografie, spațiere, grilă, mișcare), componente, iconografie

## Fazele 5–17
- [ ] vezi brief §35 — se detaliază la începutul fiecărei faze

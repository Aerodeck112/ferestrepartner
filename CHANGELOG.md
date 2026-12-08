# CHANGELOG

## [Unreleased]

### 2026-12-08 — Fazele 3–8 (prima felie funcțională)
- Added: aplicația `platform/` (Laravel 12, Filament 4, spatie/permission, nestedset, intervention/image).
- Added: model de date pentru limbi, setări, media, pagini, categorii, redirect-uri, portofoliu; seedere (limbi, roluri,
  date firmă, categorii lucrări); comanda `fp:import-legacy`.
- Added: frontend Blade SSR cu design system propriu; portofoliu cu carduri-fereastră și galerie interactivă;
  pagină proiect; 404/410 localizate; sitemap cu hreflang și imagini; robots.
- Added: admin Filament — Lucrări efectuate (upload poze), Categorii lucrări, Redirecționări; culori de brand.
- Added: strat de animații (`resources/js/motion.js`) la cererea clientului.
- Added: teste de funcționalitate (`tests/Feature/PublicSiteTest.php`).
- Added: `migration/tools/07_portfolio.py`, `DESIGN.md`.

### 2026-12-08 — Faza 1 & 2: audit, arhivare și inventar
- Added: scripturi de migrare reproductibile `migration/tools/01–06` (export REST, crawl recursiv, descărcare media
  originale, extragere conținut pe blocuri, inventar + URL map + redirect map, clasificare utilizare media).
- Added: arhiva completă a site-ului public (HTML 650 pagini × 4 limbi, REST JSON, sitemap-uri, 737 fișiere media).
- Added: `MIGRATION_REPORT.md`, `ARCHITECTURE.md` v0.1, `PROJECT_STATE.md`, `TASKS.md`, `TEST_REPORT.md`.

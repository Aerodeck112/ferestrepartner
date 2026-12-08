# TEST_REPORT

Se raportează doar teste executate efectiv. Ce nu a fost testat apare explicit ca „netestat”.

## 2026-12-08 — Verificări migrare (Faza 1–2)

| Verificare | Rezultat | Cum |
|---|---|---|
| Toate URL-urile din sitemap + REST + linkuri interne au fost accesate | ✅ 713/713, 0 erori de rețea | `02_crawl.py`, `crawl-errors.json` gol |
| Fiecare imagine din conținutul real există local | ✅ 452/452 | script de verificare pe `content/*/page.json` vs `media-inventory.csv` |
| Integritate imagini (deschidere Pillow) | ✅ 0 fișiere corupte | `03_download_assets.py` (coloana status) |
| Hash sha256 pentru fiecare fișier | ✅ 737/737 | `media-inventory.csv` |
| Acoperire text extras vs. REST `content.rendered` (RO) | ✅ ≥85% pe toate paginile; restul: etichete de formular | comparație automată pe 72 de pagini |
| Fișiere media lipsă | ⚠ 15 (toate demo ale temei, 404 și pe serverul vechi) | `media-inventory.csv` status `http-404` |

Netestat încă: platforma nouă (nu există încă cod de aplicație).

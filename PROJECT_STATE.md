# PROJECT_STATE — Ferestre Partner 2.0 (Developed by VITIM)

Ultima actualizare: **2026-12-08**

## Unde suntem

| Fază | Stare |
|---|---|
| 1 – Audit și salvare integrală WordPress | ✅ **Complet pentru tot ce e public.** Așteaptă acces cPanel/SQL pentru lead-uri și fișiere nelistate |
| 2 – Inventar conținut și URL mapping | ✅ Complet (content/media inventory, url-map, redirect-map, seo-baseline, broken-links) |
| 3 – Arhitectură software și bază de date | 🟡 Început — `ARCHITECTURE.md` v0.1 (decizii: Laravel 12 + Filament 4 + Blade SSR) |
| 4 – 17 | ⏳ Neîncepute |

## Fapte stabilite (nu se mai re-verifică)

- Site vechi: WordPress 7.1.5 + Elementor + tema Gable (ThemeREX) + plugin multilingv propriu VITIM; limbi RO/EN/FR/HU; DE inexistent.
- 65 de pagini reale per limbă; restul este demo al temei (lorem ipsum), duplicate sau URL-uri vechi.
- Portofoliu real: 1 proiect (Adial) + ~425 de fotografii reale în galerii. 0 recenzii reale. 0 PDF-uri. 0 video reale.
- Sisteme Cortizo (70 Industrial, COR60, 4200) există ca pagini goale, în afara meniului.
- Date firmă: vezi `migration/inventory/site-facts.json`.

## Cum se continuă (sesiune nouă)

1. Citește `PROJECT_STATE.md`, `TASKS.md`, `ARCHITECTURE.md`, `MIGRATION_REPORT.md`.
2. Scripturile de migrare sunt reproductibile: `python3 migration/tools/0{1..6}_*.py` (necesită `requests bs4 lxml pillow`).
3. Următorul pas: finalizarea Fazei 3 (model de date + module) → Faza 4 (design system) → Faza 5 (nucleu Laravel în `platform/`).

## Blocaje / informații necesare de la client

1. Acces cPanel (sau backup integral + export SQL) — pentru lead-uri existente și fișiere din uploads nelistate.
2. Versiunea PHP + extensii ale hostingului țintă; posibilitatea schimbării document root-ului.
3. Logo vectorial (SVG/AI/PDF) + eventual manual de brand.
4. Fotografii reale de proiect cu detalii (localitate, an, sisteme folosite) pentru portofoliu.
5. Documentație tehnică oficială (fișe Salamander, Aluprof, Reynaers, Cortizo) pentru catalog/comparator.
6. Confirmare: se comercializează încă sistemele Cortizo? Drepturi pentru 8 imagini preluate de pe fereastra-adf.ro / west-concept.ro?

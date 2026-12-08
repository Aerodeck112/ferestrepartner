# CHANGELOG

## [Unreleased]

### 2026-12-08 — Configurator tâmplărie (Faza 9, brief §11)
- Added: pagina „Configurator tâmplărie” (RO/EN/HU/FR, `fp:system-pages`), în 4 pași: proiect → elemente → servicii,
  locație, termen, fișiere → rezumat și contact. Mai multe elemente pe cerere (max. 30): tip, material, sistem (doar
  cele cu pagină publicată pe site, cu link spre ea), dimensiuni, bucăți, canate cu schiță tehnică (simboluri DIN; click
  pe canat schimbă deschiderea), culori interior/exterior, geam, accesorii, observații; duplicare, ștergere, editare.
  Fără prețuri. Funcționează și fără JavaScript (un element).
- Added: număr de cerere `FP-AAAA-#####` pentru toate solicitările, afișat vizitatorului și în e-mailuri.
- Added: același proiect trimis de două ori în 30 de minute nu mai creează două solicitări (și pentru Contact/Ofertă).
- Added: CRM — tip „Configurator”, coloană „Nr.”, fișa arată schița și descrierea fiecărui element, tip client, țară, termen.
- Added: link spre configurator în subsol și pe pagina „Solicită ofertă”.
- Added: `ConfiguratorTest` (8) → 46 teste (inclusiv forme corecte de plural: „un element”, „25 de bucăți”).

### 2026-12-08 — Slider pe prima pagină
- Added: hero-ul primei pagini devine slider cu fotografii reale din lucrări (legendă + link spre lucrare); trei
  tranziții inspirate din produse — canat, rulou, glisant; zoom lent, bare de progres, înainte/înapoi, pauză,
  swipe, tastatură; oprire automată la hover/focus, tab ascuns, hero ieșit din ecran și la „mai puțină animație”.
- Added: Admin › Conținut › Prima pagină — alegerea și ordinea fotografiilor (max. 6) și durata (4–15 s). Fără alegere:
  automat din lucrările verificate cu fotografie lată. Biblioteca media arată și blochează ștergerea imaginilor din slider.
- Changed: umbrire mai puternică pe partea cu text a hero-ului (lizibil și pe fotografii luminoase).
- Fixed: pe telefoane mici (≤ 480 px) butonul „Meniu” ieșea din ecran.
- Added: `HomeSliderTest` (3) → 38 teste.

### 2026-12-08 — Consimțământ cookie-uri (GDPR)
- Added: Admin › Setări › Măsurare și marketing: GA4, Google Tag Manager, Meta Pixel (opționale).
- Added: banner de cookie-uri (Necesare / Statistici / Marketing, „Doar necesare” și „Accept toate” egale ca greutate),
  link „Setări cookie-uri” în subsol; Google Consent Mode v2 cu totul refuzat implicit; scripturile terților se
  încarcă doar după acord; retragerea acordului reîncarcă pagina. Fără niciun cod configurat: fără banner, fără terți.
- Changed: CSP deschide doar domeniile instrumentelor configurate.
- Added: `CookieConsentTest` (3) → 35 teste.

### 2026-12-08 — Utilizatori și autentificare în doi pași
- Added: Admin › Setări › Utilizatori; profil personal (nume, e-mail, parolă, 2FA).
- Added: 2FA cu aplicație de autentificare (Google Authenticator etc.) + coduri de rezervă; obligatoriu în producție.
- Added: `fp:create-admin`; conturile inactive nu mai pot intra; se înregistrează ultima autentificare.
- Added: `bacon/bacon-qr-code` (cod QR pentru configurarea 2FA).
- Added: `UserManagementTest` (3) → 32 teste.

### 2026-12-08 — Bibliotecă media
- Added: Admin › Conținut › Bibliotecă media (alt text și legendă pe limbi, drepturi, utilizare, upload, ștergere sigură).
- Changed: pe site nu se mai publică texte alternative generate din nume de fișiere („Untitled design…”, „IMG 001”,
  hash-uri); se folosește textul bun din bibliotecă, altfel titlul lucrării sau `alt=""`. Legenda apare sub imagine.
- Added: `MediaLibraryTest` (4) → 29 teste.

### 2026-12-08 — Editor de pagini și meniu
- Added: Admin › Conținut › Pagini — editor pe blocuri pe limbi, SEO, structură; `App\Services\PageSaver` (căi pe
  limbă, unicitate, cuvinte rezervate, 301 automat la schimbarea adresei și la ștergere, fără lanțuri/bucle).
- Added: Admin › Conținut › Meniu — arborele „Produse și servicii” (nested set), ordine, părinte, vizibilitate.
- Added: bloc video YouTube încărcat doar la click (youtube-nocookie); liste numerotate.
- Changed: titlurile din admin nu mai folosesc Majuscule La Fiecare Cuvânt.
- Added: `PageEditorTest` (6), `MenuEditorTest` (1) → 25 teste.

### 2026-12-08 — Font din familia logo-ului, retenție GDPR
- Changed: tipografia site-ului și a adminului trece de la Archivo la „FP Sans” (Mona Sans, OFL, subset redenumit):
  titluri grele înclinate ca „PARTNER” din logo, date scurte late ca „FERESTRE”.
- Added: `fp:prune-leads` (zilnic 03:15): șterge definitiv spam-ul și coșul după 30 de zile și solicitările închise
  după 24 de luni; perioadele se pot schimba în Admin › Setări. Decizie client.
- Added: test pentru retenție (18 teste).

### 2026-12-08 — Faza 9 (Contact, Solicită ofertă, CRM)
- Added: pagina Contact (date firmă, ani de experiență calculați, formular, hartă Google încărcată doar la click).
- Added: Solicită ofertă în 3 pași (produse, detalii proiect + atașamente, date de contact); produsul se precompletează
  când vizitatorul vine dintr-o pagină de produs (`?produs=`).
- Added: `LeadController` — honeypot, timp minim de completare (token criptat), limită 5 trimiteri / 10 min / IP (hash),
  validare localizată (RO/EN/HU/FR), fișiere în disc privat, UTM + pagină sursă, consimțământ GDPR salvat cu textul exact,
  răspuns JSON + variantă fără JavaScript.
- Added: e-mail către birou (răspunsul merge direct la client) și confirmare către client, în limba lui.
- Added: CRM în admin — Solicitări (filtre, fișă, istoric, status, note/apeluri, WhatsApp, export CSV, spam, ștergere
  definitivă GDPR), widget-uri pe dashboard, pagina Setări firmă.
- Added: `tests/Feature/LeadFormTest.php` (10 teste).
- Changed: logo servit și în WebP; CSP permite iframe-ul Google Maps; titluri legale cu diacritice.
- Fixed: contrastul fundalului hărții pe Contact.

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

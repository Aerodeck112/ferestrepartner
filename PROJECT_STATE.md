# PROJECT_STATE — Ferestre Partner 2.0 (Developed by VITIM)

Ultima actualizare: **2026-12-08**

## Unde suntem

| Fază | Stare |
|---|---|
| 1 – Audit și salvare integrală WordPress | ✅ Complet pentru tot ce e public (lead-urile vechi NU se recuperează — decizie client) |
| 2 – Inventar conținut și URL mapping | ✅ Complet |
| 3 – Arhitectură | 🟡 Decizii + model de date pentru conținut/portofoliu/redirect-uri/CRM implementate; configurator/AI/marketing de modelat |
| 4 – Design system | 🟡 v0.1 implementat (`DESIGN.md`, `platform/resources/css/site.css`) + strat de animații |
| 5 – Nucleu Laravel | 🟡 Funcțional local: multilingv, SEO de bază, media, redirect-uri, securitate (CSP cu nonce) |
| 6 – Import | 🟡 `fp:import-legacy`: 65 pagini × 4 limbi, 452 media, 54 categorii, 21 lucrări, 452 redirect-uri |
| 7 – Admin | 🟡 Filament: Solicitări (CRM), Lucrări efectuate (upload poze), Categorii lucrări, Redirecționări, Setări firmă; roluri + permisiuni |
| 8 – Frontend | 🟡 Acasă, pagini de conținut, Portofoliu „ferestre”, pagină proiect, Contact, Solicită ofertă, 404/410, sitemap, robots |
| 9 – Formulare + CRM + configurator | 🟡 Contact, Solicită ofertă și Configurator tâmplărie (mai multe elemente, schiță DIN, număr de cerere, fără prețuri); CRM în admin cu schițe; retenție GDPR activă. CRM felia 2: pipeline 12 etape, Kanban, sarcini/remindere, alerte, scor, rapoarte, export Excel, reîncercare e-mail. Formularul de ofertă complet după §12. Felia 3: Contacte, Companii, Oportunități B2B, Proiecte, Istoric comunicări, Calendar — modulele CRM din brief §13 sunt acoperite |
| 10 – Multilingv | 🟡 Translation Manager (stări, sincronizare cu româna, adrese traduse cu 301, export/import Excel), Limbi, Dicționar tehnic, Texte interfață, propunere de limbă la prima vizită. Lipsesc: conținutul ES/IT/BG (de tradus), verificarea nativă a EN/FR/HU, traducerea AI (Faza 12) |
| 11 – SEO local / național / GEO | 🟡 Pagina „Zone deservite” cu harta României, pagini locale cu control de calitate (noindex până sunt complete, detecție duplicate), Service/FAQPage/areaServed, llms.txt, bloc FAQ, SEO › Zone deservite / Pagini locale / Servicii locale. Lipsesc: confirmarea acoperirii pe județe, textele paginilor locale (echipa), generarea AI (Faza 12), analiza concurenței (date externe) |
| 11b – SEO Inspector (§18) | 🟡 Analiză zilnică a tuturor paginilor publice, scor intern, probleme + recomandări, link la editor. Toate cele 270 de pagini au scor intern 100; rămân sugestii editoriale (text mai bogat pe 128 de pagini, texte alternative proprii, descrieri scrise de om) |
| 12 – AI și BI | 🟡 Partner AI (asistent pe site, bază de cunoștințe, cerere ofertă, transfer, limite, buget), Prospectare B2B (Google Places, ANAF, CSV, scor, liste, hartă, import CRM, propuneri cu aprobare), tablou de bord BI cu date reale vs estimări; Sugestii AI (traducere, ciorne pentru paginile locale, descrieri Google — aplicate doar de un om). **Nefuncționale până la primirea cheilor** (AI, Google Places) |
| 13 – 17 | ⏳ Neîncepute (marketing, securitate, instalator, update manager…) |

## Decizii client (2026-12-08)

1. Mesajele/lead-urile din formularele vechi **nu se recuperează**.
2. Hostingul are **toate versiunile PHP** → țintă PHP 8.3+.
3. Se folosește **logo-ul actual** (PNG 320 px) până trimite clientul altul (`platform/public/images/logo-ferestre-partner.png`).
4. Portofoliu = tab separat „Lucrări efectuate”, încărcat de client din admin; fiecare lucrare e o **fereastră cu două
   canaturi** (stânga: denumirea, dreapta: categoria); click → galerie interactivă cu toate pozele. Lucrările de pe site-ul
   vechi au fost preluate.
5. **Cortizo se vinde**; firma are **drept de folosire** pentru imaginile terților preluate.
6. Clientul vrea **multe animații** → strat de mișcare implementat (vezi `DESIGN.md` › Mișcare), cu respectarea
   `prefers-reduced-motion` și a țintelor Lighthouse.
7. Lucrările rămân deocamdată cu **titlurile actuale** (provizorii); paginile goale (Cortizo) rămân ciorne până se scrie conținutul.
8. Solicitările merg la **office@ferestrepartner.ro** (e-mailul firmei). Retenție GDPR aprobată: spam/coș 30 de zile,
   solicitări închise 24 de luni.
9. Fontul trebuie să semene cu logo-ul → „FP Sans” (Mona Sans), titluri grele înclinate.

## Fapte stabilite (nu se mai re-verifică)

- Site vechi: WordPress 7.1.5 + Elementor + tema Gable + plugin multilingv VITIM; limbi RO/EN/FR/HU; DE inexistent.
- 65 de pagini reale per limbă; restul e demo al temei, duplicate sau URL-uri vechi.
- Portofoliu real: 4 lucrări cu nume (Adial, Service Centru Adial, Hotel Agora, Smiley Detailing) + 17 galerii fără nume,
  importate cu **titlu provizoriu** („Lucrare rezidențială 1…14”, „Lucrare industrială 1…3”) marcate „de verificat”
  (paginile lor sunt `noindex` până la confirmare). 144 de fotografii, 0 lipsă.
- 0 recenzii reale, 0 PDF-uri, 0 video reale pe site-ul vechi.
- URL-urile păstrează slash-ul final (ca în WordPress) → nicio redirecționare pentru paginile existente.

## Cum se continuă (sesiune nouă)

1. Citește `PROJECT_STATE.md`, `TASKS.md`, `ARCHITECTURE.md`, `DESIGN.md`, `MIGRATION_REPORT.md`.
2. Local: vezi `platform/README.md` (MariaDB `fp_dev`, `php artisan fp:import-legacy --path=../migration`, `npm run build`).
3. Teste: `cd platform && php artisan test` (baza `fp_test`).
4. Gata local: editor pagini + meniu, bibliotecă media, utilizatori + 2FA, cookie consent, slider (refăcut identic cu cel vechi; `fp:import-legacy` îl aduce automat), configurator.
   CRM felia 2 gata (pipeline, Kanban, sarcini, alerte, rapoarte, export).
   Formularul de ofertă după brief §12 gata (4 pași, stadiu, buget opțional, acord marketing separat).
   CRM felia 3 gata (Contacte, Companii, Oportunități B2B, Proiecte, Istoric comunicări, Calendar).
   Faza 10 (multilingv) gata în admin: Conținut › Traduceri, Setări › Limbi, Dicționar tehnic, Texte interfață.
   Faza 11 gata în admin: SEO › Zone deservite, Pagini locale, Servicii locale; public: /zone-deservite/, /llms.txt.
   SEO › SEO Inspector gata (analiză la 04:40 și la cerere). Pe server, o dată: `php artisan fp:hide-empty-pages`
   (sau reimport), apoi `php artisan fp:seo-inspect`.
   Faza 12 felia 1–2 gata: Partner AI (admin › Partner AI), Prospectare B2B (admin › Prospectare B2B), tabloul de bord BI.
   Faza 12 felia 3 gata: Conținut › Sugestii AI (traducere, ciorne pagini locale, descrieri Google, cu aprobare).
   Audit de paritate cu site-ul vechi făcut (MIGRATION_REPORT §9): 0 adrese greșite, 0 imagini pierdute, textul complet.
   Pe server, după actualizare, rulează din nou `php artisan fp:hide-empty-pages` (paginile Cortizo → 302).
   Următorul pas: Faza 13 (Marketing Center și integrări).
   Pe server după actualizare: `migrate --force`, o dată `fp:crm-link`, `db:seed --class=RoleSeeder` (permisiuni noi),
   `db:seed --class=TranslationTermSeeder` și `db:seed --class=GeoSeeder` (doar creează, nu suprascriu nimic),
   apoi `fp:ai-index`.
   Pe server: cronul `schedule:run` la fiecare minut e OBLIGATORIU (alerte, remindere, reîncercarea e-mailurilor, retenție).
   Testarea e-mailului rămâne pentru serverul real.
5. După import rulează și `php artisan fp:system-pages` (creează pagina Configurator dacă lipsește; idempotent —
   `fp:import-legacy` o apelează singur).
6. Date locale de test în `fp_dev`: câteva solicitări de test (Ion Testescu, Maria Test, Test Configurator FP-2026-00003) — nu ajung în producție.

## Blocaje / informații necesare de la client

000. Faza 12: cheia API a furnizorului AI (Anthropic recomandat) și bugetul lunar; cheia Google Places (opțional, pentru
     căutarea automată de firme; se taxează în contul Google Cloud al firmei); paragraful despre asistentul AI în
     politica de confidențialitate (text juridic, nu se inventează); confirmarea bazei legale pentru mesajele
     comerciale B2B înainte de prima propunere trimisă.

00. SEO local: unde lucrează efectiv echipa (acoperire pe județe: zonă principală / deplasări regulate / la cerere);
    coordonatele showroomului (Setări firmă — acum se folosește reședința județului Mureș, aproximativ); județul și
    localitatea pentru lucrările din portofoliu (apar pe paginile locale); textele paginilor locale — scrise de echipă,
    cu informații reale despre zonă. Analiza concurenței locale cere acces la Search Console / date externe.
0. Traduceri: un vorbitor nativ (EN/FR/HU) care să verifice paginile „De revizuit” și termenii din Dicționarul tehnic;
   textele ES/IT/BG (traducător sau, după Faza 12, AI + verificare). Germana nu a existat pe site-ul vechi.

1. Logo vectorial (SVG/AI/PDF) — opțional, se înlocuiește ulterior.
2. Denumirile reale (și ideal localitate/an/sisteme) pentru cele 17 lucrări cu titlu provizoriu — se pot completa direct în admin.
3. Conținut pentru paginile Cortizo (acum ciorne goale, ascunse) — fișe tehnice oficiale.
4. Documentație tehnică oficială Salamander / Aluprof / Reynaers / Cortizo pentru catalog/comparator.
5. Configurator: lista de opțiuni (sisteme, culori, geam, accesorii) e luată din paginile actuale ale site-ului — de confirmat
   de client dacă vrea alte culori/accesorii sau alte limite de dimensiuni (`platform/config/configurator.php`).
5. Acces Google Search Console / Analytics pentru comparația de indexare și pentru Faza 11.
6. Datele SMTP de pe cPanel pentru trimiterea e-mailurilor (destinatarul e confirmat: office@ferestrepartner.ro).

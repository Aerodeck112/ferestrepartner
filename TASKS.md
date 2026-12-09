# TASKS

Legendă: [x] făcut · [ ] de făcut · [!] blocat (motivul în paranteză)

## Faza 1 – Audit și salvare WordPress
- [x] Export REST, crawl recursiv (713 URL-uri), media originale (737 fișiere), meniu/footer/date firmă
- [x] Identificare demo-ul temei vs. conținut real
- [x] ~~Lead-uri existente~~ — anulat: clientul nu le dorește
- [!] Logo vectorial (de la client; se folosește PNG-ul actual)

## Faza 2 – Inventar și URL mapping
- [x] Conținut curat, inventare, url-map, redirect-map (324 × 301, 128 × 410), seo-baseline, broken-links
- [x] Extragere portofoliu din galeriile Elementor (`07_portfolio.py` → 21 lucrări, 144 fotografii)
- [ ] Comparare cu paginile indexate din Search Console (necesită acces GSC)

## Faza 3 – Arhitectură
- [x] Decizii principale (ARCHITECTURE.md)
- [x] Model de date: limbi, setări, media, pagini, categorii (nested set), redirect-uri, portofoliu, roluri/permisiuni
- [x] Model de date CRM: `leads`, `lead_files`, `lead_activities` (soft delete, ștergere definitivă GDPR)
- [ ] Model de date: SEO local, marketing, AI, BI (configuratorul: gata)

## Faza 4 – Design system
- [x] Tokens, tipografie (Archivo variabil + Golos pentru chirilică), grilă, componente de bază
- [x] Cardul-fereastră pentru portofoliu + lightbox accesibil
- [x] Strat de animații (reveal la scroll, cuvinte în titluri, ferestre care „se întredeschid”, header inteligent,
      bară de progres, marquee, lumină pe suprafețele închise, tranziții între pagini) — reduced-motion respectat
- [x] Font din familia logo-ului (Mona Sans → „FP Sans”), la cererea clientului
- [ ] Iconografie proprie (SVG) pentru categorii/beneficii

## Faza 5 – Nucleu
- [x] Laravel 12 + Filament 4, multilingv cu prefix, hreflang, canonical, robots (staging = noindex)
- [x] MediaService (dedup sha256, WebP + AVIF când serverul suportă, srcset)
- [x] Redirect Manager (middleware, contor accesări, 410 localizat) + slash final canonic
- [x] Headere de securitate + CSP cu nonce (global)
- [ ] Generare variante media în coadă (acum sincron la salvare)
- [ ] Page cache HTML + invalidare la publicare

## Faza 6 – Import
- [x] `fp:import-legacy` (pagini, meniu, portofoliu, redirect-uri, media)
- [ ] Publicarea paginilor Cortizo când există conținut

## Faza 7 – Admin
- [x] Lucrări efectuate: upload multiplu cu reordonare (prima = copertă), categorie, texte pe limbi, stare, „de verificat”
- [x] Categorii lucrări, Redirecționări; culori de brand; politici pe permisiuni
- [x] Solicitări (CRM): listă cu filtre, fișă cu istoric, schimbare status, notă/apel/e-mail, WhatsApp, export CSV,
      marcare spam, ștergere definitivă (GDPR), widget-uri pe dashboard
- [x] Setări firmă: date de contact, program pe limbi, rețele sociale, adrese care primesc solicitările
- [x] Pagini: editor de blocuri (titlu, paragraf, listă, imagine din bibliotecă sau upload, link, video YouTube) pe limbi,
      SEO cu numărător, părinte/ordine; adresă schimbată → 301 automat + mutarea subpaginilor; ștergere → 301 la părinte;
      paginile de sistem (acasă, contact, ofertă, portofoliu) protejate
- [x] Meniu „Produse și servicii”: arbore cu mutare sus/jos, schimbare părinte, afișare/ascundere, text scurt pe limbi
- [x] Bibliotecă media: grilă, filtru „fără text alternativ potrivit” (291 de completat), alt + legendă pe limbi,
      proveniență/drepturi, „unde este folosită”, upload multiplu, ștergere doar dacă e nefolosită (cu variante)
- [ ] Completarea textelor alternative (291 imagini) — de către client/echipă, din admin; fără texte inventate
- [x] Utilizatori: roluri (super-admin/admin/editor/vânzări/marketing), activ/inactiv, ultima autentificare, resetare 2FA;
      un admin nu poate modifica un super-admin; ultimul super-admin nu poate fi retrogradat/șters
- [x] 2FA (aplicație TOTP + 8 coduri de rezervă, criptate cu APP_KEY), obligatoriu când `FP_REQUIRE_2FA=true` (implicit)
- [x] `fp:create-admin` pentru primul cont (parola cerută interactiv)

## Faza 8 – Frontend
- [x] Acasă, pagină generică cu subnavigație, Portofoliu, pagină proiect cu galerie, 404, 410, sitemap.xml, robots.txt
- [x] Contact (date firmă, formular, hartă încărcată la click) + Solicită ofertă (3 pași, produs precompletat din
      pagina de produs, atașamente) — anti-spam (honeypot, timp minim, limită pe IP), e-mail către birou și client,
      funcționează și fără JavaScript
- [x] Cookie consent GDPR (Consent Mode v2, banner doar dacă e configurat un instrument, CSP pe instrument)
- [x] Slider pe prima pagină (fotografii reale din portofoliu, tranziții canat/rulou/glisant, Admin › Conținut › Prima pagină)
- [ ] Clientul: alege fotografiile sliderului (acum automat: Hotel Agora, Adial, Service Centru Adial, Smiley Detailing); ideal fotografii ≥ 1920 px, fără logo imprimat

## Faza 9 – Formulare + CRM (prima felie)
- [x] vezi Faza 7/8 de mai sus
- [x] Retenție date: spam + coș 30 zile, închise 24 luni (`fp:prune-leads`, zilnic; configurabil în Setări)
- [x] Configurator tâmplărie (brief §11): mai multe elemente pe cerere (fereastră, ușă balcon, ușă intrare, culisantă,
      pliantă, pivotantă), material, sistem (doar sistemele cu pagină publicată), dimensiuni, canate cu schiță DIN
      (click pe canat schimbă deschiderea), culori interior/exterior, geam, accesorii, servicii, termen, fișiere (max. 10);
      fără prețuri; număr de cerere `FP-AAAA-#####`; dublurile (același proiect în 30 min) nu creează lead nou;
      validare completă pe server; funcționează și fără JavaScript; fișa din CRM are schița fiecărui element
- [ ] Notificări WhatsApp/SMS (opțional), atribuire automată
- [x] CRM avansat (brief §13), felia 2: pipeline în 12 etape (cu motiv la „Pierdut”), Kanban (tragere sau listă de etape),
      prioritate, etichete, scor orientativ explicat, alocare (cu notificare), sarcini și programări cu remindere,
      alerte pentru solicitări necontactate și oferte fără răspuns (panou + e-mail, praguri în Setări),
      rapoarte pe perioadă / județ-țară / produs / sursă / tip client / responsabil, timp de răspuns, conversie,
      valoarea oportunităților; export XLSX + CSV (lista filtrată și raportul)
- [x] E-mailurile solicitărilor: încercare imediată, apoi reîncercare automată din coadă (6 încercări, ~7 ore), rezultat în istoric
- [x] Conversii: `generate_lead` în dataLayer (GTM), eveniment GA4, conversie Google Ads (cod opțional în Setări), Meta „Lead” — doar cu acord
- [x] CRM felia 3 (brief §13): Contacte și Companii ca entități separate, Proiecte, Oportunități B2B, Istoric comunicări, calendar programări
- [ ] Pe server, după actualizare: `php artisan migrate --force`, o dată `php artisan fp:crm-link` și `php artisan db:seed --class=TranslationTermSeeder`
- [x] Formularul de ofertă (brief §12): tip client, țară, stadiul proiectului, termen, buget orientativ opțional, acord separat de marketing
- [ ] De confirmat cu clientul: intervalele de buget (acum în EUR: sub 5.000, 5–15.000, 15–50.000, 50–150.000, peste 150.000) și textul acordului de marketing
- [ ] Testare e-mail pe serverul real (SMTP cPanel)

## Faza 10 – Multilingv și International SEO
- [x] Germana: verificată — nu există pe site-ul vechi (/de/ = 404); limba e pregătită, inactivă
- [x] Stare pe traducere (ciornă / de revizuit / aprobată), ciornele nu apar pe site, în hreflang sau sitemap
- [x] hreflang bidirecțional + x-default doar între versiuni publice; sitemap multilingv cu alternate
- [x] Translation Manager: acoperire pe limbi, traduceri lipsă, „de actualizat” după schimbări în română, aprobare
- [x] Gestionarea slug-urilor: adrese traduse din titlu cu 301 (și pentru subpagini)
- [x] Traduceri în masă: export / import Excel
- [x] Dicționar tehnic (mărci = nu se traduce; termeni de meserie propuși, de verificat)
- [x] Texte interfață editabile în admin (override în baza de date)
- [x] Setări › Limbi: limbă nouă, activare cu verificare, dezactivare
- [x] Propunere discretă de limbă la prima vizită, fără redirecționare (brief §17)
- [ ] Verificare nativă EN/FR/HU (62 de pagini „De revizuit”), apoi „Adrese traduse din titlu” pe fiecare limbă
- [ ] Descrieri Google (meta description) pentru EN/FR/HU — 62 de pagini pe limbă nu au (preluate așa din WordPress)
- [ ] Conținut ES/IT/BG (traducere) → activare din Setări › Limbi
- [ ] Traducerea lucrărilor din portofoliu (acum doar în română; versiunile străine trimit canonical la română)
- [ ] Traducere asistată AI în Translation Manager — Faza 12
- [ ] §17: selector de țară, prefixe telefonice, unități de măsură — de detaliat cu Faza 11 / formulare internaționale

## Faza 11 – SEO local, național și GEO (brief §20–22)
- [x] Model: județe (42, coduri ISO, regiuni), localități (14 din Mureș, brief §20), servicii (13, brief §20), pagini locale pe limbi
- [x] Pagina „Zone deservite” cu harta interactivă a României și acoperirea pe județe
- [x] Pagini locale județ / localitate / serviciu, cu FAQ, deplasare, distanță, lucrări din zonă, ofertă precompletată
- [x] Control de calitate: noindex + scoatere din sitemap până la conținut suficient; detecția paginilor copiate
- [x] Schema `Service` + `areaServed`, `FAQPage`, `Organization.areaServed` doar pentru acoperire confirmată
- [x] Admin: SEO › Zone deservite (acoperire, localități, cerere din CRM), Pagini locale, Servicii locale
- [x] GEO/AEO: bloc „Întrebări frecvente” în pagini, /llms.txt
- [ ] Confirmarea acoperirii pe județe și a coordonatelor showroomului (client)
- [ ] Județ / localitate pe lucrările din portofoliu (client, din admin)
- [ ] Textele paginilor locale (echipa) — începând cu Târgu Mureș, Reghin, Sighișoara
- [ ] Traducerea adreselor serviciilor locale în EN/FR/HU (SEO › Servicii locale) când se scriu paginile locale în acele limbi
- [ ] Generare asistată AI a paginilor locale cu aprobare editorială — Faza 12
- [ ] Analiza concurenței locale, Google Business Profile, recenzii reale — necesită acces/date externe
- [ ] SEO Inspector (§18: titluri, descrieri, imagini fără alt, linkuri rupte) — de propus ca felie următoare

## SEO Inspector (brief §18)
- [x] Analiza paginilor randate: titlu, descriere, H1, ierarhie, alt text, dimensiuni imagini, Open Graph, JSON-LD, noindex
- [x] Linkuri defecte interne + externe (cache 7 zile), linkuri prin redirecționare, pagini fără linkuri interne
- [x] Canonical, hreflang (referință proprie, x-default, reciprocitate), titluri / descrieri / conținut duplicat
- [x] Scor intern + recomandări + „Corectează în editor”; analiză zilnică și la cerere
- [x] Scor intern 100 pe toate cele 270 de pagini (corecturi în șabloane, fără conținut inventat)
- [ ] Texte alternative proprii pentru imaginile semnalate în Biblioteca media (acum: titlul paginii ca rezervă) — echipa
- [ ] Descrieri Google scrise de om pentru cele 49 de pagini cu descriere generată din text — echipa (sau AI în Faza 12, cu aprobare)
- [ ] Text mai bogat pe cele 128 de pagini scurte (sugestie editorială) — echipa / Faza 12
- [ ] Conținut pentru Cortizo 4200 (acum ciornă cu 302) — client
- [ ] Lighthouse SEO 100 pe tipurile principale de pagini — de măsurat pe staging

## Faza 12 – AI și Business Intelligence (brief §14, §15, §31)
- [x] Furnizori AI (Anthropic / OpenAI / Gemini), chei criptate, limite, buget lunar, cost estimat pe cerere
- [x] Partner AI pe site: bază de cunoștințe din conținut aprobat, cerere de ofertă, transfer la consultant, protecții
- [x] Admin Partner AI: setări și consum, conversații, cunoștințe aprobate; retenție conversații
- [x] Prospectare B2B: Google Places (cu respectarea condițiilor de stocare), manual, CSV, deduplicare, scor + motive
- [x] Verificare ANAF și site, confirmare date, istoric verificări, liste, hartă, export, import în CRM, follow-up
- [x] Propuneri de colaborare asistate, cu aprobarea administratorului; trimitere doar manuală
- [x] Tablou de bord BI (§31) cu filtru de perioadă, export, date reale separate de estimări
- [x] Felia 3: traducere asistată AI în Translation Manager (cu revizuire), ciorne AI pentru paginile locale și
      descrieri Google propuse de AI — toate prin „Sugestii AI”, aplicate doar de un om
- [ ] Cheie API AI + pornirea asistentului — client (până atunci asistentul nu apare pe site)
- [ ] Cheie Google Places (Google Cloud al firmei, cu buget) — client, dacă vrea căutarea automată
- [ ] Paragraf despre asistentul AI în politica de confidențialitate — client / consultant juridic
- [ ] Verificarea bazei legale pentru mesajele comerciale B2B (GDPR, Legea 506/2004) — client / consultant juridic
- [ ] Rulare reală cu cheile (calitatea răspunsurilor, costuri) — pe staging, după primirea cheilor

## Fazele 13–17
- [ ] vezi brief §35 — se detaliază la începutul fiecărei faze

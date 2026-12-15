# TEST_REPORT

Se raportează doar teste executate efectiv. Ce nu a fost testat apare explicit ca „netestat”.

## 2026-12-15 — Prospectare automată, Carieră, showroom, popup, cron și SMTP
- `tests/Feature/ProspectOutreachTest.php` (6 teste): găsirea adresei pe site-ul firmei (inclusiv adrese ascunse și
  refuzul adreselor personale), e-mailul cu sugestii (județul Alba, 2 propuneri, rotația județelor), aprobarea dintr-un
  link semnat (403 fără semnătură, trimitere o singură dată), refuzul textelor cu [paranteze], dezabonarea și paginile
  din panou. Apelurile către Google și către site-urile firmelor sunt simulate (`Http::fake`).
- `tests/Feature/CanonicalHostTest.php` (3 teste): .eu și www trimit 301 spre ferestrepartner.ro, iar linkurile din
  pagini nu mai conțin alt domeniu.
- `tests/Feature/CareersTest.php` (4 teste): pagina, JobPosting fără salariu, aplicarea cu CV, e-mailul către birou,
  validările, honeypot-ul, CV-ul accesibil doar echipei CRM și ștergerea după 12 luni.
- `tests/Feature/ShowroomPromoTest.php` (3 teste): pozele showroom pe prima pagină și pe Contact, cu galeria; popup-ul
  apare pe pagini obișnuite, nu apare pe Contact, pe pagina jaluzelelor sau când e oprit; editarea din panou.
- `tests/Feature/ServerSettingsTest.php` (2 teste): comanda de cron și starea ei, accesul doar pentru administratori,
  salvarea SMTP cu parola criptată în baza de date, folosirea serverului salvat, păstrarea parolei când câmpul e gol.
- În browser (Chromium, 1440 px și 390 px): e-mailul cu sugestii și pagina de aprobare, secțiunea showroom, galeria
  mărită, pagina Contact, pagina Carieră, popup-ul (apare după 4 s, se închide cu Escape, nu mai apare la reîncărcare),
  plus paginile din panou Popup site și Cron și e-mail. Fără erori JavaScript.
- Suita completă: **168 de teste trecute**.
- Netestat: trimiterea reală prin SMTP-ul firmei (din container nu există acces la serverul de e-mail). Netestat nici
  căutarea reală în Google Places, pentru că nu am cheia. Butonul „Actualizează baza de date” a fost testat local, nu pe
  hostingul clientului.

## 2026-12-15 — Antet, gama de produse, aranjarea paginilor
- Lighthouse 12 (profil mobil), pe serverul de dezvoltare, cu indexarea pornită ca în producție (`APP_NOINDEX=false`):
  pe prima pagină, Ferestre, Despre noi, Uși rezidențiale, Contact, Portofoliu și Zone deservite, **SEO 100**,
  **Accesibilitate 100** și **Bune practici 100**. Performanța a fost 82–95. Serverul de dezvoltare
  (`php artisan serve`) nu comprimă fișierele, deci cifra de performanță nu e cea din producție.
- Capturi complete ale tuturor celor 63 de pagini în română, la 1440 px, verificate vizual după reorganizare. Antetul și
  meniul au fost verificate și la 1100 px și 390 px, deschise și închise.
- `tests/Unit/BlockLayoutTest.php` (7 teste): carduri, galerie de uși, rânduri alternante, avantaje cu pictogramă,
  legende, niciun bloc pierdut.
- Suita completă: **152 de teste trecute**.
- Netestat: Lighthouse pe serverul de producție.

## 2026-12-15 — Hosting fără extensia PHP zip
- Pe Apache, cu `zip` dezactivat pentru PHP 8.3: installer-ul arată „Extensia zip lipsește” ca avertisment, iar
  formularul rămâne activ. O instalare completă din browser a reușit (15 s: import, admin, e-mail de test, ștergerea
  installer-ului); prima pagină, Contact și login-ul din panou răspund 200.
- `tests/Feature/ExportWithoutZipTest.php` (3 teste): exportul cererilor și al prospecților iese CSV, cu BOM și
  conținutul corect, și apare notificarea. Rapoartele cu mai multe foi refuză cu mesaj și funcționează când extensia există.
- Suita completă: **144 de teste trecute**.
- Netestat: butoanele de export apăsate în panou pe serverul fără `zip`. Comportamentul e acoperit doar de testele de mai sus.

## 2026-12-15 — Installer din browser, instalare în public_html
Ce a fost rulat efectiv, pe Apache 2.4 + PHP 8.3 + MariaDB 10.11, cu `DocumentRoot` = un `public_html` gol în care s-a
dezarhivat `ferestrepartner-instalare.zip`, fără nicio comandă din Terminal:
- Prima pagină trimite la `install.php`. Verificarea serverului arată totul cu ✓ (plus avertismentul „nu e https”, corect
  pentru proba pe HTTP).
- O parolă greșită a bazei e refuzată cu un mesaj clar. Instalarea propriu-zisă a durat 14 s: 59 de tabele, 66 de
  pagini, 758 de pasaje pentru asistent. `.env` are parola bazei cu `$`, `#` și spațiu, iar aplicația o citește corect.
- E-mailul de test a fost trimis printr-un server SMTP local de probă, cu autentificare (AUTH LOGIN).
- După instalare: `install.php` s-a șters singur și răspunde 404; `storage/app/installed.lock` există.
- Securitate: `.env`, `.env.example`, `composer.json`, `artisan`, `vendor/`, `app/`, `storage/logs/`, `bootstrap/cache/`
  și baza de import dau 404 sau 403, fără conținut. `/public/...` face 301 la adresa fără `/public`.
- Site: 70 de linkuri de pe prima pagină dau 200; redirecționările vechi merg; `www` face 301 la adresa fără `www`;
  `robots.txt` și sitemap sunt corecte. O adresă fără „/” final primește o singură redirecționare (înainte de
  reparație erau două, prin `/public/`).
- Auditul de paritate pe această instalare: 713 adrese, 0 probleme de status; 357 din 44.847 de cuvinte diferă
  (aceleași diferențe ca la auditul acceptat); 0 din 2.080 de imagini pierdute.
- Panou: autentificare în doi pași (configurare, coduri de recuperare, cod la a doua intrare); toate cele 46 de ecrane
  răspund 200.
- Formulare: cererile de contact și de ofertă apar în panou. `schedule:run` a trimis prin SMTP notificările către cele
  două adrese din installer și confirmările către clienți.
- O bază care nu e goală e refuzată. Cu „șterge tabelele” bifat, reinstalarea merge. Cu „e-mail mai târziu” apare
  avertismentul că nu pleacă e-mailuri.
- Varianta cu subdomeniu (`DocumentRoot` = `public/`) merge în continuare, fără buclă de redirecționare.
- `tests/Unit/InstallerHelpersTest.php` (4 teste: `.env` citit înapoi exact de phpdotenv, împărțirea dump-ului SQL,
  regula de parolă). Suita completă: **141 de teste trecute (1341 aserțiuni)**.

Netestat: serverul SMTP real al hostingului, HTTPS real, MySQL 8 (proba a fost pe MariaDB), limitele unui hosting
partajat real.

## 2026-12-14 — Instalare de probă pe Apache, din pachetul de livrare
Pachetul livrat a fost instalat pe un Apache 2.4 + PHP 8.3 + MariaDB local, cu `.env` de producție (`APP_ENV=production`,
`APP_DEBUG=false`, 2FA obligatoriu). Baza de date a fost importată din `ferestrepartner-baza-de-date.sql.gz`, exact cum
o va face administratorul. Ce a fost rulat efectiv:
- Comenzile din `INSTALARE.md`: `fp:ai-index` (758 pasaje), `fp:seo-inspect` (273 de pagini, scor 100, 0 probleme
  critice), cache-urile, `fp:create-admin`.
- Auditul de paritate cu site-ul vechi, pe instalarea Apache: 713 adrese, 0 probleme de status. 260 de pagini, 357 din
  44.847 de cuvinte diferă (aceleași diferențe acceptate la auditul din 2026-12-09). 0 din 2.080 de imagini pierdute.
- Primul login în admin cu activarea 2FA (cod TOTP, coduri de recuperare), apoi un al doilea login care cere codul.
- Toate cele 46 de ecrane din admin (GET) răspund 200. Singurul mesaj în consolă e avertismentul COOP, care apare
  doar pentru că proba rulează pe HTTP simplu.
- Formularele de contact și de ofertă trimise din browser: s-au creat lead-urile 1 și 2. Ambele e-mailuri
  (notificarea internă și confirmarea pentru client) se generează corect (mailer `log`).
- `schedule:run` pornește coada. `schedule:list` arată 8 sarcini.
- Redirecționări vechi (301 și 410), pagina 404, sitemap-ul, `noindex` pe staging, `robots.txt` pe staging și în
  producție, fontul servit ca `font/woff2`, capturi ale primei pagini (desktop RO, telefon EN).
- Redirecționarea canonică pe Apache: `www` → adresa fără `www`, cu calea, slash-ul final și parametrii păstrați.
  POST nu este redirecționat.
- Suita completă: **137 teste trecute (1325 aserțiuni)**.

Probleme găsite și reparate: `public/robots.txt` static ascundea regulile aplicației; lipsea redirecționarea
`www`/`http` → `https://ferestrepartner.ro` (vezi CHANGELOG).

Netestat: trimiterea reală prin SMTP, hostingul real (HTTPS, versiunea PHP a gazdei), cheile API (AI, Google Places,
GA4), care trebuie completate de administrator.

## 2026-12-14 — Sliderul principal refăcut după cel vechi
Ce a fost rulat efectiv:
- Măsurarea sliderului live (https://ferestrepartner.ro/) cu Playwright la 1920×1080, 1440×900 și 390×844: cadre la
  fiecare ~0,5 s timp de ~20 s, plus poziția, fontul și culoarea fiecărui element. Configurația lui (grile, timpi,
  culori, linkuri) a fost citită din pagina arhivată.
- Sliderul nou, înregistrat la fel (40 de cadre la 1920×1080, plus 1440×900 și 390×844) și comparat vizual cadru cu
  cadru. Aspectul și ordinea animațiilor coincid. Nu apare nicio eroare în consolă.
- `/en/`: titlurile traduse, butonul „Products & Services” duce la `/en/produse-si-servicii/`.
- Admin › Prima pagină, deschisă în browser: cele 2 slide-uri importate apar cu fotografie, titlu, buton și pagină.
- `tests/Feature/HomeSliderTest.php`: 6 teste trec. Trei sunt noi: randarea completă (titlu pe rânduri, buton, bară,
  01/02, rețele sociale, „Glisează în jos”, un singur h1, revenire la română și numele paginii traduse), importul din
  arhivă (o singură dată, fără să suprascrie alegerea clientului) și salvarea din admin.
- Suita completă: **135 teste trecute (1311 aserțiuni)**.

Diferențe față de vechiul slider:
- Antetul site-ului nou rămâne deasupra sliderului (pe cel vechi, meniul stătea peste fotografie).
- Rândul de jos (rețele sociale, „Glisează în jos”) apare animat o singură dată, la încărcare, nu la fiecare slide.
- Ieșirea titlului este un fade de 300 ms, fără „ștergerea” albă a pluginului. Oricum e acoperită de fotografia nouă.
- Ă/Ș/Ț apar cu diacritice; pe site-ul vechi, „DESCOPERA” apărea fără căciulă.

## 2026-12-09 — Corecție „Marchează trimisă” (propuneri de colaborare)

Mediu: local, PHP 8.3, MariaDB 10.11, Chromium (Playwright) pe o copie a datelor `fp_dev`, cu Google Places și
furnizorul AI înlocuite de un server local de simulare (firme fictive); baza a fost restaurată după înregistrare.

| Verificare | Rezultat | Cum |
|---|---|---|
| Fără corecție: ora locală curentă e refuzată | ❌ reprodus (test eșuat, apoi în browser) | `test_proposals_are_drafted_…` pe codul vechi |
| Cu corecție: ora locală acceptată, ora +20 min refuzată, `sent_at` salvat corect | ✅ | același test |
| Fluxul complet în browser: căutare → fișă → propunere AI → aprobare → marcată trimisă | ✅ (date simulate) | înregistrare Playwright |
| Toată suita automată (132 teste, 1278 aserțiuni) | ✅ 132/132 | `php artisan test` |
| Căutare Google Places și AI cu chei reale | netestat (lipsesc cheile) | — |

## 2026-12-09 — Audit de paritate cu site-ul vechi

Mediu: local, PHP 8.3, MariaDB 10.11, `php artisan serve` pe datele importate (`fp_dev`), Chromium (Playwright).

| Verificare | Rezultat | Cum |
|---|---|---|
| Toată suita automată (132 teste, 1269 aserțiuni) | ✅ 132/132 | `php artisan test` |
| Pagina principală: prezentările vechi, linkul vechi rezolvat prin redirecționare, introducerea clientului la gamă | ✅ | `MigrationParityTest` |
| Submeniul are link către pagina-hub „Produse și servicii” | ✅ | idem |
| Pagini goale importate ca ciorne → 302 către pagina publicată de deasupra; pagina cu text neatinsă; a doua rulare nu schimbă nimic | ✅ | idem |
| 713 adrese vechi, text pe 260 pagini, 2.080 imagini | ✅ 0 abateri de status, 0 imagini pierdute, 357 cuvinte diferit formulate (explicate în MIGRATION_REPORT §9) | `migration/tools/08_parity_audit.py` |
| Meniu vechi (60 intrări × 4 limbi), footer, titluri/descrieri, portofoliu, video | ✅ | scripturi locale de comparație |
| Browser: secțiunea de produse pe prima pagină (ro/en/fr/hu), submeniul pe desktop și telefon, meniul pe telefon la înălțime completă | ✅ 0 erori consolă | Playwright 1440×900 și 390×844 |
| Aceleași verificări pe serverul real | netestat — se repetă pe staging după `fp:hide-empty-pages` | — |

## 2026-12-09 — Faza 12, felia 3: conținut asistat AI

Mediu: local, PHP 8.3, MariaDB 10.11, `php artisan serve`, Chromium (Playwright). Furnizorul AI e simulat
(`Http::fake` în teste; în browser, un server local care imită API-ul Claude). Niciun apel real cu chei.

| Verificare | Rezultat | Cum |
|---|---|---|
| Toată suita automată (129 teste, 1248 aserțiuni) | ✅ 129/129 | `php artisan test` |
| Fără furnizor: butoanele AI lipsesc, o cerere rămasă în coadă se încheie cu „nu este configurat”, niciun apel extern | ✅ | `AiContentTest` |
| Traducere: dicționarul în prompt (obligatoriu / preferat), valoare inventată „10-year” blocată chiar cu bifa, „Generează din nou”, termen aprobat nefolosit semnalat, aplicare ca ciornă, imaginile și legăturile păstrate | ✅ | idem |
| Răspuns parțial nu creează pagină nouă; textul românesc schimbat după generare → aplicare refuzată; răspuns întrerupt / fără JSON → eșec explicat | ✅ | idem |
| Descriere Google pentru o traducere depășită: rămâne „de actualizat” după aplicare; valoare inventată semnalată | ✅ | idem |
| Ciornă pagină locală: lucrarea reală din zonă și datele zonei în cerere; „900 lei” / „3 zile” semnalate și blocate; editorul alege părțile; starea și regulile de indexare neschimbate | ✅ | idem |
| Permisiuni: vânzări fără acces, marketing vede descrierile dar nu traducerile | ✅ | idem |
| Browser: meniul „Asistent AI” în pagină, cerere → coadă → sugestie, tabel de comparație, aplicare traducere, ciornă locală cu prețul blocat la aplicare | ✅ 0 erori consolă | Playwright + server AI simulat; datele de test șterse după |
| Calitatea traducerilor și a ciornelor cu un model real, costuri | netestat — nu există cheie; se verifică pe staging | — |

## 2026-12-08 — Faza 12: Partner AI, Prospectare B2B, tablou de bord BI

Mediu: local, PHP 8.3, MariaDB 10.11, `php artisan serve`, Chromium (Playwright). Furnizorii externi (Anthropic,
OpenAI, Gemini, Google Places, ANAF) sunt simulați în teste cu `Http::fake`; niciun apel real cu chei.

| Verificare | Rezultat | Cum |
|---|---|---|
| Toată suita automată (122 teste, 1112 aserțiuni) | ✅ 122/122 | `php artisan test` |
| Partner AI: chei criptate, widget doar când e configurat, cererea către Anthropic (prompt în cache, surse, cost $0,008) | ✅ | `PartnerAiTest` |
| Cifre inventate înlocuite; cerere de ofertă și transfer → solicitare în CRM; limite, buget, erori; manipulare semnalată; OpenAI și Gemini; baza de cunoștințe doar din conținut publicat/aprobat; retenție; admin + permisiuni | ✅ | idem (11 teste) |
| Browser: conversație completă cu server Claude simulat, formular de ofertă, solicitare creată, reîncărcare, Esc, mobil | ✅ 0 erori consolă | Playwright + server local simulat |
| Google Places: forma cererii (cheie în antet, field mask fără coordonate, text, rază 20 km din Târgu Mureș), firmă nouă / din CRM / închisă, scor și motive, a doua căutare fără duplicate, firmă respinsă exclusă | ✅ | `PartnerBusinessIntelligenceTest` |
| Eroare Google fără cheia în jurnal; fără cheie butonul de căutare nu apare | ✅ | idem |
| Adăugare manuală: e-mail personal refuzat, duplicat refuzat; import CSV: sursă, duplicate CRM, e-mailuri personale eliminate, listă | ✅ | idem |
| ANAF (răspuns simulat după forma reală v9, verificată cu un apel public), verificarea site-ului, adrese private / porturi refuzate | ✅ | idem |
| Import în CRM: confirmare obligatorie pentru datele Google, companie + oportunitate + follow-up, a doua firmă cu același domeniu legată | ✅ | idem |
| Propuneri: șablon fără AI, ciornă AI cu 2 semnalări, vânzări nu pot aproba, notificare administrator, bifa obligatorie, editare după aprobare → ciornă, „Marchează trimisă” → comunicare | ✅ | idem |
| Ștergerea datelor Google expirate (confirmate păstrate, respinse → doar place ID), export fără date Google neconfirmate, harta pe coordonatele noastre | ✅ | idem |
| Tablou BI: cifre pe perioadă (3 solicitări, 1 nouă, 2 calificate, 2 oferte, 1 câștigată, 1 pierdută), estimări marcate, integrări/backup reale, export, secțiuni după permisiuni | ✅ | idem |
| Browser: tablou, firme potențiale, fișa firmei, hartă (OpenStreetMap), propunere, import în CRM și ciornă din șablon cap-coadă | ✅ 0 erori consolă | Playwright; datele de test șterse după |
| Apeluri reale către furnizorii AI și Google Places | netestat — nu există chei; se testează pe staging după primirea lor | — |
| Trimiterea e-mailurilor | netestat aici; serverul real | — |

## 2026-12-08 — Verificări migrare (Faza 1–2)

| Verificare | Rezultat | Cum |
|---|---|---|
| Toate URL-urile din sitemap + REST + linkuri interne au fost accesate | ✅ 713/713, 0 erori de rețea | `02_crawl.py`, `crawl-errors.json` gol |
| Fiecare imagine din conținutul real există local | ✅ 452/452 | script de verificare pe `content/*/page.json` vs `media-inventory.csv` |
| Integritate imagini (deschidere Pillow) | ✅ 0 fișiere corupte | `03_download_assets.py` (coloana status) |
| Hash sha256 pentru fiecare fișier | ✅ 737/737 | `media-inventory.csv` |
| Acoperire text extras vs. REST `content.rendered` (RO) | ✅ ≥85% pe toate paginile; restul: etichete de formular | comparație automată pe 72 de pagini |
| Fișiere media lipsă | ⚠ 15 (toate demo ale temei, 404 și pe serverul vechi) | `media-inventory.csv` status `http-404` |

## 2026-12-08 — Platforma (felia 1: conținut + portofoliu + admin)

Mediu: local, PHP 8.3, MariaDB 10.11, `php artisan serve` (server de dezvoltare: fără compresie, fără cache HTTP).

| Verificare | Rezultat | Cum |
|---|---|---|
| Teste automate (7 teste, 38 aserțiuni): acasă + headere securitate + noindex staging, portofoliu + pagină proiect, slash final canonic, 301 individual + 410 + contor, ciorne/limbi inactive = 404, robots + sitemap, admin cere login | ✅ 7/7 | `php artisan test` |
| Rute publice RO/EN, contact, ofertă, robots, sitemap, 404 | ✅ 200 / 404 corect | curl |
| Erori în consolă (acasă, portofoliu, galerie, proiect, pagină, mobil) | ✅ 0 | Playwright |
| Galerie: deschidere, navigare, miniaturi | ✅ | Playwright + captură |
| Admin: login, listă lucrări, creare lucrare cu upload foto + categorie, editare, categorii, redirecționări | ✅ (lucrarea de test a fost ștearsă) | Playwright |
| Lighthouse mobil — Acasă | Perf 95 · A11y 96 · BP 100 · SEO 69* | Lighthouse 12 |
| Lighthouse mobil — Portofoliu (după corecturi) | Perf 82** · A11y 100 · BP 100 · SEO 69* | Lighthouse 12 |

\* SEO 69 = efectul intenționat `noindex` de pe staging (`APP_NOINDEX=1`); restul auditurilor SEO trec.
\** Pierderile rămase: lipsa compresiei și a cache-ului pe serverul de dezvoltare (regulile Apache sunt în
`public/.htaccess`). De re-măsurat pe staging-ul cPanel.

Netestat încă: instalare pe cPanel/Apache real, AVIF (GD-ul local nu are AVIF), cititoare de ecran reale, Safari/iOS real.

## 2026-12-08 — Faza 9 (Contact, Solicită ofertă, CRM)

Mediu: același (local, `php artisan serve`).

| Verificare | Rezultat | Cum |
|---|---|---|
| Teste automate: 17 teste, 103 aserțiuni (cele 7 de mai sus + 10 pentru formulare: afișare, trimitere JSON, atașamente, validare localizată, fișiere periculoase respinse, honeypot/timp/limită IP, fallback fără JS, acces la fișiere pe rol, ștergere GDPR, istoric status) | ✅ 17/17 | `php artisan test` |
| Formular contact + ofertă în browser (pași, validare, upload, mesaj de succes), 0 erori în consolă | ✅ | Playwright |
| Admin: listă solicitări, fișă, schimbare status, notă, setări firmă | ✅ | Playwright |
| Lighthouse mobil — Contact | Perf 96 · A11y 100 · BP 100 · SEO 69* | Lighthouse 12 |
| Lighthouse mobil — Solicită ofertă | Perf 96 · A11y 100 · BP 100 · SEO 69* | Lighthouse 12 |

Netestat: livrarea reală a e-mailurilor (local `MAIL_MAILER=log`), SMTP pe cPanel.

## 2026-12-08 — Font nou + retenție

| Verificare | Rezultat | Cum |
|---|---|---|
| Teste automate: 18 teste, 105 aserțiuni (nou: retenția șterge doar spam/coș > 30 zile și închise > 24 luni) | ✅ 18/18 | `php artisan test` |
| Font încărcat (drept + italic), 0 erori în consolă pe acasă, portofoliu, pagină, ofertă, admin | ✅ | Playwright |
| Lighthouse mobil — Acasă / Contact | Perf 94 / 97 · A11y 100 · BP 100 · SEO 69* | Lighthouse 12; LCP = imaginea hero, nu fontul |

## 2026-12-08 — Editor de pagini și meniu

| Verificare | Rezultat | Cum |
|---|---|---|
| Teste automate: 25 teste, 145 aserțiuni (nou: cale din părinte, blocuri, 301 la schimbare + subpagini, fără buclă la revenire, ciorne fără 301, unicitate + cuvinte rezervate, interdicție ciclu, ștergere → 301 la părinte, pagini de sistem protejate, permisiuni; meniu: creare, ordine, mutare, etichetă scurtă, ascundere) | ✅ 25/25 | `php artisan test` |
| Admin: listă pagini, editare pagină cu 244 de blocuri (4 limbi, ~3 s), salvare fără modificări = conținut identic (în afara câmpurilor goale eliminate) | ✅ | Playwright |
| Admin: meniu, mutare sus/jos, editare element | ✅ (ordinea originală restaurată) | Playwright |

## 2026-12-08 — Bibliotecă media

| Verificare | Rezultat | Cum |
|---|---|---|
| Teste automate: 29 teste, 177 aserțiuni (nou: detecția textelor alternative slabe, fallback pe limbă, blocurile folosesc textul din bibliotecă, „unde e folosită”, ștergerea fișierelor + variantelor, permisiuni) | ✅ 29/29 | `php artisan test` |
| Admin: grilă, editare imagine, previzualizare, utilizare | ✅ 0 erori consolă | Playwright |

## 2026-12-08 — Utilizatori și 2FA

| Verificare | Rezultat | Cum |
|---|---|---|
| Teste automate: 32 teste, 200 aserțiuni (nou: 2FA obligatoriu → pagina de configurare, secret criptat în DB, cont inactiv refuzat, ultima autentificare, reguli de rol, ultimul super-admin protejat) | ✅ 32/32 | `php artisan test` |
| Flux real 2FA în browser: configurare cu QR + cod, coduri de rezervă, deconectare, autentificare cu cod TOTP → panou | ✅ (cont temporar, șters după test) | Playwright + TOTP calculat independent |

## 2026-12-08 — Consimțământ cookie-uri

| Verificare | Rezultat | Cum |
|---|---|---|
| Teste automate: 35 teste, 221 aserțiuni (nou: fără instrumente → fără banner și fără domenii terțe în CSP; cu GA4 → banner, Consent Mode refuzat implicit, niciun script Google în HTML; Meta deschide doar domeniile Meta) | ✅ 35/35 | `php artisan test` |
| Browser, cu un cod GA4 de test: 0 cereri externe înainte de alegere și după „Doar necesare”; alegerea se păstrează la reîncărcare; linkul din subsol redeschide bannerul; după „Accept toate” se încarcă doar `gtag/js` și se trimite `consent update`; 0 erori CSP/consolă | ✅ | Playwright (codul de test a fost șters) |

## 2026-12-08 — Slider pe prima pagină

| Verificare | Rezultat | Cum |
|---|---|---|
| Teste automate: 38 teste, 238 aserțiuni (nou: selecția automată exclude lucrările nevericate și fotografiile înalte; ordinea aleasă, legendă + link, durata; doar prima fotografie se încarcă cu pagina; imaginea din slider apare la „unde e folosită”; permisiuni admin) | ✅ 38/38 | `php artisan test` |
| Browser: la încărcare se descarcă o singură fotografie de hero; cele 3 tranziții capturate la jumătate; derulare automată după interval; pauză (eticheta butonului se schimbă); swipe pe telefon; 0 erori | ✅ | Playwright 1440 px și 390/360 px |
| Admin: alegerea lucrării completează fotografia ei principală, salvare, site-ul afișează ordinea aleasă (apoi readus pe automat; cont temporar șters) | ✅ | Playwright |
| Lighthouse prima pagină (server de dezvoltare, fără compresie): performanță 93, accesibilitate 100, bune practici 100; CLS 0, TBT 30 ms. SEO 69 doar din cauza `noindex` de staging | ✅ | Lighthouse 12 |

## 2026-12-08 — Configurator tâmplărie

| Verificare | Rezultat | Cum |
|---|---|---|
| Teste automate: 46 teste (nou: pluralul corect „un element / 2 elemente / 25 de bucăți”; pagina în 4 limbi oferă doar sistemele cu pagină publicată; trimiterea creează lead cu număr `FP-…`, elemente curățate — valori necunoscute eliminate, HTML scos din observații; sistem nepublicat / alt material → „recomandați-mi”; canate limitate la tipul elementului; dimensiuni greșite / fără elemente / tip necunoscut → 422; trimitere dublă → o singură solicitare; fără JavaScript; e-mailurile conțin numărul; `fp:system-pages` idempotent) | ✅ 46/46 | `php artisan test` |
| Browser, cap-coadă: 2 elemente (fereastră PVC 3 canate + culisantă ALU HST 4200 mm), duplicare → 3 elemente, renumerotare corectă, trimitere → FP-2026-00003; retrimitere → același număr; 0 erori consolă | ✅ | Playwright 1440 px |
| Mobil 390 px: fără derulare orizontală, 0 erori | ✅ | Playwright |
| CRM: fișa solicitării cu schițele și descrierea fiecărui element | ✅ (cont temporar, șters) | Playwright |
| Browser: „Solicită ofertă” în 4 pași, completat și trimis (desktop 1280 px și telefon 390 px), fișa din admin cu stadiul, dimensiunile, termenul, bugetul și acordul de marketing; 0 erori consolă; date de test șterse | ✅ | Playwright |

Netestat: trimiterea reală a e-mailurilor (SMTP cPanel), Lighthouse pe pagina configuratorului.

## 2026-12-08 — CRM: pipeline, Kanban, sarcini, alerte, rapoarte

| Verificare | Rezultat | Cum |
|---|---|---|
| Teste automate: 64 teste, 471 aserțiuni (nou: același e-mail/telefon → același contact, firmă după nume normalizat, responsabilul clientului care revine, acord marketing pe contact; spam fără contact rămas; `fp:crm-link` idempotent; comunicare pe solicitare → apare pe contact și companie și mută în „Contactat”; proiect din solicitare (PR-AAAA-####) și sincronizarea etapelor; oportunități — șansă pe etapă, ajustare păstrată, „Câștigată” creează proiect; sarcini legate de oportunități; calendar — lună, filtre, bifare, ora locală; rapoarte B2B; ecrane și drepturi (doar-citire, ștergere GDPR doar admin); ștergerea GDPR a contactului cu fișiere; retenția contactelor; formularul de ofertă păstrează tipul clientului, stadiul, termenul, bugetul și dimensiunile, acordul de marketing se salvează doar bifat, valorile necunoscute dau 422; etapele înregistrează primul răspuns, închiderea și motivul pierderii; scorul e suma motivelor și se recalculează; alerte — reminder sarcină, necontactată după 4 ore, ofertă fără răspuns după 7 zile, fără repetare în aceeași zi, nimic noaptea; SMTP căzut → solicitarea rămâne, se programează reîncercarea, eșecul final apare în istoric; Kanban mută cardul, „Pierdut” cere motivul, utilizatorul doar-citire primește 403; rapoarte — conversie, județe/țări, produse din configurator, surse, motive; export XLSX/CSV) | ✅ 64/64 | `php artisan test` |
| Browser (date demonstrative, șterse după test): panoul de control cu „Necesită atenție” și „Sarcinile mele”; Kanban — tragere Lead nou → Contactat, alegere „Pierdut” din listă deschide fereastra cu motivul; Sarcini — file, sarcină nouă cu căutare de solicitare; fișa solicitării — sarcină și etichetă adăugate; Rapoarte + export Excel; listă + export Excel; Kanban pe telefon (390 px); 0 erori consolă | ✅ | Playwright 1440 px / 390 px |
| Browser (date demonstrative, șterse după test): contact cu 2 solicitări și firmă legate automat, companie cu tab-urile persoane / oportunități / solicitări / proiecte / comunicări / sarcini, oportunități cu valoare ponderată, proiect, calendar lună + agendă pe telefon, comunicare înregistrată din fișa contactului, „Creează proiect” din solicitare, rapoarte cu secțiunea B2B; 0 erori consolă. Găsit și reparat: câmpul „Când” refuza ora curentă (limită comparată în alt fus orar) și mesajele de validare din admin apăreau ca chei netraduse | ✅ | Playwright 1440 px / iPhone 13 |

Netestat: trimiterea reală a e-mailurilor de alertă și reîncercarea pe SMTP-ul cPanel; cronul `schedule:run` pe server; conversiile Google Ads/GA4 cu conturi reale.

## 2026-12-08 — Toate paginile la scorul intern 100

| Verificare | Rezultat | Cum |
|---|---|---|
| Toată suita automată (101 teste, 781 aserțiuni) | ✅ 101/101 | `php artisan test` |
| Un singur H1, fără niveluri sărite; descriere fără „Citește mai mult”, construită din titlu + subtitluri; link „Zone deservite” în subsol | ✅ | `SeoInspectorTest` |
| Pagina goală → ciornă + 302; publicată din nou → 302 dispare, adresa veche → 301 spre cea nouă | ✅ | idem |
| Sugestia „conținut puțin” nu scade scorul | ✅ | idem |
| Analiză pe datele reale după corecturi | ✅ 270/270 pagini cu scor 100 (128 sugestii „conținut puțin”, 17 „noindex” intenționat) | `php artisan fp:seo-inspect` |
| Paginile cu titluri reordonate (Uși pivotante, Montaj, Uși culisante aluminiu) + redirecționarea Cortizo 4200; erori consolă | ✅ 0 erori | Playwright |

## 2026-12-08 — SEO Inspector (§18)

| Verificare | Rezultat | Cum |
|---|---|---|
| Toată suita automată (98 teste, 760 aserțiuni) | ✅ 98/98 | `php artisan test` |
| Pagină completă: fără probleme critice/importante; link intern rupt → critic cu adresa și codul 404; pagină fără linkuri → „fără linkuri interne” | ✅ | `SeoInspectorTest` |
| Link către adresă veche → „prin redirecționare” cu ținta; adresă 410 → defect; contorul redirecționărilor rămâne 0 | ✅ | idem |
| Titluri identice și text copiat între pagini semnalate, cu adresa celeilalte pagini | ✅ | idem |
| hreflang + canonical corecte RO ↔ EN fără avertismente | ✅ | idem |
| Cititorul de pagină: titlu scurt, descriere lipsă, 2× H1, salt H2→H4, imagine fără alt, alt = nume de fișier, fără dimensiuni, JSON-LD invalid | ✅ | idem |
| Linkuri externe (simulate): 404 raportat, 403 (blocare roboți) nu, rezultat refolosit la a doua rulare | ✅ | idem |
| Pagină trecută în ciornă dispare din raport; comanda `fp:seo-inspect` | ✅ | idem |
| Linkurile către paginile de sistem nu duc la traduceri ciornă (regresie găsită pe datele reale) | ✅ | idem |
| Admin: listă, filtru pe problemă, detalii, „Analizează acum” pune analiza în coadă; rolul „vânzări” fără acces | ✅ | idem (Livewire) |
| Rulare pe datele reale (`fp_dev`): 274 pagini în ~23 s | ✅ scor intern mediu 92, 0 critice | `php artisan fp:seo-inspect` |
| Browser: ecran SEO Inspector + fereastra de detalii; erori consolă | ✅ 0 erori | Playwright |
| Linkuri externe reale | netestat aici (rețeaua sandbox-ului); se verifică pe server la prima rulare de noapte | — |

## 2026-12-08 — Faza 11: SEO local, național și GEO

Mediu: local, PHP 8.3, MariaDB 10.11, `php artisan serve`, Chromium (Playwright).

| Verificare | Rezultat | Cum |
|---|---|---|
| Toată suita automată (89 teste, 703 aserțiuni) | ✅ 89/89 | `php artisan test` |
| Seeder: 42 județe, 14 localități, 13 servicii legate de pagini; re-rulare fără duplicate | ✅ | `GeoSeoTest` |
| Hub /zone-deservite/ + /en/service-areas/ cu harta și hreflang | ✅ | idem |
| Pagină locală ciornă: 404 vizitator, previzualizare editor; județ/localitate/serviciu rezolvate, adrese necunoscute 404 | ✅ | idem |
| Pagină completă: indexabilă, `Service` + `FAQPage` + `areaServed`, fără `aggregateRating`, în sitemap | ✅ | idem |
| Pagină subțire: `noindex`, lipsă din sitemap; copie cu numele localității schimbat semnalată, text diferit acceptat | ✅ | idem |
| Formular ofertă precompletat din link (județ, localitate); bloc FAQ în pagini → `FAQPage` | ✅ | idem |
| `Organization.areaServed` doar pentru acoperire confirmată; distanța față de showroom | ✅ | idem |
| /llms.txt: 404 pe staging, Markdown cu paginile publicate, `X-Robots-Tag: noindex` | ✅ | idem |
| Admin: creare pagină locală, duplicat refuzat, publicare, acoperire în masă, note județ, adresă serviciu invalidă refuzată, cererea din CRM (fără spam); rolul „vânzări” fără acces | ✅ | idem (Livewire) |
| Browser: hub desktop + mobil (fără depășire orizontală), hover pe hartă, pagină locală demo (creată și ștearsă), ecrane admin; erori consolă | ✅ 0 erori | Playwright |
| Pagina locală vizitată anonim când e ciornă | ✅ 404 | Playwright |
| Lighthouse pe /zone-deservite/ | netestat (de rulat pe staging) | — |

## 2026-12-08 — Faza 10: multilingv

Mediu: local, PHP 8.3, MariaDB 10.11, `php artisan serve`, Chromium (Playwright).

| Verificare | Rezultat | Cum |
|---|---|---|
| Toată suita automată (74 teste, 602 aserțiuni) | ✅ 74/74 | `php artisan test` |
| Traduceri noi = „De revizuit”; ciorna: 404 pentru vizitatori, previzualizare pentru echipă, scoasă din hreflang, sitemap și din propunerea de limbă | ✅ | `TranslationManagerTest` |
| Schimbare în română → „De actualizat”; doar slug schimbat → rămâne; text rescris / „Am verificat” / aprobare → la zi | ✅ | idem |
| Aprobare în masă (cine/când), ascundere, filtre „lipsă” / „de actualizat” | ✅ | idem (Livewire) |
| Adrese traduse din titlu: pagină + subpagină, 301 fără lanțuri, adresele românești neschimbate | ✅ | idem |
| Export → import Excel: pagină incompletă sărită, pagină completă creată (adresă din titlu), structură diferită = doar titlu/SEO | ✅ | idem |
| Dicționar: termen aprobat lipsă / marcă tradusă semnalate; termen propus nu | ✅ | idem |
| Texte interfață: override EN, păstrarea `:field`, completare limbă fără fișiere (ES), revenire la textul inițial | ✅ | idem |
| Limbi: activare refuzată fără prima pagină, acceptată cu ea (hreflang apare), limbă nouă inactivă, prefix care ar umbri o pagină refuzat, re-rularea seederului nu dezactivează | ✅ | idem |
| Lucrare netradusă în /en/: canonical la română, `lang="ro"`, notă | ✅ | idem |
| Propunerea de limbă: browser maghiar pe /about-us/ → „Ez az oldal magyarul is elérhető”; „Köszönöm, nem” → nu mai apare; browser englez pe iPhone 13 → „Open in English” duce la /en/… | ✅ | Playwright |
| Admin pe date reale: Traduceri (7 limbi), Texte interfață, Dicționar, Limbi, editor pagină cu starea traducerii; export Excel maghiară (1.432 rânduri) | ✅ 0 erori în consolă | Playwright |
| Verificare lingvistică a traducerilor EN/FR/HU și a termenilor propuși | ⏳ netestat — necesită vorbitori nativi | — |


# ARCHITECTURE — Ferestre Partner 2.0

Status: **v0.2** (nucleul de conținut și portofoliul sunt implementate în `platform/`) — deciziile de mai jos sunt argumentate și se confirmă după verificarea
hostingului cPanel țintă (versiune PHP, extensii, limite).

## 1. Decizii principale

| Domeniu | Decizie | De ce |
|---|---|---|
| Framework | **Laravel 12** (PHP ≥ 8.3) | preferința din brief; ecosistem matur (migrații, cozi, scheduler, validare, policies); rulează pe shared hosting fără root/Docker/Node permanent |
| Admin / CMS / CRM | **Filament 4** (Livewire 3, server-rendered) | panou premium, responsive, gata de producție: resurse CRUD, formulare, tabele, filtre, acțiuni în masă, dashboard-uri, RBAC; nu necesită Node pe server; reduce masiv codul custom pentru cele ~35 de module de administrare |
| Frontend public | **Blade SSR** + CSS modern (custom design system, fără framework UI generic) + JS minimal (Alpine.js pentru interacțiuni, module vanilla pentru configurator/hărți) | Lighthouse 95–100, SEO 100, fără hidratare JS grea |
| Build assets | **Vite** rulat **local/CI** → `public/build/` inclus în pachetul ZIP | serverul nu are nevoie de Node |
| Bază de date | MySQL 8 / MariaDB 10.6+, InnoDB, utf8mb4_unicode_ci, migrații versionate | standard cPanel |
| Cozi & cron | `QUEUE_CONNECTION=database` + un singur cron cPanel: `* * * * * php artisan schedule:run` (care rulează și `queue:work --stop-when-empty`) | fără daemon permanent pe shared hosting |
| Cache | `file`/`database` implicit, Redis opțional dacă hostingul oferă; page cache HTML pentru pagini publice (invalidare la publicare) | TTFB mic pe shared hosting |
| Multilingv | tabele de traducere dedicate (`*_translations`), slug per limbă, prefix `/en/ /hu/ /fr/ /es/ /it/ /bg/ /de/`, RO fără prefix | URL-uri RO existente păstrate 1:1; hreflang bidirecțional + x-default |
| Media | bibliotecă proprie + conversii AVIF/WebP + `srcset` generate la upload (job în coadă); originalele păstrate | performanță + nicio dependență de CDN vechi |
| Categorii | arbore nelimitat (nested set: `_lft/_rgt/parent_id`) | ierarhie oricât de adâncă, interogări rapide pentru breadcrumbs/mega-menu |
| AI | strat `AiProvider` cu drivere OpenAI / Anthropic / Gemini; chei criptate în DB (`APP_KEY`), RAG pe conținut aprobat (embeddings în MySQL + căutare hibridă) | cerință brief §14; fără dependență de un singur furnizor |
| Securitate | CSP cu nonce, headere de securitate, 2FA (TOTP) pentru admin, RBAC, rate limiting, upload whitelist + execuție PHP blocată în `storage/` și `public/media` | brief §29 |
| Instalator | `/install` (wizard propriu, 14 pași, se autoblochează prin `storage/installed.lock` + dezactivarea rutei) | brief §6 |
| Actualizări | Update Manager: ZIP semnat **Ed25519** (cheie publică în aplicație), backup DB+fișiere, maintenance mode, migrații, rollback automat | brief §7 |

## 2. Structura repository

```
/                      documente de stare (PROJECT_STATE, TASKS, CHANGELOG, MIGRATION_REPORT, TEST_REPORT)
migration/             arhiva de migrare (NU se deployează): raw/, assets/, content/, inventory/, tools/
platform/              aplicația Laravel 12 + Filament 4
  app/ ... public/ ... resources/ ... database/migrations ... install/
deliverables/          pachetele finale (Faza 17)
```

## 3. Deployment pe cPanel (țintă)

- Document root al domeniului → `platform/public` (sau, dacă hostingul nu permite schimbarea, un `.htaccess` în rădăcină
  care rescrie către `public/` și blochează restul).
- `vendor/` și `public/build/` incluse în ZIP → nu e nevoie de Composer/Node pe server.
- Cron unic: `* * * * * /usr/local/bin/php /home/<user>/ferestrepartner/artisan schedule:run >> /dev/null 2>&1`.
- Cerințe verificate de instalator: PHP ≥ 8.3, extensii `pdo_mysql, mbstring, openssl, tokenizer, xml, ctype, json,
  bcmath, fileinfo, gd (cu AVIF/WebP) sau imagick, intl, zip, curl, sodium`; permisiuni de scriere `storage/`,
  `bootstrap/cache/`, `public/media/`.

## 4. De confirmat cu clientul / hostingul

1. Versiunea PHP și extensiile disponibile pe hostingul cPanel (în special GD cu AVIF, `sodium`, `intl`).
2. Poate fi schimbat document root-ul domeniului în cPanel?
3. Limitele hostingului: `memory_limit`, `max_execution_time`, `upload_max_filesize`, numărul de procese/cron.

## 5. Model de date implementat (v0.2)

| Tabel | Rol |
|---|---|
| `languages` | cod, hreflang, prefix URL (null pentru RO), activ/implicit. Active: ro, en, hu, fr; pregătite: es, it, bg, de |
| `settings` | grup + cheie, valori JSON, opțional criptate (chei API) |
| `media` | fișier pe discul `media` (`public/media`), sha256 (dedup), dimensiuni, alt/caption pe limbi (JSON), variante WebP/AVIF, sursă legacy, drepturi |
| `pages` + `page_translations` | arbore de pagini, șablon (home, portfolio, contact, quote, legal, default), stare, indexabil; traducerea are titlu, slug, **cale completă unică pe limbă**, blocuri JSON, SEO |
| `categories` + `category_translations` | arbore nelimitat (nested set) pentru meniu/catalog, legat de o pagină |
| `redirects` | sursă normalizată + `source_hash` unic, țintă, 301/302/410, contor accesări |
| `project_categories` (+ translations) | categoriile lucrărilor (rezidențial, comercial, industrial, … adăugabile din admin) |
| `projects` + `project_translations` | lucrări: categorie, stare, „pe prima pagină”, „de verificat”, localitate, județ, an, coordonate aproximative (opțional), copertă, ordine; texte și slug pe limbă |
| `project_media` | fotografiile lucrării, ordonate (prima = copertă) |
| `leads` | solicitări (contact / ofertă / manual): date client, produse/servicii (JSON), detalii proiect, pagină sursă, referrer, UTM, hash IP, consimțământ (dată + text), status, responsabil, valoare estimată; `reference` unic `FP-AAAA-#####`; `fingerprint` (anti-dublură 30 min); ofertă + configurator: `client_type`, `country`, `timeline`, `project_stage`, `budget` (interval declarat, EUR), `dimensions` (doar ofertă); `marketing_consent_at` + `marketing_consent_text` (acord opțional, separat, doar dacă e bifat); configurator: `items` (JSON: elementele normalizate — tip, material, sistem, dimensiuni, canate, culori, geam, accesorii); soft delete |
| `lead_files` | atașamente pe discul privat (`storage/app/private/leads/Y/m/uuid.ext`), descărcabile doar prin `/admin-files/lead/{id}` cu `crm.view` |
| `lead_activities` | istoric: notă, status, apel, e-mail, sistem (cu autor) |
| `roles`, `permissions` (spatie) | super-admin, admin, editor, sales, marketing; 16 permisiuni (`portfolio.manage`, `redirects.manage`, …) |

Rutare publică: `LegacyRedirects` (înainte de rutare) → `SiteController` rezolvă prefixul de limbă, apoi
`/<portofoliu>/<slug>/` (segment tradus: portofoliu / portfolio / referenciak / realisations) sau pagina după cale.
URL-urile canonice au slash final; lipsa lui → 301 (în PHP și în `.htaccess`).

Editor de pagini: `PageSaver` transformă blocurile Filament Builder ({type,data}) în blocurile stocate ({type,…}); calea
unei traduceri = calea părintelui în aceeași limbă + slug, unică pe limbă; dacă o pagină publicată își schimbă calea,
se creează 301 de la vechea adresă (și redirecționările mai vechi sunt reîndreptate spre noua adresă), iar un redirect
care ar umbri o pagină vie este șters.

Formulare: `POST /formular/{contact|quote}` → `LeadController` (honeypot, token de timp criptat 3 s–2 zile, rate limit
5/10 min pe hash-ul IP, validare localizată, tranzacție, e-mailuri trimise după răspuns). Destinatari: setarea
`leads.notify_emails`, altfel e-mailul firmei.

Admin (Filament, `/admin`): acces doar pentru roluri cu panou; fiecare resursă e protejată de o politică pe permisiune
(`App\Policies\PermissionPolicy`); super-admin trece prin `Gate::before`.

### Configurator (Faza 9)

- Opțiunile stau în `platform/config/configurator.php` (chei), etichetele în `lang/*/configurator.php`. Nicio valoare
  tehnică sau preț: configuratorul califică proiectul, oferta o face un om.
- `App\Support\Configurator`: `systems()` (doar sistemele a căror pagină e publicată), `options()`, `normalize()` —
  singura sursă de adevăr pentru ce se salvează (valorile necunoscute devin „nu știu”, canatele se limitează la tipul
  elementului), `describe()` (text) și `sketch()` (SVG, aceeași geometrie ca `resources/js/configurator.js`).
- Pagina are șablonul `configurator`; o creează `fp:system-pages` (idempotent, rulat și de `fp:import-legacy`).
- Trimiterea: `POST /formular/configurator` (același `LeadController` ca Contact/Ofertă: honeypot, timp minim, limită pe IP).

### Multilingv (Faza 10)

- `page_translations.status`: draft (nu e publică) / review / approved (+ `reviewed_by`, `reviewed_at`). Limba principală
  e mereu „approved”. Paginile, hreflang, sitemap, meniul și propunerea de limbă folosesc doar versiunile publice
  (`PageTranslation::isPublic()`, `Page::publicUrl()`).
- Sincronizare: `content_hash` = hash-ul textelor proprii (titlu, rezumat, blocuri, SEO), calculat la salvare;
  `source_hash` = hash-ul textului românesc pe care a fost scrisă traducerea (se pune automat când conținutul
  traducerii se schimbă, sau explicit la „Am verificat” / aprobare). „De actualizat” = `source_hash ≠ content_hash(ro)`.
- `App\Support\Translations` (stări, texte traductibile pe chei `blocks.N.text`, potrivirea structurii, dicționar),
  `App\Services\TranslationTransfer` (Excel, OpenSpout), `PageSaver::localizeSlug()` (adresă din titlu + 301 pe subarbore).
- `translation_terms`: dicționar tehnic (termen RO, echivalente pe limbă cu variante „a|b”, nu se traduce, propus/aprobat).
- `ui_translations`: override-uri pentru `lang/<limbă>/{site,forms,configurator}.php`; `OverrideTranslationLoader`
  decorează loaderul Laravel, cache pe limbă (`fp.ui.<cod>`). Fișierele din cod rămân sursa implicită.
- Limbi: `languages` (Setări › Limbi). Activare doar cu prima pagină tradusă; `url_prefix` imuabil după creare;
  `LanguageSeeder` doar creează limbile lipsă.
- Lucrările din portofoliu au doar română: în altă limbă se afișează cu canonical către versiunea română (fără duplicat).
- Traducerea AI se adaugă în Faza 12 (furnizor configurat din admin; fără buton până atunci).

### SEO local / GEO (Faza 11)

- `geo_counties` (cod ISO, regiune, reședință + coordonate aproximative, `coverage`: local / regular / on_request / none,
  note interne), `geo_localities` (pe județ, tip, deservită), `geo_services` (nume și adresă pe limbă în JSON, pagină de
  produs legată), `geo_pages` (+ `geo_page_translations`: titlu, introducere, blocuri, deplasare, FAQ, SEO; soft delete;
  combinația județ + localitate + serviciu unică).
- Rute: prefixul tradus `routes.areas` e interceptat în `SiteController::show()` și trimis la `GeoController`
  (hub cu harta; pagina locală rezolvată ca județ / [localitate] / [serviciu-pe-limbă]).
- `App\Support\GeoSeo`: regulile de calitate (≥300 cuvinte proprii, ≥2 FAQ, deplasare, descriere, suprapunere < 50%
  pe 5-grame fără numele locurilor), distanța față de showroom (haversine, rotunjită la 10 km, ascunsă sub 15 km),
  lucrările din zonă, cererea din CRM pe județ. `GeoPage::isIndexable()` decide meta robots și includerea în sitemap.
- Harta: `resources/data/romania-map.json` — contururi din @svg-maps/romania (CC BY 4.0, atribuire afișată),
  simplificate (Douglas-Peucker); randare SVG pe server, interacțiune minimă în `site.js` (fără bibliotecă).
- `/llms.txt` (`SeoFilesController::llms`): Markdown din datele firmei și paginile publicate indexabile; 404 pe staging.
- `GeoSeeder`: doar creează (firstOrCreate) — modificările din admin rămân după actualizări.

### SEO Inspector (§18)

- `App\Services\SeoInspector`: lista URL-urilor publice (pagini, lucrări, pagini locale, hub) → fiecare e randată prin
  kernelul HTTP al aplicației (fără rețea; atributul de request `fp.inspector` oprește contorul redirecționărilor;
  sesiune `array`; `APP_NOINDEX` ignorat pe durata analizei ca paginile să arate ca în producție) → DOMDocument.
  Verificări pe pagină + verificări între pagini (canonical, hreflang reciproc, duplicate, linkuri interne primite).
- Linkurile interne se rezolvă din lista paginilor, din `redirects` (fără a le accesa) sau din `public/`; restul printr-o
  sub-cerere. Gazdele considerate interne: `APP_URL` + `SITE_HOSTS` (implicit ferestrepartner.ro, www.ferestrepartner.ro).
- `seo_audits` (un rând per URL, înlocuit la fiecare analiză; URL-urile care nu mai sunt publice se șterg),
  `seo_link_checks` (cache 7 zile pentru linkuri externe). Job `RunSeoInspection` (unic) + `fp:seo-inspect` la 04:40.

### CRM (felia 3)

- `contacts` (o persoană; `email` normalizat, `phone_key` = cifre în formă națională) și `companies` (`name_key` = nume fără
  formă juridică/diacritice/punctuație, `cui` unic). `leads.contact_id` / `leads.company_id`; legarea se face în
  `Lead::created` → `App\Support\CrmLink::lead()` (completează doar câmpurile goale ale contactului) și, pentru datele
  vechi, cu `fp:crm-link`. Spam → contactul rămas fără nimic se șterge (`CrmLink::detachSpam`).
- `opportunities` (B2B: etapă, valoare, `probability` implicită pe etapă, `closed_at`), `crm_projects` (execuție,
  `reference` PR-AAAA-####; modelul `CrmProject`, diferit de `Project` = lucrările din portofoliu).
- `communications`: un rând pe comunicare cu legături opționale (contact, companie, solicitare, oportunitate, proiect);
  persoana și firma se completează din înregistrarea pe care a fost notată, ca să apară peste tot.
- `lead_tasks` are acum și `contact_id`, `company_id`, `opportunity_id`, `crm_project_id`; `LeadTask::about()` dă eticheta
  și linkul pentru liste și calendar.
- Admin: `app/Filament/Crm` (câmpuri/acțiuni comune + relation managers comuni), resursele Contacts, Companies,
  Opportunities, CrmProjects, Communications, pagina `Calendar`. Drepturi: `CrmRecordPolicy` (crm.view / crm.manage;
  ștergere definitivă doar admin).
- `lang/ro/validation.php`: mesaje de validare pentru admin (formularele publice au mesajele lor în `forms.php`).

### CRM (felia 2)

- Etape: `Lead::STATUSES` (12 + spam), grupate în `OPEN` (vânzare în curs), `WON` (contract semnat și livrare), `CLOSED`.
  `setStatus()` e singura cale de schimbare: scrie `stage_changed_at`, `first_contacted_at` (prima ieșire din „Lead nou”),
  `closed_at`, `lost_reason` și o activitate cu `from/to/reason`.
- `leads`: `priority`, `tags` (JSON), `score` + `score_reasons` (`App\Support\LeadScore`, recalculat la fiecare salvare),
  `alerted_at`, `board_order`. `lead_tasks`: sarcini/programări (`due_at`, `done_at`, `reminded_at`, `location`).
- Notificări în panou: tabelul `notifications` (Filament database notifications, interogat la 60 s).
- Programări (`routes/console.php`, un singur cron `schedule:run`): `fp:crm-alerts` la 10 min, `queue:work --stop-when-empty`
  la fiecare minut, `fp:prune-leads` zilnic.
- E-mailuri solicitări: trimitere imediată după răspuns; la eroare SMTP → `App\Jobs\SendLeadMail` în coadă (6 încercări).
- Rapoarte: `App\Support\CrmReport` (calcul în PHP pe solicitările perioadei, fără spam). Export: `App\Support\LeadExport`
  (OpenSpout, XLSX/CSV, flux direct fără fișiere temporare publice).

# ARCHITECTURE — Ferestre Partner 2.0

Status: **Draft v0.1 (Faza 3 pornită)** — deciziile de mai jos sunt argumentate și se confirmă după verificarea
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
platform/              aplicația Laravel (se va crea în Faza 5)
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

*(Modelul de date detaliat și harta modulelor se adaugă la finalul Fazei 3.)*

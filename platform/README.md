# Ferestre Partner 2.0 — platform

Laravel 12 + Filament 4 application that replaces the WordPress site www.ferestrepartner.ro.
Project documentation lives in the repository root (`PROJECT_STATE.md`, `ARCHITECTURE.md`, `DESIGN.md`, `TASKS.md`).

## Local development

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan fp:import-legacy --path=../migration   # pages, menu, portfolio, redirects, media
php artisan fp:crm-link                           # once after upgrading: links existing requests to contacts/companies
php artisan db:seed --class=TranslationTermSeeder  # starter technical dictionary (create-only, safe to re-run)
php artisan db:seed --class=GeoSeeder              # counties, Mureș localities, local services (create-only, safe to re-run)
npm run build                                      # assets are built locally; the server needs no Node
php artisan serve
```

Admin panel: `/admin`. First account: `php artisan fp:create-admin you@example.com` (password asked interactively).
Two-factor authentication (authenticator app + recovery codes) is required for every account when `FP_REQUIRE_2FA=true`
(default; keep it on in production). Lost phone: another admin uses „Resetează 2FA” in Setări › Utilizatori.

Admin panel: `/admin`. Public media (`public/media`) is generated and not versioned.

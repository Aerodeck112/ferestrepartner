# Ferestre Partner 2.0 — platform

Laravel 12 + Filament 4 application that replaces the WordPress site www.ferestrepartner.ro.
Project documentation lives in the repository root (`PROJECT_STATE.md`, `ARCHITECTURE.md`, `DESIGN.md`, `TASKS.md`).

## Local development

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan fp:import-legacy --path=../migration   # pages, menu, portfolio, redirects, media
npm run build                                      # assets are built locally; the server needs no Node
php artisan serve
```

Admin panel: `/admin`. Public media (`public/media`) is generated and not versioned.

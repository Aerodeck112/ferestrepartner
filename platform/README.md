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
php artisan db:seed --class=RoleSeeder             # after upgrading: adds new permissions (prospecting.manage / .approve)
php artisan fp:ai-index                            # Partner AI knowledge base (also nightly at 05:10)
npm run build                                      # assets are built locally; the server needs no Node
php artisan serve
```

Admin panel: `/admin`. First account: `php artisan fp:create-admin you@example.com` (password asked interactively).
Two-factor authentication (authenticator app + recovery codes) is required for every account when `FP_REQUIRE_2FA=true`
(default; keep it on in production). Lost phone: another admin uses „Resetează 2FA” in Setări › Utilizatori.

Admin panel: `/admin`. Public media (`public/media`) is generated and not versioned.

## Scheduled commands (one cPanel cron: `* * * * * php artisan schedule:run`)

`fp:crm-alerts`, `fp:prune-leads`, `fp:seo-inspect` (04:40), `fp:ai-index` (05:10), `fp:ai-prune` (03:25),
`fp:prospects-prune` (03:35: deletes unconfirmed Google Places data after its retention, max 30 days) and a 5-minute
heartbeat that the dashboard uses to show whether cron runs.

## External services (all optional; nothing is called without its key)

- AI provider for Partner AI and proposal drafts: Anthropic, OpenAI or Gemini — key in admin (encrypted) or `.env`.
- Google Places API (New) Text Search for B2B prospecting: `GOOGLE_PLACES_API_KEY` or admin. Billed to the client's Google Cloud account.
- ANAF public register (no key) for checking a firm by CUI.
- Map tiles in the admin prospect map: OpenStreetMap (attribution shown; low volume, admin only).

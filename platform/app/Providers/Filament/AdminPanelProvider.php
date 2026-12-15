<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile(isSimple: false)
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()->brandName('Ferestre Partner')],
                isRequired: fn () => (bool) config('fp.require_2fa'),
            )
            ->brandName('Ferestre Partner')
            ->brandLogo(asset('images/logo-ferestre-partner.png'))->brandLogoHeight('2.6rem')
            ->font('FP Sans', url: asset('fonts/fonts.css'))
            ->colors([
                // brand palette (DESIGN.md): Partner red as primary, RAL 7016 anthracite as gray
                'primary' => [ // shade 600 = Partner red #C4161C (white text 5.9:1), so Filament uses solid red buttons
                    50 => 'oklch(0.971 0.013 27)', 100 => 'oklch(0.936 0.032 27)', 200 => 'oklch(0.885 0.062 27)',
                    300 => 'oklch(0.808 0.114 27)', 400 => 'oklch(0.704 0.170 27)', 500 => 'oklch(0.620 0.205 27)',
                    600 => 'oklch(0.535 0.205 27)', 700 => 'oklch(0.470 0.180 27)', 800 => 'oklch(0.400 0.150 27)',
                    900 => 'oklch(0.340 0.120 27)', 950 => 'oklch(0.250 0.090 27)',
                ],
                'gray' => Color::hex('#383E42'),
            ])
            ->navigationGroups(['CRM', 'Prospectare B2B', 'Partner AI', 'Portofoliu', 'Conținut', 'SEO', 'Setări'])
            ->sidebarCollapsibleOnDesktop()
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => Blade::render("@vite('resources/css/admin.css')"))
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => view('filament.db-update-banner'))
            ->databaseNotifications()->databaseNotificationsPolling('60s')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Communication;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CrmProject;
use App\Models\Opportunity;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Policies\CrmRecordPolicy;
use App\Support\Locales;
use App\Support\OverrideTranslationLoader;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // interface texts edited in Admin › Traduceri override lang/*.php (database, survives code updates)
        $this->app->extend('translation.loader', fn ($loader) => new OverrideTranslationLoader($loader));

        // an update uploaded over the files (no Terminal): a route cache older than the code would hide new pages and
        // forms, so it is dropped and Laravel reads the routes directly until the next "php artisan route:cache"
        $cached = $this->app->getCachedRoutesPath();
        if (is_file($cached)) {
            $code = max(@filemtime(base_path('routes/web.php')) ?: 0, @filemtime(app_path('Providers/Filament/AdminPanelProvider.php')) ?: 0,
                @filemtime(app_path('Filament/Pages')) ?: 0, @filemtime(app_path('Filament/Resources')) ?: 0);
            if ($code > (@filemtime($cached) ?: PHP_INT_MAX)) {
                @unlink($cached);
            }
        }
        // the same for the config cache when a new config file arrives (e.g. config/livewire.php, upload limits)
        $cachedConfig = $this->app->getCachedConfigPath();
        if (is_file($cachedConfig) && (@filemtime(config_path()) ?: 0) > (@filemtime($cachedConfig) ?: PHP_INT_MAX)) {
            @unlink($cachedConfig);   // read from the files from the next request on
        }
    }

    public function boot(): void
    {
        \App\Support\MailSettings::apply();   // SMTP saved in the panel (Setări › Cron și e-mail) wins over .env
        // links, canonical addresses and the cached menu always use the site's own address (APP_URL), whichever domain
        // the visitor typed: a domain parked on the same hosting (ferestrepartner.eu) must not leak into the pages
        if ($this->app->environment('production') && filled(config('app.url'))) {
            URL::forceRootUrl(rtrim((string) config('app.url'), '/'));
            if (str_starts_with((string) config('app.url'), 'https://')) {
                URL::forceScheme('https');
            }
        }
        Gate::before(fn ($user) => $user->hasRole('super-admin') ? true : null);
        foreach ([Contact::class, Company::class, Opportunity::class, CrmProject::class, Communication::class, \App\Models\JobApplication::class] as $m) {
            Gate::policy($m, CrmRecordPolicy::class);
        }
        Event::listen(Login::class, function ($e) {
            if ($e->user instanceof User) {
                $e->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });

        // Shared data for the public page views (inherited by the layout and partials): nav tree, company facts, languages.
        View::composer(['site.home', 'site.page', 'site.areas', 'site.area', 'site.portfolio', 'site.project', 'site.contact', 'site.quote', 'site.configurator', 'site.outreach.*', 'site.careers', 'site.errors.*', 'errors::*', 'errors.*'], function ($view) {
            $locale = app()->getLocale();
            $view->with('nav', Cache::remember("fp.nav.$locale", 600, fn () => $this->navTree($locale)));
            $view->with('company', fn (string $k, $d = null) => Setting::get('company', $k, $d));
            $view->with('languages', Locales::active());
            // links to system pages: the version in this language when it is public, else the default-language page (never a 404 link)
            $view->with('sysPages', Cache::remember("fp.syspages.$locale", 600, fn () => Page::published()
                ->where(fn ($q) => $q->whereIn('template', ['portfolio', 'contact', 'quote', 'configurator', 'legal', 'careers'])->orWhere('legacy_path', '/about-us'))
                ->with('translations')->get()
                ->mapWithKeys(function ($p) use ($locale) {
                    $t = $p->translations->first(fn ($x) => $x->locale === $locale && $x->isPublic()) ?? $p->translations->firstWhere('locale', Locales::default());
                    if (! $t) {
                        return [];
                    }
                    $own = $p->translations->firstWhere('locale', $locale) ?? $t; // keys keep the per-language path (legal pages)

                    return [($p->legacy_path === '/about-us' ? 'about' : $p->template.($p->template === 'legal' ? '.'.$own->path : '')) => ['title' => $t->title, 'url' => Locales::url($t->path, $t->locale)]];
                })->all()));
        });
    }

    /** Plain array tree (cache-friendly) of visible categories with their page URL. */
    protected function navTree(string $locale): array
    {
        $root = Category::whereIsRoot()->first();
        if (! $root) {
            return [];
        }
        $nodes = $root->descendants()->where('show_in_menu', true)->where('status', 'published')
            ->with(['translations', 'page.translations'])->defaultOrder()->get()->toTree();
        $map = function ($items) use (&$map, $locale) {
            return $items->map(fn ($c) => [
                'id' => $c->id, 'label' => $c->label($locale), 'url' => $c->url($locale), 'children' => $map($c->children),
            ])->values()->all();
        };

        return ['label' => $root->label($locale), 'url' => $root->url($locale), 'children' => $map($nodes)];
    }
}

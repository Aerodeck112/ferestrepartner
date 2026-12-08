<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\PageTranslation;
use App\Models\Setting;
use App\Support\Locales;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // interface texts edited in Admin › Traduceri override lang/*.php (database, survives code updates)
        $this->app->extend('translation.loader', fn ($loader) => new \App\Support\OverrideTranslationLoader($loader));
    }

    public function boot(): void
    {
        \Illuminate\Support\Facades\Gate::before(fn ($user) => $user->hasRole('super-admin') ? true : null);
        foreach ([\App\Models\Contact::class, \App\Models\Company::class, \App\Models\Opportunity::class, \App\Models\CrmProject::class, \App\Models\Communication::class] as $m) {
            \Illuminate\Support\Facades\Gate::policy($m, \App\Policies\CrmRecordPolicy::class);
        }
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function ($e) {
            if ($e->user instanceof \App\Models\User) {
                $e->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });

        // Shared data for the public page views (inherited by the layout and partials): nav tree, company facts, languages.
        View::composer(['site.home', 'site.page', 'site.portfolio', 'site.project', 'site.contact', 'site.quote', 'site.configurator', 'site.errors.*', 'errors::*', 'errors.*'], function ($view) {
            $locale = app()->getLocale();
            $view->with('nav', Cache::remember("fp.nav.$locale", 600, fn () => $this->navTree($locale)));
            $view->with('company', fn (string $k, $d = null) => Setting::get('company', $k, $d));
            $view->with('languages', Locales::active());
            $view->with('sysPages', Cache::remember("fp.syspages.$locale", 600, fn () => PageTranslation::where('locale', $locale)
                ->whereHas('page', fn ($q) => $q->whereIn('template', ['portfolio', 'contact', 'quote', 'configurator', 'legal'])->orWhere('legacy_path', '/about-us'))
                ->with('page:id,template,legacy_path')->get()
                ->mapWithKeys(fn ($t) => [($t->page->legacy_path === '/about-us' ? 'about' : $t->page->template.($t->page->template === 'legal' ? '.'.$t->path : '')) => ['title' => $t->title, 'url' => Locales::url($t->path, $locale)]])
                ->all()));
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

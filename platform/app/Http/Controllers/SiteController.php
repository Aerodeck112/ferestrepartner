<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\Setting;
use App\Support\Configurator;
use App\Support\HomeSlides;
use App\Support\Locales;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Single public entry point: resolves the language prefix, then a project (/portofoliu/{slug}/) or a CMS page
 * by its stored path. Legacy URLs are handled earlier by the LegacyRedirects middleware.
 */
class SiteController extends Controller
{
    public function show(Request $request, string $path = '')
    {
        // canonical URLs end with "/" (same as WordPress); also enforced in public/.htaccess
        $pi = $request->getPathInfo();
        if ($pi !== '/' && ! str_ends_with($pi, '/')) {
            $qs = $request->getQueryString();

            return redirect()->away($request->getSchemeAndHttpHost().$pi.'/'.($qs ? '?'.$qs : ''), 301);
        }
        [$locale, $path] = $this->resolveLocale(trim($path, '/'));
        app()->setLocale($locale);

        $segments = $path === '' ? [] : explode('/', $path);
        if ($segments && $segments[0] === __('routes.areas')) {
            return app(GeoController::class)->show($request, $locale, array_slice($segments, 1));
        }
        if (count($segments) === 2 && $segments[0] === __('routes.portfolio')) {
            return $this->project($segments[1], $locale);
        }

        $tr = PageTranslation::where('locale', $locale)->where('path', $path)->first();
        $page = $tr?->page;
        if (! $page || (($page->status !== 'published' || ! $tr->isPublic()) && ! $request->user()?->can('content.manage'))) {
            abort(404); // draft pages and draft translations are visible only to the content team
        }
        $page->load(['translations', 'parent.translations', 'children.translations']);

        $seo = $this->pageSeo($page, $tr, $locale);
        $view = match ($page->template) {
            'home' => 'site.home',
            'portfolio' => 'site.portfolio',
            'contact' => 'site.contact',
            'quote' => 'site.quote',
            'configurator' => 'site.configurator',
            default => 'site.page',
        };

        return response()->view($view, array_merge(
            ['page' => $page, 't' => $tr, 'seo' => $seo, 'mediaMap' => $this->mediaForBlocks($tr->blocks ?? [])],
            match ($page->template) {
                'home' => $this->homeData(),
                'portfolio' => $this->portfolioData(),
                'quote' => $this->pageData($page) + ['countries' => Configurator::countries($locale)],
                'configurator' => $this->pageData($page) + ['options' => Configurator::options($locale), 'countries' => Configurator::countries($locale)],
                default => $this->pageData($page),
            }
        ));
    }

    protected function resolveLocale(string $path): array
    {
        $first = explode('/', $path)[0];
        foreach (Locales::active() as $lang) {
            if ($lang->url_prefix && $first === $lang->url_prefix) {
                return [$lang->code, trim(substr($path, strlen($first)), '/')];
            }
        }
        if (Locales::all()->contains(fn ($l) => $l->url_prefix === $first && ! $l->is_active)) {
            abort(404);
        }

        return [Locales::default(), $path];
    }

    // ------------------------------------------------------------------ SEO
    protected function pageSeo(Page $page, PageTranslation $tr, string $locale): Seo
    {
        $alternates = [];
        foreach ($page->translations as $x) {
            if (in_array($x->locale, Locales::activeCodes(), true) && $x->isPublic()) {
                $alternates[$x->locale] = Locales::url($x->path, $x->locale);
            }
        }
        $seo = new Seo(
            title: $tr->meta_title ?: ($page->template === 'home' ? __('site.home_title') : $tr->title.' | Ferestre Partner'),
            description: ($tr->meta_description && ! preg_match(self::READ_MORE, $tr->meta_description) ? $tr->meta_description : null) ?: $this->autoDescription($tr), // WordPress saved some link labels as descriptions
            canonical: Locales::url($tr->path, $locale),
            alternates: $alternates,
            indexable: $page->is_indexable && $page->status === 'published' && $tr->isPublic(),
        );
        $seo->breadcrumbs = $this->breadcrumbs($page, $locale);
        $faq = collect($tr->blocks ?? [])->where('type', 'faq')->flatMap(fn ($b) => $b['items'] ?? [])->filter(fn ($f) => filled($f['q'] ?? null) && filled($f['a'] ?? null));
        if ($faq->isNotEmpty()) { // FAQPage only for questions visible on the page (brief §18)
            $seo->jsonld[] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $faq->map(fn ($f) => [
                '@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']],
            ])->values()->all()];
        }
        if ($page->template === 'home') {
            $seo->jsonld[] = Seo::organization();
            $seo->jsonld[] = Seo::website();
        }

        return $seo;
    }

    /** „Read more” link labels, in the site's languages (never part of a description). */
    protected const READ_MORE = '/\b(Citește mai mult|Cite\?te mai mult|Read more|Lire la suite|En savoir plus|Tovább|Bővebben|Részletek)\b/iu';

    /**
     * Description for pages without one written: built only from the page's own text — its paragraphs (without
     * „read more” link labels), else its title with the sub-headings / sub-pages it presents — never invented claims.
     */
    protected function autoDescription(PageTranslation $tr): ?string
    {
        $clean = fn (string $s) => trim((string) preg_replace([self::READ_MORE, '/\s+/u'], ['', ' '], strip_tags((string) iconv('UTF-8', 'UTF-8//IGNORE', $s))), " \t\n-–—|");
        $text = '';
        foreach ($tr->blocks ?? [] as $b) {
            if (($b['type'] ?? '') === 'paragraph' && mb_strlen($p = $clean((string) $b['text'])) >= 40 && substr_count($p, ' ') >= 6) {
                $text = trim($text.' '.(preg_match('/[.!?…:]$/u', $p) ? $p : $p.'.'));
                if (mb_strlen($text) >= 120) {
                    break;
                }
            }
        }
        if (mb_strlen($text) < 70) {
            $topics = collect($tr->blocks ?? [])->where('type', 'heading')->pluck('text')
                ->merge($tr->page?->children?->where('status', 'published')->map(fn ($c) => $c->translations->first(fn ($x) => $x->locale === $tr->locale && $x->isPublic())?->title) ?? [])
                ->map(fn ($h) => $clean((string) $h))->filter(fn ($h) => $h !== '' && mb_strtolower($h) !== mb_strtolower($tr->title))->unique()->take(5);
            $base = $text !== '' ? $text : ($topics->isNotEmpty() ? $tr->title.': '.$topics->implode(', ').'.' : '');
            $text = trim($base.' '.__('site.desc_suffix'));
        }
        if (mb_strlen($text) <= 160) {
            return $text;
        }
        $cut = mb_substr($text, 0, 157);

        return rtrim(mb_substr($cut, 0, mb_strrpos($cut, ' ') ?: 157), ' ,;:–—').'…';
    }

    protected function breadcrumbs(Page $page, string $locale): array
    {
        $crumbs = [];
        for ($p = $page; $p; $p = $p->parent) {
            $t = $p->translation($locale);
            if ($t && $t->path !== '') {
                array_unshift($crumbs, ['name' => $t->title, 'url' => Locales::url($t->path, $locale)]);
            }
        }
        array_unshift($crumbs, ['name' => __('site.home'), 'url' => Locales::url('', $locale)]);

        return $crumbs;
    }

    // ------------------------------------------------------------------ data per template
    protected function mediaForBlocks(array $blocks): Collection
    {
        $ids = collect($blocks)->where('type', 'image')->pluck('media_id')->filter()->unique();

        return $ids->isEmpty() ? collect() : Media::whereIn('id', $ids)->get()->keyBy('id');
    }

    protected function pageData(Page $page): array
    {
        $children = $page->children()->published()->with('translations')->orderBy('sort')->orderBy('id')->get();
        $category = Category::where('page_id', $page->id)->first();
        if ($category) {
            $kids = $category->children()->where('show_in_menu', true)->with(['page.translations', 'translations'])->defaultOrder()->get();
            $children = $kids->map(fn ($c) => $c->page)->filter();
        }

        return ['subpages' => $children, 'category' => $category, 'quoteProduct' => self::productFor($page->translation('ro')?->path ?? '')];
    }

    /** Which product family to pre-select in the quote form when the visitor comes from a product page. */
    public static function productFor(string $roPath): ?string
    {
        foreach ([
            'usi-culisante' => 'sliding_doors', 'usi-' => 'entrance_doors', 'compartimentari' => 'glass_partitions',
            'sisteme-umbrire' => 'shading', 'automatizari' => 'automation_fire',
            'tamplarie-din-pvc' => 'pvc_windows', 'tamplarie-aluminiu' => 'alu_windows',
        ] as $needle => $key) {
            if (str_contains($roPath, $needle)) {
                return $key;
            }
        }

        return null;
    }

    protected function homeData(): array
    {
        $root = Category::whereIsRoot()->with('translations')->first();
        $top = $root ? $root->children()->where('show_in_menu', true)->with(['translations', 'page.translations', 'descendants'])->defaultOrder()->get() : collect();
        $featured = Project::published()->with(['translations', 'category.translations', 'media', 'cover'])
            ->orderByDesc('is_featured')->orderBy('needs_review')->orderBy('sort')->limit(6)->get();
        $slides = HomeSlides::get();

        // first content image of each category page -> card image
        $cardImages = [];
        foreach ($top as $c) {
            $blocks = $c->page?->translation('ro')?->blocks ?? [];
            $first = collect($blocks)->firstWhere('type', 'image');
            if ($first) {
                $cardImages[$c->id] = $first['media_id'];
            }
        }
        $systems = [];
        foreach (['salamander' => 'Salamander', 'aluprof' => 'Aluprof', 'reynaers' => 'Reynaers'] as $key => $brand) {
            $systems[$key] = PageTranslation::where('locale', app()->getLocale())
                ->where('title', 'like', $brand.'%')->whereHas('page', fn ($q) => $q->where('status', 'published'))
                ->orderBy('title')->get(['title', 'path']);
        }

        return [
            'hero' => $slides->first()['media'] ?? null,
            'slides' => $slides,
            'slideInterval' => HomeSlides::interval(),
            'categories' => $top,
            'cardMedia' => Media::whereIn('id', $cardImages)->get()->keyBy('id'),
            'cardImages' => $cardImages,
            'projects' => $featured,
            'systems' => $systems,
            'company' => fn ($k, $d = null) => Setting::get('company', $k, $d),
        ];
    }

    protected function portfolioData(): array
    {
        $projects = Project::published()->with(['translations', 'category.translations', 'media', 'cover'])
            ->orderBy('needs_review')->orderBy('sort')->get();
        $categories = ProjectCategory::with('translations')->orderBy('sort')->get()
            ->filter(fn ($c) => $projects->contains('project_category_id', $c->id));

        return ['projects' => $projects, 'categories' => $categories];
    }

    // ------------------------------------------------------------------ project page
    protected function project(string $slug, string $locale)
    {
        $project = Project::published()->whereHas('translations', fn ($q) => $q->where('slug', $slug))
            ->with(['translations', 'category.translations', 'media'])->first();
        abort_unless($project, 404);
        $t = $project->translation($locale);
        $translated = $t->locale === $locale; // otherwise the Romanian text is shown inside the localized site
        $alternates = [];
        foreach ($project->translations as $x) {
            if (in_array($x->locale, Locales::activeCodes(), true)) {
                $alternates[$x->locale] = $project->url($x->locale);
            }
        }
        $portfolio = PageTranslation::where('locale', $locale)->whereHas('page', fn ($q) => $q->where('template', 'portfolio'))->first()
            ?? PageTranslation::where('locale', Locales::default())->whereHas('page', fn ($q) => $q->where('template', 'portfolio'))->first();
        $seo = new Seo(
            title: ($t->meta_title ?: $t->title.' — '.__('site.portfolio')).' | Ferestre Partner',
            description: $t->meta_description ?: ($t->summary ?: __('site.project_auto_description', ['title' => $t->title, 'category' => $project->category?->name($locale)])),
            canonical: $translated ? $project->url($locale) : $project->url($t->locale), // no duplicate of the original
            alternates: $translated ? $alternates : [],
            indexable: ! $project->needs_review,
        );
        $seo->breadcrumbs = [
            ['name' => __('site.home'), 'url' => Locales::url('', $locale)],
            ['name' => $portfolio?->title ?? __('site.portfolio'), 'url' => Locales::url($portfolio?->path ?? 'portfolio-grid', $locale)],
            ['name' => $t->title, 'url' => $project->url($locale)],
        ];
        if ($cover = $project->coverImage()) {
            $seo->image = url($cover->fallbackUrl());
        }

        return view('site.project', compact('project', 't', 'seo', 'portfolio', 'translated'));
    }
}

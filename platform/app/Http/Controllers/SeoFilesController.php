<?php

namespace App\Http\Controllers;

use App\Models\GeoPage;
use App\Models\Page;
use App\Models\Project;
use App\Models\Setting;
use App\Support\Locales;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class SeoFilesController extends Controller
{
    public function robots(): Response
    {
        $lines = config('app.noindex')
            ? ['User-agent: *', 'Disallow: /']   // staging: never indexable
            : ['User-agent: *', 'Disallow: /admin', 'Disallow: /install', 'Disallow: /tableta', 'Disallow: /livewire', '', 'Sitemap: '.url('/sitemap.xml')];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** Multilingual sitemap with xhtml:link alternates and image entries. */
    public function sitemap(): Response
    {
        $active = Locales::activeCodes();
        $urls = [];
        Page::published()->where('is_indexable', true)->where('in_sitemap', true)->with(['translations', 'hero'])->get()
            ->each(function ($p) use (&$urls, $active) {
                $alts = $p->translations->whereIn('locale', $active)->filter->isPublic()->mapWithKeys(fn ($t) => [$t->locale => Locales::url($t->path, $t->locale)])->all();
                foreach ($alts as $loc => $u) {
                    $urls[] = ['loc' => $u, 'lastmod' => $p->updated_at, 'alts' => $alts, 'images' => []];
                }
            });
        Project::published()->where('needs_review', false)->with(['translations', 'media'])->get()
            ->each(function ($p) use (&$urls, $active) {
                $alts = $p->translations->whereIn('locale', $active)->mapWithKeys(fn ($t) => [$t->locale => $p->url($t->locale)])->all();
                $imgs = $p->media->take(20)->map(fn ($m) => url($m->fallbackUrl(1600)))->all();
                foreach ($alts as $u) {
                    $urls[] = ['loc' => $u, 'lastmod' => $p->updated_at, 'alts' => $alts, 'images' => $imgs];
                }
            });

        // service areas: the hub in every active language, local pages only when indexable
        $hub = collect($active)->mapWithKeys(fn ($l) => [$l => Locales::url(__('routes.areas', [], $l), $l)])->all();
        foreach ($hub as $u) {
            $urls[] = ['loc' => $u, 'lastmod' => null, 'alts' => $hub, 'images' => []];
        }
        GeoPage::published()->with(['translations', 'county', 'locality', 'service'])->get()
            ->each(function ($p) use (&$urls, $active) {
                $alts = $p->translations->whereIn('locale', $active)->filter(fn ($t) => $p->isIndexable($t->locale) && $p->url($t->locale))
                    ->mapWithKeys(fn ($t) => [$t->locale => $p->url($t->locale)])->all();
                foreach ($alts as $u) {
                    $urls[] = ['loc' => $u, 'lastmod' => $p->updated_at, 'alts' => $alts, 'images' => []];
                }
            });

        return response()->view('site.sitemap', ['urls' => $urls], 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * /llms.txt (brief §22, GEO/AEO): a plain Markdown map of the site for AI search tools, built only from the
     * verified company settings and the published, indexable pages — no claims that are not on the site.
     */
    public function llms(): Response
    {
        abort_if((bool) config('app.noindex'), 404); // staging is not for search engines of any kind
        $c = fn ($k) => Setting::get('company', $k);
        $ro = Locales::default();
        $lines = ['# '.($c('brand') ?: 'Ferestre Partner'), ''];
        $facts = array_filter([
            $c('legal_name') ? 'Firmă: '.$c('legal_name').($c('vat_id') ? ' (CUI '.$c('vat_id').')' : '') : null,
            $c('founded') ? 'Înființată: '.$c('founded') : null,
            ($c('street') || $c('city')) ? 'Showroom: '.trim(implode(', ', array_filter([$c('street'), $c('city'), $c('county') ? 'județul '.$c('county') : null, 'România'])), ', ') : null,
            $c('phone') ? 'Telefon: '.$c('phone') : null,
            $c('email') ? 'E-mail: '.$c('email') : null,
            is_array($c('hours')) && ($c('hours')[$ro] ?? null) ? 'Program: '.$c('hours')[$ro] : null,
        ]);
        $home = Page::published()->where('template', 'home')->with('translations')->first()?->translation($ro);
        if ($home?->meta_description) {
            $lines[] = '> '.$home->meta_description;
            $lines[] = '';
        }
        foreach ($facts as $f) {
            $lines[] = '- '.$f;
        }
        $pages = Page::published()->where('is_indexable', true)->with('translations')->get()
            ->map(fn ($p) => [$p, $p->translations->firstWhere('locale', $ro)])
            ->filter(fn ($x) => $x[1] && $x[1]->path !== '')
            ->sortBy(fn ($x) => $x[1]->path);
        $section = fn (string $title, $items) => $items->isEmpty() ? [] : array_merge(['', '## '.$title, ''], $items->map(function ($x) use ($ro) {
            [$p, $t] = $x;
            $desc = $t->meta_description ?: $t->excerpt;

            return '- ['.$t->title.']('.Locales::url($t->path, $ro).')'.($desc ? ': '.Str::limit(trim(preg_replace('/\s+/', ' ', $desc)), 160) : '');
        })->values()->all());
        $isProduct = fn ($x) => str_starts_with($x[1]->path, 'tamplarie') || str_starts_with($x[1]->path, 'produse-si-servicii') || str_starts_with($x[1]->path, 'usi-');
        $lines = array_merge($lines,
            $section('Produse și servicii', $pages->filter($isProduct)->filter(fn ($x) => substr_count($x[1]->path, '/') <= 1)),
            $section('Informații', $pages->reject($isProduct)),
        );
        $lines = array_merge($lines, ['', '## Zone deservite', '', '- ['.__('site.areas_title', [], $ro).']('.Locales::url(__('routes.areas', [], $ro), $ro).')']);
        GeoPage::published()->with(['translations', 'county', 'locality', 'service'])->get()
            ->filter(fn ($p) => $p->isIndexable($ro))
            ->each(function ($p) use (&$lines, $ro) {
                $lines[] = '- ['.$p->translation($ro)->title.']('.$p->url($ro).')';
            });
        $langs = Locales::active()->reject(fn ($l) => $l->code === $ro);
        if ($langs->isNotEmpty()) {
            $lines = array_merge($lines, ['', '## Alte limbi', ''], $langs->map(fn ($l) => '- ['.$l->native_name.']('.Locales::url('', $l->code).')')->all());
        }
        $lines = array_merge($lines, ['', '## Optional', '', '- [Sitemap]('.url('/sitemap.xml').')']);

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/markdown; charset=UTF-8', 'X-Robots-Tag' => 'noindex']);
    }
}

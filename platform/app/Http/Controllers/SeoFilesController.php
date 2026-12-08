<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Project;
use App\Support\Locales;
use Illuminate\Http\Response;

class SeoFilesController extends Controller
{
    public function robots(): Response
    {
        $lines = config('app.noindex')
            ? ['User-agent: *', 'Disallow: /']   // staging: never indexable
            : ['User-agent: *', 'Disallow: /admin', 'Disallow: /install', 'Disallow: /livewire', '', 'Sitemap: '.url('/sitemap.xml')];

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

        return response()->view('site.sitemap', ['urls' => $urls], 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}

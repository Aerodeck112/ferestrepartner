<?php

namespace App\Http\Controllers;

use App\Models\GeoCounty;
use App\Models\GeoLocality;
use App\Models\GeoPage;
use App\Models\GeoService;
use App\Models\Media;
use App\Models\Setting;
use App\Support\GeoSeo;
use App\Support\Locales;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Service areas (brief §20–21): /zone-deservite/ (map of Romania with the coverage per county) and the local pages
 * written by the team: /zone-deservite/{judet}/, /{judet}/{localitate}/, /{judet}/{serviciu}/, /{judet}/{localitate}/{serviciu}/.
 * A local page exists only if the team created and published it; there is no automatic page per place name.
 */
class GeoController extends Controller
{
    public function show(Request $request, string $locale, array $segments)
    {
        if ($segments === []) {
            return $this->hub($locale);
        }
        if (count($segments) > 3) {
            abort(404);
        }
        $county = GeoCounty::where('slug', $segments[0])->firstOrFail();
        $locality = null;
        $service = null;
        foreach (array_slice($segments, 1) as $i => $seg) {
            if ($i === 0 && ($l = GeoLocality::where('geo_county_id', $county->id)->where('slug', $seg)->first())) {
                $locality = $l;

                continue;
            }
            $service = GeoService::where('is_active', true)->get()->first(fn ($s) => $s->slug($locale) === $seg);
            if (! $service || $i < count($segments) - 2) {
                abort(404);
            }
        }
        $page = GeoPage::where('geo_county_id', $county->id)->where('geo_locality_id', $locality?->id)->where('geo_service_id', $service?->id)
            ->with(['translations', 'county', 'locality', 'service.page.translations', 'hero'])->first();
        $t = $page?->translations->firstWhere('locale', $locale);
        $preview = $request->user()?->can('content.manage');
        if (! $page || ! $t || ($page->status !== 'published' && ! $preview)) {
            abort(404);
        }

        return $this->local($page, $t, $locale);
    }

    protected function hub(string $locale)
    {
        $map = json_decode(file_get_contents(resource_path('data/romania-map.json')), true);
        $counties = GeoCounty::orderBy('name')->get()->keyBy('code');
        $pages = GeoPage::published()->with(['translations', 'county', 'locality', 'service'])->get()
            ->filter(fn ($p) => $p->translations->contains('locale', $locale) && $p->url($locale));
        $byCounty = $pages->groupBy('geo_county_id');

        $seo = new Seo(
            title: __('site.areas_title').' | Ferestre Partner',
            description: __('site.areas_description'),
            canonical: Locales::url(__('routes.areas'), $locale),
            alternates: Locales::active()->mapWithKeys(fn ($l) => [$l->code => Locales::url(__('routes.areas', [], $l->code), $l->code)])->all(),
        );
        $seo->breadcrumbs = [
            ['name' => __('site.home'), 'url' => Locales::url('', $locale)],
            ['name' => __('site.areas_title'), 'url' => $seo->canonical],
        ];

        return view('site.areas', compact('map', 'counties', 'byCounty', 'seo') + ['origin' => Setting::get('company', 'city') ?: 'Târgu Mureș']);
    }

    protected function local(GeoPage $page, $t, string $locale)
    {
        $alternates = [];
        foreach ($page->translations as $x) {
            if (in_array($x->locale, Locales::activeCodes(), true) && $page->url($x->locale)) {
                $alternates[$x->locale] = $page->url($x->locale);
            }
        }
        $seo = new Seo(
            title: ($t->meta_title ?: $t->title).' | Ferestre Partner',
            description: $t->meta_description ?: Str::limit((string) $t->intro, 155),
            canonical: $page->url($locale),
            alternates: $alternates,
            indexable: $page->isIndexable($locale),
        );
        $areas = Locales::url(__('routes.areas'), $locale);
        $seo->breadcrumbs = [['name' => __('site.home'), 'url' => Locales::url('', $locale)], ['name' => __('site.areas_title'), 'url' => $areas]];
        $parent = fn ($loc, $svc) => GeoPage::published()->where('geo_county_id', $page->geo_county_id)->where('geo_locality_id', $loc)->where('geo_service_id', $svc)->first();
        if (($page->locality || $page->service) && ($cp = $parent(null, null))) {
            $seo->breadcrumbs[] = ['name' => $page->county->name, 'url' => $cp->url($locale)];
        }
        if ($page->locality && $page->service && ($lp = $parent($page->geo_locality_id, null))) {
            $seo->breadcrumbs[] = ['name' => $page->locality->name, 'url' => $lp->url($locale)];
        }
        $seo->breadcrumbs[] = ['name' => $t->title, 'url' => $seo->canonical];

        $area = $page->locality
            ? ['@type' => 'City', 'name' => $page->locality->name, 'containedInPlace' => ['@type' => 'AdministrativeArea', 'name' => $page->county->name]]
            : ['@type' => 'AdministrativeArea', 'name' => $page->county->name];
        $seo->jsonld[] = array_filter([
            '@context' => 'https://schema.org', '@type' => 'Service',
            'name' => $t->title, 'serviceType' => $page->service?->name($locale) ?? $page->service?->label(),
            'provider' => ['@id' => url('/').'#organization'], 'areaServed' => $area, 'url' => $seo->canonical,
            'description' => $seo->description,
        ]);
        $faq = array_values(array_filter($t->faq ?? [], fn ($f) => filled($f['q'] ?? null) && filled($f['a'] ?? null)));
        if ($faq) { // the questions and answers are visible on the page
            $seo->jsonld[] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn ($f) => [
                '@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']],
            ], $faq)];
        }
        if ($page->hero) {
            $seo->image = url($page->hero->fallbackUrl());
        }

        $siblings = GeoPage::published()->where('geo_county_id', $page->geo_county_id)->where('id', '!=', $page->id)
            ->with(['translations', 'locality', 'service', 'county'])->get()
            ->filter(fn ($p) => $p->translations->contains('locale', $locale) && $p->url($locale));
        $lat = $page->locality?->lat ?? $page->county->lat;
        $lng = $page->locality?->lat ? $page->locality->lng : $page->county->lng;
        $mediaIds = collect($t->blocks ?? [])->where('type', 'image')->pluck('media_id')->filter();

        return view('site.area', [
            'page' => $page, 't' => $t, 'seo' => $seo, 'faq' => $faq,
            'projects' => GeoSeo::projects($page),
            'distance' => GeoSeo::distanceKm($lat, $lng),
            'origin' => Setting::get('company', 'city') ?: 'Târgu Mureș',
            'siblings' => $siblings,
            'servicePage' => $page->service?->page,
            'mediaMap' => $mediaIds->isEmpty() ? collect() : Media::whereIn('id', $mediaIds)->get()->keyBy('id'),
            'quoteQuery' => http_build_query(array_filter(['judet' => $page->county->name, 'localitate' => $page->locality?->name])),
        ]);
    }
}

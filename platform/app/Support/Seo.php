<?php

namespace App\Support;

use App\Models\GeoCounty;
use App\Models\Setting;

/** Per-request SEO data rendered by the layout (title, description, canonical, hreflang, robots, OG, JSON-LD). */
class Seo
{
    public array $breadcrumbs = [];

    public array $jsonld = [];

    public ?string $image = null;

    public function __construct(
        public string $title,
        public ?string $description = null,
        public ?string $canonical = null,
        public array $alternates = [],
        public bool $indexable = true,
    ) {
        $this->description = $description ? trim(preg_replace('/\s+/', ' ', $description)) : null;
    }

    public function robots(): string
    {
        $staging = (bool) config('app.noindex', false);

        return ($this->indexable && ! $staging) ? 'index, follow, max-image-preview:large' : 'noindex, follow';
    }

    /** hreflang list incl. x-default (default language) — only when 2+ versions exist. */
    public function hreflang(): array
    {
        if (count($this->alternates) < 2) {
            return [];
        }
        $out = [];
        foreach ($this->alternates as $code => $url) {
            $out[] = ['hreflang' => Locales::find($code)->hreflang ?? $code, 'href' => $url];
        }
        $default = $this->alternates[Locales::default()] ?? null;
        if ($default) {
            $out[] = ['hreflang' => 'x-default', 'href' => $default];
        }

        return $out;
    }

    public function breadcrumbJsonld(): ?array
    {
        if (count($this->breadcrumbs) < 2) {
            return null;
        }

        return [
            '@context' => 'https://schema.org', '@type' => 'BreadcrumbList',
            'itemListElement' => collect($this->breadcrumbs)->values()->map(fn ($c, $i) => [
                '@type' => 'ListItem', 'position' => $i + 1, 'name' => $c['name'], 'item' => $c['url'],
            ])->all(),
        ];
    }

    /** LocalBusiness built only from verified company settings (no invented ratings/prices). */
    /**
     * JobPosting for the "Carieră" page, built only from what the page says and the company settings:
     * the first heading is the job title, the page text its description; no salary or benefits are claimed.
     */
    public static function jobPosting(\App\Models\PageTranslation $tr): array
    {
        $c = fn ($k) => Setting::get('company', $k);
        $blocks = collect($tr->blocks ?? []);
        $text = $blocks->map(fn ($b) => match ($b['type'] ?? '') {
            'heading' => '<p><strong>'.e($b['text'] ?? '').'</strong></p>',
            'paragraph' => '<p>'.e(strip_tags($b['text'] ?? '')).'</p>',
            'list' => '<ul>'.collect($b['items'] ?? [])->map(fn ($i) => '<li>'.e(strip_tags(is_array($i) ? ($i['text'] ?? '') : $i)).'</li>')->implode('').'</ul>',
            default => '',
        })->implode('');
        $posted = ($tr->updated_at ?? now());

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => $blocks->firstWhere('type', 'heading')['text'] ?? $tr->title,
            'description' => $text ?: e($tr->title),
            'datePosted' => $posted->toDateString(),
            'directApply' => true,
            'hiringOrganization' => array_filter(['@type' => 'Organization', 'name' => $c('legal_name') ?: ($c('brand') ?: 'Ferestre Partner'),
                'sameAs' => url('/'), 'logo' => asset('images/logo-ferestre-partner.png')]),
            'jobLocation' => ['@type' => 'Place', 'address' => array_filter([
                '@type' => 'PostalAddress', 'streetAddress' => $c('street'), 'addressLocality' => $c('city'),
                'addressRegion' => $c('county'), 'postalCode' => $c('postal_code'), 'addressCountry' => $c('country') ?: 'RO',
            ])],
        ]);
    }

    public static function organization(): array
    {
        $c = fn ($k) => Setting::get('company', $k);
        $data = [
            '@context' => 'https://schema.org',
            '@type' => ['LocalBusiness', 'HomeAndConstructionBusiness'],
            '@id' => url('/').'#organization',
            'name' => $c('brand') ?: 'Ferestre Partner',
            'legalName' => $c('legal_name'),
            'url' => url('/'),
            'logo' => asset('images/logo-ferestre-partner.png'),
            'image' => asset('images/logo-ferestre-partner.png'),
            'telephone' => $c('phone'),
            'email' => $c('email'),
            'foundingDate' => (string) $c('founded'),
            'vatID' => $c('vat_id'),
            'address' => array_filter([
                '@type' => 'PostalAddress', 'streetAddress' => $c('street'), 'addressLocality' => $c('city'),
                'addressRegion' => $c('county'), 'postalCode' => $c('postal_code'), 'addressCountry' => $c('country'),
            ]),
            'openingHoursSpecification' => collect($c('opening_hours_spec') ?? [])->map(fn ($o) => [
                '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $o['days'], 'opens' => $o['opens'], 'closes' => $o['closes'],
            ])->all(),
            'sameAs' => array_values(array_filter([$c('facebook'), $c('instagram')])),
        ];
        // areas the team actually covers (Admin › SEO › Zone deservite); "on request" counties are not claimed
        try {
            $served = GeoCounty::whereIn('coverage', ['local', 'regular'])->orderBy('name')->get()
                ->map(fn ($g) => ['@type' => 'AdministrativeArea', 'name' => $g->code === 'B' ? 'București' : $g->name.' County'])->all();
        } catch (\Throwable) {
            $served = [];
        }
        if ($served) {
            $data['areaServed'] = $served;
        }
        if ($c('geo_lat') && $c('geo_lng')) {
            $data['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => $c('geo_lat'), 'longitude' => $c('geo_lng')];
        }

        return array_filter($data, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    public static function website(): array
    {
        return [
            '@context' => 'https://schema.org', '@type' => 'WebSite', '@id' => url('/').'#website',
            'url' => url('/'), 'name' => 'Ferestre Partner', 'inLanguage' => Locales::activeCodes(),
            'publisher' => ['@id' => url('/').'#organization'],
        ];
    }
}

<?php

namespace App\Support;

use App\Models\GeoCounty;
use App\Models\GeoPage;
use App\Models\GeoPageTranslation;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Rules of the Geographic SEO Manager (brief §21):
 *  - a local page must say something of its own: at least MIN_WORDS words written for it (intro, content, travel and
 *    installation, FAQ), at least MIN_FAQ questions, travel information filled in;
 *  - it must not be a copy of another local page with the place name changed (word 5-gram overlap ≥ MAX_OVERLAP);
 *  - otherwise it can be published only as „noindex” (useful for visitors and ads, invisible to Google).
 */
class GeoSeo
{
    public const MIN_WORDS = 300;

    public const MIN_FAQ = 2;

    public const MAX_OVERLAP = 0.5;

    /** The words written for this page, in one language (place names stay: they are part of the text). */
    public static function text(?GeoPageTranslation $t): string
    {
        if (! $t) {
            return '';
        }
        $parts = [$t->intro, $t->travel_info];
        foreach ($t->blocks ?? [] as $b) {
            $parts[] = $b['text'] ?? null;
            foreach ((array) ($b['items'] ?? []) as $item) {
                $parts[] = is_array($item) ? ($item['q'] ?? '').' '.($item['a'] ?? '') : $item;
            }
        }
        foreach ($t->faq ?? [] as $f) {
            $parts[] = ($f['q'] ?? '').' '.($f['a'] ?? '');
        }

        return trim(preg_replace('/\s+/u', ' ', strip_tags(implode(' ', array_filter($parts)))));
    }

    public static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($text), $m);

        return $m[0];
    }

    /** Share of this text's 5-word sequences that also appear in the other text, with both place names removed. */
    public static function overlap(string $a, string $b, array $placesA = [], array $placesB = []): float
    {
        $strip = fn (string $s, array $places) => self::words(str_ireplace(array_filter($places), ' ', $s));
        $shingles = function (array $w) {
            $out = [];
            for ($i = 0; $i + 5 <= count($w); $i++) {
                $out[implode(' ', array_slice($w, $i, 5))] = true;
            }

            return $out;
        };
        $sa = $shingles($strip($a, $placesA));
        $sb = $shingles($strip($b, $placesB));
        if (! $sa || ! $sb) {
            return 0.0;
        }

        return count(array_intersect_key($sa, $sb)) / count($sa);
    }

    public static function places(GeoPage $p): array
    {
        return array_filter([$p->locality?->name, $p->county->name, $p->county->seat]);
    }

    /** @return string[] human-readable problems; [] = may be indexed */
    public static function qualityIssues(GeoPage $page, string $locale): array
    {
        $page->loadMissing(['translations', 'county', 'locality', 'service']);
        $t = $page->translations->firstWhere('locale', $locale);
        if (! $t) {
            return ['Nu există text în această limbă.'];
        }
        $issues = [];
        $text = self::text($t);
        $n = count(self::words($text));
        if ($n < self::MIN_WORDS) {
            $issues[] = "Text propriu prea scurt: $n cuvinte din minimum ".self::MIN_WORDS.'.';
        }
        if (count(array_filter($t->faq ?? [], fn ($f) => filled($f['q'] ?? null) && filled($f['a'] ?? null))) < self::MIN_FAQ) {
            $issues[] = 'Adaugă cel puțin '.self::MIN_FAQ.' întrebări frecvente specifice zonei.';
        }
        if (blank($t->travel_info)) {
            $issues[] = 'Completează informațiile despre deplasare și montaj în zonă.';
        }
        if (blank($t->meta_description)) {
            $issues[] = 'Lipsește descrierea pentru Google.';
        }
        if ($page->service && ! $page->service->slug($locale)) {
            $issues[] = 'Serviciul nu are adresă în această limbă (Servicii locale).';
        }
        if ($dup = self::closestDuplicate($page, $locale, $text)) {
            $issues[] = sprintf('Textul seamănă %d%% cu „%s” — scrie conținut specific zonei.', round($dup['overlap'] * 100), $dup['title']);
        }

        return $issues;
    }

    public static function closestDuplicate(GeoPage $page, string $locale, ?string $text = null): ?array
    {
        $text ??= self::text($page->translation($locale));
        $best = null;
        $others = GeoPageTranslation::where('locale', $locale)->where('geo_page_id', '!=', $page->id ?? 0)
            ->with('geoPage.county', 'geoPage.locality')->get();
        foreach ($others as $o) {
            if (! $o->geoPage) {
                continue;
            }
            $ov = self::overlap($text, self::text($o), self::places($page), self::places($o->geoPage));
            if ($ov >= self::MAX_OVERLAP && (! $best || $ov > $best['overlap'])) {
                $best = ['overlap' => $ov, 'title' => $o->title, 'id' => $o->geo_page_id];
            }
        }

        return $best;
    }

    // ------------------------------------------------------------------ real data shown on local pages

    /** Showroom position: company settings, else the seat of the company's county (approximate). */
    public static function origin(): ?array
    {
        $lat = Setting::get('company', 'geo_lat');
        $lng = Setting::get('company', 'geo_lng');
        if ($lat && $lng) {
            return [(float) $lat, (float) $lng];
        }
        $c = GeoCounty::where('name', Setting::get('company', 'county') ?: 'Mureș')->first();

        return $c?->lat ? [$c->lat, $c->lng] : null;
    }

    /** Straight-line distance in km from the showroom, rounded to 10 km (null for the showroom's own area). */
    public static function distanceKm(?float $lat, ?float $lng): ?int
    {
        $o = self::origin();
        if (! $o || $lat === null || $lng === null) {
            return null;
        }
        $r = 6371;
        $dLat = deg2rad($lat - $o[0]);
        $dLng = deg2rad($lng - $o[1]);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($o[0])) * cos(deg2rad($lat)) * sin($dLng / 2) ** 2;
        $km = 2 * $r * asin(min(1, sqrt($a)));

        return $km < 15 ? null : (int) (round($km / 10) * 10);
    }

    /** Portfolio projects whose county (or locality) matches the page. */
    public static function projects(GeoPage $page, int $limit = 6): Collection
    {
        $names = array_unique([$page->county->name, Str::ascii($page->county->name)]);

        return Project::published()->with(['translations', 'category.translations', 'media', 'cover'])
            ->where(fn ($q) => $q->whereIn('county', $names)->when($page->locality, fn ($q) => $q->orWhere('locality', $page->locality->name)))
            ->orderBy('needs_review')->orderBy('sort')->limit($limit)->get();
    }

    /** Requests received from a county in the last 12 months (demand signal for the editor; never shown publicly). */
    public static function demand(): array
    {
        return Lead::where('status', '!=', 'spam')->where('created_at', '>=', now()->subYear())
            ->whereNotNull('county')->selectRaw('county, count(*) as n')->groupBy('county')->pluck('n', 'county')
            ->mapWithKeys(fn ($n, $county) => [Str::slug($county) => $n])
            ->reduce(function ($carry, $n, $slug) {
                $carry[$slug] = ($carry[$slug] ?? 0) + $n;

                return $carry;
            }, []);
    }
}

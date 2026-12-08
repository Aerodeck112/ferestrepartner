<?php

namespace App\Services\Prospecting;

use App\Models\GeoLocality;
use App\Models\Prospect;
use App\Models\ProspectSearch;
use App\Support\AiSettings;
use App\Support\Configurator;
use App\Support\Prospecting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Google Places API (New) Text Search for firms of one partner category in a place (brief §15).
 * Only the fields we need are requested (field mask). Under the Places terms, the place ID may be kept indefinitely;
 * the rest stays only until a person confirms it on an official source, or for at most 30 days (fp:prospects-prune).
 * Coordinates are not requested: the map places firms by our own county data.
 */
class PlacesSearch
{
    public const FIELDS = ['places.id', 'places.displayName', 'places.formattedAddress', 'places.addressComponents', 'places.websiteUri',
        'places.nationalPhoneNumber', 'places.internationalPhoneNumber', 'places.businessStatus', 'places.googleMapsUri',
        'places.primaryTypeDisplayName', 'nextPageToken'];

    public static function available(): bool
    {
        return filled(AiSettings::placesKey());
    }

    /** The text sent to Google, e.g. "dezvoltator imobiliar în Târgu Mureș, județul Mureș, România". */
    public static function query(array $p): string
    {
        $ro = ($p['country'] ?? 'RO') === 'RO';
        $cat = Prospecting::CATEGORIES[$p['category']] ?? Prospecting::CATEGORIES['builder'];
        $what = trim($cat[$ro ? 'ro' : 'en'].' '.trim((string) ($p['keyword'] ?? '')));
        $where = $ro
            ? implode(', ', array_filter([$p['city'] ?? null, filled($p['county'] ?? null) ? 'județul '.$p['county'] : null, 'România']))
            : implode(', ', array_filter([$p['city'] ?? null, $p['county'] ?? null, Configurator::countryName($p['country'], 'en')]));

        return Str::limit($what.($ro ? ' în ' : ' in ').$where, 250, '');
    }

    public function run(array $p, Dedupe $dedupe = new Dedupe): ProspectSearch
    {
        $p['country'] = strtoupper($p['country'] ?? 'RO');
        $max = in_array((int) ($p['max'] ?? 20), [20, 40, 60], true) ? (int) $p['max'] : 20;
        $query = self::query($p);
        $search = new ProspectSearch(['user_id' => auth()->id(), 'provider' => 'google_places', 'query' => $query, 'params' => $p]);
        $key = (string) AiSettings::placesKey();
        if ($key === '') {
            $search->fill(['ok' => false, 'error' => 'Lipsește cheia Google Places.'])->save();

            return $search;
        }

        $body = ['textQuery' => $query, 'languageCode' => $p['country'] === 'RO' ? 'ro' : 'en', 'regionCode' => strtolower($p['country']), 'pageSize' => 20];
        if (($center = $this->center($p)) && ($radius = (int) ($p['radius'] ?? 0)) > 0) {
            $body['locationBias'] = ['circle' => ['center' => ['latitude' => $center[0], 'longitude' => $center[1]], 'radius' => min(50000, $radius * 1000)]];
        }

        $places = [];
        $token = null;
        try {
            do {
                $res = Http::timeout(30)->acceptJson()
                    ->withHeaders(['X-Goog-Api-Key' => $key, 'X-Goog-FieldMask' => implode(',', self::FIELDS)])
                    ->post(config('ai.google_places.endpoint'), $token ? $body + ['pageToken' => $token] : $body);
                $search->requests++;
                if (! $res->successful()) {
                    $msg = $res->json('error.message') ?: 'HTTP '.$res->status();
                    throw new \RuntimeException(str_replace($key, '***', (string) $msg));
                }
                array_push($places, ...(array) $res->json('places', []));
                $token = $res->json('nextPageToken');
            } while ($token && count($places) < $max);
        } catch (\Throwable $e) {
            $search->fill(['ok' => false, 'error' => Str::limit(str_replace($key, '***', $e->getMessage()), 290)]);
        }

        $search->found = count($places);
        $days = Prospecting::googleRetentionDays();
        foreach (array_slice($places, 0, $max) as $pl) {
            $a = $this->attributes($pl, $p);
            if (! $a) {
                continue;
            }
            if (($pl['businessStatus'] ?? null) === 'CLOSED_PERMANENTLY') {
                $search->excluded++;

                continue;
            }
            $known = $dedupe->find($a);
            if ($known['excluded']) {
                $search->excluded++;
            } elseif ($known['company']) {
                $search->in_crm++;
            } elseif ($known['prospect']) {
                $search->known++;
            } else {
                $prospect = Prospect::create($a + ['google_content' => true, 'google_expires_at' => now()->addDays($days),
                    'status' => 'new', 'created_by' => auth()->id()]);
                $prospect->log('found', 'Găsită în Google Places la căutarea „'.$query.'”.', 'info', ['search' => $query]);
                $search->added++;
            }
        }
        $search->save();

        return $search;
    }

    /** A Google place → prospect attributes (null when the answer is unusable). */
    public function attributes(array $pl, array $p): ?array
    {
        $name = trim((string) ($pl['displayName']['text'] ?? ''));
        if ($name === '' || blank($pl['id'] ?? null)) {
            return null;
        }
        $part = function (string $type, string $form = 'longText') use ($pl) {
            foreach ((array) ($pl['addressComponents'] ?? []) as $c) {
                if (in_array($type, (array) ($c['types'] ?? []), true)) {
                    return $c[$form] ?? null;
                }
            }

            return null;
        };
        $country = strtoupper((string) ($part('country', 'shortText') ?: $p['country']));
        $county = $part('administrative_area_level_1');

        return [
            'name' => Str::limit($name, 190, ''),
            'category' => $p['category'],
            'country' => strlen($country) === 2 ? $country : $p['country'],
            'county' => $country === 'RO' ? Prospecting::county($county) : $county,
            'city' => Str::limit((string) ($part('locality') ?: $part('postal_town') ?: $part('administrative_area_level_2') ?: ($p['city'] ?? '')), 96, '') ?: null,
            'address' => Str::limit((string) ($pl['formattedAddress'] ?? ''), 255, '') ?: null,
            'website' => Str::limit((string) ($pl['websiteUri'] ?? ''), 255, '') ?: null,
            'phone' => ($country === 'RO' ? ($pl['nationalPhoneNumber'] ?? null) : null) ?: ($pl['internationalPhoneNumber'] ?? null),
            'activity' => Str::limit((string) ($pl['primaryTypeDisplayName']['text'] ?? ''), 190, '') ?: null,
            'business_status' => $pl['businessStatus'] ?? null,
            'source' => 'google_places',
            'source_ref' => (string) $pl['id'],
            'source_url' => Str::limit((string) ($pl['googleMapsUri'] ?? ''), 500, '') ?: null,
        ];
    }

    /** Search centre for the radius: the town (our own coordinates), else the county seat. */
    protected function center(array $p): ?array
    {
        if ($p['country'] !== 'RO' || blank($p['county'] ?? null)) {
            return null;
        }
        $county = Prospecting::counties()[Prospecting::county($p['county'])] ?? null;
        if (filled($p['city'] ?? null)) {
            $town = GeoLocality::whereNotNull('lat')->where('name', $p['city'])
                ->whereHas('county', fn ($q) => $q->where('code', $county['code'] ?? ''))->first();
            if ($town) {
                return [$town->lat, $town->lng];
            }
        }

        return $county && $county['lat'] ? [$county['lat'], $county['lng']] : null;
    }
}

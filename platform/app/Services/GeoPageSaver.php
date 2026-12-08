<?php

namespace App\Services;

use App\Models\GeoPage;
use App\Support\Locales;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Admin form ⇄ geo page + translations (blocks reuse the content-page builder). */
class GeoPageSaver
{
    public const BASE = ['geo_county_id', 'geo_locality_id', 'geo_service_id', 'status', 'is_indexable', 'hero_media_id'];

    public const TR = ['title', 'intro', 'blocks', 'travel_info', 'faq', 'meta_title', 'meta_description'];

    public function __construct(protected PageSaver $pages) {}

    public function fill(GeoPage $page): array
    {
        $data = $page->only(self::BASE);
        foreach ($page->translations as $t) {
            $row = $t->only(self::TR);
            $row['blocks'] = PageSaver::toBuilder($t->blocks ?? []);
            $data['tr'][$t->locale] = $row;
        }

        return $data;
    }

    public function save(GeoPage $page, array $data): GeoPage
    {
        $base = array_intersect_key($data, array_flip(self::BASE));
        $base['geo_locality_id'] = $base['geo_locality_id'] ?? null ?: null;
        $base['geo_service_id'] = $base['geo_service_id'] ?? null ?: null;
        $dup = GeoPage::withTrashed()->where('geo_county_id', $base['geo_county_id'])->where('geo_locality_id', $base['geo_locality_id'])
            ->where('geo_service_id', $base['geo_service_id'])->when($page->exists, fn ($q) => $q->where('id', '!=', $page->id))->first();
        if ($dup) {
            throw ValidationException::withMessages(['data.geo_service_id' => 'Există deja o pagină pentru această zonă și acest serviciu'.($dup->trashed() ? ' (ștearsă — restaureaz-o din listă).' : '.')]);
        }
        if (blank($data['tr'][Locales::default()]['title'] ?? null)) {
            throw ValidationException::withMessages(['data.tr.'.Locales::default().'.title' => 'Titlul în română este obligatoriu.']);
        }

        return DB::transaction(function () use ($page, $base, $data) {
            $page->fill($base)->save();
            foreach ($data['tr'] ?? [] as $locale => $f) {
                if (blank($f['title'] ?? null)) {
                    if ($locale !== Locales::default()) {
                        $page->translations()->where('locale', $locale)->delete();
                    }

                    continue;
                }
                $f = array_intersect_key($f, array_flip(self::TR));
                $f['blocks'] = $this->pages->fromBuilder($f['blocks'] ?? []);
                $f['faq'] = array_values(array_filter(array_map(fn ($x) => ['q' => trim((string) ($x['q'] ?? '')), 'a' => trim((string) ($x['a'] ?? ''))], (array) ($f['faq'] ?? [])),
                    fn ($x) => $x['q'] !== '' && $x['a'] !== ''));
                foreach (['title', 'intro', 'travel_info', 'meta_title', 'meta_description'] as $k) {
                    $f[$k] = isset($f[$k]) ? (trim((string) $f[$k]) ?: null) : null;
                }
                $page->saveTranslation($locale, $f);
            }

            return $page->refresh();
        });
    }
}

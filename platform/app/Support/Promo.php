<?php

namespace App\Support;

use App\Models\Media;
use App\Models\PageTranslation;
use App\Models\Setting;

/**
 * The popup shown when a visitor enters the site (Conținut › Popup site). One message at a time, Romanian pages only,
 * once per visitor until the text changes or the chosen number of days passes. Its texts come from the company's own
 * product page: no prices or promises are added.
 */
class Promo
{
    public const DEFAULTS = [
        'enabled' => true,
        'title' => 'Jaluzele interioare din lemn, bambus sau aluminiu',
        'text' => 'Reglezi ușor lumina și intimitatea, în culori uni sau nuanțe de lemn, cu lamele de 25, 35, 50 sau 65 mm. Vino să le vezi pe viu în showroom.',
        'button' => 'Vezi jaluzelele',
        'link' => 'jaluzele-interioare',
        'quote' => true,
        'media' => [],
        'delay' => 4,
        'days' => 7,
        'version' => 1,
    ];

    /** Default photos: the interior blinds from the showroom set. */
    public const DEFAULT_PHOTOS = ['08-jaluzea-lamele-detaliu', '09-jaluzea-lamele-maro'];

    public static function settings(): array
    {
        $s = [];
        foreach (self::DEFAULTS as $k => $v) {
            $s[$k] = Setting::get('promo', $k) ?? $v;
        }
        if (Setting::get('promo', 'media') === null) {   // not chosen yet in the panel
            $s['media'] = Media::whereIn('original_name', array_map(fn ($n) => $n.'.jpg', self::DEFAULT_PHOTOS))
                ->orderBy('original_name')->pluck('id')->all();
        }

        return $s;
    }

    /** What the page shows, or null: off, another language, or the visitor is already on the page it advertises. */
    public static function forPage(string $locale, ?string $currentPath): ?array
    {
        try {
            $s = self::settings();
        } catch (\Throwable) {
            return null;
        }
        if (! $s['enabled'] || $locale !== 'ro' || blank($s['title'])) {
            return null;
        }
        $path = trim((string) $s['link'], '/');
        if ($currentPath !== null && trim($currentPath, '/') === $path) {
            return null;
        }
        $target = $path === '' ? null : PageTranslation::where('locale', 'ro')->where('path', $path)->first();
        if ($path !== '' && (! $target || ! $target->isPublic() || $target->page?->status !== 'published')) {
            return null;   // never advertise a page visitors cannot open
        }
        $media = Media::whereIn('id', (array) $s['media'])->get()->sortBy(fn ($m) => array_search($m->id, (array) $s['media']))->values();

        return $s + ['url' => $target ? Locales::url($target->path, 'ro') : null, 'photos' => $media];
    }
}

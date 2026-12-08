<?php

namespace App\Support;

use App\Models\Language;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/** Central access to configured languages (cached; safe before installation). */
class Locales
{
    public static function all(): Collection
    {
        return Cache::rememberForever('fp.languages', function () {
            if (! static::tableReady()) {
                return collect([(object) ['code' => 'ro', 'name' => 'Romanian', 'native_name' => 'Română', 'hreflang' => 'ro-RO', 'url_prefix' => null, 'is_default' => true, 'is_active' => true]]);
            }

            return Language::orderBy('sort')->get();
        });
    }

    public static function active(): Collection
    {
        return static::all()->where('is_active', true)->values();
    }

    public static function activeCodes(): array
    {
        return static::active()->pluck('code')->all();
    }

    public static function default(): string
    {
        return static::all()->firstWhere('is_default', true)->code ?? config('app.fallback_locale', 'ro');
    }

    public static function find(string $code): ?object
    {
        return static::all()->firstWhere('code', $code);
    }

    /** Prefix-aware URL for a path in a locale: ro -> /x/y/, en -> /en/x/y/ */
    public static function url(string $path, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $path = trim($path, '/');
        $prefix = $locale === static::default() ? '' : '/'.(static::find($locale)->url_prefix ?? $locale);

        // url() strips trailing slashes; the site keeps the WordPress-style trailing slash on every page URL
        return rtrim(url('/'), '/').$prefix.($path === '' ? '/' : '/'.$path.'/');
    }

    public static function flush(): void
    {
        Cache::forget('fp.languages');
    }

    protected static function tableReady(): bool
    {
        try {
            return Schema::hasTable('languages');
        } catch (\Throwable) {
            return false;
        }
    }
}

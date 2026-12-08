<?php

namespace App\Support;

use App\Models\UiTranslation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Interface texts (menus, forms, system messages, e-mails) live in lang/<locale>/<group>.php. The team edits them in
 * Admin › Traduceri › Texte interfață; edits are stored as database overrides, so an update of the code never
 * overwrites them and a new language can be completed without touching files.
 */
class UiStrings
{
    /** Groups shown in the editor (routes are URL segments and are managed with the pages). */
    public const GROUPS = ['site' => 'Site (meniuri, butoane, mesaje)', 'forms' => 'Formulare și e-mailuri', 'configurator' => 'Configurator', 'assistant' => 'Asistent Partner AI'];

    public static function overrides(string $locale): array
    {
        return Cache::rememberForever("fp.ui.$locale", function () use ($locale) {
            try {
                if (! Schema::hasTable('ui_translations')) {
                    return [];
                }
            } catch (\Throwable) {
                return [];
            }
            $out = [];
            foreach (UiTranslation::where('locale', $locale)->get(['group', 'key', 'value']) as $r) {
                $out[$r->group][$r->key] = $r->value;
            }

            return $out;
        });
    }

    public static function flush(string $locale): void
    {
        Cache::forget("fp.ui.$locale");
        app('translator')->setLoaded([]);
    }

    /** The texts of a group as shipped in the code (flat "a.b" keys); null when the file does not exist. */
    public static function file(string $locale, string $group): array
    {
        $path = lang_path("$locale/$group.php");

        return is_file($path) ? Arr::dot((array) require $path) : [];
    }

    /** Every key of the Romanian source with the source text, the file text and the admin override for $locale. */
    public static function rows(string $locale): array
    {
        $rows = [];
        $over = self::overrides($locale);
        foreach (array_keys(self::GROUPS) as $group) {
            $file = self::file($locale, $group);
            foreach (self::file(Locales::default(), $group) as $key => $source) {
                if (! is_string($source)) {
                    continue;
                }
                // plural forms (one/few/other) differ per language: "few" does not exist in English
                if (preg_match('/^(.+)\.(zero|one|two|few|many|other)$/', $key, $m) && ! array_key_exists($key, $file)
                    && collect(array_keys($file))->contains(fn ($k) => str_starts_with($k, $m[1].'.'))) {
                    continue;
                }
                $value = $over[$group][$key] ?? null;
                $rows["$group:$key"] = [
                    'id' => "$group:$key", 'group' => $group, 'key' => $key, 'source' => $source,
                    'file' => is_string($file[$key] ?? null) ? $file[$key] : null,
                    'override' => $value,
                    'value' => $value ?? (is_string($file[$key] ?? null) ? $file[$key] : null),
                ];
            }
        }

        return $rows;
    }

    /** [translated, total] for the coverage cards. */
    public static function coverage(string $locale): array
    {
        $rows = self::rows($locale);

        return [count(array_filter($rows, fn ($r) => filled($r['value']))), count($rows)];
    }

    /** Placeholders (":name") of the source that the translation lost. */
    public static function missingPlaceholders(string $source, string $value): array
    {
        preg_match_all('/:([a-z_]+)/i', $source, $a);
        preg_match_all('/:([a-z_]+)/i', $value, $b);

        return array_values(array_diff(array_unique($a[1]), $b[1]));
    }
}

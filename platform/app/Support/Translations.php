<?php

namespace App\Support;

use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\TranslationTerm;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Translation workflow helpers (brief §16).
 *  - States: draft (not public) → review (public, waiting for a native check) → approved.
 *  - "Outdated": the Romanian source changed after the translation was last written (hash comparison).
 *  - Translatable texts of a page = title, SEO fields, excerpt and the text fields of its blocks.
 */
class Translations
{
    public const STATES = ['draft' => 'Ciornă', 'review' => 'De revizuit', 'approved' => 'Aprobată'];

    /** Explained once, used in the editor and the manager. */
    public const STATES_HELP = 'Ciornă = nu apare pe site. De revizuit = apare pe site, dar textul trebuie verificat de un vorbitor nativ. Aprobată = verificată.';

    public const CONTENT_FIELDS = ['title', 'excerpt', 'blocks', 'meta_title', 'meta_description'];

    /** Text fields of each block type that are translated (links, media and video ids are not). */
    public const BLOCK_TEXT = ['heading' => ['text'], 'paragraph' => ['text'], 'list' => ['items'], 'faq' => ['items'], 'image' => ['alt'], 'button' => ['text'], 'video' => ['title']];

    public static function hashOf(array $row): string
    {
        $blocks = $row['blocks'] ?? [];
        if (is_string($blocks)) {
            $blocks = json_decode($blocks, true) ?: [];
        }
        $parts = [];
        foreach (self::CONTENT_FIELDS as $f) {
            $parts[$f] = $f === 'blocks' ? $blocks : trim((string) ($row[$f] ?? ''));
        }

        return sha1(json_encode($parts, JSON_UNESCAPED_UNICODE));
    }

    public static function isOutdated(?PageTranslation $t, ?PageTranslation $source): bool
    {
        return $t && $source && $t->locale !== $source->locale && $t->source_hash !== $source->content_hash;
    }

    /** missing | draft | review | approved | outdated (review/approved written against an older Romanian text). */
    public static function state(Page $page, string $locale): string
    {
        $t = $page->translations->firstWhere('locale', $locale);
        if (! $t) {
            return 'missing';
        }
        if ($t->status !== 'draft' && self::isOutdated($t, $page->translations->firstWhere('locale', Locales::default()))) {
            return 'outdated';
        }

        return in_array($t->status, ['draft', 'review', 'approved'], true) ? $t->status : 'review';
    }

    /** Flat list of translatable texts: [key => text], keys like "title", "blocks.3.text", "blocks.5.items.2". */
    public static function texts(?PageTranslation $t): array
    {
        if (! $t) {
            return [];
        }
        $out = [];
        foreach (['title', 'meta_title', 'meta_description', 'excerpt'] as $f) {
            $out[$f] = (string) $t->{$f};
        }
        foreach (array_values($t->blocks ?? []) as $i => $b) {
            foreach (self::BLOCK_TEXT[$b['type'] ?? ''] ?? [] as $f) {
                if ($f === 'items') {
                    foreach (array_values((array) ($b['items'] ?? [])) as $j => $item) {
                        if (is_array($item)) { // FAQ: question + answer
                            $out["blocks.$i.items.$j.q"] = (string) ($item['q'] ?? '');
                            $out["blocks.$i.items.$j.a"] = (string) ($item['a'] ?? '');
                        } else {
                            $out["blocks.$i.items.$j"] = (string) $item;
                        }
                    }
                } else {
                    $out["blocks.$i.$f"] = (string) ($b[$f] ?? '');
                }
            }
        }

        return $out;
    }

    /** Same block types in the same order: block texts can be matched one to one. */
    public static function sameStructure(?array $a, ?array $b): bool
    {
        $shape = fn ($blocks) => array_map(fn ($x) => ($x['type'] ?? '').(in_array($x['type'] ?? '', ['list', 'faq'], true) ? ':'.count((array) ($x['items'] ?? [])) : ''), array_values($blocks ?? []));

        return $shape($a) === $shape($b);
    }

    /** Applies texts (same keys as texts()) onto a block list; returns the new blocks. */
    public static function applyBlockTexts(array $blocks, array $texts): array
    {
        $blocks = array_values($blocks);
        foreach ($texts as $key => $value) {
            if (! str_starts_with($key, 'blocks.') || blank($value)) {
                continue;
            }
            $p = explode('.', $key);
            if (! isset($blocks[(int) $p[1]])) {
                continue;
            }
            if (($p[2] ?? '') === 'items') {
                $items = array_values((array) ($blocks[(int) $p[1]]['items'] ?? []));
                if (isset($p[4])) { // FAQ q / a
                    $items[(int) $p[3]][$p[4]] = trim($value);
                } else {
                    $items[(int) ($p[3] ?? 0)] = trim($value);
                }
                $blocks[(int) $p[1]]['items'] = $items;
            } else {
                $blocks[(int) $p[1]][$p[2]] = trim($value);
            }
        }

        return $blocks;
    }

    // ------------------------------------------------------------------ technical dictionary

    public static function terms(): Collection
    {
        return Cache::remember('fp.terms', 600, fn () => TranslationTerm::orderByRaw('CHAR_LENGTH(term) DESC')->get());
    }

    public static function flushTerms(): void
    {
        Cache::forget('fp.terms');
    }

    protected static function norm(string $s): string
    {
        return ' '.Str::lower(Str::ascii(preg_replace('/\s+/u', ' ', strip_tags($s)))).' ';
    }

    protected static function contains(string $haystackNorm, string $needle): bool
    {
        $n = trim(self::norm($needle));

        return $n !== '' && preg_match('/(?<![a-z0-9])'.preg_quote($n, '/').'/', $haystackNorm) === 1;
    }

    /** Dictionary terms present in a Romanian text, with the expected equivalent in $locale. */
    public static function termsIn(string $roText, string $locale): array
    {
        $hay = self::norm($roText);
        $out = [];
        foreach (self::terms() as $term) {
            if (! self::contains($hay, $term->term)) {
                continue;
            }
            $out[] = [
                'term' => $term->term,
                'expected' => $term->do_not_translate ? $term->term : ($term->translations[$locale] ?? null),
                'approved' => $term->status === 'approved',
                'keep' => $term->do_not_translate,
                'notes' => $term->notes,
            ];
        }

        return $out;
    }

    /** Approved dictionary terms used in the Romanian page whose expected equivalent is absent from the translation. */
    public static function terminologyIssues(?PageTranslation $source, ?PageTranslation $t): array
    {
        if (! $source || ! $t || $t->locale === $source->locale) {
            return [];
        }
        $target = self::norm(implode(' ', self::texts($t)));
        $issues = [];
        foreach (self::termsIn(implode(' ', self::texts($source)), $t->locale) as $x) {
            if ($x['approved'] && filled($x['expected'])) {
                $alts = array_map('trim', explode('|', $x['expected'])); // "sliding door|sliding doors"
                if (! collect($alts)->contains(fn ($a) => self::contains($target, $a))) {
                    $issues[] = $x;
                }
            }
        }

        return $issues;
    }
}

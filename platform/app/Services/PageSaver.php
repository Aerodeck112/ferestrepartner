<?php

namespace App\Services;

use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Redirect;
use App\Support\Locales;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Maps the admin page editor to the database.
 *  - Blocks are stored flat ({type, ...fields}); the Filament Builder works with {type, data}.
 *  - The full path of a translation = parent path (same language) + own slug, unique per language.
 *  - When a published URL changes (own slug, parent, or a parent's slug), a 301 from the old URL is created and the
 *    whole subtree is re-pathed, so no indexed URL breaks. A redirect whose source is the new URL is removed.
 */
class PageSaver
{
    public const TR_FIELDS = ['title', 'slug', 'excerpt', 'blocks', 'meta_title', 'meta_description', 'status'];

    public const BASE_FIELDS = ['parent_id', 'template', 'status', 'published_at', 'is_indexable', 'in_sitemap', 'sort'];

    /** Templates that are part of the site's structure: they cannot be deleted and their template is fixed. */
    public const SYSTEM_TEMPLATES = ['home', 'contact', 'quote', 'configurator', 'portfolio'];

    public function __construct(protected MediaService $media) {}

    public function fill(Page $page): array
    {
        $page->loadMissing('translations');
        $data = $page->only(self::BASE_FIELDS);
        foreach ($page->translations as $t) {
            $row = $t->only(self::TR_FIELDS);
            $row['blocks'] = self::toBuilder($t->blocks ?? []);
            $data['tr'][$t->locale] = $row;
        }

        return $data;
    }

    public function save(Page $page, array $data): Page
    {
        $page = DB::transaction(function () use ($page, $data) {
            $tr = $data['tr'] ?? [];
            $base = array_intersect_key($data, array_flip(self::BASE_FIELDS));
            if ($page->exists && in_array($page->template, self::SYSTEM_TEMPLATES, true)) {
                $base['template'] = $page->template;
            }
            if ($page->template === 'home' || ($base['template'] ?? null) === 'home') {
                $base['parent_id'] = null;
            }
            $this->guardParent($page, $base['parent_id'] ?? null);
            if (($base['status'] ?? null) === 'published' && ! $page->published_at && empty($base['published_at'])) {
                $base['published_at'] = now();
            }
            $wasPublished = $page->exists && $page->status === 'published';
            $page->fill($base)->save();

            foreach ($tr as $locale => $fields) {
                $synced = (bool) ($fields['mark_synced'] ?? false);
                $fields = array_intersect_key($fields ?? [], array_flip(self::TR_FIELDS));
                if ($locale === Locales::default() || blank($fields['status'] ?? null)) {
                    unset($fields['status']); // the model keeps the current state (new translations: "review")
                }
                if ($synced) { // the editor confirmed the translation against the current Romanian text
                    $fields['source_hash'] = $page->translations()->where('locale', Locales::default())->value('content_hash');
                }
                $fields = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $fields);
                if (blank($fields['title'] ?? null)) {
                    if ($locale !== Locales::default()) {
                        $page->translations()->where('locale', $locale)->delete(); // language not available for this page
                    }

                    continue;
                }
                $fields['blocks'] = $this->fromBuilder($fields['blocks'] ?? []);
                $fields['slug'] = $page->template === 'home' ? '' : (Str::slug($fields['slug'] ?: $fields['title']) ?: 'pagina');
                $old = $page->translations()->where('locale', $locale)->value('path');
                $fields['path'] = $page->template === 'home' ? '' : $this->uniquePath($this->parentPath($page, $locale), $fields['slug'], $locale, $page->id);
                $page->saveTranslation($locale, $fields);
                if ($fields['path'] !== $old) {
                    $this->pathChanged($page, $locale, $old, $fields['path'], $wasPublished);
                    if ($old !== null && $page->status === 'published') { // a hidden page published at a new address: its old one follows
                        Redirect::where('source_hash', sha1(self::relative($locale, $old)))->where('code', 302)
                            ->update(['target' => self::relative($locale, $fields['path']), 'code' => 301, 'reason' => 'Adresă schimbată din admin']);
                    }
                }
            }

            if ($page->status === 'published') {
                foreach ($page->translations()->get() as $t) {
                    if ($t->isPublic() && $t->path !== '') {
                        $this->clearRedirectsFrom($t->locale, $t->path); // a page published again is no longer redirected away
                    }
                }
            }

            return $page->refresh();
        });
        self::flushCaches();

        return $page;
    }

    /** Soft delete: published URLs move (301) to the parent page, or to the home page. */
    public function delete(Page $page): void
    {
        abort_if(in_array($page->template, self::SYSTEM_TEMPLATES, true), 403);
        DB::transaction(function () use ($page) {
            if ($page->status === 'published') {
                foreach ($page->translations as $t) {
                    $target = $page->parent?->translation($t->locale)?->path ?? '';
                    $this->redirect($t->locale, $t->path, $target);
                }
            }
            $page->children()->update(['parent_id' => $page->parent_id]);
            $page->delete();
        });
        self::flushCaches();
    }

    public static function flushCaches(): void
    {
        foreach (Locales::all() as $l) {
            Cache::forget("fp.nav.{$l->code}");
            Cache::forget("fp.syspages.{$l->code}");
        }
    }

    /**
     * Localized address for one language (brief §16 „Gestionarea slug-urilor”): the slug follows the translated title,
     * the subtree follows, and the old URL answers with a 301. Returns the new path, or null when nothing changed.
     */
    public function localizeSlug(Page $page, string $locale, ?string $slug = null): ?string
    {
        $t = $page->translations()->where('locale', $locale)->first();
        if (! $t || $page->template === 'home') {
            return null;
        }
        $slug = Str::slug($slug ?? $t->title) ?: null;
        if (! $slug || $slug === $t->slug) {
            return null;
        }
        $new = DB::transaction(function () use ($page, $t, $slug, $locale) {
            $old = $t->path;
            $path = $this->uniquePath($this->parentPath($page, $locale), $slug, $locale, $page->id);
            $t->forceFill(['slug' => $slug, 'path' => $path])->save();
            if ($path !== $old) {
                $this->pathChanged($page, $locale, $old, $path, $page->status === 'published' && $t->isPublic());
            }

            return $path;
        });
        self::flushCaches();

        return $new;
    }

    // ------------------------------------------------------------------ paths

    protected function pathChanged(Page $page, string $locale, ?string $old, string $new, bool $wasPublished): void
    {
        $this->clearRedirectsFrom($locale, $new);
        if ($old !== null && $wasPublished) {
            $this->redirect($locale, $old, $new);
        }
        // the subtree follows its parent
        foreach ($page->children()->with('translations')->get() as $child) {
            $ct = $child->translations->firstWhere('locale', $locale);
            if (! $ct) {
                continue;
            }
            $childPath = $this->uniquePath($this->parentPath($child, $locale), $ct->slug, $locale, $child->id);
            if ($childPath !== $ct->path) {
                $previous = $ct->path;
                $ct->forceFill(['path' => $childPath])->save();
                $this->pathChanged($child, $locale, $previous, $childPath, $child->status === 'published');
            }
        }
    }

    protected function parentPath(Page $page, string $locale): string
    {
        $parent = $page->parent_id ? Page::with('translations')->find($page->parent_id) : null;
        if (! $parent || $parent->template === 'home') {
            // an address brought over from the old site can sit in a folder that is not a page of its own
            // (/usi-culisante-de-aluminiu/aluprof-mb77hs/): keep that folder, so the indexed URL does not change
            $current = $page->exists ? (string) $page->translations()->where('locale', $locale)->value('path') : '';
            $folder = str_contains($current, '/') ? dirname($current) : '';

            return $folder !== '' && ! PageTranslation::where('locale', $locale)->where('path', $folder)->exists() ? $folder : '';
        }
        $pt = $parent->translations->firstWhere('locale', $locale) ?? $parent->translations->firstWhere('locale', Locales::default());

        return (string) $pt?->path;
    }

    protected function uniquePath(string $parent, string $slug, string $locale, ?int $pageId): string
    {
        $make = fn ($s) => ltrim($parent.'/'.$s, '/');
        $reserved = [__('routes.portfolio', [], $locale), __('routes.areas', [], $locale), 'llms.txt', 'admin', 'admin-files', 'formular', 'sitemap.xml', 'robots.txt', 'build', 'media', 'fonts', 'images', 'livewire'];
        $candidate = $slug;
        for ($i = 2; ; $i++) {
            $path = $make($candidate);
            $taken = PageTranslation::where('locale', $locale)->where('path', $path)->when($pageId, fn ($q) => $q->where('page_id', '!=', $pageId))->exists()
                || ($parent === '' && in_array($candidate, $reserved, true))
                || ($parent === '' && Locales::all()->contains(fn ($l) => $l->url_prefix === $candidate));
            if (! $taken) {
                return $path;
            }
            $candidate = $slug.'-'.$i;
        }
    }

    protected static function relative(string $locale, string $path): string
    {
        return Redirect::normalize(parse_url(Locales::url($path, $locale), PHP_URL_PATH) ?: '/');
    }

    protected function redirect(string $locale, string $from, string $to): void
    {
        $source = self::relative($locale, $from);
        $target = self::relative($locale, $to);
        if ($source === $target) {
            return;
        }
        Redirect::where('target', $source)->update(['target' => $target]); // no chains: old redirects jump straight to the new URL
        Redirect::updateOrCreate(['source_hash' => sha1($source)], [
            'source' => $source, 'target' => $target, 'code' => 301, 'is_active' => true, 'reason' => 'Adresă schimbată din admin',
        ]);
    }

    protected function clearRedirectsFrom(string $locale, string $path): void
    {
        Redirect::where('source_hash', sha1(self::relative($locale, $path)))->delete(); // a live page must never be shadowed
    }

    protected function guardParent(Page $page, ?int $parentId): void
    {
        for ($p = $parentId ? Page::find($parentId) : null; $p; $p = $p->parent) {
            if ($page->exists && $p->id === $page->id) {
                throw ValidationException::withMessages(['data.parent_id' => 'O pagină nu poate fi mutată sub ea însăși sau sub o subpagină a ei.']);
            }
        }
    }

    // ------------------------------------------------------------------ blocks

    /** Stored flat blocks → Filament Builder items. */
    public static function toBuilder(array $blocks): array
    {
        return array_values(array_map(function ($b) {
            $type = $b['type'] ?? 'paragraph';
            unset($b['type']);
            if ($type === 'heading') {
                $b['level'] = (string) min(max((int) ($b['level'] ?? 2), 2), 6);
            }
            // the editor's lists offer set values: a value brought over from the old site is shown as the nearest one
            $nearest = fn ($v, array $set) => collect($set)->sortBy(fn ($x) => abs($x - (float) $v))->first();
            if ($type === 'image' && isset($b['w'])) {
                $b['w'] = (int) $b['w'] >= 100 ? null : $nearest($b['w'], range(10, 95, 5));
            }
            if ($type === 'banner' && isset($b['r'])) {
                $b['r'] = $nearest($b['r'], [1, 1.33, 1.5, 1.78, 2, 2.4, 3, 4]);
            }
            if ($type === 'spacer' && isset($b['h'])) {
                $b['h'] = $nearest($b['h'], [25, 50, 75, 100]);
            }
            if ($type === 'gallery' && isset($b['cols'])) {
                $b['cols'] = min(max((int) $b['cols'], 2), 6);
            }
            foreach (['w', 'r', 'h', 'cols'] as $k) { // selects hold strings
                if (isset($b[$k]) && is_scalar($b[$k])) {
                    $b[$k] = (string) $b[$k];
                }
            }

            return ['type' => $type, 'data' => $b];
        }, array_filter($blocks, fn ($b) => ! in_array($b['type'] ?? null, ['form', 'embed'], true)))); // legacy WP form/map widgets: replaced by the real Contact and Quote pages
    }

    /** Builder items → stored flat blocks; uploaded images become Media rows. */
    public function fromBuilder(array $items): array
    {
        $out = [];
        foreach (array_values($items) as $item) {
            $type = $item['type'] ?? null;
            $d = $item['data'] ?? [];
            if (! $type) {
                continue;
            }
            if ($type === 'image') {
                if (filled($d['upload'] ?? null)) {
                    $path = is_array($d['upload']) ? reset($d['upload']) : $d['upload'];
                    $d['media_id'] = $this->media->fromDiskPath($path)->id;
                }
                unset($d['upload']);
                if (empty($d['media_id'])) {
                    continue;
                }
                $d['media_id'] = (int) $d['media_id'];
            }
            if ($type === 'heading') {
                $d['level'] = (int) ($d['level'] ?? 2);
            }
            if ($type === 'row') {
                $raw = is_array($d['cols'] ?? null) ? implode(',', $d['cols']) : (string) ($d['cols'] ?? '');
                $d['cols'] = array_values(array_filter(array_map('floatval', preg_split('/[\s,;\/]+/', $raw, -1, PREG_SPLIT_NO_EMPTY)), fn ($w) => $w > 0)) ?: [50, 50];
                $d['max'] = (int) ($d['max'] ?? 0) ?: null;
            }
            if ($type === 'image' && isset($d['w'])) {
                $d['w'] = (int) $d['w'] ?: null;
            }
            if (in_array($type, ['banner', 'spacer'], true)) {
                if ($type === 'banner' && empty($d['media_id'])) {
                    continue;
                }
                $d = array_map(fn ($v) => is_numeric($v) ? $v + 0 : $v, $d);
            }
            if ($type === 'gallery') {
                $d['cols'] = (int) ($d['cols'] ?? 4);
                $d['items'] = array_values(array_filter(array_map(fn ($g) => array_filter(['media_id' => (int) ($g['media_id'] ?? 0) ?: null, 'caption' => trim((string) ($g['caption'] ?? '')), 'alt' => $g['alt'] ?? null]), (array) ($d['items'] ?? [])), fn ($g) => ! empty($g['media_id'])));
                if (! $d['items']) {
                    continue;
                }
            }
            if ($type === 'faq') {
                $d['items'] = array_values(array_filter(array_map(fn ($f) => array_filter(['q' => trim((string) ($f['q'] ?? '')), 'a' => trim((string) ($f['a'] ?? '')), 'media_id' => (int) ($f['media_id'] ?? 0) ?: null, 'alt' => $f['alt'] ?? null], fn ($v) => $v !== null), (array) ($d['items'] ?? [])),
                    fn ($f) => ($f['q'] ?? '') !== '' && ($f['a'] ?? '') !== ''));
                if (! $d['items']) {
                    continue;
                }
            }
            if ($type === 'list') {
                $d['items'] = array_values(array_filter(array_map(fn ($v) => trim((string) $v), Arr::flatten((array) ($d['items'] ?? []))), 'strlen'));
                if (! $d['items']) {
                    continue;
                }
            }
            if (in_array($type, ['heading', 'paragraph'], true) && blank($d['text'] ?? null)) {
                continue;
            }
            $out[] = ['type' => $type] + array_filter($d, fn ($v) => $v !== null && $v !== '');
        }

        return $out;
    }
}

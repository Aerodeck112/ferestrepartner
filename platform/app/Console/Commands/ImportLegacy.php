<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Media;
use App\Models\Page;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\Redirect;
use App\Models\Setting;
use App\Services\MediaService;
use App\Support\HomeSlides;
use App\Support\LegacyLayout;
use App\Support\Locales;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Imports the archived WordPress site (migration/ folder produced by migration/tools/01-07) into the platform.
 * Idempotent: re-running updates existing rows (matched by legacy path / legacy source) instead of duplicating.
 *
 *   php artisan fp:import-legacy --path=../migration [--only=media,pages,menu,portfolio,redirects,slider]
 */
class ImportLegacy extends Command
{
    /** Legacy titles typed without diacritics / lowercase. Same words, corrected spelling. */
    protected const TITLE_FIXES = [
        'ro' => ['Solicita oferta' => 'Solicită ofertă', 'Politica de confidentialitate' => 'Politica de confidențialitate', 'politica de cookie' => 'Politica de cookie-uri'],
        'en' => ['politica de cookie' => 'Cookie policy'],
        'fr' => ['politica de cookie' => 'Politique de cookies'],
        'hu' => ['politica de cookie' => 'Cookie-szabályzat'],
    ];

    protected $signature = 'fp:import-legacy {--path= : migration archive folder} {--only= : comma separated steps}';

    protected $description = 'Import pages, media, menu tree, portfolio and redirects from the WordPress migration archive';

    protected string $root;

    protected array $mediaIndex = [];   // legacy url => row from media-inventory.csv

    protected array $mediaCache = [];   // legacy url => Media id

    protected array $stats = [];

    public function handle(MediaService $media): int
    {
        $this->root = rtrim($this->option('path') ?: base_path('../migration'), '/');
        if (! is_file($this->root.'/inventory/content-inventory.csv')) {
            $this->error("Migration archive not found in {$this->root}");

            return self::FAILURE;
        }
        $only = array_filter(explode(',', (string) $this->option('only')));
        $run = fn (string $s) => ! $only || in_array($s, $only, true);

        foreach ($this->csv('inventory/media-inventory.csv') as $r) {
            $this->mediaIndex[$r['url']] = $r;
        }

        DB::transaction(function () use ($run, $media) {
            if ($run('pages')) {
                $this->importPages($media);
            }
            if ($run('menu')) {
                $this->importMenu();
            }
            if ($run('portfolio')) {
                $this->importPortfolio($media);
            }
            if ($run('redirects')) {
                $this->importRedirects();
            }
            if ($run('slider')) {
                $this->importSlider($media);
            }
        });

        $this->table(['step', 'count'], collect($this->stats)->map(fn ($v, $k) => [$k, $v])->values());
        $this->call('fp:system-pages'); // pages the platform adds (configurator)
        $this->call('fp:hide-empty-pages'); // WordPress kept a few published pages with no content

        return self::SUCCESS;
    }

    // ------------------------------------------------------------------ media
    protected function mediaFor(string $legacyUrl, MediaService $svc, string $folder = 'legacy'): ?Media
    {
        $legacyUrl = str_replace('://www.', '://', $legacyUrl);
        if (isset($this->mediaCache[$legacyUrl])) {
            return Media::find($this->mediaCache[$legacyUrl]);
        }
        $row = $this->mediaIndex[$legacyUrl] ?? $this->mediaIndex[str_replace('https://', 'https://www.', $legacyUrl)] ?? null;
        if (! $row || ! in_array($row['status'], ['ok', 'cached'], true)) {
            $this->stats['media_missing'] = ($this->stats['media_missing'] ?? 0) + 1;

            return null;
        }
        $abs = $this->root.'/'.preg_replace('#^migration/#', '', $row['local']);
        if (! is_file($abs)) {
            $abs = dirname($this->root).'/'.$row['local'];
        }
        if (! is_file($abs)) {
            $this->stats['media_missing'] = ($this->stats['media_missing'] ?? 0) + 1;

            return null;
        }
        preg_match('#/uploads/(\d{4}/\d{2})/#', $legacyUrl, $m);
        $m = $svc->importLocalFile($abs, $folder.'/'.($m[1] ?? 'misc'), [
            'legacy_url' => $legacyUrl,
            'legacy_wp_id' => $row['wp_id'] ?: null,
            'alt' => $row['alt'] ? ['ro' => html_entity_decode($row['alt'])] : null,
            'rights' => str_starts_with($row['rights'], 'THIRD') ? 'third-party-confirmed' : 'own',
        ]);
        $this->mediaCache[$legacyUrl] = $m->id;
        $this->stats['media'] = count($this->mediaCache);

        return $m;
    }

    // ------------------------------------------------------------------ slider
    /**
     * The home slider of the old site (Slider Revolution "slider-1", read from the archived home page): two photos,
     * their titles and buttons. Written only while the client has not chosen slides in Admin › Prima pagină.
     * EN/FR/HU titles: the old site showed the Romanian words in every language; these are their translations.
     */
    protected const LEGACY_SLIDES = [
        ['image' => 'https://ferestrepartner.ro/wp-content/uploads/2025/06/ChatGPT-Image-Jun-24-2025-10_07_32-AM.png', 'page' => '/produse-si-servicii', 'alt' => 'Casă modernă cu ferestre mari, între copaci',
            'heading' => ['ro' => "Descoperă Produsele\nși Serviciile noastre", 'en' => "Discover our Products\nand Services", 'fr' => "Découvrez nos Produits\net Services", 'hu' => "Fedezze fel termékeinket\nés szolgáltatásainkat"],
            'button' => ['ro' => 'Produse și Servicii']],
        ['image' => 'https://ferestrepartner.ro/wp-content/uploads/2025/06/ChatGPT-Image-Jun-24-2025-09_57_10-AM.png', 'page' => '/contact', 'alt' => 'Casă modernă cu ferestre mari și piscină, seara',
            'heading' => ['ro' => "Calitate\nPrecizie\nEficiență", 'en' => "Quality\nPrecision\nEfficiency", 'fr' => "Qualité\nPrécision\nEfficacité", 'hu' => "Minőség\nPrecizitás\nHatékonyság"],
            'button' => ['ro' => 'Contact']],
    ];

    protected function importSlider(MediaService $svc): void
    {
        if (collect(Setting::get('home', 'slides', []))->filter(fn ($s) => filled($s['media_id'] ?? null))->isNotEmpty()) {
            $this->stats['slider'] = 'kept (chosen in admin)';

            return;
        }
        $rows = [];
        foreach (self::LEGACY_SLIDES as $s) {
            $m = $this->mediaFor($s['image'], $svc, 'legacy');
            if (! $m) {
                continue;
            }
            if (blank($m->alt)) { // the WordPress file had no alternative text, only "ChatGPT Image …" as its title
                $m->forceFill(['alt' => ['ro' => $s['alt']]])->save();
            }
            $rows[] = ['media_id' => $m->id, 'page_id' => Page::where('legacy_path', $s['page'])->value('id'),
                'heading' => $s['heading'], 'button' => $s['button'], 'project_id' => null];
        }
        if ($rows) {
            Setting::put('home', 'slides', $rows);
            Setting::put('home', 'slide_interval', HomeSlides::DEFAULT_INTERVAL);
        }
        $this->stats['slider'] = count($rows);
    }

    // ------------------------------------------------------------------ pages
    protected function importPages(MediaService $svc): void
    {
        $active = Locales::all()->pluck('code')->all();
        $rows = collect($this->csv('inventory/content-inventory.csv'))
            ->filter(fn ($r) => in_array($r['class'], ['real', 'system', 'legal'], true) && in_array($r['lang'], $active, true));
        $roMeta = [];
        $pagesByPath = [];
        // RO first so that parents/ids exist before translations
        foreach ($rows->sortBy(fn ($r) => ($r['lang'] === 'ro' ? 0 : 1).substr_count($r['ro_path'], '/'))->values() as $r) {
            $data = json_decode(file_get_contents($this->root.'/'.preg_replace('#^migration/#', '', $r['content_file'])), true);
            $path = trim($r['ro_path'], '/');
            $page = $pagesByPath[$path] ?? Page::firstOrNew(['legacy_path' => '/'.$path]);
            if (! $page->exists) {
                $page->fill([
                    'template' => $this->templateFor($path),
                    'status' => 'published',
                    'is_indexable' => true,
                    'legacy_wp_id' => $data['wp_id'] ?? null,
                    'sort' => 0,
                ])->save();
            }
            $pagesByPath[$path] = $page;

            $blocks = [];
            foreach ($data['blocks'] as $b) {
                if ($b['type'] === 'image') {
                    $m = $this->mediaFor($b['src'], $svc);
                    if (! $m) {
                        continue;
                    }
                    $b = ['type' => 'image', 'media_id' => $m->id, 'alt' => $b['alt'] ?? '', 'role' => $b['role'] ?? null];
                }
                if ($b['type'] === 'form') {
                    $b = ['type' => 'form', 'legacy_fields' => $b['fields'] ?? []];
                }
                $blocks[] = $b;
            }
            // the old layout (columns, picture sizes, bold text, buttons: migration/tools/09_layout.js) when it was read
            $layout = $this->root.'/'.dirname(preg_replace('#^migration/#', '', $r['content_file'])).'/layout.json';
            if (in_array($page->template, LegacyLayout::TEMPLATES, true) && is_file($layout)
                && ($flat = LegacyLayout::flatten(json_decode(file_get_contents($layout), true)['sections'] ?? []))) {
                $blocks = LegacyLayout::resolve($flat, fn (string $src) => $this->mediaFor($src, $svc)?->id);
            }
            $title = $data['h1'] ?: preg_replace('/\s+[–-]\s+Ferestre Partner.*$/u', '', html_entity_decode($data['title']));
            $title = self::TITLE_FIXES[$r['lang']][$title] ?? $title; // spelling only (missing diacritics), never new wording
            $meta = trim(html_entity_decode($data['meta_description'] ?? ''));
            if ($r['lang'] === 'ro') {
                $roMeta[$path] = $meta;
            } elseif ($meta !== '' && $meta === ($roMeta[$path] ?? null)) {
                $meta = '';   // legacy translations kept the Romanian description: leave empty -> SEO Inspector flags it
            }
            $page->saveTranslation($r['lang'], [
                'title' => Str::limit($title ?: Str::headline(basename($path)), 250, ''),
                'slug' => $path === '' ? '' : basename($path),
                'path' => $path,
                'blocks' => $blocks,
                'meta_title' => null,
                'meta_description' => $meta !== '' ? Str::limit($meta, 300, '') : null,
                'status' => $r['lang'] === 'ro' ? 'approved' : 'review',
            ]);
            $this->stats['page_translations'] = ($this->stats['page_translations'] ?? 0) + 1;
        }
        // parents from the URL hierarchy (pages outside the hierarchy stay top-level)
        foreach ($pagesByPath as $path => $page) {
            $parentPath = str_contains($path, '/') ? dirname($path) : null;
            $page->update(['parent_id' => $parentPath && isset($pagesByPath[$parentPath]) ? $pagesByPath[$parentPath]->id : null]);
        }
        $this->stats['pages'] = count($pagesByPath);
    }

    protected function templateFor(string $path): string
    {
        return match ($path) {
            '' => 'home',
            'contact' => 'contact',
            'solicita-oferta' => 'quote',
            'portfolio-grid' => 'portfolio',
            'politica-de-confidentialitate', 'politica-de-cookie' => 'legal',
            default => 'default',
        };
    }

    // ------------------------------------------------------------------ menu -> category tree
    protected function importMenu(): void
    {
        $menus = [];
        foreach (Locales::all() as $lang) {
            $f = $this->root."/content/_site/menu.{$lang->code}.json";
            if (is_file($f)) {
                $menus[$lang->code] = json_decode(file_get_contents($f), true);
            }
        }
        $ro = collect($menus['ro'])->first(fn ($i) => str_starts_with($i['label'], 'Produse'));
        Category::query()->delete();
        $this->stats['categories'] = 0;
        $root = $this->makeCategory($ro, null, $menus, [array_search($ro, $menus['ro'], true)]);
        // Cortizo pages exist but are not in the legacy menu: attach as hidden, non-indexable drafts
        $alu = Category::whereHas('page.translations', fn ($q) => $q->where('path', 'tamplarie-aluminiu/ferestre-din-aluminiu'))->first();
        foreach (['tamplarie-aluminiu/ferestre-din-aluminiu/sistem-cortizo' => 'Sistem Cortizo'] as $path => $name) {
            if ($alu && ($page = Page::whereHas('translations', fn ($q) => $q->where('path', $path))->first())) {
                $c = Category::create(['parent_id' => $alu->id, 'status' => 'draft', 'is_indexable' => false, 'show_in_menu' => false, 'page_id' => $page->id, 'sort' => 99]);
                $c->saveTranslation('ro', ['name' => $name]);
                foreach (['cortizo-70-industrial' => 'Cortizo 70 Industrial', 'cortizo-cor60' => 'Cortizo COR60'] as $slug => $n) {
                    $p = Page::whereHas('translations', fn ($q) => $q->where('path', "$path/$slug"))->first();
                    $cc = Category::create(['parent_id' => $c->id, 'status' => 'draft', 'is_indexable' => false, 'show_in_menu' => false, 'page_id' => $p?->id]);
                    $cc->saveTranslation('ro', ['name' => $n]);
                }
                $page->update(['status' => 'draft', 'is_indexable' => false]);
                Page::whereHas('translations', fn ($q) => $q->where('path', 'like', "$path/%"))->update(['status' => 'draft', 'is_indexable' => false]);
            }
        }
        Category::fixTree();
    }

    protected function makeCategory(array $item, ?int $parentId, array $menus, array $indexPath): Category
    {
        $path = trim(parse_url($item['href'] ?? '', PHP_URL_PATH) ?? '', '/');
        $page = Page::whereHas('translations', fn ($q) => $q->where('locale', 'ro')->where('path', $path))->first();
        $c = Category::create(['parent_id' => $parentId, 'status' => 'published', 'show_in_menu' => true,
            'page_id' => $page?->id, 'sort' => end($indexPath)]);
        $this->stats['categories']++;
        foreach ($menus as $loc => $tree) {
            $node = ['children' => $tree];
            foreach ($indexPath as $i) {
                $node = $node['children'][$i] ?? null;
                if (! $node) {
                    break;
                }
            }
            $label = $node['label'] ?? null;
            if ($label) {
                $c->saveTranslation($loc, ['name' => $label]);
            }
        }
        foreach ($item['children'] as $i => $child) {
            $this->makeCategory($child, $c->id, $menus, [...$indexPath, $i]);
        }

        return $c;
    }

    // ------------------------------------------------------------------ portfolio
    protected function importPortfolio(MediaService $svc): void
    {
        $items = json_decode(file_get_contents($this->root.'/content/_site/portfolio.json'), true);
        $cats = ProjectCategory::all()->keyBy('key');
        foreach ($items as $i => $it) {
            $source = $it['source'].'#'.Str::slug($it['title']);
            $p = Project::withTrashed()->firstOrNew(['legacy_source' => $source]);
            $p->fill([
                'project_category_id' => $cats[$it['category']]->id ?? null,
                'status' => 'published', 'needs_review' => $it['needs_review'], 'country' => 'RO', 'sort' => $i,
            ])->save();
            $ids = [];
            foreach ($it['images'] as $k => $img) {
                if ($m = $this->mediaFor($img['url'], $svc, 'portfolio')) {
                    $ids[$m->id] = ['sort' => $k];
                }
            }
            $p->media()->sync($ids);
            $p->update(['cover_media_id' => array_key_first($ids)]);
            $slug = Str::slug($it['title']);
            $p->saveTranslation('ro', ['title' => $it['title'], 'slug' => $slug]);
            $this->stats['projects'] = ($this->stats['projects'] ?? 0) + 1;
        }
    }

    // ------------------------------------------------------------------ redirects
    protected function importRedirects(): void
    {
        foreach ($this->csv('inventory/redirect-map.csv') as $r) {
            $src = Redirect::normalize($r['source']);
            Redirect::updateOrCreate(['source_hash' => sha1($src)], [
                'source' => $src, 'target' => $r['target'] ?: null, 'code' => (int) $r['code'], 'reason' => $r['reason'], 'is_active' => true,
            ]);
            $this->stats['redirects'] = ($this->stats['redirects'] ?? 0) + 1;
        }
    }

    protected function csv(string $rel): array
    {
        $fh = fopen($this->root.'/'.$rel, 'r');
        $head = fgetcsv($fh, escape: '\\');
        $out = [];
        while (($row = fgetcsv($fh, escape: '\\')) !== false) {
            if (count($row) === count($head)) {
                $out[] = array_combine($head, $row);
            }
        }
        fclose($fh);

        return $out;
    }
}

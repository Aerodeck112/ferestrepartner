<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The showroom tablet (/tableta/): a presentation that runs by itself while nobody touches the screen (the company's
 * documents, adverts and photos chosen in Admin › Tabletă de prezentare) and, at a touch, the whole product
 * range as it is on the site — the categories, their pages, photos and texts, the finished projects and the showroom.
 *
 * Everything shown comes from the site's own content: the tablet adds no text of its own beyond its buttons.
 * Romanian only (the pages are written in Romanian; other languages are not complete for every product).
 */
class Kiosk
{
    public const FOLDER = 'tableta';

    public const DEFAULTS = [
        'enabled' => true,
        'slides' => [],           // media ids, in order (images, mp4 videos); empty = automatic selection
        'slide_seconds' => 8,     // how long each picture stays (a video plays to its end)
        'idle' => 90,             // seconds without a touch before the tablet goes back to the presentation
        'hidden' => [],           // ids of top-level categories left out of the tablet
        'portfolio' => true,
        'showroom' => true,
        'featured' => [],         // catalogue nodes on "Profile și culori" ('c12'); empty = the profile systems and colours
    ];

    /** The profile systems Ferestre Partner works with, as named in the catalogue (the automatic "Profile și culori"). */
    public const PROFILE_TITLES = '/^(salamander|aluprof|reynaers)\b|^culori\b/iu';

    public static function settings(): array
    {
        $s = [];
        foreach (self::DEFAULTS as $k => $default) {
            $s[$k] = Setting::get('kiosk', $k, $default);
        }

        return $s;
    }

    public static function forget(): void
    {
        Cache::forget('fp.kiosk.payload');
    }

    /** The whole tablet content (cached 10 minutes; saving the tablet settings clears it). */
    public static function payload(): array
    {
        return Cache::remember('fp.kiosk.payload', 600, function () {
            $data = (new self)->build();
            $data['version'] = substr(md5(json_encode($data)), 0, 12);

            return $data;
        });
    }

    protected array $pathToNode = [];

    public function build(): array
    {
        app()->setLocale(Locales::default());
        $s = self::settings();
        $company = fn (string $k, $d = null) => Setting::get('company', $k, $d);
        $catalogue = $this->catalogue((array) $s['hidden']);

        return [
            'company' => [
                'name' => 'Ferestre Partner',
                'tagline' => 'Eleganță și durabilitate',
                'phone' => $company('phone'),
                'email' => $company('email'),
                'address' => trim(implode(', ', array_filter([$company('street'), $company('city')]))),
                'hours' => is_array($h = $company('hours')) ? ($h[Locales::default()] ?? null) : $h,
                'logo' => '/images/logo-ferestre-partner.svg',
            ],
            'settings' => [
                'slideSeconds' => min(max((int) $s['slide_seconds'], 4), 30),
                'idle' => min(max((int) $s['idle'], 30), 600),
            ],
            'slides' => $this->slides((array) $s['slides']),
            'nodes' => $catalogue['nodes'],
            'top' => $catalogue['top'],
            'projects' => $s['portfolio'] ? $this->projects() : [],
            'showroom' => $s['showroom'] ? $this->showroom() : [],
            'featured' => self::featuredGroups((array) $s['featured'], $catalogue['nodes']),
            'about' => $this->about(),
        ];
    }

    // ------------------------------------------------------------------ standby slides

    /** @return list<array<string, mixed>> */
    protected function slides(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids))) ?: self::automaticIds();
        $headings = HomeSlides::get(Locales::default())->mapWithKeys(fn ($s) => [$s['media']->id => $s['heading']]);
        $media = Media::whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $media->get($id))->filter()
            ->map(fn (Media $m) => $this->slide($m, $headings[$m->id] ?? ($m->captionText() ?: null)))->filter()->values()->all();
    }

    /**
     * What the tablet shows while nothing is chosen in the panel: the home page slider, the hiring poster, then
     * the showroom photos. The panel offers it as a starting point for a list of one's own.
     *
     * @return list<int>
     */
    public static function automaticIds(): array
    {
        $ids = HomeSlides::get(Locales::default())->map(fn ($s) => $s['media']->id)->all();
        if ($poster = Media::where('folder', 'cariera')->where('mime', 'like', 'image/%')->latest('id')->first()) {
            $ids[] = $poster->id;
        }
        foreach (Media::where('folder', 'showroom')->where('mime', 'like', 'image/%')->orderBy('original_name')->pluck('id') as $id) {
            $ids[] = $id;
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    protected function slide(Media $m, ?string $caption): ?array
    {
        if ($m->mime === 'application/pdf') {   // each page becomes a picture on the tablet (at most 20 pages)
            return ['type' => 'pdf', 'src' => $this->rel($m->url()), 'caption' => $caption];
        }
        if (str_starts_with((string) $m->mime, 'video/')) {
            return ['type' => 'video', 'src' => $this->rel($m->url()), 'caption' => $caption];
        }
        $img = $this->image($m);

        return $img ? ['type' => 'image', 'caption' => $caption] + $img : null;
    }

    // ------------------------------------------------------------------ profiles and colours

    /**
     * "Profile și culori": the chosen catalogue nodes (or, with none chosen, the profile systems and the colours page),
     * grouped under their top category, in the catalogue's order.
     *
     * @return list<array{title: string, items: list<string>}>
     */
    public static function featuredGroups(array $chosen, array $nodes): array
    {
        $chosen = array_values(array_filter($chosen, fn ($id) => isset($nodes[$id])));
        $ids = $chosen ?: array_keys(array_filter($nodes, fn ($n) => preg_match(self::PROFILE_TITLES, $n['title'])
            && ! (isset($nodes[$n['parent'] ?? '']) && preg_match(self::PROFILE_TITLES, $nodes[$n['parent']]['title']))));
        $top = function (string $id) use ($nodes) {
            while ($nodes[$id]['parent'] && isset($nodes[$nodes[$id]['parent']])) {
                $id = $nodes[$id]['parent'];
            }

            return $id;
        };
        $order = array_flip(array_keys($nodes));
        usort($ids, fn ($a, $b) => $order[$a] <=> $order[$b]);
        $groups = [];
        foreach ($ids as $id) {
            $t = $top($id);
            $groups[$t] ??= ['title' => $nodes[$t]['title'], 'items' => []];
            $groups[$t]['items'][] = $id;
        }

        return array_values($groups);
    }

    // ------------------------------------------------------------------ catalogue

    /** @return array{nodes: array<string, array>, top: list<string>} */
    protected function catalogue(array $hidden): array
    {
        $root = Category::whereIsRoot()->first();
        if (! $root) {
            return ['nodes' => [], 'top' => []];
        }
        $cats = $root->descendants()->where('status', 'published')->where('show_in_menu', true)
            ->with(['translations', 'image', 'page.translations'])->defaultOrder()->get();
        $hidden = array_map('intval', $hidden);
        $skip = [];
        foreach ($cats as $c) {   // a hidden category hides its whole branch
            if (in_array($c->id, $hidden, true) || in_array($c->parent_id, $skip, true)) {
                $skip[] = $c->id;
            }
        }
        $cats = $cats->reject(fn ($c) => in_array($c->id, $skip, true) || ! $c->page || $c->page->status !== 'published');

        foreach ($cats as $c) {
            if ($path = $c->page->translations->firstWhere('locale', Locales::default())?->path) {
                $this->pathToNode[trim($path, '/')] = 'c'.$c->id;
            }
        }

        $nodes = [];
        foreach ($cats as $c) {
            $tr = $c->page->translations->firstWhere('locale', Locales::default());
            if (! $tr) {
                continue;
            }
            $page = $this->pageContent($tr);
            $cover = $c->image ? $this->image($c->image) : $page['cover'];
            $nodes['c'.$c->id] = [
                'id' => 'c'.$c->id,
                'parent' => $c->parent_id === $root->id ? null : 'c'.$c->parent_id,
                'title' => Str::ucfirst($c->label(Locales::default()) ?: $tr->title),
                'intro' => $page['intro'],
                'introTitle' => $page['introTitle'],
                'cover' => $cover,
                'blocks' => $page['blocks'],
                'children' => [],
            ];
        }
        foreach ($nodes as $id => $n) {
            if ($n['parent'] && isset($nodes[$n['parent']])) {
                $nodes[$n['parent']]['children'][] = $id;
            } elseif ($n['parent']) {
                $nodes[$id]['parent'] = null;
            }
        }
        // a listing of the category's own products is already drawn as its product tiles: keep it only when it adds
        // something (a product outside this category); its pictures stand in for products that have none
        foreach ($nodes as $id => $n) {
            foreach ($n['blocks'] as $k => $b) {
                if ($b['t'] !== 'cards') {
                    continue;
                }
                foreach ($b['items'] as $item) {
                    if ($item['node'] && $item['image'] && isset($nodes[$item['node']]) && ! $nodes[$item['node']]['cover']) {
                        $nodes[$item['node']]['cover'] = $item['image'];
                    }
                }
                if (collect($b['items'])->every(fn ($item) => $item['node'] && in_array($item['node'], $n['children'], true))) {
                    unset($nodes[$id]['blocks'][$k]);
                }
            }
            $nodes[$id]['blocks'] = array_values($nodes[$id]['blocks']);
        }
        // a category without its own picture shows the first one of its products
        foreach ($nodes as $id => $n) {
            if (! $n['cover']) {
                foreach ($n['children'] as $k) {
                    if ($nodes[$k]['cover']) {
                        $nodes[$id]['cover'] = $nodes[$k]['cover'];
                        break;
                    }
                }
            }
        }

        return ['nodes' => $nodes, 'top' => array_values(array_keys(array_filter($nodes, fn ($n) => $n['parent'] === null)))];
    }

    /** A page's blocks in the shapes the tablet draws (the same grouping as the site: BlockLayout). */
    protected function pageContent(PageTranslation $tr): array
    {
        $blocks = self::flatBlocks(array_values(array_filter($tr->blocks ?? [], 'is_array')));
        // the page title repeated as its first heading
        if (($blocks[0]['type'] ?? '') === 'heading' && mb_strtolower(trim($blocks[0]['text'] ?? '')) === mb_strtolower(trim($tr->title))) {
            array_shift($blocks);
        }
        $ids = collect($blocks)->where('type', 'image')->pluck('media_id')->filter()->unique();
        $media = $ids->isEmpty() ? collect() : Media::whereIn('id', $ids)->get()->keyBy('id');
        $img = fn ($b) => ($m = $media->get((int) ($b['media_id'] ?? 0))) ? $this->image($m, $b['alt'] ?? null) : null;

        $out = [];
        $intro = null;
        $cover = null;
        foreach (BlockLayout::segments($blocks, $media) as $seg) {
            switch ($seg['kind']) {
                case 'prose':
                    foreach ($seg['blocks'] as $b) {
                        if ($x = $this->text($b)) {
                            $out[] = $x;
                        }
                    }
                    break;
                case 'row':
                    $text = array_values(array_filter(array_map(fn ($b) => $this->text($b), $seg['text'])));
                    $image = $img($seg['image']);
                    $out[] = $image ? ['t' => 'row', 'text' => $text, 'image' => $image] : ['t' => 'text', 'items' => $text];
                    break;
                case 'cards':
                    $items = [];
                    foreach ($seg['items'] as $c) {
                        $items[] = ['title' => trim($c['heading']['text'] ?? ''), 'image' => $c['image'] ? $img($c['image']) : null,
                            'node' => $this->nodeFor($c['href'] ?? null)];
                    }
                    $out[] = ['t' => 'cards', 'items' => $items];
                    break;
                case 'features':
                    $out[] = ['t' => 'features', 'items' => array_map(fn ($f) => ['text' => $f['text'], 'icon' => $img($f['image'])], $seg['items'])];
                    break;
                case 'gallery':
                    $items = [];
                    foreach ($seg['items'] as $g) {
                        if ($i = $img($g['image'])) {
                            $items[] = $i + ['caption' => $g['caption'] ?? null];
                        }
                    }
                    if ($items) {
                        $out[] = ['t' => 'gallery', 'items' => $items];
                    }
                    break;
                case 'figure':
                    if ($i = $img($seg['image'])) {
                        $out[] = ['t' => 'figure', 'image' => $i];
                    }
                    break;
                default:
                    $b = $seg['block'] ?? [];
                    if (($b['type'] ?? null) === 'button' && ($node = $this->nodeFor($b['href'] ?? null))) {
                        $out[] = ['t' => 'link', 'text' => $b['text'] ?? '', 'node' => $node];
                    } elseif ($x = $this->text($b)) {
                        $out[] = $x;
                    }
            }
        }
        // a short first paragraph introduces the page beside its picture (and is not repeated below it);
        // the first picture is its cover
        foreach (array_slice($out, 0, 3, true) as $k => $b) {
            if ($b['t'] === 'p' && mb_strlen($b['text']) >= 40 && mb_strlen($b['text']) <= 420) {
                $intro = $b['text'];
                unset($out[$k]);
                $out = array_values($out);
                break;
            }
            if ($b['t'] !== 'h') {
                break;
            }
        }
        foreach ($out as $b) {
            $cover ??= $b['image'] ?? ($b['items'][0]['image'] ?? null) ?? (($b['t'] === 'gallery') ? $b['items'][0] : null);
        }
        // a heading left alone at the top (its paragraph went to the introduction) moves there with it
        $introTitle = null;
        if (($out[0]['t'] ?? null) === 'h' && $intro && (($out[1]['t'] ?? 'h') === 'h')) {
            $introTitle = array_shift($out)['text'];
        }

        return ['blocks' => $out, 'intro' => $intro, 'introTitle' => $introTitle, 'cover' => $cover];
    }

    /**
     * Pages laid out as on the old site (rows of columns, galleries, formatted text) → the plain sequence the tablet
     * groups by itself: no row markers or spacers, a gallery as its pictures (each with its caption), words only.
     */
    public static function flatBlocks(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $b) {
            switch ($b['type'] ?? '') {
                case 'row': case 'col': case 'row_end': case 'spacer': case 'divider':
                    break;
                case 'gallery':
                    foreach ($b['items'] ?? [] as $g) {
                        $out[] = ['type' => 'image', 'media_id' => $g['media_id'] ?? null, 'alt' => $g['alt'] ?? ''];
                        if (filled($g['caption'] ?? null)) {
                            $out[] = ['type' => 'heading', 'level' => '5', 'text' => $g['caption']];
                        }
                    }
                    break;
                case 'banner':
                    $out[] = ['type' => 'image', 'media_id' => $b['media_id'] ?? null, 'alt' => ''];
                    if (filled($b['text'] ?? null)) {
                        $out[] = ['type' => 'heading', 'level' => '3', 'text' => str_replace("\n", ' ', $b['text'])];
                    }
                    break;
                case 'image':
                    $out[] = $b;
                    if (filled($b['caption'] ?? null)) {
                        $out[] = ['type' => 'heading', 'level' => '5', 'text' => $b['caption']];
                    }
                    break;
                case 'paragraph':
                    $out[] = ['text' => RichText::plain($b['text'] ?? '')] + $b;
                    break;
                case 'list':
                    $out[] = ['items' => array_map(fn ($i) => RichText::plain(is_array($i) ? ($i['text'] ?? '') : $i), (array) ($b['items'] ?? []))] + $b;
                    break;
                default:
                    $out[] = $b;
            }
        }

        return $out;
    }

    protected function text(array $b): ?array
    {
        return match ($b['type'] ?? null) {
            'heading' => filled($b['text'] ?? null) ? ['t' => 'h', 'text' => Str::ucfirst(trim($b['text'])), 'level' => (int) ($b['level'] ?? 2)] : null,
            'paragraph' => filled($b['text'] ?? null) ? ['t' => 'p', 'text' => trim($b['text'])] : null,
            'list' => ! empty($b['items']) ? ['t' => 'ul', 'items' => array_values(array_filter(array_map('trim', $b['items'])))] : null,
            'table' => ! empty($b['rows']) ? ['t' => 'table', 'rows' => $b['rows']] : null,
            'faq' => ! empty($b['items']) ? ['t' => 'faq', 'items' => array_map(fn ($f) => ['q' => $f['q'] ?? '', 'a' => RichText::plain($f['a'] ?? '')], $b['items'])] : null,
            default => null,
        };
    }

    /** A link of a page → the tablet screen of that product, when it is part of the tablet (other links are dropped). */
    protected function nodeFor(?string $href): ?string
    {
        $href = $href ? BlockLayout::href($href) : null;
        if (! $href || preg_match('#^[a-z]+:#i', $href)) {
            return null;
        }
        $path = trim((string) parse_url($href, PHP_URL_PATH), '/');

        return $this->pathToNode[$path] ?? null;
    }

    // ------------------------------------------------------------------ portfolio, showroom, about

    protected function projects(): array
    {
        return Project::published()->with(['translations', 'category.translations', 'media', 'cover'])
            ->orderBy('needs_review')->orderBy('sort')->get()
            ->map(function (Project $p) {
                $images = $p->media->map(fn ($m) => $this->image($m))->filter()->values()->all();
                $cover = $p->coverImage() ? $this->image($p->coverImage()) : ($images[0] ?? null);

                return $cover ? [
                    'title' => $p->t('title', Locales::default()),
                    'category' => $p->category?->name(Locales::default()),
                    'cover' => $cover,
                    'images' => $images ?: [$cover],
                ] : null;
            })->filter()->values()->all();
    }

    protected function showroom(): array
    {
        return Media::where('folder', 'showroom')->where('mime', 'like', 'image/%')->orderBy('original_name')->get()
            ->map(fn ($m) => $this->image($m))->filter()->values()->all();
    }

    protected function about(): ?array
    {
        $page = Page::published()->where('legacy_path', '/about-us')->with('translations')->first();
        $tr = $page?->translations->firstWhere('locale', Locales::default());
        if (! $tr) {
            return null;
        }
        $c = $this->pageContent($tr);

        return ['title' => Str::ucfirst($tr->title), 'blocks' => $c['blocks'], 'cover' => $c['cover']];
    }

    // ------------------------------------------------------------------ pictures

    /** A picture as the tablet loads it: two optimised WebP sizes (the original only when there are none). */
    protected function image(Media $m, ?string $alt = null): ?array
    {
        if (! str_starts_with((string) $m->mime, 'image/')) {
            return null;
        }
        $alt = Media::isWeakAlt($alt) ? $m->publicAlt() : trim((string) $alt);

        return [
            'src' => $this->rel($m->fallbackUrl(1600)),    // full screen
            'thumb' => $this->rel($m->fallbackUrl(1024)),  // tiles and galleries (the tablet keeps these offline)
            'w' => $m->width,
            'h' => $m->height,
            'alt' => $alt,
        ];
    }

    /** Site-relative addresses: the tablet works the same on any domain and its offline copy keeps one key per file. */
    protected function rel(string $url): string
    {
        $p = parse_url($url);

        return ($p['path'] ?? $url).(isset($p['query']) ? '?'.$p['query'] : '');
    }
}

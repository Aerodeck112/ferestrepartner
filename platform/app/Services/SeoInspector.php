<?php

namespace App\Services;

use App\Models\GeoPage;
use App\Models\Page;
use App\Models\Project;
use App\Models\Redirect;
use App\Models\SeoAudit;
use App\Models\SeoLinkCheck;
use App\Support\GeoSeo;
use App\Support\Locales;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * SEO Inspector (brief §18): renders every public page exactly as a visitor gets it and checks what Google reads —
 * title, description, headings, image alt texts, canonical, hreflang, links, duplicates, structured data.
 *
 * The score is an internal checklist (100 = nothing left to fix here). It is not Lighthouse and says nothing about
 * positions in Google.
 */
class SeoInspector
{
    public const TITLE_MIN = 15;

    public const TITLE_MAX = 65;

    public const DESC_MIN = 70;

    public const DESC_MAX = 170;

    public const THIN_WORDS = 150;

    public const DUPLICATE_OVERLAP = 0.8;

    public const EXTERNAL_TTL_DAYS = 7;

    public const EXTERNAL_PER_RUN = 200;

    /** „info” = editorial suggestion or a deliberate setting: shown, never counted in the score. */
    public const PENALTY = ['critical' => 25, 'warning' => 8, 'notice' => 2, 'info' => 0];

    /** Pages whose length is set by their function (forms, listings, legal texts), not by an editorial choice. */
    public const NO_LENGTH_CHECK = ['home', 'contact', 'quote', 'configurator', 'portfolio', 'legal'];

    /** @var array<string, array> path => target */
    protected array $targets = [];

    /** @var array<string, int|null> internal path => HTTP status, for links that are not pages of the list */
    protected array $linkStatus = [];

    protected int $externalChecked = 0;

    protected bool $external = true;

    /** Public URLs: every published page / project / local page in each active language, plus the service-area hub. */
    public function targets(): Collection
    {
        $active = Locales::activeCodes();
        $out = collect();
        Page::published()->with('translations')->get()->each(function (Page $p) use ($out, $active) {
            foreach ($p->translations as $t) {
                if (in_array($t->locale, $active, true) && $t->isPublic()) {
                    $out->push(['url' => Locales::url($t->path, $t->locale), 'locale' => $t->locale, 'type' => 'page', 'id' => $p->id, 'label' => $t->title, 'home' => $p->template === 'home', 'template' => $p->template]);
                }
            }
        });
        Project::published()->with('translations')->get()->each(function (Project $p) use ($out, $active) {
            foreach ($p->translations as $t) {
                if (in_array($t->locale, $active, true)) {
                    $out->push(['url' => $p->url($t->locale), 'locale' => $t->locale, 'type' => 'project', 'id' => $p->id, 'label' => $t->title, 'home' => false]);
                }
            }
        });
        foreach ($active as $l) {
            $out->push(['url' => Locales::url(__('routes.areas', [], $l), $l), 'locale' => $l, 'type' => 'system', 'id' => null, 'label' => __('site.areas_title', [], $l), 'home' => false]);
        }
        GeoPage::published()->with(['translations', 'county', 'locality', 'service'])->get()->each(function (GeoPage $p) use ($out, $active) {
            foreach ($p->translations as $t) {
                if (in_array($t->locale, $active, true) && ($u = $p->url($t->locale))) {
                    $out->push(['url' => $u, 'locale' => $t->locale, 'type' => 'geo_page', 'id' => $p->id, 'label' => $t->title, 'home' => false]);
                }
            }
        });

        return $out->unique('url')->values();
    }

    /** Analyse the whole site; returns a short summary. $external = also check links to other sites (cached 7 days). */
    public function run(bool $external = true, ?callable $progress = null): array
    {
        $this->external = $external;
        $this->targets = [];
        $this->linkStatus = [];
        $this->externalChecked = 0;

        // pages are rendered as in production: staging's global noindex and the database session stay out of it
        $restore = ['app.noindex' => config('app.noindex'), 'session.driver' => config('session.driver')];
        config(['app.noindex' => false, 'session.driver' => 'array']);
        try {
            foreach ($this->targets() as $t) {
                $this->targets[$this->path($t['url'])] = $t;
            }
            $n = 0;
            foreach ($this->targets as $path => $t) {
                [$status, $html] = $this->fetch($t['url']);
                $this->targets[$path] += ['status' => $status] + ($status === 200 && $html ? $this->read($html) : ['empty' => true]);
                $progress && $progress(++$n, count($this->targets), $t['url']);
            }
            $this->crossChecks();
        } finally {
            config($restore);
        }

        foreach ($this->targets as $t) {
            $issues = $t['issues'] ?? [];
            usort($issues, fn ($a, $b) => array_search($a['level'], array_keys(self::PENALTY)) <=> array_search($b['level'], array_keys(self::PENALTY)));
            $count = fn ($level) => count(array_filter($issues, fn ($i) => $i['level'] === $level));
            $score = 100;
            foreach ($issues as $i) {
                $score -= self::PENALTY[$i['level']];
            }
            SeoAudit::updateOrCreate(['url_hash' => sha1($t['url'])], [
                'url' => $t['url'], 'locale' => $t['locale'], 'subject_type' => $t['type'], 'subject_id' => $t['id'], 'label' => Str::limit((string) $t['label'], 250),
                'status' => $t['status'], 'score' => max(0, $score), 'critical' => $count('critical'), 'warnings' => $count('warning'), 'notices' => $count('notice'),
                'title' => isset($t['title']) ? Str::limit($t['title'], 490) : null, 'description' => $t['description'] ?? null,
                'indexable' => $t['indexable'] ?? false, 'words' => $t['words'] ?? 0, 'inbound' => $t['inbound'] ?? 0,
                'issues' => $issues, 'checked_at' => now(),
            ]);
        }
        // pages that are no longer public leave the report
        SeoAudit::whereNotIn('url_hash', array_map(fn ($t) => sha1($t['url']), array_values($this->targets)))->delete();

        $audits = SeoAudit::all();

        return ['pages' => $audits->count(), 'score' => (int) round($audits->avg('score') ?? 0), 'critical' => (int) $audits->sum('critical'),
            'warnings' => (int) $audits->sum('warnings'), 'external_checked' => $this->externalChecked];
    }

    // ------------------------------------------------------------------ rendering

    /** Renders a URL through the application itself (no network, no hit counters, no sessions). */
    protected function fetch(string $url): array
    {
        $kernel = app(HttpKernel::class);
        $previous = app()->bound('request') ? app('request') : null;
        $locale = app()->getLocale();
        $request = Request::create($url, 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html', 'HTTP_USER_AGENT' => 'FerestrePartner-SEO-Inspector']);
        $request->attributes->set('fp.inspector', true);
        try {
            $response = $kernel->handle($request);

            return [$response->getStatusCode(), $response->getStatusCode() === 200 ? (string) $response->getContent() : null];
        } catch (\Throwable) {
            return [500, null];
        } finally {
            if ($previous) {
                app()->instance('request', $previous);
                Facade::clearResolvedInstance('request');
            }
            app()->setLocale($locale);
        }
    }

    /** What a search engine reads in the page, plus the checks that need only this page. */
    public function read(string $html): array
    {
        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $x = new DOMXPath($dom);
        $attr = fn (string $q, string $a = 'content') => ($n = $x->query($q)->item(0)) instanceof DOMElement ? trim($n->getAttribute($a)) : null;
        $issues = [];
        $add = function (string $code, string $level, string $message, array $detail = []) use (&$issues) {
            $issues[] = ['code' => $code, 'level' => $level, 'message' => $message, 'detail' => array_values(array_slice(array_unique($detail), 0, 30))];
        };

        $title = trim((string) $x->query('//head/title')->item(0)?->textContent);
        $description = $attr('//meta[@name="description"]');
        $robots = strtolower((string) $attr('//meta[@name="robots"]'));
        $canonicals = array_map(fn ($n) => trim($n->getAttribute('href')), iterator_to_array($x->query('//link[@rel="canonical"]')));
        $hreflang = [];
        foreach ($x->query('//link[@rel="alternate"][@hreflang]') as $n) {
            $hreflang[$n->getAttribute('hreflang')] = $n->getAttribute('href');
        }
        $main = $x->query('//main')->item(0) ?? $x->query('//body')->item(0);

        // title & description
        if ($title === '') {
            $add('title_missing', 'critical', 'Pagina nu are titlu (eticheta <title>). Completează „Titlu SEO” în editorul paginii.');
        } elseif (mb_strlen($title) < self::TITLE_MIN || mb_strlen($title) > self::TITLE_MAX) {
            $add('title_length', 'notice', sprintf('Titlul are %d caractere; Google afișează de obicei %d–%d. Scrie un „Titlu SEO” care descrie exact pagina.', mb_strlen($title), self::TITLE_MIN, 60), [$title]);
        }
        if (blank($description)) {
            $add('description_missing', 'warning', 'Lipsește descrierea pentru Google. Fără ea, Google alege singur un fragment din pagină. Completează „Descriere SEO” (cca 120–160 de caractere).');
        } elseif (mb_strlen($description) < self::DESC_MIN || mb_strlen($description) > self::DESC_MAX) {
            $add('description_length', 'notice', sprintf('Descrierea are %d caractere; recomandat %d–%d, ca să nu fie tăiată sau prea vagă.', mb_strlen($description), self::DESC_MIN, 160), [$description]);
        }

        // headings
        $h1 = array_map(fn ($n) => trim(preg_replace('/\s+/u', ' ', $n->textContent)), iterator_to_array($x->query('//h1')));
        if (! $h1) {
            $add('h1', 'critical', 'Pagina nu are titlu principal (H1). Fiecare pagină are nevoie de exact unul.');
        } elseif (count($h1) > 1) {
            $add('h1', 'warning', sprintf('Pagina are %d titluri principale (H1). Păstrează unul; în blocuri folosește „Titlu nivel 2/3”.', count($h1)), $h1);
        }
        $levels = [];
        foreach ($x->query('.//h1|.//h2|.//h3|.//h4|.//h5|.//h6', $main) as $n) {
            $levels[] = [(int) substr($n->nodeName, 1), trim(preg_replace('/\s+/u', ' ', $n->textContent))];
        }
        $skips = [];
        for ($i = 1, $prev = $levels[0][0] ?? 1; $i < count($levels); $i++) {
            if ($levels[$i][0] > $prev + 1) {
                $skips[] = sprintf('H%d „%s” după H%d', $levels[$i][0], Str::limit($levels[$i][1], 60), $prev);
            }
            $prev = $levels[$i][0];
        }
        if ($skips) {
            $add('headings', 'notice', 'Ierarhia titlurilor sare niveluri (ex. de la H2 direct la H4). Cititoarele de ecran și Google înțeleg mai greu structura.', $skips);
        }

        // images (content area): alt text and dimensions
        $noAlt = $junkAlt = $noSize = [];
        foreach ($x->query('.//img', $main) as $img) {
            if ($img->getAttribute('aria-hidden') === 'true' || $img->getAttribute('role') === 'presentation' || $x->query('ancestor::*[@aria-hidden="true"] | ancestor::template', $img)->length) {
                continue;
            }
            if (trim($img->getAttribute('src')) === '') {
                continue; // placeholder filled by script (gallery viewer)
            }
            $file = basename(parse_url($img->getAttribute('src'), PHP_URL_PATH) ?: $img->getAttribute('src'));
            $alt = trim($img->getAttribute('alt'));
            if (! $img->hasAttribute('alt') || $alt === '') {
                $noAlt[] = $file;
            } elseif (self::looksLikeFilename($alt)) {
                $junkAlt[] = $file.' — „'.$alt.'”';
            }
            if (! $img->getAttribute('width') || ! $img->getAttribute('height')) {
                $noSize[] = $file;
            }
        }
        if ($noAlt) {
            $add('images_alt', 'warning', sprintf('%d imagini fără text alternativ. Descrie pe scurt ce se vede (ex. „Ușă de intrare din aluminiu antracit, casă în Reghin”) în Biblioteca media.', count($noAlt)), $noAlt);
        }
        if ($junkAlt) {
            $add('images_alt_filename', 'warning', 'Text alternativ care e de fapt un nume de fișier sau un cod. Înlocuiește-l cu o descriere a imaginii.', $junkAlt);
        }
        if ($noSize) {
            $add('images_size', 'notice', 'Imagini fără lățime/înălțime declarate: pagina „sare” la încărcare (CLS).', $noSize);
        }

        // social sharing and structured data
        $missingOg = array_keys(array_filter(['og:title' => $attr('//meta[@property="og:title"]'), 'og:image' => $attr('//meta[@property="og:image"]')], 'blank'));
        if ($missingOg) {
            $add('open_graph', 'notice', 'Lipsesc date pentru distribuirea pe Facebook / WhatsApp / LinkedIn.', $missingOg);
        }
        $ld = iterator_to_array($x->query('//script[@type="application/ld+json"]'));
        $badLd = [];
        foreach ($ld as $n) {
            json_decode($n->textContent);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $badLd[] = Str::limit(trim($n->textContent), 80);
            }
        }
        if ($badLd) {
            $add('structured_data', 'critical', 'Date structurate (JSON-LD) invalide — Google le ignoră.', $badLd);
        } elseif (! $ld) {
            $add('structured_data', 'notice', 'Pagina nu are date structurate (JSON-LD).');
        }

        // links: content links on every page; header/footer links are the same everywhere and are checked on the home page
        $links = [];
        foreach ($x->query('//a[@href]') as $a) {
            $links[] = ['href' => trim($a->getAttribute('href')), 'main' => $this->inside($a, $main), 'text' => Str::limit(trim(preg_replace('/\s+/u', ' ', $a->textContent)), 50)];
        }

        $text = trim(preg_replace('/\s+/u', ' ', $this->textOf($main)));

        return [
            'title' => $title, 'description' => $description ?: null, 'canonicals' => $canonicals, 'hreflang' => $hreflang,
            'indexable' => ! str_contains($robots, 'noindex'), 'robots' => $robots, 'links' => $links, 'text' => $text,
            'words' => count(GeoSeo::words($text)), 'issues' => $issues,
        ];
    }

    protected function inside(\DOMNode $node, ?\DOMNode $container): bool
    {
        for ($n = $node; $n; $n = $n->parentNode) {
            if ($n === $container) {
                return true;
            }
        }

        return false;
    }

    protected function textOf(?\DOMNode $node): string
    {
        if (! $node) {
            return '';
        }
        $clone = $node->cloneNode(true);
        foreach (['script', 'style', 'noscript', 'template', 'svg', 'form'] as $tag) {
            foreach (iterator_to_array($clone->getElementsByTagName($tag)) as $el) {
                $el->parentNode->removeChild($el);
            }
        }

        return $clone->textContent;
    }

    public static function looksLikeFilename(string $alt): bool
    {
        return (bool) preg_match('/\.(jpe?g|png|webp|gif|avif|heic)\b|^(img|dsc|dscn|image|photo|foto|screenshot|whatsapp|untitled)\b[\w\s-]*\d|blob|\d{6,}|^[\w-]*_\w*_[\w-]*$/i', $alt);
    }

    // ------------------------------------------------------------------ checks across pages

    protected function crossChecks(): void
    {
        $ok = array_filter($this->targets, fn ($t) => $t['status'] === 200 && empty($t['empty']));
        $inbound = [];
        $urlByPath = [];
        foreach ($this->targets as $path => $t) {
            $urlByPath[$path] = $t['url'];
        }

        foreach ($ok as $path => $t) {
            $issues = $t['issues'];
            $add = function (string $code, string $level, string $message, array $detail = []) use (&$issues) {
                $issues[] = ['code' => $code, 'level' => $level, 'message' => $message, 'detail' => array_values(array_slice(array_unique($detail), 0, 30))];
            };

            // canonical
            if (! $t['canonicals']) {
                $add('canonical', 'warning', 'Pagina nu declară adresa canonică.');
            } elseif (count($t['canonicals']) > 1) {
                $add('canonical', 'critical', 'Pagina declară mai multe adrese canonice; Google le poate ignora pe toate.', $t['canonicals']);
            } else {
                $c = $t['canonicals'][0];
                $cPath = $this->internalPath($c);
                if (! str_starts_with($c, 'http')) {
                    $add('canonical', 'warning', 'Adresa canonică trebuie să fie completă (cu https://).', [$c]);
                } elseif ($cPath !== $path) {
                    $status = $cPath === null ? null : $this->statusOf($cPath);
                    if ($cPath === null || $status !== 200) {
                        $add('canonical', 'critical', 'Adresa canonică duce la o pagină care nu răspunde corect'.($status ? " ($status)" : '').'.', [$c]);
                    } else {
                        $add('canonical', 'notice', 'Canonical către altă pagină: Google va indexa doar acea pagină (corect pentru o lucrare netradusă sau o copie intenționată).', [$c]);
                    }
                }
            }

            // hreflang: valid targets, self reference, return links, x-default
            if ($t['hreflang']) {
                $problems = [];
                if (! in_array($t['url'], $t['hreflang'], true)) {
                    $problems[] = 'Lipsește referința către pagina însăși';
                }
                if (! isset($t['hreflang']['x-default'])) {
                    $problems[] = 'Lipsește x-default';
                }
                foreach ($t['hreflang'] as $code => $href) {
                    $hPath = $this->internalPath($href);
                    if ($hPath === null || $this->statusOf($hPath) !== 200) {
                        $problems[] = "$code → $href nu răspunde corect";
                    } elseif ($hPath !== $path && $code !== 'x-default' && isset($ok[$hPath]) && ! in_array($t['url'], $ok[$hPath]['hreflang'], true)) {
                        $problems[] = "$code → $href nu trimite înapoi către această pagină";
                    }
                }
                if ($problems) {
                    $add('hreflang', 'warning', 'Legăturile între versiunile de limbă (hreflang) nu sunt complete; Google poate arăta versiunea greșită a paginii.', $problems);
                }
            }

            // links
            $broken = $redirected = $externalBroken = $unknown = [];
            foreach ($t['links'] as $l) {
                if (! $l['main'] && empty($t['home'])) {
                    continue;
                }
                $href = $l['href'];
                if ($href === '' || str_starts_with($href, '#') || preg_match('/^(mailto|tel|javascript|sms|whatsapp|viber):/i', $href)) {
                    continue;
                }
                $lp = $this->internalPath($href, $path);
                if ($lp !== null) {
                    if ($lp !== $path) {
                        $inbound[$lp][$path] = true;
                    }
                    $status = $this->statusOf($lp);
                    if ($status === 301 || $status === 302) {
                        $redirected[] = $href.' („'.$l['text'].'”) → '.($this->redirectTarget($lp) ?? 'altă adresă');
                    } elseif ($status !== null && $status >= 400) {
                        $broken[] = $href.' („'.$l['text'].'”) — '.$status;
                    }
                } elseif (preg_match('#^https?://#i', $href)) {
                    $status = $this->externalStatus($href);
                    if ($status === null) {
                        $unknown[] = $href;
                    } elseif ($status !== false && (in_array($status, [404, 410], true) || $status >= 500)) {
                        $externalBroken[] = $href.' („'.$l['text'].'”) — '.$status;
                    }
                }
            }
            if ($broken || $externalBroken) {
                $add('links_broken', 'critical', 'Linkuri care duc la pagini inexistente. Corectează-le în editor sau adaugă o redirecționare.', array_merge($broken, $externalBroken));
            }
            if ($unknown) {
                $add('links_broken', 'notice', 'Linkuri către alte site-uri care nu au răspuns la ultima verificare (site oprit sau temporar indisponibil). Verifică-le manual.', $unknown);
            }
            if ($redirected) {
                $add('links_redirect', 'notice', 'Linkuri către adrese vechi, care trec printr-o redirecționare. Merg, dar e mai bine să indice direct adresa nouă.', $redirected);
            }

            if ($t['indexable'] && $t['words'] < self::THIN_WORDS && ! in_array($t['template'] ?? null, self::NO_LENGTH_CHECK, true) && $t['type'] !== 'project') {
                $add('thin_content', 'info', sprintf('Pagina are doar %d cuvinte în conținut. Paginile cu informații concrete (sisteme, avantaje, întrebări frecvente) sunt mai utile vizitatorilor și motoarelor de căutare.', $t['words']));
            }
            if (! $t['indexable']) {
                $add('noindex', 'info', 'Pagina nu apare în Google („noindex”). Corect pentru ciorne, lucrări de verificat sau pagini locale incomplete; altfel activează „Poate apărea în Google”.');
            }
            $this->targets[$path]['issues'] = $issues;
        }

        // inbound links, duplicates (only between pages meant for Google)
        $indexable = array_filter($ok, fn ($t) => $t['indexable']);
        foreach ($ok as $path => $t) {
            $this->targets[$path]['inbound'] = count($inbound[$path] ?? []);
            if (empty($t['home']) && $t['indexable'] && empty($inbound[$path])) {
                $this->push($path, 'orphan', 'warning', 'Nicio altă pagină a site-ului nu are link către această pagină (nici meniul). Vizitatorii și Google o găsesc greu: adaug-o în meniu sau într-o pagină înrudită.');
            }
        }
        foreach (['title' => 'title_duplicate', 'description' => 'description_duplicate'] as $field => $code) {
            $groups = [];
            foreach ($indexable as $path => $t) {
                if (filled($t[$field])) {
                    $groups[$t['locale']][mb_strtolower($t[$field])][] = $path;
                }
            }
            foreach ($groups as $byValue) {
                foreach ($byValue as $paths) {
                    if (count($paths) < 2) {
                        continue;
                    }
                    foreach ($paths as $p) {
                        $others = array_map(fn ($o) => $urlByPath[$o], array_diff($paths, [$p]));
                        $this->push($p, $code, 'warning', $field === 'title'
                            ? 'Același titlu ca alte pagini. Google nu știe pe care s-o arate; fă titlul specific paginii.'
                            : 'Aceeași descriere ca alte pagini. Scrie o descriere proprie fiecărei pagini.', $others);
                    }
                }
            }
        }
        $byLocale = [];
        foreach ($indexable as $path => $t) {
            if ($t['words'] >= 80) {
                $byLocale[$t['locale']][$path] = $t['text'];
            }
        }
        foreach ($byLocale as $texts) {
            $paths = array_keys($texts);
            for ($i = 0; $i < count($paths); $i++) {
                for ($j = $i + 1; $j < count($paths); $j++) {
                    $a = $paths[$i];
                    $b = $paths[$j];
                    $ab = GeoSeo::overlap($texts[$a], $texts[$b]);
                    $ba = GeoSeo::overlap($texts[$b], $texts[$a]);
                    if ($ab >= self::DUPLICATE_OVERLAP) {
                        $this->push($a, 'duplicate_content', 'warning', sprintf('Textul paginii se regăsește %d%% în altă pagină. Rescrie-l sau unește paginile (cu redirecționare).', round($ab * 100)), [$urlByPath[$b]]);
                    }
                    if ($ba >= self::DUPLICATE_OVERLAP) {
                        $this->push($b, 'duplicate_content', 'warning', sprintf('Textul paginii se regăsește %d%% în altă pagină. Rescrie-l sau unește paginile (cu redirecționare).', round($ba * 100)), [$urlByPath[$a]]);
                    }
                }
            }
        }

        foreach ($this->targets as $path => $t) {
            if ($t['status'] !== 200 || ! empty($t['empty'])) {
                $this->targets[$path]['issues'] = [['code' => 'status', 'level' => 'critical', 'message' => "Pagina publicată răspunde cu codul {$t['status']} în loc de 200. Verifică pagina sau statusul ei.", 'detail' => []]];
            }
        }
    }

    /** Add an issue to a page, merging details when the same issue was already added. */
    protected function push(string $path, string $code, string $level, string $message, array $detail = []): void
    {
        foreach ($this->targets[$path]['issues'] as &$i) {
            if ($i['code'] === $code && $i['message'] === $message) {
                $i['detail'] = array_values(array_unique(array_merge($i['detail'], $detail)));

                return;
            }
        }
        $this->targets[$path]['issues'][] = ['code' => $code, 'level' => $level, 'message' => $message, 'detail' => array_values(array_slice(array_unique($detail), 0, 30))];
    }

    // ------------------------------------------------------------------ links

    /** Path of a link on this site (with the trailing-slash convention kept), null for other sites. */
    protected function internalPath(string $href, string $base = '/'): ?string
    {
        $u = parse_url($href);
        if ($u === false) {
            return null;
        }
        $host = strtolower($u['host'] ?? '');
        if ($host !== '' && ! in_array($host, $this->hosts(), true)) {
            return null;
        }
        $path = $u['path'] ?? '/';
        if ($host === '' && ! str_starts_with($path, '/')) {
            $path = rtrim($base, '/').'/'.$path; // relative link
        }

        return rawurldecode($path === '' ? '/' : $path);
    }

    protected function hosts(): array
    {
        return array_values(array_unique(array_filter(array_map('strtolower', array_merge([parse_url(config('app.url'), PHP_URL_HOST)], (array) config('app.site_hosts', []))))));
    }

    protected function path(string $url): string
    {
        return rawurldecode(parse_url($url, PHP_URL_PATH) ?: '/');
    }

    /** HTTP status of an internal path, without counting redirect hits or creating sessions. */
    protected function statusOf(string $path): ?int
    {
        if (isset($this->targets[$path]['status'])) {
            return $this->targets[$path]['status'];
        }
        if (array_key_exists($path, $this->linkStatus)) {
            return $this->linkStatus[$path];
        }
        if (preg_match('#^/(admin|livewire|formular|admin-files)(/|$)#', $path)) {
            return $this->linkStatus[$path] = null;
        }
        if (preg_match('#^/(media|build|images|fonts|storage)/#', $path) || preg_match('/\.[a-z0-9]{2,5}$/i', $path) && ! in_array($path, ['/sitemap.xml', '/robots.txt', '/llms.txt'], true)) {
            return $this->linkStatus[$path] = is_file(public_path(ltrim($path, '/'))) ? 200 : 404;
        }
        $rule = Redirect::where('source_hash', sha1(Redirect::normalize($path)))->where('is_active', true)->first();
        if ($rule) {
            return $this->linkStatus[$path] = ($rule->code === 410 || ! $rule->target) ? 410 : $rule->code;
        }
        [$status] = $this->fetch(rtrim(url('/'), '/').$path); // url() would drop the trailing slash

        return $this->linkStatus[$path] = $status;
    }

    protected function redirectTarget(string $path): ?string
    {
        $rule = Redirect::where('source_hash', sha1(Redirect::normalize($path)))->first();

        return $rule?->target ?? (str_ends_with($path, '/') ? null : $path.'/');
    }

    /** int = HTTP status; null = site unreachable; false = not checked (limit reached or checks switched off). */
    protected function externalStatus(string $url): int|null|false
    {
        $hash = sha1($url);
        $cached = SeoLinkCheck::where('url_hash', $hash)->first();
        if ($cached && $cached->checked_at->gt(now()->subDays(self::EXTERNAL_TTL_DAYS))) {
            return $cached->status;
        }
        if (! $this->external || $this->externalChecked >= self::EXTERNAL_PER_RUN) {
            return $cached ? $cached->status : false;
        }
        $this->externalChecked++;
        $status = null;
        $error = null;
        try {
            $client = Http::timeout(8)->connectTimeout(5)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; FerestrePartner-LinkCheck/1.0)'])->withoutRedirecting();
            $res = $client->head($url);
            if (in_array($res->status(), [403, 405, 501], true)) {
                $res = $client->get($url);
            }
            $status = $res->status();
            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $status = Http::timeout(8)->connectTimeout(5)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; FerestrePartner-LinkCheck/1.0)'])->get($url)->status();
            }
            // sites that block automated checks are not reported as broken
            if (in_array($status, [401, 403, 429, 999], true)) {
                $status = 200;
            }
        } catch (\Throwable $e) {
            $error = Str::limit($e->getMessage(), 250);
        }
        SeoLinkCheck::updateOrCreate(['url_hash' => $hash], ['url' => Str::limit($url, 990, ''), 'status' => $status, 'error' => $error, 'checked_at' => now()]);

        return $status;
    }
}

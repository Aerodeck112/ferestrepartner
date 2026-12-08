<?php

namespace App\Services\Ai;

use App\Models\AiChunk;
use App\Models\AiKnowledge;
use App\Models\Setting;
use App\Services\SeoInspector;
use App\Support\AiSettings;
use App\Support\Locales;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Partner AI's knowledge (RAG, brief §14): only what the company has published or approved —
 * public pages and projects (read exactly as visitors see them), company facts, service areas and the
 * "Cunoștințe aprobate" entered in the admin. Each source group can be switched off in the settings.
 * Search: word-stem matching with BM25 ranking, per language (Romanian as fallback).
 */
class KnowledgeBase
{
    public const CHUNK_CHARS = 1100;

    protected const STOP = ['si', 'sau', 'de', 'la', 'in', 'cu', 'pe', 'pentru', 'din', 'care', 'este', 'sunt', 'un', 'o', 'a', 'al', 'ale', 'ai',
        'mai', 'ce', 'cum', 'nu', 'da', 'se', 'sa', 'ca', 'le', 'lor', 'the', 'and', 'or', 'of', 'to', 'in', 'for', 'is', 'are', 'a', 'an', 'with',
        'what', 'how', 'le', 'la', 'les', 'des', 'du', 'et', 'ou', 'un', 'une', 'pour', 'avec', 'est', 'az', 'es', 'egy', 'hogy', 'nem', 'van',
        'vagy', 'meg', 'eu', 'vreau', 'imi', 'mi', 'am', 'aveti', 'puteti', 'buna', 'ziua', 'va', 'rog', 'multumesc'];

    /** Rebuilds the whole index. Returns the number of passages per source. */
    public function rebuild(): array
    {
        $chunks = collect();
        $sources = AiSettings::sources();

        if (array_intersect($sources, ['pages', 'projects', 'areas'])) {
            $inspector = app(SeoInspector::class);
            $restore = ['app.noindex' => config('app.noindex'), 'session.driver' => config('session.driver')];
            config(['app.noindex' => false, 'session.driver' => 'array']);
            try {
                foreach ($inspector->targets() as $t) {
                    $source = match ($t['type']) {
                        'project' => 'projects',
                        'geo_page' => 'areas',
                        'system' => 'areas',
                        default => 'pages',
                    };
                    if (! in_array($source, $sources, true) || in_array($t['template'] ?? null, ['quote', 'configurator'], true)) {
                        continue;
                    }
                    [$status, $html] = $inspector->fetch($t['url']);
                    if ($status !== 200 || ! $html) {
                        continue;
                    }
                    foreach ($this->sections($html) as $s) {
                        foreach ($this->split($s['text']) as $part) {
                            $chunks->push(['source' => $source, 'ref' => $t['type'].':'.($t['id'] ?? Str::slug($t['label'])), 'locale' => $t['locale'],
                                'title' => Str::limit(trim($t['label'].($s['heading'] ? ' — '.$s['heading'] : '')), 250, ''), 'url' => $t['url'], 'body' => $part]);
                        }
                    }
                }
            } finally {
                config($restore);
            }
        }
        if (in_array('company', $sources, true)) {
            foreach (Locales::activeCodes() as $l) {
                $chunks->push(['source' => 'company', 'ref' => 'company', 'locale' => $l, 'title' => 'Ferestre Partner — date firmă',
                    'url' => null, 'body' => self::companyFacts($l)]);
            }
        }
        if (in_array('knowledge', $sources, true)) {
            $chunks = $chunks->merge($this->knowledgeChunks());
        }

        AiChunk::query()->delete();
        foreach ($chunks->chunk(200) as $batch) {
            AiChunk::insert($batch->map(fn ($c) => $c + ['terms' => implode(' ', self::terms($c['title'].' '.$c['body'])),
                'created_at' => now(), 'updated_at' => now()])->values()->all());
        }
        $this->flush();

        return $chunks->countBy('source')->all();
    }

    /** Re-indexes only the approved knowledge (after an edit in the admin), without rendering pages. */
    public function refreshKnowledge(): void
    {
        AiChunk::where('source', 'knowledge')->delete();
        if (in_array('knowledge', AiSettings::sources(), true)) {
            foreach ($this->knowledgeChunks() as $c) {
                AiChunk::create($c + ['terms' => implode(' ', self::terms($c['title'].' '.$c['body']))]);
            }
        }
        $this->flush();
    }

    protected function knowledgeChunks(): Collection
    {
        return AiKnowledge::where('is_active', true)->whereNotNull('approved_at')->get()->flatMap(fn (AiKnowledge $k) => collect($this->split(strip_tags($k->body)))
            ->map(fn ($part) => ['source' => 'knowledge', 'ref' => 'knowledge:'.$k->id, 'locale' => $k->locale, 'title' => $k->title, 'url' => $k->url, 'body' => $part]));
    }

    public function flush(): void
    {
        foreach (array_unique([...Locales::activeCodes(), 'ro']) as $l) {
            Cache::forget('fp.ai.chunks.'.$l);
        }
    }

    /**
     * The passages that best match the question, in the visitor's language with Romanian as fallback.
     *
     * @return array<int, array{id: int, title: string, url: ?string, body: string, source: string}>
     */
    public function search(string $query, string $locale, int $limit = 6): array
    {
        $q = array_unique(self::terms($query));
        if (! $q) {
            return [];
        }
        $docs = $this->docs($locale);
        if ($locale !== 'ro' && count($docs) < 20) {
            $docs = array_merge($docs, $this->docs('ro'));
        }
        if (! $docs) {
            return [];
        }
        $n = count($docs);
        $avg = array_sum(array_map(fn ($d) => $d['len'], $docs)) / $n;
        $df = [];
        foreach ($q as $term) {
            $df[$term] = count(array_filter($docs, fn ($d) => isset($d['tf'][$term])));
        }
        $scored = [];
        foreach ($docs as $i => $d) {
            $score = 0.0;
            foreach ($q as $term) {
                if (! ($tf = $d['tf'][$term] ?? 0)) {
                    continue;
                }
                $idf = log(1 + ($n - $df[$term] + 0.5) / ($df[$term] + 0.5));
                $score += $idf * ($tf * 2.2) / ($tf + 1.2 * (0.25 + 0.75 * $d['len'] / max(1, $avg)));
            }
            if ($score > 0) {
                $scored[$i] = $score;
            }
        }
        arsort($scored);
        $out = [];
        $seen = [];
        foreach (array_keys($scored) as $i) {
            $d = $docs[$i];
            $key = $d['url'].'|'.mb_substr($d['body'], 0, 80);
            if (isset($seen[$key])) {
                continue; // the same passage in RO and in the fallback list
            }
            $seen[$key] = true;
            $out[] = ['id' => $d['id'], 'title' => $d['title'], 'url' => $d['url'], 'body' => $d['body'], 'source' => $d['source']];
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    protected function docs(string $locale): array
    {
        return Cache::remember('fp.ai.chunks.'.$locale, 3600, fn () => AiChunk::where('locale', $locale)->get()->map(function (AiChunk $c) {
            $terms = explode(' ', $c->terms);

            return ['id' => $c->id, 'title' => $c->title, 'url' => $c->url, 'body' => $c->body, 'source' => $c->source,
                'tf' => array_count_values($terms), 'len' => count($terms)];
        })->all());
    }

    /** Lower case, no diacritics, no stop words, cut to a 6-letter stem ("ferestre", "ferestrele" → "ferest"). */
    public static function terms(string $text): array
    {
        $text = Str::lower(Str::ascii($text));
        preg_match_all('/[a-z0-9]+/', $text, $m);

        return array_values(array_map(fn ($w) => mb_substr($w, 0, 6), array_filter($m[0], fn ($w) => strlen($w) > 1 && ! in_array($w, self::STOP, true))));
    }

    /** Company facts from Admin › Setări › Date firmă (never invented). */
    public static function companyFacts(string $locale): string
    {
        $c = fn ($k) => Setting::get('company', $k);
        $hours = (array) Setting::get('company', 'hours', []);
        $lines = array_filter([
            'Firma: '.trim(($c('brand') ?: 'Ferestre Partner').($c('legal_name') ? ' ('.$c('legal_name').')' : '')),
            $c('founded') ? 'Înființată în '.$c('founded').' ('.(now()->year - (int) $c('founded')).' de ani de activitate)' : null,
            trim(implode(', ', array_filter([$c('street'), $c('city'), $c('county')]))) ? 'Showroom / adresă: '.implode(', ', array_filter([$c('street'), $c('city'), $c('county'), $c('postal_code')])) : null,
            $c('phone') ? 'Telefon: '.$c('phone') : null,
            $c('whatsapp') ? 'WhatsApp: '.$c('whatsapp') : null,
            $c('email') ? 'E-mail: '.$c('email') : null,
            ($hours[$locale] ?? $hours['ro'] ?? null) ? 'Program: '.($hours[$locale] ?? $hours['ro']) : null,
        ]);

        return implode("\n", $lines);
    }

    /**
     * The readable content of a rendered page: <main> without forms, scripts, decorative or hidden parts,
     * split at h2/h3 headings so each passage keeps its context.
     *
     * @return array<int, array{heading: ?string, text: string}>
     */
    public function sections(string $html): array
    {
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        $xp = new \DOMXPath($dom);
        $main = $xp->query('//main')->item(0);
        if (! $main) {
            return [];
        }
        foreach (iterator_to_array($xp->query('.//script|.//style|.//noscript|.//template|.//svg|.//form|.//nav|.//*[@aria-hidden="true"]|.//*[@hidden]', $main)) as $el) {
            $el->parentNode?->removeChild($el);
        }
        $out = [['heading' => null, 'text' => '']];
        foreach ($xp->query('.//h1|.//h2|.//h3|.//h4|.//p|.//li|.//dt|.//dd|.//td|.//th|.//figcaption|.//blockquote', $main) as $el) {
            // skip containers whose text is collected through their children (e.g. <li><p>…</p></li>)
            if ($xp->query('.//p|.//li', $el)->length && ! in_array($el->nodeName, ['h1', 'h2', 'h3', 'h4'], true)) {
                continue;
            }
            $text = trim(preg_replace('/\s+/u', ' ', $el->textContent));
            if ($text === '') {
                continue;
            }
            if (in_array($el->nodeName, ['h2', 'h3'], true)) {
                $out[] = ['heading' => Str::limit($text, 120, ''), 'text' => ''];
            } else {
                $out[array_key_last($out)]['text'] .= ($el->nodeName === 'li' ? '- ' : '').$text."\n";
            }
        }

        return array_values(array_filter($out, fn ($s) => mb_strlen(trim($s['text'])) >= 40));
    }

    /** Splits long text at line ends into passages of about CHUNK_CHARS characters. */
    protected function split(string $text): array
    {
        $parts = [];
        $cur = '';
        foreach (preg_split('/\n+/u', trim($text)) as $line) {
            if ($cur !== '' && mb_strlen($cur) + mb_strlen($line) > self::CHUNK_CHARS) {
                $parts[] = trim($cur);
                $cur = '';
            }
            $cur .= mb_substr($line, 0, self::CHUNK_CHARS * 2)."\n";
        }
        if (trim($cur) !== '') {
            $parts[] = trim($cur);
        }

        return $parts;
    }
}

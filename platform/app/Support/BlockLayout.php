<?php

namespace App\Support;

use App\Models\Media;
use App\Models\Redirect;

/**
 * Turns a page's flat list of content blocks (most of them imported from the old site's page builder) into layout
 * segments, so text and images sit side by side instead of one under the other in a narrow column:
 *
 *  - cards:   product listings — a heading followed by a link button, with the image next to it → a grid of cards;
 *  - gallery: two or more images in a row, each optionally followed by a short caption heading → a photo grid;
 *  - features: short texts each paired with a small icon ("Securitate: …" + a lock) → a list of icon + text;
 *  - row:     a run of text next to one image → text and image side by side (the side alternates down the page);
 *  - prose / figure / block: everything else, rendered as before.
 *
 * Nothing is dropped or reordered beyond moving an image beside the text it already stood next to; headings keep their
 * order, so the document outline (and what search engines read) stays the same.
 */
final class BlockLayout
{
    private const TEXT = ['heading', 'paragraph', 'list', 'table', 'faq'];

    /** @var array<string, string|null> */
    private static array $hrefCache = [];

    /** @var array<int, Media> */
    private static $media = [];

    /**
     * @param  iterable<int, Media>  $media  the page's images by id (their sizes tell icons from photos)
     * @return list<array<string, mixed>>
     */
    public static function segments(array $blocks, iterable $media = []): array
    {
        self::$media = collect($media)->all();
        $b = array_values(array_filter($blocks, fn ($x) => is_array($x) && isset($x['type'])));
        $n = count($b);
        $out = [];
        $rows = 0;
        $i = 0;
        while ($i < $n) {
            if ($seg = self::features($b, $i)) {
                [$out[], $i] = $seg;

                continue;
            }
            if ($seg = self::cards($b, $i)) {
                [$out[], $i] = $seg;

                continue;
            }
            if ($seg = self::gallery($b, $i)) {
                [$out[], $i] = $seg;

                continue;
            }
            $type = $b[$i]['type'];
            if (in_array($type, self::TEXT, true)) {
                $j = $i;
                while ($j < $n && in_array($b[$j]['type'], self::TEXT, true) && ! self::cardAt($b, $j) && ($j === $i || ! self::features($b, $j))) {
                    $j++;
                }
                $text = array_slice($b, $i, $j - $i);
                if ($j === $i) { // a card pattern starts here but did not make a card run: render the heading plainly
                    $out[] = ['kind' => 'prose', 'blocks' => [$b[$i]]];
                    $i++;

                    continue;
                }
                if (self::singleImage($b, $j) && self::hasBody($text)) {
                    $out[] = ['kind' => 'row', 'text' => $text, 'image' => $b[$j], 'flip' => $rows++ % 2 === 1, 'imageFirst' => false];
                    $i = $j + 1;

                    continue;
                }
                $out[] = ['kind' => 'prose', 'blocks' => $text];
                $i = $j;

                continue;
            }
            if ($type === 'image') {
                // an image followed by text (and not part of a gallery or a card) goes beside that text
                $j = $i + 1;
                while ($j < $n && in_array($b[$j]['type'], self::TEXT, true) && ! self::cardAt($b, $j) && ! self::features($b, $j)) {
                    $j++;
                }
                if (! self::isIcon($b, $i) && $j > $i + 1 && self::hasBody(array_slice($b, $i + 1, $j - $i - 1))) {
                    $out[] = ['kind' => 'row', 'text' => array_slice($b, $i + 1, $j - $i - 1), 'image' => $b[$i], 'flip' => $rows++ % 2 === 1, 'imageFirst' => true];
                    $i = $j;

                    continue;
                }
                $out[] = ['kind' => 'figure', 'image' => $b[$i]];
                $i++;

                continue;
            }
            $out[] = ['kind' => 'block', 'block' => $b[$i]];
            $i++;
        }

        // neighbouring prose segments read as one
        $merged = [];
        foreach ($out as $s) {
            $last = array_key_last($merged);
            if ($s['kind'] === 'prose' && $last !== null && $merged[$last]['kind'] === 'prose') {
                $merged[$last]['blocks'] = array_merge($merged[$last]['blocks'], $s['blocks']);
            } else {
                $merged[] = $s;
            }
        }

        return $merged;
    }

    /** Blocks laid out as the old site had them (rows of columns, sized pictures, spacers): drawn as they are. */
    public static function structured(array $blocks): bool
    {
        foreach ($blocks as $b) {
            $t = $b['type'] ?? '';
            if (in_array($t, ['row', 'spacer', 'divider', 'gallery', 'banner'], true) || ($t === 'image' && isset($b['w']))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Flat blocks with row markers → a tree: ['kind' => 'row', 'cols' => [['w' => 50, 'nodes' => [...]]], 'valign']
     * or ['kind' => 'block', 'b' => block, 'i' => position in the flat list]. A row left open is closed at the end;
     * column widths that do not add up are shared out in proportion.
     */
    public static function tree(array $blocks): array
    {
        $root = ['nodes' => []];
        $stack = [&$root];
        foreach (array_values($blocks) as $i => $b) {
            $t = $b['type'] ?? '';
            $top = &$stack[count($stack) - 1];
            if ($t === 'row') {
                $ws = array_values(array_filter(array_map('floatval', (array) ($b['cols'] ?? [])), fn ($w) => $w > 0)) ?: [50, 50];
                $sum = array_sum($ws);
                $row = ['kind' => 'row', 'valign' => $b['valign'] ?? null, 'max' => (int) ($b['max'] ?? 0), 'cols' => array_map(fn ($w) => ['w' => $sum > 101 || $sum < 95 ? round(100 * $w / $sum, 1) : $w, 'nodes' => []], $ws), 'at' => 0];
                if (count($stack) > 1) { // a row inside a column
                    $top['cols'][$top['at']]['nodes'][] = $row;
                    $k = array_key_last($top['cols'][$top['at']]['nodes']);
                    $stack[] = &$top['cols'][$top['at']]['nodes'][$k];
                } else {
                    $top['nodes'][] = $row;
                    $k = array_key_last($top['nodes']);
                    $stack[] = &$top['nodes'][$k];
                }
                unset($top);

                continue;
            }
            if ($t === 'col') {
                if (count($stack) > 1 && $top['at'] < count($top['cols']) - 1) {
                    $top['at']++;
                }
                unset($top);

                continue;
            }
            if ($t === 'row_end') {
                if (count($stack) > 1) {
                    array_pop($stack);
                }
                unset($top);

                continue;
            }
            $node = ['kind' => 'block', 'b' => $b, 'i' => $i];
            if (count($stack) > 1) {
                $top['cols'][$top['at']]['nodes'][] = $node;
            } else {
                $top['nodes'][] = $node;
            }
            unset($top);
        }

        return $root['nodes'];
    }

    /** Column width → one of the width classes the stylesheet has (lay-w…). */
    public static function widthClass(float $w): string
    {
        $steps = [10, 12, 15, 17, 20, 25, 30, 33, 35, 40, 41, 45, 50, 55, 59, 60, 65, 67, 70, 75, 80, 83, 85, 90, 100];
        $best = 100;
        foreach ($steps as $s) {
            if (abs($s - $w) < abs($best - $w)) {
                $best = $s;
            }
        }

        return 'lay-w'.$best;
    }

    /** A short heading right after an image, labelling it ("INOX 180" under a door model). */
    public static function isCaption(array $b, int $k, bool $paragraphs = false): bool
    {
        $h = $b[$k] ?? null;
        if (! in_array($h['type'] ?? null, $paragraphs ? ['heading', 'paragraph'] : ['heading'], true) || ($b[$k - 1]['type'] ?? null) !== 'image') {
            return false;
        }
        $text = trim((string) ($h['text'] ?? ''));
        if ($text === '') {
            return false;
        }

        return $h['type'] === 'heading' ? mb_strlen($text) <= 60 && (int) ($h['level'] ?? 2) >= 4 : mb_strlen($text) <= 90;
    }

    /** A small, roughly square picture: a pictogram, not a photo. */
    private static function isIcon(array $b, int $k): bool
    {
        if (($b[$k]['type'] ?? null) !== 'image') {
            return false;
        }
        $m = self::$media[$b[$k]['media_id'] ?? 0] ?? null;

        return $m && $m->width && $m->height && $m->width <= 260 && $m->height <= 260;
    }

    /** @return array{0: array<string, mixed>, 1: int}|null */
    private static function features(array $b, int $i): ?array
    {
        foreach ([true, false] as $textFirst) {
            $items = [];
            $k = $i;
            while (true) {
                [$t, $ic] = $textFirst ? [$k, $k + 1] : [$k + 1, $k];
                if (($b[$t]['type'] ?? null) !== 'paragraph' || ! self::isIcon($b, $ic)) {
                    break;
                }
                $items[] = ['image' => $b[$ic], 'text' => $b[$t]['text']];
                $k += 2;
            }
            if (count($items) >= 2) {
                return [['kind' => 'features', 'items' => $items], $k];
            }
        }

        return null;
    }

    /** Text worth setting beside an image: more than a lone heading. */
    private static function hasBody(array $text): bool
    {
        return collect($text)->contains(fn ($x) => $x['type'] !== 'heading');
    }

    /** A heading immediately followed by a link button: one product of a listing. */
    private static function cardAt(array $b, int $k): bool
    {
        return ($b[$k]['type'] ?? null) === 'heading' && ($b[$k + 1]['type'] ?? null) === 'button';
    }

    private static function singleImage(array $b, int $k): bool
    {
        return ($b[$k]['type'] ?? null) === 'image' && ! self::isIcon($b, $k) && ! self::cardAt($b, $k + 1)
            && ($b[$k + 1]['type'] ?? null) !== 'image' && ! self::isCaption($b, $k + 1) && ! self::gallery($b, $k);
    }

    /** @return array{0: array<string, mixed>, 1: int}|null */
    private static function cards(array $b, int $i): ?array
    {
        $items = [];
        $k = $i;
        while (true) {
            $img = null;
            $s = $k;
            if (($b[$s]['type'] ?? null) === 'image' && self::cardAt($b, $s + 1)) {
                $img = $b[$s];
                $s++;
            }
            if (! self::cardAt($b, $s)) {
                break;
            }
            $head = $b[$s];
            $btn = $b[$s + 1];
            $e = $s + 2;
            // the image after the button belongs to this item unless it opens the next one
            if (! $img && ($b[$e]['type'] ?? null) === 'image' && ! self::cardAt($b, $e + 1)) {
                $img = $b[$e];
                $e++;
            }
            $items[] = ['image' => $img, 'heading' => $head, 'text' => trim((string) ($btn['text'] ?? '')), 'href' => self::href((string) ($btn['href'] ?? ''))];
            $k = $e;
        }

        return count($items) >= 2 ? [['kind' => 'cards', 'items' => $items], $k] : null;
    }

    /** @return array{0: array<string, mixed>, 1: int}|null */
    private static function gallery(array $b, int $i): ?array
    {
        if (($b[$i]['type'] ?? null) !== 'image' || self::cardAt($b, $i + 1)) {
            return null;
        }
        $items = [];
        $k = $i;
        // short captions may be paragraphs only when at least two pictures in a row have one ("Motor … cu lanț" under each motor)
        $pairs = 0;
        for ($p = $i; ($b[$p]['type'] ?? null) === 'image' && ! self::isIcon($b, $p) && self::isCaption($b, $p + 1, true); $p += 2) {
            $pairs++;
        }
        $paragraphs = $pairs >= 2;
        while (($b[$k]['type'] ?? null) === 'image' && ! self::cardAt($b, $k + 1) && ! self::isIcon($b, $k)) {
            $cap = null;
            if (self::isCaption($b, $k + 1, $paragraphs)) {
                $cap = trim((string) $b[$k + 1]['text']);
            }
            $items[] = ['image' => $b[$k], 'caption' => $cap];
            $k += $cap !== null ? 2 : 1;
        }

        return count($items) >= 2 ? [['kind' => 'gallery', 'items' => $items], $k] : null;
    }

    /** An address of the old site → this site's current address (redirect map applied), so links skip the 301. */
    public static function href(string $href): ?string
    {
        if (array_key_exists($href, self::$hrefCache)) {
            return self::$hrefCache[$href];
        }
        $path = preg_replace('#^https?://(www\.)?ferestrepartner\.ro#', '', trim($href));
        if ($path === '' || $path === '#') {
            return self::$hrefCache[$href] = null;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $path)) {   // other sites, e-mail and phone only (never javascript: or data:)
            return self::$hrefCache[$href] = preg_match('#^(https?:|mailto:|tel:)#i', $path) ? $path : null;
        }
        $target = Redirect::where('source_hash', sha1(Redirect::normalize(parse_url($path, PHP_URL_PATH) ?: '/')))->where('is_active', true)->value('target');

        return self::$hrefCache[$href] = $target ?: $path;
    }
}

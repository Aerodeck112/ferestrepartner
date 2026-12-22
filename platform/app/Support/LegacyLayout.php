<?php

namespace App\Support;

/**
 * The old site's page layout (migration/tools/09_layout.js: sections → columns → widgets, read from the archived pages
 * as the old site showed them) → this platform's flat block list.
 *
 * Columns are kept with markers, so every other part of the platform (translations, SEO, the tablet, the page editor)
 * still reads one flat list of blocks:
 *
 *   {type: row, cols: [41, 59], valign}  …blocks of column 1…  {type: col}  …column 2…  {type: row_end}
 *
 * Images keep the width they had in their column (w, % of the column), their alignment and their link; paragraphs keep
 * bold, italic and links (format: html); headings keep their alignment; the old spacers keep the rhythm of the page.
 */
final class LegacyLayout
{
    /**
     * @param  list<array{cols: list<array{w: float, blocks: list<array>}>, valign?: string}>  $sections
     * @return list<array<string, mixed>> blocks; images and gallery items still carry the old address in src
     */
    public static function flatten(array $sections): array
    {
        $out = [];
        foreach ($sections as $s) {
            self::row($s, $out, true);
        }

        return self::tidy($out);
    }

    private static function row(array $row, array &$out, bool $top = false): void
    {
        $cols = array_values(array_filter($row['cols'] ?? [], fn ($c) => is_array($c)));
        // a section shown over a background photo: the photo as a banner, a short text of the section written on it
        if (! empty($row['bg']['src'])) {
            $inner = [];
            foreach ($cols as $c) {
                self::blocks($c['blocks'] ?? [], $inner);
            }
            $short = collect($inner)->every(fn ($b) => in_array($b['type'], ['heading', 'paragraph', 'spacer'], true))
                && mb_strlen(collect($inner)->map(fn ($b) => RichText::plain($b['text'] ?? ''))->implode(' ')) <= 220;
            $out[] = array_filter(['type' => 'banner', 'src' => $row['bg']['src'], 'r' => (float) ($row['bg']['r'] ?? 1.78),
                'text' => $short ? trim(collect($inner)->map(fn ($b) => RichText::plain($b['text'] ?? ''))->filter()->implode("\n")) : null]);
            if (! $short) {
                $out = array_merge($out, $inner);
            }

            return;
        }
        // a column painted with a photo and nothing else: the photo, at the column's proportions
        foreach ($cols as $k => $c) {
            if (! empty($c['bg']['src']) && ! self::meaningful($c['blocks'] ?? [])) {
                $cols[$k]['blocks'] = [['type' => 'banner', 'src' => $c['bg']['src'], 'r' => (float) ($c['bg']['r'] ?? 1.33)]];
            }
        }
        $filled = array_values(array_filter($cols, fn ($c) => self::meaningful($c['blocks'] ?? [])));
        if (! $filled) {
            return;
        }
        // the old page kept this part in a narrower column than the page
        $max = (int) ($row['max'] ?? 0);
        if ($top && $max >= 400 && $max < 1100) {
            $out[] = ['type' => 'row', 'cols' => [100], 'max' => $max];
            $row['max'] = 0;
            self::row($row, $out);
            $out[] = ['type' => 'row_end'];

            return;
        }
        // one column across the page (or one used column of a full-width row): its blocks, no row
        if (count($cols) === 1 || (count($filled) === 1 && ($filled[0]['w'] ?? 100) >= 90)) {
            self::blocks($filled[0]['blocks'], $out);

            return;
        }
        $out[] = array_filter(['type' => 'row', 'cols' => array_map(fn ($c) => round((float) ($c['w'] ?? 0), 1), $cols), 'valign' => $row['valign'] ?? null]);
        foreach ($cols as $i => $c) {
            if ($i > 0) {
                $out[] = ['type' => 'col'];
            }
            if (self::meaningful($c['blocks'] ?? [])) {
                self::blocks($c['blocks'], $out);
            }
        }
        $out[] = ['type' => 'row_end'];
    }

    /** Something to show: not only spacers and dividers. */
    private static function meaningful(array $blocks): bool
    {
        foreach ($blocks as $b) {
            if (! in_array($b['type'] ?? '', ['spacer', 'divider'], true)) {
                return true;
            }
        }

        return false;
    }

    private static function blocks(array $blocks, array &$out): void
    {
        // spacers only between things, never at the top or bottom of a column
        while ($blocks && ($blocks[0]['type'] ?? '') === 'spacer') {
            array_shift($blocks);
        }
        while ($blocks && (end($blocks)['type'] ?? '') === 'spacer') {
            array_pop($blocks);
        }
        foreach ($blocks as $b) {
            $type = $b['type'] ?? '';
            switch ($type) {
                case 'section':
                    self::row($b, $out);
                    break;
                case 'heading':
                    $out[] = array_filter(['type' => 'heading', 'level' => (string) max(2, min(6, (int) ($b['level'] ?? 2))), 'text' => trim($b['text']), 'align' => $b['align'] ?? null]);
                    break;
                case 'paragraph':
                    $html = RichText::clean((string) ($b['html'] ?? ''));
                    if (RichText::plain($html) !== '') {
                        $out[] = array_filter(['type' => 'paragraph', 'text' => $html, 'format' => 'html', 'align' => $b['align'] ?? null]);
                    }
                    break;
                case 'list':
                    $items = array_values(array_filter(array_map(fn ($i) => RichText::clean((string) $i), $b['items'] ?? []), fn ($i) => RichText::plain($i) !== ''));
                    if ($items) {
                        $out[] = ['type' => 'list', 'ordered' => (bool) ($b['ordered'] ?? false), 'items' => $items, 'format' => 'html'];
                    }
                    break;
                case 'image':
                    if (! empty($b['src'])) {
                        $w = (int) ($b['w'] ?? 100);
                        $out[] = array_filter([
                            'type' => 'image', 'src' => $b['src'], 'alt' => trim((string) ($b['alt'] ?? '')),
                            'w' => $w >= 90 ? 100 : max(5, (int) (round($w / 5) * 5)),
                            'align' => $b['align'] ?? null,
                            'href' => ! empty($b['href']) && ! preg_match('#\.(jpe?g|png|webp|gif)$#i', $b['href']) ? $b['href'] : null,
                            'caption' => filled($b['caption'] ?? null) ? trim($b['caption']) : null,
                            'float' => in_array($b['float'] ?? null, ['left', 'right'], true) ? $b['float'] : null,
                        ], fn ($v) => $v !== null && $v !== '');
                    }
                    break;
                case 'gallery':
                    $items = array_values(array_filter(array_map(fn ($i) => array_filter(['src' => $i['src'] ?? null, 'alt' => trim((string) ($i['alt'] ?? '')), 'caption' => $i['caption'] ?? null]), $b['items'] ?? []), fn ($i) => ! empty($i['src'])));
                    if ($items) {
                        $out[] = ['type' => 'gallery', 'cols' => max(1, min(6, (int) ($b['cols'] ?? 4))), 'items' => $items];
                    }
                    break;
                case 'button':
                    if (filled($b['text'] ?? null) && filled($b['href'] ?? null)) {
                        $out[] = array_filter(['type' => 'button', 'text' => trim($b['text']), 'href' => $b['href'], 'align' => $b['align'] ?? null]);
                    }
                    break;
                case 'spacer':
                    $out[] = ['type' => 'spacer', 'h' => (int) $b['h']];
                    break;
                case 'banner':
                    $out[] = $b;
                    break;
                case 'faq':
                    $b['items'] = array_map(fn ($f) => array_filter(['q' => RichText::plain($f['q'] ?? ''), 'a' => RichText::clean($f['a'] ?? ''), 'src' => $f['src'] ?? null, 'alt' => $f['alt'] ?? null]), $b['items'] ?? []);
                    $out[] = $b;
                    break;
                case 'divider':
                case 'table':
                case 'video':
                    $out[] = $b;
                    break;
            }
        }
    }

    /** Neighbouring spacers become one; a spacer next to a row edge goes. */
    private static function tidy(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $b) {
            $prev = $out ? $out[array_key_last($out)] : null;
            if ($b['type'] === 'spacer') {
                if (! $prev || in_array($prev['type'], ['row', 'col'], true)) {
                    continue;
                }
                if ($prev['type'] === 'spacer') {
                    $out[array_key_last($out)]['h'] = max($prev['h'], $b['h']);

                    continue;
                }
            }
            if (in_array($b['type'], ['col', 'row_end'], true) && ($prev['type'] ?? '') === 'spacer') {
                array_pop($out);
            }
            $out[] = $b;
        }
        while ($out && $out[array_key_last($out)]['type'] === 'spacer') {
            array_pop($out);
        }

        return $out;
    }

    /**
     * What a page says, independent of layout and picture ids: tells whether a page still holds the imported content
     * (safe to replace with the faithful layout) or was edited in the admin since.
     */
    public static function fingerprint(array $blocks, bool $withPictures = false): string
    {
        $words = [];
        foreach ($blocks as $b) {
            if ($withPictures && isset($b['media_id'])) {
                $words[] = '#'.$b['media_id'];
            }
            foreach ((array) ($b['items'] ?? []) as $i) {
                $words[] = is_array($i) ? ($i['q'] ?? '').' '.($i['a'] ?? '') : $i;
            }
            $words[] = $b['text'] ?? '';
        }

        return sha1(preg_replace('/\s+/u', '', mb_strtolower(RichText::plain(implode(' ', $words)))));
    }

    /**
     * Old picture addresses → media library ids. $media(src) returns the Media id or null (the picture is then left out).
     *
     * @param  callable(string): ?int  $media
     */
    public static function resolve(array $blocks, callable $media): array
    {
        $out = [];
        foreach ($blocks as $b) {
            if (in_array($b['type'] ?? '', ['image', 'banner'], true)) {
                $id = $media($b['src'] ?? '');
                if (! $id) {
                    continue;
                }
                unset($b['src']);
                $b = ['type' => $b['type'], 'media_id' => $id] + $b;
            } elseif (($b['type'] ?? '') === 'faq') { // a picture inside an answer
                $b['items'] = array_map(function ($i) use ($media) {
                    $id = isset($i['src']) ? $media($i['src']) : null;
                    unset($i['src']);

                    return $id ? $i + ['media_id' => $id] : $i;
                }, $b['items']);
            } elseif (($b['type'] ?? '') === 'gallery') {
                $b['items'] = array_values(array_filter(array_map(function ($i) use ($media) {
                    $id = $media($i['src'] ?? '');
                    unset($i['src']);

                    return $id ? ['media_id' => $id] + $i : null;
                }, $b['items'])));
                if (! $b['items']) {
                    continue;
                }
            }
            $out[] = $b;
        }

        return $out;
    }

    /** Pages whose old layout is brought over: content pages (the home, forms and portfolio have their own templates). */
    public const TEMPLATES = ['default', 'legal'];
}

<?php

namespace App\Support;

/**
 * Formatted text of a content block (paragraph, list item): keeps only bold, italic, underline, line breaks and links,
 * everything else is reduced to its text. Used for the old site's formatted paragraphs (bold labels, links) and for
 * what the page editor's rich-text field saves. Links of the old site go to this site's current addresses.
 */
final class RichText
{
    private const KEEP = ['strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em', 'u' => 'u', 'a' => 'a'];

    /** True when the text carries markup (formatted), false for plain text typed into a text field. */
    public static function isHtml(?string $s): bool
    {
        return (bool) preg_match('#<(strong|b|em|i|u|a|br|p)\b[^>]*>#i', (string) $s);
    }

    /** Safe HTML for a paragraph or list item: plain text is escaped, formatted text is cleaned. */
    public static function html(?string $s): string
    {
        $s = (string) $s;
        if (! self::isHtml($s)) {
            return nl2br(e($s), false);
        }

        return self::clean($s);
    }

    public static function clean(string $html): string
    {
        // paragraphs of the rich-text editor become line breaks inside the one paragraph block
        $html = preg_replace(['#</p>\s*<p[^>]*>#i', '#</?p[^>]*>#i', '#<br\s*/?>#i'], ['<br><br>', '', '<br>'], $html);
        $doc = new \DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="rt">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $root = $doc->getElementById('rt');
        $out = $root ? self::walk($root) : e(strip_tags($html));
        $out = preg_replace(['#(<br>\s*){3,}#', '#^(\s*<br>)+|(<br>\s*)+$#', '#<(strong|em|u)>(\s*)</\1>#'], ['<br><br>', '', '$2'], $out);

        return trim($out);
    }

    private static function walk(\DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $c) {
            if ($c instanceof \DOMText) {
                $out .= e($c->nodeValue);

                continue;
            }
            if (! $c instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($c->tagName);
            if ($tag === 'br') {
                $out .= '<br>';

                continue;
            }
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'img', 'svg', 'noscript'], true)) {
                continue;
            }
            $inner = self::walk($c);
            $keep = self::KEEP[$tag] ?? null;
            if ($keep === 'a') {
                $href = BlockLayout::href(trim($c->getAttribute('href')));
                if ($href && preg_match('#^(/|https?://|mailto:|tel:|\#)#i', $href)) {
                    $ext = preg_match('#^https?://#i', $href) && ! str_contains($href, parse_url(config('app.url'), PHP_URL_HOST) ?: '#');
                    $out .= '<a href="'.e($href).'"'.($ext ? ' rel="noopener" target="_blank"' : '').'>'.$inner.'</a>';
                } else {
                    $out .= $inner;
                }

                continue;
            }
            $out .= $keep ? "<{$keep}>{$inner}</{$keep}>" : $inner;
            if (in_array($tag, ['div', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
                $out .= '<br>';
            }
        }

        return $out;
    }

    /** The words only (search, SEO descriptions, the tablet). */
    public static function plain(?string $s): string
    {
        $s = preg_replace('#<br\s*/?>#i', "\n", (string) $s);

        return trim(html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}

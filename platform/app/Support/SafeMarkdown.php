<?php

namespace App\Support;

/**
 * Renders the assistant's short answers: paragraphs, "- " lists, **bold** and [links](/...) to this site only.
 * Everything else is escaped, so an answer can never inject HTML or send visitors to an outside address.
 */
class SafeMarkdown
{
    public static function render(string $text): string
    {
        $html = '';
        foreach (preg_split('/\n{2,}/u', trim(str_replace("\r", '', $text))) as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), fn ($l) => $l !== ''));
            if (! $lines) {
                continue;
            }
            $list = null;
            $para = [];
            $flush = function () use (&$para, &$html) {
                if ($para) {
                    $html .= '<p>'.implode('<br>', array_map([self::class, 'inline'], $para)).'</p>';
                    $para = [];
                }
            };
            foreach ($lines as $line) {
                if (preg_match('/^(?:[-*•]|(\d+)[.)])\s+(.+)$/u', $line, $m)) {
                    $flush();
                    $tag = $m[1] !== '' ? 'ol' : 'ul';
                    if ($list !== $tag) {
                        $html .= $list ? "</$list>" : '';
                        $html .= "<$tag>";
                        $list = $tag;
                    }
                    $html .= '<li>'.self::inline($m[2]).'</li>';
                } else {
                    if ($list) {
                        $html .= "</$list>";
                        $list = null;
                    }
                    $para[] = preg_replace('/^#{1,6}\s+/', '', $line);
                }
            }
            $flush();
            $html .= $list ? "</$list>" : '';
        }

        return $html;
    }

    protected static function inline(string $s): string
    {
        $s = e($s);
        $s = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $s);

        return preg_replace_callback('/\[([^\]]{1,120})\]\(([^)\s]{1,500})\)/u', function ($m) {
            $url = html_entity_decode($m[2]);
            $path = self::internal($url);

            return $path !== null ? '<a href="'.e($path).'">'.$m[1].'</a>' : $m[1];
        }, $s);
    }

    /** A same-site path for an internal URL, null for anything else. */
    public static function internal(string $url): ?string
    {
        // no backslashes or control characters: browsers read "/\\evil.com" as "//evil.com"
        if ($url === '' || str_contains($url, '\\') || preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return null;
        }
        if (preg_match('#^/(?![/\\\\])#', $url) === 1 || $url === '/') {
            return $url;
        }
        $p = parse_url($url);
        $hosts = array_merge([parse_url(config('app.url'), PHP_URL_HOST)], (array) config('app.site_hosts'));
        if (in_array($p['scheme'] ?? '', ['http', 'https'], true) && in_array(strtolower($p['host'] ?? ''), array_map('strtolower', array_filter($hosts)), true)) {
            return ($p['path'] ?? '/').(isset($p['query']) ? '?'.$p['query'] : '').(isset($p['fragment']) ? '#'.$p['fragment'] : '');
        }

        return null;
    }
}

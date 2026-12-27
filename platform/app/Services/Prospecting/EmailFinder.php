<?php

namespace App\Services\Prospecting;

use App\Models\Prospect;
use App\Support\Prospecting;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Looks for the firm's contact e-mail on its own website: the home page, then up to four of its pages whose link reads
 * like contact / about / company details. Only an address the firm publishes is kept, never a guessed one, and only a
 * mailbox of the firm (office@, contact@, or one named after the firm), not a person's (brief §15). The page where the
 * address was found is saved with it, so anyone can check it.
 */
class EmailFinder
{
    public const MAX_PAGES = 5;

    /** Words in a link that lead to the page with contact details. */
    protected const CONTACT_LINK = '~contact|kontakt|despre|about|impressum|date[-_ ]?firm|datele[-_ ]?firm|companie|cine[-_ ]?suntem|firma|echipa|team~i';

    /** Domains of code libraries and templates whose addresses show up in page sources. */
    protected const NOT_FIRM = ['example.com', 'example.org', 'domain.com', 'email.com', 'yourdomain.com', 'sentry.io', 'sentry-next.wixpress.com',
        'wixpress.com', 'wix.com', 'w3.org', 'schema.org', 'godaddy.com', 'mysite.com', 'site.com', 'test.com', 'yoursite.com'];

    /** Words too common in firm names to identify a mailbox (albaconstruct@ is the firm, constructii@ could be anyone). */
    protected const GENERIC = ['constructii', 'construct', 'constructia', 'company', 'grup', 'group', 'romania', 'impex', 'trading', 'invest',
        'development', 'design', 'arhitectura', 'proiect', 'proiectare', 'servicii', 'service', 'consulting', 'imobiliare', 'residence', 'hotel'];

    /** @return array{email: ?string, url: ?string, pages: int, error: ?string} */
    public function find(Prospect $p): array
    {
        $result = ['email' => null, 'url' => null, 'pages' => 0, 'error' => null];
        if (blank($p->website)) {
            $result['error'] = 'Firma nu are site trecut.';
            $p->forceFill(['email_checked_at' => now()])->save();

            return $result;
        }

        $queue = [$p->website];
        $seen = [];
        $found = [];  // email => [score, url]
        $home = null;
        while ($queue && $result['pages'] < self::MAX_PAGES) {
            $url = array_shift($queue);
            $key = rtrim(Str::lower(preg_replace('~#.*$~', '', $url)), '/');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            [$body, $final] = $this->fetch($url);
            $result['pages']++;
            if ($body === null) {
                if ($home === null) {
                    $result['error'] = 'Site-ul nu răspunde.';
                    break;
                }

                continue;
            }
            if ($home === null) {
                $home = $final;
                $queue = array_merge($queue, $this->contactLinks($body, $final));
            }
            foreach ($this->emails($body) as $email) {
                $score = $this->score($email, $p);
                if ($score > 0 && (! isset($found[$email]) || $found[$email][0] < $score)) {
                    $found[$email] = [$score, $final];
                }
            }
            if ($found && max(array_column($found, 0)) >= 150) {
                break; // an office mailbox on the firm's own domain: no need to read further
            }
        }

        uasort($found, fn ($a, $b) => $b[0] <=> $a[0]);
        if ($email = array_key_first($found)) {
            $result['email'] = $email;
            $result['url'] = $found[$email][1];
        }

        $p->forceFill(['email_checked_at' => now()] + ($result['email'] && blank($p->email)
            ? ['email' => $result['email'], 'email_source_url' => Str::limit($result['url'], 500, '')] : []))->save();
        $p->log('email', $result['email']
            ? 'E-mail găsit pe site-ul firmei: '.$result['email'].' (pagina '.$result['url'].').'
            : ($result['error'] ?? 'Pe site-ul firmei nu apare o adresă de e-mail a firmei ('.$result['pages'].' pagini citite).'),
            $result['email'] ? 'ok' : 'warning', ['email' => $result['email'], 'url' => $result['url'], 'pages' => $result['pages']]);

        return $result;
    }

    /** @return array{0: ?string, 1: string} body (null when the page did not answer) and the address after redirects */
    protected function fetch(string $url): array
    {
        try {
            for ($hop = 0; ; $hop++) {
                if (! ($pin = WebsiteCheck::resolvePublic($url))) {
                    return [null, $url];
                }
                $res = Http::timeout(12)->withoutRedirecting()->withOptions(['curl' => [CURLOPT_RESOLVE => [$pin]] + WebsiteCheck::SIZE_CAP])
                    ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; FerestrePartner-verificare/1.0)', 'Accept' => 'text/html'])
                    ->get($url);
                if (! $res->redirect() || $hop >= 5) {
                    break;
                }
                $url = (string) UriResolver::resolve(new Uri($url), new Uri((string) $res->header('Location')));
            }
        } catch (\Throwable) {
            return [null, $url];
        }

        return [$res->successful() ? mb_substr((string) $res->body(), 0, 600000) : null, $url];
    }

    /** Links of the same site that lead to contact / about pages, contact first. */
    protected function contactLinks(string $html, string $base): array
    {
        $host = $this->host($base);
        preg_match_all('~<a\b[^>]*href\s*=\s*["\']([^"\'#]+)["\'][^>]*>(.*?)</a>~is', $html, $m, PREG_SET_ORDER);
        $links = [];
        foreach ($m as [, $href, $text]) {
            $href = html_entity_decode(trim($href), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('~^(mailto|tel|javascript):~i', $href)) {
                continue;
            }
            $text = trim(strip_tags($text));
            if (! preg_match(self::CONTACT_LINK, $href.' '.$text)) {
                continue;
            }
            try {
                $abs = (string) UriResolver::resolve(new Uri($base), new Uri($href));
            } catch (\Throwable) {
                continue;
            }
            if ($this->host($abs) !== $host || preg_match('~\.(pdf|jpe?g|png|gif|webp|zip|docx?)$~i', parse_url($abs, PHP_URL_PATH) ?? '')) {
                continue;
            }
            $links[$abs] = preg_match('~contact|kontakt~i', $href.' '.$text) ? 0 : 1;
        }
        asort($links);

        return array_slice(array_keys($links), 0, self::MAX_PAGES - 1);
    }

    /** Every address written in the page: mailto links, plain text, "office [at] firma [dot] ro", Cloudflare-protected ones. */
    public function emails(string $html): array
    {
        $out = [];
        // Cloudflare e-mail protection: the address is XOR-ed with its first byte
        if (preg_match_all('~(?:data-cfemail=["\']|email-protection#)([0-9a-f]{6,})~i', $html, $m)) {
            foreach ($m[1] as $hex) {
                $k = hexdec(substr($hex, 0, 2));
                $s = '';
                for ($i = 2; $i < strlen($hex) - 1; $i += 2) {
                    $s .= chr(hexdec(substr($hex, $i, 2)) ^ $k);
                }
                $out[] = $s;
            }
        }
        $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match_all('~mailto:([^"\'?>\s]+)~i', $text, $m)) {
            array_push($out, ...array_map('rawurldecode', $m[1]));
        }
        $plain = preg_replace('~<(script|style)\b.*?</\1>~is', ' ', $text);
        $plain = strip_tags(preg_replace('~<br\s*/?>|</(p|div|li|span|td)>~i', ' ', $plain));
        if (preg_match_all('~[a-z0-9][a-z0-9._%+-]*@[a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,}~i', $plain, $m)) {
            array_push($out, ...$m[0]);
        }
        $at = '(?:\s*[\[\(\{]\s*(?:at|@|arond)\s*[\]\)\}]\s*|\s+(?:at|arond)\s+)';
        $dot = '(?:\s*[\[\(\{]\s*(?:dot|punct)\s*[\]\)\}]\s*|\s+(?:dot|punct)\s+|\.)';
        if (preg_match_all('~\b([a-z0-9][a-z0-9._-]*)'.$at.'([a-z0-9-]+(?:'.$dot.'[a-z0-9-]+)+)\b~i', $plain, $m, PREG_SET_ORDER)) {
            foreach ($m as [, $local, $domain]) {
                $out[] = $local.'@'.preg_replace('~'.$dot.'~i', '.', $domain);
            }
        }

        $clean = [];
        foreach ($out as $e) {
            $e = Str::lower(trim($e, " \t\n\r\0\x0B.,;:<>()[]\"'"));
            $domain = Str::after($e, '@');
            if (! filter_var($e, FILTER_VALIDATE_EMAIL) || preg_match('~\.(png|jpe?g|gif|webp|svg|css|js)$~', $e)
                || in_array($domain, self::NOT_FIRM, true) || preg_match('~^(no-?reply|do-?not-?reply|wordpress|admin@wordpress)~', $e)) {
                continue;
            }
            $clean[$e] = true;
        }

        return array_keys($clean);
    }

    /** 0 = not the firm's mailbox; higher is better (own domain, then office/contact before others). */
    public function score(string $email, Prospect $p): int
    {
        $local = Str::before($email, '@');
        $domain = Str::after($email, '@');
        $own = $p->domain && ($domain === $p->domain || str_ends_with($domain, '.'.$p->domain));
        $role = Prospecting::isRoleEmail($email);
        if (! $role && ! $this->namedAfterFirm($local, $p)) {
            return 0; // ion.popescu@... is a person: not kept (brief §15)
        }
        $rank = ['office' => 9, 'contact' => 8, 'info' => 7, 'vanzari' => 6, 'comercial' => 6, 'sales' => 6, 'oferte' => 6, 'ofertare' => 6, 'secretariat' => 5];
        $box = preg_replace('/[^a-z]/', '', Str::ascii($local));

        return ($own ? 100 : 0) + ($role ? 50 : 30) + ($rank[$box] ?? 0);
    }

    /** "albaconstruct@yahoo.com" for "Alba Construct SRL", or "firma@gmail.com" for the site firma.ro. */
    protected function namedAfterFirm(string $local, Prospect $p): bool
    {
        $box = preg_replace('/[^a-z]/', '', Str::ascii(Str::lower($local)));
        $label = $p->domain ? preg_replace('/[^a-z]/', '', Str::before($p->domain, '.')) : '';
        if (strlen($label) >= 4 && str_contains($box, $label)) {
            return true;
        }
        $words = array_filter(explode(' ', Prospecting::key((string) $p->name)), fn ($w) => strlen($w) >= 4 && ! in_array($w, ['srl', 'sa', 'pfa', ...self::GENERIC], true));
        $joined = implode('', $words);

        return (strlen($joined) >= 5 && str_contains($box, $joined)) || collect($words)->contains(fn ($w) => strlen($w) >= 6 && str_contains($box, $w));
    }

    protected function host(string $url): string
    {
        return preg_replace('/^www\./', '', Str::lower((string) parse_url($url, PHP_URL_HOST)));
    }
}

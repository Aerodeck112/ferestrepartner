<?php

namespace App\Services\Prospecting;

use App\Models\Prospect;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Opens the firm's site once (home page only) to see that it answers and what it calls itself. Nothing is copied.
 * The address comes from Google or an imported file, so only public http(s) hosts are opened, and every redirect is checked.
 */
class WebsiteCheck
{
    /** A firm's page is read up to 2 MB: a site that streams endlessly is cut off instead of filling the memory. */
    public const SIZE_CAP = [CURLOPT_MAXFILESIZE => 2_000_000, CURLOPT_NOPROGRESS => false,
        CURLOPT_XFERINFOFUNCTION => [self::class, 'tooBig']];

    public static function tooBig($curl, int $total, int $done): int
    {
        return $done > 2_000_000 ? 1 : 0;
    }

    public function check(Prospect $p): array
    {
        if (blank($p->website)) {
            return ['ok' => false, 'error' => 'Firma nu are site trecut.'];
        }
        $url = $p->website;
        try {
            for ($hop = 0; ; $hop++) {
                if (! ($pin = self::resolvePublic($url))) {
                    $p->log('website', 'Adresa site-ului nu este una publică; nu a fost deschisă.', 'error', ['url' => $url]);

                    return ['ok' => false, 'error' => 'Adresa site-ului nu este una publică.'];
                }
                $res = Http::timeout(15)->withoutRedirecting()->withOptions(['curl' => [CURLOPT_RESOLVE => [$pin]] + WebsiteCheck::SIZE_CAP]) // no second DNS answer
                    ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; FerestrePartner-verificare/1.0)', 'Accept' => 'text/html'])
                    ->get($url);
                if (! $res->redirect() || $hop >= 5) {
                    break;
                }
                $url = (string) UriResolver::resolve(new Uri($url), new Uri((string) $res->header('Location')));
            }
        } catch (\Throwable $e) {
            $p->log('website', 'Site-ul nu răspunde ('.Str::limit($e->getMessage(), 120).').', 'error');

            return ['ok' => false, 'error' => 'Site-ul nu răspunde.'];
        }
        $title = preg_match('~<title[^>]*>(.*?)</title>~is', mb_substr((string) $res->body(), 0, 200000), $m)
            ? Str::limit(html_entity_decode(trim(strip_tags($m[1])), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 160) : null;
        $ok = $res->successful();
        $p->log('website', $ok ? 'Site-ul răspunde'.($title ? ': „'.$title.'”' : '').'.' : 'Site-ul a răspuns cu eroarea '.$res->status().'.',
            $ok ? 'ok' : 'warning', ['status' => $res->status(), 'url' => $url, 'title' => $title]);

        return ['ok' => $ok, 'status' => $res->status(), 'title' => $title, 'url' => $url];
    }

    /** @var (callable(string): array<int, string>)|null DNS lookup, replaceable in tests */
    public static $resolver = null;

    /**
     * http(s) on the default ports, to a host whose addresses are all public: returns the curl "host:port:ip" pin, else null.
     */
    public static function resolvePublic(string $url): ?string
    {
        $u = parse_url($url);
        $scheme = strtolower($u['scheme'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true) || blank($u['host'] ?? null) || isset($u['user'])
            || (isset($u['port']) && ! in_array((int) $u['port'], [80, 443], true))) {
            return null;
        }
        $host = trim($u['host'], '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (self::$resolver ?? fn ($h) => array_merge(
            array_column(@dns_get_record($h, DNS_A) ?: [], 'ip'),
            array_column(@dns_get_record($h, DNS_AAAA) ?: [], 'ipv6'),
        ))($host);
        if (! $ips) {
            return null;
        }
        foreach ($ips as $ip) {
            if (! self::publicIp($ip)) {
                return null;
            }
        }
        $ip = str_contains($ips[0], ':') ? '['.$ips[0].']' : $ips[0];

        return $host.':'.($u['port'] ?? ($scheme === 'https' ? 443 : 80)).':'.$ip;
    }

    /** Only addresses on the open internet: no local, private, shared (CGNAT), test or IPv6 forms that point back at IPv4. */
    public static function publicIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        $blocked = ['0.0.0.0/8', '100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/3',
            '::/96', '::ffff:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', '2002::/16', '2001::/32', '2001:db8::/32', 'fc00::/7', 'fe80::/10', 'ff00::/8'];
        if (IpUtils::checkIp($ip, $blocked)) {
            return false;
        }

        return ! str_contains($ip, ':') || preg_match('/^[23]/', strtolower($ip)) === 1;   // IPv6: global unicast (2000::/3) only
    }
}

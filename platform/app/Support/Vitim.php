<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Legătura în două sensuri dintre un site Laravel și panoul VITIM AI (ai.vitim.ro). Un singur fișier, fără pachete în plus.
 *
 * Site → panou: asistentul de chat, vizitatorii „acum pe site”, semnalul orar, cererile din formulare, lucrările.
 * Panou → site: remedieri SEO dintr-o listă fixă (titlu, descriere, canonical, Open Graph, limbă, viewport, text
 * alternativ, date structurate, llms.txt). Comenzile sunt semnate cu secretul site-ului; orice altceva este refuzat.
 *
 * Instalare (pașii compleți sunt în README.md de lângă acest fișier):
 *  1. Copiază fișierul în app/Support/Vitim.php.
 *  2. În .env: VITIM_CONNECTION_CODE=VITIM1-...   ·   în config/services.php: 'vitim' => ['code' => env('VITIM_CONNECTION_CODE')],
 *  3. În layoutul public, înainte de </body>:   {{ \App\Support\Vitim::widget() }}
 *  4. În routes/console.php:   Schedule::call(fn () => \App\Support\Vitim::heartbeat())->hourly();
 *  5. În routes/web.php:   \App\Support\Vitim::routes();   (sau routes(llms: false) dacă site-ul are deja ruta lui /llms.txt)
 *  6. În bootstrap/app.php, la withMiddleware:   $middleware->web(append: [\App\Support\Vitim::class]);
 *  7. În controllerul formularului, după salvare:   \App\Support\Vitim::lead([...]);
 *
 * Fără cod de conectare, toate metodele nu fac nimic: site-ul merge la fel. O eroare aici nu oprește niciodată site-ul.
 */
final class Vitim
{
    public const VERSION = '2.0.1';

    /** Intențiile acceptate de panou pentru o cerere. */
    public const INTENTS = ['buy_intent', 'quote_request', 'appointment', 'support', 'product_information', 'complaint', 'human_request', 'other'];

    /** Remedierile pe care panoul le poate porni pe acest site. Nimic din afara listei nu se execută. */
    public const FIXES = ['title', 'meta', 'lang', 'viewport', 'alt', 'schema', 'llms'];

    /** Căile pe care nu se atinge niciodată HTML-ul (panouri de administrare, API, unelte). Se pot completa din config('services.vitim.except'). */
    private const EXCEPT = ['admin', 'admin/*', 'panou', 'panou/*', 'control', 'control/*', 'dashboard', 'dashboard/*', 'api/*', 'livewire/*', 'filament/*', 'vitim/*', 'cont', 'cont/*', 'login', 'logout', 'install', 'install/*'];

    private const STATE = 'app/vitim.json';

    // =====================================================================================================
    // Site → panou
    // =====================================================================================================

    /** Scriptul asistentului de chat (și al vizitatorilor „acum pe site”). Gol dacă site-ul nu e conectat. */
    public static function widget(): HtmlString
    {
        $config = self::config();

        return new HtmlString($config === null ? '' : '<script src="'.e($config['u']).'/widget/v1/loader.js" data-site="'.e($config['k']).'" async></script>');
    }

    /** Semnalul orar către panou: site-ul e în viață, cu versiunile lui și adresa la care primește remedieri. Se pune în scheduler. */
    public static function heartbeat(): bool
    {
        $free = @disk_free_space(base_path());
        $url = rtrim((string) config('app.url'), '/');

        return self::post('heartbeat', array_filter([
            'platform' => 'custom',
            'site_url' => $url,
            'connector_version' => self::VERSION,
            'php_version' => PHP_VERSION,
            'core_version' => 'Laravel '.app()->version(),
            'app_version' => is_file(base_path('VERSION')) ? Str::limit(trim((string) file_get_contents(base_path('VERSION'))), 30, '') : null,
            'disk_free_mb' => $free !== false ? (int) ($free / 1_048_576) : null,
            'https' => str_starts_with($url, 'https://'),
            'command_url' => $url.'/vitim/command',
            'remote_fixes' => (bool) config('services.vitim.remote_fixes', true),
        ], fn ($v) => $v !== null));
    }

    /**
     * Trimite în panou o cerere din formularul site-ului. Are nevoie de email sau telefon.
     * marketing_consent se trimite doar dacă omul a bifat explicit acordul pentru noutăți.
     *
     * @param  array{name?: ?string, email?: ?string, phone?: ?string, message?: ?string, intent?: string, page?: ?string, marketing_consent?: bool, consent_text?: ?string, ref?: string}  $data
     */
    public static function lead(array $data): bool
    {
        if (empty($data['email']) && empty($data['phone'])) {
            return false;
        }
        $data['ref'] ??= (string) Str::uuid();
        $data['intent'] = in_array($data['intent'] ?? '', self::INTENTS, true) ? $data['intent'] : 'other';
        $data['page'] ??= self::page();

        return self::post('lead', array_filter($data, fn ($v) => $v !== null && $v !== ''));
    }

    /** O lucrare în jurnalul clientului („Lucrări VITIM”), de exemplu după o actualizare a aplicației. */
    public static function worklog(string $category, string $title, ?string $description = null): bool
    {
        return self::post('worklog', ['entries' => [array_filter(['ref' => sha1($category.$title.date('Y-m-d')), 'category' => $category, 'title' => Str::limit($title, 180, ''),
            'description' => $description, 'performed_at' => now()->toIso8601String()], fn ($v) => $v !== null)]]);
    }

    public static function connected(): bool
    {
        return self::config() !== null;
    }

    // =====================================================================================================
    // Panou → site
    // =====================================================================================================

    /** Site-ul își servește singur /llms.txt: conectorul nu îl atinge. */
    private static bool $ownLlms = false;

    /**
     * Rutele conectorului: adresa de comenzi (semnată, fără CSRF) și llms.txt. Se cheamă o dată, în routes/web.php.
     * Cu `llms: false`, site-ul își păstrează ruta lui pentru /llms.txt, iar remedierea „llms” nu se aplică.
     */
    public static function routes(bool $llms = true): void
    {
        Route::post('/vitim/command', fn (Request $request) => self::command($request))
            ->withoutMiddleware(['web', ValidateCsrfToken::class, VerifyCsrfToken::class])
            ->middleware('throttle:30,1')->name('vitim.command');
        if (! $llms) {
            self::$ownLlms = true;

            return;
        }
        Route::get('/llms.txt', function () {
            $text = is_file(public_path('llms.txt')) ? null : (self::state()['llms'] ?? null);
            abort_if(! is_string($text) || $text === '', 404);

            return response($text, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
        })->name('vitim.llms');
    }

    /** Execută o comandă a panoului, doar dacă semnătura e validă și acțiunea e în lista permisă. */
    public static function command(Request $request): JsonResponse
    {
        $config = self::config();
        $body = (string) $request->getContent();
        $ts = (string) $request->header('X-Vitim-Timestamp');
        $nonce = (string) $request->header('X-Vitim-Nonce');
        $valid = $config !== null && strlen($body) <= 200_000
            && hash_equals($config['k'], (string) $request->header('X-Vitim-Key'))
            && ctype_digit($ts) && abs(time() - (int) $ts) <= 300
            && preg_match('/^[A-Za-z0-9]{16,64}$/', $nonce) === 1
            && hash_equals(hash_hmac('sha256', $ts.'.'.$nonce.'.'.$body, $config['s']), (string) $request->header('X-Vitim-Signature'));
        // fiecare cerere semnată se acceptă o singură dată
        if (! $valid || ! Cache::add('vitim.nonce.'.$nonce, 1, 900)) {
            return response()->json(['ok' => false, 'message' => 'Semnătură invalidă.'], 401);
        }
        if (! config('services.vitim.remote_fixes', true)) {
            return response()->json(['ok' => false, 'message' => 'Remedierile de la distanță sunt oprite pe acest site.'], 403);
        }
        $payload = json_decode($body, true);
        $action = is_array($payload) ? (string) ($payload['action'] ?? '') : '';
        try {
            return match ($action) {
                'scan' => response()->json(['ok' => true, 'message' => 'Conector '.self::VERSION.', remedieri active: '.(implode(', ', array_keys(array_filter(self::state()['fixes'] ?? []))) ?: 'niciuna').'.']),
                'seo_fix' => self::seoFix(explode('.', (string) ($payload['target'] ?? '')), (array) ($payload['data'] ?? [])),
                default => response()->json(['ok' => false, 'message' => 'Acțiune necunoscută pentru acest site.'], 422),
            };
        } catch (Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => 'Eroare pe site: '.Str::limit($e->getMessage(), 200)], 500);
        }
    }

    /**
     * Pornește remedierile cerute. Ele se aplică la afișarea fiecărei pagini publice și doar unde lipsește ceva:
     * ce a scris deja site-ul (titlu, descriere, canonical) nu se înlocuiește niciodată.
     *
     * @param  list<string>  $targets
     * @param  array<string, mixed>  $company
     */
    private static function seoFix(array $targets, array $company): JsonResponse
    {
        $state = self::state();
        $applied = [];
        foreach (array_intersect($targets, self::FIXES) as $fix) {
            if ($fix === 'llms') {
                if (self::$ownLlms || is_file(public_path('llms.txt'))) {
                    continue; // site-ul are deja unul, al lui
                }
                $state['llms'] = self::llmsText($company);
            }
            if (in_array($fix, ['schema', 'llms'], true) && empty($company['name'])) {
                continue;
            }
            $state['fixes'][$fix] = true;
            $applied[] = $fix;
        }
        if ($company !== []) {
            $state['company'] = self::clean($company);
        }
        $state['updated_at'] = date('c');
        self::save($state);
        self::forget();

        return response()->json(['ok' => true, 'applied' => $applied,
            'message' => $applied === [] ? 'Nimic de aplicat pe acest site.' : 'Remedieri pornite: '.implode(', ', $applied).'.']);
    }

    // =====================================================================================================
    // Middleware: aplică remedierile pornite pe paginile publice
    // =====================================================================================================

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        try {
            $fixes = array_keys(array_filter(self::state()['fixes'] ?? []));
            if ($fixes === [] || ! $request->isMethod('GET') || $response->getStatusCode() !== 200 || $request->ajax() || $request->hasHeader('X-Livewire')
                || $request->is(...array_merge(self::EXCEPT, (array) config('services.vitim.except', [])))
                || ! str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
                return $response;
            }
            $html = $response->getContent();
            // doar paginile publice care pot apărea în Google: nimic pentru utilizatori autentificați sau pagini „noindex”
            if (! is_string($html) || strlen($html) > 2_000_000 || stripos($html, '</head>') === false || $request->user() !== null
                || stripos((string) $response->headers->get('X-Robots-Tag'), 'noindex') !== false
                || preg_match('/<meta[^>]+name=["\']robots["\'][^>]*content=["\'][^"\']*noindex/i', $html) === 1) {
                return $response;
            }
            $fixed = self::apply($html, $fixes, url($request->getPathInfo()), $request->path() === '/', self::state()['company'] ?? []);
            if ($fixed !== $html) {
                $response->setContent($fixed);
            }
        } catch (Throwable $e) {
            report($e); // o remediere care dă greș nu strică pagina
        }

        return $response;
    }

    /**
     * Completează ce lipsește din HTML-ul unei pagini. Nu înlocuiește nimic din ce există deja.
     *
     * @param  list<string>  $fixes
     * @param  array<string, mixed>  $company
     */
    public static function apply(string $html, array $fixes, string $url, bool $home, array $company = []): string
    {
        $has = fn (string $pattern) => preg_match($pattern, $html) === 1;
        $head = [];
        $title = preg_match('/<title[^>]*>\s*([^<]+?)\s*<\/title>/i', $html, $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5) : '';

        if (in_array('title', $fixes, true) && $title === '') {
            $h1 = preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $html, $m) ? self::text($m[1]) : '';
            $name = (string) ($company['name'] ?? config('app.name'));
            $title = Str::limit(trim($h1 !== '' && $h1 !== $name ? $h1.' | '.$name : $name), 65, '');
            if ($title !== '') {
                $html = (string) preg_replace('/<title[^>]*>\s*<\/title>/i', '', $html, 1);
                $head[] = '<title>'.e($title).'</title>';
            }
        }
        if (in_array('viewport', $fixes, true) && ! $has('/<meta[^>]+name=["\']viewport["\']/i')) {
            $head[] = '<meta name="viewport" content="width=device-width, initial-scale=1">';
        }
        if (in_array('meta', $fixes, true)) {
            $description = preg_match('/<meta[^>]+name=["\']description["\'][^>]*content=["\']([^"\']+)["\']/i', $html, $m)
                || preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]*name=["\']description["\']/i', $html, $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5) : '';
            if ($description === '') {
                $description = self::describe($html);
                if ($description !== '') {
                    $head[] = '<meta name="description" content="'.e($description).'">';
                }
            }
            if (! $has('/<link[^>]+rel=["\']canonical["\']/i')) {
                $head[] = '<link rel="canonical" href="'.e($url).'">';
            }
            if (! $has('/<meta[^>]+property=["\']og:title["\']/i') && $title !== '') {
                $head[] = '<meta property="og:title" content="'.e($title).'">';
                $head[] = '<meta property="og:type" content="website">';
                $head[] = '<meta property="og:url" content="'.e($url).'">';
                if ($description !== '') {
                    $head[] = '<meta property="og:description" content="'.e($description).'">';
                }
            }
        }
        if (in_array('schema', $fixes, true) && $home && ! empty($company['name']) && ! $has('/"@type"\s*:\s*"(Organization|LocalBusiness|ProfessionalService|Store|MedicalBusiness|Restaurant)"/')) {
            $head[] = '<script type="application/ld+json">'.json_encode(self::schema($company, $url), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG).'</script>';
        }
        if ($head !== []) {
            $pos = stripos($html, '</head>');
            $html = substr($html, 0, (int) $pos).implode("\n", $head)."\n".substr($html, (int) $pos);
        }
        if (in_array('lang', $fixes, true) && ! $has('/<html[^>]*\slang=/i')) {
            $html = (string) preg_replace('/<html(?=[\s>])/i', '<html lang="'.e(str_replace('_', '-', app()->getLocale())).'"', $html, 1);
        }
        if (in_array('alt', $fixes, true)) {
            $html = (string) preg_replace_callback('/<img\b(?![^>]*\balt\s*=)([^>]*)>/i', function (array $m): string {
                $src = preg_match('/\bsrc=["\']([^"\']+)["\']/i', $m[1], $s) ? $s[1] : '';
                $name = trim((string) preg_replace('/[-_.]+|\b\d{2,}\b|\b(img|image|foto|photo|scaled|min|copy|final|x\d+)\b/i', ' ', pathinfo((string) parse_url($src, PHP_URL_PATH), PATHINFO_FILENAME)));
                $name = trim((string) preg_replace('/\s+/', ' ', $name));

                return '<img alt="'.e(mb_strlen($name) >= 4 ? Str::ucfirst(Str::limit($name, 90, '')) : '').'"'.$m[1].'>';
            }, $html);
        }

        return $html;
    }

    // =====================================================================================================
    // Intern
    // =====================================================================================================

    /** Descrierea paginii, din primul paragraf cu destul text. */
    private static function describe(string $html): string
    {
        $scope = preg_match('/<main\b.*?<\/main>/is', $html, $m) ? $m[0] : (preg_match('/<body\b.*$/is', $html, $m) ? $m[0] : '');
        $scope = (string) preg_replace('/<(script|style|nav|header|footer|form|noscript)\b.*?<\/\1>/is', ' ', $scope);
        if (preg_match_all('/<p\b[^>]*>(.*?)<\/p>/is', $scope, $all)) {
            foreach ($all[1] as $p) {
                $text = self::text($p);
                if (mb_strlen($text) >= 60) {
                    return rtrim(Str::limit($text, 155, ''), ' ,;:–-');
                }
            }
        }

        return '';
    }

    private static function text(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }

    /**
     * @param  array<string, mixed>  $c
     * @return array<string, mixed>
     */
    private static function schema(array $c, string $url): array
    {
        return array_filter([
            '@context' => 'https://schema.org', '@type' => empty($c['address']) && empty($c['city']) ? 'Organization' : 'LocalBusiness',
            'name' => $c['name'], 'url' => $url, 'description' => $c['about'] ?? null, 'telephone' => $c['phone'] ?? null, 'email' => $c['email'] ?? null,
            'address' => empty($c['address']) && empty($c['city']) ? null : array_filter(['@type' => 'PostalAddress', 'streetAddress' => $c['address'] ?? null, 'addressLocality' => $c['city'] ?? null, 'addressCountry' => 'RO']),
            'areaServed' => $c['area'] ?? null, 'openingHours' => $c['hours'] ?? null, 'priceRange' => $c['price_range'] ?? null,
            'sameAs' => ! empty($c['same_as']) ? array_values((array) $c['same_as']) : null,
        ]);
    }

    /** @param  array<string, mixed>  $c */
    private static function llmsText(array $c): string
    {
        $url = rtrim((string) config('app.url'), '/');
        $lines = ['# '.($c['name'] ?? config('app.name')), ''];
        if (! empty($c['about'])) {
            $lines[] = '> '.$c['about'];
            $lines[] = '';
        }
        $lines[] = '## Contact';
        $lines[] = '';
        foreach (['phone' => 'Telefon', 'email' => 'Email', 'hours' => 'Program', 'area' => 'Zonă deservită'] as $key => $label) {
            if (! empty($c[$key])) {
                $lines[] = '- '.$label.': '.$c[$key];
            }
        }
        if (! empty($c['address']) || ! empty($c['city'])) {
            $lines[] = '- Adresă: '.trim(($c['address'] ?? '').' '.($c['city'] ?? ''));
        }
        $lines[] = '- Site: '.$url;
        $lines[] = '';
        if (is_file(public_path('sitemap.xml')) || Route::has('sitemap')) {
            $lines[] = '## Pagini';
            $lines[] = '';
            $lines[] = '- [Harta site-ului]('.$url.'/sitemap.xml)';
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * Doar text simplu din datele firmei trimise de panou.
     *
     * @param  array<string, mixed>  $company
     * @return array<string, mixed>
     */
    private static function clean(array $company): array
    {
        $out = [];
        foreach (['name', 'phone', 'email', 'address', 'city', 'about', 'area', 'hours', 'price_range'] as $key) {
            if (isset($company[$key]) && is_scalar($company[$key])) {
                $out[$key] = Str::limit(trim(strip_tags((string) $company[$key])), 600, '');
            }
        }
        $out['same_as'] = array_values(array_filter(array_map(fn ($u) => is_string($u) && str_starts_with($u, 'https://') ? Str::limit($u, 300, '') : null, (array) ($company['same_as'] ?? []))));

        return array_filter($out);
    }

    /** @var array<string, mixed>|null */
    private static ?array $loaded = null;

    /** @return array<string, mixed> */
    private static function state(): array
    {
        if (self::$loaded !== null) {
            return self::$loaded;
        }
        $file = storage_path(self::STATE);
        $data = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;

        return self::$loaded = is_array($data) ? $data : [];
    }

    /** @param  array<string, mixed>  $state */
    private static function save(array $state): void
    {
        $file = storage_path(self::STATE);
        if (! is_dir(dirname($file))) {
            @mkdir(dirname($file), 0755, true);
        }
        file_put_contents($file, (string) json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        self::$loaded = $state;
    }

    /** Uită starea ținută în memorie (după o comandă sau în teste). */
    public static function forget(): void
    {
        self::$loaded = null;
    }

    /** @param array<string, mixed> $payload */
    private static function post(string $endpoint, array $payload): bool
    {
        $config = self::config();
        if ($config === null) {
            return false;
        }
        try {
            $body = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $ts = (string) time();
            $nonce = bin2hex(random_bytes(16));

            return Http::timeout(8)->connectTimeout(4)->withoutRedirecting()->acceptJson()->withHeaders([   // the key never follows a redirect
                'X-Vitim-Key' => $config['k'],
                'X-Vitim-Timestamp' => $ts,
                'X-Vitim-Nonce' => $nonce,
                'X-Vitim-Signature' => hash_hmac('sha256', $ts.'.'.$nonce.'.'.$body, $config['s']),
            ])->withBody($body, 'application/json')->post($config['u'].'/connector/v1/'.$endpoint)->successful();
        } catch (Throwable $e) {
            report($e); // panoul indisponibil nu trebuie să strice formularul sau cronul site-ului

            return false;
        }
    }

    /** @return array{u: string, k: string, s: string}|null */
    private static function config(): ?array
    {
        $code = trim((string) config('services.vitim.code'));
        if (! str_starts_with($code, 'VITIM1-')) {
            return null;
        }
        $data = json_decode((string) base64_decode(strtr(substr($code, 7), '-_', '+/'), true), true);
        if (! is_array($data) || empty($data['u']) || empty($data['k']) || empty($data['s']) || ! str_starts_with((string) $data['u'], 'https://')) {
            return null;
        }

        return ['u' => rtrim((string) $data['u'], '/'), 'k' => (string) $data['k'], 's' => (string) $data['s']];
    }

    private static function page(): ?string
    {
        try {
            if (app()->runningInConsole()) {
                return null;
            }
            $path = Str::limit((string) parse_url((string) request()->headers->get('referer'), PHP_URL_PATH), 290, '');

            return $path !== '' ? $path : null;
        } catch (Throwable) {
            return null;
        }
    }
}

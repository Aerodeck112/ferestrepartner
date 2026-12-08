<?php

namespace App\Support;

use App\Models\GeoCounty;
use App\Models\Setting;
use Illuminate\Support\Str;

/**
 * Vocabulary and rules of Partner Business Intelligence (brief §15): partner categories, sizes, project types,
 * how a firm's place and address are read, and which contact details may be kept.
 */
class Prospecting
{
    /**
     * The ten partner categories of the brief. query = words for the Google search (RO / other languages),
     * kind = Company kind on import, opportunity = Opportunity kind on import, weight = fit for the opportunity score.
     */
    public const CATEGORIES = [
        'builder' => ['label' => 'Constructor', 'ro' => 'firmă de construcții', 'en' => 'construction company', 'kind' => 'builder', 'opportunity' => 'framework', 'weight' => 26],
        'developer' => ['label' => 'Dezvoltator imobiliar', 'ro' => 'dezvoltator imobiliar', 'en' => 'real estate developer', 'kind' => 'developer', 'opportunity' => 'project', 'weight' => 30],
        'architect' => ['label' => 'Birou de arhitectură', 'ro' => 'birou de arhitectură', 'en' => 'architecture firm', 'kind' => 'architect', 'opportunity' => 'partnership', 'weight' => 24],
        'design' => ['label' => 'Firmă de proiectare', 'ro' => 'firmă de proiectare construcții', 'en' => 'building design engineering firm', 'kind' => 'architect', 'opportunity' => 'partnership', 'weight' => 20],
        'general_contractor' => ['label' => 'Antreprenor general', 'ro' => 'antreprenor general construcții', 'en' => 'general contractor', 'kind' => 'builder', 'opportunity' => 'framework', 'weight' => 28],
        'renovation' => ['label' => 'Companie de renovări', 'ro' => 'firmă renovări', 'en' => 'renovation company', 'kind' => 'builder', 'opportunity' => 'framework', 'weight' => 20],
        'distributor' => ['label' => 'Distribuitor', 'ro' => 'distribuitor materiale de construcții', 'en' => 'building materials distributor', 'kind' => 'distributor', 'opportunity' => 'reseller', 'weight' => 24],
        'industrial' => ['label' => 'Construcții industriale', 'ro' => 'construcții industriale', 'en' => 'industrial construction company', 'kind' => 'builder', 'opportunity' => 'project', 'weight' => 18],
        'residential' => ['label' => 'Dezvoltator de ansambluri rezidențiale', 'ro' => 'ansamblu rezidențial dezvoltator', 'en' => 'residential development company', 'kind' => 'developer', 'opportunity' => 'project', 'weight' => 30],
        'hospitality' => ['label' => 'Companie din domeniul hotelier', 'ro' => 'hotel', 'en' => 'hotel', 'kind' => 'company', 'opportunity' => 'project', 'weight' => 14],
    ];

    /** Indicative size, EU definition by staff. */
    public const SIZES = [
        'micro' => 'Micro (sub 10 angajați)', 'small' => 'Mică (10–49)', 'medium' => 'Medie (50–249)', 'large' => 'Mare (250+)',
    ];

    public const PROJECT_TYPES = [
        'houses' => 'Case și vile', 'residential' => 'Blocuri / ansambluri rezidențiale', 'offices' => 'Birouri și spații comerciale',
        'industrial' => 'Hale și clădiri industriale', 'hospitality' => 'Hoteluri și pensiuni', 'public' => 'Clădiri publice',
        'renovation' => 'Renovări / reabilitări',
    ];

    public const STATUSES = ['new' => 'De analizat', 'qualified' => 'Potrivit', 'imported' => 'În CRM', 'rejected' => 'Respins'];

    public const SOURCES = [
        'google_places' => 'Google Places', 'registry' => 'Registru public (ANAF)', 'directory' => 'Director comercial',
        'website' => 'Site-ul oficial al firmei', 'csv' => 'Import fișier', 'manual' => 'Adăugat manual',
    ];

    public const RELEVANCE = ['high' => 'Ridicată', 'medium' => 'Medie', 'low' => 'Scăzută'];

    /** Mailboxes that belong to the firm, not to a person (brief §15: no personal data without reason). */
    public const ROLE_MAILBOXES = ['office', 'contact', 'info', 'sales', 'vanzari', 'comercial', 'commercial', 'secretariat', 'achizitii',
        'aprovizionare', 'procurement', 'purchasing', 'oferte', 'ofertare', 'offers', 'proiectare', 'design', 'tehnic', 'technical',
        'admin', 'administrativ', 'receptie', 'reception', 'hello', 'hallo', 'kontakt', 'bureau', 'iroda', 'buero', 'mail', 'email',
        'enquiries', 'inquiries', 'support', 'business', 'b2b', 'parteneriate', 'partners', 'marketing', 'hr', 'booking', 'rezervari'];

    public static function categories(): array
    {
        return array_map(fn ($c) => $c['label'], self::CATEGORIES);
    }

    /** Is this an address of the firm (office@, contact@ ...) rather than of a person? */
    public static function isRoleEmail(?string $email): bool
    {
        if (blank($email) || ! str_contains($email, '@')) {
            return false;
        }
        $local = Str::lower(Str::before($email, '@'));
        $local = preg_replace('/[^a-z]/', '', Str::ascii($local));

        foreach (self::ROLE_MAILBOXES as $box) {
            if ($local === $box || (str_starts_with($local, $box) && strlen($local) <= strlen($box) + 3)) {
                return true; // office, office1, contactro
            }
        }

        return false;
    }

    /** "https://www.Firma.ro/despre" → "firma.ro" */
    public static function domainOf(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }
        $url = trim($url);
        if (! preg_match('~^https?://~i', $url)) {
            $url = 'https://'.$url;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (! $host) {
            return null;
        }
        $host = Str::lower(preg_replace('/^www\d?\./i', '', $host));

        // shared hosts (a page on facebook.com is not the firm's own domain)
        return in_array($host, ['facebook.com', 'm.facebook.com', 'instagram.com', 'linkedin.com', 'ro.linkedin.com', 'business.site', 'sites.google.com', 'google.com', 'maps.google.com', 'wixsite.com'], true)
            || str_ends_with($host, '.business.site') || str_ends_with($host, '.wixsite.com') ? null : $host;
    }

    public static function normalizeUrl(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }
        $url = trim($url);

        return preg_match('~^https?://~i', $url) ? $url : 'https://'.$url;
    }

    /** Google / free-text county ("Județul Mureș", "Mures County", "Bucharest") → our county name ("Mureș"), else the input. */
    public static function county(?string $raw): ?string
    {
        if (blank($raw)) {
            return null;
        }
        $key = self::key($raw);
        $key = trim(preg_replace('/\b(judetul|judet|jud|county|municipiul|municipality)\b/', '', $key));
        if (in_array($key, ['bucharest', 'bucuresti'], true)) {
            $key = 'bucuresti';
        }
        foreach (self::counties() as $name => $c) {
            if (self::key($name) === $key || Str::lower($c['code']) === $key) {
                return $name;
            }
        }

        return Str::limit(trim($raw), 64, '');
    }

    /** @return array<string, array{code: string, region: ?string, lat: ?float, lng: ?float, coverage: ?string}> */
    public static function counties(): array
    {
        if (! app()->bound('fp.prospect_counties')) { // once per request (the container is fresh for each request and test)
            app()->instance('fp.prospect_counties', GeoCounty::orderBy('name')->get(['code', 'name', 'region', 'lat', 'lng', 'coverage'])
                ->mapWithKeys(fn ($c) => [$c->name => ['code' => $c->code, 'region' => $c->region, 'lat' => $c->lat, 'lng' => $c->lng, 'coverage' => $c->coverage]])
                ->all());
        }

        return app('fp.prospect_counties');
    }

    public static function key(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($s))));
    }

    /** Capital cities of the countries the configurator serves, for placing firms abroad on the map. */
    public const COUNTRY_POINTS = [
        'MD' => [47.0105, 28.8638], 'HU' => [47.4979, 19.0402], 'BG' => [42.6977, 23.3219], 'AT' => [48.2082, 16.3738],
        'DE' => [52.5200, 13.4050], 'IT' => [41.9028, 12.4964], 'ES' => [40.4168, -3.7038], 'FR' => [48.8566, 2.3522],
        'BE' => [50.8503, 4.3517], 'NL' => [52.3676, 4.9041], 'GB' => [51.5072, -0.1276],
    ];

    /** How long Google content may stay without a person confirming it (days, max 30 under the Places terms). */
    public static function googleRetentionDays(): int
    {
        return max(1, min(30, (int) Setting::get('prospecting', 'google_days', 30)));
    }
}

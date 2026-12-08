<?php

namespace App\Support;

use App\Models\AiUsage;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Partner AI settings (Admin › Partner AI › Setări). API keys are stored encrypted (Setting::put(..., encrypt: true));
 * the .env keys are a fallback for servers where the administrator prefers not to keep keys in the database.
 */
class AiSettings
{
    public const PROVIDERS = ['anthropic', 'openai', 'gemini'];

    public const DEFAULTS = [
        'enabled' => false,
        'provider' => 'anthropic',
        'effort' => 'low',
        'monthly_budget' => 30,        // USD; the assistant pauses when the estimated monthly cost reaches it
        'per_ip_hour' => 20,           // visitor messages per hour from the same connection
        'per_conversation' => 30,      // visitor messages in one conversation
        'per_day' => 400,              // all visitor messages in one day
        'max_chars' => 1000,           // length of one visitor message
        'retention_days' => 90,        // conversations are deleted after this many days
        'sources' => ['pages', 'projects', 'company', 'knowledge', 'areas'],
    ];

    public const SOURCES = [
        'pages' => 'Pagini publicate (produse, servicii, despre noi, sisteme)',
        'projects' => 'Portofoliu (proiecte publicate)',
        'company' => 'Date firmă (adresă, program, contact)',
        'knowledge' => 'Cunoștințe aprobate (întrebări frecvente, fișe tehnice, documentație introdusă în admin)',
        'areas' => 'Zone deservite (județe și localități)',
    ];

    public static function get(string $key): mixed
    {
        return Setting::get('ai', $key, self::DEFAULTS[$key] ?? null);
    }

    public static function provider(): string
    {
        $p = (string) self::get('provider');

        return in_array($p, self::PROVIDERS, true) ? $p : 'anthropic';
    }

    public static function model(?string $provider = null): ?string
    {
        $provider ??= self::provider();

        return Setting::get('ai', 'model_'.$provider) ?: config("ai.providers.$provider.default_model");
    }

    /** The API key of a provider: database (encrypted) first, then .env. Never sent to the browser. */
    public static function key(?string $provider = null): ?string
    {
        $provider ??= self::provider();

        return Setting::get('ai', 'key_'.$provider) ?: (config("ai.providers.$provider.env_key") ?: null);
    }

    public static function keySource(string $provider): ?string
    {
        return Setting::get('ai', 'key_'.$provider) ? 'admin' : (config("ai.providers.$provider.env_key") ? 'env' : null);
    }

    public static function placesKey(): ?string
    {
        return Setting::get('ai', 'key_places') ?: (config('ai.google_places.env_key') ?: null);
    }

    /** USD per 1M tokens for a model: the administrator's value, else the verified default, else null (unknown). */
    public static function prices(string $provider, ?string $model): array
    {
        $saved = (array) (Setting::get('ai', 'prices', [])[$provider.':'.$model] ?? []);
        $known = config("ai.providers.$provider.models.$model", []);
        $in = $saved['in'] ?? $known['in'] ?? null;
        $out = $saved['out'] ?? $known['out'] ?? null;

        return [
            'in' => $in !== null ? (float) $in : null,
            'out' => $out !== null ? (float) $out : null,
            'cache_read' => isset($known['cache_read']) && ! isset($saved['in']) ? (float) $known['cache_read'] : ($in !== null ? (float) $in * 0.1 : null),
        ];
    }

    /** Configured = a provider, a model and a key exist. Says nothing about whether the key works (use "Testează"). */
    public static function configured(): bool
    {
        return filled(self::model()) && filled(self::key());
    }

    /** The visitor assistant is shown only when it is switched on, configured and within budget. */
    public static function assistantLive(): bool
    {
        return (bool) self::get('enabled') && self::configured() && ! self::overBudget(cached: true);
    }

    public static function monthCost(): float
    {
        return (float) AiUsage::where('created_at', '>=', now('Europe/Bucharest')->startOfMonth()->utc())->sum('cost');
    }

    /** $cached: page views read a 60-second figure; the AI client always checks the live sum. */
    public static function overBudget(bool $cached = false): bool
    {
        $budget = (float) self::get('monthly_budget');
        if ($budget <= 0) {
            return false;
        }

        return ($cached ? Cache::remember('fp.ai.month_cost', 60, fn () => self::monthCost()) : self::monthCost()) >= $budget;
    }

    public static function name(?string $locale = null): string
    {
        $names = (array) Setting::get('ai', 'names', []);
        $locale ??= app()->getLocale();

        return $names[$locale] ?? $names['ro'] ?? 'Partner AI';
    }

    public static function tagline(?string $locale = null): string
    {
        $t = (array) Setting::get('ai', 'taglines', []);
        $locale ??= app()->getLocale();

        return $t[$locale] ?? (trans('assistant.tagline', [], $locale));
    }

    public static function sources(): array
    {
        return array_values(array_intersect(array_keys(self::SOURCES), (array) self::get('sources')));
    }
}

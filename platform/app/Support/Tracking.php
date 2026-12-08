<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Optional measurement / marketing tools (Admin › Setări). Nothing is loaded before the visitor agrees: the consent
 * banner only exists when at least one tool is configured, and the CSP only opens the hosts of configured tools.
 */
class Tracking
{
    public static function ids(): array
    {
        return array_filter([
            'ga4' => Setting::get('tracking', 'ga4_id'),
            'gtm' => Setting::get('tracking', 'gtm_id'),
            'meta' => Setting::get('tracking', 'meta_pixel_id'),
            'ads' => Setting::get('tracking', 'ads_conversion'), // "AW-123456789/AbCdEfGh" (conversion id / label)
        ], fn ($v) => filled($v));
    }

    public static function enabled(): bool
    {
        return self::ids() !== [];
    }

    /** Extra CSP sources per directive for the configured tools. */
    public static function cspSources(): array
    {
        $ids = self::ids();
        $out = ['script-src' => [], 'img-src' => [], 'connect-src' => [], 'frame-src' => []];
        if (isset($ids['ga4']) || isset($ids['gtm'])) {
            $out['script-src'][] = 'https://www.googletagmanager.com';
            $out['img-src'] = array_merge($out['img-src'], ['https://www.googletagmanager.com', 'https://*.google-analytics.com']);
            $out['connect-src'] = array_merge($out['connect-src'], ['https://*.google-analytics.com', 'https://*.analytics.google.com', 'https://www.googletagmanager.com']);
        }
        if (isset($ids['gtm'])) {
            $out['frame-src'][] = 'https://www.googletagmanager.com';
        }
        if (isset($ids['ads'])) {
            $out['script-src'] = array_merge($out['script-src'], ['https://www.googletagmanager.com', 'https://www.googleadservices.com', 'https://googleads.g.doubleclick.net']);
            $out['img-src'] = array_merge($out['img-src'], ['https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://www.google.com', 'https://www.google.ro']);
            $out['connect-src'] = array_merge($out['connect-src'], ['https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://www.google.com']);
            $out['frame-src'] = array_merge($out['frame-src'], ['https://td.doubleclick.net', 'https://www.googletagmanager.com']);
        }
        if (isset($ids['meta'])) {
            $out['script-src'][] = 'https://connect.facebook.net';
            $out['img-src'][] = 'https://www.facebook.com';
            $out['connect-src'][] = 'https://www.facebook.com';
        }

        return array_map(fn ($v) => array_values(array_unique($v)), $out);
    }
}

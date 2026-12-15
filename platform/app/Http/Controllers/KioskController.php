<?php

namespace App\Http\Controllers;

use App\Support\Kiosk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The showroom tablet (/tableta/). Public — it shows only what the site already shows — but kept out of search
 * engines. The page loads its content from /tableta/date.json and keeps a copy offline (sw.js), so a short Wi-Fi
 * outage in the showroom does not stop it.
 */
class KioskController extends Controller
{
    public function show(): Response
    {
        abort_unless(Kiosk::settings()['enabled'], 404);

        return response()->view('kiosk.app')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function data(): JsonResponse
    {
        abort_unless(Kiosk::settings()['enabled'], 404);

        return response()->json(Kiosk::payload(), 200, ['Cache-Control' => 'no-cache', 'X-Robots-Tag' => 'noindex'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function manifest(): JsonResponse
    {
        return response()->json([
            'name' => 'Ferestre Partner — showroom',
            'short_name' => 'Ferestre Partner',
            'start_url' => '/tableta/',
            'scope' => '/tableta/',
            'display' => 'fullscreen',
            'orientation' => 'any',
            'background_color' => '#2c3135',
            'theme_color' => '#383e42',
            'icons' => [
                ['src' => '/images/kiosk-icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/images/kiosk-icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function worker(): Response
    {
        return response()->view('kiosk.sw')->header('Content-Type', 'application/javascript; charset=utf-8')
            ->header('Cache-Control', 'no-cache')->header('Service-Worker-Allowed', '/tableta/');
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\Redirect;
use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Redirect Manager: individual 301/302/410 rules (imported from the WordPress URL map, editable in admin).
 * Runs before routing so legacy URLs never reach a 404.
 */
class LegacyRedirects
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') || $request->is('admin*', 'livewire*', 'install*', 'build/*', 'media/*')) {
            return $next($request);
        }
        $qs = $request->getQueryString();
        $candidates = array_filter([
            $qs ? Redirect::normalize($request->getPathInfo()).'?'.$qs : null,
            $qs ? '/?'.$qs : null,
            Redirect::normalize($request->getPathInfo()),
        ]);
        try {
            $rule = Redirect::whereIn('source_hash', array_map('sha1', $candidates))->where('is_active', true)->first();
        } catch (\Throwable) {
            return $next($request); // not installed yet
        }
        if (! $rule) {
            return $next($request);
        }
        if (! $request->attributes->get('fp.inspector')) { // the SEO Inspector's own checks are not visits
            Redirect::whereKey($rule->id)->update(['hits' => $rule->hits + 1, 'last_hit_at' => now()]);
        }
        if ($rule->code === 410 || ! $rule->target) {
            $prefix = explode('/', trim($request->getPathInfo(), '/'))[0];
            $lang = Locales::active()->first(fn ($l) => $l->url_prefix && $l->url_prefix === $prefix);
            app()->setLocale($lang->code ?? Locales::default());

            return response()->view('site.errors.gone', [], 410);
        }

        $target = str_starts_with($rule->target, '/') ? rtrim(url('/'), '/').$rule->target : $rule->target;   // url(): the site's own address, never the Host header

        return redirect()->away($target, $rule->code); // away(): keeps the target's trailing slash
    }
}

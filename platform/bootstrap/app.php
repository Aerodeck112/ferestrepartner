<?php

use App\Http\Middleware\CanonicalHost;
use App\Http\Middleware\LegacyRedirects;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(SecurityHeaders::class); // global: also covers 301/410 answered by LegacyRedirects
        $middleware->prepend(CanonicalHost::class);   // http → https, www → bare host (production)
        $middleware->web(prepend: [LegacyRedirects::class]);
        $middleware->redirectGuestsTo('/admin/login');
        $middleware->validateCsrfTokens(except: ['tableta/api/*']); // the tablet app signs its calls with its own key
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

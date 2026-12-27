<?php

use App\Http\Middleware\CanonicalHost;
use App\Http\Middleware\LegacyRedirects;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Vitim;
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
        $middleware->web(append: [Vitim::class]); // fills in what a public page lacks, only for fixes started from the VITIM panel
        $middleware->redirectGuestsTo('/admin/login');
        // while an update writes its files the public site shows "back in a minute"; the panel stays usable (Setări › Actualizări)
        $middleware->preventRequestsDuringMaintenance(except: ['admin', 'admin/*', 'livewire/*', 'admin-files/*', 'filament/*']);
        $middleware->validateCsrfTokens(except: ['tableta/api/*', 'vitim/command']); // the tablet app and the VITIM panel sign their calls
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

<?php

use App\Http\Controllers\SeoFilesController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

Route::get('/robots.txt', [SeoFilesController::class, 'robots']);
Route::get('/sitemap.xml', [SeoFilesController::class, 'sitemap']);

// Catch-all public route (pages + localized prefixes). Reserved prefixes are excluded.
Route::get('/{path?}', [SiteController::class, 'show'])
    ->where('path', '^(?!admin|livewire|filament|install|build/|media/|fonts/|images/|up$).*$')
    ->name('site');

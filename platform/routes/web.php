<?php

use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadFileController;
use App\Http\Controllers\SeoFilesController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

Route::get('/robots.txt', [SeoFilesController::class, 'robots']);
Route::get('/sitemap.xml', [SeoFilesController::class, 'sitemap']);
Route::get('/llms.txt', [SeoFilesController::class, 'llms']);

// Contact / quote forms → CRM. Body size is bounded by the validation (5 files × 8 MB).
Route::post('/formular/{type}', [LeadController::class, 'store'])->whereIn('type', ['contact', 'quote', 'configurator'])->name('lead.store');

// Lead attachments are private: streamed only to logged-in users with CRM access.
Route::get('/admin-files/lead/{file}', LeadFileController::class)->middleware(['auth'])->name('lead.file');

// Catch-all public route (pages + localized prefixes). Reserved prefixes are excluded.
Route::get('/{path?}', [SiteController::class, 'show'])
    ->where('path', '^(?!admin|livewire|filament|install|formular/|build/|media/|fonts/|images/|up$).*$')
    ->name('site');

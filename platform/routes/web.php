<?php

use App\Http\Controllers\AssistantController;
use App\Http\Controllers\CareerController;
use App\Http\Controllers\JobApplicationFileController;
use App\Http\Controllers\KioskController;
use App\Http\Controllers\KioskDeviceController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadFileController;
use App\Http\Controllers\OutreachController;
use App\Http\Controllers\SeoFilesController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SiteUpdateUploadController;
use App\Http\Middleware\ActivePanelUser;
use App\Support\Vitim;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

// showroom tablet
Route::get('/tableta/', [KioskController::class, 'show'])->name('kiosk');
Route::get('/tableta/date.json', [KioskController::class, 'data'])->name('kiosk.data');
Route::get('/tableta/manifest.webmanifest', [KioskController::class, 'manifest'])->name('kiosk.manifest');
Route::get('/tableta/sw.js', [KioskController::class, 'worker'])->name('kiosk.sw');
// the Android app of the showroom tablet: its install file, pairing, and the report it sends every minute
Route::get('/tableta/aplicatie.apk', [KioskDeviceController::class, 'apk'])->name('kiosk.apk');
Route::post('/tableta/api/asociere', [KioskDeviceController::class, 'pair'])->middleware('throttle:10,1')->name('kiosk.pair');
Route::post('/tableta/api/stare', [KioskDeviceController::class, 'report'])->middleware('throttle:20,1')->name('kiosk.report');

Route::get('/robots.txt', [SeoFilesController::class, 'robots']);
Route::get('/sitemap.xml', [SeoFilesController::class, 'sitemap']);
Route::get('/llms.txt', [SeoFilesController::class, 'llms']);

// VITIM AI panel: signed commands at POST /vitim/command; the site keeps its own /llms.txt
Vitim::routes(llms: false);

// Contact / quote forms → CRM. Body size is bounded by the validation (5 files × 8 MB).
Route::post('/cariera/aplica', [CareerController::class, 'apply'])->middleware('throttle:10,1')->name('career.apply');
// files reached from the panel: signed-in, still active, panel role, session ended by a password change like in the panel
$panelFiles = ['auth', AuthenticateSession::class, ActivePanelUser::class];
Route::get('/admin-files/cv/{application}', JobApplicationFileController::class)->middleware($panelFiles)->name('career.cv');
Route::post('/formular/{type}', [LeadController::class, 'store'])->whereIn('type', ['contact', 'quote', 'configurator'])->name('lead.store');

// Partner AI (brief §14): answers + turning the conversation into a CRM request. Limits are applied in the controller.
Route::post('/asistent/mesaj', [AssistantController::class, 'message'])->name('assistant.message');
Route::post('/asistent/trimite', [AssistantController::class, 'submit'])->name('assistant.submit');

// Lead attachments are private: streamed only to logged-in users with CRM access.
// opened from e-mails through signed links: suggested proposals (administrator) and "do not contact us again" (firms)
Route::middleware('signed')->group(function () {
    Route::get('/prospectare/propunere/{proposal}', [OutreachController::class, 'review'])->name('outreach.review');
    Route::post('/prospectare/propunere/{proposal}', [OutreachController::class, 'decide'])->middleware('throttle:20,1')->name('outreach.decide');
    Route::get('/dezabonare', [OutreachController::class, 'optOutForm'])->name('outreach.optout');
    Route::post('/dezabonare', [OutreachController::class, 'optOut'])->middleware('throttle:20,1')->name('outreach.optout.confirm');
});

Route::get('/admin-files/lead/{file}', LeadFileController::class)->middleware($panelFiles)->name('lead.file');

// Setări › Actualizări: the update archive arrives in pieces of 1 MB (super-admin only, checked in the controller)
Route::post('/admin-files/actualizare', SiteUpdateUploadController::class)->middleware([...$panelFiles, 'throttle:600,1'])->name('updates.upload');

// Catch-all public route (pages + localized prefixes). Reserved prefixes are excluded.
Route::get('/{path?}', [SiteController::class, 'show'])
    ->where('path', '^(?!admin|livewire|filament|install|formular/|asistent/|build/|media/|fonts/|images/|up$).*$')
    ->name('site');

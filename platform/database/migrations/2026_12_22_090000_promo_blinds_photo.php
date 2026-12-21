<?php

use App\Models\Setting;
use App\Services\MediaService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The interior-blinds photo sent by the company for the entry popup: imported once into the media library
 * (folder "promo") and set as the popup's only photo. The team can change it in Conținut › Popup site.
 */
return new class extends Migration
{
    public const ALT = 'Jaluzea orizontală maro cu lamele late, la fereastra unei camere luminoase, reglată cu tija';

    public function up(): void
    {
        if (! Schema::hasTable('media') || ! Schema::hasTable('settings') || app()->runningUnitTests()) {
            return;
        }
        $abs = database_path('assets/promo/jaluzea-orizontala-maro.jpg');
        if (! is_file($abs)) {
            return;
        }
        // the photo came from the company; its source is not recorded, so the library marks it "to check"
        $m = app(MediaService::class)->importLocalFile($abs, 'promo', ['alt' => ['ro' => self::ALT], 'rights' => 'unknown']);
        Setting::put('promo', 'media', [$m->id]);
    }

    public function down(): void
    {
        // the photo stays in the media library; the popup photos are chosen again in the panel
    }
};

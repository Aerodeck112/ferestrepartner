<?php

use App\Services\MediaService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The hiring poster supplied by the company, imported once into the media library, folder "cariera".
 * The careers page shows the newest picture of that folder, so the team swaps the poster there.
 */
return new class extends Migration
{
    /** The alt text repeats what the poster says, for people who cannot see it. */
    public const ALT = 'Afiș Ferestre Partner: Căutăm coleg! Montator tâmplărie PVC. Loc de muncă stabil, echipă profesionistă, '
        .'condiții atractive. Hai în echipa Ferestre Partner! Telefon 0744 201 848.';

    public function up(): void
    {
        if (! Schema::hasTable('media') || app()->runningUnitTests()) {
            return;
        }
        $abs = database_path('assets/careers/afis-angajam-montator.jpg');
        if (is_file($abs)) {
            app(MediaService::class)->importLocalFile($abs, 'cariera', ['alt' => ['ro' => self::ALT], 'rights' => 'own']);
        }
    }

    public function down(): void
    {
        // the poster stays in the media library; the team removes it there if they want to
    }
};

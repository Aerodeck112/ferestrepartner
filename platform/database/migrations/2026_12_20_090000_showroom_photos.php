<?php

use App\Models\Media;
use App\Services\MediaService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Photos of the showroom and the headquarters (supplied by the company): imported once into the media library,
 * folder "showroom", where the team can replace them, add more or edit the descriptions. The site shows that folder
 * on the home page and on the contact page.
 */
return new class extends Migration
{
    /** file => [ro alt, en alt] — describing only what is in the picture */
    public const PHOTOS = [
        '01-showroom-mostre-profile' => ['Showroom-ul Ferestre Partner: mostre de profile pe postamente iluminate, lângă vitrină', 'Ferestre Partner showroom: profile samples on lit stands by the shop window'],
        '02-showroom-zona-consultanta' => ['Masa de consultanță din showroom, cu uși de intrare și ferestre expuse în spate', 'Consultation table in the showroom, with entrance doors and windows on display'],
        '03-receptie-ferestre-partner' => ['Recepția Ferestre Partner, cu masa unde discutăm proiectele', 'Ferestre Partner reception, with the table where projects are discussed'],
        '04-usi-de-intrare-expuse' => ['Uși de intrare expuse în showroom: verde, antracit și roșie', 'Entrance doors on display in the showroom: green, anthracite and red'],
        '05-raffstore-oblon-usa-aluminiu' => ['Mostre în showroom: jaluzea exterioară Raffstore, oblon din aluminiu și ușă din aluminiu MB79 N', 'Showroom samples: Raffstore external blind, aluminium shutter and MB79 N aluminium door'],
        '06-ferestre-usi-aluminiu-expuse' => ['Mostre expuse: fereastră Smart ALU, Aluprof MB86N și ușă oscilo-culisantă', 'On display: Smart ALU window, Aluprof MB86N and tilt-and-slide door'],
        '07-sectiuni-profile-usi-pvc' => ['Secțiuni prin profilele ușilor din PVC ADF Exclusiv și ADF Premium', 'Cross-sections of the ADF Exclusiv and ADF Premium PVC door profiles'],
        '08-jaluzea-lamele-detaliu' => ['Jaluzea orizontală cu lamele late, în fața unei ferestre din showroom', 'Horizontal blind with wide slats in front of a showroom window'],
        '09-jaluzea-lamele-maro' => ['Jaluzea cu lamele maro, detaliu din showroom', 'Blind with brown slats, showroom detail'],
        '10-fereastra-bluevolution-92' => ['Fereastră bluEvolution 92 cu două canate, culoare lemn, expusă în showroom', 'bluEvolution 92 two-sash window in a wood colour, on display in the showroom'],
        '11-fereastra-cu-jaluzea-showroom' => ['Fereastră mare cu jaluzea, în zona de consultanță a showroom-ului', 'Large window with a blind in the showroom consultation area'],
        '12-oblon-aluminiu-detaliu' => ['Oblon verde din aluminiu cu lamele reglabile, detaliu', 'Green aluminium shutter with adjustable slats, detail'],
        '13-sediul-ferestre-partner' => ['Sediul și showroom-ul Ferestre Partner din Târgu Mureș, vedere din parcare', 'Ferestre Partner headquarters and showroom in Târgu Mureș, seen from the car park'],
        '14-firma-sediu-ferestre-partner' => ['Firma Ferestre Partner pe fațada sediului: ferestre, uși, rulouri', 'Ferestre Partner sign on the building: windows, doors, roller shutters'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('media') || app()->runningUnitTests()) {   // tests must not write photos into the media folder
            return;
        }
        $service = app(MediaService::class);
        foreach (self::PHOTOS as $file => [$ro, $en]) {
            $abs = database_path('assets/showroom/'.$file.'.jpg');
            if (! is_file($abs)) {
                continue;
            }
            // the same file already in the library (any folder) is left as it is
            $service->importLocalFile($abs, 'showroom', ['alt' => ['ro' => $ro, 'en' => $en], 'rights' => 'own']);
        }
    }

    public function down(): void
    {
        // photos stay in the media library; the team removes them there if they want to
    }
};

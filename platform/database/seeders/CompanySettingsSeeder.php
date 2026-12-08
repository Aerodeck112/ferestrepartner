<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/** Verified company facts (source: legacy site footer + /contact/, see migration/inventory/site-facts.json). */
class CompanySettingsSeeder extends Seeder
{
    public function run(): void
    {
        $facts = [
            'legal_name' => 'PARTNER ALU PLAST SRL', 'brand' => 'Ferestre Partner', 'vat_id' => 'RO15150197',
            'trade_register' => 'J2003000045266', 'founded' => 2003,
            'street' => 'Str. Livezeni nr. 4/A2', 'city' => 'Târgu Mureș', 'county' => 'Mureș', 'postal_code' => null,
            'country' => 'RO', 'phone' => '+40 744 201 848', 'email' => 'office@ferestrepartner.ro',
            'hours' => ['ro' => 'Luni–Vineri 08:00–16:00', 'en' => 'Monday–Friday 08:00–16:00', 'hu' => 'Hétfő–Péntek 08:00–16:00', 'fr' => 'Lundi–Vendredi 08:00–16:00'],
            'opening_hours_spec' => [['days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'], 'opens' => '08:00', 'closes' => '16:00']],
            'facebook' => 'https://www.facebook.com/FerestrePartner', 'instagram' => 'https://www.instagram.com/ferestrepartner/',
            'google_review_url' => 'https://g.page/r/CelrSF0UbisZEBE/review', 'whatsapp' => null,
            'geo_lat' => null, 'geo_lng' => null,
        ];
        foreach ($facts as $k => $v) {
            if (Setting::where(['group' => 'company', 'key' => $k])->doesntExist()) {
                Setting::put('company', $k, $v);
            }
        }
    }
}

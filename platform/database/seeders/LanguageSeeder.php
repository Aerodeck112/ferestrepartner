<?php

namespace Database\Seeders;

use App\Models\Language;
use Illuminate\Database\Seeder;

/**
 * RO/EN/HU/FR have real translated content on the legacy site -> active.
 * ES/IT/BG are required by the brief but have no content yet -> inactive until translations are approved.
 * DE does not exist on the legacy site (404) -> created inactive so it can be enabled later.
 */
class LanguageSeeder extends Seeder
{
    public function run(): void
    {
        $langs = [
            ['ro', 'Romanian', 'Română', 'ro-RO', null, true, true],
            ['en', 'English', 'English', 'en', 'en', false, true],
            ['hu', 'Hungarian', 'Magyar', 'hu-HU', 'hu', false, true],
            ['fr', 'French', 'Français', 'fr-FR', 'fr', false, true],
            ['es', 'Spanish', 'Español', 'es-ES', 'es', false, false],
            ['it', 'Italian', 'Italiano', 'it-IT', 'it', false, false],
            ['bg', 'Bulgarian', 'Български', 'bg-BG', 'bg', false, false],
            ['de', 'German', 'Deutsch', 'de-DE', 'de', false, false],
        ];
        foreach ($langs as $i => [$code, $name, $native, $hreflang, $prefix, $default, $active]) {
            // create only: activation, order and names changed in Admin › Limbi survive a re-run (updates)
            Language::firstOrCreate(['code' => $code], [
                'name' => $name, 'native_name' => $native, 'hreflang' => $hreflang, 'url_prefix' => $prefix,
                'is_default' => $default, 'is_active' => $active, 'sort' => $i,
            ]);
        }
    }
}

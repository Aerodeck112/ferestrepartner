<?php

namespace Database\Seeders;

use App\Models\ProjectCategory;
use Illuminate\Database\Seeder;

class ProjectCategorySeeder extends Seeder
{
    public function run(): void
    {
        $cats = [
            'rezidential' => ['ro' => 'Rezidențial', 'en' => 'Residential', 'hu' => 'Lakóépület', 'fr' => 'Résidentiel'],
            'comercial' => ['ro' => 'Comercial', 'en' => 'Commercial', 'hu' => 'Kereskedelmi', 'fr' => 'Commercial'],
            'industrial' => ['ro' => 'Industrial', 'en' => 'Industrial', 'hu' => 'Ipari', 'fr' => 'Industriel'],
        ];
        $i = 0;
        foreach ($cats as $key => $names) {
            $c = ProjectCategory::updateOrCreate(['key' => $key], ['sort' => $i++]);
            foreach ($names as $loc => $name) {
                $c->saveTranslation($loc, ['name' => $name]);
            }
        }
    }
}

<?php

namespace App\Filament\Resources\GeoCounties\Pages;

use App\Filament\Resources\GeoCounties\GeoCountyResource;
use Filament\Resources\Pages\EditRecord;

class EditGeoCounty extends EditRecord
{
    protected static string $resource = GeoCountyResource::class;

    public function getTitle(): string
    {
        return $this->record->label();
    }
}

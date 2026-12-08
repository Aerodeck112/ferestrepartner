<?php

namespace App\Filament\Resources\GeoServices\Pages;

use App\Filament\Resources\GeoServices\GeoServiceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageGeoServices extends ManageRecords
{
    protected static string $resource = GeoServiceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Adaugă serviciu')];
    }
}

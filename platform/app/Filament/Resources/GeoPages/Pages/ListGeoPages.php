<?php

namespace App\Filament\Resources\GeoPages\Pages;

use App\Filament\Resources\GeoPages\GeoPageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListGeoPages extends ListRecords
{
    protected static string $resource = GeoPageResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Pagină locală nouă')];
    }
}

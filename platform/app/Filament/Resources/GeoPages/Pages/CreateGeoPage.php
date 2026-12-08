<?php

namespace App\Filament\Resources\GeoPages\Pages;

use App\Filament\Resources\GeoPages\GeoPageResource;
use App\Models\GeoPage;
use App\Services\GeoPageSaver;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateGeoPage extends CreateRecord
{
    protected static string $resource = GeoPageResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return app(GeoPageSaver::class)->save(new GeoPage, $data);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}

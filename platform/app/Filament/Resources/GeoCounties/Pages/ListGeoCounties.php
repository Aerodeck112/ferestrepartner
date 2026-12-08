<?php

namespace App\Filament\Resources\GeoCounties\Pages;

use App\Filament\Resources\GeoCounties\GeoCountyResource;
use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListGeoCounties extends ListRecords
{
    protected static string $resource = GeoCountyResource::class;

    public function getSubheading(): ?string
    {
        return 'Acoperirea apare pe harta din pagina „Zone deservite”. Paginile locale se scriu în SEO › Pagini locale — doar unde există ceva specific de spus.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('map')->label('Vezi harta pe site')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(Locales::url(__('routes.areas', [], Locales::default()), Locales::default()), shouldOpenInNewTab: true),
        ];
    }
}

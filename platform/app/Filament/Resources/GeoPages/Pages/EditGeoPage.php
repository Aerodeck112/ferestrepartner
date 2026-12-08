<?php

namespace App\Filament\Resources\GeoPages\Pages;

use App\Filament\Resources\GeoPages\GeoPageResource;
use App\Services\GeoPageSaver;
use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditGeoPage extends EditRecord
{
    protected static string $resource = GeoPageResource::class;

    public function getTitle(): string
    {
        return $this->record->translation(Locales::default())?->title ?? 'Pagină locală';
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return app(GeoPageSaver::class)->fill($this->record->load('translations'));
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(GeoPageSaver::class)->save($record, $data);
    }

    protected function afterSave(): void
    {
        $this->record->load('translations');
        $this->fillForm(); // refresh the quality panel
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')->label('Vezi pe site')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => $this->record->url(Locales::default()), shouldOpenInNewTab: true),
            DeleteAction::make()->label('Șterge'),
        ];
    }
}

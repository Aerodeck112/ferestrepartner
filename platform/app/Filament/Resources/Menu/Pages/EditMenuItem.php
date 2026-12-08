<?php

namespace App\Filament\Resources\Menu\Pages;

use App\Filament\Resources\Menu\MenuResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditMenuItem extends EditRecord
{
    protected static string $resource = MenuResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return MenuResource::fill($this->record->load('translations'));
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return MenuResource::persist($record, $data);
    }

    protected function getRedirectUrl(): ?string
    {
        return $this->getResource()::getUrl('index');
    }
}

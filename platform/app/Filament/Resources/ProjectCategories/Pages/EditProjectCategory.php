<?php

namespace App\Filament\Resources\ProjectCategories\Pages;

use App\Filament\Resources\ProjectCategories\ProjectCategoryResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditProjectCategory extends EditRecord
{
    protected static string $resource = ProjectCategoryResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['names'] = $this->record->translations()->pluck('name', 'locale')->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return ProjectCategoryResource::persist($record, $data);
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->visible(fn () => ! $this->record->projects()->exists())];
    }
}

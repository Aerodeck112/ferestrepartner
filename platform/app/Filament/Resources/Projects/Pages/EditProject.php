<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use App\Services\ProjectSaver;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return app(ProjectSaver::class)->fill($this->record);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(ProjectSaver::class)->save($record, $data);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')->label('Vezi pe site')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => $this->record->url('ro'), shouldOpenInNewTab: true)
                ->visible(fn () => $this->record->status === 'published'),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}

<?php

namespace App\Filament\Resources\CrmProjects\Pages;

use App\Filament\Crm\Crm;
use App\Filament\Resources\CrmProjects\CrmProjectResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\ViewRecord;

class ViewCrmProject extends ViewRecord
{
    protected static string $resource = CrmProjectResource::class;

    public function getTitle(): string
    {
        return $this->record->name;
    }

    public function getSubheading(): ?string
    {
        return collect([$this->record->reference, $this->record->company?->name ?? $this->record->contact?->name])->filter()->implode(' · ');
    }

    protected function getHeaderActions(): array
    {
        return [
            CrmProjectResource::statusAction()->color('primary'),
            Crm::logAction(),
            Crm::taskAction(),
            EditAction::make()->label('Editează'),
            ActionGroup::make([DeleteAction::make()->label('Mută la coș'), RestoreAction::make()]),
        ];
    }
}

<?php

namespace App\Filament\Resources\Opportunities\Pages;

use App\Filament\Crm\Crm;
use App\Filament\Resources\Opportunities\OpportunityResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\ViewRecord;

class ViewOpportunity extends ViewRecord
{
    protected static string $resource = OpportunityResource::class;

    public function getTitle(): string
    {
        return $this->record->title;
    }

    public function getSubheading(): ?string
    {
        return $this->record->company?->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            OpportunityResource::stageAction()->color('primary'),
            Crm::logAction(),
            Crm::taskAction(),
            EditAction::make()->label('Editează'),
            ActionGroup::make([DeleteAction::make()->label('Mută la coș'), RestoreAction::make()]),
        ];
    }
}

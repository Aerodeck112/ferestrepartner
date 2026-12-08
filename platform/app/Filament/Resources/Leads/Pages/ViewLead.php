<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\Actions\LeadActions;
use App\Filament\Resources\Leads\LeadResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\ViewRecord;

class ViewLead extends ViewRecord
{
    protected static string $resource = LeadResource::class;

    public function getTitle(): string
    {
        return $this->record->name;
    }

    protected function getHeaderActions(): array
    {
        return [
            LeadActions::call(), LeadActions::whatsapp(), LeadActions::email(),
            LeadActions::status()->color('primary'), LeadActions::project(), \App\Filament\Crm\Crm::logAction(), LeadActions::task(),
            ActionGroup::make([LeadActions::note(), LeadActions::triage(), EditAction::make(), DeleteAction::make(), RestoreAction::make(), ForceDeleteAction::make()->label('Șterge definitiv (GDPR)')]),
        ];
    }
}

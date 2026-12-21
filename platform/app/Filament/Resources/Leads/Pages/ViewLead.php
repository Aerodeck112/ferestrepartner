<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Crm\Crm;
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
            LeadActions::status()->color('primary'), LeadActions::project(), Crm::logAction(), LeadActions::task(),
            LeadActions::spam(), LeadActions::notSpam(),
            ActionGroup::make([LeadActions::note(), LeadActions::triage(), EditAction::make(), DeleteAction::make()->label('Șterge (în coș)'), RestoreAction::make(), ForceDeleteAction::make()->label('Șterge definitiv (GDPR)')]),
        ];
    }
}

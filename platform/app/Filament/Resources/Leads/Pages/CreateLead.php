<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\Actions\LeadActions;
use App\Filament\Resources\Leads\LeadResource;
use Filament\Resources\Pages\CreateRecord;

/** A request received by phone, e-mail or in the showroom, logged by the team. */
class CreateLead extends CreateRecord
{
    protected static string $resource = LeadResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['locale' => 'ro', 'source_page' => null];
    }

    protected function afterCreate(): void
    {
        $this->record->activities()->create(['user_id' => auth()->id(), 'type' => 'system', 'body' => 'Solicitare înregistrată manual în CRM.']);
        LeadActions::notifyAssignee($this->record);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->record]);
    }
}

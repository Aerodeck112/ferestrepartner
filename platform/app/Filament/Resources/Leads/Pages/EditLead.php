<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\Actions\LeadActions;
use App\Filament\Resources\Leads\LeadResource;
use Filament\Resources\Pages\EditRecord;

class EditLead extends EditRecord
{
    protected static string $resource = LeadResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // status changes go through the model so the history and timestamps stay right
        if (($data['status'] ?? null) !== $this->record->status) {
            $this->record->setStatus($data['status'], auth()->user(), null, $data['lost_reason'] ?? null);
        }
        $this->assigneeChanged = filled($data['assigned_to'] ?? null) && $data['assigned_to'] != $this->record->assigned_to;
        unset($data['status'], $data['lost_reason']);

        return $data;
    }

    protected bool $assigneeChanged = false;

    protected function afterSave(): void
    {
        if ($this->assigneeChanged) {
            LeadActions::notifyAssignee($this->record->refresh());
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->record]);
    }
}

<?php

namespace App\Filament\Resources\Companies\Pages;

use App\Filament\Crm\Crm;
use App\Filament\Resources\Companies\CompanyResource;
use App\Models\Company;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\ViewRecord;

class ViewCompany extends ViewRecord
{
    protected static string $resource = CompanyResource::class;

    public function getTitle(): string
    {
        return $this->record->name;
    }

    public function getSubheading(): ?string
    {
        return Company::KINDS[$this->record->kind] ?? null;
    }

    protected function getHeaderActions(): array
    {
        return [
            ...Crm::reachActions(),
            Crm::logAction(),
            Crm::taskAction(),
            EditAction::make()->label('Editează'),
            ActionGroup::make([DeleteAction::make()->label('Mută la coș'), RestoreAction::make()]),
        ];
    }
}
